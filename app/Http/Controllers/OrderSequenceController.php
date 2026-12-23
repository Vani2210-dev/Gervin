<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Traits\HasDateFilter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        $this->middleware('permission:view sequence', ['only' => ['index', 'export']]);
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

        // Lấy các đơn hàng hợp lệ (chỉ lấy đơn acrylic, loại trừ đơn nháp, đơn hủy và đơn nhập kho)
        $query = Order::with($withRelations)
            ->select(['id', 'order_code', 'type', 'order_date', 'delivery_days', 'deadline', 'customer_id', 'customer_name', 'status', 'created_at'])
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
                    } elseif (in_array($oTypeLower, ['min_late', 'flywood', 'plywood', 'lic'], true)) {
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
                    } elseif (in_array($oTypeLower, ['min_late', 'flywood', 'plywood', 'lic'], true)) {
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

            // Lọc theo trạng thái hoàn thành đơn hàng
            if ($completionStatus === 'completed') {
                if ($orderTotalRemaining > 0 || $orderTotalPlates === 0) {
                    continue;
                }
            } elseif ($completionStatus === 'uncompleted') {
                if ($orderTotalRemaining === 0 && $orderTotalPlates > 0) {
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

        // Sắp xếp đơn cũ nhất lên đầu (theo thời gian chốt đơn / ngày tạo tăng dần, cùng đơn giữ thứ tự vật tư)
        $getOrderTs = static function ($order): int {
            $dt = $order->order_date ?? $order->created_at;
            if ($dt instanceof \Carbon\CarbonInterface) {
                return $dt->timestamp;
            }
            if (!empty($dt) && ($parsed = strtotime((string) $dt)) !== false) {
                return $parsed;
            }
            return PHP_INT_MAX;
        };

        foreach ($groupedData as $dateStr => $group) {
            $groupedData[$dateStr]['supplies'] = $group['supplies']->sort(function ($a, $b) use ($getOrderTs) {
                $oa = $a['order'];
                $ob = $b['order'];
                $tsA = $getOrderTs($oa);
                $tsB = $getOrderTs($ob);
                if ($tsA !== $tsB) {
                    return $tsA <=> $tsB;
                }
                if ((int) $oa->id !== (int) $ob->id) {
                    return (int) $oa->id <=> (int) $ob->id;
                }
                return (int) $a['supply']->id <=> (int) $b['supply']->id;
            })->values();
        }

        return collect($groupedData)->filter(function ($day) {
            return $day['supplies']->isNotEmpty();
        })->sortKeys();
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