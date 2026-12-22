{{--
    หน้ารายการการสนทนาทั้งหมด
    แสดงว่าบอทคุยอะไรกับผู้สมัคร
--}}
@extends('layouts.admin-v3')

@section('title', 'รายการการสนทนา - LINE Recruitment')

@section('content')
<div class="">
    {{-- Header --}}
    <div class="border-b border-tr-border bg-tr-surface">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                <div>
                    <nav class="flex items-center gap-2 text-sm text-tr-muted mb-2">
                        <a href="{{ route('admin.line-recruitment.index') }}" class="hover:text-tr-success">LINE Recruitment</a>
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                        </svg>
                        <span>การสนทนา</span>
                    </nav>
                    <h1 class="text-2xl font-bold text-tr-ink">รายการการสนทนา</h1>
                </div>
                <a href="{{ route('admin.line-recruitment.conversations.export') }}"
                   class="inline-flex items-center px-4 py-2 hover:opacity-90 text-white rounded-lg transition bg-tr-success-fill">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                    </svg>
                    Export CSV
                </a>
            </div>
        </div>
    </div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        {{-- Stats Cards --}}
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-8">
            <div class="rounded-xl p-4 border border-tr-border bg-tr-surface">
                <p class="text-sm text-tr-muted">ทั้งหมด</p>
                <p class="text-2xl font-bold text-tr-ink">{{ number_format($stats['total']) }}</p>
            </div>
            <div class="rounded-xl p-4 border border-tr-border bg-tr-surface">
                <p class="text-sm text-tr-muted">วันนี้</p>
                <p class="text-2xl font-bold text-tr-success">{{ number_format($stats['today']) }}</p>
            </div>
            <div class="rounded-xl p-4 border border-tr-border bg-tr-surface">
                <p class="text-sm text-tr-muted">กำลังสนทนา</p>
                <p class="text-2xl font-bold text-tr-info">{{ number_format($stats['active']) }}</p>
            </div>
            <div class="rounded-xl p-4 border border-tr-border bg-tr-surface">
                <p class="text-sm text-tr-muted">ข้อความทั้งหมด</p>
                <p class="text-2xl font-bold text-tr-gold-ink">{{ number_format($stats['total_messages']) }}</p>
            </div>
        </div>

        {{-- Filters --}}
        <div class="rounded-xl border border-tr-border p-4 mb-6 bg-tr-surface">
            <form method="GET" class="flex flex-wrap gap-4">
                <div class="flex-1 min-w-[200px]">
                    <input type="text" name="search" value="{{ request('search') }}"
                           placeholder="ค้นหา LINE User ID..."
                           class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent bg-tr-surface">
                </div>
                <div>
                    <select name="ai_setting_id"
                            class="px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                        <option value="">AI Setting ทั้งหมด</option>
                        @foreach($aiSettings as $setting)
                            <option value="{{ $setting->id }}" {{ request('ai_setting_id') == $setting->id ? 'selected' : '' }}>
                                {{ $setting->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <select name="status"
                            class="px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                        <option value="">สถานะทั้งหมด</option>
                        <option value="active" {{ request('status') == 'active' ? 'selected' : '' }}>Active</option>
                        <option value="closed" {{ request('status') == 'closed' ? 'selected' : '' }}>Closed</option>
                        <option value="archived" {{ request('status') == 'archived' ? 'selected' : '' }}>Archived</option>
                    </select>
                </div>
                <div>
                    <input type="date" name="date_from" value="{{ request('date_from') }}"
                           class="px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                </div>
                <div>
                    <input type="date" name="date_to" value="{{ request('date_to') }}"
                           class="px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                </div>
                <button type="submit"
                        class="px-6 py-2 hover:opacity-90 text-white rounded-lg transition bg-tr-success-fill">
                    ค้นหา
                </button>
                @if(request()->hasAny(['search', 'ai_setting_id', 'status', 'date_from', 'date_to']))
                    <a href="{{ route('admin.line-recruitment.conversations') }}"
                       class="px-6 py-2 hover:bg-tr-sunken text-tr-ink rounded-lg transition bg-tr-sunken">
                        ล้าง
                    </a>
                @endif
            </form>
        </div>

        {{-- Conversations Table --}}
        <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-tr-line">
                    <thead class="bg-tr-sunken">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                                ผู้ใช้
                            </th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                                AI Setting
                            </th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                                สถานะ
                            </th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                                ข้อความ
                            </th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                                ข้อความล่าสุด
                            </th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                                เวลา
                            </th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-tr-muted uppercase tracking-wider">
                                จัดการ
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-tr-line bg-tr-surface">
                        @forelse($conversations as $conversation)
                            <tr class="hover:bg-tr-sunken transition">
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center">
                                        <div class="w-10 h-10 rounded-full flex items-center justify-center text-tr-gold-ink font-bold bg-tr-raised border border-tr-gold-line">
                                            {{ strtoupper(substr($conversation->line_user_id, -2)) }}
                                        </div>
                                        <div class="ml-3">
                                            <p class="text-sm font-medium text-tr-ink">
                                                {{ Str::limit($conversation->line_user_id, 20) }}
                                            </p>
                                            <p class="text-xs text-tr-muted">
                                                Session: {{ Str::limit($conversation->session_id, 8) }}
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium text-tr-info bg-tr-info-soft">
                                        {{ $conversation->aiSetting->name ?? 'N/A' }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    @if($conversation->status === 'active')
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium text-tr-success bg-tr-success-soft">
                                            <span class="w-1.5 h-1.5 rounded-full mr-1.5 animate-pulse bg-tr-success-fill"></span>
                                            Active
                                        </span>
                                    @elseif($conversation->status === 'closed')
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium text-tr-ink bg-tr-sunken">
                                            Closed
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium text-tr-warning bg-tr-warning-soft">
                                            {{ $conversation->status }}
                                        </span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-muted">
                                    {{ $conversation->message_count }} ข้อความ
                                </td>
                                <td class="px-6 py-4">
                                    @if($conversation->messages->first())
                                        <p class="text-sm text-tr-muted truncate max-w-xs">
                                            {{ Str::limit($conversation->messages->first()->message, 50) }}
                                        </p>
                                    @else
                                        <span class="text-sm text-tr-muted">-</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-muted">
                                    {{ $conversation->created_at->format('d/m/Y H:i') }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                    <div class="flex items-center justify-end gap-2">
                                        <a href="{{ route('admin.line-recruitment.conversations.show', $conversation->id) }}"
                                           class="text-tr-success hover:text-tr-success">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                            </svg>
                                        </a>
                                        <form action="{{ route('admin.line-recruitment.conversations.delete', $conversation->id) }}"
                                              method="POST" class="inline"
                                              onsubmit="return confirm('ยืนยันการลบการสนทนานี้?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-tr-danger hover:text-tr-danger">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                                </svg>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-6 py-12 text-center">
                                    <svg class="w-12 h-12 text-tr-muted mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                                    </svg>
                                    <p class="text-tr-muted">ไม่พบการสนทนา</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Pagination --}}
            @if($conversations->hasPages())
                <div class="px-6 py-4 border-t border-tr-border">
                    {{ $conversations->withQueryString()->links('components.royal.pagination') }}
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
