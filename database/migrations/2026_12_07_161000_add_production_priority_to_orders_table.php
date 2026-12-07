<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'production_priority')) {
                $table->unsignedBigInteger('production_priority')->default(0)->after('status')->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'production_priority')) {
                $table->dropIndex(['production_priority']);
                $table->dropColumn('production_priority');
            }
        });
    }
};
