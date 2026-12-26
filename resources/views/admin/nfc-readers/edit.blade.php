@extends('layouts.admin-royal')

@section('title', 'แก้ไขเครื่องอ่านบัตร NFC - ' . $nfcReader->name)

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="แก้ไขเครื่องอ่านบัตร NFC" icon="fa-pen" :sub="$nfcReader->name" :back="route('admin.nfc-readers.show', $nfcReader)" class="!mb-0">
        @include('admin.nfc-readers._status', ['reader' => $nfcReader])
    </x-royal.page-header>
    @include('admin.nfc-readers._form', ['reader' => $nfcReader])
</div>
@endsection
