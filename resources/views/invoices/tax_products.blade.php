@extends('layout.layout')
@php
    $title    = 'Hàng hóa thuế';
    $subTitle = 'Danh mục mã & tên hàng hóa theo chuẩn xuất hóa đơn thuế';
@endphp

@section('content')

<div class="grid grid-cols-12 gap-y-5">
    {{-- Tabs chuyển giữa Lịch sử hóa đơn & Hàng hóa thuế --}}
    <div class="col-span-12">
        <div class="inline-flex rounded-xl bg-white border border-neutral-200 p-1 shadow-2xs gap-1">
            <a href="{{ route('invoices.index') }}"
               class="px-4 py-2 rounded-lg text-xs font-semibold text-neutral-600 hover:bg-neutral-100 flex items-center gap-1.5">
                <iconify-icon icon="hugeicons:invoice-03" class="text-base"></iconify-icon>
                <span>Lịch sử hóa đơn V-Invoice</span>
            </a>
            <a href="{{ route('invoices.tax-products.index') }}"
               class="px-4 py-2 rounded-lg text-xs font-bold bg-indigo-600 text-white flex items-center gap-1.5 shadow-xs">
                <iconify-icon icon="lucide:boxes" class="text-base"></iconify-icon>
                <span>Hàng hóa thuế ({{ number_format($totalCount) }})</span>
            </a>
        </div>
    </div>

    <div class="col-span-12">
        <div class="card rounded-xl border-0 overflow-hidden">
            <div class="card-header border-b border-neutral-200 bg-white py-4 px-6 flex flex-wrap items-center justify-between gap-3">
                <form method="GET" action="{{ route('invoices.tax-products.index') }}" class="flex flex-wrap items-center gap-2">
                    <div class="relative">
                        <iconify-icon icon="solar:magnifer-linear" class="absolute left-3 top-1/2 -translate-y-1/2 text-neutral-400 text-base"></iconify-icon>
                        <input type="text" name="search" value="{{ $search }}" placeholder="Tìm mã hoặc tên hàng hóa thuế..."
                            class="form-control form-control-sm border-neutral-200 rounded-lg pl-9 pr-3 w-72">
                    </div>
                    <select name="nature" onchange="this.form.submit()" class="form-select form-select-sm border-neutral-200 rounded-lg w-auto text-xs">
                        <option value="">Tất cả tính chất</option>
                        @foreach($natures as $nat)
                            <option value="{{ $nat }}" {{ $nature === $nat ? 'selected' : '' }}>{{ $nat }}</option>
                        @endforeach
                    </select>
                    <select name="per_page" onchange="this.form.submit()" class="form-select form-select-sm border-neutral-200 rounded-lg w-auto text-xs">
                        @foreach([25, 50, 100, 200, 500] as $opt)
                            <option value="{{ $opt }}" {{ (int)$perPage === $opt ? 'selected' : '' }}>{{ $opt }} dòng</option>
                        @endforeach
                    </select>
                    @if($search !== '' || $nature !== '')
                        <a href="{{ route('invoices.tax-products.index') }}" class="text-xs text-rose-600 hover:underline font-semibold ml-1">Xóa lọc</a>
                    @endif
                </form>

                <div class="flex flex-wrap items-center gap-2">
                    @can('issue invoice')
                    <button type="button" onclick="openModal('add-tax-product-modal')"
                        class="btn btn-sm bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg px-3.5 py-2 text-xs font-semibold flex items-center gap-1.5 shadow-sm">
                        <iconify-icon icon="ic:baseline-plus" class="text-base"></iconify-icon>
                        <span>Thêm hàng hóa thuế</span>
                    </button>
                    <button type="button" onclick="openModal('import-tax-products-modal')"
                        class="btn btn-sm bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg px-3 py-2 text-xs font-semibold flex items-center gap-1.5 shadow-sm">
                        <iconify-icon icon="lucide:file-up" class="text-base"></iconify-icon>
                        <span>Import Excel</span>
                    </button>
                    @endcan
                    <a href="{{ route('invoices.tax-products.export', request()->only(['search', 'nature'])) }}"
                        class="btn btn-sm bg-white border border-neutral-300 hover:bg-neutral-50 text-neutral-700 rounded-lg px-3 py-2 text-xs font-semibold flex items-center gap-1.5">
                        <iconify-icon icon="lucide:file-spreadsheet" class="text-base text-emerald-600"></iconify-icon>
                        <span>Xuất Excel</span>
                    </a>
                </div>
            </div>

            @if(session('success'))
            <div class="alert alert-success bg-success-50 text-success-600 border border-success-200 rounded-lg p-3 mx-6 mt-4 text-xs font-semibold">
                {{ session('success') }}
            </div>
            @endif
            @if(session('error'))
            <div class="alert alert-danger bg-danger-50 text-danger-600 border border-danger-200 rounded-lg p-3 mx-6 mt-4 text-xs font-semibold">
                {{ session('error') }}
            </div>
            @endif

            @can('issue invoice')
            <form id="bulkDeleteTaxProductsForm" method="POST" action="{{ route('invoices.tax-products.bulk-destroy') }}" onsubmit="return confirm('Xóa các hàng hóa thuế đã chọn?')">
                @csrf
            </form>
            <div id="bulkTaxProductsBar" class="hidden mx-6 mt-4 bg-rose-50 border border-rose-200 rounded-xl px-4 py-2.5 flex items-center justify-between gap-2">
                <span class="text-xs font-semibold text-rose-800">Đã chọn <strong id="bulkTaxProdCount">0</strong> dòng</span>
                <button type="submit" form="bulkDeleteTaxProductsForm" class="btn btn-sm bg-rose-600 hover:bg-rose-700 text-white rounded-lg px-3 py-1.5 text-xs font-semibold">
                    Xóa đã chọn
                </button>
            </div>
            @endcan

            <div class="p-1">
                <div class="table-responsive scroll-sm">
                    <table class="table bordered-table sm-table mb-0 min-w-[950px]">
                        <thead>
                            <tr>
                                @can('issue invoice')
                                <th class="text-center" style="width:42px;">
                                    <input type="checkbox" id="bulkSelectAllTaxProducts" class="form-check-input rounded border-neutral-300">
                                </th>
                                @endcan
                                <th class="text-center" style="width:60px;">STT</th>
                                <th style="width:130px;">Tính chất</th>
                                <th style="width:180px;">Mã hàng hóa</th>
                                <th>Tên hàng hóa (Thuế)</th>
                                @can('issue invoice')
                                <th class="text-center" style="width:110px;">Thao tác</th>
                                @endcan
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($products as $p)
                            @php $stt = $products->firstItem() + $loop->index; @endphp
                            <tr>
                                @can('issue invoice')
                                <td class="text-center align-middle">
                                    <input type="checkbox" name="ids[]" value="{{ $p->id }}" form="bulkDeleteTaxProductsForm"
                                        class="bulk-tax-prod-cb form-check-input rounded border-neutral-300">
                                </td>
                                @endcan
                                <td class="text-center align-middle text-xs">{{ $stt }}</td>
                                <td class="align-middle whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-blue-50 text-blue-700 border border-blue-200">
                                        {{ $p->nature }}
                                    </span>
                                </td>
                                <td class="align-middle whitespace-nowrap">
                                    <span class="font-mono font-bold text-xs text-indigo-700 bg-indigo-50 px-2 py-0.5 rounded border border-indigo-200">
                                        {{ $p->code }}
                                    </span>
                                </td>
                                <td class="align-middle text-xs text-neutral-800 font-medium">
                                    {{ $p->name }}
                                </td>
                                @can('issue invoice')
                                <td class="text-center align-middle whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1">
                                        <button type="button"
                                            onclick="openEditTaxProductModal({{ $p->id }}, {{ json_encode($p->code) }}, {{ json_encode($p->nature) }}, {{ json_encode($p->name) }})"
                                            class="p-1.5 rounded-lg bg-primary-50 text-primary-600 hover:bg-primary-100" title="Sửa">
                                            <iconify-icon icon="lucide:edit-2" class="text-sm"></iconify-icon>
                                        </button>
                                        <form method="POST" action="{{ route('invoices.tax-products.destroy', $p->id) }}" class="inline" onsubmit="return confirm('Xóa hàng hóa thuế {{ addslashes($p->code) }}?')">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="p-1.5 rounded-lg bg-rose-50 text-rose-600 hover:bg-rose-100" title="Xóa">
                                                <iconify-icon icon="lucide:trash-2" class="text-sm"></iconify-icon>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                                @endcan
                            </tr>
                            @empty
                            <tr>
                                <td colspan="6" class="text-center py-8 text-sm text-neutral-400">Chưa có dữ liệu hàng hóa thuế.</td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($products->hasPages())
                <div class="px-6 py-4 border-t border-neutral-100">
                    {{ $products->links() }}
                </div>
                @endif
            </div>
        </div>
    </div>
