<div class="col-span-12">
    <div class="bg-white border border-neutral-200 rounded-2xl shadow-sm overflow-hidden">
        <div class="p-4 border-b border-neutral-200 bg-neutral-50/60 flex items-center justify-between flex-wrap gap-3">
            <div class="flex items-start gap-2.5">
                <div class="w-9 h-9 rounded-xl bg-sky-50 text-sky-600 border border-sky-200 flex items-center justify-center shrink-0">
                    <iconify-icon icon="lucide:calendar-clock" class="text-lg"></iconify-icon>
                </div>
                <div>
                    <h5 class="font-bold text-base text-neutral-800 m-0">Ủy quyền lên đơn theo thời gian (Lên đơn hộ)</h5>
                    <p class="text-xs text-neutral-500 mt-0.5 mb-0">
                        Cài ngày giờ để nhân viên của <strong>Nhóm phụ trách</strong> được phép chọn và lên đơn cho khách hàng của <strong>Nhóm khách hàng</strong> khác.
                    </p>
                </div>
            </div>
            <button type="button" onclick="openCreateDelegationModal()"
                class="btn btn-sm bg-sky-600 hover:bg-sky-700 text-white rounded-lg flex items-center gap-2 px-3.5 py-2 text-xs font-semibold shadow-sm whitespace-nowrap">
                <iconify-icon icon="lucide:plus" class="text-base"></iconify-icon>
                <span>Cài lịch lên đơn hộ</span>
            </button>
        </div>

        {{-- Mobile Card View --}}
        <div class="md:hidden p-3 space-y-2.5">
            @forelse($delegations as $del)
                @php
                    $rtStatus = $del->runtime_status;
                    $statusBadge = match ($rtStatus) {
                        'active'   => ['Đang hiệu lực', 'bg-emerald-50 text-emerald-700 border-emerald-200'],
                        'upcoming' => ['Sắp diễn ra', 'bg-sky-50 text-sky-700 border-sky-200'],
                        'inactive' => ['Đang tắt', 'bg-amber-50 text-amber-700 border-amber-200'],
                        default    => ['Hết hạn', 'bg-neutral-100 text-neutral-500 border-neutral-200'],
                    };
                @endphp
                <div class="border border-neutral-200 rounded-xl p-3 space-y-2 text-xs bg-white">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-1.5 flex-wrap font-bold text-neutral-800">
                            <span class="px-2 py-0.5 rounded bg-primary-50 text-primary-700 border border-primary-200">{{ $del->actingGroup?->name ?? '—' }}</span>
                            <iconify-icon icon="lucide:arrow-right" class="text-neutral-400"></iconify-icon>
                            <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200">{{ $del->targetGroup?->name ?? '—' }}</span>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold border {{ $statusBadge[1] }} shrink-0">{{ $statusBadge[0] }}</span>
                    </div>
                    <div class="text-[11px] text-neutral-600 space-y-0.5">
                        <div>Từ: <strong>{{ $del->starts_at?->format('H:i d/m/Y') }}</strong></div>
                        <div>Đến: <strong>{{ $del->ends_at?->format('H:i d/m/Y') }}</strong></div>
                        @if($del->note)
                            <div class="text-neutral-500 italic">{{ $del->note }}</div>
                        @endif
                    </div>
                    <div class="flex items-center justify-end gap-2 pt-1.5 border-t border-neutral-100">
                        <form action="{{ route('market-groups.delegations.toggle', $del) }}" method="POST" class="inline">
                            @csrf
                            <button type="submit" class="px-2.5 py-1 rounded-lg border text-[11px] font-semibold {{ $del->is_active ? 'border-amber-200 bg-amber-50 text-amber-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700' }}">
                                {{ $del->is_active ? 'Tạm tắt' : 'Bật lại' }}
                            </button>
                        </form>
                        <button type="button" onclick="openEditDelegationModal(this)"
                            data-id="{{ $del->id }}"
                            data-acting="{{ $del->acting_market_group_id }}"
                            data-target="{{ $del->target_market_group_id }}"
                            data-starts="{{ $del->starts_at?->format('Y-m-d\TH:i') }}"
                            data-ends="{{ $del->ends_at?->format('Y-m-d\TH:i') }}"
                            data-note="{{ $del->note }}"
                            data-active="{{ $del->is_active ? '1' : '0' }}"
                            class="px-2.5 py-1 rounded-lg border border-neutral-200 bg-neutral-50 text-neutral-700 text-[11px] font-semibold">
                            Sửa
                        </button>
                        <form action="{{ route('market-groups.delegations.destroy', $del) }}" method="POST" onsubmit="return confirm('Xóa lịch lên đơn hộ này?')" class="inline">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="px-2.5 py-1 rounded-lg border border-danger-200 bg-danger-50 text-danger-600 text-[11px] font-semibold">Xóa</button>
                        </form>
                    </div>
                </div>
            @empty
                <div class="py-8 text-center text-xs text-neutral-400">
                    Chưa có lịch ủy quyền lên đơn hộ nào. Nhấn "Cài lịch lên đơn hộ" khi cần hỗ trợ nhóm khác.
                </div>
            @endforelse
        </div>

        {{-- Desktop Table View --}}
        <div class="hidden md:block p-1 overflow-x-auto">
            <table class="table bordered-table mb-0 w-full text-left" id="marketGroupDelegationsTable">
                <thead>
                    <tr class="bg-neutral-50 text-neutral-600 font-semibold text-xs uppercase border-b border-neutral-200">
                        <th class="py-3 px-4">Nhóm phụ trách (Lên đơn hộ)</th>
                        <th class="py-3 px-4">Nhóm khách hàng</th>
                        <th class="py-3 px-4">Khoảng thời gian áp dụng</th>
                        <th class="py-3 px-4 text-center">Trạng thái</th>
                        <th class="py-3 px-4">Ghi chú</th>
                        <th class="py-3 px-4 text-center" style="width: 160px;">Hành động</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200 text-xs">
                    @forelse($delegations as $del)
                        @php
                            $rtStatus = $del->runtime_status;
                            $statusBadge = match ($rtStatus) {
                                'active'   => ['Đang hiệu lực', 'bg-emerald-50 text-emerald-700 border-emerald-200'],
                                'upcoming' => ['Sắp diễn ra', 'bg-sky-50 text-sky-700 border-sky-200'],
                                'inactive' => ['Đang tắt', 'bg-amber-50 text-amber-700 border-amber-200'],
                                default    => ['Hết hạn', 'bg-neutral-100 text-neutral-500 border-neutral-200'],
                            };
                        @endphp
                        <tr class="hover:bg-neutral-50/70 transition-colors">
                            <td class="py-3 px-4">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-primary-50 text-primary-700 border border-primary-200 font-bold">
                                    <iconify-icon icon="lucide:users"></iconify-icon>
                                    {{ $del->actingGroup?->name ?? '—' }}
                                    @if($del->actingGroup?->code)
                                        <span class="text-[10px] opacity-75">({{ $del->actingGroup->code }})</span>
                                    @endif
                                </span>
                            </td>
                            <td class="py-3 px-4">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold">
                                    <iconify-icon icon="lucide:user-check"></iconify-icon>
                                    {{ $del->targetGroup?->name ?? '—' }}
                                    @if($del->targetGroup?->code)
                                        <span class="text-[10px] opacity-75">({{ $del->targetGroup->code }})</span>
                                    @endif
                                </span>
                            </td>
                            <td class="py-3 px-4 font-mono">
                                <div class="text-neutral-800 font-semibold">Từ: {{ $del->starts_at?->format('H:i d/m/Y') }}</div>
                                <div class="text-neutral-600 mt-0.5">Đến: {{ $del->ends_at?->format('H:i d/m/Y') }}</div>
                            </td>
                            <td class="py-3 px-4 text-center">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold border {{ $statusBadge[1] }}">
                                    {{ $statusBadge[0] }}
                                </span>
                            </td>
                            <td class="py-3 px-4 text-neutral-600">
                                <div>{{ $del->note ?: '—' }}</div>
                                @if($del->creator)
                                    <div class="text-[11px] text-neutral-400 mt-0.5">Tạo bởi: {{ $del->creator->name }}</div>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-center">
                                <div class="flex items-center justify-center gap-1.5">
                                    <form action="{{ route('market-groups.delegations.toggle', $del) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit"
                                            class="w-8 h-8 rounded-full {{ $del->is_active ? 'bg-amber-50 hover:bg-amber-100 text-amber-600' : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-600' }} flex items-center justify-center transition-colors"
                                            title="{{ $del->is_active ? 'Tạm tắt lịch này' : 'Bật lại lịch này' }}">
                                            <iconify-icon icon="{{ $del->is_active ? 'lucide:pause' : 'lucide:play' }}" class="text-sm"></iconify-icon>
                                        </button>
                                    </form>
                                    <button type="button" onclick="openEditDelegationModal(this)"
                                        data-id="{{ $del->id }}"
                                        data-acting="{{ $del->acting_market_group_id }}"
                                        data-target="{{ $del->target_market_group_id }}"
                                        data-starts="{{ $del->starts_at?->format('Y-m-d\TH:i') }}"
                                        data-ends="{{ $del->ends_at?->format('Y-m-d\TH:i') }}"
                                        data-note="{{ $del->note }}"
                                        data-active="{{ $del->is_active ? '1' : '0' }}"
                                        class="w-8 h-8 rounded-full bg-neutral-100 hover:bg-neutral-200 text-neutral-600 flex items-center justify-center transition-colors"
                                        title="Chỉnh sửa lịch">
                                        <iconify-icon icon="lucide:edit-2" class="text-sm"></iconify-icon>
                                    </button>
                                    <form action="{{ route('market-groups.delegations.destroy', $del) }}" method="POST" onsubmit="return confirm('Bạn có chắc muốn xóa lịch hỗ trợ này?')" class="inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                            class="w-8 h-8 rounded-full bg-danger-50 hover:bg-danger-100 text-danger-600 flex items-center justify-center transition-colors"
                                            title="Xóa lịch">
                                            <iconify-icon icon="lucide:trash-2" class="text-sm"></iconify-icon>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-8 text-neutral-400">
                                Chưa có lịch ủy quyền lên đơn hộ nào. Nhấn <strong>"Cài lịch lên đơn hộ"</strong> khi cần nhân viên nhóm này lên đơn cho khách nhóm khác.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- MODAL TẠO LỊCH ỦY QUYỀN LÊN ĐƠN HỘ --}}
