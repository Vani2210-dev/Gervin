<?php

namespace App\Services;

use App\Models\AcrylicOrderItemCode;
use App\Models\GlassOrderItemCode;
use App\Models\MinLateOrderItemCode;
use Illuminate\Support\Facades\Auth;

class CNCService
{
    /**
     * Get CNC history logs sorted by time descending.
     */
    public function getHistory()
    {
        $acrylicCodes = AcrylicOrderItemCode::whereNotNull('status')
            ->with('acrylicOrderItem.orderSupply.order')
            ->get();
        $glassCodes = GlassOrderItemCode::whereNotNull('status')
            ->with('glassOrderItem.orderSupply.order')
            ->get();
        $minLateCodes = MinLateOrderItemCode::whereNotNull('status')
            ->with('minLateOrderItem.orderSupply.order')
            ->get();

        $history = collect();

        foreach ($acrylicCodes as $code) {
            $item = $code->acrylicOrderItem;
            if (!$item) continue;
            $order = $item->orderSupply?->order;
            $statusLogs = $code->status ?? [];
            
            foreach ($statusLogs as $log) {
                if (isset($log['action']) && in_array($log['action'], ['hoàn thành cnc', 'quay lại cnc'])) {
                    $history->push((object)[
                        'product_code' => $code->product_id,
                        'product_name' => $item->product_name ?? '—',
                        'customer_name' => $order?->customer_name ?: '—',
                        'order_code' => $order?->order_code ?: null,
                        'type' => 'acrylic',
                        'action' => $log['action'],
                        'operator' => $log['operator'] ?? 'Hệ thống',
                        'time' => $log['time'] ?? $code->updated_at->toDateTimeString(),
                        'notes' => $log['notes'] ?? $item->notes ?? '',
                        'item_id' => $item->id
                    ]);
                }
            }
        }

        foreach ($glassCodes as $code) {
            $item = $code->glassOrderItem;
            if (!$item) continue;
            $order = $item->orderSupply?->order;
            $statusLogs = $code->status ?? [];
            
            foreach ($statusLogs as $log) {
                if (isset($log['action']) && in_array($log['action'], ['hoàn thành cnc', 'quay lại cnc'])) {
                    $history->push((object)[
                        'product_code' => $code->product_id,
                        'product_name' => $item->product_name ?? '—',
                        'customer_name' => $order?->customer_name ?: '—',
                        'order_code' => $order?->order_code ?: null,
                        'type' => 'glass',
                        'action' => $log['action'],
                        'operator' => $log['operator'] ?? 'Hệ thống',
                        'time' => $log['time'] ?? $code->updated_at->toDateTimeString(),
                        'notes' => $log['notes'] ?? $item->notes ?? '',
                        'item_id' => $item->id
                    ]);
                }
            }
        }

        foreach ($minLateCodes as $code) {
            $item = $code->minLateOrderItem;
            if (!$item) continue;
            $order = $item->orderSupply?->order;
            $statusLogs = $code->status ?? [];
            
            foreach ($statusLogs as $log) {
                if (isset($log['action']) && in_array($log['action'], ['hoàn thành cnc', 'quay lại cnc'])) {
                    $history->push((object)[
                        'product_code' => $code->product_id,
                        'product_name' => $item->product_name ?? $item->name ?? '—',
                        'customer_name' => $order?->customer_name ?: '—',
                        'order_code' => $order?->order_code ?: null,
                        'type' => 'min_late',
                        'action' => $log['action'],
                        'operator' => $log['operator'] ?? 'Hệ thống',
                        'time' => $log['time'] ?? $code->updated_at->toDateTimeString(),
                        'notes' => $log['notes'] ?? $item->notes ?? '',
                        'item_id' => $item->id
                    ]);
                }
            }
        }

        return $history->sortByDesc('time')->values();
    }

    /**
     * Get product status by product code, check if 'lỗi cắt cnc' stage exists.
     */
    public function getProductStatus(string $codeStr): array
    {
        $codeStr = trim($codeStr);
        if (str_contains($codeStr, '_')) {
            $codeStr = explode('_', $codeStr)[0];
        }

        // Search in Acrylic
        $codeRecord = AcrylicOrderItemCode::where('product_id', $codeStr)->first();
        $item = null;
        $type = 'acrylic';

        if ($codeRecord) {
            $item = $codeRecord->acrylicOrderItem;
        } else {
            $codeRecord = GlassOrderItemCode::where('product_id', $codeStr)->first();
            $type = 'glass';
            if ($codeRecord) {
                $item = $codeRecord->glassOrderItem;
            }
        }

        if (!$codeRecord) {
            $codeRecord = MinLateOrderItemCode::where('product_id', $codeStr)->first();
            $type = 'min_late';
            if ($codeRecord) {
                $item = $codeRecord->minLateOrderItem;
            }
        }

        if (!$codeRecord || !$item) {
            return [
                'success' => false,
                'status_code' => 404,
                'message' => 'Không tìm thấy sản phẩm với mã: ' . $codeStr,
            ];
        }

        $statusLogs = $codeRecord->status ?? [];

        $hasLoiCatCnc = collect($statusLogs)->contains(function ($log) {
            return isset($log['action']) && mb_strtolower($log['action']) === 'lỗi cắt cnc';
        });

        return [
            'success' => true,
            'status_code' => 200,
            'has_loi_cat_cnc' => $hasLoiCatCnc,
            'status' => $statusLogs,
        ];
    }

