<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehicleExpense extends Model
{
    protected $table = 'vehicle_expenses';

    public const CATEGORIES = [
        'Trả tiền xe / Ship',
        'Tiền xăng',
        'Gửi xe',
        'Mua vật tư / lặt vặt',
        'Khác',
    ];

    protected $fillable = [
        'expense_date',
        'category',
        'customer_code',
        'customer_name',
        'address',
        'content',
        'order_code',
        'amount',
        'carrier_name',
        'package_count',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'expense_date'  => 'date',
        'amount'        => 'float',
        'package_count' => 'integer',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Quy đổi số tiền linh hoạt: hỗ trợ dạng "20k", "3.800k", "1.5tr", "250.000", 250000.
     */
    public static function parseAmountInput($raw): float
    {
        if (is_int($raw) || is_float($raw)) {
            return max(0.0, (float) $raw);
        }

        $s = trim((string) $raw);
        if ($s === '') {
            return 0.0;
        }

        $lower = mb_strtolower($s, 'UTF-8');
        $lower = str_replace(['vnđ', 'vnd', 'đ', ' '], '', $lower);

        if (str_ends_with($lower, 'k')) {
            $numPart = substr($lower, 0, -1);
            if (preg_match('/^\d{1,3}(?:[.,]\d{3})+$/', $numPart)) {
                $num = (float) str_replace(['.', ','], '', $numPart);
            } else {
                $num = (float) str_replace(',', '.', $numPart);
            }
            return max(0.0, round($num * 1000));
        }

        if (preg_match('/^(.+?)(?:tr|triệu|trieu)$/u', $lower, $m)) {
            $num = (float) str_replace(',', '.', $m[1]);
            return max(0.0, round($num * 1000000));
        }

        // Bỏ dấu phân cách hàng nghìn
        if (preg_match('/^\d{1,3}(?:[.,]\d{3})+$/', $lower)) {
            return max(0.0, (float) str_replace(['.', ','], '', $lower));
        }

        return max(0.0, (float) preg_replace('/[^\d]/', '', $lower));
    }
}
