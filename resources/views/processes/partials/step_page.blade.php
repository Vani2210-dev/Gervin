@if(!empty($stepDescription))
    <div class="hidden sm:block -mt-4 mb-4">
        <p class="text-sm text-neutral-500 dark:text-neutral-400">{{ $stepDescription }}</p>
    </div>
@endif

@include('processes.partials.history_overview', [
    'stepConfig'     => $stepConfig,
    'orderSummaries' => $orderSummaries,
    'summaryStats'   => $summaryStats ?? [],
    'scanStatus'     => $scanStatus ?? 'all',
    'perPage'        => $perPage,
    'search'         => $search,
    'emptyText'      => $emptyText ?? 'Chưa có đơn hàng nào ở công đoạn này.',
])

@include('processes.partials.scan_order_modal', ['stepConfig' => $stepConfig])

@if(in_array($stepConfig['step'] ?? '', ['pressing', 'plate-export', 'cnc', 'cnc-don', 'cnc-doi'], true))
    @include('processes.partials.daily_inventory_modal', ['stepConfig' => $stepConfig])
@endif
