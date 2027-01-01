@php
    $rawDailyStep = $stepConfig['step'] ?? '';
    $dailyDefaultStep = $rawDailyStep === 'plate-export'
        ? 'plate-export'
        : (in_array($rawDailyStep, ['cnc', 'cnc-don', 'cnc-doi'], true) ? 'cnc' : 'plate-export');
    $dailyToday = now()->toDateString();
@endphp

<x-modal name="daily-inventory-modal" maxWidth="7xl">
    <div style="display: flex; flex-direction: column; max-height: 92vh; overflow: hidden;">
        {{-- Header --}}
        <div class="px-5 py-3.5 border-b border-neutral-200 flex items-center justify-between" style="flex-shrink: 0; background-color: #eef2ff;">
            <div class="flex items-center gap-2.5">
                <div class="w-9 h-9 rounded-xl flex items-center justify-center" style="background-color: #e0e7ff; color: #4338ca;">
                    <iconify-icon icon="lucide:package-plus" class="text-lg"></iconify-icon>
                </div>
                <div>
                    <h5 class="font-bold text-base text-neutral-800 m-0">Xuất / Nhập kho cuối ngày</h5>
                    <p class="text-xs text-neutral-500 m-0 mt-0.5">Tổng hợp toàn bộ số tấm đã quét hoàn thành trong ngày để tạo 1 Phiếu Xuất Kho (PXK) hoặc Phiếu Nhập Kho (PNK).</p>
                </div>
            </div>
            <button type="button" onclick="closeModal('daily-inventory-modal')" class="text-neutral-400 hover:text-neutral-700 text-2xl leading-none">&times;</button>
        </div>

        {{-- Body --}}
        <div style="flex: 1 1 auto; min-height: 0; display: flex; flex-direction: column; gap: 12px; padding: 16px 20px; overflow: hidden;">
            {{-- Bộ điều khiển trên cùng --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2.5" style="flex-shrink: 0;">
                <div>
                    <label class="text-[11px] font-semibold text-neutral-600 block mb-1">Loại phiếu kho</label>
                    <div class="flex rounded-lg border border-neutral-300 overflow-hidden bg-white">
                        <button type="button" id="di-btn-issue" onclick="setDailyVoucherType('issue')"
                            class="flex-1 py-1.5 px-2 text-xs font-bold transition cursor-pointer border-0"
                            style="background-color: #dc2626; color: #ffffff;">
                            Xuất kho (PXK)
                        </button>
                        <button type="button" id="di-btn-receipt" onclick="setDailyVoucherType('receipt')"
                            class="flex-1 py-1.5 px-2 text-xs font-bold transition cursor-pointer border-0"
                            style="background-color: #ffffff; color: #374151;">
                            Nhập kho (PNK)
                        </button>
                    </div>
                </div>

                <div>
                    <label class="text-[11px] font-semibold text-neutral-600 block mb-1">Lấy số liệu quét từ</label>
                    <select id="di-step" onchange="loadDailyInventoryPreview()" class="form-select form-select-sm rounded-lg text-xs w-full border-neutral-300 font-semibold">
                        <option value="pressing" {{ $dailyDefaultStep === 'pressing' ? 'selected' : '' }}>Ép ván (/processes/pressing)</option>
                        <option value="plate-export" {{ $dailyDefaultStep === 'plate-export' ? 'selected' : '' }}>Xuất tấm (/processes/plate-export)</option>
                        <option value="cnc" {{ $dailyDefaultStep === 'cnc' ? 'selected' : '' }}>Cắt CNC (/processes/cnc)</option>
                    </select>
                </div>

                <div>
                    <label class="text-[11px] font-semibold text-neutral-600 block mb-1">Ngày tổng hợp</label>
                    <input type="date" id="di-date" value="{{ $dailyToday }}" onchange="loadDailyInventoryPreview()"
                        class="form-control form-control-sm rounded-lg text-xs w-full border-neutral-300 font-bold">
                </div>

                <div>
                    <label class="text-[11px] font-semibold text-neutral-600 block mb-1">Kho áp dụng</label>
                    <select id="di-warehouse" class="form-select form-select-sm rounded-lg text-xs w-full border-neutral-300 font-semibold">
                        <option value="">Đang tải kho...</option>
                    </select>
                </div>

                <div>
                    <label class="text-[11px] font-semibold text-neutral-600 block mb-1">Ghi chú phiếu (tùy chọn)</label>
                    <input type="text" id="di-notes" placeholder="VD: Xuất ván cắt cuối ca..."
                        class="form-control form-control-sm rounded-lg text-xs w-full border-neutral-300">
                </div>
            </div>

            {{-- Loading --}}
            <div id="di-loading" class="py-10 text-center" style="display: none;">
                <iconify-icon icon="lucide:loader-2" class="text-3xl text-indigo-600 animate-spin inline-block"></iconify-icon>
                <div class="text-xs text-neutral-500 mt-2 font-medium">Đang tổng hợp số tấm đã quét trong ngày...</div>
            </div>

            {{-- Kết quả & Bảng --}}
            <div id="di-content" style="display: none; flex: 1 1 auto; min-height: 0; flex-direction: column; gap: 10px; overflow: hidden;">
                {{-- Thanh thống kê & nút chọn chế độ điền SL --}}
                <div class="flex items-center justify-between flex-wrap gap-2" style="flex-shrink: 0;">
                    <div class="flex items-center flex-wrap gap-2 text-xs">
                        <span class="px-2.5 py-1 rounded-lg bg-indigo-50 text-indigo-700 border border-indigo-200 font-semibold">
                            Tổng tem quét: <strong id="di-stat-plates">0</strong>
                        </span>
                        <span class="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 font-semibold">
                            SL ván theo đơn: <strong id="di-stat-supplies">0</strong>
                        </span>
                        <span class="px-2.5 py-1 rounded-lg bg-neutral-100 text-neutral-700 border border-neutral-200 font-semibold">
                            Loại ván: <strong id="di-stat-materials">0</strong> · Đơn: <strong id="di-stat-orders">0</strong>
                        </span>
                    </div>

                    <div class="flex items-center gap-1.5 flex-wrap">
                        <button type="button" onclick="applyDailyQtyMode('scanned')"
                            class="btn btn-xs bg-white border border-neutral-300 hover:bg-neutral-100 text-neutral-700 text-[11px] px-2.5 py-1 rounded-lg font-semibold">
                            Lấy SL = Số tem quét
                        </button>
                        <button type="button" onclick="applyDailyQtyMode('supply')"
                            class="btn btn-xs bg-white border border-neutral-300 hover:bg-neutral-100 text-neutral-700 text-[11px] px-2.5 py-1 rounded-lg font-semibold">
                            Lấy SL = Tấm nguyên theo đơn
                        </button>
                        <button type="button" onclick="addManualDailyRow()"
                            class="btn btn-xs bg-indigo-50 border border-indigo-200 hover:bg-indigo-100 text-indigo-700 text-[11px] px-2.5 py-1 rounded-lg font-semibold">
                            + Thêm dòng ván
                        </button>
                    </div>
                </div>

                {{-- Cảnh báo phiếu đã tạo trong ngày nếu có --}}
                <div id="di-existing-banner" class="rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800" style="display: none; flex-shrink: 0;"></div>

                {{-- Thông báo vừa tạo thành công --}}
                <div id="di-success-banner" class="rounded-xl border border-emerald-300 bg-emerald-50 px-3.5 py-2.5 text-xs text-emerald-800 flex items-center justify-between flex-wrap gap-2" style="display: none; flex-shrink: 0;"></div>

                {{-- Bảng vật tư --}}
                <div class="border border-neutral-200 rounded-xl overflow-hidden" style="flex: 1 1 auto; min-height: 0; display: flex; flex-direction: column;">
                    <div class="scroll-sm" style="flex: 1 1 auto; min-height: 160px; max-height: calc(92vh - 330px); overflow-y: auto; overflow-x: auto;">
                        <table class="table sm-table mb-0 w-full">
                            <thead style="position: sticky; top: 0; z-index: 10; background-color: #f3f4f6;">
                                <tr>
                                    <th class="w-10 text-center">
                                        <input type="checkbox" id="di-select-all" onchange="toggleDailySelectAll(this.checked)"
                                            class="rounded text-indigo-600 border-neutral-300 w-4 h-4 cursor-pointer">
                                    </th>
                                    <th class="min-w-[230px]">Vật tư trên đơn / Lệnh ép</th>
                                    <th class="min-w-[260px]">Ánh xạ vật tư trong Kho</th>
                                    <th class="w-24 text-center">Tem quét</th>
                                    <th class="w-24 text-center">Tấm đơn</th>
                                    <th class="w-28 text-center">SL lập phiếu</th>
                                    <th class="min-w-[220px]">Chi tiết đơn hàng trong ngày</th>
                                </tr>
                            </thead>
                            <tbody id="di-tbody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        {{-- Footer --}}
        <div class="px-5 py-3.5 border-t border-neutral-200 bg-neutral-50 flex items-center justify-between flex-wrap gap-3" style="flex-shrink: 0;">
            <div class="flex items-center gap-2">
                <button type="button" onclick="loadDailyInventoryPreview()"
                    class="btn bg-white border border-neutral-300 hover:bg-neutral-100 text-neutral-700 text-xs px-3 py-2 rounded-xl font-semibold flex items-center gap-1.5">
                    <iconify-icon icon="lucide:refresh-cw" class="text-sm"></iconify-icon>
                    <span>Tải lại số liệu</span>
                </button>
                <span class="text-xs font-semibold text-neutral-600" id="di-selected-summary">Đang chọn: 0 dòng (0 tấm)</span>
            </div>

            <div class="flex items-center gap-2.5">
                <button type="button" onclick="closeModal('daily-inventory-modal')" class="btn btn-neutral px-4 py-2 text-xs rounded-xl font-semibold">Đóng</button>
                <button type="button" id="di-submit-btn" onclick="submitDailyInventoryVoucher()"
                    class="btn px-5 py-2 text-xs rounded-xl font-semibold flex items-center gap-1.5 shadow-sm"
                    style="background-color: #dc2626; color: #ffffff; border: none;">
                    <iconify-icon icon="lucide:file-check" class="text-base"></iconify-icon>
                    <span id="di-submit-label">Tạo Phiếu Xuất Kho (PXK)</span>
                </button>
            </div>
        </div>
    </div>
</x-modal>

<script>
let diVoucherType = 'issue';
let diRows = [];
let diMaterials = [];
let diWarehousesLoaded = false;

function escapeDiHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function openDailyInventoryModal() {
    openModal('daily-inventory-modal');
    const successEl = document.getElementById('di-success-banner');
    if (successEl) successEl.style.display = 'none';
    loadDailyInventoryPreview();
}

function setDailyVoucherType(type) {
    diVoucherType = type === 'receipt' ? 'receipt' : 'issue';
    const btnIssue = document.getElementById('di-btn-issue');
    const btnReceipt = document.getElementById('di-btn-receipt');
    const submitBtn = document.getElementById('di-submit-btn');
    const submitLabel = document.getElementById('di-submit-label');

    if (btnIssue) {
        btnIssue.style.backgroundColor = diVoucherType === 'issue' ? '#dc2626' : '#ffffff';
        btnIssue.style.color = diVoucherType === 'issue' ? '#ffffff' : '#374151';
    }
    if (btnReceipt) {
        btnReceipt.style.backgroundColor = diVoucherType === 'receipt' ? '#059669' : '#ffffff';
        btnReceipt.style.color = diVoucherType === 'receipt' ? '#ffffff' : '#374151';
    }
    if (submitBtn) {
        submitBtn.style.backgroundColor = diVoucherType === 'issue' ? '#dc2626' : '#059669';
    }
    if (submitLabel) {
        submitLabel.textContent = diVoucherType === 'issue'
            ? 'Tạo Phiếu Xuất Kho (PXK)'
            : 'Tạo Phiếu Nhập Kho (PNK)';
    }
}

async function loadDailyInventoryPreview() {
    const loadingEl = document.getElementById('di-loading');
    const contentEl = document.getElementById('di-content');
    const step = document.getElementById('di-step')?.value || 'pressing';
    const date = document.getElementById('di-date')?.value || '{{ $dailyToday }}';
    const warehouseId = document.getElementById('di-warehouse')?.value || '';

    if (loadingEl) loadingEl.style.display = 'block';
    if (contentEl) contentEl.style.display = 'none';

    try {
        const params = new URLSearchParams({ step, date });
        if (warehouseId) params.set('warehouse_id', warehouseId);

        const res = await fetch(`{{ route('processes.daily-inventory.preview') }}?${params.toString()}`, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await res.json();
        if (!res.ok || !data.success) {
            throw new Error(data.message || 'Không thể tải dữ liệu.');
        }

        diMaterials = data.materials || [];

        const whSelect = document.getElementById('di-warehouse');
        if (whSelect && (!diWarehousesLoaded || whSelect.options.length <= 1)) {
            const whList = data.warehouses || [];
            whSelect.innerHTML = whList.map(w =>
                `<option value="${w.id}" ${Number(w.id) === Number(data.default_warehouse_id) ? 'selected' : ''}>${escapeDiHtml(w.name)} (${escapeDiHtml(w.code)})</option>`
            ).join('');
            diWarehousesLoaded = true;
        }

        document.getElementById('di-stat-plates').textContent = data.summary?.total_scanned_plates ?? 0;
        document.getElementById('di-stat-supplies').textContent = data.summary?.total_supplies_qty ?? 0;
        document.getElementById('di-stat-materials').textContent = data.summary?.total_materials ?? 0;
        document.getElementById('di-stat-orders').textContent = data.summary?.total_orders ?? 0;

        const existingBanner = document.getElementById('di-existing-banner');
        const existingList = data.existing_vouchers || [];
        if (existingBanner) {
            if (existingList.length > 0) {
                const links = existingList.map(v =>
                    `<a href="${escapeDiHtml(v.url)}" target="_blank" class="underline font-bold text-amber-900">${escapeDiHtml(v.code)} (${v.total_quantity} tấm · ${escapeDiHtml(v.time)})</a>`
                ).join(', ');
                existingBanner.innerHTML = `<strong>Lưu ý:</strong> Ngày ${escapeDiHtml(data.date_label)} đã có phiếu kho cuối ngày: ${links}.`;
                existingBanner.style.display = 'block';
            } else {
                existingBanner.style.display = 'none';
            }
        }

        diRows = (data.rows || []).map((r, idx) => ({
            ...r,
            row_id: 'di_' + idx + '_' + Date.now(),
            quantity: r.scanned_plates_count > 0 ? r.scanned_plates_count : (r.order_supplies_qty || 1),
            checked: !!r.material_id,
        }));

        renderDailyInventoryTable();

        if (loadingEl) loadingEl.style.display = 'none';
        if (contentEl) contentEl.style.display = 'flex';
    } catch (err) {
        if (loadingEl) loadingEl.style.display = 'none';
        alert(err.message || 'Lỗi khi tổng hợp số liệu.');
    }
}

function buildDailyMaterialOptionsHtml(selectedMatId) {
    let opts = '<option value="">-- Chọn vật tư trong kho --</option>';
    let hasSelected = selectedMatId === '';

    diMaterials.forEach(m => {
        const sel = String(m.id) === String(selectedMatId) ? 'selected' : '';
        if (sel) hasSelected = true;
        opts += `<option value="${escapeDiHtml(m.id)}" ${sel}>${escapeDiHtml(m.code)} - ${escapeDiHtml(m.name)} (Tồn: ${m.current_stock})</option>`;
    });

    if (selectedMatId && !hasSelected) {
        opts += `<option value="${escapeDiHtml(selectedMatId)}" selected>${escapeDiHtml(selectedMatId)} (Theo mã ván)</option>`;
    }
    return opts;
}

function renderDailyInventoryTable() {
    const tbody = document.getElementById('di-tbody');
    if (!tbody) return;

    if (diRows.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" class="text-center text-xs text-neutral-400 py-8">Không có tấm nào được quét hoàn thành trong ngày này. Bạn vẫn có thể bấm <strong>+ Thêm dòng ván</strong> nếu muốn lập phiếu thủ công.</td></tr>';
        updateDailyInventorySelectionSummary();
        return;
    }

    tbody.innerHTML = diRows.map((r, idx) => `
        <tr class="${r.checked ? 'bg-indigo-50/30' : ''}">
            <td class="text-center align-middle">
                <input type="checkbox" ${r.checked ? 'checked' : ''} onchange="toggleDailyRow(${idx}, this.checked)"
                    class="rounded text-indigo-600 border-neutral-300 w-4 h-4 cursor-pointer">
            </td>
            <td class="align-middle py-2">
                <div class="text-xs font-bold text-neutral-800">${escapeDiHtml(r.material_code)}</div>
                <div class="text-[11px] text-neutral-500">${escapeDiHtml(r.supply_label || r.material_name)}</div>
            </td>
            <td class="align-middle py-2">
                <select onchange="changeDailyRowMaterial(${idx}, this.value)"
                    class="form-select form-select-sm rounded-lg text-xs w-full border-neutral-300 ${!r.material_id ? 'border-amber-400 bg-amber-50' : ''}">
                    ${buildDailyMaterialOptionsHtml(r.material_id)}
                </select>
            </td>
            <td class="text-center align-middle">
                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                    ${r.scanned_plates_count}
                </span>
            </td>
            <td class="text-center align-middle text-xs font-semibold text-neutral-700">
                ${r.order_supplies_qty > 0 ? r.order_supplies_qty : '—'}
            </td>
            <td class="text-center align-middle">
                <input type="number" step="0.01" min="0" value="${r.quantity}"
                    oninput="updateDailyRowQty(${idx}, this.value)"
                    class="form-control form-control-sm rounded-lg text-xs text-center font-bold border-neutral-300 w-24 mx-auto">
            </td>
            <td class="align-middle py-2">
                <input type="text" value="${escapeDiHtml(r.notes)}" oninput="diRows[${idx}].notes = this.value"
                    class="form-control form-control-sm rounded-lg text-[11px] border-neutral-200 w-full">
            </td>
        </tr>
    `).join('');

    updateDailyInventorySelectionSummary();
}

function toggleDailyRow(idx, checked) {
    if (!diRows[idx]) return;
    diRows[idx].checked = !!checked;
    updateDailyInventorySelectionSummary();
}

function toggleDailySelectAll(checked) {
    diRows.forEach(r => { r.checked = !!checked; });
    renderDailyInventoryTable();
}

function changeDailyRowMaterial(idx, matId) {
    if (!diRows[idx]) return;
    diRows[idx].material_id = matId;
    const found = diMaterials.find(m => String(m.id) === String(matId));
    if (found) {
        diRows[idx].cost_price = found.cost_price;
        diRows[idx].checked = true;
    }
    updateDailyInventorySelectionSummary();
}

function updateDailyRowQty(idx, val) {
    if (!diRows[idx]) return;
    diRows[idx].quantity = parseFloat(val) || 0;
    if (diRows[idx].quantity > 0 && diRows[idx].material_id) {
        diRows[idx].checked = true;
    }
    updateDailyInventorySelectionSummary();
}

function applyDailyQtyMode(mode) {
    diRows.forEach(r => {
        if (mode === 'supply') {
            r.quantity = r.order_supplies_qty > 0 ? r.order_supplies_qty : r.scanned_plates_count;
        } else {
            r.quantity = r.scanned_plates_count > 0 ? r.scanned_plates_count : r.order_supplies_qty;
        }
    });
    renderDailyInventoryTable();
}

function addManualDailyRow() {
    diRows.push({
        group_key: 'manual_' + Date.now(),
        material_id: '',
        material_code: 'Thủ công',
        material_name: 'Thêm ngoài danh sách quét',
        supply_label: 'Thêm thủ công',
        unit: 'Tấm',
        cost_price: 0,
        current_stock: 0,
        matched: false,
        scanned_plates_count: 0,
        order_supplies_qty: 0,
        orders_count: 0,
        orders_detail: '',
        notes: 'Bổ sung cuối ngày',
        quantity: 1,
        checked: false,
    });
    renderDailyInventoryTable();
}

function getSelectedDailyItems() {
    return diRows
        .filter(r => r.checked && r.material_id && Number(r.quantity) > 0)
        .map(r => ({
            material_id: r.material_id,
            quantity: Number(r.quantity),
            unit_price: Number(r.cost_price) || 0,
            notes: r.notes || '',
        }));
}

function updateDailyInventorySelectionSummary() {
    const items = getSelectedDailyItems();
    const totalQty = items.reduce((sum, it) => sum + it.quantity, 0);
    const selectAllEl = document.getElementById('di-select-all');
    if (selectAllEl) {
        selectAllEl.checked = diRows.length > 0 && diRows.every(r => r.checked);
    }
    const sumEl = document.getElementById('di-selected-summary');
    if (sumEl) {
        sumEl.textContent = `Đang chọn: ${items.length} dòng (${Number(totalQty.toFixed(2))} tấm)`;
    }
}

async function submitDailyInventoryVoucher() {
    const items = getSelectedDailyItems();
    if (items.length === 0) {
        alert('Vui lòng chọn ít nhất 1 dòng đã ánh xạ vật tư trong kho và có số lượng > 0.');
        return;
    }

    const warehouseId = document.getElementById('di-warehouse')?.value;
    if (!warehouseId) {
        alert('Vui lòng chọn kho áp dụng.');
        return;
    }

    const step = document.getElementById('di-step')?.value || 'pressing';
    const date = document.getElementById('di-date')?.value;
    const notes = document.getElementById('di-notes')?.value || '';
    const actionName = diVoucherType === 'issue' ? 'Phiếu Xuất Kho (PXK)' : 'Phiếu Nhập Kho (PNK)';
    const totalQty = items.reduce((s, i) => s + i.quantity, 0);

    if (!confirm(`Xác nhận tạo ${actionName} ngày ${date} cho ${items.length} dòng vật tư (Tổng: ${totalQty} tấm)?`)) {
        return;
    }

    const btn = document.getElementById('di-submit-btn');
    if (btn) btn.disabled = true;

    try {
        const res = await fetch('{{ route("processes.daily-inventory.store") }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                voucher_type: diVoucherType,
                step,
                warehouse_id: Number(warehouseId),
                date,
                notes,
                items,
            }),
        });
        const data = await res.json();
        if (!res.ok || !data.success) {
            throw new Error(data.message || 'Không thể tạo phiếu kho.');
        }

        const successBanner = document.getElementById('di-success-banner');
        if (successBanner) {
            successBanner.innerHTML = `
                <span><strong>${escapeDiHtml(data.message)}</strong></span>
                <div class="flex items-center gap-2">
                    <a href="${escapeDiHtml(data.redirect_url)}" target="_blank" class="px-2.5 py-1 rounded-lg bg-emerald-600 text-white font-semibold hover:opacity-90">Xem phiếu</a>
                    <a href="${escapeDiHtml(data.print_url)}" target="_blank" class="px-2.5 py-1 rounded-lg bg-white border border-emerald-400 text-emerald-700 font-semibold hover:bg-emerald-100">In phiếu</a>
                </div>
            `;
            successBanner.style.display = 'flex';
        }
        loadDailyInventoryPreview();
    } catch (err) {
        alert(err.message || 'Lỗi khi tạo phiếu kho.');
    } finally {
        if (btn) btn.disabled = false;
    }
}
</script>
