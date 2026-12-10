@extends('layout.layout')

@php
    $title = 'Đóng gói';
    $subTitle = 'Quy trình';
    $currentUser = auth()->user();
    $canDeletePacking = $currentUser?->can('delete packing') ?? false;
    $canAddPacking = $currentUser?->can('add packing') ?? false;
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
        #scanOrderReader video {
            width: 100% !important;
            max-height: 240px !important;
            object-fit: cover !important;
        }
        @media (min-width: 640px) {
            #scanOrderReader video {
                max-height: 300px !important;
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
            @can('add packing')
                <button type="button"
                    onclick="openScanOrderModal()"
                    class="btn bg-emerald-600 hover:bg-emerald-700 text-white px-3 sm:px-5 py-2 sm:py-2.5 rounded-xl sm:rounded-lg flex-1 sm:flex-initial flex items-center justify-center gap-1.5 sm:gap-2 font-semibold text-xs sm:text-sm shadow-sm transition-colors whitespace-nowrap"
                    title="Quét nhanh linh kiện để tự động gom cùng đơn hàng vào 1 kiện">
                    <iconify-icon icon="lucide:qr-code" class="text-base sm:text-xl"></iconify-icon>
                    <span>Quét đơn</span>
                </button>
                <form method="POST" action="{{ route('processes.packing.store') }}" class="flex-1 sm:flex-initial inline-flex m-0">
                    @csrf
                    <button type="submit"
                        class="packing-page__create-package-button btn bg-primary-600 hover:bg-primary-700 text-white w-full sm:w-auto px-3 sm:px-5 py-2 sm:py-2.5 rounded-xl sm:rounded-lg flex items-center justify-center gap-1.5 sm:gap-2 font-semibold text-xs sm:text-sm shadow-sm whitespace-nowrap">
                        <iconify-icon icon="lucide:plus" class="packing-page__create-package-icon text-base sm:text-xl"></iconify-icon>
                        <span class="packing-page__create-package-label">Tạo kiện mới</span>
                    </button>
                </form>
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
            <div class="packing-page__draft-card-header card-header bg-white border-b border-neutral-200 px-3.5 py-2.5 sm:px-6 sm:py-4 flex items-center justify-between gap-2 sm:gap-3">
                <div class="packing-page__draft-title-group flex items-center gap-2">
                    <span class="packing-page__draft-status-dot w-3.5 h-3.5 sm:w-4 sm:h-4 rounded-full bg-warning-400 border-4 border-warning-100"></span>
                    <h6 class="packing-page__draft-title text-sm sm:text-lg font-bold mb-0 text-neutral-900">Đang đóng gói ({{ $draftPackages->total() }})</h6>
                </div>
                <!-- Chọn số lượng hiển thị cho bảng đang đóng gói -->
                <div class="flex items-center gap-3">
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

            <div class="packing-page__draft-card-body card-body">
                <div class="packing-page__draft-table-wrap table-responsive">
                    <table class="packing-page__draft-table table basic-border-table mb-0">
                        <thead class="packing-page__draft-thead">
                            <tr class="packing-page__draft-head-row">
                                <th scope="col" class="packing-page__draft-head-cell col-order-code border-r border-neutral-200 last:border-r-0">Mã đơn</th>
                                <th scope="col" class="packing-page__draft-head-cell packing-page__draft-head-cell--name border-r border-neutral-200 last:border-r-0">Tên kiện</th>
                                <th scope="col" class="packing-page__draft-head-cell packing-page__draft-head-cell--packer border-r border-neutral-200 last:border-r-0">Người đóng gói</th>
                                <th scope="col" class="packing-page__draft-head-cell packing-page__draft-head-cell--created-at border-r border-neutral-200 last:border-r-0">Thời gian tạo</th>
                                <th scope="col" class="packing-page__draft-head-cell packing-page__draft-head-cell--count border-r border-neutral-200 last:border-r-0 text-center">Số linh kiện</th>
                                <th scope="col" class="packing-page__draft-head-cell packing-page__draft-head-cell--action border-r border-neutral-200 last:border-r-0 text-end">Hành động</th>
                            </tr>
                        </thead>
                        <tbody class="packing-page__draft-tbody">
                            @forelse($draftPackages as $package)
                                <tr class="packing-page__draft-row cursor-pointer hover:bg-neutral-50" onclick="window.location='{{ route('processes.packing.show', $package) }}'">
                                    <td class="packing-page__draft-cell col-order-code border-r border-neutral-200 last:border-r-0">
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
                                    <td class="packing-page__draft-cell packing-page__draft-cell--count border-r border-neutral-200 last:border-r-0 text-center font-semibold text-secondary-light">{{ $package->items_count }}</td>
                                    <td class="packing-page__draft-cell packing-page__draft-cell--action border-r border-neutral-200 last:border-r-0 text-end">
                                        <div class="flex items-center justify-end gap-1.5" onclick="event.stopPropagation()">
                                            <!-- Nút Vào đóng gói tiếp / Quét linh kiện -->
                                            <a href="{{ route('processes.packing.show', $package) }}"
                                                class="w-8 h-8 rounded-lg bg-primary-50 text-primary-600 border border-primary-100 hover:bg-primary-600 hover:text-white hover:border-primary-600 transition-colors inline-flex items-center justify-center shadow-sm"
                                                title="Đóng gói tiếp / Quét linh kiện">
                                                <iconify-icon icon="lucide:package-open" class="text-base"></iconify-icon>
                                            </a>

                                            <!-- Nút In tem kiện Zebra -->
                                            <button type="button"
                                                onclick="ZebraPacking.quickPrint({{ $package->id }}, this, event)"
                                                class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 border border-emerald-100 hover:bg-emerald-600 hover:text-white hover:border-emerald-600 transition-colors inline-flex items-center justify-center shadow-sm"
                                                title="In ngay tem kiện Zebra (Bấm để in luôn · Giữ Shift để xem trước)">
                                                <iconify-icon icon="lucide:printer" class="text-base"></iconify-icon>
                                            </button>

                                            <!-- Nút Sửa tên kiện -->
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
                                    <td colspan="6" class="packing-page__draft-empty-cell px-6 py-14 text-center text-neutral-400">Không có kiện nào đang đóng gói.</td>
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
                <div class="flex items-center gap-3">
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

            <div class="packing-page__completed-card-body card-body">
                <div class="packing-page__completed-table-wrap table-responsive">
                    <table class="packing-page__completed-table table basic-border-table mb-0">
                        <thead class="packing-page__completed-thead">
                            <tr class="packing-page__completed-head-row">
                                <th scope="col" class="packing-page__completed-head-cell col-order-code border-r border-neutral-200 last:border-r-0">Mã đơn</th>
                                <th scope="col" class="packing-page__completed-head-cell packing-page__completed-head-cell--name border-r border-neutral-200 last:border-r-0">Tên kiện</th>
                                <th scope="col" class="packing-page__completed-head-cell packing-page__completed-head-cell--packer border-r border-neutral-200 last:border-r-0">Người đóng gói</th>
                                <th scope="col" class="packing-page__completed-head-cell packing-page__completed-head-cell--created-at border-r border-neutral-200 last:border-r-0">Thời gian tạo</th>
                                <th scope="col" class="packing-page__completed-head-cell packing-page__completed-head-cell--count border-r border-neutral-200 last:border-r-0 text-center">Số linh kiện</th>
                                <th scope="col" class="packing-page__completed-head-cell packing-page__completed-head-cell--action border-r border-neutral-200 last:border-r-0 text-end">Hành động</th>
                            </tr>
                        </thead>
                        <tbody class="packing-page__completed-tbody">
                            @forelse($completedPackages as $package)
                                <tr class="packing-page__completed-row cursor-pointer hover:bg-neutral-50" onclick="window.location='{{ route('processes.packing.show', $package) }}'">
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
                                            <a href="{{ route('processes.packing.show', $package) }}"
                                                class="packing-page__completed-view-button w-8 h-8 rounded-lg bg-primary-50 text-primary-600 border border-primary-100 hover:bg-primary-600 hover:text-white hover:border-primary-600 transition-colors inline-flex items-center justify-center shadow-sm"
                                                title="Xem chi tiết kiện">
                                                <iconify-icon icon="lucide:eye" class="packing-page__completed-view-icon text-base"></iconify-icon>
                                            </a>

                                            <!-- Nút In tem kiện Zebra -->
                                            <button type="button"
                                                onclick="ZebraPacking.quickPrint({{ $package->id }}, this, event)"
                                                class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 border border-emerald-100 hover:bg-emerald-600 hover:text-white hover:border-emerald-600 transition-colors inline-flex items-center justify-center shadow-sm"
                                                title="In ngay tem kiện Zebra (Bấm để in luôn · Giữ Shift để xem trước)">
                                                <iconify-icon icon="lucide:printer" class="text-base"></iconify-icon>
                                            </button>

                                            @if(!$package->delivered_at)
                                                <!-- Nút Sửa tên kiện -->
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
                                    <td colspan="6" class="packing-page__completed-empty-cell px-6 py-14 text-center text-neutral-400">Không có kiện nào đã hoàn tất.</td>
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
                        <a href="${escScanHtml(res.package_url)}"
                            class="px-2.5 py-1.5 rounded-lg bg-primary-50 hover:bg-primary-600 text-primary-700 hover:text-white border border-primary-200 font-semibold transition-colors">
                            Mở kiện
                        </a>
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

@php
    $script = '
    <script src="https://unpkg.com/html5-qrcode"></script>
    <script src="' . asset('assets/js/qrcode.js') . '"></script>
    <script src="' . asset('assets/js/zebra-packing-label.js') . '?v=' . filemtime(public_path('assets/js/zebra-packing-label.js')) . '"></script>
    ';
@endphp

@endsection
