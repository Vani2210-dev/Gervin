@extends('layout.layout')
@php
    $title    = 'Xuất hóa đơn V-Invoice';
    $subTitle = 'Tổng hợp đơn hàng & tính ngược VAT 10%';
@endphp

@section('content')

@php
    $allGroups = $groupsData['groups'] ?? [$prepareData];
    $unmatchedVouchers = $groupsData['unmatched_vouchers'] ?? collect();
    $isMultiCustomer = count($allGroups) > 1;
@endphp

<div class="grid grid-cols-12 gap-y-3">
    {{-- Header Bar --}}
    <div class="col-span-12">
        <div class="bg-white border border-neutral-200 rounded-xl px-4 py-3 shadow-sm flex flex-wrap items-center justify-between gap-2.5">
            <div class="flex items-center gap-2.5 min-w-0">
                <div class="w-9 h-9 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center text-xl shrink-0">
                    <iconify-icon icon="hugeicons:invoice-03"></iconify-icon>
                </div>
                <div class="min-w-0">
                    <h5 class="text-sm font-bold text-neutral-900 m-0 flex items-center gap-2 flex-wrap">
                        <span>Xuất Hóa đơn điện tử V-Invoice</span>
                        @if($isMultiCustomer)
                            <span id="multiTabProgressBadge" class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-indigo-100 text-indigo-700 border border-indigo-200">
                                0/{{ count($allGroups) }} khách đã lưu
                            </span>
                        @endif
                    </h5>
                    <p id="prepareHeaderSummary" class="text-[11px] text-neutral-500 m-0 mt-0.5 truncate">
                        {{ count($prepareData['order_summaries']) }} đơn (<strong>{{ collect($prepareData['order_summaries'])->pluck('order_code')->implode(', ') }}</strong>)
                        • Tổng đơn: <strong class="text-primary-700">{{ number_format($prepareData['orders_total_amount'], 0, ',', '.') }}₫</strong>
                        @if(($prepareData['vouchers_total'] ?? 0) > 0)
                            • {{ count($prepareData['voucher_ids'] ?? []) }} dòng tiền KT: <strong class="text-emerald-700">{{ number_format($prepareData['vouchers_total'], 0, ',', '.') }}₫</strong>
                        @endif
                    </p>
                </div>
            </div>
            <div class="flex items-center flex-wrap gap-1.5">
                @if($isMultiCustomer)
                <button type="button" id="btnSaveAllDrafts" onclick="saveAllPendingDrafts()"
                    class="btn btn-sm bg-sky-600 hover:bg-sky-700 text-white rounded-lg px-3 py-1.5 text-xs font-bold flex items-center gap-1 shadow-xs">
                    <iconify-icon icon="lucide:save-all" class="text-sm"></iconify-icon>
                    <span>Lưu nháp tất cả ({{ count($allGroups) }} khách)</span>
                </button>
                @endif
                <a href="{{ route('orders.index', array_filter(['invoice_mode' => 1, 'accounting_voucher_ids' => !empty($voucherIds) ? implode(',', $voucherIds) : null])) }}"
                    class="btn btn-sm bg-neutral-100 hover:bg-neutral-200 text-neutral-700 rounded-lg px-2.5 py-1.5 text-xs font-semibold flex items-center gap-1">
                    <iconify-icon icon="lucide:arrow-left" class="text-sm"></iconify-icon>
                    Chọn lại đơn
                </a>
                <button type="button" onclick="openModal('vinvoice-settings-modal')"
                    class="btn btn-sm bg-white border border-neutral-300 hover:bg-neutral-50 text-neutral-700 rounded-lg px-2.5 py-1.5 text-xs font-semibold flex items-center gap-1">
                    <iconify-icon icon="lucide:settings-2" class="text-sm text-indigo-600"></iconify-icon>
                    Cài đặt V-Invoice
                </button>
                <a href="{{ route('invoices.index') }}"
                    class="btn btn-sm bg-white border border-neutral-300 hover:bg-neutral-50 text-neutral-700 rounded-lg px-2.5 py-1.5 text-xs font-semibold flex items-center gap-1">
                    <iconify-icon icon="lucide:history" class="text-sm text-primary-600"></iconify-icon>
                    Lịch sử HĐ
                </a>
            </div>
        </div>
    </div>

    @if($unmatchedVouchers->isNotEmpty())
    <div class="col-span-12">
        <div class="bg-amber-50 border border-amber-200 rounded-xl px-4 py-2 text-xs text-amber-800 flex items-center gap-2">
            <iconify-icon icon="lucide:alert-triangle" class="text-base text-amber-600 shrink-0"></iconify-icon>
            <span>
                Lưu ý: Có <strong>{{ $unmatchedVouchers->count() }}</strong> chứng từ dòng tiền chưa có đơn hàng tương ứng được tích chọn
                (<strong>{{ $unmatchedVouchers->map(fn($v) => ($v->voucher_code ?: '#'.$v->id) . ' - ' . ($v->customer?->name ?: $v->object_name))->implode(', ') }}</strong>), nên chưa tự ghép vào tab khách hàng.
            </span>
        </div>
    </div>
    @endif

    @if($isMultiCustomer)
    {{-- Customer Tabs Switcher --}}
    <div class="col-span-12">
        <div class="bg-white border border-neutral-200 rounded-xl p-2 shadow-sm">
            <div id="customerTabsBar" class="flex flex-wrap items-center gap-1.5"></div>
        </div>
    </div>
    @endif

    {{-- Thanh Trước VAT (Tiền + %) | Tiền VAT | Sau VAT (Tiền + %) --}}
    <div class="col-span-12">
        <div class="bg-white border border-indigo-200 rounded-xl px-4 py-3 shadow-sm flex flex-wrap items-end justify-between gap-3">
            <div class="flex flex-wrap items-end gap-3">
                {{-- Cụm Trước VAT: Tiền + % (chia ngược lấy Trước VAT) --}}
                <div>
                    <label class="block text-[11px] font-bold text-blue-800 mb-1">Trước VAT</label>
                    <div class="flex items-center gap-1">
                        <input type="text" id="targetPreVatInput"
                            value="{{ number_format($prepareData['pre_vat_amount'], 0, ',', '.') }}"
                            style="height: 38px;"
                            class="form-control form-control-sm font-extrabold text-sm text-blue-700 border-blue-300 rounded-lg bg-blue-50/40 w-36 text-right"
                            oninput="onPreVatInputChanged()">
                        <div style="height: 38px;" class="flex items-center border border-blue-300 rounded-lg bg-blue-50/40 px-2">
                            <input type="number" id="preVatPercentInput" value="{{ (float) ($prepareData['pre_vat_percent'] ?? 0) }}" min="0" max="100" step="0.5"
                                class="w-12 bg-transparent border-0 text-right font-bold text-sm text-blue-800 focus:outline-none p-0 leading-none"
                                oninput="onPreVatPercentChanged()" title="% tính ngược ra Trước VAT">
                            <span class="text-xs font-bold text-blue-700 ml-0.5">%</span>
                        </div>
                    </div>
                </div>

                {{-- Tiền VAT --}}
                <div>
                    <label class="block text-[11px] font-bold text-amber-800 mb-1">Tiền VAT</label>
                    <input type="text" id="targetTaxAmountInput"
                        value="{{ number_format($prepareData['tax_amount'], 0, ',', '.') }}"
                        style="height: 38px;"
                        class="form-control form-control-sm font-extrabold text-sm text-amber-700 border-amber-300 rounded-lg bg-amber-50/40 w-32 text-right"
                        oninput="onTaxAmountInputChanged()">
                </div>

                {{-- Cụm Sau VAT: Tiền + % (cộng thêm lên Sau VAT) --}}
                <div>
                    <label class="block text-[11px] font-bold text-emerald-800 mb-1">Sau VAT</label>
                    <div class="flex items-center gap-1">
                        <input type="text" id="targetTotalWithVatInput"
                            value="{{ number_format($prepareData['target_with_vat'], 0, ',', '.') }}"
                            style="height: 38px;"
                            class="form-control form-control-sm font-extrabold text-sm text-emerald-700 border-emerald-400 rounded-lg bg-emerald-50/40 w-36 text-right"
                            oninput="onTargetTotalInputChanged()">
                        <div style="height: 38px;" class="flex items-center border border-emerald-400 rounded-lg bg-emerald-50/40 px-2">
                            <input type="number" id="afterVatPercentInput" value="{{ (float) ($prepareData['after_vat_percent'] ?? $prepareData['vat_percent']) }}" min="0" max="100" step="0.5"
                                class="w-12 bg-transparent border-0 text-right font-bold text-sm text-emerald-800 focus:outline-none p-0 leading-none"
                                oninput="onAfterVatPercentChanged()" title="% cộng thêm lên Sau VAT">
                            <span class="text-xs font-bold text-emerald-700 ml-0.5">%</span>
                        </div>
                        <button type="button" onclick="reallocateItemsToTarget()"
                            style="height: 38px;"
                            class="btn btn-sm bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg px-3 text-xs font-semibold whitespace-nowrap ml-0.5 flex items-center"
                            title="Cân lại số lượng & thành tiền các dòng cho khớp Trước VAT">
                            Phân bổ
                        </button>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <div class="flex items-center gap-1.5" id="quickTargetButtonsWrap">
                    <button type="button" id="btnQuickVoucherAmount" onclick="applyQuickTargetAmount(Number(this.dataset.amt || 0))"
                        data-amt="{{ (float) ($prepareData['vouchers_total'] ?? 0) }}"
                        class="{{ ($prepareData['vouchers_total'] ?? 0) > 0 ? '' : 'hidden' }} text-[11px] font-semibold px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 whitespace-nowrap">
                        Tiền về: {{ number_format($prepareData['vouchers_total'] ?? 0, 0, ',', '.') }}₫
                    </button>
                    <button type="button" id="btnQuickOrdersAmount" onclick="applyQuickTargetAmount(Number(this.dataset.amt || 0))"
                        data-amt="{{ (float) ($prepareData['orders_total_amount'] ?? 0) }}"
                        class="text-[11px] font-semibold px-2.5 py-1 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-800 border border-blue-200 whitespace-nowrap">
                        Tổng đơn: {{ number_format($prepareData['orders_total_amount'] ?? 0, 0, ',', '.') }}₫
                    </button>
                </div>
                <span id="summaryDeltaBadge" class="text-[11px] text-emerald-600 font-semibold whitespace-nowrap">Khớp số liệu</span>
            </div>
        </div>
    </div>

    {{-- Khối Trên: Hồ sơ V-Invoice & Thông tin Người mua --}}
    <div class="col-span-12">
        <div class="bg-white border border-neutral-200 rounded-xl p-4 shadow-sm space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-neutral-100 pb-2">
                <h6 class="text-xs font-bold uppercase tracking-wide text-neutral-800 m-0 flex items-center gap-1.5">
                    <iconify-icon icon="lucide:file-badge" class="text-base text-indigo-600"></iconify-icon>
                    Hồ sơ V-Invoice &amp; Thông tin người mua
                </h6>
                <div class="inline-flex rounded-lg border border-neutral-200 p-0.5 bg-neutral-100">
                    @php $defMode = trim((string) ($prepareData['buyer_defaults']['buyerTaxCode'] ?? '')) !== '' ? 'tpt' : 'mpt'; @endphp
                    <button type="button" id="btnModeTpt" onclick="switchInvoiceMode('tpt')"
                        class="px-2.5 py-0.5 rounded-md text-xs font-bold transition {{ $defMode === 'tpt' ? 'bg-blue-600 text-white shadow-xs' : 'text-neutral-600' }}">
                        TPT (Thường)
                    </button>
                    <button type="button" id="btnModeMpt" onclick="switchInvoiceMode('mpt')"
                        class="px-2.5 py-0.5 rounded-md text-xs font-bold transition {{ $defMode === 'mpt' ? 'bg-purple-600 text-white shadow-xs' : 'text-neutral-600' }}">
                        MPT (Tính tiền)
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5 items-end">
                <div class="lg:col-span-1">
                    <label class="block text-[11px] font-semibold text-neutral-600 mb-1">Loại HĐ</label>
                    <input type="text" id="inv_invoice_type" class="form-control form-control-sm rounded-lg border-neutral-300 text-xs"
                        value="{{ $defMode === 'mpt' ? ($vinvoiceConfig['mpt_invoice_type'] ?? '1') : ($vinvoiceConfig['tpt_invoice_type'] ?? '1') }}">
                </div>
                <div class="lg:col-span-1">
                    <label class="block text-[11px] font-semibold text-neutral-600 mb-1">Mã mẫu</label>
                    <input type="text" id="inv_template_code" class="form-control form-control-sm rounded-lg border-neutral-300 font-mono text-xs"
                        value="{{ $defMode === 'mpt' ? ($vinvoiceConfig['mpt_template_code'] ?? '') : ($vinvoiceConfig['tpt_template_code'] ?? '') }}">
                </div>
                <div class="lg:col-span-2">
                    <label class="block text-[11px] font-semibold text-neutral-600 mb-1">Ký hiệu</label>
                    <input type="text" id="inv_invoice_series" class="form-control form-control-sm rounded-lg border-neutral-300 font-mono text-xs"
                        value="{{ $defMode === 'mpt' ? ($vinvoiceConfig['mpt_invoice_series'] ?? '') : ($vinvoiceConfig['tpt_invoice_series'] ?? '') }}">
                </div>
                <div class="lg:col-span-3">
                    <label class="block text-[11px] font-semibold text-neutral-700 mb-1">Khách hàng liên kết (Gervin)</label>
                    <select id="inv_customer_id" class="form-select form-select-sm rounded-lg border-neutral-300 text-xs" onchange="fillBuyerFromCustomer(this)">
                        <option value="">-- Khách lẻ / Tự nhập --</option>
                        @foreach($customers as $c)
                            @php
                                $cWardProv = implode(', ', array_values(array_filter([trim((string) ($c->ward ?? '')), trim((string) ($c->province ?? ''))])));
                            @endphp
                            <option value="{{ $c->id }}"
                                data-ward-province="{{ $cWardProv }}"
                                data-tax-code="{{ $c->tax_code ?? '' }}"
                                data-tax-company="{{ $c->tax_company_name ?? '' }}"
                                data-tax-address="{{ $c->tax_address ?? '' }}"
                                data-tax-email="{{ $c->tax_email ?? '' }}"
                                {{ (int)($prepareData['buyer_defaults']['customer_id'] ?? 0) === (int)$c->id ? 'selected' : '' }}>
                                {{ $c->customer_code ? "[{$c->customer_code}] " : '' }}{{ $c->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="lg:col-span-2">
                    <div class="flex items-center justify-between gap-1 mb-1">
                        <label class="text-[11px] font-semibold text-neutral-700 m-0">MST người mua</label>
                        <span id="taxLookupStatus" class="text-[10px] font-medium truncate"></span>
                    </div>
                    <div class="flex items-center gap-1">
                        <input type="text" id="inv_buyer_tax_code" value="{{ $prepareData['buyer_defaults']['buyerTaxCode'] ?? '' }}" placeholder="Để trống nếu khách lẻ"
                            oninput="onBuyerTaxCodeInput()"
                            onkeydown="if(event.key==='Enter'){event.preventDefault();lookupBuyerTaxCode(true);}"
                            class="form-control form-control-sm rounded-lg border-neutral-300 text-xs font-mono">
                        <button type="button" id="btnSaveCustomerTax" onclick="saveTaxInfoToCustomer(true)"
                            class="btn btn-sm bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 rounded-lg px-2 py-1 text-[11px] font-semibold shrink-0"
                            title="Lưu thông tin thuế (MST, Tên công ty, Địa chỉ, Email) vào hồ sơ khách hàng">
                            Lưu
                        </button>
                    </div>
                </div>
                <div class="lg:col-span-3">
                    <label class="block text-[11px] font-semibold text-neutral-700 mb-1">Tên người mua</label>
                    <input type="text" id="inv_buyer_name" value="{{ $prepareData['buyer_defaults']['buyerName'] ?? '' }}"
                        class="form-control form-control-sm rounded-lg border-neutral-300 text-xs">
                </div>

                <div class="lg:col-span-4">
                    <label class="block text-[11px] font-semibold text-neutral-700 mb-1">Tên đơn vị (Công ty)</label>
                    <input type="text" id="inv_buyer_legal_name" value="{{ $prepareData['buyer_defaults']['buyerLegalName'] ?? '' }}" placeholder="Tên công ty trên hóa đơn VAT"
                        class="form-control form-control-sm rounded-lg border-neutral-300 text-xs">
                </div>
                <div class="lg:col-span-4">
                    <label class="block text-[11px] font-semibold text-neutral-700 mb-1">Địa chỉ người mua</label>
                    <input type="text" id="inv_buyer_address" value="{{ $prepareData['buyer_defaults']['buyerAddressLine'] ?? '' }}"
                        class="form-control form-control-sm rounded-lg border-neutral-300 text-xs">
                </div>
                <div class="lg:col-span-2">
                    <label class="block text-[11px] font-semibold text-neutral-700 mb-1">Email nhận HĐ</label>
                    <input type="email" id="inv_buyer_email" value="{{ $prepareData['buyer_defaults']['buyerEmail'] ?? '' }}" placeholder="email@khachhang.vn"
                        class="form-control form-control-sm rounded-lg border-neutral-300 text-xs">
                </div>
                <div class="lg:col-span-2">
                    <label class="block text-[11px] font-semibold text-neutral-700 mb-1">Số ĐT / CCCD</label>
                    <input type="text" id="inv_buyer_phone" value="{{ $prepareData['buyer_defaults']['buyerPhoneNumber'] ?? '' }}"
                        class="form-control form-control-sm rounded-lg border-neutral-300 text-xs">
                </div>

                <div class="lg:col-span-2">
                    <label class="block text-[11px] font-semibold text-neutral-700 mb-1">Hình thức TT</label>
                    <select id="inv_payment_method" class="form-select form-select-sm rounded-lg border-neutral-300 text-xs">
                        <option value="TM/CK" selected>TM/CK</option>
                        <option value="CK">Chuyển khoản (CK)</option>
                        <option value="TM">Tiền mặt (TM)</option>
                    </select>
                </div>
                <div class="lg:col-span-2 pb-1.5">
                    <label class="inline-flex items-center gap-2 cursor-pointer text-xs font-semibold text-neutral-700 m-0">
                        <input type="checkbox" id="inv_payment_status" checked class="form-check-input rounded border-neutral-300 text-indigo-600">
                        <span>Đã thanh toán</span>
                    </label>
                </div>
                <div class="lg:col-span-8">
                    <label class="block text-[11px] font-semibold text-neutral-700 mb-1">Ghi chú hóa đơn</label>
                    <input type="text" id="inv_note" placeholder="VD: Theo đơn hàng {{ collect($prepareData['order_summaries'])->pluck('order_code')->implode(', ') }}"
                        class="form-control form-control-sm rounded-lg border-neutral-300 text-xs">
                </div>
            </div>
        </div>
    </div>

    {{-- Khối Dưới: Bảng Chi tiết hàng hóa / dịch vụ tổng hợp --}}
    <div class="col-span-12">
        <div class="bg-white border border-neutral-200 rounded-xl shadow-sm overflow-hidden flex flex-col">
            <div class="px-5 py-4 border-b border-neutral-200 flex flex-wrap items-center justify-between gap-2 bg-neutral-50/70">
                <div>
                    <h6 class="text-sm font-bold text-neutral-800 m-0">Chi tiết các dòng có tiền trên hóa đơn</h6>
                    <p id="itemTableSummaryNote" class="text-[11px] text-neutral-500 m-0">
                        Đã tự gộp từ <strong>{{ $prepareData['unmerged_items_count'] ?? count($prepareData['calibrated_items']) }}</strong> dòng gốc thành <strong>{{ count($prepareData['calibrated_items']) }}</strong> dòng theo màu &amp; dịch vụ
                        • Tổng gốc: <strong>{{ number_format($prepareData['raw_items_total'], 0, ',', '.') }}₫</strong>
                        • Bỏ qua dòng 0₫
                    </p>
                </div>
                <div class="flex items-center flex-wrap gap-1.5">
                    <a href="{{ route('invoices.tax-products.index') }}" target="_blank"
                        class="btn btn-sm bg-indigo-50 border border-indigo-200 hover:bg-indigo-100 text-indigo-700 rounded-lg px-2.5 py-1.5 text-xs font-semibold flex items-center gap-1"
                        title="Quản lý danh mục Mã & Tên hàng hóa thuế">
                        <iconify-icon icon="lucide:boxes" class="text-sm text-indigo-600"></iconify-icon>
                        <span>Hàng hóa thuế</span>
                    </a>
                    <button type="button" onclick="mergeDuplicateInvoiceItems()"
                        class="btn btn-sm bg-white border border-neutral-300 hover:bg-neutral-100 text-neutral-700 rounded-lg px-2.5 py-1.5 text-xs font-semibold flex items-center gap-1"
                        title="Gộp các dòng có cùng Tên & ĐVT">
                        <iconify-icon icon="lucide:merge" class="text-sm text-amber-600"></iconify-icon>
                        <span>Gộp trùng tên</span>
                    </button>
                    <button type="button" onclick="collapseToSingleSummaryRow()"
                        class="btn btn-sm bg-white border border-neutral-300 hover:bg-neutral-100 text-neutral-700 rounded-lg px-2.5 py-1.5 text-xs font-semibold flex items-center gap-1"
                        title="Gom tất cả thành 1 dòng hóa đơn duy nhất">
                        <iconify-icon icon="lucide:layers" class="text-sm text-indigo-600"></iconify-icon>
                        <span>Gộp 1 dòng tổng</span>
                    </button>
                    <button type="button" onclick="addInvoiceItemRow()"
                        class="btn btn-sm bg-primary-600 hover:bg-primary-700 text-white rounded-lg px-2.5 py-1.5 text-xs font-semibold flex items-center gap-1">
                        <iconify-icon icon="lucide:plus" class="text-sm"></iconify-icon>
                        <span>Thêm dòng</span>
                    </button>
                </div>
            </div>

            <div class="overflow-x-auto flex-1 p-1">
                <table class="table bordered-table sm-table mb-0 min-w-[820px]">
                    <thead>
                        <tr class="bg-neutral-50 text-xs">
                            <th class="text-center" style="width: 40px;">STT</th>
                            <th style="width: 112px;">Mã</th>
                            <th>Tên hàng hóa / dịch vụ</th>
                            <th style="width: 72px;">Đơn nguồn</th>
                            <th style="width: 68px;">ĐVT</th>
                            <th class="text-right" style="width: 76px;">SL</th>
                            <th class="text-right" style="width: 112px;">Đơn giá</th>
                            <th class="text-right" style="width: 122px;">Trước VAT</th>
                            <th class="text-right" style="width: 102px;">Thuế VAT</th>
                            <th class="text-right" style="width: 122px;">Sau VAT</th>
                            <th class="text-center" style="width: 92px;"></th>
                        </tr>
                    </thead>
                    <tbody id="invoiceItemsBody"></tbody>
                    <tfoot>
                        <tr class="bg-neutral-50 font-bold text-xs">
                            <td colspan="7" class="text-right px-3 py-2.5 text-neutral-700 uppercase">Tổng cộng dòng hàng trên hóa đơn:</td>
                            <td id="footPreVatTotal" class="text-right px-2 py-2.5 text-blue-700 font-extrabold whitespace-nowrap">0₫</td>
                            <td id="footTaxTotal" class="text-right px-2 py-2.5 text-amber-700 font-extrabold whitespace-nowrap">0₫</td>
                            <td id="footWithVatTotal" class="text-right px-2 py-2.5 text-emerald-700 font-extrabold whitespace-nowrap">0₫</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            {{-- Footer Action Buttons --}}
            <div class="px-5 py-4 border-t border-neutral-200 bg-neutral-50 flex flex-wrap items-center justify-between gap-3">
                <div id="vinvoiceActionStatus" class="text-xs text-neutral-500">
                    Sẵn sàng gửi Viettel V-Invoice (MST: <strong class="font-mono text-neutral-700">{{ $vinvoiceConfig['supplier_tax_code'] ?? '—' }}</strong>)
                </div>
                <div class="flex items-center flex-wrap gap-2">
                    <button type="button" id="btnPreviewVinvoice" onclick="submitVinvoiceAction('preview')"
                        class="btn btn-sm bg-amber-500 hover:bg-amber-600 text-white rounded-xl px-4 py-2.5 text-xs font-bold flex items-center gap-1.5 shadow-sm">
                        <iconify-icon icon="lucide:eye" class="text-base"></iconify-icon>
                        <span>Xem trước PDF nháp</span>
                    </button>
                    <button type="button" id="btnSaveDraftVinvoice" onclick="submitVinvoiceAction('draft')"
                        class="btn btn-sm bg-sky-600 hover:bg-sky-700 text-white rounded-xl px-4 py-2.5 text-xs font-bold flex items-center gap-1.5 shadow-sm">
                        <iconify-icon icon="lucide:save" class="text-base"></iconify-icon>
                        <span>Lưu nháp V-Invoice</span>
                    </button>
                    <button type="button" id="btnIssueVinvoice" onclick="submitVinvoiceAction('issue')"
                        class="btn btn-sm bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl px-5 py-2.5 text-xs font-extrabold flex items-center gap-1.5 shadow-md">
                        <iconify-icon icon="hugeicons:invoice-03" class="text-base"></iconify-icon>
                        <span>Phát hành Hóa đơn chính thức</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Modal Xem trước PDF V-Invoice --}}
