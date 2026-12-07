@extends('layout.layout')

@php
    $title = "Chi tiết đóng gói";
    $subTitle = 'Đóng gói';
    $currentUser = auth()->user();
    $isCompleted = $package->status === 'completed';
    $canAddPacking = $currentUser?->can('add packing') ?? false;
    $canDeletePacking = $currentUser?->can('delete packing') ?? false;
    $canCompletePacking = $currentUser?->can('complete packing') ?? false;
    $showScanCard = ! $isCompleted && $canAddPacking;
    $showDeleteColumn = ! $isCompleted && $canDeletePacking;
    $showCompleteButton = ! $isCompleted && $canCompletePacking;
@endphp

@section('content')
    <script>
        window.zebraPackageData = @json($zebraPrintData);
    </script>
    <style>
        #packingSubmitBtn:disabled {
            opacity: 0.45 !important;
            cursor: not-allowed !important;
            pointer-events: none !important;
            transform: none !important;
            box-shadow: none !important;
        }

        @media (max-width: 767.98px) {
            .packing-package-page__actions {
                display: grid !important;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 8px;
                width: 100%;
            }

            .packing-package-page__actions > form {
                display: block;
                width: 100%;
                margin: 0;
            }

            .packing-package-page__actions .btn {
                width: 100%;
                min-height: 42px;
                padding: 8px 10px !important;
                justify-content: center;
                align-items: center;
                gap: 6px;
                font-size: 13px;
                line-height: 1.25;
                white-space: nowrap;
            }

            .packing-package-page__actions > .packing-package-page__action-primary,
            .packing-package-page__actions > :nth-child(odd):last-child,
            .packing-package-page__actions > :nth-child(odd):has(+ .packing-package-page__action-primary) {
                grid-column: 1 / -1;
            }

            .packing-package-page__actions > .packing-package-page__action-primary .btn,
            .packing-package-page__actions > button.packing-package-page__action-primary {
                min-height: 44px;
                font-size: 14px;
            }
        }

        .packing-scan-mode-btn {
            background: #f8fafc;
            border-color: #e2e8f0;
            color: #475569;
        }
        .packing-scan-mode-btn:hover {
            background: #f1f5f9;
            border-color: #cbd5e1;
        }
        .packing-scan-mode-btn.is-active-auto {
            background: #eef2ff;
            border-color: #6366f1;
            color: #3730a3;
            box-shadow: 0 2px 8px rgba(99, 102, 241, 0.16);
        }
        .packing-scan-mode-btn.is-active-package {
            background: #ecfdf5;
            border-color: #10b981;
            color: #065f46;
            box-shadow: 0 2px 8px rgba(16, 185, 129, 0.16);
        }
        .dark .packing-scan-mode-btn {
            background: #1e293b;
            border-color: #334155;
            color: #cbd5e1;
        }
        .dark .packing-scan-mode-btn.is-active-auto {
            background: rgba(99, 102, 241, 0.18);
            border-color: #818cf8;
            color: #e0e7ff;
        }
        .dark .packing-scan-mode-btn.is-active-package {
            background: rgba(16, 185, 129, 0.18);
            border-color: #34d399;
            color: #d1fae5;
        }
    </style>

    <div class="-mt-4 mb-6">
        <p class="text-sm text-neutral-500 dark:text-neutral-400">
            {{ $isCompleted ? 'Kiện này đã hoàn tất, bạn chỉ có thể xem danh sách linh kiện bên dưới.' : ($canAddPacking ? 'Quét mã QR hoặc barcode linh kiện để thêm nhanh vào kiện đang đóng gói.' : 'Bạn đang xem kiện này ở chế độ chỉ xem.') }}
        </p>
    </div>

    <div class="packing-package-page__header mb-6 flex w-full flex-col justify-between gap-4 lg:flex-row lg:items-center">
        <div class="packing-package-page__heading packing-package-page__header-left flex flex-1 min-w-0 items-start gap-4">
            <a href="{{ route('processes.packing') }}" class="packing-package-page__back-link packing-package-page__header-back-link w-10 h-10 rounded-full hover:bg-neutral-100 text-secondary-light hover:text-neutral-900 flex items-center justify-center mt-1">
                <iconify-icon icon="lucide:arrow-left" class="packing-package-page__back-icon packing-package-page__header-back-icon text-2xl"></iconify-icon>
            </a>
            <div class="packing-package-page__heading-text packing-package-page__header-text">
                <div class="flex items-center gap-2">
                    <h4 class="packing-package-page__name packing-package-page__header-name text-2xl font-bold text-neutral-900 mb-0">{{ $package->name }}</h4>
                    @can('add packing')
                        @if(!$package->delivered_at)
                            <button type="button" onclick="openModal('edit-package-name-modal')" class="text-neutral-400 hover:text-primary-600 transition-colors p-1" title="Sửa tên kiện">
                                <iconify-icon icon="lucide:pencil" class="text-lg"></iconify-icon>
                            </button>
                        @endif
                    @endcan
                </div>
                <p class="packing-package-page__status packing-package-page__header-status text-sm text-secondary-light mb-0">{{ $isCompleted ? 'Đã hoàn tất' : 'Đang đóng gói (Nháp)' }}</p>
            </div>
        </div>

        @if($isCompleted)
            <div class="packing-package-page__actions flex items-center flex-wrap gap-2">
                @can('add packing')
                    @if(!$package->delivered_at)
                        <form method="POST" action="{{ route('processes.packing.reopen', $package) }}" onsubmit="return confirm('Mở lại kiện để tiếp tục đóng gói hoặc chỉnh sửa?')">
                            @csrf
                            <button type="submit" class="btn bg-cyan-50 hover:bg-cyan-600 text-cyan-700 hover:text-white border border-cyan-200 px-4 py-2.5 rounded-lg font-semibold inline-flex items-center gap-2 whitespace-nowrap transition-colors shadow-sm">
                                <iconify-icon icon="lucide:rotate-ccw" class="text-lg shrink-0"></iconify-icon>
                                Mở lại kiện
                            </button>
                        </form>
                    @endif
                @endcan

                @can('delete packing')
                    @if(!$package->delivered_at)
                        <form method="POST" action="{{ route('processes.packing.destroy', $package) }}" onsubmit="return confirm('Bạn có chắc muốn xóa kiện này? Toàn bộ linh kiện trong kiện sẽ được giải phóng.')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn bg-danger-50 hover:bg-danger-600 text-danger-600 hover:text-white border border-danger-200 px-4 py-2.5 rounded-lg font-semibold inline-flex items-center gap-2 whitespace-nowrap transition-colors shadow-sm">
                                <iconify-icon icon="lucide:trash-2" class="text-lg shrink-0"></iconify-icon>
                                Xóa kiện
                            </button>
                        </form>
                    @endif
                @endcan

                <button type="button"
                    onclick="ZebraPacking.openSettingsModal()"
                    class="btn bg-white hover:bg-neutral-50 text-neutral-700 border border-neutral-200 px-3.5 py-2.5 rounded-lg font-semibold inline-flex items-center gap-1.5 whitespace-nowrap shadow-sm transition-colors"
                    title="Cài đặt & kiểm tra máy in Zebra">
                    <iconify-icon icon="lucide:settings" class="text-base text-neutral-500 shrink-0"></iconify-icon>
                    Máy in
                </button>
                <button type="button"
                    onclick="ZebraPacking.openModalForPackage({{ $package->id }})"
                    class="btn bg-white hover:bg-neutral-50 text-neutral-600 border border-neutral-200 px-3 py-2.5 rounded-lg font-semibold inline-flex items-center gap-1.5 whitespace-nowrap shadow-sm transition-colors"
                    title="Xem trước tem kiện đóng gói">
                    <iconify-icon icon="lucide:eye" class="text-base text-neutral-500 shrink-0"></iconify-icon>
                    Xem tem
                </button>
                <button type="button"
                    onclick="ZebraPacking.quickPrint({{ $package->id }}, this, event)"
                    class="packing-package-page__action-primary packing-package-page__zebra-print-button btn bg-emerald-600 hover:bg-emerald-700 text-white px-5 py-2.5 rounded-lg font-semibold inline-flex items-center gap-2 whitespace-nowrap shadow-sm transition-colors"
                    title="In ngay tem kiện Zebra (Bấm để in luôn · Giữ Shift để xem trước)">
                    <iconify-icon icon="lucide:printer" class="text-lg shrink-0"></iconify-icon>
                    In tem Zebra (60x60)
                </button>
            </div>
        @else
            <div class="packing-package-page__actions flex items-center flex-wrap gap-2">
                @can('delete packing')
                    @if(!$package->delivered_at)
                        <form method="POST" action="{{ route('processes.packing.destroy', $package) }}" onsubmit="return confirm('Bạn có chắc muốn xóa kiện này?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn bg-danger-50 hover:bg-danger-600 text-danger-600 hover:text-white border border-danger-200 px-4 py-2.5 rounded-lg font-semibold inline-flex items-center gap-2 whitespace-nowrap transition-colors shadow-sm">
                                <iconify-icon icon="lucide:trash-2" class="text-lg shrink-0"></iconify-icon>
                                Xóa kiện
                            </button>
                        </form>
                    @endif
                @endcan

                <button type="button"
                    onclick="ZebraPacking.openSettingsModal()"
                    class="btn bg-white hover:bg-neutral-50 text-neutral-700 border border-neutral-200 px-3.5 py-2.5 rounded-lg font-semibold inline-flex items-center gap-1.5 whitespace-nowrap shadow-sm transition-colors"
                    title="Cài đặt & kiểm tra máy in Zebra">
                    <iconify-icon icon="lucide:settings" class="text-base text-neutral-500 shrink-0"></iconify-icon>
                    Máy in
                </button>
                <button type="button"
                    onclick="ZebraPacking.openModalForPackage({{ $package->id }})"
                    class="btn bg-white hover:bg-neutral-50 text-neutral-600 border border-neutral-200 px-3 py-2.5 rounded-lg font-semibold inline-flex items-center gap-1.5 whitespace-nowrap shadow-sm transition-colors"
                    title="Xem trước tem kiện đóng gói">
                    <iconify-icon icon="lucide:eye" class="text-base text-neutral-500 shrink-0"></iconify-icon>
                    Xem tem
                </button>
                <button type="button"
                    onclick="ZebraPacking.quickPrint({{ $package->id }}, this, event)"
                    class="btn bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white border border-emerald-200 px-4 py-2.5 rounded-lg font-semibold inline-flex items-center gap-2 whitespace-nowrap transition-colors shadow-sm"
                    title="In ngay tem kiện Zebra (Bấm để in luôn · Giữ Shift để xem trước)">
                    <iconify-icon icon="lucide:printer" class="text-lg shrink-0"></iconify-icon>
                    In tem Zebra
                </button>

                @if($showCompleteButton)
                    <form method="POST" action="{{ route('processes.packing.complete', $package) }}" onsubmit="return confirm('Hoàn tất đóng gói kiện này?')" class="packing-package-page__action-primary packing-package-page__complete-form packing-package-page__header-complete-form shrink-0">
                        @csrf
                        <button type="submit" class="packing-package-page__complete-button packing-package-page__header-complete-button btn bg-primary-600 hover:bg-primary-700 text-white px-5 py-2.5 rounded-lg font-semibold whitespace-nowrap shadow-sm">
                            Hoàn tất đóng gói
                        </button>
                    </form>
                @endif
            </div>
        @endif
    </div>

    @if(session('success'))
        <div class="packing-package-page__alert packing-package-page__alert--success alert alert-success bg-success-100 text-success-700 border border-success-200 px-4 py-3 rounded-lg mb-4">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="packing-package-page__alert packing-package-page__alert--error alert alert-danger bg-danger-100 text-danger-700 border border-danger-200 px-4 py-3 rounded-lg mb-4">
            {{ session('error') }}
        </div>
    @endif

    <div class="packing-package-page__layout grid grid-cols-1 lg:grid-cols-12 gap-6">
        @if($showScanCard)
            <div class="packing-package-page__scan-column lg:col-span-4 lg:self-start">
                <div class="packing-package-page__scan-card packing-package-page__scan-card--form card border border-neutral-200 rounded-xl shadow-sm">
                    <div class="packing-package-page__scan-body card-body p-6">
                        <div class="packing-package-page__scan-heading flex items-start gap-4 mb-6">
                            <span class="packing-package-page__scan-icon-wrap w-12 h-12 rounded-lg bg-primary-50 text-primary-600 flex items-center justify-center">
                                <iconify-icon icon="lucide:qr-code" class="packing-package-page__scan-icon text-2xl"></iconify-icon>
                            </span>
                            <div class="packing-package-page__scan-heading-text">
                                <h6 class="packing-package-page__scan-title text-lg font-bold text-neutral-900 mb-1">Quét mã linh kiện</h6>
                                <p class="packing-package-page__scan-description text-sm text-secondary-light mb-0">Quét mã vạch để thêm vào kiện</p>
                            </div>
                        </div>

                        <form id="packingScanForm" method="POST" action="{{ route('processes.packing.items.store', $package) }}" class="packing-package-page__scan-form flex flex-col gap-4">
                            @csrf
                            <input type="hidden" name="scan_mode" id="packing_scan_mode" value="package_only">

                            <div>
                                <span class="block text-[11px] font-bold uppercase tracking-wider text-neutral-400 mb-2">Chế độ đóng gói</span>
                                <div class="grid grid-cols-2 gap-2">
                                    <button type="button" id="btnScanModeAutoOrder" onclick="setPackingScanMode('auto_order')"
                                        class="packing-scan-mode-btn px-3 py-2.5 rounded-xl border text-left transition-all flex flex-col gap-0.5 cursor-pointer">
                                        <span class="font-bold text-xs flex items-center gap-1.5">
                                            <iconify-icon icon="lucide:git-branch" class="text-sm shrink-0"></iconify-icon>
                                            <span>1. Quét đơn</span>
                                        </span>
                                        <span class="text-[11px] opacity-80 leading-tight">Cùng đơn vào 1 kiện</span>
                                    </button>
                                    <button type="button" id="btnScanModePackageOnly" onclick="setPackingScanMode('package_only')"
                                        class="packing-scan-mode-btn px-3 py-2.5 rounded-xl border text-left transition-all flex flex-col gap-0.5 cursor-pointer">
                                        <span class="font-bold text-xs flex items-center gap-1.5">
                                            <iconify-icon icon="lucide:package" class="text-sm shrink-0"></iconify-icon>
                                            <span>2. Đóng gói</span>
                                        </span>
                                        <span class="text-[11px] opacity-80 leading-tight">Kiện nào ra kiện nấy</span>
                                    </button>
                                </div>
                                <p id="packingScanModeHint" class="text-[11px] text-neutral-500 mt-2 mb-0 leading-relaxed"></p>
                            </div>

                            <div class="packing-package-page__scan-input-group packing-package-page__scan-input-row flex items-center gap-3">
                                <input type="text" id="product_code" name="product_code" value="{{ old('product_code') }}"
                                    class="packing-package-page__scan-input packing-package-page__scan-input--code form-control rounded-lg text-center font-mono py-3"
                                    placeholder="Quét mã QR / Barcode..."
                                    autofocus
                                    required>

                                <button type="button" onclick="startScanning()"
                                    class="packing-package-page__scan-camera-button packing-package-page__scan-camera-trigger w-12 h-12 shrink-0 rounded-lg bg-primary-600 hover:bg-primary-700 text-white flex items-center justify-center shadow-sm"
                                    title="Quét Camera">
                                    <iconify-icon icon="lucide:camera" class="packing-package-page__scan-camera-icon text-xl"></iconify-icon>
                                </button>
                            </div>

                            @error('product_code')
                                <p class="packing-package-page__scan-error text-danger-600 text-sm mb-0">{{ $message }}</p>
                            @enderror

                            <button type="submit" id="packingSubmitBtn"
                                class="packing-package-page__scan-submit packing-package-page__scan-submit-button btn justify-center w-full py-3 rounded-lg font-semibold bg-primary-600 hover:bg-primary-700 text-white opacity-50 cursor-not-allowed pointer-events-none"
                                disabled>
                                Thêm vào kiện
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @endif

        <div class="packing-package-page__items-column {{ $showScanCard ? 'lg:col-span-8' : 'lg:col-span-12' }}">
            <div class="packing-package-page__items-card packing-package-page__items-card--list card border-0 overflow-hidden shadow-sm">
                <div class="packing-package-page__items-header card-header bg-white border-b border-neutral-200 px-6 py-4 flex items-center justify-between gap-3">
                    <h6 id="packageItemsTitle" class="packing-package-page__items-title text-lg font-bold text-neutral-900 mb-0">
                        Danh sách linh kiện trong kiện ({{ $package->packagedItems()->count() }}/{{ $package->items()->count() }})
                    </h6>
                    <div class="flex items-center gap-3">
                        <span class="text-sm font-medium text-secondary-light mb-0">Hiển thị</span>
                        <form method="GET" action="{{ route('processes.packing.show', $package) }}" id="perPageForm">
                            <select name="per_page" class="form-select form-select-sm w-auto border-neutral-200 rounded-lg py-1 px-2 text-xs"
                                onchange="document.getElementById('perPageForm').submit()">
                                @foreach([15, 25, 50, 100] as $option)
                                <option value="{{ $option }}" {{ request()->input('per_page', 15) == $option ? 'selected' : '' }}>{{ $option }}</option>
                                @endforeach
                            </select>
                        </form>
                    </div>
                </div>

                <div class="packing-package-page__items-card-body card-body">
                    <div id="emptyPackageItemsState" class="packing-package-page__empty-state min-h-[260px] flex flex-col items-center justify-center text-center px-6 py-12 {{ $packageItems->isEmpty() ? '' : 'hidden' }}">
                        <iconify-icon icon="lucide:package-open" class="packing-package-page__empty-icon text-6xl text-neutral-300 mb-4"></iconify-icon>
                        <h6 class="packing-package-page__empty-title text-lg font-bold text-secondary-light mb-2">Chưa có linh kiện nào</h6>
                        <p class="packing-package-page__empty-description text-sm text-neutral-400 mb-0">Dùng máy quét barcode bên trái để thêm linh kiện vào kiện hàng này.</p>
                    </div>

                    <div id="packageItemsTableWrap" class="packing-package-page__items-table-wrap table-responsive {{ $packageItems->isEmpty() ? 'hidden' : '' }}">
                        <table class="packing-package-page__items-table table basic-border-table mb-0">
                            <thead class="packing-package-page__items-thead bg-neutral-50">
                                <tr class="packing-package-page__items-head-row">
                                    <th scope="col" class="packing-package-page__items-head-cell packing-package-page__items-head-cell--code border-r border-neutral-200 last:border-r-0 px-5 py-3 text-secondary-light font-semibold">Mã linh kiện</th>
                                    <th scope="col" class="packing-package-page__items-head-cell packing-package-page__items-head-cell--name border-r border-neutral-200 last:border-r-0 px-5 py-3 text-secondary-light font-semibold">Tên linh kiện</th>
                                    <th scope="col" class="packing-package-page__items-head-cell packing-package-page__items-head-cell--dimension border-r border-neutral-200 last:border-r-0 px-5 py-3 text-secondary-light font-semibold text-center">Kích thước</th>
                                    <th scope="col" class="packing-package-page__items-head-cell packing-package-page__items-head-cell--type border-r border-neutral-200 last:border-r-0 px-5 py-3 text-secondary-light font-semibold">Loại</th>
                                    <th scope="col" class="packing-package-page__items-head-cell packing-package-page__items-head-cell--order-code border-r border-neutral-200 last:border-r-0 px-5 py-3 text-secondary-light font-semibold">Mã đơn</th>
                                    <th scope="col" class="packing-package-page__items-head-cell packing-package-page__items-head-cell--time border-r border-neutral-200 last:border-r-0 px-5 py-3 text-secondary-light font-semibold">Thời gian thêm</th>
                                    @if($showDeleteColumn)
                                        <th scope="col" class="packing-package-page__items-head-cell packing-package-page__items-head-cell--action border-r border-neutral-200 last:border-r-0 px-5 py-3 text-secondary-light font-semibold text-end">Hành động</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody id="packageItemsTableBody" class="packing-package-page__items-tbody">
                                @foreach($packageItems as $item)
                                    <tr class="packing-package-page__items-row packing-package-page__items-row--static transition-all {{ $item->is_packaged ? 'bg-white' : 'bg-neutral-50/50 opacity-40 blur-[0.5px] hover:opacity-60 hover:blur-none' }}" data-package-item-row-id="{{ $item->id }}">
                                        <td class="packing-package-page__items-cell packing-package-page__items-cell--code border-r border-neutral-200 last:border-r-0 px-5 py-3">
                                            <span class="packing-package-page__code-pill px-2.5 py-1 rounded {{ $item->is_packaged ? 'bg-success-50 text-success-800 border-success-200' : 'bg-neutral-100 text-neutral-800 border-neutral-200' }} font-mono text-xs border">
                                                {{ $item->product_code }}
                                            </span>
                                        </td>
                                        <td class="packing-package-page__items-cell packing-package-page__items-cell--name border-r border-neutral-200 last:border-r-0 px-5 py-3 font-semibold {{ $item->is_packaged ? 'text-neutral-900' : 'text-neutral-500' }}">{{ $item->product_name }}</td>
                                        <td class="packing-package-page__items-cell packing-package-page__items-cell--dimension border-r border-neutral-200 last:border-r-0 px-5 py-3 text-center">
                                            @if(!empty($item->dimension) && $item->dimension !== '—')
                                                <span class="inline-flex items-center px-2 py-0.5 rounded bg-neutral-100 text-neutral-800 font-mono font-semibold text-xs whitespace-nowrap">
                                                    {{ $item->dimension }}
                                                </span>
                                            @else
                                                <span class="text-neutral-400 font-mono text-xs">—</span>
                                            @endif
                                        </td>
                                        <td class="packing-package-page__items-cell packing-package-page__items-cell--type border-r border-neutral-200 last:border-r-0 px-5 py-3 text-secondary-light">{{ $item->type }}</td>
                                        <td class="packing-package-page__items-cell packing-package-page__items-cell--order-code border-r border-neutral-200 last:border-r-0 px-5 py-3 text-secondary-light">{{ $item->order_code }}</td>
                                        <td class="packing-package-page__items-cell packing-package-page__items-cell--time border-r border-neutral-200 last:border-r-0 px-5 py-3 text-secondary-light">
                                            @if($item->is_packaged)
                                                {{ $item->created_at_label }}
                                            @else
                                                <span class="text-xs text-neutral-400 italic font-medium">Chờ quét</span>
                                            @endif
                                        </td>
                                        @if($showDeleteColumn)
                                            <td class="packing-package-page__items-cell packing-package-page__items-cell--action border-r border-neutral-200 last:border-r-0 px-5 py-3 text-end">
                                                @if($item->is_packaged)
                                                    <form method="POST" action="{{ $item->delete_url }}" class="packing-package-page__item-delete-form inline-flex items-center" data-package-item-delete-form>
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="packing-package-page__item-delete-button w-8 h-8 rounded-lg bg-danger-50 text-danger-600 border border-danger-100 hover:bg-danger-600 hover:text-white hover:border-danger-600 transition-colors inline-flex items-center justify-center shadow-sm">
                                                            <iconify-icon icon="lucide:trash-2" class="packing-package-page__item-delete-icon text-base"></iconify-icon>
                                                        </button>
                                                    </form>
                                                @else
                                                    <span class="text-neutral-400 text-xs italic font-medium">Chưa quét</span>
                                                @endif
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    
                    {{-- Pagination --}}
                    @if($packageItems instanceof \Illuminate\Pagination\LengthAwarePaginator && $packageItems->isNotEmpty())
                        <div class="flex items-center justify-between flex-wrap gap-2 mt-6 border-t border-neutral-100 pt-6">
                            <span class="text-secondary-light text-sm">
                                Hiển thị {{ $packageItems->firstItem() ?? 0 }} đến {{ $packageItems->lastItem() ?? 0 }} trong tổng {{ $packageItems->total() }} linh kiện
                            </span>
                            {{ $packageItems->links() }}
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    @if($showScanCard)
        <div id="scannerModal" class="packing-package-page__scanner-modal fixed inset-0 bg-neutral-900/80 backdrop-blur-sm z-50 flex items-center justify-center hidden">
            <div class="packing-package-page__scanner-panel packing-package-page__scanner-panel--modal bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-800 rounded-2xl w-full max-w-md mx-4 overflow-hidden shadow-2xl">
                <div class="packing-package-page__scanner-header px-5 py-4 border-b border-neutral-100 dark:border-neutral-800 flex justify-between items-center bg-neutral-50 dark:bg-neutral-900/50">
                    <span class="packing-package-page__scanner-title font-bold text-neutral-800 dark:text-neutral-100 flex items-center gap-2">
                        <iconify-icon icon="lucide:camera" class="packing-package-page__scanner-title-icon text-primary-600 text-lg"></iconify-icon>
                        Quét mã QR qua Camera
                    </span>
                    <button type="button" onclick="stopScanning()" class="packing-package-page__scanner-close text-neutral-400 hover:text-neutral-600 dark:hover:text-neutral-200 p-1 rounded-lg">
                        <iconify-icon icon="lucide:x" class="packing-package-page__scanner-close-icon text-xl"></iconify-icon>
                    </button>
                </div>
                <div class="packing-package-page__scanner-body p-6 flex flex-col items-center justify-center gap-4">
                    <div id="reader" class="packing-package-page__scanner-reader w-full bg-neutral-100 dark:bg-neutral-800 border border-neutral-300 dark:border-neutral-700 rounded-xl overflow-hidden shadow-inner" style="min-height: 250px;"></div>
                    <p class="packing-package-page__scanner-hint text-xs text-neutral-400 dark:text-neutral-500 text-center">Di chuyển camera để mã QR lọt vào ô quét.</p>
                </div>
            </div>
        </div>
    @endif

    @can('add packing')
        <x-modal name="edit-package-name-modal" maxWidth="lg">
            <form method="POST" action="{{ route('processes.packing.update', $package) }}">
                @csrf
                @method('PUT')
                <div class="px-6 py-5 border-b border-neutral-200 flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <span class="w-12 h-12 rounded-lg bg-amber-100 text-amber-600 border border-amber-200 flex items-center justify-center shadow-sm">
                            <iconify-icon icon="lucide:pencil" class="text-2xl"></iconify-icon>
                        </span>
                        <h5 class="text-xl font-bold text-neutral-900 mb-0">Sửa tên kiện</h5>
                    </div>
                    <button type="button" onclick="closeModal('edit-package-name-modal')" class="text-secondary-light hover:text-neutral-900 text-2xl leading-none">
                        <iconify-icon icon="lucide:x"></iconify-icon>
                    </button>
                </div>

                <div class="px-6 py-5">
                    <div class="mb-4">
                        <label for="update_package_name" class="form-label font-semibold text-sm text-neutral-700">Tên kiện / Biển số</label>
                        <input type="text" id="update_package_name" name="name" value="{{ $package->name }}" class="form-control rounded-lg" placeholder="Ví dụ: Kiện 1" required autofocus>
                    </div>
                </div>

                <div class="px-6 py-5 border-t border-neutral-200 bg-neutral-50 flex justify-end gap-3">
                    <button type="button" onclick="closeModal('edit-package-name-modal')" class="btn bg-neutral-100 hover:bg-neutral-200 text-neutral-700 px-5 py-2.5 rounded-lg font-semibold">Hủy bỏ</button>
                    <button type="submit" class="btn bg-primary-600 hover:bg-primary-700 text-white px-5 py-2.5 rounded-lg font-semibold flex items-center gap-2">
                        <iconify-icon icon="lucide:check" class="text-lg"></iconify-icon>
                        <span>Lưu thay đổi</span>
                    </button>
                </div>
            </form>
        </x-modal>
    @endcan

    <div id="toastContainer" class="packing-package-page__toast-container fixed bottom-5 right-5 z-50 flex flex-col gap-2"></div>
