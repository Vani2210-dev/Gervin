@extends('layout.layout')
@php
    $title    = 'Chi tiết khách hàng';
    $subTitle = ($customer->customer_code ? '[' . $customer->customer_code . '] ' : '') . $customer->name;

    $fullAddress = implode(', ', array_filter([$customer->address, $customer->ward, $customer->province]));

    $statusColor = match($customer->status) {
        'Đang đặt hàng' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        'Không đặt GERVIN' => 'bg-rose-50 text-rose-700 border-rose-200',
        'Khách hàng mới tiềm năng' => 'bg-blue-50 text-blue-700 border-blue-200',
        'Tạm dừng hợp tác' => 'bg-amber-50 text-amber-700 border-amber-200',
        default => 'bg-neutral-100 text-neutral-600 border-neutral-200'
    };

    $orderStatusColors = [
        'draft'         => 'bg-neutral-100 text-neutral-700 border-neutral-200',
        'pending'       => 'bg-amber-50 text-amber-800 border-amber-200',
        'transferred'   => 'bg-blue-50 text-blue-700 border-blue-200',
        'in_production' => 'bg-purple-50 text-purple-700 border-purple-200',
        'completed'     => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        'cancelled'     => 'bg-rose-50 text-rose-700 border-rose-200',
    ];
@endphp

