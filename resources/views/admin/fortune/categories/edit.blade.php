@extends('layouts.admin-royal')

@section('title', 'แก้ไขหมวดหมู่การทำนาย')

@section('content')
<x-royal.page-header :title="'แก้ไข: '.$category->name" icon="fa-layer-group" :sub="'แก้ไขเมื่อ '.($category->updated_at?->format('d/m/Y H:i') ?? '-').' น.'" :back="route('admin.fortune.categories.index')" />

<div class="space-y-4 md:space-y-5">
    <form action="{{ route('admin.fortune.categories.update', $category) }}" method="POST" class="space-y-4 md:space-y-5" data-once>
        @csrf
        @method('PUT')
        @include('admin.fortune.categories._form')
        <x-royal.savebar>
            <a href="{{ route('admin.fortune.categories.index') }}" class="tr-btn">ยกเลิก</a>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกการแก้ไข</button>
        </x-royal.savebar>
    </form>

    <x-royal.card title="ลบหมวดหมู่นี้" icon="fa-triangle-exclamation">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-tr-muted">การลบจะทำให้หมวดหมู่นี้หายจากระบบ (สามารถกู้คืนได้จากฐานข้อมูล)</p>
            <form action="{{ route('admin.fortune.categories.destroy', $category) }}" method="POST" data-once
                  data-confirm="ยืนยันการลบหมวดหมู่ “{{ $category->name }}”?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                @csrf
                @method('DELETE')
                <button type="submit" class="tr-btn tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i> ลบหมวดหมู่</button>
            </form>
        </div>
    </x-royal.card>
</div>
@endsection
