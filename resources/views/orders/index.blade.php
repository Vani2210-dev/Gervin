@extends('layout.layout')
@php
    $title    = 'Đơn hàng';
    $subTitle = 'Danh sách đơn hàng';
@endphp

@section('content')

<style>
    #orders-list-card .bulk-order-select-col {
        display: none;
    }
    #orders-list-card.is-bulk-delete-mode .bulk-order-select-col {
        display: table-cell;
    }
    #orders-list-card.is-bulk-delete-mode thead th:last-child,
    #orders-list-card.is-bulk-delete-mode tbody td:last-child {
        display: none;
    }
</style>

<div class="grid grid-cols-12 gap-y-4">
    <div class="col-span-12">
        @if(!empty($invoiceMode))
            @php
                $vPosSum = (float) ($invoiceVouchers ?? collect())->filter(fn($v) => (float)$v->amount > 0)->sum('amount');
                $vNetSum = (float) ($invoiceVouchers ?? collect())->sum('amount');
                $vTransferAmount = $vPosSum > 0 ? round($vPosSum) : round(abs($vNetSum));
                $vPreVat10 = $vTransferAmount > 0 ? round($vTransferAmount / 1.1) : 0;
                $vTax10 = $vTransferAmount - $vPreVat10;

                // Gom nhóm chứng từ theo khách hàng để hiển thị chip lọc nhanh theo từng khách
                $voucherCustomerChips = [];
                foreach (($invoiceVouchers ?? collect()) as $vc) {
                    $cId = $vc->customer_id ? (string) $vc->customer_id : ('unlinked_' . mb_strtolower(trim((string) ($vc->object_name ?: $vc->id))));
                    if (!isset($voucherCustomerChips[$cId])) {
                        $voucherCustomerChips[$cId] = [
                            'customer_id' => $vc->customer_id,
                            'label'       => $vc->customer?->name ?: ($vc->object_name ?: ('Chứng từ #' . $vc->id)),
                            'count'       => 0,
                            'amount'      => 0.0,
                        ];
                    }
                    $voucherCustomerChips[$cId]['count']++;
                    $amt = (float) $vc->amount;
                    $voucherCustomerChips[$cId]['amount'] += ($amt > 0 ? $amt : 0);
                }
                $allSelectedVoucherCustIds = collect($voucherCustomerChips)->pluck('customer_id')->filter()->values()->all();
            @endphp
            <div class="bg-indigo-50 border border-indigo-200 rounded-2xl p-4 sm:p-5 shadow-sm flex flex-col gap-2.5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-start gap-3 min-w-0 flex-1">
                        <span class="w-10 h-10 rounded-xl bg-indigo-600 text-white flex items-center justify-center shrink-0 mt-0.5 shadow-xs">
                            <iconify-icon icon="hugeicons:invoice-03" class="text-2xl"></iconify-icon>
                        </span>
                        <div class="min-w-0">
                            <div class="flex items-center flex-wrap gap-2">
                                <span class="text-sm font-bold text-indigo-950">Chế độ Chọn đơn Xuất hóa đơn V-Invoice</span>
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-indigo-100 text-indigo-700 border border-indigo-200">Tích chọn nhiều đơn (cùng hoặc nhiều khách đều tự tách tab)</span>
                            </div>
                            @if(isset($invoiceVouchers) && $invoiceVouchers->isNotEmpty())
                                <div class="mt-1.5 text-xs text-indigo-900 flex flex-wrap items-center gap-x-4 gap-y-1">
                                    <span>
                                        Dòng tiền đã chọn ({{ $invoiceVouchers->count() }} CT • {{ count($voucherCustomerChips) }} khách):
                                        <strong>{{ $invoiceVouchers->pluck('voucher_code')->filter()->implode(', ') ?: 'Chứng từ #' . $invoiceVouchers->pluck('id')->implode(', #') }}</strong>
                                    </span>
                                    <span>Tổng tiền vào: <strong class="text-emerald-700">{{ number_format($vTransferAmount, 0, ',', '.') }}₫</strong></span>
                                    <span>Trước VAT (10%): <strong>{{ number_format($vPreVat10, 0, ',', '.') }}₫</strong></span>
                                    <span>Thuế VAT (10%): <strong>{{ number_format($vTax10, 0, ',', '.') }}₫</strong></span>
                                </div>
                            @else
                                <p class="mt-1 mb-0 text-xs text-indigo-800">
                                    Chưa chọn dòng tiền bên Kế toán — có thể tích chọn nhiều đơn của 1 hoặc nhiều khách hàng, hệ thống tự tách thành từng tab theo khách để xuất dần.
                                </p>
                            @endif
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0 flex-wrap">
                        @if(request()->filled('filter_customer_id') || request()->filled('filter_customer_ids'))
                        <a href="{{ route('orders.index', request()->except(['filter_customer_id', 'filter_customer_ids', 'page'])) }}"
                           class="btn btn-sm bg-white border border-indigo-300 text-indigo-700 hover:bg-indigo-100 rounded-lg px-3 py-1.5 text-xs font-semibold">
                            Hiện đơn tất cả KH
                        </a>
                        @endif
                        <a href="{{ route('accounting.index') }}"
                           onclick="clearInvoiceOrderStorage()"
                           class="btn btn-sm bg-white border border-neutral-300 text-neutral-700 hover:bg-neutral-100 rounded-lg px-3 py-1.5 text-xs font-semibold">
                            ← Về Kế toán
                        </a>
                        <a href="{{ route('orders.index') }}"
                           onclick="clearInvoiceOrderStorage()"
                           class="btn btn-sm bg-neutral-700 hover:bg-neutral-800 text-white rounded-lg px-3 py-1.5 text-xs font-semibold">
                            Thoát chế độ xuất HĐ
                        </a>
                    </div>
                </div>

                @if(count($voucherCustomerChips) >= 1)
                <div class="flex flex-wrap items-center gap-1.5 pt-2 border-t border-indigo-200/70">
                    <span class="text-[11px] font-bold text-indigo-800 mr-1">Lọc nhanh:</span>
                    <a href="{{ route('orders.index', request()->except(['filter_customer_id', 'filter_customer_ids', 'page'])) }}"
                       class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border transition {{ !request()->filled('filter_customer_id') && !request()->filled('filter_customer_ids') ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-indigo-700 border-indigo-200 hover:bg-indigo-100' }}">
                        Tất cả khách hàng (mọi KH)
                    </a>
                    @if(count($allSelectedVoucherCustIds) > 1)
                    <a href="{{ route('orders.index', array_merge(request()->except(['filter_customer_id', 'page']), ['filter_customer_ids' => implode(',', $allSelectedVoucherCustIds)])) }}"
                       class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border transition {{ !request()->filled('filter_customer_id') && request()->filled('filter_customer_ids') ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-indigo-700 border-indigo-200 hover:bg-indigo-100' }}">
                        Chỉ {{ count($allSelectedVoucherCustIds) }} KH có dòng tiền
                    </a>
                    @endif
                    @foreach($voucherCustomerChips as $chip)
                        @if($chip['customer_id'])
                        <a href="{{ route('orders.index', array_merge(request()->except(['filter_customer_ids', 'page']), ['filter_customer_id' => $chip['customer_id']])) }}"
                           class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold border transition {{ (string)request('filter_customer_id') === (string)$chip['customer_id'] ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-neutral-700 border-indigo-200 hover:bg-indigo-100' }}">
                            {{ $chip['label'] }} ({{ $chip['count'] }} CT • {{ number_format($chip['amount'], 0, ',', '.') }}₫)
                        </a>
                        @else
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-white/70 text-neutral-600 border border-neutral-200">
                            {{ $chip['label'] }} ({{ $chip['count'] }} CT • {{ number_format($chip['amount'], 0, ',', '.') }}₫)
                        </span>
                        @endif
                    @endforeach
                </div>
                @endif
            </div>
        @else
        {{-- Statistics Grid --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 {{ !empty($isViewingNhapKho) ? 'lg:grid-cols-3' : 'lg:grid-cols-4' }} gap-4 sm:gap-6">
            <!-- Card 1: Tổng đơn hàng -->
            <div class="bg-white border border-neutral-200 rounded-2xl p-5 shadow-sm flex items-center gap-4 transition-all hover:shadow-md">
                <div class="w-12 h-12 rounded-xl {{ !empty($isViewingNhapKho) ? 'bg-sky-50 text-sky-600' : 'bg-primary-50 text-primary-600' }} flex items-center justify-center text-2xl flex-shrink-0">
                    <iconify-icon icon="{{ !empty($isViewingNhapKho) ? 'lucide:warehouse' : 'lucide:shopping-bag' }}"></iconify-icon>
                </div>
                <div class="min-w-0 flex-1">
                    <div class="text-xs text-neutral-500 font-medium mb-1 flex items-center gap-1.5 flex-wrap">
                        <span>{{ !empty($isViewingNhapKho) ? 'Lệnh sản xuất nội bộ' : 'Tổng đơn hàng' }}</span>
                        <span class="text-[10px] font-normal text-neutral-400 capitalize whitespace-nowrap">({{ $dateLabel }})</span>
                    </div>
                    <div class="text-xl font-bold text-neutral-800">{{ number_format($totalOrdersCount, 0, ',', '.') }} <span class="text-sm font-medium text-neutral-500">đơn</span></div>
                </div>
            </div>

            <!-- Card 2: Tổng số tấm -->
            <div class="bg-white border border-neutral-200 rounded-2xl p-5 shadow-sm flex items-center gap-4 transition-all hover:shadow-md">
                <div class="w-12 h-12 rounded-xl bg-amber-50 flex items-center justify-center text-amber-600 text-2xl flex-shrink-0">
                    <iconify-icon icon="solar:layers-minimalistic-bold-duotone"></iconify-icon>
                </div>
                <div class="min-w-0 flex-1">
                    <div class="text-xs text-neutral-500 font-medium mb-1 flex items-center gap-1.5 flex-wrap">
                        <span>Tổng số tấm</span>
                        <span class="text-[10px] font-normal text-neutral-400 capitalize whitespace-nowrap">({{ $dateLabel }})</span>
                    </div>
                    <div class="text-xl font-bold text-neutral-800">
                        {{ floatval($totalSheetsSum ?? 0) == intval($totalSheetsSum ?? 0) ? number_format($totalSheetsSum ?? 0, 0, ',', '.') : number_format($totalSheetsSum ?? 0, 1, ',', '.') }}
                        <span class="text-sm font-medium text-neutral-500">tấm</span>
                    </div>
                </div>
            </div>

            <!-- Card 3: Tổng diện tích -->
            <div class="bg-white border border-neutral-200 rounded-2xl p-5 shadow-sm flex items-center gap-4 transition-all hover:shadow-md">
                <div class="w-12 h-12 rounded-xl bg-emerald-50 flex items-center justify-center text-emerald-600 text-2xl flex-shrink-0">
                    <iconify-icon icon="solar:maximize-square-3-bold-duotone"></iconify-icon>
                </div>
                <div class="min-w-0 flex-1">
                    <div class="text-xs text-neutral-500 font-medium mb-1 flex items-center gap-1.5 flex-wrap">
                        <span>Tổng diện tích</span>
                        <span class="text-[10px] font-normal text-neutral-400 capitalize whitespace-nowrap">({{ $dateLabel }})</span>
                    </div>
                    <div class="text-xl font-bold text-neutral-800">
                        {{ number_format($totalAreaSum ?? 0, 2, ',', '.') }}
                        <span class="text-sm font-medium text-neutral-500">m²</span>
                    </div>
                </div>
            </div>

            @if(empty($isViewingNhapKho))
            <!-- Card 4: Tổng tiền hàng (Ẩn khi xem đơn nhập kho vì không tính tiền) -->
            <div class="bg-white border border-neutral-200 rounded-2xl p-5 shadow-sm flex items-center gap-4 transition-all hover:shadow-md">
                <div class="w-12 h-12 rounded-xl bg-blue-50 flex items-center justify-center text-blue-600 text-2xl flex-shrink-0">
                    <iconify-icon icon="lucide:circle-dollar-sign"></iconify-icon>
                </div>
                <div class="min-w-0 flex-1">
                    <div class="text-xs text-neutral-500 font-medium mb-1 flex items-center gap-1.5 flex-wrap">
                        <span>Tổng tiền hàng</span>
                        <span class="text-[10px] font-normal text-neutral-400 capitalize whitespace-nowrap">({{ $dateLabel }})</span>
                    </div>
                    <div class="text-xl font-bold text-neutral-800">{{ number_format($totalAmountSum, 0, ',', '.') }}₫</div>
                </div>
            </div>
            @endif
        </div>
        @endif
    </div>

    <div class="col-span-12">
        <div id="orders-list-card" class="card h-full rounded-xl border-0 overflow-hidden">
            {{-- Header --}}
            <div class="card-header border-b border-neutral-200 bg-white py-4 px-6 flex flex-col gap-3">
                {{-- Tầng 1: Tìm kiếm, Bộ lọc nhanh & Các nút hành động chính --}}
                <div class="flex items-center justify-between flex-wrap gap-3">
                    <div class="flex items-center flex-wrap gap-2">
                        {{-- Search --}}
                        <form method="GET" action="{{ route('orders.index') }}" class="navbar-search">
                            @foreach(\App\Support\ExcelFilterHelper::flattenQueryParams(request()->except(['search', 'page'])) as $qp)
                                <input type="hidden" name="{{ $qp['name'] }}" value="{{ $qp['value'] }}">
                            @endforeach
                            <div class="relative">
                                <iconify-icon icon="solar:magnifer-linear" class="absolute left-3 top-1/2 -translate-y-1/2 text-neutral-400 text-base"></iconify-icon>
                                <input type="text" name="search" class="form-control form-control-sm border-neutral-200 rounded-lg pl-9 pr-3 w-60 md:w-72" placeholder="Tìm kiếm đơn hàng..." value="{{ $search }}">
                            </div>
                        </form>

                        @php
                            $isViewingDrafts = request('filter_status') === 'draft';
                        @endphp

                        @if($isViewingDrafts)
                        <a href="{{ route('orders.index') }}"
                            class="btn bg-amber-500 hover:bg-amber-600 text-white text-xs btn-sm px-3 py-2 rounded-lg flex items-center gap-1 font-medium shadow-2xs transition-all" title="Quay lại danh sách đơn hàng chính thức">
                            <iconify-icon icon="lucide:arrow-left" class="text-base"></iconify-icon>
                            Đơn nháp (Quay lại)
                        </a>
                        @else
                        <a href="{{ route('orders.index', ['filter_status' => 'draft']) }}"
                            class="btn bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-200 text-xs btn-sm px-3 py-2 rounded-lg flex items-center gap-1 font-semibold transition-all shadow-2xs" title="Xem tất cả đơn nháp đang lưu tạm">
                            <iconify-icon icon="lucide:file-text" class="text-base text-amber-600"></iconify-icon>
                            Đơn nháp <span class="bg-amber-200/80 text-amber-900 text-[10px] px-1.5 py-0.2 rounded-full font-bold ml-0.5">{{ $draftOrdersCount ?? 0 }}</span>
                        </a>
                        @endif

                        @if(!empty($isViewingNhapKho))
                        <a href="{{ route('orders.index') }}"
                            class="btn bg-sky-600 hover:bg-sky-700 text-white text-xs btn-sm px-3 py-2 rounded-lg flex items-center gap-1 font-medium shadow-2xs transition-all" title="Quay lại danh sách đơn hàng thông thường">
                            <iconify-icon icon="lucide:arrow-left" class="text-base"></iconify-icon>
                            Lệnh sản xuất (Quay lại)
                        </a>
                        @else
                        <a href="{{ route('orders.index', ['filter_nhap_kho' => '1']) }}"
                            class="btn bg-sky-50 hover:bg-sky-100 text-sky-700 border border-sky-200 text-xs btn-sm px-3 py-2 rounded-lg flex items-center gap-1 font-semibold transition-all shadow-2xs" title="Xem tất cả lệnh sản xuất nội bộ">
                            <iconify-icon icon="lucide:wrench" class="text-base text-sky-600"></iconify-icon>
                            Lệnh sản xuất <span class="bg-sky-200/80 text-sky-900 text-[10px] px-1.5 py-0.2 rounded-full font-bold ml-0.5">{{ $nhapKhoOrdersCount ?? 0 }}</span>
                        </a>
                        @endif

                        @php
                            $detailedFilterKeys = [
                                'filter_customer_id', 'filter_market_group_id', 'filter_status', 'filter_type',
                                'filter_relation_type', 'filter_approval', 'filter_payment_status',
                                'filter_supply_code', 'filter_min_amount', 'filter_max_amount',
                                'filter_deadline_status', 'filter_deadline_from', 'filter_deadline_to',
                            ];
                            $activeFilterCount = collect($detailedFilterKeys)->filter(fn($k) => request()->filled($k))->count();
                            if (request()->filled('filter_warehouse_status') && request('filter_warehouse_status') !== 'all') {
                                $activeFilterCount++;
                            }
                            $hasActiveDateFilter = request()->filled('start_date') || request()->filled('end_date')
                                || request()->filled('filter_start_date') || request()->filled('filter_end_date')
                                || (request()->filled('date_preset') && request('date_preset') !== 'all')
                                || ($dateMode !== 'all' && request()->filled('date_mode'));
                            if ($hasActiveDateFilter) {
                                $activeFilterCount++;
                            }
                            $hasExcelColFilter = !empty(\App\Support\ExcelFilterHelper::parseFilters(request())) || request()->filled('excel_sort_col');
                            $hasAnyFilter = $activeFilterCount > 0 || trim((string)$search) !== '' || $hasExcelColFilter;
                        @endphp

                        <button type="button" onclick="openModal('filter-modal')"
                            class="btn text-xs btn-sm px-3 py-2 rounded-lg flex items-center gap-1.5 font-semibold transition {{ $activeFilterCount > 0 ? 'bg-primary-50 text-primary-700 border border-primary-200 hover:bg-primary-100' : 'bg-light-600 text-neutral-700 hover:bg-neutral-200' }}">
                            <iconify-icon icon="solar:filter-outline" class="text-base"></iconify-icon>
                            <span>Lọc</span>
                            @if($activeFilterCount > 0)
                                <span class="bg-primary-600 text-white text-[10px] px-1.5 py-0.2 rounded-full font-bold">{{ $activeFilterCount }}</span>
                            @endif
                        </button>
                        @if($hasAnyFilter)
                        <a href="{{ route('orders.index', array_filter(['filter_nhap_kho' => !empty($isViewingNhapKho) ? '1' : null, 'per_page' => $perPage != 10 ? $perPage : null, 'invoice_mode' => !empty($invoiceMode) ? '1' : null, 'accounting_voucher_ids' => !empty($invoiceVoucherIds) ? implode(',', $invoiceVoucherIds) : null])) }}" class="btn text-xs btn-sm px-3 py-2 rounded-lg flex items-center gap-1 text-danger-600 bg-danger-50 hover:bg-danger-100 transition">
                            <iconify-icon icon="solar:close-circle-outline" class="text-base"></iconify-icon>
                            Xóa lọc
                        </a>
                        @endif
                    </div>

                    @php
                        $canCompleteOrders = auth()->user() && auth()->user()->hasRole('Admin');
                        $canBulkDeleteOrders = auth()->user()?->can('delete order');
                        $canBulkInvoiceOrders = auth()->user()?->can('issue invoice');
                        $canBulkSelectOrders = $canBulkDeleteOrders || $canBulkInvoiceOrders;
                    @endphp
                    <div class="flex items-center gap-2">
                        {{-- Nút cài đặt cảnh báo deadline --}}
                        <button type="button" onclick="openDeadlineSettings()" class="btn bg-light-600 text-xs btn-sm p-2 rounded-lg flex items-center gap-1 text-neutral-700 hover:bg-neutral-200 transition shadow-2xs" title="Cài đặt cảnh báo deadline">
                            <iconify-icon icon="lucide:settings" class="text-base"></iconify-icon>
                        </button>
                        {{-- Nút Xuất Excel toàn bộ danh sách đơn theo bộ lọc --}}
                        <a href="{{ route('orders.export', request()->query()) }}"
                            class="btn bg-emerald-600 hover:bg-emerald-700 text-white text-xs btn-sm px-3 py-1.5 rounded-lg flex items-center gap-1.5 shadow-2xs font-semibold transition"
                            title="Xuất danh sách đơn hàng theo bộ lọc ra file Excel">
                            <iconify-icon icon="solar:file-spreadsheet-bold" class="text-base"></iconify-icon>
                            <span>Xuất Excel</span>
                        </a>
                        <x-table-column-toggle table-id="ordersTable" />
                        @if($canCompleteOrders)
                        <button type="button" onclick="openBulkCompleteModal()"
                            class="btn bg-teal-600 hover:bg-teal-700 text-white text-xs btn-sm px-3 py-1.5 rounded-lg flex items-center gap-1.5 shadow-sm font-semibold transition"
                            title="Hoàn thành trọn vẹn tất cả đơn chưa xong từ một ngày trở xuống">
                            <iconify-icon icon="lucide:check-check" class="text-base"></iconify-icon>
                            <span>Hoàn thành theo ngày</span>
                        </button>
                        @endif
                        @can('add order')
                        <a href="{{ route('orders.create') }}"
                            class="btn btn-primary text-xs btn-sm px-3 py-1.5 rounded-lg flex items-center gap-1.5 shadow-sm font-semibold transition">
                            <iconify-icon icon="ic:baseline-plus" class="text-base"></iconify-icon>
                            Tạo đơn hàng
                        </a>
                        @endcan
                        @if($canBulkSelectOrders)
                        <button type="button" onclick="toggleBulkDeleteOrders()"
                            class="js-toggle-bulk-delete btn bg-neutral-600 hover:bg-neutral-700 text-white text-xs btn-sm px-2.5 py-1.5 rounded-lg flex items-center gap-1.5 shadow-2xs font-semibold">
                            <iconify-icon icon="lucide:list-checks" class="text-base text-white"></iconify-icon>
                            <span class="bulk-delete-toggle-label">Chọn nhiều</span>
                        </button>
                        @endif
                    </div>
                </div>

                {{-- Tầng 2: Bộ lọc thời gian & Hiển thị --}}
                <div class="flex items-center justify-between flex-wrap gap-2.5">
                    <div class="flex items-center flex-wrap gap-2">
                        {{-- Bộ lọc ngày tháng chung --}}
                        <x-date-filter :action="route('orders.index')" />
                    </div>

                    {{-- Per page (Giữ nguyên toàn bộ bộ lọc đang áp dụng) --}}
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-medium text-secondary-light mb-0">Hiển thị</span>
                        <form method="GET" action="{{ route('orders.index') }}" id="perPageForm">
                            @foreach(\App\Support\ExcelFilterHelper::flattenQueryParams(request()->except(['per_page', 'page'])) as $qp)
                                <input type="hidden" name="{{ $qp['name'] }}" value="{{ $qp['value'] }}">
                            @endforeach
                            <select name="per_page" class="form-select form-select-sm w-auto border-neutral-200 rounded-lg py-1 px-2 text-xs"
                                onchange="document.getElementById('perPageForm').submit()">
                                @foreach([10, 25, 50, 100, 200, 500] as $option)
                                <option value="{{ $option }}" {{ $perPage == $option ? 'selected' : '' }}>{{ $option }}</option>
                                @endforeach
                            </select>
                        </form>
                    </div>
                </div>
            </div>

            @if($isViewingDrafts)
            <div class="mx-6 mt-4 p-3 bg-amber-50 border border-amber-200 rounded-xl flex items-center justify-between text-xs text-amber-800">
                <div class="flex items-center gap-2">
                    <iconify-icon icon="lucide:info" class="text-base text-amber-600 shrink-0"></iconify-icon>
                    <span>Đang hiển thị danh sách <strong>{{ $totalOrdersCount }} Đơn nháp (lưu tạm)</strong>. Bạn có thể bấm vào Sửa đơn để tiếp tục hoàn thiện hoặc chuyển thành đơn chính thức.</span>
                </div>
                <a href="{{ route('orders.index') }}" class="font-bold underline hover:text-amber-900 shrink-0 ml-2">← Quay lại đơn chính thức</a>
            </div>
            @endif

            @if($canBulkSelectOrders)
            @if($canBulkDeleteOrders)
            <form id="bulkDeleteForm" method="POST" action="{{ route('orders.bulk-destroy') }}" onsubmit="return confirmBulkDeleteOrders();">
                @csrf
                <input type="hidden" name="search" value="{{ $search }}">
                <input type="hidden" name="per_page" value="{{ $perPage }}">

                <input type="hidden" name="filter_customer_id" value="{{ request('filter_customer_id') }}">
                <input type="hidden" name="filter_status" value="{{ request('filter_status') }}">
                <input type="hidden" name="filter_type" value="{{ request('filter_type') }}">
                <input type="hidden" name="filter_start_date" value="{{ request('filter_start_date') }}">
                <input type="hidden" name="filter_end_date" value="{{ request('filter_end_date') }}">
            </form>
            @endif
            <div id="bulkOrderActionBar" class="hidden mx-4 mt-4 mb-0 bg-primary-50 border border-primary-200 rounded-xl px-4 py-3 flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <span class="w-8 h-8 rounded-full bg-primary-100 text-primary-600 flex items-center justify-center">
                        <iconify-icon icon="lucide:check-square" class="text-lg"></iconify-icon>
                    </span>
                    <div>
                        <p class="text-sm font-semibold text-neutral-800 mb-0">
                            Đã chọn <span id="bulkSelectedCount" class="text-primary-600">0</span> đơn hàng
                        </p>
                        <p class="text-xs text-secondary-light mb-0">Thực hiện thao tác với các đơn hàng được chọn.</p>
                    </div>
                </div>
                <div class="flex items-center gap-2 flex-wrap">
                    <button type="button" onclick="clearBulkOrderSelection()" class="btn btn-sm bg-white border border-neutral-200 text-neutral-700 hover:bg-neutral-100 rounded-lg px-3 py-2 flex items-center gap-2">
                        <iconify-icon icon="lucide:x" class="text-base"></iconify-icon>
                        Bỏ chọn
                    </button>
                    @if($canBulkInvoiceOrders)
                    <button type="button" id="btnBulkIssueInvoice" onclick="goToPrepareInvoice()" class="btn btn-sm bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg px-3 py-2 flex items-center gap-2 font-semibold shadow-sm">
                        <iconify-icon icon="hugeicons:invoice-03" class="text-base"></iconify-icon>
                        <span>Xuất hóa đơn</span>
                    </button>
                    @endif
                    <button type="button" id="btnExportBulk" onclick="exportBulkOrders()" class="btn btn-sm bg-success-600 hover:bg-success-700 text-white rounded-lg px-3 py-2 flex items-center gap-2">
                        <iconify-icon icon="lucide:file-spreadsheet" class="text-base"></iconify-icon>
                        Xuất Excel
                    </button>
                    <button type="button" id="btnExportBulkNesting" onclick="exportBulkNestingOrders()" class="btn btn-sm bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-3 py-2 flex items-center gap-2">
                        <iconify-icon icon="lucide:table-2" class="text-base"></iconify-icon>
                        Xuất Nesting
                    </button>
                    @if($canBulkDeleteOrders)
                    <button type="submit" form="bulkDeleteForm" class="btn btn-sm bg-danger-600 hover:bg-danger-700 text-white rounded-lg px-3 py-2 flex items-center gap-2">
                        <iconify-icon icon="lucide:trash-2" class="text-base"></iconify-icon>
                        Xóa đã chọn
                    </button>
                    @endif
                </div>
            </div>
            @endif

            {{-- Table --}}
            <div class="p-1">
                {{-- Flash messages --}}
                @if(session('success'))
                <div class="alert alert-success bg-success-50 text-success-600 border border-success-200 rounded-lg p-4 mb-4">
                    {{ session('success') }}
                </div>
                @endif
                @if(session('error'))
                <div class="alert alert-danger bg-danger-50 text-danger-600 border border-danger-200 rounded-lg p-4 mb-4">
                    {{ session('error') }}
                </div>
                @endif

                @if(!empty($isViewingNhapKho))
                {{-- Thanh lọc nhanh phiếu kho cho Lệnh sản xuất --}}
                <div class="flex items-center gap-2 mb-3 px-1 overflow-x-auto flex-wrap">
                    <span class="text-xs font-semibold text-neutral-500 mr-1 flex items-center gap-1">
                        <iconify-icon icon="solar:box-minimalistic-bold-duotone" class="text-base text-sky-600"></iconify-icon>
                        Lọc phiếu kho:
                    </span>
                    <a href="{{ request()->fullUrlWithQuery(['filter_warehouse_status' => 'all', 'page' => null]) }}"
                       class="px-3 py-1 rounded-full text-xs font-semibold transition-all {{ ($filterWarehouseStatus ?? 'all') === 'all' ? 'bg-sky-600 text-white shadow-2xs' : 'bg-neutral-100 hover:bg-neutral-200 text-neutral-700' }}">
                        Tất cả
                    </a>
                    <a href="{{ request()->fullUrlWithQuery(['filter_warehouse_status' => 'missing_issue', 'page' => null]) }}"
                       class="px-3 py-1 rounded-full text-xs font-semibold transition-all {{ ($filterWarehouseStatus ?? '') === 'missing_issue' ? 'bg-rose-600 text-white shadow-2xs' : 'bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200' }}">
                        Chưa xuất kho
                    </a>
                    <a href="{{ request()->fullUrlWithQuery(['filter_warehouse_status' => 'has_issue', 'page' => null]) }}"
                       class="px-3 py-1 rounded-full text-xs font-semibold transition-all {{ ($filterWarehouseStatus ?? '') === 'has_issue' ? 'bg-rose-700 text-white shadow-2xs' : 'bg-rose-50/60 hover:bg-rose-100 text-rose-700 border border-rose-200' }}">
                        Đã có PXK
                    </a>
                    <a href="{{ request()->fullUrlWithQuery(['filter_warehouse_status' => 'missing_receipt', 'page' => null]) }}"
                       class="px-3 py-1 rounded-full text-xs font-semibold transition-all {{ ($filterWarehouseStatus ?? '') === 'missing_receipt' ? 'bg-primary-600 text-white shadow-2xs' : 'bg-primary-50 hover:bg-primary-100 text-primary-700 border border-primary-200' }}">
                        Chưa nhập kho
                    </a>
                    <a href="{{ request()->fullUrlWithQuery(['filter_warehouse_status' => 'has_receipt', 'page' => null]) }}"
                       class="px-3 py-1 rounded-full text-xs font-semibold transition-all {{ ($filterWarehouseStatus ?? '') === 'has_receipt' ? 'bg-primary-700 text-white shadow-2xs' : 'bg-primary-50/60 hover:bg-primary-100 text-primary-700 border border-primary-200' }}">
                        Đã có PNK
                    </a>
                    <a href="{{ request()->fullUrlWithQuery(['filter_warehouse_status' => 'missing_any', 'page' => null]) }}"
                       class="px-3 py-1 rounded-full text-xs font-semibold transition-all {{ ($filterWarehouseStatus ?? '') === 'missing_any' ? 'bg-amber-600 text-white shadow-2xs' : 'bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200' }}">
                        Thiếu PXK hoặc PNK
                    </a>
                    <a href="{{ request()->fullUrlWithQuery(['filter_warehouse_status' => 'completed_both', 'page' => null]) }}"
                       class="px-3 py-1 rounded-full text-xs font-semibold transition-all {{ ($filterWarehouseStatus ?? '') === 'completed_both' ? 'bg-emerald-600 text-white shadow-2xs' : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200' }}">
                        Đã đủ PXK & PNK
                    </a>
                </div>
                @endif

                <div class="table-responsive scroll-sm">
                    <table class="table bordered-table sm-table mb-0 min-w-[1580px]" id="ordersTable" data-excel-server-url="{{ route('orders.excel-values') }}">
                        <thead>
                            <tr>
                                @if($canBulkSelectOrders)
                                <th scope="col" class="bulk-order-select-col text-center" style="width: 48px; min-width: 48px;">
                                    <input type="checkbox" id="bulkSelectAllOrders" class="form-check-input rounded border-neutral-300 text-primary-600 focus:ring-primary-500">
                                </th>
                                @endif
                                <th scope="col" class="text-center px-3 whitespace-nowrap" style="width: 50px;">STT</th>
                                <th scope="col" class="px-3 whitespace-nowrap" style="min-width: 115px;" data-excel-col="order_code" data-column-key="Mã đơn" title="Mã đơn hàng">Mã đơn</th>
                                <th scope="col" class="px-3 whitespace-nowrap" style="min-width: 90px;" data-excel-col="type" data-column-key="Loại đơn" title="Loại đơn hàng">Loại</th>
                                <th scope="col" class="px-3 whitespace-nowrap" style="min-width: 105px;" data-excel-col="status" data-column-key="Trạng thái" title="Trạng thái đơn hàng">Trạng thái</th>
                                <th scope="col" class="text-center px-3 whitespace-nowrap" style="min-width: 120px;" data-excel-col="invoice_status" data-column-key="Xuất hóa đơn" title="Trạng thái xuất hóa đơn điện tử">Hóa đơn</th>
                                <th scope="col" class="text-center whitespace-nowrap px-3" style="min-width: 145px;" data-excel-col="warehouse" data-column-key="Phiếu kho (PXK / PNK)" title="Phiếu xuất kho / Phiếu nhập kho">PXK / PNK</th>
                                <th scope="col" class="px-3 whitespace-nowrap" style="min-width: 120px;" data-excel-col="construction_name" data-column-key="Tên công trình" title="Tên công trình">Công trình</th>
                                <th scope="col" class="px-3 whitespace-nowrap" style="min-width: 130px;" data-excel-col="customer_name" data-column-key="Tên khách hàng" title="Tên khách hàng">Tên</th>
                                <th scope="col" class="px-3 whitespace-nowrap" style="min-width: 100px;" data-excel-col="market_groups" data-column-key="Nhóm khách hàng" title="Nhóm thị trường">Nhóm</th>
                                <th scope="col" class="text-center whitespace-nowrap px-3" style="min-width: 78px;" data-excel-col="sheets" data-column-key="Số tấm" title="Số tấm">Tấm</th>
                                <th scope="col" class="text-center whitespace-nowrap px-3" style="min-width: 88px;" data-excel-col="area" data-column-key="Tổng diện tích" title="Tổng diện tích (m²)">m²</th>
                                <th scope="col" class="text-end whitespace-nowrap px-3" style="min-width: 110px;" data-excel-col="total_amount" data-column-key="{{ !empty($isViewingNhapKho) ? 'Tính tiền' : 'Tổng tiền' }}" title="Tổng tiền đơn hàng">{{ !empty($isViewingNhapKho) ? 'Tính tiền' : 'Tổng tiền' }}</th>
                                <th scope="col" class="text-center whitespace-nowrap px-3" style="min-width: 120px;" data-excel-col="approval" data-column-key="Tiến trình duyệt" title="Tiến trình phê duyệt">Duyệt</th>
                                <th scope="col" class="px-3 whitespace-nowrap" style="min-width: 100px;" data-excel-col="phone" data-column-key="Số điện thoại" title="Số điện thoại">SĐT</th>
                                <th scope="col" class="px-3 whitespace-nowrap" style="min-width: 120px;" data-excel-col="creator" data-column-key="Người tạo đơn" title="Người tạo đơn">Người tạo</th>
                                <th scope="col" class="whitespace-nowrap px-3" style="min-width: 115px;" data-excel-col="order_date" data-column-key="Ngày tạo đơn" title="Ngày tạo đơn">Ngày tạo</th>
                                <th scope="col" class="whitespace-nowrap px-3" style="min-width: 115px;" data-excel-col="updated_at" data-column-key="Ngày cập nhật" title="Ngày cập nhật">Cập nhật</th>
                                <th scope="col" class="whitespace-nowrap px-3" style="min-width: 105px;" data-excel-col="deadline" data-column-key="Hạn đơn" title="Hạn giao đơn">Hạn</th>
                                <th scope="col" class="text-center whitespace-nowrap px-3" style="width: 120px; min-width: 120px;" data-column-key="Hành động" title="Thao tác">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($orders as $index => $order)
                            @php $stt = $orders->firstItem() + $loop->index; @endphp
                            <tr>
                                @if($canBulkSelectOrders)
                                <td class="bulk-order-select-col text-center align-middle whitespace-nowrap">
                                    <input type="checkbox"
                                        name="order_ids[]"
                                        value="{{ $order->id }}"
                                        data-order-code="{{ $order->order_code }}"
                                        data-type="{{ ucfirst($order->type) }}"
                                        data-status="{{ $order->status }}"
                                        @if($canBulkDeleteOrders) form="bulkDeleteForm" @endif
                                        class="bulk-order-checkbox form-check-input rounded border-neutral-300 text-primary-600 focus:ring-primary-500">
                                </td>
                                @endif
                                <td class="text-center px-3 align-middle whitespace-nowrap">{{ $stt }}</td>
                                <td class="px-3 align-middle whitespace-nowrap">
                                    @php
                                        // Đọc mốc cảnh báo từ cache, mặc định 0 ngày
                                        $deadlineThreshold = \Illuminate\Support\Facades\Cache::get('deadline_warning_days', 0);
                                        $daysLeft = null;
                                        $showWarning = false;
                                        if ($order->deadline && !in_array($order->status, ['completed', 'cancelled', 'draft'])) {
                                            $deadlineDate = \Carbon\Carbon::parse($order->deadline);
                                            $orderDate = \Carbon\Carbon::parse($order->order_date);
                                            $now = \Carbon\Carbon::now();
                                            $daysLeft = (int) $now->diffInDays($deadlineDate, false);
                                            $hoursLeft = $now->diffInHours($deadlineDate, false);
                                            
                                            $isFutureOrder = $orderDate->isFuture();
                                            $showWarning = !$isFutureOrder && $deadlineThreshold > 0 && $hoursLeft <= ($deadlineThreshold * 24);
                                        }
                                    @endphp
                                    <div class="inline-flex items-center gap-1.5 whitespace-nowrap">
                                        <span class="text-sm font-semibold {{ $showWarning ? 'text-danger-600' : 'text-neutral-900' }}">
                                            @if(!empty($order->order_code))
                                                {{ $order->order_code }}
                                            @else
                                                <span class="text-neutral-500 italic font-normal">Đơn nháp #{{ $order->id }}</span>
                                            @endif
                                        </span>
                                        @if($order->isNhapKho())
                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-sky-100 text-sky-800 border border-sky-200">Lệnh SX</span>
                                        @endif
                                        @if($order->relation_type === 'rework')
                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200">Sửa tấm</span>
                                        @elseif($order->relation_type === 'warranty')
                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-purple-100 text-purple-800 border border-purple-200">Bảo hành</span>
                                        @elseif($order->relation_type === 'additional')
                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-success-100 text-success-800 border border-success-200">Bổ sung</span>
                                            @if($order->board_return_status === 'pending')
                                                <span class="px-1 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-300" title="Khách đang giữ ván chưa trả">Chờ trả ván</span>
                                            @elseif($order->board_return_status === 'returned')
                                                <span class="px-1 py-0.5 rounded text-[10px] font-bold bg-sky-100 text-sky-800 border border-sky-200" title="Đã xác nhận trả ván">Đã trả ván</span>
                                            @endif
                                        @elseif($order->relation_type === 'reuse')
                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-blue-100 text-blue-800 border border-blue-200">Tận dụng</span>
                                        @endif

                                        @if((int)($order->production_priority ?? 0) > 0 && !in_array($order->status, ['completed', 'cancelled']))
                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-500 text-white" title="Đơn đang được ưu tiên sản xuất (đồng bộ với /orders/sequence)">Ưu tiên</span>
                                        @endif

                                        @if($showWarning)
                                            <span class="inline-flex items-center text-danger-500" title="{{ $daysLeft < 0 ? 'Quá hạn ' . abs($daysLeft) . ' ngày' : ($daysLeft == 0 ? 'Hôm nay là hạn cuối' : 'Còn ' . $daysLeft . ' ngày') }}">
                                                <iconify-icon icon="lucide:alert-triangle" class="text-xs"></iconify-icon>
                                            </span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-3 align-middle whitespace-nowrap">
                                    @php
                                        $isReworkType = $order->relation_type === 'rework';
                                        $typeColors = [
                                            'acrylic'     => 'bg-primary-100 text-primary-600 border border-primary-200',
                                            'min_late'    => 'bg-warning-100 text-warning-600 border border-warning-200',
                                            'min_late_bm' => 'bg-teal-100 text-teal-700 border border-teal-300',
                                            'glass'       => 'bg-info-100 text-info-600 border border-info-200',
                                            'Flywood'     => 'bg-amber-100 text-amber-700 border border-amber-300',
                                            'lic'         => 'bg-purple-100 text-purple-700 border border-purple-300',
                                            'service'     => 'bg-purple-100 text-purple-700 border border-purple-300',
                                        ];
                                        $typeLabels = [
                                            'acrylic'     => 'Acrylic',
                                            'min_late'    => 'Min-Late',
                                            'min_late_bm' => 'Min-Late BM',
                                            'glass'       => 'Glass',
                                            'Flywood'     => 'Flywood',
                                            'lic'         => 'Gia công lic',
                                            'service'     => 'Dịch vụ & Vật tư',
                                        ];
                                        $displayTypeColor = $isReworkType
                                            ? 'bg-orange-100 text-orange-700 border border-orange-200'
                                            : ($typeColors[$order->type] ?? 'bg-neutral-100 text-neutral-600 border border-neutral-200');
                                        $displayTypeLabel = $isReworkType
                                            ? 'Sửa tấm'
                                            : ($typeLabels[$order->type] ?? ($order->type ?: 'Chưa chọn'));
                                        $canChangeType = !$isReworkType
                                            && (auth()->user()?->can('edit order') || auth()->user()?->hasRole('Admin'))
                                            && !$order->isLockedForEdit(auth()->user());
                                    @endphp
                                    @if($canChangeType)
                                        <button type="button"
                                            onclick="openOrderTypeSwitcher(event, this)"
                                            data-order-id="{{ $order->id }}"
                                            data-order-code="{{ $order->order_code ?: ('#' . $order->id) }}"
                                            data-current-type="{{ $order->type ?? '' }}"
                                            class="order-type-switch-btn inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-semibold cursor-pointer hover:opacity-80 transition-opacity {{ $displayTypeColor }}"
                                            title="Bấm để chuyển loại đơn">
                                            <span class="order-type-badge-label">{{ $displayTypeLabel }}</span>
                                            <iconify-icon icon="lucide:chevron-down" class="text-[11px] opacity-75"></iconify-icon>
                                        </button>
                                    @elseif($order->type)
                                        <span class="px-2 py-0.5 rounded text-xs font-semibold {{ $displayTypeColor }}">
                                            {{ $displayTypeLabel }}
                                        </span>
                                    @else
                                        <span class="text-neutral-400 text-xs">—</span>
                                    @endif
                                </td>
                                <td class="px-3 align-middle whitespace-nowrap">
                                    @php
                                        $statusColors = [
                                            'draft' => 'bg-neutral-100 text-neutral-600',
                                            'pending' => 'bg-warning-100 text-warning-700',
                                            'transferred' => 'bg-info-100 text-info-700',
                                            'in_production' => 'bg-indigo-100 text-indigo-700 border border-indigo-200',
                                            'completed' => 'bg-success-100 text-success-700',
                                            'cancelled' => 'bg-danger-100 text-danger-700',
                                        ];
                                        $statusLabels = [
                                            'draft' => 'Nháp',
                                            'pending' => 'Chờ xử lý',
                                            'transferred' => 'Chuyển sản xuất',
                                            'in_production' => 'Đang sản xuất',
                                            'completed' => 'Hoàn thành',
                                            'cancelled' => 'Đã hủy',
                                        ];
                                    @endphp
                                    @if($order->isPendingSaleEditApproval())
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full font-bold text-xs bg-purple-100 text-purple-800 border border-purple-300" title="Sale xin mở sửa: {{ $order->edit_reason }}">
                                            <iconify-icon icon="lucide:clock" class="text-xs text-purple-600"></iconify-icon>
                                            <span>Chờ KT mở sửa</span>
                                        </span>
                                    @elseif(!empty($order->edit_reason))
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full font-bold text-xs bg-amber-100 text-amber-800 border border-amber-300" title="Yêu cầu sửa: {{ $order->edit_reason }}">
                                            <iconify-icon icon="lucide:alert-circle" class="text-xs text-amber-600"></iconify-icon>
                                            <span>Yêu cầu sửa</span>
                                        </span>
                                    @else
                                        <span class="px-2.5 py-1 rounded-full font-semibold text-xs {{ $statusColors[$order->status] ?? 'bg-neutral-100 text-neutral-600' }}">
                                            {{ $statusLabels[$order->status] ?? $order->status }}
                                        </span>
                                    @endif
                                </td>
                                {{-- Trạng thái xuất hóa đơn điện tử --}}
                                @php
                                    $oInvInfo = ($orderInvoiceMap ?? [])[$order->id] ?? ['status' => 'none', 'invoices' => []];
                                    $oInvStatus = $oInvInfo['status'] ?? 'none';
                                    $oInvList = $oInvInfo['invoices'] ?? [];
                                @endphp
                                <td class="px-3 align-middle whitespace-nowrap text-center">
                                    @if($oInvStatus === 'issued')
                                        <div class="inline-flex flex-col items-center gap-0.5">
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-success-100 text-success-700 border border-success-200">
                                                <iconify-icon icon="lucide:check-circle-2" class="text-xs"></iconify-icon>
                                                <span>Đã xuất HĐ</span>
                                            </span>
                                            @foreach($oInvList as $oInv)
                                                @if(!empty($oInv['invoice_no']))
                                                    <a href="{{ route('invoices.pdf', $oInv['id']) }}" target="_blank"
                                                       onclick="event.stopPropagation()"
                                                       class="text-[11px] font-mono font-bold text-emerald-700 hover:underline"
                                                       title="Xem PDF Hóa đơn {{ $oInv['invoice_no'] }}">
                                                        {{ $oInv['invoice_no'] }}
                                                    </a>
                                                @endif
                                            @endforeach
                                        </div>
                                    @elseif($oInvStatus === 'draft')
                                        <div class="inline-flex flex-col items-center gap-0.5">
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-sky-100 text-sky-700 border border-sky-200">
                                                <iconify-icon icon="lucide:file-edit" class="text-xs"></iconify-icon>
                                                <span>HĐ Nháp</span>
                                            </span>
                                            @if(!empty($oInvList[0]['id']))
                                                <a href="{{ route('invoices.index', ['highlight' => $oInvList[0]['id']]) }}" target="_blank"
                                                   onclick="event.stopPropagation()"
                                                   class="text-[10.5px] font-semibold text-sky-700 hover:underline">
                                                    Nháp #{{ $oInvList[0]['id'] }}
                                                </a>
                                            @endif
                                        </div>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium bg-neutral-100 text-neutral-500 border border-neutral-200">
                                            Chưa xuất HĐ
                                        </span>
                                    @endif
                                </td>
                                {{-- Phiếu kho (PXK / PNK) --}}
                                <td class="px-3 align-middle whitespace-nowrap text-center">
                                    <div class="inline-flex flex-col gap-1 items-stretch justify-center min-w-[135px]">
                                        {{-- 1. Phiếu Xuất Kho (PXK) --}}
                                        @if($order->issues->isNotEmpty())
                                            @foreach($order->issues as $issue)
                                                <a href="{{ route('inventory.issues.show', $issue) }}" target="_blank"
                                                   class="inline-flex items-center justify-between gap-1.5 px-2 py-0.5 rounded text-[11px] font-bold bg-rose-50 text-rose-700 hover:bg-rose-100 hover:text-rose-900 border border-rose-200 transition-colors shadow-2xs"
                                                   title="Xem chi tiết Phiếu Xuất Kho {{ $issue->code }} ({{ floatval($issue->total_quantity) }} tấm) - Bấm mở tab mới">
                                                    <span class="inline-flex items-center gap-1">
                                                        <iconify-icon icon="solar:export-bold" class="text-xs text-rose-600 shrink-0"></iconify-icon>
                                                        <span>{{ $issue->code }}</span>
                                                    </span>
                                                    <span class="text-[10px] text-rose-600 font-bold bg-white/80 px-1 py-0.2 rounded border border-rose-200/60">{{ floatval($issue->total_quantity) == intval($issue->total_quantity) ? number_format($issue->total_quantity, 0, ',', '.') : number_format($issue->total_quantity, 1, ',', '.') }}t</span>
                                                </a>
                                            @endforeach
                                        @else
                                            <a href="{{ route('inventory.issues.create', ['order_id' => $order->id]) }}" target="_blank"
                                               class="inline-flex items-center justify-center gap-1 px-2 py-0.5 rounded text-[10px] font-semibold text-rose-600 bg-rose-50/50 hover:bg-rose-100 border border-dashed border-rose-300 transition-colors"
                                               title="Đơn chưa có Phiếu Xuất Kho - Bấm để tạo PXK">
                                                <iconify-icon icon="lucide:plus" class="text-xs shrink-0"></iconify-icon>
                                                <span>Chưa tạo PXK</span>
                                            </a>
                                        @endif

                                        {{-- 2. Phiếu Nhập Kho (PNK) --}}
                                        @if($order->receipts->isNotEmpty())
                                            @foreach($order->receipts as $receipt)
                                                <a href="{{ route('inventory.receipts.show', $receipt) }}" target="_blank"
                                                   class="inline-flex items-center justify-between gap-1.5 px-2 py-0.5 rounded text-[11px] font-bold bg-primary-50 text-primary-700 hover:bg-primary-100 hover:text-primary-900 border border-primary-200 transition-colors shadow-2xs"
                                                   title="Xem chi tiết Phiếu Nhập Kho {{ $receipt->code }} ({{ floatval($receipt->total_quantity) }} tấm) - Bấm mở tab mới">
                                                    <span class="inline-flex items-center gap-1">
                                                        <iconify-icon icon="solar:import-bold" class="text-xs text-primary-600 shrink-0"></iconify-icon>
                                                        <span>{{ $receipt->code }}</span>
                                                    </span>
                                                    <span class="text-[10px] text-primary-600 font-bold bg-white/80 px-1 py-0.2 rounded border border-primary-200/60">{{ floatval($receipt->total_quantity) == intval($receipt->total_quantity) ? number_format($receipt->total_quantity, 0, ',', '.') : number_format($receipt->total_quantity, 1, ',', '.') }}t</span>
                                                </a>
                                            @endforeach
                                        @else
                                            <a href="{{ route('inventory.receipts.create', ['order_id' => $order->id]) }}" target="_blank"
                                               class="inline-flex items-center justify-center gap-1 px-2 py-0.5 rounded text-[10px] font-semibold text-primary-600 bg-primary-50/50 hover:bg-primary-100 border border-dashed border-primary-300 transition-colors"
                                               title="Đơn chưa có Phiếu Nhập Kho - Bấm để tạo PNK">
                                                <iconify-icon icon="lucide:plus" class="text-xs shrink-0"></iconify-icon>
                                                <span>Chưa tạo PNK</span>
                                            </a>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-3 align-middle whitespace-nowrap">
                                    <span class="text-sm font-semibold text-neutral-900 truncate max-w-[200px] inline-block" title="{{ $order->customer_name }}">{{ $order->customer_name ?: '—' }}</span>
                                </td>
                                <td class="px-3 align-middle whitespace-nowrap">
                                    @if($order->isNhapKho())
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-semibold bg-sky-100 text-sky-800 border border-sky-200">
                                            <iconify-icon icon="lucide:wrench" class="text-xs"></iconify-icon>
                                            Sản xuất nội bộ Gervin
                                        </span>
                                    @elseif($order->customer)
                                        <a href="{{ route('customers.index', ['overview_id' => $order->customer->id]) }}" class="text-sm font-semibold text-neutral-900 hover:text-primary-600 inline-flex items-center gap-1.5" title="{{ $order->customer->name }} ({{ $order->customer->customer_code }})">
                                            <span>{{ $order->customer->name }}</span>
                                            <span class="text-xs text-neutral-400 font-normal">({{ $order->customer->customer_code }})</span>
                                        </a>
                                    @else
                                        <span class="text-neutral-400 text-sm">—</span>
                                    @endif
                                </td>
                                <td class="px-3 align-middle whitespace-nowrap">
                                    @if($order->isNhapKho())
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-semibold bg-sky-50 text-sky-700 border border-sky-200">Nội bộ</span>
                                    @elseif($order->customer)
                                        @php $custGroups = $order->customer->effective_market_groups; @endphp
                                        @if($custGroups->isNotEmpty())
                                            <div class="flex flex-wrap gap-1">
                                                @foreach($custGroups as $cg)
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-semibold bg-primary-50 text-primary-700 border border-primary-200">
                                                        {{ $cg->name }}
                                                    </span>
                                                @endforeach
                                            </div>
                                        @else
                                            <span class="text-xs text-neutral-400">—</span>
                                        @endif
                                    @else
                                        <span class="text-neutral-400 text-sm">—</span>
                                    @endif
                                </td>
                                <td class="text-center align-middle whitespace-nowrap px-3">
                                    @if($order->total_sheets > 0)
                                        <span class="inline-flex items-center justify-center gap-1.5 font-semibold text-neutral-800 bg-neutral-100 px-2 py-0.5 rounded-md text-xs">
                                            <iconify-icon icon="solar:layers-minimalistic-bold" class="text-neutral-500 text-sm"></iconify-icon>
                                            {{ floatval($order->total_sheets) == intval($order->total_sheets) ? number_format($order->total_sheets, 0, ',', '.') : number_format($order->total_sheets, 1, ',', '.') }}
                                        </span>
                                    @else
                                        <span class="text-neutral-300">—</span>
                                    @endif
                                </td>
                                <td class="text-center align-middle whitespace-nowrap px-3">
                                    @if($order->total_area > 0)
                                        <span class="inline-flex items-center justify-center gap-1.5 font-semibold text-blue-700 bg-blue-50 px-2 py-0.5 rounded-md text-xs border border-blue-100">
                                            {{ number_format($order->total_area, 2, ',', '.') }} m²
                                        </span>
                                    @else
                                        <span class="text-neutral-300">—</span>
                                    @endif
                                </td>
                                <td class="text-end align-middle whitespace-nowrap px-3">
                                    @if(!empty($isViewingNhapKho) || $order->isNhapKho())
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-sky-50 text-sky-700 border border-sky-100">
                                            Không tính tiền
                                        </span>
                                    @else
                                        <span class="text-sm font-bold text-neutral-900">{{ number_format(round($order->total_amount, -3), 0, ',', '.') }}₫</span>
                                    @endif
                                </td>
                                <td class="px-3 align-middle whitespace-nowrap text-center">
                                    @php
                                        $isPendingSaleUnlock = $order->isPendingSaleEditApproval();
                                        $hasEditReq = !empty($order->edit_reason);
                                        $isAccountantApproved = (bool)$order->accountant_approved_by;
                                        $isTechnicalApproved = (bool)$order->technical_approved_by;
                                        $isFullyApproved = $isAccountantApproved && $isTechnicalApproved;
                                    @endphp

                                    @if($isPendingSaleUnlock)
                                        <button id="btn-approval-{{ $order->id }}" data-dropdown-toggle="dropdown-approval-{{ $order->id }}" data-dropdown-placement="bottom" type="button" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-purple-100 hover:bg-purple-200 text-purple-900 border border-purple-300 transition-colors shadow-2xs animate-pulse" title="Sale xin mở sửa — Bấm để Kế toán xem lý do & xác nhận hoặc từ chối">
                                            <iconify-icon icon="lucide:unlock" class="text-xs text-purple-700"></iconify-icon>
                                            <span>Chờ KT mở sửa</span>
                                            <iconify-icon icon="lucide:chevron-down" class="text-xs text-purple-600"></iconify-icon>
                                        </button>
                                    @elseif($hasEditReq)
                                        <button id="btn-approval-{{ $order->id }}" data-dropdown-toggle="dropdown-approval-{{ $order->id }}" data-dropdown-placement="bottom" type="button" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-amber-100 hover:bg-amber-200 text-amber-900 border border-amber-300 transition-colors shadow-2xs" title="Bấm xem chi tiết yêu cầu sửa">
                                            <iconify-icon icon="lucide:alert-triangle" class="text-xs text-amber-700"></iconify-icon>
                                            <span>Cần sửa đơn</span>
                                            <iconify-icon icon="lucide:chevron-down" class="text-xs text-amber-600"></iconify-icon>
                                        </button>
                                    @elseif($isFullyApproved)
                                        <button id="btn-approval-{{ $order->id }}" data-dropdown-toggle="dropdown-approval-{{ $order->id }}" data-dropdown-placement="bottom" type="button" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-300 transition-colors shadow-2xs" title="Bấm xem chi tiết phê duyệt">
                                            <iconify-icon icon="lucide:check-check" class="text-xs text-emerald-600"></iconify-icon>
                                            <span>Đã duyệt (2/2)</span>
                                            <iconify-icon icon="lucide:chevron-down" class="text-xs text-emerald-500"></iconify-icon>
                                        </button>
                                    @elseif($isAccountantApproved)
                                        <button id="btn-approval-{{ $order->id }}" data-dropdown-toggle="dropdown-approval-{{ $order->id }}" data-dropdown-placement="bottom" type="button" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-blue-50 hover:bg-blue-100 text-blue-800 border border-blue-300 transition-colors shadow-2xs" title="Bấm xem chi tiết phê duyệt">
                                            <iconify-icon icon="lucide:check" class="text-xs text-blue-600"></iconify-icon>
                                            <span>KT đã duyệt (1/2)</span>
                                            <iconify-icon icon="lucide:chevron-down" class="text-xs text-blue-500"></iconify-icon>
                                        </button>
                                    @else
                                        <button id="btn-approval-{{ $order->id }}" data-dropdown-toggle="dropdown-approval-{{ $order->id }}" data-dropdown-placement="bottom" type="button" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold bg-neutral-100 hover:bg-neutral-200 text-neutral-700 border border-neutral-300 transition-colors shadow-2xs" title="Bấm xem chi tiết & duyệt đơn">
                                            <iconify-icon icon="lucide:clock" class="text-xs text-neutral-500"></iconify-icon>
                                            <span>Chờ duyệt (0/2)</span>
                                            <iconify-icon icon="lucide:chevron-down" class="text-xs text-neutral-400"></iconify-icon>
                                        </button>
                                    @endif
                                </td>
                                <td class="px-3 align-middle whitespace-nowrap">
                                    <span class="text-sm text-neutral-700 font-medium">{{ $order->phone ?? '—' }}</span>
                                </td>
                                <td class="px-3 align-middle whitespace-nowrap">
                                    @if($order->creator)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-xs font-medium bg-neutral-100 text-neutral-700 border border-neutral-200" title="{{ $order->creator->name }}">
                                            {{ $order->creator->name }}
                                        </span>
                                    @else
                                        <span class="text-neutral-400 text-sm">—</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-3 align-middle">
                                    <span class="text-sm text-neutral-700 font-medium">{{ $order->order_date ? $order->order_date->format('H:i d/m/Y') : '—' }}</span>
                                </td>
                                <td class="whitespace-nowrap px-3 align-middle">
                                    <span class="text-sm text-neutral-700 font-medium">{{ $order->updated_at ? $order->updated_at->format('H:i d/m/Y') : '—' }}</span>
                                </td>
                                <td class="whitespace-nowrap px-3 align-middle">
                                    <span class="text-sm text-neutral-700 font-medium">{{ $order->deadline ? $order->deadline->format('H:i d/m/Y') : '—' }}</span>
                                </td>
                                <td class="text-center whitespace-nowrap px-3 align-middle">
                                    <div class="flex items-center gap-2 justify-center">
                                        @can('view order')
                                        {{-- Xem chi tiết (luôn hiển thị ngoài) --}}
                                        <a href="{{ route('orders.show', $order) }}" class="bg-primary-100 hover:bg-primary-200 text-primary-600 font-medium w-8 h-8 flex justify-center items-center rounded-full transition-colors" title="Xem chi tiết">
                                            <iconify-icon icon="lucide:eye" class="menu-icon"></iconify-icon>
                                        </a>

                                        {{-- Xem trước đơn hàng --}}
                                        <button type="button" onclick="openOrderPreviewModal({{ $order->id }})" class="bg-emerald-100 hover:bg-emerald-200 text-emerald-700 font-medium w-8 h-8 flex justify-center items-center rounded-full transition-colors cursor-pointer" title="Xem trước đơn hàng & chụp ảnh gửi Zalo">
                                            <iconify-icon icon="solar:document-text-bold-duotone" class="text-base"></iconify-icon>
                                        </button>
                                        @endcan

                                        {{-- Dropdown hành động rút gọn --}}
                                        <div class="relative">
                                            <button id="btn-dropdown-{{ $order->id }}" data-dropdown-toggle="dropdown-actions-{{ $order->id }}" data-dropdown-placement="bottom-end" class="bg-neutral-100 hover:bg-neutral-200 text-neutral-600 font-medium w-8 h-8 flex justify-center items-center rounded-full focus:outline-none" type="button" title="Thêm hành động">
                                                <iconify-icon icon="lucide:more-vertical" class="text-base"></iconify-icon>
                                            </button>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="{{ ($canBulkSelectOrders ? 1 : 0) + 19 }}" class="text-center py-8">
                                    <p class="text-neutral-500">Chưa có đơn hàng nào</p>
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{-- Pagination --}}
                <div class="flex items-center justify-between flex-wrap gap-2 mt-6">
                    <span class="text-secondary-light text-sm">
                        Hiển thị {{ $orders->firstItem() ?? 0 }} đến {{ $orders->lastItem() ?? 0 }}
                        trong tổng {{ $orders->total() }} đơn hàng
                    </span>
                    {{ $orders->links() }}
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Modal Lọc Chi Tiết --}}
<x-modal name="filter-modal" maxWidth="2xl">
    <div class="px-6 py-4 border-b border-neutral-200 flex items-center justify-between bg-neutral-50/70">
        <div class="flex items-center gap-2.5">
            <span class="w-8 h-8 rounded-lg bg-primary-50 text-primary-600 border border-primary-200 flex items-center justify-center">
                <iconify-icon icon="solar:filter-bold-duotone" class="text-lg"></iconify-icon>
            </span>
            <div>
                <h5 class="font-bold text-base text-neutral-800 m-0">Bộ lọc đơn hàng chi tiết</h5>
                <p class="text-[11px] text-neutral-500 m-0">Kết hợp nhiều tiêu chí, giữ nguyên khi đổi số dòng hiển thị (10, 25, 50, 100)</p>
            </div>
        </div>
        <button type="button" onclick="closeModal('filter-modal')" class="text-secondary-light hover:text-neutral-700 text-xl leading-none">&times;</button>
    </div>
    <form action="{{ route('orders.index') }}" method="GET" id="orderFilterModalForm">
        <input type="hidden" name="per_page" value="{{ $perPage }}">
        <input type="hidden" name="search" value="{{ $search }}">
        @if(!empty($isViewingNhapKho))
            <input type="hidden" name="filter_nhap_kho" value="1">
        @endif

        <div class="p-6 space-y-5 max-h-[75vh] overflow-y-auto">
            {{-- Nhóm 1: Khách hàng & Phân loại đơn --}}
            <div class="space-y-3">
                <div class="text-xs font-bold uppercase tracking-wider text-primary-700 flex items-center gap-1.5 border-b border-neutral-100 pb-1.5">
                    <iconify-icon icon="lucide:users" class="text-sm"></iconify-icon>
                    <span>1. Khách hàng & Phân loại đơn hàng</span>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3.5">
                    <div class="md:col-span-2">
                        <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Khách hàng</label>
                        <select name="filter_customer_id" id="filter_customer_id" class="rounded-lg w-full text-xs">
                            <option value="">-- Tất cả khách hàng --</option>
                            @foreach($customers as $c)
                                <option value="{{ $c->id }}" {{ request('filter_customer_id') == $c->id ? 'selected' : '' }}>
                                    {{ $c->customer_code }} - {{ $c->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Nhóm thị trường</label>
                        <select name="filter_market_group_id" class="form-select rounded-lg text-xs">
                            <option value="">-- Tất cả nhóm --</option>
                            @foreach($marketGroups ?? [] as $mg)
                                <option value="{{ $mg->id }}" {{ request('filter_market_group_id') == $mg->id ? 'selected' : '' }}>
                                    {{ $mg->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Trạng thái đơn</label>
                        <select name="filter_status" class="form-select rounded-lg text-xs">
                            <option value="">-- Tất cả --</option>
                            <option value="draft" {{ request('filter_status') === 'draft' ? 'selected' : '' }}>Nháp</option>
                            <option value="pending" {{ request('filter_status') === 'pending' ? 'selected' : '' }}>Chờ xử lý</option>
                            <option value="edit_requested" {{ request('filter_status') === 'edit_requested' ? 'selected' : '' }}>Yêu cầu sửa đơn</option>
                            <option value="transferred" {{ request('filter_status') === 'transferred' ? 'selected' : '' }}>Chuyển sản xuất</option>
                            <option value="in_production" {{ request('filter_status') === 'in_production' ? 'selected' : '' }}>Đang sản xuất</option>
                            <option value="completed" {{ request('filter_status') === 'completed' ? 'selected' : '' }}>Hoàn thành</option>
                            <option value="cancelled" {{ request('filter_status') === 'cancelled' ? 'selected' : '' }}>Đã hủy</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Loại đơn</label>
                        <select name="filter_type" class="form-select rounded-lg text-xs">
                            <option value="">-- Tất cả --</option>
                            <option value="acrylic" {{ request('filter_type') === 'acrylic' ? 'selected' : '' }}>Acrylic</option>
                            <option value="glass" {{ request('filter_type') === 'glass' ? 'selected' : '' }}>Kính</option>
                            <option value="min_late" {{ request('filter_type') === 'min_late' ? 'selected' : '' }}>Min-Late</option>
                            <option value="min_late_bm" {{ request('filter_type') === 'min_late_bm' ? 'selected' : '' }}>Min-Late BM</option>
                            <option value="rework" {{ request('filter_type') === 'rework' ? 'selected' : '' }}>Đơn sửa tấm</option>
                            <option value="Flywood" {{ request('filter_type') === 'Flywood' ? 'selected' : '' }}>Flywood</option>
                            <option value="lic" {{ request('filter_type') === 'lic' ? 'selected' : '' }}>Gia công lic</option>
                            <option value="service" {{ request('filter_type') === 'service' ? 'selected' : '' }}>Dịch vụ & Vật tư</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Nguồn / Tính chất đơn</label>
                        <select name="filter_relation_type" class="form-select rounded-lg text-xs">
                            <option value="">-- Tất cả --</option>
                            <option value="main" {{ request('filter_relation_type') === 'main' ? 'selected' : '' }}>Đơn chính (gốc)</option>
                            <option value="additional" {{ request('filter_relation_type') === 'additional' ? 'selected' : '' }}>Đơn bổ sung</option>
                            <option value="rework" {{ request('filter_relation_type') === 'rework' ? 'selected' : '' }}>Đơn sửa tấm</option>
                            <option value="warranty" {{ request('filter_relation_type') === 'warranty' ? 'selected' : '' }}>Đơn bảo hành</option>
                            <option value="returned" {{ request('filter_relation_type') === 'returned' ? 'selected' : '' }}>Đơn đã trả ván</option>
                        </select>
                    </div>
                </div>
            </div>

            {{-- Nhóm 2: Duyệt, Kho, Vật tư & Giá trị --}}
            <div class="space-y-3">
                <div class="text-xs font-bold uppercase tracking-wider text-primary-700 flex items-center gap-1.5 border-b border-neutral-100 pb-1.5">
                    <iconify-icon icon="lucide:clipboard-check" class="text-sm"></iconify-icon>
                    <span>2. Duyệt, Phiếu kho, Thanh toán & Vật tư</span>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3.5">
                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Tiến trình xét duyệt</label>
                        <select name="filter_approval" class="form-select rounded-lg text-xs">
                            <option value="">-- Tất cả --</option>
                            <option value="none" {{ request('filter_approval') === 'none' ? 'selected' : '' }}>Chưa duyệt (0/2)</option>
                            <option value="accountant_only" {{ request('filter_approval') === 'accountant_only' ? 'selected' : '' }}>Kế toán đã duyệt (1/2)</option>
                            <option value="both" {{ request('filter_approval') === 'both' ? 'selected' : '' }}>Đã duyệt đủ (2/2)</option>
                            <option value="rejected" {{ request('filter_approval') === 'rejected' ? 'selected' : '' }}>Đang yêu cầu sửa</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Phiếu kho (PXK / PNK)</label>
                        <select name="filter_warehouse_status" class="form-select rounded-lg text-xs">
                            <option value="all" {{ request('filter_warehouse_status', 'all') === 'all' ? 'selected' : '' }}>-- Tất cả --</option>
                            <option value="missing_issue" {{ request('filter_warehouse_status') === 'missing_issue' ? 'selected' : '' }}>Chưa xuất kho (Chưa PXK)</option>
                            <option value="has_issue" {{ request('filter_warehouse_status') === 'has_issue' ? 'selected' : '' }}>Đã có PXK</option>
                            <option value="missing_receipt" {{ request('filter_warehouse_status') === 'missing_receipt' ? 'selected' : '' }}>Chưa nhập kho (Chưa PNK)</option>
                            <option value="has_receipt" {{ request('filter_warehouse_status') === 'has_receipt' ? 'selected' : '' }}>Đã có PNK</option>
                            <option value="missing_any" {{ request('filter_warehouse_status') === 'missing_any' ? 'selected' : '' }}>Thiếu PXK hoặc PNK</option>
                            <option value="completed_both" {{ request('filter_warehouse_status') === 'completed_both' ? 'selected' : '' }}>Đã đủ cả PXK & PNK</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Thanh toán đơn hàng</label>
                        <select name="filter_payment_status" class="form-select rounded-lg text-xs">
                            <option value="">-- Tất cả --</option>
                            <option value="unpaid" {{ request('filter_payment_status') === 'unpaid' ? 'selected' : '' }}>Chưa thanh toán</option>
                            <option value="partial" {{ request('filter_payment_status') === 'partial' ? 'selected' : '' }}>Thanh toán một phần</option>
                            <option value="paid" {{ request('filter_payment_status') === 'paid' ? 'selected' : '' }}>Đã thanh toán đủ</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Mã vật tư / Tên ván</label>
                        <input type="text" name="filter_supply_code" value="{{ request('filter_supply_code') }}"
                               placeholder="VD: GV113, ML, Kính..."
                               class="form-control rounded-lg text-xs">
                    </div>
                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Tổng tiền từ (VNĐ)</label>
                        <input type="number" min="0" step="1000" name="filter_min_amount" value="{{ request('filter_min_amount') }}"
                               placeholder="VD: 1000000"
                               class="form-control rounded-lg text-xs">
                    </div>
                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Tổng tiền đến (VNĐ)</label>
                        <input type="number" min="0" step="1000" name="filter_max_amount" value="{{ request('filter_max_amount') }}"
                               placeholder="VD: 20000000"
                               class="form-control rounded-lg text-xs">
                    </div>
                </div>
            </div>

            {{-- Nhóm 3: Thời gian đặt đơn & Hạn giao --}}
            <div class="space-y-3">
                <div class="text-xs font-bold uppercase tracking-wider text-primary-700 flex items-center gap-1.5 border-b border-neutral-100 pb-1.5">
                    <iconify-icon icon="lucide:calendar-range" class="text-sm"></iconify-icon>
                    <span>3. Thời gian đặt đơn & Hạn giao hàng</span>
                </div>
                @php
                    $modalPreset = request('date_preset', ($dateMode === 'all' ? 'all' : 'custom'));
                @endphp
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                    <div class="md:col-span-2">
                        <label class="text-xs font-semibold text-neutral-700 block mb-1.5">Ngày đặt đơn (Kỳ hoặc Từ ngày → Đến ngày):</label>
                        <x-date-filter
                            :preset="$modalPreset"
                            :startDate="$startDate"
                            :endDate="$endDate"
                            :standalone="false"
                            formId="orderFilterModalForm"
                            prefix="ord_modal_df"
                            :showAll="true"
                            class="w-full"
                        />
                    </div>

                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Cảnh báo hạn giao (Deadline)</label>
                        <select name="filter_deadline_status" class="form-select rounded-lg text-xs">
                            <option value="">-- Tất cả --</option>
                            <option value="overdue" {{ request('filter_deadline_status') === 'overdue' ? 'selected' : '' }}>Quá hạn giao (Chưa hoàn thành)</option>
                            <option value="due_today" {{ request('filter_deadline_status') === 'due_today' ? 'selected' : '' }}>Đến hạn hôm nay</option>
                            <option value="due_soon" {{ request('filter_deadline_status') === 'due_soon' ? 'selected' : '' }}>Sắp đến hạn (3 ngày tới)</option>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Hạn giao từ ngày</label>
                            <input type="date" name="filter_deadline_from" value="{{ request('filter_deadline_from') }}" class="form-control rounded-lg text-xs">
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Hạn giao đến ngày</label>
                            <input type="date" name="filter_deadline_to" value="{{ request('filter_deadline_to') }}" class="form-control rounded-lg text-xs">
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="px-6 py-4 border-t border-neutral-200 flex items-center justify-between gap-3 bg-neutral-50/70">
            <button type="button" onclick="resetOrderFilterModal()" class="btn bg-white hover:bg-neutral-100 text-neutral-600 border border-neutral-300 px-4 py-2 rounded-lg text-xs font-semibold">
                Đặt lại bộ lọc
            </button>
            <div class="flex items-center gap-2">
                <button type="button" onclick="closeModal('filter-modal')" class="btn btn-neutral px-4 py-2 rounded-lg text-xs font-semibold">Hủy</button>
                <button type="submit" class="btn btn-primary px-5 py-2 rounded-lg text-xs font-semibold flex items-center gap-1.5">
                    <iconify-icon icon="lucide:check" class="text-sm"></iconify-icon>
                    Áp dụng lọc
                </button>
            </div>
        </div>
    </form>
</x-modal>

<script>
    function resetOrderFilterModal() {
        const form = document.getElementById('orderFilterModalForm');
        if (!form) return;
        form.querySelectorAll('input:not([type="hidden"]), select').forEach(el => {
            if (el.id === 'filter_customer_id' && el.tomselect) {
                el.tomselect.clear();
            } else if (el.name === 'filter_warehouse_status') {
                el.value = 'all';
            } else if (el.id === 'ord_modal_df_preset') {
                el.value = 'all';
            } else {
                el.value = '';
            }
        });
        if (typeof window.ord_modal_df_onPresetChange === 'function') {
            window.ord_modal_df_onPresetChange('all');
        }
    }
</script>

@if($canBulkSelectOrders)
<script>
    const ORDER_INVOICE_VOUCHER_IDS = @json($invoiceVoucherIds ?? []);
    const ORDER_INVOICE_MODE = @json(!empty($invoiceMode));
    const ORDER_INVOICE_STORAGE_KEY = 'gervin_inv_orders_' + (ORDER_INVOICE_VOUCHER_IDS.length ? ORDER_INVOICE_VOUCHER_IDS.join('_') : 'all');

    function getStoredInvoiceOrderIds() {
        if (!ORDER_INVOICE_MODE) return [];
        try {
            const raw = sessionStorage.getItem(ORDER_INVOICE_STORAGE_KEY);
            const arr = raw ? JSON.parse(raw) : [];
            return Array.isArray(arr) ? arr.map(String) : [];
        } catch (e) {
            return [];
        }
    }

    function setStoredInvoiceOrderIds(ids) {
        if (!ORDER_INVOICE_MODE) return;
        try {
            sessionStorage.setItem(ORDER_INVOICE_STORAGE_KEY, JSON.stringify(Array.from(new Set(ids.map(String)))));
        } catch (e) {}
    }

    function clearInvoiceOrderStorage() {
        try {
            sessionStorage.removeItem(ORDER_INVOICE_STORAGE_KEY);
        } catch (e) {}
    }

    function syncCurrentPageToInvoiceStorage() {
        if (!ORDER_INVOICE_MODE) return [];
        const allPageIds = Array.from(document.querySelectorAll('.bulk-order-checkbox')).map(cb => String(cb.value));
        const checkedPageIds = Array.from(document.querySelectorAll('.bulk-order-checkbox:checked')).map(cb => String(cb.value));
        const existing = getStoredInvoiceOrderIds().filter(id => !allPageIds.includes(id));
        const merged = Array.from(new Set([...existing, ...checkedPageIds]));
        setStoredInvoiceOrderIds(merged);
        return merged;
    }

    function goToPrepareInvoice() {
        const selectedIds = ORDER_INVOICE_MODE
            ? syncCurrentPageToInvoiceStorage()
            : Array.from(document.querySelectorAll('.bulk-order-checkbox:checked')).map(cb => cb.value);

        if (selectedIds.length === 0) {
            alert('Vui lòng tích chọn ít nhất 1 đơn hàng để xuất hóa đơn.');
            return;
        }
        const params = new URLSearchParams();
        params.set('order_ids', selectedIds.join(','));
        if (ORDER_INVOICE_VOUCHER_IDS.length > 0) {
            params.set('accounting_voucher_ids', ORDER_INVOICE_VOUCHER_IDS.join(','));
        }
        window.location.href = '{{ route("invoices.prepare") }}?' + params.toString();
    }
    function getOrdersListCard() {
        return document.getElementById('orders-list-card');
    }

    function isBulkDeleteMode() {
        const card = getOrdersListCard();
        return card ? card.classList.contains('is-bulk-delete-mode') : false;
    }

    function updateBulkDeleteToggleButton() {
        const button = document.querySelector('.js-toggle-bulk-delete');
        if (!button) return;

        const label = button.querySelector('.bulk-delete-toggle-label');
        const icon = button.querySelector('iconify-icon');
        const active = isBulkDeleteMode();

        if (label) {
            label.textContent = active ? 'Thoát' : 'Chọn nhiều';
        }

        if (icon) {
            icon.setAttribute('icon', active ? 'lucide:x' : 'lucide:list-checks');
        }

        button.title = active ? 'Thoát chế độ chọn nhiều' : 'Bật chế độ chọn nhiều';
    }

    function setBulkDeleteMode(enabled) {
        const card = getOrdersListCard();
        if (!card) return;

        card.classList.toggle('is-bulk-delete-mode', enabled);
        if (!enabled) {
            clearBulkOrderSelection();
        }

        updateBulkDeleteToggleButton();
        updateBulkOrderSelection();
    }

    function toggleBulkDeleteOrders() {
        setBulkDeleteMode(!isBulkDeleteMode());
    }

    function updateBulkOrderSelection() {
        const selectedCheckboxes = document.querySelectorAll('.bulk-order-checkbox:checked');
        const selectedCount = selectedCheckboxes.length;
        const storedIds = ORDER_INVOICE_MODE ? syncCurrentPageToInvoiceStorage() : [];
        const effectiveCount = ORDER_INVOICE_MODE ? storedIds.length : selectedCount;
        const bulkBar = document.getElementById('bulkOrderActionBar');
        const countEl = document.getElementById('bulkSelectedCount');
        const selectAll = document.getElementById('bulkSelectAllOrders');
        const allCheckboxes = document.querySelectorAll('.bulk-order-checkbox');

        if (countEl) {
            countEl.textContent = effectiveCount;
        }

        if (bulkBar) {
            bulkBar.classList.toggle('hidden', !isBulkDeleteMode() || effectiveCount === 0);
        }

        if (selectAll) {
            selectAll.checked = allCheckboxes.length > 0 && selectedCount === allCheckboxes.length;
            selectAll.indeterminate = selectedCount > 0 && selectedCount < allCheckboxes.length;
        }
    }

    function clearBulkOrderSelection() {
        document.querySelectorAll('.bulk-order-checkbox').forEach(checkbox => {
            checkbox.checked = false;
            checkbox.closest('tr')?.classList.remove('gervin-row-checked');
        });
        clearInvoiceOrderStorage();
        updateBulkOrderSelection();
    }

    function confirmBulkDeleteOrders() {
        const selectedCount = document.querySelectorAll('.bulk-order-checkbox:checked').length;
        if (selectedCount === 0) {
            return false;
        }

        return confirm(`Xóa ${selectedCount} đơn hàng đã chọn?`);
    }

    function injectBulkDeleteToggleButton() {
        const actionHeader = document.querySelector('#orders-list-card thead tr th:last-child');
        if (!actionHeader || actionHeader.querySelector('.js-toggle-bulk-delete')) return;

        const headerInner = document.createElement('div');
        headerInner.className = 'flex items-center justify-center gap-2';

        const headerLabel = document.createElement('span');
        headerLabel.textContent = 'Hành động';

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'js-toggle-bulk-delete btn btn-sm bg-neutral-50 hover:bg-neutral-100 text-neutral-600 rounded-lg px-2.5 py-1.5 flex items-center gap-1.5';
        button.title = 'Bật chế độ chọn nhiều';
        button.onclick = toggleBulkDeleteOrders;

        const icon = document.createElement('iconify-icon');
        icon.setAttribute('icon', 'lucide:list-checks');
        icon.className = 'text-base';

        const label = document.createElement('span');
        label.className = 'bulk-delete-toggle-label text-xs font-semibold';
        label.textContent = 'Chọn nhiều';

        button.append(icon, label);
        headerInner.append(headerLabel, button);

        actionHeader.textContent = '';
        actionHeader.appendChild(headerInner);
    }

    document.addEventListener('DOMContentLoaded', function() {
        const selectAll = document.getElementById('bulkSelectAllOrders');
        const checkboxes = document.querySelectorAll('.bulk-order-checkbox');

        if (selectAll) {
            selectAll.addEventListener('change', function() {
                checkboxes.forEach(checkbox => {
                    checkbox.checked = selectAll.checked;
                });
                updateBulkOrderSelection();
            });
        }

        checkboxes.forEach(checkbox => {
            checkbox.addEventListener('change', updateBulkOrderSelection);
        });

        updateBulkDeleteToggleButton();
        if (ORDER_INVOICE_MODE) {
            const restoredIds = getStoredInvoiceOrderIds();
            if (restoredIds.length > 0) {
                checkboxes.forEach(cb => {
                    if (restoredIds.includes(String(cb.value))) {
                        cb.checked = true;
                        cb.closest('tr')?.classList.add('gervin-row-checked');
                    }
                });
            }
            setBulkDeleteMode(true);
        } else {
            updateBulkOrderSelection();
        }
    });
</script>
@endif

<script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/FileSaver.js/2.0.5/FileSaver.min.js"></script>
<script src="{{ asset('assets/js/order-export.js') }}?v={{ file_exists(public_path('assets/js/order-export.js')) ? filemtime(public_path('assets/js/order-export.js')) : time() }}"></script>
<script src="{{ asset('assets/js/nesting-export.js') }}?v={{ file_exists(public_path('assets/js/nesting-export.js')) ? filemtime(public_path('assets/js/nesting-export.js')) : time() }}"></script>
<script>
    async function exportBulkOrders() {
        if (!window.showDirectoryPicker) {
            alert("Trình duyệt của bạn không hỗ trợ chọn thư mục lưu (chỉ hỗ trợ Chrome/Edge mới). Vui lòng cập nhật hoặc dùng trình duyệt khác.");
            return;
        }

        const selectedIds = Array.from(document.querySelectorAll('.bulk-order-checkbox:checked')).map(cb => cb.value);
        if (selectedIds.length === 0) return;

        const btn = document.getElementById('btnExportBulk');
        const originalHtml = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<iconify-icon icon="lucide:loader" class="animate-spin text-base"></iconify-icon> Đang xử lý...';
        }

        try {
            // Yêu cầu chọn thư mục
            const directoryHandle = await window.showDirectoryPicker({ mode: 'readwrite' });

            // Lấy dữ liệu từ server
            const response = await fetch('{{ route("orders.bulk-export-data") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('input[name="_token"]')?.value || ''
                },
                body: JSON.stringify({ order_ids: selectedIds })
            });

            if (!response.ok) throw new Error("Không thể lấy dữ liệu xuất Excel");
            const dataList = await response.json();

            let totalFilesCount = 0;
            // Lưu từng file
            for (let data of dataList) {
                if (typeof exportToExcel !== 'function') {
                    throw new Error("Không tìm thấy hàm exportToExcel");
                }
                const blob = await exportToExcel(data, true);
                const fileName = (typeof getOrderExportFileName === 'function') 
                    ? getOrderExportFileName(data) 
                    : (data.export_file_name || `${data.order_code}.xlsx`);
                
                const fileHandle = await directoryHandle.getFileHandle(fileName, { create: true });
                const writable = await fileHandle.createWritable();
                await writable.write(blob);
                await writable.close();
                totalFilesCount++;
            }

            if (typeof exportBulkNestingFiles === 'function') {
                const nestingFiles = await exportBulkNestingFiles(dataList, true);
                if (nestingFiles && nestingFiles.length > 0) {
                    for (let nFile of nestingFiles) {
                        const nHandle = await directoryHandle.getFileHandle(nFile.fileName, { create: true });
                        const nWritable = await nHandle.createWritable();
                        await nWritable.write(nFile.blob);
                        await nWritable.close();
                        totalFilesCount++;
                    }
                }
            }

            alert(`Đã xuất thành công ${totalFilesCount} file Excel (gồm Báo giá và Nesting)!`);
            clearBulkOrderSelection();
        } catch (err) {
        console.error(err);
        if (err.name !== 'AbortError') {
            alert("Có lỗi xảy ra: " + err.message);
        }
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        }
    }
}

    async function exportBulkNestingOrders() {
        const selectedIds = Array.from(document.querySelectorAll('.bulk-order-checkbox:checked')).map(cb => cb.value);
        if (selectedIds.length === 0) return;

        const btn = document.getElementById('btnExportBulkNesting');
        const originalHtml = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<iconify-icon icon="lucide:loader" class="animate-spin text-base"></iconify-icon> Đang xuất Nesting...';
        }

        try {
            // Yêu cầu chọn thư mục (nếu trình duyệt hỗ trợ)
            let directoryHandle = null;
            if (window.showDirectoryPicker) {
                try {
                    directoryHandle = await window.showDirectoryPicker({ mode: 'readwrite' });
                } catch (pickerErr) {
                    if (pickerErr.name === 'AbortError') {
                        return; // Người dùng ấn Hủy chọn thư mục
                    }
                    console.warn("showDirectoryPicker error, falling back to download:", pickerErr);
                }
            }

            // Lấy dữ liệu từ server
            const response = await fetch('{{ route("orders.bulk-export-data") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('input[name="_token"]')?.value || ''
                },
                body: JSON.stringify({ order_ids: selectedIds })
            });

            if (!response.ok) throw new Error("Không thể lấy dữ liệu đơn hàng");
            const dataList = await response.json();

            let exportedCount = 0;
            if (typeof exportBulkNestingFiles === 'function') {
                const nestingFiles = await exportBulkNestingFiles(dataList, true);
                if (nestingFiles && nestingFiles.length > 0) {
                    for (let nFile of nestingFiles) {
                        if (directoryHandle) {
                            const nHandle = await directoryHandle.getFileHandle(nFile.fileName, { create: true });
                            const nWritable = await nHandle.createWritable();
                            await nWritable.write(nFile.blob);
                            await nWritable.close();
                        } else {
                            saveAs(nFile.blob, nFile.fileName);
                        }
                        exportedCount++;
                    }
                }
            }

            if (exportedCount === 0) {
                alert("Không có đơn hàng nào (Acrylic, Min-late, Flywood) có tấm cần xả tem Nesting trong các đơn đã chọn.");
            } else {
                alert(`Đã xuất thành công ${exportedCount} file xả tem Nesting gộp!`);
                clearBulkOrderSelection();
            }
        } catch (err) {
            console.error(err);
            if (err.name !== 'AbortError') {
                alert("Có lỗi xảy ra: " + err.message);
            }
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = originalHtml;
            }
        }
    }
</script>

<!-- Modal Tiến độ sản xuất -->
<div id="productionStatsModal" style="z-index: 99999 !important;" class="fixed inset-0 hidden flex items-center justify-center bg-neutral-900/50 backdrop-blur-sm transition-all duration-300 opacity-0 p-4">
    <div style="width: 95vw; max-width: 95vw; max-height: 95vh;" class="bg-white rounded-xl shadow-2xl transform scale-95 transition-all duration-300 flex flex-col">
        <!-- Header -->
        <div class="flex items-center justify-between px-6 py-4 border-b border-neutral-200">
            <h5 class="text-lg font-bold text-neutral-800 m-0 flex items-center gap-2">
                <iconify-icon icon="lucide:pie-chart" class="text-info-500"></iconify-icon>
                Tiến độ sản xuất - <span id="statsModalOrderCode" class="text-primary-600"></span>
            </h5>
            <button type="button" onclick="closeProductionStats()" class="text-neutral-400 hover:text-danger-500 transition-colors">
                <iconify-icon icon="lucide:x" class="text-2xl"></iconify-icon>
            </button>
        </div>
        
        <!-- Body -->
        <div class="p-6 overflow-y-auto custom-scrollbar">
            <div id="productionStatsLoading" class="flex flex-col items-center justify-center py-10 hidden">
                <iconify-icon icon="lucide:loader" class="animate-spin text-4xl text-primary-500 mb-3"></iconify-icon>
                <p class="text-neutral-500 font-medium">Đang tải dữ liệu...</p>
            </div>
            
            <div id="productionStatsContent" class="hidden">
                <!-- Thông tin đơn hàng hiển thị phía trên bảng -->
                <div class="grid grid-cols-3 gap-4 mb-4">
                    <div class="bg-info-50 rounded-lg px-4 py-3 border border-info-100">
                        <div class="text-xs text-info-500 font-medium mb-1">Thời gian chốt đơn</div>
                        <div id="statsOrderDate" class="text-sm font-bold text-neutral-800">—</div>
                    </div>
                    <div class="bg-primary-50 rounded-lg px-4 py-3 border border-primary-100">
                        <div class="text-xs text-primary-500 font-medium mb-1">Số ngày hẹn</div>
                        <div id="statsDeliveryDays" class="text-sm font-bold text-neutral-800">—</div>
                    </div>
                    <div class="bg-danger-50 rounded-lg px-4 py-3 border border-danger-100">
                        <div class="text-xs text-danger-500 font-medium mb-1">Thời gian phải hoàn thiện xong</div>
                        <div id="statsDeadline" class="text-sm font-bold text-danger-700">—</div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table bordered-table sm-table mb-0 w-full text-sm">
                        <thead class="bg-neutral-50 text-center">
                            <tr>
                                <th class="font-bold text-neutral-600">STT</th>
                                <th class="font-bold text-neutral-600 text-left">Mã màu</th>
                                <th class="font-bold text-neutral-600">Tổng tấm</th>
                                <th class="font-bold text-neutral-600">Kính/CNC</th>
                                <th class="font-bold text-neutral-600">Xong Ngày 1</th>
                                <th class="font-bold text-neutral-600 bg-warning-50 text-warning-700">Đang Sản Xuất</th>
                                <th class="font-bold text-neutral-600">Xong Ngày 2</th>
                                <th class="font-bold text-neutral-600 bg-danger-50 text-danger-700">Còn Lại</th>
                            </tr>
                        </thead>
                        <tbody id="productionStatsTbody">
                            <!-- JS will populate -->
                        </tbody>
                        <tfoot id="productionStatsTfoot" class="bg-neutral-50 font-bold text-center">
                            <!-- JS will populate -->
                        </tfoot>
                    </table>
                </div>
            </div>
            
            <div id="productionStatsEmpty" class="hidden text-center py-10 text-neutral-500">
                <iconify-icon icon="lucide:inbox" class="text-5xl mb-2 opacity-50"></iconify-icon>
                <p>Không có dữ liệu vật tư nào.</p>
            </div>
        </div>
    </div>
</div>

<script>
    async function showProductionStats(orderId, orderCode) {
        const modal = document.getElementById('productionStatsModal');
        
        const loading = document.getElementById('productionStatsLoading');
        const content = document.getElementById('productionStatsContent');
        const empty = document.getElementById('productionStatsEmpty');
        const tbody = document.getElementById('productionStatsTbody');
        const tfoot = document.getElementById('productionStatsTfoot');
        
        document.getElementById('statsModalOrderCode').textContent = orderCode;
        
        modal.classList.remove('hidden');
        setTimeout(() => {
            modal.classList.remove('opacity-0');
            modal.querySelector('.bg-white').classList.remove('scale-95');
            modal.querySelector('.bg-white').classList.add('scale-100');
        }, 10);
        
        loading.classList.remove('hidden');
        content.classList.add('hidden');
        empty.classList.add('hidden');
        
        try {
            const response = await fetch(`/orders/${orderId}/production-stats`);
            if (!response.ok) throw new Error('Network error');
            const result = await response.json();
            
            if (result.success && result.data.length > 0) {
                // Hiển thị thông tin đơn hàng phía trên bảng
                document.getElementById('statsOrderDate').textContent = result.order_info?.order_date || '—';
                document.getElementById('statsDeliveryDays').textContent = result.order_info?.delivery_days || '—';
                document.getElementById('statsDeadline').textContent = result.order_info?.deadline || '—';

                let html = '';
                let totalT = 0, totalC = 0, totalD1 = 0, totalP = 0, totalD2 = 0, totalR = 0;
                
                result.data.forEach((row, index) => {
                    html += `
                        <tr class="text-center border-b border-neutral-100">
                            <td>${index + 1}</td>
                            <td class="text-left font-semibold text-neutral-700">${row.order_supply_code || row.supply_name || '—'}</td>
                            <td>${row.total_count}</td>
                            <td>${row.cnc_count}</td>
                            <td>${row.day1_count}</td>
                            <td class="bg-warning-50/50 text-warning-700">${row.in_production_count}</td>
                            <td>${row.day2_count}</td>
                            <td class="bg-danger-50/50 text-danger-600">${row.remaining_count}</td>
                        </tr>
                    `;
                    totalT += row.total_count;
                    totalC += row.cnc_count;
                    totalD1 += row.day1_count;
                    totalP += row.in_production_count;
                    totalD2 += row.day2_count;
                    totalR += row.remaining_count;
                });
                
                tbody.innerHTML = html;
                
                tfoot.innerHTML = `
                    <tr class="bg-neutral-50 font-semibold">
                        <td colspan="2" class="text-right py-3">Tổng cộng:</td>
                        <td>${totalT}</td>
                        <td>${totalC}</td>
                        <td>${totalD1}</td>
                        <td>${totalP}</td>
                        <td>${totalD2}</td>
                        <td class="text-danger-600" style="background-color: #fef2f2 !important;">${totalR}</td>
                    </tr>
                `;
                
                loading.classList.add('hidden');
                content.classList.remove('hidden');
            } else {
                loading.classList.add('hidden');
                empty.classList.remove('hidden');
            }
        } catch (error) {
            console.error(error);
            loading.classList.add('hidden');
            empty.innerHTML = `<div class="text-danger-500 font-medium">Lỗi tải dữ liệu. Vui lòng thử lại.</div>`;
            empty.classList.remove('hidden');
        }
    }
    
    function closeProductionStats() {
        const modal = document.getElementById('productionStatsModal');
        modal.classList.add('opacity-0');
        modal.querySelector('.bg-white').classList.remove('scale-100');
        modal.querySelector('.bg-white').classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
        }, 300);
    }