@section('content')
<div class="space-y-6">

    {{-- Flash messages --}}
    @if(session('success'))
    <div class="alert alert-success bg-success-50 text-success-700 border border-success-200 rounded-xl p-4 flex items-center justify-between shadow-2xs">
        <div class="flex items-center gap-2">
            <iconify-icon icon="solar:check-circle-bold" class="text-xl text-success-600"></iconify-icon>
            <span class="text-sm font-medium">{{ session('success') }}</span>
        </div>
        <button type="button" onclick="this.parentElement.remove()" class="text-success-500 hover:text-success-800 text-lg leading-none">&times;</button>
    </div>
    @endif
    @if(session('error'))
    <div class="alert alert-danger bg-danger-50 text-danger-700 border border-danger-200 rounded-xl p-4 flex items-center justify-between shadow-2xs">
        <div class="flex items-center gap-2">
            <iconify-icon icon="solar:danger-triangle-bold" class="text-xl text-danger-600"></iconify-icon>
            <span class="text-sm font-medium">{{ session('error') }}</span>
        </div>
        <button type="button" onclick="this.parentElement.remove()" class="text-danger-500 hover:text-danger-800 text-lg leading-none">&times;</button>
    </div>
    @endif

    {{-- Top Action / Header Card --}}
    <div class="bg-white rounded-2xl p-6 border border-neutral-200/80 shadow-xs">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-start gap-4">
                <a href="{{ route('customers.index') }}"
                   class="w-10 h-10 rounded-xl bg-neutral-100 hover:bg-neutral-200 text-neutral-600 flex items-center justify-center transition-colors shrink-0 mt-0.5"
                   title="Quay lại danh sách khách hàng">
                    <iconify-icon icon="lucide:arrow-left" class="text-xl"></iconify-icon>
                </a>
                <div>
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <h1 class="text-xl md:text-2xl font-bold text-neutral-800 m-0">{{ $customer->name }}</h1>
                        @if($customer->customer_code)
                            <span class="text-xs font-semibold px-2.5 py-1 rounded-lg bg-neutral-100 text-neutral-700 border border-neutral-200">
                                {{ $customer->customer_code }}
                            </span>
                        @endif
                        <span class="px-2.5 py-1 rounded-lg text-xs font-bold border {{ $statusColor }}">
                            {{ $customer->status ?: 'Đang đặt hàng' }}
                        </span>
                        @if($customer->is_retail)
                            <span class="px-2.5 py-1 rounded-lg text-xs font-bold border bg-amber-50 text-amber-700 border-amber-200">
                                Khách lẻ (Thu theo đơn)
                            </span>
                        @endif
                        @foreach($customer->effective_market_groups as $cg)
                            <span class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-primary-50 text-primary-700 border border-primary-200 flex items-center gap-1">
                                <iconify-icon icon="solar:users-group-two-rounded-bold" class="text-sm"></iconify-icon>
                                {{ $cg->name }}
                            </span>
                        @endforeach
                    </div>
                    <div class="flex items-center gap-4 mt-2 text-xs text-neutral-500 flex-wrap">
                        @if($customer->phone)
                            <a href="tel:{{ $customer->phone }}" class="flex items-center gap-1 text-neutral-700 hover:text-primary-600 font-medium">
                                <iconify-icon icon="solar:phone-bold" class="text-primary-600"></iconify-icon>
                                {{ $customer->phone }}
                            </a>
                        @endif
                        @if($fullAddress)
                            <span class="flex items-center gap-1 max-w-md truncate" title="{{ $fullAddress }}">
                                <iconify-icon icon="solar:map-point-bold" class="text-rose-500 shrink-0"></iconify-icon>
                                {{ $fullAddress }}
                            </span>
                        @endif
                        @if($customer->latitude && $customer->longitude)
                            <a href="https://www.google.com/maps?q={{ $customer->latitude }},{{ $customer->longitude }}" target="_blank"
                               class="inline-flex items-center gap-1 font-semibold text-primary-600 hover:text-primary-800 bg-primary-50 px-2 py-0.5 rounded border border-primary-200">
                                <iconify-icon icon="solar:map-point-wave-bold" class="text-rose-500"></iconify-icon>
                                GPS ({{ number_format($customer->latitude, 4) }}, {{ number_format($customer->longitude, 4) }})
                            </a>
                        @else
                            <span class="text-neutral-400 italic flex items-center gap-1">
                                <iconify-icon icon="solar:map-point-linear"></iconify-icon> Chưa có tọa độ GPS
                            </span>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Action buttons --}}
            <div class="flex items-center gap-2.5 flex-wrap">
                <button type="button" onclick="openModal('add-payment-modal')"
                    class="btn bg-primary-600 hover:bg-primary-700 text-white px-4 py-2 rounded-xl text-xs font-semibold flex items-center gap-1.5 shadow-xs transition-all">
                    <iconify-icon icon="lucide:plus-circle" class="text-base"></iconify-icon>
                    Thêm thanh toán
                </button>
                <a href="{{ route('orders.create') }}?customer_id={{ $customer->id }}"
                    class="btn bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2 rounded-xl text-xs font-semibold flex items-center gap-1.5 shadow-xs transition-all">
                    <iconify-icon icon="solar:bag-3-bold" class="text-base"></iconify-icon>
                    Tạo đơn hàng
                </a>
                @can('edit customer')
                <button type="button" onclick="openEditCustomerModalFromBtn(this)"
                    @include('customers.partials._edit_button_attrs', ['customer' => $customer])
                    class="btn bg-white hover:bg-neutral-50 text-neutral-700 border border-neutral-300 px-3.5 py-2 rounded-xl text-xs font-semibold flex items-center gap-1.5 transition-all">
                    <iconify-icon icon="lucide:edit" class="text-sm text-neutral-600"></iconify-icon>
                    Sửa thông tin
                </button>
                <button type="button" onclick="openCustomerHistoryModal({{ $customer->id }}, '{{ addslashes($customer->name) }}', '{{ $customer->customer_code ?? '' }}')"
                    class="btn bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-200 px-3.5 py-2 rounded-xl text-xs font-semibold flex items-center gap-1.5 transition-all"
                    title="Lịch sử cập nhật thông tin khách hàng">
                    <iconify-icon icon="solar:history-bold-duotone" class="text-base"></iconify-icon>
                    Lịch sử sửa
                </button>
                @endcan
            </div>
        </div>
    </div>

    @php
        $currTab = ($activeTab ?? 'info') === 'payments' ? 'orders' : ($activeTab ?? 'info');
        $payPercent = ($totalOrdersAmount > 0) ? min(100, round(($totalPaid / $totalOrdersAmount) * 100)) : 0;
    @endphp

    {{-- Stat cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        {{-- Card 1: Tổng đơn --}}
        <div class="bg-white rounded-2xl p-5 border border-neutral-200/80 shadow-xs flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center shrink-0">
                <iconify-icon icon="solar:bag-3-bold" class="text-2xl"></iconify-icon>
            </div>
            <div>
                <span class="text-xs text-neutral-400 font-medium block">Tổng đơn hàng hợp lệ</span>
                <h3 class="text-xl font-bold text-neutral-800 m-0 mt-0.5">{{ number_format($totalOrdersCount) }}</h3>
            </div>
        </div>

        {{-- Card 2: Tổng giá trị --}}
        <div class="bg-white rounded-2xl p-5 border border-neutral-200/80 shadow-xs flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                <iconify-icon icon="solar:dollar-minimalistic-bold" class="text-2xl"></iconify-icon>
            </div>
            <div>
                <span class="text-xs text-neutral-400 font-medium block">Tổng giá trị đơn hàng</span>
                <h3 class="text-xl font-bold text-neutral-800 m-0 mt-0.5">{{ number_format($totalOrdersAmount, 0, ',', '.') }}₫</h3>
            </div>
        </div>

        {{-- Card 3: Đã thanh toán --}}
        <div class="bg-white rounded-2xl p-5 border border-neutral-200/80 shadow-xs flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                <iconify-icon icon="solar:check-circle-bold" class="text-2xl"></iconify-icon>
            </div>
            <div>
                <span class="text-xs text-neutral-400 font-medium block">Đã thanh toán</span>
                <h3 class="text-xl font-bold text-emerald-600 m-0 mt-0.5">{{ number_format($totalPaid, 0, ',', '.') }}₫</h3>
            </div>
        </div>

        {{-- Card 4: Còn nợ --}}
        <div class="bg-white rounded-2xl p-5 border border-neutral-200/80 shadow-xs flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl {{ $totalDebt > 0 ? 'bg-rose-50 text-rose-600' : 'bg-emerald-50 text-emerald-600' }} flex items-center justify-center shrink-0">
                <iconify-icon icon="{{ $totalDebt > 0 ? 'solar:danger-triangle-bold' : 'solar:verified-check-bold' }}" class="text-2xl"></iconify-icon>
            </div>
            <div>
                <span class="text-xs text-neutral-400 font-medium block">Còn nợ hiện tại</span>
                <h3 class="text-xl font-bold {{ $totalDebt > 0 ? 'text-rose-600' : 'text-emerald-600' }} m-0 mt-0.5">
                    {{ number_format($totalDebt, 0, ',', '.') }}₫
                </h3>
            </div>
        </div>
    </div>

    {{-- 3 Tab Navigation Header --}}
    <div class="bg-white rounded-2xl border border-neutral-200/80 shadow-xs p-2">
        <div class="flex items-center gap-2 overflow-x-auto">
            <button type="button" onclick="switchCustomerTab('info')" id="tab-btn-info"
                class="flex items-center gap-2.5 px-5 py-3 rounded-xl font-bold text-xs sm:text-sm transition-all {{ $currTab === 'info' ? 'bg-primary-600 text-white shadow-sm shadow-primary-200' : 'bg-neutral-50 hover:bg-neutral-100 text-neutral-600' }}">
                <iconify-icon icon="solar:user-id-bold-duotone" class="text-lg"></iconify-icon>
                <span>Thông tin chung</span>
            </button>

            <button type="button" onclick="switchCustomerTab('orders')" id="tab-btn-orders"
                class="flex items-center gap-2.5 px-5 py-3 rounded-xl font-bold text-xs sm:text-sm transition-all {{ $currTab === 'orders' ? 'bg-primary-600 text-white shadow-sm shadow-primary-200' : 'bg-neutral-50 hover:bg-neutral-100 text-neutral-600' }}">
                <iconify-icon icon="solar:bill-list-bold-duotone" class="text-lg"></iconify-icon>
                <span>Đơn hàng &amp; Thanh toán</span>
                <span id="tab-badge-orders" class="px-2 py-0.5 rounded-full text-xs font-extrabold {{ $currTab === 'orders' ? 'bg-white/20 text-white' : 'bg-neutral-200 text-neutral-700' }}">
                    {{ $orders->total() }} đơn · {{ $payments->total() }} TT
                </span>
            </button>

            <button type="button" onclick="switchCustomerTab('discount')" id="tab-btn-discount"
                class="flex items-center gap-2.5 px-5 py-3 rounded-xl font-bold text-xs sm:text-sm transition-all {{ $currTab === 'discount' ? 'bg-primary-600 text-white shadow-sm shadow-primary-200' : 'bg-neutral-50 hover:bg-neutral-100 text-neutral-600' }}">
                <iconify-icon icon="solar:sale-bold-duotone" class="text-lg"></iconify-icon>
                <span>Chiết khấu tháng & Công nợ</span>
                @if(!empty($monthlyDiscountCalc['is_applied']))
                    <span id="tab-badge-discount" class="px-2 py-0.5 rounded-full text-xs font-extrabold {{ $currTab === 'discount' ? 'bg-white/20 text-white' : 'bg-emerald-100 text-emerald-800' }}">
                        Đã chốt {{ number_format($monthlyDiscountCalc['discount_amount'], 0, ',', '.') }}₫
                    </span>
                @elseif(!empty($monthlyDiscountCalc['is_eligible']))
                    <span id="tab-badge-discount" class="px-2 py-0.5 rounded-full text-xs font-extrabold {{ $currTab === 'discount' ? 'bg-white/20 text-white' : 'bg-amber-100 text-amber-800' }}">
                        {{ number_format($monthlyDiscountCalc['discount_amount'], 0, ',', '.') }}₫ ({{ $monthlyDiscountCalc['discount_percent'] }}%)
                    </span>
                @elseif((float)($customer->default_discount_percent ?? 0) > 0)
                    <span id="tab-badge-discount" class="px-2 py-0.5 rounded-full text-xs font-extrabold {{ $currTab === 'discount' ? 'bg-white/20 text-white' : 'bg-emerald-100 text-emerald-800' }}">
                        CK {{ (float)$customer->default_discount_percent }}%
                    </span>
                @endif
            </button>

            <button type="button" onclick="switchCustomerTab('daily_debts')" id="tab-btn-daily_debts"
                class="flex items-center gap-2.5 px-5 py-3 rounded-xl font-bold text-xs sm:text-sm transition-all {{ $currTab === 'daily_debts' ? 'bg-primary-600 text-white shadow-sm shadow-primary-200' : 'bg-neutral-50 hover:bg-neutral-100 text-neutral-600' }}">
                <iconify-icon icon="solar:calendar-date-bold-duotone" class="text-lg"></iconify-icon>
                <span>Sổ công nợ theo ngày</span>
                <span id="tab-badge-daily_debts" class="px-2 py-0.5 rounded-full text-xs font-extrabold {{ $currTab === 'daily_debts' ? 'bg-white/20 text-white' : 'bg-neutral-200 text-neutral-700' }}">
                    {{ $dailyDebts->total() }}
                </span>
            </button>
        </div>
    </div>

    {{-- ======================================================== --}}
    {{-- TAB 1: THÔNG TIN CHUNG                                   --}}
    {{-- ======================================================== --}}
    <div id="tab-pane-info" class="space-y-6 {{ $currTab === 'info' ? '' : 'hidden' }}">
        {{-- Card: Chi tiết hồ sơ thị trường & Hoạt động --}}
        <div class="bg-white rounded-2xl p-6 border border-neutral-200/80 shadow-xs space-y-6">
            <div class="flex items-center justify-between border-b border-neutral-100 pb-4">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-lg bg-primary-50 text-primary-600 flex items-center justify-center text-lg">
                        <iconify-icon icon="solar:user-id-bold-duotone"></iconify-icon>
                    </div>
                    <div>
                        <h6 class="font-bold text-sm text-neutral-800 m-0">Hồ sơ khách hàng & Quy mô hoạt động</h6>
                        <span class="text-xs text-neutral-400">Thông tin liên hệ, thị trường, cơ sở vật chất và hợp tác</span>
                    </div>
                </div>
                @can('edit customer')
                <button type="button" onclick="openEditCustomerModalFromBtn(this)"
                    @include('customers.partials._edit_button_attrs', ['customer' => $customer])
                    class="btn bg-primary-50 text-primary-700 hover:bg-primary-100 border border-primary-200 px-3 py-1.5 rounded-xl text-xs font-semibold flex items-center gap-1.5 transition">
                    <iconify-icon icon="lucide:edit-2" class="text-sm"></iconify-icon>
                    Cập nhật thông tin
                </button>
                @endcan
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 text-xs">
                <div class="bg-neutral-50/80 p-3.5 rounded-xl border border-neutral-200/70">
                    <span class="text-neutral-400 block mb-1">Số điện thoại:</span>
                    @if($customer->phone)
                        <a href="tel:{{ $customer->phone }}" class="font-bold text-primary-600 hover:underline flex items-center gap-1">
                            <iconify-icon icon="lucide:phone" class="text-sm"></iconify-icon>
                            {{ $customer->phone }}
                        </a>
                    @else
                        <span class="font-semibold text-neutral-400">—</span>
                    @endif
                </div>

                <div class="bg-neutral-50/80 p-3.5 rounded-xl border border-neutral-200/70 lg:col-span-2">
                    <span class="text-neutral-400 block mb-1">Địa chỉ xưởng / trụ sở:</span>
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-semibold text-neutral-800">{{ $fullAddress ?: ($customer->address ?: '—') }}</span>
                        @if($customer->address || $fullAddress)
                            <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($fullAddress ?: $customer->address) }}" target="_blank"
                               class="text-primary-600 hover:text-primary-800 text-[11px] font-bold inline-flex items-center gap-1 shrink-0 bg-primary-50 px-2 py-0.5 rounded border border-primary-100">
                                <iconify-icon icon="solar:map-point-wave-bold" class="text-rose-500"></iconify-icon>
                                Google Maps
                            </a>
                        @endif
                    </div>
                </div>

                <div class="bg-neutral-50/80 p-3.5 rounded-xl border border-neutral-200/70">
                    <span class="text-neutral-400 block mb-1">Nhóm thị trường:</span>
                    @php $custShowGroups = $customer->effective_market_groups; @endphp
                    @if($custShowGroups->isNotEmpty())
                        <div class="flex flex-wrap gap-1.5 mt-0.5">
                            @foreach($custShowGroups as $cg)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-bold bg-primary-50 text-primary-700 border border-primary-200">
                                    {{ $cg->name }}
                                </span>
                            @endforeach
                        </div>
                    @else
                        <span class="font-bold text-neutral-400 italic">Chưa phân nhóm</span>
                    @endif
                </div>

                <div class="bg-neutral-50/80 p-3.5 rounded-xl border border-neutral-200/70">
                    <span class="text-neutral-400 block mb-1">Nhân viên phụ trách:</span>
                    <span class="font-semibold text-neutral-800">
                        @if($customer->users && $customer->users->count() > 0)
                            {{ $customer->users->pluck('name')->implode(', ') }}
                        @else
                            <span class="text-neutral-400">Chưa gán</span>
                        @endif
                    </span>
                </div>

                <div class="bg-neutral-50/80 p-3.5 rounded-xl border border-neutral-200/70">
                    <span class="text-neutral-400 block mb-1">Quy mô xưởng:</span>
                    <span class="font-medium text-neutral-800">{{ $customer->workshop_scale ?: '—' }}</span>
                </div>

                <div class="bg-neutral-50/80 p-3.5 rounded-xl border border-neutral-200/70">
                    <span class="text-neutral-400 block mb-1">Tính cách khách hàng:</span>
                    <span class="font-medium text-neutral-800">{{ $customer->personality ?: '—' }}</span>
                </div>

                <div class="bg-neutral-50/80 p-3.5 rounded-xl border border-neutral-200/70">
                    <span class="text-neutral-400 block mb-1">Đối tác đối thủ đang hợp tác:</span>
                    <span class="font-bold text-neutral-800">{{ $customer->partner_competitors ?: '—' }}</span>
                </div>

                <div class="bg-neutral-50/80 p-3.5 rounded-xl border border-neutral-200/70">
                    <span class="text-neutral-400 block mb-1">Định mức công nợ:</span>
                    <span class="font-bold text-neutral-800">
                        {{ $customer->debt_limit ? number_format($customer->debt_limit, 0, ',', '.') . '₫' : '—' }}
                    </span>
                </div>

                <div class="bg-neutral-50/80 p-3.5 rounded-xl border border-neutral-200/70">
                    <span class="text-neutral-400 block mb-1">Chính sách công nợ & chiết khấu:</span>
                    <span class="font-medium text-neutral-800" title="{{ $customer->policy }}">{{ $customer->policy ?: '—' }}</span>
                </div>

                <div class="bg-indigo-50/60 p-3.5 rounded-xl border border-indigo-200/80 lg:col-span-4 grid grid-cols-1 md:grid-cols-4 gap-3">
                    <div>
                        <span class="text-indigo-500 font-semibold block mb-1">Mã số thuế:</span>
                        <span class="font-bold font-mono text-neutral-900">{{ $customer->tax_code ?: '—' }}</span>
                    </div>
                    <div>
                        <span class="text-indigo-500 font-semibold block mb-1">Tên đơn vị (Công ty):</span>
                        <span class="font-bold text-neutral-900">{{ $customer->tax_company_name ?: '—' }}</span>
                    </div>
                    <div>
                        <span class="text-indigo-500 font-semibold block mb-1">Địa chỉ thuế:</span>
                        <span class="font-medium text-neutral-800">{{ $customer->tax_address ?: '—' }}</span>
                    </div>
                    <div>
                        <span class="text-indigo-500 font-semibold block mb-1">Email nhận HĐ:</span>
                        <span class="font-medium text-neutral-800">{{ $customer->tax_email ?: '—' }}</span>
                    </div>
                </div>

                <div class="bg-neutral-50/80 p-3.5 rounded-xl border border-neutral-200/70">
                    <span class="text-neutral-400 block mb-1">Tỷ lệ thanh toán đơn hàng:</span>
                    <div class="flex items-center gap-2">
                        <div class="flex-1 bg-neutral-200 rounded-full h-2 overflow-hidden">
                            <div class="bg-emerald-500 h-full rounded-full" style="width: {{ $payPercent }}%"></div>
                        </div>
                        <span class="font-bold text-neutral-800 text-[11px]">{{ $payPercent }}%</span>
                    </div>
                </div>
            </div>

            {{-- Proposals & Feedback --}}
            <div class="border-t border-neutral-100 pt-5">
                <h6 class="font-bold text-xs uppercase tracking-wider text-neutral-700 mb-3 flex items-center gap-2">
                    <iconify-icon icon="solar:chat-round-line-bold" class="text-primary-600 text-base"></iconify-icon>
                    Ý kiến phản hồi & Đề xuất thị trường
                </h6>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                    <div class="bg-purple-50/60 p-4 rounded-xl border border-purple-200/80">
                        <div class="flex items-center gap-1.5 text-primary-700 font-bold mb-2">
                            <iconify-icon icon="solar:chat-round-line-bold" class="text-base"></iconify-icon>
                            Phản ánh về Gervin:
                        </div>
                        <p class="text-neutral-700 m-0 whitespace-pre-line text-xs leading-relaxed">{{ $customer->feedback ?: 'Chưa có ghi nhận phản ánh' }}</p>
                    </div>

                    <div class="bg-emerald-50/60 p-4 rounded-xl border border-emerald-200/80">
                        <div class="flex items-center gap-1.5 text-emerald-700 font-bold mb-2">
                            <iconify-icon icon="solar:lightbulb-bold" class="text-base"></iconify-icon>
                            Đề xuất của khách hàng:
                        </div>
                        <p class="text-neutral-700 m-0 whitespace-pre-line text-xs leading-relaxed">{{ $customer->customer_proposal ?: 'Chưa có đề xuất từ khách hàng' }}</p>
                    </div>

                    <div class="bg-amber-50/60 p-4 rounded-xl border border-amber-200/80">
                        <div class="flex items-center gap-1.5 text-amber-700 font-bold mb-2">
                            <iconify-icon icon="solar:user-speak-rounded-bold" class="text-base"></iconify-icon>
                            Kế hoạch đề xuất của Sale:
                        </div>
                        <p class="text-neutral-700 m-0 whitespace-pre-line text-xs leading-relaxed">{{ $customer->sale_proposal ?: 'Chưa có kế hoạch đề xuất' }}</p>
                    </div>
                </div>
            </div>

            {{-- Photos Gallery --}}
            @if(!empty($customer->photos) && is_array($customer->photos) && count($customer->photos) > 0)
            <div class="border-t border-neutral-100 pt-5">
                <div class="text-xs font-bold text-neutral-800 mb-3 flex items-center justify-between">
                    <span class="flex items-center gap-1.5 text-primary-700 text-sm">
                        <iconify-icon icon="solar:camera-bold" class="text-base"></iconify-icon> Hình ảnh xưởng & biển bảng thực tế:
                    </span>
                    <span class="text-xs font-semibold text-neutral-500 bg-neutral-100 px-2.5 py-1 rounded-full">{{ count($customer->photos) }} hình ảnh</span>
                </div>
                <div class="grid grid-cols-3 sm:grid-cols-4 md:grid-cols-6 lg:grid-cols-8 gap-3">
                    @foreach($customer->photos as $idx => $photo)
                        @php
                            $photoUrl = (str_starts_with($photo, 'http') || str_starts_with($photo, '/')) ? $photo : '/' . $photo;
                        @endphp
                        <div class="relative group aspect-square rounded-xl overflow-hidden border border-neutral-300 shadow-xs bg-neutral-100 cursor-pointer"
                             onclick="openImageLightbox('{{ $photoUrl }}', '{{ addslashes($customer->name) }} - Ảnh {{ $idx + 1 }}')">
                            <img src="{{ $photoUrl }}" class="w-full h-full object-cover group-hover:scale-105 transition-transform" loading="lazy">
                            <div class="absolute inset-0 bg-black/10 group-hover:bg-transparent transition-colors"></div>
                        </div>
                    @endforeach
                </div>
            </div>
            @endif
        </div>
    </div>

    {{-- ==================================================================== --}}
    {{-- TAB 2 (GỘP): ĐƠN HÀNG & THANH TOÁN (BIẾN CHUYỂN CÔNG NỢ THEO THÁNG) --}}
    {{-- ==================================================================== --}}
    <div id="tab-pane-orders" class="space-y-5 {{ $currTab === 'orders' ? '' : 'hidden' }}">
        @php
            $selMonth = $ledgerStatement['selected_month'];
            $curMonthYm = now()->format('Y-m');
            $prevMonthYm = now()->subMonth()->format('Y-m');
            $ledgerRows = $ledgerStatement['rows'];
            $openingDebtVal = $ledgerStatement['opening_debt'];
            $openingDebtDate = $ledgerStatement['opening_debt_date'] ?? null;
            $periodOrderTotalVal = $ledgerStatement['period_order_total'];
            $periodPaidTotalVal = $ledgerStatement['period_paid_total'];
            $periodPaidOnlyTotalVal = $ledgerStatement['period_paid_only_total'] ?? 0;
            $periodDiscountTotalVal = $ledgerStatement['period_discount_total'] ?? 0;
            $periodAdjustmentTotalVal = $ledgerStatement['period_adjustment_total'] ?? 0;
            $periodClosingDebtVal = $ledgerStatement['period_closing_debt'];
            $ledgerDiscount = $ledgerStatement['monthly_discount'];
            $hasAfterRows = $ledgerStatement['has_after_rows'];
            $currentDebtVal = $ledgerStatement['current_debt'];
        @endphp

        {{-- Toolbar & Bảng kê gộp Đơn hàng + Thanh toán + Dòng Công nợ chạy --}}
        <div class="bg-white rounded-2xl border border-neutral-200/80 shadow-xs overflow-hidden">
            {{-- Header & Nút hành động --}}
            <div class="p-4 sm:p-5 border-b border-neutral-200 flex flex-wrap items-center justify-between gap-3 bg-neutral-50/60">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 border border-emerald-200 flex items-center justify-center text-lg shrink-0">
                        <iconify-icon icon="solar:bill-list-bold-duotone"></iconify-icon>
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-neutral-800 m-0">Sổ chi tiết Đơn hàng &amp; Thanh toán</h3>
                        <span class="text-xs text-neutral-500">Theo dõi phát sinh đơn, thanh toán và công nợ lũy kế từng dòng từ trên xuống</span>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" id="btn-copy-ledger-zalo" onclick="copyCustomerLedgerImage()"
                        class="btn text-white px-3.5 py-2 rounded-xl text-xs font-bold shadow-xs transition-all flex items-center gap-1.5 hover:opacity-95"
                        style="background:#0068FF; border:none;"
                        title="Chụp ảnh bảng công nợ khách hàng và copy để gửi Zalo (Ctrl + V)">
                        <iconify-icon icon="lucide:copy" class="text-sm"></iconify-icon>
                        <span>Copy ảnh gửi Zalo</span>
                    </button>
                    <button type="button" onclick="downloadCustomerLedgerImage()"
                        class="btn bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 px-3 py-2 rounded-xl text-xs font-bold flex items-center gap-1.5 transition"
                        title="Tải ảnh PNG bảng công nợ">
                        <iconify-icon icon="lucide:download" class="text-sm"></iconify-icon>
                        <span>Tải ảnh</span>
                    </button>
                    <button type="button" onclick="openAddPaymentModal()"
                        class="btn bg-primary-600 hover:bg-primary-700 text-white px-3.5 py-2 rounded-xl text-xs font-bold flex items-center gap-1.5 shadow-2xs transition">
                        <iconify-icon icon="lucide:plus" class="text-sm"></iconify-icon>
                        <span>Ghi nhận thanh toán</span>
                    </button>
                    <button type="button" onclick="openAddAdjustmentModal('subtract')"
                        class="btn bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-300 px-3.5 py-2 rounded-xl text-xs font-bold flex items-center gap-1.5 shadow-2xs transition"
                        title="Giảm trừ công nợ (hỗ trợ vận chuyển, bảo hành, hàng lỗi...)">
                        <iconify-icon icon="lucide:minus-circle" class="text-sm"></iconify-icon>
                        <span>Giảm công nợ</span>
                    </button>
                    <button type="button" onclick="openAddAdjustmentModal('add')"
                        class="btn bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-300 px-3.5 py-2 rounded-xl text-xs font-bold flex items-center gap-1.5 shadow-2xs transition"
                        title="Cộng thêm công nợ (tiền PVC, phụ phí...)">
                        <iconify-icon icon="lucide:plus-circle" class="text-sm"></iconify-icon>
                        <span>Tăng công nợ</span>
                    </button>
                    @php
                        $exportQuery = array_merge(request()->query(), ['ledger_month' => $selMonth]);
                    @endphp
                    <a href="{{ route('customers.ledger.export', array_merge(['customer' => $customer->id], $exportQuery)) }}"
                        onclick="return syncLedgerExportFilters(this)"
                        class="btn bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-semibold px-3 py-2 flex items-center gap-1.5 shadow-2xs transition"
                        title="Xuất bảng công nợ gồm Đơn hàng + Thanh toán (theo bộ lọc hiện tại, từ cũ nhất tới mới nhất)">
                        <iconify-icon icon="solar:file-spreadsheet-bold" class="text-sm"></iconify-icon>
                        <span>Excel Đơn + TT</span>
                    </a>
                    <a href="{{ route('customers.orders.export', array_merge(['customer' => $customer->id], $exportQuery)) }}"
                        onclick="return syncLedgerExportFilters(this)"
                        class="btn bg-white hover:bg-neutral-100 text-neutral-700 border border-neutral-300 rounded-xl text-xs font-semibold px-3 py-2 flex items-center gap-1.5 shadow-2xs transition"
                        title="Chỉ xuất danh sách đơn hàng (theo bộ lọc hiện tại, từ cũ nhất tới mới nhất)">
                        <iconify-icon icon="solar:document-text-bold" class="text-sm text-primary-600"></iconify-icon>
                        <span>Excel Đơn hàng</span>
                    </a>
                </div>
            </div>

            {{-- Filter Toolbar theo Tháng & Từ khóa --}}
            {{-- Toolbar lọc gọn kiểu Lọc nâng cao --}}
            @php
                $hasLedgerDateRange = !empty($ledgerStatement['has_date_range']);
                $ledgerStartDateVal = $ledgerStatement['start_date'] ?? '';
                $ledgerEndDateVal   = $ledgerStatement['end_date'] ?? '';
                $ledgerTypeLabels = [
                    'acrylic'     => 'Acrylic',
                    'glass'       => 'Kính',
                    'min_late'    => 'Min-Late',
                    'min_late_bm' => 'Min-Late BM',
                    'rework'      => 'Đơn sửa tấm',
                    'Flywood'     => 'Flywood',
                    'lic'         => 'Gia công lic',
                    'service'     => 'Dịch vụ & Vật tư',
                ];
                $ledgerRelationLabels = [
                    'main'       => 'Đơn chính (gốc)',
                    'additional' => 'Đơn bổ sung',
                    'rework'     => 'Đơn sửa tấm',
                    'warranty'   => 'Đơn bảo hành',
                    'returned'   => 'Đơn đã trả ván',
                ];
                $ledgerSearchVal = trim((string) request('search', ''));
                $ledgerStatusVal = (string) request('status', 'all');
                $ledgerTypeVal = trim((string) request('filter_type', ''));
                $ledgerRelationVal = trim((string) request('filter_relation_type', ''));

                $ledgerActiveFilterCount = 0;
                if ($ledgerStatusVal !== '' && $ledgerStatusVal !== 'all') $ledgerActiveFilterCount++;
                if ($ledgerTypeVal !== '') $ledgerActiveFilterCount++;
                if ($ledgerRelationVal !== '') $ledgerActiveFilterCount++;
                if ($hasLedgerDateRange || $selMonth !== $curMonthYm) $ledgerActiveFilterCount++;
                $hasAnyLedgerFilter = $ledgerActiveFilterCount > 0 || $ledgerSearchVal !== '';
            @endphp
            <div class="px-4 py-3 bg-white border-b border-neutral-200 flex flex-wrap items-center justify-between gap-2.5">
                <div class="flex flex-wrap items-center gap-2">
                    <form id="ledgerQuickSearchForm" action="{{ route('customers.show', $customer) }}" method="GET" class="flex items-center">
                        <input type="hidden" name="tab" value="orders">
                        @if(request()->filled('date_preset'))
                            <input type="hidden" name="date_preset" value="{{ request('date_preset') }}">
                        @else
                            <input type="hidden" name="ledger_month" value="{{ $selMonth }}">
                        @endif
                        @if($ledgerStartDateVal !== '')
                            <input type="hidden" name="start_date" value="{{ $ledgerStartDateVal }}">
                        @endif
                        @if($ledgerEndDateVal !== '')
                            <input type="hidden" name="end_date" value="{{ $ledgerEndDateVal }}">
                        @endif
                        @if($ledgerStatusVal !== '' && $ledgerStatusVal !== 'all')
                            <input type="hidden" name="status" value="{{ $ledgerStatusVal }}">
                        @endif
                        @if($ledgerTypeVal !== '')
                            <input type="hidden" name="filter_type" value="{{ $ledgerTypeVal }}">
                        @endif
                        @if($ledgerRelationVal !== '')
                            <input type="hidden" name="filter_relation_type" value="{{ $ledgerRelationVal }}">
                        @endif
                        <div class="relative w-64 sm:w-72">
                            <input type="text" name="search" value="{{ $ledgerSearchVal }}"
                                   placeholder="Tìm mã đơn, công trình, nội dung..."
                                   oninput="syncLedgerQuickSearchToModal(this.value)"
                                   class="form-control rounded-xl text-xs py-2 pl-8 pr-3 w-full border border-neutral-300 bg-neutral-50 focus:bg-white">
                            <iconify-icon icon="lucide:search" class="absolute left-2.5 top-2.5 text-neutral-400 text-sm"></iconify-icon>
                        </div>
                    </form>

                    <button type="button" onclick="openModal('ledger-filter-modal')"
                        class="btn text-xs px-3.5 py-2 rounded-xl flex items-center gap-1.5 font-semibold transition {{ $ledgerActiveFilterCount > 0 ? 'bg-primary-50 text-primary-700 border border-primary-200 hover:bg-primary-100' : 'bg-neutral-100 text-neutral-700 border border-neutral-200 hover:bg-neutral-200' }}">
                        <iconify-icon icon="solar:filter-outline" class="text-base"></iconify-icon>
                        <span>Lọc nâng cao</span>
                        @if($ledgerActiveFilterCount > 0)
                            <span class="bg-primary-600 text-white text-[10px] px-1.5 py-0.2 rounded-full font-bold">{{ $ledgerActiveFilterCount }}</span>
                        @endif
                    </button>

                    @if($hasAnyLedgerFilter)
                        <a href="{{ route('customers.show', ['customer' => $customer, 'tab' => 'orders']) }}"
                           class="btn text-xs px-3 py-2 rounded-xl flex items-center gap-1 text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-200 font-semibold transition">
                            <iconify-icon icon="solar:close-circle-outline" class="text-base"></iconify-icon>
                            <span>Xóa lọc</span>
                        </a>
                    @endif
                </div>

                {{-- Tóm tắt bộ lọc đang áp dụng --}}
                <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                    <button type="button" onclick="openModal('ledger-filter-modal')"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold border border-slate-200 transition"
                        title="Bấm để đổi tháng hoặc chọn khoảng ngày">
                        <iconify-icon icon="lucide:calendar-days" class="text-xs text-primary-600"></iconify-icon>
                        <span>Kỳ: {{ $ledgerStatement['month_title'] }}</span>
                    </button>
                    @if($ledgerStatusVal !== '' && $ledgerStatusVal !== 'all')
                        <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-blue-50 text-blue-700 border border-blue-200 font-semibold">
                            TT: {{ $statusLabels[$ledgerStatusVal] ?? $ledgerStatusVal }}
                        </span>
                    @endif
                    @if($ledgerTypeVal !== '')
                        <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-indigo-50 text-indigo-700 border border-indigo-200 font-semibold">
                            Loại: {{ $ledgerTypeLabels[$ledgerTypeVal] ?? $ledgerTypeVal }}
                        </span>
                    @endif
                    @if($ledgerRelationVal !== '')
                        <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-amber-50 text-amber-800 border border-amber-200 font-semibold">
                            Nguồn: {{ $ledgerRelationLabels[$ledgerRelationVal] ?? $ledgerRelationVal }}
                        </span>
                    @endif
                </div>
            </div>

            {{-- Toast feedback cho Copy ảnh Zalo --}}
            <div id="customer-ledger-toast" class="hidden mx-4 mt-3 rounded-xl px-4 py-2.5 text-xs font-semibold border"></div>

            {{-- Vùng chụp ảnh gửi Zalo (Giao diện phần mềm gọn sạch, sắc nét) --}}
            <div class="p-3 sm:p-4 bg-neutral-50/70">
                <div id="customer-ledger-capture-area" class="bg-white rounded-xl border border-neutral-200 shadow-2xs overflow-hidden">
                    {{-- Header bảng kê công nợ --}}
                    <div class="px-5 py-3.5 border-b-2 border-primary-500 flex flex-wrap items-center justify-between gap-3 bg-white">
                        <div class="flex items-center gap-3">
                            <img src="{{ asset('logo.png') }}" alt="Gervin Wood" class="h-10 w-auto object-contain shrink-0" style="max-height: 40px;" crossorigin="anonymous">
                            <div>
                                <div class="text-base sm:text-lg font-extrabold text-neutral-900 uppercase tracking-tight leading-tight">
                                    CÔNG NỢ {{ mb_strtoupper($customer->name) }} {{ $ledgerStatement['month_title'] }}
                                </div>
                                <div class="text-[11px] text-neutral-500 font-medium mt-0.5">
                                    @if($customer->customer_code) Mã KH: <strong class="text-neutral-700">{{ $customer->customer_code }}</strong> • @endif
                                    @if($customer->phone) SĐT: <strong class="text-neutral-700">{{ $customer->phone }}</strong> • @endif
                                    Ngày lập: <strong class="text-neutral-700">{{ now()->format('d/m/Y H:i') }}</strong>
                                </div>
                            </div>
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2 text-right">
                            <div class="px-3 py-1.5 rounded-lg bg-neutral-50 border border-neutral-200">
                                <div class="text-[10px] font-semibold text-neutral-500 uppercase">Dư nợ mang sang{{ $openingDebtDate ? ' (' . $openingDebtDate . ')' : '' }}</div>
                                <div class="text-xs font-bold text-neutral-800 mt-0.5">{{ number_format($openingDebtVal, 0, ',', '.') }} đ</div>
                            </div>
                            <div class="px-3 py-1.5 rounded-lg bg-neutral-50 border border-neutral-200">
                                <div class="text-[10px] font-semibold text-neutral-500 uppercase">Phát sinh đơn</div>
                                <div class="text-xs font-bold text-neutral-900 mt-0.5">+{{ number_format($periodOrderTotalVal, 0, ',', '.') }} đ</div>
                            </div>
                            <div class="px-3 py-1.5 rounded-lg bg-neutral-50 border border-neutral-200">
                                <div class="text-[10px] font-semibold text-neutral-500 uppercase">Thanh toán</div>
                                <div class="text-xs font-bold text-emerald-700 mt-0.5">-{{ number_format(abs($periodPaidOnlyTotalVal), 0, ',', '.') }} đ</div>
                            </div>
                            <div class="px-3 py-1.5 rounded-lg bg-amber-50/70 border border-amber-200">
                                <div class="text-[10px] font-semibold text-amber-700 uppercase">CK Tháng</div>
                                <div class="text-xs font-bold text-amber-700 mt-0.5">-{{ number_format(abs($periodDiscountTotalVal), 0, ',', '.') }} đ</div>
                            </div>
                            <div class="px-3 py-1.5 rounded-lg bg-neutral-50 border border-neutral-200">
                                <div class="text-[10px] font-semibold text-neutral-500 uppercase">Đối trừ</div>
                                <div class="text-xs font-bold {{ $periodAdjustmentTotalVal < 0 ? 'text-rose-600' : ($periodAdjustmentTotalVal > 0 ? 'text-orange-700' : 'text-neutral-700') }} mt-0.5">{{ $periodAdjustmentTotalVal > 0 ? '-' : ($periodAdjustmentTotalVal < 0 ? '+' : '') }}{{ number_format(abs($periodAdjustmentTotalVal), 0, ',', '.') }} đ</div>
                            </div>
                            <div class="px-3 py-1.5 rounded-lg bg-primary-50/70 border border-primary-200">
                                <div class="text-[10px] font-semibold text-primary-700 uppercase">Tổng nợ {{ $ledgerStatement['month_title'] }}</div>
                                <div class="text-xs font-extrabold {{ $periodClosingDebtVal > 0 ? 'text-rose-600' : 'text-emerald-700' }} mt-0.5">{{ number_format($periodClosingDebtVal, 0, ',', '.') }} đ</div>
                            </div>
                        </div>
                    </div>

                    {{-- Bảng giao dịch gộp Đơn hàng + Thanh toán + Cột Công nợ chạy lũy kế --}}
                    <div class="overflow-x-auto">
                        <table class="w-full text-xs" id="customerMergedLedgerTable" style="border-collapse: collapse; width: 100%;">
                            <thead>
                                <tr style="background-color: #f1f5f9; color: #334155;">
                                    <th style="border: 1px solid #cbd5e1; padding: 9px 10px; text-align: center; font-weight: 700; font-size: 11px; text-transform: uppercase; letter-spacing: 0.02em; white-space: nowrap;" title="Ngày / Tháng">Ngày</th>
                                    <th style="border: 1px solid #cbd5e1; padding: 9px 12px; text-align: left; font-weight: 700; font-size: 11px; text-transform: uppercase; letter-spacing: 0.02em;" title="Khách Hàng / Nội Dung">Nội dung</th>
                                    <th style="border: 1px solid #cbd5e1; padding: 9px 10px; text-align: center; font-weight: 700; font-size: 11px; text-transform: uppercase; letter-spacing: 0.02em; white-space: nowrap;" title="Số Đơn Hàng">Số ĐH</th>
                                    <th style="border: 1px solid #cbd5e1; padding: 9px 10px; text-align: center; font-weight: 700; font-size: 11px; text-transform: uppercase; letter-spacing: 0.02em; white-space: nowrap;" title="Loại Đơn Hàng">Loại</th>
                                    <th style="border: 1px solid #cbd5e1; padding: 9px 12px; text-align: right; font-weight: 700; font-size: 11px; text-transform: uppercase; letter-spacing: 0.02em; white-space: nowrap;" title="Tổng Tiền Đơn Hàng">Tiền đơn</th>
                                    <th style="border: 1px solid #cbd5e1; padding: 9px 12px; text-align: right; font-weight: 700; font-size: 11px; text-transform: uppercase; letter-spacing: 0.02em; white-space: nowrap;" title="Thanh Toán">Tiền về</th>
                                    <th style="border: 1px solid #cbd5e1; padding: 9px 12px; text-align: right; font-weight: 700; font-size: 11px; text-transform: uppercase; letter-spacing: 0.02em; white-space: nowrap; background-color: #fefce8; color: #854d0e;" title="Chiết khấu tháng">CK Tháng</th>
                                    <th style="border: 1px solid #cbd5e1; padding: 9px 12px; text-align: right; font-weight: 700; font-size: 11px; text-transform: uppercase; letter-spacing: 0.02em; white-space: nowrap; background-color: #fff7ed; color: #9a3412;">Đối Trừ</th>
                                    <th style="border: 1px solid #cbd5e1; padding: 9px 10px; text-align: center; font-weight: 700; font-size: 11px; text-transform: uppercase; letter-spacing: 0.02em; white-space: nowrap;" title="Thời Gian Thanh Toán">Ngày TT</th>
                                    <th style="border: 1px solid #cbd5e1; padding: 9px 12px; text-align: right; font-weight: 700; font-size: 11px; text-transform: uppercase; letter-spacing: 0.02em; white-space: nowrap; background-color: #e2e8f0; color: #0f172a;" title="Công Nợ (Lũy Kế)">Công nợ</th>
                                    <th class="ledger-no-capture" style="border: 1px solid #cbd5e1; padding: 9px 10px; text-align: center; font-weight: 700; font-size: 11px; text-transform: uppercase; letter-spacing: 0.02em; white-space: nowrap;">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody>
                                {{-- Dòng Dư Nợ Mang Sang --}}
                                <tr style="background-color: #e0f2fe; color: #0f172a; font-weight: 700;">
                                    <td style="border: 1px solid #cbd5e1; padding: 8px 10px; text-align: center; white-space: nowrap; font-size: 12px; color: #0f172a;">{{ $openingDebtDate ?: '' }}</td>
                                    <td colspan="3" style="border: 1px solid #cbd5e1; padding: 8px 12px; text-align: left; font-size: 12.5px; color: #0f172a;">Dư Nợ Mang Sang</td>
                                    <td style="border: 1px solid #cbd5e1; padding: 8px 12px; text-align: right;"></td>
                                    <td style="border: 1px solid #cbd5e1; padding: 8px 12px; text-align: right;"></td>
                                    <td style="border: 1px solid #cbd5e1; padding: 8px 12px; text-align: right;"></td>
                                    <td style="border: 1px solid #cbd5e1; padding: 8px 12px; text-align: right;"></td>
                                    <td style="border: 1px solid #cbd5e1; padding: 8px 10px; text-align: center;"></td>
                                    <td style="border: 1px solid #cbd5e1; padding: 8px 12px; text-align: right; font-size: 13px; font-weight: 800; background-color: #bae6fd; color: #0f172a;">
                                        {{ number_format($openingDebtVal, 0, ',', '.') }}
                                    </td>
                                    <td class="ledger-no-capture" style="border: 1px solid #cbd5e1;"></td>
                                </tr>

                                @forelse($ledgerRows as $row)
                                    @if($row['event_type'] === 'order')
                                        @php
                                            $isCancelled = $row['status'] === 'cancelled';
                                            $isPending = $row['status'] === 'pending';
                                            $isReturned = !empty($row['is_returned']);
                                            $badgeColor = $orderStatusColors[$row['status']] ?? 'bg-neutral-100 text-neutral-600 border-neutral-200';
                                        @endphp
                                        <tr class="hover:bg-neutral-50/80 transition-colors" style="background-color: #ffffff;">
                                            <td style="border: 1px solid #e2e8f0; padding: 7px 10px; text-align: center; white-space: nowrap;">
                                                @if($isCancelled)
                                                    <span class="font-semibold text-rose-600">Hủy đơn</span>
                                                    <span class="block text-[10px] text-neutral-400">{{ $row['display_date'] }}</span>
                                                @elseif($isReturned)
                                                    <span class="font-semibold text-amber-700">Trả ván</span>
                                                    <span class="block text-[10px] text-neutral-400">{{ $row['display_date'] }}</span>
                                                @elseif($isPending)
                                                    <span class="font-medium text-amber-600">{{ $row['display_date'] }}</span>
                                                    <span class="block text-[10px] text-amber-600 italic">Chờ duyệt</span>
                                                @else
                                                    <span class="font-medium text-neutral-700">{{ $row['display_date'] }}</span>
                                                @endif
                                            </td>
                                            <td style="border: 1px solid #e2e8f0; padding: 7px 12px; text-align: left; color: #0f172a;">
                                                <div class="font-semibold text-neutral-900">{{ $row['project_name'] }}</div>
                                                @if($row['total_sheets'] > 0 || ($row['total_area'] ?? 0) > 0)
                                                    <div class="text-[10px] text-neutral-500 ledger-no-capture">
                                                        @if($row['total_sheets'] > 0) {{ floatval($row['total_sheets']) == intval($row['total_sheets']) ? number_format($row['total_sheets'], 0, ',', '.') : number_format($row['total_sheets'], 1, ',', '.') }} tấm @endif
                                                        @if($row['total_sheets'] > 0 && ($row['total_area'] ?? 0) > 0) · @endif
                                                        @if(($row['total_area'] ?? 0) > 0) {{ number_format($row['total_area'], 2, ',', '.') }} m² @endif
                                                    </div>
                                                @endif
                                            </td>
                                            <td style="border: 1px solid #e2e8f0; padding: 7px 10px; text-align: center; white-space: nowrap; font-weight: 600;">
                                                <a href="{{ route('orders.show', $row['id']) }}" target="_blank" class="text-primary-700 hover:underline">
                                                    {{ $row['order_code'] }}
                                                </a>
                                            </td>
                                            <td style="border: 1px solid #e2e8f0; padding: 7px 8px; text-align: center; white-space: nowrap;">
                                                @php
                                                    $isReworkRowType = ($row['relation_type'] ?? null) === 'rework';
                                                    $ledgerTypeColors = [
                                                        'acrylic'     => 'bg-primary-100 text-primary-600 border border-primary-200',
                                                        'min_late'    => 'bg-warning-100 text-warning-600 border border-warning-200',
                                                        'min_late_bm' => 'bg-teal-100 text-teal-700 border border-teal-300',
                                                        'glass'       => 'bg-info-100 text-info-600 border border-info-200',
                                                        'Flywood'     => 'bg-amber-100 text-amber-700 border border-amber-300',
                                                        'lic'         => 'bg-purple-100 text-purple-700 border border-purple-300',
                                                        'service'     => 'bg-purple-100 text-purple-700 border border-purple-300',
                                                    ];
                                                    $ledgerTypeLabels = [
                                                        'acrylic'     => 'Acrylic',
                                                        'min_late'    => 'Min-Late',
                                                        'min_late_bm' => 'Min-Late BM',
                                                        'glass'       => 'Glass',
                                                        'Flywood'     => 'Flywood',
                                                        'lic'         => 'Gia công lic',
                                                        'service'     => 'Dịch vụ & Vật tư',
                                                    ];
                                                    $rowOrderType = (string) ($row['type'] ?? '');
                                                    $ledgerTypeBadgeClass = $isReworkRowType
                                                        ? 'bg-orange-100 text-orange-700 border border-orange-200'
                                                        : ($ledgerTypeColors[$rowOrderType] ?? 'bg-neutral-100 text-neutral-600 border border-neutral-200');
                                                    $ledgerTypeLabel = $isReworkRowType
                                                        ? 'Sửa tấm'
                                                        : ($ledgerTypeLabels[$rowOrderType] ?? ($rowOrderType !== '' ? $rowOrderType : ''));
                                                @endphp
                                                @if($ledgerTypeLabel !== '')
                                                    <span class="px-2 py-0.5 rounded text-[11px] font-semibold {{ $ledgerTypeBadgeClass }}">
                                                        {{ $ledgerTypeLabel }}
                                                    </span>
                                                @else
                                                    <span class="text-neutral-400">—</span>
                                                @endif
                                            </td>
                                            <td style="border: 1px solid #e2e8f0; padding: 7px 12px; text-align: right; white-space: nowrap; font-weight: 600; color: #0f172a;">
                                                @if($row['debit'] > 0)
                                                    {{ number_format($row['debit'], 0, ',', '.') }}
                                                @else
                                                    <span class="text-neutral-400">—</span>
                                                @endif
                                            </td>
                                            <td style="border: 1px solid #e2e8f0; padding: 7px 12px; text-align: right;"></td>
                                            <td style="border: 1px solid #e2e8f0; padding: 7px 12px; text-align: right;"></td>
                                            <td style="border: 1px solid #e2e8f0; padding: 7px 12px; text-align: right;"></td>
                                            <td style="border: 1px solid #e2e8f0; padding: 7px 10px; text-align: center;"></td>
                                            <td style="border: 1px solid #e2e8f0; padding: 7px 12px; text-align: right; white-space: nowrap; font-weight: 700; background-color: #f8fafc; color: {{ $row['running_debt'] > 0 ? '#0f172a' : '#059669' }};">
                                                {{ number_format($row['running_debt'], 0, ',', '.') }}
                                            </td>
                                            <td class="ledger-no-capture" style="border: 1px solid #e2e8f0; padding: 7px 10px; text-align: center; white-space: nowrap;">
                                                <div class="inline-flex items-center gap-1">
                                                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold border {{ $badgeColor }}">
                                                        {{ $statusLabels[$row['status']] ?? $row['status'] }}
                                                    </span>
                                                    <a href="{{ route('orders.show', $row['id']) }}" target="_blank"
                                                       class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-neutral-100 hover:bg-primary-50 text-neutral-600 hover:text-primary-700 transition"
                                                       title="Xem chi tiết đơn hàng">
                                                        <iconify-icon icon="solar:eye-bold" class="text-sm"></iconify-icon>
                                                    </a>
                                                    @can('view order')
                                                    <button type="button"
                                                        onclick="openOrderPreviewModal({{ $row['id'] }})"
                                                        class="w-7 h-7 inline-flex items-center justify-center rounded-lg bg-emerald-100 hover:bg-emerald-200 text-emerald-700 transition cursor-pointer"
                                                        title="Xem trước đơn hàng &amp; chụp ảnh gửi Zalo">
                                                        <iconify-icon icon="solar:document-text-bold-duotone" class="text-sm"></iconify-icon>
                                                    </button>
                                                    @endcan
                                                </div>
                                            </td>
                                        </tr>
                                    @else
                                        @php
                                            $pModel = $row['raw_model'];
                                            $methodLabel = \App\Models\CustomerPayment::methodLabel($row['payment_method']);
                                            $cPaid = (float) ($row['credit_paid'] ?? 0);
                                            $cDisc = (float) ($row['credit_discount'] ?? 0);
                                            $cAdj = (float) ($row['credit_adjustment'] ?? 0);
                                            $isDiscountRow = abs($cDisc) > 0 || $row['payment_method'] === 'discount';
                                            $isAdjRow = abs($cAdj) > 0 || $row['payment_method'] === 'adjustment';
                                            $isNegativeCredit = ((float) $row['credit']) < 0;
                                            $rowBg = $isDiscountRow ? '#fefce8' : ($isAdjRow ? ($isNegativeCredit ? '#fff1f2' : '#fff7ed') : '#f7fdf9');
                                            $rowTextColor = $isDiscountRow ? '#b45309' : ($isAdjRow ? ($isNegativeCredit ? '#be123c' : '#c2410c') : '#059669');
                                            $rowContentColor = $isDiscountRow ? '#92400e' : ($isAdjRow ? ($isNegativeCredit ? '#9f1239' : '#9a3412') : '#065f46');
                                        @endphp
                                        <tr style="background-color: {{ $rowBg }};">
                                            <td style="border: 1px solid #e2e8f0; padding: 7px 10px; text-align: center; white-space: nowrap; color: {{ $rowTextColor }}; font-weight: 600;">
                                                {{ $row['display_date'] }}
                                            </td>
                                            <td style="border: 1px solid #e2e8f0; padding: 7px 12px; text-align: left; color: {{ $rowContentColor }}; font-weight: 600;">
                                                {{ $methodLabel }}@if(!empty($row['payment_note'])) · {{ $row['payment_note'] }}@endif
                                                <span class="block text-[10px] text-neutral-400 font-normal ledger-no-capture">Ghi nhận: {{ $row['creator_name'] }}</span>
                                            </td>
                                            <td style="border: 1px solid #e2e8f0; padding: 7px 10px; text-align: center; white-space: nowrap;">
                                                @if(!empty($row['linked_order_code']))
                                                    <a href="{{ route('orders.show', $row['linked_order_id']) }}" target="_blank" class="font-semibold text-primary-700 hover:underline">
                                                        {{ $row['linked_order_code'] }}
                                                    </a>
                                                @elseif($isDiscountRow)
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-amber-50 border border-amber-200 text-amber-700 font-semibold text-[10.5px]">CK Tháng</span>
                                                @elseif($isAdjRow)
                                                    @if($isNegativeCredit)
                                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-rose-50 border border-rose-200 text-rose-700 font-semibold text-[10.5px]">Cộng công nợ</span>
                                                    @else
                                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-orange-50 border border-orange-200 text-orange-700 font-semibold text-[10.5px]">Trừ công nợ</span>
                                                    @endif
                                                @else
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-700 font-semibold text-[10.5px]">Thanh toán</span>
                                                @endif
                                            </td>
                                            <td style="border: 1px solid #e2e8f0; padding: 7px 8px; text-align: center;"></td>
                                            <td style="border: 1px solid #e2e8f0; padding: 7px 12px; text-align: right;"></td>
                                            <td style="border: 1px solid #e2e8f0; padding: 7px 12px; text-align: right; white-space: nowrap; color: #059669; font-weight: 700;">
                                                @if(abs($cPaid) > 0)
                                                    {{ number_format($cPaid, 0, ',', '.') }}
                                                @endif
                                            </td>
                                            <td style="border: 1px solid #e2e8f0; padding: 7px 12px; text-align: right; white-space: nowrap; color: #b45309; font-weight: 700; background-color: #fefce8;">
                                                @if(abs($cDisc) > 0)
                                                    {{ number_format($cDisc, 0, ',', '.') }}
                                                @endif
                                            </td>
                                            <td style="border: 1px solid #e2e8f0; padding: 7px 12px; text-align: right; white-space: nowrap; color: {{ $cAdj < 0 ? '#be123c' : '#c2410c' }}; font-weight: 700; background-color: #fff7ed;">
                                                @if(abs($cAdj) > 0)
                                                    {{ number_format($cAdj, 0, ',', '.') }}
                                                @endif
                                            </td>
                                            <td style="border: 1px solid #e2e8f0; padding: 7px 10px; text-align: center; white-space: nowrap; color: #475569; font-weight: 600;">
                                                {{ $row['payment_date_display'] }}
                                            </td>
                                            <td style="border: 1px solid #e2e8f0; padding: 7px 12px; text-align: right; white-space: nowrap; font-weight: 700; background-color: #f0fdf4; color: {{ $row['running_debt'] > 0 ? '#0f172a' : '#059669' }};">
                                                {{ number_format($row['running_debt'], 0, ',', '.') }}
                                            </td>
                                            <td class="ledger-no-capture" style="border: 1px solid #e2e8f0; padding: 7px 10px; text-align: center; white-space: nowrap;">
                                                <div class="flex items-center justify-center gap-1">
                                                    <button type="button"
                                                        onclick="openEditCustPaymentModal({{ $pModel->id }}, '{{ $pModel->payment_date ? $pModel->payment_date->format('Y-m-d') : '' }}', {{ $pModel->amount }}, '{{ $pModel->payment_method }}', '{{ addslashes($pModel->note ?? '') }}', '{{ $pModel->order_id ?? '' }}')"
                                                        class="w-7 h-7 rounded-lg hover:bg-neutral-100 text-neutral-500 hover:text-primary-600 flex items-center justify-center transition"
                                                        title="Sửa chứng từ">
                                                        <iconify-icon icon="lucide:edit-2" class="text-xs"></iconify-icon>
                                                    </button>
                                                    <form method="POST" action="{{ route('customers.payments.destroy', [$customer->id, $pModel->id]) }}"
                                                          onsubmit="return confirm('Bạn có chắc muốn xóa chứng từ {{ number_format($pModel->amount, 0, ',', '.') }}₫ này?')">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit"
                                                            class="w-7 h-7 rounded-lg hover:bg-rose-50 text-neutral-400 hover:text-rose-600 flex items-center justify-center transition"
                                                            title="Xóa chứng từ">
                                                            <iconify-icon icon="lucide:trash-2" class="text-xs"></iconify-icon>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    @endif
                                @empty
                                    <tr>
                                        <td colspan="11" style="border: 1px solid #e2e8f0; padding: 24px; text-align: center;" class="text-neutral-400">
                                            Chưa có phát sinh đơn hàng hoặc thanh toán nào trong khoảng thời gian đã chọn.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                            <tfoot>
                                @php
                                    $hasEligibleLedgerDisc = $ledgerDiscount && !empty($ledgerDiscount['is_eligible']) && empty($ledgerDiscount['is_applied']) && ($ledgerDiscount['discount_amount'] ?? 0) > 0;
                                    $hasFinalTodayRow = $hasAfterRows || $selMonth !== 'all' || !empty($ledgerStatement['has_date_range']);
                                    $isPeriodRowFinal = !$hasEligibleLedgerDisc && !$hasFinalTodayRow;
                                    $hasActiveLedgerRowFilter = trim((string) request('search', '')) !== ''
                                        || (request('status') && request('status') !== 'all')
                                        || trim((string) request('filter_type', '')) !== ''
                                        || trim((string) request('filter_relation_type', '')) !== '';
                                    $displayOrderTotalVal = $hasActiveLedgerRowFilter
                                        ? collect($ledgerRows)->sum(fn($r) => (float) ($r['debit'] ?? 0))
                                        : $periodOrderTotalVal;
                                    $displayPaidOnlyTotalVal = $hasActiveLedgerRowFilter
                                        ? collect($ledgerRows)->sum(fn($r) => (float) ($r['credit_paid'] ?? 0))
                                        : $periodPaidOnlyTotalVal;
                                    $displayDiscountTotalVal = $hasActiveLedgerRowFilter
                                        ? collect($ledgerRows)->sum(fn($r) => (float) ($r['credit_discount'] ?? 0))
                                        : $periodDiscountTotalVal;
                                    $displayAdjustmentTotalVal = $hasActiveLedgerRowFilter
                                        ? collect($ledgerRows)->sum(fn($r) => (float) ($r['credit_adjustment'] ?? 0))
                                        : $periodAdjustmentTotalVal;
                                @endphp
                                {{-- Tổng phát sinh trong kỳ --}}
                                <tr style="background-color: #e2e8f0; color: #0f172a; font-weight: 700;">
                                    <td colspan="4" style="border: 1px solid #cbd5e1; border-top: 2px solid #94a3b8; padding: 8px 12px; text-align: left;">Tổng Phát Sinh {{ $ledgerStatement['month_title'] }}{{ $hasActiveLedgerRowFilter ? ' (Theo bộ lọc)' : '' }}</td>
                                    <td style="border: 1px solid #cbd5e1; border-top: 2px solid #94a3b8; padding: 8px 12px; text-align: right; white-space: nowrap; color: #0f172a;">{{ number_format($displayOrderTotalVal, 0, ',', '.') }}</td>
                                    <td style="border: 1px solid #cbd5e1; border-top: 2px solid #94a3b8; padding: 8px 12px; text-align: right; white-space: nowrap; color: #059669;">{{ number_format($displayPaidOnlyTotalVal, 0, ',', '.') }}</td>
                                    <td style="border: 1px solid #cbd5e1; border-top: 2px solid #94a3b8; padding: 8px 12px; text-align: right; white-space: nowrap; color: #b45309;">{{ number_format($displayDiscountTotalVal, 0, ',', '.') }}</td>
                                    <td style="border: 1px solid #cbd5e1; border-top: 2px solid #94a3b8; padding: 8px 12px; text-align: right; white-space: nowrap; color: {{ $displayAdjustmentTotalVal < 0 ? '#be123c' : '#c2410c' }};">{{ number_format($displayAdjustmentTotalVal, 0, ',', '.') }}</td>
                                    <td style="border: 1px solid #cbd5e1; border-top: 2px solid #94a3b8; padding: 8px 10px;"></td>
                                    <td style="border: 1px solid #cbd5e1; border-top: 2px solid #94a3b8; padding: 8px 12px; text-align: right; white-space: nowrap; color: #0f172a;">{{ number_format($periodClosingDebtVal, 0, ',', '.') }}</td>
                                    <td class="ledger-no-capture" style="border: 1px solid #cbd5e1; border-top: 2px solid #94a3b8;"></td>
                                </tr>
                                {{-- Tổng Nợ cuối kỳ --}}
                                <tr style="background-color: {{ $isPeriodRowFinal ? '#fde047' : '#dbeafe' }}; color: #0f172a; font-weight: 800;">
                                    <td colspan="9" style="border: 1px solid #cbd5e1; padding: 8px 12px; text-align: left; font-size: {{ $isPeriodRowFinal ? '13.5px' : '12.5px' }};">Tổng Nợ {{ $ledgerStatement['month_title'] }}</td>
                                    <td style="border: 1px solid #cbd5e1; padding: 8px 12px; text-align: right; white-space: nowrap; font-size: {{ $isPeriodRowFinal ? '14px' : '13px' }}; font-weight: 900; color: {{ $periodClosingDebtVal > 0 ? '#be123c' : '#047857' }};">{{ number_format($periodClosingDebtVal, 0, ',', '.') }}</td>
                                    <td class="ledger-no-capture" style="border: 1px solid #cbd5e1;"></td>
                                </tr>
                                @if($hasEligibleLedgerDisc)
                                    @php $afterDiscountDebt = $periodClosingDebtVal - $ledgerDiscount['discount_amount']; @endphp
                                    <tr style="background-color: #fef08a; color: #92400e; font-weight: 700;">
                                        <td colspan="9" style="border: 1px solid #cbd5e1; padding: 8px 12px; text-align: left;">
                                            Chiết Khấu {{ $ledgerDiscount['discount_percent'] }}% DS Lic {{ $ledgerStatement['month_title'] }} (Dự kiến chưa chốt)
                                        </td>
                                        <td style="border: 1px solid #cbd5e1; padding: 8px 12px; text-align: right; white-space: nowrap; color: #b45309; font-weight: 800;">
                                            -{{ number_format($ledgerDiscount['discount_amount'], 0, ',', '.') }}
                                        </td>
                                        <td class="ledger-no-capture" style="border: 1px solid #cbd5e1;"></td>
                                    </tr>
                                    <tr style="background-color: #fef3c7; color: #0f172a; font-weight: 800;">
                                        <td colspan="9" style="border: 1px solid #cbd5e1; padding: 8px 12px; text-align: left; font-size: 12.5px;">
                                            Tổng Nợ {{ $ledgerStatement['month_title'] }} Sau Trừ Chiết Khấu
                                        </td>
                                        <td style="border: 1px solid #cbd5e1; padding: 8px 12px; text-align: right; white-space: nowrap; font-size: 13px; font-weight: 800; color: {{ $afterDiscountDebt > 0 ? '#be123c' : '#047857' }};">
                                            {{ number_format($afterDiscountDebt, 0, ',', '.') }}
                                        </td>
                                        <td class="ledger-no-capture" style="border: 1px solid #cbd5e1;"></td>
                                    </tr>
                                @endif
                                @if($hasFinalTodayRow)
                                    <tr style="background-color: #fde047; color: #0f172a; font-weight: 900;">
                                        <td colspan="9" style="border: 1px solid #cbd5e1; padding: 9px 12px; text-align: left; font-size: 13.5px;">
                                            Tổng Nợ Tính Đến {{ now()->format('d/m/Y') }}
                                        </td>
                                        <td style="border: 1px solid #cbd5e1; padding: 9px 12px; text-align: right; white-space: nowrap; font-size: 14px; font-weight: 900; color: {{ $currentDebtVal > 0 ? '#be123c' : '#047857' }};">
                                            {{ number_format($currentDebtVal, 0, ',', '.') }}
                                        </td>
                                        <td class="ledger-no-capture" style="border: 1px solid #cbd5e1;"></td>
                                    </tr>
                                @endif
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- ======================================================== --}}
    {{-- TAB 4: CHÍNH SÁCH CHIẾT KHẤU THÁNG & CÔNG NỢ            --}}
    {{-- ======================================================== --}}
    <div id="tab-pane-discount" class="space-y-6 {{ $currTab === 'discount' ? '' : 'hidden' }}">

        {{-- 0. Chiết khấu mặc định đơn hàng --}}
        <div class="bg-white rounded-2xl p-6 border border-neutral-200/80 shadow-xs space-y-4">
            <div class="flex items-center justify-between border-b border-neutral-100 pb-4 flex-wrap gap-4">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-xl shrink-0">
                        <iconify-icon icon="solar:badge-percent-bold-duotone"></iconify-icon>
                    </div>
                    <div>
                        <h6 class="font-bold text-base text-neutral-800 m-0">Chiết khấu mặc định đơn hàng</h6>
                        <span class="text-xs text-neutral-400">Tỷ lệ % chiết khấu này sẽ tự động điền vào ô Chiết khấu (%) mỗi khi tạo đơn hàng mới cho khách hàng</span>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <span class="text-xs text-neutral-500 font-medium">Mức chiết khấu hiện tại:</span>
                    <span class="px-3 py-1 rounded-xl text-sm font-extrabold {{ (float)($customer->default_discount_percent ?? 0) > 0 ? 'bg-emerald-100 text-emerald-800 border border-emerald-200' : 'bg-neutral-100 text-neutral-600' }}">
                        {{ (float)($customer->default_discount_percent ?? 0) }}%
                    </span>
                </div>
            </div>

            @can('edit customer')
            <form method="POST" action="{{ route('customers.default-discount.save', $customer) }}" class="flex items-end gap-3 flex-wrap">
                @csrf
                <div class="w-64">
                    <label class="text-xs font-semibold text-neutral-700 block mb-1.5">Tỷ lệ chiết khấu mặc định (%)</label>
                    <div class="relative">
                        <input type="number" name="default_discount_percent" value="{{ (float)($customer->default_discount_percent ?? 0) }}" min="0" max="100" step="0.01" required
                               class="form-control rounded-xl text-sm py-2 px-3 w-full border border-neutral-300 font-bold text-emerald-600 pr-8"
                               placeholder="Ví dụ: 5 hoặc 10">
                        <span class="absolute right-3 top-2.5 text-xs font-bold text-neutral-400 pointer-events-none">%</span>
                    </div>
                </div>
                <button type="submit" class="btn bg-primary-600 hover:bg-primary-700 text-white px-5 py-2.5 rounded-xl text-xs font-semibold flex items-center gap-2 transition shadow-xs">
                    <iconify-icon icon="lucide:save" class="text-sm"></iconify-icon>
                    Lưu chiết khấu mặc định
                </button>
            </form>
            @endcan
        </div>

        {{-- 1. Cấu hình chính sách chiết khấu của khách hàng --}}
        <div class="bg-white rounded-2xl p-6 border border-neutral-200/80 shadow-xs space-y-4">
            <div class="flex items-center justify-between border-b border-neutral-100 pb-4 flex-wrap gap-4">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-primary-50 text-primary-600 flex items-center justify-center text-xl shrink-0">
                        <iconify-icon icon="solar:sale-bold-duotone"></iconify-icon>
                    </div>
                    <div>
                        <h6 class="font-bold text-base text-neutral-800 m-0">Chính sách chiết khấu doanh số tháng</h6>
                        <span class="text-xs text-neutral-400">Doanh số Acrylic đạt mốc trong tháng được hưởng chiết khấu và tự động giảm trừ vào công nợ cuối tháng</span>
                    </div>
                </div>
                @can('edit customer')
                <button type="button" onclick="openModal('modal-monthly-discount-policy')"
                    class="btn bg-primary-50 hover:bg-primary-100 text-primary-700 border border-primary-200 px-4 py-2 rounded-xl text-xs font-semibold flex items-center gap-2 transition">
                    <iconify-icon icon="lucide:settings-2" class="text-sm"></iconify-icon>
                    Cài đặt chính sách chiết khấu
                </button>
                @endcan
            </div>

            @php
                $policy = $customer->monthly_discount_policy ?? [];
                $tiers = $policy['tiers'] ?? [];
                if (empty($tiers) && !empty($policy['min_amount'])) {
                    $tiers = [['min_amount' => (float)$policy['min_amount'], 'percent' => (float)$policy['percent']]];
                }
                $isActive = $policy['is_active'] ?? true;
            @endphp

            @if(empty($tiers))
                <div class="p-6 rounded-xl bg-amber-50/70 border border-amber-200 flex items-start gap-4 text-amber-900">
                    <div class="w-10 h-10 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center shrink-0 mt-0.5">
                        <iconify-icon icon="solar:info-circle-bold" class="text-xl"></iconify-icon>
                    </div>
                    <div class="flex-1">
                        <div class="font-bold text-sm">Khách hàng chưa được cài đặt chính sách chiết khấu tháng</div>
                        <p class="text-xs text-amber-800 mt-1 mb-3">
                            Bạn có thể thiết lập mốc doanh số tháng (Ví dụ: Doanh số Acrylic trong tháng đạt từ 30.000.000₫ được giảm 3% trừ vào công nợ cuối tháng).
                        </p>
                        @can('edit customer')
                        <button type="button" onclick="openModal('modal-monthly-discount-policy')"
                            class="btn bg-amber-600 hover:bg-amber-700 text-white px-4 py-2 rounded-xl text-xs font-semibold inline-flex items-center gap-2 transition">
                            <iconify-icon icon="lucide:plus-circle" class="text-sm"></iconify-icon>
                            Thiết lập chính sách ngay
                        </button>
                        @endcan
                    </div>
                </div>
            @else
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                    <div class="p-4 rounded-xl bg-neutral-50 border border-neutral-200 space-y-1">
                        <span class="text-neutral-400 font-medium">Trạng thái chính sách:</span>
                        <div class="flex items-center gap-2 mt-1">
                            @if($isActive)
                                <span class="px-2.5 py-1 rounded-lg text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-200 flex items-center gap-1">
                                    <span class="w-2 h-2 rounded-full bg-emerald-600"></span>
                                    Đang áp dụng
                                </span>
                            @else
                                <span class="px-2.5 py-1 rounded-lg text-xs font-bold bg-neutral-100 text-neutral-600 border border-neutral-300 flex items-center gap-1">
                                    <span class="w-2 h-2 rounded-full bg-neutral-400"></span>
                                    Tạm dừng
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="p-4 rounded-xl bg-neutral-50 border border-neutral-200 space-y-1 md:col-span-2">
                        <span class="text-neutral-400 font-medium">Các mốc chiết khấu doanh số Acrylic:</span>
                        <div class="flex flex-wrap gap-2 mt-1">
                            @foreach($tiers as $idx => $t)
                                <span class="px-3 py-1.5 rounded-lg text-xs font-bold bg-white text-primary-700 border border-primary-200 shadow-2xs">
                                    Từ {{ number_format($t['min_amount'] ?? 0, 0, ',', '.') }}₫: 
                                    <span class="text-emerald-600 font-extrabold">+{{ $t['percent'] ?? 0 }}%</span>
                                </span>
                            @endforeach
                        </div>
                        @if(!empty($policy['note']))
                            <div class="text-neutral-500 italic mt-2">
                                Ghi chú: {{ $policy['note'] }}
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </div>

        {{-- 2. Bảng tính & Cập nhật công nợ theo tháng --}}
        <div class="bg-white rounded-2xl p-6 border border-neutral-200/80 shadow-xs space-y-6">
            <div class="flex items-center justify-between border-b border-neutral-100 pb-4 flex-wrap gap-4">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center text-xl shrink-0">
                        <iconify-icon icon="solar:calculator-minimalistic-bold-duotone"></iconify-icon>
                    </div>
                    <div>
                        <h6 class="font-bold text-base text-neutral-800 m-0">Doanh số & Chiết khấu tháng {{ $monthlyDiscountCalc['month_label'] }}</h6>
                        <span class="text-xs text-neutral-400">Tự động tính doanh số Acrylic (DS Lic) và tiền chiết khấu theo chính sách đã cài đặt của khách hàng</span>
                    </div>
                </div>

                {{-- Bộ lọc chọn tháng (tự động cập nhật khi đổi tháng) --}}
                <form method="GET" action="{{ route('customers.show', $customer) }}" class="flex items-center gap-2 m-0">
                    <input type="hidden" name="tab" value="discount">
                    <div class="flex items-center gap-2 bg-neutral-50 p-2 rounded-xl border border-neutral-200">
                        <span class="text-xs font-semibold text-neutral-500 pl-2">Chọn tháng:</span>
                        <input type="month" name="discount_month" value="{{ $selectedDiscountMonth }}"
                            onchange="this.form.submit()"
                            class="form-control rounded-lg text-xs py-1.5 px-3 bg-white border border-neutral-300 font-bold text-neutral-800 cursor-pointer">
                    </div>
                </form>
            </div>

            {{-- 4 thẻ thống kê kết quả tháng --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                {{-- Thẻ 1: Doanh số Acrylic --}}
                <div class="p-4 rounded-xl border border-neutral-200 bg-neutral-50/50 space-y-1">
                    <span class="text-xs text-neutral-400 font-medium block">Doanh số Acrylic tháng {{ $monthlyDiscountCalc['month_label'] }}</span>
                    <h3 class="text-xl font-black text-neutral-800 m-0 mt-1">
                        {{ number_format($monthlyDiscountCalc['acrylic_revenue'], 0, ',', '.') }}₫
                    </h3>
                    <span class="text-xs text-neutral-500 block">
                        {{ $monthlyDiscountCalc['acrylic_count'] }} đơn Acrylic (bao gồm đơn bán foil; không tính Min Late, Kính)
                    </span>
                </div>

                {{-- Thẻ 2: Mức chiết khấu đạt được --}}
                <div class="p-4 rounded-xl border border-neutral-200 bg-neutral-50/50 space-y-1">
                    <span class="text-xs text-neutral-400 font-medium block">Tỷ lệ chiết khấu đạt được</span>
                    <h3 class="text-xl font-black {{ $monthlyDiscountCalc['discount_percent'] > 0 ? 'text-primary-600' : 'text-neutral-400' }} m-0 mt-1">
                        {{ $monthlyDiscountCalc['discount_percent'] }}%
                    </h3>
                    <span class="text-xs block truncate {{ $monthlyDiscountCalc['discount_percent'] > 0 ? 'text-emerald-700 font-semibold' : 'text-neutral-400' }}">
                        @if($monthlyDiscountCalc['matched_tier'])
                            Đạt mốc từ {{ number_format($monthlyDiscountCalc['matched_tier']['min_amount'], 0, ',', '.') }}₫
                        @elseif($monthlyDiscountCalc['next_tier'])
                            Còn thiếu {{ number_format($monthlyDiscountCalc['amount_needed'], 0, ',', '.') }}₫ để đạt {{ $monthlyDiscountCalc['next_tier']['percent'] }}%
                        @else
                            Chưa đạt mốc chiết khấu
                        @endif
                    </span>
                </div>

                {{-- Thẻ 3: Tiền chiết khấu tháng --}}
                <div class="p-4 rounded-xl border border-neutral-200 bg-neutral-50/50 space-y-1">
                    <span class="text-xs text-neutral-400 font-medium block">Số tiền chiết khấu tháng</span>
                    <h3 class="text-xl font-black {{ $monthlyDiscountCalc['discount_amount'] > 0 ? 'text-emerald-600' : 'text-neutral-400' }} m-0 mt-1">
                        {{ number_format($monthlyDiscountCalc['discount_amount'], 0, ',', '.') }}₫
                    </h3>
                    <span class="text-xs text-neutral-500 block">
                        Khoản giảm trừ vào công nợ
                    </span>
                </div>

                {{-- Thẻ 4: Thao tác cập nhật công nợ --}}
                <div class="p-4 rounded-xl border border-neutral-200 bg-neutral-50/50 flex flex-col justify-between space-y-2">
                    <div>
                        <span class="text-xs text-neutral-400 font-medium block">Cập nhật công nợ cuối tháng</span>
                        <div class="mt-1">
                            @if($monthlyDiscountCalc['is_applied'])
                                <span class="px-2.5 py-1 rounded-lg text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-200 inline-flex items-center gap-1">
                                    <iconify-icon icon="lucide:check-circle-2" class="text-sm"></iconify-icon>
                                    Đã trừ vào công nợ
                                </span>
                            @elseif($monthlyDiscountCalc['is_eligible'])
                                <span class="px-2.5 py-1 rounded-lg text-xs font-bold bg-amber-100 text-amber-800 border border-amber-200 inline-flex items-center gap-1">
                                    <iconify-icon icon="lucide:alert-circle" class="text-sm"></iconify-icon>
                                    Chờ cập nhật công nợ
                                </span>
                            @else
                                <span class="px-2.5 py-1 rounded-lg text-xs font-medium bg-neutral-100 text-neutral-500 border border-neutral-200 inline-block">
                                    Chưa đủ điều kiện
                                </span>
                            @endif
                        </div>
                    </div>

                    <div>
                        @if($monthlyDiscountCalc['is_applied'])
                            <form method="POST" action="{{ route('customers.cancel-monthly-discount', $customer) }}" onsubmit="return confirm('Bạn có chắc chắn muốn hủy chiết khấu tháng {{ $monthlyDiscountCalc['month_label'] }}? Khoản tiền {{ number_format($monthlyDiscountCalc['discount_amount'], 0, ',', '.') }}₫ sẽ được cộng ngược lại vào công nợ khách hàng.')" class="m-0">
                                @csrf
                                <input type="hidden" name="month" value="{{ $selectedDiscountMonth }}">
                                <button type="submit" class="btn bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 w-full py-1.5 px-3 rounded-lg text-xs font-semibold flex items-center justify-center gap-1 transition">
                                    <iconify-icon icon="lucide:rotate-ccw" class="text-sm"></iconify-icon>
                                    Hủy áp dụng (Hoàn công nợ)
                                </button>
                            </form>
                        @elseif($monthlyDiscountCalc['is_eligible'])
                            <form method="POST" action="{{ route('customers.apply-monthly-discount', $customer) }}" onsubmit="return confirm('Xác nhận cập nhật giảm trừ {{ number_format($monthlyDiscountCalc['discount_amount'], 0, ',', '.') }}₫ vào công nợ khách hàng cho tháng {{ $monthlyDiscountCalc['month_label'] }}?')" class="m-0">
                                @csrf
                                <input type="hidden" name="month" value="{{ $selectedDiscountMonth }}">
                                <button type="submit" class="btn bg-emerald-600 hover:bg-emerald-700 text-white w-full py-1.5 px-3 rounded-lg text-xs font-semibold flex items-center justify-center gap-1 transition shadow-xs">
                                    <iconify-icon icon="lucide:check" class="text-sm"></iconify-icon>
                                    Cập nhật trừ vào công nợ
                                </button>
                            </form>
                        @else
                            <button type="button" disabled class="btn bg-neutral-200 text-neutral-400 w-full py-1.5 px-3 rounded-lg text-xs font-semibold cursor-not-allowed">
                                Không có chiết khấu
                            </button>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Danh sách đơn hàng Acrylic trong tháng được tính --}}
            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <span class="font-bold text-xs text-neutral-700 uppercase tracking-wider">
                        Danh sách đơn hàng Acrylic trong tháng {{ $monthlyDiscountCalc['month_label'] }} ({{ $monthlyDiscountCalc['acrylic_count'] }} đơn)
                    </span>
                    <span class="text-xs text-neutral-400 italic">
                        Tính tất cả đơn hàng Acrylic hợp lệ (bao gồm đơn bán foil) và đơn sửa tấm có mã GV. Min Late, Cánh kính và sửa tấm không có mã GV đã tự động loại trừ.
                    </span>
                </div>

                <div class="overflow-x-auto rounded-xl border border-neutral-200">
                    <table class="table bordered-table sm-table mb-0 w-full text-xs">
                        <thead>
                            <tr class="bg-neutral-50 text-neutral-600 font-bold">
                                <th class="w-12 text-center py-2.5">STT</th>
                                <th class="py-2.5">Mã đơn</th>
                                <th class="py-2.5" title="Tên công trình">Công trình</th>
                                <th class="py-2.5 text-center" title="Mã tấm (GV)">Mã GV</th>
                                <th class="w-32 text-center py-2.5">Ngày chốt</th>
                                <th class="w-28 text-center py-2.5">Phân loại</th>
                                <th class="w-32 text-center py-2.5">Trạng thái</th>
                                <th class="w-36 text-right py-2.5" title="Tiền hàng (₫)">Thành tiền</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($monthlyDiscountCalc['acrylic_orders'] as $idx => $order)
                            @php
                                $gvCodes = method_exists($order, 'getGvSupplyCodes') ? $order->getGvSupplyCodes() : [];
                            @endphp
                            <tr class="hover:bg-neutral-50/50">
                                <td class="text-center font-semibold text-neutral-500 py-2">{{ $idx + 1 }}</td>
                                <td class="py-2">
                                    <div class="inline-flex items-center gap-1.5">
                                        <a href="{{ route('orders.show', $order) }}" target="_blank" class="font-bold text-primary-600 hover:underline">
                                            {{ $order->order_code }}
                                        </a>
                                        @can('view order')
                                        <button type="button"
                                            onclick="openOrderPreviewModal({{ $order->id }})"
                                            class="w-6 h-6 inline-flex items-center justify-center rounded-md bg-emerald-100 hover:bg-emerald-200 text-emerald-700 transition cursor-pointer"
                                            title="Xem trước đơn hàng &amp; chụp ảnh gửi Zalo">
                                            <iconify-icon icon="solar:document-text-bold-duotone" class="text-xs"></iconify-icon>
                                        </button>
                                        @endcan
                                    </div>
                                </td>
                                <td class="py-2 font-medium text-neutral-800">{{ $order->customer_name ?: '—' }}</td>
                                <td class="text-center py-2">
                                    @if(!empty($gvCodes))
                                        <div class="flex flex-wrap gap-1 justify-center">
                                            @foreach($gvCodes as $code)
                                                <span class="px-2 py-0.5 rounded text-[11px] font-mono font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                    {{ $code }}
                                                </span>
                                            @endforeach
                                        </div>
                                    @else
                                        <span class="text-neutral-400">—</span>
                                    @endif
                                </td>
                                <td class="text-center py-2 text-neutral-600">
                                    {{ $order->order_date ? \Carbon\Carbon::parse($order->order_date)->format('d/m/Y') : '—' }}
                                </td>
                                <td class="text-center py-2">
                                    <span class="px-2 py-0.5 rounded text-xs font-bold bg-primary-50 text-primary-700 border border-primary-200">
                                        Acrylic
                                    </span>
                                </td>
                                <td class="text-center py-2">
                                    <span class="px-2 py-0.5 rounded text-xs font-semibold {{ $orderStatusColors[$order->status] ?? 'bg-neutral-100 text-neutral-600' }}">
                                        {{ $statusLabels[$order->status] ?? $order->status }}
                                    </span>
                                </td>
                                <td class="text-right py-2 font-bold text-neutral-800">
                                    {{ number_format(round($order->total_amount, -3), 0, ',', '.') }}₫
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="8" class="text-center py-8 text-neutral-400">
                                    Khách hàng không có đơn hàng Acrylic nào trong tháng {{ $monthlyDiscountCalc['month_label'] }}.
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                        @if($monthlyDiscountCalc['acrylic_count'] > 0)
                        <tfoot class="bg-neutral-50 font-bold border-t border-neutral-200">
                            <tr>
                                <td colspan="7" class="text-right py-2.5 text-neutral-700">Tổng doanh số Acrylic (DS Lic) tính chiết khấu:</td>
                                <td class="text-right py-2.5 text-primary-700 text-sm">
                                    {{ number_format($monthlyDiscountCalc['acrylic_revenue'], 0, ',', '.') }}₫
                                </td>
                            </tr>
                        </tfoot>
                        @endif
                    </table>
                </div>
            </div>
        </div>

        {{-- 3. Lịch sử các tháng đã chốt chiết khấu công nợ --}}
        @php
            $appliedList = $customer->applied_monthly_discounts ?? [];
            krsort($appliedList);
        @endphp
        <div class="bg-white rounded-2xl p-6 border border-neutral-200/80 shadow-xs space-y-4">
            <div class="flex items-center justify-between border-b border-neutral-100 pb-4">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-lg shrink-0">
                        <iconify-icon icon="solar:history-bold-duotone"></iconify-icon>
                    </div>
                    <div>
                        <h6 class="font-bold text-sm text-neutral-800 m-0">Lịch sử chiết khấu tháng đã cập nhật công nợ</h6>
                        <span class="text-xs text-neutral-400">Các khoản giảm trừ công nợ đã được hệ thống ghi nhận vào lịch sử thanh toán của khách hàng</span>
                    </div>
                </div>
                <span class="px-2.5 py-1 rounded-lg text-xs font-bold bg-neutral-100 text-neutral-700">
                    {{ count($appliedList) }} đợt chiết khấu
                </span>
            </div>

            <div class="overflow-x-auto rounded-xl border border-neutral-200">
                <table class="table bordered-table sm-table mb-0 w-full text-xs">
                    <thead>
                        <tr class="bg-neutral-50 text-neutral-600 font-bold">
                            <th class="w-12 text-center py-2.5">STT</th>
                            <th class="w-28 text-center py-2.5">Tháng</th>
                            <th class="w-36 text-right py-2.5" title="Doanh số Acrylic (₫)">DT Acrylic</th>
                            <th class="w-24 text-center py-2.5">Mức CK</th>
                            <th class="w-36 text-right py-2.5" title="Tiền giảm công nợ (₫)">Tiền CK</th>
                            <th class="py-2.5" title="Nội dung ghi chú">Ghi chú</th>
                            <th class="w-36 text-center py-2.5" title="Ngày cập nhật">Cập nhật</th>
                            <th class="w-32 text-center py-2.5">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php $histIndex = 0; @endphp
                        @forelse($appliedList as $ym => $item)
                        @php $histIndex++; @endphp
                        <tr class="hover:bg-neutral-50/50">
                            <td class="text-center font-semibold text-neutral-500 py-2">{{ $histIndex }}</td>
                            <td class="text-center font-bold text-neutral-800 py-2">
                                {{ date('m/Y', strtotime($ym . '-01')) }}
                            </td>
                            <td class="text-right font-medium text-neutral-700 py-2">
                                {{ number_format($item['acrylic_revenue'] ?? 0, 0, ',', '.') }}₫
                            </td>
                            <td class="text-center py-2">
                                <span class="px-2 py-0.5 rounded text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                    {{ $item['discount_percent'] ?? 0 }}%
                                </span>
                            </td>
                            <td class="text-right font-black text-emerald-600 py-2">
                                -{{ number_format($item['discount_amount'] ?? 0, 0, ',', '.') }}₫
                            </td>
                            <td class="py-2 text-neutral-600">
                                {{ $item['note'] ?? '—' }}
                                @if(!empty($item['payment_id']))
                                    <span class="text-neutral-400 block text-xs">Mã phiếu thu: #{{ $item['payment_id'] }}</span>
                                @endif
                            </td>
                            <td class="text-center text-neutral-500 py-2">
                                {{ !empty($item['applied_at']) ? date('H:i d/m/Y', strtotime($item['applied_at'])) : '—' }}
                                @if(!empty($item['applied_by_name']))
                                    <span class="block text-xs text-neutral-400">Bởi: {{ $item['applied_by_name'] }}</span>
                                @endif
                            </td>
                            <td class="text-center py-2">
                                <form method="POST" action="{{ route('customers.cancel-monthly-discount', $customer) }}" onsubmit="return confirm('Hủy chiết khấu tháng {{ date('m/Y', strtotime($ym . '-01')) }} và cộng lại {{ number_format($item['discount_amount'] ?? 0, 0, ',', '.') }}₫ vào công nợ?')" class="m-0 inline-block">
                                    @csrf
                                    <input type="hidden" name="month" value="{{ $ym }}">
                                    <button type="submit" class="btn bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 py-1 px-2.5 rounded-lg text-xs font-semibold transition" title="Hủy chiết khấu và hoàn công nợ">
                                        Hủy áp dụng
                                    </button>
                                </form>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="8" class="text-center py-8 text-neutral-400">
                                Chưa có đợt chiết khấu tháng nào được cập nhật vào công nợ.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    {{-- ======================================================== --}}
    {{-- TAB 5: SỔ CÔNG NỢ THEO NGÀY                             --}}
    {{-- ======================================================== --}}
    <div id="tab-pane-daily_debts" class="space-y-6 {{ $currTab === 'daily_debts' ? '' : 'hidden' }}">
        <div class="bg-white rounded-2xl border border-neutral-200/80 shadow-xs overflow-hidden">
            {{-- Header --}}
            <div class="p-5 border-b border-neutral-200 flex flex-wrap items-center justify-between gap-3 bg-neutral-50/50">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-primary-50 text-primary-600 flex items-center justify-center text-xl shrink-0">
                        <iconify-icon icon="solar:calendar-date-bold-duotone"></iconify-icon>
                    </div>
                    <div>
                        <h6 class="font-bold text-base text-neutral-800 m-0">Sổ cái công nợ theo ngày</h6>
                        <span class="text-xs text-neutral-400">
                            Nhật ký chốt công nợ tự động theo từng ngày (Nợ đầu ngày + Phát sinh đơn - Đã thanh toán = Nợ cuối ngày). Nợ đầu ngày hôm sau bằng nợ cuối ngày hôm trước.
                        </span>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <form method="POST" action="{{ route('customers.rebuild-debts', $customer) }}" onsubmit="return confirm('Đồng bộ và tính toán lại toàn bộ số dư công nợ theo ngày từ đầu cho khách hàng này?')" class="m-0">
                        @csrf
                        <button type="submit" class="btn bg-white hover:bg-neutral-50 text-neutral-700 border border-neutral-200 px-3.5 py-2 rounded-xl text-xs font-semibold flex items-center gap-2 shadow-xs transition" title="Tính toán đối soát lại toàn bộ từ đầu">
                            <iconify-icon icon="lucide:refresh-cw" class="text-sm text-primary-600"></iconify-icon>
                            <span>Đồng bộ lại sổ công nợ</span>
                        </button>
                    </form>
                    <x-table-column-toggle table-id="customerLedgerTable" />
                </div>
            </div>

            {{-- Summary cards --}}
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 p-5 bg-neutral-50/30 border-b border-neutral-100">
                <div class="bg-white p-4 rounded-xl border border-neutral-200/70 shadow-xs">
                    <div class="text-xs text-neutral-500 font-medium">Tổng tiền đơn hàng</div>
                    <div class="text-lg font-bold text-neutral-800 mt-1">
                        {{ number_format($totalOrdersAmount, 0, ',', '.') }}₫
                    </div>
                    <div class="text-[11px] text-neutral-400 mt-0.5">{{ $totalOrdersCount }} đơn hàng hợp lệ</div>
                </div>
                <div class="bg-white p-4 rounded-xl border border-neutral-200/70 shadow-xs">
                    <div class="text-xs text-neutral-500 font-medium">Tổng đã thanh toán</div>
                    <div class="text-lg font-bold text-emerald-600 mt-1">
                        {{ number_format($totalPaid, 0, ',', '.') }}₫
                    </div>
                    <div class="text-[11px] text-neutral-400 mt-0.5">Toàn bộ phiếu thu đã ghi nhận</div>
                </div>
                <div class="bg-white p-4 rounded-xl border border-neutral-200/70 shadow-xs">
                    <div class="text-xs text-neutral-500 font-medium">Tổng dư nợ hiện tại</div>
                    <div class="text-lg font-bold {{ $customer->debt > 0 ? 'text-rose-600' : 'text-emerald-600' }} mt-1">
                        {{ number_format($customer->debt, 0, ',', '.') }}₫
                    </div>
                    <div class="text-[11px] text-neutral-400 mt-0.5">Khớp tuyệt đối với số dư cuối cùng</div>
                </div>
            </div>

            {{-- Table --}}
            <div class="p-1">
                <div class="overflow-x-auto">
                    <table class="table bordered-table sm-table mb-0 w-full text-xs" id="customerLedgerTable">
                    <thead>
                        <tr class="bg-neutral-50 text-neutral-600 font-bold border-b border-neutral-200">
                            <th class="w-12 text-center py-3">STT</th>
                            <th class="w-32 text-center py-3" data-column-key="Ngày">Ngày</th>
                            <th class="w-40 text-right py-3" data-column-key="Nợ đầu ngày (₫)" title="Nợ đầu ngày (₫)">Đầu ngày</th>
                            <th class="w-44 text-right py-3" data-column-key="Phát sinh đơn (₫)" title="Phát sinh đơn (₫)">Phát sinh</th>
                            <th class="w-44 text-right py-3" data-column-key="Đã thanh toán (₫)" title="Đã thanh toán (₫)">Tiền về</th>
                            <th class="w-44 text-right py-3" data-column-key="Nợ cuối ngày (₫)" title="Nợ cuối ngày (₫)">Cuối ngày</th>
                            <th class="text-center py-3" data-column-key="Chi tiết trong ngày" title="Chi tiết trong ngày">Chi tiết</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral-100">
                        @php $stt = ($dailyDebts->currentPage() - 1) * $dailyDebts->perPage(); @endphp
                        @forelse($dailyDebts as $record)
                        @php $stt++; @endphp
                        <tr class="hover:bg-neutral-50/70 transition-colors">
                            <td class="text-center font-medium text-neutral-400 py-3">{{ $stt }}</td>
                            <td class="text-center py-3">
                                <span class="font-bold text-neutral-800 block text-xs">
                                    {{ \Carbon\Carbon::parse($record->date)->format('d/m/Y') }}
                                </span>
                                <span class="text-[10px] text-neutral-400">
                                    {{ \Carbon\Carbon::parse($record->date)->locale('vi')->isoFormat('dddd') }}
                                </span>
                            </td>
                            <td class="text-right font-medium text-neutral-600 py-3">
                                {{ number_format($record->opening_debt, 0, ',', '.') }}₫
                            </td>
                            <td class="text-right py-3">
                                @if($record->order_amount > 0)
                                    <span class="font-bold text-neutral-800">
                                        +{{ number_format($record->order_amount, 0, ',', '.') }}₫
                                    </span>
                                    <span class="block text-[11px] text-neutral-400">
                                        ({{ $record->orders_count }} đơn)
                                    </span>
                                @else
                                    <span class="text-neutral-300">—</span>
                                @endif
                            </td>
                            <td class="text-right py-3">
                                @if($record->paid_amount > 0)
                                    <span class="font-bold text-emerald-600">
                                        -{{ number_format($record->paid_amount, 0, ',', '.') }}₫
                                    </span>
                                    <span class="block text-[11px] text-emerald-500">
                                        ({{ $record->payments_count }} phiếu thu)
                                    </span>
                                @else
                                    <span class="text-neutral-300">—</span>
                                @endif
                            </td>
                            <td class="text-right font-bold py-3">
                                <span class="{{ $record->closing_debt > 0 ? 'text-rose-600' : 'text-neutral-700' }} font-bold text-sm">
                                    {{ number_format($record->closing_debt, 0, ',', '.') }}₫
                                </span>
                            </td>
                            <td class="text-center py-3">
                                <div class="inline-flex items-center gap-1.5">
                                    @if($record->orders_count > 0)
                                        <a href="{{ route('customers.show', ['customer' => $customer->id, 'tab' => 'orders', 'date_mode' => 'day', 'date_val' => $record->date]) }}"
                                           class="px-2 py-1 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-700 text-[11px] font-semibold border border-blue-200 transition"
                                           title="Xem danh sách đơn hàng ngày {{ \Carbon\Carbon::parse($record->date)->format('d/m/Y') }}">
                                            Xem {{ $record->orders_count }} đơn
                                        </a>
                                    @endif
                                    @if($record->payments_count > 0)
                                        <a href="{{ route('customers.show', ['customer' => $customer->id, 'tab' => 'payments', 'payment_date' => $record->date]) }}"
                                           class="px-2 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-[11px] font-semibold border border-emerald-200 transition"
                                           title="Xem phiếu thu ngày {{ \Carbon\Carbon::parse($record->date)->format('d/m/Y') }}">
                                            Xem {{ $record->payments_count }} phiếu thu
                                        </a>
                                    @endif
                                    @if($record->orders_count == 0 && $record->payments_count == 0)
                                        <span class="text-neutral-400 text-xs">Không có giao dịch</span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" class="text-center py-12 text-neutral-400">
                                <iconify-icon icon="solar:calendar-date-bold-duotone" class="text-3xl mb-2 text-neutral-300 block mx-auto"></iconify-icon>
                                Chưa có nhật ký chốt công nợ ngày nào cho khách hàng này.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            </div>

            {{-- Pagination --}}
            @if($dailyDebts->hasPages())
                <div class="p-4 border-t border-neutral-200 bg-white flex justify-between items-center">
                    <span class="text-xs text-neutral-500">
                        Hiển thị {{ $dailyDebts->firstItem() }} - {{ $dailyDebts->lastItem() }} trên tổng số {{ $dailyDebts->total() }} ngày chốt
                    </span>
                    {{ $dailyDebts->links() }}
                </div>
            @endif
        </div>
    </div>
