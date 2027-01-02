@extends('layout.layout')
@php
    $title    = 'Khách hàng';
    $subTitle = 'Danh sách khách hàng';
@endphp

@section('content')

<style>
    .stats-custom-grid {
        display: grid;
        grid-template-columns: repeat(1, minmax(0, 1fr));
        gap: 16px;
    }
    @media (min-width: 768px) {
        .stats-custom-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }
    @media (min-width: 1280px) {
        .stats-custom-grid {
            grid-template-columns: repeat(6, minmax(0, 1fr));
        }
    }
</style>

<div class="grid grid-cols-12 gap-y-6">
    <div class="col-span-12">
        {{-- Statistics Grid --}}
        <div class="stats-custom-grid">
            <!-- Card 1: Tổng khách hàng -->
            <div class="bg-white border border-neutral-200 rounded-2xl p-4 shadow-sm flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-primary-50 flex items-center justify-center text-primary-600 text-xl flex-shrink-0">
                    <iconify-icon icon="lucide:users"></iconify-icon>
                </div>
                <div>
                    <div class="text-xs text-neutral-500 font-medium mb-0.5">Tổng khách hàng</div>
                    <div class="text-lg font-bold text-neutral-800">{{ $totalCustomersCount }} KH</div>
                </div>
            </div>
            <!-- Card 2: Khách hàng mới -->
            <div class="bg-white border border-neutral-200 rounded-2xl p-4 shadow-sm flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-blue-50 flex items-center justify-center text-blue-600 text-xl flex-shrink-0">
                    <iconify-icon icon="lucide:user-plus"></iconify-icon>
                </div>
                <div>
                    <div class="text-xs text-neutral-500 font-medium mb-0.5">
                        Khách hàng mới
                        <span style="font-size: 9px;" class="font-normal text-neutral-400 capitalize">({{ $dateLabel }})</span>
                    </div>
                    <div class="text-lg font-bold text-neutral-800">{{ $newCustomersCount }} KH</div>
                </div>
            </div>
            <!-- Card 3: Tổng doanh thu -->
            <div class="bg-white border border-neutral-200 rounded-2xl p-4 shadow-sm flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-indigo-50 flex items-center justify-center text-indigo-600 text-xl flex-shrink-0">
                    <iconify-icon icon="lucide:trending-up"></iconify-icon>
                </div>
                <div class="min-w-0">
                    <div class="text-xs text-neutral-500 font-medium mb-0.5 truncate">
                        Tổng doanh thu
                        <span style="font-size: 9px;" class="font-normal text-neutral-400 capitalize">({{ $dateLabel }})</span>
                    </div>
                    <div class="text-lg font-bold text-indigo-700 truncate">{{ number_format($totalPeriodRevenueSum ?? 0, 0, ',', '.') }}₫</div>
                </div>
            </div>
            <!-- Card 4: Đã thanh toán -->
            <div class="bg-white border border-neutral-200 rounded-2xl p-4 shadow-sm flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-success-50 flex items-center justify-center text-success-600 text-xl flex-shrink-0">
                    <iconify-icon icon="lucide:check-circle"></iconify-icon>
                </div>
                <div class="min-w-0">
                    <div class="text-xs text-neutral-500 font-medium mb-0.5 truncate">
                        Đã thanh toán
                        <span style="font-size: 9px;" class="font-normal text-neutral-400 capitalize">({{ $dateLabel }})</span>
                    </div>
                    <div class="text-lg font-bold text-neutral-800 truncate">{{ number_format($totalPeriodPaidSum, 0, ',', '.') }}₫</div>
                </div>
            </div>
            <!-- Card 5: Tiền trước chiết khấu (Tổng công nợ chưa trừ CK tháng) -->
            <div class="bg-white border border-neutral-200 rounded-2xl p-4 shadow-sm flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-amber-50 flex items-center justify-center text-amber-600 text-xl flex-shrink-0">
                    <iconify-icon icon="lucide:percent"></iconify-icon>
                </div>
                <div class="min-w-0">
                    <div class="text-xs text-neutral-500 font-medium mb-0.5 truncate" title="Tổng công nợ trước khi trừ chiết khấu tháng {{ $preDiscountMonthLabel ?? $discountMonthLabel }}">
                        Tiền trước chiết khấu
                        <span style="font-size: 9px;" class="font-normal text-primary-600">(T{{ $preDiscountMonthLabel ?? $discountMonthLabel }})</span>
                    </div>
                    <div class="text-lg font-bold text-amber-700 truncate">{{ number_format($totalPreDiscountDebtSum ?? 0, 0, ',', '.') }}₫</div>
                    @if(($totalDiscountDeductedSum ?? 0) > 0)
                        <div class="text-[10px] text-neutral-500 truncate">CK T{{ $preDiscountMonthLabel ?? $discountMonthLabel }}: -{{ number_format($totalDiscountDeductedSum, 0, ',', '.') }}₫</div>
                    @endif
                </div>
            </div>
            <!-- Card 6: Tổng công nợ -->
            <div class="bg-white border border-neutral-200 rounded-2xl p-4 shadow-sm flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-danger-50 flex items-center justify-center text-danger-600 text-xl flex-shrink-0">
                    <iconify-icon icon="lucide:alert-circle"></iconify-icon>
                </div>
                <div class="min-w-0">
                    <div class="text-xs text-neutral-500 font-medium mb-0.5">
                        Tổng công nợ
                        @if(!empty($debtAsOfDateLabel))
                            <span style="font-size: 9px;" class="font-normal text-primary-600">(Đến {{ $debtAsOfDateLabel }})</span>
                        @endif
                    </div>
                    <div class="text-lg font-bold text-neutral-800 truncate">{{ number_format($totalDebtSum, 0, ',', '.') }}₫</div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-span-12">
        <div class="card h-full rounded-xl border-0 overflow-hidden">
            {{-- Header --}}
            <div class="card-header border-b border-neutral-200 bg-white py-4 px-6 flex flex-col gap-3">
                {{-- Tầng 1: Tìm kiếm & Nút hành động chính --}}
                <div class="flex items-center justify-between flex-wrap gap-3">
                    <div class="flex items-center flex-wrap gap-2">
                        {{-- Search (Bên trái ngoài cùng) --}}
                        <form method="GET" action="{{ route('customers.index') }}" class="navbar-search">
                            @foreach(\App\Support\ExcelFilterHelper::flattenQueryParams(request()->except(['search', 'page'])) as $qp)
                                <input type="hidden" name="{{ $qp['name'] }}" value="{{ $qp['value'] }}">
                            @endforeach
                            <div class="relative">
                                <iconify-icon icon="solar:magnifer-linear" class="absolute left-3 top-1/2 -translate-y-1/2 text-neutral-400 text-base"></iconify-icon>
                                <input type="text" name="search" class="form-control form-control-sm border-neutral-200 rounded-lg pl-9 pr-3 w-60 md:w-72" placeholder="Tìm kiếm tên, SĐT, mã..." value="{{ $search }}">
                            </div>
                        </form>

                        <button type="button" onclick="openModal('filter-modal')"
                            class="btn bg-light-600 text-xs btn-sm px-3 py-2 rounded-lg flex items-center gap-2 font-medium text-neutral-700 hover:bg-neutral-200 transition">
                            <iconify-icon icon="solar:filter-outline" class="text-base"></iconify-icon>
                            Lọc nâng cao
                        </button>
                        @if(request()->filled('filter_customer_code') || request()->filled('filter_name') || request()->filled('filter_phone') || request()->filled('filter_is_retail') || request()->filled('filter_start_date') || request()->filled('filter_end_date') || request()->filled('start_date') || request()->filled('end_date') || (request('date_preset') && request('date_preset') !== 'all') || request()->filled('filter_customer_id') || request()->filled('filter_debt_level') || request()->filled('filter_market_group_id') || request()->filled('discount_month') || request()->filled('filter_discount_status') || request()->filled('filter_no_order_period') || request()->filled('sort') || ($dateMode !== 'all' && request()->filled('date_mode')) || !empty(\App\Support\ExcelFilterHelper::parseFilters(request())) || request()->filled('excel_sort_col'))
                        <a href="{{ route('customers.index') }}" class="btn text-xs btn-sm px-3 py-2 rounded-lg flex items-center gap-1 text-danger-600 bg-danger-50 hover:bg-danger-100 transition">
                            <iconify-icon icon="solar:close-circle-outline" class="text-base"></iconify-icon>
                            Xóa lọc
                        </a>
                        @endif
                    </div>

                    <div class="flex items-center gap-2 flex-wrap">
                        <div class="relative inline-block text-left" id="customer-utilities-wrapper">
                            <button type="button" id="customer-utilities-btn" onclick="toggleCustomerUtilitiesMenu(event)"
                                class="btn border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-800 hover:bg-neutral-50 dark:hover:bg-neutral-700 text-neutral-700 dark:text-neutral-200 text-xs btn-sm px-3 py-2 rounded-lg flex items-center gap-1.5 shadow-2xs font-semibold transition cursor-pointer"
                                aria-haspopup="true" aria-expanded="false" title="Tiện ích khách hàng & công nợ">
                                <iconify-icon icon="solar:widget-4-bold-duotone" class="text-base text-primary-600"></iconify-icon>
                                <span>Tiện ích</span>
                                <iconify-icon icon="lucide:chevron-down" class="text-xs text-neutral-400 transition-transform duration-150" id="customer-utilities-chevron"></iconify-icon>
                            </button>

                            <div id="customer-utilities-menu"
                                class="hidden absolute right-0 mt-1.5 w-64 bg-white dark:bg-neutral-800 border border-neutral-200 dark:border-neutral-700 rounded-xl shadow-xl py-1.5 text-left"
                                style="z-index: 9999;">
                                <div class="px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-neutral-400">Xuất Excel</div>
                                <a href="{{ route('customers.export', request()->query()) }}"
                                    onclick="closeCustomerUtilitiesMenu()"
                                    class="w-full px-3 py-2 text-xs text-neutral-700 dark:text-neutral-200 hover:bg-emerald-50 dark:hover:bg-neutral-700/70 flex items-center gap-2.5 transition">
                                    <span class="w-7 h-7 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                                        <iconify-icon icon="solar:file-spreadsheet-bold" class="text-base"></iconify-icon>
                                    </span>
                                    <div class="min-w-0">
                                        <div class="font-semibold text-neutral-800 dark:text-neutral-100">Xuất Excel</div>
                                        <div class="text-[11px] text-neutral-500 truncate">Danh sách KH &amp; công nợ</div>
                                    </div>
                                </a>
                                <button type="button" onclick="closeCustomerUtilitiesMenu(); openModal('export-bulk-ledgers-modal')"
                                    class="w-full px-3 py-2 text-xs text-neutral-700 dark:text-neutral-200 hover:bg-blue-50 dark:hover:bg-neutral-700/70 flex items-center gap-2.5 transition text-left">
                                    <span class="w-7 h-7 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                                        <iconify-icon icon="solar:documents-bold" class="text-base"></iconify-icon>
                                    </span>
                                    <div class="min-w-0">
                                        <div class="font-semibold text-neutral-800 dark:text-neutral-100">Excel CT Công nợ</div>
                                        <div class="text-[11px] text-neutral-500 truncate">Gộp sổ chi tiết KH vào 1 file</div>
                                    </div>
                                </button>

                                @if(auth()->user()->can('add customer') || auth()->user()->can('edit customer') || auth()->user()->hasRole('Admin'))
                                <div class="my-1 border-t border-neutral-100 dark:border-neutral-700"></div>
                                <div class="px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-neutral-400">Công cụ dữ liệu</div>
                                <button type="button" onclick="closeCustomerUtilitiesMenu(); openModal('import-customer-debt-modal')"
                                    class="w-full px-3 py-2 text-xs text-neutral-700 dark:text-neutral-200 hover:bg-indigo-50 dark:hover:bg-neutral-700/70 flex items-center gap-2.5 transition text-left">
                                    <span class="w-7 h-7 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                                        <iconify-icon icon="solar:upload-minimalistic-bold" class="text-base"></iconify-icon>
                                    </span>
                                    <div class="min-w-0">
                                        <div class="font-semibold text-neutral-800 dark:text-neutral-100">Import Công nợ chốt</div>
                                        <div class="text-[11px] text-neutral-500 truncate">Đối soát công nợ chốt ngày</div>
                                    </div>
                                </button>
                                @endif

                                @if(auth()->user()->can('edit customer') || auth()->user()->hasRole('Admin'))
                                <button type="button" onclick="closeCustomerUtilitiesMenu(); openSyncMonthlyDiscountModal()"
                                    class="w-full px-3 py-2 text-xs text-neutral-700 dark:text-neutral-200 hover:bg-purple-50 dark:hover:bg-neutral-700/70 flex items-center gap-2.5 transition text-left">
                                    <span class="w-7 h-7 rounded-lg bg-purple-50 text-purple-600 flex items-center justify-center shrink-0">
                                        <iconify-icon icon="lucide:sparkles" class="text-base"></iconify-icon>
                                    </span>
                                    <div class="min-w-0">
                                        <div class="font-semibold text-neutral-800 dark:text-neutral-100">Đồng bộ CK tháng</div>
                                        <div class="text-[11px] text-neutral-500 truncate">Quét chính sách KH sang CK tháng</div>
                                    </div>
                                </button>
                                @endif
                            </div>
                        </div>
                        <x-table-column-toggle table-id="customersTable" />
                        @can('add customer')
                        <button type="button" onclick="openCreateCustomerModal()"
                            class="btn btn-primary text-xs btn-sm px-3 py-2 rounded-lg flex items-center gap-2 transition shadow-sm font-semibold">
                            <iconify-icon icon="ic:baseline-plus" class="text-base"></iconify-icon>
                            Thêm khách hàng
                        </button>
                        @endcan
                    </div>
                </div>

                {{-- Tầng 2: Bộ lọc thời gian & Hiển thị --}}
                <div class="flex items-center justify-between flex-wrap gap-2">
                    <div class="flex items-center flex-wrap gap-2">
                        {{-- Bộ lọc ngày tháng chung --}}
                        <x-date-filter :action="route('customers.index')" />
                    </div>

                    {{-- Per page --}}
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-medium text-secondary-light mb-0">Hiển thị</span>
                        <form method="GET" action="{{ route('customers.index') }}" id="perPageForm">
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

            {{-- Flash messages --}}
            @if(session('success'))
            <div class="alert alert-success bg-success-50 text-success-600 border border-success-200 rounded-lg p-4 mx-6 mt-4">
                {{ session('success') }}
            </div>
            @endif
            @if(session('warning'))
            <div class="alert alert-warning bg-amber-50 text-amber-800 border border-amber-200 rounded-lg p-4 mx-6 mt-4 text-xs font-medium">
                {{ session('warning') }}
            </div>
            @endif
            @if(session('error'))
            <div class="alert alert-danger bg-danger-50 text-danger-600 border border-danger-200 rounded-lg p-4 mx-6 mt-4">
                {{ session('error') }}
            </div>
            @endif

            {{-- Table --}}
            <div class="p-1">
                <div class="table-responsive scroll-sm">
                    <table class="table bordered-table sm-table mb-0" id="customersTable" data-excel-server-url="{{ route('customers.excel-values') }}">
                        <thead>
                            <tr>
                                <th scope="col">STT</th>
                                <th scope="col" data-excel-col="customer_code" data-column-key="Mã khách hàng" title="Mã khách hàng">Mã KH</th>
                                <th scope="col" data-excel-col="name" data-column-key="Tên khách hàng" title="Tên khách hàng">Tên</th>
                                <th scope="col" data-excel-col="phone" data-column-key="Số điện thoại" title="Số điện thoại">SĐT</th>
                                <th scope="col" data-excel-col="address" data-column-key="Địa chỉ" title="Địa chỉ">Địa chỉ</th>
                                <th scope="col" data-excel-col="policy" data-column-key="Chính sách KH" title="Chính sách khách hàng">Chính sách</th>
                                <th scope="col" class="text-center whitespace-nowrap" data-excel-col="is_retail" data-column-key="Khách lẻ" title="Khách lẻ / Đại lý">Khách lẻ</th>
                                <th scope="col" class="text-center whitespace-nowrap" data-excel-col="is_special" data-column-key="Khách đặc biệt" title="Khách đặc biệt">Đặc biệt</th>
                                <th scope="col" data-excel-col="market_groups" data-column-key="Nhóm thị trường" title="Nhóm thị trường">Nhóm TT</th>
                                <th scope="col" class="text-right whitespace-nowrap" data-excel-col="total_revenue" data-column-key="Doanh thu" data-excel-title="Doanh thu" title="Tổng doanh thu đơn hàng ({{ $dateLabel }})">
                                    Doanh thu
                                    <div style="font-size: 10px;" class="font-normal text-neutral-400 capitalize">({{ $dateLabel }})</div>
                                </th>
                                <th scope="col" class="text-right whitespace-nowrap" data-excel-col="acrylic_revenue" data-column-key="Doanh thu Acrylic" data-excel-title="DT Acrylic" title="Doanh thu Acrylic tháng {{ $discountMonthLabel }}">
                                    DT Acrylic
                                    <div style="font-size: 10px;" class="font-normal text-neutral-400">(T{{ $discountMonthLabel }})</div>
                                </th>
                                <th scope="col" class="text-right whitespace-nowrap" data-excel-col="monthly_discount" data-column-key="Chiết khấu tháng" data-excel-title="CK tháng" title="Chiết khấu tháng {{ $discountMonthLabel }}">
                                    CK tháng
                                    <div style="font-size: 10px;" class="font-normal text-neutral-400">(T{{ $discountMonthLabel }})</div>
                                </th>
                                <th scope="col" class="text-right" data-excel-col="paid_amount" data-column-key="Đã thanh toán" data-excel-title="Tiền về" title="Đã thanh toán ({{ $dateLabel }})">
                                    Tiền về
                                    <div style="font-size: 10px;" class="font-normal text-neutral-400 capitalize">({{ $dateLabel }})</div>
                                </th>
                                <th scope="col" class="text-right" data-excel-col="debt" data-column-key="Công nợ" data-excel-title="Công nợ" title="Công nợ">
                                    Công nợ
                                    @if(!empty($debtAsOfDateLabel))
                                        <div style="font-size: 10px;" class="font-normal text-primary-600">(Đến {{ $debtAsOfDateLabel }})</div>
                                    @endif
                                </th>
                                <th scope="col" class="text-center whitespace-nowrap" data-excel-col="no_order_days" data-column-key="Chưa phát sinh đơn" data-excel-title="Chưa đặt" title="Số ngày chưa phát sinh đơn">
                                    <button type="button" onclick="toggleNoOrderSort()"
                                        class="inline-flex items-center gap-1 font-semibold hover:text-primary-600 transition cursor-pointer bg-transparent border-0 p-0"
                                        title="Bấm để sắp xếp theo số ngày chưa phát sinh đơn">
                                        <span>Chưa đặt</span>
                                        @if(($sortBy ?? '') === 'no_order_desc')
                                            <iconify-icon icon="lucide:arrow-down-wide-narrow" class="text-xs text-primary-600"></iconify-icon>
                                        @elseif(($sortBy ?? '') === 'no_order_asc')
                                            <iconify-icon icon="lucide:arrow-up-narrow-wide" class="text-xs text-primary-600"></iconify-icon>
                                        @else
                                            <iconify-icon icon="lucide:arrow-up-down" class="text-xs text-neutral-400"></iconify-icon>
                                        @endif
                                    </button>
                                    @if(!empty($noOrderLabel))
                                        <div style="font-size: 10px;" class="font-normal text-orange-600">({{ $noOrderLabel }})</div>
                                    @endif
                                </th>
                                <th scope="col" class="text-center" data-column-key="Hành động" title="Thao tác">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($customers as $index => $c)
                            @php $stt = $customers->firstItem() + $loop->index; @endphp
                            <tr>
                                <td>{{ $stt }}</td>
                                <td>
                                    <a href="{{ route('customers.show', $c->id) }}" class="font-semibold text-primary-600 hover:underline">{{ $c->customer_code ?? '—' }}</a>
                                </td>
                                <td>
                                    <a href="{{ route('customers.show', $c->id) }}" class="font-bold text-neutral-800 hover:text-primary-600 transition-colors">{{ $c->name }}</a>
                                    <div class="flex items-center gap-1.5 mt-1 flex-wrap">
                                        @if($c->is_retail)
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200" id="cust-retail-badge-{{ $c->id }}">
                                                Khách lẻ
                                            </span>
                                        @endif
                                        @if($c->is_special)
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-purple-50 text-purple-700 border border-purple-200" id="cust-special-badge-{{ $c->id }}">
                                                Đặc biệt
                                            </span>
                                        @endif
                                        @if($c->status)
                                            @php
                                                $statusColor = match($c->status) {
                                                    'Đang đặt hàng' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                                    'Không đặt GERVIN' => 'bg-rose-50 text-rose-700 border-rose-200',
                                                    'Khách hàng mới tiềm năng' => 'bg-blue-50 text-blue-700 border-blue-200',
                                                    'Tạm dừng hợp tác' => 'bg-amber-50 text-amber-700 border-amber-200',
                                                    default => 'bg-neutral-100 text-neutral-600 border-neutral-200'
                                                };
                                            @endphp
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold border {{ $statusColor }}">
                                                {{ $c->status }}
                                            </span>
                                        @endif
                                        @if($c->partner_competitors)
                                            <span class="text-[10px] text-neutral-500 bg-neutral-100 px-1.5 py-0.5 rounded" title="Đối tác: {{ $c->partner_competitors }}">
                                                <iconify-icon icon="lucide:handshake" class="inline text-xs mr-0.5"></iconify-icon>{{ Str::limit($c->partner_competitors, 20) }}
                                            </span>
                                        @endif
                                        @if(!empty($c->photos) && is_array($c->photos) && count($c->photos) > 0)
                                            <button type="button" onclick="previewCustomerPhotos({{ json_encode($c->photos) }}, '{{ addslashes($c->name) }}')" class="inline-flex items-center gap-1 text-[10px] bg-purple-50 text-purple-700 border border-purple-200 px-1.5 py-0.5 rounded font-semibold hover:bg-purple-100" title="{{ count($c->photos) }} ảnh chụp có timestamp">
                                                <iconify-icon icon="solar:camera-bold" class="text-xs"></iconify-icon> {{ count($c->photos) }} ảnh
                                            </button>
                                        @endif
                                    </div>
                                </td>
                                <td>{{ $c->phone ?: '—' }}</td>
                                <td>
                                    @php
                                        $fullAddress = implode(', ', array_filter([$c->address, $c->ward, $c->province]));
                                    @endphp
                                    <div class="flex items-start gap-1">
                                        <div class="max-w-[200px] truncate text-neutral-700" title="{{ $fullAddress ?: ($c->address ?: '—') }}">
                                            {{ $fullAddress ?: ($c->address ?: '—') }}
                                        </div>
                                        @if($c->latitude && $c->longitude)
                                            <a href="https://www.google.com/maps?q={{ $c->latitude }},{{ $c->longitude }}" target="_blank" class="text-primary-600 hover:text-primary-800 shrink-0" title="Mở bản đồ toạ độ: {{ $c->latitude }}, {{ $c->longitude }}">
                                                <iconify-icon icon="solar:map-point-bold" class="text-sm text-red-500"></iconify-icon>
                                            </a>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <div class="max-w-[200px] truncate text-neutral-600" title="{{ $c->policy }}">{{ $c->policy ?: '—' }}</div>
                                </td>
                                <td class="text-center">
                                    <label class="inline-flex items-center gap-1.5 cursor-pointer select-none" title="{{ $c->is_retail ? 'Bấm để đổi thành Khách đại lý' : 'Bấm để đổi thành Khách lẻ (Thu theo đơn)' }}">
                                        <input type="checkbox"
                                               class="rounded text-amber-600 focus:ring-amber-500 border-neutral-300 w-4 h-4 cursor-pointer"
                                               {{ $c->is_retail ? 'checked' : '' }}
                                               onchange="toggleCustomerRetail(this, {{ $c->id }})">
                                        <span class="text-[11px] font-semibold retail-label-{{ $c->id }} {{ $c->is_retail ? 'text-amber-700 font-bold' : 'text-neutral-400' }}">
                                            {{ $c->is_retail ? 'Khách lẻ' : 'Đại lý' }}
                                        </span>
                                    </label>
                                </td>
                                <td class="text-center">
                                    <label class="inline-flex items-center gap-1.5 cursor-pointer select-none" title="{{ $c->is_special ? 'Bấm để bỏ đánh dấu Khách đặc biệt' : 'Bấm để đánh dấu Khách đặc biệt (tách riêng khi tính doanh số LIC)' }}">
                                        <input type="checkbox"
                                               class="rounded text-purple-600 focus:ring-purple-500 border-neutral-300 w-4 h-4 cursor-pointer"
                                               {{ $c->is_special ? 'checked' : '' }}
                                               onchange="toggleCustomerSpecial(this, {{ $c->id }})">
                                        <span class="text-[11px] font-semibold special-label-{{ $c->id }} {{ $c->is_special ? 'text-purple-700 font-bold' : 'text-neutral-400' }}">
                                            {{ $c->is_special ? 'Đặc biệt' : 'Thường' }}
                                        </span>
                                    </label>
                                </td>
                                <td>
                                    @php $custGroups = $c->effective_market_groups; @endphp
                                    @if($custGroups->isNotEmpty())
                                        <div class="flex flex-wrap gap-1">
                                            @foreach($custGroups as $cg)
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-semibold bg-primary-50 text-primary-700 border border-primary-200">
                                                    <iconify-icon icon="solar:users-group-two-rounded-bold" class="mr-1 text-xs"></iconify-icon>
                                                    {{ $cg->name }}
                                                </span>
                                            @endforeach
                                        </div>
                                    @else
                                        <span class="text-xs text-neutral-400 italic">Chưa phân nhóm</span>
                                    @endif
                                </td>
                                <td class="text-right whitespace-nowrap">
                                    <a href="{{ route('customers.show', array_filter(['customer' => $c->id, 'tab' => 'orders', 'date_preset' => request('date_preset', $dateMode), 'start_date' => $startDate, 'end_date' => $endDate], fn($v) => $v !== null && $v !== '')) }}"
                                       class="block hover:opacity-80 transition-opacity"
                                       title="Xem chi tiết đơn hàng & doanh thu ({{ $dateLabel }})">
                                        <span class="text-sm font-bold {{ ($c->period_revenue ?? 0) > 0 ? 'text-indigo-600' : 'text-neutral-400' }}">
                                            {{ number_format($c->period_revenue ?? 0, 0, ',', '.') }} đ
                                        </span>
                                        @if(($c->period_orders_count ?? 0) > 0)
                                            <div class="text-[10px] text-neutral-500 font-medium">{{ $c->period_orders_count }} đơn</div>
                                        @endif
                                    </a>
                                </td>
                                <td class="text-right whitespace-nowrap">
                                    <a href="{{ route('customers.show', ['customer' => $c->id, 'tab' => 'discount', 'discount_month' => $discountMonth]) }}" class="block hover:opacity-80 transition-opacity" title="Xem chi tiết doanh số Acrylic tháng {{ $discountMonthLabel }}">
                                        <span class="text-sm font-bold {{ ($c->monthly_acrylic_revenue ?? 0) > 0 ? 'text-primary-600' : 'text-neutral-400' }}">
                                            {{ number_format($c->monthly_acrylic_revenue ?? 0, 0, ',', '.') }} đ
                                        </span>
                                        @if(($c->monthly_acrylic_count ?? 0) > 0)
                                            <div class="text-[10px] text-neutral-500 font-medium">{{ $c->monthly_acrylic_count }} đơn Acrylic</div>
                                        @endif
                                    </a>
                                </td>
                                <td class="text-right whitespace-nowrap">
                                    @if($c->monthly_discount_has_policy && $c->monthly_discount_is_active)
                                        @if(($c->monthly_discount_amount ?? 0) > 0)
                                            <a href="{{ route('customers.show', ['customer' => $c->id, 'tab' => 'discount', 'discount_month' => $discountMonth]) }}" class="block hover:opacity-80 transition-opacity">
                                                <span class="text-sm font-bold text-emerald-600">
                                                    {{ number_format($c->monthly_discount_amount, 0, ',', '.') }} đ
                                                </span>
                                            </a>
                                            <div class="mt-0.5 flex items-center justify-end gap-1">
                                                @if($c->monthly_discount_is_applied)
                                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                        Đã chốt ({{ $c->monthly_discount_percent }}%)
                                                    </span>
                                                @else
                                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                                        {{ $c->monthly_discount_percent }}% · Chờ chốt
                                                    </span>
                                                    @can('edit customer')
                                                    <form method="POST" action="{{ route('customers.apply-monthly-discount', $c) }}" class="m-0 inline-block"
                                                        onsubmit="return confirm('Xác nhận chốt chiết khấu tháng {{ $discountMonthLabel }} cho {{ addslashes($c->name) }} (-{{ number_format($c->monthly_discount_amount, 0, ',', '.') }}₫ vào công nợ)?')">
                                                        @csrf
                                                        <input type="hidden" name="month" value="{{ $discountMonth }}">
                                                        <input type="hidden" name="redirect_to" value="index">
                                                        <button type="submit" class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-600 hover:bg-emerald-700 text-white transition cursor-pointer" title="Chốt chiết khấu tháng {{ $discountMonthLabel }} cho khách này">
                                                            Chốt
                                                        </button>
                                                    </form>
                                                    @endcan
                                                @endif
                                            </div>
                                        @else
                                            <a href="{{ route('customers.show', ['customer' => $c->id, 'tab' => 'discount', 'discount_month' => $discountMonth]) }}" class="block hover:opacity-80 transition-opacity">
                                                <span class="text-sm font-semibold text-neutral-400">0 đ</span>
                                                @if(($c->monthly_discount_amount_needed ?? 0) > 0)
                                                    <div class="text-[10px] text-neutral-400" title="Còn thiếu {{ number_format($c->monthly_discount_amount_needed, 0, ',', '.') }}₫ để đạt {{ $c->monthly_discount_next_percent }}%">
                                                        Thiếu {{ number_format($c->monthly_discount_amount_needed, 0, ',', '.') }}đ
                                                    </div>
                                                @endif
                                            </a>
                                        @endif
                                    @elseif($c->monthly_discount_has_policy && !$c->monthly_discount_is_active)
                                        <a href="{{ route('customers.show', ['customer' => $c->id, 'tab' => 'discount', 'discount_month' => $discountMonth]) }}" class="text-xs text-neutral-400 italic hover:underline">Tạm dừng</a>
                                    @else
                                        <a href="{{ route('customers.show', ['customer' => $c->id, 'tab' => 'discount', 'discount_month' => $discountMonth]) }}" class="text-xs text-neutral-400 hover:underline">—</a>
                                    @endif
                                </td>
                                <td class="text-right">
                                    <span class="text-base font-bold text-success-600">
                                        {{ number_format($c->period_paid, 0, ',', '.') }} đ
                                    </span>
                                </td>
                                @php $shownDebt = $c->display_debt ?? $c->total_debt; @endphp
                                <td class="text-right">
                                    <span class="text-base font-bold {{ $shownDebt > 0 ? 'text-danger-600' : 'text-success-600' }}">
                                        {{ number_format($shownDebt, 0, ',', '.') }} đ
                                    </span>
                                </td>
                                <td class="text-center whitespace-nowrap">
                                    @if($c->days_since_last_order === null)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-semibold bg-neutral-100 text-neutral-500 border border-neutral-200">
                                            Chưa có đơn
                                        </span>
                                    @else
                                        @php
                                            $daysInactive = (int) $c->days_since_last_order;
                                            $inactiveBadgeClass = $daysInactive >= 60
                                                ? 'bg-rose-50 text-rose-700 border-rose-200'
                                                : ($daysInactive >= 30
                                                    ? 'bg-orange-50 text-orange-700 border-orange-200'
                                                    : ($daysInactive >= 14
                                                        ? 'bg-amber-50 text-amber-700 border-amber-200'
                                                        : 'bg-emerald-50 text-emerald-700 border-emerald-200'));
                                        @endphp
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-bold border {{ $inactiveBadgeClass }}"
                                            title="Đơn hợp lệ gần nhất: {{ $c->last_order_date_formatted }}">
                                            {{ $daysInactive === 0 ? 'Hôm nay (0 ngày)' : ($daysInactive . ' ngày') }}
                                        </span>
                                        <div class="text-[10px] text-neutral-400 mt-0.5">
                                            Đơn cuối: {{ $c->last_order_date_formatted }}
                                        </div>
                                    @endif
                                </td>
                                <td class="text-center">
                                    <div class="flex items-center gap-3 justify-center">
                                        <a href="{{ route('customers.show', $c->id) }}"
                                            class="bg-info-100 hover:bg-info-200 text-info-600 font-medium w-9 h-9 flex justify-center items-center rounded-full transition-colors"
                                            title="Xem chi tiết khách hàng">
                                            <iconify-icon icon="majesticons:eye-line" class="text-lg"></iconify-icon>
                                        </a>
                                        @can('edit customer')
                                        <button type="button"
                                            class="bg-success-100 hover:bg-success-200 text-success-600 font-medium w-9 h-9 flex justify-center items-center rounded-full transition-colors customer-edit-btn"
                                            title="Sửa"
                                            @include('customers.partials._edit_button_attrs', ['customer' => $c])
                                            onclick="openEditCustomerModalFromBtn(this)">
                                            <iconify-icon icon="lucide:edit" class="text-lg"></iconify-icon>
                                        </button>
                                        <button type="button"
                                            class="bg-amber-100 hover:bg-amber-200 text-amber-700 font-medium w-9 h-9 flex justify-center items-center rounded-full transition-colors"
                                            title="Lịch sử chỉnh sửa thông tin"
                                            onclick="openCustomerHistoryModal({{ $c->id }}, '{{ addslashes($c->name) }}', '{{ $c->customer_code ?? '' }}')">
                                            <iconify-icon icon="solar:history-bold-duotone" class="text-lg"></iconify-icon>
                                        </button>
                                        @endcan
                                        @can('delete customer')
                                        <form action="{{ route('customers.destroy', $c->id) }}" method="POST"
                                            onsubmit="return confirm('Bạn có chắc muốn xóa khách hàng này?')" class="inline">
                                            @csrf @method('DELETE')
                                            <button type="submit"
                                                class="bg-danger-100 hover:bg-danger-200 text-danger-600 font-medium w-9 h-9 flex justify-center items-center rounded-full transition-colors"
                                                title="Xóa">
                                                <iconify-icon icon="lucide:trash-2" class="text-lg"></iconify-icon>
                                            </button>
                                        </form>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="16" class="text-center text-neutral-400 py-8">
                                    Không tìm thấy khách hàng nào.
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{-- Pagination --}}
                <div class="px-6 py-4 border-t border-neutral-200">
                    {{ $customers->links() }}
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Modal Thêm khách hàng --}}
@can('add customer')
<x-modal name="create-customer-modal" maxWidth="7xl">
    <div class="px-8 py-5 border-b border-neutral-200 flex items-center justify-between shrink-0 bg-white">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-primary-50 text-primary-600 flex items-center justify-center text-xl shadow-xs">
                <iconify-icon icon="solar:user-plus-bold-duotone"></iconify-icon>
            </div>
            <div>
                <h5 class="font-bold text-lg text-neutral-800 m-0">Thêm mới khách hàng</h5>
                <p class="text-xs text-neutral-400 m-0 mt-0.5">Nhập đầy đủ thông tin, định vị bản đồ và hồ sơ thị trường của khách hàng</p>
            </div>
        </div>
        <button type="button" onclick="closeModal('create-customer-modal')" class="text-neutral-400 hover:text-neutral-700 text-2xl leading-none w-8 h-8 flex items-center justify-center rounded-lg hover:bg-neutral-100 transition-colors">&times;</button>
    </div>
    <form action="{{ route('customers.store') }}" method="POST" enctype="multipart/form-data" class="flex flex-col overflow-hidden max-h-[calc(94vh-80px)]">
        @csrf
        <div class="p-8 overflow-y-auto">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-10">
                {{-- Cột 1: Thông tin cơ bản, Địa chỉ & Bản đồ Leaflet --}}
                <div class="lg:col-span-6 space-y-4">
                    <div class="border-b border-neutral-200 pb-2 flex items-center gap-2.5">
                        <iconify-icon icon="solar:user-id-bold-duotone" class="text-primary-600 text-xl"></iconify-icon>
                        <h6 class="font-bold text-sm uppercase tracking-wider text-neutral-800 m-0">Thông tin cơ bản & Vị trí</h6>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Mã khách hàng</label>
                            <input type="text" name="customer_code" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Tự sinh nếu để trống" value="{{ old('customer_code') }}">
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Nhóm thị trường <span class="text-[11px] font-normal text-neutral-400">(chọn nhiều)</span></label>
                            <input type="hidden" name="has_market_group_ids" value="1">
                            <select name="market_group_ids[]" id="create_market_group_ids" multiple
                                class="form-select rounded-xl text-sm py-2 px-3 w-full"
                                placeholder="Chọn một hoặc nhiều nhóm...">
                                @php $oldMgIds = array_map('intval', (array) old('market_group_ids', old('market_group_id') ? [old('market_group_id')] : [])); @endphp
                                @foreach($marketGroups as $mg)
                                    <option value="{{ $mg->id }}" {{ in_array((int)$mg->id, $oldMgIds, true) ? 'selected' : '' }}>
                                        {{ $mg->name }} ({{ $mg->code }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Tên khách hàng <span class="text-danger-500">*</span></label>
                            <input type="text" name="name" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Tên khách hàng / Xưởng" value="{{ old('name') }}" required>
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Số điện thoại</label>
                            <input type="text" name="phone" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Nhập số điện thoại" value="{{ old('phone') }}">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Tỉnh / Thành phố</label>
                            <input type="text" name="province" id="create_province" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Ví dụ: Hà Nội, Bắc Ninh..." value="{{ old('province') }}">
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Quận / Huyện / Xã</label>
                            <input type="text" name="ward" id="create_ward" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Ví dụ: Thạch Thất, Hữu Bằng..." value="{{ old('ward') }}">
                        </div>
                    </div>

                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Địa chỉ chi tiết</label>
                        <input type="text" name="address" id="create_address" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Ví dụ: Số 12 Đội 5, Làng nghề..." value="{{ old('address') }}">
                    </div>

                    {{-- Leaflet Map & GPS Location Picker --}}
                    <div class="bg-neutral-50/80 rounded-2xl p-4 border border-neutral-200 space-y-3 mt-2">
                        <div class="flex items-center justify-between flex-wrap gap-2">
                            <div class="flex items-center gap-2">
                                <iconify-icon icon="solar:map-point-wave-bold" class="text-primary-600 text-lg"></iconify-icon>
                                <span class="font-bold text-xs uppercase tracking-wide text-neutral-800">Định vị bản đồ (Leaflet)</span>
                            </div>
                            <button type="button" onclick="getCreateCurrentLocation()" id="btn-create-gps" class="btn btn-sm bg-white text-primary-700 hover:bg-primary-50 border border-primary-200 rounded-xl px-3 py-1.5 text-xs font-semibold flex items-center gap-1.5 shadow-xs transition-all">
                                <iconify-icon icon="lucide:crosshair" class="text-sm text-primary-600"></iconify-icon> Lấy vị trí hiện tại
                            </button>
                        </div>
                        
                        <input type="hidden" name="latitude" id="create_latitude" value="{{ old('latitude') }}">
                        <input type="hidden" name="longitude" id="create_longitude" value="{{ old('longitude') }}">

                        <div id="create-customer-map" style="height: 240px; width: 100%; border-radius: 12px;" class="border border-neutral-300 shadow-inner"></div>

                        <div class="flex items-center justify-between text-xs text-neutral-500 pt-0.5">
                            <span>Toạ độ: <strong id="create_coords_display" class="text-neutral-800 font-mono">Chưa ghim vị trí</strong></span>
                            <span class="text-neutral-400 italic">Click hoặc kéo ghim đỏ để chọn vị trí chính xác</span>
                        </div>
                    </div>

                    {{-- Khối Chụp ảnh & Đính kèm ảnh có Timestamp --}}
                    <div class="bg-neutral-50/80 rounded-2xl p-4 border border-neutral-200 space-y-3 mt-3">
                        <div class="flex items-center justify-between flex-wrap gap-2">
                            <div class="flex items-center gap-2">
                                <iconify-icon icon="solar:camera-bold-duotone" class="text-primary-600 text-xl"></iconify-icon>
                                <div>
                                    <span class="font-bold text-xs uppercase tracking-wide text-neutral-800 block">Ảnh xưởng, bảng biểu & chụp ảnh (Có Timestamp)</span>
                                    <span class="text-[11px] text-neutral-400">Tự động đóng dấu Ngày giờ, Tên KH, Toạ độ GPS lên ảnh</span>
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                <button type="button" onclick="document.getElementById('create-camera-input').click()" class="btn btn-sm bg-primary-600 text-white hover:bg-primary-700 rounded-xl px-3 py-1.5 text-xs font-semibold flex items-center gap-1.5 shadow-xs transition-all">
                                    <iconify-icon icon="solar:camera-bold" class="text-sm"></iconify-icon> Chụp ảnh
                                </button>
                                <button type="button" onclick="document.getElementById('create-file-input').click()" class="btn btn-sm bg-white text-neutral-700 hover:bg-neutral-100 border border-neutral-200 rounded-xl px-3 py-1.5 text-xs font-semibold flex items-center gap-1.5 shadow-xs transition-all">
                                    <iconify-icon icon="solar:gallery-bold" class="text-sm text-neutral-500"></iconify-icon> Chọn từ máy
                                </button>
                            </div>
                        </div>

                        <!-- Hidden file inputs -->
                        <input type="file" id="create-camera-input" accept="image/*" capture="environment" class="hidden" onchange="handleCustomerPhotoUpload(this, 'create')">
                        <input type="file" id="create-file-input" accept="image/*" multiple class="hidden" onchange="handleCustomerPhotoUpload(this, 'create')">

                        <!-- Dynamic photo inputs container -->
                        <div id="create-photo-inputs-container"></div>

                        <!-- Previews -->
                        <div id="create-photo-previews" class="flex flex-wrap gap-2.5 min-h-[50px] p-2.5 bg-white rounded-xl border border-dashed border-neutral-300">
                            <div id="create-photo-empty-hint" class="text-center w-full py-3 text-neutral-400 text-xs flex items-center justify-center gap-1.5">
                                <iconify-icon icon="solar:camera-add-linear" class="text-base"></iconify-icon> Chưa có ảnh nào được chụp hoặc tải lên
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Cột 2: Hồ sơ thị trường, đối tác & CSKH --}}
                <div class="lg:col-span-6 space-y-4">
                    <div class="border-b border-neutral-200 pb-2 flex items-center gap-2.5">
                        <iconify-icon icon="solar:chart-square-bold-duotone" class="text-primary-600 text-xl"></iconify-icon>
                        <h6 class="font-bold text-sm uppercase tracking-wider text-neutral-800 m-0">Hồ sơ thị trường & CSKH</h6>
                    </div>

                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Tình trạng hợp tác</label>
                        <select name="status" class="form-select rounded-xl text-sm py-2.5 px-3.5 w-full">
                            <option value="Đang đặt hàng" {{ old('status') == 'Đang đặt hàng' ? 'selected' : '' }}>Đang đặt hàng</option>
                            <option value="Không đặt GERVIN" {{ old('status') == 'Không đặt GERVIN' ? 'selected' : '' }}>Không đặt GERVIN</option>
                            <option value="Khách hàng mới tiềm năng" {{ old('status') == 'Khách hàng mới tiềm năng' ? 'selected' : '' }}>Khách hàng mới tiềm năng</option>
                            <option value="Tạm dừng hợp tác" {{ old('status') == 'Tạm dừng hợp tác' ? 'selected' : '' }}>Tạm dừng hợp tác</option>
                            <option value="Khác" {{ old('status') == 'Khác' ? 'selected' : '' }}>Khác</option>
                        </select>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-0">Đối tác KH đang hợp tác</label>
                            <span class="text-[11px] text-neutral-400">Bấm chọn nhanh hoặc gõ trực tiếp:</span>
                        </div>
                        <div class="flex items-center gap-2 flex-wrap mb-2" id="create-partner-pills">
                            <button type="button" onclick="togglePartnerTag('create-partner-pills', 'create_partner_competitors', 'ALD')" data-partner="ALD" class="px-3 py-1 rounded-lg text-xs font-semibold bg-neutral-100 text-neutral-700 border border-neutral-200 hover:border-primary-400 hover:bg-neutral-200 transition-all">+ ALD</button>
                            <button type="button" onclick="togglePartnerTag('create-partner-pills', 'create_partner_competitors', 'LIVAS')" data-partner="LIVAS" class="px-3 py-1 rounded-lg text-xs font-semibold bg-neutral-100 text-neutral-700 border border-neutral-200 hover:border-primary-400 hover:bg-neutral-200 transition-all">+ LIVAS</button>
                            <button type="button" onclick="togglePartnerTag('create-partner-pills', 'create_partner_competitors', 'GERVIN')" data-partner="GERVIN" class="px-3 py-1 rounded-lg text-xs font-semibold bg-neutral-100 text-neutral-700 border border-neutral-200 hover:border-primary-400 hover:bg-neutral-200 transition-all">+ GERVIN</button>
                            <button type="button" onclick="togglePartnerTag('create-partner-pills', 'create_partner_competitors', 'ĐỖ THÀNH ĐẠT')" data-partner="ĐỖ THÀNH ĐẠT" class="px-3 py-1 rounded-lg text-xs font-semibold bg-neutral-100 text-neutral-700 border border-neutral-200 hover:border-primary-400 hover:bg-neutral-200 transition-all">+ ĐỖ THÀNH ĐẠT</button>
                        </div>
                        <input type="text" name="partner_competitors" id="create_partner_competitors" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Ví dụ: ALD, LIVAS, GERVIN..." value="{{ old('partner_competitors') }}">
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Quy mô xưởng</label>
                            <input type="text" name="workshop_scale" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Ví dụ: 300m2, 5 thợ, 2 máy dán..." value="{{ old('workshop_scale') }}">
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Tính cách khách hàng</label>
                            <input type="text" name="personality" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Ví dụ: Kỹ tính, cẩn thận đường keo..." value="{{ old('personality') }}">
                        </div>
                    </div>

                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Phản ánh khách hàng về Gervin</label>
                        <textarea name="feedback" rows="2" class="form-control rounded-xl text-sm py-2 px-3.5" placeholder="Ghi nhận phản hồi về chất lượng nẹp, keo PUR, tiến độ giao hàng...">{{ old('feedback') }}</textarea>
                    </div>

                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Đề xuất Khách hàng (nếu có)</label>
                        <textarea name="customer_proposal" rows="2" class="form-control rounded-xl text-sm py-2 px-3.5" placeholder="Mong muốn, yêu cầu hoặc đề xuất từ phía khách hàng...">{{ old('customer_proposal') }}</textarea>
                    </div>

                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Đề xuất Sale (CSKH / kéo khách / mở mới)</label>
                        <textarea name="sale_proposal" rows="2" class="form-control rounded-xl text-sm py-2 px-3.5" placeholder="Kế hoạch chăm sóc, kéo khách quay lại hoặc mở mới...">{{ old('sale_proposal') }}</textarea>
                    </div>

                    <div class="grid grid-cols-2 gap-4 pt-1">
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Công nợ ban đầu (₫)</label>
                            <input type="number" name="initial_debt" step="any" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Ví dụ: 10000000 (hoặc số âm nếu trả trước)" value="{{ old('initial_debt') }}">
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Định mức công nợ (₫)</label>
                            <input type="number" name="debt_limit" min="0" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Ví dụ: 50000000" value="{{ old('debt_limit') }}">
                        </div>
                    </div>

                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Chính sách khách hàng</label>
                        <input type="text" name="policy" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Chính sách giá, chiết khấu, điều khoản thanh toán..." value="{{ old('policy') }}">
                    </div>

                    <div class="p-3 bg-amber-50/80 rounded-xl border border-amber-200 flex items-center justify-between">
                        <div>
                            <label for="create_is_retail" class="font-bold text-xs text-amber-900 block cursor-pointer">Khách lẻ (Thu tiền theo đơn)</label>
                            <span class="text-[11px] text-amber-700 block">Khách thanh toán từng đơn, xem trước không cộng dồn công nợ cũ</span>
                        </div>
                        <input type="checkbox" id="create_is_retail" name="is_retail" value="1" {{ old('is_retail') ? 'checked' : '' }} class="rounded text-amber-600 focus:ring-amber-500 border-neutral-300 w-5 h-5 cursor-pointer">
                    </div>

                    <div class="p-3 bg-purple-50/80 rounded-xl border border-purple-200 flex items-center justify-between">
                        <div>
                            <label for="create_is_special" class="font-bold text-xs text-purple-900 block cursor-pointer">Khách đặc biệt</label>
                            <span class="text-[11px] text-purple-700 block">Khi tính Doanh số LIC ở Báo cáo Doanh thu sẽ tách thêm 1 số trừ nhóm khách này</span>
                        </div>
                        <input type="checkbox" id="create_is_special" name="is_special" value="1" {{ old('is_special') ? 'checked' : '' }} class="rounded text-purple-600 focus:ring-purple-500 border-neutral-300 w-5 h-5 cursor-pointer">
                    </div>
                </div>
            </div>
        </div>
        <div class="px-8 py-4 border-t border-neutral-200 flex justify-end gap-3.5 shrink-0 bg-white">
            <button type="button" onclick="closeModal('create-customer-modal')" class="btn btn-neutral px-6 py-2.5 text-xs rounded-xl font-semibold">Hủy</button>
            <button type="submit" class="btn btn-primary px-7 py-2.5 text-xs rounded-xl font-semibold flex items-center gap-2 shadow-sm">
                <iconify-icon icon="lucide:check" class="text-base"></iconify-icon> Lưu khách hàng
            </button>
        </div>
    </form>
