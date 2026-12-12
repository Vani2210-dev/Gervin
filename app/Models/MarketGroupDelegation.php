<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class MarketGroupDelegation extends Model
{
    protected $fillable = [
        'acting_market_group_id',
        'target_market_group_id',
        'starts_at',
        'ends_at',
        'is_active',
        'note',
        'created_by',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at'   => 'datetime',
        'is_active' => 'boolean',
    ];

    public function actingGroup()
    {
        return $this->belongsTo(MarketGroup::class, 'acting_market_group_id');
    }

    public function targetGroup()
    {
        return $this->belongsTo(MarketGroup::class, 'target_market_group_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActiveAt(Builder $query, ?Carbon $at = null): Builder
    {
        $nowStr = ($at ?? now())->format('Y-m-d H:i:s');

        return $query->where('is_active', true)
            ->where('starts_at', '<=', $nowStr)
            ->where('ends_at', '>=', $nowStr);
    }

    public function getRuntimeStatusAttribute(): string
    {
        if (!$this->is_active) {
            return 'inactive';
        }
        $now = now();
        if ($this->starts_at && $now->lt($this->starts_at)) {
            return 'upcoming';
        }
        if ($this->ends_at && $now->gt($this->ends_at)) {
            return 'expired';
        }
        return 'active';
    }
}
