{{--
    แดชบอร์ดไรเดอร์ (user.rider.dashboard) — ธีมโนวาเต็ม
    Controller: User\RiderController@index
    ตัวแปร: rider, riderData (ชุดเดียวกับ API /rider/status), stats, activeJob, activeJobData, todayEarnings,
            weekEarnings, availableJobs, availableReason, canAcceptJobs, blockReason, recentJobs, pageTitle
    (2026-10-13) รับงาน/เปิดรับงาน/ส่งตำแหน่ง ทำได้ในแอปเท่านั้น — หน้านี้อ่านอย่างเดียว + แบนเนอร์ดาวน์โหลดแอป
    ปุ่มที่เหลือ: POST user.rider.availability {availability: offline} (ปิดรับงานได้เสมอ) · POST user.rider.consent {location_consent}
--}}
@extends('layouts.user-nova')

@section('title', $pageTitle ?? 'แดชบอร์ดไรเดอร์')

@push('styles')
    <link rel="stylesheet" href="{{ asset('theme-nova/member/rider.css') }}?v={{ filemtime(public_path('theme-nova/member/rider.css')) }}">
@endpush

@php
    $ui = \App\Support\RiderWebUi::class;
    $rd = $riderData;
    $availability = (string) ($rd['availability'] ?? 'offline');
    $hasConsent = (bool) ($rd['permissions']['location_consent'] ?? false);
    $profileUrl = $rd['document_urls']['profile'] ?? null;
    $onlineBlock = $rd['online_block_reason'] ?? null;
    $weekBars = $ui::dailyBars($weekEarnings['daily'] ?? [], 'week', $weekEarnings['from'] ?? null);
    $todayJobs = (int) ($todayEarnings['completed_jobs'] ?? 0);

    // 🛡️ เงินประกันไรเดอร์ (2026-12-17): ไรเดอร์เลือกยอดหักต่อบิลเอง หักทุกบิลจนครบ · ครบแล้วสีเขียว · เติมเองจากกระเป๋าได้
    $dep = (array) ($rd['deposit'] ?? []);
    $depTarget = (float) ($dep['target'] ?? 0);
    $depCollected = (float) ($dep['collected'] ?? 0);
    $depComplete = (bool) ($dep['complete'] ?? false);
    $depShow = ((bool) ($dep['installment']['enabled'] ?? false) || $depCollected > 0) && $depTarget > 0 && ($dep['status'] ?? null) !== 'refunded';
    $depPct = $depTarget > 0 ? min(100, round($depCollected / $depTarget * 100, 1)) : 0;

    $dashCfg = [
        'availability' => $availability,
        'consent' => $hasConsent,
        'urls' => [
            'availability' => route('user.rider.availability'),
            'consent' => route('user.rider.consent'),
            'depositPlan' => route('user.rider.deposit-plan'),
            'depositTopUp' => route('user.rider.deposit-topup'),
        ],
        'depositPerBill' => $dep['per_bill'] ?? null,
    ];

    $availabilityLabel = match ($availability) {
        'online' => 'พร้อมรับงาน',
        'busy' => 'กำลังส่งงาน',
        default => 'ปิดรับงาน',
    };

    // การ์ดตัวเลข: [ป้ายไทย, ป้ายอังกฤษ, ค่า, ภาพ, ข้อความท้าย, ลิงก์]
    $kpis = [
        ['รายได้วันนี้', 'Today', '฿'.$ui::money($todayEarnings['gross_earnings'] ?? 0), 'deco/coins', 'ส่งสำเร็จ '.number_format($todayJobs).' งาน', null],
        ['สัปดาห์นี้', 'This week', '฿'.$ui::money($weekEarnings['gross_earnings'] ?? 0), 'deco/scroll', number_format((int) ($weekEarnings['completed_jobs'] ?? 0)).' งาน', null],
        ['ยอดในกระเป๋า', 'Wallet', '฿'.$ui::money($rd['wallet_balance'] ?? 0), 'icons/wallet', 'ดูรายได้และถอนเงิน →', route('user.rider.earnings')],
        ['งานสำเร็จทั้งหมด', 'Completed', number_format($stats['completed_jobs']), 'deco/garland', 'อัตราสำเร็จ '.number_format((float) $stats['completion_rate'], 0).'% · รายได้สะสม ฿'.$ui::money($stats['total_earnings']), null],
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
<div class="nvm-stack" x-data="rdDashboard({{ \Illuminate\Support\Js::from($dashCfg) }})">

    @include('user.rider.partials.nav', ['rider' => $rider, 'active' => 'dashboard'])

    {{-- ── รับงานได้ในแอปเท่านั้น (2026-10-13) ─────────────────── --}}
    @include('user.rider.partials.app-only-banner')

    {{-- ── ฮีโร่: โปรไฟล์ + สถานะรับงาน ───────────────────────── --}}
    <section class="nvm-ph" aria-labelledby="nvm-rd-dash-h">
        <div class="nvm-ph__in">
            <div class="nvm-ph__txt">
                <div class="nvm-eyebrow nvm-latin">Rider · Thai Prompt</div>
                <div class="nvm-rd-who" data-tour="rider.dashboard.profile">
                    @if($profileUrl)
                        <img src="{{ $profileUrl }}" alt="รูปโปรไฟล์ไรเดอร์" class="nvm-rd-avatar" width="64" height="64" loading="lazy">
                    @else
                        <span class="nvm-rd-avatar nvm-rd-avatar--ph" aria-hidden="true"><svg class="nvm-ico"><use href="#nvm-i-{{ $ui::novaVehicleIcon($rider->vehicle_type) }}"/></svg></span>
                    @endif
                    <div>
                        <p class="nvm-ph__lead">สวัสดี ไรเดอร์ของเรา</p>
                        <h1 id="nvm-rd-dash-h">{{ $rider->full_name }}</h1>
                    </div>
                </div>
                <div class="nvm-pills">
                    <span class="nvm-pill nvm-pill--gold"><svg class="nvm-ico"><use href="#nvm-i-{{ $ui::novaVehicleIcon($rider->vehicle_type) }}"/></svg>{{ $rider->vehicle_type_text }}{{ $rider->vehicle_plate ? ' · '.$rider->vehicle_plate : '' }}</span>
                    <span class="nvm-pill nvm-pill--glass"><svg class="nvm-ico"><use href="#nvm-i-award"/></svg>{{ number_format((float) $stats['rating'], 1) }} ({{ number_format($stats['rating_count']) }})</span>
                    @if($rider->status === 'suspended')
                        <span class="nvm-pill nvm-pill--bad"><svg class="nvm-ico"><use href="#nvm-i-lock"/></svg>ถูกระงับ</span>
                    @endif
                </div>
                {{-- สถานะรับงาน: บนเว็บปิดรับงานได้อย่างเดียว (เปิดรับงานในแอป) --}}
                <div class="nvm-hero__actions" data-tour="rider.dashboard.availability">
                    @if($availability === 'online')
                        <button type="button" class="nvm-btn nvm-btn--ghost" x-on:click="goOffline()" :disabled="busy" aria-label="ปิดรับงาน">
                            <svg class="nvm-ico"><use href="#nvm-i-out"/></svg>
                            <span x-text="busy ? 'กำลังปิดรับงาน…' : '{{ $availabilityLabel }} · แตะเพื่อปิดรับงาน'">{{ $availabilityLabel }} · แตะเพื่อปิดรับงาน</span>
                        </button>
                    @else
                        <span class="nvm-rd-state" role="status">
                            {{ $availabilityLabel }}
                            <small>{{ $availability === 'busy' ? 'อัปเดตสถานะงานในแอป' : 'เปิดรับงานในแอป' }}</small>
                        </span>
                    @endif
                </div>
                @if($rider->status === 'approved')
                    <div class="nvm-hero__actions">
                        <a class="nvm-btn nvm-btn--gold" href="{{ route('user.rider.card') }}#ecard"><svg class="nvm-ico"><use href="#nvm-i-qr"/></svg>แสดงบัตรไรเดอร์</a>
                        <a class="nvm-btn nvm-btn--ghost" href="{{ route('user.rider.card') }}#print"><svg class="nvm-ico"><use href="#nvm-i-load"/></svg>โหลดไปพิมพ์</a>
                    </div>
                @endif
            </div>
            <img class="nvm-ph__art" src="{{ asset('images/nova/earn/rider.webp') }}" alt="" width="200" height="200">
        </div>
    </section>

    {{-- ── แจ้งเตือนสถานะบัญชี ─────────────────────────────────── --}}
    @if($rider->status === 'suspended')
        <section class="nvm-card nvm-alert nvm-alert--bad" role="alert" data-tour="rider.dashboard.alert">
            <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-lock"/></svg></span>
            <div class="nvm-alert__txt">
                <b>บัญชีไรเดอร์ถูกระงับชั่วคราว</b>
                @if(!empty($rd['suspension_reason']))<p>{{ $rd['suspension_reason'] }}</p>@endif
            </div>
            <a class="nvm-btn nvm-btn--line nvm-btn--sm" href="{{ route('user.tickets.create') }}">ติดต่อทีมงาน</a>
        </section>
    @elseif($onlineBlock)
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
    @endif

    {{-- ── 🛡️ เงินประกันไรเดอร์: เลือกยอดหักต่อบิล + เติมเอง · ครบแล้วสีเขียว ───────── --}}
    @if($depShow)
        <section class="nvm-card nvm-box {{ $depComplete ? 'nvm-alert--ok' : '' }}" aria-labelledby="nvm-rd-dep-h" data-tour="rider.dashboard.deposit">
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
            <button type="button" class="nvm-btn nvm-btn--line nvm-gap-t" x-on:click="topUpDeposit()" :disabled="busy || !topupAmount">
                <svg class="nvm-ico"><use href="#nvm-i-check"/></svg><span>เติมเงินประกัน</span>
            </button>
        </section>
    @endif

    {{-- ── ความยินยอมแชร์ตำแหน่ง (ครั้งเดียว ก่อนรับงานแรก) ───────── --}}
    @if(!$hasConsent && $rider->status === 'approved')
        <section class="nvm-card nvm-box nvm-rd-consent" data-tour="rider.dashboard.consent" x-ref="consentCard" x-show="!consent" x-transition aria-labelledby="nvm-rd-consent-h">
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

    {{-- ── ตัวเลขรายได้ ───────────────────────────────────────── --}}
    <section class="nvm-kpis" aria-label="สรุปรายได้ไรเดอร์" data-tour="rider.dashboard.kpis">
        @foreach($kpis as [$label, $en, $value, $img, $foot, $href])
            @if($href)
                <a class="nvm-card nvm-kpi" href="{{ $href }}">
            @else
                <div class="nvm-card nvm-kpi">
            @endif
                <img class="nvm-kpi__img" src="{{ asset('images/nova/'.$img.'.webp') }}" alt="" width="78" height="78" loading="lazy">
                <div class="nvm-kpi__lbl">{{ $label }}</div>
                <div class="nvm-kpi__en nvm-latin">{{ $en }}</div>
                <div class="nvm-kpi__val nvm-num">{{ $value }}</div>
                <div class="nvm-kpi__foot"><small>{{ $foot }}</small></div>
            @if($href)
                </a>
            @else
                </div>
            @endif
        @endforeach
    </section>

    @if($todayJobs > 0)
        <section class="nvm-card nvm-alert nvm-alert--ok" role="status">
            <img class="nvm-alert__img" src="{{ asset('images/nova/mascot/present.webp') }}" alt="" width="58" height="58" loading="lazy">
            <div class="nvm-alert__txt"><b>เยี่ยมมาก!</b><p>วันนี้คุณส่งสำเร็จแล้ว {{ number_format($todayJobs) }} งาน รับไปแล้ว ฿{{ $ui::money($todayEarnings['gross_earnings'] ?? 0) }} — ลุยต่อเลย!</p></div>
        </section>
    @endif

    {{-- ── งานที่กำลังทำ / งานรอรับใกล้คุณ ─────────────────────── --}}
    @if($activeJobData)
        @include('user.rider.partials.current-job', ['jobData' => $activeJobData])
        {{-- กำลังส่งของอยู่ งานต้องมาก่อน ป้ายจึงอยู่ใต้การ์ดงาน --}}
        <x-nova.learn-banner :user="auth()->user()" audience="rider" />
    @else
        <x-nova.learn-banner :user="auth()->user()" audience="rider" />
        <section class="nvm-stack" aria-labelledby="nvm-rd-near-h" data-tour="rider.dashboard.near">
            <div class="nvm-sec-h">
                <div><small class="nvm-latin">Near you</small><h2 id="nvm-rd-near-h">งานใกล้คุณ</h2></div>
                <a href="{{ route('user.rider.jobs') }}">ดูงานทั้งหมด<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg></a>
            </div>
            @include('user.rider.partials.available-jobs')
        </section>
    @endif

    {{-- ── ป้ายแนะนำเครื่องมือ ── --}}
    <x-nova.tools-banner area="rider" />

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

        {{-- ── กราฟรายได้สัปดาห์นี้ ───────────────────────────── --}}
        <section class="nvm-card nvm-box" aria-labelledby="nvm-rd-week-h" data-tour="rider.dashboard.week">
            <div class="nvm-sec-h">
                <div><small class="nvm-latin">This week</small><h2 id="nvm-rd-week-h">รายได้สัปดาห์นี้</h2></div>
                <a href="{{ route('user.rider.earnings', ['period' => 'week']) }}">รายละเอียด<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg></a>
            </div>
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
    </div>
</div>
@endsection

@push('scripts')
    @include('user.rider.partials.scripts')
    <script>
    window.rdDashboard = function (cfg) {
        return {
            availability: cfg.availability,
            consent: !!cfg.consent,
            consentChecked: false,
            busy: false,
            depositPerBill: cfg.depositPerBill,
            topupAmount: '',
            // 🛡️ เงินประกัน: เลือกยอดหักต่อบิล
            async saveDepositPlan() {
                if (this.busy || !this.depositPerBill) { return; }
                this.busy = true;
                const res = await window.rdApi.post(cfg.urls.depositPlan, { per_bill: this.depositPerBill });
                this.busy = false;
                window.rdApi.toast(res.message, res.ok ? 'success' : 'error');
                if (res.ok) { setTimeout(() => window.location.reload(), 600); }
            },
            // 🛡️ เงินประกัน: เติมเองจากยอดในกระเป๋า
            async topUpDeposit() {
                if (this.busy || !this.topupAmount) { return; }
                if (!window.confirm('ย้ายเงิน ฿' + this.topupAmount + ' จากกระเป๋าไปเป็นเงินประกันไรเดอร์?')) { return; }
                this.busy = true;
                const res = await window.rdApi.post(cfg.urls.depositTopUp, { amount: this.topupAmount });
                this.busy = false;
                window.rdApi.toast(res.message, res.ok ? 'success' : 'error');
                if (res.ok) { setTimeout(() => window.location.reload(), 600); }
            },
            // ปิดรับงาน (ทำได้บนเว็บ) — เปิดรับงาน/ส่งตำแหน่งทำในแอปเท่านั้น
            async goOffline() {
                if (this.busy || this.availability !== 'online') { return; }
                this.busy = true;
                const res = await window.rdApi.post(cfg.urls.availability, { availability: 'offline' });
                if (res.ok) {
                    this.availability = (res.data && res.data.availability) ? res.data.availability : 'offline';
                    window.rdApi.toast(res.message || 'ปิดรับงานแล้ว', 'success');
                    setTimeout(() => window.location.reload(), 600);
                    return;
                }
                this.busy = false;
                window.rdApi.toast(res.message, 'error');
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
