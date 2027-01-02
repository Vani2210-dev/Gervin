@php
    $cfg = $stepConfig ?? [];
    $stats = $summaryStats ?? [
        'total_orders' => 0,
        'total_plates' => 0,
        'scanned_plates' => 0,
        'unscanned_plates' => 0,
        'completed_orders' => 0,
        'today_plates' => 0,
        'issue_plates' => 0,
    ];
    $summaryTitle = $cfg['title'] ?? ($historyTitle ?? 'Tổng hợp đơn hàng');
    $actionRoute = $cfg['page_route'] ?? ($route ?? url()->current());
    $stepSlug = $cfg['step'] ?? 'cnc';
    $completeRoute = $cfg['complete_route'] ?? '';
    $activeStatus = $scanStatus ?? request('scan_status', 'all');
    $ordersList = $orderSummaries ?? collect();
    $emptyMessage = $emptyText ?? 'Chưa có đơn hàng nào phù hợp bộ lọc.';
    $searchVal = $search ?? '';

    $hasDateFilter = request()->filled('start_date')
        || request()->filled('end_date')
        || request()->filled('from_date')
        || request()->filled('to_date')
        || (request()->filled('date_preset') && request('date_preset') !== 'all');
    $isFiltered = $searchVal !== '' || $hasDateFilter || $activeStatus !== 'all';
    $pendingQrReportsCount = \Illuminate\Support\Facades\Schema::hasTable('qr_damage_reports')
        ? \App\Models\QrDamageReport::where('status', 'pending')->count()
        : 0;

    $buildStatusUrl = function (string $statusValue) use ($actionRoute) {
        $params = array_merge(request()->except(['page', 'scan_status']), ['scan_status' => $statusValue]);
        return $actionRoute . '?' . http_build_query($params);
    };
@endphp

<style>
    #orderSummaryTable th,
    #orderSummaryTable td {
        text-align: left !important;
    }
    #orderSummaryTable th.text-center,
    #orderSummaryTable td.text-center {
        text-align: center !important;
    }
    #orderSummaryTable th:last-child,
    #orderSummaryTable td:last-child {
        position: static !important;
        text-align: right !important;
    }
    #orderSummaryTable td:last-child::before {
        display: none !important;
    }
    #stepDateFilterWrap button {
        white-space: nowrap !important;
    }
</style>

{{-- Toolbar trên cùng (Tìm kiếm, Bộ lọc ngày và nút Quét đơn - giống /processes/packing) --}}
<div class="mb-4 sm:mb-5 flex w-full flex-col xl:flex-row items-stretch xl:items-center justify-between gap-2.5 sm:gap-4">
    <div class="flex flex-col sm:flex-row sm:flex-wrap sm:items-center gap-2 sm:gap-3 w-full xl:w-auto">
        <form method="GET" action="{{ $actionRoute }}" class="flex items-center gap-1.5 sm:gap-2 w-full sm:w-auto">
            @foreach(request()->except(['search', 'page']) as $k => $v)
                @if(!is_array($v) && $v !== null && $v !== '')
                    <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                @endif
            @endforeach
            <div class="relative flex-1 sm:flex-initial min-w-0">
                <iconify-icon icon="lucide:search" class="absolute left-3 top-1/2 -translate-y-1/2 text-neutral-400 text-sm pointer-events-none"></iconify-icon>
                <input type="text" name="search" id="orderSummarySearch" value="{{ $searchVal }}"
                    class="form-control border-neutral-200 dark:border-neutral-700 rounded-xl pl-8 pr-3 py-2 text-xs w-full sm:w-64 bg-white dark:bg-neutral-800"
                    placeholder="Tìm mã đơn, khách hàng, mã tấm...">
            </div>
            <button type="submit" class="btn bg-primary-600 hover:bg-primary-700 text-white text-xs px-3 sm:px-3.5 py-2 rounded-xl font-semibold shrink-0 whitespace-nowrap">
                <span class="sm:hidden">Tìm</span>
                <span class="hidden sm:inline">Tìm kiếm</span>
            </button>
            <button type="button"
                onclick="document.getElementById('stepDateFilterWrap').classList.toggle('hidden')"
                class="sm:hidden btn {{ $hasDateFilter ? 'bg-primary-50 text-primary-700 border-primary-300' : 'bg-white text-neutral-700 border-neutral-200' }} border text-xs px-2.5 py-2 rounded-xl flex items-center gap-1 font-semibold shrink-0 whitespace-nowrap"
                title="Lọc theo ngày">
                <iconify-icon icon="lucide:calendar" class="text-sm"></iconify-icon>
                @if($hasDateFilter)
                    <span class="w-1.5 h-1.5 rounded-full bg-primary-600"></span>
                @endif
            </button>
            @if($isFiltered)
                <a href="{{ $actionRoute }}" class="btn bg-danger-50 hover:bg-danger-100 text-danger-600 text-xs px-2.5 sm:px-3 py-2 rounded-xl flex items-center gap-1 font-semibold shrink-0 whitespace-nowrap" title="Xóa lọc">
                    <iconify-icon icon="lucide:x" class="text-sm"></iconify-icon>
                    <span class="hidden sm:inline">Xóa lọc</span>
                </a>
            @endif
        </form>

        <div id="stepDateFilterWrap" class="{{ $hasDateFilter ? 'block' : 'hidden' }} sm:block w-full sm:w-auto overflow-x-auto">
            <x-date-filter :action="$actionRoute" />
        </div>
    </div>

    <div class="flex items-center justify-end gap-2 shrink-0 flex-wrap">
        <button type="button"
            onclick='openProcessTvMode({ tableSelector: "#orderSummaryTable", title: @json($summaryTitle), subtitle: "Thứ tự ưu tiên theo bảng Sắp xếp đơn hàng", hideActionCol: true })'
            class="btn bg-slate-900 hover:bg-slate-800 text-white w-full sm:w-auto px-3.5 py-2.5 rounded-xl sm:rounded-lg flex items-center justify-center gap-1.5 font-semibold text-sm shadow-sm transition-colors whitespace-nowrap"
            title="Mở bảng toàn màn hình TV chữ to">
            <iconify-icon icon="lucide:tv-2" class="text-lg"></iconify-icon>
            <span>Màn hình TV</span>
        </button>
        @if($stepSlug === 'plate-export')
            <button type="button" onclick="openDailyInventoryModal()"
                class="btn w-full sm:w-auto px-4 py-2.5 rounded-xl sm:rounded-lg flex items-center justify-center gap-2 font-semibold text-sm shadow-sm transition-colors whitespace-nowrap"
                style="background-color: #4f46e5; color: #ffffff; border: none;"
                title="Tổng hợp số tấm đã quét theo ngày để lập Phiếu xuất kho hoặc Phiếu nhập kho cuối ngày">
                <iconify-icon icon="lucide:package-plus" class="text-lg"></iconify-icon>
                <span>Xuất / Nhập kho cuối ngày</span>
            </button>
        @endif
        <button type="button" data-step="{{ $stepSlug }}" onclick="openQrDamageReportModal({ step: this.dataset.step })"
            class="btn bg-rose-600 hover:bg-rose-700 text-white w-full sm:w-auto px-3.5 py-2.5 rounded-xl sm:rounded-lg flex items-center justify-center gap-1.5 font-semibold text-sm shadow-sm transition-colors whitespace-nowrap"
            title="Chụp ảnh &amp; báo cáo mã QR bị rách, mờ hoặc mất tem">
            <iconify-icon icon="lucide:camera" class="text-lg"></iconify-icon>
            <span>Báo QR rách</span>
            <span data-role="qr-damage-pending-badge"
                class="{{ $pendingQrReportsCount > 0 ? '' : 'hidden' }} px-1.5 py-0.5 rounded-full bg-white text-rose-700 text-[10px] font-extrabold leading-none">
                {{ $pendingQrReportsCount }}
            </span>
        </button>
        <button type="button" onclick="openStepScanOrderModal()"
            class="btn bg-emerald-600 hover:bg-emerald-700 text-white w-full sm:w-auto px-4 sm:px-5 py-2.5 rounded-xl sm:rounded-lg flex items-center justify-center gap-2 font-semibold text-sm shadow-sm transition-colors whitespace-nowrap">
            <iconify-icon icon="lucide:qr-code" class="text-lg sm:text-xl"></iconify-icon>
            <span>Quét đơn</span>
        </button>
    </div>
