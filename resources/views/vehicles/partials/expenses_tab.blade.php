{{-- 4 Thẻ KPI Chi phí --}}
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
    <div class="bg-white border border-neutral-200 rounded-2xl p-4 shadow-2xs flex items-center gap-3.5">
        <div class="w-11 h-11 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center text-xl shrink-0">
            <iconify-icon icon="solar:wallet-money-bold-duotone"></iconify-icon>
        </div>
        <div class="min-w-0">
            <div class="text-xs text-neutral-500 font-medium">Tổng chi phí ({{ $dateLabel }})</div>
            <div class="text-lg font-bold text-rose-600 mt-0.5 truncate">{{ number_format($expenseTotalAmount, 0, ',', '.') }} ₫</div>
        </div>
    </div>

    <div class="bg-white border border-neutral-200 rounded-2xl p-4 shadow-2xs flex items-center gap-3.5">
        <div class="w-11 h-11 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center text-xl shrink-0">
            <iconify-icon icon="lucide:receipt"></iconify-icon>
        </div>
        <div class="min-w-0">
            <div class="text-xs text-neutral-500 font-medium">Tổng số khoản chi</div>
            <div class="text-lg font-bold text-neutral-800 mt-0.5">{{ number_format($expenseCount) }} <span class="text-xs font-normal text-neutral-500">dòng</span></div>
        </div>
    </div>

    <div class="bg-white border border-neutral-200 rounded-2xl p-4 shadow-2xs flex items-center gap-3.5">
        <div class="w-11 h-11 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-xl shrink-0">
            <iconify-icon icon="mdi:truck-delivery-outline"></iconify-icon>
        </div>
        <div class="min-w-0">
            <div class="text-xs text-neutral-500 font-medium">Trả tiền xe / Ship</div>
            <div class="text-lg font-bold text-amber-700 mt-0.5 truncate">{{ number_format($expenseShippingAmount, 0, ',', '.') }} ₫</div>
        </div>
    </div>

    <div class="bg-white border border-neutral-200 rounded-2xl p-4 shadow-2xs flex items-center gap-3.5">
        <div class="w-11 h-11 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-xl shrink-0">
            <iconify-icon icon="solar:gas-station-bold-duotone"></iconify-icon>
        </div>
        <div class="min-w-0">
            <div class="text-xs text-neutral-500 font-medium">Xăng / Gửi xe / Chi khác</div>
            <div class="text-lg font-bold text-emerald-700 mt-0.5 truncate">{{ number_format($expenseOtherAmount, 0, ',', '.') }} ₫</div>
        </div>
    </div>
</div>

