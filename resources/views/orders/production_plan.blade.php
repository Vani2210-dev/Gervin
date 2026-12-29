@extends('layout.layout')

@php
    $title = 'Kế hoạch sản xuất đơn';
    $subTitle = 'Sản xuất & Vận hành';
    $canEditPriority = auth()->user()?->can('view sequence')
        || auth()->user()?->can('edit order')
        || auth()->user()?->hasRole('Admin');

    $typeLabels = [
        'acrylic'     => ['label' => 'Acrylic', 'class' => 'bg-blue-50 text-blue-700 border-blue-200'],
        'glass'       => ['label' => 'Cánh kính', 'class' => 'bg-cyan-50 text-cyan-700 border-cyan-200'],
        'min_late'    => ['label' => 'Min-late', 'class' => 'bg-emerald-50 text-emerald-700 border-emerald-200'],
        'min_late_bm' => ['label' => 'Min-late BM', 'class' => 'bg-teal-50 text-teal-700 border-teal-200'],
        'Flywood'     => ['label' => 'Flywood', 'class' => 'bg-amber-50 text-amber-700 border-amber-200'],
        'lic'         => ['label' => 'Gia công Lic', 'class' => 'bg-purple-50 text-purple-700 border-purple-200'],
    ];

    $statusLabels = [
        'pending'       => ['label' => 'Chờ xử lý', 'class' => 'bg-warning-100 text-warning-700'],
        'transferred'   => ['label' => 'Chuyển sản xuất', 'class' => 'bg-info-100 text-info-700'],
        'in_production' => ['label' => 'Đang sản xuất', 'class' => 'bg-indigo-100 text-indigo-700'],
        'completed'     => ['label' => 'Hoàn thành', 'class' => 'bg-success-100 text-success-700'],
    ];
@endphp

@section('content')
<style>
    .plan-row-prioritized {
        background-color: #fffbeb !important;
    }
    .plan-row-prioritized td:first-child {
        box-shadow: inset 4px 0 0 #f59e0b;
    }
    .plan-row-completed {
        background-color: #f8fafc !important;
        opacity: 0.72;
    }
    .plan-row-completed:hover {
        opacity: 0.92;
    }
    .dark .plan-row-prioritized {
        background-color: rgba(245, 158, 11, 0.08) !important;
    }
    .dark .plan-row-completed {
        background-color: rgba(15, 23, 42, 0.5) !important;
    }
</style>

<div class="-mt-4 mb-5">
    <p class="text-sm text-neutral-500 dark:text-neutral-400">
        Bảng kế hoạch thứ tự sản xuất đơn hàng: đơn đang ưu tiên &amp; gần hạn nằm trên, đơn hoàn thành tự động rơi xuống dưới cùng.
    </p>
</div>

