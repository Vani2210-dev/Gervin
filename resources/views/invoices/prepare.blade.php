@extends('layout.layout')
@php
    $title    = 'Xuất hóa đơn V-Invoice';
    $subTitle = 'Tổng hợp đơn hàng & tính ngược VAT 10%';
@endphp

@section('content')

<div class="grid grid-cols-12 gap-y-5">
    {{-- Header Bar --}}
    <div class="col-span-12">
        <div class="bg-white border border-neutral-200 rounded-2xl p-4 sm:p-5 shadow-sm flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <div class="w-11 h-11 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center text-2xl shrink-0">
                    <iconify-icon icon="hugeicons:invoice-03"></iconify-icon>
                </div>
                <div>
                    <h5 class="text-base font-bold text-neutral-900 m-0">Tổng hợp &amp; Xuất Hóa đơn điện tử V-Invoice</h5>
                    <p class="text-xs text-neutral-500 m-0 mt-0.5">
                        Tổng hợp các dòng có tiền từ <strong>{{ count($prepareData['order_summaries']) }} đơn hàng</strong>
                        @if($prepareData['vouchers']->isNotEmpty())
                            • Đối chiếu <strong>{{ $prepareData['vouchers']->count() }} chứng từ</strong> dòng tiền
                        @endif
                    </p>
                </div>
            </div>
            <div class="flex items-center flex-wrap gap-2">
                <a href="{{ route('orders.index', array_filter(['invoice_mode' => 1, 'accounting_voucher_ids' => !empty($voucherIds) ? implode(',', $voucherIds) : null])) }}"
                    class="btn btn-sm bg-neutral-100 hover:bg-neutral-200 text-neutral-700 rounded-lg px-3 py-2 text-xs font-semibold flex items-center gap-1.5">
                    <iconify-icon icon="lucide:arrow-left" class="text-base"></iconify-icon>
                    Chọn lại đơn hàng
                </a>
                <button type="button" onclick="openModal('vinvoice-settings-modal')"
                    class="btn btn-sm bg-white border border-neutral-300 hover:bg-neutral-50 text-neutral-700 rounded-lg px-3 py-2 text-xs font-semibold flex items-center gap-1.5">
                    <iconify-icon icon="lucide:settings-2" class="text-base text-indigo-600"></iconify-icon>
                    Cài đặt V-Invoice
                </button>
                <a href="{{ route('invoices.index') }}"
                    class="btn btn-sm bg-white border border-neutral-300 hover:bg-neutral-50 text-neutral-700 rounded-lg px-3 py-2 text-xs font-semibold flex items-center gap-1.5">
                    <iconify-icon icon="lucide:history" class="text-base text-primary-600"></iconify-icon>
                    Lịch sử HĐ
                </a>
            </div>
        </div>
    </div>

    {{-- Nguồn dữ liệu: Dòng tiền Kế toán + Đơn hàng đã chọn --}}
    <div class="col-span-12 lg:col-span-6">
        <div class="bg-white border border-neutral-200 rounded-2xl p-4 shadow-sm h-full">
            <div class="flex items-center justify-between border-b border-neutral-100 pb-2.5 mb-3">
                <span class="text-xs font-bold uppercase tracking-wide text-indigo-700 flex items-center gap-1.5">
                    <iconify-icon icon="solar:calculator-minimalistic-bold-duotone" class="text-base"></iconify-icon>
                    Dòng tiền từ Kế toán
                </span>
                @if($prepareData['vouchers']->isNotEmpty())
                    <span class="text-xs font-extrabold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2.5 py-0.5 rounded-full">
                        Tiền chuyển vào: {{ number_format($prepareData['vouchers_total'], 0, ',', '.') }}₫
                    </span>
                @endif
            </div>

            @if($prepareData['vouchers']->isNotEmpty())
                <div class="overflow-x-auto max-h-48 overflow-y-auto">
                    <table class="table sm-table mb-0 text-xs">
                        <thead>
                            <tr class="bg-neutral-50">
                                <th>Ngày HT</th>
                                <th>Số CT</th>
                                <th>Đối tượng</th>
                                <th class="text-right">Số tiền</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($prepareData['vouchers'] as $vc)
                            <tr>
                                <td class="whitespace-nowrap">{{ $vc->accounting_date ? $vc->accounting_date->format('d/m/Y') : '—' }}</td>
                                <td class="font-semibold text-neutral-800 whitespace-nowrap">{{ $vc->voucher_code ?: ('#' . $vc->id) }}</td>
                                <td class="truncate max-w-[180px]" title="{{ $vc->object_name }}">{{ $vc->customer?->name ?: ($vc->object_name ?: '—') }}</td>
                                <td class="text-right font-bold text-emerald-700 whitespace-nowrap">{{ number_format($vc->amount, 0, ',', '.') }}₫</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="p-3 bg-neutral-50 border border-dashed border-neutral-200 rounded-xl text-xs text-neutral-600 flex items-center justify-between gap-2">
                    <span>Không chọn dòng tiền bên Kế toán. Hệ thống mặc định lấy theo tổng giá trị các đơn hàng bên cạnh (có thể chỉnh sửa Tiền cuối sau VAT).</span>
                    <a href="{{ route('accounting.index') }}" class="text-indigo-600 font-semibold hover:underline shrink-0">Chọn từ Kế toán</a>
                </div>
            @endif
        </div>
    </div>

    <div class="col-span-12 lg:col-span-6">
        <div class="bg-white border border-neutral-200 rounded-2xl p-4 shadow-sm h-full">
            <div class="flex items-center justify-between border-b border-neutral-100 pb-2.5 mb-3">
                <span class="text-xs font-bold uppercase tracking-wide text-primary-700 flex items-center gap-1.5">
                    <iconify-icon icon="lucide:shopping-bag" class="text-base"></iconify-icon>
                    Đơn hàng đã chọn ({{ count($prepareData['order_summaries']) }})
                </span>
                <span class="text-xs font-extrabold text-primary-700 bg-primary-50 border border-primary-200 px-2.5 py-0.5 rounded-full">
                    Tổng đơn: {{ number_format($prepareData['orders_total_amount'], 0, ',', '.') }}₫
                </span>
            </div>

            <div class="overflow-x-auto max-h-48 overflow-y-auto">
                <table class="table sm-table mb-0 text-xs">
                    <thead>
                        <tr class="bg-neutral-50">
                            <th>Mã đơn</th>
                            <th>Ngày</th>
                            <th>Khách hàng</th>
                            <th class="text-center">Số dòng có tiền</th>
                            <th class="text-right">Tổng đơn</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($prepareData['order_summaries'] as $os)
                        <tr>
                            <td>
                                <a href="{{ route('orders.show', $os['id']) }}" target="_blank" class="font-bold text-primary-600 hover:underline font-mono">{{ $os['order_code'] }}</a>
                            </td>
                            <td class="whitespace-nowrap">{{ $os['order_date'] }}</td>
                            <td class="truncate max-w-[160px]" title="{{ $os['customer_name'] }}">{{ $os['customer_name'] }}</td>
                            <td class="text-center font-semibold">{{ $os['lines_count'] }}</td>
                            <td class="text-right font-bold text-neutral-800 whitespace-nowrap">{{ number_format($os['total_amount'], 0, ',', '.') }}₫</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Khối Quy đổi tiền cuối Sau VAT -> Trước VAT 10% --}}
    <div class="col-span-12">
        <div class="bg-gradient-to-r from-indigo-50 via-white to-emerald-50 border border-indigo-200 rounded-2xl p-5 shadow-sm">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-center">
                <div class="lg:col-span-4">
                    <label class="block text-xs font-extrabold uppercase tracking-wide text-indigo-900 mb-1">
                        Tiền cuối xuất hóa đơn (Sau VAT) <span class="text-danger-500">*</span>
                    </label>
                    <div class="flex items-center gap-2">
                        <input type="text" id="targetTotalWithVatInput"
                            value="{{ number_format($prepareData['target_with_vat'], 0, ',', '.') }}"
                            class="form-control font-extrabold text-lg text-emerald-700 border-indigo-300 rounded-xl bg-white"
                            oninput="onTargetTotalInputChanged()">
                        <button type="button" onclick="reallocateItemsToTarget()"
                            class="btn btn-sm bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl px-3 py-2.5 text-xs font-bold whitespace-nowrap shadow-xs"
                            title="Quy đổi tỷ lệ từng dòng hàng sao cho tổng Sau VAT đúng bằng số tiền này">
                            Phân bổ dòng
                        </button>
                    </div>
                    <div class="flex items-center flex-wrap gap-2 mt-1.5">
                        @if($prepareData['vouchers_total'] > 0)
                        <button type="button" onclick="applyQuickTargetAmount({{ (float) $prepareData['vouchers_total'] }})"
                            class="text-[11px] font-semibold px-2 py-0.5 rounded bg-emerald-100 hover:bg-emerald-200 text-emerald-800">
                            = Tiền chuyển vào ({{ number_format($prepareData['vouchers_total'], 0, ',', '.') }}₫)
                        </button>
                        @endif
                        <button type="button" onclick="applyQuickTargetAmount({{ (float) $prepareData['orders_total_amount'] }})"
                            class="text-[11px] font-semibold px-2 py-0.5 rounded bg-blue-100 hover:bg-blue-200 text-blue-800">
                            = Tổng đơn ({{ number_format($prepareData['orders_total_amount'], 0, ',', '.') }}₫)
                        </button>
                    </div>
                </div>

                <div class="lg:col-span-2">
                    <label class="block text-xs font-extrabold uppercase tracking-wide text-neutral-700 mb-1">Thuế suất VAT</label>
                    <select id="vatPercentSelect" class="form-select rounded-xl border-neutral-300 font-bold text-neutral-800" onchange="onVatRateChanged()">
                        @foreach([10 => '10% (Mặc định)', 8 => '8% (Giảm thuế)', 5 => '5%', 0 => '0% (KCT/0%)'] as $rate => $label)
                            <option value="{{ $rate }}" {{ (float)$prepareData['vat_percent'] == $rate ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="lg:col-span-6 grid grid-cols-3 gap-3">
                    <div class="bg-white border border-blue-200 rounded-xl p-3 text-center">
                        <div class="text-[11px] font-semibold text-neutral-500 uppercase">Tiền trước VAT</div>
                        <div id="summaryPreVatDisplay" class="text-base sm:text-lg font-extrabold text-blue-700 mt-0.5">
                            {{ number_format($prepareData['pre_vat_amount'], 0, ',', '.') }}₫
                        </div>
                        <div class="text-[10px] text-neutral-400">Sau VAT ÷ (1 + VAT%)</div>
                    </div>
                    <div class="bg-white border border-amber-200 rounded-xl p-3 text-center">
                        <div class="text-[11px] font-semibold text-neutral-500 uppercase">Tiền thuế VAT (<span id="vatRateBadge">{{ (float)$prepareData['vat_percent'] }}</span>%)</div>
                        <div id="summaryTaxDisplay" class="text-base sm:text-lg font-extrabold text-amber-700 mt-0.5">
                            {{ number_format($prepareData['tax_amount'], 0, ',', '.') }}₫
                        </div>
                        <div class="text-[10px] text-neutral-400">Cân đối tròn từng đồng</div>
                    </div>
                    <div class="bg-white border border-emerald-300 rounded-xl p-3 text-center">
                        <div class="text-[11px] font-semibold text-neutral-500 uppercase">Tổng tiền Sau VAT</div>
                        <div id="summaryWithVatDisplay" class="text-base sm:text-lg font-extrabold text-emerald-700 mt-0.5">
                            {{ number_format($prepareData['target_with_vat'], 0, ',', '.') }}₫
                        </div>
                        <div id="summaryDeltaBadge" class="text-[10px] text-emerald-600 font-semibold">Khớp tiền chuyển vào</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Khối Cấu hình Phát hành & Thông tin Người mua --}}
    <div class="col-span-12 lg:col-span-4">
        <div class="bg-white border border-neutral-200 rounded-2xl p-5 shadow-sm space-y-4">
            <div class="flex items-center justify-between border-b border-neutral-100 pb-2.5">
                <h6 class="text-sm font-bold text-neutral-800 m-0 flex items-center gap-1.5">
                    <iconify-icon icon="lucide:file-badge" class="text-base text-indigo-600"></iconify-icon>
                    Hồ sơ V-Invoice &amp; Người mua
                </h6>
                <div class="inline-flex rounded-lg border border-neutral-200 p-0.5 bg-neutral-100">
                    @php $defMode = $vinvoiceConfig['default_mode'] ?? 'tpt'; @endphp
                    <button type="button" id="btnModeTpt" onclick="switchInvoiceMode('tpt')"
                        class="px-2.5 py-1 rounded-md text-xs font-bold transition {{ $defMode === 'tpt' ? 'bg-blue-600 text-white shadow-xs' : 'text-neutral-600' }}">
                        TPT (Thường)
                    </button>
                    <button type="button" id="btnModeMpt" onclick="switchInvoiceMode('mpt')"
                        class="px-2.5 py-1 rounded-md text-xs font-bold transition {{ $defMode === 'mpt' ? 'bg-purple-600 text-white shadow-xs' : 'text-neutral-600' }}">
                        MPT (Tính tiền)
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-3 gap-2">
                <div>
                    <label class="block text-[11px] font-semibold text-neutral-600 mb-1">Loại HĐ</label>
                    <input type="text" id="inv_invoice_type" class="form-control form-control-sm rounded-lg border-neutral-300 text-xs"
                        value="{{ $defMode === 'mpt' ? ($vinvoiceConfig['mpt_invoice_type'] ?? '1') : ($vinvoiceConfig['tpt_invoice_type'] ?? '1') }}">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-neutral-600 mb-1">Mã mẫu</label>
                    <input type="text" id="inv_template_code" class="form-control form-control-sm rounded-lg border-neutral-300 font-mono text-xs"
                        value="{{ $defMode === 'mpt' ? ($vinvoiceConfig['mpt_template_code'] ?? '') : ($vinvoiceConfig['tpt_template_code'] ?? '') }}">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-neutral-600 mb-1">Ký hiệu</label>
                    <input type="text" id="inv_invoice_series" class="form-control form-control-sm rounded-lg border-neutral-300 font-mono text-xs"
                        value="{{ $defMode === 'mpt' ? ($vinvoiceConfig['mpt_invoice_series'] ?? '') : ($vinvoiceConfig['tpt_invoice_series'] ?? '') }}">
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-neutral-700 mb-1">Khách hàng liên kết (Gervin)</label>
                <select id="inv_customer_id" class="form-select form-select-sm rounded-lg border-neutral-300 text-xs" onchange="fillBuyerFromCustomer(this)">
                    <option value="">-- Khách lẻ / Tự nhập thông tin --</option>
                    @foreach($customers as $c)
                        <option value="{{ $c->id }}"
                            data-name="{{ $c->name }}"
                            data-address="{{ $c->address }}"
                            data-phone="{{ $c->phone }}"
                            {{ (int)($prepareData['buyer_defaults']['customer_id'] ?? 0) === (int)$c->id ? 'selected' : '' }}>
                            {{ $c->customer_code ? "[{$c->customer_code}] " : '' }}{{ $c->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-neutral-700 mb-1">MST người mua</label>
                    <input type="text" id="inv_buyer_tax_code" value="{{ $prepareData['buyer_defaults']['buyerTaxCode'] ?? '' }}" placeholder="Để trống nếu khách lẻ"
                        class="form-control form-control-sm rounded-lg border-neutral-300 text-xs font-mono">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-neutral-700 mb-1">Tên người mua</label>
                    <input type="text" id="inv_buyer_name" value="{{ $prepareData['buyer_defaults']['buyerName'] ?? '' }}"
                        class="form-control form-control-sm rounded-lg border-neutral-300 text-xs">
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-neutral-700 mb-1">Tên đơn vị (Công ty)</label>
                <input type="text" id="inv_buyer_legal_name" value="{{ $prepareData['buyer_defaults']['buyerLegalName'] ?? '' }}" placeholder="Tên công ty trên hóa đơn VAT"
                    class="form-control form-control-sm rounded-lg border-neutral-300 text-xs">
            </div>

            <div>
                <label class="block text-xs font-semibold text-neutral-700 mb-1">Địa chỉ người mua</label>
                <input type="text" id="inv_buyer_address" value="{{ $prepareData['buyer_defaults']['buyerAddressLine'] ?? '' }}"
                    class="form-control form-control-sm rounded-lg border-neutral-300 text-xs">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-neutral-700 mb-1">Email nhận HĐ</label>
                    <input type="email" id="inv_buyer_email" value="{{ $prepareData['buyer_defaults']['buyerEmail'] ?? '' }}" placeholder="email@khachhang.vn"
                        class="form-control form-control-sm rounded-lg border-neutral-300 text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-neutral-700 mb-1">Số ĐT / CCCD</label>
                    <input type="text" id="inv_buyer_phone" value="{{ $prepareData['buyer_defaults']['buyerPhoneNumber'] ?? '' }}"
                        class="form-control form-control-sm rounded-lg border-neutral-300 text-xs">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3 items-end">
                <div>
                    <label class="block text-xs font-semibold text-neutral-700 mb-1">Hình thức TT</label>
                    <select id="inv_payment_method" class="form-select form-select-sm rounded-lg border-neutral-300 text-xs">
                        <option value="TM/CK" selected>TM/CK</option>
                        <option value="CK">Chuyển khoản (CK)</option>
                        <option value="TM">Tiền mặt (TM)</option>
                    </select>
                </div>
                <div class="pb-1.5">
                    <label class="inline-flex items-center gap-2 cursor-pointer text-xs font-semibold text-neutral-700">
                        <input type="checkbox" id="inv_payment_status" checked class="form-check-input rounded border-neutral-300 text-indigo-600">
                        <span>Đã thanh toán</span>
                    </label>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-neutral-700 mb-1">Ghi chú hóa đơn</label>
                <input type="text" id="inv_note" placeholder="VD: Theo đơn hàng {{ collect($prepareData['order_summaries'])->pluck('order_code')->implode(', ') }}"
                    class="form-control form-control-sm rounded-lg border-neutral-300 text-xs">
            </div>
        </div>
    </div>

    {{-- Bảng Chi tiết hàng hóa / dịch vụ tổng hợp --}}
    <div class="col-span-12 lg:col-span-8">
        <div class="bg-white border border-neutral-200 rounded-2xl shadow-sm overflow-hidden flex flex-col h-full">
            <div class="px-5 py-4 border-b border-neutral-200 flex flex-wrap items-center justify-between gap-2 bg-neutral-50/70">
                <div>
                    <h6 class="text-sm font-bold text-neutral-800 m-0">Chi tiết các dòng có tiền trên hóa đơn</h6>
                    <p class="text-[11px] text-neutral-500 m-0">
                        Tổng gốc các dòng từ đơn: <strong>{{ number_format($prepareData['raw_items_total'], 0, ',', '.') }}₫</strong>
                        • Tự động bỏ qua dòng 0₫
                    </p>
                </div>
                <div class="flex items-center flex-wrap gap-1.5">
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
                            <th style="width: 90px;">Mã</th>
                            <th>Tên hàng hóa / dịch vụ</th>
                            <th style="width: 72px;">Đơn nguồn</th>
                            <th style="width: 68px;">ĐVT</th>
                            <th class="text-right" style="width: 76px;">SL</th>
                            <th class="text-right" style="width: 112px;">Đơn giá</th>
                            <th class="text-right" style="width: 122px;">Trước VAT</th>
                            <th class="text-right" style="width: 102px;">Thuế VAT</th>
                            <th class="text-right" style="width: 122px;">Sau VAT</th>
                            <th class="text-center" style="width: 42px;"></th>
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
    let currentInvoiceMode = @json($vinvoiceConfig['default_mode'] ?? 'tpt');
    let currentTransactionUuid = '';
    const SOURCE_ORDER_IDS = @json($orderIds);
    const SOURCE_ORDER_CODES = @json(collect($prepareData['order_summaries'])->pluck('order_code')->values()->all());
    const SOURCE_VOUCHER_IDS = @json($voucherIds);

    let invoiceItems = @json($prepareData['calibrated_items']).map(row => ({
        itemCode: row.itemCode || 'SP',
        itemName: row.itemName || '',
        order_code: row.order_code || '',
        unitName: row.unitName || 'Lô',
        quantity: Number(row.quantity || 1),
        unitPrice: Number(row.unitPrice || 0),
        amount: Math.round(Number(row.amount || 0)),
        raw_amount: Math.round(Number(row.raw_amount || row.amount || 0)),
    }));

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

    function getVatRate() {
        return parseFloat(document.getElementById('vatPercentSelect')?.value || '10') || 0;
    }

    function computeReverseVat(withVat, vatPct) {
        withVat = Math.round(withVat);
        if (vatPct <= 0) return { withVat, preVat: withVat, tax: 0 };
        const preVat = Math.round(withVat / (1 + vatPct / 100));
        const tax = withVat - preVat;
        return { withVat, preVat, tax };
    }

    function updateSummaryBanner() {
        const targetWithVat = getTargetWithVat();
        const vatPct = getVatRate();
        const rev = computeReverseVat(targetWithVat, vatPct);

        document.getElementById('vatRateBadge').textContent = vatPct;
        document.getElementById('summaryPreVatDisplay').textContent = fmtVnd(rev.preVat);
        document.getElementById('summaryTaxDisplay').textContent = fmtVnd(rev.tax);
        document.getElementById('summaryWithVatDisplay').textContent = fmtVnd(rev.withVat);

        const itemsPre = invoiceItems.reduce((s, r) => s + Math.round(r.amount || 0), 0);
        const itemsTax = computeItemsTaxes(vatPct, rev).reduce((s, t) => s + t, 0);
        const itemsWith = itemsPre + itemsTax;

        document.getElementById('footPreVatTotal').textContent = fmtVnd(itemsPre);
        document.getElementById('footTaxTotal').textContent = fmtVnd(itemsTax);
        document.getElementById('footWithVatTotal').textContent = fmtVnd(itemsWith);

        const delta = itemsWith - targetWithVat;
        const deltaEl = document.getElementById('summaryDeltaBadge');
        if (Math.abs(delta) === 0) {
            deltaEl.textContent = 'Khớp chính xác tiền chuyển vào';
            deltaEl.className = 'text-[10px] text-emerald-600 font-semibold';
        } else {
            deltaEl.textContent = `Chênh lệch so với dòng hàng: ${delta > 0 ? '+' : ''}${fmtVnd(delta)} (bấm Phân bổ dòng)`;
            deltaEl.className = 'text-[10px] text-amber-600 font-bold';
        }
    }

    function computeItemsTaxes(vatPct, rev) {
        if (vatPct <= 0 || invoiceItems.length === 0) {
            return invoiceItems.map(() => 0);
        }
        const taxes = invoiceItems.map(r => Math.round((r.amount || 0) * vatPct / 100));
        const itemsPre = invoiceItems.reduce((s, r) => s + Math.round(r.amount || 0), 0);
        if (Math.abs(itemsPre - rev.preVat) <= 5) {
            const taxSum = taxes.reduce((s, t) => s + t, 0);
            const diff = rev.tax - taxSum;
            if (diff !== 0 && Math.abs(diff) <= 50) {
                let maxIdx = 0;
                invoiceItems.forEach((r, i) => {
                    if ((r.amount || 0) > (invoiceItems[maxIdx].amount || 0)) maxIdx = i;
                });
                taxes[maxIdx] += diff;
            }
        }
        return taxes;
    }

    function renderInvoiceItems() {
        const tbody = document.getElementById('invoiceItemsBody');
        const vatPct = getVatRate();
        const rev = computeReverseVat(getTargetWithVat(), vatPct);
        const taxes = computeItemsTaxes(vatPct, rev);

        if (invoiceItems.length === 0) {
            tbody.innerHTML = '<tr><td colspan="11" class="text-center py-8 text-xs text-neutral-400">Chưa có dòng hàng nào. Bấm "+ Thêm dòng" để nhập nội dung hóa đơn.</td></tr>';
            updateSummaryBanner();
            return;
        }

        tbody.innerHTML = invoiceItems.map((row, idx) => {
            const taxAmt = taxes[idx] || 0;
            const withVat = Math.round(row.amount || 0) + taxAmt;
            return `
            <tr>
                <td class="text-center text-xs text-neutral-500">${idx + 1}</td>
                <td>
                    <input type="text" value="${escapeHtml(row.itemCode)}" onchange="invoiceItems[${idx}].itemCode = this.value"
                        class="form-control form-control-sm text-xs rounded border-neutral-200 font-mono px-1.5 py-1">
                </td>
                <td>
                    <input type="text" value="${escapeHtml(row.itemName)}" onchange="invoiceItems[${idx}].itemName = this.value"
                        class="form-control form-control-sm text-xs rounded border-neutral-200 font-medium px-2 py-1">
                </td>
                <td class="text-xs text-neutral-500 whitespace-nowrap">${escapeHtml(row.order_code || '—')}</td>
                <td>
                    <input type="text" value="${escapeHtml(row.unitName)}" onchange="invoiceItems[${idx}].unitName = this.value"
                        class="form-control form-control-sm text-xs rounded border-neutral-200 text-center px-1 py-1">
                </td>
                <td>
                    <input type="number" step="0.001" min="0.001" value="${row.quantity}"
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
                <td class="text-center">
                    <button type="button" onclick="removeInvoiceItemRow(${idx})" class="text-danger-600 hover:text-danger-800 p-1" title="Xóa dòng">
                        <iconify-icon icon="lucide:trash-2" class="text-sm"></iconify-icon>
                    </button>
                </td>
            </tr>`;
        }).join('');

        updateSummaryBanner();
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
        if (newQty !== null) row.quantity = Math.max(0.001, parseNum(newQty));
        if (newPrice !== null) row.unitPrice = Math.max(0, parseNum(newPrice));
        row.amount = Math.round(row.quantity * row.unitPrice);
        renderInvoiceItems();
    }

    function onItemAmountChange(idx, newAmt) {
        const row = invoiceItems[idx];
        if (!row) return;
        row.amount = Math.max(0, Math.round(parseNum(newAmt)));
        row.unitPrice = row.quantity > 0 ? Math.round((row.amount / row.quantity) * 100) / 100 : row.amount;
        renderInvoiceItems();
    }

    function onTargetTotalInputChanged() {
        const inp = document.getElementById('targetTotalWithVatInput');
        const val = parseIntMoney(inp.value);
        inp.value = val ? val.toLocaleString('vi-VN') : '0';
        reallocateItemsToTarget();
    }

    function onVatRateChanged() {
        reallocateItemsToTarget();
    }

    function applyQuickTargetAmount(amount) {
        const inp = document.getElementById('targetTotalWithVatInput');
        inp.value = Math.round(amount).toLocaleString('vi-VN');
        reallocateItemsToTarget();
    }

    function reallocateItemsToTarget() {
        const targetWithVat = getTargetWithVat();
        const vatPct = getVatRate();
        const rev = computeReverseVat(targetWithVat, vatPct);

        if (invoiceItems.length === 0) {
            updateSummaryBanner();
            return;
        }

        const weights = invoiceItems.map(r => Math.max(0, Number(r.raw_amount || r.amount || 0)));
        const totalWeight = weights.reduce((s, w) => s + w, 0);

        let running = 0;
        let maxIdx = 0;
        invoiceItems.forEach((row, idx) => {
            let scaled = 0;
            if (totalWeight > 0) {
                scaled = Math.round(rev.preVat * (weights[idx] / totalWeight));
            } else {
                scaled = idx === 0 ? rev.preVat : 0;
            }
            if (scaled > (invoiceItems[maxIdx]?.amount ?? -1)) maxIdx = idx;
            row.amount = scaled;
            row.unitPrice = row.quantity > 0 ? Math.round((scaled / row.quantity) * 100) / 100 : scaled;
            running += scaled;
        });

        const diff = rev.preVat - running;
        if (diff !== 0 && invoiceItems[maxIdx]) {
            invoiceItems[maxIdx].amount = Math.max(0, invoiceItems[maxIdx].amount + diff);
            invoiceItems[maxIdx].unitPrice = invoiceItems[maxIdx].quantity > 0
                ? Math.round((invoiceItems[maxIdx].amount / invoiceItems[maxIdx].quantity) * 100) / 100
                : invoiceItems[maxIdx].amount;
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
                ex.quantity = Math.round((ex.quantity + row.quantity) * 1000) / 1000;
                ex.amount = Math.round(ex.amount + row.amount);
                ex.raw_amount = Math.round((ex.raw_amount || 0) + (row.raw_amount || 0));
                ex.unitPrice = ex.quantity > 0 ? Math.round((ex.amount / ex.quantity) * 100) / 100 : ex.amount;
                if (row.order_code && !ex.order_code.includes(row.order_code)) {
                    ex.order_code = [ex.order_code, row.order_code].filter(Boolean).join(', ');
                }
            }
        });
        invoiceItems = Array.from(grouped.values());
        renderInvoiceItems();
    }

    function collapseToSingleSummaryRow() {
        const rev = computeReverseVat(getTargetWithVat(), getVatRate());
        const codes = SOURCE_ORDER_CODES.join(', ');
        invoiceItems = [{
            itemCode: 'TONGHOP',
            itemName: codes ? `Sản phẩm & gia công nội thất theo đơn ${codes}` : 'Sản phẩm & gia công nội thất',
            order_code: codes,
            unitName: 'Lô',
            quantity: 1,
            unitPrice: rev.preVat,
            amount: rev.preVat,
            raw_amount: rev.preVat,
        }];
        renderInvoiceItems();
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
            btnMpt.className = 'px-2.5 py-1 rounded-md text-xs font-bold transition bg-purple-600 text-white shadow-xs';
            btnTpt.className = 'px-2.5 py-1 rounded-md text-xs font-bold transition text-neutral-600';
        } else {
            btnTpt.className = 'px-2.5 py-1 rounded-md text-xs font-bold transition bg-blue-600 text-white shadow-xs';
            btnMpt.className = 'px-2.5 py-1 rounded-md text-xs font-bold transition text-neutral-600';
        }
    }

    function fillBuyerFromCustomer(sel) {
        const opt = sel.options[sel.selectedIndex];
        if (!opt || !opt.value) return;
        const name = opt.dataset.name || '';
        const addr = opt.dataset.address || '';
        const phone = opt.dataset.phone || '';
        if (name) {
            document.getElementById('inv_buyer_name').value = name;
            if (!document.getElementById('inv_buyer_legal_name').value) {
                document.getElementById('inv_buyer_legal_name').value = name;
            }
        }
        if (addr) document.getElementById('inv_buyer_address').value = addr;
        if (phone) document.getElementById('inv_buyer_phone').value = phone;
    }

    function collectVinvoicePayload() {
        const vatPct = getVatRate();
        const targetWithVat = getTargetWithVat();
        const rev = computeReverseVat(targetWithVat, vatPct);
        const taxes = computeItemsTaxes(vatPct, rev);

        return {
            mode: currentInvoiceMode,
            vat_percent: vatPct,
            target_total_with_tax: targetWithVat,
            transaction_uuid: currentTransactionUuid || null,
            invoice_type: document.getElementById('inv_invoice_type').value.trim(),
            template_code: document.getElementById('inv_template_code').value.trim(),
            invoice_series: document.getElementById('inv_invoice_series').value.trim(),
            customer_id: document.getElementById('inv_customer_id').value || null,
            order_ids: SOURCE_ORDER_IDS,
            accounting_voucher_ids: SOURCE_VOUCHER_IDS,
            buyer_name: document.getElementById('inv_buyer_name').value.trim(),
            buyer_legal_name: document.getElementById('inv_buyer_legal_name').value.trim(),
            buyer_tax_code: document.getElementById('inv_buyer_tax_code').value.trim(),
            buyer_address: document.getElementById('inv_buyer_address').value.trim(),
            buyer_email: document.getElementById('inv_buyer_email').value.trim(),
            buyer_phone: document.getElementById('inv_buyer_phone').value.trim(),
            payment_method_name: document.getElementById('inv_payment_method').value,
            payment_status: document.getElementById('inv_payment_status').checked,
            invoice_note: document.getElementById('inv_note').value.trim(),
            items: invoiceItems.map((r, idx) => ({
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

    async function submitVinvoiceAction(kind) {
        if (invoiceItems.length === 0) {
            alert('Vui lòng có ít nhất 1 dòng hàng hóa/dịch vụ.');
            return;
        }
        const payload = collectVinvoicePayload();
        if (payload.target_total_with_tax <= 0) {
            alert('Số tiền xuất hóa đơn phải lớn hơn 0.');
            return;
        }

        if (kind === 'issue') {
            const rev = computeReverseVat(payload.target_total_with_tax, payload.vat_percent);
            const buyer = payload.buyer_legal_name || payload.buyer_name || 'Khách lẻ';
            const ok = confirm(
                `Xác nhận PHÁT HÀNH HÓA ĐƠN CHÍNH THỨC lên Viettel V-Invoice?\n\n` +
                `- Chế độ: ${payload.mode.toUpperCase()} (${payload.template_code} / ${payload.invoice_series})\n` +
                `- Người mua: ${buyer}\n` +
                `- Tiền trước VAT: ${fmtVnd(rev.preVat)}\n` +
                `- Thuế VAT (${payload.vat_percent}%): ${fmtVnd(rev.tax)}\n` +
                `- Tổng thanh toán Sau VAT: ${fmtVnd(rev.withVat)}`
            );
            if (!ok) return;
        }

        const urls = {
            preview: '{{ route("invoices.preview-draft") }}',
            draft: '{{ route("invoices.save-draft") }}',
            issue: '{{ route("invoices.issue") }}',
        };
        const statusEl = document.getElementById('vinvoiceActionStatus');
        const btnIds = ['btnPreviewVinvoice', 'btnSaveDraftVinvoice', 'btnIssueVinvoice'];
        btnIds.forEach(id => {
            const b = document.getElementById(id);
            if (b) b.disabled = true;
        });
        statusEl.textContent = 'Đang kết nối Viettel V-Invoice...';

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
                statusEl.innerHTML = `<span class="text-danger-600 font-bold">${escapeHtml(data.message || 'Thao tác thất bại.')}</span>`;
                alert(data.message || 'Thao tác thất bại.');
                return;
            }

            if (data.transaction_uuid) {
                currentTransactionUuid = data.transaction_uuid;
            }

            if (kind === 'preview' && data.pdf_base64) {
                statusEl.innerHTML = `<span class="text-emerald-700 font-bold">Đã tải xong bản xem trước PDF nháp.</span>`;
                openVinvoicePdfPreview(data.pdf_base64, data.file_name || 'preview.pdf');
            } else {
                statusEl.innerHTML = `<span class="text-emerald-700 font-bold">${escapeHtml(data.message || 'Thành công')}</span>`;
                alert(data.message || 'Thành công!');
                if (data.redirect_url) {
                    window.location.href = data.redirect_url;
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
        renderInvoiceItems();
    });
</script>
@endsection
