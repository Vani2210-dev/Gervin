@php
    $isWarranty = isset($acrylicOrder) && $acrylicOrder->relation_type === 'warranty';
    $hasPaymentDetails = !$isWarranty && isset($acrylicOrder) && isset($acrylicOrder->paymentDetails) && $acrylicOrder->paymentDetails->count() > 0;
    $isRework = isset($acrylicOrder) && $acrylicOrder->relation_type === 'rework';
@endphp
{{-- Order Supplies & Items Section Card (Glass) --}}
<style>
    /* Wing Direction Label styling */
    .wing-direction-label {
        margin-left: 8px !important; /* Lề trái 8px để không sát viền */
        flex-shrink: 0 !important;
    }

    /* === COMPACT TABLE: 75% font scale (Glass) === */
    #glass-supplies-container .order-supply-row table,
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table {
        font-size: 75% !important;
    }
    #glass-supplies-container .order-supply-row table input,
    #glass-supplies-container .order-supply-row table select,
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table input,
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table select {
        font-size: 75% !important;
        height: 24px !important;
        min-height: 24px !important;
        padding-top: 2px !important;
        padding-bottom: 2px !important;
        line-height: 1.2 !important;
    }
    #glass-supplies-container .order-supply-row table textarea,
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table textarea {
        font-size: 75% !important;
        height: auto !important;
        min-height: 60px !important;
        padding-top: 4px !important;
        padding-bottom: 4px !important;
        line-height: 1.2 !important;
    }
    #glass-supplies-container .order-supply-row table th,
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table th {
        padding: 8px 4px !important;
    }
    #glass-supplies-container .order-supply-row table td,
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table td {
        padding: 3px 4px !important;
    }
    /* Override td widths to ~65% of original */
    #glass-supplies-container .order-supply-row table td[style*="width: 45px"],
    #glass-supplies-container .order-supply-row table td[style*="width:45px"],
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table td[style*="width: 45px"],
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table td[style*="width:45px"] { width: 30px !important; min-width: 30px !important; max-width: 30px !important; }
    #glass-supplies-container .order-supply-row table td[style*="width: 160px"],
    #glass-supplies-container .order-supply-row table td[style*="width:160px"],
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table td[style*="width: 160px"],
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table td[style*="width:160px"] { width: 110px !important; min-width: 110px !important; max-width: 110px !important; }
    #glass-supplies-container .order-supply-row table td[style*="width: 200px"],
    #glass-supplies-container .order-supply-row table td[style*="width:200px"],
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table td[style*="width: 200px"],
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table td[style*="width:200px"] { width: 130px !important; min-width: 130px !important; max-width: 130px !important; }
    #glass-supplies-container .order-supply-row table td[style*="width: 110px"],
    #glass-supplies-container .order-supply-row table td[style*="width:110px"],
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table td[style*="width: 110px"],
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table td[style*="width:110px"] { width: 80px !important; min-width: 80px !important; max-width: 80px !important; }
    #glass-supplies-container .order-supply-row table td[style*="width: 100px"],
    #glass-supplies-container .order-supply-row table td[style*="width:100px"],
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table td[style*="width: 100px"],
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table td[style*="width:100px"] { width: 70px !important; min-width: 70px !important; max-width: 70px !important; }
    #glass-supplies-container .order-supply-row table td[style*="width: 120px"],
    #glass-supplies-container .order-supply-row table td[style*="width:120px"],
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table td[style*="width: 120px"],
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table td[style*="width:120px"] { width: 90px !important; min-width: 90px !important; max-width: 90px !important; }
    #glass-supplies-container .order-supply-row table td[style*="width: 70px"],
    #glass-supplies-container .order-supply-row table td[style*="width:70px"],
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table td[style*="width: 70px"],
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table td[style*="width:70px"] { width: 50px !important; min-width: 50px !important; max-width: 50px !important; }
    #glass-supplies-container .order-supply-row table td[style*="width: 80px"],
    #glass-supplies-container .order-supply-row table td[style*="width:80px"],
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table td[style*="width: 80px"],
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table td[style*="width:80px"] { width: 60px !important; min-width: 60px !important; max-width: 60px !important; }
    #glass-supplies-container .order-supply-row table td[style*="min-width: 160px"],
    #glass-supplies-container .order-supply-row table td[style*="min-width:160px"],
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table td[style*="min-width: 160px"],
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table td[style*="min-width:160px"] { min-width: 120px !important; }
    #glass-supplies-container .order-supply-row table th.order-action-col,
    #glass-supplies-container .order-supply-row table td.order-action-col,
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table th.order-action-col,
    #order-supplies-container .order-supply-row[data-supply-type="glass"] table td.order-action-col {
        width: 140px !important;
        min-width: 140px !important;
        max-width: 140px !important;
    }
    /* Style TomSelect inside table rows to match compact inputs */
    .table .ts-wrapper {
        padding: 0 !important;
        border: none !important;
        background: transparent !important;
        min-height: auto !important;
        height: 24px !important;
    }
    .table .ts-control {
        padding: 0 5px !important;
        height: 24px !important;
        font-size: 9px !important;
        line-height: 22px !important;
        border-radius: 6px !important;
        border: 1px solid #d1d5db !important;
        background-color: #ffffff !important;
        display: flex !important;
        align-items: center !important;
        box-shadow: none !important;
    }
    .table .ts-control input {
        font-size: 9px !important;
        height: auto !important;
        padding: 0 !important;
        margin: 0 !important;
    }
    .table .ts-control .item {
        font-size: 9px !important;
        line-height: 22px !important;
        margin: 0 !important;
        padding: 0 !important;
    }
    .table .ts-wrapper.single .ts-control:after {
        top: 50% !important;
        margin-top: -3px !important;
    }
    .table .ts-wrapper.focus .ts-control {
        border-color: #3b82f6 !important;
        box-shadow: 0 0 0 1px #3b82f6 !important;
    }
    
    /* TomSelect for table row accessories */
    .table .ts-wrapper.tom-select-accessory-product {
        width: 100% !important;
        min-width: 150px !important;
        margin: 0 !important;
        padding: 0 !important;
        display: block !important;
    }
    .table .ts-wrapper.tom-select-accessory-product .ts-control {
        min-height: 32px !important;
        height: 32px !important;
        padding: 2px 8px !important;
        font-size: 12px !important;
        border-radius: 8px !important;
        border: 1px solid #cbd5e1 !important;
        background-color: #ffffff !important;
        display: flex !important;
        align-items: center !important;
        box-sizing: border-box !important;
    }
    .table .ts-wrapper.tom-select-accessory-product .ts-control input {
        font-size: 12px !important;
        height: auto !important;
        padding: 0 !important;
        margin: 0 !important;
        min-width: 0 !important;
    }
    .table .ts-wrapper.tom-select-accessory-product .ts-control .item {
        font-size: 12px !important;
        margin: 0 !important;
        padding: 0 !important;
        white-space: nowrap !important;
        overflow: hidden !important;
        text-overflow: ellipsis !important;
    }
    
    /* Force high z-index for body-appended tom-select dropdowns */
    body > .ts-dropdown {
        z-index: 99999 !important;
    }
    
    .order-supply-row .ts-wrapper.tom-select-supply-code {
        width: 190px !important;
        display: block;
        flex-shrink: 0;
    }
    .order-supply-row .ts-wrapper.tom-select-supply-code.single .ts-control:after {
        display: none !important;
    }
    .order-supply-row .ts-wrapper.tom-select-supply-code .ts-control {
        padding: 0 12px !important;
        font-size: 13px !important;
        border-radius: 8px !important;
        min-height: 45px !important;
        height: 45px !important;
        line-height: 1.4 !important;
        box-sizing: border-box !important;
        background-color: #ffffff !important;
        border: 1px solid #d1d5db !important;
        box-shadow: none !important;
        display: flex !important;
        align-items: center !important;
        flex-wrap: nowrap !important;
        overflow: hidden !important;
    }
    .order-supply-row .ts-wrapper.tom-select-supply-code .ts-control input {
        font-size: 13px !important;
        height: auto !important;
        padding: 0 !important;
        margin: 0 !important;
        min-width: 0 !important;
        flex: 1 !important;
    }
    .order-supply-row .ts-wrapper.tom-select-supply-code .ts-control .item {
        font-size: 13px !important;
        line-height: 22px !important;
        margin: 0 !important;
        padding: 0 !important;
        white-space: nowrap !important;
    }
    
    html body div#order-supplies-container .order-supply-row table,
    html body div#glass-supplies-container .order-supply-row table,
    html body div#min-late-supplies-container .order-supply-row table,
    html body table[data-order-resize-group="min_late_payment"] {
        border-collapse: separate !important;
        border-spacing: 0 !important;
    }
    
    /* Sticky STT column */
    html body div#order-supplies-container .order-supply-row table thead tr th.sticky-stt-th,
    html body div#glass-supplies-container .order-supply-row table thead tr th.sticky-stt-th,
    html body div#min-late-supplies-container .order-supply-row table thead tr th.sticky-stt-th,
    html body table[data-order-resize-group="min_late_payment"] thead tr th.sticky-stt-th,
    html body .sticky-stt-th {
        position: -webkit-sticky !important;
        position: sticky !important;
        left: 0 !important;
        z-index: 15 !important;
        background-color: #f1f5f9 !important; /* Match other headers */
        background-clip: padding-box !important;
        box-shadow: inset -1px 0 0 #e5e7eb, 2px 0 4px rgba(0,0,0,0.06) !important;
    }
    html body div#order-supplies-container .order-supply-row table tbody tr td.sticky-stt-td,
    html body div#glass-supplies-container .order-supply-row table tbody tr td.sticky-stt-td,
    html body div#min-late-supplies-container .order-supply-row table tbody tr td.sticky-stt-td,
    html body table[data-order-resize-group="min_late_payment"] tbody tr td.sticky-stt-td,
    html body .sticky-stt-td.sticky-stt-td {
        position: -webkit-sticky !important;
        position: sticky !important;
        left: 0 !important;
        z-index: 5 !important;
        background-color: #ffffff !important;
        background-clip: padding-box !important;
        box-shadow: 2px 0 4px rgba(0,0,0,0.06) !important;
    }

    html body .sticky-stt-th::after,
    html body .sticky-stt-td::after {
        content: "" !important;
        position: absolute !important;
        top: 0 !important;
        right: 0 !important;
        bottom: 0 !important;
        width: 1px !important;
        background-color: #e5e7eb !important;
        z-index: 20 !important;
    }
    
    /* Action column z-index below navbar (20) */
    html body div#order-supplies-container .order-supply-row table thead tr th:last-child,
    html body div#glass-supplies-container .order-supply-row table thead tr th:last-child,
    html body div#min-late-supplies-container .order-supply-row table thead tr th:last-child,
    html body table[data-order-resize-group="min_late_payment"] thead tr th:last-child {
        z-index: 15 !important;
    }

    html body div#order-supplies-container .order-supply-row table tbody tr td:last-child,
    html body div#glass-supplies-container .order-supply-row table tbody tr td:last-child,
    html body div#min-late-supplies-container .order-supply-row table tbody tr td:last-child,
    html body table[data-order-resize-group="min_late_payment"] tbody tr td:last-child {
        z-index: 5 !important;
    }

    textarea, textarea.form-control {
        resize: none !important;
    }