</x-modal>
@endcan

@include('customers.partials._edit_modal', ['marketGroups' => $marketGroups])

{{-- ===== MODAL LỊCH SỬ CHỈNH SỬA THÔNG TIN KHÁCH HÀNG ===== --}}
<x-modal name="customer-history-modal" maxWidth="3xl">
    <div class="px-6 py-4 border-b border-neutral-200 flex items-center justify-between sticky top-0 bg-white z-10">
        <div>
            <h5 class="font-bold text-base text-neutral-800 m-0 flex items-center gap-2">
                <iconify-icon icon="solar:history-bold-duotone" class="text-amber-600 text-xl"></iconify-icon>
                <span>Lịch sử chỉnh sửa thông tin khách hàng</span>
            </h5>
            <div class="text-xs text-neutral-500 mt-0.5">
                Khách hàng: <strong id="history_modal_customer_title" class="text-primary-700"></strong>
            </div>
        </div>
        <button type="button" onclick="closeModal('customer-history-modal')" class="text-neutral-400 hover:text-neutral-600 text-2xl leading-none">&times;</button>
    </div>

    <div class="p-6 max-h-[75vh] overflow-y-auto">
        <div id="customer-history-loading" class="text-center py-10 text-neutral-400">
            <iconify-icon icon="lucide:loader-2" class="text-3xl animate-spin text-primary-500"></iconify-icon>
            <div class="text-xs mt-2 font-medium">Đang tải lịch sử chỉnh sửa...</div>
        </div>

        <div id="customer-history-empty" class="hidden text-center py-12 text-neutral-400">
            <iconify-icon icon="solar:history-line-duotone" class="text-4xl text-neutral-300"></iconify-icon>
            <div class="text-sm font-bold text-neutral-700 mt-2">Chưa có lịch sử cập nhật nào</div>
            <p class="text-xs text-neutral-500 mt-1">Khi nhân viên chỉnh sửa thông tin hoặc ghi chú chuyến đi, toàn bộ lịch sử sẽ lưu lại tại đây.</p>
        </div>

        <div id="customer-history-timeline" class="hidden space-y-4">
            {{-- Content injected by JS --}}
        </div>
    </div>

    <div class="px-6 py-3 border-t border-neutral-200 flex justify-between items-center bg-neutral-50/60">
        <span class="text-xs text-neutral-500" id="customer-history-total-count">0 lần chỉnh sửa</span>
        <button type="button" onclick="closeModal('customer-history-modal')" class="btn btn-neutral px-5 py-2 text-xs rounded-xl font-semibold">Đóng</button>
    </div>
