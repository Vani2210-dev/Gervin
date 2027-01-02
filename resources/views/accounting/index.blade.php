@extends('layout.layout')
@php
    $title    = 'Kế toán';
    $subTitle = 'Danh sách thu, chi tiền';
@endphp

@section('content')

<style>
    .stats-custom-grid {
        display: grid;
        grid-template-columns: repeat(1, minmax(0, 1fr));
        gap: 16px;
    }
    @media (min-width: 768px) {
        .stats-custom-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }
    @media (min-width: 1280px) {
        .stats-custom-grid {
            grid-template-columns: repeat(6, minmax(0, 1fr));
        }
    }
</style>

<div class="grid grid-cols-12 gap-y-6">
    <div class="col-span-12">
        {{-- Statistics Grid --}}
        <div class="stats-custom-grid">
            <!-- Card 1: Tổng số chứng từ -->
            <div class="bg-white border border-neutral-200 rounded-2xl p-4 shadow-sm flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-primary-50 flex items-center justify-center text-primary-600 text-xl flex-shrink-0">
                    <iconify-icon icon="solar:documents-bold-duotone"></iconify-icon>
                </div>
                <div class="min-w-0">
                    <div class="text-xs text-neutral-500 font-medium mb-0.5 truncate">
                        Số chứng từ
                        <span style="font-size: 9px;" class="font-normal text-neutral-400 capitalize">({{ $dateLabel }})</span>
                    </div>
                    <div class="text-lg font-bold text-neutral-800">{{ number_format($totalVouchersCount, 0, ',', '.') }} CT</div>
                </div>
            </div>

            <!-- Card 2: Tổng thu -->
            <div class="bg-white border border-neutral-200 rounded-2xl p-4 shadow-sm flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-success-50 flex items-center justify-center text-success-600 text-xl flex-shrink-0">
                    <iconify-icon icon="lucide:arrow-down-left"></iconify-icon>
                </div>
                <div class="min-w-0">
                    <div class="text-xs text-neutral-500 font-medium mb-0.5 truncate">
                        Tổng thu
                        <span style="font-size: 9px;" class="font-normal text-neutral-400 capitalize">({{ $dateLabel }})</span>
                    </div>
                    <div class="text-lg font-bold text-success-700 truncate">{{ number_format($totalInSum, 0, ',', '.') }}₫</div>
                </div>
            </div>

            <!-- Card 3: Tổng chi -->
            <div class="bg-white border border-neutral-200 rounded-2xl p-4 shadow-sm flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-danger-50 flex items-center justify-center text-danger-600 text-xl flex-shrink-0">
                    <iconify-icon icon="lucide:arrow-up-right"></iconify-icon>
                </div>
                <div class="min-w-0">
                    <div class="text-xs text-neutral-500 font-medium mb-0.5 truncate">
                        Tổng chi
                        <span style="font-size: 9px;" class="font-normal text-neutral-400 capitalize">({{ $dateLabel }})</span>
                    </div>
                    <div class="text-lg font-bold text-danger-600 truncate">{{ number_format($totalOutSum, 0, ',', '.') }}₫</div>
                </div>
            </div>

            <!-- Card 4: Thu - Chi ròng -->
            <div class="bg-white border border-neutral-200 rounded-2xl p-4 shadow-sm flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-indigo-50 flex items-center justify-center text-indigo-600 text-xl flex-shrink-0">
                    <iconify-icon icon="lucide:wallet"></iconify-icon>
                </div>
                <div class="min-w-0">
                    <div class="text-xs text-neutral-500 font-medium mb-0.5 truncate">
                        Thu - Chi ròng
                        <span style="font-size: 9px;" class="font-normal text-neutral-400 capitalize">({{ $dateLabel }})</span>
                    </div>
                    <div class="text-lg font-bold text-indigo-700 truncate">{{ number_format($netAmountSum, 0, ',', '.') }}₫</div>
                </div>
            </div>

            <!-- Card 5: Đã liên kết KH -->
            <div class="bg-white border border-neutral-200 rounded-2xl p-4 shadow-sm flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-blue-50 flex items-center justify-center text-blue-600 text-xl flex-shrink-0">
                    <iconify-icon icon="lucide:link-2"></iconify-icon>
                </div>
                <div class="min-w-0">
                    <div class="text-xs text-neutral-500 font-medium mb-0.5 truncate">Đã liên kết KH</div>
                    <div class="text-lg font-bold text-neutral-800 truncate">{{ number_format($linkedCount, 0, ',', '.') }} CT</div>
                </div>
            </div>

            <!-- Card 6: Chưa liên kết KH -->
            <div class="bg-white border border-neutral-200 rounded-2xl p-4 shadow-sm flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-amber-50 flex items-center justify-center text-amber-600 text-xl flex-shrink-0">
                    <iconify-icon icon="lucide:unlink"></iconify-icon>
                </div>
                <div class="min-w-0">
                    <div class="text-xs text-neutral-500 font-medium mb-0.5 truncate">Khác / Chưa LK</div>
                    <div class="text-lg font-bold text-neutral-800 truncate">{{ number_format($unlinkedCount, 0, ',', '.') }} CT</div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-span-12">
        <div class="card h-full rounded-xl border-0 overflow-hidden">
            {{-- Header --}}
            <div class="card-header border-b border-neutral-200 bg-white py-4 px-6 flex flex-col gap-3">
                {{-- Tầng 1: Tìm kiếm & Nút hành động chính --}}
                <div class="flex items-center justify-between flex-wrap gap-3">
                    <div class="flex items-center flex-wrap gap-2">
                        <form method="GET" action="{{ route('accounting.index') }}" class="navbar-search">
                            @foreach(\App\Support\ExcelFilterHelper::flattenQueryParams(request()->except(['search', 'page'])) as $qp)
                                <input type="hidden" name="{{ $qp['name'] }}" value="{{ $qp['value'] }}">
                            @endforeach
                            <div class="relative">
                                <iconify-icon icon="solar:magnifer-linear" class="absolute left-3 top-1/2 -translate-y-1/2 text-neutral-400 text-base"></iconify-icon>
                                <input type="text" name="search" class="form-control form-control-sm border-neutral-200 rounded-lg pl-9 pr-3 w-60 md:w-72" placeholder="Tìm số CT, mã/tên ĐT, diễn giải, STK..." value="{{ $search }}">
                            </div>
                        </form>

                        <button type="button" onclick="openModal('filter-modal')"
                            class="btn bg-light-600 text-xs btn-sm px-3 py-2 rounded-lg flex items-center gap-2 font-medium text-neutral-700 hover:bg-neutral-200 transition">
                            <iconify-icon icon="solar:filter-outline" class="text-base"></iconify-icon>
                            Lọc nâng cao
                        </button>

                        @if(request()->filled('search') || request()->filled('filter_customer_id') || request()->filled('filter_market_group_id') || request()->filled('filter_link_status') || request()->filled('filter_invoice_status') || request()->filled('filter_direction') || request()->filled('filter_bank_account') || request()->filled('start_date') || request()->filled('end_date') || (request('date_preset') && request('date_preset') !== 'all') || ($dateMode !== 'all' && request()->filled('date_mode')) || !empty(\App\Support\ExcelFilterHelper::parseFilters(request())) || request()->filled('excel_sort_col'))
                        <a href="{{ route('accounting.index') }}" class="btn text-xs btn-sm px-3 py-2 rounded-lg flex items-center gap-1 text-danger-600 bg-danger-50 hover:bg-danger-100 transition">
                            <iconify-icon icon="solar:close-circle-outline" class="text-base"></iconify-icon>
                            Xóa lọc
                        </a>
                        @endif

                        @can('delete accounting')
                        <button type="button" id="bulkDeleteAccountingBtn" onclick="submitBulkDeleteAccounting()"
                            class="hidden btn text-xs btn-sm px-3 py-2 rounded-lg items-center gap-1.5 bg-danger-600 hover:bg-danger-700 text-white font-semibold transition">
                            <iconify-icon icon="lucide:trash-2" class="text-sm"></iconify-icon>
                            <span>Xóa đã chọn (<span id="bulkSelectedCount">0</span>)</span>
                        </button>
                        @endcan
                    </div>

                    <div class="flex items-center gap-2 flex-wrap">
                        <div class="relative inline-block text-left" id="accounting-utilities-wrapper">
                            <button type="button" id="accounting-utilities-btn" onclick="toggleAccountingUtilitiesMenu(event)"
                                class="btn border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-800 hover:bg-neutral-50 text-neutral-700 text-xs btn-sm px-3 py-2 rounded-lg flex items-center gap-1.5 shadow-2xs font-semibold transition cursor-pointer"
                                aria-haspopup="true" aria-expanded="false">
                                <iconify-icon icon="solar:widget-4-bold-duotone" class="text-base text-primary-600"></iconify-icon>
                                <span>Tiện ích</span>
                                <iconify-icon icon="lucide:chevron-down" class="text-xs text-neutral-400 transition-transform duration-150" id="accounting-utilities-chevron"></iconify-icon>
                            </button>

                            <div id="accounting-utilities-menu"
                                class="hidden absolute right-0 mt-1.5 w-64 bg-white dark:bg-neutral-800 border border-neutral-200 dark:border-neutral-700 rounded-xl shadow-xl py-1.5 text-left"
                                style="z-index: 9999;">
                                <div class="px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-neutral-400">Xuất dữ liệu</div>
                                <a href="{{ route('accounting.export', request()->query()) }}"
                                    onclick="closeAccountingUtilitiesMenu()"
                                    class="w-full px-3 py-2 text-xs text-neutral-700 hover:bg-emerald-50 flex items-center gap-2.5 transition">
                                    <span class="w-7 h-7 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                                        <iconify-icon icon="solar:file-spreadsheet-bold" class="text-base"></iconify-icon>
                                    </span>
                                    <div class="min-w-0">
                                        <div class="font-semibold text-neutral-800">Xuất Excel</div>
                                        <div class="text-[11px] text-neutral-500 truncate">Theo bộ lọc hiện tại</div>
                                    </div>
                                </a>
                                <a href="{{ route('accounting.sample') }}"
                                    onclick="closeAccountingUtilitiesMenu()"
                                    class="w-full px-3 py-2 text-xs text-neutral-700 hover:bg-blue-50 flex items-center gap-2.5 transition">
                                    <span class="w-7 h-7 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                                        <iconify-icon icon="solar:download-minimalistic-bold" class="text-base"></iconify-icon>
                                    </span>
                                    <div class="min-w-0">
                                        <div class="font-semibold text-neutral-800">Tải file Excel mẫu</div>
                                        <div class="text-[11px] text-neutral-500 truncate">Chuẩn cột DANH SÁCH THU, CHI TIỀN</div>
                                    </div>
                                </a>

                                @can('edit accounting')
                                <div class="my-1 border-t border-neutral-100"></div>
                                <div class="px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-neutral-400">Liên kết đối tượng</div>
                                <form method="POST" action="{{ route('accounting.relink-customers') }}" class="m-0">
                                    @csrf
                                    <button type="submit" onclick="closeAccountingUtilitiesMenu()"
                                        class="w-full px-3 py-2 text-xs text-neutral-700 hover:bg-indigo-50 flex items-center gap-2.5 transition text-left">
                                        <span class="w-7 h-7 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                                            <iconify-icon icon="lucide:refresh-cw" class="text-base"></iconify-icon>
                                        </span>
                                        <div class="min-w-0">
                                            <div class="font-semibold text-neutral-800">Quét lại mã Khách hàng</div>
                                            <div class="text-[11px] text-neutral-500 truncate">Khớp Mã đối tượng với Mã KH</div>
                                        </div>
                                    </button>
                                </form>
                                @endcan
                            </div>
                        </div>

                        <x-table-column-toggle table-id="accountingTable" />

                        @can('issue invoice')
                        <button type="button" id="accountingExportInvoiceBtn" onclick="goToOrdersForInvoice()"
                            class="btn bg-indigo-600 hover:bg-indigo-700 text-white text-xs btn-sm px-3 py-2 rounded-lg flex items-center gap-1.5 transition shadow-sm font-semibold"
                            title="Chọn dòng tiền (tùy chọn) rồi chuyển sang Đơn hàng để tổng hợp xuất hóa đơn V-Invoice">
                            <iconify-icon icon="hugeicons:invoice-03" class="text-base"></iconify-icon>
                            <span id="accountingInvoiceBtnLabel">Xuất hóa đơn</span>
                        </button>
                        @endcan

                        @can('add accounting')
                        <button type="button" onclick="openModal('import-accounting-modal')"
                            class="btn btn-success text-xs btn-sm px-3 py-2 rounded-lg flex items-center gap-2 transition shadow-sm font-semibold">
                            <iconify-icon icon="solar:upload-minimalistic-bold" class="text-base"></iconify-icon>
                            Import Excel
                        </button>
                        <button type="button" onclick="openCreateVoucherModal()"
                            class="btn btn-primary text-xs btn-sm px-3 py-2 rounded-lg flex items-center gap-2 transition shadow-sm font-semibold">
                            <iconify-icon icon="ic:baseline-plus" class="text-base"></iconify-icon>
                            Thêm chứng từ
                        </button>
                        @endcan
                    </div>
                </div>

                {{-- Tầng 2: Bộ lọc thời gian & Hiển thị --}}
                <div class="flex items-center justify-between flex-wrap gap-2">
                    <div class="flex items-center flex-wrap gap-2">
                        <x-date-filter :action="route('accounting.index')" />
                        <span class="inline-flex items-center gap-1 text-[11px] text-neutral-500 bg-neutral-100 px-2.5 py-1 rounded-lg border border-neutral-200">
                            <iconify-icon icon="lucide:info" class="text-xs text-primary-600"></iconify-icon>
                            <span>Chỉ đối chiếu &amp; liên kết Mã KH, không cộng/trừ công nợ bên Khách hàng</span>
                        </span>
                    </div>

                    <div class="flex items-center gap-2">
                        <span class="text-xs font-medium text-secondary-light mb-0">Hiển thị</span>
                        <form method="GET" action="{{ route('accounting.index') }}" id="perPageForm">
                            @foreach(\App\Support\ExcelFilterHelper::flattenQueryParams(request()->except(['per_page', 'page'])) as $qp)
                                <input type="hidden" name="{{ $qp['name'] }}" value="{{ $qp['value'] }}">
                            @endforeach
                            <select name="per_page" class="form-select form-select-sm w-auto border-neutral-200 rounded-lg py-1 px-2 text-xs"
                                onchange="document.getElementById('perPageForm').submit()">
                                @foreach([10, 25, 50, 100, 200, 500] as $option)
                                <option value="{{ $option }}" {{ $perPage == $option ? 'selected' : '' }}>{{ $option }}</option>
                                @endforeach
                            </select>
                        </form>
                    </div>
                </div>
            </div>

            {{-- Flash messages --}}
            @if(session('success'))
            <div class="alert alert-success bg-success-50 text-success-600 border border-success-200 rounded-lg p-4 mx-6 mt-4">
                {{ session('success') }}
            </div>
            @endif
            @if(session('warning'))
            <div class="alert alert-warning bg-amber-50 text-amber-800 border border-amber-200 rounded-lg p-4 mx-6 mt-4 text-xs font-medium">
                {{ session('warning') }}
            </div>
            @endif
            @if(session('error'))
            <div class="alert alert-danger bg-danger-50 text-danger-600 border border-danger-200 rounded-lg p-4 mx-6 mt-4">
                {{ session('error') }}
            </div>
            @endif

            {{-- Table --}}
            <div class="p-1">
                <div class="table-responsive scroll-sm">
                    <table class="table bordered-table sm-table mb-0 min-w-[1400px]" id="accountingTable" data-excel-server-url="{{ route('accounting.excel-values') }}">
                        <thead>
                            @php
                                $canSelectAccountingRows = auth()->user()->can('delete accounting') || auth()->user()->can('issue invoice');
                            @endphp
                            <tr>
                                @if($canSelectAccountingRows)
                                <th scope="col" class="text-center" style="width: 40px;">
                                    <input type="checkbox" id="bulkSelectAllAccounting" class="form-check-input rounded border-neutral-300 text-primary-600">
                                </th>
                                @endif
                                <th scope="col">STT</th>
                                <th scope="col" class="whitespace-nowrap" data-excel-col="accounting_date" data-column-key="Ngày hạch toán" title="Ngày hạch toán">Ngày HT</th>
                                <th scope="col" class="whitespace-nowrap" data-excel-col="voucher_code" data-column-key="Số chứng từ" title="Số chứng từ">Số CT</th>
                                <th scope="col" data-excel-col="description" data-column-key="Diễn giải" title="Diễn giải">Diễn giải</th>
                                <th scope="col" class="whitespace-nowrap" data-excel-col="object_code" data-column-key="Mã đối tượng" title="Mã đối tượng">Mã ĐT</th>
                                <th scope="col" data-excel-col="object_name" data-column-key="Đối tượng" title="Tên đối tượng trên file">Đối tượng</th>
                                <th scope="col" data-excel-col="customer_name" data-column-key="Khách hàng liên kết" title="Khách hàng liên kết trong Gervin">Khách hàng (Gervin)</th>
                                <th scope="col" data-excel-col="market_groups" data-column-key="Nhóm khách hàng" title="Nhóm thị trường của khách hàng liên kết">Nhóm</th>
                                <th scope="col" data-excel-col="address" data-column-key="Địa chỉ" title="Địa chỉ">Địa chỉ</th>
                                <th scope="col" class="text-right whitespace-nowrap" data-excel-col="amount" data-column-key="Số tiền" title="Số tiền">Số tiền</th>
                                <th scope="col" class="text-center whitespace-nowrap" data-excel-col="invoice_status" data-column-key="Trạng thái xuất hóa đơn" title="Trạng thái xuất hóa đơn điện tử">Trạng thái HĐ</th>
                                <th scope="col" class="whitespace-nowrap" data-excel-col="invoice_no" data-column-key="Số hóa đơn đầu ra" title="Số hóa đơn đầu ra V-Invoice">Số HĐ đầu ra</th>
                                <th scope="col" class="whitespace-nowrap" data-excel-col="bank_account" data-column-key="Số tài khoản NH" title="Số tài khoản ngân hàng">STK NH</th>
                                <th scope="col" class="whitespace-nowrap" data-excel-col="nhanh_voucher_code" data-column-key="Số chứng từ nhanh.vn" title="Số chứng từ nhanh.vn">Số CT nhanh.vn</th>
                                @if(auth()->user()->can('edit accounting') || auth()->user()->can('delete accounting'))
                                <th scope="col" class="text-center whitespace-nowrap" data-column-key="Hành động" title="Thao tác">Thao tác</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($vouchers as $v)
                            @php $stt = $vouchers->firstItem() + $loop->index; @endphp
                            <tr>
                                @if($canSelectAccountingRows)
                                <td class="text-center">
                                    <input type="checkbox"
                                        value="{{ $v->id }}"
                                        data-amount="{{ (float) $v->amount }}"
                                        data-customer-id="{{ $v->customer_id ?? '' }}"
                                        class="bulk-accounting-checkbox form-check-input rounded border-neutral-300 text-primary-600">
                                </td>
                                @endif
                                <td>{{ $stt }}</td>
                                <td class="whitespace-nowrap font-medium text-neutral-700">
                                    {{ $v->accounting_date ? $v->accounting_date->format('d/m/Y') : '—' }}
                                </td>
                                <td class="whitespace-nowrap">
                                    <span class="font-semibold text-neutral-900">{{ $v->voucher_code ?: '—' }}</span>
                                </td>
                                <td>
                                    <div class="max-w-[220px] truncate text-neutral-700" title="{{ $v->description }}">{{ $v->description ?: '—' }}</div>
                                </td>
                                <td class="whitespace-nowrap">
                                    @if($v->object_code)
                                        <span class="px-2 py-0.5 rounded text-xs font-semibold {{ $v->customer ? 'bg-primary-50 text-primary-700 border border-primary-200' : 'bg-neutral-100 text-neutral-700 border border-neutral-200' }}">
                                            {{ $v->object_code }}
                                        </span>
                                    @else
                                        <span class="text-neutral-400">—</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="max-w-[200px] truncate font-medium text-neutral-800" title="{{ $v->object_name }}">{{ $v->object_name ?: '—' }}</div>
                                </td>
                                <td class="whitespace-nowrap">
                                    @if($v->customer)
                                        <a href="{{ route('customers.show', $v->customer->id) }}" target="_blank"
                                           class="inline-flex items-center gap-1.5 text-xs font-bold text-primary-600 hover:underline"
                                           title="Mở hồ sơ khách hàng (chỉ xem)">
                                            <iconify-icon icon="lucide:user-check" class="text-emerald-600 text-sm shrink-0"></iconify-icon>
                                            <span>{{ $v->customer->name }}</span>
                                            <span class="text-neutral-400 font-normal">({{ $v->customer->customer_code }})</span>
                                        </a>
                                    @elseif($v->object_code)
                                        <span class="text-[11px] text-neutral-400 italic">Chưa khớp mã KH</span>
                                    @else
                                        <span class="text-neutral-400">—</span>
                                    @endif
                                </td>
                                <td>
                                    @if($v->customer)
                                        @php $custGroups = $v->customer->effective_market_groups; @endphp
                                        @if($custGroups->isNotEmpty())
                                            <div class="flex flex-wrap gap-1">
                                                @foreach($custGroups as $cg)
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-semibold bg-primary-50 text-primary-700 border border-primary-200">
                                                        {{ $cg->name }}
                                                    </span>
                                                @endforeach
                                            </div>
                                        @else
                                            <span class="text-xs text-neutral-400">—</span>
                                        @endif
                                    @else
                                        <span class="text-neutral-400">—</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="max-w-[180px] truncate text-neutral-600" title="{{ $v->address }}">{{ $v->address ?: '—' }}</div>
                                </td>
                                <td class="text-right whitespace-nowrap">
                                    <span class="text-sm font-bold {{ $v->amount >= 0 ? 'text-success-600' : 'text-danger-600' }}">
                                        {{ number_format($v->amount, 0, ',', '.') }}₫
                                    </span>
                                </td>
                                @php
                                    $vInvInfo = $voucherInvoiceMap[$v->id] ?? ['status' => 'none', 'invoices' => []];
                                    $vInvStatus = $vInvInfo['status'] ?? 'none';
                                    $vInvList = $vInvInfo['invoices'] ?? [];
                                @endphp
                                <td class="text-center whitespace-nowrap">
                                    @if($vInvStatus === 'issued')
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-success-100 text-success-700 border border-success-200">
                                            <iconify-icon icon="lucide:check-circle-2" class="text-xs"></iconify-icon>
                                            <span>Đã xuất HĐ</span>
                                        </span>
                                    @elseif($vInvStatus === 'draft')
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-sky-100 text-sky-700 border border-sky-200">
                                            <iconify-icon icon="lucide:file-edit" class="text-xs"></iconify-icon>
                                            <span>HĐ Nháp</span>
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-neutral-100 text-neutral-500 border border-neutral-200">
                                            Chưa xuất HĐ
                                        </span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap">
                                    @if(!empty($vInvList))
                                        <div class="flex flex-col gap-1">
                                            @foreach($vInvList as $invItem)
                                                @if(!empty($invItem['invoice_no']))
                                                    <a href="{{ route('invoices.pdf', $invItem['id']) }}" target="_blank"
                                                       class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-bold font-mono bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200"
                                                       title="Xem PDF Hóa đơn {{ $invItem['invoice_no'] }} ({{ $invItem['template_code'] }} / {{ $invItem['invoice_series'] }})">
                                                        <iconify-icon icon="hugeicons:invoice-03" class="text-xs shrink-0"></iconify-icon>
                                                        <span>{{ $invItem['invoice_no'] }}</span>
                                                    </a>
                                                @else
                                                    <a href="{{ route('invoices.index', ['highlight' => $invItem['id']]) }}" target="_blank"
                                                       class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-semibold bg-sky-50 text-sky-700 hover:bg-sky-100 border border-sky-200"
                                                       title="Xem hóa đơn nháp #{{ $invItem['id'] }}">
                                                        <span>Nháp #{{ $invItem['id'] }}</span>
                                                    </a>
                                                @endif
                                            @endforeach
                                        </div>
                                    @else
                                        <span class="text-neutral-400">—</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap text-xs font-medium text-neutral-700">
                                    {{ $v->bank_account ?: '—' }}
                                </td>
                                <td class="whitespace-nowrap text-xs text-neutral-600">
                                    {{ $v->nhanh_voucher_code ?: '—' }}
                                </td>
                                @if(auth()->user()->can('edit accounting') || auth()->user()->can('delete accounting'))
                                <td class="text-center whitespace-nowrap">
                                    <div class="flex items-center justify-center gap-1.5">
                                        @can('edit accounting')
                                        <button type="button"
                                            data-voucher="{{ json_encode($v->only(['id', 'voucher_code', 'description', 'object_code', 'object_name', 'address', 'amount', 'bank_account', 'nhanh_voucher_code', 'customer_id']), JSON_UNESCAPED_UNICODE) }}"
                                            data-date="{{ $v->accounting_date ? $v->accounting_date->format('Y-m-d') : '' }}"
                                            onclick="openEditVoucherModal(JSON.parse(this.dataset.voucher), this.dataset.date)"
                                            class="bg-primary-100 hover:bg-primary-200 text-primary-600 w-7 h-7 flex items-center justify-center rounded-full transition"
                                            title="Sửa chứng từ">
                                            <iconify-icon icon="lucide:edit" class="text-xs"></iconify-icon>
                                        </button>
                                        @endcan
                                        @can('delete accounting')
                                        <form method="POST" action="{{ route('accounting.destroy', $v) }}" class="m-0 inline-block"
                                            onsubmit="return confirm('Xóa chứng từ {{ addslashes($v->voucher_code ?: '#' . $v->id) }}?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="bg-danger-100 hover:bg-danger-200 text-danger-600 w-7 h-7 flex items-center justify-center rounded-full transition" title="Xóa chứng từ">
                                                <iconify-icon icon="lucide:trash-2" class="text-xs"></iconify-icon>
                                            </button>
                                        </form>
                                        @endcan
                                    </div>
                                </td>
                                @endif
                            </tr>
                            @empty
                            <tr>
                                <td colspan="16" class="text-center py-8 text-neutral-500">
                                    Chưa có dữ liệu chứng từ kế toán nào. Bấm <b>Import Excel</b> để tải lên file danh sách thu, chi tiền.
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{-- Pagination --}}
                <div class="flex items-center justify-between flex-wrap gap-2 mt-6 px-4 pb-4">
                    <span class="text-secondary-light text-sm">
                        Hiển thị {{ $vouchers->firstItem() ?? 0 }} đến {{ $vouchers->lastItem() ?? 0 }}
                        trong tổng {{ $vouchers->total() }} chứng từ
                    </span>
                    {{ $vouchers->links() }}
                </div>
            </div>
        </div>
    </div>