</div>

{{-- Bảng tổng hợp các đơn hàng --}}
<div class="card bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-700 rounded-xl shadow-sm overflow-hidden">
    <div class="card-header border-b border-neutral-200 dark:border-neutral-800 bg-white dark:bg-neutral-900/50 py-3 px-3.5 sm:py-3.5 sm:px-6 flex flex-col gap-2.5">
        <div class="flex items-center justify-between gap-2">
            <div class="flex items-center flex-wrap gap-2 min-w-0">
                <h5 class="text-sm sm:text-base font-bold text-neutral-800 dark:text-neutral-100 mb-0 truncate">
                    {{ $summaryTitle }}
                </h5>
                <div class="hidden sm:flex items-center flex-wrap gap-1.5 text-[11px] font-semibold">
                    <span class="px-2 py-0.5 rounded-full bg-neutral-100 dark:bg-neutral-800 text-neutral-700 dark:text-neutral-200">
                        Đơn: <strong id="summaryStatOrders">{{ number_format($stats['total_orders']) }}</strong>
                    </span>
                    <span class="px-2 py-0.5 rounded-full bg-neutral-100 dark:bg-neutral-800 text-neutral-700 dark:text-neutral-200">
                        Tổng tấm: <strong id="summaryStatTotalPlates">{{ number_format($stats['total_plates']) }}</strong>
                    </span>
                    <span class="px-2 py-0.5 rounded-full bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200/70">
                        Đã quét: <strong id="summaryStatScannedPlates">{{ number_format($stats['scanned_plates']) }}</strong>
                    </span>
                    <span class="px-2 py-0.5 rounded-full bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200/70">
                        Chưa quét: <strong id="summaryStatUnscannedPlates">{{ number_format($stats['unscanned_plates']) }}</strong>
                    </span>
                    <span class="px-2 py-0.5 rounded-full bg-blue-50 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300 border border-blue-200/70">
                        Hôm nay: <strong id="summaryStatTodayPlates">{{ number_format($stats['today_plates'] ?? 0) }}</strong> mã QR
                    </span>
                    @if(($stats['issue_plates'] ?? 0) > 0)
                        <span class="px-2 py-0.5 rounded-full bg-danger-50 dark:bg-danger-950/40 text-danger-700 dark:text-danger-300 border border-danger-200/70">
                            Quay lại/Lỗi: <strong id="summaryStatIssuePlates">{{ number_format($stats['issue_plates']) }}</strong>
                        </span>
                    @endif
                </div>
            </div>

            <form method="GET" action="{{ $actionRoute }}" id="perPageForm" class="inline-flex items-center gap-1.5 shrink-0">
                @foreach(request()->except(['per_page', 'page']) as $k => $v)
                    @if(!is_array($v) && $v !== null && $v !== '')
                        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                    @endif
                @endforeach
                <span class="hidden sm:inline text-xs text-neutral-500">Hiển thị</span>
                <select name="per_page" class="form-select form-select-sm w-auto border border-neutral-200 dark:border-neutral-700 rounded-lg py-1 px-2 text-xs bg-transparent dark:text-neutral-300"
                    onchange="this.form.submit()">
                    @foreach([15, 25, 50, 100] as $option)
                        <option value="{{ $option }}" {{ ($perPage ?? 15) == $option ? 'selected' : '' }}>{{ $option }}</option>
                    @endforeach
                </select>
            </form>
        </div>

        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            {{-- Mobile concise summary strip --}}
            <div class="sm:hidden flex items-center flex-wrap gap-2 text-[11px] font-semibold text-neutral-600">
                <span>{{ number_format($stats['total_orders']) }} đơn</span>
                <span>·</span>
                <span class="text-emerald-600">Đã quét: <strong id="summaryStatScannedMobile">{{ number_format($stats['scanned_plates']) }}</strong></span>
                <span>·</span>
                <span class="text-amber-600">Chưa: <strong id="summaryStatUnscannedMobile">{{ number_format($stats['unscanned_plates']) }}</strong></span>
                <span>·</span>
                <span class="text-blue-600">Hôm nay: <strong id="summaryStatTodayMobile">{{ number_format($stats['today_plates'] ?? 0) }}</strong> QR</span>
            </div>

            {{-- Status Filter Tabs --}}
            <div class="grid grid-cols-3 sm:inline-flex items-center bg-neutral-100 dark:bg-neutral-800 rounded-xl p-0.5 text-xs font-semibold gap-0.5">
                <a href="{{ $buildStatusUrl('all') }}"
                    class="px-2.5 py-1.5 sm:py-1 rounded-lg text-center whitespace-nowrap transition-colors {{ $activeStatus === 'all' ? 'bg-white dark:bg-neutral-900 text-primary-600 shadow-2xs' : 'text-neutral-500 hover:text-neutral-800 dark:hover:text-neutral-200' }}">
                    Tất cả
                </a>
                <a href="{{ $buildStatusUrl('pending') }}"
                    class="px-2.5 py-1.5 sm:py-1 rounded-lg text-center whitespace-nowrap transition-colors {{ $activeStatus === 'pending' ? 'bg-white dark:bg-neutral-900 text-amber-600 shadow-2xs' : 'text-neutral-500 hover:text-neutral-800 dark:hover:text-neutral-200' }}">
                    Chưa xong
                </a>
                <a href="{{ $buildStatusUrl('completed') }}"
                    class="px-2.5 py-1.5 sm:py-1 rounded-lg text-center whitespace-nowrap transition-colors {{ $activeStatus === 'completed' ? 'bg-white dark:bg-neutral-900 text-emerald-600 shadow-2xs' : 'text-neutral-500 hover:text-neutral-800 dark:hover:text-neutral-200' }}">
                    Đủ đơn
                </a>
            </div>
        </div>
    </div>

    <div class="card-body p-3 sm:p-5">
        {{-- Mobile Card List --}}
        <div class="md:hidden space-y-2.5" id="orderSummaryMobileList">
            @forelse($ordersList as $order)
                @php
                    $isPrioritized = !($order->is_plan_completed ?? $order->is_completed) && ((int) ($order->production_priority ?? 0) > 0);
                @endphp
                <div onclick="openStepOrderPlatesModal({{ $order->order_id }})"
                    data-order-id="{{ $order->order_id }}"
                    class="border {{ $order->is_completed ? 'border-emerald-200 bg-emerald-50/20' : ($isPrioritized ? 'border-amber-300 bg-amber-50/40' : 'border-neutral-200 bg-white') }} dark:border-neutral-700 dark:bg-neutral-900 rounded-xl p-3 space-y-2 cursor-pointer active:bg-neutral-50 transition-colors">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                @if(!empty($order->plan_position))
                                    <span class="px-1.5 py-0.5 rounded font-mono text-[10px] font-bold {{ $isPrioritized ? 'bg-amber-500 text-white' : 'bg-neutral-100 text-neutral-700' }}">#{{ $order->plan_position }}</span>
                                @endif
                                <a href="{{ route('orders.show', $order->order_id) }}" onclick="event.stopPropagation()"
                                    class="font-bold text-sm text-primary-600 hover:underline">{{ $order->order_code }}</a>
                                @if($isPrioritized)
                                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-300">Ưu tiên</span>
                                @endif
                                @if($order->is_completed)
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-700 border border-emerald-200">Đủ đơn</span>
                                @elseif($order->scanned_count > 0)
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-700 border border-amber-200">Đang quét</span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-neutral-100 text-neutral-600 border border-neutral-200">Chờ quét</span>
                                @endif
                            </div>
                            <div class="text-xs font-medium text-neutral-700 dark:text-neutral-300 mt-0.5 truncate">{{ $order->customer_name }}</div>
                            <div class="text-[11px] mt-0.5 {{ !empty($order->is_overdue) ? 'text-danger-600 font-bold' : (!empty($order->is_urgent) ? 'text-amber-600 font-semibold' : 'text-neutral-500') }}">
                                Hạn: {{ $order->formatted_deadline ?: '—' }}
                            </div>
                        </div>
                        <span class="text-xs font-bold text-neutral-500 shrink-0">{{ $order->progress_pct }}%</span>
                    </div>

                    <div class="grid grid-cols-3 gap-1.5 text-center text-xs">
                        <div class="rounded-lg bg-neutral-50 dark:bg-neutral-800 border border-neutral-200/80 dark:border-neutral-700 py-1 px-2">
                            <div class="text-[10px] text-neutral-400">Tổng</div>
                            <div class="font-bold text-neutral-800 dark:text-neutral-100" data-role="total">{{ $order->total_count }}</div>
                        </div>
                        <div class="rounded-lg bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200/80 dark:border-emerald-800 py-1 px-2">
                            <div class="text-[10px] text-emerald-600 dark:text-emerald-400">Đã quét</div>
                            <div class="font-bold text-emerald-700 dark:text-emerald-300" data-role="scanned">{{ $order->scanned_count }}</div>
                        </div>
                        <div class="rounded-lg {{ $order->unscanned_count > 0 ? 'bg-amber-50 border-amber-200/80 dark:bg-amber-950/30 dark:border-amber-800' : 'bg-neutral-50 border-neutral-200/80 dark:bg-neutral-800 dark:border-neutral-700' }} border py-1 px-2">
                            <div class="text-[10px] {{ $order->unscanned_count > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-neutral-400' }}">Chưa quét</div>
                            <div class="font-bold {{ $order->unscanned_count > 0 ? 'text-amber-700 dark:text-amber-300' : 'text-neutral-500' }}" data-role="unscanned">{{ $order->unscanned_count }}</div>
                        </div>
                    </div>

                    <div class="w-full h-1.5 rounded-full bg-neutral-200 dark:bg-neutral-700 overflow-hidden">
                        <div class="h-full {{ $order->is_completed ? 'bg-emerald-500' : 'bg-primary-500' }}" data-role="bar" style="width: {{ $order->progress_pct }}%"></div>
                    </div>

                    <div class="flex items-center justify-between text-[11px] text-neutral-500 pt-0.5">
                        <span data-role="meta">{{ $order->formatted_last_time ? ($order->last_operator . ' · ' . $order->formatted_last_time) : 'Chưa quét tấm nào' }}</span>
                        <span class="font-semibold text-primary-600 flex items-center gap-0.5">
                            Xem tấm <iconify-icon icon="lucide:chevron-right"></iconify-icon>
                        </span>
                    </div>
                </div>
            @empty
                <div id="noOrderSummaryMobile" class="py-8 text-center text-xs text-neutral-400 dark:text-neutral-500">
                    {{ $emptyMessage }}
                </div>
            @endforelse
        </div>

        {{-- Desktop Table --}}
        <div class="hidden md:block table-responsive overflow-x-auto">
            <table class="table w-full text-left border-collapse text-xs" id="orderSummaryTable">
                <thead>
                    <tr class="border-b border-neutral-200 dark:border-neutral-800 bg-neutral-50 dark:bg-neutral-900/50 whitespace-nowrap text-[11px] text-neutral-500 uppercase">
                        <th class="py-2.5 px-4 font-bold">Mã đơn hàng</th>
                        <th class="py-2.5 px-4 font-bold">Khách hàng</th>
                        <th class="py-2.5 px-4 font-bold text-center">Hạn giao</th>
                        <th class="py-2.5 px-4 font-bold text-center">Tổng tấm</th>
                        <th class="py-2.5 px-4 font-bold text-center">Đã quét</th>
                        <th class="py-2.5 px-4 font-bold text-center">Chưa quét</th>
                        <th class="py-2.5 px-4 font-bold">Tiến độ & Cập nhật</th>
                        <th class="py-2.5 px-4 font-bold text-right">Thao tác</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-100 dark:divide-neutral-800" id="orderSummaryTableBody">
                    @forelse($ordersList as $order)
                        @php
                            $isPrioritized = !($order->is_plan_completed ?? $order->is_completed) && ((int) ($order->production_priority ?? 0) > 0);
                        @endphp
                        <tr class="transition-colors cursor-pointer {{ $order->is_completed ? 'bg-neutral-50/60 opacity-80 hover:opacity-100' : ($isPrioritized ? 'bg-amber-50/50 hover:bg-amber-50' : 'hover:bg-neutral-50/70 dark:hover:bg-neutral-800/30') }}"
                            @if($isPrioritized) style="box-shadow: inset 4px 0 0 #f59e0b;" @endif
                            data-order-id="{{ $order->order_id }}"
                            onclick="openStepOrderPlatesModal({{ $order->order_id }})">
                            <td class="py-3 px-4 font-mono">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    @if(!empty($order->plan_position))
                                        <span class="inline-flex items-center justify-center min-w-[26px] px-1.5 py-0.5 rounded text-[11px] font-bold {{ $isPrioritized ? 'bg-amber-500 text-white' : 'bg-neutral-100 text-neutral-700' }}">
                                            #{{ $order->plan_position }}
                                        </span>
                                    @endif
                                    <a href="{{ route('orders.show', $order->order_id) }}" onclick="event.stopPropagation()"
                                        class="inline-block bg-primary-50 dark:bg-primary-950/40 text-primary-700 dark:text-primary-300 border border-primary-200 dark:border-primary-800 px-2.5 py-0.5 rounded font-bold text-xs hover:underline">
                                        {{ $order->order_code }}
                                    </a>
                                    @if($isPrioritized)
                                        <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-300 font-sans">Ưu tiên</span>
                                    @endif
                                </div>
                            </td>

                            <td class="py-3 px-4">
                                <span class="font-semibold text-neutral-900 dark:text-neutral-100">{{ $order->customer_name }}</span>
                            </td>

                            <td class="py-3 px-4 text-center whitespace-nowrap" data-role="deadline">
                                @if(!empty($order->formatted_deadline))
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold {{ !empty($order->is_overdue) ? 'bg-danger-50 text-danger-700 border border-danger-200 font-bold' : (!empty($order->is_urgent) ? 'bg-amber-50 text-amber-700 border border-amber-200 font-bold' : 'bg-neutral-100 text-neutral-700 border border-neutral-200') }}">
                                        {{ $order->formatted_deadline }}
                                    </span>
                                @else
                                    <span class="text-neutral-400">—</span>
                                @endif
                            </td>

                            <td class="py-3 px-4 text-center">
                                <span class="inline-flex items-center justify-center min-w-[2.25rem] px-2 py-0.5 rounded-full font-bold bg-neutral-100 dark:bg-neutral-800 text-neutral-700 dark:text-neutral-200" data-role="total">
                                    {{ $order->total_count }}
                                </span>
                            </td>

                            <td class="py-3 px-4 text-center">
                                <span class="inline-flex items-center justify-center min-w-[2.25rem] px-2.5 py-0.5 rounded-full font-bold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200" data-role="scanned">
                                    {{ $order->scanned_count }}
                                </span>
                            </td>

                            <td class="py-3 px-4 text-center">
                                @if($order->unscanned_count > 0)
                                    <span class="inline-flex items-center justify-center min-w-[2.25rem] px-2.5 py-0.5 rounded-full font-bold bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200" data-role="unscanned">
                                        {{ $order->unscanned_count }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center justify-center min-w-[2.25rem] px-2.5 py-0.5 rounded-full font-bold bg-neutral-100 dark:bg-neutral-800 text-neutral-400" data-role="unscanned">
                                        0
                                    </span>
                                @endif
                            </td>

                            <td class="py-3 px-4 min-w-[180px]">
                                <div class="flex items-center gap-2">
                                    <div class="flex-1 h-2 rounded-full bg-neutral-200 dark:bg-neutral-700 overflow-hidden">
                                        <div class="h-full {{ $order->is_completed ? 'bg-emerald-500' : 'bg-primary-500' }} transition-all duration-300" data-role="bar" style="width: {{ $order->progress_pct }}%"></div>
                                    </div>
                                    <span class="text-[11px] font-bold {{ $order->is_completed ? 'text-emerald-600' : 'text-neutral-600 dark:text-neutral-300' }} w-9 text-right" data-role="pct">{{ $order->progress_pct }}%</span>
                                </div>
                                <div class="text-[11px] text-neutral-400 mt-1 flex items-center gap-2 flex-wrap" data-role="meta">
                                    <span>{{ $order->formatted_last_time ? ($order->last_operator . ' · ' . $order->formatted_last_time) : 'Chưa quét tấm nào' }}</span>
                                    @if(($order->issue_count ?? 0) > 0)
                                        <span class="px-1.5 py-0.2 rounded bg-danger-50 text-danger-700 border border-danger-200 font-semibold">{{ $order->issue_count }} lỗi/quay lại</span>
                                    @endif
                                </div>
                            </td>

                            <td class="py-3 px-4 text-right" onclick="event.stopPropagation()">
                                <button type="button" onclick="openStepOrderPlatesModal({{ $order->order_id }})"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-primary-50 hover:bg-primary-600 text-primary-700 hover:text-white border border-primary-200 font-semibold transition-colors">
                                    <iconify-icon icon="lucide:list-checks" class="text-sm"></iconify-icon>
                                    <span>Chi tiết</span>
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr id="noOrderSummaryRow">
                            <td colspan="8" class="py-8 text-center text-neutral-400 dark:text-neutral-500">
                                {{ $emptyMessage }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if(method_exists($ordersList, 'hasPages') && $ordersList->hasPages())
            <div class="pt-4 mt-4 border-t border-neutral-100 dark:border-neutral-800">
                {{ $ordersList->links() }}
            </div>
        @endif
    </div>
</div>

@include('processes.partials.tv_fullscreen_overlay')

{{-- Order Plates Detail Modal --}}
<div id="stepOrderPlatesModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm hidden flex items-center justify-center p-0 sm:p-4" style="z-index: 9999999 !important;">
    <div class="bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-none sm:rounded-2xl w-full max-w-2xl overflow-hidden shadow-2xl flex flex-col h-[100dvh] sm:h-auto sm:max-h-[90vh]">
        <div class="px-4 py-3 sm:px-6 sm:py-4 border-b border-neutral-200 dark:border-neutral-800 flex items-center justify-between gap-2 shrink-0">
            <div class="min-w-0">
                <h5 class="text-sm sm:text-base font-bold text-neutral-900 dark:text-neutral-100 mb-0" id="orderPlatesModalTitle">Chi tiết tấm theo đơn</h5>
                <p class="text-xs text-neutral-500 dark:text-neutral-400 mb-0 truncate" id="orderPlatesModalSub">Đang tải dữ liệu...</p>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <button type="button" onclick="openStepScanFromDetailModal()"
                    class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold flex items-center gap-1.5">
                    <iconify-icon icon="lucide:qr-code"></iconify-icon>
                    <span>Quét đơn</span>
                </button>
                <button type="button" onclick="closeStepOrderPlatesModal()" class="text-neutral-400 hover:text-neutral-700 dark:hover:text-neutral-200 text-2xl leading-none p-1">
                    <iconify-icon icon="lucide:x"></iconify-icon>
                </button>
            </div>
        </div>

        <div class="px-4 py-3 sm:px-6 border-b border-neutral-100 dark:border-neutral-800 bg-neutral-50/70 dark:bg-neutral-900/50 flex items-center justify-between flex-wrap gap-2 shrink-0">
            <div class="flex items-center gap-1.5 text-xs font-semibold" id="orderPlatesFilterTabs">
                <button type="button" data-filter="unscanned" onclick="setOrderPlatesModalFilter('unscanned')"
                    class="px-2.5 py-1 rounded-lg border transition-colors">Chưa quét (<span id="modalCountUnscanned">0</span>)</button>
                <button type="button" data-filter="scanned" onclick="setOrderPlatesModalFilter('scanned')"
                    class="px-2.5 py-1 rounded-lg border transition-colors">Đã quét (<span id="modalCountScanned">0</span>)</button>
                <button type="button" data-filter="all" onclick="setOrderPlatesModalFilter('all')"
                    class="px-2.5 py-1 rounded-lg border transition-colors">Tất cả (<span id="modalCountTotal">0</span>)</button>
            </div>
            <div class="text-xs font-bold text-neutral-600 dark:text-neutral-300" id="orderPlatesModalProgressText">0%</div>
        </div>

        <div class="p-3 sm:p-5 flex-1 min-h-0 overflow-y-auto space-y-2" id="orderPlatesModalBody">
            <div class="py-8 text-center text-xs text-neutral-400">Đang tải danh sách tấm...</div>
        </div>
    </div>
</div>

<div id="toastContainer" class="fixed top-4 left-4 right-4 sm:left-auto sm:right-5 sm:top-auto sm:bottom-5 z-50 flex flex-col gap-2 pointer-events-none"></div>

<script>
    (function () {
        const STEP_SLUG = @json($stepSlug);
        const COMPLETE_URL = @json($completeRoute);
        const CSRF_TOKEN = @json(csrf_token());

        let currentDetailOrderId = null;
        let currentDetailPayload = null;
        let currentDetailFilter = 'unscanned';

        function escHtml(v) {
            return String(v ?? '').replace(/[&<>"']/g, (s) => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
            }[s]));
        }

        function updateOrderPlatesTabsStyle() {
            document.querySelectorAll('#orderPlatesFilterTabs button[data-filter]').forEach((btn) => {
                const active = btn.getAttribute('data-filter') === currentDetailFilter;
                btn.className = 'px-2.5 py-1 rounded-lg border text-xs font-semibold transition-colors ' + (
                    active
                        ? 'bg-primary-600 text-white border-primary-600 shadow-2xs'
                        : 'bg-white dark:bg-neutral-800 text-neutral-600 dark:text-neutral-300 border-neutral-200 dark:border-neutral-700 hover:bg-neutral-100'
                );
            });
        }

        window.setOrderPlatesModalFilter = function (filter) {
            currentDetailFilter = filter;
            updateOrderPlatesTabsStyle();
            renderOrderPlatesList();
        };

        window.openStepScanFromDetailModal = function () {
            window.closeStepOrderPlatesModal();
            if (typeof window.openStepScanOrderModal === 'function') {
                window.openStepScanOrderModal();
            }
        };

        function renderOrderPlatesList() {
            const body = document.getElementById('orderPlatesModalBody');
            if (!body || !currentDetailPayload) return;

            const order = currentDetailPayload.order || {};
            const allPlates = currentDetailPayload.plates || [];
            document.getElementById('modalCountUnscanned').textContent = order.unscanned_count ?? 0;
            document.getElementById('modalCountScanned').textContent = order.scanned_count ?? 0;
            document.getElementById('modalCountTotal').textContent = order.total_count ?? 0;
            document.getElementById('orderPlatesModalProgressText').textContent = `Tiến độ: ${order.scanned_count ?? 0}/${order.total_count ?? 0} (${order.progress_pct ?? 0}%)`;

            let filtered = allPlates;
            if (currentDetailFilter === 'unscanned') {
                filtered = allPlates.filter((p) => !p.is_scanned);
            } else if (currentDetailFilter === 'scanned') {
                filtered = allPlates.filter((p) => p.is_scanned);
            }

            if (filtered.length === 0) {
                const msg = currentDetailFilter === 'unscanned'
                    ? 'Đơn này đã quét đủ tất cả các tấm ở công đoạn này.'
                    : 'Không có tấm nào trong mục này.';
                body.innerHTML = `<div class="py-8 text-center text-xs text-neutral-400 border border-dashed border-neutral-200 dark:border-neutral-700 rounded-xl">${msg}</div>`;
                return;
            }

            body.innerHTML = filtered.map((plate) => {
                let badge = `<span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200">Chưa quét</span>`;
                if (plate.is_scanned) {
                    badge = `<span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">Đã quét</span>`;
                } else if (plate.is_issue) {
                    badge = `<span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-danger-50 text-danger-700 border border-danger-200">${escHtml(plate.action || 'Quay lại / Lỗi')}</span>`;
                }

                return `
                    <div class="p-3 rounded-xl border ${plate.is_scanned ? 'border-emerald-200/70 bg-emerald-50/20 dark:border-emerald-800/50' : 'border-neutral-200 bg-white dark:border-neutral-700 dark:bg-neutral-800/40'} flex flex-wrap items-center justify-between gap-2 text-xs">
                        <div class="min-w-0 flex-1 space-y-0.5">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span class="font-mono font-bold text-neutral-900 dark:text-neutral-100">${escHtml(plate.product_code)}</span>
                                ${badge}
                                ${plate.dimensions && plate.dimensions !== '—' ? `<span class="text-[11px] text-neutral-500 font-mono">${escHtml(plate.dimensions)}</span>` : ''}
                            </div>
                            <div class="text-neutral-600 dark:text-neutral-300 font-medium truncate">${escHtml(plate.product_name)}</div>
                            ${(plate.time || plate.notes) ? `
                                <div class="text-[11px] text-neutral-400 truncate">
                                    ${plate.time ? `${escHtml(plate.operator || 'Hệ thống')} · ${escHtml(plate.time)}` : ''}
                                    ${plate.notes ? ` · ${escHtml(plate.notes)}` : ''}
                                </div>
                            ` : ''}
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <button type="button"
                                data-step="${escHtml(STEP_SLUG)}"
                                data-order-id="${Number(order.id || currentDetailOrderId || 0)}"
                                data-order-code="${escHtml(order.order_code || '')}"
                                data-product-code="${escHtml(plate.product_code || '')}"
                                onclick="openQrDamageReportModal({ step: this.dataset.step, orderId: this.dataset.orderId, orderCode: this.dataset.orderCode, productCode: this.dataset.productCode })"
                                class="px-2 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-semibold text-[11px] flex items-center gap-1 transition-colors"
                                title="Báo cáo mã QR tấm này bị rách / mờ">
                                <iconify-icon icon="lucide:camera"></iconify-icon>
                                <span>QR rách</span>
                            </button>
                            ${!plate.is_scanned && COMPLETE_URL ? `
                                <button type="button" onclick="quickCompletePlateFromOrderModal('${escHtml(plate.product_code)}', this)"
                                    class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-xs flex items-center gap-1 transition-colors">
                                    <iconify-icon icon="lucide:check"></iconify-icon>
                                    <span>Quét xong</span>
                                </button>
                            ` : ''}
                        </div>
                    </div>
                `;
            }).join('');
        }

        window.openStepOrderPlatesModal = async function (orderId) {
            const modal = document.getElementById('stepOrderPlatesModal');
            const body = document.getElementById('orderPlatesModalBody');
            if (!modal || !body) return;

            currentDetailOrderId = orderId;
            modal.classList.remove('hidden');
            document.getElementById('orderPlatesModalTitle').textContent = 'Đang tải đơn hàng...';
            document.getElementById('orderPlatesModalSub').textContent = '';
            body.innerHTML = `<div class="py-10 text-center text-xs text-neutral-400">Đang tải danh sách tấm...</div>`;

            try {
                const resp = await fetch(`/processes/${STEP_SLUG}/orders/${orderId}/plates`, {
                    headers: { 'Accept': 'application/json' },
                });
                const json = await resp.json();
                if (!resp.ok || !json.success) {
                    throw new Error(json.message || 'Không thể tải danh sách tấm.');
                }

                currentDetailPayload = json;
                document.getElementById('orderPlatesModalTitle').textContent = `Đơn ${json.order.order_code}`;
                document.getElementById('orderPlatesModalSub').textContent = json.order.customer_name || '—';

                currentDetailFilter = (json.order.unscanned_count > 0) ? 'unscanned' : 'all';
                updateOrderPlatesTabsStyle();
                renderOrderPlatesList();
            } catch (err) {
                body.innerHTML = `<div class="py-8 text-center text-xs text-danger-600">${escHtml(err.message || 'Lỗi tải dữ liệu.')}</div>`;
            }
        };

        window.closeStepOrderPlatesModal = function () {
            const modal = document.getElementById('stepOrderPlatesModal');
            if (modal) modal.classList.add('hidden');
        };

        window.quickCompletePlateFromOrderModal = async function (productCode, btn) {
            if (!COMPLETE_URL || !productCode) return;
            const orig = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = `<iconify-icon icon="lucide:loader-2" class="animate-spin"></iconify-icon>`;

            try {
                const resp = await fetch(COMPLETE_URL, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': CSRF_TOKEN,
                    },
                    body: JSON.stringify({
                        product_code: productCode,
                        action_type: 'complete',
                    }),
                });
                const res = await resp.json();
                if (!resp.ok || !res.success) {
                    throw new Error(res.message || 'Không thể xác nhận tấm này.');
                }

                if (res.order_summary && typeof window.syncProcessOrderSummaryRow === 'function') {
                    window.syncProcessOrderSummaryRow(res.order_summary, res.data);
                }

                if (currentDetailOrderId) {
                    await window.openStepOrderPlatesModal(currentDetailOrderId);
                }
            } catch (err) {
                btn.disabled = false;
                btn.innerHTML = orig;
                alert(err.message || 'Lỗi khi xác nhận tấm.');
            }
        };

        window.syncProcessOrderSummaryRow = function (summary) {
            if (!summary || !summary.order_id) return;
            const orderId = String(summary.order_id);
            const total = Number(summary.total_count || 0);
            const scanned = Number(summary.scanned_count || 0);
            const unscanned = Number(summary.unscanned_count || 0);
            const pct = total > 0 ? Math.min(100, Math.round((scanned / total) * 100)) : 0;
            const isDone = total > 0 && unscanned === 0;
            const metaText = summary.formatted_last_time
                ? `${summary.last_operator || 'Hệ thống'} · ${summary.formatted_last_time}`
                : 'Vừa cập nhật';

            const tbody = document.getElementById('orderSummaryTableBody');
            if (tbody) {
                document.getElementById('noOrderSummaryRow')?.remove();
                let tr = tbody.querySelector(`tr[data-order-id="${orderId}"]`);
                if (tr) {
                    const prevScanned = parseInt(tr.querySelector('[data-role="scanned"]')?.textContent || '0', 10) || 0;
                    const deltaScanned = scanned - prevScanned;
                    if (deltaScanned !== 0) {
                        ['summaryStatScannedPlates', 'summaryStatScannedMobile'].forEach((id) => {
                            const el = document.getElementById(id);
                            if (el) el.textContent = Math.max(0, (parseInt(el.textContent.replace(/[^0-9]/g, ''), 10) || 0) + deltaScanned).toLocaleString('en-US');
                        });
                        ['summaryStatUnscannedPlates', 'summaryStatUnscannedMobile'].forEach((id) => {
                            const el = document.getElementById(id);
                            if (el) el.textContent = Math.max(0, (parseInt(el.textContent.replace(/[^0-9]/g, ''), 10) || 0) - deltaScanned).toLocaleString('en-US');
                        });
                        ['summaryStatTodayPlates', 'summaryStatTodayMobile'].forEach((id) => {
                            const el = document.getElementById(id);
                            if (el) el.textContent = Math.max(0, (parseInt(el.textContent.replace(/[^0-9]/g, ''), 10) || 0) + deltaScanned).toLocaleString('en-US');
                        });
                    }

                    tr.querySelector('[data-role="total"]').textContent = total;
                    tr.querySelector('[data-role="scanned"]').textContent = scanned;
                    const unscannedEl = tr.querySelector('[data-role="unscanned"]');
                    unscannedEl.textContent = unscanned;
                    unscannedEl.className = unscanned > 0
                        ? 'inline-flex items-center justify-center min-w-[2.25rem] px-2.5 py-0.5 rounded-full font-bold bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200'
                        : 'inline-flex items-center justify-center min-w-[2.25rem] px-2.5 py-0.5 rounded-full font-bold bg-neutral-100 dark:bg-neutral-800 text-neutral-400';
                    const barEl = tr.querySelector('[data-role="bar"]');
                    barEl.style.width = pct + '%';
                    barEl.className = `h-full ${isDone ? 'bg-emerald-500' : 'bg-primary-500'} transition-all duration-300`;
                    tr.querySelector('[data-role="pct"]').textContent = pct + '%';
                    tr.querySelector('[data-role="meta"]').textContent = metaText;
                    tr.classList.add('bg-emerald-50/40');
                } else {
                    const row = document.createElement('tr');
                    row.className = 'hover:bg-neutral-50/70 dark:hover:bg-neutral-800/30 transition-colors cursor-pointer bg-emerald-50/40';
                    row.setAttribute('data-order-id', orderId);
                    row.setAttribute('onclick', `openStepOrderPlatesModal(${Number(summary.order_id)})`);
                    row.innerHTML = `
                        <td class="py-3 px-4 font-mono">
                            <a href="/orders/${Number(summary.order_id)}" onclick="event.stopPropagation()"
                                class="inline-block bg-primary-50 text-primary-700 border border-primary-200 px-2.5 py-0.5 rounded font-bold text-xs hover:underline">${escHtml(summary.order_code)}</a>
                        </td>
                        <td class="py-3 px-4"><span class="font-semibold text-neutral-900 dark:text-neutral-100">${escHtml(summary.customer_name || '—')}</span></td>
                        <td class="py-3 px-4 text-center whitespace-nowrap" data-role="deadline">
                            ${summary.formatted_deadline
                                ? `<span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold ${summary.is_overdue ? 'bg-danger-50 text-danger-700 border border-danger-200 font-bold' : (summary.is_urgent ? 'bg-amber-50 text-amber-700 border border-amber-200 font-bold' : 'bg-neutral-100 text-neutral-700 border border-neutral-200')}">${escHtml(summary.formatted_deadline)}</span>`
                                : '<span class="text-neutral-400">—</span>'}
                        </td>
                        <td class="py-3 px-4 text-center"><span class="inline-flex items-center justify-center min-w-[2.25rem] px-2 py-0.5 rounded-full font-bold bg-neutral-100 text-neutral-700" data-role="total">${total}</span></td>
                        <td class="py-3 px-4 text-center"><span class="inline-flex items-center justify-center min-w-[2.25rem] px-2.5 py-0.5 rounded-full font-bold bg-emerald-50 text-emerald-700 border border-emerald-200" data-role="scanned">${scanned}</span></td>
                        <td class="py-3 px-4 text-center"><span class="inline-flex items-center justify-center min-w-[2.25rem] px-2.5 py-0.5 rounded-full font-bold ${unscanned > 0 ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-neutral-100 text-neutral-400'}" data-role="unscanned">${unscanned}</span></td>
                        <td class="py-3 px-4 min-w-[180px]">
                            <div class="flex items-center gap-2">
                                <div class="flex-1 h-2 rounded-full bg-neutral-200 overflow-hidden"><div class="h-full ${isDone ? 'bg-emerald-500' : 'bg-primary-500'}" data-role="bar" style="width:${pct}%"></div></div>
                                <span class="text-[11px] font-bold w-9 text-right" data-role="pct">${pct}%</span>
                            </div>
                            <div class="text-[11px] text-neutral-400 mt-1" data-role="meta">${escHtml(metaText)}</div>
                        </td>
                        <td class="py-3 px-4 text-right" onclick="event.stopPropagation()">
                            <button type="button" onclick="openStepOrderPlatesModal(${Number(summary.order_id)})"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-primary-50 hover:bg-primary-600 text-primary-700 hover:text-white border border-primary-200 font-semibold transition-colors">
                                <iconify-icon icon="lucide:list-checks" class="text-sm"></iconify-icon><span>Chi tiết</span>
                            </button>
                        </td>
                    `;
                    tbody.insertBefore(row, tbody.firstChild);
                }
            }

            const mobileList = document.getElementById('orderSummaryMobileList');
            if (mobileList) {
                document.getElementById('noOrderSummaryMobile')?.remove();
                const card = mobileList.querySelector(`[data-order-id="${orderId}"]`);
                if (card) {
                    card.querySelector('[data-role="total"]').textContent = total;
                    card.querySelector('[data-role="scanned"]').textContent = scanned;
                    card.querySelector('[data-role="unscanned"]').textContent = unscanned;
                    card.querySelector('[data-role="bar"]').style.width = pct + '%';
                    card.querySelector('[data-role="meta"]').textContent = metaText;
                } else {
                    const cardEl = document.createElement('div');
                    cardEl.className = `border ${isDone ? 'border-emerald-200 bg-emerald-50/20' : 'border-neutral-200 bg-white'} dark:border-neutral-700 dark:bg-neutral-900 rounded-xl p-3 space-y-2 cursor-pointer active:bg-neutral-50 transition-colors`;
                    cardEl.setAttribute('data-order-id', orderId);
                    cardEl.setAttribute('onclick', `openStepOrderPlatesModal(${Number(summary.order_id)})`);
                    cardEl.innerHTML = `
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <a href="/orders/${Number(summary.order_id)}" onclick="event.stopPropagation()" class="font-bold text-sm text-primary-600 hover:underline">${escHtml(summary.order_code)}</a>
                                    ${isDone
                                        ? '<span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-700 border border-emerald-200">Đủ đơn</span>'
                                        : '<span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-700 border border-amber-200">Đang quét</span>'}
                                </div>
                                <div class="text-xs font-medium text-neutral-700 dark:text-neutral-300 mt-0.5 truncate">${escHtml(summary.customer_name || '—')}</div>
                            </div>
                            <span class="text-xs font-bold text-neutral-500 shrink-0">${pct}%</span>
                        </div>
                        <div class="grid grid-cols-3 gap-1.5 text-center text-xs">
                            <div class="rounded-lg bg-neutral-50 dark:bg-neutral-800 border border-neutral-200/80 py-1 px-2"><div class="text-[10px] text-neutral-400">Tổng</div><div class="font-bold text-neutral-800" data-role="total">${total}</div></div>
                            <div class="rounded-lg bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200/80 py-1 px-2"><div class="text-[10px] text-emerald-600">Đã quét</div><div class="font-bold text-emerald-700" data-role="scanned">${scanned}</div></div>
                            <div class="rounded-lg ${unscanned > 0 ? 'bg-amber-50 border-amber-200/80' : 'bg-neutral-50 border-neutral-200/80'} border py-1 px-2"><div class="text-[10px] ${unscanned > 0 ? 'text-amber-600' : 'text-neutral-400'}">Chưa quét</div><div class="font-bold ${unscanned > 0 ? 'text-amber-700' : 'text-neutral-500'}" data-role="unscanned">${unscanned}</div></div>
                        </div>
                        <div class="w-full h-1.5 rounded-full bg-neutral-200 overflow-hidden"><div class="h-full ${isDone ? 'bg-emerald-500' : 'bg-primary-500'}" data-role="bar" style="width:${pct}%"></div></div>
                        <div class="flex items-center justify-between text-[11px] text-neutral-500 pt-0.5"><span data-role="meta">${escHtml(metaText)}</span><span class="font-semibold text-primary-600 flex items-center gap-0.5">Xem tấm <iconify-icon icon="lucide:chevron-right"></iconify-icon></span></div>
                    `;
                    mobileList.insertBefore(cardEl, mobileList.firstChild);
                }
            }
        };

        window.prependProcessHistoryRow = function (data, options) {
            options = options || {};
            if (options.orderSummary && typeof window.syncProcessOrderSummaryRow === 'function') {
                window.syncProcessOrderSummaryRow(options.orderSummary, data);
            }
        };
    })();
</script>
