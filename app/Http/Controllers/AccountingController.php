<?php

namespace App\Http\Controllers;

use App\Models\AccountingVoucher;
use App\Models\Customer;
use App\Models\ElectronicInvoice;
use App\Models\MarketGroup;
use App\Support\ExcelFilterHelper;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class AccountingController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:view accounting', ['only' => ['index', 'excelValues', 'export', 'downloadSample']]);
        $this->middleware('permission:add accounting', ['only' => ['store', 'import']]);
        $this->middleware('permission:edit accounting', ['only' => ['update', 'relinkCustomers']]);
        $this->middleware('permission:delete accounting', ['only' => ['destroy', 'bulkDestroy']]);
    }

    public function index(Request $request)
    {
        $perPage = max(1, min(500, (int) $request->input('per_page', 50)));
        $search = trim((string) $request->input('search', ''));

        $baseQuery = AccountingVoucher::query();
        $this->applyIndexFilters($baseQuery, $request);

        $dateFilterData = [];
        $this->applyDateFilter($baseQuery, $request, 'accounting_date', $dateFilterData);
        $this->applyExcelFilters($baseQuery, $request);

        $startDate = $dateFilterData['start_date'];
        $endDate = $dateFilterData['end_date'];
        $dateLabel = $dateFilterData['label'];
        $dateMode = $request->input('date_mode', $dateFilterData['preset']);
        $dateVal = $request->input('date_val', '');

        $stats = (clone $baseQuery)->selectRaw("
            COUNT(*) as total_count,
            COALESCE(SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END), 0) as total_in,
            COALESCE(SUM(CASE WHEN amount < 0 THEN ABS(amount) ELSE 0 END), 0) as total_out,
            COALESCE(SUM(amount), 0) as net_amount,
            COALESCE(SUM(CASE WHEN customer_id IS NOT NULL THEN 1 ELSE 0 END), 0) as linked_count,
            COALESCE(SUM(CASE WHEN customer_id IS NOT NULL THEN amount ELSE 0 END), 0) as linked_amount,
            COALESCE(SUM(CASE WHEN customer_id IS NULL THEN 1 ELSE 0 END), 0) as unlinked_count
        ")->first();

        $totalVouchersCount = (int) ($stats->total_count ?? 0);
        $totalInSum = (float) ($stats->total_in ?? 0);
        $totalOutSum = (float) ($stats->total_out ?? 0);
        $netAmountSum = (float) ($stats->net_amount ?? 0);
        $linkedCount = (int) ($stats->linked_count ?? 0);
        $linkedAmountSum = (float) ($stats->linked_amount ?? 0);
        $unlinkedCount = (int) ($stats->unlinked_count ?? 0);

        $query = (clone $baseQuery)->with([
            'customer:id,name,customer_code,market_group_id',
            'customer.marketGroup:id,name,code',
            'customer.marketGroups:id,name,code',
            'creator:id,name',
        ]);

        $excelSort = ExcelFilterHelper::parseSort($request);
        if ($excelSort) {
            $this->applyExcelSort($query, $excelSort['col'], $excelSort['dir']);
        } else {
            $query->orderByRaw('accounting_date IS NULL ASC, accounting_date DESC')
                ->orderBy('id', 'desc');
        }

        $vouchers = $query->paginate($perPage)->withQueryString();
        $voucherInvoiceMap = $this->buildVoucherInvoiceLookup()['by_voucher_id'];

        $customers = Customer::orderBy('name')->get(['id', 'name', 'customer_code']);
        $marketGroups = MarketGroup::orderBy('name')->get(['id', 'name', 'code']);
        $bankAccounts = AccountingVoucher::whereNotNull('bank_account')
            ->whereRaw("TRIM(bank_account) != ''")
            ->selectRaw('DISTINCT TRIM(bank_account) as bank_account')
            ->orderBy('bank_account')
            ->pluck('bank_account');

        return view('accounting.index', compact(
            'vouchers',
            'voucherInvoiceMap',
            'perPage',
            'search',
            'startDate',
            'endDate',
            'dateLabel',
            'dateMode',
            'dateVal',
            'totalVouchersCount',
            'totalInSum',
            'totalOutSum',
            'netAmountSum',
            'linkedCount',
            'linkedAmountSum',
            'unlinkedCount',
            'customers',
            'marketGroups',
            'bankAccounts'
        ));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'accounting_date' => 'required|date',
            'voucher_code' => 'nullable|string|max:64',
            'description' => 'nullable|string|max:2000',
            'object_code' => 'nullable|string|max:64',
            'object_name' => 'nullable|string|max:255',
            'address' => 'nullable|string|max:500',
            'amount' => 'required|numeric',
            'bank_account' => 'nullable|string|max:120',
            'nhanh_voucher_code' => 'nullable|string|max:100',
            'customer_id' => 'nullable|exists:customers,id',
        ]);

        $objectCode = trim((string) ($data['object_code'] ?? ''));
        $customerId = !empty($data['customer_id'])
            ? (int) $data['customer_id']
            : $this->resolveCustomerIdByCode($objectCode);

        AccountingVoucher::create([
            'accounting_date' => $data['accounting_date'],
            'voucher_code' => $this->nullIfEmpty($data['voucher_code'] ?? null),
            'description' => $this->nullIfEmpty($data['description'] ?? null),
            'object_code' => $this->nullIfEmpty($objectCode),
            'object_name' => $this->nullIfEmpty($data['object_name'] ?? null),
            'address' => $this->nullIfEmpty($data['address'] ?? null),
            'amount' => (float) $data['amount'],
            'bank_account' => $this->nullIfEmpty($data['bank_account'] ?? null),
            'nhanh_voucher_code' => $this->nullIfEmpty($data['nhanh_voucher_code'] ?? null),
            'customer_id' => $customerId,
            'created_by' => auth()->id(),
        ]);

        return redirect()->back()->with('success', 'Đã thêm chứng từ kế toán thành công (không ảnh hưởng công nợ khách hàng).');
    }

    public function update(Request $request, AccountingVoucher $voucher)
    {
        $data = $request->validate([
            'accounting_date' => 'required|date',
            'voucher_code' => 'nullable|string|max:64',
            'description' => 'nullable|string|max:2000',
            'object_code' => 'nullable|string|max:64',
            'object_name' => 'nullable|string|max:255',
            'address' => 'nullable|string|max:500',
            'amount' => 'required|numeric',
            'bank_account' => 'nullable|string|max:120',
            'nhanh_voucher_code' => 'nullable|string|max:100',
            'customer_id' => 'nullable|exists:customers,id',
        ]);

        $objectCode = trim((string) ($data['object_code'] ?? ''));
        $customerId = array_key_exists('customer_id', $data) && $data['customer_id'] !== null && $data['customer_id'] !== ''
            ? (int) $data['customer_id']
            : $this->resolveCustomerIdByCode($objectCode);

        $voucher->update([
            'accounting_date' => $data['accounting_date'],
            'voucher_code' => $this->nullIfEmpty($data['voucher_code'] ?? null),
            'description' => $this->nullIfEmpty($data['description'] ?? null),
            'object_code' => $this->nullIfEmpty($objectCode),
            'object_name' => $this->nullIfEmpty($data['object_name'] ?? null),
            'address' => $this->nullIfEmpty($data['address'] ?? null),
            'amount' => (float) $data['amount'],
            'bank_account' => $this->nullIfEmpty($data['bank_account'] ?? null),
            'nhanh_voucher_code' => $this->nullIfEmpty($data['nhanh_voucher_code'] ?? null),
            'customer_id' => $customerId,
        ]);

        return redirect()->back()->with('success', 'Đã cập nhật chứng từ thành công.');
    }

    public function destroy(AccountingVoucher $voucher)
    {
        $voucher->delete();
        return redirect()->back()->with('success', 'Đã xóa chứng từ kế toán.');
    }

    public function bulkDestroy(Request $request)
    {
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('ids', []))));
        if (empty($ids)) {
            return redirect()->back()->with('warning', 'Chưa chọn dòng chứng từ nào để xóa.');
        }

        $deleted = AccountingVoucher::whereIn('id', $ids)->delete();
        return redirect()->back()->with('success', "Đã xóa {$deleted} chứng từ kế toán.");
    }

    public function relinkCustomers()
    {
        $codeMap = $this->buildCustomerCodeMap();
        $updated = 0;

        AccountingVoucher::whereNotNull('object_code')
            ->whereRaw("TRIM(object_code) != ''")
            ->orderBy('id')
            ->chunkById(500, function ($rows) use ($codeMap, &$updated) {
                foreach ($rows as $row) {
                    $key = mb_strtoupper(trim((string) $row->object_code), 'UTF-8');
                    $matchedId = $codeMap[$key] ?? null;
                    if ((int) ($row->customer_id ?? 0) !== (int) ($matchedId ?? 0)) {
                        $row->customer_id = $matchedId;
                        $row->saveQuietly();
                        $updated++;
                    }
                }
            });

        return redirect()->back()->with('success', "Đã quét liên kết lại mã đối tượng với Khách hàng: cập nhật {$updated} dòng (không thay đổi công nợ).");
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:20480',
            'duplicate_mode' => 'nullable|in:upsert,skip,append',
        ]);

        $duplicateMode = (string) $request->input('duplicate_mode', 'upsert');
        $file = $request->file('file');
        $spreadsheet = IOFactory::load($file->getRealPath());
        $sheet = $spreadsheet->getActiveSheet();

        $highestRow = $sheet->getHighestDataRow();
        $highestColIdx = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
        $highestColIdx = max($highestColIdx, 9);

        // Tìm dòng tiêu đề (thường dòng 1 hoặc dòng 2)
        $headerRowIdx = null;
        $colMap = [];
        for ($r = 1; $r <= min(15, $highestRow); $r++) {
            $rowTexts = [];
            for ($c = 1; $c <= $highestColIdx; $c++) {
                $val = trim((string) $sheet->getCell([$c, $r])->getFormattedValue());
                $rowTexts[$c] = $this->normalizeHeader($val);
            }
            $joined = implode(' | ', $rowTexts);
            if (
                str_contains($joined, 'ngay hach toan')
                || str_contains($joined, 'so chung tu')
                || (str_contains($joined, 'so tien') && str_contains($joined, 'doi tuong'))
            ) {
                $headerRowIdx = $r;
                foreach ($rowTexts as $colIdx => $norm) {
                    if ($norm === '') continue;
                    if (str_contains($norm, 'ngay hach toan')) $colMap['accounting_date'] = $colIdx;
                    elseif ($norm === 'so chung tu' || (str_contains($norm, 'so chung tu') && !str_contains($norm, 'nhanh'))) $colMap['voucher_code'] = $colIdx;
                    elseif (str_contains($norm, 'nhanh')) $colMap['nhanh_voucher_code'] = $colIdx;
                    elseif (str_contains($norm, 'dien giai')) $colMap['description'] = $colIdx;
                    elseif (str_contains($norm, 'ma doi tuong')) $colMap['object_code'] = $colIdx;
                    elseif ($norm === 'doi tuong' || str_contains($norm, 'ten doi tuong')) $colMap['object_name'] = $colIdx;
                    elseif (str_contains($norm, 'dia chi')) $colMap['address'] = $colIdx;
                    elseif (str_contains($norm, 'so tien')) $colMap['amount'] = $colIdx;
                    elseif (str_contains($norm, 'tai khoan')) $colMap['bank_account'] = $colIdx;
                }
                break;
            }
        }

        if ($headerRowIdx === null) {
            return redirect()->back()->with('error', 'Không nhận diện được dòng tiêu đề (cần có cột Ngày hạch toán / Số chứng từ / Số tiền).');
        }

        $colMap += [
            'accounting_date' => 1,
            'voucher_code' => 2,
            'description' => 3,
            'object_code' => 4,
            'object_name' => 5,
            'address' => 6,
            'amount' => 7,
            'bank_account' => 8,
            'nhanh_voucher_code' => 9,
        ];

        $customerCodeMap = $this->buildCustomerCodeMap();
        $existingByVoucher = AccountingVoucher::whereNotNull('voucher_code')
            ->whereRaw("TRIM(voucher_code) != ''")
            ->pluck('id', 'voucher_code')
            ->mapWithKeys(fn ($id, $code) => [mb_strtoupper(trim((string) $code), 'UTF-8') => (int) $id])
            ->all();

        $batchCode = 'IMP-' . date('Ymd-His');
        $inserted = 0;
        $updated = 0;
        $skipped = 0;
        $linked = 0;
        $userId = auth()->id();

        DB::beginTransaction();
        try {
            $toInsert = [];
            $now = now();

            for ($r = $headerRowIdx + 1; $r <= $highestRow; $r++) {
                $dateCell = $sheet->getCell([$colMap['accounting_date'], $r]);
                $rawDateVal = $dateCell->getValue();
                $fmtDateVal = trim((string) $dateCell->getFormattedValue());

                $voucherCode = trim((string) $sheet->getCell([$colMap['voucher_code'], $r])->getFormattedValue());
                $description = trim((string) $sheet->getCell([$colMap['description'], $r])->getFormattedValue());
                $objectCode = trim((string) $sheet->getCell([$colMap['object_code'], $r])->getFormattedValue());
                $objectName = trim((string) $sheet->getCell([$colMap['object_name'], $r])->getFormattedValue());
                $address = trim((string) $sheet->getCell([$colMap['address'], $r])->getFormattedValue());
                $amountCell = $sheet->getCell([$colMap['amount'], $r]);
                $rawAmount = $amountCell->getCalculatedValue();
                if ($rawAmount === null || $rawAmount === '') {
                    $rawAmount = $amountCell->getFormattedValue();
                }
                $bankAccount = trim((string) $sheet->getCell([$colMap['bank_account'], $r])->getFormattedValue());
                $nhanhCode = trim((string) $sheet->getCell([$colMap['nhanh_voucher_code'], $r])->getFormattedValue());

                // Bỏ qua dòng trống hoặc dòng tổng kết cuối file ("Số dòng = ...", "Tổng thu...", "Tổng cộng")
                $firstLower = mb_strtolower($fmtDateVal !== '' ? $fmtDateVal : $voucherCode, 'UTF-8');
                if (
                    str_starts_with($firstLower, 'số dòng')
                    || str_starts_with($firstLower, 'so dong')
                    || str_starts_with($firstLower, 'tổng')
                    || str_starts_with($firstLower, 'tong')
                ) {
                    continue;
                }

                if ($fmtDateVal === '' && $voucherCode === '' && $description === '' && $objectCode === '' && $objectName === '' && ($rawAmount === '' || $rawAmount === null)) {
                    continue;
                }

                $accountingDate = $this->parseExcelDate($dateCell, $rawDateVal, $fmtDateVal);
                $amount = $this->parseMoneyValue($rawAmount);

                if ($accountingDate === null && $voucherCode === '' && $amount == 0.0) {
                    $skipped++;
                    continue;
                }

                $normObjCode = $objectCode !== '' ? $objectCode : null;
                $customerId = $normObjCode !== null
                    ? ($customerCodeMap[mb_strtoupper($normObjCode, 'UTF-8')] ?? null)
                    : null;
                if ($customerId !== null) {
                    $linked++;
                }

                $payload = [
                    'accounting_date' => $accountingDate,
                    'voucher_code' => $voucherCode !== '' ? $voucherCode : null,
                    'description' => $description !== '' ? $description : null,
                    'object_code' => $normObjCode,
                    'object_name' => $objectName !== '' ? $objectName : null,
                    'address' => $address !== '' ? $address : null,
                    'amount' => $amount,
                    'bank_account' => $bankAccount !== '' ? $bankAccount : null,
                    'nhanh_voucher_code' => $nhanhCode !== '' ? $nhanhCode : null,
                    'customer_id' => $customerId,
                    'import_batch' => $batchCode,
                    'updated_at' => $now,
                ];

                $voucherKey = $voucherCode !== '' ? mb_strtoupper($voucherCode, 'UTF-8') : null;
                if ($voucherKey !== null && isset($existingByVoucher[$voucherKey]) && $duplicateMode !== 'append') {
                    if ($duplicateMode === 'skip') {
                        $skipped++;
                        continue;
                    }
                    AccountingVoucher::where('id', $existingByVoucher[$voucherKey])->update($payload);
                    $updated++;
                    continue;
                }

                $payload['created_by'] = $userId;
                $payload['created_at'] = $now;
                $toInsert[] = $payload;
                if ($voucherKey !== null) {
                    $existingByVoucher[$voucherKey] = -1; // Prevent in-file duplicate clash if any
                }
            }

            foreach (array_chunk($toInsert, 500) as $chunk) {
                // Insert rows directly; update newly inserted voucher keys if duplicated within same file
                $cleanChunk = [];
                foreach ($chunk as $row) {
                    $cleanChunk[] = $row;
                }
                AccountingVoucher::insert($cleanChunk);
                $inserted += count($cleanChunk);
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Lỗi khi import file Excel: ' . $e->getMessage());
        }

        return redirect()->route('accounting.index')->with(
            'success',
            "Import hoàn tất (Đợt {$batchCode}): Thêm mới {$inserted} dòng, cập nhật {$updated} dòng, bỏ qua {$skipped} dòng. Đã tự liên kết {$linked} dòng với khách hàng (không ảnh hưởng công nợ)."
        );
    }

    public function export(Request $request)
    {
        $query = AccountingVoucher::with(['customer:id,name,customer_code']);
        $this->applyIndexFilters($query, $request);
        $dateFilterData = [];
        $this->applyDateFilter($query, $request, 'accounting_date', $dateFilterData);
        $this->applyExcelFilters($query, $request);

        $excelSort = ExcelFilterHelper::parseSort($request);
        if ($excelSort) {
            $this->applyExcelSort($query, $excelSort['col'], $excelSort['dir']);
        } else {
            $query->orderByRaw('accounting_date IS NULL ASC, accounting_date DESC')->orderBy('id', 'desc');
        }

        $rows = $query->get();
        $voucherInvoiceMap = $this->buildVoucherInvoiceLookup()['by_voucher_id'];

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Thu_chi_tien');

        $sheet->mergeCells('A1:L1');
        $sheet->setCellValue('A1', 'DANH SÁCH THU, CHI TIỀN (KẾ TOÁN)');
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 13],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $headers = [
            'Ngày hạch toán',
            'Số chứng từ',
            'Diễn giải',
            'Mã đối tượng',
            'Đối tượng',
            'Địa chỉ',
            'Số tiền',
            'Trạng thái xuất HĐ',
            'Số hóa đơn đầu ra',
            'Số tài khoản NH',
            'Số chứng từ nhanh.vn',
            'Khách hàng liên kết (Gervin)',
        ];
        $sheet->fromArray($headers, null, 'A2');
        $sheet->getStyle('A2:L2')->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'ADC7E7']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $r = 3;
        $totalAmount = 0.0;
        foreach ($rows as $v) {
            $invInfo = $voucherInvoiceMap[$v->id] ?? ['status' => 'none', 'invoices' => []];
            $invStatusText = match ($invInfo['status']) {
                'issued' => 'Đã xuất HĐ',
                'draft'  => 'HĐ Nháp',
                default  => 'Chưa xuất HĐ',
            };
            $invNoText = collect($invInfo['invoices'])
                ->map(fn ($inv) => !empty($inv['invoice_no']) ? $inv['invoice_no'] : ('Nháp #' . $inv['id']))
                ->implode(', ');

            $sheet->setCellValue("A{$r}", $v->accounting_date ? $v->accounting_date->format('d/m/Y') : '');
            $sheet->setCellValue("B{$r}", (string) ($v->voucher_code ?? ''));
            $sheet->setCellValue("C{$r}", (string) ($v->description ?? ''));
            $sheet->setCellValue("D{$r}", (string) ($v->object_code ?? ''));
            $sheet->setCellValue("E{$r}", (string) ($v->object_name ?? ''));
            $sheet->setCellValue("F{$r}", (string) ($v->address ?? ''));
            $sheet->setCellValue("G{$r}", (float) $v->amount);
            $sheet->setCellValue("H{$r}", $invStatusText);
            $sheet->setCellValue("I{$r}", $invNoText);
            $sheet->setCellValue("J{$r}", (string) ($v->bank_account ?? ''));
            $sheet->setCellValue("K{$r}", (string) ($v->nhanh_voucher_code ?? ''));
            $linkedText = $v->customer ? ($v->customer->customer_code . ' - ' . $v->customer->name) : '';
            $sheet->setCellValue("L{$r}", $linkedText);
            $sheet->getStyle("G{$r}")->getNumberFormat()->setFormatCode('#,##0');
            $totalAmount += (float) $v->amount;
            $r++;
        }

        $sheet->setCellValue("A{$r}", 'Số dòng = ' . $rows->count());
        $sheet->setCellValue("B{$r}", 'Tổng cộng');
        $sheet->setCellValue("G{$r}", $totalAmount);
        $sheet->getStyle("A{$r}:L{$r}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D7D7D7']],
        ]);
        $sheet->getStyle("G{$r}")->getNumberFormat()->setFormatCode('#,##0');

        foreach (range('A', 'L') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $filename = 'Danh_sach_thu_chi_ke_toan_' . date('Ymd_His') . '.xlsx';
        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function downloadSample()
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Thu__chi_tien');

        $sheet->mergeCells('A1:I1');
        $sheet->setCellValue('A1', 'DANH SÁCH THU, CHI TIỀN');
        $sheet->fromArray([
            'Ngày hạch toán',
            'Số chứng từ',
            'Diễn giải',
            'Mã đối tượng',
            'Đối tượng',
            'Địa chỉ',
            'Số tiền',
            'Số tài khoản NH',
            'Số chứng từ nhanh.vn',
        ], null, 'A2');

        $sheet->fromArray([
            date('d/m/Y'),
            'NTTK00001',
            'Nguyễn Văn A thanh toán',
            'KH0001',
            'Nội thất mẫu',
            'TP Vinh, Nghệ An',
            15000000,
            '326929999',
            '',
        ], null, 'A3');

        foreach (range('A', 'I') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, 'Mau_Import_Thu_Chi_Ke_Toan.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function excelValues(Request $request)
    {
        $col = trim((string) $request->input('col', ''));
        $q = trim((string) $request->input('q', ''));
        $includeValues = array_values(array_map('strval', (array) $request->input('include_values', [])));

        $baseQuery = AccountingVoucher::query();
        $this->applyIndexFilters($baseQuery, $request);
        $this->applyDateFilter($baseQuery, $request, 'accounting_date');
        $this->applyExcelFilters($baseQuery, $request, $col);

        $items = [];
        switch ($col) {
            case 'accounting_date':
                $rows = (clone $baseQuery)
                    ->selectRaw('DISTINCT DATE(accounting_date) as d')
                    ->orderByRaw('d IS NULL ASC, d DESC')
                    ->get();
                foreach ($rows as $r) {
                    if (!$r->d) {
                        $items[] = ['value' => ExcelFilterHelper::EMPTY_TOKEN, 'label' => '(Trống)'];
                    } else {
                        $fmt = Carbon::parse($r->d)->format('d/m/Y');
                        $items[] = ['value' => $fmt, 'label' => $fmt];
                    }
                }
                break;

            case 'voucher_code':
            case 'description':
            case 'object_code':
            case 'object_name':
            case 'address':
            case 'bank_account':
            case 'nhanh_voucher_code':
                $rows = (clone $baseQuery)
                    ->selectRaw("DISTINCT COALESCE(NULLIF(TRIM({$col}), ''), '__EMPTY__') as val")
                    ->orderByRaw("val = '__EMPTY__', val ASC")
                    ->get();
                foreach ($rows as $r) {
                    $tok = (string) $r->val;
                    $items[] = ['value' => $tok, 'label' => $tok === ExcelFilterHelper::EMPTY_TOKEN ? '(Trống)' : $tok];
                }
                break;

            case 'customer_name':
                $custIds = (clone $baseQuery)->distinct()->pluck('customer_id')->all();
                if (in_array(null, $custIds, true)) {
                    $items[] = ['value' => ExcelFilterHelper::EMPTY_TOKEN, 'label' => '(Chưa liên kết KH)'];
                }
                $nonNullIds = array_values(array_filter($custIds));
                if (!empty($nonNullIds)) {
                    $custRows = Customer::whereIn('id', $nonNullIds)
                        ->orderBy('name')
                        ->get(['id', 'name', 'customer_code']);
                    foreach ($custRows as $c) {
                        $lbl = ($c->customer_code ? $c->customer_code . ' - ' : '') . $c->name;
                        $items[] = ['value' => (string) $c->id, 'label' => $lbl];
                    }
                }
                break;

            case 'market_groups':
                $custIds = (clone $baseQuery)->whereNotNull('customer_id')->distinct()->pluck('customer_id')->all();
                $hasUnassigned = (clone $baseQuery)->whereNull('customer_id')->exists();
                $groupMap = [];
                if (!empty($custIds)) {
                    $custList = Customer::with(['marketGroup', 'marketGroups'])
                        ->whereIn('id', $custIds)
                        ->get(['id', 'market_group_id']);
                    foreach ($custList as $c) {
                        $groups = $c->effective_market_groups;
                        if ($groups->isEmpty()) {
                            $hasUnassigned = true;
                        } else {
                            foreach ($groups as $mg) {
                                $groupMap[(string) $mg->id] = $mg->name;
                            }
                        }
                    }
                }
                asort($groupMap);
                if ($hasUnassigned) {
                    $items[] = ['value' => ExcelFilterHelper::EMPTY_TOKEN, 'label' => '(Chưa phân nhóm)'];
                }
                foreach ($groupMap as $gid => $gname) {
                    $items[] = ['value' => (string) $gid, 'label' => $gname];
                }
                break;

            case 'amount':
                $rows = (clone $baseQuery)
                    ->selectRaw('DISTINCT ROUND(COALESCE(amount, 0), 0) as val')
                    ->orderBy('val', 'asc')
                    ->get();
                foreach ($rows as $r) {
                    $num = (float) $r->val;
                    $items[] = ['value' => (string) (int) $num, 'label' => number_format($num, 0, ',', '.') . '₫'];
                }
                break;

            case 'invoice_status':
                $lookup = $this->buildVoucherInvoiceLookup();
                $matchingIds = (clone $baseQuery)->pluck('accounting_vouchers.id')->all();
                $present = [];
                foreach ($matchingIds as $vid) {
                    $st = $lookup['by_voucher_id'][$vid]['status'] ?? 'none';
                    $present[$st] = true;
                }
                if (!empty($present['issued'])) {
                    $items[] = ['value' => 'issued', 'label' => 'Đã xuất HĐ'];
                }
                if (!empty($present['draft'])) {
                    $items[] = ['value' => 'draft', 'label' => 'HĐ Nháp'];
                }
                if (!empty($present['none'])) {
                    $items[] = ['value' => ExcelFilterHelper::EMPTY_TOKEN, 'label' => 'Chưa xuất HĐ'];
                }
                break;

            case 'invoice_no':
                $lookup = $this->buildVoucherInvoiceLookup();
                $matchingIds = (clone $baseQuery)->pluck('accounting_vouchers.id')->all();
                $hasEmpty = false;
                $invNos = [];
                foreach ($matchingIds as $vid) {
                    $invs = $lookup['by_voucher_id'][$vid]['invoices'] ?? [];
                    $numbered = array_values(array_filter(array_map(fn ($x) => trim((string) ($x['invoice_no'] ?? '')), $invs)));
                    if (empty($numbered)) {
                        $hasEmpty = true;
                    } else {
                        foreach ($numbered as $no) {
                            $invNos[$no] = $no;
                        }
                    }
                }
                asort($invNos);
                if ($hasEmpty) {
                    $items[] = ['value' => ExcelFilterHelper::EMPTY_TOKEN, 'label' => '(Chưa có số HĐ)'];
                }
                foreach ($invNos as $no) {
                    $items[] = ['value' => $no, 'label' => $no];
                }
                break;
        }

        return response()->json(ExcelFilterHelper::buildJsonPayload($items, $q, 250, $includeValues));
    }

    protected function applyIndexFilters($query, Request $request): void
    {
        $search = trim((string) $request->input('search', ''));
        $lookupForFilter = ($search !== '' || $request->filled('filter_invoice_status'))
            ? $this->buildVoucherInvoiceLookup()
            : null;

        $query->when($search !== '', function ($q) use ($search, $lookupForFilter) {
            $matchedVoucherIdsByInvoice = [];
            $needle = mb_strtolower($search, 'UTF-8');
            foreach (($lookupForFilter['by_voucher_id'] ?? []) as $vid => $info) {
                foreach ($info['invoices'] as $inv) {
                    $no = mb_strtolower((string) ($inv['invoice_no'] ?? ''), 'UTF-8');
                    if ($no !== '' && str_contains($no, $needle)) {
                        $matchedVoucherIdsByInvoice[] = (int) $vid;
                        break;
                    }
                }
            }

            $q->where(function ($sub) use ($search, $matchedVoucherIdsByInvoice) {
                $sub->where('voucher_code', 'like', "%{$search}%")
                    ->orWhere('object_code', 'like', "%{$search}%")
                    ->orWhere('object_name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%")
                    ->orWhere('bank_account', 'like', "%{$search}%")
                    ->orWhere('nhanh_voucher_code', 'like', "%{$search}%")
                    ->orWhereHas('customer', function ($cq) use ($search) {
                        $cq->where('name', 'like', "%{$search}%")
                           ->orWhere('customer_code', 'like', "%{$search}%");
                    });
                if (!empty($matchedVoucherIdsByInvoice)) {
                    $sub->orWhereIn('accounting_vouchers.id', $matchedVoucherIdsByInvoice);
                }
            });
        })
        ->when($request->filled('filter_invoice_status'), function ($q) use ($request, $lookupForFilter) {
            $st = $request->filter_invoice_status;
            $issuedIds = $lookupForFilter['issued_voucher_ids'] ?? [];
            $draftIds = $lookupForFilter['draft_voucher_ids'] ?? [];
            $anyLinkedIds = $lookupForFilter['any_linked_voucher_ids'] ?? [];

            if ($st === 'issued') {
                empty($issuedIds) ? $q->whereRaw('1 = 0') : $q->whereIn('accounting_vouchers.id', $issuedIds);
            } elseif ($st === 'draft') {
                empty($draftIds) ? $q->whereRaw('1 = 0') : $q->whereIn('accounting_vouchers.id', $draftIds);
            } elseif ($st === 'none') {
                if (!empty($anyLinkedIds)) {
                    $q->whereNotIn('accounting_vouchers.id', $anyLinkedIds);
                }
            }
        })
        ->when($request->filled('filter_customer_id'), function ($q) use ($request) {
            $q->where('customer_id', $request->filter_customer_id);
        })
        ->when($request->filled('filter_market_group_id'), function ($q) use ($request) {
            $q->whereHas('customer', function ($cq) use ($request) {
                $cq->whereInMarketGroups([$request->filter_market_group_id]);
            });
        })
        ->when($request->filled('filter_link_status'), function ($q) use ($request) {
            if ($request->filter_link_status === 'linked') {
                $q->whereNotNull('customer_id');
            } elseif ($request->filter_link_status === 'unlinked') {
                $q->whereNull('customer_id');
            }
        })
        ->when($request->filled('filter_direction'), function ($q) use ($request) {
            if ($request->filter_direction === 'in') {
                $q->where('amount', '>', 0);
            } elseif ($request->filter_direction === 'out') {
                $q->where('amount', '<', 0);
            }
        })
        ->when($request->filled('filter_bank_account'), function ($q) use ($request) {
            $q->whereRaw('TRIM(COALESCE(bank_account, "")) = ?', [trim((string) $request->filter_bank_account)]);
        });
    }

    protected function applyExcelFilters($query, Request $request, ?string $excludeCol = null): void
    {
        $filters = ExcelFilterHelper::parseFilters($request, $excludeCol);
        if (empty($filters)) return;

        foreach ($filters as $col => $rule) {
            switch ($col) {
                case 'accounting_date':
                    ExcelFilterHelper::applyDateSqlFilter($query, 'accounting_vouchers.accounting_date', $rule);
                    break;

                case 'voucher_code':
                case 'description':
                case 'object_code':
                case 'object_name':
                case 'address':
                case 'bank_account':
                case 'nhanh_voucher_code':
                    ExcelFilterHelper::applyStringSqlFilter($query, "accounting_vouchers.{$col}", $rule);
                    break;

                case 'amount':
                    ExcelFilterHelper::applyNumericSqlFilter($query, 'accounting_vouchers.amount', $rule, 0);
                    break;

                case 'invoice_status':
                    $lookup = $this->buildVoucherInvoiceLookup();
                    if (!empty($rule['values'])) {
                        $vals = $rule['values'];
                        if (in_array(ExcelFilterHelper::NONE_TOKEN, $vals, true)) {
                            $query->whereRaw('1 = 0');
                        } else {
                            $wantIssued = in_array('issued', $vals, true);
                            $wantDraft = in_array('draft', $vals, true);
                            $wantNone = in_array(ExcelFilterHelper::EMPTY_TOKEN, $vals, true);
                            $includeIds = array_merge(
                                $wantIssued ? $lookup['issued_voucher_ids'] : [],
                                $wantDraft ? $lookup['draft_voucher_ids'] : []
                            );
                            $anyLinkedIds = $lookup['any_linked_voucher_ids'];
                            $query->where(function ($sub) use ($wantNone, $includeIds, $anyLinkedIds) {
                                if (!empty($includeIds)) {
                                    $sub->orWhereIn('accounting_vouchers.id', $includeIds);
                                }
                                if ($wantNone) {
                                    empty($anyLinkedIds)
                                        ? $sub->orWhereRaw('1 = 1')
                                        : $sub->orWhereNotIn('accounting_vouchers.id', $anyLinkedIds);
                                }
                                if (empty($includeIds) && !$wantNone) {
                                    $sub->whereRaw('1 = 0');
                                }
                            });
                        }
                    }
                    break;

                case 'invoice_no':
                    $lookup = $this->buildVoucherInvoiceLookup();
                    if (!empty($rule['values'])) {
                        $vals = $rule['values'];
                        if (in_array(ExcelFilterHelper::NONE_TOKEN, $vals, true)) {
                            $query->whereRaw('1 = 0');
                        } else {
                            $wantEmpty = in_array(ExcelFilterHelper::EMPTY_TOKEN, $vals, true);
                            $targetNos = array_values(array_diff($vals, [ExcelFilterHelper::EMPTY_TOKEN]));
                            $matchIds = [];
                            $allWithNumber = [];
                            foreach ($lookup['by_voucher_id'] as $vid => $info) {
                                $nos = array_values(array_filter(array_map(fn ($x) => trim((string) ($x['invoice_no'] ?? '')), $info['invoices'])));
                                if (!empty($nos)) {
                                    $allWithNumber[] = (int) $vid;
                                    if (!empty(array_intersect($nos, $targetNos))) {
                                        $matchIds[] = (int) $vid;
                                    }
                                }
                            }
                            $query->where(function ($sub) use ($wantEmpty, $matchIds, $allWithNumber) {
                                if (!empty($matchIds)) {
                                    $sub->orWhereIn('accounting_vouchers.id', $matchIds);
                                }
                                if ($wantEmpty) {
                                    empty($allWithNumber)
                                        ? $sub->orWhereRaw('1 = 1')
                                        : $sub->orWhereNotIn('accounting_vouchers.id', $allWithNumber);
                                }
                                if (empty($matchIds) && !$wantEmpty) {
                                    $sub->whereRaw('1 = 0');
                                }
                            });
                        }
                    }
                    if (!empty($rule['op']) && ($rule['val'] ?? '') !== '') {
                        $op = $rule['op'];
                        $vTxt = mb_strtolower(trim((string) $rule['val']), 'UTF-8');
                        $matchOpIds = [];
                        foreach ($lookup['by_voucher_id'] as $vid => $info) {
                            $nos = array_values(array_filter(array_map(fn ($x) => trim((string) ($x['invoice_no'] ?? '')), $info['invoices'])));
                            $joined = mb_strtolower(implode(', ', $nos), 'UTF-8');
                            $matched = match ($op) {
                                'contains'     => $joined !== '' && str_contains($joined, $vTxt),
                                'not_contains' => $joined === '' || !str_contains($joined, $vTxt),
                                'equals'       => in_array($vTxt, array_map(fn ($n) => mb_strtolower($n, 'UTF-8'), $nos), true),
                                'starts_with'  => collect($nos)->contains(fn ($n) => str_starts_with(mb_strtolower($n, 'UTF-8'), $vTxt)),
                                default        => $joined !== '' && str_contains($joined, $vTxt),
                            };
                            if ($matched) {
                                $matchOpIds[] = (int) $vid;
                            }
                        }
                        empty($matchOpIds) ? $query->whereRaw('1 = 0') : $query->whereIn('accounting_vouchers.id', $matchOpIds);
                    }
                    break;

                case 'customer_name':
                    if (!empty($rule['values'])) {
                        $vals = $rule['values'];
                        if (in_array(ExcelFilterHelper::NONE_TOKEN, $vals, true)) {
                            $query->whereRaw('1 = 0');
                        } else {
                            $wantEmpty = in_array(ExcelFilterHelper::EMPTY_TOKEN, $vals, true);
                            $ids = array_values(array_filter($vals, fn ($v) => is_numeric($v)));
                            $query->where(function ($sub) use ($wantEmpty, $ids) {
                                if ($wantEmpty) $sub->whereNull('accounting_vouchers.customer_id');
                                if (!empty($ids)) $sub->orWhereIn('accounting_vouchers.customer_id', $ids);
                            });
                        }
                    }
                    if (!empty($rule['op']) && $rule['val'] !== '') {
                        $op = $rule['op'];
                        $vTxt = $rule['val'];
                        $query->whereHas('customer', function ($cq) use ($op, $vTxt) {
                            ExcelFilterHelper::applyStringSqlOp(
                                $cq,
                                "CONCAT(COALESCE(customers.customer_code, ''), ' - ', COALESCE(customers.name, ''))",
                                $op,
                                $vTxt
                            );
                        });
                    }
                    break;

                case 'market_groups':
                    if (!empty($rule['values'])) {
                        $vals = $rule['values'];
                        if (in_array(ExcelFilterHelper::NONE_TOKEN, $vals, true)) {
                            $query->whereRaw('1 = 0');
                        } else {
                            $wantEmpty = in_array(ExcelFilterHelper::EMPTY_TOKEN, $vals, true);
                            $gIds = array_values(array_filter($vals, fn ($v) => is_numeric($v)));
                            $query->where(function ($sub) use ($wantEmpty, $gIds) {
                                if ($wantEmpty) {
                                    $sub->whereNull('accounting_vouchers.customer_id')
                                        ->orWhereHas('customer', function ($cq) {
                                            $cq->whereNull('customers.market_group_id')
                                               ->whereDoesntHave('marketGroups');
                                        });
                                }
                                if (!empty($gIds)) {
                                    $sub->orWhereHas('customer', function ($cq) use ($gIds) {
                                        $cq->whereIn('customers.market_group_id', $gIds)
                                           ->orWhereHas('marketGroups', fn ($mq) => $mq->whereIn('market_groups.id', $gIds));
                                    });
                                }
                            });
                        }
                    }
                    if (!empty($rule['op']) && $rule['val'] !== '') {
                        $op = $rule['op'];
                        $vTxt = $rule['val'];
                        $query->whereHas('customer', function ($cq) use ($op, $vTxt) {
                            $cq->whereHas('marketGroup', fn ($mq) => ExcelFilterHelper::applyStringSqlOp($mq, 'market_groups.name', $op, $vTxt))
                               ->orWhereHas('marketGroups', fn ($mq) => ExcelFilterHelper::applyStringSqlOp($mq, 'market_groups.name', $op, $vTxt));
                        });
                    }
                    break;
            }
        }
    }

    protected function applyExcelSort($query, string $col, string $dir): void
    {
        $direction = strtoupper($dir) === 'DESC' ? 'DESC' : 'ASC';

        switch ($col) {
            case 'accounting_date':
                $query->orderByRaw("accounting_vouchers.accounting_date IS NULL ASC, accounting_vouchers.accounting_date {$direction}");
                break;
            case 'voucher_code':
            case 'description':
            case 'object_code':
            case 'object_name':
            case 'address':
            case 'bank_account':
            case 'nhanh_voucher_code':
                $query->orderByRaw("COALESCE(accounting_vouchers.{$col}, '') {$direction}");
                break;
            case 'amount':
                $query->orderByRaw("COALESCE(accounting_vouchers.amount, 0) {$direction}");
                break;
            case 'customer_name':
                $query->orderByRaw("COALESCE((SELECT name FROM customers WHERE customers.id = accounting_vouchers.customer_id LIMIT 1), '') {$direction}");
                break;
            case 'market_groups':
                $query->orderByRaw("COALESCE((SELECT mg.name FROM customers c INNER JOIN market_groups mg ON mg.id = c.market_group_id WHERE c.id = accounting_vouchers.customer_id LIMIT 1), '') {$direction}");
                break;
            case 'invoice_status':
                $lookup = $this->buildVoucherInvoiceLookup();
                $issuedList = implode(',', array_map('intval', $lookup['issued_voucher_ids'])) ?: '0';
                $draftList = implode(',', array_map('intval', $lookup['draft_voucher_ids'])) ?: '0';
                $query->orderByRaw("(CASE WHEN accounting_vouchers.id IN ({$issuedList}) THEN 2 WHEN accounting_vouchers.id IN ({$draftList}) THEN 1 ELSE 0 END) {$direction}");
                break;
            case 'invoice_no':
                $lookup = $this->buildVoucherInvoiceLookup();
                $cases = [];
                foreach ($lookup['by_voucher_id'] as $vid => $info) {
                    $firstNo = '';
                    foreach ($info['invoices'] as $inv) {
                        if (!empty($inv['invoice_no'])) {
                            $firstNo = str_replace("'", "''", (string) $inv['invoice_no']);
                            break;
                        }
                    }
                    if ($firstNo !== '') {
                        $cases[] = 'WHEN ' . (int) $vid . " THEN '{$firstNo}'";
                    }
                }
                if (!empty($cases)) {
                    $caseSql = '(CASE accounting_vouchers.id ' . implode(' ', $cases) . " ELSE '' END)";
                    $query->orderByRaw("{$caseSql} {$direction}");
                }
                break;
        }
        $query->orderBy('accounting_vouchers.id', 'desc');
    }

    /**
     * Trả về bản đồ đối chiếu giữa từng accounting_voucher_id và các hóa đơn điện tử đã tạo.
     */
    private function buildVoucherInvoiceLookup(): array
    {
        $byVoucher = [];
        $issuedIds = [];
        $draftIds = [];
        $anyLinkedIds = [];

        $invoices = ElectronicInvoice::whereIn('status', ['issued', 'draft'])
            ->whereNotNull('accounting_voucher_ids')
            ->orderByDesc('id')
            ->get([
                'id',
                'accounting_voucher_ids',
                'invoice_no',
                'reservation_code',
                'template_code',
                'invoice_series',
                'mode',
                'status',
                'issued_at',
            ]);

        foreach ($invoices as $inv) {
            $vIds = is_array($inv->accounting_voucher_ids) ? $inv->accounting_voucher_ids : [];
            foreach ($vIds as $rawVid) {
                $vid = (int) $rawVid;
                if ($vid <= 0) {
                    continue;
                }
                if (!isset($byVoucher[$vid])) {
                    $byVoucher[$vid] = ['status' => 'none', 'invoices' => []];
                }
                $byVoucher[$vid]['invoices'][] = [
                    'id'               => $inv->id,
                    'invoice_no'       => $inv->invoice_no,
                    'reservation_code' => $inv->reservation_code,
                    'template_code'    => $inv->template_code,
                    'invoice_series'   => $inv->invoice_series,
                    'mode'             => $inv->mode,
                    'status'           => $inv->status,
                    'issued_at'        => $inv->issued_at?->format('d/m/Y H:i'),
                ];
                if ($inv->status === 'issued') {
                    $byVoucher[$vid]['status'] = 'issued';
                } elseif ($inv->status === 'draft' && $byVoucher[$vid]['status'] !== 'issued') {
                    $byVoucher[$vid]['status'] = 'draft';
                }
            }
        }

        foreach ($byVoucher as $vid => $info) {
            $anyLinkedIds[] = (int) $vid;
            if ($info['status'] === 'issued') {
                $issuedIds[] = (int) $vid;
            } elseif ($info['status'] === 'draft') {
                $draftIds[] = (int) $vid;
            }
        }

        return [
            'by_voucher_id'          => $byVoucher,
            'issued_voucher_ids'     => $issuedIds,
            'draft_voucher_ids'      => $draftIds,
            'any_linked_voucher_ids' => $anyLinkedIds,
        ];
    }

    private function buildCustomerCodeMap(): array
    {
        $map = [];
        Customer::whereNotNull('customer_code')
            ->whereRaw("TRIM(customer_code) != ''")
            ->get(['id', 'customer_code'])
            ->each(function ($c) use (&$map) {
                $key = mb_strtoupper(trim((string) $c->customer_code), 'UTF-8');
                if ($key !== '') {
                    $map[$key] = (int) $c->id;
                }
            });
        return $map;
    }

    private function resolveCustomerIdByCode(string $code): ?int
    {
        $trimmed = trim($code);
        if ($trimmed === '') return null;
        $customer = Customer::whereRaw('UPPER(TRIM(customer_code)) = ?', [mb_strtoupper($trimmed, 'UTF-8')])->first(['id']);
        return $customer?->id;
    }

    private function nullIfEmpty(?string $val): ?string
    {
        $t = trim((string) $val);
        return $t === '' ? null : $t;
    }

    private function normalizeHeader(string $str): string
    {
        $ascii = Str::ascii(mb_strtolower(trim($str), 'UTF-8'));
        return trim(preg_replace('/\s+/', ' ', $ascii));
    }

    private function parseExcelDate($cell, $rawVal, string $formatted): ?string
    {
        if (is_numeric($rawVal) && (float) $rawVal > 20000) {
            try {
                return ExcelDate::excelToDateTimeObject((float) $rawVal)->format('Y-m-d');
            } catch (\Throwable $e) {
            }
        }

        $candidate = trim($formatted !== '' ? $formatted : (string) $rawVal);
        if ($candidate === '') return null;

        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $candidate, $m)) {
            if (checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return sprintf('%04d-%02d-%02d', (int) $m[1], (int) $m[2], (int) $m[3]);
            }
        }

        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $candidate, $m)) {
            $p1 = (int) $m[1];
            $p2 = (int) $m[2];
            $y = (int) $m[3];
            $fmtCode = strtolower((string) $cell->getStyle()->getNumberFormat()->getFormatCode());
            $preferUs = str_starts_with($fmtCode, 'm/d') || str_starts_with($fmtCode, 'mm/dd');

            if ($preferUs && checkdate($p1, $p2, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $p1, $p2);
            }
            if ($p1 > 12 && checkdate($p2, $p1, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $p2, $p1);
            }
            if ($p2 > 12 && checkdate($p1, $p2, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $p1, $p2);
            }
            if (checkdate($p2, $p1, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $p2, $p1);
            }
        }

        try {
            return Carbon::parse($candidate)->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function parseMoneyValue($raw): float
    {
        if (is_int($raw) || is_float($raw)) {
            return (float) $raw;
        }
        $str = trim((string) $raw);
        if ($str === '') return 0.0;

        $negative = false;
        if (preg_match('/^\((.*)\)$/', $str, $m)) {
            $negative = true;
            $str = trim($m[1]);
        }

        $parsed = ExcelFilterHelper::parseNumeric($str);
        if ($parsed !== null) {
            return $negative ? -abs($parsed) : $parsed;
        }

        $clean = preg_replace('/[^\d.\-]/', '', str_replace(',', '', $str));
        $num = is_numeric($clean) ? (float) $clean : 0.0;
        return $negative ? -abs($num) : $num;
    }
}
