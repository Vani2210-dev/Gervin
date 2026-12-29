<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class DashboardController extends Controller
{

    public function index(Request $request)
    {
        $user = auth()->user();
        $canViewAll = !$user || $user->canViewAllMarketGroups();
        $userMarketGroupIds = $canViewAll ? [] : ($user ? $user->effectiveOrderMarketGroupIds() : []);

        $dateFilter = $this->getDateFilterParams($request);
        $hasCustomFilter = !empty($dateFilter['start_date']) || !empty($dateFilter['end_date']);
        $filterStart = $dateFilter['start_date'];
        $filterEnd = $dateFilter['end_date'];

        $orderQuery = \App\Models\Order::whereNotIn('status', ['draft', 'cancelled']);
        $customerQuery = \App\Models\Customer::query();

        if (!$canViewAll && $user) {
            $orderQuery->whereHas('customer', function ($q) use ($user, $userMarketGroupIds) {
                $q->where(function ($sub) use ($user, $userMarketGroupIds) {
                    $sub->whereInMarketGroups($userMarketGroupIds)
                        ->orWhereHas('users', fn ($u) => $u->where('users.id', $user->id));
                });
            });

            $customerQuery->where(function ($sub) use ($user, $userMarketGroupIds) {
                $sub->whereInMarketGroups($userMarketGroupIds)
                    ->orWhereHas('users', fn ($u) => $u->where('users.id', $user->id));
            });
        }

        $now = \Carbon\Carbon::now();
        $today = \Carbon\Carbon::today();
        $todayStr = $today->toDateString();
        $startOfMonth = $now->copy()->startOfMonth()->startOfDay();
        $endOfMonth = $now->copy()->endOfMonth()->endOfDay();

        // Target doanh thu tháng hiện tại
        $targetRecord = \App\Models\RevenueTarget::where('year', $now->year)->where('month', $now->month)->first();
        $revenueTarget = $targetRecord ? (float) $targetRecord->target_amount : 500000000;

        // Query đơn tính doanh số (loại Nhập kho & Bảo hành giống báo cáo doanh thu)
        $revenueBaseQuery = (clone $orderQuery)
            ->whereNotNhapKho()
            ->where(function ($q) {
                $q->whereNull('relation_type')
                  ->orWhere('relation_type', '!=', 'warranty');
            });

        $applyEffectiveDate = static function ($q, ?string $start, ?string $end): void {
            if ($start && $end) {
                $q->whereRaw('COALESCE(order_date, created_at) BETWEEN ? AND ?', [$start . ' 00:00:00', $end . ' 23:59:59']);
            } elseif ($start) {
                $q->whereRaw('COALESCE(order_date, created_at) >= ?', [$start . ' 00:00:00']);
            } elseif ($end) {
                $q->whereRaw('COALESCE(order_date, created_at) <= ?', [$end . ' 23:59:59']);
            }
        };

        // Doanh thu kỳ đang xem (mặc định tháng hiện tại nếu không lọc)
        $revenuePeriodQuery = clone $revenueBaseQuery;
        if ($hasCustomFilter) {
            $applyEffectiveDate($revenuePeriodQuery, $filterStart, $filterEnd);
        } else {
            $applyEffectiveDate($revenuePeriodQuery, $startOfMonth->toDateString(), $endOfMonth->toDateString());
        }
        $revenueMonth = (float) $revenuePeriodQuery->sum('total_amount');

        $revenueTodayQuery = clone $revenueBaseQuery;
        $applyEffectiveDate($revenueTodayQuery, $todayStr, $todayStr);
        $revenueToday = (float) $revenueTodayQuery->sum('total_amount');

        // Áp dụng lọc thời gian cho các thống kê theo kỳ nếu có chọn bộ lọc
        $periodOrderQuery = clone $orderQuery;
        if ($hasCustomFilter) {
            $applyEffectiveDate($periodOrderQuery, $filterStart, $filterEnd);
        }

        $totalWipValue = (float) (clone $orderQuery)->whereIn('status', ['pending', 'transferred', 'in_production'])
            ->sum('total_amount');

        $totalCustomerDebt = (float) (clone $customerQuery)->sum('debt');
        $customersWithDebtCount = (clone $customerQuery)->where('debt', '>', 0)->count();

        $ordersTodayQuery = clone $orderQuery;
        $applyEffectiveDate($ordersTodayQuery, $todayStr, $todayStr);

        $ordersMonthQuery = clone $orderQuery;
        $applyEffectiveDate($ordersMonthQuery, $startOfMonth->toDateString(), $endOfMonth->toDateString());

        $stats = [
            // Đơn hàng
            'total_orders' => (clone $periodOrderQuery)->count(),
            'orders_today' => $ordersTodayQuery->count(),
            'orders_this_month' => $ordersMonthQuery->count(),
            'pending_orders' => (clone $periodOrderQuery)->where('status', 'pending')->count(),
            'transferred_orders' => (clone $periodOrderQuery)->where('status', 'transferred')->count(),
            'in_production_orders' => (clone $periodOrderQuery)->where('status', 'in_production')->count(),
            'completed_orders' => (clone $periodOrderQuery)->where('status', 'completed')->count(),
            'cancelled_orders' => \App\Models\Order::where('status', 'cancelled')
                ->when(!$canViewAll && $user, function ($q) use ($user, $userMarketGroupIds) {
                    $q->whereHas('customer', function ($cq) use ($user, $userMarketGroupIds) {
                        $cq->where(function ($sub) use ($user, $userMarketGroupIds) {
                            $sub->whereInMarketGroups($userMarketGroupIds)
                                ->orWhereHas('users', fn ($u) => $u->where('users.id', $user->id));
                        });
                    });
                })
                ->count(),

            // Loại đơn & doanh thu từng loại
            'acrylic_orders' => (clone $periodOrderQuery)->where('type', 'acrylic')->count(),
            'acrylic_revenue' => (float) (clone $periodOrderQuery)->where('type', 'acrylic')->sum('total_amount'),
            'glass_orders' => (clone $periodOrderQuery)->where('type', 'glass')->count(),
            'glass_revenue' => (float) (clone $periodOrderQuery)->where('type', 'glass')->sum('total_amount'),
            'min_late_orders' => (clone $periodOrderQuery)->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(type)'), ['min_late', 'min_late_bm', 'lic', 'flywood', 'plywood'])->count(),
            'min_late_revenue' => (float) (clone $periodOrderQuery)->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(type)'), ['min_late', 'min_late_bm', 'lic', 'flywood', 'plywood'])->sum('total_amount'),

            // Tài chính & Doanh thu
            'revenue_month' => $revenueMonth,
            'revenue_today' => $revenueToday,
            'revenue_target' => $revenueTarget,
            'revenue_progress' => $revenueTarget > 0 ? min(round(($revenueMonth / $revenueTarget) * 100, 1), 100) : 0,
            'total_wip_value' => $totalWipValue,
            'total_customer_debt' => $totalCustomerDebt,
            'customers_with_debt_count' => $customersWithDebtCount,

            // Đối tượng kho & bảng giá
            'total_customers' => (clone $customerQuery)->count(),
            'total_wood_boards' => \App\Models\WoodBoard::count(),
            'total_glass_prices' => \App\Models\GlassPrice::count(),
            'total_minlate_prices' => \App\Models\MinLatePrice::count(),
            'total_warehouses' => \App\Models\Warehouse::count(),
            'total_dc_stocks' => \App\Models\DcStock::where('status', 'available')->count(),
            'total_dc_used' => \App\Models\DcStock::where('status', 'used')->count(),
            'total_qr_devices' => \App\Models\QrDevice::count(),
            'qr_scans_today' => \App\Models\QrScanLog::whereDate('created_at', $today)->count(),
            'total_users' => \App\Models\User::count(),

            // Đóng gói & Nhận hàng
            'packages_total' => \App\Models\PackingPackage::count(),
            'packages_ready_delivery' => \App\Models\PackingPackage::where('status', 'completed')->whereNull('delivered_at')->count(),
            'packages_delivered' => \App\Models\PackingPackage::whereNotNull('delivered_at')->count(),
        ];

        // Đơn hàng khẩn cấp (Quá hạn hoặc sắp tới hạn trong 48h)
        $urgentOrders = (clone $orderQuery)
            ->with('customer')
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->whereNotNull('deadline')
            ->where('deadline', '<=', $now->copy()->addHours(48))
            ->orderBy('deadline', 'asc')
            ->limit(5)
            ->get();

        // Top khách hàng doanh số / đơn hàng
        $topCustomers = (clone $customerQuery)
            ->withCount(['orders' => function ($q) {
                $q->whereNotIn('status', ['draft', 'cancelled']);
            }])
            ->withSum(['orders' => function ($q) {
                $q->whereNotIn('status', ['draft', 'cancelled']);
            }], 'total_amount')
            ->orderByDesc('orders_sum_total_amount')
            ->limit(5)
            ->get();

        // Dữ liệu biểu đồ 7 ngày gần nhất
        $chartDays = [];
        $chartOrderCounts = [];
        $chartRevenues = [];

        for ($i = 6; $i >= 0; $i--) {
            $d = $now->copy()->subDays($i);
            $dayStr = $d->format('d/m');
            $dateStr = $d->toDateString();

            $chartDays[] = $dayStr;
            $dayOrderQ = clone $orderQuery;
            $applyEffectiveDate($dayOrderQ, $dateStr, $dateStr);
            $chartOrderCounts[] = $dayOrderQ->count();

            $dayRevQ = clone $revenueBaseQuery;
            $applyEffectiveDate($dayRevQ, $dateStr, $dateStr);
            $chartRevenues[] = (float) $dayRevQ->sum('total_amount');
        }

        // Đơn hàng gần đây
        $recentOrders = (clone $orderQuery)->with('customer')
            ->orderBy('id', 'desc')
            ->limit(10)
            ->get();

        return view('dashboard/index', compact(
            'stats',
            'recentOrders',
            'urgentOrders',
            'topCustomers',
            'chartDays',
            'chartOrderCounts',
            'chartRevenues',
            'dateFilter'
        ));
    }

    public function index2()
    {
        return view('dashboard/index2');
    }

    public function index3()
    {
        return view('dashboard/index3');
    }

    public function index4()
    {
        return view('dashboard/index4');
    }

    public function index5()
    {
        return view('dashboard/index5');
    }

    public function index6()
    {
        return view('dashboard/index6');
    }

    public function index7()
    {
        return view('dashboard/index7');
    }

    public function index8()
    {
        return view('dashboard/index8');
    }

    public function index9()
    {
        return view('dashboard/index9');
    }

}