</div>

@can('delete accounting')
<form id="bulkDeleteAccountingForm" method="POST" action="{{ route('accounting.bulk-destroy') }}" class="hidden">
    @csrf
    @method('DELETE')
    <div id="bulkDeleteIdsContainer"></div>
</form>
@endcan

{{-- Modal Lọc nâng cao --}}
<x-modal name="filter-modal" maxWidth="lg">
    <div class="px-6 py-4 border-b border-neutral-200 flex items-center justify-between">
        <h5 class="font-semibold text-base">Lọc chứng từ kế toán</h5>
        <button type="button" onclick="closeModal('filter-modal')" class="text-secondary-light hover:text-neutral-700 text-xl leading-none">&times;</button>
    </div>
    <form action="{{ route('accounting.index') }}" method="GET">
        <input type="hidden" name="per_page" value="{{ $perPage }}">
        <input type="hidden" name="search" value="{{ $search }}">
        <input type="hidden" name="date_preset" value="{{ request('date_preset', $dateMode) }}">
        <input type="hidden" name="start_date" value="{{ request('start_date', $startDate) }}">
        <input type="hidden" name="end_date" value="{{ request('end_date', $endDate) }}">

        <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="form-group md:col-span-2">
                <label class="form-label font-semibold text-sm text-neutral-600">Khách hàng liên kết</label>
                <select name="filter_customer_id" id="filter_customer_id" class="rounded-lg w-full">
                    <option value="">Tất cả</option>
                    @foreach($customers as $fc)
                        <option value="{{ $fc->id }}" {{ request('filter_customer_id') == $fc->id ? 'selected' : '' }}>
                            {{ $fc->customer_code }} - {{ $fc->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="form-group">
                <label class="form-label font-semibold text-sm text-neutral-600">Nhóm thị trường</label>
                <select name="filter_market_group_id" class="form-select rounded-lg w-full">
                    <option value="">Tất cả nhóm</option>
                    @foreach($marketGroups as $mg)
                        <option value="{{ $mg->id }}" {{ request('filter_market_group_id') == $mg->id ? 'selected' : '' }}>
                            {{ $mg->name }} ({{ $mg->code }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="form-group">
                <label class="form-label font-semibold text-sm text-neutral-600">Trạng thái liên kết KH</label>
                <select name="filter_link_status" class="form-select rounded-lg w-full">
                    <option value="">Tất cả</option>
                    <option value="linked" {{ request('filter_link_status') === 'linked' ? 'selected' : '' }}>Đã liên kết khách hàng</option>
                    <option value="unlinked" {{ request('filter_link_status') === 'unlinked' ? 'selected' : '' }}>Chưa liên kết (Nội bộ / Khác)</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label font-semibold text-sm text-neutral-600">Trạng thái xuất hóa đơn</label>
                <select name="filter_invoice_status" class="form-select rounded-lg w-full">
                    <option value="">Tất cả</option>
                    <option value="issued" {{ request('filter_invoice_status') === 'issued' ? 'selected' : '' }}>Đã xuất hóa đơn</option>
                    <option value="draft" {{ request('filter_invoice_status') === 'draft' ? 'selected' : '' }}>Đang lưu nháp</option>
                    <option value="none" {{ request('filter_invoice_status') === 'none' ? 'selected' : '' }}>Chưa xuất hóa đơn</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label font-semibold text-sm text-neutral-600">Loại Thu / Chi</label>
                <select name="filter_direction" class="form-select rounded-lg w-full">
                    <option value="">Tất cả</option>
                    <option value="in" {{ request('filter_direction') === 'in' ? 'selected' : '' }}>Khoản Thu (&gt; 0)</option>
                    <option value="out" {{ request('filter_direction') === 'out' ? 'selected' : '' }}>Khoản Chi (&lt; 0)</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label font-semibold text-sm text-neutral-600">Số tài khoản NH</label>
                <select name="filter_bank_account" class="form-select rounded-lg w-full">
                    <option value="">Tất cả tài khoản</option>
                    @foreach($bankAccounts as $ba)
                        <option value="{{ $ba }}" {{ request('filter_bank_account') === $ba ? 'selected' : '' }}>
                            {{ $ba }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="px-6 py-4 border-t border-neutral-200 flex justify-end gap-2 bg-neutral-50">
            <button type="button" onclick="closeModal('filter-modal')" class="btn btn-outline-secondary text-xs btn-sm px-4 py-2 rounded-lg">Đóng</button>
            <button type="submit" class="btn btn-primary text-xs btn-sm px-4 py-2 rounded-lg">Áp dụng bộ lọc</button>
        </div>
    </form>
</x-modal>

@can('add accounting')
{{-- Modal Import Excel --}}
<x-modal name="import-accounting-modal" maxWidth="lg">
    <div class="px-6 py-4 border-b border-neutral-200 flex items-center justify-between">
        <div class="flex items-center gap-2">
            <span class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center">
                <iconify-icon icon="solar:file-spreadsheet-bold" class="text-lg"></iconify-icon>
            </span>
            <div>
                <h5 class="font-bold text-base m-0">Import Excel Thu, Chi Tiền</h5>
                <p class="text-[11px] text-neutral-500 m-0">Tự nhận diện cột file DANH SÁCH THU, CHI TIỀN &amp; khớp Mã đối tượng sang Khách hàng</p>
            </div>
        </div>
        <button type="button" onclick="closeModal('import-accounting-modal')" class="text-secondary-light hover:text-neutral-700 text-xl leading-none">&times;</button>
    </div>
    <form action="{{ route('accounting.import') }}" method="POST" enctype="multipart/form-data">
        @csrf
        <div class="p-6 space-y-4">
            <div class="bg-blue-50 border border-blue-200 rounded-xl p-3 text-xs text-blue-800 space-y-1">
                <div class="font-bold">Lưu ý quan trọng:</div>
                <ul class="list-disc pl-4 m-0 space-y-0.5">
                    <li>Dữ liệu kế toán lưu tách biệt hoàn toàn, <b>không cộng/trừ hay làm thay đổi công nợ</b> bên Khách hàng.</li>
                    <li>Hệ thống tự khớp cột <b>Mã đối tượng</b> (VD: <code>KH0457B</code>, <code>KH0896</code>...) với danh sách khách hàng để bạn lọc &amp; xem theo khách/nhóm.</li>
                    <li>Tự động bỏ qua dòng tiêu đề &amp; dòng tổng cộng cuối file (<code>Số dòng = ...</code>).</li>
                </ul>
            </div>

            <div class="form-group">
                <div class="flex items-center justify-between mb-1">
                    <label class="form-label font-semibold text-sm text-neutral-700 m-0">Chọn file Excel (.xlsx, .xls, .csv) <span class="text-danger-500">*</span></label>
                    <a href="{{ route('accounting.sample') }}" class="text-xs text-primary-600 hover:underline font-medium">Tải file mẫu</a>
                </div>
                <input type="file" name="file" accept=".xlsx,.xls,.csv" required class="form-control rounded-lg">
            </div>

            <div class="form-group">
                <label class="form-label font-semibold text-sm text-neutral-700">Khi gặp Số chứng từ đã có sẵn trên phần mềm</label>
                <select name="duplicate_mode" class="form-select rounded-lg">
                    <option value="upsert" selected>Cập nhật đè theo Số chứng từ (khuyên dùng để không trùng lặp)</option>
                    <option value="skip">Bỏ qua các dòng trùng Số chứng từ</option>
                    <option value="append">Vẫn thêm mới tất cả (cho phép trùng Số chứng từ)</option>
                </select>
            </div>
        </div>
        <div class="px-6 py-4 border-t border-neutral-200 flex justify-end gap-2 bg-neutral-50">
            <button type="button" onclick="closeModal('import-accounting-modal')" class="btn btn-outline-secondary text-xs btn-sm px-4 py-2 rounded-lg">Hủy</button>
            <button type="submit" class="btn btn-success text-xs btn-sm px-4 py-2 rounded-lg font-semibold">Bắt đầu Import</button>
        </div>
    </form>
</x-modal>
@endcan

@if(auth()->user()->can('add accounting') || auth()->user()->can('edit accounting'))
{{-- Modal Thêm / Sửa chứng từ --}}
<x-modal name="voucher-form-modal" maxWidth="lg">
    <div class="px-6 py-4 border-b border-neutral-200 flex items-center justify-between">
        <h5 class="font-semibold text-base" id="voucherModalTitle">Thêm chứng từ kế toán</h5>
        <button type="button" onclick="closeModal('voucher-form-modal')" class="text-secondary-light hover:text-neutral-700 text-xl leading-none">&times;</button>
    </div>
    <form id="voucherForm" action="{{ route('accounting.store') }}" method="POST">
        @csrf
        <input type="hidden" name="_method" id="voucherFormMethod" value="POST">
        <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="form-group">
                <label class="form-label font-semibold text-xs text-neutral-700">Ngày hạch toán <span class="text-danger-500">*</span></label>
                <input type="date" name="accounting_date" id="v_accounting_date" class="form-control rounded-lg" required>
            </div>
            <div class="form-group">
                <label class="form-label font-semibold text-xs text-neutral-700">Số chứng từ</label>
                <input type="text" name="voucher_code" id="v_voucher_code" class="form-control rounded-lg" placeholder="VD: NTTK00001">
            </div>
            <div class="form-group">
                <label class="form-label font-semibold text-xs text-neutral-700">Mã đối tượng</label>
                <input type="text" name="object_code" id="v_object_code" class="form-control rounded-lg" placeholder="VD: KH0001">
            </div>
            <div class="form-group">
                <label class="form-label font-semibold text-xs text-neutral-700">Đối tượng</label>
                <input type="text" name="object_name" id="v_object_name" class="form-control rounded-lg" placeholder="Tên đối tượng">
            </div>
            <div class="form-group md:col-span-2">
                <label class="form-label font-semibold text-xs text-neutral-700">Liên kết Khách hàng (tùy chọn — bỏ trống sẽ tự khớp theo Mã ĐT)</label>
                <select name="customer_id" id="v_customer_id" class="form-select rounded-lg">
                    <option value="">-- Tự khớp theo Mã đối tượng / Không liên kết --</option>
                    @foreach($customers as $c)
                        <option value="{{ $c->id }}">{{ $c->customer_code }} - {{ $c->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label class="form-label font-semibold text-xs text-neutral-700">Số tiền <span class="text-danger-500">*</span></label>
                <input type="number" step="1" name="amount" id="v_amount" class="form-control rounded-lg" required>
            </div>
            <div class="form-group">
                <label class="form-label font-semibold text-xs text-neutral-700">Số tài khoản NH</label>
                <input type="text" name="bank_account" id="v_bank_account" class="form-control rounded-lg" placeholder="VD: 326929999">
            </div>
            <div class="form-group md:col-span-2">
                <label class="form-label font-semibold text-xs text-neutral-700">Diễn giải</label>
                <input type="text" name="description" id="v_description" class="form-control rounded-lg">
            </div>
            <div class="form-group">
                <label class="form-label font-semibold text-xs text-neutral-700">Địa chỉ</label>
                <input type="text" name="address" id="v_address" class="form-control rounded-lg">
            </div>
            <div class="form-group">
                <label class="form-label font-semibold text-xs text-neutral-700">Số chứng từ nhanh.vn</label>
                <input type="text" name="nhanh_voucher_code" id="v_nhanh_voucher_code" class="form-control rounded-lg">
            </div>
        </div>
        <div class="px-6 py-4 border-t border-neutral-200 flex justify-end gap-2 bg-neutral-50">
            <button type="button" onclick="closeModal('voucher-form-modal')" class="btn btn-outline-secondary text-xs btn-sm px-4 py-2 rounded-lg">Hủy</button>
            <button type="submit" class="btn btn-primary text-xs btn-sm px-4 py-2 rounded-lg font-semibold">Lưu chứng từ</button>
        </div>
    </form>
</x-modal>
@endif

<script>
function toggleAccountingUtilitiesMenu(e) {
    e.stopPropagation();
    const menu = document.getElementById('accounting-utilities-menu');
    const chevron = document.getElementById('accounting-utilities-chevron');
    if (!menu) return;
    menu.classList.toggle('hidden');
    if (chevron) chevron.classList.toggle('rotate-180', !menu.classList.contains('hidden'));
}
function closeAccountingUtilitiesMenu() {
    const menu = document.getElementById('accounting-utilities-menu');
    const chevron = document.getElementById('accounting-utilities-chevron');
    if (menu) menu.classList.add('hidden');
    if (chevron) chevron.classList.remove('rotate-180');
}
document.addEventListener('click', function(e) {
    const wrapper = document.getElementById('accounting-utilities-wrapper');
    if (wrapper && !wrapper.contains(e.target)) {
        closeAccountingUtilitiesMenu();
    }
});

function openCreateVoucherModal() {
    document.getElementById('voucherModalTitle').textContent = 'Thêm chứng từ kế toán';
    document.getElementById('voucherForm').action = '{{ route("accounting.store") }}';
    document.getElementById('voucherFormMethod').value = 'POST';
    document.getElementById('v_accounting_date').value = '{{ date("Y-m-d") }}';
    ['v_voucher_code', 'v_object_code', 'v_object_name', 'v_description', 'v_address', 'v_bank_account', 'v_nhanh_voucher_code'].forEach(id => {
        document.getElementById(id).value = '';
    });
    document.getElementById('v_amount').value = '0';
    document.getElementById('v_customer_id').value = '';
    openModal('voucher-form-modal');
}

function openEditVoucherModal(v, dateYmd) {
    document.getElementById('voucherModalTitle').textContent = 'Sửa chứng từ kế toán #' + (v.voucher_code || v.id);
    document.getElementById('voucherForm').action = '/accounting/' + v.id;
    document.getElementById('voucherFormMethod').value = 'PUT';
    document.getElementById('v_accounting_date').value = dateYmd || '';
    document.getElementById('v_voucher_code').value = v.voucher_code || '';
    document.getElementById('v_object_code').value = v.object_code || '';
    document.getElementById('v_object_name').value = v.object_name || '';
    document.getElementById('v_description').value = v.description || '';
    document.getElementById('v_address').value = v.address || '';
    document.getElementById('v_amount').value = v.amount ?? 0;
    document.getElementById('v_bank_account').value = v.bank_account || '';
    document.getElementById('v_nhanh_voucher_code').value = v.nhanh_voucher_code || '';
    document.getElementById('v_customer_id').value = v.customer_id || '';
    openModal('voucher-form-modal');
}

function updateBulkSelectionState() {
    const boxes = Array.from(document.querySelectorAll('.bulk-accounting-checkbox'));
    const checked = boxes.filter(b => b.checked);
    const btn = document.getElementById('bulkDeleteAccountingBtn');
    const countEl = document.getElementById('bulkSelectedCount');
    if (countEl) countEl.textContent = checked.length;
    if (btn) {
        if (checked.length > 0) {
            btn.classList.remove('hidden');
            btn.classList.add('inline-flex');
        } else {
            btn.classList.add('hidden');
            btn.classList.remove('inline-flex');
        }
    }

    const invoiceLabel = document.getElementById('accountingInvoiceBtnLabel');
    if (invoiceLabel) {
        if (checked.length > 0) {
            const posSum = checked.reduce((acc, el) => {
                const amt = parseFloat(el.dataset.amount || '0') || 0;
                return acc + (amt > 0 ? amt : 0);
            }, 0);
            const fallbackSum = checked.reduce((acc, el) => acc + (parseFloat(el.dataset.amount || '0') || 0), 0);
            const displaySum = posSum > 0 ? posSum : Math.abs(fallbackSum);
            invoiceLabel.textContent = `Xuất hóa đơn (${checked.length} CT • ${Math.round(displaySum).toLocaleString('vi-VN')}₫)`;
        } else {
            invoiceLabel.textContent = 'Xuất hóa đơn';
        }
    }
}

function goToOrdersForInvoice() {
    const checked = Array.from(document.querySelectorAll('.bulk-accounting-checkbox:checked'));
    const params = new URLSearchParams();
    params.set('invoice_mode', '1');

    if (checked.length > 0) {
        const ids = checked.map(cb => cb.value);
        params.set('accounting_voucher_ids', ids.join(','));

        const custIds = Array.from(new Set(
            checked.map(cb => (cb.dataset.customerId || '').trim()).filter(Boolean)
        ));
        if (custIds.length === 1) {
            params.set('filter_customer_id', custIds[0]);
        } else if (custIds.length > 1) {
            params.set('filter_customer_ids', custIds.join(','));
        }
    }

    window.location.href = '{{ route("orders.index") }}?' + params.toString();
}

document.getElementById('bulkSelectAllAccounting')?.addEventListener('change', function() {
    const isChecked = this.checked;
    document.querySelectorAll('.bulk-accounting-checkbox').forEach(cb => cb.checked = isChecked);
    updateBulkSelectionState();
});

document.addEventListener('change', function(e) {
    if (e.target && e.target.classList && e.target.classList.contains('bulk-accounting-checkbox')) {
        updateBulkSelectionState();
    }
});

function submitBulkDeleteAccounting() {
    const checked = Array.from(document.querySelectorAll('.bulk-accounting-checkbox:checked'));
    if (!checked.length) return;
    if (!confirm(`Xác nhận xóa ${checked.length} chứng từ đã chọn? (Không ảnh hưởng công nợ khách hàng)`)) return;
    const container = document.getElementById('bulkDeleteIdsContainer');
    container.innerHTML = '';
    checked.forEach(cb => {
        const inp = document.createElement('input');
        inp.type = 'hidden';
        inp.name = 'ids[]';
        inp.value = cb.value;
        container.appendChild(inp);
    });
    document.getElementById('bulkDeleteAccountingForm').submit();
}
</script>

@endsection
