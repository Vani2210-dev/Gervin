@extends('layout.layout')

@php
    $title = 'Đóng gói';
    $subTitle = 'Quy trình';
    $currentUser = auth()->user();
    $canDeletePacking = $currentUser?->can('delete packing') ?? false;
    $canAddPacking = $currentUser?->can('add packing') ?? false;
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
    </style>

    <div class="-mt-4 mb-6">
        <p class="text-sm text-neutral-500 dark:text-neutral-400">Theo dõi các kiện đang đóng gói, tạo kiện mới và xem nhanh trạng thái hoàn tất.</p>
    </div>


    <div class="packing-page__toolbar mb-6 flex w-full flex-col md:flex-row items-start md:items-center justify-between gap-4">
        {{-- Bộ lọc ngày tháng chung --}}
        <div>
            <x-date-filter :action="route('processes.packing')" />
        </div>

        <div class="packing-page__toolbar-actions flex w-auto flex-wrap items-center justify-end gap-3">
            <button type="button"
                onclick="ZebraPacking.openSettingsModal()"
                class="btn bg-white hover:bg-neutral-50 text-neutral-700 border border-neutral-200 px-4 py-2.5 rounded-lg flex items-center justify-center gap-2 font-semibold shadow-sm transition-colors"
                title="Cài đặt & kiểm tra máy in Zebra ZT411">
                <iconify-icon icon="lucide:printer" class="text-lg text-emerald-600"></iconify-icon>
                <span class="text-sm font-semibold">Máy in Zebra</span>
                <span id="packingPrinterStatusDot" class="w-2.5 h-2.5 rounded-full bg-amber-400 inline-block shadow-sm"></span>
            </button>
            <div class="packing-page__current-user bg-white border border-neutral-200 rounded-lg shadow-sm px-5 py-2.5 flex items-center gap-3">
                <iconify-icon icon="lucide:user" class="packing-page__current-user-icon text-lg text-secondary-light"></iconify-icon>
                <span class="packing-page__current-user-name font-semibold text-neutral-900">{{ $currentUser?->name ?? 'Người đóng gói' }}</span>
            </div>
            @can('add packing')
                <form method="POST" action="{{ route('processes.packing.store') }}" class="inline-block m-0">
                    @csrf
                    <button type="submit"
                        class="packing-page__create-package-button btn bg-primary-600 hover:bg-primary-700 text-white px-5 py-2.5 rounded-lg flex items-center justify-center gap-2 font-semibold shadow-sm">
                        <iconify-icon icon="lucide:plus" class="packing-page__create-package-icon text-xl"></iconify-icon>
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
            <div class="packing-page__draft-card-header card-header bg-white border-b border-neutral-200 px-6 py-4 flex items-center justify-between gap-3">
                <div class="packing-page__draft-title-group flex items-center gap-2">
                    <span class="packing-page__draft-status-dot w-4 h-4 rounded-full bg-warning-400 border-4 border-warning-100"></span>
                    <h6 class="packing-page__draft-title text-lg font-bold mb-0 text-neutral-900">Đang đóng gói ({{ $draftPackages->total() }})</h6>
                </div>
                <!-- Chọn số lượng hiển thị cho bảng đang đóng gói -->
                <div class="flex items-center gap-3">
                    <span class="text-sm font-medium text-secondary-light mb-0">Hiển thị</span>
                    <form method="GET" action="{{ route('processes.packing') }}" id="draftPerPageForm">
                        @if(request()->has('completed_page'))
                            <input type="hidden" name="completed_page" value="{{ request()->input('completed_page') }}">
                        @endif
                        @if(request()->has('completed_per_page'))
                            <input type="hidden" name="completed_per_page" value="{{ request()->input('completed_per_page') }}">
                        @endif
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
                                <th scope="col" class="packing-page__draft-head-cell col-package-code border-r border-neutral-200 last:border-r-0">Mã kiện</th>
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
                                    <!-- Cột mã kiện ở danh sách đang đóng gói -->
                                    <td class="packing-page__draft-cell col-package-code border-r border-neutral-200 last:border-r-0">
                                        <span class="inline-flex items-center rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-1.5 font-mono text-xs font-semibold text-neutral-800">
                                             {{ $package->id }}
                                        </span>
                                    </td>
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
                                    <td colspan="7" class="packing-page__draft-empty-cell px-6 py-14 text-center text-neutral-400">Không có kiện nào đang đóng gói.</td>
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
            <div class="packing-page__completed-card-header card-header bg-white border-b border-neutral-200 px-6 py-4 flex items-center justify-between gap-3">
                <div class="packing-page__completed-title-group flex items-center gap-2">
                    <span class="packing-page__completed-status-dot w-4 h-4 rounded-full bg-success-500"></span>
                    <h6 class="packing-page__completed-title text-lg font-bold mb-0 text-neutral-900">Đã hoàn tất ({{ $completedPackages->total() }})</h6>
                </div>
                <!-- Chọn số lượng hiển thị cho bảng đã hoàn tất -->
                <div class="flex items-center gap-3">
                    <span class="text-sm font-medium text-secondary-light mb-0">Hiển thị</span>
                    <form method="GET" action="{{ route('processes.packing') }}" id="completedPerPageForm">
                        @if(request()->has('draft_page'))
                            <input type="hidden" name="draft_page" value="{{ request()->input('draft_page') }}">
                        @endif
                        @if(request()->has('draft_per_page'))
                            <input type="hidden" name="draft_per_page" value="{{ request()->input('draft_per_page') }}">
                        @endif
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
                                <th scope="col" class="packing-page__completed-head-cell col-package-code border-r border-neutral-200 last:border-r-0">Mã kiện</th>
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
                                    <!-- Cột mã kiện ở danh sách đã hoàn tất -->
                                    <td class="packing-page__completed-cell col-package-code border-r border-neutral-200 last:border-r-0">
                                        <span class="inline-flex items-center rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-1.5 font-mono text-xs font-semibold text-neutral-800">
                                            {{ $package->id }}
                                        </span>
                                    </td>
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

                                            @if(!$package->dispatched_at)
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
                                    <td colspan="7" class="packing-page__completed-empty-cell px-6 py-14 text-center text-neutral-400">Không có kiện nào đã hoàn tất.</td>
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

        <script>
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
        </script>

        
    @endcan

@php
    $script = '
    <script src="' . asset('assets/js/qrcode.js') . '"></script>
    <script src="' . asset('assets/js/zebra-packing-label.js') . '?v=' . filemtime(public_path('assets/js/zebra-packing-label.js')) . '"></script>
    ';
@endphp

@endsection
