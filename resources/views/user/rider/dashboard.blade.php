{{--
    แดชบอร์ดไรเดอร์ (user.rider.dashboard) — หน้าแรกของแผงไรเดอร์ /rider
    Controller: User\RiderController@index (ชุดที่เปลี่ยนตลอดวันมาจาก liveData และถามซ้ำที่ user.rider.live ทุก 30 วินาที)
    ตัวแปร: rider, riderData (ชุดเดียวกับ API /rider/status), stats, activeJob, activeJobData, todayEarnings,
            weekEarnings, availableJobs, availableReason, canAcceptJobs, blockReason, recentJobs, pageTitle

    ผังหน้า: หน้าปัด (สถานะรับงาน · มาตรวัดรายได้วันนี้เทียบเป้า · ไฟเตือนความพร้อม) → เรื่องที่ต้องแก้ → งาน → ตัวเลข → ประวัติ/กราฟ/เงินประกัน
    (2026-10-13) รับงาน/เปิดรับงาน/ส่งตำแหน่ง ทำได้ในแอปเท่านั้น — หน้านี้อ่านอย่างเดียว + แบนเนอร์ดาวน์โหลดแอป
    ปุ่มที่เหลือ: POST user.rider.availability {availability: offline} (ปิดรับงานได้เสมอ) · POST user.rider.consent {location_consent}
--}}
@extends('layouts.rider-nova')

@section('title', $pageTitle ?? 'แดชบอร์ดไรเดอร์')

