@extends('layouts.admin-royal')

@section('title', 'ตราสัญลักษณ์ห้องเรียน')

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: ตราสัญลักษณ์ห้องเรียน (หลังบ้าน)
     ข้อมูลจาก Admin\Classroom\ClassroomBadgeController@index: $badges (+ course, awards_count)
     ระบบตรวจให้อัตโนมัติหลังเรียน/สอบ · XP ไม่ใช่เงิน
     ════════════════════════════════════════════════════════════ --}}
@php
    $badgeColors = ['amber' => '#b7791f', 'teal' => '#2c7a7b', 'violet' => '#6b46c1', 'rose' => '#c53030', 'sky' => '#2b6cb0', 'emerald' => '#2f855a'];
@endphp
<div class="min-w-0 space-y-4 md:space-y-5">
    <x-royal.page-header icon="fa-medal" :back="route('admin.classroom.index')" class="!mb-0" title="ตราสัญลักษณ์">
        <x-slot:sub>ผู้เรียนได้ตราอัตโนมัติเมื่อทำตามกติกาครบ · XP จากตราเป็นแต้มประสบการณ์ ไม่ใช่เงิน</x-slot:sub>
            <a href="{{ route('admin.classroom.badges.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus"></i> เพิ่มตรา</a>
    </x-royal.page-header>


    @if($badges->isEmpty())
        <div class="tr-card tr-card-body text-center p-7">
            <p class="text-tr-muted mb-3">ยังไม่มีตราสัญลักษณ์</p>
            <a href="{{ route('admin.classroom.badges.create') }}" class="tr-btn tr-btn-primary tr-btn-sm"><i class="fas fa-plus"></i> เพิ่มตรา</a>
        </div>
    @else
        <div class="grid gap-3.5 grid-cols-[repeat(auto-fit,minmax(min(100%,300px),1fr))]">
            @foreach($badges as $badge)
                @php $deleteConfirm = 'ลบตรา "'.$badge->name.'" ถาวร? ผู้ที่ได้ตรานี้แล้ว '.$badge->awards_count.' คนจะเสียตรานี้ไปด้วย (ถ้าแค่ไม่อยากให้ได้เพิ่ม ใช้ปุ่มปิดแทน)'; @endphp
                <div class="tr-card tr-card-body" style="display:flex; flex-direction:column; gap:10px; @if(! $badge->is_active) opacity:.62; @endif">
                    <div class="flex flex-wrap gap-2.5 justify-between items-start">
                        <div class="flex flex-wrap items-center gap-2.5 flex-1 min-w-0">
                            <span class="border border-tr-border bg-tr-surface w-12 h-12 rounded-xl text-2xl" style="border:2px solid {{ $badgeColors[$badge->color] ?? '#b7791f' }}">{{ $badge->icon }}</span>
                            <div class="min-w-0">
                                <div class="font-bold text-tr-ink leading-snug">{{ $badge->name }}</div>
                                <div class="text-tr-muted text-xs"><code>{{ $badge->key }}</code> · ลำดับ {{ $badge->sort_order }}</div>
                            </div>
                        </div>
                        <span class="tr-pill {{ $badge->is_active ? 'is-success' : '' }}">{{ $badge->is_active ? 'เปิด' : 'ปิด' }}</span>
                    </div>
                    @if($badge->description)
                        <div class="text-tr-muted text-sm leading-normal">{{ $badge->description }}</div>
                    @endif
                    <div class="grid gap-3.5 grid-cols-2">
                        <div class="border border-tr-border bg-tr-sunken py-2.5 px-3 rounded-xl">
                            <div class="text-tr-muted text-xs">กติกา</div>
                            <div class="font-bold text-tr-ink text-sm leading-snug">
                                {{ $badge->ruleLabel() }}
                                @if($badge->rule === \App\Models\ClassroomBadge::RULE_COURSE)
                                    <div class="text-tr-muted text-xs font-semibold">{{ $badge->course?->title ?? 'หลักสูตรถูกลบแล้ว' }}</div>
                                @endif
                            </div>
                        </div>
                        <div class="border border-tr-border bg-tr-sunken py-2.5 px-3 rounded-xl">
                            <div class="text-tr-muted text-xs">ได้รับแล้ว · XP</div>
                            <div class="tr-num font-bold text-xl">{{ number_format($badge->awards_count) }} <span class="text-tr-muted text-xs">คน · +{{ number_format($badge->xp_reward) }} XP</span></div>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center mt-auto justify-end gap-1.5">
                        <a href="{{ route('admin.classroom.badges.edit', $badge) }}" class="tr-btn tr-btn-sm"><i class="fas fa-pen"></i> แก้ไข</a>
                        <form method="POST" action="{{ route('admin.classroom.badges.toggle', $badge) }}">
                            @csrf
                            <button type="submit" class="tr-btn tr-btn-sm">{{ $badge->is_active ? 'ปิด' : 'เปิด' }}</button>
                        </form>
                        <form method="POST" action="{{ route('admin.classroom.badges.destroy', $badge) }}"
                              x-data data-confirm="{{ $deleteConfirm }}" data-confirm-ok="ลบ" data-confirm-tone="danger" data-once>
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline"><i class="fas fa-trash"></i> ลบ</button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
