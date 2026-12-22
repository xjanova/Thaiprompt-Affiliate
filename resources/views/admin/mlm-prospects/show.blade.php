{{--
    รายละเอียดผู้มุ่งหวัง — ธีม V4 (2026-12-18 ยกจาก v3)
    ข้อมูล: MlmProspectController::show ส่ง $prospect (โหลด sponsorUser, sponsorMember.user, registeredUser)
    🐛 แก้ (2026-12-18): หน้าเดิมอ่านคอลัมน์ที่ไม่มีจริง → รูป ข้อมูลการสมัคร ขั้นตอน และวันหมดอายุไม่เคยขึ้น
       line_profile_picture → line_picture_url · signup_data → conversation_data · current_step → conversation_step
       expires_at → locked_until (ล็อกผู้แนะนำถึง) · ชื่อผู้แนะนำที่เป็นสมาชิก MLM อ่านจากบัญชีผู้ใช้ (สมาชิกไม่มีคอลัมน์ชื่อ)
       เอา <style> ที่ทับคลาส Tailwind ทั้งหน้าออก · อักษรย่อชื่อใช้ mb_substr (substr ตัดภาษาไทยเพี้ยน)
--}}
@extends('layouts.admin-v4')

@section('title', 'ผู้มุ่งหวัง · '.($prospect->line_display_name ?: '#'.$prospect->id))

@php
    $thDate = fn ($d, string $fmt = 'j M Y H:i') => $d ? \Illuminate\Support\Carbon::parse($d)->locale('th')->translatedFormat($fmt) : '-';
    $initial = fn (?string $name) => mb_strtoupper(mb_substr(trim((string) $name) ?: '?', 0, 1));

    [$stTh, $stTone, $stIcon, $stDesc] = match ($prospect->status) {
        'pending' => ['รอดำเนินการ', 'warn', 'fa-hourglass-half', $prospect->clicked_at ? 'กดลิงก์แล้ว ยังไม่เริ่มกรอกข้อมูล' : 'สร้างลิงก์เชิญแล้ว รอคนกดลิงก์'],
        'in_progress' => ['กำลังสมัคร', 'pv', 'fa-person-walking-arrow-right', 'อยู่ระหว่างกรอกข้อมูลสมัครผ่าน LINE'],
        'completed' => ['สมัครสำเร็จ', 'ok', 'fa-circle-check', 'สมัครสมาชิกเรียบร้อยแล้ว'],
        'expired' => ['หมดอายุ', 'bad', 'fa-clock', 'เลยเวลาล็อกผู้แนะนำแล้ว'],
        'cancelled' => ['ยกเลิก', 'off', 'fa-ban', 'รายการนี้ถูกยกเลิก'],
        default => [(string) $prospect->status, 'off', 'fa-circle', ''],
    };

    $lockActive = $prospect->is_locked && $prospect->locked_until && $prospect->locked_until->isFuture();
    $progress = max(0, min(100, (int) $prospect->conversation_progress_percent));
    $data = is_array($prospect->conversation_data) ? $prospect->conversation_data : [];
    $sponsorMemberUser = $prospect->sponsorMember?->user;

    // ค่าที่เก็บระหว่างสมัคร → ข้อความอ่านง่าย (array แสดงเป็น JSON แยกบล็อก)
    $plain = fn ($v) => match (true) {
        is_bool($v) => $v ? 'ใช่' : 'ไม่ใช่',
        $v === null || $v === '' => '-',
        default => (string) $v,
    };
@endphp

