@extends('layouts.admin-v3')

@section('title', 'Broadcast Details')

@section('content')
<div class="container-fluid">
    <div class="mb-6">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.line-bot.broadcast.index') }}" class="text-tr-muted hover:text-tr-ink">
                <i class="fas fa-arrow-left"></i>
            </a>
            <div class="flex-1">
                <h1 class="text-2xl font-bold text-tr-ink">{{ $broadcast->name }}</h1>
                <p class="text-sm text-tr-muted">Broadcast Details</p>
            </div>
            <div>
                <span class="px-4 py-2 rounded-xl text-sm font-bold @if($broadcast->status === 'completed') text-tr-success bg-tr-success-soft @elseif($broadcast->status === 'sending') text-tr-info animate-pulse bg-tr-info-soft @elseif($broadcast->status === 'scheduled') text-tr-warning bg-tr-warning-soft @else text-tr-ink bg-tr-sunken @endif">
                    {{ strtoupper($broadcast->status) }}
                </span>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Main Content -->
        <div class="lg:col-span-2 space-y-6">
            <!-- Statistics -->
            <div class="grid grid-cols-3 gap-4">
                <div class="rounded-xl p-6 text-white bg-tr-navy">
                    <div class="flex items-center justify-between mb-2">
                        <i class="fas fa-users text-3xl opacity-80"></i>
                    </div>
                    <p class="text-sm opacity-90">Target Users</p>
                    <p class="text-3xl font-bold">{{ number_format($broadcast->total_recipients ?? 0) }}</p>
                </div>

                <div style="background: var(--arrow-x-success-gradient)" class="rounded-xl p-6 text-tr-ink">
                    <div class="flex items-center justify-between mb-2">
                        <i class="fas fa-check-circle text-3xl opacity-80"></i>
                    </div>
                    <p class="text-sm opacity-90">Sent</p>
                    <p class="text-3xl font-bold">{{ number_format($broadcast->sent_count) }}</p>
                </div>

                <div class="rounded-xl p-6 text-white bg-tr-navy">
                    <div class="flex items-center justify-between mb-2">
                        <i class="fas fa-exclamation-circle text-3xl opacity-80"></i>
                    </div>
                    <p class="text-sm opacity-90">Failed</p>
                    <p class="text-3xl font-bold">{{ number_format($broadcast->failed_count) }}</p>
                </div>
            </div>

            <!-- Message Content -->
            <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
                <h3 class="text-lg font-bold text-tr-ink mb-4">Message Content</h3>
                <div class="p-4 rounded-xl border border-tr-border bg-tr-sunken">
                    <p class="text-tr-ink whitespace-pre-wrap">{{ $broadcast->message }}</p>
                </div>
            </div>

            <!-- Details -->
            <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
                <h3 class="text-lg font-bold text-tr-ink mb-4">Broadcast Details</h3>
                <div class="space-y-3">
                    <div class="flex items-center justify-between py-2 border-b border-tr-border">
                        <span class="text-sm text-tr-muted">Target Type:</span>
                        <span class="font-semibold text-tr-ink">{{ ucfirst($broadcast->target_type) }}</span>
                    </div>
                    <div class="flex items-center justify-between py-2 border-b border-tr-border">
                        <span class="text-sm text-tr-muted">Message Type:</span>
                        <span class="font-semibold text-tr-ink">{{ ucfirst($broadcast->message_type) }}</span>
                    </div>
                    <div class="flex items-center justify-between py-2 border-b border-tr-border">
                        <span class="text-sm text-tr-muted">Created:</span>
                        <span class="font-semibold text-tr-ink">{{ $broadcast->created_at->format('M d, Y H:i') }}</span>
                    </div>
                    @if($broadcast->scheduled_at)
                        <div class="flex items-center justify-between py-2 border-b border-tr-border">
                            <span class="text-sm text-tr-muted">Scheduled For:</span>
                            <span class="font-semibold text-tr-ink">{{ $broadcast->scheduled_at->format('M d, Y H:i') }}</span>
                        </div>
                    @endif
                    @if($broadcast->sent_at)
                        <div class="flex items-center justify-between py-2">
                            <span class="text-sm text-tr-muted">Sent At:</span>
                            <span class="font-semibold text-tr-ink">{{ $broadcast->sent_at->format('M d, Y H:i') }}</span>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Sidebar -->
        <div class="lg:col-span-1">
            <!-- Actions -->
            @if($broadcast->status === 'draft' || $broadcast->status === 'scheduled')
                <div class="p-6 mb-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
                    <h3 class="text-lg font-bold text-tr-ink mb-4">Actions</h3>
                    <div class="space-y-3">
                        <form method="POST" action="{{ route('admin.line-bot.broadcast.send', $broadcast->id) }}" class="w-full">
                            @csrf
                            <button type="submit" onclick="return confirm('Send this broadcast now?')"
                                    class="w-full px-4 py-3 text-white rounded-xl transition font-semibold bg-tr-success-fill">
                                <i class="fas fa-paper-plane mr-2"></i>Send Now
                            </button>
                        </form>

                        <form method="POST" action="{{ route('admin.line-bot.broadcast.destroy', $broadcast->id) }}"
                              onsubmit="return confirm('Delete this broadcast?')" class="w-full">
                            @csrf
                            @method('DELETE')
                            <button type="submit"
                                    class="w-full px-4 py-3 text-tr-danger rounded-xl hover:bg-tr-danger-soft transition font-semibold bg-tr-danger-soft">
                                <i class="fas fa-trash mr-2"></i>Delete
                            </button>
                        </form>
                    </div>
                </div>
            @endif

            <!-- Progress -->
            @if($broadcast->status === 'sending' || $broadcast->status === 'completed')
                <div class="rounded-xl border border-tr-success p-6 bg-tr-success-soft">
                    <h3 class="font-bold text-tr-success mb-4">Progress</h3>
                    @if($broadcast->total_recipients > 0)
                        @php
                            $progress = ($broadcast->sent_count / $broadcast->total_recipients) * 100;
                        @endphp
                        <div class="mb-3">
                            <div class="flex justify-between text-sm mb-1">
                                <span class="text-tr-success">{{ number_format($progress, 1) }}%</span>
                                <span class="text-tr-success">{{ $broadcast->sent_count }} / {{ $broadcast->total_recipients }}</span>
                            </div>
                            <div class="w-full rounded-full h-3 bg-tr-success-soft">
                                <div class="h-3 rounded-full transition-all duration-500 bg-tr-navy"
                                     style="width: {{ $progress }}%"></div>
                            </div>
                        </div>
                    @endif

                    @if($broadcast->status === 'sending')
                        <p class="text-sm text-tr-success mt-3">
                            <i class="fas fa-sync-alt fa-spin mr-2"></i>Broadcast in progress...
                        </p>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