</x-modal>

<script>
let createMap = null;
let createMarker = null;

function setCreateCoords(lat, lng) {
    const latFixed = Number(lat).toFixed(7);
    const lngFixed = Number(lng).toFixed(7);
    document.getElementById('create_latitude').value = latFixed;
    document.getElementById('create_longitude').value = lngFixed;
    const textEl = document.getElementById('create_coords_display');
    if (textEl) {
        textEl.textContent = `${latFixed}, ${lngFixed}`;
    }
}

function initCreateMap(defaultLat, defaultLng) {
    const lat = Number(defaultLat) || 20.9800;
    const lng = Number(defaultLng) || 105.7800;
    const hasExistingCoords = !!(defaultLat && defaultLng);

    setTimeout(() => {
        if (!createMap) {
            createMap = L.map('create-customer-map').setView([lat, lng], 14);
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '© OpenStreetMap'
            }).addTo(createMap);

            createMarker = L.marker([lat, lng], { draggable: true }).addTo(createMap);

            createMap.on('click', function(e) {
                createMarker.setLatLng(e.latlng);
                setCreateCoords(e.latlng.lat, e.latlng.lng);
            });

            createMarker.on('dragend', function(e) {
                const pos = createMarker.getLatLng();
                setCreateCoords(pos.lat, pos.lng);
            });
        } else {
            createMap.setView([lat, lng], 14);
            createMarker.setLatLng([lat, lng]);
            createMap.invalidateSize();
        }

        if (hasExistingCoords) {
            setCreateCoords(lat, lng);
        } else {
            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(function(pos) {
                    const myLat = pos.coords.latitude;
                    const myLng = pos.coords.longitude;
                    if (createMap) {
                        createMap.setView([myLat, myLng], 15);
                        createMarker.setLatLng([myLat, myLng]);
                    }
                    setCreateCoords(myLat, myLng);
                }, function() {}, { enableHighAccuracy: true, timeout: 5000 });
            }
        }
    }, 200);
}

function getCreateCurrentLocation() {
    if (!navigator.geolocation) {
        alert('Trình duyệt không hỗ trợ Geolocation.');
        return;
    }
    const btn = document.getElementById('btn-create-gps');
    if (btn) btn.innerHTML = '<iconify-icon icon="lucide:loader-2" class="animate-spin"></iconify-icon> Đang tìm...';
    navigator.geolocation.getCurrentPosition(function(pos) {
        if (btn) btn.innerHTML = '<iconify-icon icon="lucide:crosshair"></iconify-icon> Lấy vị trí hiện tại';
        const lat = pos.coords.latitude;
        const lng = pos.coords.longitude;
        if (createMap) {
            createMap.setView([lat, lng], 16);
            createMarker.setLatLng([lat, lng]);
        }
        setCreateCoords(lat, lng);
    }, function(err) {
        if (btn) btn.innerHTML = '<iconify-icon icon="lucide:crosshair"></iconify-icon> Lấy vị trí hiện tại';
        alert('Không thể xác định vị trí: ' + err.message);
    }, { enableHighAccuracy: true, timeout: 8000 });
}

function openCreateCustomerModal() {
    updatePartnerTagButtons('create-partner-pills', 'create_partner_competitors');
    
    // Reset photo previews in create modal
    const cPreviews = document.getElementById('create-photo-previews');
    if (cPreviews) {
        cPreviews.querySelectorAll('.relative').forEach(el => el.remove());
        const hint = document.getElementById('create-photo-empty-hint');
        if (hint) hint.classList.remove('hidden');
    }
    const cInputs = document.getElementById('create-photo-inputs-container');
    if (cInputs) cInputs.innerHTML = '';

    openModal('create-customer-modal');
    initCreateMap(
        document.getElementById('create_latitude').value,
        document.getElementById('create_longitude').value
    );
}

function openImageLightbox(src, caption) {
    const modal = document.getElementById('image-lightbox-modal');
    const img   = document.getElementById('image-lightbox-img');
    const cap   = document.getElementById('image-lightbox-caption');
    if (img) img.src = src;
    if (cap) cap.textContent = caption || '';
    if (modal) modal.classList.remove('hidden');
}

function closeImageLightbox() {
    const modal = document.getElementById('image-lightbox-modal');
    if (modal) modal.classList.add('hidden');
}

function previewCustomerPhotos(photos, custName) {
    if (!photos || photos.length === 0) return;
    const first = photos[0];
    const full = first.startsWith('http') || first.startsWith('/') ? first : '/' + first;
    openImageLightbox(full, `Ảnh của khách: ${custName || ''} (${photos.length} ảnh)`);
}
</script>

