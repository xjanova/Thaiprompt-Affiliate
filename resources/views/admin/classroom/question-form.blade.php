@extends('layouts.admin-v4')

@section('title', ($lesson ? ($question->exists ? 'แก้ไขข้อแบบฝึกหัด' : 'เพิ่มข้อแบบฝึกหัด') : ($question->exists ? 'แก้ไขข้อสอบ' : 'เพิ่มข้อสอบ')))

@push('styles')
    @include('admin.classroom.partials.styles')
@endpush

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: เพิ่ม/แก้ไขข้อสอบ หรือข้อแบบฝึกหัด (หลังบ้านห้องเรียน)
     ข้อมูลจาก Admin\ClassroomAdminController@createQuestion / editQuestion: $course, $question,
       $lesson (บทแบบฝึกหัด · null = ข้อสอบท้ายคอร์ส)
     ฟิลด์: question · type (single|multiple|true_false) · choices[0..5] (ช่องว่างถูกตัดทิ้ง)
            single/true_false → correct_index (วงกลม) · multiple → correct_indexes[] (ช่องติ๊ก ≥ 1)
            explanation · is_active · lesson_id (ซ่อน — เฉพาะเพิ่มข้อแบบฝึกหัด)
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
<div class="ac-scope" style="max-width:860px;">
    <div class="ac-row ac-between">
        <div style="flex:1; min-width:240px;">
            <div class="ac-eyebrow">หลังบ้าน · ห้องเรียน · {{ $courseKind }} · {{ $lesson ? 'แบบฝึกหัด "'.$lesson->title.'"' : 'คลังข้อสอบท้ายคอร์ส' }}</div>
            <h1 class="ac-h1">{{ $question->exists ? 'แก้ไข'.$noun.' #'.$question->id : 'เพิ่ม'.$noun }}</h1>
        </div>
        <a href="{{ route('admin.classroom.questions.index', $listParams) }}" class="tp-btn tp-btn-sm"><i class="fas fa-arrow-left"></i> {{ $lesson ? 'ข้อแบบฝึกหัด' : 'คลังข้อสอบ' }}</a>
    </div>

    @if(session('success'))
        <div class="tp-card ac-flash">{{ session('success') }}</div>
    @endif

    <form method="POST" action="{{ $action }}" class="tp-card" style="display:flex; flex-direction:column; gap:14px;"
          x-data="{ type: {{ \Illuminate\Support\Js::from($currentType) }} }">
        @csrf
        @if($question->exists)
            @method('PUT')
        @elseif($lesson)
            <input type="hidden" name="lesson_id" value="{{ $lesson->id }}">
        @endif

        <div>
            <label class="ac-label" for="question">คำถาม</label>
            <textarea id="question" name="question" class="tp-input" rows="3" maxlength="1000" required>{{ old('question', $question->question) }}</textarea>
            @error('question') <div class="ac-error">{{ $message }}</div> @enderror
        </div>

        <div style="max-width:320px;">
            <label class="ac-label" for="type">ชนิดข้อ</label>
            <select id="type" name="type" class="tp-input" x-model="type">
                @foreach(\App\Models\ClassroomQuestion::TYPES as $typeKey => $typeLabel)
                    <option value="{{ $typeKey }}" @selected($currentType === $typeKey)>{{ $typeLabel }}</option>
                @endforeach
            </select>
            @error('type') <div class="ac-error">{{ $message }}</div> @enderror
        </div>

        {{-- ตัวเลือกพิมพ์เอง (เลือก 1 ข้อ / หลายข้อ) --}}
        <div x-show="type !== 'true_false'" @if($currentType === 'true_false') x-cloak @endif>
            <span class="ac-label" x-show="type === 'single'">ตัวเลือก (กรอก 2–{{ \App\Models\ClassroomQuestion::MAX_CHOICES }} ข้อ แล้วเลือกวงกลมหน้าคำตอบที่ถูก)</span>
            <span class="ac-label" x-show="type === 'multiple'" x-cloak>ตัวเลือก (กรอก 2–{{ \App\Models\ClassroomQuestion::MAX_CHOICES }} ข้อ แล้วติ๊กทุกข้อที่ถูก — ผู้เรียนต้องเลือกครบพอดีจึงได้คะแนน)</span>
            <div style="display:flex; flex-direction:column; gap:8px;">
                @foreach($choiceValues as $i => $value)
                    <label class="ac-choice-row">
                        <span>
                            <input type="radio" name="correct_index" value="{{ $i }}" {{ $currentType === 'single' && $correct === (string) $i ? 'checked' : '' }}
                                   x-show="type === 'single'" x-bind:disabled="type !== 'single'" @disabled($currentType !== 'single')
                                   aria-label="ตัวเลือกที่ {{ $i + 1 }} เป็นคำตอบที่ถูก">
                            <input type="checkbox" name="correct_indexes[]" value="{{ $i }}" @checked(in_array((string) $i, $correctMany, true) && $currentType === 'multiple')
                                   x-show="type === 'multiple'" @if($currentType !== 'multiple') x-cloak @endif x-bind:disabled="type !== 'multiple'" @disabled($currentType !== 'multiple')
                                   style="width:18px; height:18px; accent-color:#042C53;"
                                   aria-label="ตัวเลือกที่ {{ $i + 1 }} เป็นคำตอบที่ถูก">
                        </span>
                        <input name="choices[{{ $i }}]" class="tp-input" maxlength="300" value="{{ $value }}" x-bind:disabled="type === 'true_false'" @disabled($currentType === 'true_false')
                               placeholder="ตัวเลือกที่ {{ $i + 1 }}{{ $i >= 2 ? ' (ไม่บังคับ)' : '' }}">
                    </label>
                @endforeach
            </div>
            @error('choices') <div class="ac-error">{{ $message }}</div> @enderror
            @error('choices.*') <div class="ac-error">{{ $message }}</div> @enderror
            @error('correct_indexes') <div class="ac-error">{{ $message }}</div> @enderror
        </div>

        {{-- ถูก / ผิด (ตัวเลือกคงที่) --}}
        <div x-show="type === 'true_false'" @if($currentType !== 'true_false') x-cloak @endif>
            <span class="ac-label">ข้อความในคำถามนี้ ถูก หรือ ผิด?</span>
            <div style="display:flex; flex-direction:column; gap:8px;">
                @foreach(\App\Models\ClassroomQuestion::TRUE_FALSE_CHOICES as $ti => $tfLabel)
                    <label class="ac-choice-row" style="cursor:pointer;">
                        <input type="radio" name="correct_index" value="{{ $ti }}" {{ $currentType === 'true_false' && $correct === (string) $ti ? 'checked' : '' }}
                               x-bind:disabled="type !== 'true_false'" @disabled($currentType !== 'true_false')>
                        <span class="tp-input" style="display:block;">{{ $tfLabel }}</span>
                    </label>
                @endforeach
            </div>
        </div>
        @error('correct_index') <div class="ac-error">{{ $message }}</div> @enderror

        <div>
            <label class="ac-label" for="explanation">คำอธิบายเฉลย (แสดงหลังส่งคำตอบ)</label>
            <textarea id="explanation" name="explanation" class="tp-input" rows="2" maxlength="1000">{{ old('explanation', $question->explanation) }}</textarea>
            @error('explanation') <div class="ac-error">{{ $message }}</div> @enderror
        </div>

        <label class="ac-row" style="gap:8px; cursor:pointer;">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" @checked($questionActive) style="width:18px; height:18px;">
            <span style="color:var(--ink); font-weight:600;">{{ $lesson ? 'เปิดใช้ (แสดงในแบบฝึกหัด)' : 'เปิดใช้ (ถูกสุ่มออกสอบได้)' }}</span>
        </label>

        <div class="ac-row" style="justify-content:flex-end;">
            @unless($question->exists)
                <button type="submit" name="after" value="new" class="tp-btn"><i class="fas fa-plus"></i> บันทึกแล้วเพิ่มข้อต่อไป</button>
            @endunless
            <button type="submit" class="tp-btn tp-btn-primary"><i class="fas fa-floppy-disk"></i> บันทึก{{ $noun }}</button>
        </div>
    </form>
</div>
@endsection
