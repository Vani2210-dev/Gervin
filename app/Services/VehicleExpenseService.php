<?php

namespace App\Services;

use App\Models\VehicleExpense;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class VehicleExpenseService
{
    public function ensureTableExists(): void
    {
        if (Schema::hasTable('vehicle_expenses')) {
            return;
        }

        Schema::create('vehicle_expenses', function (Blueprint $table) {
            $table->id();
            $table->date('expense_date')->index();
            $table->string('category', 80)->default('Trả tiền xe / Ship')->index();
            $table->string('customer_code', 50)->nullable();
            $table->string('customer_name', 255)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('content', 500);
            $table->string('order_code', 255)->nullable();
            $table->double('amount')->default(0);
            $table->string('carrier_name', 191)->nullable();
            $table->integer('package_count')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable()->index();
            $table->timestamps();
        });
    }

    /**
     * Lưu hàng loạt chi phí (tự kế thừa Ngày bị trống & dấu " lặp lại Nội dung từ dòng trên).
     */
    public function saveBatch(array $rows, ?int $userId = null): int
    {
        $this->ensureTableExists();

        $lastDate = now()->toDateString();
        $lastContent = '';
        $prepared = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $parsedDate = $this->parseDateFlexible($row['expense_date'] ?? null, $lastDate);
            $lastDate = $parsedDate;

            $rawContent = trim((string) ($row['content'] ?? ''));
            if (in_array($rawContent, ['"', '""', "''", '“', '”', 'nt', 'NT'], true) && $lastContent !== '') {
                $rawContent = $lastContent;
            } elseif ($rawContent !== '') {
                $lastContent = $rawContent;
            }

            $amount = VehicleExpense::parseAmountInput($row['amount'] ?? 0);
            if ($rawContent === '' && $amount <= 0) {
                continue;
            }
            if ($rawContent === '') {
                $rawContent = trim((string) ($row['category'] ?? 'Chi phí khác'));
            }

            $pkgRaw = trim((string) ($row['package_count'] ?? ''));
            $pkgCount = $pkgRaw !== '' && is_numeric(preg_replace('/[^\d]/', '', $pkgRaw))
                ? (int) preg_replace('/[^\d]/', '', $pkgRaw)
                : null;

            $category = $this->resolveCategory($rawContent, $row['category'] ?? null);

            $prepared[] = [
                'expense_date'  => $parsedDate,
                'category'      => $category,
                'customer_code' => $this->nullIfEmpty($row['customer_code'] ?? null),
                'customer_name' => $this->nullIfEmpty($row['customer_name'] ?? null),
                'address'       => $this->nullIfEmpty($row['address'] ?? null),
                'content'       => mb_substr($rawContent, 0, 500),
                'order_code'    => $this->nullIfEmpty($row['order_code'] ?? null),
                'amount'        => $amount,
                'carrier_name'  => $this->nullIfEmpty($row['carrier_name'] ?? null),
                'package_count' => $pkgCount,
                'notes'         => $this->nullIfEmpty($row['notes'] ?? null),
                'created_by'    => $userId,
                'created_at'    => now(),
                'updated_at'    => now(),
            ];
        }

        if (empty($prepared)) {
            return 0;
        }

        DB::transaction(function () use ($prepared) {
            foreach (array_chunk($prepared, 200) as $chunk) {
                VehicleExpense::insert($chunk);
            }
        });

        return count($prepared);
    }

    /**
     * Import chi phí từ file Excel / CSV đúng mẫu sổ giấy.
     */
    public function importExcel(UploadedFile $file, ?int $userId = null): array
    {
        $spreadsheet = IOFactory::load($file->getRealPath());
        $sheet = $spreadsheet->getActiveSheet();
        $sheetRows = $sheet->toArray(null, true, true, false);

        if (count($sheetRows) < 2) {
            return ['inserted' => 0, 'message' => 'File không có dữ liệu.'];
        }

        // Tìm dòng tiêu đề (chứa "Nội dung" hoặc "Số tiền")
        $headerIdx = 0;
        $colMap = [];
        foreach ($sheetRows as $rIdx => $r) {
            $joined = mb_strtolower(implode(' ', array_map(fn ($v) => trim((string) $v), $r)), 'UTF-8');
            if (str_contains($joined, 'nội dung') || str_contains($joined, 'noi dung') || str_contains($joined, 'số tiền') || str_contains($joined, 'so tien')) {
                $headerIdx = $rIdx;
                foreach ($r as $cIdx => $cellVal) {
                    $h = mb_strtolower(trim((string) $cellVal), 'UTF-8');
                    if (str_contains($h, 'ngày')) $colMap['expense_date'] = $cIdx;
                    elseif (str_contains($h, 'loại')) $colMap['category'] = $cIdx;
                    elseif (str_contains($h, 'mã kh') || str_contains($h, 'ma kh')) $colMap['customer_code'] = $cIdx;
                    elseif (str_contains($h, 'tên kh') || str_contains($h, 'ten kh')) $colMap['customer_name'] = $cIdx;
                    elseif (str_contains($h, 'địa chỉ') || str_contains($h, 'dia chi')) $colMap['address'] = $cIdx;
                    elseif (str_contains($h, 'nội dung') || str_contains($h, 'noi dung')) $colMap['content'] = $cIdx;
                    elseif (str_contains($h, 'sđh') || str_contains($h, 'đơn hàng')) $colMap['order_code'] = $cIdx;
                    elseif (str_contains($h, 'tiền') || str_contains($h, 'cước')) $colMap['amount'] = $cIdx;
                    elseif (str_contains($h, 'nhà xe') || str_contains($h, 'nha xe')) $colMap['carrier_name'] = $cIdx;
                    elseif (str_contains($h, 'kiện') || str_contains($h, 'kien')) $colMap['package_count'] = $cIdx;
                    elseif (str_contains($h, 'ghi chú') || str_contains($h, 'ghi chu')) $colMap['notes'] = $cIdx;
                }
                break;
            }
        }

        // Fallback vị trí cột theo mẫu chuẩn 11 cột như tờ giấy:
        // [0] STT, [1] Ngày Tháng, [2] Mã KH, [3] Tên KH, [4] Địa chỉ, [5] NỘI DUNG, [6] SĐH, [7] Số tiền cước, [8] Nhà Xe, [9] Số Kiện hàng, [10] Ghi chú, [11] Loại
        if (empty($colMap)) {
            $colMap = [
                'expense_date'  => 1,
                'customer_code' => 2,
                'customer_name' => 3,
                'address'       => 4,
                'content'       => 5,
                'order_code'    => 6,
                'amount'        => 7,
                'carrier_name'  => 8,
                'package_count' => 9,
                'notes'         => 10,
                'category'      => 11,
            ];
        }

        $dataRows = [];
        for ($i = $headerIdx + 1; $i < count($sheetRows); $i++) {
            $r = $sheetRows[$i];
            $firstCell = mb_strtolower(trim((string) ($r[0] ?? '')), 'UTF-8');
            if (str_starts_with($firstCell, 'tổng')) {
                continue;
            }

            $get = fn (string $key) => isset($colMap[$key]) ? ($r[$colMap[$key]] ?? null) : null;
            $rawDate = $get('expense_date');
            if (is_numeric($rawDate) && (float) $rawDate > 25000) {
                try {
                    $rawDate = ExcelDate::excelToDateTimeObject((float) $rawDate)->format('Y-m-d');
                } catch (\Throwable) {
                }
            }

            $dataRows[] = [
                'expense_date'  => $rawDate,
                'category'      => $get('category'),
                'customer_code' => $get('customer_code'),
                'customer_name' => $get('customer_name'),
                'address'       => $get('address'),
                'content'       => $get('content'),
                'order_code'    => $get('order_code'),
                'amount'        => $get('amount'),
                'carrier_name'  => $get('carrier_name'),
                'package_count' => $get('package_count'),
                'notes'         => $get('notes'),
            ];
        }

        $count = $this->saveBatch($dataRows, $userId);

        return [
            'inserted' => $count,
            'message'  => $count > 0
                ? "Đã import thành công {$count} dòng chi phí!"
                : 'Không có dòng chi phí hợp lệ nào trong file.',
        ];
    }

    /**
     * Đọc ảnh chụp sổ chi phí viết tay bằng AI (OpenRouter Vision) ra mảng JSON để người dùng rà trước khi lưu.
     */
    public function extractFromImage(UploadedFile $image): array
    {
        $apiKey = (string) config('services.openrouter.api_key', env('OPENROUTER_API_KEY', ''));
        if ($apiKey === '') {
            throw new \RuntimeException('Chưa cấu hình OPENROUTER_API_KEY trên server nên chưa thể đọc ảnh tự động. Vui lòng dùng Nhập nhiều dòng / Import Excel.');
        }

        $mime = $image->getMimeType() ?: 'image/jpeg';
        $b64 = base64_encode(file_get_contents($image->getRealPath()));
        $dataUrl = "data:{$mime};base64,{$b64}";

        $prompt = <<<'PROMPT'
Bạn là trợ lý số hóa sổ tay chi phí (trả tiền xe, cước gửi hàng, tiền xăng, mua vật tư lặt vặt).
Hãy đọc toàn bộ các dòng có dữ liệu trong ảnh bảng giấy này và trả về DUY NHẤT 1 mảng JSON (không markdown, không giải thích thêm).
Quy tắc đọc:
1. Mỗi dòng là 1 object gồm các key chính xác sau:
   - "expense_date": ngày định dạng YYYY-MM-DD (nếu ô Ngày Tháng trống, kế thừa ngày ở dòng phía trên; chú ý năm trên giấy là 4 chữ số như 2026).
   - "customer_code": chuỗi hoặc ""
   - "customer_name": tên khách hàng hoặc ""
   - "address": địa chỉ hoặc ""
   - "content": nội dung chi (nếu ô ghi dấu nháy lặp `"` thì điền lại đầy đủ nội dung của dòng trên).
   - "order_code": SĐH (vd "6424", "5783-2, 6193-1") hoặc ""
   - "amount": số nguyên VNĐ (ví dụ "20k" -> 20000, "250k" -> 250000, "3.800k" -> 3800000).
   - "carrier_name": nhà xe hoặc ""
   - "package_count": số nguyên hoặc null
   - "notes": ghi chú hoặc ""
   - "category": chọn 1 trong 5 giá trị: "Trả tiền xe / Ship", "Tiền xăng", "Gửi xe", "Mua vật tư / lặt vặt", "Khác".
2. Bỏ qua các dòng trống hoàn toàn ở cuối bảng.
PROMPT;

        $configuredModel = trim((string) config('services.openrouter.default_model', env('OPENROUTER_DEFAULT_MODEL', '')));
        $models = array_values(array_unique(array_filter([
            $configuredModel !== '' && $configuredModel !== 'openrouter/free' ? $configuredModel : null,
            'google/gemini-2.0-flash-001',
            'openai/gpt-4o-mini',
        ])));

        $payloadMessages = [
            [
                'role'    => 'user',
                'content' => [
                    ['type' => 'text', 'text' => $prompt],
                    ['type' => 'image_url', 'image_url' => ['url' => $dataUrl]],
                ],
            ],
        ];

        $rawContent = null;
        $lastErr = 'Không nhận được phản hồi từ AI.';

        foreach ($models as $model) {
            try {
                $resp = Http::withoutVerifying()->withHeaders([
                    'Authorization' => 'Bearer ' . $apiKey,
                    'HTTP-Referer'  => config('app.url', 'https://gervinwood.vn'),
                    'X-Title'       => 'Gervin Wood Expense OCR',
                    'Content-Type'  => 'application/json',
                ])->timeout(45)->post('https://openrouter.ai/api/v1/chat/completions', [
                    'model'       => $model,
                    'messages'    => $payloadMessages,
                    'temperature' => 0.1,
                ]);

                if ($resp->successful()) {
                    $txt = $resp->json('choices.0.message.content');
                    if (is_string($txt) && trim($txt) !== '') {
                        $rawContent = trim($txt);
                        break;
                    }
                } else {
                    $lastErr = $resp->json('error.message') ?? ('HTTP ' . $resp->status());
                }
            } catch (\Throwable $e) {
                $lastErr = $e->getMessage();
            }
        }

        if (!$rawContent) {
            throw new \RuntimeException('AI không đọc được ảnh này: ' . $lastErr);
        }

        // Bóc JSON array từ output của model (trường hợp model bọc trong ```json ... ```)
        $jsonStr = $rawContent;
        if (preg_match('/```(?:json)?\s*(\[[\s\S]*\])\s*```/u', $rawContent, $m)) {
            $jsonStr = $m[1];
        } elseif (preg_match('/(\[[\s\S]*\])/u', $rawContent, $m)) {
            $jsonStr = $m[1];
        }

        $decoded = json_decode($jsonStr, true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('Kết quả AI trả về không đúng định dạng bảng. Vui lòng thử ảnh rõ nét hơn hoặc nhập bảng.');
        }

        $rows = [];
        $lastDate = now()->toDateString();
        $lastContent = '';
        foreach ($decoded as $item) {
            if (!is_array($item)) {
                continue;
            }
            $dateVal = $this->parseDateFlexible($item['expense_date'] ?? null, $lastDate);
            $lastDate = $dateVal;
            $contentVal = trim((string) ($item['content'] ?? ''));
            if (in_array($contentVal, ['"', '""', "''"], true) && $lastContent !== '') {
                $contentVal = $lastContent;
            } elseif ($contentVal !== '') {
                $lastContent = $contentVal;
            }
            $amtVal = VehicleExpense::parseAmountInput($item['amount'] ?? 0);
            if ($contentVal === '' && $amtVal <= 0) {
                continue;
            }

            $rows[] = [
                'expense_date'  => $dateVal,
                'category'      => $this->resolveCategory($contentVal, $item['category'] ?? null),
                'customer_code' => trim((string) ($item['customer_code'] ?? '')),
                'customer_name' => trim((string) ($item['customer_name'] ?? '')),
                'address'       => trim((string) ($item['address'] ?? '')),
                'content'       => $contentVal,
                'order_code'    => trim((string) ($item['order_code'] ?? '')),
                'amount'        => $amtVal,
                'carrier_name'  => trim((string) ($item['carrier_name'] ?? '')),
                'package_count' => $item['package_count'] !== null && $item['package_count'] !== '' ? (int) $item['package_count'] : '',
                'notes'         => trim((string) ($item['notes'] ?? '')),
            ];
        }

        return $rows;
    }

    public function buildTemplateSpreadsheet(): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Chi_Phi_Tien_Xe');

        $headers = [
            'STT', 'Ngày Tháng', 'Mã KH', 'Tên KH', 'Địa chỉ',
            'NỘI DUNG', 'SĐH', 'Số tiền cước', 'Nhà Xe', 'Số Kiện hàng', 'Ghi chú', 'Loại chi phí',
        ];
        $cols = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L'];
        foreach ($headers as $idx => $h) {
            $sheet->setCellValue($cols[$idx] . '1', $h);
        }
        $sheet->getStyle('A1:L1')->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1E293B']],
        ]);

        $samples = [
            [1, '06/12/2026', '', 'Chiến Cường', 'Nghi Lộc', 'Trả ship đi gửi xe bus', '6424', '20k', '', '', '', 'Trả tiền xe / Ship'],
            [2, '', '', 'Docomat', 'Vinh', 'Trả ship đi giao tận xưởng', '5783-2, 6193-1', '40000', '', '', '', 'Trả tiền xe / Ship'],
            [3, '07/12/2026', '', '', '', 'Đổ xăng xe giao hàng', '', '150k', '', '', '', 'Tiền xăng'],
        ];
        foreach ($samples as $rIdx => $rData) {
            $r = 2 + $rIdx;
            foreach ($rData as $cIdx => $val) {
                $sheet->setCellValue($cols[$cIdx] . $r, $val);
            }
        }
        foreach ($cols as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        return $spreadsheet;
    }

    public function buildExportSpreadsheet(Collection $expenses, string $dateLabel): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('So_Chi_Phi');

        $sheet->setCellValue('A1', 'SỔ CHI PHÍ (TIỀN XE, XĂNG, GỬI HÀNG, CHI KHÁC)');
        $sheet->mergeCells('A1:L1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->setCellValue('A2', 'Kỳ: ' . $dateLabel . ' | Ngày xuất: ' . date('d/m/Y H:i') . ' (Không ảnh hưởng công nợ khách hàng)');
        $sheet->mergeCells('A2:L2');
        $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(10);
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $headers = [
            'STT', 'Ngày Tháng', 'Loại chi phí', 'Mã KH', 'Tên KH', 'Địa chỉ',
            'NỘI DUNG', 'SĐH', 'Số tiền (₫)', 'Nhà Xe', 'Số Kiện hàng', 'Ghi chú',
        ];
        $cols = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L'];
        foreach ($headers as $idx => $h) {
            $sheet->setCellValue($cols[$idx] . '4', $h);
        }
        $sheet->getStyle('A4:L4')->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1E293B']],
        ]);
        $sheet->getRowDimension(4)->setRowHeight(26);

        $row = 5;
        $totalAmount = 0.0;
        foreach ($expenses as $idx => $exp) {
            $amt = (float) $exp->amount;
            $totalAmount += $amt;

            $sheet->setCellValue('A' . $row, $idx + 1);
            $sheet->setCellValue('B' . $row, $exp->expense_date ? $exp->expense_date->format('d/m/Y') : '');
            $sheet->setCellValue('C' . $row, $exp->category);
            $sheet->setCellValueExplicit('D' . $row, (string) ($exp->customer_code ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('E' . $row, $exp->customer_name ?: '');
            $sheet->setCellValue('F' . $row, $exp->address ?: '');
            $sheet->setCellValue('G' . $row, $exp->content);
            $sheet->setCellValueExplicit('H' . $row, (string) ($exp->order_code ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('I' . $row, $amt);
            $sheet->setCellValue('J' . $row, $exp->carrier_name ?: '');
            $sheet->setCellValue('K' . $row, $exp->package_count ?? '');
            $sheet->setCellValue('L' . $row, $exp->notes ?: '');
            $row++;
        }

        $sheet->setCellValue('A' . $row, 'TỔNG CỘNG (' . $expenses->count() . ' khoản):');
        $sheet->mergeCells("A{$row}:H{$row}");
        $sheet->setCellValue('I' . $row, $totalAmount);
        $sheet->getStyle("A{$row}:L{$row}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFF1F5F9']],
        ]);
        $sheet->getStyle("I5:I{$row}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle("I5:I{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("A4:L{$row}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        foreach ($cols as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        return $spreadsheet;
    }

    public function parseDateFlexible($raw, string $fallbackDate): string
    {
        $s = trim((string) $raw);
        if ($s === '') {
            return $fallbackDate;
        }

        // Hỗ trợ 6/12/2026 hoặc 06/12/2026 hoặc 6-12-2026
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{2,4})$/', $s, $m)) {
            $day = (int) $m[1];
            $month = (int) $m[2];
            $year = (int) $m[3];
            if ($year < 100) {
                $year += 2000;
            }
            if (checkdate($month, $day, $year)) {
                return sprintf('%04d-%02d-%02d', $year, $month, $day);
            }
        }

        try {
            return Carbon::parse($s)->toDateString();
        } catch (\Throwable) {
            return $fallbackDate;
        }
    }

    public function resolveCategory(string $content, ?string $explicit = null): string
    {
        $exp = trim((string) $explicit);
        if ($exp !== '' && in_array($exp, VehicleExpense::CATEGORIES, true)) {
            return $exp;
        }

        $lower = mb_strtolower($content, 'UTF-8');
        if (str_contains($lower, 'xăng') || str_contains($lower, 'đổ dầu') || str_contains($lower, 'dầu xe')) {
            return 'Tiền xăng';
        }
        if (str_contains($lower, 'ship') || str_contains($lower, 'cước') || str_contains($lower, 'gửi hàng') || str_contains($lower, 'xe bus') || str_contains($lower, 'xe ôm') || str_contains($lower, 'vào bến')) {
            return 'Trả tiền xe / Ship';
        }
        if (str_contains($lower, 'gửi xe') || str_contains($lower, 'bãi xe') || str_contains($lower, 'vé xe')) {
            return 'Gửi xe';
        }
        if (str_contains($lower, 'mua ') || str_contains($lower, 'đinh') || str_contains($lower, 'giấy nhám') || str_contains($lower, 'tay nắm')) {
            return 'Mua vật tư / lặt vặt';
        }

        return 'Trả tiền xe / Ship';
    }

    private function nullIfEmpty($val): ?string
    {
        $s = trim((string) ($val ?? ''));
        return $s === '' ? null : $s;
    }
}
