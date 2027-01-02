<x-modal id="vinvoice-settings-modal" maxWidth="3xl" title="Cài đặt kết nối Viettel V-Invoice">
    <form id="vinvoiceSettingsForm" method="POST" action="{{ route('invoices.settings') }}" class="p-6 space-y-5 max-h-[82vh] overflow-y-auto">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-bold text-neutral-700 mb-1">MST Doanh nghiệp <span class="text-danger-500">*</span></label>
                    <input type="text" id="cfg_supplier_tax_code" name="supplier_tax_code" value="{{ $vinvoiceConfig['supplier_tax_code'] ?? '' }}" required
                        class="form-control form-control-sm rounded-lg border-neutral-300 font-mono">
                </div>
                <div>
                    <label class="block text-xs font-bold text-neutral-700 mb-1">Tài khoản đăng nhập <span class="text-danger-500">*</span></label>
                    <input type="text" id="cfg_username" name="username" value="{{ $vinvoiceConfig['username'] ?? '' }}" required
                        class="form-control form-control-sm rounded-lg border-neutral-300">
                </div>
                <div>
                    <label class="block text-xs font-bold text-neutral-700 mb-1">Mật khẩu (để trống nếu giữ nguyên)</label>
                    <input type="password" id="cfg_password" name="password" value="" placeholder="••••••••"
                        class="form-control form-control-sm rounded-lg border-neutral-300">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-neutral-700 mb-1">Auth URL</label>
                    <input type="url" name="auth_base_url" value="{{ $vinvoiceConfig['auth_base_url'] ?? 'https://api-vinvoice.viettel.vn' }}"
                        class="form-control form-control-sm rounded-lg border-neutral-300 text-xs">
                </div>
                <div>
                    <label class="block text-xs font-bold text-neutral-700 mb-1">API Base URL</label>
                    <input type="url" name="api_base_url" value="{{ $vinvoiceConfig['api_base_url'] ?? 'https://api-vinvoice.viettel.vn/services/einvoiceapplication/api' }}"
                        class="form-control form-control-sm rounded-lg border-neutral-300 text-xs">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                {{-- Hồ sơ TPT --}}
                <div class="p-4 rounded-xl border border-blue-200 bg-blue-50/50 space-y-2.5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-extrabold text-blue-800 uppercase">Hồ sơ TPT (Hóa đơn thường)</span>
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        <div>
                            <label class="block text-[11px] font-semibold text-neutral-600 mb-1">Loại HĐ</label>
                            <input type="text" id="cfg_tpt_type" name="tpt_invoice_type" value="{{ $vinvoiceConfig['tpt_invoice_type'] ?? '1' }}" class="form-control form-control-sm rounded-lg border-neutral-300">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-neutral-600 mb-1">Mã mẫu</label>
                            <input type="text" id="cfg_tpt_template" name="tpt_template_code" value="{{ $vinvoiceConfig['tpt_template_code'] ?? '' }}" placeholder="1/001" class="form-control form-control-sm rounded-lg border-neutral-300 font-mono">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-neutral-600 mb-1">Ký hiệu</label>
                            <input type="text" id="cfg_tpt_series" name="tpt_invoice_series" value="{{ $vinvoiceConfig['tpt_invoice_series'] ?? '' }}" placeholder="C22TGV" class="form-control form-control-sm rounded-lg border-neutral-300 font-mono">
                        </div>
                    </div>
                </div>

                {{-- Hồ sơ MPT --}}
                <div class="p-4 rounded-xl border border-purple-200 bg-purple-50/50 space-y-2.5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-extrabold text-purple-800 uppercase">Hồ sơ MPT (Máy tính tiền)</span>
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        <div>
                            <label class="block text-[11px] font-semibold text-neutral-600 mb-1">Loại HĐ</label>
                            <input type="text" id="cfg_mpt_type" name="mpt_invoice_type" value="{{ $vinvoiceConfig['mpt_invoice_type'] ?? '1' }}" class="form-control form-control-sm rounded-lg border-neutral-300">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-neutral-600 mb-1">Mã mẫu</label>
                            <input type="text" id="cfg_mpt_template" name="mpt_template_code" value="{{ $vinvoiceConfig['mpt_template_code'] ?? '' }}" placeholder="1/002" class="form-control form-control-sm rounded-lg border-neutral-300 font-mono">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-neutral-600 mb-1">Ký hiệu</label>
                            <input type="text" id="cfg_mpt_series" name="mpt_invoice_series" value="{{ $vinvoiceConfig['mpt_invoice_series'] ?? '' }}" placeholder="C25MTT" class="form-control form-control-sm rounded-lg border-neutral-300 font-mono">
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-neutral-700 mb-1">Chế độ mặc định</label>
                    <select name="default_mode" class="form-select form-select-sm rounded-lg border-neutral-300">
                        <option value="tpt" {{ ($vinvoiceConfig['default_mode'] ?? 'tpt') === 'tpt' ? 'selected' : '' }}>TPT - Hóa đơn thường</option>
                        <option value="mpt" {{ ($vinvoiceConfig['default_mode'] ?? '') === 'mpt' ? 'selected' : '' }}>MPT - Máy tính tiền</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-neutral-700 mb-1">Thuế suất VAT mặc định (%)</label>
                    <input type="number" step="0.5" min="0" max="20" name="default_vat_percent" value="{{ $vinvoiceConfig['default_vat_percent'] ?? 10 }}"
                        class="form-control form-control-sm rounded-lg border-neutral-300">
                </div>
            </div>

            <div id="vinvoiceTemplatesSyncResult" class="hidden p-3 rounded-xl border text-xs"></div>

            <div class="flex items-center justify-between flex-wrap gap-3 pt-3 border-t border-neutral-200">
                <button type="button" id="btnSyncVinvoiceTemplates" onclick="syncVinvoiceTemplates()"
                    class="btn btn-sm bg-sky-50 hover:bg-sky-100 text-sky-700 border border-sky-200 rounded-lg px-3.5 py-2 flex items-center gap-1.5 font-semibold">
                    <iconify-icon icon="lucide:refresh-cw" class="text-base"></iconify-icon>
                    <span>Đăng nhập &amp; Lấy Mẫu/Ký hiệu (7.29)</span>
                </button>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="closeModal('vinvoice-settings-modal')" class="btn btn-sm bg-neutral-100 hover:bg-neutral-200 text-neutral-700 rounded-lg px-4 py-2 font-semibold">
                        Đóng
                    </button>
                    <button type="submit" class="btn btn-sm bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg px-4 py-2 font-semibold">
                        Lưu cấu hình
                    </button>
                </div>
            </div>
        </form>
