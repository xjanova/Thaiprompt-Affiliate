@extends('layouts.admin-royal')

@section('title', 'สร้าง Cashback Setting')

@section('content')
<x-royal.page-header title="สร้าง Cashback Setting ใหม่" icon="fa-rotate-left" sub="กำหนดเงื่อนไขและอัตรา Cashback" :back="route('admin.cashback.index')" />

<div class="space-y-4 md:space-y-5">
    <x-royal.card>
        <form action="{{ route('admin.cashback.store') }}" method="POST" class="space-y-5" x-data="{ type: @js(old('type', 'global')), valueType: @js(old('value_type', 'percentage')) }">
            @csrf

            @include('admin.cashback._form', ['cashback' => null])

            <hr class="tr-divider">
            <div class="flex flex-wrap justify-end gap-3">
                <a href="{{ route('admin.cashback.index') }}" class="tr-btn">ยกเลิก</a>
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึก</button>
            </div>
        </form>
    </x-royal.card>

    <x-royal.alert tone="info" title="คำแนะนำ">
        <ul>
            <li><strong>Global Cashback:</strong> ใช้กับทุกสินค้า เหมาะสำหรับโปรโมชันทั่วไป</li>
            <li><strong>Product Cashback:</strong> ใช้กับสินค้าเฉพาะ เหมาะสำหรับสินค้าพิเศษ</li>
            <li><strong>Percentage:</strong> คิดเป็น % จากยอดซื้อ เช่น 5% ของ 1,000 = 50 บาท</li>
            <li><strong>Fixed Amount:</strong> คืนเงินเท่ากันทุกคำสั่งซื้อ เช่น คืน 100 บาททุกครั้ง</li>
            <li><strong>ยอดขั้นต่ำ:</strong> กำหนดยอดซื้อขั้นต่ำเพื่อได้รับ Cashback</li>
            <li><strong>Cashback สูงสุด:</strong> จำกัด Cashback สูงสุดต่อคำสั่งซื้อ (ใช้กับ % เพื่อป้องกันการคืนมากเกินไป)</li>
        </ul>
    </x-royal.alert>
</div>
@endsection
