@extends('layout.layout')

@php
    $title = 'Kiểm soát chất lượng (QC)';
    $subTitle = 'Quy trình';
@endphp

@section('content')
    @include('processes.partials.step_page', [
        'stepDescription' => 'Quét đơn kiểm soát QC và theo dõi số lượng đã quét, chưa quét theo từng đơn hàng.',
        'emptyText'       => 'Chưa có đơn hàng nào ở công đoạn QC.',
    ])
@endsection
