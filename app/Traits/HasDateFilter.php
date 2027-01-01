<?php

namespace App\Traits;

use App\Support\DateFilterHelper;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

trait HasDateFilter
{
    /**
     * Resolve [start_date, end_date] (YYYY-MM-DD or null) for a named period preset.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function resolvePresetDates(string $preset, ?Carbon $referenceDate = null): array
    {
        return DateFilterHelper::resolvePresetDates($preset, $referenceDate);
    }

    /**
     * Parse date filter from request.
     */
    public function getDateFilterParams(?Request $request = null): array
    {
        $request = $request ?? request();

        $preset = $request->input('date_preset');
        $startDate = $request->input('start_date')
            ?? $request->input('from_date')
            ?? $request->input('filter_start_date');
        $endDate = $request->input('end_date')
            ?? $request->input('to_date')
            ?? $request->input('filter_end_date');

        $startDate = $startDate !== null ? trim((string) $startDate) : null;
        $endDate = $endDate !== null ? trim((string) $endDate) : null;
        if ($startDate === '') $startDate = null;
        if ($endDate === '') $endDate = null;

        // Check legacy date_mode & date_val when no modern preset or range is given
        $dateMode = $request->input('date_mode');
        $dateVal = $request->input('date_val');

        if (!$preset && $dateMode && !$startDate && !$endDate) {
            if ($dateMode === 'day' && $dateVal) {
                try {
                    $d = Carbon::parse($dateVal)->toDateString();
                    $startDate = $d;
                    $endDate = $d;
                    $preset = ($d === Carbon::today()->toDateString())
                        ? 'today'
                        : (($d === Carbon::yesterday()->toDateString()) ? 'yesterday' : 'custom');
                } catch (\Throwable $e) {}
            } elseif ($dateMode === 'month' && $dateVal) {
                try {
                    $c = Carbon::parse($dateVal . '-01');
                    $startDate = $c->copy()->startOfMonth()->toDateString();
                    $endDate = $c->copy()->endOfMonth()->toDateString();
                    $preset = ($dateVal === Carbon::now()->format('Y-m'))
                        ? 'this_month'
                        : (($dateVal === Carbon::now()->subMonthNoOverflow()->format('Y-m')) ? 'last_month' : 'custom');
                } catch (\Throwable $e) {}
            } elseif ($dateMode === 'year' && $dateVal && preg_match('/^\d{4}$/', (string) $dateVal)) {
                $startDate = $dateVal . '-01-01';
                $endDate = $dateVal . '-12-31';
                $preset = ($dateVal === Carbon::now()->format('Y'))
                    ? 'this_year'
                    : (($dateVal === Carbon::now()->subYear()->format('Y')) ? 'last_year' : 'custom');
            } elseif ($dateMode === 'all') {
                $preset = 'all';
                $startDate = null;
                $endDate = null;
            }
        }

        // Normalize start/end date if provided
        if ($startDate) {
            try {
                $startDate = Carbon::parse($startDate)->toDateString();
            } catch (\Throwable $e) {
                $startDate = null;
            }
        }
        if ($endDate) {
            try {
                $endDate = Carbon::parse($endDate)->toDateString();
            } catch (\Throwable $e) {
                $endDate = null;
            }
        }

        // Handle presets
        if ($preset && array_key_exists($preset, DateFilterHelper::DATE_PRESETS)) {
            if ($preset === 'all') {
                $startDate = null;
                $endDate = null;
            } elseif ($preset !== 'custom') {
                [$startDate, $endDate] = DateFilterHelper::resolvePresetDates($preset);
            }
        } elseif ($startDate || $endDate) {
            $preset = 'custom';
        } else {
            $preset = 'all';
            $startDate = null;
            $endDate = null;
        }

        if ($startDate && $endDate && $startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        // Generate human-friendly label
        $label = 'Toàn thời gian';
        if ($startDate && $endDate) {
            if ($startDate === $endDate) {
                $label = 'Ngày ' . Carbon::parse($startDate)->format('d/m/Y');
            } else {
                $label = Carbon::parse($startDate)->format('d/m/Y') . ' - ' . Carbon::parse($endDate)->format('d/m/Y');
            }
        } elseif ($startDate) {
            $label = 'Từ ' . Carbon::parse($startDate)->format('d/m/Y');
        } elseif ($endDate) {
            $label = 'Đến ' . Carbon::parse($endDate)->format('d/m/Y');
        }

        return [
            'preset' => $preset,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'label' => $label,
            'is_filtered' => ($preset !== 'all' && ($startDate || $endDate)),
        ];
    }

    /**
     * Apply date filter query conditions to Eloquent builder.
     */
    public function applyDateFilter(Builder $query, ?Request $request = null, string $column = 'created_at', ?array &$dateFilterData = null): Builder
    {
        $params = $this->getDateFilterParams($request);
        $dateFilterData = $params;

        if ($params['start_date'] && $params['end_date']) {
            if ($params['start_date'] === $params['end_date']) {
                $query->whereDate($column, $params['start_date']);
            } else {
                $query->whereDate($column, '>=', $params['start_date'])
                      ->whereDate($column, '<=', $params['end_date']);
            }
        } elseif ($params['start_date']) {
            $query->whereDate($column, '>=', $params['start_date']);
        } elseif ($params['end_date']) {
            $query->whereDate($column, '<=', $params['end_date']);
        }

        return $query;
    }
}
