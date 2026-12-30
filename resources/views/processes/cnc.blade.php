@extends('layout.layout')

@php
    $title = $pageTitle ?? 'Cắt CNC';
    $subTitle = 'Quy trình';
@endphp

@section('content')
    @if(!empty($cncMachineLabel))
        <div class="mb-3 flex items-center gap-2">
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-extrabold {{ $cncMachineBadgeClass ?? 'bg-cyan-50 text-cyan-700 border border-cyan-200' }}">
                <iconify-icon icon="lucide:scissors" class="text-sm"></iconify-icon>
                <span>{{ $cncMachineLabel }}</span>
            </span>
        </div>
    @endif
    @include('processes.partials.step_page', [
        'stepDescription' => !empty($cncMachineLabel)
            ? "Quét đơn {$cncMachineLabel} và theo dõi số lượng đã quét, chưa quét theo từng đơn hàng."
            : 'Quét đơn cắt CNC và theo dõi số lượng đã quét, chưa quét theo từng đơn hàng.',
        'emptyText'       => !empty($cncMachineLabel)
            ? "Chưa có đơn hàng nào ở công đoạn {$cncMachineLabel}."
            : 'Chưa có đơn hàng nào ở công đoạn CNC.',
    ])
@endsection
