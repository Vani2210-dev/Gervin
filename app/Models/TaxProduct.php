<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaxProduct extends Model
{
    protected $table = 'tax_products';

    protected $fillable = [
        'code',
        'nature',
        'name',
        'unit_name',
    ];

    public static function normalizeCode(?string $code): string
    {
        return mb_strtoupper(preg_replace('/\s+/u', '', trim((string) $code)), 'UTF-8');
    }
}
