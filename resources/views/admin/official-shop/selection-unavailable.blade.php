{{-- หน้าย่อยคัดเลือกสินค้าที่ยังไม่เปิดให้บริการ (Admin\OfficialShopSelectionController) --}}
@extends('layouts.admin-royal')

@section('title', $title)

@section('content')
<x-royal.page-header title="Official Shop" icon="fa-crown" :sub="$title" />

<div class="space-y-4 md:space-y-5">
    <section class="tr-card">
        @include('admin.official-shop._tabs', ['current' => $current])
        <x-royal.empty title="ฟีเจอร์นี้ยังไม่เปิดให้บริการ" text="ระบบคัดเลือกสินค้าอัตโนมัติยังไม่เปิดใช้ในช่วงเปิดตัว ระหว่างนี้เพิ่ม/นำเข้าสินค้าร้านทางการได้ที่หน้าสินค้า" icon="fa-wand-magic-sparkles">
            <a href="{{ route('admin.official-shop.products.index') }}" class="tr-btn tr-btn-primary"><i class="fas fa-boxes-stacked" aria-hidden="true"></i> ไปหน้าสินค้า</a>
        </x-royal.empty>
    </section>
</div>
@endsection
