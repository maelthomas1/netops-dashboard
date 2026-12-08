document.addEventListener('DOMContentLoaded', () => {
    const cfg = window.DEVICE_CHART_DATA;
    if (!cfg) return;

    const zoomPlugin = window.ChartZoom || window['chartjs-plugin-zoom'];
    if (zoomPlugin && typeof Chart !== 'undefined') {
        Chart.register(zoomPlugin);
    }

    function computeNiceYMax(seriesList) {
        const allValues = seriesList
            .flat()
            .map(Number)
            .filter((v) => !Number.isNaN(v) && Number.isFinite(v));

        const maxVal = allValues.length ? Math.max(...allValues) : 0;

        if (maxVal <= 0) return 1;
        if (maxVal < 0.2) return Number((Math.ceil((maxVal * 1.3) / 0.05) * 0.05).toFixed(2));
        if (maxVal < 1) return Number((Math.ceil((maxVal * 1.3) / 0.1) * 0.1).toFixed(1));
        if (maxVal < 5) return Math.ceil((maxVal * 1.25) / 0.5) * 0.5;
        if (maxVal <= 60) return Math.min(100, Math.ceil((maxVal * 1.25) / 10) * 10);

        return 100;
    }

    function formatPercentTick(value) {
        const num = Number(value);
        if (!Number.isFinite(num)) return '';
        if (Math.abs(num) < 0.005) return '0%';
        if (num < 1) return `${Number(num.toFixed(2))}%`;
        if (num < 10) return `${Number(num.toFixed(1))}%`;
        return `${Math.round(num)}%`;
    }

    function createChartOptions(yMax, forceZeroTick = false) {
        return {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { position: 'top', labels: { usePointStyle: true, boxWidth: 8, font: { size: 11 } } },
                tooltip: {
                    callbacks: {
                        label: (ctx) => `${ctx.dataset.label} : ${ctx.parsed.y} %`
                    }
                },
                zoom: {
                    pan: {
                        enabled: true,
                        mode: 'xy'
                    },
                    zoom: {
                        wheel: {
                            enabled: true
                        },
                        drag: {
                            enabled: true,
                            backgroundColor: 'rgba(79, 70, 229, 0.12)',
                            borderColor: '#4f46e5',
                            borderWidth: 1
                        },
                        pinch: {
                            enabled: true
                        },
                        mode: 'xy'
                    },
                    limits: {
                        y: {
                            min: 0,
                            max: 100
                        }
                    }
                }
            },
            scales: {
                y: {
                    min: 0,
                    max: yMax,
                    afterBuildTicks: forceZeroTick
                        ? (axis) => {
                            const hasZero = axis.ticks.some((t) => Math.abs(Number(t.value)) < 1e-9);
                            if (!hasZero) {
                                axis.ticks.unshift({ value: 0 });
                            }
                        }
                        : undefined,
                    ticks: {
                        callback: (v) => formatPercentTick(v),
                        font: { size: 11 }
                    },
                    grid: { color: '#f1f5f9' }
                },
                x: {
                    ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 10, font: { size: 11 } },
                    grid: { display: false }
                }
            }
        };
    }

    // 1. Graphique Temps Réel (heure en cours)
    const realtimeCtx = document.getElementById('realtimeChart');
    const rtYMax = computeNiceYMax([cfg.realtime.cpu, cfg.realtime.ram]);
    const realtimeChart = realtimeCtx ? new Chart(realtimeCtx, {
        type: 'line',
        data: {
            labels: cfg.realtime.labels,
            datasets: [
                {
                    label: 'CPU (%)',
                    data: cfg.realtime.cpu,
                    borderColor: '#4f46e5',
                    backgroundColor: 'rgba(79, 70, 229, 0.1)',
                    borderWidth: 2,
                    tension: 0.3,
                    fill: true,
                    pointRadius: 2
                },
                {
                    label: 'RAM (%)',
                    data: cfg.realtime.ram,
                    borderColor: '#06b6d4',
                    backgroundColor: 'rgba(6, 182, 212, 0.1)',
                    borderWidth: 2,
                    tension: 0.3,
                    fill: true,
                    pointRadius: 2
                }
            ]
        },
        options: createChartOptions(rtYMax, false)
    }) : null;

    const resetRealtimeBtn = document.getElementById('reset-realtime-zoom');
    if (resetRealtimeBtn && realtimeChart) {
        resetRealtimeBtn.addEventListener('click', () => realtimeChart.resetZoom());
    }

    // 2. Graphique Historique longue durée (12h / 24h / 7j / 30j / 90j)
    const hourlyCtx = document.getElementById('hourlyChart');
    const hrYMax = computeNiceYMax([cfg.hourly.cpu, cfg.hourly.ram]);
    const hourlyChart = hourlyCtx ? new Chart(hourlyCtx, {
        type: 'line',
        data: {
            labels: cfg.hourly.labels,
            datasets: [
                {
                    label: 'CPU Moyen (%)',
                    data: cfg.hourly.cpu,
                    borderColor: '#4f46e5',
                    backgroundColor: 'rgba(79, 70, 229, 0.08)',
                    borderWidth: 2,
                    tension: 0.35,
                    fill: true,
                    pointRadius: 3
                },
                {
                    label: 'RAM Moyenne (%)',
                    data: cfg.hourly.ram,
                    borderColor: '#06b6d4',
                    backgroundColor: 'rgba(6, 182, 212, 0.08)',
                    borderWidth: 2,
                    tension: 0.35,
                    fill: true,
                    pointRadius: 3
                }
            ]
        },
        options: createChartOptions(hrYMax, true)
    }) : null;

    const resetHourlyBtn = document.getElementById('reset-hourly-zoom');
    if (resetHourlyBtn && hourlyChart) {
        resetHourlyBtn.addEventListener('click', () => hourlyChart.resetZoom());
    }

    // 3. Écoute des événements WebSocket pour cette machine précise
    const wsUrl = document.body.dataset.wsUrl;
    if (!wsUrl) return;

    const wsStatusDot = document.getElementById('ws-status-dot');
    const wsStatusText = document.getElementById('ws-status-text');
    const ws = new WebSocket(wsUrl);

    ws.onopen = () => {
        if (wsStatusDot) wsStatusDot.className = 'w-2 h-2 rounded-full bg-emerald-500';
        if (wsStatusText) wsStatusText.textContent = 'WS : Connecté';
    };

    ws.onclose = () => {
        if (wsStatusDot) wsStatusDot.className = 'w-2 h-2 rounded-full bg-rose-500';
        if (wsStatusText) wsStatusText.textContent = 'WS : Déconnecté';
    };

    ws.onmessage = (event) => {
        try {
            const { type, payload } = JSON.parse(event.data);
            if (!payload || payload.device_id !== cfg.deviceId) return;

            if (type === 'device_online') {
                updateDetailStatus(true);
                const ipEl = document.getElementById('live-ip');
                if (ipEl && payload.ip_address) ipEl.textContent = payload.ip_address;
            }

            if (type === 'device_offline') {
                updateDetailStatus(false);
            }

            if (type === 'new_report') {
                updateDetailMetrics(payload);
                pushPointToRealtimeChart(payload);
            }
        } catch (e) {
            console.error(e);
        }
    };

    function pushPointToRealtimeChart(payload) {
        if (!realtimeChart || !payload.send_at) return;

        const date = new Date(payload.send_at);
        const parisHour = parseInt(date.toLocaleTimeString('fr-FR', { timeZone: 'Europe/Paris', hour: '2-digit' }), 10);

        if (parisHour !== cfg.currentHour) {
            cfg.currentHour = parisHour;
            realtimeChart.data.labels = [];
            realtimeChart.data.datasets[0].data = [];
            realtimeChart.data.datasets[1].data = [];
            const hourLabel = document.getElementById('current-hour-label');
            if (hourLabel) hourLabel.textContent = `${String(parisHour).padStart(2, '0')}h00`;
        }

        const cpuVal = Number((payload.metrics?.cpu?.usage_percent ?? 0).toFixed(2));
        const ramVal = Number((payload.metrics?.memory?.usage_percent ?? 0).toFixed(2));

        const timeLabel = date.toLocaleTimeString('fr-FR', {
            timeZone: 'Europe/Paris',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit'
        });

        realtimeChart.data.labels.push(timeLabel);
        realtimeChart.data.datasets[0].data.push(cpuVal);
        realtimeChart.data.datasets[1].data.push(ramVal);
        realtimeChart.options.scales.y.max = computeNiceYMax([
            realtimeChart.data.datasets[0].data,
            realtimeChart.data.datasets[1].data
        ]);
        realtimeChart.update('none');
    }

    function updateDetailMetrics(payload) {
        const cpuPct = payload.metrics?.cpu?.usage_percent;
        const ramPct = payload.metrics?.memory?.usage_percent;

        if (typeof cpuPct === 'number') {
            document.getElementById('live-cpu-percent').textContent = `${cpuPct.toFixed(2)}%`;
            document.getElementById('live-cpu-bar').style.width = `${Math.min(100, Math.max(0, cpuPct))}%`;
        }
        if (typeof ramPct === 'number') {
            document.getElementById('live-ram-percent').textContent = `${ramPct.toFixed(2)}%`;
            document.getElementById('live-ram-bar').style.width = `${Math.min(100, Math.max(0, ramPct))}%`;
        }
        if (typeof payload.metrics?.memory?.used_bytes === 'number') {
            document.getElementById('live-ram-used').textContent = `${formatBytes(payload.metrics.memory.used_bytes)} utilisés`;
        }
        const uptime = payload.metrics?.uptime_seconds ?? payload.uptime_seconds;
        if (typeof uptime === 'number') {
            document.getElementById('live-uptime').textContent = formatUptime(uptime);
        }
    }

    function updateDetailStatus(isOnline) {
        const container = document.querySelector(`[data-device-detail-status="${cfg.deviceId}"]`);
        if (!container) return;
        container.innerHTML = isOnline
            ? '<span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium bg-emerald-50 text-emerald-700 border border-emerald-200"><span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span> En ligne</span>'
            : '<span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-600 border border-slate-200"><span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span> Hors ligne</span>';
    }

    function formatBytes(bytes) {
        const units = ['B', 'KB', 'MB', 'GB', 'TB'];
        bytes = Math.max(Number(bytes) || 0, 0);
        const pow = Math.min(Math.floor((bytes ? Math.log(bytes) : 0) / Math.log(1024)), units.length - 1);
        return `${(bytes / Math.pow(1024, pow)).toFixed(2)} ${units[pow]}`;
    }

    function formatUptime(seconds) {
        seconds = Math.max(0, Math.floor(seconds));
        const d = Math.floor(seconds / 86400);
        const h = Math.floor((seconds % 86400) / 3600);
        const m = Math.floor((seconds % 3600) / 60);
        const s = seconds % 60;
        return [d > 0 ? `${d}j` : '', (h > 0 || d > 0) ? `${h}h` : '', (m > 0 || h > 0 || d > 0) ? `${m}m` : '', `${s}s`].filter(Boolean).join(' ');
    }
});