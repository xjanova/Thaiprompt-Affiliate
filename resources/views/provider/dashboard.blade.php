{{--
    แดชบอร์ดผู้รับงานช่างและบริการ (provider.dashboard) — หน้าแรกของแผง /provider
    Controller: Provider\DashboardController@index (ส่วนที่เปลี่ยนตลอดวันถามซ้ำที่ provider.live ทุก 30 วินาที)
    ตัวแปร: provider, newBookings, jobs, activeBookings, today, week, month (ProviderIncome::summary),
            completedCount, ratingCount, rating, recentBookings, pageTitle
    ผังหน้า: หน้าปัด (สถานะ · รายได้วันนี้เทียบเป้า · ความพร้อม) → งาน → ตัวเลข → ประวัติ/กราฟ
--}}
@extends('layouts.provider-nova')

@section('title', $pageTitle)

@php
    $ui = \App\Support\RiderWebUi::class;
    $panel = \App\Support\ProviderPanel::class;
    $suspended = $panel::stageOf($provider) === $panel::STAGE_SUSPENDED;
    $photo = $panel::photoUrl($provider);
    $kycOk = (bool) $provider->user?->isKycVerified();
    $kycWait = ! $kycOk && (bool) $provider->user?->isKycPending();
    $trades = $provider->categories;
    $areaText = $provider->service_all_areas ? 'ทุกพื้นที่ใกล้ตัว' : ($provider->areas->isNotEmpty() ? $provider->areas->count().' พื้นที่' : 'ยังไม่เลือก');

    // ไฟความพร้อม: [ไอคอน, ชื่อ, ok|warn|bad, ข้อความ, ลิงก์ไปแก้ (null = ไม่ต้องทำอะไร)]
    $lamps = [
        $suspended ? ['lock', 'บัญชี', 'bad', 'ถูกปิดไว้', route('user.tickets.create')] : ['check', 'บัญชี', 'ok', 'อนุมัติแล้ว', null],
        $kycOk ? ['id', 'ยืนยันตัวตน', 'ok', 'ผ่านแล้ว', null] : ['id', 'ยืนยันตัวตน', 'warn', $kycWait ? 'กำลังตรวจ' : 'ยังไม่ยืนยัน', route('user.kyc.index')],
        $trades->isNotEmpty() ? ['gear', 'งานที่รับ', 'ok', $trades->count().' ประเภท', route('provider.profile.edit').'#trades'] : ['gear', 'งานที่รับ', 'warn', 'ยังไม่เลือก', route('provider.profile.edit').'#trades'],
        ['pin', 'พื้นที่รับงาน', $provider->service_all_areas || $provider->areas->isNotEmpty() ? 'ok' : 'warn', $areaText, route('provider.settings.index')],
        ['clock', 'เวลาทำงาน', $workHours['confirmed'] ? 'ok' : 'warn', $workHours['confirmed'] ? $workHours['summary'] : 'ยังไม่ได้ยืนยัน', route('provider.settings.index').'#hours'],
        ['camera', 'รูปโปรไฟล์', $photo ? 'ok' : 'warn', $photo ? 'มีแล้ว' : 'ยังไม่มี', $photo ? null : route('provider.profile.edit')],
    ];
    $lampsOff = count(array_filter($lamps, fn (array $l) => $l[2] !== 'ok'));

    $answered = (int) $provider->total_accepted + (int) $provider->total_rejected;
    $kpis = [
        ['ค่างานเดือนนี้', 'This month', '฿'.$ui::money($month['total']), 'deco/coins', number_format($month['jobs']).' งาน', route('provider.earnings.index', ['period' => 'month'])],
        ['งานสำเร็จทั้งหมด', 'Completed', number_format($completedCount), 'deco/garland', 'ดูประวัติงาน', route('provider.bookings.index', ['tab' => 'history', 'status' => 'completed'])],
        ['คะแนนจากลูกค้า', 'Rating', $ratingCount > 0 ? number_format($rating, 1) : '—', 'deco/crystal', $ratingCount > 0 ? number_format($ratingCount).' รีวิว' : 'จบงานแรกแล้วลูกค้าให้คะแนนได้', route('provider.stats.index')],
        ['อัตรารับงาน', 'Acceptance', $answered > 0 ? number_format((float) $provider->acceptance_rate, 0).'%' : '—', 'deco/bell', $answered > 0 ? 'ยิ่งสูงยิ่งได้งานก่อน' : 'นับเมื่อมีงานแรกเข้ามา', null],
    ];

    $weekBars = $ui::dailyBars($week['daily'], 'week', $week['from']);
    $cfg = [
        'id' => (int) $provider->id,
        'stage' => $panel::stageOf($provider),
        'today' => ['earnings' => $today['total'], 'jobs' => $today['jobs']],
        'jobIds' => $newBookings->pluck('id')->map(fn ($id) => (int) $id)->all(),
        'time' => now()->format('H:i'),
        'urls' => ['live' => route('provider.live'), 'availability' => route('provider.toggle-availability')],
    ];
