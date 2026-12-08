<?php
require_once 'includes/api_client.php';

// Gestion du filtre : null (Toutes), true (En ligne), false (Hors ligne)
$filterParam = $_GET['online'] ?? null;
$onlineFilter = match ($filterParam) {
    '1', 'true'  => true,
    '0', 'false' => false,
    default      => null,
};

$devices = getDevicesData($onlineFilter);
$reports = getReportsData();

// Indexer le dernier rapport connu par device_id en 1 seul appel API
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
    <title>Inventaire du Parc - NetOps</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>

<body data-ws-url="<?= htmlspecialchars(WS_BASE_URL . '/ws/dashboard') ?>" class="bg-slate-50 text-slate-800 font-sans antialiased h-full flex">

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
            <a href="index.php"
               class="flex items-center gap-3 px-4 py-2.5 rounded-lg text-sm font-medium text-slate-600 hover:bg-slate-100 transition">
                <i class="fa-solid fa-chart-pie w-5 text-slate-400"></i> Tableau de bord
            </a>
            <a href="inventory.php"
               class="flex items-center gap-3 px-4 py-2.5 rounded-lg text-sm font-medium bg-indigo-50 text-indigo-600 border border-indigo-100">
                <i class="fa-solid fa-desktop w-5 text-indigo-500"></i> Inventaire
            </a>
        </nav>
    </div>
    <div class="p-4 border-t border-slate-100 text-xs text-slate-500 bg-slate-50/50">
        <span>NetOps v0.1</span>
    </div>
</aside>

<!-- Main Wrapper -->
<div class="flex-1 flex flex-col min-h-screen overflow-y-auto">
    <header
            class="h-16 bg-white/80 backdrop-blur border-b border-slate-200 px-6 flex justify-between items-center sticky top-0 z-10 shadow-xs">
        <h1 class="text-sm font-semibold text-slate-800">Inventaire des équipements</h1>
        <div class="flex items-center gap-3">
            <div class="flex items-center gap-1.5 text-xs">
                <a href="inventory.php" class="px-3 py-1.5 rounded-lg font-medium <?= $onlineFilter === null ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' ?> transition">
                    Toutes
                </a>
                <a href="inventory.php?online=1" class="px-3 py-1.5 rounded-lg font-medium <?= $onlineFilter === true ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' ?> transition">
                    En ligne
                </a>
                <a href="inventory.php?online=0" class="px-3 py-1.5 rounded-lg font-medium <?= $onlineFilter === false ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' ?> transition">
                    Hors ligne
                </a>
            </div>
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-medium bg-slate-100 text-slate-600 border border-slate-200">
                <span id="ws-status-dot" class="w-2 h-2 rounded-full bg-amber-400"></span>
                <span id="ws-status-text">WS : Connexion...</span>
            </div>
        </div>
    </header>

    <main class="max-w-7xl w-full mx-auto p-6 md:p-8 space-y-6">
        <div class="bg-white border border-slate-200 rounded-xl shadow-xs overflow-hidden">
            <div class="p-6 border-b border-slate-200 bg-slate-50/50 flex justify-between items-center">
                <h3 class="text-sm font-bold text-slate-800">Liste des machines enregistrées</h3>
                <span class="text-xs text-slate-500 font-medium"><?= count($devices) ?> affichée(s)</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                    <tr
                            class="border-b border-slate-200 text-[11px] font-semibold text-slate-500 uppercase tracking-wider bg-slate-50">
                        <th class="py-3 px-6">Hostname</th>
                        <th class="py-3 px-6">État</th>
                        <th class="py-3 px-6">OS / Plateforme</th>
                        <th class="py-3 px-6">Adresse IP</th>
                        <th class="py-3 px-6">Uptime</th>
                        <th class="py-3 px-6 text-right">Actions</th>
                    </tr>
                    </thead>
                    <tbody id="devices-table-body" class="divide-y divide-slate-100 text-sm">
                    <?php if (empty($devices)): ?>
                        <tr id="empty-row">
                            <td colspan="6" class="py-8 px-6 text-center text-slate-400">
                                Aucune machine ne correspond à ce filtre.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($devices as $dev):
                            $id       = htmlspecialchars($dev['id']);
                            $report   = $latestReportsByDevice[$dev['id']] ?? null;
                            $isOnline = !empty($dev['is_online']);
                            $uptime = isset($report['metrics']['uptime_seconds']) ? formatUptime((int)$report['metrics']['uptime_seconds']) : '--';
                            ?>
                            <tr id="device-row-<?= $id ?>" data-online="<?= $isOnline ? '1' : '0' ?>" class="hover:bg-slate-50/80 transition">
                                <td class="py-4 px-6 font-semibold text-slate-900 flex items-center gap-2.5">
                                    <i class="fa-solid fa-server text-indigo-500 text-xs"></i>
                                    <?= htmlspecialchars($dev['hostname'] ?? 'Inconnu') ?>
                                </td>
                                <td class="py-4 px-6">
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
                                <td class="py-4 px-6 text-slate-600 text-xs font-mono">
                                    <?= htmlspecialchars($dev['platform'] ?? 'N/A') ?> (<?= htmlspecialchars($dev['arch'] ?? '') ?>)
                                </td>
                                <td class="py-4 px-6 text-slate-600 font-mono text-xs ws-ip">
                                    <?= htmlspecialchars($dev['ip_address'] ?? 'N/A') ?>
                                </td>
                                <td class="py-4 px-6 text-slate-600 text-xs ws-uptime">
                                    <?= $uptime ?>
                                </td>
                                <td class="py-4 px-6 text-right">
                                    <a href="device.php?id=<?= urlencode($dev['id']) ?>"
                                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium bg-indigo-50 text-indigo-600 border border-indigo-100 hover:bg-indigo-100 transition">
                                        <i class="fa-solid fa-eye"></i> Consulter
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>

<script src="js/ws_dashboard.js"></script>
</body>

</html>