{{-- Modal Lọc --}}
<x-modal name="filter-modal" maxWidth="lg">
    <div class="px-6 py-4 border-b border-neutral-200 flex items-center justify-between">
        <h5 class="font-semibold text-base">Lọc khách hàng</h5>
        <button type="button" onclick="closeModal('filter-modal')" class="text-secondary-light hover:text-neutral-700 text-xl leading-none">&times;</button>
    </div>
    <form action="{{ route('customers.index') }}" method="GET" id="customerFilterModalForm">
        <input type="hidden" name="per_page" value="{{ $perPage }}">
        <input type="hidden" name="search" value="{{ $search }}">
        @if(!empty($sortBy))
            <input type="hidden" name="sort" value="{{ $sortBy }}">
        @endif
        <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="form-group md:col-span-2">
                <label class="form-label font-semibold text-sm text-neutral-600">Chọn nhanh khách hàng</label>
                <select name="filter_customer_id" id="filter_customer_id" class="rounded-lg w-full">
                    <option value="">Tất cả</option>
                    @foreach($filterCustomers as $fc)
                        <option value="{{ $fc->id }}" {{ request('filter_customer_id') == $fc->id ? 'selected' : '' }}>
                            {{ $fc->customer_code }} - {{ $fc->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="form-group md:col-span-2">
                <label class="form-label font-semibold text-sm text-neutral-600">Nhóm thị trường</label>
                <select name="filter_market_group_id" id="filter_market_group_id" class="form-select rounded-lg w-full">
                    <option value="">Tất cả nhóm thị trường</option>
                    @foreach($marketGroups as $mg)
                        <option value="{{ $mg->id }}" {{ request('filter_market_group_id') == $mg->id ? 'selected' : '' }}>
                            {{ $mg->name }} ({{ $mg->code }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="form-group md:col-span-2">
                <label class="form-label font-semibold text-sm text-neutral-600">Loại khách hàng</label>
                <select name="filter_is_retail" id="filter_is_retail" class="form-select rounded-lg w-full">
                    <option value="">Tất cả (Đại lý & Khách lẻ)</option>
                    <option value="retail" {{ request('filter_is_retail') === 'retail' ? 'selected' : '' }}>Chỉ khách lẻ (Thu theo đơn)</option>
                    <option value="agency" {{ request('filter_is_retail') === 'agency' ? 'selected' : '' }}>Chỉ khách đại lý (Tính nợ lũy kế)</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label font-semibold text-sm text-neutral-600">Chiết khấu tháng</label>
                <select name="filter_discount_status" id="filter_discount_status" class="form-select rounded-lg w-full">
                    <option value="">Tất cả khách hàng</option>
                    <option value="eligible" {{ ($filterDiscountStatus ?? '') === 'eligible' ? 'selected' : '' }}>Đủ ĐK chiết khấu - Chờ chốt ({{ $eligibleDiscountCount }})</option>
                    <option value="applied" {{ ($filterDiscountStatus ?? '') === 'applied' ? 'selected' : '' }}>Đã chốt chiết khấu tháng ({{ $appliedDiscountCount }})</option>
                    <option value="has_policy" {{ ($filterDiscountStatus ?? '') === 'has_policy' ? 'selected' : '' }}>Có cài chính sách chiết khấu</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label font-semibold text-sm text-neutral-600">Tháng xét chiết khấu</label>
                <input type="month" name="discount_month" class="form-control rounded-lg" value="{{ $discountMonth }}">
            </div>

            <div class="form-group">
                <label class="form-label font-semibold text-sm text-neutral-600">Tên khách hàng</label>
                <input type="text" name="filter_name" class="form-control rounded-lg" placeholder="Nhập tên khách hàng..." value="{{ request('filter_name') }}">
            </div>
            <div class="form-group">
                <label class="form-label font-semibold text-sm text-neutral-600">Mã khách hàng</label>
                <input type="text" name="filter_customer_code" class="form-control rounded-lg" placeholder="Nhập mã khách hàng..." value="{{ request('filter_customer_code') }}">
            </div>
            
            <div class="form-group">
                <label class="form-label font-semibold text-sm text-neutral-600">Số điện thoại</label>
                <input type="text" name="filter_phone" class="form-control rounded-lg" placeholder="Nhập số điện thoại..." value="{{ request('filter_phone') }}">
            </div>
            <div class="form-group">
                <label class="form-label font-semibold text-sm text-neutral-600">Mức công nợ</label>
                <select name="filter_debt_level" class="form-select rounded-lg">
                    <option value="">Tất cả mức công nợ</option>
                    <option value="0-10" {{ request('filter_debt_level') === '0-10' ? 'selected' : '' }}>0 - 10 triệu</option>
                    <option value="10-30" {{ request('filter_debt_level') === '10-30' ? 'selected' : '' }}>10 - 30 triệu</option>
                    <option value="30-50" {{ request('filter_debt_level') === '30-50' ? 'selected' : '' }}>30 - 50 triệu</option>
                    <option value="50-100" {{ request('filter_debt_level') === '50-100' ? 'selected' : '' }}>50 - 100 triệu</option>
                    <option value="100-150" {{ request('filter_debt_level') === '100-150' ? 'selected' : '' }}>100 - 150 triệu</option>
                    <option value="150+" {{ request('filter_debt_level') === '150+' ? 'selected' : '' }}>Trên 150 triệu</option>
                </select>
            </div>
            
            <div class="form-group md:col-span-2">
                <label class="form-label font-semibold text-sm text-neutral-600 mb-1.5 block">Thời gian chưa phát sinh đơn</label>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                    <select name="filter_no_order_period" id="modal_no_order_period"
                        onchange="toggleModalNoOrderCustom(this.value)"
                        class="form-select rounded-lg w-full md:col-span-2">
                        <option value="" {{ ($noOrderPeriod ?? '') === '' ? 'selected' : '' }}>Tất cả khách hàng</option>
                        <option value="1w" {{ ($noOrderPeriod ?? '') === '1w' ? 'selected' : '' }}>Từ 1 tuần trở lên (>= 7 ngày)</option>
                        <option value="2w" {{ ($noOrderPeriod ?? '') === '2w' ? 'selected' : '' }}>Từ 2 tuần trở lên (>= 14 ngày)</option>
                        <option value="3w" {{ ($noOrderPeriod ?? '') === '3w' ? 'selected' : '' }}>Từ 3 tuần trở lên (>= 21 ngày)</option>
                        <option value="1m" {{ ($noOrderPeriod ?? '') === '1m' ? 'selected' : '' }}>Từ 1 tháng trở lên</option>
                        <option value="2m" {{ ($noOrderPeriod ?? '') === '2m' ? 'selected' : '' }}>Từ 2 tháng trở lên</option>
                        <option value="3m" {{ ($noOrderPeriod ?? '') === '3m' ? 'selected' : '' }}>Từ 3 tháng trở lên</option>
                        <option value="6m" {{ ($noOrderPeriod ?? '') === '6m' ? 'selected' : '' }}>Từ 6 tháng trở lên</option>
                        <option value="1y" {{ ($noOrderPeriod ?? '') === '1y' ? 'selected' : '' }}>Từ 1 năm trở lên</option>
                        <option value="never" {{ ($noOrderPeriod ?? '') === 'never' ? 'selected' : '' }}>Chưa từng phát sinh đơn</option>
                        <option value="custom" {{ ($noOrderPeriod ?? '') === 'custom' ? 'selected' : '' }}>Tùy chỉnh số tuần / tháng / ngày...</option>
                    </select>
                    <div id="modal_no_order_custom_wrap" class="gap-1.5 {{ ($noOrderPeriod ?? '') === 'custom' ? 'flex' : 'hidden' }}">
                        <input type="number" min="1" max="9999" name="filter_no_order_value" id="modal_no_order_value"
                            value="{{ ($noOrderValue ?? 0) > 0 ? $noOrderValue : 2 }}"
                            {{ ($noOrderPeriod ?? '') === 'custom' ? '' : 'disabled' }}
                            class="form-control rounded-lg w-20 text-center" placeholder="Số">
                        <select name="filter_no_order_unit" id="modal_no_order_unit"
                            {{ ($noOrderPeriod ?? '') === 'custom' ? '' : 'disabled' }}
                            class="form-select rounded-lg flex-1">
                            <option value="days" {{ ($noOrderUnit ?? 'weeks') === 'days' ? 'selected' : '' }}>Ngày</option>
                            <option value="weeks" {{ ($noOrderUnit ?? 'weeks') === 'weeks' ? 'selected' : '' }}>Tuần</option>
                            <option value="months" {{ ($noOrderUnit ?? 'weeks') === 'months' ? 'selected' : '' }}>Tháng</option>
                            <option value="years" {{ ($noOrderUnit ?? 'weeks') === 'years' ? 'selected' : '' }}>Năm</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="form-group md:col-span-2">
                <label class="form-label font-semibold text-sm text-neutral-600 mb-1.5 block">Thời gian phát sinh / Thanh toán</label>
                <x-flexible-date-filter :preset="$dateMode" :startDate="$startDate" :endDate="$endDate" :dateMode="$dateMode" :dateVal="$dateVal" :standalone="false" formId="customerFilterModalForm" prefix="modal_cust_fdf" />
            </div>
        </div>
        <div class="px-6 py-4 border-t border-neutral-200 flex items-center justify-between flex-wrap gap-3">
            <div class="flex items-center gap-3">
                <button type="submit" class="btn btn-primary px-5 py-2.5 rounded-lg">Áp dụng lọc</button>
                <button type="button" onclick="closeModal('filter-modal')" class="btn btn-neutral px-5 py-2.5 rounded-lg">Hủy</button>
            </div>
            @can('edit customer')
                @if($eligibleDiscountCount > 0)
                    <button type="button" onclick="submitBulkApplyDiscountForm()"
                        class="btn bg-emerald-600 hover:bg-emerald-700 text-white text-xs px-3.5 py-2.5 rounded-lg flex items-center gap-1.5 font-semibold shadow-2xs transition whitespace-nowrap"
                        title="Chốt và tạo phiếu chiết khấu tháng {{ $discountMonthLabel }} cho {{ $eligibleDiscountCount }} khách đủ điều kiện (Tổng: {{ number_format($eligibleDiscountTotal, 0, ',', '.') }}₫)">
                        <iconify-icon icon="lucide:check-check" class="text-sm"></iconify-icon>
                        <span>Chốt CK tháng {{ $discountMonthLabel }} ({{ $eligibleDiscountCount }} KH)</span>
                    </button>
                @else
                    <button type="button" disabled
                        class="btn bg-neutral-200 text-neutral-500 text-xs px-3.5 py-2.5 rounded-lg flex items-center gap-1.5 font-semibold cursor-not-allowed whitespace-nowrap"
                        title="Không có khách hàng nào đủ điều kiện hoặc chưa chốt chiết khấu trong tháng {{ $discountMonthLabel }}">
                        <iconify-icon icon="lucide:check-check" class="text-sm"></iconify-icon>
                        <span>Chốt CK tháng {{ $discountMonthLabel }} (0 KH)</span>
                    </button>
                @endif
            @endcan
        </div>
    </form>
    @can('edit customer')
        @if($eligibleDiscountCount > 0)
            <form id="bulkApplyDiscountForm" method="POST" action="{{ route('customers.bulk-apply-monthly-discount') }}" class="hidden">
                @csrf
                <input type="hidden" name="month" value="{{ $discountMonth }}">
            </form>
        @endif
    @endcan
</x-modal>

{{-- Modal Tổng quan khách hàng --}}
<div id="customer-overview-backdrop"
    style="display:none;" class="fixed inset-0 bg-neutral-900/50 z-[1050] backdrop-blur-sm transition-opacity"
    onclick="closeCustomerOverview()">
</div>
<div id="customer-overview-modal"
    style="display:none;" class="fixed top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-[min(1200px,95vw)] max-h-[90vh] overflow-y-auto bg-white rounded-2xl shadow-xl z-[1051]">

    {{-- Header --}}
    <div class="px-6 py-4 border-b border-neutral-200 flex items-center justify-between sticky top-0 bg-white z-10">
        <h5 class="font-semibold text-base m-0 flex items-baseline gap-2">
            <span id="ov-name" class="text-neutral-800">—</span>
            <span id="ov-code" class="text-xs font-normal text-neutral-500 bg-neutral-100 px-2 py-0.5 rounded-md">—</span>
        </h5>
        <button type="button" onclick="closeCustomerOverview()" class="text-neutral-400 hover:text-neutral-700 text-2xl leading-none bg-transparent border-none cursor-pointer p-0 w-8 h-8 flex items-center justify-center rounded-lg hover:bg-neutral-100 transition-colors">&times;</button>
    </div>

    {{-- Loading --}}
    <div id="ov-loading" style="padding:60px; text-align:center; display:none;">
        <iconify-icon icon="lucide:loader-2" style="font-size:36px; color:#8b5cf6; animation:ov-spin 1s linear infinite;"></iconify-icon>
        <div style="margin-top:12px; color:#6b7280;">Đang tải...</div>
    </div>

    {{-- Content --}}
    <div id="ov-content" style="padding:24px 28px; display:none;">
        {{-- Customer Market Profile & Details --}}
        <div id="ov-customer-profile" class="mb-5 bg-neutral-50 rounded-xl p-4 border border-neutral-200">
            <div class="flex items-center justify-between pb-3 mb-3 border-b border-neutral-200 flex-wrap gap-2">
                <div class="flex items-center gap-2 flex-wrap">
                    <span id="ov-status-badge" class="px-2.5 py-1 rounded text-xs font-bold border"></span>
                    <span id="ov-market-group-badge" class="px-2.5 py-1 rounded text-xs font-semibold bg-primary-50 text-primary-700 border border-primary-200 flex items-center gap-1"></span>
                </div>
                <div id="ov-map-link" class="text-xs"></div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
                <div>
                    <span class="text-neutral-400 block mb-0.5">Số điện thoại:</span>
                    <span id="ov-phone" class="font-medium text-neutral-800"></span>
                </div>
                <div class="lg:col-span-2">
                    <span class="text-neutral-400 block mb-0.5">Địa chỉ:</span>
                    <span id="ov-address" class="font-medium text-neutral-800"></span>
                </div>
                <div>
                    <span class="text-neutral-400 block mb-0.5">Đối tác đang hợp tác:</span>
                    <span id="ov-partner" class="font-semibold text-neutral-800"></span>
                </div>
                <div>
                    <span class="text-neutral-400 block mb-0.5">Quy mô xưởng:</span>
                    <span id="ov-workshop" class="text-neutral-800"></span>
                </div>
                <div>
                    <span class="text-neutral-400 block mb-0.5">Tính cách khách hàng:</span>
                    <span id="ov-personality" class="text-neutral-800"></span>
                </div>
                <div>
                    <span class="text-neutral-400 block mb-0.5">Định mức công nợ:</span>
                    <span id="ov-debt-limit" class="font-semibold text-neutral-800"></span>
                </div>
                <div>
                    <span class="text-neutral-400 block mb-0.5">Chính sách:</span>
                    <span id="ov-policy" class="text-neutral-800 truncate block"></span>
                </div>
            </div>

            <div id="ov-proposals-grid" class="grid grid-cols-1 md:grid-cols-3 gap-3 mt-3 pt-3 border-t border-neutral-200 text-xs">
                <div class="bg-white p-3 rounded-lg border border-neutral-200">
                    <div class="flex items-center gap-1.5 text-primary-700 font-bold mb-1">
                        <iconify-icon icon="solar:chat-round-line-bold" class="text-sm"></iconify-icon> Phản ánh về Gervin:
                    </div>
                    <p id="ov-feedback" class="text-neutral-700 m-0 whitespace-pre-line text-[11px]"></p>
                </div>
                <div class="bg-white p-3 rounded-lg border border-neutral-200">
                    <div class="flex items-center gap-1.5 text-emerald-700 font-bold mb-1">
                        <iconify-icon icon="solar:lightbulb-bold" class="text-sm"></iconify-icon> Đề xuất của KH:
                    </div>
                    <p id="ov-cust-proposal" class="text-neutral-700 m-0 whitespace-pre-line text-[11px]"></p>
                </div>
                <div class="bg-white p-3 rounded-lg border border-neutral-200">
                    <div class="flex items-center gap-1.5 text-amber-700 font-bold mb-1">
                        <iconify-icon icon="solar:user-speak-rounded-bold" class="text-sm"></iconify-icon> Đề xuất Sale:
                    </div>
                    <p id="ov-sale-proposal" class="text-neutral-700 m-0 whitespace-pre-line text-[11px]"></p>
                </div>
            </div>

            {{-- Photos Gallery in Customer Overview --}}
            <div id="ov-photos-section" class="mt-3 pt-3 border-t border-neutral-200" style="display:none;">
                <div class="text-xs font-bold text-neutral-800 mb-2 flex items-center justify-between">
                    <span class="flex items-center gap-1.5 text-primary-700">
                        <iconify-icon icon="solar:camera-bold" class="text-sm"></iconify-icon> Hình ảnh xưởng & bảng biểu chụp thực tế:
                    </span>
                    <span id="ov-photos-count" class="text-[11px] font-normal text-neutral-500 bg-neutral-100 px-2 py-0.5 rounded-full"></span>
                </div>
                <div id="ov-photos-grid" class="flex flex-wrap gap-2.5"></div>
            </div>
        </div>

        {{-- Stat cards --}}
        <div style="display:grid; grid-template-columns:repeat(4,1fr); gap:14px; margin-bottom:22px;" id="ov-stats-grid"></div>

        {{-- Status breakdown --}}
        <div style="margin-bottom:22px;">
            <div style="font-size:13px; font-weight:600; color:#374151; margin-bottom:10px; display:flex; align-items:center; gap:6px;">
                <iconify-icon icon="lucide:pie-chart" style="color:#8b5cf6;"></iconify-icon>
                Phân bổ trạng thái đơn hàng
            </div>
            <div id="ov-status-grid" style="display:flex; flex-wrap:wrap; gap:8px;"></div>
        </div>

        {{-- Side-by-side grid --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            {{-- Left: Orders --}}
            <div class="lg:col-span-7">
                <div style="font-size:13px; font-weight:600; color:#374151; margin-bottom:10px; display:flex; align-items:center; gap:6px;">
                    <iconify-icon icon="lucide:list" style="color:#8b5cf6;"></iconify-icon>
                    10 đơn hàng gần nhất
                </div>
                <div style="overflow-x:auto; background:#f8fafc; border-radius:12px; padding:12px; border:1px solid #f1f5f9;">
                    <table style="width:100%; border-collapse:collapse; font-size:12px;">
                        <thead>
                            <tr style="background:#edf2f7;">
                                <th style="padding:8px 10px; text-align:left; color:#4a5568; font-weight:600; border-bottom:1px solid #cbd5e0;">Mã đơn</th>
                                <th style="padding:8px 10px; text-align:left; color:#4a5568; font-weight:600; border-bottom:1px solid #cbd5e0;">Tên công trình</th>
                                <th style="padding:8px 10px; text-align:left; color:#4a5568; font-weight:600; border-bottom:1px solid #cbd5e0;">Ngày</th>
                                <th style="padding:8px 10px; text-align:right; color:#4a5568; font-weight:600; border-bottom:1px solid #cbd5e0;">Giá trị</th>
                                <th style="padding:8px 10px; text-align:center; color:#4a5568; font-weight:600; border-bottom:1px solid #cbd5e0;">Trạng thái</th>
                            </tr>
                        </thead>
                        <tbody id="ov-orders-tbody"></tbody>
                    </table>
                    <div id="ov-no-orders" style="display:none; text-align:center; padding:30px; color:#94a3b8; font-size:13px;">
                        <iconify-icon icon="lucide:package-open" style="font-size:28px;"></iconify-icon>
                        <div style="margin-top:8px;">Chưa có đơn hàng nào</div>
                    </div>
                </div>
            </div>

            {{-- Right: Payments --}}
            <div class="lg:col-span-5 flex flex-col gap-4">
                <div class="flex items-center justify-between">
                    <div style="font-size:13px; font-weight:600; color:#374151; display:flex; align-items:center; gap:6px;">
                        <iconify-icon icon="lucide:wallet" style="color:#8b5cf6;"></iconify-icon>
                        Lịch sử thanh toán
                    </div>
                    <div style="display:flex; gap:6px; flex-wrap:wrap; justify-content:flex-end;">
                        <button type="button" id="ov-toggle-add-payment"
                            onclick="document.getElementById('ov-add-payment-block').classList.toggle('hidden'); document.getElementById('ov-add-adjustment-block').classList.add('hidden');"
                            style="background:#f3f4f6; color:#4f46e5; border:1px dashed #c7d2fe; padding:4px 10px; border-radius:6px; font-size:11px; font-weight:600; cursor:pointer; display:flex; align-items:center; gap:4px; transition:all 0.2s;">
                            <iconify-icon icon="lucide:plus" style="font-size:12px;"></iconify-icon>
                            Thêm thanh toán
                        </button>
                        <button type="button" id="ov-toggle-add-adj-subtract"
                            onclick="toggleOvAdjustmentBlock('subtract')"
                            style="background:#fffbeb; color:#b45309; border:1px dashed #fcd34d; padding:4px 10px; border-radius:6px; font-size:11px; font-weight:600; cursor:pointer; display:flex; align-items:center; gap:4px; transition:all 0.2s;">
                            <iconify-icon icon="lucide:minus-circle" style="font-size:12px;"></iconify-icon>
                            Giảm công nợ
                        </button>
                        <button type="button" id="ov-toggle-add-adj-add"
                            onclick="toggleOvAdjustmentBlock('add')"
                            style="background:#fff1f2; color:#be123c; border:1px dashed #fda4af; padding:4px 10px; border-radius:6px; font-size:11px; font-weight:600; cursor:pointer; display:flex; align-items:center; gap:4px; transition:all 0.2s;">
                            <iconify-icon icon="lucide:plus-circle" style="font-size:12px;"></iconify-icon>
                            Tăng công nợ
                        </button>
                    </div>
                </div>

                {{-- Add payment form block inside modal --}}
                <div id="ov-add-payment-block" class="hidden" style="background:#f5f3ff; border:1px solid #ddd6fe; border-radius:12px; padding:12px; margin-bottom:8px;">
                    <form id="ov-add-payment-form" method="POST" style="display:flex; flex-direction:column; gap:10px;">
                        @csrf
                        <div style="display:grid; grid-template-columns:1fr 1.2fr; gap:8px;">
                            <div>
                                <label style="font-size:11px; font-weight:600; color:#4b5563; display:block; margin-bottom:3px;">Ngày</label>
                                <input type="date" name="payment_date" value="{{ date('Y-m-d') }}" required
                                    style="width:100%; padding:6px 10px; border:1px solid #cbd5e0; border-radius:6px; font-size:12px; box-sizing:border-box;">
                            </div>
                            <div>
                                <label style="font-size:11px; font-weight:600; color:#4b5563; display:block; margin-bottom:3px;">Số tiền thu (₫)</label>
                                <input type="text" name="amount" inputmode="numeric" required placeholder="Nhập số tiền"
                                    oninput="formatPositiveCommaCurrencyInput(this)"
                                    style="width:100%; padding:6px 10px; border:1px solid #cbd5e0; border-radius:6px; font-size:12px; box-sizing:border-box;">
                            </div>
                        </div>
                        <div>
                            <label style="font-size:11px; font-weight:600; color:#4b5563; display:block; margin-bottom:3px;">Hình thức</label>
                            <select name="payment_method" style="width:100%; padding:6px 10px; border:1px solid #cbd5e0; border-radius:6px; font-size:12px; background:white;">
                                <option value="cash">Tiền mặt</option>
                                <option value="transfer" selected>Chuyển khoản</option>
                                <option value="other">Khác</option>
                            </select>
                        </div>
                        <div>
                            <label style="font-size:11px; font-weight:600; color:#4b5563; display:block; margin-bottom:3px;">Liên kết đơn hàng (Tùy chọn)</label>
                            <select name="order_id" id="ov-add-payment-order" style="width:100%; padding:6px 10px; border:1px solid #cbd5e0; border-radius:6px; font-size:12px; background:white;">
                                <option value="">-- Không liên kết đơn cụ thể (Cấn trừ chung) --</option>
                            </select>
                        </div>
                        <div>
                            <label style="font-size:11px; font-weight:600; color:#4b5563; display:block; margin-bottom:3px;">Ghi chú</label>
                            <input type="text" name="note" placeholder="Ghi chú (nếu có)"
                                style="width:100%; padding:6px 10px; border:1px solid #cbd5e0; border-radius:6px; font-size:12px; box-sizing:border-box;">
                        </div>
                        <div style="display:flex; gap:6px; margin-top:4px;">
                            <button type="submit" style="flex:1; padding:6px; border:none; border-radius:6px; background:#7c3aed; color:#fff; font-size:11px; font-weight:600; cursor:pointer;">
                                Lưu thanh toán
                            </button>
                            <button type="button" onclick="document.getElementById('ov-add-payment-block').classList.add('hidden')"
                                style="padding:6px 12px; border:1px solid #d1d5db; border-radius:6px; background:#fff; color:#4b5563; font-size:11px; font-weight:600; cursor:pointer;">
                                Hủy
                            </button>
                        </div>
                    </form>
                </div>

                {{-- Add debt adjustment form block inside modal (separated Subtract vs Add via toggleOvAdjustmentBlock) --}}
                <div id="ov-add-adjustment-block" class="hidden" style="background:#fffbeb; border:1px solid #fde68a; border-radius:12px; padding:12px; margin-bottom:8px;">
                    <form id="ov-add-adjustment-form" method="POST" style="display:flex; flex-direction:column; gap:10px;">
                        @csrf
                        <input type="hidden" name="payment_method" value="adjustment">
                        <input type="hidden" id="ov-adj-direction" name="adjustment_direction" value="subtract">
                        <div id="ov-adj-block-title" style="font-size:11.5px; font-weight:700; color:#b45309;">Giảm công nợ (-)</div>
                        <div style="display:grid; grid-template-columns:1fr 1.2fr; gap:8px;">
                            <div>
                                <label id="ov-adj-date-label" style="font-size:11px; font-weight:600; color:#92400e; display:block; margin-bottom:3px;">Ngày</label>
                                <input type="date" name="payment_date" value="{{ date('Y-m-d') }}" required
                                    style="width:100%; padding:6px 10px; border:1px solid #fcd34d; border-radius:6px; font-size:12px; box-sizing:border-box;">
                            </div>
                            <div>
                                <label id="ov-adj-amount-label" style="font-size:11px; font-weight:600; color:#92400e; display:block; margin-bottom:3px;">Số tiền giảm (₫)</label>
                                <input type="text" id="ov-adj-amount" name="amount" inputmode="numeric" required placeholder="Nhập số tiền"
                                    oninput="formatPositiveCommaCurrencyInput(this)"
                                    style="width:100%; padding:6px 10px; border:1px solid #fcd34d; border-radius:6px; font-size:12px; box-sizing:border-box;">
                            </div>
                        </div>
                        <div>
                            <label id="ov-adj-order-label" style="font-size:11px; font-weight:600; color:#92400e; display:block; margin-bottom:3px;">Liên kết đơn hàng (Tùy chọn)</label>
                            <select name="order_id" id="ov-add-adjustment-order" style="width:100%; padding:6px 10px; border:1px solid #fcd34d; border-radius:6px; font-size:12px; background:white;">
                                <option value="">-- Không liên kết đơn cụ thể --</option>
                            </select>
                        </div>
                        <div>
                            <label id="ov-adj-note-label" style="font-size:11px; font-weight:600; color:#92400e; display:block; margin-bottom:3px;">Lý do</label>
                            <input type="text" id="ov-adj-note" name="note" placeholder="Hỗ trợ VC, bảo hành, hàng lỗi..."
                                style="width:100%; padding:6px 10px; border:1px solid #fcd34d; border-radius:6px; font-size:12px; box-sizing:border-box;">
                        </div>
                        <div style="display:flex; gap:6px; margin-top:4px;">
                            <button id="ov-adj-submit-btn" type="submit" style="flex:1; padding:6px; border:none; border-radius:6px; background:#d97706; color:#fff; font-size:11px; font-weight:600; cursor:pointer;">
                                Lưu giảm công nợ
                            </button>
                            <button type="button" onclick="document.getElementById('ov-add-adjustment-block').classList.add('hidden')"
                                style="padding:6px 12px; border:1px solid #d1d5db; border-radius:6px; background:#fff; color:#4b5563; font-size:11px; font-weight:600; cursor:pointer;">
                                Hủy
                            </button>
                        </div>
                    </form>
                </div>

                {{-- Filter payments --}}
                <div style="display:flex; gap:6px; align-items:center; margin-bottom:8px; margin-top:8px;">
                    <div style="font-size:11px; font-weight:600; color:#4b5563;">Lọc ngày:</div>
                    <input type="date" id="ov-payment-filter-date" style="flex:1; padding:5px 8px; border:1px solid #cbd5e0; border-radius:6px; font-size:11px; outline:none; height:28px; box-sizing:border-box;">
                    <button type="button" onclick="filterOvPayments()" style="background:#4f46e5; color:#fff; border:none; padding:5px 12px; border-radius:6px; font-size:11px; font-weight:600; cursor:pointer; height:28px; display:flex; align-items:center; justify-content:center;">Lọc</button>
                    <button type="button" onclick="clearOvPaymentsFilter()" style="background:#f3f4f6; color:#4b5563; border:1px solid #cbd5e0; padding:5px 12px; border-radius:6px; font-size:11px; font-weight:600; cursor:pointer; height:28px; display:flex; align-items:center; justify-content:center;">Xóa</button>
                </div>

                {{-- Payments list --}}
                <div style="display:none; background:#f8fafc; border-radius:12px; padding:12px; border:1px solid #f1f5f9; flex-direction:column; gap:10px; max-height:300px; overflow-y:auto;" id="ov-payments-list"></div>
                <div id="ov-payments-pagination" style="display:flex; justify-content:center; gap:4px; margin-top:8px;"></div>
                <div id="ov-no-payments" style="display:none; text-align:center; padding:30px; color:#94a3b8; font-size:12px; background:#f8fafc; border-radius:12px; border:1px solid #f1f5f9;">
                    <iconify-icon icon="lucide:coins" style="font-size:24px;"></iconify-icon>
                    <div style="margin-top:6px;">Khách hàng chưa có đợt thanh toán nào hoặc không khớp bộ lọc</div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- ===== EDIT CUSTOMER PAYMENT MODAL ===== --}}
<div id="edit-cust-payment-backdrop" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.4); z-index:2000;"
    onclick="closeEditCustPayment()"></div>
<div id="edit-cust-payment-modal" style="display:none; position:fixed; top:50%; left:50%; transform:translate(-50%,-50%);
           width:min(420px,95vw); background:#fff; border-radius:16px;
           box-shadow:0 20px 60px rgba(0,0,0,0.3); z-index:2001; overflow:hidden;">
    <div style="background:linear-gradient(135deg,#7c3aed,#6d28d9); padding:18px 24px; display:flex; align-items:center; justify-content:space-between;">
        <div style="display:flex; align-items:center; gap:10px;">
            <div style="background:rgba(255,255,255,0.2); border-radius:8px; padding:8px; display:flex;">
                <iconify-icon icon="lucide:edit-3" style="font-size:18px; color:#fff;"></iconify-icon>
            </div>
            <div style="font-size:15px; font-weight:700; color:#fff;">Sửa đợt thanh toán</div>
        </div>
        <button onclick="closeEditCustPayment()"
            style="background:rgba(255,255,255,0.15); border:none; border-radius:8px; width:30px; height:30px; cursor:pointer; display:flex; align-items:center; justify-content:center;">
            <iconify-icon icon="lucide:x" style="font-size:15px; color:#fff;"></iconify-icon>
        </button>
    </div>
    <form id="edit-cust-payment-form" method="POST"
        style="padding:20px 24px; display:flex; flex-direction:column; gap:14px;">
        @csrf
        @method('PUT')
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
            <div>
                <label style="font-size:12px; font-weight:600; color:#374151; display:block; margin-bottom:5px;">Ngày <span style="color:#ef4444;">*</span></label>
                <input id="ecp-date" type="date" name="payment_date" required
                    style="width:100%; padding:9px 12px; border:1.5px solid #d1d5db; border-radius:8px; font-size:13px; outline:none; box-sizing:border-box;">
            </div>
            <div>
                <label style="font-size:12px; font-weight:600; color:#374151; display:block; margin-bottom:5px;">Số tiền (₫) <span style="color:#ef4444;">*</span></label>
                <input id="ecp-amount" type="text" name="amount" inputmode="numeric" required placeholder="Nhập số tiền"
                    oninput="formatPositiveCommaCurrencyInput(this)"
                    style="width:100%; padding:9px 12px; border:1.5px solid #d1d5db; border-radius:8px; font-size:13px; outline:none; box-sizing:border-box;">
            </div>
        </div>
        <div>
            <label style="font-size:12px; font-weight:600; color:#374151; display:block; margin-bottom:5px;">Hình thức / Loại</label>
            <select id="ecp-method" name="payment_method" onchange="toggleEcpDirection()"
                style="width:100%; padding:9px 12px; border:1.5px solid #d1d5db; border-radius:8px; font-size:13px; outline:none; box-sizing:border-box; background:white;">
                <option value="cash">💵 Tiền mặt</option>
                <option value="transfer">🏦 Chuyển khoản</option>
                <option value="adjustment">⚖️ Đối trừ công nợ</option>
                <option value="discount">🏷️ Chiết khấu tháng (CK)</option>
                <option value="other">📋 Khác</option>
            </select>
        </div>
        <div id="ecp-direction-wrap" style="display:none;">
            <label style="font-size:12px; font-weight:600; color:#374151; display:block; margin-bottom:5px;">Hướng đối trừ</label>
            <select id="ecp-direction" name="adjustment_direction"
                style="width:100%; padding:9px 12px; border:1.5px solid #d1d5db; border-radius:8px; font-size:13px; outline:none; box-sizing:border-box; background:white;">
                <option value="subtract">Trừ công nợ (-) — Hỗ trợ VC, bảo hành, lỗi...</option>
                <option value="add">Cộng thêm công nợ (+) — Cộng tiền PVC, phụ phí...</option>
            </select>
        </div>

        <div>
            <label style="font-size:12px; font-weight:600; color:#374151; display:block; margin-bottom:5px;">Ghi chú</label>
            <input id="ecp-note" type="text" name="note" placeholder="Ghi chú (nếu có)"
                style="width:100%; padding:9px 12px; border:1.5px solid #d1d5db; border-radius:8px; font-size:13px; outline:none; box-sizing:border-box;">
        </div>
        <div style="display:flex; gap:10px; padding-top:4px;">
            <button type="submit"
                style="flex:1; padding:10px; border:none; border-radius:8px; background:linear-gradient(135deg,#7c3aed,#6d28d9); color:#fff; font-size:13px; font-weight:600; cursor:pointer;">
                Lưu thay đổi
            </button>
            <button type="button" onclick="closeEditCustPayment()"
                style="padding:10px 18px; border:1.5px solid #d1d5db; border-radius:8px; background:#fff; color:#374151; font-size:13px; font-weight:600; cursor:pointer;">
                Hủy
            </button>
        </div>
    </form>
</div>

<style>
@keyframes ov-spin { from{transform:rotate(0deg)} to{transform:rotate(360deg)} }
@media(max-width:600px){
    #ov-stats-grid { grid-template-columns: repeat(2,1fr) !important; }
}
</style>

<script>
const ovStatusColors = {
    draft:         { bg:'#f1f5f9', text:'#64748b' },
    pending:       { bg:'#fef9c3', text:'#854d0e' },
    transferred:   { bg:'#dbeafe', text:'#1d4ed8' },
    in_production: { bg:'#ede9fe', text:'#6d28d9' },
    completed:     { bg:'#dcfce7', text:'#15803d' },
    cancelled:     { bg:'#fee2e2', text:'#b91c1c' },
};

function ovFmt(n) {
    if (!n && n !== 0) return '0';
    return Number(n).toLocaleString('vi-VN');
}

let currentOverviewId = null;
let currentOverviewCode = null;
let currentOverviewName = null;
let currentOverviewPage = 1;
let currentOverviewFilterDate = '';

function openCustomerOverview(id, code, name) {
    currentOverviewId = id;
    currentOverviewCode = code;
    currentOverviewName = name;
    currentOverviewPage = 1;
    currentOverviewFilterDate = '';
    
    // Reset date input value if it exists
    const dateInput = document.getElementById('ov-payment-filter-date');
    if (dateInput) dateInput.value = '';

    loadCustomerOverviewData(id, 1, '');
}

function filterOvPayments() {
    const dateVal = document.getElementById('ov-payment-filter-date').value;
    currentOverviewFilterDate = dateVal;
    currentOverviewPage = 1;
    loadCustomerOverviewData(currentOverviewId, 1, dateVal);
}

function clearOvPaymentsFilter() {
    const dateInput = document.getElementById('ov-payment-filter-date');
    if (dateInput) dateInput.value = '';
    currentOverviewFilterDate = '';
    currentOverviewPage = 1;
    loadCustomerOverviewData(currentOverviewId, 1, '');
}

function loadCustomerOverviewData(id, page, filterDate) {
    const backdrop = document.getElementById('customer-overview-backdrop');
    const modal    = document.getElementById('customer-overview-modal');
    const loading  = document.getElementById('ov-loading');
    const content  = document.getElementById('ov-content');

    document.getElementById('ov-name').textContent = currentOverviewName || 'Đang tải...';
    document.getElementById('ov-code').textContent = currentOverviewCode || '...';

    backdrop.style.display = 'block';
    modal.style.display    = 'block';
    loading.style.display  = 'block';
    content.style.display  = 'none';

    // Hide add payment block on opening
    document.getElementById('ov-add-payment-block').classList.add('hidden');
    document.getElementById('ov-toggle-add-payment').classList.remove('hidden');

    let url = `/customers/${id}/overview?payment_page=${page}`;
    if (filterDate) {
        url += `&payment_date=${filterDate}`;
    }

    fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(r => r.json())
        .then(data => {
            loading.style.display = 'none';
            content.style.display = 'block';
            if (data.customer) {
                document.getElementById('ov-name').textContent = data.customer.name || '—';
                document.getElementById('ov-code').textContent = data.customer.customer_code || '—';
            }
            renderCustomerOverview(data);
            renderPaymentsPagination(data.payments_pagination);
        })
        .catch(() => {
            loading.style.display = 'none';
            content.style.display = 'block';
            content.innerHTML = '<div style="text-align:center;color:#ef4444;padding:40px;">Không thể tải dữ liệu.</div>';
        });
}

function renderPaymentsPagination(pagination) {
    const container = document.getElementById('ov-payments-pagination');
    if (!pagination || pagination.last_page <= 1) {
        container.innerHTML = '';
        return;
    }
    
    let html = '';
    for (let i = 1; i <= pagination.last_page; i++) {
        const activeStyle = i === pagination.current_page 
            ? 'background:#4f46e5;color:#fff;font-weight:bold;' 
            : 'background:#fff;color:#4b5563;border:1px solid #cbd5e0;';
            
        html += `<button type="button" onclick="changeOverviewPage(${i})" style="width:24px;height:24px;border-radius:4px;font-size:10px;cursor:pointer;display:flex;align-items:center;justify-content:center;${activeStyle}">${i}</button>`;
    }
    container.innerHTML = html;
}

function changeOverviewPage(page) {
    currentOverviewPage = page;
    loadCustomerOverviewData(currentOverviewId, page, currentOverviewFilterDate);
}

function closeCustomerOverview() {
    document.getElementById('customer-overview-backdrop').style.display = 'none';
    document.getElementById('customer-overview-modal').style.display    = 'none';
}

function formatPositiveCommaCurrencyInput(inputEl) {
    if (!inputEl) return;
    const raw = String(inputEl.value ?? '');
    const selStart = inputEl.selectionStart ?? raw.length;
    const digitsBeforeCursor = raw.slice(0, selStart).replace(/\D/g, '').length;
    const digits = raw.replace(/\D/g, '');
    const formatted = digits === '' ? '' : digits.replace(/\B(?=(\d{3})+(?!\d))/g, ',');

    inputEl.value = formatted;

    if (document.activeElement === inputEl && typeof inputEl.setSelectionRange === 'function') {
        let pos = 0;
        if (digitsBeforeCursor > 0) {
            let count = 0;
            for (let i = 0; i < formatted.length; i++) {
                if (/\d/.test(formatted[i])) count++;
                if (count === digitsBeforeCursor) {
                    pos = i + 1;
                    break;
                }
            }
        }
        try { inputEl.setSelectionRange(pos, pos); } catch (e) {}
    }
}

function toggleOvAdjustmentBlock(direction) {
    const block = document.getElementById('ov-add-adjustment-block');
    const payBlock = document.getElementById('ov-add-payment-block');
    const dirEl = document.getElementById('ov-adj-direction');
    if (!block || !dirEl) return;
    if (payBlock) payBlock.classList.add('hidden');

    const isSameAndOpen = !block.classList.contains('hidden') && dirEl.value === direction;
    if (isSameAndOpen) {
        block.classList.add('hidden');
        return;
    }

    const isAdd = direction === 'add';
    dirEl.value = isAdd ? 'add' : 'subtract';
    block.style.background = isAdd ? '#fff1f2' : '#fffbeb';
    block.style.borderColor = isAdd ? '#fecdd3' : '#fde68a';

    const titleEl = document.getElementById('ov-adj-block-title');
    if (titleEl) {
        titleEl.style.color = isAdd ? '#be123c' : '#b45309';
        titleEl.textContent = isAdd ? 'Tăng công nợ (+)' : 'Giảm công nợ (-)';
    }
    const amtLabel = document.getElementById('ov-adj-amount-label');
    if (amtLabel) amtLabel.textContent = isAdd ? 'Số tiền tăng (₫)' : 'Số tiền giảm (₫)';
    const noteEl = document.getElementById('ov-adj-note');
    if (noteEl) noteEl.placeholder = isAdd ? 'Cộng thêm tiền PVC, phụ phí...' : 'Hỗ trợ VC, bảo hành, hàng lỗi...';
    const submitBtn = document.getElementById('ov-adj-submit-btn');
    if (submitBtn) {
        submitBtn.style.background = isAdd ? '#e11d48' : '#d97706';
        submitBtn.textContent = isAdd ? 'Lưu tăng công nợ' : 'Lưu giảm công nợ';
    }
    const amtEl = document.getElementById('ov-adj-amount');
    if (amtEl) amtEl.value = '';
    block.classList.remove('hidden');
}

function toggleEcpDirection() {
    const methodEl = document.getElementById('ecp-method');
    const wrap = document.getElementById('ecp-direction-wrap');
    const dirEl = document.getElementById('ecp-direction');
    if (!methodEl || !wrap || !dirEl) return;
    const isAdj = methodEl.value === 'adjustment';
    wrap.style.display = isAdj ? 'block' : 'none';
    dirEl.disabled = !isAdj;
}

function openEditCustPayment(customerId, pmt) {
    const actionUrl = `/customers/${customerId}/payments/${pmt.id}`;
    document.getElementById('edit-cust-payment-form').action = actionUrl;
    document.getElementById('ecp-date').value = pmt.payment_date;
    const numAmt = Number(pmt.amount || 0);
    const effectiveMethod = (pmt.payment_method !== 'discount' && numAmt < 0) ? 'adjustment' : (pmt.payment_method || 'transfer');
    const ecpAmt = document.getElementById('ecp-amount');
    ecpAmt.value = (pmt.amount !== null && pmt.amount !== undefined && pmt.amount !== '') ? String(Math.round(Math.abs(numAmt))) : '';
    formatPositiveCommaCurrencyInput(ecpAmt);
    document.getElementById('ecp-method').value = effectiveMethod;
    const ecpDir = document.getElementById('ecp-direction');
    if (ecpDir) {
        ecpDir.value = numAmt < 0 ? 'add' : 'subtract';
    }
    toggleEcpDirection();
    document.getElementById('ecp-note').value = pmt.note || '';

    document.getElementById('edit-cust-payment-backdrop').style.display = 'block';
    document.getElementById('edit-cust-payment-modal').style.display = 'block';
}

function closeEditCustPayment() {
    document.getElementById('edit-cust-payment-backdrop').style.display = 'none';
    document.getElementById('edit-cust-payment-modal').style.display = 'none';
}

function renderCustomerOverview(data) {
    const cust = data.customer || {};

    // Customer status & market group
    const statusEl = document.getElementById('ov-status-badge');
    if (statusEl) {
        const st = cust.status || 'Đang đặt hàng';
        statusEl.textContent = st;
        let stClass = 'bg-neutral-100 text-neutral-600 border-neutral-200';
        if (st === 'Đang đặt hàng') stClass = 'bg-emerald-50 text-emerald-700 border-emerald-200';
        else if (st === 'Không đặt GERVIN') stClass = 'bg-rose-50 text-rose-700 border-rose-200';
        else if (st === 'Khách hàng mới tiềm năng') stClass = 'bg-blue-50 text-blue-700 border-blue-200';
        else if (st === 'Tạm dừng hợp tác') stClass = 'bg-amber-50 text-amber-700 border-amber-200';
        statusEl.className = `px-2.5 py-1 rounded text-xs font-bold border ${stClass}`;
    }

    const mgEl = document.getElementById('ov-market-group-badge');
    if (mgEl) {
        if (cust.market_group && cust.market_group.name) {
            mgEl.innerHTML = `<iconify-icon icon="solar:users-group-two-rounded-bold"></iconify-icon> ${cust.market_group.name}`;
            mgEl.style.display = 'inline-flex';
        } else {
            mgEl.style.display = 'none';
        }
    }

    // Google Maps link
    const mapLinkEl = document.getElementById('ov-map-link');
    if (mapLinkEl) {
        if (cust.latitude && cust.longitude) {
            mapLinkEl.innerHTML = `<a href="https://www.google.com/maps?q=${cust.latitude},${cust.longitude}" target="_blank" class="inline-flex items-center gap-1 text-primary-600 hover:text-primary-800 font-semibold bg-white px-2.5 py-1 rounded-md border border-neutral-200 shadow-sm"><iconify-icon icon="solar:map-point-wave-bold" class="text-red-500 text-sm"></iconify-icon> Xem vị trí Google Maps (${Number(cust.latitude).toFixed(4)}, ${Number(cust.longitude).toFixed(4)})</a>`;
        } else {
            mapLinkEl.innerHTML = '<span class="text-neutral-400 italic">Chưa có toạ độ GPS</span>';
        }
    }

    // Basic & Market fields
    const fullAddr = [cust.address, cust.ward, cust.province].filter(Boolean).join(', ');
    document.getElementById('ov-phone').textContent = cust.phone || '—';
    document.getElementById('ov-address').textContent = fullAddr || (cust.address || '—');
    document.getElementById('ov-partner').textContent = cust.partner_competitors || '—';
    document.getElementById('ov-workshop').textContent = cust.workshop_scale || '—';
    document.getElementById('ov-personality').textContent = cust.personality || '—';
    document.getElementById('ov-debt-limit').textContent = cust.debt_limit ? ovFmt(cust.debt_limit) + '₫' : '—';
    document.getElementById('ov-policy').textContent = cust.policy || '—';

    // Proposals & Feedback
    document.getElementById('ov-feedback').textContent = cust.feedback || 'Chưa có ghi nhận phản ánh';
    document.getElementById('ov-cust-proposal').textContent = cust.customer_proposal || 'Chưa có đề xuất từ khách hàng';
    document.getElementById('ov-sale-proposal').textContent = cust.sale_proposal || 'Chưa có kế hoạch đề xuất';

    // Photos Gallery in Overview
    const photosSection = document.getElementById('ov-photos-section');
    const photosGrid    = document.getElementById('ov-photos-grid');
    const photosCount   = document.getElementById('ov-photos-count');
    if (photosSection && photosGrid) {
        let photos = cust.photos || [];
        if (typeof photos === 'string') {
            try { photos = JSON.parse(photos); } catch(e) { photos = []; }
        }
        if (Array.isArray(photos) && photos.length > 0) {
            photosSection.style.display = 'block';
            if (photosCount) photosCount.textContent = `${photos.length} hình ảnh`;
            photosGrid.innerHTML = photos.map((p, idx) => {
                const src = p.startsWith('http') || p.startsWith('/') ? p : '/' + p;
                const safeName = (cust.name || '').replace(/'/g, "\\'");
                return `
                    <div class="relative group w-20 h-20 rounded-xl overflow-hidden border border-neutral-300 shadow-sm shrink-0 bg-neutral-100 cursor-pointer"
                         onclick="openImageLightbox('${src}', '${safeName} - Ảnh ${idx + 1}')">
                        <img src="${src}" class="w-full h-full object-cover group-hover:scale-105 transition-transform">
                        <div class="absolute inset-0 bg-black/10 group-hover:bg-transparent transition-colors"></div>
                    </div>
                `;
            }).join('');
        } else {
            photosSection.style.display = 'none';
            photosGrid.innerHTML = '';
        }
    }

    const statusLabels = {
        draft:'Nháp', pending:'Chờ xử lý', transferred:'Chuyển sản xuất',
        in_production:'Đang sản xuất', completed:'Hoàn thành', cancelled:'Đã hủy'
    };

    // Store customer orders in window scope for edit payment modal
    window.lastCustomerOrders = data.customer_orders || [];
    const ovOrderOptionsHtml = '<option value="">-- Không liên kết đơn cụ thể (Cấn trừ chung) --</option>' + 
        window.lastCustomerOrders.map(o => `<option value="${o.id}">${o.order_code} (${ovFmt(o.total_amount)}₫)</option>`).join('');
    const ovAddOrderSelect = document.getElementById('ov-add-payment-order');
    if (ovAddOrderSelect) {
        const urlParams = new URLSearchParams(window.location.search);
        const targetOrderId = urlParams.get('order_id');
        ovAddOrderSelect.innerHTML = '<option value="">-- Không liên kết đơn cụ thể (Cấn trừ chung) --</option>' + 
            window.lastCustomerOrders.map(o => `<option value="${o.id}" ${targetOrderId == o.id ? 'selected' : ''}>${o.order_code} (${ovFmt(o.total_amount)}₫)</option>`).join('');
    }
    const ovAddAdjOrderSelect = document.getElementById('ov-add-adjustment-order');
    if (ovAddAdjOrderSelect) {
        ovAddAdjOrderSelect.innerHTML = ovOrderOptionsHtml;
    }

    // Stat cards
    const cards = [
        { label:'Tổng đơn hàng', value: data.total_orders,                  icon:'lucide:shopping-bag',      bg:'#ede9fe', iconColor:'#7c3aed' },
        { label:'Tổng giá trị',  value: ovFmt(data.total_amount) + '₫',     icon:'lucide:circle-dollar-sign', bg:'#dbeafe', iconColor:'#1d4ed8' },
        { label:'Đã thanh toán', value: ovFmt(data.total_paid) + '₫',        icon:'lucide:check-circle',       bg:'#dcfce7', iconColor:'#15803d' },
        { label:'Còn nợ',        value: ovFmt(data.total_debt) + '₫',        icon:'lucide:alert-circle',
          bg: data.total_debt > 0 ? '#fee2e2' : '#f0fdf4',
          iconColor: data.total_debt > 0 ? '#b91c1c' : '#15803d' },
    ];
    document.getElementById('ov-stats-grid').innerHTML = cards.map(s => `
        <div style="background:#f8fafc; border-radius:12px; padding:16px; display:flex; flex-direction:column; gap:8px;">
            <div style="width:36px; height:36px; background:${s.bg}; border-radius:8px; display:flex; align-items:center; justify-content:center;">
                <iconify-icon icon="${s.icon}" style="color:${s.iconColor}; font-size:18px;"></iconify-icon>
            </div>
            <div style="font-size:11px; color:#64748b; font-weight:500;">${s.label}</div>
            <div style="font-size:16px; font-weight:700; color:#0f172a;">${s.value}</div>
        </div>
    `).join('');

    // Status tags
    const statusHtml = Object.entries(data.status_counts || {}).map(([s, cnt]) => {
        const c = ovStatusColors[s] || { bg:'#f1f5f9', text:'#64748b' };
        return `<span style="background:${c.bg}; color:${c.text}; padding:4px 12px; border-radius:999px; font-size:11px; font-weight:600;">${statusLabels[s]||s}: ${cnt}</span>`;
    }).join('');
    document.getElementById('ov-status-grid').innerHTML = statusHtml || '<span style="color:#94a3b8;font-size:12px;">Chưa có đơn hàng</span>';

    // Orders table
    const tbody = document.getElementById('ov-orders-tbody');
    const noOv  = document.getElementById('ov-no-orders');
    if (!data.recent_orders || data.recent_orders.length === 0) {
        tbody.innerHTML = '';
        noOv.style.display = 'block';
    } else {
        noOv.style.display = 'none';
        tbody.innerHTML = data.recent_orders.map(o => {
            const c = ovStatusColors[o.status] || { bg:'#f1f5f9', text:'#64748b' };
            return `<tr style="border-bottom:1px solid #f1f5f9;">
                <td style="padding:9px 10px;">
                    <a href="/orders/${o.id}" target="_blank" style="color:#6366f1;font-weight:600;text-decoration:none;">${o.order_code||'—'}</a>
                </td>
                <td style="padding:9px 10px; font-weight:500; color:#334155;">${o.customer_name || '—'}</td>
                <td style="padding:9px 10px; color:#374151;">${o.order_date ? String(o.order_date).substr(0,10) : '—'}</td>
                <td style="padding:9px 10px; text-align:right; color:#0f172a;">${ovFmt(o.total_amount)}₫</td>
                <td style="padding:9px 10px; text-align:center;">
                    <span style="background:${c.bg}; color:${c.text}; padding:3px 10px; border-radius:999px; font-size:10px; font-weight:600; white-space:nowrap;">${o.status_label}</span>
                </td>
            </tr>`;
        }).join('');
    }

    // Set Action URL for Add Payment & Adjustment Forms
    document.getElementById('ov-add-payment-form').action = '/customers/' + data.customer.id + '/payments';
    const ovAdjForm = document.getElementById('ov-add-adjustment-form');
    if (ovAdjForm) ovAdjForm.action = '/customers/' + data.customer.id + '/payments';



    // Populate Payments list
    const pList = document.getElementById('ov-payments-list');
    const noPayments = document.getElementById('ov-no-payments');
    if (!data.payments || data.payments.length === 0) {
        pList.innerHTML = '';
        pList.style.display = 'none';
        noPayments.style.display = 'block';
    } else {
        noPayments.style.display = 'none';
        pList.style.display = 'flex';
        pList.innerHTML = data.payments.map(p => {
            const amtNum = Number(p.amount) || 0;
            const methodColor = p.payment_method === 'cash' 
                ? 'background:#dcfce7;color:#15803d;' 
                : (p.payment_method === 'transfer'
                    ? 'background:#dbeafe;color:#2563eb;'
                    : (p.payment_method === 'discount'
                        ? 'background:#fef3c7;color:#b45309;'
                        : ((p.payment_method === 'adjustment' || amtNum < 0)
                            ? (amtNum < 0 ? 'background:#ffe4e6;color:#be123c;' : 'background:#ffedd5;color:#c2410c;')
                            : 'background:#f3f4f6;color:#4b5563;')));
            
            const orderLink = p.order_code 
                ? `<div style="font-size:10px;color:#4f46e5;margin-top:2px;">Liên kết: <strong>${p.order_code}</strong></div>` 
                : '';
                
            const noteStr = p.note ? `<div style="font-size:10px;color:#6b7280;margin-top:2px;">${p.note}</div>` : '';
            
            const pDataJson = JSON.stringify(p).replace(/"/g, '&quot;');
            const amtColor = amtNum < 0 ? '#dc2626' : (p.payment_method === 'discount' ? '#b45309' : (p.payment_method === 'adjustment' ? '#c2410c' : '#059669'));
            const amtText = (amtNum >= 0 ? (p.payment_method === 'discount' || p.payment_method === 'adjustment' ? '-' : '+') : '+') + ovFmt(Math.abs(amtNum)) + '₫';
            
            return `
                <div style="background:#fff; border:1px solid #e2e8f0; border-radius:8px; padding:10px; display:flex; align-items:start; justify-content:space-between; gap:10px;">
                    <div style="flex:1; min-w-0;">
                        <div style="display:flex; align-items:center; gap:6px;">
                            <span style="font-size:11px; font-weight:600; color:#374151;">${p.payment_date_formatted}</span>
                            <span style="font-size:9px; padding:1px 5px; border-radius:4px; font-weight:600; ${methodColor}">${p.payment_method_label}</span>
                        </div>
                        <div style="font-size:13px; font-weight:700; color:${amtColor}; margin-top:2px;">${amtText}</div>
                        ${orderLink}
                        ${noteStr}
                        <div style="font-size:9px; color:#9ca3af; margin-top:2px;">Người tạo: ${p.creator_name}</div>
                    </div>
                    <div style="display:flex; gap:4px;">
                        <button type="button" onclick="openEditCustPayment(${data.customer.id}, ${pDataJson})" style="border:none; background:none; color:#9ca3af; cursor:pointer; padding:2px; font-size:14px;" class="hover:text-primary-600">
                            <iconify-icon icon="lucide:edit-2"></iconify-icon>
                        </button>
                        <form method="POST" action="/customers/${data.customer.id}/payments/${p.id}" onsubmit="return confirm('Xóa đợt thanh toán này?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" style="border:none; background:none; color:#9ca3af; cursor:pointer; padding:2px; font-size:14px;" class="hover:text-danger-600">
                                <iconify-icon icon="lucide:trash-2"></iconify-icon>
                            </button>
                        </form>
                    </div>
                </div>
            `;
        }).join('');
    }
}

function toggleCustomerStaff(customerId) {
    const moreDiv = document.getElementById('customer-staff-more-' + customerId);
    const expandBtn = document.getElementById('staff-expand-btn-' + customerId);
    if (!moreDiv) return;
    
    const isHidden = moreDiv.classList.contains('hidden');
    if (isHidden) {
        moreDiv.classList.remove('hidden');
        if (expandBtn) expandBtn.classList.add('hidden');
    } else {
        moreDiv.classList.add('hidden');
        if (expandBtn) expandBtn.classList.remove('hidden');
    }
}

// Auto open modal on redirect with overview_id param
document.addEventListener('DOMContentLoaded', function () {
    const urlParams = new URLSearchParams(window.location.search);
    const overviewId = urlParams.get('overview_id');
    if (overviewId) {
        window.location.href = `/customers/${overviewId}`;
        const createMgEl = document.getElementById("create_market_group_ids");
        if (createMgEl && !createMgEl.tomselect) {
            new TomSelect(createMgEl, {
                plugins: ["remove_button"],
                maxOptions: null,
                placeholder: "Chọn một hoặc nhiều nhóm...",
                dropdownParent: "body"
            });
        }
    }
});

function openCustomerHistoryModal(customerId, customerName, customerCode) {
    document.getElementById('history_modal_customer_title').textContent = (customerCode ? `[${customerCode}] ` : '') + customerName;
    const loading = document.getElementById('customer-history-loading');
    const empty = document.getElementById('customer-history-empty');
    const timeline = document.getElementById('customer-history-timeline');
    const countEl = document.getElementById('customer-history-total-count');

    loading.classList.remove('hidden');
    empty.classList.add('hidden');
    timeline.classList.add('hidden');
    timeline.innerHTML = '';

    openModal('customer-history-modal');

    fetch(`/customers/${customerId}/histories`)
        .then(res => res.json())
        .then(data => {
            loading.classList.add('hidden');
            if (!data.histories || data.histories.length === 0) {
                empty.classList.remove('hidden');
                countEl.textContent = '0 lần chỉnh sửa';
                return;
            }

            countEl.textContent = `${data.histories.length} lần chỉnh sửa`;
            timeline.classList.remove('hidden');

            data.histories.forEach((h, idx) => {
                const item = document.createElement('div');
                item.className = 'p-4 rounded-xl border border-neutral-200 bg-white shadow-2xs hover:border-neutral-300 transition';

                const photosHtml = (h.photos && h.photos.length > 0)
                    ? `<div class="mt-2.5 flex items-center gap-2 flex-wrap">` +
                        h.photos.map(p => {
                            const src = (p.startsWith('http') || p.startsWith('/')) ? p : '/' + p;
                            return `<img src="${src}" class="w-14 h-14 rounded-lg border border-neutral-200 object-cover cursor-pointer hover:scale-105 transition-transform" onclick="openImageLightbox('${src}', 'Ảnh ngày ${h.created_at}')">`;
                        }).join('') +
                      `</div>`
                    : '';

                const mapsHtml = (h.latitude && h.longitude)
                    ? `<a href="https://www.google.com/maps?q=${h.latitude},${h.longitude}" target="_blank" class="inline-flex items-center gap-1 text-[11px] text-primary-600 hover:text-primary-800 bg-primary-50 px-2 py-0.5 rounded border border-primary-200">
                        <iconify-icon icon="solar:map-point-wave-bold" class="text-rose-500"></iconify-icon> GPS (${Number(h.latitude).toFixed(3)}, ${Number(h.longitude).toFixed(3)})
                       </a>`
                    : '';

                let changesHtml = '';
                if (h.changes && Array.isArray(h.changes) && h.changes.length > 0) {
                    changesHtml = `<div class="bg-neutral-50 rounded-lg p-2.5 my-2 border border-neutral-100 text-xs space-y-1">` +
                        h.changes.map(ch => `
                            <div>
                                <span class="font-bold text-neutral-600">${ch.label || ch.field}:</span>
                                ${ch.old ? `<span class="line-through text-neutral-400 mx-1">${ch.old}</span> →` : ''}
                                <span class="font-semibold text-emerald-700 ml-1">${ch.new || '(Trống)'}</span>
                            </div>
                        `).join('') +
                    `</div>`;
                }

                item.innerHTML = `
                    <div class="flex items-start justify-between gap-3 border-b border-neutral-100 pb-2.5 mb-2">
                        <div class="flex items-center gap-2.5">
                            <span class="w-7 h-7 rounded-lg bg-amber-50 text-amber-700 flex items-center justify-center font-bold text-xs shrink-0">
                                #${data.histories.length - idx}
                            </span>
                            <div>
                                <div class="text-xs font-bold text-neutral-800 flex items-center gap-2">
                                    <span>${h.created_at}</span>
                                    <span class="text-[11px] text-neutral-400 font-normal">(${h.diff})</span>
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold ${h.action === 'created' ? 'bg-blue-50 text-blue-700 border border-blue-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200'}">
                                        ${h.action === 'created' ? 'Tạo mới' : 'Cập nhật'}
                                    </span>
                                </div>
                                <div class="text-[11px] text-neutral-500 mt-0.5">
                                    Thực hiện bởi: <strong class="text-neutral-700">${h.user_name}</strong>
                                </div>
                            </div>
                        </div>
                        <div>${mapsHtml}</div>
                    </div>

                    ${h.note ? `<div class="bg-amber-50/80 border border-amber-200 text-amber-900 rounded-lg p-2 text-xs mb-2"><strong>Ghi chú:</strong> ${h.note}</div>` : ''}
                    ${changesHtml}
                    ${h.summary && !changesHtml ? `<div class="text-xs text-neutral-600 italic mb-2">${h.summary}</div>` : ''}
                    ${photosHtml}
                `;
                timeline.appendChild(item);
            });
        })
        .catch(err => {
            loading.classList.add('hidden');
            empty.classList.remove('hidden');
            empty.innerHTML = `<div class="text-danger-500 text-xs font-semibold">Lỗi khi tải lịch sử: ${err.message}</div>`;
        });
}

// Khởi tạo TomSelect cho ô lọc khách hàng và nhóm thị trường
document.addEventListener("DOMContentLoaded", function() {
    if (typeof TomSelect !== "undefined") {
        const filterCustomerEl = document.getElementById("filter_customer_id");
        if (filterCustomerEl && !filterCustomerEl.tomselect) {
            new TomSelect(filterCustomerEl, {
                placeholder: "🔍 Tìm nhanh theo mã hoặc tên khách hàng...",
                allowEmptyOption: true,
                maxOptions: null,
                dropdownParent: "body",
                plugins: ["clear_button"],
                searchField: ["text", "value"]
            });
        }

        const createMgEl = document.getElementById("create_market_group_ids");
        if (createMgEl && !createMgEl.tomselect) {
            new TomSelect(createMgEl, {
                plugins: ["remove_button"],
                maxOptions: null,
                placeholder: "Chọn một hoặc nhiều nhóm...",
                dropdownParent: "body"
            });
        }
    }
});

function toggleCustomerRetail(checkbox, customerId) {
    const wasChecked = !checkbox.checked;
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
    
    fetch(`/customers/${customerId}/toggle-retail`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
            'Accept': 'application/json'
        }
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            const label = document.querySelector(`.retail-label-${customerId}`);
            if (label) {
                label.textContent = data.is_retail ? 'Khách lẻ' : 'Đại lý';
                label.className = `text-[11px] font-semibold retail-label-${customerId} ` + (data.is_retail ? 'text-amber-700 font-bold' : 'text-neutral-400');
            }
            const editBtn = document.querySelector(`.customer-edit-btn[data-id="${customerId}"]`);
            if (editBtn) {
                editBtn.setAttribute('data-is-retail', data.is_retail ? '1' : '0');
            }
            let badge = document.getElementById(`cust-retail-badge-${customerId}`);
            if (data.is_retail) {
                if (!badge) {
                    const nameContainer = checkbox.closest('tr')?.querySelector('td:nth-child(3) .flex');
                    if (nameContainer) {
                        badge = document.createElement('span');
                        badge.id = `cust-retail-badge-${customerId}`;
                        badge.className = 'inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200';
                        badge.textContent = 'Khách lẻ';
                        nameContainer.prepend(badge);
                    }
                }
            } else {
                if (badge) {
                    badge.remove();
                }
            }
        } else {
            checkbox.checked = wasChecked;
            alert(data.message || 'Không thể cập nhật trạng thái khách lẻ.');
        }
    })
    .catch(err => {
        checkbox.checked = wasChecked;
        alert('Lỗi kết nối khi cập nhật khách lẻ.');
    });
}

function toggleCustomerSpecial(checkbox, customerId) {
    const wasChecked = !checkbox.checked;
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

    fetch(`/customers/${customerId}/toggle-special`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
            'Accept': 'application/json'
        }
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            const label = document.querySelector(`.special-label-${customerId}`);
            if (label) {
                label.textContent = data.is_special ? 'Đặc biệt' : 'Thường';
                label.className = `text-[11px] font-semibold special-label-${customerId} ` + (data.is_special ? 'text-purple-700 font-bold' : 'text-neutral-400');
            }
            const editBtn = document.querySelector(`.customer-edit-btn[data-id="${customerId}"]`);
            if (editBtn) {
                editBtn.setAttribute('data-is-special', data.is_special ? '1' : '0');
            }
            let badge = document.getElementById(`cust-special-badge-${customerId}`);
            if (data.is_special) {
                if (!badge) {
                    const nameContainer = checkbox.closest('tr')?.querySelector('td:nth-child(3) .flex');
                    if (nameContainer) {
                        badge = document.createElement('span');
                        badge.id = `cust-special-badge-${customerId}`;
                        badge.className = 'inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-purple-50 text-purple-700 border border-purple-200';
                        badge.textContent = 'Đặc biệt';
                        nameContainer.appendChild(badge);
                    }
                }
            } else if (badge) {
                badge.remove();
            }
        } else {
            checkbox.checked = wasChecked;
            alert(data.message || 'Không thể cập nhật trạng thái khách đặc biệt.');
        }
    })
    .catch(() => {
        checkbox.checked = wasChecked;
        alert('Lỗi kết nối khi cập nhật khách đặc biệt.');
    });
}
</script>