</style>
@if(empty($assetsOnly))
<div class="order-supplies-popup bg-white border border-neutral-200 rounded-xl p-6 shadow-sm relative pt-8" data-order-supplies-zoom-panel data-order-supplies-storage-key="glass" data-order-supplies-zoom="100" data-order-supplies-visible-rows="5">
    <div class="absolute -top-3.5 left-6 bg-white px-3 flex items-center gap-2 z-10">
        <iconify-icon icon="lucide:package-open" class="text-xl text-primary-500"></iconify-icon>
        <h6 class="font-bold text-base text-neutral-800 m-0">Danh sách Vật tư & Sản phẩm (Kính)</h6>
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
            <button type="button" onclick="triggerGlassExcelImport()" class="btn btn-sm bg-neutral-100 text-neutral-700 hover:bg-neutral-200 border border-neutral-300 rounded-lg flex items-center gap-1" style="border-color: #10b981; color: #10b981; background: #ecfdf5;" title="Nhập danh sách từ file Excel (hoặc Copy trong Excel rồi nhấn Ctrl+V vào ô bất kỳ để dán hàng trăm dòng!)">
                <iconify-icon icon="lucide:file-spreadsheet" class="text-lg"></iconify-icon>
                <span class="mobile-hide-text">Nhập Excel</span>
            </button>
            <span class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-emerald-700 bg-emerald-50/80 rounded-lg border border-emerald-200 hide-on-mobile cursor-help" title="Mẹo: Bạn có thể copy 1 cột (hoặc nhiều cột) hàng trăm dòng trong Excel, click vào ô trong bảng và nhấn Ctrl+V để dán tự động!">
                <iconify-icon icon="lucide:clipboard-paste" class="text-emerald-600 text-sm"></iconify-icon>
                <span>Hỗ trợ Ctrl+V Excel</span>
            </span>
            <input type="file" id="glass-excel-file-input" accept=".xlsx,.xls,.csv" style="display:none;">
            @if(!$isWarranty && !$hasPaymentDetails)
                <button type="button" id="toggle-payment-details-btn" onclick="togglePaymentDetailsSection()" class="btn btn-sm bg-blue-50 text-blue-600 hover:bg-blue-100 border border-blue-200 rounded-lg flex items-center gap-1">
                    <iconify-icon icon="lucide:receipt" class="text-lg"></iconify-icon> <span>Thêm chi tiết hóa đơn</span>
                </button>
            @endif
            <button type="button" onclick="addGlassOrderSupply(false)" class="btn btn-sm btn-primary rounded-lg flex items-center gap-1">
                <iconify-icon icon="lucide:plus" class="text-lg"></iconify-icon> <span class="mobile-hide-text">Thêm vật tư</span>
            </button>
        </div>
    </div>
    <div class="order-supplies-body">
        <div id="glass-supplies-container" class="space-y-6">
        @php
            $supplies = collect();
            if (old('supplies')) {
                foreach (old('supplies') as $sIndex => $sData) {
                    $supply = new \stdClass();
                    $supply->id = $sData['id'] ?? null;
                    $supply->order_supply_code = $sData['order_supply_code'] ?? null;
                    $supply->supply_name = $sData['supply_name'] ?? '';
                    $supply->quantity = $sData['quantity'] ?? 0;
                    $supply->formula = $sData['formula'] ?? null;
                    
                    $items = collect();
                    if (isset($sData['items']) && is_array($sData['items'])) {
                        foreach ($sData['items'] as $iIndex => $iData) {
                            $item = new \stdClass();
                            $item->id = $iData['id'] ?? null;
                            $item->product_code = $iData['product_code'] ?? null;
                            $item->product_name = $iData['product_name'] ?? '';
                            $item->thickness = $iData['thickness'] ?? '';
                            $item->wing_opening_direction = $iData['wing_opening_direction'] ?? '';
                            $item->aluminum_color = $iData['aluminum_color'] ?? '';
                            $item->glass_color = $iData['glass_color'] ?? '';
                            $item->height = $iData['height'] ?? '';
                            $item->width = $iData['width'] ?? '';
                            $item->unit = $iData['unit'] ?? 'Bộ';
                            $item->wing_quantity = $iData['wing_quantity'] ?? 1;
                            $item->area_m2 = $iData['area_m2'] ?? '';
                            $item->unit_price = $iData['unit_price'] ?? 0;
                            $rawTotalPrice = $iData['total_price'] ?? 0;
                            if (is_string($rawTotalPrice)) {
                                $rawTotalPrice = str_replace(['.', ',', ' ', 'đ', '₫'], '', $rawTotalPrice);
                            }
                            $item->total_price = is_numeric($rawTotalPrice) ? (float)$rawTotalPrice : 0;
                            $item->notes = $iData['notes'] ?? '';
                            $item->formula = $iData['formula'] ?? null;
                            $item->old_size = $iData['old_size'] ?? '';
                            
                            $items->push($item);
                        }
                    }
                    $supply->glassItems = $items;
                    $supplies->push($supply);
                }
            } elseif (isset($acrylicOrder) && $acrylicOrder->type == 'glass' && $acrylicOrder->supplies->count() > 0) {
                $supplies = $acrylicOrder->supplies;
            }
        @endphp
        @if($supplies->count() > 0)
            @foreach($supplies as $supplyIndex => $supply)
            @php
                $isAccessory = ($supply->supply_name === 'Phụ kiện');
            @endphp
            <div class="order-supply-row bg-neutral-50/50 border border-primary-600 rounded-xl p-5 mb-2 relative shadow-sm" data-supply-id="{{ $supply->id }}" data-is-accessory="{{ $isAccessory ? '1' : '0' }}">
                
                {{-- Items inside this supply --}}
                <div class="flex items-center justify-between gap-4 border-b border-neutral-200 pb-3 mb-4">
                    <div class="flex items-center gap-3">
                        <div class="p-1.5 bg-primary-50 rounded-lg text-primary-500 flex items-center justify-center">
                            <iconify-icon icon="lucide:clipboard-list" class="text-base"></iconify-icon>
                        </div>
                        @if($isAccessory)
                            <span class="badge bg-neutral-200 text-neutral-800 font-bold px-3 py-1.5 rounded-lg text-xs uppercase tracking-wider">Phụ kiện</span>
                            <input type="hidden" name="supplies[{{ $supplyIndex }}][order_supply_code]" value="">
                        @else
                            <select name="supplies[{{ $supplyIndex }}][order_supply_code]" class="order-supply-code-select tom-select-supply-code w-48">
                                <option value="">-- Mã vật tư --</option>
                                @foreach($glassPrices as $price)
                                    @if($price->code)
                                        <option value="{{ $price->code }}" {{ (isset($supply->order_supply_code) && $supply->order_supply_code == $price->code) ? 'selected' : '' }}>{{ $price->code }}</option>
                                    @endif
                                @endforeach
                                @if(isset($supply->order_supply_code) && $supply->order_supply_code !== '' && !$glassPrices->contains('code', $supply->order_supply_code))
                                    <option value="{{ $supply->order_supply_code }}" selected>{{ $supply->order_supply_code }}</option>
                                @endif
                            </select>
                        @endif
                        @if($isAccessory)
                            <input type="hidden" name="supplies[{{ $supplyIndex }}][supply_name]" value="Phụ kiện">
                        @else
                            <input type="text" name="supplies[{{ $supplyIndex }}][supply_name]" class="form-control form-control-sm rounded-lg w-64 border-neutral-300 focus:border-primary-500 focus:ring-primary-500" placeholder="Tên vật tư (ví dụ: Acrylic, Melamine...)" value="{{ $supply->supply_name }}">
                        @endif
                        @php
                            $rawSupplyF = $supply->formula ?? null;
                            $supplyFormulas = is_array($rawSupplyF) ? $rawSupplyF : (is_string($rawSupplyF) ? (json_decode($rawSupplyF, true) ?: []) : []);
                        @endphp
                        <input type="text" name="supplies[{{ $supplyIndex }}][quantity]" class="form-control form-control-sm rounded-lg w-24 border-neutral-300 focus:border-primary-500 focus:ring-primary-500" placeholder="SL" value="{{ $supply->quantity ?? 0 }}" autocomplete="off" @if(!empty($supplyFormulas['quantity'])) data-formula="{{ $supplyFormulas['quantity'] }}" title="Công thức: {{ $supplyFormulas['quantity'] }}" @endif>
                        <input type="hidden" name="supplies[{{ $supplyIndex }}][formula]" class="supply-formula-input" value="{{ !empty($supplyFormulas) ? json_encode($supplyFormulas) : '' }}">
                        @php
                            $isNKOrder = isset($acrylicOrder) && (
                                $acrylicOrder->customer_id == ($nhapKhoCustomer?->id ?? -1) || 
                                str_contains(mb_strtolower($acrylicOrder->customer_name ?? ''), 'nhập kho') ||
                                str_contains(mb_strtolower($acrylicOrder->customer_name ?? ''), 'nhap kho') ||
                                str_contains(mb_strtolower($acrylicOrder->customer_name ?? ''), 'lệnh sản xuất') ||
                                str_contains(mb_strtolower($acrylicOrder->customer_name ?? ''), 'lenh san xuat') ||
                                $acrylicOrder->isNhapKho() ||
                                ($supply->inventory_action ?? 'add') === 'subtract'
                            );
                            $currentAction = $supply->inventory_action ?? 'add';
                        @endphp
                        <div class="supply-inventory-action-wrap items-center gap-2" style="{{ $isNKOrder ? 'display: flex;' : 'display: none;' }}">
                            <select name="supplies[{{ $supplyIndex }}][inventory_action]" class="supply-inventory-action-select form-select form-select-sm rounded-lg text-xs font-bold border transition-colors {{ $currentAction === 'subtract' ? 'bg-rose-50 text-rose-700 border-rose-300' : 'bg-emerald-50 text-emerald-700 border-emerald-300' }}" onchange="updateSupplyInventoryActionStyle(this)">
                                <option value="add" {{ $currentAction === 'add' ? 'selected' : '' }}>+ Thêm kho</option>
                                <option value="subtract" {{ $currentAction === 'subtract' ? 'selected' : '' }}>- Trừ kho</option>
                            </select>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" onclick="this.closest('.order-supply-row').remove(); updateOrderSummary(); if(typeof updateGlassRowIndexes === 'function') updateGlassRowIndexes();" class="text-neutral-400 hover:text-danger-500 transition-colors p-1 flex items-center justify-center" title="Xóa vật tư này">
                            <iconify-icon icon="lucide:trash-2" class="text-lg"></iconify-icon>
                        </button>
                    </div>
                </div>
                <div class="overflow-x-auto pb-3" data-order-supplies-table-scroll>
                    <div class="order-supplies-table-zoom-wrap" data-order-supplies-table-zoom-wrap>
                    <table class="table bordered-table sm-table mb-0 border border-neutral-200 {{ $isAccessory ? 'min-w-[800px]' : 'min-w-[1200px]' }}">
                        <thead>
                            <tr class="bg-neutral-50 text-center">
                                <th scope="col" style="width: 30px; min-width: 30px; white-space: nowrap;" class="sticky-stt-th align-middle text-center border border-neutral-200 font-bold text-xs text-neutral-600 uppercase"><span class="order-stt-header-label">STT</span></th>
                                <th scope="col" style="width: 110px; min-width: 110px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase">Mã SP</th>
                                <th scope="col" style="width: 150px; min-width: 150px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase">Tên sản phẩm <span class="text-danger-500">*</span></th>
                                <th scope="col" style="width: 70px; min-width: 70px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase {{ $isAccessory ? 'hidden' : '' }}">Độ dày <span class="text-primary-600 font-extrabold">(A)</span></th>
                                <th scope="col" style="width: 150px; min-width: 150px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase {{ $isAccessory ? 'hidden' : '' }}">Chiều mở cánh</th>
                                <th scope="col" style="width: 70px; min-width: 70px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase {{ $isAccessory ? 'hidden' : '' }}">Màu nhôm</th>
                                <th scope="col" style="width: 70px; min-width: 70px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase {{ $isAccessory ? 'hidden' : '' }}">Màu kính</th>
                                @if($isRework)
                                    <th scope="col" style="width: 100px; min-width: 100px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase text-center bg-yellow-50/50 {{ $isAccessory ? 'hidden' : '' }}">Dài (cũ)</th>
                                    <th scope="col" style="width: 100px; min-width: 100px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase text-center bg-yellow-50/50 {{ $isAccessory ? 'hidden' : '' }}">Rộng (cũ)</th>
                                @endif
                                <th scope="col" style="width: 130px; min-width: 130px; white-space: nowrap;" class="align-middle border border-neutral-200 bg-yellow-100/70 font-bold text-xs text-neutral-600 uppercase text-center {{ $isAccessory ? 'hidden' : '' }}">Dài cánh (mm) <span class="text-primary-600 font-extrabold">(B)</span></th>
                                <th scope="col" style="width: 130px; min-width: 130px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase text-center {{ $isAccessory ? 'hidden' : '' }}">Rộng cánh (mm) <span class="text-primary-600 font-extrabold">(C)</span></th>
                                <th scope="col" style="width: 70px; min-width: 70px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase {{ $isAccessory ? 'hidden' : '' }}">Đơn vị</th>
                                <th scope="col" style="width: 50px; min-width: 50px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase">
                                    {{ $isAccessory ? 'Số lượng' : 'Số lượng cánh' }} <span class="text-danger-500">*</span> <span class="text-primary-600 font-extrabold">(D)</span>
                                </th>
                                <th scope="col" style="width: 70px; min-width: 70px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase {{ $isAccessory ? 'hidden' : '' }}">Khối lượng (m2) <span class="text-primary-600 font-extrabold">(E)</span></th>
                                <th scope="col" style="width: 80px; min-width: 80px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase">Đơn giá <span class="text-danger-500">*</span> <span class="text-primary-600 font-extrabold">(F)</span></th>
                                <th scope="col" style="width: 90px; min-width: 90px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase">Thành tiền <span class="text-primary-600 font-extrabold">(G)</span></th>
                                <th scope="col" style="min-width: 120px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase">Ghi chú</th>
                                <th scope="col" style="width: 140px; min-width: 140px; white-space: nowrap; position: sticky; right: 0; z-index: 3; box-shadow: -2px 0 4px rgba(0,0,0,0.06);" class="order-action-col align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase bg-neutral-50">Hành động</th>
                            </tr>
                            <tr class="table-summary-row bg-neutral-100 font-bold text-neutral-800 text-center">
                                <td class="border border-neutral-200 text-center sticky-stt-td" style="font-size: 80% !important; background-color: #f1f5f9;">TỔNG</td>
                                <td class="border border-neutral-200"></td>
                                <td class="border border-neutral-200"></td>
                                <td class="border border-neutral-200 text-center {{ $isAccessory ? 'hidden' : '' }}" data-summary-field="thickness" data-summary-col="A" style="font-size: 80% !important;"></td>
                                <td class="border border-neutral-200 {{ $isAccessory ? 'hidden' : '' }}"></td>
                                <td class="border border-neutral-200 {{ $isAccessory ? 'hidden' : '' }}"></td>
                                <td class="border border-neutral-200 {{ $isAccessory ? 'hidden' : '' }}"></td>
                                @if($isRework)
                                    <td class="border border-neutral-200 {{ $isAccessory ? 'hidden' : '' }}"></td>
                                    <td class="border border-neutral-200 {{ $isAccessory ? 'hidden' : '' }}"></td>
                                @endif
                                <td class="border border-neutral-200 text-center {{ $isAccessory ? 'hidden' : '' }}" data-summary-field="height" data-summary-col="B" style="font-size: 80% !important;"></td>
                                <td class="border border-neutral-200 text-center {{ $isAccessory ? 'hidden' : '' }}" data-summary-field="width" data-summary-col="C" style="font-size: 80% !important;"></td>
                                <td class="border border-neutral-200 {{ $isAccessory ? 'hidden' : '' }}"></td>
                                <td class="border border-neutral-200 text-center" data-summary-field="quantity" data-summary-col="D" style="font-size: 80% !important;">0</td>
                                <td class="border border-neutral-200 text-center {{ $isAccessory ? 'hidden' : '' }}" data-summary-field="weight" data-summary-col="E" style="font-size: 80% !important;">0</td>
                                <td class="border border-neutral-200 text-center" data-summary-field="unit_price" data-summary-col="F" style="font-size: 80% !important;"></td>
                                <td class="border border-neutral-200 text-center" data-summary-field="total_price" data-summary-col="G" style="font-size: 80% !important;">0</td>
                                <td class="border border-neutral-200"></td>
                                <td class="order-action-col border border-neutral-200" style="width: 140px; min-width: 140px; position: sticky; right: 0; z-index: 3; background-color: #f1f5f9;"></td>
                            </tr>
                        </thead>
                        <tbody class="supply-items-container" data-supply-index="{{ $supplyIndex }}">
                            @if(isset($supply->glassItems) && $supply->glassItems->count() > 0)
                                @foreach($supply->glassItems as $itemIndex => $item)
                                @php
                                    $isLaborRow = stripos($item->notes ?? '', 'công') !== false || stripos($item->product_name ?? '', 'công') !== false;
                                    $oldSizeParts = explode(' x ', $item->old_size ?? '');
                                    $oldHeight = isset($oldSizeParts[0]) ? trim($oldSizeParts[0]) : '';
                                    $oldWidth = isset($oldSizeParts[1]) ? trim($oldSizeParts[1]) : '';
                                @endphp
                                @php
                                    $rawItemF = $item->formula ?? null;
                                    $itemFormulas = is_array($rawItemF) ? $rawItemF : (is_string($rawItemF) ? (json_decode($rawItemF, true) ?: []) : []);
                                @endphp
                                <tr class="order-item-row" data-item-id="{{ $item->id }}">
                                    <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][formula]" class="row-formula-input" value="{{ !empty($itemFormulas) ? json_encode($itemFormulas) : '' }}">
                                    <td style="width: 45px; min-width: 45px; " class="sticky-stt-td text-center align-middle border border-neutral-200">
                                        <span class="row-index font-semibold text-neutral-500">{{ $itemIndex + 1 }}</span>
                                    </td>
                                    <td style="width: 160px; min-width: 160px; " class="border border-neutral-200">
                                        <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][id]" value="{{ $item->id ?? '' }}">
                                        <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][old_size]" value="{{ $item->old_size ?? '' }}">
                                        @if($isAccessory)
                                            <select name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][product_code]" class="accessory-product-code-select tom-select-accessory-product w-full text-xs font-semibold">
                                                <option value="">-- Mã SP --</option>
                                                @foreach($glassPrices as $price)
                                                    @if($price->category_name === 'PHỤ KIỆN & PHỤ PHÍ')
                                                        <option value="{{ $price->code }}" {{ $item->product_code == $price->code ? 'selected' : '' }} data-name="{{ $price->product_name }}" data-price="{{ $price->price }}" data-unit="{{ $price->unit ?? 'Cái' }}">{{ $price->code }} - {{ $price->product_name }}</option>
                                                    @endif
                                                @endforeach
                                                @if($item->product_code !== '' && !$glassPrices->contains('code', $item->product_code))
                                                    <option value="{{ $item->product_code }}" selected>{{ $item->product_code }}</option>
                                                @endif
                                            </select>
                                        @else
                                            <input type="text" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][product_code]" class="product-code-input form-control form-control-sm rounded-lg bg-neutral-50 border-neutral-200 cursor-not-allowed text-center px-1 py-1 h-8 text-xs font-semibold text-neutral-600" value="{{ $item->product_code }}" readonly>
                                        @endif
                                    </td>
                                    <td style="min-width: 220px;" class="border border-neutral-200">
                                        <textarea name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][product_name]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 text-xs w-full resize-none" rows="3" style="resize: none;" placeholder="Tên sản phẩm">{{ $item->product_name }}</textarea>
                                    </td>
                                    <td style="width: 100px; min-width: 100px;" class="border border-neutral-200 {{ $isAccessory ? 'hidden' : '' }}">
                                        <input type="text" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][thickness]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 h-8 text-xs text-center px-1" placeholder="Độ dày" value="{{ $item->thickness }}">
                                    </td>
                                    <td style="width: 150px; min-width: 150px; " class="border border-neutral-200 p-1 {{ $isAccessory ? 'hidden' : '' }}">
                                        <div class="wing-direction-container flex items-center gap-1 w-full">
                                            <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][wing_opening_direction]" class="actual-wing-direction" value="{{ $item->wing_opening_direction }}">
                                            <div class="flex items-center gap-1 w-1/2" title="Số lượng cánh mở Trái">
                                                <span class="text-[11px] text-neutral-500 font-semibold wing-direction-label">Trái:</span>
                                                <input type="text" class="qty-left form-control form-control-sm rounded-md border-neutral-300 focus:border-primary-500 text-xs px-1 w-full h-7 text-center" placeholder="SL" autocomplete="off" oninput="updateWingDirection(this)">
                                            </div>
                                            <div class="flex items-center gap-1 w-1/2" title="Số lượng cánh mở Phải">
                                                <span class="text-[11px] text-neutral-500 font-semibold wing-direction-label">Phải:</span>
                                                <input type="text" class="qty-right form-control form-control-sm rounded-md border-neutral-300 focus:border-primary-500 text-xs px-1 w-full h-7 text-center" placeholder="SL" autocomplete="off" oninput="updateWingDirection(this)">
                                            </div>
                                        </div>
                                    </td>
                                    <td style="width: 100px; min-width: 100px; " class="border border-neutral-200 {{ $isAccessory ? 'hidden' : '' }}">
                                        <input type="text" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][aluminum_color]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 h-8 text-xs text-center px-1" placeholder="Màu nhôm" value="{{ $item->aluminum_color }}">
                                    </td>
                                    <td style="width: 100px; min-width: 100px; " class="border border-neutral-200 {{ $isAccessory ? 'hidden' : '' }}">
                                        <input type="text" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][glass_color]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 h-8 text-xs text-center px-1" placeholder="Màu kính" value="{{ $item->glass_color }}">
                                    </td>
                                    @if($isRework)
                                        <td style="width: 100px; min-width: 100px;" class="border border-neutral-200 {{ $isAccessory ? 'hidden' : '' }}">
                                            <input type="text" class="old-height-input form-control form-control-sm rounded-lg {{ empty($acrylicOrder->parent_id) ? '' : 'bg-neutral-100 border-neutral-200 cursor-not-allowed' }} text-center px-1 py-1 h-8 text-xs font-semibold text-neutral-600" {{ empty($acrylicOrder->parent_id) ? '' : 'readonly' }} value="{{ $oldHeight }}" oninput="updateOldSize(this)">
                                        </td>
                                        <td style="width: 100px; min-width: 100px;" class="border border-neutral-200 {{ $isAccessory ? 'hidden' : '' }}">
                                            <input type="text" class="old-width-input form-control form-control-sm rounded-lg {{ empty($acrylicOrder->parent_id) ? '' : 'bg-neutral-100 border-neutral-200 cursor-not-allowed' }} text-center px-1 py-1 h-8 text-xs font-semibold text-neutral-600" {{ empty($acrylicOrder->parent_id) ? '' : 'readonly' }} value="{{ $oldWidth }}" oninput="updateOldSize(this)">
                                        </td>
                                    @endif
                                    <td style="width: 200px; min-width: 200px; " class="border border-neutral-200 {{ $isAccessory ? 'hidden' : '' }}">
                                        <input type="text" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][height]" class="form-control form-control-sm rounded-lg border-yellow-300 focus:border-yellow-500 focus:ring-yellow-500 bg-yellow-50/30 text-center px-1 py-1 h-8 text-xs" placeholder="Dài cánh (mm)" value="{{ $item->height }}" autocomplete="off" @if(!empty($itemFormulas['height'])) data-formula="{{ $itemFormulas['height'] }}" title="Công thức: {{ $itemFormulas['height'] }}" @endif>
                                    </td>
                                    <td style="width: 200px; min-width: 200px; " class="border border-neutral-200 {{ $isAccessory ? 'hidden' : '' }}">
                                        <input type="text" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][width]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 text-center px-1 py-1 h-8 text-xs" placeholder="Rộng cánh (mm)" value="{{ $item->width }}" autocomplete="off" @if(!empty($itemFormulas['width'])) data-formula="{{ $itemFormulas['width'] }}" title="Công thức: {{ $itemFormulas['width'] }}" @endif>
                                    </td>
                                    <td style="width: 100px; min-width: 100px; " class="border border-neutral-200 {{ $isAccessory ? 'hidden' : '' }}">
                                        <input type="text" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][unit]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 text-center h-8 text-xs px-1" placeholder="Đơn vị" value="{{ $item->unit ?? 'Bộ' }}">
                                    </td>
                                    <td style="width: 70px; min-width: 70px; " class="border border-neutral-200">
                                        <input type="text" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][wing_quantity]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 text-center px-1 py-1 h-8 text-xs" placeholder="Số lượng" required value="{{ $item->wing_quantity ?? 1 }}" autocomplete="off" @if(!empty($itemFormulas['wing_quantity'])) data-formula="{{ $itemFormulas['wing_quantity'] }}" title="Công thức: {{ $itemFormulas['wing_quantity'] }}" @endif>
                                    </td>
                                    <td style="width: 100px; min-width: 100px; " class="border border-neutral-200 relative {{ $isAccessory ? 'hidden' : '' }}">
                                        <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][area_m2]" class="real-area-input" value="{{ $item->area_m2 }}">
                                        <input type="text" class="display-area-input form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 text-center px-1 py-1 h-8 text-xs" 
                                            placeholder="Khối lượng (m2)" 
                                            value="{{ ((float)($item->area_m2 ?? 0) > 0) ? number_format($item->area_m2, 2, '.', '') : '' }}"
                                            {{ $isLaborRow ? 'readonly disabled bg-neutral-100' : '' }}
                                            autocomplete="off"
                                            @if(!empty($itemFormulas['area_m2'])) data-formula="{{ $itemFormulas['area_m2'] }}" title="Công thức: {{ $itemFormulas['area_m2'] }}" data-manual="1" @endif
                                            onfocus="if(!this.hasAttribute('readonly')){ this.value = this.dataset.formula || this.previousElementSibling.value; }"
                                            onblur="if(!this.hasAttribute('readonly')){ const calc = (typeof window.evaluateExcelFormula === 'function' ? window.evaluateExcelFormula(this.value) : null); const finalVal = calc !== null ? calc : this.value; if(finalVal && !isNaN(finalVal)){ this.previousElementSibling.value = finalVal; this.value = Number(finalVal).toFixed(2); } else { this.previousElementSibling.value = ''; this.value = ''; delete this.dataset.manual; delete this.dataset.formula; this.removeAttribute('title'); } }"
                                            oninput="if(!this.hasAttribute('readonly')){ if(this.value.trim() !== '') { this.dataset.manual = '1'; } else { delete this.dataset.manual; delete this.dataset.formula; this.removeAttribute('title'); } this.previousElementSibling.value = this.value; calculateGlassTotalPrice(this.closest('.order-item-row'), 'area'); }">
                                    </td>
                                    <td style="width: 110px; min-width: 110px; " class="border border-neutral-200">
                                        <input type="text" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][unit_price]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 text-center px-1 py-1 h-8 text-xs" placeholder="Đơn giá" required value="{{ $item->unit_price }}" autocomplete="off" @if(!empty($itemFormulas['unit_price'])) data-formula="{{ $itemFormulas['unit_price'] }}" title="Công thức: {{ $itemFormulas['unit_price'] }}" @endif>
                                    </td>
                                    <td style="width: 120px; min-width: 120px; " class="border border-neutral-200">
                                        @php
                                            $itTotal = $item->total_price ?? 0;
                                            if (is_string($itTotal)) {
                                                $itTotal = str_replace(['.', ',', ' ', 'đ', '₫'], '', $itTotal);
                                            }
                                            $itTotal = is_numeric($itTotal) ? (float)$itTotal : 0;
                                        @endphp
                                        <input type="text" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][total_price]" class="form-control form-control-sm rounded-lg bg-neutral-50 border-neutral-200 cursor-not-allowed font-semibold text-neutral-700 text-center px-1 py-1 h-8 text-xs" placeholder="Thành tiền" readonly value="{{ number_format($itTotal, 0, ',', '.') }}">
                                    </td>
                                    <td style="min-width: 160px;" class="border border-neutral-200">
                                        <input type="text" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][notes]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 h-8 text-xs" placeholder="Ghi chú" value="{{ $item->notes }}">
                                    </td>
                                    <td style="width: 110px; min-width: 110px; position: sticky; right: 0; z-index: 1; background-color: #fff; box-shadow: -2px 0 4px rgba(0,0,0,0.06);" class="order-action-col text-center align-middle border border-neutral-200">
                                        <div class="flex items-center gap-1 justify-center flex-nowrap whitespace-nowrap">
                                            <button type="button" onclick="insertGlassRow(this)" class="text-neutral-400 hover:text-success-500 transition-colors p-1" title="Chèn dòng mới ở dưới">
                                                <iconify-icon icon="lucide:list-plus" class="text-base"></iconify-icon>
                                            </button>
                                            <button type="button" onclick="duplicateGlassRow(this)" class="text-neutral-400 hover:text-primary-500 transition-colors p-1" title="Nhân bản sản phẩm">
                                                <iconify-icon icon="lucide:copy" class="text-base"></iconify-icon>
                                            </button>
                                            <button type="button" onclick="removeGlassOrderItem(this)" class="text-neutral-400 hover:text-danger-500 transition-colors p-1" title="Xóa sản phẩm">
                                                <iconify-icon icon="lucide:trash-2" class="text-base"></iconify-icon>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                @endforeach
                            @endif
                        </tbody>
                    </table>
                    </div>
                </div>
                {{-- Nút thêm sản phẩm mới & thao tác hàng loạt --}}
                <div class="flex items-center gap-2 mt-4 flex-wrap">
                    <button type="button" onclick="addGlassOrderItem(this)" class="flex-1 min-w-[180px] py-2.5 border-2 border-dashed border-primary-300 hover:border-primary-500 rounded-xl bg-primary-50/50 hover:bg-primary-50 text-primary-600 font-semibold text-sm flex items-center justify-center gap-1.5 transition-all duration-200">
                        <iconify-icon icon="lucide:plus" class="text-lg"></iconify-icon>
                        <span>Thêm sản phẩm mới</span>
                    </button>
                    <button type="button" onclick="addGlassMultipleItems(this, 10)" class="px-3.5 py-2.5 border border-dashed border-emerald-300 hover:border-emerald-500 rounded-xl bg-emerald-50/60 hover:bg-emerald-100 text-emerald-700 font-semibold text-xs flex items-center justify-center gap-1.5 transition-all duration-200 shadow-sm" title="Thêm nhanh 10 dòng (Phím tắt: Alt + +)">
                        <span class="px-1.5 py-0.5 rounded bg-emerald-600 text-white font-bold text-[10px]">+10</span>
                        <span>Thêm 10 dòng</span>
                        <span class="text-[10px] text-emerald-600/80 font-normal bg-emerald-100/80 px-1 py-0.5 rounded">Alt +</span>
                    </button>
                    <button type="button" onclick="removeGlassEmptyRows(this)" class="px-3.5 py-2.5 border border-dashed border-rose-300 hover:border-rose-500 rounded-xl bg-rose-50/60 hover:bg-rose-100 text-rose-700 font-semibold text-xs flex items-center justify-center gap-1.5 transition-all duration-200 shadow-sm" title="Xóa các dòng chưa nhập kích thước trong bảng này (Phím tắt: Alt + Del)">
                        <iconify-icon icon="lucide:trash-2" class="text-base text-rose-600"></iconify-icon>
                        <span>Xóa dòng trống</span>
                        <span class="text-[10px] text-rose-600/80 font-normal bg-rose-100/80 px-1 py-0.5 rounded">Alt Del</span>
                    </button>
                </div>
            </div>
            @endforeach
            @php $glassSupplyIndex = $acrylicOrder->supplies->count() @endphp
        @else
            @php $glassSupplyIndex = 0 @endphp
        @endif
        </div>
    </div>
