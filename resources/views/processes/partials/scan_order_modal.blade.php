@php
    $cfg = $stepConfig ?? [];
    $completeUrl = $cfg['complete_route'] ?? '';
    $stepSlug = $cfg['step'] ?? 'cnc';
    $isQc = $stepSlug === 'qc';
    $isEdgeBanding = $stepSlug === 'edge-banding';
    $supportsRollback = (bool) ($cfg['supports_rollback'] ?? true);
@endphp

@once
    @push('scripts')
        <script src="https://unpkg.com/html5-qrcode"></script>
    @endpush
@endonce

<style>
    #stepScanReader video {
        width: 100% !important;
        max-height: 220px !important;
        object-fit: cover !important;
    }
    @media (min-width: 640px) {
        #stepScanReader video {
            max-height: 260px !important;
        }
    }
</style>

{{-- Modal Quét đơn cho công đoạn sản xuất --}}
<div id="stepScanOrderModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm hidden flex items-center justify-center p-0 sm:p-4" style="z-index: 999999 !important;">
    <div class="bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-none sm:rounded-2xl w-full max-w-xl overflow-hidden shadow-2xl flex flex-col h-[100dvh] sm:h-auto sm:max-h-[92vh]">
        <div class="px-4 py-3 sm:px-6 sm:py-4 border-b border-neutral-200 dark:border-neutral-800 flex items-center justify-between shrink-0">
            <div class="flex items-center gap-3 min-w-0">
                <span class="w-9 h-9 sm:w-10 sm:h-10 shrink-0 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 text-emerald-600 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800 flex items-center justify-center">
                    <iconify-icon icon="lucide:qr-code" class="text-lg sm:text-xl"></iconify-icon>
                </span>
                <div class="min-w-0">
                    <h5 class="text-sm sm:text-base font-bold text-neutral-900 dark:text-neutral-100 mb-0">{{ $cfg['scan_modal_title'] ?? 'Quét đơn sản xuất' }}</h5>
                    <p class="text-[11px] sm:text-xs text-neutral-500 dark:text-neutral-400 mb-0 truncate">{{ $cfg['scan_modal_desc'] ?? 'Quét mã QR tấm để cập nhật tiến độ đơn hàng.' }}</p>
                </div>
            </div>
            <button type="button" onclick="closeStepScanOrderModal()" class="text-neutral-400 hover:text-neutral-700 dark:hover:text-neutral-200 text-2xl leading-none p-1 shrink-0">
                <iconify-icon icon="lucide:x"></iconify-icon>
            </button>
        </div>

        <div class="p-3 sm:p-5 flex-1 min-h-0 flex flex-col gap-3 overflow-hidden">
            {{-- Mode Selector (Hoàn thành vs Quay lại / Báo lỗi) --}}
            @if($isQc)
                <div class="grid grid-cols-2 p-1 bg-neutral-100 dark:bg-neutral-800 rounded-xl gap-1 shrink-0 text-xs font-bold">
                    <button type="button" id="stepModeCompleteBtn" onclick="setStepScanMode('complete')"
                        class="py-2 px-3 rounded-lg bg-emerald-600 text-white shadow-2xs flex items-center justify-center gap-1.5 transition-colors">
                        <iconify-icon icon="lucide:check-circle"></iconify-icon>
                        <span>QC Đạt</span>
                    </button>
                    <button type="button" id="stepModeAltBtn" onclick="setStepScanMode('defect')"
                        class="py-2 px-3 rounded-lg text-neutral-600 dark:text-neutral-300 flex items-center justify-center gap-1.5 transition-colors">
                        <iconify-icon icon="lucide:alert-triangle" class="text-amber-500"></iconify-icon>
                        <span>Báo lỗi</span>
                    </button>
                </div>

                <div id="stepQcDefectWrap" class="hidden shrink-0 space-y-2 p-2.5 rounded-xl bg-amber-50/70 dark:bg-amber-950/20 border border-amber-200 dark:border-amber-800/60">
                    <div class="grid grid-cols-3 gap-1.5 text-xs font-semibold" id="stepQcDefectChoices">
                        <button type="button" data-defect="cắt hụt" onclick="selectStepQcDefect('cắt hụt')"
                            class="py-1.5 px-2 rounded-lg border border-amber-500 bg-amber-100 text-amber-800">Cắt hụt</button>
                        <button type="button" data-defect="cắt thừa" onclick="selectStepQcDefect('cắt thừa')"
                            class="py-1.5 px-2 rounded-lg border border-neutral-200 bg-white text-neutral-700">Cắt thừa</button>
                        <button type="button" data-defect="bị xước" onclick="selectStepQcDefect('bị xước')"
                            class="py-1.5 px-2 rounded-lg border border-neutral-200 bg-white text-neutral-700">Bị xước</button>
                    </div>
                    <input type="text" id="stepScanNotesInput"
                        class="form-control rounded-lg text-xs py-1.5 px-3 bg-white dark:bg-neutral-800 border-amber-200 dark:border-neutral-700"
                        placeholder="Ghi chú lỗi QC (tùy chọn)...">
                </div>
            @elseif($supportsRollback)
                <div class="grid grid-cols-2 p-1 bg-neutral-100 dark:bg-neutral-800 rounded-xl gap-1 shrink-0 text-xs font-bold">
                    <button type="button" id="stepModeCompleteBtn" onclick="setStepScanMode('complete')"
                        class="py-2 px-3 rounded-lg bg-emerald-600 text-white shadow-2xs flex items-center justify-center gap-1.5 transition-colors">
                        <iconify-icon icon="lucide:check-circle"></iconify-icon>
                        <span>Quét Hoàn thành</span>
                    </button>
                    <button type="button" id="stepModeAltBtn" onclick="setStepScanMode('rollback')"
                        class="py-2 px-3 rounded-lg text-neutral-600 dark:text-neutral-300 flex items-center justify-center gap-1.5 transition-colors">
                        <iconify-icon icon="lucide:refresh-cw" class="text-rose-500"></iconify-icon>
                        <span>Quét Quay lại</span>
                    </button>
                </div>
            @endif

            {{-- Camera Scanner --}}
            <div id="stepScanReaderWrap" class="hidden shrink-0 border border-neutral-200 dark:border-neutral-700 rounded-xl overflow-hidden bg-black flex flex-col">
                <div id="stepScanReader" class="w-full max-h-[220px] sm:max-h-[260px] overflow-hidden"></div>
                <div class="px-3 py-2 bg-neutral-900 flex items-center justify-between gap-2 text-xs text-white shrink-0">
                    <label class="inline-flex items-center gap-1.5 cursor-pointer select-none font-medium text-neutral-200 m-0">
                        <input type="checkbox" id="stepScanContinuousToggle" checked class="rounded text-emerald-500 focus:ring-emerald-500">
                        <span>Quét liên tục</span>
                    </label>
                    <button type="button" onclick="stopStepOrderCameraScan()"
                        class="px-3 py-1 rounded-lg bg-neutral-700 hover:bg-neutral-600 text-white text-xs font-semibold">
                        Đóng Camera
                    </button>
                </div>
            </div>

            {{-- Scan Input Form --}}
            <form id="stepScanOrderForm" onsubmit="submitStepOrderScan(event)" class="shrink-0 flex flex-col gap-2">
                <div class="flex items-center gap-2">
                    <input type="text" id="stepScanOrderInput" autocomplete="off"
                        class="form-control rounded-xl text-center font-mono py-2.5 sm:py-3 text-sm bg-neutral-50 dark:bg-neutral-800 border-neutral-300 dark:border-neutral-700 text-neutral-900 dark:text-neutral-100"
                        placeholder="Quét mã QR / Barcode tấm...">
                    <button type="button" onclick="toggleStepOrderCameraScan()" id="stepScanOrderCameraBtn"
                        class="w-11 h-11 sm:w-12 sm:h-12 shrink-0 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white flex items-center justify-center shadow-sm"
                        title="Bật / Tắt Camera">
                        <iconify-icon icon="lucide:camera" class="text-xl"></iconify-icon>
                    </button>
                </div>

                @if(!$isQc)
                    <div class="flex items-center gap-2">
                        @if($isEdgeBanding)
                            <input type="number" step="0.01" min="0" id="stepEdgeLengthInput"
                                class="form-control rounded-lg text-xs py-1.5 px-2.5 w-28 shrink-0 bg-neutral-50 dark:bg-neutral-800 border-neutral-200 dark:border-neutral-700"
                                placeholder="Số mét (m)">
                        @endif
                        <input type="text" id="stepScanNotesInput"
                            class="form-control rounded-lg text-xs py-1.5 px-3 bg-neutral-50 dark:bg-neutral-800 border-neutral-200 dark:border-neutral-700"
                            placeholder="Ghi chú nhanh (tùy chọn)...">
                    </div>
                @endif

                <button type="submit" id="stepScanOrderSubmitBtn"
                    class="btn w-full py-2.5 rounded-xl font-semibold bg-emerald-600 hover:bg-emerald-700 text-white flex items-center justify-center gap-2 text-sm">
                    <iconify-icon icon="lucide:scan-line" class="text-lg"></iconify-icon>
                    <span id="stepScanOrderSubmitLabel">Quét ghi nhận</span>
                </button>
                <button type="button"
                    data-step="{{ $stepSlug }}"
                    onclick="const curCode = document.getElementById('stepScanOrderInput')?.value?.trim() || ''; if (typeof closeStepScanOrderModal === 'function') closeStepScanOrderModal(); if (typeof openQrDamageReportModal === 'function') openQrDamageReportModal({ step: this.dataset.step, productCode: curCode });"
                    class="w-full py-1.5 px-3 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-semibold flex items-center justify-center gap-1.5 transition-colors">
                    <iconify-icon icon="lucide:camera" class="text-sm"></iconify-icon>
                    <span>Mã QR bị rách / mờ? Chụp ảnh báo cáo ngay</span>
                </button>
            </form>

            {{-- Status Alert --}}
            <div id="stepScanAlert" class="hidden shrink-0 rounded-xl px-3 py-2 text-xs sm:text-sm font-semibold border"></div>

            {{-- Live Order-Grouped Progress Summary --}}
            <div class="flex-1 min-h-0 flex flex-col">
                <div class="flex items-center justify-between mb-1.5 shrink-0">
                    <span class="text-xs font-bold uppercase tracking-wider text-neutral-400">Tổng hợp đơn trong phiên</span>
                    <span id="stepScanCountBadge" class="text-xs font-semibold text-neutral-500">0 đơn · 0 tấm</span>
                </div>
                <div id="stepScanOrderList" class="space-y-2 flex-1 min-h-[110px] overflow-y-auto pr-0.5">
                    <div id="stepScanOrderEmpty" class="text-center py-6 text-xs text-neutral-400 border border-dashed border-neutral-200 dark:border-neutral-700 rounded-xl">
                        Chưa quét mã nào. Đưa đầu đọc mã vạch hoặc bật camera để bắt đầu.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        const STEP_COMPLETE_URL = @json($completeUrl);
        const STEP_IS_QC = @json($isQc);
        const STEP_IS_EDGE = @json($isEdgeBanding);
        const STEP_CSRF = @json(csrf_token());

        let stepModalQr = null;
        let stepModalSubmitting = false;
        let stepScanSessionPlates = 0;
        let currentScanMode = 'complete'; // 'complete' | 'rollback' | 'defect'
        let currentQcDefect = 'cắt hụt';
        const stepSessionOrders = new Map();
        let stepCamCooldownUntil = 0;
        let stepLastCamCode = '';
        let stepLastCamAt = 0;

        function escStepHtml(val) {
            return String(val ?? '').replace(/[&<>"']/g, (s) => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
            }[s]));
        }

        function sanitizeStepScanCode(raw) {
            let code = String(raw || '').trim();
            if (code.includes('_')) {
                code = code.split('_')[0].trim();
            }
            return code;
        }

        function playStepScanBeep(ok) {
            try {
                const ctx = new (window.AudioContext || window.webkitAudioContext)();
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = ok ? 'sine' : 'sawtooth';
                osc.frequency.setValueAtTime(ok ? 880 : 280, ctx.currentTime);
                gain.gain.setValueAtTime(0.25, ctx.currentTime);
                gain.gain.exponentialRampToValueAtTime(0.01, ctx.currentTime + (ok ? 0.12 : 0.25));
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start();
                osc.stop(ctx.currentTime + (ok ? 0.12 : 0.25));
            } catch (e) {}
        }

        function showStepScanAlert(msg, isSuccess) {
            const box = document.getElementById('stepScanAlert');
            if (!box) return;
            box.textContent = msg;
            box.className = 'shrink-0 rounded-xl px-3 py-2 text-xs sm:text-sm font-semibold border ' + (
                isSuccess
                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/30 dark:text-emerald-300 dark:border-emerald-800'
                    : 'bg-danger-50 text-danger-700 border-danger-200 dark:bg-danger-950/30 dark:text-danger-300 dark:border-danger-800'
            );
            box.classList.remove('hidden');
        }

        window.setStepScanMode = function (mode) {
            currentScanMode = mode;
            const btnOk = document.getElementById('stepModeCompleteBtn');
            const btnAlt = document.getElementById('stepModeAltBtn');
            const submitBtn = document.getElementById('stepScanOrderSubmitBtn');
            const submitLabel = document.getElementById('stepScanOrderSubmitLabel');
            const qcDefectWrap = document.getElementById('stepQcDefectWrap');

            if (mode === 'complete') {
                if (btnOk) btnOk.className = 'py-2 px-3 rounded-lg bg-emerald-600 text-white shadow-2xs flex items-center justify-center gap-1.5 transition-colors';
                if (btnAlt) btnAlt.className = 'py-2 px-3 rounded-lg text-neutral-600 dark:text-neutral-300 flex items-center justify-center gap-1.5 transition-colors';
                if (submitBtn) submitBtn.className = 'btn w-full py-2.5 rounded-xl font-semibold bg-emerald-600 hover:bg-emerald-700 text-white flex items-center justify-center gap-2 text-sm';
                if (submitLabel) submitLabel.textContent = STEP_IS_QC ? 'Quét xác nhận QC Đạt' : 'Quét ghi nhận';
                qcDefectWrap?.classList.add('hidden');
            } else {
                const altBg = mode === 'defect' ? 'bg-amber-500' : 'bg-rose-600';
                const submitClasses = mode === 'defect'
                    ? 'btn w-full py-2.5 rounded-xl font-semibold bg-amber-500 hover:bg-amber-600 text-white flex items-center justify-center gap-2 text-sm'
                    : 'btn w-full py-2.5 rounded-xl font-semibold bg-rose-600 hover:bg-rose-700 text-white flex items-center justify-center gap-2 text-sm';
                if (btnOk) btnOk.className = 'py-2 px-3 rounded-lg text-neutral-600 dark:text-neutral-300 flex items-center justify-center gap-1.5 transition-colors';
                if (btnAlt) btnAlt.className = `py-2 px-3 rounded-lg ${altBg} text-white shadow-2xs flex items-center justify-center gap-1.5 transition-colors`;
                if (submitBtn) submitBtn.className = submitClasses;
                if (submitLabel) submitLabel.textContent = mode === 'defect' ? 'Quét ghi nhận Lỗi QC' : 'Quét Quay lại công đoạn';
                qcDefectWrap?.classList.remove('hidden');
            }
        };

        window.selectStepQcDefect = function (defect) {
            currentQcDefect = defect;
            document.querySelectorAll('#stepQcDefectChoices button[data-defect]').forEach((btn) => {
                const active = btn.getAttribute('data-defect') === defect;
                btn.className = active
                    ? 'py-1.5 px-2 rounded-lg border border-amber-500 bg-amber-100 text-amber-800'
                    : 'py-1.5 px-2 rounded-lg border border-neutral-200 bg-white text-neutral-700';
            });
        };

        function renderStepScanSessionList() {
            const list = document.getElementById('stepScanOrderList');
            const badge = document.getElementById('stepScanCountBadge');
            if (!list) return;

            if (badge) {
                badge.textContent = `${stepSessionOrders.size} đơn · ${stepScanSessionPlates} tấm`;
            }

            if (stepSessionOrders.size === 0) {
                list.innerHTML = `<div id="stepScanOrderEmpty" class="text-center py-6 text-xs text-neutral-400 border border-dashed border-neutral-200 dark:border-neutral-700 rounded-xl">Chưa quét mã nào. Đưa đầu đọc mã vạch hoặc bật camera để bắt đầu.</div>`;
                return;
            }

            const entries = Array.from(stepSessionOrders.values()).reverse();
            list.innerHTML = entries.map((entry) => {
                const total = Number(entry.total_count || 0);
                const scanned = Number(entry.scanned_count || 0);
                const unscanned = Number(entry.unscanned_count || 0);
                const pct = total > 0 ? Math.min(100, Math.round((scanned / total) * 100)) : 0;
                const isDone = total > 0 && unscanned === 0;
                const lastCode = entry.last_product_code || '';

                return `
                    <div class="p-3 rounded-xl border ${isDone ? 'border-emerald-200 bg-emerald-50/40 dark:border-emerald-800/60 dark:bg-emerald-950/10' : 'border-neutral-200 bg-neutral-50/60 dark:border-neutral-700 dark:bg-neutral-800/40'} text-xs space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="font-bold text-sm text-neutral-900 dark:text-neutral-100">${escStepHtml(entry.order_code)}</span>
                                    ${isDone
                                        ? `<span class="px-2 py-0.5 rounded-full font-bold bg-emerald-100 text-emerald-700 border border-emerald-200">Đủ đơn</span>`
                                        : `<span class="px-2 py-0.5 rounded-full font-bold bg-amber-100 text-amber-700 border border-amber-200">Còn ${unscanned} chưa quét</span>`
                                    }
                                </div>
                                <div class="text-neutral-500 dark:text-neutral-400 truncate mt-0.5">${escStepHtml(entry.customer_name || '—')}</div>
                            </div>
                            ${entry.order_id ? `
                                <button type="button" onclick="openStepOrderPlatesModal(${Number(entry.order_id)})"
                                    class="px-2.5 py-1.5 rounded-lg bg-primary-50 hover:bg-primary-600 text-primary-700 hover:text-white border border-primary-200 font-semibold transition-colors shrink-0">
                                    Chi tiết
                                </button>
                            ` : ''}
                        </div>

                        <div class="grid grid-cols-3 gap-1.5 text-center">
                            <div class="rounded-lg bg-white dark:bg-neutral-900 border border-neutral-200/80 dark:border-neutral-700 py-1 px-2">
                                <div class="text-[10px] text-neutral-400">Tổng</div>
                                <div class="font-bold text-neutral-800 dark:text-neutral-100">${total}</div>
                            </div>
                            <div class="rounded-lg bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200/80 dark:border-emerald-800 py-1 px-2">
                                <div class="text-[10px] text-emerald-600 dark:text-emerald-400">Đã quét</div>
                                <div class="font-bold text-emerald-700 dark:text-emerald-300">${scanned}</div>
                            </div>
                            <div class="rounded-lg ${unscanned > 0 ? 'bg-amber-50 border-amber-200/80 dark:bg-amber-950/30 dark:border-amber-800' : 'bg-neutral-50 border-neutral-200/80 dark:bg-neutral-800 dark:border-neutral-700'} border py-1 px-2">
                                <div class="text-[10px] ${unscanned > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-neutral-400'}">Chưa quét</div>
                                <div class="font-bold ${unscanned > 0 ? 'text-amber-700 dark:text-amber-300' : 'text-neutral-500'}">${unscanned}</div>
                            </div>
                        </div>

                        <div class="w-full h-1.5 rounded-full bg-neutral-200 dark:bg-neutral-700 overflow-hidden">
                            <div class="h-full ${isDone ? 'bg-emerald-500' : 'bg-primary-500'} transition-all duration-300" style="width: ${pct}%"></div>
                        </div>

                        ${lastCode ? `
                            <div class="text-[11px] text-neutral-500 dark:text-neutral-400 truncate">
                                Vừa quét: <span class="font-mono font-semibold text-neutral-800 dark:text-neutral-200">${escStepHtml(lastCode)}</span>
                            </div>
                        ` : ''}
                    </div>
                `;
            }).join('');
        }

        window.openStepScanOrderModal = function () {
            const modal = document.getElementById('stepScanOrderModal');
            if (!modal) return;
            const alertBox = document.getElementById('stepScanAlert');
            if (alertBox) alertBox.classList.add('hidden');
            modal.classList.remove('hidden');
        };

        window.closeStepScanOrderModal = function () {
            stopStepOrderCameraScan();
            const modal = document.getElementById('stepScanOrderModal');
            if (modal) modal.classList.add('hidden');
        };

        window.submitStepOrderScan = async function (e) {
            if (e) e.preventDefault();
            const input = document.getElementById('stepScanOrderInput');
            const btn = document.getElementById('stepScanOrderSubmitBtn');
            if (!input || !btn || stepModalSubmitting) return;

            const code = sanitizeStepScanCode(input.value);
            if (!code) return;

            stepModalSubmitting = true;
            const origHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = `<iconify-icon icon="lucide:loader-2" class="text-lg animate-spin"></iconify-icon><span>Đang xử lý...</span>`;

            try {
                const notesEl = document.getElementById('stepScanNotesInput');
                const notes = notesEl ? notesEl.value.trim() : '';
                const payload = {
                    product_code: code,
                    notes: notes || null,
                    action_type: currentScanMode === 'rollback' ? 'rollback' : 'complete',
                    cnc_machine: @json($cfg['cnc_machine'] ?? null),
                };

                if (STEP_IS_QC && currentScanMode === 'defect') {
                    const errorTypeMap = { 'cắt hụt': 'lỗi cắt cnc', 'cắt thừa': 'lỗi cắt cnc', 'bị xước': 'lỗi làm đẹp' };
                    payload.action_type = 'rollback';
                    payload.error_type = currentQcDefect;
                    payload.notes = notes ? `[${currentQcDefect}] ${notes}` : `Lỗi QC: ${currentQcDefect}`;
                    if (errorTypeMap[currentQcDefect]) {
                        payload.action_type = errorTypeMap[currentQcDefect];
                    }
                }

                if (STEP_IS_EDGE) {
                    const lenEl = document.getElementById('stepEdgeLengthInput');
                    if (lenEl && lenEl.value !== '') {
                        payload.edge_banding_length = parseFloat(lenEl.value);
                    }
                }

                const resp = await fetch(STEP_COMPLETE_URL, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': STEP_CSRF,
                    },
                    body: JSON.stringify(payload),
                });
                const res = await resp.json();
                if (!resp.ok || !res.success) {
                    throw new Error(res.message || 'Không thể ghi nhận mã vừa quét.');
                }

                playStepScanBeep(true);
                showStepScanAlert(res.message || 'Ghi nhận thành công.', true);
                stepScanSessionPlates++;
                input.value = '';
                if (notesEl) notesEl.value = '';

                if (res.order_summary && res.order_summary.order_id) {
                    const key = String(res.order_summary.order_id);
                    const prev = stepSessionOrders.get(key) || {};
                    stepSessionOrders.delete(key);
                    stepSessionOrders.set(key, Object.assign({}, prev, res.order_summary, {
                        last_product_code: res.data?.product_code || code,
                    }));
                } else {
                    const fallbackKey = res.data?.order_code || ('single_' + code);
                    stepSessionOrders.set(fallbackKey, {
                        order_id: null,
                        order_code: res.data?.order_code || code,
                        customer_name: res.data?.customer_name || '—',
                        total_count: 1,
                        scanned_count: 1,
                        unscanned_count: 0,
                        last_product_code: res.data?.product_code || code,
                    });
                }

                renderStepScanSessionList();

                if (typeof window.syncProcessOrderSummaryRow === 'function' && res.order_summary) {
                    window.syncProcessOrderSummaryRow(res.order_summary, res.data);
                }
            } catch (err) {
                playStepScanBeep(false);
                showStepScanAlert(err.message || 'Lỗi khi quét mã.', false);
            } finally {
                stepModalSubmitting = false;
                btn.disabled = false;
                btn.innerHTML = origHtml;
            }
        };

        window.toggleStepOrderCameraScan = function () {
            const wrap = document.getElementById('stepScanReaderWrap');
            if (stepModalQr && stepModalQr.isScanning) {
                stopStepOrderCameraScan();
            } else if (wrap && !wrap.classList.contains('hidden')) {
                stopStepOrderCameraScan();
            } else {
                startStepOrderCameraScan();
            }
        };

        function startStepOrderCameraScan() {
            const wrap = document.getElementById('stepScanReaderWrap');
            const readerEl = document.getElementById('stepScanReader');
            if (!wrap || !readerEl || typeof Html5Qrcode === 'undefined') {
                showStepScanAlert('Trình duyệt chưa tải được thư viện Camera.', false);
                return;
            }
            document.getElementById('stepScanOrderInput')?.blur();
            if (stepModalQr && stepModalQr.isScanning) return;

            wrap.classList.remove('hidden');
            readerEl.innerHTML = '';
            stepModalQr = new Html5Qrcode('stepScanReader');
            stepModalQr.start(
                { facingMode: 'environment' },
                {
                    fps: 10,
                    qrbox: (vw, vh) => {
                        const edge = Math.min(vw, vh);
                        const size = Math.max(150, Math.min(220, Math.floor(edge * 0.72)));
                        return { width: size, height: size };
                    }
                },
                (decodedText) => {
                    const cleaned = sanitizeStepScanCode(decodedText);
                    if (!cleaned) return;
                    const now = Date.now();
                    if (stepModalSubmitting || now < stepCamCooldownUntil) return;
                    if (cleaned === stepLastCamCode && (now - stepLastCamAt) < 2500) return;

                    stepLastCamCode = cleaned;
                    stepLastCamAt = now;
                    stepCamCooldownUntil = now + 1400;

                    const input = document.getElementById('stepScanOrderInput');
                    if (input) input.value = cleaned;

                    const isContinuous = document.getElementById('stepScanContinuousToggle')?.checked ?? true;
                    if (!isContinuous) stopStepOrderCameraScan();
                    window.submitStepOrderScan();
                },
                () => {}
            ).catch((err) => {
                showStepScanAlert('Không thể mở camera: ' + err, false);
                stopStepOrderCameraScan();
            });
        }

        window.stopStepOrderCameraScan = function () {
            const wrap = document.getElementById('stepScanReaderWrap');
            const finish = () => {
                try { stepModalQr?.clear(); } catch (e) {}
                wrap?.classList.add('hidden');
            };
            if (stepModalQr && stepModalQr.isScanning) {
                stepModalQr.stop().catch(() => {}).finally(finish);
            } else {
                finish();
            }
        };

        document.addEventListener('DOMContentLoaded', function () {
            const inp = document.getElementById('stepScanOrderInput');
            if (inp) {
                inp.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter' || e.keyCode === 13) {
                        e.preventDefault();
                        window.submitStepOrderScan();
                    }
                });
            }
        });
    })();
</script>