<style>
select.tomselected {
    display: none !important;
}
.ts-wrapper.form-select {
    padding: 0 !important;
    border: none !important;
    background-image: none !important;
}
.ts-dropdown,
body > .ts-dropdown {
    z-index: 10000050 !important;
    max-height: 220px !important;
    overflow-y: auto !important;
    border-radius: 8px !important;
}
#create-customer-modal [data-modal-content] {
    max-height: 95vh !important;
    display: flex !important;
    flex-direction: column !important;
    overflow: hidden !important;
}
</style>

{{-- Modal Import Khách hàng & Công nợ chốt ngày --}}
@if(auth()->user()->can('add customer') || auth()->user()->can('edit customer') || auth()->user()->hasRole('Admin'))
<x-modal name="import-customer-debt-modal" maxWidth="2xl">
    <div class="px-6 py-4 border-b border-neutral-200 flex items-center justify-between bg-white">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center text-xl">
                <iconify-icon icon="solar:file-send-bold-duotone"></iconify-icon>
            </div>
            <div>
                <h5 class="font-bold text-base text-neutral-800 m-0">Import Khách hàng &amp; Công nợ chốt ngày</h5>
                <p class="text-xs text-neutral-500 m-0 mt-0.5">Đồng bộ công nợ đến ngày chốt từ file Excel và lưu mốc đối soát</p>
            </div>
        </div>
        <button type="button" onclick="closeModal('import-customer-debt-modal')" class="text-neutral-400 hover:text-neutral-600 text-2xl leading-none">&times;</button>
    </div>

    <form method="POST" action="{{ route('customers.import') }}" enctype="multipart/form-data"
        onsubmit="const btn = this.querySelector('button[type=submit]'); btn.disabled = true; btn.innerHTML = '<iconify-icon icon=&quot;lucide:loader-2&quot; class=&quot;animate-spin text-base&quot;></iconify-icon> Đang import...';">
        @csrf
        <div class="p-6 space-y-4">
            <div id="import-debt-mode-banner" class="rounded-xl bg-emerald-50 border border-emerald-200 p-3.5 text-xs text-emerald-900 space-y-1">
                <div class="font-bold flex items-center gap-1.5">
                    <iconify-icon icon="solar:shield-check-bold" class="text-base text-emerald-600"></iconify-icon>
                    <span id="import-debt-mode-title">Quy tắc đồng bộ công nợ khi Import:</span>
                </div>
                <ul class="list-disc pl-5 m-0 space-y-0.5 text-emerald-800">
                    <li id="import-debt-mode-desc">
                        @if(auth()->user()->can('edit customer') || auth()->user()->hasRole('Admin'))
                            <strong>Khách hàng đã có trên phần mềm:</strong> Tự động cập nhật công nợ tính đến cuối ngày chốt bằng đúng số trong file Excel, rồi cộng thêm đơn &amp; trừ thanh toán phát sinh <em>sau ngày chốt</em> (nếu không có phát sinh sau chốt thì Công nợ cuối = đúng số file).
                        @else
                            <strong>Khách hàng đã có trên phần mềm:</strong> Công nợ hiện tại được <strong>GIỮ NGUYÊN 100%</strong>, chỉ lưu thêm mốc công nợ chốt ngày để đối soát.
                        @endif
                    </li>
                    <li><strong>Khách hàng chưa có trên phần mềm:</strong> Tự động tạo mới với Mã KH, Tên KH và Nhóm thị trường (<code>A, B, C, CT, D, E, NO XAU...</code>).</li>
                    <li>Hỗ trợ trực tiếp file Excel nhiều sheet dạng <em>CÔNG NỢ T11.2026 / Theo dõi CN hàng ngày tháng</em> (tự bỏ qua dòng tổng cộng / tiêu đề nhóm).</li>
                </ul>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">
                        Ngày chốt công nợ trong file <span class="text-danger-600">*</span>
                    </label>
                    @php
                        $defaultImportSnapshotDate = now()->subMonth()->endOfMonth()->format('Y-m-d');
                    @endphp
                    <input type="date" name="snapshot_date" id="import_snapshot_date"
                        value="{{ $defaultImportSnapshotDate }}" required
                        class="form-control rounded-xl border-neutral-300 text-sm font-bold text-neutral-800">
                    <div class="flex items-center gap-1.5 mt-1.5 flex-wrap">
                        <button type="button" onclick="document.getElementById('import_snapshot_date').value = '2026-12-31'"
                            class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200">
                            31/12/2026
                        </button>
                        <button type="button" onclick="document.getElementById('import_snapshot_date').value = '{{ now()->subMonth()->endOfMonth()->format('Y-m-d') }}'"
                            class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-neutral-100 hover:bg-neutral-200 text-neutral-700 border border-neutral-200">
                            Cuối tháng trước
                        </button>
                        <button type="button" onclick="document.getElementById('import_snapshot_date').value = '{{ now()->format('Y-m-d') }}'"
                            class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-neutral-100 hover:bg-neutral-200 text-neutral-700 border border-neutral-200">
                            Hôm nay
                        </button>
                    </div>
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label class="form-label font-semibold text-xs text-neutral-700 m-0">
                            Chọn file Excel / CSV <span class="text-danger-600">*</span>
                        </label>
                        <a href="{{ route('customers.import-template') }}" class="text-xs font-semibold text-indigo-600 hover:underline flex items-center gap-1">
                            <iconify-icon icon="solar:download-minimalistic-bold"></iconify-icon>
                            Tải file mẫu
                        </a>
                    </div>
                    <input type="file" name="file" accept=".xlsx,.xls,.csv" required
                        class="form-control rounded-xl border-neutral-300 text-xs py-2">
                    <div class="text-[11px] text-neutral-500 mt-1">
                        Cột chuẩn: <strong>MÃ KH | TÊN KH | NHÓM KH | CÔNG NỢ | ĐỊNH MỨC CN</strong>
                    </div>
                </div>
            </div>

            <div class="space-y-2.5 bg-neutral-50 border border-neutral-200 rounded-xl p-3.5 text-xs">
                <label class="flex items-start gap-2.5 cursor-pointer select-none">
                    <input type="checkbox" name="init_new_customer_debt" value="1" checked
                        class="mt-0.5 rounded border-neutral-300 text-indigo-600 focus:ring-indigo-500 w-4 h-4">
                    <div>
                        <span class="font-bold text-neutral-800 block">Khởi tạo công nợ cho khách hàng tạo mới</span>
                        <span class="text-neutral-500">Nếu KH chưa từng có trên phần mềm, đặt công nợ ban đầu bằng số nợ chốt trong file (khách cũ giữ nguyên). Bỏ chọn nếu muốn KH mới tạo có công nợ = 0₫.</span>
                    </div>
                </label>

                @if(auth()->user()->can('edit customer') || auth()->user()->hasRole('Admin'))
                <label class="flex items-start gap-2.5 cursor-pointer select-none pt-1 border-t border-neutral-200">
                    <input type="checkbox" name="sync_existing_debt" id="import_sync_existing_debt" value="1" checked
                        onchange="updateImportDebtBanner()"
                        class="mt-0.5 rounded border-neutral-300 text-indigo-600 focus:ring-indigo-500 w-4 h-4">
                    <div>
                        <span class="font-bold text-neutral-800 block">Đồng bộ Công nợ hiện tại theo số chốt trong file (cho cả khách đã có)</span>
                        <span class="text-neutral-500">Đặt công nợ tính đến cuối ngày chốt bằng đúng số trong file Excel (tự cộng đơn &amp; trừ thanh toán phát sinh <strong>sau</strong> ngày chốt nếu có), đồng thời tính lại sổ công nợ theo ngày. Bỏ chọn nếu chỉ muốn lưu mốc đối soát.</span>
                    </div>
                </label>

                <label class="flex items-start gap-2.5 cursor-pointer select-none pt-1 border-t border-neutral-200">
                    <input type="checkbox" name="reset_missing_customers_debt" id="import_reset_missing_debt" value="1"
                        class="mt-0.5 rounded border-neutral-300 text-rose-600 focus:ring-rose-500 w-4 h-4">
                    <div>
                        <span class="font-bold text-neutral-800 block">Đưa công nợ tại ngày chốt của khách KHÔNG có trong file Excel về 0₫</span>
                        <span class="text-neutral-500">Tùy chọn: nếu trên phần mềm còn khách dư / trùng mã không nằm trong file Excel, bật mục này để tổng công nợ tại ngày chốt trên phần mềm khớp đúng 100% với tổng file Excel.</span>
                    </div>
                </label>
                @endif

                <label class="flex items-start gap-2.5 cursor-pointer select-none">
                    <input type="checkbox" name="update_existing_info" value="1" checked
                        class="mt-0.5 rounded border-neutral-300 text-indigo-600 focus:ring-indigo-500 w-4 h-4">
                    <div>
                        <span class="font-bold text-neutral-800 block">Đồng bộ Tên KH, Nhóm thị trường &amp; Định mức CN cho khách đã có</span>
                        <span class="text-neutral-500">Cập nhật nhóm (<code>NHOM CT, A, B, C, D, E, NO XAU</code>) và định mức theo file nếu có thay đổi.</span>
                    </div>
                </label>
            </div>

            <div>
                <label class="form-label font-semibold text-xs text-neutral-700 mb-1 block">Ghi chú đợt đối soát (tùy chọn)</label>
                <input type="text" name="note" placeholder="VD: Chốt công nợ tháng 11/2026 từ file kế toán"
                    class="form-control rounded-xl border-neutral-300 text-xs">
            </div>
        </div>

        <div class="px-6 py-4 border-t border-neutral-200 bg-neutral-50/70 flex items-center justify-between flex-wrap gap-2.5">
            @if(auth()->user()->can('edit customer') || auth()->user()->hasRole('Admin'))
            <button type="button" onclick="submitApplySnapshotDebtForm()"
                class="btn bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-300 px-3.5 py-2 text-xs rounded-xl font-semibold flex items-center gap-1.5"
                title="Cập nhật công nợ hiện tại bằng số chốt đối với khách hàng chưa phát sinh đơn hàng hoặc thanh toán sau ngày chốt">
                <iconify-icon icon="solar:refresh-circle-bold" class="text-base text-amber-600"></iconify-icon>
                <span>Chuyển nợ chốt cho KH chưa phát sinh</span>
            </button>
            @endif
            <div class="flex items-center gap-2.5 ml-auto">
                <button type="button" onclick="closeModal('import-customer-debt-modal')" class="btn btn-neutral px-4 py-2 text-xs rounded-xl font-semibold">Hủy</button>
                <button type="submit" class="btn bg-indigo-600 hover:bg-indigo-700 text-white px-5 py-2 text-xs rounded-xl font-semibold flex items-center gap-1.5 shadow-sm">
                    <iconify-icon icon="solar:upload-minimalistic-bold" class="text-base"></iconify-icon>
                    Bắt đầu Import &amp; Lưu đối soát
                </button>
            </div>
        </div>
    </form>
    @if(auth()->user()->can('edit customer') || auth()->user()->hasRole('Admin'))
    <form id="applySnapshotDebtForm" method="POST" action="{{ route('customers.apply-snapshot-debt') }}" class="hidden">
        @csrf
        <input type="hidden" name="snapshot_date" id="apply_snapshot_date_hidden" value="{{ now()->subMonth()->endOfMonth()->format('Y-m-d') }}">
    </form>
    <script>
        function updateImportDebtBanner() {
            const cb = document.getElementById('import_sync_existing_debt');
            const desc = document.getElementById('import-debt-mode-desc');
            if (!cb || !desc) return;
            if (cb.checked) {
                desc.innerHTML = '<strong>Khách hàng đã có trên phần mềm:</strong> Tự động cập nhật công nợ tính đến cuối ngày chốt bằng đúng số trong file Excel, rồi cộng thêm đơn &amp; trừ thanh toán phát sinh <em>sau ngày chốt</em> (nếu không có phát sinh sau chốt thì Công nợ cuối = đúng số file).';
            } else {
                desc.innerHTML = '<strong>Khách hàng đã có trên phần mềm:</strong> Công nợ hiện tại được <strong>GIỮ NGUYÊN 100%</strong>, chỉ lưu thêm mốc công nợ chốt ngày để đối soát.';
            }
        }

        function submitApplySnapshotDebtForm() {
            const dateInput = document.getElementById('import_snapshot_date');
            const snapDate = dateInput ? dateInput.value : '2026-11-30';
            if (!snapDate) {
                alert('Vui lòng chọn ngày chốt công nợ.');
                return;
            }
            const parts = snapDate.split('-');
            const disp = parts.length === 3 ? `${parts[2]}/${parts[1]}/${parts[0]}` : snapDate;
            if (!confirm(`Chuyển công nợ hiện tại về công nợ chốt ngày ${disp} cho toàn bộ khách hàng chưa thêm đơn hàng hoặc thanh toán sau ngày ${disp}?`)) {
                return;
            }
            document.getElementById('apply_snapshot_date_hidden').value = snapDate;
            document.getElementById('applySnapshotDebtForm').submit();
        }
    </script>
    @endif
