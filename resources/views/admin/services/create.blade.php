@extends('layouts.admin-royal')

@section('title', 'เพิ่มบริการใหม่')

@section('content')
<x-royal.page-header title="เพิ่มบริการใหม่" icon="fa-circle-plus" sub="สร้างบริการใหม่สำหรับระบบจองบริการ" :back="route('admin.services.index')" />

<div class="grid xl:grid-cols-3 gap-5 items-start">
    <form action="{{ route('admin.services.store') }}" method="POST" class="xl:col-span-2 grid gap-5 min-w-0" x-data="serviceForm()" data-once>
        @csrf
        @include('admin.services._form', ['service' => null])
        <div class="flex flex-wrap justify-end gap-3">
            <a href="{{ route('admin.services.index') }}" class="tr-btn">ยกเลิก</a>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกบริการ</button>
        </div>
    </form>

    <aside class="min-w-0">
        <x-earnings-calculator itemType="service"
            :price="(float) old('base_price', 1000)"
            :platformFee="(float) old('platform_fee_percentage', 10)"
            :providerPv="(float) old('provider_pv_percentage', 5)"
            :cashback="(float) old('cashback_percentage', 0)"
            :vat="(float) old('vat_percentage', 7)"
            :pvValue="(float) old('pv_value', 0)" />
    </aside>
</div>
@endsection
