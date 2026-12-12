<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\CNCService;
use App\Services\PressingService;
use App\Services\EdgeBandingService;
use App\Services\FinishingService;
use App\Services\QCService;
use App\Services\ProcessOrderSummaryService;

class ManufactureStepController extends Controller
{
    protected $cncService;
    protected $pressingService;
    protected $edgeBandingService;
    protected $finishingService;
    protected $qcService;
    protected $orderSummaryService;

    public function __construct(
        CNCService $cncService,
        PressingService $pressingService,
        EdgeBandingService $edgeBandingService,
        FinishingService $finishingService,
        QCService $qcService,
        ProcessOrderSummaryService $orderSummaryService
    ) {
        $this->middleware('auth');
        $this->cncService = $cncService;
        $this->pressingService = $pressingService;
        $this->edgeBandingService = $edgeBandingService;
        $this->finishingService = $finishingService;
        $this->qcService = $qcService;
        $this->orderSummaryService = $orderSummaryService;
    }

    /**
     * Load paginated order summaries and step config for any step index view.
     */
    private function buildStepViewData(string $step, Request $request): array
    {
        $perPage = max(1, (int) $request->input('per_page', 15));
        $search = (string) $request->input('search', '');
        $scanStatus = (string) $request->input('scan_status', 'all');
        [$orderSummaries, $summaryStats] = $this->orderSummaryService->getPaginatedOrderSummaries($step, $request);
        $stepConfig = $this->orderSummaryService->getStepConfig($step);

        return compact('orderSummaries', 'summaryStats', 'stepConfig', 'scanStatus', 'perPage', 'search');
    }

    /**
     * Attach updated per-order summary payload when a plate scan succeeds.
     */
    private function appendOrderSummary(array $res, string $step, ?string $fallbackCode = null): array
    {
        if (empty($res['success'])) {
            return $res;
        }

        $code = $res['data']['product_code'] ?? $fallbackCode;
        if (!$code) {
            return $res;
        }

        $orderId = $this->orderSummaryService->findOrderIdByProductCode((string) $code);
        if ($orderId) {
            $res['order_summary'] = $this->orderSummaryService->getSingleOrderSummary($step, $orderId);
        }

        return $res;
    }

