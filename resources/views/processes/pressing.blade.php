@extends('layout.layout')

@php
    $title = 'Ép ván';
    $subTitle = 'Quy trình';
@endphp

@section('content')
    @include('processes.partials.step_page', [
        'stepDescription' => 'Quét đơn ép ván và theo dõi số lượng đã quét, chưa quét theo từng đơn hàng.',
        'emptyText'       => 'Chưa có đơn hàng nào ở công đoạn ép ván.',
    ])
@endsection
