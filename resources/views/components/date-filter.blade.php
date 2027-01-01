@props([
    'startDate' => null,
    'endDate' => null,
    'preset' => null,
    'action' => null,
    'formId' => null,
    'standalone' => true,
    'class' => '',
    'compact' => false,
    'defaultPreset' => 'all',
    'showAll' => true,
    'presetName' => 'date_preset',
    'startName' => 'start_date',
    'endName' => 'end_date',
    'prefix' => null,
    'autoSubmitOnPreset' => null,
    'resetUrl' => null,
])

@php
    $uid = $prefix ?: ('df_' . substr(md5(uniqid((string) rand(), true)), 0, 8));
    $actualFormId = $formId ?? ($uid . '_form');
    $actionUrl = $action ?? url()->current();
    $shouldAutoSubmitPreset = $autoSubmitOnPreset !== null ? (bool) $autoSubmitOnPreset : (bool) $standalone;

    $allPresets = \App\Support\DateFilterHelper::DATE_PRESETS;
    if (!$showAll) {
        unset($allPresets['all']);
    }

    // Auto-detect from request if not explicitly provided
    $reqPreset = request($presetName);
    $reqStartDate = request($startName) ?? request('start_date') ?? request('from_date') ?? request('filter_start_date');
    $reqEndDate = request($endName) ?? request('end_date') ?? request('to_date') ?? request('filter_end_date');

    $dateMode = request('date_mode');
    $dateVal = request('date_val');
    if (!$reqPreset && $dateMode && !$reqStartDate && !$reqEndDate) {
        if ($dateMode === 'day' && $dateVal) {
            try {
                $d = \Carbon\Carbon::parse($dateVal)->toDateString();
                $reqStartDate = $d;
                $reqEndDate = $d;
                $reqPreset = ($d === now()->toDateString()) ? 'today' : (($d === now()->subDay()->toDateString()) ? 'yesterday' : 'custom');
            } catch (\Throwable $e) {}
        } elseif ($dateMode === 'month' && $dateVal) {
            try {
                $c = \Carbon\Carbon::parse($dateVal . '-01');
                $reqStartDate = $c->copy()->startOfMonth()->toDateString();
                $reqEndDate = $c->copy()->endOfMonth()->toDateString();
                $reqPreset = ($dateVal === now()->format('Y-m'))
                    ? 'this_month'
                    : (($dateVal === now()->subMonthNoOverflow()->format('Y-m')) ? 'last_month' : 'custom');
            } catch (\Throwable $e) {}
        } elseif ($dateMode === 'year' && $dateVal && preg_match('/^\d{4}$/', (string) $dateVal)) {
            $reqStartDate = $dateVal . '-01-01';
            $reqEndDate = $dateVal . '-12-31';
            $reqPreset = ($dateVal === now()->format('Y'))
                ? 'this_year'
                : (($dateVal === now()->subYear()->format('Y')) ? 'last_year' : 'custom');
        } elseif ($dateMode === 'all') {
            $reqPreset = 'all';
            $reqStartDate = '';
            $reqEndDate = '';
        }
    }

    $currentPreset = $preset ?: ($reqPreset ?: (($reqStartDate || $reqEndDate) ? 'custom' : $defaultPreset));
    if (!array_key_exists($currentPreset, $allPresets)) {
        $currentPreset = ($reqStartDate || $reqEndDate) ? 'custom' : ($showAll ? 'all' : $defaultPreset);
    }

    $currentStart = $startDate !== null ? (string) $startDate : (string) ($reqStartDate ?? '');
    $currentEnd = $endDate !== null ? (string) $endDate : (string) ($reqEndDate ?? '');

    if ($currentPreset !== 'all' && $currentPreset !== 'custom' && $currentStart === '' && $currentEnd === '') {
        [$resolvedS, $resolvedE] = \App\Support\DateFilterHelper::resolvePresetDates($currentPreset);
        $currentStart = (string) ($resolvedS ?? '');
        $currentEnd = (string) ($resolvedE ?? '');
    }

    $isFiltered = ($currentPreset !== 'all' && ($currentStart !== '' || $currentEnd !== ''));
@endphp

