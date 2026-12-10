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
        padding: 10px 18px;
        border-radius: 10px;
        font-weight: 700;
        font-size: 13px;
        transition: all 0.2s ease;
        display: inline-flex;
        align-items: center;
        gap: 8px;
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
</style>

<div class="-mt-4 mb-6">
    <p class="text-sm text-neutral-500 dark:text-neutral-400">
        Xác nhận <strong>Nhận hàng</strong> (bàn giao kiện cho khách/công trình). Khi tất cả các kiện trong đơn đã nhận đủ, hệ thống tự động chuyển đơn sang trạng thái Hoàn thành.
    </p>
</div>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    {{-- Left column: Nhận hàng (full width) --}}
    <div class="lg:col-span-12 flex flex-col gap-6">
        <div class="card bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-700 rounded-xl shadow-sm">
            <div class="card-body p-4 sm:p-6 flex flex-col gap-6">

                {{-- Header line --}}
                <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-neutral-100 dark:border-neutral-800">
                    <div class="flex items-center gap-3">
                        <span class="w-10 h-10 rounded-xl bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400 flex items-center justify-center text-xl shrink-0">
                            <iconify-icon icon="lucide:check-circle-2"></iconify-icon>
                        </span>
                        <div>
                            <h4 class="text-lg font-bold text-neutral-900 dark:text-neutral-100 mb-0">Nhận Hàng (Bàn giao khách)</h4>
                            <p class="text-xs text-neutral-500 mb-0">Quét mã QR / Barcode tem kiện, mã đơn hoặc linh kiện</p>
                        </div>
                    </div>
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">
                        <iconify-icon icon="lucide:zap" class="text-emerald-600 dark:text-emerald-400"></iconify-icon>
                        Tự động đổi trạng thái đơn
                    </span>
                </div>

                {{-- NHẬN HÀNG --}}
                <div id="sectionDeliveryMode" class="flex flex-col gap-5">
                    {{-- QR scan input --}}
                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                            <label for="delivery_qr_input" class="text-sm font-semibold text-neutral-700 dark:text-neutral-300">
                                Mã kiện cần xác nhận nhận (QR / Barcode)
                            </label>
                            <label class="inline-flex items-center gap-2 cursor-pointer text-xs font-semibold text-neutral-600">
                                <input type="checkbox" id="delivery_auto_confirm" class="rounded border-neutral-300 text-emerald-600 focus:ring-emerald-500" checked>
                                <span>Quét tự động xác nhận ngay</span>
                            </label>
                        </div>
                        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                            <div class="relative flex-grow">
                                <input type="text" id="delivery_qr_input"
                                    class="w-full pl-4 pr-10 py-3.5 border border-neutral-300 dark:border-neutral-700 rounded-xl bg-neutral-50 dark:bg-neutral-800 text-neutral-800 dark:text-neutral-100 focus:outline-none focus:ring-2 focus:ring-emerald-500 text-base font-mono font-bold"
                                    placeholder="Quét hoặc nhập mã kiện (VD: 261207001, PK1)...">
                                <span class="absolute right-3.5 top-1/2 -translate-y-1/2 text-neutral-400 pointer-events-none">
                                    <iconify-icon icon="lucide:qr-code" class="text-xl"></iconify-icon>
                                </span>
                            </div>
                            <button type="button" onclick="startCameraScanner()"
                                class="px-5 py-3.5 bg-emerald-600 hover:bg-emerald-700 active:scale-95 text-white rounded-xl flex items-center justify-center gap-2 font-bold text-sm transition-all whitespace-nowrap shadow-md flex-shrink-0">
                                <iconify-icon icon="lucide:camera" class="text-xl"></iconify-icon>
                                <span>Quét Camera</span>
                            </button>
                        </div>
                    </div>

                    {{-- Delivery Notes --}}
                    <div>
                        <label for="delivery_notes" class="block text-xs font-semibold text-neutral-700 dark:text-neutral-300 mb-1.5">
                            Ghi chú nhận hàng (Người nhận ký, tình trạng hàng...)
                        </label>
                        <input type="text" id="delivery_notes"
                            class="w-full px-4 py-2.5 border border-neutral-300 dark:border-neutral-700 rounded-xl bg-neutral-50 dark:bg-neutral-800 text-sm"
                            placeholder="Ví dụ: Khách đã ký nhận nguyên vẹn, đủ hàng...">
                    </div>

                    {{-- Preview Box for Delivery --}}
                    <div id="deliveryPreviewBox" class="hidden p-4 rounded-xl border border-emerald-200 bg-emerald-50/50 dark:bg-emerald-950/20 flex-col gap-4">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-emerald-100 pb-3">
                            <div>
                                <span class="text-xs font-bold text-emerald-600 uppercase tracking-wider">Thông tin kiện nhận hàng</span>
                                <h5 id="deliveryPreviewTitle" class="text-base font-bold text-neutral-900 mb-0">Mã kiện: -</h5>
                            </div>
                            <span id="deliveryPreviewStatus" class="px-3 py-1 rounded-full text-xs font-bold bg-blue-100 text-blue-800">Chờ nhận hàng</span>
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 text-xs">
                            <div><strong>Mã đơn:</strong> <span id="deliveryPreviewOrder">-</span></div>
                            <div><strong>Khách hàng:</strong> <span id="deliveryPreviewCustomer">-</span></div>
                            <div><strong>Số điện thoại:</strong> <span id="deliveryPreviewPhone">-</span></div>
                            <div><strong>Số tấm:</strong> <span id="deliveryPreviewTotalItems">-</span></div>
                            <div class="col-span-2"><strong>Địa chỉ giao:</strong> <span id="deliveryPreviewAddress">-</span></div>
                        </div>
                        <button type="button" id="btnConfirmDelivery" onclick="confirmDeliveryAction()"
                            class="w-full py-3 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl flex items-center justify-center gap-2 shadow-sm transition-all text-sm">
                            <iconify-icon icon="lucide:check-circle-2" class="text-lg"></iconify-icon>
                            <span>Xác Nhận Khách Đã Nhận Hàng Thành Công</span>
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
<div class="mt-8 card bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-700 rounded-xl shadow-sm overflow-hidden">
    {{-- Sub-tabs header --}}
    <div class="p-4 sm:px-6 sm:py-4 border-b border-neutral-200 dark:border-neutral-700 bg-neutral-50 dark:bg-neutral-800/50 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" onclick="switchListTab('pending-delivery')" id="btnSubTabPendingDelivery"
                class="logistics-subtab-btn {{ $isHistoryTab ? '' : 'active' }}">
                <iconify-icon icon="lucide:package"></iconify-icon>
                <span>Kiện chờ nhận hàng ({{ $pendingDeliveryCount }})</span>
            </button>
            <button type="button" onclick="switchListTab('history')" id="btnSubTabHistory"
                class="logistics-subtab-btn {{ $isHistoryTab ? 'active' : '' }}">
                <iconify-icon icon="lucide:history"></iconify-icon>
                <span>Lịch sử nhận hàng</span>
            </button>
        </div>

        {{-- Bulk actions --}}
        <div id="bulkDeliveryActions" class="{{ $isHistoryTab ? 'hidden' : 'flex' }} items-center gap-2">
            <button type="button" onclick="confirmBulkDelivery()" class="btn btn-sm bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-3 py-1.5 text-xs font-bold flex items-center gap-1.5">
                <iconify-icon icon="lucide:check-circle-2"></iconify-icon>
                <span>Xác nhận nhận đã chọn (<span id="selectedDeliveryCount">0</span>)</span>
            </button>
        </div>
    </div>

    {{-- TAB 1: Danh sách kiện chờ nhận hàng --}}
    <div id="listTabPendingDelivery" class="{{ $isHistoryTab ? 'hidden' : 'block' }}">
        <div class="p-4 border-b border-neutral-100 dark:border-neutral-800 flex flex-wrap items-center justify-between gap-3 bg-white dark:bg-neutral-900">
            <div class="flex items-center gap-2 flex-1 min-w-[260px] max-w-xl">
                <div class="relative flex-1">
                    <iconify-icon icon="lucide:search" class="absolute left-3 top-1/2 -translate-y-1/2 text-neutral-400 text-base pointer-events-none"></iconify-icon>
                    <input type="text" id="pendingDeliverySearch"
                        oninput="filterPendingDeliveryRows()"
                        placeholder="Tìm theo mã kiện, mã đơn, tên khách, SĐT, địa chỉ..."
                        class="form-control text-xs py-2 pl-9 pr-8 rounded-lg w-full border border-neutral-300 dark:border-neutral-700">
                    <button type="button" id="btnClearPendingSearch" onclick="clearPendingDeliverySearch()"
                        class="hidden absolute right-2.5 top-1/2 -translate-y-1/2 text-neutral-400 hover:text-neutral-700">
                        <iconify-icon icon="lucide:x" class="text-sm"></iconify-icon>
                    </button>
                </div>
            </div>
            <div class="text-xs text-neutral-500 font-medium">
                Hiển thị <strong id="pendingDeliveryVisibleCount" class="text-neutral-800 dark:text-neutral-200">{{ count($pendingDeliveryRows) }}</strong> / {{ count($pendingDeliveryRows) }} kiện
            </div>
        </div>
        <div class="table-responsive overflow-x-auto">
            <table class="table w-full text-xs text-left">
                <thead class="bg-neutral-100 text-neutral-600 uppercase font-bold text-[11px]">
                    <tr>
                        <th class="p-3 w-10 text-center"><input type="checkbox" id="checkAllDelivery" onchange="toggleSelectAllDelivery(this)" class="rounded"></th>
                        <th class="p-3">Mã kiện</th>
                        <th class="p-3">Mã đơn</th>
                        <th class="p-3">Khách hàng</th>
                        <th class="p-3">SĐT người nhận</th>
                        <th class="p-3">Địa chỉ công trình</th>
                        <th class="p-3 text-center">Số tấm</th>
                        <th class="p-3">Giờ đóng gói</th>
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
                    <tr class="pending-delivery-row hover:bg-neutral-50" data-search="{{ mb_strtolower($searchBlob) }}">
                        <td class="p-3 text-center">
                            <input type="checkbox" class="delivery-checkbox rounded" value="{{ $row['package_id'] }}" onchange="updateDeliverySelectedCount()">
                        </td>
                        <td class="p-3 font-mono font-bold text-emerald-600">{{ $row['package_code'] }}</td>
                        <td class="p-3 font-semibold">{{ $row['order_code'] }}</td>
                        <td class="p-3 font-semibold">{{ $row['customer_name'] }}</td>
                        <td class="p-3">{{ $row['customer_phone'] }}</td>
                        <td class="p-3 max-w-[220px] truncate" title="{{ $row['delivery_address'] }}">{{ $row['delivery_address'] }}</td>
                        <td class="p-3 text-center"><span class="px-2 py-0.5 rounded bg-neutral-100 font-bold">{{ $row['total_items'] }}</span></td>
                        <td class="p-3 text-neutral-500">{{ $row['packed_time'] ?? '-' }}</td>
                        <td class="p-3 text-center">
                            <button type="button" onclick="quickSelectPackage('{{ $row['package_code'] }}')" class="btn btn-xs bg-emerald-50 text-emerald-600 hover:bg-emerald-600 hover:text-white rounded px-2.5 py-1 font-bold whitespace-nowrap">
                                Xác nhận nhận
                            </button>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="9" class="p-8 text-center text-neutral-400">Không có kiện nào đang chờ nhận hàng.</td>
                    </tr>
                    @endforelse
                    <tr id="pendingDeliveryNoMatchRow" class="hidden">
                        <td colspan="9" class="p-8 text-center text-neutral-400">Không tìm thấy kiện nào phù hợp với từ khóa.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    {{-- TAB 2: Lịch sử nhận hàng --}}
    <div id="listTabHistory" class="{{ $isHistoryTab ? 'block' : 'hidden' }}">
        <div class="p-4 border-b border-neutral-100 flex flex-wrap items-center justify-between gap-3">
            <form method="GET" action="{{ route('processes.dispatch') }}" class="flex items-center gap-2">
                <input type="hidden" name="per_page" value="{{ $perPage }}">
                @if(request()->filled('date_preset'))<input type="hidden" name="date_preset" value="{{ request('date_preset') }}">@endif
                @if(request()->filled('start_date'))<input type="hidden" name="start_date" value="{{ request('start_date') }}">@endif
                @if(request()->filled('end_date'))<input type="hidden" name="end_date" value="{{ request('end_date') }}">@endif
                <input type="text" name="search" value="{{ $search }}" placeholder="Tìm mã kiện, mã đơn, tên khách, SĐT, địa chỉ..." class="form-control text-xs py-1.5 px-3 rounded-lg w-72">
                <button type="submit" class="btn btn-sm bg-neutral-800 text-white rounded-lg px-3 py-1.5 text-xs font-semibold">Tìm kiếm</button>
            </form>
            <div class="flex flex-wrap items-center gap-3">
                <x-date-filter :action="route('processes.dispatch')" />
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
        <div class="table-responsive overflow-x-auto">
            <table class="table w-full text-xs text-left">
                <thead class="bg-neutral-100 text-neutral-600 uppercase font-bold text-[11px]">
                    <tr>
                        <th class="p-3">Mã kiện</th>
                        <th class="p-3">Mã đơn</th>
                        <th class="p-3">Khách hàng</th>
                        <th class="p-3 text-center">Số tấm</th>
                        <th class="p-3">Giờ nhận hàng</th>
                        <th class="p-3">Ghi chú</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-100">
                    @forelse($historyRows as $row)
                    <tr class="hover:bg-neutral-50">
                        <td class="p-3 font-mono font-bold text-neutral-800">{{ $row['package_code'] }}</td>
                        <td class="p-3 font-semibold">{{ $row['order_code'] }}</td>
                        <td class="p-3">{{ $row['customer_name'] }}</td>
                        <td class="p-3 text-center font-bold">{{ $row['total_items'] }}</td>
                        <td class="p-3 text-neutral-500">{{ $row['delivered_time'] }}</td>
                        <td class="p-3 text-neutral-600 max-w-[200px] truncate" title="{{ $row['notes'] }}">{{ $row['notes'] }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="p-8 text-center text-neutral-400">Chưa có lịch sử nhận hàng trong khoảng thời gian này.</td>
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

{{-- ======================================================== --}}
{{-- CAMERA SCANNER MODAL (HTML5QRCODE)                       --}}
{{-- ======================================================== --}}
<div id="scannerModal" class="fixed inset-0 z-50 bg-black/70 hidden flex items-center justify-center p-4">
    <div class="bg-white dark:bg-neutral-900 rounded-2xl max-w-md w-full overflow-hidden shadow-2xl flex flex-col" style="display: flex; flex-direction: column; flex: 1 1 auto; min-height: 0; margin: 0;">
        <div class="p-4 border-b border-neutral-200 flex items-center justify-between">
            <h5 class="text-base font-bold text-neutral-900 dark:text-neutral-100 mb-0 flex items-center gap-2">
                <iconify-icon icon="lucide:camera" class="text-emerald-600"></iconify-icon>
                <span>Quét mã camera</span>
            </h5>
            <button type="button" onclick="stopCameraScanner()" class="text-neutral-400 hover:text-neutral-700 text-xl leading-none">
                <iconify-icon icon="lucide:x"></iconify-icon>
            </button>
        </div>
        <div class="p-4 flex-grow flex items-center justify-center bg-black/5" style="flex: 1 1 auto; min-height: 0; overflow-y: auto;">
            <div id="reader" style="width: 100%; min-height: 280px;"></div>
        </div>
        <div class="p-4 border-t border-neutral-200 bg-neutral-50 flex justify-end" style="flex-shrink: 0;">
            <button type="button" onclick="stopCameraScanner()" class="btn btn-sm bg-neutral-200 hover:bg-neutral-300 text-neutral-700 font-bold px-4 py-2 rounded-lg">
                Đóng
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
        if (tabName === 'pending-delivery') {
            bulkDelivery.classList.remove('hidden');
            bulkDelivery.classList.add('flex');
        } else {
            bulkDelivery.classList.add('hidden');
            bulkDelivery.classList.remove('flex');
        }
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
        const checkAll = document.getElementById('checkAllDelivery');
        const rows = document.querySelectorAll('.pending-delivery-row');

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

        if (countEl) countEl.textContent = visibleCount;
        if (noMatchRow) {
            noMatchRow.classList.toggle('hidden', !(rows.length > 0 && visibleCount === 0));
        }
        if (checkAll) checkAll.checked = false;
        updateDeliverySelectedCount();
    }

    function clearPendingDeliverySearch() {
        const input = document.getElementById('pendingDeliverySearch');
        if (input) {
            input.value = '';
            filterPendingDeliveryRows();
            input.focus();
        }
    }

    function toggleSelectAllDelivery(master) {
        document.querySelectorAll('.pending-delivery-row:not(.hidden) .delivery-checkbox').forEach(cb => cb.checked = master.checked);
        updateDeliverySelectedCount();
    }

    function updateDeliverySelectedCount() {
        const cnt = document.querySelectorAll('.delivery-checkbox:checked').length;
        document.getElementById('selectedDeliveryCount').innerText = cnt;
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
        const modal = document.getElementById('scannerModal');
        modal.classList.remove('hidden');

        html5QrScanner = new Html5Qrcode("reader");
        html5QrScanner.start(
            { facingMode: "environment" },
            { fps: 10, qrbox: { width: 250, height: 250 } },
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
</script>
@endpush
@endsection