@endsection

@php
    $script = '
    <script src="https://unpkg.com/html5-qrcode"></script>
    <script src="' . asset('assets/js/qrcode.js') . '"></script>
    <script src="' . asset('assets/js/zebra-packing-label.js') . '?v=' . filemtime(public_path('assets/js/zebra-packing-label.js')) . '"></script>
    <script>
        window.zebraPackageData = ' . json_encode($zebraPrintData) . ';
        let html5QrCode = null;
        const canDeletePackageItems = ' . json_encode($showDeleteColumn) . ';
        const packageItemDeleteToken = ' . json_encode(csrf_token()) . ';
        let packingIsSubmitting = false;
        let currentPackingScanMode = localStorage.getItem("packing_scan_mode") === "auto_order" ? "auto_order" : "package_only";

        function setPackingScanMode(mode) {
            currentPackingScanMode = mode === "auto_order" ? "auto_order" : "package_only";
            localStorage.setItem("packing_scan_mode", currentPackingScanMode);

            const hiddenInput = document.getElementById("packing_scan_mode");
            if (hiddenInput) hiddenInput.value = currentPackingScanMode;

            const btnAuto = document.getElementById("btnScanModeAutoOrder");
            const btnPackage = document.getElementById("btnScanModePackageOnly");
            const hintEl = document.getElementById("packingScanModeHint");

            if (btnAuto && btnPackage) {
                btnAuto.classList.remove("is-active-auto");
                btnPackage.classList.remove("is-active-package");
                if (currentPackingScanMode === "auto_order") {
                    btnAuto.classList.add("is-active-auto");
                } else {
                    btnPackage.classList.add("is-active-package");
                }
            }

            if (hintEl) {
                hintEl.textContent = currentPackingScanMode === "auto_order"
                    ? "Tự động kiểm tra cùng đơn để gom vào 1 kiện; nếu khác đơn sẽ tự tạo hoặc chuyển sang kiện của đơn đó."
                    : "Kiện nào ra kiện nấy: chỉ thêm linh kiện vào đúng kiện hiện tại, dùng khi tách nhiều kiện cho cùng 1 đơn.";
            }

            const productCodeInput = document.getElementById("product_code");
            if (productCodeInput) productCodeInput.focus();
        }

        function sanitizeProductCode(code) {
            if (!code) return "";
            code = code.trim();
            if (code.includes("_")) {
                code = code.split("_")[0].trim();
            }
            return code;
        }

        function toggleSubmitButton() {
            const productCodeInput = document.getElementById("product_code");
            const submitBtn = document.getElementById("packingSubmitBtn");
            if (!productCodeInput || !submitBtn) return;

            if (productCodeInput.value.trim() === "") {
                submitBtn.disabled = true;
                submitBtn.classList.add("opacity-50", "cursor-not-allowed", "pointer-events-none");
            } else {
                submitBtn.disabled = false;
                submitBtn.classList.remove("opacity-50", "cursor-not-allowed", "pointer-events-none");
            }
        }

        function startScanning() {
            document.getElementById("scannerModal").classList.remove("hidden");
            html5QrCode = new Html5Qrcode("reader");
            html5QrCode.start(
                { facingMode: "environment" },
                { fps: 10, qrbox: { width: 250, height: 250 } },
                (decodedText) => {
                    document.getElementById("product_code").value = sanitizeProductCode(decodedText);
                    toggleSubmitButton();
                    stopScanning();
                    playScanBeep();
                    submitPackingItem();
                },
                () => {}
            ).catch((err) => {
                showToast("Không thể khởi động camera: " + err, "error");
                stopScanning();
            });
        }

        function stopScanning() {
            const modal = document.getElementById("scannerModal");
            if (html5QrCode && html5QrCode.isScanning) {
                html5QrCode.stop().then(() => {
                    modal.classList.add("hidden");
                }).catch(() => {
                    modal.classList.add("hidden");
                });
            } else {
                modal.classList.add("hidden");
            }
        }

        function playScanBeep() {
            try {
                const audioCtx = new (window.AudioContext || window.webkitAudioContext)();
                const osc = audioCtx.createOscillator();
                osc.type = "sine";
                osc.frequency.setValueAtTime(800, audioCtx.currentTime);
                osc.connect(audioCtx.destination);
                osc.start();
                osc.stop(audioCtx.currentTime + 0.1);
            } catch (e) {}
        }

        function showToast(message, type = "success") {
            const toast = document.createElement("div");
            toast.className = `packing-package-page__toast flex items-center gap-3 px-4 py-3 rounded-xl shadow-lg border text-sm font-semibold transition-all transform translate-y-2 opacity-0 duration-300 ${
                type === "success"
                    ? "bg-emerald-50 border-emerald-200 text-emerald-800"
                    : "bg-red-50 border-red-200 text-red-800"
            }`;
            const icon = type === "success" ? "lucide:check-circle" : "lucide:alert-circle";
            toast.innerHTML = `<iconify-icon icon="${icon}" class="packing-package-page__toast-icon text-lg"></iconify-icon><span class="packing-package-page__toast-message">${message}</span>`;
            document.getElementById("toastContainer").appendChild(toast);
            setTimeout(() => toast.classList.remove("translate-y-2", "opacity-0"), 10);
            setTimeout(() => {
                toast.classList.add("opacity-0", "translate-y-2");
                setTimeout(() => toast.remove(), 300);
            }, 3500);
        }

        function submitPackingItem() {
            const form = document.getElementById("packingScanForm");
            const productCodeInput = document.getElementById("product_code");
            const submitBtn = document.getElementById("packingSubmitBtn");

            if (!form || !productCodeInput || !submitBtn || packingIsSubmitting) {
                return;
            }

            const rawCode = productCodeInput.value.trim();
            const code = sanitizeProductCode(rawCode);
            if (!code) {
                return;
            }
            productCodeInput.value = code;

            // Chặn gửi trùng khi quét hoặc nhập liên tiếp.
            packingIsSubmitting = true;

            const originalBtnContent = submitBtn.innerHTML;
            submitBtn.disabled = true;
            submitBtn.classList.add("opacity-50", "cursor-not-allowed", "pointer-events-none");
            submitBtn.innerHTML = `<iconify-icon icon="lucide:loader-2" class="text-xl animate-spin"></iconify-icon> Đang xử lý...`;

            fetch("' . route('processes.packing.items.store', $package) . '", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "Accept": "application/json",
                    "X-CSRF-TOKEN": "' . csrf_token() . '"
                },
                body: JSON.stringify({ product_code: code, scan_mode: currentPackingScanMode })
            })
            .then(async (response) => {
                const data = await response.json();
                if (!response.ok) throw data;
                return data;
            })
            .then((res) => {
                showToast(res.message, "success");
                // Thêm xong thì chuyển sang kiện đích (nếu khác đơn) hoặc tải lại kiện hiện tại.
                setTimeout(() => {
                    if (res.redirect_url) {
                        window.location.href = res.redirect_url;
                    } else {
                        window.location.reload();
                    }
                }, 500);
            })
            .catch((err) => {
                showToast(err.message || "Không thể thêm linh kiện vào kiện.", "error");
            })
            .finally(() => {
                packingIsSubmitting = false;
                submitBtn.innerHTML = originalBtnContent;
                toggleSubmitButton();
            });
        }

        document.addEventListener("DOMContentLoaded", function () {
            setPackingScanMode(currentPackingScanMode);
            const form = document.getElementById("packingScanForm");
            const productCodeInput = document.getElementById("product_code");
            const submitBtn = document.getElementById("packingSubmitBtn");

            if (productCodeInput) {
                productCodeInput.addEventListener("input", function () {
                    toggleSubmitButton();
                });
                toggleSubmitButton();
            }

            if (form && submitBtn && productCodeInput) {
                form.addEventListener("submit", function (e) {
                    e.preventDefault();
                    submitPackingItem();
                    return;

                    const code = productCodeInput.value.trim();
                    if (!code) {
                        showToast("Vui lòng nhập hoặc quét mã QR!", "error");
                        return;
                    }

                    const originalBtnContent = submitBtn.innerHTML;
                    submitBtn.disabled = true;
                    submitBtn.classList.add("opacity-50", "cursor-not-allowed", "pointer-events-none");
                    submitBtn.innerHTML = `<iconify-icon icon="lucide:loader-2" class="text-xl animate-spin"></iconify-icon> Đang xử lý...`;

                    fetch("' . route('processes.packing.items.store', $package) . '", {
                        method: "POST",
                        headers: {
                            "Content-Type": "application/json",
                            "Accept": "application/json",
                            "X-CSRF-TOKEN": "' . csrf_token() . '"
                        },
                        body: JSON.stringify({ product_code: code, scan_mode: currentPackingScanMode })
                    })
                    .then(async (response) => {
                        const data = await response.json();
                        if (!response.ok) throw data;
                        return data;
                    })
                    .then((res) => {
                        showToast(res.message, "success");
                        setTimeout(() => {
                            window.location.reload();
                        }, 500);
                    })
                    .catch((err) => {
                        showToast(err.message || "Không thể thêm linh kiện vào kiện.", "error");
                        submitBtn.innerHTML = originalBtnContent;
                        toggleSubmitButton();
                    });
                });
            }

            if (canDeletePackageItems) {
                document.addEventListener("submit", function (e) {
                    const deleteForm = e.target;
                    if (!deleteForm.matches("[data-package-item-delete-form]")) return;

                    e.preventDefault();

                    if (!confirm("Xóa linh kiện khỏi kiện này?")) {
                        return;
                    }

                    const deleteButton = deleteForm.querySelector("button[type=\"submit\"]");
                    const originalDeleteButtonContent = deleteButton ? deleteButton.innerHTML : "";
                    if (deleteButton) {
                        deleteButton.disabled = true;
                        deleteButton.classList.add("opacity-70", "cursor-not-allowed");
                        deleteButton.innerHTML = `<iconify-icon icon="lucide:loader-2" class="text-base animate-spin"></iconify-icon>`;
                    }

                    fetch(deleteForm.action, {
                        method: "POST",
                        headers: {
                            "Accept": "application/json",
                            "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
                            "X-CSRF-TOKEN": packageItemDeleteToken,
                            "X-Requested-With": "XMLHttpRequest"
                        },
                        body: new URLSearchParams(new FormData(deleteForm)).toString()
                    })
                    .then(async (response) => {
                        const data = await response.json();
                        if (!response.ok) throw data;
                        return data;
                    })
                    .then((res) => {
                        showToast(res.message, "success");
                        setTimeout(() => {
                            window.location.reload();
                        }, 500);
                    })
                    .catch((err) => {
                        showToast(err.message || "Không thể xóa linh kiện khỏi kiện.", "error");
                    })
                    .finally(() => {
                        if (deleteButton && document.body.contains(deleteButton)) {
                            deleteButton.disabled = false;
                            deleteButton.classList.remove("opacity-70", "cursor-not-allowed");
                            deleteButton.innerHTML = originalDeleteButtonContent;
                        }
                    });
                });
            }
        });
    </script>
    <script src="' . asset('assets/js/qrcode.js') . '"></script>
    <script src="' . asset('assets/js/zebra-packing-label.js') . '?v=' . filemtime(public_path('assets/js/zebra-packing-label.js')) . '"></script>
    ';
@endphp
