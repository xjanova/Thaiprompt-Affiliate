{{--
    กำหนด PV สินค้า — ธีม V4 (2026-12-18 ยกจาก v3)
    เลือกสินค้าด้วยการค้นหา (?q=) แทน dropdown ที่โหลดสินค้าทั้งร้าน · ไม่มีช่องเลือกแผน (ระบบแผนเดียว — controller ใส่ให้)
--}}
@extends('layouts.admin-royal')

@section('title', 'กำหนด PV สินค้า')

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
<div class="min-w-0 space-y-4 md:space-y-5">
    <x-royal.page-header title="กำหนด PV สินค้า" icon="fa-tags" class="!mb-0" sub="เลือกสินค้าที่ยังไม่ได้กำหนด PV แล้วใส่ค่า PV ต่อชิ้น — สินค้าหนึ่งชิ้นมี PV ได้ค่าเดียว ใช้กับทั้งระบบ" :back="route('admin.mlm.product-pv.index')" />

    @unless($hasPlan)
        <div class="tr-alert is-warning"><i class="fas fa-triangle-exclamation"></i><div>ยังไม่มีแผนคอมมิชชันในระบบ — <a class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold" href="{{ route('admin.mlm.settings.index') }}">ตั้งค่าสายงาน</a> ก่อน</div></div>
    @endunless

    {{-- ===== ค้นหาสินค้า (ฟอร์ม GET แยก ไม่ซ้อนในฟอร์มบันทึก) ===== --}}
    <div class="tr-card tr-card-body">
        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span><i class="fas fa-magnifying-glass"></i> 1. เลือกสินค้า</span><small>แสดง 30 รายการล่าสุดที่ยังไม่มี PV</small></div>
        <form method="GET" action="{{ route('admin.mlm.product-pv.create') }}" class="grid gap-3.5 items-end grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))]">
            <label class="flex flex-col gap-1.5 min-w-0">
                <span class="tr-label">ค้นหาสินค้า</span>
                <input type="search" name="q" value="{{ $q }}" class="tr-input" placeholder="ชื่อสินค้า · SKU · รหัสสินค้า">
            </label>
            <div class="flex flex-wrap gap-2"><button type="submit" class="tr-btn"><i class="fas fa-magnifying-glass"></i> ค้นหา</button></div>
        </form>
    </div>

    <form method="POST" action="{{ route('admin.mlm.product-pv.store') }}" class="space-y-4"
          x-data="mldPvForm(@js([
              'pv' => old('pv_value', ''),
              'useGlobal' => (bool) old('use_global_rate', true),
              'custom' => old('custom_commission_per_pv', ''),
              'price' => $oldPrice,
              'globalRate' => $globalRate,
          ]))"
          @submit="if (busy) { $event.preventDefault(); return; } busy = true">
        @csrf

        <div class="tr-card tr-card-body">
            @error('product_id')<p class="tr-error">{{ $message }}</p>@enderror
            @if($list->isEmpty())
                <p class="text-center text-tr-muted py-4 px-2">
                    {{ $q !== '' ? 'ไม่พบสินค้าที่ยังไม่มี PV ตรงกับ “'.$q.'”' : 'สินค้าทุกชิ้นกำหนด PV แล้ว' }}
                </p>
            @else
                <div class="grid gap-2.5 grid-cols-[repeat(auto-fit,minmax(min(100%,200px),1fr))]">
                    @foreach($list as $product)
                        <label class="flex gap-2.5 items-start p-3 rounded-lg border border-tr-border cursor-pointer has-[:checked]:border-tr-gold-line has-[:checked]:bg-tr-raised has-[:disabled]:opacity-50 [&_input]:mt-1 [&_b]:block [&_small]:block [&_small]:text-xs [&_small]:text-tr-muted">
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

        <section class="tr-card">
        <x-royal.section title="2. ค่า PV" icon="fa-gem">
            @include('admin.mlm.product-pv._fields', ['pv' => null, 'globalRate' => $globalRate])
                </x-royal.section>
        </section>

        <div class="tr-savebar">
            <span class="flex-1"></span>
            <a href="{{ route('admin.mlm.product-pv.index') }}" class="tr-btn">ยกเลิก</a>
            <button type="submit" class="tr-btn tr-btn-primary" :disabled="busy || {{ ($hasPlan && $list->isNotEmpty()) ? 'false' : 'true' }}">
                <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i> บันทึก
            </button>
        </div>
    </form>
</div>
@endsection