</script>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        if (typeof TomSelect !== 'undefined' && document.getElementById('filter_customer_id')) {
            new TomSelect('#filter_customer_id', {
                allowEmptyOption: true,
                placeholder: '-- Chọn khách hàng --',
            });
        }
    });
</script>

<!-- Modal cài đặt cảnh báo deadline -->
<div id="deadlineSettingsModal" style="z-index: 99999 !important;" class="fixed inset-0 hidden flex items-center justify-center bg-neutral-900/50 backdrop-blur-sm transition-all duration-300 opacity-0 p-4">
    <div class="bg-white rounded-xl shadow-2xl w-full max-w-sm transform scale-95 transition-all duration-300">
        <!-- Header -->
        <div class="flex items-center justify-between px-5 py-4 border-b border-neutral-200">
            <h5 class="text-base font-bold text-neutral-800 m-0 flex items-center gap-2">
                <iconify-icon icon="lucide:settings" class="text-primary-500"></iconify-icon>
                Cài đặt cảnh báo deadline
            </h5>
            <button type="button" onclick="closeDeadlineSettings()" class="text-neutral-400 hover:text-danger-500 transition-colors">
                <iconify-icon icon="lucide:x" class="text-xl"></iconify-icon>
            </button>
        </div>
        <!-- Body -->
        <form method="POST" action="{{ route('orders.save-deadline-setting') }}">
            @csrf
            <div class="p-5">
                <label class="block text-sm font-medium text-neutral-700 mb-2">Hiện cảnh báo khi còn bao nhiêu ngày?</label>
                <div class="flex items-center gap-3">
                    <input type="number" name="deadline_warning_days" min="0" max="30" value="{{ \Illuminate\Support\Facades\Cache::get('deadline_warning_days', 0) }}" class="form-control form-control-sm rounded-lg border-neutral-300 focus:border-primary-500 focus:ring-primary-500 w-32 text-center text-base font-bold">
                    <span class="text-sm text-neutral-500">ngày</span>
                </div>
            </div>
            <!-- Footer -->
            <div class="flex justify-end gap-2 px-5 py-3 border-t border-neutral-100">
                <button type="button" onclick="closeDeadlineSettings()" class="btn btn-sm bg-neutral-100 text-neutral-600 rounded-lg px-4">Hủy</button>
                <button type="submit" class="btn btn-sm btn-primary rounded-lg px-4">Lưu</button>
            </div>
        </form>
    </div>
