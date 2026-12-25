{{--
    แถบสรุปผู้เรียน: XP · เลเวล · ตรา · ใบประกาศ · เรียนต่อเนื่อง
    ตัวแปร: summary (ClassroomRewardService::summary) · XP ใช้จัดอันดับ/เลเวลเท่านั้น ไม่ใช่เงิน
--}}
@php
    $stLevel = $summary['level'] ?? ['level' => 1, 'progress_pct' => 0, 'next_level_xp' => 100];
@endphp
<section class="nvm-cv-stats" data-tour="learn.classroom.stats" aria-label="สรุปการเรียนของฉัน">
    <a href="{{ route('user.classroom.achievements') }}" class="nvm-cv-stat">
        <small>แต้มประสบการณ์</small>
        <b class="nvm-num">{{ number_format((int) $summary['xp']) }} <em>XP</em></b>
    </a>
    <a href="{{ route('user.classroom.achievements') }}" class="nvm-cv-stat">
        <small>เลเวล</small>
        <b class="nvm-num">{{ (int) $stLevel['level'] }}</b>
        <div class="nvm-cv-bar nvm-cv-bar--thin">
            <div class="nvm-meter__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ (int) $stLevel['progress_pct'] }}" aria-label="ความคืบหน้าสู่เลเวลถัดไป (ต้องมี {{ number_format((int) $stLevel['next_level_xp']) }} XP)"><i style="--w: {{ (int) $stLevel['progress_pct'] }}%"></i></div>
        </div>
    </a>
    <a href="{{ route('user.classroom.achievements') }}" class="nvm-cv-stat">
        <small>ตราสัญลักษณ์</small>
        <b class="nvm-num">{{ (int) $summary['badges_earned'] }}<em>/{{ (int) $summary['badges_total'] }}</em></b>
    </a>
    <a href="{{ route('user.classroom.certificates') }}" class="nvm-cv-stat">
        <small>ใบประกาศ</small>
        <b class="nvm-num">{{ (int) $summary['certificates'] }} <em>ใบ</em></b>
    </a>
    <div class="nvm-cv-stat">
        <small>เรียนต่อเนื่อง</small>
        <b class="nvm-num">🔥 {{ (int) $summary['current_streak'] }} <em>วัน</em></b>
    </div>
</section>
