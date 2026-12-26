@extends('layouts.admin-royal')

@section('title', 'เพิ่มโรงแรมใหม่')

@section('content')
<x-royal.page-header title="เพิ่มโรงแรมใหม่" icon="fa-hotel" sub="กรอกข้อมูลโรงแรมทั้งหมดเพื่อเพิ่มเข้าสู่ระบบ" :back="route('admin.hotels.index')">
</x-royal.page-header>

<form action="{{ route('admin.hotels.store') }}" method="POST" enctype="multipart/form-data" id="hotelForm" x-data="hotelForm()">
    @csrf
    @include('admin.hotels._form', ['hotel' => null])
</form>
@endsection