</div>

@include('orders._payment_details')
@endif


<script>
window.isReworkOrder = @json(isset($acrylicOrder) && $acrylicOrder->relation_type === 'rework');
window.isIndependentRework = @json(isset($acrylicOrder) && $acrylicOrder->relation_type === 'rework' && empty($acrylicOrder->parent_id));
window.glassPricesData = window.glassPricesData || [];
let glassSupplyIndex = {{ $glassSupplyIndex ?? 0 }};

function updateOldSize(element) {
    const row = element.closest('.order-item-row');
    if (!row) return;
    const oldHeightInput = row.querySelector('.old-height-input');
    const oldWidthInput = row.querySelector('.old-width-input');
    const hiddenOldSize = row.querySelector('input[name*="[old_size]"]');
    if (oldHeightInput && oldWidthInput && hiddenOldSize) {
        const height = oldHeightInput.value.trim();
        const width = oldWidthInput.value.trim();
        if (height || width) {
            hiddenOldSize.value = height + ' x ' + width;
        } else {
            hiddenOldSize.value = '';
        }
    }
}

function addGlassOrderSupply(isAccessory = false) {
    const container = window.getMixedSuppliesContainer ? window.getMixedSuppliesContainer() : document.getElementById('glass-supplies-container');
    if (!container) return;
    const currentIdx = window.nextMixedSupplyIndex ? window.nextMixedSupplyIndex() : glassSupplyIndex;
    const newSupply = document.createElement('div');
    newSupply.className = 'order-supply-row bg-neutral-50/50 border border-primary-600 rounded-xl p-5 mb-2 relative shadow-sm';
    newSupply.dataset.supplyType = 'glass';
    if (isAccessory) {
        newSupply.dataset.isAccessory = '1';
    }

    let headerHtml = '';
    if (isAccessory) {
        headerHtml = `
            <span class="badge bg-neutral-200 text-neutral-800 font-bold px-3 py-1.5 rounded-lg text-xs uppercase tracking-wider">Phụ kiện</span>
            <input type="hidden" name="supplies[${currentIdx}][order_supply_code]" value="">
            <input type="hidden" name="supplies[${currentIdx}][supply_name]" value="Phụ kiện">
            <input type="text" name="supplies[${currentIdx}][quantity]" class="form-control form-control-sm rounded-lg w-24 border-neutral-300 focus:border-primary-500 focus:ring-primary-500" placeholder="SL" value="0" autocomplete="off">
            <input type="hidden" name="supplies[${currentIdx}][formula]" class="supply-formula-input" value="">
        `;
    } else {
        headerHtml = `
            <select name="supplies[${currentIdx}][order_supply_code]" class="order-supply-code-select tom-select-supply-code w-48">
                <option value="">-- Mã vật tư --</option>
                ${(window.glassPricesData || []).filter(p => p.code).map(p => `<option value="${p.code}">${p.code}</option>`).join('')}
            </select>
            <input type="text" name="supplies[${currentIdx}][supply_name]" class="form-control form-control-sm rounded-lg w-64 border-neutral-300 focus:border-primary-500 focus:ring-primary-500" placeholder="Tên vật tư (ví dụ: Kính cường lực...)">
            <input type="text" name="supplies[${currentIdx}][quantity]" class="form-control form-control-sm rounded-lg w-24 border-neutral-300 focus:border-primary-500 focus:ring-primary-500" placeholder="SL" value="0" autocomplete="off">
        `;
    }

    newSupply.innerHTML = `
        <input type="hidden" name="supplies[${currentIdx}][supply_type]" value="glass">
        <div class="flex items-center justify-between gap-4 border-b border-neutral-200 pb-3 mb-4 flex-wrap">
            <div class="flex items-center gap-3 flex-wrap">
                <div class="p-1.5 bg-primary-50 rounded-lg text-primary-500 flex items-center justify-center">
                    <iconify-icon icon="lucide:clipboard-list" class="text-base"></iconify-icon>
                </div>
                <span class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-cyan-50 text-cyan-700 border border-cyan-200 uppercase">Kính</span>
                ${headerHtml}
            </div>
            <div class="flex items-center gap-2">
                <button type="button" onclick="this.closest('.order-supply-row').remove(); updateOrderSummary(); if(typeof updateGlassRowIndexes === 'function') updateGlassRowIndexes();" class="order-table-form-action text-neutral-400 hover:text-danger-500 transition-colors p-1 flex items-center justify-center" title="Xóa vật tư này">
                    <iconify-icon icon="lucide:trash-2" class="text-lg"></iconify-icon>
                </button>
            </div>
        </div>
        <div class="overflow-x-auto pb-3" data-order-supplies-table-scroll>
            <div class="order-supplies-table-zoom-wrap" data-order-supplies-table-zoom-wrap>
            <table class="table bordered-table sm-table mb-0 border border-neutral-200 ${isAccessory ? 'min-w-[800px]' : 'min-w-[1800px]'}">
                <thead>
                    <tr class="bg-neutral-50 text-center">
                        <th scope="col" style="width: 45px; min-width: 45px; white-space: nowrap;" class="sticky-stt-th align-middle text-center border border-neutral-200 font-bold text-xs text-neutral-600 uppercase"><span class="order-stt-header-label">STT</span></th>
                        <th scope="col" style="width: 160px; min-width: 160px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase">Mã SP</th>
                        <th scope="col" style="min-width: 220px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase">Tên sản phẩm <span class="text-danger-500">*</span></th>
                        <th scope="col" style="width: 100px; min-width: 100px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase ${isAccessory ? 'hidden' : ''}">Độ dày <span class="text-primary-600 font-extrabold">(A)</span></th>
                        <th scope="col" style="width: 110px; min-width: 110px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase ${isAccessory ? 'hidden' : ''}">Chiều mở cánh</th>
                        <th scope="col" style="width: 100px; min-width: 100px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase ${isAccessory ? 'hidden' : ''}">Màu nhôm</th>
                        <th scope="col" style="width: 100px; min-width: 100px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase ${isAccessory ? 'hidden' : ''}">Màu kính</th>
                        ${window.isReworkOrder ? `
                            <th scope="col" style="width: 100px; min-width: 100px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase text-center bg-yellow-50/50 ${isAccessory ? 'hidden' : ''}">Dài (cũ)</th>
                            <th scope="col" style="width: 100px; min-width: 100px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase text-center bg-yellow-50/50 ${isAccessory ? 'hidden' : ''}">Rộng (cũ)</th>
                        ` : ''}
                        <th scope="col" style="width: 200px; min-width: 200px; white-space: nowrap;" class="align-middle border border-neutral-200 bg-yellow-100/70 font-bold text-xs text-neutral-600 uppercase text-center ${isAccessory ? 'hidden' : ''}">Dài cánh (mm) <span class="text-primary-600 font-extrabold">(B)</span></th>
                        <th scope="col" style="width: 200px; min-width: 200px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase text-center ${isAccessory ? 'hidden' : ''}">Rộng cánh (mm) <span class="text-primary-600 font-extrabold">(C)</span></th>
                        <th scope="col" style="width: 100px; min-width: 100px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase ${isAccessory ? 'hidden' : ''}">Đơn vị</th>
                        <th scope="col" style="width: 70px; min-width: 70px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase">${isAccessory ? 'Số lượng' : 'Số lượng cánh'} <span class="text-danger-500">*</span> <span class="text-primary-600 font-extrabold">(D)</span></th>
                        <th scope="col" style="width: 100px; min-width: 100px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase ${isAccessory ? 'hidden' : ''}">Khối lượng (m2) <span class="text-primary-600 font-extrabold">(E)</span></th>
                        <th scope="col" style="width: 110px; min-width: 110px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase">Đơn giá <span class="text-danger-500">*</span> <span class="text-primary-600 font-extrabold">(F)</span></th>
                        <th scope="col" style="width: 120px; min-width: 120px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase">Thành tiền <span class="text-primary-600 font-extrabold">(G)</span></th>
                        <th scope="col" style="min-width: 160px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase">Ghi chú</th>
                        <th scope="col" style="width: 140px; min-width: 140px; white-space: nowrap; position: sticky; right: 0; z-index: 3; box-shadow: -2px 0 4px rgba(0,0,0,0.06);" class="order-action-col align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase">Hành động</th>
                    </tr>
                    <tr class="table-summary-row bg-neutral-100 font-bold text-neutral-800 text-center">
                        <td class="border border-neutral-200 text-center sticky-stt-td" style="font-size: 80% !important; background-color: #f1f5f9;">TỔNG</td>
                        <td class="border border-neutral-200"></td>
                        <td class="border border-neutral-200"></td>
                        <td class="border border-neutral-200 text-center ${isAccessory ? 'hidden' : ''}" data-summary-field="thickness" data-summary-col="A" style="font-size: 80% !important;"></td>
                        <td class="border border-neutral-200 ${isAccessory ? 'hidden' : ''}"></td>
                        <td class="border border-neutral-200 ${isAccessory ? 'hidden' : ''}"></td>
                        <td class="border border-neutral-200 ${isAccessory ? 'hidden' : ''}"></td>
                        ${window.isReworkOrder ? `
                            <td class="border border-neutral-200 ${isAccessory ? 'hidden' : ''}"></td>
                            <td class="border border-neutral-200 ${isAccessory ? 'hidden' : ''}"></td>
                        ` : ''}
                        <td class="border border-neutral-200 text-center ${isAccessory ? 'hidden' : ''}" data-summary-field="height" data-summary-col="B" style="font-size: 80% !important;"></td>
                        <td class="border border-neutral-200 text-center ${isAccessory ? 'hidden' : ''}" data-summary-field="width" data-summary-col="C" style="font-size: 80% !important;"></td>
                        <td class="border border-neutral-200 ${isAccessory ? 'hidden' : ''}"></td>
                        <td class="border border-neutral-200 text-center" data-summary-field="quantity" data-summary-col="D" style="font-size: 80% !important;">0</td>
                        <td class="border border-neutral-200 text-center ${isAccessory ? 'hidden' : ''}" data-summary-field="weight" data-summary-col="E" style="font-size: 80% !important;">0</td>
                        <td class="border border-neutral-200 text-center" data-summary-field="unit_price" data-summary-col="F" style="font-size: 80% !important;"></td>
                        <td class="border border-neutral-200 text-center" data-summary-field="total_price" data-summary-col="G" style="font-size: 80% !important;">0</td>
                        <td class="border border-neutral-200"></td>
                        <td class="order-action-col border border-neutral-200" style="width: 140px; min-width: 140px; position: sticky; right: 0; z-index: 3; background-color: #f1f5f9;"></td>
                    </tr>
                </thead>
                <tbody class="supply-items-container" data-supply-index="${currentIdx}">
                </tbody>
            </table>
            </div>
        </div>
        <div class="flex items-center gap-2 mt-4 flex-wrap">
            <button type="button" onclick="addGlassOrderItem(this)" class="flex-1 min-w-[180px] py-2.5 border-2 border-dashed border-primary-300 hover:border-primary-500 rounded-xl bg-primary-50/50 hover:bg-primary-50 text-primary-600 font-semibold text-sm flex items-center justify-center gap-1.5 transition-all duration-200">
                <iconify-icon icon="lucide:plus" class="text-lg"></iconify-icon>
                <span>Thêm sản phẩm mới</span>
            </button>
            <button type="button" onclick="addGlassMultipleItems(this, 10)" class="px-3.5 py-2.5 border border-dashed border-emerald-300 hover:border-emerald-500 rounded-xl bg-emerald-50/60 hover:bg-emerald-100 text-emerald-700 font-semibold text-xs flex items-center justify-center gap-1.5 transition-all duration-200 shadow-sm" title="Thêm nhanh 10 dòng (Phím tắt: Alt + +)">
                <span class="px-1.5 py-0.5 rounded bg-emerald-600 text-white font-bold text-[10px]">+10</span>
                <span>Thêm 10 dòng</span>
                <span class="text-[10px] text-emerald-600/80 font-normal bg-emerald-100/80 px-1 py-0.5 rounded">Alt +</span>
            </button>
            <button type="button" onclick="removeGlassEmptyRows(this)" class="px-3.5 py-2.5 border border-dashed border-rose-300 hover:border-rose-500 rounded-xl bg-rose-50/60 hover:bg-rose-100 text-rose-700 font-semibold text-xs flex items-center justify-center gap-1.5 transition-all duration-200 shadow-sm" title="Xóa các dòng chưa nhập kích thước trong bảng này (Phím tắt: Alt + Del)">
                <iconify-icon icon="lucide:trash-2" class="text-base text-rose-600"></iconify-icon>
                <span>Xóa dòng trống</span>
                <span class="text-[10px] text-rose-600/80 font-normal bg-rose-100/80 px-1 py-0.5 rounded">Alt Del</span>
            </button>
        </div>
    `;

    const selectEl = newSupply.querySelector('.tom-select-supply-code');
    if (selectEl && typeof TomSelect !== 'undefined' && !selectEl.tomselect) {
        const ts = new TomSelect(selectEl, {
            create: true,
            placeholder: '-- Mã vật tư --',
            allowEmptyOption: true,
            maxOptions: 60
        });
        ts.on('change', function(value) {
            handleGlassSupplyCodeChange(selectEl, value);
            updateGlassRowIndexes();
        });
    }
    container.appendChild(newSupply);

    // Add one product row by default
    const addProductBtn = newSupply.querySelector('button[onclick^="addGlassOrderItem"]');
    if (addProductBtn) {
        addGlassOrderItem(addProductBtn, true);
    }

    const panel = newSupply.closest('[data-order-supplies-zoom-panel]');
    if (panel) {
        applyOrderSuppliesZoom(panel, panel.dataset.orderSuppliesZoom || 100);
    }

    glassSupplyIndex = currentIdx + 1;
    if (typeof window.initOrderSuppliesHeightResize === 'function') {
        window.initOrderSuppliesHeightResize();
    }
    if (typeof updateGlassRowIndexes === 'function') {
        updateGlassRowIndexes();
    }
}

