@extends('layouts.admin-v4')

@section('title', $lesson ? 'ข้อแบบฝึกหัด: '.$lesson->title : 'คลังข้อสอบ'.($course->isRoleTraining() ? $course->roleLabel() : ''))

@push('styles')
    @include('admin.classroom.partials.styles')
@endpush

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: คลังข้อสอบของคอร์ส (หลังบ้านห้องเรียน)
     ข้อมูลจาก Admin\ClassroomAdminController@questions:
       $course, $lesson (บทแบบฝึกหัด ถ้าเปิดด้วย ?lesson=ID · null = ข้อสอบท้ายคอร์ส), $questions (paginate 30),
       $status (active|inactive|null), $search, $activeCount, $exerciseLessons (บทแบบฝึกหัดในคอร์ส — ทางลัด)
     ข้อสอบท้ายคอร์ส = lesson_id null เท่านั้น · ข้อแบบฝึกหัดไม่ปนในคลังข้อสอบ
     ════════════════════════════════════════════════════════════ --}}
@php
    $courseKind = $course->isRoleTraining() ? 'คอร์ส'.$course->roleLabel() : 'หลักสูตรทั่วไป';
    $listParams = $lesson ? [$course, 'lesson' => $lesson->id] : [$course];
    $noun = $lesson ? 'ข้อแบบฝึกหัด' : 'ข้อสอบ';
