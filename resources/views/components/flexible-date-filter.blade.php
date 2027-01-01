@props([
    'dateMode' => 'all',
    'dateVal' => '',
    'preset' => null,
    'startDate' => null,
    'endDate' => null,
    'formId' => null,
    'standalone' => true,
    'action' => null,
    'showAll' => true,
    'showYear' => true,
    'showMonth' => true,
    'showDay' => true,
    'prefix' => null,
    'compact' => false,
    'class' => '',
])

@php
    $resolvedPreset = $preset;
    $resolvedStart = $startDate;
    $resolvedEnd = $endDate;

    if (!$resolvedPreset && !$resolvedStart && !$resolvedEnd) {
        if ($dateMode === 'day' && $dateVal) {
            try {
                $d = \Carbon\Carbon::parse($dateVal)->toDateString();
                $resolvedStart = $d;
                $resolvedEnd = $d;
                $resolvedPreset = ($d === now()->toDateString()) ? 'today' : (($d === now()->subDay()->toDateString()) ? 'yesterday' : 'custom');
            } catch (\Throwable $e) {}
        } elseif ($dateMode === 'month' && $dateVal) {
            try {
                $c = \Carbon\Carbon::parse($dateVal . '-01');
                $resolvedStart = $c->copy()->startOfMonth()->toDateString();
                $resolvedEnd = $c->copy()->endOfMonth()->toDateString();
                $resolvedPreset = ($dateVal === now()->format('Y-m'))
                    ? 'this_month'
                    : (($dateVal === now()->subMonthNoOverflow()->format('Y-m')) ? 'last_month' : 'custom');
            } catch (\Throwable $e) {}
        } elseif ($dateMode === 'year' && $dateVal && preg_match('/^\d{4}$/', (string) $dateVal)) {
            $resolvedStart = $dateVal . '-01-01';
            $resolvedEnd = $dateVal . '-12-31';
            $resolvedPreset = ($dateVal === now()->format('Y'))
                ? 'this_year'
                : (($dateVal === now()->subYear()->format('Y')) ? 'last_year' : 'custom');
        } elseif ($dateMode === 'all') {
            $resolvedPreset = 'all';
        } elseif ($dateMode && array_key_exists($dateMode, \App\Support\DateFilterHelper::DATE_PRESETS)) {
            $resolvedPreset = $dateMode;
        }
    }
@endphp

<x-date-filter
    :preset="$resolvedPreset"
    :startDate="$resolvedStart"
    :endDate="$resolvedEnd"
    :action="$action"
    :formId="$formId"
    :standalone="$standalone"
    :showAll="$showAll"
    :prefix="$prefix"
    :compact="$compact"
    :class="$class"
/>