</div>

<script>
    // Mở/đóng modal cài đặt deadline
    function openDeadlineSettings() {
        const modal = document.getElementById('deadlineSettingsModal');
        modal.classList.remove('hidden');
        setTimeout(() => {
            modal.classList.remove('opacity-0');
            modal.querySelector('.bg-white').classList.remove('scale-95');
            modal.querySelector('.bg-white').classList.add('scale-100');
        }, 10);
    }

    function closeDeadlineSettings() {
        const modal = document.getElementById('deadlineSettingsModal');
        modal.classList.add('opacity-0');
        modal.querySelector('.bg-white').classList.remove('scale-100');
        modal.querySelector('.bg-white').classList.add('scale-95');
        setTimeout(() => modal.classList.add('hidden'), 300);
    }
</script>

<!-- Modal Gom Lệnh Sản Xuất Nhanh -->
</script>

{{-- Khung menu dropdown của danh sách đơn hàng (đặt ngoài table-responsive để không bị lỗi UI clip che khuất) --}}
@foreach($orders as $order)
    <div id="dropdown-actions-{{ $order->id }}" class="z-50 hidden bg-white divide-y divide-neutral-100 rounded-xl shadow-lg border border-neutral-200 w-52 text-left">
        <ul class="py-2 text-sm text-neutral-700 space-y-0.5" aria-labelledby="btn-dropdown-{{ $order->id }}">
            
            @can('view order')
            {{-- Xem trước đơn hàng --}}
            <li>
                <button type="button" onclick="openOrderPreviewModal({{ $order->id }})" class="w-full flex items-center gap-2 px-4 py-2 hover:bg-emerald-50 text-emerald-700 text-left transition-colors font-medium cursor-pointer">
                    <iconify-icon icon="solar:document-text-bold-duotone" class="text-emerald-600 text-lg"></iconify-icon>
                    <span>Xem trước đơn hàng</span>
                </button>
            </li>

            {{-- Xuất Excel --}}
            <li>
                <a href="{{ route('orders.show', $order) }}?export=1" class="flex items-center gap-2 px-4 py-2 hover:bg-neutral-50 text-neutral-700 transition-colors">
                    <iconify-icon icon="lucide:file-spreadsheet" class="text-emerald-500 text-lg"></iconify-icon>
                    <span>Xuất Excel (.xlsx)</span>
                </a>
            </li>

            @if(in_array(strtolower($order->type ?? ''), ['acrylic', 'min_late', 'min_late_bm', 'flywood', 'plywood', 'lic']))
            {{-- Tải file xả tem cho Kỹ thuật --}}
            <li>
                <a href="{{ route('orders.show', $order) }}?export_nesting=1" class="flex items-center gap-2 px-4 py-2 hover:bg-neutral-50 text-emerald-700 font-medium transition-colors">
                    <iconify-icon icon="lucide:table-2" class="text-emerald-600 text-lg"></iconify-icon>
                    <span>Tải file xả tem (Nesting)</span>
                </a>
            </li>
            @endif

            {{-- In tem --}}
            <li>
                @if($order->type !== 'service')
                    <a href="{{ route('orders.print-labels', $order) }}" target="_blank" class="flex items-center gap-2 px-4 py-2 hover:bg-neutral-50 text-neutral-700 transition-colors">
                        <iconify-icon icon="lucide:printer" class="text-info-500 text-lg"></iconify-icon>
                        <span>In tem</span>
                    </a>
                @else
                    <button type="button" disabled class="w-full flex items-center gap-2 px-4 py-2 text-neutral-300 text-left cursor-not-allowed">
                        <iconify-icon icon="lucide:printer" class="text-neutral-300 text-lg"></iconify-icon>
                        <span>In tem</span>
                    </button>
                @endif
            </li>

            <li>
                <a href="{{ route('orders.show', $order) }}?open_rework=1" class="flex items-center gap-2 px-4 py-2 hover:bg-neutral-50 text-neutral-700 transition-colors">
                    <iconify-icon icon="lucide:rotate-ccw" class="text-amber-500 text-lg"></iconify-icon>
                    <span>Tạo đơn sửa tấm</span>
                </a>
            </li>
            <li>
                <a href="{{ route('orders.show', $order) }}?open_warranty=1" class="flex items-center gap-2 px-4 py-2 hover:bg-neutral-50 text-neutral-700 transition-colors">
                    <iconify-icon icon="lucide:shield-check" class="text-purple-600 text-lg"></iconify-icon>
                    <span>Tạo đơn bảo hành</span>
                </a>
            </li>
            @if($order->type === 'acrylic')
            <li>
                <a href="{{ route('orders.reuse-create', $order) }}" class="flex items-center gap-2 px-4 py-2 hover:bg-neutral-50 text-neutral-700 transition-colors">
                    <iconify-icon icon="lucide:layers" class="text-blue-500 text-lg"></iconify-icon>
                    <span>Tạo đơn tận dụng tấm</span>
                </a>
            </li>
            @endif
            <li>
                <a href="{{ route('orders.show', $order) }}?open_additional=1" class="flex items-center gap-2 px-4 py-2 hover:bg-neutral-50 text-neutral-700 transition-colors">
                    <iconify-icon icon="lucide:plus-circle" class="text-success-500 text-lg"></iconify-icon>
                    <span>Tạo đơn bổ sung</span>
                </a>
            </li>

            {{-- Phiếu kho (PXK / PNK) --}}
            <li class="border-t border-neutral-100 my-1 pt-1">
                <a href="{{ route('inventory.issues.create') }}?order_id={{ $order->id }}" class="flex items-center gap-2 px-4 py-2 hover:bg-rose-50 text-rose-700 transition-colors font-medium">
                    <iconify-icon icon="solar:export-bold" class="text-rose-600 text-lg"></iconify-icon>
                    <span>Tạo phiếu xuất kho (PXK)</span>
                </a>
            </li>
            <li>
                <a href="{{ route('inventory.receipts.create') }}?order_id={{ $order->id }}" class="flex items-center gap-2 px-4 py-2 hover:bg-primary-50 text-primary-700 transition-colors font-medium">
                    <iconify-icon icon="solar:import-bold" class="text-primary-600 text-lg"></iconify-icon>
                    <span>Tạo phiếu nhập kho (PNK)</span>
                </a>
            </li>
            @endcan

            {{-- Kế toán duyệt --}}
            @if(auth()->user()?->canApproveAccountantOrder())
                @if(!$order->accountant_approved_by && !in_array($order->status, ['in_production', 'completed', 'cancelled']))
                <li class="border-t border-neutral-100 my-1 pt-1">
                    <form method="POST" action="{{ route('orders.update-status', $order) }}" onsubmit="return confirm('Kế toán xác nhận duyệt đơn hàng {{ $order->order_code }}?')">
                        @csrf
                        <input type="hidden" name="status" value="accountant_approve">
                        <button type="submit" class="w-full flex items-center gap-2 px-4 py-2 hover:bg-emerald-50 text-emerald-700 text-left transition-colors font-medium">
                            <iconify-icon icon="lucide:check-circle" class="text-emerald-600 text-lg"></iconify-icon>
                            <span>Kế toán duyệt</span>
                        </button>
                    </form>
                </li>
                @endif
            @endif

            {{-- Chuyển sản xuất (Kỹ thuật duyệt) --}}
            @if(auth()->user()?->canApproveTechnicalOrder())
                @if(!$order->technical_approved_by && !in_array($order->status, ['in_production', 'completed', 'cancelled']))
                    @if($order->accountant_approved_by)
                    <li class="border-t border-neutral-100 my-1 pt-1">
                        <form method="POST" action="{{ route('orders.update-status', $order) }}" onsubmit="return confirm('Kỹ thuật xác nhận duyệt & Chuyển đơn hàng {{ $order->order_code }} sang sản xuất?')">
                            @csrf
                            <input type="hidden" name="status" value="transferred">
                            <button type="submit" class="w-full flex items-center gap-2 px-4 py-2 hover:bg-violet-50 text-violet-700 text-left transition-colors font-medium">
                                <iconify-icon icon="lucide:factory" class="text-violet-600 text-lg"></iconify-icon>
                                <span>{{ !empty($order->edit_reason) ? 'Chuyển SX lại' : 'Kỹ thuật duyệt (Chuyển SX)' }}</span>
                            </button>
                        </form>
                    </li>
                    @else
                    <li class="border-t border-neutral-100 my-1 pt-1">
                        <button type="button" onclick="alert('Đơn hàng cần được Kế toán duyệt trước khi Kỹ thuật duyệt chuyển sản xuất!')" class="w-full flex items-center gap-2 px-4 py-2 text-neutral-400 text-left cursor-not-allowed opacity-60 font-medium" title="Cần Kế toán duyệt trước khi Kỹ thuật duyệt">
                            <iconify-icon icon="lucide:factory" class="text-neutral-400 text-lg"></iconify-icon>
                            <span>Kỹ thuật duyệt (Chờ KT duyệt)</span>
                        </button>
                    </li>
                    @endif
                @endif
            @endif

            {{-- Hoàn thành trọn vẹn đơn hàng --}}
            @if(!empty($canCompleteOrders) && !in_array($order->status, ['draft', 'cancelled', 'completed']))
            <li class="border-t border-neutral-100 my-1 pt-1">
                <form method="POST" action="{{ route('orders.force-complete', $order) }}" onsubmit="return confirm('Xác nhận hoàn thành trọn vẹn đơn {{ $order->order_code ?: ('#' . $order->id) }}?\nHệ thống sẽ tự động:\n- Duyệt đơn & điền đủ 5 công đoạn (Ép, CNC, Dán cạnh, Làm đẹp, QC)\n- Đóng gói full tấm vào kiện\n- Xác nhận xuất xưởng & giao hàng\n- Chuyển trạng thái sang Hoàn thành (không đổi công nợ)')">
                    @csrf
                    <button type="submit" class="w-full flex items-center gap-2 px-4 py-2 hover:bg-teal-50 text-teal-700 text-left transition-colors font-semibold cursor-pointer">
                        <iconify-icon icon="lucide:check-check" class="text-teal-600 text-lg"></iconify-icon>
                        <span>Hoàn thành trọn vẹn đơn</span>
                    </button>
                </form>
            </li>
            @endif

            {{-- Yêu cầu sửa đơn (Chỉ Kế toán) --}}
            @php
                $canRequestEditAccountant = auth()->user()?->canApproveAccountantOrder() && $order->status !== 'cancelled';
            @endphp
            @if($canRequestEditAccountant && in_array($order->status, ['draft', 'pending', 'transferred', 'in_production', 'completed']))
            <li class="{{ in_array($order->status, ['draft', 'pending']) ? '' : 'border-t border-neutral-100 my-1 pt-1' }}">
                <button type="button" onclick="openRequestEditModal('{{ route('orders.update-status', $order) }}', '{{ $order->order_code }}', 'accountant')" class="w-full flex items-center gap-2 px-4 py-2 hover:bg-amber-50 text-amber-700 text-left transition-colors font-medium">
                    <iconify-icon icon="lucide:alert-circle" class="text-amber-600 text-lg"></iconify-icon>
                    <span>Yêu cầu sửa đơn</span>
                </button>
            </li>
            @endif

            @can('edit order')
            {{-- Chỉnh sửa đơn hàng --}}
            <li class="{{ in_array($order->status, ['draft', 'pending', 'cancelled']) ? '' : 'border-t border-neutral-100 my-1 pt-1' }}">
                @if($order->isPendingSaleEditApproval())
                    <button type="button" disabled class="w-full flex items-center justify-between px-4 py-2 bg-purple-50 text-purple-800 text-left cursor-not-allowed" title="Đã gửi yêu cầu: {{ $order->edit_reason }}">
                        <div class="flex items-center gap-2">
                            <iconify-icon icon="lucide:clock" class="text-purple-600 text-lg"></iconify-icon>
                            <span>Chờ KT mở sửa</span>
                        </div>
                        <span class="text-[10px] bg-purple-100 text-purple-800 font-bold px-1.5 py-0.5 rounded border border-purple-200">Đang chờ</span>
                    </button>
                @elseif($order->isLockedForEdit())
                    <button type="button" onclick="openRequestEditModal('{{ route('orders.update-status', $order) }}', '{{ $order->order_code }}', 'sale')" class="w-full flex items-center justify-between px-4 py-2 hover:bg-amber-50 text-neutral-700 text-left transition-colors cursor-pointer" title="Đơn đã khóa - Bấm để gửi yêu cầu mở sửa tới Kế toán">
                        <div class="flex items-center gap-2">
                            <iconify-icon icon="lucide:lock" class="text-amber-500 text-lg"></iconify-icon>
                            <span>Chỉnh sửa đơn</span>
                        </div>
                        <span class="text-[10px] bg-amber-100 text-amber-800 font-bold px-1.5 py-0.5 rounded border border-amber-200">Xin mở sửa</span>
                    </button>
                @elseif($order->isRequestedEdit())
                    <a href="{{ route('orders.edit', $order) }}" class="flex items-center justify-between px-4 py-2 bg-amber-50 hover:bg-amber-100 text-amber-900 transition-colors font-bold" title="Yêu cầu sửa: {{ $order->edit_reason }}">
                        <div class="flex items-center gap-2">
                            <iconify-icon icon="lucide:edit-3" class="text-amber-600 text-lg"></iconify-icon>
                            <span>Sửa theo yêu cầu</span>
                        </div>
                        <span class="text-[10px] bg-amber-200 text-amber-800 font-bold px-1.5 py-0.5 rounded animate-pulse">Cần sửa</span>
                    </a>
                @else
                    <a href="{{ route('orders.edit', $order) }}" class="flex items-center gap-2 px-4 py-2 hover:bg-neutral-50 text-neutral-700 transition-colors">
                        <iconify-icon icon="lucide:edit" class="text-primary-500 text-lg"></iconify-icon>
                        <span>Chỉnh sửa đơn</span>
                    </a>
                @endif
            </li>

            @if($order->status === 'cancelled')
            <li>
                <form method="POST" action="{{ route('orders.update-status', $order) }}" onsubmit="return confirm('Chuyển đơn hàng đã hủy này vào Đơn nháp để chỉnh sửa hoặc khôi phục?')">
                    @csrf
                    <input type="hidden" name="status" value="to_draft">
                    <button type="submit" class="w-full flex items-center gap-2 px-4 py-2 hover:bg-amber-50 text-amber-700 text-left transition-colors font-medium">
                        <iconify-icon icon="lucide:file-text" class="text-amber-600 text-lg"></iconify-icon>
                        <span>Chuyển vào đơn nháp</span>
                    </button>
                </form>
            </li>
            @endif

            {{-- Hủy nhanh đơn (Chỉ cho phép khi chưa hoàn thành và chưa bị hủy) --}}
            @if(!in_array($order->status, ['cancelled', 'completed']))
            <li>
                <form method="POST" action="{{ route('orders.update-status', $order) }}" onsubmit="return confirm('Bạn có chắc chắn muốn hủy đơn hàng này?')">
                    @csrf
                    <input type="hidden" name="status" value="cancelled">
                    <button type="submit" class="w-full flex items-center gap-2 px-4 py-2 hover:bg-danger-50 text-danger-600 text-left transition-colors">
                        <iconify-icon icon="lucide:ban" class="text-danger-500 text-lg"></iconify-icon>
                        <span>Hủy đơn hàng</span>
                    </button>
                </form>
            </li>
            @endif
            @endcan

            @can('delete order')
            {{-- Xóa đơn --}}
            <li class="border-t border-neutral-100 my-1 pt-1">
                <form method="POST" action="{{ route('orders.destroy', $order) }}" onsubmit="return confirm('Xóa đơn hàng này?')">
                    @csrf @method('DELETE')
                    <input type="hidden" name="search" value="{{ $search }}">
                    <input type="hidden" name="per_page" value="{{ $perPage }}">
                    <input type="hidden" name="filter_order_code" value="{{ request('filter_order_code') }}">
                    <input type="hidden" name="filter_customer_name" value="{{ request('filter_customer_name') }}">
                    <input type="hidden" name="filter_status" value="{{ request('filter_status') }}">
                    <button type="submit" class="w-full flex items-center gap-2 px-4 py-2 hover:bg-danger-50 text-danger-600 text-left transition-colors">
                        <iconify-icon icon="fluent:delete-24-regular" class="text-danger-500 text-lg"></iconify-icon>
                        <span>Xóa đơn hàng</span>
                    </button>
                </form>
            </li>
            @endcan
        </ul>
    </div>

    {{-- Popup Chi tiết Tiến trình duyệt đơn hàng (Hiển thị nổi, không làm vỡ bố cục 1 dòng của bảng) --}}
    <div id="dropdown-approval-{{ $order->id }}" class="z-50 hidden bg-white rounded-2xl shadow-2xl border border-neutral-200 w-96 p-4 text-left">
        {{-- Header popup --}}
        <div class="flex items-center justify-between pb-3 mb-3 border-b border-neutral-100">
            <div>
                <div class="flex items-center gap-2">
                    <span class="font-bold text-sm text-neutral-900">#{{ $order->order_code }}</span>
                    <span class="text-xs font-semibold text-neutral-600 truncate max-w-[150px]">{{ $order->customer?->name }}</span>
                </div>
                <div class="text-[11px] text-neutral-400 mt-0.5">Chi tiết tiến trình xét duyệt</div>
            </div>
            @php
                $statusBadgeColors = [
                    'draft' => 'bg-neutral-100 text-neutral-600',
                    'pending' => 'bg-warning-100 text-warning-700',
                    'transferred' => 'bg-info-100 text-info-700',
                    'in_production' => 'bg-indigo-100 text-indigo-700 border border-indigo-200',
                    'completed' => 'bg-success-100 text-success-700',
                    'cancelled' => 'bg-danger-100 text-danger-700',
                ];
                $statusBadgeLabels = [
                    'draft' => 'Nháp',
                    'pending' => 'Chờ xử lý',
                    'transferred' => 'Chuyển SX',
                    'in_production' => 'Đang SX',
                    'completed' => 'Hoàn thành',
                    'cancelled' => 'Đã hủy',
                ];
            @endphp
            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $statusBadgeColors[$order->status] ?? 'bg-neutral-100 text-neutral-700' }}">
                {{ $statusBadgeLabels[$order->status] ?? $order->status }}
            </span>
        </div>

        {{-- THÔNG TIN TỪ CHỐI / YÊU CẦU SỬA (NẾU CÓ) --}}
        @if(!empty($order->edit_reason))
            @php $isSalePendingBox = $order->isPendingSaleEditApproval(); @endphp
            <div class="p-3 mb-3 rounded-xl {{ $isSalePendingBox ? 'bg-purple-50 border-purple-300 text-purple-950' : 'bg-amber-50 border-amber-300 text-amber-950' }} border text-xs shadow-2xs">
                <div class="flex items-center justify-between gap-1 font-bold {{ $isSalePendingBox ? 'text-purple-900' : 'text-amber-900' }} mb-1.5">
                    <span class="flex items-center gap-1.5">
                        <iconify-icon icon="{{ $isSalePendingBox ? 'lucide:unlock' : 'lucide:alert-triangle' }}" class="{{ $isSalePendingBox ? 'text-purple-600' : 'text-amber-600' }} text-base shrink-0"></iconify-icon>
                        <span>
                            @if($isSalePendingBox)
                                Sale xin mở sửa đơn (Chờ KT xác nhận)
                            @elseif($order->rejected_step === 'sale_approved')
                                KT đã mở sửa theo YC của Sale
                            @elseif($order->rejected_step === 'technical')
                                Kỹ thuật yêu cầu sửa
                            @elseif($order->rejected_step === 'sale')
                                Sale xin sửa lại
                            @else
                                Kế toán yêu cầu sửa
                            @endif
                        </span>
                    </span>
                    @if($order->rejected_at)
                        <span class="text-[11px] font-medium {{ $isSalePendingBox ? 'text-purple-700' : 'text-amber-700' }}">{{ $order->rejected_at->format('H:i d/m') }}</span>
                    @endif
                </div>
                <div class="text-neutral-700 text-[11px] mb-1.5">
                    Người yêu cầu: <strong class="text-neutral-900">{{ $order->rejecter?->name ?? 'Người kiểm tra' }}</strong>
                </div>
                <div class="p-2.5 bg-white/90 rounded-lg border {{ $isSalePendingBox ? 'border-purple-200 text-purple-950' : 'border-amber-200 text-amber-900' }} italic text-[11px] leading-relaxed shadow-2xs">
                    "{{ $order->edit_reason }}"
                </div>
                @if($isSalePendingBox && auth()->user()?->canApproveAccountantOrder())
                    <div class="flex items-center justify-end gap-2 mt-2.5 pt-2 border-t border-purple-200">
                        <form method="POST" action="{{ route('orders.update-status', $order) }}" class="m-0" onsubmit="return confirm('Từ chối yêu cầu mở sửa đơn {{ $order->order_code }}?')">
                            @csrf
                            <input type="hidden" name="status" value="reject_sale_edit">
                            <button type="submit" class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-white hover:bg-rose-50 text-rose-600 border border-rose-300 transition-colors cursor-pointer">
                                Từ chối
                            </button>
                        </form>
                        <form method="POST" action="{{ route('orders.update-status', $order) }}" class="m-0" onsubmit="return confirm('Xác nhận mở khóa sửa đơn {{ $order->order_code }} cho Sale?')">
                            @csrf
                            <input type="hidden" name="status" value="approve_sale_edit">
                            <button type="submit" class="px-3 py-1 rounded-lg text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white transition-colors shadow-2xs cursor-pointer">
                                Xác nhận mở sửa
                            </button>
                        </form>
                    </div>
                @endif
            </div>
        @endif

        {{-- BƯỚC 1: KẾ TOÁN DUYỆT --}}
        <div class="p-3 rounded-xl border {{ $order->accountant_approved_by ? 'bg-emerald-50/60 border-emerald-200' : 'bg-neutral-50 border-neutral-200' }} mb-2.5">
            <div class="flex items-center justify-between gap-2 mb-1.5">
                <div class="flex items-center gap-1.5">
                    <span class="w-5 h-5 rounded-full flex items-center justify-center text-xs font-bold {{ $order->accountant_approved_by ? 'bg-emerald-600 text-white' : 'bg-neutral-300 text-neutral-700' }}">1</span>
                    <span class="font-bold text-xs text-neutral-800">Kế toán duyệt</span>
                </div>
                @if($order->accountant_approved_by)
                    <span class="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-700 bg-emerald-100 px-2 py-0.5 rounded-full">
                        <iconify-icon icon="lucide:check" class="text-xs"></iconify-icon>
                        Đã duyệt
                    </span>
                @else
                    <span class="text-[11px] font-semibold text-neutral-400 italic">Chờ duyệt</span>
                @endif
            </div>

            @if($order->accountant_approved_by)
                <div class="text-[11px] text-neutral-600 pl-6.5 flex items-center justify-between mt-1">
                    <span>Người duyệt: <strong class="text-neutral-800">{{ $order->accountantApprover?->name }}</strong></span>
                    <span class="text-neutral-400 font-medium">{{ $order->accountant_approved_at?->format('H:i d/m/Y') }}</span>
                </div>
                @if(auth()->user()?->canApproveAccountantOrder() && $order->status !== 'cancelled')
                    <div class="flex items-center gap-2 mt-2 pt-2 border-t border-emerald-200/60 justify-end">
                        <button type="button" onclick="openRequestEditModal('{{ route('orders.update-status', $order) }}', '{{ $order->order_code }}', 'accountant')" class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-white hover:bg-amber-50 text-amber-700 border border-amber-300 transition-colors shadow-2xs">
                            Thu hồi duyệt / Yêu cầu sửa
                        </button>
                    </div>
                @endif
            @else
                @if(auth()->user()?->canApproveAccountantOrder())
                    @if($order->status !== 'cancelled')
                        <div class="flex items-center gap-2 mt-2 pt-2 border-t border-neutral-200/60 justify-end">
                            <button type="button" onclick="openRequestEditModal('{{ route('orders.update-status', $order) }}', '{{ $order->order_code }}', 'accountant')" class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-300 transition-colors">
                                Yêu cầu sửa
                            </button>
                            @if($order->status !== 'completed')
                                <form method="POST" action="{{ route('orders.update-status', $order) }}" class="m-0" onsubmit="return confirm('Kế toán xác nhận duyệt đơn {{ $order->order_code }}?')">
                                    @csrf
                                    <input type="hidden" name="status" value="accountant_approve">
                                    <button type="submit" class="px-3 py-1 rounded-lg text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white transition-colors shadow-2xs">
                                        Duyệt đơn
                                    </button>
                                </form>
                            @endif
                        </div>
                    @endif
                @endif
            @endif
        </div>

        {{-- BƯỚC 2: KỸ THUẬT DUYỆT (CHUYỂN SX) --}}
        <div class="p-3 rounded-xl border {{ $order->technical_approved_by ? 'bg-blue-50/60 border-blue-200' : 'bg-neutral-50 border-neutral-200' }}">
            <div class="flex items-center justify-between gap-2 mb-1.5">
                <div class="flex items-center gap-1.5">
                    <span class="w-5 h-5 rounded-full flex items-center justify-center text-xs font-bold {{ $order->technical_approved_by ? 'bg-blue-600 text-white' : 'bg-neutral-300 text-neutral-700' }}">2</span>
                    <span class="font-bold text-xs text-neutral-800">Kỹ thuật duyệt (Chuyển SX)</span>
                </div>
                @if($order->technical_approved_by)
                    <span class="inline-flex items-center gap-1 text-[11px] font-bold text-blue-700 bg-blue-100 px-2 py-0.5 rounded-full">
                        <iconify-icon icon="lucide:check-check" class="text-xs"></iconify-icon>
                        Đã duyệt
                    </span>
                @else
                    <span class="text-[11px] font-semibold text-neutral-400 italic">Chờ duyệt</span>
                @endif
            </div>

            @if($order->technical_approved_by)
                <div class="text-[11px] text-neutral-600 pl-6.5 flex items-center justify-between mt-1">
                    <span>Người duyệt: <strong class="text-neutral-800">{{ $order->technicalApprover?->name ?? 'Kỹ thuật' }}</strong></span>
                    <span class="text-neutral-400 font-medium">{{ $order->technical_approved_at?->format('H:i d/m/Y') }}</span>
                </div>
            @else
                @if(auth()->user()?->canApproveTechnicalOrder())
                    @if(!in_array($order->status, ['cancelled', 'completed']))
                        @if($order->accountant_approved_by)
                            <div class="flex items-center gap-2 mt-2 pt-2 border-t border-neutral-200/60 justify-end">
                                <form method="POST" action="{{ route('orders.update-status', $order) }}" class="m-0" onsubmit="return confirm('Kỹ thuật xác nhận duyệt & Chuyển sản xuất đơn {{ $order->order_code }}?')">
                                    @csrf
                                    <input type="hidden" name="status" value="transferred">
                                    <button type="submit" class="px-3 py-1 rounded-lg text-xs font-bold bg-violet-600 hover:bg-violet-700 text-white transition-colors shadow-2xs">
                                        {{ !empty($order->edit_reason) ? 'Chuyển lại SX' : 'Duyệt & Chuyển SX' }}
                                    </button>
                                </form>
                            </div>
                        @else
                            <div class="mt-2 pt-2 border-t border-neutral-200/60 text-right">
                                <span class="text-[11px] text-neutral-400 italic">Cần Kế toán duyệt trước</span>
                            </div>
                        @endif
                    @endif
                @endif
            @endif
        </div>

        {{-- BƯỚC 3: ƯU TIÊN SẢN XUẤT (ĐỒNG BỘ VỚI /orders/sequence) --}}
        @php
            $canEditOrderPriority = auth()->user()?->can('view sequence')
                || auth()->user()?->can('edit order')
                || auth()->user()?->can('approve order')
                || auth()->user()?->canApproveTechnicalOrder()
                || auth()->user()?->canApproveAccountantOrder()
                || auth()->user()?->hasRole('Admin');
            $isOrderPrioritized = (int) ($order->production_priority ?? 0) > 0;
        @endphp
        @if(!in_array($order->status, ['draft', 'cancelled', 'completed']))
            <div class="p-3 rounded-xl border mt-2.5 {{ $isOrderPrioritized ? 'bg-amber-50/80 border-amber-300' : 'bg-neutral-50 border-neutral-200' }}">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-1.5">
                        <span class="w-5 h-5 rounded-full flex items-center justify-center text-xs font-bold {{ $isOrderPrioritized ? 'bg-amber-500 text-white' : 'bg-neutral-300 text-neutral-700' }}">
                            <iconify-icon icon="lucide:arrow-up" class="text-xs"></iconify-icon>
                        </span>
                        <span class="font-bold text-xs text-neutral-800">Ưu tiên sản xuất</span>
                    </div>
                    @if($isOrderPrioritized)
                        <span class="inline-flex items-center gap-1 text-[11px] font-bold text-amber-800 bg-amber-100 px-2 py-0.5 rounded-full border border-amber-200">
                            Đang ưu tiên
                        </span>
                    @else
                        <span class="text-[11px] font-semibold text-neutral-400 italic">Theo hạn giao</span>
                    @endif
                </div>

                @if($canEditOrderPriority)
                    <div class="flex items-center justify-end flex-wrap gap-1.5 mt-2 pt-2 border-t {{ $isOrderPrioritized ? 'border-amber-200/70' : 'border-neutral-200/60' }}">
                        <button type="button"
                            onclick="prioritizeOrderOnIndex({{ $order->id }}, { action: 'top' }, this)"
                            class="px-2.5 py-1 rounded-lg text-xs font-bold bg-amber-500 hover:bg-amber-600 text-white transition-colors shadow-2xs inline-flex items-center gap-1"
                            title="Đưa đơn lên vị trí #1 trên /orders/sequence và các công đoạn">
                            <iconify-icon icon="lucide:arrow-up-to-line" class="text-xs"></iconify-icon>
                            <span>Lên đầu (#1)</span>
                        </button>
                        <button type="button"
                            onclick="openOrderIndexPriorityModal({{ $order->id }}, '{{ addslashes($order->order_code ?: '#' . $order->id) }}', {{ $isOrderPrioritized ? 'true' : 'false' }})"
                            class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-white hover:bg-neutral-100 text-neutral-700 border border-neutral-300 transition-colors shadow-2xs inline-flex items-center gap-1"
                            title="Đặt vị trí ưu tiên cụ thể">
                            <iconify-icon icon="lucide:sliders-horizontal" class="text-xs"></iconify-icon>
                            <span>Sửa vị trí</span>
                        </button>
                        @if($isOrderPrioritized)
                            <button type="button"
                                onclick="prioritizeOrderOnIndex({{ $order->id }}, { action: 'clear' }, this)"
                                class="px-2 py-1 rounded-lg text-xs font-semibold bg-white hover:bg-rose-50 text-rose-600 border border-rose-200 transition-colors"
                                title="Bỏ ưu tiên, sắp xếp lại theo hạn giao">
                                Bỏ
                            </button>
                        @endif
                    </div>
                @endif
            </div>
        @endif
    </div>
@endforeach
@include('orders._request_edit_modal')

{{-- Modal Sửa vị trí ưu tiên sản xuất (đồng bộ với /orders/sequence) --}}
<div id="orderIndexPriorityModal" class="fixed inset-0 z-[999999] bg-black/60 backdrop-blur-sm hidden flex items-center justify-center p-4">
    <div class="bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-2xl w-full max-w-md overflow-hidden shadow-2xl">
        <div class="px-5 py-4 border-b border-neutral-200 flex items-center justify-between">
            <h5 class="text-base font-bold text-neutral-900 mb-0 flex items-center gap-2">
                <iconify-icon icon="lucide:sliders-horizontal" class="text-amber-500 text-lg"></iconify-icon>
                <span>Ưu tiên đơn <span id="orderIdxPriorityCode" class="text-primary-600 font-mono"></span></span>
            </h5>
            <button type="button" onclick="closeOrderIndexPriorityModal()" class="text-neutral-400 hover:text-neutral-700 text-xl leading-none">
                <iconify-icon icon="lucide:x"></iconify-icon>
            </button>
        </div>

        <div class="p-5 flex flex-col gap-4">
            <div>
                <label for="orderIdxPriorityPosInput" class="block text-xs font-bold text-neutral-700 uppercase tracking-wider mb-1.5">
                    Đặt vào vị trí thứ (1 = trên đầu /orders/sequence)
                </label>
                <div class="flex items-center gap-2">
                    <input type="number" id="orderIdxPriorityPosInput" min="1"
                        class="form-control rounded-xl border-neutral-300 text-sm font-bold w-28 text-center" value="1">
                    <a href="{{ route('orders.sequence') }}" target="_blank" class="text-xs font-semibold text-primary-600 hover:underline">
                        Xem bảng /orders/sequence
                    </a>
                </div>
            </div>

            <div class="flex flex-wrap gap-2 pt-2 border-t border-neutral-100">
                <button type="button" onclick="submitOrderIndexPriorityAction('top')"
                    class="btn flex-1 bg-amber-500 hover:bg-amber-600 text-white px-4 py-2.5 rounded-xl text-xs font-bold inline-flex items-center justify-center gap-1.5 whitespace-nowrap">
                    <iconify-icon icon="lucide:arrow-up-to-line" class="text-sm"></iconify-icon>
                    <span>Đưa lên đầu (#1)</span>
                </button>
                <button type="button" onclick="submitOrderIndexPriorityAction('position')"
                    class="btn flex-1 bg-primary-600 hover:bg-primary-700 text-white px-4 py-2.5 rounded-xl text-xs font-bold inline-flex items-center justify-center gap-1.5 whitespace-nowrap">
                    <iconify-icon icon="lucide:check" class="text-sm"></iconify-icon>
                    <span>Lưu vị trí</span>
                </button>
            </div>

            <button type="button" id="orderIdxClearPriorityBtn" onclick="submitOrderIndexPriorityAction('clear')"
                class="btn w-full bg-neutral-100 hover:bg-neutral-200 text-neutral-700 px-4 py-2 rounded-xl text-xs font-semibold hidden">
                Bỏ ưu tiên (sắp xếp lại theo hạn giao)
            </button>
        </div>
    </div>
</div>

{{-- Menu dropdown chuyển nhanh loại đơn hàng --}}
<div id="orderTypeDropdownMenu" class="hidden fixed z-[99999] w-44 bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-700 rounded-xl shadow-xl py-1.5 text-xs">
    <div class="px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-neutral-400 border-b border-neutral-100 mb-1">
        Chuyển loại đơn <span id="orderTypeMenuCode" class="text-primary-600 font-mono"></span>
    </div>
    @foreach([
        ['key' => 'acrylic',     'label' => 'Acrylic',     'dot' => 'bg-blue-500'],
        ['key' => 'min_late',    'label' => 'Min-Late',    'dot' => 'bg-emerald-500'],
        ['key' => 'min_late_bm', 'label' => 'Min-Late BM', 'dot' => 'bg-teal-500'],
        ['key' => 'Flywood',     'label' => 'Flywood',     'dot' => 'bg-amber-500'],
        ['key' => 'glass',       'label' => 'Glass',       'dot' => 'bg-cyan-500'],
    ] as $opt)
        <button type="button"
            onclick="selectOrderTypeOption('{{ $opt['key'] }}')"
            data-type-key="{{ $opt['key'] }}"
            class="order-type-menu-option w-full px-3 py-2 text-left flex items-center justify-between hover:bg-neutral-100 dark:hover:bg-neutral-800 text-neutral-800 dark:text-neutral-200 font-semibold transition-colors">
            <span class="flex items-center gap-2">
                <span class="w-2 h-2 rounded-full {{ $opt['dot'] }}"></span>
                <span>{{ $opt['label'] }}</span>
            </span>
            <iconify-icon icon="lucide:check" class="order-type-option-check text-primary-600 hidden"></iconify-icon>
        </button>
    @endforeach
</div>

{{-- Container nạp modal Xem trước đơn hàng động bằng AJAX --}}
<div id="order-preview-modal-container"></div>
@endsection

@push('scripts')
<script>
    function openOrderPreviewModal(orderId) {
        const container = document.getElementById('order-preview-modal-container');
        if (!container) return;

        // Loading indicator
        const loadingEl = document.createElement('div');
        loadingEl.id = 'preview-order-loading-indicator';
        loadingEl.style.cssText = 'position:fixed; inset:0; z-index:99999999; display:flex; align-items:center; justify-content:center; background:rgba(0,0,0,0.45); backdrop-filter:blur(2px);';
        loadingEl.innerHTML = `
            <div class="bg-white rounded-2xl px-6 py-4 shadow-2xl flex items-center gap-3 border border-neutral-200">
                <iconify-icon icon="line-md:loading-loop" class="text-2xl text-emerald-600 animate-spin"></iconify-icon>
                <span class="text-xs font-bold text-neutral-800">Đang tải bản xem trước đơn hàng...</span>
            </div>
        `;
        document.body.appendChild(loadingEl);

        fetch(`/orders/${orderId}/preview`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(res => {
            if (!res.ok) throw new Error('Không thể tải bản xem trước đơn hàng');
            return res.text();
        })
        .then(html => {
            loadingEl.remove();

            // Xóa modal xem trước cũ nếu có
            const oldModal = document.getElementById('preview-order-modal');
            if (oldModal) oldModal.remove();

            // Đưa HTML modal mới vào container
            container.innerHTML = html;

            // Chạy các script của preview modal
            const scripts = container.querySelectorAll('script');
            scripts.forEach(s => {
                const newScript = document.createElement('script');
                if (s.src) {
                    newScript.src = s.src;
                } else {
                    newScript.textContent = s.textContent;
                }
                document.body.appendChild(newScript);
            });

            // Kích hoạt hiển thị modal
            if (typeof previewOrder === 'function') {
                previewOrder();
            } else {
                const m = document.getElementById('preview-order-modal');
                if (m) {
                    m.style.display = 'flex';
                    document.body.style.overflow = 'hidden';
                }
            }
        })
        .catch(err => {
            loadingEl.remove();
            alert(err.message || 'Lỗi khi tải bản xem trước');
        });
    }

    let activeOrderTypeSwitchBtn = null;
    const orderTypeUpdateUrlTemplate = @json(route('orders.update-type', ['order' => '__ORDER_ID__']));
    const orderTypeCsrfToken = @json(csrf_token());

    function openOrderTypeSwitcher(event, btn) {
        if (event) {
            event.preventDefault();
            event.stopPropagation();
        }
        const menu = document.getElementById('orderTypeDropdownMenu');
        if (!menu || !btn) return;

        if (activeOrderTypeSwitchBtn === btn && !menu.classList.contains('hidden')) {
            closeOrderTypeSwitcher();
            return;
        }

        activeOrderTypeSwitchBtn = btn;
        const currentType = btn.dataset.currentType || '';
        const orderCode = btn.dataset.orderCode || '';
        const codeEl = document.getElementById('orderTypeMenuCode');
        if (codeEl) codeEl.textContent = orderCode;

        menu.querySelectorAll('.order-type-menu-option').forEach(opt => {
            const isCurrent = opt.dataset.typeKey === currentType;
            const check = opt.querySelector('.order-type-option-check');
            if (check) check.classList.toggle('hidden', !isCurrent);
            opt.classList.toggle('bg-primary-50/70', isCurrent);
        });

        menu.classList.remove('hidden');
        const rect = btn.getBoundingClientRect();
        const menuW = menu.offsetWidth || 176;
        const menuH = menu.offsetHeight || 170;

        let left = rect.left;
        if (left + menuW > window.innerWidth - 12) {
            left = window.innerWidth - menuW - 12;
        }
        let top = rect.bottom + 6;
        if (top + menuH > window.innerHeight - 12) {
            top = Math.max(8, rect.top - menuH - 6);
        }

        menu.style.left = Math.max(8, left) + 'px';
        menu.style.top = top + 'px';
    }

    function closeOrderTypeSwitcher() {
        const menu = document.getElementById('orderTypeDropdownMenu');
        if (menu) menu.classList.add('hidden');
        activeOrderTypeSwitchBtn = null;
    }

    async function selectOrderTypeOption(newType) {
        const btn = activeOrderTypeSwitchBtn;
        if (!btn) return;
        const orderId = btn.dataset.orderId;
        const currentType = btn.dataset.currentType || '';

        closeOrderTypeSwitcher();
        if (!orderId || newType === currentType) return;

        const origHtml = btn.innerHTML;
        btn.disabled = true;
        btn.classList.add('opacity-60');

        try {
            const url = orderTypeUpdateUrlTemplate.replace('__ORDER_ID__', String(orderId));
            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': orderTypeCsrfToken,
                },
                body: JSON.stringify({ type: newType }),
            });
            const data = await res.json();
            if (!res.ok) {
                throw new Error(data.message || 'Không thể chuyển loại đơn.');
            }

            if (data.reload_needed) {
                window.location.reload();
                return;
            }

            btn.dataset.currentType = data.type;
            btn.className = `order-type-switch-btn inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-semibold cursor-pointer hover:opacity-80 transition-opacity ${data.badge_class}`;
            btn.innerHTML = `<span class="order-type-badge-label">${data.label}</span><iconify-icon icon="lucide:chevron-down" class="text-[11px] opacity-75"></iconify-icon>`;

            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    icon: 'success',
                    title: data.message,
                    showConfirmButton: false,
                    timer: 2000,
                });
            }
        } catch (err) {
            btn.innerHTML = origHtml;
            alert(err.message || 'Lỗi khi chuyển loại đơn.');
        } finally {
            btn.disabled = false;
            btn.classList.remove('opacity-60');
        }
    }

    document.addEventListener('click', function (e) {
        if (!e.target.closest('#orderTypeDropdownMenu') && !e.target.closest('.order-type-switch-btn')) {
            closeOrderTypeSwitcher();
        }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeOrderTypeSwitcher();
    });
    window.addEventListener('scroll', closeOrderTypeSwitcher, true);

    document.addEventListener('DOMContentLoaded', function () {
        const filterCustomer = document.getElementById('filter_customer_id');
        if (typeof TomSelect !== 'undefined' && filterCustomer && !filterCustomer.tomselect) {
            new TomSelect(filterCustomer, {
                allowEmptyOption: true,
                placeholder: '-- Tất cả khách hàng --',
                maxOptions: 500,
            });
        }
    });
