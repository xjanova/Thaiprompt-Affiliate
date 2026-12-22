@extends('layouts.admin-royal')

@section('title', 'อัปโหลดรูปกติกาใหม่')

@section('content')
<x-royal.page-header title="อัปโหลดรูปกติกาใหม่" icon="fa-file-contract" :back="route('admin.fortune.consent.index')" />

<form action="{{ route('admin.fortune.consent.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4 md:space-y-5" data-once>
    @csrf
    @include('admin.fortune.consent._form', ['image' => null])
    <x-royal.savebar>
        <a href="{{ route('admin.fortune.consent.index') }}" class="tr-btn">ยกเลิก</a>
        <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-cloud-arrow-up" aria-hidden="true"></i> อัปโหลด</button>
    </x-royal.savebar>
</form>
@endsection
