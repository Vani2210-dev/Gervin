<?php

namespace App\Http\Controllers;

use App\Models\DcStock;
use App\Models\WoodBoard;
use App\Models\WoodBoardType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class DcStockController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();
        abort_unless($user && ($user->can('view dc stock') || $user->hasRole('Admin')), 403);

        $search    = $request->input('search', '');
        $status    = $request->input('status', '');
        $boardType = $request->input('board_type', '');
        $perPage   = (int) $request->input('per_page', 25);

        $query = DcStock::with(['creator', 'boardTypeRel', 'woodBoard'])
            ->orderBy('created_at', 'desc');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('color_code', 'like', "%{$search}%")
                  ->orWhere('board_code', 'like', "%{$search}%")
                  ->orWhere('board_type', 'like', "%{$search}%")
                  ->orWhere('note', 'like', "%{$search}%")
                  ->orWhere('location', 'like', "%{$search}%");
            });
        }

        if ($status) {
            $query->where('status', $status);
        }

        if ($boardType) {
            $boardTypeUpper = mb_strtoupper(trim($boardType));
            $stdTypes = $this->resolveStandardBoardTypes();
            if ($boardType === 'CỐT NHỰA PVC' || $boardType === 'PVC') {
                $query->where(function ($q) use ($stdTypes) {
                    $q->where('board_type', 'like', '%NHỰA%')
                      ->orWhere('board_type', 'like', '%PVC%')
                      ->when($stdTypes['pvc1'], fn ($sub) => $sub->orWhere('wood_board_type_id', $stdTypes['pvc1']->id))
                      ->when($stdTypes['pvc2'], fn ($sub) => $sub->orWhere('wood_board_type_id', $stdTypes['pvc2']->id));
                });
            } elseif ($boardTypeUpper === 'FOIL' || $boardTypeUpper === 'ACRYLIC FOIL') {
                $foilTypeIds = WoodBoardType::where('name', 'like', '%FOIL%')->pluck('id');
                $query->where(function ($q) use ($foilTypeIds) {
                    $q->whereIn('board_type', ['FOIL', 'ACRYLIC FOIL', 'Acrylic Foil'])
                      ->orWhere('board_type', 'like', '%FOIL%')
                      ->when($foilTypeIds->isNotEmpty(), fn ($sub) => $sub->orWhereIn('wood_board_type_id', $foilTypeIds));
                });
            } elseif (str_contains($boardTypeUpper, 'MDF') && !str_contains($boardTypeUpper, '2')) {
                $query->where(function ($q) use ($stdTypes, $boardType) {
                    $q->where('board_type', $boardType)
                      ->orWhere(function ($sub) {
                          $sub->where('board_type', 'like', '%MDF%')
                              ->where('board_type', 'not like', '%2%')
                              ->where('board_type', 'not like', '%FOIL%')
                              ->where('board_type', 'not like', '%PVC%');
                      })
                      ->when($stdTypes['mdf1'], fn ($sub) => $sub->orWhere('wood_board_type_id', $stdTypes['mdf1']->id));
                });
            } elseif (str_contains($boardTypeUpper, 'MDF') && str_contains($boardTypeUpper, '2')) {
                $query->where(function ($q) use ($stdTypes, $boardType) {
                    $q->where('board_type', $boardType)
                      ->orWhere(function ($sub) {
                          $sub->where('board_type', 'like', '%MDF%')
                              ->where('board_type', 'like', '%2%')
                              ->where('board_type', 'not like', '%PVC%')
                              ->where('board_type', 'not like', '%NHỰA%');
                      })
                      ->when($stdTypes['mdf2'], fn ($sub) => $sub->orWhere('wood_board_type_id', $stdTypes['mdf2']->id));
                });
            } else {
                $query->where('board_type', $boardType);
            }
        }

        $this->applyDateFilter($query, $request, 'created_at');

        $stocks = $query->paginate($perPage)->withQueryString();

        // Lấy danh sách Loại ván
        $boardTypes = WoodBoardType::orderBy('display_order')->get();
        $standardTypes = $this->resolveStandardBoardTypes();

        // Lấy danh sách mã màu để gợi ý khi nhập
        $colorCodes = WoodBoard::select('color_code')->distinct()->orderBy('color_code')->pluck('color_code')
            ->merge(DcStock::select('color_code')->distinct()->pluck('color_code'))
            ->filter()->unique()->sort()->values();

        // Thống kê nhanh
        $totalAvailable = DcStock::where('status', 'available')->count();
        $totalUsed      = DcStock::where('status', 'used')->count();
        $totalReserved  = DcStock::where('status', 'reserved')->count();

        return view('dc_stocks.index', compact(
            'stocks', 'colorCodes', 'boardTypes', 'standardTypes', 'search', 'status', 'boardType', 'perPage',
            'totalAvailable', 'totalUsed', 'totalReserved'
        ));
    }

    public function store(Request $request)
    {
        abort_unless(auth()->user()->can('add dc stock'), 403);

        $data = $request->validate([
            'color_code'         => 'required|string|max:50',
            'board_type'         => 'nullable|string|max:100',
            'board_code'         => 'nullable|string|max:100',
            'thickness'          => 'nullable|string|max:50',
            'wood_board_type_id' => 'nullable|integer|exists:wood_board_types,id',
            'note'               => 'nullable|string|max:100',
            'height'             => 'required|integer|min:1',
            'width'              => 'required|integer|min:1',
            'quantity'           => 'required|integer|min:1',
            'location'           => 'nullable|string|max:50',
            'status'             => 'required|in:available,used,reserved',
        ]);

        if (empty($data['board_code'])) {
            $prefix = '';
            if (!empty($data['wood_board_type_id'])) {
                $bt = WoodBoardType::find($data['wood_board_type_id']);
                $prefix = $bt?->prefix ?? '';
                if (empty($data['board_type'])) {
                    $data['board_type'] = $bt?->name;
                }
            }
            $data['board_code'] = $data['color_code'] . $prefix;
        }

        if (empty($data['thickness'])) {
            $data['thickness'] = '17mm';
        }

        $lookup = $this->buildWoodBoardLookupIndex();
        $boardTypesMap = WoodBoardType::all()->keyBy('id');
        $matchedBoard = $this->findMatchingWoodBoard($data['color_code'], $lookup);
        if ($matchedBoard) {
            $data['wood_board_id'] = $matchedBoard->id;
            $data['color_code'] = $matchedBoard->color_code;
            $bt = !empty($data['wood_board_type_id']) ? ($boardTypesMap->get((int)$data['wood_board_type_id']) ?? WoodBoardType::find($data['wood_board_type_id'])) : null;
            if ($bt) {
                if (empty($data['board_type'])) {
                    $data['board_type'] = $bt->name;
                }
                $price = $matchedBoard->prices->firstWhere('wood_board_type_id', $bt->id);
                $data['board_code'] = preg_replace('/\.TP\.PVC\.1M$/i', '.TP.PVC', (string)($price?->code ?: ($matchedBoard->color_code . ($bt->prefix ?? ''))));
            } elseif (empty($request->input('board_code'))) {
                $data['board_code'] = $matchedBoard->color_code;
            }
        }

        if (!empty($data['board_type'])) {
            $data['board_type'] = $this->formatDcBoardType($data['board_type']);
        }

        $data['created_by'] = Auth::id();

        DcStock::create($data);

        return response()->json(['success' => true, 'message' => 'Đã thêm tấm dư vào Kho DC thành công!']);
    }

    public function batchStore(Request $request)
    {
        $user = auth()->user();
        abort_unless($user && ($user->can('add dc stock') || $user->hasRole('Admin')), 403);

        $items = $request->input('items', []);
        if (empty($items) || !is_array($items)) {
            return response()->json(['success' => false, 'message' => 'Không có dữ liệu tấm ván để lưu.'], 422);
        }

        $userId = Auth::id();
        $recordsToInsert = [];
        $savedCount = 0;

        DB::beginTransaction();
        try {
            $lookup = $this->buildWoodBoardLookupIndex();
            foreach ($items as $item) {
                $colorCode = trim((string)($item['color_code'] ?? ''));
                $height = (int)($item['height'] ?? 0);
                $width = (int)($item['width'] ?? 0);
                $quantity = max(1, (int)($item['quantity'] ?? 1));
                $location = trim((string)($item['location'] ?? ''));
                $note = trim((string)($item['note'] ?? ''));
                $thickness = trim((string)($item['thickness'] ?? '17mm')) ?: '17mm';
                $status = in_array($item['status'] ?? '', ['available', 'used', 'reserved']) ? $item['status'] : 'available';

                if (empty($colorCode) || $height <= 0 || $width <= 0) {
                    continue;
                }

                $normalized = $this->resolveNormalizedStockInfo($note, $colorCode, null, null, null, $lookup);

                $recordsToInsert[] = [
                    'color_code'         => $normalized['color_code'],
                    'board_code'         => $normalized['board_code'],
                    'board_type'         => $normalized['board_type'],
                    'wood_board_type_id' => $normalized['wood_board_type_id'],
                    'wood_board_id'      => $normalized['wood_board_id'],
                    'thickness'          => $thickness,
                    'note'               => $note ?: null,
                    'height'             => $height,
                    'width'              => $width,
                    'quantity'           => $quantity,
                    'location'           => $location ?: null,
                    'status'             => $status,
                    'created_by'         => $userId,
                    'created_at'         => now(),
                    'updated_at'         => now(),
                ];

                if (count($recordsToInsert) >= 200) {
                    DcStock::insert($recordsToInsert);
                    $savedCount += count($recordsToInsert);
                    $recordsToInsert = [];
                }
            }

            if (!empty($recordsToInsert)) {
                DcStock::insert($recordsToInsert);
                $savedCount += count($recordsToInsert);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Đã lưu thành công {$savedCount} tấm ván dư vào Kho DC!",
                'count'   => $savedCount,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Lỗi khi lưu dữ liệu: ' . $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, DcStock $dcStock)
    {
        abort_unless(auth()->user()->can('edit dc stock'), 403);

        $data = $request->validate([
            'color_code'         => 'required|string|max:50',
            'board_type'         => 'nullable|string|max:100',
            'board_code'         => 'nullable|string|max:100',
            'thickness'          => 'nullable|string|max:50',
            'wood_board_type_id' => 'nullable|integer|exists:wood_board_types,id',
            'note'               => 'nullable|string|max:100',
            'height'             => 'required|integer|min:1',
            'width'              => 'required|integer|min:1',
            'quantity'           => 'required|integer|min:1',
            'location'           => 'nullable|string|max:50',
            'status'             => 'required|in:available,used,reserved',
        ]);

        if (empty($data['board_code'])) {
            $prefix = '';
            if (!empty($data['wood_board_type_id'])) {
                $bt = WoodBoardType::find($data['wood_board_type_id']);
                $prefix = $bt?->prefix ?? '';
                if (empty($data['board_type'])) {
                    $data['board_type'] = $bt?->name;
                }
            }
            $data['board_code'] = $data['color_code'] . $prefix;
        }

        if (empty($data['thickness'])) {
            $data['thickness'] = '17mm';
        }

        $lookup = $this->buildWoodBoardLookupIndex();
        $matchedBoard = $this->findMatchingWoodBoard($data['color_code'], $lookup);
        if ($matchedBoard) {
            $data['wood_board_id'] = $matchedBoard->id;
            $data['color_code'] = $matchedBoard->color_code;
            $bt = !empty($data['wood_board_type_id']) ? WoodBoardType::find($data['wood_board_type_id']) : null;
            if ($bt) {
                if (empty($data['board_type'])) {
                    $data['board_type'] = $bt->name;
                }
                $price = $matchedBoard->prices->firstWhere('wood_board_type_id', $bt->id);
                $data['board_code'] = preg_replace('/\.TP\.PVC\.1M$/i', '.TP.PVC', (string)($price?->code ?: ($matchedBoard->color_code . ($bt->prefix ?? ''))));
            }
        } else {
            $data['wood_board_id'] = null;
        }

        if (!empty($data['board_type'])) {
            $data['board_type'] = $this->formatDcBoardType($data['board_type']);
        }

        $dcStock->update($data);

        return response()->json(['success' => true, 'message' => 'Đã cập nhật thông tin tấm dư!']);
    }

    public function destroy(DcStock $dcStock)
    {
        abort_unless(auth()->user()->can('delete dc stock'), 403);

        $dcStock->delete();

        return response()->json(['success' => true, 'message' => 'Đã xóa khỏi Kho DC!']);
    }

    public function updateStatus(Request $request, DcStock $dcStock)
    {
        abort_unless(auth()->user()->can('edit dc stock'), 403);

        $request->validate(['status' => 'required|in:available,used,reserved']);
        $dcStock->update(['status' => $request->status]);

        return response()->json(['success' => true]);
    }

    /**
     * Nhập dữ liệu tấm dư từ file Excel / CSV
     */
    public function import(Request $request)
    {
        $user = auth()->user();
        abort_unless($user && ($user->can('add dc stock') || $user->hasRole('Admin')), 403);

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:20480',
        ]);

        $file = $request->file('file');
        $replaceExisting = $request->boolean('replace_existing', false);

        try {
            $spreadsheet = IOFactory::load($file->getRealPath());
            $sheet = $spreadsheet->getActiveSheet();
            $highestRow = $sheet->getHighestRow();

            // Tự động nhận diện dòng tiêu đề
            $headerRow = 1;
            $colMap = [];

            for ($r = 1; $r <= min($highestRow, 10); $r++) {
                $rowVals = [];
                for ($c = 1; $c <= 15; $c++) {
                    $letter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
                    $val = mb_strtolower(trim((string)$sheet->getCell($letter . $r)->getValue()));
                    if ($val) $rowVals[$c] = $val;
                }
                $matched = 0;
                foreach ($rowVals as $c => $val) {
                    if (str_contains($val, 'mã hàng') || str_contains($val, 'color_code') || str_contains($val, 'mã màu')) $matched++;
                    if (str_contains($val, 'cao') || str_contains($val, 'height') || str_contains($val, 'dài')) $matched++;
                    if (str_contains($val, 'rộng') || str_contains($val, 'width')) $matched++;
                    if (str_contains($val, 'số lượng') || str_contains($val, 'quantity') || $val === 'sl') $matched++;
                }
                if ($matched >= 3) {
                    $headerRow = $r;
                    foreach ($rowVals as $c => $val) {
                        if (str_contains($val, 'mã hàng') || str_contains($val, 'color_code')) $colMap['color_code'] = $c;
                        elseif (str_contains($val, 'mã màu') && !isset($colMap['color_code'])) $colMap['color_code'] = $c;
                        elseif (str_contains($val, 'cao') || str_contains($val, 'height') || str_contains($val, 'dài')) $colMap['height'] = $c;
                        elseif (str_contains($val, 'rộng') || str_contains($val, 'width')) $colMap['width'] = $c;
                        elseif (str_contains($val, 'số lượng') || str_contains($val, 'quantity') || $val === 'sl') $colMap['quantity'] = $c;
                        elseif (str_contains($val, 'vị trí') || str_contains($val, 'location')) $colMap['location'] = $c;
                        elseif (str_contains($val, 'ghi chú') || str_contains($val, 'note')) $colMap['note'] = $c;
                        elseif (str_contains($val, 'trạng thái') || str_contains($val, 'status')) $colMap['status'] = $c;
                    }
                    break;
                }
            }

            if (empty($colMap)) {
                $colMap = [
                    'color_code' => 2,
                    'height' => 6,
                    'width' => 7,
                    'quantity' => 8,
                    'location' => 9,
                    'note' => 10,
                ];
                $headerRow = 4;
            }

            $userId = Auth::id();
            $importedCount = 0;

            DB::beginTransaction();

            if ($replaceExisting) {
                DcStock::query()->delete();
            }

            $recordsToInsert = [];
            $prevColorCode = null;
            $lookup = $this->buildWoodBoardLookupIndex();

            for ($row = $headerRow + 1; $row <= $highestRow; $row++) {
                $getVal = function ($key) use ($sheet, $row, $colMap) {
                    if (!isset($colMap[$key])) return null;
                    $letter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colMap[$key]);
                    return trim((string)$sheet->getCell($letter . $row)->getValue());
                };

                $rawColor = $getVal('color_code');
                $colorCode = $rawColor ?: $prevColorCode;
                $height = (int)$getVal('height');
                $width = (int)$getVal('width');
                $quantity = (int)($getVal('quantity') ?: 1);
                $location = $getVal('location');
                $note = $getVal('note');
                $status = $getVal('status') ?: 'available';

                if (empty($colorCode) || $height <= 0 || $width <= 0) {
                    continue;
                }

                if (!empty($rawColor)) {
                    $prevColorCode = $rawColor;
                }

                if ($status === 'Còn hàng' || $status === 'con_hang') $status = 'available';
                elseif ($status === 'Đã dùng' || $status === 'da_dung') $status = 'used';
                elseif ($status === 'Đã đặt' || $status === 'da_dat') $status = 'reserved';

                $normalized = $this->resolveNormalizedStockInfo($note, $colorCode, null, null, null, $lookup);

                $recordsToInsert[] = [
                    'color_code'         => $normalized['color_code'],
                    'board_code'         => $normalized['board_code'],
                    'board_type'         => $normalized['board_type'],
                    'wood_board_type_id' => $normalized['wood_board_type_id'],
                    'wood_board_id'      => $normalized['wood_board_id'],
                    'thickness'          => '17mm',
                    'note'               => $note ?: null,
                    'height'             => $height,
                    'width'              => $width,
                    'quantity'           => $quantity > 0 ? $quantity : 1,
                    'location'           => $location ?: null,
                    'status'             => in_array($status, ['available', 'used', 'reserved']) ? $status : 'available',
                    'created_by'         => $userId,
                    'created_at'         => now(),
                    'updated_at'         => now(),
                ];

                if (count($recordsToInsert) >= 200) {
                    DcStock::insert($recordsToInsert);
                    $importedCount += count($recordsToInsert);
                    $recordsToInsert = [];
                }
            }

            if (!empty($recordsToInsert)) {
                DcStock::insert($recordsToInsert);
                $importedCount += count($recordsToInsert);
            }

            DB::commit();

            return back()->with('success', "Đã nhập thành công {$importedCount} tấm ván dư vào Kho DC!");
        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->with('error', 'Lỗi khi nhập file Excel: ' . $e->getMessage());
        }
    }

    /**
     * Xuất danh sách tấm dư Kho DC ra file Excel
     */
    public function export(Request $request)
    {
        $user = auth()->user();
        abort_unless($user && ($user->can('view dc stock') || $user->hasRole('Admin')), 403);

        $search = $request->input('search', '');
        $status = $request->input('status', '');

        $query = DcStock::with('creator')->orderBy('color_code')->orderBy('height', 'desc');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('color_code', 'like', "%{$search}%")
                  ->orWhere('note', 'like', "%{$search}%")
                  ->orWhere('location', 'like', "%{$search}%");
            });
        }

        if ($status) {
            $query->where('status', $status);
        }

        $this->applyDateFilter($query, $request, 'created_at');

        $stocks = $query->get();

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Kho_DC');

        $sheet->setCellValue('A1', 'DANH SÁCH TẤM VÁN DƯ KHO DC');
        $sheet->mergeCells('A1:L1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setARGB('FFEA580C');
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $headers = [
            'A3' => 'STT',
            'B3' => 'MÃ VÁN / SKU',
            'C3' => 'MÃ MÀU',
            'D3' => 'LOẠI VÁN',
            'E3' => 'ĐỘ DÀY',
            'F3' => 'CAO (mm)',
            'G3' => 'RỘNG (mm)',
            'H3' => 'DIỆN TÍCH (m²)',
            'I3' => 'SỐ LƯỢNG',
            'J3' => 'VỊ TRÍ',
            'K3' => 'TRẠNG THÁI',
            'L3' => 'GHI CHÚ'
        ];
        foreach ($headers as $cell => $val) {
            $sheet->setCellValue($cell, $val);
        }
        $sheet->getStyle('A3:L3')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
        $sheet->getStyle('A3:L3')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFF97316');
        $sheet->getStyle('A3:L3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $r = 4;
        $stt = 1;
        foreach ($stocks as $s) {
            $areaM2 = round(($s->height * $s->width) / 1000000, 3);
            $sheet->setCellValue("A{$r}", $stt++);
            $sheet->setCellValue("B{$r}", $s->board_code ?: $s->color_code);
            $sheet->setCellValue("C{$r}", $s->color_code);
            $sheet->setCellValue("D{$r}", $this->formatDcBoardType($s->board_type ?: ($s->boardTypeRel?->name ?: '—')));
            $sheet->setCellValue("E{$r}", $s->thickness ?: '17mm');
            $sheet->setCellValue("F{$r}", $s->height);
            $sheet->setCellValue("G{$r}", $s->width);
            $sheet->setCellValue("H{$r}", $areaM2);
            $sheet->setCellValue("I{$r}", $s->quantity);
            $sheet->setCellValue("J{$r}", $s->location);
            $sheet->setCellValue("K{$r}", $s->status_label);
            $sheet->setCellValue("L{$r}", $s->note);
            $r++;
        }

        $lastRow = $r - 1;
        if ($lastRow >= 4) {
            $sheet->getStyle("A3:L{$lastRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            $sheet->getStyle("F4:G{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("H4:H{$lastRow}")->getNumberFormat()->setFormatCode('0.000');
            $sheet->getStyle("I4:I{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');
        }

        foreach (range('A', 'L') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $fileName = 'Kho_DC_' . date('Ymd_His') . '.xlsx';
        $writer = new Xlsx($spreadsheet);

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        header('Cache-Control: max-age=0');
        $writer->save('php://output');
        exit;
    }

    /**
     * Xây dựng chỉ mục tra cứu mã màu chuẩn từ Bảng giá tấm (/wood-boards)
     */
    private function buildWoodBoardLookupIndex(): array
    {
        $boards = WoodBoard::with('prices')->get();
        $exactMap = [];
        $noStarMap = [];
        $compactMap = [];
        $originExactMap = [];
        $originNoStarMap = [];

        foreach ($boards as $wb) {
            $code = trim((string)($wb->color_code ?? ''));
            if ($code !== '') {
                $upper = mb_strtoupper($code);
                $exactMap[$upper] = $wb;

                $noStar = str_replace('*', '', $upper);
                if ($noStar !== '') {
                    $noStarMap[$noStar][$wb->id] = $wb;
                }

                $compact = preg_replace('/[\s\-_*]+/u', '', $upper);
                if ($compact !== '') {
                    $compactMap[$compact][$wb->id] = $wb;
                }
            }

            $origin = trim((string)($wb->origin_code ?? ''));
            if ($origin !== '') {
                $originUpper = mb_strtoupper($origin);
                $originExactMap[$originUpper][$wb->id] = $wb;

                $originNoStar = str_replace('*', '', $originUpper);
                if ($originNoStar !== '') {
                    $originNoStarMap[$originNoStar][$wb->id] = $wb;
                }
            }
        }

        return [
            'exact' => $exactMap,
            'no_star' => $noStarMap,
            'compact' => $compactMap,
            'origin_exact' => $originExactMap,
            'origin_no_star' => $originNoStarMap,
        ];
    }

    /**
     * Khớp mã màu Kho DC với mã màu chuẩn trong /wood-boards (ưu tiên khớp chính xác, sau đó bỏ dấu *, khoảng trắng)
     */
    private function findMatchingWoodBoard(?string $rawColor, ?array $lookup = null): ?WoodBoard
    {
        $raw = trim((string)$rawColor);
        if ($raw === '') {
            return null;
        }

        $lookup = $lookup ?? $this->buildWoodBoardLookupIndex();
        $clean = $this->stripBoardTypeSuffixes($raw);
        $upper = mb_strtoupper($clean);

        $candidates = [$upper];
        $gvConverted = preg_replace('/^(?:MDF|PVC)[\s\-_]*(?=[A-Z0-9*])/u', 'GV', $upper);
        if ($gvConverted && $gvConverted !== $upper) {
            $candidates[] = $gvConverted;
        }

        foreach ($candidates as $candidate) {
            if (isset($lookup['exact'][$candidate])) {
                return $lookup['exact'][$candidate];
            }

            $noStar = str_replace('*', '', $candidate);
            if ($noStar !== '' && isset($lookup['no_star'][$noStar]) && count($lookup['no_star'][$noStar]) === 1) {
                return reset($lookup['no_star'][$noStar]);
            }

            $compact = preg_replace('/[\s\-_*]+/u', '', $candidate);
            if ($compact !== '' && isset($lookup['compact'][$compact]) && count($lookup['compact'][$compact]) === 1) {
                return reset($lookup['compact'][$compact]);
            }

            if (isset($lookup['origin_exact'][$candidate]) && count($lookup['origin_exact'][$candidate]) === 1) {
                return reset($lookup['origin_exact'][$candidate]);
            }

            if ($noStar !== '' && isset($lookup['origin_no_star'][$noStar]) && count($lookup['origin_no_star'][$noStar]) === 1) {
                return reset($lookup['origin_no_star'][$noStar]);
            }
        }

        return null;
    }

    private function stripBoardTypeSuffixes(string $raw): string
    {
        $c = trim($raw);
        $c = preg_replace('/\.TP(\.(PVC|1M|2M))*$/i', '', $c);
        $c = preg_replace('/\s*[-_]?\s*(2M|1M|2\s*mặt|1\s*mặt|PVC)$/iu', '', $c);
        return trim($c);
    }

    private function normalizeColorPrefixMdfToGv(string $cleanUpper): string
    {
        if ($cleanUpper === '') {
            return '';
        }

        // Chuyển tiền tố MDF... / PVC... sang GV... (VD: MDF59.TP -> GV59.TP, PVC20.TP.PVC.1M -> GV20.TP.PVC.1M)
        return preg_replace('/^(?:MDF|PVC)[\s\-_]*(?=\d)/u', 'GV', $cleanUpper) ?? $cleanUpper;
    }

    /**
     * Xác định thông tin Loại ván, Mã SKU chuẩn form dựa theo Ghi chú, Loại hiện có và Bảng giá /wood-boards
     */
    private function resolveNormalizedStockInfo(
        ?string $note,
        ?string $rawColor,
        ?string $rawBoardCode = null,
        ?int $existingTypeId = null,
        ?string $existingBoardType = null,
        ?array $woodBoardLookup = null
    ): array {
        $noteLower = mb_strtolower(trim((string)$note));
        $raw = trim((string)($rawColor ?: $rawBoardCode ?: ''));
        $c = $this->stripBoardTypeSuffixes($raw);
        $cleanColor = mb_strtoupper(trim($c));
        if (empty($cleanColor)) {
            $cleanColor = mb_strtoupper($raw);
        }
        $cleanColor = $this->normalizeColorPrefixMdfToGv($cleanColor);

        $matchedBoard = $this->findMatchingWoodBoard($cleanColor, $woodBoardLookup);
        if ($matchedBoard) {
            $cleanColor = $matchedBoard->color_code;
        }

        $standardTypes = $this->resolveStandardBoardTypes();
        $typeMdf1 = $standardTypes['mdf1'];
        $typeMdf2 = $standardTypes['mdf2'];
        $typePvc1 = $standardTypes['pvc1'];
        $typePvc2 = $standardTypes['pvc2'];

        $selectedType = null;
        $skuUpper = mb_strtoupper((string)$rawBoardCode);
        $rawUpper = mb_strtoupper($raw);
        $hasPvcHint = str_contains($skuUpper, 'PVC') || str_contains($rawUpper, 'PVC') || preg_match('/^PVC[\s\-_]*\d/u', $rawUpper);
        $hasMdfPrefix = preg_match('/^MDF[\s\-_]*\d/u', $rawUpper) === 1;

        if ((str_contains($noteLower, 'pvc') || str_contains($noteLower, 'nhựa') || ($hasPvcHint && !str_contains($noteLower, 'mdf'))) && (str_contains($noteLower, '2 mặt') || str_contains($noteLower, '2m'))) {
            $selectedType = $typePvc2;
        } elseif (str_contains($noteLower, 'pvc') || str_contains($noteLower, 'nhựa') || ($hasPvcHint && !str_contains($noteLower, 'mdf') && (str_contains($noteLower, '1 mặt') || str_contains($noteLower, '1m')))) {
            $selectedType = $typePvc1;
        } elseif (str_contains($noteLower, '2 mặt') || str_contains($noteLower, '2m') || str_contains($noteLower, '2 măt') || str_contains($noteLower, '2 mătt')) {
            $selectedType = $typeMdf2;
        } elseif (str_contains($noteLower, '1 mặt') || str_contains($noteLower, '1m') || str_contains($noteLower, 'mdf') || $hasMdfPrefix) {
            $selectedType = $typeMdf1;
        } elseif (str_contains($skuUpper, '.TP.PVC.2M') || str_contains($rawUpper, '.TP.PVC.2M')) {
            $selectedType = $typePvc2;
        } elseif (str_contains($skuUpper, '.TP.PVC') || str_contains($rawUpper, '.TP.PVC') || preg_match('/^PVC[\s\-_]*\d/u', $rawUpper)) {
            $selectedType = $typePvc1;
        } elseif ($existingTypeId) {
            $selectedType = WoodBoardType::find($existingTypeId);
        } elseif (!empty($existingBoardType)) {
            $selectedType = WoodBoardType::where('name', $existingBoardType)->first();
        }

        if (!$selectedType) {
            if (str_contains($skuUpper, '.TP.PVC.2M')) {
                $selectedType = $typePvc2;
            } elseif (str_contains($skuUpper, 'PVC') || str_contains($cleanColor, 'PVC')) {
                $selectedType = $typePvc1;
            } elseif (str_contains($skuUpper, '.TP.2M')) {
                $selectedType = $typeMdf2;
            } else {
                $selectedType = $typeMdf1;
            }
        }

        $typeId = $selectedType?->id ?? ($typeMdf1 ? $typeMdf1->id : 1);
        $boardType = $this->formatDcBoardType($selectedType?->name ?? 'MDF MẶT SAU ACRYLIC');
        $prefix = preg_replace('/\.TP\.PVC\.1M$/i', '.TP.PVC', (string)($selectedType?->prefix ?? '.TP'));
        if (($typeMdf1 && (int)$typeId === (int)$typeMdf1->id) && trim((string)$prefix) === '') {
            $prefix = '.TP';
        }

        $matchedPrice = $matchedBoard ? $matchedBoard->prices->firstWhere('wood_board_type_id', $typeId) : null;
        if ($matchedPrice?->code) {
            $boardCode = $matchedPrice->code;
        } else {
            $boardCode = $cleanColor . $prefix;
        }
        $boardCode = preg_replace('/\.TP\.PVC\.1M$/i', '.TP.PVC', (string)$boardCode);
        if (($hasMdfPrefix || ($typeMdf1 && (int)$typeId === (int)$typeMdf1->id)) && !str_contains(mb_strtoupper((string)$boardCode), '.TP')) {
            $boardCode .= '.TP';
        }

        return [
            'color_code'         => $cleanColor,
            'board_code'         => $boardCode,
            'board_type'         => $boardType,
            'wood_board_type_id' => $typeId,
            'wood_board_id'      => $matchedBoard?->id,
        ];
    }

    /**
     * Nhận diện chính xác ID loại ván chuẩn (MDF 1 mặt / MDF 2 mặt / PVC 1 mặt / PVC 2 mặt)
     * kể cả khi DB đặt tên kiểu "MDF MẶT SAU ACRYLIC", "2 MẶT MDF ACRYLIC" hoặc "MDF 1 MẶT ACRYLIC".
     */
    private function resolveStandardBoardTypes(): array
    {
        $all = WoodBoardType::orderBy('display_order')->orderBy('id')->get();

        $typeMdf1 = $all->first(function ($t) {
            $p = mb_strtoupper(trim((string) $t->prefix));
            $n = mb_strtolower(trim((string) $t->name));
            return $p === '.TP'
                || str_contains($n, 'mdf 1 mặt')
                || (str_contains($n, 'mdf') && str_contains($n, 'mặt sau') && !str_contains($n, '2'));
        }) ?? $all->first(function ($t) {
            $n = mb_strtolower(trim((string) $t->name));
            return str_contains($n, 'mdf') && !str_contains($n, '2') && !str_contains($n, 'pvc') && !str_contains($n, 'nhựa') && !str_contains($n, 'foil');
        });

        $typeMdf2 = $all->first(function ($t) {
            $p = mb_strtoupper(trim((string) $t->prefix));
            $n = mb_strtolower(trim((string) $t->name));
            return $p === '.TP.2M'
                || (str_contains($n, 'mdf') && (str_contains($n, '2 mặt') || str_contains($n, '2m')) && !str_contains($n, 'pvc') && !str_contains($n, 'nhựa'));
        });

        $typePvc1 = $all->first(function ($t) {
            $p = mb_strtoupper(trim((string) $t->prefix));
            $n = mb_strtolower(trim((string) $t->name));
            return in_array($p, ['.TP.PVC', '.TP.PVC.1M'], true)
                || ((str_contains($n, 'nhựa') || str_contains($n, 'pvc')) && !str_contains($n, '2') && !str_contains($n, '9mm') && !str_contains($n, 'foil'));
        });

        $typePvc2 = $all->first(function ($t) {
            $p = mb_strtoupper(trim((string) $t->prefix));
            $n = mb_strtolower(trim((string) $t->name));
            return $p === '.TP.PVC.2M'
                || ((str_contains($n, 'nhựa') || str_contains($n, 'pvc')) && (str_contains($n, '2 mặt') || str_contains($n, '2m')));
        });

        if (!$typePvc2) {
            $typePvc2 = WoodBoardType::firstOrCreate(
                ['name' => 'CỐT NHỰA 2 MẶT ACRYLIC'],
                ['prefix' => '.TP.PVC.2M', 'display_order' => 4]
            );
        }

        return [
            'mdf1' => $typeMdf1,
            'mdf2' => $typeMdf2,
            'pvc1' => $typePvc1,
            'pvc2' => $typePvc2,
        ];
    }

    /**
     * Hiển thị / lưu ngắn gọn tên loại "ACRYLIC FOIL" thành "FOIL" trên Kho DC.
     */
    private function formatDcBoardType(?string $label): string
    {
        $trimmed = trim((string) $label);
        if ($trimmed === '') {
            return '';
        }

        return preg_replace('/\bACRYLIC\s+FOIL\b/iu', 'FOIL', $trimmed) ?? $trimmed;
    }

    /**
     * Đồng bộ toàn bộ mã màu và mã SKU Kho DC theo Bảng giá tấm (/wood-boards)
     */
    public function syncWoodBoards(Request $request)
    {
        $user = auth()->user();
        abort_unless($user && ($user->can('add dc stock') || $user->can('edit dc stock') || $user->hasRole('Admin')), 403);

        $lookup = $this->buildWoodBoardLookupIndex();
        $stocks = DcStock::all();

        $syncedCount = 0;
        $changedCount = 0;
        $mappedColors = [];
        $unmatchedColors = [];

        DB::beginTransaction();
        try {
            foreach ($stocks as $stock) {
                $rawColor = trim((string)($stock->color_code ?: $stock->board_code));
                $matchedBoard = $this->findMatchingWoodBoard($rawColor, $lookup);

                if (! $matchedBoard) {
                    $clean = mb_strtoupper($this->stripBoardTypeSuffixes($rawColor));
                    if ($clean !== '') {
                        $unmatchedColors[$clean] = $clean;
                    }
                    continue;
                }

                $syncedCount++;
                $oldColor = (string)$stock->color_code;
                $oldBoardCode = (string)$stock->board_code;
                $oldWoodBoardId = $stock->wood_board_id;

                $normalized = $this->resolveNormalizedStockInfo(
                    $stock->note,
                    $matchedBoard->color_code,
                    $stock->board_code,
                    $stock->wood_board_type_id,
                    $stock->board_type,
                    $lookup
                );

                if (
                    $oldColor !== $normalized['color_code']
                    || $oldBoardCode !== $normalized['board_code']
                    || (int)$oldWoodBoardId !== (int)$normalized['wood_board_id']
                    || $stock->board_type !== $normalized['board_type']
                    || (int)$stock->wood_board_type_id !== (int)$normalized['wood_board_type_id']
                ) {
                    if (mb_strtoupper($oldColor) !== mb_strtoupper($normalized['color_code'])) {
                        $mappedColors["{$oldColor} -> {$normalized['color_code']}"] = "{$oldColor} -> {$normalized['color_code']}";
                    }
                    $stock->update([
                        'wood_board_id'      => $normalized['wood_board_id'],
                        'color_code'         => $normalized['color_code'],
                        'board_code'         => $normalized['board_code'],
                        'board_type'         => $normalized['board_type'],
                        'wood_board_type_id' => $normalized['wood_board_type_id'],
                    ]);
                    $changedCount++;
                }
            }

            DB::commit();

            $message = "Đã đồng bộ xong! Khớp {$syncedCount}/{$stocks->count()} tấm với Bảng giá (/wood-boards), cập nhật {$changedCount} dòng.";
            if (!empty($mappedColors)) {
                $message .= "\n\nCác mã đã chuẩn hóa: " . implode(', ', array_slice(array_values($mappedColors), 0, 15));
                if (count($mappedColors) > 15) {
                    $message .= ' ... (+' . (count($mappedColors) - 15) . ' mã khác)';
                }
            }
            if (!empty($unmatchedColors)) {
                $message .= "\n\nMã chưa tìm thấy trong Bảng giá (" . count($unmatchedColors) . "): " . implode(', ', array_slice(array_values($unmatchedColors), 0, 15));
                if (count($unmatchedColors) > 15) {
                    $message .= ' ...';
                }
            }

            return response()->json([
                'success'          => true,
                'message'          => $message,
                'synced_count'     => $syncedCount,
                'changed_count'    => $changedCount,
                'mapped_colors'    => array_values($mappedColors),
                'unmatched_colors' => array_values($unmatchedColors),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Lỗi khi đồng bộ từ Bảng giá: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Tự động chuẩn hóa Loại ván và Mã SKU theo Ghi chú
     */
    public function normalizeTypes(Request $request)
    {
        $user = auth()->user();
        abort_unless($user && ($user->can('add dc stock') || $user->hasRole('Admin')), 403);

        $lookup = $this->buildWoodBoardLookupIndex();
        $stocks = DcStock::all();
        $updatedCount = 0;

        DB::beginTransaction();
        try {
            foreach ($stocks as $stock) {
                $normalized = $this->resolveNormalizedStockInfo(
                    $stock->note,
                    $stock->color_code,
                    $stock->board_code,
                    $stock->wood_board_type_id,
                    $stock->board_type,
                    $lookup
                );

                $stock->color_code         = $normalized['color_code'];
                $stock->board_code         = $normalized['board_code'];
                $stock->board_type         = $normalized['board_type'];
                $stock->wood_board_type_id = $normalized['wood_board_type_id'];
                $stock->wood_board_id      = $normalized['wood_board_id'];
                if (empty($stock->thickness)) {
                    $stock->thickness = '17mm';
                }
                $stock->save();
                $updatedCount++;
            }

            DB::commit();

            return response()->json([
                'success'       => true,
                'message'       => "Đã chuyển đổi và chuẩn hóa thành công {$updatedCount} tấm ván trong Kho DC!",
                'updated_count' => $updatedCount
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Lỗi khi chuẩn hóa: ' . $e->getMessage()
            ], 500);
        }
    }
}
