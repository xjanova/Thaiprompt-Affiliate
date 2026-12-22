@extends('layouts.admin-v3')

@section('title', 'จัดการเทมเพลตการแจ้งเตือน')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink">📋 จัดการเทมเพลตการแจ้งเตือน</h1>
            <p class="text-sm text-tr-muted mt-1">สร้างและจัดการเทมเพลตสำหรับการแจ้งเตือน</p>
        </div>
        <a href="{{ route('admin.notification-templates.create') }}"
           class="px-4 py-2 rounded-xl hover:bg-tr-primary-hover transition-all bg-tr-primary text-tr-on-primary">
            + สร้างเทมเพลตใหม่
        </a>
    </div>

    @if(session('success'))
        <div class="border border-tr-success text-tr-success rounded-xl p-4 bg-tr-success-soft">
            {{ session('success') }}
        </div>
    @endif

    <!-- Templates Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        @forelse($templates as $template)
            <div class="transition-all overflow-hidden border-2 tr-card {{ $template->is_active ? 'border-transparent dark:border-transparent' : 'border-tr-border' }}" border border-white/20 dark:border-white/10>
                <!-- Header -->
                <div class="p-4 {{ $template->is_active ? 'bg-tr-navy' : 'bg-tr-border' }} text-tr-ink">
                    <div class="flex items-start justify-between">
                        <div class="flex-1">
                            <div class="flex items-center gap-2 mb-1">
                                <span class="text-2xl">{{ $template->icon ?? '📬' }}</span>
                                <h3 class="font-bold text-lg">{{ $template->name }}</h3>
                            </div>
                            <p class="text-xs opacity-90">{{ $template->type_label }}</p>
                        </div>
                        <div class="flex flex-col items-end gap-1">
                            @if(!$template->is_active)
                                <span class="px-2 py-1 rounded text-xs tr-card">ปิดใช้งาน</span>
                            @endif
                            <span class="text-xs opacity-75">ใช้งาน {{ $template->usage_count }} ครั้ง</span>
                        </div>
                    </div>
                </div>

                <!-- Content -->
                <div class="p-4">
                    <h4 class="font-semibold text-tr-ink mb-2">{{ $template->title }}</h4>
                    <p class="text-sm text-tr-muted mb-3 line-clamp-2">{{ $template->message }}</p>

                    @if($template->description)
                        <p class="text-xs text-tr-muted italic mb-3">{{ $template->description }}</p>
                    @endif

                    <div class="flex flex-wrap gap-2 mb-4">
                        <span class="px-2 py-1 bg-{{ $template->color ?? 'gray' }}-100  dark:bg-{{ $template->color ?? 'gray' }}-900/30  text-{{ $template->color ?? 'gray' }}-700  dark:text-{{ $template->color ?? 'gray' }}-300 rounded-full text-xs">
                            {{ $template->priority_label }}
                        </span>
                        @if($template->is_important)
                            <span class="px-2 py-1 text-tr-danger rounded-full text-xs bg-tr-danger-soft">⭐ สำคัญ</span>
                        @endif
                        @if($template->show_immediately)
                            <span class="px-2 py-1 text-tr-warning rounded-full text-xs bg-tr-warning-soft">⚡ แสดงทันที</span>
                        @endif
                    </div>

                    <!-- Actions -->
                    <div class="flex items-center gap-2 pt-3 border-t border-tr-border">
                        <a href="{{ route('admin.notification-templates.edit', $template->id) }}"
                           class="flex-1 px-3 py-2 rounded-xl hover:bg-tr-primary-hover transition text-center text-sm bg-tr-primary text-tr-on-primary">
                            แก้ไข
                        </a>

                        <form action="{{ route('admin.notification-templates.toggle', $template->id) }}" method="POST" class="inline">
                            @csrf
                            <button type="submit"
                                    class="px-3 py-2 {{ $template->is_active ? 'hover:bg-tr-sunken bg-tr-surface' : 'hover:opacity-90 bg-tr-success-fill' }} text-tr-ink rounded-xl transition text-sm">
                                {{ $template->is_active ? '🚫' : '✓' }}
                            </button>
                        </form>

                        <form action="{{ route('admin.notification-templates.destroy', $template->id) }}" method="POST" class="inline"
                              onsubmit="return confirm('ต้องการลบเทมเพลตนี้ใช่หรือไม่?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit"
                                    class="px-3 py-2 text-white rounded-xl hover:opacity-90 transition text-sm bg-tr-danger-fill">
                                🗑️
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-span-full">
                <div class="p-12 text-center tr-card" border border-white/20 dark:border-white/10>
                    <div class="text-6xl mb-4">📋</div>
                    <h3 class="text-xl font-bold text-tr-ink mb-2">ยังไม่มีเทมเพลต</h3>
                    <p class="text-tr-muted mb-6">สร้างเทมเพลตเพื่อใช้งานซ้ำได้อย่างสะดวก</p>
                    <a href="{{ route('admin.notification-templates.create') }}"
                       class="inline-block px-6 py-3 rounded-xl hover:bg-tr-primary-hover transition bg-tr-primary text-tr-on-primary">
                        + สร้างเทมเพลตแรก
                    </a>
                </div>
            </div>
        @endforelse
    </div>

    <!-- Pagination -->
    @if($templates->hasPages())
        <div class="mt-6">
            {{ $templates->links('components.royal.pagination') }}
        </div>
    @endif
</div>
@endsection
