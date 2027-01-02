<?php

namespace App\Http\Controllers;

use App\Models\TaxProduct;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class TaxProductController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:view invoice|issue invoice', ['only' => ['index', 'export']]);
        $this->middleware('permission:issue invoice', ['only' => ['store', 'update', 'destroy', 'bulkDestroy', 'upsertAjax', 'import']]);
    }

    public function index(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $nature = trim((string) $request->input('nature', ''));
        $perPage = max(10, min(500, (int) $request->input('per_page', 50)));

        $query = TaxProduct::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%");
                });
            })
            ->when($nature !== '', fn ($q) => $q->where('nature', $nature))
            ->orderBy('code')
            ->orderBy('id');

        $products = $query->paginate($perPage)->withQueryString();
        $totalCount = TaxProduct::count();
        $natures = TaxProduct::select('nature')->distinct()->orderBy('nature')->pluck('nature');

        return view('invoices.tax_products', compact('products', 'search', 'nature', 'perPage', 'totalCount', 'natures'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'code'      => 'required|string|max:100',
            'nature'    => 'nullable|string|max:100',
            'name'      => 'required|string|max:500',
            'unit_name' => 'nullable|string|max:64',
        ]);

        $code = trim($data['code']);
        $norm = TaxProduct::normalizeCode($code);
        $existing = TaxProduct::all(['id', 'code'])->first(fn ($p) => TaxProduct::normalizeCode($p->code) === $norm);

        if ($existing) {
            $existing->update([
                'code'      => $code,
                'nature'    => trim((string) ($data['nature'] ?? '')) ?: 'Hàng hóa',
                'name'      => trim($data['name']),
                'unit_name' => trim((string) ($data['unit_name'] ?? '')) ?: $existing->unit_name,
            ]);
            return redirect()->back()->with('success', "Đã cập nhật hàng hóa thuế {$code}.");
        }

        TaxProduct::create([
            'code'      => $code,
            'nature'    => trim((string) ($data['nature'] ?? '')) ?: 'Hàng hóa',
            'name'      => trim($data['name']),
            'unit_name' => trim((string) ($data['unit_name'] ?? '')) ?: null,
        ]);

        return redirect()->back()->with('success', "Đã thêm hàng hóa thuế {$code}.");
    }

    public function update(Request $request, TaxProduct $taxProduct)
    {
        $data = $request->validate([
            'code'      => 'required|string|max:100|unique:tax_products,code,' . $taxProduct->id,
            'nature'    => 'nullable|string|max:100',
            'name'      => 'required|string|max:500',
            'unit_name' => 'nullable|string|max:64',
        ]);

        $taxProduct->update([
            'code'      => trim($data['code']),
            'nature'    => trim((string) ($data['nature'] ?? '')) ?: 'Hàng hóa',
            'name'      => trim($data['name']),
            'unit_name' => trim((string) ($data['unit_name'] ?? '')) ?: null,
        ]);

        return redirect()->back()->with('success', "Đã cập nhật hàng hóa thuế {$taxProduct->code}.");
    }

    public function destroy(TaxProduct $taxProduct)
    {
        $code = $taxProduct->code;
        $taxProduct->delete();
        return redirect()->back()->with('success', "Đã xóa hàng hóa thuế {$code}.");
    }

    public function bulkDestroy(Request $request)
    {
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('ids', []))));
        if (empty($ids)) {
            return redirect()->back()->with('error', 'Chưa chọn dòng nào để xóa.');
        }
        $deleted = TaxProduct::whereIn('id', $ids)->delete();
        return redirect()->back()->with('success', "Đã xóa {$deleted} hàng hóa thuế.");
    }

    /**
     * Lưu/cập nhật nhanh hàng hóa thuế trực tiếp từ màn hình xuất hóa đơn /invoices/prepare.
     */
    public function upsertAjax(Request $request)
    {
        $data = $request->validate([
            'code'      => 'required|string|max:100',
            'name'      => 'required|string|max:500',
            'nature'    => 'nullable|string|max:100',
            'unit_name' => 'nullable|string|max:64',
        ]);

        $code = trim($data['code']);
        $name = trim($data['name']);
        $nature = trim((string) ($data['nature'] ?? '')) ?: 'Hàng hóa';
        $unit = trim((string) ($data['unit_name'] ?? '')) ?: null;

        $norm = TaxProduct::normalizeCode($code);
        $product = TaxProduct::all(['id', 'code', 'nature', 'name', 'unit_name'])
            ->first(fn ($p) => TaxProduct::normalizeCode($p->code) === $norm);

        if ($product) {
            $product->update([
                'code'      => $code,
                'name'      => $name,
                'nature'    => $nature,
                'unit_name' => $unit ?? $product->unit_name,
            ]);
            $isNew = false;
        } else {
            $product = TaxProduct::create([
                'code'      => $code,
                'name'      => $name,
                'nature'    => $nature,
                'unit_name' => $unit,
            ]);
            $isNew = true;
        }

        return response()->json([
            'ok'      => true,
            'is_new'  => $isNew,
            'message' => ($isNew ? 'Đã lưu hàng hóa thuế mới: ' : 'Đã cập nhật hàng hóa thuế: ') . $product->code,
            'product' => [
                'id'              => $product->id,
                'code'            => $product->code,
                'normalized_code' => TaxProduct::normalizeCode($product->code),
                'nature'          => $product->nature,
                'name'            => $product->name,
                'unit_name'       => $product->unit_name,
            ],
        ]);
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:20480',
        ]);

        $spreadsheet = IOFactory::load($request->file('file')->getRealPath());
        $sheet = $spreadsheet->getActiveSheet();
        $highestRow = $sheet->getHighestDataRow();
        $highestColIdx = max(4, Coordinate::columnIndexFromString($sheet->getHighestDataColumn()));

        $headerRowIdx = null;
        $colMap = [];
        for ($r = 1; $r <= min(15, $highestRow); $r++) {
            $rowTexts = [];
            for ($c = 1; $c <= $highestColIdx; $c++) {
                $val = trim((string) $sheet->getCell([$c, $r])->getFormattedValue());
                $rowTexts[$c] = $this->normalizeHeader($val);
            }
            $joined = implode(' | ', $rowTexts);
            if (str_contains($joined, 'ma hang hoa') && str_contains($joined, 'ten hang hoa')) {
                $headerRowIdx = $r;
                foreach ($rowTexts as $colIdx => $norm) {
                    if (str_contains($norm, 'tinh chat')) $colMap['nature'] = $colIdx;
                    elseif (str_contains($norm, 'ma hang hoa') || $norm === 'ma') $colMap['code'] = $colIdx;
                    elseif (str_contains($norm, 'ten hang hoa') || $norm === 'ten') $colMap['name'] = $colIdx;
                    elseif (str_contains($norm, 'don vi') || $norm === 'dvt') $colMap['unit_name'] = $colIdx;
                }
                break;
            }
        }

        if ($headerRowIdx === null) {
            return redirect()->back()->with('error', 'Không nhận diện được dòng tiêu đề (cần có cột Mã hàng hóa và Tên hàng hóa).');
        }

        $colMap += ['nature' => 2, 'code' => 3, 'name' => 4, 'unit_name' => null];

        $existingByNorm = [];
        foreach (TaxProduct::all(['id', 'code']) as $tp) {
            $existingByNorm[TaxProduct::normalizeCode($tp->code)] = $tp->code;
        }

        $upsertRows = [];
        $now = now();
        $skipped = 0;

        for ($r = $headerRowIdx + 1; $r <= $highestRow; $r++) {
            $code = trim((string) $sheet->getCell([$colMap['code'], $r])->getFormattedValue());
            $name = trim((string) $sheet->getCell([$colMap['name'], $r])->getFormattedValue());
            $nature = $colMap['nature'] ? trim((string) $sheet->getCell([$colMap['nature'], $r])->getFormattedValue()) : 'Hàng hóa';
            $unit = $colMap['unit_name'] ? trim((string) $sheet->getCell([$colMap['unit_name'], $r])->getFormattedValue()) : null;

            if ($code === '' && $name === '') {
                continue;
            }
            if ($code === '' || $name === '') {
                $skipped++;
                continue;
            }

            $norm = TaxProduct::normalizeCode($code);
            $targetCode = $existingByNorm[$norm] ?? $code;
            $existingByNorm[$norm] = $targetCode;

            $upsertRows[$targetCode] = [
                'code'       => $targetCode,
                'nature'     => $nature !== '' ? $nature : 'Hàng hóa',
                'name'       => mb_substr($name, 0, 500, 'UTF-8'),
                'unit_name'  => $unit !== '' ? $unit : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $rows = array_values($upsertRows);
        DB::transaction(function () use ($rows) {
            foreach (array_chunk($rows, 200) as $chunk) {
                DB::table('tax_products')->upsert($chunk, ['code'], ['nature', 'name', 'unit_name', 'updated_at']);
            }
        });

        $msg = 'Đã import ' . count($rows) . ' hàng hóa thuế thành công.';
        if ($skipped > 0) {
            $msg .= " Bỏ qua {$skipped} dòng thiếu mã hoặc tên.";
        }
        return redirect()->back()->with('success', $msg);
    }

    public function export(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $nature = trim((string) $request->input('nature', ''));

        $rows = TaxProduct::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%");
                });
            })
            ->when($nature !== '', fn ($q) => $q->where('nature', $nature))
            ->orderBy('code')
            ->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('EXPORT_HANG_HOA');

        $sheet->mergeCells('A2:D2')->setCellValue('A2', 'THÔNG TIN HÀNG HÓA');
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $sheet->mergeCells('A3:D3')->setCellValue('A3', 'Ngày báo cáo: ' . now()->format('d/m/Y H:i'));

        $sheet->fromArray(['STT', 'Tính chất', 'Mã hàng hóa', 'Tên hàng hóa'], null, 'A5');
        $sheet->getStyle('A5:D5')->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '8DB4E2']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $r = 6;
        foreach ($rows as $idx => $p) {
            $sheet->setCellValue("A{$r}", $idx + 1);
            $sheet->setCellValue("B{$r}", $p->nature);
            $sheet->setCellValue("C{$r}", $p->code);
            $sheet->setCellValue("D{$r}", $p->name);
            $r++;
        }

        $sheet->getColumnDimension('A')->setWidth(8);
        $sheet->getColumnDimension('B')->setWidth(14);
        $sheet->getColumnDimension('C')->setWidth(18);
        $sheet->getColumnDimension('D')->setWidth(90);

        $writer = new Xlsx($spreadsheet);
        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, 'Hang_hoa_thue_' . date('Ymd_His') . '.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function normalizeHeader(string $str): string
    {
        $str = mb_strtolower(trim($str), 'UTF-8');
        $map = [
            'à' => 'a', 'á' => 'a', 'ạ' => 'a', 'ả' => 'a', 'ã' => 'a', 'â' => 'a', 'ầ' => 'a', 'ấ' => 'a', 'ậ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a', 'ă' => 'a', 'ằ' => 'a', 'ắ' => 'a', 'ặ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a',
            'è' => 'e', 'é' => 'e', 'ẹ' => 'e', 'ẻ' => 'e', 'ẽ' => 'e', 'ê' => 'e', 'ề' => 'e', 'ế' => 'e', 'ệ' => 'e', 'ể' => 'e', 'ễ' => 'e',
            'ì' => 'i', 'í' => 'i', 'ị' => 'i', 'ỉ' => 'i', 'ĩ' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ọ' => 'o', 'ỏ' => 'o', 'õ' => 'o', 'ô' => 'o', 'ồ' => 'o', 'ố' => 'o', 'ộ' => 'o', 'ổ' => 'o', 'ỗ' => 'o', 'ơ' => 'o', 'ờ' => 'o', 'ớ' => 'o', 'ợ' => 'o', 'ở' => 'o', 'ỡ' => 'o',
            'ù' => 'u', 'ú' => 'u', 'ụ' => 'u', 'ủ' => 'u', 'ũ' => 'u', 'ư' => 'u', 'ừ' => 'u', 'ứ' => 'u', 'ự' => 'u', 'ử' => 'u', 'ữ' => 'u',
            'ỳ' => 'y', 'ý' => 'y', 'ỵ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y',
            'đ' => 'd',
        ];
        return preg_replace('/\s+/', ' ', strtr($str, $map));
    }
}
