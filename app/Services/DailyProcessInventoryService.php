<?php

namespace App\Services;

use App\Models\InventoryIssue;
use App\Models\InventoryReceipt;
use App\Models\Material;
use App\Models\Warehouse;
use App\Models\WoodBoard;
use App\Models\WoodBoardPrice;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class DailyProcessInventoryService
{
    public function __construct(
        protected ProcessOrderSummaryService $orderSummaryService,
        protected InventoryService $inventoryService
    ) {}

    /**
     * Tổng hợp danh sách tấm ván đã quét hoàn thành trong ngày tại công đoạn (pressing/cnc) để lập phiếu xuất/nhập kho cuối ngày.
     */
    public function previewDailySummary(string $step, string $date, ?int $warehouseId = null): array
    {
        $step = in_array($step, ['pressing', 'plate-export', 'cnc'], true) ? $step : 'pressing';
        $targetDate = Carbon::parse($date)->toDateString();

        $warehouses = Warehouse::orderByRaw("
            CASE
                WHEN code = 'KHO-VAN' OR LOWER(name) LIKE '%ván%' OR LOWER(name) LIKE '%tấm%' OR LOWER(name) LIKE '%gỗ%' THEN 0
                WHEN code = 'KHO-CHI' OR LOWER(name) LIKE '%chỉ%' THEN 2
                ELSE 1
            END, name ASC
        ")->get(['id', 'code', 'name']);

        $selectedWarehouseId = $warehouseId ?: ($warehouses->first()?->id ?? null);

        $materials = Material::where('status', 'active')
            ->with('boardPrice')
            ->orderBy('code')
            ->get(['id', 'warehouse_id', 'code', 'name', 'unit', 'item_type', 'cost_price', 'current_stock', 'wood_board_id', 'wood_board_price_id']);

        $materialOptions = $materials->map(function (Material $m) {
            $cost = (float) ($m->cost_price ?: 0);
            if ($cost <= 0 && $m->boardPrice && (float) $m->boardPrice->price_board > 0) {
                $cost = (float) $m->boardPrice->price_board;
            }
            return [
                'id'            => 'mat_' . $m->id,
                'warehouse_id'  => $m->warehouse_id,
                'code'          => $m->code,
                'name'          => $m->name,
                'unit'          => $m->unit ?: 'Tấm',
                'item_type'     => $m->item_type,
                'cost_price'    => $cost,
                'current_stock' => (float) ($m->current_stock ?: 0),
            ];
        })->values();

        $plates = $this->orderSummaryService->getDailyScannedPlates($step, $targetDate);

        $groups = [];
        $distinctOrders = [];
        $totalSuppliesQty = 0.0;

        foreach ($plates as $p) {
            $distinctOrders[$p->order_id] = true;

            $matched = $this->resolveMaterialForPlate($p, $materials, $selectedWarehouseId);
            if ($matched['material_id'] !== '') {
                $groupKey = $matched['material_id'];
            } else {
                $fallbackKey = strtoupper(trim($p->supply_code ?: $p->supply_name ?: $p->product_name ?: 'UNKNOWN'));
                $groupKey = 'raw_' . md5($fallbackKey);
            }

            if (!isset($groups[$groupKey])) {
                $groups[$groupKey] = [
                    'group_key'            => $groupKey,
                    'material_id'          => $matched['material_id'],
                    'material_code'        => $matched['code'] ?: ($p->supply_code ?: '—'),
                    'material_name'        => $matched['name'] ?: ($p->supply_name ?: $p->product_name),
                    'supply_label'         => trim(($p->supply_code ? $p->supply_code . ' - ' : '') . ($p->supply_name ?: $p->product_name)),
                    'unit'                 => $matched['unit'] ?: 'Tấm',
                    'cost_price'           => $matched['cost_price'],
                    'current_stock'        => $matched['current_stock'],
                    'matched'              => $matched['material_id'] !== '',
                    'scanned_plates_count' => 0,
                    'order_supplies_qty'   => 0.0,
                    'seen_supplies'        => [],
                    'orders'               => [],
                ];
            }

            $groups[$groupKey]['scanned_plates_count']++;

            // Tổng số lượng vật tư trên đơn hàng (tránh cộng trùng nhiều tem trong cùng 1 dòng order_supply)
            if ($p->source === 'pressing_order') {
                $groups[$groupKey]['order_supplies_qty'] += 1.0;
                $totalSuppliesQty += 1.0;
            } elseif (!isset($groups[$groupKey]['seen_supplies'][$p->supply_id])) {
                $groups[$groupKey]['seen_supplies'][$p->supply_id] = true;
                $sQty = (float) ($p->supply_quantity ?: 0);
                $groups[$groupKey]['order_supplies_qty'] += $sQty;
                $totalSuppliesQty += $sQty;
            }

            $ordKey = (string) $p->order_id;
            if (!isset($groups[$groupKey]['orders'][$ordKey])) {
                $groups[$groupKey]['orders'][$ordKey] = [
                    'order_code'   => $p->order_code,
                    'scanned'      => 0,
                    'supply_qty'   => $p->source === 'pressing_order' ? 0.0 : (float) ($p->supply_quantity ?: 0),
                ];
            }
            $groups[$groupKey]['orders'][$ordKey]['scanned']++;
            if ($p->source === 'pressing_order') {
                $groups[$groupKey]['orders'][$ordKey]['supply_qty'] += 1.0;
            }
        }

        $rows = [];
        foreach ($groups as $g) {
            $orderParts = [];
            foreach ($g['orders'] as $ord) {
                $orderParts[] = "{$ord['order_code']} ({$ord['scanned']} tem)";
            }
            $ordersDetail = implode(', ', $orderParts);
            $stepText = match ($step) {
                'cnc'          => 'cắt CNC',
                'plate-export' => 'xuất tấm',
                default        => 'ép ván',
            };

            $rows[] = [
                'group_key'            => $g['group_key'],
                'material_id'          => $g['material_id'],
                'material_code'        => $g['material_code'],
                'material_name'        => $g['material_name'],
                'supply_label'         => $g['supply_label'],
                'unit'                 => $g['unit'],
                'cost_price'           => $g['cost_price'],
                'current_stock'        => $g['current_stock'],
                'matched'              => $g['matched'],
                'scanned_plates_count' => $g['scanned_plates_count'],
                'order_supplies_qty'   => round($g['order_supplies_qty'], 2),
                'orders_count'         => count($g['orders']),
                'orders_detail'        => $ordersDetail,
                'notes'                => "Cuối ngày {$stepText}: " . $ordersDetail,
            ];
        }

        usort($rows, fn ($a, $b) => $b['scanned_plates_count'] <=> $a['scanned_plates_count']);

        $existingIssues = InventoryIssue::whereDate('date', $targetDate)
            ->where(function ($q) {
                $q->where('reason', 'like', '%Cuối ngày%')
                  ->orWhere('notes', 'like', '%[Cuối ngày%');
            })
            ->orderByDesc('id')
            ->get(['id', 'code', 'total_quantity', 'reason', 'created_at'])
            ->map(fn ($v) => [
                'voucher_type'   => 'issue',
                'label'          => 'Phiếu xuất kho',
                'code'           => $v->code,
                'total_quantity' => (float) $v->total_quantity,
                'url'            => route('inventory.issues.show', $v->id),
                'time'           => $v->created_at?->format('H:i') ?? '',
            ]);

        $existingReceipts = InventoryReceipt::whereDate('date', $targetDate)
            ->where('notes', 'like', '%[Cuối ngày%')
            ->orderByDesc('id')
            ->get(['id', 'code', 'total_quantity', 'created_at'])
            ->map(fn ($v) => [
                'voucher_type'   => 'receipt',
                'label'          => 'Phiếu nhập kho',
                'code'           => $v->code,
                'total_quantity' => (float) $v->total_quantity,
                'url'            => route('inventory.receipts.show', $v->id),
                'time'           => $v->created_at?->format('H:i') ?? '',
            ]);

        return [
            'step'              => $step,
            'date'              => $targetDate,
            'date_label'        => Carbon::parse($targetDate)->format('d/m/Y'),
            'summary'           => [
                'total_scanned_plates' => $plates->count(),
                'total_materials'      => count($rows),
                'total_orders'         => count($distinctOrders),
                'total_supplies_qty'   => round($totalSuppliesQty, 2),
            ],
            'rows'              => $rows,
            'existing_vouchers' => $existingIssues->concat($existingReceipts)->values()->all(),
            'warehouses'        => $warehouses->values()->all(),
            'default_warehouse_id' => $selectedWarehouseId,
            'materials'         => $materialOptions->all(),
        ];
    }

    /**
     * Tạo 1 Phiếu Xuất Kho (PXK) hoặc Phiếu Nhập Kho (PNK) cuối ngày từ dữ liệu tổng hợp.
     */
    public function createDailyVoucher(array $payload, ?int $userId = null): array
    {
        $voucherType = ($payload['voucher_type'] ?? 'issue') === 'receipt' ? 'receipt' : 'issue';
        $step = in_array($payload['step'] ?? 'pressing', ['pressing', 'plate-export', 'cnc'], true) ? $payload['step'] : 'pressing';
        $warehouse = Warehouse::findOrFail((int) $payload['warehouse_id']);
        $date = !empty($payload['date']) ? Carbon::parse($payload['date'])->toDateString() : now()->toDateString();

        $cleanItems = [];
        foreach (($payload['items'] ?? []) as $item) {
            $matId = trim((string) ($item['material_id'] ?? ''));
            $qty = (float) ($item['quantity'] ?? 0);
            if ($matId === '' || $qty <= 0) {
                continue;
            }

            $cleanItems[] = [
                'material_id' => $matId,
                'quantity'    => $qty,
                'unit_price'  => (float) ($item['unit_price'] ?? 0),
                'height'      => isset($item['height']) && $item['height'] !== '' ? (float) $item['height'] : null,
                'width'       => isset($item['width']) && $item['width'] !== '' ? (float) $item['width'] : null,
                'notes'       => trim((string) ($item['notes'] ?? '')),
            ];
        }

        if (empty($cleanItems)) {
            throw new \InvalidArgumentException('Chưa có dòng vật tư hợp lệ (đã chọn vật tư kho và số lượng > 0).');
        }

        $stepLabel = match ($step) {
            'cnc'          => 'Cắt CNC',
            'plate-export' => 'Xuất tấm',
            default        => 'Ép ván',
        };
        $dateDisp = Carbon::parse($date)->format('d/m/Y');
        $userNote = trim((string) ($payload['notes'] ?? ''));
        $tagNote = "[Cuối ngày {$stepLabel} {$dateDisp}]" . ($userNote !== '' ? ' ' . $userNote : '');

        if ($voucherType === 'issue') {
            $reason = trim((string) ($payload['reason'] ?? '')) ?: "Xuất kho cuối ngày ({$stepLabel})";
            $issue = $this->inventoryService->createIssue($warehouse, [
                'date'      => $date,
                'recipient' => trim((string) ($payload['recipient'] ?? '')) ?: 'Xưởng sản xuất Gervin',
                'reason'    => $reason,
                'notes'     => $tagNote,
            ], $cleanItems, $userId);

            return [
                'success'        => true,
                'voucher_type'   => 'issue',
                'voucher_id'     => $issue->id,
                'voucher_code'   => $issue->code,
                'total_quantity' => (float) $issue->total_quantity,
                'redirect_url'   => route('inventory.issues.show', $issue->id),
                'print_url'      => route('inventory.issues.print', $issue->id),
                'message'        => "Đã tạo phiếu xuất kho cuối ngày {$issue->code} ({$issue->total_quantity} tấm) thành công!",
            ];
        }

        $receipt = $this->inventoryService->createReceipt($warehouse, [
            'date'          => $date,
            'supplier_name' => trim((string) ($payload['recipient'] ?? '')) ?: "Nhập cuối ngày ({$stepLabel})",
            'notes'         => $tagNote,
        ], $cleanItems, $userId);

        return [
            'success'        => true,
            'voucher_type'   => 'receipt',
            'voucher_id'     => $receipt->id,
            'voucher_code'   => $receipt->code,
            'total_quantity' => (float) $receipt->total_quantity,
            'redirect_url'   => route('inventory.receipts.show', $receipt->id),
            'print_url'      => route('inventory.receipts.print', $receipt->id),
            'message'        => "Đã tạo phiếu nhập kho cuối ngày {$receipt->code} ({$receipt->total_quantity} tấm) thành công!",
        ];
    }

    /**
     * Khớp bản ghi tấm quét với danh mục Material hoặc WoodBoardPrice/WoodBoard trong kho.
     */
    private function resolveMaterialForPlate(object $plate, Collection $materials, ?int $preferredWarehouseId): array
    {
        $pickMaterial = function (Collection $candidates) use ($preferredWarehouseId): ?Material {
            if ($candidates->isEmpty()) {
                return null;
            }
            if ($preferredWarehouseId) {
                $inWh = $candidates->firstWhere('warehouse_id', $preferredWarehouseId);
                if ($inWh) {
                    return $inWh;
                }
            }
            return $candidates->first();
        };

        $formatMat = function (Material $m): array {
            $cost = (float) ($m->cost_price ?: 0);
            if ($cost <= 0 && $m->boardPrice && (float) $m->boardPrice->price_board > 0) {
                $cost = (float) $m->boardPrice->price_board;
            }
            return [
                'material_id'   => 'mat_' . $m->id,
                'code'          => $m->code,
                'name'          => $m->name,
                'unit'          => $m->unit ?: 'Tấm',
                'cost_price'    => $cost,
                'current_stock' => (float) ($m->current_stock ?: 0),
            ];
        };

        $code = trim((string) ($plate->supply_code ?? ''));
        $name = trim((string) ($plate->supply_name ?? ''));
        $boardId = $plate->wood_board_id ? (int) $plate->wood_board_id : null;

        if ($boardId) {
            $m = $pickMaterial($materials->where('wood_board_id', $boardId)->where('item_type', 'board'));
            if ($m) {
                return $formatMat($m);
            }
            $wb = WoodBoard::find($boardId);
            if ($wb) {
                return [
                    'material_id'   => 'board_' . $wb->id,
                    'code'          => $wb->color_code,
                    'name'          => 'Tấm ' . $wb->color_code,
                    'unit'          => 'Tấm',
                    'cost_price'    => 0.0,
                    'current_stock' => (float) ($wb->current_stock ?: 0),
                ];
            }
        }

        if ($code !== '') {
            $m = $pickMaterial($materials->where('code', $code));
            if ($m) {
                return $formatMat($m);
            }

            $boardPrice = WoodBoardPrice::where('code', $code)->first();
            if ($boardPrice) {
                $m = $pickMaterial($materials->where('wood_board_price_id', $boardPrice->id))
                    ?? $pickMaterial($materials->where('wood_board_id', $boardPrice->wood_board_id)->where('item_type', 'board'));
                if ($m) {
                    return $formatMat($m);
                }
                return [
                    'material_id'   => 'board_' . $boardPrice->id,
                    'code'          => $boardPrice->code,
                    'name'          => $boardPrice->name ?: $boardPrice->code,
                    'unit'          => 'Tấm',
                    'cost_price'    => (float) ($boardPrice->price_board ?: 0),
                    'current_stock' => (float) ($boardPrice->stock ?: 0),
                ];
            }

            $baseCode = preg_replace('/(\.TP|\.PVC|\.2M|\.1M).*$/i', '', $code);
            if ($baseCode && $baseCode !== $code) {
                $m = $pickMaterial($materials->where('code', $baseCode));
                if ($m) {
                    return $formatMat($m);
                }
            }

            $woodBoard = WoodBoard::where('color_code', $code)->first()
                ?: ($baseCode ? WoodBoard::where('color_code', $baseCode)->first() : null);
            if ($woodBoard) {
                $m = $pickMaterial($materials->where('wood_board_id', $woodBoard->id)->where('item_type', 'board'));
                if ($m) {
                    return $formatMat($m);
                }
                return [
                    'material_id'   => 'board_' . $woodBoard->id,
                    'code'          => $woodBoard->color_code,
                    'name'          => 'Tấm ' . $woodBoard->color_code,
                    'unit'          => 'Tấm',
                    'cost_price'    => 0.0,
                    'current_stock' => (float) ($woodBoard->current_stock ?: 0),
                ];
            }
        }

        if ($name !== '') {
            $m = $pickMaterial($materials->filter(fn ($item) => mb_strtolower(trim($item->name)) === mb_strtolower($name)));
            if ($m) {
                return $formatMat($m);
            }
        }

        return [
            'material_id'   => '',
            'code'          => $code,
            'name'          => $name,
            'unit'          => 'Tấm',
            'cost_price'    => 0.0,
            'current_stock' => 0.0,
        ];
    }
}
