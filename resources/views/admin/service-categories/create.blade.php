@extends('layouts.admin-royal')

@section('title', 'เพิ่มหมวดหมู่บริการใหม่')

@section('content')
<x-royal.page-header title="เพิ่มหมวดหมู่บริการใหม่" icon="fa-folder-plus" sub="สร้างหมวดหมู่บริการใหม่สำหรับจัดกลุ่มบริการต่างๆ" :back="route('admin.service-categories.index')" />

<form action="{{ route('admin.service-categories.store') }}" method="POST" data-once>
    @csrf
    @include('admin.service-categories._form', ['category' => null])

    <div class="flex flex-wrap justify-end gap-3 mt-5">
        <a href="{{ route('admin.service-categories.index') }}" class="tr-btn">ยกเลิก</a>
        <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกหมวดหมู่</button>
    </div>
</form>
@endsection