    /**
     * Process completing or rolling back CNC for a product code.
     */
    public function completeOrRollback(array $data): array
    {
        $codeStr = trim($data['product_code']);
        if (str_contains($codeStr, '_')) {
            $codeStr = explode('_', $codeStr)[0];
        }
        $notes = $data['notes'] ?? null;
        $actionType = $data['action_type'] ?? 'complete';

        // Search in Acrylic
        $codeRecord = AcrylicOrderItemCode::where('product_id', $codeStr)->first();
        $type = 'acrylic';
        $nameField = 'product_name';
        $item = null;

        if ($codeRecord) {
            $item = $codeRecord->acrylicOrderItem;
        } else {
            // Search in Glass
            $codeRecord = GlassOrderItemCode::where('product_id', $codeStr)->first();
            $type = 'glass';
            $nameField = 'product_name';
            if ($codeRecord) {
                $item = $codeRecord->glassOrderItem;
            }
        }

        if (!$codeRecord) {
            // Search in Min Late
            $codeRecord = MinLateOrderItemCode::where('product_id', $codeStr)->first();
            $type = 'min_late';
            $nameField = 'name';
            if ($codeRecord) {
                $item = $codeRecord->minLateOrderItem;
            }
        }

        if (!$codeRecord || !$item) {
            return [
                'success' => false,
                'status_code' => 404,
                'message' => 'Không tìm thấy sản phẩm với mã định danh: ' . $codeStr
            ];
        }

        $currentStatus = $codeRecord->status ?? [];
        $logTime = now()->toDateTimeString();
        $operatorName = Auth::user()->name ?? 'Hệ thống';

        // Find the latest CNC stage log
        $latestCncLog = null;
        for ($i = count($currentStatus) - 1; $i >= 0; $i--) {
            $log = $currentStatus[$i];
            if (isset($log['action']) && in_array($log['action'], ['hoàn thành cnc', 'quay lại cnc'])) {
                $latestCncLog = $log;
                break;
            }
        }

        // Find the index of the latest 'hoàn thành cnc' log
        $lastCompletedCncIndex = -1;
        for ($i = count($currentStatus) - 1; $i >= 0; $i--) {
            $log = $currentStatus[$i];
            if (isset($log['action']) && $log['action'] === 'hoàn thành cnc') {
                $lastCompletedCncIndex = $i;
                break;
            }
        }

        if ($actionType === 'rollback') {
            if (!$latestCncLog || $latestCncLog['action'] !== 'hoàn thành cnc' || $lastCompletedCncIndex === -1) {
                return [
                    'success' => false,
                    'status_code' => 400,
                    'message' => 'Sản phẩm này chưa ghi nhận hoàn thành CNC nên không thể quay lại.'
                ];
            }

            $currentStatus = array_slice($currentStatus, 0, $lastCompletedCncIndex);

            $newLog = [
                'action' => 'quay lại cnc',
                'operator' => $operatorName,
                'operator_id' => Auth::id(),
                'time' => $logTime,
                'notes' => $notes,
            ];

            $currentStatus[] = $newLog;
            $codeRecord->status = $currentStatus;
            $codeRecord->save();

            $message = 'Đã hoàn tác (quay lại) công đoạn cắt CNC cho sản phẩm này.';
        } else {
            if ($latestCncLog && $latestCncLog['action'] === 'hoàn thành cnc') {
                return [
                    'success' => false,
                    'status_code' => 400,
                    'message' => 'Sản phẩm này đã được ghi nhận hoàn thành CNC trước đó.'
                ];
            }

            // Xóa tất cả các action của công đoạn CNC trước đó (hoàn thành, quay lại, lỗi...)
            $currentStatus = array_values(array_filter($currentStatus, function ($log) {
                $action = mb_strtolower($log['action'] ?? '');
                return !str_contains($action, 'cnc');
            }));

            $newLog = [
                'action' => 'hoàn thành cnc',
                'operator' => $operatorName,
                'operator_id' => Auth::id(),
                'time' => $logTime,
                'notes' => $notes,
            ];

            $currentStatus[] = $newLog;
            $codeRecord->status = $currentStatus;
            $codeRecord->save();

            $item->notes = $notes;
            $item->save();
            \App\Models\Order::markInProductionFromItem($item);

            $message = 'Xác nhận hoàn thành công đoạn cắt CNC thành công.';
        }

        $productName = $item->$nameField ?? '—';
        $item->loadMissing('orderSupply.order');
        $order = $item->orderSupply?->order;

        return [
            'success' => true,
            'status_code' => 200,
            'action_type' => $actionType,
            'message' => $message,
            'data' => [
                'product_code' => $codeRecord->product_id,
                'product_name' => $productName,
                'customer_name' => $order?->customer_name ?: '—',
                'order_code' => $order?->order_code ?: null,
                'type' => $type,
                'action' => $actionType === 'rollback' ? 'quay lại cnc' : 'hoàn thành cnc',
                'operator' => $operatorName,
                'time' => $logTime,
                'notes' => $notes ?? ($actionType === 'complete' ? 'Hoàn thành CNC' : 'Quay lại CNC'),
            ]
        ];
    }
}
