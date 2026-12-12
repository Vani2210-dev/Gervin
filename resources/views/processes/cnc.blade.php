@extends('layout.layout')

@php
    $title = 'Cắt CNC';
    $subTitle = 'Quy trình';
@endphp

@section('content')
    @include('processes.partials.step_page', [
        'stepDescription' => 'Quét đơn cắt CNC và theo dõi số lượng đã quét, chưa quét theo từng đơn hàng.',
        'emptyText'       => 'Chưa có đơn hàng nào ở công đoạn CNC.',
    ])
@endsection
