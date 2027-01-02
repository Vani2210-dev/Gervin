<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tax_products')) {
            Schema::create('tax_products', function (Blueprint $table) {
                $table->id();
                $table->string('code', 100)->unique();
                $table->string('nature', 100)->default('Hàng hóa');
                $table->string('name', 500);
                $table->string('unit_name', 64)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_products');
    }
};