@php
    $ui = \App\Support\RiderWebUi::class;
    $rd = $riderData;
    $hasConsent = (bool) ($rd['permissions']['location_consent'] ?? false);
    $profileUrl = $rd['document_urls']['profile'] ?? null;
    $onlineBlock = $rd['online_block_reason'] ?? null;
    $weekBars = $ui::dailyBars($weekEarnings['daily'] ?? [], 'week', $weekEarnings['from'] ?? null);
    $todayGross = (float) ($todayEarnings['gross_earnings'] ?? 0);
    $todayJobs = (int) ($todayEarnings['completed_jobs'] ?? 0);

    // 🛡️ เงินประกันไรเดอร์ (2026-12-17): ไรเดอร์เลือกยอดหักต่อบิลเอง หักทุกบิลจนครบ · ครบแล้วสีเขียว · เติมเองจากกระเป๋าได้
    $dep = (array) ($rd['deposit'] ?? []);
    $depTarget = (float) ($dep['target'] ?? 0);
    $depCollected = (float) ($dep['collected'] ?? 0);
    $depComplete = (bool) ($dep['complete'] ?? false);
    $depShow = ((bool) ($dep['installment']['enabled'] ?? false) || $depCollected > 0) && $depTarget > 0 && ($dep['status'] ?? null) !== 'refunded';
    $depPct = $depTarget > 0 ? min(100, round($depCollected / $depTarget * 100, 1)) : 0;

    // ไฟเตือนบนหน้าปัด: [ไอคอน, ชื่อ, สถานะ ok|warn|bad, ข้อความ, ลิงก์ไปแก้ (null = ไม่ต้องทำอะไร)]
    $lamps = [
        $rider->status === 'suspended'
            ? ['lock', 'บัญชี', 'bad', 'ถูกระงับ', route('user.tickets.create')]
            : ['user', 'บัญชี', 'ok', 'อนุมัติแล้ว', null],
        ! empty($rd['kyc']['verified'])
            ? ['id', 'ยืนยันตัวตน', 'ok', 'ผ่านแล้ว', null]
            : ['id', 'ยืนยันตัวตน', 'warn', ($rd['kyc']['status'] ?? '') === 'pending' ? 'กำลังตรวจ' : 'ยังไม่ยืนยัน', route('user.kyc.index')],
        match (true) {
            ! empty($rd['documents_missing']) => ['card', 'เอกสาร', 'warn', 'ขาด '.count($rd['documents_missing']).' รายการ', route('user.rider.documents')],
            ! empty($rd['documents_pending_review']) => ['card', 'เอกสาร', 'warn', 'รอตรวจ', route('user.rider.documents')],
            default => ['card', 'เอกสาร', 'ok', 'ครบแล้ว', null],
        },
        $hasConsent
            ? ['pin', 'แชร์ตำแหน่ง', 'ok', 'ยินยอมแล้ว', null]
            : ['pin', 'แชร์ตำแหน่ง', 'warn', 'ยังไม่ยินยอม', $rider->status === 'approved' ? '#consent' : route('user.rider.settings')],
    ];
    if ($depShow) {
        // เลือกยอดหักต่อบิลไว้แล้ว = กำลังสะสมเอง ไม่ต้องเตือน
        $lamps[] = $depComplete || (float) ($dep['per_bill'] ?? 0) > 0
            ? ['bank', 'เงินประกัน', 'ok', $depComplete ? 'ครบแล้ว' : 'วางแล้ว '.round($depPct).'%', '#deposit']
            : ['bank', 'เงินประกัน', 'warn', 'วางแล้ว '.round($depPct).'%', '#deposit'];
    }
    // 🎓 ไรเดอร์ใหม่ที่ยังไม่ผ่านคอร์สบังคับ (คนเดิมก่อนเปิดใช้ไม่เห็นไฟนี้)
    $mustStudy = $rider->status === 'approved'
        && app(\App\Services\Classroom\TrainingGate::class)->blocks($rider, \App\Models\ClassroomCourse::ROLE_RIDER);
    // เงินประกันที่ยังขวางการเปิดรับงาน (เงื่อนไขเดียวกับ Rider::onlineBlockReason)
    $depositTodo = $mustStudy && $depShow && ! $depComplete && (float) ($dep['per_bill'] ?? 0) <= 0
        && app(\App\Services\DeliveryFeeCalculator::class)->boolSetting('rider.require_deposit') && ! $rider->hasDeposit();
    if ($mustStudy) {
        $lamps[] = ['award', 'เรียนและสอบ', 'warn', 'ยังไม่ผ่าน', '#training'];
    }
    $lampsOff = count(array_filter($lamps, fn (array $lamp) => $lamp[2] !== 'ok'));

    // อัตราส่งสำเร็จชุดเดียวกับที่ร้านและลูกค้าเห็น (งานที่กำลังวิ่งและงานที่ลูกค้ายกเลิกไม่ถือว่าพลาด)
    $delivery = app(\App\Services\Rider\RiderDeliveryStats::class)->for((int) $rider->id);
    $deliveryText = $delivery['rate'] === null ? 'รายได้สะสม ฿'.$ui::money($stats['total_earnings']) : 'ส่งสำเร็จ '.$delivery['rate'].'% ใน 6 เดือน · รายได้สะสม ฿'.$ui::money($stats['total_earnings']);

    // การ์ดตัวเลข: [ป้ายไทย, ป้ายอังกฤษ, ค่า, ภาพ, ข้อความท้าย, ลิงก์]
    $kpis = [
        ['ยอดในกระเป๋าไรเดอร์', 'Wallet', '฿'.$ui::money($rd['wallet_balance'] ?? 0), 'icons/wallet', 'ดูรายได้และถอนเงิน', route('user.rider.earnings')],
        ['รายได้สัปดาห์นี้', 'This week', '฿'.$ui::money($weekEarnings['gross_earnings'] ?? 0), 'deco/coins', number_format((int) ($weekEarnings['completed_jobs'] ?? 0)).' งาน', route('user.rider.earnings', ['period' => 'week'])],
        ['งานสำเร็จทั้งหมด', 'Completed', number_format($stats['completed_jobs']), 'deco/garland', $deliveryText, route('user.rider.jobs', ['tab' => 'history'])],
        ['คะแนนจากลูกค้า', 'Rating', $stats['rating_count'] > 0 ? number_format((float) $stats['rating'], 1) : '—', 'deco/crystal', $stats['rating_count'] > 0 ? number_format($stats['rating_count']).' รีวิว · '.number_format((int) ($rd['hearts_count'] ?? 0)).' หัวใจ' : 'ส่งงานแรกแล้วลูกค้าจะให้คะแนนได้', null],
    ];

    $dashCfg = [
        'riderId' => (int) $rider->id,
        'accountStatus' => (string) $rider->status,
        'availability' => (string) ($rd['availability'] ?? 'offline'),
        'consent' => $hasConsent,
        'today' => ['earnings' => $todayGross, 'jobs' => $todayJobs],
        'jobIds' => array_map(fn (array $job) => (int) $job['id'], $availableJobs),
        'time' => now()->format('H:i'),
        'urls' => [
            'live' => route('user.rider.live'),
            'availability' => route('user.rider.availability'),
            'consent' => route('user.rider.consent'),
            'depositPlan' => route('user.rider.deposit-plan'),
            'depositTopUp' => route('user.rider.deposit-topup'),
        ],
        'depositPerBill' => $dep['per_bill'] ?? null,
    ];

    $recentRows = collect($recentJobs)->map(fn ($j) => [
        'id' => (int) $j->id,
        'job_number' => (string) $j->job_number,
        'job_type' => $j->job_type,
        'job_type_text' => $j->job_type_text,
        'status' => (string) $j->status,
        'status_text' => $j->status_text,
        'rider_earnings' => (float) $j->rider_earnings,
        'cod_amount' => (float) $j->cod_amount,
        'created_at' => $j->created_at,
        'completed_at' => $j->completed_at,
    ])->all();
@endphp

