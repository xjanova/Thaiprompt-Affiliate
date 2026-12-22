@extends('layouts.admin-royal')
@section('title', 'สร้าง AI Bot ใหม่')

@section('content')
<x-royal.page-header title="สร้าง AI Bot ใหม่" icon="fa-robot" sub="กำหนดค่าและปรับแต่ง AI Bot ของคุณ" :back="route('admin.ai-bots.index')" />

<form method="POST" action="{{ route('admin.ai-bots.store') }}" data-once>
    @csrf
    @include('admin.ai-bots._form', ['bot' => null, 'submitLabel' => 'สร้าง Bot', 'cancelUrl' => route('admin.ai-bots.index')])
</form>
@endsection
