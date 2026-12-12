<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketGroup extends Model
{
    protected $fillable = [
        'name',
        'code',
        'description',
    ];

    public function users()
    {
        return $this->belongsToMany(User::class, 'market_group_user');
    }

    public function customers()
    {
        return $this->belongsToMany(Customer::class, 'customer_market_group')->withTimestamps();
    }

    public function outgoingDelegations()
    {
        return $this->hasMany(MarketGroupDelegation::class, 'acting_market_group_id');
    }

    public function incomingDelegations()
    {
        return $this->hasMany(MarketGroupDelegation::class, 'target_market_group_id');
    }
}
