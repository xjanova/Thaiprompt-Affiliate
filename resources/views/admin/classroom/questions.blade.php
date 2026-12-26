@extends('layouts.admin-royal')

@section('title', $lesson ? 'ข้อแบบฝึกหัด: '.$lesson->title : 'คลังข้อสอบ'.($course->isRoleTraining() ? $course->roleLabel() : ''))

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
<div class="min-w-0 space-y-4 md:space-y-5">
    <x-royal.page-header icon="fa-list-check" :back="route('admin.classroom.courses.edit', $course)" class="!mb-0" :title="$lesson ? 'ข้อแบบฝึกหัด: '.$lesson->title : 'คลังข้อสอบท้ายคอร์ส'">
        <x-slot:sub>{{ $courseKind }} · {{ $course->title }} —
            @if($lesson)
                เปิดใช้ {{ number_format($activeCount) }} ข้อ · ผู้เรียนทำทุกข้อที่เปิด ต้องตอบถูกอย่างน้อย {{ (int) $lesson->pass_percent }}% · ทำซ้ำได้ไม่จำกัด · ไม่ปนกับข้อสอบท้ายคอร์ส
            @else
                เปิดใช้ {{ number_format($activeCount) }} ข้อ · สุ่มออกสอบครั้งละ {{ $course->question_count }} ข้อ (ผ่าน {{ $course->pass_score }}) · ตอนสอบระบบสลับลำดับตัวเลือกให้เอง
            @endif
        </x-slot:sub>
            @if($lesson)
                <a href="{{ route('admin.classroom.questions.index', $course) }}" class="tr-btn"><i class="fas fa-list-check"></i> ข้อสอบท้ายคอร์ส</a>
            @endif
            <a href="{{ route('admin.classroom.questions.create', $listParams) }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus"></i> เพิ่ม{{ $noun }}</a>
    </x-royal.page-header>

    @if(! $lesson && $course->isRoleTraining() && $activeCount < $course->question_count)
        <div class="tr-card tr-card-body border-l-4 border-l-tr-danger"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ข้อสอบที่เปิดใช้ ({{ $activeCount }}) น้อยกว่าจำนวนที่สุ่มต่อครั้ง ({{ $course->question_count }}) — ระบบจะสุ่มเท่าที่มีและลดเกณฑ์ผ่านตามสัดส่วน</div>
    @elseif(! $lesson && ! $course->isRoleTraining() && $activeCount === 0)
        <div class="tr-card tr-card-body border-l-4 border-l-tr-success">ℹ️ หลักสูตรนี้ยังไม่มีข้อสอบท้ายหลักสูตร — ผู้เรียนเรียนครบทุกบทก็จบหลักสูตร (เพิ่มข้อสอบเมื่อต้องการให้สอบก่อนรับใบประกาศ)</div>
    @elseif($lesson && $activeCount === 0)
        <div class="tr-card tr-card-body border-l-4 border-l-tr-danger"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> บทแบบฝึกหัดนี้ยังไม่มีข้อที่เปิดใช้ — ผู้เรียนจะยังทำบทนี้ไม่ได้</div>
    @endif

    @if($exerciseLessons->isNotEmpty())
        <div class="flex flex-wrap items-center gap-1.5">
            <span class="text-tr-muted text-xs">บทแบบฝึกหัดในคอร์สนี้:</span>
            @foreach($exerciseLessons as $ex)
                <a href="{{ route('admin.classroom.questions.index', [$course, 'lesson' => $ex->id]) }}" class="tr-pill {{ $lesson && (int) $lesson->id === (int) $ex->id ? 'is-info' : '' }} no-underline">{{ $ex->title }}</a>
            @endforeach
        </div>
    @endif

    <form method="GET" class="tr-card tr-card-body flex flex-wrap items-center gap-2.5">
        @if($lesson)
            <input type="hidden" name="lesson" value="{{ $lesson->id }}">
        @endif
        <input name="q" value="{{ $search }}" class="tr-input flex-1 min-w-[200px]" placeholder="ค้นหาคำถาม">
        <select name="status" class="tr-select w-auto min-w-[150px]">
            <option value="">ทุกสถานะ</option>
            <option value="active" @selected($status === 'active')>เปิดใช้</option>
            <option value="inactive" @selected($status === 'inactive')>ปิดอยู่</option>
        </select>
        <button type="submit" class="tr-btn"><i class="fas fa-magnifying-glass"></i> ค้นหา</button>
    </form>

    <div class="flex flex-col gap-3">
        @forelse($questions as $question)
            <div class="tr-card tr-card-body" style="display:flex; flex-direction:column; gap:10px; @if(! $question->is_active) opacity:.62; @endif">
                <div class="flex flex-wrap gap-2.5 justify-between items-start">
                    <div class="flex-1 min-w-0 font-bold text-tr-ink leading-normal">
                        <span class="text-tr-muted text-xs">#{{ $question->id }} · {{ $question->typeLabel() }}</span> {{ $question->question }}
                    </div>
                    <span class="tr-pill {{ $question->is_active ? 'is-success' : '' }}">{{ $question->is_active ? 'เปิดใช้' : 'ปิดอยู่' }}</span>
                </div>
                @php $rightIndexes = $question->correctIndexes(); @endphp
                <ol class="m-0 pl-5 text-sm text-tr-ink leading-relaxed">
                    @foreach($question->choiceList() as $ci => $choice)
                        @php $isRight = in_array($ci, $rightIndexes, true); @endphp
                        <li class="{{ $isRight ? 'font-bold text-tr-success' : '' }}">
                            {{ $choice }} @if($isRight) <i class="fas fa-circle-check" aria-label="คำตอบที่ถูก"></i> @endif
                        </li>
                    @endforeach
                </ol>
                @unless($question->isUsable())
                    <div class="text-xs text-tr-warning"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ข้อนี้ยังใช้ไม่ได้ (ตัวเลือกไม่พอหรือไม่มีคำตอบที่ถูก) — ระบบจะข้ามข้อนี้</div>
                @endunless
                @if($question->explanation)
                    <div class="text-tr-muted text-sm"><i class="fas fa-lightbulb"></i> {{ $question->explanation }}</div>
                @endif
                <div class="flex flex-wrap items-center justify-end gap-1.5">
                    <a href="{{ route('admin.classroom.questions.edit', $question) }}" class="tr-btn tr-btn-sm"><i class="fas fa-pen"></i> แก้ไข</a>
                    @component('admin.users._row-menu')
                        <form method="POST" action="{{ route('admin.classroom.questions.toggle', $question) }}">
                        @csrf
                        <button type="submit" class="tr-btn tr-btn-sm tr-btn-ghost">{{ $question->is_active ? 'ปิดข้อนี้' : 'เปิดใช้' }}</button>
                    </form>
                    <form method="POST" action="{{ route('admin.classroom.questions.destroy', $question) }}"
                          x-data data-confirm="ลบ{{ $noun }} #{{ $question->id }} ถาวร? (ถ้าแค่ไม่อยากให้ใช้ ใช้ปุ่มปิดข้อนี้แทน)" data-confirm-ok="ลบ" data-confirm-tone="danger" data-once>
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="tr-btn tr-btn-sm tr-btn-ghost text-tr-danger"><i class="fas fa-trash"></i> ลบ</button>
                    </form>
                    @endcomponent
                </div>
            </div>
        @empty
            <div class="tr-card tr-card-body text-center p-7">
                <p class="text-tr-muted mb-3">{{ $search !== '' || $status ? 'ไม่พบ'.$noun.'ตามเงื่อนไข' : ($lesson ? 'ยังไม่มีข้อแบบฝึกหัดในบทนี้' : 'ยังไม่มีข้อสอบในคอร์สนี้') }}</p>
                <a href="{{ route('admin.classroom.questions.create', $listParams) }}" class="tr-btn tr-btn-primary tr-btn-sm"><i class="fas fa-plus"></i> เพิ่ม{{ $noun }}</a>
            </div>
        @endforelse
    </div>

    @if($questions->hasPages())
        <div>{{ $questions->links('components.royal.pagination') }}</div>
    @endif
</div>
@endsection
