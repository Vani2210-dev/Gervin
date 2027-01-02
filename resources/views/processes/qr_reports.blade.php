@extends('layout.layout')

@php
    $title = 'Báo cáo mã QR rách / hỏng';
    $subTitle = 'Sản xuất';
@endphp

@section('content')
<div class="space-y-5">
    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-700 rounded-2xl p-4 sm:p-5 shadow-xs">
        <div class="flex items-center gap-3">
            <span class="w-11 h-11 rounded-xl bg-rose-50 text-rose-600 border border-rose-200 flex items-center justify-center shrink-0">
                <iconify-icon icon="lucide:qr-code" class="text-2xl"></iconify-icon>
            </span>
            <div>
                <h4 class="text-base sm:text-lg font-bold text-neutral-900 dark:text-neutral-100 mb-0.5">Báo cáo mã QR bị rách / mờ / hỏng</h4>
                <p class="text-xs text-neutral-500 mb-0">Theo dõi hình ảnh &amp; ghi chú từ ngoài xưởng gửi lên để kịp thời in lại tem hoặc kiểm tra đơn</p>
            </div>
        </div>
        <button type="button" onclick="openQrDamageReportModal()"
            class="btn bg-rose-600 hover:bg-rose-700 text-white px-4 py-2.5 rounded-xl text-xs sm:text-sm font-bold flex items-center justify-center gap-2 shadow-sm shrink-0">
            <iconify-icon icon="lucide:camera" class="text-base"></iconify-icon>
            <span>Báo cáo QR rách mới</span>
        </button>
    </div>

    {{-- Stats --}}
    <div class="grid grid-cols-3 gap-3">
        <a href="{{ route('processes.qr-reports.index', array_merge(request()->except(['status', 'page']), ['status' => 'pending'])) }}"
            class="bg-white dark:bg-neutral-900 border {{ $status === 'pending' ? 'border-rose-400 ring-1 ring-rose-300' : 'border-neutral-200 dark:border-neutral-700' }} rounded-2xl p-3.5 sm:p-4 shadow-2xs hover:border-rose-300 transition">
            <div class="text-[11px] sm:text-xs font-semibold text-neutral-500">Chờ xử lý / In lại</div>
            <div class="text-lg sm:text-2xl font-extrabold text-rose-600 mt-0.5">{{ number_format($pendingCount) }}</div>
        </a>
        <a href="{{ route('processes.qr-reports.index', array_merge(request()->except(['status', 'page']), ['status' => 'resolved'])) }}"
            class="bg-white dark:bg-neutral-900 border {{ $status === 'resolved' ? 'border-emerald-400 ring-1 ring-emerald-300' : 'border-neutral-200 dark:border-neutral-700' }} rounded-2xl p-3.5 sm:p-4 shadow-2xs hover:border-emerald-300 transition">
            <div class="text-[11px] sm:text-xs font-semibold text-neutral-500">Đã xử lý</div>
            <div class="text-lg sm:text-2xl font-extrabold text-emerald-600 mt-0.5">{{ number_format($resolvedCount) }}</div>
        </a>
        <a href="{{ route('processes.qr-reports.index', array_merge(request()->except(['status', 'page']), ['status' => 'all'])) }}"
            class="bg-white dark:bg-neutral-900 border {{ $status === 'all' ? 'border-primary-400 ring-1 ring-primary-300' : 'border-neutral-200 dark:border-neutral-700' }} rounded-2xl p-3.5 sm:p-4 shadow-2xs hover:border-primary-300 transition">
            <div class="text-[11px] sm:text-xs font-semibold text-neutral-500">Tổng báo cáo</div>
            <div class="text-lg sm:text-2xl font-extrabold text-neutral-800 dark:text-neutral-100 mt-0.5">{{ number_format($totalCount) }}</div>
        </a>
    </div>

    @if(session('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl text-xs sm:text-sm font-semibold flex items-center gap-2">
            <iconify-icon icon="lucide:check-circle" class="text-lg text-emerald-600"></iconify-icon>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    {{-- Filters --}}
    <div class="bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-700 rounded-2xl shadow-xs overflow-hidden">
        <div class="p-4 border-b border-neutral-200 dark:border-neutral-800 flex flex-col xl:flex-row xl:items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <form method="GET" action="{{ route('processes.qr-reports.index') }}" class="flex flex-wrap items-center gap-2">
                    @foreach(request()->except(['search', 'process_step', 'status', 'page']) as $k => $v)
                        @if(!is_array($v) && $v !== null && $v !== '')
                            <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                        @endif
                    @endforeach
                    <input type="hidden" name="status" value="{{ $status }}">

                    <div class="relative w-full sm:w-64">
                        <iconify-icon icon="lucide:search" class="absolute left-3 top-1/2 -translate-y-1/2 text-neutral-400 text-sm"></iconify-icon>
                        <input type="text" name="search" value="{{ $search }}"
                            class="form-control rounded-xl pl-8 pr-3 py-2 text-xs w-full border-neutral-200"
                            placeholder="Tìm mã đơn, mã tấm, người báo...">
                    </div>

                    <select name="process_step" onchange="this.form.submit()" class="form-select rounded-xl py-2 px-3 text-xs border-neutral-200 w-auto">
                        <option value="">Tất cả công đoạn</option>
                        @foreach(\App\Models\QrDamageReport::STEP_LABELS as $k => $lbl)
                            <option value="{{ $k }}" {{ $stepFilter === $k ? 'selected' : '' }}>{{ $lbl }}</option>
                        @endforeach
                    </select>

                    <button type="submit" class="btn bg-primary-600 hover:bg-primary-700 text-white text-xs px-3.5 py-2 rounded-xl font-semibold">
                        Lọc
                    </button>

                    @if($search !== '' || $stepFilter !== '' || $status !== 'all')
                        <a href="{{ route('processes.qr-reports.index') }}" class="btn bg-rose-50 hover:bg-rose-100 text-rose-600 text-xs px-3 py-2 rounded-xl font-semibold">
                            Xóa lọc
                        </a>
                    @endif
                </form>
            </div>

            <div class="overflow-x-auto">
                <x-date-filter :action="route('processes.qr-reports.index')" />
            </div>
        </div>

        {{-- List --}}
        <div class="p-4">
            @if($reports->count() > 0)
                <div class="space-y-3">
                    @foreach($reports as $report)
                        @php
                            $isPending = $report->status === 'pending';
                            $isHighlighted = $highlightId > 0 && $highlightId === (int) $report->id;
                            $photoUrls = $report->photo_urls;
                        @endphp
                        <div class="rounded-2xl border {{ $isHighlighted ? 'border-rose-500 ring-2 ring-rose-200 bg-rose-50/30' : ($isPending ? 'border-rose-200 bg-rose-50/15' : 'border-neutral-200 bg-white dark:bg-neutral-900') }} p-4 transition">
                            <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-4">
                                <div class="flex-1 min-w-0 space-y-2">
                                    <div class="flex items-center flex-wrap gap-2">
                                        @if($isPending)
                                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 text-rose-700 border border-rose-200">
                                                Chờ xử lý
                                            </span>
                                        @else
                                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-700 border border-emerald-200">
                                                Đã xử lý
                                            </span>
                                        @endif

                                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 text-amber-800 border border-amber-200">
                                            {{ $report->issue_type_label }}
                                        </span>

                                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-neutral-100 text-neutral-700 border border-neutral-200">
                                            {{ $report->step_label }}
                                        </span>

                                        @if($report->order_id)
                                            <a href="{{ route('orders.show', $report->order_id) }}"
                                                class="px-2.5 py-0.5 rounded-lg text-xs font-mono font-bold bg-primary-50 text-primary-700 border border-primary-200 hover:underline">
                                                Đơn: {{ $report->order_code ?: ('#' . $report->order_id) }}
                                            </a>
                                        @elseif($report->order_code)
                                            <span class="px-2.5 py-0.5 rounded-lg text-xs font-mono font-bold bg-neutral-100 text-neutral-800 border border-neutral-200">
                                                Đơn: {{ $report->order_code }}
                                            </span>
                                        @endif

                                        @if($report->product_code)
                                            <span class="px-2.5 py-0.5 rounded-lg text-xs font-mono font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                                Mã tấm: {{ $report->product_code }}
                                            </span>
                                        @endif
                                    </div>

                                    @if($report->order?->customer_name)
                                        <div class="text-xs text-neutral-600 font-semibold">
                                            Khách hàng: {{ $report->order->customer_name }}
                                        </div>
                                    @endif

                                    @if($report->note)
                                        <div class="text-sm text-neutral-800 dark:text-neutral-200 bg-white dark:bg-neutral-800/60 border border-neutral-200/80 dark:border-neutral-700 rounded-xl px-3 py-2 whitespace-pre-line">
                                            {{ $report->note }}
                                        </div>
                                    @endif

                                    @if(!empty($photoUrls))
                                        <div class="flex flex-wrap gap-2 pt-1">
                                            @foreach($photoUrls as $pIdx => $pUrl)
                                                <button type="button" data-url="{{ $pUrl }}" onclick="openQrReportLightbox(this.dataset.url)"
                                                    class="group relative w-20 h-20 sm:w-24 sm:h-24 rounded-xl overflow-hidden border border-neutral-200 shadow-2xs hover:border-primary-500 transition cursor-pointer">
                                                    <img src="{{ $pUrl }}" alt="Ảnh QR rách {{ $pIdx + 1 }}" class="w-full h-full object-cover group-hover:scale-105 transition-transform">
                                                    <span class="absolute bottom-1 right-1 px-1.5 py-0.5 rounded bg-black/60 text-white text-[10px] font-semibold">
                                                        Xem
                                                    </span>
                                                </button>
                                            @endforeach
                                        </div>
                                    @endif

                                    <div class="flex flex-wrap items-center gap-3 text-[11px] text-neutral-500 pt-1">
                                        <span><strong>Người báo:</strong> {{ $report->reporter_name ?: ($report->reporter?->name ?? '—') }}</span>
                                        <span>·</span>
                                        <span>{{ $report->created_at?->format('H:i d/m/Y') }}</span>
                                        @if(!$isPending && $report->resolved_at)
                                            <span>·</span>
                                            <span class="text-emerald-700 font-semibold">
                                                Xử lý bởi {{ $report->resolver?->name ?? 'Hệ thống' }} lúc {{ $report->resolved_at->format('H:i d/m/Y') }}
                                                @if($report->resolution_note) ({{ $report->resolution_note }}) @endif
                                            </span>
                                        @endif
                                    </div>
                                </div>

                                <div class="flex flex-wrap lg:flex-col items-stretch lg:items-end gap-2 shrink-0">
                                    @if($report->order_id)
                                        <a href="{{ route('qrcode.index', ['order_id' => $report->order_id]) }}"
                                            class="btn btn-sm px-3 py-1.5 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 text-xs font-semibold inline-flex items-center justify-center gap-1.5">
                                            <iconify-icon icon="lucide:printer" class="text-sm"></iconify-icon>
                                            <span>Trang tạo/in QR</span>
                                        </a>
                                    @endif

                                    @if($isPending)
                                        <form method="POST" action="{{ route('processes.qr-reports.resolve', $report) }}" class="m-0">
                                            @csrf
                                            <button type="submit"
                                                class="btn btn-sm w-full px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold inline-flex items-center justify-center gap-1.5 shadow-2xs">
                                                <iconify-icon icon="lucide:check" class="text-sm"></iconify-icon>
                                                <span>Đánh dấu đã xử lý</span>
                                            </button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('processes.qr-reports.reopen', $report) }}" class="m-0">
                                            @csrf
                                            <button type="submit"
                                                class="btn btn-sm w-full px-3 py-1.5 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-200 text-xs font-semibold inline-flex items-center justify-center gap-1.5">
                                                <iconify-icon icon="lucide:rotate-ccw" class="text-sm"></iconify-icon>
                                                <span>Mở lại</span>
                                            </button>
                                        </form>
                                    @endif

                                    @if(auth()->user()->hasRole('Admin') || ((int) $report->reported_by === (int) auth()->id() && $isPending))
                                        <form method="POST" action="{{ route('processes.qr-reports.destroy', $report) }}"
                                            onsubmit="return confirm('Xóa báo cáo mã QR rách này?')" class="m-0">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                class="btn btn-sm w-full px-3 py-1.5 rounded-xl bg-neutral-100 hover:bg-rose-100 text-neutral-600 hover:text-rose-700 text-xs font-semibold inline-flex items-center justify-center gap-1">
                                                <iconify-icon icon="lucide:trash-2" class="text-sm"></iconify-icon>
                                                <span>Xóa</span>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if($reports->hasPages())
                    <div class="mt-4 pt-3 border-t border-neutral-100">
                        {{ $reports->links() }}
                    </div>
                @endif
            @else
                <div class="py-14 text-center text-neutral-400">
                    <iconify-icon icon="lucide:qr-code" class="text-4xl text-neutral-300 mb-2"></iconify-icon>
                    <p class="text-xs sm:text-sm font-medium mb-0">Chưa có báo cáo mã QR rách / hỏng nào phù hợp.</p>
                </div>
            @endif
        </div>
    </div>
