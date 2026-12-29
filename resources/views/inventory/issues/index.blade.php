@extends('layout.layout')
@php
    $title    = 'Quản lý tồn kho';
    $subTitle = 'Phiếu Xuất kho';
@endphp

@section('content')
<div class="grid grid-cols-12 gap-6">
    <div class="col-span-12">
        @include('inventory.partials.navbar')

        {{-- Flash Messages --}}
        @if(session('success'))
            <div class="mb-6 bg-success-100 border border-success-300 text-success-700 rounded-lg px-4 py-3 text-sm">
                {{ session('success') }}
            </div>
        @endif

        <div class="card p-0 rounded-xl border-0 bg-white shadow-sm mb-6">
            <div class="p-4 border-b border-neutral-200 flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h5 class="font-bold text-neutral-800 text-base mb-1">Danh sách Phiếu Xuất kho (PXK)</h5>
                    <p class="text-xs text-neutral-500 mb-0">Theo dõi chi tiết xuất kho cho xưởng sản xuất, đơn hàng và các mục đích khác.</p>
                </div>
                <div class="flex items-center gap-3 flex-wrap">
                    {{-- Bộ lọc ngày tháng chung --}}
                    <x-date-filter :action="route('inventory.issues.index')" />

                    <form action="{{ route('inventory.issues.index') }}" method="GET" class="relative">
                        <iconify-icon icon="ion:search-outline" class="absolute left-3 top-1/2 -translate-y-1/2 text-neutral-400"></iconify-icon>
                        <input type="text" name="search" value="{{ request('search') }}" class="form-control rounded-lg pl-9 pr-4 py-2 border-neutral-200 text-xs w-64 focus:border-primary-500" placeholder="Tìm số phiếu, người nhận...">
                    </form>
                    <x-table-column-toggle table-id="issuesTable" />
                    <a href="{{ route('inventory.issues.create') }}" class="btn btn-primary px-4 py-2 rounded-lg text-xs font-bold flex items-center gap-2 shadow-sm">
                        <iconify-icon icon="ic:baseline-plus" class="text-base"></iconify-icon> Tạo phiếu xuất mới
                    </a>
                </div>
            </div>

            <div class="p-1">
                <div class="overflow-x-auto w-full">
                    <table class="w-full border-collapse text-xs text-left" id="issuesTable">
                        <thead>
                            <tr class="bg-neutral-50 text-neutral-700 uppercase font-bold border-b border-neutral-200">
                                <th class="py-3 px-4 w-12 text-center">STT</th>
                                <th class="py-3 px-4 w-32">Mã phiếu</th>
                                <th class="py-3 px-4 w-28">Ngày xuất</th>
                                <th class="py-3 px-4 min-w-[180px]" title="Người / Bộ phận nhận">Người nhận</th>
                                <th class="py-3 px-4 w-36">Kho xuất</th>
                                <th class="py-3 px-4 w-24 text-center">Số loại VT</th>
                                <th class="py-3 px-4 w-32 text-right" title="Tổng số lượng">Tổng SL</th>
                                <th class="py-3 px-4 w-36 text-right">Tổng tiền</th>
                                <th class="py-3 px-4 min-w-[160px]">Ghi chú</th>
                                <th class="py-3 px-4 w-28 text-center">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-neutral-100 bg-white">
                            @forelse($issues as $index => $issue)
                                <tr class="hover:bg-primary-50 hover:bg-opacity-40 transition-colors">
                                    <td class="py-3 px-4 text-center text-neutral-500 font-medium">
                                        {{ $issues->firstItem() + $index }}
                                    </td>
                                    <td class="py-3 px-4 font-bold text-primary-600">
                                        <a href="{{ route('inventory.issues.show', $issue) }}" class="hover:underline">
                                            {{ $issue->code }}
                                        </a>
                                        @if($issue->order)
                                            <div class="mt-1">
                                                <a href="{{ route('orders.show', $issue->order_id) }}" class="inline-flex items-center gap-1 text-[11px] font-semibold text-blue-700 bg-blue-50 hover:bg-blue-100 border border-blue-200 rounded px-1.5 py-0.5" title="Đơn hàng liên kết">
                                                    <iconify-icon icon="solar:document-text-bold" class="text-xs"></iconify-icon> {{ $issue->order->code }}
                                                </a>
                                            </div>
                                        @endif
                                    </td>
                                    <td class="py-3 px-4 text-neutral-700">
                                        {{ $issue->date ? $issue->date->format('d/m/Y') : '-' }}
                                    </td>
                                    <td class="py-3 px-4 font-semibold text-neutral-800">
                                        <span class="block text-neutral-800 font-semibold">{{ $issue->recipient ?: 'Xưởng sản xuất Gervin' }}</span>
                                        @if($issue->reason)
                                            <span class="text-[11px] text-neutral-500 font-normal">{{ $issue->reason }}</span>
                                        @endif
                                    </td>
                                    <td class="py-3 px-4 text-neutral-700">
                                        {{ $issue->warehouse->name ?? '-' }}
                                    </td>
                                    <td class="py-3 px-4 text-center font-bold text-neutral-600">
                                        {{ $issue->items_count }}
                                    </td>
                                    <td class="py-3 px-4 text-right font-black text-emerald-700 text-sm">
                                        {{ fmod($issue->total_quantity, 1) == 0 ? number_format($issue->total_quantity, 0, ',', '.') : number_format($issue->total_quantity, 2, ',', '.') }}
                                    </td>
                                    <td class="py-3 px-4 text-right font-semibold text-neutral-800">
                                        {{ $issue->total_amount > 0 ? number_format($issue->total_amount, 0, ',', '.') . 'đ' : '-' }}
                                    </td>
                                    <td class="py-3 px-4 text-neutral-500 truncate max-w-xs" title="{{ $issue->notes }}">
                                        {{ $issue->notes ?: '-' }}
                                    </td>
                                    <td class="py-3 px-4 text-center">
                                        <div class="flex items-center justify-center gap-2">
                                            <a href="{{ route('inventory.issues.show', $issue) }}" class="p-1 text-primary-600 hover:text-primary-800 text-base" title="Xem chi tiết">
                                                <iconify-icon icon="solar:eye-bold"></iconify-icon>
                                            </a>
                                            <a href="{{ route('inventory.issues.edit', $issue) }}" class="p-1 text-amber-600 hover:text-amber-800 text-base" title="Chỉnh sửa phiếu">
                                                <iconify-icon icon="solar:pen-new-square-bold"></iconify-icon>
                                            </a>
                                            <a href="{{ route('inventory.issues.print', $issue) }}" target="_blank" class="p-1 text-info-600 hover:text-info-800 text-base" title="In phiếu">
                                                <iconify-icon icon="solar:printer-outline"></iconify-icon>
                                            </a>
                                            <form action="{{ route('inventory.issues.destroy', $issue) }}" method="POST" onsubmit="return confirm('Bạn có chắc muốn xóa phiếu xuất {{ $issue->code }}? Số lượng hàng hóa trong phiếu sẽ được tự động hoàn trả (cộng lại) vào tồn kho!')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="p-1 text-danger-600 hover:text-danger-800 text-base" title="Xóa">
                                                    <iconify-icon icon="fluent:delete-24-regular"></iconify-icon>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="10" class="py-12 text-center text-neutral-400 font-medium bg-neutral-50">
                                        <iconify-icon icon="solar:box-broken-outline" class="text-4xl text-neutral-300 mb-2 block"></iconify-icon>
                                        Chưa có phiếu xuất kho nào. Bấm <strong>"Tạo phiếu xuất mới"</strong> để lập phiếu.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($issues->hasPages())
                    <div class="p-4 border-t border-neutral-200">
                        {{ $issues->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
