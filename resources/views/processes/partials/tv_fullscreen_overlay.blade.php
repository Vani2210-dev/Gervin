{{-- Shared Full-Screen TV Overlay for all /processes/* tables --}}
@once
<style>
    #processTvOverlay {
        font-family: inherit;
    }
    #processTvOverlay.tv-theme-light {
        background-color: #f1f5f9;
        color: #0f172a;
    }
    #processTvOverlay.tv-theme-dark {
        background-color: #020617;
        color: #f8fafc;
    }
    #processTvOverlay.tv-theme-dark .tv-table-card {
        background-color: #0f172a !important;
        border-color: #1e293b !important;
    }
    #processTvOverlay.tv-theme-dark table thead tr th {
        background-color: #1e293b !important;
        color: #e2e8f0 !important;
        border-color: #334155 !important;
    }
    #processTvOverlay.tv-theme-dark table tbody tr {
        background-color: #0f172a !important;
        color: #f1f5f9 !important;
        border-color: #1e293b !important;
    }
    #processTvOverlay.tv-theme-dark table tbody tr[style*="inset"] {
        background-color: rgba(245, 158, 11, 0.16) !important;
    }
    #processTvOverlay.tv-theme-dark table tbody td {
        color: #f8fafc !important;
    }

    /* Bỏ khung bọc pill/border cho số & mã trên Màn hình TV để chữ to, màu đậm rõ nét */
    #processTvOverlay table tbody td span,
    #processTvOverlay table tbody td a {
        background-color: transparent !important;
        border: none !important;
        border-radius: 0 !important;
        padding: 0 !important;
        min-width: 0 !important;
        box-shadow: none !important;
        line-height: 1.15 !important;
    }
    #processTvOverlay.tv-theme-light table tbody td a {
        color: #1d4ed8 !important;
        font-weight: 900 !important;
    }
    #processTvOverlay.tv-theme-dark table tbody td a {
        color: #60a5fa !important;
        font-weight: 900 !important;
    }
    #processTvOverlay.tv-theme-light table tbody td [data-role="total"] {
        color: #0f172a !important;
        font-weight: 900 !important;
    }
    #processTvOverlay.tv-theme-dark table tbody td [data-role="total"] {
        color: #f8fafc !important;
        font-weight: 900 !important;
    }
    #processTvOverlay.tv-theme-light table tbody td [data-role="scanned"],
    #processTvOverlay.tv-theme-light table tbody td [class*="text-emerald-"],
    #processTvOverlay.tv-theme-light table tbody td [class*="text-success-"] {
        color: #047857 !important;
        font-weight: 900 !important;
    }
    #processTvOverlay.tv-theme-dark table tbody td [data-role="scanned"],
    #processTvOverlay.tv-theme-dark table tbody td [class*="text-emerald-"],
    #processTvOverlay.tv-theme-dark table tbody td [class*="text-success-"] {
        color: #34d399 !important;
        font-weight: 900 !important;
    }
    #processTvOverlay.tv-theme-light table tbody td [data-role="unscanned"],
    #processTvOverlay.tv-theme-light table tbody td [class*="text-amber-"] {
        color: #c2410c !important;
        font-weight: 900 !important;
    }
    #processTvOverlay.tv-theme-dark table tbody td [data-role="unscanned"],
    #processTvOverlay.tv-theme-dark table tbody td [class*="text-amber-"] {
        color: #fbbf24 !important;
        font-weight: 900 !important;
    }
    #processTvOverlay.tv-theme-light table tbody td [data-role="unscanned"].text-neutral-400 {
        color: #94a3b8 !important;
    }
    #processTvOverlay.tv-theme-dark table tbody td [data-role="unscanned"].text-neutral-400 {
        color: #64748b !important;
    }
    #processTvOverlay.tv-theme-light table tbody td [class*="text-danger-"],
    #processTvOverlay.tv-theme-light table tbody td [class*="text-rose-"] {
        color: #be123c !important;
        font-weight: 900 !important;
    }
    #processTvOverlay.tv-theme-dark table tbody td [class*="text-danger-"],
    #processTvOverlay.tv-theme-dark table tbody td [class*="text-rose-"] {
        color: #fb7185 !important;
        font-weight: 900 !important;
    }

    /* Typography & compact padding scales for TV viewing */
    #processTvOverlay[data-tv-size="md"] table thead th {
        font-size: 14px !important;
        padding: 5px 7px !important;
    }
    #processTvOverlay[data-tv-size="md"] table tbody td {
        font-size: 17px !important;
        line-height: 1.2 !important;
        padding: 4px 7px !important;
    }
    #processTvOverlay[data-tv-size="md"] table tbody td.text-center span,
    #processTvOverlay[data-tv-size="md"] table tbody td a,
    #processTvOverlay[data-tv-size="md"] table tbody td [data-role="pct"],
    #processTvOverlay[data-tv-size="md"] table tbody td.tv-deadline-col span {
        font-size: 21px !important;
        font-weight: 900 !important;
    }
    #processTvOverlay[data-tv-size="md"] table tbody td [data-role="meta"] span {
        font-size: 13px !important;
        font-weight: 600 !important;
    }

    #processTvOverlay[data-tv-size="lg"] table thead th {
        font-size: 16px !important;
        padding: 6px 8px !important;
    }
    #processTvOverlay[data-tv-size="lg"] table tbody td {
        font-size: 21px !important;
        line-height: 1.2 !important;
        padding: 5px 8px !important;
    }
    #processTvOverlay[data-tv-size="lg"] table tbody td.text-center span,
    #processTvOverlay[data-tv-size="lg"] table tbody td a,
    #processTvOverlay[data-tv-size="lg"] table tbody td [data-role="pct"],
    #processTvOverlay[data-tv-size="lg"] table tbody td.tv-deadline-col span {
        font-size: 27px !important;
        font-weight: 900 !important;
    }
    #processTvOverlay[data-tv-size="lg"] table tbody td [data-role="meta"] span {
        font-size: 14px !important;
        font-weight: 600 !important;
    }

    #processTvOverlay[data-tv-size="xl"] table thead th {
        font-size: 18px !important;
        padding: 7px 10px !important;
    }
    #processTvOverlay[data-tv-size="xl"] table tbody td {
        font-size: 26px !important;
        line-height: 1.18 !important;
        padding: 6px 10px !important;
    }
    #processTvOverlay[data-tv-size="xl"] table tbody td.text-center span,
    #processTvOverlay[data-tv-size="xl"] table tbody td a,
    #processTvOverlay[data-tv-size="xl"] table tbody td [data-role="pct"],
    #processTvOverlay[data-tv-size="xl"] table tbody td.tv-deadline-col span {
        font-size: 34px !important;
        font-weight: 900 !important;
    }
    #processTvOverlay[data-tv-size="xl"] table tbody td [data-role="meta"] span {
        font-size: 16px !important;
        font-weight: 600 !important;
    }

    #processTvOverlay table {
        width: 100% !important;
        border-collapse: collapse !important;
        min-width: 0 !important;
    }
    #processTvOverlay table thead {
        position: sticky;
        top: 0;
        z-index: 20;
    }
    #processTvOverlay table thead th {
        white-space: nowrap !important;
        font-weight: 800 !important;
        letter-spacing: 0.03em;
    }
    #processTvOverlay table td,
    #processTvOverlay table th {
        position: static !important;
    }
    #processTvOverlay table td.tv-hidden-col,
    #processTvOverlay table th.tv-hidden-col {
        display: none !important;
    }
    #processTvOverlay table td.tv-deadline-col,
    #processTvOverlay table th.tv-deadline-col {
        white-space: nowrap !important;
        text-align: center !important;
        font-weight: 800 !important;
    }
