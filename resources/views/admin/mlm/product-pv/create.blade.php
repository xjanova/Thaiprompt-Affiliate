{{--
    กำหนด PV สินค้า — ธีม V4 (2026-12-18 ยกจาก v3)
    เลือกสินค้าด้วยการค้นหา (?q=) แทน dropdown ที่โหลดสินค้าทั้งร้าน · ไม่มีช่องเลือกแผน (ระบบแผนเดียว — controller ใส่ให้)
--}}
@extends('layouts.admin-v4')

@section('title', 'กำหนด PV สินค้า')

@push('styles')
    @include('admin.mlm.partials.styles')
@endpush

@php
    // สินค้าที่เลือกไว้ก่อนส่งฟอร์มไม่ผ่าน — ใส่หัวรายการถ้าไม่อยู่ในผลค้นหา
    $list = $products;
    if ($selected && ! $list->contains('id', $selected->id)) {
        $list = $list->prepend($selected);
    }
    $oldId = (int) old('product_id', 0);
    $oldPrice = (float) ($list->firstWhere('id', $oldId)?->price ?? 0);
@endphp

@section('content')
<div class="mld">
    <div class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · PV สินค้า · เพิ่ม</div>
            <h1 class="mld-title">กำหนด PV สินค้า</h1>
            <p class="mld-sub">เลือกสินค้าที่ยังไม่ได้กำหนด PV แล้วใส่ค่า PV ต่อชิ้น — สินค้าหนึ่งชิ้นมี PV ได้ค่าเดียว ใช้กับทั้งระบบ</p>
        </div>
        <div class="mld-actions">
            <a href="{{ route('admin.mlm.product-pv.index') }}" class="tp-btn"><i class="fas fa-arrow-left"></i> กลับรายการ</a>
        </div>
    </div>

    @if(session('error'))
        <div class="mld-alert mld-alert--bad"><i class="fas fa-circle-exclamation"></i><div>{{ session('error') }}</div></div>
    @endif
    @unless($hasPlan)
        <div class="mld-alert mld-alert--warn"><i class="fas fa-triangle-exclamation"></i><div>ยังไม่มีแผนคอมมิชชันในระบบ — <a class="mld-link" href="{{ route('admin.mlm.settings.index') }}">ตั้งค่าสายงาน</a> ก่อน</div></div>
    @endunless

    {{-- ===== ค้นหาสินค้า (ฟอร์ม GET แยก ไม่ซ้อนในฟอร์มบันทึก) ===== --}}
    <div class="tp-card mld-card">
        <div class="mld-h"><span><i class="fas fa-magnifying-glass"></i> 1. เลือกสินค้า</span><small>แสดง 30 รายการล่าสุดที่ยังไม่มี PV</small></div>
        <form method="GET" action="{{ route('admin.mlm.product-pv.create') }}" class="mld-form">
            <label class="mld-field">
                <span class="mld-label">ค้นหาสินค้า</span>
                <input type="search" name="q" value="{{ $q }}" class="mld-input" placeholder="ชื่อสินค้า · SKU · รหัสสินค้า">
            </label>
            <div class="mld-actions"><button type="submit" class="tp-btn"><i class="fas fa-magnifying-glass"></i> ค้นหา</button></div>
        </form>
    </div>

    <form method="POST" action="{{ route('admin.mlm.product-pv.store') }}" class="mld-panel"
          x-data="mldPvForm(@js([
              'pv' => old('pv_value', ''),
              'useGlobal' => (bool) old('use_global_rate', true),
              'custom' => old('custom_commission_per_pv', ''),
              'price' => $oldPrice,
              'globalRate' => $globalRate,
          ]))"
          @submit="if (busy) { $event.preventDefault(); return; } busy = true">
        @csrf

        <div class="tp-card mld-card">
            @error('product_id')<p class="mld-err">{{ $message }}</p>@enderror
            @if($list->isEmpty())
                <p class="mld-empty">
                    {{ $q !== '' ? 'ไม่พบสินค้าที่ยังไม่มี PV ตรงกับ “'.$q.'”' : 'สินค้าทุกชิ้นกำหนด PV แล้ว' }}
                </p>
            @else
                <div class="mld-radio-cards">
                    @foreach($list as $product)
                        <label class="mld-radio-card">
                            <input type="radio" name="product_id" value="{{ $product->id }}" @checked($oldId === (int) $product->id)
                                   @change="price = {{ (float) $product->price }}" required>
                            <span>
                                <b>{{ $product->name }}</b>
                                <small>#{{ $product->id }}{{ $product->sku ? ' · SKU '.$product->sku : '' }} · ฿{{ number_format((float) $product->price, 2) }}</small>
                            </span>
                        </label>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="tp-card mld-card mld-card--pv">
            <div class="mld-h"><span><i class="fas fa-gem"></i> 2. ค่า PV</span></div>
            @include('admin.mlm.product-pv._fields', ['pv' => null, 'globalRate' => $globalRate])
        </div>

        <div class="mld-actions">
            <button type="submit" class="tp-btn tp-btn-primary" :disabled="busy || {{ ($hasPlan && $list->isNotEmpty()) ? 'false' : 'true' }}">
                <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i> บันทึก
            </button>
            <a href="{{ route('admin.mlm.product-pv.index') }}" class="tp-btn">ยกเลิก</a>
        </div>
    </form>
</div>
@endsection
