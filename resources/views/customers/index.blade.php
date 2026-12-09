@extends('layout.layout')
@php
    $title    = 'Khách hàng';
    $subTitle = 'Danh sách khách hàng';
@endphp

@section('content')

<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<style>
    .stats-custom-grid {
        display: grid;
        grid-template-columns: repeat(1, minmax(0, 1fr));
        gap: 16px;
    }
    @media (min-width: 768px) {
        .stats-custom-grid {
            grid-template-columns: repeat(5, minmax(0, 1fr));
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
            <!-- Card 3: Khách mất đi -->
            <div class="bg-white border border-neutral-200 rounded-2xl p-4 shadow-sm flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-orange-50 flex items-center justify-center text-orange-600 text-xl flex-shrink-0">
                    <iconify-icon icon="lucide:user-minus"></iconify-icon>
                </div>
                <div>
                    <div class="text-xs text-neutral-500 font-medium mb-0.5" title="Khách hàng không phát sinh đơn hàng trong 2 tháng gần nhất">Khách mất đi <iconify-icon icon="lucide:info" style="font-size:10px; vertical-align: middle;"></iconify-icon></div>
                    <div class="text-lg font-bold text-neutral-800">{{ $lostCustomersCount }} KH</div>
                </div>
            </div>
            <!-- Card 4: Tổng đã thanh toán -->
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
            <!-- Card 5: Tổng công nợ -->
            <div class="bg-white border border-neutral-200 rounded-2xl p-4 shadow-sm flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-danger-50 flex items-center justify-center text-danger-600 text-xl flex-shrink-0">
                    <iconify-icon icon="lucide:alert-circle"></iconify-icon>
                </div>
                <div class="min-w-0">
                    <div class="text-xs text-neutral-500 font-medium mb-0.5">Tổng công nợ</div>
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
                            <input type="hidden" name="per_page" value="{{ $perPage }}">
                            @if($dateMode && $dateMode !== 'all')
                                <input type="hidden" name="date_mode" value="{{ $dateMode }}">
                                <input type="hidden" name="date_val" value="{{ $dateVal }}">
                            @endif
                            @if(request()->filled('discount_month'))
                                <input type="hidden" name="discount_month" value="{{ $discountMonth }}">
                            @endif
                            @if(!empty($filterDiscountStatus))
                                <input type="hidden" name="filter_discount_status" value="{{ $filterDiscountStatus }}">
                            @endif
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
                        @if(request()->filled('filter_customer_code') || request()->filled('filter_name') || request()->filled('filter_phone') || request()->filled('filter_is_retail') || request()->filled('filter_start_date') || request()->filled('filter_end_date') || request()->filled('filter_customer_id') || request()->filled('filter_debt_level') || request()->filled('filter_market_group_id') || request()->filled('discount_month') || request()->filled('filter_discount_status') || ($dateMode !== 'all' && request()->filled('date_mode')))
                        <a href="{{ route('customers.index') }}" class="btn text-xs btn-sm px-3 py-2 rounded-lg flex items-center gap-1 text-danger-600 bg-danger-50 hover:bg-danger-100 transition">
                            <iconify-icon icon="solar:close-circle-outline" class="text-base"></iconify-icon>
                            Xóa lọc
                        </a>
                        @endif
                    </div>

                    <div class="flex items-center gap-2">
                        <a href="{{ route('customers.export', request()->query()) }}"
                            class="btn bg-emerald-600 hover:bg-emerald-700 text-white text-xs btn-sm px-3 py-2 rounded-lg flex items-center gap-2 shadow-2xs font-semibold transition"
                            title="Xuất danh sách khách hàng & công nợ ra file Excel">
                            <iconify-icon icon="solar:file-spreadsheet-bold" class="text-base"></iconify-icon>
                            <span>Xuất Excel</span>
                        </a>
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

                {{-- Tầng 2: Bộ lọc thời gian, Chiết khấu tháng & Hiển thị --}}
                <div class="flex items-center justify-between flex-wrap gap-2">
                    <div class="flex items-center flex-wrap gap-2">
                        {{-- Bộ lọc ngày tháng chung --}}
                        <x-date-filter :action="route('customers.index')" />

                        {{-- Chọn tháng chiết khấu & Lọc trạng thái & Nút chốt hàng loạt --}}
                        <div class="flex items-center flex-wrap gap-2 bg-neutral-50 border border-neutral-200 rounded-xl px-2.5 py-1.5">
                            <div class="flex items-center gap-1.5">
                                <span class="text-xs font-semibold text-neutral-600 whitespace-nowrap">Tháng CK:</span>
                                <input type="month" value="{{ $discountMonth }}"
                                    onchange="updateCustomerQueryParam('discount_month', this.value)"
                                    class="form-control form-control-sm rounded-lg text-xs py-1 px-2 bg-white border-neutral-300 font-bold text-neutral-800 cursor-pointer w-auto">
                            </div>

                            <select onchange="updateCustomerQueryParam('filter_discount_status', this.value)"
                                class="form-select form-select-sm rounded-lg text-xs py-1 px-2 bg-white border-neutral-300 text-neutral-700 font-medium w-auto cursor-pointer">
                                <option value="" {{ empty($filterDiscountStatus) ? 'selected' : '' }}>Tất cả KH</option>
                                <option value="eligible" {{ ($filterDiscountStatus ?? '') === 'eligible' ? 'selected' : '' }}>Đủ ĐK chờ chốt ({{ $eligibleDiscountCount }})</option>
                                <option value="applied" {{ ($filterDiscountStatus ?? '') === 'applied' ? 'selected' : '' }}>Đã chốt CK ({{ $appliedDiscountCount }})</option>
                                <option value="has_policy" {{ ($filterDiscountStatus ?? '') === 'has_policy' ? 'selected' : '' }}>Có chính sách CK</option>
                            </select>

                            @can('edit customer')
                                @if($eligibleDiscountCount > 0)
                                    <form method="POST" action="{{ route('customers.bulk-apply-monthly-discount') }}" class="m-0 inline-block"
                                        onsubmit="return confirm('Xác nhận chốt chiết khấu tháng {{ $discountMonthLabel }} cho {{ $eligibleDiscountCount }} khách hàng đủ điều kiện?\nTổng tiền giảm trừ công nợ: {{ number_format($eligibleDiscountTotal, 0, ',', '.') }}₫')">
                                        @csrf
                                        <input type="hidden" name="month" value="{{ $discountMonth }}">
                                        <button type="submit"
                                            class="btn bg-emerald-600 hover:bg-emerald-700 text-white text-xs btn-sm px-3 py-1.5 rounded-lg flex items-center gap-1.5 font-semibold shadow-2xs transition whitespace-nowrap"
                                            title="Chốt và tạo phiếu chiết khấu tháng {{ $discountMonthLabel }} cho {{ $eligibleDiscountCount }} khách đủ điều kiện (Tổng: {{ number_format($eligibleDiscountTotal, 0, ',', '.') }}₫)">
                                            <iconify-icon icon="lucide:check-check" class="text-sm"></iconify-icon>
                                            <span>Chốt CK tháng {{ $discountMonthLabel }} ({{ $eligibleDiscountCount }} KH)</span>
                                        </button>
                                    </form>
                                @else
                                    <button type="button" disabled
                                        class="btn bg-neutral-200 text-neutral-500 text-xs btn-sm px-3 py-1.5 rounded-lg flex items-center gap-1.5 font-semibold cursor-not-allowed whitespace-nowrap"
                                        title="Không có khách hàng nào đủ điều kiện hoặc chưa chốt chiết khấu trong tháng {{ $discountMonthLabel }}">
                                        <iconify-icon icon="lucide:check-check" class="text-sm"></iconify-icon>
                                        <span>Chốt CK tháng {{ $discountMonthLabel }} (0 KH)</span>
                                    </button>
                                @endif
                            @endcan
                        </div>
                    </div>

                    {{-- Per page --}}
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-medium text-secondary-light mb-0">Hiển thị</span>
                        <form method="GET" action="{{ route('customers.index') }}" id="perPageForm">
                            <input type="hidden" name="search" value="{{ $search }}">
                            @if($dateMode && $dateMode !== 'all')
                                <input type="hidden" name="date_mode" value="{{ $dateMode }}">
                                <input type="hidden" name="date_val" value="{{ $dateVal }}">
                            @endif
                            @if(request()->filled('discount_month'))
                                <input type="hidden" name="discount_month" value="{{ $discountMonth }}">
                            @endif
                            @if(!empty($filterDiscountStatus))
                                <input type="hidden" name="filter_discount_status" value="{{ $filterDiscountStatus }}">
                            @endif
                            <select name="per_page" class="form-select form-select-sm w-auto border-neutral-200 rounded-lg py-1 px-2 text-xs"
                                onchange="document.getElementById('perPageForm').submit()">
                                @foreach([10, 25, 50, 100] as $option)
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
            @if(session('error'))
            <div class="alert alert-danger bg-danger-50 text-danger-600 border border-danger-200 rounded-lg p-4 mx-6 mt-4">
                {{ session('error') }}
            </div>
            @endif

            {{-- Table --}}
            <div class="p-1">
                <div class="table-responsive scroll-sm">
                    <table class="table bordered-table sm-table mb-0" id="customersTable">
                        <thead>
                            <tr>
                                <th scope="col">STT</th>
                                <th scope="col">Mã khách hàng</th>
                                <th scope="col">Tên khách hàng</th>
                                <th scope="col">Số điện thoại</th>
                                <th scope="col">Địa chỉ</th>
                                <th scope="col">Chính sách KH</th>
                                <th scope="col" class="text-center whitespace-nowrap">Khách lẻ</th>
                                <th scope="col" class="text-center whitespace-nowrap">Khách đặc biệt</th>
                                <th scope="col">Nhóm thị trường</th>
                                <th scope="col" class="text-right whitespace-nowrap">
                                    Doanh thu Acrylic
                                    <div style="font-size: 10px;" class="font-normal text-neutral-400">(Tháng {{ $discountMonthLabel }})</div>
                                </th>
                                <th scope="col" class="text-right whitespace-nowrap">
                                    Chiết khấu tháng
                                    <div style="font-size: 10px;" class="font-normal text-neutral-400">(Tháng {{ $discountMonthLabel }})</div>
                                </th>
                                <th scope="col" class="text-right">
                                    Đã thanh toán
                                    <div style="font-size: 10px;" class="font-normal text-neutral-400 capitalize">({{ $dateLabel }})</div>
                                </th>
                                <th scope="col" class="text-right">Công nợ</th>
                                <th scope="col" class="text-center">Hành động</th>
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
                                    @if($c->marketGroup)
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-semibold bg-primary-50 text-primary-700 border border-primary-200">
                                            <iconify-icon icon="solar:users-group-two-rounded-bold" class="mr-1 text-sm"></iconify-icon>
                                            {{ $c->marketGroup->name }}
                                        </span>
                                    @else
                                        <span class="text-xs text-neutral-400 italic">Chưa phân nhóm</span>
                                    @endif
                                </td>
                                <td class="text-right whitespace-nowrap">
                                    <a href="{{ route('customers.show', ['customer' => $c->id, 'tab' => 'discount', 'discount_month' => $discountMonth]) }}" class="block hover:opacity-80 transition-opacity" title="Xem chi tiết doanh số Acrylic tháng {{ $discountMonthLabel }}">
                                        <span class="text-sm font-bold {{ ($c->monthly_acrylic_revenue ?? 0) > 0 ? 'text-primary-600' : 'text-neutral-400' }}">
                                            {{ number_format($c->monthly_acrylic_revenue ?? 0, 0, ',', '.') }} đ
                                        </span>
                                        @if(($c->monthly_acrylic_count ?? 0) > 0)
                                            <div class="text-[10px] text-neutral-500 font-medium">{{ $c->monthly_acrylic_count }} đơn GV</div>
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
                                <td class="text-right">
                                    <span class="text-base font-bold {{ $c->total_debt > 0 ? 'text-danger-600' : 'text-success-600' }}">
                                        {{ number_format($c->total_debt, 0, ',', '.') }} đ
                                    </span>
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
                                            data-id="{{ $c->id }}"
                                            data-code="{{ $c->customer_code ?? '' }}"
                                            data-name="{{ $c->name }}"
                                            data-phone="{{ $c->phone ?? '' }}"
                                            data-address="{{ $c->address ?? '' }}"
                                            data-latitude="{{ $c->latitude ?? '' }}"
                                            data-longitude="{{ $c->longitude ?? '' }}"
                                            data-province="{{ $c->province ?? '' }}"
                                            data-ward="{{ $c->ward ?? '' }}"
                                            data-status="{{ $c->status ?? 'Đang đặt hàng' }}"
                                            data-partner-competitors="{{ $c->partner_competitors ?? '' }}"
                                            data-feedback="{{ $c->feedback ?? '' }}"
                                            data-personality="{{ $c->personality ?? '' }}"
                                            data-workshop-scale="{{ $c->workshop_scale ?? '' }}"
                                            data-customer-proposal="{{ $c->customer_proposal ?? '' }}"
                                            data-sale-proposal="{{ $c->sale_proposal ?? '' }}"
                                            data-debt="{{ $c->debt ?? 0 }}"
                                            data-debt-limit="{{ $c->debt_limit ?? 0 }}"
                                            data-policy="{{ $c->policy ?? '' }}"
                                            data-is-retail="{{ $c->is_retail ? '1' : '0' }}"
                                            data-is-special="{{ $c->is_special ? '1' : '0' }}"
                                            data-photos="{{ json_encode($c->photos ?? []) }}"
                                            data-market-group-id="{{ $c->market_group_id ?? '' }}"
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
                                <td colspan="14" class="text-center text-neutral-400 py-8">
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
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Nhóm thị trường</label>
                            <select name="market_group_id" id="create_market_group_id" class="form-select rounded-xl text-sm py-2.5 px-3.5 w-full">
                                <option value="">-- Chọn nhóm --</option>
                                @foreach($marketGroups as $mg)
                                    <option value="{{ $mg->id }}" {{ old('market_group_id') == $mg->id ? 'selected' : '' }}>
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

{{-- Modal Sửa khách hàng --}}
@can('edit customer')
<x-modal name="edit-customer-modal" maxWidth="7xl">
    <div class="px-8 py-5 border-b border-neutral-200 flex items-center justify-between shrink-0 bg-white">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-xl shadow-xs">
                <iconify-icon icon="solar:pen-new-square-bold-duotone"></iconify-icon>
            </div>
            <div>
                <h5 class="font-bold text-lg text-neutral-800 m-0">Chỉnh sửa khách hàng</h5>
                <p class="text-xs text-neutral-400 m-0 mt-0.5">Cập nhật thông tin chi tiết, bản đồ toạ độ và hồ sơ thị trường</p>
            </div>
        </div>
        <button type="button" onclick="closeModal('edit-customer-modal')" class="text-neutral-400 hover:text-neutral-700 text-2xl leading-none w-8 h-8 flex items-center justify-center rounded-lg hover:bg-neutral-100 transition-colors">&times;</button>
    </div>
    <form id="edit-customer-form" action="" method="POST" enctype="multipart/form-data" class="flex flex-col overflow-hidden max-h-[calc(94vh-80px)]">
        @csrf @method('PUT')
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
                            <input type="text" id="edit_customer_code" name="customer_code" class="form-control rounded-xl text-sm py-2.5 px-3.5">
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Nhóm thị trường</label>
                            <select id="edit_market_group_id" name="market_group_id" class="form-select rounded-xl text-sm py-2.5 px-3.5 w-full">
                                <option value="">-- Chưa chọn nhóm --</option>
                                @foreach($marketGroups as $mg)
                                    <option value="{{ $mg->id }}">
                                        {{ $mg->name }} ({{ $mg->code }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Tên khách hàng <span class="text-danger-500">*</span></label>
                            <input type="text" id="edit_name" name="name" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Nhập tên khách hàng" required>
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Số điện thoại</label>
                            <input type="text" id="edit_phone" name="phone" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Nhập số điện thoại">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Tỉnh / Thành phố</label>
                            <input type="text" id="edit_province" name="province" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Ví dụ: Hà Nội, Bắc Ninh...">
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Quận / Huyện / Xã</label>
                            <input type="text" id="edit_ward" name="ward" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Ví dụ: Thạch Thất, Hữu Bằng...">
                        </div>
                    </div>

                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Địa chỉ chi tiết</label>
                        <input type="text" id="edit_address" name="address" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Nhập địa chỉ chi tiết">
                    </div>

                    {{-- Leaflet Map & GPS Location Picker --}}
                    <div class="bg-neutral-50/80 rounded-2xl p-4 border border-neutral-200 space-y-3 mt-2">
                        <div class="flex items-center justify-between flex-wrap gap-2">
                            <div class="flex items-center gap-2">
                                <iconify-icon icon="solar:map-point-wave-bold" class="text-primary-600 text-lg"></iconify-icon>
                                <span class="font-bold text-xs uppercase tracking-wide text-neutral-800">Định vị bản đồ (Leaflet)</span>
                            </div>
                            <button type="button" onclick="getEditCurrentLocation()" id="btn-edit-gps" class="btn btn-sm bg-white text-primary-700 hover:bg-primary-50 border border-primary-200 rounded-xl px-3 py-1.5 text-xs font-semibold flex items-center gap-1.5 shadow-xs transition-all">
                                <iconify-icon icon="lucide:crosshair" class="text-sm text-primary-600"></iconify-icon> Lấy vị trí hiện tại
                            </button>
                        </div>
                        
                        <input type="hidden" name="latitude" id="edit_latitude">
                        <input type="hidden" name="longitude" id="edit_longitude">

                        <div id="edit-customer-map" style="height: 240px; width: 100%; border-radius: 12px;" class="border border-neutral-300 shadow-inner"></div>

                        <div class="flex items-center justify-between text-xs text-neutral-500 pt-0.5">
                            <span>Toạ độ: <strong id="edit_coords_display" class="text-neutral-800 font-mono">Chưa ghim vị trí</strong></span>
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
                                    <span class="text-[11px] text-neutral-400">Đóng dấu ngày giờ, toạ độ GPS và tên khách hàng vào ảnh</span>
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                <button type="button" onclick="document.getElementById('edit-camera-input').click()" class="btn btn-sm bg-primary-600 text-white hover:bg-primary-700 rounded-xl px-3 py-1.5 text-xs font-semibold flex items-center gap-1.5 shadow-xs transition-all">
                                    <iconify-icon icon="solar:camera-bold" class="text-sm"></iconify-icon> Chụp ảnh
                                </button>
                                <button type="button" onclick="document.getElementById('edit-file-input').click()" class="btn btn-sm bg-white text-neutral-700 hover:bg-neutral-100 border border-neutral-200 rounded-xl px-3 py-1.5 text-xs font-semibold flex items-center gap-1.5 shadow-xs transition-all">
                                    <iconify-icon icon="solar:gallery-bold" class="text-sm text-neutral-500"></iconify-icon> Chọn từ máy
                                </button>
                            </div>
                        </div>

                        <!-- Hidden file inputs -->
                        <input type="file" id="edit-camera-input" accept="image/*" capture="environment" class="hidden" onchange="handleCustomerPhotoUpload(this, 'edit')">
                        <input type="file" id="edit-file-input" accept="image/*" multiple class="hidden" onchange="handleCustomerPhotoUpload(this, 'edit')">

                        <!-- Dynamic photo inputs & keep photos container -->
                        <div id="edit-photo-inputs-container"></div>

                        <!-- Previews -->
                        <div id="edit-photo-previews" class="flex flex-wrap gap-2.5 min-h-[50px] p-2.5 bg-white rounded-xl border border-dashed border-neutral-300">
                            <div id="edit-photo-empty-hint" class="text-center w-full py-3 text-neutral-400 text-xs flex items-center justify-center gap-1.5">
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
                        <select id="edit_status" name="status" class="form-select rounded-xl text-sm py-2.5 px-3.5 w-full">
                            <option value="Đang đặt hàng">Đang đặt hàng</option>
                            <option value="Không đặt GERVIN">Không đặt GERVIN</option>
                            <option value="Khách hàng mới tiềm năng">Khách hàng mới tiềm năng</option>
                            <option value="Tạm dừng hợp tác">Tạm dừng hợp tác</option>
                            <option value="Khác">Khác</option>
                        </select>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-0">Đối tác KH đang hợp tác</label>
                            <span class="text-[11px] text-neutral-400">Bấm chọn nhanh hoặc gõ trực tiếp:</span>
                        </div>
                        <div class="flex items-center gap-2 flex-wrap mb-2" id="edit-partner-pills">
                            <button type="button" onclick="togglePartnerTag('edit-partner-pills', 'edit_partner_competitors', 'ALD')" data-partner="ALD" class="px-3 py-1 rounded-lg text-xs font-semibold bg-neutral-100 text-neutral-700 border border-neutral-200 hover:border-primary-400 hover:bg-neutral-200 transition-all">+ ALD</button>
                            <button type="button" onclick="togglePartnerTag('edit-partner-pills', 'edit_partner_competitors', 'LIVAS')" data-partner="LIVAS" class="px-3 py-1 rounded-lg text-xs font-semibold bg-neutral-100 text-neutral-700 border border-neutral-200 hover:border-primary-400 hover:bg-neutral-200 transition-all">+ LIVAS</button>
                            <button type="button" onclick="togglePartnerTag('edit-partner-pills', 'edit_partner_competitors', 'GERVIN')" data-partner="GERVIN" class="px-3 py-1 rounded-lg text-xs font-semibold bg-neutral-100 text-neutral-700 border border-neutral-200 hover:border-primary-400 hover:bg-neutral-200 transition-all">+ GERVIN</button>
                            <button type="button" onclick="togglePartnerTag('edit-partner-pills', 'edit_partner_competitors', 'ĐỖ THÀNH ĐẠT')" data-partner="ĐỖ THÀNH ĐẠT" class="px-3 py-1 rounded-lg text-xs font-semibold bg-neutral-100 text-neutral-700 border border-neutral-200 hover:border-primary-400 hover:bg-neutral-200 transition-all">+ ĐỖ THÀNH ĐẠT</button>
                        </div>
                        <input type="text" id="edit_partner_competitors" name="partner_competitors" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Ví dụ: ALD, LIVAS, GERVIN...">
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Quy mô xưởng</label>
                            <input type="text" id="edit_workshop_scale" name="workshop_scale" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Ví dụ: 300m2, 5 thợ, máy dán...">
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Tính cách khách hàng</label>
                            <input type="text" id="edit_personality" name="personality" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Ví dụ: Kỹ tính, cẩn thận đường keo...">
                        </div>
                    </div>

                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Phản ánh khách hàng về Gervin</label>
                        <textarea id="edit_feedback" name="feedback" rows="2" class="form-control rounded-xl text-sm py-2 px-3.5" placeholder="Ghi nhận phản hồi về chất lượng nẹp, keo PUR, tiến độ giao hàng..."></textarea>
                    </div>

                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Đề xuất Khách hàng (nếu có)</label>
                        <textarea id="edit_customer_proposal" name="customer_proposal" rows="2" class="form-control rounded-xl text-sm py-2 px-3.5" placeholder="Mong muốn, yêu cầu hoặc đề xuất từ phía khách hàng..."></textarea>
                    </div>

                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Đề xuất Sale (CSKH / kéo khách / mở mới)</label>
                        <textarea id="edit_sale_proposal" name="sale_proposal" rows="2" class="form-control rounded-xl text-sm py-2 px-3.5" placeholder="Kế hoạch chăm sóc, kéo khách quay lại hoặc mở mới..."></textarea>
                    </div>

                    <div class="grid grid-cols-2 gap-4 pt-1">
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Công nợ ban đầu (₫)</label>
                            <input type="number" id="edit_initial_debt" name="initial_debt" step="any" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Ví dụ: 10000000 (hoặc số âm nếu trả trước)">
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Định mức công nợ (₫)</label>
                            <input type="number" id="edit_debt_limit" name="debt_limit" min="0" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Ví dụ: 50000000">
                        </div>
                    </div>

                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Chính sách khách hàng</label>
                        <input type="text" id="edit_policy" name="policy" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Chính sách giá, chiết khấu, điều khoản thanh toán...">
                    </div>

                    <div class="p-3 bg-amber-50/80 rounded-xl border border-amber-200 flex items-center justify-between">
                        <div>
                            <label for="edit_is_retail" class="font-bold text-xs text-amber-900 block cursor-pointer">Khách lẻ (Thu tiền theo đơn)</label>
                            <span class="text-[11px] text-amber-700 block">Khách thanh toán từng đơn, xem trước không cộng dồn công nợ cũ</span>
                        </div>
                        <input type="checkbox" id="edit_is_retail" name="is_retail" value="1" class="rounded text-amber-600 focus:ring-amber-500 border-neutral-300 w-5 h-5 cursor-pointer">
                    </div>

                    <div class="p-3 bg-purple-50/80 rounded-xl border border-purple-200 flex items-center justify-between">
                        <div>
                            <label for="edit_is_special" class="font-bold text-xs text-purple-900 block cursor-pointer">Khách đặc biệt</label>
                            <span class="text-[11px] text-purple-700 block">Khi tính Doanh số LIC ở Báo cáo Doanh thu sẽ tách thêm 1 số trừ nhóm khách này</span>
                        </div>
                        <input type="checkbox" id="edit_is_special" name="is_special" value="1" class="rounded text-purple-600 focus:ring-purple-500 border-neutral-300 w-5 h-5 cursor-pointer">
                    </div>

                    <div class="border border-amber-200 bg-amber-50/60 rounded-xl p-3.5 mt-2">
                        <label class="form-label font-bold text-xs text-amber-900 mb-1.5 flex items-center gap-1.5">
                            <iconify-icon icon="solar:notes-bold" class="text-amber-600 text-base"></iconify-icon>
                            Ghi chú lần đi thị trường / cập nhật này (tùy chọn)
                        </label>
                        <textarea id="edit_note" name="edit_note" rows="2" class="form-control rounded-xl text-sm py-2 px-3 border-amber-200 focus:border-amber-400" placeholder="Ví dụ: Đã ghé xưởng làm việc trực tiếp với anh Nam, giới thiệu bảng giá nẹp mới và cập nhật quy mô xưởng..."></textarea>
                    </div>
                </div>
            </div>
        </div>
        <div class="px-8 py-4 border-t border-neutral-200 flex justify-end gap-3.5 shrink-0 bg-white">
            <button type="button" onclick="closeModal('edit-customer-modal')" class="btn btn-neutral px-6 py-2.5 text-xs rounded-xl font-semibold">Hủy</button>
            <button type="submit" class="btn btn-primary px-7 py-2.5 text-xs rounded-xl font-semibold flex items-center gap-2 shadow-sm">
                <iconify-icon icon="lucide:check" class="text-base"></iconify-icon> Cập nhật khách hàng
            </button>
        </div>
    </form>
</x-modal>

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
let editMap = null;
let editMarker = null;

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

function setEditCoords(lat, lng) {
    const latFixed = Number(lat).toFixed(7);
    const lngFixed = Number(lng).toFixed(7);
    document.getElementById('edit_latitude').value = latFixed;
    document.getElementById('edit_longitude').value = lngFixed;
    const textEl = document.getElementById('edit_coords_display');
    if (textEl) {
        textEl.textContent = `${latFixed}, ${lngFixed}`;
    }
}

function initEditMap(defaultLat, defaultLng) {
    const lat = Number(defaultLat) || 20.9800;
    const lng = Number(defaultLng) || 105.7800;
    const hasExistingCoords = !!(defaultLat && defaultLng);

    setTimeout(() => {
        if (!editMap) {
            editMap = L.map('edit-customer-map').setView([lat, lng], 14);
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '© OpenStreetMap'
            }).addTo(editMap);

            editMarker = L.marker([lat, lng], { draggable: true }).addTo(editMap);

            editMap.on('click', function(e) {
                editMarker.setLatLng(e.latlng);
                setEditCoords(e.latlng.lat, e.latlng.lng);
            });

            editMarker.on('dragend', function(e) {
                const pos = editMarker.getLatLng();
                setEditCoords(pos.lat, pos.lng);
            });
        } else {
            editMap.setView([lat, lng], 14);
            editMarker.setLatLng([lat, lng]);
            editMap.invalidateSize();
        }

        if (hasExistingCoords) {
            setEditCoords(lat, lng);
        } else {
            document.getElementById('edit_latitude').value = '';
            document.getElementById('edit_longitude').value = '';
            const textEl = document.getElementById('edit_coords_display');
            if (textEl) textEl.textContent = 'Chưa ghim vị trí';
        }
    }, 200);
}

function getEditCurrentLocation() {
    if (!navigator.geolocation) {
        alert('Trình duyệt không hỗ trợ Geolocation.');
        return;
    }
    const btn = document.getElementById('btn-edit-gps');
    if (btn) btn.innerHTML = '<iconify-icon icon="lucide:loader-2" class="animate-spin"></iconify-icon> Đang tìm...';
    navigator.geolocation.getCurrentPosition(function(pos) {
        if (btn) btn.innerHTML = '<iconify-icon icon="lucide:crosshair"></iconify-icon> Lấy vị trí hiện tại';
        const lat = pos.coords.latitude;
        const lng = pos.coords.longitude;
        if (editMap) {
            editMap.setView([lat, lng], 16);
            editMarker.setLatLng([lat, lng]);
        }
        setEditCoords(lat, lng);
    }, function(err) {
        if (btn) btn.innerHTML = '<iconify-icon icon="lucide:crosshair"></iconify-icon> Lấy vị trí hiện tại';
        alert('Không thể xác định vị trí: ' + err.message);
    }, { enableHighAccuracy: true, timeout: 8000 });
}

function togglePartnerTag(containerId, inputId, partnerName) {
    const input = document.getElementById(inputId);
    if (!input) return;
    let list = input.value.split(',').map(s => s.trim()).filter(Boolean);
    const idx = list.indexOf(partnerName);
    if (idx > -1) {
        list.splice(idx, 1);
    } else {
        list.push(partnerName);
    }
    input.value = list.join(', ');
    updatePartnerTagButtons(containerId, inputId);
}

function updatePartnerTagButtons(containerId, inputId) {
    const input = document.getElementById(inputId);
    const container = document.getElementById(containerId);
    if (!input || !container) return;
    const list = input.value.split(',').map(s => s.trim().toUpperCase()).filter(Boolean);
    container.querySelectorAll('[data-partner]').forEach(btn => {
        const p = btn.getAttribute('data-partner').toUpperCase();
        if (list.includes(p)) {
            btn.classList.add('bg-primary-600', 'text-white', 'border-primary-600');
            btn.classList.remove('bg-neutral-100', 'text-neutral-700', 'border-neutral-200');
        } else {
            btn.classList.remove('bg-primary-600', 'text-white', 'border-primary-600');
            btn.classList.add('bg-neutral-100', 'text-neutral-700', 'border-neutral-200');
        }
    });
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

function openEditCustomerModalFromBtn(btn) {
    const id = btn.getAttribute('data-id');
    const code = btn.getAttribute('data-code') || '';
    const name = btn.getAttribute('data-name') || '';
    const phone = btn.getAttribute('data-phone') || '';
    const province = btn.getAttribute('data-province') || '';
    const ward = btn.getAttribute('data-ward') || '';
    const address = btn.getAttribute('data-address') || '';
    const lat = btn.getAttribute('data-latitude') || '';
    const lng = btn.getAttribute('data-longitude') || '';
    const status = btn.getAttribute('data-status') || 'Đang đặt hàng';
    const partner = btn.getAttribute('data-partner-competitors') || '';
    const scale = btn.getAttribute('data-workshop-scale') || '';
    const personality = btn.getAttribute('data-personality') || '';
    const feedback = btn.getAttribute('data-feedback') || '';
    const custProposal = btn.getAttribute('data-customer-proposal') || '';
    const saleProposal = btn.getAttribute('data-sale-proposal') || '';
    const debt = btn.getAttribute('data-debt') || 0;
    const debtLimit = btn.getAttribute('data-debt-limit') || 0;
    const policy = btn.getAttribute('data-policy') || '';
    const marketGroupId = btn.getAttribute('data-market-group-id') || '';

    document.getElementById('edit-customer-form').action = '/customers/' + id;
    document.getElementById('edit_customer_code').value = code;
    document.getElementById('edit_name').value = name;
    document.getElementById('edit_phone').value = phone;
    document.getElementById('edit_province').value = province;
    document.getElementById('edit_ward').value = ward;
    document.getElementById('edit_address').value = address;
    document.getElementById('edit_latitude').value = lat;
    document.getElementById('edit_longitude').value = lng;
    document.getElementById('edit_status').value = status;
    document.getElementById('edit_partner_competitors').value = partner;
    document.getElementById('edit_workshop_scale').value = scale;
    document.getElementById('edit_personality').value = personality;
    document.getElementById('edit_feedback').value = feedback;
    document.getElementById('edit_customer_proposal').value = custProposal;
    document.getElementById('edit_sale_proposal').value = saleProposal;
    document.getElementById('edit_initial_debt').value = debt;
    document.getElementById('edit_debt_limit').value = debtLimit;
    document.getElementById('edit_policy').value = policy;
    const isRetail = btn.getAttribute('data-is-retail');
    const editRetailCheckbox = document.getElementById('edit_is_retail');
    if (editRetailCheckbox) {
        editRetailCheckbox.checked = (isRetail === '1' || isRetail === 1 || isRetail === 'true');
    }
    const isSpecial = btn.getAttribute('data-is-special');
    const editSpecialCheckbox = document.getElementById('edit_is_special');
    if (editSpecialCheckbox) {
        editSpecialCheckbox.checked = (isSpecial === '1' || isSpecial === 1 || isSpecial === 'true');
    }
    
    const mgSelect = document.getElementById('edit_market_group_id');
    if (mgSelect) {
        mgSelect.value = marketGroupId || '';
    }

    // Reset and populate existing photos in edit modal
    const ePreviews = document.getElementById('edit-photo-previews');
    if (ePreviews) {
        ePreviews.querySelectorAll('.relative').forEach(el => el.remove());
        const hint = document.getElementById('edit-photo-empty-hint');
        if (hint) hint.classList.remove('hidden');
    }
    const eInputs = document.getElementById('edit-photo-inputs-container');
    if (eInputs) eInputs.innerHTML = '';

    let photos = [];
    try {
        photos = JSON.parse(btn.getAttribute('data-photos') || '[]');
    } catch(e) {}
    if (Array.isArray(photos) && photos.length > 0) {
        photos.forEach(p => {
            addCustomerPhotoPreview(p, 'edit', true);
        });
    }

    updatePartnerTagButtons('edit-partner-pills', 'edit_partner_competitors');

    openModal('edit-customer-modal');
    initEditMap(lat, lng);
}

// ===== XỬ LÝ CHỤP ẢNH & ĐÓNG DẤU TIMESTAMP BẰNG HTML5 CANVAS =====
function handleCustomerPhotoUpload(input, mode) {
    if (!input.files || input.files.length === 0) return;

    const modalId = mode === 'create' ? 'create-customer-modal' : 'edit-customer-modal';
    const nameEl  = document.querySelector(`#${modalId} input[name="name"]`);
    const codeEl  = document.querySelector(`#${modalId} input[name="customer_code"]`);
    const latEl   = document.getElementById(mode + '_latitude');
    const lngEl   = document.getElementById(mode + '_longitude');
    const addrEl  = mode === 'create' ? document.getElementById('create_address') : document.getElementById('edit_address');
    const wardEl  = mode === 'create' ? document.getElementById('create_ward') : document.getElementById('edit_ward');
    const provEl  = mode === 'create' ? document.getElementById('create_province') : document.getElementById('edit_province');

    const custName = (nameEl ? nameEl.value.trim() : '') || 'Khách hàng';
    const custCode = codeEl ? codeEl.value.trim() : '';
    const coordsStr = (latEl && latEl.value && lngEl && lngEl.value) 
        ? `${Number(latEl.value).toFixed(5)}, ${Number(lngEl.value).toFixed(5)}` 
        : '';
    const fullAddrParts = [addrEl ? addrEl.value.trim() : '', wardEl ? wardEl.value.trim() : '', provEl ? provEl.value.trim() : ''].filter(Boolean);
    const addrStr = fullAddrParts.join(', ');

    const files = Array.from(input.files);
    files.forEach(file => {
        const reader = new FileReader();
        reader.onload = function(e) {
            const img = new Image();
            img.onload = function() {
                const stampedBase64 = applyTimestampWatermark(img, {
                    name: custName,
                    code: custCode,
                    coords: coordsStr,
                    address: addrStr,
                });
                addCustomerPhotoPreview(stampedBase64, mode, false);
            };
            img.src = e.target.result;
        };
        reader.readAsDataURL(file);
    });

    input.value = '';
}

function applyTimestampWatermark(img, info) {
    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d');

    let w = img.width;
    let h = img.height;
    const maxDim = 1400;
    if (w > maxDim || h > maxDim) {
        if (w > h) {
            h = Math.round((h * maxDim) / w);
            w = maxDim;
        } else {
            w = Math.round((w * maxDim) / h);
            h = maxDim;
        }
    }
    canvas.width = w;
    canvas.height = h;

    // Vẽ ảnh gốc
    ctx.drawImage(img, 0, 0, w, h);

    // Format thời gian ngày giờ hiện tại
    const now = new Date();
    const pad = n => String(n).padStart(2, '0');
    const timeStr = `${pad(now.getDate())}/${pad(now.getMonth()+1)}/${now.getFullYear()} ${pad(now.getHours())}:${pad(now.getMinutes())}:${pad(now.getSeconds())}`;

    // Chiều cao khung watermark
    const bannerHeight = Math.max(76, Math.round(h * 0.12));
    const bannerY = h - bannerHeight;

    // Dải nền đen bán trong suốt
    const grad = ctx.createLinearGradient(0, bannerY, 0, h);
    grad.addColorStop(0, 'rgba(15, 23, 42, 0.82)');
    grad.addColorStop(1, 'rgba(2, 6, 23, 0.94)');
    ctx.fillStyle = grad;
    ctx.fillRect(0, bannerY, w, bannerHeight);

    // Dải viền cam nổi bật
    ctx.fillStyle = '#f59e0b';
    ctx.fillRect(0, bannerY, w, Math.max(3, Math.round(bannerHeight * 0.04)));

    // Tính kích thước chữ theo kích thước ảnh
    const fontSizeMain = Math.max(14, Math.round(bannerHeight * 0.28));
    const fontSizeSub  = Math.max(11, Math.round(bannerHeight * 0.22));
    const paddingX     = Math.max(16, Math.round(w * 0.025));
    const lineSpacing  = Math.round(bannerHeight * 0.29);

    ctx.textBaseline = 'top';

    // Dòng 1: Thời gian & Tên thương hiệu
    ctx.font = `bold ${fontSizeMain}px sans-serif`;
    ctx.fillStyle = '#ffffff';
    ctx.fillText(`🕒 ${timeStr}`, paddingX, bannerY + Math.round(bannerHeight * 0.14));

    const brandText = 'GERVIN WOOD';
    const brandWidth = ctx.measureText(brandText).width;
    ctx.fillStyle = '#fbbf24';
    ctx.fillText(brandText, w - brandWidth - paddingX, bannerY + Math.round(bannerHeight * 0.14));

    // Dòng 2: Tên & Mã khách hàng
    ctx.font = `bold ${fontSizeSub}px sans-serif`;
    ctx.fillStyle = '#38bdf8';
    const custIdentity = `👤 ${info.code ? '[' + info.code + '] ' : ''}${info.name}`;
    ctx.fillText(custIdentity, paddingX, bannerY + Math.round(bannerHeight * 0.14) + lineSpacing);

    // Dòng 3: Toạ độ GPS / Địa chỉ
    let locStr = '';
    if (info.coords) locStr += `📍 ${info.coords}`;
    if (info.address) locStr += (locStr ? '  |  ' : '📍 ') + info.address;
    if (!locStr) locStr = '📍 Đã chụp tại hiện trường';

    ctx.font = `${Math.max(10, fontSizeSub - 2)}px sans-serif`;
    ctx.fillStyle = '#cbd5e1';
    ctx.fillText(locStr, paddingX, bannerY + Math.round(bannerHeight * 0.14) + lineSpacing * 1.88);

    return canvas.toDataURL('image/jpeg', 0.85);
}

function addCustomerPhotoPreview(dataUrl, mode, isExisting) {
    const previewsContainer = document.getElementById(mode + '-photo-previews');
    const emptyHint         = document.getElementById(mode + '-photo-empty-hint');

    if (emptyHint) emptyHint.classList.add('hidden');

    const itemDiv = document.createElement('div');
    itemDiv.className = 'relative group w-20 h-20 rounded-xl overflow-hidden border border-neutral-300 shadow-sm shrink-0 bg-neutral-100';

    const fullSrc = isExisting ? (dataUrl.startsWith('http') || dataUrl.startsWith('/') ? dataUrl : '/' + dataUrl) : dataUrl;

    itemDiv.innerHTML = `
        <img src="${fullSrc}" class="w-full h-full object-cover cursor-pointer hover:scale-105 transition-transform" onclick="openImageLightbox('${fullSrc}', 'Ảnh chụp khách hàng')">
        <button type="button" onclick="removeCustomerPhoto(this, '${mode}')" class="absolute top-1 right-1 w-5 h-5 bg-rose-600 hover:bg-rose-700 text-white rounded-full flex items-center justify-center text-xs leading-none shadow-md transition-transform hover:scale-110" title="Xóa ảnh">&times;</button>
        <div class="absolute bottom-0 inset-x-0 bg-neutral-900/60 text-[9px] text-white text-center py-0.5 truncate px-1">
            ${isExisting ? 'Đã lưu' : 'Mới'}
        </div>
    `;

    const hiddenInput = document.createElement('input');
    hiddenInput.type = 'hidden';
    if (isExisting) {
        hiddenInput.name = 'keep_photos[]';
        hiddenInput.value = dataUrl;
    } else {
        hiddenInput.name = 'photo_data[]';
        hiddenInput.value = dataUrl;
    }

    itemDiv.appendChild(hiddenInput);
    previewsContainer.appendChild(itemDiv);
}

function removeCustomerPhoto(btn, mode) {
    const item = btn.closest('.relative');
    if (item) item.remove();

    const previewsContainer = document.getElementById(mode + '-photo-previews');
    const emptyHint         = document.getElementById(mode + '-photo-empty-hint');
    if (previewsContainer && previewsContainer.querySelectorAll('.relative').length === 0) {
        if (emptyHint) emptyHint.classList.remove('hidden');
    }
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
@endcan

{{-- Modal Lọc --}}
<x-modal name="filter-modal" maxWidth="lg">
    <div class="px-6 py-4 border-b border-neutral-200 flex items-center justify-between">
        <h5 class="font-semibold text-base">Lọc khách hàng</h5>
        <button type="button" onclick="closeModal('filter-modal')" class="text-secondary-light hover:text-neutral-700 text-xl leading-none">&times;</button>
    </div>
    <form action="{{ route('customers.index') }}" method="GET" id="customerFilterModalForm">
        <input type="hidden" name="per_page" value="{{ $perPage }}">
        <input type="hidden" name="search" value="{{ $search }}">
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
                <label class="form-label font-semibold text-sm text-neutral-600 mb-1.5 block">Thời gian phát sinh / Thanh toán</label>
                <x-flexible-date-filter :dateMode="$dateMode" :dateVal="$dateVal" :standalone="false" formId="customerFilterModalForm" prefix="modal_cust_fdf" />
            </div>
        </div>
        <div class="px-6 py-4 border-t border-neutral-200 flex gap-3">
            <button type="submit" class="btn btn-primary px-5 py-2.5 rounded-lg">Áp dụng lọc</button>
            <button type="button" onclick="closeModal('filter-modal')" class="btn btn-neutral px-5 py-2.5 rounded-lg">Hủy</button>
        </div>
    </form>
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
                    <button type="button" id="ov-toggle-add-payment"
                        onclick="document.getElementById('ov-add-payment-block').classList.toggle('hidden'); this.classList.toggle('hidden')"
                        style="background:#f3f4f6; color:#4f46e5; border:1px dashed #c7d2fe; padding:4px 10px; border-radius:6px; font-size:11px; font-weight:600; cursor:pointer; display:flex; align-items:center; gap:4px; transition:all 0.2s;">
                        <iconify-icon icon="lucide:plus" style="font-size:12px;"></iconify-icon>
                        Thêm thanh toán
                    </button>
                </div>

                {{-- Add payment form block inside modal --}}
                <div id="ov-add-payment-block" class="hidden" style="background:#f5f3ff; border:1px solid #ddd6fe; border-radius:12px; padding:12px;">
                    <form id="ov-add-payment-form" method="POST" style="display:flex; flex-direction:column; gap:10px;">
                        @csrf
                        <div style="display:grid; grid-template-columns:1fr 1.2fr; gap:8px;">
                            <div>
                                <label style="font-size:11px; font-weight:600; color:#4b5563; display:block; margin-bottom:3px;">Ngày</label>
                                <input type="date" name="payment_date" value="{{ date('Y-m-d') }}" required
                                    style="width:100%; padding:6px 10px; border:1px solid #cbd5e0; border-radius:6px; font-size:12px; box-sizing:border-box;">
                            </div>
                            <div>
                                <label style="font-size:11px; font-weight:600; color:#4b5563; display:block; margin-bottom:3px;">Số tiền (₫)</label>
                                <input type="number" name="amount" min="1" required placeholder="Nhập số tiền"
                                    style="width:100%; padding:6px 10px; border:1px solid #cbd5e0; border-radius:6px; font-size:12px; box-sizing:border-box;">
                            </div>
                        </div>
                        <div>
                            <label style="font-size:11px; font-weight:600; color:#4b5563; display:block; margin-bottom:3px;">Hình thức</label>
                            <select name="payment_method" style="width:100%; padding:6px 10px; border:1px solid #cbd5e0; border-radius:6px; font-size:12px; background:white;">
                                <option value="cash">Tiền mặt</option>
                                <option value="transfer">Chuyển khoản</option>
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
                            <button type="button" onclick="document.getElementById('ov-add-payment-block').classList.add('hidden'); document.getElementById('ov-toggle-add-payment').classList.remove('hidden')"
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
                <input id="ecp-amount" type="number" name="amount" min="1" required
                    style="width:100%; padding:9px 12px; border:1.5px solid #d1d5db; border-radius:8px; font-size:13px; outline:none; box-sizing:border-box;">
            </div>
        </div>
        <div>
            <label style="font-size:12px; font-weight:600; color:#374151; display:block; margin-bottom:5px;">Hình thức</label>
            <select id="ecp-method" name="payment_method"
                style="width:100%; padding:9px 12px; border:1.5px solid #d1d5db; border-radius:8px; font-size:13px; outline:none; box-sizing:border-box; background:white;">
                <option value="cash">💵 Tiền mặt</option>
                <option value="transfer">🏦 Chuyển khoản</option>
                <option value="other">📋 Khác</option>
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

function openEditCustPayment(customerId, pmt) {
    const actionUrl = `/customers/${customerId}/payments/${pmt.id}`;
    document.getElementById('edit-cust-payment-form').action = actionUrl;
    document.getElementById('ecp-date').value = pmt.payment_date;
    document.getElementById('ecp-amount').value = pmt.amount;
    document.getElementById('ecp-method').value = pmt.payment_method;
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
    const ovAddOrderSelect = document.getElementById('ov-add-payment-order');
    if (ovAddOrderSelect) {
        const urlParams = new URLSearchParams(window.location.search);
        const targetOrderId = urlParams.get('order_id');
        ovAddOrderSelect.innerHTML = '<option value="">-- Không liên kết đơn cụ thể (Cấn trừ chung) --</option>' + 
            window.lastCustomerOrders.map(o => `<option value="${o.id}" ${targetOrderId == o.id ? 'selected' : ''}>${o.order_code} (${ovFmt(o.total_amount)}₫)</option>`).join('');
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

    // Set Action URL for Add Payment Form
    document.getElementById('ov-add-payment-form').action = '/customers/' + data.customer.id + '/payments';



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
            const methodColor = p.payment_method === 'cash' 
                ? 'background:#fef3c7;color:#d97706;' 
                : (p.payment_method === 'transfer' ? 'background:#dbeafe;color:#2563eb;' : 'background:#f3f4f6;color:#4b5563;');
            
            const orderLink = p.order_code 
                ? `<div style="font-size:10px;color:#4f46e5;margin-top:2px;">Liên kết: <strong>${p.order_code}</strong></div>` 
                : '';
                
            const noteStr = p.note ? `<div style="font-size:10px;color:#6b7280;margin-top:2px;">${p.note}</div>` : '';
            
            const pDataJson = JSON.stringify(p).replace(/"/g, '&quot;');
            
            return `
                <div style="background:#fff; border:1px solid #e2e8f0; border-radius:8px; padding:10px; display:flex; align-items:start; justify-content:space-between; gap:10px;">
                    <div style="flex:1; min-w-0;">
                        <div style="display:flex; align-items:center; gap:6px;">
                            <span style="font-size:11px; font-weight:600; color:#374151;">${p.payment_date_formatted}</span>
                            <span style="font-size:9px; padding:1px 5px; border-radius:4px; font-weight:600; ${methodColor}">${p.payment_method_label}</span>
                        </div>
                        <div style="font-size:13px; font-weight:700; color:#059669; margin-top:2px;">+${ovFmt(p.amount)}₫</div>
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
.ts-dropdown {
    z-index: 999999 !important;
    max-height: 200px !important;
    overflow-y: auto !important;
    border-radius: 8px !important;
}
#edit-customer-modal [data-modal-content],
#create-customer-modal [data-modal-content] {
    max-height: 95vh !important;
    display: flex !important;
    flex-direction: column !important;
    overflow: hidden !important;
}
</style>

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
</script>

@endsection
