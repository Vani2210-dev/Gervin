<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\ElectronicInvoice;
use App\Models\TaxProduct;
use App\Services\OrderInvoiceSummaryService;
use App\Services\Vinvoice\VinvoiceClient;
use App\Services\Vinvoice\VinvoicePayloadBuilder;
use App\Support\ExcelFilterHelper;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class ElectronicInvoiceController extends Controller
{
    public function __construct(
        private readonly OrderInvoiceSummaryService $summaryService
    ) {
        $this->middleware('permission:view invoice', ['only' => ['index', 'show', 'downloadPdf']]);
        $this->middleware('permission:issue invoice', [
            'only' => ['prepare', 'lookupTaxCode', 'saveCustomerTax', 'previewDraft', 'saveDraft', 'issue', 'cancelDraft', 'saveSettings', 'getTemplates'],
        ]);
    }

    public function index(Request $request)
    {
        $perPage = max(1, min(200, (int) $request->input('per_page', 30)));
        $search = trim((string) $request->input('search', ''));
        $statusFilter = trim((string) $request->input('status', ''));

        $baseQuery = ElectronicInvoice::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('invoice_no', 'like', "%{$search}%")
                        ->orWhere('reservation_code', 'like', "%{$search}%")
                        ->orWhere('transaction_uuid', 'like', "%{$search}%")
                        ->orWhere('buyer_name', 'like', "%{$search}%")
                        ->orWhere('buyer_legal_name', 'like', "%{$search}%")
                        ->orWhere('buyer_tax_code', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', "%{$search}%")->orWhere('customer_code', 'like', "%{$search}%"));
                });
            })
            ->when($statusFilter !== '', fn ($q) => $q->where('status', $statusFilter));

        $dateFilterData = [];
        $this->applyDateFilter($baseQuery, $request, 'created_at', $dateFilterData);

        $stats = (clone $baseQuery)->selectRaw("
            COUNT(*) as total_count,
            SUM(CASE WHEN status = 'issued' THEN 1 ELSE 0 END) as issued_count,
            SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as draft_count,
            COALESCE(SUM(CASE WHEN status = 'issued' THEN total_without_tax ELSE 0 END), 0) as issued_pre_vat,
            COALESCE(SUM(CASE WHEN status = 'issued' THEN total_with_tax ELSE 0 END), 0) as issued_with_tax
        ")->first();

        $invoices = (clone $baseQuery)
            ->with(['customer:id,customer_code,name', 'creator:id,name'])
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $vinvoiceConfig = VinvoiceClient::loadConfig();

        return view('invoices.index', [
            'invoices'       => $invoices,
            'perPage'        => $perPage,
            'search'         => $search,
            'statusFilter'   => $statusFilter,
            'startDate'      => $dateFilterData['start_date'],
            'endDate'        => $dateFilterData['end_date'],
            'dateLabel'      => $dateFilterData['label'],
            'dateMode'       => $request->input('date_mode', $dateFilterData['preset']),
            'dateVal'        => $request->input('date_val', ''),
            'stats'          => $stats,
            'vinvoiceConfig' => $vinvoiceConfig,
        ]);
    }

    public function prepare(Request $request)
    {
        $rawOrderIds = $request->input('order_ids', []);
        if (is_string($rawOrderIds)) {
            $rawOrderIds = preg_split('/[\s,]+/', trim($rawOrderIds), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }
        $orderIds = array_values(array_unique(array_filter(array_map('intval', (array) $rawOrderIds))));

        $rawVoucherIds = $request->input('accounting_voucher_ids', []);
        if (is_string($rawVoucherIds)) {
            $rawVoucherIds = preg_split('/[\s,]+/', trim($rawVoucherIds), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }
        $voucherIds = array_values(array_unique(array_filter(array_map('intval', (array) $rawVoucherIds))));

        if (empty($orderIds)) {
            return redirect()->route('orders.index', array_filter([
                'invoice_mode'           => 1,
                'accounting_voucher_ids' => !empty($voucherIds) ? implode(',', $voucherIds) : null,
            ]))->with('error', 'Vui lòng tích chọn ít nhất 1 đơn hàng để tổng hợp và xuất hóa đơn.');
        }

        $vinvoiceConfig = VinvoiceClient::loadConfig();
        $vatPercent = (float) ($request->input('vat_percent', $vinvoiceConfig['default_vat_percent'] ?? 10));
        $groupsData = $this->summaryService->buildPrepareGroups($orderIds, $voucherIds, $vatPercent);

        if ($groupsData['orders']->isEmpty() || empty($groupsData['groups'])) {
            return redirect()->route('orders.index', ['invoice_mode' => 1])
                ->with('error', 'Không tìm thấy đơn hàng hợp lệ trong danh sách đã chọn.');
        }

        $customers = Customer::orderBy('name')->get(['id', 'customer_code', 'name', 'ward', 'province', 'tax_code', 'tax_company_name', 'tax_address', 'tax_email']);
        $firstGroup = $groupsData['groups'][0];

        $taxProductsMap = [];
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('tax_products')) {
                foreach (TaxProduct::all(['id', 'code', 'nature', 'name', 'unit_name']) as $tp) {
                    $norm = TaxProduct::normalizeCode($tp->code);
                    if ($norm !== '') {
                        $taxProductsMap[$norm] = [
                            'id'        => $tp->id,
                            'code'      => $tp->code,
                            'nature'    => $tp->nature,
                            'name'      => $tp->name,
                            'unit_name' => $tp->unit_name,
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            $taxProductsMap = [];
        }

        return view('invoices.prepare', [
            'prepareData'       => $firstGroup,
            'groupsData'        => $groupsData,
            'orderIds'          => $orderIds,
            'voucherIds'        => $voucherIds,
            'vinvoiceConfig'    => $vinvoiceConfig,
            'customers'         => $customers,
            'taxProductsMap'    => $taxProductsMap,
        ]);
    }

    public function previewDraft(Request $request)
    {
        return $this->executeVinvoiceOperation($request, 'preview');
    }

    public function saveDraft(Request $request)
    {
        return $this->executeVinvoiceOperation($request, 'create_draft');
    }

    public function issue(Request $request)
    {
        return $this->executeVinvoiceOperation($request, 'create_invoice');
    }

    private function executeVinvoiceOperation(Request $request, string $action)
    {
        $validated = $request->validate([
            'mode'                     => 'required|in:tpt,mpt',
            'vat_percent'              => 'required|numeric|min:0|max:100',
            'target_total_with_tax'    => 'required|numeric|min:0',
            'target_pre_vat'           => 'nullable|numeric|min:0',
            'target_tax_amount'        => 'nullable|numeric|min:0',
            'transaction_uuid'         => 'nullable|string|max:64',
            'template_code'            => 'nullable|string|max:32',
            'invoice_series'           => 'nullable|string|max:32',
            'invoice_type'             => 'nullable|string|max:16',
            'customer_id'              => 'nullable|integer|exists:customers,id',
            'order_ids'                => 'required|array|min:1',
            'order_ids.*'              => 'integer',
            'accounting_voucher_ids'   => 'nullable|array',
            'accounting_voucher_ids.*' => 'integer',
            'buyer_name'               => 'nullable|string|max:255',
            'buyer_legal_name'         => 'nullable|string|max:255',
            'buyer_tax_code'           => 'nullable|string|max:64',
            'buyer_address'            => 'nullable|string|max:500',
            'buyer_email'              => 'nullable|string|max:255',
            'buyer_phone'              => 'nullable|string|max:64',
            'buyer_id_no'              => 'nullable|string|max:64',
            'payment_method_name'      => 'nullable|string|max:64',
            'payment_status'           => 'nullable|boolean',
            'invoice_note'             => 'nullable|string|max:1000',
            'invoice_issued_date'      => 'nullable|string|max:32',
            'items'                    => 'required|array|min:1',
            'items.*.itemCode'         => 'nullable|string|max:64',
            'items.*.itemName'         => 'required|string|max:500',
            'items.*.unitName'         => 'nullable|string|max:64',
            'items.*.quantity'         => 'required|numeric|min:0.0001',
            'items.*.unitPrice'        => 'nullable|numeric|min:0',
            'items.*.amount'           => 'required|numeric|min:0',
            'items.*.taxPercentage'    => 'nullable|numeric|min:0|max:20',
            'items.*.taxAmount'        => 'nullable|numeric|min:0',
        ]);

        $config = VinvoiceClient::loadConfig();
        $mode = $validated['mode'];
        $taxCode = trim((string) ($config['supplier_tax_code'] ?? ''));

        if ($taxCode === '') {
            return response()->json([
                'ok'      => false,
                'message' => 'Chưa cấu hình Mã số thuế doanh nghiệp (V-Invoice). Vui lòng mở Cài đặt V-Invoice để nhập thông tin.',
            ], 422);
        }

        $client = new VinvoiceClient($config);

        $templateCode = trim((string) ($validated['template_code'] ?? ''));
        $invoiceSeries = trim((string) ($validated['invoice_series'] ?? ''));
        $invoiceType = trim((string) ($validated['invoice_type'] ?? ''));

        if ($mode === 'mpt') {
            $templateCode = $templateCode !== '' ? $templateCode : trim((string) ($config['mpt_template_code'] ?? ''));
            $invoiceSeries = $invoiceSeries !== '' ? $invoiceSeries : trim((string) ($config['mpt_invoice_series'] ?? ''));
            $invoiceType = $invoiceType !== '' ? $invoiceType : trim((string) ($config['mpt_invoice_type'] ?? '1'));
        } else {
            $templateCode = $templateCode !== '' ? $templateCode : trim((string) ($config['tpt_template_code'] ?? ''));
            $invoiceSeries = $invoiceSeries !== '' ? $invoiceSeries : trim((string) ($config['tpt_invoice_series'] ?? ''));
            $invoiceType = $invoiceType !== '' ? $invoiceType : trim((string) ($config['tpt_invoice_type'] ?? '1'));
        }

        // Nếu chưa có mẫu/ký hiệu, thử đồng bộ tự động từ V-Invoice (Spec 7.29)
        if ($templateCode === '' || $invoiceSeries === '') {
            $tplRes = $client->executeWithRetry(fn (VinvoiceClient $c) => $c->getAllInvoiceTemplates($taxCode, 'all'));
            if ($tplRes['ok'] && !empty($tplRes['json']['template'])) {
                $updatedCfg = $this->applyAutoTemplatesToConfig($tplRes['json']['template'], $config);
                $config = $updatedCfg;
                if ($mode === 'mpt') {
                    $templateCode = $templateCode ?: (string) ($config['mpt_template_code'] ?? '');
                    $invoiceSeries = $invoiceSeries ?: (string) ($config['mpt_invoice_series'] ?? '');
                    $invoiceType = $invoiceType ?: (string) ($config['mpt_invoice_type'] ?? '1');
                } else {
                    $templateCode = $templateCode ?: (string) ($config['tpt_template_code'] ?? '');
                    $invoiceSeries = $invoiceSeries ?: (string) ($config['tpt_invoice_series'] ?? '');
                    $invoiceType = $invoiceType ?: (string) ($config['tpt_invoice_type'] ?? '1');
                }
            }
        }

        if ($templateCode === '' || $invoiceSeries === '') {
            return response()->json([
                'ok'      => false,
                'message' => 'Thiếu Mã mẫu hoặc Ký hiệu hóa đơn cho chế độ ' . strtoupper($mode) . '. Hãy kiểm tra Cài đặt V-Invoice.',
            ], 422);
        }

        $vatPercent = (float) $validated['vat_percent'];
        $targetWithVat = round((float) $validated['target_total_with_tax'], 0);
        $reverseVat = $this->summaryService->computeReverseVat($targetWithVat, $vatPercent);
        $targetPreVat = array_key_exists('target_pre_vat', $validated) && $validated['target_pre_vat'] !== null
            ? round((float) $validated['target_pre_vat'], 0)
            : $reverseVat['pre_vat'];
        $targetTaxAmt = array_key_exists('target_tax_amount', $validated) && $validated['target_tax_amount'] !== null
            ? round((float) $validated['target_tax_amount'], 0)
            : $reverseVat['tax_amount'];

        // Chuyển items đầu vào sang chuẩn VinvoicePayloadBuilder & đảm bảo tổng trước VAT + VAT khớp targetWithVat
        $rawItemsForPayload = [];
        $sumItemsPreVat = 0.0;
        foreach ($validated['items'] as $idx => $item) {
            $amt = round((float) $item['amount'], 0);
            $rawQty = max(0.0001, (float) $item['quantity']);
            $prefPrice = isset($item['unitPrice']) && is_numeric($item['unitPrice']) ? (float) $item['unitPrice'] : null;
            $fitted = VinvoicePayloadBuilder::fitQtyAndUnitPrice($rawQty, $amt, $prefPrice);

            $sumItemsPreVat += $amt;
            $itemVatPct = isset($item['taxPercentage']) ? (float) $item['taxPercentage'] : $vatPercent;
            $rawItemsForPayload[] = [
                'selection'                 => 1,
                'itemCode'                  => trim((string) ($item['itemCode'] ?? '')) ?: ('SP' . str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT)),
                'itemName'                  => trim((string) $item['itemName']),
                'unitName'                  => trim((string) ($item['unitName'] ?? 'Lô')) ?: 'Lô',
                'quantity'                  => $fitted['quantity'],
                'unitPrice'                 => $fitted['unitPrice'],
                'itemTotalAmountWithoutTax' => $amt,
                'taxPercentage'             => $itemVatPct,
                'taxAmount'                 => $itemVatPct > 0 ? round($amt * $itemVatPct / 100, 0) : 0.0,
            ];
        }

        // Nếu người dùng nhập số VAT cụ thể hoặc tổng dòng khớp targetPreVat -> dùng exactTaxAmount để khớp 100%
        $exactTax = abs($sumItemsPreVat - $targetPreVat) <= 5 ? $targetTaxAmt : null;

        $txUuid = trim((string) ($validated['transaction_uuid'] ?? ''));
        if ($txUuid === '' || strlen($txUuid) < 10) {
            $txUuid = VinvoicePayloadBuilder::uuidV4();
        }

        $issuedDateMs = null;
        if (!empty($validated['invoice_issued_date'])) {
            try {
                $issuedDateMs = Carbon::parse($validated['invoice_issued_date'], 'Asia/Ho_Chi_Minh')->getTimestampMs();
            } catch (\Throwable $e) {
                $issuedDateMs = null;
            }
        }

        $payloadInput = [
            'generalInvoiceInfo' => [
                'transactionUuid'   => $txUuid,
                'invoiceType'       => $invoiceType ?: '1',
                'templateCode'      => $templateCode,
                'invoiceSeries'     => $invoiceSeries,
                'currencyCode'      => 'VND',
                'exchangeRate'      => 1,
                'adjustmentType'    => '1',
                'paymentStatus'     => array_key_exists('payment_status', $validated) ? (bool) $validated['payment_status'] : true,
                'cusGetInvoiceRight'=> true,
                'invoiceIssuedDate' => $issuedDateMs,
                'invoiceNote'       => trim((string) ($validated['invoice_note'] ?? '')),
            ],
            'buyerInfo' => [
                'buyerName'          => trim((string) ($validated['buyer_name'] ?? '')),
                'buyerLegalName'     => trim((string) ($validated['buyer_legal_name'] ?? '')),
                'buyerTaxCode'       => trim((string) ($validated['buyer_tax_code'] ?? '')),
                'buyerAddressLine'   => trim((string) ($validated['buyer_address'] ?? '')),
                'buyerPhoneNumber'   => trim((string) ($validated['buyer_phone'] ?? '')),
                'buyerEmail'         => trim((string) ($validated['buyer_email'] ?? '')),
                'buyerIdNo'          => trim((string) ($validated['buyer_id_no'] ?? '')),
                'buyerNotGetInvoice' => 0,
            ],
            'paymentMethodName' => trim((string) ($validated['payment_method_name'] ?? 'TM/CK')) ?: 'TM/CK',
            'itemInfo'          => $rawItemsForPayload,
            'exactTaxAmount'    => $exactTax,
        ];

        $payload = VinvoicePayloadBuilder::buildInvoicePayload($payloadInput);

        $res = $client->executeWithRetry(function (VinvoiceClient $c) use ($action, $taxCode, $payload) {
            return match ($action) {
                'preview'        => $c->previewInvoiceDraft($taxCode, $payload),
                'create_draft'   => $c->createOrUpdateInvoiceDraft($taxCode, $payload),
                'create_invoice' => $c->createInvoice($taxCode, $payload),
            };
        });

        $invoiceResult = is_array($res['json']['result'] ?? null) ? $res['json']['result'] : [];
        $errMsg = $res['json']['description'] ?? $res['json']['data'] ?? $res['json']['message'] ?? $res['curl_error'] ?? null;
        if (is_array($errMsg)) {
            $errMsg = json_encode($errMsg, JSON_UNESCAPED_UNICODE);
        }

        if ($action === 'preview') {
            $fileToBytes = $res['json']['fileToBytes'] ?? null;
            if (!$res['ok'] || empty($fileToBytes)) {
                return response()->json([
                    'ok'      => false,
                    'message' => 'Xem trước hóa đơn thất bại: ' . ($errMsg ?: ('HTTP ' . ($res['http_code'] ?? 0))),
                    'detail'  => $res['json'] ?? $res['raw_response'],
                    'payload' => $payload,
                ], 422);
            }

            return response()->json([
                'ok'               => true,
                'pdf_base64'       => $fileToBytes,
                'file_name'        => ($res['json']['fileName'] ?? ('preview_' . $mode . '_' . date('Ymd_His'))) . '.pdf',
                'transaction_uuid' => $txUuid,
                'payload'          => $payload,
            ]);
        }

        // Lưu DB bản nháp hoặc phát hành chính thức
        $sumInfo = $payload['summarizeInfo'] ?? [];
        $orderIds = array_values(array_unique(array_map('intval', $validated['order_ids'])));
        $voucherIds = array_values(array_unique(array_map('intval', $validated['accounting_voucher_ids'] ?? [])));

        $ordersTotal = (float) \App\Models\Order::whereIn('id', $orderIds)->sum('total_amount');
        $vouchersTotal = !empty($voucherIds)
            ? (float) \App\Models\AccountingVoucher::whereIn('id', $voucherIds)->where('amount', '>', 0)->sum('amount')
            : 0.0;

        $status = $res['ok']
            ? ($action === 'create_invoice' ? 'issued' : 'draft')
            : 'failed';

        $record = DB::transaction(function () use (
            $txUuid,
            $orderIds,
            $voucherIds,
            $validated,
            $mode,
            $taxCode,
            $invoiceType,
            $templateCode,
            $invoiceSeries,
            $invoiceResult,
            $vatPercent,
            $ordersTotal,
            $vouchersTotal,
            $targetWithVat,
            $sumInfo,
            $payload,
            $res,
            $status,
            $errMsg,
            $action
        ) {
            return ElectronicInvoice::updateOrCreate(
                ['transaction_uuid' => $txUuid],
                [
                    'accounting_voucher_ids' => $voucherIds,
                    'order_ids'              => $orderIds,
                    'customer_id'            => $validated['customer_id'] ?? null,
                    'mode'                   => $mode,
                    'supplier_tax_code'      => $taxCode,
                    'invoice_type'           => $invoiceType ?: '1',
                    'template_code'          => $templateCode,
                    'invoice_series'         => $invoiceSeries,
                    'invoice_no'             => $invoiceResult['invoiceNo'] ?? null,
                    'reservation_code'       => $invoiceResult['reservationCode'] ?? null,
                    'code_of_tax'            => $invoiceResult['codeOfTax'] ?? null,
                    'buyer_name'             => $validated['buyer_name'] ?? null,
                    'buyer_legal_name'       => $validated['buyer_legal_name'] ?? null,
                    'buyer_tax_code'         => $validated['buyer_tax_code'] ?? null,
                    'buyer_address'          => $validated['buyer_address'] ?? null,
                    'buyer_email'            => $validated['buyer_email'] ?? null,
                    'buyer_phone'            => $validated['buyer_phone'] ?? null,
                    'payment_method_name'    => $validated['payment_method_name'] ?? 'TM/CK',
                    'payment_status'         => array_key_exists('payment_status', $validated) ? (bool) $validated['payment_status'] : true,
                    'vat_percent'            => $vatPercent,
                    'source_orders_total'    => $ordersTotal,
                    'source_vouchers_total'  => $vouchersTotal,
                    'target_total_with_tax'  => $targetWithVat,
                    'total_without_tax'      => (float) ($sumInfo['totalAmountWithoutTax'] ?? 0),
                    'tax_amount'             => (float) ($sumInfo['totalTaxAmount'] ?? 0),
                    'total_with_tax'         => (float) ($sumInfo['totalAmountWithTax'] ?? 0),
                    'items_payload'          => $payload['itemInfo'] ?? [],
                    'request_payload'        => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'response_payload'       => (string) ($res['raw_response'] ?? ''),
                    'status'                 => $status,
                    'error_message'          => $res['ok'] ? null : ($errMsg ?: ('HTTP ' . ($res['http_code'] ?? 0))),
                    'issued_at'              => ($res['ok'] && $action === 'create_invoice') ? now() : null,
                    'created_by'             => auth()->id(),
                ]
            );
        });

        if (!$res['ok']) {
            return response()->json([
                'ok'         => false,
                'invoice_id' => $record->id,
                'message'    => ($action === 'create_invoice' ? 'Phát hành hóa đơn thất bại: ' : 'Lưu nháp V-Invoice thất bại: ')
                    . ($record->error_message ?: 'Lỗi không xác định'),
                'detail'     => $res['json'] ?? $res['raw_response'],
            ], 422);
        }

        return response()->json([
            'ok'               => true,
            'invoice_id'       => $record->id,
            'status'           => $record->status,
            'invoice_no'       => $record->invoice_no,
            'reservation_code' => $record->reservation_code,
            'code_of_tax'      => $record->code_of_tax,
            'transaction_uuid' => $record->transaction_uuid,
            'redirect_url'     => route('invoices.index', ['highlight' => $record->id]),
            'message'          => $action === 'create_invoice'
                ? ('Phát hành hóa đơn thành công! Số HĐ: ' . ($record->invoice_no ?: $record->reservation_code ?: $record->transaction_uuid))
                : 'Đã lưu hóa đơn nháp lên hệ thống Viettel V-Invoice.',
        ]);
    }

    public function downloadPdf(ElectronicInvoice $invoice, Request $request)
    {
        $config = VinvoiceClient::loadConfig();
        $client = new VinvoiceClient($config);

        if (!$invoice->invoice_no) {
            // Chưa phát hành -> tạo lại bản preview PDF từ payload đã lưu
            $payload = json_decode((string) $invoice->request_payload, true);
            if (!is_array($payload)) {
                return redirect()->back()->with('error', 'Không có dữ liệu payload để xem trước PDF.');
            }
            $res = $client->executeWithRetry(fn (VinvoiceClient $c) => $c->previewInvoiceDraft($invoice->supplier_tax_code, $payload));
            $b64 = $res['json']['fileToBytes'] ?? null;
            if (!$res['ok'] || !$b64) {
                return redirect()->back()->with('error', 'Không tải được PDF nháp từ V-Invoice.');
            }
            $pdfBytes = base64_decode($b64, true);
            return response($pdfBytes, 200, [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => 'inline; filename="draft_' . $invoice->id . '.pdf"',
            ]);
        }

        $res = $client->executeWithRetry(fn (VinvoiceClient $c) => $c->getInvoiceRepresentationFile([
            'supplierTaxCode' => $invoice->supplier_tax_code,
            'invoiceNo'       => $invoice->invoice_no,
            'templateCode'    => $invoice->template_code,
            'fileType'        => 'PDF',
        ]));

        $b64 = $res['json']['fileToBytes'] ?? null;
        if (!$res['ok'] || !$b64) {
            $err = $res['json']['description'] ?? $res['json']['message'] ?? 'Không tải được file PDF hóa đơn.';
            return redirect()->back()->with('error', $err);
        }

        $pdfBytes = base64_decode($b64, true);
        $safeNo = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $invoice->invoice_no);
        return response($pdfBytes, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="HoaDon_' . $safeNo . '.pdf"',
        ]);
    }

    public function cancelDraft(ElectronicInvoice $invoice)
    {
        if ($invoice->status !== 'draft') {
            return redirect()->back()->with('error', 'Chỉ có thể xóa hóa đơn đang ở trạng thái Nháp.');
        }

        $config = VinvoiceClient::loadConfig();
        $client = new VinvoiceClient($config);
        $res = $client->executeWithRetry(fn (VinvoiceClient $c) => $c->cancelTransactionInvoiceDraft(
            (string) $invoice->supplier_tax_code,
            (string) $invoice->transaction_uuid
        ));

        $invoice->update(['status' => 'cancelled']);

        if (!$res['ok']) {
            $err = $res['json']['description'] ?? $res['json']['message'] ?? 'Đã đánh dấu hủy ở local (V-Invoice không tìm thấy nháp hoặc đã xóa).';
            return redirect()->back()->with('success', 'Đã hủy hóa đơn nháp #' . $invoice->id . ' (' . $err . ').');
        }

        return redirect()->back()->with('success', 'Đã hủy hóa đơn nháp #' . $invoice->id . ' trên Viettel V-Invoice.');
    }

    public function saveSettings(Request $request)
    {
        $data = $request->validate([
            'supplier_tax_code'   => 'required|string|max:32',
            'username'            => 'required|string|max:64',
            'password'            => 'nullable|string|max:128',
            'auth_base_url'       => 'nullable|url|max:255',
            'api_base_url'        => 'nullable|url|max:255',
            'default_mode'        => 'nullable|in:tpt,mpt',
            'default_vat_percent' => 'nullable|numeric|min:0|max:20',
            'tpt_invoice_type'    => 'nullable|string|max:16',
            'tpt_template_code'   => 'nullable|string|max:32',
            'tpt_invoice_series'  => 'nullable|string|max:32',
            'mpt_invoice_type'    => 'nullable|string|max:16',
            'mpt_template_code'   => 'nullable|string|max:32',
            'mpt_invoice_series'  => 'nullable|string|max:32',
        ]);

        $current = VinvoiceClient::loadConfig();
        if (empty($data['password'])) {
            $data['password'] = $current['password'] ?? '';
        }
        // Reset cached token when credentials change
        if (($data['username'] ?? '') !== ($current['username'] ?? '') || ($data['password'] ?? '') !== ($current['password'] ?? '')) {
            $data['access_token'] = '';
            $data['token_saved_at'] = null;
        }

        $saved = VinvoiceClient::saveConfig($data);

        if ($request->wantsJson()) {
            return response()->json(['ok' => true, 'config' => $saved, 'message' => 'Đã lưu cấu hình V-Invoice.']);
        }

        return redirect()->back()->with('success', 'Đã lưu cấu hình kết nối Viettel V-Invoice.');
    }

    public function getTemplates(Request $request)
    {
        $config = VinvoiceClient::loadConfig();
        $taxCode = trim((string) ($request->input('supplier_tax_code') ?: ($config['supplier_tax_code'] ?? '')));
        if ($taxCode === '') {
            return response()->json(['ok' => false, 'message' => 'Vui lòng nhập Mã số thuế doanh nghiệp trước.'], 422);
        }

        $client = new VinvoiceClient($config);
        $loginRes = $client->login();
        if (empty($loginRes['json']['access_token'])) {
            return response()->json([
                'ok'      => false,
                'message' => 'Đăng nhập V-Invoice thất bại: ' . ($loginRes['json']['message'] ?? $loginRes['curl_error'] ?? 'Sai tài khoản/mật khẩu'),
            ], 422);
        }

        $tplRes = $client->getAllInvoiceTemplates($taxCode, 'all');
        if (!$tplRes['ok']) {
            return response()->json([
                'ok'      => false,
                'message' => 'Không lấy được danh sách mẫu hóa đơn: ' . ($tplRes['json']['description'] ?? $tplRes['json']['message'] ?? 'Lỗi API'),
            ], 422);
        }

        $list = $tplRes['json']['template'] ?? [];
        $updatedConfig = $this->applyAutoTemplatesToConfig(is_array($list) ? $list : [], VinvoiceClient::loadConfig());

        return response()->json([
            'ok'        => true,
            'templates' => $list,
            'config'    => $updatedConfig,
            'message'   => 'Đã đồng bộ ' . count((array) $list) . ' mẫu hóa đơn từ Viettel V-Invoice.',
        ]);
    }

    private function applyAutoTemplatesToConfig(array $list, array $config): array
    {
        $config['cached_templates'] = array_values($list);
        foreach ($list as $row) {
            if (!is_array($row)) {
                continue;
            }
            $seri = trim((string) ($row['invoiceSeri'] ?? ''));
            $tpl = trim((string) ($row['templateCode'] ?? ''));
            if ($seri === '' || $tpl === '') {
                continue;
            }
            $invType = explode('/', $tpl)[0] ?: '1';
            $isMpt = (bool) preg_match('/^[1-6]?[CK]\d{2}M/i', $seri);
            $isTpt = (bool) preg_match('/^[1-6]?[CK]\d{2}T/i', $seri);

            if ($isMpt) {
                if (empty($config['mpt_template_code']) || empty($config['mpt_invoice_series'])) {
                    $config['mpt_invoice_type'] = $invType;
                    $config['mpt_template_code'] = $tpl;
                    $config['mpt_invoice_series'] = $seri;
                }
            } elseif ($isTpt) {
                if (empty($config['tpt_template_code']) || empty($config['tpt_invoice_series'])) {
                    $config['tpt_invoice_type'] = $invType;
                    $config['tpt_template_code'] = $tpl;
                    $config['tpt_invoice_series'] = $seri;
                }
            }
        }
        return VinvoiceClient::saveConfig($config);
    }

    /**
     * Tra cứu nhanh thông tin doanh nghiệp theo Mã số thuế qua VietQR Business API (có cache 12h).
     */
    public function lookupTaxCode(Request $request)
    {
        $raw = preg_replace('/\s+/', '', trim((string) $request->input('tax_code', '')));
        if (preg_match('/^(\d{10})(\d{3})$/', $raw, $m)) {
            $raw = $m[1] . '-' . $m[2];
        }

        if (!preg_match('/^\d{10}(?:-\d{3})?$/', $raw)) {
            return response()->json([
                'ok'      => false,
                'message' => 'Mã số thuế cần gồm 10 số (hoặc 13 số chi nhánh, VD: 2901946276-001).',
            ], 422);
        }

        $cacheKey = 'vietqr_tax_lookup:' . $raw;
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && !empty($cached['name'])) {
            return response()->json(['ok' => true, 'data' => $cached, 'cached' => true]);
        }

        try {
            $httpOptions = [];
            if (defined('CURLSSLOPT_NATIVE_CA')) {
                $httpOptions['curl'] = [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA];
            }
            $resp = Http::withOptions($httpOptions)
                ->timeout(8)
                ->acceptJson()
                ->get('https://api.vietqr.io/v2/business/' . urlencode($raw));
            if (!$resp->successful()) {
                return response()->json([
                    'ok'      => false,
                    'message' => 'Không kết nối được dịch vụ tra cứu MST (HTTP ' . $resp->status() . ').',
                ]);
            }

            $json = $resp->json();
            if (($json['code'] ?? '') !== '00' || empty($json['data']['name'])) {
                return response()->json([
                    'ok'      => false,
                    'message' => $json['desc'] ?? 'Không tìm thấy thông tin doanh nghiệp cho MST ' . $raw . '.',
                ]);
            }

            $d = $json['data'];
            $result = [
                'tax_code'           => (string) ($d['id'] ?? $raw),
                'name'               => trim((string) ($d['name'] ?? '')),
                'short_name'         => trim((string) ($d['shortName'] ?? '')),
                'international_name' => trim((string) ($d['internationalName'] ?? '')),
                'address'            => trim((string) ($d['address'] ?? '')),
                'status'             => trim((string) ($d['status'] ?? '')),
            ];

            Cache::put($cacheKey, $result, now()->addHours(12));

            return response()->json(['ok' => true, 'data' => $result]);
        } catch (\Throwable $e) {
            return response()->json([
                'ok'      => false,
                'message' => 'Lỗi tra cứu MST: ' . $e->getMessage(),
            ]);
        }
    }

    /**
     * Lưu thông tin thuế (MST, Tên đơn vị, Địa chỉ, Email) vào hồ sơ Khách hàng.
     */
    public function saveCustomerTax(Request $request)
    {
        $data = $request->validate([
            'customer_id'      => 'required|integer|exists:customers,id',
            'tax_code'         => 'nullable|string|max:32',
            'tax_company_name' => 'nullable|string|max:255',
            'tax_address'      => 'nullable|string|max:500',
            'tax_email'        => 'nullable|string|max:255',
        ]);

        $customer = Customer::findOrFail((int) $data['customer_id']);
        $taxCode = preg_replace('/\s+/', '', trim((string) ($data['tax_code'] ?? '')));
        if (preg_match('/^(\d{10})(\d{3})$/', $taxCode, $m)) {
            $taxCode = $m[1] . '-' . $m[2];
        }

        $customer->update([
            'tax_code'         => $taxCode !== '' ? $taxCode : null,
            'tax_company_name' => trim((string) ($data['tax_company_name'] ?? '')) ?: null,
            'tax_address'      => trim((string) ($data['tax_address'] ?? '')) ?: null,
            'tax_email'        => trim((string) ($data['tax_email'] ?? '')) ?: null,
        ]);

        return response()->json([
            'ok'       => true,
            'message'  => 'Đã lưu thông tin thuế cho khách hàng ' . $customer->name . '.',
            'customer' => [
                'id'               => $customer->id,
                'tax_code'         => $customer->tax_code ?? '',
                'tax_company_name' => $customer->tax_company_name ?? '',
                'tax_address'      => $customer->tax_address ?? '',
                'tax_email'        => $customer->tax_email ?? '',
            ],
        ]);
    }
}
