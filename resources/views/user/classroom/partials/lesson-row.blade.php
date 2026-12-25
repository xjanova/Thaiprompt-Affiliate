{{--
    บทเรียน 1 แถวในหน้าคอร์ส (ทุกชนิด: วิดีโอ / บทความ / แบบฝึกหัด)
    ตัวแปร: lesson (ClassroomPresenter::lessonPayload), number (ลำดับบท เริ่ม 1)
--}}
@php
    $lrType = $lesson['type'] ?? 'video';
    $lrDuration = \App\Models\ClassroomLesson::formatDuration((int) ($lesson['estimated_seconds'] ?? $lesson['duration_seconds']));
    if ($lrType === 'video') {
        $lrPct = $lesson['required_seconds'] > 0 ? min(100, (int) floor($lesson['watched_seconds'] * 100 / $lesson['required_seconds'])) : 0;
    } else {
        $lrPct = 0;
    }
    $lrBar = $lesson['completed'] ? 100 : $lrPct;
    $lrEmoji = ['video' => '🎬', 'article' => '📖', 'exercise' => '✍️'][$lrType] ?? '🎬';
    $lrMeta = match ($lrType) {
        'article' => ($lesson['min_read_seconds'] > 0 ? 'อ่านอย่างน้อย '.$lrDuration : 'อ่านจบแล้วกดยืนยัน'),
        'exercise' => 'ผ่านเมื่อตอบถูก '.$lesson['pass_percent'].'%',
        default => $lrDuration,
    };
@endphp
<a href="{{ route('user.classroom.lesson', $lesson['id']) }}" class="nvm-cv-lesson" data-tour="learn.course.lesson-row">
    @if($lrType === 'video' && $lesson['thumbnail_url'] !== '')
        <img class="nvm-cv-lesson__thumb" src="{{ $lesson['thumbnail_url'] }}" alt="" width="104" height="59" loading="lazy">
    @else
        <span class="nvm-cv-ltype is-{{ $lrType }}" aria-hidden="true">{{ $lrEmoji }}</span>
    @endif
    <div class="nvm-cv-lesson__t">
        <small>บทที่ {{ $number }} · {{ $lesson['type_label'] ?? 'วิดีโอ' }} · {{ $lrMeta }}@if(($lesson['xp_reward'] ?? 0) > 0) · +{{ $lesson['xp_reward'] }} XP @endif</small>
        <b>{{ $lesson['title'] }}</b>
        <div class="nvm-cv-bar nvm-cv-bar--thin {{ $lesson['completed'] ? 'is-ok' : '' }}">
            <div class="nvm-meter__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $lrBar }}" aria-label="ความคืบหน้าบทที่ {{ $number }}"><i style="--w: {{ $lrBar }}%"></i></div>
        </div>
    </div>
    @if($lesson['completed'])
        <span class="nvm-cv-check is-ok" aria-label="เรียนจบบทนี้แล้ว"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg></span>
    @else
        <span class="nvm-cv-check" aria-label="ยังเรียนไม่จบ"><svg class="nvm-ico"><use href="#nvm-i-chev"/></svg></span>
    @endif
</a>
