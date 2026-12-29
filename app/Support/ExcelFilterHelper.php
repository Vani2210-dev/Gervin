<?php

namespace App\Support;

use Illuminate\Http\Request;

class ExcelFilterHelper
{
    public const EMPTY_TOKEN = '__EMPTY__';
    public const NONE_TOKEN  = '__NONE__';

    /**
     * Parse excel_filters[col][values|op|val] from request.
     */
    public static function parseFilters(Request $request, ?string $excludeCol = null): array
    {
        $raw = $request->input('excel_filters', []);
        if (!is_array($raw)) {
            return [];
        }

        $parsed = [];
        foreach ($raw as $col => $rule) {
            if (!is_string($col) || $col === '' || $col === $excludeCol || !is_array($rule)) {
                continue;
            }
            $values = isset($rule['values']) && is_array($rule['values'])
                ? array_values(array_map('strval', $rule['values']))
                : null;
            $op  = trim((string) ($rule['op'] ?? ''));
            $val = trim((string) ($rule['val'] ?? ''));

            if (($values !== null && count($values) > 0) || ($op !== '' && $val !== '')) {
                $parsed[$col] = [
                    'values' => $values,
                    'op'     => $op,
                    'val'    => $val,
                ];
            }
        }

        return $parsed;
    }

    public static function parseSort(Request $request): ?array
    {
        $col = trim((string) $request->input('excel_sort_col', ''));
        $dir = strtolower(trim((string) $request->input('excel_sort_dir', '')));
        if ($col !== '' && in_array($dir, ['asc', 'desc'], true)) {
            return ['col' => $col, 'dir' => $dir];
        }
        return null;
    }

    /**
     * Parse Vietnamese or standard number input (e.g. "15.000.000 đ", "5,46").
     */
    public static function parseNumeric(?string $str): ?float
    {
        if ($str === null) return null;
        $s = preg_replace('/(VNĐ|VND|₫|đ|m²|m2|tấm|%|kh|đơn|ngày)/iu', '', $str);
        $s = trim(preg_replace('/\s+/', '', (string) $s));
        if ($s === '' || !preg_match('/^[+\-]?\d[\d.,]*$/', $s)) {
            return null;
        }
        return self::parseVnNumberClean($s);
    }

