@once
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<style>
#edit-customer-modal [data-modal-content] {
    max-height: 95vh !important;
    display: flex !important;
    flex-direction: column !important;
    overflow: hidden !important;
}
.ts-wrapper.form-select.multi .ts-control {
    min-height: 42px !important;
    border-radius: 0.75rem !important;
    padding: 5px 10px !important;
    border-color: #d1d5db !important;
}
.ts-wrapper.form-select.multi .ts-control .item {
    background: #eff6ff !important;
    color: #1d4ed8 !important;
    border: 1px solid #bfdbfe !important;
    border-radius: 0.5rem !important;
    font-size: 12px !important;
    font-weight: 600 !important;
    padding: 2px 6px !important;
}
</style>
@endonce

{{-- Modal Sửa khách hàng (dùng chung cho Danh sách & Chi tiết khách hàng) --}}
@can('edit customer')
<x-modal name="edit-customer-modal" maxWidth="7xl">
    <div class="px-8 py-5 border-b border-neutral-200 flex items-center justify-between shrink-0 bg-white">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-xl shadow-xs">
                <iconify-icon icon="solar:pen-new-square-bold-duotone"></iconify-icon>
            </div>
            <div>
                <h5 class="font-bold text-lg text-neutral-800 m-0">Chỉnh sửa khách hàng</h5>
                <p class="text-xs text-neutral-400 m-0 mt-0.5">Cập nhật thông tin chi tiết, bản đồ toạ độ và hồ sơ thị trường</p>
            </div>
        </div>
        <button type="button" onclick="closeModal('edit-customer-modal')" class="text-neutral-400 hover:text-neutral-700 text-2xl leading-none w-8 h-8 flex items-center justify-center rounded-lg hover:bg-neutral-100 transition-colors">&times;</button>
    </div>
    <form id="edit-customer-form" action="" method="POST" enctype="multipart/form-data" class="flex flex-col overflow-hidden max-h-[calc(94vh-80px)]">
        @csrf @method('PUT')
        <div class="p-8 overflow-y-auto">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-10">
                {{-- Cột 1: Thông tin cơ bản, Địa chỉ & Bản đồ Leaflet --}}
                <div class="lg:col-span-6 space-y-4">
                    <div class="border-b border-neutral-200 pb-2 flex items-center gap-2.5">
                        <iconify-icon icon="solar:user-id-bold-duotone" class="text-primary-600 text-xl"></iconify-icon>
                        <h6 class="font-bold text-sm uppercase tracking-wider text-neutral-800 m-0">Thông tin cơ bản & Vị trí</h6>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Mã khách hàng</label>
                            <input type="text" id="edit_customer_code" name="customer_code" class="form-control rounded-xl text-sm py-2.5 px-3.5">
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Nhóm thị trường <span class="text-[11px] font-normal text-neutral-400">(chọn nhiều)</span></label>
                            <input type="hidden" name="has_market_group_ids" value="1">
                            <select id="edit_market_group_ids" name="market_group_ids[]" multiple
                                class="form-select rounded-xl text-sm py-2 px-3 w-full"
                                placeholder="Chọn một hoặc nhiều nhóm thị trường...">
                                @foreach($marketGroups as $mg)
                                    <option value="{{ $mg->id }}">
                                        {{ $mg->name }} ({{ $mg->code }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Tên khách hàng <span class="text-danger-500">*</span></label>
                            <input type="text" id="edit_name" name="name" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Nhập tên khách hàng" required>
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Số điện thoại</label>
                            <input type="text" id="edit_phone" name="phone" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Nhập số điện thoại">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Tỉnh / Thành phố</label>
                            <input type="text" id="edit_province" name="province" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Ví dụ: Hà Nội, Bắc Ninh...">
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Quận / Huyện / Xã</label>
                            <input type="text" id="edit_ward" name="ward" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Ví dụ: Thạch Thất, Hữu Bằng...">
                        </div>
                    </div>

                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Địa chỉ chi tiết</label>
                        <input type="text" id="edit_address" name="address" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Nhập địa chỉ chi tiết">
                    </div>

                    <div class="bg-indigo-50/60 rounded-2xl p-4 border border-indigo-200/80 space-y-3">
                        <div class="flex items-center gap-2 border-b border-indigo-200/70 pb-2">
                            <iconify-icon icon="hugeicons:invoice-03" class="text-indigo-600 text-lg"></iconify-icon>
                            <span class="font-bold text-xs uppercase tracking-wide text-indigo-900">Thông tin thuế / Xuất hóa đơn VAT</span>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="form-label font-semibold text-xs text-neutral-700 mb-1 block">Mã số thuế</label>
                                <input type="text" id="edit_tax_code" name="tax_code" class="form-control rounded-xl text-sm py-2 px-3 font-mono" placeholder="VD: 2901946276">
                            </div>
                            <div>
                                <label class="form-label font-semibold text-xs text-neutral-700 mb-1 block">Email nhận HĐ</label>
                                <input type="email" id="edit_tax_email" name="tax_email" class="form-control rounded-xl text-sm py-2 px-3" placeholder="email@congty.vn">
                            </div>
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1 block">Tên đơn vị (Công ty)</label>
                            <input type="text" id="edit_tax_company_name" name="tax_company_name" class="form-control rounded-xl text-sm py-2 px-3" placeholder="Tên công ty trên GPKD / Hóa đơn">
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1 block">Địa chỉ thuế</label>
                            <input type="text" id="edit_tax_address" name="tax_address" class="form-control rounded-xl text-sm py-2 px-3" placeholder="Địa chỉ đăng ký kinh doanh / Xuất hóa đơn">
                        </div>
                    </div>

                    {{-- Leaflet Map & GPS Location Picker --}}
                    <div class="bg-neutral-50/80 rounded-2xl p-4 border border-neutral-200 space-y-3 mt-2">
                        <div class="flex items-center justify-between flex-wrap gap-2">
                            <div class="flex items-center gap-2">
                                <iconify-icon icon="solar:map-point-wave-bold" class="text-primary-600 text-lg"></iconify-icon>
                                <span class="font-bold text-xs uppercase tracking-wide text-neutral-800">Định vị bản đồ (Leaflet)</span>
                            </div>
                            <button type="button" onclick="getEditCurrentLocation()" id="btn-edit-gps" class="btn btn-sm bg-white text-primary-700 hover:bg-primary-50 border border-primary-200 rounded-xl px-3 py-1.5 text-xs font-semibold flex items-center gap-1.5 shadow-xs transition-all">
                                <iconify-icon icon="lucide:crosshair" class="text-sm text-primary-600"></iconify-icon> Lấy vị trí hiện tại
                            </button>
                        </div>

                        <input type="hidden" name="latitude" id="edit_latitude">
                        <input type="hidden" name="longitude" id="edit_longitude">

                        <div id="edit-customer-map" style="height: 240px; width: 100%; border-radius: 12px;" class="border border-neutral-300 shadow-inner"></div>

                        <div class="flex items-center justify-between text-xs text-neutral-500 pt-0.5">
                            <span>Toạ độ: <strong id="edit_coords_display" class="text-neutral-800 font-mono">Chưa ghim vị trí</strong></span>
                            <span class="text-neutral-400 italic">Click hoặc kéo ghim đỏ để chọn vị trí chính xác</span>
                        </div>
                    </div>

                    {{-- Khối Chụp ảnh & Đính kèm ảnh có Timestamp --}}
                    <div class="bg-neutral-50/80 rounded-2xl p-4 border border-neutral-200 space-y-3 mt-3">
                        <div class="flex items-center justify-between flex-wrap gap-2">
                            <div class="flex items-center gap-2">
                                <iconify-icon icon="solar:camera-bold-duotone" class="text-primary-600 text-xl"></iconify-icon>
                                <div>
                                    <span class="font-bold text-xs uppercase tracking-wide text-neutral-800 block">Ảnh xưởng, bảng biểu & chụp ảnh (Có Timestamp)</span>
                                    <span class="text-[11px] text-neutral-400">Đóng dấu ngày giờ, toạ độ GPS và tên khách hàng vào ảnh</span>
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                <button type="button" onclick="document.getElementById('edit-camera-input').click()" class="btn btn-sm bg-primary-600 text-white hover:bg-primary-700 rounded-xl px-3 py-1.5 text-xs font-semibold flex items-center gap-1.5 shadow-xs transition-all">
                                    <iconify-icon icon="solar:camera-bold" class="text-sm"></iconify-icon> Chụp ảnh
                                </button>
                                <button type="button" onclick="document.getElementById('edit-file-input').click()" class="btn btn-sm bg-white text-neutral-700 hover:bg-neutral-100 border border-neutral-200 rounded-xl px-3 py-1.5 text-xs font-semibold flex items-center gap-1.5 shadow-xs transition-all">
                                    <iconify-icon icon="solar:gallery-bold" class="text-sm text-neutral-500"></iconify-icon> Chọn từ máy
                                </button>
                            </div>
                        </div>

                        <!-- Hidden file inputs -->
                        <input type="file" id="edit-camera-input" accept="image/*" capture="environment" class="hidden" onchange="handleCustomerPhotoUpload(this, 'edit')">
                        <input type="file" id="edit-file-input" accept="image/*" multiple class="hidden" onchange="handleCustomerPhotoUpload(this, 'edit')">

                        <!-- Dynamic photo inputs & keep photos container -->
                        <div id="edit-photo-inputs-container"></div>

                        <!-- Previews -->
                        <div id="edit-photo-previews" class="flex flex-wrap gap-2.5 min-h-[50px] p-2.5 bg-white rounded-xl border border-dashed border-neutral-300">
                            <div id="edit-photo-empty-hint" class="text-center w-full py-3 text-neutral-400 text-xs flex items-center justify-center gap-1.5">
                                <iconify-icon icon="solar:camera-add-linear" class="text-base"></iconify-icon> Chưa có ảnh nào được chụp hoặc tải lên
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Cột 2: Hồ sơ thị trường, đối tác & CSKH --}}
                <div class="lg:col-span-6 space-y-4">
                    <div class="border-b border-neutral-200 pb-2 flex items-center gap-2.5">
                        <iconify-icon icon="solar:chart-square-bold-duotone" class="text-primary-600 text-xl"></iconify-icon>
                        <h6 class="font-bold text-sm uppercase tracking-wider text-neutral-800 m-0">Hồ sơ thị trường & CSKH</h6>
                    </div>

                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Tình trạng hợp tác</label>
                        <select id="edit_status" name="status" class="form-select rounded-xl text-sm py-2.5 px-3.5 w-full">
                            <option value="Đang đặt hàng">Đang đặt hàng</option>
                            <option value="Không đặt GERVIN">Không đặt GERVIN</option>
                            <option value="Khách hàng mới tiềm năng">Khách hàng mới tiềm năng</option>
                            <option value="Tạm dừng hợp tác">Tạm dừng hợp tác</option>
                            <option value="Khác">Khác</option>
                        </select>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-0">Đối tác KH đang hợp tác</label>
                            <span class="text-[11px] text-neutral-400">Bấm chọn nhanh hoặc gõ trực tiếp:</span>
                        </div>
                        <div class="flex items-center gap-2 flex-wrap mb-2" id="edit-partner-pills">
                            <button type="button" onclick="togglePartnerTag('edit-partner-pills', 'edit_partner_competitors', 'ALD')" data-partner="ALD" class="px-3 py-1 rounded-lg text-xs font-semibold bg-neutral-100 text-neutral-700 border border-neutral-200 hover:border-primary-400 hover:bg-neutral-200 transition-all">+ ALD</button>
                            <button type="button" onclick="togglePartnerTag('edit-partner-pills', 'edit_partner_competitors', 'LIVAS')" data-partner="LIVAS" class="px-3 py-1 rounded-lg text-xs font-semibold bg-neutral-100 text-neutral-700 border border-neutral-200 hover:border-primary-400 hover:bg-neutral-200 transition-all">+ LIVAS</button>
                            <button type="button" onclick="togglePartnerTag('edit-partner-pills', 'edit_partner_competitors', 'GERVIN')" data-partner="GERVIN" class="px-3 py-1 rounded-lg text-xs font-semibold bg-neutral-100 text-neutral-700 border border-neutral-200 hover:border-primary-400 hover:bg-neutral-200 transition-all">+ GERVIN</button>
                            <button type="button" onclick="togglePartnerTag('edit-partner-pills', 'edit_partner_competitors', 'ĐỖ THÀNH ĐẠT')" data-partner="ĐỖ THÀNH ĐẠT" class="px-3 py-1 rounded-lg text-xs font-semibold bg-neutral-100 text-neutral-700 border border-neutral-200 hover:border-primary-400 hover:bg-neutral-200 transition-all">+ ĐỖ THÀNH ĐẠT</button>
                        </div>
                        <input type="text" id="edit_partner_competitors" name="partner_competitors" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Ví dụ: ALD, LIVAS, GERVIN...">
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Quy mô xưởng</label>
                            <input type="text" id="edit_workshop_scale" name="workshop_scale" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Ví dụ: 300m2, 5 thợ, máy dán...">
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Tính cách khách hàng</label>
                            <input type="text" id="edit_personality" name="personality" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Ví dụ: Kỹ tính, cẩn thận đường keo...">
                        </div>
                    </div>

                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Phản ánh khách hàng về Gervin</label>
                        <textarea id="edit_feedback" name="feedback" rows="2" class="form-control rounded-xl text-sm py-2 px-3.5" placeholder="Ghi nhận phản hồi về chất lượng nẹp, keo PUR, tiến độ giao hàng..."></textarea>
                    </div>

                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Đề xuất Khách hàng (nếu có)</label>
                        <textarea id="edit_customer_proposal" name="customer_proposal" rows="2" class="form-control rounded-xl text-sm py-2 px-3.5" placeholder="Mong muốn, yêu cầu hoặc đề xuất từ phía khách hàng..."></textarea>
                    </div>

                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Đề xuất Sale (CSKH / kéo khách / mở mới)</label>
                        <textarea id="edit_sale_proposal" name="sale_proposal" rows="2" class="form-control rounded-xl text-sm py-2 px-3.5" placeholder="Kế hoạch chăm sóc, kéo khách quay lại hoặc mở mới..."></textarea>
                    </div>

                    <div class="grid grid-cols-2 gap-4 pt-1">
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Công nợ ban đầu (₫)</label>
                            <input type="number" id="edit_initial_debt" name="initial_debt" step="any" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Ví dụ: 10000000 (hoặc số âm nếu trả trước)">
                        </div>
                        <div>
                            <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Định mức công nợ (₫)</label>
                            <input type="number" id="edit_debt_limit" name="debt_limit" min="0" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Ví dụ: 50000000">
                        </div>
                    </div>

                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-700 mb-1.5 block">Chính sách khách hàng</label>
                        <input type="text" id="edit_policy" name="policy" class="form-control rounded-xl text-sm py-2.5 px-3.5" placeholder="Chính sách giá, chiết khấu, điều khoản thanh toán...">
                    </div>

                    <div class="p-3 bg-amber-50/80 rounded-xl border border-amber-200 flex items-center justify-between">
                        <div>
                            <label for="edit_is_retail" class="font-bold text-xs text-amber-900 block cursor-pointer">Khách lẻ (Thu tiền theo đơn)</label>
                            <span class="text-[11px] text-amber-700 block">Khách thanh toán từng đơn, xem trước không cộng dồn công nợ cũ</span>
                        </div>
                        <input type="checkbox" id="edit_is_retail" name="is_retail" value="1" class="rounded text-amber-600 focus:ring-amber-500 border-neutral-300 w-5 h-5 cursor-pointer">
                    </div>

                    <div class="p-3 bg-purple-50/80 rounded-xl border border-purple-200 flex items-center justify-between">
                        <div>
                            <label for="edit_is_special" class="font-bold text-xs text-purple-900 block cursor-pointer">Khách đặc biệt</label>
                            <span class="text-[11px] text-purple-700 block">Khi tính Doanh số LIC ở Báo cáo Doanh thu sẽ tách thêm 1 số trừ nhóm khách này</span>
                        </div>
                        <input type="checkbox" id="edit_is_special" name="is_special" value="1" class="rounded text-purple-600 focus:ring-purple-500 border-neutral-300 w-5 h-5 cursor-pointer">
                    </div>

                    <div class="border border-amber-200 bg-amber-50/60 rounded-xl p-3.5 mt-2">
                        <label class="form-label font-bold text-xs text-amber-900 mb-1.5 flex items-center gap-1.5">
                            <iconify-icon icon="solar:notes-bold" class="text-amber-600 text-base"></iconify-icon>
                            Ghi chú lần đi thị trường / cập nhật này (tùy chọn)
                        </label>
                        <textarea id="edit_note" name="edit_note" rows="2" class="form-control rounded-xl text-sm py-2 px-3 border-amber-200 focus:border-amber-400" placeholder="Ví dụ: Đã ghé xưởng làm việc trực tiếp với anh Nam, giới thiệu bảng giá nẹp mới và cập nhật quy mô xưởng..."></textarea>
                    </div>
                </div>
            </div>
        </div>
        <div class="px-8 py-4 border-t border-neutral-200 flex justify-end gap-3.5 shrink-0 bg-white">
            <button type="button" onclick="closeModal('edit-customer-modal')" class="btn btn-neutral px-6 py-2.5 text-xs rounded-xl font-semibold">Hủy</button>
            <button type="submit" class="btn btn-primary px-7 py-2.5 text-xs rounded-xl font-semibold flex items-center gap-2 shadow-sm">
                <iconify-icon icon="lucide:check" class="text-base"></iconify-icon> Cập nhật khách hàng
            </button>
        </div>
    </form>
