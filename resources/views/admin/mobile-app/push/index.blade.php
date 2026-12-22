@extends('layouts.admin-v3')

@section('title', 'Push Notifications')

@section('content')
<div class="">
    {{-- Header --}}
    <div class="flex flex-col md:flex-row md:items-center md:justify-between mb-8">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
                <span class="text-4xl">📢</span>
                Push Notifications
            </h1>
            <p class="text-tr-muted mt-2">
                ส่งข้อความถึงผู้ใช้แอพมือถือ
            </p>
        </div>
        <div class="mt-4 md:mt-0 flex gap-3">
            <a href="{{ route('admin.mobile-app.push.create') }}"
               class="inline-flex items-center gap-2 px-4 py-2 hover:bg-tr-primary-hover rounded-lg transition bg-tr-primary text-tr-on-primary">
                <span>➕</span>
                <span>ส่ง Push ใหม่</span>
            </a>
            <a href="{{ route('admin.mobile-app.index') }}"
               class="inline-flex items-center gap-2 px-4 py-2 hover:bg-tr-sunken rounded-lg transition bg-tr-surface border border-tr-border text-tr-ink">
                <span>←</span>
                <span>กลับ</span>
            </a>
        </div>
    </div>

    {{-- Stats --}}
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-8">
        <div class="rounded-xl p-4 border border-tr-border bg-tr-surface">
            <div class="text-sm text-tr-muted">ทั้งหมด</div>
            <div class="text-2xl font-bold text-tr-ink">{{ number_format($stats['total']) }}</div>
        </div>
        <div class="rounded-xl p-4 border border-tr-border bg-tr-surface">
            <div class="text-sm text-tr-muted">ส่งแล้ว</div>
            <div class="text-2xl font-bold text-tr-success">{{ number_format($stats['sent']) }}</div>
        </div>
        <div class="rounded-xl p-4 border border-tr-border bg-tr-surface">
            <div class="text-sm text-tr-muted">รอส่ง</div>
            <div class="text-2xl font-bold text-tr-warning">{{ number_format($stats['pending']) }}</div>
        </div>
        <div class="rounded-xl p-4 border border-tr-border bg-tr-surface">
            <div class="text-sm text-tr-muted">ล้มเหลว</div>
            <div class="text-2xl font-bold text-tr-danger">{{ number_format($stats['failed']) }}</div>
        </div>
    </div>

    {{-- Table --}}
    <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-tr-sunken">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">
                            ข้อความ
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">
                            Platform
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">
                            สถานะ
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">
                            ผลลัพธ์
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">
                            วันที่ส่ง
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line">
                    @forelse($notifications as $notification)
                        <tr class="hover:bg-tr-sunken">
                            <td class="px-6 py-4">
                                <div class="font-medium text-tr-ink">
                                    {{ $notification->title }}
                                </div>
                                <div class="text-sm text-tr-muted">
                                    {{ Str::limit($notification->body, 50) }}
                                </div>
                            </td>
                            <td class="px-6 py-4">
                                <span class="inline-flex px-2 py-1 rounded-full text-xs font-medium {{ $notification->target_platform === 'all' ? 'text-tr-info bg-tr-info-soft' : '' }}
                                    {{ $notification->target_platform === 'ios' ? 'text-tr-ink bg-tr-sunken' : '' }}
                                    {{ $notification->target_platform === 'android' ? 'text-tr-success bg-tr-success-soft' : '' }}">
                                    {{ strtoupper($notification->target_platform) }}
                                </span>
                            </td>
                            <td class="px-6 py-4">
                                <span class="inline-flex px-2 py-1 rounded-full text-xs font-medium bg-{{ $notification->status_color }}-100  text-{{ $notification->status_color }}-800  dark:bg-{{ $notification->status_color }}-900/30  dark:text-{{ $notification->status_color }}-400 ">
                                    {{ $notification->status_text }}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-tr-muted">
                                @if($notification->status === 'sent')
                                    <span class="text-tr-success">✓ {{ number_format($notification->success_count) }}</span>
                                    @if($notification->failure_count > 0)
                                        <span class="text-tr-danger">✗ {{ number_format($notification->failure_count) }}</span>
                                    @endif
                                @else
                                    -
                                @endif
                            </td>
                            <td class="px-6 py-4 text-tr-muted">
                                {{ $notification->sent_at?->format('d/m/Y H:i') ?? $notification->created_at->format('d/m/Y H:i') }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-12 text-center text-tr-muted">
                                ยังไม่มี Push Notification
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($notifications->hasPages())
            <div class="px-6 py-4 border-t border-tr-border">
                {{ $notifications->links('components.royal.pagination') }}
            </div>
        @endif
    </div>
</div>
@endsection
