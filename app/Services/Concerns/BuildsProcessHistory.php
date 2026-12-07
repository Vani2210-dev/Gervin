<?php

namespace App\Services\Concerns;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

trait BuildsProcessHistory
{
    /**
     * Truy vấn lịch sử công đoạn từ 3 bảng mã tấm bằng Query Builder (nhẹ RAM, tránh hydrate model nặng).
     *
     * @param callable $actionMatcher fn(string $action): bool
     */
    protected function collectOrderPlateHistory(callable $actionMatcher, bool $includeLength = false): Collection
    {
        $sources = [
            [
                'code_table' => 'acrylic_order_item_codes',
                'item_table' => 'acrylic_order_items',
                'fk'         => 'acrylic_order_item_id',
                'name_col'   => 'i.product_name',
                'type'       => 'acrylic',
            ],
            [
                'code_table' => 'glass_order_item_codes',
                'item_table' => 'glass_order_items',
                'fk'         => 'glass_order_item_id',
                'name_col'   => 'i.product_name',
                'type'       => 'glass',
            ],
            [
                'code_table' => 'min_late_order_item_codes',
                'item_table' => 'min_late_order_items',
                'fk'         => 'min_late_order_item_id',
                'name_col'   => 'i.name',
                'type'       => 'min_late',
            ],
        ];

        $history = collect();
        $fallbackTime = now()->toDateTimeString();

        foreach ($sources as $src) {
            DB::table($src['code_table'] . ' as c')
                ->join($src['item_table'] . ' as i', 'c.' . $src['fk'], '=', 'i.id')
                ->leftJoin('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                ->leftJoin('orders as o', 's.order_id', '=', 'o.id')
                ->whereNotNull('c.status')
                ->where('c.status', '!=', '[]')
                ->select([
                    'c.id as code_pk',
                    'c.product_id',
                    'c.status',
                    'c.updated_at',
                    'i.id as item_id',
                    DB::raw($src['name_col'] . ' as product_name'),
                    'i.notes as item_notes',
                    'o.order_code',
                    'o.customer_name',
                ])
                ->orderBy('c.id')
                ->chunkById(1000, function ($rows) use ($history, $src, $actionMatcher, $includeLength, $fallbackTime) {
                    foreach ($rows as $row) {
                        $statusLogs = json_decode((string) $row->status, true);
                        if (! is_array($statusLogs)) {
                            continue;
                        }

                        foreach ($statusLogs as $log) {
                            if (! is_array($log)) {
                                continue;
                            }

                            $action = (string) ($log['action'] ?? '');
                            if ($action === '' || ! $actionMatcher($action)) {
                                continue;
                            }

                            $entry = [
                                'product_code'  => $row->product_id,
                                'product_name'  => $row->product_name ?: '—',
                                'customer_name' => $row->customer_name ?: '—',
                                'order_code'    => $row->order_code ?: null,
                                'type'          => $src['type'],
                                'action'        => $action,
                                'operator'      => $log['operator'] ?? $log['user'] ?? 'Hệ thống',
                                'time'          => $log['time'] ?? ($row->updated_at ?: $fallbackTime),
                                'notes'         => $log['notes'] ?? $row->item_notes ?? '',
                                'item_id'       => $row->item_id,
                            ];

                            if ($includeLength) {
                                $entry['edge_banding_length'] = $log['edge_banding_length'] ?? 0;
                            }

                            $history->push((object) $entry);
                        }
                    }
                }, 'c.id', 'code_pk');
        }

        return $history;
    }
}
