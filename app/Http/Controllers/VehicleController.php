<?php

namespace App\Http\Controllers;

use App\Models\Vehicle;
use App\Models\VehicleExpense;
use App\Models\VehicleFuelLog;
use App\Services\VehicleExpenseService;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class VehicleController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Danh sách xe và tổng hợp chi phí/nhiên liệu
     */
    public function index(Request $request)
    {
        $activeTab = $request->input('tab', 'expenses');
        if (!in_array($activeTab, ['expenses', 'vehicles'], true)) {
            $activeTab = 'expenses';
        }

        $dateFilter = $this->getDateFilterParams($request);
        $hasDateFilter = !empty($dateFilter['start_date']) || !empty($dateFilter['end_date']);
        $dateLabel = $dateFilter['label'];

        $query = Vehicle::query()->with(['fuelLogs' => function ($q) use ($dateFilter, $hasDateFilter) {
            if ($hasDateFilter) {
                if ($dateFilter['start_date']) $q->where('date', '>=', $dateFilter['start_date']);
                if ($dateFilter['end_date'])   $q->where('date', '<=', $dateFilter['end_date']);
            }
        }]);

        if ($request->filled('keyword')) {
            $kw = $request->keyword;
            $query->where(function ($q) use ($kw) {
                $q->where('plate_number', 'like', "%{$kw}%")
                  ->orWhere('name', 'like', "%{$kw}%")
                  ->orWhere('driver_name', 'like', "%{$kw}%")
                  ->orWhere('driver_phone', 'like', "%{$kw}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('fuel_type')) {
            $query->where('fuel_type', $request->fuel_type);
        }

        $vehicles = $query->latest('id')->get();

        // Tính các chỉ số cho từng xe
        foreach ($vehicles as $vehicle) {
            $fuelOnly = $vehicle->fuelLogs->where('type', 'fuel');
            $vehicle->total_liters = $fuelOnly->sum('liters');
            $vehicle->total_fuel_cost = $fuelOnly->sum('total_price');

            // Tính km kể từ lần thay dầu gần nhất
            $oilChangeLogs = $vehicle->fuelLogs->where('type', 'oil_change')->sortByDesc('date');
            $lastOilLog = $oilChangeLogs->first();
            $lastOilKm = $lastOilLog ? $lastOilLog->odometer_km : ($vehicle->last_oil_change_km ?? $vehicle->initial_km ?? 0);
            
            $vehicle->current_km_since_oil = max(0, $vehicle->current_km - $lastOilKm);
            $vehicle->oil_interval = $vehicle->oil_change_interval_km ?: 5000;
            $vehicle->oil_remaining = max(0, $vehicle->oil_interval - $vehicle->current_km_since_oil);
            $vehicle->oil_percent = min(100, round(($vehicle->current_km_since_oil / $vehicle->oil_interval) * 100));

            // Hiệu suất trung bình km/lít
            $logsWithTrip = $fuelOnly->whereNotNull('trip_km')->where('trip_km', '>', 0);
            $sumTrip = $logsWithTrip->sum('trip_km');
            $sumLiters = $logsWithTrip->sum('liters');
            $vehicle->avg_km_per_liter = $sumLiters > 0 ? round($sumTrip / $sumLiters, 2) : 0;
        }

        // Thống kê tổng hợp toàn đội xe
        $totalVehicles = $vehicles->count();
        $activeVehicles = $vehicles->where('status', 'active')->count();
        $needOilChangeCount = $vehicles->filter(fn($v) => $v->current_km_since_oil >= ($v->oil_interval - 500))->count();
        $totalAllCost = $vehicles->sum('total_fuel_cost');
        $totalAllLiters = $vehicles->sum('total_liters');

        // Dữ liệu Tab Chi phí (Tách biệt hoàn toàn công nợ khách hàng)
        $expenseService = app(VehicleExpenseService::class);
        $expenseService->ensureTableExists();

        $expQuery = $this->buildExpenseQuery($request, $dateFilter);
        $expenseTotalAmount = (float) (clone $expQuery)->sum('amount');
        $expenseCount = (int) (clone $expQuery)->count();
        $expenseShippingAmount = (float) (clone $expQuery)->where('category', 'Trả tiền xe / Ship')->sum('amount');
        $expenseOtherAmount = max(0, $expenseTotalAmount - $expenseShippingAmount);

        $expPerPage = max(10, min(200, (int) $request->input('per_page', 50)));
        $expenses = $expQuery
            ->orderBy('expense_date', 'desc')
            ->orderBy('id', 'desc')
            ->paginate($expPerPage)
            ->withQueryString();

        $expenseCategories = VehicleExpense::CATEGORIES;

        return view('vehicles.index', compact(
            'activeTab',
            'dateLabel',
            'vehicles',
            'totalVehicles',
            'activeVehicles',
            'needOilChangeCount',
            'totalAllCost',
            'totalAllLiters',
            'expenses',
            'expPerPage',
            'expenseTotalAmount',
            'expenseCount',
            'expenseShippingAmount',
            'expenseOtherAmount',
            'expenseCategories'
        ));
    }

    /**
     * Thêm xe mới
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'plate_number' => 'required|string|max:50|unique:vehicles,plate_number',
            'name' => 'required|string|max:191',
            'driver_name' => 'nullable|string|max:191',
            'driver_phone' => 'nullable|string|max:50',
            'fuel_type' => 'required|string|max:50',
            'initial_km' => 'nullable|numeric|min:0',
            'oil_change_interval_km' => 'nullable|numeric|min:1000',
            'status' => 'required|string|in:active,maintenance,inactive',
            'notes' => 'nullable|string',
        ]);

        $initialKm = $request->initial_km ? (float)$request->initial_km : 0;

        $vehicle = Vehicle::create([
            'plate_number' => mb_strtoupper(trim($request->plate_number)),
            'name' => trim($request->name),
            'driver_name' => $request->driver_name ? trim($request->driver_name) : null,
            'driver_phone' => $request->driver_phone ? trim($request->driver_phone) : null,
            'fuel_type' => $request->fuel_type,
            'initial_km' => $initialKm,
            'current_km' => $initialKm,
            'oil_change_interval_km' => $request->oil_change_interval_km ?: 5000,
            'last_oil_change_km' => $initialKm,
            'status' => $request->status,
            'notes' => $request->notes,
        ]);

        return redirect()->route('vehicles.show', $vehicle->id)->with('success', "Đã thêm phương tiện [{$vehicle->plate_number}] thành công!");
    }

    /**
     * Chi tiết xe & Bảng nhật ký đổ dầu / thay dầu
     */
    public function show(Vehicle $vehicle, Request $request)
    {
        $query = $vehicle->fuelLogs()->orderBy('date', 'asc')->orderBy('id', 'asc');

        if ($request->filled('from_date')) {
            $query->whereDate('date', '>=', $request->from_date);
        }
        if ($request->filled('to_date')) {
            $query->whereDate('date', '<=', $request->to_date);
        }
        if ($request->filled('log_type')) {
            $query->where('type', $request->log_type);
        }

        $logs = $query->get();

        // Tính các chỉ số tổng hợp cho xe này
        $allLogs = $vehicle->fuelLogs;
        $fuelLogs = $allLogs->where('type', 'fuel');
        $totalLiters = $fuelLogs->sum('liters');
        $totalExpense = $fuelLogs->sum('total_price');

        $oilChangeLogs = $allLogs->where('type', 'oil_change')->sortByDesc('date');
        $lastOilLog = $oilChangeLogs->first();
        $lastOilKm = $lastOilLog ? $lastOilLog->odometer_km : ($vehicle->last_oil_change_km ?? $vehicle->initial_km ?? 0);
        $lastOilDate = $lastOilLog ? $lastOilLog->date : $vehicle->last_oil_change_date;

        $kmSinceOil = max(0, $vehicle->current_km - $lastOilKm);
        $oilInterval = $vehicle->oil_change_interval_km ?: 5000;
        $kmUntilNextOil = max(0, $oilInterval - $kmSinceOil);
        $oilPercent = min(100, round(($kmSinceOil / $oilInterval) * 100));

        // Quãng đường đã tính toán hiệu suất
        $validTripLogs = $fuelLogs->whereNotNull('trip_km')->where('trip_km', '>', 0);
        $totalDistanceLogged = $validTripLogs->sum('trip_km');
        $totalLitersForTrip = $validTripLogs->sum('liters');
        $avgKmPerLiter = $totalLitersForTrip > 0 ? round($totalDistanceLogged / $totalLitersForTrip, 2) : 0;

        return view('vehicles.show', compact(
            'vehicle',
            'logs',
            'totalLiters',
            'totalExpense',
            'lastOilKm',
            'lastOilDate',
            'kmSinceOil',
            'oilInterval',
            'kmUntilNextOil',
            'oilPercent',
            'avgKmPerLiter'
        ));
    }

    /**
     * Cập nhật thông tin xe
     */
    public function update(Request $request, Vehicle $vehicle)
    {
        $validated = $request->validate([
            'plate_number' => 'required|string|max:50|unique:vehicles,plate_number,' . $vehicle->id,
            'name' => 'required|string|max:191',
            'driver_name' => 'nullable|string|max:191',
            'driver_phone' => 'nullable|string|max:50',
            'fuel_type' => 'required|string|max:50',
            'initial_km' => 'nullable|numeric|min:0',
            'oil_change_interval_km' => 'nullable|numeric|min:1000',
            'status' => 'required|string|in:active,maintenance,inactive',
            'notes' => 'nullable|string',
        ]);

        $vehicle->update([
            'plate_number' => mb_strtoupper(trim($request->plate_number)),
            'name' => trim($request->name),
            'driver_name' => $request->driver_name ? trim($request->driver_name) : null,
            'driver_phone' => $request->driver_phone ? trim($request->driver_phone) : null,
            'fuel_type' => $request->fuel_type,
            'initial_km' => $request->initial_km ? (float)$request->initial_km : 0,
            'oil_change_interval_km' => $request->oil_change_interval_km ?: 5000,
            'status' => $request->status,
            'notes' => $request->notes,
        ]);

        $vehicle->recalculateLogs();

        return redirect()->back()->with('success', "Cập nhật thông tin xe [{$vehicle->plate_number}] thành công!");
    }

    /**
     * Xóa xe
     */
    public function destroy(Vehicle $vehicle)
    {
        $plate = $vehicle->plate_number;
        $vehicle->delete();

        return redirect()->route('vehicles.index', ['tab' => 'vehicles'])->with('success', "Đã xóa phương tiện [{$plate}] thành công!");
    }

    /**
     * Thêm nhật ký đổ dầu / thay dầu
     */
    public function storeFuelLog(Request $request, Vehicle $vehicle)
    {
        $request->validate([
            'date' => 'required|date',
            'type' => 'required|in:fuel,oil_change,maintenance',
            'odometer_km' => 'nullable|numeric|min:0',
            'liters' => 'nullable|numeric|min:0',
            'unit_price' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
        ]);

        $odometer = $request->odometer_km !== null ? (float)$request->odometer_km : null;
        $liters = $request->liters !== null ? (float)$request->liters : null;
        $unitPrice = $request->unit_price !== null ? (float)$request->unit_price : null;
        $totalPrice = ($liters !== null && $unitPrice !== null) ? round($liters * $unitPrice) : null;

        VehicleFuelLog::create([
            'vehicle_id' => $vehicle->id,
            'date' => $request->date,
            'type' => $request->type,
            'odometer_km' => $odometer,
            'liters' => $liters,
            'unit_price' => $unitPrice,
            'total_price' => $totalPrice,
            'notes' => $request->notes,
        ]);

        $vehicle->recalculateLogs();

        $actionText = match ($request->type) {
            'oil_change' => 'Ghi nhận Thay dầu máy',
            'maintenance' => 'Ghi nhận Bảo dưỡng',
            default => 'Thêm nhật ký đổ xăng/dầu'
        };

        return redirect()->back()->with('success', "{$actionText} thành công!");
    }

    /**
     * Cập nhật nhật ký đổ dầu / thay dầu
     */
    public function updateFuelLog(Request $request, Vehicle $vehicle, VehicleFuelLog $fuelLog)
    {
        $request->validate([
            'date' => 'required|date',
            'type' => 'required|in:fuel,oil_change,maintenance',
            'odometer_km' => 'nullable|numeric|min:0',
            'liters' => 'nullable|numeric|min:0',
            'unit_price' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
        ]);

        $odometer = $request->odometer_km !== null ? (float)$request->odometer_km : null;
        $liters = $request->liters !== null ? (float)$request->liters : null;
        $unitPrice = $request->unit_price !== null ? (float)$request->unit_price : null;
        $totalPrice = ($liters !== null && $unitPrice !== null) ? round($liters * $unitPrice) : null;

        $fuelLog->update([
            'date' => $request->date,
            'type' => $request->type,
            'odometer_km' => $odometer,
            'liters' => $liters,
            'unit_price' => $unitPrice,
            'total_price' => $totalPrice,
            'notes' => $request->notes,
        ]);

        $vehicle->recalculateLogs();

        return redirect()->back()->with('success', "Cập nhật bản ghi ngày {$request->date} thành công!");
    }

    /**
     * Xóa nhật ký đổ dầu / thay dầu
     */
    public function destroyFuelLog(Vehicle $vehicle, VehicleFuelLog $fuelLog)
    {
        $fuelLog->delete();
        $vehicle->recalculateLogs();

        return redirect()->back()->with('success', "Đã xóa bản ghi nhật ký thành công!");
    }

    // ==================== SỔ CHI PHÍ (TIỀN XE, XĂNG, GỬI HÀNG, CHI KHÁC) ====================

    private function buildExpenseQuery(Request $request, array $dateFilter)
    {
        $query = VehicleExpense::query();

        if (!empty($dateFilter['start_date'])) {
            $query->whereDate('expense_date', '>=', $dateFilter['start_date']);
        }
        if (!empty($dateFilter['end_date'])) {
            $query->whereDate('expense_date', '<=', $dateFilter['end_date']);
        }

        if ($request->filled('exp_category')) {
            $query->where('category', $request->exp_category);
        }

        if ($request->filled('exp_search')) {
            $kw = trim((string) $request->exp_search);
            $query->where(function ($q) use ($kw) {
                $q->where('customer_code', 'like', "%{$kw}%")
                  ->orWhere('customer_name', 'like', "%{$kw}%")
                  ->orWhere('address', 'like', "%{$kw}%")
                  ->orWhere('content', 'like', "%{$kw}%")
                  ->orWhere('order_code', 'like', "%{$kw}%")
                  ->orWhere('carrier_name', 'like', "%{$kw}%")
                  ->orWhere('notes', 'like', "%{$kw}%");
            });
        }

        return $query;
    }

    /**
     * Lưu nhanh 1 dòng hoặc nhiều dòng chi phí (JSON hoặc Form POST).
     */
    public function storeExpensesBatch(Request $request, VehicleExpenseService $expenseService)
    {
        $rows = $request->input('rows');
        if (!is_array($rows) || empty($rows)) {
            $rows = [[
                'expense_date'  => $request->input('expense_date'),
                'category'      => $request->input('category'),
                'customer_code' => $request->input('customer_code'),
                'customer_name' => $request->input('customer_name'),
                'address'       => $request->input('address'),
                'content'       => $request->input('content'),
                'order_code'    => $request->input('order_code'),
                'amount'        => $request->input('amount'),
                'carrier_name'  => $request->input('carrier_name'),
                'package_count' => $request->input('package_count'),
                'notes'         => $request->input('notes'),
            ]];
        }

        $count = $expenseService->saveBatch($rows, auth()->id());

        if ($request->expectsJson() || $request->isJson()) {
            if ($count <= 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Chưa có dòng chi phí hợp lệ (vui lòng nhập Nội dung hoặc Số tiền).',
                ], 422);
            }
            return response()->json([
                'success' => true,
                'count'   => $count,
                'message' => "Đã lưu thành công {$count} khoản chi phí!",
            ]);
        }

        if ($count <= 0) {
            return redirect()->route('vehicles.index', ['tab' => 'expenses'])
                ->with('error', 'Vui lòng nhập Nội dung hoặc Số tiền hợp lệ.');
        }

        return redirect()->route('vehicles.index', ['tab' => 'expenses'])
            ->with('success', "Đã thêm thành công {$count} khoản chi phí!");
    }

    public function updateExpense(Request $request, VehicleExpense $expense, VehicleExpenseService $expenseService)
    {
        $request->validate([
            'expense_date'  => 'required|date',
            'content'       => 'required|string|max:500',
            'amount'        => 'required',
        ]);

        $amount = VehicleExpense::parseAmountInput($request->input('amount'));
        $pkgRaw = trim((string) $request->input('package_count', ''));

        $expense->update([
            'expense_date'  => $expenseService->parseDateFlexible($request->input('expense_date'), now()->toDateString()),
            'category'      => $expenseService->resolveCategory($request->input('content'), $request->input('category')),
            'customer_code' => $request->filled('customer_code') ? trim((string) $request->customer_code) : null,
            'customer_name' => $request->filled('customer_name') ? trim((string) $request->customer_name) : null,
            'address'       => $request->filled('address') ? trim((string) $request->address) : null,
            'content'       => trim((string) $request->content),
            'order_code'    => $request->filled('order_code') ? trim((string) $request->order_code) : null,
            'amount'        => $amount,
            'carrier_name'  => $request->filled('carrier_name') ? trim((string) $request->carrier_name) : null,
            'package_count' => ($pkgRaw !== '' && is_numeric($pkgRaw)) ? (int) $pkgRaw : null,
            'notes'         => $request->filled('notes') ? trim((string) $request->notes) : null,
        ]);

        return redirect()->route('vehicles.index', array_merge(['tab' => 'expenses'], $request->only(['exp_search', 'exp_category', 'date_preset', 'start_date', 'end_date', 'date_val'])))
            ->with('success', 'Đã cập nhật khoản chi phí thành công!');
    }

    public function destroyExpense(Request $request, VehicleExpense $expense)
    {
        $expense->delete();

        return redirect()->route('vehicles.index', ['tab' => 'expenses'])
            ->with('success', 'Đã xóa khoản chi phí thành công!');
    }

    public function downloadExpenseTemplate(VehicleExpenseService $expenseService)
    {
        $spreadsheet = $expenseService->buildTemplateSpreadsheet();

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, 'Mau_Import_So_Chi_Phi_Tien_Xe.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function importExpenses(Request $request, VehicleExpenseService $expenseService)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        try {
            $res = $expenseService->importExcel($request->file('file'), auth()->id());
            $msgType = ($res['inserted'] ?? 0) > 0 ? 'success' : 'error';
            return redirect()->route('vehicles.index', ['tab' => 'expenses'])->with($msgType, $res['message']);
        } catch (\Throwable $e) {
            return redirect()->route('vehicles.index', ['tab' => 'expenses'])
                ->with('error', 'Không thể đọc file Excel: ' . $e->getMessage());
        }
    }

    public function exportExpenses(Request $request, VehicleExpenseService $expenseService)
    {
        $expenseService->ensureTableExists();
        $dateFilter = $this->getDateFilterParams($request);
        $expenses = $this->buildExpenseQuery($request, $dateFilter)
            ->orderBy('expense_date', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        $spreadsheet = $expenseService->buildExportSpreadsheet($expenses, $dateFilter['label'] ?? 'Tất cả');
        $filename = 'So_Chi_Phi_' . date('Ymd_His') . '.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function ocrExpensesImage(Request $request, VehicleExpenseService $expenseService)
    {
        $request->validate([
            'image' => 'required|image|max:15360',
        ]);

        try {
            $rows = $expenseService->extractFromImage($request->file('image'));
            return response()->json([
                'success' => true,
                'rows'    => $rows,
                'message' => 'Đã đọc được ' . count($rows) . ' dòng từ ảnh. Vui lòng kiểm tra lại trước khi bấm Lưu.',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
