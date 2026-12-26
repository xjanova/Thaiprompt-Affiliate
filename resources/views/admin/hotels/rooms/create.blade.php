@extends('layouts.admin-royal')

@section('title', 'เพิ่มห้องพัก - ' . $hotel->name)

@section('content')
<x-royal.page-header title="เพิ่มห้องพักใหม่" icon="fa-bed" :sub="$hotel->name" :back="route('admin.hotels.rooms.index', $hotel->id)">
</x-royal.page-header>

<form action="{{ route('admin.hotels.rooms.store', $hotel->id) }}" method="POST" enctype="multipart/form-data" x-data="roomForm()" data-once>
    @csrf
    @include('admin.hotels.rooms._form', ['roomType' => null])
</form>
@endsection
