{{--
    แถวบทเรียน 1 บท + ฟอร์มแก้ไขแบบพับได้ (หน้าแก้ไขคอร์ส)
    ต้องส่ง: $lesson (ClassroomLesson + exercise_questions_count), $number (ลำดับที่แสดง), $isFirst / $isLast (ในกลุ่มโมดูลเดียวกัน),
            $course, $modules, $completedByLesson
    error bag: lesson_{id}
--}}
@php
    $bag = $errors->getBag('lesson_'.$lesson->id);
    $editing = $bag->any();
    $deleteConfirm = 'ลบบทเรียน "'.$lesson->title.'" ? ความคืบหน้าของผู้เรียนในบทนี้'.($lesson->isExercise() ? ' และข้อแบบฝึกหัดทั้งหมด' : '').'จะหายด้วย ย้อนกลับไม่ได้';
    $typeIcons = ['video' => 'fa-circle-play', 'article' => 'fa-file-lines', 'exercise' => 'fa-pen-to-square'];
    $lessonValues = [
        'title' => $editing ? old('title') : $lesson->title,
        'type' => (string) ($editing ? old('type', $lesson->lessonType()) : $lesson->lessonType()),
        'module_id' => $editing ? old('module_id') : $lesson->module_id,
        'summary' => $editing ? old('summary') : $lesson->summary,
        'xp_reward' => $editing ? old('xp_reward') : $lesson->xp_reward,
        'youtube_url' => $editing ? old('youtube_url') : ($lesson->isVideo() && $lesson->youtube_id !== '' ? \App\Services\Classroom\YouTubeId::watchUrl($lesson->youtube_id) : ''),
        'duration' => $editing ? old('duration') : ($lesson->isVideo() ? $lesson->durationLabel() : ''),
        'content' => $editing ? old('content') : $lesson->content,
        'min_read_seconds' => $editing ? old('min_read_seconds') : (int) $lesson->min_read_seconds,
        'pass_percent' => $editing ? old('pass_percent') : (int) ($lesson->pass_percent ?: 60),
    ];
@endphp
<div x-data="{ edit: {{ $editing ? 'true' : 'false' }} }" style="display:flex; flex-direction:column; gap:10px;">
    <div class="ac-lesson" @if(! $lesson->is_active) style="opacity:.6;" @endif>
        <div class="ac-order">
            <form method="POST" action="{{ route('admin.classroom.lessons.move', $lesson) }}">
                @csrf
                <input type="hidden" name="direction" value="up">
                <button type="submit" class="tp-icon-btn" style="width:32px; height:28px;" aria-label="เลื่อนขึ้น" @disabled($isFirst)><i class="fas fa-chevron-up"></i></button>
            </form>
            <form method="POST" action="{{ route('admin.classroom.lessons.move', $lesson) }}">
                @csrf
                <input type="hidden" name="direction" value="down">
                <button type="submit" class="tp-icon-btn" style="width:32px; height:28px;" aria-label="เลื่อนลง" @disabled($isLast)><i class="fas fa-chevron-down"></i></button>
            </form>
        </div>
        @if($lesson->isVideo() && $lesson->youtube_id !== '')
            <a href="{{ \App\Services\Classroom\YouTubeId::watchUrl($lesson->youtube_id) }}" target="_blank" rel="noopener">
                <img class="ac-thumb" src="{{ $lesson->thumbnailUrl() }}" alt="" loading="lazy">
            </a>
        @else
            <span class="ac-thumb tp-tile" style="display:flex; align-items:center; justify-content:center; background:#042C53; color:#FAC775; font-size:1.4rem;">
                <i class="fas {{ $typeIcons[$lesson->lessonType()] }}"></i>
            </span>
        @endif
        <div style="min-width:0;">
            <div class="tp-muted" style="font-size:.75rem;">
                บทที่ {{ $number }} · {{ $lesson->typeLabel() }}
                @if($lesson->isVideo())
                    · {{ $lesson->durationLabel() }} · YouTube <code>{{ $lesson->youtube_id }}</code>
                @elseif($lesson->isArticle())
                    · อ่านขั้นต่ำ {{ number_format((int) $lesson->min_read_seconds) }} วินาที
                @else
                    · ผ่าน {{ (int) $lesson->pass_percent }}% · {{ number_format((int) $lesson->exercise_questions_count) }} ข้อ
                @endif
                · {{ number_format((int) $lesson->xp_reward) }} XP
            </div>
            <div style="font-weight:700; color:var(--ink); line-height:1.4;">{{ $lesson->title }}</div>
            @if($lesson->summary)
                <div class="tp-muted" style="font-size:.78rem; line-height:1.45;">{{ $lesson->summary }}</div>
            @endif
            <div class="ac-row" style="gap:6px; margin-top:4px;">
                <span class="tp-pill {{ $lesson->is_active ? 'ac-pill-ok' : 'ac-pill-off' }}">{{ $lesson->is_active ? 'เปิด' : 'ปิด' }}</span>
                @if($lesson->isExercise() && (int) $lesson->exercise_questions_count === 0)
                    <span class="tp-pill ac-pill-warn">ยังไม่มีข้อ</span>
                @endif
                <span class="tp-muted" style="font-size:.75rem;">เรียนจบแล้ว {{ number_format((int) ($completedByLesson[$lesson->id] ?? 0)) }} คน</span>
            </div>
        </div>
        <div class="ac-row ac-actions" style="gap:6px;">
            @if($lesson->isExercise())
                <a href="{{ route('admin.classroom.questions.index', [$course, 'lesson' => $lesson->id]) }}" class="tp-btn tp-btn-sm"><i class="fas fa-list-check"></i> จัดการข้อแบบฝึกหัด</a>
            @endif
            <button type="button" class="tp-btn tp-btn-sm" x-on:click="edit = !edit"><i class="fas fa-pen"></i> แก้ไข</button>
            <form method="POST" action="{{ route('admin.classroom.lessons.toggle', $lesson) }}">
                @csrf
                <button type="submit" class="tp-btn tp-btn-sm">{{ $lesson->is_active ? 'ปิด' : 'เปิด' }}</button>
            </form>
            <form method="POST" action="{{ route('admin.classroom.lessons.destroy', $lesson) }}"
                  x-on:submit="if (!confirm({{ \Illuminate\Support\Js::from($deleteConfirm) }})) $event.preventDefault()">
                @csrf
                @method('DELETE')
                <button type="submit" class="tp-btn tp-btn-sm ac-danger"><i class="fas fa-trash"></i> ลบ</button>
            </form>
        </div>
    </div>

    <form x-show="edit" x-cloak method="POST" action="{{ route('admin.classroom.lessons.update', $lesson) }}" class="tp-inset-sm"
          style="padding:14px; border-radius:16px; display:flex; flex-direction:column; gap:10px;"
          x-data="{ type: {{ \Illuminate\Support\Js::from($lessonValues['type']) }} }">
        @csrf
        @method('PUT')
        @include('admin.classroom.partials.lesson-fields', ['prefix' => 'lesson_'.$lesson->id, 'v' => $lessonValues, 'bag' => $bag, 'modules' => $modules])
        <input type="hidden" name="is_active" value="{{ $lesson->is_active ? 1 : 0 }}">
        <div class="ac-row" style="justify-content:flex-end;">
            <button type="button" class="tp-btn tp-btn-sm" x-on:click="edit = false">ยกเลิก</button>
            <button type="submit" class="tp-btn tp-btn-primary tp-btn-sm"><i class="fas fa-floppy-disk"></i> บันทึกบทเรียน</button>
        </div>
    </form>
</div>