</x-modal>
@endif

@if(auth()->user()->can('edit customer') || auth()->user()->hasRole('Admin'))
{{-- ===== MODAL ĐỒNG BỘ CHIẾT KHẤU THÁNG TỪ CHÍNH SÁCH KH ===== --}}
<x-modal name="sync-monthly-discount-modal" maxWidth="7xl">
    <div style="display: flex; flex-direction: column; max-height: 90vh; overflow: hidden;">
    <div class="px-6 py-4 border-b border-neutral-200 flex items-center justify-between bg-violet-50/60" style="flex-shrink: 0;">
        <div class="flex items-center gap-2.5">
            <div class="w-9 h-9 rounded-xl bg-violet-100 text-violet-700 flex items-center justify-center">
                <iconify-icon icon="lucide:sparkles" class="text-lg"></iconify-icon>
            </div>
            <div>
                <h5 class="font-bold text-base text-neutral-800 m-0">Đồng bộ Chiết khấu tháng từ ghi chú Chính sách KH</h5>
                <p class="text-xs text-neutral-500 m-0 mt-0.5">Tự động đọc nội dung Sale đã ghi để bóc tách mốc doanh số &amp; % chiết khấu tháng — xem trước và chỉnh sửa trước khi lưu hàng loạt.</p>
            </div>
        </div>
        <button type="button" onclick="closeModal('sync-monthly-discount-modal')" class="text-neutral-400 hover:text-neutral-700 text-2xl leading-none">&times;</button>
    </div>

    <div class="p-5 space-y-4" style="flex: 1 1 auto; min-height: 0; display: flex; flex-direction: column; overflow: hidden;">
        {{-- Loading --}}
        <div id="sync-ck-loading" class="py-12 text-center">
            <iconify-icon icon="lucide:loader-2" class="text-3xl text-violet-600 animate-spin inline-block"></iconify-icon>
            <div class="text-xs text-neutral-500 mt-2 font-medium">Đang quét danh sách khách hàng và phân tích chính sách...</div>
        </div>

        {{-- Body --}}
        <div id="sync-ck-content" style="display: none; flex: 1 1 auto; min-height: 0; flex-direction: column; gap: 12px; overflow: hidden;">
            {{-- Thống kê & Bộ lọc trong modal --}}
            <div class="flex items-center justify-between flex-wrap gap-2" style="flex-shrink: 0;">
                <div class="flex items-center flex-wrap gap-1.5" id="sync-ck-tabs">
                    <button type="button" data-sync-tab="parsed" onclick="setSyncCkTab('parsed')"
                        class="sync-ck-tab-btn px-3 py-1.5 rounded-lg text-xs font-semibold border transition cursor-pointer bg-violet-600 text-white border-violet-600">
                        Nhận diện được (<span id="sync-cnt-parsed">0</span>)
                    </button>
                    <button type="button" data-sync-tab="needs_review" onclick="setSyncCkTab('needs_review')"
                        class="sync-ck-tab-btn px-3 py-1.5 rounded-lg text-xs font-semibold border transition cursor-pointer bg-white text-neutral-600 border-neutral-200 hover:bg-neutral-50">
                        Cần rà soát (<span id="sync-cnt-review">0</span>)
                    </button>
                    <button type="button" data-sync-tab="existing" onclick="setSyncCkTab('existing')"
                        class="sync-ck-tab-btn px-3 py-1.5 rounded-lg text-xs font-semibold border transition cursor-pointer bg-white text-neutral-600 border-neutral-200 hover:bg-neutral-50">
                        Đã có CK tháng (<span id="sync-cnt-existing">0</span>)
                    </button>
                    <button type="button" data-sync-tab="all" onclick="setSyncCkTab('all')"
                        class="sync-ck-tab-btn px-3 py-1.5 rounded-lg text-xs font-semibold border transition cursor-pointer bg-white text-neutral-600 border-neutral-200 hover:bg-neutral-50">
                        Tất cả có ghi chú (<span id="sync-cnt-all">0</span>)
                    </button>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    <label class="inline-flex items-center gap-1.5 text-xs text-neutral-600 font-medium cursor-pointer select-none bg-neutral-50 border border-neutral-200 rounded-lg px-2.5 py-1.5">
                        <input type="checkbox" id="sync-ck-hide-existing" checked onchange="renderSyncCkTable()" class="rounded text-violet-600 border-neutral-300 w-3.5 h-3.5">
                        <span>Ẩn khách đã cài sẵn CK tháng</span>
                    </label>
                    <div class="relative">
                        <iconify-icon icon="solar:magnifer-linear" class="absolute left-2.5 top-1/2 -translate-y-1/2 text-neutral-400 text-sm"></iconify-icon>
                        <input type="text" id="sync-ck-search" oninput="renderSyncCkTable()"
                            placeholder="Tìm mã, tên KH, ghi chú..."
                            class="form-control form-control-sm rounded-lg border-neutral-300 pl-8 pr-3 text-xs w-56">
                    </div>
                </div>
            </div>

            {{-- Bảng xem trước --}}
            <div class="border border-neutral-200 rounded-xl overflow-hidden" style="flex: 1 1 auto; min-height: 0; display: flex; flex-direction: column;">
                <div class="scroll-sm" style="flex: 1 1 auto; min-height: 180px; max-height: calc(90vh - 250px); overflow-y: auto; overflow-x: auto;">
                    <table class="table sm-table mb-0 w-full">
                        <thead class="sticky top-0 bg-neutral-100 z-10 shadow-2xs" style="position: sticky; top: 0; z-index: 10; background-color: #f3f4f6;">
                            <tr>
                                <th class="w-10 text-center">
                                    <input type="checkbox" id="sync-ck-select-all" onchange="toggleSelectAllSyncCk(this.checked)"
                                        class="rounded text-violet-600 border-neutral-300 w-4 h-4 cursor-pointer" title="Chọn / Bỏ chọn tất cả dòng đang hiển thị">
                                </th>
                                <th class="w-52">Khách hàng</th>
                                <th class="min-w-[260px]">Ghi chú chính sách (Sale đã nhập)</th>
                                <th class="min-w-[270px]">Mốc Chiết khấu tháng sẽ áp dụng</th>
                                <th class="w-40 text-center">Trạng thái</th>
                            </tr>
                        </thead>
                        <tbody id="sync-ck-tbody"></tbody>
                    </table>
                </div>
            </div>

            <div class="flex items-center justify-between text-xs text-neutral-500 flex-wrap gap-2" style="flex-shrink: 0;">
                <div>
                    Mẹo: Khách đã nhận diện sẵn được tự động tick chọn (trừ khách đã cài sẵn CK tháng trước đó). Bạn có thể sửa trực tiếp số tiền mốc / % hoặc bấm <strong>+ Mốc</strong> ngay trên từng dòng.
                </div>
                <div class="font-semibold text-violet-700" id="sync-ck-selected-summary" style="color: #6d28d9;">Đang chọn: 0 khách hàng</div>
            </div>
        </div>
    </div>

    <div class="px-6 py-4 border-t border-neutral-200 bg-neutral-50/80 flex items-center justify-between flex-wrap gap-3" style="flex-shrink: 0;">
        <button type="button" onclick="loadSyncMonthlyDiscountPreview()" class="btn bg-white border border-neutral-300 hover:bg-neutral-100 text-neutral-700 text-xs px-3 py-2 rounded-xl font-semibold flex items-center gap-1.5">
            <iconify-icon icon="lucide:refresh-cw" class="text-sm"></iconify-icon>
            <span>Quét lại</span>
        </button>
        <div class="flex items-center gap-2.5">
            <button type="button" onclick="closeModal('sync-monthly-discount-modal')" class="btn btn-neutral px-4 py-2 text-xs rounded-xl font-semibold">Đóng</button>
            <button type="button" id="sync-ck-submit-btn" onclick="submitSyncMonthlyDiscount()"
                class="btn text-white px-5 py-2 text-xs rounded-xl font-semibold flex items-center gap-1.5 shadow-sm"
                style="background-color: #7c3aed; color: #ffffff; border: none;">
                <iconify-icon icon="lucide:check-check" class="text-base"></iconify-icon>
                <span id="sync-ck-submit-label">Lưu đồng bộ (0 KH)</span>
            </button>
        </div>
    </div>
    </div>
