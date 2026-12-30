@extends('layout.layout')
@php
    $title    = 'Sắp xếp đơn hàng & Tiến độ';
    $subTitle = 'Theo dõi tiến độ sản xuất và thứ tự ưu tiên đơn Acrylic';
    $canEditPriority = auth()->user()?->can('view sequence')
        || auth()->user()?->can('edit order')
        || auth()->user()?->hasRole('Admin');
    $seqColSpan = $canEditPriority ? 14 : 13;
    $seqTailColSpan = $canEditPriority ? 4 : 3;

    // Tính toán số liệu thống kê tổng thể
    $grandTotalPlates = 0;
    $grandTotalCnc = 0;
    $grandTotalDay1 = 0;
    $grandTotalInProd = 0;
    $grandTotalDay2 = 0;
    $grandTotalRemaining = 0;
    $totalSuppliesCount = 0;
    $seenActiveOrderIds = [];
    $seenPrioritizedOrderIds = [];

    foreach ($groupedSupplies as $dateGroup) {
        foreach ($dateGroup['supplies'] as $item) {
            $grandTotalPlates += $item['totalCount'];
            $grandTotalCnc += $item['cncCount'];
            $grandTotalDay1 += $item['day1Count'];
            $grandTotalInProd += $item['inProductionCount'];
            $grandTotalDay2 += $item['day2Count'];
            $grandTotalRemaining += $item['remainingCount'];
            $totalSuppliesCount++;

            if (empty($item['is_order_done'])) {
                $oid = $item['order']->id;
                $seenActiveOrderIds[$oid] = true;
                if (($item['order_priority'] ?? 0) > 0) {
                    $seenPrioritizedOrderIds[$oid] = true;
                }
            }
        }
    }

    $activeOrdersCount = count($seenActiveOrderIds);
    $prioritizedOrdersCount = count($seenPrioritizedOrderIds);
    $grandTotalCompleted = $grandTotalDay1 + $grandTotalDay2;
    $completionRate = $grandTotalPlates > 0 ? round(($grandTotalCompleted / $grandTotalPlates) * 100, 1) : 0;
@endphp

@section('content')

<style>
    /* Bỏ sticky cột cuối (Hạn giao) ở riêng trang /orders/sequence */
    #sequenceTable th:last-child,
    #sequenceTable td:last-child {
        position: static !important;
        right: auto !important;
        z-index: auto !important;
        background-color: transparent !important;
    }
    #sequenceTable th:last-child::before,
    #sequenceTable td:last-child::before {
        display: none !important;
    }
    /* Thu gọn độ rộng cột Khách hàng */
    #sequenceTable .seq-col-customer {
        min-width: 130px;
        max-width: 185px;
    }
    @media (min-width: 640px) {
        #sequenceTable .seq-col-customer {
            min-width: 150px;
            max-width: 220px;
        }
    }
    .seq-row-prioritized {
        background-color: #fffbeb !important;
    }
    .seq-row-prioritized td:first-child {
        box-shadow: inset 4px 0 0 #f59e0b;
    }
    .seq-row-completed {
        background-color: #f8fafc !important;
        opacity: 0.72;
    }
    .seq-row-completed:hover {
        opacity: 0.92;
    }
</style>