</div>

{{-- ===== MODAL: THÊM THANH TOÁN ===== --}}
<x-modal name="add-payment-modal" maxWidth="lg">
    <div class="px-6 py-4 border-b border-neutral-200 flex items-center justify-between bg-white">
        <div class="flex items-center gap-2.5">
            <div class="w-8 h-8 rounded-lg bg-primary-50 text-primary-600 flex items-center justify-center text-lg">
                <iconify-icon icon="solar:wallet-money-bold-duotone"></iconify-icon>
            </div>
            <h5 class="font-bold text-sm text-neutral-800 m-0">Ghi nhận thanh toán</h5>
        </div>
        <button type="button" onclick="closeModal('add-payment-modal')" class="text-neutral-400 hover:text-neutral-700 text-xl leading-none">&times;</button>
    </div>
    <form action="{{ route('customers.payments.store', $customer->id) }}" method="POST" class="p-6 space-y-4">
        @csrf
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="text-xs font-semibold text-neutral-700 mb-1 block">Ngày thanh toán <span class="text-rose-500">*</span></label>
                <input type="date" name="payment_date" value="{{ date('Y-m-d') }}" required
                       class="form-control rounded-xl text-xs py-2 px-3 w-full border border-neutral-300">
            </div>
            <div>
                <label class="text-xs font-semibold text-neutral-700 mb-1 block">Số tiền thu (₫) <span class="text-rose-500">*</span></label>
                <input type="text" id="apm-amount" name="amount" inputmode="numeric" required placeholder="Nhập số tiền"
                       oninput="formatPositiveCommaCurrencyInput(this)"
                       class="form-control rounded-xl text-xs py-2 px-3 w-full border border-neutral-300 font-bold text-emerald-700">
            </div>
        </div>
        <div>
            <label class="text-xs font-semibold text-neutral-700 mb-1 block">Hình thức thanh toán</label>
            <select name="payment_method" class="form-select rounded-xl text-xs py-2 px-3 w-full border border-neutral-300 bg-white">
                <option value="cash">Tiền mặt</option>
                <option value="transfer" selected>Chuyển khoản</option>
                <option value="other">Khác</option>
            </select>
        </div>
        <div>
            <label class="text-xs font-semibold text-neutral-700 mb-1 block">Liên kết đơn hàng (Tùy chọn)</label>
            <select id="apm-order" name="order_id" class="form-select rounded-xl text-xs py-2 px-3 w-full border border-neutral-300 bg-white">
                <option value="">-- Không liên kết đơn cụ thể (Cấn trừ chung) --</option>
                @foreach($customerOrders as $co)
                    <option value="{{ $co->id }}">{{ $co->order_code }} ({{ number_format(round($co->total_amount, -3), 0, ',', '.') }}₫)</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="text-xs font-semibold text-neutral-700 mb-1 block">Ghi chú</label>
            <textarea name="note" rows="2" placeholder="Ghi chú đợt thanh toán (nếu có)..."
                      class="form-control rounded-xl text-xs py-2 px-3 w-full border border-neutral-300"></textarea>
        </div>
        <div class="pt-2 flex justify-end gap-2 border-t border-neutral-100">
            <button type="button" onclick="closeModal('add-payment-modal')" class="btn btn-neutral px-4 py-2 text-xs rounded-xl font-semibold">Hủy</button>
            <button type="submit" class="btn btn-primary px-5 py-2 text-xs rounded-xl font-semibold flex items-center gap-1.5 shadow-xs">
                <iconify-icon icon="lucide:check" class="text-sm"></iconify-icon> Lưu thanh toán
            </button>
        </div>
    </form>