</x-modal>
@endcan

@once
<script>
let editMap = null;
let editMarker = null;

function setEditCoords(lat, lng) {
    const latFixed = Number(lat).toFixed(7);
    const lngFixed = Number(lng).toFixed(7);
    document.getElementById('edit_latitude').value = latFixed;
    document.getElementById('edit_longitude').value = lngFixed;
    const textEl = document.getElementById('edit_coords_display');
    if (textEl) {
        textEl.textContent = `${latFixed}, ${lngFixed}`;
    }
}

function initEditMap(defaultLat, defaultLng) {
    if (typeof L === 'undefined') return;
    const lat = Number(defaultLat) || 20.9800;
    const lng = Number(defaultLng) || 105.7800;
    const hasExistingCoords = !!(defaultLat && defaultLng);

    setTimeout(() => {
        const mapEl = document.getElementById('edit-customer-map');
        if (!mapEl) return;

        if (!editMap) {
            editMap = L.map('edit-customer-map').setView([lat, lng], 14);
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '© OpenStreetMap'
            }).addTo(editMap);

            editMarker = L.marker([lat, lng], { draggable: true }).addTo(editMap);

            editMap.on('click', function(e) {
                editMarker.setLatLng(e.latlng);
                setEditCoords(e.latlng.lat, e.latlng.lng);
            });

            editMarker.on('dragend', function() {
                const pos = editMarker.getLatLng();
                setEditCoords(pos.lat, pos.lng);
            });
        } else {
            editMap.setView([lat, lng], 14);
            editMarker.setLatLng([lat, lng]);
            editMap.invalidateSize();
        }

        if (hasExistingCoords) {
            setEditCoords(lat, lng);
        } else {
            document.getElementById('edit_latitude').value = '';
            document.getElementById('edit_longitude').value = '';
            const textEl = document.getElementById('edit_coords_display');
            if (textEl) textEl.textContent = 'Chưa ghim vị trí';
        }
    }, 200);
}