{{-- Thanh lọc & Công cụ --}}
<div class="bg-white border border-neutral-200 rounded-2xl p-4 shadow-2xs mb-4 flex flex-col gap-3">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <form method="GET" action="{{ route('vehicles.index') }}" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="tab" value="expenses">
            @foreach(request()->except(['exp_search', 'exp_category', 'tab', 'page']) as $k => $v)
                @if(!is_array($v) && $v !== null && $v !== '')
                    <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                @endif
            @endforeach
            <div class="relative w-56 md:w-64">
                <iconify-icon icon="lucide:search" class="absolute left-3 top-1/2 -translate-y-1/2 text-neutral-400 text-sm"></iconify-icon>
                <input type="text" name="exp_search" value="{{ request('exp_search') }}"
                    placeholder="Tìm tên KH, nội dung, SĐH, nhà xe..."
                    class="w-full pl-9 pr-3 py-1.5 text-xs border border-neutral-300 rounded-lg focus:outline-hidden bg-neutral-50/50">
            </div>

            <select name="exp_category" class="py-1.5 px-2.5 text-xs border border-neutral-300 rounded-lg bg-white" onchange="this.form.submit()">
                <option value="">-- Tất cả loại chi --</option>
                @foreach($expenseCategories as $cat)
                    <option value="{{ $cat }}" {{ request('exp_category') === $cat ? 'selected' : '' }}>{{ $cat }}</option>
                @endforeach
            </select>

            <button type="submit" class="px-3 py-1.5 bg-neutral-800 hover:bg-neutral-900 text-white rounded-lg text-xs font-semibold inline-flex items-center gap-1">
                <iconify-icon icon="lucide:filter" class="text-sm"></iconify-icon>
                Lọc
            </button>

            @if(request()->anyFilled(['exp_search', 'exp_category', 'date_preset', 'start_date', 'end_date']))
                <a href="{{ route('vehicles.index', ['tab' => 'expenses']) }}" class="px-2.5 py-1.5 text-danger-600 bg-danger-50 hover:bg-danger-100 rounded-lg text-xs font-semibold inline-flex items-center gap-1">
                    <iconify-icon icon="lucide:x" class="text-sm"></iconify-icon>
                    Xóa lọc
                </a>
            @endif
        </form>

        <div class="flex items-center flex-wrap gap-2">
            <button type="button" onclick="openBatchExpenseModal()"
                class="btn px-3.5 py-1.5 rounded-lg text-xs font-semibold inline-flex items-center gap-1.5 shadow-2xs"
                style="background-color: #2563eb; color: #ffffff; border: none;">
                <iconify-icon icon="lucide:table-properties" class="text-sm"></iconify-icon>
                <span>Nhập nhiều dòng / Dán Excel / Đọc ảnh</span>
            </button>
            <button type="button" onclick="document.getElementById('importExpenseModal').style.display = 'flex'"
                class="btn px-3 py-1.5 rounded-lg text-xs font-semibold inline-flex items-center gap-1.5 shadow-2xs"
                style="background-color: #4f46e5; color: #ffffff; border: none;">
                <iconify-icon icon="solar:upload-minimalistic-bold" class="text-sm"></iconify-icon>
                <span>Import Excel</span>
            </button>
            <a href="{{ route('vehicles.expenses.export', request()->query()) }}"
                class="btn px-3 py-1.5 rounded-lg text-xs font-semibold inline-flex items-center gap-1.5 shadow-2xs"
                style="background-color: #059669; color: #ffffff; border: none;">
                <iconify-icon icon="solar:file-spreadsheet-bold" class="text-sm"></iconify-icon>
                <span>Xuất Excel</span>
            </a>
        </div>
    </div>

    <div class="flex items-center justify-between flex-wrap gap-2">
        <x-date-filter :action="route('vehicles.index')" />

        <form method="GET" action="{{ route('vehicles.index') }}" class="flex items-center gap-1.5">
            <input type="hidden" name="tab" value="expenses">
            @foreach(request()->except(['per_page', 'tab', 'page']) as $k => $v)
                @if(!is_array($v) && $v !== null && $v !== '')
                    <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                @endif
            @endforeach
            <span class="text-xs text-neutral-500">Hiển thị</span>
            <select name="per_page" class="form-select form-select-sm w-auto border-neutral-200 rounded-lg py-1 px-2 text-xs" onchange="this.form.submit()">
                @foreach([25, 50, 100, 200] as $opt)
                    <option value="{{ $opt }}" {{ ($expPerPage ?? 50) == $opt ? 'selected' : '' }}>{{ $opt }}</option>
                @endforeach
            </select>
        </form>
    </div>
</div>

