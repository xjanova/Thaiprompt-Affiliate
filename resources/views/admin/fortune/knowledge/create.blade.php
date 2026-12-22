@extends('layouts.admin-royal')

@section('title', 'เพิ่มองค์ความรู้')

@section('content')
<x-royal.page-header title="เพิ่มองค์ความรู้" icon="fa-book" sub="เพิ่มความรู้ใหม่ที่ AI จะดึงไปใช้ทำนาย" :back="route('admin.fortune.knowledge.index')" />

<form method="POST" action="{{ route('admin.fortune.knowledge.store') }}" data-once>
    @csrf
    <section class="tr-card">
        @include('admin.fortune.knowledge._form', ['item' => null])
    </section>
    <x-royal.savebar label="บันทึก" :cancel="route('admin.fortune.knowledge.index')" />
</form>
@endsection
