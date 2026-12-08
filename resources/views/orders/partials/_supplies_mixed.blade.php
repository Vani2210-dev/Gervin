@php
    $isWarranty = isset($acrylicOrder) && $acrylicOrder->relation_type === 'warranty';
    $isRework = isset($acrylicOrder) && $acrylicOrder->relation_type === 'rework';
    $hasPaymentDetails = isset($acrylicOrder) && $acrylicOrder->paymentDetails && $acrylicOrder->paymentDetails->count() > 0;
    if (!$hasPaymentDetails && old('payment_details')) {
        $hasPaymentDetails = count(old('payment_details')) > 0;
    }

    $rawOrderType = $currentOrderType ?? ($acrylicOrder->type ?? 'acrylic');
    $defaultSupplyType = \App\Models\OrderSupply::normalizeSupplyType($rawOrderType) ?? 'acrylic';

    $supplies = collect();
    if (old('supplies')) {
        foreach (old('supplies') as $sData) {
            $sType = \App\Models\OrderSupply::normalizeSupplyType($sData['supply_type'] ?? null) ?? $defaultSupplyType;
            $supply = new \stdClass();
            $supply->id = $sData['id'] ?? null;
            $supply->supply_type = $sType;
            $supply->order_supply_code = $sData['order_supply_code'] ?? null;
            $supply->supply_name = $sData['supply_name'] ?? '';
            $supply->quantity = $sData['quantity'] ?? 0;
            $supply->inventory_action = $sData['inventory_action'] ?? 'add';
            $supply->formula = $sData['formula'] ?? null;

            $items = collect();
            if (isset($sData['items']) && is_array($sData['items'])) {
                foreach ($sData['items'] as $iData) {
                    $item = new \stdClass();
                    foreach ($iData as $k => $v) {
                        $item->{$k} = $v;
                    }
                    $rawTotalPrice = $iData['total_price'] ?? 0;
                    if (is_string($rawTotalPrice)) {
                        $rawTotalPrice = str_replace(['.', ',', ' ', 'đ', '₫'], '', $rawTotalPrice);
                    }
                    $item->total_price = is_numeric($rawTotalPrice) ? (float)$rawTotalPrice : 0;
                    if ($sType === 'min_late') {
                        $item->size = [
                            'height' => $iData['height'] ?? '',
                            'width'  => $iData['width'] ?? '',
                        ];
                        $item->edge_gluing = [
                            'height_1' => $iData['edge_gluing']['height_1'] ?? '',
                            'height_2' => $iData['edge_gluing']['height_2'] ?? '',
                            'width_1'  => $iData['edge_gluing']['width_1'] ?? '',
                            'width_2'  => $iData['edge_gluing']['width_2'] ?? '',
                        ];
                    }
                    $items->push($item);
                }
            }
            if ($sType === 'glass') {
                $supply->glassItems = $items;
            } elseif ($sType === 'min_late') {
                $supply->minLateItems = $items;
            } else {
                $supply->items = $items;
            }
            $supplies->push($supply);
        }
    } elseif (isset($acrylicOrder) && $acrylicOrder->supplies->count() > 0) {
        $supplies = $acrylicOrder->supplies;
    }

    $storageKey = $defaultSupplyType;
    $excelTriggerFn = $defaultSupplyType === 'glass'
        ? 'triggerGlassExcelImport()'
        : ($defaultSupplyType === 'min_late' ? 'triggerMinLateExcelUpload()' : 'triggerGlobalExcelImport()');
@endphp

