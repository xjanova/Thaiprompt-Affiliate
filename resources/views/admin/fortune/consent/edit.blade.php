@extends('layouts.admin-royal')

@section('title', 'แก้ไขรูปกติกา: '.$image->name)

@section('content')
<x-royal.page-header title="แก้ไขรูปกติกา" icon="fa-file-contract" :sub="$image->name" :back="route('admin.fortune.consent.index')" />

<div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
    <form action="{{ route('admin.fortune.consent.update', $image) }}" method="POST" enctype="multipart/form-data" class="xl:col-span-2 space-y-4 md:space-y-5 min-w-0" data-once>
        @csrf
        @method('PUT')
        @include('admin.fortune.consent._form')
        <x-royal.savebar>
            <a href="{{ route('admin.fortune.consent.index') }}" class="tr-btn">ยกเลิก</a>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึก</button>
        </x-royal.savebar>
    </form>

    <aside class="min-w-0">
        <x-royal.card title="รูปปัจจุบัน" icon="fa-image">
            <img src="{{ $image->image_url }}" alt="{{ $image->name }}" class="w-full rounded-lg border border-tr-border">
            <dl class="tr-dl mt-3">
                <div><dt>ขนาดภาพ</dt><dd class="tr-num">{{ $image->width ?? '–' }}×{{ $image->height ?? '–' }}</dd></div>
                <div><dt>ขนาดไฟล์</dt><dd class="tr-num">{{ round(($image->file_size ?? 0) / 1024) }} KB</dd></div>
                <div><dt>ส่งไปแล้ว</dt><dd class="tr-num">{{ number_format($image->send_count ?? 0) }} ครั้ง</dd></div>
                <div><dt>สถานะ</dt><dd><x-royal.status :value="$image->is_active ? 'active' : 'inactive'" :label="$image->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน'" /></dd></div>
            </dl>
        </x-royal.card>
    </aside>
</div>
@endsection