@section('content')
<div class="min-w-0 space-y-4 md:space-y-5">
    <x-royal.page-header title="รายละเอียดผู้มุ่งหวัง" icon="fa-user-clock" class="!mb-0" :back="route('admin.mlm-prospects.index')" />


    {{-- ===== โปรไฟล์ ===== --}}
    <section class="tr-card tr-card-body flex flex-wrap items-center gap-4" aria-label="ข้อมูลผู้มุ่งหวัง">
        @if($prospect->line_picture_url)
            <img src="{{ $prospect->line_picture_url }}" alt="" class="flex-none w-[38px] h-[38px] rounded-lg grid place-items-center font-bold text-white bg-[var(--ac,var(--tr-navy))] !w-16 !h-16 !text-2xl object-cover !p-0" referrerpolicy="no-referrer">
        @else
            <span class="flex-none w-[38px] h-[38px] rounded-lg grid place-items-center font-bold text-white bg-[var(--ac,var(--tr-navy))] !w-16 !h-16 !text-2xl [--ac:var(--tr-success-fill)]" aria-hidden="true"><i class="fab fa-line"></i></span>
        @endif
        <div class="flex-1 min-w-[220px]">
            <h2 class="text-xl font-bold break-words">{{ $prospect->line_display_name ?: 'ยังไม่มีชื่อ LINE' }}</h2>
            <div class="text-xs text-tr-muted mt-1 break-words">สร้างเมื่อ {{ $thDate($prospect->created_at) }}@if($stDesc) · {{ $stDesc }}@endif</div>
            <div class="flex flex-wrap gap-2 mt-2.5">
                <span class="tr-pill {{ ['ok' => 'is-success', 'pv' => 'is-success', 'warn' => 'is-warning', 'bad' => 'is-danger', 'info' => 'is-info', 'mg' => 'is-info', 'km' => 'is-info', 'ceo' => 'is-info'][$stTone] ?? '' }}"><i class="fas {{ $stIcon }}"></i> {{ $stTh }}</span>
                @if($lockActive)
                    <span class="tr-pill is-info"><i class="fas fa-lock"></i> ล็อกผู้แนะนำถึง {{ $thDate($prospect->locked_until, 'j M H:i') }}</span>
                @endif
                @if($prospect->conversation_expired)
                    <span class="tr-pill is-danger"><i class="fas fa-comment-slash"></i> บทสนทนาหมดเวลา</span>
                @endif
            </div>
        </div>
        <div class="text-right [&>b]:block [&>b]:text-2xl [&>small]:text-xs [&>small]:text-tr-muted">
            <small>รหัสรายการ</small>
            <b>#{{ $prospect->id }}</b>
        </div>
    </section>

    <x-royal.stats :items="[
        ['label' => 'เปิดลิงก์', 'value' => number_format((int) $prospect->visit_count), 'icon' => 'fa-arrow-pointer', 'note' => 'ครั้ง'],
        ['label' => 'ความคืบหน้าการสมัคร', 'value' => $progress.'%', 'icon' => 'fa-list-ol', 'note' => ((int) $prospect->conversation_completed_steps).' / '.((int) $prospect->conversation_total_steps).' ขั้นตอน'],
        ['label' => 'ข้อความในบทสนทนา', 'value' => number_format((int) $prospect->conversation_message_count), 'icon' => 'fa-comments', 'note' => 'ถามซ้ำ '.number_format((int) $prospect->conversation_retry_count).' ครั้ง'],
    ]" />

    <div class="grid gap-4 md:gap-5 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] items-start">
        <div class="flex flex-col gap-4 min-w-0">
            {{-- ===== ข้อมูล LINE ===== --}}
            <section class="tr-card tr-card-body" aria-labelledby="pp-line-h">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="pp-line-h"><i class="fab fa-line"></i> ข้อมูล LINE และลิงก์เชิญ</span></div>
                <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted [&>li>span:first-child]:flex-none [&>li>span:first-child]:text-tr-muted [&>li>:last-child]:min-w-0 [&>li>:last-child]:text-right [&>li>:last-child]:break-words">
                    <li><span>ชื่อ LINE</span><span>{{ $prospect->line_display_name ?: '-' }}</span></li>
                    <li><span>LINE User ID</span><span>@if($prospect->line_user_id)<span class="tr-code">{{ $prospect->line_user_id }}</span>@else - @endif</span></li>
                    <li><span>Token ลิงก์เชิญ</span><span><span class="tr-code">{{ $prospect->referral_token }}</span></span></li>
                    @if($prospect->invitation_url)
                        <li><span>ลิงก์เชิญ</span><span><span class="tr-code">{{ $prospect->invitation_url }}</span></span></li>
                    @endif
                </ul>
            </section>

            {{-- ===== ขั้นตอนการสมัคร ===== --}}
            <section class="tr-card tr-card-body border-t-[3px] border-t-tr-success-fill" aria-labelledby="pp-step-h">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="pp-step-h"><i class="fas fa-route"></i> ขั้นตอนการสมัคร</span></div>
                <div class="h-2.5 rounded-full overflow-hidden bg-tr-sunken [&>span]:block [&>span]:h-full [&>span]:rounded-full [&>span]:w-[var(--p)] [&>span]:bg-[var(--bc,var(--tr-success-fill))] [&.is-warn]:[--bc:var(--tr-warning)] [&.is-bad]:[--bc:var(--tr-danger)] [&.is-pv]:[--bc:var(--tr-success-fill)] [&.is-mg]:[--bc:var(--tr-violet-fill)] [&.is-info]:[--bc:var(--tr-info-fill)] [&.is-off]:[--bc:var(--tr-muted)] {{ $progress >= 100 ? '' : ($progress >= 50 ? 'is-warn' : 'is-bad') }}" role="progressbar"
                     aria-valuenow="{{ $progress }}" aria-valuemin="0" aria-valuemax="100" aria-label="ความคืบหน้าการสมัคร">
                    <span style="--p: {{ $progress }}%"></span>{{-- ความกว้างส่งผ่านตัวแปร CSS (แบบเดียวกับหน้ารายละเอียดสมาชิก) --}}
                </div>
                <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted [&>li>span:first-child]:flex-none [&>li>span:first-child]:text-tr-muted [&>li>:last-child]:min-w-0 [&>li>:last-child]:text-right [&>li>:last-child]:break-words mt-3">
                    <li><span>ขั้นตอนปัจจุบัน</span><span>@if($prospect->conversation_step)<span class="tr-code">{{ $prospect->conversation_step }}</span>@else ยังไม่เริ่ม @endif</span></li>
                    <li><span>เริ่มคุย</span><span>{{ $thDate($prospect->conversation_started_at) }}</span></li>
                    <li><span>คุยล่าสุด</span><span>{{ $thDate($prospect->conversation_updated_at) }}</span></li>
                    @if($prospect->conversation_timeout_at)
                        <li><span>หมดเวลาบทสนทนา</span><span>{{ $thDate($prospect->conversation_timeout_at) }}</span></li>
                    @endif
                </ul>
            </section>

            {{-- ===== ข้อมูลที่เก็บระหว่างสมัคร ===== --}}
            <section class="tr-card tr-card-body" aria-labelledby="pp-data-h">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="pp-data-h"><i class="fas fa-clipboard-list"></i> ข้อมูลที่เก็บระหว่างสมัคร</span><small>{{ count($data) }} รายการ</small></div>
                @if(empty($data))
                    <p class="text-center text-tr-muted py-4 px-2">ยังไม่มีข้อมูลที่เก็บ</p>
                @else
                    <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted [&>li>span:first-child]:flex-none [&>li>span:first-child]:text-tr-muted [&>li>:last-child]:min-w-0 [&>li>:last-child]:text-right [&>li>:last-child]:break-words">
                        @foreach($data as $field => $value)
                            @if(is_array($value) || is_object($value))
                                <li class="is-stack">
                                    <span>{{ ucfirst(str_replace('_', ' ', (string) $field)) }}</span>
                                    <pre class="tr-code block whitespace-pre-wrap p-3">{{ json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                </li>
                            @else
                                <li><span>{{ ucfirst(str_replace('_', ' ', (string) $field)) }}</span><span>{{ $plain($value) }}</span></li>
                            @endif
                        @endforeach
                    </ul>
                @endif
            </section>

            @if($prospect->notes)
                <section class="tr-card tr-card-body" aria-labelledby="pp-note-h">
                    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="pp-note-h"><i class="fas fa-note-sticky"></i> หมายเหตุ</span></div>
                    <p class="text-xs text-tr-muted">{{ $prospect->notes }}</p>
                </section>
            @endif
        </div>

        <div class="flex flex-col gap-4 min-w-0">
            {{-- ===== ผู้แนะนำ ===== --}}
            <section class="tr-card tr-card-body border-t-[3px] border-t-tr-violet-fill" aria-labelledby="pp-sp-h">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="pp-sp-h"><i class="fas fa-user-tie"></i> ผู้แนะนำ</span></div>
                @if($prospect->sponsorUser || $prospect->sponsorMember)
                    @php $spName = $prospect->sponsorUser?->name ?? $sponsorMemberUser?->name ?? 'สมาชิก #'.$prospect->sponsorMember?->id; @endphp
                    <div class="flex items-center gap-3 p-2.5 rounded-lg border border-tr-border [&.is-bad]:border-dashed [&.is-bad]:border-tr-danger [&.is-picked]:border-tr-gold-line">
                        <span class="flex-none w-[38px] h-[38px] rounded-lg grid place-items-center font-bold text-white bg-[var(--ac,var(--tr-navy))] [--ac:var(--tr-violet-fill)]" aria-hidden="true">{{ $initial($spName) }}</span>
                        <div class="flex-1 min-w-0 [&>b]:block [&>b]:truncate [&>small]:block [&>small]:truncate [&>small]:text-xs [&>small]:text-tr-muted">
                            <b>{{ $spName }}</b>
                            <small>{{ $prospect->sponsorUser?->email ?? $sponsorMemberUser?->email ?? '-' }}</small>
                        </div>
                    </div>
                    <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted mt-3">
                        @if($prospect->sponsorMember)
                            <li>
                                <span>รหัสสมาชิก</span>
                                <a class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold" href="{{ route('admin.mlm.members.show', $prospect->sponsorMember) }}">{{ $prospect->sponsorMember->member_code ?: 'สมาชิก #'.$prospect->sponsorMember->id }} <i class="fas fa-arrow-right"></i></a>
                            </li>
                        @endif
                        @if($prospect->sponsorUser)
                            <li>
                                <span>บัญชีผู้ใช้</span>
                                <a class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold" href="{{ route('admin.users.show', $prospect->sponsorUser->id) }}">ดูโปรไฟล์ <i class="fas fa-arrow-right"></i></a>
                            </li>
                        @endif
                    </ul>
                @else
                    <p class="text-center text-tr-muted py-4 px-2">ไม่มีผู้แนะนำ</p>
                @endif
            </section>

            {{-- ===== สมัครแล้วเป็น ===== --}}
            <section class="tr-card tr-card-body border-t-[3px] border-t-tr-success-fill" aria-labelledby="pp-reg-h">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="pp-reg-h"><i class="fas fa-user-check"></i> บัญชีที่สมัคร</span></div>
                @if($prospect->registeredUser)
                    <div class="flex items-center gap-3 p-2.5 rounded-lg border border-tr-border [&.is-bad]:border-dashed [&.is-bad]:border-tr-danger [&.is-picked]:border-tr-gold-line">
                        <span class="flex-none w-[38px] h-[38px] rounded-lg grid place-items-center font-bold text-white bg-[var(--ac,var(--tr-navy))] [--ac:var(--tr-success-fill)]" aria-hidden="true">{{ $initial($prospect->registeredUser->name) }}</span>
                        <div class="flex-1 min-w-0 [&>b]:block [&>b]:truncate [&>small]:block [&>small]:truncate [&>small]:text-xs [&>small]:text-tr-muted">
                            <b>{{ $prospect->registeredUser->name }}</b>
                            <small>{{ $prospect->registeredUser->email ?? '-' }}</small>
                        </div>
                    </div>
                    <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted mt-3">
                        <li><span>สมัครเมื่อ</span><span class="amt">{{ $thDate($prospect->registered_at) }}</span></li>
                        <li><span>บัญชีผู้ใช้</span><a class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold" href="{{ route('admin.users.show', $prospect->registeredUser->id) }}">ดูโปรไฟล์ <i class="fas fa-arrow-right"></i></a></li>
                    </ul>
                @else
                    <p class="text-center text-tr-muted py-4 px-2">ยังไม่ได้สมัคร</p>
                @endif
            </section>

            {{-- ===== เวลา ===== --}}
            <section class="tr-card tr-card-body" aria-labelledby="pp-time-h">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="pp-time-h"><i class="fas fa-clock"></i> เวลา</span></div>
                <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted [&>li>span:first-child]:flex-none [&>li>span:first-child]:text-tr-muted [&>li>:last-child]:min-w-0 [&>li>:last-child]:text-right [&>li>:last-child]:break-words">
                    <li><span>สร้างรายการ</span><span>{{ $thDate($prospect->created_at) }}</span></li>
                    <li><span>กดลิงก์ครั้งแรก</span><span>{{ $thDate($prospect->clicked_at) }}</span></li>
                    <li><span>เข้าชมล่าสุด</span><span>{{ $thDate($prospect->last_visited_at) }}</span></li>
                    @if($prospect->locked_until)
                        <li>
                            <span>ล็อกผู้แนะนำถึง</span>
                            <span>{{ $thDate($prospect->locked_until) }}<small class="block {{ $lockActive ? '' : 'text-tr-muted' }}">{{ $lockActive ? 'ยังล็อกอยู่' : 'พ้นเวลาล็อกแล้ว' }}</small></span>
                        </li>
                    @endif
                    <li><span>อัปเดตล่าสุด</span><span>{{ $thDate($prospect->updated_at) }}</span></li>
                </ul>
            </section>
        </div>
    </div>
</div>
@endsection
