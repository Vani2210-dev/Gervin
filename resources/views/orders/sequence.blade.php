@extends('layout.layout')
@php
    $title    = 'Sắp xếp đơn hàng & Tiến độ';
    $subTitle = 'Theo dõi tiến độ sản xuất chi tiết theo ngày và công đoạn';

    // Tính toán số liệu thống kê tổng thể
    $grandTotalPlates = 0;
    $grandTotalCnc = 0;
    $grandTotalDay1 = 0;
    $grandTotalInProd = 0;
    $grandTotalDay2 = 0;
    $grandTotalRemaining = 0;
    $totalSuppliesCount = 0;

    foreach ($groupedSupplies as $dateGroup) {
        foreach ($dateGroup['supplies'] as $item) {
            $grandTotalPlates += $item['totalCount'];
            $grandTotalCnc += $item['cncCount'];
            $grandTotalDay1 += $item['day1Count'];
            $grandTotalInProd += $item['inProductionCount'];
            $grandTotalDay2 += $item['day2Count'];
            $grandTotalRemaining += $item['remainingCount'];
            $totalSuppliesCount++;
        }
    }

    $grandTotalCompleted = $grandTotalDay1 + $grandTotalDay2;
    $completionRate = $grandTotalPlates > 0 ? round(($grandTotalCompleted / $grandTotalPlates) * 100, 1) : 0;
@endphp

@section('content')

