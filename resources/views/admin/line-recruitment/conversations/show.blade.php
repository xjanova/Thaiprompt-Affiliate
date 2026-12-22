{{--
    หน้าแสดงรายละเอียดการสนทนา
    แสดงว่าบอทคุยอะไรกับผู้สมัคร แบบ Chat Interface
--}}
@extends('layouts.admin-royal')

@section('title', 'รายละเอียดการสนทนา - LINE Recruitment')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header :title="'การสนทนา #'.$conversation->id" icon="fa-comments" :sub="Str::limit($conversation->line_user_id, 25).' · '.($conversation->aiSetting->name ?? 'ไม่ระบุ AI')" :back="route('admin.line-recruitment.conversations')">
        <form action="{{ route('admin.line-recruitment.conversations.delete', $conversation->id) }}" method="POST"
              data-confirm="ลบการสนทนานี้พร้อมข้อความทั้งหมด?" data-confirm-tone="danger" data-confirm-ok="ลบ">
            @csrf
            @method('DELETE')
            <button type="submit" class="tr-btn tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i> ลบการสนทนา</button>
        </form>
    </x-royal.page-header>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
        <x-royal.card title="ข้อความ" icon="fa-comment-dots" class="xl:col-span-2">
            <div id="messagesContainer" class="space-y-3 max-h-[70vh] overflow-y-auto">
                @forelse($conversation->messages as $message)
                    <div class="flex {{ $message->role === 'user' ? 'justify-end' : 'justify-start' }}">
                        <div class="max-w-[85%] xl:max-w-[70%]">
                            <div class="rounded-xl px-4 py-2.5 border break-words whitespace-pre-line {{ $message->role === 'user' ? 'bg-tr-success-soft border-tr-success' : 'bg-tr-sunken border-tr-border' }}">{{ $message->message }}</div>
                            <p class="tr-hint mt-1 mb-0 {{ $message->role === 'user' ? 'text-right' : '' }}">
                                <i class="fas {{ $message->role === 'user' ? 'fa-user' : 'fa-robot' }}" aria-hidden="true"></i>
                                {{ $message->role === 'user' ? 'ผู้สมัคร' : 'AI' }} · {{ $message->created_at->format('H:i') }}
                                @if(isset($message->metadata['tokens_used'])) · {{ $message->metadata['tokens_used'] }} token @endif
                                @if(! empty($message->metadata['filtered'])) · ถูกกรอง @endif
                            </p>
                        </div>
                    </div>
                @empty
                    <x-royal.empty icon="fa-comment-slash" title="ยังไม่มีข้อความในการสนทนานี้" />
                @endforelse
            </div>
        </x-royal.card>

        <div class="space-y-4 md:space-y-5 min-w-0">
            <x-royal.card title="ข้อมูลการสนทนา" icon="fa-circle-info">
                <dl class="tr-dl">
                    <div><dt>สถานะ</dt><dd>@if($conversation->status === 'active')<x-royal.status value="active" label="กำลังคุย" />@else<x-royal.status :value="$conversation->status" />@endif</dd></div>
                    <div><dt>LINE User ID</dt><dd class="tr-code break-all">{{ $conversation->line_user_id }}</dd></div>
                    <div><dt>Session ID</dt><dd class="tr-code">{{ Str::limit($conversation->session_id, 12) }}</dd></div>
                    <div><dt>จำนวนข้อความ</dt><dd class="tr-num">{{ number_format($conversation->message_count) }}</dd></div>
                    <div><dt>เริ่มต้น</dt><dd>{{ $conversation->created_at->format('d/m/Y H:i') }}</dd></div>
                    <div><dt>ข้อความล่าสุด</dt><dd>{{ $conversation->last_message_at?->format('d/m/Y H:i') ?? '—' }}</dd></div>
                </dl>
            </x-royal.card>

            @if($ai = $conversation->aiSetting)
                <x-royal.card title="AI ที่ใช้" icon="fa-robot">
                    <dl class="tr-dl">
                        <div><dt>ชื่อ</dt><dd>{{ $ai->name }}</dd></div>
                        <div><dt>Provider</dt><dd>{{ $ai->provider }}</dd></div>
                        <div><dt>โมเดล</dt><dd class="tr-code break-all">{{ $ai->model }}</dd></div>
                        <div><dt>Temperature</dt><dd class="tr-num">{{ $ai->temperature }}</dd></div>
                        <div><dt>Token สูงสุด</dt><dd class="tr-num">{{ $ai->max_tokens }}</dd></div>
                        <div><dt>สไตล์</dt><dd>{{ $ai->response_style ?? 'friendly' }}</dd></div>
                    </dl>
                    @if($ai->system_prompt)
                        <p class="tr-label mt-3">System Prompt</p>
                        <p class="tr-hint whitespace-pre-line break-words m-0">{{ Str::limit($ai->system_prompt, 300) }}</p>
                    @endif
                </x-royal.card>
            @endif

            @if($conversation->context)
                <x-royal.card title="Context Data" icon="fa-code">
                    <pre class="tr-code bg-tr-sunken rounded-xl p-3 overflow-auto max-h-64 whitespace-pre-wrap break-all m-0">{{ json_encode($conversation->context, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                </x-royal.card>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    // เลื่อนไปข้อความล่าสุด
    document.addEventListener('DOMContentLoaded', () => {
        const box = document.getElementById('messagesContainer');
        if (box) box.scrollTop = box.scrollHeight;
    });
</script>
@endpush
