@extends('layouts.admin-royal')

@section('title', 'แก้ไขหมวดหมู่บริการ')

@section('content')
<x-royal.page-header title="แก้ไขหมวดหมู่บริการ" icon="fa-pen-to-square" :sub="'หมวดหมู่: '.$category->name" :back="route('admin.service-categories.index')" />

<form action="{{ route('admin.service-categories.update', $category) }}" method="POST" data-once>
    @csrf
    @method('PUT')
    @include('admin.service-categories._form', ['category' => $category])

    <div class="flex flex-wrap justify-end gap-3 mt-5">
        <a href="{{ route('admin.service-categories.index') }}" class="tr-btn">ยกเลิก</a>
        <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกการเปลี่ยนแปลง</button>
    </div>
</form>
@endsection