@if($standalone)
<form method="GET" action="{{ $actionUrl }}" id="{{ $actualFormId }}" class="inline-block max-w-full {{ $class }}">
    @foreach(\App\Support\ExcelFilterHelper::flattenQueryParams(request()->except([$presetName, $startName, $endName, 'date_preset', 'start_date', 'end_date', 'from_date', 'to_date', 'filter_start_date', 'filter_end_date', 'date_mode', 'date_val', 'year', 'month', 'date', 'view_mode', 'page'])) as $qp)
        <input type="hidden" name="{{ $qp['name'] }}" value="{{ $qp['value'] }}">
    @endforeach
@endif

    <div class="inline-flex flex-wrap items-center gap-2 bg-white dark:bg-neutral-800 border border-neutral-200 dark:border-neutral-700 rounded-xl px-2.5 py-1.5 shadow-2xs text-xs max-w-full">
        {{-- Kỳ --}}
        <div class="inline-flex items-center gap-1.5">
            <label for="{{ $uid }}_preset" class="text-xs font-semibold text-neutral-600 dark:text-neutral-300 mb-0 whitespace-nowrap">Kỳ</label>
            <select name="{{ $presetName }}" id="{{ $uid }}_preset"
                onchange="{{ $uid }}_onPresetChange(this.value)"
                class="form-select form-select-xs py-1 pl-2.5 pr-7 text-xs font-semibold border border-neutral-200 dark:border-neutral-700 rounded-lg bg-neutral-50 dark:bg-neutral-900 text-neutral-800 dark:text-neutral-100 focus:bg-white cursor-pointer w-auto min-w-[140px]">
                @foreach($allPresets as $pKey => $pLabel)
                    <option value="{{ $pKey }}" {{ $currentPreset === $pKey ? 'selected' : '' }}>{{ $pLabel }}</option>
                @endforeach
            </select>
        </div>

        <div class="h-4 w-px bg-neutral-200 dark:bg-neutral-700 hidden sm:block"></div>

        {{-- Từ -> Đến --}}
        <div class="inline-flex flex-wrap items-center gap-1.5">
            <label for="{{ $uid }}_start" class="text-xs font-semibold text-neutral-600 dark:text-neutral-300 mb-0 whitespace-nowrap">Từ</label>
            <input type="date" name="{{ $startName }}" id="{{ $uid }}_start" value="{{ $currentStart }}"
                onchange="{{ $uid }}_onCustomDateChange()"
                class="form-control form-control-xs py-1 px-2 text-xs font-medium border border-neutral-200 dark:border-neutral-700 rounded-lg bg-neutral-50 dark:bg-neutral-900 text-neutral-800 dark:text-neutral-200 focus:bg-white cursor-pointer w-32"
                title="Từ ngày">

            <label for="{{ $uid }}_end" class="text-xs font-semibold text-neutral-600 dark:text-neutral-300 mb-0 whitespace-nowrap ml-0.5">Đến</label>
            <input type="date" name="{{ $endName }}" id="{{ $uid }}_end" value="{{ $currentEnd }}"
                onchange="{{ $uid }}_onCustomDateChange()"
                class="form-control form-control-xs py-1 px-2 text-xs font-medium border border-neutral-200 dark:border-neutral-700 rounded-lg bg-neutral-50 dark:bg-neutral-900 text-neutral-800 dark:text-neutral-200 focus:bg-white cursor-pointer w-32"
                title="Đến ngày">

            @if($standalone)
                <button type="submit"
                    class="btn btn-xs bg-primary-600 hover:bg-primary-700 text-white rounded-lg px-3 py-1.5 text-xs font-semibold inline-flex items-center gap-1 shadow-2xs transition whitespace-nowrap"
                    title="Lấy dữ liệu theo kỳ / khoảng ngày đã chọn">
                    <iconify-icon icon="lucide:filter" class="text-xs"></iconify-icon>
                    <span>Lấy dữ liệu</span>
                </button>

                @if($isFiltered && $showAll)
                    <button type="button" onclick="{{ $uid }}_resetToAll()"
                        class="btn btn-xs bg-neutral-100 hover:bg-neutral-200 text-neutral-600 dark:bg-neutral-700 dark:text-neutral-300 rounded-lg px-2 py-1.5 text-xs font-medium inline-flex items-center gap-1 transition whitespace-nowrap"
                        title="Xóa lọc ngày (về Tất cả)">
                        <iconify-icon icon="lucide:x" class="text-xs"></iconify-icon>
                        <span>Xóa</span>
                    </button>
                @endif
            @endif
        </div>
    </div>

