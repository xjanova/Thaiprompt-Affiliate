@extends('layouts.admin-royal')

@section('title', 'แก้ไขเทมเพลตการแจ้งเตือน')

@section('content')
<x-royal.page-header title="แก้ไขเทมเพลต" icon="fa-file-pen" :sub="$template->name" :back="route('admin.notification-templates.index')" />

<form action="{{ route('admin.notification-templates.update', $template->id) }}" method="POST" class="grid xl:grid-cols-3 gap-4 md:gap-5 items-start" data-once>
    @csrf
    @method('PUT')
    @include('admin.notification-templates._form', ['template' => $template])
</form>
@endsection