function getEditCurrentLocation() {
    if (!navigator.geolocation) {
        alert('Trình duyệt không hỗ trợ Geolocation.');
        return;
    }
    const btn = document.getElementById('btn-edit-gps');
    if (btn) btn.innerHTML = '<iconify-icon icon="lucide:loader-2" class="animate-spin"></iconify-icon> Đang tìm...';
    navigator.geolocation.getCurrentPosition(function(pos) {
        if (btn) btn.innerHTML = '<iconify-icon icon="lucide:crosshair"></iconify-icon> Lấy vị trí hiện tại';
        const lat = pos.coords.latitude;
        const lng = pos.coords.longitude;
        if (editMap) {
            editMap.setView([lat, lng], 16);
            editMarker.setLatLng([lat, lng]);
        }
        setEditCoords(lat, lng);
    }, function(err) {
        if (btn) btn.innerHTML = '<iconify-icon icon="lucide:crosshair"></iconify-icon> Lấy vị trí hiện tại';
        alert('Không thể xác định vị trí: ' + err.message);
    }, { enableHighAccuracy: true, timeout: 8000 });
}

function togglePartnerTag(containerId, inputId, partnerName) {
    const input = document.getElementById(inputId);
    if (!input) return;
    let list = input.value.split(',').map(s => s.trim()).filter(Boolean);
    const idx = list.indexOf(partnerName);
    if (idx > -1) {
        list.splice(idx, 1);
    } else {
        list.push(partnerName);
    }
    input.value = list.join(', ');
    updatePartnerTagButtons(containerId, inputId);
}

