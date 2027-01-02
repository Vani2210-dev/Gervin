<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('electronic_invoices')) {
            Schema::create('electronic_invoices', function (Blueprint $table) {
                $table->id();
                $table->json('accounting_voucher_ids')->nullable();
                $table->json('order_ids')->nullable();
                $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
                $table->string('mode', 16)->default('tpt'); // tpt | mpt
                $table->string('transaction_uuid', 64)->unique();
                $table->string('supplier_tax_code', 32)->nullable();
                $table->string('invoice_type', 16)->default('1');
                $table->string('template_code', 32)->nullable();
                $table->string('invoice_series', 32)->nullable();
                $table->string('invoice_no', 64)->nullable()->index();
                $table->string('reservation_code', 64)->nullable();
                $table->string('code_of_tax', 128)->nullable();
                $table->string('buyer_name', 255)->nullable();
                $table->string('buyer_legal_name', 255)->nullable();
                $table->string('buyer_tax_code', 64)->nullable();
                $table->string('buyer_address', 500)->nullable();
                $table->string('buyer_email', 255)->nullable();
                $table->string('buyer_phone', 64)->nullable();
                $table->string('payment_method_name', 64)->default('TM/CK');
                $table->boolean('payment_status')->default(true);
                $table->decimal('vat_percent', 5, 2)->default(10.00);
                $table->decimal('source_orders_total', 18, 2)->default(0);
                $table->decimal('source_vouchers_total', 18, 2)->default(0);
                $table->decimal('target_total_with_tax', 18, 2)->default(0);
                $table->decimal('total_without_tax', 18, 2)->default(0);
                $table->decimal('tax_amount', 18, 2)->default(0);
                $table->decimal('total_with_tax', 18, 2)->default(0);
                $table->json('items_payload')->nullable();
                $table->longText('request_payload')->nullable();
                $table->longText('response_payload')->nullable();
                $table->string('status', 32)->default('draft')->index(); // draft | issued | cancelled | failed
                $table->text('error_message')->nullable();
                $table->timestamp('issued_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $perms = ['view invoice', 'issue invoice'];
        $adminRole = Role::where('name', 'Admin')->where('guard_name', 'web')->first();

        foreach ($perms as $name) {
            $perm = Permission::firstOrCreate([
                'name' => $name,
                'guard_name' => 'web',
            ]);
            if ($adminRole && !$adminRole->hasPermissionTo($perm)) {
                $adminRole->givePermissionTo($perm);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['view invoice', 'issue invoice'] as $name) {
            $perm = Permission::where('name', $name)->where('guard_name', 'web')->first();
            if ($perm) {
                $perm->delete();
            }
        }

        Schema::dropIfExists('electronic_invoices');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