</x-modal>

{{-- ===== MODAL: ĐỐI TRỪ CÔNG NỢ (GIẢM RIÊNG / TĂNG RIÊNG) ===== --}}
<x-modal name="debt-adjustment-modal" maxWidth="lg">
    <div class="px-6 py-4 border-b border-neutral-200 flex items-center justify-between bg-white">
        <div class="flex items-center gap-2.5">
            <div id="aam-icon-wrap" class="w-8 h-8 rounded-lg bg-amber-50 text-amber-700 border border-amber-200 flex items-center justify-center text-lg">
                <iconify-icon id="aam-icon" icon="lucide:minus-circle"></iconify-icon>
            </div>
            <div>
                <h5 id="aam-title" class="font-bold text-sm text-neutral-800 m-0">Giảm công nợ (-)</h5>
                <div id="aam-subtitle" class="text-[11px] text-neutral-500">Hỗ trợ vận chuyển, bảo hành, hàng lỗi...</div>
            </div>
        </div>
        <button type="button" onclick="closeModal('debt-adjustment-modal')" class="text-neutral-400 hover:text-neutral-700 text-xl leading-none">&times;</button>
    </div>
    <form action="{{ route('customers.payments.store', $customer->id) }}" method="POST" class="p-6 space-y-4">
        @csrf
        <input type="hidden" name="payment_method" value="adjustment">
        <input type="hidden" id="aam-direction" name="adjustment_direction" value="subtract">
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="text-xs font-semibold text-neutral-700 mb-1 block">Ngày chứng từ <span class="text-rose-500">*</span></label>
                <input type="date" name="payment_date" value="{{ date('Y-m-d') }}" required
                       class="form-control rounded-xl text-xs py-2 px-3 w-full border border-neutral-300">
            </div>
            <div>
                <label id="aam-amount-label" class="text-xs font-semibold text-neutral-700 mb-1 block">Số tiền giảm (₫) <span class="text-rose-500">*</span></label>
                <input type="text" id="aam-amount" name="amount" inputmode="numeric" required placeholder="Nhập số tiền"
                       oninput="formatPositiveCommaCurrencyInput(this); updateAdjustmentPreviewBadge()"
                       class="form-control rounded-xl text-xs py-2 px-3 w-full border border-neutral-300 font-bold">
                <div id="aam-preview-badge" class="text-[10.5px] font-semibold mt-1 text-neutral-500"></div>
            </div>
        </div>
        <div>
            <label class="text-xs font-semibold text-neutral-700 mb-1 block">Liên kết đơn hàng (Tùy chọn)</label>
            <select id="aam-order" name="order_id" class="form-select rounded-xl text-xs py-2 px-3 w-full border border-neutral-300 bg-white">
                <option value="">-- Không liên kết đơn cụ thể --</option>
                @foreach($customerOrders as $co)
                    <option value="{{ $co->id }}">{{ $co->order_code }} ({{ number_format(round($co->total_amount, -3), 0, ',', '.') }}₫)</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="text-xs font-semibold text-neutral-700 mb-1 block">Nội dung / Lý do</label>
            <textarea id="aam-note" name="note" rows="2" placeholder="Ví dụ: Hỗ trợ tiền xe, bảo hành, hàng lỗi..."
                      class="form-control rounded-xl text-xs py-2 px-3 w-full border border-neutral-300"></textarea>
        </div>
        <div class="pt-2 flex justify-end gap-2 border-t border-neutral-100">
            <button type="button" onclick="closeModal('debt-adjustment-modal')" class="btn btn-neutral px-4 py-2 text-xs rounded-xl font-semibold">Hủy</button>
            <button id="aam-submit-btn" type="submit" class="btn bg-amber-600 hover:bg-amber-700 text-white px-5 py-2 text-xs rounded-xl font-semibold flex items-center gap-1.5 shadow-xs">
                <iconify-icon icon="lucide:check" class="text-sm"></iconify-icon> <span id="aam-submit-label">Lưu giảm công nợ</span>
            </button>
        </div>
    </form>