</x-modal>
@endif

{{-- ===== MODAL XUẤT GỘP EXCEL CHI TIẾT CÔNG NỢ ===== --}}
<x-modal name="export-bulk-ledgers-modal" maxWidth="xl">
    @php
        $bulkDefaultMonth = $discountMonth ?? now()->format('Y-m');
        $bulkDefaultPreset = (!empty($dateMode) && $dateMode !== 'all') ? $dateMode : 'this_month';
        if (!empty($startDate) && !empty($endDate)) {
            $bulkDefaultStart = \Carbon\Carbon::parse($startDate)->format('Y-m-d');
            $bulkDefaultEnd   = \Carbon\Carbon::parse($endDate)->format('Y-m-d');
        } else {
            $bulkMonthCarbon  = \Carbon\Carbon::parse($bulkDefaultMonth . '-01');
            $bulkDefaultStart = $bulkMonthCarbon->copy()->startOfMonth()->format('Y-m-d');
            $bulkDefaultEnd   = $bulkMonthCarbon->copy()->endOfMonth()->format('Y-m-d');
            if ($bulkDefaultMonth === now()->format('Y-m')) {
                $bulkDefaultPreset = 'this_month';
            } elseif ($bulkDefaultMonth === now()->subMonthNoOverflow()->format('Y-m')) {
                $bulkDefaultPreset = 'last_month';
            } else {
                $bulkDefaultPreset = 'custom';
            }
        }
    @endphp
    <div class="px-6 py-4 border-b border-neutral-200 flex items-center justify-between">
        <div class="flex items-center gap-2.5">
            <span class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center">
                <iconify-icon icon="solar:documents-bold" class="text-lg"></iconify-icon>
            </span>
            <div>
                <h5 class="font-semibold text-base text-neutral-900">Xuất gộp Excel Chi tiết công nợ</h5>
                <p class="text-[11px] text-neutral-500">Gộp sổ chi tiết từng khách vào chung 1 file (.xlsx)</p>
            </div>
        </div>
        <button type="button" onclick="closeModal('export-bulk-ledgers-modal')" class="text-secondary-light hover:text-neutral-700 text-xl leading-none">&times;</button>
    </div>
    <form action="{{ route('customers.ledgers.export') }}" method="GET" id="exportBulkLedgersForm">
        @php
            $renderBulkHidden = function($data, $prefix = '') use (&$renderBulkHidden) {
                foreach ($data as $k => $v) {
                    $name = $prefix === '' ? (string) $k : $prefix . '[' . $k . ']';
                    if (is_array($v)) {
                        $renderBulkHidden($v, $name);
                    } elseif ($v !== null && $v !== '') {
                        echo '<input type="hidden" name="' . e($name) . '" value="' . e((string) $v) . '">';
                    }
                }
            };
            $renderBulkHidden(request()->except(['page', 'ledger_period_mode', 'ledger_date_preset', 'ledger_month', 'ledger_start_date', 'ledger_end_date', 'skip_empty']));
        @endphp
        <div class="p-6 space-y-4">
            <div class="rounded-xl bg-blue-50/80 border border-blue-200 px-3.5 py-2.5 text-xs text-blue-900 flex items-start gap-2.5">
                <iconify-icon icon="solar:info-circle-bold" class="text-base text-blue-600 shrink-0 mt-0.5"></iconify-icon>
                <div>
                    Đang áp dụng bộ lọc hiện tại: <strong>{{ number_format($totalCustomersCount) }} khách hàng</strong>.
                    File xuất gồm 2 sheet: <strong>Tong_hop</strong> (liên kết công thức) và <strong>Chi_tiet_cong_no</strong> (nối tiếp từng sổ chi tiết).
                </div>
            </div>

            <div>
                <label class="form-label font-semibold text-xs text-neutral-700 mb-2 block">Chọn kỳ sao kê sổ chi tiết</label>
                <x-date-filter
                    presetName="ledger_date_preset"
                    startName="ledger_start_date"
                    endName="ledger_end_date"
                    :preset="$bulkDefaultPreset"
                    :startDate="$bulkDefaultStart"
                    :endDate="$bulkDefaultEnd"
                    :standalone="false"
                    formId="exportBulkLedgersForm"
                    prefix="bulk_ledger_df"
                    :showAll="true"
                    class="w-full"
                />
            </div>

            <label class="flex items-center gap-2.5 text-xs text-neutral-700 cursor-pointer pt-1">
                <input type="checkbox" name="skip_empty" value="1" class="rounded border-neutral-300 text-blue-600 focus:ring-blue-500">
                <span>Bỏ qua khách không có phát sinh trong kỳ &amp; công nợ bằng 0</span>
            </label>
        </div>
        <div class="px-6 py-3.5 bg-neutral-50 border-t border-neutral-200 flex items-center justify-end gap-2 rounded-b-2xl">
            <button type="button" onclick="closeModal('export-bulk-ledgers-modal')" class="btn btn-neutral btn-sm px-4 py-2 rounded-lg text-xs font-semibold">Đóng</button>
            <button type="submit" onclick="setTimeout(() => closeModal('export-bulk-ledgers-modal'), 200)"
                class="btn bg-blue-600 hover:bg-blue-700 text-white btn-sm px-4 py-2 rounded-lg text-xs font-semibold flex items-center gap-1.5 shadow-sm">
                <iconify-icon icon="solar:download-minimalistic-bold" class="text-base"></iconify-icon>
                <span>Tải xuống Excel gộp</span>
            </button>
        </div>
    </form>
