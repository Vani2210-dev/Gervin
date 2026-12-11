<?php

namespace App\Console\Commands;

use App\Services\CustomerDebtImportService;
use Illuminate\Console\Command;

class ApplySnapshotDebtToInactiveCustomers extends Command
{
    protected $signature = 'customers:apply-snapshot-debt {date=2026-11-30} {--dry-run : Chỉ xem trước kết quả, không ghi vào DB}';

    protected $description = 'Chuyển công nợ hiện tại về công nợ chốt ngày cho các khách hàng chưa phát sinh đơn hàng hoặc thanh toán sau ngày chốt.';

    public function handle(CustomerDebtImportService $importService): int
    {
        $date = (string) $this->argument('date');
        $dryRun = (bool) $this->option('dry-run');

        $stats = $importService->applySnapshotDebtToInactiveCustomers($date, $dryRun);

        $this->info(($dryRun ? '[DRY-RUN] ' : '') . "Ngày chốt: {$stats['snapshot_date']}");
        $this->line(" - Tổng snapshot tìm thấy: {$stats['snapshots_found']}");
        $this->line(" - Đủ điều kiện (chưa phát sinh đơn/thanh toán sau chốt): {$stats['eligible']}");
        $this->line(" - Đã khớp sẵn: {$stats['already_matched']}");
        $this->line(" - Bỏ qua (có phát sinh đơn/thanh toán sau chốt): {$stats['skipped_has_activity']}");
        $this->line(" - Số KH " . ($dryRun ? 'sẽ cập nhật' : 'đã cập nhật') . ": {$stats['updated']}");

        return self::SUCCESS;
    }
}