function addGlassOrderItem(button, isInitial = false, insertAfterRow = null) {
    const supplyRow = button.closest('.order-supply-row');
    const supplyIndex = supplyRow.querySelector('.supply-items-container').dataset.supplyIndex;
    const container = supplyRow.querySelector('.supply-items-container');
    const itemIndex = container.querySelectorAll('.order-item-row').length;
    const isAccessory = supplyRow.dataset.isAccessory === '1' || 
                        (supplyRow.querySelector('input[name*="[supply_name]"]')?.value === 'Phụ kiện');
    
    // Sao chép thông tin từ mã vật tư được chọn nếu có
    let lastData = null;
    const supplyCodeSelect = supplyRow.querySelector('.tom-select-supply-code');
    const selectedCode = supplyCodeSelect ? (supplyCodeSelect.tomselect ? supplyCodeSelect.tomselect.getValue() : supplyCodeSelect.value) : '';
    if (selectedCode && window.glassPricesData) {
        const price = window.glassPricesData.find(p => p.code === selectedCode);
        if (price) {
            let thickness = '';
            if (price.product_name) {
                const match = price.product_name.match(/(\d+\s*mm)/i);
                if (match) {
                    thickness = match[1];
                }
            }
            lastData = {
                product_name: price.product_name || '',
                thickness: thickness || '',
                glass_color: price.glass_color || '',
                unit: price.unit || 'Bộ',
                unit_price: price.price || 0,
                wing_opening_direction: '',
                aluminum_color: '',
                height: '',
                width: '',
                wing_quantity: '1',
                area_m2: '',
                total_price: '',
                notes: price.notes || ''
            };
        }
    }

    // Chèn dòng mới ở dưới (insertAfterRow) luôn tính theo bảng giá vật tư, không copy giá dòng trên/dòng cuối
    let copiedUnitPrice = lastData ? lastData.unit_price : '';
    if (!insertAfterRow && !copiedUnitPrice) {
        const lastRow = container.querySelector('.order-item-row:last-of-type');
        if (lastRow) {
            const lastUnitPriceInput = lastRow.querySelector('input[name*="[unit_price]"]');
            if (lastUnitPriceInput && lastUnitPriceInput.value !== '') {
                copiedUnitPrice = lastUnitPriceInput.value;
            }
        }
    }

    const isNK = typeof window.isNhapKhoSelected === 'function' && window.isNhapKhoSelected();
    const defaultHeight = isNK ? 1220 : (lastData ? lastData.height : '');
    const defaultWidth = isNK ? 2440 : (lastData ? lastData.width : '');
    const unitPriceToUse = isNK ? 0 : copiedUnitPrice;

    let productCodeCellHtml = '';
    if (isAccessory) {
        productCodeCellHtml = `
            <select name="supplies[${supplyIndex}][items][${itemIndex}][product_code]" class="accessory-product-code-select tom-select-accessory-product w-full text-xs font-semibold">
                <option value="">-- Mã SP --</option>
                ${(window.glassPricesData || []).filter(p => p.category_name === 'PHỤ KIỆN & PHỤ PHÍ').map(p => `
                    <option value="${p.code}" data-name="${p.product_name || ''}" data-price="${p.price || 0}" data-unit="${p.unit || 'Cái'}">${p.code} - ${p.product_name}</option>
                `).join('')}
            </select>
        `;
    } else {
        productCodeCellHtml = `
            <input type="text" name="supplies[${supplyIndex}][items][${itemIndex}][product_code]" class="product-code-input form-control form-control-sm rounded-lg bg-neutral-50 border-neutral-200 cursor-not-allowed text-center px-1 py-1 h-8 text-xs font-semibold text-neutral-600" readonly>
        `;
    }

    const newItem = document.createElement('tr');
    newItem.className = 'order-item-row';
    newItem.innerHTML = `
        <td style="width: 45px; min-width: 45px; " class="sticky-stt-td text-center align-middle border border-neutral-200">
            <span class="row-index font-semibold text-neutral-500">${itemIndex + 1}</span>
        </td>
        <td style="width: 160px; min-width: 160px; " class="border border-neutral-200">
            <input type="hidden" name="supplies[${supplyIndex}][items][${itemIndex}][id]" value="">
            <input type="hidden" name="supplies[${supplyIndex}][items][${itemIndex}][old_size]" value="${lastData ? lastData.old_size || '' : ''}">
            <input type="hidden" name="supplies[${supplyIndex}][items][${itemIndex}][formula]" class="row-formula-input" value="">
            ${productCodeCellHtml}
        </td>
        <td style="min-width: 220px;" class="border border-neutral-200">
            <textarea name="supplies[${supplyIndex}][items][${itemIndex}][product_name]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 text-xs w-full resize-none" rows="3" style="resize: none;" placeholder="Tên sản phẩm">${lastData ? lastData.product_name : ''}</textarea>
        </td>
        <td style="width: 100px; min-width: 100px;" class="border border-neutral-200 ${isAccessory ? 'hidden' : ''}">
            <input type="text" name="supplies[${supplyIndex}][items][${itemIndex}][thickness]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 h-8 text-xs text-center px-1" placeholder="Độ dày" value="${lastData ? lastData.thickness : ''}">
        </td>
        <td style="width: 150px; min-width: 150px; " class="border border-neutral-200 p-1 ${isAccessory ? 'hidden' : ''}">
            <div class="wing-direction-container flex items-center gap-1 w-full">
                <input type="hidden" name="supplies[${supplyIndex}][items][${itemIndex}][wing_opening_direction]" class="actual-wing-direction" value="${lastData ? lastData.wing_opening_direction : ''}">
                <div class="flex items-center gap-1 w-1/2" title="Số lượng cánh mở Trái">
                    <span class="text-[11px] text-neutral-500 font-semibold wing-direction-label">Trái:</span>
                    <input type="text" class="qty-left form-control form-control-sm rounded-md border-neutral-300 focus:border-primary-500 text-xs px-1 w-full h-7 text-center" placeholder="SL" autocomplete="off" oninput="updateWingDirection(this)">
                </div>
                <div class="flex items-center gap-1 w-1/2" title="Số lượng cánh mở Phải">
                    <span class="text-[11px] text-neutral-500 font-semibold wing-direction-label">Phải:</span>
                    <input type="text" class="qty-right form-control form-control-sm rounded-md border-neutral-300 focus:border-primary-500 text-xs px-1 w-full h-7 text-center" placeholder="SL" autocomplete="off" oninput="updateWingDirection(this)">
                </div>
            </div>
        </td>
        <td style="width: 100px; min-width: 100px; " class="border border-neutral-200 ${isAccessory ? 'hidden' : ''}">
            <input type="text" name="supplies[${supplyIndex}][items][${itemIndex}][aluminum_color]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 h-8 text-xs text-center px-1" placeholder="Màu nhôm" value="${lastData ? lastData.aluminum_color : ''}">
        </td>
        <td style="width: 100px; min-width: 100px; " class="border border-neutral-200 ${isAccessory ? 'hidden' : ''}">
            <input type="text" name="supplies[${supplyIndex}][items][${itemIndex}][glass_color]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 h-8 text-xs text-center px-1" placeholder="Màu kính" value="${lastData ? lastData.glass_color : ''}">
        </td>
        ${window.isReworkOrder ? `
        <td style="width: 100px; min-width: 100px;" class="border border-neutral-200 ${isAccessory ? 'hidden' : ''}">
            <input type="text" class="old-height-input form-control form-control-sm rounded-lg ${window.isIndependentRework ? '' : 'bg-neutral-100 border-neutral-200 cursor-not-allowed'} text-center px-1 py-1 h-8 text-xs font-semibold text-neutral-600" ${window.isIndependentRework ? '' : 'readonly'} value="" oninput="updateOldSize(this)">
        </td>
        <td style="width: 100px; min-width: 100px;" class="border border-neutral-200 ${isAccessory ? 'hidden' : ''}">
            <input type="text" class="old-width-input form-control form-control-sm rounded-lg ${window.isIndependentRework ? '' : 'bg-neutral-100 border-neutral-200 cursor-not-allowed'} text-center px-1 py-1 h-8 text-xs font-semibold text-neutral-600" ${window.isIndependentRework ? '' : 'readonly'} value="" oninput="updateOldSize(this)">
        </td>
        ` : ''}
        <td style="width: 200px; min-width: 200px; " class="border border-neutral-200 ${isAccessory ? 'hidden' : ''}">
            <input type="text" name="supplies[${supplyIndex}][items][${itemIndex}][height]" class="form-control form-control-sm rounded-lg border-yellow-300 focus:border-yellow-500 focus:ring-yellow-500 bg-yellow-50/30 text-center px-1 py-1 h-8 text-xs" placeholder="Dài cánh (mm)" value="${defaultHeight}" autocomplete="off">
        </td>
        <td style="width: 200px; min-width: 200px; " class="border border-neutral-200 ${isAccessory ? 'hidden' : ''}">
            <input type="text" name="supplies[${supplyIndex}][items][${itemIndex}][width]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 text-center px-1 py-1 h-8 text-xs" placeholder="Rộng cánh (mm)" value="${defaultWidth}" autocomplete="off">
        </td>
        <td style="width: 100px; min-width: 100px; " class="border border-neutral-200 ${isAccessory ? 'hidden' : ''}">
            <input type="text" name="supplies[${supplyIndex}][items][${itemIndex}][unit]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 text-center h-8 text-xs px-1" placeholder="Đơn vị" value="${lastData ? lastData.unit : (isAccessory ? 'Cái' : 'Bộ')}">
        </td>
        <td style="width: 70px; min-width: 70px; " class="border border-neutral-200">
            <input type="text" name="supplies[${supplyIndex}][items][${itemIndex}][wing_quantity]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 text-center px-1 py-1 h-8 text-xs" placeholder="${isAccessory ? 'Số lượng' : 'Số lượng cánh'}" required value="${lastData ? lastData.wing_quantity : '1'}" autocomplete="off">
        </td>
        <td style="width: 100px; min-width: 100px; " class="border border-neutral-200 relative ${isAccessory ? 'hidden' : ''}">
            <input type="hidden" name="supplies[${supplyIndex}][items][${itemIndex}][area_m2]" class="real-area-input" value="${lastData?.area_m2 || ''}">
            <input type="text" class="display-area-input form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 text-center px-1 py-1 h-8 text-xs" 
                placeholder="Khối lượng (m2)" 
                value="${lastData?.area_m2 ? Number(lastData.area_m2).toFixed(2) : ''}" 
                ${isAccessory ? 'readonly disabled bg-neutral-100' : ''}
                autocomplete="off"
                onfocus="if(!this.hasAttribute('readonly')){ this.value = this.dataset.formula || this.previousElementSibling.value; }"
                onblur="if(!this.hasAttribute('readonly')){ const calc = (typeof window.evaluateExcelFormula === 'function' ? window.evaluateExcelFormula(this.value) : null); const finalVal = calc !== null ? calc : this.value; if(finalVal && !isNaN(finalVal)){ this.previousElementSibling.value = finalVal; this.value = Number(finalVal).toFixed(2); } else { this.previousElementSibling.value = ''; this.value = ''; delete this.dataset.manual; delete this.dataset.formula; this.removeAttribute('title'); } }"
                oninput="if(!this.hasAttribute('readonly')){ if(this.value.trim() !== '') { this.dataset.manual = '1'; } else { delete this.dataset.manual; delete this.dataset.formula; this.removeAttribute('title'); } this.previousElementSibling.value = this.value; calculateGlassTotalPrice(this.closest('.order-item-row'), 'area'); }">
        </td>
        <td style="width: 110px; min-width: 110px; " class="border border-neutral-200">
            <input type="text" name="supplies[${supplyIndex}][items][${itemIndex}][unit_price]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 text-center px-1 py-1 h-8 text-xs" placeholder="Đơn giá" required value="${unitPriceToUse}" autocomplete="off">
        </td>
        <td style="width: 120px; min-width: 120px; " class="border border-neutral-200">
            <input type="text" name="supplies[${supplyIndex}][items][${itemIndex}][total_price]" class="form-control form-control-sm rounded-lg bg-neutral-50 border-neutral-200 cursor-not-allowed font-semibold text-neutral-700 text-center px-1 py-1 h-8 text-xs" placeholder="Thành tiền" readonly value="${lastData && lastData.total_price > 0 ? parseFloat(lastData.total_price).toLocaleString('vi-VN') : ''}">
        </td>
        <td style="min-width: 160px;" class="border border-neutral-200">
            <input type="text" name="supplies[${supplyIndex}][items][${itemIndex}][notes]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 h-8 text-xs" placeholder="Ghi chú" value="${lastData ? lastData.notes : ''}">
        </td>
        <td style="width: 110px; min-width: 110px; position: sticky; right: 0; z-index: 1; background-color: #fff; box-shadow: -2px 0 4px rgba(0,0,0,0.06);" class="order-action-col text-center align-middle border border-neutral-200">
            <div class="flex items-center gap-1 justify-center flex-nowrap whitespace-nowrap">
                <button type="button" onclick="insertGlassRow(this)" class="text-neutral-400 hover:text-success-500 transition-colors p-1" title="Chèn dòng mới ở dưới">
                    <iconify-icon icon="lucide:list-plus" class="text-base"></iconify-icon>
                </button>
                <button type="button" onclick="duplicateGlassRow(this)" class="text-neutral-400 hover:text-primary-500 transition-colors p-1" title="Nhân bản sản phẩm">
                    <iconify-icon icon="lucide:copy" class="text-base"></iconify-icon>
                </button>
                <button type="button" onclick="removeGlassOrderItem(this)" class="text-neutral-400 hover:text-danger-500 transition-colors p-1" title="Xóa sản phẩm">
                    <iconify-icon icon="lucide:trash-2" class="text-base"></iconify-icon>
                </button>
            </div>
        </td>
    `;
    
    if (insertAfterRow) {
        insertAfterRow.parentNode.insertBefore(newItem, insertAfterRow.nextSibling);
    } else {
        container.appendChild(newItem);
    }

    // Khởi tạo TomSelect cho Mã SP phụ kiện nếu là dòng phụ kiện
    if (isAccessory) {
        const selectEl = newItem.querySelector('.tom-select-accessory-product');
        if (selectEl && typeof TomSelect !== 'undefined' && !selectEl.tomselect) {
            const ts = new TomSelect(selectEl, {
                create: false,
                placeholder: '-- Mã SP --',
                allowEmptyOption: true,
                maxOptions: 60,
                dropdownParent: 'body'
            });
            ts.on('change', function(value) {
                handleAccessoryProductCodeChange(selectEl, value);
            });
        }
    }

    const newRow = insertAfterRow ? insertAfterRow.nextElementSibling : container.lastElementChild;
    
    // Force table reflow to fix Chrome sticky cell border-collapse rendering bug
    const table = newRow.closest('table');

    
    bindGlassRowEvents(newRow);
    
    // Initialize the wing direction inputs
    const wingContainer = newRow.querySelector('.wing-direction-container');
    if (wingContainer) initWingDirection(wingContainer);

    calculateGlassTotalPrice(newRow, 'unit_price');
    updateOrderSummary();
    updateGlassRowIndexes();

    // Tự động cuộn xuống dòng mới thêm và focus vào ô Chiều mở cánh (chỉ khi được thêm thủ công)
    if (!isInitial) {
        setTimeout(() => {
            newRow.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            const focusInput = newRow.querySelector('input[name*="[wing_opening_direction]"]');
            if (focusInput) {
                focusInput.focus();
            }
        }, 50);
    }
}

