@extends('layout.layout')

@php
    $title = 'Sổ chi phí';
    $subTitle = 'Tiền xe, xăng, gửi xe & chi khác';
    $expSearch = (string) request('exp_search', '');
    $expCategory = (string) request('exp_category', '');
    $hasDateFilter = request()->filled('start_date')
        || request()->filled('end_date')
        || (request()->filled('date_preset') && request('date_preset') !== 'all');
    $isFiltered = $expSearch !== '' || $expCategory !== '' || $hasDateFilter;
@endphp

@section('content')
    <div class="hidden sm:block -mt-4 mb-4">
        <p class="text-sm text-neutral-500 dark:text-neutral-400">
            Theo dõi tiền xe/ship, tiền xăng, gửi xe và các khoản chi lẻ — sổ riêng biệt, không ảnh hưởng công nợ khách hàng.
        </p>
    </div>

    {{-- Thanh tìm kiếm, bộ lọc & nút thao tác (gọn chuẩn /processes/packing) --}}
    <div class="mb-4 sm:mb-6 flex w-full flex-col xl:flex-row items-stretch xl:items-center justify-between gap-2.5 sm:gap-4">
        <div class="flex flex-col sm:flex-row sm:flex-wrap sm:items-center gap-2 sm:gap-3 w-full xl:w-auto">
            <form method="GET" action="{{ route('vehicles.index') }}" class="flex flex-wrap sm:flex-nowrap items-center gap-1.5 sm:gap-2 w-full sm:w-auto">
                @foreach(request()->except(['exp_search', 'exp_category', 'tab', 'page']) as $k => $v)
                    @if(!is_array($v) && $v !== null && $v !== '')
                        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                    @endif
                @endforeach
                <div class="relative flex-1 sm:flex-initial min-w-0">
                    <iconify-icon icon="lucide:search" class="absolute left-3 top-1/2 -translate-y-1/2 text-neutral-400 text-sm"></iconify-icon>
                    <input type="text" name="exp_search" value="{{ $expSearch }}"
                        class="form-control border-neutral-200 rounded-xl pl-8 pr-3 py-2 text-xs w-full sm:w-56"
                        placeholder="Tìm KH, nội dung, SĐH, nhà xe...">
                </div>
                <select name="exp_category" onchange="this.form.submit()"
                    class="form-select border-neutral-200 rounded-xl py-2 px-2.5 text-xs w-auto bg-white">
                    <option value="">Tất cả loại chi</option>
                    @foreach($expenseCategories as $cat)
                        <option value="{{ $cat }}" {{ $expCategory === $cat ? 'selected' : '' }}>{{ $cat }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn bg-primary-600 hover:bg-primary-700 text-white text-xs px-3 sm:px-3.5 py-2 rounded-xl font-semibold shrink-0 whitespace-nowrap">
                    <span class="sm:hidden">Tìm</span>
                    <span class="hidden sm:inline">Tìm kiếm</span>
                </button>
                <button type="button"
                    onclick="document.getElementById('expenseDateFilterWrap').classList.toggle('hidden')"
                    class="sm:hidden btn {{ $hasDateFilter ? 'bg-primary-50 text-primary-700 border-primary-300' : 'bg-white text-neutral-700 border-neutral-200' }} border text-xs px-2.5 py-2 rounded-xl flex items-center gap-1 font-semibold shrink-0 whitespace-nowrap"
                    title="Lọc theo ngày">
                    <iconify-icon icon="lucide:calendar" class="text-sm"></iconify-icon>
                    @if($hasDateFilter)
                        <span class="w-1.5 h-1.5 rounded-full bg-primary-600"></span>
                    @endif
                </button>
                @if($isFiltered)
                    <a href="{{ route('vehicles.index') }}" class="btn bg-danger-50 hover:bg-danger-100 text-danger-600 text-xs px-2.5 sm:px-3 py-2 rounded-xl flex items-center gap-1 font-semibold shrink-0 whitespace-nowrap" title="Xóa lọc">
                        <iconify-icon icon="lucide:x" class="text-sm"></iconify-icon>
                        <span class="hidden sm:inline">Xóa lọc</span>
                    </a>
                @endif
            </form>

            <div id="expenseDateFilterWrap" class="{{ $hasDateFilter ? 'block' : 'hidden' }} sm:block w-full sm:w-auto overflow-x-auto">
                <x-date-filter :action="route('vehicles.index')" />
            </div>
        </div>

        <div class="flex w-full xl:w-auto items-center justify-between sm:justify-end gap-2 sm:gap-2.5 shrink-0 flex-wrap sm:flex-nowrap">
            <button type="button"
                onclick="document.getElementById('importExpenseModal').style.display = 'flex'"
                class="btn bg-white hover:bg-neutral-50 text-neutral-700 border border-neutral-200 px-2.5 sm:px-3.5 py-2 sm:py-2.5 rounded-xl sm:rounded-lg flex items-center justify-center gap-1.5 font-semibold shadow-sm transition-colors shrink-0 whitespace-nowrap">
                <iconify-icon icon="lucide:upload" class="text-base text-indigo-600"></iconify-icon>
                <span class="text-xs sm:text-sm">Import</span>
            </button>
            <a href="{{ route('vehicles.expenses.export', request()->query()) }}"
                class="btn bg-white hover:bg-neutral-50 text-neutral-700 border border-neutral-200 px-2.5 sm:px-3.5 py-2 sm:py-2.5 rounded-xl sm:rounded-lg flex items-center justify-center gap-1.5 font-semibold shadow-sm transition-colors shrink-0 whitespace-nowrap">
                <iconify-icon icon="lucide:file-spreadsheet" class="text-base text-emerald-600"></iconify-icon>
                <span class="text-xs sm:text-sm">Xuất Excel</span>
            </a>
            <button type="button"
                onclick="openBatchExpenseModal()"
                class="btn bg-emerald-600 hover:bg-emerald-700 text-white px-3 sm:px-4 py-2 sm:py-2.5 rounded-xl sm:rounded-lg flex-1 sm:flex-initial flex items-center justify-center gap-1.5 font-semibold text-xs sm:text-sm shadow-sm transition-colors whitespace-nowrap"
                title="Dán nhiều dòng từ Excel hoặc dùng AI đọc ảnh giấy viết tay">
                <iconify-icon icon="lucide:table-properties" class="text-base sm:text-lg"></iconify-icon>
                <span>Dán Excel / Đọc ảnh</span>
            </button>
            <button type="button"
                onclick="openQuickAddExpenseModal()"
                class="btn bg-primary-600 hover:bg-primary-700 text-white flex-1 sm:flex-initial px-3 sm:px-4 py-2 sm:py-2.5 rounded-xl sm:rounded-lg flex items-center justify-center gap-1.5 font-semibold text-xs sm:text-sm shadow-sm whitespace-nowrap">
                <iconify-icon icon="lucide:plus" class="text-base sm:text-lg"></iconify-icon>
                <span>Thêm chi phí</span>
            </button>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success bg-success-100 text-success-700 border border-success-200 px-4 py-3 rounded-lg mb-4 flex items-center justify-between">
            <span>{{ session('success') }}</span>
            <button type="button" onclick="this.parentElement.remove()" class="text-success-700/70 hover:text-success-900 text-lg leading-none">&times;</button>
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger bg-danger-100 text-danger-700 border border-danger-200 px-4 py-3 rounded-lg mb-4 flex items-center justify-between">
            <span>{{ session('error') }}</span>
            <button type="button" onclick="this.parentElement.remove()" class="text-danger-700/70 hover:text-danger-900 text-lg leading-none">&times;</button>
        </div>
    @endif

    @if(isset($errors) && $errors->any())
        <div class="alert alert-danger bg-danger-100 text-danger-700 border border-danger-200 px-4 py-3 rounded-lg mb-4">
            <div class="font-bold text-sm mb-1">Vui lòng kiểm tra lại thông tin:</div>
            <ul class="list-disc list-inside text-xs space-y-0.5 mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Thẻ danh sách Sổ chi phí (cùng cấu trúc /processes/packing) --}}
    <div class="card border-0 overflow-hidden shadow-sm">
        <div class="card-header bg-white border-b border-neutral-200 px-3.5 py-2.5 sm:px-6 sm:py-4 flex flex-wrap items-center justify-between gap-2 sm:gap-3">
            <div class="flex flex-wrap items-center gap-2 sm:gap-3">
                <span class="w-3.5 h-3.5 sm:w-4 sm:h-4 rounded-full bg-warning-400 border-4 border-warning-100 shrink-0"></span>
                <h6 class="text-sm sm:text-lg font-bold mb-0 text-neutral-900">Sổ chi phí ({{ number_format($expenseCount) }})</h6>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-rose-50 text-rose-700 border border-rose-200">
                    Tổng ({{ $dateLabel }}): {{ number_format($expenseTotalAmount, 0, ',', '.') }} đ
                </span>
                <span class="hidden md:inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                    Tiền xe / Ship: {{ number_format($expenseShippingAmount, 0, ',', '.') }} đ
                </span>
                <span class="hidden md:inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                    Xăng / Gửi xe / Khác: {{ number_format($expenseOtherAmount, 0, ',', '.') }} đ
                </span>
            </div>

            <div class="flex items-center gap-2.5">
                <span class="text-xs sm:text-sm font-medium text-secondary-light mb-0">Hiển thị</span>
                <form method="GET" action="{{ route('vehicles.index') }}" id="expensePerPageForm">
                    @foreach(request()->except(['per_page', 'tab', 'page']) as $k => $v)
                        @if(!is_array($v) && $v !== null && $v !== '')
                            <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                        @endif
                    @endforeach
                    <select name="per_page" class="form-select form-select-sm w-auto border-neutral-200 rounded-lg py-1 px-2 text-xs"
                        onchange="document.getElementById('expensePerPageForm').submit()">
                        @foreach([25, 50, 100, 200] as $opt)
                            <option value="{{ $opt }}" {{ ($expPerPage ?? 50) == $opt ? 'selected' : '' }}>{{ $opt }}</option>
                        @endforeach
                    </select>
                </form>
            </div>
        </div>

        <div class="card-body p-3 sm:p-6">
            {{-- Giao diện thẻ gọn trên điện thoại --}}
            <div class="md:hidden space-y-2.5">
                @forelse($expenses as $exp)
                    @php
                        $catColor = match($exp->category) {
                            'Tiền xăng' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                            'Gửi xe' => 'bg-cyan-50 text-cyan-700 border-cyan-200',
                            'Mua vật tư / lặt vặt' => 'bg-purple-50 text-purple-700 border-purple-200',
                            'Khác' => 'bg-neutral-100 text-neutral-700 border-neutral-200',
                            default => 'bg-amber-50 text-amber-800 border-amber-200',
                        };
                        $expEditPayload = [
                            'id' => $exp->id,
                            'expense_date' => $exp->expense_date ? $exp->expense_date->format('Y-m-d') : '',
                            'category' => $exp->category,
                            'customer_code' => $exp->customer_code,
                            'customer_name' => $exp->customer_name,
                            'address' => $exp->address,
                            'content' => $exp->content,
                            'order_code' => $exp->order_code,
                            'amount' => $exp->amount,
                            'carrier_name' => $exp->carrier_name,
                            'package_count' => $exp->package_count,
                            'notes' => $exp->notes,
                        ];
                    @endphp
                    <div class="border border-neutral-200 rounded-xl p-3 bg-white space-y-2 shadow-2xs">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="text-xs font-bold text-neutral-500">{{ $exp->expense_date ? $exp->expense_date->format('d/m/Y') : '—' }}</span>
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold border {{ $catColor }}">{{ $exp->category }}</span>
                                    @if($exp->order_code)
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[11px] font-bold bg-primary-50 text-primary-700 border border-primary-200">
                                            SĐH: {{ $exp->order_code }}
                                        </span>
                                    @endif
                                </div>
                                <div class="font-semibold text-sm text-neutral-900 mt-1">{{ $exp->content }}</div>
                                @if($exp->customer_name || $exp->address || $exp->carrier_name)
                                    <div class="text-[11px] text-neutral-500 mt-0.5">
                                        {{ collect([$exp->customer_name, $exp->address, $exp->carrier_name ? 'Nhà xe: ' . $exp->carrier_name : null])->filter()->implode(' · ') }}
                                    </div>
                                @endif
                            </div>
                            <div class="text-sm font-bold text-rose-600 whitespace-nowrap shrink-0">
                                {{ number_format($exp->amount, 0, ',', '.') }} đ
                            </div>
                        </div>
                        <div class="flex items-center justify-end gap-1.5 pt-1.5 border-t border-neutral-100">
                            <button type="button" data-expense="{{ json_encode($expEditPayload) }}"
                                onclick="openEditExpenseModal(JSON.parse(this.dataset.expense))"
                                class="btn bg-primary-50 text-primary-600 hover:bg-primary-100 text-xs px-2.5 py-1 rounded-lg font-semibold">
                                Sửa
                            </button>
                            <form method="POST" action="{{ route('vehicles.expenses.destroy', $exp->id) }}" class="inline m-0"
                                onsubmit="return confirm('Xóa khoản chi phí này?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn bg-danger-50 text-danger-600 hover:bg-danger-100 text-xs px-2.5 py-1 rounded-lg font-semibold">
                                    Xóa
                                </button>
                            </form>
                        </div>
                    </div>
                @empty
                    <div class="text-center py-8 text-xs text-neutral-400">
                        Chưa có khoản chi phí nào. Bấm <strong>Thêm chi phí</strong> hoặc <strong>Dán Excel / Đọc ảnh</strong> để bắt đầu.
                    </div>
                @endforelse
            </div>

            {{-- Bảng đầy đủ trên Desktop --}}
            <div class="hidden md:block table-responsive scroll-sm">
                <table class="table bordered-table sm-table mb-0 w-full">
                    <thead>
                        <tr>
                            <th class="text-center w-12">STT</th>
                            <th class="text-center whitespace-nowrap" title="Ngày tháng">Ngày</th>
                            <th class="whitespace-nowrap">Loại chi</th>
                            <th class="whitespace-nowrap">Mã KH</th>
                            <th class="whitespace-nowrap">Tên KH</th>
                            <th class="whitespace-nowrap">Địa chỉ</th>
                            <th class="min-w-[220px]">Nội dung</th>
                            <th class="text-center whitespace-nowrap">SĐH</th>
                            <th class="text-right whitespace-nowrap" title="Số tiền (₫)">Số tiền</th>
                            <th class="whitespace-nowrap">Nhà xe</th>
                            <th class="text-center whitespace-nowrap">Số kiện</th>
                            <th class="whitespace-nowrap">Ghi chú</th>
                            <th class="text-center whitespace-nowrap w-24">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($expenses as $idx => $exp)
                            @php
                                $stt = $expenses->firstItem() + $idx;
                                $catColor = match($exp->category) {
                                    'Tiền xăng' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'Gửi xe' => 'bg-cyan-50 text-cyan-700 border-cyan-200',
                                    'Mua vật tư / lặt vặt' => 'bg-purple-50 text-purple-700 border-purple-200',
                                    'Khác' => 'bg-neutral-100 text-neutral-700 border-neutral-200',
                                    default => 'bg-amber-50 text-amber-800 border-amber-200',
                                };
                                $expEditPayload = [
                                    'id' => $exp->id,
                                    'expense_date' => $exp->expense_date ? $exp->expense_date->format('Y-m-d') : '',
                                    'category' => $exp->category,
                                    'customer_code' => $exp->customer_code,
                                    'customer_name' => $exp->customer_name,
                                    'address' => $exp->address,
                                    'content' => $exp->content,
                                    'order_code' => $exp->order_code,
                                    'amount' => $exp->amount,
                                    'carrier_name' => $exp->carrier_name,
                                    'package_count' => $exp->package_count,
                                    'notes' => $exp->notes,
                                ];
                            @endphp
                            <tr class="hover:bg-neutral-50/70">
                                <td class="text-center text-xs text-neutral-500">{{ $stt }}</td>
                                <td class="text-center text-xs font-semibold whitespace-nowrap">{{ $exp->expense_date ? $exp->expense_date->format('d/m/Y') : '—' }}</td>
                                <td class="whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold border {{ $catColor }}">
                                        {{ $exp->category }}
                                    </span>
                                </td>
                                <td class="text-xs text-neutral-600">{{ $exp->customer_code ?: '—' }}</td>
                                <td class="text-xs font-semibold text-neutral-800">{{ $exp->customer_name ?: '—' }}</td>
                                <td class="text-xs text-neutral-600">{{ $exp->address ?: '—' }}</td>
                                <td class="text-xs text-neutral-900 font-medium">{{ $exp->content }}</td>
                                <td class="text-center text-xs font-mono text-primary-700 font-semibold">{{ $exp->order_code ?: '—' }}</td>
                                <td class="text-right text-xs font-bold text-rose-600 whitespace-nowrap">{{ number_format($exp->amount, 0, ',', '.') }} đ</td>
                                <td class="text-xs text-neutral-600">{{ $exp->carrier_name ?: '—' }}</td>
                                <td class="text-center text-xs text-neutral-700">{{ $exp->package_count ?? '—' }}</td>
                                <td class="text-xs text-neutral-500">{{ $exp->notes ?: '—' }}</td>
                                <td class="text-center whitespace-nowrap">
                                    <div class="flex items-center justify-center gap-1.5">
                                        <button type="button" data-expense="{{ json_encode($expEditPayload) }}" onclick="openEditExpenseModal(JSON.parse(this.dataset.expense))"
                                            class="p-1.5 rounded-lg bg-primary-50 text-primary-600 hover:bg-primary-100" title="Sửa">
                                            <iconify-icon icon="lucide:edit-3" class="text-sm"></iconify-icon>
                                        </button>
                                        <form method="POST" action="{{ route('vehicles.expenses.destroy', $exp->id) }}" class="inline m-0"
                                            onsubmit="return confirm('Xóa khoản chi phí này?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="p-1.5 rounded-lg bg-danger-50 text-danger-600 hover:bg-danger-100" title="Xóa">
                                                <iconify-icon icon="lucide:trash-2" class="text-sm"></iconify-icon>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="13" class="text-center py-10 text-xs text-neutral-400">
                                    Chưa có khoản chi phí nào trong kỳ đang xem. Bấm <strong>Thêm chi phí</strong> hoặc <strong>Dán Excel / Đọc ảnh</strong> để thêm ngay!
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if($expenses->count() > 0)
                        <tfoot>
                            <tr class="bg-neutral-100 font-bold text-xs">
                                <td colspan="8" class="text-right py-2.5 px-3 text-neutral-800">TỔNG CỘNG THEO BỘ LỌC ({{ number_format($expenseCount) }} khoản):</td>
                                <td class="text-right py-2.5 px-3 text-rose-700 whitespace-nowrap">{{ number_format($expenseTotalAmount, 0, ',', '.') }} đ</td>
                                <td colspan="4"></td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>

            @if($expenses->hasPages())
                <div class="pt-4 mt-3 border-t border-neutral-200">
                    {{ $expenses->links() }}
                </div>
            @endif
        </div>
    </div>

    {{-- MODAL THÊM NHANH 1 KHOẢN CHI PHÍ --}}
    <div id="quickAddExpenseModal" class="fixed inset-0 bg-black/60 items-center justify-center p-4" style="display: none; z-index: 9999999;">
        <div class="bg-white rounded-2xl w-full max-w-2xl shadow-2xl" style="display: flex; flex-direction: column; max-height: 90vh; overflow: hidden;">
            <div class="px-5 py-4 border-b border-neutral-200 flex items-center justify-between bg-neutral-50" style="flex-shrink: 0;">
                <h5 class="font-bold text-base text-neutral-800 m-0">Thêm khoản chi phí mới</h5>
                <button type="button" onclick="document.getElementById('quickAddExpenseModal').style.display = 'none'" class="text-neutral-400 hover:text-neutral-700 text-2xl leading-none">&times;</button>
            </div>
            <form method="POST" action="{{ route('vehicles.expenses.batch') }}" style="display: flex; flex-direction: column; flex: 1 1 auto; min-height: 0; overflow: hidden;">
                @csrf
                <div class="p-5 grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs" style="flex: 1 1 auto; overflow-y: auto;">
                    <div>
                        <label class="font-semibold text-neutral-700 block mb-1">Ngày chi *</label>
                        <input type="date" name="expense_date" value="{{ now()->toDateString() }}" required class="form-control form-control-sm rounded-lg w-full">
                    </div>
                    <div>
                        <label class="font-semibold text-neutral-700 block mb-1">Loại chi phí</label>
                        <select name="category" class="form-select form-select-sm rounded-lg w-full">
                            @foreach($expenseCategories as $cat)
                                <option value="{{ $cat }}">{{ $cat }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="font-semibold text-neutral-700 block mb-1">Nội dung *</label>
                        <input type="text" name="content" required placeholder="VD: Đổ xăng, Gửi xe, Trả ship xe bus, Mua đinh..." class="form-control form-control-sm rounded-lg w-full">
                    </div>
                    <div>
                        <label class="font-semibold text-neutral-700 block mb-1">Số tiền (₫ hoặc 20k, 3.800k) *</label>
                        <input type="text" name="amount" required placeholder="VD: 100k" class="form-control form-control-sm rounded-lg w-full font-bold text-rose-600">
                    </div>
                    <div>
                        <label class="font-semibold text-neutral-700 block mb-1">SĐH (nếu có)</label>
                        <input type="text" name="order_code" placeholder="VD: 6424" class="form-control form-control-sm rounded-lg w-full">
                    </div>
                    <div>
                        <label class="font-semibold text-neutral-700 block mb-1">Tên KH (nếu có)</label>
                        <input type="text" name="customer_name" class="form-control form-control-sm rounded-lg w-full">
                    </div>
                    <div>
                        <label class="font-semibold text-neutral-700 block mb-1">Nhà xe (nếu có)</label>
                        <input type="text" name="carrier_name" class="form-control form-control-sm rounded-lg w-full">
                    </div>
                    <div>
                        <label class="font-semibold text-neutral-700 block mb-1">Mã KH</label>
                        <input type="text" name="customer_code" class="form-control form-control-sm rounded-lg w-full">
                    </div>
                    <div>
                        <label class="font-semibold text-neutral-700 block mb-1">Địa chỉ</label>
                        <input type="text" name="address" class="form-control form-control-sm rounded-lg w-full">
                    </div>
                    <div>
                        <label class="font-semibold text-neutral-700 block mb-1">Số kiện hàng</label>
                        <input type="number" name="package_count" class="form-control form-control-sm rounded-lg w-full">
                    </div>
                    <div>
                        <label class="font-semibold text-neutral-700 block mb-1">Ghi chú</label>
                        <input type="text" name="notes" class="form-control form-control-sm rounded-lg w-full">
                    </div>
                </div>
                <div class="px-5 py-3.5 border-t border-neutral-200 bg-neutral-50 flex items-center justify-end gap-2" style="flex-shrink: 0;">
                    <button type="button" onclick="document.getElementById('quickAddExpenseModal').style.display = 'none'" class="btn btn-neutral px-4 py-2 text-xs rounded-xl">Hủy</button>
                    <button type="submit" class="btn bg-primary-600 hover:bg-primary-700 text-white px-5 py-2 text-xs rounded-xl font-semibold">Lưu khoản chi</button>
                </div>
            </form>
        </div>
    </div>

    {{-- MODAL NHẬP NHIỀU DÒNG / DÁN EXCEL / ĐỌC ẢNH VIẾT TAY --}}
    <div id="batchExpenseModal" class="fixed inset-0 bg-black/60 items-center justify-center p-3" style="display: none; z-index: 9999999;">
        <div class="bg-white rounded-2xl w-full shadow-2xl" style="max-width: 1320px; display: flex; flex-direction: column; max-height: 92vh; overflow: hidden;">
            <div class="px-5 py-3.5 border-b border-neutral-200 flex items-center justify-between bg-neutral-50" style="flex-shrink: 0;">
                <div>
                    <h4 class="font-bold text-base text-neutral-800 m-0">Nhập nhiều dòng (Dán từ Excel &amp; Đọc ảnh viết tay)</h4>
                    <p class="text-xs text-neutral-500 m-0 mt-0.5">
                        Ô <strong>Số tiền</strong> hiểu dạng <code>20k</code>, <code>3.800k</code>; bỏ trống <strong>Ngày</strong> lấy ngày dòng trên; gõ dấu <code>"</code> ở <strong>Nội dung</strong> chép dòng trên; hoặc <strong>Ctrl+V</strong> dán từ Excel.
                    </p>
                </div>
                <button type="button" onclick="closeBatchExpenseModal()" class="text-neutral-400 hover:text-neutral-700 text-2xl leading-none">&times;</button>
            </div>

            <div style="flex: 1 1 auto; min-height: 0; display: flex; flex-direction: column; gap: 10px; padding: 14px 18px; overflow: hidden;">
                <div class="flex items-center justify-between flex-wrap gap-2 bg-indigo-50/60 border border-indigo-200 rounded-xl p-2.5" style="flex-shrink: 0;">
                    <div class="flex items-center flex-wrap gap-2">
                        <label class="btn px-3 py-1.5 rounded-lg text-xs font-semibold inline-flex items-center gap-1.5 cursor-pointer m-0"
                            style="background-color: #7c3aed; color: #ffffff;">
                            <iconify-icon icon="lucide:camera" class="text-sm"></iconify-icon>
                            <span>Đọc ảnh tờ giấy viết tay (AI)</span>
                            <input type="file" id="ocrExpenseImageInput" accept="image/*" class="hidden" onchange="handleExpenseOcrUpload(this)">
                        </label>
                        <span id="ocrExpenseStatus" class="text-xs font-medium text-indigo-700"></span>
                    </div>

                    <div class="flex items-center gap-2">
                        <button type="button" onclick="addBatchExpenseRows(5)" class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-white border border-neutral-300 hover:bg-neutral-100 text-neutral-700">
                            + Thêm 5 dòng
                        </button>
                        <button type="button" onclick="clearBatchExpenseRows()" class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-white border border-danger-200 hover:bg-danger-50 text-danger-600">
                            Xóa hết dòng
                        </button>
                    </div>
                </div>

                <div class="border border-neutral-200 rounded-xl overflow-hidden" style="flex: 1 1 auto; min-height: 0; display: flex; flex-direction: column;">
                    <div class="scroll-sm" style="flex: 1 1 auto; min-height: 200px; max-height: calc(92vh - 280px); overflow: auto;">
                        <table class="table sm-table mb-0 w-full" id="batchExpenseTable">
                            <thead style="position: sticky; top: 0; z-index: 10; background-color: #f3f4f6;">
                                <tr>
                                    <th class="w-10 text-center">#</th>
                                    <th class="w-32">Ngày tháng</th>
                                    <th class="w-36">Loại chi</th>
                                    <th class="w-24">Mã KH</th>
                                    <th class="w-36">Tên KH</th>
                                    <th class="w-28">Địa chỉ</th>
                                    <th class="min-w-[200px]">Nội dung *</th>
                                    <th class="w-28">SĐH</th>
                                    <th class="w-28">Số tiền *</th>
                                    <th class="w-28">Nhà xe</th>
                                    <th class="w-16">Số kiện</th>
                                    <th class="w-32">Ghi chú</th>
                                    <th class="w-10"></th>
                                </tr>
                            </thead>
                            <tbody id="batchExpenseTbody"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="px-5 py-3.5 border-t border-neutral-200 bg-neutral-50 flex items-center justify-between flex-wrap gap-3" style="flex-shrink: 0;">
                <span class="text-xs font-semibold text-neutral-600" id="batchExpenseSummary">0 dòng có dữ liệu</span>
                <div class="flex items-center gap-2.5">
                    <button type="button" onclick="closeBatchExpenseModal()" class="btn btn-neutral px-4 py-2 text-xs rounded-xl font-semibold">Đóng</button>
                    <button type="button" id="batchExpenseSubmitBtn" onclick="submitBatchExpenses()"
                        class="btn bg-primary-600 hover:bg-primary-700 text-white px-5 py-2 text-xs rounded-xl font-semibold shadow-sm">
                        Lưu tất cả vào Sổ chi phí
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- MODAL IMPORT EXCEL --}}
    <div id="importExpenseModal" class="fixed inset-0 bg-black/60 items-center justify-center p-4" style="display: none; z-index: 9999999;">
        <div class="bg-white rounded-2xl w-full max-w-lg shadow-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-neutral-200 flex items-center justify-between bg-neutral-50">
                <h5 class="font-bold text-base text-neutral-800 m-0">Import Chi phí từ Excel / CSV</h5>
                <button type="button" onclick="document.getElementById('importExpenseModal').style.display = 'none'" class="text-neutral-400 hover:text-neutral-700 text-2xl leading-none">&times;</button>
            </div>
            <form method="POST" action="{{ route('vehicles.expenses.import') }}" enctype="multipart/form-data" class="p-5 space-y-4">
                @csrf
                <div class="text-xs text-neutral-600 bg-blue-50 border border-blue-200 rounded-xl p-3 space-y-1">
                    <div class="font-bold text-blue-900">Hỗ trợ đúng cột như sổ giấy:</div>
                    <div><code>STT | Ngày Tháng | Mã KH | Tên KH | Địa chỉ | NỘI DUNG | SĐH | Số tiền cước | Nhà Xe | Số Kiện hàng | Ghi chú</code></div>
                    <div>Tự kế thừa Ngày bị trống, tự hiểu dấu <code>"</code> lặp nội dung và <code>20k</code> / <code>3.800k</code>.</div>
                </div>
                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label class="text-xs font-semibold text-neutral-700">Chọn file Excel (.xlsx, .xls, .csv) *</label>
                        <a href="{{ route('vehicles.expenses.template') }}" class="text-xs font-semibold text-indigo-600 hover:underline">Tải file mẫu</a>
                    </div>
                    <input type="file" name="file" accept=".xlsx,.xls,.csv" required class="form-control rounded-xl text-xs">
                </div>
                <div class="flex items-center justify-end gap-2 pt-2 border-t border-neutral-100">
                    <button type="button" onclick="document.getElementById('importExpenseModal').style.display = 'none'" class="btn btn-neutral px-4 py-2 text-xs rounded-xl">Hủy</button>
                    <button type="submit" class="btn bg-primary-600 hover:bg-primary-700 text-white px-4 py-2 text-xs rounded-xl font-semibold">Import ngay</button>
                </div>
            </form>
        </div>
    </div>

    {{-- MODAL SỬA KHOẢN CHI PHÍ --}}
    <div id="editExpenseModal" class="fixed inset-0 bg-black/60 items-center justify-center p-4" style="display: none; z-index: 9999999;">
        <div class="bg-white rounded-2xl w-full max-w-2xl shadow-2xl" style="display: flex; flex-direction: column; max-height: 90vh; overflow: hidden;">
            <div class="px-5 py-4 border-b border-neutral-200 flex items-center justify-between bg-neutral-50" style="flex-shrink: 0;">
                <h5 class="font-bold text-base text-neutral-800 m-0">Sửa khoản chi phí</h5>
                <button type="button" onclick="document.getElementById('editExpenseModal').style.display = 'none'" class="text-neutral-400 hover:text-neutral-700 text-2xl leading-none">&times;</button>
            </div>
            <form id="editExpenseForm" method="POST" action="" style="display: flex; flex-direction: column; flex: 1 1 auto; min-height: 0; overflow: hidden;">
                @csrf
                @method('PUT')
                <div class="p-5 grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs" style="flex: 1 1 auto; overflow-y: auto;">
                    <div>
                        <label class="font-semibold text-neutral-700 block mb-1">Ngày chi *</label>
                        <input type="date" name="expense_date" id="ee_date" required class="form-control form-control-sm rounded-lg w-full">
                    </div>
                    <div>
                        <label class="font-semibold text-neutral-700 block mb-1">Loại chi phí</label>
                        <select name="category" id="ee_category" class="form-select form-select-sm rounded-lg w-full">
                            @foreach($expenseCategories as $cat)
                                <option value="{{ $cat }}">{{ $cat }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="font-semibold text-neutral-700 block mb-1">Nội dung *</label>
                        <input type="text" name="content" id="ee_content" required class="form-control form-control-sm rounded-lg w-full">
                    </div>
                    <div>
                        <label class="font-semibold text-neutral-700 block mb-1">Số tiền (₫ hoặc 20k) *</label>
                        <input type="text" name="amount" id="ee_amount" required class="form-control form-control-sm rounded-lg w-full font-bold text-rose-600">
                    </div>
                    <div>
                        <label class="font-semibold text-neutral-700 block mb-1">SĐH</label>
                        <input type="text" name="order_code" id="ee_order_code" class="form-control form-control-sm rounded-lg w-full">
                    </div>
                    <div>
                        <label class="font-semibold text-neutral-700 block mb-1">Mã KH</label>
                        <input type="text" name="customer_code" id="ee_customer_code" class="form-control form-control-sm rounded-lg w-full">
                    </div>
                    <div>
                        <label class="font-semibold text-neutral-700 block mb-1">Tên KH</label>
                        <input type="text" name="customer_name" id="ee_customer_name" class="form-control form-control-sm rounded-lg w-full">
                    </div>
                    <div>
                        <label class="font-semibold text-neutral-700 block mb-1">Địa chỉ</label>
                        <input type="text" name="address" id="ee_address" class="form-control form-control-sm rounded-lg w-full">
                    </div>
                    <div>
                        <label class="font-semibold text-neutral-700 block mb-1">Nhà xe</label>
                        <input type="text" name="carrier_name" id="ee_carrier_name" class="form-control form-control-sm rounded-lg w-full">
                    </div>
                    <div>
                        <label class="font-semibold text-neutral-700 block mb-1">Số kiện hàng</label>
                        <input type="number" name="package_count" id="ee_package_count" class="form-control form-control-sm rounded-lg w-full">
                    </div>
                    <div>
                        <label class="font-semibold text-neutral-700 block mb-1">Ghi chú</label>
                        <input type="text" name="notes" id="ee_notes" class="form-control form-control-sm rounded-lg w-full">
                    </div>
                </div>
                <div class="px-5 py-3.5 border-t border-neutral-200 bg-neutral-50 flex items-center justify-end gap-2" style="flex-shrink: 0;">
                    <button type="button" onclick="document.getElementById('editExpenseModal').style.display = 'none'" class="btn btn-neutral px-4 py-2 text-xs rounded-xl">Hủy</button>
                    <button type="submit" class="btn bg-primary-600 hover:bg-primary-700 text-white px-5 py-2 text-xs rounded-xl font-semibold">Lưu thay đổi</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const EXPENSE_CATEGORIES = @json($expenseCategories);
        let batchExpenseRows = [];

        function escExp(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function openQuickAddExpenseModal() {
            document.getElementById('quickAddExpenseModal').style.display = 'flex';
        }

        function openEditExpenseModal(exp) {
            document.getElementById('editExpenseForm').action = '/vehicles/expenses/' + exp.id;
            document.getElementById('ee_date').value = exp.expense_date || '';
            document.getElementById('ee_category').value = exp.category || EXPENSE_CATEGORIES[0];
            document.getElementById('ee_content').value = exp.content || '';
            document.getElementById('ee_amount').value = exp.amount || 0;
            document.getElementById('ee_order_code').value = exp.order_code || '';
            document.getElementById('ee_customer_code').value = exp.customer_code || '';
            document.getElementById('ee_customer_name').value = exp.customer_name || '';
            document.getElementById('ee_address').value = exp.address || '';
            document.getElementById('ee_carrier_name').value = exp.carrier_name || '';
            document.getElementById('ee_package_count').value = exp.package_count ?? '';
            document.getElementById('ee_notes').value = exp.notes || '';
            document.getElementById('editExpenseModal').style.display = 'flex';
        }

        function openBatchExpenseModal() {
            if (batchExpenseRows.length === 0) {
                addBatchExpenseRows(5, true);
            } else {
                renderBatchExpenseRows();
            }
            document.getElementById('batchExpenseModal').style.display = 'flex';
        }

        function closeBatchExpenseModal() {
            document.getElementById('batchExpenseModal').style.display = 'none';
        }

        function makeEmptyBatchRow(defaultDate = '') {
            return {
                expense_date: defaultDate,
                category: EXPENSE_CATEGORIES[0],
                customer_code: '',
                customer_name: '',
                address: '',
                content: '',
                order_code: '',
                amount: '',
                carrier_name: '',
                package_count: '',
                notes: '',
            };
        }

        function addBatchExpenseRows(count = 5, withTodayFirst = false) {
            const today = '{{ now()->toDateString() }}';
            for (let i = 0; i < count; i++) {
                batchExpenseRows.push(makeEmptyBatchRow(withTodayFirst && i === 0 && batchExpenseRows.length === 0 ? today : ''));
            }
            renderBatchExpenseRows();
        }

        function clearBatchExpenseRows() {
            batchExpenseRows = [];
            document.getElementById('ocrExpenseStatus').textContent = '';
            addBatchExpenseRows(3, true);
        }

        function renderBatchExpenseRows() {
            const tbody = document.getElementById('batchExpenseTbody');
            if (!tbody) return;

            tbody.innerHTML = batchExpenseRows.map((r, idx) => {
                const catOpts = EXPENSE_CATEGORIES.map(c =>
                    `<option value="${escExp(c)}" ${r.category === c ? 'selected' : ''}>${escExp(c)}</option>`
                ).join('');

                return `
                    <tr>
                        <td class="text-center text-xs text-neutral-500">${idx + 1}</td>
                        <td><input type="text" data-row="${idx}" data-field="expense_date" value="${escExp(r.expense_date)}" placeholder="${idx === 0 ? 'yyyy-mm-dd' : 'Trống=trên'}" oninput="onBatchCellInput(this)" onpaste="onBatchPaste(event, ${idx}, 0)" class="form-control form-control-sm rounded text-xs px-1.5 py-1"></td>
                        <td><select data-row="${idx}" data-field="category" onchange="onBatchCellInput(this)" class="form-select form-select-sm rounded text-xs px-1.5 py-1">${catOpts}</select></td>
                        <td><input type="text" data-row="${idx}" data-field="customer_code" value="${escExp(r.customer_code)}" oninput="onBatchCellInput(this)" onpaste="onBatchPaste(event, ${idx}, 1)" class="form-control form-control-sm rounded text-xs px-1.5 py-1"></td>
                        <td><input type="text" data-row="${idx}" data-field="customer_name" value="${escExp(r.customer_name)}" oninput="onBatchCellInput(this)" onpaste="onBatchPaste(event, ${idx}, 2)" class="form-control form-control-sm rounded text-xs px-1.5 py-1"></td>
                        <td><input type="text" data-row="${idx}" data-field="address" value="${escExp(r.address)}" oninput="onBatchCellInput(this)" onpaste="onBatchPaste(event, ${idx}, 3)" class="form-control form-control-sm rounded text-xs px-1.5 py-1"></td>
                        <td><input type="text" data-row="${idx}" data-field="content" value="${escExp(r.content)}" placeholder='Nội dung hoặc "' oninput="onBatchCellInput(this)" onpaste="onBatchPaste(event, ${idx}, 4)" class="form-control form-control-sm rounded text-xs px-1.5 py-1"></td>
                        <td><input type="text" data-row="${idx}" data-field="order_code" value="${escExp(r.order_code)}" oninput="onBatchCellInput(this)" onpaste="onBatchPaste(event, ${idx}, 5)" class="form-control form-control-sm rounded text-xs px-1.5 py-1"></td>
                        <td><input type="text" data-row="${idx}" data-field="amount" value="${escExp(r.amount)}" placeholder="20k / số" oninput="onBatchCellInput(this)" onpaste="onBatchPaste(event, ${idx}, 6)" class="form-control form-control-sm rounded text-xs px-1.5 py-1 font-bold text-rose-600 text-right"></td>
                        <td><input type="text" data-row="${idx}" data-field="carrier_name" value="${escExp(r.carrier_name)}" oninput="onBatchCellInput(this)" onpaste="onBatchPaste(event, ${idx}, 7)" class="form-control form-control-sm rounded text-xs px-1.5 py-1"></td>
                        <td><input type="text" data-row="${idx}" data-field="package_count" value="${escExp(r.package_count)}" oninput="onBatchCellInput(this)" onpaste="onBatchPaste(event, ${idx}, 8)" class="form-control form-control-sm rounded text-xs px-1.5 py-1 text-center"></td>
                        <td><input type="text" data-row="${idx}" data-field="notes" value="${escExp(r.notes)}" oninput="onBatchCellInput(this)" onpaste="onBatchPaste(event, ${idx}, 9)" class="form-control form-control-sm rounded text-xs px-1.5 py-1"></td>
                        <td class="text-center"><button type="button" onclick="removeBatchExpenseRow(${idx})" class="text-rose-500 hover:text-rose-700 text-base leading-none">&times;</button></td>
                    </tr>
                `;
            }).join('');

            updateBatchSummary();
        }

        function onBatchCellInput(el) {
            const idx = Number(el.dataset.row);
            const field = el.dataset.field;
            if (batchExpenseRows[idx]) {
                batchExpenseRows[idx][field] = el.value;
                updateBatchSummary();
            }
        }

        function removeBatchExpenseRow(idx) {
            batchExpenseRows.splice(idx, 1);
            renderBatchExpenseRows();
        }

        function onBatchPaste(e, startRow, startCol) {
            const text = (e.clipboardData || window.clipboardData)?.getData('text') || '';
            if (!text.includes('\t') && !text.includes('\n')) {
                return;
            }
            e.preventDefault();

            const fieldOrder = [
                'expense_date', 'customer_code', 'customer_name', 'address',
                'content', 'order_code', 'amount', 'carrier_name', 'package_count', 'notes'
            ];
            const lines = text.replace(/\r\n/g, '\n').replace(/\r/g, '\n').split('\n').filter(l => l.trim() !== '');

            while (batchExpenseRows.length < startRow + lines.length) {
                batchExpenseRows.push(makeEmptyBatchRow());
            }

            lines.forEach((line, rOffset) => {
                const cells = line.split('\t');
                cells.forEach((val, cOffset) => {
                    const targetField = fieldOrder[startCol + cOffset];
                    if (targetField && batchExpenseRows[startRow + rOffset]) {
                        batchExpenseRows[startRow + rOffset][targetField] = val.trim();
                    }
                });
            });

            renderBatchExpenseRows();
        }

        function updateBatchSummary() {
            const filled = batchExpenseRows.filter(r => String(r.content || '').trim() !== '' || String(r.amount || '').trim() !== '');
            const el = document.getElementById('batchExpenseSummary');
            if (el) el.textContent = `${filled.length} dòng có dữ liệu`;
        }

        async function handleExpenseOcrUpload(input) {
            const file = input.files?.[0];
            if (!file) return;

            const statusEl = document.getElementById('ocrExpenseStatus');
            if (statusEl) statusEl.textContent = 'Đang gửi ảnh cho AI đọc chữ viết tay...';

            const fd = new FormData();
            fd.append('image', file);

            try {
                const res = await fetch('{{ route("vehicles.expenses.ocr") }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                    },
                    body: fd,
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    throw new Error(data.message || 'Không thể đọc ảnh.');
                }

                const parsed = data.rows || [];
                if (parsed.length === 0) {
                    throw new Error('Không tìm thấy dòng chi phí nào trong ảnh.');
                }

                const nonEmptyExisting = batchExpenseRows.filter(r => String(r.content || '').trim() !== '' || String(r.amount || '').trim() !== '');
                batchExpenseRows = nonEmptyExisting.concat(parsed);
                renderBatchExpenseRows();

                if (statusEl) statusEl.textContent = data.message;
            } catch (err) {
                if (statusEl) statusEl.textContent = '';
                alert(err.message || 'Lỗi khi đọc ảnh.');
            } finally {
                input.value = '';
            }
        }

        async function submitBatchExpenses() {
            const validRows = batchExpenseRows.filter(r => String(r.content || '').trim() !== '' || String(r.amount || '').trim() !== '');
            if (validRows.length === 0) {
                alert('Vui lòng nhập ít nhất 1 dòng chi phí.');
                return;
            }

            const btn = document.getElementById('batchExpenseSubmitBtn');
            if (btn) btn.disabled = true;

            try {
                const res = await fetch('{{ route("vehicles.expenses.batch") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ rows: validRows }),
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    throw new Error(data.message || 'Không thể lưu chi phí.');
                }

                alert(data.message || 'Đã lưu chi phí thành công!');
                window.location.href = '{{ route("vehicles.index") }}';
            } catch (err) {
                alert(err.message || 'Lỗi khi lưu chi phí.');
            } finally {
                if (btn) btn.disabled = false;
            }
        }
    </script>
@endsection
