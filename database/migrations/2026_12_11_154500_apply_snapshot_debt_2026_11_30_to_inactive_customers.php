<?php

use App\Services\CustomerDebtImportService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(CustomerDebtImportService::class)->applySnapshotDebtToInactiveCustomers('2026-11-30');
    }

    public function down(): void
    {
        // Đồng bộ công nợ 1 chiều theo yêu cầu nghiệp vụ; không tự động hoàn tác.
    }
};
