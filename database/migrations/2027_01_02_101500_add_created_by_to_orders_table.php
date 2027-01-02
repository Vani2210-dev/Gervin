<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('orders', 'created_by')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->foreignId('created_by')
                    ->nullable()
                    ->after('customer_name')
                    ->constrained('users')
                    ->nullOnDelete();
            });
        }

        // Backfill người tạo đơn từ lịch sử thông báo order_created (nếu có)
        if (Schema::hasTable('system_notifications') && Schema::hasTable('users')) {
            $validUserIds = DB::table('users')->pluck('id')->flip()->all();
            $bySender = [];

            DB::table('system_notifications')
                ->where('type', 'order_created')
                ->whereNotNull('sender_id')
                ->orderBy('id')
                ->select(['id', 'sender_id', 'data'])
                ->chunkById(500, function ($rows) use (&$bySender, $validUserIds) {
                    foreach ($rows as $row) {
                        $senderId = (int) $row->sender_id;
                        if (!isset($validUserIds[$senderId])) {
                            continue;
                        }
                        $data = is_string($row->data) ? json_decode($row->data, true) : (is_array($row->data) ? $row->data : []);
                        $orderId = isset($data['order_id']) ? (int) $data['order_id'] : 0;
                        if ($orderId > 0) {
                            $bySender[$senderId][] = $orderId;
                        }
                    }
                });

            foreach ($bySender as $senderId => $orderIds) {
                foreach (array_chunk(array_values(array_unique($orderIds)), 500) as $chunk) {
                    DB::table('orders')
                        ->whereIn('id', $chunk)
                        ->whereNull('created_by')
                        ->update(['created_by' => $senderId]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('orders', 'created_by')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropConstrainedForeignId('created_by');
            });
        }
    }
};
