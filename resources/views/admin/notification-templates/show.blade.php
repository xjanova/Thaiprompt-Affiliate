@extends('layouts.admin-v3')

@section('title', 'รายละเอียดเทมเพลต')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="flex items-center justify-between">
        <div class="flex items-center gap-4">
            <a href="{{ route('admin.notification-templates.index') }}" class="text-tr-muted hover:text-tr-ink">
                ← กลับ
            </a>
            <div>
                <h1 class="text-2xl font-bold text-tr-ink">{{ $template->name }}</h1>
                <p class="text-sm text-tr-muted mt-1">{{ $template->description ?? 'ไม่มีคำอธิบาย' }}</p>
            </div>
        </div>
        <div class="flex gap-3">
            <a href="{{ route('admin.notification-templates.edit', $template->id) }}"
               class="px-4 py-2 rounded-xl hover:bg-tr-primary-hover transition bg-tr-primary text-tr-on-primary">
                แก้ไข
            </a>
            <form action="{{ route('admin.notification-templates.destroy', $template->id) }}" method="POST"
                  onsubmit="return confirm('ต้องการลบเทมเพลตนี้ใช่หรือไม่?')">
                @csrf
                @method('DELETE')
                <button type="submit"
                        class="px-4 py-2 text-white rounded-xl hover:opacity-90 transition bg-tr-danger-fill">
                    ลบ
                </button>
            </form>
        </div>
    </div>

    <!-- Preview Card -->
    <div class="overflow-hidden tr-card" border border-white/20 dark:border-white/10>
        <div class="p-6 {{ $template->is_active ? 'bg-tr-navy' : 'bg-tr-border' }} text-tr-ink">
            <div class="flex items-start justify-between">
                <div class="flex items-center gap-3">
                    <span class="text-4xl">{{ $template->icon ?? '📬' }}</span>
                    <div>
                        <h2 class="text-2xl font-bold">{{ $template->title }}</h2>
                        <p class="text-sm opacity-90 mt-1">{{ $template->type_label }}</p>
                    </div>
                </div>
                <div class="flex flex-col items-end gap-2">
                    @if($template->is_active)
                        <span class="px-3 py-1 rounded-full text-sm bg-tr-success-fill">✓ ใช้งาน</span>
                    @else
                        <span class="px-3 py-1 rounded-full text-sm tr-card">ปิดใช้งาน</span>
                    @endif
                    <span class="text-sm opacity-75">ใช้งาน {{ $template->usage_count }} ครั้ง</span>
                </div>
            </div>
        </div>

        <div class="p-6">
            <div class="prose max-w-none">
                <p class="text-tr-ink text-lg leading-relaxed">{{ $template->message }}</p>
            </div>

            @if($template->action_url)
                <div class="mt-4">
                    <a href="#" class="inline-block px-6 py-3 rounded-xl hover:bg-tr-primary-hover transition bg-tr-primary text-tr-on-primary">
                        {{ $template->action_text ?? 'ดำเนินการ' }}
                    </a>
                </div>
            @endif
        </div>
    </div>

    <!-- Details Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <!-- Template Information -->
        <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <h3 class="text-lg font-bold text-tr-ink mb-4">ข้อมูลเทมเพลต</h3>
            <dl class="space-y-3">
                <div>
                    <dt class="text-sm font-medium text-tr-muted">ประเภท</dt>
                    <dd class="text-sm text-tr-ink mt-1">{{ $template->type_label }}</dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-tr-muted">ระดับความสำคัญ</dt>
                    <dd class="text-sm text-tr-ink mt-1">
                        <span class="px-2 py-1 bg-{{ $template->color ?? 'gray' }}-100  text-{{ $template->color ?? 'gray' }}-700 rounded-full">
                            {{ $template->priority_label }}
                        </span>
                    </dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-tr-muted">สี</dt>
                    <dd class="text-sm text-tr-ink mt-1">
                        <span class="inline-flex items-center gap-2">
                            <span class="w-4 h-4 rounded-full bg-{{ $template->color ?? 'gray' }}-500 "></span>
                            {{ ucfirst($template->color ?? 'ไม่ระบุ') }}
                        </span>
                    </dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-tr-muted">Slug</dt>
                    <dd class="text-sm text-tr-ink mt-1 font-mono px-2 py-1 rounded bg-tr-sunken">{{ $template->slug }}</dd>
                </div>
            </dl>
        </div>

        <!-- Settings & Options -->
        <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <h3 class="text-lg font-bold text-tr-ink mb-4">การตั้งค่า</h3>
            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <span class="text-sm text-tr-ink">สำคัญ</span>
                    @if($template->is_important)
                        <span class="px-2 py-1 text-tr-danger rounded text-xs bg-tr-danger-soft">⭐ สำคัญ</span>
                    @else
                        <span class="text-tr-muted text-sm">-</span>
                    @endif
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-sm text-tr-ink">แสดงทันที</span>
                    @if($template->show_immediately)
                        <span class="px-2 py-1 text-tr-warning rounded text-xs bg-tr-warning-soft">⚡ ทันที</span>
                    @else
                        <span class="text-tr-muted text-sm">-</span>
                    @endif
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-sm text-tr-ink">สถานะ</span>
                    @if($template->is_active)
                        <span class="px-2 py-1 text-tr-success rounded text-xs bg-tr-success-soft">✓ ใช้งาน</span>
                    @else
                        <span class="px-2 py-1 text-tr-ink rounded text-xs bg-tr-sunken">🚫 ปิดใช้งาน</span>
                    @endif
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-sm text-tr-ink">URL ดำเนินการ</span>
                    @if($template->action_url)
                        <code class="text-xs px-2 py-1 rounded bg-tr-sunken">{{ $template->action_url }}</code>
                    @else
                        <span class="text-tr-muted text-sm">-</span>
                    @endif
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-sm text-tr-ink">ข้อความปุ่ม</span>
                    @if($template->action_text)
                        <span class="text-sm text-tr-ink">{{ $template->action_text }}</span>
                    @else
                        <span class="text-tr-muted text-sm">-</span>
                    @endif
                </div>
            </div>
        </div>

        <!-- Statistics -->
        <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <h3 class="text-lg font-bold text-tr-ink mb-4">สถิติ</h3>
            <div class="space-y-4">
                <div class="rounded-xl p-4 bg-tr-info-soft">
                    <div class="flex items-center justify-between">
                        <span class="text-sm text-tr-info">จำนวนครั้งที่ใช้</span>
                        <span class="text-2xl font-bold text-tr-info">{{ $template->usage_count }}</span>
                    </div>
                </div>
                <div class="text-sm text-tr-muted space-y-1">
                    <p>🕐 สร้างเมื่อ: {{ $template->created_at->format('d/m/Y H:i') }}</p>
                    <p>📝 แก้ไขล่าสุด: {{ $template->updated_at->format('d/m/Y H:i') }}</p>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <h3 class="text-lg font-bold text-tr-ink mb-4">การดำเนินการ</h3>
            <div class="space-y-3">
                <a href="{{ route('admin.notifications.create') }}?template={{ $template->id }}"
                   class="block w-full px-4 py-3 text-center rounded-xl hover:bg-tr-primary-hover transition bg-tr-primary text-tr-on-primary">
                    📨 ใช้เทมเพลตนี้ส่งการแจ้งเตือน
                </a>
                <form action="{{ route('admin.notification-templates.toggle', $template->id) }}" method="POST">
                    @csrf
                    <button type="submit"
                            class="block w-full px-4 py-3 {{ $template->is_active ? 'hover:bg-tr-sunken bg-tr-surface' : 'hover:opacity-90 bg-tr-success-fill' }} text-tr-ink text-center rounded-xl transition">
                        {{ $template->is_active ? '🚫 ปิดใช้งาน' : '✓ เปิดใช้งาน' }}
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