{{-- KHỐI KPI TỔNG QUAN TIẾN ĐỘ (MINI STATS) --}}
<div class="mb-4" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(165px, 1fr)); gap: 12px;">
    
    {{-- 0. Đơn ưu tiên --}}
    <div class="card border border-neutral-200 rounded-xl px-4 py-2 bg-white shadow-none flex items-center justify-between">
        <div>
            <span class="text-xs text-neutral-500 font-medium block">Đơn đang ưu tiên</span>
            <div class="flex items-baseline gap-2 mt-0">
                <span class="text-xl font-bold text-amber-600">{{ number_format($prioritizedOrdersCount) }}</span>
                <span class="text-xs text-neutral-400">/ {{ number_format($activeOrdersCount) }} đơn</span>
            </div>
        </div>
        <div class="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
            <iconify-icon icon="lucide:arrow-up-circle" class="text-lg"></iconify-icon>
        </div>
    </div>
    
    {{-- 1. Tổng tấm --}}
    <div class="card border border-neutral-200 rounded-xl px-4 py-2 bg-white shadow-none flex items-center justify-between">
        <div>
            <span class="text-xs text-neutral-500 font-medium block">Tổng tấm theo dõi</span>
            <div class="flex items-baseline gap-2 mt-0">
                <span class="text-xl font-bold text-neutral-900">{{ number_format($grandTotalPlates) }}</span>
                <span class="text-xs text-neutral-400">tấm</span>
            </div>
        </div>
        <div class="w-8 h-8 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
            <iconify-icon icon="solar:layers-minimalistic-bold-duotone" class="text-lg"></iconify-icon>
        </div>
    </div>

    {{-- 2. Kính / CNC --}}
    <div class="card border border-neutral-200 rounded-xl px-4 py-2 bg-white shadow-none flex items-center justify-between">
        <div>
            <span class="text-xs text-neutral-500 font-medium block">Gia công Kính / CNC</span>
            <div class="flex items-baseline gap-2 mt-0">
                <span class="text-xl font-bold text-amber-600">{{ number_format($grandTotalCnc) }}</span>
                <span class="text-xs text-neutral-400">tấm</span>
            </div>
        </div>
        <div class="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
            <iconify-icon icon="solar:scissors-bold-duotone" class="text-lg"></iconify-icon>
        </div>
    </div>

    {{-- 3. Đang sản xuất --}}
    <div class="card border border-neutral-200 rounded-xl px-4 py-2 bg-white shadow-none flex items-center justify-between">
        <div>
            <span class="text-xs text-neutral-500 font-medium block">Đang sản xuất</span>
            <div class="flex items-baseline gap-2 mt-0">
                <span class="text-xl font-bold text-blue-600">{{ number_format($grandTotalInProd) }}</span>
                <span class="text-xs text-neutral-400">tấm</span>
            </div>
        </div>
        <div class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
            <iconify-icon icon="solar:hourglass-line-bold-duotone" class="text-lg"></iconify-icon>
        </div>
    </div>

    {{-- 4. Đã hoàn thành --}}
    <div class="card border border-neutral-200 rounded-xl px-4 py-2 bg-white shadow-none flex items-center justify-between">
        <div>
            <span class="text-xs text-neutral-500 font-medium block">Đã hoàn thành</span>
            <div class="flex items-baseline gap-2 mt-0">
                <span class="text-xl font-bold text-emerald-600">{{ number_format($grandTotalCompleted) }}</span>
                <span class="text-xs text-emerald-600 font-bold">({{ $completionRate }}%)</span>
            </div>
        </div>
        <div class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
            <iconify-icon icon="solar:check-circle-bold-duotone" class="text-lg"></iconify-icon>
        </div>
    </div>

    {{-- 5. Còn lại --}}
    <div class="card border border-neutral-200 rounded-xl px-4 py-2 bg-white shadow-none flex items-center justify-between">
        <div>
            <span class="text-xs text-neutral-500 font-medium block">Tấm còn lại</span>
            <div class="flex items-baseline gap-2 mt-0">
                <span class="text-xl font-bold {{ $grandTotalRemaining > 0 ? 'text-rose-600' : 'text-emerald-600' }}">
                    {{ number_format($grandTotalRemaining) }}
                </span>
                <span class="text-xs text-neutral-400">tấm</span>
            </div>
        </div>
        <div class="w-8 h-8 rounded-lg {{ $grandTotalRemaining > 0 ? 'bg-rose-50 text-rose-600' : 'bg-emerald-50 text-emerald-600' }} flex items-center justify-center shrink-0">
            <iconify-icon icon="{{ $grandTotalRemaining > 0 ? 'solar:danger-triangle-bold-duotone' : 'solar:check-circle-bold-duotone' }}" class="text-lg"></iconify-icon>
        </div>
    </div>

</div>