</x-modal>

{{-- ===== MODAL: SỬA THANH TOÁN / ĐỐI TRỪ ===== --}}
<x-modal name="edit-payment-modal" maxWidth="lg">
    <div class="px-6 py-4 border-b border-neutral-200 flex items-center justify-between bg-white">
        <div class="flex items-center gap-2.5">
            <div class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center text-lg">
                <iconify-icon icon="solar:pen-new-square-bold-duotone"></iconify-icon>
            </div>
            <h5 id="epm-title" class="font-bold text-sm text-neutral-800 m-0">Sửa chứng từ</h5>
        </div>
        <button type="button" onclick="closeModal('edit-payment-modal')" class="text-neutral-400 hover:text-neutral-700 text-xl leading-none">&times;</button>
    </div>
    <form id="edit-payment-form" action="" method="POST" class="p-6 space-y-4">
        @csrf
        @method('PUT')
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="text-xs font-semibold text-neutral-700 mb-1 block">Ngày chứng từ <span class="text-rose-500">*</span></label>
                <input type="date" id="epm-date" name="payment_date" required
                       class="form-control rounded-xl text-xs py-2 px-3 w-full border border-neutral-300">
            </div>
            <div>
                <label class="text-xs font-semibold text-neutral-700 mb-1 block">Số tiền (₫) <span class="text-rose-500">*</span></label>
                <input type="text" id="epm-amount" name="amount" inputmode="numeric" required placeholder="Nhập số tiền"
                       oninput="formatPositiveCommaCurrencyInput(this)"
                       class="form-control rounded-xl text-xs py-2 px-3 w-full border border-neutral-300 font-bold">
            </div>
        </div>
        <div>
            <label class="text-xs font-semibold text-neutral-700 mb-1 block">Loại / Hình thức</label>
            <select id="epm-method" name="payment_method" onchange="toggleEditPaymentDirection()" class="form-select rounded-xl text-xs py-2 px-3 w-full border border-neutral-300 bg-white">
                <option value="cash">Tiền mặt</option>
                <option value="transfer">Chuyển khoản</option>
                <option value="adjustment">Đối trừ công nợ</option>
                <option value="discount">Chiết khấu tháng (CK)</option>
                <option value="other">Khác</option>
            </select>
        </div>
        <div id="epm-direction-wrap" class="hidden">
            <label class="text-xs font-semibold text-neutral-700 mb-1 block">Hướng đối trừ công nợ</label>
            <select id="epm-direction" name="adjustment_direction" class="form-select rounded-xl text-xs py-2 px-3 w-full border border-neutral-300 bg-white">
                <option value="subtract">Trừ công nợ (-) — Hỗ trợ VC, bảo hành, lỗi...</option>
                <option value="add">Cộng thêm công nợ (+) — Cộng tiền PVC, phụ phí...</option>
            </select>
        </div>
        <div>
            <label class="text-xs font-semibold text-neutral-700 mb-1 block">Liên kết đơn hàng (Tùy chọn)</label>
            <select id="epm-order" name="order_id" class="form-select rounded-xl text-xs py-2 px-3 w-full border border-neutral-300 bg-white">
                <option value="">-- Không liên kết đơn cụ thể --</option>
                @foreach($customerOrders as $co)
                    <option value="{{ $co->id }}">{{ $co->order_code }} ({{ number_format(round($co->total_amount, -3), 0, ',', '.') }}₫)</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="text-xs font-semibold text-neutral-700 mb-1 block">Ghi chú</label>
            <textarea id="epm-note" name="note" rows="2"
                      class="form-control rounded-xl text-xs py-2 px-3 w-full border border-neutral-300"></textarea>
        </div>
        <div class="pt-2 flex justify-end gap-2 border-t border-neutral-100">
            <button type="button" onclick="closeModal('edit-payment-modal')" class="btn btn-neutral px-4 py-2 text-xs rounded-xl font-semibold">Hủy</button>
            <button type="submit" class="btn btn-primary px-5 py-2 text-xs rounded-xl font-semibold flex items-center gap-1.5 shadow-xs">
                <iconify-icon icon="lucide:check" class="text-sm"></iconify-icon> Cập nhật
            </button>
        </div>
    </form>
