<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('qr_damage_reports')) {
            return;
        }

        Schema::create('qr_damage_reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->string('order_code', 100)->nullable()->index();
            $table->string('product_code', 150)->nullable()->index();
            $table->string('process_step', 50)->nullable()->index();
            $table->string('issue_type', 50)->default('torn')->index();
            $table->text('note')->nullable();
            $table->json('photos')->nullable();
            $table->unsignedBigInteger('reported_by')->nullable()->index();
            $table->string('reporter_name', 255)->nullable();
            $table->string('status', 30)->default('pending')->index();
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->text('resolution_note')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('qr_damage_reports');
    }
};
