<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Traits\HasDateFilter;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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

        $query = Order::with([
            'customer.users',
            'supplies.items.codes',
            'supplies.minLateItems.codes',
            'supplies.glassItems.codes',
        ])
            ->whereNotIn('status', ['draft', 'cancelled'])
            ->whereHas('supplies');

        if ($user && ! $user->canViewAllMarketGroups()) {
            $userMarketGroupIds = $user->marketGroups()->pluck('market_groups.id');
            $query->whereHas('customer', function ($uq) use ($user, $userMarketGroupIds) {
                $uq->where('users.id', $user->id)
                    ->orWhereIn('market_group_id', $userMarketGroupIds);
            });
        }

        if ($orderType !== '') {
            $query->where('type', $orderType);
        }

        if (! empty($dateFilter['start_date']) || ! empty($dateFilter['end_date'])) {
            $this->applyDateFilter($query, $request, 'order_date');
        }

        $orders = $query->get();

        $allRows = collect();
        foreach ($orders as $order) {
            if ($user && ! $user->canViewAllMarketGroups()) {
                if (! $order->customer || ! $order->customer->isAccessibleBy($user)) {
                    continue;
                }
            }

            if ($search !== '') {
                $needle = mb_strtolower($search);
                $haystack = mb_strtolower(implode(' ', [
                    $order->order_code ?? '',
                    $order->customer_name ?? '',
                    $order->notes ?? '',
                    $order->phone ?? '',
                ]));
                if (! str_contains($haystack, $needle)) {
                    continue;
                }
            }

            $metrics = $this->buildOrderProductionMetrics($order);

            if ($completionStatus === 'uncompleted' && $metrics['is_completed']) {
                continue;
            }
            if ($completionStatus === 'completed' && ! $metrics['is_completed']) {
                continue;
            }

            $allRows->push($metrics);
        }

        $sortedRows = $this->sortPlanRows($allRows);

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
            'active_orders' => $totalActiveCount,
            'prioritized_orders' => $sortedRows->where('is_completed', false)->where('priority', '>', 0)->count(),
            'remaining_plates' => $sortedRows->where('is_completed', false)->sum('remaining_plates'),
            'completed_orders' => $sortedRows->where('is_completed', true)->count(),
        ];

        return view('orders.production_plan', [
            'rows' => $sortedRows,
            'stats' => $stats,
            'search' => $search,
            'orderType' => $orderType,
            'completionStatus' => $completionStatus,
            'totalActiveCount' => $totalActiveCount,
        ]);
    }

    public function prioritize(Request $request, Order $order)
    {
        $validated = $request->validate([
            'action' => 'nullable|in:top,position,clear',
            'position' => 'nullable|integer|min:1',
        ]);

        $action = $validated['action'] ?? 'top';

        $order->loadMissing([
            'supplies.items.codes',
            'supplies.minLateItems.codes',
            'supplies.glassItems.codes',
        ]);
        $metrics = $this->buildOrderProductionMetrics($order);

        if ($action !== 'clear' && $metrics['is_completed']) {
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
                $activeOrders = Order::with([
                    'supplies.items.codes',
                    'supplies.minLateItems.codes',
                    'supplies.glassItems.codes',
                ])
                    ->whereNotIn('status', ['draft', 'cancelled', 'completed'])
                    ->whereHas('supplies')
                    ->get()
                    ->map(fn (Order $item) => $this->buildOrderProductionMetrics($item))
                    ->filter(fn (array $row) => ! $row['is_completed']);

                $sortedActive = $this->sortPlanRows($activeOrders)->values();
                $reordered = $sortedActive->reject(fn (array $row) => $row['order']->id === $order->id)->values();

                $targetIdx = max(0, min($targetPosition - 1, $reordered->count()));
                $before = $reordered->slice(0, $targetIdx)->values();
                $after = $reordered->slice($targetIdx)->values();
                $finalList = $before->concat([['order' => $order, 'priority' => (int) $order->production_priority]])->concat($after)->values();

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

    private function buildOrderProductionMetrics(Order $order): array
    {
        $totalPlates = 0;
        $completedPlates = 0;
        $inProductionPlates = 0;

        foreach ($order->supplies as $supply) {
            if ($order->type === 'glass') {
                $items = $supply->glassItems;
                $supplyTotal = (int) ($items->sum('wing_quantity') ?: $items->sum('quantity'));
            } elseif (in_array($order->type, ['min_late', 'Flywood', 'lic'])) {
                $items = $supply->minLateItems;
                $supplyTotal = (int) $items->sum('quantity');
            } else {
                $items = $supply->items;
                $supplyTotal = (int) $items->sum('quantity');
            }

            $totalPlates += $supplyTotal;

            foreach ($items as $item) {
                foreach ($item->codes as $code) {
                    $statusLogs = $code->status ?? [];
                    if (is_string($statusLogs)) {
                        $statusLogs = json_decode($statusLogs, true) ?? [];
                    }

                    $isPlateDone = false;
                    $hasStarted = false;

                    foreach ($statusLogs as $log) {
                        $action = mb_strtolower($log['action'] ?? '');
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
                        $completedPlates++;
                    } elseif ($hasStarted) {
                        $inProductionPlates++;
                    }
                }
            }
        }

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

        return [
            'order' => $order,
            'priority' => (int) ($order->production_priority ?? 0),
            'total_plates' => $totalPlates,
            'completed_plates' => $completedPlates,
            'in_production_plates' => $inProductionPlates,
            'remaining_plates' => $remainingPlates,
            'progress_percent' => $progressPercent,
            'is_completed' => $isCompleted,
        ];
    }

    private function sortPlanRows(Collection $rows): Collection
    {
        return $rows->sort(function (array $a, array $b) {
            // 1. Đơn chưa hoàn thành đứng trên, đơn hoàn thành rơi xuống dưới
            if ($a['is_completed'] !== $b['is_completed']) {
                return $a['is_completed'] ? 1 : -1;
            }

            /** @var Order $orderA */
            $orderA = $a['order'];
            /** @var Order $orderB */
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