</div>

{{-- Lightbox xem ảnh phóng to --}}
<div id="qrReportLightbox" class="fixed inset-0 bg-black/85 hidden items-center justify-center p-4" style="z-index: 999999999;" onclick="closeQrReportLightbox()">
    <button type="button" onclick="closeQrReportLightbox()" class="absolute top-4 right-4 w-10 h-10 rounded-full bg-white/15 hover:bg-white/25 text-white text-2xl flex items-center justify-center">
        &times;
    </button>
    <img id="qrReportLightboxImg" src="" alt="Ảnh phóng to" class="max-w-full max-h-[90vh] rounded-xl shadow-2xl object-contain" onclick="event.stopPropagation()">
</div>

<script>
    window.openQrReportLightbox = function (url) {
        const box = document.getElementById('qrReportLightbox');
        const img = document.getElementById('qrReportLightboxImg');
        if (!box || !img || !url) return;
        img.src = url;
        box.classList.remove('hidden');
        box.classList.add('flex');
    };
    window.closeQrReportLightbox = function () {
        const box = document.getElementById('qrReportLightbox');
        if (!box) return;
        box.classList.add('hidden');
        box.classList.remove('flex');
    };
</script>

@include('processes.partials.qr_damage_report_modal', ['defaultStep' => 'other'])
@endsection
