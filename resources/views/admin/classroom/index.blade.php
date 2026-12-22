@extends('layouts.admin-v4')

@section('title', 'ห้องเรียน')

@push('styles')
    @include('admin.classroom.partials.styles')
@endpush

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
<div class="ac-scope">
    <div class="ac-row ac-between">
        <div style="flex:1; min-width:240px;">
            <div class="ac-eyebrow">หลังบ้าน · ตลาด · การอบรม</div>
            <h1 class="ac-h1">🎓 ห้องเรียน</h1>
            <p class="tp-muted" style="margin:6px 0 0; font-size:.85rem;">
                อบรมตามบทบาท: ดูวิดีโอครบ + สอบผ่าน → ป้าย "ผ่านการอบรม" ข้างป้ายยืนยันตัวตน และคะแนนความประพฤติ · ไม่บังคับ (ไม่ใช่ด่านเปิดร้าน/รับงาน/สั่งของ) · หลักสูตรทั่วไป: เรียนจบได้ใบประกาศ + XP
            </p>
        </div>
        <div class="ac-row">
            <a href="{{ route('admin.classroom.categories.index') }}" class="tp-btn tp-btn-sm"><i class="fas fa-folder-tree"></i> หมวด</a>
            <a href="{{ route('admin.classroom.badges.index') }}" class="tp-btn tp-btn-sm"><i class="fas fa-medal"></i> ตราสัญลักษณ์</a>
            <a href="{{ route('admin.classroom.certificates.index') }}" class="tp-btn tp-btn-sm"><i class="fas fa-certificate"></i> ใบประกาศ ({{ number_format($certificateTotal) }})</a>
            <a href="{{ route('admin.classroom.courses.create') }}" class="tp-btn tp-btn-primary tp-btn-sm"><i class="fas fa-plus"></i> สร้างหลักสูตรใหม่</a>
        </div>
    </div>

    @if(session('success'))
        <div class="tp-card ac-flash">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="tp-card ac-flash-bad">{{ session('error') }}</div>
    @endif

    <h2 class="ac-h2"><i class="fas fa-user-graduate" style="color:var(--deep1);"></i> อบรมตามบทบาท</h2>

    @if($courses->isEmpty())
        <div class="tp-card" style="text-align:center; padding:32px;">
            <div style="font-size:2rem;">📚</div>
            <p class="tp-muted">ยังไม่มีคอร์ส — รัน <code>php artisan db:seed --class=ClassroomSeeder</code> เพื่อสร้างคอร์สตั้งต้น 3 บทบาท</p>
        </div>
    @else
        <div class="ac-grid">
            @foreach($courses as $course)
                @php
                    $passRate = $course->submitted_attempts_count > 0 ? round($course->passed_attempts_count * 100 / $course->submitted_attempts_count, 1) : null;
                    $short = $course->active_questions_count < $course->question_count;
                @endphp
                <div class="tp-card" style="display:flex; flex-direction:column; gap:12px;">
                    <div class="ac-row ac-between">
                        <div class="ac-row">
                            <span class="tp-tile" style="width:44px; height:44px; border-radius:14px; background:#042C53; color:#FAC775;"><i class="fas {{ $acIcons[$course->role] ?? 'fa-graduation-cap' }}"></i></span>
                            <div>
                                <div class="tp-muted" style="font-size:.75rem;">คอร์ส{{ $course->roleLabel() }} · กติการุ่น {{ $course->rules_version }}</div>
                                <div style="font-weight:800; color:var(--ink); line-height:1.35;">{{ $course->title }}</div>
                            </div>
                        </div>
                        <span class="tp-pill {{ $course->is_active ? 'ac-pill-ok' : 'ac-pill-off' }}">{{ $course->is_active ? 'เปิดอยู่' : 'ปิดอยู่' }}</span>
                    </div>

                    <div class="ac-kpis" style="grid-template-columns:repeat(2, 1fr);">
                        <div class="tp-inset-sm" style="padding:10px 12px; border-radius:14px;">
                            <div class="tp-muted" style="font-size:.72rem;">บทเรียน (เปิด/ทั้งหมด)</div>
                            <div class="ac-kpi-v">{{ $course->active_lessons_count }}<span class="tp-muted" style="font-size:.8rem;">/{{ $course->lessons_count }}</span></div>
                        </div>
                        <div class="tp-inset-sm" style="padding:10px 12px; border-radius:14px;">
                            <div class="tp-muted" style="font-size:.72rem;">ข้อสอบที่เปิด (สุ่ม {{ $course->question_count }})</div>
                            <div class="ac-kpi-v" @if($short) style="color:var(--tr-warning);" @endif>{{ $course->active_questions_count }}</div>
                        </div>
                        <div class="tp-inset-sm" style="padding:10px 12px; border-radius:14px;">
                            <div class="tp-muted" style="font-size:.72rem;">ผ่านการอบรม</div>
                            <div class="ac-kpi-v">{{ number_format((int) ($certCounts[$course->role] ?? 0)) }}</div>
                        </div>
                        <div class="tp-inset-sm" style="padding:10px 12px; border-radius:14px;">
                            <div class="tp-muted" style="font-size:.72rem;">อัตราสอบผ่าน ({{ number_format($course->submitted_attempts_count) }} ครั้ง)</div>
                            <div class="ac-kpi-v">{{ $passRate === null ? '—' : $passRate.'%' }}</div>
                        </div>
                    </div>

                    @if($course->active_lessons_count === 0)
                        <div class="tp-muted" style="font-size:.78rem;">⚠️ ยังไม่มีบทเรียน — ผู้ใช้ยังสอบไม่ได้จนกว่าจะเพิ่มวิดีโออย่างน้อย 1 บท</div>
                    @endif
                    @if($short)
                        <div class="tp-muted" style="font-size:.78rem;">⚠️ ข้อสอบที่เปิดน้อยกว่าจำนวนที่สุ่ม — ระบบจะสุ่มเท่าที่มีและลดเกณฑ์ผ่านตามสัดส่วน</div>
                    @endif

                    <div class="ac-row" style="margin-top:auto;">
                        <a href="{{ route('admin.classroom.courses.edit', $course) }}" class="tp-btn tp-btn-primary tp-btn-sm"><i class="fas fa-pen"></i> คอร์ส &amp; บทเรียน</a>
                        <a href="{{ route('admin.classroom.questions.index', $course) }}" class="tp-btn tp-btn-sm"><i class="fas fa-list-check"></i> คลังข้อสอบ</a>
                        <a href="{{ route('admin.classroom.stats', $course) }}" class="tp-btn tp-btn-sm"><i class="fas fa-chart-simple"></i> สถิติ</a>
                        <a href="{{ route('admin.classroom.learners', $course) }}" class="tp-btn tp-btn-sm"><i class="fas fa-users"></i> ผู้เรียน</a>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- ── หลักสูตรทั่วไป ── --}}
    <div class="tp-card" style="display:flex; flex-direction:column; gap:12px;">
        <div class="ac-row ac-between">
            <h2 class="ac-h2"><i class="fas fa-book-open" style="color:var(--deep1);"></i> หลักสูตรทั่วไป ({{ $generalCourses->count() }})</h2>
            <span class="tp-muted" style="font-size:.78rem;">เรียนครบ (+สอบท้ายหลักสูตรถ้ามีข้อสอบ) → ใบประกาศ + XP · XP ไม่ใช่เงิน</span>
        </div>

        @if($generalCourses->isEmpty())
            <div style="text-align:center; padding:20px;">
                <div style="font-size:2rem;">📘</div>
                <p class="tp-muted" style="margin:6px 0 12px;">ยังไม่มีหลักสูตรทั่วไป</p>
                <a href="{{ route('admin.classroom.courses.create') }}" class="tp-btn tp-btn-primary tp-btn-sm"><i class="fas fa-plus"></i> สร้างหลักสูตรใหม่</a>
            </div>
        @else
            <div class="ac-scroll">
                <table class="ac-table">
                    <thead><tr><th>หลักสูตร</th><th>สำหรับ</th><th>หมวด</th><th>บทเรียน (เปิด/ทั้งหมด)</th><th>ผู้เรียน</th><th>เรียนจบ</th><th>สถานะ</th><th></th></tr></thead>
                    <tbody>
                        @foreach($generalCourses as $gc)
                            <tr @if(! $gc->is_active) style="opacity:.6;" @endif>
                                <td>
                                    <div style="font-weight:700; line-height:1.4;">{{ $gc->title }} @if($gc->is_featured) <span class="tp-pill ac-pill-navy">แนะนำ</span> @endif</div>
                                    <div class="tp-muted" style="font-size:.75rem;">ระดับ{{ $gc->levelLabel() }} · {{ number_format((int) $gc->xp_reward) }} XP · {{ $gc->certificate_enabled ? 'มีใบประกาศ' : 'ไม่มีใบประกาศ' }}</div>
                                </td>
                                <td>{{ $gc->audienceLabel() }}</td>
                                <td>{{ $gc->category ? trim(($gc->category->icon ?? '').' '.$gc->category->name) : '—' }}</td>
                                <td>{{ number_format($gc->active_lessons_count) }}<span class="tp-muted">/{{ number_format($gc->lessons_count) }}</span></td>
                                <td>{{ number_format($gc->enrollments_count) }}</td>
                                <td>{{ number_format($gc->completed_enrollments_count) }} <span class="tp-muted" style="font-size:.75rem;">· ใบประกาศ {{ number_format($gc->course_certificates_count) }}</span></td>
                                <td><span class="tp-pill {{ $gc->is_active ? 'ac-pill-ok' : 'ac-pill-off' }}">{{ $gc->is_active ? 'เปิดอยู่' : 'ปิดอยู่' }}</span></td>
                                <td>
                                    <div class="ac-row" style="gap:6px; flex-wrap:nowrap;">
                                        <a href="{{ route('admin.classroom.courses.edit', $gc) }}" class="tp-btn tp-btn-primary tp-btn-sm"><i class="fas fa-pen"></i> แก้ไข</a>
                                        <a href="{{ route('admin.classroom.learners', $gc) }}" class="tp-btn tp-btn-sm"><i class="fas fa-users"></i> ผู้เรียน</a>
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
