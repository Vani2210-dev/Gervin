<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    protected $fillable = [
        'customer_code',
        'name',
        'phone',
        'address',
        'latitude',
        'longitude',
        'province',
        'ward',
        'status',
        'partner_competitors',
        'feedback',
        'personality',
        'workshop_scale',
        'customer_proposal',
        'sale_proposal',
        'debt',
        'debt_limit',
        'policy',
        'is_retail',
        'is_special',
        'default_discount_percent',
        'monthly_discount_policy',
        'applied_monthly_discounts',
        'photos',
        'market_group_id',
    ];

    protected $casts = [
        'is_retail'                 => 'boolean',
        'is_special'                => 'boolean',
        'default_discount_percent'  => 'float',
        'photos'                    => 'array',
        'monthly_discount_policy'   => 'array',
        'applied_monthly_discounts' => 'array',
    ];

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Đính kèm ngày đặt hàng hợp lệ gần nhất (bỏ qua đơn nháp / đã hủy).
     */
    public function scopeWithLastOrderDate($query)
    {
        if (empty($query->getQuery()->columns)) {
            $query->select('customers.*');
        }

        return $query->addSelect([
            'last_order_date' => Order::selectRaw('MAX(DATE(COALESCE(order_date, created_at)))')
                ->whereColumn('customer_id', 'customers.id')
                ->whereNotIn('status', ['draft', 'cancelled']),
        ]);
    }

    public function users()
    {
        return $this->belongsToMany(User::class);
    }

    public function marketGroup()
    {
        return $this->belongsTo(MarketGroup::class, 'market_group_id');
    }

    public function marketGroups()
    {
        return $this->belongsToMany(MarketGroup::class, 'customer_market_group')->withTimestamps();
    }

    protected static function booted(): void
    {
        static::saved(function (Customer $customer) {
            if ($customer->market_group_id && ($customer->wasRecentlyCreated || $customer->wasChanged('market_group_id'))) {
                $customer->marketGroups()->syncWithoutDetaching([(int) $customer->market_group_id]);
            }
        });
    }

    /**
     * Đồng bộ nhiều nhóm thị trường cho khách hàng và giữ market_group_id đồng bộ với nhóm đầu tiên.
     */
    public function syncMarketGroups(array $groupIds, bool $replace = true): void
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $groupIds))));

        if ($replace) {
            $this->marketGroups()->sync($cleanIds);
            $primaryId = $cleanIds[0] ?? null;
        } else {
            if (!empty($cleanIds)) {
                $this->marketGroups()->syncWithoutDetaching($cleanIds);
            }
            $primaryId = $this->market_group_id ?: ($cleanIds[0] ?? null);
        }

        if ((int) ($this->market_group_id ?? 0) !== (int) ($primaryId ?? 0)) {
            $this->market_group_id = $primaryId;
            $this->saveQuietly();
        }
        $this->unsetRelation('marketGroups');
        $this->unsetRelation('marketGroup');
    }

    /**
     * Lấy tất cả ID nhóm thị trường của khách hàng (kết hợp bảng pivot và cột market_group_id cũ).
     */
    public function getAllMarketGroupIds(): array
    {
        $ids = $this->relationLoaded('marketGroups')
            ? $this->marketGroups->pluck('id')->all()
            : $this->marketGroups()->pluck('market_groups.id')->all();

        if ($this->market_group_id && !in_array((int) $this->market_group_id, array_map('intval', $ids), true)) {
            $ids[] = (int) $this->market_group_id;
        }

        return array_values(array_unique(array_filter(array_map('intval', $ids))));
    }

    /**
     * Danh sách collection các MarketGroup hiệu lực (hỗ trợ cả bản ghi cũ chưa đồng bộ pivot).
     */
    public function getEffectiveMarketGroupsAttribute()
    {
        $groups = $this->relationLoaded('marketGroups')
            ? $this->marketGroups
            : $this->marketGroups()->orderBy('name')->get();

        if ($groups->isEmpty() && $this->market_group_id) {
            $primary = $this->relationLoaded('marketGroup') ? $this->marketGroup : $this->marketGroup()->first();
            if ($primary) {
                return collect([$primary]);
            }
        }

        return $groups;
    }

    public function scopeWhereInMarketGroups($query, $groupIds)
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', collect($groupIds)->all()))));
        if (empty($ids)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function ($q) use ($ids) {
            $q->whereIn('customers.market_group_id', $ids)
              ->orWhereHas('marketGroups', function ($mq) use ($ids) {
                  $mq->whereIn('market_groups.id', $ids);
              });
        });
    }

    public function isAccessibleBy($user)
    {
        if (!$user) {
            return false;
        }
        if ($user->canViewAllMarketGroups()) {
            return true;
        }
        if (in_array(strtoupper($this->customer_code ?? ''), ['NK', 'NHAPKHO'], true) || in_array(mb_strtolower(trim($this->name ?? '')), ['nhập kho', 'nhap kho'], true)) {
            return true;
        }
        $customerGroupIds = $this->getAllMarketGroupIds();
        if (empty($customerGroupIds)) {
            return false;
        }
        return $user->marketGroups()->whereIn('market_groups.id', $customerGroupIds)->exists();
    }

    /**
     * Kiểm tra quyền truy cập khách hàng khi lên đơn / xem đơn / sửa đơn
     * (bao gồm nhóm trực tiếp và nhóm khách hàng đang được ủy quyền hỗ trợ theo ngày giờ).
     */
    public function isAccessibleForOrderBy($user): bool
    {
        if ($this->isAccessibleBy($user)) {
            return true;
        }
        if (!$user) {
            return false;
        }
        $customerGroupIds = $this->getAllMarketGroupIds();
        if (empty($customerGroupIds)) {
            return false;
        }
        $effectiveGroupIds = $user->effectiveOrderMarketGroupIds();

        return !empty(array_intersect($customerGroupIds, $effectiveGroupIds));
    }

    public static function getNhapKhoCustomer(): ?self
    {
        try {
            $customer = static::whereIn('customer_code', ['NK', 'NHAPKHO', 'LSX', 'SX'])
                ->orWhereRaw('LOWER(TRIM(name)) IN (?, ?, ?, ?)', ['nhập kho', 'nhap kho', 'lệnh sản xuất', 'lenh san xuat'])
                ->orWhere('name', 'like', '%nhập kho%')
                ->orWhere('name', 'like', '%lệnh sản xuất%')
                ->first();

            if (!$customer) {
                $code = 'NK';
                if (static::where('customer_code', $code)->exists()) {
                    $code = 'NHAPKHO';
                }
                if (static::where('customer_code', $code)->exists()) {
                    $code = 'NK' . date('ymd');
                }
                $customer = static::create([
                    'customer_code'   => $code,
                    'name'            => 'Nhập kho',
                    'phone'           => '',
                    'address'         => 'Kho Gervin',
                    'status'          => 'active',
                ]);
            }

            return $customer;
        } catch (\Throwable $e) {
            \Log::warning('Customer::getNhapKhoCustomer error: ' . $e->getMessage());
            return null;
        }
    }

    public function customerPayments()
    {
        return $this->hasMany(CustomerPayment::class, 'customer_id')->orderBy('payment_date');
    }

    public function dailyDebts()
    {
        return $this->hasMany(CustomerDailyDebt::class, 'customer_id')->orderBy('date', 'desc');
    }

    public function debtSnapshots()
    {
        return $this->hasMany(CustomerDebtSnapshot::class, 'customer_id')->orderBy('snapshot_date', 'desc');
    }

    public function careLogs()
    {
        return $this->hasMany(CustomerCareLog::class, 'customer_id')->orderBy('visit_date', 'desc')->orderBy('id', 'desc');
    }

    public function histories()
    {
        return $this->hasMany(CustomerHistory::class, 'customer_id')->orderBy('created_at', 'desc')->orderBy('id', 'desc');
    }

    public function getTotalDebtAttribute()
    {
        return $this->debt;
    }

    public function getDebtSummaryAttribute()
    {
        return $this->getDebtSummaryExcluding();
    }

    public function getDebtSummaryExcluding($excludeOrderId = null)
    {
        $query = $this->orders()
            ->whereNotNhapKho()
            ->whereNotIn('status', ['draft', 'cancelled'])
            ->where(function ($q) {
                $q->whereNull('board_return_status')->orWhere('board_return_status', '!=', 'returned');
            });
            
        if ($excludeOrderId) {
            $query->where('id', '!=', $excludeOrderId);
        }

        $orders = $query->get();

        $totalAmount = $orders->sum(function($order) {
            return round($order->total_amount, -3);
        });
        
        $totalPaid = $this->customerPayments()->sum('amount');

        $totalDebt = $this->debt;
        if ($excludeOrderId) {
            $excludedOrder = Order::find($excludeOrderId);
            if ($excludedOrder && !in_array($excludedOrder->status, ['draft', 'cancelled']) && $excludedOrder->board_return_status !== 'returned') {
                $totalDebt -= round($excludedOrder->total_amount, -3);
            }
        }

        return [
            'total_amount' => $totalAmount,
            'total_paid' => $totalPaid,
            'total_debt' => max(0, $totalDebt)
        ];
    }

    /**
     * Tính toán công nợ lũy kế theo ngày và theo đơn hàng (Sổ cái công nợ).
     *
     * @param Order|null $order Đơn hàng đang xem/sửa (null nếu là đơn mới đang tạo)
     * @param float|null $customOrderTotal Tổng tiền của đơn hiện tại (dùng khi xem trước từ form)
     * @param string|null $customOrderDate Ngày chốt đơn (dùng khi xem trước từ form)
     * @return array|null [old_debt, this_order_paid, total_combined_debt]
     */
    public function getDebtInfoForOrder(?Order $order = null, ?float $customOrderTotal = null, ?string $customOrderDate = null): ?array
    {
        return \App\Services\CustomerDebtService::getDebtInfoForOrder($order, $this, $customOrderTotal, $customOrderDate);
    }

    /**
     * Tính toán chiết khấu tháng theo doanh số Acrylic (loại trừ min late và cánh kính)
     * @param string $yearMonth Định dạng 'YYYY-MM'
     * @param \Illuminate\Support\Collection|null $preloadedOrders Danh sách đơn Acrylic mã GV đã load sẵn (tối ưu N+1)
     * @return array
     */
    public function calculateMonthlyDiscount(string $yearMonth, $preloadedOrders = null): array
    {
        $cDate = \Carbon\Carbon::parse($yearMonth . '-01');

        if ($preloadedOrders !== null) {
            $acrylicOrders = $preloadedOrders->values();
        } else {
            $startOfMonth = $cDate->copy()->startOfMonth()->toDateTimeString();
            $endOfMonth = $cDate->copy()->endOfMonth()->toDateTimeString();

            // Lấy tất cả đơn hàng Acrylic hợp lệ trong tháng (loại trừ min_late, glass, flywood/service)
            // Chỉ tính những đơn có các tấm có mã là GV (nếu không có mã nào GV thì tiền đơn đó không tính chiết khấu)
            $acrylicOrders = $this->orders()
                ->whereNotNhapKho()
                ->where('type', 'acrylic')
                ->whereNotIn('status', ['draft', 'cancelled'])
                ->whereBetween('order_date', [$startOfMonth, $endOfMonth])
                ->with('supplies')
                ->orderBy('order_date', 'asc')
                ->get()
                ->filter(function ($order) {
                    return $order->hasGvSupplies();
                })
                ->values();
        }

        // Tổng doanh số Acrylic (mã GV) trong tháng
        $acrylicRevenue = (float) $acrylicOrders->sum(function ($order) {
            return round($order->total_amount, -3);
        });

        // Lấy chính sách chiết khấu của khách
        $policy = $this->monthly_discount_policy ?? [];
        $isPolicyActive = array_key_exists('is_active', $policy) ? (bool) $policy['is_active'] : true;
        $tiers = $policy['tiers'] ?? [];
        if (empty($tiers) && !empty($policy['min_amount'])) {
            $tiers = [
                [
                    'min_amount' => (float) ($policy['min_amount'] ?? 0),
                    'percent'    => (float) ($policy['percent'] ?? 0),
                ]
            ];
        }

        $hasPolicy = !empty($tiers);
        $effectiveTiers = $isPolicyActive ? $tiers : [];

        // Sắp xếp các mốc doanh số từ cao xuống thấp để lấy mức chiết khấu cao nhất đạt được
        usort($effectiveTiers, function ($a, $b) {
            return ($b['min_amount'] ?? 0) <=> ($a['min_amount'] ?? 0);
        });

        $matchedTier = null;
        $highestPercent = 0;
        foreach ($effectiveTiers as $tier) {
            $minAmount = (float) ($tier['min_amount'] ?? 0);
            if ($minAmount > 0 && $acrylicRevenue >= $minAmount) {
                $matchedTier = $tier;
                $highestPercent = (float) ($tier['percent'] ?? 0);
                break;
            }
        }

        // Nếu chưa đạt mốc nào, tìm mốc nhỏ nhất để thông báo còn thiếu bao nhiêu
        $nextTier = null;
        $amountNeeded = 0;
        if (!$matchedTier && !empty($effectiveTiers)) {
            $lowestTier = end($effectiveTiers);
            $minAmount = (float) ($lowestTier['min_amount'] ?? 0);
            if ($minAmount > $acrylicRevenue) {
                $nextTier = $lowestTier;
                $amountNeeded = $minAmount - $acrylicRevenue;
            }
        }

        $discountAmount = 0;
        if ($highestPercent > 0 && $acrylicRevenue > 0) {
            $discountAmount = round(($acrylicRevenue * $highestPercent) / 100, -3);
        }

        // Kiểm tra xem tháng này đã áp dụng vào công nợ chưa
        $appliedDiscounts = $this->applied_monthly_discounts ?? [];
        $appliedInfo = $appliedDiscounts[$yearMonth] ?? null;
        $isApplied = !empty($appliedInfo);

        return [
            'year_month'        => $yearMonth,
            'month_label'       => $cDate->format('m/Y'),
            'acrylic_orders'    => $acrylicOrders,
            'acrylic_count'     => $acrylicOrders->count(),
            'acrylic_revenue'   => $acrylicRevenue,
            'policy'            => $policy,
            'has_policy'        => $hasPolicy,
            'is_policy_active'  => $isPolicyActive,
            'tiers'             => $effectiveTiers,
            'matched_tier'      => $matchedTier,
            'discount_percent'  => $highestPercent,
            'discount_amount'   => $discountAmount,
            'is_eligible'       => $highestPercent > 0 && $discountAmount > 0,
            'next_tier'         => $nextTier,
            'amount_needed'     => $amountNeeded,
            'is_applied'        => $isApplied,
            'applied_info'      => $appliedInfo,
        ];
    }

    /**
     * Áp dụng chiết khấu tháng vào công nợ khách hàng
     */
    public function applyMonthlyDiscount(string $yearMonth, ?string $customNote = null, ?int $userId = null): array
    {
        $calc = $this->calculateMonthlyDiscount($yearMonth);
        if ($calc['is_applied']) {
            throw new \Exception("Tháng {$calc['month_label']} đã được cập nhật chiết khấu vào công nợ trước đó.");
        }
        if (!$calc['is_eligible'] || $calc['discount_amount'] <= 0) {
            throw new \Exception("Tháng {$calc['month_label']} không đủ điều kiện chiết khấu (doanh số Acrylic chưa đạt mốc).");
        }

        $cDate = \Carbon\Carbon::parse($yearMonth . '-01');
        $paymentDate = $cDate->copy()->endOfMonth()->toDateString();
        if ($paymentDate > now()->toDateString()) {
            $paymentDate = now()->toDateString();
        }

        $note = $customNote ?: ("Chiết khấu tháng " . $calc['month_label'] . " doanh số Acrylic (mã GV) " . number_format($calc['acrylic_revenue'], 0, ',', '.') . "đ (-" . $calc['discount_percent'] . "%)");

        // Tạo bản ghi CustomerPayment -> Tự động giảm debt của khách hàng qua boot event
        $payment = \App\Models\CustomerPayment::create([
            'customer_id'    => $this->id,
            'payment_date'   => $paymentDate,
            'amount'         => $calc['discount_amount'],
            'payment_method' => 'discount',
            'note'           => $note,
            'created_by'     => $userId ?: auth()->id(),
        ]);

        $appliedDiscounts = $this->applied_monthly_discounts ?? [];
        $appliedDiscounts[$yearMonth] = [
            'acrylic_revenue'  => $calc['acrylic_revenue'],
            'discount_percent' => $calc['discount_percent'],
            'discount_amount'  => $calc['discount_amount'],
            'payment_id'       => $payment->id,
            'payment_date'     => $paymentDate,
            'note'             => $note,
            'applied_at'       => now()->toDateTimeString(),
            'applied_by'       => $userId ?: auth()->id(),
            'applied_by_name'  => auth()->user()?->name ?? 'Hệ thống',
        ];

        $this->update(['applied_monthly_discounts' => $appliedDiscounts]);

        return [
            'payment'   => $payment,
            'calc'      => $calc,
        ];
    }

    /**
     * Hủy áp dụng chiết khấu tháng và hoàn tác lại công nợ
     */
    public function cancelMonthlyDiscount(string $yearMonth): bool
    {
        $appliedDiscounts = $this->applied_monthly_discounts ?? [];
        if (empty($appliedDiscounts[$yearMonth])) {
            return false;
        }

        $paymentId = $appliedDiscounts[$yearMonth]['payment_id'] ?? null;
        if ($paymentId) {
            $payment = \App\Models\CustomerPayment::find($paymentId);
            if ($payment) {
                // Xóa payment -> Tự động khôi phục debt qua boot deleted event
                $payment->delete();
            }
        }

        unset($appliedDiscounts[$yearMonth]);
        $this->update(['applied_monthly_discounts' => $appliedDiscounts]);

        return true;
    }
}
