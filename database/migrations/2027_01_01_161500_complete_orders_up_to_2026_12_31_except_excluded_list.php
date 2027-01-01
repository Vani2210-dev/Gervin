<?php

use App\Models\User;
use App\Services\OrderCompletionService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cutoff date matching UI modal "Hoàn thành đơn từ ngày trở xuống" (31/12/2026).
     */
    private const CUTOFF_DATE = '2026-12-31';

    /**
     * Danh sách mã đơn giữ lại chưa hoàn thành (không tự động chốt khi chạy migrate).
     */
    private const EXCLUDED_ORDER_SUFFIXES = [
        '5953-2',
        '6905-1',
        '7008-1',
        '7120-3',
        '7159-1',
        '7185-1',
        '7186-1',
        '7217-2',
        '7253-1',
        '7253-2',
        '7253-3',
        '7259-1',
        '7268-1',
        '7341-1',
        '7357-1',
        '7377',
        '7382',
        '7386',
        '7391',
        '7392',
        '7393',
        '7396',
        '7397',
        '7399',
        '7400',
        '7401',
        '7403',
        '7404',
        '7405',
        '7407',
        '7410',
        '7411',
        '7412',
        '7414',
        '7415',
        '7416',
        '7417',
        '7418',
        '7419',
        '7420',
        '7421',
        '7424',
        '7425',
        '7426',
        '7428',
        '7429',
        '7430',
        '7433',
        '7435',
        '7436',
        '7437',
        '7438',
        '7439',
        '7441',
        '7442',
        '7443',
        '7444',
        '7445',
        '7446',
    ];

    /**
     * Build normalized excluded order_code list (supports both "26.XXXX" and bare "XXXX", plus ".NK").
     *
     * @return array<int, string>
     */
    private function buildExcludedOrderCodes(): array
    {
        $codes = [];
        foreach (self::EXCLUDED_ORDER_SUFFIXES as $suffix) {
            $clean = strtolower(trim($suffix));
            if ($clean === '') {
                continue;
            }
            $codes[] = $clean;
            $codes[] = $clean . '.nk';
            if (! str_starts_with($clean, '26.')) {
                $codes[] = '26.' . $clean;
                $codes[] = '26.' . $clean . '.nk';
            }
        }

        return array_values(array_unique($codes));
    }

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('orders')) {
            return;
        }

        @set_time_limit(0);

        /** @var OrderCompletionService $completionService */
        $completionService = app(OrderCompletionService::class);
        $excludedCodes = $this->buildExcludedOrderCodes();

        $actor = null;
        if (Schema::hasTable('users')) {
            $actor = User::whereHas('roles', function ($q) {
                $q->where('name', 'Admin');
            })->orderBy('id')->first() ?? User::orderBy('id')->first();
        }

        $actorId = $actor?->id;
        $actorName = $actor?->name ?? 'Hệ thống';
        $completedAt = now();

        $baseQuery = $completionService->buildCutoffQuery(self::CUTOFF_DATE, null)
            ->where(function ($q) use ($excludedCodes) {
                $q->whereNull('order_code')
                    ->orWhereNotIn(DB::raw('LOWER(TRIM(order_code))'), $excludedCodes);
            });

        $completedCount = 0;
        $createdCodes = 0;
        $updatedCodes = 0;
        $createdPackages = 0;
        $completedPackages = 0;

        $baseQuery->orderBy('id')->chunkById(50, function ($orders) use (
            $completionService,
            $actorId,
            $actorName,
            $completedAt,
            &$completedCount,
            &$createdCodes,
            &$updatedCodes,
            &$createdPackages,
            &$completedPackages
        ) {
            foreach ($orders as $order) {
                $res = $completionService->forceCompleteOrder($order, $actorId, $actorName, $completedAt);
                if (empty($res['skipped'])) {
                    $completedCount++;
                    $createdCodes += (int) ($res['created_codes'] ?? 0);
                    $updatedCodes += (int) ($res['updated_codes'] ?? 0);
                    $createdPackages += (int) ($res['created_packages'] ?? 0);
                    $completedPackages += (int) ($res['completed_packages'] ?? 0);
                }
            }
        });

        Log::info('Migration complete_orders_up_to_2026_12_31_except_excluded_list finished', [
            'cutoff_date'        => self::CUTOFF_DATE,
            'excluded_suffixes'  => count(self::EXCLUDED_ORDER_SUFFIXES),
            'orders_completed'   => $completedCount,
            'created_codes'      => $createdCodes,
            'updated_codes'      => $updatedCodes,
            'created_packages'   => $createdPackages,
            'completed_packages' => $completedPackages,
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // One-way bulk completion data migration; reverting would discard newly generated QR/packing records.
    }
};
