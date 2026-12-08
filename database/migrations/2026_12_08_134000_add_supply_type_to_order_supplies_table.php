<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_supplies', function (Blueprint $table) {
            if (!Schema::hasColumn('order_supplies', 'supply_type')) {
                $table->string('supply_type', 30)->nullable()->after('order_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('order_supplies', function (Blueprint $table) {
            if (Schema::hasColumn('order_supplies', 'supply_type')) {
                $table->dropColumn('supply_type');
            }
        });
    }
};
