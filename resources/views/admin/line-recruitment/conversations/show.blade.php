{{--
    หน้าแสดงรายละเอียดการสนทนา
    แสดงว่าบอทคุยอะไรกับผู้สมัคร แบบ Chat Interface
--}}
@extends('layouts.admin-v3')

@section('title', 'รายละเอียดการสนทนา - LINE Recruitment')

@section('content')
<div class="">
    {{-- Header --}}
    <div class="border-b border-tr-border bg-tr-surface">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-4">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-4">
                    <a href="{{ route('admin.line-recruitment.conversations') }}"
                       class="p-2 hover:bg-tr-sunken rounded-lg transition">
                        <svg class="w-5 h-5 text-tr-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                        </svg>
                    </a>
                    <div class="flex items-center gap-3">
                        <div class="w-12 h-12 rounded-full flex items-center justify-center text-tr-gold-ink font-bold text-lg bg-tr-raised border border-tr-gold-line">
                            {{ strtoupper(substr($conversation->line_user_id, -2)) }}
                        </div>
                        <div>
                            <h1 class="text-lg font-semibold text-tr-ink">
                                {{ Str::limit($conversation->line_user_id, 25) }}
                            </h1>
                            <div class="flex items-center gap-2 text-sm text-tr-muted">
                                @if($conversation->status === 'active')
                                    <span class="flex items-center text-tr-success">
                                        <span class="w-2 h-2 rounded-full mr-1 animate-pulse bg-tr-success-fill"></span>
                                        Active
                                    </span>
                                @else
                                    <span class="text-tr-muted">{{ ucfirst($conversation->status) }}</span>
                                @endif
                                <span>|</span>
                                <span>{{ $conversation->message_count }} ข้อความ</span>
                                <span>|</span>
                                <span>{{ $conversation->aiSetting->name ?? 'N/A' }}</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <form action="{{ route('admin.line-recruitment.conversations.delete', $conversation->id) }}"
                          method="POST" class="inline"
                          onsubmit="return confirm('ยืนยันการลบการสนทนานี้?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit"
                                class="px-4 py-2 text-tr-danger hover:bg-tr-danger-soft rounded-lg transition">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                            </svg>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- Chat Messages --}}
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
        <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
            {{-- Conversation Info --}}
            <div class="px-6 py-4 border-b border-tr-border bg-tr-sunken">
                <div class="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
                    <div>
                        <p class="text-tr-muted">Session ID</p>
                        <p class="font-mono text-tr-ink">{{ Str::limit($conversation->session_id, 12) }}</p>
                    </div>
                    <div>
                        <p class="text-tr-muted">เริ่มต้น</p>
                        <p class="text-tr-ink">{{ $conversation->created_at->format('d/m/Y H:i') }}</p>
                    </div>
                    <div>
                        <p class="text-tr-muted">ข้อความล่าสุด</p>
                        <p class="text-tr-ink">{{ $conversation->last_message_at?->format('d/m/Y H:i') ?? '-' }}</p>
                    </div>
                    <div>
                        <p class="text-tr-muted">AI Provider</p>
                        <p class="text-tr-ink">{{ $conversation->aiSetting->provider ?? 'N/A' }}</p>
                    </div>
                </div>
            </div>

            {{-- Messages --}}
            <div class="p-6 space-y-4 max-h-[600px] overflow-y-auto" id="messagesContainer">
                @forelse($conversation->messages as $message)
                    @if($message->role === 'user')
                        {{-- User Message --}}
                        <div class="flex justify-end">
                            <div class="max-w-[80%]">
                                <div class="text-white rounded-xl rounded-tr-md px-4 py-3 bg-tr-success-fill">
                                    <p class="whitespace-pre-wrap">{{ $message->message }}</p>
                                </div>
                                <div class="flex items-center justify-end gap-2 mt-1 text-xs text-tr-muted">
                                    <span>{{ $message->created_at->format('H:i') }}</span>
                                </div>
                            </div>
                        </div>
                    @else
                        {{-- AI/Bot Message --}}
                        <div class="flex justify-start">
                            <div class="max-w-[80%]">
                                <div class="flex items-start gap-2">
                                    <div class="w-8 h-8 rounded-full flex items-center justify-center text-tr-gold-ink text-xs flex-shrink-0 bg-tr-raised border border-tr-gold-line">
                                        AI
                                    </div>
                                    <div>
                                        <div class="text-tr-ink rounded-xl rounded-tl-md px-4 py-3 bg-tr-sunken">
                                            <p class="whitespace-pre-wrap">{{ $message->message }}</p>
                                        </div>
                                        <div class="flex items-center gap-2 mt-1 text-xs text-tr-muted">
                                            <span>{{ $message->created_at->format('H:i') }}</span>
                                            @if($message->metadata)
                                                @if(isset($message->metadata['tokens_used']))
                                                    <span>| {{ $message->metadata['tokens_used'] }} tokens</span>
                                                @endif
                                                @if(isset($message->metadata['filtered']) && $message->metadata['filtered'])
                                                    <span class="text-tr-warning">| Filtered</span>
                                                @endif
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endif
                @empty
                    <div class="text-center py-12">
                        <svg class="w-16 h-16 text-tr-muted mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                        </svg>
                        <p class="text-tr-muted">ยังไม่มีข้อความในการสนทนานี้</p>
                    </div>
                @endforelse
            </div>

            {{-- Context Info (if available) --}}
            @if($conversation->context)
                <div class="px-6 py-4 border-t border-tr-border bg-tr-sunken">
                    <h3 class="text-sm font-medium text-tr-ink mb-2">Context Data</h3>
                    <pre class="text-xs p-3 rounded-lg overflow-x-auto text-tr-muted bg-tr-sunken">{{ json_encode($conversation->context, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                </div>
            @endif
        </div>

        {{-- AI Settings Info --}}
        @if($conversation->aiSetting)
            <div class="mt-6 rounded-xl border border-tr-border p-6 bg-tr-surface">
                <h3 class="text-lg font-semibold text-tr-ink mb-4">AI Settings ที่ใช้</h3>
                <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
                    <div>
                        <p class="text-sm text-tr-muted">ชื่อ</p>
                        <p class="font-medium text-tr-ink">{{ $conversation->aiSetting->name }}</p>
                    </div>
                    <div>
                        <p class="text-sm text-tr-muted">Provider</p>
                        <p class="font-medium text-tr-ink">{{ $conversation->aiSetting->provider }}</p>
                    </div>
                    <div>
                        <p class="text-sm text-tr-muted">Model</p>
                        <p class="font-medium text-tr-ink">{{ $conversation->aiSetting->model }}</p>
                    </div>
                    <div>
                        <p class="text-sm text-tr-muted">Temperature</p>
                        <p class="font-medium text-tr-ink">{{ $conversation->aiSetting->temperature }}</p>
                    </div>
                    <div>
                        <p class="text-sm text-tr-muted">Max Tokens</p>
                        <p class="font-medium text-tr-ink">{{ $conversation->aiSetting->max_tokens }}</p>
                    </div>
                    <div>
                        <p class="text-sm text-tr-muted">Response Style</p>
                        <p class="font-medium text-tr-ink">{{ $conversation->aiSetting->response_style ?? 'friendly' }}</p>
                    </div>
                </div>
                @if($conversation->aiSetting->system_prompt)
                    <div class="mt-4">
                        <p class="text-sm text-tr-muted mb-2">System Prompt</p>
                        <div class="p-3 rounded-lg text-sm text-tr-muted bg-tr-sunken">
                            {{ Str::limit($conversation->aiSetting->system_prompt, 300) }}
                        </div>
                    </div>
                @endif
            </div>
        @endif
    </div>
</div>

@push('scripts')
<script>
    // Scroll to bottom of messages on load
    document.addEventListener('DOMContentLoaded', function() {
        const container = document.getElementById('messagesContainer');
        if (container) {
            container.scrollTop = container.scrollHeight;
        }
    });
</script>
@endpush
@endsection
