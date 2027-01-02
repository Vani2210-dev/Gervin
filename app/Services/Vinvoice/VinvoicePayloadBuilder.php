<?php

namespace App\Services\Vinvoice;

class VinvoicePayloadBuilder
{
    public static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /**
     * Build V-Invoice JSON payload from normalized form data.
     * Supports optional exact target_total_with_tax + vat_percent calibration
     * so pre-VAT + VAT always equals the exact cash-flow amount.
     */
    public static function buildInvoicePayload(array $input): array
    {
        $generalInput = is_array($input['generalInvoiceInfo'] ?? null) ? $input['generalInvoiceInfo'] : [];
        $buyerInput = is_array($input['buyerInfo'] ?? null) ? $input['buyerInfo'] : [];
        $sellerInput = is_array($input['sellerInfo'] ?? null) ? $input['sellerInfo'] : [];
        $itemsInput = is_array($input['itemInfo'] ?? null) ? $input['itemInfo'] : [];

        $transactionUuid = trim((string) ($generalInput['transactionUuid'] ?? ''));
        if ($transactionUuid === '' || strlen($transactionUuid) < 10) {
            $transactionUuid = self::uuidV4();
        }

        $issuedDateMs = $generalInput['invoiceIssuedDate'] ?? null;
        if ($issuedDateMs === '' || $issuedDateMs === null || (int) $issuedDateMs === 0) {
            $issuedDateMs = null;
        } else {
            $issuedDateMs = (int) $issuedDateMs;
        }

        $generalInvoiceInfo = [
            'transactionUuid'    => $transactionUuid,
            'invoiceType'        => (string) ($generalInput['invoiceType'] ?? '1'),
            'templateCode'       => trim((string) ($generalInput['templateCode'] ?? '')),
            'invoiceSeries'      => trim((string) ($generalInput['invoiceSeries'] ?? '')),
            'currencyCode'       => trim((string) ($generalInput['currencyCode'] ?? 'VND')) ?: 'VND',
            'exchangeRate'       => (float) ($generalInput['exchangeRate'] ?? 1),
            'adjustmentType'     => (string) ($generalInput['adjustmentType'] ?? '1'),
            'paymentStatus'      => (bool) ($generalInput['paymentStatus'] ?? true),
            'cusGetInvoiceRight' => (bool) ($generalInput['cusGetInvoiceRight'] ?? true),
        ];

        if ($issuedDateMs !== null) {
            $generalInvoiceInfo['invoiceIssuedDate'] = $issuedDateMs;
        }
        if (isset($generalInput['validation']) && $generalInput['validation'] !== '' && $generalInput['validation'] !== null) {
            $generalInvoiceInfo['validation'] = (int) $generalInput['validation'];
        }
        if (!empty($generalInput['invoiceNote'])) {
            $generalInvoiceInfo['invoiceNote'] = (string) $generalInput['invoiceNote'];
        }

        $buyerInfo = [
            'buyerName'          => (string) ($buyerInput['buyerName'] ?? ''),
            'buyerLegalName'     => (string) ($buyerInput['buyerLegalName'] ?? ''),
            'buyerTaxCode'       => trim((string) ($buyerInput['buyerTaxCode'] ?? '')),
            'buyerAddressLine'   => (string) ($buyerInput['buyerAddressLine'] ?? ''),
            'buyerPhoneNumber'   => (string) ($buyerInput['buyerPhoneNumber'] ?? ''),
            'buyerEmail'         => trim((string) ($buyerInput['buyerEmail'] ?? '')),
            'buyerNotGetInvoice' => isset($buyerInput['buyerNotGetInvoice']) ? (int) $buyerInput['buyerNotGetInvoice'] : 0,
        ];
        if (!empty($buyerInput['buyerIdNo'])) {
            $buyerInfo['buyerIdNo'] = trim((string) $buyerInput['buyerIdNo']);
            $buyerInfo['buyerIdType'] = (string) ($buyerInput['buyerIdType'] ?? '1');
        }

        $sellerInfo = [];
        if (!empty($sellerInput['sellerTaxCode']) && !empty($sellerInput['sellerLegalName']) && !empty($sellerInput['sellerAddressLine'])) {
            foreach (['sellerTaxCode', 'sellerLegalName', 'sellerAddressLine', 'sellerPhoneNumber', 'sellerEmail', 'sellerBankName', 'sellerBankAccount'] as $field) {
                if (!empty($sellerInput[$field])) {
                    $sellerInfo[$field] = (string) $sellerInput[$field];
                }
            }
        }

        $paymentMethodName = trim((string) ($input['paymentMethodName'] ?? 'TM/CK')) ?: 'TM/CK';
        $paymentMethod = trim((string) ($input['paymentMethod'] ?? '3')) ?: '3';
        $payments = [
            [
                'paymentMethod'     => $paymentMethod,
                'paymentMethodName' => $paymentMethodName,
            ],
        ];

        $builtItems = [];
        $taxGroups = [];
        $sumLineWithoutTax = 0.0;
        $totalDiscount = 0.0;
        $totalTaxAmount = 0.0;
        $lastPositiveTaxPct = 0.0;

        $lineNo = 1;
        foreach ($itemsInput as $rawItem) {
            if (!is_array($rawItem)) {
                continue;
            }
            $itemName = trim((string) ($rawItem['itemName'] ?? ''));
            if ($itemName === '') {
                continue;
            }

            $selection = (int) ($rawItem['selection'] ?? 1);
            $quantity = (float) ($rawItem['quantity'] ?? 1);
            if ($quantity <= 0) {
                $quantity = 1.0;
            }
            $unitPrice = (float) ($rawItem['unitPrice'] ?? 0);
            $discountPct = (float) ($rawItem['discount'] ?? 0);
            $itemDiscount = isset($rawItem['itemDiscount']) && $rawItem['itemDiscount'] !== ''
                ? (float) $rawItem['itemDiscount']
                : 0.0;

            $lineGross = isset($rawItem['itemTotalAmountWithoutTax']) && $rawItem['itemTotalAmountWithoutTax'] !== '' && $rawItem['itemTotalAmountWithoutTax'] !== null
                ? round((float) $rawItem['itemTotalAmountWithoutTax'], 0)
                : round($quantity * $unitPrice, 0);

            if ($itemDiscount == 0.0 && $discountPct > 0.0) {
                $itemDiscount = round($lineGross * $discountPct / 100, 0);
            }

            $lineAfterDiscount = round($lineGross - $itemDiscount, 0);
            if ($unitPrice <= 0 && $lineGross > 0 && $quantity > 0) {
                $unitPrice = round($lineGross / $quantity, 2);
            }

            $taxPercentage = isset($rawItem['taxPercentage']) && $rawItem['taxPercentage'] !== ''
                ? (float) $rawItem['taxPercentage']
                : 10.0;

            $taxAmount = isset($rawItem['taxAmount']) && $rawItem['taxAmount'] !== '' && $rawItem['taxAmount'] !== null
                ? round((float) $rawItem['taxAmount'], 0)
                : ($taxPercentage > 0 ? round($lineAfterDiscount * $taxPercentage / 100, 0) : 0.0);

            if ($taxPercentage > 0) {
                $lastPositiveTaxPct = $taxPercentage;
            }

            $itemRow = [
                'lineNumber'                   => $lineNo++,
                'selection'                    => $selection,
                'itemCode'                     => trim((string) ($rawItem['itemCode'] ?? '')) ?: ('SP' . str_pad((string) ($lineNo - 1), 2, '0', STR_PAD_LEFT)),
                'itemName'                     => $itemName,
                'unitName'                     => trim((string) ($rawItem['unitName'] ?? 'Lô')) ?: 'Lô',
                'unitPrice'                    => $unitPrice,
                'quantity'                     => $quantity,
                'itemTotalAmountWithoutTax'    => $lineGross,
                'itemTotalAmountAfterDiscount' => $lineAfterDiscount,
                'taxPercentage'                => $taxPercentage,
                'taxAmount'                    => $taxAmount,
                'itemTotalAmountWithTax'       => round($lineAfterDiscount + $taxAmount, 0),
                'discount'                     => $discountPct,
                'itemDiscount'                 => $itemDiscount,
            ];
            if (!empty($rawItem['itemNote'])) {
                $itemRow['itemNote'] = (string) $rawItem['itemNote'];
            }

            $builtItems[] = $itemRow;

            if ($selection === 3) {
                $totalDiscount += abs($lineAfterDiscount);
                $sumLineWithoutTax -= abs($lineAfterDiscount);
                $totalTaxAmount -= abs($taxAmount);
                $taxKey = (string) $taxPercentage;
                if (!isset($taxGroups[$taxKey])) {
                    $taxGroups[$taxKey] = ['taxPercentage' => $taxPercentage, 'taxableAmount' => 0.0, 'taxAmount' => 0.0];
                }
                $taxGroups[$taxKey]['taxableAmount'] -= abs($lineAfterDiscount);
                $taxGroups[$taxKey]['taxAmount'] -= abs($taxAmount);
            } else {
                $sumLineWithoutTax += $lineAfterDiscount;
                $totalDiscount += $itemDiscount;
                $totalTaxAmount += $taxAmount;
                $taxKey = (string) $taxPercentage;
                if (!isset($taxGroups[$taxKey])) {
                    $taxGroups[$taxKey] = ['taxPercentage' => $taxPercentage, 'taxableAmount' => 0.0, 'taxAmount' => 0.0];
                }
                $taxGroups[$taxKey]['taxableAmount'] += $lineAfterDiscount;
                $taxGroups[$taxKey]['taxAmount'] += $taxAmount;
            }
        }

        // Cân chỉnh exactTaxAmount (do làm tròn từng dòng hoặc người dùng nhập số tiền VAT) vào dòng lớn nhất
        if (isset($input['exactTaxAmount']) && $input['exactTaxAmount'] !== '' && $input['exactTaxAmount'] !== null && count($builtItems) > 0) {
            $exactTax = round((float) $input['exactTaxAmount'], 0);
            $taxDiff = round($exactTax - $totalTaxAmount, 0);
            if ($taxDiff != 0.0) {
                $maxIdx = 0;
                foreach ($builtItems as $idx => $it) {
                    if ($it['itemTotalAmountAfterDiscount'] > $builtItems[$maxIdx]['itemTotalAmountAfterDiscount']) {
                        $maxIdx = $idx;
                    }
                }
                if (($builtItems[$maxIdx]['taxAmount'] + $taxDiff) >= 0) {
                    $builtItems[$maxIdx]['taxAmount'] = round($builtItems[$maxIdx]['taxAmount'] + $taxDiff, 0);
                    $builtItems[$maxIdx]['itemTotalAmountWithTax'] = round(
                        $builtItems[$maxIdx]['itemTotalAmountAfterDiscount'] + $builtItems[$maxIdx]['taxAmount'],
                        0
                    );
                    $totalTaxAmount = $exactTax;
                    $taxKey = (string) $builtItems[$maxIdx]['taxPercentage'];
                    if (isset($taxGroups[$taxKey])) {
                        $taxGroups[$taxKey]['taxAmount'] = round($taxGroups[$taxKey]['taxAmount'] + $taxDiff, 0);
                    }
                }
            }
        }

        $totalWithoutTax = round($sumLineWithoutTax, 0);
        $totalTaxRounded = round($totalTaxAmount, 0);
        $totalWithTax = round($totalWithoutTax + $totalTaxRounded, 0);

        $summarizeInfo = [
            'sumOfTotalLineAmountWithoutTax' => $totalWithoutTax,
            'totalAmountWithoutTax'          => $totalWithoutTax,
            'totalAmountAfterDiscount'       => $totalWithoutTax,
            'totalTaxAmount'                 => $totalTaxRounded,
            'totalAmountWithTax'             => $totalWithTax,
            'totalAmountWithTaxInWords'      => self::amountToVietnameseWords((int) round($totalWithTax)),
            'discountAmount'                 => round($totalDiscount, 0),
        ];
        if ($lastPositiveTaxPct > 0) {
            $summarizeInfo['taxPercentage'] = $lastPositiveTaxPct;
        }

        $payload = [
            'generalInvoiceInfo' => $generalInvoiceInfo,
            'buyerInfo'          => $buyerInfo,
            'payments'           => $payments,
            'itemInfo'           => $builtItems,
            'taxBreakdowns'      => array_values($taxGroups),
            'summarizeInfo'      => $summarizeInfo,
        ];

        if (!empty($sellerInfo)) {
            $payload['sellerInfo'] = $sellerInfo;
        }

        return $payload;
    }