<div id="modal-create-delegation" class="fixed inset-0 bg-neutral-900/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl overflow-hidden">
        <div class="px-6 py-4 border-b border-neutral-200 flex items-center justify-between">
            <h5 class="font-bold text-base text-neutral-800 m-0">Cài lịch lên đơn hộ theo thời gian</h5>
            <button type="button" onclick="closeModal('modal-create-delegation')" class="text-neutral-400 hover:text-neutral-600 text-xl leading-none">&times;</button>
        </div>
        <form action="{{ route('market-groups.delegations.store') }}" method="POST">
            @csrf
            <div class="p-6 space-y-4 text-xs">
                <div>
                    <label class="form-label font-semibold text-neutral-700">Nhóm phụ trách (Nhân viên đi lên đơn hộ) <span class="text-danger-500">*</span></label>
                    <select name="acting_market_group_id" id="create-delegation-acting" required class="form-select rounded-lg text-xs w-full">
                        <option value="">-- Chọn nhóm phụ trách --</option>
                        @foreach($allMarketGroups as $mg)
                            <option value="{{ $mg->id }}">{{ $mg->name }}{{ $mg->code ? ' (' . $mg->code . ')' : '' }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="form-label font-semibold text-neutral-700">Nhóm khách hàng (Được phép lên đơn) <span class="text-danger-500">*</span></label>
                    <select name="target_market_group_ids[]" id="create-delegation-targets" multiple required class="w-full text-xs">
                        @foreach($allMarketGroups as $mg)
                            <option value="{{ $mg->id }}">{{ $mg->name }}{{ $mg->code ? ' (' . $mg->code . ')' : '' }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="space-y-2">
                    <div class="flex items-center justify-between flex-wrap gap-1.5">
                        <span class="font-semibold text-neutral-700">Chọn nhanh thời gian:</span>
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <button type="button" onclick="applyDelegationPreset('create', 'today')" class="px-2 py-0.5 rounded border border-sky-200 bg-sky-50 hover:bg-sky-100 text-sky-700 font-semibold">Hôm nay</button>
                            <button type="button" onclick="applyDelegationPreset('create', 'tomorrow')" class="px-2 py-0.5 rounded border border-sky-200 bg-sky-50 hover:bg-sky-100 text-sky-700 font-semibold">Ngày mai</button>
                            <button type="button" onclick="applyDelegationPreset('create', '3days')" class="px-2 py-0.5 rounded border border-sky-200 bg-sky-50 hover:bg-sky-100 text-sky-700 font-semibold">3 ngày tới</button>
                            <button type="button" onclick="applyDelegationPreset('create', 'week')" class="px-2 py-0.5 rounded border border-sky-200 bg-sky-50 hover:bg-sky-100 text-sky-700 font-semibold">Tuần này</button>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="form-label font-semibold text-neutral-700">Từ ngày giờ <span class="text-danger-500">*</span></label>
                            <input type="datetime-local" name="starts_at" id="create-delegation-starts" required class="form-control rounded-lg text-xs w-full">
                        </div>
                        <div>
                            <label class="form-label font-semibold text-neutral-700">Đến ngày giờ <span class="text-danger-500">*</span></label>
                            <input type="datetime-local" name="ends_at" id="create-delegation-ends" required class="form-control rounded-lg text-xs w-full">
                        </div>
                    </div>
                </div>

                <div>
                    <label class="form-label font-semibold text-neutral-700">Ghi chú / Lý do</label>
                    <input type="text" name="note" placeholder="Ví dụ: Nhân viên nhóm B nghỉ phép, nhóm A hỗ trợ lên đơn..." class="form-control rounded-lg text-xs w-full">
                </div>

                <label class="inline-flex items-center gap-2 cursor-pointer select-none font-semibold text-neutral-700">
                    <input type="checkbox" name="is_active" value="1" checked class="rounded text-primary-600 focus:ring-primary-500">
                    <span>Kích hoạt ngay trong khung giờ đã chọn</span>
                </label>
            </div>
            <div class="px-6 py-4 bg-neutral-50 border-t border-neutral-200 flex justify-end gap-3">
                <button type="button" onclick="closeModal('modal-create-delegation')" class="btn btn-sm btn-neutral rounded-lg px-4 py-2 text-xs font-semibold">Hủy</button>
                <button type="submit" class="btn btn-sm bg-sky-600 hover:bg-sky-700 text-white rounded-lg px-5 py-2 text-xs font-semibold">Lưu lịch hỗ trợ</button>
            </div>
        </form>
    </div>
</div>

{{-- MODAL SỬA LỊCH ỦY QUYỀN LÊN ĐƠN HỘ --}}
<div id="modal-edit-delegation" class="fixed inset-0 bg-neutral-900/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl overflow-hidden">
        <div class="px-6 py-4 border-b border-neutral-200 flex items-center justify-between">
            <h5 class="font-bold text-base text-neutral-800 m-0">Cập nhật lịch lên đơn hộ</h5>
            <button type="button" onclick="closeModal('modal-edit-delegation')" class="text-neutral-400 hover:text-neutral-600 text-xl leading-none">&times;</button>
        </div>
        <form id="form-edit-delegation" method="POST">
            @csrf
            @method('PUT')
            <div class="p-6 space-y-4 text-xs">
                <div>
                    <label class="form-label font-semibold text-neutral-700">Nhóm phụ trách (Nhân viên đi lên đơn hộ) <span class="text-danger-500">*</span></label>
                    <select name="acting_market_group_id" id="edit-delegation-acting" required class="form-select rounded-lg text-xs w-full">
                        @foreach($allMarketGroups as $mg)
                            <option value="{{ $mg->id }}">{{ $mg->name }}{{ $mg->code ? ' (' . $mg->code . ')' : '' }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="form-label font-semibold text-neutral-700">Nhóm khách hàng (Được phép lên đơn) <span class="text-danger-500">*</span></label>
                    <select name="target_market_group_id" id="edit-delegation-target" required class="form-select rounded-lg text-xs w-full">
                        @foreach($allMarketGroups as $mg)
                            <option value="{{ $mg->id }}">{{ $mg->name }}{{ $mg->code ? ' (' . $mg->code . ')' : '' }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="form-label font-semibold text-neutral-700">Từ ngày giờ <span class="text-danger-500">*</span></label>
                        <input type="datetime-local" name="starts_at" id="edit-delegation-starts" required class="form-control rounded-lg text-xs w-full">
                    </div>
                    <div>
                        <label class="form-label font-semibold text-neutral-700">Đến ngày giờ <span class="text-danger-500">*</span></label>
                        <input type="datetime-local" name="ends_at" id="edit-delegation-ends" required class="form-control rounded-lg text-xs w-full">
                    </div>
                </div>

                <div>
                    <label class="form-label font-semibold text-neutral-700">Ghi chú / Lý do</label>
                    <input type="text" name="note" id="edit-delegation-note" class="form-control rounded-lg text-xs w-full">
                </div>

                <label class="inline-flex items-center gap-2 cursor-pointer select-none font-semibold text-neutral-700">
                    <input type="checkbox" name="is_active" id="edit-delegation-active" value="1" class="rounded text-primary-600 focus:ring-primary-500">
                    <span>Đang kích hoạt</span>
                </label>
            </div>
            <div class="px-6 py-4 bg-neutral-50 border-t border-neutral-200 flex justify-end gap-3">
                <button type="button" onclick="closeModal('modal-edit-delegation')" class="btn btn-sm btn-neutral rounded-lg px-4 py-2 text-xs font-semibold">Hủy</button>
                <button type="submit" class="btn btn-sm btn-primary rounded-lg px-5 py-2 text-xs font-semibold">Lưu thay đổi</button>
            </div>
        </form>
    </div>
</div>

<script>
    let createDelegationTargetsTs = null;

    function toDatetimeLocalValue(d) {
        const pad = (n) => String(n).padStart(2, '0');
        return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
    }

    function applyDelegationPreset(prefix, preset) {
        const now = new Date();
        let start = new Date(now);
        let end = new Date(now);

        if (preset === 'today') {
            end.setHours(23, 59, 0, 0);
        } else if (preset === 'tomorrow') {
            start.setDate(start.getDate() + 1);
            start.setHours(0, 0, 0, 0);
            end = new Date(start);
            end.setHours(23, 59, 0, 0);
        } else if (preset === '3days') {
            end.setDate(end.getDate() + 3);
            end.setHours(23, 59, 0, 0);
        } else if (preset === 'week') {
            const day = end.getDay() || 7; // 1..7
            end.setDate(end.getDate() + (7 - day));
            end.setHours(23, 59, 0, 0);
        }

        const startInp = document.getElementById(prefix + '-delegation-starts');
        const endInp = document.getElementById(prefix + '-delegation-ends');
        if (startInp) startInp.value = toDatetimeLocalValue(start);
        if (endInp) endInp.value = toDatetimeLocalValue(end);
    }

    function openCreateDelegationModal() {
        const modal = document.getElementById('modal-create-delegation');
        if (!modal) return;
        modal.classList.remove('hidden');

        if (!document.getElementById('create-delegation-starts').value) {
            applyDelegationPreset('create', 'today');
        }

        if (typeof TomSelect !== 'undefined' && !createDelegationTargetsTs && document.getElementById('create-delegation-targets')) {
            createDelegationTargetsTs = new TomSelect('#create-delegation-targets', {
                plugins: ['remove_button'],
                placeholder: 'Chọn 1 hoặc nhiều nhóm khách hàng...',
            });
        }
    }

    function openEditDelegationModal(btn) {
        const id = btn.getAttribute('data-id');
        document.getElementById('form-edit-delegation').action = '/market-groups/delegations/' + id;
        document.getElementById('edit-delegation-acting').value = btn.getAttribute('data-acting') || '';
        document.getElementById('edit-delegation-target').value = btn.getAttribute('data-target') || '';
        document.getElementById('edit-delegation-starts').value = btn.getAttribute('data-starts') || '';
        document.getElementById('edit-delegation-ends').value = btn.getAttribute('data-ends') || '';
        document.getElementById('edit-delegation-note').value = btn.getAttribute('data-note') || '';
        document.getElementById('edit-delegation-active').checked = btn.getAttribute('data-active') === '1';

        document.getElementById('modal-edit-delegation').classList.remove('hidden');
    }
</script>
