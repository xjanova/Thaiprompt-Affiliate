@extends('layouts.admin-royal')

@section('title', 'สร้าง Cashback Setting')

@section('content')
<x-royal.page-header title="สร้าง Cashback Setting ใหม่" icon="fa-rotate-left" sub="กำหนดเงื่อนไขและอัตรา Cashback" :back="route('admin.cashback.index')" />

<div class="space-y-4 md:space-y-5">
    <form action="{{ route('admin.cashback.store') }}" method="POST" x-data="{ type: @js(old('type', 'global')), valueType: @js(old('value_type', 'percentage')) }">
        @csrf

        <section class="tr-card">
            @include('admin.cashback._form', ['cashback' => null])
            <x-royal.section title="คำแนะนำ" icon="fa-lightbulb">
                <ul class="list-disc pl-5 space-y-1.5 m-0">
            <li><strong>Global Cashback:</strong> ใช้กับทุกสินค้า เหมาะสำหรับโปรโมชันทั่วไป</li>
            <li><strong>Product Cashback:</strong> ใช้กับสินค้าเฉพาะ เหมาะสำหรับสินค้าพิเศษ</li>
            <li><strong>Percentage:</strong> คิดเป็น % จากยอดซื้อ เช่น 5% ของ 1,000 = 50 บาท</li>
            <li><strong>Fixed Amount:</strong> คืนเงินเท่ากันทุกคำสั่งซื้อ เช่น คืน 100 บาททุกครั้ง</li>
            <li><strong>ยอดขั้นต่ำ:</strong> กำหนดยอดซื้อขั้นต่ำเพื่อได้รับ Cashback</li>
            <li><strong>Cashback สูงสุด:</strong> จำกัด Cashback สูงสุดต่อคำสั่งซื้อ (ใช้กับ % เพื่อป้องกันการคืนมากเกินไป)</li>
        </ul>
            </x-royal.section>
        </section>

        <x-royal.savebar label="บันทึก" :cancel="route('admin.cashback.index')" />
    </form>

</div>
@endsection
