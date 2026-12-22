@extends('layouts.admin-royal')

@section('title', 'แก้ไขหมวดหมู่บริการ')

@section('content')
<x-royal.page-header title="แก้ไขหมวดหมู่บริการ" icon="fa-pen-to-square" :sub="'หมวดหมู่: '.$category->name" :back="route('admin.service-categories.index')" />

<form action="{{ route('admin.service-categories.update', $category) }}" method="POST" data-once>
    @csrf
    @method('PUT')
    @include('admin.service-categories._form', ['category' => $category])

    <x-royal.savebar label="บันทึกการเปลี่ยนแปลง" :cancel="route('admin.service-categories.index')" />
</form>
@endsection