</div>

@can('issue invoice')
{{-- Modal Thêm hàng hóa thuế --}}
<x-modal name="add-tax-product-modal" maxWidth="lg">
    <div class="p-6 space-y-4">
        <div class="flex items-center justify-between border-b border-neutral-200 pb-3">
            <h5 class="font-bold text-base text-neutral-800 m-0">Thêm hàng hóa thuế</h5>
            <button type="button" onclick="closeModal('add-tax-product-modal')" class="text-neutral-400 hover:text-neutral-700 text-2xl leading-none">&times;</button>
        </div>
        <form method="POST" action="{{ route('invoices.tax-products.store') }}" class="space-y-3">
            @csrf
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-neutral-700 mb-1">Mã hàng hóa <span class="text-danger-500">*</span></label>
                    <input type="text" name="code" required placeholder="VD: GV01.TP" class="form-control form-control-sm rounded-lg font-mono">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-neutral-700 mb-1">Tính chất</label>
                    <input type="text" name="nature" value="Hàng hóa" class="form-control form-control-sm rounded-lg">
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold text-neutral-700 mb-1">Tên hàng hóa (hiển thị trên hóa đơn thuế) <span class="text-danger-500">*</span></label>
                <textarea name="name" rows="3" required placeholder="VD: Cốt MDF 17mm, phủ 1 mặt..." class="form-control form-control-sm rounded-lg"></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-2 border-t border-neutral-100">
                <button type="button" onclick="closeModal('add-tax-product-modal')" class="btn btn-sm btn-neutral rounded-lg">Hủy</button>
                <button type="submit" class="btn btn-sm bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg font-semibold">Lưu</button>
            </div>
        </form>
    </div>