</style>

<div id="processTvOverlay" class="hidden fixed inset-0 flex flex-col tv-theme-light select-none" data-tv-size="lg" style="z-index: 99999999 !important;">
    {{-- TV Top Bar --}}
    <div class="bg-slate-900 text-white px-3 py-1.5 border-b border-slate-800 flex items-center justify-between gap-2 flex-wrap shrink-0 shadow-md">
        <div class="flex items-center gap-3 min-w-0">
            <span class="w-3 h-3 rounded-full bg-emerald-400 animate-pulse shrink-0"></span>
            <div class="min-w-0">
                <div class="flex items-center gap-2.5 flex-wrap">
                    <h4 id="processTvTitle" class="text-base sm:text-xl font-extrabold text-white m-0 truncate">Màn hình TV</h4>
                    <span id="processTvCountBadge" class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-slate-800 text-emerald-300 border border-slate-700">0 dòng</span>
                </div>
                <p id="processTvSubtitle" class="text-xs text-slate-400 m-0 truncate"></p>
            </div>
        </div>

        <div class="flex items-center gap-2 sm:gap-3 flex-wrap">
            <div class="hidden md:flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-800 border border-slate-700 text-xs font-mono font-bold text-slate-200">
                <iconify-icon icon="lucide:clock" class="text-emerald-400 text-sm"></iconify-icon>
                <span id="processTvClock">--:--:--</span>
            </div>

            {{-- Cỡ chữ TV --}}
            <div class="inline-flex items-center bg-slate-800 border border-slate-700 rounded-lg p-0.5 text-xs font-bold">
                <button type="button" onclick="setProcessTvSize('md')" data-tv-size-btn="md" class="px-2.5 py-1 rounded-md text-slate-300 hover:text-white cursor-pointer">Vừa</button>
                <button type="button" onclick="setProcessTvSize('lg')" data-tv-size-btn="lg" class="px-2.5 py-1 rounded-md bg-emerald-600 text-white cursor-pointer">Chữ to</button>
                <button type="button" onclick="setProcessTvSize('xl')" data-tv-size-btn="xl" class="px-2.5 py-1 rounded-md text-slate-300 hover:text-white cursor-pointer">Cực đại</button>
            </div>

            {{-- Sáng / Tối --}}
            <button type="button" id="processTvThemeBtn" onclick="toggleProcessTvTheme()"
                class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-xs font-bold text-slate-200 inline-flex items-center gap-1.5 cursor-pointer"
                title="Đổi nền sáng / tối trên TV">
                <iconify-icon icon="lucide:sun-moon" class="text-sm text-amber-400"></iconify-icon>
                <span id="processTvThemeLabel">Nền Sáng</span>
            </button>

            {{-- Tự động cập nhật 30s không thoát Fullscreen --}}
            <button type="button" id="processTvAutoRefreshBtn" onclick="toggleProcessTvAutoRefresh()"
                class="px-3 py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-600 border border-emerald-500 text-xs font-bold text-white inline-flex items-center gap-1.5 cursor-pointer"
                title="Tự động cập nhật dữ liệu mỗi 30 giây mà vẫn giữ toàn màn hình">
                <iconify-icon icon="lucide:refresh-cw" class="text-sm"></iconify-icon>
                <span id="processTvAutoRefreshLabel">Tự làm mới: 30s</span>
            </button>

            <button type="button" onclick="refreshProcessTvContentNow()"
                class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-xs font-bold text-slate-200 inline-flex items-center gap-1.5 cursor-pointer"
                title="Làm mới ngay">
                <iconify-icon icon="lucide:rotate-cw" class="text-sm"></iconify-icon>
            </button>

            <button type="button" onclick="closeProcessTvMode()"
                class="px-3.5 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer shadow-sm">
                <iconify-icon icon="lucide:minimize-2" class="text-sm"></iconify-icon>
                <span>Thoát TV (ESC)</span>
            </button>
        </div>
    </div>

    {{-- TV Table Content --}}
    <div class="flex-1 overflow-auto p-1 sm:p-1.5">
        <div id="processTvTableCard" class="tv-table-card bg-white rounded-lg border border-slate-300 shadow-lg overflow-hidden">
            <div id="processTvTableContainer" class="overflow-x-auto"></div>
        </div>
    </div>