<div class="order-supplies-popup bg-white border border-neutral-200 rounded-xl p-6 shadow-sm relative pt-8" data-order-supplies-zoom-panel data-order-supplies-storage-key="{{ $storageKey }}" data-order-supplies-zoom="100" data-order-supplies-visible-rows="5">
    <div class="absolute -top-3.5 left-6 bg-white px-3 flex items-center gap-2 z-10">
        <iconify-icon icon="lucide:package-open" class="text-xl text-primary-500"></iconify-icon>
        <h6 class="font-bold text-base text-neutral-800 m-0">Danh sách Vật tư & Sản phẩm</h6>
    </div>
    <div class="order-supplies-header flex items-center justify-between border-b border-neutral-100 pb-4 mb-5">
        <div class="flex flex-wrap items-center gap-2 ml-auto">
            <div class="flex items-center gap-2 hide-on-mobile">
                <span class="text-xs font-semibold uppercase tracking-wider text-neutral-500" style="white-space: nowrap !important; flex-shrink: 0 !important;">Hiển thị</span>
                <select data-order-supplies-visible-rows-select class="form-select form-select-sm w-28 rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500">
                    <option value="5" selected>5</option>
                    <option value="10">10</option>
                    <option value="25">25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
            </div>
            <div class="zoom-panel flex items-center gap-2 rounded-lg border border-neutral-200 bg-neutral-50 px-2 py-1 shadow-sm" style="display: none !important;">
                <button type="button" onclick="changeOrderSuppliesZoom(this, -10)" class="btn btn-icon btn-sm bg-white hover:bg-neutral-100 text-neutral-700 rounded-md p-1 h-7 w-7 flex items-center justify-center border border-neutral-200 shadow-sm transition-all" title="Thu nhỏ">
                    <iconify-icon icon="lucide:minus" class="text-xs"></iconify-icon>
                </button>
                <div class="min-w-[3rem] text-center text-xs font-semibold text-neutral-700">
                    <span data-order-supplies-zoom-label>100%</span>
                </div>
                <button type="button" onclick="changeOrderSuppliesZoom(this, 10)" class="btn btn-icon btn-sm bg-white hover:bg-neutral-100 text-neutral-700 rounded-md p-1 h-7 w-7 flex items-center justify-center border border-neutral-200 shadow-sm transition-all" title="Phóng to">
                    <iconify-icon icon="lucide:plus" class="text-xs"></iconify-icon>
                </button>
                <input data-order-supplies-zoom-range type="range" min="50" max="200" value="100" oninput="syncOrderSuppliesZoom(this)" class="w-24 accent-primary-500 h-1 cursor-pointer bg-neutral-200 rounded-lg appearance-none" />
            </div>
            <button type="button" onclick="previewOrder()" class="fullscreen-only-btn btn btn-sm bg-emerald-50 text-emerald-600 hover:bg-emerald-100 border border-emerald-200 rounded-lg flex items-center gap-1">
                <iconify-icon icon="lucide:eye" class="text-lg"></iconify-icon>
                <span>Xem trước</span>
            </button>
            <button type="button" onclick="toggleOrderSuppliesPopup(this)" class="btn btn-sm bg-light-100 hover:bg-neutral-200 text-dark rounded-lg flex items-center gap-1 hide-on-mobile" data-order-supplies-popup-button aria-expanded="false">
                <iconify-icon icon="lucide:maximize-2" class="text-lg" data-order-supplies-popup-icon></iconify-icon>
                <span data-order-supplies-popup-label>Phóng to</span>
            </button>
            <div class="relative inline-flex" id="mixed-excel-dropdown-wrap">
                <button type="button" onclick="{{ $excelTriggerFn }}" class="btn btn-sm bg-emerald-50 text-emerald-600 hover:bg-emerald-100 border border-emerald-200 rounded-l-lg flex items-center gap-1" title="Nhập danh sách từ file Excel (hoặc Copy trong Excel rồi nhấn Ctrl+V vào ô bất kỳ để dán hàng trăm dòng!)">
                    <iconify-icon icon="lucide:file-spreadsheet" class="text-lg"></iconify-icon>
                    <span class="mobile-hide-text">Nhập Excel</span>
                </button>
                <button type="button" onclick="document.getElementById('mixed-excel-dropdown-menu').classList.toggle('hidden')" class="btn btn-sm bg-emerald-50 text-emerald-600 hover:bg-emerald-100 border border-l-0 border-emerald-200 rounded-r-lg px-1.5 flex items-center" title="Chọn mẫu Excel theo từng loại form">
                    <iconify-icon icon="lucide:chevron-down" class="text-sm"></iconify-icon>
                </button>
                <div id="mixed-excel-dropdown-menu" class="hidden absolute right-0 top-full mt-1 w-56 bg-white border border-neutral-200 rounded-xl shadow-lg py-1.5 z-50">
                    <button type="button" onclick="document.getElementById('mixed-excel-dropdown-menu').classList.add('hidden'); triggerGlobalExcelImport();" class="w-full text-left px-3 py-2 text-xs font-semibold text-neutral-700 hover:bg-primary-50 hover:text-primary-700 flex items-center gap-2">
                        <iconify-icon icon="lucide:file-spreadsheet" class="text-primary-600 text-sm"></iconify-icon>
                        <span>Nhập Excel Lic (Acrylic)</span>
                    </button>
                    <button type="button" onclick="document.getElementById('mixed-excel-dropdown-menu').classList.add('hidden'); triggerGlassExcelImport();" class="w-full text-left px-3 py-2 text-xs font-semibold text-neutral-700 hover:bg-cyan-50 hover:text-cyan-700 flex items-center gap-2">
                        <iconify-icon icon="lucide:file-spreadsheet" class="text-cyan-600 text-sm"></iconify-icon>
                        <span>Nhập Excel Kính (Glass)</span>
                    </button>
                    <button type="button" onclick="document.getElementById('mixed-excel-dropdown-menu').classList.add('hidden'); triggerMinLateExcelUpload();" class="w-full text-left px-3 py-2 text-xs font-semibold text-neutral-700 hover:bg-amber-50 hover:text-amber-700 flex items-center gap-2">
                        <iconify-icon icon="lucide:file-spreadsheet" class="text-amber-600 text-sm"></iconify-icon>
                        <span>Nhập Excel Gia công (Min-Late)</span>
                    </button>
                </div>
            </div>
            <span class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-emerald-700 bg-emerald-50/80 rounded-lg border border-emerald-200 hide-on-mobile cursor-help" title="Mẹo: Bạn có thể copy 1 cột (hoặc nhiều cột) hàng trăm dòng trong Excel, click vào ô trong bảng và nhấn Ctrl+V để dán tự động!">
                <iconify-icon icon="lucide:clipboard-paste" class="text-emerald-600 text-sm"></iconify-icon>
                <span>Hỗ trợ Ctrl+V Excel</span>
            </span>
            <input type="file" id="excel-global-file-input" accept=".xlsx,.xls,.csv" style="display:none;">
            <input type="file" id="glass-excel-file-input" accept=".xlsx,.xls,.csv" style="display:none;">
            <input type="file" id="minLateExcelFileInput" accept=".xlsx,.xls,.csv" style="display:none;">
            @if(!$isWarranty && !$hasPaymentDetails)
                <button type="button" id="toggle-payment-details-btn" onclick="togglePaymentDetailsSection()" class="btn btn-sm bg-blue-50 text-blue-600 hover:bg-blue-100 border border-blue-200 rounded-lg flex items-center gap-1">
                    <iconify-icon icon="lucide:receipt" class="text-lg"></iconify-icon> <span>Thêm chi tiết hóa đơn</span>
                </button>
            @endif
            <button type="button" onclick="addOrderSupply()" class="btn btn-sm btn-primary rounded-lg flex items-center gap-1">
                <iconify-icon icon="lucide:plus" class="text-lg"></iconify-icon> <span class="mobile-hide-text">Thêm Lic</span>
            </button>
            <button type="button" onclick="addGlassOrderSupply(false)" class="btn btn-sm bg-cyan-600 hover:bg-cyan-700 text-white rounded-lg flex items-center gap-1 border-0">
                <iconify-icon icon="lucide:plus" class="text-lg"></iconify-icon> <span class="mobile-hide-text">Thêm Kính</span>
            </button>
            <button type="button" onclick="addMinLateOrderSupply()" class="btn btn-sm bg-amber-600 hover:bg-amber-700 text-white rounded-lg flex items-center gap-1 border-0">
                <iconify-icon icon="lucide:plus" class="text-lg"></iconify-icon> <span class="mobile-hide-text">Thêm Gia công</span>
            </button>
        </div>
    </div>
    <div class="order-supplies-body">
        <div id="order-supplies-container" class="space-y-6">
            @foreach($supplies as $supplyIndex => $supply)
                @php
                    $sType = method_exists($supply, 'resolveSupplyType')
                        ? $supply->resolveSupplyType($rawOrderType)
                        : ($supply->supply_type ?? $defaultSupplyType);
                @endphp
                @if($sType === 'glass')
                    @include('orders.partials._supply_row_glass', ['supply' => $supply, 'supplyIndex' => $supplyIndex, 'isRework' => $isRework])
                @elseif($sType === 'min_late')
                    @include('orders.partials._supply_row_min_late', ['supply' => $supply, 'supplyIndex' => $supplyIndex, 'isRework' => $isRework])
                @else
                    @include('orders.partials._supply_row_acrylic', ['supply' => $supply, 'supplyIndex' => $supplyIndex, 'isRework' => $isRework])
                @endif
            @endforeach
        </div>
    </div>
