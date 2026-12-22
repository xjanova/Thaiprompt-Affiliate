@extends('layouts.admin-royal')

@section('title', 'แก้ไขโรงแรม')

@section('content')
<x-royal.page-header :title="'แก้ไขโรงแรม: '.$hotel->name" icon="fa-pen-to-square" sub="อัปเดตข้อมูลโรงแรมและการตั้งค่าต่างๆ" :back="route('admin.hotels.index')">
    <a href="{{ route('admin.hotels.show', $hotel->id) }}" class="tr-btn"><i class="fas fa-eye" aria-hidden="true"></i> ดูโรงแรม</a>
</x-royal.page-header>

<form action="{{ route('admin.hotels.update', $hotel->id) }}" method="POST" enctype="multipart/form-data" id="hotelForm" x-data="hotelForm()">
    @csrf
    @method('PUT')
    @include('admin.hotels._form', ['hotel' => $hotel])
</form>
@endsection