<x-modal id="vinvoice-pdf-preview-modal" maxWidth="5xl">
    <div class="flex flex-col h-[86vh] overflow-hidden rounded-xl bg-white">
        <div class="flex items-center justify-between px-5 py-3.5 border-b border-neutral-200 bg-neutral-50">
            <div class="flex items-center gap-2">
                <iconify-icon icon="lucide:file-text" class="text-xl text-amber-600"></iconify-icon>
                <h6 class="text-sm font-bold text-neutral-800 m-0">Xem trước bản thể hiện PDF (Viettel V-Invoice)</h6>
            </div>
            <div class="flex items-center gap-2">
                <a id="vinvoicePreviewDownloadBtn" href="#" download="vinvoice_preview.pdf"
                    class="btn btn-sm bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-3 py-1.5 text-xs font-semibold flex items-center gap-1">
                    <iconify-icon icon="lucide:download" class="text-sm"></iconify-icon>
                    <span>Tải PDF</span>
                </a>
                <button type="button" onclick="closeVinvoicePreviewModal()" class="btn btn-sm bg-neutral-200 hover:bg-neutral-300 text-neutral-800 rounded-lg px-3 py-1.5 text-xs font-semibold">
                    Đóng
                </button>
            </div>
        </div>
        <iframe id="vinvoicePreviewFrame" src="about:blank" class="w-full flex-1 border-0 bg-neutral-100"></iframe>
    </div>
