@extends('layout.layout')
@php
    $typeLabels = [
        'acrylic' => 'Đơn hàng Acrylic',
        'glass' => 'Đơn hàng gia công cánh kính',
        'min_late' => 'Đơn hàng gia công Min-late',
        'min_late_bm' => 'Đơn hàng gia công Min-late BM',
        'Flywood' => 'Đơn hàng gia công Flywood',
        'lic' => 'Đơn hàng gia công lic',
    ];

    $typeDescriptions = [
        'acrylic' => 'Quy trình xử lý cho đơn hàng acrylic.',
        'glass' => 'Quy trình xử lý cho đơn hàng gia công cánh kính.',
        'min_late' => 'Quy trình xử lý cho đơn hàng gia công Min-late.',
        'min_late_bm' => 'Quy trình xử lý cho đơn hàng Min-late BM (tính doanh số KD).',
        'Flywood' => 'Quy trình xử lý cho đơn hàng gia công Flywood.',
        'lic' => 'Quy trình xử lý cho đơn hàng gia công lic.',
    ];
@endphp

@section('content')

    @if(isset($orderType))
        @php
            $relationSuffix = '';
            if (isset($acrylicOrder)) {
                if ($acrylicOrder->relation_type === 'rework') {
                    $relationSuffix = ' (Sửa tấm)';
                } elseif ($acrylicOrder->relation_type === 'warranty') {
                    $relationSuffix = ' (Bảo hành)';
                } elseif ($acrylicOrder->relation_type === 'additional') {
                    $relationSuffix = ' (Bổ sung)';
                } elseif ($acrylicOrder->relation_type === 'reuse') {
                    $relationSuffix = ' (Tận dụng tấm)';
                }
            }
            $isReworkCreate = (isset($acrylicOrder) && $acrylicOrder->relation_type === 'rework') || request('relation_type') === 'rework';
            if ($isReworkCreate) {
                $title = 'Đơn hàng sửa tấm';
                $subTitle = 'Tạo mới: Đơn hàng sửa tấm';
            } else {
                $title = ($typeLabels[$orderType] ?? 'Tạo đơn hàng') . $relationSuffix;
                $subTitle = 'Tạo mới: ' . ($typeLabels[$orderType] ?? ucfirst($orderType)) . $relationSuffix;
            }
            $action = route('orders.store');
            $acrylicOrder = $acrylicOrder ?? null;
            $isDraftCreate = $isDraftCreate ?? false;
        @endphp

        <div class="grid grid-cols-12">
            <div class="col-span-12">
                @include('orders._form')
            </div>
        </div>
    @else
        @php
            $title = 'Chọn loại đơn hàng';
            $subTitle = 'Chọn loại đơn hàng';
        @endphp

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6 items-stretch order-type-page__grid">
            @foreach(collect($typeLabels)->except('lic') as $type => $label)
                @php
                    $cardMeta = [
                        'acrylic' => [
                            'icon' => 'solar:box-minimalistic-bold',
                            'iconBg' => 'bg-danger-100',
                            'iconText' => 'text-danger-600',
                            'linkText' => 'text-danger-600',
                            'badge' => 'bg-danger-100 text-danger-600',
                            'button' => 'bg-danger-600 hover:bg-danger-700 text-white',
                            'reworkOutline' => 'border border-danger-600 text-danger-600 hover:bg-danger-50 bg-transparent',
                        ],
                        'glass' => [
                            'icon' => 'solar:settings-bold',
                            'iconBg' => 'bg-primary-100',
                            'iconText' => 'text-primary-600',
                            'linkText' => 'text-primary-600',
                            'badge' => 'bg-primary-100 text-primary-600',
                            'button' => 'bg-primary-600 hover:bg-primary-700 text-white',
                            'reworkOutline' => 'border border-primary-600 text-primary-600 hover:bg-primary-50 bg-transparent',
                        ],
                        'min_late' => [
                            'icon' => 'solar:document-text-bold',
                            'iconBg' => 'bg-success-100',
                            'iconText' => 'text-success-600',
                            'linkText' => 'text-success-600',
                            'badge' => 'bg-success-100 text-success-600',
                            'button' => 'bg-success-600 hover:bg-success-700 text-white',
                            'reworkOutline' => 'border border-success-600 text-success-600 hover:bg-success-50 bg-transparent',
                        ],
                        'min_late_bm' => [
                            'icon' => 'solar:document-add-bold',
                            'iconBg' => 'bg-teal-100',
                            'iconText' => 'text-teal-700',
                            'linkText' => 'text-teal-700',
                            'badge' => 'bg-teal-100 text-teal-700',
                            'button' => 'bg-teal-600 hover:bg-teal-700 text-white',
                            'reworkOutline' => 'border border-teal-600 text-teal-700 hover:bg-teal-50 bg-transparent',
                        ],
                        'Flywood' => [
                            'icon' => 'solar:layers-minimalistic-bold',
                            'iconBg' => 'bg-amber-100',
                            'iconText' => 'text-amber-600',
                            'linkText' => 'text-amber-600',
                            'badge' => 'bg-amber-100 text-amber-600',
                            'button' => 'bg-amber-600 hover:bg-amber-700 text-white',
                            'reworkOutline' => 'border border-amber-600 text-amber-600 hover:bg-amber-50 bg-transparent',
                        ],
                        'lic' => [
                            'icon' => 'solar:ruler-pen-bold',
                            'iconBg' => 'bg-purple-100',
                            'iconText' => 'text-purple-600',
                            'linkText' => 'text-purple-600',
                            'badge' => 'bg-purple-100 text-purple-600',
                            'button' => 'bg-purple-600 hover:bg-purple-700 text-white',
                            'reworkOutline' => 'border border-purple-600 text-purple-600 hover:bg-purple-50 bg-transparent',
                        ],
                    ][$type];
                @endphp
                <div class="order-type-page__item flex h-full w-full">
                    <div
                        class="card h-full w-full rounded-xl overflow-hidden border-0 order-type-card order-type-card--{{ $type }}">
                        <div class="card-body p-6 text-start flex flex-col order-type-card__body">
                            <div
                                class="w-[64px] h-[64px] inline-flex items-center justify-center {{ $cardMeta['iconBg'] }} {{ $cardMeta['iconText'] }} mb-4 rounded-xl order-type-card__icon">
                                <iconify-icon icon="{{ $cardMeta['icon'] }}"
                                    class="h5 mb-0 order-type-card__icon-symbol"></iconify-icon>
                            </div>
                            <h6 class="mb-2 text-neutral-900 fw-bold order-type-card__title">{{ $label }}</h6>
                            <p class="card-text mb-2 text-secondary-light order-type-card__description text-xs leading-relaxed">
                                {{ $typeDescriptions[$type] ?? '' }}
                            </p>
                            <div class="mt-auto pt-4 order-type-card__button-wrap flex flex-col gap-2.5 w-full">
                                <a href="{{ route('orders.create.type', $type) }}"
                                    class="btn {{ $cardMeta['button'] }} rounded-lg px-5 py-[11px] inline-flex items-center justify-center gap-2 order-type-card__button w-full font-bold shadow-sm transition-all duration-200 hover:scale-[1.01]">
                                    Chọn loại này
                                    <iconify-icon icon="iconamoon:arrow-right-2"
                                        class="text-xl order-type-card__button-icon"></iconify-icon>
                                </a>
                                <a href="{{ route('orders.create.type', $type) }}?relation_type=rework"
                                    class="btn {{ $cardMeta['reworkOutline'] }} rounded-lg px-5 py-[11px] inline-flex items-center justify-center gap-2 order-type-card__button w-full font-bold shadow-sm transition-all duration-200 hover:scale-[1.01]">
                                    Tạo đơn sửa tấm
                                    <iconify-icon icon="lucide:wrench" class="text-xl"></iconify-icon>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
        <style>
            .order-type-card__body {
                min-height: 330px;
            }
        </style>
    @endif


@endsection
