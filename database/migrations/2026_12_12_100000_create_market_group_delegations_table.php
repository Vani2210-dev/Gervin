<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_group_delegations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('acting_market_group_id')->constrained('market_groups')->cascadeOnDelete();
            $table->foreignId('target_market_group_id')->constrained('market_groups')->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->boolean('is_active')->default(true);
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['acting_market_group_id', 'is_active', 'starts_at', 'ends_at'], 'mg_delegation_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_group_delegations');
    }
};