function updatePartnerTagButtons(containerId, inputId) {
    const input = document.getElementById(inputId);
    const container = document.getElementById(containerId);
    if (!input || !container) return;
    const list = input.value.split(',').map(s => s.trim().toUpperCase()).filter(Boolean);
    container.querySelectorAll('[data-partner]').forEach(btn => {
        const p = btn.getAttribute('data-partner').toUpperCase();
        if (list.includes(p)) {
            btn.classList.add('bg-primary-600', 'text-white', 'border-primary-600');
            btn.classList.remove('bg-neutral-100', 'text-neutral-700', 'border-neutral-200');
        } else {
            btn.classList.remove('bg-primary-600', 'text-white', 'border-primary-600');
            btn.classList.add('bg-neutral-100', 'text-neutral-700', 'border-neutral-200');
        }
    });
}

function openEditCustomerModalFromBtn(btn) {
    const id = btn.getAttribute('data-id');
    const code = btn.getAttribute('data-code') || '';
    const name = btn.getAttribute('data-name') || '';
    const phone = btn.getAttribute('data-phone') || '';
    const province = btn.getAttribute('data-province') || '';
    const ward = btn.getAttribute('data-ward') || '';
    const taxCode = btn.getAttribute('data-tax-code') || '';
    const taxCompany = btn.getAttribute('data-tax-company') || '';
    const taxAddress = btn.getAttribute('data-tax-address') || '';
    const taxEmail = btn.getAttribute('data-tax-email') || '';
    const address = btn.getAttribute('data-address') || '';
    const lat = btn.getAttribute('data-latitude') || '';
    const lng = btn.getAttribute('data-longitude') || '';
    const status = btn.getAttribute('data-status') || 'Đang đặt hàng';
    const partner = btn.getAttribute('data-partner-competitors') || '';
    const scale = btn.getAttribute('data-workshop-scale') || '';
    const personality = btn.getAttribute('data-personality') || '';
    const feedback = btn.getAttribute('data-feedback') || '';
    const custProposal = btn.getAttribute('data-customer-proposal') || '';
    const saleProposal = btn.getAttribute('data-sale-proposal') || '';
    const debt = btn.getAttribute('data-debt') || 0;
    const debtLimit = btn.getAttribute('data-debt-limit') || 0;
    const policy = btn.getAttribute('data-policy') || '';
    const marketGroupId = btn.getAttribute('data-market-group-id') || '';
    let marketGroupIds = [];
    try {
        const rawIds = btn.getAttribute('data-market-group-ids');
        if (rawIds) {
            const parsed = JSON.parse(rawIds);
            if (Array.isArray(parsed)) {
                marketGroupIds = parsed.map(v => String(v)).filter(Boolean);
            }
        }
    } catch (e) {}
    if (marketGroupIds.length === 0 && marketGroupId) {
        marketGroupIds = [String(marketGroupId)];
    }

    document.getElementById('edit-customer-form').action = '/customers/' + id;
    document.getElementById('edit_customer_code').value = code;
    document.getElementById('edit_name').value = name;
    document.getElementById('edit_phone').value = phone;
    document.getElementById('edit_province').value = province;
    document.getElementById('edit_ward').value = ward;
    document.getElementById('edit_tax_code').value = taxCode;
    document.getElementById('edit_tax_company_name').value = taxCompany;
    document.getElementById('edit_tax_address').value = taxAddress;
    document.getElementById('edit_tax_email').value = taxEmail;
    document.getElementById('edit_address').value = address;
    document.getElementById('edit_latitude').value = lat;
    document.getElementById('edit_longitude').value = lng;
    document.getElementById('edit_status').value = status;
    document.getElementById('edit_partner_competitors').value = partner;
    document.getElementById('edit_workshop_scale').value = scale;
    document.getElementById('edit_personality').value = personality;
    document.getElementById('edit_feedback').value = feedback;
    document.getElementById('edit_customer_proposal').value = custProposal;
    document.getElementById('edit_sale_proposal').value = saleProposal;
    document.getElementById('edit_initial_debt').value = debt;
    document.getElementById('edit_debt_limit').value = debtLimit;
    document.getElementById('edit_policy').value = policy;

    const editNoteEl = document.getElementById('edit_note');
    if (editNoteEl) editNoteEl.value = '';

    const isRetail = btn.getAttribute('data-is-retail');
    const editRetailCheckbox = document.getElementById('edit_is_retail');
    if (editRetailCheckbox) {
        editRetailCheckbox.checked = (isRetail === '1' || isRetail === 1 || isRetail === 'true');
    }
    const isSpecial = btn.getAttribute('data-is-special');
    const editSpecialCheckbox = document.getElementById('edit_is_special');
    if (editSpecialCheckbox) {
        editSpecialCheckbox.checked = (isSpecial === '1' || isSpecial === 1 || isSpecial === 'true');
    }

    const mgSelect = document.getElementById('edit_market_group_ids');
    if (mgSelect) {
        if (typeof TomSelect !== 'undefined' && !mgSelect.tomselect) {
            new TomSelect(mgSelect, {
                plugins: ['remove_button'],
                maxOptions: null,
                placeholder: 'Chọn một hoặc nhiều nhóm...',
                dropdownParent: 'body',
            });
        }
        if (mgSelect.tomselect) {
            mgSelect.tomselect.setValue(marketGroupIds, true);
        } else {
            Array.from(mgSelect.options).forEach(opt => {
                opt.selected = marketGroupIds.includes(String(opt.value));
            });
        }
    }

    // Reset and populate existing photos in edit modal
    const ePreviews = document.getElementById('edit-photo-previews');
    if (ePreviews) {
        ePreviews.querySelectorAll('.relative').forEach(el => el.remove());
        const hint = document.getElementById('edit-photo-empty-hint');
        if (hint) hint.classList.remove('hidden');
    }
    const eInputs = document.getElementById('edit-photo-inputs-container');
    if (eInputs) eInputs.innerHTML = '';

    let photos = [];
    try {
        photos = JSON.parse(btn.getAttribute('data-photos') || '[]');
    } catch(e) {}
    if (Array.isArray(photos) && photos.length > 0) {
        photos.forEach(p => {
            addCustomerPhotoPreview(p, 'edit', true);
        });
    }

    updatePartnerTagButtons('edit-partner-pills', 'edit_partner_competitors');

    openModal('edit-customer-modal');
    initEditMap(lat, lng);
}

