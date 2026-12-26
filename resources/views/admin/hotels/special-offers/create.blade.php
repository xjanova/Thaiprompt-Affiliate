@extends('layouts.admin-royal')

@section('title', 'สร้างโปรโมชั่นพิเศษ')

@section('content')
<x-royal.page-header title="สร้างโปรโมชั่นพิเศษ" icon="fa-tags" :back="route('admin.hotels.special-offers.index')" />

<form action="{{ route('admin.hotels.special-offers.store') }}" method="POST" enctype="multipart/form-data" x-data="offerForm()" data-once>
    @csrf
    @include('admin.hotels.special-offers._form', ['offer' => null])
</form>
@endsection
