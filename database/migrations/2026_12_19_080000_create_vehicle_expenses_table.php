<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('vehicle_expenses')) {
            Schema::create('vehicle_expenses', function (Blueprint $table) {
                $table->id();
                $table->date('expense_date')->index();
                $table->string('category', 80)->default('Trả tiền xe / Ship')->index();
                $table->string('customer_code', 50)->nullable();
                $table->string('customer_name', 255)->nullable();
                $table->string('address', 255)->nullable();
                $table->string('content', 500);
                $table->string('order_code', 255)->nullable();
                $table->double('amount')->default(0);
                $table->string('carrier_name', 191)->nullable();
                $table->integer('package_count')->nullable();
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('created_by')->nullable()->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_expenses');
    }
};
