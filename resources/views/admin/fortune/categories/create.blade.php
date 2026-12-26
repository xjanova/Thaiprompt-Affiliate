@extends('layouts.admin-royal')

@section('title', 'เพิ่มหมวดหมู่การทำนาย')

@section('content')
<x-royal.page-header title="เพิ่มหมวดหมู่การทำนาย" icon="fa-layer-group" :back="route('admin.fortune.categories.index')" />

<form action="{{ route('admin.fortune.categories.store') }}" method="POST" class="space-y-4 md:space-y-5" data-once>
    @csrf
    @include('admin.fortune.categories._form', ['category' => null])
    <x-royal.savebar>
        <a href="{{ route('admin.fortune.categories.index') }}" class="tr-btn">ยกเลิก</a>
        <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกหมวดหมู่</button>
    </x-royal.savebar>
</form>
@endsection