function removeGlassOrderItem(button) {
    const row = button.closest('.order-item-row');
    const tbody = row.closest('.supply-items-container');
    const table = row.closest('table');
    row.remove();
    updateOrderSummary();
    updateGlassRowIndexes();

}

function updateGlassRowIndexes() {
    if (typeof window.updateAllSupplyIndexes === 'function') {
        window.updateAllSupplyIndexes();
        return;
    }
    const orderCode = document.getElementById('order-code-input')?.value || '';
    const pieceIndexBySupply = {};
    let globalItemIndex = 1;

    document.querySelectorAll('#glass-supplies-container .order-supply-row').forEach((supplyRow, supplyIndex) => {
        const supplyCode = (supplyRow.querySelector('.order-supply-code-select')?.value || supplyRow.querySelector('.order-supply-code-input')?.value || '');
        const tbody = supplyRow.querySelector('.supply-items-container');
        if (!tbody) return;

        const isAccessory = supplyRow.dataset.isAccessory === '1' || 
                            (supplyRow.querySelector('input[name*="[supply_name]"]')?.value === 'Phụ kiện');

        tbody.querySelectorAll('.order-item-row').forEach((row, itemIndex) => {
            // Update row STT
            const indexEl = row.querySelector('.row-index');
            if (indexEl) indexEl.textContent = globalItemIndex;

            // Get quantity (Glass uses wing_quantity)
            const quantityInput = row.querySelector('input[name*="[wing_quantity]"]');
            const qty = parseInt(quantityInput?.value) || 1;

            if (!isAccessory) {
                // Base code for the item (first piece index, đánh số riêng theo từng vật tư)
                const pieceStart = pieceIndexBySupply[supplyCode] || 1;
                const baseCode = `${orderCode}.${supplyCode}.${pieceStart}`;
                const productCodeInput = row.querySelector('.product-code-input');
                if (productCodeInput) {
                    productCodeInput.value = baseCode;
                }

                // Remove product_ids container if it exists
                const idsContainer = row.querySelector('.product-ids-container');
                if (idsContainer) {
                    idsContainer.remove();
                }

                pieceIndexBySupply[supplyCode] = pieceStart + qty;
            } else {
                const idsContainer = row.querySelector('.product-ids-container');
                if (idsContainer) {
                    idsContainer.remove();
                }
            }

            // Update inputs name indexes
            row.querySelectorAll('input, select, textarea').forEach(input => {
                const name = input.getAttribute('name');
                if (name) {
                    let newName = name.replace(/supplies\[\d+\]/, `supplies[${supplyIndex}]`);
                    newName = newName.replace(/\[items\]\[\d+\]/, `[items][${itemIndex}]`);
                    input.setAttribute('name', newName);
                }
            });

            // Update mobile data-labels based on thead headers
            const headers = Array.from(supplyRow.querySelectorAll('thead th')).map(th => th.textContent.trim().replace(/\s\*$/, ''));
            row.querySelectorAll('td').forEach((td, colIndex) => {
                if (headers[colIndex] && headers[colIndex] !== 'STT' && headers[colIndex] !== 'Hành động' && headers[colIndex] !== 'Xóa') {
                    td.setAttribute('data-label', headers[colIndex]);
                }
            });

            globalItemIndex++;
        });
    });
}

