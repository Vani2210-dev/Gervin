<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Chứng từ thu/chi kế toán import từ Excel (độc lập hoàn toàn với công nợ khách hàng).
 */
class AccountingVoucher extends Model
{
    protected $table = 'accounting_vouchers';

    protected $fillable = [
        'accounting_date',
        'voucher_code',
        'description',
        'object_code',
        'object_name',
        'address',
        'amount',
        'bank_account',
        'nhanh_voucher_code',
        'customer_id',
        'import_batch',
        'created_by',
    ];

    protected $casts = [
        'accounting_date' => 'date',
        'amount' => 'float',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
