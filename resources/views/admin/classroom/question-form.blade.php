@extends('layouts.admin-royal')

@section('title', ($lesson ? ($question->exists ? 'แก้ไขข้อแบบฝึกหัด' : 'เพิ่มข้อแบบฝึกหัด') : ($question->exists ? 'แก้ไขข้อสอบ' : 'เพิ่มข้อสอบ')))

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: เพิ่ม/แก้ไขข้อสอบ หรือข้อแบบฝึกหัด (หลังบ้านห้องเรียน)
     ข้อมูลจาก Admin\ClassroomAdminController@createQuestion / editQuestion: $course, $question,
       $lesson (บทแบบฝึกหัด · null = ข้อสอบท้ายคอร์ส)
     ฟิลด์: question · type (single|multiple|true_false) · choices[0..5] (ช่องว่างถูกตัดทิ้ง)
            single/true_false → correct_index (วงกลม) · multiple → correct_indexes[] (ช่องติ๊ก ≥ 1)
            topic (เฉพาะข้อสอบ = ชื่อบทที่มีคำตอบ) · explanation · is_active · lesson_id (ซ่อน — เฉพาะเพิ่มข้อแบบฝึกหัด)
     ถูก/ผิด ใช้ตัวเลือกคงที่ ClassroomQuestion::TRUE_FALSE_CHOICES (ช่องตัวเลือกถูกปิดไม่ส่ง)
     ════════════════════════════════════════════════════════════ --}}
@php
    $existing = $question->choiceList();
    $currentType = (string) old('type', $question->questionType());
    $isTf = $question->questionType() === \App\Models\ClassroomQuestion::TYPE_TRUE_FALSE;
    $choiceValues = [];
    for ($i = 0; $i < \App\Models\ClassroomQuestion::MAX_CHOICES; $i++) {
        $choiceValues[$i] = old('choices.'.$i, $isTf ? '' : ($existing[$i] ?? ''));
    }
    $correct = (string) old('correct_index', $question->correct_index ?? 0);
    $correctMany = array_map('strval', (array) old('correct_indexes', $question->exists ? $question->correctIndexes() : []));
    $questionActive = (bool) old('is_active', $question->is_active ?? true);
    $action = $question->exists ? route('admin.classroom.questions.update', $question) : route('admin.classroom.questions.store', $course);
    $listParams = $lesson ? [$course, 'lesson' => $lesson->id] : [$course];
    $noun = $lesson ? 'ข้อแบบฝึกหัด' : 'ข้อสอบ';
    $courseKind = $course->isRoleTraining() ? 'คอร์ส'.$course->roleLabel() : 'หลักสูตรทั่วไป';