    private static function parseVnNumberClean(string $s): float
    {
        if (preg_match('/^[+\-]?\d{1,3}(\.\d{3})+(,\d+)?$/', $s)) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
            return (float) $s;
        }
        if (preg_match('/^[+\-]?\d{1,3}(,\d{3})+(\.\d+)?$/', $s)) {
            return (float) str_replace(',', '', $s);
        }
        if (preg_match('/^[+\-]?\d+,\d{1,3}$/', $s)) {
            return (float) str_replace(',', '.', $s);
        }
        return (float) str_replace(',', '', $s);
    }

    /**
     * Parse Vietnamese date "dd/mm/yyyy" or "yyyy-mm-dd" to "Y-m-d".
     */
    public static function parseDateToYmd(?string $str): ?string
    {
        $s = trim((string) $str);
        if ($s === '') return null;
        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $s, $m)) {
            if (checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
                return sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
            }
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m)) {
            if (checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return $s;
            }
        }
        return null;
    }

    /**
     * Apply SQL filter on a string expression (column or CONCAT/COALESCE).
     */
    public static function applyStringSqlFilter($query, string $sqlExpr, array $rule): void
    {
        $values = $rule['values'] ?? null;
        if (is_array($values) && count($values) > 0) {
            if (in_array(self::NONE_TOKEN, $values, true)) {
                $query->whereRaw('1 = 0');
                return;
            }
            $wantEmpty = in_array(self::EMPTY_TOKEN, $values, true);
            $nonEmpty  = array_values(array_filter($values, fn ($v) => $v !== self::EMPTY_TOKEN && $v !== ''));

            $query->where(function ($sub) use ($sqlExpr, $wantEmpty, $nonEmpty) {
                if ($wantEmpty) {
                    $sub->whereRaw("({$sqlExpr} IS NULL OR TRIM({$sqlExpr}) = '')");
                }
                if (!empty($nonEmpty)) {
                    $placeholders = implode(',', array_fill(0, count($nonEmpty), '?'));
                    $sub->orWhereRaw("TRIM({$sqlExpr}) IN ({$placeholders})", $nonEmpty);
                }
            });
        }

        $op  = $rule['op'] ?? '';
        $val = trim((string) ($rule['val'] ?? ''));
        if ($op !== '' && $val !== '') {
            self::applyStringSqlOp($query, $sqlExpr, $op, $val);
        }
    }

    public static function applyStringSqlOp($query, string $sqlExpr, string $op, string $val): void
    {
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $val);
        switch ($op) {
            case 'equals':
                $query->whereRaw("LOWER(TRIM(COALESCE({$sqlExpr}, ''))) = LOWER(?)", [$val]);
                break;
            case 'not_equals':
                $query->whereRaw("LOWER(TRIM(COALESCE({$sqlExpr}, ''))) != LOWER(?)", [$val]);
                break;
            case 'contains':
                $query->whereRaw("COALESCE({$sqlExpr}, '') LIKE ?", ["%{$escaped}%"]);
                break;
            case 'not_contains':
                $query->whereRaw("COALESCE({$sqlExpr}, '') NOT LIKE ?", ["%{$escaped}%"]);
                break;
            case 'starts_with':
                $query->whereRaw("COALESCE({$sqlExpr}, '') LIKE ?", ["{$escaped}%"]);
                break;
            case 'ends_with':
                $query->whereRaw("COALESCE({$sqlExpr}, '') LIKE ?", ["%{$escaped}"]);
                break;
        }
    }

    /**
     * Apply SQL filter on a numeric column.
     */
    public static function applyNumericSqlFilter($query, string $sqlExpr, array $rule, int $roundStep = 0): void
    {
        $values = $rule['values'] ?? null;
        if (is_array($values) && count($values) > 0) {
            if (in_array(self::NONE_TOKEN, $values, true)) {
                $query->whereRaw('1 = 0');
                return;
            }
            $nums = [];
            $wantEmpty = false;
            foreach ($values as $v) {
                if ($v === self::EMPTY_TOKEN) {
                    $wantEmpty = true;
                    continue;
                }
                if (is_numeric($v)) {
                    $nums[] = (float) $v;
                } else {
                    $parsed = self::parseVnNumberClean((string) $v);
                    $nums[] = $parsed;
                }
            }
            $query->where(function ($sub) use ($sqlExpr, $nums, $wantEmpty, $roundStep) {
                if ($wantEmpty) {
                    $sub->whereRaw("{$sqlExpr} IS NULL");
                }
                if (!empty($nums)) {
                    $col = $roundStep === -3 ? "ROUND(COALESCE({$sqlExpr}, 0), -3)" : "COALESCE({$sqlExpr}, 0)";
                    $placeholders = implode(',', array_fill(0, count($nums), '?'));
                    $sub->orWhereRaw("{$col} IN ({$placeholders})", $nums);
                }
            });
        }

        $op  = $rule['op'] ?? '';
        $val = trim((string) ($rule['val'] ?? ''));
        if ($op !== '' && $val !== '') {
            $num = self::parseVnNumberClean(preg_replace('/[^\d.,+\-]/', '', $val));
            if ($op === 'gt') {
                $query->whereRaw("COALESCE({$sqlExpr}, 0) > ?", [$num]);
            } elseif ($op === 'lt') {
                $query->whereRaw("COALESCE({$sqlExpr}, 0) < ?", [$num]);
            } elseif ($op === 'equals') {
                $col = $roundStep === -3 ? "ROUND(COALESCE({$sqlExpr}, 0), -3)" : "COALESCE({$sqlExpr}, 0)";
                $query->whereRaw("{$col} = ?", [$num]);
            } elseif ($op === 'contains') {
                $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], preg_replace('/[.,\s]/', '', $val));
                if ($escaped !== '') {
                    $query->whereRaw("CAST(ROUND(COALESCE({$sqlExpr}, 0), 0) AS CHAR) LIKE ?", ["%{$escaped}%"]);
                }
            }
        }
    }

    /**
     * Apply SQL filter on a DATE/DATETIME expression using dd/mm/yyyy or Y-m-d values.
     */
    public static function applyDateSqlFilter($query, string $sqlExpr, array $rule): void
    {
        $values = $rule['values'] ?? null;
        if (is_array($values) && count($values) > 0) {
            if (in_array(self::NONE_TOKEN, $values, true)) {
                $query->whereRaw('1 = 0');
                return;
            }
            $wantEmpty = in_array(self::EMPTY_TOKEN, $values, true);
            $ymds = [];
            foreach ($values as $v) {
                if ($v === self::EMPTY_TOKEN) continue;
                $ymd = self::parseDateToYmd($v);
                if ($ymd) $ymds[] = $ymd;
            }
            $query->where(function ($sub) use ($sqlExpr, $wantEmpty, $ymds) {
                if ($wantEmpty) {
                    $sub->whereRaw("{$sqlExpr} IS NULL");
                }
                if (!empty($ymds)) {
                    $placeholders = implode(',', array_fill(0, count($ymds), '?'));
                    $sub->orWhereRaw("DATE({$sqlExpr}) IN ({$placeholders})", $ymds);
                }
            });
        }

        $op  = $rule['op'] ?? '';
        $val = trim((string) ($rule['val'] ?? ''));
        if ($op !== '' && $val !== '') {
            $ymd = self::parseDateToYmd($val);
            if ($ymd && in_array($op, ['equals', 'not_equals', 'gt', 'lt'], true)) {
                $sqlOp = match ($op) {
                    'equals'     => '=',
                    'not_equals' => '!=',
                    'gt'         => '>',
                    'lt'         => '<',
                };
                $query->whereRaw("DATE({$sqlExpr}) {$sqlOp} ?", [$ymd]);
            } elseif ($op === 'contains') {
                $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $val);
                $query->whereRaw("DATE_FORMAT({$sqlExpr}, '%d/%m/%Y') LIKE ?", ["%{$escaped}%"]);
            }
        }
    }

    /**
     * In-memory matcher for computed columns (values[] + op/val).
     */
    public static function matchesRule($rawToken, string $displayText, array $rule, bool $isNumeric = false): bool
    {
        $tokenStr = $rawToken === null || $rawToken === '' ? self::EMPTY_TOKEN : (string) $rawToken;

        $values = $rule['values'] ?? null;
        if (is_array($values) && count($values) > 0) {
            if (in_array(self::NONE_TOKEN, $values, true)) {
                return false;
            }
            if (!in_array($tokenStr, $values, true)) {
                return false;
            }
        }

        $op  = $rule['op'] ?? '';
        $val = trim((string) ($rule['val'] ?? ''));
        if ($op === '' || $val === '') {
            return true;
        }

        if ($isNumeric && in_array($op, ['gt', 'lt', 'equals'], true)) {
            $cellNum   = is_numeric($rawToken) ? (float) $rawToken : 0.0;
            $targetNum = self::parseVnNumberClean(preg_replace('/[^\d.,+\-]/', '', $val));
            return match ($op) {
                'gt'     => $cellNum > $targetNum,
                'lt'     => $cellNum < $targetNum,
                'equals' => abs($cellNum - $targetNum) < 0.001,
            };
        }

        $cLow = mb_strtolower($displayText);
        $tLow = mb_strtolower($val);
        return match ($op) {
            'equals'       => $cLow === $tLow,
            'not_equals'   => $cLow !== $tLow,
            'contains'     => mb_strpos($cLow, $tLow) !== false,
            'not_contains' => mb_strpos($cLow, $tLow) === false,
            'starts_with'  => str_starts_with($cLow, $tLow),
            'ends_with'    => str_ends_with($cLow, $tLow),
            default        => true,
        };
    }

    /**
     * Format distinct option list for JSON endpoint.
     */
    public static function buildJsonPayload(array $items, ?string $q = null, int $limit = 250, array $includeValues = []): array
    {
        $qLow = mb_strtolower(trim((string) $q));
        if ($qLow !== '') {
            $items = array_values(array_filter($items, function ($it) use ($qLow) {
                return mb_strpos(mb_strtolower((string) ($it['label'] ?? '')), $qLow) !== false
                    || mb_strpos(mb_strtolower((string) ($it['value'] ?? '')), $qLow) !== false;
            }));
        }

        $total = count($items);
        $hasMore = $total > $limit;
        $sliced = $hasMore ? array_slice($items, 0, $limit) : $items;

        if (!empty($includeValues) && $hasMore && $qLow === '') {
            $existingVals = array_flip(array_map(fn ($it) => (string) $it['value'], $sliced));
            foreach ($items as $it) {
                $v = (string) $it['value'];
                if (in_array($v, $includeValues, true) && !isset($existingVals[$v])) {
                    array_unshift($sliced, $it);
                    $existingVals[$v] = true;
                }
            }
        }

        return [
            'values'   => array_values($sliced),
            'total'    => $total,
            'has_more' => $hasMore,
        ];
    }

    /**
     * Flatten potentially nested request query params into [['name' => ..., 'value' => ...]].
     */
    public static function flattenQueryParams(array $data, string $prefix = ''): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            $name = $prefix === '' ? (string) $k : "{$prefix}[{$k}]";
            if (is_array($v)) {
                foreach (self::flattenQueryParams($v, $name) as $nested) {
                    $out[] = $nested;
                }
            } elseif ($v !== null && $v !== '') {
                $out[] = ['name' => $name, 'value' => (string) $v];
            }
        }
        return $out;
    }
}
