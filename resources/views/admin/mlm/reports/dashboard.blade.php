{{--
    แดชบอร์ดสายงาน (แอดมิน) — Admin\MlmReportController::dashboard → MlmAdminOverviewService::dashboard()

    ดีไซน์ตามหน้าผังของสมาชิก (บอสเลือก 2026-12-17, docs/design/member-trees/) ในธีม V4 นวลทองคำ:
      ระดับสมาชิก (ผู้บริโภค → นักธุรกิจ · คีย์แมน / CEO ที่แอดมินแต่งตั้ง)
      การแบ่งค่า GP + ผู้รับ
      แท็บสองผังแยกกัน: ผังผู้บริโภค (PV · สีเขียว) / ผังผู้บริหาร (GP · มงกุฎม่วง) + ตัวสำรวจผังผู้บริหารทั้งระบบ

    (2026-12-18) เอาออก: ตัวกรองแผน MLM (ระบบใช้แผนเดียว) · ลิงก์ /mlm-documentation.html (ไม่มีไฟล์ = 404)
                 · การ์ด "รายได้รวม" ที่รวมเงินทุกแหล่งปนกัน · ปุ่มแผน MLM · Binary (ปิดใช้ในระบบแล้ว แสดงเฉพาะเมื่อเปิด)

    ตัวแปร: $monthStart, $config, $tiers, $appointees, $gp, $consumer, $management, $checklist, $maxLevels
--}}
@extends('layouts.admin-v4')

@section('title', 'แดชบอร์ดสายงาน')

@php
    $baht = fn ($v) => '฿'.number_format((float) $v, 2);
    $num = fn ($v) => number_format((int) $v);
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.').'%';
    $initial = fn (?string $name) => mb_strtoupper(mb_substr(trim((string) $name) ?: '?', 0, 1));
    $monthTh = $monthStart->copy()->locale('th')->translatedFormat('F Y');

    $statusTh = ['active' => 'ใช้งาน', 'inactive' => 'ไม่ใช้งาน', 'suspended' => 'ระงับ'];

    $ceo = $appointees['ceo'];
    $keymen = $appointees['keymen'];
    $roles = $gp['roles'];

    // สัดส่วนแบ่ง GP (สีเดียวกับหน้าผังผู้บริหารของสมาชิก)
    $split = [
        ['platform', 'แพลตฟอร์ม', (float) $config['platform_percent'], '#3b6ea5', 'fa-building-columns', 'แพลตฟอร์มเก็บ'],
        ['ceo', 'CEO', (float) $config['ceo_percent'], '#14b8a6', 'fa-star',
            $ceo ? (($ceo['name'] ?? 'ไอดี #'.$ceo['id']).(! $ceo['usable'] ? ' ('.$ceo['problem'].' → กระเป๋ากลาง)' : '')) : 'ยังไม่ได้ตั้ง → กระเป๋ากลาง'],
        ['keyman', 'คีย์แมน (โบนัสผู้บริหาร)', (float) $config['keymen_percent'], '#8a6cff', 'fa-user-tie',
            count($keymen) ? count($keymen).' คน · คนละ '.$pct($appointees['keymen_each_percent']) : 'ยังไม่ได้ตั้ง → กระเป๋ากลาง'],
        ['management', 'ค่าบริหารสายงาน', (float) $config['management_percent'], '#d4a64a', 'fa-crown',
            $tiers['business'] > 0 ? 'นักธุรกิจ '.$num($tiers['business']).' คน · '.$maxLevels.' ชั้น' : 'ยังไม่มีนักธุรกิจ → กระเป๋ากลาง'],
    ];

    $todo = collect($checklist)->whereIn('state', ['warn', 'bad'])->count();
    $stateIcon = ['ok' => 'fa-circle-check', 'warn' => 'fa-triangle-exclamation', 'bad' => 'fa-circle-xmark'];

    $c = $consumer;
    $mg = $management;
@endphp

@push('styles')
@include('admin.mlm.partials.styles')
@endpush

