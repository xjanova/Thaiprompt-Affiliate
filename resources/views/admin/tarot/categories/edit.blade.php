@extends('layouts.admin-royal')

@section('title', 'แก้ไขหมวดหมู่ - ' . $category->name_th)

@section('content')
<x-royal.page-header title="แก้ไขหมวดหมู่" icon="fa-folder-open" :sub="$category->name_th" :back="route('admin.tarot.categories.index')" />

<div class="space-y-4 md:space-y-5">
    @include('admin.tarot._tabs')

<form action="{{ route('admin.tarot.categories.update', $category->id) }}" method="POST">
    @csrf
    @method('PUT')
    @include('admin.tarot.categories._form', ['category' => $category])
</form>

<x-royal.card title="โซนอันตราย" icon="fa-triangle-exclamation" class="mt-4">
    <form action="{{ route('admin.tarot.categories.destroy', $category->id) }}" method="POST" class="flex flex-wrap items-center justify-between gap-3"
          data-confirm="ลบหมวดหมู่ “{{ $category->name_th }}”? ประวัติการดูดวงและคำทำนายของหมวดนี้จะถูกลบไปด้วย กู้คืนไม่ได้" data-confirm-tone="danger" data-confirm-ok="ลบ">
        @csrf
        @method('DELETE')
        <p class="text-tr-muted">การลบหมวดหมู่กู้คืนไม่ได้ และลบประวัติการดูดวงกับคำทำนายของหมวดนี้ด้วย</p>
        <button type="submit" class="tr-btn tr-btn-danger"><i class="fas fa-trash" aria-hidden="true"></i> ลบหมวดหมู่</button>
    </form>
</x-royal.card>
</div>
@endsection
