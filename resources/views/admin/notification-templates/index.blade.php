@extends('layouts.admin-royal')

@section('title', 'จัดการเทมเพลตการแจ้งเตือน')

@section('content')
<x-royal.page-header title="เทมเพลตการแจ้งเตือน" icon="fa-file-lines" sub="สร้างและจัดการเทมเพลตสำหรับการแจ้งเตือน" :back="route('admin.notifications.index')">
    <a href="{{ route('admin.notification-templates.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้างเทมเพลตใหม่</a>
</x-royal.page-header>

@if($templates->isEmpty())
    <x-royal.card>
        <x-royal.empty title="ยังไม่มีเทมเพลต" text="สร้างเทมเพลตเพื่อใช้งานซ้ำได้อย่างสะดวก">
            <a href="{{ route('admin.notification-templates.create') }}" class="tr-btn tr-btn-primary">สร้างเทมเพลตแรก</a>
        </x-royal.empty>
    </x-royal.card>
@else
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4 md:gap-5">
        @foreach($templates as $template)
            <x-royal.card :title="$template->name" icon="fa-bell">
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <x-royal.status :value="$template->is_active ? 'active' : 'inactive'" />
                        <span class="tr-pill is-info">{{ $template->type_label }}</span>
                        @include('admin.notifications._priority', ['priority' => $template->priority, 'label' => $template->priority_label])
                        @if($template->is_important)<span class="tr-pill is-warning">สำคัญ</span>@endif
                        @if($template->show_immediately)<span class="tr-pill is-warning">แสดงทันที</span>@endif
                    </div>
                    <p class="font-semibold text-tr-ink">{{ $template->title }}</p>
                    <p class="text-sm text-tr-muted line-clamp-2">{{ $template->message }}</p>
                    <p class="tr-hint">{{ $template->description ? $template->description.' · ' : '' }}ใช้งาน {{ number_format($template->usage_count) }} ครั้ง</p>
                    <div class="flex flex-wrap gap-2 pt-1">
                        <a href="{{ route('admin.notification-templates.show', $template->id) }}" class="tr-btn tr-btn-sm">ดู</a>
                        <a href="{{ route('admin.notification-templates.edit', $template->id) }}" class="tr-btn tr-btn-sm tr-btn-primary">แก้ไข</a>
                        <form action="{{ route('admin.notification-templates.toggle', $template->id) }}" method="POST" data-once>
                            @csrf
                            <button type="submit" class="tr-btn tr-btn-sm">{{ $template->is_active ? 'ปิดใช้งาน' : 'เปิดใช้งาน' }}</button>
                        </form>
                        <form action="{{ route('admin.notification-templates.destroy', $template->id) }}" method="POST"
                              data-confirm="ต้องการลบเทมเพลตนี้ใช่หรือไม่?" data-confirm-tone="danger">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger">ลบ</button>
                        </form>
                    </div>
                </div>
            </x-royal.card>
        @endforeach
    </div>
    @if($templates->hasPages())
        <div class="mt-4">{{ $templates->links('components.royal.pagination') }}</div>
    @endif
@endif
@endsection
