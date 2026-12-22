@extends('layouts.admin-royal')

@section('title', 'เพิ่มเครื่องอ่านบัตร NFC')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="เพิ่มเครื่องอ่านบัตร NFC" icon="fa-plus" sub="ลงทะเบียนเครื่องอ่านบัตรใหม่" :back="route('admin.nfc-readers.index')" class="!mb-0" />
    @include('admin.nfc-readers._form', ['reader' => null])
</div>
@endsection
