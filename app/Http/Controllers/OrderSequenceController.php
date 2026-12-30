<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\PackingPackageItem;
use App\Traits\HasDateFilter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class OrderSequenceController extends Controller
{
    use HasDateFilter;

    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('permission:view sequence', ['only' => ['index', 'export', 'orderProgress']]);
        $this->middleware(function ($request, $next) {
            $user = auth()->user();
            if (! $user || (
                ! $user->can('view sequence')
                && ! $user->can('edit order')
                && ! $user->can('approve order')
                && ! $user->canApproveTechnicalOrder()
                && ! $user->canApproveAccountantOrder()
                && ! $user->hasRole('Admin')
            )) {
                abort(403, 'Bạn không có quyền chỉnh sửa ưu tiên đơn hàng.');
            }
            return $next($request);
        })->only(['prioritize']);
    }

    /**
     * Lấy dữ liệu tiến độ sản xuất trực tiếp từ Đơn hàng (Order), gom nhóm theo ngày chốt đơn.
     * Truy vấn trực tiếp qua DB chunk để không bị tràn bộ nhớ / timeout khi dữ liệu lớn.
     */
    private function getSequenceData(?string $date = null, ?string $search = null, ?string $completionStatus = null, ?string $startDate = null, ?string $endDate = null)
    {
        $user = auth()->user();
        $canViewAll = !$user || $user->canViewAllMarketGroups();
        $userMarketGroupIds = $canViewAll ? [] : $user->marketGroups()->pluck('market_groups.id')->map(fn($id) => (int) $id)->all();

        $withRelations = [
            'customer:id,customer_code,name,market_group_id',
            'customer.marketGroups:id',
            'supplies:id,order_id,supply_type,order_supply_code,supply_name,inventory_action',
        ];
        if (!$canViewAll) {
            $withRelations[] = 'customer.users:id';
        }

        $hasPriorityColumn = Schema::hasColumn('orders', 'production_priority');

        // Lấy các đơn hàng hợp lệ (chỉ lấy đơn acrylic, loại trừ đơn nháp, đơn hủy và đơn nhập kho)
        $selectColumns = ['id', 'order_code', 'type', 'order_date', 'delivery_days', 'deadline', 'customer_id', 'customer_name', 'status', 'created_at', 'updated_at'];
        if ($hasPriorityColumn) {
            $selectColumns[] = 'production_priority';
        }

        $query = Order::with($withRelations)
            ->select($selectColumns)
            ->where('type', 'acrylic')
            ->whereNotIn('status', ['draft', 'cancelled'])
            ->whereNotNhapKho()
            ->whereHas('supplies');

        if (!$canViewAll) {
            $query->whereHas('customer', function ($uq) use ($user, $userMarketGroupIds) {
                $uq->where(function ($sub) use ($user, $userMarketGroupIds) {
                    $sub->whereInMarketGroups($userMarketGroupIds)
                        ->orWhereHas('users', fn($u) => $u->where('users.id', $user->id));
                });
            });
        }

        // Lọc theo từ khóa tìm kiếm ngay trên SQL để giảm mạnh lượng bản ghi nạp vào bộ nhớ
        if (!empty($search) && trim($search) !== '') {
            $kw = trim($search);
            $query->where(function ($q) use ($kw) {
                $q->where('customer_name', 'like', "%{$kw}%")
                    ->orWhere('order_code', 'like', "%{$kw}%")
                    ->orWhereHas('customer', function ($cq) use ($kw) {
                        $cq->where('name', 'like', "%{$kw}%");
                    })
                    ->orWhereHas('supplies', function ($sq) use ($kw) {
                        $sq->where('order_supply_code', 'like', "%{$kw}%")
                           ->orWhere('supply_name', 'like', "%{$kw}%");
                    });
            });
        }

        $isSingleDayMode = false;
        $targetDate = null;
        if (!empty($date)) {
            $isSingleDayMode = true;
            $targetDate = $date;
        } elseif (!empty($startDate) && !empty($endDate) && $startDate === $endDate) {
            $isSingleDayMode = true;
            $targetDate = $startDate;
        }

        // Lọc ngày theo ngày chốt đơn (order_date) hoặc created_at nếu order_date rỗng
        if ($isSingleDayMode && $targetDate) {
            // Chế độ theo ngày: lấy đơn trong ngày đang xem + toàn bộ đơn các ngày trước chưa hoàn thành (đơn đã xong các ngày trước thì bỏ qua)
            $query->where(function ($dq) use ($targetDate) {
                $dq->whereBetween('order_date', [$targetDate . ' 00:00:00', $targetDate . ' 23:59:59'])
                   ->orWhere(function ($sub) use ($targetDate) {
                       $sub->whereNull('order_date')
                           ->whereBetween('created_at', [$targetDate . ' 00:00:00', $targetDate . ' 23:59:59']);
                   })
                   ->orWhere(function ($prev) use ($targetDate) {
                       $prev->whereNotIn('status', ['draft', 'cancelled', 'completed'])
                            ->where(function ($pd) use ($targetDate) {
                                $pd->where('order_date', '<', $targetDate . ' 00:00:00')
                                   ->orWhere(function ($sub2) use ($targetDate) {
                                       $sub2->whereNull('order_date')
                                            ->where('created_at', '<', $targetDate . ' 00:00:00');
                                   });
                            });
                   });
            });
        } elseif (!empty($startDate) && !empty($endDate)) {
            $query->where(function ($q) use ($startDate, $endDate) {
                $q->whereBetween('order_date', [$startDate . ' 00:00:00', $endDate . ' 23:59:59'])
                  ->orWhere(function ($sub) use ($startDate, $endDate) {
                      $sub->whereNull('order_date')
                          ->whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
                  });
            });
        } elseif (!empty($startDate)) {
            $query->where(function ($q) use ($startDate) {
                $q->where('order_date', '>=', $startDate . ' 00:00:00')
                  ->orWhere(function ($sub) use ($startDate) {
                      $sub->whereNull('order_date')
                          ->where('created_at', '>=', $startDate . ' 00:00:00');
                  });
            });
        } elseif (!empty($endDate)) {
            $query->where(function ($q) use ($endDate) {
                $q->where('order_date', '<=', $endDate . ' 23:59:59')
                  ->orWhere(function ($sub) use ($endDate) {
                      $sub->whereNull('order_date')
                          ->where('created_at', '<=', $endDate . ' 23:59:59');
                  });
            });
        }

        $orders = $query->orderByRaw('COALESCE(order_date, created_at) DESC')->get();

        if ($orders->isEmpty()) {
            return collect();
        }

        // Phân loại danh sách supply ID theo loại thực tế để truy vấn batch gọn nhẹ
        $supplyIdsByType = ['acrylic' => [], 'min_late' => [], 'glass' => []];
        foreach ($orders as $order) {
            foreach ($order->supplies as $supply) {
                $sType = strtolower(trim((string) ($supply->supply_type ?? '')));
                if (!in_array($sType, ['acrylic', 'min_late', 'glass'], true)) {
                    $oTypeLower = strtolower((string) ($order->type ?? 'acrylic'));
                    if ($oTypeLower === 'glass') {
                        $sType = 'glass';
                    } elseif (in_array($oTypeLower, ['min_late', 'min_late_bm', 'flywood', 'plywood', 'lic'], true)) {
                        $sType = 'min_late';
                    } else {
                        $sType = 'acrylic';
                    }
                }
                $supplyIdsByType[$sType][] = (int) $supply->id;
            }
        }

        // Đọc tổng số lượng, CNC và map item_id -> order_supply_id bằng DB::table theo lô
        $supplyStats = []; // [type => [supply_id => ['total' => int, 'cnc' => int]]]
        $itemIdsByType = ['acrylic' => [], 'min_late' => [], 'glass' => []];
        $itemToSupply = ['acrylic' => [], 'min_late' => [], 'glass' => []];

        $isLaborRow = static function (?string $name, ?string $notes = null): bool {
            $n = mb_strtolower(trim((string) $name));
            $nt = mb_strtolower(trim((string) $notes));
            return $n === 'công giả dày'
                || str_starts_with($n, 'công ')
                || $n === 'công'
                || $nt === 'công giả dày';
        };

        foreach (array_chunk(array_unique($supplyIdsByType['acrylic']), 1000) as $chunk) {
            $rows = DB::table('acrylic_order_items')
                ->whereIn('order_supply_id', $chunk)
                ->get(['id', 'order_supply_id', 'product_name', 'notes', 'quantity', 'vertical_grain_cnc']);
            foreach ($rows as $r) {
                if ($isLaborRow($r->product_name ?? null, $r->notes ?? null)) {
                    continue;
                }
                $sid = (int) $r->order_supply_id;
                $qty = (int) ($r->quantity ?? 0);
                if (!isset($supplyStats['acrylic'][$sid])) {
                    $supplyStats['acrylic'][$sid] = ['total' => 0, 'cnc' => 0];
                }
                $supplyStats['acrylic'][$sid]['total'] += $qty;
                if (!empty($r->vertical_grain_cnc)) {
                    $supplyStats['acrylic'][$sid]['cnc'] += $qty;
                }
                $iid = (int) $r->id;
                $itemIdsByType['acrylic'][] = $iid;
                $itemToSupply['acrylic'][$iid] = $sid;
            }
        }

        foreach (array_chunk(array_unique($supplyIdsByType['min_late']), 1000) as $chunk) {
            $rows = DB::table('min_late_order_items')
                ->whereIn('order_supply_id', $chunk)
                ->get(['id', 'order_supply_id', 'name', 'notes', 'quantity', 'cnc']);
            foreach ($rows as $r) {
                if ($isLaborRow($r->name ?? null, $r->notes ?? null)) {
                    continue;
                }
                $sid = (int) $r->order_supply_id;
                $qty = (int) ($r->quantity ?? 0);
                if (!isset($supplyStats['min_late'][$sid])) {
                    $supplyStats['min_late'][$sid] = ['total' => 0, 'cnc' => 0];
                }
                $supplyStats['min_late'][$sid]['total'] += $qty;
                if ((int) ($r->cnc ?? 0) === 1) {
                    $supplyStats['min_late'][$sid]['cnc'] += $qty;
                }
                $iid = (int) $r->id;
                $itemIdsByType['min_late'][] = $iid;
                $itemToSupply['min_late'][$iid] = $sid;
            }
        }

        foreach (array_chunk(array_unique($supplyIdsByType['glass']), 1000) as $chunk) {
            $rows = DB::table('glass_order_items')
                ->whereIn('order_supply_id', $chunk)
                ->get(['id', 'order_supply_id', 'wing_quantity']);
            foreach ($rows as $r) {
                $sid = (int) $r->order_supply_id;
                $qty = (int) ($r->wing_quantity ?? 0);
                if (!isset($supplyStats['glass'][$sid])) {
                    $supplyStats['glass'][$sid] = ['total' => 0, 'cnc' => 0];
                }
                $supplyStats['glass'][$sid]['total'] += $qty;
                $supplyStats['glass'][$sid]['cnc'] += $qty;
                $iid = (int) $r->id;
                $itemIdsByType['glass'][] = $iid;
                $itemToSupply['glass'][$iid] = $sid;
            }
        }

        // Xử lý log trạng thái theo lô trên DB::table thay vì hydrate hàng trăm nghìn Model
        $today = now()->format('Y-m-d');
        $yesterday = now()->subDay()->format('Y-m-d');
        $day2Date = ($isSingleDayMode && !empty($targetDate)) ? $targetDate : (!empty($date) ? $date : $today);
        $day1Date = ($isSingleDayMode && !empty($targetDate))
            ? date('Y-m-d', strtotime($targetDate . ' -1 day'))
            : (!empty($date) ? date('Y-m-d', strtotime($date . ' -1 day')) : $yesterday);

        // Thống kê ngày hoàn thành theo supply_id: ['completed_dates' => [Y-m-d => count], 'completed_total' => int, 'in_prod' => int]
        $supplyCodeProgress = ['acrylic' => [], 'min_late' => [], 'glass' => []];

        $codeTableMap = [
            'acrylic'  => ['table' => 'acrylic_order_item_codes', 'fk' => 'acrylic_order_item_id'],
            'min_late' => ['table' => 'min_late_order_item_codes', 'fk' => 'min_late_order_item_id'],
            'glass'    => ['table' => 'glass_order_item_codes', 'fk' => 'glass_order_item_id'],
        ];

        foreach ($codeTableMap as $sType => $cfg) {
            foreach (array_chunk($itemIdsByType[$sType], 2000) as $idChunk) {
                $codeRows = DB::table($cfg['table'])
                    ->whereIn($cfg['fk'], $idChunk)
                    ->get([$cfg['fk'] . ' as item_id', 'status']);

                foreach ($codeRows as $cr) {
                    $sid = $itemToSupply[$sType][(int) $cr->item_id] ?? null;
                    if (!$sid) {
                        continue;
                    }
                    if (!isset($supplyCodeProgress[$sType][$sid])) {
                        $supplyCodeProgress[$sType][$sid] = ['completed_total' => 0, 'completed_dates' => [], 'in_prod' => 0];
                    }

                    $statusLogs = is_string($cr->status) ? json_decode($cr->status, true) : $cr->status;
                    if (!is_array($statusLogs)) {
                        continue;
                    }

                    $completedTime = null;
                    $hasStarted = false;
                    foreach ($statusLogs as $log) {
                        if (!is_array($log)) {
                            continue;
                        }
                        $action = trim(mb_strtolower((string) ($log['action'] ?? '')));
                        if (
                            $action === 'hoàn thành làm đẹp'
                            || $action === 'hoàn thành qc'
                            || str_contains($action, 'hoàn thành làm đẹp')
                            || str_contains($action, 'đã xong làm đẹp')
                            || str_contains($action, 'xác nhận làm đẹp')
                            || str_contains($action, 'đóng gói')
                            || str_contains($action, 'giao hàng')
                            || str_contains($action, 'đã nhận')
                            || str_contains($action, 'hoàn thành giao')
                        ) {
                            $completedTime = $log['time'] ?? ($completedTime ?: now()->toDateTimeString());
                        } elseif (
                            $action === 'quay lại làm đẹp'
                            || $action === 'quay lại qc'
                            || str_contains($action, 'lỗi')
                        ) {
                            $completedTime = null;
                        }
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

                    if ($completedTime !== null) {
                        $supplyCodeProgress[$sType][$sid]['completed_total']++;
                        $cDate = null;
                        if (is_string($completedTime)) {
                            if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $completedTime, $dm)) {
                                $cDate = $dm[1];
                            } elseif (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})/', $completedTime, $dm)) {
                                $cDate = $dm[3] . '-' . $dm[2] . '-' . $dm[1];
                            } elseif (($ts = strtotime($completedTime)) !== false) {
                                $cDate = date('Y-m-d', $ts);
                            }
                        }
                        if ($cDate !== null) {
                            $supplyCodeProgress[$sType][$sid]['completed_dates'][$cDate] = ($supplyCodeProgress[$sType][$sid]['completed_dates'][$cDate] ?? 0) + 1;
                        }
                    } elseif ($hasStarted) {
                        $supplyCodeProgress[$sType][$sid]['in_prod']++;
                    }
                }
            }
        }

        $groupedData = [];

        foreach ($orders as $order) {
            if (!$canViewAll) {
                $cust = $order->customer;
                if (!$cust) {
                    continue;
                }
                $cNameLower = mb_strtolower(trim((string) ($cust->name ?? '')));
                $cCodeUpper = strtoupper(trim((string) ($cust->customer_code ?? '')));
                $isSpecialNK = in_array($cCodeUpper, ['NK', 'NHAPKHO'], true) || in_array($cNameLower, ['nhập kho', 'nhap kho'], true);
                if (!$isSpecialNK) {
                    $mgMatch = !empty(array_intersect($cust->getAllMarketGroupIds(), $userMarketGroupIds));
                    $userMatch = $cust->relationLoaded('users') && $cust->users->contains('id', $user->id);
                    if (!$mgMatch && !$userMatch) {
                        continue;
                    }
                }
            }

            if ($order->order_date instanceof \Carbon\CarbonInterface) {
                $dateStr = $order->order_date->format('Y-m-d');
            } elseif (!empty($order->order_date) && ($tsO = strtotime((string) $order->order_date)) !== false) {
                $dateStr = date('Y-m-d', $tsO);
            } elseif ($order->created_at instanceof \Carbon\CarbonInterface) {
                $dateStr = $order->created_at->format('Y-m-d');
            } else {
                $dateStr = $today;
            }

            $isCarriedOverFromPrevDay = $isSingleDayMode && !empty($targetDate) && ($dateStr < $targetDate);
            $displayDateStr = $isCarriedOverFromPrevDay ? $targetDate : $dateStr;

            if (!isset($groupedData[$displayDateStr])) {
                $groupedData[$displayDateStr] = [
                    'date' => $displayDateStr,
                    'supplies' => collect()
                ];
            }

            $orderDateDayBefore = date('Y-m-d', strtotime($dateStr . ' -1 day'));
            $orderSupplyRows = [];
            $orderTotalPlates = 0;
            $orderTotalRemaining = 0;

            foreach ($order->supplies as $supply) {
                $sid = (int) $supply->id;
                $sType = strtolower(trim((string) ($supply->supply_type ?? '')));
                if (!in_array($sType, ['acrylic', 'min_late', 'glass'], true)) {
                    $oTypeLower = strtolower((string) ($order->type ?? 'acrylic'));
                    if ($oTypeLower === 'glass') {
                        $sType = 'glass';
                    } elseif (in_array($oTypeLower, ['min_late', 'min_late_bm', 'flywood', 'plywood', 'lic'], true)) {
                        $sType = 'min_late';
                    } else {
                        $sType = 'acrylic';
                    }
                }

                // Fallback nếu đơn chưa gán supply_type nhưng item thực tế nằm ở bảng khác
                if (!isset($supplyStats[$sType][$sid])) {
                    foreach (['acrylic', 'min_late', 'glass'] as $altType) {
                        if (isset($supplyStats[$altType][$sid])) {
                            $sType = $altType;
                            break;
                        }
                    }
                }

                $totalCount = $supplyStats[$sType][$sid]['total'] ?? 0;
                $cncCount = $supplyStats[$sType][$sid]['cnc'] ?? 0;
                $prog = $supplyCodeProgress[$sType][$sid] ?? null;

                $completedTotalCount = $prog['completed_total'] ?? 0;
                $inProductionCount = $prog['in_prod'] ?? 0;
                $day1Count = 0;
                $day2Count = 0;
                if ($isSingleDayMode) {
                    if (!empty($prog['completed_dates'])) {
                        $day2Count = (int) ($prog['completed_dates'][$day2Date] ?? 0);
                    }
                    // Toàn bộ tấm đã xong trước ngày đang xem (bao gồm N-1, N-2, ...) dồn vào cột Đã xong trước N để không bị mất số liệu
                    $day1Count = max(0, $completedTotalCount - $day2Count);
                } elseif (!empty($prog['completed_dates'])) {
                    foreach ($prog['completed_dates'] as $cDate => $cnt) {
                        if ($cDate === $day2Date || $cDate === $dateStr) {
                            $day2Count += $cnt;
                        } elseif ($cDate === $day1Date || $cDate === $orderDateDayBefore) {
                            $day1Count += $cnt;
                        }
                    }
                }

                $remainingCount = max(0, $totalCount - $completedTotalCount);

                // Đơn từ các ngày trước đã xong (hoặc 0 tấm) thì không dồn vào ngày đang xem
                if ($isCarriedOverFromPrevDay && $remainingCount <= 0) {
                    continue;
                }

                $orderTotalPlates += $totalCount;
                $orderTotalRemaining += $remainingCount;

                $orderSupplyRows[] = [
                    'order' => $order,
                    'supply' => $supply,
                    'customer_display' => $this->formatProjectCustomerLabel($order),
                    'totalCount' => $totalCount,
                    'cncCount' => $cncCount,
                    'day1Count' => $day1Count,
                    'day2Count' => $day2Count,
                    'inProductionCount' => $inProductionCount,
                    'remainingCount' => $remainingCount,
                ];
            }

            $isOrderCompletedStatus = ($order->status === 'completed');
            $isOrderDone = $isOrderCompletedStatus || ($orderTotalPlates > 0 && $orderTotalRemaining === 0);
            $orderPriority = $hasPriorityColumn ? (int) ($order->production_priority ?? 0) : 0;

            foreach ($orderSupplyRows as &$sRow) {
                $sRow['is_order_done'] = $isOrderDone;
                $sRow['order_priority'] = $orderPriority;
                $sRow['plan_position'] = null;
            }
            unset($sRow);

            // Lọc theo trạng thái hoàn thành đơn hàng
            if ($completionStatus === 'completed') {
                if (!$isOrderDone) {
                    continue;
                }
            } elseif ($completionStatus === 'uncompleted') {
                if ($isOrderDone) {
                    continue;
                }
            }

            // Lọc theo từ khóa tìm kiếm cho từng dòng vật tư
            $searchLower = !empty($search) ? mb_strtolower(trim($search)) : '';
            $orderMatchSearch = $searchLower === ''
                || mb_stripos($order->customer_name ?? '', $searchLower) !== false
                || mb_stripos($order->customer?->name ?? '', $searchLower) !== false
                || mb_stripos($order->order_code ?? '', $searchLower) !== false;

            foreach ($orderSupplyRows as $row) {
                if ($searchLower !== '' && !$orderMatchSearch) {
                    $supplyCodeMatch = mb_stripos($row['supply']->order_supply_code ?? '', $searchLower) !== false;
                    $supplyNameMatch = mb_stripos($row['supply']->supply_name ?? '', $searchLower) !== false;
                    if (!$supplyCodeMatch && !$supplyNameMatch) {
                        continue;
                    }
                }

                $groupedData[$displayDateStr]['supplies']->push($row);
            }
        }

        $getTs = static function ($dt): ?int {
            if ($dt instanceof \Carbon\CarbonInterface) {
                return $dt->timestamp;
            }
            if (!empty($dt) && $dt !== '0000-00-00' && $dt !== '0000-00-00 00:00:00') {
                $parsed = strtotime((string) $dt);
                return $parsed !== false ? $parsed : null;
            }
            return null;
        };

        // Sắp xếp giống kế hoạch sản xuất: chưa xong trên (ưu tiên cao -> hạn giao sớm -> đơn cũ -> ID nhỏ -> supply ID nhỏ), đã xong rơi xuống dưới
        foreach ($groupedData as $dateStr => $group) {
            $sortedSupplies = $group['supplies']->sort(function ($a, $b) use ($getTs) {
                $aDone = (bool) ($a['is_order_done'] ?? false);
                $bDone = (bool) ($b['is_order_done'] ?? false);
                if ($aDone !== $bDone) {
                    return $aDone ? 1 : -1;
                }

                $oa = $a['order'];
                $ob = $b['order'];

                if ($aDone) {
                    $updA = $getTs($oa->updated_at) ?? 0;
                    $updB = $getTs($ob->updated_at) ?? 0;
                    if ($updA !== $updB) {
                        return $updB <=> $updA;
                    }
                    if ((int) $oa->id !== (int) $ob->id) {
                        return (int) $ob->id <=> (int) $oa->id;
                    }
                    return (int) $a['supply']->id <=> (int) $b['supply']->id;
                }

                $prioA = (int) ($a['order_priority'] ?? 0);
                $prioB = (int) ($b['order_priority'] ?? 0);
                if ($prioA !== $prioB) {
                    return $prioB <=> $prioA;
                }

                $deadA = $getTs($oa->deadline) ?? PHP_INT_MAX;
                $deadB = $getTs($ob->deadline) ?? PHP_INT_MAX;
                if ($deadA !== $deadB) {
                    return $deadA <=> $deadB;
                }

                $dateA = $getTs($oa->order_date ?? $oa->created_at) ?? PHP_INT_MAX;
                $dateB = $getTs($ob->order_date ?? $ob->created_at) ?? PHP_INT_MAX;
                if ($dateA !== $dateB) {
                    return $dateA <=> $dateB;
                }

                if ((int) $oa->id !== (int) $ob->id) {
                    return (int) $oa->id <=> (int) $ob->id;
                }
                return (int) $a['supply']->id <=> (int) $b['supply']->id;
            })->values();

            $activePosition = 0;
            $seenActiveOrderPos = [];
            $groupedData[$dateStr]['supplies'] = $sortedSupplies->map(function ($row) use (&$activePosition, &$seenActiveOrderPos) {
                if (empty($row['is_order_done'])) {
                    $oid = (int) $row['order']->id;
                    if (!isset($seenActiveOrderPos[$oid])) {
                        $activePosition++;
                        $seenActiveOrderPos[$oid] = $activePosition;
                    }
                    $row['plan_position'] = $seenActiveOrderPos[$oid];
                } else {
                    $row['plan_position'] = null;
                }
                return $row;
            })->values();
        }

        return collect($groupedData)->filter(function ($day) {
            return $day['supplies']->isNotEmpty();
        })->sortKeys();
    }

    /**
     * Cập nhật thứ tự ưu tiên sản xuất đơn hàng ngay trên /orders/sequence.
     */
    public function prioritize(Request $request, Order $order)
    {
        if (! Schema::hasColumn('orders', 'production_priority')) {
            $message = 'Hệ thống chưa cập nhật cột production_priority (cần chạy php artisan migrate).';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }
            return back()->with('error', $message);
        }

        $validated = $request->validate([
            'action'   => 'nullable|in:top,position,clear',
            'position' => 'nullable|integer|min:1',
        ]);

        $action = $validated['action'] ?? 'top';
        $isCompleted = ($order->type === 'acrylic')
            ? $this->isAcrylicOrderCompleted($order)
            : ($order->status === 'completed');

        if ($action !== 'clear' && $isCompleted) {
            $message = 'Đơn hàng đã hoàn thành, không thể đưa lên ưu tiên.';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }
            return back()->with('error', $message);
        }

        if ($action === 'clear') {
            $order->update(['production_priority' => 0]);
            $message = "Đã bỏ ưu tiên cho đơn {$order->order_code}, đơn quay về sắp xếp theo hạn giao.";
        } elseif ($action === 'position' && ! empty($validated['position'])) {
            $targetPosition = (int) $validated['position'];

            DB::transaction(function () use ($order, $targetPosition) {
                $sortedActive = $this->getActiveAcrylicOrdersQueue();

                $reordered = $sortedActive->reject(fn ($row) => (int) $row->id === (int) $order->id)->values();

                $targetIdx = max(0, min($targetPosition - 1, $reordered->count()));
                $before = $reordered->slice(0, $targetIdx)->values();
                $after = $reordered->slice($targetIdx)->values();
                $finalList = $before->concat([(object) [
                    'id'                  => (int) $order->id,
                    'production_priority' => (int) ($order->production_priority ?? 0),
                ]])->concat($after)->values();

                $lastPrioritizedIdx = $targetIdx;
                foreach ($finalList as $idx => $item) {
                    if ($idx > $lastPrioritizedIdx && ((int) ($item->production_priority ?? 0)) > 0) {
                        $lastPrioritizedIdx = $idx;
                    }
                }

                $total = $finalList->count();
                foreach ($finalList as $idx => $item) {
                    $newPriority = $idx <= $lastPrioritizedIdx ? (($total - $idx) * 10) : 0;
                    Order::where('id', $item->id)->update(['production_priority' => $newPriority]);
                }
            });

            $message = "Đã cập nhật đơn {$order->order_code} vào vị trí ưu tiên #{$targetPosition}.";
        } else {
            $maxPriority = (int) Order::whereNotIn('status', ['draft', 'cancelled', 'completed'])->max('production_priority');
            $order->update(['production_priority' => $maxPriority + 10]);
            $message = "Đã đưa đơn {$order->order_code} lên đầu kế hoạch sản xuất.";
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success'             => true,
                'message'             => $message,
                'production_priority' => (int) ($order->fresh()?->production_priority ?? 0),
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Kiểm tra một đơn hàng đã hoàn thành hết tấm hoặc có trạng thái completed hay chưa.
     */
    private function isAcrylicOrderCompleted(Order $order): bool
    {
        if ($order->status === 'completed') {
            return true;
        }

        $totalQty = (int) DB::table('acrylic_order_items as i')
            ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
            ->where('s.order_id', $order->id)
            ->sum('i.quantity');

        if ($totalQty <= 0) {
            return false;
        }

        $completedCount = 0;
        $codeRows = DB::table('acrylic_order_item_codes as c')
            ->join('acrylic_order_items as i', 'c.acrylic_order_item_id', '=', 'i.id')
            ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
            ->where('s.order_id', $order->id)
            ->whereNotNull('c.status')
            ->where('c.status', '!=', '[]')
            ->pluck('c.status');

        foreach ($codeRows as $rawStatus) {
            $logs = is_string($rawStatus) ? json_decode($rawStatus, true) : $rawStatus;
            if (!is_array($logs)) {
                continue;
            }
            $done = false;
            foreach ($logs as $log) {
                if (!is_array($log)) {
                    continue;
                }
                $action = trim(mb_strtolower((string) ($log['action'] ?? '')));
                if ($this->isFinishingCompletedAction($action)) {
                    $done = true;
                } elseif ($action === 'quay lại làm đẹp' || $action === 'quay lại qc' || str_contains($action, 'lỗi')) {
                    $done = false;
                }
            }
            if ($done) {
                $completedCount++;
            }
        }

        return $completedCount >= $totalQty;
    }

    private function isFinishingCompletedAction(string $action): bool
    {
        return $action === 'hoàn thành làm đẹp'
            || $action === 'hoàn thành qc'
            || str_contains($action, 'hoàn thành làm đẹp')
            || str_contains($action, 'đã xong làm đẹp')
            || str_contains($action, 'xác nhận làm đẹp')
            || str_contains($action, 'đóng gói')
            || str_contains($action, 'giao hàng')
            || str_contains($action, 'đã nhận')
            || str_contains($action, 'hoàn thành giao');
    }

    /**
     * Danh sách các đơn Acrylic chưa hoàn thành được sắp xếp đúng theo thứ tự ưu tiên toàn cục.
     */
    private function getActiveAcrylicOrdersQueue(): Collection
    {
        $orders = Order::query()
            ->select(['id', 'order_code', 'order_date', 'deadline', 'created_at', 'production_priority'])
            ->where('type', 'acrylic')
            ->whereNotIn('status', ['draft', 'cancelled', 'completed'])
            ->whereNotNhapKho()
            ->whereHas('supplies')
            ->get();

        if ($orders->isEmpty()) {
            return collect();
        }

        $orderIds = $orders->pluck('id')->all();
        $totals = [];
        foreach (array_chunk($orderIds, 500) as $chunk) {
            $rows = DB::table('acrylic_order_items as i')
                ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                ->whereIn('s.order_id', $chunk)
                ->groupBy('s.order_id')
                ->selectRaw('s.order_id, SUM(COALESCE(i.quantity, 0)) as total_qty')
                ->get();
            foreach ($rows as $r) {
                $totals[(int) $r->order_id] = (int) ($totals[(int) $r->order_id] ?? 0) + (int) $r->total_qty;
            }
        }

        $completedMap = [];
        foreach (array_chunk($orderIds, 500) as $chunk) {
            $codeRows = DB::table('acrylic_order_item_codes as c')
                ->join('acrylic_order_items as i', 'c.acrylic_order_item_id', '=', 'i.id')
                ->join('order_supplies as s', 'i.order_supply_id', '=', 's.id')
                ->whereIn('s.order_id', $chunk)
                ->whereNotNull('c.status')
                ->where('c.status', '!=', '[]')
                ->select(['s.order_id', 'c.status'])
                ->get();

            foreach ($codeRows as $cr) {
                $logs = json_decode((string) $cr->status, true);
                if (!is_array($logs)) {
                    continue;
                }
                $done = false;
                foreach ($logs as $log) {
                    if (!is_array($log)) {
                        continue;
                    }
                    $action = trim(mb_strtolower((string) ($log['action'] ?? '')));
                    if ($this->isFinishingCompletedAction($action)) {
                        $done = true;
                    } elseif ($action === 'quay lại làm đẹp' || $action === 'quay lại qc' || str_contains($action, 'lỗi')) {
                        $done = false;
                    }
                }
                if ($done) {
                    $oid = (int) $cr->order_id;
                    $completedMap[$oid] = ($completedMap[$oid] ?? 0) + 1;
                }
            }
        }

        $active = $orders->filter(function ($o) use ($totals, $completedMap) {
            $total = $totals[(int) $o->id] ?? 0;
            $done = $completedMap[(int) $o->id] ?? 0;
            return !($total > 0 && $done >= $total);
        });

        $getTs = static function ($dt): ?int {
            if ($dt instanceof \Carbon\CarbonInterface) {
                return $dt->timestamp;
            }
            if (!empty($dt) && ($parsed = strtotime((string) $dt)) !== false) {
                return $parsed;
            }
            return null;
        };

        return $active->sort(function ($a, $b) use ($getTs) {
            $prioA = (int) ($a->production_priority ?? 0);
            $prioB = (int) ($b->production_priority ?? 0);
            if ($prioA !== $prioB) {
                return $prioB <=> $prioA;
            }
            $deadA = $getTs($a->deadline) ?? PHP_INT_MAX;
            $deadB = $getTs($b->deadline) ?? PHP_INT_MAX;
            if ($deadA !== $deadB) {
                return $deadA <=> $deadB;
            }
            $dateA = $getTs($a->order_date ?? $a->created_at) ?? PHP_INT_MAX;
            $dateB = $getTs($b->order_date ?? $b->created_at) ?? PHP_INT_MAX;
            if ($dateA !== $dateB) {
                return $dateA <=> $dateB;
            }
            return (int) $a->id <=> (int) $b->id;
        })->values();
    }

    /**
     * Trả về HTML popup chi tiết các tấm & các bước sản xuất cho đơn hàng ở trang Sắp xếp đơn hàng.
     */
    public function orderProgress(Request $request, Order $order)
    {
        $order->load([
            'customer:id,name,customer_code',
            'supplies.items.codes',
            'supplies.minLateItems.codes',
            'supplies.glassItems.codes',
        ]);

        $productionStats = $order->getProductionProgressStats();

        $allOrderPlateProductIds = [];
        foreach ($order->supplies as $s) {
            foreach ($s->resolveItems($order->type) as $it) {
                foreach ($it->codes as $cd) {
                    if (!empty($cd->product_id)) {
                        $allOrderPlateProductIds[] = (string) $cd->product_id;
                    }
                }
            }
        }

        $packageItemsMap = [];
        if (!empty($allOrderPlateProductIds)) {
            $pkgItems = PackingPackageItem::with('package')
                ->whereIn('item_code_id', $allOrderPlateProductIds)
                ->where('is_packaged', true)
                ->get();
            foreach ($pkgItems as $pi) {
                $packageItemsMap[(string) $pi->item_code_id] = $pi;
            }
        }

        $focusSupplyId = (int) $request->input('supply_id', 0);

        return view('orders._sequence_order_progress_modal_body', compact(
            'order',
            'productionStats',
            'packageItemsMap',
            'focusSupplyId'
        ));
    }

    /**
     * Trang chủ Sắp xếp đơn hàng (Theo dõi tiến độ).
     */
    public function index(Request $request)
    {
        if (
            !$request->hasAny(['date_preset', 'start_date', 'end_date', 'from_date', 'to_date', 'filter_start_date', 'filter_end_date', 'date_mode', 'date', 'search'])
        ) {
            $request->merge(['date_preset' => 'today']);
        }

        $dateFilter = $this->getDateFilterParams($request);
        $date = $request->input('date', '');
        $search = $request->input('search', '');
        $completionStatus = $request->input('completion_status', '');
        $groupedSupplies = $this->getSequenceData($date, $search, $completionStatus, $dateFilter['start_date'], $dateFilter['end_date']);

        return view('orders.sequence', [
            'groupedSupplies' => $groupedSupplies,
            'date' => $date,
            'search' => $search,
            'completionStatus' => $completionStatus,
            'datePreset' => $dateFilter['preset'],
            'startDate' => $dateFilter['start_date'],
            'endDate' => $dateFilter['end_date'],
        ]);
    }

    /**
     * Xuất Excel Sắp xếp đơn hàng.
     */
    public function export(Request $request)
    {
        if (
            !$request->hasAny(['date_preset', 'start_date', 'end_date', 'from_date', 'to_date', 'filter_start_date', 'filter_end_date', 'date_mode', 'date', 'search'])
        ) {
            $request->merge(['date_preset' => 'today']);
        }

        $dateFilter = $this->getDateFilterParams($request);
        $date = $request->input('date', '');
        $search = $request->input('search', '');
        $completionStatus = $request->input('completion_status', '');
        $groupedSupplies = $this->getSequenceData($date, $search, $completionStatus, $dateFilter['start_date'], $dateFilter['end_date']);

        if ($groupedSupplies->isEmpty()) {
            return back()->with('error', 'Không có dữ liệu phù hợp với bộ lọc để xuất Excel.');
        }

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getDefaultStyle()->getFont()->setName('Times New Roman');
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Đơn hàng Lic');

        // Style templates (Màu header cam pastel: #F8B182)
        $headerStyle = [
            'font' => ['bold' => true, 'name' => 'Times New Roman', 'size' => 10, 'color' => ['argb' => 'FF000000']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true
            ],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF000000']]
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FFF8B182']
            ]
        ];

        $dataStyle = [
            'font' => ['name' => 'Times New Roman', 'size' => 10],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF000000']]
            ]
        ];

        $titleStyle = [
            'font' => ['bold' => true, 'name' => 'Times New Roman', 'size' => 14],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER
            ]
        ];

        // Row 1: Headers
        $headers = [
            'A' => 'STT',
            'B' => 'Đơn hàng',
            'C' => 'Số phiếu',
            'D' => 'Mã màu',
            'E' => 'Tổng tấm',
            'F' => 'Kính/ CNC',
            'G' => 'Số tấm đã xong ngày 1',
            'H' => 'Số tấm đang sản xuất',
            'I' => '',
            'J' => '',
            'K' => '',
            'L' => '',
            'M' => 'Số tấm đã xong ngày 2',
            'N' => 'Còn lại phải làm',
            'O' => 'Thời gian chốt đơn',
            'P' => 'Số ngày hẹn',
            'Q' => 'Thời gian phải hoàn thiện xong'
        ];

        foreach ($headers as $col => $text) {
            $sheet->setCellValue($col . '1', $text);
        }
        $sheet->mergeCells('H1:L1');

        foreach (range('A', 'Q') as $col) {
            $sheet->getStyle($col . '1')->applyFromArray($headerStyle);
        }

        $sheet->freezePane('A2');

        $grandTotalPlates = 0;
        $grandTotalCnc = 0;
        $grandTotalDay1 = 0;
        $grandTotalInProd = 0;
        $grandTotalDay2 = 0;
        $grandTotalRemaining = 0;

        foreach ($groupedSupplies as $dateGroup) {
            foreach ($dateGroup['supplies'] as $item) {
                $grandTotalPlates += $item['totalCount'];
                $grandTotalCnc += $item['cncCount'];
                $grandTotalDay1 += $item['day1Count'];
                $grandTotalInProd += $item['inProductionCount'];
                $grandTotalDay2 += $item['day2Count'];
                $grandTotalRemaining += $item['remainingCount'];
            }
        }

        $grandTotalStyle = [
            'font' => ['bold' => true, 'name' => 'Times New Roman', 'size' => 10],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF000000']]
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FFFFFBEB']
            ]
        ];

        $sheet->setCellValue('A2', 'Tổng cộng');
        $sheet->mergeCells('A2:D2');
        $sheet->setCellValue('E2', $grandTotalPlates);
        $sheet->setCellValue('F2', $grandTotalCnc ?: null);
        $sheet->setCellValue('G2', $grandTotalDay1);
        $sheet->setCellValue('H2', $grandTotalInProd);
        $sheet->mergeCells('H2:L2');
        $sheet->setCellValue('M2', $grandTotalDay2);
        $sheet->setCellValue('N2', $grandTotalRemaining);
        $sheet->setCellValue('O2', '');
        $sheet->setCellValue('P2', '');
        $sheet->setCellValue('Q2', '');

        foreach (range('A', 'Q') as $col) {
            $cellStyle = $sheet->getStyle($col . '2');
            $cellStyle->applyFromArray($grandTotalStyle);
            if (in_array($col, ['E', 'F', 'G', 'H', 'M', 'N'])) {
                $cellStyle->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            } else {
                $cellStyle->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            }
            $cellStyle->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        }

        $row = 3;

        foreach ($groupedSupplies as $dateGroup) {
            $dateStr = $dateGroup['date'];
            $formattedDate = date('d/m/Y', strtotime($dateStr));

            $sheet->setCellValue('A' . $row, "DANH SÁCH TIẾN ĐỘ SẢN XUẤT NGÀY {$formattedDate}");
            $sheet->mergeCells("A{$row}:Q{$row}");
            $sheet->getStyle('A' . $row)->applyFromArray($titleStyle);
            $sheet->getRowDimension($row)->setRowHeight(35);
            $sheet->getStyle("A{$row}:Q{$row}")->getBorders()->getOutline()->setBorderStyle(Border::BORDER_THIN);
            $row++;

            $startDataRow = $row;
            $stt = 1;

            foreach ($dateGroup['supplies'] as $itemData) {
                $order = $itemData['order'];
                $supply = $itemData['supply'];

                $sheet->setCellValue('A' . $row, $stt++);
                $sheet->setCellValueExplicit('B' . $row, (string) ($itemData['customer_display'] ?? $this->formatProjectCustomerLabel($order)), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet->setCellValueExplicit('C' . $row, (string) ($order->order_code ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet->setCellValueExplicit('D' . $row, (string) ($supply->order_supply_code ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet->setCellValue('E' . $row, $itemData['totalCount']);
                $sheet->setCellValue('F' . $row, $itemData['cncCount'] ?: null);
                $sheet->setCellValue('G' . $row, $itemData['day1Count']);

                $sheet->setCellValue('H' . $row, $itemData['inProductionCount']);
                $sheet->mergeCells("H{$row}:L{$row}");

                $sheet->setCellValue('M' . $row, $itemData['day2Count']);
                $sheet->setCellValue('N' . $row, $itemData['remainingCount']);
                $sheet->setCellValue('O' . $row, $order->order_date ? $order->order_date->format('Y-m-d H:i:s') : '—');
                $sheet->setCellValue('P' . $row, $order->delivery_days ?? '—');
                $sheet->setCellValue('Q' . $row, $order->deadline ? $order->deadline->format('Y-m-d H:i:s') : '—');

                foreach (range('A', 'Q') as $col) {
                    $cellStyle = $sheet->getStyle($col . $row);
                    $cellStyle->applyFromArray($dataStyle);

                    if (in_array($col, ['A', 'C', 'D', 'E', 'F', 'G', 'H', 'M', 'N', 'O', 'P', 'Q'])) {
                        $cellStyle->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    } else {
                        $cellStyle->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
                    }
                    $cellStyle->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
                }

                $row++;
            }

            $endDataRow = $row - 1;
            if ($endDataRow >= $startDataRow) {
                $sheet->setCellValue('A' . $row, "Tổng cộng ngày {$formattedDate}");
                $sheet->mergeCells("A{$row}:D{$row}");
                $sheet->setCellValue('E' . $row, "=SUM(E{$startDataRow}:E{$endDataRow})");
                $sheet->setCellValue('F' . $row, "=SUM(F{$startDataRow}:F{$endDataRow})");
                $sheet->setCellValue('G' . $row, "=SUM(G{$startDataRow}:G{$endDataRow})");

                $sheet->setCellValue('H' . $row, "=SUM(H{$startDataRow}:H{$endDataRow})");
                $sheet->mergeCells("H{$row}:L{$row}");

                $sheet->setCellValue('M' . $row, "=SUM(M{$startDataRow}:M{$endDataRow})");
                $sheet->setCellValue('N' . $row, "=SUM(N{$startDataRow}:N{$endDataRow})");

                $totalRowStyle = [
                    'font' => ['bold' => true, 'name' => 'Times New Roman', 'size' => 10],
                    'borders' => [
                        'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF000000']]
                    ],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FFF1F5F9']
                    ]
                ];

                foreach (range('A', 'Q') as $col) {
                    $cellStyle = $sheet->getStyle($col . $row);
                    $cellStyle->applyFromArray($totalRowStyle);
                    if (in_array($col, ['E', 'F', 'G', 'H', 'M', 'N'])) {
                        $cellStyle->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    } else {
                        $cellStyle->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
                    }
                    $cellStyle->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
                }
                $row++;
            }

            $row++;
        }

        foreach (range('A', 'Q') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $writer = new Xlsx($spreadsheet);
        $fileName = 'Danh_sach_sap_xep_don_hang' . (empty($date) ? '' : '_ngay_' . str_replace('-', '_', $date)) . '.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        $writer->save('php://output');
        exit;
    }

    private function formatProjectCustomerLabel(Order $order): string
    {
        $projectName = trim((string) ($order->customer_name ?? ''));
        $customerName = trim((string) ($order->customer?->name ?? ''));

        if ($projectName !== '' && $customerName !== '') {
            if (mb_strtolower($projectName) === mb_strtolower($customerName)) {
                return $projectName;
            }
            return $projectName . ' (' . $customerName . ')';
        }

        return $projectName !== '' ? $projectName : ($customerName !== '' ? $customerName : '—');
    }
}