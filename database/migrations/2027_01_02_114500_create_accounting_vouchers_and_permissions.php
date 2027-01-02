<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('accounting_vouchers')) {
            Schema::create('accounting_vouchers', function (Blueprint $table) {
                $table->id();
                $table->date('accounting_date')->nullable()->index();
                $table->string('voucher_code', 64)->nullable()->index();
                $table->text('description')->nullable();
                $table->string('object_code', 64)->nullable()->index();
                $table->string('object_name', 255)->nullable();
                $table->string('address', 500)->nullable();
                $table->double('amount')->default(0);
                $table->string('bank_account', 120)->nullable()->index();
                $table->string('nhanh_voucher_code', 100)->nullable();
                $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
                $table->string('import_batch', 64)->nullable()->index();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $perms = [
            'view accounting',
            'add accounting',
            'edit accounting',
            'delete accounting',
        ];

        $adminRole = Role::where('name', 'Admin')->first();
        foreach ($perms as $name) {
            $perm = Permission::firstOrCreate([
                'name' => $name,
                'guard_name' => 'web',
            ]);
            if ($adminRole && !$adminRole->hasPermissionTo($name)) {
                $adminRole->givePermissionTo($perm);
            }
        }
    }

    public function down(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        Permission::whereIn('name', [
            'view accounting',
            'add accounting',
            'edit accounting',
            'delete accounting',
        ])->delete();

        Schema::dropIfExists('accounting_vouchers');
    }
};