</div>

@include('orders._payment_details')

<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
<script>
window._defaultMixedSupplyType = @json($defaultSupplyType);
window.getMixedSuppliesContainer = function() {
    return document.getElementById('order-supplies-container')
        || document.getElementById('glass-supplies-container')
        || document.getElementById('min-late-supplies-container');
};
window.nextMixedSupplyIndex = function() {
    const container = window.getMixedSuppliesContainer();
    if (!container) return 0;
    let maxIdx = container.querySelectorAll(':scope > .order-supply-row').length - 1;
    container.querySelectorAll('[name^="supplies["]').forEach(el => {
        const m = (el.getAttribute('name') || '').match(/^supplies\[(\d+)\]/);
        if (m) maxIdx = Math.max(maxIdx, parseInt(m[1], 10));
    });
    return maxIdx + 1;
};
window.updateAllSupplyIndexes = function() {
    const container = window.getMixedSuppliesContainer();
    if (!container) return;
    const orderCode = document.getElementById('order-code-input')?.value || '';
    const pieceIndexBySupply = {};
    let globalItemIndex = 1;

    container.querySelectorAll(':scope > .order-supply-row').forEach((supplyRow, supplyIndex) => {
        const sType = supplyRow.dataset.supplyType || window._defaultMixedSupplyType || 'acrylic';
        const isAccessory = sType === 'glass' && (
            supplyRow.dataset.isAccessory === '1' ||
            (supplyRow.querySelector('input[name*="[supply_name]"]')?.value === 'Phụ kiện')
        );

        // Update supply-level input names
        supplyRow.querySelectorAll('[name^="supplies["]').forEach(el => {
            if (el.closest('.supply-items-container')) return;
            const n = el.getAttribute('name');
            if (n) {
                el.setAttribute('name', n.replace(/^supplies\[\d+\]/, `supplies[${supplyIndex}]`));
            }
        });

        const codeEl = supplyRow.querySelector('.order-supply-code-select');
        const supplyCode = (
            (codeEl ? (codeEl.tomselect ? codeEl.tomselect.getValue() : codeEl.value) : '') ||
            supplyRow.querySelector('.order-supply-code-input')?.value ||
            ''
        );
        const tbody = supplyRow.querySelector('.supply-items-container');
        if (!tbody) return;
        tbody.dataset.supplyIndex = supplyIndex;

        const headers = Array.from(supplyRow.querySelectorAll('thead th')).map(th => th.textContent.trim().replace(/\s*\*$/, ''));

        tbody.querySelectorAll('.order-item-row').forEach((row, itemIndex) => {
            const indexEl = row.querySelector('.row-index');
            if (indexEl) indexEl.textContent = globalItemIndex;

            const isLaborRow = sType === 'acrylic' && (
                row.dataset.isLabor === '1' ||
                (row.querySelector('input[name*="[is_labor]"]')?.value === '1') ||
                (row.querySelector('input[name*="[product_name]"]')?.value?.trim() === 'Công giả dày')
            );

            const qtyInput = sType === 'glass'
                ? row.querySelector('input[name*="[wing_quantity]"]')
                : row.querySelector('input[name*="[quantity]"]');
            const qty = parseInt(qtyInput?.value) || 1;

            if (isLaborRow) {
                const productCodeInput = row.querySelector('.product-code-input');
                if (productCodeInput) productCodeInput.value = '';
                row.classList.add('bg-amber-50/60');
                row.dataset.isLabor = '1';
            } else if (!isAccessory) {
                const pieceStart = pieceIndexBySupply[supplyCode] || 1;
                const baseCode = `${orderCode}.${supplyCode}.${pieceStart}`;
                const productCodeInput = row.querySelector('.product-code-input');
                if (productCodeInput) productCodeInput.value = baseCode;
                pieceIndexBySupply[supplyCode] = pieceStart + qty;
            }

            const idsContainer = row.querySelector('.product-ids-container');
            if (idsContainer) idsContainer.remove();

            row.querySelectorAll('input, select, textarea').forEach(input => {
                const name = input.getAttribute('name');
                if (name) {
                    let newName = name.replace(/supplies\[\d+\]/, `supplies[${supplyIndex}]`);
                    newName = newName.replace(/\[items\]\[\d+\]/, `[items][${itemIndex}]`);
                    input.setAttribute('name', newName);
                }
            });

            row.querySelectorAll('td').forEach((td, colIndex) => {
                if (headers[colIndex] && headers[colIndex] !== 'STT' && headers[colIndex] !== 'Hành động' && headers[colIndex] !== 'Xóa') {
                    td.setAttribute('data-label', headers[colIndex]);
                }
            });

            globalItemIndex++;
        });
    });
};

document.addEventListener('click', function(e) {
    const wrap = document.getElementById('mixed-excel-dropdown-wrap');
    const menu = document.getElementById('mixed-excel-dropdown-menu');
    if (wrap && menu && !wrap.contains(e.target)) {
        menu.classList.add('hidden');
    }
});
</script>

@include('orders.acrylic', ['assetsOnly' => true])
@include('orders.glass', ['assetsOnly' => true])
@include('orders.min_late', ['assetsOnly' => true])
