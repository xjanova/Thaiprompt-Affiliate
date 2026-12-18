{{--
    แก้ไข PV สินค้า — ธีม V4 (2026-12-18 ยกจาก v3) · ช่องกรอกใช้ร่วมกับหน้าเพิ่ม (_fields)
--}}
@extends('layouts.admin-v4')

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
    <div class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · PV สินค้า · แก้ไข</div>
            <h1 class="mld-title">แก้ไข PV สินค้า</h1>
            <p class="mld-sub">{{ $product?->name ?? 'สินค้าถูกลบแล้ว (#'.$productPv->product_id.')' }}{{ $product?->sku ? ' · SKU '.$product->sku : '' }} · ราคา ฿{{ number_format($price, 2) }}</p>
        </div>
        <div class="mld-actions">
            <a href="{{ route('admin.mlm.product-pv.index') }}" class="tp-btn"><i class="fas fa-arrow-left"></i> กลับรายการ</a>
        </div>
    </div>

    @if(session('error'))
        <div class="mld-alert mld-alert--warn"><i class="fas fa-circle-info"></i><div>{{ session('error') }}</div></div>
    @endif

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

        <div class="tp-card mld-card mld-card--pv">
            <div class="mld-h"><span><i class="fas fa-gem"></i> ค่า PV</span></div>
            @include('admin.mlm.product-pv._fields', ['pv' => $productPv, 'globalRate' => $globalRate])
        </div>

        <div class="mld-actions">
            <button type="submit" class="tp-btn tp-btn-primary" :disabled="busy">
                <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i> บันทึก
            </button>
            <a href="{{ route('admin.mlm.product-pv.index') }}" class="tp-btn">ยกเลิก</a>
        </div>
    </form>
</div>
@endsection
