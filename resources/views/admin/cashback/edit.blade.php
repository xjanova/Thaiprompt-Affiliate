@extends('layouts.admin-royal')

@section('title', 'แก้ไข Cashback Setting')

@section('content')
<x-royal.page-header title="แก้ไข Cashback Setting" icon="fa-rotate-left" sub="อัพเดตเงื่อนไขและอัตรา Cashback" :back="route('admin.cashback.index')" />

<div class="space-y-4 md:space-y-5">
    <x-royal.card>
        <form action="{{ route('admin.cashback.update', $cashback) }}" method="POST" class="space-y-5" x-data="{ type: @js(old('type', $cashback->type)), valueType: @js(old('value_type', $cashback->value_type)) }">
            @csrf
            @method('PUT')

            @include('admin.cashback._form', ['cashback' => $cashback])

            <hr class="tr-divider">
            <div class="flex flex-wrap justify-end gap-3">
                <a href="{{ route('admin.cashback.index') }}" class="tr-btn">ยกเลิก</a>
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกการเปลี่ยนแปลง</button>
            </div>
        </form>
    </x-royal.card>

    <x-royal.alert tone="danger" icon="fa-triangle-exclamation" title="โซนอันตราย">
        <p class="mt-1 mb-3">การลบการตั้งค่านี้จะไม่สามารถกู้คืนได้</p>
        <form action="{{ route('admin.cashback.destroy', $cashback) }}" method="POST"
              data-confirm="คุณแน่ใจหรือไม่ที่จะลบการตั้งค่านี้? การดำเนินการนี้ไม่สามารถย้อนกลับได้!" data-confirm-tone="danger" data-confirm-ok="ลบ">
            @csrf
            @method('DELETE')
            <button type="submit" class="tr-btn tr-btn-danger"><i class="fas fa-trash" aria-hidden="true"></i> ลบการตั้งค่านี้</button>
        </form>
    </x-royal.alert>
</div>
@endsection
