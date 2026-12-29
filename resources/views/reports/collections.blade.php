@extends('layout.layout')

@php
    $title = 'Báo cáo tiền về';
    $subTitle = 'Phân bổ tiền về theo thứ tự ưu tiên loại đơn';
@endphp

@section('content')

    {{-- Thanh Điều Hướng & Bộ Lọc --}}
    <div class="card border border-neutral-200 rounded-xl mb-4 shadow-sm bg-white">
        <div class="card-body p-3.5 flex flex-col md:flex-row items-center justify-between gap-3">

            {{-- Phía Trái: Tiêu Đề --}}
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl {{ $viewMode === 'month' ? 'bg-emerald-50 text-emerald-600 border border-emerald-200' : ($viewMode === 'range' ? 'bg-blue-50 text-blue-600 border border-blue-200' : 'bg-primary-50 text-primary-600 border border-primary-200') }} flex items-center justify-center shrink-0 shadow-xs">
                    <iconify-icon icon="solar:wallet-money-bold-duotone" class="text-xl"></iconify-icon>
                </div>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h4 class="text-sm md:text-base font-bold text-neutral-900 m-0">
                            @if($viewMode === 'month')
                                Báo cáo tiền về Tháng {{ $month }}/{{ $year }}
                            @elseif($viewMode === 'range')
                                Báo cáo tiền về từ {{ \Carbon\Carbon::parse($fromDate)->format('d/m/Y') }} đến {{ \Carbon\Carbon::parse($toDate)->format('d/m/Y') }}
                            @else
                                Báo cáo tiền về ngày {{ \Carbon\Carbon::parse($selectedDate)->format('d/m/Y') }}
                            @endif
                            @if($selectedStaffUser)
                                <span class="text-primary-600 font-bold"> - {{ $selectedStaffUser->name }}</span>
                            @endif
                        </h4>
                        <span class="inline-flex items-center gap-1 text-[11px] font-bold px-2 py-0.5 rounded-md bg-emerald-100/90 text-emerald-800 border border-emerald-300">
                            <iconify-icon icon="solar:layers-minimalistic-bold-duotone" class="text-xs"></iconify-icon>
                            <span>{{ $viewMode === 'month' ? 'Theo Tháng' : ($viewMode === 'range' ? 'Khoảng Ngày' : 'Theo Ngày') }}</span>
                        </span>
                    </div>
                </div>
            </div>

            {{-- Phía Phải: Bộ lọc ngày/tháng, Lọc chi tiết, Xóa lọc, Xuất Excel --}}
            <div class="flex items-center gap-2 flex-wrap">
                <x-flexible-date-filter :dateMode="$dateMode" :dateVal="$dateVal" :showAll="false" :showYear="false" />

                <button type="button" onclick="openModal('collections-filter-modal')"
                    class="btn bg-light-600 text-sm btn-sm px-2.5 py-2 rounded-lg flex items-center gap-2 {{ $activeFilterCount > 0 ? 'border border-primary-300 text-primary-700 font-semibold' : '' }}">
                    <iconify-icon icon="solar:filter-outline" class="icon text-xl line-height-1"></iconify-icon>
                    <span>Lọc</span>
                    @if($activeFilterCount > 0)
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-bold bg-primary-600 text-white">{{ $activeFilterCount }}</span>
                    @endif
                </button>

                @if($isFiltered)
                    <a href="{{ route('reports.collections') }}" class="btn text-sm btn-sm px-2 py-2 rounded-lg flex items-center gap-2">
                        <iconify-icon icon="solar:close-circle-outline" class="icon text-xl line-height-1"></iconify-icon>
                        Xóa lọc
                    </a>
                @endif

                <a href="{{ route('reports.revenue', ['tab' => 'debt', 'view_mode' => $viewMode, 'year' => $year, 'month' => $month, 'date' => $selectedDate]) }}"
                    class="btn bg-neutral-100 hover:bg-neutral-200 text-neutral-700 text-xs font-semibold px-3 py-2 rounded-lg flex items-center gap-1.5">
                    <iconify-icon icon="solar:chart-2-bold-duotone" class="text-sm text-primary-600"></iconify-icon>
                    <span>Báo cáo doanh thu</span>
                </a>

                <a href="{{ route('reports.collections.export', request()->query()) }}"
                    class="btn bg-success-600 hover:bg-success-700 text-white text-sm btn-sm px-3 py-2 rounded-lg flex items-center gap-1.5 font-semibold shadow-xs">
                    <iconify-icon icon="solar:file-download-outline" class="icon text-lg line-height-1"></iconify-icon>
                    <span>Xuất Excel</span>
                </a>
            </div>
        </div>
    </div>

    {{-- Khối KPI Tổng Hợp Tiền Về & Phân Bổ Theo 5 Nhóm + Trả Nợ Cũ --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-7 gap-2.5 mb-4">
        <div class="card border border-emerald-300 rounded-xl bg-emerald-50/60 p-3 shadow-xs">
            <div class="text-[10px] font-bold uppercase text-emerald-800">Tổng tiền về</div>
            <div class="text-base font-extrabold text-emerald-700 mt-0.5">{{ number_format($totals['paid_in_period'], 0, ',', '.') }} đ</div>
            <div class="text-[10px] text-emerald-700/80 mt-0.5">{{ count($tableRows) }} KH đang hiển thị</div>
        </div>

        <div class="card border border-neutral-200 rounded-xl bg-white p-3 shadow-xs">
            <div class="text-[10px] font-bold uppercase text-amber-700">1. Tiền về Min-Late</div>
            <div class="text-sm font-extrabold text-amber-700 mt-0.5">{{ number_format($totals['alloc_min_late'], 0, ',', '.') }} đ</div>
            <div class="text-[10px] text-neutral-500 mt-0.5">DS: <strong>{{ number_format($totals['rev_min_late'], 0, ',', '.') }}</strong></div>
        </div>

        <div class="card border border-neutral-200 rounded-xl bg-white p-3 shadow-xs">
            <div class="text-[10px] font-bold uppercase text-orange-700">2. Tiền về Flywood</div>
            <div class="text-sm font-extrabold text-orange-700 mt-0.5">{{ number_format($totals['alloc_flywood'], 0, ',', '.') }} đ</div>
            <div class="text-[10px] text-neutral-500 mt-0.5">DS: <strong>{{ number_format($totals['rev_flywood'], 0, ',', '.') }}</strong></div>
        </div>

        <div class="card border border-neutral-200 rounded-xl bg-white p-3 shadow-xs">
            <div class="text-[10px] font-bold uppercase text-teal-700">3. Tiền về Late BM</div>
            <div class="text-sm font-extrabold text-teal-700 mt-0.5">{{ number_format($totals['alloc_late_bm'], 0, ',', '.') }} đ</div>
            <div class="text-[10px] text-neutral-500 mt-0.5">DS: <strong>{{ number_format($totals['rev_late_bm'], 0, ',', '.') }}</strong></div>
        </div>

        <div class="card border border-neutral-200 rounded-xl bg-white p-3 shadow-xs">
            <div class="text-[10px] font-bold uppercase text-cyan-700">4. Tiền về Cánh Kính</div>
            <div class="text-sm font-extrabold text-cyan-700 mt-0.5">{{ number_format($totals['alloc_glass'], 0, ',', '.') }} đ</div>
            <div class="text-[10px] text-neutral-500 mt-0.5">DS: <strong>{{ number_format($totals['rev_glass'], 0, ',', '.') }}</strong></div>
        </div>

        <div class="card border border-neutral-200 rounded-xl bg-white p-3 shadow-xs">
            <div class="text-[10px] font-bold uppercase text-indigo-700">5. Tiền về Acrylic</div>
            <div class="text-sm font-extrabold text-indigo-700 mt-0.5">{{ number_format($totals['alloc_acrylic'], 0, ',', '.') }} đ</div>
            <div class="text-[10px] text-neutral-500 mt-0.5">DS: <strong>{{ number_format($totals['rev_acrylic'], 0, ',', '.') }}</strong></div>
        </div>

        <div class="card border border-neutral-200 rounded-xl bg-neutral-50 p-3 shadow-xs">
            <div class="text-[10px] font-bold uppercase text-neutral-600">6. Dư chuyển tháng sau</div>
            <div class="text-sm font-extrabold text-neutral-800 mt-0.5">{{ number_format($totals['alloc_excess'], 0, ',', '.') }} đ</div>
            <div class="text-[10px] text-neutral-500 mt-0.5">Dư T.trước: <strong>{{ number_format($totals['carryover_in'], 0, ',', '.') }}</strong></div>
        </div>
    </div>

    {{-- Thanh Lọc Nhanh Nhóm Khách Hàng --}}
    <div class="flex items-center justify-between gap-3 mb-3 flex-wrap">
        <div class="flex items-center gap-2 flex-wrap">
            <span class="text-xs font-bold text-neutral-600 uppercase tracking-wider flex items-center gap-1.5 mr-1">
                <iconify-icon icon="solar:users-group-rounded-bold-duotone" class="text-base text-primary-600"></iconify-icon>
                Lọc nhanh:
            </span>

            <a href="{{ route('reports.collections', array_merge(request()->query(), ['segment' => 'has_payment'])) }}"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all {{ $segment === 'has_payment' ? 'border border-emerald-600 bg-emerald-600 text-white shadow-xs' : 'border border-neutral-200 bg-white text-neutral-700 hover:bg-neutral-50' }}">
                <span>Có tiền về</span>
                <span class="px-1.5 py-0.2 rounded-full text-[10px] font-bold {{ $segment === 'has_payment' ? 'bg-white/20 text-white' : 'bg-emerald-100 text-emerald-700' }}">{{ $counts['has_payment'] }}</span>
            </a>

            <a href="{{ route('reports.collections', array_merge(request()->query(), ['segment' => 'special'])) }}"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all {{ $segment === 'special' ? 'border border-fuchsia-600 bg-fuchsia-600 text-white shadow-xs' : 'border border-neutral-200 bg-white text-neutral-700 hover:bg-fuchsia-50/60' }}">
                <span>KH đặc biệt</span>
                <span class="px-1.5 py-0.2 rounded-full text-[10px] font-bold {{ $segment === 'special' ? 'bg-white/20 text-white' : 'bg-fuchsia-100 text-fuchsia-700' }}">{{ $counts['special'] }}</span>
            </a>

            <a href="{{ route('reports.collections', array_merge(request()->query(), ['segment' => 'active'])) }}"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all {{ $segment === 'active' ? 'border border-purple-600 bg-purple-600 text-white shadow-xs' : 'border border-neutral-200 bg-white text-neutral-700 hover:bg-neutral-50' }}">
                <span>Có phát sinh đơn / tiền</span>
                <span class="px-1.5 py-0.2 rounded-full text-[10px] font-bold {{ $segment === 'active' ? 'bg-white/20 text-white' : 'bg-purple-100 text-purple-700' }}">{{ $counts['active'] }}</span>
            </a>

            <a href="{{ route('reports.collections', array_merge(request()->query(), ['segment' => 'excess'])) }}"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all {{ $segment === 'excess' ? 'border border-amber-600 bg-amber-600 text-white shadow-xs' : 'border border-neutral-200 bg-white text-neutral-700 hover:bg-neutral-50' }}">
                <span>Dư chuyển tháng sau</span>
                <span class="px-1.5 py-0.2 rounded-full text-[10px] font-bold {{ $segment === 'excess' ? 'bg-white/20 text-white' : 'bg-amber-100 text-amber-800' }}">{{ $counts['excess'] }}</span>
            </a>

            <a href="{{ route('reports.collections', array_merge(request()->query(), ['segment' => 'all'])) }}"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all {{ $segment === 'all' ? 'border border-primary-600 bg-primary-600 text-white shadow-xs' : 'border border-neutral-200 bg-white text-neutral-700 hover:bg-neutral-50' }}">
                <span>Tất cả KH</span>
                <span class="px-1.5 py-0.2 rounded-full text-[10px] font-bold {{ $segment === 'all' ? 'bg-white/20 text-white' : 'bg-neutral-100 text-neutral-700' }}">{{ $counts['all'] }}</span>
            </a>
        </div>

        <div class="text-xs text-neutral-500 font-medium">
            Hiển thị: <strong class="text-neutral-900 font-bold">{{ count($tableRows) }}</strong> / {{ $counts['all'] }} khách hàng
        </div>
    </div>

    {{-- Bảng Báo Cáo Tiền Về Chuẩn Phong Cách Bảng Công Nợ & Doanh Số --}}
    <div class="card border border-neutral-300 rounded-xl shadow-sm bg-white overflow-hidden mb-6">
        <div class="table-responsive revenue-sticky-wrap">
            <table class="table-excel mb-0">
                <thead>
                    <tr class="header-khaki-row text-center font-bold text-[11px] uppercase text-neutral-900 border-b border-neutral-400 bg-stone-200">
                        <th rowspan="2" class="w-10 border-r border-neutral-400">STT</th>
                        <th rowspan="2" class="w-20 border-r border-neutral-400">Mã KH</th>
                        <th rowspan="2" class="w-52 border-r border-neutral-400 text-left pl-2" title="Khách Hàng">
                            <div>Tên KH</div>
                            @if($selectedStaffUser)
                                <div class="text-[10px] font-normal italic text-neutral-500 normal-case tracking-normal mt-0.5">
                                    (NV: {{ $selectedStaffUser->user_code ? $selectedStaffUser->user_code . ' - ' : '' }}{{ $selectedStaffUser->name }})
                                </div>
                            @endif
                        </th>
                        <th rowspan="2" class="w-28 border-r border-neutral-400 text-center" title="Công nợ đầu kỳ">Nợ đầu kỳ</th>
                        <th rowspan="2" class="w-28 border-r border-neutral-400 text-center" title="Dư tháng trước chuyển sang (+)">Dư T.trước (+)</th>
                        <th rowspan="2" class="w-28 border-r border-neutral-400 text-center" title="Tiền thu trong kỳ">Thu kỳ</th>
                        <th rowspan="2" class="w-32 border-r border-neutral-400 font-bold bg-amber-100" title="{{ $viewMode === 'month' ? 'Tổng tiền về trong tháng' : ($viewMode === 'range' ? 'Tổng tiền về trong kỳ' : 'Tổng tiền về trong ngày') }}">
                            Tổng tiền về
                        </th>
                        <th colspan="5" class="border-r border-neutral-400 bg-stone-300">Phân Bổ Tiền Về Theo Thứ Tự Ưu Tiên</th>
                        <th rowspan="2" class="w-28 border-r border-neutral-400" title="Dư chuyển tháng sau">Dư T.sau</th>
                        <th rowspan="2" class="w-28 font-bold" title="Công nợ cuối kỳ">Nợ cuối kỳ</th>
                    </tr>
                    <tr class="header-khaki-sub-row text-center font-bold text-[10px] uppercase text-neutral-800 border-b border-neutral-300 bg-stone-200">
                        <th class="w-28 border-r border-neutral-400">1. Min-Late</th>
                        <th class="w-28 border-r border-neutral-400">2. Flywood</th>
                        <th class="w-28 border-r border-neutral-400">3. Late BM</th>
                        <th class="w-28 border-r border-neutral-400">4. Cánh Kính</th>
                        <th class="w-28 border-r border-neutral-400">5. Acrylic</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-300 text-[11px] text-neutral-800">
                    {{-- Dòng Vàng Tổng Cộng --}}
                    <tr class="row-total-day font-bold text-xs">
                        <td class="text-center py-2">—</td>
                        <td class="text-center py-2">—</td>
                        <td class="py-2 pl-2 uppercase font-black">
                            {{ $viewMode === 'month' ? 'TỔNG CỘNG THÁNG' : ($viewMode === 'range' ? 'TỔNG CỘNG KỲ' : 'TỔNG CỘNG NGÀY') }}
                        </td>
                        <td class="py-2 pr-2 text-right font-black">
                            {{ $totals['start_month_debt'] != 0 ? number_format($totals['start_month_debt'], 0, ',', '.') : '-' }}
                        </td>
                        <td class="py-2 pr-2 text-right font-bold">
                            {{ $totals['carryover_in'] > 0 ? number_format($totals['carryover_in'], 0, ',', '.') : '-' }}
                        </td>
                        <td class="py-2 pr-2 text-right font-bold">
                            {{ $totals['cash_paid_in_period'] > 0 ? number_format($totals['cash_paid_in_period'], 0, ',', '.') : '-' }}
                        </td>
                        <td class="py-2 pr-2 text-right font-black">
                            {{ $totals['paid_in_period'] > 0 ? number_format($totals['paid_in_period'], 0, ',', '.') : '-' }}
                        </td>
                        <td class="py-2 pr-2 text-right">
                            <div>{{ $totals['alloc_min_late'] > 0 ? number_format($totals['alloc_min_late'], 0, ',', '.') : '-' }}</div>
                            @if($totals['rev_min_late'] > 0)<div class="text-[9.5px] font-normal text-amber-900/70">DS: {{ number_format($totals['rev_min_late'], 0, ',', '.') }}</div>@endif
                        </td>
                        <td class="py-2 pr-2 text-right">
                            <div>{{ $totals['alloc_flywood'] > 0 ? number_format($totals['alloc_flywood'], 0, ',', '.') : '-' }}</div>
                            @if($totals['rev_flywood'] > 0)<div class="text-[9.5px] font-normal text-amber-900/70">DS: {{ number_format($totals['rev_flywood'], 0, ',', '.') }}</div>@endif
                        </td>
                        <td class="py-2 pr-2 text-right">
                            <div>{{ $totals['alloc_late_bm'] > 0 ? number_format($totals['alloc_late_bm'], 0, ',', '.') : '-' }}</div>
                            @if($totals['rev_late_bm'] > 0)<div class="text-[9.5px] font-normal text-amber-900/70">DS: {{ number_format($totals['rev_late_bm'], 0, ',', '.') }}</div>@endif
                        </td>
                        <td class="py-2 pr-2 text-right">
                            <div>{{ $totals['alloc_glass'] > 0 ? number_format($totals['alloc_glass'], 0, ',', '.') : '-' }}</div>
                            @if($totals['rev_glass'] > 0)<div class="text-[9.5px] font-normal text-amber-900/70">DS: {{ number_format($totals['rev_glass'], 0, ',', '.') }}</div>@endif
                        </td>
                        <td class="py-2 pr-2 text-right">
                            <div>{{ $totals['alloc_acrylic'] > 0 ? number_format($totals['alloc_acrylic'], 0, ',', '.') : '-' }}</div>
                            @if($totals['rev_acrylic'] > 0)<div class="text-[9.5px] font-normal text-amber-900/70">DS: {{ number_format($totals['rev_acrylic'], 0, ',', '.') }}</div>@endif
                        </td>
                        <td class="py-2 pr-2 text-right">
                            {{ $totals['alloc_excess'] > 0 ? number_format($totals['alloc_excess'], 0, ',', '.') : '-' }}
                        </td>
                        <td class="py-2 pr-2 text-right font-black">
                            {{ $totals['end_day_debt'] != 0 ? number_format($totals['end_day_debt'], 0, ',', '.') : '-' }}
                        </td>
                    </tr>

                    @forelse($tableRows as $idx => $row)
                        @php
                            $rowStaffName = !empty($row['users']) && $row['users']->isNotEmpty() ? $row['users']->pluck('name')->implode(', ') : null;
                        @endphp
                        <tr class="{{ !empty($row['is_special']) ? 'bg-purple-50/40 hover:bg-purple-50/70' : 'bg-white hover:bg-neutral-50' }} transition-colors">
                            <td class="text-center py-1.5 border-r border-neutral-300 text-neutral-500 font-medium">{{ $idx + 1 }}</td>
                            <td class="text-center py-1.5 border-r border-neutral-300 font-bold text-neutral-900">{{ $row['customer_code'] }}</td>
                            <td class="py-1.5 pl-2 pr-2 border-r border-neutral-300 text-neutral-900">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <a href="{{ route('customers.show', ['customer' => $row['customer_id'], 'tab' => 'orders']) }}" target="_blank" class="font-bold text-neutral-900 hover:text-primary-600 hover:underline">
                                        {{ $row['customer_name'] }}
                                    </a>
                                    @if(!empty($row['is_special']))
                                        <span class="inline-flex items-center px-1.5 py-0.2 text-[9px] font-bold rounded bg-purple-100 text-purple-800 border border-purple-300">Đặc biệt</span>
                                    @endif
                                </div>
                                @if(!empty($row['customer_phone']) || !empty($rowStaffName))
                                    <div class="text-[10px] text-neutral-500 font-normal flex items-center gap-1.5 mt-0.5">
                                        @if(!empty($row['customer_phone']))
                                            <span>{{ $row['customer_phone'] }}</span>
                                        @endif
                                        @if(!empty($row['customer_phone']) && !empty($rowStaffName))
                                            <span>•</span>
                                        @endif
                                        @if(!empty($rowStaffName))
                                            <span class="italic">NV: {{ $rowStaffName }}</span>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td class="py-1.5 pr-2 text-right border-r border-neutral-300">
                                {{ $row['start_month_debt'] != 0 ? number_format($row['start_month_debt'], 0, ',', '.') : '-' }}
                            </td>
                            <td class="py-1.5 pr-2 text-right border-r border-neutral-300 {{ $row['carryover_in'] > 0 ? 'text-blue-700 font-bold bg-blue-50/40' : 'text-neutral-400' }}">
                                {{ $row['carryover_in'] > 0 ? number_format($row['carryover_in'], 0, ',', '.') : '-' }}
                            </td>
                            <td class="py-1.5 pr-2 text-right border-r border-neutral-300 {{ $row['cash_paid_in_period'] > 0 ? 'text-neutral-800 font-semibold' : 'text-neutral-400' }}">
                                {{ $row['cash_paid_in_period'] > 0 ? number_format($row['cash_paid_in_period'], 0, ',', '.') : '-' }}
                            </td>
                            <td class="py-1.5 pr-2 text-right border-r border-neutral-300 {{ $row['paid_in_period'] > 0 ? 'text-emerald-700 font-extrabold bg-emerald-50' : 'text-neutral-400' }}">
                                {{ $row['paid_in_period'] > 0 ? number_format($row['paid_in_period'], 0, ',', '.') : '-' }}
                            </td>
                            <td class="py-1.5 pr-2 text-right border-r border-neutral-300 {{ $row['alloc_min_late'] > 0 ? 'text-amber-700 font-bold' : 'text-neutral-400' }}">
                                <div>{{ $row['alloc_min_late'] > 0 ? number_format($row['alloc_min_late'], 0, ',', '.') : '-' }}</div>
                                @if($row['rev_min_late'] > 0)<div class="text-[9.5px] font-normal text-neutral-400">DS: {{ number_format($row['rev_min_late'], 0, ',', '.') }}</div>@endif
                            </td>
                            <td class="py-1.5 pr-2 text-right border-r border-neutral-300 {{ $row['alloc_flywood'] > 0 ? 'text-orange-700 font-bold' : 'text-neutral-400' }}">
                                <div>{{ $row['alloc_flywood'] > 0 ? number_format($row['alloc_flywood'], 0, ',', '.') : '-' }}</div>
                                @if($row['rev_flywood'] > 0)<div class="text-[9.5px] font-normal text-neutral-400">DS: {{ number_format($row['rev_flywood'], 0, ',', '.') }}</div>@endif
                            </td>
                            <td class="py-1.5 pr-2 text-right border-r border-neutral-300 {{ $row['alloc_late_bm'] > 0 ? 'text-teal-700 font-bold' : 'text-neutral-400' }}">
                                <div>{{ $row['alloc_late_bm'] > 0 ? number_format($row['alloc_late_bm'], 0, ',', '.') : '-' }}</div>
                                @if($row['rev_late_bm'] > 0)<div class="text-[9.5px] font-normal text-neutral-400">DS: {{ number_format($row['rev_late_bm'], 0, ',', '.') }}</div>@endif
                            </td>
                            <td class="py-1.5 pr-2 text-right border-r border-neutral-300 {{ $row['alloc_glass'] > 0 ? 'text-cyan-700 font-bold' : 'text-neutral-400' }}">
                                <div>{{ $row['alloc_glass'] > 0 ? number_format($row['alloc_glass'], 0, ',', '.') : '-' }}</div>
                                @if($row['rev_glass'] > 0)<div class="text-[9.5px] font-normal text-neutral-400">DS: {{ number_format($row['rev_glass'], 0, ',', '.') }}</div>@endif
                            </td>
                            <td class="py-1.5 pr-2 text-right border-r border-neutral-300 {{ $row['alloc_acrylic'] > 0 ? 'text-indigo-700 font-bold' : 'text-neutral-400' }}">
                                <div>{{ $row['alloc_acrylic'] > 0 ? number_format($row['alloc_acrylic'], 0, ',', '.') : '-' }}</div>
                                @if($row['rev_acrylic'] > 0)<div class="text-[9.5px] font-normal text-neutral-400">DS: {{ number_format($row['rev_acrylic'], 0, ',', '.') }}</div>@endif
                            </td>
                            <td class="py-1.5 pr-2 text-right border-r border-neutral-300 {{ $row['alloc_excess'] > 0 ? 'text-neutral-800 font-bold bg-amber-50/40' : 'text-neutral-400' }}">
                                {{ $row['alloc_excess'] > 0 ? number_format($row['alloc_excess'], 0, ',', '.') : '-' }}
                            </td>
                            <td class="py-1.5 pr-2 text-right font-semibold text-neutral-800">
                                {{ $row['end_day_debt'] != 0 ? number_format($row['end_day_debt'], 0, ',', '.') : '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="14" class="py-6 px-4 text-neutral-500 text-xs text-center">
                                Chưa có dữ liệu tiền về trong khoảng thời gian đã chọn.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Modal Bộ Lọc Chi Tiết Báo Cáo Tiền Về --}}
    <x-modal name="collections-filter-modal" maxWidth="2xl">
        <div class="px-6 py-4 border-b border-neutral-200 flex items-center justify-between bg-neutral-50/70">
            <div class="flex items-center gap-2.5">
                <span class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 border border-emerald-200 flex items-center justify-center">
                    <iconify-icon icon="solar:filter-bold-duotone" class="text-lg"></iconify-icon>
                </span>
                <div>
                    <h5 class="font-bold text-base text-neutral-800 m-0">Bộ lọc Báo cáo Tiền về</h5>
                    <p class="text-[11px] text-neutral-500 m-0">Lọc theo tháng, khoảng ngày, khách hàng, nhân viên &amp; loại đơn</p>
                </div>
            </div>
            <button type="button" onclick="closeModal('collections-filter-modal')" class="text-neutral-400 hover:text-neutral-700 text-xl leading-none">&times;</button>
        </div>

        <form method="GET" action="{{ route('reports.collections') }}" id="collections-filter-form">
            <input type="hidden" name="segment" value="{{ $segment }}">
            <div class="p-6 space-y-5 max-h-[75vh] overflow-y-auto">
                <div class="space-y-3">
                    <div class="text-xs font-bold uppercase tracking-wider text-primary-700 border-b border-neutral-100 pb-1.5">1. Thời gian báo cáo</div>
                    <div class="grid grid-cols-3 gap-3">
                        <label class="border-2 rounded-xl p-2.5 cursor-pointer flex flex-col items-center text-center gap-1 {{ $viewMode === 'month' ? 'border-primary-600 bg-primary-50/50' : 'border-neutral-200 bg-white' }}" onclick="selectColFilterMode('month')">
                            <input type="radio" name="view_mode" value="month" id="col_mode_month" class="hidden" {{ $viewMode === 'month' ? 'checked' : '' }}>
                            <span class="text-xs font-bold">Theo Tháng</span>
                        </label>
                        <label class="border-2 rounded-xl p-2.5 cursor-pointer flex flex-col items-center text-center gap-1 {{ $viewMode === 'range' ? 'border-primary-600 bg-primary-50/50' : 'border-neutral-200 bg-white' }}" onclick="selectColFilterMode('range')">
                            <input type="radio" name="view_mode" value="range" id="col_mode_range" class="hidden" {{ $viewMode === 'range' ? 'checked' : '' }}>
                            <span class="text-xs font-bold">Khoảng Ngày</span>
                        </label>
                        <label class="border-2 rounded-xl p-2.5 cursor-pointer flex flex-col items-center text-center gap-1 {{ $viewMode === 'day' ? 'border-primary-600 bg-primary-50/50' : 'border-neutral-200 bg-white' }}" onclick="selectColFilterMode('day')">
                            <input type="radio" name="view_mode" value="day" id="col_mode_day" class="hidden" {{ $viewMode === 'day' ? 'checked' : '' }}>
                            <span class="text-xs font-bold">Theo Ngày</span>
                        </label>
                    </div>

                    <div id="col-filter-month-wrap" class="{{ $viewMode === 'month' ? 'grid grid-cols-2 gap-3' : 'hidden' }}">
                        <div>
                            <label class="text-xs font-semibold text-neutral-600 mb-1 block">Tháng</label>
                            <select name="month" class="form-select rounded-lg text-xs">
                                @for($m = 1; $m <= 12; $m++)
                                    <option value="{{ $m }}" {{ $month == $m ? 'selected' : '' }}>Tháng {{ $m }}</option>
                                @endfor
                            </select>
                        </div>
                        <div>
                            <label class="text-xs font-semibold text-neutral-600 mb-1 block">Năm</label>
                            <select name="year" class="form-select rounded-lg text-xs">
                                @for($y = now()->year - 2; $y <= now()->year + 1; $y++)
                                    <option value="{{ $y }}" {{ $year == $y ? 'selected' : '' }}>Năm {{ $y }}</option>
                                @endfor
                            </select>
                        </div>
                    </div>

                    <div id="col-filter-range-wrap" class="{{ $viewMode === 'range' ? 'grid grid-cols-2 gap-3' : 'hidden' }}">
                        <div>
                            <label class="text-xs font-semibold text-neutral-600 mb-1 block">Từ ngày</label>
                            <input type="date" name="from_date" value="{{ $fromDate }}" max="{{ $todayDate }}" class="form-control rounded-lg text-xs">
                        </div>
                        <div>
                            <label class="text-xs font-semibold text-neutral-600 mb-1 block">Đến ngày</label>
                            <input type="date" name="to_date" value="{{ $toDate }}" max="{{ $todayDate }}" class="form-control rounded-lg text-xs">
                        </div>
                    </div>

                    <div id="col-filter-day-wrap" class="{{ $viewMode === 'day' ? 'block' : 'hidden' }}">
                        <label class="text-xs font-semibold text-neutral-600 mb-1 block">Ngày</label>
                        <input type="date" name="date" value="{{ $selectedDate }}" max="{{ $todayDate }}" class="form-control rounded-lg text-xs">
                    </div>
                </div>

                <div class="space-y-3">
                    <div class="text-xs font-bold uppercase tracking-wider text-primary-700 border-b border-neutral-100 pb-1.5">2. Khách hàng &amp; Loại đơn</div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label class="text-xs font-semibold text-neutral-600 mb-1 block">Tìm tên / Mã KH / SĐT</label>
                            <input type="text" name="search" value="{{ $search }}" placeholder="Nhập tên hoặc mã KH..." class="form-control rounded-lg text-xs">
                        </div>
                        <div>
                            <label class="text-xs font-semibold text-neutral-600 mb-1 block">Khách hàng</label>
                            <select name="filter_customer_id" id="col_filter_customer_id" class="form-select rounded-lg text-xs">
                                <option value="">-- Tất cả khách hàng --</option>
                                @foreach($filterCustomers as $fc)
                                    <option value="{{ $fc->id }}" {{ ($reportFilters['filter_customer_id'] ?? '') == $fc->id ? 'selected' : '' }}>
                                        {{ $fc->customer_code ? "[{$fc->customer_code}] " : '' }}{{ $fc->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="text-xs font-semibold text-neutral-600 mb-1 block">Nhóm thị trường</label>
                            <select name="filter_market_group_id" class="form-select rounded-lg text-xs">
                                <option value="">-- Tất cả --</option>
                                @foreach($marketGroups as $mg)
                                    <option value="{{ $mg->id }}" {{ ($reportFilters['filter_market_group_id'] ?? '') == $mg->id ? 'selected' : '' }}>{{ $mg->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="text-xs font-semibold text-neutral-600 mb-1 block">Loại đơn</label>
                            <select name="order_type" class="form-select rounded-lg text-xs">
                                <option value="">-- Tất cả --</option>
                                <option value="min_late" {{ $orderTypeFilter === 'min_late' ? 'selected' : '' }}>Min-Late</option>
                                <option value="Flywood" {{ $orderTypeFilter === 'Flywood' ? 'selected' : '' }}>Flywood</option>
                                <option value="min_late_bm" {{ $orderTypeFilter === 'min_late_bm' ? 'selected' : '' }}>Min-Late BM</option>
                                <option value="glass" {{ $orderTypeFilter === 'glass' ? 'selected' : '' }}>Cánh Kính</option>
                                <option value="acrylic" {{ $orderTypeFilter === 'acrylic' ? 'selected' : '' }}>Acrylic</option>
                            </select>
                        </div>
                        @if(auth()->user()->hasRole('Admin') && !empty($staffUsers) && $staffUsers->isNotEmpty())
                            <div class="md:col-span-2">
                                <label class="text-xs font-semibold text-neutral-600 mb-1 block">Nhân viên phụ trách</label>
                                <select name="user_id" id="col_filter_user_id" class="form-select rounded-lg text-xs">
                                    <option value="">-- Tất cả nhân viên --</option>
                                    @foreach($staffUsers as $su)
                                        <option value="{{ $su->id }}" {{ $filterUserId == $su->id ? 'selected' : '' }}>
                                            {{ $su->user_code ? "[{$su->user_code}] " : '' }}{{ $su->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <div class="px-6 py-4 border-t border-neutral-200 flex items-center justify-between gap-3 bg-neutral-50 rounded-b-xl">
                <a href="{{ route('reports.collections') }}" class="text-xs font-semibold text-neutral-500 hover:text-danger-600">Đặt lại mặc định</a>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="closeModal('collections-filter-modal')" class="btn btn-neutral px-4 py-2 rounded-lg text-xs font-semibold">Hủy</button>
                    <button type="submit" class="btn btn-primary px-5 py-2 rounded-lg text-xs font-semibold shadow-sm">Áp dụng lọc</button>
                </div>
            </div>
        </form>
    </x-modal>

    <script>
        function selectColFilterMode(mode) {
            const mWrap = document.getElementById('col-filter-month-wrap');
            const rWrap = document.getElementById('col-filter-range-wrap');
            const dWrap = document.getElementById('col-filter-day-wrap');
            if (mWrap) mWrap.className = mode === 'month' ? 'grid grid-cols-2 gap-3' : 'hidden';
            if (rWrap) rWrap.className = mode === 'range' ? 'grid grid-cols-2 gap-3' : 'hidden';
            if (dWrap) dWrap.className = mode === 'day' ? 'block' : 'hidden';
        }

        document.addEventListener('DOMContentLoaded', function () {
            if (typeof TomSelect !== 'undefined') {
                const cEl = document.getElementById('col_filter_customer_id');
                if (cEl && !cEl.tomselect) {
                    new TomSelect(cEl, { placeholder: '-- Tất cả khách hàng --', allowEmptyOption: true, maxOptions: 500, dropdownParent: 'body', plugins: ['clear_button'] });
                }
                const uEl = document.getElementById('col_filter_user_id');
                if (uEl && !uEl.tomselect) {
                    new TomSelect(uEl, { placeholder: '-- Tất cả nhân viên --', allowEmptyOption: true, maxOptions: null, dropdownParent: 'body', plugins: ['clear_button'] });
                }
            }
        });
    </script>

    <style>
        .table-excel { width: 100%; border-collapse: separate; border-spacing: 0; }
        .table-excel th, .table-excel td { border-right: 1px solid #d1d5db; border-bottom: 1px solid #d1d5db; padding: 6px 8px; white-space: nowrap; }
        .table-excel thead tr:first-child > th:last-child, .table-excel tbody tr > td:last-child { border-right: 0; }
        .revenue-sticky-wrap { overflow: auto; position: relative; max-height: calc(100vh - 140px); }
        .revenue-sticky-wrap .table-excel thead { position: sticky; top: 0; z-index: 20; box-shadow: 0 2px 6px rgba(15, 23, 42, 0.08); }
        .header-khaki-row th, .header-khaki-sub-row th { background-color: #e7e5e4; color: #1c1917; border-right-color: #a8a29e; border-bottom-color: #a8a29e; }
        .header-khaki-row th.bg-stone-300 { background-color: #d6d3d1; }
        .header-khaki-row th.bg-amber-100 { background-color: #fef3c7; }
        .row-total-day td { background-color: #fef9c3 !important; border: 1px solid #fde047 !important; color: #713f12 !important; font-weight: 700; }
    </style>
@endsection
