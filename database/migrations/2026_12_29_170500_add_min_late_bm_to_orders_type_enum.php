<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::statement("ALTER TABLE orders MODIFY COLUMN type ENUM('acrylic', 'min_late', 'min_late_bm', 'glass', 'Flywood', 'lic', 'service') NULL;");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement("UPDATE orders SET type = 'min_late' WHERE type = 'min_late_bm';");
        DB::statement("ALTER TABLE orders MODIFY COLUMN type ENUM('acrylic', 'min_late', 'glass', 'Flywood', 'lic', 'service') NULL;");
    }
};
