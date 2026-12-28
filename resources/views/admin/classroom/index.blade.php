@extends('layouts.admin-royal')

@section('title', 'ห้องเรียนเศรษฐี')

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: ห้องเรียน (หลังบ้าน) — คอร์สอบรม 3 บทบาท + หลักสูตรทั่วไป
     ข้อมูลจาก Admin\ClassroomAdminController@index:
       $courses (คอร์สอบรมตามบทบาท + lessons_count, active_lessons_count, active_questions_count (ข้อสอบท้ายคอร์ส),
                 submitted_attempts_count, passed_attempts_count), $certCounts (role → จำนวนผู้ผ่าน)
       $generalCourses (หลักสูตรทั่วไป + category, lessons_count, active_lessons_count, enrollments_count,
                 completed_enrollments_count, course_certificates_count), $certificateTotal
     ════════════════════════════════════════════════════════════ --}}
@php
    $acIcons = ['seller' => 'fa-store', 'rider' => 'fa-motorcycle', 'buyer' => 'fa-basket-shopping', 'partner' => 'fa-users'];
@endphp
<div class="min-w-0 space-y-4 md:space-y-5">
    <x-royal.page-header icon="fa-graduation-cap" class="!mb-0" title="ห้องเรียนเศรษฐี">
        <x-slot:sub>อบรมตามบทบาท: ดูวิดีโอครบ + สอบผ่าน → ป้าย "ผ่านการอบรม" ข้างป้ายยืนยันตัวตน และคะแนนความประพฤติ · ไม่บังคับ (ไม่ใช่ด่านเปิดร้าน/รับงาน/สั่งของ) · หลักสูตรทั่วไป: เรียนจบได้ใบประกาศ + XP</x-slot:sub>
            @component('admin.users._row-menu', ['small' => false])
                <a href="{{ route('admin.classroom.categories.index') }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-folder-tree"></i> หมวด</a>
            <a href="{{ route('admin.classroom.badges.index') }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-medal"></i> ตราสัญลักษณ์</a>
            <a href="{{ route('admin.classroom.certificates.index') }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-certificate"></i> ใบประกาศ ({{ number_format($certificateTotal) }})</a>
            @endcomponent
            <a href="{{ route('admin.classroom.courses.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus"></i> สร้างหลักสูตรใหม่</a>
    </x-royal.page-header>


    <h2 class="flex items-center gap-2 text-base font-bold [&>i]:text-tr-gold-ink"><i class="fas fa-user-graduate text-tr-gold-ink"></i> อบรมตามบทบาท</h2>

    @if($courses->isEmpty())
        <div class="tr-card tr-card-body text-center p-8">
            <div class="text-tr-gold-ink text-3xl"><i class="fas fa-book" aria-hidden="true"></i></div>
            <p class="text-tr-muted">ยังไม่มีคอร์ส — รัน <code>php artisan db:seed --class=ClassroomSeeder</code> เพื่อสร้างคอร์สตั้งต้น 3 บทบาท</p>
        </div>
    @else
        <div class="grid gap-3.5 grid-cols-[repeat(auto-fit,minmax(min(100%,300px),1fr))]">
            @foreach($courses as $course)
                @php
                    $passRate = $course->submitted_attempts_count > 0 ? round($course->passed_attempts_count * 100 / $course->submitted_attempts_count, 1) : null;
                    $short = $course->active_questions_count < $course->question_count;
                @endphp
                <div class="tr-card tr-card-body flex flex-col gap-3">
                    <div class="flex items-start justify-between gap-2.5">
                        <div class="flex min-w-0 items-start gap-2.5">
                            <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl border border-tr-gold-line bg-tr-raised text-tr-gold-ink"><i class="fas {{ $acIcons[$course->role] ?? 'fa-graduation-cap' }}"></i></span>
                            <div>
                                <div class="text-tr-muted text-xs">คอร์ส{{ $course->roleLabel() }} · กติการุ่น {{ $course->rules_version }}</div>
                                <div class="font-bold text-tr-ink leading-snug">{{ $course->title }}</div>
                            </div>
                        </div>
                        <span class="tr-pill shrink-0 {{ $course->is_active ? 'is-success' : '' }}">{{ $course->is_active ? 'เปิดอยู่' : 'ปิดอยู่' }}</span>
                    </div>

                    <div class="grid gap-3.5 grid-cols-2">
                        <div class="border border-tr-border bg-tr-sunken py-2.5 px-3 rounded-xl">
                            <div class="text-tr-muted text-xs">บทเรียน (เปิด/ทั้งหมด)</div>
                            <div class="tr-num text-2xl font-bold">{{ $course->active_lessons_count }}<span class="text-tr-muted text-sm">/{{ $course->lessons_count }}</span></div>
                        </div>
                        <div class="border border-tr-border bg-tr-sunken py-2.5 px-3 rounded-xl">
                            <div class="text-tr-muted text-xs">ข้อสอบที่เปิด (สุ่ม {{ $course->question_count }})</div>
                            <div class="tr-num text-2xl font-bold {{ $short ? 'text-tr-warning' : '' }}">{{ $course->active_questions_count }}</div>
                        </div>
                        <div class="border border-tr-border bg-tr-sunken py-2.5 px-3 rounded-xl">
                            <div class="text-tr-muted text-xs">ผ่านการอบรม</div>
                            <div class="tr-num text-2xl font-bold">{{ number_format((int) ($certCounts[$course->role] ?? 0)) }}</div>
                        </div>
                        <div class="border border-tr-border bg-tr-sunken py-2.5 px-3 rounded-xl">
                            <div class="text-tr-muted text-xs">อัตราสอบผ่าน ({{ number_format($course->submitted_attempts_count) }} ครั้ง)</div>
                            <div class="tr-num text-2xl font-bold">{{ $passRate === null ? '—' : $passRate.'%' }}</div>
                        </div>
                    </div>

                    @if($course->active_lessons_count === 0)
                        <div class="text-tr-muted text-xs"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ยังไม่มีบทเรียน — ผู้ใช้ยังสอบไม่ได้จนกว่าจะเพิ่มวิดีโออย่างน้อย 1 บท</div>
                    @endif
                    @if($short)
                        <div class="text-tr-muted text-xs"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ข้อสอบที่เปิดน้อยกว่าจำนวนที่สุ่ม — ระบบจะสุ่มเท่าที่มีและลดเกณฑ์ผ่านตามสัดส่วน</div>
                    @endif

                    <div class="flex flex-wrap items-center gap-2.5 mt-auto">
                        <a href="{{ route('admin.classroom.courses.edit', $course) }}" class="tr-btn tr-btn-primary tr-btn-sm"><i class="fas fa-pen"></i> คอร์ส &amp; บทเรียน</a>
                        <a href="{{ route('admin.classroom.questions.index', $course) }}" class="tr-btn tr-btn-sm"><i class="fas fa-list-check"></i> คลังข้อสอบ</a>
                        <a href="{{ route('admin.classroom.stats', $course) }}" class="tr-btn tr-btn-sm"><i class="fas fa-chart-simple"></i> สถิติ</a>
                        <a href="{{ route('admin.classroom.learners', $course) }}" class="tr-btn tr-btn-sm"><i class="fas fa-users"></i> ผู้เรียน</a>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- ── หลักสูตรทั่วไป ── --}}
    <div class="tr-card tr-card-body flex flex-col gap-3">
        <div class="flex flex-wrap items-center gap-2.5 justify-between">
            <h2 class="flex items-center gap-2 text-base font-bold [&>i]:text-tr-gold-ink"><i class="fas fa-book-open text-tr-gold-ink"></i> หลักสูตรทั่วไป ({{ $generalCourses->count() }})</h2>
            <span class="text-tr-muted text-xs">เรียนครบ (+สอบท้ายหลักสูตรถ้ามีข้อสอบ) → ใบประกาศ + XP · XP ไม่ใช่เงิน</span>
        </div>

        @if($generalCourses->isEmpty())
            <div class="text-center p-5">
                <div class="text-tr-gold-ink text-3xl"><i class="fas fa-book-open" aria-hidden="true"></i></div>
                <p class="text-tr-muted mt-1.5 mb-3">ยังไม่มีหลักสูตรทั่วไป</p>
                <a href="{{ route('admin.classroom.courses.create') }}" class="tr-btn tr-btn-primary tr-btn-sm"><i class="fas fa-plus"></i> สร้างหลักสูตรใหม่</a>
            </div>
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>หลักสูตร</th><th>สำหรับ</th><th>หมวด</th><th>บทเรียน (เปิด/ทั้งหมด)</th><th>ผู้เรียน</th><th>เรียนจบ</th><th>สถานะ</th><th></th></tr></thead>
                    <tbody>
                        @foreach($generalCourses as $gc)
                            <tr class="{{ $gc->is_active ? '' : 'opacity-60' }}">
                                <td data-label="หลักสูตร">
                                    <div class="font-bold leading-snug">{{ $gc->title }} @if($gc->is_featured) <span class="tr-pill is-info">แนะนำ</span> @endif</div>
                                    <div class="text-tr-muted text-xs">ระดับ{{ $gc->levelLabel() }} · {{ number_format((int) $gc->xp_reward) }} XP · {{ $gc->certificate_enabled ? 'มีใบประกาศ' : 'ไม่มีใบประกาศ' }}</div>
                                </td>
                                <td data-label="สำหรับ">{{ $gc->audienceLabel() }}</td>
                                <td data-label="หมวด">{{ $gc->category ? trim(($gc->category->icon ?? '').' '.$gc->category->name) : '—' }}</td>
                                <td data-label="บทเรียน (เปิด/ทั้งหมด)">{{ number_format($gc->active_lessons_count) }}<span class="text-tr-muted">/{{ number_format($gc->lessons_count) }}</span></td>
                                <td data-label="ผู้เรียน">{{ number_format($gc->enrollments_count) }}</td>
                                <td data-label="เรียนจบ">{{ number_format($gc->completed_enrollments_count) }} <span class="text-tr-muted text-xs">· ใบประกาศ {{ number_format($gc->course_certificates_count) }}</span></td>
                                <td data-label="สถานะ"><span class="tr-pill {{ $gc->is_active ? 'is-success' : '' }}">{{ $gc->is_active ? 'เปิดอยู่' : 'ปิดอยู่' }}</span></td>
                                <td class="act">
                                    <div class="flex items-center gap-1.5 flex-nowrap">
                                        <a href="{{ route('admin.classroom.courses.edit', $gc) }}" class="tr-btn tr-btn-primary tr-btn-sm"><i class="fas fa-pen"></i> แก้ไข</a>
                                        <a href="{{ route('admin.classroom.learners', $gc) }}" class="tr-btn tr-btn-sm"><i class="fas fa-users"></i> ผู้เรียน</a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
