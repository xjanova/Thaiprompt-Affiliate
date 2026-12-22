@extends('layouts.admin-royal')

@section('title', 'แก้ไขห้องพัก - ' . $roomType->name)

@section('content')
<x-royal.page-header title="แก้ไขห้องพัก" icon="fa-bed" :sub="$roomType->name.' · '.$hotel->name" :back="route('admin.hotels.rooms.index', $hotel->id)">
    <a href="{{ route('admin.hotels.rooms.show', [$hotel->id, $roomType->id]) }}" class="tr-btn"><i class="fas fa-eye" aria-hidden="true"></i> ดูห้องพัก</a>
    <form action="{{ route('admin.hotels.rooms.destroy', [$hotel->id, $roomType->id]) }}" method="POST" data-confirm="คุณแน่ใจหรือไม่ที่จะลบห้องพักนี้? การกระทำนี้ไม่สามารถยกเลิกได้" data-confirm-tone="danger" data-confirm-ok="ลบ">
        @csrf
        @method('DELETE')
        <button type="submit" class="tr-btn tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i> ลบห้องพัก</button>
    </form>
</x-royal.page-header>

<form action="{{ route('admin.hotels.rooms.update', [$hotel->id, $roomType->id]) }}" method="POST" enctype="multipart/form-data" x-data="roomForm()" data-once>
    @csrf
    @method('PUT')
    @include('admin.hotels.rooms._form', ['roomType' => $roomType])
</form>
@endsection
