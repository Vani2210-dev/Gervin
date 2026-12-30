@php
    $totalPlates = $productionStats['total_plates'] ?? 0;
    $notStartedPlates = $productionStats['not_started_plates'] ?? 0;
    $inProductionPlates = $productionStats['in_production_plates'] ?? 0;
    $packedPlates = $productionStats['packed_plates'] ?? 0;
    $deliveredPlates = $productionStats['delivered_plates'] ?? 0;
    $totalPackages = $productionStats['total_packages'] ?? 0;
    $completedPackages = $productionStats['completed_packages'] ?? 0;

    $orderedSupplies = $order->supplies;
    if (!empty($focusSupplyId)) {
        $orderedSupplies = $order->supplies
            ->sortByDesc(fn ($s) => (int) $s->id === (int) $focusSupplyId ? 1 : 0)
            ->values();
    }
@endphp

<div class="space-y-4">
    {{-- Thống kê tổng quan tiến độ các tấm --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="rounded-xl border border-neutral-200 bg-neutral-50/70 p-3 flex items-center justify-between">
            <div>
                <div class="text-[11px] font-semibold text-neutral-500 uppercase">Chưa sản xuất</div>
                <div class="text-base font-extrabold text-neutral-800 mt-0.5">{{ $notStartedPlates }} <span class="text-xs font-medium text-neutral-500">/ {{ $totalPlates }} tấm</span></div>
            </div>
            <span class="w-8 h-8 rounded-lg bg-neutral-200/70 text-neutral-600 flex items-center justify-center">
                <iconify-icon icon="lucide:clock" class="text-base"></iconify-icon>
            </span>
        </div>

        <div class="rounded-xl border border-blue-200 bg-blue-50/60 p-3 flex items-center justify-between">
            <div>
                <div class="text-[11px] font-semibold text-blue-700 uppercase">Đang sản xuất</div>
                <div class="text-base font-extrabold text-blue-700 mt-0.5">{{ $inProductionPlates }} <span class="text-xs font-medium text-blue-500">/ {{ $totalPlates }} tấm</span></div>
            </div>
            <span class="w-8 h-8 rounded-lg bg-blue-100 text-blue-600 flex items-center justify-center">
                <iconify-icon icon="lucide:hammer" class="text-base"></iconify-icon>
            </span>
        </div>

        <div class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-3 flex items-center justify-between">
            <div>
                <div class="text-[11px] font-semibold text-emerald-700 uppercase">Đã đóng gói</div>
                <div class="text-base font-extrabold text-emerald-700 mt-0.5">{{ $packedPlates }} <span class="text-xs font-medium text-emerald-500">/ {{ $totalPlates }} ({{ $totalPackages }} kiện)</span></div>
            </div>
            <span class="w-8 h-8 rounded-lg bg-emerald-100 text-emerald-600 flex items-center justify-center">
                <iconify-icon icon="lucide:package-check" class="text-base"></iconify-icon>
            </span>
        </div>

        <div class="rounded-xl border border-teal-200 bg-teal-50/60 p-3 flex items-center justify-between">
            <div>
                <div class="text-[11px] font-semibold text-teal-700 uppercase">Khách đã nhận</div>
                <div class="text-base font-extrabold text-teal-700 mt-0.5">{{ $deliveredPlates }} <span class="text-xs font-medium text-teal-500">/ {{ $totalPlates }} ({{ $completedPackages }}/{{ $totalPackages }} kiện)</span></div>
            </div>
            <span class="w-8 h-8 rounded-lg bg-teal-100 text-teal-600 flex items-center justify-center">
                <iconify-icon icon="lucide:truck" class="text-base"></iconify-icon>
            </span>
        </div>
    </div>

    {{-- Danh sách từng vật tư và bảng chi tiết các tấm + các công đoạn --}}
    @forelse($orderedSupplies as $supply)
        @php
            $showSupplyType = $supply->resolveSupplyType($order->type);
            $isFocused = !empty($focusSupplyId) && (int) $focusSupplyId === (int) $supply->id;
        @endphp
        <div class="rounded-xl border {{ $isFocused ? 'border-primary-300 ring-1 ring-primary-200' : 'border-neutral-200' }} bg-white overflow-hidden shadow-2xs">
            <div class="px-4 py-2.5 border-b border-neutral-200 bg-neutral-50/80 flex items-center justify-between gap-2 flex-wrap">
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="text-xs font-bold text-neutral-800">
                        Vật tư: {{ $supply->order_supply_code ? '[' . $supply->order_supply_code . '] ' : '' }}{{ $supply->supply_name ?: '—' }}
                    </span>
                    @if($isFocused)
                        <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-primary-50 text-primary-700 border border-primary-200">Đang xem</span>
                    @endif
                    @if(($supply->inventory_action ?? '') === 'subtract')
                        <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">Trừ kho</span>
                    @elseif(($supply->inventory_action ?? '') === 'add' && ($order->isNhapKho() || str_contains(mb_strtolower($order->customer_name ?? ''), 'nhập kho') || str_contains(mb_strtolower($order->customer_name ?? ''), 'nhap kho')))
                        <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">Thêm kho</span>
                    @endif
                </div>
                @if($supply->quantity)
                    <span class="text-xs font-semibold bg-white border border-neutral-200 px-2.5 py-0.5 rounded-lg text-neutral-700">
                        SL: {{ floatval($supply->quantity) == intval($supply->quantity) ? number_format($supply->quantity, 0, ',', '.') : number_format($supply->quantity, 2, ',', '.') }}
                    </span>
                @endif
            </div>

            <div class="p-3">
                @if($showSupplyType === 'min_late')
                    @include('orders._plate_progress_table', [
                        'items' => $supply->minLateItems,
                        'codeLabel' => 'Mã tấm',
                        'packageItemsMap' => $packageItemsMap,
                    ])
                @elseif($showSupplyType === 'glass')
                    @if($supply->supply_name === 'Phụ kiện')
                        <div class="text-xs text-neutral-500 py-2 px-1">Đơn phụ kiện không theo dõi mã tấm.</div>
                    @else
                        @include('orders._plate_progress_table', [
                            'items' => $supply->glassItems,
                            'codeLabel' => 'Mã cánh',
                            'packageItemsMap' => $packageItemsMap,
                        ])
                    @endif
                @else
                    @include('orders._plate_progress_table', [
                        'items' => $supply->items,
                        'codeLabel' => 'Mã tấm',
                        'packageItemsMap' => $packageItemsMap,
                    ])
                @endif
            </div>
        </div>
    @empty
        <div class="rounded-xl border border-neutral-200 bg-neutral-50 py-8 text-center text-xs text-neutral-500">
            Đơn hàng chưa có danh sách vật tư / tấm.
        </div>
    @endforelse
</div>