@section('content')
<div class="mld">

    {{-- ================= หัวหน้า ================= --}}
    <header class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · แดชบอร์ด</div>
            <h1 class="mld-title">แดชบอร์ดสายงาน 💎</h1>
            <p class="mld-sub">
                สองผังแยกกันชัดเจน — <b>ผังผู้บริโภค (PV)</b> สมาชิกทุกคน รับคอมจากคะแนน PV {{ count($c['rates']) ?: 5 }} ชั้น ·
                <b>ผังผู้บริหาร (GP)</b> เฉพาะนักธุรกิจ รับค่าบริหารสายงานจากค่า GP {{ $maxLevels }} ชั้น ·
                <b>CEO และคีย์แมน</b> เป็นตำแหน่งที่แอดมินแต่งตั้ง ไม่อยู่ในผังไหน
            </p>
        </div>
        <div class="mld-actions">
            <a href="{{ route('admin.pricing.gp-split') }}" class="tp-btn tp-btn-primary"><i class="fas fa-user-tie"></i> ตั้ง CEO · คีย์แมน · แบ่ง GP</a>
            <a href="{{ route('admin.mlm.settings.index') }}" class="tp-btn"><i class="fas fa-gear"></i> ตั้งค่าคอม PV</a>
            <a href="{{ route('admin.mlm.reports.export-members') }}" class="tp-btn"><i class="fas fa-file-csv"></i> Export สมาชิก</a>
            <a href="{{ route('admin.mlm.reports.export-commissions') }}" class="tp-btn"><i class="fas fa-file-csv"></i> Export คอม PV</a>
        </div>
    </header>

    {{-- ================= ความพร้อมของระบบแบ่งเงิน ================= --}}
    <section class="tp-card" aria-labelledby="mld-check-h">
        <div class="mld-h">
            <span id="mld-check-h"><i class="fas fa-list-check"></i> ความพร้อมของระบบแบ่งเงิน</span>
            @if($todo > 0)
                <span class="tp-pill mld-pill-warn">ต้องดูอีก {{ $todo }} รายการ</span>
            @else
                <span class="tp-pill mld-pill-ok">ตั้งค่าครบแล้ว</span>
            @endif
        </div>
        <ul class="mld-check__list">
            @foreach($checklist as $item)
                <li class="is-{{ $item['state'] }}">
                    <i class="fas {{ $stateIcon[$item['state']] }}" aria-hidden="true"></i>
                    <div class="mld-check__txt">
                        <b>{{ $item['title'] }}</b>
                        <span>{{ $item['detail'] }}</span>
                    </div>
                    @if($item['route'] && $item['state'] !== 'ok')
                        <a class="mld-check__go" href="{{ route($item['route']) }}">ไปตั้ง <i class="fas fa-arrow-right"></i></a>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>

    {{-- ================= ระดับสมาชิก ================= --}}
    <section aria-labelledby="mld-tier-h">
        <div class="mld-h">
            <span id="mld-tier-h"><i class="fas fa-layer-group"></i> ระดับสมาชิก</span>
            <small>ผู้บริโภค → นักธุรกิจ (ประเภทสมาชิก) · คีย์แมน / CEO (แอดมินแต่งตั้ง)</small>
        </div>
        <div class="mld-tiers">
            <a href="{{ route('admin.mlm.members.index', ['member_type' => 'consumer']) }}" class="tp-card tp-card-hover mld-tier mld-tier--pv">
                <span class="mld-tier__ic"><i class="fas fa-bag-shopping"></i></span>
                <span class="mld-tier__lbl">ผู้บริโภค</span>
                <b class="mld-tier__n tp-num">{{ $num($tiers['consumer']) }}</b>
                <span class="mld-tier__desc">อยู่ผังผู้บริโภค (PV) อย่างเดียว · รับคอมจาก PV</span>
            </a>
            <a href="{{ route('admin.mlm.members.index', ['member_type' => 'business']) }}" class="tp-card tp-card-hover mld-tier mld-tier--mg">
                <span class="mld-tier__ic"><i class="fas fa-crown"></i></span>
                <span class="mld-tier__lbl">นักธุรกิจ</span>
                <b class="mld-tier__n tp-num">{{ $num($tiers['business']) }}</b>
                <span class="mld-tier__desc">
                    อยู่ทั้งสองผัง · รับค่าบริหารสายงาน GP {{ $maxLevels }} ชั้น
                    @if($tiers['business_new_month'] > 0) · +{{ $num($tiers['business_new_month']) }} เดือนนี้ @endif
                </span>
            </a>
            <a href="{{ route('admin.pricing.gp-split') }}" class="tp-card tp-card-hover mld-tier mld-tier--km">
                <span class="tp-pill tp-pill-soft mld-tier__tag">แอดมินแต่งตั้ง</span>
                <span class="mld-tier__ic"><i class="fas fa-user-tie"></i></span>
                <span class="mld-tier__lbl">คีย์แมน (โบนัสผู้บริหาร)</span>
                <b class="mld-tier__n tp-num">{{ $num(count($keymen)) }}</b>
                <span class="mld-tier__desc">
                    @if(count($keymen))
                        แบ่ง {{ $pct($appointees['keymen_percent']) }} ของ GP เท่ากัน · คนละ {{ $pct($appointees['keymen_each_percent']) }}
                    @else
                        ยังไม่ได้ตั้ง — ส่วน {{ $pct($appointees['keymen_percent']) }} เข้ากระเป๋ากลาง
                    @endif
                </span>
            </a>
            <a href="{{ route('admin.pricing.gp-split') }}" class="tp-card tp-card-hover mld-tier mld-tier--ceo">
                <span class="tp-pill tp-pill-soft mld-tier__tag">แอดมินแต่งตั้ง</span>
                <span class="mld-tier__ic"><i class="fas fa-star"></i></span>
                <span class="mld-tier__lbl">CEO</span>
                <b class="mld-tier__n is-text">{{ $ceo ? ($ceo['name'] ?? 'ไอดี #'.$ceo['id']) : 'ยังไม่ได้ตั้ง' }}</b>
                <span class="mld-tier__desc">
                    @if($ceo)
                        รับ {{ $pct($appointees['ceo_percent']) }} ของ GP
                        @if(! $ceo['usable']) · <span style="color:var(--mld-bad);">{{ $ceo['problem'] }}</span> @endif
                    @else
                        ส่วน {{ $pct($appointees['ceo_percent']) }} ของ GP เข้ากระเป๋ากลาง
                    @endif
                </span>
            </a>
        </div>
        <div class="mld-strip" aria-label="สถานะสมาชิก">
            <span><i class="mld-dot" style="background:var(--mld-ok)"></i>ใช้งาน <b>{{ $num($tiers['status']['active']) }}</b></span>
            <span><i class="mld-dot" style="background:var(--ink2)"></i>ไม่ใช้งาน <b>{{ $num($tiers['status']['inactive']) }}</b></span>
            <span><i class="mld-dot" style="background:var(--mld-bad)"></i>ระงับ <b>{{ $num($tiers['status']['suspended']) }}</b></span>
            <span>สมัครวันนี้ <b>{{ $num($tiers['new_today']) }}</b></span>
            <span>สมัครเดือนนี้ <b>{{ $num($tiers['new_month']) }}</b></span>
            <span>รวมทั้งหมด <b>{{ $num($tiers['total']) }}</b> คน</span>
        </div>
    </section>

    {{-- ================= การแบ่งค่า GP + ผู้รับ ================= --}}
    <section class="tp-card" aria-labelledby="mld-gp-h">
        <div class="mld-h">
            <span id="mld-gp-h"><i class="fas fa-chart-pie"></i> การแบ่งค่า GP และผู้รับ</span>
            <a href="{{ route('admin.pricing.gp-split') }}" class="tp-btn tp-btn-sm"><i class="fas fa-pen"></i> แก้สัดส่วน / ตั้งผู้รับ</a>
        </div>
        <p class="mld-muted">
            ค่า GP 100% ของออเดอร์ที่ส่งสำเร็จ (ร้านจ่าย อยู่ในราคาสินค้า) แบ่งตามสัดส่วนนี้ · ส่วนที่ไม่มีผู้รับเข้ากระเป๋ากลางของแพลตฟอร์ม
            @unless($gp['enabled']) · <b style="color:var(--mld-warn);">ตอนนี้ปิดการแบ่งอยู่</b> @endunless
        </p>

        <div class="mld-split" role="img" aria-label="สัดส่วนแบ่งค่า GP">
            @foreach($split as [$key, $label, $p, $color])
                @if($p > 0)
                    <span style="--w: {{ $p }}; background: {{ $color }};">{{ $pct($p) }}</span>{{-- ความกว้าง/สีมาจากค่าตั้งจริง --}}
                @endif
            @endforeach
        </div>

        <div class="mld-gp">
            <div class="mld-scroll">
                <table class="mld-table">
                    <thead>
                        <tr><th>ส่วนแบ่ง</th><th>ผู้รับ</th><th class="r">เดือนนี้</th><th class="r">สะสม</th></tr>
                    </thead>
                    <tbody>
                        @foreach($split as [$key, $label, $p, $color, $icon, $who])
                            <tr>
                                <td><i class="mld-dot" style="background: {{ $color }}"></i><b>{{ $label }}</b> <span class="tp-num">{{ $pct($p) }}</span></td>
                                <td>{{ $who }}</td>
                                <td class="r">{{ $baht($roles[$key]['month']) }}</td>
                                <td class="r">{{ $baht($roles[$key]['all']) }}</td>
                            </tr>
                        @endforeach
                        <tr>
                            <td><i class="mld-dot" style="background: var(--ink2)"></i><b>กระเป๋ากลาง</b><small>ส่วนที่ไม่มีผู้รับ</small></td>
                            <td>ยอดคงเหลือ <b class="tp-num">{{ $baht($gp['central_balance']) }}</b></td>
                            <td class="r">{{ $baht($roles['central']['month']) }}</td>
                            <td class="r">{{ $baht($roles['central']['all']) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="mld-people">
                <p class="mld-sublbl">CEO</p>
                @if($ceo)
                    <div class="mld-person {{ ! $ceo['usable'] ? 'is-bad' : '' }}" style="--ac:#14b8a6">
                        <span class="mld-av">{{ $initial($ceo['name']) }}</span>
                        <div class="mld-person__txt">
                            <b>{{ $ceo['name'] ?? 'ไม่พบผู้ใช้' }}</b>
                            <small>ไอดี #{{ $ceo['id'] }}{{ $ceo['member_code'] ? ' · '.$ceo['member_code'] : '' }}{{ $ceo['email'] ? ' · '.$ceo['email'] : '' }}{{ $ceo['problem'] && ! $ceo['missing'] ? ' · '.$ceo['problem'] : '' }}</small>
                        </div>
                        <div class="mld-person__amt">{{ $baht($ceo['received_month']) }}<small>สะสม {{ $baht($ceo['received_all']) }}</small></div>
                    </div>
                @else
                    <p class="mld-empty">ยังไม่ได้ตั้ง CEO</p>
                @endif

                <p class="mld-sublbl">คีย์แมน ({{ count($keymen) }} คน)</p>
                @forelse($keymen as $k)
                    <div class="mld-person {{ ! $k['usable'] ? 'is-bad' : '' }}" style="--ac:#8a6cff">
                        <span class="mld-av">{{ $initial($k['name']) }}</span>
                        <div class="mld-person__txt">
                            <b>{{ $k['name'] ?? 'ไม่พบผู้ใช้' }}</b>
                            <small>ไอดี #{{ $k['id'] }}{{ $k['member_code'] ? ' · '.$k['member_code'] : '' }}{{ $k['problem'] && ! $k['missing'] ? ' · '.$k['problem'] : '' }}</small>
                        </div>
                        <div class="mld-person__amt">{{ $baht($k['received_month']) }}<small>สะสม {{ $baht($k['received_all']) }}</small></div>
                    </div>
                @empty
                    <p class="mld-empty">ยังไม่ได้ตั้งคีย์แมน</p>
                @endforelse
                <p class="mld-muted">ยอดด้านขวา = เดือนนี้ / สะสม (เฉพาะที่โอนแล้ว ไม่รวมที่ดึงคืนจากการคืนเงิน)</p>
            </div>
        </div>
    </section>

    {{-- ================= สองผัง ================= --}}
    <section x-data="mldTabs()" aria-label="ผังสายงาน">
        <div class="mld-switch" role="tablist" aria-label="สลับผัง">
            <button type="button" role="tab" class="is-pv" :class="{ 'is-on': tab === 'pv' }" :aria-selected="tab === 'pv'" @click="go('pv')">
                <i class="fas fa-bag-shopping"></i>
                <span>ผังผู้บริโภค (PV)<small>คอมจากคะแนน PV · สมาชิกทุกคน</small></span>
            </button>
            <button type="button" role="tab" class="is-mg" :class="{ 'is-on': tab === 'mg' }" :aria-selected="tab === 'mg'" @click="go('mg')">
                <i class="fas fa-crown"></i>
                <span>ผังผู้บริหาร (GP)<small>ค่าบริหารสายงาน · เฉพาะนักธุรกิจ</small></span>
            </button>
        </div>

        {{-- ---------- ผังผู้บริโภค (PV) ---------- --}}
        <div x-show="tab === 'pv'" role="tabpanel" aria-label="ผังผู้บริโภค (PV)">
            <p class="mld-note" role="note">
                <i class="fas fa-circle-info"></i>
                <span><b>ผังผู้บริโภค (PV)</b> คิดจากคะแนน PV ของการซื้อสินค้าในทีม {{ count($c['rates']) ?: 5 }} ชั้น ตามผู้แนะนำ</span>
                <span class="y"><i class="fas fa-check"></i> นับสมาชิกทุกคน</span>
                <span class="n"><i class="fas fa-xmark"></i> ไม่นับค่า GP</span>
            </p>

            <div class="mld-panel mld-tree-pv">
                <div class="mld-kpis">
                    <div class="tp-card mld-kpi">
                        <span class="mld-kpi__ic"><i class="fas fa-users"></i></span>
                        <div><div class="mld-kpi__lbl">สมาชิกในผัง</div><div class="mld-kpi__val">{{ $num($c['members']) }}</div><div class="mld-kpi__sub">รากของผัง {{ $num($c['roots']) }} คน</div></div>
                    </div>
                    <div class="tp-card mld-kpi">
                        <span class="mld-kpi__ic"><i class="fas fa-gem"></i></span>
                        <div><div class="mld-kpi__lbl">PV ทั้งระบบเดือนนี้</div><div class="mld-kpi__val">{{ number_format($c['pv_month'], 0) }}</div><div class="mld-kpi__sub">มีคนซื้อ {{ $num($c['buyers_month']) }} คน</div></div>
                    </div>
                    <div class="tp-card mld-kpi">
                        <span class="mld-kpi__ic"><i class="fas fa-shield-heart"></i></span>
                        <div>
                            <div class="mld-kpi__lbl">รักษายอดแล้วเดือนนี้</div>
                            @if($c['retention']['enabled'])
                                <div class="mld-kpi__val">{{ $num($c['retained_month']) }}</div>
                                <div class="mld-kpi__sub">เป้า {{ number_format($c['retention']['required_pv'], 0) }} PV/เดือน · ผ่อนผัน {{ $c['retention']['grace_days'] }} วัน</div>
                            @else
                                <div class="mld-kpi__val" style="font-size:16px;">ปิดการรักษายอด</div>
                                <div class="mld-kpi__sub">สมาชิกที่ใช้งานรับคอมได้ทุกคน</div>
                            @endif
                        </div>
                    </div>
                    <div class="tp-card mld-kpi">
                        <span class="mld-kpi__ic"><i class="fas fa-coins"></i></span>
                        <div><div class="mld-kpi__lbl">คอม PV เดือนนี้</div><div class="mld-kpi__val">{{ $baht($c['commission_month']) }}</div><div class="mld-kpi__sub">ตั้งแต่ 1 {{ $monthTh }}</div></div>
                    </div>
                </div>

                <div class="mld-cols">
                    <div class="mld-col">
                        <section class="tp-card" aria-labelledby="mld-pvr-h">
                            <div class="mld-h"><span id="mld-pvr-h"><i class="fas fa-percent"></i> อัตราคอม PV</span><small>ต่อชั้นของผังผู้บริโภค</small></div>
                            @if($c['rates'] === [])
                                <p class="mld-empty">ยังไม่ได้ตั้งอัตรารายชั้น</p>
                            @else
                                <ul class="mld-rows">
                                    @foreach($c['rates'] as $r)
                                        <li><span>ชั้น {{ $r['level'] }}</span><span class="amt">{{ $pct($r['percentage']) }}</span></li>
                                    @endforeach
                                </ul>
                            @endif
                            <div class="mld-chips" aria-label="ระบบคอมที่เปิดอยู่">
                                <span class="tp-pill {{ $c['engines']['unilevel'] ? 'mld-chip-on' : 'mld-chip-off' }}"><i class="fas {{ $c['engines']['unilevel'] ? 'fa-check' : 'fa-xmark' }}"></i> คอมรายชั้น (Unilevel)</span>
                                <span class="tp-pill {{ $c['engines']['pool'] ? 'mld-chip-on' : 'mld-chip-off' }}"><i class="fas {{ $c['engines']['pool'] ? 'fa-check' : 'fa-xmark' }}"></i> โบนัสกองกลาง (Pool)</span>
                                @if($c['engines']['binary'])
                                    <span class="tp-pill mld-chip-on"><i class="fas fa-check"></i> Binary</span>
                                @endif
                            </div>
                            <a href="{{ route('admin.mlm.settings.index') }}" class="mld-link" style="margin-top:8px;">ตั้งค่าคอม PV <i class="fas fa-arrow-right"></i></a>
                        </section>
                    </div>

                    <div class="mld-col">
                        <section class="tp-card" aria-labelledby="mld-pvs-h">
                            <div class="mld-h"><span id="mld-pvs-h"><i class="fas fa-wallet"></i> สถานะคอม PV</span><a href="{{ route('admin.mlm.commissions.index') }}" class="mld-link">จัดการคอมมิชชั่น <i class="fas fa-arrow-right"></i></a></div>
                            <ul class="mld-rows">
                                <li><a class="mld-link" href="{{ route('admin.mlm.commissions.index', ['status' => 'pending']) }}"><i class="fas fa-clock" style="color:var(--mld-warn)"></i> รออนุมัติ</a><span class="amt">{{ $baht($c['commission']['pending']['amount']) }}<small>{{ $num($c['commission']['pending']['count']) }} รายการ</small></span></li>
                                <li><a class="mld-link" href="{{ route('admin.mlm.commissions.index', ['status' => 'approved']) }}"><i class="fas fa-circle-check" style="color:var(--mld-ok)"></i> อนุมัติแล้ว รอจ่าย</a><span class="amt">{{ $baht($c['commission']['approved']['amount']) }}<small>{{ $num($c['commission']['approved']['count']) }} รายการ</small></span></li>
                                <li><span><i class="fas fa-check-double" style="color:var(--accent2)"></i> จ่ายแล้วทั้งหมด</span><span class="amt">{{ $baht($c['commission']['paid']['amount']) }}<small>{{ $num($c['commission']['paid']['count']) }} รายการ</small></span></li>
                                <li><span><i class="fas fa-calendar-check" style="color:var(--mld-pv)"></i> จ่ายเดือนนี้</span><span class="amt">{{ $baht($c['commission']['paid_month']) }}</span></li>
                            </ul>
                        </section>

                        <section class="tp-card" aria-labelledby="mld-pvt-h">
                            <div class="mld-h"><span id="mld-pvt-h"><i class="fas fa-tags"></i> คอมเดือนนี้แยกประเภท</span></div>
                            @if($c['by_type_month'] === [])
                                <p class="mld-empty">ยังไม่มีคอม PV เกิดขึ้นเดือนนี้</p>
                            @else
                                <ul class="mld-rows">
                                    @foreach($c['by_type_month'] as $t)
                                        <li><span>{{ $t['label'] }}</span><span class="amt">{{ $baht($t['amount']) }}<small>{{ $num($t['count']) }} รายการ</small></span></li>
                                    @endforeach
                                </ul>
                            @endif
                        </section>
                    </div>

                    <div class="mld-col mld-wide">
                        <section class="tp-card" aria-labelledby="mld-pvtop-h">
                            <div class="mld-h"><span id="mld-pvtop-h"><i class="fas fa-ranking-star"></i> ลูกทีมตรงมากที่สุด</span><small>ชั้น 1 ในผังผู้บริโภค</small></div>
                            @if($c['top_sponsors'] === [])
                                <p class="mld-empty">ยังไม่มีการต่อสาย</p>
                            @else
                                <div class="mld-people">
                                    @foreach($c['top_sponsors'] as $t)
                                        <a href="{{ route('admin.mlm.members.show', $t['id']) }}" class="mld-person" style="--ac: var(--mld-pv); text-decoration:none; color:inherit;">
                                            <span class="mld-av">{{ $initial($t['name']) }}</span>
                                            <div class="mld-person__txt">
                                                <b>{{ $t['name'] }} @if($t['business'])<i class="fas fa-crown" style="color:var(--accent1)" title="นักธุรกิจ"></i>@endif</b>
                                                <small>{{ $t['code'] }}</small>
                                            </div>
                                            <div class="mld-person__amt">{{ $num($t['children']) }}<small>คน</small></div>
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                            <a href="{{ route('admin.mlm.genealogy.index') }}" class="tp-btn tp-btn-sm" style="margin-top:12px; width:100%; min-height:44px;"><i class="fas fa-diagram-project"></i> เปิดผังผู้บริโภค (รายคน)</a>
                        </section>
                    </div>
                </div>
            </div>
        </div>

        {{-- ---------- ผังผู้บริหาร (GP) ---------- --}}
        <div x-show="tab === 'mg'" x-cloak role="tabpanel" aria-label="ผังผู้บริหาร (GP)">
            <p class="mld-note" role="note">
                <i class="fas fa-circle-info"></i>
                <span><b>ผังผู้บริหาร</b> คิดจากค่า GP ของออเดอร์ที่ส่งสำเร็จ ลึก {{ $maxLevels }} ชั้น ไล่ตามแม่ในผังผู้บริหาร</span>
                <span class="y"><i class="fas fa-check"></i> นับเฉพาะนักธุรกิจ</span>
                <span class="n"><i class="fas fa-xmark"></i> ไม่นับคะแนน PV · ไม่ต้องรักษายอด</span>
            </p>

            <div class="mld-panel mld-tree-mg">
                <div class="mld-kpis">
                    <div class="tp-card mld-kpi">
                        <span class="mld-kpi__ic"><i class="fas fa-crown"></i></span>
                        <div><div class="mld-kpi__lbl">นักธุรกิจในผัง</div><div class="mld-kpi__val">{{ $num($mg['business']) }}</div><div class="mld-kpi__sub">+{{ $num($tiers['business_new_month']) }} เดือนนี้</div></div>
                    </div>
                    <div class="tp-card mld-kpi">
                        <span class="mld-kpi__ic"><i class="fas fa-sitemap"></i></span>
                        <div>
                            <div class="mld-kpi__lbl">บนสุดของผัง</div><div class="mld-kpi__val">{{ $num($mg['tops']) }} <span style="font-size:13px;">คน</span></div>
                            <div class="mld-kpi__sub">{{ $mg['root'] ? 'รากกลาง: '.$mg['root']['name'] : 'ยังไม่ได้ตั้งรากกลาง' }}</div>
                        </div>
                    </div>
                    <div class="tp-card mld-kpi">
                        <span class="mld-kpi__ic"><i class="fas fa-hand-holding-dollar"></i></span>
                        <div><div class="mld-kpi__lbl">ค่าบริหารจ่ายเดือนนี้</div><div class="mld-kpi__val">{{ $baht($mg['paid_month']) }}</div><div class="mld-kpi__sub">ให้นักธุรกิจ {{ $num($mg['earners_month']) }} คน</div></div>
                    </div>
                    <div class="tp-card mld-kpi">
                        <span class="mld-kpi__ic"><i class="fas fa-piggy-bank"></i></span>
                        <div><div class="mld-kpi__lbl">เข้ากระเป๋ากลางเดือนนี้</div><div class="mld-kpi__val">{{ $baht($roles['central']['month']) }}</div><div class="mld-kpi__sub">ชั้นที่ไม่มีนักธุรกิจ + ผู้รับที่ยังไม่ได้ตั้ง</div></div>
                    </div>
                </div>

                <div class="mld-cols">
                    <div class="mld-col">
                        <section class="tp-card" aria-labelledby="mld-mgr-h">
                            <div class="mld-h"><span id="mld-mgr-h"><i class="fas fa-award"></i> อัตราค่าบริหาร</span><small>% ของก้อน {{ $pct($config['management_percent']) }}</small></div>
                            @if($mg['levels_set'] === 0)
                                <p class="mld-empty">ยังไม่ได้ตั้งอัตรารายชั้น</p>
                            @else
                                <ul class="mld-rows">
                                    @foreach($mg['levels'] as $lv)
                                        @continue($lv['share'] <= 0)
                                        <li><span>ชั้น {{ $lv['level'] }}</span><span class="amt">{{ $pct($lv['share']) }}<small>= {{ $pct($lv['gp_percent']) }} ของ GP</small></span></li>
                                    @endforeach
                                </ul>
                            @endif
                            <a href="{{ route('admin.pricing.gp-split') }}" class="mld-link" style="margin-top:8px;">แก้อัตรารายชั้น <i class="fas fa-arrow-right"></i></a>
                        </section>
                    </div>

                    <div class="mld-col">
                        <section class="tp-card" aria-labelledby="mld-pyr-h">
                            <div class="mld-h"><span id="mld-pyr-h"><i class="fas fa-crown"></i> ค่าบริหารแยกชั้น · เดือนนี้</span><small>ชั้น 1 = นักธุรกิจคนแรกเหนือผู้ซื้อ</small></div>
                            <div class="mld-pyr" role="list">
                                <div class="mld-pyr__top" aria-hidden="true"><i class="fas fa-crown"></i><span>ผู้ซื้อ → ไล่ขึ้นทีละชั้น</span></div>
                                @foreach($mg['levels'] as $lv)
                                    @php $w = 46 + ($lv['level'] - 1) * (54 / max($maxLevels - 1, 1)); @endphp
                                    <div role="listitem" class="mld-tier-row {{ $lv['share'] <= 0 ? 'is-off' : '' }}" style="--w: {{ round($w, 2) }}%">{{-- ความกว้างแต่ละชั้นต้องคำนวณ --}}
                                        <b>ชั้น {{ $lv['level'] }}</b>
                                        @if($lv['share'] <= 0)
                                            <span class="mid">ไม่จ่ายชั้นนี้ (0%)</span>
                                        @else
                                            <span class="mid">{{ $pct($lv['share']) }} · {{ $num($lv['payouts_month']) }} รายการ</span>
                                            <span class="amt">{{ $baht($lv['paid_month']) }}</span>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                            <p class="mld-muted" style="margin-top:10px;">ชั้นที่ไม่มีนักธุรกิจ หรือผู้รับไม่ active ส่วนนั้นคืนกระเป๋ากลาง (ไม่เลื่อนให้คนถัดไป)</p>
                        </section>
                    </div>

                    <div class="mld-col mld-wide">
                        <section class="tp-card" aria-labelledby="mld-mgn-h">
                            <div class="mld-h"><span id="mld-mgn-h"><i class="fas fa-user-plus"></i> นักธุรกิจล่าสุด</span><a href="{{ route('admin.mlm.members.index', ['member_type' => 'business']) }}" class="mld-link">ทั้งหมด <i class="fas fa-arrow-right"></i></a></div>
                            @if($mg['recent'] === [])
                                <p class="mld-empty">ยังไม่มีนักธุรกิจ — ทุกคนยังเป็นผู้บริโภค<br>เปลี่ยนเป็นนักธุรกิจได้ที่หน้าสมาชิกรายคน หรือสมาชิกกดอัปเกรดเอง</p>
                            @else
                                <div class="mld-people">
                                    @foreach($mg['recent'] as $r)
                                        <a href="{{ route('admin.mlm.members.show', $r['id']) }}" class="mld-person" style="--ac: var(--mld-mg); text-decoration:none; color:inherit;">
                                            <span class="mld-av">{{ $initial($r['name']) }}</span>
                                            <div class="mld-person__txt"><b>{{ $r['name'] }}</b><small>{{ $r['code'] }} · {{ $statusTh[$r['status']] ?? $r['status'] }}</small></div>
                                            <div class="mld-person__amt"><small>เป็นนักธุรกิจ</small>{{ $r['since']?->locale('th')->translatedFormat('j M y') ?? '-' }}</div>
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </section>
                    </div>
                </div>

                @include('admin.mlm.partials.management-browser', ['hasBusiness' => $mg['business'] > 0])
            </div>
        </div>
    </section>

    <p class="mld-muted">
        <i class="fas fa-circle-info"></i>
        ตัวเลขทั้งหมดดึงจากฐานข้อมูลจริงตอนเปิดหน้า · "เดือนนี้" = ตั้งแต่ 1 {{ $monthTh }} ·
        คอม PV อยู่ตาราง mlm_commissions · ค่าบริหารสายงาน / CEO / คีย์แมนอยู่ตาราง gp_split_payouts (คนละแหล่ง ไม่รวมกัน)
    </p>
</div>
@endsection

@push('scripts')
<script>
/**
 * แท็บสองผัง — จำแท็บไว้ใน URL (#pv / #mg) ส่งลิงก์ให้กันแล้วเปิดแท็บเดียวกันได้
 */
function mldTabs() {
    return {
        tab: location.hash === '#mg' ? 'mg' : 'pv',
        go(t) {
            this.tab = t;
            history.replaceState(null, '', '#' + t);
        },
    };
}
</script>
@endpush
