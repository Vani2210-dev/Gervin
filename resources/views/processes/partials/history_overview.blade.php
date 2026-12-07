@php
    $stats = $historyStats ?? ['total' => 0, 'today' => 0, 'completed' => 0, 'rollback' => 0];
    $showLength = $showLength ?? false;
    $emptyText = $emptyText ?? 'Chưa có dữ liệu lịch sử.';
@endphp

<style>
    #historyTable th,
    #historyTable td {
        text-align: left !important;
    }
    #historyTable th:last-child,
    #historyTable td:last-child {
        position: static !important;
    }
    #historyTable td:last-child::before {
        display: none !important;
    }
</style>

<div class="mt-6 card bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-700 rounded-xl shadow-sm overflow-hidden">
    <div class="card-header border-b border-neutral-200 dark:border-neutral-800 bg-white dark:bg-neutral-900/50 py-3.5 px-4 sm:px-6 flex flex-col gap-2.5">
        <div class="flex items-center justify-between flex-wrap gap-2.5">
            <div class="flex items-center flex-wrap gap-2">
                <h5 class="text-sm sm:text-base font-bold text-neutral-800 dark:text-neutral-100 mb-0">
                    {{ $historyTitle }}
                </h5>
                <div class="flex items-center flex-wrap gap-1.5 text-[11px] font-semibold">
                    <span class="px-2 py-0.5 rounded-full bg-neutral-100 dark:bg-neutral-800 text-neutral-700 dark:text-neutral-200">
                        Tổng: <strong id="historyStatTotal">{{ number_format($stats['total']) }}</strong>
                    </span>
                    <span class="px-2 py-0.5 rounded-full bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border border-sky-200/70">
                        Hôm nay: <strong id="historyStatToday">{{ number_format($stats['today']) }}</strong>
                    </span>
                    <span class="px-2 py-0.5 rounded-full bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200/70">
                        Xong: <strong id="historyStatCompleted">{{ number_format($stats['completed']) }}</strong>
                    </span>
                    @if(($stats['rollback'] ?? 0) > 0)
                        <span class="px-2 py-0.5 rounded-full bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200/70">
                            Quay lại/Lỗi: <strong id="historyStatRollback">{{ number_format($stats['rollback']) }}</strong>
                        </span>
                    @endif
                </div>
            </div>

            <div class="flex items-center flex-wrap gap-2">
                <form method="GET" action="{{ $route }}" class="relative w-48 sm:w-56">
                    <input type="hidden" name="per_page" value="{{ $perPage }}">
                    <span class="absolute top-1/2 -translate-y-1/2 text-neutral-400 flex items-center justify-center pointer-events-none" style="left: 10px;">
                        <iconify-icon icon="lucide:search" class="text-sm"></iconify-icon>
                    </span>
                    <input type="text" name="search" id="historySearch"
                        class="w-full pr-3 py-1.5 border border-neutral-300 dark:border-neutral-700 rounded-lg bg-neutral-50 dark:bg-neutral-800 text-neutral-800 dark:text-neutral-100 text-xs focus:outline-none focus:ring-2 focus:ring-primary-500"
                        style="padding-left: 30px;"
                        placeholder="Tìm mã, khách hàng, đơn..." value="{{ $search }}">
                </form>

                <x-date-filter :action="$route" />

                <form method="GET" action="{{ $route }}" id="perPageForm" class="inline-flex items-center gap-1.5">
                    <input type="hidden" name="search" value="{{ $search }}">
                    <select name="per_page" class="form-select form-select-sm w-auto border border-neutral-200 dark:border-neutral-700 rounded-lg py-1 px-2 text-xs bg-transparent dark:text-neutral-300"
                        onchange="this.form.submit()">
                        @foreach([15, 25, 50, 100] as $option)
                            <option value="{{ $option }}" {{ $perPage == $option ? 'selected' : '' }}>{{ $option }}</option>
                        @endforeach
                    </select>
                </form>
            </div>
        </div>
    </div>

    <div class="card-body p-3 sm:p-5">
        <div class="table-responsive overflow-x-auto">
            <table class="table w-full text-left border-collapse text-xs" id="historyTable">
                <thead>
                    <tr class="border-b border-neutral-200 dark:border-neutral-800 bg-neutral-50 dark:bg-neutral-900/50 whitespace-nowrap text-[11px] text-neutral-500 uppercase">
                        <th class="py-2.5 px-4 font-bold">Mã tấm / Đơn</th>
                        <th class="py-2.5 px-4 font-bold">Khách hàng</th>
                        <th class="py-2.5 px-4 font-bold">Sản phẩm</th>
                        <th class="py-2.5 px-4 font-bold">Trạng thái</th>
                        <th class="py-2.5 px-4 font-bold">Thao tác</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-100 dark:divide-neutral-800" id="historyTableBody">
                    @forelse($history as $item)
                        @php
                            $act = mb_strtolower($item->action ?? '');
                            $isError = str_starts_with($act, 'lỗi') || $act === 'ghi nhận lỗi';
                            $isRollback = str_contains($act, 'quay lại') || $act === 'rollback';
                            $formattedTime = $item->time ?? '';
                            if ($formattedTime) {
                                try {
                                    $formattedTime = \Carbon\Carbon::parse($formattedTime)->format('H:i d/m');
                                } catch (\Throwable $e) {}
                            }
                        @endphp
                        <tr class="hover:bg-neutral-50/60 dark:hover:bg-neutral-800/20 transition-colors" data-code="{{ $item->product_code }}">
                            <td class="py-2.5 px-4 font-mono">
                                <span class="inline-block bg-neutral-100 dark:bg-neutral-800 text-neutral-800 dark:text-neutral-100 border border-neutral-200 dark:border-neutral-700 px-2 py-0.5 rounded font-bold text-xs">
                                    {{ $item->product_code }}
                                </span>
                                @if(!empty($item->order_code))
                                    <div class="text-[11px] text-indigo-600 dark:text-indigo-400 font-semibold mt-0.5">{{ $item->order_code }}</div>
                                @endif
                            </td>

                            <td class="py-2.5 px-4">
                                <span class="font-semibold text-neutral-900 dark:text-neutral-100">{{ $item->customer_name ?? '—' }}</span>
                            </td>

                            <td class="py-2.5 px-4">
                                <div class="font-medium text-neutral-800 dark:text-neutral-200">{{ $item->product_name ?? '—' }}</div>
                                @if($showLength && !empty($item->edge_banding_length))
                                    <span class="inline-block mt-0.5 px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 font-mono font-semibold text-[10px]">
                                        {{ $item->edge_banding_length }} m
                                    </span>
                                @endif
                                @if(!empty($item->notes) && $item->notes !== '—')
                                    <div class="text-[11px] text-neutral-500 mt-0.5 line-clamp-1" title="{{ $item->notes }}">{{ $item->notes }}</div>
                                @endif
                            </td>

                            <td class="py-2.5 px-4">
                                @if($isError)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-danger-50 text-danger-700 border border-danger-200 whitespace-nowrap">
                                        {{ mb_strtoupper($item->action) }}
                                    </span>
                                @elseif($isRollback)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200 whitespace-nowrap">
                                        QUAY LẠI
                                    </span>
                                @elseif($act === 'làm lệnh ép')
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 whitespace-nowrap">
                                        LÀM LỆNH ÉP
                                    </span>
                                @elseif($act === 'ép dự trữ')
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 whitespace-nowrap">
                                        ÉP DỰ TRỮ
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 whitespace-nowrap">
                                        HOÀN THÀNH
                                    </span>
                                @endif
                            </td>

                            <td class="py-2.5 px-4">
                                <div class="font-medium text-neutral-800 dark:text-neutral-200 leading-tight">{{ $item->operator ?? 'Hệ thống' }}</div>
                                <div class="text-[11px] text-neutral-400 leading-tight mt-0.5">{{ $formattedTime ?: '—' }}</div>
                            </td>
                        </tr>
                    @empty
                        <tr id="noHistoryRow">
                            <td colspan="5" class="py-8 text-center text-neutral-400 dark:text-neutral-500">
                                {{ $emptyText }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if(method_exists($history, 'hasPages') && $history->hasPages())
            <div class="pt-4 mt-4 border-t border-neutral-100 dark:border-neutral-800">
                {{ $history->links() }}
            </div>
        @endif
    </div>
</div>

<script>
    window.prependProcessHistoryRow = function (data, options) {
        options = options || {};
        const tbody = document.getElementById('historyTableBody');
        if (!tbody || !data) return;

        const escapeHtml = (val) => String(val ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');

        if (!options.keepDuplicate && data.product_code) {
            tbody.querySelectorAll('tr[data-code]').forEach(row => {
                if (row.getAttribute('data-code') === String(data.product_code)) {
                    row.remove();
                }
            });
        }

        const noRow = document.getElementById('noHistoryRow') || tbody.querySelector('tr td[colspan]')?.closest('tr');
        if (noRow) noRow.remove();

        const actLower = String(data.action || '').toLowerCase();
        const isErr = options.isError || actLower.startsWith('lỗi') || actLower === 'ghi nhận lỗi';
        const isRollback = !isErr && (options.actionType === 'rollback' || actLower.includes('quay lại') || actLower === 'rollback');

        let badgeHtml = '';
        if (isErr) {
            badgeHtml = `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-danger-50 text-danger-700 border border-danger-200 whitespace-nowrap">${escapeHtml((data.action || 'LỖI').toUpperCase())}</span>`;
        } else if (isRollback) {
            badgeHtml = `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200 whitespace-nowrap">QUAY LẠI</span>`;
        } else if (actLower === 'làm lệnh ép') {
            badgeHtml = `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 whitespace-nowrap">LÀM LỆNH ÉP</span>`;
        } else {
            badgeHtml = `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 whitespace-nowrap">HOÀN THÀNH</span>`;
        }

        const orderHtml = data.order_code
            ? `<div class="text-[11px] text-indigo-600 dark:text-indigo-400 font-semibold mt-0.5">${escapeHtml(data.order_code)}</div>`
            : '';
        const lengthHtml = (options.showLength && data.edge_banding_length)
            ? `<span class="inline-block mt-0.5 px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 font-mono font-semibold text-[10px]">${escapeHtml(data.edge_banding_length)} m</span>`
            : '';
        const notesHtml = (data.notes && data.notes !== '—')
            ? `<div class="text-[11px] text-neutral-500 mt-0.5 line-clamp-1">${escapeHtml(data.notes)}</div>`
            : '';

        const tr = document.createElement('tr');
        tr.className = 'hover:bg-neutral-50/60 dark:hover:bg-neutral-800/20 transition-colors bg-emerald-50/30';
        tr.setAttribute('data-code', data.product_code || '');
        tr.innerHTML = `
            <td class="py-2.5 px-4 font-mono">
                <span class="inline-block bg-neutral-100 dark:bg-neutral-800 text-neutral-800 dark:text-neutral-100 border border-neutral-200 dark:border-neutral-700 px-2 py-0.5 rounded font-bold text-xs">${escapeHtml(data.product_code || '—')}</span>
                ${orderHtml}
            </td>
            <td class="py-2.5 px-4">
                <span class="font-semibold text-neutral-900 dark:text-neutral-100">${escapeHtml(data.customer_name || '—')}</span>
            </td>
            <td class="py-2.5 px-4">
                <div class="font-medium text-neutral-800 dark:text-neutral-200">${escapeHtml(data.product_name || '—')}</div>
                ${lengthHtml}
                ${notesHtml}
            </td>
            <td class="py-2.5 px-4">${badgeHtml}</td>
            <td class="py-2.5 px-4">
                <div class="font-medium text-neutral-800 dark:text-neutral-200 leading-tight">${escapeHtml(data.operator || 'Hệ thống')}</div>
                <div class="text-[11px] text-neutral-400 leading-tight mt-0.5">${escapeHtml(data.time || 'Vừa xong')}</div>
            </td>
        `;
        tbody.insertBefore(tr, tbody.firstChild);

        ['historyStatTotal', 'historyStatToday'].forEach(id => {
            const el = document.getElementById(id);
            if (el) {
                const n = parseInt(el.textContent.replace(/[^0-9]/g, ''), 10) || 0;
                el.textContent = (n + 1).toLocaleString('en-US');
            }
        });
        const statusEl = document.getElementById((isErr || isRollback) ? 'historyStatRollback' : 'historyStatCompleted');
        if (statusEl) {
            const n = parseInt(statusEl.textContent.replace(/[^0-9]/g, ''), 10) || 0;
            statusEl.textContent = (n + 1).toLocaleString('en-US');
        }
    };
</script>
