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
<div class="flex flex-col gap-2.5" x-data="{ edit: {{ $editing ? 'true' : 'false' }} }">
    <div class="grid grid-cols-[auto_1fr] md:grid-cols-[auto_112px_1fr_auto] gap-3 items-center p-3 rounded-lg border border-tr-border {{ $lesson->is_active ? '' : 'opacity-60' }}">
        <div class="flex flex-col gap-1">
            <form method="POST" action="{{ route('admin.classroom.lessons.move', $lesson) }}">
                @csrf
                <input type="hidden" name="direction" value="up">
                <button type="submit" class="tr-btn tr-btn-sm w-8 h-7" aria-label="เลื่อนขึ้น" @disabled($isFirst)><i class="fas fa-chevron-up"></i></button>
            </form>
            <form method="POST" action="{{ route('admin.classroom.lessons.move', $lesson) }}">
                @csrf
                <input type="hidden" name="direction" value="down">
                <button type="submit" class="tr-btn tr-btn-sm w-8 h-7" aria-label="เลื่อนลง" @disabled($isLast)><i class="fas fa-chevron-down"></i></button>
            </form>
        </div>
        @if($lesson->isVideo() && $lesson->youtube_id !== '')
            <a href="{{ \App\Services\Classroom\YouTubeId::watchUrl($lesson->youtube_id) }}" target="_blank" rel="noopener">
                <img class="hidden md:block w-28 aspect-video rounded-lg object-cover bg-tr-sunken" src="{{ $lesson->thumbnailUrl() }}" alt="" loading="lazy">
            </a>
        @else
            <span class="hidden md:grid w-28 aspect-video place-items-center rounded-lg border border-tr-border bg-tr-sunken text-xl text-tr-gold-ink">
                <i class="fas {{ $typeIcons[$lesson->lessonType()] }}"></i>
            </span>
        @endif
        <div class="min-w-0">
            <div class="text-tr-muted text-xs">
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
            <div class="font-bold text-tr-ink leading-snug">{{ $lesson->title }}</div>
            @if($lesson->summary)
                <div class="text-tr-muted text-xs leading-normal">{{ $lesson->summary }}</div>
            @endif
            <div class="flex flex-wrap items-center gap-1.5 mt-1">
                <span class="tr-pill {{ $lesson->is_active ? 'is-success' : '' }}">{{ $lesson->is_active ? 'เปิด' : 'ปิด' }}</span>
                @if($lesson->isExercise() && (int) $lesson->exercise_questions_count === 0)
                    <span class="tr-pill is-warning">ยังไม่มีข้อ</span>
                @endif
                <span class="text-tr-muted text-xs">เรียนจบแล้ว {{ number_format((int) ($completedByLesson[$lesson->id] ?? 0)) }} คน</span>
            </div>
        </div>
        <div class="flex flex-wrap items-center col-span-full md:col-span-1 gap-1.5">
            @if($lesson->isExercise())
                <a href="{{ route('admin.classroom.questions.index', [$course, 'lesson' => $lesson->id]) }}" class="tr-btn tr-btn-sm"><i class="fas fa-list-check"></i> จัดการข้อแบบฝึกหัด</a>
            @endif
            @unless($lesson->isExercise())
                <button type="button" class="tr-btn tr-btn-sm" x-on:click="edit = !edit"><i class="fas fa-pen"></i> แก้ไข</button>
            @endunless
            @component('admin.users._row-menu')
                @if($lesson->isExercise())
                    <button type="button" class="tr-btn tr-btn-sm tr-btn-ghost" x-on:click="edit = !edit"><i class="fas fa-pen"></i> แก้ไข</button>
                @endif
                <form method="POST" action="{{ route('admin.classroom.lessons.toggle', $lesson) }}">
                @csrf
                <button type="submit" class="tr-btn tr-btn-sm tr-btn-ghost">{{ $lesson->is_active ? 'ปิด' : 'เปิด' }}</button>
            </form>
            <form method="POST" action="{{ route('admin.classroom.lessons.destroy', $lesson) }}"
                  data-confirm="{{ $deleteConfirm }}" data-confirm-ok="ลบ" data-confirm-tone="danger" data-once>
                @csrf
                @method('DELETE')
                <button type="submit" class="tr-btn tr-btn-sm tr-btn-ghost text-tr-danger"><i class="fas fa-trash"></i> ลบ</button>
            </form>
            @endcomponent
        </div>
    </div>

    <form x-show="edit" x-cloak method="POST" action="{{ route('admin.classroom.lessons.update', $lesson) }}" class="border border-tr-border bg-tr-sunken p-3.5 rounded-xl flex flex-col gap-2.5"
         
          x-data="{ type: {{ \Illuminate\Support\Js::from($lessonValues['type']) }} }">
        @csrf
        @method('PUT')
        @include('admin.classroom.partials.lesson-fields', ['prefix' => 'lesson_'.$lesson->id, 'v' => $lessonValues, 'bag' => $bag, 'modules' => $modules])
        <input type="hidden" name="is_active" value="{{ $lesson->is_active ? 1 : 0 }}">
        <div class="flex flex-wrap items-center gap-2.5 justify-end">
            <button type="button" class="tr-btn tr-btn-sm" x-on:click="edit = false">ยกเลิก</button>
            <button type="submit" class="tr-btn tr-btn-primary tr-btn-sm"><i class="fas fa-floppy-disk"></i> บันทึกบทเรียน</button>
        </div>
    </form>
</div>