</script>

@if(!empty($canCompleteOrders))
{{-- Modal Hoàn thành trọn vẹn đơn hàng từ ngày chọn trở xuống --}}
<div id="bulkCompleteOrdersModal" class="fixed inset-0 bg-black/60 items-center justify-center p-4" style="display: none; z-index: 9999999;">
    <div class="bg-white rounded-2xl w-full max-w-lg shadow-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-neutral-200 flex items-center justify-between bg-neutral-50">
            <div class="flex items-center gap-2">
                <iconify-icon icon="lucide:check-check" class="text-xl text-teal-600"></iconify-icon>
                <h5 class="font-bold text-base text-neutral-800 m-0">Hoàn thành đơn từ ngày trở xuống</h5>
            </div>
            <button type="button" onclick="closeBulkCompleteModal()" class="text-neutral-400 hover:text-neutral-700 text-2xl leading-none">&times;</button>
        </div>
        <form method="POST" action="{{ route('orders.bulk-complete') }}" onsubmit="return startBulkCompleteBatches(event)" class="p-5 space-y-4">
            @csrf
            <div class="text-xs text-neutral-600 bg-teal-50/70 border border-teal-200 rounded-xl p-3 space-y-1">
                <div class="font-bold text-teal-900">Mỗi đơn hợp lệ (trừ Nháp &amp; Đã hủy) sẽ tự động hoàn tất đủ hết:</div>
                <ul class="list-disc list-inside space-y-0.5 text-teal-800 mb-0">
                    <li>Tự duyệt Kế toán + Kỹ thuật (nếu còn thiếu)</li>
                    <li>Điền đủ các công đoạn còn thiếu (Ép, CNC, Dán cạnh, Làm đẹp, QC)</li>
                    <li>Tự tạo kiện đóng gói full 100% tấm &amp; hoàn tất kiện</li>
                    <li>Tự xác nhận Xuất xưởng &amp; Giao hàng → chuyển <strong>Hoàn thành</strong> (giữ nguyên công nợ)</li>
                </ul>
            </div>

            <div>
                <label class="text-xs font-semibold text-neutral-700 block mb-1.5">Hoàn thành các đơn có ngày chốt từ ngày này trở xuống *</label>
                <input type="date" name="cutoff_date" id="bulkCompleteCutoffDate"
                    value="{{ now()->subDay()->toDateString() }}"
                    onchange="previewBulkCompleteCount()"
                    required
                    class="form-control rounded-xl text-sm">
            </div>

            <div id="bulkCompletePreviewBox" class="p-3 rounded-xl bg-neutral-50 border border-neutral-200 text-xs text-neutral-700 flex items-center justify-between">
                <span>Số đơn chưa hoàn thành sẽ xử lý:</span>
                <strong id="bulkCompletePreviewCount" class="text-base text-teal-700">Đang kiểm tra...</strong>
            </div>

            {{-- Thanh tiến độ xử lý từng lô 50 đơn (tránh timeout khi >1000 đơn) --}}
            <div id="bulkCompleteProgressWrap" class="hidden space-y-2 p-3 rounded-xl bg-teal-50 border border-teal-200">
                <div class="flex items-center justify-between text-xs font-semibold text-teal-900">
                    <span id="bulkCompleteProgressText">Đang xử lý...</span>
                    <span id="bulkCompleteProgressPercent">0%</span>
                </div>
                <div class="w-full bg-teal-100 rounded-full h-2.5 overflow-hidden">
                    <div id="bulkCompleteProgressBar" class="bg-teal-600 h-2.5 transition-all duration-200" style="width: 0%;"></div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2 border-t border-neutral-100">
                <button type="button" id="bulkCompleteCancelBtn" onclick="closeBulkCompleteModal()" class="btn btn-neutral px-4 py-2 text-xs rounded-xl">Hủy</button>
                <button type="submit" id="bulkCompleteSubmitBtn" class="btn bg-teal-600 hover:bg-teal-700 text-white px-5 py-2 text-xs rounded-xl font-semibold">
                    Xác nhận hoàn thành trọn vẹn
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    let _bulkCompleteLastCount = 0;
    let _bulkCompleteRunning = false;

    function openBulkCompleteModal() {
        const modal = document.getElementById('bulkCompleteOrdersModal');
        if (modal) modal.style.display = 'flex';
        previewBulkCompleteCount();
    }

    function closeBulkCompleteModal() {
        if (_bulkCompleteRunning) return;
        const modal = document.getElementById('bulkCompleteOrdersModal');
        if (modal) modal.style.display = 'none';
    }

    async function previewBulkCompleteCount() {
        const dateEl = document.getElementById('bulkCompleteCutoffDate');
        const countEl = document.getElementById('bulkCompletePreviewCount');
        if (!dateEl || !countEl || !dateEl.value) return;

        countEl.textContent = 'Đang kiểm tra...';
        try {
            const url = `{{ route('orders.bulk-complete.preview') }}?cutoff_date=${encodeURIComponent(dateEl.value)}`;
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            const data = await res.json();
            if (res.ok && data.success) {
                _bulkCompleteLastCount = Number(data.count || 0);
                countEl.textContent = `${_bulkCompleteLastCount.toLocaleString('vi-VN')} đơn`;
            } else {
                countEl.textContent = 'Không kiểm tra được';
            }
        } catch (e) {
            countEl.textContent = 'Lỗi kết nối';
        }
    }

    async function startBulkCompleteBatches(e) {
        e.preventDefault();
        if (_bulkCompleteRunning) return false;

        const dateEl = document.getElementById('bulkCompleteCutoffDate');
        const dateVal = dateEl?.value || '';
        if (!dateVal) return false;
        if (_bulkCompleteLastCount === 0) {
            alert('Không có đơn hàng nào chưa hoàn thành từ ngày ' + dateVal + ' trở xuống.');
            return false;
        }
        if (!confirm(`Xác nhận hoàn thành trọn vẹn ${_bulkCompleteLastCount.toLocaleString('vi-VN')} đơn từ ngày ${dateVal} trở xuống?`)) {
            return false;
        }

        _bulkCompleteRunning = true;
        const btn = document.getElementById('bulkCompleteSubmitBtn');
        const cancelBtn = document.getElementById('bulkCompleteCancelBtn');
        const progWrap = document.getElementById('bulkCompleteProgressWrap');
        const progText = document.getElementById('bulkCompleteProgressText');
        const progPct = document.getElementById('bulkCompleteProgressPercent');
        const progBar = document.getElementById('bulkCompleteProgressBar');

        if (btn) { btn.disabled = true; btn.textContent = 'Đang xử lý...'; }
        if (cancelBtn) cancelBtn.disabled = true;
        if (dateEl) dateEl.readOnly = true;
        if (progWrap) progWrap.classList.remove('hidden');

        const totalInitial = Math.max(1, _bulkCompleteLastCount);
        let doneTotal = 0;
        let pkgsCreated = 0;

        try {
            while (true) {
                const res = await fetch(`{{ route('orders.bulk-complete') }}`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ cutoff_date: dateVal, limit: 50 }),
                });

                const data = await res.json();
                if (!res.ok || !data.success) {
                    throw new Error(data.message || 'Lỗi khi xử lý lô đơn hàng.');
                }

                const batchProcessed = Number(data.processed || 0);
                const remaining = Number(data.remaining || 0);
                doneTotal += batchProcessed;
                pkgsCreated += Number(data.stats?.created_packages || 0);

                const pct = remaining === 0 ? 100 : Math.min(99, Math.round((doneTotal / totalInitial) * 100));
                if (progBar) progBar.style.width = pct + '%';
                if (progPct) progPct.textContent = pct + '%';
                if (progText) progText.textContent = `Đã hoàn thành ${doneTotal.toLocaleString('vi-VN')} đơn (còn ${remaining.toLocaleString('vi-VN')})...`;

                if (batchProcessed === 0 || remaining === 0) {
                    break;
                }
            }

            alert(`Đã hoàn thành trọn vẹn ${doneTotal.toLocaleString('vi-VN')} đơn (tạo mới ${pkgsCreated.toLocaleString('vi-VN')} kiện)!`);
            window.location.reload();
        } catch (err) {
            alert((err.message || 'Lỗi khi xử lý.') + ` Đã xử lý được ${doneTotal} đơn trước khi dừng, anh có thể bấm chạy tiếp phần còn lại.`);
            window.location.reload();
        } finally {
            _bulkCompleteRunning = false;
        }
        return false;
    }
