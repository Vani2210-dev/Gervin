<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerDebtSnapshot;
use App\Models\CustomerPayment;
use App\Models\MarketGroup;
use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class CustomerDebtImportService
{
    /**
     * Import khách hàng và công nợ chốt đến ngày ($snapshotDate) từ file Excel/CSV.
     * Mặc định giữ nguyên customers.debt của khách hàng đã tồn tại, trừ khi bật `sync_existing_debt`.
     */
    public function importFromFile(UploadedFile $file, string $snapshotDate, array $options = []): array
    {
        $snapshotDate = Carbon::parse($snapshotDate)->format('Y-m-d');
        $initNewCustomerDebt = (bool) ($options['init_new_customer_debt'] ?? true);
        $updateExistingInfo = (bool) ($options['update_existing_info'] ?? true);
        $syncExistingDebt = (bool) ($options['sync_existing_debt'] ?? false);
        $resetMissingCustomersDebt = (bool) ($options['reset_missing_customers_debt'] ?? false);
        $userId = $options['user_id'] ?? auth()->id();
        $note = isset($options['note']) ? trim((string) $options['note']) : null;
        $originalName = $file->getClientOriginalName();

        $spreadsheet = $this->loadSpreadsheetSlim($file->getRealPath());
        [$sheet, $headerRow, $colMap, $debtLimitCol] = $this->detectTargetSheetAndColumns($spreadsheet);

        if (!$sheet) {
            throw new \RuntimeException('Không tìm thấy sheet dữ liệu hợp lệ trong file Excel.');
        }

        $rows = $this->extractRows($sheet, $headerRow, $colMap, $debtLimitCol);
        if (empty($rows)) {
            throw new \RuntimeException('Không tìm thấy dòng khách hàng hợp lệ nào (cần có ít nhất Mã KH và Tên KH).');
        }

        $stats = [
            'snapshot_date'          => $snapshotDate,
            'sheet_title'            => $sheet->getTitle(),
            'total_rows_read'        => count($rows),
            'created'                => 0,
            'updated'                => 0,
            'debt_synced'            => 0,
            'snapshots_saved'        => 0,
            'groups_created'         => 0,
            'total_snapshot_debt'    => 0.0,
            'extra_customers_count'  => 0,
            'extra_debt_at_snapshot' => 0.0,
            'extra_customers'        => [],
            'extra_debt_synced'      => 0,
            'duplicate_code_count'   => 0,
        ];

        $customersToSyncDaily = [];

        DB::transaction(function () use (
            $rows,
            $snapshotDate,
            $initNewCustomerDebt,
            $updateExistingInfo,
            $syncExistingDebt,
            $resetMissingCustomersDebt,
            $userId,
            $note,
            $originalName,
            &$stats,
            &$customersToSyncDaily
        ) {
            // 1. Preload nhóm thị trường
            $groupLookup = $this->buildMarketGroupLookup();

            // 2. Preload khách hàng hiện có theo LOWER(TRIM(customer_code)) và phát hiện mã trùng
            $existingByCode = [];
            $duplicatesByCode = [];
            foreach (Customer::orderBy('id')->get() as $cust) {
                $k = $this->normalizeCodeKey((string) $cust->customer_code);
                if ($k !== '') {
                    if (isset($existingByCode[$k])) {
                        $duplicatesByCode[$k][] = $cust;
                    } else {
                        $existingByCode[$k] = $cust;
                    }
                }
            }
            $stats['duplicate_code_count'] = array_sum(array_map('count', $duplicatesByCode));

            // Nếu bật đồng bộ công nợ cho KH đã có: batch-load phát sinh sau ngày chốt 1 lần
            $ordersAfterByCust = [];
            $paymentsAfterByCust = [];
            if ($syncExistingDebt && !empty($existingByCode)) {
                $matchedIds = [];
                foreach ($rows as $r) {
                    $ck = $this->normalizeCodeKey($r['code']);
                    if ($ck !== '' && isset($existingByCode[$ck])) {
                        $matchedIds[] = (int) $existingByCode[$ck]->id;
                    }
                }
                [$ordersAfterByCust, $paymentsAfterByCust] = $this->loadAfterSnapshotTotals($matchedIds, $snapshotDate);
            }

            $importedCustomerIds = [];

            foreach ($rows as $row) {
                $code = $row['code'];
                $codeKey = $this->normalizeCodeKey($code);
                if ($codeKey === '') {
                    continue;
                }

                $name = $row['name'];
                $rawGroup = $row['group'];
                $snapshotDebt = (float) $row['debt'];
                $debtLimit = $row['debt_limit'];

                $marketGroupIds = [];
                if ($rawGroup !== '') {
                    [$marketGroupIds, $createdGroups] = $this->resolveOrCreateMarketGroups($rawGroup, $groupLookup);
                    $stats['groups_created'] += $createdGroups;
                }
                $primaryGroupId = $marketGroupIds[0] ?? null;

                if (isset($existingByCode[$codeKey])) {
                    /** @var Customer $customer */
                    $customer = $existingByCode[$codeKey];
                    $pmDebtBefore = (float) ($customer->debt ?? 0);

                    $updates = [];
                    if ($updateExistingInfo) {
                        if ($name !== '' && $customer->name !== $name) {
                            $updates['name'] = $name;
                        }
                        if ($debtLimit !== null && (float) $customer->debt_limit !== (float) $debtLimit) {
                            $updates['debt_limit'] = (float) $debtLimit;
                        }
                    }

                    $debtChanged = false;
                    if ($syncExistingDebt) {
                        $ordersAfter = (float) ($ordersAfterByCust[$customer->id] ?? 0.0);
                        $paymentsAfter = (float) ($paymentsAfterByCust[$customer->id] ?? 0.0);
                        $targetCurrentDebt = round($snapshotDebt + $ordersAfter - $paymentsAfter, 0);
                        if (abs($pmDebtBefore - $targetCurrentDebt) >= 1) {
                            $updates['debt'] = $targetCurrentDebt;
                            $debtChanged = true;
                        }
                    }

                    if (!empty($updates)) {
                        $customer->update($updates);
                    }

                    if ($debtChanged) {
                        $customersToSyncDaily[(int) $customer->id] = $customer;
                        $stats['debt_synced']++;
                    }

                    if (!empty($marketGroupIds)) {
                        $customer->syncMarketGroups($marketGroupIds, $updateExistingInfo);
                    }

                    $pmDebtAfter = (float) ($customer->debt ?? 0);
                    $stats['updated']++;
                } else {
                    $initialDebt = $initNewCustomerDebt ? $snapshotDebt : 0.0;
                    $customer = Customer::create([
                        'customer_code'            => $code,
                        'name'                     => $name,
                        'status'                   => 'Đang đặt hàng',
                        'debt'                     => $initialDebt,
                        'debt_limit'               => $debtLimit ?? 0.0,
                        'is_retail'                => false,
                        'is_special'               => false,
                        'default_discount_percent' => 0,
                        'market_group_id'          => $primaryGroupId,
                    ]);

                    if (!empty($marketGroupIds)) {
                        $customer->syncMarketGroups($marketGroupIds, true);
                    }

                    $existingByCode[$codeKey] = $customer;
                    $pmDebtAfter = (float) $customer->debt;
                    $stats['created']++;
                }

                CustomerDebtSnapshot::updateOrCreate(
                    [
                        'customer_id'   => $customer->id,
                        'snapshot_date' => $snapshotDate,
                    ],
                    [
                        'snapshot_debt'              => $snapshotDebt,
                        'pm_debt_at_import'          => $pmDebtAfter,
                        'customer_code_snapshot'     => $code,
                        'market_group_name_snapshot' => $rawGroup !== '' ? $rawGroup : ($customer->marketGroup?->name ?? null),
                        'source_file'                => $originalName,
                        'imported_by'                => $userId,
                        'note'                       => $note ?: null,
                    ]
                );

                $stats['snapshots_saved']++;
                $stats['total_snapshot_debt'] += $snapshotDebt;
                $importedCustomerIds[(int) $customer->id] = true;
            }

            // Kiểm tra các khách hàng trên PM KHÔNG có trong file Excel (bao gồm bản ghi trùng mã hoặc khách dư)
            $unmatchedCustomers = Customer::when(!empty($importedCustomerIds), function ($q) use ($importedCustomerIds) {
                $q->whereNotIn('id', array_keys($importedCustomerIds));
            })->get();

            if ($unmatchedCustomers->isNotEmpty()) {
                $unmatchedIds = $unmatchedCustomers->pluck('id')->all();
                $unmatchedDebts = $unmatchedCustomers->pluck('debt', 'id')->all();
                $reconcileExtra = $this->getReconciliationMap($unmatchedIds, $unmatchedDebts, $snapshotDate);

                foreach ($unmatchedCustomers as $extraCust) {
                    $rec = $reconcileExtra[$extraCust->id] ?? null;
                    $debtAtSnap = (float) ($rec['pm_debt_at_snapshot'] ?? ($extraCust->debt ?? 0));
                    if (abs($debtAtSnap) < 1) {
                        continue;
                    }

                    $stats['extra_customers_count']++;
                    $stats['extra_debt_at_snapshot'] += $debtAtSnap;
                    $stats['extra_customers'][] = [
                        'id'                    => (int) $extraCust->id,
                        'customer_code'         => $extraCust->customer_code,
                        'name'                  => $extraCust->name,
                        'pm_debt_at_snapshot'   => $debtAtSnap,
                        'current_debt'          => (float) ($extraCust->debt ?? 0),
                    ];

                    if ($syncExistingDebt && $resetMissingCustomersDebt) {
                        $ordersAfter = (float) ($rec['orders_after'] ?? 0);
                        $paymentsAfter = (float) ($rec['payments_after'] ?? 0);
                        $targetDebt = round(0 + $ordersAfter - $paymentsAfter, 0);
                        if (abs((float) ($extraCust->debt ?? 0) - $targetDebt) >= 1) {
                            $extraCust->update(['debt' => $targetDebt]);
                            $customersToSyncDaily[(int) $extraCust->id] = $extraCust;
                            $stats['extra_debt_synced']++;
                        }
                    }
                }
            }
        });

        foreach ($customersToSyncDaily as $cust) {
            CustomerDebtService::syncCustomerDailyDebts($cust);
        }

        return $stats;
    }

    /**
     * Batch-query tổng tiền đơn hàng và tổng thanh toán phát sinh SAU ngày chốt ($snapshotDate).
     *
     * @return array{0: array<int, float>, 1: array<int, float>}
     */
    private function loadAfterSnapshotTotals(array $customerIds, string $snapshotDate): array
    {
        $customerIds = array_values(array_unique(array_filter(array_map('intval', $customerIds))));
        if (empty($customerIds)) {
            return [[], []];
        }

        $cutoffEnd = $snapshotDate . ' 23:59:59';

        $ordersAfterRows = Order::whereIn('customer_id', $customerIds)
            ->whereNotNhapKho()
            ->whereNotIn('status', ['draft', 'cancelled'])
            ->where(function ($q) {
                $q->whereNull('board_return_status')
                  ->orWhere('board_return_status', '!=', 'returned');
            })
            ->whereRaw('COALESCE(order_date, created_at) > ?', [$cutoffEnd])
            ->get(['customer_id', 'total_amount']);

        $ordersAfterByCust = [];
        foreach ($ordersAfterRows as $o) {
            $cid = (int) $o->customer_id;
            $ordersAfterByCust[$cid] = ($ordersAfterByCust[$cid] ?? 0.0) + (float) round($o->total_amount ?? 0, -3);
        }

        $paymentsAfterRows = CustomerPayment::whereIn('customer_id', $customerIds)
            ->whereRaw('DATE(COALESCE(payment_date, created_at)) > ?', [$snapshotDate])
            ->selectRaw('customer_id, SUM(amount) as total_paid')
            ->groupBy('customer_id')
            ->get();

        $paymentsAfterByCust = [];
        foreach ($paymentsAfterRows as $p) {
            $paymentsAfterByCust[(int) $p->customer_id] = (float) ($p->total_paid ?? 0);
        }

        return [$ordersAfterByCust, $paymentsAfterByCust];
    }

    /**
     * Tính toán dữ liệu đối soát công nợ chốt tại $snapshotDate cho tập khách hàng.
     * Batch query toàn bộ đơn sau ngày chốt & thanh toán sau ngày chốt để tránh N+1.
     */
    public function getReconciliationMap(array $customerIds, array $currentDebtsByCustomerId, string $snapshotDate): array
    {
        $customerIds = array_values(array_unique(array_filter($customerIds)));
        if (empty($customerIds)) {
            return [];
        }

        $snapshotDate = Carbon::parse($snapshotDate)->format('Y-m-d');

        $snapshots = CustomerDebtSnapshot::whereIn('customer_id', $customerIds)
            ->whereDate('snapshot_date', $snapshotDate)
            ->get()
            ->keyBy('customer_id');

        [$ordersAfterByCust, $paymentsAfterByCust] = $this->loadAfterSnapshotTotals($customerIds, $snapshotDate);

        $result = [];
        foreach ($customerIds as $cid) {
            $cid = (int) $cid;
            $snap = $snapshots->get($cid);
            $currentDebt = (float) ($currentDebtsByCustomerId[$cid] ?? 0);
            $ordersAfter = (float) ($ordersAfterByCust[$cid] ?? 0);
            $paymentsAfter = (float) ($paymentsAfterByCust[$cid] ?? 0);

            // Công nợ phần mềm lùi về tại cuối ngày chốt = Nợ hiện tại - Đơn phát sinh sau + TT sau
            $pmDebtAtSnapshot = round($currentDebt - $ordersAfter + $paymentsAfter, 0);

            if ($snap) {
                $snapshotDebt = round((float) $snap->snapshot_debt, 0);
                $expectedCurrentDebt = round($snapshotDebt + $ordersAfter - $paymentsAfter, 0);
                $diff = round($pmDebtAtSnapshot - $snapshotDebt, 0);
                $isMatched = abs($diff) < 1;
            } else {
                $snapshotDebt = null;
                $expectedCurrentDebt = null;
                $diff = null;
                $isMatched = null;
            }

            $result[$cid] = [
                'snapshot'              => $snap,
                'snapshot_date'         => $snapshotDate,
                'snapshot_debt'         => $snapshotDebt,
                'orders_after'          => $ordersAfter,
                'payments_after'        => $paymentsAfter,
                'current_debt'          => $currentDebt,
                'pm_debt_at_snapshot'   => $pmDebtAtSnapshot,
                'expected_current_debt' => $expectedCurrentDebt,
                'diff'                  => $diff,
                'is_matched'            => $isMatched,
            ];
        }

        return $result;
    }

    /**
     * Lọc danh sách customer_id trong tập phạm vi hiện tại theo trạng thái đối soát ('diff' | 'matched').
     */
    public function getFilteredCustomerIdsForReconcile(array $scopedCustomerDebts, string $snapshotDate, string $mode): array
    {
        if (empty($scopedCustomerDebts)) {
            return [];
        }

        $reconcileMap = $this->getReconciliationMap(
            array_keys($scopedCustomerDebts),
            $scopedCustomerDebts,
            $snapshotDate
        );

        $matchedIds = [];
        foreach ($reconcileMap as $cid => $rec) {
            if ($rec['snapshot'] === null) {
                continue;
            }
            if ($mode === 'diff' && !$rec['is_matched']) {
                $matchedIds[] = $cid;
            } elseif ($mode === 'matched' && $rec['is_matched']) {
                $matchedIds[] = $cid;
            }
        }

        return $matchedIds;
    }

    private function loadSpreadsheetSlim(string $filePath): Spreadsheet
    {
        $reader = IOFactory::createReaderForFile($filePath);
        if (method_exists($reader, 'setReadDataOnly')) {
            $reader->setReadDataOnly(true);
        }
        if (method_exists($reader, 'setReadFilter')) {
            $allowedCols = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'BR'];
            $reader->setReadFilter(new class($allowedCols) implements IReadFilter {
                public function __construct(private array $cols) {}
                public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
                {
                    return in_array($columnAddress, $this->cols, true);
                }
            });
        }

        return $reader->load($filePath);
    }

    private function detectTargetSheetAndColumns(Spreadsheet $spreadsheet): array
    {
        $bestScore = -1;
        $bestSheet = null;
        $bestHeaderRow = 1;
        $bestColMap = [];
        $bestDebtLimitCol = null;

        foreach ($spreadsheet->getAllSheets() as $sheet) {
            $maxRow = min(15, $sheet->getHighestRow());
            for ($r = 1; $r <= $maxRow; $r++) {
                $colMap = [];
                $debtLimitCol = null;
                $score = 0;

                for ($c = 1; $c <= 10; $c++) {
                    $letter = Coordinate::stringFromColumnIndex($c);
                    $rawVal = (string) $sheet->getCell($letter . $r)->getValue();
                    $norm = $this->normalizeHeader($rawVal);
                    if ($norm === '') {
                        continue;
                    }

                    if (!isset($colMap['code']) && (str_contains($norm, 'ma kh') || str_contains($norm, 'customer_code') || str_contains($norm, 'ma khach'))) {
                        $colMap['code'] = $letter;
                        $score += 3;
                    } elseif (!isset($colMap['name']) && (str_contains($norm, 'ten kh') || str_contains($norm, 'ten khach') || str_contains($norm, 'customer_name'))) {
                        $colMap['name'] = $letter;
                        $score += 3;
                    } elseif (!isset($colMap['group']) && (str_contains($norm, 'nhom kh') || str_contains($norm, 'nhom thi truong') || $norm === 'nhom')) {
                        $colMap['group'] = $letter;
                        $score += 2;
                    } elseif (!isset($colMap['debt']) && (str_contains($norm, 'cong no') || str_contains($norm, 'du no') || $norm === 'debt')) {
                        $colMap['debt'] = $letter;
                        $score += 2;
                    } elseif ($debtLimitCol === null && (str_contains($norm, 'dinh muc') || str_contains($norm, 'han muc') || str_contains($norm, 'debt_limit'))) {
                        $debtLimitCol = $letter;
                        $score += 1;
                    }
                }

                if (isset($colMap['code'], $colMap['name']) && $score > $bestScore) {
                    $bestScore = $score;
                    $bestSheet = $sheet;
                    $bestHeaderRow = $r;
                    $bestColMap = $colMap;
                    $bestDebtLimitCol = $debtLimitCol;
                }
            }
        }

        if ($bestSheet !== null) {
            if (!isset($bestColMap['group'])) {
                $bestColMap['group'] = 'C';
            }
            if (!isset($bestColMap['debt'])) {
                $bestColMap['debt'] = 'D';
            }
            return [$bestSheet, $bestHeaderRow, $bestColMap, $bestDebtLimitCol];
        }

        // Fallback cho sheet "Theo dõi CN hàng ngày tháng" hoặc file không có dòng tiêu đề chuẩn
        $fallbackSheet = $spreadsheet->getSheetByName('Theo dõi CN hàng ngày tháng')
            ?? $spreadsheet->getSheet(0);

        $debtLimitCol = 'E';
        if ($fallbackSheet && $fallbackSheet->getTitle() === 'Theo dõi CN hàng ngày tháng') {
            $debtLimitCol = 'BR';
        }

        return [
            $fallbackSheet,
            1,
            [
                'code'  => 'A',
                'name'  => 'B',
                'group' => 'C',
                'debt'  => 'D',
            ],
            $debtLimitCol,
        ];
    }

    private function extractRows($sheet, int $headerRow, array $colMap, ?string $debtLimitCol): array
    {
        $maxRow = $sheet->getHighestRow();
        $rows = [];

        $codeCol = $colMap['code'] ?? 'A';
        $nameCol = $colMap['name'] ?? 'B';
        $groupCol = $colMap['group'] ?? 'C';
        $debtCol = $colMap['debt'] ?? 'D';

        for ($r = $headerRow + 1; $r <= $maxRow; $r++) {
            $code = trim((string) $sheet->getCell($codeCol . $r)->getValue());
            $name = trim((string) $sheet->getCell($nameCol . $r)->getValue());
            $group = trim((string) $sheet->getCell($groupCol . $r)->getValue());

            // Bỏ qua dòng trống, dòng tiêu đề nhóm / tổng cộng (thiếu Mã KH hoặc thiếu Tên KH)
            if ($code === '' || $name === '') {
                continue;
            }

            $codeHeader = $this->normalizeHeader($code);
            $nameHeader = $this->normalizeHeader($name);
            if (in_array($codeHeader, ['ma kh', 'customer_code', 'stt'], true)
                || in_array($nameHeader, ['ten kh', 'customer_name'], true)
                || str_starts_with($codeHeader, 'tong ')
                || str_starts_with($nameHeader, 'tong ')
            ) {
                continue;
            }

            $rawDebt = $sheet->getCell($debtCol . $r)->getCalculatedValue();
            if ($rawDebt === null || (is_string($rawDebt) && str_starts_with(trim($rawDebt), '='))) {
                $rawDebt = $sheet->getCell($debtCol . $r)->getValue();
            }
            $debtVal = $this->parseMoneyValue($rawDebt);

            $debtLimitVal = null;
            if ($debtLimitCol) {
                $rawLimit = $sheet->getCell($debtLimitCol . $r)->getCalculatedValue();
                if ($rawLimit !== null && $rawLimit !== '') {
                    $parsedLimit = $this->parseMoneyValue($rawLimit);
                    if ($parsedLimit >= 0) {
                        $debtLimitVal = $parsedLimit;
                    }
                }
            }

            $rows[$this->normalizeCodeKey($code)] = [
                'code'       => $code,
                'name'       => $name,
                'group'      => $group,
                'debt'       => $debtVal,
                'debt_limit' => $debtLimitVal,
            ];
        }

        return array_values($rows);
    }

    private function buildMarketGroupLookup(): array
    {
        $lookup = [];
        foreach (MarketGroup::all() as $mg) {
            $codeKey = $this->normalizeGroupToken((string) $mg->code);
            if ($codeKey !== '') {
                $lookup[$codeKey] = $mg->id;
            }
            $nameKey = $this->normalizeGroupToken((string) $mg->name);
            if ($nameKey !== '') {
                $lookup[$nameKey] = $mg->id;
            }
        }
        return $lookup;
    }

    private function resolveOrCreateMarketGroups(string $rawGroup, array &$lookup): array
    {
        $parts = preg_split('/[;,\/]+/', $rawGroup) ?: [$rawGroup];
        $groupIds = [];
        $createdCount = 0;

        foreach ($parts as $part) {
            $token = $this->normalizeGroupToken($part);
            if ($token === '') {
                continue;
            }

            if (isset($lookup[$token])) {
                $groupIds[] = $lookup[$token];
                continue;
            }

            // Tự tạo nhóm mới nếu hệ thống chưa có (VD: CT, NO XAU)
            $displayName = match ($token) {
                'NO XAU' => 'Nhóm Nợ Xấu',
                default  => 'Nhóm ' . $token,
            };

            $mg = MarketGroup::firstOrCreate(
                ['code' => $token],
                ['name' => $displayName]
            );

            if ($mg->wasRecentlyCreated) {
                $createdCount++;
            }

            $lookup[$token] = $mg->id;
            $lookup[$this->normalizeGroupToken($mg->name)] = $mg->id;
            $groupIds[] = $mg->id;
        }

        return [array_values(array_unique($groupIds)), $createdCount];
    }

    private function normalizeGroupToken(string $val): string
    {
        $ascii = $this->removeAccents(trim($val));
        $upper = mb_strtoupper(preg_replace('/\s+/', ' ', $ascii));
        $stripped = preg_replace('/^NHOM\s+/', '', $upper);
        return trim((string) $stripped);
    }

    private function normalizeHeader(string $val): string
    {
        $ascii = $this->removeAccents(trim($val));
        $lower = mb_strtolower(preg_replace('/\s+/', ' ', $ascii));
        return trim((string) $lower);
    }

    private function normalizeCodeKey(string $code): string
    {
        return mb_strtoupper(trim($code));
    }

    private function removeAccents(string $str): string
    {
        $map = [
            'à'=>'a','á'=>'a','ạ'=>'a','ả'=>'a','ã'=>'a','â'=>'a','ầ'=>'a','ấ'=>'a','ậ'=>'a','ẩ'=>'a','ẫ'=>'a','ă'=>'a','ằ'=>'a','ắ'=>'a','ặ'=>'a','ẳ'=>'a','ẵ'=>'a',
            'è'=>'e','é'=>'e','ẹ'=>'e','ẻ'=>'e','ẽ'=>'e','ê'=>'e','ề'=>'e','ế'=>'e','ệ'=>'e','ể'=>'e','ễ'=>'e',
            'ì'=>'i','í'=>'i','ị'=>'i','ỉ'=>'i','ĩ'=>'i',
            'ò'=>'o','ó'=>'o','ọ'=>'o','ỏ'=>'o','õ'=>'o','ô'=>'o','ồ'=>'o','ố'=>'o','ộ'=>'o','ổ'=>'o','ỗ'=>'o','ơ'=>'o','ờ'=>'o','ớ'=>'o','ợ'=>'o','ở'=>'o','ỡ'=>'o',
            'ù'=>'u','ú'=>'u','ụ'=>'u','ủ'=>'u','ũ'=>'u','ư'=>'u','ừ'=>'u','ứ'=>'u','ự'=>'u','ử'=>'u','ữ'=>'u',
            'ỳ'=>'y','ý'=>'y','ỵ'=>'y','ỷ'=>'y','ỹ'=>'y',
            'đ'=>'d',
            'À'=>'A','Á'=>'A','Ạ'=>'A','Ả'=>'A','Ã'=>'A','Â'=>'A','Ầ'=>'A','Ấ'=>'A','Ậ'=>'A','Ẩ'=>'A','Ẫ'=>'A','Ă'=>'A','Ằ'=>'A','Ắ'=>'A','Ặ'=>'A','Ẳ'=>'A','Ẵ'=>'A',
            'È'=>'E','É'=>'E','Ẹ'=>'E','Ẻ'=>'E','Ẽ'=>'E','Ê'=>'E','Ề'=>'E','Ế'=>'E','Ệ'=>'E','Ể'=>'E','Ễ'=>'E',
            'Ì'=>'I','Í'=>'I','Ị'=>'I','Ỉ'=>'I','Ĩ'=>'I',
            'Ò'=>'O','Ó'=>'O','Ọ'=>'O','Ỏ'=>'O','Õ'=>'O','Ô'=>'O','Ồ'=>'O','Ố'=>'O','Ộ'=>'O','Ổ'=>'O','Ỗ'=>'O','Ơ'=>'O','Ờ'=>'O','Ớ'=>'O','Ợ'=>'O','Ở'=>'O','Ỡ'=>'O',
            'Ù'=>'U','Ú'=>'U','Ụ'=>'U','Ủ'=>'U','Ũ'=>'U','Ư'=>'U','Ừ'=>'U','Ứ'=>'U','Ự'=>'U','Ử'=>'U','Ữ'=>'U',
            'Ỳ'=>'Y','Ý'=>'Y','Ỵ'=>'Y','Ỷ'=>'Y','Ỹ'=>'Y',
            'Đ'=>'D',
        ];
        return strtr($str, $map);
    }

    private function parseMoneyValue($val): float
    {
        if (is_int($val) || is_float($val)) {
            return round((float) $val, 0);
        }

        $str = trim((string) $val);
        if ($str === '' || $str === '-' || $str === '—') {
            return 0.0;
        }

        $isNegative = false;
        if (str_starts_with($str, '(') && str_ends_with($str, ')')) {
            $isNegative = true;
            $str = substr($str, 1, -1);
        } elseif (str_starts_with($str, '-')) {
            $isNegative = true;
        }

        // Bỏ ký tự tiền tệ, dấu phẩy, khoảng trắng (giữ lại số và dấu chấm thập phân nếu thực sự là số thập phân)
        $cleaned = preg_replace('/[^\d.,]/', '', $str);
        if ($cleaned === '') {
            return 0.0;
        }

        // Nếu vừa có ',' vừa có '.' hoặc chỉ có separator 3 chữ số -> xử lý hàng nghìn
        if (preg_match('/^\d{1,3}([.,]\d{3})+$/', $cleaned)) {
            $num = (float) str_replace([',', '.'], '', $cleaned);
        } else {
            // Dạng US "257,854,876.00" -> bỏ dấu ','
            $noCommas = str_replace(',', '', $cleaned);
            $num = is_numeric($noCommas) ? (float) $noCommas : (float) str_replace(['.', ','], '', $cleaned);
        }

        $num = round($num, 0);
        return $isNegative ? -$num : $num;
    }

    /**
     * Đồng bộ công nợ hiện tại (customers.debt) về công nợ chốt ($snapshotDate) đối với
     * những khách hàng chưa phát sinh đơn hàng hoặc thanh toán nào sau ngày chốt (và sau thời điểm import).
     */
    public function applySnapshotDebtToInactiveCustomers(string $snapshotDate = '2026-11-30', bool $dryRun = false): array
    {
        $snapshotDate = Carbon::parse($snapshotDate)->format('Y-m-d');
        $cutoffEnd = $snapshotDate . ' 23:59:59';

        $snapshots = CustomerDebtSnapshot::with('customer')
            ->whereDate('snapshot_date', $snapshotDate)
            ->orderBy('id', 'asc')
            ->get();

        $stats = [
            'snapshot_date'        => $snapshotDate,
            'snapshots_found'      => $snapshots->count(),
            'eligible'             => 0,
            'updated'              => 0,
            'already_matched'      => 0,
            'skipped_has_activity' => 0,
            'updated_customers'    => [],
        ];

        if ($snapshots->isEmpty()) {
            return $stats;
        }

        $customerIds = $snapshots->pluck('customer_id')->unique()->filter()->values()->all();

        $orderStatsByCust = Order::whereIn('customer_id', $customerIds)
            ->whereNotNhapKho()
            ->whereNotIn('status', ['draft', 'cancelled'])
            ->where(function ($q) {
                $q->whereNull('board_return_status')
                  ->orWhere('board_return_status', '!=', 'returned');
            })
            ->selectRaw('customer_id, MAX(COALESCE(order_date, created_at)) as max_order_dt, MAX(created_at) as max_created_at')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        $paymentStatsByCust = CustomerPayment::whereIn('customer_id', $customerIds)
            ->selectRaw('customer_id, MAX(DATE(COALESCE(payment_date, created_at))) as max_pay_date, MAX(created_at) as max_created_at')
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        foreach ($snapshots as $snap) {
            /** @var Customer|null $customer */
            $customer = $snap->customer;
            if (!$customer) {
                continue;
            }

            $cid = (int) $customer->id;
            $snapCreatedAt = $snap->created_at ? Carbon::parse($snap->created_at) : null;

            $hasOrderAfter = false;
            $oStat = $orderStatsByCust->get($cid);
            if ($oStat) {
                if ($oStat->max_order_dt && (string) $oStat->max_order_dt > $cutoffEnd) {
                    $hasOrderAfter = true;
                } elseif ($snapCreatedAt && $oStat->max_created_at && Carbon::parse($oStat->max_created_at)->gt($snapCreatedAt)) {
                    $hasOrderAfter = true;
                }
            }

            $hasPaymentAfter = false;
            $pStat = $paymentStatsByCust->get($cid);
            if ($pStat) {
                if ($pStat->max_pay_date && (string) $pStat->max_pay_date > $snapshotDate) {
                    $hasPaymentAfter = true;
                } elseif ($snapCreatedAt && $pStat->max_created_at && Carbon::parse($pStat->max_created_at)->gt($snapCreatedAt)) {
                    $hasPaymentAfter = true;
                }
            }

            if ($hasOrderAfter || $hasPaymentAfter) {
                $stats['skipped_has_activity']++;
                continue;
            }

            $stats['eligible']++;
            $targetDebt = round((float) $snap->snapshot_debt, 0);
            $currentDebt = round((float) ($customer->debt ?? 0), 0);

            if (abs($currentDebt - $targetDebt) < 1) {
                $stats['already_matched']++;
                continue;
            }

            if (!$dryRun) {
                DB::transaction(function () use ($customer, $targetDebt) {
                    $customer->update(['debt' => $targetDebt]);
                    CustomerDebtService::syncCustomerDailyDebts($customer);
                });
            }

            $stats['updated']++;
            $stats['updated_customers'][] = [
                'id'            => $customer->id,
                'customer_code' => $customer->customer_code,
                'name'          => $customer->name,
                'old_debt'      => $currentDebt,
                'new_debt'      => $targetDebt,
            ];
        }

        return $stats;
    }
}