</x-modal>

{{-- Modal Sửa hàng hóa thuế --}}
<x-modal name="edit-tax-product-modal" maxWidth="lg">
    <div class="p-6 space-y-4">
        <div class="flex items-center justify-between border-b border-neutral-200 pb-3">
            <h5 class="font-bold text-base text-neutral-800 m-0">Cập nhật hàng hóa thuế</h5>
            <button type="button" onclick="closeModal('edit-tax-product-modal')" class="text-neutral-400 hover:text-neutral-700 text-2xl leading-none">&times;</button>
        </div>
        <form id="editTaxProductForm" method="POST" action="" class="space-y-3">
            @csrf @method('PUT')
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-neutral-700 mb-1">Mã hàng hóa <span class="text-danger-500">*</span></label>
                    <input type="text" id="edit_tp_code" name="code" required class="form-control form-control-sm rounded-lg font-mono">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-neutral-700 mb-1">Tính chất</label>
                    <input type="text" id="edit_tp_nature" name="nature" class="form-control form-control-sm rounded-lg">
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold text-neutral-700 mb-1">Tên hàng hóa (hiển thị trên hóa đơn thuế) <span class="text-danger-500">*</span></label>
                <textarea id="edit_tp_name" name="name" rows="3" required class="form-control form-control-sm rounded-lg"></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-2 border-t border-neutral-100">
                <button type="button" onclick="closeModal('edit-tax-product-modal')" class="btn btn-sm btn-neutral rounded-lg">Hủy</button>
                <button type="submit" class="btn btn-sm bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg font-semibold">Cập nhật</button>
            </div>
        </form>
    </div>
</x-modal>

{{-- Modal Import Excel --}}
<x-modal name="import-tax-products-modal" maxWidth="md">
    <div class="p-6 space-y-4">
        <div class="flex items-center justify-between border-b border-neutral-200 pb-3">
            <h5 class="font-bold text-base text-neutral-800 m-0">Import Excel Hàng hóa thuế</h5>
            <button type="button" onclick="closeModal('import-tax-products-modal')" class="text-neutral-400 hover:text-neutral-700 text-2xl leading-none">&times;</button>
        </div>
        <form method="POST" action="{{ route('invoices.tax-products.import') }}" enctype="multipart/form-data" class="space-y-3">
            @csrf
            <div class="text-xs text-neutral-600 bg-neutral-50 p-3 rounded-lg border border-neutral-200">
                Hỗ trợ đúng định dạng file <strong>EXPORT_HANG_HOA</strong> gồm các cột: <strong>STT | Tính chất | Mã hàng hóa | Tên hàng hóa</strong>. Trùng mã sẽ tự cập nhật tên mới nhất.
            </div>
            <div>
                <input type="file" name="file" accept=".xlsx,.xls,.csv" required class="form-control form-control-sm rounded-lg">
            </div>
            <div class="flex justify-end gap-2 pt-2 border-t border-neutral-100">
                <button type="button" onclick="closeModal('import-tax-products-modal')" class="btn btn-sm btn-neutral rounded-lg">Hủy</button>
                <button type="submit" class="btn btn-sm bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-semibold">Import ngay</button>
            </div>
        </form>
    </div>
</x-modal>

<script>
function openEditTaxProductModal(id, code, nature, name) {
    document.getElementById('editTaxProductForm').action = '/invoices/tax-products/' + id;
    document.getElementById('edit_tp_code').value = code || '';
    document.getElementById('edit_tp_nature').value = nature || 'Hàng hóa';
    document.getElementById('edit_tp_name').value = name || '';
    openModal('edit-tax-product-modal');
}

function updateBulkTaxProdBar() {
    const checked = document.querySelectorAll('.bulk-tax-prod-cb:checked').length;
    const bar = document.getElementById('bulkTaxProductsBar');
    const cnt = document.getElementById('bulkTaxProdCount');
    if (cnt) cnt.textContent = String(checked);
    if (bar) bar.classList.toggle('hidden', checked === 0);
}

document.getElementById('bulkSelectAllTaxProducts')?.addEventListener('change', function() {
    const isChecked = this.checked;
    document.querySelectorAll('.bulk-tax-prod-cb').forEach(cb => cb.checked = isChecked);
    updateBulkTaxProdBar();
});

document.addEventListener('change', function(e) {
    if (e.target && e.target.classList?.contains('bulk-tax-prod-cb')) {
        updateBulkTaxProdBar();
    }
});
</script>
@endcan

@endsection
