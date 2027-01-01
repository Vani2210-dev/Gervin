<?php

namespace App\Support;

use Carbon\Carbon;

class DateFilterHelper
{
    public const DATE_PRESETS = [
        'all'              => 'Tất cả',
        'today'            => 'Hôm nay',
        'yesterday'        => 'Hôm qua',
        '7_days'           => '7 ngày gần nhất',
        'this_week'        => 'Tuần này',
        'week_to_date'     => 'Đầu tuần đến hiện tại',
        'last_week'        => 'Tuần trước',
        'this_month'       => 'Tháng này',
        'month_to_date'    => 'Đầu tháng đến hiện tại',
        'last_month'       => 'Tháng trước',
        'this_quarter'     => 'Quý này',
        'quarter_to_date'  => 'Đầu quý đến hiện tại',
        'last_quarter'     => 'Quý trước',
        'this_year'        => 'Năm nay',
        'year_to_date'     => 'Đầu năm đến hiện tại',
        'first_half_year'  => '6 tháng đầu năm',
        'second_half_year' => '6 tháng cuối năm',
        'last_year'        => 'Năm trước',
        'custom'           => 'Tùy chọn',
    ];

    /**
     * Resolve [start_date, end_date] (YYYY-MM-DD or null) for a named period preset.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function resolvePresetDates(string $preset, ?Carbon $referenceDate = null): array
    {
        $now = ($referenceDate ? $referenceDate->copy() : Carbon::today())->startOfDay();

        return match ($preset) {
            'today' => [
                $now->toDateString(),
                $now->toDateString(),
            ],
            'yesterday' => [
                $now->copy()->subDay()->toDateString(),
                $now->copy()->subDay()->toDateString(),
            ],
            '7_days' => [
                $now->copy()->subDays(6)->toDateString(),
                $now->toDateString(),
            ],
            'this_week' => [
                $now->copy()->startOfWeek(Carbon::MONDAY)->toDateString(),
                $now->copy()->endOfWeek(Carbon::SUNDAY)->toDateString(),
            ],
            'week_to_date' => [
                $now->copy()->startOfWeek(Carbon::MONDAY)->toDateString(),
                $now->toDateString(),
            ],
            'last_week' => [
                $now->copy()->subWeek()->startOfWeek(Carbon::MONDAY)->toDateString(),
                $now->copy()->subWeek()->endOfWeek(Carbon::SUNDAY)->toDateString(),
            ],
            'this_month' => [
                $now->copy()->startOfMonth()->toDateString(),
                $now->copy()->endOfMonth()->toDateString(),
            ],
            'month_to_date' => [
                $now->copy()->startOfMonth()->toDateString(),
                $now->toDateString(),
            ],
            'last_month' => [
                $now->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(),
                $now->copy()->subMonthNoOverflow()->endOfMonth()->toDateString(),
            ],
            'this_quarter' => [
                $now->copy()->startOfQuarter()->toDateString(),
                $now->copy()->endOfQuarter()->toDateString(),
            ],
            'quarter_to_date' => [
                $now->copy()->startOfQuarter()->toDateString(),
                $now->toDateString(),
            ],
            'last_quarter' => [
                $now->copy()->subQuarter()->startOfQuarter()->toDateString(),
                $now->copy()->subQuarter()->endOfQuarter()->toDateString(),
            ],
            'this_year' => [
                $now->copy()->startOfYear()->toDateString(),
                $now->copy()->endOfYear()->toDateString(),
            ],
            'year_to_date' => [
                $now->copy()->startOfYear()->toDateString(),
                $now->toDateString(),
            ],
            'first_half_year' => [
                $now->copy()->month(1)->startOfMonth()->toDateString(),
                $now->copy()->month(6)->endOfMonth()->toDateString(),
            ],
            'second_half_year' => [
                $now->copy()->month(7)->startOfMonth()->toDateString(),
                $now->copy()->month(12)->endOfMonth()->toDateString(),
            ],
            'last_year' => [
                $now->copy()->subYear()->startOfYear()->toDateString(),
                $now->copy()->subYear()->endOfYear()->toDateString(),
            ],
            default => [null, null],
        };
    }
}