    public static function amountToVietnameseWords(int $number): string
    {
        if ($number === 0) {
            return 'Không đồng';
        }
        $negative = $number < 0;
        $number = abs($number);

        $digits = ['không', 'một', 'hai', 'ba', 'bốn', 'năm', 'sáu', 'bảy', 'tám', 'chín'];
        $units = ['', 'nghìn', 'triệu', 'tỷ', 'nghìn tỷ', 'triệu tỷ'];

        $readTriple = static function (int $num, bool $readZeroHundred) use ($digits): string {
            $hundred = intdiv($num, 100);
            $ten = intdiv($num % 100, 10);
            $one = $num % 10;
            $parts = [];

            if ($hundred > 0 || $readZeroHundred) {
                $parts[] = $digits[$hundred] . ' trăm';
            }

            if ($ten > 1) {
                $parts[] = $digits[$ten] . ' mươi';
                if ($one === 1) {
                    $parts[] = 'mốt';
                } elseif ($one === 5) {
                    $parts[] = 'lăm';
                } elseif ($one > 0) {
                    $parts[] = $digits[$one];
                }
            } elseif ($ten === 1) {
                $parts[] = 'mười';
                if ($one === 5) {
                    $parts[] = 'lăm';
                } elseif ($one > 0) {
                    $parts[] = $digits[$one];
                }
            } elseif ($one > 0) {
                if ($hundred > 0 || $readZeroHundred) {
                    $parts[] = 'linh';
                }
                $parts[] = $digits[$one];
            }

            return implode(' ', $parts);
        };

        $groups = [];
        while ($number > 0) {
            $groups[] = $number % 1000;
            $number = intdiv($number, 1000);
        }

        $chunks = [];
        for ($i = count($groups) - 1; $i >= 0; $i--) {
            if ($groups[$i] === 0) {
                continue;
            }
            $hasHigherGroup = $i < count($groups) - 1;
            $text = $readTriple($groups[$i], $hasHigherGroup);
            if ($units[$i] !== '') {
                $text .= ' ' . $units[$i];
            }
            $chunks[] = $text;
        }

        $sentence = trim(implode(' ', $chunks));
        if ($negative) {
            $sentence = 'âm ' . $sentence;
        }
        $first = mb_strtoupper(mb_substr($sentence, 0, 1, 'UTF-8'), 'UTF-8');
        $rest = mb_substr($sentence, 1, null, 'UTF-8');
        return $first . $rest . ' đồng chẵn';
    }
}
