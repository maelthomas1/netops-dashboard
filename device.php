<?php
require_once 'includes/api_client.php';

$deviceId = $_GET['id'] ?? '';
$device = getDeviceById($deviceId);

if (!$device) {
    die("Erreur : Machine introuvable ou ID invalide. <a href='inventory.php'>Retour à l'inventaire</a>");
}

// 1. Récupération des rapports fins (heure en cours) et des moyennes horaires
$deviceReports  = getReportsByDeviceId($deviceId);
$deviceAverages = getAveragesByDeviceId($deviceId);

$report = $deviceReports[0] ?? null;

// 2. Inspection d'un rapport spécifique depuis la liste déjà récupérée
$inspectedReport = null;
if (isset($_GET['report_id']) && $_GET['report_id'] !== '') {
    $targetId = (int) $_GET['report_id'];
    foreach ($deviceReports as $r) {
        if ((int)($r['id'] ?? 0) === $targetId) {
            $inspectedReport = $r;
            break;
        }
    }
}

// 3. Filtrage des rapports de l'heure en cours (ex: 10h00 -> 10h20 en heure de Paris)
$tz = new DateTimeZone('Europe/Paris');
$nowParis = new DateTime('now', $tz);
$currentHourStart = (clone $nowParis)->setTime((int)$nowParis->format('H'), 0, 0);

$currentHourReports = array_filter($deviceReports, function ($r) use ($tz, $currentHourStart) {
    if (empty($r['send_at'])) return false;
    try {
        $dt = new DateTime($r['send_at']);
        $dt->setTimezone($tz);
        return $dt >= $currentHourStart;
    } catch (Exception $e) {
        return false;
    }
});

// Tri chronologique (du plus ancien au plus récent) pour le graphique temps réel
usort($currentHourReports, fn($a, $b) => strtotime($a['send_at']) <=> strtotime($b['send_at']));

// Préparation des séries JSON temps réel pour Chart.js
$realtimeChartData = [
    'labels' => [],
    'cpu'    => [],
    'ram'    => [],
];
foreach ($currentHourReports as $r) {
    $dt = (new DateTime($r['send_at']))->setTimezone($tz);
    $realtimeChartData['labels'][] = $dt->format('H:i:s');
    $realtimeChartData['cpu'][]    = round((float)($r['metrics']['cpu']['usage_percent'] ?? 0), 2);
    $realtimeChartData['ram'][]    = round((float)($r['metrics']['memory']['usage_percent'] ?? 0), 2);
}

// 4. Gestion de la période et agrégation des moyennes (12h / 24h / 7j / 30j / 90j)
$rangeConfig = [
    '12h' => [
        'label'    => '12h',
        'subtitle' => 'Moyennes horaires CPU & RAM (12 dernières heures)',
        'unit'     => 'h',
        'modify'   => '-12 hours',
        'groupBy'  => 'hour',
    ],
    '24h' => [
        'label'    => '24h',
        'subtitle' => 'Moyennes horaires CPU & RAM (24 dernières heures)',
        'unit'     => 'h',
        'modify'   => '-24 hours',
        'groupBy'  => 'hour',
    ],
    '7d' => [
        'label'    => '7 jours',
        'subtitle' => 'Moyennes horaires CPU & RAM (7 derniers jours)',
        'unit'     => 'h',
        'modify'   => '-7 days',
        'groupBy'  => 'hour',
    ],
    '30d' => [
        'label'    => '30 jours',
        'subtitle' => 'Moyennes journalières CPU & RAM (30 derniers jours)',
        'unit'     => 'j',
        'modify'   => '-30 days',
        'groupBy'  => 'day',
    ],
    '90d' => [
        'label'    => '90 jours',
        'subtitle' => 'Moyennes journalières CPU & RAM (90 derniers jours)',
        'unit'     => 'j',
        'modify'   => '-90 days',
        'groupBy'  => 'day',
    ],
];

$range = $_GET['range'] ?? '30d';
if (!isset($rangeConfig[$range])) {
    $range = '30d';
}

$cutoff = (clone $nowParis)->modify($rangeConfig[$range]['modify']);

// Tri chronologique (du plus ancien au plus récent)
$sortedAverages = $deviceAverages;
usort($sortedAverages, fn($a, $b) => strtotime($a['period_start']) <=> strtotime($b['period_start']));

// Filtrage sur la plage sélectionnée
$filteredAverages = array_filter($sortedAverages, function ($avg) use ($tz, $cutoff) {
    if (empty($avg['period_start'])) {
        return false;
    }
    try {
        $dt = (new DateTime($avg['period_start']))->setTimezone($tz);
        return $dt >= $cutoff;
    } catch (Exception $e) {
        return false;
    }
});

