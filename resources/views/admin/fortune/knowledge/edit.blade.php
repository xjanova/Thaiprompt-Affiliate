@extends('layouts.admin-royal')

@section('title', 'แก้ไของค์ความรู้ #' . $item->id)

@section('content')
<x-royal.page-header :title="'แก้ไของค์ความรู้ #'.$item->id" icon="fa-book" :sub="$item->title ?: null" :back="route('admin.fortune.knowledge.index')" />

<form method="POST" action="{{ route('admin.fortune.knowledge.update', $item) }}">
    @csrf
    @method('PUT')
    <section class="tr-card">
        @include('admin.fortune.knowledge._form', ['item' => $item])
    </section>
    <x-royal.savebar label="บันทึกการแก้ไข" :cancel="route('admin.fortune.knowledge.index')" />
</form>
@endsection
