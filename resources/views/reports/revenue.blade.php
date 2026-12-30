@extends('layout.layout')

@php
    $title = 'Báo cáo doanh thu';
    $subTitle = 'Báo cáo doanh số SaleAdmin theo ngày';
@endphp

@section('content')

    {{-- Thanh Điều Hướng & Bộ Lọc --}}
    <div class="card border border-neutral-200 rounded-xl mb-4 shadow-sm bg-white">
        <div class="card-body p-3.5 flex flex-col md:flex-row items-center justify-between gap-3">

            {{-- Phía Trái: Tiêu Đề Báo Cáo Trực Quan Theo Chế Độ Xem --}}
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl {{ $viewMode === 'month' ? 'bg-emerald-50 text-emerald-600 border border-emerald-200' : ($viewMode === 'range' ? 'bg-blue-50 text-blue-600 border border-blue-200' : 'bg-primary-50 text-primary-600 border border-primary-200') }} flex items-center justify-center shrink-0 shadow-xs">
                    <iconify-icon icon="{{ $viewMode === 'month' ? 'solar:chart-2-bold-duotone' : ($viewMode === 'range' ? 'solar:calendar-minimalistic-bold-duotone' : 'solar:calendar-date-bold-duotone') }}" class="text-xl"></iconify-icon>
                </div>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h4 class="text-sm md:text-base font-bold text-neutral-900 m-0">
                            @if($viewMode === 'month')
                                Báo cáo doanh thu Tháng {{ $month }}/{{ $year }}
                            @elseif($viewMode === 'range')
                                Báo cáo doanh thu từ ngày {{ \Carbon\Carbon::parse($fromDate)->format('d/m/Y') }} đến {{ \Carbon\Carbon::parse($toDate)->format('d/m/Y') }}
                            @else
                                Báo cáo doanh thu ngày {{ \Carbon\Carbon::parse($selectedDate)->format('d/m/Y') }}
                            @endif
                            @if($selectedStaffUser)
                                <span class="text-primary-600 font-bold"> - {{ $selectedStaffUser->name }}</span>
                            @endif
                        </h4>
                        @if($viewMode === 'month')
                            <span class="inline-flex items-center gap-1 text-[11px] font-bold px-2 py-0.5 rounded-md bg-emerald-100/90 text-emerald-800 border border-emerald-300">
                                <iconify-icon icon="solar:pie-chart-2-bold-duotone" class="text-xs"></iconify-icon>
                                Tổng Cả Tháng
                            </span>
                        @elseif($viewMode === 'range')
                            <span class="inline-flex items-center gap-1 text-[11px] font-bold px-2 py-0.5 rounded-md bg-blue-100/90 text-blue-800 border border-blue-300">
                                <iconify-icon icon="solar:calendar-minimalistic-bold-duotone" class="text-xs"></iconify-icon>
                                Khoảng Ngày ({{ $daysInRange }} ngày)
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1 text-[11px] font-bold px-2 py-0.5 rounded-md bg-amber-50 text-amber-700 border border-amber-200">
                                <iconify-icon icon="solar:calendar-date-bold-duotone" class="text-xs"></iconify-icon>
                                Theo Ngày
                            </span>
                        @endif
                    </div>
                    <p class="text-[11px] text-neutral-500 m-0 mt-0.5">
                        @if($selectedStaffUser)
                            Báo cáo danh sách khách hàng phụ trách bởi <strong class="text-neutral-700 font-semibold">{{ $selectedStaffUser->name }}</strong>{{ $selectedStaffUser->user_code ? ' (' . $selectedStaffUser->user_code . ')' : '' }}
                        @else
                            @if($viewMode === 'month')
                                Tổng hợp doanh số, tiền về và công nợ lũy kế cả tháng {{ $month }}/{{ $year }}
                            @elseif($viewMode === 'range')
                                Thống kê doanh số, tiền về và công nợ từ ngày {{ \Carbon\Carbon::parse($fromDate)->format('d/m/Y') }} đến {{ \Carbon\Carbon::parse($toDate)->format('d/m/Y') }} ({{ $daysInRange }} ngày)
                            @else
                                Thống kê chi tiết doanh số phát sinh và công nợ trong ngày {{ \Carbon\Carbon::parse($selectedDate)->format('d/m/Y') }}
                            @endif
                        @endif
                    </p>
                </div>
            </div>

            {{-- Phía Phải: Bộ lọc ngày/tháng nhanh, Nút Lọc, Xóa Lọc, Cài Đặt, Nút Xuất Excel --}}
            <div class="flex items-center gap-2 flex-wrap">

                {{-- Bộ lọc Ngày / Tháng linh hoạt --}}
                <x-flexible-date-filter :dateMode="$dateMode" :dateVal="$dateVal" :showAll="false" :showYear="false" />

                {{-- Nút Lọc chuẩn giống trang Đơn hàng --}}
                <button type="button" onclick="openModal('revenue-filter-modal')"
                    class="btn bg-light-600 text-sm btn-sm px-2.5 py-2 rounded-lg flex items-center gap-2 {{ $activeFilterCount > 0 ? 'border border-primary-300 text-primary-700 font-semibold' : '' }}">
                    <iconify-icon icon="solar:filter-outline" class="icon text-xl line-height-1"></iconify-icon>
                    <span>Lọc</span>
                    @if($activeFilterCount > 0)
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-bold bg-primary-600 text-white">{{ $activeFilterCount }}</span>
                    @endif
                </button>

                {{-- Nút Xóa lọc --}}
                @if($isFiltered || ($activeTab === 'collections' && !empty($collectionsReport['isFiltered'])))
                    <a href="{{ route('reports.revenue', $activeTab === 'collections' ? ['tab' => 'collections'] : []) }}" class="btn text-sm btn-sm px-2 py-2 rounded-lg flex items-center gap-2">
                        <iconify-icon icon="solar:close-circle-outline" class="icon text-xl line-height-1"></iconify-icon>
                        Xóa lọc
                    </a>
                @endif

                {{-- Nút Cài đặt (Chỉ dành cho Admin) --}}
                @if(auth()->user()->hasRole('Admin'))
                    <button type="button" onclick="openModal('set-target-modal')" class="btn bg-light-600 text-sm btn-sm px-2 py-2 rounded-lg flex items-center gap-2"
                        title="Cài đặt Mục tiêu Doanh thu Tháng {{ $month }}">
                        <iconify-icon icon="solar:settings-outline" class="icon text-xl line-height-1"></iconify-icon>
                    </button>
                @endif

                {{-- Nút Xuất Excel Mở Modal (hoặc Xuất Excel Tiền về khi đang ở tab Tiền về) --}}
                @if($activeTab === 'collections')
                    <a href="{{ route('reports.collections.export', request()->query()) }}"
                        class="btn bg-success-600 hover:bg-success-700 text-white text-sm btn-sm px-2 py-2 rounded-lg flex items-center gap-2"
                        title="Xuất file Excel Báo cáo Tiền về">
                        <iconify-icon icon="solar:file-download-outline" class="icon text-xl line-height-1"></iconify-icon>
                        Xuất Excel
                    </a>
                @else
                    <button type="button" onclick="openModal('export-revenue-modal')"
                        class="btn bg-success-600 hover:bg-success-700 text-white text-sm btn-sm px-2 py-2 rounded-lg flex items-center gap-2"
                        title="Tùy chọn xuất file Excel báo cáo doanh thu">
                        <iconify-icon icon="solar:file-download-outline" class="icon text-xl line-height-1"></iconify-icon>
                        Xuất Excel
                    </button>
                @endif
            </div>

        </div>
    </div>

    @php
        $tSum = $trackingReport['summary'];
        $tCounts = $trackingReport['counts'];
        $tLicMainRows = $trackingReport['lic_main_rows'];
        $tLicBsRows = $trackingReport['lic_bs_rows'];
        $tGlassMainRows = $trackingReport['glass_main_rows'];
        $tGlassBsRows = $trackingReport['glass_bs_rows'];
        $tLicMainTotals = $trackingReport['lic_main_totals'];
        $tLicBsTotals = $trackingReport['lic_bs_totals'];
        $tGlassMainTotals = $trackingReport['glass_main_totals'];
        $tGlassBsTotals = $trackingReport['glass_bs_totals'];
        $trackingTargetPercent = $compareTarget > 0 ? ($tSum['total_revenue'] / $compareTarget) * 100 : 0;
        $trackingTargetDiff = $tSum['total_revenue'] - $compareTarget;
    @endphp

    {{-- Khối KPI & Tổng Hợp Doanh Số Chuẩn Excel (Theo dõi ĐH + Công nợ) --}}
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3 mb-3">
        {{-- 1. Tổng Doanh Số Sổ Theo Dõi ĐH --}}
        <div class="card border border-neutral-200 rounded-xl bg-white p-3.5 shadow-xs">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <div class="text-[11px] font-bold uppercase text-neutral-500">Tổng doanh số (Sổ theo dõi ĐH)</div>
                    <div class="text-lg font-extrabold text-neutral-900 mt-0.5">{{ number_format($tSum['total_revenue'], 0, ',', '.') }} đ</div>
                </div>
                <span class="px-2 py-0.5 rounded-md text-[11px] font-bold {{ $trackingTargetPercent >= 100 ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">
                    {{ number_format($trackingTargetPercent, 1, ',', '.') }}% MT
                </span>
            </div>
            <div class="mt-2 pt-2 border-t border-neutral-100 flex items-center justify-between text-[11px] text-neutral-600">
                <span>MT: <strong>{{ number_format($compareTarget, 0, ',', '.') }} đ</strong></span>
                <span class="{{ $trackingTargetDiff >= 0 ? 'text-emerald-600 font-bold' : 'text-rose-600 font-bold' }}">
                    {{ $trackingTargetDiff >= 0 ? '+' : '' }}{{ number_format($trackingTargetDiff, 0, ',', '.') }} đ
                </span>
            </div>
        </div>

        {{-- 2. Đối chiếu Công nợ & Chênh lệch --}}
        <div class="card border border-neutral-200 rounded-xl bg-white p-3.5 shadow-xs">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <div class="text-[11px] font-bold uppercase text-neutral-500">Phát sinh bên Bảng Công Nợ</div>
                    <div class="text-lg font-extrabold text-primary-700 mt-0.5">{{ number_format($tSum['debt_revenue'], 0, ',', '.') }} đ</div>
                </div>
                <span class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-blue-50 text-blue-700">Đối chiếu</span>
            </div>
            <div class="mt-2 pt-2 border-t border-neutral-100 flex items-center justify-between text-[11px] text-neutral-600">
                <span>Chênh lệch (ĐH - CN):</span>
                <strong class="{{ $tSum['diff_vs_debt'] == 0 ? 'text-neutral-700' : 'text-amber-700' }}">
                    {{ $tSum['diff_vs_debt'] >= 0 ? '+' : '' }}{{ number_format($tSum['diff_vs_debt'], 0, ',', '.') }} đ
                </strong>
            </div>
        </div>

        {{-- 3. Tiền về & Công nợ cuối kỳ --}}
        <div class="card border border-neutral-200 rounded-xl bg-white p-3.5 shadow-xs">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <div class="text-[11px] font-bold uppercase text-neutral-500">Tổng tiền về trong kỳ</div>
                    <div class="text-lg font-extrabold text-emerald-700 mt-0.5">{{ number_format($displayPaidInDay, 0, ',', '.') }} đ</div>
                </div>
                <span class="px-2 py-0.5 rounded-md text-[11px] font-bold {{ $debtVsPolicyPercent > 100 ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700' }}">
                    {{ number_format($debtVsPolicyPercent, 0) }}% ĐM nợ
                </span>
            </div>
            <div class="mt-2 pt-2 border-t border-neutral-100 flex items-center justify-between text-[11px] text-neutral-600">
                <span>Công nợ cuối kỳ:</span>
                <strong class="text-neutral-900">{{ number_format($displayEndDayDebt, 0, ',', '.') }} đ</strong>
            </div>
        </div>

        {{-- 4. Sản lượng đơn hàng, Cánh & m2 --}}
        <div class="card border border-neutral-200 rounded-xl bg-white p-3.5 shadow-xs">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <div class="text-[11px] font-bold uppercase text-neutral-500">Số đơn & Sản lượng</div>
                    <div class="text-lg font-extrabold text-neutral-900 mt-0.5">
                        {{ $tCounts['all'] }} đơn
                        <span class="text-xs font-semibold text-neutral-500">({{ $tSum['main_orders_count'] }} Chính • {{ $tSum['bs_orders_count'] }} BS)</span>
                    </div>
                </div>
                <span class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-neutral-100 text-neutral-700">{{ $dayCustomersCount }} KH</span>
            </div>
            <div class="mt-2 pt-2 border-t border-neutral-100 flex items-center justify-between text-[11px] text-neutral-600">
                <span>Tổng cánh: <strong>{{ number_format($tSum['total_sheets'], 0, ',', '.') }}</strong></span>
                <span>Tổng m²: <strong>{{ number_format($tSum['total_area'], 2, ',', '.') }} m²</strong></span>
            </div>
        </div>
    </div>

    {{-- 8 Ô Chỉ Tiêu Chi Tiết Theo Đúng Dòng 2-3 Excel SO THEO DOI DON HANG --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-2.5 mb-4">
        <button type="button" onclick="filterTrackingBucket('lic_main')" class="text-left card border border-neutral-200 hover:border-primary-400 rounded-xl bg-white p-3 transition-all cursor-pointer">
            <div class="text-[10px] font-bold uppercase text-neutral-500">1. Doanh số LIC (Chính + BS)</div>
            <div class="mt-1 space-y-0.5">
                <div class="flex items-baseline justify-between gap-2">
                    <span class="text-[10px] font-semibold text-neutral-500">Tổng cộng:</span>
                    <span class="text-sm font-extrabold text-indigo-700">{{ number_format($tSum['lic'], 0, ',', '.') }} đ</span>
                </div>
                <div class="flex items-baseline justify-between gap-2">
                    <span class="text-[10px] font-semibold text-purple-700">Trừ KH đặc biệt:</span>
                    <span class="text-xs font-extrabold text-purple-800">{{ number_format($tSum['lic_excl_special'], 0, ',', '.') }} đ</span>
                </div>
            </div>
            <div class="text-[10px] text-neutral-500 mt-1 pt-1 border-t border-neutral-100 flex items-center justify-between gap-1 flex-wrap">
                <span>Chính: <strong>{{ number_format($tSum['lic_chinh'], 0, ',', '.') }}</strong> • BS: <strong>{{ number_format($tSum['lic_bs'], 0, ',', '.') }}</strong></span>
                @if($tSum['lic_special'] > 0)
                    <span class="text-purple-600 font-semibold">(-{{ number_format($tSum['lic_special'], 0, ',', '.') }} đ ĐB)</span>
                @endif
            </div>
            <div class="text-[10px] text-neutral-400 mt-0.5">{{ number_format($tSum['lic_sheets'], 0, ',', '.') }} cánh • {{ number_format($tSum['lic_area'], 2, ',', '.') }} m²</div>
        </button>

        <button type="button" onclick="filterTrackingBucket('glass_main')" class="text-left card border border-neutral-200 hover:border-cyan-400 rounded-xl bg-white p-3 transition-all cursor-pointer">
            <div class="text-[10px] font-bold uppercase text-neutral-500">2. Doanh số Cánh Kính</div>
            <div class="text-sm font-extrabold text-cyan-700 mt-0.5">{{ number_format($tSum['glass'], 0, ',', '.') }} đ</div>
            <div class="text-[10px] text-neutral-500 mt-0.5">Chính: <strong>{{ number_format($tSum['glass_chinh'], 0, ',', '.') }}</strong> • BS: <strong>{{ number_format($tSum['glass_bs'], 0, ',', '.') }}</strong></div>
            <div class="text-[10px] text-neutral-400 mt-0.5">{{ number_format($tSum['glass_sheets'], 0, ',', '.') }} cánh • {{ number_format($tSum['glass_area'], 2, ',', '.') }} m²</div>
        </button>

        <button type="button" onclick="filterTrackingBucket('lic_discount_no_kd')" class="text-left card border border-neutral-200 hover:border-amber-400 rounded-xl bg-white p-3 transition-all cursor-pointer">
            <div class="text-[10px] font-bold uppercase text-neutral-500">3. Đơn GG K tính cho KD</div>
            <div class="text-sm font-extrabold text-amber-700 mt-0.5">{{ number_format($tSum['discount_no_kd'], 0, ',', '.') }} đ</div>
            <div class="text-[10px] text-neutral-500 mt-0.5">Đơn giảm giá bổ sung / ngoài ĐM</div>
        </button>

        <button type="button" onclick="filterTrackingBucket('lic_flywood')" class="text-left card border border-neutral-200 hover:border-orange-400 rounded-xl bg-white p-3 transition-all cursor-pointer">
            <div class="text-[10px] font-bold uppercase text-neutral-500">4. Đơn Flywood</div>
            <div class="text-sm font-extrabold text-orange-700 mt-0.5">{{ number_format($tSum['flywood'], 0, ',', '.') }} đ</div>
            <div class="text-[10px] text-neutral-500 mt-0.5">Chính + Bổ sung</div>
        </button>

        <button type="button" onclick="filterTrackingBucket('lic_min_late_no_kd')" class="text-left card border border-neutral-200 hover:border-stone-400 rounded-xl bg-white p-3 transition-all cursor-pointer">
            <div class="text-[10px] font-bold uppercase text-neutral-500">5. Min/Late K tính Sales</div>
            <div class="text-sm font-extrabold text-neutral-800 mt-0.5">{{ number_format($tSum['min_late_no_kd'], 0, ',', '.') }} đ</div>
            <div class="text-[10px] text-neutral-500 mt-0.5">Melamine / Min-Late</div>
        </button>

        <button type="button" onclick="filterTrackingBucket('lic_late_bm')" class="text-left card border border-neutral-200 hover:border-emerald-400 rounded-xl bg-white p-3 transition-all cursor-pointer">
            <div class="text-[10px] font-bold uppercase text-neutral-500">6. Late tính cho Sales (BM)</div>
            <div class="text-sm font-extrabold text-emerald-700 mt-0.5">{{ number_format($tSum['late_bm_kd'], 0, ',', '.') }} đ</div>
            <div class="text-[10px] text-neutral-500 mt-0.5">Laminate bán mặt / tính KD</div>
        </button>

        <button type="button" onclick="filterTrackingBucket('may_house')" class="text-left card border border-neutral-200 hover:border-blue-400 rounded-xl bg-white p-3 transition-all cursor-pointer">
            <div class="text-[10px] font-bold uppercase text-neutral-500">7. Doanh số May House</div>
            <div class="text-sm font-extrabold text-blue-700 mt-0.5">{{ number_format($tSum['may_house'], 0, ',', '.') }} đ</div>
            <div class="text-[10px] text-neutral-500 mt-0.5">Gia công LIC + Min/Late + Kính</div>
        </button>

        <button type="button" onclick="filterTrackingBucket('warranty')" class="text-left card border border-purple-200 hover:border-purple-400 rounded-xl bg-purple-50/40 p-3 transition-all cursor-pointer">
            <div class="text-[10px] font-bold uppercase text-purple-700">8. Đơn Bảo Hành / Sửa tấm</div>
            <div class="text-sm font-extrabold text-purple-800 mt-0.5">{{ number_format($tSum['warranty'], 0, ',', '.') }} đ</div>
            <div class="text-[10px] text-purple-600 mt-0.5">{{ $tSum['warranty_count'] }} đơn (không cộng vào Tổng DS)</div>
        </button>
    </div>

    {{-- Thanh Tab Chuyển Đổi Giữa Sổ Theo Dõi Đơn Hàng & Bảng Công Nợ Khách Hàng --}}
    <div class="flex items-center justify-between gap-3 mb-3 flex-wrap border-b border-neutral-200 pb-2.5">
        <div class="flex items-center gap-2 flex-wrap">
            <button type="button" id="tab-btn-tracking" onclick="switchReportTab('tracking')"
                class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-bold transition-all cursor-pointer {{ $activeTab === 'tracking' ? 'bg-primary-600 text-white shadow-xs' : 'bg-white border border-neutral-200 text-neutral-700 hover:bg-neutral-50' }}">
                <iconify-icon icon="solar:document-text-bold-duotone" class="text-base"></iconify-icon>
                <span>Sổ Theo Dõi Đơn Hàng (Excel Theo dõi ĐH)</span>
                <span class="px-1.5 py-0.2 rounded-full text-[10px] {{ $activeTab === 'tracking' ? 'bg-white/20 text-white' : 'bg-neutral-100 text-neutral-700' }}">{{ $tCounts['all'] }}</span>
            </button>

            <button type="button" id="tab-btn-debt" onclick="switchReportTab('debt')"
                class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-bold transition-all cursor-pointer {{ $activeTab === 'debt' ? 'bg-primary-600 text-white shadow-xs' : 'bg-white border border-neutral-200 text-neutral-700 hover:bg-neutral-50' }}">
                <iconify-icon icon="solar:wallet-money-bold-duotone" class="text-base"></iconify-icon>
                <span>Bảng Công Nợ & Doanh Số Theo Khách Hàng</span>
                <span class="px-1.5 py-0.2 rounded-full text-[10px] {{ $activeTab === 'debt' ? 'bg-white/20 text-white' : 'bg-neutral-100 text-neutral-700' }}">{{ count($tableRows) }}</span>
            </button>

            <button type="button" id="tab-btn-yearly_summary" onclick="switchReportTab('yearly_summary')"
                class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-bold transition-all cursor-pointer {{ $activeTab === 'yearly_summary' ? 'bg-primary-600 text-white shadow-xs' : 'bg-white border border-neutral-200 text-neutral-700 hover:bg-neutral-50' }}">
                <iconify-icon icon="solar:chart-square-bold-duotone" class="text-base"></iconify-icon>
                <span>Tổng Hợp Doanh Số Năm (T1–T12)</span>
                <span class="px-1.5 py-0.2 rounded-full text-[10px] {{ $activeTab === 'yearly_summary' ? 'bg-white/20 text-white' : 'bg-orange-100 text-orange-800' }}">{{ $summaryYear }}</span>
            </button>

            <button type="button" id="tab-btn-collections" onclick="switchReportTab('collections')"
                class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-bold transition-all cursor-pointer {{ $activeTab === 'collections' ? 'bg-primary-600 text-white shadow-xs' : 'bg-white border border-neutral-200 text-neutral-700 hover:bg-neutral-50' }}">
                <iconify-icon icon="solar:wallet-money-bold-duotone" class="text-base"></iconify-icon>
                <span>Báo Cáo Tiền Về</span>
                @if($collectionsReport)
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] {{ $activeTab === 'collections' ? 'bg-white/20 text-white' : 'bg-emerald-100 text-emerald-800' }}">{{ count($collectionsReport['tableRows']) }}</span>
                @endif
            </button>
        </div>
    </div>

    {{-- TAB 1: SỔ THEO DÕI ĐƠN HÀNG (4 Khối chuẩn Excel Copy of SO THEO DOI DON HANG T12.xlsx) --}}
    <div id="tab-pane-tracking" class="{{ $activeTab === 'tracking' ? '' : 'hidden' }} space-y-5 mb-6">
        {{-- Thanh lọc khối & nhóm cột --}}
        <div class="flex items-center justify-between gap-2 flex-wrap">
            <div class="flex items-center gap-1.5 flex-wrap">
                <button type="button" onclick="selectTrackingBlock('all')" data-block-btn="all"
                    class="tracking-block-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-neutral-900 text-white cursor-pointer">
                    Tất cả 4 khối ({{ $tCounts['all'] }})
                </button>
                <button type="button" onclick="selectTrackingBlock('lic_main')" data-block-btn="lic_main"
                    class="tracking-block-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-white border border-neutral-200 text-neutral-700 hover:bg-neutral-50 cursor-pointer">
                    LIC - Đơn Chính ({{ $tCounts['lic_main'] }})
                </button>
                <button type="button" onclick="selectTrackingBlock('lic_bs')" data-block-btn="lic_bs"
                    class="tracking-block-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-white border border-neutral-200 text-neutral-700 hover:bg-neutral-50 cursor-pointer">
                    LIC - Đơn Bổ Sung ({{ $tCounts['lic_bs'] }})
                </button>
                <button type="button" onclick="selectTrackingBlock('glass_main')" data-block-btn="glass_main"
                    class="tracking-block-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-white border border-neutral-200 text-neutral-700 hover:bg-neutral-50 cursor-pointer">
                    Kính - Đơn Chính ({{ $tCounts['glass_main'] }})
                </button>
                <button type="button" onclick="selectTrackingBlock('glass_bs')" data-block-btn="glass_bs"
                    class="tracking-block-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-white border border-neutral-200 text-neutral-700 hover:bg-neutral-50 cursor-pointer">
                    Kính - Đơn Bổ Sung ({{ $tCounts['glass_bs'] }})
                </button>
            </div>

            <div class="flex items-center gap-2">
                <label class="text-xs font-semibold text-neutral-600">Lọc cột:</label>
                <select id="tracking-bucket-filter" onchange="applyTrackingFilters()" class="form-select text-xs rounded-lg border-neutral-300 py-1.5 pl-2.5 pr-8">
                    <option value="all">Tất cả cột doanh số</option>
                    <option value="lic_main">Đơn LIC chính / bán phôi / chỉ dán</option>
                    <option value="glass_main">Doanh số Cánh kính</option>
                    <option value="lic_late_bm">Late BM tính cho KD</option>
                    <option value="lic_min_late_no_kd">Min/Late K tính cho KD</option>
                    <option value="lic_discount_no_kd">Đơn giảm giá K tính KD</option>
                    <option value="lic_flywood">Đơn Flywood</option>
                    <option value="may_house">Gia công cho May House</option>
                    <option value="warranty">Bảo hành / Sửa tấm</option>
                </select>
            </div>
        </div>

        {{-- KHỐI 1 & 2: DOANH SỐ LIC (ĐƠN CHÍNH & ĐƠN BỔ SUNG) --}}
        @foreach([
            ['key' => 'lic_main', 'title' => 'DOANH SỐ LIC — ĐƠN CHÍNH (CHÍNH)', 'codeLabel' => 'CHÍNH', 'mainColLabel' => 'Đơn chính, bán phôi, chỉ dán LIC', 'lateLabel' => 'Doanh số Late BM tính cho KD', 'discountLabel' => 'Doanh số K tính cho KD / Đơn giảm giá', 'warrantyLabel' => 'Bảo hành', 'rows' => $tLicMainRows, 'totals' => $tLicMainTotals, 'hdrBg' => 'bg-sky-100'],
            ['key' => 'lic_bs', 'title' => 'DOANH SỐ LIC — ĐƠN BỔ SUNG (BS)', 'codeLabel' => 'BS', 'mainColLabel' => 'LIC', 'lateLabel' => 'Doanh số Late tính cho KD', 'discountLabel' => 'Doanh số K tính cho KD / Giảm giá', 'warrantyLabel' => 'Bảo hành / Sửa tấm', 'rows' => $tLicBsRows, 'totals' => $tLicBsTotals, 'hdrBg' => 'bg-stone-200'],
        ] as $licBlock)
            <div class="tracking-block card border border-neutral-300 rounded-xl shadow-sm bg-white overflow-hidden" data-block="{{ $licBlock['key'] }}">
                <div class="px-4 py-2.5 border-b border-neutral-300 {{ $licBlock['hdrBg'] }} flex items-center justify-between">
                    <span class="text-xs font-extrabold uppercase text-neutral-900">{{ $licBlock['title'] }}</span>
                    <span class="text-xs font-bold text-neutral-700">{{ count($licBlock['rows']) }} đơn</span>
                </div>
                <div class="table-responsive revenue-sticky-wrap revenue-sticky-wrap--tracking">
                    <table class="table-excel mb-0">
                        <thead>
                            <tr class="header-khaki-row text-center font-bold text-[10.5px] uppercase text-neutral-900">
                                <th rowspan="2" class="w-24" title="Ngày đặt hàng">Ngày</th>
                                <th rowspan="2" class="w-20">Mã KH</th>
                                <th rowspan="2" class="w-44 text-left">Tên xưởng</th>
                                <th rowspan="2" class="w-24">{{ $licBlock['codeLabel'] }}</th>
                                <th rowspan="2" class="w-32">{{ $licBlock['mainColLabel'] }}</th>
                                <th rowspan="2" class="w-20" title="Tổng số cánh">SL cánh</th>
                                <th rowspan="2" class="w-20">m²</th>
                                <th rowspan="2" class="w-24">Đơn Flywood</th>
                                <th rowspan="2" class="w-28">{{ $licBlock['lateLabel'] }}</th>
                                <th rowspan="2" class="w-28" title="Doanh số Min/Late K tính cho KD">Min/Late K KD</th>
                                <th rowspan="2" class="w-28">{{ $licBlock['discountLabel'] }}</th>
                                <th rowspan="2" class="w-24">{{ $licBlock['warrantyLabel'] }}</th>
                                <th colspan="2" class="bg-blue-100" title="Gia công cho May House">May House</th>
                            </tr>
                            <tr class="header-khaki-sub-row text-center font-bold text-[10px] uppercase text-neutral-800">
                                <th class="w-24 bg-blue-50">LIC</th>
                                <th class="w-24 bg-blue-50">MIN/LATE</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-neutral-200 text-[11px] text-neutral-800">
                            <tr class="row-total-day font-bold text-[11px]">
                                <td class="text-center">—</td>
                                <td class="text-center">—</td>
                                <td class="pl-2 font-black uppercase">TỔNG CỘNG</td>
                                <td class="text-center">{{ count($licBlock['rows']) }}</td>
                                <td class="text-right">{{ $licBlock['totals']['lic_main'] > 0 ? number_format($licBlock['totals']['lic_main'], 0, ',', '.') : '-' }}</td>
                                <td class="text-right">{{ $licBlock['totals']['sheets'] > 0 ? number_format($licBlock['totals']['sheets'], 2, ',', '.') : '-' }}</td>
                                <td class="text-right">{{ $licBlock['totals']['area'] > 0 ? number_format($licBlock['totals']['area'], 3, ',', '.') : '-' }}</td>
                                <td class="text-right">{{ $licBlock['totals']['lic_flywood'] > 0 ? number_format($licBlock['totals']['lic_flywood'], 0, ',', '.') : '-' }}</td>
                                <td class="text-right">{{ $licBlock['totals']['lic_late_bm'] > 0 ? number_format($licBlock['totals']['lic_late_bm'], 0, ',', '.') : '-' }}</td>
                                <td class="text-right">{{ $licBlock['totals']['lic_min_late_no_kd'] > 0 ? number_format($licBlock['totals']['lic_min_late_no_kd'], 0, ',', '.') : '-' }}</td>
                                <td class="text-right">{{ $licBlock['totals']['lic_discount_no_kd'] > 0 ? number_format($licBlock['totals']['lic_discount_no_kd'], 0, ',', '.') : '-' }}</td>
                                <td class="text-right">{{ $licBlock['totals']['lic_warranty'] > 0 ? number_format($licBlock['totals']['lic_warranty'], 0, ',', '.') : '-' }}</td>
                                <td class="text-right">{{ $licBlock['totals']['lic_may_house_lic'] > 0 ? number_format($licBlock['totals']['lic_may_house_lic'], 0, ',', '.') : '-' }}</td>
                                <td class="text-right">{{ $licBlock['totals']['lic_may_house_min_late'] > 0 ? number_format($licBlock['totals']['lic_may_house_min_late'], 0, ',', '.') : '-' }}</td>
                            </tr>
                            @forelse($licBlock['rows'] as $r)
                                <tr class="tracking-order-row bg-white hover:bg-neutral-50" data-bucket="{{ $r['bucket'] }}">
                                    <td class="text-center">{{ $r['order_date'] }}</td>
                                    <td class="text-center font-bold">{{ $r['customer_code'] }}</td>
                                    <td class="text-left">
                                        @if($r['customer_id'])
                                            <a href="{{ route('customers.show', $r['customer_id']) }}" class="font-semibold text-neutral-900 hover:text-primary-600">{{ $r['customer_name'] }}</a>
                                        @else
                                            <span class="font-semibold">{{ $r['customer_name'] }}</span>
                                        @endif
                                        @if(!empty($r['project_name']) && $r['project_name'] !== $r['customer_name'])
                                            <div class="text-[10px] text-neutral-500">{{ $r['project_name'] }}</div>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <a href="{{ route('orders.show', $r['id']) }}" class="font-bold text-primary-600 hover:underline">{{ $r['order_code'] }}</a>
                                    </td>
                                    <td class="text-right {{ $r['lic_main'] > 0 ? 'font-bold text-indigo-700' : 'text-neutral-400' }}">{{ $r['lic_main'] > 0 ? number_format($r['lic_main'], 0, ',', '.') : '-' }}</td>
                                    <td class="text-right text-neutral-700">{{ ($r['lic_main'] > 0 && $r['sheets'] > 0) ? number_format($r['sheets'], 2, ',', '.') : '-' }}</td>
                                    <td class="text-right text-neutral-700">{{ ($r['lic_main'] > 0 && $r['area'] > 0) ? number_format($r['area'], 3, ',', '.') : '-' }}</td>
                                    <td class="text-right {{ $r['lic_flywood'] > 0 ? 'font-bold text-orange-700' : 'text-neutral-400' }}">{{ $r['lic_flywood'] > 0 ? number_format($r['lic_flywood'], 0, ',', '.') : '-' }}</td>
                                    <td class="text-right {{ $r['lic_late_bm'] > 0 ? 'font-bold text-emerald-700' : 'text-neutral-400' }}">{{ $r['lic_late_bm'] > 0 ? number_format($r['lic_late_bm'], 0, ',', '.') : '-' }}</td>
                                    <td class="text-right {{ $r['lic_min_late_no_kd'] > 0 ? 'font-bold text-neutral-800' : 'text-neutral-400' }}">{{ $r['lic_min_late_no_kd'] > 0 ? number_format($r['lic_min_late_no_kd'], 0, ',', '.') : '-' }}</td>
                                    <td class="text-right {{ $r['lic_discount_no_kd'] > 0 ? 'font-bold text-amber-700' : 'text-neutral-400' }}">{{ $r['lic_discount_no_kd'] > 0 ? number_format($r['lic_discount_no_kd'], 0, ',', '.') : '-' }}</td>
                                    <td class="text-right {{ $r['lic_warranty'] > 0 ? 'font-bold text-purple-700' : 'text-neutral-400' }}">{{ $r['lic_warranty'] > 0 ? number_format($r['lic_warranty'], 0, ',', '.') : ($r['bucket'] === 'lic_warranty' ? '0' : '-') }}</td>
                                    <td class="text-right {{ $r['lic_may_house_lic'] > 0 ? 'font-bold text-blue-700' : 'text-neutral-400' }}">{{ $r['lic_may_house_lic'] > 0 ? number_format($r['lic_may_house_lic'], 0, ',', '.') : '-' }}</td>
                                    <td class="text-right {{ $r['lic_may_house_min_late'] > 0 ? 'font-bold text-blue-700' : 'text-neutral-400' }}">{{ $r['lic_may_house_min_late'] > 0 ? number_format($r['lic_may_house_min_late'], 0, ',', '.') : '-' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="14" class="text-center py-4 text-neutral-500">Không có đơn nào trong kỳ</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach

        {{-- KHỐI 3 & 4: DOANH SỐ KÍNH (ĐƠN CHÍNH & ĐƠN BỔ SUNG) --}}
        @foreach([
            ['key' => 'glass_main', 'title' => 'DOANH SỐ KÍNH — ĐƠN CHÍNH (CHÍNH)', 'codeLabel' => 'CHÍNH', 'rows' => $tGlassMainRows, 'totals' => $tGlassMainTotals, 'hdrBg' => 'bg-emerald-100'],
            ['key' => 'glass_bs', 'title' => 'DOANH SỐ KÍNH — ĐƠN BỔ SUNG (BS)', 'codeLabel' => 'BS', 'rows' => $tGlassBsRows, 'totals' => $tGlassBsTotals, 'hdrBg' => 'bg-orange-100'],
        ] as $glassBlock)
            <div class="tracking-block card border border-neutral-300 rounded-xl shadow-sm bg-white overflow-hidden" data-block="{{ $glassBlock['key'] }}">
                <div class="px-4 py-2.5 border-b border-neutral-300 {{ $glassBlock['hdrBg'] }} flex items-center justify-between">
                    <span class="text-xs font-extrabold uppercase text-neutral-900">{{ $glassBlock['title'] }}</span>
                    <span class="text-xs font-bold text-neutral-700">{{ count($glassBlock['rows']) }} đơn</span>
                </div>
                <div class="table-responsive revenue-sticky-wrap revenue-sticky-wrap--tracking">
                    <table class="table-excel mb-0">
                        <thead>
                            <tr class="header-khaki-row text-center font-bold text-[10.5px] uppercase text-neutral-900">
                                <th class="w-24" title="Ngày đặt hàng">Ngày</th>
                                <th class="w-20">Mã KH</th>
                                <th class="w-48 text-left">Tên xưởng</th>
                                <th class="w-24">{{ $glassBlock['codeLabel'] }}</th>
                                <th class="w-32">Kính</th>
                                <th class="w-24" title="Tổng số cánh">SL cánh</th>
                                <th class="w-32" title="Gia công cho May House">May House</th>
                                <th class="w-28" title="Đơn hàng bảo hành">Bảo hành</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-neutral-200 text-[11px] text-neutral-800">
                            <tr class="row-total-day font-bold text-[11px]">
                                <td class="text-center">—</td>
                                <td class="text-center">—</td>
                                <td class="pl-2 font-black uppercase">TỔNG CỘNG</td>
                                <td class="text-center">{{ count($glassBlock['rows']) }}</td>
                                <td class="text-right">{{ $glassBlock['totals']['glass_main'] > 0 ? number_format($glassBlock['totals']['glass_main'], 0, ',', '.') : '-' }}</td>
                                <td class="text-right">{{ $glassBlock['totals']['sheets'] > 0 ? number_format($glassBlock['totals']['sheets'], 2, ',', '.') : '-' }}</td>
                                <td class="text-right">{{ $glassBlock['totals']['glass_may_house'] > 0 ? number_format($glassBlock['totals']['glass_may_house'], 0, ',', '.') : '-' }}</td>
                                <td class="text-right">{{ $glassBlock['totals']['glass_warranty'] > 0 ? number_format($glassBlock['totals']['glass_warranty'], 0, ',', '.') : '-' }}</td>
                            </tr>
                            @forelse($glassBlock['rows'] as $r)
                                <tr class="tracking-order-row bg-white hover:bg-neutral-50" data-bucket="{{ $r['bucket'] }}">
                                    <td class="text-center">{{ $r['order_date'] }}</td>
                                    <td class="text-center font-bold">{{ $r['customer_code'] }}</td>
                                    <td class="text-left">
                                        @if($r['customer_id'])
                                            <a href="{{ route('customers.show', $r['customer_id']) }}" class="font-semibold text-neutral-900 hover:text-primary-600">{{ $r['customer_name'] }}</a>
                                        @else
                                            <span class="font-semibold">{{ $r['customer_name'] }}</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <a href="{{ route('orders.show', $r['id']) }}" class="font-bold text-primary-600 hover:underline">{{ $r['order_code'] }}</a>
                                    </td>
                                    <td class="text-right {{ $r['glass_main'] > 0 ? 'font-bold text-cyan-700' : 'text-neutral-400' }}">{{ $r['glass_main'] > 0 ? number_format($r['glass_main'], 0, ',', '.') : '-' }}</td>
                                    <td class="text-right text-neutral-700">{{ ($r['glass_main'] > 0 && $r['sheets'] > 0) ? number_format($r['sheets'], 2, ',', '.') : '-' }}</td>
                                    <td class="text-right {{ $r['glass_may_house'] > 0 ? 'font-bold text-blue-700' : 'text-neutral-400' }}">{{ $r['glass_may_house'] > 0 ? number_format($r['glass_may_house'], 0, ',', '.') : '-' }}</td>
                                    <td class="text-right {{ $r['glass_warranty'] > 0 ? 'font-bold text-purple-700' : 'text-neutral-400' }}">{{ $r['glass_warranty'] > 0 ? number_format($r['glass_warranty'], 0, ',', '.') : ($r['bucket'] === 'glass_warranty' ? '0' : '-') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center py-4 text-neutral-500">Không có đơn kính nào trong kỳ</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
    </div>

    {{-- TAB 2: BẢNG CÔNG NỢ & DOANH SỐ THEO KHÁCH HÀNG --}}
    <div id="tab-pane-debt" class="{{ $activeTab === 'debt' ? '' : 'hidden' }}">
    {{-- Thanh Lọc Nhanh Phân Loại Khách Hàng (Quick Filter Pills - Server-side Links) --}}
    <div class="flex items-center justify-between gap-3 mb-3 flex-wrap">
        <div class="flex items-center gap-2 flex-wrap">
            <span class="text-xs font-bold text-neutral-600 uppercase tracking-wider flex items-center gap-1.5 mr-1">
                <iconify-icon icon="solar:users-group-rounded-bold-duotone" class="text-base text-primary-600"></iconify-icon>
                Lọc nhóm KH:
            </span>

            {{-- Nút Tất cả --}}
            <a href="{{ route('reports.revenue', array_merge(request()->query(), ['segment' => 'all', 'tab' => 'debt'])) }}"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all {{ $segment === 'all' ? 'border border-primary-600 bg-primary-600 text-white shadow-xs' : 'border border-neutral-200 bg-white text-neutral-700 hover:border-neutral-300 hover:bg-neutral-50' }}">
                <span>Tất cả</span>
                <span class="px-1.5 py-0.2 rounded-full text-[10px] font-bold {{ $segment === 'all' ? 'bg-white/20 text-white' : 'bg-neutral-100 text-neutral-700' }}">{{ $allRowsCount }}</span>
            </a>

            {{-- Nút KH Mất đi --}}
            <a href="{{ route('reports.revenue', array_merge(request()->query(), ['segment' => 'lost', 'tab' => 'debt'])) }}"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all {{ $segment === 'lost' ? 'border border-rose-600 bg-rose-600 text-white shadow-xs' : 'border border-neutral-200 bg-white text-neutral-700 hover:border-rose-300 hover:bg-rose-50/50' }}">
                <span class="w-2 h-2 rounded-full {{ $segment === 'lost' ? 'bg-white' : 'bg-rose-500' }}"></span>
                <span>KH mất đi</span>
                <span class="px-1.5 py-0.2 rounded-full text-[10px] font-bold {{ $segment === 'lost' ? 'bg-white/20 text-white' : 'bg-rose-100 text-rose-700' }}">{{ $totalLostCust }}</span>
            </a>

            {{-- Nút KH Mở mới --}}
            <a href="{{ route('reports.revenue', array_merge(request()->query(), ['segment' => 'new', 'tab' => 'debt'])) }}"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all {{ $segment === 'new' ? 'border border-emerald-600 bg-emerald-600 text-white shadow-xs' : 'border border-neutral-200 bg-white text-neutral-700 hover:border-emerald-300 hover:bg-emerald-50/50' }}">
                <span class="w-2 h-2 rounded-full {{ $segment === 'new' ? 'bg-white' : 'bg-emerald-500' }}"></span>
                <span>KH mở mới</span>
                <span class="px-1.5 py-0.2 rounded-full text-[10px] font-bold {{ $segment === 'new' ? 'bg-white/20 text-white' : 'bg-emerald-100 text-emerald-700' }}">{{ $totalNewCust }}</span>
            </a>

            {{-- Nút KH Quay lại --}}
            <a href="{{ route('reports.revenue', array_merge(request()->query(), ['segment' => 'returning', 'tab' => 'debt'])) }}"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all {{ $segment === 'returning' ? 'border border-blue-600 bg-blue-600 text-white shadow-xs' : 'border border-neutral-200 bg-white text-neutral-700 hover:border-blue-300 hover:bg-blue-50/50' }}">
                <span class="w-2 h-2 rounded-full {{ $segment === 'returning' ? 'bg-white' : 'bg-blue-500' }}"></span>
                <span>KH quay lại</span>
                <span class="px-1.5 py-0.2 rounded-full text-[10px] font-bold {{ $segment === 'returning' ? 'bg-white/20 text-white' : 'bg-blue-100 text-blue-700' }}">{{ $totalReturningCust }}</span>
            </a>

            {{-- Nút Có phát sinh trong kỳ --}}
            <a href="{{ route('reports.revenue', array_merge(request()->query(), ['segment' => 'active', 'tab' => 'debt'])) }}"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all {{ $segment === 'active' ? 'border border-purple-600 bg-purple-600 text-white shadow-xs' : 'border border-neutral-200 bg-white text-neutral-700 hover:border-purple-300 hover:bg-purple-50/50' }}">
                <span class="w-2 h-2 rounded-full {{ $segment === 'active' ? 'bg-white' : 'bg-purple-500' }}"></span>
                <span>Có phát sinh đơn / tiền</span>
                <span class="px-1.5 py-0.2 rounded-full text-[10px] font-bold {{ $segment === 'active' ? 'bg-white/20 text-white' : 'bg-purple-100 text-purple-700' }}">{{ $activeCustCount }}</span>
            </a>
        </div>

        {{-- Text thông báo số lượng đang hiển thị --}}
        <div class="text-xs text-neutral-500 font-medium">
            Hiển thị: <strong class="text-neutral-900 font-bold">{{ count($tableRows) }}</strong> / {{ $allRowsCount }} khách hàng
        </div>
    </div>

    {{-- Bảng Báo Cáo Doanh Thu Bám Sát File Excel --}}
    <div class="card border border-neutral-300 rounded-xl shadow-sm bg-white overflow-hidden mb-6">
        <div class="table-responsive revenue-sticky-wrap revenue-sticky-wrap--main">
            <table class="table-excel mb-0">
                <thead>
                    {{-- Dòng Header Cột Bảng (Khaki/Grey Rows) --}}
                    <tr
                        class="header-khaki-row text-center font-bold text-[11px] uppercase text-neutral-900 border-b border-neutral-400 bg-stone-200">
                        <th rowspan="2" class="w-10 border-r border-neutral-400">STT</th>
                        <th rowspan="2" class="w-20 border-r border-neutral-400">Mã KH</th>
                        <th rowspan="2" class="w-48 border-r border-neutral-400 text-left pl-2" title="Khách Hàng">
                            <div>Tên KH</div>
                            @if($selectedStaffUser)
                                <div class="text-[10px] font-normal italic text-neutral-500 normal-case tracking-normal mt-0.5">
                                    (NV: {{ $selectedStaffUser->user_code ? $selectedStaffUser->user_code . ' - ' : '' }}{{ $selectedStaffUser->name }})
                                </div>
                            @endif
                        </th>
                        <th rowspan="2" class="w-28 border-r border-neutral-400 text-center" title="Công nợ tháng {{ $month - 1 > 0 ? $month - 1 : 12 }}">Nợ T{{ $month - 1 > 0 ? $month - 1 : 12 }}</th>
                        <th rowspan="2" class="w-28 border-r border-neutral-400 text-center" title="Định mức công nợ">Định mức</th>

                        {{-- Gộp cột Acrylic --}}
                        <th colspan="2" class="border-r border-neutral-400 bg-stone-300" title="Tổng doanh số Acrylic">DT Acrylic</th>

                        <th rowspan="2" class="w-28 border-r border-neutral-400" title="Doanh số Cánh Kính">DS Kính</th>
                        <th rowspan="2" class="w-32 border-r border-neutral-400" title="Doanh số đơn Melamin, Laminate gia công">DS Min/Late GC</th>
                        <th rowspan="2" class="w-28 border-r border-neutral-400 font-bold bg-amber-100" title="{{ $viewMode === 'month' ? 'Tổng tiền về trong tháng' : ($viewMode === 'range' ? 'Tổng tiền về trong kỳ' : 'Tổng tiền về trong ngày') }}">
                            Tiền về
                        </th>
                        <th rowspan="2" class="w-28 border-r border-neutral-400 font-bold" title="{{ $viewMode === 'month' ? 'Công nợ cuối tháng' : ($viewMode === 'range' ? 'Công nợ cuối kỳ' : 'Công nợ cuối ngày') }}">
                            Nợ cuối
                        </th>
                        <th class="w-28 border-r border-neutral-400" title="So sánh với công nợ định mức">So định mức</th>
                        <th rowspan="2" class="w-24 border-r border-neutral-400" title="Doanh thu Laminate TM">DT Late TM</th>
                        <th rowspan="2" class="w-24" title="Doanh thu Flywood">DT Flywood</th>
                    </tr>

                    <tr
                        class="header-khaki-sub-row text-center font-bold text-[10px] uppercase text-neutral-800 border-b border-neutral-300 bg-stone-200">
                        <th class="w-28 border-r border-neutral-400" title="Đơn chính, foil, chỉ, BS">Đơn chính</th>
                        <th class="w-24 border-r border-neutral-400" title="Đơn bảo hành">Bảo hành</th>
                        <th class="w-28 border-r border-neutral-400 font-black text-emerald-900 bg-stone-300">
                            {{ number_format($debtVsPolicyPercent, 0) }}%</th>
                    </tr>
                </thead>

                {{-- DANH SÁCH KHÁCH HÀNG (Rows) --}}
                <tbody class="divide-y divide-neutral-300 text-[11px] text-neutral-800">
                    {{-- DÒNG MÀU VÀNG NHẠT TỔNG CỘNG (Soft Light Yellow Total Row) --}}
                    <tr class="row-total-day font-bold text-xs">
                        <td class="text-center py-2">—</td>
                        <td class="text-center py-2">—</td>
                        <td class="py-2 pl-2 uppercase font-black">
                            {{ $viewMode === 'month' ? 'TỔNG CỘNG THÁNG' : ($viewMode === 'range' ? 'TỔNG CỘNG KỲ' : 'TỔNG CỘNG NGÀY') }}
                        </td>
                        <td class="py-2 pr-2 text-right font-black">
                            {{ $displayStartMonthDebt > 0 ? number_format($displayStartMonthDebt, 0, ',', '.') : '-' }}
                        </td>
                        <td class="py-2 pr-2 text-right font-black">
                            {{ $displayPolicyDebt > 0 ? number_format($displayPolicyDebt, 0, ',', '.') : '-' }}
                        </td>

                        {{-- Acrylic chính & BH --}}
                        <td class="py-2 pr-2 text-right">
                            {{ $displayAcrylicMain > 0 ? number_format($displayAcrylicMain, 0, ',', '.') : '-' }}
                        </td>
                        <td class="py-2 pr-2 text-right">
                            {{ $displayAcrylicWarranty > 0 ? number_format($displayAcrylicWarranty, 0, ',', '.') : '-' }}
                        </td>

                        {{-- Cánh kính & Min Late --}}
                        <td class="py-2 pr-2 text-right">
                            {{ $displayGlass > 0 ? number_format($displayGlass, 0, ',', '.') : '-' }}
                        </td>
                        <td class="py-2 pr-2 text-right">
                            {{ $displayMinLate > 0 ? number_format($displayMinLate, 0, ',', '.') : '-' }}
                        </td>

                        {{-- Tiền về trong ngày --}}
                        <td class="py-2 pr-2 text-right font-black">
                            {{ $displayPaidInDay > 0 ? number_format($displayPaidInDay, 0, ',', '.') : '-' }}
                        </td>

                        {{-- Công nợ cuối ngày --}}
                        <td class="py-2 pr-2 text-right font-black">
                            {{ $displayEndDayDebt > 0 ? number_format($displayEndDayDebt, 0, ',', '.') : '-' }}
                        </td>

                        {{-- So sánh định mức --}}
                        <td
                            class="py-2 pr-2 text-right {{ $displayDebtVsPolicy < 0 ? 'text-total-danger font-black' : ($displayDebtVsPolicy > 0 ? 'text-total-success font-black' : '') }}">
                            @if($displayPolicyDebt > 0 || $displayEndDayDebt > 0)
                                {{ number_format(abs($displayDebtVsPolicy), 0, ',', '.') }}
                            @else
                                -
                            @endif
                        </td>

                        {{-- Thương mại --}}
                        <td class="py-2 pr-2 text-right">
                            {{ $displayLaminateCommercial > 0 ? number_format($displayLaminateCommercial, 0, ',', '.') : '-' }}
                        </td>
                        <td class="py-2 pr-2 text-right">
                            {{ $displayFlywoodCommercial > 0 ? number_format($displayFlywoodCommercial, 0, ',', '.') : '-' }}
                        </td>
                    </tr>
                    @forelse($tableRows as $idx => $row)
                        @php
                            $rowStaffName = !empty($row['users']) && $row['users']->isNotEmpty() ? $row['users']->pluck('name')->implode(', ') : null;
                        @endphp
                        <tr class="bg-white hover:bg-neutral-50 transition-colors">
                            <td class="text-center py-1.5 border-r border-neutral-300 text-neutral-500 font-medium">
                                {{ $idx + 1 }}
                            </td>
                            <td class="text-center py-1.5 border-r border-neutral-300 font-bold text-neutral-900">
                                {{ $row['customer_code'] }}
                            </td>
                            <td class="py-1.5 pl-2 pr-1 border-r border-neutral-300 text-neutral-900">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="font-bold text-neutral-900">{{ $row['customer_name'] }}</span>
                                    @if($row['new_cust'])
                                        <span class="inline-flex items-center px-1.5 py-0.2 text-[9px] font-bold rounded bg-emerald-100 text-emerald-800 border border-emerald-300">Mới</span>
                                    @endif
                                    @if($row['returning_cust'])
                                        <span class="inline-flex items-center px-1.5 py-0.2 text-[9px] font-bold rounded bg-blue-100 text-blue-800 border border-blue-300">Quay lại</span>
                                    @endif
                                    @if($row['lost_cust'])
                                        <span class="inline-flex items-center px-1.5 py-0.2 text-[9px] font-bold rounded bg-rose-100 text-rose-800 border border-rose-300">Mất đi</span>
                                    @endif
                                </div>
                                @if(!empty($row['customer_phone']) || !empty($rowStaffName))
                                    <div class="text-[10px] text-neutral-500 font-normal flex items-center gap-1.5 mt-0.5">
                                        @if(!empty($row['customer_phone']))
                                            <a href="tel:{{ $row['customer_phone'] }}" class="inline-flex items-center gap-0.5 text-primary-600 hover:underline font-semibold" title="Gọi điện cho khách">
                                                <iconify-icon icon="solar:phone-calling-linear" class="text-xs"></iconify-icon>
                                                {{ $row['customer_phone'] }}
                                            </a>
                                        @endif
                                        @if(!empty($row['customer_phone']) && !empty($rowStaffName))
                                            <span>•</span>
                                        @endif
                                        @if(!empty($rowStaffName))
                                            <span class="text-neutral-500 text-[10px] italic">NV: {{ $rowStaffName }}</span>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td class="py-1.5 pr-2 text-right border-r border-neutral-300">
                                {{ $row['start_month_debt'] > 0 ? number_format($row['start_month_debt'], 0, ',', '.') : '-' }}
                            </td>
                            <td class="py-1.5 pr-2 text-right border-r border-neutral-300">
                                {{ $row['policy_debt'] > 0 ? number_format($row['policy_debt'], 0, ',', '.') : '-' }}
                            </td>

                            {{-- Acrylic chính & BH --}}
                            <td
                                class="py-1.5 pr-2 text-right border-r border-neutral-300 {{ $row['acrylic_main'] > 0 ? 'text-indigo-700 font-bold' : 'text-neutral-400' }}">
                                {{ $row['acrylic_main'] > 0 ? number_format($row['acrylic_main'], 0, ',', '.') : '-' }}
                            </td>
                            <td
                                class="py-1.5 pr-2 text-right border-r border-neutral-300 {{ $row['acrylic_warranty'] > 0 ? 'text-purple-700 font-bold' : 'text-neutral-400' }}">
                                {{ $row['acrylic_warranty'] > 0 ? number_format($row['acrylic_warranty'], 0, ',', '.') : '-' }}
                            </td>

                            {{-- Cánh kính & Min Late --}}
                            <td
                                class="py-1.5 pr-2 text-right border-r border-neutral-300 {{ $row['glass'] > 0 ? 'text-cyan-700 font-bold' : 'text-neutral-400' }}">
                                {{ $row['glass'] > 0 ? number_format($row['glass'], 0, ',', '.') : '-' }}
                            </td>
                            <td
                                class="py-1.5 pr-2 text-right border-r border-neutral-300 {{ $row['min_late'] > 0 ? 'text-amber-700 font-bold' : 'text-neutral-400' }}">
                                {{ $row['min_late'] > 0 ? number_format($row['min_late'], 0, ',', '.') : '-' }}
                            </td>

                            {{-- Tiền về trong ngày --}}
                            <td
                                class="py-1.5 pr-2 text-right border-r border-neutral-300 {{ $row['paid_in_day'] > 0 ? 'text-emerald-700 font-bold bg-emerald-50' : 'text-neutral-400' }}">
                                {{ $row['paid_in_day'] > 0 ? number_format($row['paid_in_day'], 0, ',', '.') : '-' }}
                            </td>

                            {{-- Công nợ cuối ngày --}}
                            <td class="py-1.5 pr-2 text-right border-r border-neutral-300 font-semibold text-neutral-800">
                                {{ $row['end_day_debt'] > 0 ? number_format($row['end_day_debt'], 0, ',', '.') : '-' }}
                            </td>

                            {{-- So sánh định mức --}}
                            <td
                                class="py-1.5 pr-2 text-right border-r border-neutral-300 {{ $row['debt_vs_policy'] < 0 ? 'text-danger-600 font-bold' : ($row['debt_vs_policy'] > 0 ? 'text-success-600 font-semibold' : 'text-neutral-600') }}">
                                @if($row['policy_debt'] > 0 || $row['end_day_debt'] > 0)
                                    {{ number_format(abs($row['debt_vs_policy']), 0, ',', '.') }}
                                @else
                                    -
                                @endif
                            </td>

                            {{-- Thương mại --}}
                            <td class="py-1.5 pr-2 text-right border-r border-neutral-300 text-neutral-400">
                                {{ $row['laminate_commercial'] > 0 ? number_format($row['laminate_commercial'], 0, ',', '.') : '-' }}
                            </td>
                            <td class="py-1.5 pr-2 text-right text-neutral-400">
                                {{ $row['Flywood_commercial'] > 0 ? number_format($row['Flywood_commercial'], 0, ',', '.') : '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="14" class="py-4 px-4 text-neutral-500 text-xs text-center">
                                Chưa có khách hàng nào
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    </div> {{-- end #tab-pane-debt --}}

    {{-- TAB 3: BẢNG TỔNG HỢP DOANH SỐ THEO THÁNG & LŨY KẾ NĂM (T1–T12) --}}
    <div id="tab-pane-yearly_summary" class="{{ $activeTab === 'yearly_summary' ? '' : 'hidden' }} mb-6">
        @if($yearlySummaryReport)
            <div class="card border border-neutral-300 rounded-xl shadow-sm bg-white overflow-hidden">
                <div class="px-4 py-3 border-b border-neutral-200 bg-orange-50/70 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <div class="w-8 h-8 rounded-lg bg-orange-100 text-orange-700 border border-orange-200 flex items-center justify-center shrink-0">
                            <iconify-icon icon="solar:chart-square-bold-duotone" class="text-lg"></iconify-icon>
                        </div>
                        <div>
                            <h5 class="text-xs sm:text-sm font-extrabold uppercase text-neutral-900 m-0">
                                Bảng Tổng Hợp Doanh Số Tháng &amp; Lũy Kế Năm {{ $yearlySummaryReport['year'] }}
                            </h5>
                            <p class="text-[11px] text-neutral-500 m-0">
                                Tổng hợp 8 nhóm doanh số từng tháng (T1–T12) và lũy kế từ đầu năm (ĐẾN T1–ĐẾN T12)
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 flex-wrap">
                        <label class="text-xs font-semibold text-neutral-700">Chọn năm:</label>
                        <select onchange="changeYearlySummaryYear(this.value)"
                            class="form-select text-xs font-bold rounded-lg border-neutral-300 py-1.5 pl-2.5 pr-8 bg-white">
                            @for($sy = now()->year - 3; $sy <= now()->year + 1; $sy++)
                                <option value="{{ $sy }}" {{ $yearlySummaryReport['year'] == $sy ? 'selected' : '' }}>Năm {{ $sy }}</option>
                            @endfor
                        </select>

                        <div class="hidden xl:flex items-center gap-1 border-l border-neutral-300 pl-2">
                            <span class="text-[11px] font-semibold text-neutral-500 mr-0.5">Nhảy nhanh:</span>
                            @for($jm = 1; $jm <= 12; $jm++)
                                <button type="button" onclick="scrollToSummaryMonth({{ $jm }})"
                                    class="px-2 py-1 rounded text-[11px] font-bold transition {{ $jm == $month && $yearlySummaryReport['year'] == $year ? 'bg-orange-600 text-white shadow-2xs' : 'bg-white border border-neutral-200 text-neutral-700 hover:bg-orange-100' }}">
                                    T{{ $jm }}
                                </button>
                            @endfor
                        </div>

                        <a href="{{ route('reports.revenue.yearly-summary.export', array_merge(request()->query(), ['summary_year' => $yearlySummaryReport['year']])) }}"
                            class="btn bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold px-3 py-1.5 rounded-lg flex items-center gap-1.5 shadow-2xs">
                            <iconify-icon icon="solar:file-download-outline" class="text-sm"></iconify-icon>
                            <span>Xuất Excel Năm {{ $yearlySummaryReport['year'] }}</span>
                        </a>
                    </div>
                </div>

                <div id="yearly-summary-scroll-wrap" class="table-responsive yearly-sticky-wrap">
                    <table class="table-excel table-yearly-summary mb-0">
                        <thead>
                            <tr>
                                <th rowspan="2" class="yearly-sticky-col yearly-sticky-col-1 text-center font-extrabold text-[11px] uppercase" style="background-color:#f4b084; color:#1e3a8a;">STT</th>
                                <th rowspan="2" class="yearly-sticky-col yearly-sticky-col-2 text-center font-extrabold text-[11px] uppercase" style="background-color:#f4b084; color:#1e3a8a;">MÔ TẢ</th>
                                @for($m = 1; $m <= 12; $m++)
                                    <th colspan="2" id="ys-month-col-{{ $m }}" class="text-center font-extrabold text-xs uppercase"
                                        style="background-color: {{ $m == $month && $yearlySummaryReport['year'] == $year ? '#fed7aa' : '#f4b084' }}; color:#c00000;">
                                        {{ $m }}.{{ $yearlySummaryReport['year'] }}
                                    </th>
                                @endfor
                            </tr>
                            <tr>
                                @for($m = 1; $m <= 12; $m++)
                                    <th class="text-center font-extrabold text-[11px] uppercase" style="background-color:#f4b084; color:#c00000; min-width: 118px;">
                                        T{{ $m }}
                                    </th>
                                    <th class="text-center font-extrabold text-[11px] uppercase" style="background-color:#f4b084; color:#c00000; min-width: 126px;">
                                        ĐẾN T{{ $m }}
                                    </th>
                                @endfor
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($yearlySummaryReport['rows'] as $idx => $rowDef)
                                @php $rKey = $rowDef['key']; @endphp
                                <tr class="hover:bg-blue-50/40 transition-colors">
                                    <td class="yearly-sticky-col yearly-sticky-col-1 text-center font-bold text-xs" style="background-color:#ffffff; color:#1d4ed8;">
                                        {{ $idx + 1 }}
                                    </td>
                                    <td class="yearly-sticky-col yearly-sticky-col-2 text-left font-bold text-xs uppercase" style="background-color:#ffffff; color:#1d4ed8;">
                                        {{ $rowDef['label'] }}
                                    </td>
                                    @for($m = 1; $m <= 12; $m++)
                                        @php
                                            $mVal = (float) ($yearlySummaryReport['monthly'][$rKey][$m] ?? 0);
                                            $cVal = (float) ($yearlySummaryReport['cumulative'][$rKey][$m] ?? 0);
                                        @endphp
                                        <td class="text-right font-semibold text-xs tabular-nums" style="color:#1d4ed8;">
                                            {{ $mVal != 0.0 ? number_format($mVal, 0, '.', ',') : '' }}
                                        </td>
                                        <td class="text-right font-semibold text-xs tabular-nums" style="background-color:#f8fafc; color:#1d4ed8;">
                                            {{ $cVal != 0.0 ? number_format($cVal, 0, '.', ',') : '-' }}
                                        </td>
                                    @endfor
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="2" class="yearly-sticky-col yearly-sticky-col-total text-center font-extrabold text-sm uppercase"
                                    style="background-color:#f4b084; color:#dc2626; border-top: 2px solid #94a3b8;">
                                    TỔNG DOANH SỐ
                                </td>
                                @for($m = 1; $m <= 12; $m++)
                                    @php
                                        $tM = (float) ($yearlySummaryReport['total_month'][$m] ?? 0);
                                        $tC = (float) ($yearlySummaryReport['total_cumulative'][$m] ?? 0);
                                    @endphp
                                    <td class="text-right font-extrabold text-xs sm:text-sm tabular-nums"
                                        style="background-color:#f4b084; color:#dc2626; border-top: 2px solid #94a3b8;">
                                        {{ number_format($tM, 0, '.', ',') }}
                                    </td>
                                    <td class="text-right font-extrabold text-xs sm:text-sm tabular-nums"
                                        style="background-color:#f4b084; color:#dc2626; border-top: 2px solid #94a3b8;">
                                        {{ number_format($tC, 0, '.', ',') }}
                                    </td>
                                @endfor
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <div class="px-4 py-2.5 bg-neutral-50 border-t border-neutral-200 text-[11px] text-neutral-500 flex flex-wrap items-center justify-between gap-2">
                    <span>* Dữ liệu khớp tự động với phân loại Sổ Theo Dõi Đơn Hàng (tổng 8 nhóm chỉ tiêu theo từng tháng và lũy kế từ T1).</span>
                    <span>* Đang tôn trọng bộ lọc nhân viên, nhóm thị trường, khách hàng &amp; loại đơn hiện hành.</span>
                </div>
            </div>
        @endif
    </div> {{-- end #tab-pane-yearly_summary --}}

    {{-- TAB 4: BÁO CÁO TIỀN VỀ & PHÂN BỔ TIỀN VỀ THEO THỨ TỰ ƯU TIÊN --}}
    <div id="tab-pane-collections" class="{{ $activeTab === 'collections' ? '' : 'hidden' }} mb-6">
        @if($collectionsReport)
            @php
                $colRows = $collectionsReport['tableRows'];
                $colTotals = $collectionsReport['totals'];
                $colCounts = $collectionsReport['counts'];
                $colSeg = $collectionsReport['segment'];
                $colViewMode = $collectionsReport['viewMode'];
                $colMonth = $collectionsReport['month'];
                $colYear = $collectionsReport['year'];
                $colFromDate = $collectionsReport['fromDate'];
                $colToDate = $collectionsReport['toDate'];
                $colSelectedDate = $collectionsReport['selectedDate'];
                $colStaffUser = $collectionsReport['selectedStaffUser'];
            @endphp

            {{-- Banner Tiêu đề & Nút Xuất Excel Tiền Về --}}
            <div class="card border border-emerald-200 rounded-xl bg-white p-3.5 mb-3 shadow-xs flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-lg bg-emerald-50 text-emerald-600 border border-emerald-200 flex items-center justify-center shrink-0">
                        <iconify-icon icon="solar:wallet-money-bold-duotone" class="text-lg"></iconify-icon>
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h5 class="text-xs sm:text-sm font-extrabold text-neutral-900 m-0">
                                @if($colViewMode === 'month')
                                    Báo cáo tiền về Tháng {{ $colMonth }}/{{ $colYear }}
                                @elseif($colViewMode === 'range')
                                    Báo cáo tiền về từ {{ \Carbon\Carbon::parse($colFromDate)->format('d/m/Y') }} đến {{ \Carbon\Carbon::parse($colToDate)->format('d/m/Y') }}
                                @else
                                    Báo cáo tiền về ngày {{ \Carbon\Carbon::parse($colSelectedDate)->format('d/m/Y') }}
                                @endif
                            </h5>
                            <span class="px-2 py-0.5 rounded-md text-[10.5px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-300">
                                {{ $colViewMode === 'month' ? 'Theo Tháng (Mặc định)' : ($colViewMode === 'range' ? 'Khoảng Ngày' : 'Theo Ngày') }}
                            </span>
                        </div>
                        <p class="text-[11px] text-neutral-500 m-0 mt-0.5">
                            Ưu tiên phân bổ tiền về: <strong>(1) Min-Late → (2) Flywood → (3) Late BM → (4) Cánh Kính → (5) Acrylic → Dư chuyển T.sau</strong> (khách đặc biệt lên đầu)
                        </p>
                    </div>
                </div>

                <a href="{{ route('reports.collections.export', request()->query()) }}"
                    class="btn bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold px-3.5 py-2 rounded-lg flex items-center gap-1.5 shadow-2xs">
                    <iconify-icon icon="solar:file-download-outline" class="text-sm"></iconify-icon>
                    <span>Xuất Excel Tiền Về</span>
                </a>
            </div>

            {{-- Khối KPI Tổng Hợp Tiền Về & Phân Bổ Theo 5 Nhóm + Dư T.sau --}}
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-7 gap-2.5 mb-3">
                <div class="card border border-emerald-300 rounded-xl bg-emerald-50/60 p-3 shadow-xs">
                    <div class="text-[10px] font-bold uppercase text-emerald-800">Tổng tiền về</div>
                    <div class="text-base font-extrabold text-emerald-700 mt-0.5">{{ number_format($colTotals['paid_in_period'], 0, ',', '.') }} đ</div>
                    <div class="text-[10px] text-emerald-700/80 mt-0.5">{{ count($colRows) }} KH đang hiển thị</div>
                </div>

                <div class="card border border-neutral-200 rounded-xl bg-white p-3 shadow-xs">
                    <div class="text-[10px] font-bold uppercase text-amber-700">1. Tiền về Min-Late</div>
                    <div class="text-sm font-extrabold text-amber-700 mt-0.5">{{ number_format($colTotals['alloc_min_late'], 0, ',', '.') }} đ</div>
                    <div class="text-[10px] text-neutral-500 mt-0.5">DS: <strong>{{ number_format($colTotals['rev_min_late'], 0, ',', '.') }}</strong></div>
                </div>

                <div class="card border border-neutral-200 rounded-xl bg-white p-3 shadow-xs">
                    <div class="text-[10px] font-bold uppercase text-orange-700">2. Tiền về Flywood</div>
                    <div class="text-sm font-extrabold text-orange-700 mt-0.5">{{ number_format($colTotals['alloc_flywood'], 0, ',', '.') }} đ</div>
                    <div class="text-[10px] text-neutral-500 mt-0.5">DS: <strong>{{ number_format($colTotals['rev_flywood'], 0, ',', '.') }}</strong></div>
                </div>

                <div class="card border border-neutral-200 rounded-xl bg-white p-3 shadow-xs">
                    <div class="text-[10px] font-bold uppercase text-teal-700">3. Tiền về Late BM</div>
                    <div class="text-sm font-extrabold text-teal-700 mt-0.5">{{ number_format($colTotals['alloc_late_bm'], 0, ',', '.') }} đ</div>
                    <div class="text-[10px] text-neutral-500 mt-0.5">DS: <strong>{{ number_format($colTotals['rev_late_bm'], 0, ',', '.') }}</strong></div>
                </div>

                <div class="card border border-neutral-200 rounded-xl bg-white p-3 shadow-xs">
                    <div class="text-[10px] font-bold uppercase text-cyan-700">4. Tiền về Cánh Kính</div>
                    <div class="text-sm font-extrabold text-cyan-700 mt-0.5">{{ number_format($colTotals['alloc_glass'], 0, ',', '.') }} đ</div>
                    <div class="text-[10px] text-neutral-500 mt-0.5">DS: <strong>{{ number_format($colTotals['rev_glass'], 0, ',', '.') }}</strong></div>
                </div>

                <div class="card border border-neutral-200 rounded-xl bg-white p-3 shadow-xs">
                    <div class="text-[10px] font-bold uppercase text-indigo-700">5. Tiền về Acrylic</div>
                    <div class="text-sm font-extrabold text-indigo-700 mt-0.5">{{ number_format($colTotals['alloc_acrylic'], 0, ',', '.') }} đ</div>
                    <div class="text-[10px] text-neutral-500 mt-0.5">DS: <strong>{{ number_format($colTotals['rev_acrylic'], 0, ',', '.') }}</strong></div>
                </div>

                <div class="card border border-neutral-200 rounded-xl bg-neutral-50 p-3 shadow-xs">
                    <div class="text-[10px] font-bold uppercase text-neutral-600">6. Dư chuyển tháng sau</div>
                    <div class="text-sm font-extrabold text-neutral-800 mt-0.5">{{ number_format($colTotals['alloc_excess'], 0, ',', '.') }} đ</div>
                    <div class="text-[10px] text-neutral-500 mt-0.5">Dư T.trước: <strong>{{ number_format($colTotals['carryover_in'], 0, ',', '.') }}</strong></div>
                </div>
            </div>

            {{-- Thanh Lọc Nhanh Nhóm Khách Hàng --}}
            <div class="flex items-center justify-between gap-3 mb-3 flex-wrap">
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="text-xs font-bold text-neutral-600 uppercase tracking-wider flex items-center gap-1.5 mr-1">
                        <iconify-icon icon="solar:users-group-rounded-bold-duotone" class="text-base text-primary-600"></iconify-icon>
                        Lọc nhanh:
                    </span>

                    <a href="{{ route('reports.revenue', array_merge(request()->query(), ['tab' => 'collections', 'col_segment' => 'has_payment'])) }}"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all {{ $colSeg === 'has_payment' ? 'border border-emerald-600 bg-emerald-600 text-white shadow-xs' : 'border border-neutral-200 bg-white text-neutral-700 hover:bg-neutral-50' }}">
                        <span>Có tiền về</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-bold {{ $colSeg === 'has_payment' ? 'bg-white/20 text-white' : 'bg-emerald-100 text-emerald-700' }}">{{ $colCounts['has_payment'] }}</span>
                    </a>

                    <a href="{{ route('reports.revenue', array_merge(request()->query(), ['tab' => 'collections', 'col_segment' => 'special'])) }}"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all {{ $colSeg === 'special' ? 'border border-fuchsia-600 bg-fuchsia-600 text-white shadow-xs' : 'border border-neutral-200 bg-white text-neutral-700 hover:bg-fuchsia-50/60' }}">
                        <span>KH đặc biệt</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-bold {{ $colSeg === 'special' ? 'bg-white/20 text-white' : 'bg-fuchsia-100 text-fuchsia-700' }}">{{ $colCounts['special'] }}</span>
                    </a>

                    <a href="{{ route('reports.revenue', array_merge(request()->query(), ['tab' => 'collections', 'col_segment' => 'active'])) }}"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all {{ $colSeg === 'active' ? 'border border-purple-600 bg-purple-600 text-white shadow-xs' : 'border border-neutral-200 bg-white text-neutral-700 hover:bg-neutral-50' }}">
                        <span>Có phát sinh đơn / tiền</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-bold {{ $colSeg === 'active' ? 'bg-white/20 text-white' : 'bg-purple-100 text-purple-700' }}">{{ $colCounts['active'] }}</span>
                    </a>

                    <a href="{{ route('reports.revenue', array_merge(request()->query(), ['tab' => 'collections', 'col_segment' => 'excess'])) }}"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all {{ $colSeg === 'excess' ? 'border border-amber-600 bg-amber-600 text-white shadow-xs' : 'border border-neutral-200 bg-white text-neutral-700 hover:bg-neutral-50' }}">
                        <span>Dư chuyển tháng sau</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-bold {{ $colSeg === 'excess' ? 'bg-white/20 text-white' : 'bg-amber-100 text-amber-800' }}">{{ $colCounts['excess'] }}</span>
                    </a>

                    <a href="{{ route('reports.revenue', array_merge(request()->query(), ['tab' => 'collections', 'col_segment' => 'all'])) }}"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold transition-all {{ $colSeg === 'all' ? 'border border-primary-600 bg-primary-600 text-white shadow-xs' : 'border border-neutral-200 bg-white text-neutral-700 hover:bg-neutral-50' }}">
                        <span>Tất cả KH</span>
                        <span class="px-1.5 py-0.2 rounded-full text-[10px] font-bold {{ $colSeg === 'all' ? 'bg-white/20 text-white' : 'bg-neutral-100 text-neutral-700' }}">{{ $colCounts['all'] }}</span>
                    </a>
                </div>

                <div class="text-xs text-neutral-500 font-medium">
                    Hiển thị: <strong class="text-neutral-900 font-bold">{{ count($colRows) }}</strong> / {{ $colCounts['all'] }} khách hàng
                </div>
            </div>

            {{-- Bảng Báo Cáo Tiền Về --}}
            <div class="card border border-neutral-300 rounded-xl shadow-sm bg-white overflow-hidden">
                <div class="table-responsive revenue-sticky-wrap">
                    <table class="table-excel mb-0">
                        <thead>
                            <tr class="header-khaki-row text-center font-bold text-[11px] uppercase text-neutral-900 border-b border-neutral-400 bg-stone-200">
                                <th rowspan="2" class="w-10 border-r border-neutral-400">STT</th>
                                <th rowspan="2" class="w-20 border-r border-neutral-400">Mã KH</th>
                                <th rowspan="2" class="w-52 border-r border-neutral-400 text-left pl-2" title="Khách Hàng">
                                    <div>Tên KH</div>
                                    @if($colStaffUser)
                                        <div class="text-[10px] font-normal italic text-neutral-500 normal-case tracking-normal mt-0.5">
                                            (NV: {{ $colStaffUser->user_code ? $colStaffUser->user_code . ' - ' : '' }}{{ $colStaffUser->name }})
                                        </div>
                                    @endif
                                </th>
                                <th rowspan="2" class="w-28 border-r border-neutral-400 text-center" title="Công nợ đầu kỳ">Nợ đầu kỳ</th>
                                <th rowspan="2" class="w-28 border-r border-neutral-400 text-center" title="Dư tháng trước chuyển sang (+)">Dư T.trước (+)</th>
                                <th rowspan="2" class="w-28 border-r border-neutral-400 text-center" title="Tiền thu trong kỳ">Thu kỳ</th>
                                <th rowspan="2" class="w-32 border-r border-neutral-400 font-bold bg-amber-100" title="{{ $colViewMode === 'month' ? 'Tổng tiền về trong tháng' : ($colViewMode === 'range' ? 'Tổng tiền về trong kỳ' : 'Tổng tiền về trong ngày') }}">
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
                            <tr class="row-total-day font-bold text-xs">
                                <td class="text-center py-2">—</td>
                                <td class="text-center py-2">—</td>
                                <td class="py-2 pl-2 uppercase font-black">
                                    {{ $colViewMode === 'month' ? 'TỔNG CỘNG THÁNG' : ($colViewMode === 'range' ? 'TỔNG CỘNG KỲ' : 'TỔNG CỘNG NGÀY') }}
                                </td>
                                <td class="py-2 pr-2 text-right font-black">
                                    {{ $colTotals['start_month_debt'] != 0 ? number_format($colTotals['start_month_debt'], 0, ',', '.') : '-' }}
                                </td>
                                <td class="py-2 pr-2 text-right font-bold">
                                    {{ $colTotals['carryover_in'] > 0 ? number_format($colTotals['carryover_in'], 0, ',', '.') : '-' }}
                                </td>
                                <td class="py-2 pr-2 text-right font-bold">
                                    {{ $colTotals['cash_paid_in_period'] > 0 ? number_format($colTotals['cash_paid_in_period'], 0, ',', '.') : '-' }}
                                </td>
                                <td class="py-2 pr-2 text-right font-black">
                                    {{ $colTotals['paid_in_period'] > 0 ? number_format($colTotals['paid_in_period'], 0, ',', '.') : '-' }}
                                </td>
                                <td class="py-2 pr-2 text-right">
                                    <div>{{ $colTotals['alloc_min_late'] > 0 ? number_format($colTotals['alloc_min_late'], 0, ',', '.') : '-' }}</div>
                                    @if($colTotals['rev_min_late'] > 0)<div class="text-[9.5px] font-normal text-amber-900/70">DS: {{ number_format($colTotals['rev_min_late'], 0, ',', '.') }}</div>@endif
                                </td>
                                <td class="py-2 pr-2 text-right">
                                    <div>{{ $colTotals['alloc_flywood'] > 0 ? number_format($colTotals['alloc_flywood'], 0, ',', '.') : '-' }}</div>
                                    @if($colTotals['rev_flywood'] > 0)<div class="text-[9.5px] font-normal text-amber-900/70">DS: {{ number_format($colTotals['rev_flywood'], 0, ',', '.') }}</div>@endif
                                </td>
                                <td class="py-2 pr-2 text-right">
                                    <div>{{ $colTotals['alloc_late_bm'] > 0 ? number_format($colTotals['alloc_late_bm'], 0, ',', '.') : '-' }}</div>
                                    @if($colTotals['rev_late_bm'] > 0)<div class="text-[9.5px] font-normal text-amber-900/70">DS: {{ number_format($colTotals['rev_late_bm'], 0, ',', '.') }}</div>@endif
                                </td>
                                <td class="py-2 pr-2 text-right">
                                    <div>{{ $colTotals['alloc_glass'] > 0 ? number_format($colTotals['alloc_glass'], 0, ',', '.') : '-' }}</div>
                                    @if($colTotals['rev_glass'] > 0)<div class="text-[9.5px] font-normal text-amber-900/70">DS: {{ number_format($colTotals['rev_glass'], 0, ',', '.') }}</div>@endif
                                </td>
                                <td class="py-2 pr-2 text-right">
                                    <div>{{ $colTotals['alloc_acrylic'] > 0 ? number_format($colTotals['alloc_acrylic'], 0, ',', '.') : '-' }}</div>
                                    @if($colTotals['rev_acrylic'] > 0)<div class="text-[9.5px] font-normal text-amber-900/70">DS: {{ number_format($colTotals['rev_acrylic'], 0, ',', '.') }}</div>@endif
                                </td>
                                <td class="py-2 pr-2 text-right">
                                    {{ $colTotals['alloc_excess'] > 0 ? number_format($colTotals['alloc_excess'], 0, ',', '.') : '-' }}
                                </td>
                                <td class="py-2 pr-2 text-right font-black">
                                    {{ $colTotals['end_day_debt'] != 0 ? number_format($colTotals['end_day_debt'], 0, ',', '.') : '-' }}
                                </td>
                            </tr>

                            @forelse($colRows as $idx => $row)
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
        @endif
    </div> {{-- end #tab-pane-collections --}}

    {{-- Modal Thiết lập Báo cáo Doanh thu (Chỉ dành cho Admin) --}}
    @if(auth()->user()->hasRole('Admin'))
        <x-modal name="set-target-modal" maxWidth="md">
            <div class="px-6 py-4 border-b border-neutral-200 flex items-center justify-between">
                <h5 class="font-bold text-base text-neutral-900 flex items-center gap-2">
                    <iconify-icon icon="solar:settings-bold-duotone" class="text-primary-600 text-xl"></iconify-icon>
                    <span id="modal-target-title">Thiết lập Báo cáo Doanh thu Tháng {{ $month }}/{{ $year }}</span>
                </h5>
                <button type="button" onclick="closeModal('set-target-modal')"
                    class="text-neutral-400 hover:text-neutral-700 text-xl leading-none">&times;</button>
            </div>
            <form id="set-target-form" onsubmit="handleSaveTarget(event)">
                @csrf
                <div class="p-6 grid grid-cols-2 gap-4">
                    <div class="form-group">
                        <label class="form-label font-semibold text-xs text-neutral-600 mb-1">Tháng</label>
                        <select name="month" id="target_month" class="form-select rounded-lg text-sm w-full" required>
                            @for($m = 1; $m <= 12; $m++)
                                <option value="{{ $m }}" {{ $m == $month ? 'selected' : '' }}>Tháng {{ $m }}</option>
                            @endfor
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label font-semibold text-xs text-neutral-600 mb-1">Năm</label>
                        <input type="number" name="year" id="target_year" value="{{ $year }}" min="2020" max="2099"
                            class="form-control rounded-lg text-sm w-full" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label font-semibold text-xs text-neutral-600 mb-1">Mục tiêu DT tháng (VNĐ) <span
                                class="text-danger-500">*</span></label>
                        <input type="number" name="target_amount" id="target_amount" value="{{ $targetMonth }}" min="0"
                            step="1000000" class="form-control rounded-lg text-sm w-full font-bold text-primary-700"
                            placeholder="Ví dụ: 500000000" required>
                        <span class="text-[11px] text-neutral-400 mt-1 block">Ví dụ: 500.000.000 đ</span>
                    </div>
                    <div class="form-group">
                        <label class="form-label font-semibold text-xs text-neutral-600 mb-1">Mục tiêu DT ngày (VNĐ) <span
                                class="text-danger-500">*</span></label>
                        <input type="number" name="target_day_amount" id="target_day_amount" value="{{ round($targetDay) }}"
                            min="0" step="100000" class="form-control rounded-lg text-sm w-full font-bold text-amber-700"
                            placeholder="Ví dụ: 20000000" required>
                        <span class="text-[11px] text-neutral-400 mt-1 block">Tự tính hoặc nhập trực tiếp.</span>
                    </div>
                    <div class="form-group">
                        <label class="form-label font-semibold text-xs text-neutral-600 mb-1">Số tháng tính KH mất đi <span
                                class="text-danger-500">*</span></label>
                        <input type="number" name="lost_months" id="lost_months" value="{{ $lostMonths ?? 6 }}" min="1" max="60"
                            class="form-control rounded-lg text-sm w-full" placeholder="Ví dụ: 6" required>
                        <span class="text-[11px] text-neutral-400 mt-1 block">Mặc định: 6 tháng không có đơn.</span>
                    </div>
                    <div class="form-group">
                        <label class="form-label font-semibold text-xs text-neutral-600 mb-1">Số tháng tính KH quay lại <span
                                class="text-danger-500">*</span></label>
                        <input type="number" name="returning_months" id="returning_months" value="{{ $returningMonths ?? 6 }}"
                            min="1" max="60" class="form-control rounded-lg text-sm w-full" placeholder="Ví dụ: 6" required>
                        <span class="text-[11px] text-neutral-400 mt-1 block">Mặc định: Sau 6 tháng đặt lại đơn.</span>
                    </div>
                </div>
                <div class="px-6 py-4 border-t border-neutral-200 flex justify-end gap-3 bg-neutral-50 rounded-b-xl">
                    <button type="button" onclick="closeModal('set-target-modal')"
                        class="btn btn-neutral px-4 py-2 rounded-lg text-sm">Hủy</button>
                    <button type="submit" id="save-target-btn"
                        class="btn btn-primary px-5 py-2 rounded-lg text-sm font-semibold shadow-sm">
                        Lưu Thiết Lập
                    </button>
                </div>
            </form>
        </x-modal>
    @endif

    {{-- Modal Tùy Chọn Xuất Excel --}}
    <x-modal name="export-revenue-modal" maxWidth="lg">
        <div class="px-6 py-4 border-b border-neutral-200 flex items-center justify-between">
            <h5 class="font-bold text-base text-neutral-900 flex items-center gap-2">
                <iconify-icon icon="solar:file-download-bold-duotone" class="text-emerald-600 text-xl"></iconify-icon>
                <span>Tùy Chọn Xuất Excel Báo Cáo Doanh Thu</span>
            </h5>
            <button type="button" onclick="closeModal('export-revenue-modal')"
                class="text-neutral-400 hover:text-neutral-700 text-xl leading-none">&times;</button>
        </div>
        <form method="GET" action="{{ route('reports.revenue.export') }}" target="_blank" onsubmit="return validateExportForm(event)">
            @if($filterUserId)<input type="hidden" name="user_id" value="{{ $filterUserId }}">@endif
            @foreach($reportFilters as $fk => $fv)
                @if($fv !== '')<input type="hidden" name="{{ $fk }}" value="{{ $fv }}">@endif
            @endforeach

            <div class="p-6 space-y-4">
                <div class="space-y-3">
                    {{-- Tùy chọn 1: Ngày đang xem --}}
                    <label class="flex items-start gap-3 p-3 rounded-xl border border-neutral-200 hover:border-primary-500 hover:bg-primary-50/30 cursor-pointer transition-all">
                        <input type="radio" name="export_type" value="single" checked class="mt-1 text-primary-600 focus:ring-primary-500 cursor-pointer" onchange="handleExportTypeChange(this.value)">
                        <div class="flex-1">
                            <div class="text-sm font-bold text-neutral-800 flex items-center gap-1.5">
                                <iconify-icon icon="solar:calendar-date-bold-duotone" class="text-primary-600 text-base"></iconify-icon>
                                <span>Chỉ xuất ngày đang xem</span>
                            </div>
                            <p class="text-xs text-neutral-500 mt-0.5">Ngày: <strong class="text-neutral-700 font-semibold">{{ $selectedCarbon->format('d/m/Y') }}</strong></p>
                            <input type="hidden" name="date" value="{{ $selectedDate }}">
                        </div>
                    </label>

                    {{-- Tùy chọn 2: Khoảng ngày tùy chọn trong tháng --}}
                    @php
                        $endOfSelectedMonth = $selectedCarbon->copy()->endOfMonth()->toDateString();
                        $defaultExportFromDate = ($viewMode === 'range' && !empty($fromDate))
                            ? $fromDate
                            : $selectedCarbon->copy()->startOfMonth()->toDateString();

                        $defaultExportToDate = ($viewMode === 'range' && !empty($toDate))
                            ? $toDate
                            : ($viewMode === 'month'
                                ? ($endOfSelectedMonth > $todayDate ? $todayDate : $endOfSelectedMonth)
                                : ($selectedDate > $todayDate ? $todayDate : $selectedDate));

                        // Nếu là ngày 1 đầu tháng thì đặt Đến ngày là ngày hôm nay (nếu cùng tháng) hoặc ngày cuối tháng
                        if ($defaultExportToDate === $defaultExportFromDate && $endOfSelectedMonth > $defaultExportFromDate) {
                            $defaultExportToDate = ($endOfSelectedMonth > $todayDate && $selectedCarbon->isCurrentMonth())
                                ? $todayDate
                                : $endOfSelectedMonth;
                        }
                    @endphp
                    <label class="flex items-start gap-3 p-3 rounded-xl border border-neutral-200 hover:border-primary-500 hover:bg-primary-50/30 cursor-pointer transition-all">
                        <input type="radio" name="export_type" value="range" class="mt-1 text-primary-600 focus:ring-primary-500 cursor-pointer" onchange="handleExportTypeChange(this.value)">
                        <div class="flex-1">
                            <div class="text-sm font-bold text-neutral-800 flex items-center gap-1.5">
                                <iconify-icon icon="solar:calendar-minimalistic-bold-duotone" class="text-amber-600 text-base"></iconify-icon>
                                <span>Khoảng ngày trong tháng</span>
                            </div>
                            <p class="text-xs text-neutral-500 mt-0.5">Xuất các ngày liên tiếp từ ngày bắt đầu đến ngày kết thúc.</p>
                            
                            {{-- Input Chọn Khoảng Ngày trong tháng (Cho phép tự do chọn mọi tháng/năm) --}}
                            <div id="export-range-inputs" class="grid grid-cols-2 gap-2.5 mt-3 hidden">
                                <div>
                                    <label class="text-[11px] font-semibold text-neutral-600 mb-1 block">Từ ngày:</label>
                                    <input type="date" name="from_date" id="export_from_date" 
                                        value="{{ $defaultExportFromDate }}" 
                                        max="{{ $todayDate }}"
                                        onchange="handleFromDateChange()"
                                        class="form-control rounded-lg text-xs py-1.5 px-2.5 w-full border-neutral-300">
                                </div>
                                <div>
                                    <label class="text-[11px] font-semibold text-neutral-600 mb-1 block">Đến ngày:</label>
                                    <input type="date" name="to_date" id="export_to_date" 
                                        value="{{ $defaultExportToDate }}" 
                                        max="{{ $todayDate }}"
                                        onchange="handleToDateChange()"
                                        class="form-control rounded-lg text-xs py-1.5 px-2.5 w-full border-neutral-300">
                                </div>
                            </div>
                        </div>
                    </label>

                    {{-- Tùy chọn 3: Cả tháng --}}
                    <label class="flex items-start gap-3 p-3 rounded-xl border border-neutral-200 hover:border-primary-500 hover:bg-primary-50/30 cursor-pointer transition-all">
                        <input type="radio" name="export_type" value="month" class="mt-1 text-primary-600 focus:ring-primary-500 cursor-pointer" onchange="handleExportTypeChange(this.value)">
                        <div class="flex-1">
                            <div class="text-sm font-bold text-neutral-800 flex items-center gap-1.5">
                                <iconify-icon icon="solar:calendar-bold-duotone" class="text-emerald-600 text-base"></iconify-icon>
                                <span>Xuất trọn vẹn cả tháng</span>
                            </div>
                            <p class="text-xs text-neutral-500 mt-0.5">Xuất tất cả các ngày trong tháng (từ ngày 1 đến ngày cuối tháng / ngày hiện tại).</p>
                            
                            {{-- Input Chọn Tháng/Năm --}}
                            <div id="export-month-inputs" class="grid grid-cols-2 gap-2.5 mt-3 hidden">
                                <div>
                                    <label class="text-[11px] font-semibold text-neutral-600 mb-1 block">Tháng:</label>
                                    <select name="export_month" class="form-select rounded-lg text-xs py-1.5 px-2.5 w-full border-neutral-300">
                                        @for($m = 1; $m <= 12; $m++)
                                            <option value="{{ $m }}" {{ $month == $m ? 'selected' : '' }}>Tháng {{ $m }}</option>
                                        @endfor
                                    </select>
                                </div>
                                <div>
                                    <label class="text-[11px] font-semibold text-neutral-600 mb-1 block">Năm:</label>
                                    <input type="number" name="export_year" value="{{ $year }}" min="2020" max="2050"
                                        class="form-control rounded-lg text-xs py-1.5 px-2.5 w-full border-neutral-300">
                                </div>
                            </div>
                        </div>
                    </label>
                </div>

                @if($filterUserId || $search || $orderTypeFilter)
                    <div class="p-3 bg-neutral-50 rounded-xl border border-neutral-200 text-xs text-neutral-600 flex items-center gap-2">
                        <iconify-icon icon="solar:info-circle-bold-duotone" class="text-primary-600 text-base shrink-0"></iconify-icon>
                        <span>Đang áp dụng bộ lọc hiện tại: @if($filterUserId)<strong>1 Nhân viên</strong>@endif @if($orderTypeFilter)<strong>Loại đơn: {{ $orderTypeFilter }}</strong>@endif @if($search)<strong>Từ khóa: "{{ $search }}"</strong>@endif</span>
                    </div>
                @endif
            </div>

            <div class="px-6 py-4 border-t border-neutral-200 flex justify-end gap-3 bg-neutral-50 rounded-b-xl">
                <button type="button" onclick="closeModal('export-revenue-modal')" class="btn btn-neutral px-4 py-2 rounded-lg text-sm">Hủy</button>
                <button type="submit" class="btn btn-primary px-5 py-2 rounded-lg text-sm font-semibold shadow-sm">
                    Tải File Excel
                </button>
            </div>
        </form>
    </x-modal>

    {{-- Modal Bộ Lọc Báo Cáo Doanh Thu Chi Tiết (Chuẩn giống Lọc đơn hàng) --}}
    <x-modal name="revenue-filter-modal" maxWidth="2xl">
        <div class="px-6 py-4 border-b border-neutral-200 flex items-center justify-between bg-neutral-50/70">
            <div class="flex items-center gap-2.5">
                <span class="w-8 h-8 rounded-lg bg-primary-50 text-primary-600 border border-primary-200 flex items-center justify-center">
                    <iconify-icon icon="solar:filter-bold-duotone" class="text-lg"></iconify-icon>
                </span>
                <div>
                    <h5 class="font-bold text-base text-neutral-800 m-0">Bộ lọc Báo cáo Doanh thu chi tiết</h5>
                    <p class="text-[11px] text-neutral-500 m-0">Kết hợp nhiều tiêu chí theo thời gian, khách hàng, loại đơn &amp; giá trị</p>
                </div>
            </div>
            <button type="button" onclick="closeModal('revenue-filter-modal')"
                class="text-neutral-400 hover:text-neutral-700 text-xl leading-none">&times;</button>
        </div>
        <form method="GET" action="{{ route('reports.revenue') }}" id="revenue-filter-form" onsubmit="return validateFilterForm(event)">
            <input type="hidden" name="tab" id="modal_filter_tab" value="{{ $activeTab }}">
            <input type="hidden" name="summary_year" value="{{ $summaryYear }}">
            @if(request()->filled('col_segment'))
                <input type="hidden" name="col_segment" value="{{ request('col_segment') }}">
            @endif
            <div class="p-6 space-y-5 max-h-[75vh] overflow-y-auto">

                {{-- 1. Chế độ xem & Thời gian báo cáo --}}
                <div class="space-y-3">
                    <div class="text-xs font-bold uppercase tracking-wider text-primary-700 flex items-center gap-1.5 border-b border-neutral-100 pb-1.5">
                        <iconify-icon icon="lucide:calendar-range" class="text-sm"></iconify-icon>
                        <span>1. Thời gian báo cáo</span>
                    </div>
                    <div class="grid grid-cols-3 gap-3">
                        <label class="filter-mode-card border-2 rounded-xl p-2.5 cursor-pointer flex flex-col items-center text-center gap-1 transition-all {{ $viewMode === 'day' ? 'border-primary-600 bg-primary-50/50 shadow-xs' : 'border-neutral-200 bg-white hover:border-neutral-300' }}"
                            onclick="selectFilterViewMode('day')">
                            <input type="radio" name="view_mode" value="day" class="hidden" {{ $viewMode === 'day' ? 'checked' : '' }} id="filter_mode_day">
                            <div class="w-7 h-7 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                                <iconify-icon icon="solar:calendar-date-bold-duotone" class="text-base"></iconify-icon>
                            </div>
                            <div class="text-xs font-bold text-neutral-900 leading-tight">Theo từng ngày</div>
                        </label>

                        <label class="filter-mode-card border-2 rounded-xl p-2.5 cursor-pointer flex flex-col items-center text-center gap-1 transition-all {{ $viewMode === 'range' ? 'border-primary-600 bg-primary-50/50 shadow-xs' : 'border-neutral-200 bg-white hover:border-neutral-300' }}"
                            onclick="selectFilterViewMode('range')">
                            <input type="radio" name="view_mode" value="range" class="hidden" {{ $viewMode === 'range' ? 'checked' : '' }} id="filter_mode_range">
                            <div class="w-7 h-7 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                                <iconify-icon icon="solar:calendar-minimalistic-bold-duotone" class="text-base"></iconify-icon>
                            </div>
                            <div class="text-xs font-bold text-neutral-900 leading-tight">Khoảng ngày</div>
                        </label>

                        <label class="filter-mode-card border-2 rounded-xl p-2.5 cursor-pointer flex flex-col items-center text-center gap-1 transition-all {{ $viewMode === 'month' ? 'border-primary-600 bg-primary-50/50 shadow-xs' : 'border-neutral-200 bg-white hover:border-neutral-300' }}"
                            onclick="selectFilterViewMode('month')">
                            <input type="radio" name="view_mode" value="month" class="hidden" {{ $viewMode === 'month' ? 'checked' : '' }} id="filter_mode_month">
                            <div class="w-7 h-7 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                                <iconify-icon icon="solar:calendar-bold-duotone" class="text-base"></iconify-icon>
                            </div>
                            <div class="text-xs font-bold text-neutral-900 leading-tight">Tổng của tháng</div>
                        </label>
                    </div>

                    <div id="filter-date-container" class="{{ $viewMode === 'day' ? 'block' : 'hidden' }}">
                        <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Ngày xem báo cáo</label>
                        <input type="date" name="date" id="modal_filter_date" value="{{ $selectedDate }}" max="{{ $todayDate }}"
                            class="form-control rounded-lg text-xs font-semibold border-neutral-300 bg-neutral-50 focus:bg-white w-full">
                    </div>

                    <div id="filter-range-container" class="{{ $viewMode === 'range' ? 'block' : 'hidden' }}">
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Từ ngày</label>
                                <input type="date" name="from_date" id="modal_filter_from_date"
                                    value="{{ $defaultExportFromDate }}" max="{{ $todayDate }}"
                                    onchange="handleFilterFromDateChange()"
                                    class="form-control rounded-lg text-xs font-semibold border-neutral-300 bg-neutral-50 focus:bg-white w-full">
                            </div>
                            <div>
                                <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Đến ngày</label>
                                <input type="date" name="to_date" id="modal_filter_to_date"
                                    value="{{ $defaultExportToDate }}" max="{{ $todayDate }}"
                                    onchange="handleFilterToDateChange()"
                                    class="form-control rounded-lg text-xs font-semibold border-neutral-300 bg-neutral-50 focus:bg-white w-full">
                            </div>
                        </div>
                    </div>

                    <div id="filter-month-container" class="{{ $viewMode === 'month' ? 'block' : 'hidden' }}">
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Tháng</label>
                                <select name="month" id="modal_filter_month" class="form-select rounded-lg text-xs font-semibold border-neutral-300 bg-neutral-50 focus:bg-white w-full">
                                    @for($m = 1; $m <= 12; $m++)
                                        <option value="{{ $m }}" {{ $month == $m ? 'selected' : '' }}>Tháng {{ $m }}</option>
                                    @endfor
                                </select>
                            </div>
                            <div>
                                <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Năm</label>
                                <select name="year" id="modal_filter_year" class="form-select rounded-lg text-xs font-semibold border-neutral-300 bg-neutral-50 focus:bg-white w-full">
                                    @for($y = now()->year - 2; $y <= now()->year + 1; $y++)
                                        <option value="{{ $y }}" {{ $year == $y ? 'selected' : '' }}>Năm {{ $y }}</option>
                                    @endfor
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- 2. Khách hàng & Phân loại đơn hàng (Chuẩn giống Lọc đơn hàng) --}}
                <div class="space-y-3">
                    <div class="text-xs font-bold uppercase tracking-wider text-primary-700 flex items-center gap-1.5 border-b border-neutral-100 pb-1.5">
                        <iconify-icon icon="lucide:users" class="text-sm"></iconify-icon>
                        <span>2. Khách hàng &amp; Phân loại đơn hàng</span>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3.5">
                        <div class="md:col-span-2">
                            <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Khách hàng</label>
                            <select name="filter_customer_id" id="modal_filter_customer_id" class="rounded-lg w-full text-xs">
                                <option value="">-- Tất cả khách hàng --</option>
                                @foreach($filterCustomers as $fc)
                                    <option value="{{ $fc->id }}" {{ ($reportFilters['filter_customer_id'] ?? '') == $fc->id ? 'selected' : '' }}>
                                        {{ $fc->customer_code }} - {{ $fc->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Nhóm thị trường</label>
                            <select name="filter_market_group_id" class="form-select rounded-lg text-xs">
                                <option value="">-- Tất cả nhóm --</option>
                                @foreach($marketGroups ?? [] as $mg)
                                    <option value="{{ $mg->id }}" {{ ($reportFilters['filter_market_group_id'] ?? '') == $mg->id ? 'selected' : '' }}>
                                        {{ $mg->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Trạng thái đơn</label>
                            <select name="filter_status" class="form-select rounded-lg text-xs">
                                <option value="">-- Tất cả --</option>
                                <option value="pending" {{ ($reportFilters['filter_status'] ?? '') === 'pending' ? 'selected' : '' }}>Chờ xử lý</option>
                                <option value="edit_requested" {{ ($reportFilters['filter_status'] ?? '') === 'edit_requested' ? 'selected' : '' }}>Yêu cầu sửa đơn</option>
                                <option value="transferred" {{ ($reportFilters['filter_status'] ?? '') === 'transferred' ? 'selected' : '' }}>Chuyển sản xuất</option>
                                <option value="in_production" {{ ($reportFilters['filter_status'] ?? '') === 'in_production' ? 'selected' : '' }}>Đang sản xuất</option>
                                <option value="completed" {{ ($reportFilters['filter_status'] ?? '') === 'completed' ? 'selected' : '' }}>Hoàn thành</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Loại đơn</label>
                            <select name="order_type" id="modal_filter_order_type" class="form-select rounded-lg text-xs">
                                <option value="">-- Tất cả --</option>
                                <option value="acrylic" {{ $orderTypeFilter === 'acrylic' ? 'selected' : '' }}>Acrylic</option>
                                <option value="glass" {{ $orderTypeFilter === 'glass' ? 'selected' : '' }}>Kính</option>
                                <option value="min_late" {{ $orderTypeFilter === 'min_late' ? 'selected' : '' }}>Min-Late</option>
                                <option value="min_late_bm" {{ $orderTypeFilter === 'min_late_bm' ? 'selected' : '' }}>Min-Late BM</option>
                                <option value="rework" {{ $orderTypeFilter === 'rework' ? 'selected' : '' }}>Đơn sửa tấm</option>
                                <option value="Flywood" {{ $orderTypeFilter === 'Flywood' ? 'selected' : '' }}>Flywood</option>
                                <option value="lic" {{ $orderTypeFilter === 'lic' ? 'selected' : '' }}>Gia công lic</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Nguồn / Tính chất đơn</label>
                            <select name="filter_relation_type" class="form-select rounded-lg text-xs">
                                <option value="">-- Tất cả --</option>
                                <option value="main" {{ ($reportFilters['filter_relation_type'] ?? '') === 'main' ? 'selected' : '' }}>Đơn chính (gốc)</option>
                                <option value="additional" {{ ($reportFilters['filter_relation_type'] ?? '') === 'additional' ? 'selected' : '' }}>Đơn bổ sung</option>
                                <option value="rework" {{ ($reportFilters['filter_relation_type'] ?? '') === 'rework' ? 'selected' : '' }}>Đơn sửa tấm</option>
                                <option value="warranty" {{ ($reportFilters['filter_relation_type'] ?? '') === 'warranty' ? 'selected' : '' }}>Đơn bảo hành</option>
                            </select>
                        </div>

                        @if(auth()->user()->hasRole('Admin') && !empty($staffUsers) && $staffUsers->isNotEmpty())
                            <div class="md:col-span-3">
                                <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Nhân viên phụ trách</label>
                                <select name="user_id" id="modal_filter_user_id" class="form-select rounded-lg text-xs w-full">
                                    <option value="">-- Tất cả nhân viên --</option>
                                    @foreach($staffUsers as $u)
                                        <option value="{{ $u->id }}" {{ $filterUserId == $u->id ? 'selected' : '' }}>
                                            {{ $u->user_code ? '[' . $u->user_code . '] ' : '' }}{{ $u->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                    </div>
                </div>

                {{-- 3. Duyệt, Vật tư & Giá trị --}}
                <div class="space-y-3">
                    <div class="text-xs font-bold uppercase tracking-wider text-primary-700 flex items-center gap-1.5 border-b border-neutral-100 pb-1.5">
                        <iconify-icon icon="lucide:clipboard-check" class="text-sm"></iconify-icon>
                        <span>3. Duyệt, Mã đơn, Vật tư &amp; Giá trị</span>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3.5">
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Tiến trình xét duyệt</label>
                            <select name="filter_approval" class="form-select rounded-lg text-xs">
                                <option value="">-- Tất cả --</option>
                                <option value="none" {{ ($reportFilters['filter_approval'] ?? '') === 'none' ? 'selected' : '' }}>Chưa duyệt (0/2)</option>
                                <option value="accountant_only" {{ ($reportFilters['filter_approval'] ?? '') === 'accountant_only' ? 'selected' : '' }}>Kế toán đã duyệt (1/2)</option>
                                <option value="both" {{ ($reportFilters['filter_approval'] ?? '') === 'both' ? 'selected' : '' }}>Đã duyệt đủ (2/2)</option>
                                <option value="rejected" {{ ($reportFilters['filter_approval'] ?? '') === 'rejected' ? 'selected' : '' }}>Đang yêu cầu sửa</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Mã đơn hàng</label>
                            <input type="text" name="filter_order_code" value="{{ $reportFilters['filter_order_code'] ?? '' }}"
                                placeholder="VD: 26.6474, 6404..." class="form-control rounded-lg text-xs">
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Mã vật tư / Tên ván</label>
                            <input type="text" name="filter_supply_code" value="{{ $reportFilters['filter_supply_code'] ?? '' }}"
                                placeholder="VD: GV113, ML, Kính..." class="form-control rounded-lg text-xs">
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Tổng tiền từ (VNĐ)</label>
                            <input type="number" min="0" step="1000" name="filter_min_amount" value="{{ $reportFilters['filter_min_amount'] ?? '' }}"
                                placeholder="VD: 1000000" class="form-control rounded-lg text-xs">
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Tổng tiền đến (VNĐ)</label>
                            <input type="number" min="0" step="1000" name="filter_max_amount" value="{{ $reportFilters['filter_max_amount'] ?? '' }}"
                                placeholder="VD: 20000000" class="form-control rounded-lg text-xs">
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Tìm kiếm KH nhanh</label>
                            <input type="text" name="search" id="modal_filter_search" value="{{ $search }}"
                                placeholder="Tên, mã KH hoặc SĐT..." class="form-control rounded-lg text-xs">
                        </div>
                    </div>
                </div>

            </div>

            <div class="px-6 py-3.5 border-t border-neutral-200 flex items-center justify-between gap-3 bg-neutral-50 rounded-b-xl">
                <button type="button" onclick="resetRevenueFilterForm()" class="btn btn-neutral-outline text-xs px-3 py-2 rounded-lg text-neutral-600 hover:bg-neutral-100">
                    Xóa bộ lọc
                </button>
                <div class="flex items-center gap-2.5">
                    <button type="button" onclick="closeModal('revenue-filter-modal')" class="btn btn-neutral px-4 py-2 rounded-lg text-xs font-semibold">Hủy</button>
                    <button type="submit" class="btn btn-primary px-5 py-2 rounded-lg text-xs font-semibold shadow-sm flex items-center gap-1.5">
                        <iconify-icon icon="lucide:check" class="text-sm"></iconify-icon>
                        Áp Dụng
                    </button>
                </div>
            </div>
        </form>
    </x-modal>

    <script>
        function resetRevenueFilterForm() {
            const form = document.getElementById('revenue-filter-form');
            if (!form) return;
            form.querySelectorAll('input:not([type="hidden"]):not([type="radio"]), select').forEach(el => {
                if (el.tomselect) {
                    el.tomselect.clear();
                } else if (el.id !== 'modal_filter_date' && el.id !== 'modal_filter_from_date' && el.id !== 'modal_filter_to_date' && el.id !== 'modal_filter_month' && el.id !== 'modal_filter_year') {
                    el.value = '';
                }
            });
            selectFilterViewMode('day');
            const dateInput = document.getElementById('modal_filter_date');
            if (dateInput) dateInput.value = '{{ $todayDate }}';
        }

        let currentTrackingBlock = 'all';
        const hasYearlySummaryLoaded = {{ $yearlySummaryReport ? 'true' : 'false' }};
        const hasCollectionsLoaded = {{ $collectionsReport ? 'true' : 'false' }};

        function switchReportTab(tabName) {
            if (tabName === 'yearly_summary' && !hasYearlySummaryLoaded) {
                const ysBtn = document.getElementById('tab-btn-yearly_summary');
                if (ysBtn) {
                    ysBtn.style.opacity = '0.75';
                    ysBtn.innerHTML = '<iconify-icon icon="solar:spinner-linear" class="animate-spin text-base"></iconify-icon><span>Đang tải tổng hợp năm {{ $summaryYear }}...</span>';
                }
                const url = new URL(window.location.href);
                url.searchParams.set('tab', 'yearly_summary');
                if (!url.searchParams.get('summary_year')) {
                    url.searchParams.set('summary_year', '{{ $summaryYear }}');
                }
                window.location.href = url.toString();
                return;
            }

            if (tabName === 'collections' && !hasCollectionsLoaded) {
                const colBtn = document.getElementById('tab-btn-collections');
                if (colBtn) {
                    colBtn.style.opacity = '0.75';
                    colBtn.innerHTML = '<iconify-icon icon="solar:spinner-linear" class="animate-spin text-base"></iconify-icon><span>Đang tải báo cáo tiền về...</span>';
                }
                const url = new URL(window.location.href);
                url.searchParams.set('tab', 'collections');
                window.location.href = url.toString();
                return;
            }

            const trackPane = document.getElementById('tab-pane-tracking');
            const debtPane = document.getElementById('tab-pane-debt');
            const ysPane = document.getElementById('tab-pane-yearly_summary');
            const colPane = document.getElementById('tab-pane-collections');
            const trackBtn = document.getElementById('tab-btn-tracking');
            const debtBtn = document.getElementById('tab-btn-debt');
            const ysBtn = document.getElementById('tab-btn-yearly_summary');
            const colBtn = document.getElementById('tab-btn-collections');
            const hiddenTab = document.getElementById('modal_filter_tab');

            const isTrack = (tabName === 'tracking');
            const isDebt = (tabName === 'debt');
            const isYs = (tabName === 'yearly_summary');
            const isCol = (tabName === 'collections');
            if (trackPane) trackPane.classList.toggle('hidden', !isTrack);
            if (debtPane) debtPane.classList.toggle('hidden', !isDebt);
            if (ysPane) ysPane.classList.toggle('hidden', !isYs);
            if (colPane) colPane.classList.toggle('hidden', !isCol);
            if (hiddenTab) hiddenTab.value = tabName;

            const activeCls = 'inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-bold transition-all cursor-pointer bg-primary-600 text-white shadow-xs';
            const inactiveCls = 'inline-flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-bold transition-all cursor-pointer bg-white border border-neutral-200 text-neutral-700 hover:bg-neutral-50';

            if (trackBtn) trackBtn.className = isTrack ? activeCls : inactiveCls;
            if (debtBtn) debtBtn.className = isDebt ? activeCls : inactiveCls;
            if (ysBtn) ysBtn.className = isYs ? activeCls : inactiveCls;
            if (colBtn) colBtn.className = isCol ? activeCls : inactiveCls;

            try {
                const url = new URL(window.location.href);
                url.searchParams.set('tab', tabName);
                window.history.replaceState({}, '', url.toString());
            } catch (e) {}
        }

        function changeYearlySummaryYear(newYear) {
            const url = new URL(window.location.href);
            url.searchParams.set('tab', 'yearly_summary');
            url.searchParams.set('summary_year', newYear);
            window.location.href = url.toString();
        }

        function scrollToSummaryMonth(monthNum) {
            const wrap = document.getElementById('yearly-summary-scroll-wrap');
            const targetTh = document.getElementById('ys-month-col-' + monthNum);
            if (!wrap || !targetTh) return;
            const stickyOffset = 310;
            const targetLeft = Math.max(0, targetTh.offsetLeft - stickyOffset);
            wrap.scrollTo({ left: targetLeft, behavior: 'smooth' });
        }

        function selectTrackingBlock(blockKey) {
            currentTrackingBlock = blockKey || 'all';
            document.querySelectorAll('.tracking-block-btn').forEach(btn => {
                const active = btn.getAttribute('data-block-btn') === currentTrackingBlock;
                btn.className = active
                    ? 'tracking-block-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-neutral-900 text-white cursor-pointer'
                    : 'tracking-block-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-white border border-neutral-200 text-neutral-700 hover:bg-neutral-50 cursor-pointer';
            });
            applyTrackingFilters();
        }

        function filterTrackingBucket(bucketVal) {
            switchReportTab('tracking');
            const sel = document.getElementById('tracking-bucket-filter');
            if (sel) {
                sel.value = bucketVal;
            }
            applyTrackingFilters();
        }

        function applyTrackingFilters() {
            const sel = document.getElementById('tracking-bucket-filter');
            const bucketFilter = sel ? sel.value : 'all';

            document.querySelectorAll('.tracking-block').forEach(blockEl => {
                const bKey = blockEl.getAttribute('data-block');
                const blockMatches = (currentTrackingBlock === 'all' || currentTrackingBlock === bKey);
                if (!blockMatches) {
                    blockEl.classList.add('hidden');
                    return;
                }

                let visibleCount = 0;
                blockEl.querySelectorAll('.tracking-order-row').forEach(row => {
                    const rb = row.getAttribute('data-bucket') || '';
                    let match = (bucketFilter === 'all');
                    if (!match) {
                        if (bucketFilter === 'may_house') {
                            match = rb.includes('may_house');
                        } else if (bucketFilter === 'warranty') {
                            match = rb.endsWith('_warranty');
                        } else {
                            match = (rb === bucketFilter);
                        }
                    }
                    row.classList.toggle('hidden', !match);
                    if (match) visibleCount++;
                });

                // Khi đang lọc theo cột cụ thể ở chế độ xem all blocks, ẩn khối không có dòng phù hợp để gọn màn hình
                if (bucketFilter !== 'all' && visibleCount === 0) {
                    blockEl.classList.add('hidden');
                } else {
                    blockEl.classList.remove('hidden');
                }
            });
        }

        function selectFilterViewMode(mode) {
            const dayRadio = document.getElementById('filter_mode_day');
            const rangeRadio = document.getElementById('filter_mode_range');
            const monthRadio = document.getElementById('filter_mode_month');
            const dateContainer = document.getElementById('filter-date-container');
            const rangeContainer = document.getElementById('filter-range-container');
            const monthContainer = document.getElementById('filter-month-container');
            const cards = document.querySelectorAll('.filter-mode-card');

            if (dayRadio) dayRadio.checked = (mode === 'day');
            if (rangeRadio) rangeRadio.checked = (mode === 'range');
            if (monthRadio) monthRadio.checked = (mode === 'month');

            if (dateContainer) dateContainer.classList.toggle('hidden', mode !== 'day');
            if (rangeContainer) rangeContainer.classList.toggle('hidden', mode !== 'range');
            if (monthContainer) monthContainer.classList.toggle('hidden', mode !== 'month');

            cards.forEach((card, idx) => {
                const isSelected = (idx === 0 && mode === 'day') || (idx === 1 && mode === 'range') || (idx === 2 && mode === 'month');
                if (isSelected) {
                    card.classList.add('border-primary-600', 'bg-primary-50/50', 'shadow-xs');
                    card.classList.remove('border-neutral-200', 'bg-white');
                } else {
                    card.classList.remove('border-primary-600', 'bg-primary-50/50', 'shadow-xs');
                    card.classList.add('border-neutral-200', 'bg-white');
                }
            });
        }

        // Validate form bộ lọc trước khi submit
        function validateFilterForm(e) {
            const rangeRadio = document.getElementById('filter_mode_range');
            if (rangeRadio && rangeRadio.checked) {
                const fromInput = document.getElementById('modal_filter_from_date');
                const toInput = document.getElementById('modal_filter_to_date');
                if (!fromInput?.value || !toInput?.value) {
                    alert('Vui lòng chọn đầy đủ Từ ngày và Đến ngày.');
                    if (e) e.preventDefault();
                    return false;
                }
                if (fromInput.value > toInput.value) {
                    alert('Lỗi: "Từ ngày" phải nhỏ hơn hoặc bằng "Đến ngày"!');
                    if (e) e.preventDefault();
                    return false;
                }
                const fromMonth = fromInput.value.substring(0, 7);
                const toMonth = toInput.value.substring(0, 7);
                if (fromMonth !== toMonth) {
                    alert('Lỗi: Khoảng ngày xem báo cáo phải nằm trong cùng một tháng!');
                    if (e) e.preventDefault();
                    return false;
                }
            }
            return true;
        }

        // Khi người dùng đổi "Từ ngày" ở bộ lọc: Tự động đồng bộ và giới hạn "Đến ngày" trong cùng tháng
        function handleFilterFromDateChange() {
            const fromInput = document.getElementById('modal_filter_from_date');
            const toInput = document.getElementById('modal_filter_to_date');
            if (!fromInput?.value || !toInput) return;

            const parts = fromInput.value.split('-');
            const year = parseInt(parts[0]);
            const month = parseInt(parts[1]);
            const lastDay = new Date(year, month, 0).getDate();
            const monthStr = month < 10 ? '0' + month : '' + month;
            const endOfMonth = `${year}-${monthStr}-${lastDay < 10 ? '0' + lastDay : lastDay}`;
            const today = '{{ $todayDate }}';
            const maxDate = (year === parseInt(today.split('-')[0]) && month === parseInt(today.split('-')[1]))
                ? (endOfMonth > today ? today : endOfMonth)
                : endOfMonth;

            toInput.min = fromInput.value;
            toInput.max = maxDate;

            if (!toInput.value || toInput.value < fromInput.value || toInput.value.substring(0, 7) !== fromInput.value.substring(0, 7)) {
                toInput.value = maxDate >= fromInput.value ? maxDate : fromInput.value;
            }
        }

        // Khi người dùng đổi "Đến ngày" ở bộ lọc: Tự động đồng bộ và giới hạn "Từ ngày" trong cùng tháng
        function handleFilterToDateChange() {
            const fromInput = document.getElementById('modal_filter_from_date');
            const toInput = document.getElementById('modal_filter_to_date');
            if (!toInput?.value || !fromInput) return;

            const parts = toInput.value.split('-');
            const year = parseInt(parts[0]);
            const month = parseInt(parts[1]);
            const monthStr = month < 10 ? '0' + month : '' + month;
            const startOfMonth = `${year}-${monthStr}-01`;

            fromInput.min = startOfMonth;
            fromInput.max = toInput.value;

            if (!fromInput.value || fromInput.value > toInput.value || fromInput.value.substring(0, 7) !== toInput.value.substring(0, 7)) {
                fromInput.value = startOfMonth;
            }
        }
        function handleExportTypeChange(type) {
            const rangeInputs = document.getElementById('export-range-inputs');
            const monthInputs = document.getElementById('export-month-inputs');
            if (rangeInputs) {
                rangeInputs.classList.toggle('hidden', type !== 'range');
            }
            if (monthInputs) {
                monthInputs.classList.toggle('hidden', type !== 'month');
            }
        }

        // Khi người dùng đổi "Từ ngày": Tự động đồng bộ và giới hạn "Đến ngày" trong cùng tháng
        function handleFromDateChange() {
            const fromInput = document.getElementById('export_from_date');
            const toInput = document.getElementById('export_to_date');
            if (!fromInput?.value || !toInput) return;
            
            const parts = fromInput.value.split('-');
            const year = parseInt(parts[0]);
            const month = parseInt(parts[1]);
            const lastDay = new Date(year, month, 0).getDate();
            const monthStr = month < 10 ? '0' + month : '' + month;
            const endOfMonth = `${year}-${monthStr}-${lastDay < 10 ? '0' + lastDay : lastDay}`;
            const today = '{{ $todayDate }}';
            const maxDate = (year === parseInt(today.split('-')[0]) && month === parseInt(today.split('-')[1]))
                ? (endOfMonth > today ? today : endOfMonth)
                : endOfMonth;

            toInput.min = fromInput.value;
            toInput.max = maxDate;

            // Nếu "Đến ngày" đang ở tháng khác hoặc nhỏ hơn "Từ ngày" -> đồng bộ về ngày cuối tháng hoặc bằng "Từ ngày"
            if (!toInput.value || toInput.value < fromInput.value || toInput.value.substring(0, 7) !== fromInput.value.substring(0, 7)) {
                toInput.value = maxDate >= fromInput.value ? maxDate : fromInput.value;
            }
        }

        // Khi người dùng đổi "Đến ngày": Tự động đồng bộ và giới hạn "Từ ngày" trong cùng tháng
        function handleToDateChange() {
            const fromInput = document.getElementById('export_from_date');
            const toInput = document.getElementById('export_to_date');
            if (!toInput?.value || !fromInput) return;

            const parts = toInput.value.split('-');
            const year = parseInt(parts[0]);
            const month = parseInt(parts[1]);
            const monthStr = month < 10 ? '0' + month : '' + month;
            const startOfMonth = `${year}-${monthStr}-01`;

            fromInput.min = startOfMonth;
            fromInput.max = toInput.value;

            // Nếu "Từ ngày" đang ở tháng khác hoặc lớn hơn "Đến ngày" -> đặt về ngày đầu tháng
            if (!fromInput.value || fromInput.value > toInput.value || fromInput.value.substring(0, 7) !== toInput.value.substring(0, 7)) {
                fromInput.value = startOfMonth;
            }
        }

        function validateExportForm(e) {
            const exportType = document.querySelector('input[name="export_type"]:checked')?.value || 'single';
            if (exportType === 'range') {
                const fromInput = document.getElementById('export_from_date');
                const toInput = document.getElementById('export_to_date');
                if (!fromInput?.value || !toInput?.value) {
                    alert('Vui lòng chọn đầy đủ Từ ngày và Đến ngày.');
                    if (e) e.preventDefault();
                    return false;
                }
                if (fromInput.value > toInput.value) {
                    alert('Lỗi: "Từ ngày" phải nhỏ hơn hoặc bằng "Đến ngày"!');
                    if (e) e.preventDefault();
                    return false;
                }
                const fromMonth = fromInput.value.substring(0, 7);
                const toMonth = toInput.value.substring(0, 7);
                if (fromMonth !== toMonth) {
                    alert('Lỗi: Khoảng ngày xuất phải nằm trong cùng một tháng!');
                    if (e) e.preventDefault();
                    return false;
                }
            }
            closeModal('export-revenue-modal');
            return true;
        }
        document.addEventListener('DOMContentLoaded', function () {
            // Khởi tạo TomSelect cho chọn Khách hàng & NVKD trong modal bộ lọc
            if (typeof TomSelect !== 'undefined') {
                const custFilterEl = document.getElementById('modal_filter_customer_id');
                if (custFilterEl && !custFilterEl.tomselect) {
                    new TomSelect(custFilterEl, {
                        placeholder: '-- Tất cả khách hàng --',
                        allowEmptyOption: true,
                        maxOptions: 500,
                        dropdownParent: 'body',
                        plugins: ['clear_button'],
                        searchField: ['text', 'value']
                    });
                }
                const userFilterEl = document.getElementById('modal_filter_user_id');
                if (userFilterEl && !userFilterEl.tomselect) {
                    new TomSelect(userFilterEl, {
                        placeholder: '👤 Tìm theo mã hoặc tên nhân viên...',
                        allowEmptyOption: true,
                        maxOptions: null,
                        dropdownParent: 'body',
                        plugins: ['clear_button'],
                        searchField: ['text', 'value']
                    });
                }
            }

            const monthSelect = document.getElementById('target_month');
            const yearInput = document.getElementById('target_year');
            const titleSpan = document.getElementById('modal-target-title');
            const amountInput = document.getElementById('target_amount');
            const targetDayInput = document.getElementById('target_day_amount');
            const lostInput = document.getElementById('lost_months');
            const returningInput = document.getElementById('returning_months');

            // Tự động tính gợi ý mục tiêu ngày khi gõ mục tiêu tháng
            if (amountInput) {
                amountInput.addEventListener('input', function () {
                    const amt = parseFloat(amountInput.value) || 0;
                    const m = parseInt(monthSelect ? monthSelect.value : 1) || 1;
                    const y = parseInt(yearInput ? yearInput.value : 2026) || 2026;
                    const days = new Date(y, m, 0).getDate();
                    if (targetDayInput && days > 0) {
                        targetDayInput.value = Math.round(amt / days);
                    }
                });
            }

            // Tự động cập nhật tiêu đề và tải lại mục tiêu khi thay đổi tháng / năm
            function updateTargetMonthYear() {
                if (!monthSelect || !yearInput) return;
                const m = monthSelect.value;
                const y = yearInput.value;
                if (titleSpan) {
                    titleSpan.textContent = `Thiết lập Báo cáo Doanh thu Tháng ${m}/${y}`;
                }
                fetch(`{{ route('reports.revenue.get-target') }}?month=${m}&year=${y}`)
                    .then(res => res.json())
                    .then(res => {
                        if (res.success && res.data) {
                            if (amountInput) amountInput.value = res.data.target_amount;
                            if (targetDayInput) targetDayInput.value = res.data.target_day_amount;
                            if (lostInput) lostInput.value = res.data.lost_months ?? 6;
                            if (returningInput) returningInput.value = res.data.returning_months ?? 6;
                        }
                    })
                    .catch(() => { });
            }

            if (monthSelect && yearInput) {
                monthSelect.addEventListener('change', updateTargetMonthYear);
                yearInput.addEventListener('change', updateTargetMonthYear);
            }
        });

        function handleSaveTarget(e) {
            e.preventDefault();
            const btn = document.getElementById('save-target-btn');
            btn.disabled = true;
            btn.innerHTML = '<iconify-icon icon="solar:spinner-linear" class="animate-spin text-lg"></iconify-icon> Đang lưu...';

            const formData = new FormData(document.getElementById('set-target-form'));

            fetch('{{ route("reports.revenue.target") }}', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json',
                },
                body: formData
            })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        alert(data.message);
                        window.location.reload();
                    } else {
                        alert(data.message || 'Có lỗi xảy ra khi lưu thiết lập.');
                        btn.disabled = false;
                        btn.innerHTML = '<iconify-icon icon="solar:disk-bold-duotone"></iconify-icon> Lưu Thiết Lập';
                    }
                })
                .catch(err => {
                    alert('Lỗi kết nối: ' + err.message);
                    btn.disabled = false;
                    btn.innerHTML = '<iconify-icon icon="solar:disk-bold-duotone"></iconify-icon> Lưu Thiết Lập';
                });
        }
    </script>

    <style>
        .kpi-cards-grid {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 20px;
        }

        @media (max-width: 1200px) {
            .kpi-cards-grid {
                grid-template-columns: repeat(4, minmax(0, 1fr));
            }
        }

        @media (max-width: 900px) {
            .kpi-cards-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 500px) {
            .kpi-cards-grid {
                grid-template-columns: 1fr;
            }
        }

        .kpi-card {
            background-color: #ffffff !important;
            border: 1px solid #e5e7eb !important;
            min-height: 80px;
        }

        .table-excel {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            font-family: inherit;
        }

        .table-excel th,
        .table-excel td {
            border-right: 1px solid #d1d5db;
            border-bottom: 1px solid #d1d5db;
            padding: 6px 8px;
            white-space: nowrap;
        }

        .table-excel thead tr:first-child > th:last-child,
        .table-excel tbody tr > td:last-child {
            border-right: 0;
        }

        .revenue-sticky-wrap {
            overflow: auto;
            position: relative;
        }

        .revenue-sticky-wrap--main {
            max-height: calc(100vh - 125px);
        }

        .revenue-sticky-wrap--tracking {
            max-height: 60vh;
        }

        .yearly-sticky-wrap {
            overflow: auto;
            position: relative;
        }

        .table-yearly-summary th,
        .table-yearly-summary td {
            border-right: 1px solid #94a3b8;
            border-bottom: 1px solid #94a3b8;
            padding: 8px 10px;
        }

        .yearly-sticky-col {
            position: sticky;
            z-index: 15;
        }

        thead .yearly-sticky-col {
            z-index: 30;
        }

        .yearly-sticky-col-1 {
            left: 0;
            min-width: 44px;
            width: 44px;
        }

        .yearly-sticky-col-2 {
            left: 44px;
            min-width: 260px;
            width: 260px;
            box-shadow: 2px 0 5px rgba(15, 23, 42, 0.08);
        }

        .yearly-sticky-col-total {
            left: 0;
            min-width: 304px;
            box-shadow: 2px 0 5px rgba(15, 23, 42, 0.08);
        }

        .revenue-sticky-wrap .table-excel thead {
            position: -webkit-sticky;
            position: sticky;
            top: 0;
            z-index: 20;
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.08);
        }

        .table-excel thead th {
            vertical-align: middle;
            white-space: normal !important;
            line-height: 1.3 !important;
            border-right-color: #a8a29e;
            border-bottom-color: #a8a29e;
        }

        .header-khaki-row th,
        .header-khaki-sub-row th {
            background-color: #e7e5e4;
            color: #1c1917;
        }

        .header-khaki-row th.bg-stone-300,
        .header-khaki-sub-row th.bg-stone-300 {
            background-color: #d6d3d1;
        }

        .header-khaki-row th.bg-amber-100 {
            background-color: #fef3c7;
        }

        .header-khaki-row th.bg-blue-100 {
            background-color: #dbeafe;
        }

        .header-khaki-sub-row th.bg-blue-50 {
            background-color: #eff6ff;
        }

        .row-total-day td {
            background-color: #fef9c3 !important;
            border: 1px solid #fde047 !important;
            color: #713f12 !important;
            font-weight: 700;
        }

        .row-total-day td.text-total-danger {
            color: #dc2626 !important;
        }

        .row-total-day td.text-total-success {
            color: #16a34a !important;
        }

        .btn-today-back {
            background-color: #2563eb !important;
            color: #ffffff !important;
            border: 1px solid #1d4ed8 !important;
            display: inline-flex !important;
            align-items: center !important;
            gap: 6px !important;
            padding: 6px 12px !important;
            border-radius: 8px !important;
            font-size: 12px !important;
            font-weight: 600 !important;
            text-decoration: none !important;
            transition: all 0.2s ease !important;
        }

        .btn-today-back:hover {
            background-color: #1d4ed8 !important;
            color: #ffffff !important;
            box-shadow: 0 3px 10px rgba(37, 99, 235, 0.35) !important;
        }

        .btn-today-back iconify-icon {
            color: #ffffff !important;
            font-size: 15px !important;
        }

        .btn-setting-gear {
            background-color: #64748b !important;
            color: #ffffff !important;
            border: 1px solid #475569 !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            width: 32px !important;
            height: 32px !important;
            border-radius: 8px !important;
            cursor: pointer !important;
            transition: all 0.2s ease !important;
        }

        .btn-setting-gear:hover {
            background-color: #475569 !important;
            color: #ffffff !important;
            border-color: #334155 !important;
            box-shadow: 0 2px 8px rgba(100, 116, 139, 0.3) !important;
        }

    </style>

@endsection