@endphp
<div class="ac-scope">
    <div class="ac-row ac-between">
        <div style="flex:1; min-width:240px;">
            <div class="ac-eyebrow">หลังบ้าน · ห้องเรียน · {{ $courseKind }} · {{ $course->title }}</div>
            @if($lesson)
                <h1 class="ac-h1">ข้อแบบฝึกหัด: {{ $lesson->title }}</h1>
                <p class="tp-muted" style="margin:6px 0 0; font-size:.85rem;">
                    เปิดใช้ {{ number_format($activeCount) }} ข้อ · ผู้เรียนทำทุกข้อที่เปิด ต้องตอบถูกอย่างน้อย {{ (int) $lesson->pass_percent }}% · ทำซ้ำได้ไม่จำกัด · ไม่ปนกับข้อสอบท้ายคอร์ส
                </p>
            @else
                <h1 class="ac-h1">คลังข้อสอบท้ายคอร์ส</h1>
                <p class="tp-muted" style="margin:6px 0 0; font-size:.85rem;">
                    เปิดใช้ {{ number_format($activeCount) }} ข้อ · สุ่มออกสอบครั้งละ {{ $course->question_count }} ข้อ (ผ่าน {{ $course->pass_score }}) · ตอนสอบระบบสลับลำดับตัวเลือกให้เอง
                </p>
            @endif
        </div>
        <div class="ac-row">
            <a href="{{ route('admin.classroom.courses.edit', $course) }}" class="tp-btn tp-btn-sm"><i class="fas fa-arrow-left"></i> คอร์ส</a>
            @if($lesson)
                <a href="{{ route('admin.classroom.questions.index', $course) }}" class="tp-btn tp-btn-sm"><i class="fas fa-list-check"></i> ข้อสอบท้ายคอร์ส</a>
            @endif
            <a href="{{ route('admin.classroom.questions.create', $listParams) }}" class="tp-btn tp-btn-primary tp-btn-sm"><i class="fas fa-plus"></i> เพิ่ม{{ $noun }}</a>
        </div>
    </div>

    @if(session('success'))
        <div class="tp-card ac-flash">{{ session('success') }}</div>
    @endif
    @if(! $lesson && $course->isRoleTraining() && $activeCount < $course->question_count)
        <div class="tp-card ac-flash-bad">⚠️ ข้อสอบที่เปิดใช้ ({{ $activeCount }}) น้อยกว่าจำนวนที่สุ่มต่อครั้ง ({{ $course->question_count }}) — ระบบจะสุ่มเท่าที่มีและลดเกณฑ์ผ่านตามสัดส่วน</div>
    @elseif(! $lesson && ! $course->isRoleTraining() && $activeCount === 0)
        <div class="tp-card ac-flash">ℹ️ หลักสูตรนี้ยังไม่มีข้อสอบท้ายหลักสูตร — ผู้เรียนเรียนครบทุกบทก็จบหลักสูตร (เพิ่มข้อสอบเมื่อต้องการให้สอบก่อนรับใบประกาศ)</div>
    @elseif($lesson && $activeCount === 0)
        <div class="tp-card ac-flash-bad">⚠️ บทแบบฝึกหัดนี้ยังไม่มีข้อที่เปิดใช้ — ผู้เรียนจะยังทำบทนี้ไม่ได้</div>
    @endif

    @if($exerciseLessons->isNotEmpty())
        <div class="ac-row" style="gap:6px;">
            <span class="tp-muted" style="font-size:.78rem;">บทแบบฝึกหัดในคอร์สนี้:</span>
            @foreach($exerciseLessons as $ex)
                <a href="{{ route('admin.classroom.questions.index', [$course, 'lesson' => $ex->id]) }}" class="tp-pill {{ $lesson && (int) $lesson->id === (int) $ex->id ? 'ac-pill-navy' : '' }}" style="text-decoration:none;">{{ $ex->title }}</a>
            @endforeach
        </div>
    @endif

    <form method="GET" class="tp-card ac-row">
        @if($lesson)
            <input type="hidden" name="lesson" value="{{ $lesson->id }}">
        @endif
        <input name="q" value="{{ $search }}" class="tp-input" style="flex:1; min-width:200px;" placeholder="ค้นหาคำถาม">
        <select name="status" class="tp-input" style="width:auto; min-width:150px;">
            <option value="">ทุกสถานะ</option>
            <option value="active" @selected($status === 'active')>เปิดใช้</option>
            <option value="inactive" @selected($status === 'inactive')>ปิดอยู่</option>
        </select>
        <button type="submit" class="tp-btn"><i class="fas fa-magnifying-glass"></i> ค้นหา</button>
    </form>

    <div style="display:flex; flex-direction:column; gap:12px;">
        @forelse($questions as $question)
            <div class="tp-card" style="display:flex; flex-direction:column; gap:10px; @if(! $question->is_active) opacity:.62; @endif">
                <div class="ac-row ac-between" style="align-items:flex-start;">
                    <div style="flex:1; min-width:0; font-weight:700; color:var(--ink); line-height:1.5;">
                        <span class="tp-muted" style="font-size:.75rem;">#{{ $question->id }} · {{ $question->typeLabel() }}</span> {{ $question->question }}
                    </div>
                    <span class="tp-pill {{ $question->is_active ? 'ac-pill-ok' : 'ac-pill-off' }}">{{ $question->is_active ? 'เปิดใช้' : 'ปิดอยู่' }}</span>
                </div>
                @php $rightIndexes = $question->correctIndexes(); @endphp
                <ol style="margin:0; padding-left:20px; font-size:.86rem; color:var(--ink); line-height:1.7;">
                    @foreach($question->choiceList() as $ci => $choice)
                        @php $isRight = in_array($ci, $rightIndexes, true); @endphp
                        <li @if($isRight) style="font-weight:800; color:var(--tr-success);" @endif>
                            {{ $choice }} @if($isRight) <i class="fas fa-circle-check" aria-label="คำตอบที่ถูก"></i> @endif
                        </li>
                    @endforeach
                </ol>
                @unless($question->isUsable())
                    <div class="tp-muted" style="font-size:.78rem; color:var(--tr-warning);">⚠️ ข้อนี้ยังใช้ไม่ได้ (ตัวเลือกไม่พอหรือไม่มีคำตอบที่ถูก) — ระบบจะข้ามข้อนี้</div>
                @endunless
                @if($question->explanation)
                    <div class="tp-muted" style="font-size:.8rem;"><i class="fas fa-lightbulb"></i> {{ $question->explanation }}</div>
                @endif
                <div class="ac-row" style="justify-content:flex-end; gap:6px;">
                    <a href="{{ route('admin.classroom.questions.edit', $question) }}" class="tp-btn tp-btn-sm"><i class="fas fa-pen"></i> แก้ไข</a>
                    <form method="POST" action="{{ route('admin.classroom.questions.toggle', $question) }}">
                        @csrf
                        <button type="submit" class="tp-btn tp-btn-sm">{{ $question->is_active ? 'ปิดข้อนี้' : 'เปิดใช้' }}</button>
                    </form>
                    <form method="POST" action="{{ route('admin.classroom.questions.destroy', $question) }}"
                          x-data x-on:submit="if (!confirm('ลบ{{ $noun }} #{{ $question->id }} ถาวร? (ถ้าแค่ไม่อยากให้ใช้ ใช้ปุ่มปิดข้อนี้แทน)')) $event.preventDefault()">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="tp-btn tp-btn-sm ac-danger"><i class="fas fa-trash"></i> ลบ</button>
                    </form>
                </div>
            </div>
        @empty
            <div class="tp-card" style="text-align:center; padding:28px;">
                <p class="tp-muted" style="margin:0 0 12px;">{{ $search !== '' || $status ? 'ไม่พบ'.$noun.'ตามเงื่อนไข' : ($lesson ? 'ยังไม่มีข้อแบบฝึกหัดในบทนี้' : 'ยังไม่มีข้อสอบในคอร์สนี้') }}</p>
                <a href="{{ route('admin.classroom.questions.create', $listParams) }}" class="tp-btn tp-btn-primary tp-btn-sm"><i class="fas fa-plus"></i> เพิ่ม{{ $noun }}</a>
            </div>
        @endforelse
    </div>

    @if($questions->hasPages())
        <div>{{ $questions->links('components.royal.pagination') }}</div>
    @endif
</div>
@endsection