@if($standalone)
</form>
@endif

<script>
(function () {
    const pad = n => String(n).padStart(2, '0');
    const fmt = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;

    function computePresetRange(preset) {
        const now = new Date();
        now.setHours(0, 0, 0, 0);
        const y = now.getFullYear();
        const m = now.getMonth();
        const dow = now.getDay();
        const diffMon = (dow === 0 ? -6 : 1 - dow);
        const qStartMonth = Math.floor(m / 3) * 3;

        switch (preset) {
            case 'today':
                return [fmt(now), fmt(now)];
            case 'yesterday': {
                const d = new Date(y, m, now.getDate() - 1);
                return [fmt(d), fmt(d)];
            }
            case '7_days': {
                const d = new Date(y, m, now.getDate() - 6);
                return [fmt(d), fmt(now)];
            }
            case 'this_week': {
                const mon = new Date(y, m, now.getDate() + diffMon);
                const sun = new Date(y, m, now.getDate() + diffMon + 6);
                return [fmt(mon), fmt(sun)];
            }
            case 'week_to_date': {
                const mon = new Date(y, m, now.getDate() + diffMon);
                return [fmt(mon), fmt(now)];
            }
            case 'last_week': {
                const mon = new Date(y, m, now.getDate() + diffMon - 7);
                const sun = new Date(y, m, now.getDate() + diffMon - 1);
                return [fmt(mon), fmt(sun)];
            }
            case 'this_month':
                return [fmt(new Date(y, m, 1)), fmt(new Date(y, m + 1, 0))];
            case 'month_to_date':
                return [fmt(new Date(y, m, 1)), fmt(now)];
            case 'last_month':
                return [fmt(new Date(y, m - 1, 1)), fmt(new Date(y, m, 0))];
            case 'this_quarter':
                return [fmt(new Date(y, qStartMonth, 1)), fmt(new Date(y, qStartMonth + 3, 0))];
            case 'quarter_to_date':
                return [fmt(new Date(y, qStartMonth, 1)), fmt(now)];
            case 'last_quarter':
                return [fmt(new Date(y, qStartMonth - 3, 1)), fmt(new Date(y, qStartMonth, 0))];
            case 'this_year':
                return [`${y}-01-01`, `${y}-12-31`];
            case 'year_to_date':
                return [`${y}-01-01`, fmt(now)];
            case 'first_half_year':
                return [`${y}-01-01`, `${y}-06-30`];
            case 'second_half_year':
                return [`${y}-07-01`, `${y}-12-31`];
            case 'last_year':
                return [`${y - 1}-01-01`, `${y - 1}-12-31`];
            case 'all':
            default:
                return ['', ''];
        }
    }

    window.{{ $uid }}_onPresetChange = function (preset) {
        const startInput = document.getElementById('{{ $uid }}_start');
        const endInput = document.getElementById('{{ $uid }}_end');
        const form = document.getElementById('{{ $actualFormId }}');

        if (preset !== 'custom') {
            const [s, e] = computePresetRange(preset);
            if (startInput) startInput.value = s;
            if (endInput) endInput.value = e;
            @if($shouldAutoSubmitPreset)
            if (form) form.submit();
            @endif
        } else if (startInput && !startInput.value) {
            startInput.focus();
        }
    };

    window.{{ $uid }}_onCustomDateChange = function () {
        const presetSelect = document.getElementById('{{ $uid }}_preset');
        if (presetSelect) {
            presetSelect.value = 'custom';
        }
    };

    window.{{ $uid }}_resetToAll = function () {
        const presetSelect = document.getElementById('{{ $uid }}_preset');
        const startInput = document.getElementById('{{ $uid }}_start');
        const endInput = document.getElementById('{{ $uid }}_end');
        const form = document.getElementById('{{ $actualFormId }}');
        if (presetSelect) presetSelect.value = 'all';
        if (startInput) startInput.value = '';
        if (endInput) endInput.value = '';
        if (form) form.submit();
    };
})();
</script>