// Préparation des séries JSON historiques pour Chart.js
$hourlyChartData = [
    'labels' => [],
    'cpu'    => [],
    'ram'    => [],
];

$groupBy = $rangeConfig[$range]['groupBy'];

if ($groupBy === 'hour') {
    foreach ($filteredAverages as $avg) {
        $dt = (new DateTime($avg['period_start']))->setTimezone($tz);
        $hourlyChartData['labels'][] = $dt->format('d/m H\h');
        $hourlyChartData['cpu'][]    = round((float)($avg['cpu_usage_percent'] ?? 0), 4);
        $hourlyChartData['ram'][]    = round((float)($avg['mem_usage_percent'] ?? 0), 2);
    }
} else { // 'day'
    $buckets = [];
    foreach ($filteredAverages as $avg) {
        $dt = (new DateTime($avg['period_start']))->setTimezone($tz);
        $key = $dt->format('Y-m-d');

        if (!isset($buckets[$key])) {
            $buckets[$key] = [
                'label' => $dt->format('d/m'),
                'cpu'   => [],
                'ram'   => [],
            ];
        }
        $buckets[$key]['cpu'][] = (float)($avg['cpu_usage_percent'] ?? 0);
        $buckets[$key]['ram'][] = (float)($avg['mem_usage_percent'] ?? 0);
    }

    foreach ($buckets as $bucket) {
        $hourlyChartData['labels'][] =$bucket['label'];
        $hourlyChartData['cpu'][]    = round(array_sum($bucket['cpu']) / count($bucket['cpu']), 4);$hourlyChartData['ram'][]    = round(array_sum($bucket['ram']) / count($bucket['ram']), 2);
    }
}

$metrics  =$report['metrics'] ?? [];
$cpu      =$metrics['cpu'] ?? [];
$mem      =$metrics['memory'] ?? [];
$disks    =$metrics['disk'] ?? [];
$isOnline = !empty($device['is_online']);
?>
<!DOCTYPE html>
<html lang="fr" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Détail - <?= htmlspecialchars($device['hostname'] ?? 'Inconnu') ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-zoom@2.0.1/dist/chartjs-plugin-zoom.min.js"></script>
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
            <a href="index.php" class="flex items-center gap-3 px-4 py-2.5 rounded-lg text-sm font-medium text-slate-600 hover:bg-slate-100 transition">
                <i class="fa-solid fa-chart-pie w-5 text-slate-400"></i> Tableau de bord
            </a>
            <a href="inventory.php" class="flex items-center gap-3 px-4 py-2.5 rounded-lg text-sm font-medium bg-indigo-50 text-indigo-600 border border-indigo-100">
                <i class="fa-solid fa-desktop w-5 text-indigo-500"></i> Inventaire
            </a>
        </nav>
    </div>
    <div class="p-4 border-t border-slate-100 text-xs text-slate-500 bg-slate-50/50">
        <span>Agent v<?= htmlspecialchars($device['agent_version'] ?? '0.1.0') ?></span>
    </div>
</aside>

