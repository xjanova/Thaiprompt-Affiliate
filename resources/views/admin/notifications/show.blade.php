@extends('layouts.admin-v3')

@section('title', 'รายละเอียดการแจ้งเตือน')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="flex items-center justify-between">
        <div class="flex items-center gap-4">
            <a href="{{ route('admin.notifications.index') }}" class="text-tr-muted hover:text-tr-ink">
                ← กลับ
            </a>
            <div>
                <h1 class="text-2xl font-bold text-tr-ink">รายละเอียดการแจ้งเตือน</h1>
                <p class="text-sm text-tr-muted mt-1">ข้อมูลการแจ้งเตือน #{{ $notification->id }}</p>
            </div>
        </div>
        <form action="{{ route('admin.notifications.destroy', $notification->id) }}" method="POST"
              onsubmit="return confirm('ต้องการลบการแจ้งเตือนนี้?')">
            @csrf
            @method('DELETE')
            <button type="submit" class="px-4 py-2 text-white rounded-lg hover:opacity-90 bg-tr-danger-fill">
                ลบการแจ้งเตือน
            </button>
        </form>
    </div>

    <!-- Notification Details -->
    <div class="rounded-lg overflow-hidden bg-tr-surface">
        <div class="p-6 space-y-6">
            <!-- Icon and Title -->
            <div class="flex items-start gap-4">
                <div class="text-4xl">{{ $notification->icon }}</div>
                <div class="flex-1">
                    <h2 class="text-2xl font-bold text-tr-ink">{{ $notification->title }}</h2>
                    <div class="flex flex-wrap gap-2 mt-2">
                        <span class="px-2 py-1 text-xs rounded-full text-tr-info bg-tr-info-soft">
                            {{ $notification->type_label }}
                        </span>
                        <span class="px-2 py-1 text-xs rounded-full @if($notification->priority === 'urgent') text-tr-danger bg-tr-danger-soft @elseif($notification->priority === 'high') text-tr-warning bg-tr-warning-soft @elseif($notification->priority === 'normal') text-tr-info bg-tr-info-soft @else text-tr-ink bg-tr-sunken @endif">
                            {{ $notification->priority_label }}
                        </span>
                        @if($notification->is_broadcast)
                            <span class="px-2 py-1 text-xs rounded-full text-tr-gold-ink bg-tr-raised">
                                ประกาศทั่วไป
                            </span>
                        @endif
                        @if($notification->is_important)
                            <span class="px-2 py-1 text-xs rounded-full text-tr-warning bg-tr-warning-soft">
                                สำคัญ
                            </span>
                        @endif
                        @if($notification->show_immediately)
                            <span class="px-2 py-1 text-xs rounded-full text-tr-warning bg-tr-warning-soft">
                                แสดงทันที
                            </span>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Message -->
            <div>
                <h3 class="text-sm font-medium text-tr-ink mb-2">ข้อความ</h3>
                <div class="p-4 rounded-lg bg-tr-sunken">
                    <p class="text-tr-ink whitespace-pre-wrap">{{ $notification->message }}</p>
                </div>
            </div>

            <!-- Action Button -->
            @if($notification->action_url && $notification->action_text)
                <div>
                    <h3 class="text-sm font-medium text-tr-ink mb-2">ปุ่มดำเนินการ</h3>
                    <a href="{{ $notification->action_url }}" target="_blank"
                       class="inline-flex items-center px-4 py-2 bg-{{ $notification->color }}-600 text-tr-ink rounded-lg hover:bg-{{ $notification->color }}-700 ">
                        {{ $notification->action_text }}
                        <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                        </svg>
                    </a>
                </div>
            @endif

            <!-- Recipient Info -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 pt-6 border-t border-tr-border">
                <div>
                    <h3 class="text-sm font-medium text-tr-ink mb-2">ผู้รับ</h3>
                    @if($notification->is_broadcast)
                        <p class="text-tr-ink">ประกาศให้สมาชิกทั้งหมด</p>
                    @else
                        <div class="flex items-center gap-2">
                            <div class="w-8 h-8 text-tr-gold-ink rounded-full flex items-center justify-center text-sm font-medium bg-tr-raised border border-tr-gold-line">
                                {{ strtoupper(substr($notification->user->name ?? 'N', 0, 1)) }}
                            </div>
                            <div>
                                <p class="text-tr-ink font-medium">{{ $notification->user->name ?? 'N/A' }}</p>
                                <p class="text-sm text-tr-muted">{{ $notification->user->email ?? 'N/A' }}</p>
                            </div>
                        </div>
                    @endif
                </div>

                <div>
                    <h3 class="text-sm font-medium text-tr-ink mb-2">สถานะการอ่าน</h3>
                    @if($notification->is_read)
                        <div class="space-y-1">
                            <span class="px-2 py-1 text-xs rounded-full text-tr-success bg-tr-success-soft">อ่านแล้ว</span>
                            <p class="text-sm text-tr-muted">
                                อ่านเมื่อ: {{ $notification->read_at ? $notification->read_at->format('d/m/Y H:i') : 'N/A' }}
                            </p>
                        </div>
                    @else
                        <span class="px-2 py-1 text-xs rounded-full text-tr-ink bg-tr-sunken">ยังไม่อ่าน</span>
                    @endif
                </div>
            </div>

            <!-- Timestamps -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 pt-6 border-t border-tr-border">
                <div>
                    <h3 class="text-sm font-medium text-tr-ink mb-1">วันที่สร้าง</h3>
                    <p class="text-tr-ink">{{ $notification->created_at->format('d/m/Y H:i') }}</p>
                </div>

                @if($notification->shown_at)
                    <div>
                        <h3 class="text-sm font-medium text-tr-ink mb-1">แสดงเมื่อ</h3>
                        <p class="text-tr-ink">{{ $notification->shown_at->format('d/m/Y H:i') }}</p>
                    </div>
                @endif

                @if($notification->expires_at)
                    <div>
                        <h3 class="text-sm font-medium text-tr-ink mb-1">หมดอายุเมื่อ</h3>
                        <p class="text-tr-ink">{{ $notification->expires_at->format('d/m/Y H:i') }}</p>
                    </div>
                @endif
            </div>

            <!-- Additional Data -->
            @if($notification->data && count($notification->data) > 0)
                <div class="pt-6 border-t border-tr-border">
                    <h3 class="text-sm font-medium text-tr-ink mb-2">ข้อมูลเพิ่มเติม</h3>
                    <div class="p-4 rounded-lg bg-tr-sunken">
                        <pre class="text-sm text-tr-ink">{{ json_encode($notification->data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
