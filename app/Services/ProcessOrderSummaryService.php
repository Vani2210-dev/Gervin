<?php

namespace App\Services;

use App\Traits\HasDateFilter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ProcessOrderSummaryService
{
    use HasDateFilter;

    private static ?bool $hasPriorityColumnCache = null;

    /**
     * Normalized configuration per manufacturing step.
     */
    public function getStepConfig(string $step): array
    {
        $configs = [
            'pressing' => [
                'step'             => 'pressing',
                'title'            => 'Tổng hợp đơn hàng ép ván',
                'scan_modal_title' => 'Quét đơn ép ván',
                'scan_modal_desc'  => 'Quét mã QR tấm ván để xác nhận hoàn thành ép ván và theo dõi tiến độ từng đơn.',
                'complete_route'   => route('processes.pressing.complete'),
                'page_route'       => route('processes.pressing'),
                'supports_rollback'=> true,
                'complete_actions' => ['ép đơn', 'ép dự trữ', 'complete'],
                'issue_actions'    => ['quay lại ép', 'lỗi ép ván'],
                'relevant_actions' => ['ép đơn', 'ép dự trữ', 'complete', 'làm lệnh ép', 'xuất kho ván', 'quay lại ép', 'lỗi ép ván'],
            ],
            'plate-export' => [
                'step'             => 'plate-export',
                'title'            => 'Tổng hợp đơn hàng xuất tấm',
                'scan_modal_title' => 'Quét xuất tấm',
                'scan_modal_desc'  => 'Chỉ quét mã QR tấm để ghi nhận xuất tấm và tổng hợp số mã QR xuất trong ngày.',
                'complete_route'   => route('processes.plate-export.complete'),
                'page_route'       => route('processes.plate-export'),
                'supports_rollback'=> true,
                'complete_actions' => ['xuất tấm'],
                'issue_actions'    => ['quay lại xuất tấm'],
                'relevant_actions' => ['xuất tấm', 'quay lại xuất tấm'],
            ],
            'cnc' => [
                'step'             => 'cnc',
                'title'            => 'Tổng hợp đơn hàng cắt CNC',
                'scan_modal_title' => 'Quét đơn cắt CNC',
                'scan_modal_desc'  => 'Quét mã QR tấm để xác nhận hoàn thành CNC và theo dõi số lượng đã quét / chưa quét.',
                'complete_route'   => route('processes.cnc.complete'),
                'page_route'       => route('processes.cnc'),
                'supports_rollback'=> true,
                'complete_actions' => ['hoàn thành cnc'],
                'issue_actions'    => ['quay lại cnc', 'lỗi cắt cnc'],
                'relevant_keywords'=> ['cnc'],
            ],
            'cnc-don' => [
                'step'             => 'cnc-don',
                'cnc_machine'      => 'CNC Đơn',
                'title'            => 'Tổng hợp đơn hàng cắt CNC Đơn',
                'scan_modal_title' => 'Quét đơn cắt CNC Đơn',
                'scan_modal_desc'  => 'Máy CNC Đơn · Quét mã QR tấm để xác nhận hoàn thành CNC và theo dõi tiến độ.',
                'complete_route'   => route('processes.cnc.complete'),
                'page_route'       => route('processes.cnc-don'),
                'supports_rollback'=> true,
                'complete_actions' => ['hoàn thành cnc'],
                'issue_actions'    => ['quay lại cnc', 'lỗi cắt cnc'],
                'relevant_keywords'=> ['cnc'],
            ],
            'cnc-doi' => [
                'step'             => 'cnc-doi',
                'cnc_machine'      => 'CNC Đôi',
                'title'            => 'Tổng hợp đơn hàng cắt CNC Đôi',
                'scan_modal_title' => 'Quét đơn cắt CNC Đôi',
                'scan_modal_desc'  => 'Máy CNC Đôi · Quét mã QR tấm để xác nhận hoàn thành CNC và theo dõi tiến độ.',
                'complete_route'   => route('processes.cnc.complete'),
                'page_route'       => route('processes.cnc-doi'),
                'supports_rollback'=> true,
                'complete_actions' => ['hoàn thành cnc'],
                'issue_actions'    => ['quay lại cnc', 'lỗi cắt cnc'],
                'relevant_keywords'=> ['cnc'],
            ],
            'edge-banding' => [
                'step'             => 'edge-banding',
                'title'            => 'Tổng hợp đơn hàng dán cạnh',
                'scan_modal_title' => 'Quét đơn dán cạnh',
                'scan_modal_desc'  => 'Quét mã QR tấm để xác nhận hoàn thành dán cạnh và theo dõi tiến độ từng đơn.',
                'complete_route'   => route('processes.edge-banding.complete'),
                'page_route'       => route('processes.edge-banding'),
                'supports_rollback'=> true,
                'complete_actions' => ['hoàn thành dán cạnh'],
                'issue_actions'    => ['quay lại dán cạnh', 'lỗi dán cạnh'],
                'relevant_keywords'=> ['dán cạnh'],
            ],
            'finishing' => [
                'step'             => 'finishing',
                'title'            => 'Tổng hợp đơn hàng làm đẹp',
                'scan_modal_title' => 'Quét đơn làm đẹp',
                'scan_modal_desc'  => 'Quét mã QR tấm để xác nhận hoàn thành làm đẹp và theo dõi tiến độ từng đơn.',
                'complete_route'   => route('processes.finishing.complete'),
                'page_route'       => route('processes.finishing'),
                'supports_rollback'=> true,
                'complete_actions' => ['hoàn thành làm đẹp'],
                'issue_actions'    => ['quay lại làm đẹp', 'lỗi làm đẹp'],
                'relevant_keywords'=> ['làm đẹp'],
            ],
            'qc' => [
                'step'             => 'qc',
                'title'            => 'Tổng hợp đơn hàng kiểm soát QC',
                'scan_modal_title' => 'Quét đơn kiểm soát QC',
                'scan_modal_desc'  => 'Quét mã QR tấm để xác nhận hoàn thành QC và theo dõi tiến độ kiểm tra từng đơn.',
                'complete_route'   => route('processes.qc.complete'),
                'page_route'       => route('processes.qc'),
                'supports_rollback'=> false,
                'complete_prefixes'=> ['hoàn thành qc'],
                'issue_actions'    => ['ghi nhận lỗi'],
                'issue_prefixes'   => ['lỗi'],
                'relevant_prefixes'=> ['hoàn thành qc', 'ghi nhận lỗi', 'lỗi'],
            ],
        ];

        if (!isset($configs[$step])) {
            abort(404, 'Công đoạn không hợp lệ.');
        }

        return $configs[$step];
    }

    /**
     * Build paginated order summaries and aggregate KPI counters for a step.
     */
    public function getPaginatedOrderSummaries(string $step, Request $request): array
    {
        $perPage = max(1, (int) $request->input('per_page', 15));
        $page = max(1, (int) $request->input('page', 1));
        $search = trim((string) $request->input('search', ''));
        $scanStatus = (string) $request->input('scan_status', 'all');

        $dateParams = $this->getDateFilterParams($request);
        $startDate = $dateParams['start_date'];
        $endDate = $dateParams['end_date'];

        $allOrders = $this->collectOrderSummaries($step, null, $search);

        // Apply date filter before KPI calculation (so sánh chuỗi YYYY-MM-DD nhanh, không gọi Carbon::parse)
        if ($startDate || $endDate) {
            $allOrders = $allOrders->filter(function (object $order) use ($startDate, $endDate) {
                if (!empty($order->scan_dates)) {
                    foreach ($order->scan_dates as $scanDate => $_) {
                        if ($this->dateInRange($scanDate, $startDate, $endDate)) {
                            return true;
                        }
                    }
                    return false;
                }

                $fallbackDate = !empty($order->order_created_at) ? substr((string) $order->order_created_at, 0, 10) : null;
                return ($fallbackDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fallbackDate))
                    ? $this->dateInRange($fallbackDate, $startDate, $endDate)
                    : true;
            })->values();
        }

        // KPIs reflect date + search filtered dataset before status tab filter
        $stats = [
            'total_orders'      => $allOrders->count(),
            'total_plates'      => (int) $allOrders->sum('total_count'),
            'scanned_plates'    => (int) $allOrders->sum('scanned_count'),
            'unscanned_plates'  => (int) $allOrders->sum('unscanned_count'),
            'completed_orders'  => $allOrders->where('is_completed', true)->count(),
            'today_plates'      => (int) $allOrders->sum('scanned_today_count'),
            'issue_plates'      => (int) $allOrders->sum('issue_count'),
        ];

        // Status filter tab
        if ($scanStatus === 'pending') {
            $allOrders = $allOrders->filter(fn (object $o) => $o->unscanned_count > 0)->values();
        } elseif ($scanStatus === 'completed') {
            $allOrders = $allOrders->filter(fn (object $o) => $o->is_completed)->values();
        }

        // Sort strictly matching /orders/production-plan:
        // 1. Uncompleted at step & not completed globally go first; completed drop to bottom
        // 2. Completed group sorted by latest update/scan time descending
        // 3. Active group sorted by: production_priority DESC -> deadline ASC -> order_date/created_at ASC -> order_id ASC
        $sorted = $this->sortByProductionPlan($allOrders);

        $planPos = 0;
        $sorted = $sorted->map(function (object $order) use (&$planPos) {
            $isGloballyOrStepDone = $order->is_completed || ($order->order_status === 'completed');
            if (!$isGloballyOrStepDone) {
                $planPos++;
                $order->plan_position = $planPos;
            } else {
                $order->plan_position = null;
            }
            return $order;
        })->values();

        $offset = ($page - 1) * $perPage;
        $paginator = new LengthAwarePaginator(
            $sorted->slice($offset, $perPage)->values(),
            $sorted->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return [$paginator, $stats];
    }

    /**
     * Get summary metrics for one order after scanning a plate.
     */
    public function getSingleOrderSummary(string $step, int $orderId): ?object
    {
        return $this->collectOrderSummaries($step, $orderId, '')->first();
    }

    /**
     * Resolve an Order ID from any plate product_id across the 3 plate tables.
     */
    public function findOrderIdByProductCode(string $productCode): ?int
    {
        $codeStr = trim($productCode);
        if (str_contains($codeStr, '_')) {
            $codeStr = trim(explode('_', $codeStr)[0]);
        }
        if ($codeStr === '') {
            return null;
        }

        foreach ($this->plateSources() as $src) {
            $orderId = DB::table($src['code_table'] . ' as c')
                ->join($src['item_table'] . ' as i', 'c.' . $src['fk'], '=', 'i.id')
                ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                ->where('c.product_id', $codeStr)
                ->value('s.order_id');

            if ($orderId) {
                return (int) $orderId;
            }
        }

        return null;
    }

    /**
     * Tính thứ tự ưu tiên toàn cục khớp với bảng Sắp xếp đơn hàng:
     * 1. production_priority DESC -> 2. deadline ASC -> 3. order_date/created_at ASC -> 4. id ASC.
     */
    public function getGlobalPlanPositionMap(): array
    {
        if (self::$hasPriorityColumnCache === null) {
            self::$hasPriorityColumnCache = Schema::hasColumn('orders', 'production_priority');
        }
        $hasPriorityColumn = self::$hasPriorityColumnCache;
        $nowTs = time();

        $rows = \App\Models\Order::query()
            ->select([
                'id',
                'order_code',
                'customer_name',
                'status',
                'order_date',
                'deadline',
                'created_at',
                $hasPriorityColumn ? 'production_priority' : DB::raw('0 as production_priority'),
            ])
            ->where(function ($q) {
                $q->whereNull('status')
                  ->orWhereNotIn('status', ['draft', 'cancelled', 'completed']);
            })
            ->whereNotNhapKho()
            ->toBase()
            ->get();

        $items = [];
        foreach ($rows as $row) {
            $deadlineTs = $this->parseTimestampFast($row->deadline ?? null);
            $orderDateTs = $this->parseTimestampFast($row->order_date ?? null)
                ?? $this->parseTimestampFast($row->created_at ?? null)
                ?? PHP_INT_MAX;
            $prio = (int) ($row->production_priority ?? 0);
            $isOverdue = $deadlineTs !== null && $deadlineTs < $nowTs;
            $isUrgent = $deadlineTs !== null && !$isOverdue && ($deadlineTs - $nowTs) <= 86400;

            $items[] = [
                'order_id'            => (int) $row->id,
                'order_code'          => $row->order_code ?: ('Đơn #' . $row->id),
                'customer_name'       => $row->customer_name ?: '—',
                'production_priority' => $prio,
                'is_prioritized'      => $prio > 0,
                'deadline_ts'         => $deadlineTs ?? PHP_INT_MAX,
                'formatted_deadline'  => $deadlineTs !== null ? date('H:i d/m', $deadlineTs) : null,
                'is_overdue'          => $isOverdue,
                'is_urgent'           => $isUrgent,
                'order_date_ts'       => $orderDateTs,
            ];
        }

        usort($items, static function (array $a, array $b) {
            if ($a['production_priority'] !== $b['production_priority']) {
                return $b['production_priority'] <=> $a['production_priority'];
            }
            if ($a['deadline_ts'] !== $b['deadline_ts']) {
                return $a['deadline_ts'] <=> $b['deadline_ts'];
            }
            if ($a['order_date_ts'] !== $b['order_date_ts']) {
                return $a['order_date_ts'] <=> $b['order_date_ts'];
            }
            return $a['order_id'] <=> $b['order_id'];
        });

        $map = [];
        $pos = 0;
        foreach ($items as $item) {
            $pos++;
            $item['plan_position'] = $pos;
            $map[$item['order_id']] = $item;
        }

        return $map;
    }

    /**
     * Thu thập toàn bộ các tấm đã quét hoàn thành tại một công đoạn trong đúng ngày targetDate (YYYY-MM-DD).
     */
    public function getDailyScannedPlates(string $step, string $targetDate): Collection
    {
        $config = $this->getStepConfig($step);
        $plates = collect();

        foreach ($this->plateSources() as $src) {
            DB::table($src['code_table'] . ' as c')
                ->join($src['item_table'] . ' as i', 'c.' . $src['fk'], '=', 'i.id')
                ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                ->join('orders as o', 's.order_id', '=', 'o.id')
                ->whereNotNull('c.status')
                ->where('c.status', '!=', '[]')
                ->whereNotIn('o.status', ['cancelled'])
                ->select([
                    'c.id as code_pk',
                    'c.product_id',
                    'c.status',
                    'c.updated_at',
                    's.id as supply_id',
                    's.order_supply_code',
                    's.supply_name',
                    's.quantity as supply_quantity',
                    'o.id as order_id',
                    'o.order_code',
                    'o.customer_name',
                    DB::raw($src['name_col'] . ' as product_name'),
                ])
                ->orderBy('c.id')
                ->chunkById(1000, function ($rows) use ($plates, $config, $targetDate, $src) {
                    foreach ($rows as $row) {
                        $state = $this->evaluatePlateStepState($row->status, $row->updated_at, $config);
                        if (!$state['is_scanned'] || $state['date'] !== $targetDate) {
                            continue;
                        }
                        $plates->push((object) [
                            'source'          => 'order_plate',
                            'type'            => $src['type'],
                            'product_code'    => $row->product_id,
                            'product_name'    => $row->product_name ?: '—',
                            'supply_id'       => (int) $row->supply_id,
                            'supply_code'     => trim((string) ($row->order_supply_code ?? '')),
                            'supply_name'     => trim((string) ($row->supply_name ?? '')),
                            'supply_quantity' => (float) ($row->supply_quantity ?? 0),
                            'order_id'        => (int) $row->order_id,
                            'order_code'      => $row->order_code ?: ('ĐH #' . $row->order_id),
                            'customer_name'   => $row->customer_name ?: '—',
                            'wood_board_id'   => null,
                            'scanned_at'      => $state['time'],
                        ]);
                    }
                }, 'c.id', 'code_pk');
        }

        if ($step === 'pressing' && Schema::hasTable('pressing_order_items')) {
            DB::table('pressing_order_items as pi')
                ->join('pressing_orders as po', 'pi.pressing_order_id', '=', 'po.id')
                ->leftJoin('orders as o', 'po.order_id', '=', 'o.id')
                ->where('pi.status', 'completed')
                ->whereNotNull('pi.status_logs')
                ->select([
                    'pi.id as pi_pk',
                    'pi.piece_code',
                    'pi.status_logs',
                    'pi.updated_at',
                    'po.id as pressing_order_id',
                    'po.code as pressing_code',
                    'po.material_name',
                    'po.wood_board_id',
                    'po.purpose',
                    'o.id as order_id',
                    'o.order_code',
                    'o.customer_name',
                ])
                ->orderBy('pi.id')
                ->chunkById(500, function ($rows) use ($plates, $config, $targetDate) {
                    foreach ($rows as $row) {
                        $state = $this->evaluatePlateStepState($row->status_logs, $row->updated_at, $config);
                        if (!$state['is_scanned'] || $state['date'] !== $targetDate) {
                            continue;
                        }
                        $plates->push((object) [
                            'source'          => 'pressing_order',
                            'type'            => 'pressing_order',
                            'product_code'    => $row->piece_code,
                            'product_name'    => $row->material_name ?: 'Lệnh ép ván',
                            'supply_id'       => 'po_' . $row->pressing_order_id,
                            'supply_code'     => trim((string) ($row->pressing_code ?? '')),
                            'supply_name'     => trim((string) ($row->material_name ?? '')),
                            'supply_quantity' => 1.0,
                            'order_id'        => $row->order_id ? (int) $row->order_id : ('po_' . $row->pressing_order_id),
                            'order_code'      => $row->order_code ?: ($row->pressing_code ?: 'Lệnh ép'),
                            'customer_name'   => $row->customer_name ?: ($row->purpose === 'stock' ? 'Ép dự trữ kho' : '—'),
                            'wood_board_id'   => $row->wood_board_id ? (int) $row->wood_board_id : null,
                            'scanned_at'      => $state['time'],
                        ]);
                    }
                }, 'pi.id', 'pi_pk');
        }

        return $plates;
    }

    /**
     * Return per-plate status breakdown for a specific order at a specific step.
     */
    public function getOrderPlates(string $step, int $orderId): ?array
    {
        $order = DB::table('orders')
            ->where('id', $orderId)
            ->select(['id', 'order_code', 'customer_name', 'status', 'created_at', 'updated_at'])
            ->first();

        if (!$order) {
            return null;
        }

        $config = $this->getStepConfig($step);
        $plates = [];
        $scannedCount = 0;
        $issueCount = 0;

        foreach ($this->plateSources() as $src) {
            $dimCols = $src['dim_cols'];
            $rows = DB::table($src['code_table'] . ' as c')
                ->join($src['item_table'] . ' as i', 'c.' . $src['fk'], '=', 'i.id')
                ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                ->where('s.order_id', $orderId)
                ->select(array_merge([
                    'c.id as code_pk',
                    'c.product_id',
                    'c.status',
                    'c.updated_at',
                    DB::raw($src['name_col'] . ' as product_name'),
                    'i.notes as item_notes',
                    'i.thickness',
                ], $dimCols))
                ->orderBy('c.id')
                ->get();

            foreach ($rows as $row) {
                $stepState = $this->evaluatePlateStepState($row->status, $row->updated_at, $config);
                if ($stepState['is_scanned']) {
                    $scannedCount++;
                }
                if ($stepState['is_issue']) {
                    $issueCount++;
                }

                $plates[] = [
                    'product_code' => $row->product_id,
                    'product_name' => $row->product_name ?: '—',
                    'type'         => $src['type'],
                    'dimensions'   => $this->formatDimensions($src['type'], $row),
                    'is_scanned'   => $stepState['is_scanned'],
                    'is_issue'     => $stepState['is_issue'],
                    'action'       => $stepState['action'],
                    'operator'     => $stepState['operator'],
                    'time'         => $stepState['formatted_time'],
                    'notes'        => $stepState['notes'] ?: ($row->item_notes ?: ''),
                ];
            }
        }

        // Unscanned and issue plates appear first so operators immediately see what remains
        usort($plates, function (array $a, array $b) {
            if ($a['is_scanned'] !== $b['is_scanned']) {
                return $a['is_scanned'] ? 1 : -1;
            }
            if ($a['is_issue'] !== $b['is_issue']) {
                return $a['is_issue'] ? -1 : 1;
            }
            return strcmp($a['product_code'], $b['product_code']);
        });

        $totalCount = count($plates);

        return [
            'order' => [
                'order_id'        => (int) $order->id,
                'order_code'      => $order->order_code ?: ('Đơn #' . $order->id),
                'customer_name'   => $order->customer_name ?: '—',
                'order_status'    => $order->status,
                'total_count'     => $totalCount,
                'scanned_count'   => $scannedCount,
                'unscanned_count' => max(0, $totalCount - $scannedCount),
                'issue_count'     => $issueCount,
                'progress_pct'    => $totalCount > 0 ? (int) round(($scannedCount / $totalCount) * 100) : 0,
            ],
            'plates' => $plates,
        ];
    }

    /**
     * Aggregate order-level scan counts across all 3 plate tables cleanly without model hydration.
     */
    protected function collectOrderSummaries(string $step, ?int $onlyOrderId, string $search): Collection
    {
        $config = $this->getStepConfig($step);
        $needle = mb_strtolower(trim($search));
        $todayStr = date('Y-m-d');
        $nowTs = time();

        if (self::$hasPriorityColumnCache === null) {
            self::$hasPriorityColumnCache = Schema::hasColumn('orders', 'production_priority');
        }
        $hasPriorityColumn = self::$hasPriorityColumnCache;

        // 1. Nạp danh sách orders hợp lệ 1 lần duy nhất thay vì lặp metadata trên hàng chục nghìn dòng tấm
        $orderQuery = DB::table('orders')
            ->select([
                'id',
                'order_code',
                'customer_name',
                'status',
                'order_date',
                'deadline',
                'created_at',
                'updated_at',
                $hasPriorityColumn ? 'production_priority' : DB::raw('0 as production_priority'),
            ]);

        if ($onlyOrderId !== null) {
            $orderQuery->where('id', $onlyOrderId);
        } else {
            $orderQuery->where(function ($q) {
                $q->whereNull('status')
                    ->orWhereNotIn('status', ['draft', 'cancelled']);
            });
        }

        // Nếu có tìm kiếm, thu gọn tập đơn hàng bằng SQL trước khi quét mã tấm
        $matchedByOrderIds = null;
        if ($needle !== '' && $onlyOrderId === null) {
            $like = '%' . $needle . '%';
            $matchedIds = [];

            $directIds = (clone $orderQuery)
                ->where(function ($q) use ($like) {
                    $q->where('order_code', 'like', $like)
                      ->orWhere('customer_name', 'like', $like);
                })
                ->pluck('id')
                ->all();
            foreach ($directIds as $did) {
                $matchedIds[(int) $did] = true;
            }

            foreach ($this->plateSources() as $src) {
                $plateMatchIds = DB::table($src['code_table'] . ' as c')
                    ->join($src['item_table'] . ' as i', 'c.' . $src['fk'], '=', 'i.id')
                    ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                    ->where(function ($q) use ($like, $src) {
                        $q->where('c.product_id', 'like', $like)
                          ->orWhere($src['name_col'], 'like', $like);
                    })
                    ->distinct()
                    ->pluck('s.order_id')
                    ->all();
                foreach ($plateMatchIds as $pmid) {
                    $matchedIds[(int) $pmid] = true;
                }
            }

            $matchedByOrderIds = array_keys($matchedIds);
            if (empty($matchedByOrderIds)) {
                return collect();
            }
            $orderQuery->whereIn('id', $matchedByOrderIds);
        }

        $orders = [];
        foreach ($orderQuery->get() as $oRow) {
            $oid = (int) $oRow->id;
            $orders[$oid] = [
                'order_id'            => $oid,
                'order_code'          => $oRow->order_code ?: ('Đơn #' . $oid),
                'customer_name'       => $oRow->customer_name ?: '—',
                'order_status'        => $oRow->status,
                'production_priority' => (int) ($oRow->production_priority ?? 0),
                'order_date'          => $oRow->order_date,
                'order_deadline'      => $oRow->deadline,
                'order_created_at'    => $oRow->created_at,
                'order_updated_at'    => $oRow->updated_at,
                'total_count'         => 0,
                'scanned_count'       => 0,
                'unscanned_count'     => 0,
                'issue_count'         => 0,
                'scanned_today_count' => 0,
                'last_scan_time'      => null,
                'last_operator'       => null,
                'scan_dates'          => [],
            ];
        }

        if (empty($orders)) {
            return collect();
        }

        // 2. Đếm tổng số tấm chưa quét (status NULL / '[]' / '') ngay trong MySQL + chỉ đọc dòng có log status
        foreach ($this->plateSources() as $src) {
            // 2a. Các tấm chưa có log nào -> COUNT(*) GROUP BY s.order_id
            $emptyCountsQ = DB::table($src['code_table'] . ' as c')
                ->join($src['item_table'] . ' as i', 'c.' . $src['fk'], '=', 'i.id')
                ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                ->where(function ($q) {
                    $q->whereNull('c.status')
                      ->orWhere('c.status', '[]')
                      ->orWhere('c.status', '');
                });
            if ($onlyOrderId !== null) {
                $emptyCountsQ->where('s.order_id', $onlyOrderId);
            } elseif ($matchedByOrderIds !== null) {
                $emptyCountsQ->whereIn('s.order_id', $matchedByOrderIds);
            }
            $emptyCounts = $emptyCountsQ
                ->groupBy('s.order_id')
                ->selectRaw('s.order_id, COUNT(*) as cnt')
                ->pluck('cnt', 'order_id');
            foreach ($emptyCounts as $oid => $cnt) {
                $oidInt = (int) $oid;
                if (isset($orders[$oidInt])) {
                    $orders[$oidInt]['total_count'] += (int) $cnt;
                }
            }

            // 2b. Các tấm đã có log status -> chỉ lấy 4 cột nhẹ qua chunkById
            $loggedQ = DB::table($src['code_table'] . ' as c')
                ->join($src['item_table'] . ' as i', 'c.' . $src['fk'], '=', 'i.id')
                ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                ->whereNotNull('c.status')
                ->where('c.status', '!=', '[]')
                ->where('c.status', '!=', '')
                ->select([
                    'c.id as code_pk',
                    'c.status',
                    'c.updated_at',
                    's.order_id',
                ])
                ->orderBy('c.id');

            if ($onlyOrderId !== null) {
                $loggedQ->where('s.order_id', $onlyOrderId);
            } elseif ($matchedByOrderIds !== null) {
                $loggedQ->whereIn('s.order_id', $matchedByOrderIds);
            }

            $loggedQ->chunkById(2000, function ($rows) use (&$orders, $config, $todayStr) {
                foreach ($rows as $row) {
                    $orderId = (int) $row->order_id;
                    if (!isset($orders[$orderId])) {
                        continue;
                    }

                    $orders[$orderId]['total_count']++;

                    $state = $this->evaluatePlateStepState($row->status, $row->updated_at, $config, true);

                    if ($state['is_scanned']) {
                        $orders[$orderId]['scanned_count']++;
                        if ($state['date'] === $todayStr) {
                            $orders[$orderId]['scanned_today_count']++;
                        }
                    } elseif ($state['is_issue']) {
                        $orders[$orderId]['issue_count']++;
                    }

                    if ($state['time']) {
                        if ($state['date']) {
                            $orders[$orderId]['scan_dates'][$state['date']] = true;
                        }
                        if (
                            $orders[$orderId]['last_scan_time'] === null
                            || strcmp($state['time'], $orders[$orderId]['last_scan_time']) > 0
                        ) {
                            $orders[$orderId]['last_scan_time'] = $state['time'];
                            $orders[$orderId]['last_operator'] = $state['operator'];
                        }
                    }
                }
            }, 'c.id', 'code_pk');
        }

        $result = collect();
        foreach ($orders as $order) {
            $total = $order['total_count'];
            if ($total <= 0) {
                continue;
            }

            $scanned = $order['scanned_count'];
            $unscanned = max(0, $total - $scanned);
            $lastTime = $order['last_scan_time'];

            $lastTimeTs = $this->parseTimestampFast($lastTime);
            $formattedLastTime = $lastTimeTs !== null ? date('H:i d/m', $lastTimeTs) : ($lastTime ?: null);

            $deadlineTs = $this->parseTimestampFast($order['order_deadline'] ?? null);
            $orderDateTs = $this->parseTimestampFast($order['order_date'] ?? null)
                ?? $this->parseTimestampFast($order['order_created_at'] ?? null);
            $updatedTs = $lastTimeTs
                ?? $this->parseTimestampFast($order['order_updated_at'] ?? null)
                ?? $this->parseTimestampFast($order['order_created_at'] ?? null)
                ?? 0;

            $isStepDone = $unscanned === 0;
            $isPlanDone = $isStepDone || ($order['order_status'] === 'completed');
            $isOverdue = !$isPlanDone && $deadlineTs !== null && $deadlineTs < $nowTs;
            $isUrgent = !$isPlanDone && $deadlineTs !== null && !$isOverdue && ($deadlineTs - $nowTs) <= 86400;

            $result->push((object) [
                'order_id'            => $order['order_id'],
                'order_code'          => $order['order_code'],
                'customer_name'       => $order['customer_name'],
                'order_status'        => $order['order_status'],
                'production_priority' => (int) ($order['production_priority'] ?? 0),
                'order_created_at'    => $order['order_created_at'],
                'formatted_deadline'  => $deadlineTs !== null ? date('H:i d/m', $deadlineTs) : null,
                'deadline_ts'         => $deadlineTs,
                'order_date_ts'       => $orderDateTs,
                'updated_ts'          => $updatedTs,
                'is_overdue'          => $isOverdue,
                'is_urgent'           => $isUrgent,
                'total_count'         => $total,
                'scanned_count'       => $scanned,
                'unscanned_count'     => $unscanned,
                'issue_count'         => $order['issue_count'],
                'scanned_today_count' => $order['scanned_today_count'],
                'progress_pct'        => (int) round(($scanned / $total) * 100),
                'is_completed'        => $isStepDone,
                'is_plan_completed'   => $isPlanDone,
                'last_scan_time'      => $lastTime,
                'formatted_last_time' => $formattedLastTime,
                'last_operator'       => $order['last_operator'],
                'scan_dates'          => $order['scan_dates'],
                'sort_time'           => $lastTime ?: ($order['order_updated_at'] ?: ($order['order_created_at'] ?: '')),
            ]);
        }

        return $result;
    }

    /**
     * Sắp xếp giống hệt /orders/production-plan:
     * Chưa xong lên trên (Ưu tiên cao -> Hạn giao sớm -> Ngày đơn cũ -> ID nhỏ); đã xong rơi xuống dưới.
     */
    protected function sortByProductionPlan(Collection $orders): Collection
    {
        return $orders->sort(function (object $a, object $b) {
            $aDone = (bool) ($a->is_plan_completed ?? $a->is_completed);
            $bDone = (bool) ($b->is_plan_completed ?? $b->is_completed);

            if ($aDone !== $bDone) {
                return $aDone ? 1 : -1;
            }

            if ($aDone) {
                $updA = (int) ($a->updated_ts ?? 0);
                $updB = (int) ($b->updated_ts ?? 0);
                if ($updA !== $updB) {
                    return $updB <=> $updA;
                }
                return $b->order_id <=> $a->order_id;
            }

            $prioA = (int) ($a->production_priority ?? 0);
            $prioB = (int) ($b->production_priority ?? 0);
            if ($prioA !== $prioB) {
                return $prioB <=> $prioA;
            }

            $deadA = $a->deadline_ts ?? PHP_INT_MAX;
            $deadB = $b->deadline_ts ?? PHP_INT_MAX;
            if ($deadA !== $deadB) {
                return $deadA <=> $deadB;
            }

            $dateA = $a->order_date_ts ?? PHP_INT_MAX;
            $dateB = $b->order_date_ts ?? PHP_INT_MAX;
            if ($dateA !== $dateB) {
                return $dateA <=> $dateB;
            }

            return $a->order_id <=> $b->order_id;
        })->values();
    }

    protected function parseTimestampFast($value): ?int
    {
        if (empty($value) || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') {
            return null;
        }
        $ts = strtotime((string) $value);
        return $ts !== false ? $ts : null;
    }

    protected function parseDateSafe($value): ?Carbon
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

    /**
     * Evaluate the latest relevant log entry on a single plate for the given step config.
     */
    protected function evaluatePlateStepState($rawStatus, $fallbackUpdatedAt, array $config, bool $fastSummaryMode = false): array
    {
        $statusLogs = is_array($rawStatus) ? $rawStatus : json_decode((string) $rawStatus, true);
        if (!is_array($statusLogs) || empty($statusLogs)) {
            return [
                'is_scanned'     => false,
                'is_issue'       => false,
                'action'         => null,
                'operator'       => null,
                'time'           => null,
                'formatted_time' => null,
                'date'           => null,
                'notes'          => null,
            ];
        }

        $latestLog = null;
        foreach ($statusLogs as $log) {
            if (!is_array($log)) {
                continue;
            }
            $actLower = mb_strtolower(trim((string) ($log['action'] ?? '')));
            if ($actLower === '') {
                continue;
            }
            if ($this->matchesStepAction($actLower, $config)) {
                $latestLog = $log;
            }
        }

        if ($latestLog === null) {
            return [
                'is_scanned'     => false,
                'is_issue'       => false,
                'action'         => null,
                'operator'       => null,
                'time'           => null,
                'formatted_time' => null,
                'date'           => null,
                'notes'          => null,
            ];
        }

        $latestLower = mb_strtolower(trim((string) ($latestLog['action'] ?? '')));
        $isScanned = $this->matchesActionList(
            $latestLower,
            $config['complete_actions'] ?? [],
            $config['complete_prefixes'] ?? []
        );
        $isIssue = !$isScanned && $this->matchesActionList(
            $latestLower,
            $config['issue_actions'] ?? [],
            $config['issue_prefixes'] ?? []
        );

        $rawTime = $latestLog['time'] ?? ($fallbackUpdatedAt ? (string) $fallbackUpdatedAt : null);
        $normalizedTime = null;
        $dateStr = null;
        $formattedTime = null;

        if ($rawTime) {
            $rawStr = trim((string) $rawTime);
            if ($fastSummaryMode) {
                // Tránh khởi tạo hàng chục nghìn Carbon object trong collectOrderSummaries
                if (preg_match('/^(\d{4}-\d{2}-\d{2})(?:[ T](\d{2}:\d{2}(?::\d{2})?))?/', $rawStr, $m)) {
                    $dateStr = $m[1];
                    $normalizedTime = $m[1] . ' ' . ($m[2] ?? '00:00:00');
                } elseif (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})(?:[ T](\d{2}:\d{2}(?::\d{2})?))?/', $rawStr, $m)) {
                    $dateStr = $m[3] . '-' . $m[2] . '-' . $m[1];
                    $normalizedTime = $dateStr . ' ' . ($m[4] ?? '00:00:00');
                } elseif (($ts = strtotime($rawStr)) !== false) {
                    $dateStr = date('Y-m-d', $ts);
                    $normalizedTime = date('Y-m-d H:i:s', $ts);
                } else {
                    $normalizedTime = $rawStr;
                }
            } else {
                try {
                    $carbon = Carbon::parse($rawStr);
                    $normalizedTime = $carbon->toDateTimeString();
                    $dateStr = $carbon->toDateString();
                    $formattedTime = $carbon->format('H:i d/m');
                } catch (\Throwable $e) {
                    $normalizedTime = $rawStr;
                    $formattedTime = $normalizedTime;
                }
            }
        }

        return [
            'is_scanned'     => $isScanned,
            'is_issue'       => $isIssue,
            'action'         => $latestLog['action'] ?? null,
            'operator'       => $latestLog['operator'] ?? $latestLog['user'] ?? 'Hệ thống',
            'time'           => $normalizedTime,
            'formatted_time' => $formattedTime,
            'date'           => $dateStr,
            'notes'          => $latestLog['notes'] ?? null,
        ];
    }

    protected function matchesStepAction(string $actLower, array $config): bool
    {
        if (!empty($config['relevant_actions']) && in_array($actLower, $config['relevant_actions'], true)) {
            return true;
        }
        foreach ($config['relevant_keywords'] ?? [] as $kw) {
            if (str_contains($actLower, $kw)) {
                return true;
            }
        }
        foreach ($config['relevant_prefixes'] ?? [] as $prefix) {
            if (str_starts_with($actLower, $prefix)) {
                return true;
            }
        }
        return false;
    }

    protected function matchesActionList(string $actLower, array $exactList, array $prefixList): bool
    {
        if (!empty($exactList) && in_array($actLower, $exactList, true)) {
            return true;
        }
        foreach ($prefixList as $prefix) {
            if (str_starts_with($actLower, $prefix)) {
                return true;
            }
        }
        return false;
    }

    protected function plateSources(): array
    {
        return [
            [
                'code_table' => 'acrylic_order_item_codes',
                'item_table' => 'acrylic_order_items',
                'fk'         => 'acrylic_order_item_id',
                'name_col'   => 'i.product_name',
                'type'       => 'acrylic',
                'dim_cols'   => ['i.height', 'i.width'],
            ],
            [
                'code_table' => 'glass_order_item_codes',
                'item_table' => 'glass_order_items',
                'fk'         => 'glass_order_item_id',
                'name_col'   => 'i.product_name',
                'type'       => 'glass',
                'dim_cols'   => ['i.height', 'i.width'],
            ],
            [
                'code_table' => 'min_late_order_item_codes',
                'item_table' => 'min_late_order_items',
                'fk'         => 'min_late_order_item_id',
                'name_col'   => 'i.name',
                'type'       => 'min_late',
                'dim_cols'   => ['i.size'],
            ],
        ];
    }

    protected function formatDimensions(string $type, object $row): string
    {
        if ($type === 'min_late') {
            $parts = array_filter([
                !empty($row->size) ? trim((string) $row->size) : null,
                !empty($row->thickness) ? ($row->thickness . 'mm') : null,
            ]);
            return !empty($parts) ? implode(' · ', $parts) : '—';
        }

        $h = $row->height ?? null;
        $w = $row->width ?? null;
        $t = $row->thickness ?? null;

        if ($h && $w) {
            return $h . ' × ' . $w . ($t ? ' × ' . $t . 'mm' : '');
        }
        return $t ? ($t . 'mm') : '—';
    }

    protected function dateInRange(string $dateStr, ?string $startDate, ?string $endDate): bool
    {
        if ($startDate && $endDate) {
            return $dateStr >= $startDate && $dateStr <= $endDate;
        }
        if ($startDate) {
            return $dateStr >= $startDate;
        }
        if ($endDate) {
            return $dateStr <= $endDate;
        }
        return true;
    }
}
