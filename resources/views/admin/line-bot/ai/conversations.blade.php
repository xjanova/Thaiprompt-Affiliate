@extends('layouts.admin-v3')

@section('title', 'บทสนทนา AI Chatbot')

@section('content')
<div class="container-fluid">
    <!-- Premium Header -->
    <div class="relative mb-8 overflow-hidden rounded-xl p-10 bg-tr-navy">
        <div class="absolute inset-0 bg-[url('data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iNjAiIGhlaWdodD0iNjAiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PGRlZnM+PHBhdHRlcm4gaWQ9ImdyaWQiIHdpZHRoPSI2MCIgaGVpZ2h0PSI2MCIgcGF0dGVyblVuaXRzPSJ1c2VyU3BhY2VPblVzZSI+PHBhdGggZD0iTSAxMCAwIEwgMCAwIDAgMTAiIGZpbGw9Im5vbmUiIHN0cm9rZT0id2hpdGUiIHN0cm9rZS1vcGFjaXR5PSIwLjA1IiBzdHJva2Utd2lkdGg9IjEiLz48L3BhdHRlcm4+PC9kZWZzPjxyZWN0IHdpZHRoPSIxMDAlIiBoZWlnaHQ9IjEwMCUiIGZpbGw9InVybCgjZ3JpZCkiLz48L3N2Zz4=')] opacity-40"></div>

        <div class="relative flex items-center justify-between">
            <div class="flex-1">
                <div class="flex items-center gap-4">
                    <div class="w-16 h-16 rounded-xl flex items-center justify-center border border-tr-border bg-tr-raised">
                        <i class="fas fa-comments text-4xl text-tr-ink"></i>
                    </div>
                    <div>
                        <h1 class="text-2xl font-bold text-white mb-2 drop-shadow-lg">💬 บทสนทนา AI</h1>
                        <p class="text-white/85 text-lg font-medium">ติดตามและจัดการการสนทนากับลูกค้าผ่าน AI Chatbot</p>
                    </div>
                </div>
            </div>
            <a href="{{ route('admin.line-bot.ai.index') }}"
               class="px-6 py-3 text-tr-ink hover:glass-fusion transition-all duration-300 transform tr-card">
                <i class="fas fa-arrow-left mr-2"></i>
                <span class="font-semibold">กลับไปตั้งค่า</span>
            </a>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
        <div style="background: var(--arrow-x-accent-gradient)" class="rounded-xl p-6 text-tr-ink">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-white/85 text-sm font-medium mb-1">บทสนทนาทั้งหมด</p>
                    <h3 class="text-3xl font-bold">{{ number_format($stats['total_conversations']) }}</h3>
                </div>
                <div class="w-14 h-14 flex items-center justify-center tr-card">
                    <i class="fas fa-comments text-2xl"></i>
                </div>
            </div>
        </div>

        <div style="background: var(--arrow-x-primary-gradient)" class="rounded-xl p-6 text-tr-ink">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-white/85 text-sm font-medium mb-1">บทสนทนาวันนี้</p>
                    <h3 class="text-3xl font-bold">{{ number_format($stats['today_conversations']) }}</h3>
                </div>
                <div class="w-14 h-14 flex items-center justify-center tr-card">
                    <i class="fas fa-calendar-day text-2xl"></i>
                </div>
            </div>
        </div>

        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-white/85 text-sm font-medium mb-1">กำลังดำเนินการ</p>
                    <h3 class="text-3xl font-bold">{{ number_format($stats['active_conversations']) }}</h3>
                </div>
                <div class="w-14 h-14 flex items-center justify-center tr-card">
                    <i class="fas fa-spinner text-2xl"></i>
                </div>
            </div>
        </div>

        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-white/85 text-sm font-medium mb-1">ข้อความทั้งหมด</p>
                    <h3 class="text-3xl font-bold">{{ number_format($stats['total_messages']) }}</h3>
                </div>
                <div class="w-14 h-14 flex items-center justify-center tr-card">
                    <i class="fas fa-envelope text-2xl"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Conversations List -->
    <div class="overflow-hidden tr-card">
        <div class="px-6 py-4 border-b border-tr-border bg-tr-raised">
            <h2 class="text-xl font-bold text-tr-ink">รายการบทสนทนา</h2>
        </div>

        <div class="divide-y divide-tr-line">
            @forelse($conversations as $conversation)
                <div class="p-6 hover:bg-tr-sunken transition-colors">
                    <div class="flex items-start justify-between">
                        <div class="flex-1">
                            <div class="flex items-center gap-3 mb-2">
                                <div class="w-10 h-10 rounded-full flex items-center justify-center text-tr-gold-ink font-bold bg-tr-raised border border-tr-gold-line">
                                    {{ substr($conversation->user->name ?? 'U', 0, 1) }}
                                </div>
                                <div>
                                    <h3 class="font-bold text-tr-ink">{{ $conversation->user->name ?? 'ผู้ใช้ไม่ระบุชื่อ' }}</h3>
                                    <p class="text-sm text-tr-muted">{{ $conversation->user->email ?? 'ไม่มีอีเมล' }}</p>
                                </div>
                            </div>

                            <div class="flex items-center gap-4 text-sm text-tr-muted mt-3">
                                <span class="flex items-center gap-1">
                                    <i class="fas fa-robot text-tr-gold-ink"></i>
                                    {{ $conversation->aiSetting->name ?? 'ไม่ระบุ AI' }}
                                </span>
                                <span class="flex items-center gap-1">
                                    <i class="fas fa-clock text-tr-info"></i>
                                    {{ $conversation->created_at->diffForHumans() }}
                                </span>
                                <span class="flex items-center gap-1">
                                    <i class="fas fa-comments text-tr-success"></i>
                                    {{ $conversation->messages->count() }} ข้อความ
                                </span>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            @if($conversation->status === 'active')
                                <span class="px-3 py-1 text-tr-success rounded-full text-xs font-bold bg-tr-success-soft">
                                    <span class="w-2 h-2 rounded-full inline-block mr-1 animate-pulse bg-tr-success-fill"></span>
                                    Active
                                </span>
                            @else
                                <span class="px-3 py-1 text-tr-muted rounded-full text-xs font-semibold bg-tr-sunken">
                                    Completed
                                </span>
                            @endif

                            <a href="{{ route('admin.line-bot.ai.conversations.detail', $conversation->id) }}"
                               class="px-4 py-2 rounded-xl transition-all text-sm font-semibold bg-tr-primary text-tr-on-primary">
                                <i class="fas fa-eye mr-1"></i>ดูรายละเอียด
                            </a>
                        </div>
                    </div>
                </div>
            @empty
                <div class="p-12 text-center">
                    <div class="w-24 h-24 rounded-full flex items-center justify-center mx-auto mb-6 bg-tr-sunken">
                        <i class="fas fa-inbox text-tr-muted text-4xl"></i>
                    </div>
                    <h3 class="text-2xl font-bold text-tr-ink mb-2">ยังไม่มีบทสนทนา</h3>
                    <p class="text-tr-muted">เมื่อมีผู้ใช้สนทนากับ AI บทสนทนาจะแสดงที่นี่</p>
                </div>
            @endforelse
        </div>

        @if($conversations->hasPages())
            <div class="px-6 py-4 border-t border-tr-border bg-tr-sunken">
                {{ $conversations->links('components.royal.pagination') }}
            </div>
        @endif
    </div>
</div>
@endsection
