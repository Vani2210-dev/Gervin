@extends('layout.layout')

@php
    $title = 'Nhận hàng';
    $subTitle = 'Quy trình';
    $isHistoryTab = request()->filled('search')
        || request()->filled('range')
        || request()->filled('date_from')
        || request()->filled('date_to')
        || request()->filled('per_page')
        || request()->has('page');
@endphp

@section('content')
<style>
    .logistics-subtab-btn {
        padding: 9px 14px;
        border-radius: 10px;
        font-weight: 700;
        font-size: 13px;
        transition: all 0.2s ease;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
    }
    .logistics-subtab-btn.active {
        background: #1e293b;
        color: #ffffff;
        box-shadow: 0 2px 8px rgba(0,0,0,0.12);
    }
    .logistics-subtab-btn:not(.active) {
        background: #f1f5f9;
        color: #64748b;
    }
    .logistics-subtab-btn:not(.active):hover {
        background: #e2e8f0;
        color: #1e293b;
    }
    #reader video {
        width: 100% !important;
        max-height: 260px !important;
        object-fit: cover !important;
        border-radius: 12px;
    }
</style>

<div class="hidden sm:block -mt-4 mb-5">
    <p class="text-sm text-neutral-500 dark:text-neutral-400">
        Xác nhận <strong>Nhận hàng</strong> (bàn giao kiện cho khách/công trình). Khi tất cả các kiện trong đơn đã nhận đủ, hệ thống tự động chuyển đơn sang trạng thái Hoàn thành.
    </p>
</div>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-4 sm:gap-6">
    {{-- Left column: Nhận hàng (full width) --}}
    <div class="lg:col-span-12 flex flex-col gap-4 sm:gap-6">
        <div class="card bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-700 rounded-xl shadow-sm">
            <div class="card-body p-3.5 sm:p-6 flex flex-col gap-4 sm:gap-5">

                {{-- Header line --}}
                <div class="flex flex-wrap items-center justify-between gap-2 pb-3 sm:pb-4 border-b border-neutral-100 dark:border-neutral-800">
                    <div class="flex items-center gap-2.5 sm:gap-3">
                        <span class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400 flex items-center justify-center text-lg sm:text-xl shrink-0">
                            <iconify-icon icon="lucide:check-circle-2"></iconify-icon>
                        </span>
                        <div>
                            <h4 class="text-base sm:text-lg font-bold text-neutral-900 dark:text-neutral-100 mb-0">Nhận Hàng (Bàn giao khách)</h4>
                            <p class="text-[11px] sm:text-xs text-neutral-500 mb-0">Quét mã QR / Barcode tem kiện hoặc chọn kiện bên dưới</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <button type="button"
                            onclick="openQrDamageReportModal({ step: 'dispatch' })"
                            class="btn bg-rose-600 hover:bg-rose-700 text-white px-3 py-1.5 rounded-xl text-xs font-bold inline-flex items-center gap-1.5 shadow-2xs transition-colors"
                            title="Chụp ảnh &amp; báo cáo mã QR bị rách khi di chuyển / giao hàng">
                            <iconify-icon icon="lucide:camera" class="text-sm"></iconify-icon>
                            <span>Báo QR rách</span>
                        </button>
                        <span class="hidden sm:inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">
                            <iconify-icon icon="lucide:zap" class="text-emerald-600 dark:text-emerald-400"></iconify-icon>
                            Tự động đổi trạng thái đơn
                        </span>
                    </div>
                </div>
                @include('processes.partials.qr_damage_report_modal', ['defaultStep' => 'dispatch'])

                {{-- NHẬN HÀNG --}}
                <div id="sectionDeliveryMode" class="flex flex-col gap-3.5 sm:gap-5">
                    {{-- QR scan input --}}
                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5 sm:mb-2">
                            <label for="delivery_qr_input" class="text-xs sm:text-sm font-semibold text-neutral-700 dark:text-neutral-300">
                                Mã kiện cần xác nhận nhận
                            </label>
                            <label class="inline-flex items-center gap-1.5 cursor-pointer text-xs font-semibold text-neutral-600 m-0">
                                <input type="checkbox" id="delivery_auto_confirm" class="rounded border-neutral-300 text-emerald-600 focus:ring-emerald-500" checked>
                                <span>Tự động xác nhận</span>
                            </label>
                        </div>
                        <div class="flex items-center gap-2 sm:gap-3">
                            <div class="relative flex-grow min-w-0">
                                <input type="text" id="delivery_qr_input"
                                    class="w-full pl-3.5 pr-9 py-2.5 sm:py-3.5 border border-neutral-300 dark:border-neutral-700 rounded-xl bg-neutral-50 dark:bg-neutral-800 text-neutral-800 dark:text-neutral-100 focus:outline-none focus:ring-2 focus:ring-emerald-500 text-sm sm:text-base font-mono font-bold"
                                    placeholder="Quét / nhập mã kiện...">
                                <span class="absolute right-3 top-1/2 -translate-y-1/2 text-neutral-400 pointer-events-none">
                                    <iconify-icon icon="lucide:qr-code" class="text-lg sm:text-xl"></iconify-icon>
                                </span>
                            </div>
                            <button type="button" onclick="triggerScanCheck(document.getElementById('delivery_qr_input').value.trim())"
                                class="h-10 sm:h-12 px-3 sm:px-4 bg-primary-600 hover:bg-primary-700 active:scale-95 text-white rounded-xl flex items-center justify-center gap-1.5 font-bold text-xs sm:text-sm transition-all whitespace-nowrap shadow-sm flex-shrink-0"
                                title="Kiểm tra / Xác nhận mã vừa nhập">
                                <iconify-icon icon="lucide:check" class="text-base sm:text-lg"></iconify-icon>
                                <span class="hidden sm:inline">Kiểm tra</span>
                            </button>
                            <button type="button" onclick="startCameraScanner()"
                                class="h-10 sm:h-12 px-3.5 sm:px-5 bg-emerald-600 hover:bg-emerald-700 active:scale-95 text-white rounded-xl flex items-center justify-center gap-1.5 sm:gap-2 font-bold text-xs sm:text-sm transition-all whitespace-nowrap shadow-md flex-shrink-0">
                                <iconify-icon icon="lucide:camera" class="text-lg sm:text-xl"></iconify-icon>
                                <span class="hidden sm:inline">Quét Camera</span>
                                <span class="sm:hidden">Camera</span>
                            </button>
                        </div>
                    </div>

                    {{-- Delivery Notes --}}
                    <div>
                        <label for="delivery_notes" class="block text-xs font-semibold text-neutral-700 dark:text-neutral-300 mb-1">
                            Ghi chú nhận hàng
                        </label>
                        <input type="text" id="delivery_notes"
                            class="w-full px-3.5 py-2 sm:py-2.5 border border-neutral-300 dark:border-neutral-700 rounded-xl bg-neutral-50 dark:bg-neutral-800 text-xs sm:text-sm"
                            placeholder="Người nhận ký, tình trạng hàng...">
                    </div>

                    {{-- Preview Box for Delivery --}}
                    <div id="deliveryPreviewBox" class="hidden p-3.5 sm:p-4 rounded-xl border border-emerald-200 bg-emerald-50/50 dark:bg-emerald-950/20 flex-col gap-3 sm:gap-4">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-emerald-100 pb-2.5 sm:pb-3">
                            <div>
                                <span class="text-[11px] sm:text-xs font-bold text-emerald-600 uppercase tracking-wider">Thông tin kiện nhận hàng</span>
                                <h5 id="deliveryPreviewTitle" class="text-sm sm:text-base font-bold text-neutral-900 mb-0">Mã kiện: -</h5>
                            </div>
                            <span id="deliveryPreviewStatus" class="px-2.5 py-1 rounded-full text-xs font-bold bg-blue-100 text-blue-800">Chờ nhận hàng</span>
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5 sm:gap-3 text-xs">
                            <div><strong>Mã đơn:</strong> <span id="deliveryPreviewOrder">-</span></div>
                            <div><strong>Khách hàng:</strong> <span id="deliveryPreviewCustomer">-</span></div>
                            <div><strong>SĐT:</strong> <span id="deliveryPreviewPhone">-</span></div>
                            <div><strong>Số tấm:</strong> <span id="deliveryPreviewTotalItems">-</span></div>
                            <div class="col-span-2"><strong>Địa chỉ giao:</strong> <span id="deliveryPreviewAddress">-</span></div>
                        </div>
                        <button type="button" id="btnConfirmDelivery" onclick="confirmDeliveryAction()"
                            class="w-full py-3.5 bg-emerald-600 hover:bg-emerald-700 active:scale-[0.99] text-white font-bold rounded-xl flex items-center justify-center gap-2 shadow-sm transition-all text-sm">
                            <iconify-icon icon="lucide:check-circle-2" class="text-lg"></iconify-icon>
                            <span>Xác Nhận Khách Đã Nhận Hàng</span>
                        </button>
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>

