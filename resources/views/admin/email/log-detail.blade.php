@extends('layouts.admin-royal')

@section('title', 'รายละเอียดการส่งอีเมล')

@section('content')
<x-royal.page-header title="รายละเอียดการส่งอีเมล" icon="fa-envelope-open-text" :sub="'Log #'.$log->id" :back="route('admin.email.logs')">
    @include('admin.email._log-status', ['status' => $log->status])
</x-royal.page-header>

@php
    // ตาราง email_logs เก็บเนื้อหาไว้คอลัมน์เดียว (body) — เป็น HTML หรือข้อความล้วนก็ได้
    $body = (string) $log->body;
    $isHtml = $body !== strip_tags($body);
@endphp

<div class="grid xl:grid-cols-3 gap-4 md:gap-5 items-start">
    <div class="xl:col-span-2 space-y-4 md:space-y-5">
        @if($log->status === 'failed' && $log->error_message)
            <div class="tr-alert is-danger">
                <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
                <div><strong>ข้อความผิดพลาด</strong><p class="break-all">{{ $log->error_message }}</p></div>
            </div>
        @endif

        <x-royal.card title="ข้อมูลอีเมล" icon="fa-circle-info">
            <dl class="tr-dl">
                <div><dt>ผู้รับ</dt><dd class="break-all">{{ $log->to_email }}</dd></div>
                <div><dt>ชื่อผู้รับ</dt><dd>{{ $log->to_name ?? '—' }}</dd></div>
                <div><dt>หัวเรื่อง</dt><dd>{{ $log->subject }}</dd></div>
                @if($log->message_id)
                    <div><dt>Message ID</dt><dd class="break-all">{{ $log->message_id }}</dd></div>
                @endif
                @if($log->user)
                    <div><dt>สมาชิก</dt><dd class="break-all">{{ $log->user->name }} · {{ $log->user->email }}</dd></div>
                @endif
            </dl>
        </x-royal.card>

        <x-royal.card title="เนื้อหาอีเมล" icon="fa-code">
            @if($body === '')
                <x-royal.empty title="ไม่มีเนื้อหาที่บันทึกไว้" />
            @else
                <div x-data="{ tab: @js($isHtml ? 'html' : 'text'), copy() { navigator.clipboard.writeText(this.$refs.src.textContent).then(() => window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'success', message: 'คัดลอกเนื้อหาแล้ว' } }))) } }" class="space-y-3">
                    <div class="flex flex-wrap items-center gap-2">
                        @if($isHtml)
                            <button type="button" class="tr-btn tr-btn-sm" :class="tab === 'html' && 'tr-btn-primary'" @click="tab = 'html'">ตัวอย่าง</button>
                        @endif
                        <button type="button" class="tr-btn tr-btn-sm" :class="tab === 'text' && 'tr-btn-primary'" @click="tab = 'text'">ต้นฉบับ</button>
                        <button type="button" class="tr-btn tr-btn-sm ml-auto" @click="copy()"><i class="fas fa-copy" aria-hidden="true"></i> คัดลอก</button>
                    </div>
                    @if($isHtml)
                        {{-- sandbox ว่าง = สคริปต์ในอีเมลไม่ทำงาน และแตะหน้าแอดมินไม่ได้ --}}
                        <iframe x-show="tab === 'html'" sandbox="" srcdoc="{{ $body }}" title="ตัวอย่างอีเมล" class="w-full border border-tr-border rounded-lg" style="height:480px; background:#fff;"></iframe>
                    @endif
                    <pre x-ref="src" x-show="tab === 'text'" class="whitespace-pre-wrap break-all text-sm text-tr-ink bg-tr-sunken rounded-lg p-4 max-h-[480px] overflow-auto">{{ $body }}</pre>
                </div>
            @endif
        </x-royal.card>
    </div>

    <div class="space-y-4 md:space-y-5">
        <x-royal.card title="การส่ง" icon="fa-paper-plane">
            <dl class="tr-dl">
                <div><dt>ผู้ให้บริการ</dt><dd>{{ $log->provider ?? '—' }}</dd></div>
                <div><dt>ลองส่งซ้ำ</dt><dd class="tr-num">{{ $log->retry_count ?? 0 }} / 3</dd></div>
                <div><dt>สร้างเมื่อ</dt><dd>{{ $log->created_at?->format('d/m/Y H:i:s') ?? '—' }}</dd></div>
                @if($log->sent_at)<div><dt>ส่งเมื่อ</dt><dd>{{ $log->sent_at->format('d/m/Y H:i:s') }}</dd></div>@endif
                @if($log->opened_at)<div><dt>เปิดอ่านเมื่อ</dt><dd>{{ $log->opened_at->format('d/m/Y H:i:s') }}</dd></div>@endif
                @if($log->clicked_at)<div><dt>คลิกลิงก์เมื่อ</dt><dd>{{ $log->clicked_at->format('d/m/Y H:i:s') }}</dd></div>@endif
                @if($log->bounced_at)<div><dt>ตีกลับเมื่อ</dt><dd>{{ $log->bounced_at->format('d/m/Y H:i:s') }}</dd></div>@endif
            </dl>
        </x-royal.card>

        @if(is_array($log->metadata) && count($log->metadata) > 0)
            <x-royal.card title="Metadata" icon="fa-tags">
                <dl class="tr-dl">
                    @foreach($log->metadata as $key => $value)
                        <div><dt>{{ $key }}</dt><dd class="break-all">{{ is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value }}</dd></div>
                    @endforeach
                </dl>
            </x-royal.card>
        @endif
    </div>
</div>
@endsection
