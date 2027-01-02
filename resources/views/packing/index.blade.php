@extends('layout.layout')

@php
    $title = 'Đóng gói';
    $subTitle = 'Quy trình';
    $currentUser = auth()->user();
    $canDeletePacking = $currentUser?->can('delete packing') ?? false;
    $canAddPacking = $currentUser?->can('add packing') ?? false;
    $canCompletePacking = $currentUser?->can('complete packing') ?? false;
    $search = $search ?? '';
    $isFiltered = $search !== ''
        || request()->filled('start_date')
        || request()->filled('end_date')
        || (request()->filled('date_preset') && request('date_preset') !== 'all');
@endphp

@section('content')
    <style>
        /* Đảm bảo cột tên kiện luôn canh lề trái */
        .packing-page__draft-head-cell--name,
        .packing-page__draft-cell--name,
        .packing-page__completed-head-cell--name,
        .packing-page__completed-cell--name {
            text-align: left !important;
        }
        #scanOrderReader video,
        #pkgModalReader video {
            width: 100% !important;
            max-height: 220px !important;
            object-fit: cover !important;
        }
        @media (min-width: 640px) {
            #scanOrderReader video,
            #pkgModalReader video {
                max-height: 280px !important;
            }
        }
    </style>

    @php
        $hasDateFilter = request()->filled('start_date')
            || request()->filled('end_date')
            || (request()->filled('date_preset') && request('date_preset') !== 'all');
    @endphp

    <div class="hidden sm:block -mt-4 mb-4">
        <p class="text-sm text-neutral-500 dark:text-neutral-400">Theo dõi các kiện đang đóng gói, tạo kiện mới và xem nhanh trạng thái hoàn tất.</p>
    </div>

    <div class="packing-page__toolbar mb-4 sm:mb-6 flex w-full flex-col xl:flex-row items-stretch xl:items-center justify-between gap-2.5 sm:gap-4">
        {{-- Thanh tìm kiếm & Bộ lọc ngày tháng --}}
        <div class="flex flex-col sm:flex-row sm:flex-wrap sm:items-center gap-2 sm:gap-3 w-full xl:w-auto">
            <form method="GET" action="{{ route('processes.packing') }}" class="flex items-center gap-1.5 sm:gap-2 w-full sm:w-auto">
                @foreach(['date_preset', 'start_date', 'end_date', 'from_date', 'to_date', 'filter_start_date', 'filter_end_date', 'draft_per_page', 'completed_per_page'] as $keepParam)
                    @if(request()->filled($keepParam))
                        <input type="hidden" name="{{ $keepParam }}" value="{{ request($keepParam) }}">
                    @endif
                @endforeach
                <div class="relative flex-1 sm:flex-initial min-w-0">
                    <iconify-icon icon="lucide:search" class="absolute left-3 top-1/2 -translate-y-1/2 text-neutral-400 text-sm"></iconify-icon>
                    <input type="text" name="search" value="{{ $search }}"
                        class="form-control border-neutral-200 rounded-xl pl-8 pr-3 py-2 text-xs w-full sm:w-72"
                        placeholder="Tìm tên kiện, mã đơn, người đóng gói...">
                </div>
                <button type="submit" class="btn bg-primary-600 hover:bg-primary-700 text-white text-xs px-3 sm:px-3.5 py-2 rounded-xl font-semibold shrink-0 whitespace-nowrap">
                    <span class="sm:hidden">Tìm</span>
                    <span class="hidden sm:inline">Tìm kiếm</span>
                </button>
                <button type="button"
                    onclick="document.getElementById('packingDateFilterWrap').classList.toggle('hidden')"
                    class="sm:hidden btn {{ $hasDateFilter ? 'bg-primary-50 text-primary-700 border-primary-300' : 'bg-white text-neutral-700 border-neutral-200' }} border text-xs px-2.5 py-2 rounded-xl flex items-center gap-1 font-semibold shrink-0 whitespace-nowrap"
                    title="Lọc theo ngày">
                    <iconify-icon icon="lucide:calendar" class="text-sm"></iconify-icon>
                    @if($hasDateFilter)
                        <span class="w-1.5 h-1.5 rounded-full bg-primary-600"></span>
                    @endif
                </button>
                @if($isFiltered)
                    <a href="{{ route('processes.packing') }}" class="btn bg-danger-50 hover:bg-danger-100 text-danger-600 text-xs px-2.5 sm:px-3 py-2 rounded-xl flex items-center gap-1 font-semibold shrink-0 whitespace-nowrap" title="Xóa lọc">
                        <iconify-icon icon="lucide:x" class="text-sm"></iconify-icon>
                        <span class="hidden sm:inline">Xóa lọc</span>
                    </a>
                @endif
            </form>

            <div id="packingDateFilterWrap" class="{{ $hasDateFilter ? 'block' : 'hidden' }} sm:block w-full sm:w-auto overflow-x-auto">
                <x-date-filter :action="route('processes.packing')" />
            </div>
        </div>

        <div class="packing-page__toolbar-actions flex w-full xl:w-auto items-center justify-between sm:justify-end gap-2 sm:gap-3 shrink-0">
            <button type="button"
                onclick="ZebraPacking.openSettingsModal()"
                class="btn bg-white hover:bg-neutral-50 text-neutral-700 border border-neutral-200 px-2.5 sm:px-4 py-2 sm:py-2.5 rounded-xl sm:rounded-lg flex items-center justify-center gap-1.5 sm:gap-2 font-semibold shadow-sm transition-colors shrink-0"
                title="Cài đặt & kiểm tra máy in Zebra ZT411">
                <iconify-icon icon="lucide:printer" class="text-base sm:text-lg text-emerald-600"></iconify-icon>
                <span class="text-xs sm:text-sm font-semibold sm:hidden">Zebra</span>
                <span class="text-sm font-semibold hidden sm:inline">Máy in Zebra</span>
                <span id="packingPrinterStatusDot" class="w-2 h-2 sm:w-2.5 sm:h-2.5 rounded-full bg-amber-400 inline-block shadow-sm"></span>
            </button>
            <div class="packing-page__current-user hidden sm:flex bg-white border border-neutral-200 rounded-lg shadow-sm px-4 py-2.5 items-center gap-2.5">
                <iconify-icon icon="lucide:user" class="packing-page__current-user-icon text-lg text-secondary-light"></iconify-icon>
                <span class="packing-page__current-user-name font-semibold text-neutral-900">{{ $currentUser?->name ?? 'Người đóng gói' }}</span>
            </div>
            @include('processes.partials.tv_fullscreen_overlay')
            @include('processes.partials.qr_damage_report_modal', ['defaultStep' => 'packing'])

            <button type="button"
                onclick="openQrDamageReportModal({ step: 'packing' })"
                class="btn bg-rose-600 hover:bg-rose-700 text-white px-3 sm:px-4 py-2 sm:py-2.5 rounded-xl sm:rounded-lg flex items-center justify-center gap-1.5 font-semibold text-xs sm:text-sm shadow-sm transition-colors whitespace-nowrap"
                title="Chụp ảnh &amp; báo cáo mã QR bị rách / mờ khi đóng gói">
                <iconify-icon icon="lucide:camera" class="text-base sm:text-lg"></iconify-icon>
                <span class="hidden sm:inline">Báo QR rách</span>
                <span class="sm:hidden">QR rách</span>
            </button>

    @can('add packing')
                <button type="button"
                    onclick="openScanOrderModal()"
                    class="btn bg-emerald-600 hover:bg-emerald-700 text-white px-3 sm:px-5 py-2 sm:py-2.5 rounded-xl sm:rounded-lg flex-1 sm:flex-initial flex items-center justify-center gap-1.5 sm:gap-2 font-semibold text-xs sm:text-sm shadow-sm transition-colors whitespace-nowrap"
                    title="Quét nhanh linh kiện để tự động gom cùng đơn hàng vào 1 kiện">
                    <iconify-icon icon="lucide:qr-code" class="text-base sm:text-xl"></iconify-icon>
                    <span>Quét đơn</span>
                </button>
                <button type="button"
                    onclick="openPackagePackingModal(null)"
                    class="packing-page__create-package-button btn bg-primary-600 hover:bg-primary-700 text-white flex-1 sm:flex-initial sm:w-auto px-3 sm:px-5 py-2 sm:py-2.5 rounded-xl sm:rounded-lg flex items-center justify-center gap-1.5 sm:gap-2 font-semibold text-xs sm:text-sm shadow-sm whitespace-nowrap">
                    <iconify-icon icon="lucide:plus" class="packing-page__create-package-icon text-base sm:text-xl"></iconify-icon>
                    <span class="packing-page__create-package-label">Tạo kiện mới</span>
                </button>
            @endcan
        </div>
    </div>

    @if(session('success'))
        <div class="packing-page__alert packing-page__alert--success alert alert-success bg-success-100 text-success-700 border border-success-200 px-4 py-3 rounded-lg mb-4">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="packing-page__alert packing-page__alert--error alert alert-danger bg-danger-100 text-danger-700 border border-danger-200 px-4 py-3 rounded-lg mb-4">
            {{ session('error') }}
        </div>
    @endif

    <div class="packing-page__sections space-y-6">
        <div class="packing-page__draft-card card border-0 overflow-hidden shadow-sm">
            <div class="packing-page__draft-card-header card-header bg-white border-b border-neutral-200 px-3.5 py-2.5 sm:px-6 sm:py-4 flex items-center justify-between gap-2 sm:gap-3 flex-wrap">
                <div class="packing-page__draft-title-group flex items-center gap-2 flex-wrap">
                    <span class="packing-page__draft-status-dot w-3.5 h-3.5 sm:w-4 sm:h-4 rounded-full bg-warning-400 border-4 border-warning-100"></span>
                    <h6 class="packing-page__draft-title text-sm sm:text-lg font-bold mb-0 text-neutral-900">Đang đóng gói ({{ $draftPackages->total() }})</h6>
                    <span class="hidden sm:inline-block text-[11px] font-medium text-neutral-500">· Xếp ưu tiên theo <a href="{{ route('orders.sequence') }}" class="text-primary-600 hover:underline font-semibold">Sắp xếp đơn hàng</a></span>
                </div>
                <!-- Chọn số lượng hiển thị cho bảng đang đóng gói -->
                <div class="flex items-center gap-2 sm:gap-3">
                    <button type="button"
                        onclick='openProcessTvMode({ tableSelector: ".packing-page__draft-table", title: "Đang đóng gói ({{ $draftPackages->total() }})", subtitle: "Ưu tiên theo bảng Sắp xếp đơn hàng", hideActionCol: true })'
                        class="btn bg-slate-900 hover:bg-slate-800 text-white text-xs px-3 py-1.5 rounded-lg inline-flex items-center gap-1.5 font-semibold shadow-2xs transition-colors whitespace-nowrap"
                        title="Mở bảng Đang đóng gói toàn màn hình TV chữ to">
                        <iconify-icon icon="lucide:tv-2" class="text-sm"></iconify-icon>
                        <span class="hidden sm:inline">Màn hình TV</span>
                        <span class="sm:hidden">TV</span>
                    </button>
                    <span class="text-sm font-medium text-secondary-light mb-0">Hiển thị</span>
                    <form method="GET" action="{{ route('processes.packing') }}" id="draftPerPageForm">
                        @foreach(request()->except(['draft_per_page', 'draft_page']) as $k => $v)
                            @if(!is_array($v) && $v !== null && $v !== '')
                                <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                            @endif
                        @endforeach
                        <select name="draft_per_page" class="form-select form-select-sm w-auto border-neutral-200 rounded-lg py-1 px-2 text-xs"
                            onchange="document.getElementById('draftPerPageForm').submit()">
                            @foreach([15, 25, 50, 100] as $option)
                                <option value="{{ $option }}" {{ $perPageDraft == $option ? 'selected' : '' }}>{{ $option }}</option>
                            @endforeach
                        </select>
                    </form>
                </div>
            </div>

            <div class="packing-page__draft-card-body card-body p-3 sm:p-6">
                {{-- Giao diện thẻ gọn trên điện thoại cho Đang đóng gói --}}
                <div class="md:hidden space-y-2.5">
                    @forelse($draftPackages as $package)
                        @php
                            $pkgTotal = (int) ($package->total_items_count ?? 0);
                            $pkgDone = (int) ($package->items_count ?? 0);
                            $isAllScanned = $pkgTotal > 0 && $pkgDone >= $pkgTotal;
                        @endphp
                        <div onclick="openPackagePackingModal({{ $package->id }})"
                            class="border {{ !empty($package->is_prioritized) ? 'border-amber-300 bg-amber-50/40' : 'border-neutral-200 bg-white' }} rounded-xl p-3 hover:border-primary-300 active:bg-neutral-50 transition-colors cursor-pointer space-y-2.5 shadow-2xs">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        @if(!empty($package->plan_position))
                                            <span class="px-1.5 py-0.5 rounded font-mono text-[10px] font-bold {{ !empty($package->is_prioritized) ? 'bg-amber-500 text-white' : 'bg-neutral-100 text-neutral-700' }}">#{{ $package->plan_position }}</span>
                                        @endif
                                        <span class="font-bold text-sm text-neutral-900">{{ $package->name }}</span>
                                        @if(!empty($package->is_prioritized))
                                            <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-300">Ưu tiên</span>
                                        @endif
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold border {{ $isAllScanned ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-700 border-amber-200' }}">
                                            {{ $pkgTotal > 0 ? "{$pkgDone}/{$pkgTotal}" : $pkgDone }} tấm
                                        </span>
                                    </div>
                                    <div class="text-[11px] text-neutral-500 mt-0.5 flex items-center gap-1.5 flex-wrap">
                                        <span>{{ $package->packer?->name ?? '—' }}</span>
                                        <span>·</span>
                                        <span>{{ $package->created_at->format('H:i d/m') }}</span>
                                    </div>
                                    <div class="text-[11px] mt-0.5 flex items-center flex-wrap gap-x-2 gap-y-0.5">
                                        <span class="{{ !empty($package->is_deadline_overdue) ? 'text-danger-600 font-bold' : (!empty($package->is_deadline_urgent) ? 'text-amber-600 font-semibold' : 'text-neutral-500') }}">
                                            Hạn: {{ $package->formatted_deadline ?: '—' }}
                                        </span>
                                        @if(!empty($package->order_codes))
                                            @php $firstOrd = $package->order_codes[0]; @endphp
                                            <span class="text-neutral-300">·</span>
                                            <span class="text-neutral-700 font-semibold">Đơn: {{ $firstOrd['packed_plates'] ?? 0 }}/{{ $firstOrd['total_plates'] ?? 0 }} tấm</span>
                                            <span class="text-neutral-300">·</span>
                                            <span class="text-emerald-700 font-semibold">{{ $firstOrd['completed_packages'] ?? 0 }}/{{ $firstOrd['total_packages'] ?? 0 }} gói xong</span>
                                        @endif
                                    </div>
                                </div>
                                @if(!empty($package->order_codes))
                                    <div class="flex flex-wrap justify-end gap-1 shrink-0" onclick="event.stopPropagation()">
                                        @foreach($package->order_codes as $ord)
                                            <a href="{{ route('orders.show', $ord['id']) }}"
                                                class="inline-flex items-center px-1.5 py-0.5 rounded text-[11px] font-bold bg-primary-50 text-primary-700 border border-primary-200">
                                                {{ $ord['order_code'] }}
                                            </a>
                                        @endforeach
                                    </div>
                                @endif
                            </div>

                            <div class="flex items-center gap-1.5 pt-1 border-t border-neutral-100" onclick="event.stopPropagation()">
                                <button type="button"
                                    onclick="openPackagePackingModal({{ $package->id }})"
                                    class="flex-1 btn bg-primary-600 hover:bg-primary-700 text-white py-1.5 px-2.5 rounded-lg text-xs font-semibold flex items-center justify-center gap-1.5">
                                    <iconify-icon icon="lucide:scan-line" class="text-sm"></iconify-icon>
                                    <span>Đóng gói</span>
                                </button>
                                <button type="button"
                                    onclick="ZebraPacking.quickPrint({{ $package->id }}, this, event)"
                                    class="btn bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-600 hover:text-white py-1.5 px-2.5 rounded-lg text-xs font-semibold flex items-center justify-center gap-1"
                                    title="In tem Zebra">
                                    <iconify-icon icon="lucide:printer" class="text-sm"></iconify-icon>
                                    <span>In tem</span>
                                </button>
                                @if($canCompletePacking && $pkgDone > 0)
                                    <button type="button"
                                        onclick="quickCompletePackage({{ $package->id }}, {{ $pkgDone }}, {{ $pkgTotal }}, this)"
                                        class="btn bg-success-600 hover:bg-success-700 text-white py-1.5 px-2.5 rounded-lg text-xs font-semibold flex items-center justify-center gap-1"
                                        title="Hoàn tất đóng gói">
                                        <iconify-icon icon="lucide:check-circle-2" class="text-sm"></iconify-icon>
                                        <span>Xong</span>
                                    </button>
                                @endif
                                @can('delete packing')
                                    <form method="POST" action="{{ route('processes.packing.destroy', $package) }}" onsubmit="return confirm('Bạn có chắc chắn muốn xóa kiện này?')" class="inline-flex m-0">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                            class="w-8 h-8 rounded-lg bg-danger-50 text-danger-600 border border-danger-100 inline-flex items-center justify-center"
                                            title="Xóa kiện">
                                            <iconify-icon icon="lucide:trash-2" class="text-sm"></iconify-icon>
                                        </button>
                                    </form>
                                @endcan
                            </div>
                        </div>
                    @empty
                        <div class="py-10 text-center text-sm text-neutral-400">Không có kiện nào đang đóng gói.</div>
                    @endforelse
                </div>

                <div class="packing-page__draft-table-wrap table-responsive hidden md:block">
                    <table class="packing-page__draft-table table basic-border-table mb-0">
                        <thead class="packing-page__draft-thead">
                            <tr class="packing-page__draft-head-row">
                                <th scope="col" class="packing-page__draft-head-cell col-order-code border-r border-neutral-200 last:border-r-0">Mã đơn</th>
                                <th scope="col" class="packing-page__draft-head-cell border-r border-neutral-200 last:border-r-0 text-center">Hạn đơn</th>
                                <th scope="col" class="packing-page__draft-head-cell border-r border-neutral-200 last:border-r-0 text-center">Tổng tấm đơn</th>
                                <th scope="col" class="packing-page__draft-head-cell border-r border-neutral-200 last:border-r-0 text-center">Số gói đơn</th>
                                <th scope="col" class="packing-page__draft-head-cell packing-page__draft-head-cell--name border-r border-neutral-200 last:border-r-0">Tên kiện</th>
                                <th scope="col" class="packing-page__draft-head-cell packing-page__draft-head-cell--packer border-r border-neutral-200 last:border-r-0" title="Người đóng gói">Người đóng</th>
                                <th scope="col" class="packing-page__draft-head-cell packing-page__draft-head-cell--created-at border-r border-neutral-200 last:border-r-0" title="Thời gian tạo">Ngày tạo</th>
                                <th scope="col" class="packing-page__draft-head-cell packing-page__draft-head-cell--count border-r border-neutral-200 last:border-r-0 text-center">Tiến độ</th>
                                <th scope="col" class="packing-page__draft-head-cell packing-page__draft-head-cell--action border-r border-neutral-200 last:border-r-0 text-end">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody class="packing-page__draft-tbody">
                            @forelse($draftPackages as $package)
                                @php
                                    $pkgTotal = (int) ($package->total_items_count ?? 0);
                                    $pkgDone = (int) ($package->items_count ?? 0);
                                    $isAllScanned = $pkgTotal > 0 && $pkgDone >= $pkgTotal;
                                @endphp
                                <tr class="packing-page__draft-row cursor-pointer {{ !empty($package->is_prioritized) ? 'bg-amber-50/50 hover:bg-amber-50' : 'hover:bg-neutral-50' }}"
                                    @if(!empty($package->is_prioritized)) style="box-shadow: inset 4px 0 0 #f59e0b;" @endif
                                    onclick="openPackagePackingModal({{ $package->id }})">
                                    <td class="packing-page__draft-cell col-order-code border-r border-neutral-200 last:border-r-0">
                                        @if(!empty($package->order_codes))
                                            <div class="flex flex-wrap items-center gap-1" onclick="event.stopPropagation()">
                                                @foreach($package->order_codes as $ord)
                                                    @if(!empty($ord['plan_position']))
                                                        <span class="inline-flex items-center justify-center min-w-[24px] px-1.5 py-0.5 rounded text-[10.5px] font-mono font-bold {{ !empty($ord['is_prioritized']) ? 'bg-amber-500 text-white' : 'bg-neutral-100 text-neutral-700' }}">#{{ $ord['plan_position'] }}</span>
                                                    @endif
                                                    <a href="{{ route('orders.show', $ord['id']) }}"
                                                       class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-bold bg-primary-50 text-primary-700 border border-primary-200 hover:bg-primary-100 transition-colors"
                                                       title="Xem đơn hàng {{ $ord['order_code'] }}">
                                                        {{ $ord['order_code'] }}
                                                    </a>
                                                    @if(!empty($ord['is_prioritized']))
                                                        <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-300">Ưu tiên</span>
                                                    @endif
                                                @endforeach
                                            </div>
                                        @else
                                            <span class="text-neutral-400 text-xs">—</span>
                                        @endif
                                    </td>
                                    <td class="packing-page__draft-cell border-r border-neutral-200 last:border-r-0 text-center whitespace-nowrap">
                                        @if(!empty($package->formatted_deadline))
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold {{ !empty($package->is_deadline_overdue) ? 'bg-danger-50 text-danger-700 border border-danger-200 font-bold' : (!empty($package->is_deadline_urgent) ? 'bg-amber-50 text-amber-700 border border-amber-200 font-bold' : 'bg-neutral-100 text-neutral-700 border border-neutral-200') }}">
                                                {{ $package->formatted_deadline }}
                                            </span>
                                        @else
                                            <span class="text-neutral-400 text-xs">—</span>
                                        @endif
                                    </td>
                                    <td class="packing-page__draft-cell border-r border-neutral-200 last:border-r-0 text-center whitespace-nowrap">
                                        @if(!empty($package->order_codes))
                                            <div class="flex flex-col items-center gap-0.5">
                                                @foreach($package->order_codes as $ord)
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold bg-neutral-100 text-neutral-800 border border-neutral-200"
                                                          title="Đã đóng {{ $ord['packed_plates'] ?? 0 }} / Tổng {{ $ord['total_plates'] ?? 0 }} tấm của đơn {{ $ord['order_code'] }}">
                                                        @if(count($package->order_codes) > 1){{ $ord['order_code'] }}: @endif{{ $ord['packed_plates'] ?? 0 }}/{{ $ord['total_plates'] ?? 0 }} tấm
                                                    </span>
                                                @endforeach
                                            </div>
                                        @else
                                            <span class="text-neutral-400 text-xs">—</span>
                                        @endif
                                    </td>
                                    <td class="packing-page__draft-cell border-r border-neutral-200 last:border-r-0 text-center whitespace-nowrap">
                                        @if(!empty($package->order_codes))
                                            <div class="flex flex-col items-center gap-0.5">
                                                @foreach($package->order_codes as $ord)
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"
                                                          title="Đơn {{ $ord['order_code'] }}: {{ $ord['completed_packages'] ?? 0 }} gói đã đóng xong / Tổng {{ $ord['total_packages'] ?? 0 }} gói">
                                                        {{ $ord['completed_packages'] ?? 0 }}/{{ $ord['total_packages'] ?? 0 }} gói xong
                                                    </span>
                                                @endforeach
                                            </div>
                                        @else
                                            <span class="text-neutral-400 text-xs">—</span>
                                        @endif
                                    </td>
                                    <td class="packing-page__draft-cell packing-page__draft-cell--name border-r border-neutral-200 last:border-r-0 font-bold text-neutral-900">
                                        {{ $package->name }}
                                    </td>
                                    <td class="packing-page__draft-cell packing-page__draft-cell--packer border-r border-neutral-200 last:border-r-0">
                                        <div class="packing-page__draft-packer flex items-center gap-2">
                                            <span class="packing-page__draft-packer-avatar w-7 h-7 rounded-full bg-primary-100 text-primary-600 flex items-center justify-center font-bold text-xs">
                                                {{ mb_substr($package->packer?->name ?? 'N', 0, 1) }}
                                            </span>
                                            <span class="packing-page__draft-packer-name text-secondary-light font-medium">{{ $package->packer?->name ?? '—' }}</span>
                                        </div>
                                    </td>
                                    <td class="packing-page__draft-cell packing-page__draft-cell--created-at border-r border-neutral-200 last:border-r-0 text-secondary-light">{{ $package->created_at->format('H:i:s d/m/Y') }}</td>
                                    <td class="packing-page__draft-cell packing-page__draft-cell--count border-r border-neutral-200 last:border-r-0 text-center">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold border {{ $isAllScanned ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : ($pkgDone > 0 ? 'bg-amber-50 text-amber-700 border-amber-200' : 'bg-neutral-50 text-neutral-500 border-neutral-200') }}">
                                            {{ $pkgTotal > 0 ? "{$pkgDone}/{$pkgTotal}" : $pkgDone }}
                                        </span>
                                    </td>
                                    <td class="packing-page__draft-cell packing-page__draft-cell--action border-r border-neutral-200 last:border-r-0 text-end">
                                        <div class="flex items-center justify-end gap-1.5" onclick="event.stopPropagation()">
                                            <!-- Nút Mở popup đóng gói / Quét linh kiện -->
                                            <button type="button"
                                                onclick="openPackagePackingModal({{ $package->id }})"
                                                class="px-2.5 h-8 rounded-lg bg-primary-50 text-primary-700 border border-primary-200 hover:bg-primary-600 hover:text-white hover:border-primary-600 transition-colors inline-flex items-center gap-1.5 font-semibold text-xs shadow-sm"
                                                title="Mở popup đóng gói / Quét linh kiện">
                                                <iconify-icon icon="lucide:package-open" class="text-sm"></iconify-icon>
                                                <span>Đóng gói</span>
                                            </button>

                                            <!-- Nút Hoàn tất nhanh -->
                                            @if($canCompletePacking && $pkgDone > 0)
                                                <button type="button"
                                                    onclick="quickCompletePackage({{ $package->id }}, {{ $pkgDone }}, {{ $pkgTotal }}, this)"
                                                    class="w-8 h-8 rounded-lg bg-success-50 text-success-600 border border-success-200 hover:bg-success-600 hover:text-white hover:border-success-600 transition-colors inline-flex items-center justify-center shadow-sm"
                                                    title="Hoàn tất đóng gói">
                                                    <iconify-icon icon="lucide:check-circle-2" class="text-base"></iconify-icon>
                                                </button>
                                            @endif

                                            <!-- Nút In tem kiện Zebra -->
                                            <button type="button"
                                                onclick="ZebraPacking.quickPrint({{ $package->id }}, this, event)"
                                                class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 border border-emerald-100 hover:bg-emerald-600 hover:text-white hover:border-emerald-600 transition-colors inline-flex items-center justify-center shadow-sm"
                                                title="In ngay tem kiện Zebra (Bấm để in luôn · Giữ Shift để xem trước)">
                                                <iconify-icon icon="lucide:printer" class="text-base"></iconify-icon>
                                            </button>

                                            <!-- Nút Sửa tên kiện -->
                                            @include('processes.partials.tv_fullscreen_overlay')

    @can('add packing')
                                                <button type="button"
                                                    onclick="openEditPackageModal({{ $package->id }}, '{{ addslashes($package->name) }}')"
                                                    class="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 border border-amber-100 hover:bg-amber-600 hover:text-white hover:border-amber-600 transition-colors inline-flex items-center justify-center shadow-sm"
                                                    title="Sửa tên kiện">
                                                    <iconify-icon icon="lucide:pencil" class="text-base"></iconify-icon>
                                                </button>
                                            @endcan

                                            <!-- Nút Xóa kiện -->
                                            @can('delete packing')
                                                <form method="POST" action="{{ route('processes.packing.destroy', $package) }}" onsubmit="return confirm('Bạn có chắc chắn muốn xóa kiện này?')" class="inline-flex">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit"
                                                        class="packing-page__draft-delete-button w-8 h-8 rounded-lg bg-danger-50 text-danger-600 border border-danger-100 hover:bg-danger-600 hover:text-white hover:border-danger-600 transition-colors inline-flex items-center justify-center shadow-sm"
                                                        title="Xóa kiện">
                                                        <iconify-icon icon="lucide:trash-2" class="packing-page__draft-delete-icon text-base"></iconify-icon>
                                                    </button>
                                                </form>
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr class="packing-page__draft-empty-row">
                                    <td colspan="9" class="packing-page__draft-empty-cell px-6 py-14 text-center text-neutral-400">Không có kiện nào đang đóng gói.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{-- Phân trang danh sách đang đóng gói --}}
                @if($draftPackages instanceof \Illuminate\Pagination\LengthAwarePaginator && $draftPackages->isNotEmpty())
                    <div class="flex items-center justify-between flex-wrap gap-2 mt-6 border-t border-neutral-100 pt-6">
                        <span class="text-secondary-light text-sm">
                            Hiển thị {{ $draftPackages->firstItem() ?? 0 }} đến {{ $draftPackages->lastItem() ?? 0 }} trong tổng {{ $draftPackages->total() }} kiện đang đóng gói
                        </span>
                        {{ $draftPackages->links() }}
                    </div>
                @endif
            </div>
        </div>

        <div class="packing-page__completed-card card border-0 overflow-hidden shadow-sm">
            <div class="packing-page__completed-card-header card-header bg-white border-b border-neutral-200 px-3.5 py-2.5 sm:px-6 sm:py-4 flex items-center justify-between gap-2 sm:gap-3">
                <div class="packing-page__completed-title-group flex items-center gap-2">
                    <span class="packing-page__completed-status-dot w-3.5 h-3.5 sm:w-4 sm:h-4 rounded-full bg-success-500"></span>
                    <h6 class="packing-page__completed-title text-sm sm:text-lg font-bold mb-0 text-neutral-900">Đã hoàn tất ({{ $completedPackages->total() }})</h6>
                </div>
                <!-- Chọn số lượng hiển thị cho bảng đã hoàn tất -->
                <div class="flex items-center gap-2 sm:gap-3">
                    <button type="button"
                        onclick='openProcessTvMode({ tableSelector: ".packing-page__completed-table", title: "Đóng gói đã hoàn tất ({{ $completedPackages->total() }})", subtitle: "Danh sách kiện đã đóng hoàn tất", hideActionCol: true })'
                        class="btn bg-slate-900 hover:bg-slate-800 text-white text-xs px-3 py-1.5 rounded-lg inline-flex items-center gap-1.5 font-semibold shadow-2xs transition-colors whitespace-nowrap"
                        title="Mở bảng Đã hoàn tất toàn màn hình TV chữ to">
                        <iconify-icon icon="lucide:tv-2" class="text-sm"></iconify-icon>
                        <span class="hidden sm:inline">Màn hình TV</span>
                        <span class="sm:hidden">TV</span>
                    </button>
                    <span class="text-sm font-medium text-secondary-light mb-0">Hiển thị</span>
                    <form method="GET" action="{{ route('processes.packing') }}" id="completedPerPageForm">
                        @foreach(request()->except(['completed_per_page', 'completed_page']) as $k => $v)
                            @if(!is_array($v) && $v !== null && $v !== '')
                                <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                            @endif
                        @endforeach
                        <select name="completed_per_page" class="form-select form-select-sm w-auto border-neutral-200 rounded-lg py-1 px-2 text-xs"
                            onchange="document.getElementById('completedPerPageForm').submit()">
                            @foreach([15, 25, 50, 100] as $option)
                                <option value="{{ $option }}" {{ $perPageCompleted == $option ? 'selected' : '' }}>{{ $option }}</option>
                            @endforeach
                        </select>
                    </form>
                </div>
            </div>

            <div class="packing-page__completed-card-body card-body p-3 sm:p-6">
                {{-- Giao diện thẻ gọn trên điện thoại cho Đã hoàn tất --}}
                <div class="md:hidden space-y-2.5">
                    @forelse($completedPackages as $package)
                        <div onclick="openPackagePackingModal({{ $package->id }})"
                            class="border border-neutral-200 rounded-xl p-3 bg-white hover:border-primary-300 active:bg-neutral-50 transition-colors cursor-pointer space-y-2 shadow-2xs">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="font-bold text-sm text-neutral-900">{{ $package->name }}</span>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-success-50 text-success-700 border border-success-200">
                                            {{ $package->items_count }} tấm
                                        </span>
                                    </div>
                                    <div class="text-[11px] text-neutral-500 mt-0.5">
                                        {{ $package->packer?->name ?? '—' }} · {{ $package->created_at->format('H:i d/m') }}
                                    </div>
                                    <div class="text-[11px] mt-0.5 flex items-center flex-wrap gap-x-2 gap-y-0.5">
                                        <span class="{{ !empty($package->is_deadline_overdue) ? 'text-danger-600 font-bold' : (!empty($package->is_deadline_urgent) ? 'text-amber-600 font-semibold' : 'text-neutral-500') }}">
                                            Hạn: {{ $package->formatted_deadline ?: '—' }}
                                        </span>
                                        @if(!empty($package->order_codes))
                                            @php $firstOrd = $package->order_codes[0]; @endphp
                                            <span class="text-neutral-300">·</span>
                                            <span class="text-neutral-700 font-semibold">Đơn: {{ $firstOrd['packed_plates'] ?? 0 }}/{{ $firstOrd['total_plates'] ?? 0 }} tấm</span>
                                            <span class="text-neutral-300">·</span>
                                            <span class="text-emerald-700 font-semibold">{{ $firstOrd['completed_packages'] ?? 0 }}/{{ $firstOrd['total_packages'] ?? 0 }} gói xong</span>
                                        @endif
                                    </div>
                                </div>
                                @if(!empty($package->order_codes))
                                    <div class="flex flex-wrap justify-end gap-1 shrink-0" onclick="event.stopPropagation()">
                                        @foreach($package->order_codes as $ord)
                                            <a href="{{ route('orders.show', $ord['id']) }}"
                                                class="inline-flex items-center px-1.5 py-0.5 rounded text-[11px] font-bold bg-primary-50 text-primary-700 border border-primary-200">
                                                {{ $ord['order_code'] }}
                                            </a>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                            <div class="flex items-center gap-1.5 pt-1 border-t border-neutral-100" onclick="event.stopPropagation()">
                                <button type="button"
                                    onclick="openPackagePackingModal({{ $package->id }})"
                                    class="flex-1 btn bg-primary-50 text-primary-700 border border-primary-200 py-1.5 px-2.5 rounded-lg text-xs font-semibold flex items-center justify-center gap-1">
                                    <iconify-icon icon="lucide:eye" class="text-sm"></iconify-icon>
                                    <span>Chi tiết</span>
                                </button>
                                <button type="button"
                                    onclick="ZebraPacking.quickPrint({{ $package->id }}, this, event)"
                                    class="btn bg-emerald-50 text-emerald-700 border border-emerald-200 py-1.5 px-2.5 rounded-lg text-xs font-semibold flex items-center justify-center gap-1">
                                    <iconify-icon icon="lucide:printer" class="text-sm"></iconify-icon>
                                    <span>In tem</span>
                                </button>
                            </div>
                        </div>
                    @empty
                        <div class="py-10 text-center text-sm text-neutral-400">Không có kiện nào đã hoàn tất.</div>
                    @endforelse
                </div>

                <div class="packing-page__completed-table-wrap table-responsive hidden md:block">
                    <table class="packing-page__completed-table table basic-border-table mb-0">
                        <thead class="packing-page__completed-thead">
                            <tr class="packing-page__completed-head-row">
                                <th scope="col" class="packing-page__completed-head-cell col-order-code border-r border-neutral-200 last:border-r-0">Mã đơn</th>
                                <th scope="col" class="packing-page__completed-head-cell border-r border-neutral-200 last:border-r-0 text-center">Hạn đơn</th>
                                <th scope="col" class="packing-page__completed-head-cell border-r border-neutral-200 last:border-r-0 text-center">Tổng tấm đơn</th>
                                <th scope="col" class="packing-page__completed-head-cell border-r border-neutral-200 last:border-r-0 text-center">Số gói đơn</th>
                                <th scope="col" class="packing-page__completed-head-cell packing-page__completed-head-cell--name border-r border-neutral-200 last:border-r-0">Tên kiện</th>
                                <th scope="col" class="packing-page__completed-head-cell packing-page__completed-head-cell--packer border-r border-neutral-200 last:border-r-0" title="Người đóng gói">Người đóng</th>
                                <th scope="col" class="packing-page__completed-head-cell packing-page__completed-head-cell--created-at border-r border-neutral-200 last:border-r-0" title="Thời gian tạo">Ngày tạo</th>
                                <th scope="col" class="packing-page__completed-head-cell packing-page__completed-head-cell--count border-r border-neutral-200 last:border-r-0 text-center" title="Số linh kiện">SL tấm</th>
                                <th scope="col" class="packing-page__completed-head-cell packing-page__completed-head-cell--action border-r border-neutral-200 last:border-r-0 text-end">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody class="packing-page__completed-tbody">
                            @forelse($completedPackages as $package)
                                <tr class="packing-page__completed-row cursor-pointer hover:bg-neutral-50" onclick="openPackagePackingModal({{ $package->id }})">
                                    <td class="packing-page__completed-cell col-order-code border-r border-neutral-200 last:border-r-0">
                                        @if(!empty($package->order_codes))
                                            <div class="flex flex-wrap gap-1" onclick="event.stopPropagation()">
                                                @foreach($package->order_codes as $ord)
                                                    <a href="{{ route('orders.show', $ord['id']) }}"
                                                       class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-bold bg-primary-50 text-primary-700 border border-primary-200 hover:bg-primary-100 transition-colors"
                                                       title="Xem đơn hàng {{ $ord['order_code'] }}">
                                                        {{ $ord['order_code'] }}
                                                    </a>
                                                @endforeach
                                            </div>
                                        @else
                                            <span class="text-neutral-400 text-xs">—</span>
                                        @endif
                                    </td>
                                    <td class="packing-page__completed-cell border-r border-neutral-200 last:border-r-0 text-center whitespace-nowrap">
                                        @if(!empty($package->formatted_deadline))
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold {{ !empty($package->is_deadline_overdue) ? 'bg-danger-50 text-danger-700 border border-danger-200 font-bold' : (!empty($package->is_deadline_urgent) ? 'bg-amber-50 text-amber-700 border border-amber-200 font-bold' : 'bg-neutral-100 text-neutral-700 border border-neutral-200') }}">
                                                {{ $package->formatted_deadline }}
                                            </span>
                                        @else
                                            <span class="text-neutral-400 text-xs">—</span>
                                        @endif
                                    </td>
                                    <td class="packing-page__completed-cell border-r border-neutral-200 last:border-r-0 text-center whitespace-nowrap">
                                        @if(!empty($package->order_codes))
                                            <div class="flex flex-col items-center gap-0.5">
                                                @foreach($package->order_codes as $ord)
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold bg-neutral-100 text-neutral-800 border border-neutral-200"
                                                          title="Đã đóng {{ $ord['packed_plates'] ?? 0 }} / Tổng {{ $ord['total_plates'] ?? 0 }} tấm của đơn {{ $ord['order_code'] }}">
                                                        @if(count($package->order_codes) > 1){{ $ord['order_code'] }}: @endif{{ $ord['packed_plates'] ?? 0 }}/{{ $ord['total_plates'] ?? 0 }} tấm
                                                    </span>
                                                @endforeach
                                            </div>
                                        @else
                                            <span class="text-neutral-400 text-xs">—</span>
                                        @endif
                                    </td>
                                    <td class="packing-page__completed-cell border-r border-neutral-200 last:border-r-0 text-center whitespace-nowrap">
                                        @if(!empty($package->order_codes))
                                            <div class="flex flex-col items-center gap-0.5">
                                                @foreach($package->order_codes as $ord)
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"
                                                          title="Đơn {{ $ord['order_code'] }}: {{ $ord['completed_packages'] ?? 0 }} gói đã đóng xong / Tổng {{ $ord['total_packages'] ?? 0 }} gói">
                                                        {{ $ord['completed_packages'] ?? 0 }}/{{ $ord['total_packages'] ?? 0 }} gói xong
                                                    </span>
                                                @endforeach
                                            </div>
                                        @else
                                            <span class="text-neutral-400 text-xs">—</span>
                                        @endif
                                    </td>
                                    <td class="packing-page__completed-cell packing-page__completed-cell--name border-r border-neutral-200 last:border-r-0 font-bold text-neutral-900">{{ $package->name }}</td>
                                    <td class="packing-page__completed-cell packing-page__completed-cell--packer border-r border-neutral-200 last:border-r-0">
                                        <div class="packing-page__completed-packer flex items-center gap-2">
                                            <span class="packing-page__completed-packer-avatar w-7 h-7 rounded-full bg-success-100 text-success-600 flex items-center justify-center font-bold text-xs">
                                                {{ mb_substr($package->packer?->name ?? 'N', 0, 1) }}
                                            </span>
                                            <span class="packing-page__completed-packer-name text-secondary-light font-medium">{{ $package->packer?->name ?? '—' }}</span>
                                        </div>
                                    </td>
                                    <td class="packing-page__completed-cell packing-page__completed-cell--created-at border-r border-neutral-200 last:border-r-0 text-secondary-light">{{ $package->created_at->format('H:i:s d/m/Y') }}</td>
                                    <td class="packing-page__completed-cell packing-page__completed-cell--count border-r border-neutral-200 last:border-r-0 text-center font-semibold text-secondary-light">{{ $package->items_count }}</td>
                                    <td class="packing-page__completed-cell packing-page__completed-cell--action border-r border-neutral-200 last:border-r-0 text-end">
                                        <div class="flex items-center justify-end gap-1.5" onclick="event.stopPropagation()">
                                            <!-- Nút Xem chi tiết kiện -->
                                            <button type="button"
                                                onclick="openPackagePackingModal({{ $package->id }})"
                                                class="packing-page__completed-view-button w-8 h-8 rounded-lg bg-primary-50 text-primary-600 border border-primary-100 hover:bg-primary-600 hover:text-white hover:border-primary-600 transition-colors inline-flex items-center justify-center shadow-sm"
                                                title="Xem chi tiết kiện">
                                                <iconify-icon icon="lucide:eye" class="packing-page__completed-view-icon text-base"></iconify-icon>
                                            </button>

                                            <!-- Nút In tem kiện Zebra -->
                                            <button type="button"
                                                onclick="ZebraPacking.quickPrint({{ $package->id }}, this, event)"
                                                class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 border border-emerald-100 hover:bg-emerald-600 hover:text-white hover:border-emerald-600 transition-colors inline-flex items-center justify-center shadow-sm"
                                                title="In ngay tem kiện Zebra (Bấm để in luôn · Giữ Shift để xem trước)">
                                                <iconify-icon icon="lucide:printer" class="text-base"></iconify-icon>
                                            </button>

                                            @if(!$package->delivered_at)
                                                <!-- Nút Sửa tên kiện -->
                                                @include('processes.partials.tv_fullscreen_overlay')

    @can('add packing')
                                                    <button type="button"
                                                        onclick="openEditPackageModal({{ $package->id }}, '{{ addslashes($package->name) }}')"
                                                        class="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 border border-amber-100 hover:bg-amber-600 hover:text-white hover:border-amber-600 transition-colors inline-flex items-center justify-center shadow-sm"
                                                        title="Sửa tên kiện">
                                                        <iconify-icon icon="lucide:pencil" class="text-base"></iconify-icon>
                                                    </button>

                                                    <!-- Nút Mở lại kiện để tiếp tục đóng gói / chỉnh sửa linh kiện -->
                                                    <form method="POST" action="{{ route('processes.packing.reopen', $package) }}" onsubmit="return confirm('Mở lại kiện này để tiếp tục đóng gói hoặc chỉnh sửa?')" class="inline-flex">
                                                        @csrf
                                                        <button type="submit"
                                                            class="w-8 h-8 rounded-lg bg-cyan-50 text-cyan-600 border border-cyan-100 hover:bg-cyan-600 hover:text-white hover:border-cyan-600 transition-colors inline-flex items-center justify-center shadow-sm"
                                                            title="Mở lại kiện (Đóng gói tiếp)">
                                                            <iconify-icon icon="lucide:rotate-ccw" class="text-base"></iconify-icon>
                                                        </button>
                                                    </form>
                                                @endcan

                                                <!-- Nút Xóa kiện đã hoàn tất -->
                                                @can('delete packing')
                                                    <form method="POST" action="{{ route('processes.packing.destroy', $package) }}" onsubmit="return confirm('Bạn có chắc muốn xóa kiện đã hoàn tất này? Toàn bộ linh kiện trong kiện sẽ được giải phóng.')" class="inline-flex">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit"
                                                            class="w-8 h-8 rounded-lg bg-danger-50 text-danger-600 border border-danger-100 hover:bg-danger-600 hover:text-white hover:border-danger-600 transition-colors inline-flex items-center justify-center shadow-sm"
                                                            title="Xóa kiện">
                                                            <iconify-icon icon="lucide:trash-2" class="text-base"></iconify-icon>
                                                        </button>
                                                    </form>
                                                @endcan
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr class="packing-page__completed-empty-row">
                                    <td colspan="9" class="packing-page__completed-empty-cell px-6 py-14 text-center text-neutral-400">Không có kiện nào đã hoàn tất.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{-- Phân trang danh sách đã hoàn tất --}}
                @if($completedPackages instanceof \Illuminate\Pagination\LengthAwarePaginator && $completedPackages->isNotEmpty())
                    <div class="flex items-center justify-between flex-wrap gap-2 mt-6 border-t border-neutral-100 pt-6">
                        <span class="text-secondary-light text-sm">
                            Hiển thị {{ $completedPackages->firstItem() ?? 0 }} đến {{ $completedPackages->lastItem() ?? 0 }} trong tổng {{ $completedPackages->total() }} kiện đã hoàn tất
                        </span>
                        {{ $completedPackages->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>

    @include('processes.partials.tv_fullscreen_overlay')

    @can('add packing')
        {{-- Modal Sửa tên kiện --}}
        <x-modal name="edit-packing-package-modal" maxWidth="lg" class="packing-page__edit-modal">
            <form id="editPackingPackageForm" method="POST" action="" class="packing-page__edit-modal-form">
                @csrf
                @method('PUT')
                <div class="packing-page__edit-modal-header px-6 py-5 border-b border-neutral-200 flex items-center justify-between">
                    <div class="packing-page__edit-modal-title-group flex items-center gap-3">
                        <span class="w-12 h-12 rounded-lg bg-amber-100 text-amber-600 border border-amber-200 flex items-center justify-center shadow-sm">
                            <iconify-icon icon="lucide:pencil" class="text-2xl"></iconify-icon>
                        </span>
                        <h5 class="text-xl font-bold text-neutral-900 mb-0">Sửa tên kiện</h5>
                    </div>
                    <button type="button" onclick="closeModal('edit-packing-package-modal')" class="text-secondary-light hover:text-neutral-900 text-2xl leading-none">
                        <iconify-icon icon="lucide:x"></iconify-icon>
                    </button>
                </div>

                <div class="px-6 py-5">
                    <div class="mb-4">
                        <label for="edit_packing_package_name" class="form-label font-semibold text-sm text-neutral-700">Tên kiện / Biển số</label>
                        <input type="text" id="edit_packing_package_name" name="name" class="form-control rounded-lg" placeholder="Ví dụ: Kiện 1" required autofocus>
                    </div>
                </div>

                <div class="px-6 py-5 border-t border-neutral-200 bg-neutral-50 flex justify-end gap-3">
                    <button type="button" onclick="closeModal('edit-packing-package-modal')" class="btn bg-neutral-100 hover:bg-neutral-200 text-neutral-700 px-5 py-2.5 rounded-lg font-semibold">Hủy bỏ</button>
                    <button type="submit" class="btn bg-primary-600 hover:bg-primary-700 text-white px-5 py-2.5 rounded-lg font-semibold flex items-center gap-2">
                        <iconify-icon icon="lucide:check" class="text-lg"></iconify-icon>
                        <span>Lưu thay đổi</span>
                    </button>
                </div>
            </form>
        </x-modal>

        {{-- Modal Quét đơn (tự gom linh kiện cùng đơn vào 1 kiện) --}}
        <div id="scanOrderModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm hidden flex items-center justify-center p-0 sm:p-4" style="z-index: 9999999 !important;">
            <div class="bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-none sm:rounded-2xl w-full max-w-xl overflow-hidden shadow-2xl flex flex-col h-[100dvh] sm:h-auto sm:max-h-[92vh]">
                <div class="px-4 py-3 sm:px-6 sm:py-4 border-b border-neutral-200 flex items-center justify-between shrink-0">
                    <div class="flex items-center gap-3 min-w-0">
                        <span class="w-9 h-9 sm:w-10 sm:h-10 shrink-0 rounded-xl bg-emerald-50 text-emerald-600 border border-emerald-200 flex items-center justify-center">
                            <iconify-icon icon="lucide:qr-code" class="text-lg sm:text-xl"></iconify-icon>
                        </span>
                        <div class="min-w-0">
                            <h5 class="text-sm sm:text-base font-bold text-neutral-900 mb-0">Quét đơn đóng gói</h5>
                            <p class="text-[11px] sm:text-xs text-neutral-500 mb-0 truncate">Tự động tìm kiện đang đóng của cùng đơn để gộp vào, hoặc tạo kiện mới.</p>
                        </div>
                    </div>
                    <button type="button" onclick="closeScanOrderModal()" class="text-neutral-400 hover:text-neutral-700 text-2xl leading-none p-1 shrink-0">
                        <iconify-icon icon="lucide:x"></iconify-icon>
                    </button>
                </div>

                <div class="p-3 sm:p-6 flex-1 min-h-0 flex flex-col gap-3 overflow-hidden">
                    <div id="scanOrderReaderWrap" class="hidden shrink-0 border border-neutral-200 rounded-xl overflow-hidden bg-black flex flex-col">
                        <div id="scanOrderReader" class="w-full max-h-[240px] sm:max-h-[300px] overflow-hidden"></div>
                        <div class="px-3 py-2 bg-neutral-900 flex items-center justify-between gap-2 text-xs text-white shrink-0">
                            <label class="inline-flex items-center gap-1.5 cursor-pointer select-none font-medium text-neutral-200 m-0">
                                <input type="checkbox" id="scanOrderContinuousToggle" checked class="rounded text-emerald-500 focus:ring-emerald-500">
                                <span>Quét liên tục</span>
                            </label>
                            <button type="button" onclick="stopOrderCameraScan()"
                                class="px-3 py-1 rounded-lg bg-neutral-700 hover:bg-neutral-600 text-white text-xs font-semibold">
                                Đóng Camera
                            </button>
                        </div>
                    </div>

                    <form id="scanOrderForm" onsubmit="submitScanOrder(event)" class="shrink-0 flex flex-col gap-2">
                        <div class="flex items-center gap-2">
                            <input type="text" id="scanOrderInput" autocomplete="off"
                                class="form-control rounded-xl text-center font-mono py-2.5 sm:py-3 text-sm"
                                placeholder="Quét mã QR / Barcode linh kiện...">
                            <button type="button" onclick="toggleOrderCameraScan()"
                                id="scanOrderCameraBtn"
                                class="w-11 h-11 sm:w-12 sm:h-12 shrink-0 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white flex items-center justify-center shadow-sm"
                                title="Bật / Tắt Camera">
                                <iconify-icon icon="lucide:camera" class="text-xl"></iconify-icon>
                            </button>
                        </div>
                        <button type="submit" id="scanOrderSubmitBtn"
                            class="btn w-full py-2 sm:py-2.5 rounded-xl font-semibold bg-emerald-600 hover:bg-emerald-700 text-white flex items-center justify-center gap-2 text-sm">
                            <iconify-icon icon="lucide:scan-line" class="text-lg"></iconify-icon>
                            <span>Quét vào kiện theo đơn</span>
                        </button>
                    </form>

                    <div id="scanOrderAlert" class="hidden shrink-0 rounded-xl px-3 py-2 text-xs sm:text-sm font-semibold border"></div>

                    <div class="flex-1 min-h-0 flex flex-col">
                        <div class="flex items-center justify-between mb-1.5 shrink-0">
                            <span class="text-xs font-bold uppercase tracking-wider text-neutral-400">Lịch sử quét trong phiên</span>
                            <span id="scanOrderCountBadge" class="text-xs font-semibold text-neutral-500">0 linh kiện</span>
                        </div>
                        <div id="scanOrderHistory" class="space-y-2 flex-1 min-h-[100px] overflow-y-auto pr-0.5">
                            <div id="scanOrderHistoryEmpty" class="text-center py-6 text-xs text-neutral-400 border border-dashed border-neutral-200 rounded-xl">
                                Chưa quét mã nào. Đưa đầu đọc mã vạch vào ô phía trên để bắt đầu.
                            </div>
                        </div>
                    </div>
                </div>

                <div class="px-4 py-3 sm:px-6 sm:py-3.5 border-t border-neutral-200 bg-neutral-50 flex justify-end shrink-0">
                    <button type="button" onclick="closeScanOrderModal()" class="btn bg-neutral-200 hover:bg-neutral-300 text-neutral-800 px-5 py-2 rounded-xl font-semibold text-sm">
                        Đóng
                    </button>
                </div>
            </div>
        </div>

        <script>
            let orderHtml5QrCode = null;
            let scanOrderSubmitting = false;
            let scanOrderHasChanges = false;
            let scanOrderSuccessCount = 0;
            let lastCameraScanCode = '';
            let lastCameraScanAt = 0;
            let scanCameraCooldownUntil = 0;

            function openEditPackageModal(packageId, currentName) {
                const form = document.getElementById('editPackingPackageForm');
                const nameInput = document.getElementById('edit_packing_package_name');
                if (form && nameInput) {
                    form.action = `/processes/packing/${packageId}`;
                    nameInput.value = currentName;
                    openModal('edit-packing-package-modal');
                    setTimeout(() => nameInput.focus(), 150);
                }
            }

            function openScanOrderModal() {
                const modal = document.getElementById('scanOrderModal');
                if (modal) {
                    modal.classList.remove('hidden');
                }
            }

            function closeScanOrderModal() {
                stopOrderCameraScan();
                const modal = document.getElementById('scanOrderModal');
                if (modal) modal.classList.add('hidden');
                if (scanOrderHasChanges) {
                    window.location.reload();
                }
            }

            function sanitizeOrderScanCode(code) {
                if (!code) return '';
                code = code.trim();
                if (code.includes('_')) {
                    code = code.split('_')[0].trim();
                }
                return code;
            }

            function playOrderScanBeep(ok = true) {
                try {
                    const audioCtx = new (window.AudioContext || window.webkitAudioContext)();
                    const osc = audioCtx.createOscillator();
                    osc.type = 'sine';
                    osc.frequency.setValueAtTime(ok ? 880 : 300, audioCtx.currentTime);
                    osc.connect(audioCtx.destination);
                    osc.start();
                    osc.stop(audioCtx.currentTime + (ok ? 0.1 : 0.22));
                } catch (e) {}
            }

            function showScanOrderAlert(message, isSuccess) {
                const box = document.getElementById('scanOrderAlert');
                if (!box) return;
                box.className = isSuccess
                    ? 'rounded-xl px-4 py-2.5 text-sm font-semibold border bg-emerald-50 border-emerald-200 text-emerald-800'
                    : 'rounded-xl px-4 py-2.5 text-sm font-semibold border bg-rose-50 border-rose-200 text-rose-800';
                box.textContent = message;
                box.classList.remove('hidden');
            }

            function escScanHtml(str) {
                return String(str ?? '').replace(/[&<>"']/g, s => ({
                    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
                }[s]));
            }

            function appendScanOrderHistory(res) {
                const list = document.getElementById('scanOrderHistory');
                const empty = document.getElementById('scanOrderHistoryEmpty');
                const badge = document.getElementById('scanOrderCountBadge');
                if (empty) empty.remove();

                scanOrderSuccessCount++;
                if (badge) badge.textContent = `${scanOrderSuccessCount} linh kiện`;

                const tagClass = res.created_new
                    ? 'bg-emerald-100 text-emerald-700 border-emerald-200'
                    : 'bg-indigo-100 text-indigo-700 border-indigo-200';
                const tagText = res.created_new ? 'Tạo kiện mới' : 'Gộp cùng đơn';

                const row = document.createElement('div');
                row.className = 'p-3 rounded-xl border border-neutral-200 bg-neutral-50/60 flex flex-wrap items-center justify-between gap-2 text-xs';
                row.innerHTML = `
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-1.5 mb-1">
                            <span class="px-2 py-0.5 rounded-full font-bold border ${tagClass}">${tagText}</span>
                            <span class="font-bold text-neutral-900">Kiện ${escScanHtml(res.package_name)}</span>
                            ${res.order_code ? `<span class="px-1.5 py-0.5 rounded bg-primary-50 text-primary-700 border border-primary-200 font-semibold">${escScanHtml(res.order_code)}</span>` : ''}
                            <span class="text-neutral-500 font-semibold">(${escScanHtml(res.items_count)})</span>
                        </div>
                        <div class="text-neutral-500 truncate">
                            Mã: <span class="font-mono font-semibold text-neutral-800">${escScanHtml(res.product_code)}</span>
                            ${res.customer_name ? ` · ${escScanHtml(res.customer_name)}` : ''}
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        <button type="button" onclick="ZebraPacking.quickPrint(${res.package_id}, this, event)"
                            class="px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white border border-emerald-200 font-semibold transition-colors"
                            title="In tem kiện Zebra">In tem</button>
                        <button type="button" onclick="openPackageFromScanHistory(${res.package_id})"
                            class="px-2.5 py-1.5 rounded-lg bg-primary-50 hover:bg-primary-600 text-primary-700 hover:text-white border border-primary-200 font-semibold transition-colors">
                            Mở kiện
                        </button>
                    </div>
                `;
                list?.insertBefore(row, list.firstChild);
            }

            async function submitScanOrder(e) {
                if (e) e.preventDefault();
                const input = document.getElementById('scanOrderInput');
                const btn = document.getElementById('scanOrderSubmitBtn');
                if (!input || !btn || scanOrderSubmitting) return;

                const code = sanitizeOrderScanCode(input.value);
                if (!code) {
                    return;
                }

                scanOrderSubmitting = true;
                const origHtml = btn.innerHTML;
                btn.disabled = true;
                btn.innerHTML = `<iconify-icon icon="lucide:loader-2" class="text-lg animate-spin"></iconify-icon> Đang xử lý...`;

                try {
                    const response = await fetch(@json(route('processes.packing.scan-order')), {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': @json(csrf_token()),
                        },
                        body: JSON.stringify({ product_code: code }),
                    });
                    const data = await response.json();
                    if (!response.ok) {
                        throw data;
                    }

                    scanOrderHasChanges = true;
                    playOrderScanBeep(true);
                    showScanOrderAlert(data.message, true);
                    appendScanOrderHistory(data);
                    input.value = '';
                } catch (err) {
                    playOrderScanBeep(false);
                    showScanOrderAlert(err.message || 'Không thể quét đơn.', false);
                } finally {
                    scanOrderSubmitting = false;
                    btn.disabled = false;
                    btn.innerHTML = origHtml;
                }
            }

            function toggleOrderCameraScan() {
                const wrap = document.getElementById('scanOrderReaderWrap');
                if (orderHtml5QrCode && orderHtml5QrCode.isScanning) {
                    stopOrderCameraScan();
                } else if (wrap && !wrap.classList.contains('hidden')) {
                    stopOrderCameraScan();
                } else {
                    startOrderCameraScan();
                }
            }

            function startOrderCameraScan() {
                const wrap = document.getElementById('scanOrderReaderWrap');
                const readerEl = document.getElementById('scanOrderReader');
                if (!wrap || !readerEl || typeof Html5Qrcode === 'undefined') {
                    showScanOrderAlert('Trình duyệt chưa tải được thư viện Camera.', false);
                    return;
                }
                // Ẩn bàn phím ảo trên điện thoại để không che camera
                document.getElementById('scanOrderInput')?.blur();

                if (orderHtml5QrCode && orderHtml5QrCode.isScanning) {
                    return;
                }

                wrap.classList.remove('hidden');
                readerEl.innerHTML = '';
                orderHtml5QrCode = new Html5Qrcode('scanOrderReader');
                orderHtml5QrCode.start(
                    { facingMode: 'environment' },
                    {
                        fps: 10,
                        qrbox: (viewfinderWidth, viewfinderHeight) => {
                            const edge = Math.min(viewfinderWidth, viewfinderHeight);
                            const size = Math.max(150, Math.min(230, Math.floor(edge * 0.72)));
                            return { width: size, height: size };
                        }
                    },
                    (decodedText) => {
                        const cleaned = sanitizeOrderScanCode(decodedText);
                        if (!cleaned) return;

                        const now = Date.now();
                        if (scanOrderSubmitting || now < scanCameraCooldownUntil) {
                            return;
                        }
                        if (cleaned === lastCameraScanCode && (now - lastCameraScanAt) < 2500) {
                            return;
                        }

                        lastCameraScanCode = cleaned;
                        lastCameraScanAt = now;
                        scanCameraCooldownUntil = now + 1500;

                        const input = document.getElementById('scanOrderInput');
                        if (input) {
                            input.value = cleaned;
                        }

                        const isContinuous = document.getElementById('scanOrderContinuousToggle')?.checked ?? true;
                        if (!isContinuous) {
                            stopOrderCameraScan();
                        }
                        submitScanOrder();
                    },
                    () => {}
                ).catch((err) => {
                    showScanOrderAlert('Không thể mở camera: ' + err, false);
                    stopOrderCameraScan();
                });
            }

            function stopOrderCameraScan() {
                const wrap = document.getElementById('scanOrderReaderWrap');
                const finish = () => {
                    try { orderHtml5QrCode?.clear(); } catch (e) {}
                    wrap?.classList.add('hidden');
                };
                if (orderHtml5QrCode && orderHtml5QrCode.isScanning) {
                    orderHtml5QrCode.stop().catch(() => {}).finally(finish);
                } else {
                    finish();
                }
            }
        </script>

        
    @endcan

    {{-- Popup Đóng gói / Tạo kiện mới & Chi tiết kiện ngay trên /processes/packing --}}
    <div id="packagePackingModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm hidden flex items-center justify-center p-0 sm:p-4" style="z-index: 9999999 !important;">
        <div class="bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-none sm:rounded-2xl w-full max-w-2xl overflow-hidden shadow-2xl flex flex-col h-[100dvh] sm:h-auto sm:max-h-[92vh]">
            {{-- Header --}}
            <div class="px-4 py-3 sm:px-6 sm:py-4 border-b border-neutral-200 flex items-start sm:items-center justify-between gap-3 shrink-0 bg-neutral-50/70">
                <div class="flex items-center gap-3 min-w-0 flex-1">
                    <span id="pkgModalHeaderIcon" class="w-9 h-9 sm:w-10 sm:h-10 shrink-0 rounded-xl bg-primary-50 text-primary-600 border border-primary-200 flex items-center justify-center">
                        <iconify-icon icon="lucide:package-plus" class="text-lg sm:text-xl"></iconify-icon>
                    </span>
                    <div class="min-w-0 flex-1">
                        {{-- Khi chưa tạo kiện trong DB: cho phép gõ tên tùy chỉnh hoặc để trống để tự sinh --}}
                        <div id="pkgModalCreateNameWrap" class="hidden items-center gap-1.5">
                            <input type="text" id="pkgModalNewNameInput"
                                class="form-control form-control-sm rounded-lg text-sm font-bold py-1 px-2.5 border-neutral-300"
                                placeholder="Tên kiện (bỏ trống sẽ tự sinh)">
                            <button type="button" onclick="createEmptyDraftPackageFromModal()"
                                class="btn bg-neutral-100 hover:bg-neutral-200 text-neutral-700 border border-neutral-200 px-2.5 py-1 rounded-lg text-xs font-semibold shrink-0 whitespace-nowrap"
                                title="Tạo kiện trống ngay để quét sau">
                                Tạo nháp
                            </button>
                        </div>

                        {{-- Khi đã có kiện: hiển thị tên kiện + nút sửa tên tại chỗ --}}
                        <div id="pkgModalExistingTitleWrap" class="flex items-center gap-1.5 flex-wrap">
                            <h5 id="pkgModalTitle" class="text-sm sm:text-lg font-bold text-neutral-900 mb-0 truncate">Tạo kiện mới</h5>
                            <button type="button" id="pkgModalRenameBtn" onclick="togglePkgModalRename(true)"
                                class="hidden text-neutral-400 hover:text-primary-600 p-0.5 rounded transition-colors"
                                title="Đổi tên kiện">
                                <iconify-icon icon="lucide:pencil" class="text-sm"></iconify-icon>
                            </button>
                            <span id="pkgModalStatusBadge" class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold border bg-primary-50 text-primary-700 border-primary-200">Mới</span>
                            <span id="pkgModalCountBadge" class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold border bg-neutral-100 text-neutral-700 border-neutral-200">0/0</span>
                        </div>

                        {{-- Form sửa tên kiện tại chỗ --}}
                        <div id="pkgModalRenameWrap" class="hidden items-center gap-1.5 mt-1">
                            <input type="text" id="pkgModalRenameInput"
                                onkeydown="if (event.key === 'Enter') { event.preventDefault(); savePkgModalRename(); }"
                                class="form-control form-control-sm rounded-lg text-sm font-bold py-1 px-2 border-neutral-300 max-w-[220px]"
                                placeholder="Nhập tên kiện...">
                            <button type="button" onclick="savePkgModalRename()"
                                class="px-2.5 py-1 rounded-lg bg-primary-600 hover:bg-primary-700 text-white text-xs font-semibold">Lưu</button>
                            <button type="button" onclick="togglePkgModalRename(false)"
                                class="px-2 py-1 rounded-lg bg-neutral-200 hover:bg-neutral-300 text-neutral-700 text-xs font-semibold">Hủy</button>
                        </div>

                        <p id="pkgModalSubtitle" class="text-[11px] sm:text-xs text-neutral-500 mb-0 mt-0.5 truncate">Quét mã QR/Barcode linh kiện đầu tiên để tạo kiện và đóng gói ngay.</p>
                    </div>
                </div>
                <div class="flex items-center gap-1 shrink-0">
                    <a id="pkgModalFullPageLink" href="#" target="_self"
                        class="hidden text-neutral-400 hover:text-primary-600 p-1.5 rounded-lg hover:bg-neutral-100 transition-colors"
                        title="Mở trang chi tiết đầy đủ">
                        <iconify-icon icon="lucide:external-link" class="text-lg"></iconify-icon>
                    </a>
                    <button type="button" onclick="closePackagePackingModal()"
                        class="text-neutral-400 hover:text-neutral-700 text-2xl leading-none p-1 shrink-0">
                        <iconify-icon icon="lucide:x"></iconify-icon>
                    </button>
                </div>
            </div>

            {{-- Body --}}
            <div class="p-3 sm:p-5 flex-1 min-h-0 flex flex-col gap-3 overflow-hidden">
                {{-- Camera Scanner --}}
                <div id="pkgModalCameraWrap" class="hidden shrink-0 border border-neutral-200 rounded-xl overflow-hidden bg-black flex flex-col">
                    <div id="pkgModalReader" class="w-full max-h-[220px] sm:max-h-[280px] overflow-hidden"></div>
                    <div class="px-3 py-2 bg-neutral-900 flex items-center justify-between gap-2 text-xs text-white shrink-0">
                        <label class="inline-flex items-center gap-1.5 cursor-pointer select-none font-medium text-neutral-200 m-0">
                            <input type="checkbox" id="pkgModalContinuousToggle" checked class="rounded text-primary-500 focus:ring-primary-500">
                            <span>Quét liên tục</span>
                        </label>
                        <button type="button" onclick="stopPkgModalCamera()"
                            class="px-3 py-1 rounded-lg bg-neutral-700 hover:bg-neutral-600 text-white text-xs font-semibold">
                            Đóng Camera
                        </button>
                    </div>
                </div>

                {{-- Scan Input Form --}}
                <form id="pkgModalScanForm" onsubmit="submitPkgModalScan(event)" class="shrink-0 flex flex-col gap-2">
                    <div class="flex items-center gap-2">
                        <input type="text" id="pkgModalScanInput" autocomplete="off"
                            class="form-control rounded-xl text-center font-mono py-2.5 sm:py-2.5 text-sm border-neutral-300"
                            placeholder="Quét mã QR / Barcode linh kiện...">
                        <button type="button" onclick="togglePkgModalCamera()"
                            id="pkgModalCameraBtn"
                            class="w-11 h-11 shrink-0 rounded-xl bg-primary-600 hover:bg-primary-700 text-white flex items-center justify-center shadow-sm"
                            title="Bật / Tắt Camera">
                            <iconify-icon icon="lucide:camera" class="text-xl"></iconify-icon>
                        </button>
                        <button type="submit" id="pkgModalScanSubmitBtn"
                            class="h-11 px-3 sm:px-4 shrink-0 rounded-xl font-semibold bg-emerald-600 hover:bg-emerald-700 text-white flex items-center justify-center gap-1.5 text-xs sm:text-sm shadow-sm">
                            <iconify-icon icon="lucide:scan-line" class="text-base sm:text-lg"></iconify-icon>
                            <span>Thêm</span>
                        </button>
                    </div>
                </form>

                {{-- Alert --}}
                <div id="pkgModalAlert" class="hidden shrink-0 rounded-xl px-3 py-2 text-xs sm:text-sm font-semibold border"></div>

                {{-- Order summary & progress bar --}}
                <div id="pkgModalOrderSummary" class="hidden shrink-0 rounded-xl border border-primary-100 bg-primary-50/50 px-3 py-2.5"></div>

                {{-- Filter Tabs & Search inside popup --}}
                <div id="pkgModalFilterBar" class="hidden shrink-0 flex flex-wrap items-center justify-between gap-2">
                    <div class="inline-flex items-center bg-neutral-100 p-0.5 rounded-lg text-xs font-semibold">
                        <button type="button" data-filter="all" onclick="setPkgModalFilter('all')"
                            class="pkg-filter-tab px-2.5 py-1 rounded-md bg-white text-neutral-900 shadow-2xs">
                            Tất cả (<span id="pkgCountAll">0</span>)
                        </button>
                        <button type="button" data-filter="unscanned" onclick="setPkgModalFilter('unscanned')"
                            class="pkg-filter-tab px-2.5 py-1 rounded-md text-neutral-600 hover:text-neutral-900">
                            Chưa quét (<span id="pkgCountUnscanned">0</span>)
                        </button>
                        <button type="button" data-filter="scanned" onclick="setPkgModalFilter('scanned')"
                            class="pkg-filter-tab px-2.5 py-1 rounded-md text-neutral-600 hover:text-neutral-900">
                            Đã quét (<span id="pkgCountScanned">0</span>)
                        </button>
                    </div>
                    <div class="relative flex-1 min-w-[140px] max-w-[220px]">
                        <iconify-icon icon="lucide:search" class="absolute left-2.5 top-1/2 -translate-y-1/2 text-neutral-400 text-xs"></iconify-icon>
                        <input type="text" id="pkgModalItemSearch" oninput="renderPkgModalItems()"
                            class="form-control form-control-sm rounded-lg pl-7 pr-2 py-1 text-xs border-neutral-200"
                            placeholder="Lọc mã tấm / tên...">
                    </div>
                </div>

                {{-- Scrollable Item List --}}
                <div id="pkgModalBodyScroll" class="flex-1 min-h-[140px] overflow-y-auto space-y-2 pr-0.5">
                    <div class="text-center py-8 text-xs sm:text-sm text-neutral-400 border border-dashed border-neutral-200 rounded-xl px-4">
                        Quét mã QR / Barcode linh kiện để bắt đầu đóng gói.
                    </div>
                </div>
            </div>

            {{-- Footer --}}
            <div class="px-3 py-2.5 sm:px-6 sm:py-3.5 border-t border-neutral-200 bg-neutral-50 flex flex-wrap items-center justify-between gap-2 shrink-0">
                <div class="flex items-center gap-2">
                    <button type="button" id="pkgModalPrintBtn"
                        onclick="printCurrentPkgModalZebra(this, event)"
                        disabled
                        class="btn bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white border border-emerald-200 disabled:opacity-40 disabled:pointer-events-none px-3 sm:px-4 py-2 rounded-xl font-semibold text-xs sm:text-sm flex items-center gap-1.5 transition-colors">
                        <iconify-icon icon="lucide:printer" class="text-base"></iconify-icon>
                        <span>In tem Zebra</span>
                    </button>
                </div>
                <div class="flex items-center gap-2 ml-auto">
                    <button type="button" id="pkgModalReopenBtn"
                        onclick="reopenPkgModalPackage()"
                        class="hidden btn bg-cyan-50 hover:bg-cyan-600 text-cyan-700 hover:text-white border border-cyan-200 px-3 sm:px-4 py-2 rounded-xl font-semibold text-xs sm:text-sm flex items-center gap-1.5 transition-colors">
                        <iconify-icon icon="lucide:rotate-ccw" class="text-base"></iconify-icon>
                        <span>Mở lại</span>
                    </button>
                    <button type="button" id="pkgModalCompleteBtn"
                        onclick="completePkgModalPackage()"
                        class="hidden btn bg-success-600 hover:bg-success-700 text-white px-3.5 sm:px-5 py-2 rounded-xl font-semibold text-xs sm:text-sm flex items-center gap-1.5 shadow-sm transition-colors">
                        <iconify-icon icon="lucide:check-circle-2" class="text-base"></iconify-icon>
                        <span>Hoàn tất đóng gói</span>
                    </button>
                    <button type="button" onclick="closePackagePackingModal()"
                        class="btn bg-neutral-200 hover:bg-neutral-300 text-neutral-800 px-4 py-2 rounded-xl font-semibold text-xs sm:text-sm">
                        Đóng
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        const PACKING_PERMISSIONS = {{ \Illuminate\Support\Js::from(['canAdd' => $canAddPacking, 'canDelete' => $canDeletePacking, 'canComplete' => $canCompletePacking]) }};
        const PACKING_CSRF = @json(csrf_token());
        const PACKING_STORE_URL = @json(route('processes.packing.store'));

        let pkgModalState = {
            packageId: null,
            data: null,
            filter: 'all',
            hasChanges: false,
            submitting: false,
            loading: false,
        };
        let pkgModalQrCode = null;
        let pkgLastCamCode = '';
        let pkgLastCamAt = 0;
        let pkgCamCooldownUntil = 0;

        function sanitizePkgCode(code) {
            if (!code) return '';
            code = String(code).trim();
            if (code.includes('_')) {
                code = code.split('_')[0].trim();
            }
            return code;
        }

        function escPkgHtml(str) {
            return String(str ?? '').replace(/[&<>"']/g, s => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
            }[s]));
        }

        function playPkgBeep(ok = true) {
            try {
                const audioCtx = new (window.AudioContext || window.webkitAudioContext)();
                const osc = audioCtx.createOscillator();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(ok ? 880 : 300, audioCtx.currentTime);
                osc.connect(audioCtx.destination);
                osc.start();
                osc.stop(audioCtx.currentTime + (ok ? 0.1 : 0.22));
            } catch (e) {}
        }

        function showPkgModalAlert(message, isSuccess) {
            const box = document.getElementById('pkgModalAlert');
            if (!box) return;
            box.className = isSuccess
                ? 'shrink-0 rounded-xl px-3 py-2 text-xs sm:text-sm font-semibold border bg-emerald-50 border-emerald-200 text-emerald-800'
                : 'shrink-0 rounded-xl px-3 py-2 text-xs sm:text-sm font-semibold border bg-rose-50 border-rose-200 text-rose-800';
            box.textContent = message;
            box.classList.remove('hidden');
        }

        function hidePkgModalAlert() {
            document.getElementById('pkgModalAlert')?.classList.add('hidden');
        }

        function openPackageFromScanHistory(packageId) {
            const hadChanges = typeof scanOrderHasChanges !== 'undefined' && scanOrderHasChanges;
            if (typeof stopOrderCameraScan === 'function') stopOrderCameraScan();
            document.getElementById('scanOrderModal')?.classList.add('hidden');
            openPackagePackingModal(packageId, hadChanges);
        }

        async function openPackagePackingModal(packageId = null, carryOverChanges = false) {
            if (typeof stopOrderCameraScan === 'function') {
                stopOrderCameraScan();
            }
            stopPkgModalCamera();

            pkgModalState = {
                packageId: packageId,
                data: null,
                filter: 'all',
                hasChanges: Boolean(carryOverChanges),
                submitting: false,
                loading: false,
            };

            hidePkgModalAlert();
            togglePkgModalRename(false);
            const searchEl = document.getElementById('pkgModalItemSearch');
            if (searchEl) searchEl.value = '';
            const newNameEl = document.getElementById('pkgModalNewNameInput');
            if (newNameEl) newNameEl.value = '';
            const scanEl = document.getElementById('pkgModalScanInput');
            if (scanEl) scanEl.value = '';

            const modal = document.getElementById('packagePackingModal');
            modal?.classList.remove('hidden');

            if (!packageId) {
                renderPkgModalNewMode();
                return;
            }

            await loadPkgModalPackage(packageId);
        }

        function closePackagePackingModal() {
            stopPkgModalCamera();
            document.getElementById('packagePackingModal')?.classList.add('hidden');
            if (pkgModalState.hasChanges) {
                window.location.reload();
            }
        }

        function renderPkgModalNewMode() {
            document.getElementById('pkgModalCreateNameWrap')?.classList.remove('hidden');
            document.getElementById('pkgModalCreateNameWrap')?.classList.add('flex');
            document.getElementById('pkgModalExistingTitleWrap')?.classList.add('hidden');
            document.getElementById('pkgModalFullPageLink')?.classList.add('hidden');
            document.getElementById('pkgModalOrderSummary')?.classList.add('hidden');
            document.getElementById('pkgModalFilterBar')?.classList.add('hidden');

            const subtitle = document.getElementById('pkgModalSubtitle');
            if (subtitle) subtitle.textContent = 'Nhập tên kiện (nếu cần) hoặc quét ngay mã tấm đầu tiên để tạo kiện.';

            const scanForm = document.getElementById('pkgModalScanForm');
            if (scanForm) {
                scanForm.classList.toggle('hidden', !PACKING_PERMISSIONS.canAdd);
            }

            document.getElementById('pkgModalPrintBtn')?.setAttribute('disabled', 'disabled');
            document.getElementById('pkgModalCompleteBtn')?.classList.add('hidden');
            document.getElementById('pkgModalReopenBtn')?.classList.add('hidden');

            const scroll = document.getElementById('pkgModalBodyScroll');
            if (scroll) {
                scroll.innerHTML = `
                    <div class="text-center py-8 text-xs sm:text-sm text-neutral-400 border border-dashed border-neutral-200 rounded-xl px-4">
                        Kiện chưa được lưu. Quét mã QR / Barcode linh kiện bên trên để tự tạo kiện và thêm linh kiện ngay.
                    </div>
                `;
            }
        }

        async function loadPkgModalPackage(packageId) {
            pkgModalState.loading = true;
            const scroll = document.getElementById('pkgModalBodyScroll');
            if (scroll) {
                scroll.innerHTML = `
                    <div class="py-10 text-center text-neutral-400 text-xs sm:text-sm flex flex-col items-center gap-2">
                        <iconify-icon icon="lucide:loader-2" class="text-2xl animate-spin text-primary-600"></iconify-icon>
                        <span>Đang tải thông tin kiện...</span>
                    </div>
                `;
            }

            try {
                const res = await fetch(`/processes/packing/${packageId}`, {
                    headers: { 'Accept': 'application/json' },
                });
                const json = await res.json();
                if (!res.ok || !json.package) {
                    throw new Error(json.message || 'Không thể tải thông tin kiện.');
                }
                renderPkgModal(json.package);
            } catch (err) {
                showPkgModalAlert(err.message || 'Lỗi tải thông tin kiện.', false);
            } finally {
                pkgModalState.loading = false;
            }
        }

        function renderPkgModal(pkg) {
            pkgModalState.packageId = pkg.id;
            pkgModalState.data = pkg;

            const isCompleted = pkg.status === 'completed';
            const isDelivered = Boolean(pkg.delivered_at);
            const isDraft = !isCompleted;

            document.getElementById('pkgModalCreateNameWrap')?.classList.add('hidden');
            document.getElementById('pkgModalCreateNameWrap')?.classList.remove('flex');
            document.getElementById('pkgModalExistingTitleWrap')?.classList.remove('hidden');

            const titleEl = document.getElementById('pkgModalTitle');
            if (titleEl) titleEl.textContent = pkg.name;

            const renameBtn = document.getElementById('pkgModalRenameBtn');
            if (renameBtn) {
                renameBtn.classList.toggle('hidden', !PACKING_PERMISSIONS.canAdd || isDelivered);
            }

            const statusBadge = document.getElementById('pkgModalStatusBadge');
            if (statusBadge) {
                if (isCompleted) {
                    statusBadge.className = 'inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold border bg-emerald-50 text-emerald-700 border-emerald-200';
                    statusBadge.textContent = isDelivered ? 'Đã giao' : 'Đã hoàn tất';
                } else {
                    statusBadge.className = 'inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold border bg-amber-50 text-amber-700 border-amber-200';
                    statusBadge.textContent = 'Đang đóng gói';
                }
            }

            const countBadge = document.getElementById('pkgModalCountBadge');
            if (countBadge) {
                countBadge.textContent = `${pkg.packaged_count}/${pkg.total_count} tấm`;
            }

            const subtitle = document.getElementById('pkgModalSubtitle');
            if (subtitle) {
                subtitle.textContent = `Người đóng: ${pkg.packer_name} · Tạo lúc ${pkg.created_at_label}`;
            }

            const fullLink = document.getElementById('pkgModalFullPageLink');
            if (fullLink && pkg.urls?.show) {
                fullLink.href = pkg.urls.show;
                fullLink.classList.remove('hidden');
            }

            const scanForm = document.getElementById('pkgModalScanForm');
            if (scanForm) {
                const canScan = isDraft && PACKING_PERMISSIONS.canAdd;
                scanForm.classList.toggle('hidden', !canScan);
                if (!canScan) stopPkgModalCamera();
            }

            // Order summary strip
            const orderWrap = document.getElementById('pkgModalOrderSummary');
            if (orderWrap) {
                if (Array.isArray(pkg.orders_data) && pkg.orders_data.length > 0) {
                    const pct = pkg.total_count > 0 ? Math.round((pkg.packaged_count / pkg.total_count) * 100) : 0;
                    const ordersHtml = pkg.orders_data.map(o => `
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-white border border-primary-200 text-primary-700 text-xs font-bold">
                            ${escPkgHtml(o.order_code)}
                        </span>
                        <span class="text-xs font-semibold text-neutral-700 truncate">${escPkgHtml(o.customer_name || '')}</span>
                    `).join(' · ');
                    orderWrap.innerHTML = `
                        <div class="flex items-center justify-between gap-2 mb-1.5 flex-wrap">
                            <div class="flex items-center gap-1.5 min-w-0 flex-wrap">${ordersHtml}</div>
                            <span class="text-xs font-bold ${pct === 100 ? 'text-emerald-700' : 'text-primary-700'} shrink-0">${pct}% (${pkg.packaged_count}/${pkg.total_count})</span>
                        </div>
                        <div class="w-full h-1.5 bg-primary-100 rounded-full overflow-hidden">
                            <div class="h-full ${pct === 100 ? 'bg-emerald-500' : 'bg-primary-600'} transition-all duration-300" style="width: ${pct}%"></div>
                        </div>
                    `;
                    orderWrap.classList.remove('hidden');
                } else {
                    orderWrap.classList.add('hidden');
                }
            }

            // Filter counts & tabs visibility
            const items = Array.isArray(pkg.items) ? pkg.items : [];
            const filterBar = document.getElementById('pkgModalFilterBar');
            if (filterBar) {
                filterBar.classList.toggle('hidden', items.length === 0);
            }
            const scannedItemsCount = items.filter(i => i.is_packaged).length;
            const unscannedItemsCount = items.length - scannedItemsCount;
            const cAll = document.getElementById('pkgCountAll');
            const cUn = document.getElementById('pkgCountUnscanned');
            const cSc = document.getElementById('pkgCountScanned');
            if (cAll) cAll.textContent = items.length;
            if (cUn) cUn.textContent = unscannedItemsCount;
            if (cSc) cSc.textContent = scannedItemsCount;

            // Footer buttons
            document.getElementById('pkgModalPrintBtn')?.removeAttribute('disabled');

            const completeBtn = document.getElementById('pkgModalCompleteBtn');
            if (completeBtn) {
                const showComplete = isDraft && PACKING_PERMISSIONS.canComplete && pkg.packaged_count > 0;
                completeBtn.classList.toggle('hidden', !showComplete);
            }

            const reopenBtn = document.getElementById('pkgModalReopenBtn');
            if (reopenBtn) {
                const showReopen = isCompleted && !isDelivered && PACKING_PERMISSIONS.canAdd;
                reopenBtn.classList.toggle('hidden', !showReopen);
            }

            setPkgModalFilter(pkgModalState.filter, false);
            renderPkgModalItems();
        }

        function setPkgModalFilter(filter, shouldRender = true) {
            pkgModalState.filter = filter;
            document.querySelectorAll('.pkg-filter-tab').forEach(btn => {
                const active = btn.dataset.filter === filter;
                btn.className = active
                    ? 'pkg-filter-tab px-2.5 py-1 rounded-md bg-white text-neutral-900 shadow-2xs'
                    : 'pkg-filter-tab px-2.5 py-1 rounded-md text-neutral-600 hover:text-neutral-900';
            });
            if (shouldRender) renderPkgModalItems();
        }

        function renderPkgModalItems() {
            const scroll = document.getElementById('pkgModalBodyScroll');
            const pkg = pkgModalState.data;
            if (!scroll || !pkg) return;

            const items = Array.isArray(pkg.items) ? pkg.items : [];
            if (items.length === 0) {
                scroll.innerHTML = `
                    <div class="text-center py-8 text-xs sm:text-sm text-neutral-400 border border-dashed border-neutral-200 rounded-xl px-4">
                        Kiện chưa có linh kiện nào. Quét mã QR / Barcode bên trên để thêm vào kiện.
                    </div>
                `;
                return;
            }

            const q = (document.getElementById('pkgModalItemSearch')?.value || '').trim().toLowerCase();
            const filtered = items.filter(it => {
                if (pkgModalState.filter === 'scanned' && !it.is_packaged) return false;
                if (pkgModalState.filter === 'unscanned' && it.is_packaged) return false;
                if (q) {
                    const hay = `${it.product_code} ${it.product_name} ${it.dimension} ${it.order_code}`.toLowerCase();
                    if (!hay.includes(q)) return false;
                }
                return true;
            });

            if (filtered.length === 0) {
                scroll.innerHTML = `
                    <div class="text-center py-8 text-xs text-neutral-400 border border-dashed border-neutral-200 rounded-xl">
                        Không có linh kiện phù hợp bộ lọc.
                    </div>
                `;
                return;
            }

            const isDraft = pkg.status !== 'completed';
            scroll.innerHTML = filtered.map(it => {
                if (it.is_packaged) {
                    return `
                        <div class="p-2.5 sm:p-3 rounded-xl border border-emerald-200 bg-emerald-50/40 flex items-center justify-between gap-2 text-xs">
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-700 font-bold border border-emerald-200 text-[11px]">Đã quét</span>
                                    <span class="font-mono font-bold text-neutral-900">${escPkgHtml(it.product_code)}</span>
                                    ${it.dimension && it.dimension !== '—' ? `<span class="text-neutral-500 font-medium">${escPkgHtml(it.dimension)}</span>` : ''}
                                </div>
                                <div class="text-neutral-600 truncate mt-0.5">${escPkgHtml(it.product_name)}</div>
                            </div>
                            ${isDraft && PACKING_PERMISSIONS.canDelete ? `
                                <button type="button" onclick="deletePkgModalItem('${escPkgHtml(it.delete_url)}')"
                                    class="w-8 h-8 shrink-0 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-600 hover:text-white border border-rose-200 inline-flex items-center justify-center transition-colors"
                                    title="Xóa khỏi kiện">
                                    <iconify-icon icon="lucide:trash-2" class="text-sm"></iconify-icon>
                                </button>
                            ` : ''}
                        </div>
                    `;
                }

                return `
                    <div class="p-2.5 sm:p-3 rounded-xl border border-neutral-200 bg-white flex items-center justify-between gap-2 text-xs">
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-700 font-bold border border-amber-200 text-[11px]">Chưa quét</span>
                                <span class="font-mono font-bold text-neutral-800">${escPkgHtml(it.product_code)}</span>
                                ${it.dimension && it.dimension !== '—' ? `<span class="text-neutral-500 font-medium">${escPkgHtml(it.dimension)}</span>` : ''}
                            </div>
                            <div class="text-neutral-500 truncate mt-0.5">${escPkgHtml(it.product_name)}</div>
                        </div>
                        ${isDraft && PACKING_PERMISSIONS.canAdd ? `
                            <button type="button" onclick="packItemCodeDirectly('${escPkgHtml(it.product_code)}')"
                                class="px-2.5 py-1.5 shrink-0 rounded-lg bg-primary-50 hover:bg-primary-600 text-primary-700 hover:text-white border border-primary-200 font-semibold transition-colors">
                                + Đóng gói
                            </button>
                        ` : ''}
                    </div>
                `;
            }).join('');
        }

        async function createPackageJsonIfNeeded() {
            if (pkgModalState.packageId) return pkgModalState.packageId;
            const nameVal = document.getElementById('pkgModalNewNameInput')?.value?.trim() || '';
            const res = await fetch(PACKING_STORE_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': PACKING_CSRF,
                },
                body: JSON.stringify(nameVal ? { name: nameVal } : {}),
            });
            const json = await res.json();
            if (!res.ok || !json.package) {
                throw new Error(json.message || 'Không thể tạo kiện mới.');
            }
            pkgModalState.packageId = json.package.id;
            pkgModalState.data = json.package;
            pkgModalState.hasChanges = true;
            return json.package.id;
        }

        async function createEmptyDraftPackageFromModal() {
            if (pkgModalState.submitting) return;
            pkgModalState.submitting = true;
            try {
                await createPackageJsonIfNeeded();
                renderPkgModal(pkgModalState.data);
                showPkgModalAlert(`Đã tạo kiện ${pkgModalState.data.name}.`, true);
            } catch (err) {
                showPkgModalAlert(err.message || 'Không thể tạo kiện.', false);
            } finally {
                pkgModalState.submitting = false;
            }
        }

        function packItemCodeDirectly(code) {
            const input = document.getElementById('pkgModalScanInput');
            if (input) input.value = code;
            submitPkgModalScan();
        }

        async function submitPkgModalScan(e) {
            if (e) e.preventDefault();
            const input = document.getElementById('pkgModalScanInput');
            const btn = document.getElementById('pkgModalScanSubmitBtn');
            if (!input || pkgModalState.submitting) return;

            const code = sanitizePkgCode(input.value);
            if (!code) return;

            pkgModalState.submitting = true;
            const origHtml = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = `<iconify-icon icon="lucide:loader-2" class="text-base animate-spin"></iconify-icon>`;
            }

            try {
                const pkgId = await createPackageJsonIfNeeded();
                const res = await fetch(`/processes/packing/${pkgId}/items`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': PACKING_CSRF,
                    },
                    body: JSON.stringify({ product_code: code }),
                });
                const json = await res.json();
                if (!res.ok) {
                    if (pkgModalState.data) renderPkgModal(pkgModalState.data);
                    throw new Error(json.message || 'Không thể thêm linh kiện.');
                }

                pkgModalState.hasChanges = true;
                playPkgBeep(true);
                showPkgModalAlert(`${json.message} (${code})`, true);
                if (json.package) {
                    renderPkgModal(json.package);
                }
                input.value = '';
            } catch (err) {
                playPkgBeep(false);
                showPkgModalAlert(err.message || 'Không thể thêm linh kiện.', false);
            } finally {
                pkgModalState.submitting = false;
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = origHtml;
                }
            }
        }

        async function deletePkgModalItem(deleteUrl) {
            if (!confirm('Xóa linh kiện này khỏi kiện?')) return;
            try {
                const res = await fetch(deleteUrl, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': PACKING_CSRF,
                    },
                });
                const json = await res.json();
                if (!res.ok) throw new Error(json.message || 'Không thể xóa linh kiện.');

                pkgModalState.hasChanges = true;
                showPkgModalAlert(json.message || 'Đã xóa linh kiện.', true);
                if (json.package) renderPkgModal(json.package);
            } catch (err) {
                showPkgModalAlert(err.message || 'Không thể xóa linh kiện.', false);
            }
        }

        function togglePkgModalRename(show) {
            const titleWrap = document.getElementById('pkgModalExistingTitleWrap');
            const renameWrap = document.getElementById('pkgModalRenameWrap');
            const input = document.getElementById('pkgModalRenameInput');
            if (!titleWrap || !renameWrap) return;
            if (show && pkgModalState.data) {
                titleWrap.classList.add('hidden');
                renameWrap.classList.remove('hidden');
                renameWrap.classList.add('flex');
                if (input) {
                    input.value = pkgModalState.data.name || '';
                    setTimeout(() => input.focus(), 50);
                }
            } else {
                renameWrap.classList.add('hidden');
                renameWrap.classList.remove('flex');
                if (pkgModalState.data) titleWrap.classList.remove('hidden');
            }
        }

        async function savePkgModalRename() {
            const input = document.getElementById('pkgModalRenameInput');
            const newName = input?.value?.trim() || '';
            if (!newName || !pkgModalState.packageId) return;

            try {
                const res = await fetch(`/processes/packing/${pkgModalState.packageId}`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': PACKING_CSRF,
                    },
                    body: JSON.stringify({ name: newName }),
                });
                const json = await res.json();
                if (!res.ok) throw new Error(json.message || 'Không thể đổi tên kiện.');

                pkgModalState.hasChanges = true;
                togglePkgModalRename(false);
                if (json.package) renderPkgModal(json.package);
                showPkgModalAlert(json.message || 'Cập nhật tên kiện thành công.', true);
            } catch (err) {
                showPkgModalAlert(err.message || 'Không thể đổi tên kiện.', false);
            }
        }

        async function completePkgModalPackage() {
            const pkg = pkgModalState.data;
            if (!pkg) return;
            const remaining = Math.max(0, (pkg.total_count || 0) - (pkg.packaged_count || 0));
            const msg = remaining > 0
                ? `Kiện còn ${remaining} linh kiện chưa quét. Bạn có chắc muốn hoàn tất đóng gói?`
                : 'Xác nhận hoàn tất đóng gói kiện này?';
            if (!confirm(msg)) return;

            try {
                const res = await fetch(pkg.urls.complete, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': PACKING_CSRF,
                    },
                });
                const json = await res.json();
                if (!res.ok) throw new Error(json.message || 'Không thể hoàn tất kiện.');

                pkgModalState.hasChanges = true;
                if (json.package) renderPkgModal(json.package);
                showPkgModalAlert(json.message || 'Hoàn tất đóng gói thành công.', true);
            } catch (err) {
                showPkgModalAlert(err.message || 'Không thể hoàn tất kiện.', false);
            }
        }

        async function reopenPkgModalPackage() {
            const pkg = pkgModalState.data;
            if (!pkg) return;
            if (!confirm('Mở lại kiện để tiếp tục đóng gói hoặc chỉnh sửa linh kiện?')) return;

            try {
                const res = await fetch(pkg.urls.reopen, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': PACKING_CSRF,
                    },
                });
                const json = await res.json();
                if (!res.ok) throw new Error(json.message || 'Không thể mở lại kiện.');

                pkgModalState.hasChanges = true;
                if (json.package) renderPkgModal(json.package);
                showPkgModalAlert(json.message || 'Đã mở lại kiện.', true);
            } catch (err) {
                showPkgModalAlert(err.message || 'Không thể mở lại kiện.', false);
            }
        }

        function printCurrentPkgModalZebra(btn, event) {
            if (!pkgModalState.packageId || typeof ZebraPacking === 'undefined') return;
            ZebraPacking.quickPrint(pkgModalState.packageId, btn, event);
        }

        async function quickCompletePackage(packageId, doneCount, totalCount, btn) {
            const remaining = Math.max(0, totalCount - doneCount);
            const msg = remaining > 0
                ? `Kiện còn ${remaining} linh kiện chưa quét. Bạn có chắc muốn hoàn tất đóng gói?`
                : 'Xác nhận hoàn tất đóng gói kiện này?';
            if (!confirm(msg)) return;

            if (btn) btn.disabled = true;
            try {
                const res = await fetch(`/processes/packing/${packageId}/complete`, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': PACKING_CSRF,
                    },
                });
                const json = await res.json();
                if (!res.ok) throw new Error(json.message || 'Không thể hoàn tất kiện.');
                window.location.reload();
            } catch (err) {
                alert(err.message || 'Không thể hoàn tất kiện.');
                if (btn) btn.disabled = false;
            }
        }

        function togglePkgModalCamera() {
            const wrap = document.getElementById('pkgModalCameraWrap');
            if (pkgModalQrCode && pkgModalQrCode.isScanning) {
                stopPkgModalCamera();
            } else if (wrap && !wrap.classList.contains('hidden')) {
                stopPkgModalCamera();
            } else {
                startPkgModalCamera();
            }
        }

        function startPkgModalCamera() {
            const wrap = document.getElementById('pkgModalCameraWrap');
            const readerEl = document.getElementById('pkgModalReader');
            if (!wrap || !readerEl || typeof Html5Qrcode === 'undefined') {
                showPkgModalAlert('Trình duyệt chưa tải được thư viện Camera.', false);
                return;
            }
            document.getElementById('pkgModalScanInput')?.blur();
            if (pkgModalQrCode && pkgModalQrCode.isScanning) return;

            wrap.classList.remove('hidden');
            readerEl.innerHTML = '';
            pkgModalQrCode = new Html5Qrcode('pkgModalReader');
            pkgModalQrCode.start(
                { facingMode: 'environment' },
                {
                    fps: 10,
                    qrbox: (vw, vh) => {
                        const edge = Math.min(vw, vh);
                        const size = Math.max(150, Math.min(220, Math.floor(edge * 0.72)));
                        return { width: size, height: size };
                    }
                },
                (decodedText) => {
                    const cleaned = sanitizePkgCode(decodedText);
                    if (!cleaned) return;
                    const now = Date.now();
                    if (pkgModalState.submitting || now < pkgCamCooldownUntil) return;
                    if (cleaned === pkgLastCamCode && (now - pkgLastCamAt) < 2500) return;

                    pkgLastCamCode = cleaned;
                    pkgLastCamAt = now;
                    pkgCamCooldownUntil = now + 1500;

                    const input = document.getElementById('pkgModalScanInput');
                    if (input) input.value = cleaned;

                    const isContinuous = document.getElementById('pkgModalContinuousToggle')?.checked ?? true;
                    if (!isContinuous) stopPkgModalCamera();
                    submitPkgModalScan();
                },
                () => {}
            ).catch((err) => {
                showPkgModalAlert('Không thể mở camera: ' + err, false);
                stopPkgModalCamera();
            });
        }

        function stopPkgModalCamera() {
            const wrap = document.getElementById('pkgModalCameraWrap');
            const finish = () => {
                try { pkgModalQrCode?.clear(); } catch (e) {}
                wrap?.classList.add('hidden');
            };
            if (pkgModalQrCode && pkgModalQrCode.isScanning) {
                pkgModalQrCode.stop().catch(() => {}).finally(finish);
            } else {
                finish();
            }
        }
    </script>

@php
    $script = '
    <script src="https://unpkg.com/html5-qrcode"></script>
    <script src="' . asset('assets/js/qrcode.js') . '"></script>
    <script src="' . asset('assets/js/zebra-packing-label.js') . '?v=' . filemtime(public_path('assets/js/zebra-packing-label.js')) . '"></script>
    ';
@endphp

@endsection