</x-modal>

<script>
async function syncVinvoiceTemplates() {
    const btn = document.getElementById('btnSyncVinvoiceTemplates');
    const resultBox = document.getElementById('vinvoiceTemplatesSyncResult');
    const form = document.getElementById('vinvoiceSettingsForm');
    if (!form) return;

    const orig = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<iconify-icon icon="lucide:loader-2" class="animate-spin text-base"></iconify-icon> Đang kết nối V-Invoice...';

    try {
        // Save credentials first if user edited them before syncing templates
        const fd = new FormData(form);
        await fetch('{{ route("invoices.settings") }}', {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
            body: fd,
        });

        const taxCode = document.getElementById('cfg_supplier_tax_code')?.value || '';
        const res = await fetch('{{ route("invoices.templates") }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
            body: JSON.stringify({ supplier_tax_code: taxCode }),
        });
        const data = await res.json();
        resultBox.classList.remove('hidden', 'bg-danger-50', 'border-danger-200', 'text-danger-700', 'bg-success-50', 'border-success-200', 'text-success-800');
        if (!res.ok || !data.ok) {
            resultBox.classList.add('bg-danger-50', 'border-danger-200', 'text-danger-700');
            resultBox.textContent = data.message || 'Không lấy được mẫu hóa đơn.';
            return;
        }

        if (data.config) {
            document.getElementById('cfg_tpt_type').value = data.config.tpt_invoice_type || '1';
            document.getElementById('cfg_tpt_template').value = data.config.tpt_template_code || '';
            document.getElementById('cfg_tpt_series').value = data.config.tpt_invoice_series || '';
            document.getElementById('cfg_mpt_type').value = data.config.mpt_invoice_type || '1';
            document.getElementById('cfg_mpt_template').value = data.config.mpt_template_code || '';
            document.getElementById('cfg_mpt_series').value = data.config.mpt_invoice_series || '';
        }

        const tplList = (data.templates || []).map(t => `${t.templateCode || ''} / ${t.invoiceSeri || ''}`).join(' • ');
        resultBox.classList.add('bg-success-50', 'border-success-200', 'text-success-800');
        resultBox.innerHTML = `<strong>${data.message}</strong>` + (tplList ? `<div class="mt-1 font-mono text-[11px]">${tplList}</div>` : '');
    } catch (e) {
        resultBox.classList.remove('hidden');
        resultBox.classList.add('bg-danger-50', 'border-danger-200', 'text-danger-700');
        resultBox.textContent = 'Lỗi kết nối máy chủ.';
    } finally {
        btn.disabled = false;
        btn.innerHTML = orig;
    }
}
</script>