</x-modal>

{{-- ===== MODAL: SỬA KHÁCH HÀNG ===== --}}
@include('customers.partials._edit_modal', ['marketGroups' => $marketGroups])

{{-- ===== MODAL: LỊCH SỬ CHỈNH SỬA ===== --}}
<x-modal name="customer-history-modal" maxWidth="4xl">
    <div class="px-6 py-4 border-b border-neutral-200 flex items-center justify-between shrink-0 bg-white">
        <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-xl bg-amber-50 text-amber-700 flex items-center justify-center text-lg">
                <iconify-icon icon="solar:history-bold-duotone"></iconify-icon>
            </div>
            <div>
                <h5 class="font-bold text-sm text-neutral-800 m-0">Lịch sử chỉnh sửa: <span id="history_modal_customer_title"></span></h5>
                <span class="text-xs text-neutral-400 font-normal" id="customer-history-total-count">Đang tải...</span>
            </div>
        </div>
        <button type="button" onclick="closeModal('customer-history-modal')" class="text-neutral-400 hover:text-neutral-700 text-xl leading-none">&times;</button>
    </div>
    <div class="p-6 max-h-[75vh] overflow-y-auto">
        <div id="customer-history-loading" class="text-center py-10">
            <iconify-icon icon="lucide:loader-2" class="text-3xl text-amber-600 animate-spin"></iconify-icon>
            <div class="text-xs text-neutral-500 mt-2 font-medium">Đang tải lịch sử chỉnh sửa...</div>
        </div>
        <div id="customer-history-empty" class="hidden text-center py-10 text-neutral-400">
            <iconify-icon icon="solar:history-linear" class="text-4xl text-neutral-300"></iconify-icon>
            <div class="text-xs mt-2 font-medium">Khách hàng chưa có lịch sử chỉnh sửa nào</div>
        </div>
        <div id="customer-history-timeline" class="hidden space-y-3"></div>
    </div>
</x-modal>

{{-- ===== IMAGE LIGHTBOX MODAL ===== --}}
<div id="image-lightbox-modal" class="hidden fixed inset-0 z-[3000] bg-black/85 backdrop-blur-sm flex flex-col items-center justify-center p-4" onclick="closeImageLightbox()">
    <div class="relative max-w-4xl max-h-[92vh] flex flex-col items-center" onclick="event.stopPropagation()">
        <button type="button" onclick="closeImageLightbox()"
                class="absolute -top-12 right-0 text-white/80 hover:text-white bg-neutral-900/70 rounded-full p-2 hover:bg-neutral-900 transition flex items-center justify-center shadow-lg">
            <iconify-icon icon="lucide:x" class="text-2xl"></iconify-icon>
        </button>
        <img id="image-lightbox-img" src="" alt="Customer Photo" class="max-h-[82vh] max-w-full rounded-xl shadow-2xl border border-white/20 object-contain bg-black">
        <div id="image-lightbox-caption" class="mt-3 text-white/90 text-xs md:text-sm font-medium bg-neutral-900/80 px-4 py-1.5 rounded-full border border-white/10 max-w-xl text-center truncate"></div>
    </div>
</div>

{{-- ===== MODAL: CÀI ĐẶT CHÍNH SÁCH CHIẾT KHẤU THÁNG ===== --}}
@can('edit customer')
<x-modal name="modal-monthly-discount-policy" maxWidth="2xl">
    <div class="px-6 py-4 border-b border-neutral-200 flex items-center justify-between shrink-0 bg-white">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-primary-50 text-primary-600 flex items-center justify-center text-xl shrink-0">
                <iconify-icon icon="solar:sale-bold-duotone"></iconify-icon>
            </div>
            <div>
                <h5 class="font-bold text-base text-neutral-800 m-0">Cài đặt chính sách chiết khấu tháng</h5>
                <p class="text-xs text-neutral-400 m-0 mt-1">Cấu hình mốc doanh số Acrylic và tỷ lệ % chiết khấu công nợ</p>
            </div>
        </div>
        <button type="button" onclick="closeModal('modal-monthly-discount-policy')" class="text-neutral-400 hover:text-neutral-700 text-2xl leading-none w-8 h-8 flex items-center justify-center rounded-lg hover:bg-neutral-100 transition-colors">&times;</button>
    </div>

    <form id="monthly-discount-policy-form" action="{{ route('customers.monthly-discount-policy.save', $customer) }}" method="POST"
          class="flex flex-col flex-1 min-h-0 overflow-hidden m-0">
        @csrf
        <input type="hidden" name="discount_month" value="{{ $selectedDiscountMonth }}">
        <input type="hidden" name="clear_policy" id="policy_clear_flag" value="0">
        <div class="p-6 overflow-y-auto space-y-4">
            {{-- Bật/tắt chính sách --}}
            <div class="p-4 rounded-xl bg-neutral-50 border border-neutral-200 flex items-center justify-between gap-4">
                <div>
                    <label for="policy_is_active" class="text-sm font-bold text-neutral-800 block cursor-pointer">
                        Kích hoạt chính sách chiết khấu cho khách hàng này
                    </label>
                    <span class="text-xs text-neutral-500">
                        Khi bật, hệ thống sẽ đối soát doanh số đơn Acrylic hàng tháng theo các mốc cấu hình bên dưới
                    </span>
                </div>
                <input type="hidden" name="is_active" value="0">
                <label class="relative inline-flex items-center cursor-pointer shrink-0">
                    <input type="checkbox" id="policy_is_active" name="is_active" value="1" class="sr-only peer"
                           {{ ($policy['is_active'] ?? true) ? 'checked' : '' }}>
                    <div class="w-11 h-6 bg-neutral-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-neutral-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-emerald-600"></div>
                </label>
            </div>

            {{-- Danh sách mốc doanh số và % chiết khấu --}}
            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <div>
                        <span class="text-xs font-bold uppercase tracking-wider text-neutral-700 block">
                            Các mốc doanh số & tỷ lệ chiết khấu (%)
                        </span>
                        <span class="text-xs text-neutral-400">
                            Tính tất cả đơn hàng Acrylic hợp lệ (đã loại trừ Min Late và Cánh kính)
                        </span>
                    </div>
                    <button type="button" onclick="addDiscountTierRow()"
                            class="btn bg-primary-50 hover:bg-primary-100 text-primary-700 border border-primary-200 px-3 py-1.5 rounded-lg text-xs font-semibold flex items-center gap-1 transition">
                        <iconify-icon icon="lucide:plus" class="text-sm"></iconify-icon>
                        Thêm mốc
                    </button>
                </div>

                <div id="discount-tiers-container" class="space-y-2">
                    @php
                        $modalTiers = $tiers;
                        if (empty($modalTiers)) {
                            $modalTiers = [['min_amount' => 30000000, 'percent' => 3]];
                        }
                    @endphp
                    @foreach($modalTiers as $idx => $tier)
                    <div class="discount-tier-row flex items-center gap-3 p-3 rounded-xl bg-white border border-neutral-200">
                        <div class="flex-1">
                            <label class="text-xs font-semibold text-neutral-600 block mb-1">Mốc doanh số từ (₫)</label>
                            <input type="number" name="tiers[{{ $idx }}][min_amount]" value="{{ $tier['min_amount'] ?? 0 }}" min="0" step="100000" required
                                   class="form-control rounded-lg text-xs py-2 px-3 w-full border border-neutral-300 font-bold"
                                   placeholder="Ví dụ: 30000000">
                        </div>
                        <div class="w-32">
                            <label class="text-xs font-semibold text-neutral-600 block mb-1">Chiết khấu (%)</label>
                            <div class="relative">
                                <input type="number" name="tiers[{{ $idx }}][percent]" value="{{ $tier['percent'] ?? 0 }}" min="0.1" max="100" step="0.1" required
                                       class="form-control rounded-lg text-xs py-2 px-3 w-full border border-neutral-300 font-bold text-emerald-600 pr-6"
                                       placeholder="3">
                                <span class="absolute right-2 top-2 text-xs font-bold text-neutral-400 pointer-events-none">%</span>
                            </div>
                        </div>
                        <div class="pt-5">
                            <button type="button" onclick="removeDiscountTierRow(this)"
                                    class="w-8 h-8 rounded-lg text-neutral-400 hover:text-rose-600 hover:bg-rose-50 flex items-center justify-center transition"
                                    title="Xóa mốc">
                                <iconify-icon icon="lucide:trash-2" class="text-base"></iconify-icon>
                            </button>
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>

            {{-- Ghi chú --}}
            <div>
                <label for="policy_note" class="text-xs font-semibold text-neutral-700 mb-1 block">Ghi chú chính sách (nếu có)</label>
                <textarea id="policy_note" name="note" rows="3"
                          placeholder="Ví dụ: Chính sách chiết khấu tháng áp dụng từ quý 1/2026, loại trừ Min Late và Cánh kính..."
                          class="form-control rounded-xl text-xs py-2 px-3 w-full border border-neutral-300">{{ $policy['note'] ?? '' }}</textarea>
            </div>
        </div>

        <div class="px-6 py-4 border-t border-neutral-200 bg-neutral-50/70 flex items-center justify-between gap-3 flex-shrink-0">
            <div>
                @if(!empty($tiers))
                <button type="button" onclick="clearMonthlyDiscountPolicy()"
                        class="btn bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 px-4 py-2 text-xs rounded-xl font-semibold flex items-center gap-1.5 transition">
                    <iconify-icon icon="lucide:trash-2" class="text-sm"></iconify-icon>
                    Xóa chính sách
                </button>
                @endif
            </div>
            <div class="flex items-center gap-3">
                <button type="button" onclick="closeModal('modal-monthly-discount-policy')"
                        class="btn btn-neutral px-4 py-2 text-xs rounded-xl font-semibold">
                    Đóng
                </button>
                <button type="submit"
                        class="btn btn-primary px-5 py-2 text-xs rounded-xl font-semibold flex items-center gap-2 shadow-xs">
                    <iconify-icon icon="lucide:check" class="text-sm"></iconify-icon>
                    Lưu chính sách
                </button>
            </div>
        </div>
    </form>
</x-modal>
@endcan

@push('scripts')
<script>
function switchCustomerTab(tabName) {
    if (tabName === 'payments') tabName = 'orders';
    const tabs = ['info', 'orders', 'discount', 'daily_debts'];
    tabs.forEach(t => {
        const pane = document.getElementById('tab-pane-' + t);
        const btn = document.getElementById('tab-btn-' + t);
        const badge = document.getElementById('tab-badge-' + t);
        if (pane) {
            if (t === tabName) {
                pane.classList.remove('hidden');
            } else {
                pane.classList.add('hidden');
            }
        }
        if (btn) {
            if (t === tabName) {
                btn.className = "flex items-center gap-2.5 px-5 py-3 rounded-xl font-bold text-xs sm:text-sm transition-all bg-primary-600 text-white shadow-sm shadow-primary-200";
                if (badge) {
                    badge.className = "px-2 py-0.5 rounded-full text-xs font-extrabold bg-white/20 text-white";
                }
            } else {
                btn.className = "flex items-center gap-2.5 px-5 py-3 rounded-xl font-bold text-xs sm:text-sm transition-all bg-neutral-50 hover:bg-neutral-100 text-neutral-600";
                if (badge) {
                    badge.className = "px-2 py-0.5 rounded-full text-xs font-extrabold bg-neutral-200 text-neutral-700";
                }
            }
        }
    });

    const url = new URL(window.location.href);
    url.searchParams.set('tab', tabName);
    window.history.replaceState({}, '', url);
}

