@extends('layout.layout')

@php
    $title = 'Làm đẹp';
    $subTitle = 'Quy trình';
@endphp

@section('content')
    @include('processes.partials.step_page', [
        'stepDescription' => 'Quét đơn làm đẹp và theo dõi số lượng đã quét, chưa quét theo từng đơn hàng.',
        'emptyText'       => 'Chưa có đơn hàng nào ở công đoạn làm đẹp.',
    ])
@endsection