@section('content')
<div class="nvm-stack nvm-rc" x-data="rdDashboard({{ \Illuminate\Support\Js::from($dashCfg) }})">

    {{-- ── หน้าปัด ───────────────────────────────────────────── --}}
    <section class="nvm-rc-dash" aria-labelledby="nvm-rd-dash-h">
        {{-- ซ้าย: ตัวคุณ + สถานะรับงาน --}}
        <div class="nvm-rc-dash__me">
            <div class="nvm-rd-who" data-tour="rider.dashboard.profile">
                @if($profileUrl)
                    <img src="{{ $profileUrl }}" alt="รูปโปรไฟล์ไรเดอร์" class="nvm-rd-avatar" width="64" height="64">
                @else
                    <span class="nvm-rd-avatar nvm-rd-avatar--ph" aria-hidden="true"><svg class="nvm-ico"><use href="#nvm-i-{{ $ui::novaVehicleIcon($rider->vehicle_type) }}"/></svg></span>
                @endif
                <div class="nvm-rc-dash__name">
                    <h1 id="nvm-rd-dash-h">{{ $rider->full_name }}</h1>
                    <p><span aria-hidden="true">{{ $rider->vehicle_symbol }}</span> {{ $rider->vehicle_type_text }}@if($rider->vehicle_plate)<span class="nvm-rc-plate">{{ $rider->vehicle_plate }}</span>@endif</p>
                </div>
            </div>
            <div x-ref="status" data-tour="rider.dashboard.availability">
                @include('user.rider.partials.dash-status')
            </div>
            @if($rider->status === 'approved')
                <div class="nvm-rc-dash__acts">
                    <a class="nvm-btn nvm-btn--gold nvm-btn--sm" href="{{ route('user.rider.card') }}#ecard"><svg class="nvm-ico"><use href="#nvm-i-qr"/></svg>แสดงบัตรไรเดอร์</a>
                    <a class="nvm-btn nvm-btn--ghost nvm-btn--sm" href="{{ route('user.rider.earnings') }}"><svg class="nvm-ico"><use href="#nvm-i-cash"/></svg>ถอนเงิน</a>
                </div>
            @endif
        </div>

        {{-- กลาง: มาตรวัดรายได้วันนี้เทียบเป้าที่ตั้งเอง --}}
        <div class="nvm-rc-gauge" data-tour="rider.dashboard.today">
            <svg viewBox="0 0 240 190" aria-hidden="true">
                <path class="trk" pathLength="100" d="M33.4 170 A100 100 0 1 1 206.6 170"/>
                <path class="val" pathLength="100" d="M33.4 170 A100 100 0 1 1 206.6 170" stroke-dasharray="0 100" :stroke-dasharray="needle + ' 100'" x-show="needle > 0"/>
                @for($t = 0; $t <= 20; $t++)
                    <line class="{{ $t % 5 === 0 ? 'big' : '' }}" x1="120" y1="{{ $t % 5 === 0 ? 40 : 36 }}" x2="120" y2="32" transform="rotate({{ -120 + $t * 12 }} 120 120)"/>
                @endfor
                <g class="ndl" style="transform: rotate(-120deg)" :style="'transform: rotate(' + (needle * 2.4 - 120) + 'deg)'"><path d="M117.4 62 L120 44 L122.6 62 Z"/></g>
            </svg>
            <div class="nvm-rc-gauge__txt">
                <small>รายได้วันนี้</small>
                <b class="nvm-num" x-text="baht(today.earnings)">฿{{ $ui::money($todayGross) }}</b>
                <span>ส่งสำเร็จ <span class="nvm-num" x-text="today.jobs">{{ number_format($todayJobs) }}</span> งาน</span>
            </div>
            <button type="button" class="nvm-rc-goal" x-on:click="goalOpen = !goalOpen" :aria-expanded="goalOpen" aria-controls="nvm-rc-goal">
                <span x-text="goalText()">ตั้งเป้ารายได้วันนี้</span><svg class="nvm-ico"><use href="#nvm-i-gear"/></svg>
            </button>
            <form id="nvm-rc-goal" class="nvm-rc-goal__box" x-show="goalOpen" x-cloak x-transition.opacity x-on:submit.prevent="setGoal(goalInput)" x-on:click.outside="goalOpen = false" x-on:keydown.escape="goalOpen = false">
                <label for="nvm-rc-goal-in">เป้ารายได้ต่อวัน (บาท)</label>
                <div class="nvm-rc-goal__picks">
                    @foreach([300, 500, 800, 1000] as $pick)
                        <button type="button" x-on:click="setGoal({{ $pick }})" :class="goal === {{ $pick }} ? 'is-on' : ''">{{ number_format($pick) }}</button>
                    @endforeach
                </div>
                <div class="nvm-rc-goal__row">
                    <input id="nvm-rc-goal-in" class="nvm-input" type="number" inputmode="numeric" min="50" max="20000" step="1" x-model="goalInput" placeholder="กำหนดเอง">
                    <button type="submit" class="nvm-btn nvm-btn--gold nvm-btn--sm">ตั้งเป้า</button>
                </div>
                <small>เป้านี้จำไว้ในเครื่องนี้เท่านั้น</small>
            </form>
        </div>

        {{-- ขวา: ไฟเตือนความพร้อม --}}
        <div class="nvm-rc-lamps" data-tour="rider.dashboard.lamps">
            <p class="nvm-rc-lamps__h">{{ $lampsOff === 0 ? 'พร้อมวิ่งงานทุกข้อ' : 'ต้องดูแลอีก '.$lampsOff.' ข้อ' }}</p>
            <ul>
                @foreach($lamps as [$icon, $name, $tone, $text, $href])
                    <li>
                        <{{ $href ? 'a' : 'span' }} class="nvm-rc-lamp is-{{ $tone }}" @if($href) href="{{ $href }}" @endif>
                            <i aria-hidden="true"><svg class="nvm-ico"><use href="#nvm-i-{{ $icon }}"/></svg></i>
                            <span><b>{{ $name }}</b><small>{{ $text }}</small></span>
                            @if($href && $tone !== 'ok')<svg class="nvm-ico nvm-rc-lamp__go" aria-hidden="true"><use href="#nvm-i-chev"/></svg>@endif
                        </{{ $href ? 'a' : 'span' }}>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    {{-- ── แจ้งเตือนสถานะบัญชี ─────────────────────────────────── --}}
    @if($rider->status === 'suspended')
        <section class="nvm-card nvm-alert nvm-alert--bad" role="alert" data-tour="rider.dashboard.alert">
            <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-lock"/></svg></span>
            <div class="nvm-alert__txt">
                <b>บัญชีไรเดอร์ถูกระงับ</b>
                @if(!empty($rd['suspension_reason']))<p>{{ $rd['suspension_reason'] }}</p>@endif
            </div>
            <a class="nvm-btn nvm-btn--line nvm-btn--sm" href="{{ route('user.tickets.create') }}">ติดต่อทีมงาน</a>
        </section>
    @elseif($onlineBlock && ! ($mustStudy && ($onlineBlock['code'] ?? '') === \App\Services\Classroom\TrainingGate::CODE))
        <section class="nvm-card nvm-alert" role="status" data-tour="rider.dashboard.alert">
            <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg></span>
            <div class="nvm-alert__txt">
                <b>ยังเปิดรับงานไม่ได้</b>
                <p>{{ $onlineBlock['message'] }}</p>
                @if(($onlineBlock['code'] ?? '') === 'KYC_REQUIRED')
                    <p>{{ \App\Services\Ekyc\EkycGate::aiEnabled() ? 'ยืนยันด้วยบัตรประชาชนและใบหน้าในแอป หรือส่งรูปบนเว็บให้ทีมงานตรวจก็ได้' : 'ทำครั้งเดียว ทีมงานตรวจผ่านแล้วเปิดรับงานและถอนเงินได้' }}</p>
                @endif
            </div>
            @if(($onlineBlock['code'] ?? '') === 'KYC_REQUIRED')
                <x-ekyc-verify-actions />
            @endif
            @if(($onlineBlock['code'] ?? '') === 'DOCUMENTS_REVIEW_PENDING' || !empty($rd['documents_missing']))
                <a class="nvm-btn nvm-btn--line nvm-btn--sm" href="{{ route('user.rider.documents') }}"><svg class="nvm-ico"><use href="#nvm-i-id"/></svg>ตรวจสอบเอกสาร</a>
            @endif
        </section>
    @elseif($rider->inDocumentsGrace() && !empty($rd['documents_missing']))
        <section class="nvm-card nvm-alert" role="status" data-tour="rider.dashboard.alert">
            <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-clock"/></svg></span>
            <div class="nvm-alert__txt">
                <b>ส่งเอกสารรถและรูปรถภายใน {{ $rider->documents_grace_until->thaidate('j M Y') }}</b>
                <p>ตอนนี้ยังรับงานได้ตามปกติ หลังวันดังกล่าว ถ้าเอกสารรถไม่ครบหรือยังไม่ผ่านการตรวจ ระบบจะหยุดให้รับงานใหม่</p>
            </div>
            <a class="nvm-btn nvm-btn--line nvm-btn--sm" href="{{ route('user.rider.documents') }}"><svg class="nvm-ico"><use href="#nvm-i-id"/></svg>ส่งเอกสาร</a>
        </section>
    @endif

    @if($rider->status === 'approved')
        @include('user.rider.partials.same-vehicle-rule')
    @endif

    @if($mustStudy)
        <x-classroom.start-checklist role="rider" id="training" :user="$rider->user"
            :steps="[
                ['label' => 'ทีมงานอนุมัติใบสมัคร', 'sub' => 'อนุมัติแล้ว', 'done' => true],
                ...(! empty($rd['kyc']['verified']) || $rider->kycRequiredToWork() ? [['label' => 'ยืนยันตัวตน (KYC)', 'sub' => ! empty($rd['kyc']['verified']) ? 'ผ่านแล้ว' : (($rd['kyc']['status'] ?? '') === 'pending' ? 'ทีมงานกำลังตรวจ' : 'ยังไม่ยืนยัน'),
                    'done' => ! empty($rd['kyc']['verified']), 'wait' => ($rd['kyc']['status'] ?? '') === 'pending', 'href' => route('user.kyc.index'), 'cta' => ($rd['kyc']['status'] ?? '') === 'pending' ? 'ดูสถานะ' : 'ยืนยันตัวตน']] : []),
                ['label' => 'ยินยอมแชร์ตำแหน่งระหว่างส่งงาน', 'sub' => $hasConsent ? 'ยินยอมแล้ว' : 'ทำครั้งเดียวก่อนรับงานแรก', 'done' => $hasConsent, 'href' => '#consent', 'cta' => 'ดูและยินยอม'],
                ...($depositTodo ? [['label' => 'เงินประกันไรเดอร์', 'sub' => 'เลือกยอดหักต่อบิล หรือวางเงินประกัน', 'done' => false, 'href' => '#deposit', 'cta' => 'ไปเลือก']] : []),
            ]"
            :finish="['label' => 'เปิดรับงาน', 'sub' => 'ทำครบแล้วเปิดรับงานในแอปได้']" />
    @endif

    {{-- ── ความยินยอมแชร์ตำแหน่ง (ครั้งเดียว ก่อนรับงานแรก) ───────── --}}
    @if(!$hasConsent && $rider->status === 'approved')
        <section id="consent" class="nvm-card nvm-box nvm-rd-consent" data-tour="rider.dashboard.consent" x-ref="consentCard" x-show="!consent" x-transition aria-labelledby="nvm-rd-consent-h">
            <div class="nvm-sec-h"><div><small class="nvm-latin">Location sharing</small><h2 id="nvm-rd-consent-h">ยินยอมให้ลูกค้าเห็นตำแหน่งของคุณระหว่างส่งงาน</h2></div></div>
            <p class="nvm-desc">
                ต้องยินยอมก่อนรับงานแรก (ครั้งเดียวพอ) — ลูกค้าจะเห็นตำแหน่งของคุณบนแผนที่<b>เฉพาะออเดอร์ของเขา</b>
                ตั้งแต่รับงานจนส่งของเสร็จเท่านั้น ระบบหยุดแชร์อัตโนมัติเมื่องานจบหรือถูกยกเลิก
                และคุณถอนความยินยอมได้ที่หน้าตั้งค่า (เมื่อไม่มีงานค้าง)
            </p>
            <label class="nvm-check nvm-gap-t">
                <input type="checkbox" x-model="consentChecked">
                <span>ฉันเข้าใจและยินยอมแชร์ตำแหน่งกับลูกค้าระหว่างส่งงาน</span>
            </label>
            <button type="button" class="nvm-btn nvm-btn--gold nvm-gap-t" x-on:click="giveConsent()" :disabled="!consentChecked || busy">
                <svg class="nvm-ico"><use href="#nvm-i-check"/></svg><span x-text="busy ? 'กำลังบันทึก…' : 'ยินยอมและพร้อมรับงาน'">ยินยอมและพร้อมรับงาน</span>
            </button>
        </section>
    @endif

    {{-- ── งานที่กำลังทำ / งานรอรับใกล้คุณ (อัปเดตเอง) ───────────── --}}
    <div class="nvm-rc-live">
        <div x-ref="jobs" :class="loading ? 'is-loading' : ''">
            @include('user.rider.partials.dash-jobs')
        </div>
        <p class="nvm-rc-live__at" aria-live="off">
            <span x-text="offlineNet ? 'เชื่อมต่อไม่ได้ จะลองใหม่ให้เอง' : 'อัปเดตเองทุก 30 วินาที ล่าสุด ' + time + ' น.'">อัปเดตเองทุก 30 วินาที</span>
            <button type="button" x-on:click="refresh(true)" :disabled="loading">อัปเดตตอนนี้</button>
        </p>
    </div>

    {{-- ── 📦 งานส่งของด่วนของร้าน e-commerce (งานช่าง คนละส่วนกับงานไรเดอร์) ── --}}
    @if($courier && ($courier['joined'] || $rider->status === 'approved'))
        <section class="nvm-card nvm-alert {{ $courier['joined'] ? 'nvm-alert--ok' : 'nvm-alert--info' }}" aria-labelledby="nvm-rd-courier-h" data-tour="rider.dashboard.courier">
            <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-bag"/></svg></span>
            <div class="nvm-alert__txt">
                <b id="nvm-rd-courier-h">{{ $courier['title'] }}</b>
                <p>{{ $courier['text'] }}</p>
                @if($courier['reason'])<p>{{ $courier['reason'] }}</p>@endif
            </div>
            @if($courier['joined'])
                <a class="nvm-btn nvm-btn--gold nvm-btn--sm" href="{{ route('provider.dashboard') }}">{{ $courier['open'] ? 'ดูงาน' : 'ไปเปิดรับงาน' }}</a>
                <form method="POST" action="{{ route('user.rider.courier') }}" x-data="{ ask: false, sending: false }" x-on:submit="sending = true">
                    @csrf
                    <input type="hidden" name="join" value="0">
                    <button type="button" class="nvm-btn nvm-btn--ghost nvm-btn--sm" x-show="! ask" x-on:click="ask = true">เลิกรับงานนี้</button>
                    <button type="submit" class="nvm-btn nvm-btn--line nvm-btn--sm" x-show="ask" x-cloak :disabled="sending">ยืนยันเลิกรับ</button>
                    <button type="button" class="nvm-btn nvm-btn--ghost nvm-btn--sm" x-show="ask" x-cloak x-on:click="ask = false">ยังไม่เลิก</button>
                </form>
            @elseif($courier['can_join'])
                <form method="POST" action="{{ route('user.rider.courier') }}" x-data="{ sending: false }" x-on:submit="sending = true">
                    @csrf
                    <input type="hidden" name="join" value="1">
                    <button type="submit" class="nvm-btn nvm-btn--gold nvm-btn--sm" :disabled="sending">รับงานส่งของด่วน</button>
                </form>
            @endif
        </section>
    @endif

    {{-- ── รับงานได้ในแอปเท่านั้น (2026-10-13) ─────────────────── --}}
    @include('user.rider.partials.app-only-banner')

    {{-- ── ตัวเลขสรุป ─────────────────────────────────────────── --}}
    <section class="nvm-kpis" aria-label="สรุปผลงานไรเดอร์" data-tour="rider.dashboard.kpis">
        @foreach($kpis as [$label, $en, $value, $img, $foot, $href])
            <{{ $href ? 'a' : 'div' }} class="nvm-card nvm-kpi" @if($href) href="{{ $href }}" @endif>
                <img class="nvm-kpi__img" src="{{ asset('images/nova/'.$img.'.webp') }}" alt="" width="78" height="78" loading="lazy">
                <div class="nvm-kpi__lbl">{{ $label }}</div>
                <div class="nvm-kpi__en nvm-latin">{{ $en }}</div>
                <div class="nvm-kpi__val nvm-num">{{ $value }}</div>
                <div class="nvm-kpi__foot"><small>{{ $foot }}</small></div>
            </{{ $href ? 'a' : 'div' }}>
        @endforeach
    </section>

    <div class="nvm-split">
        {{-- ── งานล่าสุด ─────────────────────────────────────── --}}
        <section class="nvm-card nvm-box" aria-labelledby="nvm-rd-recent-h" data-tour="rider.dashboard.recent">
            <div class="nvm-sec-h">
                <div><small class="nvm-latin">Recent jobs</small><h2 id="nvm-rd-recent-h">งานล่าสุด</h2></div>
                <a href="{{ route('user.rider.jobs', ['tab' => 'history']) }}">ประวัติทั้งหมด<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg></a>
            </div>
            @if(count($recentRows) === 0)
                <div class="nvm-empty">
                    <img src="{{ asset('images/nova/deco/scooter.webp') }}" alt="" width="86" height="86" loading="lazy">
                    <b>ยังไม่มีงาน — งานแรกของคุณกำลังจะมา!</b>
                    เปิดรับงานในแอป Thai Prompt APP แล้วรับงานที่อยู่ใกล้คุณได้เลย
                </div>
            @else
                <div class="nvm-txs nvm-tks">
                    @foreach($recentRows as $row)
                        @include('user.rider.partials.job-row', ['row' => $row])
                    @endforeach
                </div>
            @endif
        </section>

        <div class="nvm-stack">
            {{-- ── กราฟรายได้สัปดาห์นี้ ───────────────────────────── --}}
            <section class="nvm-card nvm-box" aria-labelledby="nvm-rd-week-h" data-tour="rider.dashboard.week">
                <div class="nvm-sec-h">
                    <div><small class="nvm-latin">This week</small><h2 id="nvm-rd-week-h">รายได้สัปดาห์นี้</h2></div>
                    <a href="{{ route('user.rider.earnings', ['period' => 'week']) }}">รายละเอียด<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg></a>
                </div>
                <p class="nvm-chart__sum"><b class="nvm-num">฿{{ $ui::money($weekEarnings['gross_earnings'] ?? 0) }}</b><span>จาก {{ number_format((int) ($weekEarnings['completed_jobs'] ?? 0)) }} งาน</span></p>
                @if(count($weekBars) > 0)
                    <div class="nvm-bars" role="img" aria-label="กราฟรายได้รายวันของสัปดาห์นี้">
                        @foreach($weekBars as $i => $bar)
                            <div class="nvm-bar {{ $bar['is_today'] ? 'is-now' : '' }}" style="--h: {{ $bar['pct'] }}%; --d: {{ $i * 45 }}ms" title="{{ $bar['sub'] }}: ฿{{ $ui::money($bar['earnings']) }} ({{ $bar['jobs'] }} งาน)">
                                <em class="nvm-num">฿{{ $ui::money($bar['earnings']) }}</em><i></i><span>{{ $bar['label'] }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>

            {{-- ── 🛡️ เงินประกันไรเดอร์: เลือกยอดหักต่อบิล + เติมเอง · ครบแล้วสีเขียว ───────── --}}
            @if($depShow)
                <section id="deposit" class="nvm-card nvm-box {{ $depComplete ? 'nvm-alert--ok' : '' }}" aria-labelledby="nvm-rd-dep-h" data-tour="rider.dashboard.deposit">
                    <div class="nvm-sec-h">
                        <div><small class="nvm-latin">Rider deposit</small><h2 id="nvm-rd-dep-h">เงินประกันไรเดอร์</h2></div>
                        @if($depComplete)
                            <span class="nvm-pill nvm-pill--ok"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>ครบแล้ว</span>
                        @endif
                    </div>
                    <div class="nvm-meter">
                        <div class="nvm-meter__row"><span>วางแล้ว</span><b class="nvm-num">฿{{ $ui::money($depCollected) }} / ฿{{ $ui::money($depTarget) }}</b></div>
                        <div class="nvm-meter__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ round($depPct) }}" aria-label="เงินประกันที่วางแล้ว">
                            <i style="width: {{ $depPct }}%;{{ $depComplete ? ' background: var(--nvm-good);' : '' }}"></i>
                        </div>
                    </div>
                    @if(!$depComplete)
                        <p class="nvm-desc nvm-gap-t">
                            ขาดอีก <b>฿{{ $ui::money($dep['remaining'] ?? 0) }}</b> — ระบบหักจากค่าวิ่งทุกบิลตามยอดที่คุณเลือก จนกว่าจะครบ
                            (ไม่หักเกินยอดที่ขาด และไม่เกินรายได้ของบิลนั้น)
                        </p>
                        <div class="nvm-field nvm-gap-t" data-tour="rider.dashboard.deposit-plan">
                            <label for="nvm-rd-dep-bill" class="nvm-label">หักต่อบิล (บาท) · ฿{{ $ui::money($dep['installment']['min_per_bill'] ?? 1) }}–฿{{ $ui::money($dep['installment']['max_per_bill'] ?? $depTarget) }}</label>
                            <input id="nvm-rd-dep-bill" type="number" inputmode="decimal" step="1" class="nvm-input" x-model="depositPerBill"
                                   min="{{ $dep['installment']['min_per_bill'] ?? 1 }}" max="{{ $dep['installment']['max_per_bill'] ?? $depTarget }}" placeholder="เช่น 20">
                        </div>
                        <button type="button" class="nvm-btn nvm-btn--gold nvm-gap-t" x-on:click="saveDepositPlan()" :disabled="busy || !depositPerBill">
                            <svg class="nvm-ico"><use href="#nvm-i-check"/></svg><span>{{ !empty($dep['per_bill']) ? 'เปลี่ยนยอดหักต่อบิล' : 'เริ่มหักต่อบิล' }}</span>
                        </button>
                    @endif
                    @if(($dep['order_cap'] ?? null) !== null)
                        <p class="nvm-note">รับงานบิลรวมได้ไม่เกิน ฿{{ $ui::money($dep['order_cap']) }} ({{ rtrim(rtrim(number_format((float) ($dep['order_multiplier'] ?? 0), 2), '0'), '.') }} เท่าของเงินประกัน) · บิลต่ำกว่า ฿{{ $ui::money($dep['free_order_limit'] ?? 0) }} รับได้ทุกงาน</p>
                    @endif
                    <div class="nvm-field nvm-gap-t" data-tour="rider.dashboard.deposit-topup">
                        <label for="nvm-rd-dep-topup" class="nvm-label">เติมเงินประกันเองจากยอดในกระเป๋า (เพิ่มวงเงินรับงานบิลใหญ่)</label>
                        <input id="nvm-rd-dep-topup" type="number" inputmode="decimal" step="1" min="1" class="nvm-input" x-model="topupAmount" placeholder="เช่น 100">
                    </div>
                    <button type="button" class="nvm-btn nvm-btn--line nvm-gap-t" x-on:click="askTopUp()" :disabled="busy || !topupAmount">
                        <svg class="nvm-ico"><use href="#nvm-i-check"/></svg><span>เติมเงินประกัน</span>
                    </button>
                </section>
            @endif
        </div>
    </div>

    <x-nova.learn-banner :user="auth()->user()" audience="rider" />
    <x-nova.tools-banner area="rider" />

    {{-- ยืนยันก่อนย้ายเงินจากกระเป๋าไปเป็นเงินประกัน --}}
    @if($depShow)
        <div class="nvm-modal" :class="topupAsk ? 'is-open' : ''" x-show="topupAsk" x-cloak x-transition.opacity role="dialog" aria-modal="true" aria-labelledby="nvm-rc-topup-h" x-on:keydown.escape.window="topupAsk = false" x-on:click.self="topupAsk = false">
            <div class="nvm-card nvm-modal__box">
                <h2 id="nvm-rc-topup-h">เติมเงินประกัน <span class="nvm-num" x-text="baht(topupAmount)"></span></h2>
                <p>เงินจะย้ายจากกระเป๋าไรเดอร์ไปเป็นเงินประกันทันที</p>
                <div class="nvm-rd-acts nvm-rc-modal-acts">
                    <button type="button" class="nvm-btn nvm-btn--line" x-on:click="topupAsk = false" :disabled="busy">ยังไม่เติม</button>
                    <button type="button" class="nvm-btn nvm-btn--gold" x-on:click="topUpDeposit()" :disabled="busy"><span x-text="busy ? 'กำลังเติม…' : 'เติมเงินประกัน'">เติมเงินประกัน</span></button>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection

@push('scripts')
    @include('user.rider.partials.scripts')
    <script>
    window.rdDashboard = function (cfg) {
        var GOAL_KEY = 'tp_rider_goal_' + cfg.riderId;
        var EVERY = 30000;

        return {
            availability: cfg.availability,
            consent: !!cfg.consent,
            consentChecked: false,
            busy: false,
            depositPerBill: cfg.depositPerBill,
            topupAmount: '',
            topupAsk: false,

            // หน้าปัด
            today: cfg.today,
            goal: 500,
            goalInput: '',
            goalOpen: false,
            needle: 0,

            // ข้อมูลสด
            time: cfg.time,
            signature: '',
            jobIds: cfg.jobIds,
            loading: false,
            offlineNet: false,
            timer: null,

            init() {
                var saved = 0;
                try { saved = parseInt(localStorage.getItem(GOAL_KEY), 10) || 0; } catch (e) {}
                if (saved >= 50 && saved <= 20000) { this.goal = saved; }
                // รอให้หน้าวาดเสร็จก่อน เข็มจะได้กวาดขึ้นจากศูนย์
                requestAnimationFrame(() => requestAnimationFrame(() => this.sweep()));

                window.rdRefresh = () => this.refresh(true);
                this.timer = setInterval(() => { if (!document.hidden) { this.refresh(false); } }, EVERY);
                this.onShow = () => { if (!document.hidden) { this.refresh(false); } };
                document.addEventListener('visibilitychange', this.onShow);
            },
            destroy() {
                clearInterval(this.timer);
                document.removeEventListener('visibilitychange', this.onShow);
                window.rdRefresh = null;
            },

            baht(v) {
                var n = Math.round((Number(v) || 0) * 100) / 100;
                return '฿' + n.toLocaleString('en-US', { minimumFractionDigits: n % 1 ? 2 : 0, maximumFractionDigits: 2 });
            },
            sweep() { this.needle = Math.max(0, Math.min(100, this.today.earnings / this.goal * 100)); },
            goalText() {
                var left = this.goal - this.today.earnings;
                return left > 0 ? 'อีก ' + this.baht(left) + ' ถึงเป้า ' + this.baht(this.goal) : 'ถึงเป้า ' + this.baht(this.goal) + ' แล้ว';
            },
            setGoal(v) {
                var n = Math.round(Number(v));
                if (!(n >= 50 && n <= 20000)) { window.rdApi.toast('ตั้งเป้าได้ตั้งแต่ 50 ถึง 20,000 บาท', 'error'); return; }
                this.goal = n;
                this.goalInput = '';
                this.goalOpen = false;
                try { localStorage.setItem(GOAL_KEY, String(n)); } catch (e) {}
                this.sweep();
            },

            // ถามข้อมูลสด แล้วเปลี่ยนเฉพาะส่วนที่ต่างจากเดิม (manual = ผู้ใช้กดเอง → บอกผลเสมอ)
            async refresh(manual) {
                if (this.loading) { return; }
                this.loading = !!manual;
                var res, body = null;
                try {
                    res = await fetch(cfg.urls.live + '?sig=' + encodeURIComponent(this.signature), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                    body = await res.json();
                } catch (e) { body = null; }
                this.loading = false;

                if (res && (res.status === 401 || res.status === 409)) { clearInterval(this.timer); window.location.reload(); return; }
                if (!body || !body.success) {
                    this.offlineNet = true;
                    if (manual) { window.rdApi.toast(window.rdApi.statusText(res ? res.status : 0), 'error'); }
                    return;
                }

                var d = body.data;
                this.offlineNet = false;
                if (d.account_status !== cfg.accountStatus) { clearInterval(this.timer); window.location.reload(); return; }
                this.time = d.time;
                this.today = d.today;
                this.sweep();

                var fresh = d.job_ids.filter((id) => this.jobIds.indexOf(id) === -1).length;
                this.jobIds = d.job_ids;
                // กำลังใช้คีย์บอร์ดอยู่ในส่วนนี้ → รอรอบหน้า ไม่ให้ปุ่มที่กำลังจะกดหายไป
                var typing = !manual && (this.$refs.jobs.contains(document.activeElement) || this.$refs.status.contains(document.activeElement));
                if (d.html && !typing) {
                    this.availability = d.availability;
                    this.$refs.status.innerHTML = d.html.status;
                    this.$refs.jobs.innerHTML = d.html.jobs;
                    this.signature = d.signature;
                }
                if (fresh > 0) { window.rdApi.toast('มีงานใหม่ใกล้คุณ ' + fresh + ' งาน เปิดแอปเพื่อรับงาน', 'success'); }
                else if (manual) { window.rdApi.toast('ข้อมูลล่าสุดแล้ว', 'success'); }
            },

            // 🛡️ เงินประกัน: เลือกยอดหักต่อบิล
            async saveDepositPlan() {
                if (this.busy || !this.depositPerBill) { return; }
                this.busy = true;
                const res = await window.rdApi.post(cfg.urls.depositPlan, { per_bill: this.depositPerBill });
                window.rdApi.toast(res.message, res.ok ? 'success' : 'error');
                if (res.ok) { setTimeout(() => window.location.reload(), 600); return; }
                this.busy = false;
            },
            // 🛡️ เงินประกัน: เติมเองจากยอดในกระเป๋า (ถามยืนยันก่อน)
            askTopUp() { if (!this.busy && Number(this.topupAmount) > 0) { this.topupAsk = true; } },
            async topUpDeposit() {
                if (this.busy || !this.topupAmount) { return; }
                this.busy = true;
                const res = await window.rdApi.post(cfg.urls.depositTopUp, { amount: this.topupAmount });
                window.rdApi.toast(res.message, res.ok ? 'success' : 'error');
                if (res.ok) { setTimeout(() => window.location.reload(), 600); return; }
                this.busy = false;
                this.topupAsk = false;
            },
            // ปิดรับงาน (ทำได้บนเว็บ) — เปิดรับงาน/ส่งตำแหน่งทำในแอปเท่านั้น
            async goOffline() {
                if (this.busy || this.availability !== 'online') { return; }
                this.busy = true;
                const res = await window.rdApi.post(cfg.urls.availability, { availability: 'offline' });
                this.busy = false;
                window.rdApi.toast(res.ok ? (res.message || 'ปิดรับงานแล้ว') : res.message, res.ok ? 'success' : 'error');
                if (res.ok) {
                    if (document.activeElement) { document.activeElement.blur(); }
                    this.refresh(false);
                }
            },
            async giveConsent() {
                if (!this.consentChecked || this.busy) { return; }
                this.busy = true;
                const res = await window.rdApi.post(cfg.urls.consent, { location_consent: true });
                this.busy = false;
                if (res.ok) {
                    this.consent = true;
                    window.rdApi.toast('บันทึกความยินยอมแล้ว พร้อมรับงานได้เลย!', 'success');
                    setTimeout(() => window.location.reload(), 700);
                } else {
                    window.rdApi.toast(res.message, 'error');
                }
            }
        };
    };
    </script>
@endpush
