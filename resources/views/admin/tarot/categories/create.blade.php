@extends('layouts.admin-royal')

@section('title', 'สร้างหมวดหมู่ใหม่')

@section('content')
<x-royal.page-header title="สร้างหมวดหมู่ใหม่" icon="fa-folder-plus" :back="route('admin.tarot.categories.index')" />

<div class="space-y-4 md:space-y-5">
    @include('admin.tarot._tabs')

<form action="{{ route('admin.tarot.categories.store') }}" method="POST">
    @csrf
    @include('admin.tarot.categories._form', ['category' => null])
</form>
</div>
@endsection
