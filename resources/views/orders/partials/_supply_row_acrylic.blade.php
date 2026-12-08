<div class="order-supply-row bg-neutral-50/50 border border-primary-600 rounded-xl p-5 mb-2 relative shadow-sm" data-supply-id="{{ $supply->id ?? '' }}" data-supply-type="acrylic">
    <input type="hidden" name="supplies[{{ $supplyIndex }}][supply_type]" value="acrylic">
    {{-- Items inside this supply --}}
    <div class="flex items-center justify-between gap-4 border-b border-neutral-200 pb-3 mb-4 flex-wrap">
        <div class="flex items-center gap-3 flex-wrap">
            <div class="p-1.5 bg-primary-50 rounded-lg text-primary-500 flex items-center justify-center">
                <iconify-icon icon="lucide:clipboard-list" class="text-base"></iconify-icon>
            </div>
            <span class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-blue-50 text-blue-700 border border-blue-200 uppercase">Lic</span>
            <select name="supplies[{{ $supplyIndex }}][order_supply_code]" class="order-supply-code-select tom-select-supply-code w-48">
                <option value="">-- Mã vật tư --</option>
                @foreach($woodBoardPrices as $price)
                    <option value="{{ $price->code }}" {{ (isset($supply->order_supply_code) && $supply->order_supply_code == $price->code) ? 'selected' : '' }}>{{ $price->code }}</option>
                @endforeach
                @if(isset($supply->order_supply_code) && $supply->order_supply_code !== '' && !$woodBoardPrices->contains('code', $supply->order_supply_code))
                    <option value="{{ $supply->order_supply_code }}" selected>{{ $supply->order_supply_code }}</option>
                @endif
            </select>
            <input type="text" name="supplies[{{ $supplyIndex }}][supply_name]" class="form-control form-control-sm rounded-lg w-64 border-neutral-300 focus:border-primary-500 focus:ring-primary-500" placeholder="Tên vật tư (ví dụ: Acrylic, Melamine...)" value="{{ $supply->supply_name ?? '' }}">
            @php
                $rawSupplyF = $supply->formula ?? null;
                $supplyFormulas = is_array($rawSupplyF) ? $rawSupplyF : (is_string($rawSupplyF) ? (json_decode($rawSupplyF, true) ?: []) : []);
            @endphp
            <input type="text" name="supplies[{{ $supplyIndex }}][quantity]" class="form-control form-control-sm rounded-lg w-24 border-neutral-300 focus:border-primary-500 focus:ring-primary-500" placeholder="SL" value="{{ $supply->quantity ?? 0 }}" autocomplete="off" @if(!empty($supplyFormulas['quantity'])) data-formula="{{ $supplyFormulas['quantity'] }}" title="Công thức: {{ $supplyFormulas['quantity'] }}" @endif>
            <input type="hidden" name="supplies[{{ $supplyIndex }}][formula]" class="supply-formula-input" value="{{ !empty($supplyFormulas) ? json_encode($supplyFormulas) : '' }}">
            @php
                $nhapKhoCust = $nhapKhoCustomer ?? \App\Models\Customer::getNhapKhoCustomer();
                $isNKOrder = isset($acrylicOrder) && (
                    ($nhapKhoCust && $acrylicOrder->customer_id == $nhapKhoCust->id) || 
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
            @php
                $matchedBoardPrice = $woodBoardPrices->firstWhere('code', $supply->order_supply_code ?? '');
                $hasGrainBoard = $matchedBoardPrice ? (bool)$matchedBoardPrice->has_grain : false;
            @endphp
            <span class="supply-grain-badge inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-semibold bg-amber-100 text-amber-800 border border-amber-300 shadow-sm" style="{{ $hasGrainBoard ? 'display: inline-flex;' : 'display: none;' }}">
                <iconify-icon icon="lucide:sparkles" class="text-xs text-amber-600"></iconify-icon> Màu nhũ / Chống xước (Vân dọc: Cao)
            </span>
        </div>
        <div class="flex items-center gap-2">
            <button type="button" onclick="this.closest('.order-supply-row').remove(); updateOrderSummary(); if(typeof updateAcrylicRowIndexes === 'function') updateAcrylicRowIndexes();" class="text-neutral-400 hover:text-danger-500 transition-colors p-1 flex items-center justify-center" title="Xóa vật tư này">
                <iconify-icon icon="lucide:trash-2" class="text-lg"></iconify-icon>
            </button>
        </div>
    </div>
    <div class="overflow-x-auto pb-3" data-order-supplies-table-scroll>
        <div class="order-supplies-table-zoom-wrap" data-order-supplies-table-zoom-wrap>
        <table class="table bordered-table sm-table mb-0 min-w-[1100px] border border-neutral-200">
            <thead>
                <tr class="bg-neutral-50 text-center">
                    <th scope="col" style="width: 30px; min-width: 30px; white-space: nowrap;" class="sticky-stt-th align-middle text-center border border-neutral-200 font-bold text-xs text-neutral-600 uppercase"><span class="order-stt-header-label">STT</span></th>
                    <th scope="col" style="width: 110px; min-width: 110px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase">Mã SP</th>
                    <th scope="col" style="width: 150px; min-width: 150px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase">Tên sản phẩm <span class="text-danger-500">*</span></th>
                    <th scope="col" style="width: 100px; min-width: 100px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase">Độ dày <span class="text-primary-600 font-extrabold">(A)</span></th>
                    @if($isRework)
                        <th scope="col" style="width: 100px; min-width: 100px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase text-center bg-yellow-50/50">Cao (cũ)</th>
                        <th scope="col" style="width: 100px; min-width: 100px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase text-center bg-yellow-50/50">Rộng (cũ)</th>
                    @endif
                    <th scope="col" style="width: 130px; min-width: 130px; white-space: nowrap;" class="align-middle border border-neutral-200 bg-yellow-100/70 font-bold text-xs text-neutral-600 uppercase text-center">Cao (vân) <span class="text-primary-600 font-extrabold">(B)</span></th>
                    <th scope="col" style="width: 130px; min-width: 130px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase text-center">Rộng <span class="text-primary-600 font-extrabold">(C)</span></th>
                    <th scope="col" style="width: 50px; min-width: 50px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase">Số lượng <span class="text-danger-500">*</span> <span class="text-primary-600 font-extrabold">(D)</span></th>
                    <th scope="col" style="width: 70px; min-width: 70px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase">Vát</th>
                    <th scope="col" style="width: 70px; min-width: 70px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase">Chiều vân</th>
                    <th scope="col" style="width: 70px; min-width: 70px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase">Cánh (m2) <span class="text-primary-600 font-extrabold">(E)</span></th>
                    <th scope="col" style="width: 70px; min-width: 70px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase">Phào (m) <span class="text-primary-600 font-extrabold">(F)</span></th>
                    <th scope="col" style="width: 70px; min-width: 70px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase">Khoét kính</th>
                    <th scope="col" style="width: 80px; min-width: 80px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase">Đơn giá <span class="text-danger-500">*</span> <span class="text-primary-600 font-extrabold">(G)</span></th>
                    <th scope="col" style="width: 90px; min-width: 90px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase">Thành tiền <span class="text-primary-600 font-extrabold">(H)</span></th>
                    <th scope="col" style="min-width: 120px; white-space: nowrap;" class="align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase">Ghi chú</th>
                    <th scope="col" style="width: 168px; min-width: 168px; white-space: nowrap; position: sticky; right: 0; z-index: 3; box-shadow: -2px 0 4px rgba(0,0,0,0.06);" class="order-action-col align-middle border border-neutral-200 font-bold text-xs text-neutral-600 uppercase bg-neutral-50">Hành động</th>
                </tr>
                <tr class="table-summary-row bg-neutral-100 font-bold text-neutral-800 text-center">
                    <td class="border border-neutral-200 text-center sticky-stt-td" style="font-size: 80% !important; background-color: #f1f5f9;">TỔNG</td>
                    <td class="border border-neutral-200"></td>
                    <td class="border border-neutral-200"></td>
                    <td class="border border-neutral-200 text-center" data-summary-field="thickness" data-summary-col="A" style="font-size: 80% !important;"></td>
                    @if($isRework)
                        <td class="border border-neutral-200"></td>
                        <td class="border border-neutral-200"></td>
                    @endif
                    <td class="border border-neutral-200 text-center" data-summary-field="height" data-summary-col="B" style="font-size: 80% !important;"></td>
                    <td class="border border-neutral-200 text-center" data-summary-field="width" data-summary-col="C" style="font-size: 80% !important;"></td>
                    <td class="border border-neutral-200 text-center" data-summary-field="quantity" data-summary-col="D" style="font-size: 80% !important;">0</td>
                    <td class="border border-neutral-200"></td>
                    <td class="border border-neutral-200"></td>
                    <td class="border border-neutral-200 text-center" data-summary-field="wing_area" data-summary-col="E" style="font-size: 80% !important;">0</td>
                    <td class="border border-neutral-200 text-center" data-summary-field="molding_length" data-summary-col="F" style="font-size: 80% !important;">0</td>
                    <td class="border border-neutral-200"></td>
                    <td class="border border-neutral-200 text-center" data-summary-field="unit_price" data-summary-col="G" style="font-size: 80% !important;"></td>
                    <td class="border border-neutral-200 text-center" data-summary-field="total_price" data-summary-col="H" style="font-size: 80% !important;">0</td>
                    <td class="border border-neutral-200"></td>
                    <td class="order-action-col border border-neutral-200" style="width: 168px; min-width: 168px; position: sticky; right: 0; z-index: 3; background-color: #f1f5f9;"></td>
                </tr>
            </thead>
            <tbody class="supply-items-container" data-supply-index="{{ $supplyIndex }}">
                @foreach($supply->items ?? [] as $itemIndex => $item)
                @php 
                    $isLaborRow = ($item->product_name === 'Công giả dày'); 
                    $oldSizeParts = explode(' x ', $item->old_size ?? '');
                    $oldHeight = isset($oldSizeParts[0]) ? trim($oldSizeParts[0]) : '';
                    $oldWidth = isset($oldSizeParts[1]) ? trim($oldSizeParts[1]) : '';
                    $rawItemF = $item->formula ?? null;
                    $itemFormulas = is_array($rawItemF) ? $rawItemF : (is_string($rawItemF) ? (json_decode($rawItemF, true) ?: []) : []);
                @endphp
                <tr class="order-item-row {{ $isLaborRow ? 'bg-amber-50/60' : '' }}" data-item-id="{{ $item->id ?? '' }}" {{ $isLaborRow ? 'data-is-labor=1' : '' }}>
                    <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][formula]" class="row-formula-input" value="{{ !empty($itemFormulas) ? json_encode($itemFormulas) : '' }}">
                    <td style="width: 45px; min-width: 45px; " class="sticky-stt-td text-center align-middle border border-neutral-200">
                        <span class="row-index font-semibold text-neutral-500">{{ $itemIndex + 1 }}</span>
                    </td>
                    <td style="width: 160px; min-width: 160px; " class="border border-neutral-200">
                        @if($isLaborRow)
                            <div class="h-8 flex items-center justify-center text-xs text-amber-600 font-semibold bg-amber-50 px-1">
                                <iconify-icon icon="lucide:hammer" style="margin-right:4px;"></iconify-icon> Công
                            </div>
                            <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][product_code]" value="">
                        @else
                            <input type="text" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][product_code]" class="product-code-input form-control form-control-sm rounded-lg bg-neutral-50 border-neutral-200 cursor-not-allowed text-center px-1 py-1 h-8 text-xs font-semibold text-neutral-600" readonly value="{{ $item->product_code ?? '' }}">
                        @endif
                        <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][is_labor]" value="{{ $isLaborRow ? '1' : '0' }}">
                    </td>
                    <td style="min-width: 220px;" class="border border-neutral-200">
                        <input type="text" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][product_name]" class="form-control form-control-sm rounded-lg {{ $isLaborRow ? 'border-amber-300 focus:border-amber-500 focus:ring-amber-400 font-semibold text-amber-700' : 'border-neutral-300 focus:border-primary-500 focus:ring-primary-500' }} h-8 text-xs" placeholder="Tên sản phẩm" value="{{ $item->product_name ?? '' }}">
                    </td>
                    <td style="width: 100px; min-width: 100px;" class="border border-neutral-200">
                        <input type="text" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][thickness]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 h-8 text-xs text-center px-1" placeholder="Độ dày" value="{{ $item->thickness ?? '' }}">
                    </td>
                    @if($isRework)
                        <td style="width: 100px; min-width: 100px;" class="border border-neutral-200">
                            <input type="text" class="old-height-input form-control form-control-sm rounded-lg {{ empty($acrylicOrder->parent_id) ? '' : 'bg-neutral-100 border-neutral-200 cursor-not-allowed' }} text-center px-1 py-1 h-8 text-xs font-semibold text-neutral-600" {{ empty($acrylicOrder->parent_id) ? '' : 'readonly' }} value="{{ $oldHeight }}" oninput="updateOldSize(this)">
                        </td>
                        <td style="width: 100px; min-width: 100px;" class="border border-neutral-200">
                            <input type="text" class="old-width-input form-control form-control-sm rounded-lg {{ empty($acrylicOrder->parent_id) ? '' : 'bg-neutral-100 border-neutral-200 cursor-not-allowed' }} text-center px-1 py-1 h-8 text-xs font-semibold text-neutral-600" {{ empty($acrylicOrder->parent_id) ? '' : 'readonly' }} value="{{ $oldWidth }}" oninput="updateOldSize(this)">
                        </td>
                    @endif
                    <td style="width: 200px; min-width: 200px; " class="border border-neutral-200">
                        <input type="text" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][height]" class="form-control form-control-sm rounded-lg border-yellow-300 focus:border-yellow-500 focus:ring-yellow-500 bg-yellow-50/30 text-center px-1 py-1 h-8 text-xs" placeholder="Cao (vân)" value="{{ $item->height ?? '' }}" autocomplete="off" @if(!empty($itemFormulas['height'])) data-formula="{{ $itemFormulas['height'] }}" title="Công thức: {{ $itemFormulas['height'] }}" @endif>
                    </td>
                    <td style="width: 200px; min-width: 200px; " class="border border-neutral-200">
                        <input type="text" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][width]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 text-center px-1 py-1 h-8 text-xs" placeholder="Rộng" value="{{ $item->width ?? '' }}" autocomplete="off" @if(!empty($itemFormulas['width'])) data-formula="{{ $itemFormulas['width'] }}" title="Công thức: {{ $itemFormulas['width'] }}" @endif>
                    </td>
                    <td style="width: 70px; min-width: 70px; " class="border border-neutral-200">
                        <input type="text" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][quantity]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 text-center px-1 py-1 h-8 text-xs" placeholder="Số lượng" required value="{{ $item->quantity ?? 1 }}" autocomplete="off" @if(!empty($itemFormulas['quantity'])) data-formula="{{ $itemFormulas['quantity'] }}" title="Công thức: {{ $itemFormulas['quantity'] }}" @endif>
                    </td>
                    <td style="width: 100px; min-width: 100px; " class="border border-neutral-200">
                        <div class="w-full h-full" style="position: relative;">
                            <input type="text" 
                                   name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][bevel]" 
                                   class="product-bevel-input form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 text-center pr-6 pl-1 py-1 h-8 text-xs w-full" 
                                   placeholder="Vát" 
                                   value="{{ $item->bevel ?? '' }}"
                                   data-auto-sync="{{ (empty($item->bevel) || $item->bevel == 0) ? 'none' : (($item->bevel == $item->width) ? 'width' : (($item->bevel == $item->height) ? 'height' : 'none')) }}">
                            <div class="pointer-events-auto cursor-pointer" style="position: absolute; right: 4px; top: 0; bottom: 0; width: 24px; display: flex; align-items: center; justify-content: center; z-index: 4;" title="Chọn kiểu vát">
                                <iconify-icon icon="lucide:chevron-down" class="text-neutral-500 text-base pointer-events-none"></iconify-icon>
                                <select class="product-bevel-select absolute inset-0 opacity-0 cursor-pointer w-full h-full">
                                    <option value="">-- Không vát --&nbsp;&nbsp;</option>
                                    <option value="width">▪ Bám theo Rộng&nbsp;&nbsp;</option>
                                    <option value="height">▪ Bám theo Dài&nbsp;&nbsp;</option>
                                    <option value="custom">▪ Tự nhập tay&nbsp;&nbsp;</option>
                                </select>
                            </div>
                        </div>
                    </td>
                    <td style="width: 100px; min-width: 100px; " class="border border-neutral-200">
                        @php
                            $rowGrainVal = $item->grain_direction ?? '';
                            if ($hasGrainBoard) {
                                if ($rowGrainVal === '1' || $rowGrainVal === '0' || $rowGrainVal === '' || $rowGrainVal === null) {
                                    $rowGrainVal = $item->height ?: $rowGrainVal;
                                }
                            } else {
                                if ($rowGrainVal === '' || $rowGrainVal === null || $rowGrainVal === '1') {
                                    $rowGrainVal = '0';
                                }
                            }
                        @endphp
                        <input type="text" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][grain_direction]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 text-center px-1 py-1 h-8 text-xs" placeholder="Chiều vân" value="{{ $rowGrainVal }}">
                    </td>
                    <td style="width: 100px; min-width: 100px; " class="border border-neutral-200">
                        <input type="text" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][wing_area]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 text-center px-1 py-1 h-8 text-xs" placeholder="Cánh (m2)" value="{{ ((float)($item->wing_area ?? 0) > 0) ? $item->wing_area : '' }}" autocomplete="off" @if(!empty($itemFormulas['wing_area'])) data-formula="{{ $itemFormulas['wing_area'] }}" title="Công thức: {{ $itemFormulas['wing_area'] }}" data-manual="1" @endif>
                    </td>
                    <td style="width: 100px; min-width: 100px; " class="border border-neutral-200">
                        <input type="text" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][molding_length]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 text-center px-1 py-1 h-8 text-xs" placeholder="Phào (m)" value="{{ ((float)($item->molding_length ?? 0) > 0) ? $item->molding_length : '' }}" autocomplete="off" @if(!empty($itemFormulas['molding_length'])) data-formula="{{ $itemFormulas['molding_length'] }}" title="Công thức: {{ $itemFormulas['molding_length'] }}" data-manual="1" @endif>
                        <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][edge_bevel]" class="product-edge-bevel-input" value="{{ $item->edge_bevel ?? '' }}">
                    </td>
                    @php
                        $hasCncThisRow = !empty($item->vertical_grain_cnc) || (!empty($item->notes) && (stripos($item->notes, 'kính') !== false || stripos($item->notes, 'cnc') !== false));
                    @endphp
                    <td style="width: 130px; min-width: 130px; " class="border border-neutral-200">
                        <select name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][vertical_grain_cnc]" class="cnc-template-select form-select form-select-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 px-1 py-1 h-8 text-xs {{ !empty($item->vertical_grain_cnc) ? 'input-cnc-highlight' : '' }}" onchange="onCncTemplateChange(this)">
                            <option value="">-- CNC --</option>
                            @foreach($cncTemplates ?? [] as $cncTpl)
                            <option value="{{ $cncTpl->name }}" data-params='{{ json_encode($cncTpl) }}' {{ (($item->vertical_grain_cnc ?? '') === $cncTpl->name) ? 'selected' : '' }}>{{ $cncTpl->name }}</option>
                            @endforeach
                            @if(!empty($item->vertical_grain_cnc) && !($cncTemplates ?? collect())->where('name', $item->vertical_grain_cnc)->count())
                            <option value="{{ $item->vertical_grain_cnc }}" selected>{{ $item->vertical_grain_cnc }}</option>
                            @endif
                        </select>
                        {{-- Hidden parameter fields --}}
                        <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][offset_left]"   class="cnc-offset-left"   value="{{ $item->offset_left ?? '' }}">
                        <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][offset_right]"  class="cnc-offset-right"  value="{{ $item->offset_right ?? '' }}">
                        <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][offset_top]"    class="cnc-offset-top"    value="{{ $item->offset_top ?? '' }}">
                        <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][offset_bottom]" class="cnc-offset-bottom" value="{{ $item->offset_bottom ?? '' }}">
                        <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][mill_left]"     class="cnc-mill-left"     value="{{ $item->mill_left ?? '' }}">
                        <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][mill_right]"    class="cnc-mill-right"    value="{{ $item->mill_right ?? '' }}">
                        <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][mill_top]"      class="cnc-mill-top"      value="{{ $item->mill_top ?? '' }}">
                        <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][mill_bottom]"   class="cnc-mill-bottom"   value="{{ $item->mill_bottom ?? '' }}">
                        <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][mill_width]"    class="cnc-mill-width"    value="{{ $item->mill_width ?? '' }}">
                        <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][mill_depth]"    class="cnc-mill-depth"    value="{{ $item->mill_depth ?? '' }}">
                        <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][mill_left_2]"   class="cnc-mill-left-2"   value="{{ $item->mill_left_2 ?? '' }}">
                        <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][mill_right_2]"  class="cnc-mill-right-2"  value="{{ $item->mill_right_2 ?? '' }}">
                        <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][mill_top_2]"    class="cnc-mill-top-2"    value="{{ $item->mill_top_2 ?? '' }}">
                        <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][mill_bottom_2]" class="cnc-mill-bottom-2" value="{{ $item->mill_bottom_2 ?? '' }}">
                        <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][mill_width_2]"  class="cnc-mill-width-2"  value="{{ $item->mill_width_2 ?? '' }}">
                        <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][mill_depth_2]"  class="cnc-mill-depth-2"  value="{{ $item->mill_depth_2 ?? '' }}">
                    </td>
                    <td style="width: 110px; min-width: 110px; " class="border border-neutral-200">
                        <input type="text" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][unit_price]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 text-center px-1 py-1 h-8 text-xs" placeholder="Đơn giá" required value="{{ $item->unit_price ?? 0 }}" autocomplete="off" @if(!empty($itemFormulas['unit_price'])) data-formula="{{ $itemFormulas['unit_price'] }}" title="Công thức: {{ $itemFormulas['unit_price'] }}" @endif>
                    </td>
                    <td style="width: 120px; min-width: 120px; " class="border border-neutral-200">
                        @php
                            $itTotal = $item->total_price ?? 0;
                            if (is_string($itTotal)) {
                                $itTotal = str_replace(['.', ',', ' ', 'đ', '₫'], '', $itTotal);
                            }
                            $itTotal = is_numeric($itTotal) ? (float)$itTotal : 0;
                        @endphp
                        <input type="text" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][total_price]" class="form-control form-control-sm rounded-lg bg-neutral-50 border-neutral-200 cursor-not-allowed font-semibold text-neutral-700 text-center px-1 py-1 h-8 text-xs" placeholder="Thành tiền" value="{{ number_format($itTotal, 0, ',', '.') }}" data-exact-value="{{ $itTotal }}" readonly>
                    </td>
                    <td style="min-width: 160px;" class="border border-neutral-200">
                        <input type="text" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][notes]" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 h-8 text-xs {{ $hasCncThisRow ? 'input-cnc-highlight' : '' }}" placeholder="Ghi chú" value="{{ $item->notes ?? '' }}">
                    </td>
                    <td style="width: 130px; min-width: 130px; position: sticky; right: 0; z-index: 1; background-color: #fff; box-shadow: -2px 0 4px rgba(0,0,0,0.06);" class="order-action-col text-center align-middle border border-neutral-200">
                        <div class="flex items-center gap-1 justify-center flex-nowrap whitespace-nowrap">
                            <button type="button" onclick="addFakeThicknessRow(this)" class="text-neutral-400 hover:text-warning-500 transition-colors p-1" title="Tạo công giả dày">
                                <iconify-icon icon="lucide:layers" class="text-base"></iconify-icon>
                            </button>
                            <button type="button" onclick="insertAcrylicRow(this)" class="text-neutral-400 hover:text-success-500 transition-colors p-1" title="Chèn dòng mới ở dưới">
                                <iconify-icon icon="lucide:list-plus" class="text-base"></iconify-icon>
                            </button>
                            <button type="button" onclick="duplicateAcrylicRow(this)" class="text-neutral-400 hover:text-primary-500 transition-colors p-1" title="Nhân bản sản phẩm">
                                <iconify-icon icon="lucide:copy" class="text-base"></iconify-icon>
                            </button>
                            <button type="button" onclick="removeOrderItem(this)" class="text-neutral-400 hover:text-danger-500 transition-colors p-1" title="Xóa sản phẩm">
                                <iconify-icon icon="lucide:trash-2" class="text-base"></iconify-icon>
                            </button>
                        </div>
                        <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][id]" value="{{ $item->id ?? '' }}">
                        <input type="hidden" name="supplies[{{ $supplyIndex }}][items][{{ $itemIndex }}][old_size]" value="{{ $item->old_size ?? '' }}">
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        </div>
    </div>
    
    {{-- Nút thêm sản phẩm mới & thao tác hàng loạt --}}
    <div class="flex items-center gap-2 mt-4 flex-wrap">
        <button type="button" onclick="addOrderItem(this)" class="flex-1 min-w-[180px] py-2.5 border-2 border-dashed border-primary-300 hover:border-primary-500 rounded-xl bg-primary-50/50 hover:bg-primary-50 text-primary-600 font-semibold text-sm flex items-center justify-center gap-1.5 transition-all duration-200">
            <iconify-icon icon="lucide:plus" class="text-lg"></iconify-icon>
            <span>Thêm sản phẩm mới</span>
        </button>
        <button type="button" onclick="addAcrylicMultipleItems(this, 10)" class="px-3.5 py-2.5 border border-dashed border-emerald-300 hover:border-emerald-500 rounded-xl bg-emerald-50/60 hover:bg-emerald-100 text-emerald-700 font-semibold text-xs flex items-center justify-center gap-1.5 transition-all duration-200 shadow-sm" title="Thêm nhanh 10 dòng (Phím tắt: Alt + +)">
            <span class="px-1.5 py-0.5 rounded bg-emerald-600 text-white font-bold text-[10px]">+10</span>
            <span>Thêm 10 dòng</span>
            <span class="text-[10px] text-emerald-600/80 font-normal bg-emerald-100/80 px-1 py-0.5 rounded">Alt +</span>
        </button>
        <button type="button" onclick="removeAcrylicEmptyRows(this)" class="px-3.5 py-2.5 border border-dashed border-rose-300 hover:border-rose-500 rounded-xl bg-rose-50/60 hover:bg-rose-100 text-rose-700 font-semibold text-xs flex items-center justify-center gap-1.5 transition-all duration-200 shadow-sm" title="Xóa các dòng chưa nhập kích thước trong bảng này (Phím tắt: Alt + Del)">
            <iconify-icon icon="lucide:trash-2" class="text-base text-rose-600"></iconify-icon>
            <span>Xóa dòng trống</span>
            <span class="text-[10px] text-rose-600/80 font-normal bg-rose-100/80 px-1 py-0.5 rounded">Alt Del</span>
        </button>
    </div>
</div>
