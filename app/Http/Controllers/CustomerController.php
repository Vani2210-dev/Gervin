<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerDebtSnapshot;
use App\Models\MarketGroup;
use App\Services\CustomerDebtImportService;
use App\Support\ExcelFilterHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class CustomerController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:view customer',   ['only' => ['index', 'show', 'exportExcel', 'exportBulkLedgersExcel', 'exportLedgerExcel', 'exportOrdersExcel', 'exportPaymentsExcel', 'excelValues']]);
        $this->middleware('permission:add customer',    ['only' => ['store']]);
        $this->middleware('permission:edit customer',   ['only' => ['update', 'syncMonthlyDiscountPreview', 'syncMonthlyDiscountApply']]);
        $this->middleware('permission:delete customer', ['only' => ['destroy']]);
    }

    public function index(Request $request)
    {
        $perPage = max(1, min(500, (int) $request->input('per_page', 10)));
        $search  = $request->input('search', '');
        
        // Unified Date Filter
        $dateFilter = $this->getDateFilterParams($request);
        $startDate = $dateFilter['start_date'];
        $endDate = $dateFilter['end_date'];
        $dateLabel = $dateFilter['label'];
        $dateMode = $dateFilter['preset'];
        $dateVal = $request->input('date_val', '');

        $user = auth()->user();
        $query = Customer::query();

        if ($user && !$user->canViewAllMarketGroups()) {
            $userMarketGroupIds = $user->marketGroups()->pluck('market_groups.id');
            $query->whereInMarketGroups($userMarketGroupIds);
        }

        if ($request->filled('filter_market_group_id')) {
            $query->whereInMarketGroups([$request->filter_market_group_id]);
        }

        if ($request->filled('filter_customer_id')) {
            $query->where('id', $request->filter_customer_id);
        }

        $debtLevel = $request->input('filter_debt_level');
        if ($debtLevel && !$endDate) {
            switch ($debtLevel) {
                case '0-10':
                    $query->whereBetween('debt', [0, 10000000]);
                    break;
                case '10-30':
                    $query->whereBetween('debt', [10000000, 30000000]);
                    break;
                case '30-50':
                    $query->whereBetween('debt', [30000000, 50000000]);
                    break;
                case '50-100':
                    $query->whereBetween('debt', [50000000, 100000000]);
                    break;
                case '100-150':
                    $query->whereBetween('debt', [100000000, 150000000]);
                    break;
                case '150+':
                    $query->where('debt', '>', 150000000);
                    break;
            }
        }

        if ($request->filled('filter_is_retail')) {
            if ($request->filter_is_retail === '1' || $request->filter_is_retail === 'retail') {
                $query->where('is_retail', true);
            } elseif ($request->filter_is_retail === '0' || $request->filter_is_retail === 'agency') {
                $query->where('is_retail', false);
            }
        }

        $customersQuery = $query->when($search, function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%$search%")
                        ->orWhere('customer_code', 'like', "%$search%")
                        ->orWhere('phone', 'like', "%$search%");
                });
            })
            ->when($request->filled('filter_customer_code'), function ($q) use ($request) {
                $q->where('customer_code', 'like', "%{$request->filter_customer_code}%");
            })
            ->when($request->filled('filter_name'), function ($q) use ($request) {
                $q->where('name', 'like', "%{$request->filter_name}%");
            })
            ->when($request->filled('filter_phone'), function ($q) use ($request) {
                $q->where('phone', 'like', "%{$request->filter_phone}%");
            });

        $noOrderFilter = $this->applyNoOrderFilter($customersQuery, $request);
        $noOrderPeriod = $noOrderFilter['period'];
        $noOrderValue  = $noOrderFilter['value'];
        $noOrderUnit   = $noOrderFilter['unit'];
        $noOrderLabel  = $noOrderFilter['label'];
        $sortBy        = $this->resolveCustomerSort($request);

        $filterReconcile = trim((string) $request->input('filter_reconcile', ''));
        $reconcileSnapshotDate = trim((string) $request->input('snapshot_date', ''));
        if ($reconcileSnapshotDate === '' && $endDate) {
            $reconcileSnapshotDate = $endDate;
        }
        if ($filterReconcile !== '' && $reconcileSnapshotDate !== '') {
            if ($filterReconcile === 'has_snapshot') {
                $customersQuery->whereHas('debtSnapshots', function ($q) use ($reconcileSnapshotDate) {
                    $q->whereDate('snapshot_date', $reconcileSnapshotDate);
                });
            } elseif ($filterReconcile === 'no_snapshot') {
                $customersQuery->whereDoesntHave('debtSnapshots', function ($q) use ($reconcileSnapshotDate) {
                    $q->whereDate('snapshot_date', $reconcileSnapshotDate);
                });
            } elseif (in_array($filterReconcile, ['diff', 'matched'], true)) {
                $scopedDebts = (clone $customersQuery)->pluck('debt', 'id')->all();
                $reconcileIds = app(CustomerDebtImportService::class)->getFilteredCustomerIdsForReconcile($scopedDebts, $reconcileSnapshotDate, $filterReconcile);
                $customersQuery->whereIn('id', empty($reconcileIds) ? [-1] : $reconcileIds);
            }
        }

        // Xác định tháng tính doanh thu Acrylic & chiết khấu tháng
        $discountMonth = now()->format('Y-m');
        if ($request->filled('discount_month')) {
            $discountMonth = $request->input('discount_month');
        } elseif ($dateMode === 'last_month') {
            $discountMonth = now()->subMonth()->format('Y-m');
        } elseif ($dateMode === 'this_month') {
            $discountMonth = now()->format('Y-m');
        } elseif ($startDate && $endDate) {
            try {
                $sYm = \Carbon\Carbon::parse($startDate)->format('Y-m');
                $eYm = \Carbon\Carbon::parse($endDate)->format('Y-m');
                if ($sYm === $eYm) {
                    $discountMonth = $sYm;
                }
            } catch (\Throwable $e) {}
        }

        $discountDate = \Carbon\Carbon::parse($discountMonth . '-01');
        $discountMonthLabel = $discountDate->format('m/Y');
        $discountMonthStart = $discountDate->copy()->startOfMonth()->toDateTimeString();
        $discountMonthEnd   = $discountDate->copy()->endOfMonth()->toDateTimeString();

        // Tính tổng hợp toàn bộ khách hàng có chính sách chiết khấu tháng (trong phạm vi quyền xem)
        $policyScopeQuery = Customer::query()->whereNotNull('monthly_discount_policy');
        if ($user && !$user->canViewAllMarketGroups()) {
            $userMarketGroupIds = $user->marketGroups()->pluck('market_groups.id');
            $policyScopeQuery->whereInMarketGroups($userMarketGroupIds);
        }
        $policyCustomers = $policyScopeQuery->get();
        $policyCustomerIds = $policyCustomers->pluck('id')->all();

        $policyAcrylicOrdersByCustomer = \App\Models\Order::getLicOrdersByCustomer(
            $policyCustomerIds,
            $discountMonthStart,
            $discountMonthEnd
        );

        $eligibleCustomerIds = [];
        $appliedCustomerIds  = [];
        $hasPolicyActiveIds  = [];
        $eligibleDiscountTotal = 0;

        foreach ($policyCustomers as $pc) {
            $pCalc = $pc->calculateMonthlyDiscount($discountMonth, $policyAcrylicOrdersByCustomer->get($pc->id, collect()));
            if ($pCalc['has_policy']) {
                $hasPolicyActiveIds[] = $pc->id;
            }
            if ($pCalc['is_applied']) {
                $appliedCustomerIds[] = $pc->id;
            } elseif ($pCalc['is_eligible'] && $pCalc['discount_amount'] > 0) {
                $eligibleCustomerIds[] = $pc->id;
                $eligibleDiscountTotal += $pCalc['discount_amount'];
            }
        }

        $eligibleDiscountCount = count($eligibleCustomerIds);
        $appliedDiscountCount  = count($appliedCustomerIds);

        // Lọc theo trạng thái chiết khấu tháng nếu người dùng chọn
        $filterDiscountStatus = $request->input('filter_discount_status', '');
        if ($filterDiscountStatus === 'eligible') {
            $customersQuery->whereIn('id', empty($eligibleCustomerIds) ? [-1] : $eligibleCustomerIds);
        } elseif ($filterDiscountStatus === 'applied') {
            $customersQuery->whereIn('id', empty($appliedCustomerIds) ? [-1] : $appliedCustomerIds);
        } elseif ($filterDiscountStatus === 'has_policy') {
            $customersQuery->whereIn('id', empty($hasPolicyActiveIds) ? [-1] : $hasPolicyActiveIds);
        }

        $matchingQuery = clone $customersQuery;
        $matchingCustomerDebts = $matchingQuery->pluck('debt', 'id')->all();

        $debtAsOfDateLabel = $endDate ? \Carbon\Carbon::parse($endDate)->format('d/m/Y') : null;
        $debtAsOfByCustomer = [];
        if ($endDate && !empty($matchingCustomerDebts)) {
            $reconcileAtEnd = app(CustomerDebtImportService::class)->getReconciliationMap(
                array_keys($matchingCustomerDebts),
                $matchingCustomerDebts,
                $endDate
            );
            foreach ($reconcileAtEnd as $cid => $rec) {
                $debtAsOfByCustomer[$cid] = (float) ($rec['pm_debt_at_snapshot'] ?? 0);
            }

            if ($debtLevel) {
                $filteredIdsByDebt = [];
                foreach ($debtAsOfByCustomer as $cid => $val) {
                    $pass = match ($debtLevel) {
                        '0-10'    => $val >= 0 && $val <= 10000000,
                        '10-30'   => $val >= 10000000 && $val <= 30000000,
                        '30-50'   => $val >= 30000000 && $val <= 50000000,
                        '50-100'  => $val >= 50000000 && $val <= 100000000,
                        '100-150' => $val >= 100000000 && $val <= 150000000,
                        '150+'    => $val > 150000000,
                        default   => true,
                    };
                    if ($pass) {
                        $filteredIdsByDebt[] = $cid;
                    }
                }
                $customersQuery->whereIn('id', empty($filteredIdsByDebt) ? [-1] : $filteredIdsByDebt);
                $debtAsOfByCustomer = array_intersect_key($debtAsOfByCustomer, array_flip($filteredIdsByDebt));
                $matchingCustomerDebts = array_intersect_key($matchingCustomerDebts, array_flip($filteredIdsByDebt));
            }
        }

        // Áp dụng bộ lọc Excel theo cột từ query params (toàn bộ DB)
        $this->applyCustomerExcelFilters($customersQuery, $request, [
            'start_date'                     => $startDate,
            'end_date'                       => $endDate,
            'discount_month'                 => $discountMonth,
            'discount_month_start'           => $discountMonthStart,
            'discount_month_end'             => $discountMonthEnd,
            'debt_as_of_by_customer'         => $debtAsOfByCustomer,
            'policy_customers_by_id'         => $policyCustomers->keyBy('id'),
            'policy_acrylic_orders_by_cust'  => $policyAcrylicOrdersByCustomer,
        ]);

        // Đồng bộ lại tập ID khớp sau khi lọc Excel để các thẻ KPI tổng đếm chuẩn xác
        if (!empty(ExcelFilterHelper::parseFilters($request))) {
            $matchingCustomerDebts = (clone $customersQuery)->pluck('debt', 'id')->all();
            if ($endDate) {
                $debtAsOfByCustomer = array_intersect_key($debtAsOfByCustomer, $matchingCustomerDebts);
            }
        }

        $matchingCustomerIds = collect(array_keys($matchingCustomerDebts));
        $totalCustomersCount = $matchingCustomerIds->count();
        $totalDebtSum = $endDate
            ? array_sum($debtAsOfByCustomer)
            : array_sum($matchingCustomerDebts);

        $customersQuery->with(['marketGroup', 'marketGroups', 'users'])
            ->withLastOrderDate();

        $excelSort = ExcelFilterHelper::parseSort($request);
        if ($excelSort) {
            $this->applyCustomerExcelSort($customersQuery, $excelSort['col'], $excelSort['dir'], [
                'start_date'                     => $startDate,
                'end_date'                       => $endDate,
                'discount_month'                 => $discountMonth,
                'discount_month_start'           => $discountMonthStart,
                'discount_month_end'             => $discountMonthEnd,
                'debt_as_of_by_customer'         => $debtAsOfByCustomer,
                'policy_customers_by_id'         => $policyCustomers->keyBy('id'),
                'policy_acrylic_orders_by_cust'  => $policyAcrylicOrdersByCustomer,
            ]);
        } else {
            $this->applyCustomerSort($customersQuery, $sortBy);
        }

        $customers = $customersQuery
            ->paginate($perPage)
            ->withQueryString();

        $paidStartDate = $startDate;
        $paidEndDate   = $endDate;

        // Batch-load đơn DS Lic cho các khách hàng ở trang hiện tại chưa có trong danh sách policy
        $pageCustomerIds = $customers->pluck('id')->all();
        $missingPageIds = array_values(array_diff($pageCustomerIds, $policyCustomerIds));
        $extraAcrylicOrdersByCustomer = \App\Models\Order::getLicOrdersByCustomer(
            $missingPageIds,
            $discountMonthStart,
            $discountMonthEnd
        );
        $pageRevenueMap = $this->computeCustomerRevenueMap($pageCustomerIds, $startDate, $endDate);

        foreach ($customers as $c) {
            $cPaymentQuery = $c->customerPayments();
            if ($paidStartDate) $cPaymentQuery->where('payment_date', '>=', $paidStartDate);
            if ($paidEndDate)   $cPaymentQuery->where('payment_date', '<=', $paidEndDate);
            $c->period_paid = $cPaymentQuery->sum('amount');

            $revInfo = $pageRevenueMap[$c->id] ?? ['revenue' => 0.0, 'count' => 0];
            $c->period_revenue      = (float) $revInfo['revenue'];
            $c->period_orders_count = (int) $revInfo['count'];

            $ordersForCustomer = $policyAcrylicOrdersByCustomer->has($c->id)
                ? $policyAcrylicOrdersByCustomer->get($c->id)
                : $extraAcrylicOrdersByCustomer->get($c->id, collect());

            $calc = $c->calculateMonthlyDiscount($discountMonth, $ordersForCustomer);
            $c->monthly_acrylic_revenue        = $calc['acrylic_revenue'];
            $c->monthly_acrylic_count          = $calc['acrylic_count'];
            $c->monthly_discount_percent       = $calc['discount_percent'];
            $c->monthly_discount_amount        = $calc['discount_amount'];
            $c->monthly_discount_is_applied    = $calc['is_applied'];
            $c->monthly_discount_has_policy    = $calc['has_policy'];
            $c->monthly_discount_is_active     = $calc['is_policy_active'];
            $c->monthly_discount_amount_needed = $calc['amount_needed'];
            $c->monthly_discount_next_percent  = $calc['next_tier']['percent'] ?? 0;
            $c->display_debt                   = $endDate
                ? ($debtAsOfByCustomer[$c->id] ?? (float) $c->total_debt)
                : (float) $c->total_debt;
        }

        $this->attachLastOrderStats($customers);

        $allPaidQuery = \App\Models\CustomerPayment::whereIn('customer_id', $matchingCustomerIds);
        if ($paidStartDate) $allPaidQuery->where('payment_date', '>=', $paidStartDate);
        if ($paidEndDate)   $allPaidQuery->where('payment_date', '<=', $paidEndDate);
        $totalPeriodPaidSum = $allPaidQuery->sum('amount');

        $preDiscountMonthStr = $request->filled('discount_month')
            ? $discountMonth
            : ($paidEndDate ? \Carbon\Carbon::parse($paidEndDate)->format('Y-m') : $discountMonth);
        $preDiscountMonthDate = \Carbon\Carbon::parse($preDiscountMonthStr . '-01');
        $preDiscountMonthStart = $preDiscountMonthDate->copy()->startOfMonth()->toDateString();
        $preDiscountMonthEnd = $preDiscountMonthDate->copy()->endOfMonth()->toDateString();
        if ($paidEndDate && $paidEndDate < $preDiscountMonthEnd) {
            $preDiscountMonthEnd = $paidEndDate;
        }
        $preDiscountMonthLabel = $preDiscountMonthDate->format('m/Y');

        $totalDiscountDeductedSum = (float) \App\Models\CustomerPayment::whereIn('customer_id', $matchingCustomerIds)
            ->where('payment_method', 'discount')
            ->whereDate('payment_date', '>=', $preDiscountMonthStart)
            ->whereDate('payment_date', '<=', $preDiscountMonthEnd)
            ->sum('amount');
        $totalPreDiscountDebtSum = (float) $totalDebtSum + $totalDiscountDeductedSum;

        $matchingIdsArr = $matchingCustomerIds->all();
        $totalPeriodRevenueSum = empty($matchingIdsArr)
            ? 0.0
            : (float) ($this->buildValidRevenueOrdersQuery($matchingIdsArr, $startDate, $endDate)
                ->selectRaw('COALESCE(SUM(ROUND(COALESCE(total_amount, 0), -3)), 0) as total_rev')
                ->value('total_rev') ?? 0.0);

        $baseScopedQuery = Customer::query();
        if ($user && !$user->canViewAllMarketGroups()) {
            $userMarketGroupIds = $user->marketGroups()->pluck('market_groups.id');
            $baseScopedQuery->whereInMarketGroups($userMarketGroupIds);
        }

        $newCustQuery = (clone $baseScopedQuery);
        if ($paidStartDate) $newCustQuery->where('created_at', '>=', $paidStartDate . ' 00:00:00');
        if ($paidEndDate)   $newCustQuery->where('created_at', '<=', $paidEndDate . ' 23:59:59');
        $newCustomersCount = $newCustQuery->count();

        $users = [];
        if ($user && ($user->can('assign customer') || $user->hasRole('Admin'))) {
            $users = \App\Models\User::whereDoesntHave('roles', function ($q) {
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
        }

        // Get allowed customers for select dropdown filter
        $filterQuery = Customer::query();
        if ($user && !$user->canViewAllMarketGroups()) {
            $userMarketGroupIds = $user->marketGroups()->pluck('market_groups.id');
            $filterQuery->whereInMarketGroups($userMarketGroupIds);
            $marketGroups = \App\Models\MarketGroup::whereIn('id', $userMarketGroupIds)->orderBy('name')->get();
        } else {
            $marketGroups = \App\Models\MarketGroup::orderBy('name')->get();
        }
        $filterCustomers = $filterQuery->orderBy('name')->get();

        return view('customers.index', compact(
            'customers', 'perPage', 'search', 'users', 'filterCustomers', 'marketGroups',
            'startDate', 'endDate', 'paidStartDate', 'paidEndDate',
            'totalCustomersCount', 'totalDebtSum', 'totalPreDiscountDebtSum', 'totalDiscountDeductedSum', 'preDiscountMonthLabel', 'totalPeriodPaidSum', 'totalPeriodRevenueSum',
            'newCustomersCount',
            'dateMode', 'dateVal', 'dateLabel',
            'startDate', 'endDate', 'debtAsOfDateLabel',
            'discountMonth', 'discountMonthLabel',
            'eligibleDiscountCount', 'eligibleDiscountTotal', 'appliedDiscountCount', 'filterDiscountStatus',
            'noOrderPeriod', 'noOrderValue', 'noOrderUnit', 'noOrderLabel', 'sortBy'
        ));
    }

    public function show(Request $request, Customer $customer)
    {
        $user = auth()->user();
        abort_unless($customer->isAccessibleBy($user), 403, 'Bạn không có quyền xem thông tin khách hàng này.');

        $customer->load(['marketGroup', 'marketGroups', 'users']);

        // Stats calculations
        $allOrders = $customer->orders()->with('orderPayments')->get();
        $validOrders = $allOrders->filter(function($o) {
            return !in_array($o->status, ['draft', 'cancelled']) && $o->board_return_status !== 'returned';
        });

        $totalOrdersCount = $validOrders->count();
        $totalOrdersAmount = $validOrders->sum(function($o) {
            return round($o->total_amount, -3);
        });

        // Tổng đã thu = tổng các đợt thanh toán thực tế của khách hàng (customer_payments)
        $totalPaid = $customer->customerPayments()->sum('amount');
        $totalDebt = $customer->total_debt;

        $statusCounts = $allOrders->groupBy('status')->map->count();

        $statusLabels = [
            'draft'         => 'Nháp',
            'pending'       => 'Chờ xử lý',
            'transferred'   => 'Chuyển sản xuất',
            'in_production' => 'Đang sản xuất',
            'completed'     => 'Hoàn thành',
            'cancelled'     => 'Đã hủy',
        ];

        // Filters for Orders
        $perPage   = (int) $request->input('per_page', 10);
        $search    = $request->input('search', '');
        $status    = $request->input('status', 'all');
        $dateMode  = $request->input('date_mode', 'all');
        $dateVal   = $request->input('date_val', '');

        [$ledgerMonthInput, $startDate, $endDate] = $this->resolveCustomerLedgerPeriodParams($request);

        $ordersQuery = $customer->orders()->with([
            'orderPayments',
            'supplies.items',
            'supplies.minLateItems',
            'supplies.glassItems',
            'paymentDetails'
        ])
            ->when($search, function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('order_code', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%");
                });
            })
            ->when($status && $status !== 'all', function ($q) use ($status) {
                $q->where('status', $status);
            })
            ->when($startDate, function ($q) use ($startDate) {
                $q->where('order_date', '>=', $startDate . ' 00:00:00');
            })
            ->when($endDate, function ($q) use ($endDate) {
                $q->where('order_date', '<=', $endDate . ' 23:59:59');
            })
            ->orderBy('order_date', 'desc')
            ->orderBy('id', 'desc');

        $orders = $ordersQuery->paginate($perPage)->withQueryString();

        foreach ($orders as $o) {
            $o->paid = $o->orderPayments->sum('amount');
            $o->debt = (in_array($o->status, ['draft', 'cancelled']) || $o->board_return_status === 'returned') ? 0 : max(0, round($o->total_amount ?? 0, -3) - $o->paid);
        }

        // Customer payments with date filtering
        $paymentDate = $request->input('payment_date');
        $paymentsQuery = $customer->customerPayments()->with(['creator', 'order']);
        if ($paymentDate) {
            $paymentsQuery->whereDate('payment_date', $paymentDate);
        }
        $payments = $paymentsQuery->orderBy('payment_date', 'desc')->orderBy('id', 'desc')->paginate(10, ['*'], 'payment_page')->withQueryString();

        // Customer orders eligible for payment linking
        $customerOrders = $customer->orders()
            ->whereNotIn('status', ['cancelled'])
            ->orderBy('order_date', 'desc')
            ->get(['id', 'order_code', 'total_amount']);

        $marketGroups = \App\Models\MarketGroup::orderBy('name')->get();

        $selectedDiscountMonth = $request->input('discount_month', now()->format('Y-m'));
        $monthlyDiscountCalc = $customer->calculateMonthlyDiscount($selectedDiscountMonth);

        $dailyDebts = $customer->dailyDebts()
            ->orderBy('date', 'desc')
            ->paginate(20, ['*'], 'daily_debt_page')
            ->withQueryString();

        $filterType = trim((string) $request->input('filter_type', ''));
        $filterRelationType = trim((string) $request->input('filter_relation_type', ''));

        $ledgerStatement = $this->buildCustomerLedgerStatement(
            $customer,
            $ledgerMonthInput,
            $search,
            $status,
            $filterType,
            $filterRelationType,
            $startDate,
            $endDate
        );

        // Đối soát công nợ chốt theo ngày đã import
        $debtImportService = app(CustomerDebtImportService::class);
        $customerSnapshots = $customer->debtSnapshots()->with('importer')->orderBy('snapshot_date', 'desc')->get();
        $snapshotReconciliations = [];
        foreach ($customerSnapshots as $snap) {
            $snapDate = $snap->snapshot_date->format('Y-m-d');
            $recMap = $debtImportService->getReconciliationMap(
                [$customer->id],
                [$customer->id => (float) ($customer->debt ?? 0)],
                $snapDate
            );
            $rec = $recMap[$customer->id] ?? null;
            if ($rec) {
                $snapshotReconciliations[] = [
                    'snapshot'              => $snap,
                    'snapshot_date_display' => $snap->snapshot_date->format('d/m/Y'),
                    'snapshot_debt'         => (float) $rec['snapshot_debt'],
                    'orders_after'          => (float) $rec['orders_after'],
                    'payments_after'        => (float) $rec['payments_after'],
                    'current_debt'          => (float) $rec['current_debt'],
                    'pm_debt_at_snapshot'   => (float) $rec['pm_debt_at_snapshot'],
                    'expected_current_debt' => (float) $rec['expected_current_debt'],
                    'diff'                  => (float) $rec['diff'],
                    'is_matched'            => (bool) $rec['is_matched'],
                ];
            }
        }

        $activeTab = $request->input('tab', 'info');
        if ($activeTab === 'payments') {
            $activeTab = 'orders';
        } elseif (!$request->has('tab')) {
            if ($request->hasAny(['page', 'search', 'status', 'filter_type', 'filter_relation_type', 'date_mode', 'date_val', 'start_date', 'end_date', 'per_page', 'ledger_month', 'payment_page', 'payment_date'])) {
                $activeTab = 'orders';
            } elseif ($request->has('discount_month')) {
                $activeTab = 'discount';
            } elseif ($request->has('daily_debt_page')) {
                $activeTab = 'daily_debts';
            }
        }

        return view('customers.show', compact(
            'customer',
            'totalOrdersCount',
            'totalOrdersAmount',
            'totalPaid',
            'totalDebt',
            'statusCounts',
            'statusLabels',
            'orders',
            'perPage',
            'search',
            'status',
            'dateMode',
            'dateVal',
            'startDate',
            'endDate',
            'payments',
            'paymentDate',
            'customerOrders',
            'marketGroups',
            'activeTab',
            'selectedDiscountMonth',
            'monthlyDiscountCalc',
            'dailyDebts',
            'ledgerStatement',
            'snapshotReconciliations'
        ));
    }

    /**
     * Xây dựng bảng kê giao dịch gộp Đơn hàng + Thanh toán với cột Công nợ chạy lũy kế từ trên xuống.
     */
    private function buildCustomerLedgerStatement(
        Customer $customer,
        ?string $requestedMonth = null,
        ?string $search = null,
        ?string $status = 'all',
        ?string $filterType = null,
        ?string $filterRelationType = null,
        ?string $startDate = null,
        ?string $endDate = null
    ): array {
        $allOrders = $customer->orders()
            ->whereNotNhapKho()
            ->where('status', '!=', 'draft')
            ->with(['supplies.items', 'supplies.minLateItems', 'supplies.glassItems'])
            ->get();

        $allPayments = $customer->customerPayments()
            ->with(['creator', 'order'])
            ->get();

        $rawEntries = [];
        $activeMonths = [];

        foreach ($allOrders as $o) {
            $dt = $o->order_date
                ? \Carbon\Carbon::parse($o->order_date)
                : \Carbon\Carbon::parse($o->created_at);
            $dateStr = $dt->format('Y-m-d');
            $ym = $dt->format('Y-m');
            $activeMonths[$ym] = $ym;

            $isReturned = ($o->board_return_status === 'returned');
            $addsToDebt = !in_array($o->status, ['draft', 'cancelled']) && !$isReturned;
            $debit = $addsToDebt ? (float) round($o->total_amount ?? 0, -3) : 0.0;

            $rawEntries[] = [
                'event_type'   => 'order',
                'id'           => $o->id,
                'sort_date'    => $dateStr,
                'sort_ts'      => $dt->timestamp,
                'sort_rank'    => 0,
                'display_date' => $dt->format('d/m/Y'),
                'year_month'   => $ym,
                'order_code'   => $o->order_code ?: ('#' . $o->id),
                'project_name' => $o->customer_name ?: $customer->name,
                'status'       => $o->status,
                'type'         => (string) ($o->type ?? ''),
                'relation_type'=> $o->relation_type,
                'board_return_status' => $o->board_return_status,
                'is_returned'  => $isReturned,
                'adds_to_debt' => $addsToDebt,
                'total_sheets' => $o->total_sheets,
                'total_area'   => $o->total_area,
                'debit'             => $debit,
                'credit'            => 0.0,
                'credit_paid'       => 0.0,
                'credit_discount'   => 0.0,
                'credit_adjustment' => 0.0,
                'payment_date_display' => null,
                'payment_method'       => null,
                'payment_note'         => null,
                'creator_name'         => null,
                'linked_order_id'      => null,
                'linked_order_code'    => null,
                'raw_model'            => $o,
            ];
        }

        foreach ($allPayments as $p) {
            $dt = $p->payment_date
                ? \Carbon\Carbon::parse($p->payment_date)
                : \Carbon\Carbon::parse($p->created_at);
            $dateStr = $dt->format('Y-m-d');
            $ym = $dt->format('Y-m');
            $activeMonths[$ym] = $ym;

            $credit = (float) ($p->amount ?? 0);
            $pm = (string) ($p->payment_method ?? 'transfer');
            $isDiscountEntry = ($pm === 'discount');
            $isAdjustmentEntry = ($pm === 'adjustment') || (!$isDiscountEntry && $credit < 0);
            $creditPaid = (!$isDiscountEntry && !$isAdjustmentEntry) ? $credit : 0.0;
            $creditDiscount = $isDiscountEntry ? $credit : 0.0;
            $creditAdjustment = $isAdjustmentEntry ? $credit : 0.0;

            $rawEntries[] = [
                'event_type'   => 'payment',
                'id'           => $p->id,
                'sort_date'    => $dateStr,
                'sort_ts'      => $dt->timestamp,
                'sort_rank'    => 1,
                'display_date' => $dt->format('d/m/Y'),
                'year_month'   => $ym,
                'order_code'   => $p->order?->order_code,
                'project_name' => $p->note ?: \App\Models\CustomerPayment::methodLabel($pm),
                'status'       => 'paid',
                'is_returned'  => false,
                'adds_to_debt' => false,
                'total_sheets' => 0,
                'total_area'   => 0.0,
                'debit'             => 0.0,
                'credit'            => $credit,
                'credit_paid'       => $creditPaid,
                'credit_discount'   => $creditDiscount,
                'credit_adjustment' => $creditAdjustment,
                'payment_date_display' => $dt->format('d/m/Y'),
                'payment_method'       => $pm,
                'payment_note'         => (string) ($p->note ?? ''),
                'creator_name'         => $p->creator?->name ?? 'Hệ thống',
                'linked_order_id'      => $p->order_id,
                'linked_order_code'    => $p->order?->order_code,
                'raw_model'            => $p,
            ];
        }

        usort($rawEntries, function ($a, $b) {
            if ($a['sort_date'] !== $b['sort_date']) {
                return strcmp($a['sort_date'], $b['sort_date']);
            }
            if ($a['sort_rank'] !== $b['sort_rank']) {
                return $a['sort_rank'] <=> $b['sort_rank'];
            }
            if ($a['sort_ts'] !== $b['sort_ts']) {
                return $a['sort_ts'] <=> $b['sort_ts'];
            }
            return $a['id'] <=> $b['id'];
        });

        $currentDebt = (float) ($customer->debt ?? 0);
        $totalDebitAll = 0.0;
        $totalCreditAll = 0.0;
        foreach ($rawEntries as $entry) {
            $totalDebitAll += $entry['debit'];
            $totalCreditAll += $entry['credit'];
        }

        // Dư nợ gốc trước tất cả giao dịch trong hệ thống để số dư cuối cùng khớp tuyệt đối với customers.debt
        $initialDebt = $currentDebt - $totalDebitAll + $totalCreditAll;
        $running = $initialDebt;

        foreach ($rawEntries as &$entry) {
            $running = $running + $entry['debit'] - $entry['credit'];
            $entry['running_debt'] = $running;
        }
        unset($entry);

        krsort($activeMonths);
        $availableMonths = array_values($activeMonths);

        $startDateTrim = trim((string) ($startDate ?? ''));
        $endDateTrim = trim((string) ($endDate ?? ''));
        if ($startDateTrim !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDateTrim)) {
            $startDateTrim = '';
        }
        if ($endDateTrim !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDateTrim)) {
            $endDateTrim = '';
        }
        if ($startDateTrim !== '' && $endDateTrim !== '' && $startDateTrim > $endDateTrim) {
            [$startDateTrim, $endDateTrim] = [$endDateTrim, $startDateTrim];
        }
        $hasCustomDateRange = ($startDateTrim !== '' || $endDateTrim !== '');

        $selectedMonth = trim((string) ($requestedMonth ?? ''));
        if ($hasCustomDateRange) {
            $selectedMonth = 'custom';
        } elseif ($selectedMonth === '' || $selectedMonth === 'custom') {
            $curYm = now()->format('Y-m');
            $selectedMonth = in_array($curYm, $availableMonths, true)
                ? $curYm
                : ($availableMonths[0] ?? $curYm);
        } elseif ($selectedMonth !== 'all' && !preg_match('/^\d{4}-\d{2}$/', $selectedMonth)) {
            $selectedMonth = now()->format('Y-m');
        }

        $monthStart = null;
        $monthEnd = null;
        $monthTitle = 'TOÀN BỘ';
        $monthShortLabel = '';
        $openingDebtDate = null;

        if ($hasCustomDateRange) {
            $monthStart = $startDateTrim !== '' ? $startDateTrim : null;
            $monthEnd = $endDateTrim !== '' ? $endDateTrim : null;
            if ($monthStart && $monthEnd) {
                $monthTitle = 'TỪ ' . \Carbon\Carbon::parse($monthStart)->format('d/m/Y')
                    . ' ĐẾN ' . \Carbon\Carbon::parse($monthEnd)->format('d/m/Y');
            } elseif ($monthStart) {
                $monthTitle = 'TỪ ' . \Carbon\Carbon::parse($monthStart)->format('d/m/Y');
            } else {
                $monthTitle = 'ĐẾN ' . \Carbon\Carbon::parse($monthEnd)->format('d/m/Y');
            }
            $monthShortLabel = $monthTitle;
            $openingDebtDate = $monthStart
                ? \Carbon\Carbon::parse($monthStart)->copy()->subDay()->format('d/m/Y')
                : null;
        } elseif ($selectedMonth !== 'all') {
            $mCarbon = \Carbon\Carbon::parse($selectedMonth . '-01');
            $monthStart = $mCarbon->copy()->startOfMonth()->format('Y-m-d');
            $monthEnd = $mCarbon->copy()->endOfMonth()->format('Y-m-d');
            $monthTitle = 'T' . $mCarbon->format('n.Y');
            $monthShortLabel = 'T' . $mCarbon->format('m/Y');
            $openingDebtDate = $mCarbon->copy()->subDay()->format('d/m/Y');
        }

        $openingDebt = $initialDebt;
        $periodRows = [];
        $afterRows = [];

        foreach ($rawEntries as $entry) {
            if ($selectedMonth === 'all') {
                $periodRows[] = $entry;
            } elseif ($hasCustomDateRange) {
                if ($monthStart !== null && $entry['sort_date'] < $monthStart) {
                    $openingDebt = $entry['running_debt'];
                } elseif ($monthEnd !== null && $entry['sort_date'] > $monthEnd) {
                    $afterRows[] = $entry;
                } else {
                    $periodRows[] = $entry;
                }
            } elseif ($entry['sort_date'] < $monthStart) {
                $openingDebt = $entry['running_debt'];
            } elseif ($entry['sort_date'] <= $monthEnd) {
                $periodRows[] = $entry;
            } else {
                $afterRows[] = $entry;
            }
        }

        $periodOrderTotal = 0.0;
        $periodPaidTotal = 0.0;
        $periodPaidOnlyTotal = 0.0;
        $periodDiscountTotal = 0.0;
        $periodAdjustmentTotal = 0.0;
        foreach ($periodRows as $row) {
            $periodOrderTotal += $row['debit'];
            $periodPaidTotal += $row['credit'];
            $periodPaidOnlyTotal += ($row['credit_paid'] ?? 0.0);
            $periodDiscountTotal += ($row['credit_discount'] ?? 0.0);
            $periodAdjustmentTotal += ($row['credit_adjustment'] ?? 0.0);
        }
        $periodClosingDebt = $openingDebt + $periodOrderTotal - $periodPaidTotal;

        $monthlyDiscountCalc = null;
        if (!$hasCustomDateRange && $selectedMonth !== 'all') {
            $monthlyDiscountCalc = $customer->calculateMonthlyDiscount($selectedMonth);
        }

        // Lọc hiển thị theo từ khóa / trạng thái / loại đơn / nguồn tính chất đơn (giữ nguyên cột running_debt thực tế từng dòng)
        $searchTrim = mb_strtolower(trim((string) $search));
        $typeFilter = trim((string) $filterType);
        $relFilter = trim((string) $filterRelationType);
        $filteredRows = array_values(array_filter($periodRows, function ($row) use ($searchTrim, $status, $typeFilter, $relFilter) {
            if ($status && $status !== 'all') {
                if ($row['event_type'] !== 'order' || $row['status'] !== $status) {
                    return false;
                }
            }
            if ($typeFilter !== '') {
                if ($row['event_type'] !== 'order') {
                    return false;
                }
                if ($typeFilter === 'rework') {
                    if (($row['relation_type'] ?? null) !== 'rework') {
                        return false;
                    }
                } elseif (($row['type'] ?? '') !== $typeFilter) {
                    return false;
                }
            }
            if ($relFilter !== '') {
                if ($row['event_type'] !== 'order') {
                    return false;
                }
                if ($relFilter === 'main') {
                    if (!empty($row['relation_type'])) {
                        return false;
                    }
                } elseif (in_array($relFilter, ['additional', 'rework', 'warranty'], true)) {
                    if (($row['relation_type'] ?? null) !== $relFilter) {
                        return false;
                    }
                } elseif ($relFilter === 'returned') {
                    if (($row['board_return_status'] ?? null) !== 'returned') {
                        return false;
                    }
                }
            }
            if ($searchTrim !== '') {
                $haystack = mb_strtolower(implode(' ', array_filter([
                    $row['order_code'] ?? '',
                    $row['project_name'] ?? '',
                    $row['payment_note'] ?? '',
                    $row['linked_order_code'] ?? '',
                ])));
                if (!str_contains($haystack, $searchTrim)) {
                    return false;
                }
            }
            return true;
        }));

        return [
            'selected_month'    => $selectedMonth,
            'start_date'        => $startDateTrim !== '' ? $startDateTrim : null,
            'end_date'          => $endDateTrim !== '' ? $endDateTrim : null,
            'has_date_range'    => $hasCustomDateRange,
            'month_title'       => $monthTitle,
            'month_short_label' => $monthShortLabel,
            'available_months'  => $availableMonths,
            'opening_debt'      => $openingDebt,
            'opening_debt_date' => $openingDebtDate,
            'rows'              => $filteredRows,
            'total_rows_count'  => count($periodRows),
            'period_orders_cnt' => count(array_filter($periodRows, fn($r) => $r['event_type'] === 'order')),
            'period_pay_cnt'    => count(array_filter($periodRows, fn($r) => $r['event_type'] === 'payment')),
            'period_order_total'      => $periodOrderTotal,
            'period_paid_total'       => $periodPaidTotal,
            'period_paid_only_total'  => $periodPaidOnlyTotal,
            'period_discount_total'   => $periodDiscountTotal,
            'period_adjustment_total' => $periodAdjustmentTotal,
            'period_closing_debt'     => $periodClosingDebt,
            'monthly_discount'  => $monthlyDiscountCalc,
            'has_after_rows'    => !empty($afterRows),
            'current_debt'      => $currentDebt,
        ];
    }

    public function saveMonthlyDiscountPolicy(Request $request, Customer $customer)
    {
        abort_unless($customer->isAccessibleBy(auth()->user()), 403, 'Bạn không có quyền cập nhật khách hàng này.');

        $discountMonth = $request->input('discount_month', now()->format('Y-m'));

        if ($request->boolean('clear_policy')) {
            $customer->update(['monthly_discount_policy' => null]);

            return redirect()->route('customers.show', ['customer' => $customer->id, 'tab' => 'discount', 'discount_month' => $discountMonth])
                ->with('success', 'Đã xóa chính sách chiết khấu tháng thành công!');
        }

        $tiers = [];
        if ($request->has('tiers') && is_array($request->tiers)) {
            foreach ($request->tiers as $t) {
                $minAmt = (float) str_replace(['.', ',', ' '], '', $t['min_amount'] ?? 0);
                $pct = (float) ($t['percent'] ?? 0);
                if ($minAmt > 0 && $pct > 0) {
                    $tiers[] = [
                        'min_amount' => $minAmt,
                        'percent'    => $pct,
                    ];
                }
            }
        } elseif ($request->filled('min_amount') && $request->filled('percent')) {
            $minAmt = (float) str_replace(['.', ',', ' '], '', $request->min_amount);
            $pct = (float) $request->percent;
            if ($minAmt > 0 && $pct > 0) {
                $tiers[] = [
                    'min_amount' => $minAmt,
                    'percent'    => $pct,
                ];
            }
        }

        if (empty($tiers)) {
            $customer->update(['monthly_discount_policy' => null]);

            return redirect()->route('customers.show', ['customer' => $customer->id, 'tab' => 'discount', 'discount_month' => $discountMonth])
                ->with('success', 'Đã xóa chính sách chiết khấu tháng thành công!');
        }

        $policy = [
            'is_active' => $request->boolean('is_active'),
            'tiers'     => $tiers,
            'note'      => $request->input('note', ''),
        ];

        $customer->update(['monthly_discount_policy' => $policy]);

        return redirect()->route('customers.show', ['customer' => $customer->id, 'tab' => 'discount', 'discount_month' => $discountMonth])
            ->with('success', 'Cập nhật chính sách chiết khấu tháng thành công!');
    }

    public function saveDefaultDiscount(Request $request, Customer $customer)
    {
        abort_unless($customer->isAccessibleBy(auth()->user()), 403, 'Bạn không có quyền thao tác với khách hàng này.');

        $request->validate([
            'default_discount_percent' => 'required|numeric|min:0|max:100',
        ]);

        $percent = round((float) $request->default_discount_percent, 2);
        $customer->update(['default_discount_percent' => $percent]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "Đã lưu {$percent}% làm chiết khấu mặc định cho khách hàng {$customer->name}!",
                'default_discount_percent' => $percent,
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,
            ]);
        }

        return redirect()->route('customers.show', ['customer' => $customer->id, 'tab' => 'discount'])
            ->with('success', "Đã cập nhật chiết khấu mặc định: {$percent}% thành công!");
    }

    public function applyMonthlyDiscount(Request $request, Customer $customer)
    {
        abort_unless($customer->isAccessibleBy(auth()->user()), 403, 'Bạn không có quyền thao tác với khách hàng này.');

        $month = $request->input('month', now()->format('Y-m'));
        $note = $request->input('note');
        $redirectTo = $request->input('redirect_to');

        try {
            $result = $customer->applyMonthlyDiscount($month, $note, auth()->id());
            $msg = 'Đã chốt chiết khấu tháng ' . $result['calc']['month_label'] . ' cho ' . $customer->name . ' (-' . number_format($result['calc']['discount_amount'], 0, ',', '.') . '₫ vào công nợ)!';
            if ($redirectTo === 'index') {
                return redirect()->back()->with('success', $msg);
            }
            return redirect()->route('customers.show', ['customer' => $customer->id, 'tab' => 'discount', 'discount_month' => $month])
                ->with('success', $msg);
        } catch (\Throwable $e) {
            if ($redirectTo === 'index') {
                return redirect()->back()->with('error', $e->getMessage());
            }
            return redirect()->route('customers.show', ['customer' => $customer->id, 'tab' => 'discount', 'discount_month' => $month])
                ->with('error', $e->getMessage());
        }
    }

    public function bulkApplyMonthlyDiscount(Request $request)
    {
        $user = auth()->user();
        abort_unless($user && ($user->can('edit customer') || $user->hasRole('Admin')), 403, 'Bạn không có quyền chốt chiết khấu khách hàng.');

        $month = $request->input('month', now()->format('Y-m'));
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            return redirect()->back()->with('error', 'Tháng không hợp lệ.');
        }

        $discountDate = \Carbon\Carbon::parse($month . '-01');
        $monthLabel = $discountDate->format('m/Y');
        $monthStart = $discountDate->copy()->startOfMonth()->toDateTimeString();
        $monthEnd   = $discountDate->copy()->endOfMonth()->toDateTimeString();

        $policyScopeQuery = Customer::query()->whereNotNull('monthly_discount_policy');
        if (!$user->canViewAllMarketGroups()) {
            $userMarketGroupIds = $user->marketGroups()->pluck('market_groups.id');
            $policyScopeQuery->whereInMarketGroups($userMarketGroupIds);
        }

        $policyCustomers = $policyScopeQuery->get();
        $policyCustomerIds = $policyCustomers->pluck('id')->all();

        if (empty($policyCustomerIds)) {
            return redirect()->back()->with('error', "Không có khách hàng nào đã cài đặt chính sách chiết khấu tháng {$monthLabel}.");
        }

        $ordersByCustomer = \App\Models\Order::getLicOrdersByCustomer(
            $policyCustomerIds,
            $monthStart,
            $monthEnd
        );

        $appliedCount = 0;
        $totalDiscountAmount = 0;
        $errors = [];

        foreach ($policyCustomers as $customer) {
            $calc = $customer->calculateMonthlyDiscount($month, $ordersByCustomer->get($customer->id, collect()));
            if (!$calc['has_policy'] || !$calc['is_policy_active'] || $calc['is_applied'] || !$calc['is_eligible'] || $calc['discount_amount'] <= 0) {
                continue;
            }

            try {
                $res = $customer->applyMonthlyDiscount($month, null, $user->id);
                $appliedCount++;
                $totalDiscountAmount += $res['calc']['discount_amount'];
            } catch (\Throwable $e) {
                $errors[] = "{$customer->name}: {$e->getMessage()}";
            }
        }

        if ($appliedCount === 0) {
            $msg = "Không có khách hàng nào đủ điều kiện (hoặc chưa chốt) chiết khấu trong tháng {$monthLabel}.";
            if (!empty($errors)) {
                $msg .= ' Lỗi: ' . implode('; ', array_slice($errors, 0, 3));
            }
            return redirect()->back()->with('error', $msg);
        }

        $successMsg = "Đã chốt và tạo phiếu chiết khấu tháng {$monthLabel} cho {$appliedCount} khách hàng đủ điều kiện (Tổng giảm trừ công nợ: " . number_format($totalDiscountAmount, 0, ',', '.') . "₫)!";
        if (!empty($errors)) {
            $successMsg .= ' (' . count($errors) . ' khách lỗi)';
        }

        return redirect()->back()->with('success', $successMsg);
    }

    /**
     * Quét ghi chú Chính sách KH (policy) -> phân tích thành các mốc Chiết khấu tháng để xem trước.
     */
    public function syncMonthlyDiscountPreview(Request $request)
    {
        $service = app(\App\Services\CustomerMonthlyDiscountSyncService::class);
        $data = $service->buildPreviewForUser(auth()->user());

        return response()->json([
            'success' => true,
            'summary' => $data['summary'],
            'rows'    => $data['rows'],
        ]);
    }

    /**
     * Áp dụng đồng bộ hàng loạt Chiết khấu tháng từ modal xem trước (nhận JSON để không bị giới hạn max_input_vars).
     */
    public function syncMonthlyDiscountApply(Request $request)
    {
        $items = $request->input('items', []);
        if (!is_array($items) || empty($items)) {
            return response()->json([
                'success' => false,
                'message' => 'Chưa chọn khách hàng hoặc chưa có mốc chiết khấu hợp lệ để lưu.',
            ], 422);
        }

        $service = app(\App\Services\CustomerMonthlyDiscountSyncService::class);
        $result = $service->applyBulkSync($items, auth()->user());

        if ($result['updated'] <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Không có khách hàng nào được cập nhật. Vui lòng kiểm tra lại mốc doanh số và % chiết khấu.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'updated' => $result['updated'],
            'skipped' => $result['skipped'],
            'message' => "Đã đồng bộ chính sách chiết khấu tháng cho {$result['updated']} khách hàng thành công!",
        ]);
    }

    public function cancelMonthlyDiscount(Request $request, Customer $customer)
    {
        abort_unless($customer->isAccessibleBy(auth()->user()), 403, 'Bạn không có quyền thao tác với khách hàng này.');

        $month = $request->input('month');
        if (!$month) {
            return redirect()->back()->with('error', 'Tháng không hợp lệ.');
        }

        try {
            $success = $customer->cancelMonthlyDiscount($month);
            if ($success) {
                return redirect()->route('customers.show', ['customer' => $customer->id, 'tab' => 'discount', 'discount_month' => $month])
                    ->with('success', 'Đã hủy chiết khấu tháng ' . date('m/Y', strtotime($month . '-01')) . ' và khôi phục lại công nợ!');
            }
            return redirect()->back()->with('error', 'Không tìm thấy dữ liệu chiết khấu của tháng đã chọn.');
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function rebuildDebts(Customer $customer)
    {
        abort_unless($customer->isAccessibleBy(auth()->user()), 403, 'Bạn không có quyền thao tác với khách hàng này.');
        \App\Services\CustomerDebtService::syncCustomerDailyDebts($customer);
        return redirect()->route('customers.show', ['customer' => $customer->id, 'tab' => 'daily_debts'])
            ->with('success', 'Đã đồng bộ lại sổ cái công nợ theo ngày thành công!');
    }

    public function exportExcel(Request $request)
    {
        $search = $request->input('search', '');
        $user = auth()->user();

        // Unified Date Filter (đồng bộ với index)
        $dateFilter = $this->getDateFilterParams($request);
        $startDate  = $dateFilter['start_date'];
        $endDate    = $dateFilter['end_date'];
        $dateLabel  = $dateFilter['label'];
        $dateMode   = $dateFilter['preset'];

        $query = Customer::query()->with(['marketGroup', 'marketGroups', 'users']);

        if ($user && !$user->canViewAllMarketGroups()) {
            $userMarketGroupIds = $user->marketGroups()->pluck('market_groups.id');
            $query->whereInMarketGroups($userMarketGroupIds);
        }

        if ($request->filled('filter_market_group_id')) {
            $query->whereInMarketGroups([$request->filter_market_group_id]);
        }

        if ($request->filled('filter_customer_id')) {
            $query->where('id', $request->filter_customer_id);
        }

        $debtLevel = $request->input('filter_debt_level');
        if ($debtLevel && !$endDate) {
            switch ($debtLevel) {
                case '0-10':    $query->whereBetween('debt', [0, 10000000]); break;
                case '10-30':   $query->whereBetween('debt', [10000000, 30000000]); break;
                case '30-50':   $query->whereBetween('debt', [30000000, 50000000]); break;
                case '50-100':  $query->whereBetween('debt', [50000000, 100000000]); break;
                case '100-150': $query->whereBetween('debt', [100000000, 150000000]); break;
                case '150+':    $query->where('debt', '>', 150000000); break;
            }
        }

        if ($request->filled('filter_is_retail')) {
            if ($request->filter_is_retail === '1' || $request->filter_is_retail === 'retail') {
                $query->where('is_retail', true);
            } elseif ($request->filter_is_retail === '0' || $request->filter_is_retail === 'agency') {
                $query->where('is_retail', false);
            }
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('customer_code', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%")
                  ->orWhere('address', 'like', "%{$search}%");
            });
        }

        if ($request->filled('filter_customer_code')) {
            $query->where('customer_code', 'like', '%' . $request->filter_customer_code . '%');
        }
        if ($request->filled('filter_name')) {
            $query->where('name', 'like', '%' . $request->filter_name . '%');
        }
        if ($request->filled('filter_phone')) {
            $query->where('phone', 'like', '%' . $request->filter_phone . '%');
        }
        if ($request->filled('filter_user_id')) {
            $query->whereHas('users', function ($q) use ($request) {
                $q->where('users.id', $request->filter_user_id);
            });
        }

        $this->applyNoOrderFilter($query, $request);
        $sortBy = $this->resolveCustomerSort($request);

        // Xác định tháng xét doanh thu Acrylic & chiết khấu tháng (đồng bộ với index)
        $discountMonth = now()->format('Y-m');
        if ($request->filled('discount_month')) {
            $discountMonth = $request->input('discount_month');
        } elseif ($dateMode === 'last_month') {
            $discountMonth = now()->subMonth()->format('Y-m');
        } elseif ($dateMode === 'this_month') {
            $discountMonth = now()->format('Y-m');
        } elseif ($startDate && $endDate) {
            try {
                $sYm = \Carbon\Carbon::parse($startDate)->format('Y-m');
                $eYm = \Carbon\Carbon::parse($endDate)->format('Y-m');
                if ($sYm === $eYm) {
                    $discountMonth = $sYm;
                }
            } catch (\Throwable $e) {}
        }

        $discountDate       = \Carbon\Carbon::parse($discountMonth . '-01');
        $discountMonthLabel = $discountDate->format('m/Y');
        $discountMonthStart = $discountDate->copy()->startOfMonth()->toDateTimeString();
        $discountMonthEnd   = $discountDate->copy()->endOfMonth()->toDateTimeString();

        $snapshotDates = CustomerDebtSnapshot::selectRaw('DATE(snapshot_date) as snap_date')
            ->distinct()
            ->orderBy('snap_date', 'desc')
            ->pluck('snap_date')
            ->map(fn ($d) => (string) $d)
            ->values();
        $activeSnapshotDate = trim((string) $request->input('snapshot_date', ''));
        if ($activeSnapshotDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $activeSnapshotDate)) {
            $activeSnapshotDate = $snapshotDates->first() ?? '';
        }
        $filterReconcile = $request->input('filter_reconcile', '');
        $debtImportService = app(CustomerDebtImportService::class);

        if ($activeSnapshotDate !== '' && $filterReconcile !== '') {
            if ($filterReconcile === 'has_snapshot') {
                $query->whereHas('debtSnapshots', function ($q) use ($activeSnapshotDate) {
                    $q->whereDate('snapshot_date', $activeSnapshotDate);
                });
            } elseif ($filterReconcile === 'no_snapshot') {
                $query->whereDoesntHave('debtSnapshots', function ($q) use ($activeSnapshotDate) {
                    $q->whereDate('snapshot_date', $activeSnapshotDate);
                });
            } elseif (in_array($filterReconcile, ['diff', 'matched'], true)) {
                $scopedDebts = (clone $query)->pluck('debt', 'id')->all();
                $reconcileIds = $debtImportService->getFilteredCustomerIdsForReconcile($scopedDebts, $activeSnapshotDate, $filterReconcile);
                $query->whereIn('id', empty($reconcileIds) ? [-1] : $reconcileIds);
            }
        }

        $query->withLastOrderDate();
        $this->applyCustomerSort($query, $sortBy);
        $customers = $query->get();
        $this->attachLastOrderStats($customers);
        $customerIds = $customers->pluck('id')->all();

        $debtAsOfByCustomer = [];
        $debtAsOfDateLabel = $endDate ? \Carbon\Carbon::parse($endDate)->format('d/m/Y') : null;
        if ($endDate && !empty($customerIds)) {
            $reconcileAtEnd = $debtImportService->getReconciliationMap(
                $customerIds,
                $customers->pluck('debt', 'id')->all(),
                $endDate
            );
            foreach ($reconcileAtEnd as $cid => $rec) {
                $debtAsOfByCustomer[$cid] = (float) ($rec['pm_debt_at_snapshot'] ?? 0);
            }
        }

        $reconcileMap = [];
        $hasSnapshotCols = $activeSnapshotDate !== '' && $snapshotDates->isNotEmpty();
        $snapshotDateLabel = $hasSnapshotCols ? \Carbon\Carbon::parse($activeSnapshotDate)->format('d/m/Y') : '';
        if ($hasSnapshotCols && !empty($customerIds)) {
            $debtsById = $customers->pluck('debt', 'id')->all();
            $reconcileMap = $debtImportService->getReconciliationMap($customerIds, $debtsById, $activeSnapshotDate);
        }

        // Batch-load đơn DS Lic cho toàn bộ danh sách xuất
        $acrylicOrdersByCustomer = \App\Models\Order::getLicOrdersByCustomer(
            $customerIds,
            $discountMonthStart,
            $discountMonthEnd
        );

        // Batch-load tổng thanh toán trong kỳ
        $paidQuery = \App\Models\CustomerPayment::selectRaw('customer_id, SUM(amount) as total_paid')
            ->whereIn('customer_id', empty($customerIds) ? [-1] : $customerIds);
        if ($startDate) $paidQuery->where('payment_date', '>=', $startDate);
        if ($endDate)   $paidQuery->where('payment_date', '<=', $endDate);
        $paidByCustomer = $paidQuery->groupBy('customer_id')->pluck('total_paid', 'customer_id');

        // Batch-load tổng doanh thu đơn hàng hợp lệ trong kỳ
        $revenueByCustomer = $this->computeCustomerRevenueMap($customerIds, $startDate, $endDate);

        // Tính chiết khấu tháng và áp dụng bộ lọc trạng thái chiết khấu nếu có
        $filterDiscountStatus = $request->input('filter_discount_status', '');
        $exportRows = [];

        foreach ($customers as $c) {
            $calc = $c->calculateMonthlyDiscount($discountMonth, $acrylicOrdersByCustomer->get($c->id, collect()));

            if ($filterDiscountStatus === 'eligible' && !(!$calc['is_applied'] && $calc['is_eligible'] && $calc['discount_amount'] > 0)) {
                continue;
            }
            if ($filterDiscountStatus === 'applied' && !$calc['is_applied']) {
                continue;
            }
            if ($filterDiscountStatus === 'has_policy' && !$calc['has_policy']) {
                continue;
            }

            $rowDebt = $endDate
                ? ($debtAsOfByCustomer[$c->id] ?? (float) $c->total_debt)
                : (float) $c->total_debt;

            if ($debtLevel && $endDate) {
                $passDebt = match ($debtLevel) {
                    '0-10'    => $rowDebt >= 0 && $rowDebt <= 10000000,
                    '10-30'   => $rowDebt >= 10000000 && $rowDebt <= 30000000,
                    '30-50'   => $rowDebt >= 30000000 && $rowDebt <= 50000000,
                    '50-100'  => $rowDebt >= 50000000 && $rowDebt <= 100000000,
                    '100-150' => $rowDebt >= 100000000 && $rowDebt <= 150000000,
                    '150+'    => $rowDebt > 150000000,
                    default   => true,
                };
                if (!$passDebt) {
                    continue;
                }
            }

            $revInfo = $revenueByCustomer[$c->id] ?? ['revenue' => 0.0, 'count' => 0];
            $exportRows[] = [
                'customer'     => $c,
                'calc'         => $calc,
                'revenue'      => (float) $revInfo['revenue'],
                'orders_count' => (int) $revInfo['count'],
                'paid'         => (float) ($paidByCustomer[$c->id] ?? 0),
                'debt'         => $rowDebt,
                'reconcile'    => $reconcileMap[$c->id] ?? null,
            ];
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Danh_sach_khach_hang');

        $headers = [
            'STT',
            'Mã KH',
            'Tên khách hàng',
            'Loại khách',
            'Số điện thoại',
            'Địa chỉ',
            'Nhóm thị trường',
            'Nhân viên phụ trách',
            'Trạng thái',
            'Chính sách KH',
            'Quy mô xưởng',
            'CK mặc định (%)',
            'Doanh thu (' . $dateLabel . ') (₫)',
            'Số đơn Acrylic (T.' . $discountMonthLabel . ')',
            'Doanh thu Acrylic (T.' . $discountMonthLabel . ') (₫)',
            'Tỷ lệ CK tháng (%)',
            'Chiết khấu tháng (T.' . $discountMonthLabel . ') (₫)',
            'Trạng thái CK tháng',
            'Định mức nợ (₫)',
            'Đã thu trong kỳ (₫)',
            $debtAsOfDateLabel ? 'Còn nợ đến ' . $debtAsOfDateLabel . ' (₫)' : 'Còn nợ hiện tại (₫)',
        ];
        if ($hasSnapshotCols) {
            $headers[] = 'Công nợ chốt ' . $snapshotDateLabel . ' (₫)';
            $headers[] = 'Nợ PM tại ' . $snapshotDateLabel . ' (₫)';
            $headers[] = 'Chênh lệch đối soát (₫)';
        }
        $headers[] = 'Số ngày chưa phát sinh đơn';
        $headers[] = 'Ngày đơn gần nhất';

        $cols = [];
        foreach ($headers as $idx => $h) {
            $colLetter = Coordinate::stringFromColumnIndex($idx + 1);
            $cols[] = $colLetter;
            $sheet->setCellValue($colLetter . '4', $h);
        }
        $lastCol = end($cols);

        // Banner Title
        $sheet->setCellValue('A1', 'BÁO CÁO DANH SÁCH KHÁCH HÀNG, DOANH THU, CHIẾT KHẤU & CÔNG NỢ');
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle('A1')->getFont()->setSize(15)->setBold(true)->getColor()->setARGB('FF1E3A8A');
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->setCellValue('A2', 'Kỳ dữ liệu: ' . $dateLabel . ' | Tháng xét CK: ' . $discountMonthLabel . ' | Ngày xuất: ' . date('d/m/Y H:i'));
        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(10)->getColor()->setARGB('FF64748B');
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->getStyle("A4:{$lastCol}4")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FF1E293B']
            ]
        ]);
        $sheet->getRowDimension(4)->setRowHeight(32);

        $row = 5;
        $totalRevenueSum        = 0;
        $totalAcrylicCountSum   = 0;
        $totalAcrylicRevenueSum = 0;
        $totalDiscountAmountSum = 0;
        $totalPaidSum           = 0;
        $totalDebtSum           = 0;
        $totalSnapshotDebtSum   = 0;
        $totalPmAtCutoffSum     = 0;
        $totalReconcileDiffSum  = 0;

        $noOrderDaysCol   = $hasSnapshotCols ? 'Y' : 'V';
        $lastOrderDateCol = $hasSnapshotCols ? 'Z' : 'W';

        foreach ($exportRows as $i => $item) {
            $c    = $item['customer'];
            $calc = $item['calc'];
            $rev  = $item['revenue'];
            $paid = $item['paid'];
            $debt = $item['debt'];
            $rec  = $item['reconcile'];

            $fullAddress = implode(', ', array_filter([$c->address, $c->ward, $c->province]));

            if ($calc['has_policy'] && $calc['is_policy_active']) {
                if ($calc['is_applied']) {
                    $discountStatusText = 'Đã chốt CK';
                } elseif ($calc['is_eligible'] && $calc['discount_amount'] > 0) {
                    $discountStatusText = 'Đủ ĐK - Chờ chốt';
                } else {
                    $discountStatusText = 'Chưa đạt mốc';
                }
            } elseif ($calc['has_policy'] && !$calc['is_policy_active']) {
                $discountStatusText = 'Tạm dừng';
            } else {
                $discountStatusText = 'Chưa cài đặt';
            }

            $totalRevenueSum        += $rev;
            $totalAcrylicCountSum   += (int) $calc['acrylic_count'];
            $totalAcrylicRevenueSum += (float) $calc['acrylic_revenue'];
            $totalDiscountAmountSum += (float) $calc['discount_amount'];
            $totalPaidSum           += $paid;
            $totalDebtSum           += $debt;

            $sheet->setCellValue('A' . $row, $i + 1);
            $sheet->setCellValueExplicit('B' . $row, (string) ($c->customer_code ?: '—'), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('C' . $row, (string) $c->name, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('D' . $row, $c->is_retail ? 'Khách lẻ' : 'Đại lý');
            $sheet->setCellValueExplicit('E' . $row, (string) ($c->phone ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('F' . $row, $fullAddress ?: '—');
            $groupNamesText = $c->effective_market_groups->isNotEmpty()
                ? $c->effective_market_groups->pluck('name')->implode(', ')
                : 'Chưa phân nhóm';
            $sheet->setCellValue('G' . $row, $groupNamesText);
            $sheet->setCellValue('H' . $row, $c->users && $c->users->count() ? $c->users->pluck('name')->implode(', ') : '—');
            $sheet->setCellValue('I' . $row, $c->status ?: '—');
            $sheet->setCellValue('J' . $row, $c->policy ?: '—');
            $sheet->setCellValue('K' . $row, $c->workshop_scale ?: '—');
            $sheet->setCellValue('L' . $row, (float) ($c->default_discount_percent ?? 0));
            $sheet->setCellValue('M' . $row, $rev);
            $sheet->setCellValue('N' . $row, (int) $calc['acrylic_count']);
            $sheet->setCellValue('O' . $row, (float) $calc['acrylic_revenue']);
            $sheet->setCellValue('P' . $row, (float) $calc['discount_percent']);
            $sheet->setCellValue('Q' . $row, (float) $calc['discount_amount']);
            $sheet->setCellValue('R' . $row, $discountStatusText);
            $sheet->setCellValue('S' . $row, (float) ($c->debt_limit ?? 0));
            $sheet->setCellValue('T' . $row, $paid);
            $sheet->setCellValue('U' . $row, $debt);

            if ($hasSnapshotCols) {
                $hasSnap = $rec && $rec['snapshot'] !== null;
                if ($hasSnap) {
                    $sheet->setCellValue('V' . $row, (float) $rec['snapshot_debt']);
                    $sheet->setCellValue('W' . $row, (float) $rec['pm_debt_at_snapshot']);
                    $sheet->setCellValue('X' . $row, (float) $rec['diff']);
                    $totalSnapshotDebtSum  += (float) $rec['snapshot_debt'];
                    $totalPmAtCutoffSum    += (float) $rec['pm_debt_at_snapshot'];
                    $totalReconcileDiffSum += (float) $rec['diff'];
                } else {
                    $sheet->setCellValue('V' . $row, '');
                    $sheet->setCellValue('W' . $row, (float) ($rec['pm_debt_at_snapshot'] ?? $debt));
                    $sheet->setCellValue('X' . $row, '');
                }
            }
            $sheet->setCellValue($noOrderDaysCol . $row, $c->days_since_last_order !== null ? (int) $c->days_since_last_order : 'Chưa có đơn');
            $sheet->setCellValue($lastOrderDateCol . $row, $c->last_order_date_formatted ?: '—');

            $row++;
        }

        // Summary row
        $sheet->setCellValue('A' . $row, 'TỔNG CỘNG (' . count($exportRows) . ' khách hàng):');
        $sheet->mergeCells("A{$row}:L{$row}");
        $sheet->setCellValue('M' . $row, $totalRevenueSum);
        $sheet->setCellValue('N' . $row, $totalAcrylicCountSum);
        $sheet->setCellValue('O' . $row, $totalAcrylicRevenueSum);
        $sheet->setCellValue('P' . $row, '');
        $sheet->setCellValue('Q' . $row, $totalDiscountAmountSum);
        $sheet->setCellValue('R' . $row, '');
        $sheet->setCellValue('S' . $row, '');
        $sheet->setCellValue('T' . $row, $totalPaidSum);
        $sheet->setCellValue('U' . $row, $totalDebtSum);
        if ($hasSnapshotCols) {
            $sheet->setCellValue('V' . $row, $totalSnapshotDebtSum);
            $sheet->setCellValue('W' . $row, $totalPmAtCutoffSum);
            $sheet->setCellValue('X' . $row, $totalReconcileDiffSum);
        }
        $sheet->setCellValue($noOrderDaysCol . $row, '');
        $sheet->setCellValue($lastOrderDateCol . $row, '');

        $lastRow = $row;
        $moneyEndCol = $hasSnapshotCols ? 'X' : 'U';

        // Styling
        $sheet->getStyle("A4:{$lastCol}{$lastRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        if ($lastRow > 5) {
            $sheet->getStyle("A5:B" . ($lastRow - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("C5:C" . ($lastRow - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle("D5:E" . ($lastRow - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("F5:K" . ($lastRow - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle("L5:L{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("M5:M{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("N5:N{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("O5:O{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("P5:P{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("Q5:Q{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("R5:R{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("S5:{$moneyEndCol}{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("{$noOrderDaysCol}5:{$lastOrderDateCol}{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        // Number formats
        $sheet->getStyle("M5:M{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle("O5:O{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle("Q5:Q{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle("S5:{$moneyEndCol}{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');

        $sheet->getStyle("A{$lastRow}:{$lastCol}{$lastRow}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FFF1F5F9']
            ]
        ]);
        $sheet->getStyle("A{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        foreach ($cols as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $filename = 'Bao_Cao_Khach_Hang_Cong_No_T' . str_replace('/', '-', $discountMonthLabel) . '_' . date('Ymd_His') . '.xlsx';

        return response()->streamDownload(function() use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    private function resolveCustomerLedgerPeriodParams(Request $request): array
    {
        $ledgerMonthInput = $request->input('ledger_month');
        $startDate = null;
        $endDate = null;

        if ($request->hasAny(['date_preset', 'start_date', 'end_date', 'from_date', 'to_date', 'filter_start_date', 'filter_end_date', 'date_mode'])) {
            $df = $this->getDateFilterParams($request);
            if ($df['preset'] === 'all') {
                return ['all', null, null];
            }
            $s = $df['start_date'];
            $e = $df['end_date'];
            if ($s && $e) {
                try {
                    $sc = \Carbon\Carbon::parse($s);
                    $ec = \Carbon\Carbon::parse($e);
                    if (substr($s, 0, 7) === substr($e, 0, 7)
                        && $s === $sc->copy()->startOfMonth()->toDateString()
                        && $e === $ec->copy()->endOfMonth()->toDateString()) {
                        return [substr($s, 0, 7), null, null];
                    }
                } catch (\Throwable $th) {}
            }
            return ['custom', $s, $e];
        }

        return [$ledgerMonthInput, null, null];
    }

    public function exportLedgerExcel(Request $request, Customer $customer)
    {
        $user = auth()->user();
        abort_unless($customer->isAccessibleBy($user), 403, 'Bạn không có quyền truy cập khách hàng này.');

        $search = $request->input('search', '');
        $status = $request->input('status', 'all');
        $filterType = trim((string) $request->input('filter_type', ''));
        $filterRelationType = trim((string) $request->input('filter_relation_type', ''));
        [$ledgerMonthInput, $startDate, $endDate] = $this->resolveCustomerLedgerPeriodParams($request);

        $ledgerStatement = $this->buildCustomerLedgerStatement(
            $customer,
            $ledgerMonthInput,
            $search,
            $status,
            $filterType,
            $filterRelationType,
            $startDate,
            $endDate
        );

        $hasRowFilter = trim((string) $search) !== '' || ($status && $status !== 'all') || $filterType !== '' || $filterRelationType !== '';
        $ledgerRows = $ledgerStatement['rows'];
        $openingDebtVal = (float) $ledgerStatement['opening_debt'];
        $openingDebtDate = $ledgerStatement['opening_debt_date'] ?? '';
        $periodOrderTotalVal = (float) $ledgerStatement['period_order_total'];
        $periodPaidTotalVal = (float) $ledgerStatement['period_paid_total'];
        $periodPaidOnlyTotalVal = (float) ($ledgerStatement['period_paid_only_total'] ?? 0);
        $periodDiscountTotalVal = (float) ($ledgerStatement['period_discount_total'] ?? 0);
        $periodAdjustmentTotalVal = (float) ($ledgerStatement['period_adjustment_total'] ?? 0);
        $periodClosingDebtVal = (float) $ledgerStatement['period_closing_debt'];
        $ledgerDiscount = $ledgerStatement['monthly_discount'];
        $hasAfterRows = !empty($ledgerStatement['has_after_rows']);
        $currentDebtVal = (float) $ledgerStatement['current_debt'];
        $monthTitle = $ledgerStatement['month_title'];
        $selMonth = $ledgerStatement['selected_month'];

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Cong_no');

        $this->writeCustomerLedgerBlockToSheet($sheet, $customer, $ledgerStatement, 1, $hasRowFilter, true);

        $selMonth = $ledgerStatement['selected_month'];
        $filename = 'Cong_No_' . ($customer->customer_code ?: 'KH') . '_' . ($selMonth === 'all' ? 'All' : $selMonth) . '_' . date('Ymd_His') . '.xlsx';

        return response()->streamDownload(function() use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /**
     * Xuất gộp sổ chi tiết công nợ nhiều khách hàng (theo bộ lọc /customers) vào 1 file Excel
     * gồm 2 sheet: Tong_hop (liên kết công thức) + Chi_tiet_cong_no (nối tiếp từng block).
     */
    public function exportBulkLedgersExcel(Request $request)
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '1024M');

        $user = auth()->user();
        $dateFilter = $this->getDateFilterParams($request);
        $startDate  = $dateFilter['start_date'];
        $endDate    = $dateFilter['end_date'];
        $dateMode   = $dateFilter['preset'];
        $search     = trim((string) $request->input('search', ''));

        $customersQuery = Customer::query();

        if ($user && !$user->canViewAllMarketGroups()) {
            $userMarketGroupIds = $user->marketGroups()->pluck('market_groups.id');
            $customersQuery->whereInMarketGroups($userMarketGroupIds);
        }

        if ($request->filled('filter_market_group_id')) {
            $customersQuery->whereInMarketGroups([$request->filter_market_group_id]);
        }

        if ($request->filled('filter_customer_id')) {
            $customersQuery->where('id', $request->filter_customer_id);
        }

        $debtLevel = $request->input('filter_debt_level');
        if ($debtLevel && !$endDate) {
            switch ($debtLevel) {
                case '0-10':    $customersQuery->whereBetween('debt', [0, 10000000]); break;
                case '10-30':   $customersQuery->whereBetween('debt', [10000000, 30000000]); break;
                case '30-50':   $customersQuery->whereBetween('debt', [30000000, 50000000]); break;
                case '50-100':  $customersQuery->whereBetween('debt', [50000000, 100000000]); break;
                case '100-150': $customersQuery->whereBetween('debt', [100000000, 150000000]); break;
                case '150+':    $customersQuery->where('debt', '>', 150000000); break;
            }
        }

        if ($request->filled('filter_is_retail')) {
            if ($request->filter_is_retail === '1' || $request->filter_is_retail === 'retail') {
                $customersQuery->where('is_retail', true);
            } elseif ($request->filter_is_retail === '0' || $request->filter_is_retail === 'agency') {
                $customersQuery->where('is_retail', false);
            }
        }

        $customersQuery->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('customer_code', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('filter_customer_code'), function ($q) use ($request) {
                $q->where('customer_code', 'like', '%' . $request->filter_customer_code . '%');
            })
            ->when($request->filled('filter_name'), function ($q) use ($request) {
                $q->where('name', 'like', '%' . $request->filter_name . '%');
            })
            ->when($request->filled('filter_phone'), function ($q) use ($request) {
                $q->where('phone', 'like', '%' . $request->filter_phone . '%');
            })
            ->when($request->filled('filter_user_id'), function ($q) use ($request) {
                $q->whereHas('users', function ($sub) use ($request) {
                    $sub->where('users.id', $request->filter_user_id);
                });
            });

        $this->applyNoOrderFilter($customersQuery, $request);
        $sortBy = $this->resolveCustomerSort($request);

        $discountMonth = now()->format('Y-m');
        if ($request->filled('discount_month')) {
            $discountMonth = $request->input('discount_month');
        } elseif ($dateMode === 'last_month') {
            $discountMonth = now()->subMonth()->format('Y-m');
        } elseif ($dateMode === 'this_month') {
            $discountMonth = now()->format('Y-m');
        } elseif ($startDate && $endDate) {
            try {
                $sYm = \Carbon\Carbon::parse($startDate)->format('Y-m');
                $eYm = \Carbon\Carbon::parse($endDate)->format('Y-m');
                if ($sYm === $eYm) {
                    $discountMonth = $sYm;
                }
            } catch (\Throwable $e) {}
        }

        $discountDate = \Carbon\Carbon::parse($discountMonth . '-01');
        $discountMonthStart = $discountDate->copy()->startOfMonth()->toDateTimeString();
        $discountMonthEnd   = $discountDate->copy()->endOfMonth()->toDateTimeString();

        $policyScopeQuery = Customer::query()->whereNotNull('monthly_discount_policy');
        if ($user && !$user->canViewAllMarketGroups()) {
            $userMarketGroupIds = $user->marketGroups()->pluck('market_groups.id');
            $policyScopeQuery->whereInMarketGroups($userMarketGroupIds);
        }
        $policyCustomers = $policyScopeQuery->get();
        $policyCustomerIds = $policyCustomers->pluck('id')->all();

        $policyAcrylicOrdersByCustomer = \App\Models\Order::getLicOrdersByCustomer(
            $policyCustomerIds,
            $discountMonthStart,
            $discountMonthEnd
        );

        $eligibleCustomerIds = [];
        $appliedCustomerIds  = [];
        $hasPolicyActiveIds  = [];
        foreach ($policyCustomers as $pc) {
            $pCalc = $pc->calculateMonthlyDiscount($discountMonth, $policyAcrylicOrdersByCustomer->get($pc->id, collect()));
            if ($pCalc['has_policy']) {
                $hasPolicyActiveIds[] = $pc->id;
            }
            if ($pCalc['is_applied']) {
                $appliedCustomerIds[] = $pc->id;
            } elseif ($pCalc['is_eligible'] && $pCalc['discount_amount'] > 0) {
                $eligibleCustomerIds[] = $pc->id;
            }
        }

        $filterDiscountStatus = $request->input('filter_discount_status', '');
        if ($filterDiscountStatus === 'eligible') {
            $customersQuery->whereIn('id', empty($eligibleCustomerIds) ? [-1] : $eligibleCustomerIds);
        } elseif ($filterDiscountStatus === 'applied') {
            $customersQuery->whereIn('id', empty($appliedCustomerIds) ? [-1] : $appliedCustomerIds);
        } elseif ($filterDiscountStatus === 'has_policy') {
            $customersQuery->whereIn('id', empty($hasPolicyActiveIds) ? [-1] : $hasPolicyActiveIds);
        }

        $matchingCustomerDebts = (clone $customersQuery)->pluck('debt', 'id')->all();
        $debtAsOfByCustomer = [];
        if ($endDate && !empty($matchingCustomerDebts)) {
            $reconcileAtEnd = app(CustomerDebtImportService::class)->getReconciliationMap(
                array_keys($matchingCustomerDebts),
                $matchingCustomerDebts,
                $endDate
            );
            foreach ($reconcileAtEnd as $cid => $rec) {
                $debtAsOfByCustomer[$cid] = (float) ($rec['pm_debt_at_snapshot'] ?? 0);
            }

            if ($debtLevel) {
                $filteredIdsByDebt = [];
                foreach ($debtAsOfByCustomer as $cid => $val) {
                    $pass = match ($debtLevel) {
                        '0-10'    => $val >= 0 && $val <= 10000000,
                        '10-30'   => $val >= 10000000 && $val <= 30000000,
                        '30-50'   => $val >= 30000000 && $val <= 50000000,
                        '50-100'  => $val >= 50000000 && $val <= 100000000,
                        '100-150' => $val >= 100000000 && $val <= 150000000,
                        '150+'    => $val > 150000000,
                        default   => true,
                    };
                    if ($pass) {
                        $filteredIdsByDebt[] = $cid;
                    }
                }
                $customersQuery->whereIn('id', empty($filteredIdsByDebt) ? [-1] : $filteredIdsByDebt);
                $debtAsOfByCustomer = array_intersect_key($debtAsOfByCustomer, array_flip($filteredIdsByDebt));
            }
        }

        $filterCtx = [
            'start_date'                     => $startDate,
            'end_date'                       => $endDate,
            'discount_month'                 => $discountMonth,
            'discount_month_start'           => $discountMonthStart,
            'discount_month_end'             => $discountMonthEnd,
            'debt_as_of_by_customer'         => $debtAsOfByCustomer,
            'policy_customers_by_id'         => $policyCustomers->keyBy('id'),
            'policy_acrylic_orders_by_cust'  => $policyAcrylicOrdersByCustomer,
        ];
        $this->applyCustomerExcelFilters($customersQuery, $request, $filterCtx);

        $excelSort = ExcelFilterHelper::parseSort($request);
        if ($excelSort) {
            $this->applyCustomerExcelSort($customersQuery, $excelSort['col'], $excelSort['dir'], $filterCtx);
        } else {
            $this->applyCustomerSort($customersQuery, $sortBy);
        }

        $customers = $customersQuery->with(['marketGroup', 'marketGroups'])->get();

        // Xác định kỳ sao kê sổ chi tiết (ưu tiên ledger_date_preset + ledger_start_date/ledger_end_date)
        $ledgerMode = $request->input('ledger_period_mode', 'month');
        $ledgerMonthInput = null;
        $ledgerStartDate = null;
        $ledgerEndDate = null;

        if ($request->hasAny(['ledger_date_preset', 'ledger_start_date', 'ledger_end_date'])) {
            $subReq = Request::create('', 'GET', [
                'date_preset' => $request->input('ledger_date_preset'),
                'start_date'  => $request->input('ledger_start_date'),
                'end_date'    => $request->input('ledger_end_date'),
            ]);
            $ldf = $this->getDateFilterParams($subReq);
            if ($ldf['preset'] === 'all') {
                $ledgerMode = 'all';
                $ledgerMonthInput = 'all';
            } else {
                $ls = $ldf['start_date'];
                $le = $ldf['end_date'];
                $isSingleCalMonth = false;
                if ($ls && $le) {
                    try {
                        $sc = \Carbon\Carbon::parse($ls);
                        $ec = \Carbon\Carbon::parse($le);
                        $isSingleCalMonth = substr($ls, 0, 7) === substr($le, 0, 7)
                            && $ls === $sc->copy()->startOfMonth()->toDateString()
                            && $le === $ec->copy()->endOfMonth()->toDateString();
                    } catch (\Throwable $th) {}
                }
                if ($isSingleCalMonth) {
                    $ledgerMode = 'month';
                    $ledgerMonthInput = substr($ls, 0, 7);
                } else {
                    $ledgerMode = 'range';
                    $ledgerStartDate = $ls;
                    $ledgerEndDate = $le;
                }
            }
        } elseif ($ledgerMode === 'all') {
            $ledgerMonthInput = 'all';
        } elseif ($ledgerMode === 'range') {
            $ledgerStartDate = $request->input('ledger_start_date');
            $ledgerEndDate   = $request->input('ledger_end_date');
            if (!$ledgerStartDate && !$ledgerEndDate) {
                $ledgerMonthInput = $request->input('ledger_month', now()->format('Y-m'));
            }
        } else {
            $ledgerMonthInput = $request->input('ledger_month', now()->format('Y-m'));
        }

        $skipEmpty = $request->boolean('skip_empty', false);

        $spreadsheet = new Spreadsheet();
        $summarySheet = $spreadsheet->getActiveSheet();
        $summarySheet->setTitle('Tong_hop');
        $detailSheet = $spreadsheet->createSheet();
        $detailSheet->setTitle('Chi_tiet_cong_no');

        $groupedBuckets = [];
        $periodTitleForBanner = '';

        foreach ($customers as $customer) {
            $ledgerStatement = $this->buildCustomerLedgerStatement(
                $customer,
                $ledgerMonthInput,
                '',
                'all',
                '',
                '',
                $ledgerStartDate,
                $ledgerEndDate
            );

            if ($periodTitleForBanner === '') {
                $periodTitleForBanner = (string) ($ledgerStatement['month_title'] ?? '');
            }

            if ($skipEmpty) {
                $isZero = abs((float) ($ledgerStatement['opening_debt'] ?? 0)) < 0.01
                    && empty($ledgerStatement['rows'])
                    && abs((float) ($ledgerStatement['current_debt'] ?? 0)) < 0.01;
                if ($isZero) {
                    continue;
                }
            }

            $effectiveGroups = $customer->effective_market_groups;
            $primaryGroup = $effectiveGroups->first();
            $groupKey = $primaryGroup ? ('group_' . $primaryGroup->id) : 'ungrouped';
            $groupLabel = $primaryGroup ? (string) $primaryGroup->name : 'Chưa phân nhóm';
            $revenueVal = (float) ($ledgerStatement['period_order_total'] ?? 0);

            if (!isset($groupedBuckets[$groupKey])) {
                $groupedBuckets[$groupKey] = [
                    'label'         => $groupLabel,
                    'is_ungrouped'  => ($primaryGroup === null),
                    'total_revenue' => 0.0,
                    'items'         => [],
                ];
            }

            $groupedBuckets[$groupKey]['total_revenue'] += $revenueVal;
            $groupedBuckets[$groupKey]['items'][] = [
                'customer'     => $customer,
                'statement'    => $ledgerStatement,
                'revenue'      => $revenueVal,
                'current_debt' => (float) ($ledgerStatement['current_debt'] ?? 0),
            ];
        }

        // Sắp xếp các nhóm (nhóm có doanh thu kỳ cao trên, thấp dưới; chưa phân nhóm xuống cuối)
        uasort($groupedBuckets, function (array $a, array $b) {
            if ($a['is_ungrouped'] !== $b['is_ungrouped']) {
                return $a['is_ungrouped'] <=> $b['is_ungrouped'];
            }
            if (abs($b['total_revenue'] - $a['total_revenue']) > 0.01) {
                return $b['total_revenue'] <=> $a['total_revenue'];
            }
            return strcasecmp($a['label'], $b['label']);
        });

        // Trong mỗi nhóm, sắp xếp khách hàng có doanh thu cao trên, thấp dưới
        foreach ($groupedBuckets as &$bucket) {
            usort($bucket['items'], function (array $a, array $b) {
                if (abs($b['revenue'] - $a['revenue']) > 0.01) {
                    return $b['revenue'] <=> $a['revenue'];
                }
                if (abs($b['current_debt'] - $a['current_debt']) > 0.01) {
                    return $b['current_debt'] <=> $a['current_debt'];
                }
                return strcasecmp((string) $a['customer']->name, (string) $b['customer']->name);
            });
        }
        unset($bucket);

        $curDetailRow = 1;
        $summaryEntries = [];

        foreach ($groupedBuckets as $bucket) {
            $groupBannerTitle = 'NHÓM KHÁCH HÀNG: ' . mb_strtoupper($bucket['label'])
                . ' (' . count($bucket['items']) . ' KH · Doanh thu kỳ: '
                . number_format($bucket['total_revenue'], 0, ',', '.') . ' đ)';
            $detailSheet->setCellValue("A{$curDetailRow}", $groupBannerTitle);
            $detailSheet->mergeCells("A{$curDetailRow}:I{$curDetailRow}");
            $detailSheet->getStyle("A{$curDetailRow}:I{$curDetailRow}")->applyFromArray([
                'font'      => ['bold' => true, 'size' => 12, 'color' => ['argb' => 'FFFFFFFF']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF0F172A']],
            ]);
            $detailSheet->getRowDimension($curDetailRow)->setRowHeight(26);
            $curDetailRow += 2;

            foreach ($bucket['items'] as $entry) {
                $customer = $entry['customer'];
                $ledgerStatement = $entry['statement'];

                $blockMeta = $this->writeCustomerLedgerBlockToSheet(
                    $detailSheet,
                    $customer,
                    $ledgerStatement,
                    $curDetailRow,
                    false,
                    false
                );

                $summaryEntries[] = [
                    'customer'  => $customer,
                    'statement' => $ledgerStatement,
                    'meta'      => $blockMeta,
                ];

                $curDetailRow = $blockMeta['next_row'] + 2;
            }
        }

        if ($periodTitleForBanner === '') {
            if ($ledgerMode === 'all') {
                $periodTitleForBanner = 'TẤT CẢ THỜI GIAN';
            } elseif ($ledgerStartDate || $ledgerEndDate) {
                $periodTitleForBanner = 'TỪ ' . ($ledgerStartDate ?: '...') . ' ĐẾN ' . ($ledgerEndDate ?: '...');
            } else {
                try {
                    $periodTitleForBanner = 'T' . \Carbon\Carbon::parse(($ledgerMonthInput ?: now()->format('Y-m')) . '-01')->format('m.Y');
                } catch (\Throwable $e) {
                    $periodTitleForBanner = now()->format('m.Y');
                }
            }
        }

        // Auto-size cột Sheet Chi tiết công nợ
        foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I'] as $col) {
            $detailSheet->getColumnDimension($col)->setAutoSize(true);
        }

        if (empty($summaryEntries)) {
            $detailSheet->setCellValue('A1', 'Không có khách hàng nào phù hợp với điều kiện lọc.');
            $detailSheet->getStyle('A1')->getFont()->setItalic(true)->getColor()->setARGB('FF64748B');
        }

        // Ngày hiển thị trên cột Nợ Cuối Kỳ và Nợ Hiện Tại của Bảng tổng hợp
        $closingDateLabel = date('d/m/Y');
        if ($ledgerMode === 'month' && $ledgerMonthInput && $ledgerMonthInput !== 'all') {
            try {
                $closingDateLabel = \Carbon\Carbon::parse($ledgerMonthInput . '-01')->endOfMonth()->format('d/m/Y');
            } catch (\Throwable $e) {}
        } elseif ($ledgerMode === 'range' && $ledgerEndDate) {
            try {
                $closingDateLabel = \Carbon\Carbon::parse($ledgerEndDate)->format('d/m/Y');
            } catch (\Throwable $e) {}
        }
        $currentDateLabel = date('d/m/Y');

        // Sheet 1: Tổng hợp danh sách & liên kết công thức sang Sheet Chi_tiet_cong_no
        $summarySheet->setCellValue('A1', 'BẢNG TỔNG HỢP CÔNG NỢ CHI TIẾT KHÁCH HÀNG ' . $periodTitleForBanner);
        $summarySheet->mergeCells('A1:J1');
        $summarySheet->getStyle('A1')->getFont()->setSize(15)->setBold(true)->getColor()->setARGB('FF1E3A8A');
        $summarySheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $summarySheet->setCellValue('A2', 'Số lượng KH: ' . count($summaryEntries) . ' | Ngày lập: ' . date('d/m/Y H:i') . ' | Xem chi tiết từng khách tại sheet "Chi_tiet_cong_no"');
        $summarySheet->mergeCells('A2:J2');
        $summarySheet->getStyle('A2')->getFont()->setItalic(true)->setSize(10)->getColor()->setARGB('FF64748B');
        $summarySheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $summaryHeaders = [
            'STT',
            'Mã KH',
            'Tên khách hàng',
            'Số dư đầu kỳ (₫)',
            'Phát Sinh Đơn (₫)',
            'Thanh Toán (₫)',
            'CK Tháng (₫)',
            'Đối Trừ (₫)',
            "Nợ Cuối Kỳ ({$closingDateLabel}) (₫)",
            "Nợ Hiện Tại ({$currentDateLabel}) (₫)",
        ];
        $summaryCols = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J'];
        foreach ($summaryHeaders as $idx => $h) {
            $summarySheet->setCellValue($summaryCols[$idx] . '4', $h);
        }
        $summarySheet->getStyle('A4:J4')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1E293B']],
        ]);
        $summarySheet->getRowDimension(4)->setRowHeight(28);

        $sRow = 5;
        $firstSummaryDataRow = 5;
        foreach ($summaryEntries as $idx => $item) {
            $c = $item['customer'];
            $m = $item['meta'];
            $openingRef = "'Chi_tiet_cong_no'!I{$m['opening_row']}";
            $periodRef  = $m['period_summary_row'];
            $closingRef = $m['period_closing_row'];
            $currentRef = $m['current_debt_row'] ? "'Chi_tiet_cong_no'!I{$m['current_debt_row']}" : "'Chi_tiet_cong_no'!I{$closingRef}";

            $summarySheet->setCellValue('A' . $sRow, $idx + 1);
            $summarySheet->setCellValueExplicit('B' . $sRow, (string) ($c->customer_code ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $summarySheet->setCellValueExplicit('C' . $sRow, (string) $c->name, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);

            $summarySheet->setCellValue('D' . $sRow, "={$openingRef}");
            $summarySheet->setCellValue('E' . $sRow, "='Chi_tiet_cong_no'!D{$periodRef}");
            $summarySheet->setCellValue('F' . $sRow, "='Chi_tiet_cong_no'!E{$periodRef}");
            $summarySheet->setCellValue('G' . $sRow, "='Chi_tiet_cong_no'!F{$periodRef}");
            $summarySheet->setCellValue('H' . $sRow, "='Chi_tiet_cong_no'!G{$periodRef}");
            $summarySheet->setCellValue('I' . $sRow, "='Chi_tiet_cong_no'!I{$closingRef}");
            $summarySheet->setCellValue('J' . $sRow, "={$currentRef}");

            $summarySheet->getCell("C{$sRow}")->getHyperlink()->setUrl("sheet://'Chi_tiet_cong_no'!A{$m['title_row']}");
            $summarySheet->getStyle("C{$sRow}")->getFont()->setBold(true)->getColor()->setARGB('FF1D4ED8');

            $summarySheet->getRowDimension($sRow)->setRowHeight(21);
            $sRow++;
        }

        $lastSummaryDataRow = $sRow - 1;
        $summaryTotalRow = $sRow;
        $summarySheet->setCellValue('A' . $summaryTotalRow, 'TỔNG CỘNG (' . count($summaryEntries) . ' KHÁCH HÀNG)');
        $summarySheet->mergeCells("A{$summaryTotalRow}:C{$summaryTotalRow}");
        foreach (['D', 'E', 'F', 'G', 'H', 'I', 'J'] as $col) {
            if ($lastSummaryDataRow >= $firstSummaryDataRow) {
                $summarySheet->setCellValue($col . $summaryTotalRow, "=SUM({$col}{$firstSummaryDataRow}:{$col}{$lastSummaryDataRow})");
            } else {
                $summarySheet->setCellValue($col . $summaryTotalRow, 0);
            }
        }
        $summarySheet->getStyle("A{$summaryTotalRow}:J{$summaryTotalRow}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 11, 'color' => ['argb' => 'FF0F172A']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFDE047']],
        ]);
        $summarySheet->getRowDimension($summaryTotalRow)->setRowHeight(26);

        $summarySheet->getStyle("A4:J{$summaryTotalRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $summarySheet->getStyle("A4:J{$summaryTotalRow}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        if ($lastSummaryDataRow >= $firstSummaryDataRow) {
            $summarySheet->getStyle("A{$firstSummaryDataRow}:B{$lastSummaryDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
        $summarySheet->getStyle("D{$firstSummaryDataRow}:J{$summaryTotalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $summarySheet->getStyle("D{$firstSummaryDataRow}:J{$summaryTotalRow}")->getNumberFormat()->setFormatCode('#,##0');
        $summarySheet->getStyle("A{$summaryTotalRow}:J{$summaryTotalRow}")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_DOUBLE);

        foreach ($summaryCols as $col) {
            $summarySheet->getColumnDimension($col)->setAutoSize(true);
        }

        $spreadsheet->setActiveSheetIndex(0);

        $periodSlug = $ledgerMode === 'all'
            ? 'All'
            : ($ledgerMode === 'range'
                ? trim(($ledgerStartDate ?: 'Start') . '_to_' . ($ledgerEndDate ?: 'End'))
                : ($ledgerMonthInput ?: now()->format('Y-m')));
        $periodSlug = preg_replace('/[^A-Za-z0-9_\-]/', '', $periodSlug);
        $filename = 'Chi_Tiet_Cong_No_Gop_' . $periodSlug . '_' . date('Ymd_His') . '.xlsx';

        return response()->streamDownload(function() use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /**
     * Ghi block sổ chi tiết công nợ của 1 khách hàng vào Worksheet tại $startRow (tái sử dụng cho cả 1 KH và gộp nhiều KH).
     *
     * @return array{next_row:int,title_row:int,header_row:int,opening_row:int,first_data_row:int,last_data_row:int,period_summary_row:int,period_closing_row:int,current_debt_row:?int,last_row:int}
     */
    protected function writeCustomerLedgerBlockToSheet(
        \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet,
        Customer $customer,
        array $ledgerStatement,
        int $startRow = 1,
        bool $hasRowFilter = false,
        bool $applyAutoSize = true
    ): array {
        $ledgerRows = $ledgerStatement['rows'];
        $openingDebtVal = (float) $ledgerStatement['opening_debt'];
        $openingDebtDate = $ledgerStatement['opening_debt_date'] ?? '';
        $periodAdjustmentTotalVal = (float) ($ledgerStatement['period_adjustment_total'] ?? 0);
        $periodClosingDebtVal = (float) $ledgerStatement['period_closing_debt'];
        $ledgerDiscount = $ledgerStatement['monthly_discount'];
        $hasAfterRows = !empty($ledgerStatement['has_after_rows']);
        $currentDebtVal = (float) $ledgerStatement['current_debt'];
        $monthTitle = $ledgerStatement['month_title'];
        $selMonth = $ledgerStatement['selected_month'];

        $titleRow = $startRow;
        $metaRow = $startRow + 1;
        $headerRow = $startRow + 3;

        $sheet->setCellValue("A{$titleRow}", 'CÔNG NỢ ' . mb_strtoupper($customer->name) . ' ' . $monthTitle);
        $sheet->mergeCells("A{$titleRow}:I{$titleRow}");
        $sheet->getStyle("A{$titleRow}")->getFont()->setSize(15)->setBold(true)->getColor()->setARGB('FF1E3A8A');
        $sheet->getStyle("A{$titleRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $metaParts = [];
        if ($customer->customer_code) $metaParts[] = 'Mã KH: ' . $customer->customer_code;
        $groupNamesText = $customer->effective_market_groups->pluck('name')->filter()->implode(', ');
        $metaParts[] = 'Nhóm KH: ' . ($groupNamesText !== '' ? $groupNamesText : 'Chưa phân nhóm');
        if ($customer->phone) $metaParts[] = 'SĐT: ' . $customer->phone;
        $metaParts[] = 'Ngày lập: ' . date('d/m/Y H:i');
        $sheet->setCellValue("A{$metaRow}", implode(' | ', $metaParts));
        $sheet->mergeCells("A{$metaRow}:I{$metaRow}");
        $sheet->getStyle("A{$metaRow}")->getFont()->setItalic(true)->setSize(10)->getColor()->setARGB('FF64748B');
        $sheet->getStyle("A{$metaRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $headers = ['Ngày / Tháng', 'Khách Hàng / Nội Dung', 'Số Đơn Hàng', 'Tổng Tiền Đơn Hàng (₫)', 'Thanh Toán (₫)', 'CK Tháng (₫)', 'Đối Trừ (₫)', 'Thời Gian TT', 'Công Nợ (Lũy Kế) (₫)'];
        $cols = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I'];
        foreach ($headers as $idx => $h) {
            $sheet->setCellValue($cols[$idx] . $headerRow, $h);
        }
        $sheet->getStyle("A{$headerRow}:I{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1E293B']],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(28);

        // Dư Nợ Mang Sang
        $row = $startRow + 4;
        $openingRow = $row;
        $sheet->setCellValue('A' . $row, $openingDebtDate);
        $sheet->setCellValue('B' . $row, 'Dư Nợ Mang Sang');
        $sheet->mergeCells("B{$row}:C{$row}");
        $sheet->setCellValue('I' . $row, $openingDebtVal);
        $sheet->getStyle("A{$row}:I{$row}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FF0F172A']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE0F2FE']],
        ]);
        $sheet->getStyle("I{$row}")->applyFromArray([
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFBAE6FD']],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(24);
        $row++;

        $firstDataRow = $row;
        foreach ($ledgerRows as $entry) {
            if ($entry['event_type'] === 'order') {
                $dateCell = $entry['display_date'];
                if ($entry['status'] === 'cancelled') {
                    $dateCell = 'Hủy đơn (' . $entry['display_date'] . ')';
                } elseif (!empty($entry['is_returned'])) {
                    $dateCell = 'Trả ván (' . $entry['display_date'] . ')';
                } elseif ($entry['status'] === 'pending') {
                    $dateCell = $entry['display_date'] . ' (Chờ duyệt)';
                }

                $sheet->setCellValue('A' . $row, $dateCell);
                $sheet->setCellValueExplicit('B' . $row, (string) $entry['project_name'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet->setCellValueExplicit('C' . $row, (string) $entry['order_code'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                if ((float) $entry['debit'] > 0) {
                    $sheet->setCellValue('D' . $row, (float) $entry['debit']);
                }
                if (!$hasRowFilter) {
                    $prev = $row - 1;
                    $sheet->setCellValue('I' . $row, "=I{$prev}+D{$row}-E{$row}-F{$row}-G{$row}");
                } else {
                    $sheet->setCellValue('I' . $row, (float) $entry['running_debt']);
                }
                $sheet->getStyle("I{$row}")->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFF8FAFC']],
                ]);
            } else {
                $pm = (string) ($entry['payment_method'] ?? 'transfer');
                $methodLabel = \App\Models\CustomerPayment::methodLabel($pm);
                $desc = $methodLabel . (!empty($entry['payment_note']) ? (' · ' . $entry['payment_note']) : '');
                $creditPaid = (float) ($entry['credit_paid'] ?? 0);
                $creditDiscount = (float) ($entry['credit_discount'] ?? 0);
                $creditAdjustment = (float) ($entry['credit_adjustment'] ?? 0);
                $creditVal = (float) $entry['credit'];
                $isDiscountRow = ($pm === 'discount');
                $isAdjRow = ($pm === 'adjustment') || (!$isDiscountRow && $creditVal < 0);
                $isNeg = $creditVal < 0;
                $orderRef = !empty($entry['linked_order_code'])
                    ? (string) $entry['linked_order_code']
                    : ($isDiscountRow ? 'CK Tháng' : ($isAdjRow ? ($isNeg ? 'Cộng công nợ' : 'Đối trừ') : 'Thanh toán'));

                $sheet->setCellValue('A' . $row, $entry['display_date']);
                $sheet->setCellValueExplicit('B' . $row, $desc, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet->setCellValueExplicit('C' . $row, $orderRef, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                if ($creditPaid != 0) {
                    $sheet->setCellValue('E' . $row, $creditPaid);
                }
                if ($creditDiscount != 0) {
                    $sheet->setCellValue('F' . $row, $creditDiscount);
                }
                if ($creditAdjustment != 0) {
                    $sheet->setCellValue('G' . $row, $creditAdjustment);
                }
                $sheet->setCellValue('H' . $row, $entry['payment_date_display']);
                if (!$hasRowFilter) {
                    $prev = $row - 1;
                    $sheet->setCellValue('I' . $row, "=I{$prev}+D{$row}-E{$row}-F{$row}-G{$row}");
                } else {
                    $sheet->setCellValue('I' . $row, (float) $entry['running_debt']);
                }

                $rowBg = $isDiscountRow ? 'FFFFFBEB' : ($isNeg ? 'FFFFF8F8' : ($isAdjRow ? 'FFFFF7ED' : 'FFF7FDF9'));
                $payTextColor = $isDiscountRow ? 'FFB45309' : ($isNeg ? 'FFBE123C' : ($isAdjRow ? 'FFC2410C' : 'FF059669'));
                $sheet->getStyle("A{$row}:I{$row}")->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $rowBg]],
                ]);
                $sheet->getStyle("A{$row}:B{$row}")->getFont()->setBold(true)->getColor()->setARGB($payTextColor);
                $sheet->getStyle("E{$row}:G{$row}")->getFont()->setBold(true)->getColor()->setARGB($payTextColor);
                $sheet->getStyle("I{$row}")->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $isDiscountRow ? 'FFFEF3C7' : ($isNeg ? 'FFFFF1F2' : 'FFF0FDF4')]],
                ]);
            }
            $sheet->getRowDimension($row)->setRowHeight(21);
            $row++;
        }

        $lastDataRow = $row - 1;
        $hasEligibleDiscount = $ledgerDiscount && !empty($ledgerDiscount['is_eligible']) && empty($ledgerDiscount['is_applied']) && ($ledgerDiscount['discount_amount'] ?? 0) > 0;
        $hasCurrentDebtRow = $hasAfterRows || $selMonth !== 'all' || !empty($ledgerStatement['has_date_range']);

        // Tổng Phát Sinh kỳ (theo bộ lọc nếu đang lọc)
        $periodSummaryRow = $row;
        $summaryTitle = 'Tổng Phát Sinh ' . $monthTitle . ($hasRowFilter ? ' (Theo bộ lọc)' : '');
        $sheet->setCellValue('A' . $row, $summaryTitle);
        $sheet->mergeCells("A{$row}:C{$row}");
        if ($lastDataRow >= $firstDataRow) {
            $sheet->setCellValue('D' . $row, "=SUM(D{$firstDataRow}:D{$lastDataRow})");
            $sheet->setCellValue('E' . $row, "=SUM(E{$firstDataRow}:E{$lastDataRow})");
            $sheet->setCellValue('F' . $row, "=SUM(F{$firstDataRow}:F{$lastDataRow})");
            $sheet->setCellValue('G' . $row, "=SUM(G{$firstDataRow}:G{$lastDataRow})");
        } else {
            $sheet->setCellValue('D' . $row, 0);
            $sheet->setCellValue('E' . $row, 0);
            $sheet->setCellValue('F' . $row, 0);
            $sheet->setCellValue('G' . $row, 0);
        }
        if (!$hasRowFilter && $lastDataRow >= $firstDataRow) {
            $sheet->setCellValue('I' . $row, "=I{$openingRow}+D{$row}-E{$row}-F{$row}-G{$row}");
        } else {
            $sheet->setCellValue('I' . $row, $periodClosingDebtVal);
        }
        $sheet->getStyle("A{$row}:I{$row}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FF0F172A']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE2E8F0']],
        ]);
        $filteredAdjTotalVal = $hasRowFilter
            ? array_reduce($ledgerRows, fn($acc, $r) => $acc + (float) ($r['credit_adjustment'] ?? 0), 0.0)
            : $periodAdjustmentTotalVal;
        $sheet->getStyle("E{$row}")->getFont()->getColor()->setARGB('FF059669');
        $sheet->getStyle("F{$row}")->getFont()->getColor()->setARGB('FFB45309');
        $sheet->getStyle("G{$row}")->getFont()->getColor()->setARGB($filteredAdjTotalVal < 0 ? 'FFBE123C' : 'FFC2410C');
        $sheet->getRowDimension($row)->setRowHeight(24);
        $row++;

        // Tổng Nợ kỳ
        $periodClosingRow = $row;
        $isPeriodFinalRow = !$hasEligibleDiscount && !$hasCurrentDebtRow;
        $sheet->setCellValue('A' . $row, 'Tổng Nợ ' . $monthTitle);
        $sheet->mergeCells("A{$row}:H{$row}");
        if (!$hasRowFilter) {
            $sheet->setCellValue('I' . $row, "=I{$periodSummaryRow}");
        } else {
            $sheet->setCellValue('I' . $row, $periodClosingDebtVal);
        }
        $sheet->getStyle("A{$row}:I{$row}")->applyFromArray([
            'font' => ['bold' => true, 'size' => $isPeriodFinalRow ? 12 : 11, 'color' => ['argb' => 'FF0F172A']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $isPeriodFinalRow ? 'FFFDE047' : 'FFDBEAFE']],
        ]);
        $sheet->getStyle("I{$row}")->getFont()->getColor()->setARGB($periodClosingDebtVal > 0 ? 'FFBE123C' : 'FF047857');
        $sheet->getRowDimension($row)->setRowHeight($isPeriodFinalRow ? 28 : 25);
        $row++;

        if ($hasEligibleDiscount) {
            $discAmt = (float) $ledgerDiscount['discount_amount'];
            $afterDisc = $periodClosingDebtVal - $discAmt;

            $sheet->setCellValue('A' . $row, 'Chiết Khấu ' . $ledgerDiscount['discount_percent'] . '% DS Lic ' . $monthTitle . ' (Dự kiến chưa chốt)');
            $sheet->mergeCells("A{$row}:H{$row}");
            $sheet->setCellValue('I' . $row, -$discAmt);
            $sheet->getStyle("A{$row}:I{$row}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => 'FF92400E']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFEF08A']],
            ]);
            $sheet->getStyle("I{$row}")->getFont()->getColor()->setARGB('FFB45309');
            $sheet->getRowDimension($row)->setRowHeight(24);
            $row++;

            $sheet->setCellValue('A' . $row, 'Tổng Nợ ' . $monthTitle . ' Sau Trừ Chiết Khấu');
            $sheet->mergeCells("A{$row}:H{$row}");
            $sheet->setCellValue('I' . $row, $afterDisc);
            $sheet->getStyle("A{$row}:I{$row}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => 'FF0F172A']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFEF3C7']],
            ]);
            $sheet->getStyle("I{$row}")->getFont()->getColor()->setARGB($afterDisc > 0 ? 'FFBE123C' : 'FF047857');
            $sheet->getRowDimension($row)->setRowHeight(25);
            $row++;
        }

        $currentDebtRow = null;
        if ($hasCurrentDebtRow) {
            $currentDebtRow = $row;
            $sheet->setCellValue('A' . $row, 'Tổng Nợ Tính Đến ' . date('d/m/Y'));
            $sheet->mergeCells("A{$row}:H{$row}");
            $sheet->setCellValue('I' . $row, $currentDebtVal);
            $sheet->getStyle("A{$row}:I{$row}")->applyFromArray([
                'font' => ['bold' => true, 'size' => 12, 'color' => ['argb' => 'FF0F172A']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFDE047']],
            ]);
            $sheet->getStyle("I{$row}")->getFont()->getColor()->setARGB($currentDebtVal > 0 ? 'FFBE123C' : 'FF047857');
            $sheet->getRowDimension($row)->setRowHeight(28);
            $row++;
        }

        $lastRow = $row - 1;
        $sheet->getStyle("A{$headerRow}:I{$lastRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getStyle("A{$headerRow}:I{$lastRow}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle("A{$openingRow}:A{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        if ($lastDataRow >= $firstDataRow) {
            $sheet->getStyle("B{$firstDataRow}:B{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle("C{$firstDataRow}:C{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("H{$firstDataRow}:H{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
        $sheet->getStyle("D{$openingRow}:G{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("I{$openingRow}:I{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("D{$openingRow}:G{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle("I{$openingRow}:I{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle("A{$lastRow}:I{$lastRow}")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_DOUBLE);

        if ($applyAutoSize) {
            foreach ($cols as $col) {
                $sheet->getColumnDimension($col)->setAutoSize(true);
            }
        }

        return [
            'next_row'           => $row,
            'title_row'          => $titleRow,
            'header_row'         => $headerRow,
            'opening_row'        => $openingRow,
            'first_data_row'     => $firstDataRow,
            'last_data_row'      => $lastDataRow,
            'period_summary_row' => $periodSummaryRow,
            'period_closing_row' => $periodClosingRow,
            'current_debt_row'   => $currentDebtRow,
            'last_row'           => $lastRow,
        ];
    }

    public function exportOrdersExcel(Request $request, Customer $customer)
    {
        $user = auth()->user();
        abort_unless($customer->isAccessibleBy($user), 403, 'Bạn không có quyền truy cập khách hàng này.');

        $search    = $request->input('search', '');
        $status    = $request->input('status', 'all');
        $filterType = trim((string) $request->input('filter_type', ''));
        $filterRelationType = trim((string) $request->input('filter_relation_type', ''));
        $startDate = trim((string) $request->input('start_date', ''));
        $endDate   = trim((string) $request->input('end_date', ''));
        if ($startDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
            $startDate = '';
        }
        if ($endDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
            $endDate = '';
        }
        if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }
        $ledgerMonth = trim((string) $request->input('ledger_month', ''));

        if ($startDate === '' && $endDate === '' && $ledgerMonth && $ledgerMonth !== 'all' && $ledgerMonth !== 'custom' && preg_match('/^\d{4}-\d{2}$/', $ledgerMonth)) {
            $mCarbon = \Carbon\Carbon::parse($ledgerMonth . '-01');
            $startDate = $mCarbon->copy()->startOfMonth()->format('Y-m-d');
            $endDate = $mCarbon->copy()->endOfMonth()->format('Y-m-d');
        }

        $query = $customer->orders()
            ->whereNotNhapKho()
            ->when(!$status || $status !== 'draft', fn($q) => $q->where('status', '!=', 'draft'))
            ->with([
                'supplies.items',
                'supplies.minLateItems',
                'supplies.glassItems',
            ])
            ->when($search, function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('order_code', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%");
                });
            })
            ->when($status && $status !== 'all', function ($q) use ($status) {
                $q->where('status', $status);
            })
            ->when($filterType !== '', function ($q) use ($filterType) {
                if ($filterType === 'rework') {
                    $q->where('relation_type', 'rework');
                } else {
                    $q->where('type', $filterType);
                }
            })
            ->when($filterRelationType !== '', function ($q) use ($filterRelationType) {
                if ($filterRelationType === 'main') {
                    $q->whereNull('relation_type');
                } elseif (in_array($filterRelationType, ['rework', 'additional', 'warranty'], true)) {
                    $q->where('relation_type', $filterRelationType);
                } elseif ($filterRelationType === 'returned') {
                    $q->where('board_return_status', 'returned');
                }
            })
            ->when($startDate !== '', function ($q) use ($startDate) {
                $q->whereRaw('COALESCE(order_date, created_at) >= ?', [$startDate . ' 00:00:00']);
            })
            ->when($endDate !== '', function ($q) use ($endDate) {
                $q->whereRaw('COALESCE(order_date, created_at) <= ?', [$endDate . ' 23:59:59']);
            })
            ->orderByRaw('COALESCE(order_date, created_at) asc')
            ->orderBy('id', 'asc');

        $orders = $query->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Don_hang');

        $hasExplicitRange = (trim((string) $request->input('start_date', '')) !== '' || trim((string) $request->input('end_date', '')) !== '');
        if ($hasExplicitRange) {
            if ($startDate !== '' && $endDate !== '') {
                $periodLabel = 'TỪ ' . \Carbon\Carbon::parse($startDate)->format('d/m/Y') . ' ĐẾN ' . \Carbon\Carbon::parse($endDate)->format('d/m/Y');
            } elseif ($startDate !== '') {
                $periodLabel = 'TỪ ' . \Carbon\Carbon::parse($startDate)->format('d/m/Y');
            } else {
                $periodLabel = 'ĐẾN ' . \Carbon\Carbon::parse($endDate)->format('d/m/Y');
            }
        } elseif ($ledgerMonth && $ledgerMonth !== 'all' && $ledgerMonth !== 'custom' && preg_match('/^\d{4}-\d{2}$/', $ledgerMonth)) {
            $periodLabel = 'T' . \Carbon\Carbon::parse($ledgerMonth . '-01')->format('n.Y');
        } else {
            $periodLabel = 'TOÀN BỘ';
        }

        $sheet->setCellValue('A1', 'DANH SÁCH ĐƠN HÀNG - ' . mb_strtoupper($customer->name) . ' (' . $periodLabel . ')');
        $sheet->mergeCells('A1:I1');
        $sheet->getStyle('A1')->getFont()->setSize(15)->setBold(true)->getColor()->setARGB('FF1E3A8A');
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->setCellValue('A2', 'Mã KH: ' . ($customer->customer_code ?: '—') . ' | SĐT: ' . ($customer->phone ?: '—') . ' | Ngày xuất: ' . date('d/m/Y H:i'));
        $sheet->mergeCells('A2:I2');
        $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(10)->getColor()->setARGB('FF64748B');
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $headers = ['STT', 'Mã đơn', 'Loại đơn', 'Tên công trình', 'Ngày đặt', 'Số tấm', 'Tổng diện tích (m²)', 'Giá trị đơn (₫)', 'Trạng thái'];
        $cols = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I'];
        foreach ($headers as $idx => $h) {
            $sheet->setCellValue($cols[$idx] . '4', $h);
        }

        $sheet->getStyle('A4:I4')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1E293B']]
        ]);
        $sheet->getRowDimension(4)->setRowHeight(26);

        $statusLabels = [
            'draft'         => 'Nháp',
            'pending'       => 'Chờ xử lý',
            'transferred'   => 'Chuyển sản xuất',
            'in_production' => 'Đang sản xuất',
            'completed'     => 'Hoàn thành',
            'cancelled'     => 'Đã hủy',
        ];
        $typeLabels = [
            'acrylic'     => 'Acrylic',
            'min_late'    => 'Min Late',
            'min_late_bm' => 'Min-Late BM',
            'glass'       => 'Cánh kính',
            'Flywood'     => 'Flywood',
            'lic'         => 'Gia công lic',
            'service'     => 'Dịch vụ & Vật tư',
        ];

        $row = 5;
        $firstDataRow = $row;
        foreach ($orders as $i => $o) {
            $sheets = (float) $o->total_sheets;
            $area = (float) $o->total_area;
            $isReturned = ($o->board_return_status === 'returned');
            $addsToDebt = !in_array($o->status, ['draft', 'cancelled']) && !$isReturned;
            $amount = $addsToDebt ? (float) round($o->total_amount ?? 0, -3) : 0.0;
            $dt = $o->order_date ? \Carbon\Carbon::parse($o->order_date) : \Carbon\Carbon::parse($o->created_at);
            $typeLabel = $o->relation_type === 'rework'
                ? 'Sửa tấm'
                : ($typeLabels[$o->type] ?? ($o->type ?: '—'));

            $sheet->setCellValue('A' . $row, $i + 1);
            $sheet->setCellValueExplicit('B' . $row, (string) ($o->order_code ?: '—'), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('C' . $row, $typeLabel);
            $sheet->setCellValueExplicit('D' . $row, (string) ($o->customer_name ?: '—'), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('E' . $row, $dt->format('d/m/Y'));
            $sheet->setCellValue('F' . $row, $sheets > 0 ? $sheets : 0);
            $sheet->setCellValue('G' . $row, $area > 0 ? $area : 0);
            $sheet->setCellValue('H' . $row, $amount);
            $sheet->setCellValue('I' . $row, $isReturned ? 'Trả ván' : ($statusLabels[$o->status] ?? $o->status));

            $row++;
        }

        // Summary row
        $lastDataRow = $row - 1;
        $sheet->setCellValue('A' . $row, 'TỔNG CỘNG (' . count($orders) . ' đơn hàng):');
        $sheet->mergeCells("A{$row}:E{$row}");
        if ($lastDataRow >= $firstDataRow) {
            $sheet->setCellValue('F' . $row, "=SUM(F{$firstDataRow}:F{$lastDataRow})");
            $sheet->setCellValue('G' . $row, "=SUM(G{$firstDataRow}:G{$lastDataRow})");
            $sheet->setCellValue('H' . $row, "=SUM(H{$firstDataRow}:H{$lastDataRow})");
        } else {
            $sheet->setCellValue('F' . $row, 0);
            $sheet->setCellValue('G' . $row, 0);
            $sheet->setCellValue('H' . $row, 0);
        }
        $sheet->setCellValue('I' . $row, '');

        $lastRow = $row;
        $sheet->getStyle("A4:I{$lastRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        if ($lastRow > 5) {
            $sheet->getStyle("A5:C" . ($lastRow - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("D5:D" . ($lastRow - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle("E5:E" . ($lastRow - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("F5:H{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("I5:I{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        $sheet->getStyle("F5:F{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle("G5:G{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.00');
        $sheet->getStyle("H5:H{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');

        $sheet->getStyle("A{$lastRow}:I{$lastRow}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFF1F5F9']]
        ]);
        $sheet->getStyle("A{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        foreach ($cols as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $filename = 'Don_Hang_' . ($customer->customer_code ?: 'KH') . '_' . date('Ymd_His') . '.xlsx';

        return response()->streamDownload(function() use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    public function exportPaymentsExcel(Request $request, Customer $customer)
    {
        $user = auth()->user();
        abort_unless($customer->isAccessibleBy($user), 403, 'Bạn không có quyền truy cập khách hàng này.');

        $paymentDate = $request->input('payment_date');
        $query = $customer->customerPayments()->with(['creator', 'order']);
        if ($paymentDate) {
            $query->whereDate('payment_date', $paymentDate);
        }
        $payments = $query->orderBy('payment_date', 'desc')->orderBy('id', 'desc')->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Thanh_toan');

        $sheet->setCellValue('A1', 'LỊCH SỬ THANH TOÁN - ' . mb_strtoupper($customer->name));
        $sheet->mergeCells('A1:G1');
        $sheet->getStyle('A1')->getFont()->setSize(15)->setBold(true)->getColor()->setARGB('FF1E3A8A');
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->setCellValue('A2', 'Mã KH: ' . ($customer->customer_code ?: '—') . ' | SĐT: ' . ($customer->phone ?: '—') . ' | Ngày xuất: ' . date('d/m/Y H:i'));
        $sheet->mergeCells('A2:G2');
        $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(10)->getColor()->setARGB('FF64748B');
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $headers = ['STT', 'Ngày thanh toán', 'Số tiền (₫)', 'Phương thức', 'Đơn hàng liên kết', 'Ghi chú', 'Người ghi nhận'];
        $cols = ['A', 'B', 'C', 'D', 'E', 'F', 'G'];
        foreach ($headers as $idx => $h) {
            $sheet->setCellValue($cols[$idx] . '4', $h);
        }

        $sheet->getStyle('A4:G4')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1E293B']]
        ]);
        $sheet->getRowDimension(4)->setRowHeight(26);

        $row = 5;
        $totalPaid = 0;

        foreach ($payments as $i => $p) {
            $amount = (float) $p->amount;
            $totalPaid += $amount;

            $sheet->setCellValue('A' . $row, $i + 1);
            $sheet->setCellValue('B' . $row, $p->payment_date ? \Carbon\Carbon::parse($p->payment_date)->format('d/m/Y') : '—');
            $sheet->setCellValue('C' . $row, $amount);
            $sheet->setCellValue('D' . $row, \App\Models\CustomerPayment::methodLabel($p->payment_method));
            $sheet->setCellValueExplicit('E' . $row, (string) ($p->order ? $p->order->order_code : 'Thanh toán chung'), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('F' . $row, $p->note ?: '—');
            $sheet->setCellValue('G' . $row, $p->creator->name ?? 'Hệ thống');

            $row++;
        }

        // Summary row
        $sheet->setCellValue('A' . $row, 'TỔNG CỘNG (' . count($payments) . ' giao dịch):');
        $sheet->mergeCells("A{$row}:B{$row}");
        $sheet->setCellValue('C' . $row, $totalPaid);
        $sheet->setCellValue('D' . $row, '');
        $sheet->setCellValue('E' . $row, '');
        $sheet->setCellValue('F' . $row, '');
        $sheet->setCellValue('G' . $row, '');

        $lastRow = $row;
        $sheet->getStyle("A4:G{$lastRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        if ($lastRow > 5) {
            $sheet->getStyle("A5:B" . ($lastRow - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("C5:C{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("D5:E" . ($lastRow - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("F5:G" . ($lastRow - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        }

        $sheet->getStyle("C5:C{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');

        $sheet->getStyle("A{$lastRow}:G{$lastRow}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFF1F5F9']]
        ]);
        $sheet->getStyle("A{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        foreach ($cols as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $filename = 'Lich_Su_TT_' . ($customer->customer_code ?: 'KH') . '_' . date('Ymd_His') . '.xlsx';

        return response()->streamDownload(function() use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'customer_code'       => 'nullable|string|max:100|unique:customers,customer_code',
            'name'                => 'required|string|max:255',
            'phone'               => 'nullable|string|max:20',
            'address'             => 'nullable|string',
            'latitude'            => 'nullable|numeric',
            'longitude'           => 'nullable|numeric',
            'province'            => 'nullable|string|max:100',
            'ward'                => 'nullable|string|max:150',
            'tax_code'            => 'nullable|string|max:32',
            'tax_company_name'    => 'nullable|string|max:255',
            'tax_address'         => 'nullable|string|max:500',
            'tax_email'           => 'nullable|email|max:255',
            'status'              => 'nullable|string|max:100',
            'partner_competitors' => 'nullable',
            'feedback'            => 'nullable|string',
            'personality'         => 'nullable|string',
            'workshop_scale'      => 'nullable|string|max:255',
            'customer_proposal'   => 'nullable|string',
            'sale_proposal'       => 'nullable|string',
            'initial_debt'        => 'nullable|numeric',
            'debt_limit'          => 'nullable|numeric|min:0',
            'policy'              => 'nullable|string',
            'is_retail'           => 'nullable|boolean',
            'is_special'          => 'nullable|boolean',
            'default_discount_percent' => 'nullable|numeric|min:0|max:100',
            'market_group_id'          => 'nullable|exists:market_groups,id',
            'market_group_ids'         => 'nullable|array',
            'market_group_ids.*'       => 'exists:market_groups,id',
        ]);

        // Use provided code or auto-generate KH00001, KH00002, etc.
        if ($request->filled('customer_code')) {
            $customerCode = trim($request->customer_code);
        } else {
            $customerCode = $this->generateNextCustomerCode();
        }

        $partnerCompetitors = $request->partner_competitors;
        if (is_array($partnerCompetitors)) {
            $partnerCompetitors = implode(', ', array_filter($partnerCompetitors));
        }

        $photos = $this->processCustomerPhotos($request);

        $user = auth()->user();
        $userMarketGroupIds = ($user && !$user->canViewAllMarketGroups()) ? $user->marketGroups()->pluck('market_groups.id') : null;

        $targetGroupIds = $this->extractMarketGroupIdsFromRequest($request);
        if ($userMarketGroupIds !== null) {
            foreach ($targetGroupIds as $gid) {
                if (!$userMarketGroupIds->contains($gid)) {
                    abort(403, 'Bạn chỉ có thể thêm khách hàng vào nhóm thị trường của mình.');
                }
            }
            if (empty($targetGroupIds) && $userMarketGroupIds->isNotEmpty()) {
                $targetGroupIds = [(int) $userMarketGroupIds->first()];
            }
        }
        $targetMarketGroupId = $targetGroupIds[0] ?? null;

        $customer = Customer::create([
            'customer_code'       => $customerCode,
            'name'                => $request->name,
            'phone'               => $request->phone,
            'address'             => $request->address,
            'latitude'            => $request->latitude,
            'longitude'           => $request->longitude,
            'province'            => $request->province,
            'ward'                => $request->ward,
            'status'              => $request->status ?: 'Đang đặt hàng',
            'partner_competitors' => $partnerCompetitors,
            'feedback'            => $request->feedback,
            'personality'         => $request->personality,
            'workshop_scale'      => $request->workshop_scale,
            'customer_proposal'   => $request->customer_proposal,
            'sale_proposal'       => $request->sale_proposal,
            'debt'                => $request->initial_debt ?? 0,
            'debt_limit'          => $request->debt_limit ?? 0,
            'policy'              => $request->policy,
            'is_retail'           => $request->boolean('is_retail'),
            'is_special'          => $request->boolean('is_special'),
            'default_discount_percent' => $request->filled('default_discount_percent') ? (float)$request->default_discount_percent : 0,
            'photos'              => $photos,
            'market_group_id'     => $targetMarketGroupId,
        ]);

        $customer->syncMarketGroups($targetGroupIds, true);

        if ($user) {
            if ($user->can('assign customer') || $user->hasRole('Admin')) {
                if ($request->has('user_ids')) {
                    $customer->users()->sync($request->user_ids);
                }
            } else {
                $customer->users()->sync([$user->id]);
            }
        }

        // Log initial creation in CustomerHistory
        \App\Models\CustomerHistory::create([
            'customer_id'     => $customer->id,
            'user_id'         => $user?->id,
            'market_group_id' => $customer->market_group_id,
            'action'          => 'created',
            'summary'         => 'Khởi tạo thông tin khách hàng mới',
            'changes'         => null,
            'photos'          => $photos,
            'latitude'        => $request->latitude,
            'longitude'       => $request->longitude,
            'note'            => $request->input('edit_note') ?: 'Tạo mới hồ sơ khách hàng',
        ]);

        return redirect()->back()->with('success', 'Thêm khách hàng thành công.');
    }

    public function update(Request $request, Customer $customer)
    {
        abort_unless($customer->isAccessibleBy(auth()->user()), 403, 'Bạn không có quyền cập nhật khách hàng này.');

        $request->validate([
            'customer_code'       => 'nullable|string|max:100|unique:customers,customer_code,' . $customer->id,
            'name'                => 'required|string|max:255',
            'phone'               => 'nullable|string|max:20',
            'address'             => 'nullable|string',
            'latitude'            => 'nullable|numeric',
            'longitude'           => 'nullable|numeric',
            'province'            => 'nullable|string|max:100',
            'ward'                => 'nullable|string|max:150',
            'tax_code'            => 'nullable|string|max:32',
            'tax_company_name'    => 'nullable|string|max:255',
            'tax_address'         => 'nullable|string|max:500',
            'tax_email'           => 'nullable|email|max:255',
            'status'              => 'nullable|string|max:100',
            'partner_competitors' => 'nullable',
            'feedback'            => 'nullable|string',
            'personality'         => 'nullable|string',
            'workshop_scale'      => 'nullable|string|max:255',
            'customer_proposal'   => 'nullable|string',
            'sale_proposal'       => 'nullable|string',
            'initial_debt'        => 'nullable|numeric',
            'debt_limit'          => 'nullable|numeric|min:0',
            'policy'              => 'nullable|string',
            'is_retail'           => 'nullable|boolean',
            'is_special'          => 'nullable|boolean',
            'default_discount_percent' => 'nullable|numeric|min:0|max:100',
            'market_group_id'          => 'nullable|exists:market_groups,id',
            'market_group_ids'         => 'nullable|array',
            'market_group_ids.*'       => 'exists:market_groups,id',
        ]);

        $partnerCompetitors = $request->partner_competitors;
        if (is_array($partnerCompetitors)) {
            $partnerCompetitors = implode(', ', array_filter($partnerCompetitors));
        }

        $user = auth()->user();
        abort_unless($customer->isAccessibleBy($user), 403, 'Bạn không có quyền cập nhật khách hàng này.');

        $hasGroupInput = $request->boolean('has_market_group_ids')
            || $request->has('market_group_ids')
            || $request->has('market_group_id');
        $targetGroupIds = $hasGroupInput
            ? $this->extractMarketGroupIdsFromRequest($request)
            : $customer->getAllMarketGroupIds();

        if ($user && !$user->canViewAllMarketGroups() && $hasGroupInput) {
            $userMarketGroupIds = $user->marketGroups()->pluck('market_groups.id');
            foreach ($targetGroupIds as $gid) {
                if (!$userMarketGroupIds->contains($gid)) {
                    abort(403, 'Bạn không thể chuyển khách sang nhóm thị trường khác nhóm của mình.');
                }
            }
        }

        $oldGroupIdsSorted = $customer->getAllMarketGroupIds();
        sort($oldGroupIdsSorted);
        $oldGroupNamesText = $customer->effective_market_groups->pluck('name')->implode(', ');

        $oldAttributes = [
            'name'                => $customer->name,
            'phone'               => $customer->phone,
            'address'             => $customer->address,
            'province'            => $customer->province,
            'ward'                => $customer->ward,
            'tax_code'            => $customer->tax_code,
            'tax_company_name'    => $customer->tax_company_name,
            'tax_address'         => $customer->tax_address,
            'tax_email'           => $customer->tax_email,
            'status'              => $customer->status,
            'partner_competitors' => $customer->partner_competitors,
            'feedback'            => $customer->feedback,
            'personality'         => $customer->personality,
            'workshop_scale'      => $customer->workshop_scale,
            'customer_proposal'   => $customer->customer_proposal,
            'sale_proposal'       => $customer->sale_proposal,
            'debt_limit'          => $customer->debt_limit,
            'policy'              => $customer->policy,
            'market_group_id'     => $customer->market_group_id,
        ];
        $oldPhotos = is_array($customer->photos) ? $customer->photos : (is_string($customer->photos) ? (json_decode($customer->photos, true) ?: []) : []);

        $photos = $this->processCustomerPhotos($request, $oldPhotos);

        $updateData = [
            'name'                => $request->name,
            'phone'               => $request->phone,
            'address'             => $request->address,
            'latitude'            => $request->latitude,
            'longitude'           => $request->longitude,
            'province'            => $request->province,
            'ward'                => $request->ward,
            'tax_code'            => $request->filled('tax_code') ? trim($request->tax_code) : $customer->tax_code,
            'tax_company_name'    => $request->has('tax_company_name') ? trim((string) $request->tax_company_name) : $customer->tax_company_name,
            'tax_address'         => $request->has('tax_address') ? trim((string) $request->tax_address) : $customer->tax_address,
            'tax_email'           => $request->has('tax_email') ? trim((string) $request->tax_email) : $customer->tax_email,
            'status'              => $request->status,
            'partner_competitors' => $partnerCompetitors,
            'feedback'            => $request->feedback,
            'personality'         => $request->personality,
            'workshop_scale'      => $request->workshop_scale,
            'customer_proposal'   => $request->customer_proposal,
            'sale_proposal'       => $request->sale_proposal,
            'debt_limit'          => $request->debt_limit ?? 0,
            'policy'              => $request->policy,
            'is_retail'           => $request->boolean('is_retail'),
            'is_special'          => $request->boolean('is_special'),
            'default_discount_percent' => $request->has('default_discount_percent') ? (float)$request->default_discount_percent : $customer->default_discount_percent,
            'photos'              => $photos,
            'market_group_id'     => $hasGroupInput ? ($targetGroupIds[0] ?? null) : $customer->market_group_id,
        ];
        
        if ($request->has('initial_debt')) {
            $updateData['debt'] = $request->initial_debt ?? 0;
        }

        if ($request->filled('customer_code')) {
            $updateData['customer_code'] = trim($request->customer_code);
        }

        $debtChanged = isset($updateData['debt']) && (float) $updateData['debt'] != (float) $customer->debt;
        $customer->update($updateData);

        if ($hasGroupInput) {
            $customer->syncMarketGroups($targetGroupIds, true);
        }

        if ($debtChanged) {
            \App\Services\CustomerDebtService::syncCustomerDailyDebts($customer);
        }

        if ($user && ($user->can('assign customer') || $user->hasRole('Admin'))) {
            if ($request->has('user_ids')) {
                $customer->users()->sync($request->input('user_ids', []));
            }
        }

        // Track and log changes into CustomerHistory
        $fieldLabels = [
            'name'                => 'Tên khách hàng',
            'phone'               => 'Số điện thoại',
            'address'             => 'Địa chỉ',
            'province'            => 'Tỉnh / TP',
            'ward'                => 'Quận / Huyện / Xã',
            'tax_code'            => 'Mã số thuế',
            'tax_company_name'    => 'Tên công ty (Thuế)',
            'tax_address'         => 'Địa chỉ thuế',
            'tax_email'           => 'Email nhận HĐ',
            'status'              => 'Trạng thái',
            'partner_competitors' => 'Đối tác đối thủ',
            'feedback'            => 'Phản ánh về Gervin',
            'personality'         => 'Tính cách KH',
            'workshop_scale'      => 'Quy mô xưởng',
            'customer_proposal'   => 'Đề xuất KH',
            'sale_proposal'       => 'Đề xuất Sale',
            'debt_limit'          => 'Định mức nợ',
            'policy'              => 'Chính sách',
        ];

        $changes = [];
        $changedLabels = [];
        foreach ($fieldLabels as $field => $label) {
            $oldVal = $oldAttributes[$field] ?? null;
            $newVal = $customer->$field;
            $oldStr = trim((string)$oldVal);
            $newStr = trim((string)$newVal);
            if ($oldStr !== $newStr) {
                $changes[] = [
                    'field' => $field,
                    'label' => $label,
                    'old'   => $oldVal,
                    'new'   => $newVal,
                ];
                $changedLabels[] = $label;
            }
        }

        $newGroupIdsSorted = $customer->getAllMarketGroupIds();
        sort($newGroupIdsSorted);
        if ($oldGroupIdsSorted !== $newGroupIdsSorted) {
            $newGroupNamesText = $customer->effective_market_groups->pluck('name')->implode(', ');
            $changes[] = [
                'field' => 'market_group_ids',
                'label' => 'Nhóm thị trường',
                'old'   => $oldGroupNamesText ?: '—',
                'new'   => $newGroupNamesText ?: '—',
            ];
            $changedLabels[] = 'Nhóm thị trường';
        }

        $newPhotos = array_values(array_diff($photos, $oldPhotos));
        if (!empty($newPhotos)) {
            $changedLabels[] = 'Thêm ' . count($newPhotos) . ' ảnh mới';
        }

        $editNote = trim((string)$request->input('edit_note'));
        if (!empty($changes) || !empty($newPhotos) || !empty($editNote)) {
            $summary = !empty($changedLabels)
                ? 'Cập nhật ' . implode(', ', array_slice($changedLabels, 0, 3)) . (count($changedLabels) > 3 ? '...' : '')
                : 'Cập nhật ghi chú thông tin';

            \App\Models\CustomerHistory::create([
                'customer_id'     => $customer->id,
                'user_id'         => $user?->id,
                'market_group_id' => $customer->market_group_id,
                'action'          => 'updated',
                'summary'         => $summary,
                'changes'         => $changes,
                'photos'          => $newPhotos,
                'latitude'        => $request->latitude,
                'longitude'       => $request->longitude,
                'note'            => $editNote ?: null,
            ]);
        }

        return redirect()->back()->with('success', 'Cập nhật khách hàng thành công.');
    }

    private function processCustomerPhotos(Request $request, $existingPhotos = [])
    {
        $photos = is_array($existingPhotos) ? $existingPhotos : [];

        // Nếu form gửi danh sách ảnh cũ cần giữ lại
        if ($request->has('keep_photos')) {
            $keep = (array) $request->keep_photos;
            $photos = array_values(array_intersect($photos, $keep));
        }

        $uploadDir = public_path('uploads/customers');
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        // 1. Ảnh base64 đã qua canvas đóng dấu watermark timestamp
        if ($request->filled('photo_data')) {
            $base64List = (array) $request->photo_data;
            foreach ($base64List as $b64) {
                if (empty($b64)) continue;
                if (preg_match('/^data:image\/(\w+);base64,/', $b64, $type)) {
                    $raw = substr($b64, strpos($b64, ',') + 1);
                    $decoded = base64_decode($raw);
                    if ($decoded !== false) {
                        $ext = strtolower($type[1]);
                        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) $ext = 'jpg';
                        $filename = 'kh_' . uniqid() . '_' . time() . '.' . $ext;
                        file_put_contents($uploadDir . '/' . $filename, $decoded);
                        $photos[] = 'uploads/customers/' . $filename;
                    }
                }
            }
        }

        // 2. File upload trực tiếp
        if ($request->hasFile('photos_files')) {
            foreach ((array)$request->file('photos_files') as $file) {
                if ($file && $file->isValid()) {
                    $ext = $file->getClientOriginalExtension() ?: 'jpg';
                    $filename = 'kh_' . uniqid() . '_' . time() . '.' . $ext;
                    $file->move($uploadDir, $filename);
                    $photos[] = 'uploads/customers/' . $filename;
                }
            }
        }

        return array_values(array_unique($photos));
    }

    public function destroy(Customer $customer)
    {
        abort_unless($customer->isAccessibleBy(auth()->user()), 403, 'Bạn không có quyền xóa khách hàng này.');

        $customer->delete();
        return redirect()->route('customers.index')->with('success', 'Xóa khách hàng thành công.');
    }

    public function toggleRetail(Request $request, Customer $customer)
    {
        abort_unless($customer->isAccessibleBy(auth()->user()), 403, 'Bạn không có quyền cập nhật khách hàng này.');
        $customer->is_retail = !$customer->is_retail;
        $customer->save();

        return response()->json([
            'success'   => true,
            'is_retail' => (bool)$customer->is_retail,
            'message'   => $customer->is_retail ? 'Đã đánh dấu khách hàng là Khách lẻ (Thu theo đơn)' : 'Đã chuyển khách hàng sang Khách đại lý'
        ]);
    }

    public function toggleSpecial(Request $request, Customer $customer)
    {
        abort_unless($customer->isAccessibleBy(auth()->user()), 403, 'Bạn không có quyền cập nhật khách hàng này.');
        $customer->is_special = !$customer->is_special;
        $customer->save();

        return response()->json([
            'success'    => true,
            'is_special' => (bool) $customer->is_special,
            'message'    => $customer->is_special ? 'Đã đánh dấu khách hàng là Khách đặc biệt' : 'Đã bỏ đánh dấu Khách đặc biệt'
        ]);
    }

    public function checkCode(Request $request)
    {
        $code = trim($request->query('code', ''));
        if ($code === '') {
            return response()->json([
                'exists' => false,
                'message' => 'Mã trống'
            ]);
        }

        $exists = Customer::where('customer_code', $code)->exists();

        return response()->json([
            'exists'  => $exists,
            'code'    => $code,
            'message' => $exists ? 'Mã khách hàng "' . $code . '" đã tồn tại trong hệ thống!' : 'Mã hợp lệ'
        ]);
    }

    public function quickCreate(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'name'            => 'required|string|max:255',
            'customer_code'   => 'nullable|string|max:100|unique:customers,customer_code',
            'phone'           => 'nullable|string|max:20',
            'address'         => 'nullable|string',
            'market_group_id'    => 'nullable|exists:market_groups,id',
            'market_group_ids'   => 'nullable|array',
            'market_group_ids.*' => 'exists:market_groups,id',
            'debt'               => 'nullable|numeric',
            'policy'             => 'nullable|string',
        ], [
            'name.required'        => 'Vui lòng nhập tên khách hàng.',
            'customer_code.unique' => 'Mã khách hàng "' . $request->customer_code . '" đã tồn tại trong hệ thống. Vui lòng chọn mã khác!',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        if ($request->filled('customer_code')) {
            $customerCode = trim($request->customer_code);
        } else {
            $customerCode = $this->generateNextCustomerCode();
        }

        $targetGroupIds = $this->extractMarketGroupIdsFromRequest($request);

        $customer = Customer::create([
            'customer_code'   => $customerCode,
            'name'            => trim($request->name),
            'phone'           => $request->phone,
            'address'         => $request->address,
            'market_group_id' => $targetGroupIds[0] ?? null,
            'debt'            => $request->debt ?? 0,
            'policy'          => $request->policy,
        ]);

        $customer->syncMarketGroups($targetGroupIds, true);

        $user = auth()->user();
        if ($user) {
            if (!$user->hasRole('Admin')) {
                $customer->users()->sync([$user->id]);
            }
        }

        $customer->load(['marketGroup', 'marketGroups']);

        return response()->json([
            'success'           => true,
            'customer'          => $customer,
            'label'             => $customer->customer_code . ' - ' . $customer->name,
            'market_group_name' => $customer->effective_market_groups->isNotEmpty()
                ? $customer->effective_market_groups->pluck('name')->implode(', ')
                : 'Chưa phân nhóm',
        ]);
    }

    private function extractMarketGroupIdsFromRequest(Request $request): array
    {
        $ids = [];
        if ($request->has('market_group_ids')) {
            $ids = (array) $request->input('market_group_ids', []);
        } elseif ($request->filled('market_group_id')) {
            $ids = [$request->input('market_group_id')];
        }

        return array_values(array_unique(array_filter(array_map('intval', $ids))));
    }

    public function overview(Request $request, Customer $customer)
    {
        abort_unless($customer->isAccessibleForOrderBy(auth()->user()), 403, 'Bạn không có quyền xem thông tin khách hàng này.');
        $customer->load('marketGroup');

        $excludeOrderId = $request->query('exclude_order_id');
        $paymentDate = $request->query('payment_date');

        $query = \App\Models\Order::where('customer_id', $customer->id);
        
        if ($excludeOrderId) {
            $query->where('id', '!=', $excludeOrderId);
        }

        $orders = $query->with('orderPayments')
            ->orderBy('order_date', 'desc')
            ->get();

        $validOrders = $orders->filter(function($o) {
            return !in_array($o->status, ['draft', 'cancelled']) && $o->board_return_status !== 'returned';
        });

        $totalOrders = $validOrders->count();
        $totalAmount = $validOrders->sum(function($o) {
            return round($o->total_amount, -3);
        });

        // Tổng đã thu = tổng các đợt thanh toán thực tế của khách hàng (customer_payments)
        $totalPaid = $customer->customerPayments()->sum('amount');

        $statusLabels = [
            'draft'         => 'Nháp',
            'pending'       => 'Chờ xử lý',
            'transferred'   => 'Chuyển sản xuất',
            'in_production' => 'Đang sản xuất',
            'completed'     => 'Hoàn thành',
            'cancelled'     => 'Đã hủy',
        ];

        $statusCounts = $orders->groupBy('status')->map->count();

        $recentOrders = $orders->take(10)->map(function ($o) use ($statusLabels) {
            $paid = $o->orderPayments->sum('amount');
            return [
                'id'            => $o->id,
                'order_code'    => $o->order_code,
                'customer_name' => $o->customer_name,
                'order_date'    => $o->order_date,
                'status'        => $o->status,
                'status_label'  => $statusLabels[$o->status] ?? $o->status,
                'total_amount'  => round($o->total_amount, -3),
                'paid'          => $paid,
                'debt'          => (in_array($o->status, ['draft', 'cancelled']) || $o->board_return_status === 'returned') ? 0 : max(0, round($o->total_amount ?? 0, -3) - $paid),
                'payments_count'=> $o->orderPayments->count(),
            ];
        });

        // Query payments with date filter and pagination (5 per page, newest first)
        $paymentsQuery = $customer->customerPayments()->reorder()->with('creator', 'order');

        if ($paymentDate) {
            $paymentsQuery->whereDate('payment_date', $paymentDate);
        }

        $paymentsPaginator = $paymentsQuery->orderBy('payment_date', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(5, ['*'], 'payment_page');

        $payments = collect($paymentsPaginator->items())->map(function($pmt) {
            return [
                'id' => $pmt->id,
                'payment_date' => $pmt->payment_date ? $pmt->payment_date->format('Y-m-d') : null,
                'payment_date_formatted' => $pmt->payment_date ? $pmt->payment_date->format('d/m/Y') : '—',
                'amount' => $pmt->amount,
                'payment_method' => $pmt->payment_method,
                'payment_method_label' => \App\Models\CustomerPayment::methodLabel($pmt->payment_method),
                'note' => $pmt->note,
                'order_id' => $pmt->order_id,
                'order_code' => $pmt->order ? $pmt->order->order_code : null,
                'creator_name' => $pmt->creator ? $pmt->creator->name : 'Hệ thống',
            ];
        });

        // Get customer's orders for the select dropdown in the add payment form
        $customerOrders = $customer->orders()->whereNotIn('status', ['cancelled'])->orderBy('order_date', 'desc')->get()->map(function($o) {
            return [
                'id' => $o->id,
                'order_code' => $o->order_code,
                'total_amount' => round($o->total_amount, -3),
            ];
        });

        // Get recent daily debts for quick ledger view
        $recentDailyDebts = $customer->dailyDebts()
            ->orderBy('date', 'desc')
            ->take(5)
            ->get()
            ->map(function($d) {
                return [
                    'date' => $d->date ? $d->date->format('d/m/Y') : '—',
                    'opening_debt' => (float) $d->opening_debt,
                    'order_amount' => (float) $d->order_amount,
                    'paid_amount' => (float) $d->paid_amount,
                    'closing_debt' => (float) $d->closing_debt,
                    'orders_count' => (int) $d->orders_count,
                    'payments_count' => (int) $d->payments_count,
                ];
            });

        return response()->json([
            'customer'      => $customer,
            'total_orders'  => $totalOrders,
            'total_amount'  => $totalAmount,
            'total_paid'    => $totalPaid,
            'total_debt'    => $customer->total_debt,
            'debt_info_for_order' => $customer->getDebtInfoForOrder($excludeOrderId ? \App\Models\Order::find($excludeOrderId) : null),
            'unpaid_debt_summary' => $customer->getDebtSummaryExcluding($excludeOrderId),
            'status_counts' => $statusCounts,
            'recent_orders' => $recentOrders,
            'payments'      => $payments,
            'payments_pagination' => [
                'current_page' => $paymentsPaginator->currentPage(),
                'last_page' => $paymentsPaginator->lastPage(),
                'total' => $paymentsPaginator->total(),
                'per_page' => $paymentsPaginator->perPage(),
            ],
            'customer_orders' => $customerOrders,
            'recent_daily_debts' => $recentDailyDebts,
        ]);
    }

    public function getHistories(Customer $customer)
    {
        $user = auth()->user();
        abort_unless($customer->isAccessibleBy($user), 403, 'Bạn không có quyền truy cập khách hàng này.');

        $histories = $customer->histories()
            ->with('user')
            ->get()
            ->map(function ($h) {
                return [
                    'id'         => $h->id,
                    'action'     => $h->action,
                    'summary'    => $h->summary,
                    'changes'    => $h->changes,
                    'photos'     => $h->photos,
                    'latitude'   => $h->latitude,
                    'longitude'  => $h->longitude,
                    'note'       => $h->note,
                    'user_name'  => $h->user?->name ?? 'Hệ thống',
                    'created_at' => $h->created_at->format('H:i d/m/Y'),
                    'diff'       => $h->created_at->diffForHumans(),
                ];
            });

        return response()->json([
            'customer' => [
                'id'            => $customer->id,
                'customer_code' => $customer->customer_code,
                'name'          => $customer->name,
                'phone'         => $customer->phone,
                'status'        => $customer->status,
            ],
            'histories' => $histories,
        ]);
    }

    private function generateNextCustomerCode(): string
    {
        $lastCustomer = Customer::where('customer_code', 'LIKE', 'KH%')
            ->orderByRaw('CAST(SUBSTRING(customer_code, 3) AS UNSIGNED) DESC')
            ->first();

        $nextNumber = 1;
        if ($lastCustomer && preg_match('/^KH(\d+)$/i', $lastCustomer->customer_code, $matches)) {
            $nextNumber = intval($matches[1]) + 1;
        }

        $code = 'KH' . str_pad($nextNumber, 5, '0', STR_PAD_LEFT);
        while (Customer::where('customer_code', $code)->exists()) {
            $nextNumber++;
            $code = 'KH' . str_pad($nextNumber, 5, '0', STR_PAD_LEFT);
        }

        return $code;
    }

    /**
     * Import khách hàng + công nợ chốt đến ngày đối soát từ Excel/CSV.
     */
    public function import(Request $request)
    {
        $user = auth()->user();
        abort_unless($user && ($user->can('add customer') || $user->can('edit customer') || $user->hasRole('Admin')), 403);

        $request->validate([
            'file'                         => 'required|file|mimes:xlsx,xls,csv|max:25600',
            'snapshot_date'                => 'required|date',
            'init_new_customer_debt'       => 'nullable|boolean',
            'update_existing_info'         => 'nullable|boolean',
            'sync_existing_debt'           => 'nullable|boolean',
            'reset_missing_customers_debt' => 'nullable|boolean',
            'note'                         => 'nullable|string|max:255',
        ]);

        $canEditCustomer = $user->can('edit customer') || $user->hasRole('Admin');
        $syncExistingDebt = $request->boolean('sync_existing_debt', false) && $canEditCustomer;
        $resetMissingCustomersDebt = $request->boolean('reset_missing_customers_debt', false) && $syncExistingDebt;

        try {
            $stats = app(CustomerDebtImportService::class)->importFromFile(
                $request->file('file'),
                $request->input('snapshot_date'),
                [
                    'init_new_customer_debt'       => $request->boolean('init_new_customer_debt', true),
                    'update_existing_info'         => $request->boolean('update_existing_info', true),
                    'sync_existing_debt'           => $syncExistingDebt,
                    'reset_missing_customers_debt' => $resetMissingCustomersDebt,
                    'user_id'                      => $user->id,
                    'note'                         => $request->input('note'),
                ]
            );

            $dateLabel = \Carbon\Carbon::parse($stats['snapshot_date'])->format('d/m/Y');
            $totalStr = number_format($stats['total_snapshot_debt'], 0, ',', '.');
            $debtNote = $syncExistingDebt
                ? "đã cập nhật công nợ hiện tại cho {$stats['debt_synced']} KH"
                : 'giữ nguyên công nợ hiện tại';
            $msg = "Import công nợ chốt ngày {$dateLabel} thành công (Sheet: {$stats['sheet_title']})! "
                . "Tạo mới: {$stats['created']} KH | Đã có trên PM: {$stats['updated']} KH ({$debtNote}) | "
                . "Lưu đối soát: {$stats['snapshots_saved']} KH (Tổng chốt: {$totalStr}₫).";
            if ($stats['groups_created'] > 0) {
                $msg .= " Tự động tạo {$stats['groups_created']} nhóm thị trường mới.";
            }
            if (($stats['extra_debt_synced'] ?? 0) > 0) {
                $msg .= " Đã đưa công nợ tại {$dateLabel} về 0₫ cho {$stats['extra_debt_synced']} KH ngoài file Excel.";
            }

            $redirect = redirect()
                ->route('customers.index', [
                    'snapshot_date' => $stats['snapshot_date'],
                    'date_preset'   => 'custom',
                    'end_date'      => $stats['snapshot_date'],
                ])
                ->with('success', $msg);

            if (($stats['extra_customers_count'] ?? 0) > 0 && !$resetMissingCustomersDebt) {
                $extraTotalStr = number_format((float) $stats['extra_debt_at_snapshot'], 0, ',', '.');
                $sampleNames = collect($stats['extra_customers'] ?? [])
                    ->sortByDesc(fn ($e) => abs((float) $e['pm_debt_at_snapshot']))
                    ->take(5)
                    ->map(fn ($e) => ($e['customer_code'] ?: '#' . $e['id']) . ' - ' . $e['name'] . ' (' . number_format((float) $e['pm_debt_at_snapshot'], 0, ',', '.') . '₫)')
                    ->implode('; ');
                $warnMsg = "Lưu ý lệch tổng công nợ: Hiện còn {$stats['extra_customers_count']} khách hàng trên phần mềm KHÔNG có trong file Excel (hoặc bị trùng mã KH) có tổng nợ tại ngày {$dateLabel} là {$extraTotalStr}₫. "
                    . "Ví dụ: {$sampleNames}. Nếu muốn lọc xem các khách ngoài file này, chọn bộ lọc 'Chưa có trong file đối soát' hoặc bật tùy chọn 'Đưa công nợ KH ngoài file về 0₫' khi import.";
                $redirect->with('warning', $warnMsg);
            }

            return $redirect;
        } catch (\Throwable $e) {
            return redirect()
                ->route('customers.index')
                ->with('error', 'Lỗi import file Excel: ' . $e->getMessage());
        }
    }

    /**
     * Áp dụng công nợ chốt tại ngày $snapshot_date làm công nợ hiện tại cho các khách hàng
     * chưa phát sinh thêm đơn hàng hoặc thanh toán nào sau ngày chốt đó.
     */
    public function applySnapshotDebt(Request $request)
    {
        $user = auth()->user();
        abort_unless($user && ($user->can('edit customer') || $user->hasRole('Admin')), 403);

        $validated = $request->validate([
            'snapshot_date' => 'required|date',
        ]);

        $stats = app(CustomerDebtImportService::class)->applySnapshotDebtToInactiveCustomers(
            $validated['snapshot_date']
        );

        $dateLabel = \Carbon\Carbon::parse($stats['snapshot_date'])->format('d/m/Y');

        if ($stats['snapshots_found'] === 0) {
            return redirect()
                ->route('customers.index', ['snapshot_date' => $stats['snapshot_date']])
                ->with('error', "Không tìm thấy dữ liệu công nợ chốt nào cho ngày {$dateLabel}.");
        }

        $msg = "Đã đồng bộ công nợ chốt ngày {$dateLabel}: Cập nhật {$stats['updated']} KH chưa phát sinh đơn/thanh toán sau chốt "
            . "(Đã khớp sẵn: {$stats['already_matched']} KH | Bỏ qua do có phát sinh sau chốt: {$stats['skipped_has_activity']} KH).";

        return redirect()
            ->route('customers.index', ['snapshot_date' => $stats['snapshot_date']])
            ->with('success', $msg);
    }

    /**
     * Tải file Excel mẫu chuẩn cho import khách hàng & công nợ chốt ngày.
     */
    public function downloadImportTemplate()
    {
        $user = auth()->user();
        abort_unless($user && ($user->can('view customer') || $user->can('add customer') || $user->hasRole('Admin')), 403);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('CONG_NO_CHOT');

        $sheet->setCellValue('B1', 'MẪU IMPORT KHÁCH HÀNG & CÔNG NỢ CHỐT NGÀY ĐỐI SOÁT');
        $sheet->getStyle('B1')->getFont()->setBold(true)->setSize(12);

        $headers = ['MÃ KH', 'TÊN KH', 'NHÓM KH', 'CÔNG NỢ', 'ĐỊNH MỨC CN'];
        foreach ($headers as $idx => $h) {
            $col = ['A', 'B', 'C', 'D', 'E'][$idx];
            $sheet->setCellValue($col . '2', $h);
            $sheet->getStyle($col . '2')->getFont()->setBold(true);
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $samples = [
            ['KH0590', 'CÔNG TY CỔ PHẦN THỰC PHẨM SẠCH BÌNH AN', 'NHOM CT', 257854876, 0],
            ['KH0001', 'XƯỞNG NỘI THẤT MẪU', 'NHOM A', 45000000, 100000000],
            ['JOIN HOME', 'JOIN HOME', 'NHOM CT', -100000000, 0],
        ];
        foreach ($samples as $idx => $rowData) {
            $r = 3 + $idx;
            $sheet->setCellValueExplicit('A' . $r, $rowData[0], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('B' . $r, $rowData[1], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('C' . $r, $rowData[2], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('D' . $r, $rowData[3]);
            $sheet->setCellValue('E' . $r, $rowData[4]);
            $sheet->getStyle("D{$r}:E{$r}")->getNumberFormat()->setFormatCode('#,##0');
        }

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, 'Mau_Import_Khach_Hang_Cong_No_Chot.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Phân tích tham số lọc số ngày/tuần/tháng chưa phát sinh đơn hàng.
     */
    private function resolveNoOrderFilter(Request $request): array
    {
        $allowedPeriods = ['1w', '2w', '3w', '1m', '2m', '3m', '6m', '1y', 'never', 'custom'];
        $period = trim((string) $request->input('filter_no_order_period', ''));
        if (!in_array($period, $allowedPeriods, true)) {
            $period = '';
        }

        $value = max(0, (int) $request->input('filter_no_order_value', 0));
        $unit = trim((string) $request->input('filter_no_order_unit', 'weeks'));
        if (!in_array($unit, ['days', 'weeks', 'months', 'years'], true)) {
            $unit = 'weeks';
        }

        $mode = 'all';
        $cutoffDate = null;
        $label = '';

        if ($period === 'never') {
            $mode = 'never';
            $label = 'Chưa từng có đơn';
        } elseif ($period !== '') {
            $presetMap = [
                '1w' => [1, 'weeks', 'Từ 1 tuần trở lên'],
                '2w' => [2, 'weeks', 'Từ 2 tuần trở lên'],
                '3w' => [3, 'weeks', 'Từ 3 tuần trở lên'],
                '1m' => [1, 'months', 'Từ 1 tháng trở lên'],
                '2m' => [2, 'months', 'Từ 2 tháng trở lên'],
                '3m' => [3, 'months', 'Từ 3 tháng trở lên'],
                '6m' => [6, 'months', 'Từ 6 tháng trở lên'],
                '1y' => [1, 'years', 'Từ 1 năm trở lên'],
            ];

            if (isset($presetMap[$period])) {
                [$val, $u, $lbl] = $presetMap[$period];
                $mode = 'cutoff';
                $cutoffDate = $this->computeNoOrderCutoffDate($val, $u);
                $label = $lbl;
            } elseif ($period === 'custom' && $value > 0) {
                $mode = 'cutoff';
                $cutoffDate = $this->computeNoOrderCutoffDate($value, $unit);
                $unitLabels = [
                    'days' => 'ngày',
                    'weeks' => 'tuần',
                    'months' => 'tháng',
                    'years' => 'năm',
                ];
                $label = 'Từ ' . $value . ' ' . ($unitLabels[$unit] ?? 'tuần') . ' trở lên';
            }
        }

        return [
            'period'      => $period,
            'value'       => $value,
            'unit'        => $unit,
            'mode'        => $mode,
            'cutoff_date' => $cutoffDate,
            'label'       => $label,
        ];
    }

    private function computeNoOrderCutoffDate(int $value, string $unit): string
    {
        $now = now()->startOfDay();
        return match ($unit) {
            'days'   => $now->subDays($value)->toDateString(),
            'weeks'  => $now->subWeeks($value)->toDateString(),
            'months' => $now->subMonthsNoOverflow($value)->toDateString(),
            'years'  => $now->subYearsNoOverflow($value)->toDateString(),
            default  => $now->subWeeks($value)->toDateString(),
        };
    }

    /**
     * Áp dụng lọc thời gian chưa phát sinh đơn vào query Customer (dùng chung cho index và exportExcel).
     */
    private function applyNoOrderFilter($query, Request $request): array
    {
        $resolved = $this->resolveNoOrderFilter($request);

        if ($resolved['mode'] === 'never') {
            $query->whereDoesntHave('orders', function ($q) {
                $q->whereNotIn('status', ['draft', 'cancelled']);
            });
        } elseif ($resolved['mode'] === 'cutoff' && !empty($resolved['cutoff_date'])) {
            $cutoffDate = $resolved['cutoff_date'];
            $query->whereHas('orders', function ($q) {
                $q->whereNotIn('status', ['draft', 'cancelled']);
            })->whereDoesntHave('orders', function ($q) use ($cutoffDate) {
                $q->whereNotIn('status', ['draft', 'cancelled'])
                  ->whereRaw('DATE(COALESCE(order_date, created_at)) > ?', [$cutoffDate]);
            });
        }

        return $resolved;
    }

    private function resolveCustomerSort(Request $request): string
    {
        $sort = trim((string) $request->input('sort', ''));
        return in_array($sort, ['no_order_desc', 'no_order_asc'], true) ? $sort : '';
    }

    private function applyCustomerSort($query, string $sortBy): void
    {
        if ($sortBy === 'no_order_desc') {
            $query->orderByRaw('last_order_date IS NULL ASC, last_order_date ASC, customers.id ASC');
        } elseif ($sortBy === 'no_order_asc') {
            $query->orderByRaw('last_order_date IS NULL ASC, last_order_date DESC, customers.id ASC');
        } else {
            $query->orderBy('customers.id');
        }
    }

    /**
     * Gắn số ngày chưa phát sinh đơn & ngày đơn gần nhất cho danh sách khách hàng.
     */
    private function attachLastOrderStats(iterable $customers): void
    {
        $today = now()->startOfDay();
        foreach ($customers as $c) {
            if (!empty($c->last_order_date)) {
                $lastDate = \Carbon\Carbon::parse($c->last_order_date)->startOfDay();
                $c->last_order_date_formatted = $lastDate->format('d/m/Y');
                $c->days_since_last_order = max(0, (int) $lastDate->diffInDays($today, false));
            } else {
                $c->last_order_date_formatted = null;
                $c->days_since_last_order = null;
            }
        }
    }

    /**
     * AJAX endpoint: trả về toàn bộ danh sách giá trị duy nhất cho bộ lọc Excel theo cột trên /customers.
     */
    public function excelValues(Request $request)
    {
        $col = trim((string) $request->input('col', ''));
        $q = trim((string) $request->input('q', ''));
        $includeValues = array_values(array_map('strval', (array) $request->input('include_values', [])));

        $dateFilter = $this->getDateFilterParams($request);
        $startDate = $dateFilter['start_date'];
        $endDate = $dateFilter['end_date'];
        $dateMode = $dateFilter['preset'];

        $user = auth()->user();
        $customersQuery = Customer::query();
        if ($user && !$user->canViewAllMarketGroups()) {
            $userMarketGroupIds = $user->marketGroups()->pluck('market_groups.id');
            $customersQuery->whereInMarketGroups($userMarketGroupIds);
        }
        if ($request->filled('filter_market_group_id')) {
            $customersQuery->whereInMarketGroups([$request->filter_market_group_id]);
        }
        if ($request->filled('filter_customer_id')) {
            $customersQuery->where('id', $request->filter_customer_id);
        }
        $debtLevel = $request->input('filter_debt_level');
        if ($debtLevel && !$endDate) {
            match ($debtLevel) {
                '0-10'    => $customersQuery->whereBetween('debt', [0, 10000000]),
                '10-30'   => $customersQuery->whereBetween('debt', [10000000, 30000000]),
                '30-50'   => $customersQuery->whereBetween('debt', [30000000, 50000000]),
                '50-100'  => $customersQuery->whereBetween('debt', [50000000, 100000000]),
                '100-150' => $customersQuery->whereBetween('debt', [100000000, 150000000]),
                '150+'    => $customersQuery->where('debt', '>', 150000000),
                default   => null,
            };
        }
        if ($request->filled('filter_is_retail')) {
            if ($request->filter_is_retail === '1' || $request->filter_is_retail === 'retail') {
                $customersQuery->where('is_retail', true);
            } elseif ($request->filter_is_retail === '0' || $request->filter_is_retail === 'agency') {
                $customersQuery->where('is_retail', false);
            }
        }
        $search = $request->input('search', '');
        $customersQuery->when($search, function ($qSub) use ($search) {
                $qSub->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%$search%")
                        ->orWhere('customer_code', 'like', "%$search%")
                        ->orWhere('phone', 'like', "%$search%");
                });
            })
            ->when($request->filled('filter_customer_code'), fn ($qs) => $qs->where('customer_code', 'like', "%{$request->filter_customer_code}%"))
            ->when($request->filled('filter_name'), fn ($qs) => $qs->where('name', 'like', "%{$request->filter_name}%"))
            ->when($request->filled('filter_phone'), fn ($qs) => $qs->where('phone', 'like', "%{$request->filter_phone}%"));

        $this->applyNoOrderFilter($customersQuery, $request);

        $discountMonth = now()->format('Y-m');
        if ($request->filled('discount_month')) {
            $discountMonth = $request->input('discount_month');
        } elseif ($dateMode === 'last_month') {
            $discountMonth = now()->subMonth()->format('Y-m');
        } elseif ($dateMode === 'this_month') {
            $discountMonth = now()->format('Y-m');
        } elseif ($startDate && $endDate) {
            try {
                $sYm = \Carbon\Carbon::parse($startDate)->format('Y-m');
                $eYm = \Carbon\Carbon::parse($endDate)->format('Y-m');
                if ($sYm === $eYm) $discountMonth = $sYm;
            } catch (\Throwable $e) {}
        }
        $discountDate = \Carbon\Carbon::parse($discountMonth . '-01');
        $discountMonthStart = $discountDate->copy()->startOfMonth()->toDateTimeString();
        $discountMonthEnd   = $discountDate->copy()->endOfMonth()->toDateTimeString();

        $policyScopeQuery = Customer::query()->whereNotNull('monthly_discount_policy');
        if ($user && !$user->canViewAllMarketGroups()) {
            $policyScopeQuery->whereInMarketGroups($user->marketGroups()->pluck('market_groups.id'));
        }
        $policyCustomers = $policyScopeQuery->get();
        $policyCustomerIds = $policyCustomers->pluck('id')->all();
        $policyAcrylicOrdersByCustomer = \App\Models\Order::getLicOrdersByCustomer(
            $policyCustomerIds,
            $discountMonthStart,
            $discountMonthEnd
        );

        $debtAsOfByCustomer = [];
        if ($endDate) {
            $matchingCustomerDebts = (clone $customersQuery)->pluck('debt', 'id')->all();
            if (!empty($matchingCustomerDebts)) {
                $reconcileAtEnd = app(CustomerDebtImportService::class)->getReconciliationMap(
                    array_keys($matchingCustomerDebts),
                    $matchingCustomerDebts,
                    $endDate
                );
                foreach ($reconcileAtEnd as $cid => $rec) {
                    $debtAsOfByCustomer[$cid] = (float) ($rec['pm_debt_at_snapshot'] ?? 0);
                }
                if ($debtLevel) {
                    $filteredIdsByDebt = [];
                    foreach ($debtAsOfByCustomer as $cid => $val) {
                        $pass = match ($debtLevel) {
                            '0-10'    => $val >= 0 && $val <= 10000000,
                            '10-30'   => $val >= 10000000 && $val <= 30000000,
                            '30-50'   => $val >= 30000000 && $val <= 50000000,
                            '50-100'  => $val >= 50000000 && $val <= 100000000,
                            '100-150' => $val >= 100000000 && $val <= 150000000,
                            '150+'    => $val > 150000000,
                            default   => true,
                        };
                        if ($pass) $filteredIdsByDebt[] = $cid;
                    }
                    $customersQuery->whereIn('id', empty($filteredIdsByDebt) ? [-1] : $filteredIdsByDebt);
                }
            }
        }

        $ctx = [
            'start_date'                    => $startDate,
            'end_date'                      => $endDate,
            'discount_month'                => $discountMonth,
            'discount_month_start'          => $discountMonthStart,
            'discount_month_end'            => $discountMonthEnd,
            'debt_as_of_by_customer'        => $debtAsOfByCustomer,
            'policy_customers_by_id'        => $policyCustomers->keyBy('id'),
            'policy_acrylic_orders_by_cust' => $policyAcrylicOrdersByCustomer,
        ];
        $this->applyCustomerExcelFilters($customersQuery, $request, $ctx, $col);

        $items = [];
        $addrSql = "TRIM(BOTH ', ' FROM CONCAT_WS(', ', NULLIF(TRIM(address), ''), NULLIF(TRIM(ward), ''), NULLIF(TRIM(province), '')))";

        switch ($col) {
            case 'customer_code':
                $rows = (clone $customersQuery)->selectRaw("DISTINCT COALESCE(NULLIF(TRIM(customer_code), ''), '__EMPTY__') as val")->orderByRaw("val = '__EMPTY__', val ASC")->get();
                foreach ($rows as $r) {
                    $tok = (string) $r->val;
                    $items[] = ['value' => $tok, 'label' => $tok === ExcelFilterHelper::EMPTY_TOKEN ? '(Trống)' : $tok];
                }
                break;

            case 'name':
                $rows = (clone $customersQuery)->selectRaw("DISTINCT COALESCE(NULLIF(TRIM(name), ''), '__EMPTY__') as val")->orderBy('val', 'asc')->get();
                foreach ($rows as $r) {
                    $tok = (string) $r->val;
                    $items[] = ['value' => $tok, 'label' => $tok === ExcelFilterHelper::EMPTY_TOKEN ? '(Trống)' : $tok];
                }
                break;

            case 'phone':
                $rows = (clone $customersQuery)->selectRaw("DISTINCT COALESCE(NULLIF(TRIM(phone), ''), '__EMPTY__') as val")->orderByRaw("val = '__EMPTY__', val ASC")->get();
                foreach ($rows as $r) {
                    $tok = (string) $r->val;
                    $items[] = ['value' => $tok, 'label' => $tok === ExcelFilterHelper::EMPTY_TOKEN ? '(Trống)' : $tok];
                }
                break;

            case 'address':
                $rows = (clone $customersQuery)->selectRaw("DISTINCT COALESCE(NULLIF({$addrSql}, ''), '__EMPTY__') as val")->orderByRaw("val = '__EMPTY__', val ASC")->get();
                foreach ($rows as $r) {
                    $tok = (string) $r->val;
                    $items[] = ['value' => $tok, 'label' => $tok === ExcelFilterHelper::EMPTY_TOKEN ? '(Trống)' : $tok];
                }
                break;

            case 'policy':
                $rows = (clone $customersQuery)->selectRaw("DISTINCT COALESCE(NULLIF(TRIM(policy), ''), '__EMPTY__') as val")->orderByRaw("val = '__EMPTY__', val ASC")->get();
                foreach ($rows as $r) {
                    $tok = (string) $r->val;
                    $items[] = ['value' => $tok, 'label' => $tok === ExcelFilterHelper::EMPTY_TOKEN ? '(Trống)' : $tok];
                }
                break;

            case 'is_retail':
                $has1 = (clone $customersQuery)->where('is_retail', true)->exists();
                $has0 = (clone $customersQuery)->where(fn ($sq) => $sq->where('is_retail', false)->orWhereNull('is_retail'))->exists();
                if ($has1) $items[] = ['value' => '1', 'label' => 'Khách lẻ'];
                if ($has0) $items[] = ['value' => '0', 'label' => 'Đại lý'];
                break;

            case 'is_special':
                $has1 = (clone $customersQuery)->where('is_special', true)->exists();
                $has0 = (clone $customersQuery)->where(fn ($sq) => $sq->where('is_special', false)->orWhereNull('is_special'))->exists();
                if ($has1) $items[] = ['value' => '1', 'label' => 'Đặc biệt'];
                if ($has0) $items[] = ['value' => '0', 'label' => 'Thường'];
                break;

            case 'market_groups':
                $custList = (clone $customersQuery)->with(['marketGroup', 'marketGroups'])->get(['id', 'market_group_id']);
                $groupMap = [];
                $hasUnassigned = false;
                foreach ($custList as $c) {
                    $groups = $c->effective_market_groups;
                    if ($groups->isEmpty()) {
                        $hasUnassigned = true;
                    } else {
                        foreach ($groups as $mg) {
                            $groupMap[(string) $mg->id] = $mg->name;
                        }
                    }
                }
                asort($groupMap);
                if ($hasUnassigned) $items[] = ['value' => '__EMPTY__', 'label' => 'Chưa phân nhóm'];
                foreach ($groupMap as $gid => $gname) {
                    $items[] = ['value' => (string) $gid, 'label' => $gname];
                }
                break;

            case 'total_revenue':
                $custIds = (clone $customersQuery)->pluck('id')->all();
                $revMap = $this->computeCustomerRevenueMap($custIds, $startDate, $endDate);
                $distinct = [];
                foreach ($custIds as $cid) {
                    $val = round((float) ($revMap[$cid]['revenue'] ?? 0.0), 0);
                    $tok = (string) (int) $val;
                    $distinct[$tok] = ['num' => $val, 'label' => number_format($val, 0, ',', '.') . ' đ'];
                }
                uasort($distinct, fn ($a, $b) => $a['num'] <=> $b['num']);
                foreach ($distinct as $tok => $info) {
                    $items[] = ['value' => (string) $tok, 'label' => $info['label']];
                }
                break;

            case 'acrylic_revenue':
            case 'monthly_discount':
                $custIds = (clone $customersQuery)->pluck('id')->all();
                $metricMap = $this->computeCustomerDiscountMetricMap($custIds, $ctx);
                $distinct = [];
                foreach ($custIds as $cid) {
                    $val = round((float) ($metricMap[$cid][$col] ?? 0.0), 0);
                    $tok = (string) (int) $val;
                    $distinct[$tok] = ['num' => $val, 'label' => number_format($val, 0, ',', '.') . ' đ'];
                }
                uasort($distinct, fn ($a, $b) => $a['num'] <=> $b['num']);
                foreach ($distinct as $tok => $info) {
                    $items[] = ['value' => (string) $tok, 'label' => $info['label']];
                }
                break;

            case 'paid_amount':
                $custIds = (clone $customersQuery)->pluck('id')->all();
                $paidMap = $this->computeCustomerPaidMap($custIds, $startDate, $endDate);
                $distinct = [];
                foreach ($custIds as $cid) {
                    $val = round((float) ($paidMap[$cid] ?? 0.0), 0);
                    $tok = (string) (int) $val;
                    $distinct[$tok] = ['num' => $val, 'label' => number_format($val, 0, ',', '.') . ' đ'];
                }
                uasort($distinct, fn ($a, $b) => $a['num'] <=> $b['num']);
                foreach ($distinct as $tok => $info) {
                    $items[] = ['value' => (string) $tok, 'label' => $info['label']];
                }
                break;

            case 'debt':
                $custDebts = (clone $customersQuery)->pluck('debt', 'id')->all();
                $distinct = [];
                foreach ($custDebts as $cid => $rawDebt) {
                    $val = round((float) ($endDate ? ($debtAsOfByCustomer[$cid] ?? $rawDebt) : $rawDebt), 0);
                    $tok = (string) (int) $val;
                    $distinct[$tok] = ['num' => $val, 'label' => number_format($val, 0, ',', '.') . ' đ'];
                }
                uasort($distinct, fn ($a, $b) => $a['num'] <=> $b['num']);
                foreach ($distinct as $tok => $info) {
                    $items[] = ['value' => (string) $tok, 'label' => $info['label']];
                }
                break;

            case 'no_order_days':
                $rows = (clone $customersQuery)->withLastOrderDate()->get();
                $today = now()->startOfDay();
                $distinct = [];
                foreach ($rows as $c) {
                    if (empty($c->last_order_date)) {
                        $distinct[ExcelFilterHelper::EMPTY_TOKEN] = ['num' => -1, 'label' => 'Chưa có đơn'];
                    } else {
                        $days = max(0, (int) \Carbon\Carbon::parse($c->last_order_date)->startOfDay()->diffInDays($today, false));
                        $tok = (string) $days;
                        $lbl = $days === 0 ? 'Hôm nay (0 ngày)' : "{$days} ngày";
                        $distinct[$tok] = ['num' => $days, 'label' => $lbl];
                    }
                }
                uasort($distinct, fn ($a, $b) => $a['num'] <=> $b['num']);
                foreach ($distinct as $tok => $info) {
                    $items[] = ['value' => (string) $tok, 'label' => $info['label']];
                }
                break;
        }

        return response()->json(ExcelFilterHelper::buildJsonPayload($items, $q, 250, $includeValues));
    }

    protected function buildValidRevenueOrdersQuery(array $customerIds, ?string $startDate, ?string $endDate)
    {
        $q = \App\Models\Order::whereIn('customer_id', $customerIds)
            ->whereNotNhapKho()
            ->whereNotIn('status', ['draft', 'cancelled'])
            ->where(function ($sq) {
                $sq->whereNull('board_return_status')
                   ->orWhere('board_return_status', '!=', 'returned');
            });
        if ($startDate) {
            $q->whereRaw('COALESCE(order_date, created_at) >= ?', [$startDate . ' 00:00:00']);
        }
        if ($endDate) {
            $q->whereRaw('COALESCE(order_date, created_at) <= ?', [$endDate . ' 23:59:59']);
        }
        return $q;
    }

    /**
     * Tính tổng doanh thu đơn hàng hợp lệ & số đơn của từng khách hàng theo khoảng ngày.
     */
    protected function computeCustomerRevenueMap(array $customerIds, ?string $startDate, ?string $endDate): array
    {
        if (empty($customerIds)) {
            return [];
        }

        $rows = $this->buildValidRevenueOrdersQuery($customerIds, $startDate, $endDate)
            ->groupBy('customer_id')
            ->selectRaw('customer_id, COUNT(*) as order_count, COALESCE(SUM(ROUND(COALESCE(total_amount, 0), -3)), 0) as total_rev')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row->customer_id] = [
                'revenue' => (float) ($row->total_rev ?? 0.0),
                'count'   => (int) ($row->order_count ?? 0),
            ];
        }
        return $map;
    }

    protected function computeCustomerPaidMap(array $customerIds, ?string $startDate, ?string $endDate): array
    {
        if (empty($customerIds)) return [];
        $q = DB::table('customer_payments')
            ->whereIn('customer_id', $customerIds);
        if ($startDate) $q->where('payment_date', '>=', $startDate);
        if ($endDate)   $q->where('payment_date', '<=', $endDate);
        return $q->groupBy('customer_id')
            ->selectRaw('customer_id, COALESCE(SUM(amount), 0) as total_paid')
            ->pluck('total_paid', 'customer_id')
            ->map(fn ($v) => (float) $v)
            ->all();
    }

    protected function computeCustomerDiscountMetricMap(array $customerIds, array $ctx): array
    {
        $map = [];
        if (empty($customerIds)) return $map;

        $policyCustomersById = $ctx['policy_customers_by_id'];
        $policyOrdersByCust  = $ctx['policy_acrylic_orders_by_cust'];
        $discountMonth       = $ctx['discount_month'];

        $missingIds = array_values(array_diff($customerIds, $policyCustomersById->keys()->all()));
        $extraOrdersByCust = \App\Models\Order::getLicOrdersByCustomer(
            $missingIds,
            $ctx['discount_month_start'],
            $ctx['discount_month_end']
        );

        $customers = Customer::whereIn('id', $customerIds)->get()->keyBy('id');
        foreach ($customerIds as $cid) {
            $cust = $policyCustomersById->get($cid) ?? $customers->get($cid);
            if (!$cust) continue;
            $orders = $policyOrdersByCust->has($cid)
                ? $policyOrdersByCust->get($cid)
                : $extraOrdersByCust->get($cid, collect());
            $calc = $cust->calculateMonthlyDiscount($discountMonth, $orders);
            $map[$cid] = [
                'acrylic_revenue'  => (float) ($calc['acrylic_revenue'] ?? 0.0),
                'monthly_discount' => ($calc['has_policy'] && $calc['is_policy_active']) ? (float) ($calc['discount_amount'] ?? 0.0) : 0.0,
            ];
        }

        return $map;
    }

    protected function applyCustomerExcelFilters($query, Request $request, array $ctx, ?string $excludeCol = null): void
    {
        $filters = ExcelFilterHelper::parseFilters($request, $excludeCol);
        if (empty($filters)) return;

        $addrSql = "TRIM(BOTH ', ' FROM CONCAT_WS(', ', NULLIF(TRIM(customers.address), ''), NULLIF(TRIM(customers.ward), ''), NULLIF(TRIM(customers.province), '')))";

        foreach ($filters as $col => $rule) {
            switch ($col) {
                case 'customer_code':
                    ExcelFilterHelper::applyStringSqlFilter($query, 'customers.customer_code', $rule);
                    break;
                case 'name':
                    ExcelFilterHelper::applyStringSqlFilter($query, 'customers.name', $rule);
                    break;
                case 'phone':
                    ExcelFilterHelper::applyStringSqlFilter($query, 'customers.phone', $rule);
                    break;
                case 'address':
                    ExcelFilterHelper::applyStringSqlFilter($query, $addrSql, $rule);
                    break;
                case 'policy':
                    ExcelFilterHelper::applyStringSqlFilter($query, 'customers.policy', $rule);
                    break;
                case 'is_retail':
                case 'is_special':
                    $dbCol = "customers.{$col}";
                    $labelYes = $col === 'is_retail' ? 'Khách lẻ' : 'Đặc biệt';
                    $labelNo  = $col === 'is_retail' ? 'Đại lý' : 'Thường';
                    if (!empty($rule['values'])) {
                        $vals = $rule['values'];
                        if (in_array(ExcelFilterHelper::NONE_TOKEN, $vals, true)) {
                            $query->whereRaw('1 = 0');
                        } else {
                            $want1 = in_array('1', $vals, true);
                            $want0 = in_array('0', $vals, true);
                            if ($want1 && !$want0) {
                                $query->where($dbCol, true);
                            } elseif ($want0 && !$want1) {
                                $query->where(fn ($q) => $q->where($dbCol, false)->orWhereNull($dbCol));
                            }
                        }
                    }
                    if (!empty($rule['op']) && $rule['val'] !== '') {
                        $lblSql = "CASE WHEN {$dbCol} = 1 THEN '{$labelYes}' ELSE '{$labelNo}' END";
                        ExcelFilterHelper::applyStringSqlOp($query, $lblSql, $rule['op'], $rule['val']);
                    }
                    break;
                case 'market_groups':
                    if (!empty($rule['values'])) {
                        $vals = $rule['values'];
                        if (in_array(ExcelFilterHelper::NONE_TOKEN, $vals, true)) {
                            $query->whereRaw('1 = 0');
                        } else {
                            $wantEmpty = in_array(ExcelFilterHelper::EMPTY_TOKEN, $vals, true);
                            $gIds = array_values(array_filter($vals, fn ($v) => is_numeric($v)));
                            $query->where(function ($sub) use ($wantEmpty, $gIds) {
                                if ($wantEmpty) {
                                    $sub->where(function ($uq) {
                                        $uq->whereNull('customers.market_group_id')
                                           ->whereDoesntHave('marketGroups');
                                    });
                                }
                                if (!empty($gIds)) {
                                    $sub->orWhere(function ($gq) use ($gIds) {
                                        $gq->whereIn('customers.market_group_id', $gIds)
                                           ->orWhereHas('marketGroups', fn ($mq) => $mq->whereIn('market_groups.id', $gIds));
                                    });
                                }
                            });
                        }
                    }
                    if (!empty($rule['op']) && $rule['val'] !== '') {
                        $txt = $rule['val'];
                        $query->where(function ($sub) use ($txt) {
                            $sub->whereHas('marketGroup', fn ($mq) => $mq->where('name', 'like', "%{$txt}%"))
                                ->orWhereHas('marketGroups', fn ($mq) => $mq->where('name', 'like', "%{$txt}%"));
                        });
                    }
                    break;
                case 'total_revenue':
                    $cIds = (clone $query)->pluck('customers.id')->all();
                    $revMap = $this->computeCustomerRevenueMap($cIds, $ctx['start_date'], $ctx['end_date']);
                    $matchedIds = [];
                    foreach ($cIds as $cid) {
                        $num = round((float) ($revMap[$cid]['revenue'] ?? 0.0), 0);
                        $lbl = number_format($num, 0, ',', '.') . ' đ';
                        if (ExcelFilterHelper::matchesRule((string) (int) $num, $lbl, $rule, true)) {
                            $matchedIds[] = $cid;
                        }
                    }
                    $query->whereIn('customers.id', empty($matchedIds) ? [-1] : $matchedIds);
                    break;
                case 'acrylic_revenue':
                case 'monthly_discount':
                    $cIds = (clone $query)->pluck('customers.id')->all();
                    $metricMap = $this->computeCustomerDiscountMetricMap($cIds, $ctx);
                    $matchedIds = [];
                    foreach ($cIds as $cid) {
                        $num = round((float) ($metricMap[$cid][$col] ?? 0.0), 0);
                        $lbl = number_format($num, 0, ',', '.') . ' đ';
                        if (ExcelFilterHelper::matchesRule((string) (int) $num, $lbl, $rule, true)) {
                            $matchedIds[] = $cid;
                        }
                    }
                    $query->whereIn('customers.id', empty($matchedIds) ? [-1] : $matchedIds);
                    break;
                case 'paid_amount':
                    $cIds = (clone $query)->pluck('customers.id')->all();
                    $paidMap = $this->computeCustomerPaidMap($cIds, $ctx['start_date'], $ctx['end_date']);
                    $matchedIds = [];
                    foreach ($cIds as $cid) {
                        $num = round((float) ($paidMap[$cid] ?? 0.0), 0);
                        $lbl = number_format($num, 0, ',', '.') . ' đ';
                        if (ExcelFilterHelper::matchesRule((string) (int) $num, $lbl, $rule, true)) {
                            $matchedIds[] = $cid;
                        }
                    }
                    $query->whereIn('customers.id', empty($matchedIds) ? [-1] : $matchedIds);
                    break;
                case 'debt':
                    if (!empty($ctx['end_date'])) {
                        $cDebts = (clone $query)->pluck('customers.debt', 'customers.id')->all();
                        $matchedIds = [];
                        foreach ($cDebts as $cid => $rawD) {
                            $num = round((float) ($ctx['debt_as_of_by_customer'][$cid] ?? $rawD), 0);
                            $lbl = number_format($num, 0, ',', '.') . ' đ';
                            if (ExcelFilterHelper::matchesRule((string) (int) $num, $lbl, $rule, true)) {
                                $matchedIds[] = $cid;
                            }
                        }
                        $query->whereIn('customers.id', empty($matchedIds) ? [-1] : $matchedIds);
                    } else {
                        ExcelFilterHelper::applyNumericSqlFilter($query, 'customers.debt', $rule);
                    }
                    break;
                case 'no_order_days':
                    $rows = (clone $query)->withLastOrderDate()->get();
                    $today = now()->startOfDay();
                    $matchedIds = [];
                    foreach ($rows as $c) {
                        if (empty($c->last_order_date)) {
                            $tok = '';
                            $lbl = 'Chưa có đơn';
                        } else {
                            $days = max(0, (int) \Carbon\Carbon::parse($c->last_order_date)->startOfDay()->diffInDays($today, false));
                            $tok = (string) $days;
                            $lbl = $days === 0 ? 'Hôm nay (0 ngày)' : "{$days} ngày";
                        }
                        if (ExcelFilterHelper::matchesRule($tok, $lbl, $rule, $tok !== '')) {
                            $matchedIds[] = $c->id;
                        }
                    }
                    $query->whereIn('customers.id', empty($matchedIds) ? [-1] : $matchedIds);
                    break;
            }
        }
    }

    protected function applyCustomerExcelSort($query, string $col, string $dir, array $ctx): void
    {
        $direction = strtoupper($dir) === 'DESC' ? 'DESC' : 'ASC';
        $addrSql = "TRIM(BOTH ', ' FROM CONCAT_WS(', ', NULLIF(TRIM(customers.address), ''), NULLIF(TRIM(customers.ward), ''), NULLIF(TRIM(customers.province), '')))";

        switch ($col) {
            case 'customer_code':
                $query->orderByRaw("COALESCE(customers.customer_code, '') {$direction}");
                break;
            case 'name':
                $query->orderByRaw("COALESCE(customers.name, '') {$direction}");
                break;
            case 'phone':
                $query->orderByRaw("COALESCE(customers.phone, '') {$direction}");
                break;
            case 'address':
                $query->orderByRaw("COALESCE({$addrSql}, '') {$direction}");
                break;
            case 'policy':
                $query->orderByRaw("COALESCE(customers.policy, '') {$direction}");
                break;
            case 'is_retail':
                $query->orderByRaw("COALESCE(customers.is_retail, 0) {$direction}");
                break;
            case 'is_special':
                $query->orderByRaw("COALESCE(customers.is_special, 0) {$direction}");
                break;
            case 'market_groups':
                $query->orderByRaw("COALESCE((SELECT mg.name FROM market_groups mg WHERE mg.id = customers.market_group_id LIMIT 1), '') {$direction}");
                break;
            case 'total_revenue':
                $cIds = (clone $query)->pluck('customers.id')->all();
                $revMap = $this->computeCustomerRevenueMap($cIds, $ctx['start_date'], $ctx['end_date']);
                usort($cIds, function ($a, $b) use ($revMap, $direction) {
                    $va = (float) ($revMap[$a]['revenue'] ?? 0.0);
                    $vb = (float) ($revMap[$b]['revenue'] ?? 0.0);
                    return $direction === 'DESC' ? ($vb <=> $va) : ($va <=> $vb);
                });
                if (!empty($cIds)) {
                    $query->orderByRaw('FIELD(customers.id, ' . implode(',', array_map('intval', $cIds)) . ')');
                }
                break;
            case 'acrylic_revenue':
            case 'monthly_discount':
                $cIds = (clone $query)->pluck('customers.id')->all();
                $metricMap = $this->computeCustomerDiscountMetricMap($cIds, $ctx);
                usort($cIds, function ($a, $b) use ($metricMap, $col, $direction) {
                    $va = (float) ($metricMap[$a][$col] ?? 0.0);
                    $vb = (float) ($metricMap[$b][$col] ?? 0.0);
                    return $direction === 'DESC' ? ($vb <=> $va) : ($va <=> $vb);
                });
                if (!empty($cIds)) {
                    $query->orderByRaw('FIELD(customers.id, ' . implode(',', array_map('intval', $cIds)) . ')');
                }
                break;
            case 'paid_amount':
                $cIds = (clone $query)->pluck('customers.id')->all();
                $paidMap = $this->computeCustomerPaidMap($cIds, $ctx['start_date'], $ctx['end_date']);
                usort($cIds, function ($a, $b) use ($paidMap, $direction) {
                    $va = (float) ($paidMap[$a] ?? 0.0);
                    $vb = (float) ($paidMap[$b] ?? 0.0);
                    return $direction === 'DESC' ? ($vb <=> $va) : ($va <=> $vb);
                });
                if (!empty($cIds)) {
                    $query->orderByRaw('FIELD(customers.id, ' . implode(',', array_map('intval', $cIds)) . ')');
                }
                break;
            case 'debt':
                if (!empty($ctx['end_date'])) {
                    $cDebts = (clone $query)->pluck('customers.debt', 'customers.id')->all();
                    $cIds = array_keys($cDebts);
                    usort($cIds, function ($a, $b) use ($cDebts, $ctx, $direction) {
                        $va = (float) ($ctx['debt_as_of_by_customer'][$a] ?? $cDebts[$a] ?? 0.0);
                        $vb = (float) ($ctx['debt_as_of_by_customer'][$b] ?? $cDebts[$b] ?? 0.0);
                        return $direction === 'DESC' ? ($vb <=> $va) : ($va <=> $vb);
                    });
                    if (!empty($cIds)) {
                        $query->orderByRaw('FIELD(customers.id, ' . implode(',', array_map('intval', $cIds)) . ')');
                    }
                } else {
                    $query->orderByRaw("COALESCE(customers.debt, 0) {$direction}");
                }
                break;
            case 'no_order_days':
                // Note: fewer days since last order = more recent last_order_date; NULL stays at bottom
                if ($direction === 'ASC') {
                    $query->orderByRaw('last_order_date IS NULL ASC, last_order_date DESC');
                } else {
                    $query->orderByRaw('last_order_date IS NULL ASC, last_order_date ASC');
                }
                break;
        }
        $query->orderBy('customers.id', 'asc');
    }
}

