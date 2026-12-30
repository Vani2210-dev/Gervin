<?php

namespace App\Http\Controllers;

use App\Models\AcrylicOrderItemCode;
use App\Models\GlassOrderItemCode;
use App\Models\MinLateOrderItemCode;
use App\Models\Order;
use App\Models\PackingPackage;
use App\Models\PackingPackageItem;
use App\Services\ProcessOrderSummaryService;
use App\Services\ZebraPrinterService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class PackingPackageController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:view packing')->only(['index', 'show', 'print', 'printZebra', 'getPrinterSettings', 'checkPrinterConnection', 'getPrinterHistory', 'getPackagePrintDataJson']);
        $this->middleware('permission:add packing')->only(['store', 'scanByOrder', 'storeItem', 'update', 'reopen', 'savePrinterSettings', 'printSimpleTest', 'exitDiagnostics', 'recoverZpl']);
        $this->middleware('permission:delete packing')->only(['destroyItem', 'destroy']);
        $this->middleware('permission:complete packing')->only(['complete']);
    }

    public function index(Request $request)
    {
        // Lấy số lượng hiển thị trên trang của danh sách đang đóng gói (mặc định 15)
        $perPageDraft = intval($request->input('draft_per_page', 15));
        if ($perPageDraft <= 0) {
            $perPageDraft = 15;
        }

        // Lấy số lượng hiển thị trên trang của danh sách đã hoàn tất (mặc định 15)
        $perPageCompleted = intval($request->input('completed_per_page', 15));
        if ($perPageCompleted <= 0) {
            $perPageCompleted = 15;
        }

        $search = trim((string) $request->input('search', ''));
        $globalPlanMap = app(ProcessOrderSummaryService::class)->getGlobalPlanPositionMap();

        // Phân trang danh sách đang đóng gói (sắp xếp khớp /orders/sequence: Ưu tiên -> Hạn giao -> Ngày đơn -> ID)
        $draftQuery = PackingPackage::with('packer')
            ->withCount('packagedItems as items_count')
            ->withCount('items as total_items_count')
            ->where('status', 'draft');
        $this->applyDateFilter($draftQuery, $request, 'created_at');
        $this->applyPackingSearchFilter($draftQuery, $search);

        $allDrafts = $draftQuery->orderByDesc('id')->get();
        $draftPriorityMeta = $this->resolvePackagePlanPriorityMap($allDrafts->pluck('id')->all());
        $sortedDrafts = $allDrafts->sort(function ($a, $b) use ($draftPriorityMeta) {
            $ma = $draftPriorityMeta[$a->id] ?? ['priority' => 0, 'deadline_ts' => PHP_INT_MAX, 'order_date_ts' => PHP_INT_MAX, 'order_id' => PHP_INT_MAX];
            $mb = $draftPriorityMeta[$b->id] ?? ['priority' => 0, 'deadline_ts' => PHP_INT_MAX, 'order_date_ts' => PHP_INT_MAX, 'order_id' => PHP_INT_MAX];
            if ($ma['priority'] !== $mb['priority']) {
                return $mb['priority'] <=> $ma['priority'];
            }
            if ($ma['deadline_ts'] !== $mb['deadline_ts']) {
                return $ma['deadline_ts'] <=> $mb['deadline_ts'];
            }
            if ($ma['order_date_ts'] !== $mb['order_date_ts']) {
                return $ma['order_date_ts'] <=> $mb['order_date_ts'];
            }
            if ($ma['order_id'] !== $mb['order_id']) {
                return $ma['order_id'] <=> $mb['order_id'];
            }
            return $b->id <=> $a->id;
        })->values();

        $draftPage = max(1, (int) $request->input('draft_page', 1));
        $draftPackages = new \Illuminate\Pagination\LengthAwarePaginator(
            $sortedDrafts->forPage($draftPage, $perPageDraft)->values(),
            $sortedDrafts->count(),
            $perPageDraft,
            $draftPage,
            [
                'path'     => $request->url(),
                'pageName' => 'draft_page',
                'query'    => $request->except('draft_page'),
            ]
        );

        // Phân trang danh sách đã hoàn tất
        $completedQuery = PackingPackage::with('packer')
            ->withCount('packagedItems as items_count')
            ->withCount('items as total_items_count')
            ->where('status', 'completed')
            ->latest();
        $this->applyDateFilter($completedQuery, $request, 'created_at');
        $this->applyPackingSearchFilter($completedQuery, $search);
        $completedPackages = $completedQuery->paginate($perPageCompleted, ['*'], 'completed_page')
            ->withQueryString();

        // Nạp mã đơn hàng liên quan cho các kiện trên trang hiện tại (tránh N+1)
        $allPackages = $draftPackages->getCollection()->concat($completedPackages->getCollection());
        if ($allPackages->isNotEmpty()) {
            $allPackages->load(['packagedItems.itemCode', 'items.itemCode']);
            $allCodes = $allPackages->flatMap(function ($pkg) {
                $pkgItems = $pkg->packagedItems->isNotEmpty() ? $pkg->packagedItems : $pkg->items;
                return $pkgItems->map(fn ($it) => $it->itemCode)->filter();
            });
            $this->loadMorphCodeRelations($allCodes);

            $nowTs = time();
            $referencedOrderIds = [];
            foreach ($allPackages as $pkg) {
                $pkgItems = $pkg->packagedItems->isNotEmpty() ? $pkg->packagedItems : $pkg->items;
                $ordersMap = [];
                $earliestDeadlineTs = null;
                $allOrdersDone = true;
                foreach ($pkgItems as $pkgItem) {
                    $code = $pkgItem->itemCode;
                    $order = null;
                    if ($code instanceof AcrylicOrderItemCode) {
                        $order = $code->acrylicOrderItem?->orderSupply?->order;
                    } elseif ($code instanceof GlassOrderItemCode) {
                        $order = $code->glassOrderItem?->orderSupply?->order;
                    } elseif ($code instanceof MinLateOrderItemCode) {
                        $order = $code->minLateOrderItem?->orderSupply?->order;
                    }
                    if ($order && !isset($ordersMap[$order->id])) {
                        $referencedOrderIds[$order->id] = true;
                        $ordersMap[$order->id] = [
                            'id' => $order->id,
                            'order_code' => $order->order_code ?: ('Đơn nháp #' . $order->id),
                        ];
                        if (($order->status ?? '') !== 'completed') {
                            $allOrdersDone = false;
                        }
                        $rawDeadline = $order->deadline ?? null;
                        if (!empty($rawDeadline) && $rawDeadline !== '0000-00-00' && $rawDeadline !== '0000-00-00 00:00:00') {
                            $dlTs = strtotime((string) $rawDeadline);
                            if ($dlTs !== false && ($earliestDeadlineTs === null || $dlTs < $earliestDeadlineTs)) {
                                $earliestDeadlineTs = $dlTs;
                            }
                        }
                    }
                }
                $pkg->order_codes = array_values($ordersMap);
                $pkg->formatted_deadline = $earliestDeadlineTs !== null ? date('H:i d/m', $earliestDeadlineTs) : null;
                $isPkgDone = ($pkg->status === 'completed' && !empty($pkg->delivered_at)) || (!empty($ordersMap) && $allOrdersDone);
                $pkg->is_deadline_overdue = !$isPkgDone && $earliestDeadlineTs !== null && $earliestDeadlineTs < $nowTs;
                $pkg->is_deadline_urgent = !$isPkgDone && $earliestDeadlineTs !== null && !$pkg->is_deadline_overdue && ($earliestDeadlineTs - $nowTs) <= 86400;
            }

            $orderPackingSummaryMap = $this->resolveOrderPackingSummaryMap(array_keys($referencedOrderIds));
            foreach ($allPackages as $pkg) {
                $enrichedOrders = [];
                $bestPlanPos = null;
                $pkgPrioritized = false;
                foreach ($pkg->order_codes ?? [] as $ordInfo) {
                    $oid = (int) $ordInfo['id'];
                    $stats = $orderPackingSummaryMap[$oid] ?? [
                        'total_plates' => 0,
                        'packed_plates' => 0,
                        'total_packages' => 0,
                        'completed_packages' => 0,
                        'draft_package_id' => null,
                        'draft_package_name' => null,
                    ];
                    $planMeta = $globalPlanMap[$oid] ?? null;
                    $planPos = $planMeta['plan_position'] ?? null;
                    $isOrdPrio = !empty($planMeta['is_prioritized']);
                    if ($planPos !== null && ($bestPlanPos === null || $planPos < $bestPlanPos)) {
                        $bestPlanPos = $planPos;
                    }
                    if ($isOrdPrio) {
                        $pkgPrioritized = true;
                    }
                    $enrichedOrders[] = array_merge($ordInfo, $stats, [
                        'plan_position' => $planPos,
                        'is_prioritized' => $isOrdPrio,
                    ]);
                }
                $pkg->order_codes = $enrichedOrders;
                $pkg->plan_position = $bestPlanPos;
                $pkg->is_prioritized = $pkgPrioritized;
            }
        }

        return view('packing.index', [
            'draftPackages'     => $draftPackages,
            'completedPackages' => $completedPackages,
            'perPageDraft'      => $perPageDraft,
            'perPageCompleted'  => $perPageCompleted,
            'search'            => $search,
        ]);
    }

    /**
     * Tính tổng tấm của đơn hàng, số tấm đã đóng gói và tổng số gói (đã xong / tổng) theo từng order_id.
     */
    private function resolveOrderPackingSummaryMap(array $orderIds): array
    {
        if (empty($orderIds)) {
            return [];
        }

        $sources = [
            ['class' => AcrylicOrderItemCode::class, 'code_table' => 'acrylic_order_item_codes', 'item_table' => 'acrylic_order_items', 'fk' => 'acrylic_order_item_id', 'qty_expr' => 'i.quantity'],
            ['class' => GlassOrderItemCode::class,   'code_table' => 'glass_order_item_codes',   'item_table' => 'glass_order_items',   'fk' => 'glass_order_item_id',   'qty_expr' => 'COALESCE(i.wing_quantity, 0)'],
            ['class' => MinLateOrderItemCode::class, 'code_table' => 'min_late_order_item_codes', 'item_table' => 'min_late_order_items', 'fk' => 'min_late_order_item_id', 'qty_expr' => 'i.quantity'],
        ];

        $map = [];
        foreach ($orderIds as $oid) {
            $map[(int) $oid] = [
                'total_plates' => 0,
                'fallback_qty' => 0,
                'packed_codes' => [],
                'all_pkg_ids' => [],
                'completed_pkg_ids' => [],
            ];
        }

        foreach ($sources as $src) {
            $codeCounts = \Illuminate\Support\Facades\DB::table($src['code_table'] . ' as c')
                ->join($src['item_table'] . ' as i', 'c.' . $src['fk'], '=', 'i.id')
                ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                ->whereIn('s.order_id', $orderIds)
                ->groupBy('s.order_id')
                ->selectRaw('s.order_id, COUNT(DISTINCT c.product_id) as cnt')
                ->pluck('cnt', 'order_id');

            foreach ($codeCounts as $oid => $cnt) {
                $map[(int) $oid]['total_plates'] += (int) $cnt;
            }

            $qtySums = \Illuminate\Support\Facades\DB::table($src['item_table'] . ' as i')
                ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                ->whereIn('s.order_id', $orderIds)
                ->groupBy('s.order_id')
                ->selectRaw('s.order_id, SUM(' . $src['qty_expr'] . ') as qty_sum')
                ->pluck('qty_sum', 'order_id');

            foreach ($qtySums as $oid => $qty) {
                $map[(int) $oid]['fallback_qty'] += (int) round((float) $qty);
            }

            $pkgRows = \Illuminate\Support\Facades\DB::table('packing_package_items as ppi')
                ->join('packing_packages as pp', 'ppi.packing_package_id', '=', 'pp.id')
                ->join($src['code_table'] . ' as c', 'ppi.item_code_id', '=', 'c.product_id')
                ->join($src['item_table'] . ' as i', 'c.' . $src['fk'], '=', 'i.id')
                ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                ->where('ppi.item_code_type', $src['class'])
                ->whereIn('s.order_id', $orderIds)
                ->select(['s.order_id', 'ppi.packing_package_id', 'pp.status as pkg_status', 'ppi.item_code_id', 'ppi.is_packaged'])
                ->get();

            foreach ($pkgRows as $pr) {
                $oid = (int) $pr->order_id;
                $pid = (int) $pr->packing_package_id;
                $map[$oid]['all_pkg_ids'][$pid] = true;
                if ($pr->pkg_status === 'completed') {
                    $map[$oid]['completed_pkg_ids'][$pid] = true;
                }
                if (!empty($pr->is_packaged) && !empty($pr->item_code_id)) {
                    $map[$oid]['packed_codes'][(string) $pr->item_code_id] = true;
                }
            }
        }

        $result = [];
        foreach ($map as $oid => $raw) {
            $total = $raw['total_plates'] > 0 ? $raw['total_plates'] : $raw['fallback_qty'];
            $result[$oid] = [
                'total_plates'       => $total,
                'packed_plates'      => count($raw['packed_codes']),
                'total_packages'     => count($raw['all_pkg_ids']),
                'completed_packages' => count($raw['completed_pkg_ids']),
            ];
        }

        return $result;
    }

    /**
     * Lấy thông tin độ ưu tiên & hạn giao từ đơn hàng gắn với danh sách kiện đóng gói.
     */
    private function resolvePackagePlanPriorityMap(array $packageIds): array
    {
        if (empty($packageIds)) {
            return [];
        }

        $hasPriority = \Illuminate\Support\Facades\Schema::hasColumn('orders', 'production_priority');
        $sources = [
            ['class' => AcrylicOrderItemCode::class, 'code_table' => 'acrylic_order_item_codes', 'item_table' => 'acrylic_order_items', 'fk' => 'acrylic_order_item_id'],
            ['class' => GlassOrderItemCode::class,   'code_table' => 'glass_order_item_codes',   'item_table' => 'glass_order_items',   'fk' => 'glass_order_item_id'],
            ['class' => MinLateOrderItemCode::class, 'code_table' => 'min_late_order_item_codes', 'item_table' => 'min_late_order_items', 'fk' => 'min_late_order_item_id'],
        ];

        $map = [];
        foreach ($sources as $src) {
            $rows = DB::table('packing_package_items as ppi')
                ->join($src['code_table'] . ' as c', function ($join) use ($src) {
                    $join->on('ppi.item_code_id', '=', 'c.product_id')
                         ->where('ppi.item_code_type', '=', $src['class']);
                })
                ->join($src['item_table'] . ' as i', 'c.' . $src['fk'], '=', 'i.id')
                ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                ->join('orders as o', 's.order_id', '=', 'o.id')
                ->whereIn('ppi.packing_package_id', $packageIds)
                ->groupBy('ppi.packing_package_id')
                ->selectRaw('ppi.packing_package_id as pkg_id, ' . ($hasPriority ? 'MAX(COALESCE(o.production_priority, 0))' : '0') . ' as max_priority, MIN(o.deadline) as min_deadline, MIN(COALESCE(o.order_date, o.created_at)) as min_order_date, MIN(o.id) as min_order_id')
                ->get();

            foreach ($rows as $r) {
                $pid = (int) $r->pkg_id;
                $prio = (int) ($r->max_priority ?? 0);
                $deadTs = !empty($r->min_deadline) ? strtotime((string) $r->min_deadline) : PHP_INT_MAX;
                if ($deadTs === false) {
                    $deadTs = PHP_INT_MAX;
                }
                $ordDateTs = !empty($r->min_order_date) ? strtotime((string) $r->min_order_date) : PHP_INT_MAX;
                if ($ordDateTs === false) {
                    $ordDateTs = PHP_INT_MAX;
                }
                $ordId = (int) ($r->min_order_id ?? PHP_INT_MAX);
                if (!isset($map[$pid])) {
                    $map[$pid] = ['priority' => $prio, 'deadline_ts' => $deadTs, 'order_date_ts' => $ordDateTs, 'order_id' => $ordId];
                } else {
                    $map[$pid]['priority'] = max($map[$pid]['priority'], $prio);
                    $map[$pid]['deadline_ts'] = min($map[$pid]['deadline_ts'], $deadTs);
                    $map[$pid]['order_date_ts'] = min($map[$pid]['order_date_ts'], $ordDateTs);
                    $map[$pid]['order_id'] = min($map[$pid]['order_id'], $ordId);
                }
            }
        }

        return $map;
    }

    /**
     * Lọc danh sách kiện theo tên kiện, mã đơn, khách hàng, người đóng gói hoặc mã tấm.
     */
    private function applyPackingSearchFilter($query, string $search): void
    {
        if ($search === '') {
            return;
        }

        $like = '%' . $search . '%';
        $codeSources = [
            [
                'class'      => AcrylicOrderItemCode::class,
                'code_table' => 'acrylic_order_item_codes',
                'item_table' => 'acrylic_order_items',
                'fk'         => 'acrylic_order_item_id',
            ],
            [
                'class'      => GlassOrderItemCode::class,
                'code_table' => 'glass_order_item_codes',
                'item_table' => 'glass_order_items',
                'fk'         => 'glass_order_item_id',
            ],
            [
                'class'      => MinLateOrderItemCode::class,
                'code_table' => 'min_late_order_item_codes',
                'item_table' => 'min_late_order_items',
                'fk'         => 'min_late_order_item_id',
            ],
        ];

        $query->where(function ($sub) use ($like, $search, $codeSources) {
            $sub->where('name', 'like', $like)
                ->orWhereHas('packer', fn ($pq) => $pq->where('name', 'like', $like))
                ->orWhereExists(function ($ex) use ($like) {
                    $ex->selectRaw('1')
                        ->from('packing_package_items as ppi')
                        ->whereColumn('ppi.packing_package_id', 'packing_packages.id')
                        ->where('ppi.item_code_id', 'like', $like);
                });

            if (ctype_digit($search)) {
                $sub->orWhere('id', (int) $search);
            }

            foreach ($codeSources as $src) {
                $sub->orWhereExists(function ($ex) use ($like, $src) {
                    $ex->selectRaw('1')
                        ->from('packing_package_items as ppi')
                        ->join($src['code_table'] . ' as c', 'c.product_id', '=', 'ppi.item_code_id')
                        ->join($src['item_table'] . ' as i', 'c.' . $src['fk'], '=', 'i.id')
                        ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                        ->join('orders as o', 's.order_id', '=', 'o.id')
                        ->whereColumn('ppi.packing_package_id', 'packing_packages.id')
                        ->where('ppi.item_code_type', $src['class'])
                        ->where(function ($oq) use ($like) {
                            $oq->where('o.order_code', 'like', $like)
                                ->orWhere('o.customer_name', 'like', $like)
                                ->orWhere('o.phone', 'like', $like);
                        });
                });
            }
        });
    }

    public function store(Request $request)
    {
        $customName = $request->filled('name') ? trim($request->input('name')) : null;
        $package = $this->createDraftPackage($customName);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Tạo kiện đóng gói {$package->name} thành công.",
                'package' => $this->buildPackagePopupPayload($package),
            ]);
        }

        return redirect()
            ->route('processes.packing.show', $package)
            ->with('success', "Tạo kiện đóng gói {$package->name} thành công.");
    }

    private function generateNextPackageName(): string
    {
        // Tự động sinh mã kiện theo định dạng yymmdd001 (ví dụ hôm nay 28/10/2026 -> 261028001)
        $datePrefix = date('ymd');

        $existingCodes = PackingPackage::where('name', 'like', $datePrefix . '%')
            ->pluck('name')
            ->toArray();

        $maxSeq = 0;
        foreach ($existingCodes as $c) {
            if (preg_match('/^' . $datePrefix . '(\d{3,})$/', $c, $m)) {
                $seq = intval($m[1]);
                if ($seq > $maxSeq) {
                    $maxSeq = $seq;
                }
            }
        }

        $nextSeq = $maxSeq + 1;
        do {
            $packageName = $datePrefix . sprintf('%03d', $nextSeq);
            $exists = PackingPackage::where('name', $packageName)->exists();
            if ($exists) {
                $nextSeq++;
            }
        } while ($exists);

        return $packageName;
    }

    private function createDraftPackage(?string $customName = null): PackingPackage
    {
        $name = filled($customName) ? trim($customName) : $this->generateNextPackageName();

        return PackingPackage::create([
            'name' => $name,
            'status' => 'draft',
            'packed_by' => Auth::id(),
        ]);
    }

    /**
     * Tìm kiện nháp đã tồn tại có chứa linh kiện thuộc cùng đơn hàng.
     */
    private function findDraftPackageForOrder(array $allPlatesInOrder, int $excludePackageId): ?PackingPackage
    {
        if (empty($allPlatesInOrder)) {
            return null;
        }

        $platesByType = collect($allPlatesInOrder)->groupBy('class');

        $matchPlates = function ($q) use ($platesByType) {
            $q->where(function ($sub) use ($platesByType) {
                foreach ($platesByType as $type => $plates) {
                    foreach ($plates->pluck('product_id')->filter()->chunk(300) as $idChunk) {
                        $sub->orWhere(function ($typeQ) use ($type, $idChunk) {
                            $typeQ->where('item_code_type', $type)
                                ->whereIn('item_code_id', $idChunk->all());
                        });
                    }
                }
            });
        };

        // Ưu tiên kiện nháp đã có ít nhất 1 linh kiện được quét của đơn này
        $preferred = PackingPackage::where('status', 'draft')
            ->where('id', '!=', $excludePackageId)
            ->whereHas('items', function ($q) use ($matchPlates) {
                $q->where('is_packaged', true);
                $matchPlates($q);
            })
            ->orderByDesc('id')
            ->first();

        if ($preferred) {
            return $preferred;
        }

        return PackingPackage::where('status', 'draft')
            ->where('id', '!=', $excludePackageId)
            ->whereHas('items', $matchPlates)
            ->orderByDesc('id')
            ->first();
    }

    public function show(Request $request, PackingPackage $package)
    {
        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'package' => $this->buildPackagePopupPayload($package),
            ]);
        }

        $package->load(['packer']);

        $perPage = intval(request()->input('per_page', 15));
        if ($perPage <= 0) {
            $perPage = 15;
        }

        $paginatedItems = $package->items()
            ->with('itemCode')
            ->paginate($perPage);

        // Load polymorphic relations for the paginated items
        $codes = $paginatedItems->map(fn($item) => $item->itemCode)->filter();
        $this->loadMorphCodeRelations($codes);

        $packageItems = $paginatedItems->through(function (PackingPackageItem $packageItem) {
            return $this->formatPackageItem($packageItem);
        })->withQueryString();

        $ordersData = $this->getPackageOrdersData($package);
        $zebraPrintData = $this->getPackagePrintData($package);

        return view('packing.show', compact('package', 'packageItems', 'ordersData', 'perPage', 'zebraPrintData'));
    }

    public function print(PackingPackage $package)
    {
        return redirect()->route('processes.packing.show', $package);
    }

    /**
     * Quét đơn trực tiếp từ màn hình Danh sách đóng gói: tự gom linh kiện cùng đơn vào 1 kiện nháp (hoặc tạo kiện mới).
     */
    public function scanByOrder(Request $request)
    {
        $validated = $request->validate([
            'product_code' => 'required|string|max:255',
        ]);

        $cleanProductCode = $this->sanitizeProductCode($validated['product_code']);
        $found = $this->findItemCode($cleanProductCode);

        if (! $found) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy linh kiện với mã đã quét.',
            ], 404);
        }

        $productId = $found['code']->product_id;

        $existing = PackingPackageItem::where('item_code_type', $found['class'])
            ->where('item_code_id', $productId)
            ->where('is_packaged', true)
            ->with('package')
            ->first();

        if ($existing) {
            $packageName = $existing->package?->name ?? 'kiện khác';
            return response()->json([
                'success' => false,
                'message' => "Linh kiện này đã được đóng gói trong {$packageName}.",
            ], 400);
        }

        $order = $this->resolveOrderFromCode($found['code']);
        $targetPackage = null;
        $createdNewPackage = false;

        if ($order) {
            $allPlatesInOrder = $this->collectOrderPlates($order);

            DB::transaction(function () use (
                $allPlatesInOrder,
                $found,
                $productId,
                &$targetPackage,
                &$createdNewPackage
            ) {
                $existingDraftPackage = $this->findDraftPackageForOrder($allPlatesInOrder, 0);
                if ($existingDraftPackage) {
                    $targetPackage = $existingDraftPackage;
                } else {
                    $targetPackage = $this->createDraftPackage();
                    $createdNewPackage = true;
                }

                $this->attachOrderPlatesAndPackItem($targetPackage, $allPlatesInOrder, $found['class'], $productId);
            });
        } else {
            DB::transaction(function () use ($found, $productId, &$targetPackage, &$createdNewPackage) {
                $targetPackage = $this->createDraftPackage();
                $createdNewPackage = true;

                PackingPackageItem::updateOrCreate([
                    'packing_package_id' => $targetPackage->id,
                    'item_code_type'     => $found['class'],
                    'item_code_id'       => $productId,
                ], [
                    'is_packaged' => true,
                ]);
            });
        }

        $orderCodeText = $order?->order_code ?: ($order ? ('Đơn #' . $order->id) : null);
        $message = $createdNewPackage
            ? "Đã tạo kiện mới {$targetPackage->name}" . ($orderCodeText ? " (đơn {$orderCodeText})" : '') . ' và thêm linh kiện.'
            : "Đã thêm linh kiện vào kiện {$targetPackage->name}" . ($orderCodeText ? " (đơn {$orderCodeText})" : '') . '.';

        return response()->json([
            'success'       => true,
            'message'       => $message,
            'created_new'   => $createdNewPackage,
            'package_id'    => $targetPackage->id,
            'package_name'  => $targetPackage->name,
            'package_url'   => route('processes.packing.show', $targetPackage),
            'order_code'    => $orderCodeText,
            'customer_name' => $order?->customer_name,
            'product_code'  => $productId,
            'items_count'   => $targetPackage->packagedItems()->count() . '/' . $targetPackage->items()->count(),
        ]);
    }

    public function storeItem(Request $request, PackingPackage $package)
    {
        if ($package->status === 'completed') {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Kiện đã hoàn tất, không thể thêm linh kiện.',
                ], 400);
            }

            return back()->with('error', 'Kiện đã hoàn tất, không thể thêm linh kiện.');
        }

        $validated = $request->validate([
            'product_code' => 'required|string|max:255',
        ]);

        $cleanProductCode = $this->sanitizeProductCode($validated['product_code']);
        $found = $this->findItemCode($cleanProductCode);

        if (! $found) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Không tìm thấy linh kiện với mã đã quét.',
                ], 404);
            }

            return back()
                ->withInput()
                ->with('error', 'Không tìm thấy linh kiện với mã đã quét.');
        }

        $productId = $found['code']->product_id;

        // Check if already scanned/packaged in another package
        $existing = PackingPackageItem::where('item_code_type', $found['class'])
            ->where('item_code_id', $productId)
            ->where('is_packaged', true)
            ->with('package')
            ->first();

        if ($existing && $existing->packing_package_id !== $package->id) {
            $packageName = $existing->package?->name ?? 'kiện khác';
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => "Linh kiện này đã được đóng gói trong {$packageName}.",
                ], 400);
            }
            return back()->with('error', "Linh kiện này đã được đóng gói trong {$packageName}.");
        }

        // Check if already scanned in the current package
        $existingInCurrent = PackingPackageItem::where('packing_package_id', $package->id)
            ->where('item_code_type', $found['class'])
            ->where('item_code_id', $productId)
            ->first();

        if ($existingInCurrent && $existingInCurrent->is_packaged) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Linh kiện này đã được quét vào kiện hiện tại.',
                ], 400);
            }
            return back()->with('error', 'Linh kiện này đã được quét vào kiện hiện tại.');
        }

        $packageItem = null;
        $order = $this->resolveOrderFromCode($found['code']);

        if ($order) {
            $firstItem = $package->items()->first();
            $firstOrderId = null;
            if ($firstItem) {
                $firstItem->load('itemCode');
                if ($firstItem->itemCode) {
                    $this->loadMorphCodeRelations(collect([$firstItem->itemCode]));
                    $firstOrderId = $this->resolveOrderFromCode($firstItem->itemCode)?->id;
                }
            }

            if ($firstOrderId && $firstOrderId !== $order->id) {
                $diffMessage = 'Kiện này đang đóng cho đơn hàng khác. Nếu muốn tự gom cùng đơn, vui lòng dùng nút Quét đơn ở ngoài danh sách.';
                if ($request->expectsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => $diffMessage,
                    ], 400);
                }
                return back()->with('error', $diffMessage);
            }

            $allPlatesInOrder = $this->collectOrderPlates($order);

            DB::transaction(function () use (
                $package,
                $allPlatesInOrder,
                $found,
                $productId,
                &$packageItem
            ) {
                $packageItem = $this->attachOrderPlatesAndPackItem($package, $allPlatesInOrder, $found['class'], $productId);
            });
        } else {
            // Fallback: create the single item
            $packageItem = PackingPackageItem::updateOrCreate([
                'packing_package_id' => $package->id,
                'item_code_type'     => $found['class'],
                'item_code_id'       => $productId,
            ], [
                'is_packaged' => true,
            ]);
        }

        if ($request->expectsJson()) {
            $packageItem->load('itemCode');
            $this->loadMorphCodeRelations(collect([$packageItem->itemCode]));

            return response()->json([
                'success' => true,
                'message' => 'Đã thêm linh kiện vào kiện.',
                'data' => $this->formatPackageItem($packageItem),
                'items_count' => $package->packagedItems()->count() . '/' . $package->items()->count(),
                'orders_data' => $this->getPackageOrdersData($package),
                'package' => $this->buildPackagePopupPayload($package),
            ]);
        }

        return back()->with('success', 'Đã thêm linh kiện vào kiện.');
    }

    public function destroyItem(Request $request, PackingPackage $package, PackingPackageItem $item)
    {
        if ($package->delivered_at) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Kiện đã xác nhận nhận hàng, không thể xóa linh kiện.',
                ], 400);
            }

            return back()->with('error', 'Kiện đã xác nhận nhận hàng, không thể xóa linh kiện.');
        }

        if ($package->status === 'completed') {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Kiện đã hoàn tất, không thể xóa linh kiện.',
                ], 400);
            }

            return back()->with('error', 'Kiện đã hoàn tất, không thể xóa linh kiện.');
        }

        if ($item->packing_package_id !== $package->id) {
            abort(404);
        }

        // Find the order of this plate item
        $code = $item->itemCode;
        $orderId = null;
        if ($code instanceof AcrylicOrderItemCode) {
            $orderId = $code->acrylicOrderItem?->orderSupply?->order_id;
        } elseif ($code instanceof GlassOrderItemCode) {
            $orderId = $code->glassOrderItem?->orderSupply?->order_id;
        } elseif ($code instanceof MinLateOrderItemCode) {
            $orderId = $code->minLateOrderItem?->orderSupply?->order_id;
        }

        // Delete the item
        $item->delete();

        // Check if there are other scanned/packaged items of the same order.
        // If not, clean up the remaining unscanned placeholders of the same order.
        if ($orderId) {
            $package->load('items.itemCode');
            $this->loadMorphCodeRelations($package->items->map(fn($it) => $it->itemCode)->filter());

            $hasOtherScanned = false;
            $unscannedItemsToClean = [];

            foreach ($package->items as $pkgItem) {
                $c = $pkgItem->itemCode;
                $pkgOrderId = null;
                if ($c instanceof AcrylicOrderItemCode) {
                    $pkgOrderId = $c->acrylicOrderItem?->orderSupply?->order_id;
                } elseif ($c instanceof GlassOrderItemCode) {
                    $pkgOrderId = $c->glassOrderItem?->orderSupply?->order_id;
                } elseif ($c instanceof MinLateOrderItemCode) {
                    $pkgOrderId = $c->minLateOrderItem?->orderSupply?->order_id;
                }

                if ($pkgOrderId === $orderId) {
                    if ($pkgItem->is_packaged) {
                        $hasOtherScanned = true;
                    } else {
                        $unscannedItemsToClean[] = $pkgItem;
                    }
                }
            }

            if (!$hasOtherScanned) {
                foreach ($unscannedItemsToClean as $unscannedItem) {
                    $unscannedItem->delete();
                }
            }
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Đã xóa linh kiện khỏi kiện.',
                'items_count' => $package->packagedItems()->count() . '/' . $package->items()->count(),
                'orders_data' => $this->getPackageOrdersData($package),
                'package' => $this->buildPackagePopupPayload($package),
            ]);
        }

        return back()->with('success', 'Đã xóa linh kiện khỏi kiện.');
    }

    public function complete(Request $request, PackingPackage $package)
    {
        if ($package->status === 'completed') {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Kiện đã hoàn tất trước đó.',
                    'package' => $this->buildPackagePopupPayload($package),
                ]);
            }

            return redirect()
                ->route('processes.packing.show', $package)
                ->with('success', 'Kiện đã hoàn tất trước đó.');
        }

        $package->update(['status' => 'completed']);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Hoàn tất đóng gói thành công.',
                'package' => $this->buildPackagePopupPayload($package),
            ]);
        }

        return redirect()
            ->route('processes.packing')
            ->with('success', 'Hoàn tất đóng gói thành công.');
    }

    public function reopen(Request $request, PackingPackage $package)
    {
        if ($package->delivered_at) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Kiện đã xác nhận nhận hàng, không thể mở lại.',
                ], 400);
            }

            return back()->with('error', 'Kiện đã xác nhận nhận hàng, không thể mở lại.');
        }

        $package->update(['status' => 'draft']);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Đã mở lại kiện. Bạn có thể tiếp tục đóng gói hoặc chỉnh sửa linh kiện.',
                'package' => $this->buildPackagePopupPayload($package),
            ]);
        }

        return redirect()
            ->route('processes.packing.show', $package)
            ->with('success', 'Đã mở lại kiện. Bạn có thể tiếp tục đóng gói hoặc chỉnh sửa linh kiện.');
    }

    public function update(Request $request, PackingPackage $package)
    {
        if ($package->delivered_at) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Kiện đã xác nhận nhận hàng, không thể chỉnh sửa.',
                ], 400);
            }

            return back()->with('error', 'Kiện đã xác nhận nhận hàng, không thể chỉnh sửa.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
        ]);

        $package->update([
            'name' => trim($validated['name']),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Cập nhật tên kiện thành công.',
                'package' => $this->buildPackagePopupPayload($package),
            ]);
        }

        return back()->with('success', 'Cập nhật tên kiện thành công.');
    }

    public function destroy(PackingPackage $package)
    {
        if ($package->delivered_at) {
            return redirect()
                ->route('processes.packing')
                ->with('error', 'Kiện đã xác nhận nhận hàng, không thể xóa.');
        }

        $package->delete();

        return redirect()
            ->route('processes.packing')
            ->with('success', 'Xóa kiện đóng gói thành công.');
    }

    private function resolveOrderFromCode($codeObj): ?Order
    {
        if ($codeObj instanceof AcrylicOrderItemCode) {
            return $codeObj->acrylicOrderItem?->orderSupply?->order;
        }
        if ($codeObj instanceof GlassOrderItemCode) {
            return $codeObj->glassOrderItem?->orderSupply?->order;
        }
        if ($codeObj instanceof MinLateOrderItemCode) {
            return $codeObj->minLateOrderItem?->orderSupply?->order;
        }
        return null;
    }

    private function collectOrderPlates(Order $order): array
    {
        $order->loadMissing([
            'supplies.items.codes',
            'supplies.glassItems.codes',
            'supplies.minLateItems.codes',
        ]);

        $allPlates = [];
        foreach ($order->supplies as $supply) {
            foreach ($supply->items as $item) {
                foreach ($item->codes as $code) {
                    $allPlates[] = ['class' => AcrylicOrderItemCode::class, 'product_id' => $code->product_id];
                }
            }
            foreach ($supply->glassItems as $item) {
                foreach ($item->codes as $code) {
                    $allPlates[] = ['class' => GlassOrderItemCode::class, 'product_id' => $code->product_id];
                }
            }
            foreach ($supply->minLateItems as $item) {
                foreach ($item->codes as $code) {
                    $allPlates[] = ['class' => MinLateOrderItemCode::class, 'product_id' => $code->product_id];
                }
            }
        }

        return $allPlates;
    }

    private function attachOrderPlatesAndPackItem(
        PackingPackage $targetPackage,
        array $allPlatesInOrder,
        string $foundClass,
        string $productId
    ): ?PackingPackageItem {
        $packedItem = null;

        foreach ($allPlatesInOrder as $plate) {
            $isTarget = ($plate['class'] === $foundClass && $plate['product_id'] === $productId);

            $item = PackingPackageItem::where('packing_package_id', $targetPackage->id)
                ->where('item_code_type', $plate['class'])
                ->where('item_code_id', $plate['product_id'])
                ->first();

            if ($item) {
                if ($isTarget) {
                    $item->update(['is_packaged' => true]);
                    $packedItem = $item;
                }
                continue;
            }

            $existingElsewhere = PackingPackageItem::where('item_code_type', $plate['class'])
                ->where('item_code_id', $plate['product_id'])
                ->first();

            if ($existingElsewhere) {
                if ($existingElsewhere->is_packaged) {
                    continue;
                }
                $existingElsewhere->delete();
            }

            $newItem = PackingPackageItem::create([
                'packing_package_id' => $targetPackage->id,
                'item_code_type'     => $plate['class'],
                'item_code_id'       => $plate['product_id'],
                'is_packaged'        => $isTarget,
            ]);

            if ($isTarget) {
                $packedItem = $newItem;
            }
        }

        return $packedItem;
    }

    /**
     * Chuẩn hóa mã tấm: loại bỏ dấu _ và các ký tự sau dấu _ do phần mềm nesting Wood xuất ra
     * Ví dụ: 5213.GV40.TP.016_16 -> 5213.GV40.TP.016
     */
    private function sanitizeProductCode(?string $code): string
    {
        $code = trim((string) $code);
        if (str_contains($code, '_')) {
            $code = explode('_', $code)[0];
        }
        return trim($code);
    }

    private function findItemCode(string $productCode): ?array
    {
        $productCode = $this->sanitizeProductCode($productCode);
        foreach ([
            [
                'class' => AcrylicOrderItemCode::class,
                'relation' => 'acrylicOrderItem.orderSupply.order',
            ],
            [
                'class' => GlassOrderItemCode::class,
                'relation' => 'glassOrderItem.orderSupply.order',
            ],
            [
                'class' => MinLateOrderItemCode::class,
                'relation' => 'minLateOrderItem.orderSupply.order',
            ],
        ] as $lookup) {
            $code = $lookup['class']::with($lookup['relation'])
                ->where('product_id', $productCode)
                ->first();

            if ($code) {
                return [
                    'class' => $lookup['class'],
                    'code' => $code,
                ];
            }
        }

        return null;
    }

    private function formatPackageItem(PackingPackageItem $packageItem): object
    {
        $code = $packageItem->itemCode;
        $productName = '—';
        $orderCode = '—';
        $type = '—';
        $height = null;
        $width = null;

        if ($code instanceof AcrylicOrderItemCode) {
            $item = $code->acrylicOrderItem;
            $productName = $item?->product_name ?? '—';
            $orderCode = $item?->orderSupply?->order?->order_code ?? '—';
            $type = 'Acrylic';
            $height = $item?->height;
            $width = $item?->width;
        } elseif ($code instanceof GlassOrderItemCode) {
            $item = $code->glassOrderItem;
            $productName = $item?->product_name ?? '—';
            $orderCode = $item?->orderSupply?->order?->order_code ?? '—';
            $type = 'Glass';
            $height = $item?->height;
            $width = $item?->width;
        } elseif ($code instanceof MinLateOrderItemCode) {
            $item = $code->minLateOrderItem;
            $productName = $item?->name ?? '—';
            $orderCode = $item?->orderSupply?->order?->order_code ?? '—';
            $type = 'Min-late';
            $size = $item?->size;
            if (is_string($size)) {
                $size = json_decode($size, true);
            }
            if (is_array($size)) {
                $height = $size['height'] ?? $size['dai'] ?? $size['dài'] ?? null;
                $width = $size['width'] ?? $size['rong'] ?? $size['rộng'] ?? null;
            }
        }

        $dimension = ($height && $width)
            ? (floatval($height) . ' x ' . floatval($width))
            : (($height || $width) ? (string) floatval($height ?: $width) : '—');

        return (object) [
            'id' => $packageItem->id,
            'product_code' => $code?->product_id ?? '—',
            'product_name' => $productName,
            'dimension' => $dimension,
            'order_code' => $orderCode,
            'type' => $type,
            'is_packaged' => $packageItem->is_packaged,
            'delete_url' => route('processes.packing.items.destroy', [
                'package' => $packageItem->packing_package_id,
                'item' => $packageItem->id,
            ]),
            'created_at' => $packageItem->created_at,
            'created_at_label' => $packageItem->created_at?->format('H:i:s d/m/Y'),
        ];
    }

    /**
     * Dữ liệu JSON dùng cho popup đóng gói trực tiếp tại trang danh sách kiện.
     */
    private function buildPackagePopupPayload(PackingPackage $package): array
    {
        $package->unsetRelation('items');
        $package->load(['packer', 'items.itemCode']);

        $codes = $package->items->map(fn ($item) => $item->itemCode)->filter();
        $this->loadMorphCodeRelations($codes);

        // Sắp xếp tấm đã quét mới nhất lên trước, tấm chưa quét ở sau
        $sortedItems = $package->items->sort(function (PackingPackageItem $a, PackingPackageItem $b) {
            if ((bool) $a->is_packaged !== (bool) $b->is_packaged) {
                return $a->is_packaged ? -1 : 1;
            }
            $aTime = $a->updated_at?->timestamp ?? $a->created_at?->timestamp ?? 0;
            $bTime = $b->updated_at?->timestamp ?? $b->created_at?->timestamp ?? 0;
            if ($aTime !== $bTime) {
                return $bTime <=> $aTime;
            }
            return $b->id <=> $a->id;
        })->values();

        $formattedItems = $sortedItems->map(fn (PackingPackageItem $item) => $this->formatPackageItem($item))->values()->all();
        $packagedCount = $package->items->where('is_packaged', true)->count();
        $totalCount = $package->items->count();

        return [
            'id' => $package->id,
            'name' => $package->name,
            'status' => $package->status,
            'delivered_at' => optional($package->delivered_at)->format('H:i:s d/m/Y'),
            'packer_name' => $package->packer?->name ?? '—',
            'created_at_label' => $package->created_at?->format('H:i:s d/m/Y') ?? '—',
            'packaged_count' => $packagedCount,
            'total_count' => $totalCount,
            'items_count' => "{$packagedCount}/{$totalCount}",
            'items' => $formattedItems,
            'orders_data' => $this->getPackageOrdersData($package),
            'urls' => [
                'show' => route('processes.packing.show', $package),
                'store_item' => route('processes.packing.items.store', $package),
                'complete' => route('processes.packing.complete', $package),
                'reopen' => route('processes.packing.reopen', $package),
                'update' => route('processes.packing.update', $package),
                'destroy' => route('processes.packing.destroy', $package),
            ],
        ];
    }

    private function resolvePackageOrder($packageItems)
    {
        foreach ($packageItems as $packageItem) {
            $code = $packageItem->itemCode;

            if ($code instanceof AcrylicOrderItemCode) {
                return $code->acrylicOrderItem?->orderSupply?->order;
            }

            if ($code instanceof GlassOrderItemCode) {
                return $code->glassOrderItem?->orderSupply?->order;
            }

            if ($code instanceof MinLateOrderItemCode) {
                return $code->minLateOrderItem?->orderSupply?->order;
            }
        }

        return null;
    }

    private function getPackageOrdersData(PackingPackage $package): array
    {
        // Eager load the items relation if not loaded to prevent N+1 queries
        if (!$package->relationLoaded('items')) {
            $package->load('items.itemCode');
        }

        $codes = $package->items->map(fn($item) => $item->itemCode)->filter();
        $this->loadMorphCodeRelations($codes);

        $orderIds = [];
        foreach ($package->items as $packageItem) {
            $code = $packageItem->itemCode;
            $orderId = null;
            if ($code instanceof AcrylicOrderItemCode) {
                $orderId = $code->acrylicOrderItem?->orderSupply?->order_id;
            } elseif ($code instanceof GlassOrderItemCode) {
                $orderId = $code->glassOrderItem?->orderSupply?->order_id;
            } elseif ($code instanceof MinLateOrderItemCode) {
                $orderId = $code->minLateOrderItem?->orderSupply?->order_id;
            }
            if ($orderId) {
                $orderIds[$orderId] = true;
            }
        }

        $ordersData = [];
        if (!empty($orderIds)) {
            $orders = \App\Models\Order::with([
                'supplies.items.codes',
                'supplies.glassItems.codes',
                'supplies.minLateItems.codes'
            ])->whereIn('id', array_keys($orderIds))->get();

            // Scanned item product codes in this package
            $scannedProductCodes = $package->items->map(function ($packageItem) {
                return $packageItem->itemCode?->product_id;
            })->filter()->toArray();

            foreach ($orders as $order) {
                $allPlates = [];
                // Acrylic
                foreach ($order->supplies as $supply) {
                    foreach ($supply->items as $item) {
                        $dim = ($item->height && $item->width) ? (floatval($item->height) . ' x ' . floatval($item->width)) : '—';
                        foreach ($item->codes as $code) {
                            $isScanned = in_array($code->product_id, $scannedProductCodes);
                            $allPlates[] = [
                                'product_code' => $code->product_id,
                                'product_name' => $item->product_name ?? '—',
                                'dimension' => $dim,
                                'type' => 'Acrylic',
                                'is_scanned' => $isScanned,
                            ];
                        }
                    }
                    // Glass
                    foreach ($supply->glassItems as $item) {
                        $dim = ($item->height && $item->width) ? (floatval($item->height) . ' x ' . floatval($item->width)) : '—';
                        foreach ($item->codes as $code) {
                            $isScanned = in_array($code->product_id, $scannedProductCodes);
                            $allPlates[] = [
                                'product_code' => $code->product_id,
                                'product_name' => $item->product_name ?? '—',
                                'dimension' => $dim,
                                'type' => 'Kính',
                                'is_scanned' => $isScanned,
                            ];
                        }
                    }
                    // Min Late
                    foreach ($supply->minLateItems as $item) {
                        $size = $item->size;
                        if (is_string($size)) {
                            $size = json_decode($size, true);
                        }
                        $h = is_array($size) ? ($size['height'] ?? $size['dai'] ?? $size['dài'] ?? null) : null;
                        $w = is_array($size) ? ($size['width'] ?? $size['rong'] ?? $size['rộng'] ?? null) : null;
                        $dim = ($h && $w) ? (floatval($h) . ' x ' . floatval($w)) : '—';
                        foreach ($item->codes as $code) {
                            $isScanned = in_array($code->product_id, $scannedProductCodes);
                            $allPlates[] = [
                                'product_code' => $code->product_id,
                                'product_name' => $item->product_name ?? $item->name ?? '—',
                                'dimension' => $dim,
                                'type' => 'Min-late',
                                'is_scanned' => $isScanned,
                            ];
                        }
                    }
                }

                // Sort: unscanned first, scanned last
                usort($allPlates, function ($a, $b) {
                    return $a['is_scanned'] <=> $b['is_scanned'];
                });

                $ordersData[] = [
                    'order_code' => $order->order_code,
                    'customer_name' => $order->customer_name,
                    'plates' => $allPlates,
                ];
            }
        }

        return $ordersData;
    }

    private function loadMorphCodeRelations($codes)
    {
        if ($codes->isEmpty()) {
            return;
        }

        $acrylicCodes = $codes->filter(fn($code) => $code instanceof AcrylicOrderItemCode);
        if ($acrylicCodes->isNotEmpty()) {
            \Illuminate\Database\Eloquent\Collection::make($acrylicCodes)->load('acrylicOrderItem.orderSupply.order');
        }

        $glassCodes = $codes->filter(fn($code) => $code instanceof GlassOrderItemCode);
        if ($glassCodes->isNotEmpty()) {
            \Illuminate\Database\Eloquent\Collection::make($glassCodes)->load('glassOrderItem.orderSupply.order');
        }

        $minLateCodes = $codes->filter(fn($code) => $code instanceof MinLateOrderItemCode);
        if ($minLateCodes->isNotEmpty()) {
            \Illuminate\Database\Eloquent\Collection::make($minLateCodes)->load('minLateOrderItem.orderSupply.order');
        }
    }

    /**
     * Chuẩn bị dữ liệu in tem kiện cho máy in nhãn Zebra (60x60mm)
     */
    public function getPackagePrintData(PackingPackage $package): array
    {
        if (!$package->relationLoaded('packer') || !$package->relationLoaded('items')) {
            $package->load(['packer', 'items.itemCode']);
        }

        $codes = $package->items->map(fn($item) => $item->itemCode)->filter();
        $this->loadMorphCodeRelations($codes);

        $items = $package->items->map(function (PackingPackageItem $packageItem) {
            return $this->formatPackageItem($packageItem);
        });

        $scannedItems = $items->where('is_packaged', true);
        $printItems = $scannedItems->isNotEmpty() ? $scannedItems : $items;
        $printPackageItems = $package->items->where('is_packaged', true);
        $printPackageItems = $printPackageItems->isNotEmpty() ? $printPackageItems : $package->items;
        $packageOrder = $this->resolvePackageOrder($printPackageItems);

        $totalItems = $printItems->count();
        $orderCode = $printItems->first()?->order_code ?? '-';
        $typeSummary = $printItems->pluck('type')->filter()->unique()->values()->implode(', ') ?: '-';

        $plateSttList = $printItems->map(function ($it) {
            $codeStr = trim($it->product_code ?? '');
            if (preg_match('/\.(\d+)$/', $codeStr, $matches)) {
                return $matches[1];
            }
            $parts = explode('.', $codeStr);
            $last = end($parts);
            return $last ?: $codeStr;
        })->filter(fn($val) => $val !== '' && $val !== '-' && $val !== '—')->values();

        $plateSttString = $plateSttList->implode(', ');
        $packageCode = (string) ($package->name ?: $package->id);

        return [
            'packageId'       => $package->id,
            'packageCode'     => $packageCode,
            'orderCode'       => $orderCode !== '—' ? $orderCode : '-',
            'typeSummary'     => $typeSummary !== '—' ? $typeSummary : '-',
            'totalItems'      => $totalItems,
            'plateSttString'  => $plateSttString,
            'customerName'    => $packageOrder?->customer_name ?? '—',
            'customerPhone'   => $packageOrder?->phone ?? '—',
            'deliveryAddress' => $packageOrder?->address ?? '—',
            'packedAt'        => optional($package->updated_at)->format('H:i d/m/Y') ?? now()->format('H:i d/m/Y'),
            'packedBy'        => $package->packer?->name ?? (Auth::user()?->name ?? 'Gervin Wood'),
        ];
    }

    /**
     * Gửi lệnh in tem đến máy in Zebra qua RAW TCP Socket
     */
    public function printZebra(Request $request, PackingPackage $package, ZebraPrinterService $zebraService)
    {
        $validated = $request->validate([
            'hex' => 'required|string',
            'quantity' => 'nullable|integer|min:1|max:100',
            'renderSettings' => 'nullable|string',
        ]);

        $quantity = (int) ($validated['quantity'] ?? 1);
        $customSettings = null;
        if (!empty($validated['renderSettings'])) {
            $customSettings = json_decode($validated['renderSettings'], true);
        }

        try {
            $result = $zebraService->printLabelHex($validated['hex'], $quantity, $customSettings);
            return response()->json($result);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Lỗi in máy Zebra: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Lấy cài đặt máy in Zebra
     */
    public function getPrinterSettings(ZebraPrinterService $zebraService)
    {
        return response()->json([
            'success'  => true,
            'settings' => $zebraService->getSettings(),
        ]);
    }

    /**
     * Lưu cài đặt máy in Zebra
     */
    public function savePrinterSettings(Request $request, ZebraPrinterService $zebraService)
    {
        try {
            $settings = $zebraService->saveSettings($request->all());
            return response()->json([
                'success'  => true,
                'message'  => 'Đã lưu cấu hình máy in Zebra thành công.',
                'settings' => $settings,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Kiểm tra trạng thái kết nối tới máy in Zebra qua TCP Socket
     */
    public function checkPrinterConnection(Request $request, ZebraPrinterService $zebraService)
    {
        try {
            $customSettings = $request->all();
            $result = $zebraService->checkConnection(!empty($customSettings) ? $customSettings : null);
            return response()->json($result);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Zebra connection check: ' . $e->getMessage());
            return response()->json([
                'connected' => false,
                'ready'     => false,
                'host'      => $request->input('host') ?? '192.168.1.67',
                'port'      => (int) ($request->input('port') ?? 9100),
                'message'   => $e->getMessage(),
            ], 200);
        }
    }

    /**
     * Lấy dữ liệu in của một kiện dưới dạng JSON
     */
    public function getPackagePrintDataJson(PackingPackage $package)
    {
        return response()->json([
            'success'   => true,
            'printData' => $this->getPackagePrintData($package),
        ]);
    }

    /**
     * In thử 1 tem chữ ZPL (không gửi ảnh raster)
     */
    public function printSimpleTest(Request $request, ZebraPrinterService $zebraService)
    {
        try {
            $result = $zebraService->printSimpleTest($request->all());
            return response()->json($result);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Lỗi in thử: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Thoát Diagnostic Mode (~JE)
     */
    public function exitDiagnostics(Request $request, ZebraPrinterService $zebraService)
    {
        try {
            $result = $zebraService->exitDiagnostics($request->all());
            return response()->json($result);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Lỗi: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Khôi phục ZPL (Virtual Device = NONE, Diagnostic = OFF, Language = ZPL)
     */
    public function recoverZpl(Request $request, ZebraPrinterService $zebraService)
    {
        try {
            $result = $zebraService->recoverZpl($request->all());
            return response()->json($result);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Lỗi khôi phục: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Lịch sử 50 lượt in gần nhất
     */
    public function getPrinterHistory(ZebraPrinterService $zebraService)
    {
        return response()->json([
            'success' => true,
            'history' => $zebraService->getHistory(),
        ]);
    }

    /**
     * Print Agent tại máy xưởng gửi heartbeat và nhận lệnh in
     */
    public function agentPoll(Request $request, ZebraPrinterService $zebraService)
    {
        $payload = $request->all();
        $result = $zebraService->agentPoll($payload);
        return response()->json($result);
    }

    /**
     * Print Agent tại máy xưởng xác nhận đã in xong
     */
    public function agentAck(Request $request, ZebraPrinterService $zebraService)
    {
        $jobId = (string) $request->input('id', '');
        $status = (string) $request->input('status', 'sent');
        $message = (string) $request->input('message', 'In thành công');
        $bytes = (int) $request->input('bytes', 0);

        $result = $zebraService->agentAck($jobId, $status, $message, $bytes);
        return response()->json($result);
    }

    /**
     * Kiểm tra trạng thái của một lệnh in (cho trình duyệt polling)
     */
    public function getAgentJobStatus(string $id, ZebraPrinterService $zebraService)
    {
        $status = $zebraService->getJobStatus($id);
        return response()->json($status);
    }

    /**
     * Kiểm tra trạng thái của Agent xưởng (online hay offline)
     */
    public function getAgentStatus(ZebraPrinterService $zebraService)
    {
        $status = $zebraService->getAgentStatus();
        return response()->json([
            'success' => true,
            'agent'   => $status,
        ]);
    }

    /**
     * Tải file Gervin-Zebra-Agent.bat cấu hình sẵn URL server cho máy tính xưởng
     */
    public function downloadAgentScript(Request $request, ZebraPrinterService $zebraService)
    {
        $settings = $zebraService->getSettings();
        $printerHost = $settings['host'] ?? '192.168.1.94';
        $printerPort = (string) ($settings['port'] ?? 9100);
        $baseUrl = rtrim($request->getSchemeAndHttpHost(), '/');

        $path = public_path('tools/Gervin-Zebra-Agent.bat');
        if (!file_exists($path)) {
            $path = base_path('Gervin-Zebra-Agent.bat');
        }

        if (file_exists($path)) {
            $script = file_get_contents($path);
            $script = str_replace(
                ['https://gervinwood.vn', '192.168.1.94', '9100'],
                [$baseUrl, $printerHost, $printerPort],
                $script
            );
        } else {
            $script = "@echo off\r\necho Khong tim thay file mau Gervin-Zebra-Agent.bat\r\npause\r\n";
        }

        return response($script, 200, [
            'Content-Type'        => 'application/x-bat',
            'Content-Disposition' => 'attachment; filename="Gervin-Zebra-Agent.bat"',
        ]);
    }

    /**
     * Tải file Tat-Agent.bat 1-click diệt sạch toàn bộ Agent chạy ngầm
     */
    public function downloadKillAgentScript()
    {
        $path = public_path('tools/Tat-Agent.bat');
        if (!file_exists($path)) {
            $path = base_path('Tat-Agent.bat');
        }

        $script = file_exists($path) ? file_get_contents($path) : "@echo off\r\necho Khong tim thay Tat-Agent.bat\r\npause\r\n";

        return response($script, 200, [
            'Content-Type'        => 'application/x-bat',
            'Content-Disposition' => 'attachment; filename="Tat-Agent.bat"',
        ]);
    }
}