@endphp
<div class="min-w-0 space-y-4 md:space-y-5" style="">
    <x-royal.page-header icon="fa-graduation-cap" :back="route('admin.classroom.questions.index', $listParams)" class="!mb-0" title="">
        <x-slot:title>{{ $question->exists ? 'แก้ไข'.$noun.' #'.$question->id : 'เพิ่ม'.$noun }}</x-slot:title>
        <x-slot:sub>{{ $courseKind }} · {{ $course->title }} · {{ $lesson ? 'แบบฝึกหัด "'.$lesson->title.'"' : 'คลังข้อสอบท้ายคอร์ส' }}</x-slot:sub>
    </x-royal.page-header>


    <form method="POST" action="{{ $action }}" class="min-w-0"
          x-data="{ type: {{ \Illuminate\Support\Js::from($currentType) }} }">
        @csrf
        <section class="tr-card">
        <x-royal.section :title="$noun" icon="fa-circle-question">
        <div class="flex flex-col gap-3.5">
        @if($question->exists)
            @method('PUT')
        @elseif($lesson)
            <input type="hidden" name="lesson_id" value="{{ $lesson->id }}">
        @endif

        <div>
            <label class="tr-label" for="question">คำถาม</label>
            <textarea id="question" name="question" class="tr-textarea" rows="3" maxlength="1000" required>{{ old('question', $question->question) }}</textarea>
            @error('question') <div class="tr-error">{{ $message }}</div> @enderror
        </div>

        <div class="max-w-[320px]">
            <label class="tr-label" for="type">ชนิดข้อ</label>
            <select id="type" name="type" class="tr-select" x-model="type">
                @foreach(\App\Models\ClassroomQuestion::TYPES as $typeKey => $typeLabel)
                    <option value="{{ $typeKey }}" @selected($currentType === $typeKey)>{{ $typeLabel }}</option>
                @endforeach
            </select>
            @error('type') <div class="tr-error">{{ $message }}</div> @enderror
        </div>

        {{-- ตัวเลือกพิมพ์เอง (เลือก 1 ข้อ / หลายข้อ) --}}
        <div x-show="type !== 'true_false'" @if($currentType === 'true_false') x-cloak @endif>
            <span class="tr-label" x-show="type === 'single'">ตัวเลือก (กรอก 2–{{ \App\Models\ClassroomQuestion::MAX_CHOICES }} ข้อ แล้วเลือกวงกลมหน้าคำตอบที่ถูก)</span>
            <span class="tr-label" x-show="type === 'multiple'" x-cloak>ตัวเลือก (กรอก 2–{{ \App\Models\ClassroomQuestion::MAX_CHOICES }} ข้อ แล้วติ๊กทุกข้อที่ถูก — ผู้เรียนต้องเลือกครบพอดีจึงได้คะแนน)</span>
            <div class="flex flex-col gap-2">
                @foreach($choiceValues as $i => $value)
                    <label class="grid grid-cols-[auto_1fr] gap-2.5 items-center">
                        <span>
                            <input type="radio" name="correct_index" value="{{ $i }}" {{ $currentType === 'single' && $correct === (string) $i ? 'checked' : '' }}
                                   x-show="type === 'single'" x-bind:disabled="type !== 'single'" @disabled($currentType !== 'single')
                                   aria-label="ตัวเลือกที่ {{ $i + 1 }} เป็นคำตอบที่ถูก">
                            <input class="w-[18px] h-[18px]" type="checkbox" name="correct_indexes[]" value="{{ $i }}" @checked(in_array((string) $i, $correctMany, true) && $currentType === 'multiple')
                                   x-show="type === 'multiple'" @if($currentType !== 'multiple') x-cloak @endif x-bind:disabled="type !== 'multiple'" @disabled($currentType !== 'multiple')
                                   style="accent-color:#042C53"
                                   aria-label="ตัวเลือกที่ {{ $i + 1 }} เป็นคำตอบที่ถูก">
                        </span>
                        <input name="choices[{{ $i }}]" class="tr-input" maxlength="300" value="{{ $value }}" x-bind:disabled="type === 'true_false'" @disabled($currentType === 'true_false')
                               placeholder="ตัวเลือกที่ {{ $i + 1 }}{{ $i >= 2 ? ' (ไม่บังคับ)' : '' }}">
                    </label>
                @endforeach
            </div>
            @error('choices') <div class="tr-error">{{ $message }}</div> @enderror
            @error('choices.*') <div class="tr-error">{{ $message }}</div> @enderror
            @error('correct_indexes') <div class="tr-error">{{ $message }}</div> @enderror
        </div>

        {{-- ถูก / ผิด (ตัวเลือกคงที่) --}}
        <div x-show="type === 'true_false'" @if($currentType !== 'true_false') x-cloak @endif>
            <span class="tr-label">ข้อความในคำถามนี้ ถูก หรือ ผิด?</span>
            <div class="flex flex-col gap-2">
                @foreach(\App\Models\ClassroomQuestion::TRUE_FALSE_CHOICES as $ti => $tfLabel)
                    <label class="grid grid-cols-[auto_1fr] gap-2.5 items-center cursor-pointer">
                        <input type="radio" name="correct_index" value="{{ $ti }}" {{ $currentType === 'true_false' && $correct === (string) $ti ? 'checked' : '' }}
                               x-bind:disabled="type !== 'true_false'" @disabled($currentType !== 'true_false')>
                        <span class="block">{{ $tfLabel }}</span>
                    </label>
                @endforeach
            </div>
        </div>
        @error('correct_index') <div class="tr-error">{{ $message }}</div> @enderror

        @unless($lesson)
        <div>
            <label class="tr-label" for="topic">บทเรียนที่มีคำตอบข้อนี้</label>
            <select id="topic" name="topic" class="tr-select">
                @php
                    $topicNow = (string) old('topic', $question->topic);
                    $topics = $course->lessons()->pluck('title')->push($topicNow)->filter()->unique();
                @endphp
                <option value="">ไม่ระบุ</option>
                @foreach($topics as $topicTitle)
                    <option value="{{ $topicTitle }}" @selected($topicNow === $topicTitle)>{{ $topicTitle }}</option>
                @endforeach
            </select>
            <div class="tr-help">ระบบสุ่มข้อสอบให้ครบทุกบท และบอกคนที่ตอบผิดว่าต้องกลับไปอ่านบทไหน</div>
            @error('topic') <div class="tr-error">{{ $message }}</div> @enderror
        </div>
        @endunless

        <div>
            <label class="tr-label" for="explanation">{{ $lesson ? 'คำอธิบายเฉลย (แสดงหลังส่งคำตอบ)' : 'คำอธิบายเฉลย (เห็นเฉพาะแอดมิน ผู้สอบไม่เห็น เพื่อกันลอก)' }}</label>
            <textarea id="explanation" name="explanation" class="tr-textarea" rows="2" maxlength="1000">{{ old('explanation', $question->explanation) }}</textarea>
            @error('explanation') <div class="tr-error">{{ $message }}</div> @enderror
        </div>

        <label class="flex flex-wrap items-center gap-2 cursor-pointer">
            <input type="hidden" name="is_active" value="0">
            <input class="w-[18px] h-[18px]" type="checkbox" name="is_active" value="1" @checked($questionActive)>
            <span class="text-tr-ink font-semibold">{{ $lesson ? 'เปิดใช้ (แสดงในแบบฝึกหัด)' : 'เปิดใช้ (ถูกสุ่มออกสอบได้)' }}</span>
        </label>
        </div>
        </x-royal.section>
        </section>
        <div class="tr-savebar">
            <span class="flex-1"></span>
            @unless($question->exists)
                <button type="submit" name="after" value="new" class="tr-btn"><i class="fas fa-plus"></i> บันทึกแล้วเพิ่มข้อต่อไป</button>
            @endunless
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk"></i> บันทึก{{ $noun }}</button>
        </div>
    </form>
</div>
@endsection