{{-- KHỐI KPI TỔNG QUAN TIẾN ĐỘ (MINI STATS) --}}
<div class="mb-4" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px;">
    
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
            <x-date-filter :action="route('orders.sequence')" :preset="$datePreset ?? 'this_month'" :startDate="$startDate ?? null" :endDate="$endDate ?? null" />

            {{-- Quick Filter Pills --}}
            <div class="flex items-center gap-1 bg-neutral-100 p-1 rounded-xl">
                <a href="{{ route('orders.sequence', request()->except(['completion_status', 'page'])) }}" 
                    class="px-3 py-1 rounded-lg text-xs font-semibold transition {{ empty($completionStatus) ? 'bg-white text-primary-600 shadow-sm' : 'text-neutral-600 hover:text-neutral-900' }}">
                    Tất cả
                </a>
                <a href="{{ route('orders.sequence', array_merge(request()->except(['page']), ['completion_status' => 'uncompleted'])) }}" 
                    class="px-3 py-1 rounded-lg text-xs font-semibold transition {{ $completionStatus === 'uncompleted' ? 'bg-white text-warning-700 shadow-sm' : 'text-neutral-600 hover:text-neutral-900' }}">
                    Đang làm
                </a>
                <a href="{{ route('orders.sequence', array_merge(request()->except(['page']), ['completion_status' => 'completed'])) }}" 
                    class="px-3 py-1 rounded-lg text-xs font-semibold transition {{ $completionStatus === 'completed' ? 'bg-white text-success-700 shadow-sm' : 'text-neutral-600 hover:text-neutral-900' }}">
                    Đã xong
                </a>
            </div>
        </div>

        {{-- Bên phải: Nút xuất Excel & Xóa lọc --}}
        <div class="flex items-center gap-2">
            @if(!empty($completionStatus) || !empty($date) || !empty($search) || ($datePreset ?? '') !== 'this_month')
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
            <table class="table bordered-table sm-table mb-0 w-full min-w-full" id="sequenceTable">
                <thead>
                    <tr class="bg-neutral-50/90 text-neutral-700 border-b border-neutral-200 whitespace-nowrap">
                        <th class="w-12 text-center py-2 px-2 text-xs font-bold uppercase tracking-wider text-neutral-600 whitespace-nowrap">STT</th>
                        <th class="text-left py-2 px-4 text-xs font-bold uppercase tracking-wider text-neutral-600 whitespace-nowrap">Khách hàng</th>
                        <th class="text-center py-2 px-3 text-xs font-bold uppercase tracking-wider text-neutral-600 whitespace-nowrap">Mã đơn</th>
                        <th class="text-left py-2 px-4 text-xs font-bold uppercase tracking-wider text-neutral-600 whitespace-nowrap">Mã màu / Vật tư</th>
                        <th class="text-center py-2 px-3 text-xs font-bold uppercase tracking-wider text-neutral-600 whitespace-nowrap">Tổng tấm</th>
                        <th class="text-center py-2 px-3 text-xs font-bold uppercase tracking-wider text-neutral-600 whitespace-nowrap">Kính / CNC</th>
                        <th class="text-center py-2 px-3 text-xs font-bold uppercase tracking-wider text-amber-700 bg-amber-50/60 whitespace-nowrap">Đã xong N-1</th>
                        <th class="text-center py-2 px-3 text-xs font-bold uppercase tracking-wider text-blue-700 bg-blue-50/60 whitespace-nowrap">Đang sản xuất</th>
                        <th class="text-center py-2 px-3 text-xs font-bold uppercase tracking-wider text-emerald-700 bg-emerald-50/60 whitespace-nowrap">Đã xong N</th>
                        <th class="text-center py-2 px-3 text-xs font-bold uppercase tracking-wider text-rose-700 bg-rose-50/60 whitespace-nowrap">Còn lại</th>
                        <th class="text-center py-2 px-3 text-xs font-bold uppercase tracking-wider text-neutral-600 whitespace-nowrap">Thời gian chốt</th>
                        <th class="text-center py-2 px-3 text-xs font-bold uppercase tracking-wider text-neutral-600 whitespace-nowrap">Ngày hẹn</th>
                        <th class="text-center py-2 px-4 text-xs font-bold uppercase tracking-wider text-neutral-600 whitespace-nowrap">Hạn giao (Deadline)</th>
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
                        @endphp

                        {{-- Tiêu đề Banner theo Ngày --}}
                        <tr style="background: linear-gradient(90deg, #f1f5f9 0%, #f8fafc 100%);" class="whitespace-nowrap">
                            <td colspan="13" class="py-2 px-4 border-y border-neutral-200 text-left">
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

                                $isOrderDone = ($item['remainingCount'] == 0 && $item['totalCount'] > 0);
                                $isOverdue = ($order->deadline instanceof \Carbon\CarbonInterface) && $order->deadline->isPast() && !$isOrderDone;
                            @endphp
                            <tr class="hover:bg-neutral-50/70 transition-colors {{ $isOrderDone ? 'bg-success-50/10' : '' }} whitespace-nowrap">
                                {{-- STT --}}
                                <td class="text-center py-2 px-2 text-xs font-semibold text-neutral-400 whitespace-nowrap">
                                    {{ $itemIndex + 1 }}
                                </td>

                                {{-- Khách hàng --}}
                                <td class="py-2 px-4 text-xs font-semibold text-neutral-800 whitespace-nowrap">
                                    <div class="flex items-center gap-2">
                                        <div class="w-6 h-6 rounded-full bg-neutral-100 text-neutral-600 flex items-center justify-center text-xs font-bold uppercase shrink-0">
                                            {{ mb_substr($order->customer_name ?? 'K', 0, 1) }}
                                        </div>
                                        <span>{{ $order->customer_name }}</span>
                                    </div>
                                </td>

                                {{-- Mã đơn --}}
                                <td class="text-center py-2 px-3 whitespace-nowrap">
                                    <div class="flex flex-col items-center gap-1">
                                        <a href="{{ route('orders.show', $order->id) }}" class="text-xs font-bold text-primary-600 hover:underline">
                                            {{ $order->order_code }}
                                        </a>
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
                                        <span class="px-2 py-1 rounded text-[10px] font-bold {{ $typeBadgeClass }}">
                                            {{ $typeLabel }}
                                        </span>
                                    </div>
                                </td>

                                {{-- Mã màu / Vật tư --}}
                                <td class="py-2 px-4 text-xs whitespace-nowrap">
                                    <div class="flex flex-col gap-1">
                                        <div class="flex items-center gap-2">
                                            <span class="font-mono font-semibold text-neutral-800 bg-neutral-100 px-2 py-1 rounded-md border border-neutral-200 inline-block w-fit">
                                                {{ $supply->order_supply_code ?? '—' }}
                                            </span>
                                            @if(($supply->inventory_action ?? '') === 'subtract')
                                                <span class="text-[10px] font-bold text-rose-700 bg-rose-50 px-2 py-1 rounded border border-rose-200" title="Trừ kho khi ép">Trừ kho</span>
                                            @elseif(($supply->inventory_action ?? '') === 'add')
                                                @php
                                                    $isNK = str_contains(mb_strtolower($order->customer_name ?? ''), 'nhập kho') || str_contains(mb_strtolower($order->customer_name ?? ''), 'nhap kho');
                                                @endphp
                                                @if($isNK)
                                                    <span class="text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-1 rounded border border-emerald-200" title="Thêm kho khi ép">Thêm kho</span>
                                                @endif
                                            @endif
                                        </div>
                                        @if(!empty($supply->supply_name))
                                            <span class="text-neutral-500 text-xs block truncate max-w-xs">{{ $supply->supply_name }}</span>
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
                            <td colspan="3" class="text-right py-2 px-4 text-xs font-semibold text-neutral-500">
                                Tiến độ ngày: {{ $totalPlates > 0 ? round((($totalDay1 + $totalDay2) / $totalPlates) * 100, 1) : 0 }}%
                            </td>
                        </tr>

                    @empty
                        <tr>
                            <td colspan="13" class="text-center py-12 text-neutral-400">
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
                        <td colspan="3" class="text-right py-3 px-4 text-neutral-300 font-semibold">
                            Tỷ lệ hoàn thành tổng thể: <strong class="text-emerald-400 font-bold text-sm">{{ $completionRate }}%</strong>
                        </td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>
</div>

@endsection