let discountTierNextIdx = {{ count($modalTiers ?? []) }};

function addDiscountTierRow() {
    const container = document.getElementById('discount-tiers-container');
    if (!container) return;
    const emptyMsg = document.getElementById('discount-tiers-empty-msg');
    if (emptyMsg) emptyMsg.remove();
    const idx = discountTierNextIdx++;
    const row = document.createElement('div');
    row.className = 'discount-tier-row flex items-center gap-3 p-3 rounded-xl bg-white border border-neutral-200';
    row.innerHTML = `
        <div class="flex-1">
            <label class="text-xs font-semibold text-neutral-600 block mb-1">Mốc doanh số từ (₫)</label>
            <input type="number" name="tiers[${idx}][min_amount]" value="50000000" min="0" step="100000" required
                   class="form-control rounded-lg text-xs py-2 px-3 w-full border border-neutral-300 font-bold"
                   placeholder="Ví dụ: 50000000">
        </div>
        <div class="w-32">
            <label class="text-xs font-semibold text-neutral-600 block mb-1">Chiết khấu (%)</label>
            <div class="relative">
                <input type="number" name="tiers[${idx}][percent]" value="5" min="0.1" max="100" step="0.1" required
                       class="form-control rounded-lg text-xs py-2 px-3 w-full border border-neutral-300 font-bold text-emerald-600 pr-6"
                       placeholder="5">
                <span class="absolute right-2 top-2 text-xs font-bold text-neutral-400 pointer-events-none">%</span>
            </div>
        </div>
        <div class="pt-5">
            <button type="button" onclick="removeDiscountTierRow(this)"
                    class="w-8 h-8 rounded-lg text-neutral-400 hover:text-rose-600 hover:bg-rose-50 flex items-center justify-center transition"
                    title="Xóa mốc">
                <iconify-icon icon="lucide:trash-2" class="text-base"></iconify-icon>
            </button>
        </div>
    `;
    container.appendChild(row);
}

function removeDiscountTierRow(btn) {
    const container = document.getElementById('discount-tiers-container');
    if (!container) return;
    const row = btn.closest('.discount-tier-row');
    if (row) {
        row.remove();
    }
    const remaining = container.querySelectorAll('.discount-tier-row');
    if (remaining.length === 0 && !document.getElementById('discount-tiers-empty-msg')) {
        const msg = document.createElement('div');
        msg.id = 'discount-tiers-empty-msg';
        msg.className = 'p-4 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-800 text-center';
        msg.textContent = 'Đã xóa hết mốc. Bấm "Lưu chính sách" để xóa chính sách chiết khấu tháng này, hoặc bấm "+ Thêm mốc" để thêm lại.';
        container.appendChild(msg);
    }
}

function clearMonthlyDiscountPolicy() {
    if (!confirm('Bạn có chắc chắn muốn xóa toàn bộ chính sách chiết khấu tháng của khách hàng này?')) {
        return;
    }
    const form = document.getElementById('monthly-discount-policy-form');
    const clearFlag = document.getElementById('policy_clear_flag');
    if (!form || !clearFlag) return;
    clearFlag.value = '1';
    form.submit();
}

function toggleDetailsSection() {
    const body = document.getElementById('details-section-body');
    const text = document.getElementById('toggle-details-text');
    const icon = document.getElementById('toggle-details-icon');
    if (!body) return;
    if (body.classList.contains('hidden')) {
        body.classList.remove('hidden');
        text.textContent = 'Thu gọn';
        icon.setAttribute('icon', 'lucide:chevron-up');
    } else {
        body.classList.add('hidden');
        text.textContent = 'Mở rộng';
        icon.setAttribute('icon', 'lucide:chevron-down');
    }
}

let apmOrderTomSelect = null;
let epmOrderTomSelect = null;
let aamOrderTomSelect = null;

function syncLedgerQuickSearchToModal(val) {
    const form = document.getElementById('customerLedgerFilterForm');
    if (!form) return;
    const modalSearch = form.querySelector('[name="search"]');
    if (modalSearch) modalSearch.value = val;
}

function setLedgerModalPeriodPreset(preset) {
    const monthHidden = document.getElementById('modalLedgerMonthHidden');
    const monthPicker = document.getElementById('modalLedgerMonthPicker');
    const startEl = document.getElementById('modalLedgerStartDate');
    const endEl = document.getElementById('modalLedgerEndDate');
    const fmt = (d) => {
        const y = d.getFullYear();
        const m = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        return `${y}-${m}-${day}`;
    };
    const now = new Date();
    const curYm = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;
    const prevDate = new Date(now.getFullYear(), now.getMonth() - 1, 1);
    const prevYm = `${prevDate.getFullYear()}-${String(prevDate.getMonth() + 1).padStart(2, '0')}`;

    if (preset === 'this_month') {
        if (monthHidden) monthHidden.value = curYm;
        if (monthPicker) monthPicker.value = curYm;
        if (startEl) startEl.value = '';
        if (endEl) endEl.value = '';
    } else if (preset === 'last_month') {
        if (monthHidden) monthHidden.value = prevYm;
        if (monthPicker) monthPicker.value = prevYm;
        if (startEl) startEl.value = '';
        if (endEl) endEl.value = '';
    } else if (preset === 'all') {
        if (monthHidden) monthHidden.value = 'all';
        if (monthPicker) monthPicker.value = '';
        if (startEl) startEl.value = '';
        if (endEl) endEl.value = '';
    } else if (preset === 'today') {
        const todayStr = fmt(now);
        if (monthHidden) monthHidden.value = 'custom';
        if (monthPicker) monthPicker.value = '';
        if (startEl) startEl.value = todayStr;
        if (endEl) endEl.value = todayStr;
    } else if (preset === '7_days') {
        const d7 = new Date(now);
        d7.setDate(now.getDate() - 6);
        if (monthHidden) monthHidden.value = 'custom';
        if (monthPicker) monthPicker.value = '';
        if (startEl) startEl.value = fmt(d7);
        if (endEl) endEl.value = fmt(now);
    }
    updateLedgerPresetButtonsUI(preset);
}

function onLedgerMonthPickerChange(val) {
    const monthHidden = document.getElementById('modalLedgerMonthHidden');
    const startEl = document.getElementById('modalLedgerStartDate');
    const endEl = document.getElementById('modalLedgerEndDate');
    if (monthHidden) monthHidden.value = val ? val : 'all';
    if (startEl) startEl.value = '';
    if (endEl) endEl.value = '';
    updateLedgerPresetButtonsUI('');
}

function onLedgerCustomDateChange() {
    const monthHidden = document.getElementById('modalLedgerMonthHidden');
    const monthPicker = document.getElementById('modalLedgerMonthPicker');
    const startEl = document.getElementById('modalLedgerStartDate');
    const endEl = document.getElementById('modalLedgerEndDate');
    const hasCustom = Boolean((startEl && startEl.value) || (endEl && endEl.value));
    if (hasCustom) {
        if (monthHidden) monthHidden.value = 'custom';
        if (monthPicker) monthPicker.value = '';
    } else if (monthPicker && monthPicker.value) {
        if (monthHidden) monthHidden.value = monthPicker.value;
    } else if (monthHidden) {
        monthHidden.value = 'all';
    }
    updateLedgerPresetButtonsUI(hasCustom ? 'custom' : '');
}

function updateLedgerPresetButtonsUI(activePreset) {
    document.querySelectorAll('[data-ledger-preset-btn]').forEach((btn) => {
        const key = btn.getAttribute('data-ledger-preset-btn');
        if (key === activePreset) {
            btn.className = 'px-2.5 py-1.5 rounded-lg text-[11px] font-semibold transition bg-primary-600 text-white shadow-2xs';
        } else {
            btn.className = 'px-2.5 py-1.5 rounded-lg text-[11px] font-semibold transition bg-white text-neutral-600 border border-neutral-200 hover:bg-neutral-100';
        }
    });
}

function resetLedgerFilterModal() {
    const form = document.getElementById('customerLedgerFilterForm');
    if (!form) return;
    const searchEl = form.querySelector('[name="search"]');
    const statusEl = form.querySelector('[name="status"]');
    const typeEl = form.querySelector('[name="filter_type"]');
    const relEl = form.querySelector('[name="filter_relation_type"]');
    if (searchEl) searchEl.value = '';
    if (statusEl) statusEl.value = 'all';
    if (typeEl) typeEl.value = '';
    if (relEl) relEl.value = '';
    const presetEl = document.getElementById('cust_ledger_df_preset');
    if (presetEl) presetEl.value = 'this_month';
    if (typeof window.cust_ledger_df_onPresetChange === 'function') {
        window.cust_ledger_df_onPresetChange('this_month');
    }
}

function syncLedgerExportFilters(anchorEl) {
    if (!anchorEl) return true;
    const form = document.getElementById('customerLedgerFilterForm');
    if (!form) return true;
    try {
        const url = new URL(anchorEl.href, window.location.origin);
        const presetInput = form.querySelector('[name="date_preset"]');
        const startInput = form.querySelector('[name="start_date"]');
        const endInput = form.querySelector('[name="end_date"]');
        const searchInput = form.querySelector('[name="search"]');
        const statusInput = form.querySelector('[name="status"]');
        const typeInput = form.querySelector('[name="filter_type"]');
        const relInput = form.querySelector('[name="filter_relation_type"]');

        if (presetInput && presetInput.value) {
            url.searchParams.set('date_preset', presetInput.value);
        } else {
            url.searchParams.delete('date_preset');
        }
        url.searchParams.delete('ledger_month');
        if (startInput) {
            if (startInput.value) url.searchParams.set('start_date', startInput.value);
            else url.searchParams.delete('start_date');
        }
        if (endInput) {
            if (endInput.value) url.searchParams.set('end_date', endInput.value);
            else url.searchParams.delete('end_date');
        }
        if (searchInput) {
            if (searchInput.value.trim()) url.searchParams.set('search', searchInput.value.trim());
            else url.searchParams.delete('search');
        }
        if (statusInput) {
            if (statusInput.value && statusInput.value !== 'all') url.searchParams.set('status', statusInput.value);
            else url.searchParams.delete('status');
        }
        if (typeInput) {
            if (typeInput.value) url.searchParams.set('filter_type', typeInput.value);
            else url.searchParams.delete('filter_type');
        }
        if (relInput) {
            if (relInput.value) url.searchParams.set('filter_relation_type', relInput.value);
            else url.searchParams.delete('filter_relation_type');
        }
        anchorEl.href = url.toString();
    } catch (e) {}
    return true;
}

function formatPositiveCommaCurrencyInput(inputEl) {
    if (!inputEl) return;
    const raw = String(inputEl.value ?? '');
    const selStart = inputEl.selectionStart ?? raw.length;
    const digitsBeforeCursor = raw.slice(0, selStart).replace(/\D/g, '').length;
    const digits = raw.replace(/\D/g, '');
    const formatted = digits === '' ? '' : digits.replace(/\B(?=(\d{3})+(?!\d))/g, ',');

    inputEl.value = formatted;

    if (document.activeElement === inputEl && typeof inputEl.setSelectionRange === 'function') {
        let pos = 0;
        if (digitsBeforeCursor > 0) {
            let count = 0;
            for (let i = 0; i < formatted.length; i++) {
                if (/\d/.test(formatted[i])) count++;
                if (count === digitsBeforeCursor) {
                    pos = i + 1;
                    break;
                }
            }
        }
        try { inputEl.setSelectionRange(pos, pos); } catch (e) {}
    }
}

function updateAdjustmentPreviewBadge() {
    const badge = document.getElementById('aam-preview-badge');
    const amtEl = document.getElementById('aam-amount');
    const dirEl = document.getElementById('aam-direction');
    if (!badge || !amtEl || !dirEl) return;
    const val = amtEl.value.trim();
    if (!val) {
        badge.textContent = '';
        return;
    }
    if (dirEl.value === 'add') {
        badge.className = 'text-[10.5px] font-semibold mt-1 text-rose-600';
        badge.textContent = `Sẽ cộng thêm +${val}₫ vào công nợ`;
    } else {
        badge.className = 'text-[10.5px] font-semibold mt-1 text-orange-700';
        badge.textContent = `Sẽ giảm trừ -${val}₫ khỏi công nợ`;
    }
}

function toggleEditPaymentDirection() {
    const methodEl = document.getElementById('epm-method');
    const wrap = document.getElementById('epm-direction-wrap');
    const dirEl = document.getElementById('epm-direction');
    if (!methodEl || !wrap || !dirEl) return;
    const isAdj = methodEl.value === 'adjustment';
    wrap.classList.toggle('hidden', !isAdj);
    dirEl.disabled = !isAdj;
}

function openAddPaymentModal() {
    if (apmOrderTomSelect) {
        apmOrderTomSelect.clear();
    }
    const amtInput = document.getElementById('apm-amount');
    if (amtInput) {
        amtInput.value = '';
    }
    openModal('add-payment-modal');
}

function openAddAdjustmentModal(direction = 'subtract') {
    const isAdd = direction === 'add';
    if (aamOrderTomSelect) {
        aamOrderTomSelect.clear();
    }
    const amtInput = document.getElementById('aam-amount');
    if (amtInput) {
        amtInput.value = '';
    }
    const noteEl = document.getElementById('aam-note');
    if (noteEl) {
        noteEl.value = '';
        noteEl.placeholder = isAdd
            ? 'Ví dụ: Cộng thêm tiền PVC, phụ phí...'
            : 'Ví dụ: Hỗ trợ tiền xe, bảo hành, hàng lỗi...';
    }
    const dirEl = document.getElementById('aam-direction');
    if (dirEl) dirEl.value = isAdd ? 'add' : 'subtract';

    const iconWrap = document.getElementById('aam-icon-wrap');
    const iconEl = document.getElementById('aam-icon');
    const titleEl = document.getElementById('aam-title');
    const subtitleEl = document.getElementById('aam-subtitle');
    const amtLabel = document.getElementById('aam-amount-label');
    const submitBtn = document.getElementById('aam-submit-btn');
    const submitLabel = document.getElementById('aam-submit-label');

    if (iconWrap) {
        iconWrap.className = isAdd
            ? 'w-8 h-8 rounded-lg bg-rose-50 text-rose-600 border border-rose-200 flex items-center justify-center text-lg'
            : 'w-8 h-8 rounded-lg bg-amber-50 text-amber-700 border border-amber-200 flex items-center justify-center text-lg';
    }
    if (iconEl) iconEl.setAttribute('icon', isAdd ? 'lucide:plus-circle' : 'lucide:minus-circle');
    if (titleEl) titleEl.textContent = isAdd ? 'Tăng công nợ (+)' : 'Giảm công nợ (-)';
    if (subtitleEl) {
        subtitleEl.textContent = isAdd
            ? 'Cộng thêm tiền PVC, phụ phí vào công nợ'
            : 'Giảm trừ công nợ (hỗ trợ VC, bảo hành, lỗi...)';
    }
    if (amtLabel) {
        amtLabel.innerHTML = (isAdd ? 'Số tiền tăng (₫)' : 'Số tiền giảm (₫)') + ' <span class="text-rose-500">*</span>';
    }
    if (submitBtn) {
        submitBtn.className = isAdd
            ? 'btn bg-rose-600 hover:bg-rose-700 text-white px-5 py-2 text-xs rounded-xl font-semibold flex items-center gap-1.5 shadow-xs'
            : 'btn bg-amber-600 hover:bg-amber-700 text-white px-5 py-2 text-xs rounded-xl font-semibold flex items-center gap-1.5 shadow-xs';
    }
    if (submitLabel) submitLabel.textContent = isAdd ? 'Lưu tăng công nợ' : 'Lưu giảm công nợ';

    updateAdjustmentPreviewBadge();
    openModal('debt-adjustment-modal');
}

function openEditCustPaymentModal(id, date, amount, method, note, orderId) {
    const form = document.getElementById('edit-payment-form');
    form.action = '/customers/{{ $customer->id }}/payments/' + id;
    document.getElementById('epm-date').value = date;
    const numAmt = Number(amount || 0);
    const effectiveMethod = (method !== 'discount' && numAmt < 0) ? 'adjustment' : (method || 'transfer');
    const epmAmt = document.getElementById('epm-amount');
    epmAmt.value = (amount !== null && amount !== undefined && amount !== '') ? String(Math.round(Math.abs(numAmt))) : '';
    formatPositiveCommaCurrencyInput(epmAmt);
    document.getElementById('epm-method').value = effectiveMethod;
    const dirEl = document.getElementById('epm-direction');
    if (dirEl) {
        dirEl.value = numAmt < 0 ? 'add' : 'subtract';
    }
    toggleEditPaymentDirection();
    const titleEl = document.getElementById('epm-title');
    if (titleEl) {
        titleEl.textContent = effectiveMethod === 'adjustment'
            ? 'Sửa đối trừ công nợ'
            : (effectiveMethod === 'discount' ? 'Sửa chiết khấu tháng' : 'Sửa đợt thanh toán');
    }
    document.getElementById('epm-note').value = note || '';
    if (epmOrderTomSelect) {
        epmOrderTomSelect.setValue(orderId ? String(orderId) : '');
    } else {
        document.getElementById('epm-order').value = orderId || '';
    }
    openModal('edit-payment-modal');
}

function openImageLightbox(src, caption) {
    const modal = document.getElementById('image-lightbox-modal');
    const img   = document.getElementById('image-lightbox-img');
    const cap   = document.getElementById('image-lightbox-caption');
    if (!modal || !img) return;
    img.src = src;
    if (cap) cap.textContent = caption || '';
    modal.classList.remove('hidden');
    document.body.style.overflow = 'hidden';
}

function closeImageLightbox() {
    const modal = document.getElementById('image-lightbox-modal');
    const img   = document.getElementById('image-lightbox-img');
    if (!modal) return;
    modal.classList.add('hidden');
    if (img) img.src = '';
    document.body.style.overflow = '';
}

function openCustomerHistoryModal(customerId, customerName, customerCode) {
    document.getElementById('history_modal_customer_title').textContent = (customerCode ? `[${customerCode}] ` : '') + customerName;
    const loading = document.getElementById('customer-history-loading');
    const empty = document.getElementById('customer-history-empty');
    const timeline = document.getElementById('customer-history-timeline');
    const countEl = document.getElementById('customer-history-total-count');

    loading.classList.remove('hidden');
    empty.classList.add('hidden');
    timeline.classList.add('hidden');
    timeline.innerHTML = '';

    openModal('customer-history-modal');

    fetch(`/customers/${customerId}/histories`)
        .then(res => res.json())
        .then(data => {
            loading.classList.add('hidden');
            if (!data.histories || data.histories.length === 0) {
                empty.classList.remove('hidden');
                countEl.textContent = '0 lần chỉnh sửa';
                return;
            }

            countEl.textContent = `${data.histories.length} lần chỉnh sửa`;
            timeline.classList.remove('hidden');

            data.histories.forEach((h, idx) => {
                const item = document.createElement('div');
                item.className = 'p-4 rounded-xl border border-neutral-200 bg-white shadow-2xs hover:border-neutral-300 transition';

                const photosHtml = (h.photos && h.photos.length > 0)
                    ? `<div class="mt-2.5 flex items-center gap-2 flex-wrap">` +
                        h.photos.map(p => {
                            const src = (p.startsWith('http') || p.startsWith('/')) ? p : '/' + p;
                            return `<img src="${src}" class="w-14 h-14 rounded-lg border border-neutral-200 object-cover cursor-pointer hover:scale-105 transition-transform" onclick="openImageLightbox('${src}', 'Ảnh ngày ${h.created_at}')">`;
                        }).join('') +
                      `</div>`
                    : '';

                const mapsHtml = (h.latitude && h.longitude)
                    ? `<a href="https://www.google.com/maps?q=${h.latitude},${h.longitude}" target="_blank" class="inline-flex items-center gap-1 text-[11px] text-primary-600 hover:text-primary-800 bg-primary-50 px-2 py-0.5 rounded border border-primary-200">
                        <iconify-icon icon="solar:map-point-wave-bold" class="text-rose-500"></iconify-icon> GPS (${Number(h.latitude).toFixed(3)}, ${Number(h.longitude).toFixed(3)})
                       </a>`
                    : '';

                let changesHtml = '';
                if (h.changes && Array.isArray(h.changes) && h.changes.length > 0) {
                    changesHtml = `<div class="bg-neutral-50 rounded-lg p-2.5 my-2 border border-neutral-100 text-xs space-y-1">` +
                        h.changes.map(ch => `
                            <div>
                                <span class="font-bold text-neutral-600">${ch.label || ch.field}:</span>
                                ${ch.old ? `<span class="line-through text-neutral-400 mx-1">${ch.old}</span> →` : ''}
                                <span class="font-semibold text-emerald-700 ml-1">${ch.new || '(Trống)'}</span>
                            </div>
                        `).join('') +
                    `</div>`;
                }

                item.innerHTML = `
                    <div class="flex items-start justify-between gap-3 border-b border-neutral-100 pb-2.5 mb-2">
                        <div class="flex items-center gap-2.5">
                            <span class="w-7 h-7 rounded-lg bg-amber-50 text-amber-700 flex items-center justify-center font-bold text-xs shrink-0">
                                #${data.histories.length - idx}
                            </span>
                            <div>
                                <div class="text-xs font-bold text-neutral-800 flex items-center gap-2">
                                    <span>${h.created_at}</span>
                                    <span class="text-[11px] text-neutral-400 font-normal">(${h.diff})</span>
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold ${h.action === 'created' ? 'bg-blue-50 text-blue-700 border border-blue-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200'}">
                                        ${h.action === 'created' ? 'Tạo mới' : 'Cập nhật'}
                                    </span>
                                </div>
                                <div class="text-[11px] text-neutral-500 mt-0.5">
                                    Thực hiện bởi: <strong class="text-neutral-700">${h.user_name}</strong>
                                </div>
                            </div>
                        </div>
                        <div>${mapsHtml}</div>
                    </div>

                    ${h.note ? `<div class="bg-amber-50/80 border border-amber-200 text-amber-900 rounded-lg p-2 text-xs mb-2"><strong>Ghi chú:</strong> ${h.note}</div>` : ''}
                    ${changesHtml}
                    ${h.summary && !changesHtml ? `<div class="text-xs text-neutral-600 italic mb-2">${h.summary}</div>` : ''}
                    ${photosHtml}
                `;
                timeline.appendChild(item);
            });
        })
        .catch(err => {
            loading.classList.add('hidden');
            empty.classList.remove('hidden');
            empty.innerHTML = `<div class="text-danger-500 text-xs font-semibold">Lỗi khi tải lịch sử: ${err.message}</div>`;
        });
}