{{-- KPI TỔNG QUAN --}}
<div class="mb-5" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px;">
    <div class="card border border-neutral-200 rounded-xl px-4 py-3 bg-white shadow-none flex items-center justify-between">
        <div>
            <span class="text-xs text-neutral-500 font-medium block">Đơn cần sản xuất</span>
            <div class="text-xl font-bold text-neutral-900 mt-0.5">{{ number_format($stats['active_orders']) }} <span class="text-xs font-normal text-neutral-400">đơn</span></div>
        </div>
        <div class="w-9 h-9 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
            <iconify-icon icon="lucide:clipboard-list" class="text-lg"></iconify-icon>
        </div>
    </div>

    <div class="card border border-neutral-200 rounded-xl px-4 py-3 bg-white shadow-none flex items-center justify-between">
        <div>
            <span class="text-xs text-neutral-500 font-medium block">Đang ưu tiên</span>
            <div class="text-xl font-bold text-amber-600 mt-0.5">{{ number_format($stats['prioritized_orders']) }} <span class="text-xs font-normal text-neutral-400">đơn</span></div>
        </div>
        <div class="w-9 h-9 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
            <iconify-icon icon="lucide:arrow-up-circle" class="text-lg"></iconify-icon>
        </div>
    </div>

    <div class="card border border-neutral-200 rounded-xl px-4 py-3 bg-white shadow-none flex items-center justify-between">
        <div>
            <span class="text-xs text-neutral-500 font-medium block">Tấm còn lại</span>
            <div class="text-xl font-bold text-rose-600 mt-0.5">{{ number_format($stats['remaining_plates']) }} <span class="text-xs font-normal text-neutral-400">tấm</span></div>
        </div>
        <div class="w-9 h-9 rounded-lg bg-rose-50 text-rose-600 flex items-center justify-center shrink-0">
            <iconify-icon icon="lucide:layers" class="text-lg"></iconify-icon>
        </div>
    </div>

    <div class="card border border-neutral-200 rounded-xl px-4 py-3 bg-white shadow-none flex items-center justify-between">
        <div>
            <span class="text-xs text-neutral-500 font-medium block">Đã hoàn thành (đẩy xuống dưới)</span>
            <div class="text-xl font-bold text-emerald-600 mt-0.5">{{ number_format($stats['completed_orders']) }} <span class="text-xs font-normal text-neutral-400">đơn</span></div>
        </div>
        <div class="w-9 h-9 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
            <iconify-icon icon="lucide:check-circle-2" class="text-lg"></iconify-icon>
        </div>
    </div>
</div>

