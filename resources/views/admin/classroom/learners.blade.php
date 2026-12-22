@extends('layouts.admin-royal')

@section('title', 'ผู้เรียน: '.$course->title)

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
<div class="min-w-0 space-y-4 md:space-y-5">
    <x-royal.page-header icon="fa-graduation-cap" :back="route('admin.classroom.index')" class="!mb-0" title="">
        <x-slot:title>ผู้เรียน: {{ $course->title }}</x-slot:title>
        <x-slot:sub>{{ $courseKind }}</x-slot:sub>
            <a href="{{ route('admin.classroom.courses.edit', $course) }}" class="tr-btn"><i class="fas fa-pen"></i> คอร์ส &amp; บทเรียน</a>
            <a href="{{ route('admin.classroom.stats', $course) }}" class="tr-btn"><i class="fas fa-chart-simple"></i> สถิติ</a>
    </x-royal.page-header>

    <div class="grid gap-3.5 grid-cols-[repeat(auto-fit,minmax(min(100%,170px),1fr))]">
        <div class="tr-card tr-card-body"><div class="text-tr-muted text-sm">ลงทะเบียนเรียน</div><div class="tr-num text-2xl font-bold">{{ number_format($enrolledTotal) }}</div></div>
        <div class="tr-card tr-card-body"><div class="text-tr-muted text-sm">เรียนจบหลักสูตร</div><div class="tr-num text-2xl font-bold">{{ number_format($completedTotal) }}</div>
            <div class="text-tr-muted text-xs">{{ $enrolledTotal > 0 ? round($completedTotal * 100 / $enrolledTotal, 1) : 0 }}% ของผู้ลงทะเบียน</div></div>
        <div class="tr-card tr-card-body"><div class="text-tr-muted text-sm">ใบประกาศที่ออก</div><div class="tr-num text-2xl font-bold">{{ number_format($certificateTotal) }}</div></div>
        <div class="tr-card tr-card-body"><div class="text-tr-muted text-sm">บทเรียนที่เปิด</div><div class="tr-num text-2xl font-bold">{{ number_format($activeLessonCount) }}</div></div>
    </div>

    <form method="GET" class="tr-card tr-card-body flex flex-wrap items-center gap-2.5">
        <input name="q" value="{{ $search }}" class="tr-input flex-1 min-w-[200px]" placeholder="ค้นหาชื่อหรืออีเมลผู้เรียน">
        <select name="status" class="tr-select w-auto min-w-[150px]">
            <option value="">ทุกสถานะ</option>
            <option value="learning" @selected($status === 'learning')>กำลังเรียน</option>
            <option value="completed" @selected($status === 'completed')>เรียนจบแล้ว</option>
        </select>
        <button type="submit" class="tr-btn"><i class="fas fa-magnifying-glass"></i> ค้นหา</button>
    </form>

    <div class="tr-card tr-card-body flex flex-col gap-2.5">
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>ผู้เรียน</th><th>ลงทะเบียนเมื่อ</th><th class="min-w-[160px]">ความคืบหน้า</th><th>เรียนจบเมื่อ</th><th>ใบประกาศ</th></tr></thead>
                <tbody>
                    @forelse($enrollments as $enrollment)
                        @php
                            $done = min((int) ($completedByUser[$enrollment->user_id] ?? 0), $activeLessonCount);
                            $pct = $activeLessonCount > 0 ? (int) round($done * 100 / $activeLessonCount) : 0;
                            $code = $certificateByUser[$enrollment->user_id] ?? null;
                        @endphp
                        <tr>
                            <td data-label="ผู้เรียน">
                                <div class="font-bold">{{ $enrollment->user?->name ?? 'ผู้ใช้ถูกลบ' }}</div>
                                <div class="text-tr-muted text-xs">#{{ $enrollment->user_id }} {{ $enrollment->user?->email }}</div>
                            </td>
                            <td data-label="ลงทะเบียนเมื่อ">{{ $enrollment->enrolled_at?->timezone($tz)->format('d/m/Y H:i') ?? '—' }}</td>
                            <td data-label="ความคืบหน้า">
                                <div class="h-2 rounded-full overflow-hidden bg-tr-sunken [&>span]:block [&>span]:h-full [&>span]:bg-tr-navy"><span style="width: {{ $pct }}%;"></span></div>
                                <span class="text-tr-muted text-xs">{{ $done }}/{{ $activeLessonCount }} บท ({{ $pct }}%)</span>
                            </td>
                            <td data-label="เรียนจบเมื่อ">
                                @if($enrollment->completed_at)
                                    <span class="tr-pill is-success">{{ $enrollment->completed_at->timezone($tz)->format('d/m/Y H:i') }}</span>
                                @else
                                    <span class="text-tr-muted">กำลังเรียน</span>
                                @endif
                            </td>
                            <td data-label="ใบประกาศ">{!! $code ? '<code>'.e($code).'</code>' : '<span class="text-tr-muted">—</span>' !!}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-tr-muted">{{ $search !== '' || $status ? 'ไม่พบผู้เรียนตามเงื่อนไข' : 'ยังไม่มีผู้ลงทะเบียนเรียนคอร์สนี้' }}</td></tr>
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