document.addEventListener('DOMContentLoaded', function () {
    if (typeof TomSelect !== 'undefined') {
        const apmEl = document.getElementById('apm-order');
        if (apmEl && !apmEl.tomselect) {
            apmOrderTomSelect = new TomSelect(apmEl, {
                placeholder: '🔍 Gõ tìm theo mã đơn hàng...',
                allowEmptyOption: true,
                dropdownParent: 'body',
                plugins: ['clear_button'],
                maxOptions: null
            });
        }

        const epmEl = document.getElementById('epm-order');
        if (epmEl && !epmEl.tomselect) {
            epmOrderTomSelect = new TomSelect(epmEl, {
                placeholder: '🔍 Gõ tìm theo mã đơn hàng...',
                allowEmptyOption: true,
                dropdownParent: 'body',
                plugins: ['clear_button'],
                maxOptions: null
            });
        }

        const aamEl = document.getElementById('aam-order');
        if (aamEl && !aamEl.tomselect) {
            aamOrderTomSelect = new TomSelect(aamEl, {
                placeholder: '🔍 Gõ tìm theo mã đơn hàng...',
                allowEmptyOption: true,
                dropdownParent: 'body',
                plugins: ['clear_button'],
                maxOptions: null
            });
        }
    }
});

function showCustomerLedgerToast(message, type = 'success') {
    const toast = document.getElementById('customer-ledger-toast');
    if (!toast) return;
    let cls = 'bg-emerald-50 text-emerald-700 border-emerald-200';
    if (type === 'warning') cls = 'bg-amber-50 text-amber-800 border-amber-200';
    if (type === 'error') cls = 'bg-rose-50 text-rose-700 border-rose-200';
    toast.className = `mx-4 mt-3 rounded-xl px-4 py-2.5 text-xs font-semibold border ${cls}`;
    toast.innerHTML = message;
    toast.classList.remove('hidden');
    clearTimeout(window._ledgerToastTimer);
    window._ledgerToastTimer = setTimeout(() => toast.classList.add('hidden'), 6000);
}

async function ensureCustomerHtml2CanvasLoaded() {
    if (window.html2canvas) return window.html2canvas;
    return new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = 'https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js';
        script.onload = () => resolve(window.html2canvas);
        script.onerror = () => reject(new Error('Không thể tải thư viện html2canvas'));
        document.head.appendChild(script);
    });
}

async function getCustomerLedgerImageBlob() {
    const captureEl = document.getElementById('customer-ledger-capture-area');
    if (!captureEl) throw new Error('Không tìm thấy bảng công nợ để chụp ảnh.');

    await ensureCustomerHtml2CanvasLoaded();
    if (document.fonts && document.fonts.ready) {
        await document.fonts.ready;
    }

    const clone = captureEl.cloneNode(true);
    clone.id = 'customer-ledger-capture-clone';

    clone.querySelectorAll('.ledger-no-capture').forEach(el => el.remove());

    const origIcons = captureEl.querySelectorAll('iconify-icon');
    const cloneIcons = clone.querySelectorAll('iconify-icon');
    origIcons.forEach((orig, idx) => {
        const cloneIcon = cloneIcons[idx];
        if (!cloneIcon || !cloneIcon.isConnected) return;
        const svg = orig.shadowRoot ? orig.shadowRoot.querySelector('svg') : orig.querySelector('svg');
        if (svg) {
            const svgClone = svg.cloneNode(true);
            const computed = window.getComputedStyle(orig);
            svgClone.style.width = computed.fontSize || '1em';
            svgClone.style.height = computed.fontSize || '1em';
            svgClone.style.display = 'inline-block';
            svgClone.style.verticalAlign = '-0.125em';
            cloneIcon.replaceWith(svgClone);
        }
    });

    clone.querySelectorAll('.overflow-x-auto, .overflow-y-auto, .overflow-hidden').forEach(el => {
        el.style.overflow = 'visible';
        el.style.width = '100%';
        el.style.maxWidth = 'none';
    });

    const wrapper = document.createElement('div');
    wrapper.id = 'customer-ledger-export-wrapper';
    wrapper.style.position = 'fixed';
    wrapper.style.top = '0';
    wrapper.style.left = '0';
    wrapper.style.width = 'max-content';
    wrapper.style.minWidth = '1050px';
    wrapper.style.zIndex = '-9999';
    wrapper.style.pointerEvents = 'none';
    wrapper.style.background = '#ffffff';
    wrapper.style.overflow = 'visible';

    clone.style.width = '1050px';
    clone.style.minWidth = '1050px';
    clone.style.maxWidth = 'none';
    clone.style.margin = '0';

    wrapper.appendChild(clone);
    document.body.appendChild(wrapper);

    await new Promise(r => setTimeout(r, 60));
    let maxWidth = Math.max(captureEl.offsetWidth || 0, clone.scrollWidth || 0, 1050);
    clone.querySelectorAll('table').forEach(tbl => {
        maxWidth = Math.max(maxWidth, (tbl.scrollWidth || 0) + 16);
    });
    const finalWidth = Math.ceil(maxWidth);
    wrapper.style.width = finalWidth + 'px';
    clone.style.width = finalWidth + 'px';
    clone.style.minWidth = finalWidth + 'px';

    await new Promise(r => setTimeout(r, 120));

    try {
        const canvas = await html2canvas(clone, {
            scale: 2,
            width: finalWidth,
            windowWidth: Math.max(finalWidth, document.documentElement.clientWidth || finalWidth),
            useCORS: true,
            allowTaint: true,
            backgroundColor: '#ffffff',
            logging: false,
            scrollX: 0,
            scrollY: 0,
            x: 0,
            y: 0,
        });
        wrapper.remove();

        return new Promise((resolve, reject) => {
            canvas.toBlob((blob) => {
                if (blob) resolve(blob);
                else reject(new Error('Không thể tạo ảnh PNG công nợ'));
            }, 'image/png');
        });
    } catch (err) {
        if (wrapper && wrapper.parentNode) wrapper.remove();
        throw err;
    }
}

function downloadLedgerBlob(blob, fileName) {
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = fileName;
    document.body.appendChild(a);
    a.click();
    setTimeout(() => {
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
    }, 100);
}

async function copyCustomerLedgerImage() {
    const btn = document.getElementById('btn-copy-ledger-zalo');
    const origHtml = btn ? btn.innerHTML : '';
    const fileLabel = @json(($customer->customer_code ?: 'KH_' . $customer->id) . '_' . $ledgerStatement['month_title']);
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<iconify-icon icon="lucide:loader-2" class="text-sm animate-spin"></iconify-icon> <span>Đang chụp ảnh...</span>';
    }

    try {
        const blob = await getCustomerLedgerImageBlob();
        if (navigator.clipboard && window.ClipboardItem) {
            await navigator.clipboard.write([
                new ClipboardItem({ 'image/png': blob })
            ]);
            showCustomerLedgerToast('Đã sao chép ảnh bảng công nợ vào bộ nhớ tạm! Bạn chỉ cần mở khung chat Zalo và bấm <strong>Ctrl + V</strong> để gửi cho khách.');
        } else {
            downloadLedgerBlob(blob, `CongNo_${fileLabel}.png`);
            showCustomerLedgerToast('Trình duyệt không hỗ trợ copy ảnh trực tiếp, hệ thống đã tự tải ảnh về máy.', 'warning');
        }
    } catch (err) {
        try {
            const blob = await getCustomerLedgerImageBlob();
            downloadLedgerBlob(blob, `CongNo_${fileLabel}.png`);
            showCustomerLedgerToast('Không thể copy trực tiếp do bảo mật trình duyệt, đã tự động tải ảnh PNG về máy.', 'warning');
        } catch (err2) {
            showCustomerLedgerToast('Lỗi khi chụp ảnh bảng công nợ: ' + (err.message || 'Không xác định'), 'error');
        }
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
    }
}

async function downloadCustomerLedgerImage() {
    const fileLabel = @json(($customer->customer_code ?: 'KH_' . $customer->id) . '_' . $ledgerStatement['month_title']);
    try {
        const blob = await getCustomerLedgerImageBlob();
        downloadLedgerBlob(blob, `CongNo_${fileLabel}.png`);
        showCustomerLedgerToast('Đã tải ảnh PNG bảng công nợ thành công.');
    } catch (err) {
        showCustomerLedgerToast('Không thể tải ảnh: ' + (err.message || 'Không xác định'), 'error');
    }
}
</script>

{{-- Modal Lọc nâng cao Sổ chi tiết Đơn hàng & Thanh toán --}}
<x-modal name="ledger-filter-modal" maxWidth="2xl">
    @php
        $modalLedgerPreset = request('date_preset', '');
        $modalLedgerStart = $ledgerStartDateVal;
        $modalLedgerEnd = $ledgerEndDateVal;

        if ($modalLedgerPreset === '') {
            if (!empty($hasLedgerDateRange)) {
                $todayDateStr = now()->format('Y-m-d');
                $sevenDaysStr = now()->subDays(6)->format('Y-m-d');
                if ($ledgerStartDateVal === $todayDateStr && $ledgerEndDateVal === $todayDateStr) {
                    $modalLedgerPreset = 'today';
                } elseif ($ledgerStartDateVal === $sevenDaysStr && $ledgerEndDateVal === $todayDateStr) {
                    $modalLedgerPreset = '7_days';
                } else {
                    $modalLedgerPreset = 'custom';
                }
            } elseif ($selMonth === 'all') {
                $modalLedgerPreset = 'all';
                $modalLedgerStart = '';
                $modalLedgerEnd = '';
            } elseif ($selMonth !== '' && $selMonth !== 'custom') {
                try {
                    $mCarbon = \Carbon\Carbon::parse($selMonth . '-01');
                    $modalLedgerStart = $mCarbon->copy()->startOfMonth()->toDateString();
                    $modalLedgerEnd = $mCarbon->copy()->endOfMonth()->toDateString();
                    $modalLedgerPreset = ($selMonth === $curMonthYm)
                        ? 'this_month'
                        : (($selMonth === $prevMonthYm) ? 'last_month' : 'custom');
                } catch (\Throwable $th) {
                    $modalLedgerPreset = 'this_month';
                }
            } else {
                $modalLedgerPreset = 'this_month';
            }
        }
    @endphp
    <div class="px-6 py-4 border-b border-neutral-200 flex items-center justify-between bg-neutral-50/70">
        <div class="flex items-center gap-2.5">
            <span class="w-8 h-8 rounded-lg bg-primary-50 text-primary-600 border border-primary-200 flex items-center justify-center">
                <iconify-icon icon="solar:filter-bold-duotone" class="text-lg"></iconify-icon>
            </span>
            <div>
                <h5 class="font-bold text-base text-neutral-800 m-0">Lọc nâng cao Sổ công nợ &amp; Đơn hàng</h5>
                <p class="text-[11px] text-neutral-500 m-0">Lọc theo kỳ hoặc khoảng ngày tùy chỉnh (Từ ngày → Đến ngày), trạng thái, loại đơn và nguồn đơn</p>
            </div>
        </div>
        <button type="button" onclick="closeModal('ledger-filter-modal')" class="text-secondary-light hover:text-neutral-700 text-xl leading-none">&times;</button>
    </div>

    <form id="customerLedgerFilterForm" action="{{ route('customers.show', $customer) }}" method="GET">
        <input type="hidden" name="tab" value="orders">

        <div class="p-6 space-y-5 max-h-[75vh] overflow-y-auto">
            {{-- Nhóm 1: Thời gian công nợ --}}
            <div class="space-y-3">
                <div class="text-xs font-bold uppercase tracking-wider text-primary-700 flex items-center gap-1.5 border-b border-neutral-100 pb-1.5">
                    <iconify-icon icon="lucide:calendar-range" class="text-sm"></iconify-icon>
                    <span>1. Thời gian công nợ</span>
                </div>

                <x-date-filter
                    :preset="$modalLedgerPreset"
                    :startDate="$modalLedgerStart"
                    :endDate="$modalLedgerEnd"
                    :standalone="false"
                    formId="customerLedgerFilterForm"
                    prefix="cust_ledger_df"
                    :showAll="true"
                    class="w-full"
                />
                <p class="text-[11px] text-neutral-500 m-0">
                    Khi chọn <strong>Kỳ</strong> hoặc <strong>Từ → Đến</strong>, hệ thống tự động tính Dư nợ mang sang trước ngày bắt đầu và xuất Excel đúng theo khoảng ngày đã chọn.
                </p>
            </div>

            {{-- Nhóm 2: Tìm kiếm & Phân loại đơn --}}
            <div class="space-y-3">
                <div class="text-xs font-bold uppercase tracking-wider text-primary-700 flex items-center gap-1.5 border-b border-neutral-100 pb-1.5">
                    <iconify-icon icon="lucide:layers" class="text-sm"></iconify-icon>
                    <span>2. Tìm kiếm &amp; Phân loại đơn hàng</span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                    <div class="md:col-span-2">
                        <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Tìm kiếm (Mã đơn / Công trình / Ghi chú TT)</label>
                        <div class="relative">
                            <input type="text" name="search" value="{{ $ledgerSearchVal }}"
                                   placeholder="Nhập mã đơn, tên công trình, ghi chú thanh toán..."
                                   class="form-control rounded-lg text-xs pl-8">
                            <iconify-icon icon="lucide:search" class="absolute left-2.5 top-2.5 text-neutral-400 text-sm"></iconify-icon>
                        </div>
                    </div>

                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Trạng thái đơn</label>
                        <select name="status" class="form-select rounded-lg text-xs">
                            <option value="all" {{ $ledgerStatusVal === 'all' ? 'selected' : '' }}>-- Tất cả --</option>
                            @foreach($statusLabels as $sKey => $sVal)
                                <option value="{{ $sKey }}" {{ $ledgerStatusVal === $sKey ? 'selected' : '' }}>{{ $sVal }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Loại đơn</label>
                        <select name="filter_type" class="form-select rounded-lg text-xs">
                            <option value="">-- Tất cả --</option>
                            <option value="acrylic" {{ $ledgerTypeVal === 'acrylic' ? 'selected' : '' }}>Acrylic</option>
                            <option value="glass" {{ $ledgerTypeVal === 'glass' ? 'selected' : '' }}>Kính</option>
                            <option value="min_late" {{ $ledgerTypeVal === 'min_late' ? 'selected' : '' }}>Min-Late</option>
                            <option value="min_late_bm" {{ $ledgerTypeVal === 'min_late_bm' ? 'selected' : '' }}>Min-Late BM</option>
                            <option value="rework" {{ $ledgerTypeVal === 'rework' ? 'selected' : '' }}>Đơn sửa tấm</option>
                            <option value="Flywood" {{ $ledgerTypeVal === 'Flywood' ? 'selected' : '' }}>Flywood</option>
                            <option value="lic" {{ $ledgerTypeVal === 'lic' ? 'selected' : '' }}>Gia công lic</option>
                            <option value="service" {{ $ledgerTypeVal === 'service' ? 'selected' : '' }}>Dịch vụ &amp; Vật tư</option>
                        </select>
                    </div>

                    <div class="md:col-span-2">
                        <label class="form-label font-semibold text-xs text-neutral-600 mb-1 block">Nguồn / Tính chất đơn</label>
                        <select name="filter_relation_type" class="form-select rounded-lg text-xs">
                            <option value="">-- Tất cả --</option>
                            <option value="main" {{ $ledgerRelationVal === 'main' ? 'selected' : '' }}>Đơn chính (gốc)</option>
                            <option value="additional" {{ $ledgerRelationVal === 'additional' ? 'selected' : '' }}>Đơn bổ sung</option>
                            <option value="rework" {{ $ledgerRelationVal === 'rework' ? 'selected' : '' }}>Đơn sửa tấm</option>
                            <option value="warranty" {{ $ledgerRelationVal === 'warranty' ? 'selected' : '' }}>Đơn bảo hành</option>
                            <option value="returned" {{ $ledgerRelationVal === 'returned' ? 'selected' : '' }}>Đơn đã trả ván</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <div class="px-6 py-4 border-t border-neutral-200 flex items-center justify-between gap-3 bg-neutral-50/70">
            <button type="button" onclick="resetLedgerFilterModal()" class="btn bg-white hover:bg-neutral-100 text-neutral-600 border border-neutral-300 px-4 py-2 rounded-lg text-xs font-semibold">
                Đặt lại bộ lọc
            </button>
            <div class="flex items-center gap-2">
                <button type="button" onclick="closeModal('ledger-filter-modal')" class="btn btn-neutral px-4 py-2 rounded-lg text-xs font-semibold">Hủy</button>
                <button type="submit" class="btn btn-primary px-5 py-2 rounded-lg text-xs font-semibold flex items-center gap-1.5">
                    <iconify-icon icon="lucide:check" class="text-sm"></iconify-icon>
                    Áp dụng lọc
                </button>
            </div>
        </div>
    </form>
</x-modal>

<div id="order-preview-modal-container"></div>
<script>
function openOrderPreviewModal(orderId) {
    const container = document.getElementById('order-preview-modal-container');
    if (!container) return;

    const loadingEl = document.createElement('div');
    loadingEl.id = 'preview-order-loading-indicator';
    loadingEl.style.cssText = 'position:fixed; inset:0; z-index:99999999; display:flex; align-items:center; justify-content:center; background:rgba(0,0,0,0.45); backdrop-filter:blur(2px);';
    loadingEl.innerHTML = `
        <div class="bg-white rounded-2xl px-6 py-4 shadow-2xl flex items-center gap-3 border border-neutral-200">
            <iconify-icon icon="line-md:loading-loop" class="text-2xl text-emerald-600 animate-spin"></iconify-icon>
            <span class="text-xs font-bold text-neutral-800">Đang tải bản xem trước đơn hàng...</span>
        </div>
    `;
    document.body.appendChild(loadingEl);

    fetch(`/orders/${orderId}/preview`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(res => {
        if (!res.ok) throw new Error('Không thể tải bản xem trước đơn hàng');
        return res.text();
    })
    .then(html => {
        loadingEl.remove();

        const oldModal = document.getElementById('preview-order-modal');
        if (oldModal) oldModal.remove();

        container.innerHTML = html;

        const scripts = container.querySelectorAll('script');
        scripts.forEach(s => {
            const newScript = document.createElement('script');
            if (s.src) {
                newScript.src = s.src;
            } else {
                newScript.textContent = s.textContent;
            }
            document.body.appendChild(newScript);
        });

        if (typeof previewOrder === 'function') {
            previewOrder();
        } else {
            const m = document.getElementById('preview-order-modal');
            if (m) {
                m.style.display = 'flex';
                document.body.style.overflow = 'hidden';
            }
        }
    })
    .catch(err => {
        loadingEl.remove();
        alert(err.message || 'Lỗi khi tải bản xem trước');
    });
}
</script>

<style>
select.tomselected {
    display: none !important;
}
.ts-wrapper.form-select {
    padding: 0 !important;
    border: none !important;
    background-image: none !important;
}
.ts-dropdown,
body > .ts-dropdown {
    z-index: 10000050 !important;
}
</style>
@endpush

@endsection
