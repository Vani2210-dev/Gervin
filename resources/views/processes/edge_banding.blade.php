@extends('layout.layout')

@php
    $title = 'Dán cạnh';
    $subTitle = 'Quy trình';
@endphp

@section('content')
    @include('processes.partials.step_page', [
        'stepDescription' => 'Quét đơn dán cạnh và theo dõi số lượng đã quét, chưa quét theo từng đơn hàng.',
        'emptyText'       => 'Chưa có đơn hàng nào ở công đoạn dán cạnh.',
    ])
@endsection
