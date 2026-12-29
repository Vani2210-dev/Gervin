@extends('layout.layout')

@php
    $title = 'Kho DC';
    $subTitle = 'Quản lý tấm ván dư';
@endphp

@section('content')
<style>
    #stockTable th, #stockTable td { text-align: left !important; }
    .status-dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; flex-shrink: 0; }
    .status-available { background: #10b981; }
    .status-used      { background: #9ca3af; }
    .status-reserved  { background: #f59e0b; }
    datalist option { font-size: 13px; }
</style>

    <div class="-mt-4 mb-6">
        <p class="text-sm text-neutral-500 dark:text-neutral-400">Quản lý tấm ván thừa sau cắt CNC. Tra cứu nhanh theo mã hàng, kích thước và vị trí kho.</p>
    </div>

    {{-- Flash messages --}}
    @if(session('success'))
    <div class="mb-4 p-4 rounded-xl border border-success-200 bg-success-50 text-success-700 flex items-center justify-between text-xs font-semibold">
        <div class="flex items-center gap-2">
            <iconify-icon icon="lucide:check-circle" class="text-lg text-success-600"></iconify-icon>
            <span>{{ session('success') }}</span>
        </div>
        <button type="button" onclick="this.parentElement.remove()" class="text-neutral-400 hover:text-neutral-600 text-lg">&times;</button>
    </div>
    @endif

    @if(session('error'))
    <div class="mb-4 p-4 rounded-xl border border-danger-200 bg-danger-50 text-danger-700 flex items-center justify-between text-xs font-semibold">
        <div class="flex items-center gap-2">
            <iconify-icon icon="lucide:alert-circle" class="text-lg text-danger-600"></iconify-icon>
            <span>{{ session('error') }}</span>
        </div>
        <button type="button" onclick="this.parentElement.remove()" class="text-neutral-400 hover:text-neutral-600 text-lg">&times;</button>
    </div>
    @endif

    {{-- Stat Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
        <div class="card bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-700 rounded-xl shadow-sm p-5 flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-emerald-100 dark:bg-emerald-950/30 flex items-center justify-center">
                <iconify-icon icon="lucide:package-check" class="text-2xl text-emerald-600"></iconify-icon>
            </div>
            <div>
                <p class="text-xs font-semibold text-neutral-500 dark:text-neutral-400 uppercase tracking-wide">Còn hàng</p>
                <p class="text-2xl font-bold text-neutral-800 dark:text-neutral-100">{{ $totalAvailable }}</p>
            </div>
        </div>
        <div class="card bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-700 rounded-xl shadow-sm p-5 flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-amber-100 dark:bg-amber-950/30 flex items-center justify-center">
                <iconify-icon icon="lucide:bookmark" class="text-2xl text-amber-500"></iconify-icon>
            </div>
            <div>
                <p class="text-xs font-semibold text-neutral-500 dark:text-neutral-400 uppercase tracking-wide">Đã đặt</p>
                <p class="text-2xl font-bold text-neutral-800 dark:text-neutral-100">{{ $totalReserved }}</p>
            </div>
        </div>
        <div class="card bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-700 rounded-xl shadow-sm p-5 flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-neutral-100 dark:bg-neutral-800 flex items-center justify-center">
                <iconify-icon icon="lucide:archive" class="text-2xl text-neutral-500"></iconify-icon>
            </div>
            <div>
                <p class="text-xs font-semibold text-neutral-500 dark:text-neutral-400 uppercase tracking-wide">Đã dùng</p>
                <p class="text-2xl font-bold text-neutral-800 dark:text-neutral-100">{{ $totalUsed }}</p>
            </div>
        </div>
    </div>

    {{-- Main Table Card --}}
    <div class="card bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-700 rounded-xl shadow-sm overflow-hidden">
        {{-- Card Header --}}
        <div class="card-header border-b border-neutral-200 dark:border-neutral-800 py-3.5 px-6 flex flex-col gap-3 bg-white dark:bg-neutral-900/50">
            {{-- Tầng 1: Tiêu đề, Tìm kiếm, Phân loại & Các nút thao tác --}}
            <div class="flex items-center justify-between flex-wrap gap-3">
                <div class="flex items-center flex-wrap gap-2.5">
                    <h5 class="text-base font-bold text-neutral-800 dark:text-neutral-100 mb-0 flex items-center gap-2 mr-2">
                        <iconify-icon icon="lucide:layers" class="text-orange-500 text-lg"></iconify-icon>
                        Tấm ván dư — Kho DC
                    </h5>

                    {{-- Search & Filters --}}
                    <form method="GET" action="{{ route('dc-stocks.index') }}" class="flex items-center flex-wrap gap-2">
                        <input type="hidden" name="per_page" value="{{ $perPage }}">
                        <div class="relative w-40 md:w-48">
                            <span class="absolute top-1/2 -translate-y-1/2 text-neutral-400 pointer-events-none" style="left: 10px;">
                                <iconify-icon icon="solar:magnifer-linear" class="text-base"></iconify-icon>
                            </span>
                            <input type="text" name="search"
                                class="w-full pr-3 py-1.5 border border-neutral-300 dark:border-neutral-700 rounded-lg bg-neutral-50 dark:bg-neutral-800 text-neutral-800 dark:text-neutral-100 text-xs focus:outline-none focus:ring-2 focus:ring-orange-500"
                                style="padding-left: 32px;"
                                placeholder="Mã ván, màu, vị trí..." value="{{ $search }}">
                        </div>

                        {{-- Board Type filter --}}
                        @php
                            $dcFormatBoardType = static fn (?string $val): string => preg_replace('/\bACRYLIC\s+FOIL\b/iu', 'FOIL', trim((string) $val)) ?? trim((string) $val);
                        @endphp
                        <select name="board_type" onchange="this.form.submit()"
                                class="form-select form-select-sm w-auto border border-neutral-200 dark:border-neutral-700 rounded-lg py-1 px-2 text-xs bg-transparent dark:text-neutral-300">
                            <option value="">-- Tất cả loại ván --</option>
                            @foreach($boardTypes as $bt)
                                @php $btDisplayName = $dcFormatBoardType($bt->name); @endphp
                                <option value="{{ $btDisplayName }}" {{ (($boardType ?? '') === $btDisplayName || ($boardType ?? '') === $bt->name) ? 'selected' : '' }}>
                                    {{ $btDisplayName }}
                                </option>
                            @endforeach
                        </select>

                        {{-- Status filter --}}
                        <select name="status" onchange="this.form.submit()"
                                class="form-select form-select-sm w-auto border border-neutral-200 dark:border-neutral-700 rounded-lg py-1 px-2 text-xs bg-transparent dark:text-neutral-300">
                            <option value="">-- Tất cả trạng thái --</option>
                            <option value="available" {{ $status === 'available' ? 'selected' : '' }}>Còn hàng</option>
                            <option value="reserved"  {{ $status === 'reserved'  ? 'selected' : '' }}>Đã đặt</option>
                            <option value="used"      {{ $status === 'used'      ? 'selected' : '' }}>Đã dùng</option>
                        </select>
                    </form>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    @can('add dc stock')
                    {{-- Nút Dán từ Excel (Ctrl+V) giữ riêng bên ngoài --}}
                    <button type="button" onclick="openPasteModal()"
                        class="px-3.5 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-bold flex items-center gap-1.5 transition-all shadow-sm active:scale-95 cursor-pointer"
                        title="Dán nhanh nhiều dòng copy trực tiếp từ Excel (Ctrl+V)">
                        <iconify-icon icon="solar:clipboard-text-bold" class="text-base"></iconify-icon>
                        <span>Dán từ Excel</span>
                        <kbd class="hidden sm:inline-block px-1 py-0.2 bg-emerald-800/60 text-white/90 rounded text-[9px] font-mono font-normal">Ctrl+V</kbd>
                    </button>
                    @endcan

                    {{-- Dropdown Tiện ích gom toàn bộ các nút còn lại --}}
                    <div class="relative inline-block" id="dcUtilitiesWrap">
                        <div class="pointer-events-none opacity-0 absolute inset-0 overflow-hidden [&_*]:w-full [&_*]:h-full">
                            <x-table-column-toggle table-id="stockTable" />
                        </div>

                        <button type="button" id="btnDcUtilities" onclick="toggleDcUtilitiesDropdown(event)"
                            class="px-3.5 py-1.5 bg-white dark:bg-neutral-800 hover:bg-neutral-50 dark:hover:bg-neutral-700 text-neutral-700 dark:text-neutral-200 border border-neutral-300 dark:border-neutral-700 rounded-lg text-xs font-bold flex items-center gap-1.5 transition-all shadow-2xs cursor-pointer"
                            aria-haspopup="true" aria-expanded="false">
                            <iconify-icon icon="lucide:sliders-horizontal" class="text-base text-indigo-600"></iconify-icon>
                            <span>Tiện ích</span>
                            <iconify-icon icon="lucide:chevron-down" class="text-sm text-neutral-400"></iconify-icon>
                        </button>

                        <div id="dcUtilitiesDropdown"
                            class="hidden fixed w-60 bg-white dark:bg-neutral-900 border border-neutral-200 dark:border-neutral-700 rounded-xl shadow-2xl py-1.5 text-xs"
                            style="z-index: 99998;">
                            <button type="button" onclick="closeDcUtilitiesDropdown(); openAddModal();"
                                class="w-full px-3.5 py-2.5 text-left hover:bg-orange-50 dark:hover:bg-neutral-800 flex items-center justify-between gap-2 text-neutral-800 dark:text-neutral-100 font-semibold transition-colors cursor-pointer">
                                <span class="flex items-center gap-2.5">
                                    <iconify-icon icon="lucide:plus-circle" class="text-base text-orange-500 shrink-0"></iconify-icon>
                                    <span>Thêm tấm dư</span>
                                </span>
                                <kbd class="px-1.5 py-0.5 bg-neutral-100 dark:bg-neutral-800 text-neutral-500 rounded text-[10px] font-mono">Alt+N</kbd>
                            </button>

                            <a href="{{ route('dc-stocks.export', request()->query()) }}"
                                onclick="closeDcUtilitiesDropdown();"
                                class="w-full px-3.5 py-2.5 text-left hover:bg-emerald-50 dark:hover:bg-neutral-800 flex items-center gap-2.5 text-neutral-800 dark:text-neutral-100 font-semibold transition-colors">
                                <iconify-icon icon="solar:document-medicine-bold" class="text-base text-emerald-600 shrink-0"></iconify-icon>
                                <span>Xuất Excel</span>
                            </a>

                            @can('add dc stock')
                            <button type="button" onclick="closeDcUtilitiesDropdown(); openModal('importDcModal');"
                                class="w-full px-3.5 py-2.5 text-left hover:bg-sky-50 dark:hover:bg-neutral-800 flex items-center gap-2.5 text-neutral-800 dark:text-neutral-100 font-semibold transition-colors cursor-pointer">
                                <iconify-icon icon="solar:upload-track-2-bold" class="text-base text-sky-600 shrink-0"></iconify-icon>
                                <span>Nhập Excel</span>
                            </button>

                            <div class="my-1 border-t border-neutral-100 dark:border-neutral-800"></div>

                            <button type="button" onclick="confirmSyncWoodBoards()" id="btnSyncWoodBoards"
                                class="w-full px-3.5 py-2.5 text-left hover:bg-indigo-50 dark:hover:bg-neutral-800 flex items-center gap-2.5 text-neutral-800 dark:text-neutral-100 font-semibold transition-colors cursor-pointer">
                                <iconify-icon icon="lucide:refresh-cw" class="text-base text-indigo-600 shrink-0"></iconify-icon>
                                <span>Đồng bộ màu Bảng giá</span>
                            </button>

                            <button type="button" onclick="confirmNormalizeTypes()" id="btnNormalizeTypes"
                                class="w-full px-3.5 py-2.5 text-left hover:bg-purple-50 dark:hover:bg-neutral-800 flex items-center gap-2.5 text-neutral-800 dark:text-neutral-100 font-semibold transition-colors cursor-pointer">
                                <iconify-icon icon="solar:magic-stick-3-bold" class="text-base text-purple-600 shrink-0"></iconify-icon>
                                <span>Chuyển đổi đúng form</span>
                            </button>
                            @endcan

                            <div class="my-1 border-t border-neutral-100 dark:border-neutral-800"></div>

                            <button type="button" onclick="openDcColumnToggle(event)"
                                class="w-full px-3.5 py-2.5 text-left hover:bg-neutral-100 dark:hover:bg-neutral-800 flex items-center gap-2.5 text-neutral-800 dark:text-neutral-100 font-semibold transition-colors cursor-pointer">
                                <iconify-icon icon="lucide:columns-3" class="text-base text-neutral-500 shrink-0"></iconify-icon>
                                <span>Tùy chỉnh cột hiển thị</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Tầng 2: Bộ lọc thời gian & Hiển thị --}}
            <div class="flex items-center justify-between flex-wrap gap-2.5">
                <div class="flex items-center flex-wrap gap-2">
                    {{-- Bộ lọc ngày tháng chung --}}
                    <x-date-filter :action="route('dc-stocks.index')" />
                </div>

                {{-- Per page --}}
                <div class="flex items-center gap-2">
                    <span class="text-xs font-medium text-neutral-500 dark:text-neutral-400 mb-0">Hiển thị</span>
                    <form method="GET" action="{{ route('dc-stocks.index') }}" id="perPageForm">
                        <input type="hidden" name="search" value="{{ $search }}">
                        <input type="hidden" name="status" value="{{ $status }}">
                        <input type="hidden" name="board_type" value="{{ $boardType ?? '' }}">
                        <select name="per_page" class="form-select form-select-sm w-auto border border-neutral-200 dark:border-neutral-700 rounded-lg py-1 px-2 text-xs bg-transparent dark:text-neutral-300"
                            onchange="document.getElementById('perPageForm').submit()">
                            @foreach([15, 25, 50, 100] as $option)
                            <option value="{{ $option }}" {{ $perPage == $option ? 'selected' : '' }}>{{ $option }}</option>
                            @endforeach
                        </select>
                    </form>
                </div>
            </div>
        </div>

        {{-- Quick Filter Shortcut Pills Bar --}}
        <div class="px-6 py-2.5 bg-neutral-50/80 dark:bg-neutral-800/40 border-b border-neutral-200 dark:border-neutral-800 flex items-center justify-between flex-wrap gap-2 text-xs">
            <div class="flex items-center flex-wrap gap-1.5">
                <span class="text-neutral-500 dark:text-neutral-400 font-bold uppercase text-[11px] mr-1 flex items-center gap-1">
                    <iconify-icon icon="solar:filter-bold" class="text-orange-500"></iconify-icon> Lọc nhanh:
                </span>

                {{-- Tất cả --}}
                <a href="{{ route('dc-stocks.index', array_merge(request()->except(['board_type', 'status', 'page']))) }}"
                   class="px-2.5 py-1 rounded-lg font-bold transition-all text-xs flex items-center gap-1 {{ empty($boardType) && empty($status) ? 'bg-neutral-900 text-white dark:bg-white dark:text-neutral-900 shadow-sm' : 'bg-white dark:bg-neutral-800 text-neutral-600 dark:text-neutral-300 border border-neutral-200 dark:border-neutral-700 hover:border-neutral-400' }}">
                   Tất cả
                </a>

                {{-- MDF 1 Mặt --}}
                <a href="{{ route('dc-stocks.index', array_merge(request()->except(['board_type', 'page']), ['board_type' => ($standardTypes['mdf1']?->name ?? 'MDF 1 MẶT ACRYLIC')])) }}"
                   class="px-2.5 py-1 rounded-lg font-bold transition-all text-xs flex items-center gap-1 {{ (!empty($boardType) && str_contains(mb_strtoupper($boardType), 'MDF') && !str_contains(mb_strtoupper($boardType), '2')) ? 'bg-emerald-600 text-white shadow-sm' : 'bg-white dark:bg-neutral-800 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800/60 hover:bg-emerald-50' }}">
                   MDF 1 Mặt
                </a>

                {{-- MDF 2 Mặt --}}
                <a href="{{ route('dc-stocks.index', array_merge(request()->except(['board_type', 'page']), ['board_type' => ($standardTypes['mdf2']?->name ?? 'MDF 2 MẶT ACRYLIC')])) }}"
                   class="px-2.5 py-1 rounded-lg font-bold transition-all text-xs flex items-center gap-1 {{ (!empty($boardType) && str_contains(mb_strtoupper($boardType), 'MDF') && str_contains(mb_strtoupper($boardType), '2')) ? 'bg-purple-600 text-white shadow-sm' : 'bg-white dark:bg-neutral-800 text-purple-700 dark:text-purple-400 border border-purple-200 dark:border-purple-800/60 hover:bg-purple-50' }}">
                   MDF 2 Mặt
                </a>

                {{-- Cốt Nhựa PVC --}}
                <a href="{{ route('dc-stocks.index', array_merge(request()->except(['board_type', 'page']), ['board_type' => 'CỐT NHỰA PVC'])) }}"
                   class="px-2.5 py-1 rounded-lg font-bold transition-all text-xs flex items-center gap-1 {{ in_array(($boardType ?? ''), ['CỐT NHỰA PVC', 'CỐT NHỰA 1 MẶT ACRYLIC', 'CỐT NHỰA 2 MẶT ACRYLIC', 'PVC']) ? 'bg-amber-600 text-white shadow-sm' : 'bg-white dark:bg-neutral-800 text-amber-700 dark:text-amber-400 border border-amber-200 dark:border-amber-800/60 hover:bg-amber-50' }}">
                   Cốt Nhựa PVC
                </a>

                <span class="text-neutral-300 dark:text-neutral-700 mx-1">|</span>

                {{-- Còn hàng --}}
                <a href="{{ route('dc-stocks.index', array_merge(request()->except(['status', 'page']), ['status' => 'available'])) }}"
                   class="px-2.5 py-1 rounded-lg font-bold transition-all text-xs flex items-center gap-1.5 {{ $status === 'available' ? 'bg-emerald-600 text-white shadow-sm' : 'bg-white dark:bg-neutral-800 text-emerald-700 dark:text-emerald-400 border border-neutral-200 dark:border-neutral-700 hover:bg-emerald-50' }}">
                   <span class="w-2 h-2 rounded-full bg-emerald-500"></span> Còn hàng
                </a>

                {{-- Đã đặt --}}
                <a href="{{ route('dc-stocks.index', array_merge(request()->except(['status', 'page']), ['status' => 'reserved'])) }}"
                   class="px-2.5 py-1 rounded-lg font-bold transition-all text-xs flex items-center gap-1.5 {{ $status === 'reserved' ? 'bg-amber-600 text-white shadow-sm' : 'bg-white dark:bg-neutral-800 text-amber-700 dark:text-amber-400 border border-neutral-200 dark:border-neutral-700 hover:bg-amber-50' }}">
                   <span class="w-2 h-2 rounded-full bg-amber-500"></span> Đã đặt
                </a>

                {{-- Đã dùng --}}
                <a href="{{ route('dc-stocks.index', array_merge(request()->except(['status', 'page']), ['status' => 'used'])) }}"
                   class="px-2.5 py-1 rounded-lg font-bold transition-all text-xs flex items-center gap-1.5 {{ $status === 'used' ? 'bg-neutral-700 text-white shadow-sm' : 'bg-white dark:bg-neutral-800 text-neutral-500 dark:text-neutral-400 border border-neutral-200 dark:border-neutral-700 hover:bg-neutral-100' }}">
                   <span class="w-2 h-2 rounded-full bg-neutral-400"></span> Đã dùng
                </a>
            </div>

            <div class="text-neutral-400 text-xs hidden lg:flex items-center gap-1.5">
                <iconify-icon icon="solar:keyboard-linear" class="text-sm"></iconify-icon>
                <span>Mẹo: Phím <kbd class="px-1.5 py-0.5 bg-neutral-200 dark:bg-neutral-700 text-neutral-700 dark:text-neutral-300 rounded font-mono text-[10px] font-bold">Alt + N</kbd> mở form thêm, click badge trạng thái để đổi nhanh</span>
            </div>
        </div>

        {{-- Table --}}
        <div class="p-1">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm" id="stockTable">
                    <thead>
                        <tr class="border-b border-neutral-200 dark:border-neutral-800 bg-neutral-50 dark:bg-neutral-900/50 whitespace-nowrap">
                            <th class="py-3 px-3 font-semibold text-neutral-600 dark:text-neutral-400 w-10 text-center">STT</th>
                            <th class="py-3 px-4 font-semibold text-neutral-600 dark:text-neutral-400" data-column-key="MÃ VÁN / SKU" title="Mã ván / SKU">Mã SKU</th>
                            <th class="py-3 px-3 font-semibold text-neutral-600 dark:text-neutral-400" data-column-key="MÃ MÀU">Mã màu</th>
                            <th class="py-3 px-4 font-semibold text-neutral-600 dark:text-neutral-400" data-column-key="LOẠI VÁN (CỐT VÁN)" title="Loại ván (Cốt ván)">Cốt ván</th>
                            <th class="py-3 px-3 font-semibold text-neutral-600 dark:text-neutral-400 text-center" data-column-key="ĐỘ DÀY">Độ dày</th>
                            <th class="py-3 px-4 font-semibold text-neutral-600 dark:text-neutral-400 text-right" data-column-key="CAO (mm)" title="Cao (mm)">Cao</th>
                            <th class="py-3 px-4 font-semibold text-neutral-600 dark:text-neutral-400 text-right" data-column-key="RỘNG (mm)" title="Rộng (mm)">Rộng</th>
                            <th class="py-3 px-3 font-semibold text-neutral-600 dark:text-neutral-400 text-right" data-column-key="DT (m²)" title="Diện tích (m²)">m²</th>
                            <th class="py-3 px-3 font-semibold text-neutral-600 dark:text-neutral-400 text-center" data-column-key="SL">SL</th>
                            <th class="py-3 px-3 font-semibold text-neutral-600 dark:text-neutral-400" data-column-key="VỊ TRÍ">Vị trí</th>
                            <th class="py-3 px-3 font-semibold text-neutral-600 dark:text-neutral-400" data-column-key="TRẠNG THÁI">Trạng thái</th>
                            <th class="py-3 px-4 font-semibold text-neutral-600 dark:text-neutral-400" data-column-key="GHI CHÚ">Ghi chú</th>
                            <th class="py-3 px-3 font-semibold text-neutral-600 dark:text-neutral-400 text-right">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral-100 dark:divide-neutral-800" id="stockTableBody">
                        @forelse($stocks as $index => $item)
                        @php
                            $stt = $stocks->firstItem() + $index;
                            $bType = $dcFormatBoardType($item->board_type ?: ($item->boardTypeRel?->name ?: 'MDF 1 MẶT ACRYLIC'));
                            $typeBadgeClass = 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/20 dark:border-emerald-800/40 dark:text-emerald-400';
                            if (stripos($bType, 'nhựa') !== false || stripos($bType, 'pvc') !== false) {
                                $typeBadgeClass = 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/20 dark:border-amber-800/40 dark:text-amber-400';
                            } elseif (stripos($bType, '2 mặt') !== false || stripos($bType, '2M') !== false) {
                                $typeBadgeClass = 'bg-purple-50 text-purple-700 border-purple-200 dark:bg-purple-950/20 dark:border-purple-800/40 dark:text-purple-400';
                            }
                            $areaM2 = round(($item->height * $item->width) / 1000000, 3);
                        @endphp
                        <tr class="hover:bg-neutral-50/50 dark:hover:bg-neutral-800/10 transition-colors" data-id="{{ $item->id }}">
                            <td class="py-3 px-3 text-center text-neutral-400 text-xs">
                                {{ $stt }}
                            </td>
                            <td class="py-3 px-4">
                                <span class="font-mono font-bold text-neutral-900 dark:text-neutral-100 bg-orange-50 dark:bg-orange-950/30 border border-orange-200 dark:border-orange-800/50 px-2 py-0.5 rounded text-xs block truncate max-w-[140px]" title="{{ $item->board_code ?: $item->color_code }}">
                                    {{ $item->board_code ?: $item->color_code }}
                                </span>
                            </td>
                            <td class="py-3 px-3">
                                <span class="font-mono font-semibold text-neutral-700 dark:text-neutral-300 text-xs">
                                    {{ $item->color_code }}
                                </span>
                            </td>
                            <td class="py-3 px-4">
                                <span class="inline-flex items-center gap-1 font-semibold border px-2 py-0.5 rounded text-[11px] {{ $typeBadgeClass }}">
                                    <iconify-icon icon="lucide:layers" class="text-xs"></iconify-icon>
                                    {{ $bType }}
                                </span>
                            </td>
                            <td class="py-3 px-3 text-center text-xs text-neutral-600 dark:text-neutral-400 font-medium">
                                {{ $item->thickness ?: '17mm' }}
                            </td>
                            <td class="py-3 px-4 text-right font-semibold text-neutral-800 dark:text-neutral-200">
                                {{ number_format($item->height) }}
                            </td>
                            <td class="py-3 px-4 text-right font-semibold text-neutral-800 dark:text-neutral-200">
                                {{ number_format($item->width) }}
                            </td>
                            <td class="py-3 px-3 text-right font-mono text-xs text-neutral-500 dark:text-neutral-400">
                                {{ number_format($areaM2, 3, '.', '') }}
                            </td>
                            <td class="py-3 px-3 text-center">
                                <span class="font-bold text-sm text-neutral-800 dark:text-neutral-200 bg-neutral-100 dark:bg-neutral-800 px-2 py-0.5 rounded">{{ $item->quantity }}</span>
                            </td>
                            <td class="py-3 px-3">
                                @if($item->location)
                                    <span class="font-mono text-xs font-bold px-2 py-0.5 bg-sky-50 dark:bg-sky-950/20 border border-sky-200 dark:border-sky-800/40 text-sky-700 dark:text-sky-400 rounded">
                                        {{ $item->location }}
                                    </span>
                                @else
                                    <span class="text-neutral-400">—</span>
                                @endif
                            </td>
                            <td class="py-3 px-3" id="statusCell_{{ $item->id }}">
                                <button type="button"
                                        onclick="cycleStockStatus({{ $item->id }}, '{{ $item->status }}')"
                                        class="group inline-flex items-center text-left focus:outline-none"
                                        title="Click để đổi nhanh trạng thái: Còn hàng ➜ Đã đặt ➜ Đã dùng">
                                    @if($item->status === 'available')
                                        <span class="inline-flex items-center gap-1.5 text-xs font-semibold px-2 py-0.5 rounded-full bg-emerald-100 dark:bg-emerald-950/30 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800/50 group-hover:ring-2 group-hover:ring-emerald-400 transition-all cursor-pointer">
                                            <span class="status-dot status-available"></span> Còn hàng
                                            <iconify-icon icon="lucide:refresh-cw" class="text-[10px] opacity-40 group-hover:opacity-100 transition-opacity"></iconify-icon>
                                        </span>
                                    @elseif($item->status === 'reserved')
                                        <span class="inline-flex items-center gap-1.5 text-xs font-semibold px-2 py-0.5 rounded-full bg-amber-100 dark:bg-amber-950/30 text-amber-700 dark:text-amber-400 border border-amber-200 dark:border-amber-800/50 group-hover:ring-2 group-hover:ring-amber-400 transition-all cursor-pointer">
                                            <span class="status-dot status-reserved"></span> Đã đặt
                                            <iconify-icon icon="lucide:refresh-cw" class="text-[10px] opacity-40 group-hover:opacity-100 transition-opacity"></iconify-icon>
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 text-xs font-semibold px-2 py-0.5 rounded-full bg-neutral-100 dark:bg-neutral-800 text-neutral-500 dark:text-neutral-400 border border-neutral-200 dark:border-neutral-700 group-hover:ring-2 group-hover:ring-neutral-400 transition-all cursor-pointer">
                                            <span class="status-dot status-used"></span> Đã dùng
                                            <iconify-icon icon="lucide:refresh-cw" class="text-[10px] opacity-40 group-hover:opacity-100 transition-opacity"></iconify-icon>
                                        </span>
                                    @endif
                                </button>
                            </td>
                            <td class="py-3 px-4 text-neutral-500 dark:text-neutral-400 text-xs truncate max-w-xs">
                                {{ $item->note ?: '—' }}
                            </td>
                            <td class="py-3 px-3 text-right">
                                <div class="flex items-center justify-end gap-1">
                                    <button type="button"
                                        onclick="duplicateStock({{ json_encode($item) }})"
                                        class="p-1.5 text-neutral-400 hover:text-sky-600 hover:bg-sky-50 dark:hover:bg-sky-950/20 rounded-lg transition-colors"
                                        title="Nhân bản (Tạo tấm tương tự với kích thước mới)">
                                        <iconify-icon icon="solar:copy-bold" class="text-base"></iconify-icon>
                                    </button>
                                    <button type="button"
                                        onclick="openEditModal({{ json_encode($item) }})"
                                        class="p-1.5 text-neutral-400 hover:text-orange-600 hover:bg-orange-50 dark:hover:bg-orange-950/20 rounded-lg transition-colors" title="Chỉnh sửa">
                                        <iconify-icon icon="lucide:edit-2" class="text-base"></iconify-icon>
                                    </button>
                                    <button type="button"
                                        onclick="deleteStock({{ $item->id }})"
                                        class="p-1.5 text-neutral-400 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-950/20 rounded-lg transition-colors" title="Xóa">
                                        <iconify-icon icon="lucide:trash-2" class="text-base"></iconify-icon>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr id="emptyRow">
                            <td colspan="13" class="py-12 text-center text-neutral-400 dark:text-neutral-500">
                                <iconify-icon icon="lucide:package-open" class="text-4xl mb-2 block"></iconify-icon>
                                Không tìm thấy tấm ván dư nào phù hợp.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Pagination --}}
            @if($stocks instanceof \Illuminate\Pagination\LengthAwarePaginator && $stocks->total() > $perPage)
                <div class="flex items-center justify-between flex-wrap gap-2 mt-6">
                    <span class="text-secondary-light text-sm">
                        Hiển thị {{ $stocks->firstItem() ?? 0 }} đến {{ $stocks->lastItem() ?? 0 }}
                        trong tổng {{ $stocks->total() }} tấm
                    </span>
                    {{ $stocks->links() }}
                </div>
            @endif
        </div>
    </div>

    {{-- Add / Edit Modal --}}
    <x-modal name="dcStockModal" maxWidth="md">
        <div class="px-5 py-4 border-b border-neutral-100 dark:border-neutral-800 flex justify-between items-center bg-neutral-50 dark:bg-neutral-900/50 rounded-t-xl">
            <span id="modalTitle" class="font-bold text-neutral-800 dark:text-neutral-100 flex items-center gap-2">
                <iconify-icon icon="lucide:plus-circle" class="text-orange-500 text-lg"></iconify-icon>
                Thêm tấm dư vào Kho DC
            </span>
            <button type="button" onclick="closeModal('dcStockModal')" class="text-neutral-400 hover:text-neutral-600 dark:hover:text-neutral-200 p-1 rounded-lg transition-colors">
                <iconify-icon icon="lucide:x" class="text-xl"></iconify-icon>
            </button>
        </div>

        <form id="dcStockForm">
            <div class="p-6 flex flex-col gap-4 max-h-[80vh] overflow-y-auto">
                <input type="hidden" id="stockId" value="">

                {{-- Thông báo khớp Bảng giá tấm --}}
                <div id="boardMatchAlert" class="hidden p-3 bg-emerald-50 dark:bg-emerald-950/20 border border-emerald-200 dark:border-emerald-800/40 rounded-xl text-xs text-emerald-800 dark:text-emerald-300 flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <iconify-icon icon="solar:check-circle-bold" class="text-base text-emerald-600"></iconify-icon>
                        <span id="boardMatchText">Khớp với Bảng giá tấm</span>
                    </div>
                    <span id="boardMatchPrice" class="font-bold"></span>
                </div>

                {{-- Hàng 1: Mã màu & Nút bấm nhanh Loại ván --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-neutral-600 dark:text-neutral-400 uppercase mb-1.5">
                            Mã màu <span class="text-red-500">*</span>
                        </label>
                        <input type="text" id="f_color_code" list="colorCodeList" required autocomplete="off"
                               oninput="onColorCodeOrTypeChange()"
                               class="w-full px-4 py-2.5 border border-neutral-300 dark:border-neutral-700 rounded-xl bg-neutral-50 dark:bg-neutral-800 text-neutral-800 dark:text-neutral-100 focus:outline-none focus:ring-2 focus:ring-orange-500 font-mono font-bold uppercase text-sm"
                               placeholder="VD: GV01, PARC 01...">
                        <datalist id="colorCodeList">
                            @foreach($colorCodes as $code)
                                <option value="{{ $code }}">
                            @endforeach
                        </datalist>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label class="block text-xs font-bold text-neutral-600 dark:text-neutral-400 uppercase">
                                Loại ván (Cốt ván) <span class="text-red-500">*</span>
                            </label>
                            <span class="text-[10px] text-neutral-400 font-semibold">Chọn nhanh:</span>
                        </div>
                        @php
                            $typeMdf1 = $standardTypes['mdf1'] ?? $boardTypes->first(function($t) {
                                $p = mb_strtoupper(trim((string)$t->prefix));
                                $n = mb_strtolower($t->name);
                                return $p === '.TP' || str_contains($n, 'mdf 1 mặt') || (str_contains($n, 'mdf') && str_contains($n, 'mặt sau') && !str_contains($n, '2'));
                            }) ?? $boardTypes->first();

                            $typeMdf2 = $standardTypes['mdf2'] ?? $boardTypes->first(function($t) {
                                $p = mb_strtoupper(trim((string)$t->prefix));
                                $n = mb_strtolower($t->name);
                                return $p === '.TP.2M' || (str_contains($n, 'mdf') && (str_contains($n, '2') || str_contains($n, '2m')) && !str_contains($n, 'nhựa') && !str_contains($n, 'pvc'));
                            });

                            $typePvc = $standardTypes['pvc1'] ?? $boardTypes->first(function($t) {
                                $p = mb_strtoupper(trim((string)$t->prefix));
                                $n = mb_strtolower($t->name);
                                return in_array($p, ['.TP.PVC', '.TP.PVC.1M'], true) || ((str_contains($n, 'nhựa') || str_contains($n, 'pvc')) && !str_contains($n, '2') && !str_contains($n, '9mm'));
                            });
                            $defaultTypeId = $typeMdf1?->id ?? ($boardTypes->first()?->id ?? 1);
                        @endphp
                        <div class="grid grid-cols-3 gap-1 mb-1.5">
                            @if($typeMdf1)
                            <button type="button" onclick="selectTypeShortcut({{ $typeMdf1->id }})"
                                    id="btnType_{{ $typeMdf1->id }}"
                                    data-type-id="{{ $typeMdf1->id }}"
                                    class="type-shortcut-btn px-1.5 py-1.5 rounded-lg border text-[11px] font-bold text-center transition-all bg-emerald-600 text-white border-emerald-600 shadow-xs">
                                MDF 1M
                            </button>
                            @endif
                            @if($typeMdf2)
                            <button type="button" onclick="selectTypeShortcut({{ $typeMdf2->id }})"
                                    id="btnType_{{ $typeMdf2->id }}"
                                    data-type-id="{{ $typeMdf2->id }}"
                                    class="type-shortcut-btn px-1.5 py-1.5 rounded-lg border text-[11px] font-bold text-center transition-all bg-white dark:bg-neutral-800 text-neutral-700 dark:text-neutral-300 border-neutral-300 dark:border-neutral-700 hover:bg-neutral-50">
                                MDF 2M
                            </button>
                            @endif
                            @if($typePvc)
                            <button type="button" onclick="selectTypeShortcut({{ $typePvc->id }})"
                                    id="btnType_{{ $typePvc->id }}"
                                    data-type-id="{{ $typePvc->id }}"
                                    class="type-shortcut-btn px-1.5 py-1.5 rounded-lg border text-[11px] font-bold text-center transition-all bg-white dark:bg-neutral-800 text-neutral-700 dark:text-neutral-300 border-neutral-300 dark:border-neutral-700 hover:bg-neutral-50">
                                Nhựa PVC
                            </button>
                            @endif
                        </div>
                        <select id="f_wood_board_type_id" onchange="onTypeSelectChange()"
                                class="w-full px-3 py-1.5 border border-neutral-300 dark:border-neutral-700 rounded-lg bg-neutral-50 dark:bg-neutral-800 text-neutral-800 dark:text-neutral-100 focus:outline-none focus:ring-2 focus:ring-orange-500 text-xs font-semibold">
                            @foreach($boardTypes as $bt)
                                @php $btDisplayName = $dcFormatBoardType($bt->name); @endphp
                                <option value="{{ $bt->id }}" data-prefix="{{ $bt->prefix }}" data-name="{{ $btDisplayName }}" data-raw-name="{{ $bt->name }}" {{ $bt->id == $defaultTypeId ? 'selected' : '' }}>
                                    {{ $btDisplayName }}
                                </option>
                            @endforeach
                        </select>
                        <input type="hidden" id="f_board_type" value="{{ $dcFormatBoardType($typeMdf1?->name ?? 'MDF 1 MẶT ACRYLIC') }}">
                    </div>
                </div>

                {{-- Hàng 2: Mã ván đầy đủ & Độ dày (Tự động từ Bảng giá) --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 bg-orange-50/50 dark:bg-neutral-800/40 p-3 rounded-xl border border-orange-200/80 dark:border-neutral-700">
                    <div>
                        <label class="block text-xs font-bold text-neutral-600 dark:text-neutral-300 uppercase mb-1">
                            Mã ván / SKU (tự sinh)
                        </label>
                        <input type="text" id="f_board_code"
                               class="w-full px-3 py-2 border border-neutral-300 dark:border-neutral-600 rounded-lg bg-white dark:bg-neutral-800 text-neutral-900 dark:text-neutral-100 text-xs font-mono font-bold uppercase"
                               placeholder="VD: GV01 hoặc GV01.TP.2M">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-neutral-600 dark:text-neutral-300 uppercase mb-1">
                            Độ dày
                        </label>
                        <input type="text" id="f_thickness" value="17mm"
                               class="w-full px-3 py-2 border border-neutral-300 dark:border-neutral-600 rounded-lg bg-white dark:bg-neutral-800 text-neutral-900 dark:text-neutral-100 text-xs font-medium"
                               placeholder="17mm">
                    </div>
                </div>

                {{-- Hàng 3: Kích thước Cao & Rộng với các nút mẫu nhanh + Đảo chiều --}}
                <div class="p-3 bg-neutral-50 dark:bg-neutral-800/30 rounded-xl border border-neutral-200 dark:border-neutral-700">
                    <div class="flex items-center justify-between mb-2">
                        <label class="block text-xs font-bold text-neutral-700 dark:text-neutral-300 uppercase">
                            Kích thước (mm) <span class="text-red-500">*</span>
                        </label>
                        <button type="button" onclick="swapDimensions()"
                                class="px-2 py-0.5 bg-orange-100 hover:bg-orange-200 dark:bg-orange-950/40 dark:hover:bg-orange-900/50 text-orange-800 dark:text-orange-300 rounded text-[11px] font-bold flex items-center gap-1 transition-colors"
                                title="Đổi chỗ Cao và Rộng">
                            <iconify-icon icon="solar:refresh-linear" class="text-xs"></iconify-icon>
                            <span>Đảo Cao ⇄ Rộng</span>
                        </button>
                    </div>

                    {{-- Dải nút kích thước thường gặp --}}
                    <div class="flex items-center flex-wrap gap-1.5 mb-2.5">
                        <span class="text-[10px] text-neutral-400 font-semibold mr-0.5">Mẫu hay dùng:</span>
                        <button type="button" onclick="setSizePreset(2440, 1220)" class="px-2 py-0.5 bg-white dark:bg-neutral-700 border border-neutral-300 dark:border-neutral-600 hover:border-orange-500 hover:text-orange-600 text-neutral-700 dark:text-neutral-200 rounded text-xs font-mono font-medium transition-colors">2440×1220</button>
                        <button type="button" onclick="setSizePreset(2400, 600)" class="px-2 py-0.5 bg-white dark:bg-neutral-700 border border-neutral-300 dark:border-neutral-600 hover:border-orange-500 hover:text-orange-600 text-neutral-700 dark:text-neutral-200 rounded text-xs font-mono font-medium transition-colors">2400×600</button>
                        <button type="button" onclick="setSizePreset(2400, 400)" class="px-2 py-0.5 bg-white dark:bg-neutral-700 border border-neutral-300 dark:border-neutral-600 hover:border-orange-500 hover:text-orange-600 text-neutral-700 dark:text-neutral-200 rounded text-xs font-mono font-medium transition-colors">2400×400</button>
                        <button type="button" onclick="setSizePreset(1200, 600)" class="px-2 py-0.5 bg-white dark:bg-neutral-700 border border-neutral-300 dark:border-neutral-600 hover:border-orange-500 hover:text-orange-600 text-neutral-700 dark:text-neutral-200 rounded text-xs font-mono font-medium transition-colors">1200×600</button>
                        <button type="button" onclick="setSizePreset(800, 400)" class="px-2 py-0.5 bg-white dark:bg-neutral-700 border border-neutral-300 dark:border-neutral-600 hover:border-orange-500 hover:text-orange-600 text-neutral-700 dark:text-neutral-200 rounded text-xs font-mono font-medium transition-colors">800×400</button>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <div class="relative">
                                <input type="number" id="f_height" min="1" required
                                       class="w-full px-4 py-2 pr-12 border border-neutral-300 dark:border-neutral-700 rounded-xl bg-white dark:bg-neutral-800 text-neutral-800 dark:text-neutral-100 focus:outline-none focus:ring-2 focus:ring-orange-500 text-sm font-semibold"
                                       placeholder="VD: 2400">
                                <span class="absolute right-3 top-1/2 -translate-y-1/2 text-xs text-neutral-400 font-bold pointer-events-none">Cao</span>
                            </div>
                        </div>
                        <div>
                            <div class="relative">
                                <input type="number" id="f_width" min="1" required
                                       class="w-full px-4 py-2 pr-12 border border-neutral-300 dark:border-neutral-700 rounded-xl bg-white dark:bg-neutral-800 text-neutral-800 dark:text-neutral-100 focus:outline-none focus:ring-2 focus:ring-orange-500 text-sm font-semibold"
                                       placeholder="VD: 400">
                                <span class="absolute right-3 top-1/2 -translate-y-1/2 text-xs text-neutral-400 font-bold pointer-events-none">Rộng</span>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Hàng 4: SL (với nút nhanh) và Vị trí kho (với gợi ý nhanh) --}}
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label class="block text-xs font-bold text-neutral-600 dark:text-neutral-400 uppercase">
                                Số lượng <span class="text-red-500">*</span>
                            </label>
                            <div class="flex items-center gap-1">
                                <button type="button" onclick="setQty(1)" class="px-1.5 py-0.5 bg-neutral-100 dark:bg-neutral-800 text-[10px] font-bold rounded hover:bg-orange-100">1</button>
                                <button type="button" onclick="setQty(2)" class="px-1.5 py-0.5 bg-neutral-100 dark:bg-neutral-800 text-[10px] font-bold rounded hover:bg-orange-100">2</button>
                                <button type="button" onclick="setQty(5)" class="px-1.5 py-0.5 bg-neutral-100 dark:bg-neutral-800 text-[10px] font-bold rounded hover:bg-orange-100">5</button>
                                <button type="button" onclick="adjustQty(1)" class="px-1.5 py-0.5 bg-orange-100 text-orange-700 text-[10px] font-bold rounded hover:bg-orange-200">+1</button>
                            </div>
                        </div>
                        <input type="number" id="f_quantity" min="1" value="1" required
                               class="w-full px-4 py-2.5 border border-neutral-300 dark:border-neutral-700 rounded-xl bg-neutral-50 dark:bg-neutral-800 text-neutral-800 dark:text-neutral-100 focus:outline-none focus:ring-2 focus:ring-orange-500 text-sm font-bold">
                    </div>
                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label class="block text-xs font-bold text-neutral-600 dark:text-neutral-400 uppercase">
                                Vị trí kho
                            </label>
                            <div class="flex items-center gap-1">
                                <button type="button" onclick="setLocation('D1')" class="px-1.5 py-0.5 bg-sky-50 dark:bg-sky-950/30 text-sky-700 dark:text-sky-300 text-[10px] font-bold rounded hover:bg-sky-100">D1</button>
                                <button type="button" onclick="setLocation('D2')" class="px-1.5 py-0.5 bg-sky-50 dark:bg-sky-950/30 text-sky-700 dark:text-sky-300 text-[10px] font-bold rounded hover:bg-sky-100">D2</button>
                                <button type="button" onclick="setLocation('SO4')" class="px-1.5 py-0.5 bg-sky-50 dark:bg-sky-950/30 text-sky-700 dark:text-sky-300 text-[10px] font-bold rounded hover:bg-sky-100">SO4</button>
                            </div>
                        </div>
                        <input type="text" id="f_location"
                               class="w-full px-4 py-2.5 border border-neutral-300 dark:border-neutral-700 rounded-xl bg-neutral-50 dark:bg-neutral-800 text-neutral-800 dark:text-neutral-100 focus:outline-none focus:ring-2 focus:ring-orange-500 font-mono uppercase text-sm"
                               placeholder="VD: D1.45, SO4...">
                    </div>
                </div>

                {{-- Hàng 5: Trạng thái (Nút segmented 3 màu) & Ghi chú --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-neutral-600 dark:text-neutral-400 uppercase mb-1.5">
                            Trạng thái
                        </label>
                        <div class="grid grid-cols-3 gap-1.5">
                            <button type="button" onclick="setStatusPreset('available')" id="btnStatus_available"
                                    class="px-2 py-2 rounded-xl border text-xs font-bold text-center transition-all bg-emerald-600 text-white border-emerald-600 shadow-xs flex items-center justify-center gap-1">
                                <span class="w-1.5 h-1.5 rounded-full bg-white"></span> Còn hàng
                            </button>
                            <button type="button" onclick="setStatusPreset('reserved')" id="btnStatus_reserved"
                                    class="px-2 py-2 rounded-xl border text-xs font-bold text-center transition-all bg-white dark:bg-neutral-800 text-neutral-600 dark:text-neutral-300 border-neutral-300 dark:border-neutral-700 flex items-center justify-center gap-1 hover:bg-neutral-50">
                                <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span> Đã đặt
                            </button>
                            <button type="button" onclick="setStatusPreset('used')" id="btnStatus_used"
                                    class="px-2 py-2 rounded-xl border text-xs font-bold text-center transition-all bg-white dark:bg-neutral-800 text-neutral-600 dark:text-neutral-300 border-neutral-300 dark:border-neutral-700 flex items-center justify-center gap-1 hover:bg-neutral-50">
                                <span class="w-1.5 h-1.5 rounded-full bg-neutral-400"></span> Đã dùng
                            </button>
                        </div>
                        <input type="hidden" id="f_status" value="available">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-neutral-600 dark:text-neutral-400 uppercase mb-1.5">Ghi chú phụ</label>
                        <input type="text" id="f_note"
                               class="w-full px-4 py-2 border border-neutral-300 dark:border-neutral-700 rounded-xl bg-neutral-50 dark:bg-neutral-800 text-neutral-800 dark:text-neutral-100 focus:outline-none focus:ring-2 focus:ring-orange-500 text-xs"
                               placeholder="VD: Mặt xước nhẹ, còn mới...">
                    </div>
                </div>
            </div>

            <div class="px-6 py-4 bg-neutral-50 dark:bg-neutral-900/50 border-t border-neutral-100 dark:border-neutral-800 flex justify-end gap-3 rounded-b-xl">
                <button type="button" onclick="closeModal('dcStockModal')"
                        class="px-5 py-2.5 border border-neutral-300 dark:border-neutral-700 text-neutral-700 dark:text-neutral-300 rounded-xl font-bold text-sm hover:bg-neutral-100 dark:hover:bg-neutral-800 transition-colors">
                    Hủy (Esc)
                </button>
                <button type="submit" id="saveBtn"
                        class="px-6 py-2.5 bg-orange-500 hover:bg-orange-600 text-white rounded-xl font-bold text-sm shadow-sm transition-all flex items-center gap-2 active:scale-95">
                    <iconify-icon icon="lucide:save" class="text-base"></iconify-icon>
                    <span id="saveBtnText">Lưu vào Kho DC</span>
                </button>
            </div>
        </form>
    </x-modal>

    {{-- Import Excel Modal --}}
    <x-modal name="importDcModal" maxWidth="md">
        <div class="px-5 py-4 border-b border-neutral-100 dark:border-neutral-800 flex justify-between items-center bg-neutral-50 dark:bg-neutral-900/50 rounded-t-xl">
            <span class="font-bold text-neutral-800 dark:text-neutral-100 flex items-center gap-2">
                <iconify-icon icon="solar:upload-track-2-bold" class="text-sky-600 text-lg"></iconify-icon>
                Nhập danh sách tấm dư từ file Excel
            </span>
            <button type="button" onclick="closeModal('importDcModal')" class="text-neutral-400 hover:text-neutral-600 dark:hover:text-neutral-200 p-1 rounded-lg transition-colors">
                <iconify-icon icon="lucide:x" class="text-xl"></iconify-icon>
            </button>
        </div>

        <form action="{{ route('dc-stocks.import') }}" method="POST" enctype="multipart/form-data">
            @csrf
            <div class="p-6 flex flex-col gap-4">
                <div class="p-3.5 bg-sky-50 dark:bg-sky-950/20 border border-sky-200 dark:border-sky-800/40 rounded-xl text-xs text-sky-800 dark:text-sky-300 space-y-1">
                    <div class="font-bold flex items-center gap-1.5">
                        <iconify-icon icon="lucide:info" class="text-sm"></iconify-icon> Hướng dẫn file Excel
                    </div>
                    <div>Hệ thống hỗ trợ file Excel (.xlsx, .xls) hoặc CSV. Cột nhận diện: <strong>Mã màu / Mã hàng, Loại ván, Mã ván, Độ dày, Cao, Rộng, Số lượng, Vị trí</strong>.</div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-neutral-600 dark:text-neutral-400 uppercase mb-1.5">Chọn file Excel / CSV <span class="text-red-500">*</span></label>
                    <input type="file" name="file" accept=".xlsx,.xls,.csv" required
                           class="w-full text-xs text-neutral-600 border border-neutral-300 dark:border-neutral-700 rounded-xl file:mr-4 file:py-2.5 file:px-4 file:rounded-l-xl file:border-0 file:text-xs file:font-semibold file:bg-sky-50 file:text-sky-700 hover:file:bg-sky-100 bg-neutral-50 dark:bg-neutral-800">
                </div>

                <div class="flex items-center gap-2 pt-1">
                    <input type="checkbox" name="replace_existing" id="replace_existing" value="1" class="rounded border-neutral-300 text-orange-500 focus:ring-orange-500">
                    <label for="replace_existing" class="text-xs text-neutral-700 dark:text-neutral-300 cursor-pointer select-none">
                        Xóa toàn bộ dữ liệu cũ trong Kho DC trước khi nhập mới
                    </label>
                </div>
            </div>

            <div class="px-6 py-4 border-t border-neutral-100 dark:border-neutral-800 flex justify-end gap-3 bg-neutral-50/50 dark:bg-neutral-900/30 rounded-b-xl">
                <button type="button" onclick="closeModal('importDcModal')" class="px-4 py-2 border border-neutral-300 dark:border-neutral-700 text-neutral-600 dark:text-neutral-400 text-xs font-semibold rounded-xl hover:bg-neutral-100 dark:hover:bg-neutral-800">
                    Hủy
                </button>
                <button type="submit" class="px-4 py-2 bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold rounded-xl shadow-sm flex items-center gap-1.5">
                    <iconify-icon icon="solar:upload-track-2-bold" class="text-base"></iconify-icon>
                    Bắt đầu nhập
                </button>
            </div>
        </form>
    </x-modal>

    {{-- Modal Dán từ Excel (Copy - Paste) --}}
    <x-modal name="pasteDcModal" maxWidth="5xl">
        <div class="px-5 py-4 border-b border-neutral-100 dark:border-neutral-800 flex justify-between items-center bg-emerald-50/60 dark:bg-emerald-950/20 rounded-t-xl">
            <div class="flex items-center gap-2">
                <div class="w-8 h-8 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center">
                    <iconify-icon icon="solar:clipboard-text-bold" class="text-lg"></iconify-icon>
                </div>
                <div>
                    <h5 class="font-bold text-base text-neutral-800 dark:text-neutral-100 mb-0">Dán dữ liệu tấm dư từ Excel (Copy - Paste)</h5>
                    <p class="text-xs text-neutral-500 mb-0">Copy các cột từ Excel rồi dán trực tiếp vào đây để thêm nhanh hàng loạt tấm ván dư.</p>
                </div>
            </div>
            <button type="button" onclick="closeModal('pasteDcModal')" class="text-neutral-400 hover:text-neutral-600 dark:hover:text-neutral-200 p-1 rounded-lg transition-colors">
                <iconify-icon icon="lucide:x" class="text-xl"></iconify-icon>
            </button>
        </div>

        <div class="p-6 flex flex-col gap-4 max-h-[80vh] overflow-y-auto">
            {{-- Instruction card --}}
            <div class="p-3.5 bg-emerald-50 dark:bg-emerald-950/20 border border-emerald-200 dark:border-emerald-800/40 rounded-xl text-xs text-emerald-900 dark:text-emerald-300 flex items-center justify-between flex-wrap gap-2">
                <div class="flex items-center gap-2">
                    <iconify-icon icon="solar:info-circle-bold" class="text-base text-emerald-600 shrink-0"></iconify-icon>
                    <span>Hệ thống tự động nhận diện các cột theo Excel: <strong>MÃ HÀNG</strong> &bull; <strong>CAO (DÀI)</strong> &bull; <strong>RỘNG</strong> &bull; <strong>SỐ LƯỢNG</strong> &bull; <strong>VỊ TRÍ</strong> (Tự động bỏ qua cột trống và tự động điền mã hàng cho dòng trống bên dưới).</span>
                </div>
                <button type="button" onclick="pasteSampleData()" class="text-[11px] font-bold text-emerald-700 hover:text-emerald-900 underline flex items-center gap-1 cursor-pointer">
                    <iconify-icon icon="solar:magic-stick-bold"></iconify-icon> Dán dữ liệu mẫu
                </button>
            </div>

            {{-- Textarea Paste Box --}}
            <div>
                <label class="block text-xs font-bold text-neutral-700 dark:text-neutral-300 uppercase mb-1 flex items-center justify-between">
                    <span>1. Dán dữ liệu vừa copy tại đây (Nhấp chuột vào ô và bấm Ctrl + V):</span>
                    <span id="pasteLineCount" class="text-[11px] font-normal text-neutral-400">Chưa có dữ liệu</span>
                </label>
                <textarea id="pasteInput" rows="4" oninput="handlePasteInput(this.value)"
                    class="w-full font-mono text-xs border-2 border-dashed border-emerald-400 bg-emerald-50/20 dark:bg-neutral-800 p-3 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500"
                    placeholder="Bấm chuột vào đây và ấn Ctrl + V để dán các cột copy từ file Excel vào..."></textarea>
            </div>

            {{-- Preview Table Section --}}
            <div class="border border-neutral-200 dark:border-neutral-700 rounded-xl overflow-hidden bg-white dark:bg-neutral-900">
                <div class="p-3 bg-neutral-50 dark:bg-neutral-800/60 border-b border-neutral-200 dark:border-neutral-700 flex items-center justify-between flex-wrap gap-2">
                    <div class="flex items-center gap-2">
                        <span class="font-bold text-xs uppercase text-neutral-700 dark:text-neutral-300">2. Xem trước danh sách tấm ván nhận diện</span>
                        <span id="parsedBadge" class="bg-emerald-100 text-emerald-800 text-[10px] px-2 py-0.5 rounded-full font-bold">0 tấm</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" onclick="addBlankRowToPasteTable()" class="btn btn-xs border border-neutral-300 text-neutral-600 hover:bg-neutral-100 px-2.5 py-1 rounded-lg text-xs font-semibold flex items-center gap-1 cursor-pointer">
                            <iconify-icon icon="ic:baseline-plus"></iconify-icon> Thêm dòng
                        </button>
                        <button type="button" onclick="clearPasteTable()" class="btn btn-xs border border-danger-200 text-danger-600 hover:bg-danger-50 px-2.5 py-1 rounded-lg text-xs font-semibold flex items-center gap-1 cursor-pointer">
                            <iconify-icon icon="solar:trash-bin-trash-bold"></iconify-icon> Xóa bảng
                        </button>
                    </div>
                </div>

                <div class="overflow-x-auto max-h-[350px] overflow-y-auto">
                    <table class="w-full text-xs text-left border-collapse" id="pastePreviewTable">
                        <thead class="sticky top-0 bg-neutral-100 dark:bg-neutral-800 shadow-2xs z-10 text-neutral-700 dark:text-neutral-300">
                            <tr>
                                <th class="py-2 px-3 w-10 text-center">STT</th>
                                <th class="py-2 px-3 min-w-[130px]">Mã hàng / Màu <span class="text-danger-500">*</span></th>
                                <th class="py-2 px-3 w-28 text-center">Cao (Dài mm) <span class="text-danger-500">*</span></th>
                                <th class="py-2 px-3 w-28 text-center">Rộng (mm) <span class="text-danger-500">*</span></th>
                                <th class="py-2 px-3 w-20 text-center">Số lượng</th>
                                <th class="py-2 px-3 w-28">Vị trí kho</th>
                                <th class="py-2 px-3">Ghi chú</th>
                                <th class="py-2 px-3 w-10 text-center">Xóa</th>
                            </tr>
                        </thead>
                        <tbody id="pastePreviewTbody" class="divide-y divide-neutral-100 dark:divide-neutral-800">
                            <tr>
                                <td colspan="8" class="py-8 text-center text-neutral-400">
                                    Vui lòng dán dữ liệu từ Excel vào ô phía trên để xem trước danh sách tấm dư.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="px-6 py-4 border-t border-neutral-100 dark:border-neutral-800 flex justify-between items-center bg-neutral-50/50 dark:bg-neutral-900/30 rounded-b-xl">
            <div class="text-xs text-neutral-500">
                Tổng cộng: <strong id="pasteTotalQty" class="text-emerald-700 font-bold text-sm">0</strong> tấm
            </div>
            <div class="flex items-center gap-2">
                <button type="button" onclick="closeModal('pasteDcModal')" class="px-4 py-2 border border-neutral-300 dark:border-neutral-700 text-neutral-600 dark:text-neutral-400 text-xs font-semibold rounded-xl hover:bg-neutral-100 dark:hover:bg-neutral-800 cursor-pointer">
                    Đóng
                </button>
                <button type="button" id="btnSaveBatchPasted" onclick="saveBatchPastedDc()" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-xl shadow-sm flex items-center gap-1.5 transition-all disabled:opacity-50 cursor-pointer" disabled>
                    <iconify-icon icon="solar:disk-bold" class="text-base"></iconify-icon>
                    <span>Lưu tất cả vào Kho DC</span>
                </button>
            </div>
        </div>
    </x-modal>

    {{-- Toast Container --}}
    <div id="toastContainer" class="fixed bottom-5 right-5 z-50 flex flex-col gap-2"></div>
@endsection

@push('scripts')
<script>
    const CSRF = "{{ csrf_token() }}";

    // ─── Toast ───────────────────────────────────────────
    function showToast(message, type = "success") {
        const toast = document.createElement("div");
        const isDark = document.documentElement.classList.contains("dark");
        if (type === "success") {
            toast.style.cssText = "background:" + (isDark ? "rgba(16,185,129,0.15)" : "#f0fdf4") + ";border-color:" + (isDark ? "rgba(16,185,129,0.3)" : "#bbf7d0") + ";color:" + (isDark ? "#34d399" : "#065f46");
        } else {
            toast.style.cssText = "background:" + (isDark ? "rgba(239,68,68,0.15)" : "#fef2f2") + ";border-color:" + (isDark ? "rgba(239,68,68,0.3)" : "#fecaca") + ";color:" + (isDark ? "#f87171" : "#991b1b");
        }
        toast.className = "flex items-center gap-3 px-4 py-3 rounded-xl shadow-lg border text-sm font-semibold transition-all transform translate-y-2 opacity-0 duration-300";
        const icon = type === "success" ? "lucide:check-circle" : "lucide:alert-circle";
        toast.innerHTML = `<iconify-icon icon="${icon}" class="text-lg"></iconify-icon><span>${message}</span>`;
        document.getElementById("toastContainer").appendChild(toast);
        setTimeout(() => toast.classList.remove("translate-y-2","opacity-0"), 10);
        setTimeout(() => { toast.classList.add("opacity-0","translate-y-2"); setTimeout(() => toast.remove(), 300); }, 3500);
    }

    // ─── Auto Lookup Board Info ───────────────────────────
    let lookupTimeout = null;
    function onColorCodeOrTypeChange() {
        clearTimeout(lookupTimeout);
        lookupTimeout = setTimeout(fetchBoardInfo, 250);
    }

    async function fetchBoardInfo() {
        const color = document.getElementById("f_color_code").value.trim().toUpperCase();
        const typeSelect = document.getElementById("f_wood_board_type_id");
        const typeId = typeSelect.value;
        const selectedOpt = typeSelect.selectedOptions[0];
        const prefix = selectedOpt ? (selectedOpt.getAttribute("data-prefix") || "") : "";
        const typeName = selectedOpt ? (selectedOpt.getAttribute("data-name") || "") : "";

        document.getElementById("f_board_type").value = typeName;

        // Cập nhật ngay mã ván dự kiến
        if (color) {
            document.getElementById("f_board_code").value = color + prefix;
        }

        if (!color) {
            document.getElementById("boardMatchAlert").classList.add("hidden");
            return;
        }

        try {
            const url = `/wood-boards/board-info?color_code=${encodeURIComponent(color)}&wood_board_type_id=${typeId || ""}`;
            const res = await fetch(url);
            const data = await res.json();

            if (data.success && (data.board || data.price)) {
                document.getElementById("boardMatchAlert").classList.remove("hidden");
                const computedDisplayName = String(data.computed_name || color).replace(/\bACRYLIC\s+FOIL\b/gi, "FOIL");
                let matchText = `✓ Tìm thấy trong Bảng giá: ${computedDisplayName}`;
                if (data.price_group) {
                    const cleanGroup = String(data.price_group).replace(/\bACRYLIC\s+FOIL\b/gi, "FOIL");
                    matchText += ` (Nhóm: ${cleanGroup})`;
                }
                document.getElementById("boardMatchText").textContent = matchText;

                if (data.price && data.price.price_board > 0) {
                    document.getElementById("boardMatchPrice").textContent = new Intl.NumberFormat("vi-VN").format(data.price.price_board) + "đ";
                } else {
                    document.getElementById("boardMatchPrice").textContent = "";
                }

                if (data.computed_code) {
                    document.getElementById("f_board_code").value = data.computed_code;
                }
                if (data.computed_thickness) {
                    document.getElementById("f_thickness").value = data.computed_thickness;
                }
            } else {
                document.getElementById("boardMatchAlert").classList.add("hidden");
            }
        } catch (e) {
            console.error("Lookup error:", e);
        }
    }

    const DEFAULT_TYPE_ID = {{ $defaultTypeId }};

    // ─── Type Shortcuts ──────────────────────────────────
    function selectTypeShortcut(id) {
        const typeSelect = document.getElementById("f_wood_board_type_id");
        if (typeSelect) {
            typeSelect.value = id;
            const opt = typeSelect.selectedOptions[0];
            if (opt) {
                document.getElementById("f_board_type").value = opt.getAttribute("data-name") || "";
            }
        }
        updateTypeButtonsUI(id);
        onColorCodeOrTypeChange();
    }

    function onTypeSelectChange() {
        const typeSelect = document.getElementById("f_wood_board_type_id");
        const val = typeSelect ? typeSelect.value : "";
        const opt = typeSelect ? typeSelect.selectedOptions[0] : null;
        if (opt) {
            document.getElementById("f_board_type").value = opt.getAttribute("data-name") || "";
        }
        updateTypeButtonsUI(val);
        onColorCodeOrTypeChange();
    }

    function updateTypeButtonsUI(activeId) {
        document.querySelectorAll(".type-shortcut-btn").forEach(btn => {
            const tid = btn.getAttribute("data-type-id");
            if (tid && String(tid) === String(activeId)) {
                btn.className = "type-shortcut-btn px-1.5 py-1.5 rounded-lg border text-[11px] font-bold text-center transition-all bg-emerald-600 text-white border-emerald-600 shadow-xs";
            } else {
                btn.className = "type-shortcut-btn px-1.5 py-1.5 rounded-lg border text-[11px] font-bold text-center transition-all bg-white dark:bg-neutral-800 text-neutral-700 dark:text-neutral-300 border-neutral-300 dark:border-neutral-700 hover:bg-neutral-50";
            }
        });
    }

    // ─── Size Presets & Swap ──────────────────────────────
    function setSizePreset(h, w) {
        const hInput = document.getElementById("f_height");
        const wInput = document.getElementById("f_width");
        hInput.value = h;
        wInput.value = w;
        [hInput, wInput].forEach(el => {
            el.classList.add("ring-2", "ring-orange-400");
            setTimeout(() => el.classList.remove("ring-2", "ring-orange-400"), 300);
        });
    }

    function swapDimensions() {
        const hInput = document.getElementById("f_height");
        const wInput = document.getElementById("f_width");
        const temp = hInput.value;
        hInput.value = wInput.value;
        wInput.value = temp;
        [hInput, wInput].forEach(el => {
            el.classList.add("ring-2", "ring-orange-400");
            setTimeout(() => el.classList.remove("ring-2", "ring-orange-400"), 300);
        });
        showToast("Đã đảo chiều Cao ⇄ Rộng!");
    }

    // ─── Quantity & Location Shortcuts ─────────────────────
    function setQty(val) {
        document.getElementById("f_quantity").value = val;
    }

    function adjustQty(delta) {
        const q = document.getElementById("f_quantity");
        q.value = Math.max(1, (parseInt(q.value) || 0) + delta);
    }

    function setLocation(loc) {
        document.getElementById("f_location").value = loc;
    }

    // ─── Status Presets ───────────────────────────────────
    function setStatusPreset(status) {
        document.getElementById("f_status").value = status;
        ["available", "reserved", "used"].forEach(s => {
            const btn = document.getElementById("btnStatus_" + s);
            if (!btn) return;
            if (s === status) {
                if (s === "available") btn.className = "px-2 py-2 rounded-xl border text-xs font-bold text-center transition-all bg-emerald-600 text-white border-emerald-600 shadow-xs flex items-center justify-center gap-1";
                else if (s === "reserved") btn.className = "px-2 py-2 rounded-xl border text-xs font-bold text-center transition-all bg-amber-600 text-white border-amber-600 shadow-xs flex items-center justify-center gap-1";
                else btn.className = "px-2 py-2 rounded-xl border text-xs font-bold text-center transition-all bg-neutral-700 text-white border-neutral-700 shadow-xs flex items-center justify-center gap-1";
            } else {
                btn.className = "px-2 py-2 rounded-xl border text-xs font-bold text-center transition-all bg-white dark:bg-neutral-800 text-neutral-600 dark:text-neutral-300 border-neutral-300 dark:border-neutral-700 flex items-center justify-center gap-1 hover:bg-neutral-50";
            }
        });
    }

    // ─── Quick 1-Click Status Cycle on Table ──────────────
    async function cycleStockStatus(id, currentStatus) {
        const order = ["available", "reserved", "used"];
        const currentIndex = order.indexOf(currentStatus);
        const nextStatus = order[(currentIndex + 1) % order.length];

        const cell = document.getElementById("statusCell_" + id);
        if (cell) cell.style.opacity = "0.5";

        try {
            const res = await fetch(`/dc-stocks/${id}/status`, {
                method: "PATCH",
                headers: { "Content-Type": "application/json", "X-CSRF-TOKEN": CSRF, "Accept": "application/json" },
                body: JSON.stringify({ status: nextStatus })
            });
            const data = await res.json();
            if (data.success) {
                let badgeHtml = "";
                let label = "";
                if (nextStatus === "available") {
                    label = "Còn hàng";
                    badgeHtml = `
                        <button type="button" onclick="cycleStockStatus(${id}, '${nextStatus}')" class="group inline-flex items-center text-left focus:outline-none" title="Click để đổi nhanh trạng thái: Còn hàng ➜ Đã đặt ➜ Đã dùng">
                            <span class="inline-flex items-center gap-1.5 text-xs font-semibold px-2 py-0.5 rounded-full bg-emerald-100 dark:bg-emerald-950/30 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800/50 group-hover:ring-2 group-hover:ring-emerald-400 transition-all cursor-pointer">
                                <span class="status-dot status-available"></span> Còn hàng
                                <iconify-icon icon="lucide:refresh-cw" class="text-[10px] opacity-40 group-hover:opacity-100 transition-opacity"></iconify-icon>
                            </span>
                        </button>`;
                } else if (nextStatus === "reserved") {
                    label = "Đã đặt";
                    badgeHtml = `
                        <button type="button" onclick="cycleStockStatus(${id}, '${nextStatus}')" class="group inline-flex items-center text-left focus:outline-none" title="Click để đổi nhanh trạng thái: Còn hàng ➜ Đã đặt ➜ Đã dùng">
                            <span class="inline-flex items-center gap-1.5 text-xs font-semibold px-2 py-0.5 rounded-full bg-amber-100 dark:bg-amber-950/30 text-amber-700 dark:text-amber-400 border border-amber-200 dark:border-amber-800/50 group-hover:ring-2 group-hover:ring-amber-400 transition-all cursor-pointer">
                                <span class="status-dot status-reserved"></span> Đã đặt
                                <iconify-icon icon="lucide:refresh-cw" class="text-[10px] opacity-40 group-hover:opacity-100 transition-opacity"></iconify-icon>
                            </span>
                        </button>`;
                } else {
                    label = "Đã dùng";
                    badgeHtml = `
                        <button type="button" onclick="cycleStockStatus(${id}, '${nextStatus}')" class="group inline-flex items-center text-left focus:outline-none" title="Click để đổi nhanh trạng thái: Còn hàng ➜ Đã đặt ➜ Đã dùng">
                            <span class="inline-flex items-center gap-1.5 text-xs font-semibold px-2 py-0.5 rounded-full bg-neutral-100 dark:bg-neutral-800 text-neutral-500 dark:text-neutral-400 border border-neutral-200 dark:border-neutral-700 group-hover:ring-2 group-hover:ring-neutral-400 transition-all cursor-pointer">
                                <span class="status-dot status-used"></span> Đã dùng
                                <iconify-icon icon="lucide:refresh-cw" class="text-[10px] opacity-40 group-hover:opacity-100 transition-opacity"></iconify-icon>
                            </span>
                        </button>`;
                }
                if (cell) {
                    cell.innerHTML = badgeHtml;
                    cell.style.opacity = "1";
                }
                showToast(`Đã chuyển trạng thái sang: "${label}"`);
            } else {
                if (cell) cell.style.opacity = "1";
                showToast(data.message || "Không thể cập nhật trạng thái!", "error");
            }
        } catch (e) {
            if (cell) cell.style.opacity = "1";
            showToast("Lỗi kết nối máy chủ!", "error");
        }
    }

    // ─── Open Add Modal ───────────────────────────────────
    function openAddModal() {
        document.getElementById("modalTitle").innerHTML = `<iconify-icon icon="lucide:plus-circle" class="text-orange-500 text-lg"></iconify-icon> Thêm tấm dư vào Kho DC`;
        document.getElementById("saveBtnText").textContent = "Lưu vào Kho DC";
        document.getElementById("stockId").value = "";
        document.getElementById("f_color_code").value = "";
        selectTypeShortcut(DEFAULT_TYPE_ID);
        document.getElementById("f_board_code").value = "";
        document.getElementById("f_thickness").value = "17mm";
        document.getElementById("f_note").value = "";
        document.getElementById("f_height").value = "";
        document.getElementById("f_width").value = "";
        document.getElementById("f_quantity").value = 1;
        document.getElementById("f_location").value = "";
        setStatusPreset("available");
        document.getElementById("boardMatchAlert").classList.add("hidden");
        openModal("dcStockModal");
        setTimeout(() => document.getElementById("f_color_code").focus(), 200);
    }

    function resolveBoardTypeSelectId(item) {
        let targetTypeId = item.wood_board_type_id;
        const typeSelect = document.getElementById("f_wood_board_type_id");
        if (!targetTypeId && item.board_type && typeSelect) {
            const itemTypeNorm = String(item.board_type).replace(/\bACRYLIC\s+FOIL\b/gi, "FOIL").toLowerCase();
            for (let i = 0; i < typeSelect.options.length; i++) {
                const optName = (typeSelect.options[i].getAttribute("data-name") || "").toLowerCase();
                const optRaw = (typeSelect.options[i].getAttribute("data-raw-name") || "").toLowerCase();
                if (optName === itemTypeNorm || optRaw === item.board_type.toLowerCase() || optName.includes(itemTypeNorm) || itemTypeNorm.includes(optName)) {
                    targetTypeId = typeSelect.options[i].value;
                    break;
                }
            }
        }
        return targetTypeId;
    }

    // ─── Duplicate Stock (Tạo tấm tương tự) ───────────────
    function duplicateStock(item) {
        openAddModal();
        document.getElementById("modalTitle").innerHTML = `<iconify-icon icon="solar:copy-bold" class="text-sky-500 text-lg"></iconify-icon> Nhân bản tấm dư (Tạo tương tự)`;
        document.getElementById("f_color_code").value = item.color_code || "";

        selectTypeShortcut(resolveBoardTypeSelectId(item) || DEFAULT_TYPE_ID);

        document.getElementById("f_board_code").value = item.board_code || item.color_code;
        document.getElementById("f_thickness").value = item.thickness || "17mm";
        document.getElementById("f_height").value = item.height || "";
        document.getElementById("f_width").value = item.width || "";
        document.getElementById("f_quantity").value = 1;
        document.getElementById("f_location").value = item.location || "";
        document.getElementById("f_note").value = item.note || "";
        setStatusPreset("available");

        onColorCodeOrTypeChange();
        showToast("Đã nhân bản thông tin tấm ván, hãy chỉnh sửa kích thước hoặc số lượng rồi lưu!");
    }

    // ─── Open Edit Modal ──────────────────────────────────
    function openEditModal(item) {
        document.getElementById("modalTitle").innerHTML = `<iconify-icon icon="lucide:edit-2" class="text-orange-500 text-lg"></iconify-icon> Chỉnh sửa tấm dư`;
        document.getElementById("saveBtnText").textContent = "Lưu thay đổi";
        document.getElementById("stockId").value = item.id;
        document.getElementById("f_color_code").value = item.color_code;

        selectTypeShortcut(resolveBoardTypeSelectId(item) || DEFAULT_TYPE_ID);

        if (item.board_type) {
            document.getElementById("f_board_type").value = String(item.board_type).replace(/\bACRYLIC\s+FOIL\b/gi, "FOIL");
        }
        document.getElementById("f_board_code").value = item.board_code || item.color_code;
        document.getElementById("f_thickness").value = item.thickness || "17mm";

        document.getElementById("f_note").value = item.note || "";
        document.getElementById("f_height").value = item.height;
        document.getElementById("f_width").value = item.width;
        document.getElementById("f_quantity").value = item.quantity;
        document.getElementById("f_location").value = item.location || "";
        setStatusPreset(item.status || "available");
        document.getElementById("boardMatchAlert").classList.add("hidden");
        openModal("dcStockModal");
    }

    // ─── Submit Form ──────────────────────────────────────
    document.getElementById("dcStockForm").addEventListener("submit", async function(e) {
        e.preventDefault();
        const id = document.getElementById("stockId").value;
        const url = id ? `/dc-stocks/${id}` : "/dc-stocks";
        const method = id ? "PUT" : "POST";
        const btn = document.getElementById("saveBtn");
        const btnText = document.getElementById("saveBtnText");

        const typeSelect = document.getElementById("f_wood_board_type_id");
        const selectedOpt = typeSelect ? typeSelect.selectedOptions[0] : null;
        const typeName = selectedOpt ? (selectedOpt.getAttribute("data-name") || "") : "";

        const payload = {
            color_code         : document.getElementById("f_color_code").value.trim().toUpperCase(),
            wood_board_type_id : typeSelect && typeSelect.value ? parseInt(typeSelect.value) : null,
            board_type         : typeName || document.getElementById("f_board_type").value.trim(),
            board_code         : document.getElementById("f_board_code").value.trim().toUpperCase(),
            thickness          : document.getElementById("f_thickness").value.trim(),
            note               : document.getElementById("f_note").value.trim(),
            height             : parseInt(document.getElementById("f_height").value),
            width              : parseInt(document.getElementById("f_width").value),
            quantity           : parseInt(document.getElementById("f_quantity").value),
            location           : document.getElementById("f_location").value.trim().toUpperCase(),
            status             : document.getElementById("f_status").value,
        };

        if (!payload.color_code || !payload.height || !payload.width || !payload.quantity) {
            showToast("Vui lòng điền đầy đủ thông tin bắt buộc!", "error"); return;
        }

        btn.disabled = true;
        btnText.textContent = "Đang lưu...";

        try {
            const res = await fetch(url, {
                method,
                headers: { "Content-Type": "application/json", "X-CSRF-TOKEN": CSRF, "Accept": "application/json" },
                body: JSON.stringify(payload)
            });
            const data = await res.json();
            if (data.success) {
                showToast(data.message);
                closeModal("dcStockModal");
                setTimeout(() => location.reload(), 800);
            } else {
                showToast(data.message || "Có lỗi xảy ra!", "error");
            }
        } catch (err) {
            showToast("Không thể kết nối đến máy chủ!", "error");
        } finally {
            btn.disabled = false;
            btnText.textContent = id ? "Lưu thay đổi" : "Lưu vào Kho DC";
        }
    });

    // ─── Delete ───────────────────────────────────────────
    async function deleteStock(id) {
        if (!confirm("Xóa tấm này khỏi Kho DC?")) return;
        try {
            const res = await fetch(`/dc-stocks/${id}`, {
                method: "DELETE",
                headers: { "X-CSRF-TOKEN": CSRF, "Accept": "application/json" }
            });
            const data = await res.json();
            if (data.success) {
                showToast(data.message);
                const row = document.querySelector(`tr[data-id="${id}"]`);
                if (row) { row.style.opacity = "0"; row.style.transition = "opacity 0.3s"; setTimeout(() => row.remove(), 300); }
            } else {
                showToast("Xóa thất bại!", "error");
            }
        } catch (err) {
            showToast("Không thể kết nối đến máy chủ!", "error");
        }
    }

    // ─── Keyboard Shortcuts ───────────────────────────────
    document.addEventListener("keydown", function(e) {
        // Alt + N: Mở form thêm tấm dư
        if (e.altKey && (e.key === "n" || e.key === "N")) {
            e.preventDefault();
            openAddModal();
            return;
        }
        // Phím N khi không đang focus ô gõ phím
        if ((e.key === "n" || e.key === "N") && !["INPUT", "TEXTAREA", "SELECT"].includes(document.activeElement.tagName)) {
            const modal = document.querySelector("[name='dcStockModal']");
            if (!modal || modal.classList.contains("hidden")) {
                e.preventDefault();
                openAddModal();
            }
        }
    });

    // ─── Dropdown Tiện ích ──────────
    function toggleDcUtilitiesDropdown(e) {
        if (e) e.stopPropagation();
        const menu = document.getElementById('dcUtilitiesDropdown');
        const btn = document.getElementById('btnDcUtilities');
        if (!menu || !btn) return;

        if (menu.parentElement !== document.body) {
            document.body.appendChild(menu);
        }

        const isHidden = menu.classList.contains('hidden');
        if (!isHidden) {
            closeDcUtilitiesDropdown();
            return;
        }

        menu.classList.remove('hidden');
        btn.setAttribute('aria-expanded', 'true');

        const rect = btn.getBoundingClientRect();
        const menuWidth = menu.offsetWidth || 240;
        const left = Math.max(8, Math.min(rect.right - menuWidth, window.innerWidth - menuWidth - 8));
        const top = Math.min(rect.bottom + 6, window.innerHeight - menu.offsetHeight - 8);
        menu.style.left = left + 'px';
        menu.style.top = top + 'px';
    }

    function closeDcUtilitiesDropdown() {
        const menu = document.getElementById('dcUtilitiesDropdown');
        const btn = document.getElementById('btnDcUtilities');
        if (menu) menu.classList.add('hidden');
        if (btn) btn.setAttribute('aria-expanded', 'false');
    }

    function openDcColumnToggle(e) {
        if (e) e.stopPropagation();
        closeDcUtilitiesDropdown();
        const colBtn = document.querySelector('#dcUtilitiesWrap .table-col-toggle-btn');
        if (colBtn) {
            setTimeout(() => colBtn.click(), 0);
        }
    }

    document.addEventListener('click', function (e) {
        if (!e.target.closest('#dcUtilitiesDropdown') && !e.target.closest('#btnDcUtilities')) {
            closeDcUtilitiesDropdown();
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeDcUtilitiesDropdown();
        }
    });

    // ─── Chuẩn hóa loại ván và mã SKU theo ghi chú ──────────
    async function confirmNormalizeTypes() {
        closeDcUtilitiesDropdown();
        if (!confirm("Hệ thống sẽ quét toàn bộ kho DC và tự động chuẩn hóa MÃ MÀU (MDF / PVC ➔ GV, VD: MDF59.TP ➔ GV59, GV113**.TP.PVC.1M ➔ GV113**.TP.PVC), LOẠI VÁN và MÃ SKU theo chuẩn form.\n\nBạn có chắc chắn muốn thực hiện?")) {
            return;
        }

        const btn = document.getElementById('btnNormalizeTypes');
        const utilBtn = document.getElementById('btnDcUtilities');
        const originalHtml = btn ? btn.innerHTML : '';
        const originalUtilHtml = utilBtn ? utilBtn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<iconify-icon icon="lucide:loader" class="animate-spin text-base"></iconify-icon> <span>Đang xử lý...</span>';
        }
        if (utilBtn) {
            utilBtn.disabled = true;
            utilBtn.innerHTML = '<iconify-icon icon="lucide:loader" class="animate-spin text-base text-purple-600"></iconify-icon> <span>Đang xử lý...</span>';
        }

        try {
            const response = await fetch('{{ route("dc-stocks.normalize-types") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': CSRF,
                    'Accept': 'application/json'
                }
            });

            const res = await response.json();
            if (res.success) {
                alert(res.message);
                window.location.reload();
            } else {
                alert('Có lỗi xảy ra: ' + (res.message || 'Không xác định'));
            }
        } catch (e) {
            console.error(e);
            alert('Lỗi kết nối máy chủ: ' + e.message);
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = originalHtml;
            }
            if (utilBtn) {
                utilBtn.disabled = false;
                utilBtn.innerHTML = originalUtilHtml;
            }
        }
    }

    // ─── Đồng bộ mã màu chuẩn từ Bảng giá /wood-boards ──────────
    async function confirmSyncWoodBoards() {
        closeDcUtilitiesDropdown();
        if (!confirm("Hệ thống sẽ đối chiếu toàn bộ Kho DC với Bảng giá tấm (/wood-boards) để chuẩn hóa mã màu và mã SKU về đúng chuẩn (ví dụ GV113 thành GV113**).\n\nBạn có chắc chắn muốn thực hiện?")) {
            return;
        }

        const btn = document.getElementById('btnSyncWoodBoards');
        const utilBtn = document.getElementById('btnDcUtilities');
        const originalHtml = btn ? btn.innerHTML : '';
        const originalUtilHtml = utilBtn ? utilBtn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<iconify-icon icon="lucide:loader" class="animate-spin text-base"></iconify-icon> <span>Đang đồng bộ...</span>';
        }
        if (utilBtn) {
            utilBtn.disabled = true;
            utilBtn.innerHTML = '<iconify-icon icon="lucide:loader" class="animate-spin text-base text-indigo-600"></iconify-icon> <span>Đang đồng bộ...</span>';
        }

        try {
            const response = await fetch('{{ route("dc-stocks.sync-wood-boards") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': CSRF,
                    'Accept': 'application/json'
                }
            });

            const res = await response.json();
            if (res.success) {
                alert(res.message);
                window.location.reload();
            } else {
                alert('Có lỗi xảy ra: ' + (res.message || 'Không xác định'));
            }
        } catch (e) {
            console.error(e);
            alert('Lỗi kết nối máy chủ: ' + e.message);
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = originalHtml;
            }
            if (utilBtn) {
                utilBtn.disabled = false;
                utilBtn.innerHTML = originalUtilHtml;
            }
        }
    }

    // ─── Modal Dán từ Excel (Copy - Paste) ────────────────
    function openPasteModal() {
        openModal('pasteDcModal');
        setTimeout(() => {
            const el = document.getElementById('pasteInput');
            if (el) el.focus();
        }, 150);
    }

    function parseExcelPaste(text) {
        if (!text || !text.trim()) return [];
        const lines = text.split(/\r?\n/).map(l => l.trimEnd()).filter(l => l.length > 0);
        if (lines.length === 0) return [];

        let headerRowIdx = -1;
        let colMap = { code: 0, height: 1, width: 2, qty: 3, loc: 4, note: -1 };

        // Kiểm tra 3 dòng đầu để phát hiện dòng tiêu đề
        for (let i = 0; i < Math.min(lines.length, 3); i++) {
            const parts = lines[i].split('\t').map(p => p.trim());
            let matches = 0;
            let tempMap = {};

            parts.forEach((p, idx) => {
                const lower = p.toLowerCase()
                    .normalize('NFD').replace(/[\u0300-\u036f]/g, ''); // Bỏ dấu tiếng Việt
                if (lower.includes('ma hang') || lower.includes('ma van') || lower.includes('ma mau') || lower === 'ma' || lower === 'sku') {
                    tempMap.code = idx; matches++;
                } else if (lower.includes('cao') || lower.includes('dai') || lower === 'h' || lower === 'length') {
                    tempMap.height = idx; matches++;
                } else if (lower.includes('rong') || lower === 'w' || lower === 'width') {
                    tempMap.width = idx; matches++;
                } else if (lower.includes('so luong') || lower === 'sl' || lower === 'qty') {
                    tempMap.qty = idx; matches++;
                } else if (lower.includes('vi tri') || lower.includes('kho') || lower === 'loc') {
                    tempMap.loc = idx; matches++;
                } else if (lower.includes('ghi chu') || lower.includes('note')) {
                    tempMap.note = idx;
                }
            });

            if (matches >= 2) {
                headerRowIdx = i;
                colMap = { ...colMap, ...tempMap };
                break;
            }
        }

        // Nếu không có tiêu đề, phân tích cấu trúc dòng dữ liệu đầu tiên
        if (headerRowIdx === -1) {
            const firstRowParts = lines[0].split('\t').map(p => p.trim());
            // Cấu trúc 6 cột có cột B trống (MÃ HÀNG - [TRỐNG] - CAO - RỘNG - SỐ LƯỢNG - VỊ TRÍ)
            if (firstRowParts.length >= 6 && (!firstRowParts[1] || isNaN(firstRowParts[1])) && !isNaN(firstRowParts[2]) && !isNaN(firstRowParts[3])) {
                colMap = { code: 0, height: 2, width: 3, qty: 4, loc: 5, note: -1 };
            } else if (firstRowParts.length >= 5 && !isNaN(firstRowParts[1]) && !isNaN(firstRowParts[2])) {
                colMap = { code: 0, height: 1, width: 2, qty: 3, loc: 4, note: -1 };
            }
        }

        const startIdx = headerRowIdx >= 0 ? headerRowIdx + 1 : 0;
        const items = [];
        let prevCode = '';

        for (let i = startIdx; i < lines.length; i++) {
            let parts = lines[i].split('\t').map(p => p.trim());
            if (parts.length === 1 && (parts[0].includes(',') || parts[0].includes(';'))) {
                parts = lines[i].split(/[,;]/).map(p => p.trim());
            }

            if (parts.length === 0 || parts.every(p => p === '')) continue;

            let rawCode = colMap.code >= 0 && parts[colMap.code] !== undefined ? parts[colMap.code] : '';
            let heightStr = colMap.height >= 0 && parts[colMap.height] !== undefined ? parts[colMap.height].replace(/[^\d.]/g, '') : '';
            let widthStr = colMap.width >= 0 && parts[colMap.width] !== undefined ? parts[colMap.width].replace(/[^\d.]/g, '') : '';
            let qtyStr = colMap.qty >= 0 && parts[colMap.qty] !== undefined ? parts[colMap.qty].replace(/[^\d.]/g, '') : '1';
            let location = colMap.loc >= 0 && parts[colMap.loc] !== undefined ? parts[colMap.loc] : '';
            let note = colMap.note >= 0 && parts[colMap.note] !== undefined ? parts[colMap.note] : '';

            let height = parseFloat(heightStr) || 0;
            let width = parseFloat(widthStr) || 0;
            let qty = parseInt(qtyStr) || 1;

            if (height <= 0 || width <= 0) continue;

            // Kế thừa mã hàng từ dòng trên nếu để trống
            let code = rawCode || prevCode;
            if (rawCode) prevCode = rawCode;

            if (!code) continue;

            items.push({
                color_code: code,
                height: height,
                width: width,
                quantity: qty,
                location: location,
                note: note
            });
        }

        return items;
    }

    function handlePasteInput(rawText) {
        const lineCount = rawText ? rawText.trim().split(/\r?\n/).filter(l => l.trim()).length : 0;
        const lineCountEl = document.getElementById('pasteLineCount');
        if (lineCountEl) {
            lineCountEl.textContent = lineCount > 0 ? `Đã nhận ${lineCount} dòng dữ liệu thô` : 'Chưa có dữ liệu';
        }

        const items = parseExcelPaste(rawText);
        renderPastePreview(items);
    }

    function renderPastePreview(items) {
        const tbody = document.getElementById('pastePreviewTbody');
        const badge = document.getElementById('parsedBadge');
        const totalQtyEl = document.getElementById('pasteTotalQty');
        const saveBtn = document.getElementById('btnSaveBatchPasted');

        if (!tbody) return;

        if (!items || items.length === 0) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="8" class="py-8 text-center text-neutral-400">
                        Vui lòng dán dữ liệu từ Excel vào ô phía trên để xem trước danh sách tấm dư.
                    </td>
                </tr>
            `;
            if (badge) badge.textContent = '0 tấm';
            if (totalQtyEl) totalQtyEl.textContent = '0';
            if (saveBtn) saveBtn.disabled = true;
            return;
        }

        let totalQty = 0;
        let html = '';

        items.forEach((item, index) => {
            const qty = parseInt(item.quantity) || 1;
            totalQty += qty;

            html += `
                <tr class="paste-row hover:bg-neutral-50/80 dark:hover:bg-neutral-800/50 transition-colors">
                    <td class="py-2 px-3 text-center text-neutral-400 font-mono text-xs stt-cell">${index + 1}</td>
                    <td class="py-1.5 px-3">
                        <input type="text" value="${escapeHtml(item.color_code || '')}" 
                            class="row-code w-full px-2 py-1 text-xs font-bold uppercase rounded border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-800 focus:ring-1 focus:ring-emerald-500" 
                            placeholder="Mã màu/hàng *" onchange="recalculatePasteTotals()">
                    </td>
                    <td class="py-1.5 px-3">
                        <input type="number" value="${item.height || ''}" 
                            class="row-height w-full px-2 py-1 text-xs text-center font-mono rounded border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-800 focus:ring-1 focus:ring-emerald-500" 
                            placeholder="Cao *" min="1" onchange="recalculatePasteTotals()">
                    </td>
                    <td class="py-1.5 px-3">
                        <input type="number" value="${item.width || ''}" 
                            class="row-width w-full px-2 py-1 text-xs text-center font-mono rounded border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-800 focus:ring-1 focus:ring-emerald-500" 
                            placeholder="Rộng *" min="1" onchange="recalculatePasteTotals()">
                    </td>
                    <td class="py-1.5 px-3">
                        <input type="number" value="${qty}" 
                            class="row-qty w-full px-2 py-1 text-xs text-center font-bold text-emerald-700 rounded border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-800 focus:ring-1 focus:ring-emerald-500" 
                            min="1" onchange="recalculatePasteTotals()">
                    </td>
                    <td class="py-1.5 px-3">
                        <input type="text" value="${escapeHtml(item.location || '')}" 
                            class="row-location w-full px-2 py-1 text-xs rounded border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-800 focus:ring-1 focus:ring-emerald-500" 
                            placeholder="Vị trí kệ...">
                    </td>
                    <td class="py-1.5 px-3">
                        <input type="text" value="${escapeHtml(item.note || '')}" 
                            class="row-note w-full px-2 py-1 text-xs rounded border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-800 focus:ring-1 focus:ring-emerald-500" 
                            placeholder="Ghi chú...">
                    </td>
                    <td class="py-1.5 px-3 text-center">
                        <button type="button" onclick="removePasteRow(this)" 
                            class="text-neutral-400 hover:text-danger-600 p-1 rounded transition-colors" title="Xóa dòng này">
                            <iconify-icon icon="solar:trash-bin-trash-bold" class="text-sm"></iconify-icon>
                        </button>
                    </td>
                </tr>
            `;
        });

        tbody.innerHTML = html;
        if (badge) badge.textContent = `${items.length} quy cách (${totalQty} tấm)`;
        if (totalQtyEl) totalQtyEl.textContent = totalQty;
        if (saveBtn) saveBtn.disabled = items.length === 0;
    }

    function recalculatePasteTotals() {
        const rows = document.querySelectorAll('#pastePreviewTbody tr.paste-row');
        let totalQty = 0;
        let validRows = 0;

        rows.forEach((r, idx) => {
            const sttCell = r.querySelector('.stt-cell');
            if (sttCell) sttCell.textContent = idx + 1;

            const code = r.querySelector('.row-code')?.value.trim();
            const h = parseFloat(r.querySelector('.row-height')?.value) || 0;
            const w = parseFloat(r.querySelector('.row-width')?.value) || 0;
            const q = parseInt(r.querySelector('.row-qty')?.value) || 0;

            if (code && h > 0 && w > 0 && q > 0) {
                validRows++;
                totalQty += q;
            }
        });

        const badge = document.getElementById('parsedBadge');
        const totalQtyEl = document.getElementById('pasteTotalQty');
        const saveBtn = document.getElementById('btnSaveBatchPasted');

        if (badge) badge.textContent = `${rows.length} quy cách (${totalQty} tấm)`;
        if (totalQtyEl) totalQtyEl.textContent = totalQty;
        if (saveBtn) saveBtn.disabled = (validRows === 0);
    }

    function addBlankRowToPasteTable() {
        const tbody = document.getElementById('pastePreviewTbody');
        if (!tbody) return;

        if (tbody.querySelector('td[colspan="8"]')) {
            tbody.innerHTML = '';
        }

        const count = tbody.querySelectorAll('tr.paste-row').length + 1;
        const tr = document.createElement('tr');
        tr.className = 'paste-row hover:bg-neutral-50/80 dark:hover:bg-neutral-800/50 transition-colors';
        tr.innerHTML = `
            <td class="py-2 px-3 text-center text-neutral-400 font-mono text-xs stt-cell">${count}</td>
            <td class="py-1.5 px-3">
                <input type="text" value="" 
                    class="row-code w-full px-2 py-1 text-xs font-bold uppercase rounded border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-800 focus:ring-1 focus:ring-emerald-500" 
                    placeholder="Mã màu/hàng *" onchange="recalculatePasteTotals()">
            </td>
            <td class="py-1.5 px-3">
                <input type="number" value="" 
                    class="row-height w-full px-2 py-1 text-xs text-center font-mono rounded border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-800 focus:ring-1 focus:ring-emerald-500" 
                    placeholder="Cao *" min="1" onchange="recalculatePasteTotals()">
            </td>
            <td class="py-1.5 px-3">
                <input type="number" value="" 
                    class="row-width w-full px-2 py-1 text-xs text-center font-mono rounded border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-800 focus:ring-1 focus:ring-emerald-500" 
                    placeholder="Rộng *" min="1" onchange="recalculatePasteTotals()">
            </td>
            <td class="py-1.5 px-3">
                <input type="number" value="1" 
                    class="row-qty w-full px-2 py-1 text-xs text-center font-bold text-emerald-700 rounded border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-800 focus:ring-1 focus:ring-emerald-500" 
                    min="1" onchange="recalculatePasteTotals()">
            </td>
            <td class="py-1.5 px-3">
                <input type="text" value="" 
                    class="row-location w-full px-2 py-1 text-xs rounded border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-800 focus:ring-1 focus:ring-emerald-500" 
                    placeholder="Vị trí kệ...">
            </td>
            <td class="py-1.5 px-3">
                <input type="text" value="" 
                    class="row-note w-full px-2 py-1 text-xs rounded border border-neutral-300 dark:border-neutral-700 bg-white dark:bg-neutral-800 focus:ring-1 focus:ring-emerald-500" 
                    placeholder="Ghi chú...">
            </td>
            <td class="py-1.5 px-3 text-center">
                <button type="button" onclick="removePasteRow(this)" 
                    class="text-neutral-400 hover:text-danger-600 p-1 rounded transition-colors" title="Xóa dòng này">
                    <iconify-icon icon="solar:trash-bin-trash-bold" class="text-sm"></iconify-icon>
                </button>
            </td>
        `;
        tbody.appendChild(tr);
        recalculatePasteTotals();
        tr.querySelector('.row-code')?.focus();
    }

    function removePasteRow(btn) {
        const row = btn.closest('tr.paste-row');
        if (row) {
            row.remove();
            const rows = document.querySelectorAll('#pastePreviewTbody tr.paste-row');
            if (rows.length === 0) {
                renderPastePreview([]);
            } else {
                recalculatePasteTotals();
            }
        }
    }

    function clearPasteTable() {
        const input = document.getElementById('pasteInput');
        if (input) input.value = '';
        const lineCountEl = document.getElementById('pasteLineCount');
        if (lineCountEl) lineCountEl.textContent = 'Chưa có dữ liệu';
        renderPastePreview([]);
    }

    function pasteSampleData() {
        const sample = "MÃ HÀNG\t\tCAO\tRỘNG\tSỐ LƯỢNG\tVỊ TRÍ\nMDF04\t\t960\t760\t1\tD1.39\nMDF23\t\t2400\t330\t1\tD1.39\nMdf56\t\t1000\t670\t1\tD1.39\nMDF72\t\t1320\t1200\t1\tD1.45\nMdf133\t\t2400\t560\t1\tD1.39\nMDF05\t\t940\t420\t1\tD1.6\nMDF122\t\t400\t660\t1\tC6\n\t\t1100\t480\t1\tC1";
        const input = document.getElementById('pasteInput');
        if (input) {
            input.value = sample;
            handlePasteInput(sample);
        }
    }

    async function saveBatchPastedDc() {
        const rows = document.querySelectorAll('#pastePreviewTbody tr.paste-row');
        const items = [];
        let errors = [];

        rows.forEach((r, idx) => {
            const code = r.querySelector('.row-code')?.value.trim();
            const h = parseFloat(r.querySelector('.row-height')?.value) || 0;
            const w = parseFloat(r.querySelector('.row-width')?.value) || 0;
            const q = parseInt(r.querySelector('.row-qty')?.value) || 1;
            const loc = r.querySelector('.row-location')?.value.trim() || '';
            const note = r.querySelector('.row-note')?.value.trim() || '';

            if (!code) {
                errors.push(`Dòng ${idx + 1}: Thiếu mã hàng/màu`);
            } else if (h <= 0 || w <= 0) {
                errors.push(`Dòng ${idx + 1} (${code}): Kích thước Cao và Rộng phải lớn hơn 0`);
            } else {
                items.push({
                    color_code: code,
                    height: h,
                    width: w,
                    quantity: q,
                    location: loc,
                    note: note
                });
            }
        });

        if (errors.length > 0) {
            alert("Vui lòng kiểm tra lại dữ liệu:\n- " + errors.slice(0, 5).join("\n- ") + (errors.length > 5 ? `\n... và ${errors.length - 5} lỗi khác` : ''));
            return;
        }

        if (items.length === 0) {
            showToast('Chưa có tấm ván nào hợp lệ để lưu!', 'error');
            return;
        }

        const btn = document.getElementById('btnSaveBatchPasted');
        const originalHtml = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<iconify-icon icon="lucide:loader" class="animate-spin text-base"></iconify-icon> <span>Đang lưu...</span>';
        }

        try {
            const res = await fetch('{{ route("dc-stocks.batch-store") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': CSRF,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ items })
            });

            const data = await res.json();
            if (data.success) {
                showToast(data.message || `Đã lưu thành công ${items.length} tấm vào Kho DC!`);
                closeModal('pasteDcModal');
                setTimeout(() => location.reload(), 800);
            } else {
                showToast(data.message || 'Lỗi khi lưu dữ liệu!', 'error');
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = originalHtml;
                }
            }
        } catch (err) {
            console.error(err);
            showToast('Lỗi kết nối máy chủ: ' + err.message, 'error');
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = originalHtml;
            }
        }
    }

    function escapeHtml(text) {
        if (!text) return '';
        return String(text)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    // Lắng nghe sự kiện paste toàn cục khi modal dán đang mở
    document.addEventListener('paste', function(e) {
        const modal = document.querySelector("[name='pasteDcModal']");
        if (modal && !modal.classList.contains("hidden")) {
            if (document.activeElement && document.activeElement.tagName === 'INPUT') {
                return;
            }
            const pastedText = (e.clipboardData || window.clipboardData).getData('text');
            if (pastedText) {
                const input = document.getElementById('pasteInput');
                if (input && document.activeElement !== input) {
                    e.preventDefault();
                    input.value = pastedText;
                    handlePasteInput(pastedText);
                }
            }
        }
    });
</script>
@endpush