    /**
     * Return per-plate scanned/unscanned breakdown for an order at a step.
     */
    public function orderPlates(string $step, int $orderId)
    {
        $payload = $this->orderSummaryService->getOrderPlates($step, $orderId);
        if (!$payload) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy đơn hàng.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'order'   => $payload['order'],
            'plates'  => $payload['plates'],
        ]);
    }

    public function cnc(Request $request)
    {
        return view('processes.cnc', $this->buildStepViewData('cnc', $request));
    }

    public function completeCnc(Request $request)
    {
        $request->validate([
            'product_code' => 'required|string',
            'notes' => 'nullable|string',
            'action_type' => 'nullable|string|in:complete,rollback',
            'cnc_machine' => 'nullable|string',
        ]);

        $data = $request->all();
        $data['product_code'] = $this->sanitizeProductCode($data['product_code']);

        $res = $this->appendOrderSummary(
            $this->cncService->completeOrRollback($data),
            'cnc',
            $data['product_code']
        );

        return response()->json([
            'success' => $res['success'],
            'message' => $res['message'],
            'action_type' => $res['action_type'] ?? null,
            'data' => $res['data'] ?? null,
            'order_summary' => $res['order_summary'] ?? null,
        ], $res['status_code']);
    }

    public function getCncProductStatus(Request $request)
    {
        $request->validate([
            'product_code' => 'required|string',
        ]);

        $code = $this->sanitizeProductCode($request->product_code);
        $res = $this->cncService->getProductStatus($code);

        return response()->json($res, $res['status_code'] ?? 200);
    }

    public function pressing(Request $request)
    {
        $woodBoardPrices = \App\Models\WoodBoardPrice::with(['type', 'board'])
            ->orderBy('code', 'asc')
            ->get()
            ->groupBy(function ($price) {
                return $price->type->name ?? 'Loại khác';
            });

        return view('processes.pressing', array_merge(
            $this->buildStepViewData('pressing', $request),
            compact('woodBoardPrices')
        ));
    }

    public function completePressing(Request $request)
    {
        $request->validate([
            'product_code' => 'nullable|string',
            'wood_board_price_id' => 'nullable|integer',
            'notes' => 'nullable|string',
            'action_type' => 'required|string|in:làm lệnh ép,xuất kho ván,ép đơn,ép dự trữ,rollback,complete',
        ]);

        $data = $request->all();
        if (!empty($data['product_code'])) {
            $data['product_code'] = $this->sanitizeProductCode($data['product_code']);
        }

        $res = $this->appendOrderSummary(
            $this->pressingService->completeOrRollback($data),
            'pressing',
            $data['product_code'] ?? null
        );

        return response()->json([
            'success' => $res['success'],
            'message' => $res['message'],
            'is_bulk' => $res['is_bulk'] ?? null,
            'data' => $res['data'] ?? null,
            'order_summary' => $res['order_summary'] ?? null,
        ], $res['status_code']);
    }

    public function edgeBanding(Request $request)
    {
        return view('processes.edge_banding', $this->buildStepViewData('edge-banding', $request));
    }

    public function completeEdgeBanding(Request $request)
    {
        $request->validate([
            'product_code' => 'required|string',
            'notes' => 'nullable|string',
            'edge_banding_length' => 'nullable|numeric|min:0',
            'action_type' => 'nullable|string|in:complete,rollback',
        ]);

        $data = $request->all();
        $data['product_code'] = $this->sanitizeProductCode($data['product_code']);

        $res = $this->appendOrderSummary(
            $this->edgeBandingService->completeOrRollback($data),
            'edge-banding',
            $data['product_code']
        );

        return response()->json([
            'success' => $res['success'],
            'message' => $res['message'],
            'action_type' => $res['action_type'] ?? null,
            'data' => $res['data'] ?? null,
            'order_summary' => $res['order_summary'] ?? null,
        ], $res['status_code']);
    }

    public function getEdgeBandingProductStatus(Request $request)
    {
        $request->validate(['product_code' => 'required|string']);
        $code = $this->sanitizeProductCode($request->product_code);
        $res = $this->edgeBandingService->getProductStatus($code);
        return response()->json($res, $res['status_code'] ?? 200);
    }

    public function finishing(Request $request)
    {
        return view('processes.finishing', $this->buildStepViewData('finishing', $request));
    }

    public function completeFinishing(Request $request)
    {
        $request->validate([
            'product_code' => 'required|string',
            'notes' => 'nullable|string',
            'action_type' => 'nullable|string|in:complete,rollback',
        ]);

        $data = $request->all();
        $data['product_code'] = $this->sanitizeProductCode($data['product_code']);

        $res = $this->appendOrderSummary(
            $this->finishingService->completeOrRollback($data),
            'finishing',
            $data['product_code']
        );

        return response()->json([
            'success' => $res['success'],
            'message' => $res['message'],
            'action_type' => $res['action_type'] ?? null,
            'data' => $res['data'] ?? null,
            'order_summary' => $res['order_summary'] ?? null,
        ], $res['status_code']);
    }

    public function getFinishingProductStatus(Request $request)
    {
        $request->validate(['product_code' => 'required|string']);
        $code = $this->sanitizeProductCode($request->product_code);
        $res = $this->finishingService->getProductStatus($code);
        return response()->json($res, $res['status_code'] ?? 200);
    }

    public function qc(Request $request)
    {
        return view('processes.qc', $this->buildStepViewData('qc', $request));
    }

    public function completeQc(Request $request)
    {
        $request->validate([
            'product_code' => 'required|string',
            'notes' => 'nullable|string',
            'action_type' => 'nullable|string',
            'error_type' => 'nullable|string',
        ]);

        $data = $request->all();
        $data['product_code'] = $this->sanitizeProductCode($data['product_code']);

        $res = $this->appendOrderSummary(
            $this->qcService->completeOrRollback($data),
            'qc',
            $data['product_code']
        );

        return response()->json([
            'success' => $res['success'],
            'message' => $res['message'],
            'action_type' => $res['action_type'] ?? null,
            'data' => $res['data'] ?? null,
            'order_summary' => $res['order_summary'] ?? null,
        ], $res['status_code']);
    }

    public function getProductInfo(Request $request)
    {
        $request->validate([
            'product_code' => 'required|string',
        ]);

        $code = $this->sanitizeProductCode($request->product_code);
        $res = $this->qcService->getProductInfo($code);

        return response()->json($res, $res['status_code'] ?? 200);
    }

    public function packing()
    {
        return view('processes.packing');
    }

    /**
     * Chuẩn hóa mã tấm: loại bỏ dấu _ và các ký tự sau dấu _ do phần mềm nesting Wood xuất ra
     * Ví dụ: 5213.GV40.TP.016_16 -> 5213.GV40.TP.016
     */
    private function sanitizeProductCode(?string $code): string
    {
        $code = trim((string) $code);
        if (str_contains($code, '_')) {
            $code = explode('_', $code)[0];
        }
        return trim($code);
    }
}