</div>

<script>
(function () {
    if (window.__processTvModeInitialized) return;
    window.__processTvModeInitialized = true;

    let activeTvOpts = null;
    let tvClockTimer = null;
    let tvAutoRefreshTimer = null;
    let tvAutoRefreshEnabled = true;

    function updateTvClock() {
        const el = document.getElementById('processTvClock');
        if (!el) return;
        const now = new Date();
        const pad = (n) => String(n).padStart(2, '0');
        el.textContent = `${pad(now.getHours())}:${pad(now.getMinutes())}:${pad(now.getSeconds())} · ${pad(now.getDate())}/${pad(now.getMonth() + 1)}`;
    }

    function renderTvTableFromRoot(rootDoc, opts) {
        const container = document.getElementById('processTvTableContainer');
        const countEl = document.getElementById('processTvCountBadge');
        if (!container || !opts || !opts.tableSelector) return;

        const sourceTable = rootDoc.querySelector(opts.tableSelector);
        if (!sourceTable) {
            container.innerHTML = '<div class="py-16 text-center text-lg font-semibold text-slate-400">Không tìm thấy dữ liệu bảng.</div>';
            if (countEl) countEl.textContent = '0 dòng';
            return;
        }

        const cloned = sourceTable.cloneNode(true);
        cloned.removeAttribute('id');

        const headerRows = cloned.querySelectorAll('thead tr');
        const hiddenIndices = new Set();
        const deadlineIndices = new Set();

        if (headerRows.length > 0) {
            const firstThs = headerRows[0].querySelectorAll('th');
            firstThs.forEach((th, idx) => {
                const txt = (th.textContent || '').trim().toLowerCase();
                if (opts.hideFirstCol && idx === 0) {
                    hiddenIndices.add(idx);
                    th.classList.add('tv-hidden-col');
                }
                if (opts.hideActionCol && (idx === firstThs.length - 1 || txt === 'thao tác' || txt === 'tiến hành đóng gói')) {
                    hiddenIndices.add(idx);
                    th.classList.add('tv-hidden-col');
                }
                if (txt.includes('hạn')) {
                    deadlineIndices.add(idx);
                    th.classList.add('tv-deadline-col');
                }
            });
        }

        let visibleRowCount = 0;
        cloned.querySelectorAll('tbody tr').forEach((tr) => {
            if (tr.classList.contains('hidden')) return;
            const tds = tr.querySelectorAll('td');
            if (tds.length === 1 && tds[0].hasAttribute('colspan')) {
                const visibleCols = Math.max(1, (headerRows[0]?.querySelectorAll('th').length || 1) - hiddenIndices.size);
                tds[0].setAttribute('colspan', String(visibleCols));
                return;
            }
            visibleRowCount++;
            tds.forEach((td, idx) => {
                if (hiddenIndices.has(idx)) {
                    td.classList.add('tv-hidden-col');
                }
                if (deadlineIndices.has(idx)) {
                    td.classList.add('tv-deadline-col');
                }
            });
            tr.removeAttribute('onclick');
            tr.style.cursor = 'default';
        });

        container.innerHTML = '';
        container.appendChild(cloned);
        if (countEl) countEl.textContent = `${visibleRowCount} dòng`;
    }

    window.openProcessTvMode = async function (opts) {
        activeTvOpts = opts || {};
        const overlay = document.getElementById('processTvOverlay');
        if (!overlay) return;

        const titleEl = document.getElementById('processTvTitle');
        const subEl = document.getElementById('processTvSubtitle');
        if (titleEl) titleEl.textContent = activeTvOpts.title || 'Màn hình TV theo dõi tiến độ';
        if (subEl) subEl.textContent = activeTvOpts.subtitle || '';

        const savedSize = localStorage.getItem('gervin_tv_size') || 'lg';
        setProcessTvSize(savedSize);
        const savedTheme = localStorage.getItem('gervin_tv_theme') || 'light';
        applyProcessTvTheme(savedTheme);

        renderTvTableFromRoot(document, activeTvOpts);
        overlay.classList.remove('hidden');

        updateTvClock();
        if (tvClockTimer) clearInterval(tvClockTimer);
        tvClockTimer = setInterval(updateTvClock, 1000);

        scheduleTvAutoRefresh();

        try {
            if (!document.fullscreenElement && overlay.requestFullscreen) {
                await overlay.requestFullscreen();
            }
        } catch (e) {
            // Fixed full-viewport overlay fallback already fills screen cleanly
        }
    };

    window.closeProcessTvMode = async function () {
        const overlay = document.getElementById('processTvOverlay');
        if (overlay) overlay.classList.add('hidden');
        if (tvClockTimer) {
            clearInterval(tvClockTimer);
            tvClockTimer = null;
        }
        if (tvAutoRefreshTimer) {
            clearInterval(tvAutoRefreshTimer);
            tvAutoRefreshTimer = null;
        }
        activeTvOpts = null;
        try {
            if (document.fullscreenElement && document.exitFullscreen) {
                await document.exitFullscreen();
            }
        } catch (e) {}
    };

    window.setProcessTvSize = function (size) {
        const overlay = document.getElementById('processTvOverlay');
        if (!overlay) return;
        const normalized = ['md', 'lg', 'xl'].includes(size) ? size : 'lg';
        overlay.setAttribute('data-tv-size', normalized);
        localStorage.setItem('gervin_tv_size', normalized);
        document.querySelectorAll('[data-tv-size-btn]').forEach((btn) => {
            const active = btn.getAttribute('data-tv-size-btn') === normalized;
            btn.className = active
                ? 'px-2.5 py-1 rounded-md bg-emerald-600 text-white cursor-pointer'
                : 'px-2.5 py-1 rounded-md text-slate-300 hover:text-white cursor-pointer';
        });
    };

    function applyProcessTvTheme(theme) {
        const overlay = document.getElementById('processTvOverlay');
        const label = document.getElementById('processTvThemeLabel');
        if (!overlay) return;
        const isDark = theme === 'dark';
        overlay.classList.toggle('tv-theme-dark', isDark);
        overlay.classList.toggle('tv-theme-light', !isDark);
        if (label) label.textContent = isDark ? 'Nền Tối' : 'Nền Sáng';
        localStorage.setItem('gervin_tv_theme', isDark ? 'dark' : 'light');
    }

    window.toggleProcessTvTheme = function () {
        const overlay = document.getElementById('processTvOverlay');
        const isDark = overlay && overlay.classList.contains('tv-theme-dark');
        applyProcessTvTheme(isDark ? 'light' : 'dark');
    };

    function scheduleTvAutoRefresh() {
        if (tvAutoRefreshTimer) {
            clearInterval(tvAutoRefreshTimer);
            tvAutoRefreshTimer = null;
        }
        if (tvAutoRefreshEnabled && activeTvOpts) {
            tvAutoRefreshTimer = setInterval(window.refreshProcessTvContentNow, 30000);
        }
    }

    window.toggleProcessTvAutoRefresh = function () {
        tvAutoRefreshEnabled = !tvAutoRefreshEnabled;
        const btn = document.getElementById('processTvAutoRefreshBtn');
        const label = document.getElementById('processTvAutoRefreshLabel');
        if (btn) {
            btn.className = tvAutoRefreshEnabled
                ? 'px-3 py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-600 border border-emerald-500 text-xs font-bold text-white inline-flex items-center gap-1.5 cursor-pointer'
                : 'px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-xs font-bold text-slate-300 inline-flex items-center gap-1.5 cursor-pointer';
        }
        if (label) {
            label.textContent = tvAutoRefreshEnabled ? 'Tự làm mới: 30s' : 'Tự làm mới: Tắt';
        }
        scheduleTvAutoRefresh();
    };

    window.refreshProcessTvContentNow = async function () {
        if (!activeTvOpts) return;
        const overlay = document.getElementById('processTvOverlay');
        if (!overlay || overlay.classList.contains('hidden')) return;
        try {
            const resp = await fetch(window.location.href, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' },
                cache: 'no-store'
            });
            if (!resp.ok) return;
            const html = await resp.text();
            const parsed = new DOMParser().parseFromString(html, 'text/html');
            renderTvTableFromRoot(parsed, activeTvOpts);
        } catch (e) {}
    };

    document.addEventListener('fullscreenchange', function () {
        const overlay = document.getElementById('processTvOverlay');
        if (!document.fullscreenElement && overlay && !overlay.classList.contains('hidden')) {
            closeProcessTvMode();
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            const overlay = document.getElementById('processTvOverlay');
            if (overlay && !overlay.classList.contains('hidden')) {
                closeProcessTvMode();
            }
        }
    });
})();
</script>
@endonce
