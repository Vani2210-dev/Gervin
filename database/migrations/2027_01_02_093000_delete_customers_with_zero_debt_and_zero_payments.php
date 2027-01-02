<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Xóa các khách hàng trên /customers có Công nợ = 0 và Tiền về (Toàn thời gian) = 0,
     * ngoại trừ các khách hệ thống Nhập kho / Lệnh sản xuất (NK, NHAPKHO, LSX, SX).
     * Các đơn hàng cũ (nếu có) vẫn được giữ nguyên nhờ FK ON DELETE SET NULL trên orders.customer_id.
     */
    public function up(): void
    {
        if (! Schema::hasTable('customers') || ! Schema::hasTable('customer_payments')) {
            return;
        }

        $targetIds = DB::table('customers')
            ->whereRaw('ROUND(COALESCE(debt, 0), 0) = 0')
            ->whereRaw('ROUND(COALESCE((SELECT SUM(cp.amount) FROM customer_payments cp WHERE cp.customer_id = customers.id), 0), 0) = 0')
            ->where(function ($q) {
                $q->whereNull('customer_code')
                    ->orWhereNotIn(DB::raw('UPPER(TRIM(customer_code))'), ['NK', 'NHAPKHO', 'LSX', 'SX']);
            })
            ->where(function ($q) {
                $q->whereNull('name')
                    ->orWhere(function ($nq) {
                        $nq->whereRaw('LOWER(TRIM(name)) NOT IN (?, ?, ?, ?)', ['nhập kho', 'nhap kho', 'lệnh sản xuất', 'lenh san xuat'])
                            ->where('name', 'not like', '%nhập kho%')
                            ->where('name', 'not like', '%lệnh sản xuất%');
                    });
            })
            ->pluck('id')
            ->all();

        $deletedCount = 0;
        foreach (array_chunk($targetIds, 200) as $chunk) {
            DB::transaction(function () use ($chunk, &$deletedCount) {
                $deletedCount += DB::table('customers')->whereIn('id', $chunk)->delete();
            });
        }

        Log::info('Migration delete_customers_with_zero_debt_and_zero_payments completed', [
            'matched_ids'   => count($targetIds),
            'deleted_count' => $deletedCount,
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // One-way cleanup migration; deleted zero-debt/zero-payment customer rows cannot be auto-restored.
    }
};
