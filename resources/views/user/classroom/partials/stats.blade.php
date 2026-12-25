{{--
    แถบสรุปผู้เรียน: XP · เลเวล · ตรา · ใบประกาศ · เรียนต่อเนื่อง
    ตัวแปร: summary (ClassroomRewardService::summary) · XP ใช้จัดอันดับ/เลเวลเท่านั้น ไม่ใช่เงิน
    ต้องโหลด theme-nova/member/classroom-home.css ในหน้าแม่
--}}
@php
    $stLevel = $summary['level'] ?? ['level' => 1, 'progress_pct' => 0, 'next_level_xp' => 100];
    $stArt = fn (string $name) => asset('images/classroom/icons/'.$name.'.webp');
@endphp
<section class="nvm-card nvm-cr-stats" data-tour="learn.classroom.stats" aria-label="สรุปการเรียนของฉัน">
    <a href="{{ route('user.classroom.achievements') }}" class="nvm-cr-stat nvm-cr-stat--level">
        <img src="{{ $stArt('medal') }}" alt="" width="56" height="56">
        <span>
            <small>เลเวล {{ (int) $stLevel['level'] }}</small>
            <b class="nvm-num">{{ number_format((int) $summary['xp']) }} <em>XP</em></b>
            <span class="nvm-cv-bar nvm-cv-bar--thin"><span class="nvm-meter__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ (int) $stLevel['progress_pct'] }}" aria-label="ความคืบหน้าสู่เลเวลถัดไป (ต้องมี {{ number_format((int) $stLevel['next_level_xp']) }} XP)"><i style="--w: {{ (int) $stLevel['progress_pct'] }}%"></i></span></span>
        </span>
    </a>
    <a href="{{ route('user.classroom.my') }}" class="nvm-cr-stat">
        <img src="{{ $stArt('book') }}" alt="" width="56" height="56">
        <span><small>เรียนจบแล้ว</small><b class="nvm-num">{{ (int) ($summary['courses_completed'] ?? 0) }} <em>คอร์ส</em></b></span>
    </a>
    <a href="{{ route('user.classroom.certificates') }}" class="nvm-cr-stat">
        <img src="{{ $stArt('scroll') }}" alt="" width="56" height="56">
        <span><small>ใบประกาศ</small><b class="nvm-num">{{ (int) $summary['certificates'] }} <em>ใบ</em></b></span>
    </a>
    <a href="{{ route('user.classroom.achievements') }}" class="nvm-cr-stat">
        <img src="{{ $stArt('cap') }}" alt="" width="56" height="56">
        <span><small>ตราสัญลักษณ์</small><b class="nvm-num">{{ (int) $summary['badges_earned'] }}<em>/{{ (int) $summary['badges_total'] }}</em></b></span>
    </a>
    <div class="nvm-cr-stat">
        <img src="{{ $stArt('idea') }}" alt="" width="56" height="56">
        <span><small>เรียนต่อเนื่อง</small><b class="nvm-num">{{ (int) $summary['current_streak'] }} <em>วัน</em></b></span>
    </div>
</section>
