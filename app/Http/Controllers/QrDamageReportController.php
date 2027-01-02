<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\QrDamageReport;
use App\Services\NotificationService;
use App\Services\ProcessOrderSummaryService;
use App\Traits\HasDateFilter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class QrDamageReportController extends Controller
{
    use HasDateFilter;

    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Danh sách báo cáo mã QR bị rách / mờ / hỏng.
     */
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $status = (string) $request->input('status', 'all');
        $stepFilter = trim((string) $request->input('process_step', ''));
        $perPage = max(10, min(100, (int) $request->input('per_page', 20)));
        $highlightId = (int) $request->input('highlight', 0);

        $dateFilter = $this->getDateFilterParams($request);
        $startDate = $dateFilter['start_date'];
        $endDate = $dateFilter['end_date'];

        $baseQuery = QrDamageReport::query()->with(['order:id,order_code,customer_name', 'reporter:id,name', 'resolver:id,name']);

        if ($search !== '') {
            $baseQuery->where(function ($q) use ($search) {
                $q->where('order_code', 'like', "%{$search}%")
                    ->orWhere('product_code', 'like', "%{$search}%")
                    ->orWhere('note', 'like', "%{$search}%")
                    ->orWhere('reporter_name', 'like', "%{$search}%")
                    ->orWhereHas('order', function ($oq) use ($search) {
                        $oq->where('customer_name', 'like', "%{$search}%")
                            ->orWhere('order_code', 'like', "%{$search}%");
                    });
            });
        }

        if ($stepFilter !== '') {
            $baseQuery->where('process_step', $stepFilter);
        }

        if ($startDate) {
            $baseQuery->where('created_at', '>=', $startDate . ' 00:00:00');
        }
        if ($endDate) {
            $baseQuery->where('created_at', '<=', $endDate . ' 23:59:59');
        }

        $statsQuery = clone $baseQuery;
        $totalCount = (clone $statsQuery)->count();
        $pendingCount = (clone $statsQuery)->where('status', 'pending')->count();
        $resolvedCount = (clone $statsQuery)->where('status', 'resolved')->count();

        if (in_array($status, ['pending', 'resolved'], true)) {
            $baseQuery->where('status', $status);
        }

        $reports = $baseQuery
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END ASC")
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return view('processes.qr_reports', compact(
            'reports',
            'search',
            'status',
            'stepFilter',
            'perPage',
            'highlightId',
            'totalCount',
            'pendingCount',
            'resolvedCount'
        ));
    }

    /**
     * Tra cứu nhanh đơn hàng hoặc danh sách mã tấm trong đơn để chọn khi báo cáo.
     */
    public function lookup(Request $request)
    {
        if ($request->filled('order_id')) {
            $order = Order::with(['supplies.items.codes', 'supplies.minLateItems.codes', 'supplies.glassItems.codes'])
                ->find((int) $request->input('order_id'));

            if (!$order) {
                return response()->json(['success' => false, 'plates' => []], 404);
            }

            $plates = [];
            foreach ($order->supplies as $supply) {
                $sType = $supply->resolveSupplyType($order->type);
                $items = match ($sType) {
                    'min_late' => $supply->minLateItems,
                    'glass'    => $supply->glassItems,
                    default    => $supply->items,
                };
                foreach ($items as $it) {
                    $name = trim((string) ($it->product_name ?? $it->name ?? 'Tấm sản xuất'));
                    foreach ($it->codes as $cd) {
                        if (empty($cd->product_id)) {
                            continue;
                        }
                        $plates[] = [
                            'product_code' => $cd->product_id,
                            'product_name' => $name,
                        ];
                    }
                }
            }

            return response()->json([
                'success' => true,
                'order'   => [
                    'id'            => $order->id,
                    'order_code'    => $order->order_code ?: ('ĐH #' . $order->id),
                    'customer_name' => $order->customer_name,
                ],
                'plates' => array_slice($plates, 0, 200),
            ]);
        }

        $q = trim((string) $request->input('q', ''));
        if ($q === '') {
            $orders = Order::whereNotIn('status', ['draft', 'cancelled'])
                ->orderByDesc('id')
                ->limit(10)
                ->get(['id', 'order_code', 'customer_name', 'status']);
        } else {
            $orders = Order::whereNotIn('status', ['draft', 'cancelled'])
                ->where(function ($sub) use ($q) {
                    $sub->where('order_code', 'like', "%{$q}%")
                        ->orWhere('customer_name', 'like', "%{$q}%");
                })
                ->orderByDesc('id')
                ->limit(15)
                ->get(['id', 'order_code', 'customer_name', 'status']);
        }

        return response()->json([
            'success' => true,
            'orders'  => $orders->map(fn ($o) => [
                'id'            => $o->id,
                'order_code'    => $o->order_code ?: ('ĐH #' . $o->id),
                'customer_name' => $o->customer_name ?: '—',
            ])->values(),
        ]);
    }

    /**
     * Lưu báo cáo mã QR bị rách / hỏng + chụp ảnh + gửi thông báo tức thì.
     */
    public function store(Request $request, ProcessOrderSummaryService $summaryService)
    {
        $validated = $request->validate([
            'order_id'     => 'nullable|integer|exists:orders,id',
            'order_code'   => 'nullable|string|max:100',
            'product_code' => 'nullable|string|max:150',
            'process_step' => 'nullable|string|max:50',
            'issue_type'   => 'nullable|string|in:torn,blurred,missing,other',
            'note'         => 'nullable|string|max:2000',
            'photos'       => 'nullable|array|max:5',
            'photos.*'     => 'nullable|image|max:15360',
            'photo_data'   => 'nullable|array|max:5',
            'photo_data.*' => 'nullable|string',
        ]);

        $note = trim((string) ($validated['note'] ?? ''));
        $hasUpload = $request->hasFile('photos') || !empty(array_filter((array) $request->input('photo_data', [])));

        if ($note === '' && !$hasUpload) {
            return response()->json([
                'success' => false,
                'message' => 'Vui lòng nhập ghi chú mô tả tình trạng hoặc chụp/chọn ít nhất 1 ảnh.',
            ], 422);
        }

        $productCode = trim((string) ($validated['product_code'] ?? ''));
        if (str_contains($productCode, '_')) {
            $productCode = trim(explode('_', $productCode)[0]);
        }

        $order = null;
        if (!empty($validated['order_id'])) {
            $order = Order::find((int) $validated['order_id']);
        }

        if (!$order && $productCode !== '') {
            $resolvedOrderId = $summaryService->findOrderIdByProductCode($productCode);
            if ($resolvedOrderId) {
                $order = Order::find($resolvedOrderId);
            }
        }

        $orderCode = trim((string) ($validated['order_code'] ?? ''));
        if (!$order && $orderCode !== '') {
            $order = $this->findOrderByFlexibleCode($orderCode);
        }
        if (!$order && $productCode !== '') {
            $firstSegment = explode('.', $productCode);
            if (count($firstSegment) >= 2 && is_numeric($firstSegment[0]) && is_numeric(explode('-', $firstSegment[1])[0])) {
                $candidateOrderCode = $firstSegment[0] . '.' . $firstSegment[1];
                $order = $this->findOrderByFlexibleCode($candidateOrderCode);
            }
        }

        if ($order && $orderCode === '') {
            $orderCode = (string) ($order->order_code ?: ('ĐH #' . $order->id));
        }

        $storedPhotos = $this->saveReportPhotos($request);
        $user = auth()->user();

        $report = QrDamageReport::create([
            'order_id'      => $order?->id,
            'order_code'    => $orderCode !== '' ? $orderCode : null,
            'product_code'  => $productCode !== '' ? $productCode : null,
            'process_step'  => trim((string) ($validated['process_step'] ?? 'other')) ?: 'other',
            'issue_type'    => $validated['issue_type'] ?? 'torn',
            'note'          => $note !== '' ? $note : null,
            'photos'        => $storedPhotos,
            'reported_by'   => $user?->id,
            'reporter_name' => $user?->name ?? 'Nhân viên xưởng',
            'status'        => 'pending',
        ]);

        $report->load(['order.customer']);

        try {
            NotificationService::notifyQrDamageReported($report);
        } catch (\Throwable $e) {
            \Log::error('Notify QR damage report failed: ' . $e->getMessage(), [
                'report_id' => $report->id,
                'trace'     => $e->getTraceAsString(),
            ]);
        }

        $pendingCount = Schema::hasTable('qr_damage_reports')
            ? QrDamageReport::where('status', 'pending')->count()
            : 0;

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success'       => true,
                'message'       => 'Đã gửi báo cáo mã QR hỏng và phát thông báo tới bộ phận liên quan.',
                'pending_count' => $pendingCount,
                'report'        => [
                    'id'           => $report->id,
                    'order_id'     => $report->order_id,
                    'order_code'   => $report->order_code,
                    'product_code' => $report->product_code,
                    'step_label'   => $report->step_label,
                    'issue_label'  => $report->issue_type_label,
                    'note'         => $report->note,
                    'photo_urls'   => $report->photo_urls,
                    'status'       => $report->status,
                ],
            ]);
        }

        return redirect()
            ->route('processes.qr-reports.index', ['highlight' => $report->id])
            ->with('success', 'Đã gửi báo cáo mã QR hỏng và phát thông báo thành công.');
    }

    /**
     * Đánh dấu đã xử lý / đã in lại tem QR.
     */
    public function resolve(Request $request, QrDamageReport $report)
    {
        $validated = $request->validate([
            'resolution_note' => 'nullable|string|max:1000',
        ]);

        $report->update([
            'status'          => 'resolved',
            'resolved_by'     => auth()->id(),
            'resolved_at'     => now(),
            'resolution_note' => trim((string) ($validated['resolution_note'] ?? '')) ?: 'Đã tiếp nhận và xử lý / in lại tem QR',
        ]);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Đã đánh dấu báo cáo hoàn tất xử lý.',
            ]);
        }

        return redirect()->back()->with('success', 'Đã cập nhật trạng thái báo cáo thành Đã xử lý.');
    }

    /**
     * Mở lại báo cáo về trạng thái Chờ xử lý.
     */
    public function reopen(Request $request, QrDamageReport $report)
    {
        $report->update([
            'status'          => 'pending',
            'resolved_by'     => null,
            'resolved_at'     => null,
            'resolution_note' => null,
        ]);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Đã mở lại báo cáo.',
            ]);
        }

        return redirect()->back()->with('success', 'Đã chuyển báo cáo về Chờ xử lý.');
    }

    /**
     * Xóa báo cáo (chỉ Admin hoặc chính người báo khi đang chờ xử lý).
     */
    public function destroy(QrDamageReport $report)
    {
        $user = auth()->user();
        $isOwner = $user && (int) $report->reported_by === (int) $user->id && $report->status === 'pending';
        abort_unless(($user && $user->hasRole('Admin')) || $isOwner, 403, 'Bạn không có quyền xóa báo cáo này.');

        foreach ((array) $report->photos as $relPath) {
            $rel = ltrim((string) $relPath, '/');
            if ($rel !== '' && Storage::disk('private')->exists($rel)) {
                Storage::disk('private')->delete($rel);
            }
            $full = public_path($rel);
            if ($rel !== '' && is_file($full)) {
                @unlink($full);
            }
        }

        $report->delete();

        return redirect()->back()->with('success', 'Đã xóa báo cáo mã QR rách.');
    }

    /**
     * Phục vụ ảnh chụp báo cáo QR rách từ disk private (theo phương pháp MediaController::serve).
     */
    public function servePhoto(string $filename)
    {
        $clean = ltrim(str_replace('\\', '/', $filename), '/');
        if ($clean === '' || str_contains($clean, '..')) {
            abort(403);
        }

        $privateDisk = Storage::disk('private');
        $candidates = [
            $clean,
            'qr_damage_reports/' . basename($clean),
        ];

        foreach ($candidates as $relPath) {
            if ($privateDisk->exists($relPath)) {
                $fullPath = $privateDisk->path($relPath);
                $mimeType = $privateDisk->mimeType($relPath) ?: 'image/jpeg';

                return Response::file($fullPath, [
                    'Content-Type'        => $mimeType,
                    'Content-Disposition' => 'inline; filename="' . basename($fullPath) . '"',
                ]);
            }
        }

        $legacyPublicPath = public_path($clean);
        if (is_file($legacyPublicPath)) {
            $mimeType = mime_content_type($legacyPublicPath) ?: 'image/jpeg';

            return Response::file($legacyPublicPath, [
                'Content-Type'        => $mimeType,
                'Content-Disposition' => 'inline; filename="' . basename($legacyPublicPath) . '"',
            ]);
        }

        abort(404);
    }

    private function findOrderByFlexibleCode(string $rawCode): ?Order
    {
        $clean = mb_strtolower(trim($rawCode));
        if ($clean === '') {
            return null;
        }

        $candidates = array_values(array_unique([
            $clean,
            date('y') . '.' . $clean,
            '26.' . $clean,
        ]));

        return Order::whereNotIn('status', ['cancelled'])
            ->whereIn(DB::raw('LOWER(TRIM(order_code))'), $candidates)
            ->orderByDesc('id')
            ->first();
    }

    private function saveReportPhotos(Request $request): array
    {
        $paths = [];
        $disk = Storage::disk('private');
        $folder = 'qr_damage_reports';

        if (!$disk->exists($folder)) {
            $disk->makeDirectory($folder);
        }

        if ($request->filled('photo_data')) {
            foreach ((array) $request->input('photo_data', []) as $b64) {
                if (count($paths) >= 5 || !is_string($b64) || $b64 === '') {
                    continue;
                }
                if (preg_match('/^data:image\/(jpe?g|png|webp);base64,/i', $b64, $matches)) {
                    $raw = substr($b64, strpos($b64, ',') + 1);
                    $decoded = base64_decode($raw, true);
                    if ($decoded !== false && strlen($decoded) <= 10 * 1024 * 1024) {
                        $ext = strtolower($matches[1]);
                        if ($ext === 'jpeg') {
                            $ext = 'jpg';
                        }
                        $filename = 'qr_dmg_' . uniqid() . '_' . time() . '.' . $ext;
                        $relPath = $folder . '/' . $filename;
                        $disk->put($relPath, $decoded);
                        $paths[] = $relPath;
                    }
                }
            }
        }

        if ($request->hasFile('photos')) {
            foreach ((array) $request->file('photos') as $file) {
                if (count($paths) >= 5) {
                    break;
                }
                if ($file && $file->isValid()) {
                    $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
                    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                        $ext = 'jpg';
                    }
                    $filename = 'qr_dmg_' . uniqid() . '_' . time() . '.' . $ext;
                    $relPath = $file->storeAs($folder, $filename, 'private');
                    if ($relPath) {
                        $paths[] = $relPath;
                    }
                }
            }
        }

        return array_values(array_unique($paths));
    }
}