{{-- BẢNG KẾ HOẠCH SẢN XUẤT --}}
<div class="card rounded-2xl border border-neutral-200 overflow-hidden bg-white shadow-none mb-6">
    <div class="card-header border-b border-neutral-200 bg-white p-4 flex items-center flex-wrap gap-3 justify-between">
        <div class="flex items-center flex-wrap gap-2">
            <form method="GET" action="{{ route('orders.production-plan') }}" class="flex items-center flex-wrap gap-2">
                <input type="hidden" name="completion_status" value="{{ $completionStatus }}">
                <div class="relative">
                    <iconify-icon icon="lucide:search" class="absolute left-3 top-1/2 -translate-y-1/2 text-neutral-400 text-sm"></iconify-icon>
                    <input type="text" name="search" class="form-control border-neutral-200 rounded-xl pl-8 pr-3 py-2 text-xs w-56 md:w-64"
                        placeholder="Tìm mã đơn, khách hàng..." value="{{ $search }}">
                </div>

                <select name="type" class="form-select border-neutral-200 rounded-xl py-2 px-3 text-xs w-auto" onchange="this.form.submit()">
                    <option value="">Tất cả loại đơn</option>
                    @foreach($typeLabels as $typeKey => $typeMeta)
                        <option value="{{ $typeKey }}" {{ $orderType === $typeKey ? 'selected' : '' }}>{{ $typeMeta['label'] }}</option>
                    @endforeach
                </select>

                <button type="submit" class="btn bg-primary-600 hover:bg-primary-700 text-white text-xs px-3 py-2 rounded-xl font-semibold">
                    Tìm kiếm
                </button>
            </form>

            <x-date-filter :action="route('orders.production-plan')" />

            <div class="flex items-center gap-1 bg-neutral-100 p-1 rounded-xl">
                <a href="{{ route('orders.production-plan', array_filter(['search' => $search, 'type' => $orderType])) }}"
                    class="px-3 py-1 rounded-lg text-xs font-semibold transition {{ $completionStatus === '' ? 'bg-white text-primary-600 shadow-sm' : 'text-neutral-600 hover:text-neutral-900' }}">
                    Tất cả
                </a>
                <a href="{{ route('orders.production-plan', array_filter(['search' => $search, 'type' => $orderType, 'completion_status' => 'uncompleted'])) }}"
                    class="px-3 py-1 rounded-lg text-xs font-semibold transition {{ $completionStatus === 'uncompleted' ? 'bg-white text-amber-700 shadow-sm' : 'text-neutral-600 hover:text-neutral-900' }}">
                    Cần làm
                </a>
                <a href="{{ route('orders.production-plan', array_filter(['search' => $search, 'type' => $orderType, 'completion_status' => 'completed'])) }}"
                    class="px-3 py-1 rounded-lg text-xs font-semibold transition {{ $completionStatus === 'completed' ? 'bg-white text-emerald-700 shadow-sm' : 'text-neutral-600 hover:text-neutral-900' }}">
                    Hoàn thành
                </a>
            </div>
        </div>

        <div class="flex items-center gap-2">
            @if($search !== '' || $orderType !== '' || $completionStatus !== '' || request()->filled('start_date') || request()->filled('end_date') || (request()->filled('date_preset') && request('date_preset') !== 'all'))
                <a href="{{ route('orders.production-plan') }}" class="btn bg-danger-50 hover:bg-danger-100 text-danger-600 text-xs px-3 py-2 rounded-xl flex items-center gap-1.5 font-semibold">
                    <iconify-icon icon="lucide:x" class="text-sm"></iconify-icon>
                    Xóa lọc
                </a>
            @endif
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success bg-success-50 text-success-700 border border-success-200 rounded-xl p-3 m-4 mb-0 text-sm">
            {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger bg-danger-50 text-danger-700 border border-danger-200 rounded-xl p-3 m-4 mb-0 text-sm">
            {{ session('error') }}
        </div>
    @endif

    <div class="table-responsive overflow-x-auto">
        <table class="table basic-border-table mb-0 w-full" id="productionPlanTable">
            <thead class="bg-neutral-50 text-neutral-600 text-xs uppercase font-bold">
                <tr>
                    <th class="px-4 py-3 text-center w-24">Thứ tự</th>
                    <th class="px-4 py-3">Mã đơn</th>
                    <th class="px-4 py-3">Khách hàng / Ghi chú</th>
                    <th class="px-4 py-3 text-center">Trạng thái</th>
                    <th class="px-4 py-3">Tiến độ tấm</th>
                    <th class="px-4 py-3">Ngày đơn / Hạn giao</th>
                    @if($canEditPriority)
                        <th class="px-4 py-3 text-end">Ưu tiên</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @php
                    $renderedCompletedDivider = false;
                    $hasActiveRows = $stats['active_orders'] > 0;
                @endphp

                @forelse($rows as $row)
                    @php
                        $order = $row['order'];
                        $isCompleted = $row['is_completed'];
                        $priority = $row['priority'];
                        $typeInfo = $typeLabels[$order->type] ?? ['label' => strtoupper((string) $order->type), 'class' => 'bg-neutral-100 text-neutral-700 border-neutral-200'];
                        $statusInfo = $statusLabels[$order->status] ?? ['label' => $order->status, 'class' => 'bg-neutral-100 text-neutral-700'];

                        $isOverdue = ! $isCompleted && $order->deadline && $order->deadline->isPast();
                        $isUrgent = ! $isCompleted && $order->deadline && ! $isOverdue && $order->deadline->diffInHours(now()) <= 24;
                    @endphp

                    @if($isCompleted && $hasActiveRows && ! $renderedCompletedDivider)
                        @php $renderedCompletedDivider = true; @endphp
                        <tr class="bg-emerald-50/70 border-y border-emerald-200">
                            <td colspan="{{ $canEditPriority ? 7 : 6 }}" class="px-4 py-2 text-xs font-bold text-emerald-700 uppercase tracking-wide">
                                Đơn đã hoàn thành (tự động rơi xuống cuối bảng)
                            </td>
                        </tr>
                    @endif

                    <tr class="transition-colors {{ $isCompleted ? 'plan-row-completed' : ($priority > 0 ? 'plan-row-prioritized' : 'hover:bg-neutral-50') }}">
                        <td class="px-4 py-3 text-center">
                            @if($isCompleted)
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-700">
                                    Đã xong
                                </span>
                            @else
                                <div class="inline-flex flex-col items-center gap-1">
                                    <span class="inline-flex items-center justify-center min-w-[36px] px-2 py-0.5 rounded-lg font-mono text-xs font-bold {{ $priority > 0 ? 'bg-amber-500 text-white' : 'bg-neutral-100 text-neutral-800' }}">
                                        #{{ $row['plan_position'] }}
                                    </span>
                                    @if($priority > 0)
                                        <span class="text-[10px] font-bold uppercase tracking-wider text-amber-700">Ưu tiên</span>
                                    @endif
                                </div>
                            @endif
                        </td>

                        <td class="px-4 py-3">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <a href="{{ route('orders.show', $order->id) }}" class="font-mono font-bold text-sm text-primary-600 hover:underline">
                                    {{ $order->order_code ?: ('#' . $order->id) }}
                                </a>
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold border {{ $typeInfo['class'] }}">
                                    {{ $typeInfo['label'] }}
                                </span>
                            </div>
                        </td>

                        <td class="px-4 py-3">
                            <div class="font-semibold text-neutral-900 text-sm">{{ $order->customer_name ?: '—' }}</div>
                            @if(filled($order->notes))
                                <div class="text-xs text-neutral-500 mt-0.5 line-clamp-1" title="{{ $order->notes }}">{{ $order->notes }}</div>
                            @endif
                        </td>

                        <td class="px-4 py-3 text-center">
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold {{ $statusInfo['class'] }}">
                                {{ $statusInfo['label'] }}
                            </span>
                        </td>

                        <td class="px-4 py-3">
                            <div class="min-w-[140px]">
                                <div class="flex items-center justify-between text-xs mb-1">
                                    <span class="font-semibold text-neutral-800">
                                        {{ $row['completed_plates'] }}/{{ $row['total_plates'] }} tấm
                                    </span>
                                    <span class="font-bold {{ $isCompleted ? 'text-emerald-600' : 'text-neutral-600' }}">
                                        {{ $row['progress_percent'] }}%
                                    </span>
                                </div>
                                <div class="w-full h-2 bg-neutral-200 rounded-full overflow-hidden">
                                    <div class="h-full rounded-full transition-all {{ $isCompleted ? 'bg-emerald-500' : ($row['progress_percent'] > 0 ? 'bg-indigo-600' : 'bg-neutral-300') }}"
                                        style="width: {{ $row['progress_percent'] }}%;"></div>
                                </div>
                                @if(! $isCompleted && $row['in_production_plates'] > 0)
                                    <div class="text-[11px] text-blue-600 mt-1 font-medium">
                                        Đang chạy: {{ $row['in_production_plates'] }} tấm
                                    </div>
                                @endif
                            </div>
                        </td>

                        <td class="px-4 py-3 text-xs">
                            <div class="text-neutral-500">
                                Ngày đơn: <span class="font-medium text-neutral-700">{{ ($order->order_date ?? $order->created_at)?->format('d/m/Y') ?? '—' }}</span>
                            </div>
                            <div class="mt-0.5">
                                Hạn giao:
                                @if($order->deadline)
                                    <span class="font-semibold {{ $isOverdue ? 'text-rose-600' : ($isUrgent ? 'text-amber-600' : 'text-neutral-800') }}">
                                        {{ $order->deadline->format('H:i d/m/Y') }}
                                    </span>
                                    @if($isOverdue)
                                        <span class="ml-1 px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 text-[10px] font-bold">Quá hạn</span>
                                    @elseif($isUrgent)
                                        <span class="ml-1 px-1.5 py-0.5 rounded bg-amber-100 text-amber-700 text-[10px] font-bold">Gấp</span>
                                    @endif
                                @else
                                    <span class="text-neutral-400">Chưa hẹn</span>
                                @endif
                            </div>
                        </td>

                        @if($canEditPriority)
                            <td class="px-4 py-3 text-end">
                                @if($isCompleted)
                                    <span class="text-xs text-neutral-400 italic">Đã hoàn thành</span>
                                @else
                                    <div class="inline-flex items-center justify-end gap-1.5 flex-wrap">
                                        @if(($row['plan_position'] ?? 999) > 1)
                                            <button type="button"
                                                onclick="prioritizeTop({{ $order->id }}, this)"
                                                class="btn btn-xs bg-amber-500 hover:bg-amber-600 text-white px-2.5 py-1.5 rounded-lg font-semibold inline-flex items-center gap-1 whitespace-nowrap shadow-sm"
                                                title="Đưa đơn này lên vị trí #1 trên đầu bảng">
                                                <iconify-icon icon="lucide:arrow-up-to-line" class="text-sm"></iconify-icon>
                                                <span>Lên đầu</span>
                                            </button>
                                        @else
                                            <span class="px-2.5 py-1 rounded-lg bg-amber-100 text-amber-800 text-xs font-bold whitespace-nowrap">
                                                Đang đầu bảng
                                            </span>
                                        @endif

                                        <button type="button"
                                            onclick="openEditPriorityModal({{ $order->id }}, '{{ addslashes($order->order_code ?: '#' . $order->id) }}', {{ (int) ($row['plan_position'] ?? 1) }}, {{ $priority > 0 ? 'true' : 'false' }})"
                                            class="btn btn-xs bg-white hover:bg-neutral-100 text-neutral-700 border border-neutral-200 px-2.5 py-1.5 rounded-lg font-semibold inline-flex items-center gap-1 whitespace-nowrap shadow-sm"
                                            title="Sửa thứ tự ưu tiên">
                                            <iconify-icon icon="lucide:sliders-horizontal" class="text-sm"></iconify-icon>
                                            <span>Sửa ưu tiên</span>
                                        </button>
                                    </div>
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $canEditPriority ? 7 : 6 }}" class="px-6 py-12 text-center text-neutral-400">
                            Không có đơn hàng nào phù hợp điều kiện lọc.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if(method_exists($rows, 'hasPages') && $rows->hasPages())
        <div class="p-4 border-t border-neutral-200 bg-white">
            {{ $rows->links() }}
        </div>
    @endif