function bindGlassRowEvents(row) {
    const heightInput = row.querySelector('input[name*="[height]"]');
    const widthInput = row.querySelector('input[name*="[width]"]');
    const wingQtyInput = row.querySelector('input[name*="[wing_quantity]"]');
    const areaInput = row.querySelector('input[name*="[area_m2]"]');
    const unitPriceInput = row.querySelector('input[name*="[unit_price]"]');
    
    const bindEvts = (el, fn) => {
        if (!el) return;
        ['input', 'change', 'blur'].forEach(evt => el.addEventListener(evt, () => {
            if (evt === 'blur' && typeof window.shouldTriggerBlurRecalc === 'function' && !window.shouldTriggerBlurRecalc(el)) return;
            fn();
        }));
    };

    bindEvts(heightInput, () => calculateGlassTotalPrice(row, 'height'));
    bindEvts(widthInput, () => calculateGlassTotalPrice(row, 'width'));
    bindEvts(wingQtyInput, () => {
        calculateGlassTotalPrice(row, 'wing_quantity');
        updateGlassRowIndexes();
    });
    bindEvts(areaInput, () => calculateGlassTotalPrice(row, 'area'));
    bindEvts(unitPriceInput, () => calculateGlassTotalPrice(row, 'unit_price'));
}

function handleGlassSupplyCodeChange(selectEl, value) {
    if (!value) return;
    
    const glassPrice = (window.glassPricesData || []).find(p => p.code === value);
    if (!glassPrice) return;
    
    const supplyRow = selectEl.closest('.order-supply-row');
    if (!supplyRow) return;
    
    // 1. Tên vật tư (supply_name)
    const supplyNameInput = supplyRow.querySelector('input[name*="[supply_name]"]');
    if (supplyNameInput && glassPrice.category_name) {
        supplyNameInput.value = glassPrice.category_name;
        applyFlashEffect(supplyNameInput);
    }
    
    // 2. Cập nhật tất cả các dòng sản phẩm hiện có dưới card vật tư này
    const itemRows = supplyRow.querySelectorAll('.order-item-row');
    itemRows.forEach(itemRow => {
        // Tên sản phẩm
        const productNameInput = itemRow.querySelector('[name*="[product_name]"]');
        if (productNameInput) {
            productNameInput.value = glassPrice.product_name || '';
            applyFlashEffect(productNameInput);
        }
        
        // Độ dày (thickness) - Trích xuất từ product_name dùng regex (\d+\s*mm)
        const thicknessInput = itemRow.querySelector('input[name*="[thickness]"]');
        if (thicknessInput) {
            let thickness = '';
            if (glassPrice.product_name) {
                const match = glassPrice.product_name.match(/(\d+\s*mm)/i);
                if (match) {
                    thickness = match[1];
                }
            }
            thicknessInput.value = thickness;
            applyFlashEffect(thicknessInput);
        }
        
        // Màu kính (glass_color)
        const glassColorInput = itemRow.querySelector('input[name*="[glass_color]"]');
        if (glassColorInput) {
            glassColorInput.value = glassPrice.glass_color || '';
            applyFlashEffect(glassColorInput);
        }
        
        // Đơn vị (unit)
        const unitInput = itemRow.querySelector('input[name*="[unit]"]');
        if (unitInput) {
            unitInput.value = glassPrice.unit || 'Bộ';
            applyFlashEffect(unitInput);
        }
        
        // Đơn giá (unit_price)
        const unitPriceInput = itemRow.querySelector('input[name*="[unit_price]"]');
        if (unitPriceInput) {
            unitPriceInput.value = glassPrice.price || 0;
            applyFlashEffect(unitPriceInput);
        }
        
        // Tính lại thành tiền
        calculateGlassTotalPrice(itemRow);
    });
}

function handleAccessoryProductCodeChange(selectEl, value) {
    if (!value) return;
    
    const glassPrice = (window.glassPricesData || []).find(p => p.code === value);
    if (!glassPrice) return;
    
    const row = selectEl.closest('.order-item-row');
    if (!row) return;
    
    // 1. Tên sản phẩm (product_name)
    const productNameInput = row.querySelector('[name*="[product_name]"]');
    if (productNameInput) {
        productNameInput.value = glassPrice.product_name || '';
        applyFlashEffect(productNameInput);
    }
    
    // 2. Độ dày (thickness)
    const thicknessInput = row.querySelector('input[name*="[thickness]"]');
    if (thicknessInput) {
        let thickness = '';
        if (glassPrice.product_name) {
            const match = glassPrice.product_name.match(/(\d+\s*mm)/i);
            if (match) {
                thickness = match[1];
            }
        }
        thicknessInput.value = thickness;
        applyFlashEffect(thicknessInput);
    }
    
    // 3. Màu kính (glass_color)
    const glassColorInput = row.querySelector('input[name*="[glass_color]"]');
    if (glassColorInput) {
        glassColorInput.value = glassPrice.glass_color || '';
        applyFlashEffect(glassColorInput);
    }
    
    // 4. Đơn vị (unit)
    const unitInput = row.querySelector('input[name*="[unit]"]');
    if (unitInput) {
        unitInput.value = glassPrice.unit || 'Cái';
        applyFlashEffect(unitInput);
    }
    
    // 5. Đơn giá (unit_price)
    const unitPriceInput = row.querySelector('input[name*="[unit_price]"]');
    if (unitPriceInput) {
        unitPriceInput.value = glassPrice.price || 0;
        applyFlashEffect(unitPriceInput);
    }
    
    // Tính lại thành tiền
    calculateGlassTotalPrice(row);
}

function applyFlashEffect(el) {
    if (!el) return;
    el.style.transition = 'background-color 0.4s ease';
    el.style.backgroundColor = '#ecfdf5';
    setTimeout(() => {
        el.style.backgroundColor = '';
    }, 850);
}

function insertGlassRow(button, count = 1) {
    const currentRow = button.closest('.order-item-row');
    if (count === 1) {
        addGlassOrderItem(button, false, currentRow);
    } else {
        let current = currentRow;
        for (let i = 0; i < count; i++) {
            addGlassOrderItem(button, true, current);
            current = current.nextElementSibling;
        }
        updateOrderSummary();
        updateGlassRowIndexes();
        if (current) {
            current.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            const focusInput = current.querySelector('input[name*="[height]"]') || current.querySelector('input[name*="[wing_opening_direction]"]');
            if (focusInput) {
                focusInput.focus();
            }
        }
    }
}

function duplicateGlassRow(button) {
    const row = button.closest('.order-item-row');
    const tbody = row.closest('.supply-items-container');
    const supplyRow = row.closest('.order-supply-row');
    const isAccessory = supplyRow && (supplyRow.dataset.isAccessory === '1' || supplyRow.querySelector('input[name*="[supply_name]"]')?.value === 'Phụ kiện');

    // Collect all input/select/textarea values BEFORE cloning
    const valuesToCopy = [];
    row.querySelectorAll('input:not([type="hidden"]), select, textarea').forEach(el => {
        valuesToCopy.push({ name: el.name, value: el.value });
    });

    const newRow = row.cloneNode(true);

    // Remove database ID so it creates a new entry
    const idInput = newRow.querySelector('input[name*="[id]"]');
    if (idInput) idInput.remove();

    // Clean up cloned TomSelect wrapper if any
    const tsWrappers = newRow.querySelectorAll('.ts-wrapper');
    tsWrappers.forEach(w => w.remove());
    // Show the select element again
    newRow.querySelectorAll('.tom-select-accessory-product').forEach(sel => {
        sel.style.display = '';
        sel.tomselect = null;
        sel.className = 'accessory-product-code-select tom-select-accessory-product w-full text-xs font-semibold';
    });

    // Restore field values by name
    valuesToCopy.forEach(({ name, value }) => {
        if (!name || name.indexOf('[id]') !== -1) return;
        const el = newRow.querySelector(`[name="${name}"]`);
        if (el) el.value = value;
    });

    // Insert after current row
    row.parentNode.insertBefore(newRow, row.nextSibling);

    // Force table reflow to fix Chrome sticky cell border-collapse rendering bug
    const table = newRow.closest('table');

    // Re-initialize TomSelect for any .tom-select-accessory-product in newRow
    newRow.querySelectorAll('.tom-select-accessory-product').forEach(selectEl => {
        if (typeof TomSelect !== 'undefined') {
            const ts = new TomSelect(selectEl, {
                create: false,
                placeholder: '-- Mã SP --',
                allowEmptyOption: true,
                maxOptions: 60,
                dropdownParent: 'body'
            });
            ts.on('change', function(value) {
                handleAccessoryProductCodeChange(selectEl, value);
            });
            // Restore value
            const matchingVal = valuesToCopy.find(v => v.name === selectEl.name);
            if (matchingVal) {
                ts.setValue(matchingVal.value, true);
            }
        }
    });

    bindGlassRowEvents(newRow);
    updateGlassRowIndexes();
    updateOrderSummary();
}

function calculateGlassTotalPrice(row, sourceEvent) {
    const supplyRow = row.closest('.order-supply-row');
    const isAccessory = supplyRow && (supplyRow.dataset.isAccessory === '1' || supplyRow.querySelector('input[name*="[supply_name]"]')?.value === 'Phụ kiện');

    const heightInput = row.querySelector('input[name*="[height]"]');
    const widthInput = row.querySelector('input[name*="[width]"]');
    const wingQtyInput = row.querySelector('input[name*="[wing_quantity]"]');
    const areaInput = row.querySelector('input[name*="[area_m2]"]');
    const unitPriceInput = row.querySelector('input[name*="[unit_price]"]');
    
    if (!wingQtyInput || !unitPriceInput) return;

    const parseFn = typeof window.parseInputValue === 'function' ? window.parseInputValue : (el => parseFloat(el?.value) || 0);
    const wingQty = parseFn(wingQtyInput);
    const unitPrice = parseFn(unitPriceInput);
    
    if (isAccessory) {
        if (areaInput) {
            areaInput.value = '';
        }
        const displayAreaInput = row.querySelector('.display-area-input');
        if (displayAreaInput) displayAreaInput.value = '';
        const totalPrice = wingQty * unitPrice;
        const totalPriceInput = row.querySelector('input[name*="[total_price]"]');
        if (totalPriceInput) {
            totalPriceInput.value = Math.round(totalPrice);
        }
        updateOrderSummary();
        return;
    }

    if (!heightInput || !widthInput || !areaInput) return;

    const height = parseFn(heightInput);
    const width = parseFn(widthInput);
    
    if (sourceEvent !== 'area' && sourceEvent !== 'unit_price') {
        const displayAreaInput = row.querySelector('.display-area-input');
        let area = 0;
        if (height > 0 && width > 0 && wingQty > 0) {
            area = (height * width * wingQty) / 1000000;
        }
        areaInput.value = area > 0 ? (area >= 1 ? area.toFixed(3).replace(/\.?0+$/, '') : area.toFixed(4).replace(/\.?0+$/, '')) : '';
        if (area > 0) areaInput.setAttribute('data-exact-value', area);
        else areaInput.removeAttribute('data-exact-value');
        if (displayAreaInput) {
            delete displayAreaInput.dataset.manual;
            if (height > 0 && width > 0 && wingQty > 0) {
                displayAreaInput.dataset.formula = (wingQty > 1) ? `=${height}*${width}*${wingQty}/1000000` : `=${height}*${width}/1000000`;
                displayAreaInput.title = `Công thức: ${displayAreaInput.dataset.formula}`;
            } else {
                delete displayAreaInput.dataset.formula;
                displayAreaInput.removeAttribute('title');
            }
            if (displayAreaInput.dataset.isEditing === '1') {
                displayAreaInput.value = displayAreaInput.dataset.formula || '';
            } else {
                displayAreaInput.value = area > 0 ? area.toFixed(2) : '';
            }
        }
        if (typeof syncRowFormulasToHiddenInput === 'function') {
            syncRowFormulasToHiddenInput(row);
        }
    }
    
    const currentArea = parseFn(areaInput);
    const totalPrice = Math.round(currentArea * unitPrice);
    
    const totalPriceInput = row.querySelector('input[name*="[total_price]"]');
    if (totalPriceInput) {
        totalPriceInput.value = totalPrice > 0 ? totalPrice.toLocaleString('vi-VN') : 0;
        totalPriceInput.setAttribute('data-exact-value', totalPrice > 0 ? totalPrice : 0);
    }
    updateOrderSummary();
}



// Initial setup for Glass-specific rows if DOM loaded
document.addEventListener('DOMContentLoaded', function() {
    const container = window.getMixedSuppliesContainer ? window.getMixedSuppliesContainer() : document.getElementById('glass-supplies-container');
    if (container && container.querySelectorAll('.order-supply-row').length === 0 && (window._defaultMixedSupplyType || 'glass') === 'glass') {
        addGlassOrderSupply();
    }

    document.querySelectorAll('.order-supply-row[data-supply-type="glass"] .order-item-row').forEach(row => {
        bindGlassRowEvents(row);
        const isExistingSavedRow = !!window.isOrderEditPage || !!(row.dataset.itemId && String(row.dataset.itemId).trim() !== '');
        if (!isExistingSavedRow) {
            calculateGlassTotalPrice(row);
        }
        
        // Initialize wing direction for existing rows
        const wingContainer = row.querySelector('.wing-direction-container');
        if (wingContainer) initWingDirection(wingContainer);
    });

    // Recalculate codes on load
    updateGlassRowIndexes();

    if (typeof TomSelect !== 'undefined') {
        document.querySelectorAll('.order-supply-row[data-supply-type="glass"] .tom-select-supply-code').forEach(function(element) {
            if (element.tomselect) return;
            const ts = new TomSelect(element, {
                create: true,
                placeholder: '-- Mã vật tư --',
                allowEmptyOption: true,
                maxOptions: 60
            });
            ts.on('change', function(value) {
                handleGlassSupplyCodeChange(element, value);
                updateGlassRowIndexes();
            });
        });

        // Khởi tạo TomSelect cho Mã SP của các dòng phụ kiện hiện có
        document.querySelectorAll('.order-supply-row[data-supply-type="glass"] .tom-select-accessory-product').forEach(function(element) {
            if (element.tomselect) return;
            const ts = new TomSelect(element, {
                create: false,
                placeholder: '-- Mã SP --',
                allowEmptyOption: true,
                maxOptions: 60,
                dropdownParent: 'body'
            });
            ts.on('change', function(value) {
                handleAccessoryProductCodeChange(element, value);
            });
        });
    }

    const orderCodeInput = document.getElementById('order-code-input');
    if (orderCodeInput) {
        orderCodeInput.addEventListener('input', () => updateGlassRowIndexes());
    }
});

// Live listener for supply code input changes
document.addEventListener('input', function(e) {
    if (e.target.classList.contains('order-supply-code-select')) {
        updateGlassRowIndexes();
    }
});

// Wing Direction Logic
function updateWingDirection(el) {
    const container = el.closest('.wing-direction-container');
    const hiddenInput = container.querySelector('.actual-wing-direction');
    const leftQty = container.querySelector('.qty-left').value;
    const rightQty = container.querySelector('.qty-right').value;
    
    let parts = [];
    if (leftQty && leftQty > 0) {
        parts.push(`${leftQty} mở trái`);
    }
    if (rightQty && rightQty > 0) {
        parts.push(`${rightQty} mở phải`);
    }
    
    hiddenInput.value = parts.join(', ');
}