@endphp

@section('content')
<div class="nvm-stack nvm-rc" x-data="pvDashboard({{ \Illuminate\Support\Js::from($cfg) }})">
    <section class="nvm-rc-dash" aria-labelledby="pv-dash-h">
        <div class="nvm-rc-dash__me">
            <div class="nvm-rd-who" data-tour="provider.dashboard.profile">
                @if($photo)
                    <img src="{{ $photo }}" alt="รูปโปรไฟล์" class="nvm-rd-avatar" width="64" height="64">
                @else
                    <span class="nvm-rd-avatar nvm-rd-avatar--ph" aria-hidden="true"><svg class="nvm-ico"><use href="#nvm-i-user"/></svg></span>
                @endif
                <div class="nvm-rc-dash__name">
                    <h1 id="pv-dash-h">{{ $provider->display_name ?: $provider->name }}</h1>
                    <p>{{ $trades->isNotEmpty() ? $trades->take(2)->pluck('name')->join(' · ').($trades->count() > 2 ? ' และอีก '.($trades->count() - 2) : '') : 'ยังไม่ได้เลือกงานที่รับ' }}</p>
                </div>
            </div>
            <div x-ref="status" data-tour="provider.dashboard.availability">
                @include('provider.partials.dash-status')
            </div>
            <div class="nvm-rc-dash__acts">
                <a class="nvm-btn nvm-btn--ghost nvm-btn--sm" href="{{ route('provider.earnings.index') }}"><svg class="nvm-ico"><use href="#nvm-i-cash"/></svg>รายได้</a>
                <a class="nvm-btn nvm-btn--ghost nvm-btn--sm" href="{{ route('provider.settings.index') }}"><svg class="nvm-ico"><use href="#nvm-i-gear"/></svg>ตั้งค่ารับงาน</a>
            </div>
        </div>

        {{-- รายได้วันนี้เทียบเป้าที่ตั้งเอง --}}
        <div class="nvm-rc-gauge" data-tour="provider.dashboard.today">
            <svg viewBox="0 0 240 190" aria-hidden="true">
                <path class="trk" pathLength="100" d="M33.4 170 A100 100 0 1 1 206.6 170"/>
                <path class="val" pathLength="100" d="M33.4 170 A100 100 0 1 1 206.6 170" stroke-dasharray="0 100" :stroke-dasharray="needle + ' 100'" x-show="needle > 0"/>
                @for($t = 0; $t <= 20; $t++)
                    <line class="{{ $t % 5 === 0 ? 'big' : '' }}" x1="120" y1="{{ $t % 5 === 0 ? 40 : 36 }}" x2="120" y2="32" transform="rotate({{ -120 + $t * 12 }} 120 120)"/>
                @endfor
                <g class="ndl" style="transform: rotate(-120deg)" :style="'transform: rotate(' + (needle * 2.4 - 120) + 'deg)'"><path d="M117.4 62 L120 44 L122.6 62 Z"/></g>
            </svg>
            <div class="nvm-rc-gauge__txt">
                <small>ค่างานวันนี้</small>
                <b class="nvm-num" x-text="baht(today.earnings)">฿{{ $ui::money($today['total']) }}</b>
                <span>จบแล้ว <span class="nvm-num" x-text="today.jobs">{{ number_format($today['jobs']) }}</span> งาน</span>
            </div>
            <button type="button" class="nvm-rc-goal" x-on:click="goalOpen = !goalOpen" :aria-expanded="goalOpen" aria-controls="pv-goal">
                <span x-text="goalText()">ตั้งเป้ารายได้วันนี้</span><svg class="nvm-ico"><use href="#nvm-i-gear"/></svg>
            </button>
            <form id="pv-goal" class="nvm-rc-goal__box" x-show="goalOpen" x-cloak x-transition.opacity x-on:submit.prevent="setGoal(goalInput)" x-on:click.outside="goalOpen = false" x-on:keydown.escape="goalOpen = false">
                <label for="pv-goal-in">เป้ารายได้ต่อวัน (บาท)</label>
                <div class="nvm-rc-goal__picks">
                    @foreach([500, 1000, 1500, 2000] as $pick)
                        <button type="button" x-on:click="setGoal({{ $pick }})" :class="goal === {{ $pick }} ? 'is-on' : ''">{{ number_format($pick) }}</button>
                    @endforeach
                </div>
                <div class="nvm-rc-goal__row">
                    <input id="pv-goal-in" class="nvm-input" type="number" inputmode="numeric" min="50" max="100000" step="1" x-model="goalInput" placeholder="กำหนดเอง">
                    <button type="submit" class="nvm-btn nvm-btn--gold nvm-btn--sm">ตั้งเป้า</button>
                </div>
                <small>เป้านี้จำไว้ในเครื่องนี้เท่านั้น</small>
            </form>
        </div>

        <div class="nvm-rc-lamps" data-tour="provider.dashboard.lamps">
            <p class="nvm-rc-lamps__h">{{ $lampsOff === 0 ? 'พร้อมรับงานทุกข้อ' : 'ต้องดูแลอีก '.$lampsOff.' ข้อ' }}</p>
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

    @if($suspended)
        <section class="nvm-card nvm-alert nvm-alert--bad" role="alert">
            <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-lock"/></svg></span>
            <div class="nvm-alert__txt"><b>บัญชีรับงานถูกปิดไว้</b><p>ยังดูงานและรายได้เก่าได้ แต่รับงานใหม่ไม่ได้จนกว่าทีมงานจะเปิดให้</p></div>
            <a class="nvm-btn nvm-btn--line nvm-btn--sm" href="{{ route('user.tickets.create') }}">ติดต่อทีมงาน</a>
        </section>
    @endif

    <div class="nvm-rc-live" data-tour="provider.dashboard.jobs">
        <div x-ref="jobs" :class="loading ? 'is-loading' : ''">
            @include('provider.partials.dash-jobs')
        </div>
        <p class="nvm-rc-live__at" aria-live="off">
            <span x-text="offlineNet ? 'เชื่อมต่อไม่ได้ จะลองใหม่ให้เอง' : 'อัปเดตเองทุก 30 วินาที ล่าสุด ' + time + ' น.'">อัปเดตเองทุก 30 วินาที</span>
            <button type="button" x-on:click="refresh(true)" :disabled="loading">อัปเดตตอนนี้</button>
        </p>
    </div>

    <section class="nvm-kpis" aria-label="สรุปผลงาน" data-tour="provider.dashboard.kpis">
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

    <x-nova.learn-banner :user="$provider->user" />

    <div class="nvm-split">
        <section class="nvm-card nvm-box" aria-labelledby="pv-recent-h" data-tour="provider.dashboard.recent">
            <div class="nvm-sec-h">
                <div><small class="nvm-latin">Recent jobs</small><h2 id="pv-recent-h">งานล่าสุด</h2></div>
                <a href="{{ route('provider.bookings.index', ['tab' => 'history']) }}">ประวัติทั้งหมด<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg></a>
            </div>
            @if($recentBookings->isEmpty())
                <div class="nvm-empty">
                    <img src="{{ asset('images/nova/deco/scroll.webp') }}" alt="" width="86" height="86" loading="lazy">
                    <b>ยังไม่มีประวัติงาน</b>
                    งานที่จบแล้วหรือถูกยกเลิกจะแสดงที่นี่
                </div>
            @else
                <div class="nvm-txs nvm-tks">
                    @foreach($recentBookings as $booking)
                        @include('provider.partials.job-row', ['booking' => $booking])
                    @endforeach
                </div>
            @endif
        </section>

        <section class="nvm-card nvm-box" aria-labelledby="pv-week-h" data-tour="provider.dashboard.week">
            <div class="nvm-sec-h">
                <div><small class="nvm-latin">This week</small><h2 id="pv-week-h">ค่างานสัปดาห์นี้</h2></div>
                <a href="{{ route('provider.earnings.index', ['period' => 'week']) }}">รายละเอียด<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg></a>
            </div>
            <p class="nvm-chart__sum"><b class="nvm-num">฿{{ $ui::money($week['total']) }}</b><span>จาก {{ number_format($week['jobs']) }} งาน</span></p>
            <div class="nvm-bars" role="img" aria-label="กราฟค่างานรายวันของสัปดาห์นี้">
                @foreach($weekBars as $i => $bar)
                    <div class="nvm-bar {{ $bar['is_today'] ? 'is-now' : '' }}" style="--h: {{ $bar['pct'] }}%; --d: {{ $i * 45 }}ms" title="{{ $bar['sub'] }}: ฿{{ $ui::money($bar['earnings']) }} ({{ $bar['jobs'] }} งาน)">
                        <em class="nvm-num">฿{{ $ui::money($bar['earnings']) }}</em><i></i><span>{{ $bar['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </section>
    </div>

    <x-nova.tools-banner area="provider" />
</div>
@include('provider.partials.reject-modal')
@endsection

@push('scripts')
    @include('user.rider.partials.scripts')
    @include('provider.partials.scripts')
    <script>
    window.pvDashboard = function (cfg) {
        var GOAL_KEY = 'tp_provider_goal_' + cfg.id;

        return {
            busy: false, loading: false, offlineNet: false, timer: null, signature: '',
            today: cfg.today, jobIds: cfg.jobIds, time: cfg.time,
            goal: 1000, goalInput: '', goalOpen: false, needle: 0,

            init() {
                var saved = 0;
                try { saved = parseInt(localStorage.getItem(GOAL_KEY), 10) || 0; } catch (e) {}
                if (saved >= 50 && saved <= 100000) { this.goal = saved; }
                requestAnimationFrame(() => requestAnimationFrame(() => this.sweep()));
                this.timer = setInterval(() => { if (!document.hidden) { this.refresh(false); } }, 30000);
                this.onShow = () => { if (!document.hidden) { this.refresh(false); } };
                document.addEventListener('visibilitychange', this.onShow);
            },
            destroy() {
                clearInterval(this.timer);
                document.removeEventListener('visibilitychange', this.onShow);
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
                if (!(n >= 50 && n <= 100000)) { window.rdApi.toast('ตั้งเป้าได้ตั้งแต่ 50 ถึง 100,000 บาท', 'error'); return; }
                this.goal = n; this.goalInput = ''; this.goalOpen = false;
                try { localStorage.setItem(GOAL_KEY, String(n)); } catch (e) {}
                this.sweep();
            },

            // ตำแหน่งตอนกดเปิด ใช้หางานใกล้ตัว — ไม่อนุญาตหรือช้าเกินไปก็เปิดรับงานได้ตามพื้นที่ที่เลือกไว้
            locate() {
                return new Promise(function (resolve) {
                    if (!navigator.geolocation || !window.isSecureContext) { resolve(null); return; }
                    var guard = setTimeout(function () { resolve(null); }, 9000);
                    navigator.geolocation.getCurrentPosition(
                        function (p) { clearTimeout(guard); resolve({ latitude: p.coords.latitude, longitude: p.coords.longitude }); },
                        function () { clearTimeout(guard); resolve(null); },
                        { enableHighAccuracy: false, timeout: 8000, maximumAge: 300000 }
                    );
                });
            },
            async setOnline(online) {
                if (this.busy) { return; }
                this.busy = true;
                var spot = online ? await this.locate() : null;
                var res = await window.rdApi.post(cfg.urls.availability, Object.assign({ online: online }, spot || {}));
                this.busy = false;
                window.rdApi.toast(res.message, res.ok ? 'success' : 'error');
                if (document.activeElement) { document.activeElement.blur(); }
                this.refresh(false);
            },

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
                if (d.stage !== cfg.stage) { clearInterval(this.timer); window.location.reload(); return; }
                this.time = d.time;
                this.today = d.today;
                this.sweep();

                var fresh = d.job_ids.filter((id) => this.jobIds.indexOf(id) === -1).length;
                this.jobIds = d.job_ids;
                // กำลังใช้คีย์บอร์ดอยู่ในส่วนนี้ → รอรอบหน้า ไม่ให้ปุ่มที่กำลังจะกดหายไป
                var typing = !manual && (this.$refs.jobs.contains(document.activeElement) || this.$refs.status.contains(document.activeElement));
                if (d.html && !typing) {
                    this.$refs.status.innerHTML = d.html.status;
                    this.$refs.jobs.innerHTML = d.html.jobs;
                    this.signature = d.signature;
                }
                if (fresh > 0) { window.rdApi.toast('มีงานใหม่ ' + fresh + ' งาน รอคุณตอบ', 'success'); }
                else if (manual) { window.rdApi.toast('ข้อมูลล่าสุดแล้ว', 'success'); }
            }
        };
    };
    </script>
@endpush