</x-modal>

<script>
function toggleCustomerUtilitiesMenu(event) {
    if (event) event.stopPropagation();
    const menu = document.getElementById('customer-utilities-menu');
    const btn = document.getElementById('customer-utilities-btn');
    const chevron = document.getElementById('customer-utilities-chevron');
    if (!menu) return;
    const isHidden = menu.classList.contains('hidden');
    menu.classList.toggle('hidden', !isHidden);
    if (btn) btn.setAttribute('aria-expanded', isHidden ? 'true' : 'false');
    if (chevron) chevron.classList.toggle('rotate-180', isHidden);
}

function closeCustomerUtilitiesMenu() {
    const menu = document.getElementById('customer-utilities-menu');
    const btn = document.getElementById('customer-utilities-btn');
    const chevron = document.getElementById('customer-utilities-chevron');
    if (menu) menu.classList.add('hidden');
    if (btn) btn.setAttribute('aria-expanded', 'false');
    if (chevron) chevron.classList.remove('rotate-180');
}

document.addEventListener('click', function (e) {
    const wrapper = document.getElementById('customer-utilities-wrapper');
    if (wrapper && !wrapper.contains(e.target)) {
        closeCustomerUtilitiesMenu();
    }
});

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        closeCustomerUtilitiesMenu();
    }
});

function toggleBulkLedgerPeriodInputs() {
    const mode = document.querySelector('#exportBulkLedgersForm input[name="ledger_period_mode"]:checked')?.value || 'month';
    const monthWrap = document.getElementById('bulkLedgerMonthWrap');
    const rangeWrap = document.getElementById('bulkLedgerRangeWrap');
    if (monthWrap) monthWrap.classList.toggle('hidden', mode !== 'month');
    if (rangeWrap) rangeWrap.classList.toggle('hidden', mode !== 'range');
}
</script>

{{-- ===== IMAGE LIGHTBOX MODAL ===== --}}
<div id="image-lightbox-modal" class="hidden fixed inset-0 z-[3000] bg-black/85 backdrop-blur-sm flex flex-col items-center justify-center p-4" onclick="closeImageLightbox()">
    <div class="relative max-w-4xl max-h-[92vh] flex flex-col items-center" onclick="event.stopPropagation()">
        <button type="button" onclick="closeImageLightbox()"
                class="absolute -top-12 right-0 text-white/80 hover:text-white bg-neutral-900/70 rounded-full p-2 hover:bg-neutral-900 transition flex items-center justify-center shadow-lg">
            <iconify-icon icon="lucide:x" class="text-2xl"></iconify-icon>
        </button>
        <img id="image-lightbox-img" src="" alt="Customer Photo" class="max-h-[82vh] max-w-full rounded-xl shadow-2xl border border-white/20 object-contain bg-black">
        <div id="image-lightbox-caption" class="mt-3 text-white/90 text-xs md:text-sm font-medium bg-neutral-900/80 px-4 py-1.5 rounded-full border border-white/10 max-w-xl text-center truncate"></div>
    </div>
</div>

<script>
function updateCustomerQueryParam(key, value) {
    const url = new URL(window.location.href);
    if (value) {
        url.searchParams.set(key, value);
    } else {
        url.searchParams.delete(key);
    }
    url.searchParams.delete('page');
    window.location.href = url.toString();
}

function submitBulkApplyDiscountForm() {
    if (!confirm('Xác nhận chốt chiết khấu tháng {{ $discountMonthLabel }} cho {{ $eligibleDiscountCount }} khách hàng đủ điều kiện?\nTổng tiền giảm trừ công nợ: {{ number_format($eligibleDiscountTotal, 0, ',', '.') }}₫')) {
        return;
    }
    document.getElementById('bulkApplyDiscountForm')?.submit();
}

function toggleModalNoOrderCustom(val) {
    const customWrap = document.getElementById('modal_no_order_custom_wrap');
    const valInput = document.getElementById('modal_no_order_value');
    const unitSelect = document.getElementById('modal_no_order_unit');
    const isCustom = val === 'custom';

    if (customWrap) {
        customWrap.classList.toggle('hidden', !isCustom);
        customWrap.classList.toggle('flex', isCustom);
    }
    if (valInput) valInput.disabled = !isCustom;
    if (unitSelect) unitSelect.disabled = !isCustom;
}

function toggleNoOrderSort() {
    const currentSort = @json($sortBy ?? '');
    const nextSort = currentSort === 'no_order_desc'
        ? 'no_order_asc'
        : (currentSort === 'no_order_asc' ? '' : 'no_order_desc');
    updateCustomerQueryParam('sort', nextSort);
}

// ===== ĐỒNG BỘ CHIẾT KHẤU THÁNG TỪ CHÍNH SÁCH KH =====
let syncCkRows = [];
let syncCkActiveTab = 'parsed';

function escapeSyncHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function formatSyncVnd(val) {
    const num = Math.round(Number(val) || 0);
    return num > 0 ? num.toLocaleString('vi-VN') : '';
}

function parseSyncAmountInput(str) {
    const digits = String(str ?? '').replace(/[^\d]/g, '');
    return digits ? parseInt(digits, 10) : 0;
}

function openSyncMonthlyDiscountModal() {
    openModal('sync-monthly-discount-modal');
    loadSyncMonthlyDiscountPreview();
}

async function loadSyncMonthlyDiscountPreview() {
    const loadingEl = document.getElementById('sync-ck-loading');
    const contentEl = document.getElementById('sync-ck-content');
    if (loadingEl) loadingEl.style.display = 'block';
    if (contentEl) contentEl.style.display = 'none';

    try {
        const res = await fetch('{{ route("customers.sync-monthly-discount.preview") }}', {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await res.json();
        if (!res.ok || !data.success) {
            throw new Error(data.message || 'Không thể tải danh sách đồng bộ.');
        }

        syncCkRows = (data.rows || []).map(r => {
            const initialTiers = (r.parsed_tiers && r.parsed_tiers.length > 0)
                ? r.parsed_tiers.map(t => ({ min_amount: Number(t.min_amount) || 0, percent: Number(t.percent) || 0 }))
                : ((r.existing_tiers && r.existing_tiers.length > 0)
                    ? r.existing_tiers.map(t => ({ min_amount: Number(t.min_amount) || 0, percent: Number(t.percent) || 0 }))
                    : [{ min_amount: 0, percent: 0 }]);

            return {
                ...r,
                edit_tiers: initialTiers,
                checked: r.status === 'parsed' && !r.has_existing && initialTiers.some(t => t.min_amount > 0 && t.percent > 0),
            };
        });

        const parsedOnly = syncCkRows.filter(r => r.status === 'parsed').length;
        const reviewOnly = syncCkRows.filter(r => r.status === 'needs_review').length;
        const existingOnly = syncCkRows.filter(r => r.has_existing).length;

        document.getElementById('sync-cnt-parsed').textContent = parsedOnly;
        document.getElementById('sync-cnt-review').textContent = reviewOnly;
        document.getElementById('sync-cnt-existing').textContent = existingOnly;
        document.getElementById('sync-cnt-all').textContent = syncCkRows.length;

        syncCkActiveTab = parsedOnly > 0 ? 'parsed' : (reviewOnly > 0 ? 'needs_review' : 'all');
        updateSyncCkTabButtons();
        renderSyncCkTable();

        if (loadingEl) loadingEl.style.display = 'none';
        if (contentEl) contentEl.style.display = 'flex';
    } catch (err) {
        if (loadingEl) loadingEl.style.display = 'none';
        alert(err.message || 'Lỗi khi quét dữ liệu khách hàng.');
    }
}

function setSyncCkTab(tab) {
    syncCkActiveTab = tab;
    if (tab === 'existing') {
        const hideChk = document.getElementById('sync-ck-hide-existing');
        if (hideChk) hideChk.checked = false;
    }
    updateSyncCkTabButtons();
    renderSyncCkTable();
}

function updateSyncCkTabButtons() {
    document.querySelectorAll('.sync-ck-tab-btn').forEach(btn => {
        const active = btn.dataset.syncTab === syncCkActiveTab;
        btn.style.backgroundColor = active ? '#7c3aed' : '#ffffff';
        btn.style.color = active ? '#ffffff' : '#4b5563';
        btn.style.borderColor = active ? '#7c3aed' : '#e5e7eb';
    });
}

function getFilteredSyncCkRows() {
    const hideExisting = document.getElementById('sync-ck-hide-existing')?.checked ?? false;
    const kw = (document.getElementById('sync-ck-search')?.value || '').trim().toLowerCase();

    return syncCkRows.filter(r => {
        if (syncCkActiveTab === 'parsed' && r.status !== 'parsed') return false;
        if (syncCkActiveTab === 'needs_review' && r.status !== 'needs_review') return false;
        if (syncCkActiveTab === 'existing' && !r.has_existing) return false;
        if (hideExisting && syncCkActiveTab !== 'existing' && r.has_existing) return false;
        if (kw) {
            const hay = `${r.customer_code} ${r.name} ${r.policy}`.toLowerCase();
            if (!hay.includes(kw)) return false;
        }
        return true;
    });
}

function renderSyncCkTable() {
    const tbody = document.getElementById('sync-ck-tbody');
    if (!tbody) return;

    const visibleRows = getFilteredSyncCkRows();
    if (visibleRows.length === 0) {
        tbody.innerHTML = '<tr><td colspan="5" class="text-center text-xs text-neutral-400 py-8">Không có khách hàng nào trong mục này.</td></tr>';
        updateSyncCkCounts();
        return;
    }

    tbody.innerHTML = visibleRows.map(r => {
        const tiersHtml = r.edit_tiers.map((t, idx) => `
            <div class="flex items-center gap-1 mb-1">
                <input type="text" value="${escapeSyncHtml(formatSyncVnd(t.min_amount))}"
                    oninput="updateSyncCkTierAmount(${r.id}, ${idx}, this)"
                    placeholder="Mốc VNĐ (vd 30.000.000)"
                    class="form-control form-control-sm rounded-lg text-xs px-2 py-1 w-32 text-right font-semibold border-neutral-300">
                <span class="text-[11px] text-neutral-400">đ →</span>
                <input type="number" step="0.1" min="0" max="50" value="${t.percent > 0 ? t.percent : ''}"
                    oninput="updateSyncCkTierPercent(${r.id}, ${idx}, this.value)"
                    placeholder="%"
                    class="form-control form-control-sm rounded-lg text-xs px-1.5 py-1 w-16 text-center font-bold text-emerald-700 border-neutral-300">
                <span class="text-xs font-semibold text-neutral-500">%</span>
                ${r.edit_tiers.length > 1
                    ? `<button type="button" onclick="removeSyncCkTier(${r.id}, ${idx})" class="text-rose-500 hover:text-rose-700 px-1 text-sm leading-none" title="Xóa mốc">&times;</button>`
                    : ''}
            </div>
        `).join('');

        let statusBadge = '';
        if (r.has_existing) {
            const exSummary = (r.existing_tiers || []).map(t => `${(Number(t.min_amount)/1000000).toLocaleString('vi-VN')}tr: ${t.percent}%`).join(', ');
            statusBadge = `<span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">Đã cài CK tháng</span>
                <div class="text-[10px] text-neutral-500 mt-1">${escapeSyncHtml(exSummary)}</div>`;
        } else if (r.status === 'parsed') {
            statusBadge = `<span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-violet-50 text-violet-700 border border-violet-200">Nhận diện tự động</span>`;
        } else if (r.status === 'needs_review') {
            statusBadge = `<span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">Cần nhập tay</span>`;
        } else {
            statusBadge = `<span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-neutral-100 text-neutral-500 border border-neutral-200">Ghi chú khác</span>`;
        }

        return `
            <tr class="${r.checked ? 'bg-violet-50/30' : ''}">
                <td class="text-center align-top pt-3">
                    <input type="checkbox" ${r.checked ? 'checked' : ''} onchange="toggleSyncCkRow(${r.id}, this.checked)"
                        class="rounded text-violet-600 border-neutral-300 w-4 h-4 cursor-pointer">
                </td>
                <td class="align-top py-2.5">
                    <a href="${escapeSyncHtml(r.show_url)}" target="_blank" class="font-bold text-xs text-primary-600 hover:underline block">
                        ${escapeSyncHtml(r.customer_code)}
                    </a>
                    <div class="text-xs font-semibold text-neutral-800 mt-0.5">${escapeSyncHtml(r.name)}</div>
                </td>
                <td class="align-top py-2.5">
                    <div class="text-xs text-neutral-700 whitespace-pre-line leading-relaxed max-w-md">${escapeSyncHtml(r.policy)}</div>
                </td>
                <td class="align-top py-2.5">
                    ${tiersHtml}
                    <button type="button" onclick="addSyncCkTier(${r.id})" class="text-[11px] font-semibold text-violet-600 hover:underline mt-0.5 inline-flex items-center gap-0.5">
                        + Thêm mốc
                    </button>
                </td>
                <td class="text-center align-top py-2.5">${statusBadge}</td>
            </tr>
        `;
    }).join('');

    updateSyncCkCounts();
}

function findSyncRow(customerId) {
    return syncCkRows.find(r => r.id === customerId);
}

function toggleSyncCkRow(customerId, checked) {
    const row = findSyncRow(customerId);
    if (!row) return;
    row.checked = !!checked;
    updateSyncCkCounts();
}

function toggleSelectAllSyncCk(checked) {
    const visibleIds = new Set(getFilteredSyncCkRows().map(r => r.id));
    syncCkRows.forEach(r => {
        if (visibleIds.has(r.id)) {
            r.checked = !!checked;
        }
    });
    renderSyncCkTable();
}

function updateSyncCkTierAmount(customerId, idx, inputEl) {
    const row = findSyncRow(customerId);
    if (!row || !row.edit_tiers[idx]) return;
    const val = parseSyncAmountInput(inputEl.value);
    row.edit_tiers[idx].min_amount = val;
    if (val > 0 && row.edit_tiers[idx].percent > 0) {
        row.checked = true;
    }
    updateSyncCkCounts();
}

function updateSyncCkTierPercent(customerId, idx, valStr) {
    const row = findSyncRow(customerId);
    if (!row || !row.edit_tiers[idx]) return;
    const val = parseFloat(valStr) || 0;
    row.edit_tiers[idx].percent = val;
    if (val > 0 && row.edit_tiers[idx].min_amount > 0) {
        row.checked = true;
    }
    updateSyncCkCounts();
}

function addSyncCkTier(customerId) {
    const row = findSyncRow(customerId);
    if (!row) return;
    row.edit_tiers.push({ min_amount: 0, percent: 0 });
    renderSyncCkTable();
}

function removeSyncCkTier(customerId, idx) {
    const row = findSyncRow(customerId);
    if (!row || row.edit_tiers.length <= 1) return;
    row.edit_tiers.splice(idx, 1);
    renderSyncCkTable();
}

function getValidCheckedSyncItems() {
    return syncCkRows
        .filter(r => r.checked)
        .map(r => ({
            customer_id: r.id,
            is_active: true,
            note: r.policy,
            tiers: r.edit_tiers.filter(t => Number(t.min_amount) > 0 && Number(t.percent) > 0),
        }))
        .filter(item => item.tiers.length > 0);
}

function updateSyncCkCounts() {
    const validItems = getValidCheckedSyncItems();
    const visible = getFilteredSyncCkRows();
    const selectAllEl = document.getElementById('sync-ck-select-all');
    if (selectAllEl) {
        selectAllEl.checked = visible.length > 0 && visible.every(r => r.checked);
    }

    const sumEl = document.getElementById('sync-ck-selected-summary');
    if (sumEl) sumEl.textContent = `Đang chọn hợp lệ: ${validItems.length} khách hàng`;

    const lblEl = document.getElementById('sync-ck-submit-label');
    if (lblEl) lblEl.textContent = `Lưu đồng bộ (${validItems.length} KH)`;
}

async function submitSyncMonthlyDiscount() {
    const items = getValidCheckedSyncItems();
    if (items.length === 0) {
        alert('Vui lòng tick chọn ít nhất 1 khách hàng có mốc doanh số và % chiết khấu hợp lệ (> 0).');
        return;
    }

    if (!confirm(`Xác nhận đồng bộ chính sách chiết khấu tháng cho ${items.length} khách hàng đã chọn?`)) {
        return;
    }

    const btn = document.getElementById('sync-ck-submit-btn');
    if (btn) btn.disabled = true;

    try {
        const res = await fetch('{{ route("customers.sync-monthly-discount.apply") }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ items }),
        });
        const data = await res.json();
        if (!res.ok || !data.success) {
            throw new Error(data.message || 'Không thể lưu đồng bộ chiết khấu tháng.');
        }

        alert(data.message || 'Đồng bộ thành công!');
        window.location.reload();
    } catch (err) {
        alert(err.message || 'Có lỗi xảy ra khi lưu đồng bộ.');
    } finally {
        if (btn) btn.disabled = false;
    }
}
</script>

@endsection
