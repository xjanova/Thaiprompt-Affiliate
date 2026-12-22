@extends('layouts.admin-v3')

@section('title', 'จัดการการแจ้งเตือน')
@section('page-title', 'จัดการการแจ้งเตือน')

@section('content')
<div class="space-y-6" x-data="{ selectedNotifications: [] }">
    {{-- Header Card พร้อม Glassmorphism --}}
    <div class="p-6 tr-card">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <h2 class="text-2xl font-bold drop-shadow-lg text-tr-ink">
                    📨 จัดการการแจ้งเตือน
                </h2>
                <p class="text-tr-muted mt-1 text-sm drop-shadow">ส่งและจัดการการแจ้งเตือนให้กับสมาชิก</p>
            </div>
            <div class="flex flex-wrap gap-3">
                <a href="{{ route('admin.notifications.statistics') }}"
                   class="px-5 py-2.5 rounded-xl transition-all transform active:scale-95 flex items-center gap-2 font-medium bg-tr-primary text-tr-on-primary">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                    </svg>
                    <span class="drop-shadow">ดูสถิติ</span>
                </a>
                <a href="{{ route('admin.notifications.create') }}"
                   class="px-5 py-2.5 rounded-xl transition-all transform active:scale-95 font-medium bg-tr-primary text-tr-on-primary">
                    <span class="drop-shadow">+ ส่งการแจ้งเตือนใหม่</span>
                </a>
            </div>
        </div>
    </div>

    {{-- Filters Card พร้อม Glassmorphism --}}
    <div class="p-5 tr-card">
        <form method="GET" action="{{ route('admin.notifications.index') }}" class="flex flex-wrap gap-4">
            <div class="flex-1 min-w-[200px]">
                <label class="block text-sm font-medium text-tr-muted mb-2 drop-shadow">🏷️ ประเภท</label>
                <select name="type" class="w-full px-4 py-2.5 text-tr-ink focus:border-tr-border focus:ring-2 focus:ring-tr-gold-line transition-all tr-card">
                    <option value="">ทั้งหมด</option>
                    <option value="system" {{ request('type') === 'system' ? 'selected' : '' }}>ระบบ</option>
                    <option value="announcement" {{ request('type') === 'announcement' ? 'selected' : '' }}>ประกาศ</option>
                    <option value="alert" {{ request('type') === 'alert' ? 'selected' : '' }}>แจ้งเตือน</option>
                    <option value="wallet" {{ request('type') === 'wallet' ? 'selected' : '' }}>กระเป๋าเงิน</option>
                    <option value="withdrawal" {{ request('type') === 'withdrawal' ? 'selected' : '' }}>ถอนเงิน</option>
                    <option value="commission" {{ request('type') === 'commission' ? 'selected' : '' }}>คอมมิชชั่น</option>
                </select>
            </div>

            <div class="flex-1 min-w-[200px]">
                <label class="block text-sm font-medium text-tr-muted mb-2 drop-shadow">⚡ ระดับความสำคัญ</label>
                <select name="priority" class="w-full px-4 py-2.5 text-tr-ink focus:border-tr-border focus:ring-2 focus:ring-tr-gold-line transition-all tr-card">
                    <option value="">ทั้งหมด</option>
                    <option value="low" {{ request('priority') === 'low' ? 'selected' : '' }}>ต่ำ</option>
                    <option value="normal" {{ request('priority') === 'normal' ? 'selected' : '' }}>ปกติ</option>
                    <option value="high" {{ request('priority') === 'high' ? 'selected' : '' }}>สูง</option>
                    <option value="urgent" {{ request('priority') === 'urgent' ? 'selected' : '' }}>เร่งด่วน</option>
                </select>
            </div>

            <div class="flex-1 min-w-[200px]">
                <label class="block text-sm font-medium text-tr-muted mb-2 drop-shadow">📡 ประเภทการส่ง</label>
                <select name="is_broadcast" class="w-full px-4 py-2.5 text-tr-ink focus:border-tr-border focus:ring-2 focus:ring-tr-gold-line transition-all tr-card">
                    <option value="">ทั้งหมด</option>
                    <option value="1" {{ request('is_broadcast') === '1' ? 'selected' : '' }}>ประกาศทั่วไป</option>
                    <option value="0" {{ request('is_broadcast') === '0' ? 'selected' : '' }}>รายบุคคล</option>
                </select>
            </div>

            <div class="flex items-end">
                <button type="submit" class="px-6 py-2.5 rounded-xl transition-all transform active:scale-95 font-medium bg-tr-primary text-tr-on-primary">
                    🔍 ค้นหา
                </button>
            </div>
        </form>
    </div>

    {{-- Notifications Table พร้อม Glassmorphism --}}
    <div class="overflow-hidden tr-card">
        {{-- Table Wrapper สำหรับ responsive --}}
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-tr-line">
                <thead class="tr-card">
                    <tr>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-muted uppercase tracking-wider drop-shadow">ไอคอน</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-muted uppercase tracking-wider drop-shadow">หัวข้อ</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-muted uppercase tracking-wider drop-shadow">ผู้รับ</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-muted uppercase tracking-wider drop-shadow">ประเภท</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-muted uppercase tracking-wider drop-shadow">ความสำคัญ</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-muted uppercase tracking-wider drop-shadow">สถานะ</th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-muted uppercase tracking-wider drop-shadow">วันที่สร้าง</th>
                        <th class="px-6 py-4 text-right text-xs font-bold text-tr-muted uppercase tracking-wider drop-shadow">จัดการ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line">
                @forelse($notifications as $notification)
                    <tr class="hover:bg-tr-sunken transition-colors">
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="w-12 h-12 rounded-xl flex items-center justify-center text-2xl bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                {{ $notification->icon ?? '🔔' }}
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <div class="text-sm font-semibold text-tr-ink drop-shadow">{{ $notification->title }}</div>
                            <div class="text-sm text-tr-muted mt-0.5">{{ Str::limit($notification->message, 50) }}</div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            @if($notification->is_broadcast)
                                <span class="px-3 py-1.5 text-xs font-medium rounded-lg text-tr-gold-ink border border-tr-gold-line bg-tr-raised">
                                    📡 ประกาศทั่วไป
                                </span>
                            @else
                                <span class="text-sm text-tr-muted">{{ $notification->user->name ?? 'N/A' }}</span>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="px-3 py-1.5 text-xs font-medium rounded-lg text-tr-info border border-tr-info bg-tr-info-soft">
                                {{ $notification->type_label }}
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="px-3 py-1.5 text-xs font-medium rounded-lg @if($notification->priority === 'urgent') text-tr-danger border border-tr-danger bg-tr-danger-soft @elseif($notification->priority === 'high') text-tr-warning border border-tr-warning bg-tr-warning-soft @elseif($notification->priority === 'normal') text-tr-info border border-tr-info bg-tr-info-soft @else text-tr-ink border border-tr-border bg-tr-raised @endif">
                                {{ $notification->priority_label }}
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="flex flex-col gap-1.5">
                                @if($notification->is_read)
                                    <span class="px-3 py-1.5 text-xs font-medium rounded-lg text-tr-success border border-tr-success bg-tr-success-soft">✓ อ่านแล้ว</span>
                                @else
                                    <span class="px-3 py-1.5 text-xs font-medium rounded-lg text-tr-ink border border-tr-border bg-tr-raised">○ ยังไม่อ่าน</span>
                                @endif
                                @if($notification->show_immediately)
                                    <span class="px-3 py-1.5 text-xs font-medium rounded-lg text-tr-warning border border-tr-warning bg-tr-warning-soft">⚡ แสดงทันที</span>
                                @endif
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-muted">
                            {{ $notification->created_at->format('d/m/Y H:i') }}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                            <div class="flex justify-end gap-2">
                                <a href="{{ route('admin.notifications.show', $notification->id) }}"
                                   class="px-3 py-1.5 rounded-lg transition-all transform active:scale-95 bg-tr-primary text-tr-on-primary">👁️ ดู</a>
                                <form action="{{ route('admin.notifications.destroy', $notification->id) }}"
                                      method="POST" class="inline"
                                      onsubmit="return confirm('ต้องการลบการแจ้งเตือนนี้?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-3 py-1.5 text-white rounded-lg transition-all transform active:scale-95 bg-tr-danger-fill">🗑️ ลบ</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-6 py-12 text-center">
                            <div class="flex flex-col items-center justify-center">
                                <svg class="w-16 h-16 text-tr-muted mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"/>
                                </svg>
                                <p class="text-tr-muted text-lg font-medium">ไม่มีการแจ้งเตือน</p>
                            </div>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination พร้อม Glassmorphism --}}
        @if($notifications->hasPages())
            <div class="px-6 py-4 border-t tr-card">
                {{ $notifications->links('components.royal.pagination') }}
            </div>
        @endif
    </div>
</div>

{{-- เพิ่ม Styles สำหรับ Glassmorphism --}}
@push('styles')
<style>
.glass-card {
    background: rgba(255, 255, 255, 0.1);
    backdrop-filter: blur(16px);
    -webkit-backdrop-filter: blur(16px);
}

.glass-neu {
    background: rgba(255, 255, 255, 0.08);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
}
</style>
@endpush
@endsection
