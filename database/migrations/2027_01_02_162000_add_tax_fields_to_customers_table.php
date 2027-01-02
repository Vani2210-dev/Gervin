<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            if (!Schema::hasColumn('customers', 'tax_code')) {
                $table->string('tax_code', 32)->nullable()->after('ward');
            }
            if (!Schema::hasColumn('customers', 'tax_company_name')) {
                $table->string('tax_company_name', 255)->nullable()->after('tax_code');
            }
            if (!Schema::hasColumn('customers', 'tax_address')) {
                $table->string('tax_address', 500)->nullable()->after('tax_company_name');
            }
            if (!Schema::hasColumn('customers', 'tax_email')) {
                $table->string('tax_email', 255)->nullable()->after('tax_address');
            }
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            foreach (['tax_email', 'tax_address', 'tax_company_name', 'tax_code'] as $col) {
                if (Schema::hasColumn('customers', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
