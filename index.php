<?php
require_once 'includes/api_client.php';

$apiOk   = getHealthStatus();
$devices = getDevicesData();
$reports = getReportsData();

// Calcul des KPIs à partir d'un seul appel API
$totalDevices  = count($devices);
$activeDevices = count(array_filter($devices, fn($d) => !empty($d['is_online'])));

// Indexer le dernier rapport connu par device_id (les rapports sont triés par send_at décroissant)
$latestReportsByDevice = [];
foreach ($reports as $report) {
    $devId = $report['device_id'] ?? null;
    if ($devId && !isset($latestReportsByDevice[$devId])) {
        $latestReportsByDevice[$devId] = $report;
    }
}
?>
<!DOCTYPE html>
<html lang="fr" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>NetOps</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-slate-50 text-slate-800 font-sans antialiased h-full flex">

<!-- Sidebar -->
<aside class="w-64 bg-white border-r border-slate-200 flex flex-col justify-between hidden md:flex shadow-sm">
    <div>
        <div class="h-16 flex items-center px-6 border-b border-slate-100 gap-3">
            <div class="bg-indigo-600 text-white p-2 rounded-lg text-sm shadow-sm">
                <i class="fa-solid fa-server"></i>
            </div>
            <img src="./images/logo_texte_NetOps.jpg" alt="Logo NetOps" class="h-12">
        </div>
        <nav class="p-4 space-y-1">
            <a href="index.php" class="flex items-center gap-3 px-4 py-2.5 rounded-lg text-sm font-medium bg-indigo-50 text-indigo-600 border border-indigo-100">
                <i class="fa-solid fa-chart-pie w-5 text-indigo-500"></i> Tableau de bord
            </a>
            <a href="inventory.php" class="flex items-center gap-3 px-4 py-2.5 rounded-lg text-sm font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900 transition">
                <i class="fa-solid fa-desktop w-5 text-slate-400"></i> Inventaire
            </a>
        </nav>
    </div>
    <div class="p-4 border-t border-slate-100 text-xs text-slate-500 bg-slate-50/50 flex items-center justify-between">
        <span>API REST</span>
        <?php if ($apiOk): ?>
            <span class="inline-flex items-center gap-1.5 text-emerald-700 font-medium">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span> OK
                </span>
        <?php else: ?>
            <span class="inline-flex items-center gap-1.5 text-rose-600 font-medium">
                    <span class="w-2 h-2 rounded-full bg-rose-500"></span> KO
                </span>
        <?php endif; ?>
    </div>
</aside>

<!-- Main Wrapper -->
<div class="flex-1 flex flex-col min-h-screen overflow-y-auto">
    <header class="h-16 bg-white/80 backdrop-blur border-b border-slate-200 px-6 flex justify-between items-center sticky top-0 z-10 shadow-xs">
        <h1 class="text-sm font-semibold text-slate-800">Tableau de bord</h1>
        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-medium bg-slate-100 text-slate-600 border border-slate-200">
            <span id="ws-status-dot" class="w-2 h-2 rounded-full bg-amber-400"></span>
            <span id="ws-status-text">WS : Connexion...</span>
        </div>
    </header>

    <main class="max-w-7xl w-full mx-auto p-6 md:p-8 space-y-6">
        <!-- KPIs / Cartes de résumé -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="bg-white border border-slate-200 rounded-xl p-6 shadow-xs flex items-center gap-4">
                <div class="w-12 h-12 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center text-xl">
                    <i class="fa-solid fa-desktop"></i>
                </div>
                <div>
                    <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Machines enregistrées</span>
                    <h2 id="kpi-total-devices" class="text-2xl font-bold text-slate-900"><?= $totalDevices ?></h2>
                </div>
            </div>

            <div class="bg-white border border-slate-200 rounded-xl p-6 shadow-xs flex items-center gap-4">
                <div class="w-12 h-12 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center text-xl">
                    <i class="fa-solid fa-network-wired"></i>
                </div>
                <div>
                    <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Agents en ligne</span>
                    <h2 id="kpi-active-devices" class="text-2xl font-bold text-slate-900"><?= $activeDevices ?></h2>
                </div>
            </div>
        </div>

        <!-- Aperçu temps réel des machines -->
        <div class="bg-white border border-slate-200 rounded-xl shadow-xs overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex justify-between items-center">
                <h2 class="text-sm font-semibold text-slate-800">Supervision temps réel</h2>
                <a href="inventory.php" class="text-xs font-medium text-indigo-600 hover:text-indigo-700">Voir tout l'inventaire →</a>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                    <tr class="bg-slate-50/75 border-b border-slate-200 text-xs font-semibold text-slate-500 uppercase tracking-wider">
                        <th class="px-6 py-3">Machine</th>
                        <th class="px-6 py-3">Statut</th>
                        <th class="px-6 py-3">CPU</th>
                        <th class="px-6 py-3">Mémoire</th>
                        <th class="px-6 py-3">Uptime</th>
                        <th class="px-6 py-3">Dernière activité</th>
                    </tr>
                    </thead>
                    <tbody id="devices-table-body" class="divide-y divide-slate-100 text-sm">
                    <?php if (empty($devices)): ?>
                        <tr id="empty-row">
                            <td colspan="6" class="px-6 py-8 text-center text-slate-400">
                                Aucune machine enregistrée pour le moment.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($devices as $device):
                            $id       = htmlspecialchars($device['id']);
                            $isOnline = !empty($device['is_online']);
                            $report   = $latestReportsByDevice[$device['id']] ?? null;
                            $cpu      = isset($report['metrics']['cpu']['usage_percent']) ? number_format($report['metrics']['cpu']['usage_percent'], 1) . ' %' : '--';
                            $ram      = isset($report['metrics']['memory']['usage_percent']) ? number_format($report['metrics']['memory']['usage_percent'], 1) . ' %' : '--';
                            $uptime = isset($report['metrics']['uptime_seconds']) ? formatUptime((int)$report['metrics']['uptime_seconds']) : '--';                            ?>
                            <tr id="device-row-<?= $id ?>" data-online="<?= $isOnline ? '1' : '0' ?>" class="hover:bg-slate-50/80 transition">
                                <td class="px-6 py-4">
                                    <a href="device.php?id=<?= $id ?>" class="font-semibold text-slate-900 hover:text-indigo-600 transition">
                                        <?= htmlspecialchars($device['hostname']) ?>
                                    </a>
                                    <div class="text-xs text-slate-400">
                                        <?= htmlspecialchars($device['platform']) ?> • <span class="ws-ip"><?= htmlspecialchars($device['ip_address']) ?></span>
                                    </div>
                                </td>
                                <td class="px-6 py-4">
                                    <?php if ($isOnline): ?>
                                        <span class="ws-status-badge inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> En ligne
                                                </span>
                                    <?php else: ?>
                                        <span class="ws-status-badge inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-600 border border-slate-200">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span> Hors ligne
                                                </span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 font-medium text-slate-700 ws-cpu"><?= $cpu ?></td>
                                <td class="px-6 py-4 font-medium text-slate-700 ws-ram"><?= $ram ?></td>
                                <td class="px-6 py-4 text-slate-500 text-xs ws-uptime"><?= $uptime ?></td>
                                <td class="px-6 py-4 text-slate-500 text-xs ws-last-seen"><?= formatIsoDate($device['last_seen_at'] ?? null) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>

<script>
    window.NETOPS_WS_URL = <?= json_encode(WS_BASE_URL . '/ws/dashboard') ?>;
</script>
<script src="js/ws_dashboard.js"></script>
</body>
</html>