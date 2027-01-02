<?php

namespace App\Services;

use App\Models\AccountingVoucher;
use App\Models\Order;
use App\Models\TaxProduct;
use App\Services\Vinvoice\VinvoicePayloadBuilder;
use Illuminate\Support\Collection;

class OrderInvoiceSummaryService
{
    private ?array $taxProductLookupCache = null;

    /**
     * Nạp danh mục hàng hóa thuế (chuẩn hóa theo Mã hàng hóa).
     *
     * @return array<string, TaxProduct>
     */
    private function getTaxProductLookup(): array
    {
        if ($this->taxProductLookupCache !== null) {
            return $this->taxProductLookupCache;
        }

        $map = [];
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('tax_products')) {
                foreach (TaxProduct::all(['id', 'code', 'nature', 'name', 'unit_name']) as $tp) {
                    $norm = TaxProduct::normalizeCode($tp->code);
                    if ($norm !== '') {
                        $map[$norm] = $tp;
                    }
                }
            }
        } catch (\Throwable $e) {
            $map = [];
        }

        return $this->taxProductLookupCache = $map;
    }

    /**
     * Tìm hàng hóa thuế khớp chính xác mã (bỏ qua khoảng trắng thừa & hoa/thường).
     */
    public function resolveTaxProductByCode(?string $code): ?TaxProduct
    {
        $norm = TaxProduct::normalizeCode($code);
        if ($norm === '') {
            return null;
        }
        $lookup = $this->getTaxProductLookup();
        return $lookup[$norm] ?? null;
    }
    /**
     * Tổng hợp các dòng có tiền từ danh sách đơn hàng đã chọn
     * và đối chiếu với các chứng từ dòng tiền (nếu có) từ /accounting.
     *
     * @param array<int> $orderIds
     * @param array<int> $voucherIds
     */
    public function buildPrepareData(array $orderIds, array $voucherIds = [], float $vatPercent = 10.0): array
    {
        [$orders, $vouchers] = $this->loadOrdersAndVouchers($orderIds, $voucherIds);
        return $this->buildDataFromCollections($orders, $vouchers, $vatPercent);
    }

    /**
     * Tách danh sách đơn hàng & dòng tiền đã chọn thành từng nhóm theo từng Khách hàng (mỗi khách = 1 tab hóa đơn).
     *
     * @param array<int> $orderIds
     * @param array<int> $voucherIds
     */
    public function buildPrepareGroups(array $orderIds, array $voucherIds = [], float $vatPercent = 10.0): array
    {
        [$orders, $vouchers] = $this->loadOrdersAndVouchers($orderIds, $voucherIds);

        $orderBuckets = [];
        $codeToBucketKey = [];

        foreach ($orders as $order) {
            if ($order->customer_id) {
                $key = 'cust_' . $order->customer_id;
                $cCode = mb_strtoupper(trim((string) ($order->customer?->customer_code ?? '')), 'UTF-8');
                if ($cCode !== '') {
                    $codeToBucketKey[$cCode] = $key;
                }
            } else {
                $guestName = mb_strtolower(trim((string) ($order->customer_name ?: ('order_' . $order->id))), 'UTF-8');
                $key = 'guest_' . md5($guestName);
            }

            if (!isset($orderBuckets[$key])) {
                $orderBuckets[$key] = [
                    'key'      => $key,
                    'orders'   => collect(),
                    'vouchers' => collect(),
                ];
            }
            $orderBuckets[$key]['orders']->push($order);
        }

        $unmatchedVouchers = collect();
        foreach ($vouchers as $vc) {
            $matchedKey = null;
            if ($vc->customer_id && isset($orderBuckets['cust_' . $vc->customer_id])) {
                $matchedKey = 'cust_' . $vc->customer_id;
            } elseif (!empty($vc->object_code)) {
                $normObjCode = mb_strtoupper(trim((string) $vc->object_code), 'UTF-8');
                if (isset($codeToBucketKey[$normObjCode])) {
                    $matchedKey = $codeToBucketKey[$normObjCode];
                }
            }

            if ($matchedKey === null && empty($vc->customer_id) && empty($vc->object_code) && count($orderBuckets) === 1) {
                $matchedKey = array_key_first($orderBuckets);
            }

            if ($matchedKey !== null) {
                $orderBuckets[$matchedKey]['vouchers']->push($vc);
            } else {
                $unmatchedVouchers->push($vc);
            }
        }

        $groups = [];
        foreach ($orderBuckets as $bucket) {
            $grpData = $this->buildDataFromCollections($bucket['orders'], $bucket['vouchers'], $vatPercent);
            $primaryCustomer = $this->resolvePrimaryCustomer($bucket['orders'], $bucket['vouchers']);
            $firstOrder = $bucket['orders']->first();

            $customerCode = $primaryCustomer?->customer_code ?: '';
            $customerName = $primaryCustomer?->name ?: ($firstOrder?->customer_name ?: ('Đơn ' . ($firstOrder?->order_code ?: '#' . $firstOrder?->id)));
            $customerLabel = ($customerCode !== '' ? "[{$customerCode}] " : '') . $customerName;

            $groups[] = [
                'group_key'            => $bucket['key'],
                'customer_id'          => $primaryCustomer?->id,
                'customer_code'        => $customerCode,
                'customer_name'        => $customerName,
                'customer_label'       => $customerLabel,
                'order_ids'            => $bucket['orders']->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                'voucher_ids'          => $bucket['vouchers']->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                'order_summaries'      => $grpData['order_summaries'],
                'orders_total_amount'  => $grpData['orders_total_amount'],
                'raw_items_total'      => $grpData['raw_items_total'],
                'unmerged_items_count' => $grpData['unmerged_items_count'],
                'vouchers_total'       => $grpData['vouchers_total'],
                'target_with_vat'      => $grpData['target_with_vat'],
                'vat_percent'          => $grpData['vat_percent'],
                'calc_mode'            => $grpData['calc_mode'],
                'pre_vat_percent'      => $grpData['pre_vat_percent'],
                'after_vat_percent'    => $grpData['after_vat_percent'],
                'pre_vat_amount'       => $grpData['pre_vat_amount'],
                'tax_amount'           => $grpData['tax_amount'],
                'calibrated_items'     => $grpData['calibrated_items'],
                'buyer_defaults'       => $grpData['buyer_defaults'],
            ];
        }

        return [
            'orders'             => $orders,
            'vouchers'           => $vouchers,
            'unmatched_vouchers' => $unmatchedVouchers,
            'groups'             => $groups,
        ];
    }

    private function buildDataFromCollections(Collection $orders, Collection $vouchers, float $vatPercent = 10.0): array
    {
        $rawItems = [];
        $orderSummaries = [];
        $ordersTotalAmount = 0.0;
        $rawItemsTotal = 0.0;
        $ordersDiscountTotal = 0.0;

        foreach ($orders as $order) {
            $orderLines = $this->extractMonetaryLinesFromOrder($order);
            $orderRawSum = array_sum(array_map(fn ($r) => (float) $r['raw_amount'], $orderLines));

            $isZeroOrder = $order->isNhapKho() || $order->relation_type === 'warranty';
            $orderFinalTotal = $isZeroOrder ? 0.0 : (float) ($order->total_amount ?? 0);
            $orderDiscount = (float) ($order->discount_amount ?? 0) + (float) ($order->additional_discount_amount ?? 0);

            $ordersTotalAmount += $orderFinalTotal;
            $rawItemsTotal += $orderRawSum;
            $ordersDiscountTotal += $orderDiscount;

            $orderSummaries[] = [
                'id'            => $order->id,
                'order_code'    => $order->order_code ?: ('#' . $order->id),
                'type'          => $order->type,
                'customer_id'   => $order->customer_id,
                'customer_name' => $order->customer?->name ?: ($order->customer_name ?: '—'),
                'customer_code' => $order->customer?->customer_code ?: '',
                'order_date'    => $order->order_date ? $order->order_date->format('d/m/Y') : ($order->created_at?->format('d/m/Y') ?? '—'),
                'total_amount'  => $orderFinalTotal,
                'discount_sum'  => $orderDiscount,
                'lines_count'   => count($orderLines),
                'raw_lines_sum' => $orderRawSum,
            ];

            foreach ($orderLines as $line) {
                $rawItems[] = $line;
            }
        }

        $vouchersPositiveSum = (float) $vouchers->filter(fn ($v) => (float) $v->amount > 0)->sum('amount');
        $vouchersNetSum = (float) $vouchers->sum('amount');
        $vouchersTotal = $vouchersPositiveSum > 0 ? $vouchersPositiveSum : abs($vouchersNetSum);

        if ($vouchersTotal > 0) {
            // Có dòng tiền chuyển vào (Sau VAT): tách ngược lấy Trước VAT theo % Trước VAT (mặc định 10%)
            $targetWithVat = round($vouchersTotal, 0);
            $vatCalc = $this->computeReverseVat($targetWithVat, $vatPercent);
            $calcMode = 'reverse';
            $preVatPercent = $vatPercent;
            $afterVatPercent = 0.0;
        } else {
            // Xuất hóa đơn theo đơn hàng (chưa thu tiền): giá trị đơn là Trước VAT, cộng % Sau VAT (mặc định 10%)
            $basePreVat = round($ordersTotalAmount > 0 ? $ordersTotalAmount : $rawItemsTotal, 0);
            $taxAmt = $vatPercent > 0 ? round($basePreVat * ($vatPercent / 100), 0) : 0.0;
            $vatCalc = [
                'with_vat'   => round($basePreVat + $taxAmt, 0),
                'pre_vat'    => $basePreVat,
                'tax_amount' => $taxAmt,
            ];
            $calcMode = 'forward';
            $preVatPercent = 0.0;
            $afterVatPercent = $vatPercent;
        }

        $mergedItems = $this->mergeMonetaryLines($rawItems);
        $calibratedItems = $this->allocatePreVatAcrossItems($mergedItems, $vatCalc['pre_vat'], $vatPercent);

        $primaryCustomer = $this->resolvePrimaryCustomer($orders, $vouchers);
        $primaryVoucher = $vouchers->first();

        // Ưu tiên thông tin thuế đã lưu của Khách hàng nếu có MST; khi có MST thì Tên người mua bỏ trống.
        // Nếu MST trống: CHỈ điền Tên người mua (lấy theo Diễn giải bên Kế toán thay vì Đối tượng), Tên đơn vị (Công ty) bỏ trống.
        $wardPart = trim((string) ($primaryCustomer?->ward ?? ''));
        $provincePart = trim((string) ($primaryCustomer?->province ?? ''));
        $wardProvince = implode(', ', array_values(array_filter([$wardPart, $provincePart])));
        $accountingDescription = trim((string) ($primaryVoucher?->description ?? ''));
        $accountingObjectName = trim((string) ($primaryVoucher?->object_name ?? ''));
        $accountingBuyerName = $accountingDescription !== '' ? $accountingDescription : $accountingObjectName;
        $accountingAddress = trim((string) ($primaryVoucher?->address ?? ''));

        $savedTaxCode = trim((string) ($primaryCustomer?->tax_code ?? ''));
        $savedTaxCompany = trim((string) ($primaryCustomer?->tax_company_name ?? ''));
        $savedTaxAddress = trim((string) ($primaryCustomer?->tax_address ?? ''));
        $savedTaxEmail = trim((string) ($primaryCustomer?->tax_email ?? ''));
        $fallbackAddr = $wardProvince !== '' ? $wardProvince : $accountingAddress;

        return [
            'orders'               => $orders,
            'order_summaries'      => $orderSummaries,
            'vouchers'             => $vouchers,
            'raw_items'            => $rawItems,
            'merged_items'         => $mergedItems,
            'unmerged_items_count' => count($rawItems),
            'calibrated_items'     => $calibratedItems,
            'orders_total_amount'  => round($ordersTotalAmount, 0),
            'orders_discount_sum'  => round($ordersDiscountTotal, 0),
            'raw_items_total'      => round($rawItemsTotal, 0),
            'vouchers_total'       => round($vouchersTotal, 0),
            'target_with_vat'      => $vatCalc['with_vat'],
            'vat_percent'          => $vatPercent,
            'calc_mode'            => $calcMode,
            'pre_vat_percent'      => $preVatPercent,
            'after_vat_percent'    => $afterVatPercent,
            'pre_vat_amount'       => $vatCalc['pre_vat'],
            'tax_amount'           => $vatCalc['tax_amount'],
            'buyer_defaults'       => [
                'customer_id'      => $primaryCustomer?->id,
                'buyerName'        => $savedTaxCode !== '' ? '' : $accountingBuyerName,
                'buyerLegalName'   => $savedTaxCode !== '' ? $savedTaxCompany : '',
                'buyerTaxCode'     => $savedTaxCode,
                'buyerAddressLine' => $savedTaxAddress !== '' ? $savedTaxAddress : $fallbackAddr,
                'buyerPhoneNumber' => '',
                'buyerEmail'       => $savedTaxEmail,
            ],
        ];
    }

    /**
     * Tính ngược tiền trước VAT & tiền thuế từ Tiền cuối (Sau VAT).
     * Đảm bảo pre_vat + tax_amount === with_vat chính xác từng đồng.
     */
    public function computeReverseVat(float $withVat, float $vatPercent = 10.0): array
    {
        $withVat = round($withVat, 0);
        if ($vatPercent <= 0) {
            return [
                'with_vat'   => $withVat,
                'pre_vat'    => $withVat,
                'tax_amount' => 0.0,
            ];
        }

        $preVat = round($withVat / (1 + ($vatPercent / 100)), 0);
        $taxAmount = round($withVat - $preVat, 0);

        return [
            'with_vat'   => $withVat,
            'pre_vat'    => $preVat,
            'tax_amount' => $taxAmount,
        ];
    }

    /**
     * Trích xuất toàn bộ các dòng có phát sinh tiền (> 0) trong 1 đơn hàng.
     */
    public function extractMonetaryLinesFromOrder(Order $order): array
    {
        if ($order->isNhapKho() || $order->relation_type === 'warranty') {
            return [];
        }

        $orderCode = $order->order_code ?: ('#' . $order->id);
        $lines = [];
        $isRework = $order->relation_type === 'rework';

        // 1. Các dòng vật tư / sản phẩm có tiền trên supplies
        if (!$isRework) {
            foreach ($order->supplies as $supply) {
                $supplyType = $supply->resolveSupplyType($order->type);
                $supplyCode = trim((string) ($supply->order_supply_code ?? ''));
                $supplyName = trim((string) ($supply->supply_name ?? ''));

                if ($supplyType === 'glass') {
                    foreach ($supply->glassItems as $gItem) {
                        $amount = round((float) ($gItem->total_price ?? 0), 0);
                        $unitPrice = (float) ($gItem->unit_price ?? 0);
                        $area = (float) ($gItem->area_m2 ?? 0);
                        $wingQty = (float) ($gItem->wing_quantity ?? 0);
                        $qty = $area > 0 ? $area : ($wingQty > 0 ? $wingQty : 1.0);

                        if ($amount <= 0 && $unitPrice > 0) {
                            $amount = round($qty * $unitPrice, 0);
                        }
                        if ($amount <= 0) {
                            continue;
                        }

                        $unit = $area > 0 ? 'm2' : (trim((string) ($gItem->unit ?? '')) ?: 'Cánh');
                        $prodName = trim((string) ($gItem->product_name ?? ''));
                        $label = $supplyName !== '' ? $supplyName : ($prodName ?: 'Sản phẩm kính');

                        $cleanQty = max(0.01, round($qty, 2));
                        $cleanPrice = $unitPrice > 0 ? round($unitPrice, 0) : round($amount / $cleanQty, 0);
                        $itemCodeRaw = trim((string) ($supplyCode ?: $gItem->product_code)) ?: 'KINH';
                        $taxProd = $this->resolveTaxProductByCode($itemCodeRaw);

                        $lines[] = [
                            'order_id'            => $order->id,
                            'order_code'          => $orderCode,
                            'source'              => 'supply_glass',
                            'itemCode'            => $taxProd ? $taxProd->code : $itemCodeRaw,
                            'itemName'            => $taxProd ? $taxProd->name : $label,
                            'tax_product_matched' => $taxProd !== null,
                            'unitName'            => $unit,
                            'quantity'            => $cleanQty,
                            'unitPrice'           => $cleanPrice,
                            'orig_unit_price'     => $cleanPrice,
                            'raw_amount'          => $amount,
                        ];
                    }
                } elseif ($supplyType !== 'min_late') {
                    foreach ($supply->items as $aItem) {
                        $amount = round((float) ($aItem->total_price ?? 0), 0);
                        $unitPrice = (float) ($aItem->unit_price ?? 0);
                        $wingArea = (float) ($aItem->wing_area ?? 0);
                        $molding = (float) ($aItem->molding_length ?? 0);
                        $sheetQty = (float) ($aItem->quantity ?? 0);

                        if ($wingArea > 0) {
                            $qty = $wingArea;
                            $unit = 'm2';
                        } elseif ($molding > 0) {
                            $qty = $molding;
                            $unit = 'm';
                        } else {
                            $qty = $sheetQty > 0 ? $sheetQty : 1.0;
                            $unit = 'Tấm';
                        }

                        if ($amount <= 0 && $unitPrice > 0) {
                            $amount = round($qty * $unitPrice, 0);
                        }
                        if ($amount <= 0) {
                            continue;
                        }

                        $prodName = trim((string) ($aItem->product_name ?? ''));
                        $isLaborRow = $prodName !== '' && (
                            mb_stripos($prodName, 'giả dày', 0, 'UTF-8') !== false
                            || mb_stripos($prodName, 'công ', 0, 'UTF-8') !== false
                        );
                        if ($isLaborRow) {
                            $label = $prodName;
                        } elseif ($supplyName !== '') {
                            $label = $supplyName;
                        } else {
                            $label = $prodName ?: 'Sản phẩm Acrylic';
                        }

                        $cleanQty = max(0.01, round($qty, 2));
                        $cleanPrice = $unitPrice > 0 ? round($unitPrice, 0) : round($amount / $cleanQty, 0);
                        $itemCodeRaw = $supplyCode ?: 'ACRYLIC';
                        $taxProd = $isLaborRow ? null : $this->resolveTaxProductByCode($itemCodeRaw);

                        $lines[] = [
                            'order_id'            => $order->id,
                            'order_code'          => $orderCode,
                            'source'              => 'supply_acrylic',
                            'itemCode'            => $taxProd ? $taxProd->code : $itemCodeRaw,
                            'itemName'            => $taxProd ? $taxProd->name : $label,
                            'tax_product_matched' => $taxProd !== null,
                            'unitName'            => $unit,
                            'quantity'            => $cleanQty,
                            'unitPrice'           => $cleanPrice,
                            'orig_unit_price'     => $cleanPrice,
                            'raw_amount'          => $amount,
                        ];
                    }
                }
            }
        }

        // 2. Các dòng tiền trong Chi tiết hóa đơn / Dịch vụ & Vật tư (payment_details)
        foreach ($order->paymentDetails as $detail) {
            $name = trim((string) ($detail->name ?? ''));
            if ($name === '') {
                continue;
            }
            $qty = (float) ($detail->quantity ?? 0);
            if ($qty <= 0) {
                $qty = 1.0;
            }
            $amount = round((float) ($detail->total ?? 0), 0);
            $price = (float) ($detail->price ?? 0);
            $priceOnly = (float) ($detail->price_only ?? 0);

            if ($amount <= 0 && ($price > 0 || $priceOnly > 0)) {
                $amount = round($qty * ($price + $priceOnly), 0);
            }
            if ($amount <= 0) {
                continue;
            }

            $cleanQty = max(0.01, round($qty, 2));
            $combinedUnit = $price + $priceOnly;
            $cleanPrice = $combinedUnit > 0 ? round($combinedUnit, 0) : round($amount / $cleanQty, 0);

            $lines[] = [
                'order_id'        => $order->id,
                'order_code'      => $orderCode,
                'source'          => 'payment_detail',
                'itemCode'        => 'DV',
                'itemName'        => $name,
                'unitName'        => trim((string) ($detail->unit ?? '')) ?: 'Lần',
                'quantity'        => $cleanQty,
                'unitPrice'       => $cleanPrice,
                'orig_unit_price' => $cleanPrice,
                'raw_amount'      => $amount,
            ];
        }

        // Nếu đơn hàng vẫn có total_amount > 0 nhưng không có dòng chi tiết nào (VD đơn dữ liệu cũ / nhập tổng), tạo 1 dòng tổng theo đơn
        if (empty($lines) && (float) ($order->total_amount ?? 0) > 0) {
            $fallbackAmt = round((float) $order->total_amount, 0);
            $lines[] = [
                'order_id'        => $order->id,
                'order_code'      => $orderCode,
                'source'          => 'order_total',
                'itemCode'        => $orderCode,
                'itemName'        => 'Gia công & vật tư theo đơn hàng ' . $orderCode,
                'unitName'        => 'Đơn',
                'quantity'        => 1,
                'unitPrice'       => $fallbackAmt,
                'orig_unit_price' => $fallbackAmt,
                'raw_amount'      => $fallbackAmt,
            ];
        }

        return $lines;
    }

    /**
     * Tự động gộp các dòng có cùng Tên sản phẩm/màu ván/dịch vụ và cùng Đơn vị tính
     * across 1 hoặc nhiều đơn hàng để tránh hóa đơn bị tách thành quá nhiều dòng nhỏ.
     */
    public function mergeMonetaryLines(array $lines): array
    {
        $grouped = [];

        foreach ($lines as $row) {
            $name = preg_replace('/\s+/u', ' ', trim((string) ($row['itemName'] ?? '')));
            $unit = preg_replace('/\s+/u', ' ', trim((string) ($row['unitName'] ?? ''))) ?: 'Lô';
            if ($name === '') {
                continue;
            }

            $key = mb_strtolower($name, 'UTF-8') . '||' . mb_strtolower($unit, 'UTF-8');
            $qty = max(0.0, (float) ($row['quantity'] ?? 0));
            $amt = (float) ($row['raw_amount'] ?? 0);
            $orderCode = trim((string) ($row['order_code'] ?? ''));

            if (!isset($grouped[$key])) {
                $cleanQty = max(0.01, round($qty, 2));
                $basePrice = (float) ($row['orig_unit_price'] ?? $row['unitPrice'] ?? 0);
                $cleanPrice = $basePrice > 0 ? round($basePrice, 0) : round($amt / $cleanQty, 0);
                $grouped[$key] = [
                    'order_id'        => $row['order_id'] ?? null,
                    'order_codes'     => $orderCode !== '' ? [$orderCode] : [],
                    'order_code'      => $orderCode,
                    'source'              => $row['source'] ?? 'merged',
                    'itemCode'            => trim((string) ($row['itemCode'] ?? 'SP')) ?: 'SP',
                    'itemName'            => $name,
                    'tax_product_matched' => !empty($row['tax_product_matched']),
                    'unitName'            => $unit,
                    'quantity'        => $cleanQty,
                    'unitPrice'       => $cleanPrice,
                    'orig_unit_price' => $cleanPrice,
                    'raw_amount'      => $amt,
                ];
            } else {
                $grouped[$key]['quantity'] = max(0.01, round($grouped[$key]['quantity'] + $qty, 2));
                $grouped[$key]['raw_amount'] = round($grouped[$key]['raw_amount'] + $amt, 0);
                $newQty = $grouped[$key]['quantity'];
                $avgPrice = $newQty > 0 ? round($grouped[$key]['raw_amount'] / $newQty, 0) : $grouped[$key]['raw_amount'];
                $grouped[$key]['unitPrice'] = $avgPrice;
                $grouped[$key]['orig_unit_price'] = $avgPrice;

                if ($orderCode !== '' && !in_array($orderCode, $grouped[$key]['order_codes'], true)) {
                    $grouped[$key]['order_codes'][] = $orderCode;
                    $grouped[$key]['order_code'] = implode(', ', $grouped[$key]['order_codes']);
                }
            }
        }

        return array_values($grouped);
    }

    /**
     * Phân bổ tổng tiền trước VAT mục tiêu lên từng dòng hàng:
     * ưu tiên điều chỉnh SỐ LƯỢNG (làm tròn tối đa 2 chữ số thập phân) và giữ ĐƠN GIÁ gần đơn giá gốc,
     * phần dư làm tròn được cân đối vào dòng lớn nhất để SUM(amount) === targetPreVat chính xác từng đồng.
     */
    public function allocatePreVatAcrossItems(array $items, float $targetPreVat, float $vatPercent = 10.0): array
    {
        $targetPreVat = round($targetPreVat, 0);
        if (empty($items)) {
            return [];
        }

        $rawSum = array_sum(array_map(fn ($r) => max(0.0, (float) ($r['raw_amount'] ?? 0)), $items));
        $result = [];
        $runningPreVat = 0.0;
        $maxIdx = 0;

        foreach ($items as $idx => $item) {
            $rawAmt = max(0.0, (float) ($item['raw_amount'] ?? 0));
            $origQty = max(0.01, round((float) ($item['quantity'] ?? 1), 2));
            $basePrice = max(0.0, round((float) ($item['orig_unit_price'] ?? $item['unitPrice'] ?? ($rawAmt / $origQty)), 0));

            if ($rawSum > 0 && $targetPreVat > 0) {
                $scaledTarget = $targetPreVat * ($rawAmt / $rawSum);
            } else {
                $scaledTarget = $idx === 0 ? $targetPreVat : 0.0;
            }

            if ($basePrice > 0 && ($scaledTarget / $basePrice) >= 0.01) {
                $newQty = max(0.01, round($scaledTarget / $basePrice, 2));
                $newUnitPrice = $basePrice;
                $newAmount = round($newQty * $newUnitPrice, 0);
            } elseif ($scaledTarget >= 100) {
                $newQty = 0.01;
                $newUnitPrice = round($scaledTarget / 0.01, 0);
                $newAmount = round($newQty * $newUnitPrice, 0);
            } else {
                $newQty = 1.0;
                $newUnitPrice = round($scaledTarget, 0);
                $newAmount = $newUnitPrice;
            }

            if ($newAmount > ($result[$maxIdx]['amount'] ?? -1)) {
                $maxIdx = $idx;
            }

            $runningPreVat += $newAmount;
            $fitted = VinvoicePayloadBuilder::fitQtyAndUnitPrice($newQty, $newAmount, $newUnitPrice);
            $result[] = array_merge($item, [
                'quantity'        => $fitted['quantity'],
                'unitPrice'       => $fitted['unitPrice'],
                'orig_unit_price' => $basePrice > 0 ? $basePrice : $fitted['unitPrice'],
                'amount'          => $newAmount,
            ]);
        }

        // Bù phần dư làm tròn vào dòng lớn nhất -> đảm bảo quantity * unitPrice khớp Thành tiền để V-Invoice luôn duyệt
        $diff = round($targetPreVat - $runningPreVat, 0);
        if ($diff != 0.0 && isset($result[$maxIdx])) {
            $newAmt = max(0.0, round($result[$maxIdx]['amount'] + $diff, 0));
            $basePrice = max(0.0, (float) ($result[$maxIdx]['orig_unit_price'] ?? 0));
            $qtyGuess = ($basePrice > 0 && ($newAmt / $basePrice) >= 0.01)
                ? max(0.01, round($newAmt / $basePrice, 2))
                : max(0.01, (float) $result[$maxIdx]['quantity']);

            $fittedMax = VinvoicePayloadBuilder::fitQtyAndUnitPrice($qtyGuess, $newAmt, $basePrice > 0 ? $basePrice : null);
            $result[$maxIdx]['quantity'] = $fittedMax['quantity'];
            $result[$maxIdx]['unitPrice'] = $fittedMax['unitPrice'];
            $result[$maxIdx]['amount'] = $newAmt;
        }

        // Tính thuế VAT từng dòng
        foreach ($result as &$row) {
            $row['taxPercentage'] = $vatPercent;
            $row['taxAmount'] = $vatPercent > 0 ? round($row['amount'] * $vatPercent / 100, 0) : 0.0;
            $row['amountWithTax'] = round($row['amount'] + $row['taxAmount'], 0);
        }
        unset($row);

        return $result;
    }

    private function loadOrdersAndVouchers(array $orderIds, array $voucherIds): array
    {
        $cleanOrderIds = array_values(array_unique(array_filter(array_map('intval', $orderIds))));
        $cleanVoucherIds = array_values(array_unique(array_filter(array_map('intval', $voucherIds))));

        $orders = empty($cleanOrderIds)
            ? collect()
            : Order::with([
                'customer:id,customer_code,name,ward,province,market_group_id,tax_code,tax_company_name,tax_address,tax_email',
                'supplies.items',
                'supplies.glassItems',
                'paymentDetails',
            ])
                ->whereIn('id', $cleanOrderIds)
                ->orderBy('order_date')
                ->orderBy('id')
                ->get();

        $vouchers = empty($cleanVoucherIds)
            ? collect()
            : AccountingVoucher::with(['customer:id,customer_code,name,ward,province,tax_code,tax_company_name,tax_address,tax_email'])
                ->whereIn('id', $cleanVoucherIds)
                ->orderBy('accounting_date')
                ->orderBy('id')
                ->get();

        return [$orders, $vouchers];
    }

    private function resolvePrimaryCustomer(Collection $orders, Collection $vouchers): ?\App\Models\Customer
    {
        foreach ($orders as $order) {
            if ($order->customer) {
                return $order->customer;
            }
        }
        foreach ($vouchers as $voucher) {
            if ($voucher->customer) {
                return $voucher->customer;
            }
        }
        return null;
    }
}