</script>
@endif
<script>
    let selectedIdxPriorityOrderId = null;
    const orderIdxPriorityUrlTemplate = @json(route('orders.sequence.prioritize', ['order' => '__ORDER_ID__']));
    const orderIdxPriorityCsrf = @json(csrf_token());

    async function prioritizeOrderOnIndex(orderId, payload, triggerBtn) {
        const origHtml = triggerBtn ? triggerBtn.innerHTML : null;
        if (triggerBtn) {
            triggerBtn.disabled = true;
            triggerBtn.classList.add('opacity-60', 'cursor-not-allowed');
        }

        try {
            const url = orderIdxPriorityUrlTemplate.replace('__ORDER_ID__', String(orderId));
            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': orderIdxPriorityCsrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(payload),
            });

            const data = await res.json();
            if (!res.ok || !data.success) {
                alert(data.message || 'Không thể cập nhật ưu tiên đơn hàng.');
                return;
            }

            window.location.reload();
        } catch (err) {
            alert('Lỗi kết nối máy chủ.');
        } finally {
            if (triggerBtn) {
                triggerBtn.disabled = false;
                triggerBtn.classList.remove('opacity-60', 'cursor-not-allowed');
                if (origHtml !== null) {
                    triggerBtn.innerHTML = origHtml;
                }
            }
        }
    }

    function openOrderIndexPriorityModal(orderId, orderCode, hasPriority) {
        selectedIdxPriorityOrderId = orderId;
        const codeEl = document.getElementById('orderIdxPriorityCode');
        if (codeEl) codeEl.textContent = orderCode || '';
        const posEl = document.getElementById('orderIdxPriorityPosInput');
        if (posEl) posEl.value = 1;
        const clearBtn = document.getElementById('orderIdxClearPriorityBtn');
        if (clearBtn) {
            clearBtn.classList.toggle('hidden', !hasPriority);
        }
        document.getElementById('orderIndexPriorityModal')?.classList.remove('hidden');
    }

    function closeOrderIndexPriorityModal() {
        document.getElementById('orderIndexPriorityModal')?.classList.add('hidden');
        selectedIdxPriorityOrderId = null;
    }

    function submitOrderIndexPriorityAction(action) {
        if (!selectedIdxPriorityOrderId) return;
        const payload = { action };
        if (action === 'position') {
            const pos = parseInt(document.getElementById('orderIdxPriorityPosInput')?.value, 10);
            if (!pos || pos < 1) {
                alert('Vui lòng nhập vị trí hợp lệ (>= 1).');
                return;
            }
            payload.position = pos;
        }
        prioritizeOrderOnIndex(selectedIdxPriorityOrderId, payload, null);
    }
</script>
@endpush
