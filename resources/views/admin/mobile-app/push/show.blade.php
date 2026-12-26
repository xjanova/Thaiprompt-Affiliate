@extends('layouts.admin-royal')

@section('title', 'รายละเอียด Push Notification')

@section('content')
<x-royal.page-header title="รายละเอียด Push Notification" icon="fa-bullhorn" :back="route('admin.mobile-app.push.index')" />

<div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
    <x-royal.card title="ข้อความ" icon="fa-message" class="xl:col-span-2">
        <p class="text-lg font-semibold">{{ $push->title }}</p>
        <p class="mt-2 whitespace-pre-line">{{ $push->body }}</p>
        @if($push->image)
            <p class="tr-hint mt-3 break-all"><i class="fas fa-image" aria-hidden="true"></i> รูปภาพ: {{ $push->image }}</p>
        @endif
        @if($push->data['action_url'] ?? null)
            <p class="tr-hint mt-1 break-all"><i class="fas fa-link" aria-hidden="true"></i> เปิดลิงก์: {{ $push->data['action_url'] }}</p>
        @endif
    </x-royal.card>

    <x-royal.card title="การส่ง" icon="fa-circle-info">
        <dl class="tr-dl">
            <div><dt>สถานะ</dt><dd>{{ $push->status_text }}</dd></div>
            <div><dt>ส่งถึง</dt><dd>{{ $push->target_platform === 'all' ? 'ทุกเครื่อง' : strtoupper($push->target_platform) }}</dd></div>
            <div><dt>สำเร็จ</dt><dd class="tr-num">{{ number_format((int) $push->success_count) }}</dd></div>
            <div><dt>ไม่สำเร็จ</dt><dd class="tr-num">{{ number_format((int) $push->failure_count) }}</dd></div>
            <div><dt>ตั้งเวลา</dt><dd>{{ $push->scheduled_at?->format('d/m/Y H:i') ?? '-' }}</dd></div>
            <div><dt>ส่งเมื่อ</dt><dd>{{ $push->sent_at?->format('d/m/Y H:i') ?? '-' }}</dd></div>
            <div><dt>สร้างโดย</dt><dd>{{ $push->creator?->name ?? '-' }}</dd></div>
            <div><dt>สร้างเมื่อ</dt><dd>{{ $push->created_at->format('d/m/Y H:i') }}</dd></div>
        </dl>
    </x-royal.card>
</div>
@endsection
