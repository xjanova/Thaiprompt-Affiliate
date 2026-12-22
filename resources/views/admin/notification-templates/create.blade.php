@extends('layouts.admin-royal')

@section('title', 'สร้างเทมเพลตการแจ้งเตือน')

@section('content')
<x-royal.page-header title="สร้างเทมเพลตการแจ้งเตือน" icon="fa-file-circle-plus" sub="สร้างเทมเพลตเพื่อใช้งานซ้ำได้อย่างสะดวก" :back="route('admin.notification-templates.index')" />

<form action="{{ route('admin.notification-templates.store') }}" method="POST" class="grid xl:grid-cols-3 gap-4 md:gap-5 items-start" data-once>
    @csrf
    @include('admin.notification-templates._form', ['template' => null])
</form>
@endsection
