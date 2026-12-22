@extends('layouts.admin-v3')

@section('title', 'Broadcast Messages')

@section('content')
<div class="container-fluid">
    {{-- Header Section พร้อม Animated Background --}}
    <div class="relative mb-8 overflow-hidden rounded-xl p-8 bg-tr-navy">
        {{-- Animated Background Pattern --}}
        <div class="absolute inset-0 bg-[url('data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iNjAiIGhlaWdodD0iNjAiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PGRlZnM+PHBhdHRlcm4gaWQ9ImdyaWQiIHdpZHRoPSI2MCIgaGVpZ2h0PSI2MCIgcGF0dGVyblVuaXRzPSJ1c2VyU3BhY2VPblVzZSI+PHBhdGggZD0iTSAxMCAwIEwgMCAwIDAgMTAiIGZpbGw9Im5vbmUiIHN0cm9rZT0id2hpdGUiIHN0cm9rZS1vcGFjaXR5PSIwLjA1IiBzdHJva2Utd2lkdGg9IjEiLz48L3BhdHRlcm4+PC9kZWZzPjxyZWN0IHdpZHRoPSIxMDAlIiBoZWlnaHQ9IjEwMCUiIGZpbGw9InVybCgjZ3JpZCkiLz48L3N2Zz4=')] opacity-30"></div>

        {{-- Floating Particles Effect --}}
        <div class="absolute inset-0">
            <div class="absolute top-10 left-20 w-2 h-2 rounded-full bg-white/15"></div>
            <div class="absolute top-32 right-32 w-3 h-3 rounded-full animate-pulse bg-tr-info-soft"></div>
            <div class="absolute bottom-16 left-1/4 w-2 h-2 rounded-full bg-tr-success-soft"></div>
        </div>

        <div class="relative flex items-center justify-between">
            <div class="flex-1">
                <div class="flex items-center gap-4 mb-3">
                    <div class="w-16 h-16 rounded-xl flex items-center justify-center border border-tr-border bg-tr-raised">
                        <i class="fas fa-bullhorn text-tr-ink text-3xl drop-shadow-lg"></i>
                    </div>
                    <div>
                        <h1 class="text-2xl font-bold text-white mb-2 drop-shadow-lg tracking-tight">📢 Broadcast Messages</h1>
                        <p class="text-white/85 text-lg font-medium">ส่งข้อความถึงผู้ใช้หลายคนพร้อมกัน</p>
                        <div class="flex items-center gap-4 mt-2">
                            <span class="text-xs px-3 py-1 rounded-full text-tr-ink font-semibold tr-card">
                                Mass Messaging • Scheduled Send
                            </span>
                        </div>
                    </div>
                </div>
            </div>
            <a href="{{ route('admin.line-bot.broadcast.create') }}"
               class="px-8 py-3 text-tr-info rounded-xl transition-all duration-300 transform font-bold flex items-center gap-2 bg-tr-raised">
                <i class="fas fa-plus-circle"></i>
                <span>สร้าง Broadcast ใหม่</span>
            </a>
        </div>
    </div>

    {{-- Alert Messages พร้อม animation --}}
    @if(session('success'))
        <div class="mb-6 border-2 border-tr-success p-6 animate-fade-in tr-card">
            <div class="flex items-center gap-4">
                <div class="w-12 h-12 rounded-full flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-check-circle text-tr-gold-ink text-xl"></i>
                </div>
                <div class="flex-1">
                    <h4 class="font-bold text-tr-success mb-1">สำเร็จ!</h4>
                    <p class="text-tr-success text-sm">{{ session('success') }}</p>
                </div>
            </div>
        </div>
    @endif

    {{-- Broadcasts List พร้อม V3 Design --}}
    <div class="space-y-6">
        @forelse($broadcasts as $broadcast)
            <div class="group p-6 transition-all duration-300 tr-card">
                <div class="flex items-start justify-between">
                    <div class="flex-1">
                        <div class="flex items-center gap-3 mb-3">
                            <div class="w-12 h-12 rounded-xl @if($broadcast->status === 'completed')  @elseif($broadcast->status === 'sending')  @elseif($broadcast->status === 'scheduled')  @else  @endif flex items-center justify-center transition-transform duration-300">
                                <i class="fas @if($broadcast->status === 'completed') fa-check-circle @elseif($broadcast->status === 'sending') fa-paper-plane @elseif($broadcast->status === 'scheduled') fa-clock @else fa-file-alt @endif text-tr-gold-ink text-xl"></i>
                            </div>
                            <div class="flex-1">
                                <h3 class="text-xl font-bold text-tr-ink">{{ $broadcast->name }}</h3>
                                <span class="inline-block mt-1 px-4 py-1 rounded-full text-xs font-bold shadow-sm @if($broadcast->status === 'completed') text-tr-success bg-tr-success-soft @elseif($broadcast->status === 'sending') text-tr-info bg-tr-info-soft @elseif($broadcast->status === 'scheduled') text-tr-warning bg-tr-warning-soft @else text-tr-ink bg-tr-raised @endif">
                                    <i class="fas fa-circle text-xs mr-1 animate-pulse"></i>{{ strtoupper($broadcast->status) }}
                                </span>
                            </div>
                        </div>

                        <p class="text-sm text-tr-muted mb-4 leading-relaxed">{{ Str::limit($broadcast->message, 150) }}</p>

                        <div class="flex flex-wrap items-center gap-4 text-sm text-tr-muted">
                            <span class="flex items-center gap-2 px-3 py-1.5 tr-card">
                                <i class="fas fa-users text-tr-info"></i>
                                <span class="font-semibold">Target:</span> {{ ucfirst($broadcast->target_type) }}
                            </span>
                            @if($broadcast->scheduled_at)
                                <span class="flex items-center gap-2 px-3 py-1.5 tr-card">
                                    <i class="fas fa-clock text-tr-warning"></i>
                                    {{ $broadcast->scheduled_at->format('M d, Y H:i') }}
                                </span>
                            @endif
                            @if($broadcast->sent_count > 0)
                                <span class="flex items-center gap-2 px-3 py-1.5 tr-card">
                                    <i class="fas fa-check text-tr-success"></i>
                                    <span class="font-semibold">Sent:</span> {{ number_format($broadcast->sent_count) }}
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="flex flex-col gap-2 ml-4">
                        @if($broadcast->status === 'draft' || $broadcast->status === 'scheduled')
                            <form method="POST" action="{{ route('admin.line-bot.broadcast.send', $broadcast->id) }}" class="inline">
                                @csrf
                                <button type="submit" onclick="return confirm('ยืนยันการส่ง broadcast นี้เลยหรือไม่?')"
                                        class="px-6 py-2.5 text-white rounded-xl transition-all duration-300 transform text-sm font-bold flex items-center gap-2 whitespace-nowrap bg-tr-success-fill">
                                    <i class="fas fa-paper-plane"></i>
                                    <span>ส่งเลย</span>
                                </button>
                            </form>
                        @endif
                        <a href="{{ route('admin.line-bot.broadcast.show', $broadcast->id) }}"
                           class="px-6 py-2.5 border-2 border-tr-info text-tr-info hover:border-tr-info transition-all duration-300 text-sm font-bold flex items-center gap-2 whitespace-nowrap tr-card">
                            <i class="fas fa-eye"></i>
                            <span>ดูรายละเอียด</span>
                        </a>
                    </div>
                </div>
            </div>
        @empty
            <div class="p-16 text-center tr-card">
                <div class="w-32 h-32 rounded-full flex items-center justify-center mx-auto mb-8 bg-tr-success-soft">
                    <i class="fas fa-bullhorn text-tr-success text-5xl"></i>
                </div>
                <h3 class="text-3xl font-bold text-tr-ink mb-3">ยังไม่มี Broadcast</h3>
                <p class="text-tr-muted mb-8 text-lg">เริ่มสร้าง broadcast message แรกของคุณเลย!</p>
                <a href="{{ route('admin.line-bot.broadcast.create') }}"
                   class="inline-block px-8 py-4 text-white rounded-xl transition-all duration-300 transform font-bold text-lg bg-tr-success-fill">
                    <i class="fas fa-plus-circle mr-2"></i>สร้าง Broadcast ใหม่
                </a>
            </div>
        @endforelse
    </div>

    @if($broadcasts->hasPages())
        <div class="mt-8">{{ $broadcasts->links('components.royal.pagination') }}</div>
    @endif
</div>
@endsection
