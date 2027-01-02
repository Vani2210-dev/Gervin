@extends('layout.layout')
@php
    $title    = 'Hóa đơn điện tử';
    $subTitle = 'Lịch sử & quản lý phát hành V-Invoice';
@endphp

@section('content')

<div class="grid grid-cols-12 gap-y-6">
    {{-- KPI Stats --}}
    <div class="col-span-12">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white border border-neutral-200 rounded-2xl p-4 shadow-sm flex items-center gap-3">
                <div class="w-11 h-11 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-xl shrink-0">
                    <iconify-icon icon="hugeicons:invoice-03"></iconify-icon>
                </div>
                <div class="min-w-0">
                    <div class="text-xs text-neutral-500 font-medium">Đã phát hành ({{ $dateLabel }})</div>
                    <div class="text-lg font-bold text-emerald-700">{{ number_format((int)($stats->issued_count ?? 0), 0, ',', '.') }} HĐ</div>
                </div>
            </div>

            <div class="bg-white border border-neutral-200 rounded-2xl p-4 shadow-sm flex items-center gap-3">
                <div class="w-11 h-11 rounded-xl bg-sky-50 text-sky-600 flex items-center justify-center text-xl shrink-0">
                    <iconify-icon icon="lucide:file-edit"></iconify-icon>
                </div>
                <div class="min-w-0">
                    <div class="text-xs text-neutral-500 font-medium">Hóa đơn Nháp ({{ $dateLabel }})</div>
                    <div class="text-lg font-bold text-sky-700">{{ number_format((int)($stats->draft_count ?? 0), 0, ',', '.') }} HĐ</div>
                </div>
            </div>

            <div class="bg-white border border-neutral-200 rounded-2xl p-4 shadow-sm flex items-center gap-3">
                <div class="w-11 h-11 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center text-xl shrink-0">
                    <iconify-icon icon="lucide:receipt"></iconify-icon>
                </div>
                <div class="min-w-0">
                    <div class="text-xs text-neutral-500 font-medium">Doanh thu Trước VAT</div>
                    <div class="text-lg font-bold text-blue-700 truncate">{{ number_format((float)($stats->issued_pre_vat ?? 0), 0, ',', '.') }}₫</div>
                </div>
            </div>

            <div class="bg-white border border-neutral-200 rounded-2xl p-4 shadow-sm flex items-center gap-3">
                <div class="w-11 h-11 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center text-xl shrink-0">
                    <iconify-icon icon="lucide:circle-dollar-sign"></iconify-icon>
                </div>
                <div class="min-w-0">
                    <div class="text-xs text-neutral-500 font-medium">Tổng thanh toán Sau VAT</div>
                    <div class="text-lg font-bold text-indigo-700 truncate">{{ number_format((float)($stats->issued_with_tax ?? 0), 0, ',', '.') }}₫</div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-span-12">
        <div class="card rounded-xl border-0 overflow-hidden">
            <div class="card-header border-b border-neutral-200 bg-white py-4 px-6 flex flex-col gap-3">
                <div class="flex items-center justify-between flex-wrap gap-3">
                    <div class="flex items-center flex-wrap gap-2">
                        <form method="GET" action="{{ route('invoices.index') }}" class="navbar-search flex items-center gap-2">
                            @foreach(\App\Support\ExcelFilterHelper::flattenQueryParams(request()->except(['search', 'status', 'page'])) as $qp)
                                <input type="hidden" name="{{ $qp['name'] }}" value="{{ $qp['value'] }}">
                            @endforeach
                            <div class="relative">
                                <iconify-icon icon="solar:magnifer-linear" class="absolute left-3 top-1/2 -translate-y-1/2 text-neutral-400 text-base"></iconify-icon>
                                <input type="text" name="search" value="{{ $search }}" placeholder="Số HĐ, mã tra cứu, khách hàng, MST..."
                                    class="form-control form-control-sm border-neutral-200 rounded-lg pl-9 pr-3 w-64">
                            </div>
                            <select name="status" onchange="this.form.submit()" class="form-select form-select-sm border-neutral-200 rounded-lg w-auto text-xs">
                                <option value="">Tất cả trạng thái</option>
                                <option value="issued" {{ $statusFilter === 'issued' ? 'selected' : '' }}>Đã phát hành</option>
                                <option value="draft" {{ $statusFilter === 'draft' ? 'selected' : '' }}>Hóa đơn nháp</option>
                                <option value="failed" {{ $statusFilter === 'failed' ? 'selected' : '' }}>Lỗi gửi</option>
                                <option value="cancelled" {{ $statusFilter === 'cancelled' ? 'selected' : '' }}>Đã hủy</option>
                            </select>
                        </form>
                    </div>

                    <div class="flex items-center flex-wrap gap-2">
                        <a href="{{ route('invoices.tax-products.index') }}"
                            class="btn btn-sm bg-white border border-indigo-300 hover:bg-indigo-50 text-indigo-700 rounded-lg px-3 py-2 text-xs font-semibold flex items-center gap-1.5">
                            <iconify-icon icon="lucide:boxes" class="text-base text-indigo-600"></iconify-icon>
                            <span>Hàng hóa thuế</span>
                        </a>
                        @can('issue invoice')
                        <button type="button" onclick="openModal('vinvoice-settings-modal')"
                            class="btn btn-sm bg-white border border-neutral-300 hover:bg-neutral-50 text-neutral-700 rounded-lg px-3 py-2 text-xs font-semibold flex items-center gap-1.5">
                            <iconify-icon icon="lucide:settings-2" class="text-base text-indigo-600"></iconify-icon>
                            <span>Cài đặt V-Invoice</span>
                        </button>
                        <a href="{{ route('accounting.index') }}"
                            class="btn btn-sm bg-white border border-neutral-300 hover:bg-neutral-50 text-neutral-700 rounded-lg px-3 py-2 text-xs font-semibold flex items-center gap-1.5">
                            <iconify-icon icon="solar:calculator-minimalistic-bold-duotone" class="text-base text-emerald-600"></iconify-icon>
                            <span>Từ Kế toán</span>
                        </a>
                        <a href="{{ route('orders.index', ['invoice_mode' => 1]) }}"
                            class="btn btn-sm bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg px-3.5 py-2 text-xs font-semibold flex items-center gap-1.5 shadow-sm">
                            <iconify-icon icon="ic:baseline-plus" class="text-base"></iconify-icon>
                            <span>Chọn đơn xuất hóa đơn</span>
                        </a>
                        @endcan
                    </div>
                </div>

                <div class="flex items-center justify-between flex-wrap gap-2">
                    <x-date-filter :action="route('invoices.index')" />
                </div>
            </div>

            @if(session('success'))
            <div class="alert alert-success bg-success-50 text-success-600 border border-success-200 rounded-lg p-4 mx-6 mt-4">
                {{ session('success') }}
            </div>
            @endif
            @if(session('error'))
            <div class="alert alert-danger bg-danger-50 text-danger-600 border border-danger-200 rounded-lg p-4 mx-6 mt-4">
                {{ session('error') }}
            </div>
            @endif

            <div class="p-1">
                <div class="table-responsive scroll-sm">
                    <table class="table bordered-table sm-table mb-0 min-w-[1250px]">
                        <thead>
                            <tr>
                                <th class="text-center">ID</th>
                                <th>Loại / Ký hiệu</th>
                                <th>Số Hóa đơn</th>
                                <th>Khách hàng / Người mua</th>
                                <th>Đơn hàng &amp; Chứng từ</th>
                                <th class="text-right">Trước VAT</th>
                                <th class="text-right">VAT</th>
                                <th class="text-right">Tổng Sau VAT</th>
                                <th class="text-center">Trạng thái</th>
                                <th>Ngày tạo</th>
                                <th class="text-center">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php $hlId = (int) request('highlight', 0); @endphp
                            @forelse($invoices as $inv)
                            <tr class="{{ $hlId === $inv->id ? 'bg-indigo-50/70' : '' }}">
                                <td class="text-center font-semibold text-neutral-500">#{{ $inv->id }}</td>
                                <td class="whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold uppercase {{ $inv->mode === 'mpt' ? 'bg-purple-100 text-purple-800' : 'bg-blue-100 text-blue-800' }}">
                                        {{ strtoupper($inv->mode) }}
                                    </span>
                                    <div class="text-xs font-mono font-semibold text-neutral-700 mt-0.5">{{ $inv->template_code }} / {{ $inv->invoice_series }}</div>
                                </td>
                                <td class="whitespace-nowrap">
                                    @if($inv->invoice_no)
                                        <div class="font-bold text-emerald-700 font-mono text-sm">{{ $inv->invoice_no }}</div>
                                    @else
                                        <div class="text-xs text-neutral-400">Chưa cấp số</div>
                                    @endif
                                    @if($inv->reservation_code)
                                        <div class="text-[11px] text-neutral-500 font-mono">Bí mật: {{ $inv->reservation_code }}</div>
                                    @endif
                                </td>
                                <td>
                                    <div class="font-semibold text-neutral-800 text-xs">{{ $inv->buyer_legal_name ?: ($inv->buyer_name ?: ($inv->customer?->name ?: 'Khách lẻ')) }}</div>
                                    @if($inv->buyer_tax_code)
                                        <div class="text-[11px] text-neutral-500 font-mono">MST: {{ $inv->buyer_tax_code }}</div>
                                    @endif
                                    @if($inv->customer)
                                        <div class="text-[11px] text-primary-600">{{ $inv->customer->customer_code }} - {{ $inv->customer->name }}</div>
                                    @endif
                                </td>
                                <td class="text-xs">
                                    <div>{{ count($inv->order_ids ?? []) }} đơn hàng</div>
                                    @if(!empty($inv->accounting_voucher_ids))
                                        <div class="text-[11px] text-emerald-700 font-medium">{{ count($inv->accounting_voucher_ids) }} dòng tiền KT</div>
                                    @endif
                                </td>
                                <td class="text-right font-semibold text-blue-700 whitespace-nowrap">{{ number_format($inv->total_without_tax, 0, ',', '.') }}₫</td>
                                <td class="text-right text-xs text-amber-700 whitespace-nowrap">
                                    {{ number_format($inv->tax_amount, 0, ',', '.') }}₫
                                    <div class="text-[10px] text-neutral-400">({{ (float)$inv->vat_percent }}%)</div>
                                </td>
                                <td class="text-right font-extrabold text-emerald-700 whitespace-nowrap">{{ number_format($inv->total_with_tax, 0, ',', '.') }}₫</td>
                                <td class="text-center whitespace-nowrap">
                                    @if($inv->status === 'issued')
                                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-success-100 text-success-700">Đã phát hành</span>
                                    @elseif($inv->status === 'draft')
                                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-sky-100 text-sky-700">Nháp</span>
                                    @elseif($inv->status === 'cancelled')
                                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-neutral-200 text-neutral-600">Đã hủy</span>
                                    @else
                                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-danger-100 text-danger-700" title="{{ $inv->error_message }}">Thất bại</span>
                                    @endif
                                </td>
                                <td class="text-xs text-neutral-500 whitespace-nowrap">
                                    {{ ($inv->issued_at ?: $inv->created_at)?->format('d/m/Y H:i') }}
                                    @if($inv->creator)
                                        <div class="text-[11px] text-neutral-400">{{ $inv->creator->name }}</div>
                                    @endif
                                </td>
                                <td class="text-center whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5">
                                        @if(in_array($inv->status, ['issued', 'draft'], true))
                                        <a href="{{ route('invoices.pdf', $inv) }}" target="_blank"
                                            class="btn btn-sm bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 rounded-lg px-2.5 py-1 text-xs font-semibold flex items-center gap-1"
                                            title="Xem / Tải PDF hóa đơn">
                                            <iconify-icon icon="lucide:file-text" class="text-xs"></iconify-icon>
                                            PDF
                                        </a>
                                        @endif
                                        @can('issue invoice')
                                            @if($inv->status === 'draft')
                                            <form method="POST" action="{{ route('invoices.cancel-draft', $inv) }}" class="m-0" onsubmit="return confirm('Xóa hóa đơn nháp này trên V-Invoice?')">
                                                @csrf
                                                <button type="submit" class="btn btn-sm bg-danger-50 hover:bg-danger-100 text-danger-700 border border-danger-200 rounded-lg px-2 py-1 text-xs font-semibold" title="Hủy nháp">
                                                    <iconify-icon icon="lucide:trash-2" class="text-xs"></iconify-icon>
                                                </button>
                                            </form>
                                            @endif
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="11" class="text-center py-10 text-neutral-400 text-sm">
                                    Chưa có hóa đơn điện tử nào. Bấm <strong>"Chọn đơn xuất hóa đơn"</strong> hoặc đi từ <strong>Kế toán</strong> để bắt đầu.
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($invoices->hasPages())
                <div class="p-4 border-t border-neutral-100">
                    {{ $invoices->links() }}
                </div>
                @endif
            </div>
        </div>
    </div>
</div>

@include('invoices._settings_modal', ['vinvoiceConfig' => $vinvoiceConfig])

@endsection
