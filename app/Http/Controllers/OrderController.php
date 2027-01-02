<?php

namespace App\Http\Controllers;

use App\Models\ElectronicInvoice;
use App\Models\Order;
use App\Services\AcrylicOrderService;
use App\Services\MinLateOrderService;
use App\Services\GlassOrderService;
use App\Services\OrderCompletionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use App\Services\ServiceOrderService;
use App\Support\ExcelFilterHelper;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class OrderController extends Controller
{
    private const ORDER_TYPES = ['acrylic', 'glass', 'min_late', 'min_late_bm', 'Flywood', 'lic'];

    protected $acrylicOrderService;
    protected $minLateOrderService;
    protected $glassOrderService;
    protected $serviceOrderService;
    protected ?array $orderInvoiceLookupCache = null;

    public function __construct(
        AcrylicOrderService $acrylicOrderService,
        MinLateOrderService $minLateOrderService,
        GlassOrderService $glassOrderService,
        ServiceOrderService $serviceOrderService
    ) {
        $this->acrylicOrderService = $acrylicOrderService;
        $this->minLateOrderService = $minLateOrderService;
        $this->glassOrderService = $glassOrderService;
        $this->serviceOrderService = $serviceOrderService;

        $this->middleware('permission:view order',   ['only' => ['index', 'show', 'exportExcel', 'printLabels', 'excelValues']]);
        $this->middleware('permission:add order',    ['only' => ['create', 'createByType', 'store']]);
        $this->middleware('permission:edit order',   ['only' => ['edit', 'update']]);
        $this->middleware(function ($request, $next) {
            $user = auth()->user();
            if (!$user || (!$user->can('edit order') && !$user->hasRole('Admin'))) {
                abort(403, 'Bạn không có quyền chuyển loại đơn hàng.');
            }
            return $next($request);
        }, ['only' => ['updateType']]);
        $this->middleware('permission:delete order', ['only' => ['destroy', 'bulkDestroy']]);
        $this->middleware(function ($request, $next) {
            $user = auth()->user();
            if (!$user) {
                abort(401);
            }
            if ($user->canApproveAccountantOrder() || $user->canApproveTechnicalOrder() || $user->can('approve order') || $user->can('edit order')) {
                return $next($request);
            }
            abort(403, 'Bạn không có quyền thực hiện thao tác duyệt này.');
        }, ['only' => ['updateStatus']]);
        $this->middleware('permission:view order|add order|edit order', ['only' => ['preview', 'previewLive']]);
        $this->middleware(function ($request, $next) {
            $user = auth()->user();
            if (!$user || !$user->hasRole('Admin')) {
                abort(403, 'Chỉ tài khoản Admin mới có quyền hoàn thành trọn vẹn đơn hàng.');
            }
            return $next($request);
        }, ['only' => ['forceComplete', 'bulkCompletePreview', 'bulkComplete']]);
    }

    public function index(Request $request)
    {
        $defaultPerPage = ($request->boolean('invoice_mode') || $request->filled('accounting_voucher_ids')) ? 100 : 10;
        $perPage = max(1, min(500, (int) $request->input('per_page', $defaultPerPage)));
        $search  = $request->input('search', '');

        $rawInvoiceVoucherIds = $request->input('accounting_voucher_ids', '');
        if (is_string($rawInvoiceVoucherIds)) {
            $rawInvoiceVoucherIds = preg_split('/[\s,]+/', trim($rawInvoiceVoucherIds), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }
        $invoiceVoucherIds = array_values(array_unique(array_filter(array_map('intval', (array) $rawInvoiceVoucherIds))));
        $invoiceMode = $request->boolean('invoice_mode') || !empty($invoiceVoucherIds);
        $invoiceVouchers = ($invoiceMode && !empty($invoiceVoucherIds))
            ? \App\Models\AccountingVoucher::with('customer:id,name,customer_code')->whereIn('id', $invoiceVoucherIds)->orderBy('accounting_date')->get()
            : collect();
        $voucherCustomerIds = $invoiceVouchers->pluck('customer_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();

        $user = auth()->user();
        $isViewingDrafts = $request->input('filter_status') === 'draft';
        $isViewingNhapKho = $request->input('filter_nhap_kho') == '1';

        $relations = [
            'customer.marketGroup',
            'customer.marketGroups',
            'creator:id,name',
            'supplies.items',
            'supplies.minLateItems',
            'supplies.glassItems',
            'accountantApprover',
            'technicalApprover',
            'rejecter',
            'receipts',
            'issues',
        ];

        $query = Order::with($relations);
        $this->applyOrderIndexFilters($query, $request, $isViewingNhapKho, $user);

        $dateFilterData = [];
        $this->applyDateFilter($query, $request, 'order_date', $dateFilterData);
        $this->applyOrderExcelFilters($query, $request, $isViewingNhapKho);
        $startDate = $dateFilterData['start_date'];
        $endDate = $dateFilterData['end_date'];
        $dateLabel = $dateFilterData['label'];
        $dateMode = $request->input('date_mode', $dateFilterData['preset']);
        $dateVal = $request->input('date_val', '');

        // Compute totals directly via lightweight SQL (avoids hydrating 1000+ Orders & triggering N+1 paymentDetails queries)
        $baseTotalsQuery = Order::query();
        $this->applyOrderIndexFilters($baseTotalsQuery, $request, $isViewingNhapKho, $user);
        $this->applyDateFilter($baseTotalsQuery, $request, 'order_date');
        $this->applyOrderExcelFilters($baseTotalsQuery, $request, $isViewingNhapKho);

        $totalOrdersCount = (int) (clone $baseTotalsQuery)->count();
        $totalAmountSum = $isViewingNhapKho ? 0.0 : (float) (clone $baseTotalsQuery)->sum('total_amount');

        $nonReworkOrderIds = (clone $baseTotalsQuery)
            ->where(function ($q) {
                $q->whereNull('relation_type')->orWhere('relation_type', '!=', 'rework');
            })
            ->pluck('id')
            ->all();

        $totalSheetsSum = 0.0;
        $totalAreaSum = 0.0;
        $totalMetersSum = 0.0;
        $totalPaidSum = 0.0;
        $totalDebtSum = $totalAmountSum;

        if (!empty($nonReworkOrderIds)) {
            foreach (array_chunk($nonReworkOrderIds, 1000) as $idChunk) {
                $acAgg = DB::table('acrylic_order_items as i')
                    ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                    ->whereIn('s.order_id', $idChunk)
                    ->where(function ($q) {
                        $q->whereNull('i.product_name')->orWhere('i.product_name', '!=', 'Công giả dày');
                    })
                    ->selectRaw("
                        COALESCE(SUM(i.quantity), 0) as sheets,
                        COALESCE(SUM(
                            CASE
                                WHEN COALESCE(i.wing_area, 0) > 0 THEN i.wing_area
                                WHEN COALESCE(i.molding_length, 0) <= 0 AND COALESCE(i.height, 0) > 0 AND COALESCE(i.width, 0) > 55
                                    THEN (i.height * i.width * GREATEST(1, COALESCE(i.quantity, 1))) / 1000000
                                ELSE 0
                            END
                        ), 0) as area
                    ")
                    ->first();
                $totalSheetsSum += (float) ($acAgg->sheets ?? 0);
                $totalAreaSum += (float) ($acAgg->area ?? 0);

                $glAgg = DB::table('glass_order_items as i')
                    ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                    ->whereIn('s.order_id', $idChunk)
                    ->selectRaw("
                        COALESCE(SUM(i.wing_quantity), 0) as sheets,
                        COALESCE(SUM(
                            CASE
                                WHEN COALESCE(i.area_m2, 0) > 0 THEN i.area_m2
                                WHEN COALESCE(i.height, 0) > 0 AND COALESCE(i.width, 0) > 0
                                    THEN (i.height * i.width * GREATEST(1, COALESCE(i.wing_quantity, 1))) / 1000000
                                ELSE 0
                            END
                        ), 0) as area
                    ")
                    ->first();
                $totalSheetsSum += (float) ($glAgg->sheets ?? 0);
                $totalAreaSum += (float) ($glAgg->area ?? 0);

                $mlRows = DB::table('min_late_order_items as i')
                    ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                    ->whereIn('s.order_id', $idChunk)
                    ->get(['i.quantity', 'i.size']);
                foreach ($mlRows as $mlr) {
                    $qty = (float) ($mlr->quantity ?? 0);
                    $totalSheetsSum += $qty;
                    $size = is_string($mlr->size ?? null) ? (json_decode($mlr->size, true) ?? []) : [];
                    $h = (float) ($size['height'] ?? $size['dai'] ?? 0);
                    $w = (float) ($size['width'] ?? $size['rong'] ?? 0);
                    if ($h > 0 && $w > 0) {
                        $totalAreaSum += ($h * $w * max(1, $qty)) / 1000000;
                    }
                }
            }
            $totalAreaSum = round($totalAreaSum, 2);
        }

        $excelSort = ExcelFilterHelper::parseSort($request);
        if ($excelSort) {
            $this->applyOrderExcelSort($query, $excelSort['col'], $excelSort['dir']);
        } else {
            if ($invoiceMode && !empty($voucherCustomerIds) && !$request->filled('filter_customer_id') && !$request->filled('filter_customer_ids')) {
                $placeholders = implode(',', array_fill(0, count($voucherCustomerIds), '?'));
                $query->orderByRaw("CASE WHEN orders.customer_id IN ({$placeholders}) THEN 0 ELSE 1 END ASC", $voucherCustomerIds);
            }

            $deadlineThreshold = (int) \Illuminate\Support\Facades\Cache::get('deadline_warning_days', 0);

            if ($deadlineThreshold > 0) {
                // Đưa các đơn bị cảnh báo lên đầu (true = 1, false = 0 -> xếp DESC để 1 lên trước)
                $query->orderByRaw("
                    CASE 
                        WHEN status NOT IN ('completed', 'cancelled', 'draft') 
                         AND deadline IS NOT NULL 
                         AND order_date <= NOW()
                         AND deadline <= DATE_ADD(NOW(), INTERVAL ? HOUR)
                        THEN 1
                        ELSE 0
                    END DESC
                ", [$deadlineThreshold * 24])
                // Trong nhóm các đơn cảnh báo, đơn nào hạn gần nhất (hoặc quá hạn nhiều nhất) sẽ lên trước
                ->orderByRaw("
                    CASE 
                        WHEN status NOT IN ('completed', 'cancelled', 'draft') 
                         AND deadline IS NOT NULL 
                         AND order_date <= NOW()
                         AND deadline <= DATE_ADD(NOW(), INTERVAL ? HOUR)
                        THEN deadline
                        ELSE NULL
                    END ASC
                ", [$deadlineThreshold * 24]);
            }

            $query->orderByRaw('COALESCE(order_date, created_at) DESC')
                ->orderBy('id', 'desc');
        }

        $orders = $query->paginate($perPage)
            ->withQueryString();

        if ($user && !$user->canViewAllMarketGroups()) {
            $userMarketGroupIds = $user->effectiveOrderMarketGroupIds();
            $customers = \App\Models\Customer::whereInMarketGroups($userMarketGroupIds)->orderBy('name')->get(['id', 'name', 'customer_code']);
            $marketGroups = \App\Models\MarketGroup::whereIn('id', $userMarketGroupIds)->orderBy('name')->get(['id', 'name', 'code']);
        } else {
            $customers = \App\Models\Customer::orderBy('name')->get(['id', 'name', 'customer_code']);
            $marketGroups = \App\Models\MarketGroup::orderBy('name')->get(['id', 'name', 'code']);
        }

        $draftOrdersCount = Order::where('status', 'draft')
            ->whereNotNhapKho()
            ->when($user && !$user->canViewAllMarketGroups(), function ($q) use ($user) {
                $userMarketGroupIds = $user->effectiveOrderMarketGroupIds();
                $q->whereHas('customer', function ($cq) use ($userMarketGroupIds) {
                    $cq->whereInMarketGroups($userMarketGroupIds);
                });
            })
            ->count();

        $nhapKhoOrdersCount = Order::whereNhapKho()
            ->when($user && !$user->canViewAllMarketGroups(), function ($q) use ($user) {
                $userMarketGroupIds = $user->effectiveOrderMarketGroupIds();
                $q->whereHas('customer', function ($cq) use ($userMarketGroupIds) {
                    $cq->whereInMarketGroups($userMarketGroupIds);
                });
            })
            ->count();

        $filterWarehouseStatus = $request->input('filter_warehouse_status', 'all');
        $orderInvoiceMap = $this->buildOrderInvoiceLookup()['by_order_id'];

        return view('orders.index', compact(
            'orders', 
            'perPage', 
            'search',
            'totalOrdersCount',
            'totalAmountSum',
            'totalSheetsSum',
            'totalMetersSum',
            'totalAreaSum',
            'totalPaidSum',
            'totalDebtSum',
            'customers',
            'marketGroups',
            'draftOrdersCount',
            'nhapKhoOrdersCount',
            'isViewingNhapKho',
            'dateMode',
            'dateVal',
            'dateLabel',
            'startDate',
            'endDate',
            'filterWarehouseStatus',
            'invoiceMode',
            'invoiceVoucherIds',
            'invoiceVouchers',
            'orderInvoiceMap'
        ));
    }

    /**
     * Áp dụng đồng bộ toàn bộ bộ lọc danh sách & xuất Excel đơn hàng.
     */
    protected function applyOrderIndexFilters($query, Request $request, bool $isViewingNhapKho, $user): void
    {
        $search = trim((string) $request->input('search', ''));
        $isViewingDrafts = $request->input('filter_status') === 'draft';

        $query->when($user && !$user->canViewAllMarketGroups(), function ($q) use ($user) {
                $userMarketGroupIds = $user->effectiveOrderMarketGroupIds();
                $q->whereHas('customer', function ($cq) use ($userMarketGroupIds) {
                    $cq->whereInMarketGroups($userMarketGroupIds);
                });
            })
            ->when($isViewingNhapKho, function ($q) {
                $q->whereNhapKho();
            }, function ($q) use ($isViewingDrafts) {
                $q->whereNotNhapKho();
                if (!$isViewingDrafts) {
                    $q->where('status', '!=', 'draft');
                }
            })
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('order_code', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhereHas('customer', function ($cq) use ($search) {
                            $cq->where('name', 'like', "%{$search}%")
                               ->orWhere('customer_code', 'like', "%{$search}%");
                        });
                });
            })
            ->when($request->filled('filter_customer_id'), function ($q) use ($request) {
                $q->where('customer_id', $request->filter_customer_id);
            })
            ->when(!$request->filled('filter_customer_id') && $request->filled('filter_customer_ids'), function ($q) use ($request) {
                $rawIds = $request->input('filter_customer_ids', '');
                if (is_string($rawIds)) {
                    $rawIds = preg_split('/[\s,]+/', trim($rawIds), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                }
                $ids = array_values(array_unique(array_filter(array_map('intval', (array) $rawIds))));
                if (!empty($ids)) {
                    $q->whereIn('customer_id', $ids);
                }
            })
            ->when($request->filled('filter_market_group_id'), function ($q) use ($request) {
                $q->whereHas('customer', function ($cq) use ($request) {
                    $cq->whereInMarketGroups([$request->filter_market_group_id]);
                });
            })
            ->when($request->filled('filter_status'), function ($q) use ($request) {
                if ($request->filter_status === 'edit_requested') {
                    $q->whereNotNull('edit_reason')->where('edit_reason', '!=', '');
                } else {
                    $q->where('status', $request->filter_status);
                }
            })
            ->when($request->filled('filter_type'), function ($q) use ($request) {
                if ($request->filter_type === 'rework') {
                    $q->where('relation_type', 'rework');
                } else {
                    $q->where('type', $request->filter_type);
                }
            })
            ->when($request->filled('filter_relation_type'), function ($q) use ($request) {
                $rel = $request->filter_relation_type;
                if ($rel === 'main') {
                    $q->whereNull('relation_type');
                } elseif (in_array($rel, ['rework', 'additional', 'warranty'], true)) {
                    $q->where('relation_type', $rel);
                } elseif ($rel === 'returned') {
                    $q->where('board_return_status', 'returned');
                }
            })
            ->when($request->filled('filter_approval'), function ($q) use ($request) {
                $appFilter = $request->filter_approval;
                if ($appFilter === 'none') {
                    $q->whereNull('accountant_approved_by')->whereNull('technical_approved_by');
                } elseif ($appFilter === 'accountant_only') {
                    $q->whereNotNull('accountant_approved_by')->whereNull('technical_approved_by');
                } elseif ($appFilter === 'both') {
                    $q->whereNotNull('accountant_approved_by')->whereNotNull('technical_approved_by');
                } elseif ($appFilter === 'rejected') {
                    $q->whereNotNull('edit_reason')->where('edit_reason', '!=', '');
                }
            })
            ->when($request->filled('filter_warehouse_status') && $request->filter_warehouse_status !== 'all', function ($q) use ($request) {
                $whStatus = $request->filter_warehouse_status;
                if ($whStatus === 'missing_issue') {
                    $q->whereDoesntHave('issues');
                } elseif ($whStatus === 'has_issue') {
                    $q->whereHas('issues');
                } elseif ($whStatus === 'missing_receipt') {
                    $q->whereDoesntHave('receipts');
                } elseif ($whStatus === 'has_receipt') {
                    $q->whereHas('receipts');
                } elseif ($whStatus === 'missing_any') {
                    $q->where(function ($sub) {
                        $sub->whereDoesntHave('issues')->orWhereDoesntHave('receipts');
                    });
                } elseif ($whStatus === 'completed_both') {
                    $q->whereHas('issues')->whereHas('receipts');
                }
            })
            ->when($request->filled('filter_payment_status'), function ($q) use ($request) {
                $payStatus = $request->filter_payment_status;
                if ($payStatus === 'unpaid') {
                    $q->where('total_amount', '>', 0)->whereDoesntHave('orderPayments');
                } elseif ($payStatus === 'partial') {
                    $q->whereHas('orderPayments')
                        ->whereRaw('COALESCE((SELECT SUM(amount) FROM customer_payments WHERE customer_payments.order_id = orders.id), 0) < ROUND(orders.total_amount, -3)');
                } elseif ($payStatus === 'paid') {
                    $q->where('total_amount', '>', 0)
                        ->whereRaw('COALESCE((SELECT SUM(amount) FROM customer_payments WHERE customer_payments.order_id = orders.id), 0) >= ROUND(orders.total_amount, -3)');
                }
            })
            ->when($request->filled('filter_supply_code'), function ($q) use ($request) {
                $supplyCode = trim((string) $request->filter_supply_code);
                if ($supplyCode !== '') {
                    $q->whereHas('supplies', function ($sq) use ($supplyCode) {
                        $sq->where('order_supply_code', 'like', "%{$supplyCode}%")
                           ->orWhere('supply_name', 'like', "%{$supplyCode}%");
                    });
                }
            })
            ->when($request->filled('filter_min_amount'), function ($q) use ($request) {
                $raw = preg_replace('/[^\d]/', '', (string) $request->filter_min_amount);
                if ($raw !== '') {
                    $q->where('total_amount', '>=', (float) $raw);
                }
            })
            ->when($request->filled('filter_max_amount'), function ($q) use ($request) {
                $raw = preg_replace('/[^\d]/', '', (string) $request->filter_max_amount);
                if ($raw !== '') {
                    $q->where('total_amount', '<=', (float) $raw);
                }
            })
            ->when($request->filled('filter_deadline_status'), function ($q) use ($request) {
                $dlStatus = $request->filter_deadline_status;
                if ($dlStatus === 'overdue') {
                    $q->whereNotIn('status', ['completed', 'cancelled', 'draft'])
                        ->whereNotNull('deadline')
                        ->where('deadline', '<', now());
                } elseif ($dlStatus === 'due_today') {
                    $q->whereNotIn('status', ['completed', 'cancelled', 'draft'])
                        ->whereDate('deadline', now()->toDateString());
                } elseif ($dlStatus === 'due_soon') {
                    $q->whereNotIn('status', ['completed', 'cancelled', 'draft'])
                        ->whereNotNull('deadline')
                        ->where('deadline', '>=', now())
                        ->where('deadline', '<=', now()->addDays(3));
                }
            })
            ->when($request->filled('filter_deadline_from'), function ($q) use ($request) {
                $q->whereDate('deadline', '>=', $request->filter_deadline_from);
            })
            ->when($request->filled('filter_deadline_to'), function ($q) use ($request) {
                $q->whereDate('deadline', '<=', $request->filter_deadline_to);
            });
    }

    public function show(Order $order)
    {
        $user = auth()->user();
        if ($user && !$user->canViewAllMarketGroups()) {
            if (!$order->customer || !$order->customer->isAccessibleForOrderBy($user)) {
                abort(403, 'Bạn không có quyền truy cập đơn hàng này.');
            }
        }

        $order->load(['supplies.items.codes', 'supplies.minLateItems.codes', 'supplies.glassItems.codes', 'paymentDetails', 'orderPayments.creator', 'creator', 'accountantApprover', 'technicalApprover', 'rejecter', 'receipts', 'issues', 'customer']);
        $order->checkAndMarkInProduction();
        $order->checkAndMarkCompleted();
        $acrylicOrder = $order;
        $exportData = $this->getExportData($order);
        $productionStats = $order->getProductionProgressStats();
        return view('orders.show', compact('acrylicOrder', 'exportData', 'productionStats'));
    }

    public function preview(Request $request, Order $order)
    {
        $user = auth()->user();
        if ($user && !$user->canViewAllMarketGroups()) {
            if (!$order->customer || !$order->customer->isAccessibleForOrderBy($user)) {
                abort(403, 'Bạn không có quyền truy cập đơn hàng này.');
            }
        }

        $order->load([
            'supplies.items.codes',
            'supplies.minLateItems.codes',
            'supplies.glassItems.codes',
            'paymentDetails',
            'orderPayments.creator',
            'creator',
            'accountantApprover',
            'technicalApprover',
            'rejecter',
            'customer'
        ]);
        $acrylicOrder = $order;
        $exportData = $this->getExportData($order);

        if ($request->ajax() || $request->wantsJson()) {
            return view('orders._preview_modal', compact('acrylicOrder', 'exportData'));
        }

        return redirect()->route('orders.show', ['order' => $order, 'preview' => 1]);
    }

    public function previewLive(Request $request)
    {
        $orderId = $request->input('order_id') ?: $request->input('draft_order_id');
        $order = $orderId ? Order::find($orderId) : null;

        if (!$order) {
            $type = $request->input('type') ?: $request->input('order_type', 'acrylic');
            $parentId = $request->input('parent_id');
            $parentOrder = $parentId ? Order::find($parentId) : null;
            $order = $this->createDraftOrder($type, $request->input('relation_type'), $parentOrder);
        }

        $user = auth()->user();
        if ($user && !$user->canViewAllMarketGroups()) {
            if ($order->customer && !$order->customer->isAccessibleForOrderBy($user)) {
                return response()->json(['message' => 'Bạn không có quyền truy cập đơn hàng này.'], 403);
            }
        }

        if ($request->filled('supplies_json')) {
            $supplies = json_decode($request->input('supplies_json'), true);
            if (is_array($supplies)) {
                $supplies = $this->cleanEmptyStrings($supplies);
                $supplies = $this->sanitizeSuppliesFormulas($supplies);
                $request->merge(['supplies' => $supplies]);
            }
        } elseif ($request->has('supplies') && is_array($request->supplies)) {
            $supplies = $this->cleanEmptyStrings($request->supplies);
            $request->merge(['supplies' => $supplies]);
        }
        $this->sanitizePaymentDetailsFormulas($request);
        if ($request->has('payment_details') && is_array($request->payment_details)) {
            $filteredDetails = array_values(array_filter($request->payment_details, function ($item) {
                return is_array($item) && !empty(trim($item['name'] ?? ''));
            }));
            $request->merge(['payment_details' => $filteredDetails]);
        }

        // Không xử lý xóa file hoặc upload file thật khi chỉ đang xem trước
        $request->request->remove('delete_attachments');

        $type = $request->input('type') ?: $order->type;
        $service = $this->serviceFor($type);

        \Illuminate\Support\Facades\DB::beginTransaction();
        try {
            // Tạm thời áp dụng thay đổi từ form vào order và các relations (trong transaction)
            $service->update($request, $order);

            // Nạp lại các relations cần thiết cho view xem trước
            $order->load([
                'supplies.items.codes',
                'supplies.minLateItems.codes',
                'supplies.glassItems.codes',
                'paymentDetails',
                'orderPayments.creator',
                'creator',
                'accountantApprover',
                'technicalApprover',
                'rejecter',
                'customer'
            ]);

            $acrylicOrder = $order;
            $exportData = $this->getExportData($order);
            $isFromForm = true;

            $html = view('orders._preview_modal', compact('acrylicOrder', 'exportData', 'isFromForm'))->render();

            \Illuminate\Support\Facades\DB::rollBack();

            return response($html, 200)->header('Content-Type', 'text/html');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            \Illuminate\Support\Facades\Log::error('previewLive error: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
            return response()->json([
                'message' => 'Lỗi khi tạo bản xem trước: ' . $e->getMessage()
            ], 500);
        }
    }

    public function checkCode(Request $request)
    {
        $code = trim((string)$request->query('code', ''));
        $orderId = $request->query('order_id');
        $isNhapKho = filter_var($request->query('is_nhap_kho'), FILTER_VALIDATE_BOOLEAN);
        $isDraft = filter_var($request->query('is_draft'), FILTER_VALIDATE_BOOLEAN);

        if ($code === '') {
            return response()->json([
                'exists' => false,
                'message' => 'Mã trống'
            ]);
        }

        if ($isNhapKho) {
            $baseWithNk = Order::formatNhapKhoOrderCode(Order::stripDraftOrderCode($code));
            $checkDisplayCode = $isDraft ? Order::formatDraftOrderCode($baseWithNk) : $baseWithNk;

            $candidateCodes = array_values(array_unique(array_filter([
                $checkDisplayCode,
                $baseWithNk,
                Order::formatDraftOrderCode($baseWithNk),
                $baseWithNk . '.D',
                $baseWithNk . '-D',
                $baseWithNk . '_D',
            ])));
        } else {
            $baseCode = Order::stripDraftOrderCode($code);
            $baseCode = preg_replace('/[._-]?NK$/i', '', $baseCode);
            $checkDisplayCode = $isDraft ? Order::formatDraftOrderCode($baseCode) : $baseCode;

            $candidateCodes = array_values(array_unique(array_filter([
                $checkDisplayCode,
                $baseCode,
                Order::formatDraftOrderCode($baseCode),
                $baseCode . '.D',
                $baseCode . '-D',
                $baseCode . '_D',
            ])));
        }

        $query = Order::whereIn('order_code', $candidateCodes);
        if ($orderId) {
            $query->where('id', '!=', $orderId);
        }
        $exists = $query->exists();

        return response()->json([
            'exists'  => $exists,
            'code'    => $checkDisplayCode,
            'message' => $exists ? "Mã đơn hàng '{$checkDisplayCode}' đã tồn tại trong hệ thống (hoặc đang có đơn nháp trùng mã)!" : 'Mã hợp lệ'
        ]);
    }

    public function exportExcel(Request $request)
    {
        @set_time_limit(180);
        @ini_set('memory_limit', '512M');

        $search = $request->input('search', '');
        $user = auth()->user();
        $isViewingNhapKho = $request->input('filter_nhap_kho') == '1';

        $query = Order::query()
            ->with(['customer:id,name,customer_code,phone'])
            ->select([
                'id', 'order_code', 'type', 'relation_type', 'board_return_status',
                'customer_id', 'customer_name', 'phone', 'order_date', 'created_at',
                'deadline', 'total_amount', 'status',
            ]);
        $this->applyOrderIndexFilters($query, $request, $isViewingNhapKho, $user);

        // Date Filter Mode: day | month | year | all | custom
        $dateFilterData = [];
        $this->applyDateFilter($query, $request, 'order_date', $dateFilterData);
        $dateLabel = $dateFilterData['label'];

        $orders = $query->orderByRaw('COALESCE(order_date, created_at) asc')->orderBy('id', 'asc')->get();

        // Pre-aggregate total_sheets & total_area in SQL chunks (avoids hydrating thousands of Eloquent item models)
        $sheetsByOrder = [];
        $areaByOrder = [];
        $supplyFallbackQtyByOrder = [];

        $nonReworkIds = $orders
            ->filter(fn($o) => $o->relation_type !== 'rework')
            ->pluck('id')
            ->all();

        foreach (array_chunk($nonReworkIds, 1000) as $idChunk) {
            $acRows = DB::table('acrylic_order_items as i')
                ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                ->whereIn('s.order_id', $idChunk)
                ->where(function ($q) {
                    $q->whereNull('i.product_name')->orWhere('i.product_name', '!=', 'Công giả dày');
                })
                ->groupBy('s.order_id')
                ->selectRaw("
                    s.order_id,
                    COALESCE(SUM(i.quantity), 0) as sheets,
                    COALESCE(SUM(
                        CASE
                            WHEN COALESCE(i.wing_area, 0) > 0 THEN i.wing_area
                            WHEN COALESCE(i.molding_length, 0) <= 0 AND COALESCE(i.height, 0) > 0 AND COALESCE(i.width, 0) > 55
                                THEN (i.height * i.width * GREATEST(1, COALESCE(i.quantity, 1))) / 1000000
                            ELSE 0
                        END
                    ), 0) as area
                ")
                ->get();
            foreach ($acRows as $r) {
                $sheetsByOrder[$r->order_id] = ($sheetsByOrder[$r->order_id] ?? 0.0) + (float) $r->sheets;
                $areaByOrder[$r->order_id] = ($areaByOrder[$r->order_id] ?? 0.0) + (float) $r->area;
            }

            $glRows = DB::table('glass_order_items as i')
                ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                ->whereIn('s.order_id', $idChunk)
                ->groupBy('s.order_id')
                ->selectRaw("
                    s.order_id,
                    COALESCE(SUM(i.wing_quantity), 0) as sheets,
                    COALESCE(SUM(
                        CASE
                            WHEN COALESCE(i.area_m2, 0) > 0 THEN i.area_m2
                            WHEN COALESCE(i.height, 0) > 0 AND COALESCE(i.width, 0) > 0
                                THEN (i.height * i.width * GREATEST(1, COALESCE(i.wing_quantity, 1))) / 1000000
                            ELSE 0
                        END
                    ), 0) as area
                ")
                ->get();
            foreach ($glRows as $r) {
                $sheetsByOrder[$r->order_id] = ($sheetsByOrder[$r->order_id] ?? 0.0) + (float) $r->sheets;
                $areaByOrder[$r->order_id] = ($areaByOrder[$r->order_id] ?? 0.0) + (float) $r->area;
            }

            $mlRows = DB::table('min_late_order_items as i')
                ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                ->whereIn('s.order_id', $idChunk)
                ->get(['s.order_id', 'i.quantity', 'i.size']);
            foreach ($mlRows as $mlr) {
                $qty = (float) ($mlr->quantity ?? 0);
                $sheetsByOrder[$mlr->order_id] = ($sheetsByOrder[$mlr->order_id] ?? 0.0) + $qty;
                $size = is_string($mlr->size ?? null) ? (json_decode($mlr->size, true) ?? []) : [];
                $h = (float) ($size['height'] ?? $size['dai'] ?? 0);
                $w = (float) ($size['width'] ?? $size['rong'] ?? 0);
                if ($h > 0 && $w > 0) {
                    $areaByOrder[$mlr->order_id] = ($areaByOrder[$mlr->order_id] ?? 0.0) + (($h * $w * max(1, $qty)) / 1000000);
                }
            }

            $supRows = DB::table('order_supplies')
                ->whereIn('order_id', $idChunk)
                ->groupBy('order_id')
                ->selectRaw('order_id, COALESCE(SUM(quantity), 0) as qty')
                ->get();
            foreach ($supRows as $sr) {
                $supplyFallbackQtyByOrder[$sr->order_id] = (float) $sr->qty;
            }
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($isViewingNhapKho ? 'Don_nhap_kho' : 'Danh_sach_don_hang');

        // Banner Title
        $sheet->setCellValue('A1', $isViewingNhapKho ? 'DANH SÁCH ĐƠN HÀNG NHẬP KHO' : 'DANH SÁCH ĐƠN HÀNG');
        $sheet->mergeCells('A1:L1');
        $sheet->getStyle('A1')->getFont()->setSize(15)->setBold(true)->getColor()->setARGB('FF1E3A8A');
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->setCellValue('A2', 'Kỳ báo cáo: ' . $dateLabel . ' | Ngày xuất: ' . date('d/m/Y H:i'));
        $sheet->mergeCells('A2:L2');
        $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(10)->getColor()->setARGB('FF64748B');
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Headers
        $headers = [
            'STT', 'Mã đơn', 'Loại đơn', 'Khách hàng', 'Tên công trình',
            'Số điện thoại', 'Ngày đặt', 'Hạn giao', 'Số tấm', 'Tổng diện tích (m²)',
            'Giá trị đơn (₫)', 'Trạng thái'
        ];
        $cols = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L'];
        foreach ($headers as $idx => $h) {
            $sheet->setCellValue($cols[$idx] . '4', $h);
        }

        $sheet->getStyle('A4:L4')->applyFromArray([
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
            $isRework = ($o->relation_type === 'rework');
            $sheets = $isRework ? 0.0 : (float) ($sheetsByOrder[$o->id] ?? 0.0);
            if (!$isRework && $sheets <= 0 && $o->type !== 'acrylic') {
                $sheets = (float) ($supplyFallbackQtyByOrder[$o->id] ?? 0.0);
            }
            $area = $isRework ? 0.0 : round((float) ($areaByOrder[$o->id] ?? 0.0), 2);
            $isNK = $isViewingNhapKho || $o->isNhapKho();
            $isReturned = ($o->board_return_status === 'returned');
            $addsToDebt = !$isNK && !in_array($o->status, ['draft', 'cancelled']) && !$isReturned;
            $amount = $addsToDebt ? (float) round($o->total_amount ?? 0, -3) : 0.0;
            $dateStr = '—';
            $rawOrderDate = $o->order_date ?: $o->created_at;
            if ($rawOrderDate) {
                try {
                    $dateStr = \Carbon\Carbon::parse($rawOrderDate)->format('d/m/Y');
                } catch (\Throwable $e) {
                    $dateStr = '—';
                }
            }
            $deadlineStr = '—';
            if ($o->deadline) {
                try {
                    $deadlineStr = \Carbon\Carbon::parse($o->deadline)->format('d/m/Y H:i');
                } catch (\Throwable $e) {
                    $deadlineStr = '—';
                }
            }

            $typeLabel = $isRework
                ? 'Sửa tấm'
                : ($typeLabels[$o->type] ?? ($o->type ?: '—'));
            $sheet->setCellValue('A' . $row, $i + 1);
            $sheet->setCellValueExplicit('B' . $row, (string) ($o->order_code ?: '—'), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('C' . $row, $typeLabel);
            $sheet->setCellValueExplicit('D' . $row, (string) ($isNK ? 'Nhập kho Gervin' : ($o->customer ? $o->customer->name : '—')), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('E' . $row, (string) ($o->customer_name ?: '—'), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $rowPhone = $o->phone ?: ($o->customer ? $o->customer->phone : '');
            $sheet->setCellValueExplicit('F' . $row, (string) ($rowPhone ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('G' . $row, $dateStr);
            $sheet->setCellValue('H' . $row, $deadlineStr);
            $sheet->setCellValue('I' . $row, $sheets > 0 ? $sheets : 0);
            $sheet->setCellValue('J' . $row, $area > 0 ? $area : 0);
            $sheet->setCellValue('K' . $row, $amount);
            $sheet->setCellValue('L' . $row, $isReturned ? 'Trả ván' : ($statusLabels[$o->status] ?? $o->status));

            $row++;
        }

        // Summary row
        $lastDataRow = $row - 1;
        $sheet->setCellValue('A' . $row, 'TỔNG CỘNG (' . count($orders) . ' đơn hàng):');
        $sheet->mergeCells("A{$row}:H{$row}");
        if ($lastDataRow >= $firstDataRow) {
            $sheet->setCellValue('I' . $row, "=SUM(I{$firstDataRow}:I{$lastDataRow})");
            $sheet->setCellValue('J' . $row, "=SUM(J{$firstDataRow}:J{$lastDataRow})");
            $sheet->setCellValue('K' . $row, "=SUM(K{$firstDataRow}:K{$lastDataRow})");
        } else {
            $sheet->setCellValue('I' . $row, 0);
            $sheet->setCellValue('J' . $row, 0);
            $sheet->setCellValue('K' . $row, 0);
        }
        $sheet->setCellValue('L' . $row, '');

        $lastRow = $row;

        // Styling
        $sheet->getStyle("A4:L{$lastRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        if ($lastRow > 5) {
            $sheet->getStyle("A5:C" . ($lastRow - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("D5:E" . ($lastRow - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle("F5:H" . ($lastRow - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("I5:K{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("L5:L{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        // Text & Number formats
        $sheet->getStyle("B5:B{$lastRow}")->getNumberFormat()->setFormatCode('@');
        $sheet->getStyle("F5:F{$lastRow}")->getNumberFormat()->setFormatCode('@');
        $sheet->getStyle("I5:I{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle("J5:J{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.00');
        $sheet->getStyle("K5:K{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');

        // Summary row styling
        $sheet->getStyle("A{$lastRow}:L{$lastRow}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FFF1F5F9']
            ]
        ]);
        $sheet->getStyle("A{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        // Widths: auto-size for smaller exports, preset widths for large exports to keep response fast
        if ($orders->count() <= 300) {
            foreach ($cols as $col) {
                $sheet->getColumnDimension($col)->setAutoSize(true);
            }
        } else {
            $presetWidths = [
                'A' => 7, 'B' => 16, 'C' => 14, 'D' => 28, 'E' => 30,
                'F' => 15, 'G' => 13, 'H' => 18, 'I' => 11, 'J' => 18,
                'K' => 16, 'L' => 16,
            ];
            foreach ($presetWidths as $col => $w) {
                $sheet->getColumnDimension($col)->setWidth($w);
            }
        }

        $filename = 'Danh_Sach_Don_Hang_' . date('Ymd_His') . '.xlsx';

        return response()->streamDownload(function() use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    public function bulkExportData(\Illuminate\Http\Request $request)
    {
        $orderIds = $request->input('order_ids', []);
        $orders = Order::whereIn('id', $orderIds)->with(['supplies.items.codes', 'supplies.minLateItems.codes', 'supplies.glassItems.codes', 'paymentDetails', 'orderPayments.creator', 'customer'])->get();
        
        $exportDataArray = [];
        foreach ($orders as $order) {
            $exportDataArray[] = $this->getExportData($order);
        }
        
        return response()->json($exportDataArray);
    }

    public function getExportData(Order $acrylicOrder)
    {
        $acrylicOrder->loadMissing(['customer', 'supplies.items.codes', 'supplies.minLateItems.codes', 'supplies.glassItems.codes']);
        $fullCustomerDisplay = $acrylicOrder->full_customer_display;
        $customerShortName = $acrylicOrder->customer_short_display;

        // Xây dựng tên file xuất Excel theo chuẩn: Tên khách hàng (Tên công trình) Mã đơn .xlsx
        $customerName = trim($acrylicOrder->customer?->name ?: '');
        $projectName = trim($acrylicOrder->customer_name ?: '');
        $orderCode = trim($acrylicOrder->order_code ?: '');

        if ($acrylicOrder->isNhapKho()) {
            $exportFileName = "Phieu_Nhap_Kho_{$orderCode}.xlsx";
        } else {
            $parts = [];
            if ($customerName && $projectName && mb_strtolower($customerName) !== mb_strtolower($projectName)) {
                $parts[] = "{$customerName} ({$projectName})";
            } elseif ($customerName) {
                $parts[] = $customerName;
            } elseif ($projectName) {
                $parts[] = $projectName;
            }

            if ($orderCode) {
                $parts[] = $orderCode;
            }

            $rawName = implode(' ', $parts);
            if (!$rawName) {
                $rawName = "Bao_Gia_{$orderCode}";
            }
            $cleanName = preg_replace('~[/\\\\:*?"<>|]~', '', $rawName);
            $cleanName = preg_replace('/\s+/', ' ', trim($cleanName));
            $exportFileName = $cleanName . '.xlsx';
        }

        return [
            'order_code' => $acrylicOrder->order_code,
            'export_file_name' => $exportFileName,
            'created_at' => $acrylicOrder->created_at->format('d/m/Y H:i'),
            'type' => $acrylicOrder->type,
            'is_nhap_kho' => $acrylicOrder->isNhapKho(),
            'customer_name' => $fullCustomerDisplay,
            'full_customer_display' => $fullCustomerDisplay,
            'customer_short_name' => $customerShortName,
            'project_name' => $acrylicOrder->customer_name,
            'customer_company_name' => $acrylicOrder->customer ? $acrylicOrder->customer->name : null,
            'customer_code' => $acrylicOrder->customer ? $acrylicOrder->customer->customer_code : null,
            'phone' => $acrylicOrder->phone ?: ($acrylicOrder->customer ? $acrylicOrder->customer->phone : ''),
            'order_date' => $acrylicOrder->order_date ? \Carbon\Carbon::parse($acrylicOrder->order_date)->format('Y-m-d H:i:s') : null,
            'deadline' => $acrylicOrder->deadline ? \Carbon\Carbon::parse($acrylicOrder->deadline)->format('Y-m-d H:i:s') : null,
            'address' => $acrylicOrder->address ?: ($acrylicOrder->customer ? $acrylicOrder->customer->address : ''),
            'notes' => $acrylicOrder->notes,
            'relation_type' => $acrylicOrder->relation_type,
            'parent_id' => $acrylicOrder->parent_id,
            'customer_policy' => $acrylicOrder->customer_policy,
            'discount_percent' => $acrylicOrder->discount_percent ?? 0,
            'discount_amount' => $acrylicOrder->discount_amount ?? 0,
            'vat_percent' => $acrylicOrder->vat_percent ?? 0,
            'vat_amount' => $acrylicOrder->vat_amount ?? 0,
            'additional_discount_percent' => $acrylicOrder->additional_discount_percent ?? 0,
            'additional_discount_amount' => $acrylicOrder->additional_discount_amount ?? 0,
            'total_amount' => round($acrylicOrder->total_amount, -3),
            'delivery_days' => $acrylicOrder->delivery_days ?? ($acrylicOrder->type === 'glass' ? 5 : 2),
            'customer_debt_info' => $acrylicOrder->customer ? $acrylicOrder->customer->getDebtInfoForOrder($acrylicOrder) : null,
            'technical_approved_by' => $acrylicOrder->technical_approved_by,
            'technical_approver_name' => $acrylicOrder->technicalApprover?->name,
            'technical_approved_at' => $acrylicOrder->technical_approved_at ? $acrylicOrder->technical_approved_at->format('H:i d/m/Y') : null,
            'accountant_approved_by' => $acrylicOrder->accountant_approved_by,
            'accountant_approver_name' => $acrylicOrder->accountantApprover?->name,
            'accountant_approved_at' => $acrylicOrder->accountant_approved_at ? $acrylicOrder->accountant_approved_at->format('H:i d/m/Y') : null,
            'supplies' => $acrylicOrder->supplies->map(function ($supply) use ($acrylicOrder) {
                $items = [];
                $supplyType = $supply->resolveSupplyType($acrylicOrder->type);
                if ($supplyType === 'min_late') {
                    $items = $supply->minLateItems->map(function ($item) {
                        $sizes = $item->size ?? [];
                        if (is_string($sizes)) {
                            $sizes = json_decode($sizes, true) ?? [];
                        }
                        $edgeGluing = $item->edge_gluing ?? [];
                        if (is_string($edgeGluing)) {
                            $edgeGluing = json_decode($edgeGluing, true) ?? [];
                        }
                        $productCodes = [];
                        if ($item->relationLoaded('codes')) {
                            $productCodes = $item->codes->pluck('product_id')->toArray();
                        } elseif (method_exists($item, 'codes')) {
                            $productCodes = $item->codes()->pluck('product_id')->toArray();
                        }
                        return [
                            'product_code' => $item->product_code,
                            'product_codes' => $productCodes,
                            'name' => $item->product_name ?? $item->name,
                            'product_name' => $item->product_name ?? $item->name,
                            'thickness' => $item->thickness,
                            'quantity' => $item->quantity,
                            'height' => $sizes['height'] ?? null,
                            'width' => $sizes['width'] ?? null,
                            'edge_gluing' => $edgeGluing,
                            'bevel' => $item->bevel,
                            'edge_bevel' => $item->bevel ? ('Vát ' . $item->bevel) : '',
                            'straight_paste_length' => $item->straight_paste_length,
                            'beveled_length' => $item->beveled_length,
                            'vat_moi_length' => $item->vat_moi_length,
                            'ban_rong_40_59' => $item->ban_rong_40_59,
                            'ban_rong_17_39' => $item->call_rong_17_39 ?? $item->ban_rong_17_39,
                            'ban_rong_25_35' => $item->ban_rong_25_35,
                            'beveled_handle' => $item->beveled_handle,
                            'cnc' => $item->cnc,
                            'direction' => $item->direction,
                            'grain_direction' => $item->direction,
                            'notes' => $item->notes,
                        ];
                    });
                } elseif ($supplyType === 'glass') {
                    $items = $supply->glassItems->map(function ($item) {
                        return [
                            'product_code' => $item->product_code,
                            'product_name' => $item->product_name,
                            'thickness' => $item->thickness,
                            'wing_opening_direction' => $item->wing_opening_direction,
                            'aluminum_color' => $item->aluminum_color,
                            'glass_color' => $item->glass_color,
                            'height' => $item->height,
                            'width' => $item->width,
                            'unit' => $item->unit ?? 'cánh',
                            'wing_quantity' => $item->wing_quantity,
                            'area_m2' => $item->area_m2,
                            'unit_price' => $item->unit_price,
                            'total_price' => $item->total_price,
                            'notes' => $item->notes,
                        ];
                    });
                } else {
                    $items = $supply->items->map(function ($item) {
                        return [
                            'product_code' => $item->product_code,
                            'product_codes' => $item->codes->pluck('product_id')->toArray(),
                            'product_name' => $item->product_name,
                            'thickness' => $item->thickness,
                            'quantity' => $item->quantity,
                            'height' => $item->height,
                            'width' => $item->width,
                            'edge_bevel' => $item->edge_bevel,
                            'grain_direction' => $item->grain_direction,
                            'wing_area' => $item->wing_area,
                            'molding_length' => $item->molding_length,
                            'bevel' => $item->bevel,
                            'vertical_grain_cnc' => $item->vertical_grain_cnc,
                            'offset_left' => $item->offset_left,
                            'offset_right' => $item->offset_right,
                            'offset_top' => $item->offset_top,
                            'offset_bottom' => $item->offset_bottom,
                            'mill_left' => $item->mill_left,
                            'mill_right' => $item->mill_right,
                            'mill_top' => $item->mill_top,
                            'mill_bottom' => $item->mill_bottom,
                            'mill_width' => $item->mill_width,
                            'mill_depth' => $item->mill_depth,
                            'mill_left_2' => $item->mill_left_2,
                            'mill_right_2' => $item->mill_right_2,
                            'mill_top_2' => $item->mill_top_2,
                            'mill_bottom_2' => $item->mill_bottom_2,
                            'mill_width_2' => $item->mill_width_2,
                            'mill_depth_2' => $item->mill_depth_2,
                            'unit_price' => $item->unit_price,
                            'total_price' => $item->total_price,
                            'notes' => $item->notes,
                        ];
                    });
                }
                return [
                    'supply_type' => $supplyType,
                    'order_supply_code' => $supply->order_supply_code,
                    'supply_name' => $supply->supply_name,
                    'quantity' => $supply->quantity,
                    'items' => $items
                ];
            }),
            'payment_details' => call_user_func(function () use ($acrylicOrder) {
                if (!isset($acrylicOrder->paymentDetails)) {
                    return [];
                }
                static $minLateFormulaMap = null;
                static $comboFormulaMaps = [];
                $defaultFormulaByName = null;

                return $acrylicOrder->paymentDetails->map(function ($detail) use ($acrylicOrder, &$minLateFormulaMap, &$comboFormulaMaps, &$defaultFormulaByName) {
                    $formula = $detail->formula;
                    $fallbackFormula = null;

                    $hasQtyFormula = is_array($formula)
                        ? !empty($formula['quantity'])
                        : (is_string($formula) && trim($formula) !== '');

                    if (!$hasQtyFormula && !empty($detail->name)) {
                        if ($defaultFormulaByName === null) {
                            $defaultFormulaByName = [];
                            $oType = (string) $acrylicOrder->type;
                            if (!isset($comboFormulaMaps[$oType])) {
                                $comboFormulaMaps[$oType] = [];
                                $combos = \App\Models\OrderServiceCombo::where('order_type', $oType)->get(['items']);
                                foreach ($combos as $combo) {
                                    foreach (($combo->items ?? []) as $cItem) {
                                        $cName = preg_replace('/\s+/u', ' ', mb_strtolower(trim((string) ($cItem['name'] ?? ''))));
                                        $cFormula = trim((string) ($cItem['formula'] ?? ''));
                                        if ($cName !== '' && $cFormula !== '' && !isset($comboFormulaMaps[$oType][$cName])) {
                                            $comboFormulaMaps[$oType][$cName] = str_starts_with($cFormula, '=') ? $cFormula : ('=' . $cFormula);
                                        }
                                    }
                                }
                            }
                            if ($minLateFormulaMap === null) {
                                $minLateFormulaMap = [];
                                $mlRows = \App\Models\MinLatePrice::whereNotNull('default_formula')
                                    ->where('default_formula', '!=', '')
                                    ->get(['product_name', 'default_formula']);
                                foreach ($mlRows as $mlRow) {
                                    $mlName = preg_replace('/\s+/u', ' ', mb_strtolower(trim((string) $mlRow->product_name)));
                                    $mlFormula = trim((string) $mlRow->default_formula);
                                    if ($mlName !== '' && $mlFormula !== '' && !isset($minLateFormulaMap[$mlName])) {
                                        $minLateFormulaMap[$mlName] = str_starts_with($mlFormula, '=') ? $mlFormula : ('=' . $mlFormula);
                                    }
                                }
                            }
                            $defaultFormulaByName = $comboFormulaMaps[$oType] + $minLateFormulaMap;
                        }
                        $normName = preg_replace('/\s+/u', ' ', mb_strtolower(trim((string) $detail->name)));
                        $fallbackFormula = $defaultFormulaByName[$normName] ?? null;
                    }

                    return [
                        'name' => $detail->name,
                        'unit' => $detail->unit,
                        'length' => $detail->length,
                        'width' => $detail->width,
                        'quantity' => $detail->quantity,
                        'price' => $detail->price,
                        'price_only' => $detail->price_only,
                        'total' => $detail->total,
                        'formula' => $formula,
                        'fallback_formula' => $fallbackFormula,
                    ];
                });
            }),
            'dc_stock_matches' => call_user_func(function () use ($acrylicOrder) {
                $dcStockMatches = [];
                $seenStockIds = [];
                foreach ($acrylicOrder->supplies as $supply) {
                    $supplyType = $supply->resolveSupplyType($acrylicOrder->type);
                    if ($supplyType === 'glass') {
                        continue;
                    }
                    $code = trim($supply->order_supply_code ?? '');
                    $name = trim($supply->supply_name ?? '');

                    // Chiều vân: 0 hoặc 2
                    $itemsColl = ($supplyType === 'min_late')
                        ? $supply->minLateItems
                        : $supply->items;

                    $hasGrain = $itemsColl->contains(function ($i) {
                        $g = trim((string)($i->grain_direction ?? $i->direction ?? ''));
                        return $g !== '0' && $g !== '' && $g !== 'Không vân';
                    });
                    $grainVal = $hasGrain ? 2 : 0;

                    if ($code !== '' || $name !== '') {
                        $stocks = \App\Models\DcStock::where('status', 'available')
                            ->where('quantity', '>', 0)
                            ->where(function ($q) use ($code, $name) {
                                $hasCond = false;
                                if (!empty($code)) {
                                    $q->where('board_code', $code)
                                      ->orWhere('color_code', $code);
                                    $hasCond = true;
                                }
                                if (!empty($name)) {
                                    if ($hasCond) {
                                        $q->orWhere('board_code', $name)
                                          ->orWhere('color_code', $name);
                                    } else {
                                        $q->where('board_code', $name)
                                          ->orWhere('color_code', $name);
                                    }
                                }
                            })
                            ->orderBy('board_code')
                            ->orderBy('height', 'desc')
                            ->orderBy('width', 'desc')
                            ->get();

                        foreach ($stocks as $stock) {
                            if (in_array($stock->id, $seenStockIds, true)) {
                                continue;
                            }
                            $seenStockIds[] = $stock->id;

                            $dcStockMatches[] = [
                                'dc_id' => $stock->id,
                                'supply_name' => $supply->supply_name ?: ($supply->order_supply_code ?: '—'),
                                'supply_code' => $supply->order_supply_code ?: '',
                                'grain_direction' => $grainVal,
                                'dc_board_code' => $stock->board_code ?: ($stock->color_code ?: '—'),
                                'dc_color_code' => $stock->color_code ?: '—',
                                'dc_height' => (int)$stock->height,
                                'dc_width' => (int)$stock->width,
                                'dc_quantity' => (int)$stock->quantity,
                                'dc_location' => $stock->location ?: '—',
                                'dc_thickness' => $stock->thickness ?: '—',
                                'dc_note' => $stock->note ?: '',
                            ];
                        }
                    }
                }
                return $dcStockMatches;
            })
        ];
    }

    public function create()
    {
        return view('orders.create');
    }

    public function createByType(Request $request, string $type)
    {
        $relationType = $request->query('relation_type'); // ví dụ: rework
        if ($relationType === 'rework') {
            $type = 'min_late';
        }
        abort_unless(in_array($type, self::ORDER_TYPES, true), 404);

        $orderType = $type;
        
        $parentId = $request->query('parent_id');
        $parentOrder = $parentId ? Order::find($parentId) : null;

        $oldDraftId = old('draft_order_id');
        if ($oldDraftId) {
            $acrylicOrder = Order::where('status', 'draft')
                ->when($relationType, function ($q) use ($relationType) {
                    $q->where('relation_type', $relationType);
                })
                ->when($parentOrder, function ($q) use ($parentOrder) {
                    $q->where('parent_id', $parentOrder->id);
                })
                ->find($oldDraftId);
        }
        
        if (!isset($acrylicOrder) || !$acrylicOrder) {
            $acrylicOrder = $this->createDraftOrder($type, $relationType, $parentOrder);
        }

        $isDraftCreate = true;
        $catalog = $this->loadOrderFormCatalogData();

        return view('orders.create', array_merge(
            compact('orderType', 'acrylicOrder', 'isDraftCreate'),
            $catalog
        ));
    }

    public function edit(Request $request, Order $order)
    {
        $user = auth()->user();
        if ($user && !$user->canViewAllMarketGroups()) {
            if (!$order->customer || !$order->customer->isAccessibleForOrderBy($user)) {
                abort(403, 'Bạn không có quyền truy cập đơn hàng này.');
            }
        }

        if ($order->isLockedForEdit($user)) {
            $msg = 'Đơn hàng đã được Kế toán duyệt (hoặc đã chuyển sản xuất). Vui lòng bấm "Yêu cầu sửa đơn" để gửi Kế toán xác nhận mở sửa.';
            if ($order->isPendingSaleEditApproval()) {
                $msg = 'Yêu cầu mở sửa đơn hàng đang chờ Kế toán xác nhận.';
            } elseif ($order->status === 'cancelled') {
                $msg = 'Đơn hàng đã bị hủy, không thể chỉnh sửa.';
            } elseif (in_array($order->status, ['in_production', 'completed'])) {
                $msg = 'Đơn hàng đang trong quá trình sản xuất hoặc đã hoàn thành, vui lòng gửi yêu cầu mở sửa để Kế toán xác nhận (hoặc liên hệ Admin).';
            }
            return redirect()->route('orders.show', $order)->with('error', $msg);
        }

        $isNhapKho = $this->isRequestNhapKho($request, $order);
        if ($isNhapKho && !empty($order->order_code) && !preg_match('/[._-]?NK$/i', $order->order_code)) {
            $order->order_code = Order::formatNhapKhoOrderCode($order->order_code);
            $order->saveQuietly();
        }

        $order->load(['supplies.items', 'supplies.minLateItems', 'supplies.glassItems', 'paymentDetails', 'customer.marketGroup', 'customer.marketGroups']);
        $acrylicOrder = $order;
        $isDraftCreate = false;
        $catalog = $this->loadOrderFormCatalogData();

        return view('orders.edit', array_merge(
            compact('acrylicOrder', 'isDraftCreate'),
            $catalog
        ));
    }

    private function loadOrderFormCatalogData(): array
    {
        return [
            'woodBoardPrices' => \App\Models\WoodBoardPrice::with('board:id,has_grain')->orderBy('code', 'asc')->get(),
            'cncTemplates'    => \App\Models\CncTemplate::orderBy('id', 'asc')->get(),
            'glassPrices'     => \App\Models\GlassPrice::orderBy('code', 'asc')->get(),
            'minLatePrices'   => \App\Models\MinLatePrice::orderBy('category_name', 'asc')->orderBy('stt', 'asc')->get(),
            'serviceCombos'   => \App\Models\OrderServiceCombo::orderBy('sort_order', 'asc')->orderBy('id', 'asc')->get(),
        ];
    }

    public function store(Request $request)
    {
        try {
            if ($request->filled('supplies_json')) {
                $supplies = json_decode($request->input('supplies_json'), true);
                if (is_array($supplies)) {
                    $supplies = $this->cleanEmptyStrings($supplies);
                    $supplies = $this->sanitizeSuppliesFormulas($supplies);
                    $request->merge(['supplies' => $supplies]);
                }
            } elseif ($request->has('supplies') && is_array($request->supplies)) {
                $supplies = $this->cleanEmptyStrings($request->supplies);
                $request->merge(['supplies' => $supplies]);
            }
            $this->sanitizePaymentDetailsFormulas($request);
            if ($request->has('payment_details') && is_array($request->payment_details)) {
                $filteredDetails = array_values(array_filter($request->payment_details, function ($item) {
                    return is_array($item) && !empty(trim($item['name'] ?? ''));
                }));
                $request->merge(['payment_details' => $filteredDetails]);
            }

            $request->validate([
                'draft_order_id' => 'required|integer',
                'type' => 'required|in:acrylic,glass,min_late,min_late_bm,Flywood,lic,service',
            ]);

            $draftOrder = Order::find($request->draft_order_id);
            if ($draftOrder && $draftOrder->status !== 'draft') {
                return redirect()->route('orders.index')->with('success', 'Đơn hàng ' . ($draftOrder->order_code ? '#' . $draftOrder->order_code : '') . ' đã được lưu thành công.');
            }

            if (!$draftOrder) {
                $type = $request->input('type', 'acrylic');
                $parentId = $request->input('parent_id');
                $parentOrder = $parentId ? Order::find($parentId) : null;
                $draftOrder = $this->createDraftOrder($type, $request->input('relation_type'), $parentOrder);
            }
            $isNhapKho = $this->isRequestNhapKho($request, $draftOrder);
            $isDraftSave = $request->input('action') === 'draft';

            // Xử lý và cấp mã đơn hàng:
            // - Đơn nháp thường (draft): KHÔNG bắt buộc có mã đơn (cho phép để null).
            // - Đơn chính thức hoặc đơn nhập kho: BẮT BUỘC có mã đơn (tự động cấp số thứ tự nếu người dùng để trống).
            // - Đơn nhập kho và đơn thường có chuỗi số và kiểm tra trùng lặp HOÀN TOÀN TÁCH BIỆT NHAU.
            $rawCode = trim((string)$request->input('order_code', ''));

            if ($isDraftSave && !$isNhapKho) {
                // Đơn hàng thường lưu nháp: cho phép để trống mã đơn
                if ($rawCode !== '') {
                    $baseCode = Order::stripDraftOrderCode($rawCode);
                    $baseCode = preg_replace('/[._-]?NK$/i', '', $baseCode);
                    $finalCode = Order::formatDraftOrderCode($baseCode);

                    $candidateCodes = array_values(array_unique(array_filter([
                        $finalCode,
                        $baseCode,
                        $baseCode . '.D',
                        $baseCode . '-D',
                        $baseCode . '_D',
                    ])));

                    $exists = Order::whereIn('order_code', $candidateCodes)
                        ->where('id', '!=', $draftOrder->id)
                        ->exists();

                    if ($exists) {
                        return redirect()->back()
                            ->withInput()
                            ->withErrors(['order_code' => "Mã đơn hàng '{$finalCode}' đã tồn tại trong hệ thống (hoặc đang có đơn nháp trùng mã). Vui lòng nhập mã khác."])
                            ->with('error', "Mã đơn hàng '{$finalCode}' đã tồn tại trong hệ thống. Vui lòng nhập mã khác.");
                    }
                } else {
                    $finalCode = null;
                }
            } else {
                // Đơn chính thức (thường hoặc nhập kho) hoặc Đơn nhập kho lưu nháp
                if ($rawCode !== '') {
                    if ($isNhapKho) {
                        $baseCode = Order::stripDraftOrderCode($rawCode);
                        $finalCode = Order::formatNhapKhoOrderCode($baseCode);

                        $candidateCodes = array_values(array_unique(array_filter([
                            $finalCode,
                            $finalCode . '.D',
                            $finalCode . '-D',
                            $finalCode . '_D',
                        ])));
                    } else {
                        $baseCode = Order::stripDraftOrderCode($rawCode);
                        $baseCode = preg_replace('/[._-]?NK$/i', '', $baseCode);
                        $finalCode = $baseCode;

                        $candidateCodes = array_values(array_unique(array_filter([
                            $finalCode,
                            $baseCode . '.D',
                            $baseCode . '-D',
                            $baseCode . '_D',
                        ])));
                    }

                    $exists = Order::whereIn('order_code', $candidateCodes)
                        ->where('id', '!=', $draftOrder->id)
                        ->exists();

                    if ($exists) {
                        return redirect()->back()
                            ->withInput()
                            ->withErrors(['order_code' => "Mã đơn hàng '{$finalCode}' đã tồn tại trong hệ thống (hoặc đang có đơn nháp trùng mã). Vui lòng nhập mã khác."])
                            ->with('error', "Mã đơn hàng '{$finalCode}' đã tồn tại trong hệ thống. Vui lòng nhập mã khác.");
                    }
                } else {
                    // Người dùng để trống: Tự động cấp mã chính thức / nhập kho tại thời điểm xuất đơn
                    if ($isNhapKho) {
                        $finalCode = $this->generateOrderCode(true);
                    } elseif ($draftOrder->parent_id && $draftOrder->parent) {
                        $finalCode = $this->generateChildOrderCode($draftOrder->parent);
                    } else {
                        $finalCode = $this->generateOrderCode(false);
                    }
                }
            }

            $request->merge(['order_code' => $finalCode]);
            $draftOrder->order_code = $finalCode;

            $user = auth()->user();
            if ($user && !$user->canViewAllMarketGroups() && $request->filled('customer_id')) {
                $cust = \App\Models\Customer::find($request->customer_id);
                if ($cust && !$cust->isAccessibleForOrderBy($user)) {
                    abort(403, 'Bạn chỉ có thể tạo đơn cho khách hàng thuộc nhóm thị trường của mình.');
                }
            }

            if ($draftOrder->type !== $request->type) {
                abort(422, 'Loại đơn không khớp với đơn nháp.');
            }

            $service = $this->serviceFor($request->type);

            if ($isDraftSave) {
                $request->merge(['status' => 'draft']);
            } else {
                // Xác nhận đơn từ đơn nháp sang đơn thường / nhập kho
                // Cập nhật lại ngày giờ tạo đơn theo đúng thời điểm gửi đơn
                $now = \Carbon\Carbon::now('Asia/Ho_Chi_Minh');
                $request->merge(['order_date' => $now->format('Y-m-d H:i:s')]);
                $draftOrder->order_date = $now;
                $draftOrder->created_at = $now;

                // Tính lại hạn giao hàng (deadline) dựa trên ngày giờ chốt đơn mới + số ngày giao
                if ($request->filled('delivery_days') && (float)$request->delivery_days > 0) {
                    $deliveryDays = (float) $request->delivery_days;
                    $fullDays = floor($deliveryDays);
                    $fraction = $deliveryDays - $fullDays;
                    $hours = round($fraction * 24);
                    $deadline = $now->copy()->addDays($fullDays)->addHours($hours);
                    $request->merge(['deadline' => $deadline->format('Y-m-d H:i:s')]);
                }
            }

            $rules = $service->getStoreRules();
            if ($isDraftSave) {
                foreach ($rules as $k => $v) {
                    if (is_string($v) && str_contains($v, 'required')) {
                        $rules[$k] = str_replace(['required|', '|required', 'required'], ['nullable|', '', 'nullable'], $v);
                    }
                }
                if (!$request->filled('customer_name')) {
                    $request->merge(['customer_name' => 'Đơn nháp #' . $draftOrder->id]);
                }
            }

            if ($request->status === 'transferred') {
                return redirect()->back()->with('error', 'Đơn hàng mới tạo cần được Kế toán duyệt trước khi Kỹ thuật duyệt chuyển sản xuất.');
            }

            $request->validate($rules);
            $service->update($request, $draftOrder);

            if (!$isDraftSave) {
                $now = \Carbon\Carbon::now('Asia/Ho_Chi_Minh');
                $draftOrder->created_at = $now;
                $draftOrder->saveQuietly();
            }

            if ($isDraftSave) {
                return redirect()->route('orders.index', ['filter_status' => 'draft'])->with('success', 'Đã lưu đơn nháp thành công.');
            }

            try {
                \App\Services\NotificationService::notifyOrderCreated($draftOrder);
            } catch (\Throwable $e) {
                \Log::error('Notification error on order create: ' . $e->getMessage());
            }

            return redirect()->route('orders.index')->with('success', 'Tạo đơn hàng thành công.');
        } catch (\Illuminate\Database\UniqueConstraintViolationException | \Illuminate\Database\QueryException $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, '1062') || str_contains($msg, 'Duplicate entry') || $e->getCode() == 23000) {
                $code = $request->input('order_code', '');
                return redirect()->back()
                    ->withInput()
                    ->withErrors(['order_code' => "Mã đơn hàng '{$code}' đã tồn tại trong hệ thống. Vui lòng nhập mã khác."])
                    ->with('error', "Mã đơn hàng '{$code}' đã tồn tại trong hệ thống. Vui lòng kiểm tra lại mã đơn.");
            }
            throw $e;
        }
    }

    public function update(Request $request, Order $order)
    {
        try {
            $user = auth()->user();
            if ($user && !$user->canViewAllMarketGroups()) {
                if (!$order->customer || !$order->customer->isAccessibleForOrderBy($user)) {
                    abort(403, 'Bạn không có quyền truy cập đơn hàng này.');
                }
                if ($request->filled('customer_id')) {
                    $targetCust = \App\Models\Customer::find($request->customer_id);
                    if ($targetCust && !$targetCust->isAccessibleForOrderBy($user)) {
                        abort(403, 'Bạn chỉ có thể chọn khách hàng thuộc nhóm thị trường của mình.');
                    }
                }
            }

            if ($order->isLockedForEdit($user)) {
                $msg = 'Đơn hàng đã được Kế toán duyệt (hoặc đã chuyển sản xuất). Vui lòng bấm "Yêu cầu sửa đơn" để gửi Kế toán xác nhận mở sửa.';
                if ($order->isPendingSaleEditApproval()) {
                    $msg = 'Yêu cầu mở sửa đơn hàng đang chờ Kế toán xác nhận.';
                } elseif ($order->status === 'cancelled') {
                    $msg = 'Đơn hàng đã bị hủy, không thể chỉnh sửa.';
                } elseif (in_array($order->status, ['in_production', 'completed'])) {
                    $msg = 'Đơn hàng đang trong quá trình sản xuất hoặc đã hoàn thành, vui lòng gửi yêu cầu mở sửa để Kế toán xác nhận (hoặc liên hệ Admin).';
                }
                return redirect()->route('orders.show', $order)->with('error', $msg);
            }

            $isNhapKho = $this->isRequestNhapKho($request, $order);
            $wasDraftBefore = $order->status === 'draft';
            $wasCancelledBefore = $order->status === 'cancelled';
            $isDraftSave = $request->input('action') === 'draft' || ($request->status === 'draft' && $order->status === 'draft');

            // Xử lý và cấp mã đơn hàng:
            // - Đơn nháp thường (draft): KHÔNG bắt buộc có mã đơn (cho phép để null).
            // - Đơn chính thức hoặc đơn nhập kho: BẮT BUỘC có mã đơn (tự động cấp số thứ tự nếu người dùng để trống).
            // - Đơn nhập kho và đơn thường có chuỗi số và kiểm tra trùng lặp HOÀN TOÀN TÁCH BIỆT NHAU.
            $rawCode = trim((string)$request->input('order_code', ''));

            if ($isDraftSave && !$isNhapKho) {
                // Đơn hàng thường lưu nháp: cho phép để trống mã đơn
                if ($rawCode !== '') {
                    $baseCode = Order::stripDraftOrderCode($rawCode);
                    $baseCode = preg_replace('/[._-]?NK$/i', '', $baseCode);
                    $finalCode = Order::formatDraftOrderCode($baseCode);

                    $candidateCodes = array_values(array_unique(array_filter([
                        $finalCode,
                        $baseCode,
                        $baseCode . '.D',
                        $baseCode . '-D',
                        $baseCode . '_D',
                    ])));

                    $exists = Order::whereIn('order_code', $candidateCodes)
                        ->where('id', '!=', $order->id)
                        ->exists();

                    if ($exists) {
                        return redirect()->back()
                            ->withInput()
                            ->withErrors(['order_code' => "Mã đơn hàng '{$finalCode}' đã tồn tại trong hệ thống (hoặc đang có đơn nháp trùng mã). Vui lòng nhập mã khác."])
                            ->with('error', "Mã đơn hàng '{$finalCode}' đã tồn tại trong hệ thống. Vui lòng nhập mã khác.");
                    }
                } else {
                    $finalCode = null;
                }
            } else {
                if ($rawCode !== '') {
                    if ($isNhapKho) {
                        $baseCode = Order::stripDraftOrderCode($rawCode);
                        $finalCode = Order::formatNhapKhoOrderCode($baseCode);

                        $candidateCodes = array_values(array_unique(array_filter([
                            $finalCode,
                            $finalCode . '.D',
                            $finalCode . '-D',
                            $finalCode . '_D',
                        ])));
                    } else {
                        $baseCode = Order::stripDraftOrderCode($rawCode);
                        $baseCode = preg_replace('/[._-]?NK$/i', '', $baseCode);
                        $finalCode = $baseCode;

                        $candidateCodes = array_values(array_unique(array_filter([
                            $finalCode,
                            $baseCode . '.D',
                            $baseCode . '-D',
                            $baseCode . '_D',
                        ])));
                    }

                    $exists = Order::whereIn('order_code', $candidateCodes)
                        ->where('id', '!=', $order->id)
                        ->exists();

                    if ($exists) {
                        return redirect()->back()
                            ->withInput()
                            ->withErrors(['order_code' => "Mã đơn hàng '{$finalCode}' đã tồn tại trong hệ thống (hoặc đang có đơn nháp trùng mã). Vui lòng nhập mã khác."])
                            ->with('error', "Mã đơn hàng '{$finalCode}' đã tồn tại trong hệ thống. Vui lòng nhập mã khác.");
                    }
                } else {
                    // Nếu trước đó đơn đã có mã chính thức (không phải nháp, không null), giữ lại mã cũ
                    $existingClean = !empty($order->order_code) ? Order::stripDraftOrderCode($order->order_code) : '';
                    if (!empty($existingClean) && !$wasDraftBefore) {
                        $finalCode = $isNhapKho ? Order::formatNhapKhoOrderCode($existingClean) : $existingClean;
                    } else {
                        // Tự động cấp mã chính thức tại thời điểm này
                        if ($isNhapKho) {
                            $finalCode = $this->generateOrderCode(true);
                        } elseif ($order->parent_id && $order->parent) {
                            $finalCode = $this->generateChildOrderCode($order->parent);
                        } else {
                            $finalCode = $this->generateOrderCode(false);
                        }
                    }
                }
            }

            $request->merge(['order_code' => $finalCode]);
            $order->order_code = $finalCode;

            if ($request->filled('supplies_json')) {
                $supplies = json_decode($request->input('supplies_json'), true);
                if (is_array($supplies)) {
                    $supplies = $this->cleanEmptyStrings($supplies);
                    $supplies = $this->sanitizeSuppliesFormulas($supplies);
                    $request->merge(['supplies' => $supplies]);
                }
            } elseif ($request->has('supplies') && is_array($request->supplies)) {
                $supplies = $this->cleanEmptyStrings($request->supplies);
                $request->merge(['supplies' => $supplies]);
            }
            $this->sanitizePaymentDetailsFormulas($request);
            if ($request->has('payment_details') && is_array($request->payment_details)) {
                $filteredDetails = array_values(array_filter($request->payment_details, function ($item) {
                    return is_array($item) && !empty(trim($item['name'] ?? ''));
                }));
                $request->merge(['payment_details' => $filteredDetails]);
            }

            $wasDraftBefore = $order->status === 'draft';
            $isDraftSave = $request->input('action') === 'draft' || ($request->status === 'draft' && $order->status === 'draft');
            if ($isDraftSave) {
                $request->merge(['status' => 'draft']);
            } elseif ($wasDraftBefore) {
                // Xác nhận đơn từ đơn nháp sang đơn thường: Cập nhật lại ngày giờ tạo đơn theo đúng thời điểm gửi đơn
                $now = \Carbon\Carbon::now('Asia/Ho_Chi_Minh');
                $request->merge(['order_date' => $now->format('Y-m-d H:i:s')]);
                $order->order_date = $now;
                $order->created_at = $now;

                // Tính lại hạn giao hàng (deadline) dựa trên ngày giờ chốt đơn mới + số ngày giao
                if ($request->filled('delivery_days') && (float)$request->delivery_days > 0) {
                    $deliveryDays = (float) $request->delivery_days;
                    $fullDays = floor($deliveryDays);
                    $fraction = $deliveryDays - $fullDays;
                    $hours = round($fraction * 24);
                    $deadline = $now->copy()->addDays($fullDays)->addHours($hours);
                    $request->merge(['deadline' => $deadline->format('Y-m-d H:i:s')]);
                }
            }

            $service = $this->serviceFor($request->type ?: $order->type);
            $rules = $service->getUpdateRules();

            if ($isDraftSave) {
                foreach ($rules as $k => $v) {
                    if (is_string($v) && str_contains($v, 'required')) {
                        $rules[$k] = str_replace(['required|', '|required', 'required'], ['nullable|', '', 'nullable'], $v);
                    }
                }
                if (!$request->filled('customer_name')) {
                    $request->merge(['customer_name' => 'Đơn nháp #' . $order->id]);
                }
            }

            if ($request->status === 'transferred') {
                if (!auth()->user()->canApproveTechnicalOrder()) {
                    return redirect()->back()->withInput()->with('error', 'Chỉ tài khoản có vai trò/quyền Kỹ thuật mới được duyệt chuyển sản xuất. Kế toán và các role khác không được duyệt.');
                }
                if (!$order->accountant_approved_by) {
                    return redirect()->back()->withInput()->with('error', 'Đơn hàng cần được Kế toán duyệt trước khi Kỹ thuật duyệt chuyển sản xuất.');
                }
            } elseif ($request->status === 'accountant_approve') {
                if (!auth()->user()->canApproveAccountantOrder()) {
                    return redirect()->back()->withInput()->with('error', 'Chỉ tài khoản có vai trò/quyền Kế toán mới được duyệt đơn hàng.');
                }
            }

            $request->validate($rules);
            $service->update($request, $order);

            if ($wasDraftBefore && !$isDraftSave) {
                $now = \Carbon\Carbon::now('Asia/Ho_Chi_Minh');
                $order->created_at = $now;
                $order->saveQuietly();
            }

            if ($request->status === 'transferred') {
                if (!auth()->user()->canApproveTechnicalOrder()) {
                    return redirect()->back()->with('error', 'Chỉ tài khoản có vai trò/quyền Kỹ thuật mới được duyệt chuyển sản xuất. Kế toán và các role khác không được duyệt.');
                }
                if (!$order->accountant_approved_by) {
                    return redirect()->back()->with('error', 'Đơn hàng cần được Kế toán duyệt trước khi Kỹ thuật duyệt chuyển sản xuất.');
                }
                $order->technical_approved_by = auth()->id();
                $order->technical_approved_at = now();
                $order->status = 'transferred';
                $order->edit_reason = null;
                $order->rejected_by = null;
                $order->rejected_at = null;
                $order->rejected_step = null;
                $order->save();
            } elseif ($request->status === 'accountant_approve') {
                if (!auth()->user()->canApproveAccountantOrder()) {
                    return redirect()->back()->with('error', 'Chỉ tài khoản có vai trò/quyền Kế toán mới được duyệt đơn hàng.');
                }
                $order->accountant_approved_by = auth()->id();
                $order->accountant_approved_at = now();
                if ($order->rejected_step === 'accountant') {
                    $order->rejected_by = null;
                    $order->rejected_at = null;
                    $order->rejected_step = null;
                    $order->edit_reason = null;
                }
                if (!$order->technical_approved_by && $order->status === 'transferred') {
                    $order->status = 'pending';
                }
                $order->save();
            }

            if ($isDraftSave) {
                if ($wasCancelledBefore) {
                    $order->update([
                        'accountant_approved_by' => null,
                        'accountant_approved_at' => null,
                        'technical_approved_by' => null,
                        'technical_approved_at' => null,
                        'edit_reason' => null,
                        'rejected_by' => null,
                        'rejected_at' => null,
                        'rejected_step' => null,
                    ]);
                }
                return redirect()->route('orders.index', ['filter_status' => 'draft'])->with('success', 'Đã lưu đơn nháp thành công.');
            }

            // Nếu đơn hàng trước đó đang trong luồng Kế toán yêu cầu sửa và Sale vừa sửa xong:
            $wasRequestedEdit = !empty($order->edit_reason) || !empty($order->rejected_step);
            if ($wasRequestedEdit) {
                $order->update([
                    'edit_reason' => null,
                    'rejected_by' => null,
                    'rejected_at' => null,
                    'rejected_step' => null,
                    'status' => 'pending',
                    'accountant_approved_by' => null,
                    'accountant_approved_at' => null,
                    'technical_approved_by' => null,
                    'technical_approved_at' => null,
                ]);

                // Bắn thông báo cho Kế toán để duyệt lại
                try {
                    $recipients = \App\Services\NotificationService::getOrderNotificationRecipients($order);
                    \App\Services\NotificationService::createNotification([
                        'sender_id'   => auth()->id(),
                        'type'        => 'order_status_changed',
                        'title'       => "Đơn {$order->order_code} đã sửa xong (Chờ duyệt lại)",
                        'content'     => "Sale vừa chỉnh sửa lại đơn {$order->order_code} theo yêu cầu, vui lòng Kế toán kiểm tra và duyệt lại.",
                        'link'        => route('orders.show', $order),
                        'target_type' => 'order_stakeholders',
                        'target_ids'  => $recipients,
                        'data'        => [
                            'order_id'   => $order->id,
                            'order_code' => $order->order_code,
                            'action'     => 'resubmitted_for_approval',
                        ],
                    ], $recipients);
                } catch (\Throwable $e) {
                    \Log::error('Notification error on order resubmit: ' . $e->getMessage());
                }

                return redirect()->route('orders.show', $order)->with('success', 'Đã lưu chỉnh sửa đơn hàng thành công! Đơn hàng đã được chuyển về trạng thái Chờ duyệt để Kế toán duyệt lại.');
            }

            // Nếu đơn hàng chưa được duyệt đủ 2 cấp mà được chỉnh sửa, đảm bảo trạng thái là 'pending' (Chờ duyệt)
            if ((!$order->accountant_approved_by || !$order->technical_approved_by) && !in_array($order->status, ['draft', 'cancelled'])) {
                if ($order->status !== 'pending') {
                    $order->status = 'pending';
                    $order->saveQuietly();
                }
            }

            try {
                \App\Services\NotificationService::notifyOrderUpdated($order);
            } catch (\Throwable $e) {
                \Log::error('Notification error on order update: ' . $e->getMessage());
            }

            return redirect()->route('orders.index')->with('success', 'Cập nhật đơn hàng thành công.');
        } catch (\Illuminate\Database\UniqueConstraintViolationException | \Illuminate\Database\QueryException $e) {
            $msg = $e->getMessage();
            if (str_contains($msg, '1062') || str_contains($msg, 'Duplicate entry') || $e->getCode() == 23000) {
                $code = $request->input('order_code', '');
                return redirect()->back()
                    ->withInput()
                    ->withErrors(['order_code' => "Mã đơn hàng '{$code}' đã tồn tại trong hệ thống. Vui lòng nhập mã khác."])
                    ->with('error', "Mã đơn hàng '{$code}' đã tồn tại trong hệ thống. Vui lòng kiểm tra lại mã đơn.");
            }
            throw $e;
        }
    }

    public function updateStatus(Request $request, Order $order)
    {
        $request->validate([
            'status' => 'required|string|in:transferred,cancelled,to_draft,request_edit,approve_sale_edit,reject_sale_edit,accountant_approve,accountant_unapprove',
            'edit_reason' => 'required_if:status,request_edit|nullable|string|max:1000',
            'step' => 'nullable|string|in:accountant,technical,sale',
        ]);

        $status = $request->status;
        $currentUser = auth()->user();

        if ($status === 'to_draft') {
            $isAdmin = $currentUser && $currentUser->hasRole('Admin');
            if ($currentUser && !$currentUser->canViewAllMarketGroups()) {
                if (!$order->customer || !$order->customer->isAccessibleForOrderBy($currentUser)) {
                    abort(403, 'Bạn không có quyền truy cập đơn hàng này.');
                }
            }
            if (!$currentUser || (!$currentUser->can('edit order') && $order->created_by !== $currentUser->id && !$isAdmin)) {
                return redirect()->back()->with('error', 'Bạn không có quyền chuyển đơn hàng này vào đơn nháp.');
            }
            if ($order->status !== 'cancelled') {
                return redirect()->back()->with('error', 'Chỉ đơn hàng đã hủy mới có thể chuyển trực tiếp về đơn nháp.');
            }

            if (!empty($order->order_code) && !$order->isNhapKho()) {
                $draftCode = \App\Models\Order::formatDraftOrderCode(\App\Models\Order::stripDraftOrderCode($order->order_code));
                $conflict = Order::where('order_code', $draftCode)->where('id', '!=', $order->id)->exists();
                if (!$conflict) {
                    $order->order_code = $draftCode;
                }
            }

            $order->status = 'draft';
            $order->accountant_approved_by = null;
            $order->accountant_approved_at = null;
            $order->technical_approved_by = null;
            $order->technical_approved_at = null;
            $order->edit_reason = null;
            $order->rejected_by = null;
            $order->rejected_at = null;
            $order->rejected_step = null;
            $order->save();

            return redirect()->back()->with('success', "Đã chuyển đơn hàng {$order->order_code} vào Đơn nháp thành công.");
        }

        if ($status === 'accountant_approve') {
            if (!$currentUser || !$currentUser->canApproveAccountantOrder()) {
                return redirect()->back()->with('error', 'Chỉ người dùng có quyền/vai trò Kế toán mới được duyệt ở bước Kế toán. Kỹ thuật và các role khác không được phép duyệt.');
            }
            if (in_array($order->status, ['completed', 'cancelled'])) {
                return redirect()->back()->with('error', 'Trạng thái đơn hàng không hợp lệ để kế toán duyệt.');
            }
            $order->accountant_approved_by = auth()->id();
            $order->accountant_approved_at = now();
            // Nếu trước đó có yêu cầu sửa ở bước kế toán thì xoá vết từ chối đó
            if ($order->rejected_step === 'accountant') {
                $order->rejected_by = null;
                $order->rejected_at = null;
                $order->rejected_step = null;
                $order->edit_reason = null;
            }
            // Đảm bảo không bị tự động xác nhận kỹ thuật và status chưa chuyển sản xuất
            if (!$order->technical_approved_by) {
                $order->status = 'pending';
            }
            $order->save();
            try {
                \App\Services\NotificationService::notifyOrderStatusChanged($order, 'accountant_approve');
            } catch (\Throwable $e) {}
            return redirect()->back()->with('success', 'Kế toán đã duyệt đơn hàng ' . $order->order_code);
        }

        if ($status === 'accountant_unapprove') {
            if (!$currentUser || !$currentUser->canApproveAccountantOrder()) {
                return redirect()->back()->with('error', 'Chỉ người dùng có quyền/vai trò Kế toán mới được hủy duyệt kế toán.');
            }
            if ($order->status === 'transferred' || in_array($order->status, ['in_production', 'completed']) || $order->technical_approved_by) {
                return redirect()->back()->with('error', 'Đơn hàng đã được duyệt chuyển sản xuất, không thể huỷ duyệt kế toán.');
            }
            $order->accountant_approved_by = null;
            $order->accountant_approved_at = null;
            $order->save();
            try {
                \App\Services\NotificationService::notifyOrderStatusChanged($order, 'accountant_unapprove');
            } catch (\Throwable $e) {}
            return redirect()->back()->with('success', 'Đã huỷ duyệt kế toán cho đơn hàng ' . $order->order_code);
        }

        if ($status === 'request_edit') {
            $step = $request->input('step', 'accountant');
            $isAdmin = $currentUser && $currentUser->hasRole('Admin');

            if ($order->status === 'cancelled') {
                return redirect()->back()->with('error', 'Không thể yêu cầu sửa đơn hàng đã bị hủy.');
            }

            $reason = trim($request->edit_reason ?? '');
            if (empty($reason)) {
                return redirect()->back()->with('error', 'Vui lòng nhập lý do yêu cầu sửa đơn hàng.');
            }

            if ($step === 'sale') {
                if ($currentUser && !$currentUser->canViewAllMarketGroups()) {
                    if (!$order->customer || !$order->customer->isAccessibleForOrderBy($currentUser)) {
                        abort(403, 'Bạn không có quyền truy cập đơn hàng này.');
                    }
                }
                $canRequestAsSale = $currentUser && ($currentUser->can('edit order') || $order->created_by === $currentUser->id || $isAdmin);
                if (!$canRequestAsSale) {
                    return redirect()->back()->with('error', 'Bạn không có quyền gửi yêu cầu sửa đơn hàng này.');
                }
                if ($order->status === 'draft') {
                    return redirect()->back()->with('error', 'Đơn nháp có thể chỉnh sửa trực tiếp, không cần gửi yêu cầu.');
                }

                // Giữ nguyên trạng thái & chữ ký duyệt hiện tại cho đến khi Kế toán xác nhận mở sửa
                $order->edit_reason = $reason;
                $order->rejected_by = $currentUser->id;
                $order->rejected_at = now();
                $order->rejected_step = 'sale_pending';
                $order->save();

                try {
                    \App\Services\NotificationService::notifyOrderStatusChanged($order, 'sale_request_edit', $reason);
                } catch (\Throwable $e) {}

                return redirect()->back()->with('success', "Đã gửi yêu cầu mở sửa đơn hàng {$order->order_code} tới Kế toán. Vui lòng chờ Kế toán xác nhận.");
            }

            if ($step !== 'accountant' || (!$currentUser || (!$currentUser->canApproveAccountantOrder() && !$isAdmin))) {
                return redirect()->back()->with('error', 'Chỉ có Kế toán mới được quyền thu hồi duyệt và yêu cầu sửa đơn hàng.');
            }

            $order->status = 'pending';
            $order->edit_reason = $reason;
            $order->rejected_by = auth()->id();
            $order->rejected_at = now();
            $order->rejected_step = $step;

            // Thu hồi duyệt cả 2 cấp để mở khóa hoàn toàn cho Sale sửa và đảm bảo quy trình duyệt lại từ đầu
            $order->accountant_approved_by = null;
            $order->accountant_approved_at = null;
            $order->technical_approved_by = null;
            $order->technical_approved_at = null;

            $order->save();
            try {
                \App\Services\NotificationService::notifyOrderStatusChanged($order, 'request_edit', $reason);
            } catch (\Throwable $e) {}

            return redirect()->back()->with('success', "[Kế toán] Đã gửi yêu cầu sửa đơn hàng {$order->order_code} thành công. Đơn hàng đã được mở khóa để chỉnh sửa.");
        }

        if ($status === 'approve_sale_edit') {
            $isAdmin = $currentUser && $currentUser->hasRole('Admin');
            if (!$currentUser || (!$currentUser->canApproveAccountantOrder() && !$isAdmin)) {
                return redirect()->back()->with('error', 'Chỉ Kế toán mới có quyền xác nhận mở sửa đơn hàng.');
            }
            if (!$order->isPendingSaleEditApproval()) {
                return redirect()->back()->with('error', 'Đơn hàng hiện không có yêu cầu mở sửa nào đang chờ xác nhận.');
            }

            $order->status = 'pending';
            $order->rejected_step = 'sale_approved';
            $order->accountant_approved_by = null;
            $order->accountant_approved_at = null;
            $order->technical_approved_by = null;
            $order->technical_approved_at = null;
            $order->save();

            try {
                \App\Services\NotificationService::notifyOrderStatusChanged($order, 'approve_sale_edit', $order->edit_reason);
            } catch (\Throwable $e) {}

            return redirect()->back()->with('success', "Đã xác nhận mở sửa đơn hàng {$order->order_code}. Sale có thể chỉnh sửa ngay bây giờ.");
        }

        if ($status === 'reject_sale_edit') {
            $isAdmin = $currentUser && $currentUser->hasRole('Admin');
            if (!$currentUser || (!$currentUser->canApproveAccountantOrder() && !$isAdmin)) {
                return redirect()->back()->with('error', 'Chỉ Kế toán mới có quyền từ chối yêu cầu mở sửa đơn hàng.');
            }
            if (!$order->isPendingSaleEditApproval()) {
                return redirect()->back()->with('error', 'Đơn hàng hiện không có yêu cầu mở sửa nào đang chờ xác nhận.');
            }

            $saleReason = $order->edit_reason;
            $order->edit_reason = null;
            $order->rejected_by = null;
            $order->rejected_at = null;
            $order->rejected_step = null;
            $order->save();

            try {
                \App\Services\NotificationService::notifyOrderStatusChanged($order, 'reject_sale_edit', $saleReason);
            } catch (\Throwable $e) {}

            return redirect()->back()->with('success', "Đã từ chối yêu cầu mở sửa đơn hàng {$order->order_code}.");
        }

        if ($status === 'transferred') {
            if (!$currentUser || !$currentUser->canApproveTechnicalOrder()) {
                return redirect()->back()->with('error', 'Chỉ người dùng có quyền/vai trò Kỹ thuật mới được duyệt chuyển sản xuất. Kế toán và các role khác không được phép duyệt.');
            }
            if (in_array($order->status, ['completed', 'cancelled'])) {
                return redirect()->back()->with('error', 'Trạng thái đơn hàng không hợp lệ để chuyển sản xuất.');
            }
            // Kỹ thuật duyệt & Chuyển sản xuất: Bắt buộc Kế toán phải duyệt trước
            if (!$order->accountant_approved_by) {
                return redirect()->back()->with('error', 'Đơn hàng cần được Kế toán duyệt trước khi Kỹ thuật duyệt chuyển sản xuất.');
            }
            $order->technical_approved_by = auth()->id();
            $order->technical_approved_at = now();
            $order->status = 'transferred';
            $order->edit_reason = null;
            $order->rejected_by = null;
            $order->rejected_at = null;
            $order->rejected_step = null;
            $order->save();
            try {
                \App\Services\NotificationService::notifyOrderStatusChanged($order, 'transferred');
            } catch (\Throwable $e) {}
            return redirect()->back()->with('success', 'Kỹ thuật đã duyệt & Chuyển sản xuất thành công đơn hàng ' . $order->order_code);
        }

        if ($status === 'cancelled') {
            if ($order->status === 'cancelled') {
                return redirect()->back()->with('error', 'Đơn hàng đã bị hủy trước đó.');
            }
            if ($order->status === 'completed') {
                return redirect()->back()->with('error', 'Đơn hàng đã hoàn thành sản xuất, không thể hủy để đảm bảo đúng công nợ.');
            }
            $order->status = 'cancelled';
            $order->save();

            $existingReceipt = \App\Models\InventoryReceipt::where('order_id', $order->id)->first();
            if ($existingReceipt) {
                app(\App\Services\InventoryService::class)->deleteReceipt($existingReceipt);
            }
            $existingIssue = \App\Models\InventoryIssue::where('order_id', $order->id)->first();
            if ($existingIssue) {
                app(\App\Services\InventoryService::class)->deleteIssue($existingIssue);
            }
            try {
                \App\Services\NotificationService::notifyOrderStatusChanged($order, 'cancelled');
            } catch (\Throwable $e) {}
            return redirect()->back()->with('success', 'Hủy thành công đơn hàng ' . $order->order_code);
        }

        return redirect()->back()->with('error', 'Thao tác không hợp lệ.');
    }

    /**
     * Chuyển nhanh loại đơn hàng ngay trên bảng danh sách đơn.
     */
    public function updateType(Request $request, Order $order)
    {
        $user = auth()->user();
        if ($user && !$user->canViewAllMarketGroups()) {
            if (!$order->customer || !$order->customer->isAccessibleForOrderBy($user)) {
                return response()->json(['success' => false, 'message' => 'Bạn không có quyền thao tác đơn hàng này.'], 403);
            }
        }

        if ($order->isLockedForEdit($user)) {
            return response()->json([
                'success' => false,
                'message' => 'Đơn hàng đang bị khóa chỉnh sửa hoặc đã duyệt/hoàn thành.',
            ], 403);
        }

        if ($order->relation_type === 'rework') {
            return response()->json([
                'success' => false,
                'message' => 'Đơn sửa tấm không hỗ trợ đổi loại đơn.',
            ], 422);
        }

        $validated = $request->validate([
            'type' => 'required|string|in:acrylic,glass,min_late,min_late_bm,Flywood,lic',
        ]);

        $newType = $validated['type'];
        $oldType = (string) ($order->type ?? 'acrylic');

        $typeMeta = [
            'acrylic'     => ['label' => 'Acrylic', 'class' => 'bg-primary-100 text-primary-600 border border-primary-200'],
            'min_late'    => ['label' => 'Min-Late', 'class' => 'bg-warning-100 text-warning-600 border border-warning-200'],
            'min_late_bm' => ['label' => 'Min-Late BM', 'class' => 'bg-teal-100 text-teal-700 border border-teal-300'],
            'glass'       => ['label' => 'Glass', 'class' => 'bg-info-100 text-info-600 border border-info-200'],
            'Flywood'     => ['label' => 'Flywood', 'class' => 'bg-amber-100 text-amber-700 border border-amber-300'],
            'lic'         => ['label' => 'Gia công lic', 'class' => 'bg-purple-100 text-purple-700 border border-purple-300'],
        ];

        $meta = $typeMeta[$newType] ?? ['label' => $newType, 'class' => 'bg-neutral-100 text-neutral-600'];

        if ($newType === $oldType) {
            return response()->json([
                'success'       => true,
                'message'       => 'Loại đơn không thay đổi.',
                'type'          => $newType,
                'label'         => $meta['label'],
                'badge_class'   => $meta['class'],
                'reload_needed' => false,
            ]);
        }

        DB::transaction(function () use ($order, $newType, $oldType) {
            // Chỉ đổi loại đơn ($order->type), KHÔNG chuyển/xóa cấu trúc bảng vật tư hay mất dữ liệu chi tiết.
            // Khóa sẵn supply_type cho các block vật tư chưa có nhãn để bảng/chi tiết/diện tích vẫn đọc đúng loại cũ.
            $order->load(['supplies.items', 'supplies.minLateItems', 'supplies.glassItems']);
            foreach ($order->supplies as $supply) {
                if (empty($supply->supply_type)) {
                    $supply->supply_type = $supply->resolveSupplyType($oldType);
                    $supply->save();
                }
            }

            $order->type = $newType;
            $order->save();
        });

        return response()->json([
            'success'       => true,
            'message'       => "Đã chuyển đơn {$order->order_code} sang loại {$meta['label']}.",
            'type'          => $newType,
            'label'         => $meta['label'],
            'badge_class'   => $meta['class'],
            'reload_needed' => false,
        ]);
    }

    private function resolveOrderStorageGroup(string $type): string
    {
        $lower = strtolower($type);
        if (in_array($lower, ['min_late', 'min_late_bm', 'flywood', 'plywood', 'lic'], true)) {
            return 'min_late';
        }
        if ($lower === 'glass') {
            return 'glass';
        }
        return 'acrylic';
    }

    private function migrateOrderSuppliesBetweenGroups(Order $order, string $sourceGroup, string $targetGroup): void
    {
        $groupConfig = [
            'acrylic' => [
                'relation'   => 'items',
                'code_class' => \App\Models\AcrylicOrderItemCode::class,
                'fk'         => 'acrylic_order_item_id',
            ],
            'min_late' => [
                'relation'   => 'minLateItems',
                'code_class' => \App\Models\MinLateOrderItemCode::class,
                'fk'         => 'min_late_order_item_id',
            ],
            'glass' => [
                'relation'   => 'glassItems',
                'code_class' => \App\Models\GlassOrderItemCode::class,
                'fk'         => 'glass_order_item_id',
            ],
        ];

        $src = $groupConfig[$sourceGroup];
        $dst = $groupConfig[$targetGroup];

        $order->load(['supplies.items.codes', 'supplies.minLateItems.codes', 'supplies.glassItems.codes']);

        foreach ($order->supplies as $supply) {
            $actualSrcKey = $sourceGroup;
            if ($supply->{$src['relation']}->isEmpty()) {
                if ($supply->items->isNotEmpty()) {
                    $actualSrcKey = 'acrylic';
                } elseif ($supply->minLateItems->isNotEmpty()) {
                    $actualSrcKey = 'min_late';
                } elseif ($supply->glassItems->isNotEmpty()) {
                    $actualSrcKey = 'glass';
                }
            }

            if ($actualSrcKey === $targetGroup) {
                if ($supply->supply_type !== $targetGroup) {
                    $supply->supply_type = $targetGroup;
                    $supply->save();
                }
                continue;
            }

            $srcCfg = $groupConfig[$actualSrcKey];
            $sourceItems = $supply->{$srcCfg['relation']};

            foreach ($sourceItems as $srcItem) {
                $sizeArr = is_array($srcItem->size ?? null)
                    ? $srcItem->size
                    : (is_string($srcItem->size ?? null) ? (json_decode($srcItem->size, true) ?? []) : []);

                $name = $srcItem->product_name ?? $srcItem->name ?? 'Sản phẩm';
                $height = $srcItem->height ?? $sizeArr['height'] ?? $sizeArr['dai'] ?? null;
                $width = $srcItem->width ?? $sizeArr['width'] ?? $sizeArr['rong'] ?? null;
                $qty = max(1, (int) ($srcItem->wing_quantity ?? $srcItem->quantity ?? 1));
                $direction = $srcItem->grain_direction ?? $srcItem->direction ?? $srcItem->wing_opening_direction ?? null;

                $hFloat = $height !== null ? (float) $height : 0.0;
                $wFloat = $width !== null ? (float) $width : 0.0;

                $dstItem = null;
                if ($targetGroup === 'acrylic') {
                    $isNarrowDim = ($wFloat > 0 && $wFloat <= 55) || ($hFloat > 0 && $hFloat <= 55);
                    $longDim = max($hFloat, $wFloat);
                    $wingArea = $srcItem->wing_area ?? $srcItem->area_m2 ?? ((!$isNarrowDim && $hFloat > 0 && $wFloat > 0) ? round(($hFloat * $wFloat * $qty) / 1000000, 4) : null);
                    $moldingLength = $srcItem->molding_length ?? (($isNarrowDim && $longDim > 0) ? round(($longDim * $qty) / 1000, 4) : null);
                    $srcUnitPrice = (float) ($srcItem->unit_price ?? 0);
                    $srcTotalPrice = (float) ($srcItem->total_price ?? 0);
                    if ($srcTotalPrice <= 0 && $srcUnitPrice > 0 && ((float) ($wingArea ?? 0) + (float) ($moldingLength ?? 0)) > 0) {
                        $srcTotalPrice = round(((float) ($wingArea ?? 0) + (float) ($moldingLength ?? 0)) * $srcUnitPrice);
                    }

                    $dstItem = \App\Models\AcrylicOrderItem::create([
                        'order_supply_id' => $supply->id,
                        'product_name'    => $name,
                        'thickness'       => $srcItem->thickness,
                        'height'          => $height !== null ? (float) $height : null,
                        'width'           => $width !== null ? (float) $width : null,
                        'grain_direction' => ($direction !== null && trim((string) $direction) !== '') ? (string) $direction : '0',
                        'quantity'        => $qty,
                        'wing_area'       => $wingArea,
                        'molding_length'  => $moldingLength,
                        'unit_price'      => $srcUnitPrice,
                        'total_price'     => $srcTotalPrice,
                        'notes'           => $srcItem->notes,
                        'bevel'           => $srcItem->bevel ?? null,
                        'formula'         => $srcItem->formula ?? null,
                        'old_size'        => $srcItem->old_size ?? null,
                    ]);
                } elseif ($targetGroup === 'min_late') {
                    $dstItem = \App\Models\MinLateOrderItem::create([
                        'order_supply_id' => $supply->id,
                        'name'            => $name,
                        'thickness'       => $srcItem->thickness,
                        'size'            => ['height' => $height, 'width' => $width],
                        'quantity'        => $qty,
                        'bevel'           => $srcItem->bevel ?? null,
                        'direction'       => $direction,
                        'notes'           => $srcItem->notes,
                        'formula'         => $srcItem->formula ?? null,
                        'old_size'        => $srcItem->old_size ?? null,
                    ]);
                } else {
                    $areaM2 = $srcItem->area_m2 ?? $srcItem->wing_area ?? (($hFloat > 0 && $wFloat > 0) ? round(($hFloat * $wFloat * $qty) / 1000000, 4) : 0);
                    $srcUnitPrice = (float) ($srcItem->unit_price ?? 0);
                    $srcTotalPrice = (float) ($srcItem->total_price ?? 0);
                    if ($srcTotalPrice <= 0 && $srcUnitPrice > 0 && (float) $areaM2 > 0) {
                        $srcTotalPrice = round((float) $areaM2 * $srcUnitPrice);
                    }
                    $dstItem = \App\Models\GlassOrderItem::create([
                        'order_supply_id'        => $supply->id,
                        'product_name'           => $name,
                        'thickness'              => $srcItem->thickness,
                        'wing_opening_direction' => $direction,
                        'height'                 => $height !== null ? (float) $height : null,
                        'width'                  => $width !== null ? (float) $width : null,
                        'wing_quantity'          => $qty,
                        'area_m2'                => (float) $areaM2,
                        'unit_price'             => $srcUnitPrice,
                        'total_price'            => $srcTotalPrice,
                        'notes'                  => $srcItem->notes,
                        'formula'                => $srcItem->formula ?? null,
                        'old_size'               => $srcItem->old_size ?? null,
                    ]);
                }

                $codes = $srcItem->codes ?? collect();
                if ($codes->isNotEmpty() && $dstItem) {
                    $productIds = [];
                    foreach ($codes as $code) {
                        $productIds[] = $code->product_id;
                        $dst['code_class']::create([
                            $dst['fk']   => $dstItem->id,
                            'product_id' => $code->product_id,
                            'status'     => $code->status,
                        ]);
                    }
                    \App\Models\PackingPackageItem::where('item_code_type', $srcCfg['code_class'])
                        ->whereIn('item_code_id', $productIds)
                        ->update(['item_code_type' => $dst['code_class']]);
                }

                $srcItem->codes()->delete();
                $srcItem->delete();
            }

            if ($supply->supply_type !== $targetGroup) {
                $supply->supply_type = $targetGroup;
                $supply->save();
            }
        }
    }

    public function destroy(Request $request, Order $order)
    {
        $user = auth()->user();
        if ($user && !$user->canViewAllMarketGroups()) {
            if (!$order->customer || !$order->customer->isAccessibleForOrderBy($user)) {
                abort(403, 'Bạn không có quyền truy cập đơn hàng này.');
            }
        }

        $existingReceipt = \App\Models\InventoryReceipt::where('order_id', $order->id)->first();
        if ($existingReceipt) {
            app(\App\Services\InventoryService::class)->deleteReceipt($existingReceipt);
        }
        $existingIssue = \App\Models\InventoryIssue::where('order_id', $order->id)->first();
        if ($existingIssue) {
            app(\App\Services\InventoryService::class)->deleteIssue($existingIssue);
        }

        $order->delete();
        return redirect()
            ->route('orders.index', $request->only([
                'search',
                'per_page',
                'filter_order_code',
                'filter_customer_name',
                'filter_status',
            ]))
            ->with('success', 'Xóa đơn hàng thành công.');
    }

    public function bulkDestroy(Request $request)
    {
        $validated = $request->validate([
            'order_ids' => 'required|array|min:1',
            'order_ids.*' => 'integer|distinct|exists:orders,id',
        ]);

        $orderIds = array_values(array_unique($validated['order_ids']));

        $deletedCount = DB::transaction(function () use ($orderIds) {
            $orders = Order::whereIn('id', $orderIds)->get();
            $deletedCount = 0;

            foreach ($orders as $order) {
                $existingReceipt = \App\Models\InventoryReceipt::where('order_id', $order->id)->first();
        if ($existingReceipt) {
            app(\App\Services\InventoryService::class)->deleteReceipt($existingReceipt);
        }
        $existingIssue = \App\Models\InventoryIssue::where('order_id', $order->id)->first();
        if ($existingIssue) {
            app(\App\Services\InventoryService::class)->deleteIssue($existingIssue);
        }

        $order->delete();
                $deletedCount++;
            }

            return $deletedCount;
        });

        return redirect()
            ->route('orders.index', $request->only([
                'search',
                'per_page',
                'filter_order_code',
                'filter_customer_name',
                'filter_status',
            ]))
            ->with('success', "Xóa {$deletedCount} đơn hàng thành công.");
    }

    public function productionStats(Order $order)
    {
        // Cho phép xem tiến độ nếu đơn đã được chuyển sang sản xuất
        if (in_array($order->status, ['draft', 'cancelled'])) {
            return response()->json([
                'success' => false,
                'message' => 'Đơn hàng chưa chuyển sang sản xuất.',
                'data' => []
            ]);
        }

        $order->load(['supplies.items.codes', 'supplies.minLateItems.codes', 'supplies.glassItems.codes']);
        $stats = [];

        $today = now()->format('Y-m-d');
        $day2Date = $today; // Hôm nay là ngày 2
        $day1Date = now()->subDay()->format('Y-m-d'); // Hôm qua là ngày 1

        foreach ($order->supplies as $supply) {
            $day1Count = 0;
            $day2Count = 0;
            $inProductionCount = 0;
            $totalCount = 0;
            $cncCount = 0;
            $completedTotalCount = 0;

            $supplyType = $supply->resolveSupplyType($order->type);
            if ($supplyType === 'glass') {
                $items = $supply->glassItems;
                $totalCount = $items->sum('wing_quantity') ?: $items->sum('quantity');
                $cncCount = $totalCount;
            } elseif ($supplyType === 'min_late') {
                $items = $supply->minLateItems;
                $totalCount = $items->sum('quantity');
                $cncCount = $items->where('cnc', 1)->sum('quantity');
            } else {
                $items = $supply->items;
                $totalCount = $items->sum('quantity');
                $cncCount = $items->filter(fn($i) => !empty($i->vertical_grain_cnc))->sum('quantity');
            }

            foreach ($items as $item) {
                foreach ($item->codes as $code) {
                    $statusLogs = $code->status ?? [];
                    if (is_string($statusLogs)) {
                        $statusLogs = json_decode($statusLogs, true) ?? [];
                    }

                    $completedTime = null;
                    $hasStarted = false;
                    foreach ($statusLogs as $log) {
                        $action = mb_strtolower($log['action'] ?? '');
                        if ($action === 'hoàn thành qc' || $action === 'hoàn thành làm đẹp') {
                            $completedTime = $log['time'] ?? null;
                        }
                        // Chỉ tính là đang sản xuất khi đã thực sự quét vào các công đoạn gia công
                        if (
                            str_contains($action, 'ép') ||
                            str_contains($action, 'cnc') ||
                            str_contains($action, 'dán cạnh') ||
                            str_contains($action, 'làm đẹp') ||
                            str_contains($action, 'lỗi')
                        ) {
                            $hasStarted = true;
                        }
                    }

                    if ($completedTime) {
                        $completedTotalCount++;
                        $completedDate = date('Y-m-d', strtotime($completedTime));
                        if ($completedDate === $day1Date) {
                            $day1Count++;
                        } elseif ($completedDate === $day2Date) {
                            $day2Count++;
                        }
                    } elseif ($hasStarted) {
                        $inProductionCount++;
                    }
                }
            }

            $remainingCount = max(0, $totalCount - $completedTotalCount);

            $stats[] = [
                'order_supply_code' => $supply->order_supply_code,
                'supply_name' => $supply->supply_name,
                'total_count' => $totalCount,
                'cnc_count' => $cncCount,
                'day1_count' => $day1Count,
                'in_production_count' => $inProductionCount,
                'day2_count' => $day2Count,
                'remaining_count' => $remainingCount,
            ];
        }

        return response()->json([
            'success' => true,
            'data' => $stats,
            'order_info' => [
                'order_date' => $order->order_date ? \Carbon\Carbon::parse($order->order_date)->format('Y-m-d H:i:s') : '—',
                'delivery_days' => $order->delivery_days ?? '—',
                'deadline' => $order->deadline ? \Carbon\Carbon::parse($order->deadline)->format('Y-m-d H:i:s') : '—',
            ]
        ]);
    }

    public function serveImage($filename)
    {
        if (str_contains($filename, '..')) abort(403);

        $filePath = 'anh-don-hang/' . $filename;
        
        if (!Storage::disk('private')->exists($filePath)) {
            abort(404);
        }

        $path     = storage_path('app/private/' . $filePath);
        $mimeType = Storage::disk('private')->mimeType($filePath);

        return response()->file($path, [
            'Content-Type'        => $mimeType,
            'Content-Disposition' => 'inline; filename="' . basename($filename) . '"',
        ]);
    }

    public function discardDraft(Request $request)
    {
        $id = $request->input('draft_order_id');
        if (!$id) return response()->json(['ok' => false], 400);

        $draft = Order::where('status', 'draft')->find($id);
        if ($draft) {
            $draft->delete();
        }

        return response()->json(['ok' => true]);
    }

    protected function isRequestNhapKho(Request $request, ?Order $order = null): bool
    {
        if ($request->filled('customer_id')) {
            $cust = \App\Models\Customer::find($request->customer_id);
            if ($cust && (
                in_array(strtoupper($cust->customer_code ?? ''), ['NK', 'NHAPKHO'], true) ||
                in_array(mb_strtolower(trim($cust->name ?? '')), ['nhập kho', 'nhap kho'], true)
            )) {
                return true;
            }
        }
        $cName = mb_strtolower(trim((string)$request->input('customer_name', '')));
        if (in_array($cName, ['nhập kho', 'nhap kho'], true)) {
            return true;
        }
        if ($order && $order->isNhapKho()) {
            return true;
        }
        $code = trim((string)$request->input('order_code', ''));
        if ($code !== '' && preg_match('/[._-]?NK$/i', $code)) {
            return true;
        }
        return false;
    }

    private function generateOrderCode(bool $isNhapKho = false): string
    {
        $yearPrefix = now()->format('y'); // '26'
        $prefix = $yearPrefix . '.';

        $orders = Order::whereNotNull('order_code')
            ->where('order_code', '!=', '')
            ->lockForUpdate()
            ->pluck('order_code');

        $maxNumber = 0;

        if ($isNhapKho) {
            // === ĐƠN NHẬP KHO: Dãy số riêng biệt, có hậu tố .NK (VD: 26.100.NK -> 26.101.NK) ===
            foreach ($orders as $code) {
                $code = trim((string)$code);
                // Chỉ xét các mã đơn có chứa NK
                if (!preg_match('/[._-]?NK([._-]?D)?$/i', $code)) {
                    continue;
                }

                // Gỡ bỏ hậu tố D và NK
                $clean = preg_replace('/([._-](NK|D))+$/i', '', $code);

                // 1. Dạng 26.100 hoặc 26_100
                if (preg_match('/^' . preg_quote($yearPrefix, '/') . '[._](\d+)$/', $clean, $matches)) {
                    $num = intval($matches[1]);
                    if ($num > $maxNumber) {
                        $maxNumber = $num;
                    }
                }
                // 2. Dạng số nguyên thuần túy (VD: 100)
                elseif (preg_match('/^\d+$/', $clean)) {
                    $num = intval($clean);
                    if ($num > $maxNumber) {
                        $maxNumber = $num;
                    }
                }
            }

            return $prefix . ($maxNumber + 1) . '.NK';
        } else {
            // === ĐƠN THƯỜNG: Dãy số riêng biệt, KHÔNG có hậu tố .NK (VD: 26.5011 -> 26.5012) ===
            foreach ($orders as $code) {
                $code = trim((string)$code);
                // Bỏ qua các mã đơn nhập kho có hậu tố NK để không chiếm số thứ tự của đơn hàng thường
                if (preg_match('/[._-]?NK([._-]?D)?$/i', $code)) {
                    continue;
                }

                // Gỡ bỏ hậu tố D của đơn nháp nếu có để tính đúng số thứ tự
                $baseCode = preg_replace('/([._-]?D)+$/i', '', $code);

                // 1. Dạng 26.5178 hoặc 26.1 hoặc 26_5178
                if (preg_match('/^' . preg_quote($yearPrefix, '/') . '[._](\d+)$/', $baseCode, $matches)) {
                    $num = intval($matches[1]);
                    if ($num > $maxNumber) {
                        $maxNumber = $num;
                    }
                }
                // 2. Dạng số nguyên thuần túy (VD: người dùng nhập trực tiếp 5178)
                elseif (preg_match('/^\d+$/', $baseCode)) {
                    $num = intval($baseCode);
                    if ($num > $maxNumber) {
                        $maxNumber = $num;
                    }
                }
                // 3. Dạng đơn con của năm hiện tại (VD: 26.5178.1 -> lấy 5178)
                elseif (preg_match('/^' . preg_quote($yearPrefix, '/') . '[._](\d+)\./', $baseCode, $matches)) {
                    $num = intval($matches[1]);
                    if ($num > $maxNumber) {
                        $maxNumber = $num;
                    }
                }
            }

            return $prefix . ($maxNumber + 1);
        }
    }

    private function generateChildOrderCode(Order $parentOrder): string
    {
        $parentCode = Order::stripDraftOrderCode(trim((string)$parentOrder->order_code));
        if ($parentCode === '') {
            return $this->generateOrderCode();
        }

        // Tìm tất cả các đơn con của đơn cha này
        $existingCodes = Order::where(function ($q) use ($parentOrder, $parentCode) {
                $q->where('parent_id', $parentOrder->id)
                  ->orWhere('order_code', 'like', $parentCode . '.%');
            })
            ->lockForUpdate()
            ->pluck('order_code');

        $maxSuffix = 0;
        foreach ($existingCodes as $code) {
            $cleanChild = Order::stripDraftOrderCode(trim((string)$code));
            if (preg_match('/^' . preg_quote($parentCode, '/') . '\.(\d+)$/', $cleanChild, $matches)) {
                $num = intval($matches[1]);
                if ($num > $maxSuffix) {
                    $maxSuffix = $num;
                }
            }
        }

        return $parentCode . '.' . ($maxSuffix + 1);
    }

    private function createDraftOrder(string $type, ?string $relationType = null, ?Order $parentOrder = null): Order
    {
        return DB::transaction(function () use ($type, $relationType, $parentOrder) {
            return Order::create([
                'order_code' => null, // Đơn nháp ban đầu không cấp mã đơn, chỉ cấp khi lên đơn chính thức hoặc nhập kho
                'parent_id' => $parentOrder?->id,
                'type' => $type,
                'relation_type' => $relationType,
                'customer_id' => $parentOrder?->customer_id,
                'customer_name' => $parentOrder?->customer_name ?? '',
                'phone' => $parentOrder?->phone,
                'address' => $parentOrder?->address,
                'total_amount' => 0,
                'status' => 'draft',
            ]);
        });
    }

    private function serviceFor(?string $type)
    {
        $norm = strtolower(trim($type ?? ''));
        return match ($norm) {
            'min_late', 'min_late_bm', 'flywood', 'lic' => $this->minLateOrderService,
            'glass' => $this->glassOrderService,
            'service' => $this->serviceOrderService,
            default => $this->acrylicOrderService,
        };
    }

    /**
     * Recursively convert empty string elements to null in request arrays.
     */
    protected function evaluateFormulaString($expr, array $columnTotals = [])
    {
        if (!is_string($expr)) return $expr;
        $expr = trim($expr);
        if (str_starts_with($expr, '=')) {
            $expr = trim(substr($expr, 1));
        }
        $expr = preg_replace('/(\d+),(\d+)/', '$1.$2', $expr);
        if (!empty($columnTotals)) {
            $expr = preg_replace_callback('/\b([A-Za-z])\b/', function ($matches) use ($columnTotals) {
                $letter = strtoupper($matches[1]);
                return isset($columnTotals[$letter]) ? $columnTotals[$letter] : 0;
            }, $expr);
        }
        if (!preg_match('/^[\d+\-*\/().\s]+$/', $expr)) {
            return null;
        }
        try {
            $res = eval("return ($expr);");
            return is_numeric($res) ? round((float)$res, 6) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function computeOrderColumnTotalsFromRequest(Request $request): array
    {
        $totals = [];
        $supplies = $request->input('supplies', []);
        if (!is_array($supplies)) return $totals;

        $cleanNum = function($v) {
            if ($v === null || $v === '') return 0.0;
            if (is_numeric($v)) return (float)$v;
            if (is_string($v)) {
                $s = trim($v);
                if (substr_count($s, '.') > 1) {
                    $s = str_replace('.', '', $s);
                } elseif (substr_count($s, '.') === 1) {
                    $parts = explode('.', $s);
                    if (strlen($parts[1]) === 3 && (intval($parts[0]) >= 10 || $parts[1] === '000')) {
                        $s = str_replace('.', '', $s);
                    }
                }
                return (float)str_replace(',', '.', $s);
            }
            return 0.0;
        };

        foreach ($supplies as $supply) {
            $items = $supply['items'] ?? [];
            if (!is_array($items)) continue;

            foreach ($items as $item) {
                // A: thickness, B: height, C: width, D: quantity
                $thk = $cleanNum($item['thickness'] ?? 0);
                $h = $cleanNum($item['height'] ?? ($item['size']['height'] ?? 0));
                $w = $cleanNum($item['width'] ?? ($item['size']['width'] ?? 0));
                $qty = $cleanNum($item['quantity'] ?? $item['wing_quantity'] ?? 0);

                $totals['A'] = ($totals['A'] ?? 0) + $thk;
                $totals['B'] = ($totals['B'] ?? 0) + $h;
                $totals['C'] = ($totals['C'] ?? 0) + $w;
                $totals['D'] = ($totals['D'] ?? 0) + $qty;

                if (isset($item['straight_paste_length'])) {
                    // Min Late: E to N
                    $totals['E'] = ($totals['E'] ?? 0) + $cleanNum($item['straight_paste_length']);
                    $totals['F'] = ($totals['F'] ?? 0) + $cleanNum($item['beveled_length'] ?? 0);
                    $totals['G'] = ($totals['G'] ?? 0) + $cleanNum($item['vat_moi_length'] ?? 0);
                    $totals['H'] = ($totals['H'] ?? 0) + $cleanNum($item['ban_rong_40_59'] ?? 0);
                    $totals['I'] = ($totals['I'] ?? 0) + $cleanNum($item['ban_rong_17_39'] ?? 0);
                    $totals['J'] = ($totals['J'] ?? 0) + $cleanNum($item['ban_rong_25_35'] ?? 0);
                    $totals['K'] = ($totals['K'] ?? 0) + $cleanNum($item['beveled_handle'] ?? 0);
                    $totals['L'] = ($totals['L'] ?? 0) + $cleanNum($item['cnc'] ?? 0);
                    $totals['M'] = ($totals['M'] ?? 0) + $cleanNum($item['unit_price'] ?? 0);
                    $totals['N'] = ($totals['N'] ?? 0) + $cleanNum($item['total_price'] ?? 0);
                } elseif (isset($item['wing_area'])) {
                    // Acrylic: E to H
                    $totals['E'] = ($totals['E'] ?? 0) + $cleanNum($item['wing_area'] ?? 0);
                    $totals['F'] = ($totals['F'] ?? 0) + $cleanNum($item['molding_length'] ?? 0);
                    $totals['G'] = ($totals['G'] ?? 0) + $cleanNum($item['unit_price'] ?? $item['price'] ?? 0);
                    $totals['H'] = ($totals['H'] ?? 0) + $cleanNum($item['total_price'] ?? 0);
                } elseif (isset($item['area_m2']) || isset($item['weight'])) {
                    // Glass: E to G
                    $totals['E'] = ($totals['E'] ?? 0) + $cleanNum($item['area_m2'] ?? $item['weight'] ?? 0);
                    $totals['F'] = ($totals['F'] ?? 0) + $cleanNum($item['unit_price'] ?? $item['price'] ?? 0);
                    $totals['G'] = ($totals['G'] ?? 0) + $cleanNum($item['total_price'] ?? 0);
                }
            }
        }
        return $totals;
    }

    protected function sanitizeSuppliesFormulas(array $supplies): array
    {
        foreach ($supplies as &$supply) {
            if (isset($supply['quantity']) && is_string($supply['quantity']) && str_starts_with(trim($supply['quantity']), '=')) {
                $rawQ = trim($supply['quantity']);
                $sFormula = $supply['formula'] ?? [];
                if (is_string($sFormula)) {
                    $sFormula = json_decode($sFormula, true) ?: [];
                }
                $supply['formula'] = is_array($sFormula) ? $sFormula : [];
                $supply['formula']['quantity'] = $rawQ;
                $calc = $this->evaluateFormulaString($rawQ);
                $supply['quantity'] = ($calc !== null) ? $calc : 0;
            }

            if (!isset($supply['items']) || !is_array($supply['items'])) continue;
            foreach ($supply['items'] as &$item) {
                $numericFields = ['wing_area', 'molding_length', 'height', 'width', 'quantity', 'wing_quantity', 'unit_price', 'total_price', 'area_m2'];
                foreach ($numericFields as $field) {
                    if (isset($item[$field]) && is_string($item[$field]) && str_starts_with(trim($item[$field]), '=')) {
                        $rawF = trim($item[$field]);
                        $iFormula = $item['formula'] ?? [];
                        if (is_string($iFormula)) {
                            $iFormula = json_decode($iFormula, true) ?: [];
                        }
                        $item['formula'] = is_array($iFormula) ? $iFormula : [];
                        $item['formula'][$field] = $rawF;
                        $calc = $this->evaluateFormulaString($rawF);
                        $item[$field] = ($calc !== null) ? $calc : null;
                    }
                }
            }
        }
        return $supplies;
    }

    protected function sanitizePaymentDetailsFormulas(Request $request): void
    {
        if ($request->has('payment_details') && is_array($request->payment_details)) {
            $columnTotals = $this->computeOrderColumnTotalsFromRequest($request);
            $details = $request->payment_details;
            foreach ($details as &$detail) {
                foreach (['quantity', 'price', 'price_only'] as $field) {
                    if (isset($detail[$field]) && is_string($detail[$field]) && str_starts_with(trim($detail[$field]), '=')) {
                        $rawF = trim($detail[$field]);
                        $dFormula = $detail['formula'] ?? [];
                        if (is_string($dFormula)) {
                            $dFormula = json_decode($dFormula, true) ?: [];
                        }
                        $detail['formula'] = is_array($dFormula) ? $dFormula : [];
                        $detail['formula'][$field] = $rawF;
                        $calc = $this->evaluateFormulaString($rawF, $columnTotals);
                        $detail[$field] = ($calc !== null) ? $calc : 0;
                    }
                }
            }
            $request->merge(['payment_details' => $details]);
        }
    }

    private function cleanEmptyStrings(array $array): array
    {
        foreach ($array as $key => $value) {
            if (is_array($value)) {
                $array[$key] = $this->cleanEmptyStrings($value);
            } elseif ($value === '') {
                $array[$key] = null;
            } elseif ($key === 'thickness' && $value !== null) {
                $array[$key] = (string) $value;
            }
        }
        return $array;
    }

    public function saveDeadlineSetting(Request $request)
    {
        $days = max(0, min(30, (int) $request->input('deadline_warning_days', 0)));
        \Illuminate\Support\Facades\Cache::forever('deadline_warning_days', $days);
        return redirect()->route('orders.index')->with('success', 'Đã lưu cài đặt cảnh báo: ' . $days . ' ngày');
    }

    /**
     * Tạo đơn hàng sửa tấm từ đơn hàng gốc.
     */
    /**
     * Tạo đơn hàng sửa tấm từ đơn hàng gốc (xử lý POST từ modal).
     */
    public function createReworkOrder(Request $request, Order $order)
    {
        $request->validate([
            'item_ids' => 'required|array|min:1',
        ]);

        $selectedPieces = $request->input('selected_pieces', []);
        if (empty($selectedPieces)) {
            foreach ($request->input('item_ids') as $id) {
                $selectedPieces[] = ['item_id' => (int)$id, 'piece_index' => 0];
            }
        }

        session([
            'rework_selected_pieces_' . $order->id => $selectedPieces,
            'rework_item_ids_' . $order->id => $request->input('item_ids')
        ]);

        return response()->json([
            'ok' => true,
            'redirect_url' => route('orders.rework-create', $order->id)
        ]);
    }

    /**
     * Tạo đơn hàng bảo hành từ đơn hàng gốc (xử lý POST từ modal).
     */
    public function createWarrantyOrder(Request $request, Order $order)
    {
        $request->validate([
            'item_ids' => 'required|array|min:1',
            'item_ids.*' => 'required|integer',
        ]);

        session(['warranty_item_ids_' . $order->id => $request->input('item_ids')]);

        return response()->json([
            'ok' => true,
            'redirect_url' => route('orders.warranty-create', $order->id)
        ]);
    }

    /**
     * Hiển thị trang tạo đơn nháp tận dụng tấm (GET).
     */
    public function reuseCreateForm(Order $order)
    {
        $acrylicOrder = Order::where('status', 'draft')
            ->where('parent_id', $order->id)
            ->where('relation_type', 'reuse')
            ->first();

        if (!$acrylicOrder) {
            $acrylicOrder = $this->buildReuseDraftOrder($order);
        }

        $orderType = $order->type;
        $isDraftCreate = true;
        $woodBoardPrices = \App\Models\WoodBoardPrice::with('board')->orderBy('code', 'asc')->get();
        $cncTemplates = \App\Models\CncTemplate::orderBy('id', 'asc')->get();
        $glassPrices = \App\Models\GlassPrice::orderBy('code', 'asc')->get();
        $minLatePrices = \App\Models\MinLatePrice::orderBy('category_name', 'asc')->orderBy('stt', 'asc')->get();

        return view('orders.create', compact('orderType', 'acrylicOrder', 'isDraftCreate', 'woodBoardPrices', 'cncTemplates', 'glassPrices', 'minLatePrices'));
    }

    /**
     * Tạo bản ghi đơn nháp tận dụng tấm trong DB.
     */
    private function buildReuseDraftOrder(Order $order): Order
    {
        return DB::transaction(function () use ($order) {
            $orderCode = $this->generateChildOrderCode($order);

            return Order::create([
                'parent_id' => $order->id,
                'relation_type' => 'reuse',
                'order_code' => $orderCode,
                'type' => $order->type,
                'customer_id' => $order->customer_id,
                'customer_name' => $order->customer_name,
                'phone' => $order->phone,
                'address' => $order->address,
                'discount_percent' => $order->discount_percent ?? 0,
                'discount_amount' => 0,
                'vat_percent' => $order->vat_percent ?? 0,
                'vat_amount' => 0,
                'additional_discount_percent' => $order->additional_discount_percent ?? 0,
                'additional_discount_amount' => 0,
                'total_amount' => 0,
                'customer_policy' => $order->customer_policy,
                'order_date' => now(),
                'delivery_days' => null,
                'deadline' => null,
                'status' => 'draft',
                'notes' => '[Tận dụng tấm] Đơn liên kết của ' . $order->order_code,
            ]);
        });
    }

    /**
     * Hiển thị trang tạo đơn nháp sửa tấm (GET).
     * Luôn sử dụng form đơn Min-late!
     */
    public function reworkCreateForm(Order $order)
    {
        $selectedPieces = session('rework_selected_pieces_' . $order->id, []);
        $itemIds = session('rework_item_ids_' . $order->id, []);

        if (empty($selectedPieces) && empty($itemIds)) {
            return redirect()->route('orders.show', $order->id)->with('error', 'Chưa chọn tấm gỗ cần sửa.');
        }

        $oldDraftId = old('draft_order_id');
        if ($oldDraftId) {
            $acrylicOrder = Order::where('status', 'draft')->where('relation_type', 'rework')->find($oldDraftId);
        }

        if (!isset($acrylicOrder) || !$acrylicOrder) {
            $acrylicOrder = $this->buildReworkDraftOrder($order, !empty($selectedPieces) ? $selectedPieces : $itemIds);
        }

        // Đơn sửa tấm PHẢI LUÔN DÙNG FORM ĐƠN MINLATE
        $orderType = 'min_late';
        $isDraftCreate = true;
        $woodBoardPrices = \App\Models\WoodBoardPrice::with('board')->orderBy('code', 'asc')->get();
        $cncTemplates = \App\Models\CncTemplate::orderBy('id', 'asc')->get();
        $glassPrices = \App\Models\GlassPrice::orderBy('code', 'asc')->get();
        $minLatePrices = \App\Models\MinLatePrice::orderBy('category_name', 'asc')->orderBy('stt', 'asc')->get();

        return view('orders.create', compact('orderType', 'acrylicOrder', 'isDraftCreate', 'woodBoardPrices', 'cncTemplates', 'glassPrices', 'minLatePrices'));
    }

    /**
     * Tạo bản ghi đơn nháp sửa tấm trong DB.
     * Đơn sửa tấm luôn là type = 'min_late'.
     * Tách riêng từng tấm (mỗi tấm số lượng = 1).
     * Ghi chú format: KTC: {cao} x {rộng}\nYêu cầu: Giữ nguyên cạnh vát.
     * Tự động sinh 3 dòng dịch vụ: LIC1, ML48, ML49.
     */
    private function buildReworkDraftOrder(Order $order, array $selectedPieces): Order
    {
        return DB::transaction(function () use ($order, $selectedPieces) {
            $orderCode = $this->generateChildOrderCode($order);

            $reworkOrder = Order::create([
                'parent_id'        => $order->id,
                'relation_type'    => 'rework',
                'order_code'       => $orderCode,
                'type'             => 'min_late', // LUÔN LUÔN DÙNG MIN_LATE
                'customer_id'      => $order->customer_id,
                'customer_name'    => $order->customer_name,
                'phone'            => $order->phone,
                'address'          => $order->address,
                'discount_percent' => $order->discount_percent ?? 0,
                'discount_amount'  => 0,
                'vat_percent'      => $order->vat_percent ?? 0,
                'vat_amount'       => 0,
                'additional_discount_percent' => $order->additional_discount_percent ?? 0,
                'additional_discount_amount'  => 0,
                'total_amount'     => 0,
                'order_date'       => now(),
                'delivery_days'    => null,
                'deadline'         => null,
                'status'           => 'draft',
                'notes'            => '[Sửa tấm] Đơn liên kết của ' . $order->order_code,
            ]);

            $supplyMapping = [];
            $totalPlates = 0;
            $totalStraightLength = 0;
            $totalBeveledLength = 0;
            $totalVatMoiLength = 0;
            $totalBanRong40_59 = 0;
            $totalBanRong17_39 = 0;
            $totalBanRong25_35 = 0;
            $totalBeveledHandle = 0;
            $totalCnc = 0;

            foreach ($selectedPieces as $pieceInfo) {
                $itemId = is_array($pieceInfo) ? ($pieceInfo['item_id'] ?? null) : $pieceInfo;
                if (!$itemId) continue;

                $originalItem = null;
                $originalSupply = null;

                if (in_array($order->type, ['min_late', 'min_late_bm', 'Flywood', 'lic'])) {
                    $originalItem = \App\Models\MinLateOrderItem::find($itemId);
                } elseif ($order->type === 'glass') {
                    $originalItem = \App\Models\GlassOrderItem::find($itemId);
                } else {
                    $originalItem = \App\Models\AcrylicOrderItem::find($itemId);
                }

                if (!$originalItem) continue;

                $originalSupply = $originalItem->orderSupply;
                if (!$originalSupply) continue;

                $parentSupplyId = $originalSupply->id;
                if (!isset($supplyMapping[$parentSupplyId])) {
                    $newSupply = \App\Models\OrderSupply::create([
                        'order_id'          => $reworkOrder->id,
                        'order_supply_code' => $originalSupply->order_supply_code,
                        'supply_name'       => $originalSupply->supply_name ?? 'Vật tư',
                        'quantity'          => 1,
                    ]);
                    $supplyMapping[$parentSupplyId] = $newSupply;
                }
                $newSupply = $supplyMapping[$parentSupplyId];

                // Xác định kích thước gốc, độ dày và thông số dán cạnh
                $origHeight = null;
                $origWidth = null;
                $origThickness = $originalItem->thickness ?? null;
                $origName = $originalItem->name ?? ($originalItem->product_name ?? 'Tấm');
                $edgeGluing = [];
                $straightLength = 0;
                $beveledLength = 0;
                $vatMoiLength = 0;
                $banRong40_59 = 0;
                $banRong17_39 = 0;
                $banRong25_35 = 0;
                $beveledHandle = 0;
                $cnc = 0;
                $direction = null;

                if (in_array($order->type, ['min_late', 'min_late_bm', 'Flywood', 'lic'])) {
                    $size = $originalItem->size ?? [];
                    if (is_string($size)) {
                        $size = json_decode($size, true) ?? [];
                    }
                    $origHeight = $size['height'] ?? null;
                    $origWidth = $size['width'] ?? null;
                    $edgeGluing = $originalItem->edge_gluing ?? [];
                    if (is_string($edgeGluing)) {
                        $edgeGluing = json_decode($edgeGluing, true) ?? [];
                    }
                    $straightLength = (float)($originalItem->straight_paste_length ?? 0);
                    $beveledLength = (float)($originalItem->beveled_length ?? 0);
                    $vatMoiLength = (float)($originalItem->vat_moi_length ?? 0);
                    $banRong40_59 = (float)($originalItem->ban_rong_40_59 ?? 0);
                    $banRong17_39 = (float)($originalItem->ban_rong_17_39 ?? 0);
                    $banRong25_35 = (float)($originalItem->ban_rong_25_35 ?? 0);
                    $beveledHandle = (float)($originalItem->beveled_handle ?? 0);
                    $cnc = (int)($originalItem->cnc ?? 0);
                    $direction = $originalItem->direction ?? null;

                    // Nếu bản ghi gốc có SL > 1 thì chia đều số mét cho 1 tấm
                    $origQty = max(1, (float)($originalItem->quantity ?? 1));
                    if ($origQty > 1) {
                        $straightLength = round($straightLength / $origQty, 2);
                        $beveledLength = round($beveledLength / $origQty, 2);
                        $vatMoiLength = round($vatMoiLength / $origQty, 2);
                        $banRong40_59 = round($banRong40_59 / $origQty, 2);
                        $banRong17_39 = round($banRong17_39 / $origQty, 2);
                        $banRong25_35 = round($banRong25_35 / $origQty, 2);
                    }
                } elseif ($order->type === 'glass') {
                    $origHeight = $originalItem->height ?? null;
                    $origWidth = $originalItem->width ?? null;
                    $h = (float)($origHeight ?? 0);
                    $w = (float)($origWidth ?? 0);
                    $straightLength = round(($h * 2 + $w * 2) / 1000, 2);
                    $beveledLength = 0;
                    $edgeGluing = ['height_1' => 'T', 'height_2' => 'T', 'width_1' => 'T', 'width_2' => 'T'];
                } else {
                    // Acrylic
                    $origHeight = $originalItem->height ?? null;
                    $origWidth = $originalItem->width ?? null;
                    $h = (float)($origHeight ?? 0);
                    $w = (float)($origWidth ?? 0);
                    $hasBevel = !empty($originalItem->bevel) && !in_array(strtolower(trim($originalItem->bevel)), ['k', 'không', '0', 'none']);
                    $hasEdgeBevel = !empty($originalItem->edge_bevel) && !in_array(strtolower(trim($originalItem->edge_bevel)), ['k', 'không', '0', 'none']);

                    if ($hasBevel || $hasEdgeBevel) {
                        // 1 cạnh vát, 3 cạnh thẳng
                        $beveledLength = round($w / 1000, 2);
                        $straightLength = round(($h * 2 + $w) / 1000, 2);
                        $edgeGluing = ['height_1' => 'T', 'height_2' => 'T', 'width_1' => 'V', 'width_2' => 'T'];
                    } else {
                        $beveledLength = 0;
                        $straightLength = round(($h * 2 + $w * 2) / 1000, 2);
                        $edgeGluing = ['height_1' => 'T', 'height_2' => 'T', 'width_1' => 'T', 'width_2' => 'T'];
                    }
                    $direction = $originalItem->grain_direction ?? null;
                }

                // Định dạng kích thước cũ (KTC) chuẩn xác theo yêu cầu
                $hFormatted = (is_numeric($origHeight) && floatval($origHeight) == intval($origHeight)) ? number_format($origHeight, 0, '.', '') : (is_numeric($origHeight) ? rtrim(rtrim(number_format($origHeight, 2, '.', ''), '0'), '.') : ($origHeight ?? '—'));
                $wFormatted = (is_numeric($origWidth) && floatval($origWidth) == intval($origWidth)) ? number_format($origWidth, 0, '.', '') : (is_numeric($origWidth) ? rtrim(rtrim(number_format($origWidth, 2, '.', ''), '0'), '.') : ($origWidth ?? '—'));

                $formattedOldSize = "{$hFormatted} x {$wFormatted}";
                $itemNotes = "KTC: {$formattedOldSize}\nYêu cầu: Giữ nguyên cạnh vát";

                \App\Models\MinLateOrderItem::create([
                    'order_supply_id'       => $newSupply->id,
                    'name'                  => $origName,
                    'thickness'             => $origThickness,
                    'size'                  => [
                        'height' => $origHeight,
                        'width'  => $origWidth,
                    ],
                    'quantity'              => 1, // Từng tấm riêng biệt!
                    'bevel'                 => $originalItem->bevel ?? null,
                    'edge_gluing'           => $edgeGluing,
                    'straight_paste_length' => $straightLength,
                    'beveled_length'        => $beveledLength,
                    'vat_moi_length'        => $vatMoiLength,
                    'ban_rong_40_59'        => $banRong40_59,
                    'ban_rong_17_39'        => $banRong17_39,
                    'ban_rong_25_35'        => $banRong25_35,
                    'beveled_handle'        => $beveledHandle,
                    'cnc'                   => $cnc,
                    'direction'             => $direction,
                    'notes'                 => $itemNotes,
                    'old_size'              => $formattedOldSize,
                ]);

                $totalPlates++;
                $totalStraightLength += $straightLength;
                $totalBeveledLength += $beveledLength;
                $totalVatMoiLength += $vatMoiLength;
                $totalBanRong40_59 += $banRong40_59;
                $totalBanRong17_39 += $banRong17_39;
                $totalBanRong25_35 += $banRong25_35;
                $totalBeveledHandle += $beveledHandle;
                $totalCnc += $cnc;
            }

            // Lấy tổ hợp dịch vụ được cấu hình cho đơn sửa tấm (rework) từ Cài đặt tổ hợp (minlate-prices?tab=combos)
            $reworkCombo = \App\Models\OrderServiceCombo::where('order_type', 'rework')
                ->where('is_default', true)
                ->first();
            if (!$reworkCombo) {
                $reworkCombo = \App\Models\OrderServiceCombo::where('order_type', 'rework')->first();
            }

            $totalAmount = 0;

            if ($reworkCombo && !empty($reworkCombo->items) && is_array($reworkCombo->items)) {
                $colTotals = [
                    'A' => 0,
                    'B' => 0,
                    'C' => 0,
                    'D' => $totalPlates,
                    'E' => $totalStraightLength,
                    'F' => $totalBeveledLength,
                    'G' => $totalVatMoiLength,
                    'H' => $totalBanRong40_59,
                    'I' => $totalBanRong17_39,
                    'J' => $totalBanRong25_35,
                    'K' => $totalBeveledHandle,
                    'L' => $totalCnc,
                ];

                foreach ($reworkCombo->items as $item) {
                    $name = trim($item['name'] ?? '');
                    if ($name === '') continue;

                    $formula = trim($item['formula'] ?? ($item['quantity'] ?? ''));
                    $qty = \App\Models\OrderServiceCombo::evaluateFormulaString($formula, $colTotals, 1.0);
                    $price = isset($item['price']) && is_numeric($item['price']) ? (float)$item['price'] : 0;
                    $priceOnly = isset($item['price_only']) && is_numeric($item['price_only']) ? (float)$item['price_only'] : 0;
                    $rowTotal = round($qty * $price);

                    \App\Models\PaymentDetail::create([
                        'order_id'   => $reworkOrder->id,
                        'name'       => $name,
                        'unit'       => $item['unit'] ?? '',
                        'quantity'   => $qty,
                        'price'      => $price,
                        'price_only' => $priceOnly,
                        'formula'    => !empty($formula) ? ['quantity' => $formula] : null,
                        'total'      => $rowTotal,
                    ]);

                    $totalAmount += $rowTotal;
                }
            } else {
                // Fallback nếu chưa tạo tổ hợp cho đơn sửa tấm: Lấy theo LIC1, ML48, ML49
                $lic1Db = \App\Models\MinLatePrice::where('code', 'LIC1')->first();
                $ml48Db = \App\Models\MinLatePrice::where('code', 'ML48')->first();
                $ml49Db = \App\Models\MinLatePrice::where('code', 'ML49')->first();

                $ml48Qty = round($totalStraightLength * 1.05, 2);
                $ml49Qty = round($totalBeveledLength * 1.05, 2);

                $lic1Name  = $lic1Db ? $lic1Db->product_name : 'Gia công cắt dán sửa tấm';
                $lic1Unit  = $lic1Db ? ($lic1Db->unit ?: 'Tấm') : 'Tấm';
                $lic1Price = $lic1Db ? (float)$lic1Db->price : 10000;
                $lic1Total = round($totalPlates * $lic1Price);

                $ml48Name  = $ml48Db ? $ml48Db->product_name : 'Dán chỉ thẳng';
                $ml48Unit  = $ml48Db ? ($ml48Db->unit ?: 'm') : 'm';
                $ml48Price = $ml48Db ? (float)$ml48Db->price : 18000;
                $ml48Total = round($ml48Qty * $ml48Price);

                $ml49Name  = $ml49Db ? $ml49Db->product_name : 'Dán chỉ vát';
                $ml49Unit  = $ml49Db ? ($ml49Db->unit ?: 'm') : 'm';
                $ml49Price = $ml49Db ? (float)$ml49Db->price : 25000;
                $ml49Total = round($ml49Qty * $ml49Price);

                \App\Models\PaymentDetail::create([
                    'order_id'   => $reworkOrder->id,
                    'name'       => $lic1Name,
                    'unit'       => $lic1Unit,
                    'quantity'   => $totalPlates,
                    'price'      => $lic1Price,
                    'price_only' => 0,
                    'formula'    => ['quantity' => '=D'],
                    'total'      => $lic1Total,
                ]);

                \App\Models\PaymentDetail::create([
                    'order_id'   => $reworkOrder->id,
                    'name'       => $ml48Name,
                    'unit'       => $ml48Unit,
                    'quantity'   => $ml48Qty,
                    'price'      => $ml48Price,
                    'price_only' => 0,
                    'formula'    => ['quantity' => '=E*1.05'],
                    'total'      => $ml48Total,
                ]);

                \App\Models\PaymentDetail::create([
                    'order_id'   => $reworkOrder->id,
                    'name'       => $ml49Name,
                    'unit'       => $ml49Unit,
                    'quantity'   => $ml49Qty,
                    'price'      => $ml49Price,
                    'price_only' => 0,
                    'formula'    => ['quantity' => '=F*1.05'],
                    'total'      => $ml49Total,
                ]);

                $totalAmount = $lic1Total + $ml48Total + $ml49Total;
            }

            $reworkOrder->total_amount = $totalAmount;
            $reworkOrder->save();

            return $reworkOrder;
        });
    }

    /**
     * Hiển thị trang tạo đơn nháp bảo hành (GET).
     */
    public function warrantyCreateForm(Order $order)
    {
        $itemIds = session('warranty_item_ids_' . $order->id, []);
        if (empty($itemIds)) {
            return redirect()->route('orders.show', $order->id)->with('error', 'Chưa chọn tấm gỗ cần bảo hành.');
        }

        $oldDraftId = old('draft_order_id');
        if ($oldDraftId) {
            $acrylicOrder = Order::where('status', 'draft')->where('relation_type', 'warranty')->find($oldDraftId);
        }

        if (!isset($acrylicOrder) || !$acrylicOrder) {
            $acrylicOrder = $this->buildWarrantyDraftOrder($order, $itemIds);
        }

        $orderType = $order->type;
        $isDraftCreate = true;
        $woodBoardPrices = \App\Models\WoodBoardPrice::with('board')->orderBy('code', 'asc')->get();
        $cncTemplates = \App\Models\CncTemplate::orderBy('id', 'asc')->get();
        $glassPrices = \App\Models\GlassPrice::orderBy('code', 'asc')->get();
        $minLatePrices = \App\Models\MinLatePrice::orderBy('category_name', 'asc')->orderBy('stt', 'asc')->get();

        return view('orders.create', compact('orderType', 'acrylicOrder', 'isDraftCreate', 'woodBoardPrices', 'cncTemplates', 'glassPrices', 'minLatePrices'));
    }

    /**
     * Tạo bản ghi đơn nháp bảo hành trong DB.
     */
    private function buildWarrantyDraftOrder(Order $order, array $selectedItemIds): Order
    {
        return DB::transaction(function () use ($order, $selectedItemIds) {
            $orderCode = $this->generateChildOrderCode($order);

            $warrantyOrder = Order::create([
                'parent_id' => $order->id,
                'relation_type' => 'warranty',
                'order_code' => $orderCode,
                'type' => $order->type,
                'customer_id' => $order->customer_id,
                'customer_name' => $order->customer_name,
                'phone' => $order->phone,
                'address' => $order->address,
                'discount_percent' => 0,
                'discount_amount' => 0,
                'vat_percent' => 0,
                'vat_amount' => 0,
                'additional_discount_percent' => 0,
                'additional_discount_amount' => 0,
                'total_amount' => 0,
                'order_date' => now(),
                'delivery_days' => null,
                'deadline' => null,
                'status' => 'draft',
                'notes' => '[Bảo hành] Đơn liên kết của ' . $order->order_code,
            ]);

            $supplyMapping = [];

            foreach ($selectedItemIds as $itemId) {
                $originalItem = null;
                $originalSupply = null;

                if (in_array($order->type, ['min_late', 'min_late_bm', 'Flywood', 'lic'])) {
                    $originalItem = \App\Models\MinLateOrderItem::find($itemId);
                } elseif ($order->type === 'glass') {
                    $originalItem = \App\Models\GlassOrderItem::find($itemId);
                } else {
                    $originalItem = \App\Models\AcrylicOrderItem::find($itemId);
                }

                if (!$originalItem) continue;

                $originalSupply = $originalItem->orderSupply;
                if (!$originalSupply) continue;

                $parentSupplyId = $originalSupply->id;
                if (!isset($supplyMapping[$parentSupplyId])) {
                    $newSupply = \App\Models\OrderSupply::create([
                        'order_id'          => $warrantyOrder->id,
                        'order_supply_code' => $originalSupply->order_supply_code,
                        'supply_name'       => $originalSupply->supply_name ?? 'Vật tư',
                        'quantity'          => $originalSupply->quantity ?? 1,
                    ]);
                    $supplyMapping[$parentSupplyId] = $newSupply->id;
                }
                $newSupplyId = $supplyMapping[$parentSupplyId];

                $itemData = $originalItem->toArray();
                unset($itemData['id']);
                $itemData['order_supply_id'] = $newSupplyId;

                $origHeight = null;
                $origWidth = null;

                if (in_array($order->type, ['min_late', 'min_late_bm', 'Flywood', 'lic'])) {
                    $size = $originalItem->size ?? [];
                    if (is_string($size)) {
                        $size = json_decode($size, true) ?? [];
                    }
                    $origHeight = $size['height'] ?? null;
                    $origWidth = $size['width'] ?? null;
                } else {
                    $origHeight = $originalItem->height;
                    $origWidth = $originalItem->width;
                }

                $itemData['notes'] = $originalItem->notes ?? '';
                $itemData['old_size'] = ($origHeight ?? '?') . ' x ' . ($origWidth ?? '?');

                if (in_array($order->type, ['min_late', 'min_late_bm', 'Flywood', 'lic'])) {
                    \App\Models\MinLateOrderItem::create($itemData);
                } elseif ($order->type === 'glass') {
                    \App\Models\GlassOrderItem::create($itemData);
                } else {
                    \App\Models\AcrylicOrderItem::create($itemData);
                }
            }

            return $warrantyOrder;
        });
    }

    /**
     * In lệnh viết tay cho đơn sửa tấm.
     */
    public function printHandwritten(Order $order)
    {
        $order->load(['supplies.items', 'supplies.minLateItems', 'supplies.glassItems', 'parent']);
        $customer = $order->customer;
        return view('orders.print_handwritten', compact('order', 'customer'));
    }

    /**
     * Tạo đơn bổ sung từ danh sách tấm được chọn (POST JSON).
     */
    public function createAdditionalOrder(Request $request, Order $order)
    {
        $selectedItemIds = $request->input('item_ids', []);
        $boardReturnStatus = $request->input('board_return_status'); // 'pending' hoặc null

        if (empty($selectedItemIds)) {
            return response()->json(['error' => 'Chưa chọn tấm gỗ cần bổ sung.'], 422);
        }

        $additionalOrder = $this->buildAdditionalDraftOrderWithItems($order, $selectedItemIds, $boardReturnStatus);

        return response()->json([
            'ok' => true,
            'redirect_url' => route('orders.additional-create', $order->id) . '?draft_id=' . $additionalOrder->id
        ]);
    }

    /**
     * Tạo bản ghi đơn nháp bổ sung cùng các tấm được chọn trong DB.
     */
    private function buildAdditionalDraftOrderWithItems(Order $order, array $selectedItemIds, ?string $boardReturnStatus = null): Order
    {
        return DB::transaction(function () use ($order, $selectedItemIds, $boardReturnStatus) {
            // Xóa bản nháp bổ sung cũ nếu có
            $oldDraft = Order::where('status', 'draft')
                ->where('parent_id', $order->id)
                ->where('relation_type', 'additional')
                ->first();
            if ($oldDraft) {
                foreach ($oldDraft->supplies as $s) {
                    $s->items()->delete();
                    $s->minLateItems()->delete();
                    $s->glassItems()->delete();
                    $s->delete();
                }
                $oldDraft->delete();
            }

            $orderCode = $this->generateChildOrderCode($order);

            $additionalOrder = Order::create([
                'parent_id' => $order->id,
                'relation_type' => 'additional',
                'board_return_status' => $boardReturnStatus,
                'order_code' => $orderCode,
                'type' => $order->type,
                'customer_id' => $order->customer_id,
                'customer_name' => $order->customer_name,
                'phone' => $order->phone,
                'address' => $order->address,
                'discount_percent' => $order->discount_percent ?? 0,
                'discount_amount' => 0,
                'vat_percent' => $order->vat_percent ?? 0,
                'vat_amount' => 0,
                'additional_discount_percent' => $order->additional_discount_percent ?? 0,
                'additional_discount_amount' => 0,
                'total_amount' => 0,
                'customer_policy' => $order->customer_policy,
                'order_date' => now(),
                'delivery_days' => null,
                'status' => 'draft',
                'notes' => '[Bổ sung] Đơn liên kết của ' . $order->order_code,
            ]);

            $supplyMapping = [];

            foreach ($selectedItemIds as $itemId) {
                $originalItem = null;
                $originalSupply = null;

                if (in_array($order->type, ['min_late', 'min_late_bm', 'Flywood', 'lic'])) {
                    $originalItem = \App\Models\MinLateOrderItem::find($itemId);
                } elseif ($order->type === 'glass') {
                    $originalItem = \App\Models\GlassOrderItem::find($itemId);
                } else {
                    $originalItem = \App\Models\AcrylicOrderItem::find($itemId);
                }

                if (!$originalItem) continue;

                $originalSupply = $originalItem->orderSupply;
                if (!$originalSupply) continue;

                $parentSupplyId = $originalSupply->id;
                if (!isset($supplyMapping[$parentSupplyId])) {
                    $newSupply = \App\Models\OrderSupply::create([
                        'order_id'          => $additionalOrder->id,
                        'order_supply_code' => $originalSupply->order_supply_code,
                        'supply_name'       => $originalSupply->supply_name ?? 'Vật tư',
                        'quantity'          => $originalSupply->quantity ?? 1,
                    ]);
                    $supplyMapping[$parentSupplyId] = $newSupply->id;
                }
                $newSupplyId = $supplyMapping[$parentSupplyId];

                $itemData = $originalItem->toArray();
                unset($itemData['id']);
                $itemData['order_supply_id'] = $newSupplyId;

                if (in_array($order->type, ['min_late', 'min_late_bm', 'Flywood', 'lic'])) {
                    \App\Models\MinLateOrderItem::create($itemData);
                } elseif ($order->type === 'glass') {
                    \App\Models\GlassOrderItem::create($itemData);
                } else {
                    \App\Models\AcrylicOrderItem::create($itemData);
                }
            }

            // Tự động nạp tổ hợp mặc định cho đơn bổ sung nếu đã cấu hình trong Cài đặt tổ hợp
            $additionalCombo = \App\Models\OrderServiceCombo::where('order_type', 'additional')
                ->where('is_default', true)
                ->first();
            if ($additionalCombo && !empty($additionalCombo->items) && is_array($additionalCombo->items)) {
                $totalPlates = count($selectedItemIds);
                $colTotals = ['D' => $totalPlates];
                $addTotal = 0;
                foreach ($additionalCombo->items as $item) {
                    $name = trim($item['name'] ?? '');
                    if ($name === '') continue;
                    $formula = trim($item['formula'] ?? ($item['quantity'] ?? ''));
                    $qty = \App\Models\OrderServiceCombo::evaluateFormulaString($formula, $colTotals, 1.0);
                    $price = isset($item['price']) && is_numeric($item['price']) ? (float)$item['price'] : 0;
                    $priceOnly = isset($item['price_only']) && is_numeric($item['price_only']) ? (float)$item['price_only'] : 0;
                    $rowTotal = round($qty * $price);
                    \App\Models\PaymentDetail::create([
                        'order_id'   => $additionalOrder->id,
                        'name'       => $name,
                        'unit'       => $item['unit'] ?? '',
                        'quantity'   => $qty,
                        'price'      => $price,
                        'price_only' => $priceOnly,
                        'formula'    => !empty($formula) ? ['quantity' => $formula] : null,
                        'total'      => $rowTotal,
                    ]);
                    $addTotal += $rowTotal;
                }
                if ($addTotal > 0) {
                    $additionalOrder->total_amount = $addTotal;
                    $additionalOrder->save();
                }
            }

            return $additionalOrder;
        });
    }

    /**
     * Hiển thị trang tạo đơn nháp bổ sung (GET).
     */
    public function additionalCreateForm(Order $order)
    {
        $draftId = request('draft_id');
        if ($draftId) {
            $acrylicOrder = Order::where('status', 'draft')
                ->where('parent_id', $order->id)
                ->where('relation_type', 'additional')
                ->find($draftId);
        } else {
            $acrylicOrder = Order::where('status', 'draft')
                ->where('parent_id', $order->id)
                ->where('relation_type', 'additional')
                ->first();
        }

        if (!$acrylicOrder) {
            $acrylicOrder = $this->buildAdditionalDraftOrder($order);
        }

        $orderType = $order->type;
        $isDraftCreate = true;
        $woodBoardPrices = \App\Models\WoodBoardPrice::with('board')->orderBy('code', 'asc')->get();
        $cncTemplates = \App\Models\CncTemplate::orderBy('id', 'asc')->get();
        $glassPrices = \App\Models\GlassPrice::orderBy('code', 'asc')->get();
        $minLatePrices = \App\Models\MinLatePrice::orderBy('category_name', 'asc')->orderBy('stt', 'asc')->get();

        return view('orders.create', compact('orderType', 'acrylicOrder', 'isDraftCreate', 'woodBoardPrices', 'cncTemplates', 'glassPrices', 'minLatePrices'));
    }

    /**
     * Tạo bản ghi đơn nháp bổ sung trống trong DB.
     */
    private function buildAdditionalDraftOrder(Order $order): Order
    {
        return \DB::transaction(function () use ($order) {
            $orderCode = $this->generateChildOrderCode($order);

            return Order::create([
                'parent_id' => $order->id,
                'relation_type' => 'additional',
                'board_return_status' => null,
                'order_code' => $orderCode,
                'type' => $order->type,
                'customer_id' => $order->customer_id,
                'customer_name' => $order->customer_name,
                'phone' => $order->phone,
                'address' => $order->address,
                'discount_percent' => $order->discount_percent ?? 0,
                'discount_amount' => 0,
                'vat_percent' => $order->vat_percent ?? 0,
                'vat_amount' => 0,
                'additional_discount_percent' => $order->additional_discount_percent ?? 0,
                'additional_discount_amount' => 0,
                'total_amount' => 0,
                'customer_policy' => $order->customer_policy,
                'order_date' => now(),
                'delivery_days' => null,
                'status' => 'draft',
                'notes' => '[Bổ sung] Đơn liên kết của ' . $order->order_code,
            ]);
        });
    }

    /**
     * Xác nhận khách đã trả ván cũ cho đơn bổ sung.
     */
    public function confirmBoardReturn(Order $order)
    {
        if ($order->relation_type !== 'additional') {
            return redirect()->back()->with('error', 'Chức năng chỉ áp dụng cho đơn bổ sung.');
        }

        $order->update([
            'board_return_status' => 'returned',
        ]);

        return redirect()->route('orders.show', $order)->with('success', 'Đã xác nhận trả ván và cấn trừ công nợ thành công.');
    }

    /**
     * Giao diện xem danh sách tem và in tem QR cho từng tấm trong đơn hàng.
     */
    public function printLabels(Order $order, Request $request)
    {
        $user = auth()->user();
        if ($user && !$user->canViewAllMarketGroups()) {
            if (!$order->customer || !$order->customer->isAccessibleForOrderBy($user)) {
                abort(403, 'Bạn không có quyền truy cập đơn hàng này.');
            }
        }

        $order->load(['customer', 'supplies.items.codes', 'supplies.minLateItems.codes', 'supplies.glassItems.codes']);

        $orderTypeLower = strtolower((string)($order->type ?? ''));
        $isMinLateGroup = in_array($orderTypeLower, ['min_late', 'min_late_bm', 'flywood', 'plywood', 'lic']);
        $isGlass = ($orderTypeLower === 'glass');

        $dhText = $order->customer_short_display;
        $spText = trim((string)($order->customer_name ?? '')) ?: ($order->order_code ?: $dhText);

        $formatDim = static function ($val): string {
            if ($val === null || $val === '') {
                return '—';
            }
            $num = floatval($val);
            if ($num <= 0) {
                return '0';
            }
            if (abs($num - round($num)) < 0.001) {
                return (string)intval(round($num));
            }
            return rtrim(rtrim(number_format($num, 2, '.', ''), '0'), '.');
        };

        $labels = [];
        $pieceIndexByPrefix = [];

        foreach ($order->supplies as $sIdx => $supply) {
            $supplyType = $supply->resolveSupplyType($order->type);
            $sIsGlass = ($supplyType === 'glass');
            $sIsMinLateGroup = ($supplyType === 'min_late');

            $items = $sIsGlass
                ? $supply->glassItems
                : ($sIsMinLateGroup ? $supply->minLateItems : $supply->items);

            $supplyCodePart = trim((string)($supply->order_supply_code ?? ''));
            $supplyName = trim((string)($supply->supply_name ?? ''));
            $materialName = $supplyName !== '' ? $supplyName : ($supplyCodePart !== '' ? $supplyCodePart : ('Vật tư ' . ($sIdx + 1)));

            $orderCodePrefix = !empty($order->order_code) ? trim((string)$order->order_code) : ('NHAP.' . $order->id);
            $prefix = $orderCodePrefix . ($supplyCodePart !== '' ? '.' . $supplyCodePart : '');

            foreach ($items as $item) {
                $itemName = trim((string)($item->product_name ?? $item->name ?? ''));
                $itemNotes = trim((string)($item->notes ?? ''));
                $nameLower = mb_strtolower($itemName);
                $notesLower = mb_strtolower($itemNotes);

                $isLabor = (!empty($item->is_labor) && (string)$item->is_labor === '1')
                    || $nameLower === 'công giả dày'
                    || str_starts_with($nameLower, 'công ')
                    || $nameLower === 'công'
                    || $notesLower === 'công giả dày';
                if ($isLabor) {
                    continue;
                }

                if ($sIsMinLateGroup) {
                    $sizes = is_array($item->size) ? $item->size : (json_decode((string)$item->size, true) ?? []);
                    $hVal = $sizes['height'] ?? null;
                    $wVal = $sizes['width'] ?? null;
                    $qty = max(1, intval($item->quantity ?? 1));

                    $eg = is_array($item->edge_gluing) ? $item->edge_gluing : (json_decode((string)$item->edge_gluing, true) ?? []);
                    $edgeL1 = strtoupper(trim((string)($eg['height_1'] ?? '')));
                    $edgeL2 = strtoupper(trim((string)($eg['height_2'] ?? '')));
                    $edgeW1 = strtoupper(trim((string)($eg['width_1'] ?? '')));
                    $edgeW2 = strtoupper(trim((string)($eg['width_2'] ?? '')));
                } elseif ($sIsGlass) {
                    $hVal = $item->height ?? null;
                    $wVal = $item->width ?? null;
                    $qty = max(1, intval($item->wing_quantity ?? $item->quantity ?? 1));
                    $edgeL1 = $edgeL2 = $edgeW1 = $edgeW2 = '';
                } else {
                    $hVal = $item->height ?? null;
                    $wVal = $item->width ?? null;
                    $qty = max(1, intval($item->quantity ?? 1));

                    $bevelNum = floatval(preg_replace('/[^0-9.]/', '', (string)($item->edge_bevel ?: $item->bevel ?: '')));
                    $edgeL1 = '';
                    $edgeL2 = '';
                    $edgeW1 = '';
                    $edgeW2 = '';
                    if ($bevelNum > 0) {
                        if ($hVal !== null && abs($bevelNum - floatval($hVal)) < 1) {
                            $edgeL2 = 'V';
                        } else {
                            $edgeW2 = 'V';
                        }
                    }
                }

                $sdcCount = count(array_filter([$edgeL1, $edgeL2, $edgeW1, $edgeW2], fn($v) => $v !== ''));

                $rawBevel = trim((string)($item->edge_bevel ?? ''));
                if ($rawBevel === '' && !empty($item->bevel)) {
                    $rawBevel = 'vát ' . trim((string)$item->bevel);
                } elseif ($rawBevel !== '' && stripos($rawBevel, 'vát') === false && stripos($rawBevel, 'vat') === false) {
                    $rawBevel = 'vát ' . $rawBevel;
                } elseif ($rawBevel !== '') {
                    $rawBevel = preg_replace('/^vát\s*/iu', 'vát ', $rawBevel);
                }

                $ctText = $itemNotes !== '' ? $itemNotes : (trim((string)($item->vertical_grain_cnc ?? '')) ?: '.');
                $qrValue = $ctText !== '' ? $ctText : '.';
                $qrSvg = QrCode::format('svg')
                    ->size(150)
                    ->margin(0)
                    ->encoding('UTF-8')
                    ->errorCorrection('M')
                    ->generate($qrValue);
                $qrSvg = str_replace('<?xml version="1.0" encoding="UTF-8"?>', '', $qrSvg);

                $startIndex = $pieceIndexByPrefix[$prefix] ?? 1;
                $existingCodes = $item->relationLoaded('codes')
                    ? $item->codes->pluck('product_id')->values()
                    : collect();

                for ($i = 0; $i < $qty; $i++) {
                    $plateCode = $existingCodes->get($i) ?: ($prefix . '.' . ($startIndex + $i));

                    $labels[] = [
                        'plate_code'    => $plateCode,
                        'qr_value'      => $qrValue,
                        'dh'            => $dhText,
                        'sp'            => $spText ?: ($itemName !== '' ? $itemName : $order->order_code),
                        'ct'            => $ctText,
                        'sl'            => 1,
                        'sdc'           => $sdcCount,
                        'bevel_text'    => $rawBevel,
                        'width'         => $formatDim($wVal),
                        'height'        => $formatDim($hVal),
                        'material_name' => $materialName,
                        'supply_key'    => 's_' . $sIdx,
                        'supply_label'  => ($supplyCodePart !== '' ? '[' . $supplyCodePart . '] ' : '') . $materialName,
                        'edge_l1'       => $edgeL1,
                        'edge_l2'       => $edgeL2,
                        'edge_w1'       => $edgeW1,
                        'edge_w2'       => $edgeW2,
                        'qr_svg'        => $qrSvg,
                    ];
                }

                $pieceIndexByPrefix[$prefix] = $startIndex + $qty;
            }
        }

        $supplyFilters = collect($labels)
            ->mapWithKeys(fn($l) => [$l['supply_key'] => $l['supply_label']])
            ->all();

        return view('orders.print_labels', compact('order', 'labels', 'supplyFilters'));
    }

    /**
     * Hoàn thành trọn vẹn 1 đơn hàng (đủ công đoạn, đóng gói 100% tấm, xuất xưởng & giao hàng).
     */
    public function forceComplete(Order $order, OrderCompletionService $completionService)
    {
        $user = auth()->user();
        if ($user && !$user->canViewAllMarketGroups()) {
            if (!$order->customer || !$order->customer->isAccessibleForOrderBy($user)) {
                abort(403, 'Bạn không có quyền thao tác với đơn hàng này.');
            }
        }

        if (in_array($order->status, ['draft', 'cancelled'], true)) {
            return redirect()->back()->with('error', 'Không thể hoàn thành đơn nháp hoặc đơn đã hủy.');
        }

        $stats = $completionService->forceCompleteOrder($order, $user?->id, $user?->name);
        $codeLabel = $order->order_code ?: ('#' . $order->id);

        return redirect()->back()->with(
            'success',
            "Đã hoàn thành trọn vẹn đơn {$codeLabel} (cập nhật {$stats['updated_codes']} mã tấm, tạo mới {$stats['created_packages']} kiện, hoàn tất đóng gói & giao hàng)."
        );
    }

    /**
     * Xem trước số lượng đơn sẽ hoàn thành từ ngày cutoff trở xuống.
     */
    public function bulkCompletePreview(Request $request, OrderCompletionService $completionService)
    {
        $validated = $request->validate([
            'cutoff_date' => 'required|date',
        ]);

        $count = $completionService->countUntilDate($validated['cutoff_date'], auth()->user());

        return response()->json([
            'success' => true,
            'count'   => $count,
        ]);
    }

    /**
     * Hoàn thành trọn vẹn hàng loạt các đơn từ ngày cutoff trở xuống.
     */
    public function bulkComplete(Request $request, OrderCompletionService $completionService)
    {
        $validated = $request->validate([
            'cutoff_date' => 'required|date',
            'limit'       => 'nullable|integer|min:1|max:200',
        ]);

        if ($request->expectsJson() || $request->isJson() || $request->filled('limit')) {
            $limit = (int) ($validated['limit'] ?? 50);
            $stats = $completionService->bulkCompleteBatchUntilDate($validated['cutoff_date'], $limit, auth()->user());

            return response()->json([
                'success'   => true,
                'processed' => $stats['orders_completed'],
                'remaining' => $stats['remaining'],
                'stats'     => $stats,
            ]);
        }

        $cutoffLabel = \Carbon\Carbon::parse($validated['cutoff_date'])->format('d/m/Y');
        $stats = $completionService->bulkCompleteUntilDate($validated['cutoff_date'], auth()->user());

        if (($stats['orders_completed'] ?? 0) === 0) {
            return redirect()->back()->with('error', "Không có đơn hàng nào chưa hoàn thành từ ngày {$cutoffLabel} trở xuống.");
        }

        return redirect()->back()->with(
            'success',
            "Đã hoàn thành trọn vẹn {$stats['orders_completed']} đơn từ ngày {$cutoffLabel} trở xuống (cập nhật {$stats['updated_codes']} mã tấm, tạo {$stats['created_packages']} kiện mới, hoàn tất {$stats['completed_packages']} kiện & xác nhận giao hàng)."
        );
    }

    /**
     * AJAX endpoint: trả về toàn bộ danh sách giá trị duy nhất cho bộ lọc Excel theo cột trên /orders.
     */
    public function excelValues(Request $request)
    {
        $col = trim((string) $request->input('col', ''));
        $q = trim((string) $request->input('q', ''));
        $includeValues = array_values(array_map('strval', (array) $request->input('include_values', [])));

        $user = auth()->user();
        $isViewingNhapKho = $request->input('filter_nhap_kho') == '1';

        $baseQuery = Order::query();
        $this->applyOrderIndexFilters($baseQuery, $request, $isViewingNhapKho, $user);
        $this->applyDateFilter($baseQuery, $request, 'order_date');
        $this->applyOrderExcelFilters($baseQuery, $request, $isViewingNhapKho, $col);

        $items = [];
        switch ($col) {
            case 'order_code':
                $rows = (clone $baseQuery)
                    ->selectRaw("DISTINCT COALESCE(NULLIF(TRIM(order_code), ''), CONCAT('Đơn nháp #', id)) as val")
                    ->orderBy('val', 'asc')
                    ->get();
                foreach ($rows as $r) {
                    $items[] = ['value' => (string) $r->val, 'label' => (string) $r->val];
                }
                break;

            case 'type':
                $typeLabels = [
                    'acrylic' => 'Acrylic', 'min_late' => 'Min-Late', 'min_late_bm' => 'Min-Late BM',
                    'glass' => 'Glass', 'Flywood' => 'Flywood', 'lic' => 'Gia công lic', 'service' => 'Dịch vụ & Vật tư',
                ];
                $rows = (clone $baseQuery)
                    ->selectRaw("DISTINCT CASE WHEN relation_type = 'rework' THEN 'rework' ELSE COALESCE(NULLIF(TRIM(type), ''), '__EMPTY__') END as val")
                    ->get();
                foreach ($rows as $r) {
                    $tok = (string) $r->val;
                    $lbl = $tok === 'rework' ? 'Sửa tấm' : ($tok === ExcelFilterHelper::EMPTY_TOKEN ? '(Trống)' : ($typeLabels[$tok] ?? $tok));
                    $items[] = ['value' => $tok, 'label' => $lbl];
                }
                usort($items, fn ($a, $b) => strcmp($a['label'], $b['label']));
                break;

            case 'status':
                $statusLabels = [
                    'sale_edit' => 'Chờ KT mở sửa', 'edit_requested' => 'Yêu cầu sửa',
                    'pending' => 'Chờ xử lý', 'transferred' => 'Chuyển sản xuất',
                    'in_production' => 'Đang sản xuất', 'completed' => 'Hoàn thành',
                    'cancelled' => 'Đã hủy', 'draft' => 'Nháp',
                ];
                $rows = (clone $baseQuery)
                    ->selectRaw("DISTINCT CASE
                        WHEN rejected_step = 'sale_pending' AND edit_reason IS NOT NULL AND edit_reason != '' THEN 'sale_edit'
                        WHEN edit_reason IS NOT NULL AND edit_reason != '' THEN 'edit_requested'
                        ELSE status END as val")
                    ->get();
                foreach ($rows as $r) {
                    $tok = (string) $r->val;
                    $items[] = ['value' => $tok, 'label' => $statusLabels[$tok] ?? $tok];
                }
                usort($items, fn ($a, $b) => strcmp($a['label'], $b['label']));
                break;

            case 'invoice_status':
                $lookup = $this->buildOrderInvoiceLookup();
                $matchingIds = (clone $baseQuery)->pluck('orders.id')->all();
                $present = [];
                foreach ($matchingIds as $oid) {
                    $st = $lookup['by_order_id'][$oid]['status'] ?? 'none';
                    $present[$st] = true;
                }
                if (!empty($present['issued'])) {
                    $items[] = ['value' => 'issued', 'label' => 'Đã xuất HĐ'];
                }
                if (!empty($present['draft'])) {
                    $items[] = ['value' => 'draft', 'label' => 'HĐ Nháp'];
                }
                if (!empty($present['none'])) {
                    $items[] = ['value' => ExcelFilterHelper::EMPTY_TOKEN, 'label' => 'Chưa xuất HĐ'];
                }
                break;

            case 'warehouse':
                $hasIss = (clone $baseQuery)->whereHas('issues')->whereDoesntHave('receipts')->exists();
                $hasRec = (clone $baseQuery)->whereDoesntHave('issues')->whereHas('receipts')->exists();
                $hasBoth = (clone $baseQuery)->whereHas('issues')->whereHas('receipts')->exists();
                $hasNone = (clone $baseQuery)->whereDoesntHave('issues')->whereDoesntHave('receipts')->exists();
                if ($hasBoth) $items[] = ['value' => 'completed_both', 'label' => 'Đã đủ PXK & PNK'];
                if ($hasIss)  $items[] = ['value' => 'issue_only', 'label' => 'Đã có PXK (chưa PNK)'];
                if ($hasRec)  $items[] = ['value' => 'receipt_only', 'label' => 'Đã có PNK (chưa PXK)'];
                if ($hasNone) $items[] = ['value' => 'none', 'label' => 'Chưa có PXK & PNK'];
                break;

            case 'construction_name':
                $rows = (clone $baseQuery)
                    ->selectRaw("DISTINCT COALESCE(NULLIF(TRIM(customer_name), ''), '__EMPTY__') as val")
                    ->orderByRaw("val = '__EMPTY__', val ASC")
                    ->get();
                foreach ($rows as $r) {
                    $tok = (string) $r->val;
                    $items[] = ['value' => $tok, 'label' => $tok === ExcelFilterHelper::EMPTY_TOKEN ? '(Trống)' : $tok];
                }
                break;

            case 'customer_name':
                if ($isViewingNhapKho) {
                    $items[] = ['value' => '__nhap_kho__', 'label' => 'Sản xuất nội bộ Gervin'];
                } else {
                    $custIds = (clone $baseQuery)->distinct()->pluck('customer_id')->all();
                    if (in_array(null, $custIds, true)) {
                        $items[] = ['value' => ExcelFilterHelper::EMPTY_TOKEN, 'label' => '(Trống)'];
                    }
                    $nonNullIds = array_values(array_filter($custIds));
                    if (!empty($nonNullIds)) {
                        $custRows = \App\Models\Customer::whereIn('id', $nonNullIds)
                            ->orderBy('name')
                            ->get(['id', 'name', 'customer_code']);
                        foreach ($custRows as $c) {
                            $codePart = $c->customer_code ? " ({$c->customer_code})" : '';
                            $items[] = ['value' => (string) $c->id, 'label' => "{$c->name}{$codePart}"];
                        }
                    }
                }
                break;

            case 'market_groups':
                if ($isViewingNhapKho) {
                    $items[] = ['value' => '__nhap_kho__', 'label' => 'Nội bộ'];
                } else {
                    $custIds = (clone $baseQuery)->whereNotNull('customer_id')->distinct()->pluck('customer_id')->all();
                    $hasUnassigned = (clone $baseQuery)->whereNull('customer_id')->exists();
                    $groupMap = [];
                    if (!empty($custIds)) {
                        $custList = \App\Models\Customer::with(['marketGroup', 'marketGroups'])
                            ->whereIn('id', $custIds)
                            ->get(['id', 'market_group_id']);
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
                    }
                    asort($groupMap);
                    if ($hasUnassigned) {
                        $items[] = ['value' => ExcelFilterHelper::EMPTY_TOKEN, 'label' => 'Chưa phân nhóm'];
                    }
                    foreach ($groupMap as $gid => $gname) {
                        $items[] = ['value' => (string) $gid, 'label' => $gname];
                    }
                }
                break;

            case 'creator':
                $creatorIds = (clone $baseQuery)->distinct()->pluck('created_by')->all();
                if (in_array(null, $creatorIds, true)) {
                    $items[] = ['value' => ExcelFilterHelper::EMPTY_TOKEN, 'label' => '(Không rõ)'];
                }
                $nonNullCreators = array_values(array_filter($creatorIds));
                if (!empty($nonNullCreators)) {
                    $userRows = \App\Models\User::whereIn('id', $nonNullCreators)
                        ->orderBy('name')
                        ->get(['id', 'name']);
                    foreach ($userRows as $u) {
                        $items[] = ['value' => (string) $u->id, 'label' => $u->name];
                    }
                }
                break;

            case 'sheets':
            case 'area':
                $orderMeta = (clone $baseQuery)->get(['id', 'relation_type']);
                $nonReworkIds = $orderMeta->where('relation_type', '!=', 'rework')->pluck('id')->all();
                $statsMap = $this->computeOrderSheetsAndAreaMap($nonReworkIds);
                $distinct = [];
                foreach ($orderMeta as $om) {
                    $val = $om->relation_type === 'rework'
                        ? 0.0
                        : (float) ($statsMap[$om->id][$col] ?? 0.0);
                    if ($col === 'area') $val = round($val, 2);
                    else $val = round($val, 1);

                    if ($val <= 0) {
                        $distinct[ExcelFilterHelper::EMPTY_TOKEN] = ['num' => -1, 'label' => '(Trống)'];
                    } else {
                        $tok = (string) $val;
                        $lbl = $col === 'area'
                            ? number_format($val, 2, ',', '.') . ' m²'
                            : (floor($val) == $val ? number_format($val, 0, ',', '.') : number_format($val, 1, ',', '.'));
                        $distinct[$tok] = ['num' => $val, 'label' => $lbl];
                    }
                }
                uasort($distinct, fn ($a, $b) => $a['num'] <=> $b['num']);
                foreach ($distinct as $tok => $info) {
                    $items[] = ['value' => (string) $tok, 'label' => $info['label']];
                }
                break;

            case 'total_amount':
                if ($isViewingNhapKho) {
                    $items[] = ['value' => '0', 'label' => 'Không tính tiền'];
                } else {
                    $rows = (clone $baseQuery)
                        ->selectRaw("DISTINCT ROUND(COALESCE(total_amount, 0), -3) as val")
                        ->orderBy('val', 'asc')
                        ->get();
                    foreach ($rows as $r) {
                        $num = (float) $r->val;
                        $items[] = ['value' => (string) (int) $num, 'label' => number_format($num, 0, ',', '.') . '₫'];
                    }
                }
                break;

            case 'approval':
                $appLabels = [
                    'sale_edit' => 'Chờ KT mở sửa',
                    'edit_req'  => 'Cần sửa đơn',
                    'both'      => 'Đã duyệt (2/2)',
                    'acc_only'  => 'KT đã duyệt (1/2)',
                    'none'      => 'Chờ duyệt (0/2)',
                ];
                $rows = (clone $baseQuery)
                    ->selectRaw("DISTINCT CASE
                        WHEN rejected_step = 'sale_pending' AND edit_reason IS NOT NULL AND edit_reason != '' THEN 'sale_edit'
                        WHEN edit_reason IS NOT NULL AND edit_reason != '' THEN 'edit_req'
                        WHEN accountant_approved_by IS NOT NULL AND technical_approved_by IS NOT NULL THEN 'both'
                        WHEN accountant_approved_by IS NOT NULL THEN 'acc_only'
                        ELSE 'none' END as val")
                    ->get();
                foreach ($rows as $r) {
                    $tok = (string) $r->val;
                    $items[] = ['value' => $tok, 'label' => $appLabels[$tok] ?? $tok];
                }
                break;

            case 'phone':
                $rows = (clone $baseQuery)
                    ->selectRaw("DISTINCT COALESCE(NULLIF(TRIM(phone), ''), '__EMPTY__') as val")
                    ->orderByRaw("val = '__EMPTY__', val ASC")
                    ->get();
                foreach ($rows as $r) {
                    $tok = (string) $r->val;
                    $items[] = ['value' => $tok, 'label' => $tok === ExcelFilterHelper::EMPTY_TOKEN ? '(Trống)' : $tok];
                }
                break;

            case 'order_date':
            case 'updated_at':
            case 'deadline':
                $expr = $col === 'order_date' ? 'COALESCE(order_date, created_at)' : $col;
                $rows = (clone $baseQuery)
                    ->selectRaw("DISTINCT DATE({$expr}) as d")
                    ->orderByRaw("d IS NULL ASC, d DESC")
                    ->get();
                foreach ($rows as $r) {
                    if (!$r->d) {
                        $items[] = ['value' => ExcelFilterHelper::EMPTY_TOKEN, 'label' => '(Trống)'];
                    } else {
                        $fmt = \Carbon\Carbon::parse($r->d)->format('d/m/Y');
                        $items[] = ['value' => $fmt, 'label' => $fmt];
                    }
                }
                break;
        }

        return response()->json(ExcelFilterHelper::buildJsonPayload($items, $q, 250, $includeValues));
    }

    /**
     * Tính nhanh tổng tấm & m² theo order_id cho danh sách đơn không phải sửa tấm.
     */
    protected function computeOrderSheetsAndAreaMap(array $orderIds): array
    {
        $map = [];
        if (empty($orderIds)) return $map;

        foreach (array_chunk($orderIds, 1000) as $idChunk) {
            $acRows = DB::table('acrylic_order_items as i')
                ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                ->whereIn('s.order_id', $idChunk)
                ->where(function ($q) {
                    $q->whereNull('i.product_name')->orWhere('i.product_name', '!=', 'Công giả dày');
                })
                ->groupBy('s.order_id')
                ->selectRaw("
                    s.order_id,
                    COALESCE(SUM(i.quantity), 0) as sheets,
                    COALESCE(SUM(
                        CASE
                            WHEN COALESCE(i.wing_area, 0) > 0 THEN i.wing_area
                            WHEN COALESCE(i.molding_length, 0) <= 0 AND COALESCE(i.height, 0) > 0 AND COALESCE(i.width, 0) > 55
                                THEN (i.height * i.width * GREATEST(1, COALESCE(i.quantity, 1))) / 1000000
                            ELSE 0
                        END
                    ), 0) as area
                ")
                ->get();
            foreach ($acRows as $r) {
                $oid = (int) $r->order_id;
                $map[$oid]['sheets'] = ($map[$oid]['sheets'] ?? 0) + (float) $r->sheets;
                $map[$oid]['area']   = ($map[$oid]['area'] ?? 0) + (float) $r->area;
            }

            $glRows = DB::table('glass_order_items as i')
                ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                ->whereIn('s.order_id', $idChunk)
                ->groupBy('s.order_id')
                ->selectRaw("
                    s.order_id,
                    COALESCE(SUM(i.wing_quantity), 0) as sheets,
                    COALESCE(SUM(
                        CASE
                            WHEN COALESCE(i.area_m2, 0) > 0 THEN i.area_m2
                            WHEN COALESCE(i.height, 0) > 0 AND COALESCE(i.width, 0) > 0
                                THEN (i.height * i.width * GREATEST(1, COALESCE(i.wing_quantity, 1))) / 1000000
                            ELSE 0
                        END
                    ), 0) as area
                ")
                ->get();
            foreach ($glRows as $r) {
                $oid = (int) $r->order_id;
                $map[$oid]['sheets'] = ($map[$oid]['sheets'] ?? 0) + (float) $r->sheets;
                $map[$oid]['area']   = ($map[$oid]['area'] ?? 0) + (float) $r->area;
            }

            $mlRows = DB::table('min_late_order_items as i')
                ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                ->whereIn('s.order_id', $idChunk)
                ->get(['s.order_id', 'i.quantity', 'i.size']);
            foreach ($mlRows as $mlr) {
                $oid = (int) $mlr->order_id;
                $qty = (float) ($mlr->quantity ?? 0);
                $map[$oid]['sheets'] = ($map[$oid]['sheets'] ?? 0) + $qty;
                $size = is_string($mlr->size ?? null) ? (json_decode($mlr->size, true) ?? []) : [];
                $h = (float) ($size['height'] ?? $size['dai'] ?? 0);
                $w = (float) ($size['width'] ?? $size['rong'] ?? 0);
                if ($h > 0 && $w > 0) {
                    $map[$oid]['area'] = ($map[$oid]['area'] ?? 0) + ($h * $w * max(1, $qty)) / 1000000;
                }
            }
        }

        return $map;
    }

    /**
     * Áp dụng các bộ lọc Excel theo cột từ query params excel_filters[...] lên Order query.
     */
    protected function applyOrderExcelFilters($query, Request $request, bool $isViewingNhapKho, ?string $excludeCol = null): void
    {
        $filters = ExcelFilterHelper::parseFilters($request, $excludeCol);
        if (empty($filters)) return;

        foreach ($filters as $col => $rule) {
            switch ($col) {
                case 'order_code':
                    ExcelFilterHelper::applyStringSqlFilter(
                        $query,
                        "COALESCE(NULLIF(TRIM(orders.order_code), ''), CONCAT('Đơn nháp #', orders.id))",
                        $rule
                    );
                    break;

                case 'type':
                    $typeSql = "CASE WHEN orders.relation_type = 'rework' THEN 'rework' ELSE COALESCE(NULLIF(TRIM(orders.type), ''), '__EMPTY__') END";
                    if (!empty($rule['values'])) {
                        $vals = $rule['values'];
                        if (in_array(ExcelFilterHelper::NONE_TOKEN, $vals, true)) {
                            $query->whereRaw('1 = 0');
                        } else {
                            $placeholders = implode(',', array_fill(0, count($vals), '?'));
                            $query->whereRaw("({$typeSql}) IN ({$placeholders})", $vals);
                        }
                    }
                    if (!empty($rule['op']) && $rule['val'] !== '') {
                        $labelSql = "CASE
                            WHEN orders.relation_type = 'rework' THEN 'Sửa tấm'
                            WHEN orders.type = 'acrylic' THEN 'Acrylic'
                            WHEN orders.type = 'min_late' THEN 'Min-Late'
                            WHEN orders.type = 'min_late_bm' THEN 'Min-Late BM'
                            WHEN orders.type = 'glass' THEN 'Glass'
                            WHEN orders.type = 'Flywood' THEN 'Flywood'
                            WHEN orders.type = 'lic' THEN 'Gia công lic'
                            WHEN orders.type = 'service' THEN 'Dịch vụ & Vật tư'
                            ELSE COALESCE(orders.type, '') END";
                        ExcelFilterHelper::applyStringSqlOp($query, $labelSql, $rule['op'], $rule['val']);
                    }
                    break;

                case 'status':
                    $statusSql = "CASE
                        WHEN orders.rejected_step = 'sale_pending' AND orders.edit_reason IS NOT NULL AND orders.edit_reason != '' THEN 'sale_edit'
                        WHEN orders.edit_reason IS NOT NULL AND orders.edit_reason != '' THEN 'edit_requested'
                        ELSE orders.status END";
                    if (!empty($rule['values'])) {
                        $vals = $rule['values'];
                        if (in_array(ExcelFilterHelper::NONE_TOKEN, $vals, true)) {
                            $query->whereRaw('1 = 0');
                        } else {
                            $placeholders = implode(',', array_fill(0, count($vals), '?'));
                            $query->whereRaw("({$statusSql}) IN ({$placeholders})", $vals);
                        }
                    }
                    if (!empty($rule['op']) && $rule['val'] !== '') {
                        $labelSql = "CASE
                            WHEN orders.rejected_step = 'sale_pending' AND orders.edit_reason IS NOT NULL AND orders.edit_reason != '' THEN 'Chờ KT mở sửa'
                            WHEN orders.edit_reason IS NOT NULL AND orders.edit_reason != '' THEN 'Yêu cầu sửa'
                            WHEN orders.status = 'pending' THEN 'Chờ xử lý'
                            WHEN orders.status = 'transferred' THEN 'Chuyển sản xuất'
                            WHEN orders.status = 'in_production' THEN 'Đang sản xuất'
                            WHEN orders.status = 'completed' THEN 'Hoàn thành'
                            WHEN orders.status = 'cancelled' THEN 'Đã hủy'
                            WHEN orders.status = 'draft' THEN 'Nháp'
                            ELSE COALESCE(orders.status, '') END";
                        ExcelFilterHelper::applyStringSqlOp($query, $labelSql, $rule['op'], $rule['val']);
                    }
                    break;

                case 'invoice_status':
                    $lookup = $this->buildOrderInvoiceLookup();
                    if (!empty($rule['values'])) {
                        $vals = $rule['values'];
                        if (in_array(ExcelFilterHelper::NONE_TOKEN, $vals, true)) {
                            $query->whereRaw('1 = 0');
                        } else {
                            $wantIssued = in_array('issued', $vals, true);
                            $wantDraft = in_array('draft', $vals, true);
                            $wantNone = in_array(ExcelFilterHelper::EMPTY_TOKEN, $vals, true);
                            $issuedIds = $lookup['issued_order_ids'];
                            $draftIds = $lookup['draft_order_ids'];
                            $anyIds = $lookup['any_order_ids'];

                            $query->where(function ($sub) use ($wantIssued, $wantDraft, $wantNone, $issuedIds, $draftIds, $anyIds) {
                                if ($wantIssued) {
                                    if (!empty($issuedIds)) {
                                        $sub->orWhereIn('orders.id', $issuedIds);
                                    } else {
                                        $sub->orWhereRaw('1 = 0');
                                    }
                                }
                                if ($wantDraft) {
                                    if (!empty($draftIds)) {
                                        $sub->orWhereIn('orders.id', $draftIds);
                                    } else {
                                        $sub->orWhereRaw('1 = 0');
                                    }
                                }
                                if ($wantNone) {
                                    if (!empty($anyIds)) {
                                        $sub->orWhereNotIn('orders.id', $anyIds);
                                    } else {
                                        $sub->orWhereRaw('1 = 1');
                                    }
                                }
                            });
                        }
                    }
                    if (!empty($rule['op']) && $rule['val'] !== '') {
                        $op = $rule['op'];
                        $vTxt = $rule['val'];
                        $matchedOrderIds = [];
                        $allIds = (clone $query)->pluck('orders.id')->all();
                        foreach ($allIds as $oid) {
                            $info = $lookup['by_order_id'][$oid] ?? ['status' => 'none', 'invoices' => []];
                            $stLabel = match ($info['status']) {
                                'issued' => 'Đã xuất HĐ',
                                'draft'  => 'HĐ Nháp',
                                default  => 'Chưa xuất HĐ',
                            };
                            $nos = implode(', ', array_filter(array_map(fn ($inv) => $inv['invoice_no'] ?? '', $info['invoices'])));
                            $haystack = trim($stLabel . ' ' . $nos);
                            if (ExcelFilterHelper::matchesRule($haystack, $haystack, ['op' => $op, 'val' => $vTxt], false)) {
                                $matchedOrderIds[] = (int) $oid;
                            }
                        }
                        $query->whereIn('orders.id', empty($matchedOrderIds) ? [-1] : $matchedOrderIds);
                    }
                    break;

                case 'warehouse':
                    if (!empty($rule['values'])) {
                        $vals = $rule['values'];
                        if (in_array(ExcelFilterHelper::NONE_TOKEN, $vals, true)) {
                            $query->whereRaw('1 = 0');
                        } else {
                            $query->where(function ($sub) use ($vals) {
                                foreach ($vals as $v) {
                                    if ($v === 'completed_both') {
                                        $sub->orWhere(fn ($q) => $q->whereHas('issues')->whereHas('receipts'));
                                    } elseif ($v === 'issue_only') {
                                        $sub->orWhere(fn ($q) => $q->whereHas('issues')->whereDoesntHave('receipts'));
                                    } elseif ($v === 'receipt_only') {
                                        $sub->orWhere(fn ($q) => $q->whereDoesntHave('issues')->whereHas('receipts'));
                                    } elseif ($v === 'none') {
                                        $sub->orWhere(fn ($q) => $q->whereDoesntHave('issues')->whereDoesntHave('receipts'));
                                    }
                                }
                            });
                        }
                    }
                    if (!empty($rule['op']) && $rule['val'] !== '') {
                        $vTxt = $rule['val'];
                        if ($rule['op'] === 'contains') {
                            $query->where(function ($sub) use ($vTxt) {
                                $sub->whereHas('issues', fn ($iq) => $iq->where('code', 'like', "%{$vTxt}%"))
                                    ->orWhereHas('receipts', fn ($rq) => $rq->where('code', 'like', "%{$vTxt}%"));
                            });
                        }
                    }
                    break;

                case 'construction_name':
                    ExcelFilterHelper::applyStringSqlFilter($query, 'orders.customer_name', $rule);
                    break;

                case 'customer_name':
                    if (!empty($rule['values'])) {
                        $vals = $rule['values'];
                        if (in_array(ExcelFilterHelper::NONE_TOKEN, $vals, true)) {
                            $query->whereRaw('1 = 0');
                        } elseif (!$isViewingNhapKho) {
                            $wantEmpty = in_array(ExcelFilterHelper::EMPTY_TOKEN, $vals, true);
                            $ids = array_values(array_filter($vals, fn ($v) => is_numeric($v)));
                            $query->where(function ($sub) use ($wantEmpty, $ids) {
                                if ($wantEmpty) $sub->whereNull('orders.customer_id');
                                if (!empty($ids)) $sub->orWhereIn('orders.customer_id', $ids);
                            });
                        }
                    }
                    if (!empty($rule['op']) && $rule['val'] !== '') {
                        $vTxt = $rule['val'];
                        $op = $rule['op'];
                        $query->whereHas('customer', function ($cq) use ($op, $vTxt) {
                            ExcelFilterHelper::applyStringSqlOp(
                                $cq,
                                "CONCAT(COALESCE(customers.name, ''), ' ', COALESCE(customers.customer_code, ''))",
                                $op,
                                $vTxt
                            );
                        });
                    }
                    break;

                case 'market_groups':
                    if (!empty($rule['values'])) {
                        $vals = $rule['values'];
                        if (in_array(ExcelFilterHelper::NONE_TOKEN, $vals, true)) {
                            $query->whereRaw('1 = 0');
                        } elseif (!$isViewingNhapKho) {
                            $wantEmpty = in_array(ExcelFilterHelper::EMPTY_TOKEN, $vals, true);
                            $gIds = array_values(array_filter($vals, fn ($v) => is_numeric($v)));
                            $query->where(function ($sub) use ($wantEmpty, $gIds) {
                                if ($wantEmpty) {
                                    $sub->whereNull('orders.customer_id')
                                        ->orWhereHas('customer', function ($cq) {
                                            $cq->whereNull('customers.market_group_id')
                                               ->whereDoesntHave('marketGroups');
                                        });
                                }
                                if (!empty($gIds)) {
                                    $sub->orWhereHas('customer', function ($cq) use ($gIds) {
                                        $cq->whereIn('customers.market_group_id', $gIds)
                                           ->orWhereHas('marketGroups', fn ($mq) => $mq->whereIn('market_groups.id', $gIds));
                                    });
                                }
                            });
                        }
                    }
                    if (!empty($rule['op']) && $rule['val'] !== '') {
                        $vTxt = $rule['val'];
                        $op = $rule['op'];
                        $query->whereHas('customer', function ($cq) use ($op, $vTxt) {
                            $cq->whereHas('marketGroup', fn ($mq) => ExcelFilterHelper::applyStringSqlOp($mq, 'market_groups.name', $op, $vTxt))
                               ->orWhereHas('marketGroups', fn ($mq) => ExcelFilterHelper::applyStringSqlOp($mq, 'market_groups.name', $op, $vTxt));
                        });
                    }
                    break;

                case 'creator':
                    if (!empty($rule['values'])) {
                        $vals = $rule['values'];
                        if (in_array(ExcelFilterHelper::NONE_TOKEN, $vals, true)) {
                            $query->whereRaw('1 = 0');
                        } else {
                            $wantEmpty = in_array(ExcelFilterHelper::EMPTY_TOKEN, $vals, true);
                            $uIds = array_values(array_filter($vals, fn ($v) => is_numeric($v)));
                            $query->where(function ($sub) use ($wantEmpty, $uIds) {
                                if ($wantEmpty) $sub->whereNull('orders.created_by');
                                if (!empty($uIds)) $sub->orWhereIn('orders.created_by', $uIds);
                            });
                        }
                    }
                    if (!empty($rule['op']) && $rule['val'] !== '') {
                        $vTxt = $rule['val'];
                        $op = $rule['op'];
                        $query->whereHas('creator', function ($uq) use ($op, $vTxt) {
                            ExcelFilterHelper::applyStringSqlOp($uq, 'users.name', $op, $vTxt);
                        });
                    }
                    break;

                case 'sheets':
                case 'area':
                    $candidateRows = (clone $query)->get(['orders.id', 'orders.relation_type']);
                    $nonReworkIds = $candidateRows->where('relation_type', '!=', 'rework')->pluck('id')->all();
                    $statsMap = $this->computeOrderSheetsAndAreaMap($nonReworkIds);
                    $matchedIds = [];
                    foreach ($candidateRows as $cr) {
                        $num = $cr->relation_type === 'rework' ? 0.0 : (float) ($statsMap[$cr->id][$col] ?? 0.0);
                        $num = $col === 'area' ? round($num, 2) : round($num, 1);
                        $tok = $num <= 0 ? ExcelFilterHelper::EMPTY_TOKEN : (string) $num;
                        $lbl = $num <= 0 ? '(Trống)' : ($col === 'area' ? number_format($num, 2, ',', '.') : (string) $num);
                        if (ExcelFilterHelper::matchesRule($tok === ExcelFilterHelper::EMPTY_TOKEN ? '' : (string) $num, $lbl, $rule, true)) {
                            $matchedIds[] = $cr->id;
                        }
                    }
                    $query->whereIn('orders.id', empty($matchedIds) ? [-1] : $matchedIds);
                    break;

                case 'total_amount':
                    ExcelFilterHelper::applyNumericSqlFilter($query, 'orders.total_amount', $rule, -3);
                    break;

                case 'approval':
                    $appSql = "CASE
                        WHEN orders.rejected_step = 'sale_pending' AND orders.edit_reason IS NOT NULL AND orders.edit_reason != '' THEN 'sale_edit'
                        WHEN orders.edit_reason IS NOT NULL AND orders.edit_reason != '' THEN 'edit_req'
                        WHEN orders.accountant_approved_by IS NOT NULL AND orders.technical_approved_by IS NOT NULL THEN 'both'
                        WHEN orders.accountant_approved_by IS NOT NULL THEN 'acc_only'
                        ELSE 'none' END";
                    if (!empty($rule['values'])) {
                        $vals = $rule['values'];
                        if (in_array(ExcelFilterHelper::NONE_TOKEN, $vals, true)) {
                            $query->whereRaw('1 = 0');
                        } else {
                            $placeholders = implode(',', array_fill(0, count($vals), '?'));
                            $query->whereRaw("({$appSql}) IN ({$placeholders})", $vals);
                        }
                    }
                    if (!empty($rule['op']) && $rule['val'] !== '') {
                        $labelSql = "CASE
                            WHEN orders.rejected_step = 'sale_pending' AND orders.edit_reason IS NOT NULL AND orders.edit_reason != '' THEN 'Chờ KT mở sửa'
                            WHEN orders.edit_reason IS NOT NULL AND orders.edit_reason != '' THEN 'Cần sửa đơn'
                            WHEN orders.accountant_approved_by IS NOT NULL AND orders.technical_approved_by IS NOT NULL THEN 'Đã duyệt (2/2)'
                            WHEN orders.accountant_approved_by IS NOT NULL THEN 'KT đã duyệt (1/2)'
                            ELSE 'Chờ duyệt (0/2)' END";
                        ExcelFilterHelper::applyStringSqlOp($query, $labelSql, $rule['op'], $rule['val']);
                    }
                    break;

                case 'phone':
                    ExcelFilterHelper::applyStringSqlFilter($query, 'orders.phone', $rule);
                    break;

                case 'order_date':
                case 'updated_at':
                case 'deadline':
                    $expr = $col === 'order_date' ? 'COALESCE(orders.order_date, orders.created_at)' : "orders.{$col}";
                    ExcelFilterHelper::applyDateSqlFilter($query, $expr, $rule);
                    break;
            }
        }
    }

    /**
     * Sắp xếp toàn bộ bảng /orders theo cột Excel người dùng chọn.
     */
    protected function applyOrderExcelSort($query, string $col, string $dir): void
    {
        $direction = strtoupper($dir) === 'DESC' ? 'DESC' : 'ASC';

        switch ($col) {
            case 'order_code':
                $query->orderByRaw("COALESCE(NULLIF(TRIM(orders.order_code), ''), CONCAT('Đơn nháp #', orders.id)) {$direction}");
                break;
            case 'type':
                $query->orderByRaw("CASE WHEN orders.relation_type = 'rework' THEN 'Sửa tấm' ELSE COALESCE(orders.type, '') END {$direction}");
                break;
            case 'status':
                $query->orderByRaw("COALESCE(orders.status, '') {$direction}");
                break;
            case 'invoice_status':
                $lookup = $this->buildOrderInvoiceLookup();
                $issuedList = implode(',', array_map('intval', $lookup['issued_order_ids'])) ?: '0';
                $draftList = implode(',', array_map('intval', $lookup['draft_order_ids'])) ?: '0';
                $query->orderByRaw("(CASE WHEN orders.id IN ({$issuedList}) THEN 2 WHEN orders.id IN ({$draftList}) THEN 1 ELSE 0 END) {$direction}");
                break;
            case 'warehouse':
                $query->orderByRaw("((SELECT COUNT(*) FROM inventory_issues WHERE inventory_issues.order_id = orders.id) > 0) {$direction}, ((SELECT COUNT(*) FROM inventory_receipts WHERE inventory_receipts.order_id = orders.id) > 0) {$direction}");
                break;
            case 'construction_name':
                $query->orderByRaw("COALESCE(orders.customer_name, '') {$direction}");
                break;
            case 'customer_name':
                $query->orderByRaw("COALESCE((SELECT name FROM customers WHERE customers.id = orders.customer_id LIMIT 1), '') {$direction}");
                break;
            case 'market_groups':
                $query->orderByRaw("COALESCE((SELECT mg.name FROM customers c INNER JOIN market_groups mg ON mg.id = c.market_group_id WHERE c.id = orders.customer_id LIMIT 1), '') {$direction}");
                break;
            case 'creator':
                $query->orderByRaw("COALESCE((SELECT u.name FROM users u WHERE u.id = orders.created_by LIMIT 1), '') {$direction}");
                break;
            case 'sheets':
            case 'area':
                $rows = (clone $query)->get(['orders.id', 'orders.relation_type']);
                $nonReworkIds = $rows->where('relation_type', '!=', 'rework')->pluck('id')->all();
                $statsMap = $this->computeOrderSheetsAndAreaMap($nonReworkIds);
                $ids = $rows->pluck('id')->all();
                usort($ids, function ($a, $b) use ($statsMap, $col, $direction) {
                    $va = (float) ($statsMap[$a][$col] ?? 0.0);
                    $vb = (float) ($statsMap[$b][$col] ?? 0.0);
                    return $direction === 'DESC' ? ($vb <=> $va) : ($va <=> $vb);
                });
                if (!empty($ids)) {
                    $query->orderByRaw('FIELD(orders.id, ' . implode(',', array_map('intval', $ids)) . ')');
                }
                break;
            case 'total_amount':
                $query->orderByRaw("COALESCE(orders.total_amount, 0) {$direction}");
                break;
            case 'approval':
                $query->orderByRaw("(CASE WHEN orders.accountant_approved_by IS NOT NULL AND orders.technical_approved_by IS NOT NULL THEN 3 WHEN orders.accountant_approved_by IS NOT NULL THEN 2 WHEN orders.rejected_step = 'sale_pending' THEN 1 ELSE 0 END) {$direction}");
                break;
            case 'phone':
                $query->orderByRaw("COALESCE(orders.phone, '') {$direction}");
                break;
            case 'order_date':
                $query->orderByRaw("COALESCE(orders.order_date, orders.created_at) {$direction}");
                break;
            case 'updated_at':
                $query->orderByRaw("orders.updated_at {$direction}");
                break;
            case 'deadline':
                $query->orderByRaw("orders.deadline IS NULL ASC, orders.deadline {$direction}");
                break;
        }
        $query->orderBy('orders.id', 'desc');
    }

    /**
     * Bản đồ đối chiếu từng order_id với các hóa đơn điện tử V-Invoice (issued / draft).
     */
    protected function buildOrderInvoiceLookup(): array
    {
        if ($this->orderInvoiceLookupCache !== null) {
            return $this->orderInvoiceLookupCache;
        }

        $byOrder = [];
        $issuedIds = [];
        $draftIds = [];
        $anyLinkedIds = [];

        $invoices = ElectronicInvoice::whereIn('status', ['issued', 'draft'])
            ->whereNotNull('order_ids')
            ->orderByDesc('id')
            ->get([
                'id',
                'order_ids',
                'invoice_no',
                'template_code',
                'invoice_series',
                'status',
                'issued_at',
            ]);

        foreach ($invoices as $inv) {
            $oIds = is_array($inv->order_ids) ? $inv->order_ids : [];
            foreach ($oIds as $rawOid) {
                $oid = (int) $rawOid;
                if ($oid <= 0) {
                    continue;
                }
                if (!isset($byOrder[$oid])) {
                    $byOrder[$oid] = ['status' => 'none', 'invoices' => []];
                }
                $byOrder[$oid]['invoices'][] = [
                    'id'             => $inv->id,
                    'invoice_no'     => $inv->invoice_no,
                    'template_code'  => $inv->template_code,
                    'invoice_series' => $inv->invoice_series,
                    'status'         => $inv->status,
                    'issued_at'      => $inv->issued_at?->format('d/m/Y H:i'),
                ];
                if ($inv->status === 'issued') {
                    $byOrder[$oid]['status'] = 'issued';
                } elseif ($inv->status === 'draft' && $byOrder[$oid]['status'] !== 'issued') {
                    $byOrder[$oid]['status'] = 'draft';
                }
            }
        }

        foreach ($byOrder as $oid => $info) {
            $anyLinkedIds[] = (int) $oid;
            if ($info['status'] === 'issued') {
                $issuedIds[] = (int) $oid;
            } elseif ($info['status'] === 'draft') {
                $draftIds[] = (int) $oid;
            }
        }

        return $this->orderInvoiceLookupCache = [
            'by_order_id'      => $byOrder,
            'issued_order_ids' => $issuedIds,
            'draft_order_ids'  => $draftIds,
            'any_order_ids'    => $anyLinkedIds,
        ];
    }
}
