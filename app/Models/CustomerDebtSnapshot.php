<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerDebtSnapshot extends Model
{
    protected $fillable = [
        'customer_id',
        'snapshot_date',
        'snapshot_debt',
        'pm_debt_at_import',
        'customer_code_snapshot',
        'market_group_name_snapshot',
        'source_file',
        'imported_by',
        'note',
    ];

    protected $casts = [
        'snapshot_date'     => 'date',
        'snapshot_debt'     => 'float',
        'pm_debt_at_import' => 'float',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function importer()
    {
        return $this->belongsTo(User::class, 'imported_by');
    }
}
