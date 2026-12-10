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
        Schema::create('customer_debt_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->date('snapshot_date')->index()->comment('Ngày chốt công nợ đối soát (VD: 2026-11-30)');
            $table->decimal('snapshot_debt', 15, 2)->default(0)->comment('Công nợ chốt tại ngày đối soát từ Excel');
            $table->decimal('pm_debt_at_import', 15, 2)->nullable()->comment('Công nợ hiện tại trên PM tại thời điểm import');
            $table->string('customer_code_snapshot', 100)->nullable();
            $table->string('market_group_name_snapshot', 150)->nullable();
            $table->string('source_file', 255)->nullable();
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->unique(['customer_id', 'snapshot_date'], 'cust_debt_snapshot_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_debt_snapshots');
    }
};
