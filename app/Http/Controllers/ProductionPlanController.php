<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Traits\HasDateFilter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ProductionPlanController extends Controller
{
    use HasDateFilter;

    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware(function ($request, $next) {
            $user = auth()->user();
            if (! $user || (! $user->can('view sequence') && ! $user->can('view order') && ! $user->hasRole('Admin'))) {
                abort(403, 'Bạn không có quyền truy cập kế hoạch sản xuất.');
            }
            return $next($request);
        })->only(['index']);

        $this->middleware(function ($request, $next) {
            $user = auth()->user();
            if (! $user || (! $user->can('view sequence') && ! $user->can('edit order') && ! $user->hasRole('Admin'))) {
                abort(403, 'Bạn không có quyền chỉnh sửa ưu tiên đơn hàng.');
            }
            return $next($request);
        })->only(['prioritize']);
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $dateFilter = $this->getDateFilterParams($request);
        $search = trim((string) $request->input('search', ''));
        $orderType = trim((string) $request->input('type', ''));
        $completionStatus = trim((string) $request->input('completion_status', ''));
        $perPage = (int) $request->input('per_page', 50);
        if (! in_array($perPage, [30, 50, 100, 200], true)) {
            $perPage = 50;
        }

        $hasPriorityColumn = Schema::hasColumn('orders', 'production_priority');

        $sortedRows = $this->buildPlanRows(
            user: $user,
            search: $search,
            orderType: $orderType,
            completionStatus: $completionStatus,
            dateFilter: $dateFilter,
            onlyIncomplete: false,
            hasPriorityColumn: $hasPriorityColumn,
        );

        // Đánh STT riêng cho các đơn chưa hoàn thành để tiện sửa vị trí ưu tiên
        $activePosition = 0;
        $totalActiveCount = $sortedRows->where('is_completed', false)->count();
        $sortedRows = $sortedRows->map(function (array $row) use (&$activePosition) {
            if (! $row['is_completed']) {
                $activePosition++;
                $row['plan_position'] = $activePosition;
            } else {
                $row['plan_position'] = null;
            }
            return $row;
        })->values();

        $stats = [
            'active_orders'      => $totalActiveCount,
            'prioritized_orders' => $sortedRows->where('is_completed', false)->where('priority', '>', 0)->count(),
            'remaining_plates'   => $sortedRows->where('is_completed', false)->sum('remaining_plates'),
            'completed_orders'   => $sortedRows->where('is_completed', true)->count(),
        ];

        $page = max(1, (int) $request->input('page', 1));
        $paginatedRows = new LengthAwarePaginator(
            $sortedRows->forPage($page, $perPage)->values(),
            $sortedRows->count(),
            $perPage,
            $page,
            [
                'path'  => $request->url(),
                'query' => $request->query(),
            ]
        );

        return view('orders.production_plan', [
            'rows'             => $paginatedRows,
            'stats'            => $stats,
            'search'           => $search,
            'orderType'        => $orderType,
            'completionStatus' => $completionStatus,
            'perPage'          => $perPage,
            'totalActiveCount' => $totalActiveCount,
        ]);
    }

    public function prioritize(Request $request, Order $order)
    {
        if (! Schema::hasColumn('orders', 'production_priority')) {
            $message = 'Hệ thống chưa cập nhật cột production_priority (cần chạy php artisan migrate).';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }
            return back()->with('error', $message);
        }

        $validated = $request->validate([
            'action'   => 'nullable|in:top,position,clear',
            'position' => 'nullable|integer|min:1',
        ]);

        $action = $validated['action'] ?? 'top';

        $singleRow = $this->buildPlanRows(
            user: null,
            search: '',
            orderType: '',
            completionStatus: '',
            dateFilter: [],
            onlyIncomplete: false,
            hasPriorityColumn: true,
            onlyOrderId: (int) $order->id,
        )->first();

        $isCompleted = $singleRow ? (bool) $singleRow['is_completed'] : ($order->status === 'completed');

        if ($action !== 'clear' && $isCompleted) {
            $message = 'Đơn hàng đã hoàn thành, không thể đưa lên ưu tiên.';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }
            return back()->with('error', $message);
        }

        $message = '';

        if ($action === 'clear') {
            $order->update(['production_priority' => 0]);
            $message = "Đã bỏ ưu tiên cho đơn {$order->order_code}, đơn quay về sắp xếp theo hạn giao.";
        } elseif ($action === 'position' && ! empty($validated['position'])) {
            $targetPosition = (int) $validated['position'];

            DB::transaction(function () use ($order, $targetPosition) {
                $sortedActive = $this->buildPlanRows(
                    user: null,
                    search: '',
                    orderType: '',
                    completionStatus: 'uncompleted',
                    dateFilter: [],
                    onlyIncomplete: true,
                    hasPriorityColumn: true,
                )->values();

                $reordered = $sortedActive->reject(fn (array $row) => (int) $row['order']->id === (int) $order->id)->values();

                $targetIdx = max(0, min($targetPosition - 1, $reordered->count()));
                $before = $reordered->slice(0, $targetIdx)->values();
                $after = $reordered->slice($targetIdx)->values();
                $finalList = $before->concat([[
                    'order'    => (object) ['id' => (int) $order->id],
                    'priority' => (int) ($order->production_priority ?? 0),
                ]])->concat($after)->values();

                $lastPrioritizedIdx = $targetIdx;
                foreach ($finalList as $idx => $item) {
                    if ($idx > $lastPrioritizedIdx && ((int) ($item['priority'] ?? 0)) > 0) {
                        $lastPrioritizedIdx = $idx;
                    }
                }

                $total = $finalList->count();
                foreach ($finalList as $idx => $item) {
                    $newPriority = $idx <= $lastPrioritizedIdx ? (($total - $idx) * 10) : 0;
                    Order::where('id', $item['order']->id)->update(['production_priority' => $newPriority]);
                }
            });

            $message = "Đã cập nhật đơn {$order->order_code} vào vị trí ưu tiên #{$targetPosition}.";
        } else {
            $maxPriority = (int) Order::whereNotIn('status', ['draft', 'cancelled', 'completed'])->max('production_priority');
            $order->update(['production_priority' => $maxPriority + 10]);
            $message = "Đã đưa đơn {$order->order_code} lên đầu kế hoạch sản xuất.";
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Truy vấn kế hoạch sản xuất bằng Query Builder + chunkById để tiết kiệm RAM, tránh OOM khi dữ liệu lớn.
     */
    private function buildPlanRows(
        $user,
        string $search,
        string $orderType,
        string $completionStatus,
        array $dateFilter,
        bool $onlyIncomplete,
        bool $hasPriorityColumn,
        ?int $onlyOrderId = null,
    ): Collection {
        $query = DB::table('orders as o')
            ->whereNotIn('o.status', $onlyIncomplete ? ['draft', 'cancelled', 'completed'] : ['draft', 'cancelled'])
            ->whereExists(function ($q) {
                $q->selectRaw('1')
                    ->from('order_supplies as os')
                    ->whereColumn('os.order_id', 'o.id');
            });

        if ($onlyOrderId !== null) {
            $query->where('o.id', $onlyOrderId);
        }

        if ($user && ! $user->canViewAllMarketGroups()) {
            $userMarketGroupIds = $user->marketGroups()->pluck('market_groups.id')->all();
            $query->leftJoin('customers as c', 'o.customer_id', '=', 'c.id')
                ->whereNotNull('c.id')
                ->where(function ($uq) use ($userMarketGroupIds) {
                    $uq->whereIn(DB::raw("UPPER(COALESCE(c.customer_code, ''))"), ['NK', 'NHAPKHO'])
                        ->orWhereIn(DB::raw("LOWER(TRIM(COALESCE(c.name, '')))"), ['nhập kho', 'nhap kho']);
                    if (! empty($userMarketGroupIds)) {
                        $uq->orWhereIn('c.market_group_id', $userMarketGroupIds)
                           ->orWhereExists(function ($sub) use ($userMarketGroupIds) {
                               $sub->select(DB::raw(1))
                                   ->from('customer_market_group as cmg')
                                   ->whereColumn('cmg.customer_id', 'c.id')
                                   ->whereIn('cmg.market_group_id', $userMarketGroupIds);
                           });
                    }
                });
        }

        if ($orderType !== '') {
            $query->where('o.type', $orderType);
        }

        if (! empty($dateFilter['start_date']) && ! empty($dateFilter['end_date'])) {
            if ($dateFilter['start_date'] === $dateFilter['end_date']) {
                $query->whereDate('o.order_date', $dateFilter['start_date']);
            } else {
                $query->whereDate('o.order_date', '>=', $dateFilter['start_date'])
                    ->whereDate('o.order_date', '<=', $dateFilter['end_date']);
            }
        } elseif (! empty($dateFilter['start_date'])) {
            $query->whereDate('o.order_date', '>=', $dateFilter['start_date']);
        } elseif (! empty($dateFilter['end_date'])) {
            $query->whereDate('o.order_date', '<=', $dateFilter['end_date']);
        }

        $selectCols = [
            'o.id',
            'o.order_code',
            'o.type',
            'o.customer_name',
            'o.phone',
            'o.notes',
            'o.status',
            'o.order_date',
            'o.deadline',
            'o.created_at',
            'o.updated_at',
            $hasPriorityColumn ? 'o.production_priority' : DB::raw('0 as production_priority'),
        ];

        $rawOrders = $query->select($selectCols)->get();
        if ($rawOrders->isEmpty()) {
            return collect();
        }

        $matchedOrders = collect();
        $acrylicOrderIds = [];
        $minLateOrderIds = [];
        $glassOrderIds = [];
        $allowedOrderLookup = [];

        $needle = $search !== '' ? mb_strtolower($search) : '';
        foreach ($rawOrders as $row) {
            if ($needle !== '') {
                $haystack = mb_strtolower(implode(' ', [
                    $row->order_code ?? '',
                    $row->customer_name ?? '',
                    $row->notes ?? '',
                    $row->phone ?? '',
                ]));
                if (! str_contains($haystack, $needle)) {
                    continue;
                }
            }

            $orderId = (int) $row->id;
            $orderObj = (object) [
                'id'                  => $orderId,
                'order_code'          => $row->order_code,
                'type'                => $row->type,
                'customer_name'       => $row->customer_name,
                'notes'               => $row->notes,
                'status'              => $row->status,
                'production_priority' => (int) ($row->production_priority ?? 0),
                'order_date'          => $this->parseCarbonSafe($row->order_date),
                'deadline'            => $this->parseCarbonSafe($row->deadline),
                'created_at'          => $this->parseCarbonSafe($row->created_at),
                'updated_at'          => $this->parseCarbonSafe($row->updated_at),
            ];

            $matchedOrders->push($orderObj);
            $allowedOrderLookup[$orderId] = true;

            if ($row->type === 'glass') {
                $glassOrderIds[] = $orderId;
            } elseif (in_array($row->type, ['min_late', 'min_late_bm', 'Flywood', 'lic'], true)) {
                $minLateOrderIds[] = $orderId;
            } else {
                $acrylicOrderIds[] = $orderId;
            }
        }

        if ($matchedOrders->isEmpty()) {
            return collect();
        }

        $totalPlatesMap = [];
        $completedPlatesMap = [];
        $inProductionPlatesMap = [];

        $this->aggregateTotalsForOrders(
            $acrylicOrderIds,
            'acrylic_order_items',
            'SUM(COALESCE(i.quantity, 0))',
            $totalPlatesMap
        );
        $this->aggregateTotalsForOrders(
            $minLateOrderIds,
            'min_late_order_items',
            'SUM(COALESCE(i.quantity, 0))',
            $totalPlatesMap
        );
        $this->aggregateTotalsForOrders(
            $glassOrderIds,
            'glass_order_items',
            'SUM(COALESCE(i.wing_quantity, 0))',
            $totalPlatesMap
        );

        $this->aggregatePlateProgress(
            $acrylicOrderIds,
            $allowedOrderLookup,
            'acrylic_order_item_codes',
            'acrylic_order_items',
            'acrylic_order_item_id',
            $completedPlatesMap,
            $inProductionPlatesMap
        );
        $this->aggregatePlateProgress(
            $minLateOrderIds,
            $allowedOrderLookup,
            'min_late_order_item_codes',
            'min_late_order_items',
            'min_late_order_item_id',
            $completedPlatesMap,
            $inProductionPlatesMap
        );
        $this->aggregatePlateProgress(
            $glassOrderIds,
            $allowedOrderLookup,
            'glass_order_item_codes',
            'glass_order_items',
            'glass_order_item_id',
            $completedPlatesMap,
            $inProductionPlatesMap
        );

        $allRows = collect();
        foreach ($matchedOrders as $order) {
            $orderId = $order->id;
            $totalPlates = (int) ($totalPlatesMap[$orderId] ?? 0);
            $completedPlates = (int) ($completedPlatesMap[$orderId] ?? 0);
            $inProductionPlates = (int) ($inProductionPlatesMap[$orderId] ?? 0);

            $isOrderCompletedStatus = ($order->status === 'completed');
            if ($isOrderCompletedStatus && $totalPlates > 0) {
                $completedPlates = $totalPlates;
                $inProductionPlates = 0;
            }

            $remainingPlates = max(0, $totalPlates - $completedPlates);
            $isCompleted = $isOrderCompletedStatus || ($totalPlates > 0 && $remainingPlates === 0);
            $progressPercent = $totalPlates > 0
                ? (int) min(100, round(($completedPlates / $totalPlates) * 100))
                : ($isCompleted ? 100 : 0);

            if ($completionStatus === 'uncompleted' && $isCompleted) {
                continue;
            }
            if ($completionStatus === 'completed' && ! $isCompleted) {
                continue;
            }

            $allRows->push([
                'order'                => $order,
                'priority'             => (int) $order->production_priority,
                'total_plates'         => $totalPlates,
                'completed_plates'     => $completedPlates,
                'in_production_plates' => $inProductionPlates,
                'remaining_plates'     => $remainingPlates,
                'progress_percent'     => $progressPercent,
                'is_completed'         => $isCompleted,
            ]);
        }

        return $this->sortPlanRows($allRows);
    }

    private function aggregateTotalsForOrders(
        array $orderIds,
        string $itemTable,
        string $sumExpression,
        array &$totalPlatesMap
    ): void {
        if (empty($orderIds)) {
            return;
        }

        foreach (array_chunk($orderIds, 500) as $idChunk) {
            $rows = DB::table($itemTable . ' as i')
                ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                ->whereIn('s.order_id', $idChunk)
                ->groupBy('s.order_id')
                ->selectRaw('s.order_id, ' . $sumExpression . ' as total_qty')
                ->get();

            foreach ($rows as $r) {
                $oid = (int) $r->order_id;
                $totalPlatesMap[$oid] = (int) ($totalPlatesMap[$oid] ?? 0) + (int) $r->total_qty;
            }
        }
    }

    private function aggregatePlateProgress(
        array $typedOrderIds,
        array $allowedOrderLookup,
        string $codeTable,
        string $itemTable,
        string $fkColumn,
        array &$completedPlatesMap,
        array &$inProductionPlatesMap
    ): void {
        if (empty($typedOrderIds)) {
            return;
        }

        $orderFilterMap = array_flip($typedOrderIds);

        $processRows = function ($rows) use ($orderFilterMap, $allowedOrderLookup, &$completedPlatesMap, &$inProductionPlatesMap) {
            foreach ($rows as $row) {
                $orderId = (int) $row->order_id;
                if (! isset($orderFilterMap[$orderId]) || ! isset($allowedOrderLookup[$orderId])) {
                    continue;
                }

                $statusLogs = json_decode((string) $row->status, true);
                if (! is_array($statusLogs)) {
                    continue;
                }

                $isPlateDone = false;
                $hasStarted = false;

                foreach ($statusLogs as $log) {
                    if (! is_array($log)) {
                        continue;
                    }
                    $action = mb_strtolower((string) ($log['action'] ?? ''));
                    if (
                        $action === 'hoàn thành qc'
                        || $action === 'hoàn thành làm đẹp'
                        || str_contains($action, 'đóng gói')
                        || str_contains($action, 'giao hàng')
                        || str_contains($action, 'đã nhận')
                        || str_contains($action, 'hoàn thành giao')
                    ) {
                        $isPlateDone = true;
                    }
                    if (
                        str_contains($action, 'ép')
                        || str_contains($action, 'cnc')
                        || str_contains($action, 'dán')
                        || str_contains($action, 'cắt')
                        || str_contains($action, 'làm đẹp')
                        || str_contains($action, 'lỗi')
                    ) {
                        $hasStarted = true;
                    }
                }

                if ($isPlateDone) {
                    $completedPlatesMap[$orderId] = (int) ($completedPlatesMap[$orderId] ?? 0) + 1;
                } elseif ($hasStarted) {
                    $inProductionPlatesMap[$orderId] = (int) ($inProductionPlatesMap[$orderId] ?? 0) + 1;
                }
            }
        };

        if (count($typedOrderIds) <= 500) {
            DB::table($codeTable . ' as c')
                ->join($itemTable . ' as i', 'c.' . $fkColumn, '=', 'i.id')
                ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                ->whereIn('s.order_id', $typedOrderIds)
                ->whereNotNull('c.status')
                ->where('c.status', '!=', '[]')
                ->select(['c.id as code_pk', 's.order_id', 'c.status'])
                ->orderBy('c.id')
                ->chunkById(2000, $processRows, 'c.id', 'code_pk');
        } else {
            DB::table($codeTable . ' as c')
                ->join($itemTable . ' as i', 'c.' . $fkColumn, '=', 'i.id')
                ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                ->whereNotNull('c.status')
                ->where('c.status', '!=', '[]')
                ->select(['c.id as code_pk', 's.order_id', 'c.status'])
                ->orderBy('c.id')
                ->chunkById(2000, $processRows, 'c.id', 'code_pk');
        }
    }

    private function parseCarbonSafe($value): ?Carbon
    {
        if (empty($value) || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') {
            return null;
        }
        try {
            return $value instanceof Carbon ? $value : Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function sortPlanRows(Collection $rows): Collection
    {
        return $rows->sort(function (array $a, array $b) {
            // 1. Đơn chưa hoàn thành đứng trên, đơn hoàn thành rơi xuống dưới
            if ($a['is_completed'] !== $b['is_completed']) {
                return $a['is_completed'] ? 1 : -1;
            }

            $orderA = $a['order'];
            $orderB = $b['order'];

            // 2. Trong nhóm đã hoàn thành: mới hoàn thành/cập nhật lên đầu nhóm dưới
            if ($a['is_completed']) {
                $updA = $orderA->updated_at?->timestamp ?? 0;
                $updB = $orderB->updated_at?->timestamp ?? 0;
                if ($updA !== $updB) {
                    return $updB <=> $updA;
                }
                return $orderB->id <=> $orderA->id;
            }

            // 3. Trong nhóm chưa hoàn thành: ưu tiên cao lên đầu
            if ($a['priority'] !== $b['priority']) {
                return $b['priority'] <=> $a['priority'];
            }

            // 4. Hạn giao sớm hơn đứng trước (không có hạn giao xuống sau)
            $deadA = $orderA->deadline?->timestamp ?? PHP_INT_MAX;
            $deadB = $orderB->deadline?->timestamp ?? PHP_INT_MAX;
            if ($deadA !== $deadB) {
                return $deadA <=> $deadB;
            }

            // 5. Ngày chốt đơn / ngày tạo cũ hơn đứng trước
            $dateA = ($orderA->order_date ?? $orderA->created_at)?->timestamp ?? PHP_INT_MAX;
            $dateB = ($orderB->order_date ?? $orderB->created_at)?->timestamp ?? PHP_INT_MAX;
            if ($dateA !== $dateB) {
                return $dateA <=> $dateB;
            }

            return $orderA->id <=> $orderB->id;
        })->values();
    }
}
