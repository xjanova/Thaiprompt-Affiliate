@extends('layouts.admin-royal')

@section('title', 'เพิ่มสินค้า Official Shop')

@section('content')
<x-royal.page-header title="เพิ่มสินค้าร้านทางการ" icon="fa-plus" sub="สินค้าที่แพลตฟอร์มขายเอง ไม่มีค่า GP">
        <a href="{{ route('admin.official-shop.products.index') }}" class="tr-btn"><i class="fas fa-arrow-left" aria-hidden="true"></i> กลับรายการ</a>
    </x-royal.page-header>

    <section class="tr-card">@include('admin.official-shop._tabs', ['current' => 'products'])</section>

<div class="space-y-4 md:space-y-5">

    @include('admin.official-shop.products.partials.form', [
        'product' => null,
        'action' => route('admin.official-shop.products.store'),
        'method' => 'POST',
    ])
</div>
@endsection
