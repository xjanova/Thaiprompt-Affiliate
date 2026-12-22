@extends('layouts.admin-royal')

@section('title', 'รายละเอียดการสนทนา - LINE AI Bot')

@section('content')
@php
    $msgs = $conversation->messages->sortBy('created_at');
    $u = $conversation->user;
@endphp
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header :title="'การสนทนา #'.$conversation->id" icon="fa-comments" :sub="($u->line_display_name ?? $u->name ?? 'ผู้ใช้ไม่ระบุชื่อ').' · '.($conversation->aiSetting->name ?? 'ไม่ระบุ AI')" :back="route('admin.line-bot.ai.conversations')" />

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="ข้อความ" :value="number_format($msgs->count())" icon="fa-envelope" />
        <x-royal.kpi label="รวม Token" :value="number_format($msgs->sum('tokens_used'))" icon="fa-coins" tone="warning" />
        <x-royal.kpi label="เวลาตอบเฉลี่ย" :value="number_format((float) $msgs->where('role', 'assistant')->avg('response_time'), 2)" unit="วินาที" icon="fa-gauge-high" tone="info" />
        <x-royal.kpi label="ระยะเวลาสนทนา" :value="$conversation->created_at->diffForHumans($conversation->updated_at, true)" icon="fa-hourglass-half" tone="success" />
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
        <x-royal.card title="ข้อความในบทสนทนา" icon="fa-comment-dots" class="xl:col-span-2">
            <div class="space-y-3 max-h-[70vh] overflow-y-auto">
                @forelse($msgs as $message)
                    <div class="flex {{ $message->role === 'user' ? 'justify-end' : 'justify-start' }}">
                        <div class="max-w-[85%] xl:max-w-[70%]">
                            <div class="rounded-xl px-4 py-2.5 border break-words whitespace-pre-line {{ $message->role === 'user' ? 'bg-tr-success-soft border-tr-success' : 'bg-tr-sunken border-tr-border' }}">{{ $message->message }}</div>
                            <p class="tr-hint mt-1 mb-0 {{ $message->role === 'user' ? 'text-right' : '' }}">
                                <i class="fas {{ $message->role === 'user' ? 'fa-user' : 'fa-robot' }}" aria-hidden="true"></i>
                                {{ $message->role === 'user' ? 'ลูกค้า' : ($message->role === 'system' ? 'ระบบ' : 'AI') }} · {{ $message->created_at->format('d/m H:i') }}
                                @if($message->tokens_used) · {{ number_format($message->tokens_used) }} token @endif
                                @if($message->response_time) · {{ number_format($message->response_time, 2) }} วินาที @endif
                            </p>
                        </div>
                    </div>
                @empty
                    <x-royal.empty icon="fa-comment-slash" title="ยังไม่มีข้อความ" />
                @endforelse
            </div>
        </x-royal.card>

        <div class="space-y-4 md:space-y-5">
            <x-royal.card title="ข้อมูลผู้ใช้" icon="fa-user">
                @if($u)
                    <dl class="tr-dl">
                        <div><dt>ชื่อ</dt><dd>{{ $u->line_display_name ?? $u->name }}</dd></div>
                        <div><dt>LINE ID</dt><dd class="tr-code break-all">{{ $u->line_user_id }}</dd></div>
                        @if($u->email)<div><dt>อีเมล</dt><dd class="break-all">{{ $u->email }}</dd></div>@endif
                        <div><dt>สมาชิกเมื่อ</dt><dd>{{ $u->created_at->format('d/m/Y') }}</dd></div>
                    </dl>
                @else
                    <x-royal.empty icon="fa-user-slash" title="ไม่พบข้อมูลสมาชิก" :text="$conversation->line_user_id" />
                @endif
            </x-royal.card>

            <x-royal.card title="การตั้งค่า AI" icon="fa-robot">
                @if($ai = $conversation->aiSetting)
                    <dl class="tr-dl">
                        <div><dt>ชื่อ</dt><dd>{{ $ai->name }}</dd></div>
                        <div><dt>Provider</dt><dd>{{ strtoupper($ai->provider) }}</dd></div>
                        <div><dt>โมเดล</dt><dd class="tr-code break-all">{{ $ai->model }}</dd></div>
                        <div><dt>Temperature</dt><dd class="tr-num">{{ $ai->temperature }}</dd></div>
                        <div><dt>Token สูงสุด</dt><dd class="tr-num">{{ number_format($ai->max_tokens) }}</dd></div>
                        @if($ai->enable_conversation_history)<div><dt>จำข้อความ</dt><dd class="tr-num">{{ $ai->conversation_memory_limit ?? 10 }}</dd></div>@endif
                    </dl>
                @else
                    <x-royal.empty icon="fa-robot" title="ไม่พบการตั้งค่า AI" />
                @endif
            </x-royal.card>

            <x-royal.card title="ข้อมูลเพิ่มเติม" icon="fa-circle-info">
                <dl class="tr-dl">
                    <div><dt>สถานะ</dt><dd>@if($conversation->status === 'active')<x-royal.status value="active" label="กำลังคุย" />@else<x-royal.status value="closed" label="จบแล้ว" />@endif</dd></div>
                    <div><dt>สร้างเมื่อ</dt><dd>{{ $conversation->created_at->format('d/m/Y H:i') }}</dd></div>
                    <div><dt>อัปเดตล่าสุด</dt><dd>{{ $conversation->updated_at->format('d/m/Y H:i') }}</dd></div>
                </dl>
            </x-royal.card>
        </div>
    </div>
</div>
@endsection