{{-- Thanh nhập nhanh 1 dòng (rất tiện cho Tiền xăng, Gửi xe, Tiền cước lẻ) --}}
<div class="bg-blue-50/50 border border-blue-200 rounded-2xl p-3.5 mb-4">
    <form method="POST" action="{{ route('vehicles.expenses.batch') }}" class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-12 gap-2 items-end">
        @csrf
        <div class="lg:col-span-2">
            <label class="text-[11px] font-semibold text-neutral-600 block mb-1">Ngày chi</label>
            <input type="date" name="expense_date" value="{{ now()->toDateString() }}" required
                class="form-control form-control-sm rounded-lg text-xs border-neutral-300 bg-white">
        </div>
        <div class="lg:col-span-2">
            <label class="text-[11px] font-semibold text-neutral-600 block mb-1">Loại chi phí</label>
            <select name="category" class="form-select form-select-sm rounded-lg text-xs border-neutral-300 bg-white">
                @foreach($expenseCategories as $cat)
                    <option value="{{ $cat }}">{{ $cat }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-span-2 lg:col-span-3">
            <label class="text-[11px] font-semibold text-neutral-600 block mb-1">Nội dung <span class="text-danger-600">*</span></label>
            <input type="text" name="content" required placeholder="VD: Đổ xăng, Gửi xe, Trả ship xe bus..."
                class="form-control form-control-sm rounded-lg text-xs border-neutral-300 bg-white">
        </div>
        <div class="lg:col-span-1">
            <label class="text-[11px] font-semibold text-neutral-600 block mb-1">Số tiền <span class="text-danger-600">*</span></label>
            <input type="text" name="amount" required placeholder="VD: 100k"
                class="form-control form-control-sm rounded-lg text-xs border-neutral-300 bg-white font-bold text-rose-600"
                title="Hỗ trợ nhập nhanh: 20k, 150k, 3.800k hoặc số thường">
        </div>
        <div class="lg:col-span-1">
            <label class="text-[11px] font-semibold text-neutral-600 block mb-1">Tên KH</label>
            <input type="text" name="customer_name" placeholder="Nếu có"
                class="form-control form-control-sm rounded-lg text-xs border-neutral-300 bg-white">
        </div>
        <div class="lg:col-span-1">
            <label class="text-[11px] font-semibold text-neutral-600 block mb-1">SĐH</label>
            <input type="text" name="order_code" placeholder="VD: 6424"
                class="form-control form-control-sm rounded-lg text-xs border-neutral-300 bg-white">
        </div>
        <div class="lg:col-span-1">
            <label class="text-[11px] font-semibold text-neutral-600 block mb-1">Nhà xe</label>
            <input type="text" name="carrier_name" placeholder="Nếu có"
                class="form-control form-control-sm rounded-lg text-xs border-neutral-300 bg-white">
        </div>
        <div class="lg:col-span-1">
            <button type="submit" class="w-full py-1.5 px-2.5 rounded-lg text-xs font-bold shadow-2xs"
                style="background-color: #059669; color: #ffffff; border: none;">
                + Lưu
            </button>
        </div>
    </form>
</div>

{{-- Bảng danh sách Chi phí --}}
<div class="bg-white border border-neutral-200 rounded-2xl shadow-2xs overflow-hidden">
    <div class="table-responsive scroll-sm">
        <table class="table bordered-table sm-table mb-0 w-full">
            <thead class="bg-neutral-50">
                <tr>
                    <th class="text-center w-12">STT</th>
                    <th class="text-center whitespace-nowrap">Ngày tháng</th>
                    <th class="whitespace-nowrap">Loại chi</th>
                    <th class="whitespace-nowrap">Mã KH</th>
                    <th class="whitespace-nowrap">Tên KH</th>
                    <th class="whitespace-nowrap">Địa chỉ</th>
                    <th class="min-w-[220px]">Nội dung</th>
                    <th class="text-center whitespace-nowrap">SĐH</th>
                    <th class="text-right whitespace-nowrap">Số tiền (₫)</th>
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
                            Chưa có khoản chi phí nào trong kỳ đang xem. Dùng dòng nhập nhanh bên trên, dán từ Excel hoặc đọc ảnh tờ giấy viết tay để thêm ngay!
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
    <div class="px-5 py-3 border-t border-neutral-200">
        {{ $expenses->links() }}
    </div>
</div>

{{-- MODAL NHẬP NHIỀU DÒNG / DÁN EXCEL / ĐỌC ẢNH VIẾT TAY --}}
<div id="batchExpenseModal" class="fixed inset-0 bg-black/60 items-center justify-center p-3" style="display: none; z-index: 9999999;">
    <div class="bg-white rounded-2xl w-full shadow-2xl" style="max-width: 1320px; display: flex; flex-direction: column; max-height: 92vh; overflow: hidden;">
        <div class="px-5 py-3.5 border-b border-neutral-200 flex items-center justify-between bg-neutral-50" style="flex-shrink: 0;">
            <div>
                <h4 class="font-bold text-base text-neutral-800 m-0">Nhập bảng chi phí (Hỗ trợ Dán Excel &amp; Đọc ảnh giấy viết tay)</h4>
                <p class="text-xs text-neutral-500 m-0 mt-0.5">
                    Mẹo: Ô <strong>Số tiền</strong> hiểu dạng <code>20k</code>, <code>3.800k</code>; bỏ trống <strong>Ngày</strong> sẽ lấy ngày dòng trên; gõ dấu <code>"</code> ở <strong>Nội dung</strong> sẽ tự chép dòng trên; hoặc bấm <strong>Ctrl+V</strong> để dán cả bảng từ Excel.
                </p>
            </div>
            <button type="button" onclick="closeBatchExpenseModal()" class="text-neutral-400 hover:text-neutral-700 text-2xl leading-none">&times;</button>
        </div>

        <div style="flex: 1 1 auto; min-height: 0; display: flex; flex-direction: column; gap: 10px; padding: 14px 18px; overflow: hidden;">
            {{-- Thanh công cụ nhanh: Đọc từ ảnh + Thêm dòng + Dán Excel --}}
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

            {{-- Bảng nhập liệu --}}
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
                    class="btn px-5 py-2 text-xs rounded-xl font-semibold shadow-sm"
                    style="background-color: #2563eb; color: #ffffff; border: none;">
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
                <button type="submit" class="btn px-4 py-2 text-xs rounded-xl font-semibold" style="background-color: #4f46e5; color: #ffffff; border: none;">Import ngay</button>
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
                <button type="submit" class="btn px-5 py-2 text-xs rounded-xl font-semibold" style="background-color: #2563eb; color: #ffffff; border: none;">Lưu thay đổi</button>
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
        return; // Dán 1 ô bình thường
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

        // Xóa các dòng rỗng mặc định rồi đưa dữ liệu AI đọc vào bảng để người dùng kiểm tra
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
        window.location.href = '{{ route("vehicles.index", ["tab" => "expenses"]) }}';
    } catch (err) {
        alert(err.message || 'Lỗi khi lưu chi phí.');
    } finally {
        if (btn) btn.disabled = false;
    }
}
</script>
