<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_market_group', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('market_group_id')->constrained('market_groups')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['customer_id', 'market_group_id'], 'cust_mg_unique');
            $table->index('market_group_id', 'cust_mg_group_idx');
        });

        // Đồng bộ dữ liệu nhóm hiện có từ cột customers.market_group_id sang bảng trung gian
        $rows = DB::table('customers')
            ->whereNotNull('market_group_id')
            ->get(['id', 'market_group_id']);

        $now = now();
        $inserts = [];
        foreach ($rows as $row) {
            $inserts[] = [
                'customer_id'     => $row->id,
                'market_group_id' => $row->market_group_id,
                'created_at'      => $now,
                'updated_at'      => $now,
            ];
        }

        foreach (array_chunk($inserts, 500) as $chunk) {
            DB::table('customer_market_group')->insertOrIgnore($chunk);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_market_group');
    }
};
