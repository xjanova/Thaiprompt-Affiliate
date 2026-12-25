@extends('layouts.admin-royal')
@section('title', 'แก้ไข AI Bot')

@section('content')
<x-royal.page-header title="แก้ไข AI Bot" icon="fa-pen-to-square" :sub="$bot->display_name ?: $bot->name" :back="route('admin.ai-bots.index')">
    @if($bot->is_active)<x-royal.status value="active" label="กำลังใช้งาน" />@endif
    <a href="{{ route('admin.ai-bots.show', $bot->id) }}" class="tr-btn"><i class="fas fa-eye" aria-hidden="true"></i> ดูรายละเอียด</a>
</x-royal.page-header>

{{-- เดิมแสดง Webhook URL /webhook/line/{id} ซึ่งไม่มี route นี้จริง จึงไม่แสดงแล้ว --}}
@if($bot->lineIntegration?->line_channel_id)
    <x-royal.alert tone="success" class="mb-4">บันทึก Channel ID ของ LINE OA ไว้แล้ว</x-royal.alert>
@endif

<form method="POST" action="{{ route('admin.ai-bots.update', $bot->id) }}" data-once>
    @csrf
    @method('PUT')
    @include('admin.ai-bots._form', ['bot' => $bot, 'submitLabel' => 'บันทึกการเปลี่ยนแปลง', 'cancelUrl' => route('admin.ai-bots.show', $bot->id)])
</form>
@endsection