<!-- Main Wrapper -->
<div class="flex-1 flex flex-col min-h-screen overflow-y-auto" data-live-device-id="<?= htmlspecialchars($device['id']) ?>">
    <header class="h-16 bg-white/80 backdrop-blur border-b border-slate-200 px-6 flex justify-between items-center sticky top-0 z-10 shadow-xs">
        <div class="flex items-center gap-3">
            <a href="inventory.php" class="text-slate-400 hover:text-slate-700 text-sm"><i class="fa-solid fa-arrow-left"></i> Retour</a>
            <span class="text-slate-300">/</span>
            <h1 class="text-sm font-semibold text-slate-800"><?= htmlspecialchars($device['hostname'] ?? '') ?></h1>
        </div>
        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-medium bg-slate-100 text-slate-600 border border-slate-200">
            <span id="ws-status-dot" class="w-2 h-2 rounded-full bg-amber-400"></span>
            <span id="ws-status-text">WS : Connexion...</span>
        </div>
    </header>

    <main class="max-w-7xl w-full mx-auto p-6 md:p-8 space-y-6">
        <!-- Fiche d'identité Machine -->
        <div class="bg-white border border-slate-200 rounded-xl p-6 shadow-xs flex flex-col lg:flex-row justify-between items-start lg:items-center gap-6">
            <div>
                <div class="flex items-center gap-3">
                    <h2 class="text-xl font-bold text-slate-900"><?= htmlspecialchars($device['hostname'] ?? '') ?></h2>
                    <span data-device-detail-status="<?= htmlspecialchars($device['id']) ?>">
                            <?php if ($isOnline): ?>
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium bg-emerald-50 text-emerald-700 border border-emerald-200">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span> En ligne
                                </span>
                            <?php else: ?>
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-600 border border-slate-200">
                                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span> Hors ligne
                                </span>
                            <?php endif; ?>
                        </span>
                </div>
                <p class="text-xs text-slate-500 mt-1 font-mono"><?= htmlspecialchars($device['platform'] ?? 'N/A') ?> — Arch: <?= htmlspecialchars($device['arch'] ?? 'N/A') ?></p>
            </div>

            <div class="grid grid-cols-2 gap-6 w-full lg:w-auto border-t lg:border-t-0 lg:border-l border-slate-100 pt-4 lg:pt-0 lg:pl-6">
                <div>
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 block">Adresse IP</span>
                    <span id="live-ip" class="text-sm font-mono font-medium text-slate-700"><?= htmlspecialchars($device['ip_address'] ?? 'N/A') ?></span>
                </div>
                <div>
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 block">Uptime</span>
                    <span id="live-uptime" class="text-sm font-medium text-slate-700"><?= formatUptime((int)($report['metrics']['uptime_seconds'] ?? 0)) ?></span>
                </div>
            </div>
        </div>

        <!-- Grille des Ressources Instantanées (CPU & RAM) -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <!-- CPU Card -->
            <div class="bg-white border border-slate-200 rounded-xl p-6 shadow-xs">
                <div class="flex justify-between items-center mb-4">
                    <div class="flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-lg bg-indigo-50 flex items-center justify-center text-indigo-600"><i class="fa-solid fa-microchip"></i></div>
                        <h3 class="text-sm font-semibold text-slate-800">Processeur (CPU)</h3>
                    </div>
                    <span id="live-cpu-cores" class="text-xs font-mono bg-slate-100 px-2.5 py-1 rounded-md text-slate-600 border border-slate-200"><?= (int)($cpu['cores'] ?? ($device['cpu_cores'] ?? 1)) ?> Cœurs</span>
                </div>
                <div class="flex justify-between items-end mb-2">
                    <span id="live-cpu-percent" class="text-2xl font-bold text-slate-900"><?= round((float)($cpu['usage_percent'] ?? 0), 2) ?>%</span>
                    <span class="text-xs text-slate-500">Charge instantanée</span>
                </div>
                <div class="w-full bg-slate-100 h-2 rounded-full overflow-hidden">
                    <div id="live-cpu-bar" class="bg-indigo-600 h-full rounded-full transition-all duration-500" style="width: <?= min(100, max(0, (float)($cpu['usage_percent'] ?? 0))) ?>%"></div>
                </div>
            </div>

            <!-- RAM Card -->
            <div class="bg-white border border-slate-200 rounded-xl p-6 shadow-xs">
                <div class="flex justify-between items-center mb-4">
                    <div class="flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-lg bg-cyan-50 flex items-center justify-center text-cyan-600"><i class="fa-solid fa-memory"></i></div>
                        <h3 class="text-sm font-semibold text-slate-800">Mémoire Vive (RAM)</h3>
                    </div>
                    <span id="live-ram-total" class="text-xs font-mono bg-slate-100 px-2.5 py-1 rounded-md text-slate-600 border border-slate-200"><?= formatBytes($mem['total_bytes'] ?? 0) ?></span>
                </div>
                <div class="flex justify-between items-end mb-2">
                    <span id="live-ram-percent" class="text-2xl font-bold text-slate-900"><?= round((float)($mem['usage_percent'] ?? 0), 2) ?>%</span>
                    <span id="live-ram-used" class="text-xs text-slate-500"><?= formatBytes($mem['used_bytes'] ?? 0) ?> utilisés</span>
                </div>
                <div class="w-full bg-slate-100 h-2 rounded-full overflow-hidden">
                    <div id="live-ram-bar" class="bg-cyan-500 h-full rounded-full transition-all duration-500" style="width: <?= min(100, max(0, (float)($mem['usage_percent'] ?? 0))) ?>%"></div>
                </div>
            </div>
        </div>

        <!-- Graphiques : Heure en cours (Temps réel) & Historique des moyennes -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- Graphique 1 : Heure en cours -->
            <div class="bg-white border border-slate-200 rounded-xl p-6 shadow-xs">
                <div class="flex justify-between items-center gap-2 mb-4">
                    <div>
                        <h3 class="text-sm font-semibold text-slate-800">Activité temps réel (heure en cours)</h3>
                        <p class="text-xs text-slate-400">Depuis <span id="current-hour-label"><?= $currentHourStart->format('H\h00') ?></span> jusqu'à maintenant • Glisser ou molette pour zoomer</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" id="reset-realtime-zoom" class="text-xs px-2.5 py-1 rounded-md bg-slate-100 text-slate-600 hover:bg-slate-200 transition" title="Réinitialiser le zoom">
                            <i class="fa-solid fa-magnifying-glass-minus"></i> Reset
                        </button>
                        <span class="inline-flex items-center gap-1.5 text-[11px] font-medium px-2.5 py-1 rounded-full bg-indigo-50 text-indigo-600">
                            <span class="w-1.5 h-1.5 rounded-full bg-indigo-500 animate-ping"></span> Live
                        </span>
                    </div>
                </div>
                <div class="relative h-64">
                    <canvas id="realtimeChart"></canvas>
                </div>
            </div>

            <!-- Graphique 2 : Historique des moyennes (12h / 24h / 7j / 30j / 90j) -->
            <div class="bg-white border border-slate-200 rounded-xl p-6 shadow-xs">
                <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3 mb-4">
                    <div>
                        <h3 class="text-sm font-semibold text-slate-800">Historique des moyennes</h3>
                        <p class="text-xs text-slate-400"><?= htmlspecialchars($rangeConfig[$range]['subtitle']) ?> • Glisser ou molette pour zoomer</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5 text-xs">
                        <?php foreach ($rangeConfig as $key =>$cfg): ?>
                            <a href="device.php?id=<?= urlencode($device['id']) ?>&range=<?=$key ?>"
                               class="px-2.5 py-1 rounded-md font-medium transition <?= $range ===$key ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' ?>">
                                <?= htmlspecialchars($cfg['label']) ?>
                            </a>
                        <?php endforeach; ?>
                        <button type="button" id="reset-hourly-zoom" class="px-2.5 py-1 rounded-md font-medium bg-slate-100 text-slate-600 hover:bg-slate-200 transition" title="Réinitialiser le zoom">
                            <i class="fa-solid fa-magnifying-glass-minus"></i> Reset
                        </button>
                        <span class="text-xs font-mono text-slate-400 bg-slate-100 px-2.5 py-1 rounded-md">
                            <?= count($hourlyChartData['labels']) ?><?= htmlspecialchars($rangeConfig[$range]['unit']) ?>
                        </span>
                    </div>
                </div>
                <div class="relative h-64">
                    <canvas id="hourlyChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Tableau Stockage / Disques -->
        <?php if (!empty($disks) && is_array($disks)): ?>
            <div class="bg-white border border-slate-200 rounded-xl shadow-xs overflow-hidden">
                <div class="p-6 border-b border-slate-200 flex justify-between items-center bg-slate-50/50">
                    <div class="flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-lg bg-amber-50 flex items-center justify-center text-amber-600"><i class="fa-solid fa-hard-drive"></i></div>
                        <h3 class="text-sm font-semibold text-slate-800">Disques & Stockage</h3>
                    </div>
                    <span class="text-xs text-slate-500 font-medium"><?= count($disks) ?> volumes détectés</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                        <tr class="border-b border-slate-200 text-[11px] font-semibold text-slate-500 uppercase tracking-wider bg-slate-50">
                            <th class="py-3 px-6">Point de montage</th>
                            <th class="py-3 px-6">Utilisation</th>
                            <th class="py-3 px-6">Espace utilisé</th>
                            <th class="py-3 px-6">Capacité totale</th>
                        </tr>
                        </thead>
                        <tbody id="live-disks-tbody" class="divide-y divide-slate-100 text-sm">
                        <?php foreach ($disks as$disk): ?>
                            <tr class="hover:bg-slate-50/80 transition">
                                <td class="py-4 px-6 font-mono font-medium text-slate-700 flex items-center gap-2.5">
                                    <i class="fa-solid fa-folder-open text-slate-400 text-xs"></i>
                                    <?= htmlspecialchars($disk['mount_point'] ?? 'N/A') ?>
                                </td>
                                <td class="py-4 px-6">
                                    <div class="flex items-center gap-3">
                                        <div class="w-28 bg-slate-100 h-2 rounded-full overflow-hidden">
                                            <div class="bg-amber-500 h-full rounded-full" style="width: <?= min(100, max(0, (float)($disk['usage_percent'] ?? 0))) ?>%"></div>
                                        </div>
                                        <span class="text-xs font-mono font-semibold text-slate-700"><?= round((float)($disk['usage_percent'] ?? 0), 2) ?>%</span>
                                    </div>
                                </td>
                                <td class="py-4 px-6 text-slate-600 font-mono text-xs"><?= formatBytes($disk['used_bytes'] ?? 0) ?></td>
                                <td class="py-4 px-6 text-slate-500 font-mono text-xs"><?= formatBytes($disk['total_bytes'] ?? 0) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <!-- Bloc JSON si un rapport a été inspecté -->
        <?php if ($inspectedReport): ?>
            <div class="bg-white border border-indigo-200 rounded-xl shadow-xs overflow-hidden">
                <div class="p-4 border-b border-indigo-100 bg-indigo-50/50 flex justify-between items-center">
                    <div class="flex items-center gap-2 text-sm font-semibold text-indigo-900">
                        <i class="fa-solid fa-code text-indigo-600"></i>
                        <span>Détail JSON — Rapport #<?= (int)$inspectedReport['id'] ?></span>
                    </div>
                    <a href="device.php?id=<?= urlencode($device['id']) ?>&range=<?= urlencode($range) ?>" class="text-xs text-slate-500 hover:text-slate-800">
                        <i class="fa-solid fa-xmark"></i> Fermer
                    </a>
                </div>
                <pre class="p-4 bg-slate-900 text-emerald-400 text-xs font-mono overflow-x-auto"><?= htmlspecialchars(json_encode($inspectedReport, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?></pre>
            </div>
        <?php endif; ?>

        <!-- Historique des rapports de la machine -->
        <div class="bg-white border border-slate-200 rounded-xl shadow-xs overflow-hidden">
            <div class="p-6 border-b border-slate-200 flex justify-between items-center bg-slate-50/50">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-lg bg-indigo-50 flex items-center justify-center text-indigo-600"><i class="fa-solid fa-clock-rotate-left"></i></div>
                    <h3 class="text-sm font-semibold text-slate-800">Historique des rapports récents</h3>
                </div>
                <span id="reports-count-badge" class="text-xs text-slate-500 font-medium"><?= count($deviceReports) ?> rapports</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                    <tr class="border-b border-slate-200 text-[11px] font-semibold text-slate-500 uppercase tracking-wider bg-slate-50">
                        <th class="py-3 px-6">ID</th>
                        <th class="py-3 px-6">Reçu le</th>
                        <th class="py-3 px-6">Uptime</th>
                        <th class="py-3 px-6">CPU</th>
                        <th class="py-3 px-6">RAM</th>
                        <th class="py-3 px-6 text-right">Détail</th>
                    </tr>
                    </thead>
                    <tbody id="live-reports-tbody" class="divide-y divide-slate-100 text-sm">
                    <?php if (empty($deviceReports)): ?>
                        <tr id="empty-reports-row">
                            <td colspan="6" class="py-6 px-6 text-center text-xs text-slate-400">Aucun rapport enregistré pour cette machine.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($deviceReports as$rep): ?>
                            <tr class="hover:bg-slate-50/80 transition">
                                <td class="py-3.5 px-6 font-mono text-xs font-semibold text-slate-700">#<?= (int)$rep['id'] ?></td>
                                <td class="py-3.5 px-6 text-xs text-slate-600"><?= formatIsoDate($rep['send_at'] ?? null) ?></td>
                                <td class="py-3.5 px-6 text-xs text-slate-600"><?= formatUptime((int)($rep['metrics']['uptime_seconds'] ?? 0)) ?></td>
                                <td class="py-3.5 px-6 font-mono text-xs font-medium text-indigo-600"><?= round((float)($rep['metrics']['cpu']['usage_percent'] ?? 0), 2) ?>%</td>
                                <td class="py-3.5 px-6 font-mono text-xs font-medium text-cyan-600"><?= round((float)($rep['metrics']['memory']['usage_percent'] ?? 0), 2) ?>%</td>
                                <td class="py-3.5 px-6 text-right">
                                    <a href="device.php?id=<?= urlencode($device['id']) ?>&range=<?= urlencode($range) ?>&report_id=<?= (int)$rep['id'] ?>"
                                       class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-medium bg-slate-100 text-slate-700 hover:bg-indigo-50 hover:text-indigo-600 transition">
                                        <i class="fa-solid fa-code"></i> JSON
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

<script>
    // Données initiales injectées par PHP pour Chart.js
    window.DEVICE_CHART_DATA = {
        deviceId: <?= json_encode($device['id']) ?>,
        currentHour: <?= (int)$nowParis->format('H') ?>,
        range: <?= json_encode($range) ?>,
        realtime: <?= json_encode($realtimeChartData) ?>,
        hourly: <?= json_encode($hourlyChartData) ?>
    };
</script>
<script src="js/device_charts.js"></script>
</body>
</html>