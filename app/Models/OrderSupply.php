<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderSupply extends Model
{
    protected $table = 'order_supplies';

    protected $fillable = [
        'order_id',
        'supply_type',
        'order_supply_code',
        'supply_name',
        'quantity',
        'inventory_action',
        'warehouse_id',
        'formula',
    ];

    protected $casts = [
        'formula' => 'array',
    ];

    public function setFormulaAttribute($value)
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $value = $decoded;
            }
        }
        $this->attributes['formula'] = !empty($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : null;
    }

    public function getFormulasAttribute()
    {
        return is_array($this->formula) ? $this->formula : (json_decode($this->formula ?? '[]', true) ?: []);
    }

    public function order()
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function items()
    {
        return $this->hasMany(AcrylicOrderItem::class, 'order_supply_id');
    }

    public function minLateItems()
    {
        return $this->hasMany(MinLateOrderItem::class, 'order_supply_id');
    }

    public function glassItems()
    {
        return $this->hasMany(GlassOrderItem::class, 'order_supply_id');
    }

    /**
     * Normalize an explicit supply_type value ('acrylic', 'glass', 'min_late').
     */
    public static function normalizeSupplyType(?string $type): ?string
    {
        $lower = strtolower(trim((string) $type));
        if ($lower === '') {
            return null;
        }
        if ($lower === 'glass') {
            return 'glass';
        }
        if (in_array($lower, ['min_late', 'min_late_bm', 'flywood', 'plywood', 'gia_cong', 'lic'], true)) {
            return 'min_late';
        }
        if ($lower === 'acrylic') {
            return 'acrylic';
        }
        return null;
    }

    /**
     * Resolve effective supply form type ('acrylic', 'glass', 'min_late')
     * with backward-compatible fallback to child relations and parent order type.
     */
    public function resolveSupplyType(?string $orderType = null): string
    {
        if (!empty($this->supply_type)) {
            $explicit = strtolower(trim((string) $this->supply_type));
            if ($explicit === 'glass') {
                return 'glass';
            }
            if (in_array($explicit, ['min_late', 'min_late_bm', 'flywood', 'plywood'], true)) {
                return 'min_late';
            }
            if ($explicit === 'acrylic') {
                return 'acrylic';
            }
        }

        if ($this->relationLoaded('minLateItems') && $this->minLateItems->isNotEmpty()) {
            return 'min_late';
        }
        if ($this->relationLoaded('glassItems') && $this->glassItems->isNotEmpty()) {
            return 'glass';
        }
        if ($this->relationLoaded('items') && $this->items->isNotEmpty()) {
            return 'acrylic';
        }

        $fallbackType = strtolower(trim((string) ($orderType ?? ($this->relationLoaded('order') ? $this->order?->type : null) ?? 'acrylic')));
        if ($fallbackType === 'glass') {
            return 'glass';
        }
        if (in_array($fallbackType, ['min_late', 'min_late_bm', 'flywood', 'plywood', 'lic'], true)) {
            return 'min_late';
        }

        return 'acrylic';
    }

    /**
     * Get the child items collection matching this supply's resolved form type.
     */
    public function resolveItems(?string $orderType = null)
    {
        return match ($this->resolveSupplyType($orderType)) {
            'glass'    => $this->glassItems,
            'min_late' => $this->minLateItems,
            default    => $this->items,
        };
    }
}
