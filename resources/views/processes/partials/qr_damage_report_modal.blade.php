@once
@php
    $qrDefaultStep = $defaultStep ?? 'other';
@endphp

<div id="qrDamageReportModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm hidden flex items-center justify-center p-0 sm:p-4" style="z-index: 99999999 !important;">
    <div class="bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-none sm:rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl flex flex-col h-[100dvh] sm:h-auto sm:max-h-[92vh]">
        {{-- Header --}}
        <div class="px-4 py-3 sm:px-5 sm:py-4 border-b border-neutral-200 dark:border-neutral-800 flex items-center justify-between gap-3 shrink-0 bg-rose-50/60 dark:bg-rose-950/20">
            <div class="flex items-center gap-2.5 min-w-0">
                <span class="w-9 h-9 rounded-xl bg-rose-600 text-white flex items-center justify-center shrink-0 shadow-xs">
                    <iconify-icon icon="lucide:camera" class="text-lg"></iconify-icon>
                </span>
                <div class="min-w-0">
                    <h5 class="text-sm sm:text-base font-bold text-neutral-900 dark:text-neutral-100 mb-0">Báo cáo mã QR bị rách / hỏng</h5>
                    <p class="text-[11px] text-neutral-500 dark:text-neutral-400 mb-0 truncate">Chụp ảnh &amp; ghi chú để bộ phận văn phòng nhận thông báo xử lý ngay</p>
                </div>
            </div>
            <button type="button" onclick="closeQrDamageReportModal()" class="text-neutral-400 hover:text-neutral-700 dark:hover:text-neutral-200 text-2xl leading-none p-1 shrink-0">
                <iconify-icon icon="lucide:x"></iconify-icon>
            </button>
        </div>

        {{-- Body --}}
        <form id="qrDamageReportForm" onsubmit="submitQrDamageReport(event)" data-no-loader class="p-4 sm:p-5 flex-1 min-h-0 overflow-y-auto space-y-3.5 text-xs">
            <div id="qrDmgAlert" class="hidden rounded-xl px-3 py-2 text-xs font-semibold border"></div>

            {{-- Công đoạn & Loại sự cố --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-neutral-700 dark:text-neutral-300 mb-1">Công đoạn / Vị trí</label>
                    <select id="qrDmgStepSelect" name="process_step"
                        class="form-select rounded-xl text-xs py-2 px-3 w-full border border-neutral-300 dark:border-neutral-700 bg-neutral-50 dark:bg-neutral-800">
                        @foreach(\App\Models\QrDamageReport::STEP_LABELS as $stepKey => $stepLabel)
                            <option value="{{ $stepKey }}" {{ $qrDefaultStep === $stepKey ? 'selected' : '' }}>{{ $stepLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-neutral-700 dark:text-neutral-300 mb-1">Tình trạng tem QR</label>
                    <select id="qrDmgIssueSelect" name="issue_type"
                        class="form-select rounded-xl text-xs py-2 px-3 w-full border border-neutral-300 dark:border-neutral-700 bg-neutral-50 dark:bg-neutral-800">
                        @foreach(\App\Models\QrDamageReport::ISSUE_TYPE_LABELS as $issueKey => $issueLabel)
                            <option value="{{ $issueKey }}">{{ $issueLabel }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            {{-- Mã đơn & Mã tấm QR --}}
            <div class="space-y-2 p-3 rounded-xl bg-neutral-50 dark:bg-neutral-800/60 border border-neutral-200 dark:border-neutral-700">
                <input type="hidden" id="qrDmgOrderId" name="order_id" value="">

                <div class="relative">
                    <label class="block text-xs font-bold text-neutral-700 dark:text-neutral-300 mb-1">
                        Mã đơn hàng <span class="font-normal text-neutral-400">(gõ số đơn hoặc tên khách để chọn nhanh)</span>
                    </label>
                    <div class="flex items-center gap-1.5">
                        <input type="text" id="qrDmgOrderCodeInput" name="order_code" autocomplete="off"
                            oninput="onQrDmgOrderSearchInput(this.value)"
                            onfocus="onQrDmgOrderSearchFocus()"
                            class="form-control rounded-xl text-xs py-2 px-3 flex-1 border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-900 font-mono font-semibold"
                            placeholder="VD: 26.7382 hoặc tên khách...">
                        <button type="button" id="qrDmgOrderClearBtn" onclick="clearQrDmgOrderSelection()" class="hidden px-2.5 py-2 rounded-xl bg-neutral-200 hover:bg-neutral-300 text-neutral-700 font-semibold" title="Xóa chọn đơn">
                            <iconify-icon icon="lucide:x"></iconify-icon>
                        </button>
                    </div>
                    <div id="qrDmgOrderSuggestBox" class="hidden absolute left-0 right-0 mt-1 bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-700 rounded-xl shadow-xl max-h-48 overflow-y-auto z-50 divide-y divide-neutral-100 dark:divide-neutral-800"></div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-neutral-700 dark:text-neutral-300 mb-1">
                        Mã tấm QR bị rách <span class="font-normal text-neutral-400">(nếu còn đọc được hoặc chọn từ đơn)</span>
                    </label>
                    <input type="text" id="qrDmgProductCodeInput" name="product_code" autocomplete="off"
                        class="form-control rounded-xl text-xs py-2 px-3 w-full border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-900 font-mono"
                        placeholder="VD: 26.7382.GV100.1 (không bắt buộc nếu mất hẳn tem)">
                    <div id="qrDmgOrderPlatesWrap" class="hidden mt-2">
                        <div class="text-[11px] font-semibold text-neutral-500 mb-1">Chọn nhanh tấm trong đơn:</div>
                        <div id="qrDmgOrderPlatesChips" class="flex flex-wrap gap-1 max-h-28 overflow-y-auto"></div>
                    </div>
                </div>
            </div>

            {{-- Ghi chú --}}
            <div>
                <label class="block text-xs font-bold text-neutral-700 dark:text-neutral-300 mb-1">Ghi chú tình trạng</label>
                <div class="flex flex-wrap gap-1.5 mb-2">
                    @foreach(['Rách khi di chuyển', 'Rách góc không quét được', 'Mờ / nhòe mã QR', 'Bong mất tem', 'Cần in lại tem gấp'] as $chipText)
                        <button type="button" data-note="{{ $chipText }}" onclick="appendQrDmgQuickNote(this.dataset.note)"
                            class="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-neutral-100 hover:bg-rose-50 text-neutral-700 hover:text-rose-700 border border-neutral-200 hover:border-rose-200 transition-colors">
                            + {{ $chipText }}
                        </button>
                    @endforeach
                </div>
                <textarea id="qrDmgNoteInput" name="note" rows="3"
                    class="form-control rounded-xl text-xs py-2 px-3 w-full border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-900"
                    placeholder="Nhập mô tả vị trí tấm, tên chi tiết, số kích thước hoặc tình trạng mã QR bị rách..."></textarea>
            </div>

            {{-- Chụp ảnh / Tải ảnh --}}
            <div>
                <div class="flex items-center justify-between mb-1.5">
                    <label class="block text-xs font-bold text-neutral-700 dark:text-neutral-300 m-0">Ảnh chụp hiện trạng <span class="font-normal text-neutral-400">(tối đa 5 ảnh)</span></label>
                    <span id="qrDmgPhotoCountLabel" class="text-[11px] font-semibold text-neutral-400">0/5 ảnh</span>
                </div>

                <div class="grid grid-cols-2 gap-2">
                    <label class="cursor-pointer py-2.5 px-3 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold flex items-center justify-center gap-1.5 transition-colors m-0">
                        <iconify-icon icon="lucide:camera" class="text-base"></iconify-icon>
                        <span>Chụp ảnh ngay</span>
                        <input type="file" id="qrDmgCameraInput" accept="image/*" capture="environment" multiple class="hidden" onchange="handleQrDmgFilesSelected(this.files); this.value='';">
                    </label>
                    <label class="cursor-pointer py-2.5 px-3 rounded-xl bg-neutral-100 hover:bg-neutral-200 text-neutral-700 border border-neutral-200 font-bold flex items-center justify-center gap-1.5 transition-colors m-0">
                        <iconify-icon icon="lucide:image-plus" class="text-base"></iconify-icon>
                        <span>Chọn ảnh có sẵn</span>
                        <input type="file" id="qrDmgGalleryInput" accept="image/*" multiple class="hidden" onchange="handleQrDmgFilesSelected(this.files); this.value='';">
                    </label>
                </div>

                <div id="qrDmgPhotoPreviewGrid" class="hidden grid grid-cols-3 sm:grid-cols-5 gap-2 mt-2.5"></div>
            </div>

            {{-- Footer actions --}}
            <div class="pt-2 flex items-center justify-between gap-2 border-t border-neutral-100 dark:border-neutral-800">
                <a href="{{ route('processes.qr-reports.index') }}" class="text-xs font-semibold text-primary-600 hover:underline inline-flex items-center gap-1">
                    <iconify-icon icon="lucide:list"></iconify-icon>
                    <span>Xem DS báo cáo</span>
                </a>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="closeQrDamageReportModal()"
                        class="btn px-4 py-2 rounded-xl bg-neutral-100 hover:bg-neutral-200 text-neutral-700 text-xs font-semibold">
                        Đóng
                    </button>
                    <button type="submit" id="qrDmgSubmitBtn"
                        class="btn px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold flex items-center gap-1.5 shadow-sm">
                        <iconify-icon icon="lucide:send" class="text-sm"></iconify-icon>
                        <span id="qrDmgSubmitLabel">Gửi báo cáo &amp; Thông báo</span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
    (function () {
        const QR_DMG_STORE_URL = @json(route('processes.qr-reports.store'));
        const QR_DMG_LOOKUP_URL = @json(route('processes.qr-reports.lookup'));
        const QR_DMG_CSRF = @json(csrf_token());
        const QR_DMG_DEFAULT_STEP = @json($qrDefaultStep);

        let qrDmgPhotoDataList = []; // [{ previewUrl, dataUrl, rawFile }]
        let qrDmgSearchTimer = null;
        let qrDmgSubmitting = false;

        function escQrHtml(v) {
            return String(v ?? '').replace(/[&<>"']/g, (s) => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
            }[s]));
        }

        function showQrDmgAlert(msg, isSuccess) {
            const box = document.getElementById('qrDmgAlert');
            if (!box) return;
            box.textContent = msg;
            box.className = 'rounded-xl px-3 py-2 text-xs font-semibold border ' + (
                isSuccess
                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                    : 'bg-rose-50 text-rose-700 border-rose-200'
            );
            box.classList.remove('hidden');
        }

        window.openQrDamageReportModal = function (opts = {}) {
            const modal = document.getElementById('qrDamageReportModal');
            if (!modal) return;

            document.getElementById('qrDmgAlert')?.classList.add('hidden');
            const stepEl = document.getElementById('qrDmgStepSelect');
            if (stepEl) {
                const targetStep = opts.step || QR_DMG_DEFAULT_STEP || 'other';
                if ([...stepEl.options].some((o) => o.value === targetStep)) {
                    stepEl.value = targetStep;
                }
            }

            if (opts.issueType && document.getElementById('qrDmgIssueSelect')) {
                document.getElementById('qrDmgIssueSelect').value = opts.issueType;
            }

            document.getElementById('qrDmgOrderId').value = opts.orderId ? String(opts.orderId) : '';
            document.getElementById('qrDmgOrderCodeInput').value = opts.orderCode ? String(opts.orderCode) : '';
            document.getElementById('qrDmgProductCodeInput').value = opts.productCode ? String(opts.productCode) : '';
            document.getElementById('qrDmgNoteInput').value = opts.note ? String(opts.note) : '';
            document.getElementById('qrDmgOrderClearBtn')?.classList.toggle('hidden', !opts.orderId && !opts.orderCode);
            document.getElementById('qrDmgOrderSuggestBox')?.classList.add('hidden');

            qrDmgPhotoDataList = [];
            renderQrDmgPhotoPreviews();

            if (opts.orderId) {
                loadQrDmgOrderPlates(opts.orderId);
            } else {
                document.getElementById('qrDmgOrderPlatesWrap')?.classList.add('hidden');
            }

            modal.classList.remove('hidden');
        };

        window.closeQrDamageReportModal = function () {
            document.getElementById('qrDamageReportModal')?.classList.add('hidden');
            document.getElementById('qrDmgOrderSuggestBox')?.classList.add('hidden');
        };

        window.appendQrDmgQuickNote = function (text) {
            const el = document.getElementById('qrDmgNoteInput');
            if (!el) return;
            const cur = el.value.trim();
            if (cur.includes(text)) return;
            el.value = cur ? (cur + '; ' + text) : text;
            el.focus();
        };

        window.clearQrDmgOrderSelection = function () {
            document.getElementById('qrDmgOrderId').value = '';
            document.getElementById('qrDmgOrderCodeInput').value = '';
            document.getElementById('qrDmgOrderClearBtn')?.classList.add('hidden');
            document.getElementById('qrDmgOrderPlatesWrap')?.classList.add('hidden');
            document.getElementById('qrDmgOrderPlatesChips').innerHTML = '';
        };

        async function fetchQrDmgOrderSuggestions(q) {
            const box = document.getElementById('qrDmgOrderSuggestBox');
            if (!box) return;
            try {
                const resp = await fetch(`${QR_DMG_LOOKUP_URL}?q=${encodeURIComponent(q || '')}`, {
                    headers: { 'Accept': 'application/json' },
                });
                const json = await resp.json();
                const orders = json.orders || [];
                if (!orders.length) {
                    box.innerHTML = `<div class="px-3 py-2 text-[11px] text-neutral-400">Không tìm thấy đơn phù hợp (bạn vẫn có thể tự gõ mã tay)</div>`;
                    box.classList.remove('hidden');
                    return;
                }
                box.innerHTML = orders.map((o) => `
                    <button type="button" data-order-id="${Number(o.id)}" data-order-code="${escQrHtml(o.order_code)}"
                        onclick="selectQrDmgOrder(this.dataset.orderId, this.dataset.orderCode)"
                        class="w-full text-left px-3 py-2 hover:bg-neutral-50 dark:hover:bg-neutral-800 flex items-center justify-between gap-2 text-xs">
                        <span class="font-mono font-bold text-primary-600">${escQrHtml(o.order_code)}</span>
                        <span class="text-neutral-600 dark:text-neutral-300 truncate">${escQrHtml(o.customer_name)}</span>
                    </button>
                `).join('');
                box.classList.remove('hidden');
            } catch (e) {
                box.classList.add('hidden');
            }
        }

        window.onQrDmgOrderSearchFocus = function () {
            const val = document.getElementById('qrDmgOrderCodeInput')?.value || '';
            if (!document.getElementById('qrDmgOrderId').value) {
                fetchQrDmgOrderSuggestions(val.trim());
            }
        };

        window.onQrDmgOrderSearchInput = function (val) {
            document.getElementById('qrDmgOrderId').value = '';
            document.getElementById('qrDmgOrderClearBtn')?.classList.toggle('hidden', !val.trim());
            if (qrDmgSearchTimer) clearTimeout(qrDmgSearchTimer);
            qrDmgSearchTimer = setTimeout(() => fetchQrDmgOrderSuggestions(val.trim()), 220);
        };

        window.selectQrDmgOrder = function (orderId, orderCode) {
            document.getElementById('qrDmgOrderId').value = String(orderId);
            document.getElementById('qrDmgOrderCodeInput').value = orderCode || '';
            document.getElementById('qrDmgOrderClearBtn')?.classList.remove('hidden');
            document.getElementById('qrDmgOrderSuggestBox')?.classList.add('hidden');
            loadQrDmgOrderPlates(orderId);
        };

        async function loadQrDmgOrderPlates(orderId) {
            const wrap = document.getElementById('qrDmgOrderPlatesWrap');
            const chips = document.getElementById('qrDmgOrderPlatesChips');
            if (!wrap || !chips) return;
            try {
                const resp = await fetch(`${QR_DMG_LOOKUP_URL}?order_id=${encodeURIComponent(orderId)}`, {
                    headers: { 'Accept': 'application/json' },
                });
                const json = await resp.json();
                const plates = json.plates || [];
                if (!plates.length) {
                    wrap.classList.add('hidden');
                    chips.innerHTML = '';
                    return;
                }
                chips.innerHTML = plates.slice(0, 60).map((p) => `
                    <button type="button" data-code="${escQrHtml(p.product_code)}" onclick="pickQrDmgPlateCode(this.dataset.code)"
                        class="px-2 py-0.5 rounded-lg border border-neutral-200 dark:border-neutral-700 bg-white dark:bg-neutral-900 hover:border-rose-400 hover:bg-rose-50 text-[11px] font-mono font-semibold text-neutral-700 dark:text-neutral-200 transition-colors"
                        title="${escQrHtml(p.product_name)}">
                        ${escQrHtml(p.product_code)}
                    </button>
                `).join('');
                wrap.classList.remove('hidden');
            } catch (e) {
                wrap.classList.add('hidden');
            }
        }

        window.pickQrDmgPlateCode = function (code) {
            const input = document.getElementById('qrDmgProductCodeInput');
            if (input) input.value = code || '';
        };

        function compressImageToDataUrl(file) {
            return new Promise((resolve) => {
                const reader = new FileReader();
                reader.onload = function (ev) {
                    const img = new Image();
                    img.onload = function () {
                        try {
                            const maxDim = 1400;
                            let w = img.width;
                            let h = img.height;
                            if (w > maxDim || h > maxDim) {
                                const scale = Math.min(maxDim / w, maxDim / h);
                                w = Math.round(w * scale);
                                h = Math.round(h * scale);
                            }
                            const canvas = document.createElement('canvas');
                            canvas.width = w;
                            canvas.height = h;
                            const ctx = canvas.getContext('2d');
                            ctx.drawImage(img, 0, 0, w, h);
                            const dataUrl = canvas.toDataURL('image/jpeg', 0.82);
                            resolve({ previewUrl: dataUrl, dataUrl, rawFile: null });
                        } catch (err) {
                            resolve({ previewUrl: ev.target.result, dataUrl: null, rawFile: file });
                        }
                    };
                    img.onerror = function () {
                        resolve({ previewUrl: ev.target.result, dataUrl: null, rawFile: file });
                    };
                    img.src = ev.target.result;
                };
                reader.onerror = function () {
                    resolve(null);
                };
                reader.readAsDataURL(file);
            });
        }

        window.handleQrDmgFilesSelected = async function (fileList) {
            if (!fileList || !fileList.length) return;
            for (const file of Array.from(fileList)) {
                if (qrDmgPhotoDataList.length >= 5) {
                    showQrDmgAlert('Tối đa 5 ảnh cho mỗi báo cáo.', false);
                    break;
                }
                if (!String(file.type || '').startsWith('image/')) continue;
                const compressed = await compressImageToDataUrl(file);
                if (compressed) {
                    qrDmgPhotoDataList.push(compressed);
                }
            }
            renderQrDmgPhotoPreviews();
        };

        window.removeQrDmgPhoto = function (idx) {
            qrDmgPhotoDataList.splice(idx, 1);
            renderQrDmgPhotoPreviews();
        };

        function renderQrDmgPhotoPreviews() {
            const grid = document.getElementById('qrDmgPhotoPreviewGrid');
            const label = document.getElementById('qrDmgPhotoCountLabel');
            if (label) label.textContent = `${qrDmgPhotoDataList.length}/5 ảnh`;
            if (!grid) return;

            if (!qrDmgPhotoDataList.length) {
                grid.innerHTML = '';
                grid.classList.add('hidden');
                return;
            }

            grid.classList.remove('hidden');
            grid.innerHTML = qrDmgPhotoDataList.map((item, idx) => `
                <div class="relative aspect-square rounded-xl overflow-hidden border border-neutral-200 dark:border-neutral-700 bg-neutral-100">
                    <img src="${item.previewUrl}" class="w-full h-full object-cover">
                    <button type="button" onclick="removeQrDmgPhoto(${idx})"
                        class="absolute top-1 right-1 w-5 h-5 rounded-full bg-black/70 hover:bg-rose-600 text-white flex items-center justify-center text-xs leading-none">
                        &times;
                    </button>
                </div>
            `).join('');
        }

        window.submitQrDamageReport = async function (e) {
            e.preventDefault();
            if (qrDmgSubmitting) return;

            const note = (document.getElementById('qrDmgNoteInput')?.value || '').trim();
            if (!note && qrDmgPhotoDataList.length === 0) {
                showQrDmgAlert('Vui lòng nhập ghi chú mô tả tình trạng hoặc chụp/chọn ít nhất 1 ảnh.', false);
                return;
            }

            qrDmgSubmitting = true;
            const btn = document.getElementById('qrDmgSubmitBtn');
            const lbl = document.getElementById('qrDmgSubmitLabel');
            if (btn) btn.disabled = true;
            if (lbl) lbl.textContent = 'Đang gửi...';

            try {
                const fd = new FormData();
                fd.append('_token', QR_DMG_CSRF);
                fd.append('process_step', document.getElementById('qrDmgStepSelect')?.value || 'other');
                fd.append('issue_type', document.getElementById('qrDmgIssueSelect')?.value || 'torn');
                fd.append('order_id', document.getElementById('qrDmgOrderId')?.value || '');
                fd.append('order_code', document.getElementById('qrDmgOrderCodeInput')?.value || '');
                fd.append('product_code', document.getElementById('qrDmgProductCodeInput')?.value || '');
                fd.append('note', note);

                qrDmgPhotoDataList.forEach((p) => {
                    if (p.dataUrl) {
                        fd.append('photo_data[]', p.dataUrl);
                    } else if (p.rawFile) {
                        fd.append('photos[]', p.rawFile);
                    }
                });

                const resp = await fetch(QR_DMG_STORE_URL, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': QR_DMG_CSRF },
                    body: fd,
                });
                const json = await resp.json();
                if (!resp.ok || !json.success) {
                    throw new Error(json.message || 'Không thể gửi báo cáo.');
                }

                if (typeof json.pending_count !== 'undefined') {
                    document.querySelectorAll('[data-role="qr-damage-pending-badge"]').forEach((el) => {
                        el.textContent = String(json.pending_count);
                        el.classList.toggle('hidden', Number(json.pending_count) <= 0);
                    });
                }

                showQrDmgAlert(json.message || 'Đã gửi báo cáo & thông báo thành công!', true);
                if (typeof window.fetchNotifications === 'function') {
                    window.fetchNotifications(false);
                }
                setTimeout(() => {
                    window.closeQrDamageReportModal();
                    if (window.location.pathname.includes('/processes/qr-reports')) {
                        window.location.reload();
                    }
                }, 900);
            } catch (err) {
                showQrDmgAlert(err.message || 'Lỗi kết nối khi gửi báo cáo.', false);
            } finally {
                qrDmgSubmitting = false;
                if (btn) btn.disabled = false;
                if (lbl) lbl.textContent = 'Gửi báo cáo & Thông báo';
            }
        };

        document.addEventListener('click', function (ev) {
            const box = document.getElementById('qrDmgOrderSuggestBox');
            const input = document.getElementById('qrDmgOrderCodeInput');
            if (box && input && !box.contains(ev.target) && ev.target !== input) {
                box.classList.add('hidden');
            }
        });
    })();
</script>
@endonce