// ===== XỬ LÝ CHỤP ẢNH & ĐÓNG DẤU TIMESTAMP BẰNG HTML5 CANVAS =====
function handleCustomerPhotoUpload(input, mode) {
    if (!input.files || input.files.length === 0) return;

    const modalId = mode === 'create' ? 'create-customer-modal' : 'edit-customer-modal';
    const nameEl  = document.querySelector(`#${modalId} input[name="name"]`);
    const codeEl  = document.querySelector(`#${modalId} input[name="customer_code"]`);
    const latEl   = document.getElementById(mode + '_latitude');
    const lngEl   = document.getElementById(mode + '_longitude');
    const addrEl  = document.getElementById(mode + '_address');
    const wardEl  = document.getElementById(mode + '_ward');
    const provEl  = document.getElementById(mode + '_province');

    const custName = (nameEl ? nameEl.value.trim() : '') || 'Khách hàng';
    const custCode = codeEl ? codeEl.value.trim() : '';
    const coordsStr = (latEl && latEl.value && lngEl && lngEl.value)
        ? `${Number(latEl.value).toFixed(5)}, ${Number(lngEl.value).toFixed(5)}`
        : '';
    const fullAddrParts = [addrEl ? addrEl.value.trim() : '', wardEl ? wardEl.value.trim() : '', provEl ? provEl.value.trim() : ''].filter(Boolean);
    const addrStr = fullAddrParts.join(', ');

    const files = Array.from(input.files);
    files.forEach(file => {
        const reader = new FileReader();
        reader.onload = function(e) {
            const img = new Image();
            img.onload = function() {
                const stampedBase64 = applyTimestampWatermark(img, {
                    name: custName,
                    code: custCode,
                    coords: coordsStr,
                    address: addrStr,
                });
                addCustomerPhotoPreview(stampedBase64, mode, false);
            };
            img.src = e.target.result;
        };
        reader.readAsDataURL(file);
    });

    input.value = '';
}

