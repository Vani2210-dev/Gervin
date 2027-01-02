<style>
    .sidebar-logo .logo-text {
        display: flex;
    }
    .sidebar.active .sidebar-logo .logo-text {
        display: none;
    }
    .sidebar.active:hover .sidebar-logo .logo-text {
        display: flex;
    }
    .sidebar-menu li.dropdown.open > a .menu-icon,
    .sidebar-menu li.dropdown.dropdown-open > a .menu-icon,
    .sidebar-menu li.active-page > a .menu-icon,
    .sidebar-menu li > a.active-page .menu-icon {
        color: #ffffff !important;
    }
</style>
<aside class="sidebar active">
    <button type="button" class="sidebar-close-btn !mt-4">
        <iconify-icon icon="radix-icons:cross-2"></iconify-icon>
    </button>
    <div>
        <a href="{{ route('index') }}" class="sidebar-logo flex items-center gap-3">
            <img src="{{ asset('logo.png') }}" alt="site logo" class="light-logo">
            <img src="{{ asset('logo.png') }}" alt="site logo" class="dark-logo">
            <img src="{{ asset('logo.png') }}" alt="site logo" class="logo-icon">
            <div class="logo-text flex flex-col">
                <span class="font-bold text-base leading-tight text-neutral-800 dark:text-neutral-200 whitespace-nowrap">GERVIN WOOD</span>
                <span class="text-[10px] text-neutral-500 dark:text-neutral-400 whitespace-nowrap mt-0.5 uppercase tracking-wider">Quản lý nội bộ</span>
            </div>
        </a>
    </div>
    <div class="sidebar-menu-area">
        <ul class="sidebar-menu" id="sidebar-menu">
            <li>
                <a href="{{ route('index') }}">
                    <iconify-icon icon="solar:home-smile-angle-outline" class="menu-icon" style="color: #2563eb;"></iconify-icon>
                    <span>Dashboard</span>
                </a>
            </li>
            <li>
                <a href="{{ route('ai.index') }}" class="{{ request()->routeIs('ai.*') ? 'active-page' : '' }}">
                    <iconify-icon icon="solar:magic-stick-3-bold-duotone" class="menu-icon" style="color: #9333ea;"></iconify-icon>
                    <span>Trợ lý AI</span>
                </a>
            </li>
            <li>
                <a href="{{ route('notifications.index') }}">
                    <iconify-icon icon="solar:bell-bing-bold-duotone" class="menu-icon" style="color: #f59e0b;"></iconify-icon>
                    <span>Thông báo</span>
                </a>
            </li>

            {{-- Nhóm Báo cáo (gộp 2 mục ít dùng) --}}
            @if(auth()->check() && (auth()->user()->can('view revenue report') || auth()->user()->can('view sequence') || auth()->user()->can('view order') || auth()->user()->hasRole('Admin')))
            <li class="dropdown {{ request()->routeIs('reports.revenue*', 'reports.collections*', 'orders.sequence*') ? 'dropdown-open active-page' : '' }}">
                <a href="javascript:void(0)">
                    <iconify-icon icon="solar:chart-2-bold-duotone" class="menu-icon" style="color: #0284c7;"></iconify-icon>
                    <span>Báo cáo</span>
                </a>
                <ul class="sidebar-submenu">
                    @if(auth()->user()->can('view revenue report') || auth()->user()->hasRole('Admin') || auth()->user()->can('view order'))
                    <li class="{{ request()->routeIs('reports.revenue*', 'reports.collections*') ? 'active-page' : '' }}">
                        <a href="{{ route('reports.revenue') }}"><i class="ri-circle-fill circle-icon text-primary-600 w-auto"></i> Báo cáo doanh thu</a>
                    </li>
                    @endif
                    @can('view sequence')
                    <li class="{{ request()->routeIs('orders.sequence*') ? 'active-page' : '' }}">
                        <a href="{{ route('orders.sequence') }}"><i class="ri-circle-fill circle-icon text-amber-500 w-auto"></i> Sắp xếp đơn hàng</a>
                    </li>
                    @endcan
                </ul>
            </li>
            @endif


            {{-- Nhóm Nghiệp vụ & Đơn hàng --}}
            @if(auth()->check() && (auth()->user()->can('view customer') || auth()->user()->can('view order') || auth()->user()->can('view revenue report') || auth()->user()->can('view accounting') || auth()->user()->can('view invoice') || auth()->user()->can('issue invoice') || auth()->user()->hasRole('Admin')))
            <li class="sidebar-menu-group-title">Kinh doanh & Đơn hàng</li>
            @endif

            @can('view customer')
            <li>
                <a href="{{ route('customers.index') }}">
                    <iconify-icon icon="mdi:account-group" class="menu-icon" style="color: #0d9488;"></iconify-icon>
                    <span>Khách hàng</span>
                </a>
            </li>
            <li>
                <a href="{{ route('market-groups.index') }}">
                    <iconify-icon icon="solar:users-group-two-rounded-bold-duotone" class="menu-icon" style="color: #6366f1;"></iconify-icon>
                    <span>Nhóm thị trường</span>
                </a>
            </li>
            @endcan

            @if(auth()->check() && (auth()->user()->can('view warehouse') || auth()->user()->can('view customer') || auth()->user()->hasRole('Admin')))
            <li>
                <a href="{{ route('suppliers.index') }}">
                    <iconify-icon icon="mdi:truck-delivery-outline" class="menu-icon" style="color: #ea580c;"></iconify-icon>
                    <span>Nhà cung cấp & Công nợ</span>
                </a>
            </li>
            @endif

            @if(auth()->check() && (auth()->user()->can('view accounting') || auth()->user()->can('view invoice') || auth()->user()->can('issue invoice') || auth()->user()->hasRole('Admin')))
            <li class="dropdown {{ request()->routeIs('accounting.*', 'invoices.*') ? 'dropdown-open active-page' : '' }}">
                <a href="javascript:void(0)">
                    <iconify-icon icon="solar:calculator-minimalistic-bold-duotone" class="menu-icon" style="color: #059669;"></iconify-icon>
                    <span>Kế toán</span>
                </a>
                <ul class="sidebar-submenu">
                    @can('view accounting')
                    <li class="{{ request()->routeIs('accounting.*') ? 'active-page' : '' }}">
                        <a href="{{ route('accounting.index') }}"><i class="ri-circle-fill circle-icon text-emerald-500 w-auto"></i> Giao dịch</a>
                    </li>
                    @endcan
                    @canany(['view invoice', 'issue invoice'])
                    <li class="{{ request()->routeIs('invoices.index', 'invoices.prepare') ? 'active-page' : '' }}">
                        <a href="{{ route('invoices.index') }}"><i class="ri-circle-fill circle-icon text-indigo-500 w-auto"></i> Hóa đơn điện tử</a>
                    </li>
                    <li class="{{ request()->routeIs('invoices.tax-products.*') ? 'active-page' : '' }}">
                        <a href="{{ route('invoices.tax-products.index') }}"><i class="ri-circle-fill circle-icon text-amber-500 w-auto"></i> Hàng hóa thuế</a>
                    </li>
                    @endcanany
                </ul>
            </li>
            @endif

            @can('view order')
            <li>
                <a href="{{ route('orders.index') }}">
                    <iconify-icon icon="mdi:clipboard-text-outline" class="menu-icon" style="color: #3b82f6;"></iconify-icon>
                    <span>Quản lý Đơn hàng</span>
                </a>
            </li>
            @endcan

            {{-- Nhóm Sản xuất & Vận hành --}}
            @if(auth()->user()->can('view sequence') || auth()->user()->can('view pressing') || auth()->user()->can('view cnc') || auth()->user()->can('view edge banding') || auth()->user()->can('view finishing') || auth()->user()->can('view qc') || auth()->user()->can('view packing') || auth()->user()->can('view dispatch') || auth()->user()->can('view delivery') || auth()->user()->can('view qr device') || auth()->user()->hasRole('Admin'))
            <li class="sidebar-menu-group-title">Sản xuất & Vận hành</li>
            @endif

            @can('view pressing')
            <li>
                <a href="{{ route('processes.pressing') }}">
                    <iconify-icon icon="lucide:monitor" class="menu-icon" style="color: #0ea5e9;"></iconify-icon>
                    <span>Ép ván</span>
                </a>
            </li>
            <li class="{{ request()->routeIs('processes.plate-export') ? 'active-page' : '' }}">
                <a href="{{ route('processes.plate-export') }}">
                    <iconify-icon icon="lucide:qr-code" class="menu-icon" style="color: #06b6d4;"></iconify-icon>
                    <span>Xuất tấm</span>
                </a>
            </li>
            @endcan

            @can('view cnc')
            <li class="{{ request()->routeIs('processes.cnc-don', 'processes.cnc') ? 'active-page' : '' }}">
                <a href="{{ route('processes.cnc-don') }}">
                    <iconify-icon icon="lucide:scissors" class="menu-icon" style="color: #7c3aed;"></iconify-icon>
                    <span>Cắt CNC Đơn</span>
                </a>
            </li>
            <li class="{{ request()->routeIs('processes.cnc-doi') ? 'active-page' : '' }}">
                <a href="{{ route('processes.cnc-doi') }}">
                    <iconify-icon icon="lucide:scissors" class="menu-icon" style="color: #a855f7;"></iconify-icon>
                    <span>Cắt CNC Đôi</span>
                </a>
            </li>
            @endcan

            @can('view edge banding')
            <li>
                <a href="{{ route('processes.edge-banding') }}">
                    <iconify-icon icon="lucide:layers" class="menu-icon" style="color: #d97706;"></iconify-icon>
                    <span>Dán cạnh</span>
                </a>
            </li>
            @endcan

            @can('view finishing')
            <li>
                <a href="{{ route('processes.finishing') }}">
                    <iconify-icon icon="lucide:brush" class="menu-icon" style="color: #ec4899;"></iconify-icon>
                    <span>Làm đẹp</span>
                </a>
            </li>
            @endcan

            @can('view qc')
            <li>
                <a href="{{ route('processes.qc') }}">
                    <iconify-icon icon="lucide:check-circle" class="menu-icon" style="color: #16a34a;"></iconify-icon>
                    <span>Kiểm soát (QC)</span>
                </a>
            </li>
            @endcan

            @can('view packing')
            <li>
                <a href="{{ route('processes.packing') }}">
                    <iconify-icon icon="lucide:package" class="menu-icon" style="color: #f97316;"></iconify-icon>
                    <span>Đóng gói</span>
                </a>
            </li>
            @endcan

            @if(auth()->user()->can('view dispatch') || auth()->user()->can('view delivery'))
            <li class="{{ request()->routeIs('processes.dispatch') || request()->routeIs('processes.delivery') ? 'active-page' : '' }}">
                <a href="{{ route('processes.dispatch') }}">
                    <iconify-icon icon="lucide:check-circle-2" class="menu-icon" style="color: #10b981;"></iconify-icon>
                    <span>Nhận hàng</span>
                </a>
            </li>
            @endif

            <li>
                <a href="{{ route('vehicles.index') }}">
                    <iconify-icon icon="solar:wallet-money-bold-duotone" class="menu-icon" style="color: #ca8a04;"></iconify-icon>
                    <span>Sổ chi phí (Tiền xe)</span>
                </a>
            </li>

            @if(auth()->user()->can('view qr device') || auth()->user()->hasRole('Admin'))
            <li>
                <a href="{{ route('processes.qr-scans') }}">
                    <iconify-icon icon="lucide:qr-code" class="menu-icon" style="color: #4f46e5;"></iconify-icon>
                    <span>Thiết bị quét QR</span>
                </a>
            </li>
            @endif

            @if(auth()->user()->can('view order') || auth()->user()->hasRole('Admin'))
            <li>
                <a href="{{ route('qrcode.index') }}">
                    <iconify-icon icon="solar:qr-code-bold-duotone" class="menu-icon" style="color: #0891b2;"></iconify-icon>
                    <span>Tạo mã QR</span>
                </a>
            </li>
            @endif

            @php
                $sidebarPendingQrDamageCount = \Illuminate\Support\Facades\Schema::hasTable('qr_damage_reports')
                    ? \App\Models\QrDamageReport::where('status', 'pending')->count()
                    : 0;
            @endphp
            @if(auth()->user()->can('view sequence') || auth()->user()->can('view pressing') || auth()->user()->can('view cnc') || auth()->user()->can('view edge banding') || auth()->user()->can('view finishing') || auth()->user()->can('view qc') || auth()->user()->can('view packing') || auth()->user()->can('view dispatch') || auth()->user()->can('view delivery') || auth()->user()->can('view order') || auth()->user()->hasRole('Admin'))
            <li class="{{ request()->routeIs('processes.qr-reports.*') ? 'active-page' : '' }}">
                <a href="{{ route('processes.qr-reports.index') }}">
                    <iconify-icon icon="lucide:camera" class="menu-icon text-rose-500"></iconify-icon>
                    <span class="flex items-center justify-between gap-2 w-full">
                        <span>Báo cáo QR rách</span>
                        <span data-role="qr-damage-pending-badge"
                            class="{{ $sidebarPendingQrDamageCount > 0 ? '' : 'hidden' }} px-1.5 py-0.5 rounded-full bg-rose-600 text-white text-[10px] font-bold leading-none">
                            {{ $sidebarPendingQrDamageCount }}
                        </span>
                    </span>
                </a>
            </li>
            @endif

            {{-- Nhóm Kho & Bảng giá --}}
            @if(auth()->user()->can('view warehouse') || auth()->user()->can('view dc stock') || auth()->user()->can('view supply') || auth()->user()->hasRole('Admin'))
            <li class="sidebar-menu-group-title">Kho & Bảng giá</li>

            <li class="dropdown">
                <a href="javascript:void(0)">
                    <iconify-icon icon="mingcute:storage-line" class="menu-icon" style="color: #0284c7;"></iconify-icon>
                    <span>Quản lý kho & Bảng giá</span>
                </a>
                <ul class="sidebar-submenu">
                    @can('view warehouse')
                    <li>
                        <a href="{{ route('inventory.workflow') }}"><i class="ri-circle-fill circle-icon text-amber-500 w-auto"></i> Sơ đồ Quy trình Kho</a>
                    </li>
                    <li>
                        <a href="{{ route('inventory.index') }}"><i class="ri-circle-fill circle-icon text-primary-600 w-auto"></i> Tồn kho & Vật tư</a>
                    </li>
                    <li>
                        <a href="{{ route('inventory.transfers.index') }}"><i class="ri-circle-fill circle-icon text-purple-600 w-auto"></i> Chuyển kho nội bộ</a>
                    </li>
                    @endcan

                    @can('view dc stock')
                    <li>
                        <a href="{{ route('dc-stocks.index') }}"><i class="ri-circle-fill circle-icon text-orange-500 w-auto"></i> Kho DC (Tấm dư)</a>
                    </li>
                    @endcan

                    @can('view supply')
                    <li>
                        <a href="{{ route('wood_boards.index') }}"><i class="ri-circle-fill circle-icon text-info-600 w-auto"></i> Bảng giá tấm</a>
                    </li>
                    <li>
                        <a href="{{ route('glass_prices.index') }}"><i class="ri-circle-fill circle-icon text-emerald-500 w-auto"></i> Bảng giá kính</a>
                    </li>
                    <li>
                        <a href="{{ route('minlate_prices.index') }}"><i class="ri-circle-fill circle-icon text-orange-400 w-auto"></i> Bảng giá dịch vụ Min-late</a>
                    </li>
                    <li>
                        <a href="{{ route('cnc_templates.index') }}"><i class="ri-circle-fill circle-icon text-warning-600 w-auto"></i> Cấu hình CNC</a>
                    </li>
                    @endcan
                </ul>
            </li>
            @endif

            {{-- Nhóm Hệ thống & Quản trị --}}
            @if(auth()->user()->can('view media') || auth()->user()->can('view user') || auth()->user()->can('view role') || auth()->user()->hasRole('Admin'))
            <li class="sidebar-menu-group-title">Hệ thống</li>
            @endif

            @can('view media')
            <li>
                <a href="{{ route('media.index') }}">
                    <iconify-icon icon="solar:folder-cloud-outline" class="menu-icon" style="color: #2563eb;"></iconify-icon>
                    <span>Quản lý File</span>
                </a>
            </li>
            @endcan

            @can('view user')
            <li class="dropdown">
                <a href="javascript:void(0)">
                    <iconify-icon icon="flowbite:users-group-outline" class="menu-icon" style="color: #0d9488;"></iconify-icon>
                    <span>Người dùng</span>
                </a>
                <ul class="sidebar-submenu">
                    <li>
                        <a href="{{ route('users.index') }}"><i class="ri-circle-fill circle-icon text-primary-600 w-auto"></i> Danh sách người dùng</a>
                    </li>
                    <li>
                        <a href="{{ route('users.create') }}"><i class="ri-circle-fill circle-icon text-info-600 w-auto"></i> Thêm người dùng</a>
                    </li>
                    <li>
                        <a href="{{ route('viewProfile') }}"><i class="ri-circle-fill circle-icon text-danger-600 w-auto"></i> Xem hồ sơ</a>
                    </li>
                </ul>
            </li>
            @endcan

            @can('view role')
            <li>
                <a href="{{ route('roles.index') }}">
                    <iconify-icon icon="heroicons:shield-check" class="menu-icon" style="color: #e11d48;"></iconify-icon>
                    <span>Phân quyền</span>
                </a>
            </li>
            @endcan

            <!-- View UI -->
            @can('view ui')
            <li class="sidebar-menu-group-title">Giao diện mẫu (Demo)</li>

            <li>
                <a href="{{ route('email') }}">
                    <iconify-icon icon="mage:email" class="menu-icon"></iconify-icon>
                    <span>Email</span>
                </a>
            </li>
            <li>
                <a href="{{ route('chatMessage') }}">
                    <iconify-icon icon="bi:chat-dots" class="menu-icon"></iconify-icon>
                    <span>Trò chuyện</span>
                </a>
            </li>
            <li>
                <a href="{{ route('calendarMain') }}">
                    <iconify-icon icon="solar:calendar-outline" class="menu-icon"></iconify-icon>
                    <span>Lịch</span>
                </a>
            </li>
            <li>
                <a href="{{ route('kanban') }}">
                    <iconify-icon icon="material-symbols:map-outline" class="menu-icon"></iconify-icon>
                    <span>Kanban</span>
                </a>
            </li>
            <li class="dropdown">
                <a href="javascript:void(0)">
                    <iconify-icon icon="hugeicons:invoice-03" class="menu-icon"></iconify-icon>
                    <span>Hóa đơn</span>
                </a>
                <ul class="sidebar-submenu">
                    <li>
                        <a href="{{ route('invoiceList') }}"><i class="ri-circle-fill circle-icon text-primary-600 w-auto"></i> Danh sách</a>
                    </li>
                    <li>
                        <a href="{{ route('invoicePreview') }}"><i class="ri-circle-fill circle-icon text-warning-600 w-auto"></i> Xem trước</a>
                    </li>
                    <li>
                        <a href="{{ route('invoiceAdd') }}"><i class="ri-circle-fill circle-icon text-info-600 w-auto"></i> Thêm mới</a>
                    </li>
                    <li>
                        <a href="{{ route('invoiceEdit') }}"><i class="ri-circle-fill circle-icon text-danger-600 w-auto"></i> Chỉnh sửa</a>
                    </li>
                </ul>
            </li>
            <li class="dropdown">
                <a href="javascript:void(0)">
                    <iconify-icon icon="hugeicons:ai-brain-03" class="menu-icon"></iconify-icon>
                    <span>Ứng dụng AI</span>
                </a>
                <ul class="sidebar-submenu">
                    <li>
                        <a href="{{ route('textGenerator') }}"><i class="ri-circle-fill circle-icon text-primary-600 w-auto"></i> Tạo văn bản</a>
                    </li>
                    <li>
                        <a href="{{ route('codeGenerator') }}"><i class="ri-circle-fill circle-icon text-warning-600 w-auto"></i> Tạo mã</a>
                    </li>
                    <li>
                        <a href="{{ route('imageGenerator') }}"><i class="ri-circle-fill circle-icon text-info-600 w-auto"></i> Tạo ảnh</a>
                    </li>
                    <li>
                        <a href="{{ route('voiceGenerator') }}"><i class="ri-circle-fill circle-icon text-danger-600 w-auto"></i> Tạo giọng nói</a>
                    </li>
                    <li>
                        <a href="{{ route('videoGenerator') }}"><i class="ri-circle-fill circle-icon text-success-600 w-auto"></i> Tạo video</a>
                    </li>
                </ul>
            </li>

            <li class="dropdown">
                <a href="javascript:void(0)">
                    <iconify-icon icon="hugeicons:bitcoin-circle" class="menu-icon"></iconify-icon>
                    <span>Tiền mã hóa</span>
                </a>
                <ul class="sidebar-submenu">
                    <li>
                        <a href="{{ route('wallet') }}"><i class="ri-circle-fill circle-icon text-primary-600 w-auto"></i> Ví</a>
                    </li>
                </ul>
            </li>

            <li class="sidebar-menu-group-title">Thành phần UI</li>

            <li class="dropdown">
                <a href="javascript:void(0)">
                    <iconify-icon icon="solar:document-text-outline" class="menu-icon"></iconify-icon>
                    <span>Thành phần</span>
                </a>
                <ul class="sidebar-submenu">
                    <li>
                        <a href="{{ route('typography') }}"><i class="ri-circle-fill circle-icon text-primary-600 w-auto"></i> Typography</a>
                    </li>
                    <li>
                        <a href="{{ route('colors') }}"><i class="ri-circle-fill circle-icon text-warning-600 w-auto"></i> Màu sắc</a>
                    </li>
                    <li>
                        <a href="{{ route('button') }}"><i class="ri-circle-fill circle-icon text-success-600 w-auto"></i> Nút</a>
                    </li>
                    <li>
                        <a href="{{ route('dropdown') }}"><i class="ri-circle-fill circle-icon text-purple-600  w-auto"></i> Dropdown</a>
                    </li>
                    <li>
                        <a href="{{ route('alert') }}"><i class="ri-circle-fill circle-icon text-warning-600 w-auto"></i> Cảnh báo</a>
                    </li>
                    <li>
                        <a href="{{ route('card') }}"><i class="ri-circle-fill circle-icon text-danger-600 w-auto"></i> Thẻ</a>
                    </li>
                    <li>
                        <a href="{{ route('carousel') }}"><i class="ri-circle-fill circle-icon text-info-600 w-auto"></i> Carousel</a>
                    </li>
                    <li>
                        <a href="{{ route('avatar') }}"><i class="ri-circle-fill circle-icon text-success-600 w-auto"></i> Ảnh đại diện</a>
                    </li>
                    <li>
                        <a href="{{ route('progress') }}"><i class="ri-circle-fill circle-icon text-primary-600 w-auto"></i> Thanh tiến trình</a>
                    </li>
                    <li>
                        <a href="{{ route('tabs') }}"><i class="ri-circle-fill circle-icon text-warning-600 w-auto"></i> Tab & Accordion</a>
                    </li>
                    <li>
                        <a href="{{ route('pagination') }}"><i class="ri-circle-fill circle-icon text-danger-600 w-auto"></i> Phân trang</a>
                    </li>
                    <li>
                        <a href="{{ route('badges') }}"><i class="ri-circle-fill circle-icon text-info-600 w-auto"></i> Huy hiệu</a>
                    </li>
                    <li>
                        <a href="{{ route('tooltip') }}"><i class="ri-circle-fill circle-icon w-auto"></i> Tooltip & Popover</a>
                    </li>
                    <li>
                        <a href="{{ route('videos') }}"><i class="ri-circle-fill circle-icon text-cyan-600 w-auto"></i> Video</a>
                    </li>
                    <li>
                        <a href="{{ route('starRating') }}"><i class="ri-circle-fill circle-icon text-[#7f27ff] w-auto"></i> Đánh giá sao</a>
                    </li>
                    <li>
                        <a href="{{ route('tags') }}"><i class="ri-circle-fill circle-icon text-[#8252e9] w-auto"></i> Thẻ</a>
                    </li>
                    <li>
                        <a href="{{ route('list') }}"><i class="ri-circle-fill circle-icon text-[#e30a0a] w-auto"></i> Danh sách</a>
                    </li>
                    <li>
                        <a href="{{ route('calendar') }}"><i class="ri-circle-fill circle-icon text-yellow-400 w-auto"></i> Lịch</a>
                    </li>
                    <li>
                        <a href="{{ route('radio') }}"><i class="ri-circle-fill circle-icon text-orange-500 w-auto"></i> Radio</a>
                    </li>
                    <li>
                        <a href="{{ route('switch') }}"><i class="ri-circle-fill circle-icon text-pink-600 w-auto"></i> Công tắc</a>
                    </li>
                    <li>
                        <a href="{{ route('imageUpload') }}"><i class="ri-circle-fill circle-icon text-primary-600 w-auto"></i> Tải lên</a>
                    </li>
                </ul>
            </li>
            <li class="dropdown">
                <a href="javascript:void(0)">
                    <iconify-icon icon="heroicons:document" class="menu-icon"></iconify-icon>
                    <span>Form</span>
                </a>
                <ul class="sidebar-submenu">
                    <li>
                        <a href="{{ route('form') }}"><i class="ri-circle-fill circle-icon text-primary-600 w-auto"></i> Form nhập liệu</a>
                    </li>
                    <li>
                        <a href="{{ route('formLayout') }}"><i class="ri-circle-fill circle-icon text-warning-600 w-auto"></i> Bố cục form</a>
                    </li>
                    <li>
                        <a href="{{ route('formValidation') }}"><i class="ri-circle-fill circle-icon text-success-600 w-auto"></i> Xác thực form</a>
                    </li>
                    <li>
                        <a href="{{ route('wizard') }}"><i class="ri-circle-fill circle-icon text-danger-600 w-auto"></i> Form nhiều bước</a>
                    </li>
                </ul>
            </li>
            <li class="dropdown">
                <a href="javascript:void(0)">
                    <iconify-icon icon="mingcute:storage-line" class="menu-icon"></iconify-icon>
                    <span>Bảng</span>
                </a>
                <ul class="sidebar-submenu">
                    <li>
                        <a href="{{ route('tableBasic') }}"><i class="ri-circle-fill circle-icon text-primary-600 w-auto"></i> Bảng cơ bản</a>
                    </li>
                    <li>
                        <a href="{{ route('tableData') }}"><i class="ri-circle-fill circle-icon text-warning-600 w-auto"></i> Bảng dữ liệu</a>
                    </li>
                </ul>
            </li>
            <li class="dropdown">
                <a href="javascript:void(0)">
                    <iconify-icon icon="solar:pie-chart-outline" class="menu-icon"></iconify-icon>
                    <span>Biểu đồ</span>
                </a>
                <ul class="sidebar-submenu">
                    <li>
                        <a href="{{ route('lineChart') }}"><i class="ri-circle-fill circle-icon text-danger-600 w-auto"></i> Biểu đồ đường</a>
                    </li>
                    <li>
                        <a href="{{ route('columnChart') }}"><i class="ri-circle-fill circle-icon text-warning-600 w-auto"></i> Biểu đồ cột</a>
                    </li>
                    <li>
                        <a href="{{ route('pieChart') }}"><i class="ri-circle-fill circle-icon text-success-600 w-auto"></i> Biểu đồ tròn</a>
                    </li>
                </ul>
            </li>
            <li>
                <a href="{{ route('widgets') }}">
                    <iconify-icon icon="fe:vector" class="menu-icon"></iconify-icon>
                    <span>Widgets</span>
                </a>
            </li>

            <li class="dropdown">
                <a href="javascript:void(0)">
                    <iconify-icon icon="simple-line-icons:vector" class="menu-icon"></iconify-icon>
                    <span>Xác thực</span>
                </a>
                <ul class="sidebar-submenu">
                    <li>
                        <a href="{{ route('signin') }}"><i class="ri-circle-fill circle-icon text-primary-600 w-auto"></i> Đăng nhập</a>
                    </li>
                    <li>
                        <a href="{{ route('signup') }}"><i class="ri-circle-fill circle-icon text-warning-600 w-auto"></i> Đăng ký</a>
                    </li>
                    <li>
                        <a href="{{ route('forgotPassword') }}"><i class="ri-circle-fill circle-icon text-info-600 w-auto"></i> Quên mật khẩu</a>
                    </li>
                </ul>
            </li>
            <li>
                <a href="{{ route('gallery') }}">
                    <iconify-icon icon="solar:gallery-wide-linear" class="menu-icon"></iconify-icon>
                    <span>Thư viện</span>
                </a>
            </li>
            <li>
                <a href="{{ route('pricing') }}">
                    <iconify-icon icon="hugeicons:money-send-square" class="menu-icon"></iconify-icon>
                    <span>Bảng giá</span>
                </a>
            </li>
            <li>
                <a href="{{ route('faq') }}">
                    <iconify-icon icon="mage:message-question-mark-round" class="menu-icon"></iconify-icon>
                    <span>Câu hỏi thường gặp</span>
                </a>
            </li>
            <li>
                <a href="{{ route('pageError') }}">
                    <iconify-icon icon="streamline:straight-face" class="menu-icon"></iconify-icon>
                    <span>404</span>
                </a>
            </li>
            <li>
                <a href="{{ route('termsCondition') }}">
                    <iconify-icon icon="octicon:info-24" class="menu-icon"></iconify-icon>
                    <span>Điều khoản & Điều kiện</span>
                </a>
            </li>
            <li class="dropdown">
                <a href="javascript:void(0)">
                    <iconify-icon icon="icon-park-outline:setting-two" class="menu-icon"></iconify-icon>
                    <span>Cài đặt</span>
                </a>
                <ul class="sidebar-submenu">
                    <li>
                        <a href="{{ route('company') }}"><i class="ri-circle-fill circle-icon text-primary-600 w-auto"></i> Công ty</a>
                    </li>
                    <li>
                        <a href="{{ route('notification') }}"><i class="ri-circle-fill circle-icon text-warning-600 w-auto"></i> Thông báo</a>
                    </li>
                    <li>
                        <a href="{{ route('notificationAlert') }}"><i class="ri-circle-fill circle-icon text-info-600 w-auto"></i> Cảnh báo thông báo</a>
                    </li>
                    <li>
                        <a href="{{ route('theme') }}"><i class="ri-circle-fill circle-icon text-danger-600 w-auto"></i> Giao diện</a>
                    </li>
                    <li>
                        <a href="{{ route('currencies') }}"><i class="ri-circle-fill circle-icon text-danger-600 w-auto"></i> Tiền tệ</a>
                    </li>
                    <li>
                        <a href="{{ route('language') }}"><i class="ri-circle-fill circle-icon text-danger-600 w-auto"></i> Ngôn ngữ</a>
                    </li>
                    <li>
                        <a href="{{ route('paymentGateway') }}"><i class="ri-circle-fill circle-icon text-danger-600 w-auto"></i> Cổng thanh toán</a>
                    </li>
                </ul>
            </li>
            @endcan
        </ul>
    </div>
</aside>