function initWingDirection(container) {
    const hiddenInput = container.querySelector('.actual-wing-direction');
    const leftInput = container.querySelector('.qty-left');
    const rightInput = container.querySelector('.qty-right');
    
    let val = (hiddenInput.value || '').trim().toLowerCase();
    
    leftInput.value = '';
    rightInput.value = '';
    
    if (val) {
        // Look for explicit quantities
        const leftMatch = val.match(/(\d+)\s*(?:mở\s*)?trái/i);
        const rightMatch = val.match(/(\d+)\s*(?:mở\s*)?phải/i);
        
        if (leftMatch) {
            leftInput.value = leftMatch[1];
        } else if (val === 'trái' || val === 'mở trái') {
            leftInput.value = 1; // Default back to 1 if just "Trái"
        }
        
        if (rightMatch) {
            rightInput.value = rightMatch[1];
        } else if (val === 'phải' || val === 'mở phải') {
            rightInput.value = 1; // Default back to 1 if just "Phải"
        }
    }
}
</script>

{{-- Excel Import Modal --}}
<div id="glass-excel-import-backdrop" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.4);z-index:99998;backdrop-filter:blur(2px);"></div>
<div id="glass-excel-import-modal" style="display:none;position:fixed;inset:0;z-index:99999;align-items:center;justify-content:center;padding:20px;">
    <div style="width:min(1100px,96vw);height:90vh;background:#fff;border-radius:16px;box-shadow:0 20px 25px -5px rgba(0,0,0,0.1);display:flex;flex-direction:column;overflow:hidden;animation:excelModalIn 0.3s cubic-bezier(0.16,1,0.3,1);">
        {{-- Header --}}
        <div style="padding:16px 24px;border-bottom:1px solid #e2e8f0;display:flex;align-items:center;justify-content:space-between;background:#f8fafc;flex-shrink:0;">
            <div style="display:flex;align-items:center;gap:12px;">
                <div style="width:40px;height:40px;background:#d1fae5;border-radius:10px;display:flex;align-items:center;justify-content:center;">
                    <iconify-icon icon="lucide:file-spreadsheet" style="font-size:22px;color:#10b981;"></iconify-icon>
                </div>
                <div>
                    <div style="font-size:16px;font-weight:700;color:#1f2937;">Nhập từ Excel</div>
                    <div id="glass-excel-import-filename" style="font-size:12px;color:#6b7280;margin-top:2px;">-</div>
                </div>
            </div>
            <button type="button" onclick="closeGlassExcelImport()" class="w-8 h-8 rounded-lg hover:bg-neutral-100 flex items-center justify-center text-neutral-400 hover:text-danger-500 transition-colors" style="border:none;background:transparent;">
                <iconify-icon icon="lucide:x" style="font-size:18px;"></iconify-icon>
            </button>
        </div>

        {{-- Body --}}
        <div style="flex:1;overflow:hidden;display:flex;flex-direction:column;background:#fff;">
            <div style="padding:14px 24px 0;flex-shrink:0;">
                <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:12px 16px;">
                    <div style="font-size:12px;font-weight:700;color:#065f46;margin-bottom:6px;display:flex;align-items:center;gap:6px;">
                        <iconify-icon icon="lucide:info" style="font-size:14px;"></iconify-icon>
                        Định dạng cột Excel (file báo giá) — hàng đầu là tiêu đề, từ hàng 2 là dữ liệu
                    </div>
                    <div style="display:flex;flex-wrap:wrap;gap:6px;font-size:11px;">
                        @foreach(['Tên sản phẩm', 'Mã SP', 'Chiều mở cánh', 'Màu nhôm', 'Màu kính', 'Dài', 'Rộng', 'Đơn vị', 'SL', 'KL m2', 'Đơn giá', 'Thành tiền', 'Ghi chú'] as $col)
                        <span style="background:#dcfce7;color:#166534;padding:2px 8px;border-radius:999px;font-weight:600;">{{ $col }}</span>
                        @endforeach
                    </div>
                    <div style="font-size:11px;color:#6b7280;margin-top:6px;">
                        Các nhóm vật tư được ngăn cách bằng số La Mã (I., II., v.v...) ở cột đầu tiên (Cột A). Cột tiêu đề không cần đúng tên — hệ thống nhận diện theo <strong>vị trí</strong>.
                    </div>
                </div>
            </div>

            <div style="flex:1;overflow:auto;padding:14px 24px;" class="custom-scrollbar">
                <table style="width:100%;border-collapse:collapse;font-size:12px;min-width:800px;text-align:left;">
                    <thead style="position:sticky;top:0;background:#f1f5f9;z-index:10;" id="glass-excel-preview-thead">
                        {{-- Injected via JS --}}
                    </thead>
                    <tbody id="glass-excel-preview-tbody">
                        {{-- Injected via JS --}}
                    </tbody>
                </table>
                <div id="glass-excel-preview-empty" style="display:none;padding:40px 20px;text-align:center;color:#64748b;">
                    <iconify-icon icon="lucide:inbox" style="font-size:40px;opacity:0.5;margin-bottom:12px;"></iconify-icon>
                    <div style="font-size:14px;font-weight:500;">Không tìm thấy dữ liệu hợp lệ</div>
                    <div style="font-size:13px;margin-top:4px;">Vui lòng kiểm tra lại file Excel (đảm bảo đúng cấu trúc).</div>
                </div>

                {{-- Bảng Phụ kiện & Dịch vụ đính kèm --}}
                <div id="glass-excel-services-container" style="display:none;margin-top:24px;border-top:1px dashed #cbd5e1;padding-top:16px;">
                    <div style="font-size:14px;font-weight:700;color:#1e293b;margin-bottom:12px;display:flex;align-items:center;gap:6px;">
                        <iconify-icon icon="lucide:receipt" style="color:#3b82f6;font-size:16px;"></iconify-icon>
                        Phụ kiện & Dịch vụ đính kèm
                    </div>
                    <div style="overflow-x:auto;">
                        <table style="width:100%;border-collapse:collapse;font-size:12px;min-width:600px;text-align:left;">
                            <thead style="background:#f8fafc;">
                                <tr>
                                    <th style="padding:8px 10px;text-align:center;color:#64748b;font-weight:600;border-bottom:2px solid #e2e8f0;width:90px;">Mã</th>
                                    <th style="padding:8px 10px;text-align:left;color:#64748b;font-weight:600;border-bottom:2px solid #e2e8f0;">Tên nội dung</th>
                                    <th style="padding:8px 10px;text-align:center;color:#64748b;font-weight:600;border-bottom:2px solid #e2e8f0;width:80px;">Đơn vị</th>
                                    <th style="padding:8px 10px;text-align:center;color:#64748b;font-weight:600;border-bottom:2px solid #e2e8f0;width:80px;">Số lượng</th>
                                    <th style="padding:8px 10px;text-align:right;color:#64748b;font-weight:600;border-bottom:2px solid #e2e8f0;width:130px;">Đơn giá</th>
                                    <th style="padding:8px 10px;text-align:right;color:#64748b;font-weight:600;border-bottom:2px solid #e2e8f0;width:140px;">Thành tiền</th>
                                </tr>
                            </thead>
                            <tbody id="glass-excel-services-tbody">
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        {{-- Footer --}}
        <div style="padding:14px 24px;border-top:1px solid #e2e8f0;display:flex;align-items:center;justify-content:space-between;flex-shrink:0;background:#f8fafc;">
            <div id="glass-excel-import-count" style="font-size:13px;color:#64748b;"></div>
            <div style="display:flex;gap:10px;">
                <button type="button" onclick="closeGlassExcelImport()"
                    style="padding:9px 20px;border:1.5px solid #d1d5db;border-radius:8px;background:#fff;color:#374151;font-size:13px;font-weight:600;cursor:pointer;">
                    Hủy
                </button>
                <button type="button" id="glass-excel-import-confirm-btn" onclick="confirmGlassExcelImport()"
                    style="padding:9px 20px;border:none;border-radius:8px;background:linear-gradient(135deg,#059669,#10b981);color:#fff;font-size:13px;font-weight:600;cursor:pointer;display:flex;align-items:center;gap:6px;">
                    <iconify-icon icon="lucide:check" style="font-size:15px;"></iconify-icon>
                    Tiến hành Nhập
                </button>
            </div>
        </div>
    </div>
</div>

<style>
@keyframes excelModalIn {
    from { opacity:0; transform:scale(0.95) translateY(10px); }
    to { opacity:1; transform:scale(1) translateY(0); }
}
</style>

@if(empty($assetsOnly))
<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
@endif
<script>
document.addEventListener('DOMContentLoaded', function() {
    const backdrop = document.getElementById('glass-excel-import-backdrop');
    const modal = document.getElementById('glass-excel-import-modal');
    if (backdrop) document.body.appendChild(backdrop);
    if (modal) document.body.appendChild(modal);
});

let _glassExcelSupplyGroups = [];
let _glassExcelAccessories = [];

function triggerGlassExcelImport() {
    const fileInput = document.getElementById('glass-excel-file-input');
    if (!fileInput) return;
    fileInput.value = '';
    fileInput.onchange = function(e) { handleGlassExcelFile(e.target.files[0]); };
    fileInput.click();
}

function handleGlassExcelFile(file) {
    if (!file) return;
    document.getElementById('glass-excel-import-filename').textContent = file.name;
    _glassExcelSupplyGroups = [];
    _glassExcelAccessories = [];

    const reader = new FileReader();
    reader.onload = function(e) {
        try {
            const wb = XLSX.read(e.target.result, { type: 'array' });
            const ws = wb.Sheets[wb.SheetNames[0]];
            const rawRows = XLSX.utils.sheet_to_json(ws, { header: 1, defval: '', raw: false });

            if (!rawRows || rawRows.length === 0) {
                showGlassExcelModal([], []);
                return;
            }

            const clean = v => (v === null || v === undefined) ? '' : String(v).trim();
            const num   = v => { const n = parseFloat(String(v).replace(/[^0-9.\-]/g,'')); return isNaN(n) ? '' : n; };
            const escHtml = str => {
                if (!str) return '';
                return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
            };
            window._glassEscHtml = escHtml;

            const isGroupHeader = stt => /^[IVX]+\.$/.test(clean(stt));

            const groups = [];
            let currentGroup = null;
            let accessories = [];

            for (const row of rawRows) {
                const stt = clean(row[0]);
                const tenSp = clean(row[1]);
                
                if (isGroupHeader(stt)) {
                    currentGroup = {
                        supply_name: tenSp,
                        items: []
                    };
                    groups.push(currentGroup);
                    continue;
                }

                if (!currentGroup) continue;
                
                // Skip footer rows like KHÁCH HÀNG or signature lines
                const upperTenSp = tenSp.toUpperCase();
                if (upperTenSp.includes('KHÁCH HÀNG') || upperTenSp.includes('KÝ, GHI RÕ') || upperTenSp.includes('KẾ TOÁN') || upperTenSp.includes('TỔNG CỘNG')) {
                    continue;
                }
                
                const maSp = clean(row[2]);
                const openDir = clean(row[3]);
                const aluColor = clean(row[4]);
                const glassColor = clean(row[5]);
                const height = num(row[6]);
                const width = num(row[7]);
                const unit = clean(row[8]);
                const qty = parseInt(clean(row[9])) || 1;
                const area = num(row[10]);
                const price = num(row[11]);
                const totalPrice = num(row[12]);
                const notes = clean(row[13]);

                if (!tenSp) continue;
                
                let thickness = '';
                
                let itemData = {
                    product_name: tenSp,
                    product_code: maSp,
                    thickness: thickness,
                    wing_opening_direction: openDir,
                    aluminum_color: aluColor,
                    glass_color: glassColor,
                    height: height,
                    width: width,
                    unit: unit,
                    quantity: qty,
                    area_m2: area,
                    unit_price: price,
                    total_price: totalPrice,
                    notes: notes
                };

                // Nếu không có mã sản phẩm hoặc là phụ kiện -> Đưa vào danh sách phụ kiện
                if (!maSp || (!height && !width)) {
                    accessories.push(itemData);
                } else {
                    currentGroup.items.push(itemData);
                }
            }

            _glassExcelSupplyGroups = groups.filter(g => g.items.length > 0);
            _glassExcelAccessories = accessories;

            // Assign supply_code from the first item's product_code (e.g., 'GK06')
            _glassExcelSupplyGroups.forEach(g => {
                g.supply_code = g.items[0]?.product_code || g.supply_name;
            });

            showGlassExcelModal(_glassExcelSupplyGroups, _glassExcelAccessories);
        } catch(err) {
            console.error(err);
            alert("Lỗi khi đọc file Excel. Vui lòng kiểm tra lại định dạng.");
        }
    };
    reader.readAsArrayBuffer(file);
}