function applyTimestampWatermark(img, info) {
    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d');

    let w = img.width;
    let h = img.height;
    const maxDim = 1400;
    if (w > maxDim || h > maxDim) {
        if (w > h) {
            h = Math.round((h * maxDim) / w);
            w = maxDim;
        } else {
            w = Math.round((w * maxDim) / h);
            h = maxDim;
        }
    }
    canvas.width = w;
    canvas.height = h;

    ctx.drawImage(img, 0, 0, w, h);

    const now = new Date();
    const pad = n => String(n).padStart(2, '0');
    const timeStr = `${pad(now.getDate())}/${pad(now.getMonth()+1)}/${now.getFullYear()} ${pad(now.getHours())}:${pad(now.getMinutes())}:${pad(now.getSeconds())}`;

    const bannerHeight = Math.max(76, Math.round(h * 0.12));
    const bannerY = h - bannerHeight;

    const grad = ctx.createLinearGradient(0, bannerY, 0, h);
    grad.addColorStop(0, 'rgba(15, 23, 42, 0.82)');
    grad.addColorStop(1, 'rgba(2, 6, 23, 0.94)');
    ctx.fillStyle = grad;
    ctx.fillRect(0, bannerY, w, bannerHeight);

    ctx.fillStyle = '#f59e0b';
    ctx.fillRect(0, bannerY, w, Math.max(3, Math.round(bannerHeight * 0.04)));

    const fontSizeMain = Math.max(14, Math.round(bannerHeight * 0.28));
    const fontSizeSub  = Math.max(11, Math.round(bannerHeight * 0.22));
    const paddingX     = Math.max(16, Math.round(w * 0.025));
    const lineSpacing  = Math.round(bannerHeight * 0.29);

    ctx.textBaseline = 'top';

    ctx.font = `bold ${fontSizeMain}px sans-serif`;
    ctx.fillStyle = '#ffffff';
    ctx.fillText(`🕒 ${timeStr}`, paddingX, bannerY + Math.round(bannerHeight * 0.14));

    const brandText = 'GERVIN WOOD';
    const brandWidth = ctx.measureText(brandText).width;
    ctx.fillStyle = '#fbbf24';
    ctx.fillText(brandText, w - brandWidth - paddingX, bannerY + Math.round(bannerHeight * 0.14));

    ctx.font = `bold ${fontSizeSub}px sans-serif`;
    ctx.fillStyle = '#38bdf8';
    const custIdentity = `👤 ${info.code ? '[' + info.code + '] ' : ''}${info.name}`;
    ctx.fillText(custIdentity, paddingX, bannerY + Math.round(bannerHeight * 0.14) + lineSpacing);

    let locStr = '';
    if (info.coords) locStr += `📍 ${info.coords}`;
    if (info.address) locStr += (locStr ? '  |  ' : '📍 ') + info.address;
    if (!locStr) locStr = '📍 Đã chụp tại hiện trường';

    ctx.font = `${Math.max(10, fontSizeSub - 2)}px sans-serif`;
    ctx.fillStyle = '#cbd5e1';
    ctx.fillText(locStr, paddingX, bannerY + Math.round(bannerHeight * 0.14) + lineSpacing * 1.88);

    return canvas.toDataURL('image/jpeg', 0.85);
}