{{-- KHỐI BẢNG TIẾN ĐỘ CHÍNH --}}
<div class="card rounded-2xl border border-neutral-200 overflow-hidden bg-white shadow-none mb-6">
    
    {{-- Thanh công cụ & Bộ lọc --}}
    <div class="card-header border-b border-neutral-200 bg-white p-4 flex items-center flex-wrap gap-4 justify-between">
        
        {{-- Tìm kiếm & Lọc nhanh ngày --}}
        <div class="flex items-center flex-wrap gap-2">
            <form method="GET" action="{{ route('orders.sequence') }}" class="flex items-center flex-wrap gap-2">
                @foreach(request()->except(['search', 'page']) as $k => $v)
                    @if(!is_array($v) && $v !== null && $v !== '')
                        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                    @endif
                @endforeach
                
                {{-- Ô tìm kiếm --}}
                <div class="relative">
                    <iconify-icon icon="lucide:search" class="absolute left-3 top-1/2 -translate-y-1/2 text-neutral-400 text-sm"></iconify-icon>
                    <input type="text" name="search" class="form-control border-neutral-200 rounded-xl pl-8 pr-3 py-2 text-xs w-60 md:w-72 focus:border-primary-500" 
                        placeholder="Tìm khách hàng, mã đơn, mã màu, vật tư..." value="{{ $search }}">
                </div>

                <button type="submit" class="btn bg-primary-600 hover:bg-primary-700 text-white text-xs px-3 py-2 rounded-xl font-semibold transition">
                    Tìm kiếm
                </button>
            </form>

            {{-- Bộ lọc ngày tháng chung --}}
            <x-date-filter :action="route('orders.sequence')" :preset="$datePreset ?? 'today'" :startDate="$startDate ?? null" :endDate="$endDate ?? null" />
        </div>

        {{-- Bên phải: Nút xuất Excel & Xóa lọc --}}
        <div class="flex items-center gap-2">
            @if(!empty($date) || !empty($search) || ($datePreset ?? '') !== 'today')
            <a href="{{ route('orders.sequence') }}" class="btn bg-danger-50 hover:bg-danger-100 text-danger-600 text-xs px-3 py-2 rounded-xl flex items-center gap-2 font-semibold transition" title="Xóa toàn bộ bộ lọc">
                <iconify-icon icon="lucide:x" class="text-sm"></iconify-icon>
                Xóa lọc
            </a>
            @endif

            <a href="{{ route('orders.sequence.export', request()->query()) }}" 
                class="btn bg-emerald-600 hover:bg-emerald-700 text-white text-xs px-4 py-2 rounded-xl flex items-center gap-2 font-semibold shadow-sm transition">
                <iconify-icon icon="solar:file-download-bold-duotone" class="text-base"></iconify-icon>
                Xuất Excel
            </a>

            <x-table-column-toggle table-id="sequenceTable" />
        </div>
    </div>

    {{-- Flash messages --}}
    @if(session('success'))
    <div class="alert alert-success bg-success-50 text-success-700 border border-success-200 rounded-xl p-4 m-4 mb-0 flex items-center gap-2">
        <iconify-icon icon="lucide:check-circle" class="text-lg"></iconify-icon>
        {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="alert alert-danger bg-danger-50 text-danger-700 border border-danger-200 rounded-xl p-4 m-4 mb-0 flex items-center gap-2">
        <iconify-icon icon="lucide:alert-circle" class="text-lg"></iconify-icon>
        {{ session('error') }}
    </div>
    @endif

    {{-- Table Dữ Liệu --}}
    <div class="p-1">
        <div class="overflow-x-auto scroll-sm">
            <table class="table bordered-table sm-table mb-0 w-full min-w-full no-mobile-cards" id="sequenceTable" data-no-mobile-cards>
                <thead>
                    <tr class="bg-neutral-50/90 text-neutral-700 border-b border-neutral-200 whitespace-nowrap">
                        <th class="w-20 text-center py-2 px-2 text-xs font-bold uppercase tracking-wider text-neutral-600 whitespace-nowrap" data-column-key="Thứ tự">Thứ tự</th>
                        <th class="seq-col-customer text-left py-2 px-3 text-xs font-bold uppercase tracking-wider text-neutral-600 whitespace-nowrap" data-column-key="Khách hàng">Khách hàng</th>
                        <th class="text-center py-2 px-3 text-xs font-bold uppercase tracking-wider text-neutral-600 whitespace-nowrap" data-column-key="Mã đơn">Mã đơn</th>
                        <th class="text-left py-2 px-4 text-xs font-bold uppercase tracking-wider text-neutral-600 whitespace-nowrap" data-column-key="Mã màu / Vật tư" title="Mã màu / Vật tư">Mã màu</th>
                        <th class="text-center py-2 px-3 text-xs font-bold uppercase tracking-wider text-neutral-600 whitespace-nowrap" data-column-key="Tổng tấm">Tổng tấm</th>
                        <th class="text-center py-2 px-3 text-xs font-bold uppercase tracking-wider text-neutral-600 whitespace-nowrap" data-column-key="Kính / CNC">Kính / CNC</th>
                        <th class="text-center py-2 px-3 text-xs font-bold uppercase tracking-wider text-amber-700 bg-amber-50/60 whitespace-nowrap" data-column-key="Đã xong trước N" title="Số tấm đã hoàn thành trước ngày đang xem">Xong trước</th>
                        <th class="text-center py-2 px-3 text-xs font-bold uppercase tracking-wider text-blue-700 bg-blue-50/60 whitespace-nowrap" data-column-key="Đang sản xuất" title="Đang sản xuất">Đang SX</th>
                        <th class="text-center py-2 px-3 text-xs font-bold uppercase tracking-wider text-emerald-700 bg-emerald-50/60 whitespace-nowrap" data-column-key="Đã xong N" title="Số tấm đã hoàn thành trong ngày đang xem">Xong N</th>
                        <th class="text-center py-2 px-3 text-xs font-bold uppercase tracking-wider text-rose-700 bg-rose-50/60 whitespace-nowrap" data-column-key="Còn lại">Còn lại</th>
                        <th class="text-center py-2 px-3 text-xs font-bold uppercase tracking-wider text-neutral-600 whitespace-nowrap" data-column-key="Thời gian chốt" title="Thời gian chốt">Giờ chốt</th>
                        <th class="text-center py-2 px-3 text-xs font-bold uppercase tracking-wider text-neutral-600 whitespace-nowrap" data-column-key="Ngày hẹn">Ngày hẹn</th>
                        <th class="text-center py-2 px-4 text-xs font-bold uppercase tracking-wider text-neutral-600 whitespace-nowrap" data-column-key="Hạn giao (Deadline)" title="Hạn giao (Deadline)">Deadline</th>
                        @if($canEditPriority)
                            <th class="text-center py-2 px-3 text-xs font-bold uppercase tracking-wider text-neutral-600 whitespace-nowrap" data-column-key="Ưu tiên">Ưu tiên</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-100">
                    
                    @forelse($groupedSupplies as $dateGroup)
                        @php
                            $supplies = $dateGroup['supplies'];
                            $totalPlates = 0;
                            $totalCnc = 0;
                            $totalDay1 = 0;
                            $totalInProd = 0;
                            $totalDay2 = 0;
                            $totalRemaining = 0;
                            $hasActiveInGroup = $supplies->contains(fn ($it) => empty($it['is_order_done']));
                            $renderedCompletedDivider = false;
                        @endphp

                        {{-- Tiêu đề Banner theo Ngày --}}
                        <tr style="background: linear-gradient(90deg, #f1f5f9 0%, #f8fafc 100%);" class="whitespace-nowrap">
                            <td colspan="{{ $seqColSpan }}" class="py-2 px-4 border-y border-neutral-200 text-left">
                                <div class="flex items-center justify-between flex-wrap gap-2">
                                    <div class="flex items-center gap-2">
                                        <div class="w-6 h-6 rounded-md bg-primary-600 text-white flex items-center justify-center font-bold text-xs shrink-0 shadow-sm">
                                            <iconify-icon icon="solar:calendar-date-bold"></iconify-icon>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <span class="text-xs font-bold text-neutral-900 uppercase tracking-wide">
                                                Tiến độ đơn hàng ngày: {{ date('d/m/Y', strtotime($dateGroup['date'])) }}
                                            </span>
                                            <span class="text-xs text-neutral-500 font-medium">({{ $supplies->count() }} đơn hàng & hạng mục)</span>
                                        </div>
                                    </div>
                                    <span class="px-2 py-1 rounded-full text-xs font-semibold bg-white border border-neutral-200 text-neutral-600 shadow-sm">
                                        Ngày chốt: {{ date('d/m/Y', strtotime($dateGroup['date'])) }}
                                    </span>
                                </div>
                            </td>
                        </tr>

                        {{-- Các dòng đơn hàng trong ngày --}}
                        @foreach($supplies as $itemIndex => $item)
                            @php
                                $order = $item['order'];
                                $supply = $item['supply'];

                                $totalPlates += $item['totalCount'];
                                $totalCnc += $item['cncCount'];
                                $totalDay1 += $item['day1Count'];
                                $totalInProd += $item['inProductionCount'];
                                $totalDay2 += $item['day2Count'];
                                $totalRemaining += $item['remainingCount'];

                                $isOrderDone = (bool) ($item['is_order_done'] ?? ($item['remainingCount'] == 0 && $item['totalCount'] > 0));
                                $priority = (int) ($item['order_priority'] ?? 0);
                                $planPosition = $item['plan_position'] ?? null;
                                $isOverdue = ($order->deadline instanceof \Carbon\CarbonInterface) && $order->deadline->isPast() && !$isOrderDone;
                            @endphp

                            @if($isOrderDone && $hasActiveInGroup && !$renderedCompletedDivider)
                                @php $renderedCompletedDivider = true; @endphp
                                <tr class="bg-emerald-50/70 border-y border-emerald-200 whitespace-nowrap">
                                    <td colspan="{{ $seqColSpan }}" class="py-1.5 px-4 text-xs font-bold text-emerald-700 uppercase tracking-wide text-left">
                                        Đơn đã hoàn thành (tự động rơi xuống cuối bảng)
                                    </td>
                                </tr>
                            @endif

                            <tr class="transition-colors whitespace-nowrap {{ $isOrderDone ? 'seq-row-completed' : ($priority > 0 ? 'seq-row-prioritized' : 'hover:bg-neutral-50/70') }}">
                                {{-- Thứ tự / Ưu tiên --}}
                                <td class="text-center py-2 px-2 text-xs whitespace-nowrap">
                                    @if($isOrderDone)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-700">
                                            Đã xong
                                        </span>
                                    @else
                                        <div class="inline-flex flex-col items-center gap-0.5">
                                            <span class="inline-flex items-center justify-center min-w-[32px] px-1.5 py-0.5 rounded font-mono text-xs font-bold {{ $priority > 0 ? 'bg-amber-500 text-white' : 'bg-neutral-100 text-neutral-800' }}">
                                                #{{ $planPosition ?? ($itemIndex + 1) }}
                                            </span>
                                            @if($priority > 0)
                                                <span class="text-[10px] font-bold uppercase tracking-wider text-amber-700">Ưu tiên</span>
                                            @endif
                                        </div>
                                    @endif
                                </td>

                                {{-- Khách hàng --}}
                                @php
                                    $custDisplayText = $item['customer_display'] ?? ($order->customer_name ?: ($order->customer?->name ?: '—'));
                                @endphp
                                <td class="seq-col-customer py-2 px-3 text-xs font-semibold text-neutral-800 whitespace-normal break-words leading-tight" title="{{ $custDisplayText }}">
                                    {{ $custDisplayText }}
                                </td>

                                {{-- Mã đơn --}}
                                <td class="text-center py-2 px-3 whitespace-nowrap">
                                    @php
                                        $typeBadgeClass = match($order->type) {
                                            'glass' => 'bg-cyan-50 text-cyan-700 border border-cyan-200',
                                            'min_late' => 'bg-amber-50 text-amber-700 border border-amber-200',
                                            'lic' => 'bg-purple-50 text-purple-700 border border-purple-200',
                                            default => 'bg-indigo-50 text-indigo-700 border border-indigo-200',
                                        };
                                        $typeLabel = match($order->type) {
                                            'glass' => 'Kính',
                                            'min_late' => 'Min-Late',
                                            'lic' => 'Gia công lic',
                                            default => 'Acrylic',
                                        };
                                    @endphp
                                    <div class="inline-flex items-center justify-center gap-1.5 whitespace-nowrap">
                                        <button type="button"
                                            data-order-id="{{ $order->id }}"
                                            data-order-code="{{ $order->order_code ?: ('#' . $order->id) }}"
                                            data-customer-name="{{ $custDisplayText }}"
                                            data-supply-id="{{ (int) ($supply->id ?? 0) }}"
                                            data-detail-url="{{ route('orders.show', $order->id) }}"
                                            onclick="openOrderProgressFromBtn(this)"
                                            class="text-xs font-bold text-primary-600 hover:underline hover:text-primary-700 cursor-pointer"
                                            title="Xem tiến độ các tấm &amp; các bước sản xuất">
                                            {{ $order->order_code }}
                                        </button>
                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-bold {{ $typeBadgeClass }}">
                                            {{ $typeLabel }}
                                        </span>
                                    </div>
                                </td>

                                {{-- Mã màu / Vật tư --}}
                                <td class="py-2 px-4 text-xs whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5 whitespace-nowrap">
                                        <span class="font-mono font-semibold text-neutral-800 bg-neutral-100 px-2 py-0.5 rounded-md border border-neutral-200 inline-block w-fit"
                                            title="{{ $supply->supply_name ?? '' }}">
                                            {{ $supply->order_supply_code ?? '—' }}
                                        </span>
                                        @if(($supply->inventory_action ?? '') === 'subtract')
                                            <span class="text-[10px] font-bold text-rose-700 bg-rose-50 px-1.5 py-0.5 rounded border border-rose-200" title="Trừ kho khi ép">Trừ kho</span>
                                        @elseif(($supply->inventory_action ?? '') === 'add')
                                            @php
                                                $isNK = str_contains(mb_strtolower($order->customer_name ?? ''), 'nhập kho') || str_contains(mb_strtolower($order->customer_name ?? ''), 'nhap kho');
                                            @endphp
                                            @if($isNK)
                                                <span class="text-[10px] font-bold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded border border-emerald-200" title="Thêm kho khi ép">Thêm kho</span>
                                            @endif
                                        @endif
                                    </div>
                                </td>

                                {{-- Tổng tấm --}}
                                <td class="text-center py-2 px-3 text-xs font-bold text-neutral-900 bg-neutral-50/30 whitespace-nowrap">
                                    {{ $item['totalCount'] }}
                                </td>

                                {{-- Kính / CNC --}}
                                <td class="text-center py-2 px-3 text-xs whitespace-nowrap">
                                    @if($item['cncCount'] > 0)
                                        <span class="font-bold text-amber-700 bg-amber-50 px-2 py-1 rounded border border-amber-200 inline-block">
                                            {{ $item['cncCount'] }}
                                        </span>
                                    @else
                                        <span class="text-neutral-300">—</span>
                                    @endif
                                </td>

                                {{-- Đã xong N-1 --}}
                                <td class="text-center py-2 px-3 text-xs font-bold text-amber-700 bg-amber-50/20 whitespace-nowrap">
                                    {{ $item['day1Count'] > 0 ? $item['day1Count'] : '—' }}
                                </td>

                                {{-- Đang sản xuất --}}
                                <td class="text-center py-2 px-3 text-xs font-bold text-blue-700 bg-blue-50/20 whitespace-nowrap">
                                    {{ $item['inProductionCount'] > 0 ? $item['inProductionCount'] : '—' }}
                                </td>

                                {{-- Đã xong N --}}
                                <td class="text-center py-2 px-3 text-xs font-bold text-emerald-700 bg-emerald-50/20 whitespace-nowrap">
                                    {{ $item['day2Count'] > 0 ? $item['day2Count'] : '—' }}
                                </td>

                                {{-- Còn lại --}}
                                <td class="text-center py-2 px-3 text-xs whitespace-nowrap">
                                    @if($isOrderDone)
                                        <span class="inline-flex items-center gap-1 px-2 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800">
                                            <iconify-icon icon="lucide:check" class="text-xs"></iconify-icon> Xong
                                        </span>
                                    @else
                                        <span class="font-bold text-rose-600 bg-rose-50 px-2 py-1 rounded-md border border-rose-200 inline-block">
                                            {{ $item['remainingCount'] }}
                                        </span>
                                    @endif
                                </td>

                                {{-- Thời gian chốt --}}
                                <td class="text-center py-2 px-3 text-xs text-neutral-500 whitespace-nowrap">
                                    {{ $order->order_date instanceof \Carbon\CarbonInterface ? $order->order_date->format('d/m/Y H:i') : ($order->order_date ?: '—') }}
                                </td>

                                {{-- Ngày hẹn --}}
                                <td class="text-center py-2 px-3 text-xs text-neutral-700 font-semibold whitespace-nowrap">
                                    {{ $order->delivery_days ? $order->delivery_days . ' ngày' : '—' }}
                                </td>

                                {{-- Hạn giao (Deadline) --}}
                                <td class="text-center py-2 px-4 text-xs whitespace-nowrap">
                                    @if($order->deadline instanceof \Carbon\CarbonInterface)
                                        <div class="flex flex-col items-center">
                                            <span class="font-semibold {{ $isOverdue ? 'text-danger-600' : 'text-neutral-700' }}">
                                                {{ $order->deadline->format('H:i d/m/Y') }}
                                            </span>
                                            @if($isOverdue)
                                                <span class="text-[10px] font-bold text-danger-600 bg-danger-50 px-2 py-1 rounded mt-1">Quá hạn</span>
                                            @endif
                                        </div>
                                    @else
                                        <span class="text-neutral-400">—</span>
                                    @endif
                                </td>

                                @if($canEditPriority)
                                    <td class="text-center py-2 px-3 whitespace-nowrap">
                                        @if($isOrderDone)
                                            <span class="text-[11px] text-neutral-400 italic">Đã hoàn thành</span>
                                        @else
                                            <div class="inline-flex items-center justify-center gap-1 whitespace-nowrap">
                                                @if(($planPosition ?? 999) > 1)
                                                    <button type="button"
                                                        onclick="prioritizeTop({{ $order->id }}, this)"
                                                        class="btn btn-xs bg-amber-500 hover:bg-amber-600 text-white px-2 py-1 rounded-lg font-semibold inline-flex items-center gap-1 text-[11px] whitespace-nowrap shadow-sm"
                                                        title="Đưa đơn này lên vị trí #1 trên đầu bảng">
                                                        <iconify-icon icon="lucide:arrow-up-to-line" class="text-xs"></iconify-icon>
                                                        <span>Lên đầu</span>
                                                    </button>
                                                @else
                                                    <span class="px-2 py-1 rounded-lg bg-amber-100 text-amber-800 text-[11px] font-bold whitespace-nowrap">
                                                        Đầu bảng
                                                    </span>
                                                @endif

                                                <button type="button"
                                                    onclick="openEditPriorityModal({{ $order->id }}, '{{ addslashes($order->order_code ?: '#' . $order->id) }}', {{ (int) ($planPosition ?? 1) }}, {{ $priority > 0 ? 'true' : 'false' }})"
                                                    class="btn btn-xs bg-white hover:bg-neutral-100 text-neutral-700 border border-neutral-200 px-2 py-1 rounded-lg font-semibold inline-flex items-center gap-1 text-[11px] whitespace-nowrap shadow-sm"
                                                    title="Sửa thứ tự ưu tiên">
                                                    <iconify-icon icon="lucide:sliders-horizontal" class="text-xs"></iconify-icon>
                                                    <span>Sửa</span>
                                                </button>
                                            </div>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach

                        {{-- Dòng Tổng Cộng Cho Ngày --}}
                        <tr class="bg-neutral-100/70 font-bold border-b border-neutral-300 text-neutral-900 text-xs whitespace-nowrap">
                            <td colspan="4" class="text-left py-2 px-4 font-bold text-neutral-800">
                                Tổng cộng ngày {{ date('d/m/Y', strtotime($dateGroup['date'])) }} ({{ $supplies->count() }} đơn)
                            </td>
                            <td class="text-center py-2 px-3 font-bold text-neutral-900 bg-neutral-200/40">
                                {{ number_format($totalPlates) }}
                            </td>
                            <td class="text-center py-2 px-3 font-bold text-amber-800">
                                {{ number_format($totalCnc) }}
                            </td>
                            <td class="text-center py-2 px-3 font-bold text-amber-800 bg-amber-100/40">
                                {{ number_format($totalDay1) }}
                            </td>
                            <td class="text-center py-2 px-3 font-bold text-blue-800 bg-blue-100/40">
                                {{ number_format($totalInProd) }}
                            </td>
                            <td class="text-center py-2 px-3 font-bold text-emerald-800 bg-emerald-100/40">
                                {{ number_format($totalDay2) }}
                            </td>
                            <td class="text-center py-2 px-3 font-bold text-rose-800 bg-rose-100/40">
                                {{ number_format($totalRemaining) }}
                            </td>
                            <td colspan="{{ $seqTailColSpan }}" class="text-right py-2 px-4 text-xs font-semibold text-neutral-500">
                                Tiến độ ngày: {{ $totalPlates > 0 ? round((($totalDay1 + $totalDay2) / $totalPlates) * 100, 1) : 0 }}%
                            </td>
                        </tr>

                    @empty
                        <tr>
                            <td colspan="{{ $seqColSpan }}" class="text-center py-12 text-neutral-400">
                                <div class="w-16 h-16 mx-auto mb-4 bg-neutral-100 rounded-full flex items-center justify-center text-neutral-400 text-3xl">
                                    <iconify-icon icon="solar:box-minimalistic-bold-duotone"></iconify-icon>
                                </div>
                                <h6 class="text-sm font-bold text-neutral-700 mb-2">Không tìm thấy dữ liệu phù hợp</h6>
                                <p class="text-xs text-neutral-400 mb-4">Vui lòng thay đổi từ khóa tìm kiếm hoặc bỏ chọn bộ lọc ngày</p>
                                <a href="{{ route('orders.sequence') }}" class="btn btn-sm bg-primary-50 text-primary-600 hover:bg-primary-100 font-semibold px-4 py-2 rounded-xl text-xs transition">
                                    Tải lại toàn bộ dữ liệu
                                </a>
                            </td>
                        </tr>
                    @endforelse

                </tbody>

                {{-- Tổng Kết Toàn Bộ (Grand Total Footer) --}}
                @if(count($groupedSupplies) > 0)
                <tfoot>
                    <tr class="bg-neutral-900 text-white font-bold text-xs border-t-2 border-primary-500 whitespace-nowrap">
                        <td colspan="4" class="text-left py-3 px-4 uppercase tracking-wider text-yellow-400 font-bold">
                            TỔNG CỘNG TẤT CẢ CÁC NGÀY ({{ count($groupedSupplies) }} ngày / {{ $totalSuppliesCount }} hạng mục)
                        </td>
                        <td class="text-center py-3 px-3 font-bold text-sm text-yellow-300">
                            {{ number_format($grandTotalPlates) }}
                        </td>
                        <td class="text-center py-3 px-3 font-bold text-sm text-amber-300">
                            {{ number_format($grandTotalCnc) }}
                        </td>
                        <td class="text-center py-3 px-3 font-bold text-sm text-amber-200 bg-white/5">
                            {{ number_format($grandTotalDay1) }}
                        </td>
                        <td class="text-center py-3 px-3 font-bold text-sm text-blue-200 bg-white/5">
                            {{ number_format($grandTotalInProd) }}
                        </td>
                        <td class="text-center py-3 px-3 font-bold text-sm text-emerald-300 bg-white/5">
                            {{ number_format($grandTotalDay2) }}
                        </td>
                        <td class="text-center py-3 px-3 font-bold text-sm {{ $grandTotalRemaining > 0 ? 'text-rose-400' : 'text-emerald-400' }} bg-white/5">
                            {{ number_format($grandTotalRemaining) }}
                        </td>
                        <td colspan="{{ $seqTailColSpan }}" class="text-right py-3 px-4 text-neutral-300 font-semibold">
                            Tỷ lệ hoàn thành tổng thể: <strong class="text-emerald-400 font-bold text-sm">{{ $completionRate }}%</strong>
                        </td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>
</div>

{{-- MODAL XEM TIẾN ĐỘ TỪNG TẤM & CÁC BƯỚC SẢN XUẤT --}}
<div id="sequenceOrderProgressModal" onclick="if (event.target === this) closeOrderProgressModal()"
    class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm hidden flex items-center justify-center p-3 sm:p-5">
    <div class="bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-2xl w-full max-w-[95vw] xl:max-w-7xl max-h-[90vh] flex flex-col overflow-hidden shadow-2xl">
        <div class="px-5 py-3.5 border-b border-neutral-200 bg-neutral-50/80 flex items-center justify-between gap-3 shrink-0">
            <div class="min-w-0">
                <h5 class="text-base font-bold text-neutral-900 m-0 flex items-center gap-2 flex-wrap">
                    <iconify-icon icon="solar:layers-minimalistic-bold-duotone" class="text-primary-600 text-lg shrink-0"></iconify-icon>
                    <span>Tiến độ sản xuất đơn</span>
                    <span id="progressModalOrderCode" class="text-primary-600 font-mono"></span>
                </h5>
                <div id="progressModalCustomerName" class="text-xs text-neutral-500 mt-0.5 truncate"></div>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <a id="progressModalOrderLink" href="#" target="_blank"
                    class="btn bg-primary-50 hover:bg-primary-100 text-primary-700 border border-primary-200 px-3 py-1.5 rounded-lg text-xs font-semibold inline-flex items-center gap-1.5">
                    <span>Mở trang chi tiết đơn</span>
                    <iconify-icon icon="lucide:external-link" class="text-xs"></iconify-icon>
                </a>
                <button type="button" onclick="closeOrderProgressModal()"
                    class="w-8 h-8 rounded-lg text-neutral-500 hover:text-neutral-800 hover:bg-neutral-200/70 inline-flex items-center justify-center text-lg leading-none cursor-pointer">
                    <iconify-icon icon="lucide:x"></iconify-icon>
                </button>
            </div>
        </div>

        <div id="sequenceOrderProgressBody" class="p-4 sm:p-5 overflow-y-auto flex-1 bg-white"></div>
    </div>
</div>

{{-- MODAL SỬA ƯU TIÊN --}}
@if($canEditPriority)
<div id="editPriorityModal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm hidden flex items-center justify-center p-4">
    <div class="bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-2xl w-full max-w-md overflow-hidden shadow-2xl">
        <div class="px-5 py-4 border-b border-neutral-200 flex items-center justify-between">
            <h5 class="text-base font-bold text-neutral-900 mb-0 flex items-center gap-2">
                <iconify-icon icon="lucide:sliders-horizontal" class="text-amber-500 text-lg"></iconify-icon>
                <span>Sửa ưu tiên đơn <span id="priorityModalOrderCode" class="text-primary-600 font-mono"></span></span>
            </h5>
            <button type="button" onclick="closeEditPriorityModal()" class="text-neutral-400 hover:text-neutral-700 text-xl leading-none">
                <iconify-icon icon="lucide:x"></iconify-icon>
            </button>
        </div>

        <div class="p-5 flex flex-col gap-4">
            <div>
                <label for="priorityPositionInput" class="block text-xs font-bold text-neutral-700 uppercase tracking-wider mb-1.5">
                    Đặt vào vị trí thứ (1 = trên đầu bảng)
                </label>
                <div class="flex items-center gap-2">
                    <input type="number" id="priorityPositionInput" min="1" max="{{ max(1, $activeOrdersCount) }}"
                        class="form-control rounded-xl border-neutral-300 text-sm font-bold w-28 text-center" value="1">
                    <span class="text-xs text-neutral-500">/ {{ max(1, $activeOrdersCount) }} đơn chưa hoàn thành</span>
                </div>
            </div>

            <div class="flex flex-wrap gap-2 pt-2 border-t border-neutral-100">
                <button type="button" onclick="submitPriorityAction('top')"
                    class="btn flex-1 bg-amber-500 hover:bg-amber-600 text-white px-4 py-2.5 rounded-xl text-xs font-bold inline-flex items-center justify-center gap-1.5 whitespace-nowrap">
                    <iconify-icon icon="lucide:arrow-up-to-line" class="text-sm"></iconify-icon>
                    <span>Đưa lên đầu (#1)</span>
                </button>
                <button type="button" onclick="submitPriorityAction('position')"
                    class="btn flex-1 bg-primary-600 hover:bg-primary-700 text-white px-4 py-2.5 rounded-xl text-xs font-bold inline-flex items-center justify-center gap-1.5 whitespace-nowrap">
                    <iconify-icon icon="lucide:check" class="text-sm"></iconify-icon>
                    <span>Lưu vị trí</span>
                </button>
            </div>

            <button type="button" id="btnClearPriority" onclick="submitPriorityAction('clear')"
                class="btn w-full bg-neutral-100 hover:bg-neutral-200 text-neutral-700 px-4 py-2 rounded-xl text-xs font-semibold hidden">
                Bỏ ưu tiên (sắp xếp lại theo hạn giao)
            </button>
        </div>
    </div>
</div>
@endif

@push('scripts')
<script>
    const orderProgressUrlTemplate = @json(route('orders.sequence.progress', ['order' => '__ORDER_ID__']));
    let progressFetchAbortController = null;

    function openOrderProgressFromBtn(btn) {
        if (!btn) return;
        openOrderProgressModal(
            btn.getAttribute('data-order-id'),
            btn.getAttribute('data-order-code'),
            btn.getAttribute('data-customer-name'),
            btn.getAttribute('data-supply-id'),
            btn.getAttribute('data-detail-url')
        );
    }

    async function openOrderProgressModal(orderId, orderCode, customerName, supplyId, detailUrl) {
        const modal = document.getElementById('sequenceOrderProgressModal');
        const codeEl = document.getElementById('progressModalOrderCode');
        const custEl = document.getElementById('progressModalCustomerName');
        const linkEl = document.getElementById('progressModalOrderLink');
        const bodyEl = document.getElementById('sequenceOrderProgressBody');
        if (!modal || !bodyEl) return;

        if (codeEl) codeEl.textContent = orderCode || ('#' + orderId);
        if (custEl) custEl.textContent = customerName || '';
        if (linkEl && detailUrl) linkEl.href = detailUrl;

        bodyEl.innerHTML = '<div class="py-12 flex flex-col items-center justify-center gap-2 text-neutral-500 text-xs">'
            + '<iconify-icon icon="lucide:loader-2" class="text-2xl text-primary-600 animate-spin"></iconify-icon>'
            + '<span>Đang tải tiến độ các tấm &amp; các bước sản xuất...</span>'
            + '</div>';
        modal.classList.remove('hidden');

        if (progressFetchAbortController) {
            progressFetchAbortController.abort();
        }
        progressFetchAbortController = new AbortController();

        try {
            let url = orderProgressUrlTemplate.replace('__ORDER_ID__', String(orderId));
            if (supplyId) {
                url += (url.includes('?') ? '&' : '?') + 'supply_id=' + encodeURIComponent(String(supplyId));
            }
            const res = await fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' },
                signal: progressFetchAbortController.signal
            });
            if (!res.ok) {
                throw new Error('HTTP ' + res.status);
            }
            bodyEl.innerHTML = await res.text();
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            bodyEl.innerHTML = '<div class="py-10 text-center text-xs text-rose-600 font-semibold">'
                + 'Không tải được dữ liệu tiến độ đơn hàng. Vui lòng thử lại hoặc mở trang chi tiết đơn.'
                + '</div>';
        }
    }

    function closeOrderProgressModal() {
        const modal = document.getElementById('sequenceOrderProgressModal');
        if (modal) modal.classList.add('hidden');
        if (progressFetchAbortController) {
            progressFetchAbortController.abort();
            progressFetchAbortController = null;
        }
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeOrderProgressModal();
        }
    });

    let selectedPriorityOrderId = null;
    const priorityUrlTemplate = @json(route('orders.sequence.prioritize', ['order' => '__ORDER_ID__']));
    const csrfToken = @json(csrf_token());

    async function sendPrioritizeRequest(orderId, payload, triggerBtn) {
        const originalHtml = triggerBtn ? triggerBtn.innerHTML : null;
        if (triggerBtn) {
            triggerBtn.disabled = true;
            triggerBtn.classList.add('opacity-60', 'cursor-not-allowed');
        }

        try {
            const url = priorityUrlTemplate.replace('__ORDER_ID__', String(orderId));
            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify(payload)
            });

            const data = await res.json();
            if (!res.ok) {
                alert(data.message || 'Không thể cập nhật ưu tiên.');
                return;
            }

            window.location.reload();
        } catch (err) {
            alert('Lỗi kết nối máy chủ.');
        } finally {
            if (triggerBtn) {
                triggerBtn.disabled = false;
                triggerBtn.classList.remove('opacity-60', 'cursor-not-allowed');
                if (originalHtml !== null) {
                    triggerBtn.innerHTML = originalHtml;
                }
            }
        }
    }

    function prioritizeTop(orderId, btn) {
        sendPrioritizeRequest(orderId, { action: 'top' }, btn);
    }

    function openEditPriorityModal(orderId, orderCode, currentPosition, hasPriority) {
        selectedPriorityOrderId = orderId;
        document.getElementById('priorityModalOrderCode').innerText = orderCode;
        document.getElementById('priorityPositionInput').value = currentPosition || 1;

        const clearBtn = document.getElementById('btnClearPriority');
        if (clearBtn) {
            if (hasPriority) {
                clearBtn.classList.remove('hidden');
            } else {
                clearBtn.classList.add('hidden');
            }
        }

        document.getElementById('editPriorityModal').classList.remove('hidden');
    }

    function closeEditPriorityModal() {
        document.getElementById('editPriorityModal').classList.add('hidden');
        selectedPriorityOrderId = null;
    }

    function submitPriorityAction(action) {
        if (!selectedPriorityOrderId) return;

        const payload = { action };
        if (action === 'position') {
            const pos = parseInt(document.getElementById('priorityPositionInput').value, 10);
            if (!pos || pos < 1) {
                alert('Vui lòng nhập vị trí hợp lệ (>= 1).');
                return;
            }
            payload.position = pos;
        }

        sendPrioritizeRequest(selectedPriorityOrderId, payload, null);
    }
</script>
@endpush
@endsection
