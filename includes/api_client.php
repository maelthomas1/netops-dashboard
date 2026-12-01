<?php

const API_SERVER_HOST = 'localhost:8080';
const API_BASE_URL = 'http://' . API_SERVER_HOST;
const WS_BASE_URL = 'ws://' . API_SERVER_HOST;

function callApi(string $endpoint): ?array {
    $ch = curl_init(API_BASE_URL . $endpoint);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode < 200 || $httpCode >= 300 || $response === false) {
        return null;
    }

    $decoded = json_decode($response, true);
    return is_array($decoded) ? $decoded : null;
}

// GET /health
function getHealthStatus(): bool {
    $data = callApi('/health');
    return is_array($data) && (($data['status'] ?? '') === 'ok');
}

// GET /api/devices ou GET /api/devices?online=true|false
function getDevicesData(?bool $online = null): array {
    $endpoint = '/api/devices';
    if ($online !== null) {
        $endpoint .= '?online=' . ($online ? 'true' : 'false');
    }

    $devices = callApi($endpoint);
    return is_array($devices) ? $devices : [];
}

function getOnlineDevicesData(): array {
    return getDevicesData(true);
}

function getOfflineDevicesData(): array {
    return getDevicesData(false);
}

// GET /api/devices/{id}
function getDeviceById(string $deviceId): ?array {
    if ($deviceId === '') {
        return null;
    }
    return callApi('/api/devices/' . urlencode($deviceId));
}

// GET /api/reports
function getReportsData(): array {
    $reports = callApi('/api/reports');
    return is_array($reports) ? $reports : [];
}

// GET /api/reports/{device_id} (historique récent des rapports d'une machine)
function getReportsByDeviceId(string $deviceId): array {
    if ($deviceId === '') {
        return [];
    }
    $reports = callApi('/api/reports/' . urlencode($deviceId));
    return is_array($reports) ? $reports : [];
}

// Dernier rapport d'une machine
function getLatestReportByDeviceId(string $deviceId): ?array {
    $reports = getReportsByDeviceId($deviceId);
    return $reports[0] ?? null;
}

// GET /api/reports/averages (ensemble des moyennes horaires)
function getAveragesData(): array {
    $averages = callApi('/api/reports/average');
    return is_array($averages) ? $averages : [];
}

// GET /api/reports/averages/{device_id} (historique longue durée des moyennes horaires d'une machine)
function getAveragesByDeviceId(string $deviceId): array {
    if ($deviceId === '') {
        return [];
    }
    $averages = callApi('/api/reports/average/' . urlencode($deviceId));
    return is_array($averages) ? $averages : [];
}

// Fonctions de formatage
function formatBytes(int|float $bytes, int $precision = 2): string {
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $bytes = max((float)$bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    $bytes /= pow(1024, $pow);
    return round($bytes, $precision) . ' ' . $units[$pow];
}

function formatUptime(int $seconds): string {
    $seconds = max(0, $seconds);
    $days = floor($seconds / 86400);
    $hours = floor(($seconds % 86400) / 3600);
    $minutes = floor(($seconds % 3600) / 60);
    $secs = $seconds % 60;

    $parts = [];
    if ($days > 0) {
        $parts[] = "{$days}j";
    }
    if ($hours > 0 || $days > 0) {
        $parts[] = "{$hours}h";
    }
    if ($minutes > 0 || $hours > 0 || $days > 0) {
        $parts[] = "{$minutes}m";
    }
    $parts[] = "{$secs}s";

    return implode(' ', $parts);
}

function formatIsoDate(?string $isoString): string {
    if (!$isoString) {
        return 'N/A';
    }
    try {
        $dt = new DateTime($isoString);
        $dt->setTimezone(new DateTimeZone('Europe/Paris'));
        return $dt->format('d/m/Y H:i:s');
    } catch (Exception $e) {
        return htmlspecialchars($isoString);
    }
}