</x-modal>

@include('invoices._settings_modal', ['vinvoiceConfig' => $vinvoiceConfig])

<script>
    const INVOICE_PROFILES = {
        tpt: {
            invoiceType: @json($vinvoiceConfig['tpt_invoice_type'] ?? '1'),
            templateCode: @json($vinvoiceConfig['tpt_template_code'] ?? ''),
            invoiceSeries: @json($vinvoiceConfig['tpt_invoice_series'] ?? ''),
        },
        mpt: {
            invoiceType: @json($vinvoiceConfig['mpt_invoice_type'] ?? '1'),
            templateCode: @json($vinvoiceConfig['mpt_template_code'] ?? ''),
            invoiceSeries: @json($vinvoiceConfig['mpt_invoice_series'] ?? ''),
        },
    };
    let currentInvoiceMode = @json(trim((string) ($prepareData['buyer_defaults']['buyerTaxCode'] ?? '')) !== '' ? 'tpt' : 'mpt');
    let currentTransactionUuid = '';

    const TAX_PRODUCTS_MAP = @json($taxProductsMap ?? []);
    const SAVE_TAX_PRODUCT_URL = '{{ route("invoices.tax-products.upsert") }}';

    function normalizeTaxProductCode(code) {
        return String(code || '').replace(/\s+/g, '').trim().toUpperCase();
    }

    const invoiceGroups = @json($allGroups).map((grp, idx) => {
        const grpTaxCode = String(grp.buyer_defaults?.buyerTaxCode || '').trim();
        const grpMode = grpTaxCode !== '' ? 'tpt' : 'mpt';
        const grpProf = INVOICE_PROFILES[grpMode] || INVOICE_PROFILES.tpt;
        return {
            group_index: idx,
            group_key: grp.group_key || ('g_' + idx),
            customer_id: grp.customer_id || '',
            customer_code: grp.customer_code || '',
            customer_name: grp.customer_name || ('Khách ' + (idx + 1)),
            customer_label: grp.customer_label || grp.customer_name || ('Khách ' + (idx + 1)),
            order_ids: grp.order_ids || [],
            voucher_ids: grp.voucher_ids || [],
            order_summaries: grp.order_summaries || [],
            order_codes: (grp.order_summaries || []).map(o => o.order_code),
            orders_total_amount: Math.round(Number(grp.orders_total_amount || 0)),
            raw_items_total: Math.round(Number(grp.raw_items_total || 0)),
            unmerged_items_count: Number(grp.unmerged_items_count || 0),
            vouchers_total: Math.round(Number(grp.vouchers_total || 0)),
            target_total_with_tax: Math.round(Number(grp.target_with_vat || 0)),
            target_pre_vat: Math.round(Number(grp.pre_vat_amount || 0)),
            target_tax_amount: Math.round(Number(grp.tax_amount || 0)),
            vat_percent: Number(grp.vat_percent ?? 10),
            calc_mode: grp.calc_mode || (Number(grp.vouchers_total || 0) > 0 ? 'reverse' : 'forward'),
            pre_vat_percent: Number(grp.pre_vat_percent ?? (Number(grp.vouchers_total || 0) > 0 ? (grp.vat_percent ?? 10) : 0)),
            after_vat_percent: Number(grp.after_vat_percent ?? (Number(grp.vouchers_total || 0) > 0 ? 0 : (grp.vat_percent ?? 10))),
            mode: grpMode,
            invoice_type: grpProf.invoiceType || '1',
            template_code: grpProf.templateCode || '',
            invoice_series: grpProf.invoiceSeries || '',
            buyer_name: grp.buyer_defaults?.buyerName || '',
            initial_buyer_name: grp.buyer_defaults?.buyerName || '',
            buyer_legal_name: grp.buyer_defaults?.buyerLegalName || '',
            buyer_tax_code: grpTaxCode,
            buyer_address: grp.buyer_defaults?.buyerAddressLine || '',
            buyer_email: grp.buyer_defaults?.buyerEmail || '',
            buyer_phone: grp.buyer_defaults?.buyerPhoneNumber || '',
            payment_method: 'TM/CK',
            payment_status: true,
            invoice_note: '',
            transaction_uuid: '',
            invoice_id: null,
            invoice_no: '',
            save_status: 'pending', // pending | draft | issued | failed
            error_message: '',
            items: (grp.calibrated_items || []).map(row => ({
                itemCode: row.itemCode || 'SP',
                itemName: row.itemName || '',
                tax_product_matched: Boolean(row.tax_product_matched),
                tax_product_dirty: false,
                order_code: row.order_code || '',
                unitName: row.unitName || 'Lô',
                quantity: Math.max(0.0001, Math.round(Number(row.quantity || 1) * 10000) / 10000),
                unitPrice: Math.round(Number(row.unitPrice || 0) * 100) / 100,
                orig_unit_price: Math.round(Number(row.orig_unit_price || row.unitPrice || 0)),
                amount: Math.round(Number(row.amount || 0)),
                raw_amount: Math.round(Number(row.raw_amount || row.amount || 0)),
            })),
        };
    });

    let activeGroupIdx = 0;
    let SOURCE_ORDER_IDS = invoiceGroups[0]?.order_ids || [];
    let SOURCE_ORDER_CODES = invoiceGroups[0]?.order_codes || [];
    let SOURCE_VOUCHER_IDS = invoiceGroups[0]?.voucher_ids || [];
    let invoiceItems = invoiceGroups[0]?.items || [];

    function fmtVnd(n) {
        return Math.round(Number(n || 0)).toLocaleString('vi-VN') + '₫';
    }

    function parseNum(v) {
        if (typeof v === 'number') return isFinite(v) ? v : 0;
        const cleaned = String(v || '').replace(/[^\d.-]/g, '');
        const num = parseFloat(cleaned);
        return isFinite(num) ? num : 0;
    }

    function parseIntMoney(v) {
        const cleaned = String(v || '').replace(/[^\d]/g, '');
        return cleaned ? parseInt(cleaned, 10) : 0;
    }

    function getTargetWithVat() {
        return parseIntMoney(document.getElementById('targetTotalWithVatInput')?.value || '0');
    }

    function getTargetPreVat() {
        return parseIntMoney(document.getElementById('targetPreVatInput')?.value || '0');
    }

    function getTargetTaxAmount() {
        return parseIntMoney(document.getElementById('targetTaxAmountInput')?.value || '0');
    }

    function getPreVatPct() {
        const val = parseFloat(document.getElementById('preVatPercentInput')?.value ?? '0');
        return isFinite(val) ? Math.max(0, Math.min(100, val)) : 0;
    }

    function getAfterVatPct() {
        const val = parseFloat(document.getElementById('afterVatPercentInput')?.value ?? '10');
        return isFinite(val) ? Math.max(0, Math.min(100, val)) : 0;
    }

    function getVatRate() {
        const pre = getPreVatPct();
        return pre > 0 ? pre : getAfterVatPct();
    }

    function computeReverseVat(withVat, vatPct) {
        withVat = Math.round(withVat);
        if (vatPct <= 0) return { withVat, preVat: withVat, tax: 0 };
        const preVat = Math.round(withVat / (1 + vatPct / 100));
        const tax = withVat - preVat;
        return { withVat, preVat, tax };
    }

    function getActiveTargetSummary() {
        return {
            withVat: getTargetWithVat(),
            preVat: getTargetPreVat(),
            tax: getTargetTaxAmount(),
        };
    }

    function updateSummaryBanner() {
        const targetWithVat = getTargetWithVat();
        const targetPreVat = getTargetPreVat();
        const vatPct = getVatRate();

        const rev = getActiveTargetSummary();
        const itemsPre = invoiceItems.reduce((s, r) => s + Math.round(r.amount || 0), 0);
        const itemsTax = computeItemsTaxes(vatPct, rev).reduce((s, t) => s + t, 0);
        const itemsWith = itemsPre + itemsTax;

        document.getElementById('footPreVatTotal').textContent = fmtVnd(itemsPre);
        document.getElementById('footTaxTotal').textContent = fmtVnd(itemsTax);
        document.getElementById('footWithVatTotal').textContent = fmtVnd(itemsWith);

        const deltaPre = itemsPre - targetPreVat;
        const deltaWith = itemsWith - targetWithVat;
        const deltaEl = document.getElementById('summaryDeltaBadge');
        if (deltaPre === 0 && deltaWith === 0) {
            deltaEl.textContent = 'Khớp chính xác';
            deltaEl.className = 'text-[11px] text-emerald-600 font-semibold whitespace-nowrap';
        } else {
            const diffShow = deltaWith !== 0 ? deltaWith : deltaPre;
            deltaEl.textContent = `Lệch dòng: ${diffShow > 0 ? '+' : ''}${fmtVnd(diffShow)} (bấm Phân bổ)`;
            deltaEl.className = 'text-[11px] text-amber-600 font-bold whitespace-nowrap';
        }
    }

    function computeItemsTaxes(vatPct, rev) {
        if (invoiceItems.length === 0) {
            return [];
        }
        const targetTax = Math.round(Number(rev?.tax ?? 0));
        if (vatPct <= 0 && targetTax <= 0) {
            return invoiceItems.map(() => 0);
        }
        const taxes = invoiceItems.map(r => (vatPct > 0 ? Math.round((r.amount || 0) * vatPct / 100) : 0));
        const itemsPre = invoiceItems.reduce((s, r) => s + Math.round(r.amount || 0), 0);
        if (Math.abs(itemsPre - Number(rev?.preVat ?? itemsPre)) <= 5) {
            const taxSum = taxes.reduce((s, t) => s + t, 0);
            const diff = targetTax - taxSum;
            if (diff !== 0) {
                let maxIdx = 0;
                invoiceItems.forEach((r, i) => {
                    if ((r.amount || 0) > (invoiceItems[maxIdx].amount || 0)) maxIdx = i;
                });
                if ((taxes[maxIdx] + diff) >= 0) {
                    taxes[maxIdx] += diff;
                }
            }
        }
        return taxes;
    }

    function renderInvoiceItems() {
        const tbody = document.getElementById('invoiceItemsBody');
        const vatPct = getVatRate();
        const rev = getActiveTargetSummary();
        const taxes = computeItemsTaxes(vatPct, rev);

        if (invoiceItems.length === 0) {
            tbody.innerHTML = '<tr><td colspan="11" class="text-center py-8 text-xs text-neutral-400">Chưa có dòng hàng nào. Bấm "+ Thêm dòng" để nhập nội dung hóa đơn.</td></tr>';
            updateSummaryBanner();
            return;
        }

        tbody.innerHTML = invoiceItems.map((row, idx) => {
            const taxAmt = taxes[idx] || 0;
            const withVat = Math.round(row.amount || 0) + taxAmt;
            const isMatched = !!row.tax_product_matched && !row.tax_product_dirty;
            const saveBtnCls = isMatched
                ? 'px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100 whitespace-nowrap'
                : 'px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-300 hover:bg-amber-100 whitespace-nowrap';
            const saveBtnLabel = isMatched ? '✓ Thuế' : 'Lưu SP';
            const saveBtnTitle = isMatched
                ? 'Đã khớp tên hàng hóa thuế (bấm để cập nhật lại nếu vừa sửa)'
                : 'Lưu Mã & Tên hàng hóa này thành hàng hóa thuế mới';
            return `
            <tr>
                <td class="text-center text-xs text-neutral-500">${idx + 1}</td>
                <td>
                    <input type="text" value="${escapeHtml(row.itemCode)}" onchange="onItemCodeChange(${idx}, this.value)"
                        class="form-control form-control-sm text-xs rounded border-neutral-200 font-mono px-1.5 py-1">
                </td>
                <td>
                    <input type="text" value="${escapeHtml(row.itemName)}" oninput="onItemNameInput(${idx}, this.value)"
                        class="form-control form-control-sm text-xs rounded ${isMatched ? 'border-emerald-300 bg-emerald-50/20' : 'border-neutral-200'} font-medium px-2 py-1">
                </td>
                <td class="text-xs text-neutral-500">
                    <div class="max-w-[120px] truncate" title="${escapeHtml(row.order_code || '')}">${escapeHtml(row.order_code || '—')}</div>
                </td>
                <td>
                    <input type="text" value="${escapeHtml(row.unitName)}" onchange="invoiceItems[${idx}].unitName = this.value"
                        class="form-control form-control-sm text-xs rounded border-neutral-200 text-center px-1 py-1">
                </td>
                <td>
                    <input type="number" step="any" min="0.0001" value="${Math.round(Number(row.quantity || 0) * 10000) / 10000}"
                        onchange="onItemQtyOrPriceChange(${idx}, this.value, null)"
                        class="form-control form-control-sm text-xs rounded border-neutral-200 text-right px-1.5 py-1">
                </td>
                <td>
                    <input type="number" step="0.01" min="0" value="${row.unitPrice}"
                        onchange="onItemQtyOrPriceChange(${idx}, null, this.value)"
                        class="form-control form-control-sm text-xs rounded border-neutral-200 text-right px-1.5 py-1">
                </td>
                <td>
                    <input type="number" step="1" min="0" value="${Math.round(row.amount || 0)}"
                        onchange="onItemAmountChange(${idx}, this.value)"
                        class="form-control form-control-sm text-xs rounded border-blue-200 bg-blue-50/40 font-bold text-blue-700 text-right px-1.5 py-1">
                </td>
                <td class="text-right text-xs font-semibold text-amber-700 whitespace-nowrap">${fmtVnd(taxAmt)}</td>
                <td class="text-right text-xs font-bold text-emerald-700 whitespace-nowrap">${fmtVnd(withVat)}</td>
                <td class="text-center whitespace-nowrap">
                    <div class="inline-flex items-center gap-1">
                        <button type="button" onclick="saveTaxProductFromRow(${idx})" class="${saveBtnCls}" title="${saveBtnTitle}">
                            ${saveBtnLabel}
                        </button>
                        <button type="button" onclick="removeInvoiceItemRow(${idx})" class="text-danger-600 hover:text-danger-800 p-1" title="Xóa dòng">
                            <iconify-icon icon="lucide:trash-2" class="text-sm"></iconify-icon>
                        </button>
                    </div>
                </td>
            </tr>`;
        }).join('');

        updateSummaryBanner();
    }

    function onItemCodeChange(idx, newCode) {
        const row = invoiceItems[idx];
        if (!row) return;
        const rawCode = String(newCode || '').trim();
        row.itemCode = rawCode;
        const norm = normalizeTaxProductCode(rawCode);
        if (norm && TAX_PRODUCTS_MAP[norm]) {
            row.itemCode = TAX_PRODUCTS_MAP[norm].code;
            row.itemName = TAX_PRODUCTS_MAP[norm].name;
            row.tax_product_matched = true;
            row.tax_product_dirty = false;
            renderInvoiceItems();
        } else {
            row.tax_product_matched = false;
            row.tax_product_dirty = true;
            renderInvoiceItems();
        }
    }

    function onItemNameInput(idx, newName) {
        const row = invoiceItems[idx];
        if (!row) return;
        row.itemName = newName;
        row.tax_product_dirty = true;
    }

    async function saveTaxProductFromRow(idx) {
        const row = invoiceItems[idx];
        if (!row) return;
        const code = String(row.itemCode || '').trim();
        const name = String(row.itemName || '').trim();
        if (!code || !name) {
            alert('Cần nhập đủ Mã hàng hóa và Tên hàng hóa trước khi lưu vào danh mục Hàng hóa thuế.');
            return;
        }
        try {
            const resp = await fetch(SAVE_TAX_PRODUCT_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                },
                body: JSON.stringify({
                    code,
                    name,
                    nature: 'Hàng hóa',
                    unit_name: String(row.unitName || '').trim(),
                }),
            });
            const json = await resp.json();
            if (!json.ok || !json.product) {
                alert(json.message || 'Không thể lưu hàng hóa thuế.');
                return;
            }
            const p = json.product;
            TAX_PRODUCTS_MAP[p.normalized_code] = p;
            row.itemCode = p.code;
            row.itemName = p.name;
            row.tax_product_matched = true;
            row.tax_product_dirty = false;
            persistActiveTabState();
            renderInvoiceItems();
        } catch (err) {
            alert('Lỗi kết nối khi lưu hàng hóa thuế.');
        }
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function onItemQtyOrPriceChange(idx, newQty, newPrice) {
        const row = invoiceItems[idx];
        if (!row) return;
        if (newQty !== null) row.quantity = Math.max(0.01, Math.round(parseNum(newQty) * 100) / 100);
        if (newPrice !== null) {
            row.unitPrice = Math.max(0, Math.round(parseNum(newPrice) * 100) / 100);
            row.orig_unit_price = Math.round(row.unitPrice);
        }
        row.amount = Math.round(row.quantity * row.unitPrice);
        renderInvoiceItems();
    }

    function fitQtyAndUnitPriceJs(qty, amount, preferredUnitPrice = null) {
        const amt = Math.max(0, Math.round(Number(amount || 0)));
        const q2 = Math.max(0.01, Math.round(Number(qty || 1) * 100) / 100);
        if (amt <= 0) return { quantity: q2, unitPrice: 0 };

        const qInit = Math.max(0.0001, Math.round(Number(qty || 1) * 10000) / 10000);
        if (preferredUnitPrice && preferredUnitPrice > 0) {
            const pPref = Math.round(preferredUnitPrice * 100) / 100;
            if (pPref > 0 && Math.abs(qInit * pPref - amt) <= 1) {
                return { quantity: qInit, unitPrice: pPref };
            }
        }

        const p2 = Math.round((amt / q2) * 100) / 100;
        if (p2 > 0 && Math.abs(q2 * p2 - amt) <= 1) {
            return { quantity: q2, unitPrice: p2 };
        }

        const pSeed = (preferredUnitPrice && Math.round(preferredUnitPrice * 100) > 0)
            ? (Math.round(preferredUnitPrice * 100) / 100)
            : (p2 > 0 ? p2 : amt);

        if (pSeed > 0) {
            const q4 = Math.max(0.0001, Math.round((amt / pSeed) * 10000) / 10000);
            if (Math.abs(q4 * pSeed - amt) <= 1) {
                return { quantity: q4, unitPrice: pSeed };
            }
        }

        let best = { quantity: q2, unitPrice: pSeed, diff: Math.abs(q2 * pSeed - amt) };
        const center = p2 > 0 ? p2 : pSeed;
        for (let k = -100; k <= 100; k++) {
            const pCand = Math.round((center + k * 0.01) * 100) / 100;
            if (pCand <= 0) continue;
            const qCand = Math.max(0.0001, Math.round((amt / pCand) * 10000) / 10000);
            const diff = Math.abs(qCand * pCand - amt);
            if (diff < best.diff) {
                best = { quantity: qCand, unitPrice: pCand, diff };
                if (diff <= 0.5) break;
            }
        }
        if (best.diff <= 1 && best.unitPrice > 0) {
            return { quantity: best.quantity, unitPrice: best.unitPrice };
        }
        return { quantity: 1, unitPrice: amt };
    }

    function onItemAmountChange(idx, newAmt) {
        const row = invoiceItems[idx];
        if (!row) return;
        row.amount = Math.max(0, Math.round(parseNum(newAmt)));
        const basePrice = Math.max(0, Math.round(Number(row.orig_unit_price || 0)));
        let qGuess = row.quantity;
        if (basePrice > 0 && (row.amount / basePrice) >= 0.01) {
            qGuess = Math.max(0.01, Math.round((row.amount / basePrice) * 100) / 100);
        }
        const fitted = fitQtyAndUnitPriceJs(qGuess, row.amount, basePrice > 0 ? basePrice : row.unitPrice);
        row.quantity = fitted.quantity;
        row.unitPrice = fitted.unitPrice;
        renderInvoiceItems();
    }

    function getActiveCalcMode() {
        const grp = invoiceGroups[activeGroupIdx];
        if (grp && (grp.calc_mode === 'forward' || grp.calc_mode === 'reverse')) {
            return grp.calc_mode;
        }
        return getPreVatPct() > 0 ? 'reverse' : 'forward';
    }

    function setActiveCalcMode(mode) {
        const grp = invoiceGroups[activeGroupIdx];
        if (grp) grp.calc_mode = mode;
    }

    function onTargetTotalInputChanged() {
        const inp = document.getElementById('targetTotalWithVatInput');
        const withVat = parseIntMoney(inp.value);
        inp.value = withVat ? withVat.toLocaleString('vi-VN') : '0';

        const pct = getVatRate();
        if (getAfterVatPct() > 0 && getPreVatPct() === 0) {
            document.getElementById('preVatPercentInput').value = String(pct);
            document.getElementById('afterVatPercentInput').value = '0';
        }
        setActiveCalcMode('reverse');

        const rev = computeReverseVat(withVat, pct);
        document.getElementById('targetPreVatInput').value = rev.preVat.toLocaleString('vi-VN');
        document.getElementById('targetTaxAmountInput').value = rev.tax.toLocaleString('vi-VN');
        reallocateItemsToTarget();
    }

    function onPreVatInputChanged() {
        const inp = document.getElementById('targetPreVatInput');
        const preVat = parseIntMoney(inp.value);
        inp.value = preVat ? preVat.toLocaleString('vi-VN') : '0';

        const pct = getVatRate();
        if (getPreVatPct() > 0 && getAfterVatPct() === 0) {
            document.getElementById('afterVatPercentInput').value = String(pct);
            document.getElementById('preVatPercentInput').value = '0';
        }
        setActiveCalcMode('forward');

        const tax = pct > 0 ? Math.round(preVat * pct / 100) : 0;
        const withVat = preVat + tax;
        document.getElementById('targetTaxAmountInput').value = tax.toLocaleString('vi-VN');
        document.getElementById('targetTotalWithVatInput').value = withVat.toLocaleString('vi-VN');
        reallocateItemsToTarget();
    }

    function onTaxAmountInputChanged() {
        const inp = document.getElementById('targetTaxAmountInput');
        const tax = parseIntMoney(inp.value);
        inp.value = tax ? tax.toLocaleString('vi-VN') : '0';

        const preVat = getTargetPreVat();
        const withVat = preVat + tax;
        document.getElementById('targetTotalWithVatInput').value = withVat.toLocaleString('vi-VN');
        renderInvoiceItems();
    }

    // Nhập % ở ô Trước VAT => Tính LÙI ra Trước VAT từ số tiền gốc (VD: 8.700.000 tách 10% -> Trước VAT ~7.909.091)
    function onPreVatPercentChanged() {
        const prevMode = getActiveCalcMode();
        const baseWithVat = (prevMode === 'forward') ? getTargetPreVat() : getTargetWithVat();

        const afterEl = document.getElementById('afterVatPercentInput');
        if (afterEl) afterEl.value = '0';
        setActiveCalcMode('reverse');

        const prePct = getPreVatPct();
        const rev = computeReverseVat(baseWithVat, prePct);
        document.getElementById('targetTotalWithVatInput').value = rev.withVat.toLocaleString('vi-VN');
        document.getElementById('targetPreVatInput').value = rev.preVat.toLocaleString('vi-VN');
        document.getElementById('targetTaxAmountInput').value = rev.tax.toLocaleString('vi-VN');
        reallocateItemsToTarget();
    }

    // Nhập % ở ô Sau VAT => Tính XUÔI cộng thêm VAT lên Sau VAT (VD: 8.700.000 + 10% -> Sau VAT 9.570.000)
    function onAfterVatPercentChanged() {
        const prevMode = getActiveCalcMode();
        const basePreVat = (prevMode === 'reverse') ? getTargetWithVat() : getTargetPreVat();

        const preEl = document.getElementById('preVatPercentInput');
        if (preEl) preEl.value = '0';
        setActiveCalcMode('forward');

        const afterPct = getAfterVatPct();
        const tax = afterPct > 0 ? Math.round(basePreVat * afterPct / 100) : 0;
        const withVat = basePreVat + tax;
        document.getElementById('targetPreVatInput').value = Math.round(basePreVat).toLocaleString('vi-VN');
        document.getElementById('targetTaxAmountInput').value = tax.toLocaleString('vi-VN');
        document.getElementById('targetTotalWithVatInput').value = withVat.toLocaleString('vi-VN');
        reallocateItemsToTarget();
    }

    function applyQuickTargetAmount(amount) {
        const rounded = Math.round(amount);
        const mode = getActiveCalcMode();
        const vatPct = getVatRate();

        if (mode === 'forward') {
            document.getElementById('targetPreVatInput').value = rounded.toLocaleString('vi-VN');
            const tax = vatPct > 0 ? Math.round(rounded * vatPct / 100) : 0;
            document.getElementById('targetTaxAmountInput').value = tax.toLocaleString('vi-VN');
            document.getElementById('targetTotalWithVatInput').value = (rounded + tax).toLocaleString('vi-VN');
        } else {
            document.getElementById('targetTotalWithVatInput').value = rounded.toLocaleString('vi-VN');
            const rev = computeReverseVat(rounded, vatPct);
            document.getElementById('targetPreVatInput').value = rev.preVat.toLocaleString('vi-VN');
            document.getElementById('targetTaxAmountInput').value = rev.tax.toLocaleString('vi-VN');
        }
        reallocateItemsToTarget();
    }

    function reallocateItemsToTarget() {
        const targetWithVat = getTargetWithVat();
        const targetPreVat = getTargetPreVat();
        const vatPct = getVatRate();
        const rev = { withVat: targetWithVat, preVat: targetPreVat, tax: getTargetTaxAmount() };

        if (invoiceItems.length === 0) {
            updateSummaryBanner();
            return;
        }

        const weights = invoiceItems.map(r => Math.max(0, Number(r.raw_amount || r.amount || 0)));
        const totalWeight = weights.reduce((s, w) => s + w, 0);

        let running = 0;
        let maxIdx = 0;
        invoiceItems.forEach((row, idx) => {
            const scaledTarget = totalWeight > 0
                ? (rev.preVat * (weights[idx] / totalWeight))
                : (idx === 0 ? rev.preVat : 0);

            const qtySafe = Math.max(0.01, Number(row.quantity || 1));
            const basePrice = Math.max(0, Math.round(Number(row.orig_unit_price || row.unitPrice || (Number(row.raw_amount || 0) / qtySafe) || 0)));

            let newQty, newPrice, newAmt;
            if (basePrice > 0 && (scaledTarget / basePrice) >= 0.01) {
                newQty = Math.max(0.01, Math.round((scaledTarget / basePrice) * 100) / 100);
                newPrice = basePrice;
                newAmt = Math.round(newQty * newPrice);
            } else if (scaledTarget >= 100) {
                newQty = 0.01;
                newPrice = Math.round(scaledTarget / 0.01);
                newAmt = Math.round(newQty * newPrice);
            } else {
                newQty = 1;
                newPrice = Math.round(scaledTarget);
                newAmt = newPrice;
            }

            if (newAmt > (invoiceItems[maxIdx]?.amount ?? -1)) maxIdx = idx;
            const fittedRow = fitQtyAndUnitPriceJs(newQty, newAmt, newPrice);
            row.quantity = fittedRow.quantity;
            row.unitPrice = fittedRow.unitPrice;
            row.orig_unit_price = basePrice > 0 ? basePrice : fittedRow.unitPrice;
            row.amount = newAmt;
            running += newAmt;
        });

        const diff = rev.preVat - running;
        if (diff !== 0 && invoiceItems[maxIdx]) {
            const maxRow = invoiceItems[maxIdx];
            const newAmt = Math.max(0, maxRow.amount + diff);
            const basePrice = Math.max(0, Math.round(Number(maxRow.orig_unit_price || 0)));
            const qGuess = (basePrice > 0 && (newAmt / basePrice) >= 0.01)
                ? Math.max(0.01, Math.round((newAmt / basePrice) * 100) / 100)
                : Math.max(0.01, Number(maxRow.quantity || 1));

            const fittedMax = fitQtyAndUnitPriceJs(qGuess, newAmt, basePrice > 0 ? basePrice : null);
            maxRow.quantity = fittedMax.quantity;
            maxRow.unitPrice = fittedMax.unitPrice;
            maxRow.amount = newAmt;
        }

        renderInvoiceItems();
    }

    function addInvoiceItemRow() {
        invoiceItems.push({
            itemCode: 'SP' + String(invoiceItems.length + 1).padStart(2, '0'),
            itemName: 'Gia công / vật tư nội thất',
            order_code: '',
            unitName: 'Lô',
            quantity: 1,
            unitPrice: 0,
            amount: 0,
            raw_amount: 0,
        });
        renderInvoiceItems();
    }

    function removeInvoiceItemRow(idx) {
        invoiceItems.splice(idx, 1);
        renderInvoiceItems();
    }

    function mergeDuplicateInvoiceItems() {
        const grouped = new Map();
        invoiceItems.forEach(row => {
            const key = `${(row.itemName || '').trim().toLowerCase()}||${(row.unitName || '').trim().toLowerCase()}`;
            if (!grouped.has(key)) {
                grouped.set(key, { ...row });
            } else {
                const ex = grouped.get(key);
                ex.quantity = Math.max(0.01, Math.round((ex.quantity + row.quantity) * 100) / 100);
                ex.amount = Math.round(ex.amount + row.amount);
                ex.raw_amount = Math.round((ex.raw_amount || 0) + (row.raw_amount || 0));
                ex.unitPrice = ex.quantity > 0 ? Math.round(ex.amount / ex.quantity) : ex.amount;
                ex.orig_unit_price = ex.unitPrice;
                if (row.order_code && !ex.order_code.includes(row.order_code)) {
                    ex.order_code = [ex.order_code, row.order_code].filter(Boolean).join(', ');
                }
            }
        });
        invoiceItems = Array.from(grouped.values());
        renderInvoiceItems();
    }

    function collapseToSingleSummaryRow() {
        const rev = getActiveTargetSummary();
        const codes = SOURCE_ORDER_CODES.join(', ');
        invoiceItems = [{
            itemCode: 'TONGHOP',
            itemName: codes ? `Sản phẩm & gia công nội thất theo đơn ${codes}` : 'Sản phẩm & gia công nội thất',
            order_code: codes,
            unitName: 'Lô',
            quantity: 1,
            unitPrice: rev.preVat,
            orig_unit_price: rev.preVat,
            amount: rev.preVat,
            raw_amount: rev.preVat,
        }];
        renderInvoiceItems();
    }

    let _taxLookupTimer = null;
    let _lastAutoLookedTax = @json($prepareData['buyer_defaults']['buyerTaxCode'] ?? '');
    const LOOKUP_TAX_URL = '{{ route("invoices.lookup-tax-code") }}';
    const SAVE_CUSTOMER_TAX_URL = '{{ route("invoices.save-customer-tax") }}';

    function normalizeTaxInput(raw) {
        let s = String(raw || '').replace(/\s+/g, '').trim();
        const m = s.match(/^(\d{10})(\d{3})$/);
        if (m) s = m[1] + '-' + m[2];
        return s;
    }

    function onBuyerTaxCodeInput() {
        const inp = document.getElementById('inv_buyer_tax_code');
        const statusEl = document.getElementById('taxLookupStatus');
        const rawTrim = String(inp?.value || '').trim();
        const cleaned = normalizeTaxInput(rawTrim);

        if (rawTrim !== '') {
            if (currentInvoiceMode !== 'tpt') {
                switchInvoiceMode('tpt');
            }
            const buyerNameEl = document.getElementById('inv_buyer_name');
            if (buyerNameEl && buyerNameEl.value !== '') {
                buyerNameEl.value = '';
            }
        }

        clearTimeout(_taxLookupTimer);
        if (!cleaned) {
            _lastAutoLookedTax = '';
            if (currentInvoiceMode !== 'mpt') {
                switchInvoiceMode('mpt');
            }
            const legalEl = document.getElementById('inv_buyer_legal_name');
            if (legalEl) legalEl.value = '';
            const buyerNameEl = document.getElementById('inv_buyer_name');
            const grp = invoiceGroups[activeGroupIdx];
            if (buyerNameEl && !buyerNameEl.value && grp?.initial_buyer_name) {
                buyerNameEl.value = grp.initial_buyer_name;
            }
            if (statusEl) {
                statusEl.textContent = '';
                statusEl.className = 'text-[10px] font-medium truncate';
            }
            persistActiveTabState();
            return;
        }

        if (/^\d{10}(?:-\d{3})?$/.test(cleaned) && cleaned !== _lastAutoLookedTax) {
            _taxLookupTimer = setTimeout(() => {
                lookupBuyerTaxCode(false);
            }, 350);
        }
    }

    async function saveTaxInfoToCustomer(isManual = false) {
        const custSel = document.getElementById('inv_customer_id');
        const customerId = custSel ? custSel.value : '';
        const statusEl = document.getElementById('taxLookupStatus');
        const btn = document.getElementById('btnSaveCustomerTax');

        if (!customerId) {
            if (isManual) alert('Vui lòng chọn Khách hàng liên kết (Gervin) để lưu thông tin thuế.');
            return false;
        }

        const taxCode = normalizeTaxInput(document.getElementById('inv_buyer_tax_code')?.value || '');
        if (taxCode !== '') {
            const buyerNameEl = document.getElementById('inv_buyer_name');
            if (buyerNameEl) buyerNameEl.value = '';
        }
        const taxCompanyName = document.getElementById('inv_buyer_legal_name')?.value.trim() || '';
        const taxAddress = document.getElementById('inv_buyer_address')?.value.trim() || '';
        const taxEmail = document.getElementById('inv_buyer_email')?.value.trim() || '';

        if (btn && isManual) btn.disabled = true;
        try {
            const resp = await fetch(SAVE_CUSTOMER_TAX_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                },
                body: JSON.stringify({
                    customer_id: Number(customerId),
                    tax_code: taxCode,
                    tax_company_name: taxCompanyName,
                    tax_address: taxAddress,
                    tax_email: taxEmail,
                }),
            });
            const json = await resp.json();
            if (!json.ok) {
                if (isManual) alert(json.message || 'Không thể lưu thông tin thuế.');
                return false;
            }

            const opt = custSel.options[custSel.selectedIndex];
            if (opt) {
                opt.dataset.taxCode = taxCode;
                opt.dataset.taxCompany = taxCompanyName;
                opt.dataset.taxAddress = taxAddress;
                opt.dataset.taxEmail = taxEmail;
            }
            persistActiveTabState();

            if (statusEl) {
                statusEl.textContent = isManual ? '✓ Đã lưu KH' : '✓ Đã tra & lưu KH';
                statusEl.className = 'text-[10px] font-bold text-emerald-600 truncate';
            }
            return true;
        } catch (err) {
            if (isManual) alert('Lỗi kết nối khi lưu thông tin thuế.');
            return false;
        } finally {
            if (btn && isManual) btn.disabled = false;
        }
    }

    async function lookupBuyerTaxCode(force = false) {
        const inp = document.getElementById('inv_buyer_tax_code');
        const statusEl = document.getElementById('taxLookupStatus');
        const normalized = normalizeTaxInput(inp?.value || '');
        if (!normalized) {
            return;
        }
        if (!/^\d{10}(?:-\d{3})?$/.test(normalized)) {
            return;
        }
        if (inp && inp.value !== normalized) {
            inp.value = normalized;
        }
        if (!force && normalized === _lastAutoLookedTax) return;
        _lastAutoLookedTax = normalized;

        if (statusEl) {
            statusEl.textContent = 'Đang tra...';
            statusEl.className = 'text-[10px] font-medium text-indigo-600 truncate';
        }

        try {
            const resp = await fetch(`${LOOKUP_TAX_URL}?tax_code=${encodeURIComponent(normalized)}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            const json = await resp.json();
            if (!json.ok || !json.data) {
                if (statusEl) {
                    statusEl.textContent = 'Không thấy MST';
                    statusEl.title = json.message || '';
                    statusEl.className = 'text-[10px] font-semibold text-amber-600 truncate';
                }
                return;
            }

            const d = json.data;
            if (d.name) {
                document.getElementById('inv_buyer_legal_name').value = d.name;
            }
            if (d.address) {
                document.getElementById('inv_buyer_address').value = d.address;
            }
            // Khi có MST thì Tên người mua bỏ trống
            const buyerNameEl = document.getElementById('inv_buyer_name');
            if (buyerNameEl) buyerNameEl.value = '';
            persistActiveTabState();

            const stText = String(d.status || '');
            const isActiveTax = stText === '' || stText.toLowerCase().includes('đang hoạt động');
            const custId = document.getElementById('inv_customer_id')?.value || '';
            let savedToCustomer = false;
            if (isActiveTax && custId) {
                savedToCustomer = await saveTaxInfoToCustomer(false);
            }

            if (statusEl) {
                statusEl.textContent = isActiveTax
                    ? (savedToCustomer ? '✓ Đã tra & lưu KH' : '✓ Đã điền')
                    : '⚠ Ngừng HĐ';
                statusEl.title = `${d.name}${stText ? ' (' + stText + ')' : ''}`;
                statusEl.className = isActiveTax
                    ? 'text-[10px] font-bold text-emerald-600 truncate'
                    : 'text-[10px] font-bold text-rose-600 truncate';
            }
        } catch (err) {
            if (statusEl) {
                statusEl.textContent = 'Lỗi tra MST';
                statusEl.className = 'text-[10px] font-semibold text-rose-600 truncate';
            }
        }
    }

    function switchInvoiceMode(mode) {
        currentInvoiceMode = mode;
        const prof = INVOICE_PROFILES[mode] || INVOICE_PROFILES.tpt;
        document.getElementById('inv_invoice_type').value = prof.invoiceType || '1';
        document.getElementById('inv_template_code').value = prof.templateCode || '';
        document.getElementById('inv_invoice_series').value = prof.invoiceSeries || '';

        const btnTpt = document.getElementById('btnModeTpt');
        const btnMpt = document.getElementById('btnModeMpt');
        if (mode === 'mpt') {
            btnMpt.className = 'px-2.5 py-0.5 rounded-md text-xs font-bold transition bg-purple-600 text-white shadow-xs';
            btnTpt.className = 'px-2.5 py-0.5 rounded-md text-xs font-bold transition text-neutral-600';
        } else {
            btnTpt.className = 'px-2.5 py-0.5 rounded-md text-xs font-bold transition bg-blue-600 text-white shadow-xs';
            btnMpt.className = 'px-2.5 py-0.5 rounded-md text-xs font-bold transition text-neutral-600';
        }
        persistActiveTabState();
    }

    function fillBuyerFromCustomer(sel) {
        const opt = sel.options[sel.selectedIndex];
        if (!opt || !opt.value) return;

        const taxCode = opt.dataset.taxCode || '';
        const taxCompany = opt.dataset.taxCompany || '';
        const taxAddress = opt.dataset.taxAddress || '';
        const taxEmail = opt.dataset.taxEmail || '';
        const wardProv = opt.dataset.wardProvince || '';

        if (taxCode) {
            switchInvoiceMode('tpt');
            document.getElementById('inv_buyer_tax_code').value = taxCode;
            document.getElementById('inv_buyer_name').value = '';
            _lastAutoLookedTax = taxCode;
            document.getElementById('inv_buyer_legal_name').value = taxCompany;
            if (taxAddress) document.getElementById('inv_buyer_address').value = taxAddress;
            else if (wardProv) document.getElementById('inv_buyer_address').value = wardProv;
            if (taxEmail) document.getElementById('inv_buyer_email').value = taxEmail;
        } else {
            switchInvoiceMode('mpt');
            document.getElementById('inv_buyer_tax_code').value = '';
            document.getElementById('inv_buyer_legal_name').value = '';
            _lastAutoLookedTax = '';
            if (wardProv) {
                document.getElementById('inv_buyer_address').value = wardProv;
            }
        }
        persistActiveTabState();
    }

    function persistActiveTabState() {
        const grp = invoiceGroups[activeGroupIdx];
        if (!grp) return;
        grp.mode = currentInvoiceMode;
        grp.invoice_type = document.getElementById('inv_invoice_type').value.trim();
        grp.template_code = document.getElementById('inv_template_code').value.trim();
        grp.invoice_series = document.getElementById('inv_invoice_series').value.trim();
        grp.customer_id = document.getElementById('inv_customer_id').value || '';
        grp.buyer_name = document.getElementById('inv_buyer_name').value.trim();
        grp.buyer_legal_name = document.getElementById('inv_buyer_legal_name').value.trim();
        grp.buyer_tax_code = document.getElementById('inv_buyer_tax_code').value.trim();
        grp.buyer_address = document.getElementById('inv_buyer_address').value.trim();
        grp.buyer_email = document.getElementById('inv_buyer_email').value.trim();
        grp.buyer_phone = document.getElementById('inv_buyer_phone').value.trim();
        grp.payment_method = document.getElementById('inv_payment_method').value;
        grp.payment_status = document.getElementById('inv_payment_status').checked;
        grp.invoice_note = document.getElementById('inv_note').value.trim();
        grp.target_total_with_tax = getTargetWithVat();
        grp.target_pre_vat = getTargetPreVat();
        grp.target_tax_amount = getTargetTaxAmount();
        grp.vat_percent = getVatRate();
        grp.calc_mode = getActiveCalcMode();
        grp.pre_vat_percent = getPreVatPct();
        grp.after_vat_percent = getAfterVatPct();
        grp.transaction_uuid = currentTransactionUuid || grp.transaction_uuid || '';
        grp.items = invoiceItems;
    }

    function applyModeVisualOnly(mode) {
        currentInvoiceMode = mode;
        const btnTpt = document.getElementById('btnModeTpt');
        const btnMpt = document.getElementById('btnModeMpt');
        if (mode === 'mpt') {
            btnMpt.className = 'px-2.5 py-0.5 rounded-md text-xs font-bold transition bg-purple-600 text-white shadow-xs';
            btnTpt.className = 'px-2.5 py-0.5 rounded-md text-xs font-bold transition text-neutral-600';
        } else {
            btnTpt.className = 'px-2.5 py-0.5 rounded-md text-xs font-bold transition bg-blue-600 text-white shadow-xs';
            btnMpt.className = 'px-2.5 py-0.5 rounded-md text-xs font-bold transition text-neutral-600';
        }
    }

    function loadTabIntoForm(idx) {
        const grp = invoiceGroups[idx];
        if (!grp) return;
        activeGroupIdx = idx;

        SOURCE_ORDER_IDS = grp.order_ids || [];
        SOURCE_ORDER_CODES = grp.order_codes || [];
        SOURCE_VOUCHER_IDS = grp.voucher_ids || [];
        invoiceItems = grp.items || [];
        currentTransactionUuid = grp.transaction_uuid || '';

        applyModeVisualOnly(grp.mode || 'tpt');
        document.getElementById('inv_invoice_type').value = grp.invoice_type || '1';
        document.getElementById('inv_template_code').value = grp.template_code || '';
        document.getElementById('inv_invoice_series').value = grp.invoice_series || '';
        document.getElementById('inv_customer_id').value = grp.customer_id || '';
        document.getElementById('inv_buyer_name').value = grp.buyer_name || '';
        document.getElementById('inv_buyer_legal_name').value = grp.buyer_legal_name || '';
        document.getElementById('inv_buyer_tax_code').value = grp.buyer_tax_code || '';
        document.getElementById('inv_buyer_address').value = grp.buyer_address || '';
        document.getElementById('inv_buyer_email').value = grp.buyer_email || '';
        document.getElementById('inv_buyer_phone').value = grp.buyer_phone || '';
        _lastAutoLookedTax = grp.buyer_tax_code || '';
        const taxStatusEl = document.getElementById('taxLookupStatus');
        if (taxStatusEl) {
            taxStatusEl.textContent = '';
            taxStatusEl.className = 'text-[10px] font-medium truncate';
        }
        document.getElementById('inv_payment_method').value = grp.payment_method || 'TM/CK';
        document.getElementById('inv_payment_status').checked = grp.payment_status !== false;
        document.getElementById('inv_note').value = grp.invoice_note || '';
        document.getElementById('inv_note').placeholder = SOURCE_ORDER_CODES.length
            ? ('VD: Theo đơn hàng ' + SOURCE_ORDER_CODES.join(', '))
            : 'Ghi chú hóa đơn';

        const preShow = Math.round(grp.target_pre_vat ?? computeReverseVat(grp.target_total_with_tax || 0, grp.vat_percent ?? 10).preVat);
        const taxShow = Math.round(grp.target_tax_amount ?? ((grp.target_total_with_tax || 0) - preShow));
        document.getElementById('targetTotalWithVatInput').value = Math.round(grp.target_total_with_tax || 0).toLocaleString('vi-VN');
        document.getElementById('targetPreVatInput').value = preShow.toLocaleString('vi-VN');
        document.getElementById('targetTaxAmountInput').value = taxShow.toLocaleString('vi-VN');
        document.getElementById('preVatPercentInput').value = String(grp.pre_vat_percent ?? 0);
        document.getElementById('afterVatPercentInput').value = String(grp.after_vat_percent ?? grp.vat_percent ?? 10);

        const quickVc = document.getElementById('btnQuickVoucherAmount');
        if (quickVc) {
            quickVc.dataset.amt = String(grp.vouchers_total || 0);
            quickVc.textContent = `Tiền về: ${fmtVnd(grp.vouchers_total || 0)}`;
            quickVc.classList.toggle('hidden', !(grp.vouchers_total > 0));
        }
        const quickOrd = document.getElementById('btnQuickOrdersAmount');
        if (quickOrd) {
            quickOrd.dataset.amt = String(grp.orders_total_amount || 0);
            quickOrd.textContent = `Tổng đơn: ${fmtVnd(grp.orders_total_amount || 0)}`;
        }

        const headerSum = document.getElementById('prepareHeaderSummary');
        if (headerSum) {
            const voucherPart = grp.vouchers_total > 0
                ? ` • ${grp.voucher_ids.length} dòng tiền KT: <strong class="text-emerald-700">${fmtVnd(grp.vouchers_total)}</strong>`
                : '';
            headerSum.innerHTML = `<strong class="text-indigo-700">${escapeHtml(grp.customer_label)}</strong> • ${grp.order_summaries.length} đơn (<strong>${escapeHtml(SOURCE_ORDER_CODES.join(', '))}</strong>) • Tổng đơn: <strong class="text-primary-700">${fmtVnd(grp.orders_total_amount)}</strong>${voucherPart}`;
        }

        const noteEl = document.getElementById('itemTableSummaryNote');
        if (noteEl) {
            noteEl.innerHTML = `Đã tự gộp từ <strong>${grp.unmerged_items_count || invoiceItems.length}</strong> dòng gốc thành <strong>${invoiceItems.length}</strong> dòng theo màu &amp; dịch vụ • Tổng gốc: <strong>${fmtVnd(grp.raw_items_total)}</strong> • Bỏ qua dòng 0₫`;
        }

        renderCustomerTabs();
        renderInvoiceItems();
    }

    function switchCustomerTab(idx) {
        if (idx === activeGroupIdx) return;
        persistActiveTabState();
        loadTabIntoForm(idx);
    }

    function renderCustomerTabs() {
        const bar = document.getElementById('customerTabsBar');
        const prog = document.getElementById('multiTabProgressBadge');
        const doneCount = invoiceGroups.filter(g => g.save_status === 'draft' || g.save_status === 'issued').length;
        if (prog) {
            prog.textContent = `${doneCount}/${invoiceGroups.length} khách đã lưu`;
        }
        if (!bar) return;

        bar.innerHTML = invoiceGroups.map((g, idx) => {
            const isActive = idx === activeGroupIdx;
            let statusBadge = '<span class="px-1.5 py-0.2 rounded text-[10px] font-semibold bg-neutral-200/80 text-neutral-600">Chưa lưu</span>';
            if (g.save_status === 'draft') {
                statusBadge = '<span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-sky-100 text-sky-700">✓ Đã lưu nháp</span>';
            } else if (g.save_status === 'issued') {
                statusBadge = `<span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-emerald-100 text-emerald-700">✓ Đã PH${g.invoice_no ? ' #' + escapeHtml(g.invoice_no) : ''}</span>`;
            } else if (g.save_status === 'failed') {
                statusBadge = '<span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-danger-100 text-danger-700">! Lỗi</span>';
            }

            const activeCls = isActive
                ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs'
                : 'bg-neutral-50 hover:bg-indigo-50 text-neutral-800 border-neutral-200';
            const subTextCls = isActive ? 'text-indigo-100' : 'text-neutral-500';

            return `
            <button type="button" onclick="switchCustomerTab(${idx})"
                class="px-3 py-2 rounded-lg border text-left transition flex items-center gap-2 ${activeCls}">
                <div class="min-w-0">
                    <div class="text-xs font-bold truncate max-w-[200px]">${idx + 1}. ${escapeHtml(g.customer_label)}</div>
                    <div class="text-[11px] ${subTextCls} font-medium">${g.order_ids.length} đơn • ${fmtVnd(g.target_total_with_tax)}</div>
                </div>
                ${statusBadge}
            </button>`;
        }).join('');
    }

    function collectPayloadForGroup(grp) {
        const vatPct = Number(grp.vat_percent ?? 10);
        const targetWithVat = Math.round(Number(grp.target_total_with_tax || 0));
        const revCalc = computeReverseVat(targetWithVat, vatPct);
        const targetPreVat = Math.round(Number(grp.target_pre_vat ?? revCalc.preVat));
        const targetTax = Math.round(Number(grp.target_tax_amount ?? (targetWithVat - targetPreVat)));
        const rev = { withVat: targetWithVat, preVat: targetPreVat, tax: targetTax };
        const items = grp.items || [];
        let taxes = items.map(() => 0);
        if ((vatPct > 0 || targetTax > 0) && items.length > 0) {
            taxes = items.map(r => (vatPct > 0 ? Math.round((r.amount || 0) * vatPct / 100) : 0));
            const itemsPre = items.reduce((s, r) => s + Math.round(r.amount || 0), 0);
            if (Math.abs(itemsPre - rev.preVat) <= 5) {
                const taxSum = taxes.reduce((s, t) => s + t, 0);
                const diff = rev.tax - taxSum;
                if (diff !== 0) {
                    let maxIdx = 0;
                    items.forEach((r, i) => {
                        if ((r.amount || 0) > (items[maxIdx].amount || 0)) maxIdx = i;
                    });
                    if ((taxes[maxIdx] + diff) >= 0) {
                        taxes[maxIdx] += diff;
                    }
                }
            }
        }

        return {
            mode: grp.mode || 'tpt',
            vat_percent: vatPct,
            target_total_with_tax: targetWithVat,
            target_pre_vat: targetPreVat,
            target_tax_amount: targetTax,
            transaction_uuid: grp.transaction_uuid || null,
            invoice_type: grp.invoice_type || '1',
            template_code: grp.template_code || '',
            invoice_series: grp.invoice_series || '',
            customer_id: grp.customer_id || null,
            order_ids: grp.order_ids || [],
            accounting_voucher_ids: grp.voucher_ids || [],
            buyer_name: grp.buyer_name || '',
            buyer_legal_name: grp.buyer_legal_name || '',
            buyer_tax_code: grp.buyer_tax_code || '',
            buyer_address: grp.buyer_address || '',
            buyer_email: grp.buyer_email || '',
            buyer_phone: grp.buyer_phone || '',
            payment_method_name: grp.payment_method || 'TM/CK',
            payment_status: grp.payment_status !== false,
            invoice_note: grp.invoice_note || '',
            items: items.map((r, idx) => ({
                itemCode: r.itemCode,
                itemName: r.itemName,
                unitName: r.unitName,
                quantity: r.quantity,
                unitPrice: r.unitPrice,
                amount: Math.round(r.amount || 0),
                taxPercentage: vatPct,
                taxAmount: taxes[idx] || 0,
            })),
        };
    }

    function collectVinvoicePayload() {
        persistActiveTabState();
        return collectPayloadForGroup(invoiceGroups[activeGroupIdx]);
    }

    async function submitVinvoiceAction(kind) {
        if (invoiceItems.length === 0) {
            alert('Vui lòng có ít nhất 1 dòng hàng hóa/dịch vụ.');
            return;
        }
        const payload = collectVinvoicePayload();
        const grp = invoiceGroups[activeGroupIdx];
        if (payload.target_total_with_tax <= 0) {
            alert('Số tiền xuất hóa đơn phải lớn hơn 0.');
            return;
        }

        if (kind === 'issue') {
            const buyer = payload.buyer_legal_name || payload.buyer_name || 'Khách lẻ';
            const ok = confirm(
                `Xác nhận PHÁT HÀNH HÓA ĐƠN CHÍNH THỨC lên Viettel V-Invoice?\n\n` +
                `- Khách hàng: ${grp.customer_label}\n` +
                `- Chế độ: ${payload.mode.toUpperCase()} (${payload.template_code} / ${payload.invoice_series})\n` +
                `- Người mua: ${buyer}\n` +
                `- Tiền trước VAT: ${fmtVnd(payload.target_pre_vat)}\n` +
                `- Thuế VAT (${payload.vat_percent}%): ${fmtVnd(payload.target_tax_amount)}\n` +
                `- Tổng thanh toán Sau VAT: ${fmtVnd(payload.target_total_with_tax)}`
            );
            if (!ok) return;
        }

        const urls = {
            preview: '{{ route("invoices.preview-draft") }}',
            draft: '{{ route("invoices.save-draft") }}',
            issue: '{{ route("invoices.issue") }}',
        };
        const statusEl = document.getElementById('vinvoiceActionStatus');
        const btnIds = ['btnPreviewVinvoice', 'btnSaveDraftVinvoice', 'btnIssueVinvoice', 'btnSaveAllDrafts'];
        btnIds.forEach(id => {
            const b = document.getElementById(id);
            if (b) b.disabled = true;
        });
        statusEl.textContent = `Đang gửi Viettel V-Invoice cho ${grp.customer_label}...`;

        try {
            const res = await fetch(urls[kind], {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                },
                body: JSON.stringify(payload),
            });
            const data = await res.json();

            if (!res.ok || !data.ok) {
                if (kind !== 'preview') {
                    grp.save_status = 'failed';
                    grp.error_message = data.message || 'Lỗi';
                    renderCustomerTabs();
                }
                statusEl.innerHTML = `<span class="text-danger-600 font-bold">${escapeHtml(data.message || 'Thao tác thất bại.')}</span>`;
                alert(data.message || 'Thao tác thất bại.');
                return;
            }

            if (data.transaction_uuid) {
                currentTransactionUuid = data.transaction_uuid;
                grp.transaction_uuid = data.transaction_uuid;
            }
            if (data.invoice_id) grp.invoice_id = data.invoice_id;
            if (data.invoice_no) grp.invoice_no = data.invoice_no;

            if (kind === 'preview' && data.pdf_base64) {
                statusEl.innerHTML = `<span class="text-emerald-700 font-bold">Đã tải xong bản xem trước PDF nháp (${escapeHtml(grp.customer_label)}).</span>`;
                openVinvoicePdfPreview(data.pdf_base64, data.file_name || 'preview.pdf');
            } else {
                grp.save_status = kind === 'issue' ? 'issued' : 'draft';
                grp.error_message = '';
                renderCustomerTabs();

                const nextUnsavedIdx = invoiceGroups.findIndex((g, i) => i !== activeGroupIdx && (g.save_status === 'pending' || g.save_status === 'failed'));
                if (invoiceGroups.length > 1 && nextUnsavedIdx !== -1) {
                    statusEl.innerHTML = `<span class="text-emerald-700 font-bold">${escapeHtml(data.message || 'Đã lưu')} — đang chuyển sang khách tiếp theo: ${escapeHtml(invoiceGroups[nextUnsavedIdx].customer_label)}</span>`;
                    loadTabIntoForm(nextUnsavedIdx);
                } else if (invoiceGroups.length > 1) {
                    statusEl.innerHTML = `<span class="text-emerald-700 font-bold">Hoàn tất toàn bộ ${invoiceGroups.length}/${invoiceGroups.length} khách! <a href="{{ route('invoices.index') }}" class="underline text-indigo-700 ml-1">Xem Lịch sử HĐ →</a></span>`;
                    alert(`Đã lưu xong ${grp.customer_label} (${invoiceGroups.length}/${invoiceGroups.length} khách hoàn tất)!`);
                } else {
                    statusEl.innerHTML = `<span class="text-emerald-700 font-bold">${escapeHtml(data.message || 'Thành công')} <a href="{{ route('invoices.index') }}" class="underline text-indigo-700 ml-1">Xem Lịch sử HĐ →</a></span>`;
                    alert(data.message || 'Thành công!');
                    if (kind === 'issue' && data.redirect_url) {
                        window.location.href = data.redirect_url;
                    }
                }
            }
        } catch (err) {
            statusEl.innerHTML = '<span class="text-danger-600 font-bold">Lỗi kết nối đến máy chủ.</span>';
            alert('Lỗi kết nối đến máy chủ.');
        } finally {
            btnIds.forEach(id => {
                const b = document.getElementById(id);
                if (b) b.disabled = false;
            });
        }
    }

    async function saveAllPendingDrafts() {
        persistActiveTabState();
        const targets = invoiceGroups
            .map((g, idx) => ({ grp: g, idx }))
            .filter(x => x.grp.save_status === 'pending' || x.grp.save_status === 'failed');

        if (targets.length === 0) {
            alert('Tất cả các tab khách hàng đều đã được lưu nháp hoặc phát hành rồi.');
            return;
        }
        if (!confirm(`Lưu nháp đồng loạt lên Viettel V-Invoice cho ${targets.length} khách hàng chưa lưu?`)) {
            return;
        }

        const btnIds = ['btnPreviewVinvoice', 'btnSaveDraftVinvoice', 'btnIssueVinvoice', 'btnSaveAllDrafts'];
        btnIds.forEach(id => {
            const b = document.getElementById(id);
            if (b) b.disabled = true;
        });
        const statusEl = document.getElementById('vinvoiceActionStatus');

        let okCount = 0;
        let failCount = 0;

        try {
            for (let step = 0; step < targets.length; step++) {
                const { grp, idx } = targets[step];
                if (!grp.items || grp.items.length === 0 || Number(grp.target_total_with_tax || 0) <= 0) {
                    grp.save_status = 'failed';
                    grp.error_message = 'Thiếu dòng hàng hoặc số tiền = 0';
                    failCount++;
                    renderCustomerTabs();
                    continue;
                }

                statusEl.textContent = `Đang lưu nháp (${step + 1}/${targets.length}): ${grp.customer_label}...`;
                const payload = collectPayloadForGroup(grp);

                try {
                    const res = await fetch('{{ route("invoices.save-draft") }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        },
                        body: JSON.stringify(payload),
                    });
                    const data = await res.json();
                    if (res.ok && data.ok) {
                        grp.save_status = 'draft';
                        grp.error_message = '';
                        if (data.transaction_uuid) grp.transaction_uuid = data.transaction_uuid;
                        if (data.invoice_id) grp.invoice_id = data.invoice_id;
                        okCount++;
                    } else {
                        grp.save_status = 'failed';
                        grp.error_message = data.message || 'Lỗi V-Invoice';
                        failCount++;
                    }
                } catch (err) {
                    grp.save_status = 'failed';
                    grp.error_message = 'Lỗi mạng';
                    failCount++;
                }
                renderCustomerTabs();
            }

            if (failCount === 0) {
                statusEl.innerHTML = `<span class="text-emerald-700 font-bold">Đã lưu nháp thành công ${okCount}/${targets.length} khách hàng! <a href="{{ route('invoices.index') }}" class="underline text-indigo-700 ml-1">Xem Lịch sử HĐ →</a></span>`;
            } else {
                statusEl.innerHTML = `<span class="text-amber-700 font-bold">Đã lưu nháp ${okCount} khách, lỗi ${failCount} khách (bấm vào tab Lỗi để kiểm tra).</span>`;
            }
            loadTabIntoForm(activeGroupIdx);
            alert(`Hoàn tất lưu nháp hàng loạt: ${okCount} thành công${failCount > 0 ? ', ' + failCount + ' lỗi' : ''}.`);
        } finally {
            btnIds.forEach(id => {
                const b = document.getElementById(id);
                if (b) b.disabled = false;
            });
        }
    }

    let currentPreviewBlobUrl = null;
    function openVinvoicePdfPreview(base64Str, fileName) {
        if (currentPreviewBlobUrl) {
            URL.revokeObjectURL(currentPreviewBlobUrl);
        }
        const byteChars = atob(base64Str);
        const byteNumbers = new Array(byteChars.length);
        for (let i = 0; i < byteChars.length; i++) {
            byteNumbers[i] = byteChars.charCodeAt(i);
        }
        const blob = new Blob([new Uint8Array(byteNumbers)], { type: 'application/pdf' });
        currentPreviewBlobUrl = URL.createObjectURL(blob);

        const frame = document.getElementById('vinvoicePreviewFrame');
        const dlBtn = document.getElementById('vinvoicePreviewDownloadBtn');
        frame.src = currentPreviewBlobUrl;
        dlBtn.href = currentPreviewBlobUrl;
        dlBtn.download = fileName;
        openModal('vinvoice-pdf-preview-modal');
    }

    function closeVinvoicePreviewModal() {
        closeModal('vinvoice-pdf-preview-modal');
        const frame = document.getElementById('vinvoicePreviewFrame');
        if (frame) frame.src = 'about:blank';
    }

    document.addEventListener('DOMContentLoaded', () => {
        loadTabIntoForm(0);
    });
</script>
@endsection
