<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CustomerMonthlyDiscountSyncService
{
    /**
     * Phân tích văn bản chính sách (customers.policy) thành danh sách mốc chiết khấu tháng.
     *
     * @return array{
     *     tiers: array<int, array{min_amount: float, percent: float}>,
     *     has_discount_hint: bool,
     *     matched_clauses: array<int, string>
     * }
     */
    public function parsePolicyText(?string $policyText): array
    {
        $raw = trim((string) $policyText);
        if ($raw === '') {
            return [
                'tiers'             => [],
                'has_discount_hint' => false,
                'matched_clauses'   => [],
            ];
        }

        // Chuẩn hóa khoảng trắng nhưng giữ xuống dòng
        $normalized = preg_replace('/[ \t]+/u', ' ', $raw);
        $clauses = $this->splitClauses($normalized);

        $tiersByAmount = [];
        $matchedClauses = [];
        $hasDiscountHint = false;

        foreach ($clauses as $clause) {
            $clauseLower = mb_strtolower($clause, 'UTF-8');

            $mentionsDiscount = $this->containsDiscountKeyword($clauseLower);
            if ($mentionsDiscount) {
                $hasDiscountHint = true;
            }

            // Bỏ qua câu thuần về vận chuyển / tặng kèm / gia công miễn phí nếu không nói đến chiết khấu/%
            if (!$mentionsDiscount) {
                continue;
            }

            $segments = $this->splitSegments($clause);
            $clauseMatched = false;

            foreach ($segments as $seg) {
                $segLower = mb_strtolower($seg, 'UTF-8');
                $percents = $this->extractPercents($seg);
                $amounts  = $this->extractAmounts($seg);

                if (!empty($percents)) {
                    $hasDiscountHint = true;
                }

                // Nếu đoạn chỉ nói vận chuyển / freeship mà không có % thì bỏ qua
                if (empty($percents) || empty($amounts)) {
                    continue;
                }

                $segPairs = $this->pairAmountsAndPercents($segLower, $amounts, $percents);
                if (!empty($segPairs)) {
                    $clauseMatched = true;
                    foreach ($segPairs as $pair) {
                        $amtKey = (string) round($pair['min_amount']);
                        $pct = round((float) $pair['percent'], 2);
                        if ($pair['min_amount'] >= 1000000 && $pct > 0 && $pct <= 50) {
                            if (!isset($tiersByAmount[$amtKey]) || $pct > $tiersByAmount[$amtKey]['percent']) {
                                $tiersByAmount[$amtKey] = [
                                    'min_amount' => (float) round($pair['min_amount']),
                                    'percent'    => $pct,
                                ];
                            }
                        }
                    }
                }
            }

            if ($clauseMatched) {
                $matchedClauses[] = trim($clause);
            }
        }

        $tiers = array_values($tiersByAmount);
        usort($tiers, fn ($a, $b) => $a['min_amount'] <=> $b['min_amount']);

        return [
            'tiers'             => $tiers,
            'has_discount_hint' => $hasDiscountHint,
            'matched_clauses'   => $matchedClauses,
        ];
    }

    /**
     * Quét danh sách khách hàng trong phạm vi quyền xem của user để xem trước đồng bộ.
     */
    public function buildPreviewForUser(?User $user): array
    {
        $query = Customer::query()
            ->select(['id', 'customer_code', 'name', 'policy', 'monthly_discount_policy'])
            ->whereNotNull('policy')
            ->whereRaw("TRIM(policy) != ''")
            ->orderBy('id');

        if ($user && !$user->canViewAllMarketGroups()) {
            $userMarketGroupIds = $user->marketGroups()->pluck('market_groups.id');
            $query->whereInMarketGroups($userMarketGroupIds);
        }

        $customers = $query->get();

        $rows = [];
        $parsedCount = 0;
        $parsedNewCount = 0;
        $needsReviewCount = 0;
        $alreadyConfiguredCount = 0;

        foreach ($customers as $c) {
            $parsed = $this->parsePolicyText($c->policy);
            $existing = $this->normalizeExistingTiers($c->monthly_discount_policy);
            $hasExisting = !empty($existing['tiers']);

            if ($hasExisting) {
                $alreadyConfiguredCount++;
            }

            if (!empty($parsed['tiers'])) {
                $status = 'parsed';
                $parsedCount++;
                if (!$hasExisting) {
                    $parsedNewCount++;
                }
            } elseif ($parsed['has_discount_hint']) {
                $status = 'needs_review';
                if (!$hasExisting) {
                    $needsReviewCount++;
                }
            } else {
                // Ghi chú không liên quan tới chiết khấu (ví dụ chỉ ghi vận chuyển, công nợ...)
                $status = 'non_discount';
            }

            $rows[] = [
                'id'               => $c->id,
                'customer_code'    => $c->customer_code ?: '—',
                'name'             => $c->name,
                'policy'           => trim((string) $c->policy),
                'parsed_tiers'     => $parsed['tiers'],
                'existing_tiers'   => $existing['tiers'],
                'existing_active'  => $existing['is_active'],
                'has_existing'     => $hasExisting,
                'has_discount_hint'=> $parsed['has_discount_hint'],
                'status'           => $status,
                'show_url'         => route('customers.show', ['customer' => $c->id, 'tab' => 'discount']),
            ];
        }

        return [
            'rows' => $rows,
            'summary' => [
                'total_with_policy' => count($rows),
                'parsed_total'      => $parsedCount,
                'parsed_new'        => $parsedNewCount,
                'needs_review'      => $needsReviewCount,
                'already_configured'=> $alreadyConfiguredCount,
            ],
        ];
    }

    /**
     * Lưu đồng bộ monthly_discount_policy hàng loạt cho danh sách khách hàng đã chọn.
     */
    public function applyBulkSync(array $items, ?User $user): array
    {
        $cleanItems = [];
        foreach ($items as $item) {
            $cid = (int) ($item['customer_id'] ?? 0);
            if ($cid <= 0) {
                continue;
            }

            $tiers = [];
            foreach (($item['tiers'] ?? []) as $tier) {
                $rawMin = str_replace(['.', ',', ' '], '', (string) ($tier['min_amount'] ?? '0'));
                $minAmt = (float) $rawMin;
                $pct = round((float) ($tier['percent'] ?? 0), 2);
                if ($minAmt > 0 && $pct > 0 && $pct <= 100) {
                    $tiers[] = [
                        'min_amount' => $minAmt,
                        'percent'    => $pct,
                    ];
                }
            }

            if (empty($tiers)) {
                continue;
            }

            usort($tiers, fn ($a, $b) => $a['min_amount'] <=> $b['min_amount']);

            $cleanItems[$cid] = [
                'tiers'     => $tiers,
                'is_active' => array_key_exists('is_active', $item) ? (bool) $item['is_active'] : true,
                'note'      => isset($item['note']) ? trim((string) $item['note']) : '',
            ];
        }

        if (empty($cleanItems)) {
            return ['updated' => 0, 'skipped' => 0];
        }

        $customers = Customer::whereIn('id', array_keys($cleanItems))->get()->keyBy('id');
        $updated = 0;
        $skipped = 0;

        DB::transaction(function () use ($cleanItems, $customers, $user, &$updated, &$skipped) {
            foreach ($cleanItems as $cid => $payload) {
                $customer = $customers->get($cid);
                if (!$customer || ($user && !$customer->isAccessibleBy($user))) {
                    $skipped++;
                    continue;
                }

                $customer->update([
                    'monthly_discount_policy' => [
                        'is_active' => $payload['is_active'],
                        'tiers'     => $payload['tiers'],
                        'note'      => $payload['note'] !== '' ? $payload['note'] : 'Đồng bộ từ ghi chú chính sách KH',
                    ],
                ]);
                $updated++;
            }
        });

        return ['updated' => $updated, 'skipped' => $skipped];
    }

    private function normalizeExistingTiers($policy): array
    {
        if (!is_array($policy)) {
            return ['is_active' => true, 'tiers' => []];
        }

        $isActive = array_key_exists('is_active', $policy) ? (bool) $policy['is_active'] : true;
        $tiers = $policy['tiers'] ?? [];
        if (empty($tiers) && !empty($policy['min_amount'])) {
            $tiers = [[
                'min_amount' => (float) ($policy['min_amount'] ?? 0),
                'percent'    => (float) ($policy['percent'] ?? 0),
            ]];
        }

        $normalized = [];
        foreach ($tiers as $t) {
            $minAmt = (float) ($t['min_amount'] ?? 0);
            $pct = (float) ($t['percent'] ?? 0);
            if ($minAmt > 0 && $pct > 0) {
                $normalized[] = ['min_amount' => $minAmt, 'percent' => $pct];
            }
        }
        usort($normalized, fn ($a, $b) => $a['min_amount'] <=> $b['min_amount']);

        return ['is_active' => $isActive, 'tiers' => $normalized];
    }

    private function splitClauses(string $text): array
    {
        $lines = preg_split('/\r?\n+/u', $text) ?: [$text];
        $clauses = [];

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            // Tách theo dấu chấm câu (không cắt dấu chấm hàng nghìn/thập phân), chấm phẩy, hoặc đầu gạch đầu dòng " - "
            $parts = preg_split('/(?:;\s*|(?<!\d)\.(?!\d)\s*|(?<=[^\d%])\s+-\s+(?=(?:chiết khấu|\bck\b|doanh số|\bds\b|miễn phí|tặng|hỗ trợ|giảm|freeship)))/iu', $line);
            foreach ($parts ?: [$line] as $part) {
                $part = ltrim(trim($part), "-•* \t");
                if ($part !== '') {
                    $clauses[] = $part;
                }
            }
        }

        return $clauses;
    }

    private function splitSegments(string $clause): array
    {
        // Tách các mốc chiết khấu trong 1 câu theo dấu phẩy (không cắt "30,000,000" hoặc "2,5%"), "|", hoặc " và " khi vế sau chứa từ khóa CK/%
        $segments = preg_split('/(?:\s*(?<!\d),(?!\d)\s*|\s*,(?=\s)|\s*\|\s*|\s+\bvà\b\s+(?=[^,;|]*(?:chiết khấu|\bck\b|%)))/iu', $clause);
        return array_values(array_filter(array_map('trim', $segments ?: [$clause]), fn ($s) => $s !== ''));
    }

    private function containsDiscountKeyword(string $lower): bool
    {
        return (bool) preg_match('/(?:chiết khấu|chiet khau|\bck\b|doanh số|doanh thu|\bds\b|%)/iu', $lower);
    }

    /**
     * Trích xuất các giá trị % cùng vị trí xuất hiện trong đoạn.
     *
     * @return array<int, array{value: float, pos: int}>
     */
    private function extractPercents(string $segment): array
    {
        $results = [];
        if (preg_match_all('/(\d+(?:[.,]\d+)?)\s*%/u', $segment, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[1] as $m) {
                $val = (float) str_replace(',', '.', $m[0]);
                if ($val > 0 && $val <= 50) {
                    $results[] = ['value' => $val, 'pos' => (int) $m[1]];
                }
            }
        }
        return $results;
    }

    /**
     * Trích xuất các mốc tiền (VNĐ >= 1.000.000) cùng vị trí xuất hiện.
     *
     * @return array<int, array{value: float, pos: int, end: int}>
     */
    private function extractAmounts(string $segment): array
    {
        $found = [];

        // 1. Dạng "30tr", "30 triệu", "30-50tr", "30.5tr", "1 tỷ", "1.2 tỷ"
        if (preg_match_all('/(?:(\d+(?:[.,]\d+)?)\s*[-–~]\s*)?(\d+(?:[.,]\d+)?)\s*(tỷ|ty|triệu|trieu|tr|m)\b/iu', $segment, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as $idx => $fullMatch) {
                $lowerBound = $matches[1][$idx][0] ?? '';
                $numStr = $lowerBound !== '' ? $lowerBound : $matches[2][$idx][0];
                $unit = mb_strtolower($matches[3][$idx][0], 'UTF-8');
                $mult = in_array($unit, ['tỷ', 'ty'], true) ? 1000000000 : 1000000;
                $val = (float) str_replace(',', '.', $numStr) * $mult;
                if ($val >= 1000000) {
                    $start = (int) $fullMatch[1];
                    $found[] = [
                        'value' => $val,
                        'pos'   => $start,
                        'end'   => $start + strlen($fullMatch[0]),
                    ];
                }
            }
        }

        // 2. Dạng "30.000.000", "30,000,000", "30 000 000" hoặc khoảng "30.000.000 - 50.000.000"
        if (preg_match_all('/(?:(\d{1,3}(?:[., ]\d{3}){2,})\s*[-–~]\s*)?(\d{1,3}(?:[., ]\d{3}){2,})(?:\s*(?:vnđ|vnd|đ|d))?\b/iu', $segment, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as $idx => $fullMatch) {
                $start = (int) $fullMatch[1];
                $end = $start + strlen($fullMatch[0]);
                if ($this->overlapsRange($start, $end, $found)) {
                    continue;
                }
                $lowerBound = $matches[1][$idx][0] ?? '';
                $rawNum = $lowerBound !== '' ? $lowerBound : $matches[2][$idx][0];
                $digits = preg_replace('/[^\d]/', '', $rawNum);
                $val = (float) $digits;
                if ($val >= 1000000) {
                    $found[] = ['value' => $val, 'pos' => $start, 'end' => $end];
                }
            }
        }

        // 3. Dạng số nguyên liền >= 7 chữ số (vd: 30000000)
        if (preg_match_all('/\b(\d{7,11})(?:\s*(?:vnđ|vnd|đ|d))?\b/iu', $segment, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as $idx => $fullMatch) {
                $start = (int) $fullMatch[1];
                $end = $start + strlen($fullMatch[0]);
                if ($this->overlapsRange($start, $end, $found)) {
                    continue;
                }
                $val = (float) $matches[1][$idx][0];
                if ($val >= 1000000) {
                    $found[] = ['value' => $val, 'pos' => $start, 'end' => $end];
                }
            }
        }

        usort($found, fn ($a, $b) => $a['pos'] <=> $b['pos']);
        return $found;
    }

    private function overlapsRange(int $start, int $end, array $ranges): bool
    {
        foreach ($ranges as $r) {
            if ($start < $r['end'] && $end > $r['pos']) {
                return true;
            }
        }
        return false;
    }

    private function pairAmountsAndPercents(string $segLower, array $amounts, array $percents): array
    {
        $pairs = [];

        if (count($percents) === 1 && count($amounts) === 1) {
            $pairs[] = [
                'min_amount' => $amounts[0]['value'],
                'percent'    => $percents[0]['value'],
            ];
            return $pairs;
        }

        if (count($percents) === count($amounts) && count($percents) > 1) {
            for ($i = 0; $i < count($percents); $i++) {
                $pairs[] = [
                    'min_amount' => $amounts[$i]['value'],
                    'percent'    => $percents[$i]['value'],
                ];
            }
            return $pairs;
        }

        // Trường hợp có 1% nhưng nhiều số tiền (ví dụ vừa có chữ vận chuyển trong cùng đoạn): ưu tiên mốc tiền gần từ khóa doanh số/đạt/% nhất
        if (count($percents) === 1 && count($amounts) > 1) {
            // Nếu phân tách dấu "-" không nằm trong range (vd "miễn phí vận chuyển 5tr - đạt 30tr ck 3%"), lấy mốc lớn nhất / gần % nhất
            $pctPos = $percents[0]['pos'];
            $bestAmount = $amounts[0];
            $bestScore = PHP_INT_MAX;

            foreach ($amounts as $amt) {
                $dist = abs($amt['pos'] - $pctPos);
                if ($dist < $bestScore) {
                    $bestScore = $dist;
                    $bestAmount = $amt;
                }
            }

            $pairs[] = [
                'min_amount' => $bestAmount['value'],
                'percent'    => $percents[0]['value'],
            ];
        }

        return $pairs;
    }
}
