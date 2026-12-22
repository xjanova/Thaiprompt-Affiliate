{{--
    แก้ไข PV สินค้า — ธีม V4 (2026-12-18 ยกจาก v3) · ช่องกรอกใช้ร่วมกับหน้าเพิ่ม (_fields)
--}}
@extends('layouts.admin-royal')

@section('title', 'แก้ไข PV สินค้า')

@push('styles')
    @include('admin.mlm.partials.styles')
@endpush

@php
    $product = $productPv->product;
    $price = (float) ($product?->price ?? 0);
@endphp

@section('content')
<div class="mld">
    <x-royal.page-header title="แก้ไข PV สินค้า" icon="fa-pen" class="!mb-0" :sub="($product?->name ?? 'สินค้าถูกลบแล้ว (#'.$productPv->product_id.')').($product?->sku ? ' · SKU '.$product->sku : '').' · ราคา ฿'.number_format($price, 2)" :back="route('admin.mlm.product-pv.index')" />


    <form method="POST" action="{{ route('admin.mlm.product-pv.update', $productPv) }}" class="mld-panel"
          x-data="mldPvForm(@js([
              'pv' => old('pv_value', (float) $productPv->pv_value),
              'useGlobal' => (bool) old('use_global_rate', $productPv->use_global_rate),
              'custom' => old('custom_commission_per_pv', $productPv->custom_commission_per_pv),
              'price' => $price,
              'globalRate' => $globalRate,
          ]))"
          @submit="if (busy) { $event.preventDefault(); return; } busy = true">
        @csrf
        @method('PUT')

        <section class="tr-card">
        <x-royal.section title="ค่า PV" icon="fa-gem">
            @include('admin.mlm.product-pv._fields', ['pv' => $productPv, 'globalRate' => $globalRate])
                </x-royal.section>
        </section>

        <div class="tr-savebar">
            <span class="flex-1"></span>
            <a href="{{ route('admin.mlm.product-pv.index') }}" class="tr-btn">ยกเลิก</a>
            <button type="submit" class="tr-btn tr-btn-primary" :disabled="busy">
                <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i> บันทึก
            </button>
        </div>
    </form>
</div>
@endsection
