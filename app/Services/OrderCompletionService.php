<?php

namespace App\Services;

use App\Models\AcrylicOrderItemCode;
use App\Models\GlassOrderItemCode;
use App\Models\MinLateOrderItemCode;
use App\Models\Order;
use App\Models\PackingPackage;
use App\Models\PackingPackageItem;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class OrderCompletionService
{
    /**
     * Xây dựng query các đơn chưa hoàn thành tính từ ngày cutoff trở xuống (loại trừ Nháp & Đã hủy).
     */
    public function buildCutoffQuery(string $cutoffDate, $user = null): Builder
    {
        $endBoundary = Carbon::parse($cutoffDate)->endOfDay()->toDateTimeString();

        $query = Order::query()
            ->whereNotIn('status', ['draft', 'cancelled', 'completed'])
            ->whereRaw('COALESCE(order_date, created_at) <= ?', [$endBoundary]);

        if ($user && ! $user->canViewAllMarketGroups()) {
            $query->whereHas('customer', function ($q) use ($user) {
                $q->where(function ($sub) use ($user) {
                    $sub->whereInMarketGroups($user->getAccessibleMarketGroupIds())
                        ->orWhereHas('users', fn ($u) => $u->where('users.id', $user->id));
                });
            });
        }

        return $query;
    }

    /**
     * Đếm số lượng đơn sẽ được hoàn thành từ ngày cutoff trở xuống.
     */
    public function countUntilDate(string $cutoffDate, $user = null): int
    {
        return (int) $this->buildCutoffQuery($cutoffDate, $user)->count();
    }

    /**
     * Hoàn thành trọn vẹn hàng loạt các đơn từ ngày cutoff trở xuống.
     */
    public function bulkCompleteUntilDate(string $cutoffDate, $user = null): array
    {
        @set_time_limit(0);

        $actorId = $user?->id ?? Auth::id();
        $actorName = $user?->name ?? Auth::user()?->name ?? 'Hệ thống';
        $completedAt = now();

        $stats = [
            'orders_completed'   => 0,
            'created_codes'      => 0,
            'updated_codes'      => 0,
            'created_packages'   => 0,
            'completed_packages' => 0,
        ];

        $this->buildCutoffQuery($cutoffDate, $user)
            ->orderBy('id')
            ->chunkById(50, function ($orders) use ($actorId, $actorName, $completedAt, &$stats) {
                foreach ($orders as $order) {
                    $res = $this->forceCompleteOrder($order, $actorId, $actorName, $completedAt);
                    if (empty($res['skipped'])) {
                        $stats['orders_completed']++;
                        $stats['created_codes'] += $res['created_codes'];
                        $stats['updated_codes'] += $res['updated_codes'];
                        $stats['created_packages'] += $res['created_packages'];
                        $stats['completed_packages'] += $res['completed_packages'];
                    }
                }
            });

        return $stats;
    }

    /**
     * Hoàn thành trọn vẹn 1 đơn hàng:
     * 1. Tự duyệt Kế toán + Kỹ thuật (nếu chưa duyệt)
     * 2. Đảm bảo có đủ mã tấm cho các dòng sản xuất (trừ dòng công / phụ kiện)
     * 3. Điền đủ 5 công đoạn (Ép, CNC, Dán cạnh, Làm đẹp, KCS/QC) nếu còn thiếu
     * 4. Tự đóng gói 100% tấm vào kiện (tận dụng kiện nháp sẵn có hoặc tạo kiện mới) và hoàn tất kiện
     * 5. Tự xác nhận Xuất xưởng & Giao hàng (dispatched_at, delivered_at)
     * 6. Chuyển trạng thái đơn sang completed (không làm thay đổi công nợ khách hàng)
     */
    public function forceCompleteOrder(
        Order $order,
        ?int $actorId = null,
        ?string $actorName = null,
        ?Carbon $completedAt = null
    ): array {
        if (in_array($order->status, ['draft', 'cancelled'], true)) {
            return [
                'skipped'            => true,
                'created_codes'      => 0,
                'updated_codes'      => 0,
                'created_packages'   => 0,
                'completed_packages' => 0,
            ];
        }

        $actorId = $actorId ?? Auth::id();
        $actorName = $actorName ?? Auth::user()?->name ?? 'Hệ thống';
        $completedAt = $completedAt ?? now();
        $timeStr = $completedAt->format('Y-m-d H:i:s');

        return DB::transaction(function () use ($order, $actorId, $actorName, $completedAt, $timeStr) {
            $createdCodes = 0;
            $updatedCodes = 0;
            $createdPackages = 0;
            $completedPackages = 0;

            // 1. Duyệt đơn nếu còn thiếu bước Kế toán / Kỹ thuật
            $orderChanged = false;
            if (! $order->accountant_approved_by && $actorId) {
                $order->accountant_approved_by = $actorId;
                $order->accountant_approved_at = $order->accountant_approved_at ?? $completedAt;
                $orderChanged = true;
            }
            if (! $order->technical_approved_by && $actorId) {
                $order->technical_approved_by = $actorId;
                $order->technical_approved_at = $order->technical_approved_at ?? $completedAt;
                $orderChanged = true;
            }
            if (! empty($order->edit_reason) || ! empty($order->rejected_by)) {
                $order->edit_reason = null;
                $order->rejected_by = null;
                $order->rejected_at = null;
                $order->rejected_step = null;
                $orderChanged = true;
            }

            // 2. Nạp danh sách vật tư, hạng mục và mã tấm (tự sinh mã nếu đơn cũ chưa có mã)
            $order->load([
                'supplies.items.codes',
                'supplies.minLateItems.codes',
                'supplies.glassItems.codes',
            ]);

            $plateEntries = []; // [['class' => string, 'model' => Model, 'product_id' => string]]
            $pieceIndexByPrefix = [];

            foreach ($order->supplies as $supply) {
                $sType = $supply->resolveSupplyType($order->type);
                $supplyCodePart = trim((string) ($supply->order_supply_code ?? ''));
                $orderCodePrefix = ! empty($order->order_code) ? $order->order_code : ('NHAP.' . $order->id);
                $prefix = $orderCodePrefix . ($supplyCodePart !== '' ? '.' . $supplyCodePart : '');

                if ($sType === 'min_late') {
                    $codeClass = MinLateOrderItemCode::class;
                    $items = $supply->minLateItems;
                } elseif ($sType === 'glass') {
                    if ($supply->supply_name === 'Phụ kiện') {
                        continue;
                    }
                    $codeClass = GlassOrderItemCode::class;
                    $items = $supply->glassItems;
                } else {
                    $codeClass = AcrylicOrderItemCode::class;
                    $items = $supply->items;
                }

                // Khởi tạo bộ đếm index theo prefix dựa trên mã đã có
                foreach ($items as $it) {
                    foreach ($it->codes as $cd) {
                        if (! empty($cd->product_id) && preg_match('/\.(\d+)$/', (string) $cd->product_id, $m)) {
                            $idxVal = (int) $m[1];
                            if (($pieceIndexByPrefix[$prefix] ?? 0) < $idxVal) {
                                $pieceIndexByPrefix[$prefix] = $idxVal;
                            }
                        }
                    }
                }

                foreach ($items as $it) {
                    if ($this->isLaborItem($it)) {
                        continue;
                    }

                    if ($it->codes->isEmpty()) {
                        $qty = $sType === 'glass'
                            ? (int) round((float) ($it->wing_quantity ?? 0))
                            : (int) round((float) ($it->quantity ?? 0));
                        if ($qty > 0) {
                            $startIndex = ($pieceIndexByPrefix[$prefix] ?? 0) + 1;
                            for ($i = 0; $i < $qty; $i++) {
                                $candidateProductId = $prefix . '.' . ($startIndex + $i);
                                $newCode = $it->codes()->create([
                                    'product_id' => $candidateProductId,
                                    'status'     => [],
                                ]);
                                $it->codes->push($newCode);
                                $createdCodes++;
                            }
                            $pieceIndexByPrefix[$prefix] = $startIndex + $qty - 1;
                        }
                    }

                    foreach ($it->codes as $codeModel) {
                        if (empty($codeModel->product_id)) {
                            continue;
                        }
                        $plateEntries[] = [
                            'class'      => $codeClass,
                            'model'      => $codeModel,
                            'product_id' => (string) $codeModel->product_id,
                        ];
                    }
                }
            }

            // 3. Điền đủ 5 công đoạn sản xuất còn thiếu cho từng mã tấm
            foreach ($plateEntries as $entry) {
                $codeModel = $entry['model'];
                $logs = is_array($codeModel->status)
                    ? $codeModel->status
                    : (is_string($codeModel->status) ? (json_decode($codeModel->status, true) ?? []) : []);

                $stageDone = $this->detectCompletedStages($logs);
                $changed = false;

                $requiredStages = [
                    'pressing'  => 'ép đơn',
                    'cnc'       => 'hoàn thành cnc',
                    'edge'      => 'hoàn thành dán cạnh',
                    'finishing' => 'hoàn thành làm đẹp',
                    'qc'        => 'Hoàn thành QC',
                ];

                foreach ($requiredStages as $stageKey => $actionLabel) {
                    if (! $stageDone[$stageKey]) {
                        $logs[] = [
                            'action'      => $actionLabel,
                            'operator'    => $actorName,
                            'operator_id' => $actorId,
                            'time'        => $timeStr,
                            'notes'       => 'Hoàn thành trọn vẹn đơn',
                        ];
                        $changed = true;
                    }
                }

                if ($changed) {
                    $codeModel->status = $logs;
                    $codeModel->save();
                    $updatedCodes++;
                }
            }

            // 4. Đóng gói 100% tấm + xác nhận Xuất xưởng & Giao hàng
            if (! empty($plateEntries)) {
                $existingItemsByKey = [];
                $relatedPackageIds = [];

                foreach (collect($plateEntries)->groupBy('class') as $codeClass => $group) {
                    foreach ($group->pluck('product_id')->unique()->chunk(300) as $idChunk) {
                        $foundItems = PackingPackageItem::where('item_code_type', $codeClass)
                            ->whereIn('item_code_id', $idChunk->all())
                            ->get();

                        foreach ($foundItems as $pi) {
                            $key = $pi->item_code_type . '|' . (string) $pi->item_code_id;
                            $existingItemsByKey[$key] = $pi;
                            $relatedPackageIds[(int) $pi->packing_package_id] = true;
                        }
                    }
                }

                $targetDraftPackage = null;
                if (! empty($relatedPackageIds)) {
                    $targetDraftPackage = PackingPackage::whereIn('id', array_keys($relatedPackageIds))
                        ->where('status', 'draft')
                        ->orderByDesc('id')
                        ->first();
                }

                $unassignedEntries = [];
                foreach ($plateEntries as $entry) {
                    $key = $entry['class'] . '|' . $entry['product_id'];
                    if (isset($existingItemsByKey[$key])) {
                        $pi = $existingItemsByKey[$key];
                        if (! $pi->is_packaged) {
                            $pi->update(['is_packaged' => true]);
                        }
                    } else {
                        $unassignedEntries[] = $entry;
                    }
                }

                if (! empty($unassignedEntries)) {
                    if (! $targetDraftPackage) {
                        $targetDraftPackage = PackingPackage::create([
                            'name'           => $this->generateNextPackageName(),
                            'status'         => 'completed',
                            'packed_by'      => $actorId,
                            'dispatched_at'  => $completedAt,
                            'dispatched_note'=> 'Hoàn thành trọn vẹn đơn hàng',
                            'delivered_at'   => $completedAt,
                            'delivered_note' => 'Hoàn thành trọn vẹn đơn hàng',
                        ]);
                        $createdPackages++;
                    }
                    $relatedPackageIds[(int) $targetDraftPackage->id] = true;

                    foreach ($unassignedEntries as $entry) {
                        PackingPackageItem::updateOrCreate([
                            'packing_package_id' => $targetDraftPackage->id,
                            'item_code_type'     => $entry['class'],
                            'item_code_id'       => $entry['product_id'],
                        ], [
                            'is_packaged' => true,
                        ]);
                    }
                }

                // Hoàn tất toàn bộ kiện + xác nhận xuất xưởng & giao hàng nếu còn thiếu
                if (! empty($relatedPackageIds)) {
                    $packages = PackingPackage::whereIn('id', array_keys($relatedPackageIds))->get();
                    foreach ($packages as $pkg) {
                        $pkgUpdates = [];
                        if ($pkg->status !== 'completed') {
                            $pkgUpdates['status'] = 'completed';
                        }
                        if (! $pkg->packed_by && $actorId) {
                            $pkgUpdates['packed_by'] = $actorId;
                        }
                        if (! $pkg->dispatched_at) {
                            $pkgUpdates['dispatched_at'] = $completedAt;
                            $pkgUpdates['dispatched_note'] = $pkg->dispatched_note ?: 'Hoàn thành trọn vẹn đơn hàng';
                        }
                        if (! $pkg->delivered_at) {
                            $pkgUpdates['delivered_at'] = $completedAt;
                            $pkgUpdates['delivered_note'] = $pkg->delivered_note ?: 'Hoàn thành trọn vẹn đơn hàng';
                        }
                        if (! empty($pkgUpdates)) {
                            $pkg->update($pkgUpdates);
                            $completedPackages++;
                        }
                    }
                }
            }

            // 5. Chốt trạng thái đơn hàng -> completed
            if ($order->status !== 'completed' || $orderChanged) {
                $order->status = 'completed';
                $order->save();
            }

            return [
                'skipped'            => false,
                'created_codes'      => $createdCodes,
                'updated_codes'      => $updatedCodes,
                'created_packages'   => $createdPackages,
                'completed_packages' => $completedPackages,
            ];
        });
    }

    private function isLaborItem(object $item): bool
    {
        $name = mb_strtolower(trim((string) ($item->product_name ?? $item->name ?? '')));
        $notes = mb_strtolower(trim((string) ($item->notes ?? '')));

        return $name === 'công giả dày'
            || str_starts_with($name, 'công ')
            || $name === 'công'
            || $notes === 'công giả dày';
    }

    private function detectCompletedStages(array $logs): array
    {
        $done = [
            'pressing'  => false,
            'cnc'       => false,
            'edge'      => false,
            'finishing' => false,
            'qc'        => false,
        ];

        foreach ($logs as $log) {
            if (! is_array($log)) {
                continue;
            }
            $act = mb_strtolower(trim((string) ($log['action'] ?? '')));
            if ($act === '') {
                continue;
            }

            // 1. Ép
            if (str_contains($act, 'quay lại ép') || (str_contains($act, 'ép') && str_contains($act, 'lỗi'))) {
                $done['pressing'] = false;
            } elseif (str_contains($act, 'ép')) {
                $done['pressing'] = true;
            }

            // 2. CNC
            if (str_contains($act, 'quay lại cnc') || (str_contains($act, 'cnc') && str_contains($act, 'lỗi'))) {
                $done['cnc'] = false;
            } elseif (str_contains($act, 'hoàn thành cnc') || str_contains($act, 'hoàn thành cắt')) {
                $done['cnc'] = true;
            }

            // 3. Dán cạnh
            if (str_contains($act, 'quay lại dán') || (str_contains($act, 'dán') && str_contains($act, 'lỗi'))) {
                $done['edge'] = false;
            } elseif (str_contains($act, 'hoàn thành dán')) {
                $done['edge'] = true;
            }

            // 4. Làm đẹp
            if (str_contains($act, 'quay lại làm đẹp') || (str_contains($act, 'làm đẹp') && str_contains($act, 'lỗi'))) {
                $done['finishing'] = false;
            } elseif (
                $act === 'hoàn thành làm đẹp'
                || str_contains($act, 'hoàn thành làm đẹp')
                || str_contains($act, 'đã xong làm đẹp')
                || str_contains($act, 'xác nhận làm đẹp')
            ) {
                $done['finishing'] = true;
            }

            // 5. QC
            if (str_contains($act, 'quay lại qc') || str_contains($act, 'lỗi')) {
                $done['qc'] = false;
            } elseif (str_contains($act, 'hoàn thành qc') || ($log['is_passed'] ?? false) === true) {
                $done['qc'] = true;
            }
        }

        return $done;
    }

    private function generateNextPackageName(): string
    {
        $datePrefix = date('ymd');

        $existingCodes = PackingPackage::where('name', 'like', $datePrefix . '%')
            ->pluck('name')
            ->toArray();

        $maxSeq = 0;
        foreach ($existingCodes as $c) {
            if (preg_match('/^' . $datePrefix . '(\d{3,})$/', (string) $c, $m)) {
                $seq = (int) $m[1];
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
}