</div>

{{-- MODAL SỬA ƯU TIÊN --}}
@if($canEditPriority)
<div id="editPriorityModal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm hidden flex items-center justify-center p-4">
    <div class="bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-2xl w-full max-w-md overflow-hidden shadow-2xl">
        <div class="px-5 py-4 border-b border-neutral-200 flex items-center justify-between">
            <h5 class="text-base font-bold text-neutral-900 mb-0 flex items-center gap-2">
                <iconify-icon icon="lucide:sliders-horizontal" class="text-amber-500 text-lg"></iconify-icon>
                <span>Sửa ưu tiên đơn <span id="priorityModalOrderCode" class="text-primary-600 font-mono"></span></span>
            </h5>
            <button type="button" onclick="closeEditPriorityModal()" class="text-neutral-400 hover:text-neutral-700 text-xl leading-none">
                <iconify-icon icon="lucide:x"></iconify-icon>
            </button>
        </div>

        <div class="p-5 flex flex-col gap-4">
            <div>
                <label for="priorityPositionInput" class="block text-xs font-bold text-neutral-700 uppercase tracking-wider mb-1.5">
                    Đặt vào vị trí thứ (1 = trên đầu bảng)
                </label>
                <div class="flex items-center gap-2">
                    <input type="number" id="priorityPositionInput" min="1" max="{{ max(1, $totalActiveCount) }}"
                        class="form-control rounded-xl border-neutral-300 text-sm font-bold w-28 text-center" value="1">
                    <span class="text-xs text-neutral-500">/ {{ max(1, $totalActiveCount) }} đơn chưa hoàn thành</span>
                </div>
            </div>

            <div class="flex flex-wrap gap-2 pt-2 border-t border-neutral-100">
                <button type="button" onclick="submitPriorityAction('top')"
                    class="btn flex-1 bg-amber-500 hover:bg-amber-600 text-white px-4 py-2.5 rounded-xl text-xs font-bold inline-flex items-center justify-center gap-1.5 whitespace-nowrap">
                    <iconify-icon icon="lucide:arrow-up-to-line" class="text-sm"></iconify-icon>
                    <span>Đưa lên đầu (#1)</span>
                </button>
                <button type="button" onclick="submitPriorityAction('position')"
                    class="btn flex-1 bg-primary-600 hover:bg-primary-700 text-white px-4 py-2.5 rounded-xl text-xs font-bold inline-flex items-center justify-center gap-1.5 whitespace-nowrap">
                    <iconify-icon icon="lucide:check" class="text-sm"></iconify-icon>
                    <span>Lưu vị trí</span>
                </button>
            </div>

            <button type="button" id="btnClearPriority" onclick="submitPriorityAction('clear')"
                class="btn w-full bg-neutral-100 hover:bg-neutral-200 text-neutral-700 px-4 py-2 rounded-xl text-xs font-semibold hidden">
                Bỏ ưu tiên (sắp xếp lại theo hạn giao)
            </button>
        </div>
    </div>
</div>
@endif

@push('scripts')
<script>
    let selectedPriorityOrderId = null;
    const priorityUrlTemplate = @json(route('orders.production-plan.prioritize', ['order' => '__ORDER_ID__']));
    const csrfToken = @json(csrf_token());

    async function sendPrioritizeRequest(orderId, payload, triggerBtn) {
        const originalHtml = triggerBtn ? triggerBtn.innerHTML : null;
        if (triggerBtn) {
            triggerBtn.disabled = true;
            triggerBtn.classList.add('opacity-60', 'cursor-not-allowed');
        }

        try {
            const url = priorityUrlTemplate.replace('__ORDER_ID__', String(orderId));
            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify(payload)
            });

            const data = await res.json();
            if (!res.ok) {
                alert(data.message || 'Không thể cập nhật ưu tiên.');
                return;
            }

            window.location.reload();
        } catch (err) {
            alert('Lỗi kết nối máy chủ.');
        } finally {
            if (triggerBtn) {
                triggerBtn.disabled = false;
                triggerBtn.classList.remove('opacity-60', 'cursor-not-allowed');
                if (originalHtml !== null) {
                    triggerBtn.innerHTML = originalHtml;
                }
            }
        }
    }

    function prioritizeTop(orderId, btn) {
        sendPrioritizeRequest(orderId, { action: 'top' }, btn);
    }

    function openEditPriorityModal(orderId, orderCode, currentPosition, hasPriority) {
        selectedPriorityOrderId = orderId;
        document.getElementById('priorityModalOrderCode').innerText = orderCode;
        document.getElementById('priorityPositionInput').value = currentPosition || 1;

        const clearBtn = document.getElementById('btnClearPriority');
        if (clearBtn) {
            if (hasPriority) {
                clearBtn.classList.remove('hidden');
            } else {
                clearBtn.classList.add('hidden');
            }
        }

        document.getElementById('editPriorityModal').classList.remove('hidden');
    }

    function closeEditPriorityModal() {
        document.getElementById('editPriorityModal').classList.add('hidden');
        selectedPriorityOrderId = null;
    }

    function submitPriorityAction(action) {
        if (!selectedPriorityOrderId) return;

        const payload = { action };
        if (action === 'position') {
            const pos = parseInt(document.getElementById('priorityPositionInput').value, 10);
            if (!pos || pos < 1) {
                alert('Vui lòng nhập vị trí hợp lệ (>= 1).');
                return;
            }
            payload.position = pos;
        }

        sendPrioritizeRequest(selectedPriorityOrderId, payload, null);
    }
</script>
@endpush
@endsection