{{-- ======================================================== --}}
{{-- BOTTOM SECTION: DANH SÁCH CHỜ NHẬN & LỊCH SỬ             --}}
{{-- ======================================================== --}}
<div class="mt-4 sm:mt-8 mb-20 md:mb-0 card bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-700 rounded-xl shadow-sm overflow-hidden">
    {{-- Sub-tabs header --}}
    <div class="p-3 sm:px-6 sm:py-4 border-b border-neutral-200 dark:border-neutral-700 bg-neutral-50 dark:bg-neutral-800/50 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 sm:gap-3">
        <div class="flex items-center gap-2 w-full sm:w-auto">
            <button type="button" onclick="switchListTab('pending-delivery')" id="btnSubTabPendingDelivery"
                class="logistics-subtab-btn flex-1 sm:flex-initial {{ $isHistoryTab ? '' : 'active' }}">
                <iconify-icon icon="lucide:package"></iconify-icon>
                <span class="truncate">Chờ nhận ({{ $pendingDeliveryCount }})</span>
            </button>
            <button type="button" onclick="switchListTab('history')" id="btnSubTabHistory"
                class="logistics-subtab-btn flex-1 sm:flex-initial {{ $isHistoryTab ? 'active' : '' }}">
                <iconify-icon icon="lucide:history"></iconify-icon>
                <span class="truncate">Lịch sử nhận</span>
            </button>
        </div>

        {{-- Bulk actions (desktop / top bar) --}}
        <div class="flex items-center gap-2 flex-wrap">
            <button type="button" onclick="openDispatchTvMode()"
                class="btn btn-sm bg-slate-900 hover:bg-slate-800 text-white rounded-lg px-3 py-1.5 text-xs font-bold inline-flex items-center gap-1.5 whitespace-nowrap"
                title="Mở bảng hiện tại toàn màn hình TV chữ to">
                <iconify-icon icon="lucide:tv-2" class="text-sm"></iconify-icon>
                <span>Màn hình TV</span>
            </button>
            <div id="bulkDeliveryActions" class="{{ $isHistoryTab ? 'hidden' : 'hidden sm:flex' }} items-center gap-2">
                <button type="button" onclick="confirmBulkDelivery()" class="btn btn-sm bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-3 py-1.5 text-xs font-bold flex items-center gap-1.5">
                    <iconify-icon icon="lucide:check-circle-2"></iconify-icon>
                    <span>Xác nhận nhận đã chọn (<span id="selectedDeliveryCount">0</span>)</span>
                </button>
            </div>
        </div>
    </div>

    {{-- TAB 1: Danh sách kiện chờ nhận hàng --}}
    <div id="listTabPendingDelivery" class="{{ $isHistoryTab ? 'hidden' : 'block' }}">
        <div class="p-3 sm:p-4 border-b border-neutral-100 dark:border-neutral-800 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 sm:gap-3 bg-white dark:bg-neutral-900">
            <div class="flex items-center gap-2 w-full sm:flex-1 sm:max-w-xl">
                <div class="relative flex-1">
                    <iconify-icon icon="lucide:search" class="absolute left-3 top-1/2 -translate-y-1/2 text-neutral-400 text-base pointer-events-none"></iconify-icon>
                    <input type="text" id="pendingDeliverySearch"
                        oninput="filterPendingDeliveryRows()"
                        placeholder="Tìm mã kiện, mã đơn, tên khách, SĐT..."
                        class="form-control text-xs py-2 pl-9 pr-8 rounded-xl sm:rounded-lg w-full border border-neutral-300 dark:border-neutral-700">
                    <button type="button" id="btnClearPendingSearch" onclick="clearPendingDeliverySearch()"
                        class="hidden absolute right-2.5 top-1/2 -translate-y-1/2 text-neutral-400 hover:text-neutral-700">
                        <iconify-icon icon="lucide:x" class="text-sm"></iconify-icon>
                    </button>
                </div>
            </div>
            <div class="flex items-center justify-between gap-2 text-xs text-neutral-500 font-medium">
                @if(count($pendingDeliveryRows) > 0)
                    <label class="md:hidden inline-flex items-center gap-2 cursor-pointer text-xs font-semibold text-neutral-700 m-0 select-none">
                        <input type="checkbox" id="checkAllDeliveryMobile" onchange="toggleSelectAllDelivery(this)" class="rounded border-neutral-300 text-emerald-600 focus:ring-emerald-500 w-4 h-4">
                        <span>Chọn tất cả</span>
                    </label>
                @endif
                <div>
                    Hiển thị <strong id="pendingDeliveryVisibleCount" class="text-neutral-800 dark:text-neutral-200">{{ count($pendingDeliveryRows) }}</strong> / {{ count($pendingDeliveryRows) }} kiện
                </div>
            </div>
        </div>

        {{-- Mobile Card View: tiện bấm Xác nhận nhận trên điện thoại không cần kéo ngang --}}
        <div id="pendingDeliveryMobileList" class="md:hidden p-3 space-y-2.5 bg-neutral-50/40">
            @forelse($pendingDeliveryRows as $row)
                @php
                    $searchBlob = implode(' ', [
                        $row['package_code'] ?? '',
                        $row['order_code'] ?? '',
                        $row['customer_name'] ?? '',
                        $row['customer_phone'] ?? '',
                        $row['delivery_address'] ?? '',
                    ]);
                @endphp
                <div class="pending-delivery-card border {{ !empty($row['is_prioritized']) ? 'border-amber-300 bg-amber-50/40' : 'border-neutral-200 bg-white' }} rounded-xl p-3 shadow-2xs space-y-2.5"
                    data-pkg-id="{{ $row['package_id'] }}"
                    data-search="{{ mb_strtolower($searchBlob) }}">
                    <div class="flex items-start justify-between gap-2">
                        <label class="flex items-start gap-2.5 min-w-0 cursor-pointer m-0 flex-1">
                            <input type="checkbox"
                                class="delivery-checkbox-mobile rounded border-neutral-300 text-emerald-600 focus:ring-emerald-500 w-5 h-5 mt-0.5 shrink-0"
                                data-pkg-id="{{ $row['package_id'] }}"
                                value="{{ $row['package_id'] }}"
                                onchange="onDeliveryCheckboxChange({{ $row['package_id'] }}, this.checked)">
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    @if(!empty($row['plan_position']))
                                        <span class="px-1.5 py-0.5 rounded font-mono text-[10px] font-bold {{ !empty($row['is_prioritized']) ? 'bg-amber-500 text-white' : 'bg-neutral-100 text-neutral-700' }}">#{{ $row['plan_position'] }}</span>
                                    @endif
                                    <span class="font-mono font-bold text-sm text-emerald-700">{{ $row['package_code'] }}</span>
                                    @if(!empty($row['order_code']) && $row['order_code'] !== '-')
                                        <span class="px-1.5 py-0.5 rounded bg-primary-50 text-primary-700 border border-primary-200 text-[11px] font-bold">{{ $row['order_code'] }}</span>
                                    @endif
                                    @if(!empty($row['is_prioritized']))
                                        <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-300">Ưu tiên</span>
                                    @endif
                                </div>
                                <div class="font-bold text-sm text-neutral-900 mt-0.5 break-words">{{ $row['customer_name'] }}</div>
                                <div class="text-[11px] mt-0.5 {{ !empty($row['is_overdue']) ? 'text-danger-600 font-bold' : (!empty($row['is_urgent']) ? 'text-amber-600 font-semibold' : 'text-neutral-500') }}">
                                    Hạn: {{ $row['formatted_deadline'] ?? '—' }}
                                </div>
                            </div>
                        </label>
                        <span class="px-2 py-0.5 rounded-full bg-neutral-100 text-neutral-700 border border-neutral-200 text-[11px] font-bold shrink-0">
                            {{ $row['total_items'] }} tấm
                        </span>
                    </div>

                    <div class="pl-7 space-y-1 text-xs text-neutral-600">
                        <div class="flex items-center flex-wrap gap-x-3 gap-y-1">
                            @if(!empty($row['customer_phone']) && $row['customer_phone'] !== '-')
                                <a href="tel:{{ $row['customer_phone'] }}" class="inline-flex items-center gap-1 text-primary-700 font-semibold">
                                    <iconify-icon icon="lucide:phone" class="text-xs"></iconify-icon>
                                    <span>{{ $row['customer_phone'] }}</span>
                                </a>
                            @endif
                            @if(!empty($row['packed_time']) && $row['packed_time'] !== '-')
                                <span class="inline-flex items-center gap-1 text-neutral-500">
                                    <iconify-icon icon="lucide:clock" class="text-xs"></iconify-icon>
                                    <span>{{ $row['packed_time'] }}</span>
                                </span>
                            @endif
                        </div>
                        @if(!empty($row['delivery_address']) && $row['delivery_address'] !== '-')
                            <div class="text-neutral-500 leading-snug break-words">
                                <iconify-icon icon="lucide:map-pin" class="text-xs inline mr-0.5 text-neutral-400"></iconify-icon>{{ $row['delivery_address'] }}
                            </div>
                        @endif
                    </div>

                    <button type="button"
                        onclick="quickSelectPackage('{{ addslashes($row['package_code']) }}')"
                        class="w-full py-2.5 bg-emerald-600 hover:bg-emerald-700 active:scale-[0.99] text-white rounded-xl font-bold text-xs flex items-center justify-center gap-1.5 shadow-sm transition-all">
                        <iconify-icon icon="lucide:check-circle-2" class="text-base"></iconify-icon>
                        <span>Xác nhận nhận hàng</span>
                    </button>
                </div>
            @empty
                <div class="py-10 text-center text-sm text-neutral-400">Không có kiện nào đang chờ nhận hàng.</div>
            @endforelse
            <div id="pendingDeliveryNoMatchMobile" class="hidden py-10 text-center text-sm text-neutral-400">
                Không tìm thấy kiện nào phù hợp với từ khóa.
            </div>
        </div>

        {{-- Desktop Table View --}}
        <div class="hidden md:block table-responsive overflow-x-auto">
            <table id="dispatchPendingTable" class="table w-full text-xs text-left">
                <thead class="bg-neutral-100 text-neutral-600 uppercase font-bold text-[11px]">
                    <tr>
                        <th class="p-3 w-10 text-center"><input type="checkbox" id="checkAllDelivery" onchange="toggleSelectAllDelivery(this)" class="rounded"></th>
                        <th class="p-3">Mã kiện</th>
                        <th class="p-3">Mã đơn</th>
                        <th class="p-3">Khách hàng</th>
                        <th class="p-3 text-center">Hạn giao</th>
                        <th class="p-3" title="SĐT người nhận">SĐT nhận</th>
                        <th class="p-3" title="Địa chỉ công trình">Công trình</th>
                        <th class="p-3 text-center">Tấm</th>
                        <th class="p-3" title="Giờ đóng gói">Giờ đóng</th>
                        <th class="p-3 text-center">Thao tác</th>
                    </tr>
                </thead>
                <tbody id="pendingDeliveryTbody" class="divide-y divide-neutral-100">
                    @forelse($pendingDeliveryRows as $row)
                    @php
                        $searchBlob = implode(' ', [
                            $row['package_code'] ?? '',
                            $row['order_code'] ?? '',
                            $row['customer_name'] ?? '',
                            $row['customer_phone'] ?? '',
                            $row['delivery_address'] ?? '',
                        ]);
                    @endphp
                    <tr class="pending-delivery-row {{ !empty($row['is_prioritized']) ? 'bg-amber-50/50 hover:bg-amber-50' : 'hover:bg-neutral-50' }}"
                        @if(!empty($row['is_prioritized'])) style="box-shadow: inset 4px 0 0 #f59e0b;" @endif
                        data-pkg-id="{{ $row['package_id'] }}" data-search="{{ mb_strtolower($searchBlob) }}">
                        <td class="p-3 text-center">
                            <input type="checkbox" class="delivery-checkbox rounded" data-pkg-id="{{ $row['package_id'] }}" value="{{ $row['package_id'] }}" onchange="onDeliveryCheckboxChange({{ $row['package_id'] }}, this.checked)">
                        </td>
                        <td class="p-3 font-mono font-bold text-emerald-600 whitespace-nowrap">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                @if(!empty($row['plan_position']))
                                    <span class="inline-flex items-center justify-center min-w-[24px] px-1.5 py-0.5 rounded text-[10.5px] font-bold {{ !empty($row['is_prioritized']) ? 'bg-amber-500 text-white' : 'bg-neutral-100 text-neutral-700' }}">#{{ $row['plan_position'] }}</span>
                                @endif
                                <span>{{ $row['package_code'] }}</span>
                            </div>
                        </td>
                        <td class="p-3 font-semibold whitespace-nowrap">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span>{{ $row['order_code'] }}</span>
                                @if(!empty($row['is_prioritized']))
                                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-300">Ưu tiên</span>
                                @endif
                            </div>
                        </td>
                        <td class="p-3 font-semibold">{{ $row['customer_name'] }}</td>
                        <td class="p-3 text-center whitespace-nowrap">
                            @if(!empty($row['formatted_deadline']))
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold {{ !empty($row['is_overdue']) ? 'bg-danger-50 text-danger-700 border border-danger-200 font-bold' : (!empty($row['is_urgent']) ? 'bg-amber-50 text-amber-700 border border-amber-200 font-bold' : 'bg-neutral-100 text-neutral-700 border border-neutral-200') }}">
                                    {{ $row['formatted_deadline'] }}
                                </span>
                            @else
                                <span class="text-neutral-400">—</span>
                            @endif
                        </td>
                        <td class="p-3">{{ $row['customer_phone'] }}</td>
                        <td class="p-3 max-w-[220px] truncate" title="{{ $row['delivery_address'] }}">{{ $row['delivery_address'] }}</td>
                        <td class="p-3 text-center"><span class="px-2 py-0.5 rounded bg-neutral-100 font-bold">{{ $row['total_items'] }}</span></td>
                        <td class="p-3 text-neutral-500">{{ $row['packed_time'] ?? '-' }}</td>
                        <td class="p-3 text-center">
                            <button type="button" onclick="quickSelectPackage('{{ addslashes($row['package_code']) }}')" class="btn btn-xs bg-emerald-50 text-emerald-600 hover:bg-emerald-600 hover:text-white rounded px-2.5 py-1 font-bold whitespace-nowrap">
                                Xác nhận nhận
                            </button>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="10" class="p-8 text-center text-neutral-400">Không có kiện nào đang chờ nhận hàng.</td>
                    </tr>
                    @endforelse
                    <tr id="pendingDeliveryNoMatchRow" class="hidden">
                        <td colspan="10" class="p-8 text-center text-neutral-400">Không tìm thấy kiện nào phù hợp với từ khóa.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    {{-- TAB 2: Lịch sử nhận hàng --}}
    <div id="listTabHistory" class="{{ $isHistoryTab ? 'block' : 'hidden' }}">
        <div class="p-3 sm:p-4 border-b border-neutral-100 flex flex-col lg:flex-row lg:items-center justify-between gap-2.5 sm:gap-3">
            <form method="GET" action="{{ route('processes.dispatch') }}" class="flex items-center gap-2 w-full lg:w-auto">
                <input type="hidden" name="per_page" value="{{ $perPage }}">
                @if(request()->filled('date_preset'))<input type="hidden" name="date_preset" value="{{ request('date_preset') }}">@endif
                @if(request()->filled('start_date'))<input type="hidden" name="start_date" value="{{ request('start_date') }}">@endif
                @if(request()->filled('end_date'))<input type="hidden" name="end_date" value="{{ request('end_date') }}">@endif
                <input type="text" name="search" value="{{ $search }}" placeholder="Tìm mã kiện, mã đơn, tên khách..." class="form-control text-xs py-2 px-3 rounded-xl sm:rounded-lg flex-1 sm:w-72 min-w-0">
                <button type="submit" class="btn btn-sm bg-neutral-800 text-white rounded-xl sm:rounded-lg px-3.5 py-2 text-xs font-semibold shrink-0">Tìm</button>
            </form>
            <div class="flex flex-wrap items-center justify-between sm:justify-end gap-2 sm:gap-3">
                <div class="w-full sm:w-auto overflow-x-auto">
                    <x-date-filter :action="route('processes.dispatch')" />
                </div>
                <form method="GET" action="{{ route('processes.dispatch') }}" class="flex items-center gap-1.5">
                    @foreach(request()->except(['per_page', 'page']) as $k => $v)
                        @if(is_scalar($v) && $v !== '')
                            <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                        @endif
                    @endforeach
                    <span class="text-xs text-neutral-500">Hiển thị</span>
                    <select name="per_page" onchange="this.form.submit()" class="form-select form-select-sm text-xs rounded-lg border-neutral-200 py-1 px-2 w-auto">
                        @foreach([15, 25, 50, 100] as $opt)
                            <option value="{{ $opt }}" {{ (int)$perPage === $opt ? 'selected' : '' }}>{{ $opt }}</option>
                        @endforeach
                    </select>
                </form>
            </div>
        </div>

        {{-- Mobile Cards for History --}}
        <div class="md:hidden p-3 space-y-2.5 bg-neutral-50/40">
            @forelse($historyRows as $row)
                <div class="bg-white border border-neutral-200 rounded-xl p-3 space-y-1.5 text-xs">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <span class="font-mono font-bold text-sm text-neutral-900">{{ $row['package_code'] }}</span>
                            @if(!empty($row['order_code']) && $row['order_code'] !== '-')
                                <span class="px-1.5 py-0.5 rounded bg-primary-50 text-primary-700 border border-primary-200 font-bold text-[11px]">{{ $row['order_code'] }}</span>
                            @endif
                        </div>
                        <span class="px-2 py-0.5 rounded-full bg-neutral-100 text-neutral-700 font-bold text-[11px]">{{ $row['total_items'] }} tấm</span>
                    </div>
                    <div class="font-semibold text-neutral-800">{{ $row['customer_name'] }}</div>
                    <div class="text-neutral-500 text-[11px]">Hạn: {{ $row['formatted_deadline'] ?? '—' }}</div>
                    <div class="text-neutral-500 flex items-center gap-1">
                        <iconify-icon icon="lucide:check-circle-2" class="text-emerald-600"></iconify-icon>
                        <span>Đã nhận: {{ $row['delivered_time'] }}</span>
                    </div>
                    @if(!empty($row['notes']) && $row['notes'] !== '-')
                        <div class="text-neutral-600 bg-neutral-50 rounded-lg px-2.5 py-1.5 border border-neutral-100">
                            {{ $row['notes'] }}
                        </div>
                    @endif
                </div>
            @empty
                <div class="py-10 text-center text-sm text-neutral-400">Chưa có lịch sử nhận hàng trong khoảng thời gian này.</div>
            @endforelse
        </div>

        {{-- Desktop Table for History --}}
        <div class="hidden md:block table-responsive overflow-x-auto">
            <table id="dispatchHistoryTable" class="table w-full text-xs text-left">
                <thead class="bg-neutral-100 text-neutral-600 uppercase font-bold text-[11px]">
                    <tr>
                        <th class="p-3">Mã kiện</th>
                        <th class="p-3">Mã đơn</th>
                        <th class="p-3">Khách hàng</th>
                        <th class="p-3 text-center">Hạn giao</th>
                        <th class="p-3 text-center">Tấm</th>
                        <th class="p-3" title="Giờ nhận hàng">Giờ nhận</th>
                        <th class="p-3">Ghi chú</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-100">
                    @forelse($historyRows as $row)
                    <tr class="hover:bg-neutral-50">
                        <td class="p-3 font-mono font-bold text-neutral-800">{{ $row['package_code'] }}</td>
                        <td class="p-3 font-semibold">{{ $row['order_code'] }}</td>
                        <td class="p-3">{{ $row['customer_name'] }}</td>
                        <td class="p-3 text-center whitespace-nowrap">
                            @if(!empty($row['formatted_deadline']))
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-neutral-100 text-neutral-700 border border-neutral-200">
                                    {{ $row['formatted_deadline'] }}
                                </span>
                            @else
                                <span class="text-neutral-400">—</span>
                            @endif
                        </td>
                        <td class="p-3 text-center font-bold">{{ $row['total_items'] }}</td>
                        <td class="p-3 text-neutral-500">{{ $row['delivered_time'] }}</td>
                        <td class="p-3 text-neutral-600 max-w-[200px] truncate" title="{{ $row['notes'] }}">{{ $row['notes'] }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="p-8 text-center text-neutral-400">Chưa có lịch sử nhận hàng trong khoảng thời gian này.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($historyRows->hasPages())
        <div class="p-4 border-t border-neutral-100">
            {{ $historyRows->links() }}
        </div>
        @endif
    </div>
</div>

{{-- Sticky bottom bulk confirm bar trên điện thoại khi tick chọn nhiều kiện --}}
<div id="mobileStickyBulkBar" class="hidden md:hidden fixed bottom-0 inset-x-0 z-40 bg-white/95 backdrop-blur-md border-t border-neutral-200 shadow-2xl px-3 py-2.5">
    <div class="flex items-center justify-between gap-2 max-w-lg mx-auto">
        <button type="button" onclick="clearAllDeliverySelections()"
            class="px-3 py-2.5 rounded-xl bg-neutral-100 hover:bg-neutral-200 text-neutral-700 text-xs font-bold shrink-0">
            Bỏ chọn (<span id="mobileSelectedDeliveryCount">0</span>)
        </button>
        <button type="button" onclick="confirmBulkDelivery()"
            class="flex-1 py-2.5 px-4 bg-emerald-600 hover:bg-emerald-700 active:scale-[0.99] text-white rounded-xl font-bold text-xs flex items-center justify-center gap-1.5 shadow-md">
            <iconify-icon icon="lucide:check-circle-2" class="text-base"></iconify-icon>
            <span>Xác nhận nhận đã chọn (<span id="mobileSelectedDeliveryCountBtn">0</span>)</span>
        </button>
    </div>
</div>

{{-- ======================================================== --}}
{{-- CAMERA SCANNER MODAL (HTML5QRCODE)                       --}}
{{-- ======================================================== --}}
<div id="scannerModal" class="fixed inset-0 bg-black/70 hidden flex items-center justify-center p-0 sm:p-4" style="z-index: 9999999 !important;">
    <div class="bg-white dark:bg-neutral-900 rounded-none sm:rounded-2xl max-w-md w-full overflow-hidden shadow-2xl flex flex-col h-[100dvh] sm:h-auto sm:max-h-[90vh]">
        <div class="p-3.5 sm:p-4 border-b border-neutral-200 flex items-center justify-between shrink-0">
            <h5 class="text-base font-bold text-neutral-900 dark:text-neutral-100 mb-0 flex items-center gap-2">
                <iconify-icon icon="lucide:camera" class="text-emerald-600"></iconify-icon>
                <span>Quét mã camera</span>
            </h5>
            <button type="button" onclick="stopCameraScanner()" class="text-neutral-400 hover:text-neutral-700 text-2xl leading-none p-1">
                <iconify-icon icon="lucide:x"></iconify-icon>
            </button>
        </div>
        <div class="p-3 sm:p-4 flex-1 min-h-0 flex items-center justify-center bg-black">
            <div id="reader" class="w-full max-w-[340px]"></div>
        </div>
        <div class="p-3.5 sm:p-4 border-t border-neutral-200 bg-neutral-50 flex justify-end shrink-0">
            <button type="button" onclick="stopCameraScanner()" class="btn bg-neutral-200 hover:bg-neutral-300 text-neutral-800 font-bold px-5 py-2.5 rounded-xl text-sm">
                Đóng Camera
            </button>
        </div>
    </div>
</div>

@push('scripts')
<script src="https://unpkg.com/html5-qrcode" type="text/javascript"></script>
<script>
    let html5QrScanner = null;
    let currentScannedPackageId = null;

    const deliveryCheckUrl = @json(route('processes.delivery.check'));
    const deliveryConfirmUrl = @json(route('processes.delivery.confirm'));
    const deliveryBulkConfirmUrl = @json(route('processes.delivery.bulk-confirm'));

    function playBeepSound() {
        try {
            const ctx = new (window.AudioContext || window.webkitAudioContext)();
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.frequency.value = 880;
            gain.gain.value = 0.15;
            osc.start();
            osc.stop(ctx.currentTime + 0.15);
        } catch (e) {}
    }

    function switchListTab(tabName) {
        const tabs = ['pending-delivery', 'history'];
        tabs.forEach(t => {
            const el = document.getElementById(t === 'pending-delivery' ? 'listTabPendingDelivery' : 'listTabHistory');
            const btn = document.getElementById(t === 'pending-delivery' ? 'btnSubTabPendingDelivery' : 'btnSubTabHistory');
            if (t === tabName) {
                el.classList.remove('hidden');
                btn.classList.add('active');
            } else {
                el.classList.add('hidden');
                btn.classList.remove('active');
            }
        });

        const bulkDelivery = document.getElementById('bulkDeliveryActions');
        if (bulkDelivery) {
            if (tabName === 'pending-delivery') {
                bulkDelivery.className = 'hidden sm:flex items-center gap-2';
            } else {
                bulkDelivery.className = 'hidden items-center gap-2';
            }
        }
        updateDeliverySelectedCount(tabName === 'pending-delivery');
    }

    document.addEventListener('DOMContentLoaded', () => {
        const inpDelivery = document.getElementById('delivery_qr_input');
        if (inpDelivery) {
            inpDelivery.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    triggerScanCheck(inpDelivery.value.trim());
                }
            });
        }
    });

    async function triggerScanCheck(code) {
        if (!code) return;
        playBeepSound();

        const isAutoConfirm = document.getElementById('delivery_auto_confirm').checked;
        const payload = {
            product_code: code,
            auto_confirm: isAutoConfirm ? 1 : 0,
            delivered_note: document.getElementById('delivery_notes').value,
        };

        try {
            const res = await fetch(deliveryCheckUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify(payload)
            });

            const data = await res.json();
            if (!res.ok) {
                alert(data.message || 'Lỗi kiểm tra mã kiện.');
                return;
            }

            if (isAutoConfirm && data.auto_confirmed) {
                alert(data.message || 'Xác nhận nhận hàng thành công!');
                window.location.reload();
                return;
            }

            renderPreviewBox(data.data);
        } catch (err) {
            alert('Lỗi kết nối máy chủ.');
        }
    }

    function renderPreviewBox(pData) {
        currentScannedPackageId = pData.package_id;

        const box = document.getElementById('deliveryPreviewBox');
        const btnConfirm = document.getElementById('btnConfirmDelivery');
        document.getElementById('deliveryPreviewTitle').innerText = 'Kiện: ' + (pData.package_code || pData.package_name || '-');
        document.getElementById('deliveryPreviewOrder').innerText = pData.order_code || '-';
        document.getElementById('deliveryPreviewCustomer').innerText = pData.customer_name || '-';
        document.getElementById('deliveryPreviewPhone').innerText = pData.customer_phone || '-';
        document.getElementById('deliveryPreviewTotalItems').innerText = (pData.total_items ?? '-') + ' tấm';
        document.getElementById('deliveryPreviewAddress').innerText = pData.delivery_address || '-';
        document.getElementById('deliveryPreviewStatus').innerText = pData.status_label || 'Chờ nhận hàng';

        if (btnConfirm) {
            if (pData.can_confirm) {
                btnConfirm.classList.remove('hidden');
                btnConfirm.classList.add('flex');
            } else {
                btnConfirm.classList.add('hidden');
                btnConfirm.classList.remove('flex');
            }
        }

        box.classList.remove('hidden');
        box.classList.add('flex');
        box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    async function confirmDeliveryAction() {
        if (!currentScannedPackageId) return;
        const res = await fetch(deliveryConfirmUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json'
            },
            body: JSON.stringify({
                package_id: currentScannedPackageId,
                delivered_note: document.getElementById('delivery_notes').value
            })
        });
        const data = await res.json();
        if (res.ok) {
            alert(data.message || 'Xác nhận nhận hàng thành công!');
            window.location.reload();
        } else {
            alert(data.message || 'Có lỗi xảy ra.');
        }
    }

    function quickSelectPackage(code) {
        document.getElementById('delivery_qr_input').value = code;
        triggerScanCheck(code);
    }

    function normalizeSearchText(str) {
        return (str || '')
            .toString()
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/đ/g, 'd')
            .trim();
    }

    function filterPendingDeliveryRows() {
        const input = document.getElementById('pendingDeliverySearch');
        const clearBtn = document.getElementById('btnClearPendingSearch');
        const countEl = document.getElementById('pendingDeliveryVisibleCount');
        const noMatchRow = document.getElementById('pendingDeliveryNoMatchRow');
        const noMatchMobile = document.getElementById('pendingDeliveryNoMatchMobile');
        const checkAll = document.getElementById('checkAllDelivery');
        const checkAllMobile = document.getElementById('checkAllDeliveryMobile');
        const rows = document.querySelectorAll('.pending-delivery-row');
        const cards = document.querySelectorAll('.pending-delivery-card');

        const rawQuery = input ? input.value : '';
        const query = normalizeSearchText(rawQuery);
        if (clearBtn) {
            clearBtn.classList.toggle('hidden', rawQuery.trim() === '');
        }

        let visibleCount = 0;
        rows.forEach(row => {
            const hay = normalizeSearchText(row.dataset.search || row.textContent || '');
            const matched = query === '' || hay.includes(query);
            row.classList.toggle('hidden', !matched);
            if (!matched) {
                const cb = row.querySelector('.delivery-checkbox');
                if (cb && cb.checked) cb.checked = false;
            } else {
                visibleCount++;
            }
        });

        cards.forEach(card => {
            const hay = normalizeSearchText(card.dataset.search || card.textContent || '');
            const matched = query === '' || hay.includes(query);
            card.classList.toggle('hidden', !matched);
            if (!matched) {
                const cb = card.querySelector('.delivery-checkbox-mobile');
                if (cb && cb.checked) cb.checked = false;
            }
        });

        if (countEl) countEl.textContent = visibleCount;
        const showEmpty = rows.length > 0 && visibleCount === 0;
        if (noMatchRow) noMatchRow.classList.toggle('hidden', !showEmpty);
        if (noMatchMobile) noMatchMobile.classList.toggle('hidden', !showEmpty);
        if (checkAll) checkAll.checked = false;
        if (checkAllMobile) checkAllMobile.checked = false;
        updateDeliverySelectedCount();
    }

    function clearPendingDeliverySearch() {
        const input = document.getElementById('pendingDeliverySearch');
        if (input) {
            input.value = '';
            filterPendingDeliveryRows();
        }
    }

    function onDeliveryCheckboxChange(packageId, checked) {
        document.querySelectorAll(`.delivery-checkbox[data-pkg-id="${packageId}"], .delivery-checkbox-mobile[data-pkg-id="${packageId}"]`)
            .forEach(cb => { cb.checked = checked; });
        syncMasterSelectAllState();
        updateDeliverySelectedCount();
    }

    function syncMasterSelectAllState() {
        const visibleDesktop = Array.from(document.querySelectorAll('.pending-delivery-row:not(.hidden) .delivery-checkbox'));
        const allChecked = visibleDesktop.length > 0 && visibleDesktop.every(cb => cb.checked);
        const checkAll = document.getElementById('checkAllDelivery');
        const checkAllMobile = document.getElementById('checkAllDeliveryMobile');
        if (checkAll) checkAll.checked = allChecked;
        if (checkAllMobile) checkAllMobile.checked = allChecked;
    }

    function toggleSelectAllDelivery(master) {
        const checked = Boolean(master.checked);
        document.querySelectorAll('.pending-delivery-row:not(.hidden) .delivery-checkbox').forEach(cb => {
            cb.checked = checked;
            const pkgId = cb.dataset.pkgId;
            if (pkgId) {
                document.querySelectorAll(`.delivery-checkbox-mobile[data-pkg-id="${pkgId}"]`).forEach(m => { m.checked = checked; });
            }
        });
        syncMasterSelectAllState();
        updateDeliverySelectedCount();
    }

    function clearAllDeliverySelections() {
        document.querySelectorAll('.delivery-checkbox, .delivery-checkbox-mobile, #checkAllDelivery, #checkAllDeliveryMobile')
            .forEach(cb => { cb.checked = false; });
        updateDeliverySelectedCount();
    }

    function updateDeliverySelectedCount(forcePendingTab) {
        const cnt = document.querySelectorAll('.delivery-checkbox:checked').length;
        const desktopCount = document.getElementById('selectedDeliveryCount');
        const mobileCount = document.getElementById('mobileSelectedDeliveryCount');
        const mobileBtnCount = document.getElementById('mobileSelectedDeliveryCountBtn');
        const stickyBar = document.getElementById('mobileStickyBulkBar');
        const isPendingVisible = typeof forcePendingTab === 'boolean'
            ? forcePendingTab
            : !document.getElementById('listTabPendingDelivery')?.classList.contains('hidden');

        if (desktopCount) desktopCount.innerText = cnt;
        if (mobileCount) mobileCount.innerText = cnt;
        if (mobileBtnCount) mobileBtnCount.innerText = cnt;
        if (stickyBar) {
            stickyBar.classList.toggle('hidden', !(cnt > 0 && isPendingVisible));
        }
    }

    async function confirmBulkDelivery() {
        const ids = Array.from(document.querySelectorAll('.delivery-checkbox:checked')).map(cb => parseInt(cb.value));
        if (ids.length === 0) {
            alert('Vui lòng chọn ít nhất 1 kiện để xác nhận nhận hàng.');
            return;
        }
        if (!confirm(`Xác nhận nhận hàng thành công cho ${ids.length} kiện hàng đã chọn?`)) return;

        const res = await fetch(deliveryBulkConfirmUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json'
            },
            body: JSON.stringify({
                package_ids: ids,
                delivered_note: document.getElementById('delivery_notes').value
            })
        });
        const data = await res.json();
        if (res.ok) {
            alert(data.message || 'Xác nhận nhận hàng thành công!');
            window.location.reload();
        } else {
            alert(data.message || 'Có lỗi xảy ra.');
        }
    }

    function startCameraScanner() {
        document.getElementById('delivery_qr_input')?.blur();
        const modal = document.getElementById('scannerModal');
        modal.classList.remove('hidden');

        html5QrScanner = new Html5Qrcode("reader");
        html5QrScanner.start(
            { facingMode: "environment" },
            {
                fps: 10,
                qrbox: (vw, vh) => {
                    const edge = Math.min(vw, vh);
                    const size = Math.max(150, Math.min(230, Math.floor(edge * 0.72)));
                    return { width: size, height: size };
                }
            },
            (decodedText) => {
                stopCameraScanner();
                document.getElementById('delivery_qr_input').value = decodedText;
                triggerScanCheck(decodedText);
            }
        ).catch(err => {
            alert('Không thể mở camera: ' + err);
            stopCameraScanner();
        });
    }

    function stopCameraScanner() {
        if (html5QrScanner) {
            html5QrScanner.stop().then(() => {
                html5QrScanner.clear();
                document.getElementById('scannerModal').classList.add('hidden');
            }).catch(() => {
                document.getElementById('scannerModal').classList.add('hidden');
            });
        } else {
            document.getElementById('scannerModal').classList.add('hidden');
        }
    }
    function openDispatchTvMode() {
        const pendingTab = document.getElementById('listTabPendingDelivery');
        const isHistory = pendingTab && pendingTab.classList.contains('hidden');
        if (isHistory) {
            openProcessTvMode({
                tableSelector: '#dispatchHistoryTable',
                title: 'Lịch sử nhận hàng',
                subtitle: 'Các kiện hàng đã bàn giao cho khách',
                hideActionCol: false,
            });
        } else {
            openProcessTvMode({
                tableSelector: '#dispatchPendingTable',
                title: 'Kiện chờ nhận hàng ({{ $pendingDeliveryCount }})',
                subtitle: 'Xếp ưu tiên theo bảng Sắp xếp đơn hàng',
                hideFirstCol: true,
                hideActionCol: true,
            });
        }
    }
</script>
@endpush

@include('processes.partials.tv_fullscreen_overlay')
@endsection
