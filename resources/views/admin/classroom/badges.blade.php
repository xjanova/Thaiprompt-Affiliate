@extends('layouts.admin-v4')

@section('title', 'ตราสัญลักษณ์ห้องเรียน')

@push('styles')
    @include('admin.classroom.partials.styles')
@endpush

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: ตราสัญลักษณ์ห้องเรียน (หลังบ้าน)
     ข้อมูลจาก Admin\Classroom\ClassroomBadgeController@index: $badges (+ course, awards_count)
     ระบบตรวจให้อัตโนมัติหลังเรียน/สอบ · XP ไม่ใช่เงิน
     ════════════════════════════════════════════════════════════ --}}
@php
    $badgeColors = ['amber' => '#b7791f', 'teal' => '#2c7a7b', 'violet' => '#6b46c1', 'rose' => '#c53030', 'sky' => '#2b6cb0', 'emerald' => '#2f855a'];
@endphp
<div class="ac-scope">
    <div class="ac-row ac-between">
        <div style="flex:1; min-width:240px;">
            <div class="ac-eyebrow">หลังบ้าน · ห้องเรียน</div>
            <h1 class="ac-h1">🏅 ตราสัญลักษณ์</h1>
            <p class="tp-muted" style="margin:6px 0 0; font-size:.85rem;">ผู้เรียนได้ตราอัตโนมัติเมื่อทำตามกติกาครบ · XP จากตราเป็นแต้มประสบการณ์ ไม่ใช่เงิน</p>
        </div>
        <div class="ac-row">
            <a href="{{ route('admin.classroom.index') }}" class="tp-btn tp-btn-sm"><i class="fas fa-arrow-left"></i> ทุกคอร์ส</a>
            <a href="{{ route('admin.classroom.badges.create') }}" class="tp-btn tp-btn-primary tp-btn-sm"><i class="fas fa-plus"></i> เพิ่มตรา</a>
        </div>
    </div>

    @if(session('success'))
        <div class="tp-card ac-flash">{{ session('success') }}</div>
    @endif

    @if($badges->isEmpty())
        <div class="tp-card" style="text-align:center; padding:28px;">
            <p class="tp-muted" style="margin:0 0 12px;">ยังไม่มีตราสัญลักษณ์</p>
            <a href="{{ route('admin.classroom.badges.create') }}" class="tp-btn tp-btn-primary tp-btn-sm"><i class="fas fa-plus"></i> เพิ่มตรา</a>
        </div>
    @else
        <div class="ac-grid">
            @foreach($badges as $badge)
                @php $deleteConfirm = 'ลบตรา "'.$badge->name.'" ถาวร? ผู้ที่ได้ตรานี้แล้ว '.$badge->awards_count.' คนจะเสียตรานี้ไปด้วย (ถ้าแค่ไม่อยากให้ได้เพิ่ม ใช้ปุ่มปิดแทน)'; @endphp
                <div class="tp-card" style="display:flex; flex-direction:column; gap:10px; @if(! $badge->is_active) opacity:.62; @endif">
                    <div class="ac-row ac-between" style="align-items:flex-start;">
                        <div class="ac-row" style="gap:10px; flex:1; min-width:0;">
                            <span class="tp-tile" style="width:48px; height:48px; border-radius:16px; font-size:1.5rem; border:2px solid {{ $badgeColors[$badge->color] ?? '#b7791f' }};">{{ $badge->icon }}</span>
                            <div style="min-width:0;">
                                <div style="font-weight:800; color:var(--ink); line-height:1.35;">{{ $badge->name }}</div>
                                <div class="tp-muted" style="font-size:.72rem;"><code>{{ $badge->key }}</code> · ลำดับ {{ $badge->sort_order }}</div>
                            </div>
                        </div>
                        <span class="tp-pill {{ $badge->is_active ? 'ac-pill-ok' : 'ac-pill-off' }}">{{ $badge->is_active ? 'เปิด' : 'ปิด' }}</span>
                    </div>
                    @if($badge->description)
                        <div class="tp-muted" style="font-size:.82rem; line-height:1.5;">{{ $badge->description }}</div>
                    @endif
                    <div class="ac-kpis" style="grid-template-columns:repeat(2, 1fr);">
                        <div class="tp-inset-sm" style="padding:10px 12px; border-radius:14px;">
                            <div class="tp-muted" style="font-size:.72rem;">กติกา</div>
                            <div style="font-weight:700; color:var(--ink); font-size:.85rem; line-height:1.4;">
                                {{ $badge->ruleLabel() }}
                                @if($badge->rule === \App\Models\ClassroomBadge::RULE_COURSE)
                                    <div class="tp-muted" style="font-size:.75rem; font-weight:600;">{{ $badge->course?->title ?? '⚠️ หลักสูตรถูกลบแล้ว' }}</div>
                                @endif
                            </div>
                        </div>
                        <div class="tp-inset-sm" style="padding:10px 12px; border-radius:14px;">
                            <div class="tp-muted" style="font-size:.72rem;">ได้รับแล้ว · XP</div>
                            <div class="ac-kpi-v" style="font-size:1.2rem;">{{ number_format($badge->awards_count) }} <span class="tp-muted" style="font-size:.78rem;">คน · +{{ number_format($badge->xp_reward) }} XP</span></div>
                        </div>
                    </div>
                    <div class="ac-row" style="margin-top:auto; justify-content:flex-end; gap:6px;">
                        <a href="{{ route('admin.classroom.badges.edit', $badge) }}" class="tp-btn tp-btn-sm"><i class="fas fa-pen"></i> แก้ไข</a>
                        <form method="POST" action="{{ route('admin.classroom.badges.toggle', $badge) }}">
                            @csrf
                            <button type="submit" class="tp-btn tp-btn-sm">{{ $badge->is_active ? 'ปิด' : 'เปิด' }}</button>
                        </form>
                        <form method="POST" action="{{ route('admin.classroom.badges.destroy', $badge) }}"
                              x-data x-on:submit="if (!confirm({{ \Illuminate\Support\Js::from($deleteConfirm) }})) $event.preventDefault()">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="tp-btn tp-btn-sm ac-danger"><i class="fas fa-trash"></i> ลบ</button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
