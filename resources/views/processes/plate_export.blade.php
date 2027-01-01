@extends('layout.layout')

@php
    $title = 'Xuất tấm';
    $subTitle = 'Quy trình';
@endphp

@section('content')
    @include('processes.partials.step_page', [
        'stepDescription' => 'Chỉ quét mã QR tem tấm để ghi nhận xuất tấm và tổng hợp số lượng mã QR xuất trong ngày.',
        'emptyText'       => 'Chưa có đơn hàng nào ở mục xuất tấm.',
    ])
@endsection
