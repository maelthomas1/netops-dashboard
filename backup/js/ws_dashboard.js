document.addEventListener('DOMContentLoaded', () => {
    const wsUrl = window.NETOPS_WS_URL;
    if (!wsUrl) return;

    let statusDot = document.getElementById('ws-status-dot');
    let statusText = document.getElementById('ws-status-text');
    let kpiTotal = document.getElementById('kpi-total-devices');
    let kpiActive = document.getElementById('kpi-active-devices');
    let tableBody = document.getElementById('devices-table-body');

    let isInventoryPage = window.location.pathname.includes('inventory.php');
    let urlParams = new URLSearchParams(window.location.search);
    let onlineFilter = urlParams.get('online'); // '1', '0', ou null

    let reconnectDelay = 2000;

    function isConnected() {
        if (typeof ws !== 'undefined' && ws && ws instanceof WebSocket && ws.readyState !== WebSocket.CLOSED) {
            return true;
        }
        return false;
    }

    function connect() {
        updateWsBadge('connecting');
        const ws = new WebSocket(wsUrl);

        ws.onopen = () => {
            reconnectDelay = 2000;
            updateWsBadge('connected');
        };

        ws.onclose = () => {
            updateWsBadge('disconnected');
            setTimeout(connect, reconnectDelay);
            reconnectDelay = Math.min(reconnectDelay * 1.5, 15000);
        };

        ws.onerror = () => {
            ws.close();
        };

        ws.onmessage = (event) => {
            try {
                const message = JSON.parse(event.data);
                if (!message || !message.type || !message.payload) return;

                switch (message.type) {
                    case 'device_online':
                        handleDeviceOnline(message.payload);
                        break;
                    case 'device_offline':
                        handleDeviceOffline(message.payload);
                        break;
                    case 'new_report':
                        handleNewReport(message.payload);
                        break;
                }
            } catch (err) {
                console.error('Erreur de parsing JSON WebSocket :', err);
            }
        };
    }

    // --- Gestionnaires d'événements ---

    function handleDeviceOnline(payload) {
        if (!tableBody) return;

        let row = document.getElementById(`device-row-${payload.device_id}`);

        // Si le tableau affichait un message vide, on le retire (sauf si on filtre uniquement les hors ligne)
        const emptyRow = document.getElementById('empty-row');
        if (emptyRow && onlineFilter !== '0') {
            emptyRow.remove();
        }

        // Création dynamique de la ligne si la machine n'était pas présente au chargement PHP
        if (!row) {
            // Sur l'inventaire filtré "Hors ligne", on n'ajoute pas une machine qui passe en ligne
            if (isInventoryPage && onlineFilter === '0') return;

            row = isInventoryPage ? createInventoryRow(payload) : createDashboardRow(payload);
            tableBody.prepend(row);
        } else {
            const ipEl = row.querySelector('.ws-ip');
            if (ipEl && payload.ip_address) ipEl.textContent = payload.ip_address;
        }

        row.dataset.online = '1';
        const badge = row.querySelector('.ws-status-badge');
        if (badge) {
            badge.className = 'ws-status-badge inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium bg-emerald-50 text-emerald-700 border border-emerald-200';
            badge.innerHTML = '<span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> En ligne';
        }

        const lastSeenEl = row.querySelector('.ws-last-seen');
        if (lastSeenEl) {
            lastSeenEl.textContent = formatIsoDate(new Date().toISOString());
        }

        recalculateKpis();
    }

    function handleDeviceOffline(payload) {
        const row = document.getElementById(`device-row-${payload.device_id}`);
        if (!row) return;

        row.dataset.online = '0';
        const badge = row.querySelector('.ws-status-badge');
        if (badge) {
            badge.className = 'ws-status-badge inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-600 border border-slate-200';
            badge.innerHTML = '<span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span> Hors ligne';
        }

        const lastSeenEl = row.querySelector('.ws-last-seen');
        if (lastSeenEl && payload.last_seen_at) {
            lastSeenEl.textContent = formatIsoDate(payload.last_seen_at);
        }

        recalculateKpis();
    }

    function handleNewReport(payload) {
        const row = document.getElementById(`device-row-${payload.device_id}`);
        if (!row) return;

        const cpu = payload.metrics?.cpu?.usage_percent;
        const ram = payload.metrics?.memory?.usage_percent;

        const cpuEl = row.querySelector('.ws-cpu');
        if (cpuEl && typeof cpu === 'number') {
            cpuEl.textContent = `${cpu.toFixed(1)} %`;
        }

        const ramEl = row.querySelector('.ws-ram');
        if (ramEl && typeof ram === 'number') {
            ramEl.textContent = `${ram.toFixed(1)} %`;
        }

        const uptime = payload.metrics?.uptime_seconds ?? payload.uptime_seconds;
        const uptimeEl = row.querySelector('.ws-uptime');
        if (uptimeEl && typeof uptime === 'number') {
            uptimeEl.textContent = formatUptime(uptime);
        }

        const lastSeenEl = row.querySelector('.ws-last-seen');
        if (lastSeenEl && payload.send_at) {
            lastSeenEl.textContent = formatIsoDate(payload.send_at);
        }

        // Flash visuel discret lors de la réception d'un rapport
        row.classList.add('bg-indigo-50/40');
        setTimeout(() => row.classList.remove('bg-indigo-50/40'), 600);
    }

    // --- Création de lignes dynamiques selon la page ---

    function createDashboardRow(payload) {
        const tr = document.createElement('tr');
        tr.id = `device-row-${payload.device_id}`;
        tr.dataset.online = '1';
        tr.className = 'hover:bg-slate-50/80 transition';

        tr.innerHTML = `
            <td class="px-6 py-4">
                <a href="device.php?id=${encodeURIComponent(payload.device_id)}" class="font-semibold text-slate-900 hover:text-indigo-600 transition">
                    ${escapeHtml(payload.hostname || 'Inconnu')}
                </a>
                <div class="text-xs text-slate-400">
                    ${escapeHtml(payload.platform || '')} • <span class="ws-ip">${escapeHtml(payload.ip_address || '')}</span>
                </div>
            </td>
            <td class="px-6 py-4">
                <span class="ws-status-badge inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium bg-emerald-50 text-emerald-700 border border-emerald-200">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> En ligne
                </span>
            </td>
            <td class="px-6 py-4 font-medium text-slate-700 ws-cpu">--</td>
            <td class="px-6 py-4 font-medium text-slate-700 ws-ram">--</td>
            <td class="px-6 py-4 text-slate-500 text-xs ws-uptime">--</td>
            <td class="px-6 py-4 text-slate-500 text-xs ws-last-seen">${formatIsoDate(new Date().toISOString())}</td>
        `;
        return tr;
    }

    function createInventoryRow(payload) {
        const tr = document.createElement('tr');
        tr.id = `device-row-${payload.device_id}`;
        tr.dataset.online = '1';
        tr.className = 'hover:bg-slate-50/80 transition';

        const arch = payload.arch ? ` (${escapeHtml(payload.arch)})` : '';

        tr.innerHTML = `
            <td class="py-4 px-6 font-semibold text-slate-900 flex items-center gap-2.5">
                <i class="fa-solid fa-server text-indigo-500 text-xs"></i>
                ${escapeHtml(payload.hostname || 'Inconnu')}
            </td>
            <td class="py-4 px-6">
                <span class="ws-status-badge inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium bg-emerald-50 text-emerald-700 border border-emerald-200">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> En ligne
                </span>
            </td>
            <td class="py-4 px-6 text-slate-600 text-xs font-mono">
                ${escapeHtml(payload.platform || 'N/A')}${arch}
            </td>
            <td class="py-4 px-6 text-slate-600 font-mono text-xs ws-ip">
                ${escapeHtml(payload.ip_address || 'N/A')}
            </td>
            <td class="py-4 px-6 text-slate-600 text-xs ws-uptime">--</td>
            <td class="py-4 px-6 text-right">
                <a href="device.php?id=${encodeURIComponent(payload.device_id)}"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium bg-indigo-50 text-indigo-600 border border-indigo-100 hover:bg-indigo-100 transition">
                    <i class="fa-solid fa-eye"></i> Consulter
                </a>
            </td>
        `;
        return tr;
    }

    // --- Utilitaires ---

    function recalculateKpis() {
        if (!tableBody) return;
        const rows = tableBody.querySelectorAll('tr[id^="device-row-"]');
        const activeRows = tableBody.querySelectorAll('tr[id^="device-row-"][data-online="1"]');

        if (kpiTotal) kpiTotal.textContent = rows.length;
        if (kpiActive) kpiActive.textContent = activeRows.length;
    }

    function updateWsBadge(state) {
        if (!statusDot || !statusText) return;

        if (state === 'connected') {
            statusDot.className = 'w-2 h-2 rounded-full bg-emerald-500';
            statusText.textContent = 'WS : Connecté';
        } else if (state === 'connecting') {
            statusDot.className = 'w-2 h-2 rounded-full bg-amber-400 animate-pulse';
            statusText.textContent = 'WS : Connexion...';
        } else {
            statusDot.className = 'w-2 h-2 rounded-full bg-rose-500';
            statusText.textContent = 'WS : Déconnecté';
        }
    }

    function formatUptime(seconds) {
        seconds = Math.max(0, Math.floor(seconds));
        const days = Math.floor(seconds / 86400);
        const hours = Math.floor((seconds % 86400) / 3600);
        const minutes = Math.floor((seconds % 3600) / 60);
        const secs = seconds % 60;

        const parts = [];
        if (days > 0) parts.push(`${days}j`);
        if (hours > 0 || days > 0) parts.push(`${hours}h`);
        if (minutes > 0 || hours > 0 || days > 0) parts.push(`${minutes}m`);
        parts.push(`${secs}s`);
        return parts.join(' ');
    }

    function formatIsoDate(isoString) {
        if (!isoString) return 'N/A';
        const date = new Date(isoString);
        if (isNaN(date.getTime())) return isoString;

        return date.toLocaleString('fr-FR', {
            timeZone: 'Europe/Paris',
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit'
        }).replace(',', '');
    }

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    if (isConnected()) {
        updateWsBadge('connected');
        return;
    }

    connect();
});