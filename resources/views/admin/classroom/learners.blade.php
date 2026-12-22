@extends('layouts.admin-v4')

@section('title', 'ผู้เรียน: '.$course->title)

@push('styles')
    @include('admin.classroom.partials.styles')
@endpush

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: ผู้เรียนรายคอร์ส (หลังบ้านห้องเรียน)
     ข้อมูลจาก Admin\Classroom\ClassroomLearnerController@learners:
       $course, $enrollments (paginate 30 + user), $activeLessonCount, $completedByUser (user_id → บทที่จบ),
       $certificateByUser (user_id → รหัสใบประกาศ), $enrolledTotal, $completedTotal, $certificateTotal, $search, $status
     ════════════════════════════════════════════════════════════ --}}
@php
    $courseKind = $course->isRoleTraining() ? 'คอร์ส'.$course->roleLabel() : 'หลักสูตรทั่วไป';
    $tz = config('app.timezone');
@endphp
<div class="ac-scope">
    <div class="ac-row ac-between">
        <div style="flex:1; min-width:240px;">
            <div class="ac-eyebrow">หลังบ้าน · ห้องเรียน · {{ $courseKind }}</div>
            <h1 class="ac-h1">ผู้เรียน: {{ $course->title }}</h1>
        </div>
        <div class="ac-row">
            <a href="{{ route('admin.classroom.index') }}" class="tp-btn tp-btn-sm"><i class="fas fa-arrow-left"></i> ทุกคอร์ส</a>
            <a href="{{ route('admin.classroom.courses.edit', $course) }}" class="tp-btn tp-btn-sm"><i class="fas fa-pen"></i> คอร์ส &amp; บทเรียน</a>
            <a href="{{ route('admin.classroom.stats', $course) }}" class="tp-btn tp-btn-sm"><i class="fas fa-chart-simple"></i> สถิติ</a>
        </div>
    </div>

    <div class="ac-kpis">
        <div class="tp-card"><div class="tp-muted" style="font-size:.8rem;">ลงทะเบียนเรียน</div><div class="ac-kpi-v">{{ number_format($enrolledTotal) }}</div></div>
        <div class="tp-card"><div class="tp-muted" style="font-size:.8rem;">เรียนจบหลักสูตร</div><div class="ac-kpi-v">{{ number_format($completedTotal) }}</div>
            <div class="tp-muted" style="font-size:.75rem;">{{ $enrolledTotal > 0 ? round($completedTotal * 100 / $enrolledTotal, 1) : 0 }}% ของผู้ลงทะเบียน</div></div>
        <div class="tp-card"><div class="tp-muted" style="font-size:.8rem;">ใบประกาศที่ออก</div><div class="ac-kpi-v">{{ number_format($certificateTotal) }}</div></div>
        <div class="tp-card"><div class="tp-muted" style="font-size:.8rem;">บทเรียนที่เปิด</div><div class="ac-kpi-v">{{ number_format($activeLessonCount) }}</div></div>
    </div>

    <form method="GET" class="tp-card ac-row">
        <input name="q" value="{{ $search }}" class="tp-input" style="flex:1; min-width:200px;" placeholder="ค้นหาชื่อหรืออีเมลผู้เรียน">
        <select name="status" class="tp-input" style="width:auto; min-width:150px;">
            <option value="">ทุกสถานะ</option>
            <option value="learning" @selected($status === 'learning')>กำลังเรียน</option>
            <option value="completed" @selected($status === 'completed')>เรียนจบแล้ว</option>
        </select>
        <button type="submit" class="tp-btn"><i class="fas fa-magnifying-glass"></i> ค้นหา</button>
    </form>

    <div class="tp-card" style="display:flex; flex-direction:column; gap:10px;">
        <div class="ac-scroll">
            <table class="ac-table">
                <thead><tr><th>ผู้เรียน</th><th>ลงทะเบียนเมื่อ</th><th style="min-width:160px;">ความคืบหน้า</th><th>เรียนจบเมื่อ</th><th>ใบประกาศ</th></tr></thead>
                <tbody>
                    @forelse($enrollments as $enrollment)
                        @php
                            $done = min((int) ($completedByUser[$enrollment->user_id] ?? 0), $activeLessonCount);
                            $pct = $activeLessonCount > 0 ? (int) round($done * 100 / $activeLessonCount) : 0;
                            $code = $certificateByUser[$enrollment->user_id] ?? null;
                        @endphp
                        <tr>
                            <td>
                                <div style="font-weight:700;">{{ $enrollment->user?->name ?? 'ผู้ใช้ถูกลบ' }}</div>
                                <div class="tp-muted" style="font-size:.75rem;">#{{ $enrollment->user_id }} {{ $enrollment->user?->email }}</div>
                            </td>
                            <td>{{ $enrollment->enrolled_at?->timezone($tz)->format('d/m/Y H:i') ?? '—' }}</td>
                            <td>
                                <div class="ac-bar"><span style="width: {{ $pct }}%;"></span></div>
                                <span class="tp-muted" style="font-size:.72rem;">{{ $done }}/{{ $activeLessonCount }} บท ({{ $pct }}%)</span>
                            </td>
                            <td>
                                @if($enrollment->completed_at)
                                    <span class="tp-pill ac-pill-ok">{{ $enrollment->completed_at->timezone($tz)->format('d/m/Y H:i') }}</span>
                                @else
                                    <span class="tp-muted">กำลังเรียน</span>
                                @endif
                            </td>
                            <td>{!! $code ? '<code>'.e($code).'</code>' : '<span class="tp-muted">—</span>' !!}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="tp-muted">{{ $search !== '' || $status ? 'ไม่พบผู้เรียนตามเงื่อนไข' : 'ยังไม่มีผู้ลงทะเบียนเรียนคอร์สนี้' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($enrollments->hasPages())
            <div>{{ $enrollments->links('components.royal.pagination') }}</div>
        @endif
    </div>
</div>
@endsection
