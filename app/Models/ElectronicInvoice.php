<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ElectronicInvoice extends Model
{
    protected $table = 'electronic_invoices';

    protected $fillable = [
        'accounting_voucher_ids',
        'order_ids',
        'customer_id',
        'mode',
        'transaction_uuid',
        'supplier_tax_code',
        'invoice_type',
        'template_code',
        'invoice_series',
        'invoice_no',
        'reservation_code',
        'code_of_tax',
        'buyer_name',
        'buyer_legal_name',
        'buyer_tax_code',
        'buyer_address',
        'buyer_email',
        'buyer_phone',
        'payment_method_name',
        'payment_status',
        'vat_percent',
        'source_orders_total',
        'source_vouchers_total',
        'target_total_with_tax',
        'total_without_tax',
        'tax_amount',
        'total_with_tax',
        'items_payload',
        'request_payload',
        'response_payload',
        'status',
        'error_message',
        'issued_at',
        'created_by',
    ];

    protected $casts = [
        'accounting_voucher_ids' => 'array',
        'order_ids'              => 'array',
        'items_payload'          => 'array',
        'payment_status'         => 'boolean',
        'vat_percent'            => 'float',
        'source_orders_total'    => 'float',
        'source_vouchers_total'  => 'float',
        'target_total_with_tax'  => 'float',
        'total_without_tax'      => 'float',
        'tax_amount'             => 'float',
        'total_with_tax'         => 'float',
        'issued_at'              => 'datetime',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
