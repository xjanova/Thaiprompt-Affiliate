@extends('layouts.admin-royal')

@section('title', 'แก้ไขสินค้า Official Shop')

@section('content')
<x-royal.page-header :title="($product->name)" icon="fa-pen" :sub="'ขายแล้ว '.(number_format((int) $product->sales_count)).' ชิ้น · เข้าชม '.(number_format((int) $product->view_count)).' ครั้ง'">
        <a href="{{ route('admin.official-shop.products.show', $product) }}" class="tr-btn"><i class="fas fa-eye" aria-hidden="true"></i> ดูสินค้า</a>
            <a href="{{ route('admin.official-shop.products.index') }}" class="tr-btn"><i class="fas fa-arrow-left" aria-hidden="true"></i> กลับรายการ</a>
    </x-royal.page-header>

    <section class="tr-card">@include('admin.official-shop._tabs', ['current' => 'products'])</section>

<div class="space-y-4 md:space-y-5">

    @include('admin.official-shop.products.partials.form', [
        'product' => $product,
        'action' => route('admin.official-shop.products.update', $product),
        'method' => 'PUT',
    ])
</div>
@endsection
