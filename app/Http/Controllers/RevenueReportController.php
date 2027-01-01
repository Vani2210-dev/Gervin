<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\MarketGroup;
use App\Models\Order;
use App\Models\RevenueTarget;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class RevenueReportController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $user = auth()->user();
            if (!$user || (!$user->can('view revenue report') && !$user->canViewAllMarketGroups() && !$user->can('view order'))) {
                abort(403, 'Bạn không có quyền truy cập Báo cáo doanh thu.');
            }
            return $next($request);
        });
    }

    private function raiseResourceLimits(): void
    {
        @set_time_limit(180);
        @ini_set('memory_limit', '512M');
    }

    /**
     * Resolve unified period preset + start/end dates for revenue & collections reports.
     */
    private function resolveReportPeriod(Request $request, string $defaultViewMode = 'day'): array
    {
        $todayDate = now()->toDateString();

        $hasModernParams = $request->hasAny(['date_preset', 'start_date', 'end_date', 'filter_start_date', 'filter_end_date']);
        if ($hasModernParams) {
            $df = $this->getDateFilterParams($request);
            $datePreset = $df['preset'];
            $s = $df['start_date'];
            $e = $df['end_date'];

            if ($datePreset === 'all' && !$s && !$e) {
                $minOrderDate = Order::whereNotNhapKho()
                    ->whereNotIn('status', ['draft', 'cancelled'])
                    ->whereNotNull('order_date')
                    ->min(\Illuminate\Support\Facades\DB::raw('DATE(order_date)'));
                $fromDate = $minOrderDate ? (string) $minOrderDate : Carbon::today()->startOfYear()->toDateString();
                $toDate = $todayDate;
                $selectedCarbon = Carbon::parse($fromDate);
                $toCarbon = Carbon::parse($toDate);
                if ($selectedCarbon->gt($toCarbon)) {
                    $fromDate = $toDate;
                    $selectedCarbon = Carbon::parse($fromDate);
                }

                return [
                    'viewMode'        => 'range',
                    'datePreset'      => 'all',
                    'filterStartDate' => '',
                    'filterEndDate'   => '',
                    'selectedDate'    => $fromDate,
                    'selectedCarbon'  => $selectedCarbon,
                    'year'            => $selectedCarbon->year,
                    'month'           => $selectedCarbon->month,
                    'fromDate'        => $fromDate,
                    'toDate'          => $toDate,
                    'prevDate'        => $selectedCarbon->copy()->subDay()->toDateString(),
                    'nextDate'        => $toCarbon->copy()->addDay()->toDateString(),
                    'daysInRange'     => max(1, $selectedCarbon->diffInDays($toCarbon) + 1),
                    'startOfMonth'    => $selectedCarbon->copy()->startOfMonth()->toDateString(),
                    'endOfMonth'      => $toCarbon->copy()->endOfMonth()->toDateString(),
                    'periodStartStr'  => $fromDate,
                    'periodEndStr'    => $toDate,
                ];
            }

            $s = $s ?: $e;
            $e = $e ?: $s;
            $fromCarbon = Carbon::parse($s);
            $toCarbon = Carbon::parse($e);
            if ($fromCarbon->gt($toCarbon)) {
                [$fromCarbon, $toCarbon] = [$toCarbon, $fromCarbon];
            }
            $s = $fromCarbon->toDateString();
            $e = $toCarbon->toDateString();

            $isSingleMonth = (substr($s, 0, 7) === substr($e, 0, 7))
                && ($s === $fromCarbon->copy()->startOfMonth()->toDateString())
                && ($e === $fromCarbon->copy()->endOfMonth()->toDateString());

            if ($s === $e) {
                return [
                    'viewMode'        => 'day',
                    'datePreset'      => $datePreset,
                    'filterStartDate' => $s,
                    'filterEndDate'   => $e,
                    'selectedDate'    => $s,
                    'selectedCarbon'  => $fromCarbon,
                    'year'            => $fromCarbon->year,
                    'month'           => $fromCarbon->month,
                    'fromDate'        => $s,
                    'toDate'          => $e,
                    'prevDate'        => $fromCarbon->copy()->subDay()->toDateString(),
                    'nextDate'        => $fromCarbon->copy()->addDay()->toDateString(),
                    'daysInRange'     => 1,
                    'startOfMonth'    => $fromCarbon->copy()->startOfMonth()->toDateString(),
                    'endOfMonth'      => $fromCarbon->copy()->endOfMonth()->toDateString(),
                    'periodStartStr'  => $s,
                    'periodEndStr'    => $e,
                ];
            }

            if ($isSingleMonth) {
                return [
                    'viewMode'        => 'month',
                    'datePreset'      => $datePreset,
                    'filterStartDate' => $s,
                    'filterEndDate'   => $e,
                    'selectedDate'    => $s,
                    'selectedCarbon'  => $fromCarbon,
                    'year'            => $fromCarbon->year,
                    'month'           => $fromCarbon->month,
                    'fromDate'        => $s,
                    'toDate'          => $e,
                    'prevDate'        => $fromCarbon->copy()->subMonth()->format('Y-m-d'),
                    'nextDate'        => $fromCarbon->copy()->addMonth()->format('Y-m-d'),
                    'daysInRange'     => $fromCarbon->daysInMonth,
                    'startOfMonth'    => $s,
                    'endOfMonth'      => $e,
                    'periodStartStr'  => $s,
                    'periodEndStr'    => $e,
                ];
            }

            return [
                'viewMode'        => 'range',
                'datePreset'      => $datePreset,
                'filterStartDate' => $s,
                'filterEndDate'   => $e,
                'selectedDate'    => $s,
                'selectedCarbon'  => $fromCarbon,
                'year'            => $fromCarbon->year,
                'month'           => $fromCarbon->month,
                'fromDate'        => $s,
                'toDate'          => $e,
                'prevDate'        => $fromCarbon->copy()->subDay()->toDateString(),
                'nextDate'        => $toCarbon->copy()->addDay()->toDateString(),
                'daysInRange'     => max(1, $fromCarbon->diffInDays($toCarbon) + 1),
                'startOfMonth'    => $fromCarbon->copy()->startOfMonth()->toDateString(),
                'endOfMonth'      => $toCarbon->copy()->endOfMonth()->toDateString(),
                'periodStartStr'  => $s,
                'periodEndStr'    => $e,
            ];
        }

        // Legacy fallback: view_mode / date_mode / date_val / year / month / date / from_date / to_date
        $viewMode = $request->input('view_mode', $defaultViewMode);
        $selectedDate = $request->input('date', $todayDate);
        if ($selectedDate > $todayDate) {
            $selectedDate = $todayDate;
        }

        $yearOverride = $request->input('year');
        $monthOverride = $request->input('month');

        if ($request->filled('date_mode')) {
            $fMode = $request->input('date_mode');
            $fVal  = $request->input('date_val');
            if ($fMode === 'month') {
                $viewMode = 'month';
                if ($fVal && strlen($fVal) >= 7) {
                    $yearOverride = (int) substr($fVal, 0, 4);
                    $monthOverride = (int) substr($fVal, 5, 2);
                }
            } elseif ($fMode === 'day') {
                $viewMode = 'day';
                if ($fVal) {
                    $selectedDate = $fVal;
                }
            }
        }

        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');
        if (!$fromDate || !$toDate) {
            $fromDate = Carbon::today()->startOfMonth()->toDateString();
            $toDate = $todayDate;
        }

        if ($viewMode === 'month') {
            $year = (int) ($yearOverride ?? now()->year);
            $month = (int) ($monthOverride ?? now()->month);
            $selectedCarbon = Carbon::createFromDate($year, $month, 1);
            $selectedDate = $selectedCarbon->toDateString();
            $s = $selectedCarbon->copy()->startOfMonth()->toDateString();
            $e = $selectedCarbon->copy()->endOfMonth()->toDateString();
            $ym = $selectedCarbon->format('Y-m');
            $datePreset = ($ym === now()->format('Y-m'))
                ? 'this_month'
                : (($ym === now()->subMonthNoOverflow()->format('Y-m')) ? 'last_month' : 'custom');

            return [
                'viewMode'        => 'month',
                'datePreset'      => $datePreset,
                'filterStartDate' => $s,
                'filterEndDate'   => $e,
                'selectedDate'    => $selectedDate,
                'selectedCarbon'  => $selectedCarbon,
                'year'            => $year,
                'month'           => $month,
                'fromDate'        => $s,
                'toDate'          => $e,
                'prevDate'        => $selectedCarbon->copy()->subMonth()->format('Y-m-d'),
                'nextDate'        => $selectedCarbon->copy()->addMonth()->format('Y-m-d'),
                'daysInRange'     => $selectedCarbon->daysInMonth,
                'startOfMonth'    => $s,
                'endOfMonth'      => $e,
                'periodStartStr'  => $s,
                'periodEndStr'    => $e,
            ];
        }

        if ($viewMode === 'range') {
            $fromCarbon = Carbon::parse($fromDate);
            $toCarbon = Carbon::parse($toDate);
            if ($fromCarbon->gt($toCarbon)) {
                [$fromCarbon, $toCarbon] = [$toCarbon, $fromCarbon];
            }
            $fromDate = $fromCarbon->toDateString();
            $toDate = $toCarbon->toDateString();

            return [
                'viewMode'        => 'range',
                'datePreset'      => 'custom',
                'filterStartDate' => $fromDate,
                'filterEndDate'   => $toDate,
                'selectedDate'    => $fromDate,
                'selectedCarbon'  => $fromCarbon,
                'year'            => $fromCarbon->year,
                'month'           => $fromCarbon->month,
                'fromDate'        => $fromDate,
                'toDate'          => $toDate,
                'prevDate'        => $fromCarbon->copy()->subDay()->toDateString(),
                'nextDate'        => $toCarbon->copy()->addDay()->toDateString(),
                'daysInRange'     => max(1, $fromCarbon->diffInDays($toCarbon) + 1),
                'startOfMonth'    => $fromCarbon->copy()->startOfMonth()->toDateString(),
                'endOfMonth'      => $toCarbon->copy()->endOfMonth()->toDateString(),
                'periodStartStr'  => $fromDate,
                'periodEndStr'    => $toDate,
            ];
        }

        try {
            $selectedCarbon = Carbon::parse($selectedDate);
        } catch (\Throwable $e) {
            $selectedCarbon = Carbon::today();
        }
        $selectedDate = $selectedCarbon->toDateString();
        $datePreset = ($selectedDate === $todayDate)
            ? 'today'
            : (($selectedDate === Carbon::yesterday()->toDateString()) ? 'yesterday' : 'custom');

        return [
            'viewMode'        => 'day',
            'datePreset'      => $datePreset,
            'filterStartDate' => $selectedDate,
            'filterEndDate'   => $selectedDate,
            'selectedDate'    => $selectedDate,
            'selectedCarbon'  => $selectedCarbon,
            'year'            => $selectedCarbon->year,
            'month'           => $selectedCarbon->month,
            'fromDate'        => $selectedDate,
            'toDate'          => $selectedDate,
            'prevDate'        => $selectedCarbon->copy()->subDay()->toDateString(),
            'nextDate'        => $selectedCarbon->copy()->addDay()->toDateString(),
            'daysInRange'     => 1,
            'startOfMonth'    => $selectedCarbon->copy()->startOfMonth()->toDateString(),
            'endOfMonth'      => $selectedCarbon->copy()->endOfMonth()->toDateString(),
            'periodStartStr'  => $selectedDate,
            'periodEndStr'    => $selectedDate,
        ];
    }

    /**
     * Báo cáo doanh thu theo ngày - Bám sát 100% cấu trúc bảng Excel
     */
    public function index(Request $request)
    {
        $this->raiseResourceLimits();

        $currentUser = auth()->user();
        $canViewAll = $currentUser && $currentUser->canViewAllMarketGroups();
        $isAdmin = $currentUser && $currentUser->hasRole('Admin');

        $activeTab = $request->input('tab', 'tracking');
        if (!in_array($activeTab, ['tracking', 'debt', 'yearly_summary', 'collections'], true)) {
            $activeTab = 'tracking';
        }

        // 1. Chế độ xem & Kỳ báo cáo
        $todayDate = now()->toDateString();
        $period = $this->resolveReportPeriod($request, $activeTab === 'collections' ? 'month' : 'day');
        $viewMode        = $period['viewMode'];
        $datePreset      = $period['datePreset'];
        $filterStartDate = $period['filterStartDate'];
        $filterEndDate   = $period['filterEndDate'];
        $selectedDate    = $period['selectedDate'];
        $selectedCarbon  = $period['selectedCarbon'];
        $year            = $period['year'];
        $month           = $period['month'];
        $fromDate        = $period['fromDate'];
        $toDate          = $period['toDate'];
        $prevDate        = $period['prevDate'];
        $nextDate        = $period['nextDate'];
        $daysInRange     = $period['daysInRange'];
        $startOfMonth    = $period['startOfMonth'];
        $endOfMonth      = $period['endOfMonth'];
        $periodStartStr  = $period['periodStartStr'];
        $periodEndStr    = $period['periodEndStr'];

        // 2. Mục tiêu doanh thu tháng & ngày từ CSDL (bảng revenue_targets)
        $targetRecord = RevenueTarget::where('year', $year)->where('month', $month)->first();
        $targetMonth = $targetRecord ? (float) $targetRecord->target_amount : 500000000;
        $daysInMonth = $selectedCarbon->daysInMonth;
        if ($targetRecord && (float) $targetRecord->target_day_amount > 0) {
            $targetDay = (float) $targetRecord->target_day_amount;
        } else {
            $targetDay = $daysInMonth > 0 ? round($targetMonth / $daysInMonth) : 0;
        }

        $lostMonths = $targetRecord ? (int) ($targetRecord->lost_months ?? 6) : 6;
        if ($lostMonths <= 0) $lostMonths = 6;
        $returningMonths = $targetRecord ? (int) ($targetRecord->returning_months ?? 6) : 6;
        if ($returningMonths <= 0) $returningMonths = 6;

        $targetThresholdDate = ($viewMode === 'month') ? $selectedCarbon->copy()->endOfMonth() : (($viewMode === 'range') ? Carbon::parse($toDate) : $selectedCarbon);
        $lostThresholdDate = $targetThresholdDate->copy()->subMonths($lostMonths)->toDateString();
        $returningThresholdDate = $targetThresholdDate->copy()->subMonths($returningMonths)->toDateString();

        // 3. Query danh sách Khách hàng có phân quyền (Không đưa đơn/khách Nhập kho vào báo cáo doanh thu)
        $customerQuery = Customer::with('users:id,name')
            ->whereNotIn('customer_code', ['NK', 'NHAPKHO'])
            ->whereRaw('LOWER(TRIM(name)) NOT IN (?, ?)', ['nhập kho', 'nhap kho'])
            ->orderBy('customer_code');

        $filterUserId = null;
        if ($canViewAll) {
            $filterUserId = $request->input('user_id');
            if (!empty($filterUserId)) {
                $customerQuery->whereHas('users', function ($q) use ($filterUserId) {
                    $q->where('users.id', $filterUserId);
                });
            }
            $staffUsers = User::orderBy('name')->get(['id', 'name', 'user_code']);
            $marketGroups = MarketGroup::orderBy('name')->get(['id', 'name']);
        } else {
            if ($currentUser) {
                $userMarketGroupIds = $currentUser->effectiveOrderMarketGroupIds();
                $customerQuery->whereInMarketGroups($userMarketGroupIds);
                $marketGroups = MarketGroup::whereIn('id', $userMarketGroupIds)->orderBy('name')->get(['id', 'name']);
            } else {
                $marketGroups = collect();
            }
            $staffUsers = collect();
        }

        // Tìm kiếm khách hàng & Bộ lọc chi tiết giống trang Đơn hàng
        $reportFilters = $this->extractReportFilters($request);
        $search = $reportFilters['search'];
        $orderTypeFilter = $reportFilters['order_type'];

        $customerCols = ['id', 'customer_code', 'name', 'phone', 'address', 'debt', 'debt_limit', 'policy', 'is_special', 'created_at'];
        if ($this->hasActiveCustomerFilters($reportFilters)) {
            $filterCustomers = (clone $customerQuery)->get(['id', 'customer_code', 'name']);
            $this->applyCustomerReportFilters($customerQuery, $reportFilters);
            $customers = $customerQuery->get($customerCols);
        } else {
            $customers = $customerQuery->get($customerCols);
            $filterCustomers = $customers;
        }
        $customersById = $customers->keyBy('id');
        $customerIds = $customers->pluck('id')->all();

        // 4. Lấy đơn hàng và thanh toán từ đầu tháng được chọn trở đi (sử dụng >= yyyy-mm-dd 00:00:00 để tận dụng index DB)
        $monthOrders = new \Illuminate\Database\Eloquent\Collection();
        $monthPayments = new \Illuminate\Database\Eloquent\Collection();
        if (!empty($customerIds)) {
            foreach (array_chunk($customerIds, 1000) as $cidChunk) {
                $chunkOrders = Order::whereIn('customer_id', $cidChunk)
                    ->whereNotNhapKho()
                    ->whereNotIn('status', ['draft', 'cancelled'])
                    ->where('order_date', '>=', $startOfMonth . ' 00:00:00')
                    ->get([
                        'id', 'parent_id', 'order_code', 'customer_id', 'customer_name', 'total_amount',
                        'type', 'relation_type', 'board_return_status', 'order_date', 'customer_policy',
                        'notes', 'edit_reason', 'accountant_approved_by', 'technical_approved_by',
                        'additional_discount_percent', 'additional_discount_amount', 'status'
                    ]);
                foreach ($chunkOrders as $co) {
                    $monthOrders->push($co);
                }

                $chunkPayments = CustomerPayment::whereIn('customer_id', $cidChunk)
                    ->where('payment_date', '>=', $startOfMonth)
                    ->get(['id', 'customer_id', 'amount', 'payment_date']);
                foreach ($chunkPayments as $cp) {
                    $monthPayments->push($cp);
                }
            }
        }

        // Gắn date string YYYY-MM-DD 1 lần duy nhất (tránh gọi Carbon::parse() hàng nghìn lần trong vòng lặp)
        foreach ($monthOrders as $mo) {
            $rawOd = $mo->getRawOriginal('order_date') ?? (string) $mo->order_date;
            $mo->_date_str = substr((string) $rawOd, 0, 10);
        }
        foreach ($monthPayments as $mp) {
            $rawPd = $mp->getRawOriginal('payment_date') ?? (string) $mp->payment_date;
            $mp->_date_str = substr((string) $rawPd, 0, 10);
        }

        $periodOrders = $monthOrders->filter(fn($o) => $o->_date_str >= $periodStartStr && $o->_date_str <= $periodEndStr)->values();
        $periodPayments = $monthPayments->filter(fn($p) => $p->_date_str >= $periodStartStr && $p->_date_str <= $periodEndStr)->values();

        // Thay vì tải toàn bộ lịch sử đơn hàng mọi năm vào RAM, chỉ lấy MAX(DATE(order_date)) bằng SQL GROUP BY
        $pastLimitDate = ($viewMode === 'month') ? $endOfMonth : (($viewMode === 'range') ? $toDate : $selectedDate);
        $priorLimitDate = ($viewMode === 'month') ? $startOfMonth : (($viewMode === 'range') ? $fromDate : $selectedDate);

        $latestOrderDateByCust = [];
        $latestPriorDateByCust = [];
        if (!empty($customerIds)) {
            foreach (array_chunk($customerIds, 1000) as $cidChunk) {
                $rows = Order::whereIn('customer_id', $cidChunk)
                    ->whereNotNhapKho()
                    ->whereNotIn('status', ['draft', 'cancelled'])
                    ->where('order_date', '<=', $pastLimitDate . ' 23:59:59')
                    ->groupBy('customer_id')
                    ->selectRaw('customer_id, MAX(DATE(order_date)) as max_date')
                    ->pluck('max_date', 'customer_id');
                foreach ($rows as $cid => $mDate) {
                    $latestOrderDateByCust[(int) $cid] = (string) $mDate;
                }
            }

            $periodCustomerIds = $periodOrders->pluck('customer_id')->unique()->filter()->map(fn($v) => (int) $v)->values()->all();
            if (!empty($periodCustomerIds)) {
                foreach (array_chunk($periodCustomerIds, 1000) as $pidChunk) {
                    $priorRows = Order::whereIn('customer_id', $pidChunk)
                        ->whereNotNhapKho()
                        ->whereNotIn('status', ['draft', 'cancelled'])
                        ->where('order_date', '<', $priorLimitDate . ' 00:00:00')
                        ->groupBy('customer_id')
                        ->selectRaw('customer_id, MAX(DATE(order_date)) as max_date')
                        ->pluck('max_date', 'customer_id');
                    foreach ($priorRows as $cid => $mDate) {
                        $latestPriorDateByCust[(int) $cid] = (string) $mDate;
                    }
                }
            }
        }

        if ($reportFilters['filter_supply_code'] !== '') {
            $periodOrders->loadMissing('supplies');
        }
        $reworkPeriodOrders = $periodOrders->filter(fn($o) => $o->relation_type === 'rework')->values();
        if ($reworkPeriodOrders->isNotEmpty()) {
            (new \Illuminate\Database\Eloquent\Collection($reworkPeriodOrders->all()))
                ->loadMissing('supplies:id,order_id,order_supply_code,supply_name');
        }
        $hasOrderFilters = $this->hasActiveOrderFilters($reportFilters);

        // Pre-index theo customer_id (O(1) thay vì quét tuyến tính O(N*M))
        $monthOrdersByCust = $monthOrders->groupBy('customer_id');
        $monthPaymentsByCust = $monthPayments->groupBy('customer_id');

        // 5. Thống kê chi tiết từng dòng Khách hàng cho Bảng
        $tableRows = [];
        $totalStartMonthDebt = 0;
        $totalPolicyDebt = 0;
        $totalLostCust = 0;
        $totalNewCust = 0;
        $totalReturningCust = 0;
        $totalAcrylicMain = 0;
        $totalAcrylicWarranty = 0;
        $totalGlass = 0;
        $totalMinLate = 0;
        $totalLaminateCommercial = 0;
        $totalFlywoodCommercial = 0;
        $totalPaidInDay = 0;
        $totalEndDayDebt = 0;
        $totalDebtVsPolicy = 0;

        foreach ($customers as $cust) {
            $currentDebt = (float) ($cust->debt ?? 0);
            $cMonthOrders = $monthOrdersByCust->get($cust->id, collect());
            $cMonthPayments = $monthPaymentsByCust->get($cust->id, collect());

            $cPeriodOrders = [];
            $ordersFromMonthToNow = 0.0;
            $ordersAfterPeriod = 0.0;
            foreach ($cMonthOrders as $mo) {
                $dStr = $mo->_date_str;
                $amt = (float) $mo->total_amount;
                $isReturnableDebt = ($mo->board_return_status !== 'returned');
                if ($isReturnableDebt) {
                    $ordersFromMonthToNow += $amt;
                    if ($dStr > $periodEndStr) {
                        $ordersAfterPeriod += $amt;
                    }
                }
                if ($dStr >= $periodStartStr && $dStr <= $periodEndStr) {
                    $cPeriodOrders[] = $mo;
                }
            }
            $cPeriodOrdersColl = collect($cPeriodOrders);

            $cPaidInDay = 0.0;
            $paymentsFromMonthToNow = 0.0;
            $paymentsAfterPeriod = 0.0;
            $hasPeriodPayment = false;
            foreach ($cMonthPayments as $mp) {
                $dStr = $mp->_date_str;
                $amt = (float) $mp->amount;
                $paymentsFromMonthToNow += $amt;
                if ($dStr > $periodEndStr) {
                    $paymentsAfterPeriod += $amt;
                }
                if ($dStr >= $periodStartStr && $dStr <= $periodEndStr) {
                    $cPaidInDay += $amt;
                    $hasPeriodPayment = true;
                }
            }

            // 1. Khách mở mới
            $custCreatedDate = substr((string) ($cust->getRawOriginal('created_at') ?? (string) $cust->created_at), 0, 10);
            $cNewCust = ($custCreatedDate >= $periodStartStr && $custCreatedDate <= $periodEndStr) ? 1 : 0;

            // 2. Khách quay lại
            $cReturningCust = 0;
            if (!empty($cPeriodOrders)) {
                $latestPrior = $latestPriorDateByCust[$cust->id] ?? null;
                if ($latestPrior !== null && $latestPrior <= $returningThresholdDate) {
                    $cReturningCust = 1;
                }
            }

            // 3. Khách mất đi
            $cLostCust = 0;
            $latestOrder = $latestOrderDateByCust[$cust->id] ?? null;
            if ($latestOrder !== null && $latestOrder <= $lostThresholdDate) {
                $cLostCust = 1;
            }

            $cRevOrders = $hasOrderFilters
                ? $cPeriodOrdersColl->filter(fn($o) => $this->matchesReportOrderFilters($o, $reportFilters))
                : $cPeriodOrdersColl;

            $cAcrylicMain = 0.0;
            $cAcrylicWarranty = 0;
            $cGlass = 0.0;
            $cMinLate = 0.0;
            $cLaminateCommercial = 0.0;
            $cFlywoodCommercial = 0.0;

            foreach ($cRevOrders as $ro) {
                $isReworkOrder = ($ro->relation_type === 'rework');
                $isReworkWithGv = $isReworkOrder && strtolower((string) $ro->type) !== 'glass' && $ro->hasGvSupplies();

                if ($ro->relation_type === 'warranty' || ($isReworkOrder && !$isReworkWithGv)) {
                    $cAcrylicWarranty++;
                    continue;
                }
                if ($ro->board_return_status === 'returned') {
                    continue;
                }
                $rAmt = (float) $ro->total_amount;
                if ($ro->type === 'acrylic' || $isReworkWithGv) {
                    $cAcrylicMain += $rAmt;
                } elseif ($ro->type === 'glass') {
                    $cGlass += $rAmt;
                } elseif ($ro->type === 'min_late_bm') {
                    $cLaminateCommercial += $rAmt;
                } elseif (in_array($ro->type, ['min_late', 'lic'], true)) {
                    $cMinLate += $rAmt;
                } elseif ($ro->type === 'Flywood') {
                    $cFlywoodCommercial += $rAmt;
                }
            }

            $cStartMonthDebt = $currentDebt - ($ordersFromMonthToNow - $paymentsFromMonthToNow);
            $cEndDayDebt = $currentDebt - ($ordersAfterPeriod - $paymentsAfterPeriod);

            // Định mức công nợ
            $cPolicyDebt = (float) ($cust->debt_limit ?? 0);
            if ($cPolicyDebt == 0 && is_numeric($cust->policy)) {
                $cPolicyDebt = (float) $cust->policy;
            }
            $cDebtVsPolicy = $cPolicyDebt - $cEndDayDebt;

            $tableRows[] = [
                'customer_id'          => $cust->id,
                'customer_code'        => $cust->customer_code ?? '—',
                'customer_name'        => $cust->name,
                'customer_phone'       => $cust->phone,
                'customer_address'     => $cust->address,
                'users'                => $cust->users,
                'start_month_debt'     => $cStartMonthDebt,
                'policy_debt'          => $cPolicyDebt,
                'lost_cust'            => $cLostCust,
                'new_cust'             => $cNewCust,
                'returning_cust'       => $cReturningCust,
                'care_count'           => 0,
                'miss_count'           => 0,
                'acrylic_main'         => $cAcrylicMain,
                'acrylic_warranty'     => $cAcrylicWarranty,
                'glass'                => $cGlass,
                'min_late'             => $cMinLate,
                'paid_in_day'          => $cPaidInDay,
                'end_day_debt'         => $cEndDayDebt,
                'debt_vs_policy'       => $cDebtVsPolicy,
                'laminate_commercial'  => $cLaminateCommercial,
                'Flywood_commercial'   => $cFlywoodCommercial,
                'has_activity'         => (!empty($cPeriodOrders) || $hasPeriodPayment),
            ];

            // Cộng dồn dòng Tổng cộng
            $totalStartMonthDebt += $cStartMonthDebt;
            $totalPolicyDebt += $cPolicyDebt;
            $totalLostCust += $cLostCust;
            $totalNewCust += $cNewCust;
            $totalReturningCust += $cReturningCust;
            $totalAcrylicMain += $cAcrylicMain;
            $totalAcrylicWarranty += $cAcrylicWarranty;
            $totalGlass += $cGlass;
            $totalMinLate += $cMinLate;
            $totalLaminateCommercial += $cLaminateCommercial;
            $totalFlywoodCommercial += $cFlywoodCommercial;
            $totalPaidInDay += $cPaidInDay;
            $totalEndDayDebt += $cEndDayDebt;
            $totalDebtVsPolicy += $cDebtVsPolicy;
        }

        // Bổ sung số liệu Theo Dõi Đơn Hàng chuẩn Excel SO THEO DOI DON HANG
        $trackingOrders = $periodOrders;
        if (!$canViewAll || !empty($filterUserId) || $this->hasActiveCustomerFilters($reportFilters)) {
            $trackingOrders = $periodOrders->filter(fn($o) => $customersById->has($o->customer_id))->values();
        }
        if ($hasOrderFilters) {
            $trackingOrders = $trackingOrders->filter(fn($o) => $this->matchesReportOrderFilters($o, $reportFilters))->values();
        }
        // Gán sẵn customer từ $customersById để không phải query lại customer từ DB
        foreach ($trackingOrders as $tOrd) {
            if (!$tOrd->relationLoaded('customer') && $tOrd->customer_id && $customersById->has($tOrd->customer_id)) {
                $tOrd->setRelation('customer', $customersById->get($tOrd->customer_id));
            }
        }
        if ($trackingOrders->isNotEmpty()) {
            $trackingOrders = new \Illuminate\Database\Eloquent\Collection($trackingOrders->all());
            $trackingOrders->loadMissing(['customer', 'supplies.items', 'supplies.minLateItems', 'supplies.glassItems']);
        }

        // Phân loại trước 1 lần (cache vào thuộc tính tạm để buildOrderTrackingReport không tính lại total_sheets / total_area)
        $lateBmByCustomer = [];
        foreach ($trackingOrders as $tOrder) {
            if ($tOrder->board_return_status === 'returned' || $tOrder->isNhapKho() || empty($tOrder->customer_id)) {
                continue;
            }
            $cls = $this->classifyOrderForTracking($tOrder);
            $tOrder->_tracking_cls = $cls;
            if ($cls['bucket'] === 'lic_late_bm') {
                $lateBmByCustomer[$tOrder->customer_id] = ($lateBmByCustomer[$tOrder->customer_id] ?? 0) + $cls['amount'];
            }
        }
        if (!empty($lateBmByCustomer)) {
            $totalLaminateCommercial = 0;
            $totalMinLate = 0;
            foreach ($tableRows as &$tRow) {
                $cid = $tRow['customer_id'];
                $bmAmt = (float) ($lateBmByCustomer[$cid] ?? 0);
                if ($bmAmt > 0 && (float) $tRow['laminate_commercial'] == 0.0) {
                    $tRow['laminate_commercial'] = $bmAmt;
                    $tRow['min_late'] = max(0, (float) $tRow['min_late'] - $bmAmt);
                }
                $totalLaminateCommercial += (float) $tRow['laminate_commercial'];
                $totalMinLate += (float) $tRow['min_late'];
            }
            unset($tRow);
        }

        // 6. Phân đoạn nhóm khách hàng (Segment Quick Filter qua Request Server-side)
        $segment = $request->input('segment', 'all');
        if (!in_array($segment, ['all', 'lost', 'new', 'returning', 'active'])) {
            $segment = 'all';
        }

        $allRowsCount = count($tableRows);
        $activeCustCount = collect($tableRows)->where('has_activity', true)->count();

        // Lọc danh sách hiển thị trên bảng nếu có chọn phân đoạn
        $displayRows = $tableRows;
        if ($segment === 'lost') {
            $displayRows = array_values(array_filter($tableRows, fn($r) => !empty($r['lost_cust'])));
        } elseif ($segment === 'new') {
            $displayRows = array_values(array_filter($tableRows, fn($r) => !empty($r['new_cust'])));
        } elseif ($segment === 'returning') {
            $displayRows = array_values(array_filter($tableRows, fn($r) => !empty($r['returning_cust'])));
        } elseif ($segment === 'active') {
            $displayRows = array_values(array_filter($tableRows, fn($r) => !empty($r['has_activity'])));
        }

        // Tính dòng tổng cộng cho dữ liệu hiển thị trên bảng
        $displayStartMonthDebt = array_sum(array_column($displayRows, 'start_month_debt'));
        $displayPolicyDebt = array_sum(array_column($displayRows, 'policy_debt'));
        $displayAcrylicMain = array_sum(array_column($displayRows, 'acrylic_main'));
        $displayAcrylicWarranty = array_sum(array_column($displayRows, 'acrylic_warranty'));
        $displayGlass = array_sum(array_column($displayRows, 'glass'));
        $displayMinLate = array_sum(array_column($displayRows, 'min_late'));
        $displayLaminateCommercial = array_sum(array_column($displayRows, 'laminate_commercial'));
        $displayFlywoodCommercial = array_sum(array_column($displayRows, 'Flywood_commercial'));
        $displayPaidInDay = array_sum(array_column($displayRows, 'paid_in_day'));
        $displayEndDayDebt = array_sum(array_column($displayRows, 'end_day_debt'));
        $displayDebtVsPolicy = array_sum(array_column($displayRows, 'debt_vs_policy'));

        // 7. Các chỉ số Khối KPI
        $kpiOrders = $hasOrderFilters
            ? $periodOrders->filter(fn($o) => $this->matchesReportOrderFilters($o, $reportFilters))
            : $periodOrders;
        $dayTotalRevenue = $totalAcrylicMain + $totalGlass + $totalMinLate + $totalLaminateCommercial + $totalFlywoodCommercial;
        $compareTarget = ($viewMode === 'day') ? $targetDay : $targetMonth;
        $dayDiff = $dayTotalRevenue - $compareTarget;
        $dayPercent = $compareTarget > 0 ? ($dayTotalRevenue / $compareTarget) * 100 : 0;
        $dayOrdersCount = $kpiOrders->count();
        $dayCustomersCount = $kpiOrders->pluck('customer_id')->unique()->filter()->count();
        $dayOrdersMoreThan2Count = $kpiOrders->groupBy('customer_id')->filter(fn($g) => $g->count() >= 2)->count();

        // Danh sách nhân viên
        $staffUsers = User::whereDoesntHave('roles', function ($q) {
                $q->where('name', 'Admin');
            })->where(function ($q) {
                $q->whereNull('role_id')
                  ->orWhereHas('role', function ($rq) {
                      $rq->where('name', '!=', 'Admin');
                  });
            })->where('email', '!=', 'admin@kbtech.com')
              ->where('id', '!=', 1)
              ->orderBy('name')
              ->get();

        // % So sánh công nợ so với Định mức công nợ
        $debtVsPolicyPercent = $displayPolicyDebt > 0 ? ($displayEndDayDebt / $displayPolicyDebt) * 100 : 0;

        // Đếm số lượng bộ lọc đang kích hoạt
        $activeFilterCount = 0;
        if ($viewMode === 'month' || $viewMode === 'range') $activeFilterCount++;
        if ($segment !== 'all') $activeFilterCount++;
        if (!empty($filterUserId)) $activeFilterCount++;
        foreach (['search', 'filter_customer_id', 'filter_market_group_id', 'filter_status', 'order_type', 'filter_relation_type', 'filter_approval', 'filter_order_code', 'filter_supply_code', 'filter_min_amount', 'filter_max_amount'] as $fk) {
            if (($reportFilters[$fk] ?? '') !== '') {
                $activeFilterCount++;
            }
        }
        if ($viewMode === 'day' && $request->has('date') && $selectedDate !== $todayDate) $activeFilterCount++;

        // Nhân viên phụ trách được chọn (chỉ khi Admin chủ động lọc theo một nhân viên cụ thể)
        $selectedStaffUser = null;
        if ($isAdmin && !empty($filterUserId)) {
            $selectedStaffUser = User::find($filterUserId);
        }

        $isFiltered = $activeFilterCount > 0;
        $tableRows = $displayRows;
        $dateMode = $viewMode === 'month' ? 'month' : 'day';
        $dateVal = $dateMode === 'month' ? sprintf('%04d-%02d', $year, $month) : $selectedDate;

        $trackingReport = $this->buildOrderTrackingReport($trackingOrders, (float) $dayTotalRevenue);

        $summaryYear = (int) $request->input('summary_year', $year);
        if ($summaryYear < 2020 || $summaryYear > 2099) {
            $summaryYear = (int) now()->year;
        }
        $yearlySummaryReport = ($activeTab === 'yearly_summary')
            ? $this->buildYearlyRevenueSummary($summaryYear, $customerIds, $reportFilters)
            : null;
        $collectionsReport = ($activeTab === 'collections')
            ? $this->buildCollectionsReportData($request)
            : null;

        return view('reports.revenue', compact(
            'viewMode', 'segment', 'allRowsCount', 'activeCustCount', 'activeFilterCount', 'isFiltered',
            'selectedDate', 'selectedCarbon', 'year', 'month', 'fromDate', 'toDate', 'daysInRange', 'compareTarget',
            'prevDate', 'nextDate', 'todayDate',
            'targetMonth', 'daysInMonth', 'targetDay', 'lostMonths', 'returningMonths',
            'dayTotalRevenue', 'dayDiff', 'dayPercent',
            'dayOrdersCount', 'dayCustomersCount', 'dayOrdersMoreThan2Count',
            'tableRows',
            'displayStartMonthDebt', 'displayPolicyDebt', 'totalLostCust', 'totalNewCust', 'totalReturningCust',
            'displayAcrylicMain', 'displayAcrylicWarranty',
            'displayGlass', 'displayMinLate', 'displayPaidInDay', 'displayEndDayDebt',
            'displayDebtVsPolicy', 'debtVsPolicyPercent', 'displayLaminateCommercial', 'displayFlywoodCommercial',
            'staffUsers', 'filterUserId', 'selectedStaffUser', 'search', 'orderTypeFilter',
            'filterCustomers', 'marketGroups', 'reportFilters',
            'dateMode', 'dateVal', 'datePreset', 'filterStartDate', 'filterEndDate', 'periodStartStr', 'periodEndStr',
            'activeTab', 'trackingReport',
            'summaryYear', 'yearlySummaryReport', 'collectionsReport'
        ));
    }

    /**
     * Xuất file Excel Báo cáo doanh thu theo ngày
     */
    public function export(Request $request)
    {
        $this->raiseResourceLimits();

        $currentUser = auth()->user();
        $canViewAll = $currentUser && $currentUser->canViewAllMarketGroups();
        $isAdmin = $currentUser && $currentUser->hasRole('Admin');

        $todayDate = now()->toDateString();
        // 1. Xác định chế độ xuất và danh sách các ngày cần xuất
        $exportType = $request->input('export_type', 'single');
        $todayDate = Carbon::today()->toDateString();

        if ($exportType === 'range') {
            $fromDate = $request->input('from_date');
            $toDate = $request->input('to_date');
            if (!$fromDate || !$toDate) {
                $fromDate = Carbon::today()->startOfMonth()->toDateString();
                $toDate = Carbon::today()->toDateString();
            }
            $fromCarbon = Carbon::parse($fromDate);
            $toCarbon = Carbon::parse($toDate);

            if ($fromCarbon->gt($toCarbon)) {
                $tmp = $fromCarbon;
                $fromCarbon = $toCarbon;
                $toCarbon = $tmp;
            }
            if ($toCarbon->gt(Carbon::today())) {
                $toCarbon = Carbon::today();
            }
            if ($fromCarbon->diffInDays($toCarbon) > 366) {
                $toCarbon = $fromCarbon->copy()->addDays(366);
            }
            $dates = [];
            $cur = $fromCarbon->copy();
            while ($cur->lte($toCarbon)) {
                $dates[] = $cur->copy();
                $cur->addDay();
            }
            $selectedCarbon = $fromCarbon;
            $month = $selectedCarbon->month;
            $filename = 'Bao_Cao_Doanh_Thu_' . $fromCarbon->format('Ymd') . '_den_' . $toCarbon->format('Ymd') . '.xlsx';
        } elseif ($exportType === 'month') {
            $expMonth = (int) $request->input('export_month', Carbon::today()->month);
            $expYear = (int) $request->input('export_year', Carbon::today()->year);
            $startMonth = Carbon::createFromDate($expYear, $expMonth, 1);
            $endMonth = $startMonth->copy()->endOfMonth();
            $dates = [];
            $cur = $startMonth->copy();
            while ($cur->lte($endMonth)) {
                $dates[] = $cur->copy();
                $cur->addDay();
            }
            $selectedCarbon = $startMonth;
            $month = $expMonth;
            $filename = 'Bao_Cao_Doanh_Thu_Thang_' . sprintf('%02d', $expMonth) . '_' . $expYear . '.xlsx';
        } else {
            // single day (mặc định xuất 1 ngày lẻ)
            $selectedDate = $request->input('date', $todayDate);
            if ($selectedDate > $todayDate) {
                $selectedDate = $todayDate;
            }
            $selectedCarbon = Carbon::parse($selectedDate);
            $dates = [$selectedCarbon];
            $month = $selectedCarbon->month;
            $filename = 'Bao_Cao_Doanh_Thu_' . $selectedCarbon->format('Y-m-d') . '.xlsx';
        }

        // 2. Query danh sách Khách hàng theo bộ lọc (Không đưa đơn/khách Nhập kho vào báo cáo doanh thu)
        $customerQuery = Customer::with('users')
            ->whereNotIn('customer_code', ['NK', 'NHAPKHO'])
            ->whereRaw('LOWER(TRIM(name)) NOT IN (?, ?)', ['nhập kho', 'nhap kho'])
            ->orderBy('customer_code');
        $filterUserId = null;
        if ($canViewAll) {
            $filterUserId = $request->input('user_id');
            if (!empty($filterUserId)) {
                $customerQuery->whereHas('users', fn($q) => $q->where('users.id', $filterUserId));
            }
        } else {
            if ($currentUser) {
                $userMarketGroupIds = $currentUser->marketGroups()->pluck('market_groups.id');
                $customerQuery->whereInMarketGroups($userMarketGroupIds);
            }
        }

        $exportFilters = $this->extractReportFilters($request);
        $search = $exportFilters['search'];
        $this->applyCustomerReportFilters($customerQuery, $exportFilters);

        $customers = $customerQuery->get();
        $customerIds = $customers->pluck('id')->toArray();

        // 3. Lấy dữ liệu Đơn hàng và Thanh toán trong toàn bộ phạm vi ngày
        $firstDateCarbon = $dates[0];
        $lastDateCarbon = end($dates);
        $startOfMonth = $firstDateCarbon->copy()->startOfMonth()->toDateString();
        $latestDateStr = $lastDateCarbon->toDateString();

        $monthOrders = Order::whereIn('customer_id', $customerIds)
            ->whereNotNhapKho()
            ->whereNotIn('status', ['draft', 'cancelled'])
            ->whereDate('order_date', '>=', $startOfMonth)
            ->get([
                'id', 'parent_id', 'order_code', 'customer_id', 'customer_name', 'total_amount',
                'type', 'relation_type', 'board_return_status', 'order_date', 'customer_policy',
                'notes', 'edit_reason', 'accountant_approved_by', 'technical_approved_by',
                'additional_discount_percent', 'additional_discount_amount', 'status'
            ]);

        $monthPayments = CustomerPayment::whereIn('customer_id', $customerIds)
            ->whereDate('payment_date', '>=', $startOfMonth)
            ->get(['id', 'customer_id', 'amount', 'payment_date']);

        // Lấy lịch sử đơn hàng trong quá khứ tính đến ngày muộn nhất để xét trạng thái KH
        $pastOrders = Order::whereIn('customer_id', $customerIds)
            ->whereNotNhapKho()
            ->whereNotIn('status', ['draft', 'cancelled'])
            ->whereDate('order_date', '<=', $latestDateStr)
            ->orderBy('order_date', 'desc')
            ->get(['id', 'customer_id', 'order_date']);
        $pastOrdersByCustomer = $pastOrders->groupBy('customer_id');

        // Mục tiêu doanh thu từ bảng CSDL revenue_targets (cache theo year_month)
        $yearsList = collect($dates)->pluck('year')->unique()->toArray();
        $monthsList = collect($dates)->pluck('month')->unique()->toArray();
        $targetsList = RevenueTarget::whereIn('year', $yearsList)->whereIn('month', $monthsList)->get();
        $targetsMap = $targetsList->keyBy(fn($t) => $t->year . '_' . $t->month);

        // 4. Lọc các khách hàng có hoạt động trong các ngày xuất
        $monthOrders->loadMissing(['customer', 'supplies.minLateItems']);
        $activeCustomers = [];
        foreach ($customers as $cust) {
            $currentDebt = (float) ($cust->debt ?? 0);
            $cPolicyDebt = (float) ($cust->debt_limit ?? 0);
            $cMonthOrders = $monthOrders->where('customer_id', $cust->id);
            $cMonthPayments = $monthPayments->where('customer_id', $cust->id);

            // Kiểm tra công nợ đầu tháng (chỉ trừ những đơn có tính nợ)
            $ordersFromMonthToNow = (float) $cMonthOrders->filter(fn($o) => $o->board_return_status !== 'returned')->sum('total_amount');
            $paymentsFromMonthToNow = (float) $cMonthPayments->sum('amount');
            $cStartMonthDebt = $currentDebt - ($ordersFromMonthToNow - $paymentsFromMonthToNow);

            // Kiểm tra xem khách có hoạt động ở bất kỳ ngày nào trong danh sách xuất không
            $hasAnyActivity = $cStartMonthDebt > 0 || $cPolicyDebt > 0 || $cMonthOrders->count() > 0 || $cMonthPayments->count() > 0;
            if ($hasAnyActivity) {
                $activeCustomers[] = [
                    'customer' => $cust,
                    'start_month_debt' => $cStartMonthDebt,
                    'policy_debt' => $cPolicyDebt,
                ];
            }
        }

        // 5. Khởi tạo Spreadsheet và Cấu hình Chung
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $spreadsheet->getDefaultStyle()->getFont()->setName('Times New Roman');
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Bao_Cao_Doanh_Thu');

        // Style Định Nghĩa Sẵn
        $headerBaseStyle = [
            'font' => ['bold' => true, 'name' => 'Times New Roman', 'size' => 9.5, 'color' => ['rgb' => '000000']],
            'alignment' => [
                'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
                'wrapText' => true
            ],
        ];

        $khakiFillStyle = [
            'fill' => [
                'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'D4CEBA']
            ]
        ];

        $kpiOrangeStyle = [
            'font' => ['bold' => true, 'name' => 'Times New Roman', 'size' => 9, 'color' => ['rgb' => '000000']],
            'alignment' => [
                'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
                'wrapText' => true
            ],
            'fill' => [
                'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'F79646']
            ]
        ];

        $totalRowStyle = [
            'font' => ['bold' => true, 'name' => 'Times New Roman', 'size' => 10, 'color' => ['rgb' => '000000']],
            'fill' => [
                'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'FFFF00']
            ]
        ];

        $numFormat = '#,##0;#,##0;"-"';

        // Thiết lập chiều cao các dòng Header
        $sheet->getRowDimension(1)->setRowHeight(22);
        $sheet->getRowDimension(2)->setRowHeight(38);
        $sheet->getRowDimension(3)->setRowHeight(38);
        $sheet->getRowDimension(4)->setRowHeight(42);
        $sheet->getRowDimension(5)->setRowHeight(26);
        $sheet->getRowDimension(6)->setRowHeight(22);

        // 6. Header 5 Cột Cố Định A-E (Dòng 1 đến Dòng 5)
        $prevMonthNum = $month - 1 > 0 ? $month - 1 : 12;

        // Xác định nhân viên phụ trách xuất file:
        // - Admin lọc theo 1 nhân viên cụ thể -> hiển thị nhân viên đó
        // - Nhân viên thường tự xuất -> hiển thị chính nhân viên đó
        $exportStaffUser = null;
        if ($isAdmin && !empty($filterUserId)) {
            $exportStaffUser = User::find($filterUserId);
        } elseif (!$isAdmin && $currentUser) {
            $exportStaffUser = $currentUser;
        }

        if ($exportStaffUser) {
            $richText = new \PhpOffice\PhpSpreadsheet\RichText\RichText();
            $titleRun = $richText->createTextRun("Khách Hàng\n");
            $titleRun->getFont()->setBold(true)->setSize(10)->setName('Times New Roman');

            $staffCode = $exportStaffUser->user_code ? $exportStaffUser->user_code . ' - ' : '';
            $subRun = $richText->createTextRun('(NV: ' . $staffCode . $exportStaffUser->name . ')');
            $subRun->getFont()->setBold(false)->setItalic(true)->setSize(9)->setName('Times New Roman')->getColor()->setRGB('333333');

            $customerHeaderValue = $richText;
        } else {
            $customerHeaderValue = 'Khách Hàng';
        }

        $fixedHeaders = [
            ['STT', 'A1:A5'],
            ['Mã KH', 'B1:B5'],
            [$customerHeaderValue, 'C1:C5'],
            ['Công nợ tháng ' . $prevMonthNum, 'D1:D5'],
            ['Định mức công nợ', 'E1:E5'],
        ];

        foreach ($fixedHeaders as $h) {
            $range = $h[1];
            $firstCell = explode(':', $range)[0];
            $sheet->setCellValue($firstCell, $h[0]);
            $sheet->mergeCells($range);
        }
        $sheet->getStyle('A1:E5')->applyFromArray($headerBaseStyle);
        $sheet->getStyle('A1:E5')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_NONE);

        // Điền dữ liệu khách hàng vào 5 cột A-E từ Dòng 7 trở đi
        $rowIdx = 7;
        $totalStartMonthDebtSum = 0;
        $totalPolicyDebtSum = 0;
        $stt = 1;

        foreach ($activeCustomers as $item) {
            $cust = $item['customer'];
            $sheet->setCellValue("A{$rowIdx}", $stt++);
            $sheet->setCellValueExplicit("B{$rowIdx}", (string) ($cust->customer_code ?? '—'), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$rowIdx}", (string) $cust->name, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue("D{$rowIdx}", $item['start_month_debt'] > 0 ? $item['start_month_debt'] : '-');
            $sheet->setCellValue("E{$rowIdx}", $item['policy_debt'] > 0 ? $item['policy_debt'] : '-');

            $totalStartMonthDebtSum += $item['start_month_debt'];
            $totalPolicyDebtSum += $item['policy_debt'];
            $rowIdx++;
        }

        $lastRow = max(7, $rowIdx - 1);

        // Dòng Tổng Cộng cho 5 cột đầu A-E (Dòng 6)
        $sheet->setCellValue('A6', '—');
        $sheet->setCellValue('B6', '—');
        $sheet->setCellValue('C6', $exportType === 'month' ? 'TỔNG CỘNG THÁNG' : ($exportType === 'range' ? 'TỔNG CỘNG KỲ' : 'TỔNG CỘNG NGÀY'));
        $sheet->setCellValue('D6', $totalStartMonthDebtSum);
        $sheet->setCellValue('E6', $totalPolicyDebtSum);
        $sheet->getStyle('A6:E6')->applyFromArray($totalRowStyle);

        // Định dạng và canh lề 5 cột đầu A-E
        $sheet->getStyle("A6:B{$lastRow}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("C6:C{$lastRow}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT);
        $sheet->getStyle("D6:E{$lastRow}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("D6:E{$lastRow}")->getNumberFormat()->setFormatCode($numFormat);

        $sheet->getColumnDimension('A')->setWidth(6);
        $sheet->getColumnDimension('B')->setWidth(13);
        $sheet->getColumnDimension('C')->setWidth(28);
        $sheet->getColumnDimension('D')->setWidth(16);
        $sheet->getColumnDimension('E')->setWidth(16);

        // Style Màu Xanh Dương Nhạt chuẩn theo file mẫu cho Khối TỔNG THÁNG / TỔNG KỲ
        $monthBlockBlueStyle = [
            'fill' => [
                'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'B7DEE8']
            ]
        ];

        // 7. Khối TỔNG THÁNG / TỔNG KỲ (Đúng 12 Cột F -> Q, Nền Xanh Pastel B7DEE8) - Xuất khi chọn chế độ Cả Tháng hoặc Khoảng Ngày
        if (in_array($exportType, ['month', 'range'])) {
            $tKey = $selectedCarbon->year . '_' . $month;
            $targetRecord = $targetsMap->get($tKey);
            $targetMonth = $targetRecord ? (float) $targetRecord->target_amount : 850000000;

            // Xác định ngày bắt đầu và kết thúc của khối tổng hợp
            if ($exportType === 'range') {
                $periodStartDateStr = $fromCarbon->toDateString();
                $periodEndDateStr = $toCarbon->toDateString();
                $summaryTitle = 'TỔNG KỲ (' . $fromCarbon->format('d/m') . ' - ' . $toCarbon->format('d/m') . ')';
                $paidHeader = 'TỔNG TIỀN VỀ TRONG KỲ';
                $endDebtHeader = 'CÔNG NỢ CUỐI KỲ';
            } else {
                $periodStartDateStr = $startMonth->toDateString();
                $periodEndDateStr = $endMonth->toDateString();
                $summaryTitle = 'TỔNG THÁNG ' . $month;
                $paidHeader = 'TỔNG TIỀN VỀ TRONG THÁNG';
                $endDebtHeader = 'CÔNG NỢ CUỐI THÁNG';
            }

            // Dòng 1: Thanh Tiêu Đề Khối Tổng
            $sheet->mergeCells('F1:Q1');
            $sheet->setCellValue('F1', $summaryTitle);
            $sheet->getStyle('F1')->getFont()->setBold(true)->setSize(11)->setName('Times New Roman');
            $sheet->getStyle('F1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER)
                ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);
            $sheet->getStyle('F1:Q1')->applyFromArray($monthBlockBlueStyle);

            // Dòng 4 & 5: Header 12 Cột Khối Tổng
            $sheet->mergeCells('F4:F5')->setCellValue('F4', 'SỐ KH MẤT ĐI');
            $sheet->mergeCells('G4:G5')->setCellValue('G4', 'SỐ KH MỞ MỚI');
            $sheet->mergeCells('H4:H5')->setCellValue('H4', 'SỐ KH QUAY LẠI');
            $sheet->mergeCells('I4:J4')->setCellValue('I4', 'TỔNG DOANH SỐ ACRYLIC');
            $sheet->setCellValue('I5', 'ĐƠN CHÍNH, FOIL, CHỈ, BS');
            $sheet->setCellValue('J5', 'ĐƠN BẢO HÀNH');
            $sheet->mergeCells('K4:K5')->setCellValue('K4', 'DOANH SỐ CÁNH KÍNH');
            $sheet->mergeCells('L4:L5')->setCellValue('L4', 'DOANH SỐ ĐƠN MELAMIN, LAMINATE GIA CÔNG');
            $sheet->mergeCells('M4:M5')->setCellValue('M4', $paidHeader);
            $sheet->mergeCells('N4:N5')->setCellValue('N4', $endDebtHeader);
            $sheet->setCellValue('O4', 'SO SÁNH VỚI CÔNG NỢ ĐỊNH MỨC');
            $sheet->getStyle('O4')->getFont()->setSize(8.5);
            $sheet->mergeCells('P4:P5')->setCellValue('P4', 'DOANH THU LAMINATE THƯƠNG MẠI');
            $sheet->mergeCells('Q4:Q5')->setCellValue('Q4', 'DOANH THU Flywood');

            $sheet->getStyle('F4:Q5')->applyFromArray($headerBaseStyle);
            $sheet->getStyle('F4:Q5')->applyFromArray($monthBlockBlueStyle);

            // Tính toán số liệu tổng cho từng khách hàng
            $mTotalLostCust = 0;
            $mTotalNewCust = 0;
            $mTotalReturningCust = 0;
            $mTotalAcrylicM = 0;
            $mTotalAcrylicW = 0;
            $mTotalGlass = 0;
            $mTotalMinLate = 0;
            $mTotalPaid = 0;
            $mTotalEndDebt = 0;
            $mTotalDebtVsPolicy = 0;
            $mTotalLaminateTM = 0;
            $mTotalFlywoodTM = 0;

            $cRowIdx = 7;

            foreach ($activeCustomers as $item) {
                $cust = $item['customer'];
                $currentDebt = (float) ($cust->debt ?? 0);
                $cPolicyDebt = $item['policy_debt'];

                $cPeriodOrders = $monthOrders->where('customer_id', $cust->id)
                    ->filter(fn($o) => Carbon::parse($o->order_date)->toDateString() >= $periodStartDateStr && Carbon::parse($o->order_date)->toDateString() <= $periodEndDateStr);
                $cPeriodPayments = $monthPayments->where('customer_id', $cust->id)
                    ->filter(fn($p) => Carbon::parse($p->payment_date)->toDateString() >= $periodStartDateStr && Carbon::parse($p->payment_date)->toDateString() <= $periodEndDateStr);

                $cMonthAcrylicM = (float) $cPeriodOrders->filter(function ($o) {
                    if ($o->board_return_status === 'returned' || $o->relation_type === 'warranty') {
                        return false;
                    }
                    if ($o->relation_type === 'rework') {
                        return strtolower((string) $o->type) !== 'glass' && $o->hasGvSupplies();
                    }
                    return $o->type === 'acrylic';
                })->sum('total_amount');
                $cMonthAcrylicW = (float) $cPeriodOrders->filter(function ($o) {
                    if ($o->relation_type === 'warranty') {
                        return true;
                    }
                    return $o->relation_type === 'rework' && !(strtolower((string) $o->type) !== 'glass' && $o->hasGvSupplies());
                })->sum('total_amount');
                $cMonthGlass = (float) $cPeriodOrders->where('type', 'glass')->filter(fn($o) => !in_array($o->relation_type, ['warranty', 'rework'], true) && $o->board_return_status !== 'returned')->sum('total_amount');
                $cMonthLaminateTM = (float) $cPeriodOrders->filter(fn($o) => in_array($o->type, ['min_late', 'min_late_bm'], true))
                    ->filter(fn($o) => !in_array($o->relation_type, ['warranty', 'rework'], true) && $o->board_return_status !== 'returned')
                    ->filter(fn($o) => $this->classifyOrderForTracking($o)['bucket'] === 'lic_late_bm')
                    ->sum('total_amount');
                $cMonthMinLate = (float) $cPeriodOrders->whereIn('type', ['min_late', 'min_late_bm', 'lic'])
                    ->filter(fn($o) => !in_array($o->relation_type, ['warranty', 'rework'], true) && $o->board_return_status !== 'returned')
                    ->sum('total_amount') - $cMonthLaminateTM;
                $cMonthMinLate = max(0, $cMonthMinLate);
                $cMonthFlywoodTM = (float) $cPeriodOrders->where('type', 'Flywood')->filter(fn($o) => !in_array($o->relation_type, ['warranty', 'rework'], true) && $o->board_return_status !== 'returned')->sum('total_amount');
                $cMonthPaid = (float) $cPeriodPayments->sum('amount');

                // Công nợ sau khoảng thời gian được chọn đến hiện tại
                $cAfterMonthOrders = $monthOrders->where('customer_id', $cust->id)->filter(fn($o) => Carbon::parse($o->order_date)->toDateString() > $periodEndDateStr && $o->board_return_status !== 'returned')->sum('total_amount');
                $cAfterMonthPayments = $monthPayments->where('customer_id', $cust->id)->filter(fn($p) => Carbon::parse($p->payment_date)->toDateString() > $periodEndDateStr)->sum('amount');
                $cMonthEndDebt = $currentDebt - ($cAfterMonthOrders - $cAfterMonthPayments);
                $cMonthDebtVsPolicy = $cPolicyDebt > 0 ? ($cPolicyDebt - $cMonthEndDebt) : -$cMonthEndDebt;

                // Điền vào sheet (12 cột F -> Q)
                $sheet->setCellValue("F{$cRowIdx}", '');
                $sheet->setCellValue("G{$cRowIdx}", '');
                $sheet->setCellValue("H{$cRowIdx}", '');
                $sheet->setCellValue("I{$cRowIdx}", $cMonthAcrylicM > 0 ? $cMonthAcrylicM : '-');
                $sheet->setCellValue("J{$cRowIdx}", $cMonthAcrylicW > 0 ? $cMonthAcrylicW : '-');
                $sheet->setCellValue("K{$cRowIdx}", $cMonthGlass > 0 ? $cMonthGlass : '-');
                $sheet->setCellValue("L{$cRowIdx}", $cMonthMinLate > 0 ? $cMonthMinLate : '-');
                $sheet->setCellValue("M{$cRowIdx}", $cMonthPaid > 0 ? $cMonthPaid : '-');
                $sheet->setCellValue("N{$cRowIdx}", $cMonthEndDebt > 0 ? $cMonthEndDebt : '-');
                $sheet->setCellValue("O{$cRowIdx}", $cMonthDebtVsPolicy != 0 ? abs($cMonthDebtVsPolicy) : '-');
                if ($cMonthDebtVsPolicy < 0) {
                    $sheet->getStyle("O{$cRowIdx}")->getFont()->getColor()->setRGB('DC2626');
                }
                $sheet->setCellValue("P{$cRowIdx}", $cMonthLaminateTM > 0 ? $cMonthLaminateTM : '-');
                $sheet->setCellValue("Q{$cRowIdx}", $cMonthFlywoodTM > 0 ? $cMonthFlywoodTM : '-');

                $mTotalAcrylicM += $cMonthAcrylicM;
                $mTotalAcrylicW += $cMonthAcrylicW;
                $mTotalGlass += $cMonthGlass;
                $mTotalMinLate += $cMonthMinLate;
                $mTotalPaid += $cMonthPaid;
                $mTotalEndDebt += $cMonthEndDebt;
                $mTotalDebtVsPolicy += $cMonthDebtVsPolicy;
                $mTotalLaminateTM += $cMonthLaminateTM;
                $mTotalFlywoodTM += $cMonthFlywoodTM;

                $cRowIdx++;
            }

            // Dòng 2 & 3: Khối Cam KPI Tổng (12 cột F -> Q)
            $mTotalActualRevenue = $mTotalAcrylicM + $mTotalGlass + $mTotalMinLate + $mTotalLaminateTM + $mTotalFlywoodTM;
            $mDiff = $mTotalActualRevenue - $targetMonth;
            $mPercent = $targetMonth > 0 ? ($mTotalActualRevenue / $targetMonth) * 100 : 0;

            $mPeriodOrders = $monthOrders->filter(fn($o) => Carbon::parse($o->order_date)->toDateString() >= $periodStartDateStr && Carbon::parse($o->order_date)->toDateString() <= $periodEndDateStr);
            $mOrdersCount = $mPeriodOrders->count();
            $mCustomersCount = $mPeriodOrders->pluck('customer_id')->unique()->filter()->count();

            $sheet->mergeCells('F2:G2')->setCellValue('F2', 'MỤC TIÊU DOANH THU THÁNG');
            $sheet->mergeCells('F3:G3')->setCellValue('F3', $targetMonth);

            $sheet->mergeCells('H2:I2')->setCellValue('H2', 'DOANH THU THỰC TẾ ĐẠT ĐƯỢC');
            $sheet->mergeCells('H3:I3')->setCellValue('H3', $mTotalActualRevenue > 0 ? $mTotalActualRevenue : '-');

            $sheet->mergeCells('J2:J3')->setCellValue('J2', "SO SÁNH VỚI\nDOANH THU MỤC\nTIÊU THÁNG");

            $sheet->mergeCells('K2:L2')->setCellValue('K2', "Doanh thu vượt (+)\n/Doanh thu thiếu (-)");
            $sheet->setCellValue('M2', $mDiff);

            $sheet->mergeCells('K3:L3')->setCellValue('K3', '% đạt doanh thu định mức');
            $sheet->setCellValue('M3', number_format($mPercent, 0) . '%');

            $sheet->setCellValue('N2', 'SỐ ĐH LÊN ĐƠN');
            $sheet->setCellValue('O2', $mOrdersCount);

            $sheet->setCellValue('N3', 'SỐ KH CÓ ĐƠN');
            $sheet->setCellValue('O3', $mCustomersCount);

            $sheet->mergeCells('P2:P3')->setCellValue('P2', "TIỀN VỀ\nACRYLIC");
            $sheet->mergeCells('Q2:Q3')->setCellValue('Q2', $mTotalPaid > 0 ? $mTotalPaid : '-');

            $sheet->getStyle('F2:Q3')->applyFromArray($khakiFillStyle);
            $sheet->getStyle('F2:Q3')->getFont()->setBold(true)->setSize(9)->setName('Times New Roman');
            $sheet->getStyle('F2:Q3')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER)
                ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER)->setWrapText(true);

            $sheet->getStyle('F3:I3')->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle('Q2:Q3')->getNumberFormat()->setFormatCode('#,##0;#,##0;"-"');
            $sheet->getStyle('M2')->getNumberFormat()->setFormatCode('+#,##0;-#,##0;0');
            if ($mDiff < 0) {
                $sheet->getStyle('M2')->getFont()->getColor()->setRGB('DC2626');
            }

            // Dòng 6: Dòng Tổng Cộng (Màu Vàng FFFF00, 12 cột F -> Q)
            $sheet->setCellValue('F6', '-');
            $sheet->setCellValue('G6', '-');
            $sheet->setCellValue('H6', '-');
            $sheet->setCellValue('I6', $mTotalAcrylicM);
            $sheet->setCellValue('J6', $mTotalAcrylicW);
            $sheet->setCellValue('K6', $mTotalGlass);
            $sheet->setCellValue('L6', $mTotalMinLate);
            $sheet->setCellValue('M6', $mTotalPaid);
            $sheet->setCellValue('N6', $mTotalEndDebt);
            $sheet->setCellValue('O6', $mTotalDebtVsPolicy != 0 ? abs($mTotalDebtVsPolicy) : '-');
            if ($mTotalDebtVsPolicy < 0) {
                $sheet->getStyle('O6')->getFont()->getColor()->setRGB('DC2626');
            }
            $sheet->setCellValue('P6', $mTotalLaminateTM);
            $sheet->setCellValue('Q6', $mTotalFlywoodTM);

            $monthDebtVsPolicyPercent = $totalPolicyDebtSum > 0 ? ($mTotalEndDebt / $totalPolicyDebtSum) * 100 : 0;
            $sheet->setCellValue('O5', number_format($monthDebtVsPolicyPercent, 0) . '%');
            $sheet->getStyle('O5')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('B7DEE8');

            $sheet->getStyle('F6:Q6')->applyFromArray($totalRowStyle);

            // Tô màu nền Xanh Pastel cho dữ liệu khách hàng khối Tổng
            if ($lastRow >= 7) {
                $sheet->getStyle("F7:Q{$lastRow}")->applyFromArray($monthBlockBlueStyle);
            }

            // Format số & Canh lề cho khối Tổng (F..Q)
            $sheet->getStyle("F6:H{$lastRow}")->getNumberFormat()->setFormatCode('#,##0;#,##0;"-"');
            $sheet->getStyle("I6:Q{$lastRow}")->getNumberFormat()->setFormatCode($numFormat);

            $sheet->getStyle("F6:H{$lastRow}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("I6:Q{$lastRow}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);

            // Độ rộng 12 cột của khối Tổng
            $monthColWidths = [10, 10, 10, 15, 13, 14, 17, 15, 15, 16, 17, 14];
            for ($c = 0; $c < 12; $c++) {
                $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(6 + $c);
                $sheet->getColumnDimension($colLetter)->setWidth($monthColWidths[$c]);
            }
        }

        // 8. Vòng Lặp Duyệt Từng Ngày Để Tạo Khối 12 Cột Số Liệu
        $dayColWidths = [10, 10, 10, 15, 13, 14, 17, 15, 15, 16, 17, 14];
        $baseDailyColStart = in_array($exportType, ['month', 'range']) ? 18 : 6; // Nếu có Khối Tổng (F..Q, 12 cột) thì ngày bắt đầu từ cột R (18)

        foreach ($dates as $k => $dayCarbon) {
            $curDateStr = $dayCarbon->toDateString();
            $startColIdx = $baseDailyColStart + $k * 12;

            // Tạo các chữ cái tên cột cho ngày hiện tại
            $colF = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($startColIdx);
            $colG = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($startColIdx + 1);
            $colH = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($startColIdx + 2);
            $colI = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($startColIdx + 3);
            $colJ = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($startColIdx + 4);
            $colK = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($startColIdx + 5);
            $colL = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($startColIdx + 6);
            $colM = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($startColIdx + 7);
            $colN = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($startColIdx + 8);
            $colO = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($startColIdx + 9);
            $colP = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($startColIdx + 10);
            $colQ = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($startColIdx + 11);

            // Dòng 1: Thanh Ngày Khaki
            $sheet->mergeCells("{$colF}1:{$colQ}1");
            $sheet->setCellValue("{$colF}1", $dayCarbon->format('j/n/Y'));
            $sheet->getStyle("{$colF}1")->getFont()->setBold(true)->setSize(11)->setName('Times New Roman');
            $sheet->getStyle("{$colF}1")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER)
                ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);
            $sheet->getStyle("{$colF}1:{$colQ}1")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                ->getStartColor()->setRGB('D4CEBA');

            // Màu nền xen kẽ giữa các ngày (ngày chẵn: Nâu Khaki D4CEBA, ngày lẻ: Trắng FFFFFF)
            $dayBgColor = ($k % 2 === 0) ? 'D4CEBA' : 'FFFFFF';

            // Dòng 4 & 5: Header 12 Cột Số Liệu
            $sheet->mergeCells("{$colF}4:{$colF}5")->setCellValue("{$colF}4", "SỐ KH MẤT ĐI");
            $sheet->mergeCells("{$colG}4:{$colG}5")->setCellValue("{$colG}4", "SỐ KH MỞ MỚI");
            $sheet->mergeCells("{$colH}4:{$colH}5")->setCellValue("{$colH}4", "SỐ KH QUAY LẠI");
            $sheet->mergeCells("{$colI}4:{$colJ}4")->setCellValue("{$colI}4", "TỔNG DOANH SỐ ACRYLIC");
            $sheet->setCellValue("{$colI}5", "ĐƠN CHÍNH, FOIL, CHỈ, BS");
            $sheet->setCellValue("{$colJ}5", "ĐƠN BẢO HÀNH");
            $sheet->mergeCells("{$colK}4:{$colK}5")->setCellValue("{$colK}4", "DOANH SỐ CÁNH KÍNH");
            $sheet->mergeCells("{$colL}4:{$colL}5")->setCellValue("{$colL}4", "DOANH SỐ ĐƠN MELAMIN, LAMINATE GIA CÔNG");
            $sheet->mergeCells("{$colM}4:{$colM}5")->setCellValue("{$colM}4", "TỔNG TIỀN VỀ TRONG NGÀY");
            $sheet->mergeCells("{$colN}4:{$colN}5")->setCellValue("{$colN}4", "CÔNG NỢ CUỐI NGÀY");
            $sheet->setCellValue("{$colO}4", "SO SÁNH VỚI CÔNG NỢ ĐỊNH MỨC");
            $sheet->getStyle("{$colO}4")->getFont()->setSize(8.5);
            $sheet->mergeCells("{$colP}4:{$colP}5")->setCellValue("{$colP}4", "DOANH THU LAMINATE THƯƠNG MẠI");
            $sheet->mergeCells("{$colQ}4:{$colQ}5")->setCellValue("{$colQ}4", "DOANH THU Flywood");

            $sheet->getStyle("{$colF}4:{$colQ}5")->applyFromArray($headerBaseStyle);
            $sheet->getStyle("{$colF}4:{$colQ}5")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                ->getStartColor()->setRGB($dayBgColor);

            // Thiết lập mục tiêu của ngày
            $tKey = $dayCarbon->year . '_' . $dayCarbon->month;
            $targetRecord = $targetsMap->get($tKey);
            $targetMonth = $targetRecord ? (float) $targetRecord->target_amount : 850000000;
            $daysInMonth = $dayCarbon->daysInMonth;
            if ($targetRecord && (float) $targetRecord->target_day_amount > 0) {
                $targetDay = (float) $targetRecord->target_day_amount;
            } else {
                $targetDay = $daysInMonth > 0 ? round($targetMonth / $daysInMonth) : 0;
            }

            $lostMonths = $targetRecord ? (int) ($targetRecord->lost_months ?? 6) : 6;
            if ($lostMonths <= 0) $lostMonths = 6;
            $returningMonths = $targetRecord ? (int) ($targetRecord->returning_months ?? 6) : 6;
            if ($returningMonths <= 0) $returningMonths = 6;

            $lostThresholdDate = $dayCarbon->copy()->subMonths($lostMonths)->toDateString();
            $returningThresholdDate = $dayCarbon->copy()->subMonths($returningMonths)->toDateString();

            // Tính toán dữ liệu khách hàng cho ngày này
            $dLostCust = 0;
            $dNewCust = 0;
            $dReturningCust = 0;
            $dAcrylicMain = 0;
            $dAcrylicWarranty = 0;
            $dGlass = 0;
            $dMinLate = 0;
            $dPaidInDay = 0;
            $dEndDayDebt = 0;
            $dDebtVsPolicy = 0;
            $dLaminateTM = 0;
            $dFlywoodTM = 0;

            $cRowIdx = 7;
            foreach ($activeCustomers as $item) {
                $cust = $item['customer'];
                $currentDebt = (float) ($cust->debt ?? 0);
                $cPolicyDebt = $item['policy_debt'];
                $cMonthOrders = $monthOrders->where('customer_id', $cust->id);
                $cMonthPayments = $monthPayments->where('customer_id', $cust->id);

                $cDayOrders = $cMonthOrders->filter(fn($o) => Carbon::parse($o->order_date)->toDateString() === $curDateStr);
                $cDayPayments = $cMonthPayments->filter(fn($p) => Carbon::parse($p->payment_date)->toDateString() === $curDateStr);

                $custOrders = $pastOrdersByCustomer->get($cust->id, collect());
                $cPriorOrders = $custOrders->filter(fn($o) => Carbon::parse($o->order_date)->toDateString() < $curDateStr);

                // Khách mở mới
                $cNew = Carbon::parse($cust->created_at)->toDateString() === $curDateStr ? 1 : 0;

                // Khách quay lại
                $cReturning = 0;
                if ($cDayOrders->count() > 0 && $cPriorOrders->count() > 0) {
                    $latestPrior = $cPriorOrders->first();
                    if (Carbon::parse($latestPrior->order_date)->toDateString() <= $returningThresholdDate) {
                        $cReturning = 1;
                    }
                }

                // Khách mất đi
                $cLost = 0;
                if ($custOrders->count() > 0) {
                    $latestOrder = $custOrders->first();
                    if (Carbon::parse($latestOrder->order_date)->toDateString() <= $lostThresholdDate) {
                        $cLost = 1;
                    }
                }

                $cAcrylicM = (float) $cDayOrders->filter(function ($o) {
                    if ($o->board_return_status === 'returned' || $o->relation_type === 'warranty') {
                        return false;
                    }
                    if ($o->relation_type === 'rework') {
                        return strtolower((string) $o->type) !== 'glass' && $o->hasGvSupplies();
                    }
                    return $o->type === 'acrylic';
                })->sum('total_amount');
                $cAcrylicW = (float) $cDayOrders->filter(function ($o) {
                    if ($o->relation_type === 'warranty') {
                        return true;
                    }
                    return $o->relation_type === 'rework' && !(strtolower((string) $o->type) !== 'glass' && $o->hasGvSupplies());
                })->sum('total_amount');
                $cGla = (float) $cDayOrders->where('type', 'glass')->filter(fn($o) => !in_array($o->relation_type, ['warranty', 'rework'], true) && $o->board_return_status !== 'returned')->sum('total_amount');
                $cLam = (float) $cDayOrders->filter(fn($o) => in_array($o->type, ['min_late', 'min_late_bm'], true))
                    ->filter(fn($o) => !in_array($o->relation_type, ['warranty', 'rework'], true) && $o->board_return_status !== 'returned')
                    ->filter(fn($o) => $this->classifyOrderForTracking($o)['bucket'] === 'lic_late_bm')
                    ->sum('total_amount');
                $cMin = max(0, (float) $cDayOrders->whereIn('type', ['min_late', 'min_late_bm', 'lic'])
                    ->filter(fn($o) => !in_array($o->relation_type, ['warranty', 'rework'], true) && $o->board_return_status !== 'returned')
                    ->sum('total_amount') - $cLam);
                $cPly = (float) $cDayOrders->where('type', 'Flywood')->filter(fn($o) => !in_array($o->relation_type, ['warranty', 'rework'], true) && $o->board_return_status !== 'returned')->sum('total_amount');

                $cPaid = (float) $cDayPayments->sum('amount');

                // Công nợ từ sau ngày này đến hiện tại (chỉ tính đơn có nợ)
                $cAfterOrders = $cMonthOrders->filter(fn($o) => Carbon::parse($o->order_date)->toDateString() > $curDateStr && $o->board_return_status !== 'returned')->sum('total_amount');
                $cAfterPayments = $cMonthPayments->filter(fn($p) => Carbon::parse($p->payment_date)->toDateString() > $curDateStr)->sum('amount');
                $cEndDebt = $currentDebt - ($cAfterOrders - $cAfterPayments);

                $cDebtVsPol = $cPolicyDebt > 0 ? ($cPolicyDebt - $cEndDebt) : -$cEndDebt;

                // Điền vào sheet
                $sheet->setCellValue("{$colF}{$cRowIdx}", '');
                $sheet->setCellValue("{$colG}{$cRowIdx}", '');
                $sheet->setCellValue("{$colH}{$cRowIdx}", '');
                $sheet->setCellValue("{$colI}{$cRowIdx}", $cAcrylicM > 0 ? $cAcrylicM : '-');
                $sheet->setCellValue("{$colJ}{$cRowIdx}", $cAcrylicW > 0 ? $cAcrylicW : '-');
                $sheet->setCellValue("{$colK}{$cRowIdx}", $cGla > 0 ? $cGla : '-');
                $sheet->setCellValue("{$colL}{$cRowIdx}", $cMin > 0 ? $cMin : '-');
                $sheet->setCellValue("{$colM}{$cRowIdx}", $cPaid > 0 ? $cPaid : '-');
                $sheet->setCellValue("{$colN}{$cRowIdx}", $cEndDebt > 0 ? $cEndDebt : '-');
                $sheet->setCellValue("{$colO}{$cRowIdx}", $cDebtVsPol != 0 ? abs($cDebtVsPol) : '-');
                if ($cDebtVsPol < 0) {
                    $sheet->getStyle("{$colO}{$cRowIdx}")->getFont()->getColor()->setRGB('DC2626');
                }
                $sheet->setCellValue("{$colP}{$cRowIdx}", $cLam > 0 ? $cLam : '-');
                $sheet->setCellValue("{$colQ}{$cRowIdx}", $cPly > 0 ? $cPly : '-');

                $dLostCust += $cLost;
                $dNewCust += $cNew;
                $dReturningCust += $cReturning;
                $dAcrylicMain += $cAcrylicM;
                $dAcrylicWarranty += $cAcrylicW;
                $dGlass += $cGla;
                $dMinLate += $cMin;
                $dPaidInDay += $cPaid;
                $dEndDayDebt += $cEndDebt;
                $dDebtVsPolicy += $cDebtVsPol;
                $dLaminateTM += $cLam;
                $dFlywoodTM += $cPly;

                $cRowIdx++;
            }

            // Dòng 2 & 3: Khối Cam KPI Ngày
            $dayRevenue = $dAcrylicMain + $dGlass + $dMinLate + $dLaminateTM + $dFlywoodTM;
            $dayDiff = $dayRevenue - $targetDay;
            $dayPercent = $targetDay > 0 ? ($dayRevenue / $targetDay) * 100 : 0;
            $dayOrdersCount = $monthOrders->filter(fn($o) => Carbon::parse($o->order_date)->toDateString() === $curDateStr)->count();
            $dayCustomersCount = $monthOrders->filter(fn($o) => Carbon::parse($o->order_date)->toDateString() === $curDateStr)->pluck('customer_id')->unique()->filter()->count();
            $dayOrdersMoreThan2Count = $monthOrders->filter(fn($o) => Carbon::parse($o->order_date)->toDateString() === $curDateStr)->groupBy('customer_id')->filter(fn($g) => $g->count() >= 2)->count();

            $sheet->mergeCells("{$colF}2:{$colG}2")->setCellValue("{$colF}2", "MỤC TIÊU DOANH THU THÁNG");
            $sheet->mergeCells("{$colF}3:{$colG}3")->setCellValue("{$colF}3", $targetMonth);

            $sheet->mergeCells("{$colH}2:{$colI}2")->setCellValue("{$colH}2", "MỤC TIÊU DOANH THU NGÀY");
            $sheet->mergeCells("{$colH}3:{$colI}3")->setCellValue("{$colH}3", $targetDay);

            $sheet->mergeCells("{$colJ}2:{$colJ}3")->setCellValue("{$colJ}2", "SO SÁNH VỚI\nDOANH THU\nMỤC TIÊU NGÀY");

            $sheet->mergeCells("{$colK}2:{$colL}2")->setCellValue("{$colK}2", "Doanh thu vượt (+)\n/Doanh thu thiếu (-)");
            $sheet->setCellValue("{$colM}2", $dayDiff);

            $sheet->mergeCells("{$colK}3:{$colL}3")->setCellValue("{$colK}3", "% đạt doanh thu định mức");
            $sheet->setCellValue("{$colM}3", number_format($dayPercent, 0) . '%');

            $sheet->setCellValue("{$colN}2", "SỐ ĐH LÊN ĐƠN");
            $sheet->setCellValue("{$colO}2", $dayOrdersCount);

            $sheet->setCellValue("{$colN}3", "SỐ KH CÓ ĐƠN");
            $sheet->setCellValue("{$colO}3", $dayCustomersCount);

            $sheet->mergeCells("{$colP}2:{$colP}3")->setCellValue("{$colP}2", "SỐ ĐH KHI 1 NGÀY CÓ > 2 ĐƠN HÀNG\n(NHẬP SỐ 1 KHI BẮT ĐẦU TỪ ĐƠN THỨ 2 TRỞ LÊN)");
            $sheet->mergeCells("{$colQ}2:{$colQ}3")->setCellValue("{$colQ}2", $dayOrdersMoreThan2Count);

            $sheet->getStyle("{$colF}2:{$colQ}3")->applyFromArray($kpiOrangeStyle);
            $sheet->getStyle("{$colF}3:{$colI}3")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("{$colM}2")->getNumberFormat()->setFormatCode('+#,##0;-#,##0;0');
            if ($dayDiff < 0) {
                $sheet->getStyle("{$colM}2")->getFont()->getColor()->setRGB('DC2626');
            }
            $sheet->getStyle("{$colP}2")->getFont()->setSize(7.8);

            // Dòng 6: Dòng Tổng Cộng Ngày
            $sheet->setCellValue("{$colF}6", $dLostCust > 0 ? $dLostCust : '-');
            $sheet->setCellValue("{$colG}6", $dNewCust > 0 ? $dNewCust : '-');
            $sheet->setCellValue("{$colH}6", $dReturningCust > 0 ? $dReturningCust : '-');
            $sheet->setCellValue("{$colI}6", $dAcrylicMain);
            $sheet->setCellValue("{$colJ}6", $dAcrylicWarranty);
            $sheet->setCellValue("{$colK}6", $dGlass);
            $sheet->setCellValue("{$colL}6", $dMinLate);
            $sheet->setCellValue("{$colM}6", $dPaidInDay);
            $sheet->setCellValue("{$colN}6", $dEndDayDebt);
            $sheet->setCellValue("{$colO}6", $dDebtVsPolicy != 0 ? abs($dDebtVsPolicy) : '-');
            if ($dDebtVsPolicy < 0) {
                $sheet->getStyle("{$colO}6")->getFont()->getColor()->setRGB('DC2626');
            }
            $sheet->setCellValue("{$colP}6", $dLaminateTM);
            $sheet->setCellValue("{$colQ}6", $dFlywoodTM);

            $debtVsPolicyPercent = $totalPolicyDebtSum > 0 ? ($dEndDayDebt / $totalPolicyDebtSum) * 100 : 0;
            $sheet->setCellValue("{$colO}5", number_format($debtVsPolicyPercent, 0) . '%');
            $sheet->getStyle("{$colO}5")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB($dayBgColor);

            $sheet->getStyle("{$colF}6:{$colQ}6")->applyFromArray($totalRowStyle);

            // Tô màu nền xen kẽ cho dữ liệu khách hàng từ Dòng 7 trở đi (ngày chẵn: Nâu Khaki D4CEBA, ngày lẻ: Trắng FFFFFF)
            if ($lastRow >= 7) {
                $dayDataBgColor = ($k % 2 === 0) ? 'D4CEBA' : 'FFFFFF';
                $sheet->getStyle("{$colF}7:{$colQ}{$lastRow}")->getFill()
                    ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                    ->getStartColor()->setRGB($dayDataBgColor);
            }

            // Định dạng số & Canh lề cho 12 cột của ngày
            $sheet->getStyle("{$colF}6:{$colH}{$lastRow}")->getNumberFormat()->setFormatCode('#,##0;#,##0;"-"');
            $sheet->getStyle("{$colI}6:{$colQ}{$lastRow}")->getNumberFormat()->setFormatCode($numFormat);

            $sheet->getStyle("{$colF}6:{$colH}{$lastRow}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("{$colI}6:{$colQ}{$lastRow}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);

            // Độ rộng 12 cột của ngày
            for ($c = 0; $c < 12; $c++) {
                $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($startColIdx + $c);
                $sheet->getColumnDimension($colLetter)->setWidth($dayColWidths[$c]);
            }
        }

        // 9. Viền bảng và Freeze Pane
        $borderStyle = [
            'borders' => [
                'allBorders' => [
                    'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                    'color' => ['rgb' => '000000'],
                ],
            ],
        ];
        $totalCols = (in_array($exportType, ['month', 'range'], true) ? 17 : 5) + count($dates) * 12;
        $lastColLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($totalCols);

        if ($lastRow >= 6) {
            $sheet->getStyle("A1:{$lastColLetter}{$lastRow}")->applyFromArray($borderStyle);
        }

        // Cố định cột A-D và Dòng 1-6 khi cuộn ngang/dọc
        $sheet->freezePane('E7');

        // Sheet 2: Theo dõi ĐH chuẩn file SO THEO DOI DON HANG
        if ($exportFilters['filter_supply_code'] !== '') {
            $monthOrders->loadMissing('supplies');
        }
        $hasExportOrderFilters = $this->hasActiveOrderFilters($exportFilters);
        $exportStartStr = $dates[0]->toDateString();
        $exportEndStr = end($dates)->toDateString();
        $trackingExportOrders = $monthOrders->filter(function ($o) use ($exportStartStr, $exportEndStr, $exportFilters, $hasExportOrderFilters) {
            $d = Carbon::parse($o->order_date)->toDateString();
            return $d >= $exportStartStr
                && $d <= $exportEndStr
                && $o->board_return_status !== 'returned'
                && !$o->isNhapKho()
                && (!$hasExportOrderFilters || $this->matchesReportOrderFilters($o, $exportFilters));
        })->values();
        $trackingExportOrders->loadMissing(['customer', 'supplies.items', 'supplies.minLateItems', 'supplies.glassItems']);
        $trackingPeriodLabel = $exportType === 'month'
            ? ('T' . $month . '.' . $selectedCarbon->year)
            : ($exportType === 'range'
                ? ($dates[0]->format('d/m') . ' - ' . end($dates)->format('d/m/Y'))
                : $dates[0]->format('d/m/Y'));
        $this->appendOrderTrackingSheet($spreadsheet, $trackingExportOrders, $trackingPeriodLabel);
        $spreadsheet->setActiveSheetIndex(0);

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);

        if (!headers_sent()) {
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename="' . $filename . '"');
            header('Cache-Control: max-age=0');
        }

        $writer->save('php://output');
        exit;
    }

    /**
     * Lưu thiết lập Báo cáo doanh thu vào Cơ sở dữ liệu (bảng revenue_targets)
     */
    public function saveTarget(Request $request)
    {
        $currentUser = auth()->user();
        if (!$currentUser || !$currentUser->hasRole('Admin')) {
            return response()->json(['success' => false, 'message' => 'Chỉ quản trị viên (Admin) mới có quyền cập nhật thiết lập báo cáo doanh thu.'], 403);
        }

        $request->validate([
            'year'              => 'required|integer|min:2020|max:2099',
            'month'             => 'required|integer|min:1|max:12',
            'target_amount'     => 'required|numeric|min:0',
            'target_day_amount' => 'nullable|numeric|min:0',
            'lost_months'       => 'nullable|integer|min:1|max:60',
            'returning_months'  => 'nullable|integer|min:1|max:60',
        ]);

        $year = (int) $request->input('year');
        $month = (int) $request->input('month');
        $targetAmount = (float) $request->input('target_amount');
        $targetDayAmount = (float) $request->input('target_day_amount', 0);
        $lostMonths = (int) $request->input('lost_months', 6);
        if ($lostMonths <= 0) $lostMonths = 6;
        $returningMonths = (int) $request->input('returning_months', 6);
        if ($returningMonths <= 0) $returningMonths = 6;

        $targetRecord = RevenueTarget::updateOrCreate(
            ['year' => $year, 'month' => $month],
            [
                'target_amount'     => $targetAmount,
                'target_day_amount' => $targetDayAmount,
                'lost_months'       => $lostMonths,
                'returning_months'  => $returningMonths,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => "Đã lưu thiết lập báo cáo doanh thu tháng {$month}/{$year} thành công!",
            'data'    => $targetRecord,
        ]);
    }

    /**
     * Lấy thiết lập mục tiêu báo cáo doanh thu theo tháng/năm từ CSDL
     */
    public function getTarget(Request $request)
    {
        $year = (int) $request->input('year', now()->year);
        $month = (int) $request->input('month', now()->month);

        $targetRecord = RevenueTarget::where('year', $year)->where('month', $month)->first();
        $targetAmount = $targetRecord ? (float) $targetRecord->target_amount : 500000000;
        $daysInMonth = Carbon::create($year, $month, 1)->daysInMonth;
        $targetDayAmount = $targetRecord && (float) $targetRecord->target_day_amount > 0 
            ? (float) $targetRecord->target_day_amount 
            : round($targetAmount / $daysInMonth);

        return response()->json([
            'success' => true,
            'data'    => [
                'year'              => $year,
                'month'             => $month,
                'target_amount'     => $targetAmount,
                'target_day_amount' => $targetDayAmount,
                'lost_months'       => $targetRecord ? (int) ($targetRecord->lost_months ?? 6) : 6,
                'returning_months'  => $targetRecord ? (int) ($targetRecord->returning_months ?? 6) : 6,
            ],
        ]);
    }

    /**
     * Phân loại 1 đơn hàng vào đúng cột của Sổ Theo Dõi Đơn Hàng (chuẩn Excel SO THEO DOI DON HANG)
     */
    private function classifyOrderForTracking(Order $order, bool $includeMetrics = true): array
    {
        $orderCode = trim((string) ($order->order_code ?? ''));
        $isSupplementary = in_array($order->relation_type, ['additional', 'rework', 'warranty'], true)
            || !empty($order->parent_id)
            || ($orderCode !== '' && (preg_match('/-\d+$/', $orderCode) === 1 || preg_match('/^\d+\.\d+\.\d+$/', $orderCode) === 1));

        $isGlass = ($order->type === 'glass');
        $isReworkOrder = ($order->relation_type === 'rework');
        $isReworkWithGv = $isReworkOrder && !$isGlass && $order->hasGvSupplies();
        $isWarranty = ($order->relation_type === 'warranty') || ($isReworkOrder && !$isReworkWithGv);

        $custCode = strtoupper(trim((string) ($order->customer?->customer_code ?? '')));
        $custName = mb_strtoupper(trim((string) ($order->customer?->name ?? $order->customer_name ?? '')));
        $isMayHouse = ($custCode === 'NCC0314')
            || str_contains($custName, 'MAY HOUSE')
            || str_contains($custCode, 'MAYHOUSE');

        $policyLower = mb_strtolower(trim((string) ($order->customer_policy ?? '')));
        $notesLower = mb_strtolower(trim((string) ($order->notes ?? '')));
        $isDiscountNoKd = ((float) ($order->additional_discount_percent ?? 0) > 0)
            || ((float) ($order->additional_discount_amount ?? 0) > 0)
            || str_contains($policyLower, 'giảm giá')
            || str_contains($notesLower, 'k tính kd')
            || str_contains($notesLower, 'không tính kd')
            || str_contains($notesLower, 'k tính cho kd');

        $isLateBm = false;
        if ($order->type === 'min_late') {
            $haystack = $policyLower . ' ' . $notesLower;
            if ($order->relationLoaded('supplies')) {
                foreach ($order->supplies as $sup) {
                    $haystack .= ' ' . mb_strtolower((string) ($sup->supply_name ?? '')) . ' ' . mb_strtolower((string) ($sup->order_supply_code ?? ''));
                    if ($sup->relationLoaded('minLateItems')) {
                        foreach ($sup->minLateItems as $mli) {
                            $haystack .= ' ' . mb_strtolower((string) ($mli->name ?? ''));
                        }
                    }
                }
            }
            $hasExplicitBm = str_contains($haystack, 'bán mặt')
                || str_contains($haystack, 'ban mat')
                || str_contains($haystack, 'late bm')
                || str_contains($haystack, 'tính cho kd')
                || str_contains($haystack, 'tính kd')
                || str_contains($haystack, 'tính sales');
            $hasPureLaminate = str_contains($haystack, 'laminate')
                && !str_contains($haystack, 'melamin')
                && !str_contains($haystack, 'min_late')
                && !str_contains($haystack, 'min-late')
                && !str_contains($haystack, 'min/late')
                && !str_contains($haystack, 'k tính')
                && !str_contains($haystack, 'không tính');
            $isLateBm = $hasExplicitBm || $hasPureLaminate;
        }

        if ($isGlass) {
            if ($isWarranty) {
                $bucket = 'glass_warranty';
            } elseif ($isMayHouse) {
                $bucket = 'glass_may_house';
            } else {
                $bucket = 'glass_main';
            }
        } else {
            if ($isWarranty) {
                $bucket = 'lic_warranty';
            } elseif ($isReworkWithGv) {
                if ($isMayHouse) {
                    $bucket = 'lic_may_house_lic';
                } elseif ($isDiscountNoKd) {
                    $bucket = 'lic_discount_no_kd';
                } else {
                    $bucket = 'lic_main';
                }
            } elseif ($isMayHouse) {
                $bucket = in_array(strtolower((string) $order->type), ['min_late', 'min_late_bm', 'flywood'], true)
                    ? 'lic_may_house_min_late'
                    : 'lic_may_house_lic';
            } elseif ($isDiscountNoKd) {
                $bucket = 'lic_discount_no_kd';
            } elseif (strtolower((string) $order->type) === 'flywood') {
                $bucket = 'lic_flywood';
            } elseif ($order->type === 'min_late_bm') {
                $bucket = 'lic_late_bm';
            } elseif ($order->type === 'min_late') {
                $bucket = $isLateBm ? 'lic_late_bm' : 'lic_min_late_no_kd';
            } else {
                $bucket = 'lic_main';
            }
        }

        return [
            'is_supplementary'    => $isSupplementary,
            'group'               => $isGlass ? 'glass' : 'lic',
            'bucket'              => $bucket,
            'is_special_customer' => (bool) ($order->customer?->is_special ?? false),
            'amount'              => (float) ($order->total_amount ?? 0),
            'sheets'              => $includeMetrics ? (float) $order->total_sheets : 0.0,
            'area'                => $includeMetrics ? (float) $order->total_area : 0.0,
        ];
    }

    private function extractReportFilters(Request $request): array
    {
        return [
            'search'                 => trim((string) $request->input('search', '')),
            'filter_customer_id'     => trim((string) $request->input('filter_customer_id', '')),
            'filter_market_group_id' => trim((string) $request->input('filter_market_group_id', '')),
            'filter_status'          => trim((string) $request->input('filter_status', '')),
            'order_type'             => trim((string) $request->input('order_type', $request->input('filter_type', ''))),
            'filter_relation_type'   => trim((string) $request->input('filter_relation_type', '')),
            'filter_approval'        => trim((string) $request->input('filter_approval', '')),
            'filter_order_code'      => trim((string) $request->input('filter_order_code', '')),
            'filter_supply_code'     => trim((string) $request->input('filter_supply_code', '')),
            'filter_min_amount'      => trim((string) $request->input('filter_min_amount', '')),
            'filter_max_amount'      => trim((string) $request->input('filter_max_amount', '')),
        ];
    }

    private function hasActiveCustomerFilters(array $filters): bool
    {
        return $filters['search'] !== ''
            || $filters['filter_customer_id'] !== ''
            || $filters['filter_market_group_id'] !== '';
    }

    private function hasActiveOrderFilters(array $filters): bool
    {
        return $filters['filter_status'] !== ''
            || $filters['order_type'] !== ''
            || $filters['filter_relation_type'] !== ''
            || $filters['filter_approval'] !== ''
            || $filters['filter_order_code'] !== ''
            || $filters['filter_supply_code'] !== ''
            || $filters['filter_min_amount'] !== ''
            || $filters['filter_max_amount'] !== '';
    }

    private function applyCustomerReportFilters($customerQuery, array $filters): void
    {
        if ($filters['search'] !== '') {
            $search = $filters['search'];
            $customerQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('customer_code', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }
        if ($filters['filter_customer_id'] !== '') {
            $customerQuery->where('id', $filters['filter_customer_id']);
        }
        if ($filters['filter_market_group_id'] !== '') {
            $customerQuery->whereInMarketGroups([$filters['filter_market_group_id']]);
        }
    }

    /**
     * Kiểm tra đơn hàng có khớp bộ lọc chi tiết (giống Lọc đơn hàng) ở trang Báo cáo Doanh thu hay không
     */
    private function matchesReportOrderFilters(Order $order, array $filters): bool
    {
        if (!$this->matchesOrderTypeFilter($order, $filters['order_type'] ?? '')) {
            return false;
        }

        if (($filters['filter_status'] ?? '') !== '') {
            $fs = $filters['filter_status'];
            if ($fs === 'edit_requested') {
                if (trim((string) ($order->edit_reason ?? '')) === '') {
                    return false;
                }
            } elseif ($order->status !== $fs) {
                return false;
            }
        }

        if (($filters['filter_relation_type'] ?? '') !== '') {
            $rel = $filters['filter_relation_type'];
            $code = trim((string) ($order->order_code ?? ''));
            $isBsCode = ($code !== '' && preg_match('/-\d+$/', $code) === 1);
            if ($rel === 'main') {
                if (!empty($order->relation_type) || !empty($order->parent_id) || $isBsCode) {
                    return false;
                }
            } elseif ($rel === 'additional') {
                if ($order->relation_type !== 'additional' && empty($order->parent_id) && !$isBsCode) {
                    return false;
                }
            } elseif (in_array($rel, ['rework', 'warranty'], true)) {
                if ($order->relation_type !== $rel) {
                    return false;
                }
            }
        }

        if (($filters['filter_approval'] ?? '') !== '') {
            $app = $filters['filter_approval'];
            if ($app === 'none' && (!empty($order->accountant_approved_by) || !empty($order->technical_approved_by))) {
                return false;
            }
            if ($app === 'accountant_only' && (empty($order->accountant_approved_by) || !empty($order->technical_approved_by))) {
                return false;
            }
            if ($app === 'both' && (empty($order->accountant_approved_by) || empty($order->technical_approved_by))) {
                return false;
            }
            if ($app === 'rejected' && trim((string) ($order->edit_reason ?? '')) === '') {
                return false;
            }
        }

        if (($filters['filter_order_code'] ?? '') !== '') {
            $oc = mb_strtolower(trim((string) $filters['filter_order_code']));
            $actualCode = mb_strtolower(trim((string) ($order->order_code ?: ('#' . $order->id))));
            if (!str_contains($actualCode, $oc)) {
                return false;
            }
        }

        if (($filters['filter_supply_code'] ?? '') !== '') {
            $sc = mb_strtolower(trim((string) $filters['filter_supply_code']));
            $matchedSupply = false;
            if ($order->relationLoaded('supplies')) {
                foreach ($order->supplies as $sup) {
                    $c = mb_strtolower((string) ($sup->order_supply_code ?? ''));
                    $n = mb_strtolower((string) ($sup->supply_name ?? ''));
                    if (str_contains($c, $sc) || str_contains($n, $sc)) {
                        $matchedSupply = true;
                        break;
                    }
                }
            }
            if (!$matchedSupply) {
                return false;
            }
        }

        if (($filters['filter_min_amount'] ?? '') !== '') {
            $rawMin = preg_replace('/[^\d]/', '', (string) $filters['filter_min_amount']);
            if ($rawMin !== '' && (float) ($order->total_amount ?? 0) < (float) $rawMin) {
                return false;
            }
        }

        if (($filters['filter_max_amount'] ?? '') !== '') {
            $rawMax = preg_replace('/[^\d]/', '', (string) $filters['filter_max_amount']);
            if ($rawMax !== '' && (float) ($order->total_amount ?? 0) > (float) $rawMax) {
                return false;
            }
        }

        return true;
    }

    /**
     * Kiểm tra đơn hàng có khớp bộ lọc Loại đơn ở trang Báo cáo Doanh thu hay không
     */
    private function matchesOrderTypeFilter(Order $order, ?string $orderTypeFilter): bool
    {
        $filter = trim((string) $orderTypeFilter);
        if ($filter === '') {
            return true;
        }
        if ($filter === 'warranty') {
            return $order->relation_type === 'warranty';
        }
        if ($filter === 'rework') {
            return $order->relation_type === 'rework';
        }
        if ($filter === 'additional') {
            $code = trim((string) ($order->order_code ?? ''));
            return $order->relation_type === 'additional'
                || !empty($order->parent_id)
                || ($code !== '' && preg_match('/-\d+$/', $code) === 1);
        }

        return strtolower((string) $order->type) === strtolower($filter);
    }

    /**
     * Xây dựng dữ liệu Sổ Theo Dõi Đơn Hàng (4 khối Chính/Bổ sung LIC & Kính + Tổng hợp KPI chuẩn Excel)
     */
    private function buildOrderTrackingReport($orders, float $debtTableRevenue): array
    {
        $validOrders = $orders->filter(function ($o) {
            return !in_array($o->status, ['draft', 'cancelled'], true)
                && $o->board_return_status !== 'returned'
                && !$o->isNhapKho();
        })->sortBy([
            fn($a, $b) => strcmp((string) $a->order_date, (string) $b->order_date),
            fn($a, $b) => $a->id <=> $b->id,
        ])->values();

        $emptyLicTotals = [
            'lic_main' => 0.0, 'lic_main_special' => 0.0, 'lic_main_excl_special' => 0.0,
            'sheets' => 0.0, 'sheets_special' => 0.0, 'area' => 0.0, 'area_special' => 0.0,
            'lic_flywood' => 0.0, 'lic_late_bm' => 0.0, 'lic_min_late_no_kd' => 0.0,
            'lic_discount_no_kd' => 0.0, 'lic_warranty' => 0.0,
            'lic_may_house_lic' => 0.0, 'lic_may_house_min_late' => 0.0,
            'count' => 0,
        ];
        $emptyGlassTotals = [
            'glass_main' => 0.0, 'sheets' => 0.0, 'area' => 0.0,
            'glass_may_house' => 0.0, 'glass_warranty' => 0.0,
            'count' => 0,
        ];

        $licMainRows = [];
        $licBsRows = [];
        $glassMainRows = [];
        $glassBsRows = [];
        $licMainTotals = $emptyLicTotals;
        $licBsTotals = $emptyLicTotals;
        $glassMainTotals = $emptyGlassTotals;
        $glassBsTotals = $emptyGlassTotals;
        $warrantyCount = 0;
        $totalAllSheets = 0.0;
        $totalAllArea = 0.0;

        foreach ($validOrders as $order) {
            $cls = $order->_tracking_cls ?? $this->classifyOrderForTracking($order);
            $bucket = $cls['bucket'];
            $amt = $cls['amount'];
            $sheets = $cls['sheets'];
            $area = $cls['area'];
            $totalAllSheets += $sheets;
            $totalAllArea += $area;
            if (in_array($bucket, ['lic_warranty', 'glass_warranty'], true)) {
                $warrantyCount++;
            }

            $baseRow = [
                'id'           => $order->id,
                'order_date'   => $order->order_date ? Carbon::parse($order->order_date)->format('d/m/Y') : '—',
                'customer_id'  => $order->customer_id,
                'customer_code'=> $order->customer?->customer_code ?? '—',
                'customer_name'=> $order->customer?->name ?? ($order->customer_name ?: 'Khách lẻ'),
                'is_special'   => $cls['is_special_customer'],
                'project_name' => $order->customer_name,
                'order_code'   => trim((string) ($order->order_code ?? '')) !== '' ? trim((string) $order->order_code) : ('#' . $order->id),
                'type'         => $order->type,
                'relation_type'=> $order->relation_type,
                'status'       => $order->status,
                'bucket'       => $bucket,
                'sheets'       => $sheets,
                'area'         => $area,
                'amount'       => $amt,
            ];

            if ($cls['group'] === 'glass') {
                $row = array_merge($baseRow, [
                    'glass_main'      => $bucket === 'glass_main' ? $amt : 0.0,
                    'glass_may_house' => $bucket === 'glass_may_house' ? $amt : 0.0,
                    'glass_warranty'  => $bucket === 'glass_warranty' ? $amt : 0.0,
                ]);
                if ($cls['is_supplementary']) {
                    $glassBsRows[] = $row;
                    $glassBsTotals['count']++;
                    $glassBsTotals['sheets'] += ($bucket === 'glass_main' ? $sheets : 0.0);
                    $glassBsTotals['area'] += $area;
                    $glassBsTotals[$bucket] += $amt;
                } else {
                    $glassMainRows[] = $row;
                    $glassMainTotals['count']++;
                    $glassMainTotals['sheets'] += ($bucket === 'glass_main' ? $sheets : 0.0);
                    $glassMainTotals['area'] += $area;
                    $glassMainTotals[$bucket] += $amt;
                }
            } else {
                $row = array_merge($baseRow, [
                    'lic_main'               => $bucket === 'lic_main' ? $amt : 0.0,
                    'lic_flywood'            => $bucket === 'lic_flywood' ? $amt : 0.0,
                    'lic_late_bm'            => $bucket === 'lic_late_bm' ? $amt : 0.0,
                    'lic_min_late_no_kd'     => $bucket === 'lic_min_late_no_kd' ? $amt : 0.0,
                    'lic_discount_no_kd'     => $bucket === 'lic_discount_no_kd' ? $amt : 0.0,
                    'lic_warranty'           => $bucket === 'lic_warranty' ? $amt : 0.0,
                    'lic_may_house_lic'      => $bucket === 'lic_may_house_lic' ? $amt : 0.0,
                    'lic_may_house_min_late' => $bucket === 'lic_may_house_min_late' ? $amt : 0.0,
                ]);
                $countPanelMetrics = ($bucket === 'lic_main');
                $isSpecialLic = $countPanelMetrics && $cls['is_special_customer'];
                if ($cls['is_supplementary']) {
                    $licBsRows[] = $row;
                    $licBsTotals['count']++;
                    if ($countPanelMetrics) {
                        $licBsTotals['sheets'] += $sheets;
                        $licBsTotals['area'] += $area;
                        if ($isSpecialLic) {
                            $licBsTotals['lic_main_special'] += $amt;
                            $licBsTotals['sheets_special'] += $sheets;
                            $licBsTotals['area_special'] += $area;
                        }
                    }
                    $licBsTotals[$bucket] += $amt;
                } else {
                    $licMainRows[] = $row;
                    $licMainTotals['count']++;
                    if ($countPanelMetrics) {
                        $licMainTotals['sheets'] += $sheets;
                        $licMainTotals['area'] += $area;
                        if ($isSpecialLic) {
                            $licMainTotals['lic_main_special'] += $amt;
                            $licMainTotals['sheets_special'] += $sheets;
                            $licMainTotals['area_special'] += $area;
                        }
                    }
                    $licMainTotals[$bucket] += $amt;
                }
            }
        }

        $licMainTotals['lic_main_excl_special'] = max(0, $licMainTotals['lic_main'] - $licMainTotals['lic_main_special']);
        $licBsTotals['lic_main_excl_special'] = max(0, $licBsTotals['lic_main'] - $licBsTotals['lic_main_special']);

        $sumLic = $licMainTotals['lic_main'] + $licBsTotals['lic_main'];
        $sumLicSpecial = $licMainTotals['lic_main_special'] + $licBsTotals['lic_main_special'];
        $sumLicExclSpecial = max(0, $sumLic - $sumLicSpecial);
        $sumLicSpecialSheets = $licMainTotals['sheets_special'] + $licBsTotals['sheets_special'];
        $sumLicSpecialArea = $licMainTotals['area_special'] + $licBsTotals['area_special'];
        $sumGlass = $glassMainTotals['glass_main'] + $glassBsTotals['glass_main'];
        $sumDiscountNoKd = $licMainTotals['lic_discount_no_kd'] + $licBsTotals['lic_discount_no_kd'];
        $sumFlywood = $licMainTotals['lic_flywood'] + $licBsTotals['lic_flywood'];
        $sumMinLateNoKd = $licMainTotals['lic_min_late_no_kd'] + $licBsTotals['lic_min_late_no_kd'];
        $sumLateBmKd = $licMainTotals['lic_late_bm'] + $licBsTotals['lic_late_bm'];
        $sumMayHouse = $licMainTotals['lic_may_house_lic'] + $licMainTotals['lic_may_house_min_late']
            + $licBsTotals['lic_may_house_lic'] + $licBsTotals['lic_may_house_min_late']
            + $glassMainTotals['glass_may_house'] + $glassBsTotals['glass_may_house'];
        $sumWarranty = $licMainTotals['lic_warranty'] + $licBsTotals['lic_warranty']
            + $glassMainTotals['glass_warranty'] + $glassBsTotals['glass_warranty'];

        $totalRevenue = $sumLic + $sumGlass + $sumDiscountNoKd + $sumFlywood + $sumMinLateNoKd + $sumLateBmKd + $sumMayHouse;

        return [
            'lic_main_rows'     => $licMainRows,
            'lic_bs_rows'       => $licBsRows,
            'glass_main_rows'   => $glassMainRows,
            'glass_bs_rows'     => $glassBsRows,
            'lic_main_totals'   => $licMainTotals,
            'lic_bs_totals'     => $licBsTotals,
            'glass_main_totals' => $glassMainTotals,
            'glass_bs_totals'   => $glassBsTotals,
            'counts'            => [
                'all'        => $validOrders->count(),
                'lic_main'   => count($licMainRows),
                'lic_bs'     => count($licBsRows),
                'glass_main' => count($glassMainRows),
                'glass_bs'   => count($glassBsRows),
            ],
            'summary'           => [
                'total_revenue'      => $totalRevenue,
                'debt_revenue'       => $debtTableRevenue,
                'diff_vs_debt'       => $totalRevenue - $debtTableRevenue,
                'lic'                       => $sumLic,
                'lic_chinh'                 => $licMainTotals['lic_main'],
                'lic_bs'                    => $licBsTotals['lic_main'],
                'lic_special'               => $sumLicSpecial,
                'lic_excl_special'          => $sumLicExclSpecial,
                'lic_sheets'                => $licMainTotals['sheets'] + $licBsTotals['sheets'],
                'lic_area'                  => round($licMainTotals['area'] + $licBsTotals['area'], 3),
                'lic_excl_special_sheets'   => max(0, ($licMainTotals['sheets'] + $licBsTotals['sheets']) - $sumLicSpecialSheets),
                'lic_excl_special_area'     => max(0, round(($licMainTotals['area'] + $licBsTotals['area']) - $sumLicSpecialArea, 3)),
                'glass'                     => $sumGlass,
                'glass_chinh'               => $glassMainTotals['glass_main'],
                'glass_bs'                  => $glassBsTotals['glass_main'],
                'glass_sheets'       => $glassMainTotals['sheets'] + $glassBsTotals['sheets'],
                'glass_area'         => round($glassMainTotals['area'] + $glassBsTotals['area'], 3),
                'discount_no_kd'     => $sumDiscountNoKd,
                'flywood'            => $sumFlywood,
                'min_late_no_kd'     => $sumMinLateNoKd,
                'late_bm_kd'         => $sumLateBmKd,
                'may_house'          => $sumMayHouse,
                'warranty'           => $sumWarranty,
                'warranty_count'     => $warrantyCount,
                'total_sheets'       => $totalAllSheets,
                'total_area'         => round($totalAllArea, 2),
                'main_orders_count'  => count($licMainRows) + count($glassMainRows),
                'bs_orders_count'    => count($licBsRows) + count($glassBsRows),
            ],
        ];
    }

    /**
     * Tạo Sheet 2: Theo_Doi_Don_Hang chuẩn bố cục file SO THEO DOI DON HANG T12.xlsx
     */
    private function appendOrderTrackingSheet(\PhpOffice\PhpSpreadsheet\Spreadsheet $spreadsheet, $orders, string $periodLabel): void
    {
        $report = $this->buildOrderTrackingReport($orders, 0);
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Theo_Doi_Don_Hang');

        $numFmt = '#,##0;#,##0;"-"';
        $qtyFmt = '#,##0.##;#,##0.##;"-"';
        $areaFmt = '#,##0.###;#,##0.###;"-"';

        // Dòng 1-3: Bảng tổng hợp đầu trang (A1:I3)
        $sheet->mergeCells('A1:D1')->setCellValue('A1', 'TỔNG DOANH SỐ ' . $periodLabel);
        $sheet->setCellValue('E1', '=C2+C3+E2+E3+G2+G3+I2');
        $sheet->setCellValue('F1', '=SUM(Bao_Cao_Doanh_Thu!I6,Bao_Cao_Doanh_Thu!K6,Bao_Cao_Doanh_Thu!L6,Bao_Cao_Doanh_Thu!P6,Bao_Cao_Doanh_Thu!Q6)');
        $sheet->setCellValue('G1', '=E1-F1');

        $sheet->mergeCells('A2:B2')->setCellValue('A2', 'DOANH SỐ LIC');
        $sheet->setCellValue('C2', '=E6+S6');
        $sheet->setCellValue('D2', 'DOANH SỐ CÁNH KÍNH');
        $sheet->setCellValue('E2', '=AG6+AO6');
        $sheet->setCellValue('F2', 'DOANH SỐ ĐƠN GG K TÍNH CHO KD');
        $sheet->setCellValue('G2', '=K6+Y6');
        $sheet->setCellValue('H2', 'ĐƠN FLYWOOD');
        $sheet->setCellValue('I2', '=H6+V6');

        $sheet->mergeCells('A3:B3')->setCellValue('A3', 'DOANH SỐ MIN/LATE K TÍNH SALES');
        $sheet->setCellValue('C3', '=J6+X6');
        $sheet->setCellValue('D3', 'DOANH SỐ LATE TÍNH CHO SALES');
        $sheet->setCellValue('E3', '=I6+W6');
        $sheet->setCellValue('F3', 'DOANH SỐ MAY HOUSE');
        $sheet->setCellValue('G3', '=M6+N6+AA6+AB6+AI6+AQ6');
        $sheet->setCellValue('H3', 'ĐƠN BẢO HÀNH');
        $sheet->setCellValue('I3', '=L6+Z6+AJ6+AR6');

        $sheet->mergeCells('J2:K2')->setCellValue('J2', 'DOANH SỐ LIC (TRỪ KH ĐẶC BIỆT)');
        $sheet->setCellValue('L2', $report['summary']['lic_excl_special']);
        $sheet->mergeCells('J3:K3')->setCellValue('J3', 'DOANH SỐ LIC KH ĐẶC BIỆT');
        $sheet->setCellValue('L3', $report['summary']['lic_special']);

        // Dòng 4-5: Tiêu đề 4 khối A..AR
        $sheet->mergeCells('A4:G4')->setCellValue('A4', 'DOANH SỐ LIC (ĐƠN CHÍNH)');
        $sheet->mergeCells('H4:H5')->setCellValue('H4', 'ĐƠN FLYWOOD');
        $sheet->mergeCells('I4:I5')->setCellValue('I4', 'DOANH SỐ LATE BM TÍNH CHO KD');
        $sheet->mergeCells('J4:J5')->setCellValue('J4', 'DOANH SỐ MIN/LATE K TÍNH CHO KD');
        $sheet->mergeCells('K4:K5')->setCellValue('K4', 'DOANH SỐ K TÍNH CHO KD/ĐƠN GIẢM GIÁ');
        $sheet->mergeCells('L4:L5')->setCellValue('L4', 'BẢO HÀNH');
        $sheet->mergeCells('M4:N4')->setCellValue('M4', 'GIA CÔNG CHO MAY HOUSE');

        $sheet->mergeCells('O4:U4')->setCellValue('O4', 'DOANH SỐ LIC (ĐƠN BỔ SUNG)');
        $sheet->mergeCells('V4:V5')->setCellValue('V4', 'ĐƠN FLYWOOD');
        $sheet->mergeCells('W4:W5')->setCellValue('W4', 'DOANH SỐ LATE TÍNH CHO KD');
        $sheet->mergeCells('X4:X5')->setCellValue('X4', 'DOANH SỐ MIN/LATE K TÍNH CHO KD');
        $sheet->mergeCells('Y4:Y5')->setCellValue('Y4', 'DOANH SỐ K TÍNH CHO KD/GIẢM GIÁ');
        $sheet->mergeCells('Z4:Z5')->setCellValue('Z4', 'BẢO HÀNH / SỬA TẤM');
        $sheet->mergeCells('AA4:AB4')->setCellValue('AA4', 'GIA CÔNG CHO MAY HOUSE');

        $sheet->mergeCells('AC4:AJ4')->setCellValue('AC4', 'DOANH SỐ KÍNH (ĐƠN CHÍNH)');
        $sheet->mergeCells('AK4:AR4')->setCellValue('AK4', 'DOANH SỐ KÍNH (ĐƠN BỔ SUNG)');

        $row5Map = [
            'A5' => 'Ngày đặt hàng', 'B5' => 'Mã KH', 'C5' => 'Tên xưởng', 'D5' => 'CHÍNH',
            'E5' => "Đơn chính, bán phôi,\nchỉ dán LIC", 'F5' => 'Tổng số cánh', 'G5' => 'm2',
            'M5' => 'LIC', 'N5' => 'MIN/LATE',
            'O5' => 'Ngày đặt hàng', 'P5' => 'Mã KH', 'Q5' => 'Tên xưởng', 'R5' => 'BS',
            'S5' => 'LIC', 'T5' => 'Tổng số cánh', 'U5' => 'm2',
            'AA5' => 'LIC', 'AB5' => 'MIN/LATE',
            'AC5' => 'Ngày đặt hàng', 'AD5' => 'Mã KH', 'AE5' => 'Tên xưởng', 'AF5' => 'CHÍNH',
            'AG5' => 'KÍNH', 'AH5' => 'Tổng số cánh', 'AI5' => 'GIA CÔNG CHO MAY HOUSE', 'AJ5' => 'ĐH BẢO HÀNH',
            'AK5' => 'Ngày đặt hàng', 'AL5' => 'Mã KH', 'AM5' => 'Tên xưởng', 'AN5' => 'BS',
            'AO5' => 'KÍNH', 'AP5' => 'Tổng số cánh', 'AQ5' => 'GIA CÔNG CHO MAY HOUSE', 'AR5' => 'ĐH BẢO HÀNH',
        ];
        foreach ($row5Map as $cellRef => $label) {
            $sheet->setCellValue($cellRef, $label);
        }

        $maxDataRows = max(
            1,
            count($report['lic_main_rows']),
            count($report['lic_bs_rows']),
            count($report['glass_main_rows']),
            count($report['glass_bs_rows'])
        );
        $endDataRow = 6 + $maxDataRows;

        // Dòng 6: SUM row
        foreach (['E','F','G','H','I','J','K','L','M','N','S','T','U','V','W','X','Y','Z','AA','AB','AG','AH','AI','AJ','AO','AP','AQ','AR'] as $c) {
            $sheet->setCellValue("{$c}6", "=SUM({$c}7:{$c}{$endDataRow})");
        }

        // Đổ dữ liệu 4 khối từ dòng 7
        foreach ($report['lic_main_rows'] as $i => $row) {
            $r = 7 + $i;
            $sheet->setCellValue("A{$r}", $row['order_date']);
            $sheet->setCellValueExplicit("B{$r}", (string) ($row['customer_code'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$r}", (string) ($row['customer_name'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("D{$r}", (string) ($row['order_code'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            if ($row['lic_main'] > 0) $sheet->setCellValue("E{$r}", $row['lic_main']);
            if ($row['lic_main'] > 0 && $row['sheets'] > 0) $sheet->setCellValue("F{$r}", $row['sheets']);
            if ($row['lic_main'] > 0 && $row['area'] > 0) $sheet->setCellValue("G{$r}", $row['area']);
            if ($row['lic_flywood'] > 0) $sheet->setCellValue("H{$r}", $row['lic_flywood']);
            if ($row['lic_late_bm'] > 0) $sheet->setCellValue("I{$r}", $row['lic_late_bm']);
            if ($row['lic_min_late_no_kd'] > 0) $sheet->setCellValue("J{$r}", $row['lic_min_late_no_kd']);
            if ($row['lic_discount_no_kd'] > 0) $sheet->setCellValue("K{$r}", $row['lic_discount_no_kd']);
            if ($row['lic_warranty'] > 0) $sheet->setCellValue("L{$r}", $row['lic_warranty']);
            if ($row['lic_may_house_lic'] > 0) $sheet->setCellValue("M{$r}", $row['lic_may_house_lic']);
            if ($row['lic_may_house_min_late'] > 0) $sheet->setCellValue("N{$r}", $row['lic_may_house_min_late']);
        }
        foreach ($report['lic_bs_rows'] as $i => $row) {
            $r = 7 + $i;
            $sheet->setCellValue("O{$r}", $row['order_date']);
            $sheet->setCellValueExplicit("P{$r}", (string) ($row['customer_code'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("Q{$r}", (string) ($row['customer_name'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("R{$r}", (string) ($row['order_code'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            if ($row['lic_main'] > 0) $sheet->setCellValue("S{$r}", $row['lic_main']);
            if ($row['lic_main'] > 0 && $row['sheets'] > 0) $sheet->setCellValue("T{$r}", $row['sheets']);
            if ($row['lic_main'] > 0 && $row['area'] > 0) $sheet->setCellValue("U{$r}", $row['area']);
            if ($row['lic_flywood'] > 0) $sheet->setCellValue("V{$r}", $row['lic_flywood']);
            if ($row['lic_late_bm'] > 0) $sheet->setCellValue("W{$r}", $row['lic_late_bm']);
            if ($row['lic_min_late_no_kd'] > 0) $sheet->setCellValue("X{$r}", $row['lic_min_late_no_kd']);
            if ($row['lic_discount_no_kd'] > 0) $sheet->setCellValue("Y{$r}", $row['lic_discount_no_kd']);
            if ($row['lic_warranty'] > 0) $sheet->setCellValue("Z{$r}", $row['lic_warranty']);
            if ($row['lic_may_house_lic'] > 0) $sheet->setCellValue("AA{$r}", $row['lic_may_house_lic']);
            if ($row['lic_may_house_min_late'] > 0) $sheet->setCellValue("AB{$r}", $row['lic_may_house_min_late']);
        }
        foreach ($report['glass_main_rows'] as $i => $row) {
            $r = 7 + $i;
            $sheet->setCellValue("AC{$r}", $row['order_date']);
            $sheet->setCellValueExplicit("AD{$r}", (string) ($row['customer_code'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("AE{$r}", (string) ($row['customer_name'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("AF{$r}", (string) ($row['order_code'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            if ($row['glass_main'] > 0) $sheet->setCellValue("AG{$r}", $row['glass_main']);
            if ($row['glass_main'] > 0 && $row['sheets'] > 0) $sheet->setCellValue("AH{$r}", $row['sheets']);
            if ($row['glass_may_house'] > 0) $sheet->setCellValue("AI{$r}", $row['glass_may_house']);
            if ($row['glass_warranty'] > 0) $sheet->setCellValue("AJ{$r}", $row['glass_warranty']);
        }
        foreach ($report['glass_bs_rows'] as $i => $row) {
            $r = 7 + $i;
            $sheet->setCellValue("AK{$r}", $row['order_date']);
            $sheet->setCellValueExplicit("AL{$r}", (string) ($row['customer_code'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("AM{$r}", (string) ($row['customer_name'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("AN{$r}", (string) ($row['order_code'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            if ($row['glass_main'] > 0) $sheet->setCellValue("AO{$r}", $row['glass_main']);
            if ($row['glass_main'] > 0 && $row['sheets'] > 0) $sheet->setCellValue("AP{$r}", $row['sheets']);
            if ($row['glass_may_house'] > 0) $sheet->setCellValue("AQ{$r}", $row['glass_may_house']);
            if ($row['glass_warranty'] > 0) $sheet->setCellValue("AR{$r}", $row['glass_warranty']);
        }

        // Styling Sheet 2
        $sheet->getStyle('A1:L3')->getFont()->setBold(true)->setName('Times New Roman')->setSize(10);
        $sheet->getStyle('A1:G1')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('FCE4D6');
        $sheet->getStyle('A2:L3')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('FFF2CC');
        $sheet->getStyle('E1:G1')->getNumberFormat()->setFormatCode($numFmt);
        foreach (['C2','E2','G2','I2','L2','C3','E3','G3','I3','L3'] as $cRef) {
            $sheet->getStyle($cRef)->getNumberFormat()->setFormatCode($numFmt);
        }

        $sheet->getStyle('A4:AR5')->getFont()->setBold(true)->setName('Times New Roman')->setSize(9.5);
        $sheet->getStyle('A4:AR5')->getAlignment()
            ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER)
            ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER)
            ->setWrapText(true);
        $sheet->getStyle('A4:N5')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('B7DEE8');
        $sheet->getStyle('O4:AB5')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('D4CEBA');
        $sheet->getStyle('AC4:AJ5')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('E2EFDA');
        $sheet->getStyle('AK4:AR5')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('FCE4D6');

        $sheet->getStyle('A6:AR6')->getFont()->setBold(true)->setName('Times New Roman')->setSize(10);
        $sheet->getStyle('A6:AR6')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('FFFF00');

        foreach (['E','H','I','J','K','L','M','N','S','V','W','X','Y','Z','AA','AB','AG','AI','AJ','AO','AQ','AR'] as $c) {
            $sheet->getStyle("{$c}6:{$c}{$endDataRow}")->getNumberFormat()->setFormatCode($numFmt);
        }
        foreach (['F','T','AH','AP'] as $c) {
            $sheet->getStyle("{$c}6:{$c}{$endDataRow}")->getNumberFormat()->setFormatCode($qtyFmt);
        }
        foreach (['G','U'] as $c) {
            $sheet->getStyle("{$c}6:{$c}{$endDataRow}")->getNumberFormat()->setFormatCode($areaFmt);
        }

        $sheet->getStyle("A1:AR{$endDataRow}")->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                    'color' => ['rgb' => '000000'],
                ],
            ],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);
        $sheet->getRowDimension(2)->setRowHeight(24);
        $sheet->getRowDimension(3)->setRowHeight(24);
        $sheet->getRowDimension(4)->setRowHeight(26);
        $sheet->getRowDimension(5)->setRowHeight(30);
        $sheet->getRowDimension(6)->setRowHeight(22);

        for ($ci = 1; $ci <= 44; $ci++) {
            $colL = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($ci);
            $sheet->getColumnDimension($colL)->setWidth(14);
        }
        $sheet->getColumnDimension('C')->setWidth(24);
        $sheet->getColumnDimension('Q')->setWidth(24);
        $sheet->getColumnDimension('AE')->setWidth(24);
        $sheet->getColumnDimension('AM')->setWidth(24);
        $sheet->freezePane('A7');
    }

    /**
     * Xuất file Excel Bảng Tổng Hợp Doanh Số Theo Tháng & Lũy Kế Năm (Tab 3)
     */
    public function exportYearlySummary(Request $request)
    {
        $this->raiseResourceLimits();

        $currentUser = auth()->user();
        $canViewAll = $currentUser && $currentUser->canViewAllMarketGroups();
        $filterUserId = $canViewAll ? $request->input('user_id') : null;

        $summaryYear = (int) $request->input('summary_year', $request->input('year', now()->year));
        if ($summaryYear < 2020 || $summaryYear > 2099) {
            $summaryYear = (int) now()->year;
        }

        $reportFilters = $this->extractReportFilters($request);
        $customerQuery = Customer::whereNotIn('customer_code', ['NK', 'NHAPKHO'])
            ->whereRaw('LOWER(TRIM(name)) NOT IN (?, ?)', ['nhập kho', 'nhap kho']);
        if ($canViewAll) {
            if (!empty($filterUserId)) {
                $customerQuery->whereHas('users', fn($q) => $q->where('users.id', $filterUserId));
            }
        } elseif ($currentUser) {
            $customerQuery->whereInMarketGroups($currentUser->effectiveOrderMarketGroupIds());
        }
        if ($this->hasActiveCustomerFilters($reportFilters)) {
            $this->applyCustomerReportFilters($customerQuery, $reportFilters);
        }
        $customerIds = $customerQuery->pluck('id')->all();

        $summary = $this->buildYearlyRevenueSummary($summaryYear, $customerIds, $reportFilters);

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Tong_Hop_Doanh_Thu_' . $summaryYear);

        $numFmt = '#,##0;#,##0;"-"';
        $monthFmt = '#,##0';

        // Header Rows 1-2: STT | MÔ TẢ | 1.YEAR (T1 | ĐẾN T1) .. 12.YEAR (T12 | ĐẾN T12)
        $sheet->mergeCells('A1:A2')->setCellValue('A1', 'STT');
        $sheet->mergeCells('B1:B2')->setCellValue('B1', 'MÔ TẢ');

        for ($m = 1; $m <= 12; $m++) {
            $colMIdx = 3 + ($m - 1) * 2;
            $colCIdx = $colMIdx + 1;
            $colM = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colMIdx);
            $colC = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colCIdx);

            $sheet->mergeCells("{$colM}1:{$colC}1")->setCellValueExplicit("{$colM}1", "{$m}.{$summaryYear}", \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue("{$colM}2", "T{$m}");
            $sheet->setCellValue("{$colC}2", "ĐẾN T{$m}");
        }

        // Data Rows 3..10 (8 dòng chỉ tiêu)
        foreach ($summary['rows'] as $idx => $rowDef) {
            $r = 3 + $idx;
            $key = $rowDef['key'];
            $sheet->setCellValue("A{$r}", $idx + 1);
            $sheet->setCellValue("B{$r}", $rowDef['label']);

            for ($m = 1; $m <= 12; $m++) {
                $colMIdx = 3 + ($m - 1) * 2;
                $colCIdx = $colMIdx + 1;
                $colM = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colMIdx);
                $colC = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colCIdx);

                $mVal = (float) ($summary['monthly'][$key][$m] ?? 0);
                if ($mVal != 0.0) {
                    $sheet->setCellValue("{$colM}{$r}", $mVal);
                }

                if ($m === 1) {
                    $sheet->setCellValue("{$colC}{$r}", "={$colM}{$r}");
                } else {
                    $prevCumCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colMIdx - 1);
                    $sheet->setCellValue("{$colC}{$r}", "={$prevCumCol}{$r}+{$colM}{$r}");
                }
            }
        }

        // Row 11: TỔNG DOANH SỐ
        $totalRow = 11;
        $sheet->mergeCells("A{$totalRow}:B{$totalRow}")->setCellValue("A{$totalRow}", 'TỔNG DOANH SỐ');
        for ($ci = 3; $ci <= 26; $ci++) {
            $colL = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($ci);
            $sheet->setCellValue("{$colL}{$totalRow}", "=SUM({$colL}3:{$colL}10)");
        }

        // Styling khớp mẫu Excel
        $sheet->getStyle('A1:Z2')->applyFromArray([
            'font' => ['bold' => true, 'name' => 'Times New Roman', 'size' => 11, 'color' => ['rgb' => '003399']],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F4B084']],
            'alignment' => [
                'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getStyle('C2:Z2')->getFont()->getColor()->setRGB('C00000');
        $sheet->getStyle('C1:Z1')->getFont()->getColor()->setRGB('C00000');

        $sheet->getStyle('A3:A10')->applyFromArray([
            'font' => ['bold' => true, 'name' => 'Times New Roman', 'size' => 11, 'color' => ['rgb' => '003399']],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
        ]);
        $sheet->getStyle('B3:B10')->applyFromArray([
            'font' => ['bold' => true, 'name' => 'Times New Roman', 'size' => 11, 'color' => ['rgb' => '003399']],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT],
        ]);
        $sheet->getStyle('C3:Z10')->applyFromArray([
            'font' => ['bold' => false, 'name' => 'Times New Roman', 'size' => 11, 'color' => ['rgb' => '003399']],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT],
        ]);
        for ($m = 1; $m <= 12; $m++) {
            $colM = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(3 + ($m - 1) * 2);
            $colC = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(4 + ($m - 1) * 2);
            $sheet->getStyle("{$colM}3:{$colM}10")->getNumberFormat()->setFormatCode($monthFmt);
            $sheet->getStyle("{$colC}3:{$colC}10")->getNumberFormat()->setFormatCode($numFmt);
            $sheet->getStyle("{$colM}11:{$colC}11")->getNumberFormat()->setFormatCode($numFmt);
        }

        $sheet->getStyle("A{$totalRow}:Z{$totalRow}")->applyFromArray([
            'font' => ['bold' => true, 'name' => 'Times New Roman', 'size' => 12, 'color' => ['rgb' => 'FF0000']],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F4B084']],
            'alignment' => ['vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle("A{$totalRow}:B{$totalRow}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("C{$totalRow}:Z{$totalRow}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);

        $sheet->getStyle("A1:Z{$totalRow}")->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                    'color' => ['rgb' => '000000'],
                ],
            ],
        ]);

        $sheet->getRowDimension(1)->setRowHeight(24);
        $sheet->getRowDimension(2)->setRowHeight(24);
        for ($r = 3; $r <= 10; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(22);
        }
        $sheet->getRowDimension(11)->setRowHeight(26);

        $sheet->getColumnDimension('A')->setWidth(6);
        $sheet->getColumnDimension('B')->setWidth(38);
        for ($ci = 3; $ci <= 26; $ci++) {
            $colL = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($ci);
            $sheet->getColumnDimension($colL)->setWidth(17);
        }
        $sheet->freezePane('C3');

        $filename = "Tong_Hop_Doanh_Thu_{$summaryYear}.xlsx";
        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /**
     * Tổng hợp 8 dòng chỉ tiêu doanh số theo từng tháng (T1..T12) và lũy kế (ĐẾN T1..ĐẾN T12) trong 1 năm
     */
    private function buildYearlyRevenueSummary(int $summaryYear, array $customerIds, array $reportFilters): array
    {
        $rowDefs = [
            ['key' => 'lic_main',           'label' => 'DOANH SỐ LIC'],
            ['key' => 'lic_min_late_no_kd', 'label' => 'DOANH SỐ MIN/LATE K TÍNH SALES'],
            ['key' => 'glass_main',         'label' => 'DOANH SỐ CÁNH KÍNH'],
            ['key' => 'lic_late_bm',        'label' => 'DOANH SỐ LATE BM TÍNH CHO SALES'],
            ['key' => 'lic_discount_no_kd', 'label' => 'DOANH SỐ ĐƠN GG K TÍNH CHO KD'],
            ['key' => 'may_house',          'label' => 'DOANH SỐ MAY HOUSE'],
            ['key' => 'lic_flywood',        'label' => 'ĐƠN FLYWOOD'],
            ['key' => 'warranty',           'label' => 'ĐƠN BẢO HÀNH'],
        ];

        $monthly = [];
        $cumulative = [];
        foreach ($rowDefs as $def) {
            $monthly[$def['key']] = array_fill(1, 12, 0.0);
            $cumulative[$def['key']] = array_fill(1, 12, 0.0);
        }

        $yearStart = "{$summaryYear}-01-01 00:00:00";
        $yearEnd = "{$summaryYear}-12-31 23:59:59";
        $hasOrderFilters = $this->hasActiveOrderFilters($reportFilters);
        $needsSuppliesFilter = ($reportFilters['filter_supply_code'] ?? '') !== '';

        $bucketToRowKey = [
            'lic_main'               => 'lic_main',
            'lic_min_late_no_kd'     => 'lic_min_late_no_kd',
            'glass_main'             => 'glass_main',
            'lic_late_bm'            => 'lic_late_bm',
            'lic_discount_no_kd'     => 'lic_discount_no_kd',
            'lic_may_house_lic'      => 'may_house',
            'lic_may_house_min_late' => 'may_house',
            'glass_may_house'        => 'may_house',
            'lic_flywood'            => 'lic_flywood',
            'lic_warranty'           => 'warranty',
            'glass_warranty'         => 'warranty',
        ];

        $customersMap = collect();
        if (!empty($customerIds)) {
            $customersMap = Customer::whereIn('id', $customerIds)
                ->get(['id', 'customer_code', 'name', 'is_special'])
                ->keyBy('id');

            foreach (array_chunk($customerIds, 1000) as $cidChunk) {
                $ordersChunk = Order::whereIn('customer_id', $cidChunk)
                    ->whereNotNhapKho()
                    ->whereNotIn('status', ['draft', 'cancelled'])
                    ->where(function ($q) {
                        $q->whereNull('board_return_status')
                          ->orWhere('board_return_status', '!=', 'returned');
                    })
                    ->whereBetween('order_date', [$yearStart, $yearEnd])
                    ->get([
                        'id', 'parent_id', 'order_code', 'customer_id', 'customer_name', 'total_amount',
                        'type', 'relation_type', 'board_return_status', 'order_date', 'customer_policy',
                        'notes', 'edit_reason', 'accountant_approved_by', 'technical_approved_by',
                        'additional_discount_percent', 'additional_discount_amount', 'status',
                    ]);

                if ($ordersChunk->isEmpty()) {
                    continue;
                }

                foreach ($ordersChunk as $ord) {
                    if ($ord->customer_id && $customersMap->has($ord->customer_id)) {
                        $ord->setRelation('customer', $customersMap->get($ord->customer_id));
                    }
                }

                if ($needsSuppliesFilter) {
                    $ordersChunk->loadMissing('supplies:id,order_id,supply_name,order_supply_code');
                }

                $reworkMinLateChunk = $ordersChunk->filter(fn($o) => strtolower((string) $o->type) === 'min_late' || $o->relation_type === 'rework')->values();
                if ($reworkMinLateChunk->isNotEmpty()) {
                    (new \Illuminate\Database\Eloquent\Collection($reworkMinLateChunk->all()))
                        ->loadMissing([
                            'supplies:id,order_id,supply_name,order_supply_code',
                            'supplies.minLateItems:id,order_supply_id,name',
                        ]);
                }

                foreach ($ordersChunk as $order) {
                    if ($hasOrderFilters && !$this->matchesReportOrderFilters($order, $reportFilters)) {
                        continue;
                    }
                    $rawOd = $order->getRawOriginal('order_date') ?? (string) $order->order_date;
                    $m = (int) substr((string) $rawOd, 5, 2);
                    if ($m < 1 || $m > 12) {
                        continue;
                    }

                    $cls = $this->classifyOrderForTracking($order, false);
                    $rowKey = $bucketToRowKey[$cls['bucket']] ?? 'lic_main';
                    $monthly[$rowKey][$m] += $cls['amount'];
                }
            }
        }

        $totalMonth = array_fill(1, 12, 0.0);
        $totalCumulative = array_fill(1, 12, 0.0);

        foreach ($rowDefs as $def) {
            $k = $def['key'];
            $running = 0.0;
            for ($m = 1; $m <= 12; $m++) {
                $val = $monthly[$k][$m];
                $running += $val;
                $cumulative[$k][$m] = $running;
                $totalMonth[$m] += $val;
                $totalCumulative[$m] += $running;
            }
        }

        return [
            'year'             => $summaryYear,
            'rows'             => $rowDefs,
            'monthly'          => $monthly,
            'cumulative'       => $cumulative,
            'total_month'      => $totalMonth,
            'total_cumulative' => $totalCumulative,
        ];
    }

    /**
     * Báo cáo Tiền Về & Phân bổ tiền về theo thứ tự ưu tiên (chuyển hướng vào tab trong Báo cáo doanh thu)
     */
    public function collections(Request $request)
    {
        $query = $request->query();
        if (isset($query['segment']) && !isset($query['col_segment'])) {
            $query['col_segment'] = $query['segment'];
            unset($query['segment']);
        }
        $query['tab'] = 'collections';
        return redirect()->route('reports.revenue', $query);
    }

    /**
     * Xuất Excel Báo cáo Tiền Về & Phân bổ tiền về
     */
    public function exportCollections(Request $request)
    {
        $this->raiseResourceLimits();

        $data = $this->buildCollectionsReportData($request);
        $rows = $data['tableRows'];
        $totals = $data['totals'];
        $viewMode = $data['viewMode'];
        $month = $data['month'];
        $year = $data['year'];
        $fromDate = $data['fromDate'];
        $toDate = $data['toDate'];
        $selectedDate = $data['selectedDate'];

        $periodText = match ($viewMode) {
            'month' => "THÁNG {$month}/{$year}",
            'range' => 'TỪ ' . Carbon::parse($fromDate)->format('d/m/Y') . ' ĐẾN ' . Carbon::parse($toDate)->format('d/m/Y'),
            default => 'NGÀY ' . Carbon::parse($selectedDate)->format('d/m/Y'),
        };

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Bao_Cao_Tien_Ve');

        $sheet->mergeCells('A1:N1')->setCellValue('A1', "BÁO CÁO TIỀN VỀ & PHÂN BỔ DOANH THU ({$periodText})");
        $sheet->mergeCells('A2:N2')->setCellValue('A2', 'Thứ tự ưu tiên: (1) Min-Late -> (2) Flywood -> (3) Late BM -> (4) Cánh Kính -> (5) Acrylic -> Dư chuyển tháng sau');

        $headers = [
            'A' => 'STT',
            'B' => 'Mã KH',
            'C' => 'Khách hàng',
            'D' => 'Công nợ đầu kỳ (₫)',
            'E' => 'Dư tháng trước (+) (₫)',
            'F' => 'Tiền thu trong kỳ (₫)',
            'G' => 'Tổng tiền về (₫)',
            'H' => 'Tiền về Min-Late (₫)',
            'I' => 'Tiền về Flywood (₫)',
            'J' => 'Tiền về Late BM (₫)',
            'K' => 'Tiền về Cánh Kính (₫)',
            'L' => 'Tiền về Acrylic (₫)',
            'M' => 'Dư chuyển tháng sau (₫)',
            'N' => 'Công nợ cuối kỳ (₫)',
        ];
        foreach ($headers as $col => $text) {
            $sheet->setCellValue("{$col}4", $text);
        }

        // Row 5: Tổng cộng
        $dataStartRow = 6;
        $dataEndRow = $dataStartRow + max(0, count($rows) - 1);
        $sheet->mergeCells('A5:C5')->setCellValue('A5', 'TỔNG CỘNG (' . count($rows) . ' KH)');
        if (count($rows) > 0) {
            foreach (['D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N'] as $colL) {
                $sheet->setCellValue("{$colL}5", "=SUM({$colL}{$dataStartRow}:{$colL}{$dataEndRow})");
            }
        } else {
            foreach (['D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N'] as $colL) {
                $sheet->setCellValue("{$colL}5", 0);
            }
        }

        foreach ($rows as $idx => $r) {
            $rowIdx = $dataStartRow + $idx;
            $sheet->setCellValue("A{$rowIdx}", $idx + 1);
            $sheet->setCellValueExplicit("B{$rowIdx}", (string) ($r['customer_code'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$rowIdx}", (string) ($r['customer_name'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue("D{$rowIdx}", round((float) $r['start_month_debt']));
            $sheet->setCellValue("E{$rowIdx}", round((float) $r['carryover_in']));
            $sheet->setCellValue("F{$rowIdx}", round((float) $r['cash_paid_in_period']));
            $sheet->setCellValue("G{$rowIdx}", round((float) $r['paid_in_period']));
            $sheet->setCellValue("H{$rowIdx}", round((float) $r['alloc_min_late']));
            $sheet->setCellValue("I{$rowIdx}", round((float) $r['alloc_flywood']));
            $sheet->setCellValue("J{$rowIdx}", round((float) $r['alloc_late_bm']));
            $sheet->setCellValue("K{$rowIdx}", round((float) $r['alloc_glass']));
            $sheet->setCellValue("L{$rowIdx}", round((float) $r['alloc_acrylic']));
            $sheet->setCellValue("M{$rowIdx}", round((float) $r['alloc_excess']));
            $sheet->setCellValue("N{$rowIdx}", round((float) $r['end_day_debt']));
        }

        $lastRow = max(5, $dataEndRow);
        $numFmt = '#,##0;-#,##0;"-"';
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13)->setName('Times New Roman');
        $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(10)->setName('Times New Roman');
        $sheet->getStyle('A4:N4')->applyFromArray([
            'font' => ['bold' => true, 'name' => 'Times New Roman', 'size' => 10.5],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E7E5E4']],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER, 'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $sheet->getStyle('G4')->getFill()->getStartColor()->setRGB('FEF3C7');
        $sheet->getStyle('A5:N5')->applyFromArray([
            'font' => ['bold' => true, 'name' => 'Times New Roman', 'size' => 10.5, 'color' => ['rgb' => '713F12']],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FEF9C3']],
        ]);
        $sheet->getStyle("D5:N{$lastRow}")->getNumberFormat()->setFormatCode($numFmt);
        $sheet->getStyle("D5:N{$lastRow}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("A4:N{$lastRow}")->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
        ]);

        $sheet->getRowDimension(1)->setRowHeight(24);
        $sheet->getRowDimension(4)->setRowHeight(30);
        $sheet->getRowDimension(5)->setRowHeight(22);

        $sheet->getColumnDimension('A')->setWidth(6);
        $sheet->getColumnDimension('B')->setWidth(12);
        $sheet->getColumnDimension('C')->setWidth(30);
        foreach (['D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N'] as $colL) {
            $sheet->getColumnDimension($colL)->setWidth(18);
        }
        $sheet->freezePane('D6');

        $fileSuffix = match ($viewMode) {
            'month' => sprintf('Thang_%02d_%d', $month, $year),
            'range' => Carbon::parse($fromDate)->format('Ymd') . '_den_' . Carbon::parse($toDate)->format('Ymd'),
            default => Carbon::parse($selectedDate)->format('Ymd'),
        };
        $filename = "Bao_Cao_Tien_Ve_{$fileSuffix}.xlsx";

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /**
     * Xây dựng dữ liệu Báo cáo Tiền Về theo Tháng (mặc định) / Ngày / Khoảng ngày
     * với công thức phân bổ tiền về theo thứ tự: Min-Late -> Flywood -> Late BM -> Kính -> Acrylic.
     */
    private function buildCollectionsReportData(Request $request): array
    {
        $currentUser = auth()->user();
        $canViewAll = $currentUser && $currentUser->canViewAllMarketGroups();
        $isAdmin = $currentUser && $currentUser->hasRole('Admin');

        $todayDate = now()->toDateString();
        $period = $this->resolveReportPeriod($request, 'month');
        $viewMode        = $period['viewMode'];
        $datePreset      = $period['datePreset'];
        $filterStartDate = $period['filterStartDate'];
        $filterEndDate   = $period['filterEndDate'];
        $selectedDate    = $period['selectedDate'];
        $selectedCarbon  = $period['selectedCarbon'];
        $year            = $period['year'];
        $month           = $period['month'];
        $fromDate        = $period['fromDate'];
        $toDate          = $period['toDate'];
        $startOfMonth    = $period['startOfMonth'];
        $endOfMonth      = $period['endOfMonth'];
        $periodStartStr  = $period['periodStartStr'];
        $periodEndStr    = $period['periodEndStr'];

        $customerQuery = Customer::with('users:id,name')
            ->whereNotIn('customer_code', ['NK', 'NHAPKHO'])
            ->whereRaw('LOWER(TRIM(name)) NOT IN (?, ?)', ['nhập kho', 'nhap kho'])
            ->orderBy('customer_code');

        $filterUserId = null;
        if ($canViewAll) {
            $filterUserId = $request->input('user_id');
            if (!empty($filterUserId)) {
                $customerQuery->whereHas('users', fn($q) => $q->where('users.id', $filterUserId));
            }
            $staffUsers = User::whereDoesntHave('roles', fn($q) => $q->where('name', 'Admin'))
                ->where(fn($q) => $q->whereNull('role_id')->orWhereHas('role', fn($rq) => $rq->where('name', '!=', 'Admin')))
                ->where('email', '!=', 'admin@kbtech.com')
                ->where('id', '!=', 1)
                ->orderBy('name')
                ->get(['id', 'name', 'user_code']);
            $marketGroups = MarketGroup::orderBy('name')->get(['id', 'name']);
        } else {
            if ($currentUser) {
                $userMarketGroupIds = $currentUser->effectiveOrderMarketGroupIds();
                $customerQuery->whereInMarketGroups($userMarketGroupIds);
                $marketGroups = MarketGroup::whereIn('id', $userMarketGroupIds)->orderBy('name')->get(['id', 'name']);
            } else {
                $marketGroups = collect();
            }
            $staffUsers = collect();
        }

        $reportFilters = $this->extractReportFilters($request);
        $search = $reportFilters['search'];
        $orderTypeFilter = $reportFilters['order_type'];

        $customerCols = ['id', 'customer_code', 'name', 'phone', 'debt', 'is_special'];
        if ($this->hasActiveCustomerFilters($reportFilters)) {
            $filterCustomers = (clone $customerQuery)->get(['id', 'customer_code', 'name']);
            $this->applyCustomerReportFilters($customerQuery, $reportFilters);
            $customers = $customerQuery->get($customerCols);
        } else {
            $customers = $customerQuery->get($customerCols);
            $filterCustomers = $customers;
        }
        $customersById = $customers->keyBy('id');
        $customerIds = $customers->pluck('id')->all();

        // Quét từ đầu năm trước để tính số dư tiền về lũy kế mang sang giữa các tháng (kể cả T12 -> T1 năm mới)
        $calcStartDate = min($startOfMonth, ($year - 1) . '-01-01');

        $monthOrders = new \Illuminate\Database\Eloquent\Collection();
        $monthPayments = new \Illuminate\Database\Eloquent\Collection();
        if (!empty($customerIds)) {
            foreach (array_chunk($customerIds, 1000) as $cidChunk) {
                $chunkOrders = Order::whereIn('customer_id', $cidChunk)
                    ->whereNotNhapKho()
                    ->whereNotIn('status', ['draft', 'cancelled'])
                    ->where('order_date', '>=', $calcStartDate . ' 00:00:00')
                    ->get([
                        'id', 'parent_id', 'order_code', 'customer_id', 'customer_name', 'total_amount',
                        'type', 'relation_type', 'board_return_status', 'order_date', 'customer_policy',
                        'notes', 'edit_reason', 'accountant_approved_by', 'technical_approved_by',
                        'additional_discount_percent', 'additional_discount_amount', 'status',
                    ]);
                foreach ($chunkOrders as $co) {
                    $monthOrders->push($co);
                }

                $chunkPayments = CustomerPayment::whereIn('customer_id', $cidChunk)
                    ->where('payment_date', '>=', $calcStartDate)
                    ->get(['id', 'customer_id', 'amount', 'payment_date', 'payment_method']);
                foreach ($chunkPayments as $cp) {
                    $monthPayments->push($cp);
                }
            }
        }

        foreach ($monthOrders as $mo) {
            $rawOd = $mo->getRawOriginal('order_date') ?? (string) $mo->order_date;
            $mo->_date_str = substr((string) $rawOd, 0, 10);
            if ($mo->customer_id && $customersById->has($mo->customer_id)) {
                $mo->setRelation('customer', $customersById->get($mo->customer_id));
            }
        }
        foreach ($monthPayments as $mp) {
            $rawPd = $mp->getRawOriginal('payment_date') ?? (string) $mp->payment_date;
            $mp->_date_str = substr((string) $rawPd, 0, 10);
        }

        $histMinLateOrders = $monthOrders->filter(function ($mo) use ($calcStartDate, $periodEndStr) {
            return $mo->_date_str >= $calcStartDate
                && $mo->_date_str <= $periodEndStr
                && ($mo->type === 'min_late' || $mo->relation_type === 'rework')
                && $mo->relation_type !== 'warranty'
                && $mo->board_return_status !== 'returned';
        })->values();
        if ($histMinLateOrders->isNotEmpty()) {
            (new \Illuminate\Database\Eloquent\Collection($histMinLateOrders->all()))
                ->loadMissing([
                    'supplies:id,order_id,supply_name,order_supply_code',
                    'supplies.minLateItems:id,order_supply_id,name',
                ]);
        }

        // Lọc chi tiết khác (không lọc theo order_type trước khi chạy waterfall để bảo toàn thứ tự ưu tiên phân bổ tiền về)
        $nonTypeFilters = $reportFilters;
        $nonTypeFilters['order_type'] = '';
        $hasNonTypeOrderFilters = $this->hasActiveOrderFilters($nonTypeFilters);
        if ($nonTypeFilters['filter_supply_code'] !== '' && $monthOrders->isNotEmpty()) {
            $monthOrders->loadMissing('supplies:id,order_id,supply_name,order_supply_code');
        }

        $allocateWaterfall = static function (float $availableCash, array $revs): array {
            $rem = max(0.0, $availableCash);
            $allocMinLate = min($rem, max(0.0, $revs['min_late'] ?? 0.0)); $rem -= $allocMinLate;
            $allocFlywood = min($rem, max(0.0, $revs['flywood'] ?? 0.0));  $rem -= $allocFlywood;
            $allocLateBm  = min($rem, max(0.0, $revs['late_bm'] ?? 0.0));  $rem -= $allocLateBm;
            $allocGlass   = min($rem, max(0.0, $revs['glass'] ?? 0.0));    $rem -= $allocGlass;
            $allocAcrylic = min($rem, max(0.0, $revs['acrylic'] ?? 0.0));  $rem -= $allocAcrylic;
            return [
                'min_late' => $allocMinLate,
                'flywood'  => $allocFlywood,
                'late_bm'  => $allocLateBm,
                'glass'    => $allocGlass,
                'acrylic'  => $allocAcrylic,
                'excess'   => $rem,
            ];
        };

        $classifyCollectionBucket = function (Order $ro): string {
            if ($ro->relation_type === 'rework' && strtolower((string) $ro->type) !== 'glass' && $ro->hasGvSupplies()) {
                return 'acrylic';
            }
            $oTypeLower = strtolower((string) $ro->type);
            if ($oTypeLower === 'acrylic') {
                return 'acrylic';
            }
            if ($oTypeLower === 'glass') {
                return 'glass';
            }
            if ($oTypeLower === 'flywood') {
                return 'flywood';
            }
            if ($oTypeLower === 'min_late_bm') {
                return 'late_bm';
            }
            if ($oTypeLower === 'min_late' && $this->classifyOrderForTracking($ro, false)['bucket'] === 'lic_late_bm') {
                return 'late_bm';
            }
            return 'min_late';
        };

        $monthOrdersByCust = $monthOrders->groupBy('customer_id');
        $monthPaymentsByCust = $monthPayments->groupBy('customer_id');
        $selectedYm = substr($startOfMonth, 0, 7);

        $allRows = [];
        foreach ($customers as $cust) {
            $currentDebt = (float) ($cust->debt ?? 0);
            $cMonthOrders = $monthOrdersByCust->get($cust->id, collect());
            $cMonthPayments = $monthPaymentsByCust->get($cust->id, collect());

            $ordersFromCalcStartToNow = 0.0;
            $ordersFromMonthToNow = 0.0;
            $ordersAfterPeriod = 0.0;
            $priorMonthRevs = [];
            $prePeriodMonthRevs = ['min_late' => 0.0, 'flywood' => 0.0, 'late_bm' => 0.0, 'glass' => 0.0, 'acrylic' => 0.0];
            $periodRevs = ['min_late' => 0.0, 'flywood' => 0.0, 'late_bm' => 0.0, 'glass' => 0.0, 'acrylic' => 0.0];

            foreach ($cMonthOrders as $mo) {
                $dStr = $mo->_date_str;
                $amt = (float) $mo->total_amount;
                if ($mo->board_return_status !== 'returned') {
                    $ordersFromCalcStartToNow += $amt;
                    if ($dStr >= $startOfMonth) {
                        $ordersFromMonthToNow += $amt;
                    }
                    if ($dStr > $periodEndStr) {
                        $ordersAfterPeriod += $amt;
                    }
                }

                $isReworkGvOrder = ($mo->relation_type === 'rework') && strtolower((string) $mo->type) !== 'glass' && $mo->hasGvSupplies();
                if ($dStr > $periodEndStr || $mo->relation_type === 'warranty' || ($mo->relation_type === 'rework' && !$isReworkGvOrder) || $mo->board_return_status === 'returned') {
                    continue;
                }
                if ($dStr >= $periodStartStr) {
                    if ($hasNonTypeOrderFilters && !$this->matchesReportOrderFilters($mo, $nonTypeFilters)) {
                        continue;
                    }
                    $periodRevs[$classifyCollectionBucket($mo)] += $amt;
                } else {
                    $ym = substr($dStr, 0, 7);
                    if ($ym < $selectedYm) {
                        if (!isset($priorMonthRevs[$ym])) {
                            $priorMonthRevs[$ym] = ['min_late' => 0.0, 'flywood' => 0.0, 'late_bm' => 0.0, 'glass' => 0.0, 'acrylic' => 0.0];
                        }
                        $priorMonthRevs[$ym][$classifyCollectionBucket($mo)] += $amt;
                    } else {
                        $prePeriodMonthRevs[$classifyCollectionBucket($mo)] += $amt;
                    }
                }
            }

            $paymentsFromCalcStartToNow = 0.0;
            $paymentsFromMonthToNow = 0.0;
            $paymentsAfterPeriod = 0.0;
            $priorMonthCash = [];
            $prePeriodMonthCash = 0.0;
            $cCashPaidInPeriod = 0.0;

            foreach ($cMonthPayments as $mp) {
                $dStr = $mp->_date_str;
                $amt = (float) $mp->amount;
                $pm = (string) ($mp->payment_method ?? 'transfer');

                $paymentsFromCalcStartToNow += $amt;
                if ($dStr >= $startOfMonth) {
                    $paymentsFromMonthToNow += $amt;
                }
                if ($dStr > $periodEndStr) {
                    $paymentsAfterPeriod += $amt;
                }

                $isRealCash = in_array($pm, ['cash', 'transfer', 'other'], true) && $amt > 0;
                if (!$isRealCash || $dStr > $periodEndStr) {
                    continue;
                }
                if ($dStr >= $periodStartStr) {
                    $cCashPaidInPeriod += $amt;
                } else {
                    $ym = substr($dStr, 0, 7);
                    if ($ym < $selectedYm) {
                        $priorMonthCash[$ym] = ($priorMonthCash[$ym] ?? 0.0) + $amt;
                    } else {
                        $prePeriodMonthCash += $amt;
                    }
                }
            }

            // Tính dư chuyển từ trước đầu kỳ mô phỏng (nếu trước năm tính toán khách đã trả dư)
            $calcStartDebt = $currentDebt - ($ordersFromCalcStartToNow - $paymentsFromCalcStartToNow);
            $carryover = max(0.0, -$calcStartDebt);

            // Mô phỏng từng tháng trước tháng đang xem để dồn đúng phần dư chưa phân bổ sang tháng sau
            $priorMonths = array_values(array_unique(array_merge(array_keys($priorMonthRevs), array_keys($priorMonthCash))));
            sort($priorMonths);
            foreach ($priorMonths as $ym) {
                $mCash = (float) ($priorMonthCash[$ym] ?? 0.0);
                $mRevs = $priorMonthRevs[$ym] ?? ['min_late' => 0.0, 'flywood' => 0.0, 'late_bm' => 0.0, 'glass' => 0.0, 'acrylic' => 0.0];
                $mAlloc = $allocateWaterfall($carryover + $mCash, $mRevs);
                $carryover = $mAlloc['excess'];
            }

            // Nếu đang xem Ngày hoặc Khoảng ngày giữa tháng, cộng/trừ qua các ngày đầu tháng trước periodStartStr
            if ($periodStartStr > $startOfMonth) {
                $preAlloc = $allocateWaterfall($carryover + $prePeriodMonthCash, $prePeriodMonthRevs);
                $carryover = $preAlloc['excess'];
            }

            $cCarryoverIn = $carryover;
            $cPaidInPeriod = $cCarryoverIn + $cCashPaidInPeriod;
            $alloc = $allocateWaterfall($cPaidInPeriod, $periodRevs);

            $revMinLate = $periodRevs['min_late'];
            $revFlywood = $periodRevs['flywood'];
            $revLateBm  = $periodRevs['late_bm'];
            $revGlass   = $periodRevs['glass'];
            $revAcrylic = $periodRevs['acrylic'];

            $totalPeriodRev = $revMinLate + $revFlywood + $revLateBm + $revGlass + $revAcrylic;
            $cStartMonthDebt = $currentDebt - ($ordersFromMonthToNow - $paymentsFromMonthToNow);
            $cEndDayDebt = $currentDebt - ($ordersAfterPeriod - $paymentsAfterPeriod);

            $allRows[] = [
                'customer_id'         => $cust->id,
                'customer_code'       => $cust->customer_code ?? '—',
                'customer_name'       => $cust->name,
                'customer_phone'      => $cust->phone,
                'is_special'          => (bool) ($cust->is_special ?? false),
                'users'               => $cust->users,
                'start_month_debt'    => $cStartMonthDebt,
                'end_day_debt'        => $cEndDayDebt,
                'carryover_in'        => $cCarryoverIn,
                'cash_paid_in_period' => $cCashPaidInPeriod,
                'paid_in_period'      => $cPaidInPeriod,
                'rev_min_late'        => $revMinLate,
                'rev_flywood'         => $revFlywood,
                'rev_late_bm'         => $revLateBm,
                'rev_glass'           => $revGlass,
                'rev_acrylic'         => $revAcrylic,
                'total_rev'           => $totalPeriodRev,
                'alloc_min_late'      => $alloc['min_late'],
                'alloc_flywood'       => $alloc['flywood'],
                'alloc_late_bm'       => $alloc['late_bm'],
                'alloc_glass'         => $alloc['glass'],
                'alloc_acrylic'       => $alloc['acrylic'],
                'alloc_excess'        => $alloc['excess'],
                'has_payment'         => $cPaidInPeriod > 0,
                'has_activity'        => ($cPaidInPeriod > 0 || $totalPeriodRev > 0),
            ];
        }

        // Lọc theo loại đơn (nếu user chọn lọc trong modal) mà không làm sai lệch thứ tự phân bổ waterfall
        if ($orderTypeFilter !== '') {
            $typeNorm = strtolower($orderTypeFilter);
            $allRows = array_values(array_filter($allRows, function ($r) use ($typeNorm) {
                return match ($typeNorm) {
                    'min_late', 'lic' => ($r['rev_min_late'] > 0 || $r['alloc_min_late'] > 0),
                    'flywood'         => ($r['rev_flywood'] > 0 || $r['alloc_flywood'] > 0),
                    'min_late_bm'     => ($r['rev_late_bm'] > 0 || $r['alloc_late_bm'] > 0),
                    'glass'           => ($r['rev_glass'] > 0 || $r['alloc_glass'] > 0),
                    'acrylic'         => ($r['rev_acrylic'] > 0 || $r['alloc_acrylic'] > 0),
                    default           => $r['has_activity'],
                };
            }));
        }

        // Sắp xếp khách đặc biệt (is_special) lên đầu, sau đó ưu tiên khách có tiền về nhiều
        usort($allRows, function ($a, $b) {
            if ($b['is_special'] !== $a['is_special']) {
                return (int) $b['is_special'] <=> (int) $a['is_special'];
            }
            if ($b['paid_in_period'] !== $a['paid_in_period']) {
                return $b['paid_in_period'] <=> $a['paid_in_period'];
            }
            if ($b['total_rev'] !== $a['total_rev']) {
                return $b['total_rev'] <=> $a['total_rev'];
            }
            return strcmp((string) $a['customer_code'], (string) $b['customer_code']);
        });

        $segment = $request->input('col_segment', $request->input('segment', 'has_payment'));
        if (!in_array($segment, ['has_payment', 'special', 'active', 'excess', 'all'], true)) {
            $segment = 'has_payment';
        }

        $counts = [
            'all'         => count($allRows),
            'has_payment' => count(array_filter($allRows, fn($r) => $r['has_payment'])),
            'special'     => count(array_filter($allRows, fn($r) => $r['is_special'])),
            'active'      => count(array_filter($allRows, fn($r) => $r['has_activity'])),
            'excess'      => count(array_filter($allRows, fn($r) => $r['alloc_excess'] > 0)),
        ];

        $tableRows = match ($segment) {
            'has_payment' => array_values(array_filter($allRows, fn($r) => $r['has_payment'])),
            'special'     => array_values(array_filter($allRows, fn($r) => $r['is_special'])),
            'active'      => array_values(array_filter($allRows, fn($r) => $r['has_activity'])),
            'excess'      => array_values(array_filter($allRows, fn($r) => $r['alloc_excess'] > 0)),
            default       => $allRows,
        };

        $totals = [
            'start_month_debt'    => array_sum(array_column($tableRows, 'start_month_debt')),
            'end_day_debt'        => array_sum(array_column($tableRows, 'end_day_debt')),
            'carryover_in'        => array_sum(array_column($tableRows, 'carryover_in')),
            'cash_paid_in_period' => array_sum(array_column($tableRows, 'cash_paid_in_period')),
            'paid_in_period'      => array_sum(array_column($tableRows, 'paid_in_period')),
            'rev_min_late'     => array_sum(array_column($tableRows, 'rev_min_late')),
            'rev_flywood'      => array_sum(array_column($tableRows, 'rev_flywood')),
            'rev_late_bm'      => array_sum(array_column($tableRows, 'rev_late_bm')),
            'rev_glass'        => array_sum(array_column($tableRows, 'rev_glass')),
            'rev_acrylic'      => array_sum(array_column($tableRows, 'rev_acrylic')),
            'total_rev'        => array_sum(array_column($tableRows, 'total_rev')),
            'alloc_min_late'   => array_sum(array_column($tableRows, 'alloc_min_late')),
            'alloc_flywood'    => array_sum(array_column($tableRows, 'alloc_flywood')),
            'alloc_late_bm'    => array_sum(array_column($tableRows, 'alloc_late_bm')),
            'alloc_glass'      => array_sum(array_column($tableRows, 'alloc_glass')),
            'alloc_acrylic'    => array_sum(array_column($tableRows, 'alloc_acrylic')),
            'alloc_excess'     => array_sum(array_column($tableRows, 'alloc_excess')),
        ];

        $activeFilterCount = 0;
        if ($viewMode !== 'month' || $year !== (int) now()->year || $month !== (int) now()->month) {
            $activeFilterCount++;
        }
        if ($segment !== 'has_payment') $activeFilterCount++;
        if (!empty($filterUserId)) $activeFilterCount++;
        foreach (['search', 'filter_customer_id', 'filter_market_group_id', 'order_type', 'filter_status', 'filter_relation_type', 'filter_approval', 'filter_order_code', 'filter_supply_code', 'filter_min_amount', 'filter_max_amount'] as $fk) {
            if (($reportFilters[$fk] ?? '') !== '') {
                $activeFilterCount++;
            }
        }

        $selectedStaffUser = ($isAdmin && !empty($filterUserId)) ? User::find($filterUserId) : null;
        $dateMode = ($viewMode === 'day') ? 'day' : 'month';
        $dateVal = ($dateMode === 'month') ? sprintf('%04d-%02d', $year, $month) : $selectedDate;
        $isFiltered = $activeFilterCount > 0;

        return compact(
            'viewMode', 'segment', 'counts', 'activeFilterCount', 'isFiltered',
            'selectedDate', 'selectedCarbon', 'year', 'month', 'fromDate', 'toDate', 'todayDate',
            'tableRows', 'totals', 'staffUsers', 'filterUserId', 'selectedStaffUser',
            'search', 'orderTypeFilter', 'filterCustomers', 'marketGroups', 'reportFilters',
            'dateMode', 'dateVal', 'datePreset', 'filterStartDate', 'filterEndDate', 'periodStartStr', 'periodEndStr'
        );
    }
}
