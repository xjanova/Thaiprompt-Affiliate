{{--
    บทเรียน 1 แถวในหน้าคอร์ส (ทุกชนิด: วิดีโอ / บทความ / แบบฝึกหัด)
    ตัวแปร: lesson (ClassroomPresenter::lessonPayload), number (ลำดับบท เริ่ม 1), isNext (บทที่ควรเรียนต่อ)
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
    $lrArt = ['video' => 'phone', 'article' => 'book', 'exercise' => 'idea'][$lrType] ?? 'phone';
    $lrMeta = match ($lrType) {
        'article' => ($lesson['min_read_seconds'] > 0 ? \App\Models\ClassroomLesson::minutesText((int) $lesson['min_read_seconds']) : 'อ่านจบแล้วกดยืนยัน'),
        'exercise' => 'ผ่านที่ '.$lesson['pass_percent'].'%',
        default => $lrDuration,
    };
@endphp
<a href="{{ route('user.classroom.lesson', $lesson['id']) }}" data-tour="learn.course.lesson-row" class="nvm-cv-lesson {{ ! empty($isNext) ? 'is-next' : '' }}">
    @if($lrType === 'video' && $lesson['thumbnail_url'] !== '')
        <img class="nvm-cv-lesson__thumb" src="{{ $lesson['thumbnail_url'] }}" alt="" width="104" height="59" loading="lazy">
    @else
        <span class="nvm-cv-ltype is-{{ $lrType }}"><img src="{{ asset('images/classroom/icons/'.$lrArt.'.webp') }}" alt="" width="42" height="42" loading="lazy"></span>
    @endif
    <div class="nvm-cv-lesson__t">
        <small>บทที่ {{ $number }} · {{ $lesson['type_label'] ?? 'วิดีโอ' }} · {{ $lrMeta }}@if(($lesson['xp_reward'] ?? 0) > 0) · +{{ $lesson['xp_reward'] }} XP @endif</small>
        <b>{{ $lesson['title'] }}</b>
        @if($lrType === 'video')
            <div class="nvm-cv-bar nvm-cv-bar--thin {{ $lesson['completed'] ? 'is-ok' : '' }}">
                <div class="nvm-meter__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $lrBar }}" aria-label="ความคืบหน้าบทที่ {{ $number }}"><i style="--w: {{ $lrBar }}%"></i></div>
            </div>
        @endif
    </div>
    @if($lesson['completed'])
        <span class="nvm-cv-check is-ok" aria-label="เรียนจบบทนี้แล้ว"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg></span>
    @else
        <span class="nvm-cv-check" aria-label="ยังเรียนไม่จบ"><svg class="nvm-ico"><use href="#nvm-i-chev"/></svg></span>
    @endif
</a>