function addCustomerPhotoPreview(dataUrl, mode, isExisting) {
    const previewsContainer = document.getElementById(mode + '-photo-previews');
    const emptyHint         = document.getElementById(mode + '-photo-empty-hint');

    if (emptyHint) emptyHint.classList.add('hidden');

    const itemDiv = document.createElement('div');
    itemDiv.className = 'relative group w-20 h-20 rounded-xl overflow-hidden border border-neutral-300 shadow-sm shrink-0 bg-neutral-100';

    const fullSrc = isExisting ? (dataUrl.startsWith('http') || dataUrl.startsWith('/') ? dataUrl : '/' + dataUrl) : dataUrl;

    itemDiv.innerHTML = `
        <img src="${fullSrc}" class="w-full h-full object-cover cursor-pointer hover:scale-105 transition-transform" onclick="openImageLightbox('${fullSrc}', 'Ảnh chụp khách hàng')">
        <button type="button" onclick="removeCustomerPhoto(this, '${mode}')" class="absolute top-1 right-1 w-5 h-5 bg-rose-600 hover:bg-rose-700 text-white rounded-full flex items-center justify-center text-xs leading-none shadow-md transition-transform hover:scale-110" title="Xóa ảnh">&times;</button>
        <div class="absolute bottom-0 inset-x-0 bg-neutral-900/60 text-[9px] text-white text-center py-0.5 truncate px-1">
            ${isExisting ? 'Đã lưu' : 'Mới'}
        </div>
    `;

    const hiddenInput = document.createElement('input');
    hiddenInput.type = 'hidden';
    if (isExisting) {
        hiddenInput.name = 'keep_photos[]';
        hiddenInput.value = dataUrl;
    } else {
        hiddenInput.name = 'photo_data[]';
        hiddenInput.value = dataUrl;
    }

    itemDiv.appendChild(hiddenInput);
    previewsContainer.appendChild(itemDiv);
}

function removeCustomerPhoto(btn, mode) {
    const item = btn.closest('.relative');
    if (item) item.remove();

    const previewsContainer = document.getElementById(mode + '-photo-previews');
    const emptyHint         = document.getElementById(mode + '-photo-empty-hint');
    if (previewsContainer && previewsContainer.querySelectorAll('.relative').length === 0) {
        if (emptyHint) emptyHint.classList.remove('hidden');
    }
}
</script>
@endonce