function showGlassExcelModal(groups, accessories = []) {
    const thead = document.getElementById('glass-excel-preview-thead');
    const tbody = document.getElementById('glass-excel-preview-tbody');
    const empty = document.getElementById('glass-excel-preview-empty');
    const countEl = document.getElementById('glass-excel-import-count');
    const confirmBtn = document.getElementById('glass-excel-import-confirm-btn');

    thead.innerHTML = `<tr>
        <th style="padding:8px 10px;text-align:left;color:#64748b;font-weight:600;border-bottom:2px solid #e2e8f0;white-space:nowrap;">Vật tư / Tên SP</th>
        <th style="padding:8px 10px;text-align:center;color:#64748b;font-weight:600;border-bottom:2px solid #e2e8f0;white-space:nowrap;">Mở cánh</th>
        <th style="padding:8px 10px;text-align:center;color:#64748b;font-weight:600;border-bottom:2px solid #e2e8f0;white-space:nowrap;">Màu nhôm</th>
        <th style="padding:8px 10px;text-align:center;color:#64748b;font-weight:600;border-bottom:2px solid #e2e8f0;white-space:nowrap;">Màu kính</th>
        <th style="padding:8px 10px;text-align:center;color:#64748b;font-weight:600;border-bottom:2px solid #e2e8f0;white-space:nowrap;">Dài</th>
        <th style="padding:8px 10px;text-align:center;color:#64748b;font-weight:600;border-bottom:2px solid #e2e8f0;white-space:nowrap;">Rộng</th>
        <th style="padding:8px 10px;text-align:center;color:#64748b;font-weight:600;border-bottom:2px solid #e2e8f0;white-space:nowrap;">SL</th>
        <th style="padding:8px 10px;text-align:center;color:#64748b;font-weight:600;border-bottom:2px solid #e2e8f0;white-space:nowrap;">KL (m2)</th>
        <th style="padding:8px 10px;text-align:right;color:#64748b;font-weight:600;border-bottom:2px solid #e2e8f0;white-space:nowrap;">Đơn giá</th>
        <th style="padding:8px 10px;text-align:right;color:#64748b;font-weight:600;border-bottom:2px solid #e2e8f0;white-space:nowrap;">Thành tiền</th>
        <th style="padding:8px 10px;text-align:left;color:#64748b;font-weight:600;border-bottom:2px solid #e2e8f0;white-space:nowrap;">Ghi chú</th>
    </tr>`;

    tbody.innerHTML = '';
    let totalItems = 0;

    if ((!groups || groups.length === 0) && (!accessories || accessories.length === 0)) {
        empty.style.display = 'block';
        confirmBtn.style.opacity = '0.5';
        confirmBtn.style.pointerEvents = 'none';
        document.getElementById('glass-excel-import-backdrop').style.display = 'block';
        document.getElementById('glass-excel-import-modal').style.display = 'flex';
        document.body.style.overflow = 'hidden';
        return;
    }

    empty.style.display = 'none';
    confirmBtn.style.opacity = '1';
    confirmBtn.style.pointerEvents = 'auto';

    let html = '';
    groups.forEach(group => {
        html += `<tr style="background:#ede9fe;">
            <td colspan="11" style="padding:7px 12px;font-weight:700;color:#6d28d9;font-size:12px;">
                <iconify-icon icon="lucide:package" style="margin-right:6px;font-size:13px;"></iconify-icon>
                Vật tư: <span style="background:#fff;border:1px solid #c4b5fd;border-radius:6px;padding:1px 8px;margin-left:4px;">${window._glassEscHtml(group.supply_code)}</span>
                <span style="color:#94a3b8;font-weight:400;margin-left:8px;">(${group.items.length} SP)</span>
            </td>
        </tr>`;

        group.items.forEach((item, i) => {
            totalItems++;
            const bgClass = i % 2 === 0 ? '' : 'background:#fafafa;';
            html += `
                <tr style="border-bottom:1px solid #f1f5f9;${bgClass}">
                    <td style="padding:6px 12px;color:#0f172a;padding-left:24px;white-space:pre-wrap;line-height:1.5;max-width:250px;word-wrap:break-word;">${window._glassEscHtml(item.product_name)}</td>
                    <td style="padding:6px 10px;text-align:center;color:#374151;">${item.wing_opening_direction !== '' ? window._glassEscHtml(item.wing_opening_direction) : '—'}</td>
                    <td style="padding:6px 10px;text-align:center;color:#374151;">${item.aluminum_color !== '' ? window._glassEscHtml(item.aluminum_color) : '—'}</td>
                    <td style="padding:6px 10px;text-align:center;color:#374151;">${item.glass_color !== '' ? window._glassEscHtml(item.glass_color) : '—'}</td>
                    <td style="padding:6px 10px;text-align:center;color:#374151;">${item.height !== '' ? item.height : '—'}</td>
                    <td style="padding:6px 10px;text-align:center;color:#374151;">${item.width !== '' ? item.width : '—'}</td>
                    <td style="padding:6px 10px;text-align:center;font-weight:600;color:#1d4ed8;">${item.quantity}</td>
                    <td style="padding:6px 10px;text-align:center;color:#374151;">${(item.area_m2 !== '' && parseFloat(item.area_m2) > 0) ? Number(item.area_m2).toFixed(2) : '—'}</td>
                    <td style="padding:6px 10px;text-align:right;font-weight:600;color:#15803d;">${item.unit_price !== '' ? Number(item.unit_price).toLocaleString('vi-VN') : '—'}</td>
                    <td style="padding:6px 10px;text-align:right;font-weight:600;color:#059669;">${item.total_price !== '' ? Number(item.total_price).toLocaleString('vi-VN') : '—'}</td>
                    <td style="padding:6px 10px;color:#6b7280;font-style:italic;max-width:150px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="${window._glassEscHtml(item.notes)}">${window._glassEscHtml(item.notes)}</td>
                </tr>
            `;
        });
    });
    tbody.innerHTML = html;

    // Render bảng phụ kiện / dịch vụ đính kèm
    const srvContainer = document.getElementById('glass-excel-services-container');
    const srvTbody = document.getElementById('glass-excel-services-tbody');
    if (accessories && accessories.length > 0) {
        if (srvContainer) srvContainer.style.display = 'block';
        let srvHtml = '';
        accessories.forEach(acc => {
            const priceFmt = acc.unit_price ? Number(acc.unit_price).toLocaleString('vi-VN') : '0';
            const totalFmt = acc.total_price ? Number(acc.total_price).toLocaleString('vi-VN') : '0';
            srvHtml += `
                <tr style="border-bottom:1px solid #f1f5f9;">
                    <td style="padding:8px 10px;text-align:center;color:#64748b;font-weight:600;">${window._glassEscHtml(acc.product_code || '—')}</td>
                    <td style="padding:8px 10px;color:#1e293b;font-weight:500;white-space:pre-wrap;">${window._glassEscHtml(acc.product_name)}</td>
                    <td style="padding:8px 10px;text-align:center;color:#64748b;">${window._glassEscHtml(acc.unit || 'Cái')}</td>
                    <td style="padding:8px 10px;text-align:center;font-weight:600;color:#0369a1;">${acc.quantity || 1}</td>
                    <td style="padding:8px 10px;text-align:right;color:#15803d;font-weight:600;">${priceFmt}</td>
                    <td style="padding:8px 10px;text-align:right;color:#059669;font-weight:700;">${totalFmt}</td>
                </tr>
            `;
        });
        if (srvTbody) srvTbody.innerHTML = srvHtml;
    } else {
        if (srvContainer) srvContainer.style.display = 'none';
        if (srvTbody) srvTbody.innerHTML = '';
    }

    countEl.innerHTML = `<b style="color:#6d28d9;">${groups.length} nhóm</b>&nbsp;·&nbsp;<b style="color:#1d4ed8;">${totalItems} sản phẩm</b>${accessories.length > 0 ? `&nbsp;·&nbsp;<b style="color:#059669;">${accessories.length} phụ kiện/dịch vụ</b>` : ''} sẽ được nhập`;

    document.getElementById('glass-excel-import-backdrop').style.display = 'block';
    document.getElementById('glass-excel-import-modal').style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

function closeGlassExcelImport() {
    document.getElementById('glass-excel-import-backdrop').style.display = 'none';
    document.getElementById('glass-excel-import-modal').style.display = 'none';
    document.body.style.overflow = '';
    _glassExcelSupplyGroups = [];
    _glassExcelAccessories = [];
}

function confirmGlassExcelImport() {
    if ((!_glassExcelSupplyGroups || _glassExcelSupplyGroups.length === 0) && (!_glassExcelAccessories || _glassExcelAccessories.length === 0)) return;

    const suppliesContainer = window.getMixedSuppliesContainer ? window.getMixedSuppliesContainer() : document.getElementById('glass-supplies-container');
    if (!suppliesContainer) return;

    // 1. Nhập các nhóm vật tư cánh kính
    _glassExcelSupplyGroups.forEach(group => {
        addGlassOrderSupply(false);
        const newSupplyRow = suppliesContainer.querySelector('.order-supply-row:last-child');
        if (!newSupplyRow) return;

        // Try mapping supply group name to the text input
        const supplyNameInput = newSupplyRow.querySelector('input[name*="[supply_name]"]');
        if (supplyNameInput && group.supply_name) {
            supplyNameInput.value = group.supply_name;
        }

        const tomSelectEl = newSupplyRow.querySelector('.tom-select-supply-code');
        if (tomSelectEl && tomSelectEl.tomselect && group.supply_code) {
            if (!tomSelectEl.tomselect.options[group.supply_code]) {
                tomSelectEl.tomselect.addOption({value: group.supply_code, text: group.supply_code});
            }
            tomSelectEl.tomselect.setValue(group.supply_code);
        }

        const itemsContainer = newSupplyRow.querySelector('.supply-items-container');
        const addItemBtn = newSupplyRow.querySelector('[onclick*="addGlassOrderItem"]');
        if (!itemsContainer || !addItemBtn) return;

        itemsContainer.innerHTML = '';

        group.items.forEach(item => {
            addGlassOrderItem(addItemBtn, true);
            const newRow = itemsContainer.lastElementChild;
            if (!newRow) return;

            const setVal = (sel, val) => {
                if (val === '' || val === null || val === undefined) return;
                const el = newRow.querySelector(sel);
                if (el) {
                    if (el.tagName.toLowerCase() === 'select' && el.tomselect) {
                        el.tomselect.setValue(val);
                    } else {
                        el.value = val;
                    }
                }
            };

            setVal('input[name*="[product_code]"], select[name*="[product_code]"]', item.product_code);
            setVal('[name*="[product_name]"]', item.product_name);
            setVal('input[name*="[thickness]"]', item.thickness);
            
            const actualWingInput = newRow.querySelector('.actual-wing-direction');
            if (actualWingInput) {
                actualWingInput.value = item.wing_opening_direction || '';
                initWingDirection(actualWingInput.closest('.wing-direction-container') || newRow);
            } else {
                setVal('input[name*="[wing_opening_direction]"]', item.wing_opening_direction);
            }
            
            setVal('input[name*="[aluminum_color]"]', item.aluminum_color);
            setVal('input[name*="[glass_color]"]', item.glass_color);
            setVal('input[name*="[height]"]', item.height);
            setVal('input[name*="[width]"]', item.width);
            setVal('input[name*="[unit]"]', item.unit);
            setVal('input[name*="[wing_quantity]"], input[name*="[quantity]"]', item.quantity);
            setVal('input[name*="[area_m2]"]', item.area_m2);
            const displayArea = newRow.querySelector('.display-area-input');
            if (displayArea) {
                displayArea.value = (item.area_m2 && parseFloat(item.area_m2) > 0) ? Number(item.area_m2).toFixed(2) : '';
            }
            setVal('input[name*="[unit_price]"]', item.unit_price);
            if (item.total_price !== undefined && item.total_price !== '') {
                const formattedTotal = Number(item.total_price).toLocaleString('vi-VN');
                const el = newRow.querySelector('input[name*="[total_price]"]');
                if (el) {
                    el.value = formattedTotal;
                    el.setAttribute('data-exact-value', item.total_price);
                }
            } else {
                calculateGlassTotalPrice(newRow);
            }
            setVal('input[name*="[notes]"]', item.notes);

            bindGlassRowEvents(newRow);
        });
    });

    // 2. Nhập phụ kiện & dịch vụ vào bảng Chi tiết hóa đơn
    if (_glassExcelAccessories && _glassExcelAccessories.length > 0) {
        const paymentSection = document.getElementById('payment-details-section');
        if (paymentSection && paymentSection.style.display === 'none') {
            paymentSection.style.display = 'block';
            const toggleBtn = document.getElementById('toggle-payment-details-btn');
            if (toggleBtn) {
                toggleBtn.style.display = 'none';
            }
        }

        _glassExcelAccessories.forEach(item => {
            addPaymentDetail();
            const paymentContainer = document.getElementById('payment-details-container');
            const newPaymentRow = paymentContainer?.lastElementChild;
            if (!newPaymentRow) return;

            const codeSelect = newPaymentRow.querySelector('.tom-select-payment-code');
            if (codeSelect && codeSelect.tomselect && item.product_code) {
                codeSelect.tomselect.setValue(item.product_code);
            }
            
            const nameInput = newPaymentRow.querySelector('[name*="[name]"]');
            if (nameInput && item.product_name) {
                nameInput.value = item.product_name;
            }

            const unitInput = newPaymentRow.querySelector('input[name*="[unit]"]');
            if (unitInput && item.unit) {
                unitInput.value = item.unit;
            }

            const qtyInput = newPaymentRow.querySelector('input[name*="[quantity]"]');
            if (qtyInput && item.quantity) {
                qtyInput.value = item.quantity;
            }

            const priceInput = newPaymentRow.querySelector('input[name*="[price]"]');
            if (priceInput && item.unit_price) {
                priceInput.value = item.unit_price;
            }

            calculatePaymentDetailRowTotal(newPaymentRow);
        });
    }

    if (typeof updateGlassRowIndexes === 'function') {
        updateGlassRowIndexes();
    }
    if (typeof updateOrderSummary === 'function') {
        updateOrderSummary();
    }

    if (suppliesContainer) {
        suppliesContainer.style.transition = 'box-shadow 0.3s';
        suppliesContainer.style.boxShadow = '0 0 0 3px #10b981';
        setTimeout(() => { suppliesContainer.style.boxShadow = ''; }, 1500);
    }

    closeGlassExcelImport();
}

function addGlassMultipleItems(button, count = 10) {
    const supplyRow = button.closest ? button.closest('.order-supply-row') : null;
    const tbody = supplyRow ? supplyRow.querySelector('.supply-items-container') : document.querySelector('.supply-items-container');
    const addBtn = supplyRow ? supplyRow.querySelector('button[onclick*="addGlassOrderItem"]') : document.querySelector('button[onclick*="addGlassOrderItem"]');
    if (!addBtn) return;
    let lastAdded = null;
    for (let i = 0; i < count; i++) {
        addGlassOrderItem(addBtn, true);
        if (tbody) lastAdded = tbody.lastElementChild;
    }
    updateOrderSummary();
    if (typeof updateGlassRowIndexes === 'function') updateGlassRowIndexes();
    if (lastAdded) {
        lastAdded.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        const focusInput = lastAdded.querySelector('input[name*="[height]"]');
        if (focusInput) focusInput.focus();
    }
}

function removeGlassEmptyRows(buttonOrScope = null) {
    let container = document;
    if (buttonOrScope && buttonOrScope.closest) {
        container = buttonOrScope.closest('.order-supply-row') || document;
    }
    const rows = container.querySelectorAll('.order-item-row');
    let removedCount = 0;
    rows.forEach(row => {
        const h = (row.querySelector('input[name*="[height]"]')?.value || '').trim();
        const w = (row.querySelector('input[name*="[width]"]')?.value || '').trim();
        const a = (row.querySelector('input[name*="[area]"]')?.value || '').trim();
        if (!h && !w && !a) {
            row.remove();
            removedCount++;
        }
    });

    // Nếu bảng bị xóa hết, đảm bảo còn ít nhất 1 dòng mặc định
    const supplyContainers = container === document 
        ? document.querySelectorAll('.supply-items-container') 
        : [container.querySelector('.supply-items-container')];
    supplyContainers.forEach(tbody => {
        if (tbody && tbody.querySelectorAll('.order-item-row').length === 0) {
            const addBtn = tbody.closest('.order-supply-row')?.querySelector('button[onclick*="addGlassOrderItem"]');
            if (addBtn) addGlassOrderItem(addBtn, true);
        }
    });

    updateOrderSummary();
    if (typeof updateGlassRowIndexes === 'function') updateGlassRowIndexes();

    if (typeof Swal !== 'undefined') {
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: removedCount > 0 ? 'success' : 'info',
            title: removedCount > 0 ? `Đã xóa ${removedCount} dòng trống!` : 'Không có dòng trống nào để xóa.',
            showConfirmButton: false,
            timer: 2000
        });
    }
}

// Lắng nghe phím tắt Alt + Delete / Alt + X (xóa dòng trống) và Alt + + / Alt + Insert (thêm 10 dòng)
document.addEventListener('keydown', function(e) {
    if (e.altKey && (e.key === 'Delete' || e.code === 'Delete' || e.key === 'x' || e.key === 'X')) {
        e.preventDefault();
        const activeSupply = document.activeElement ? document.activeElement.closest('.order-supply-row') : null;
        removeGlassEmptyRows(activeSupply || null);
    }
    if (e.altKey && (e.key === '+' || e.key === '=' || e.code === 'Equal' || e.code === 'NumpadAdd' || e.key === 'Insert' || e.code === 'Insert')) {
        e.preventDefault();
        const activeSupply = (document.activeElement ? document.activeElement.closest('.order-supply-row') : null) || document.querySelector('.order-supply-row');
        const addBtn = activeSupply ? activeSupply.querySelector('button[onclick*="addGlassOrderItem"]') : null;
        if (addBtn) {
            addGlassMultipleItems(addBtn, 10);
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    icon: 'success',
                    title: 'Đã thêm 10 dòng mới!',
                    showConfirmButton: false,
                    timer: 1500
                });
            }
        }
    }
});

</script>
