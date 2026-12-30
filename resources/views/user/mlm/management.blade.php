{{--
    ผังผู้บริหาร — MlmManagementController::index
    ดีไซน์ที่บอสเลือก 2026-12-17 (docs/design/member-trees/): พีระมิด 20 ชั้น (ทิศทาง A) + รายชั้นแบบกางดู/ค้นหา (ทิศทาง B)
    ตัวแปร: $member (?MlmMember), $summary (ManagementTreeService::summaryFor), $maxLevels, $gp (GpSplitService::config — ใช้เฉพาะสัดส่วนรายชั้น)
             $shares (IncomePlanRates::forAudience — zone = ผู้จัดการเขต · มีคีย์ lead เฉพาะ CEO/แอดมิน)
    ผังนี้มีเฉพาะนักธุรกิจ · เงินมาจากค่า GP ของออเดอร์ที่ส่งสำเร็จ + ค่าเที่ยวไรเดอร์และค่าหิ้ว (2026-12-25) · ไม่มีคะแนน PV ปน
--}}
@extends('layouts.user-nova')

@section('title', 'ผังผู้บริหาร')

@push('styles')
<link rel="stylesheet" href="{{ asset('theme-nova/member/mlm.css') }}?v={{ filemtime(public_path('theme-nova/member/mlm.css')) }}">
<link rel="stylesheet" href="{{ asset('theme-nova/member/trees.css') }}?v={{ filemtime(public_path('theme-nova/member/trees.css')) }}">
@endpush

@php
    $isBiz = (bool) ($summary['is_business'] ?? false);
    $levels = $summary['levels'] ?? array_fill(1, $maxLevels, 0);
    $byLevel = $summary['payouts']['by_level_this_month'] ?? [];
    $filled = count(array_filter($levels, fn ($n) => $n > 0));

    // สัดส่วนต่อชั้นตามค่าตั้งจริง → % ของก้อนค่าบริหารสายงาน (หารด้วยผลรวม เหมือนตอนแบ่งเงินจริง)
    $weights = collect($gp['management_levels'] ?? [])->keyBy('level')->map(fn ($r) => (float) $r['percentage']);
    $wSum = max($weights->sum(), 0.0001);
    $share = fn (int $lv) => round(($weights[$lv] ?? 0) / $wSum * 100, 2);
    $pctTxt = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.').'%';

    $split = array_filter([
        ['แพลตฟอร์ม', $shares['system'], '#3b6ea5'],
        isset($shares['lead']) ? ['CEO', $shares['lead'], '#14b8a6'] : null,
        ['ผู้ดูแลเขตของร้าน', $shares['zone'], '#8a6cff'],
        ['ค่าบริหารสายงาน', $shares['team'], '#d4a64a'],
    ]);

    $kpis = $isBiz ? [
        ['ค่าบริหารเดือนนี้', '฿'.number_format($summary['payouts']['this_month'], 2)],
        ['ค่าบริหารสะสม', '฿'.number_format($summary['payouts']['all_time'], 2)],
    ] : [];

    // ชั้นแรกที่มีคน — เปิดไว้ก่อนในรายชั้น
    $firstLevel = collect($levels)->filter(fn ($n) => $n > 0)->keys()->first();
    $fmtDate = fn (?string $iso) => $iso ? \Illuminate\Support\Carbon::parse($iso)->locale('th')->translatedFormat('j M y') : '-';
@endphp

@section('content')
<div class="nvt nvt--mg"
     x-data="nvtManagement(@js(route('user.mlm.management.level')), @js(route('user.mlm.management.search')), @js($isBiz ? $firstLevel : null))">

@if(! $member)
    <section class="nvm-card nvt-box">
        <p class="nvt-empty">บัญชีนี้ยังไม่ได้เป็นสมาชิกสายงาน</p>
    </section>
@else

@include('user.mlm.partials.tree-head', ['tree' => 'mg', 'member' => $member, 'kpis' => $kpis])

@foreach(['success' => 'ok', 'info' => 'warn'] as $key => $t)
    @if(session($key))
        <div class="nvm-card nvm-alert nvm-alert--{{ $t }}" role="status"><b>{{ session($key) }}</b></div>
    @endif
@endforeach

<div class="nvt-grid">
    {{-- ซ้าย: ตัวเลข · อัตราต่อชั้น --}}
    <div class="nvt-col nvt-col--left">
        <section class="nvm-card nvt-box" aria-labelledby="nvt-mgs-h" data-tour="network.management.overview">
            <h2 class="nvt-h" id="nvt-mgs-h"><span><svg class="nvm-ico"><use href="#nvm-i-crown"/></svg>ภาพรวมผังผู้บริหาร</span></h2>
            <ul class="nvt-list">
                <li><span>นักธุรกิจในผังของคุณ</span><span class="amt">{{ number_format($summary['total_downline']) }} คน</span></li>
                <li><span>ชั้นที่มีนักธุรกิจ</span><span class="amt">{{ $filled }} / {{ $maxLevels }}</span></li>
                @if($isBiz)
                    <li><span>เป็นนักธุรกิจตั้งแต่</span><span class="amt">{{ $fmtDate($summary['business_since']) }}</span></li>
                @endif
            </ul>
        </section>

        <section class="nvm-card nvt-box" aria-labelledby="nvt-mgr-h">
            <h2 class="nvt-h" id="nvt-mgr-h" data-tour="network.management.rates"><span><svg class="nvm-ico"><use href="#nvm-i-award"/></svg>อัตราค่าบริหาร</span><small>% ของก้อนค่าบริหารสายงาน</small></h2>
            @if($weights->isEmpty())
                <p class="nvt-muted">ยังไม่ได้ตั้งอัตรารายชั้น</p>
            @else
                <table class="nvt-rates">
                    @foreach(range(1, $maxLevels) as $lv)
                        @continue(! isset($weights[$lv]))
                        <tr><td>ชั้น {{ $lv }}</td><td>{{ $pctTxt($share($lv)) }}</td></tr>
                    @endforeach
                </table>
            @endif
        </section>
    </div>

    {{-- กลาง: พีระมิด 20 ชั้น --}}
    <section class="nvm-card nvt-stage" aria-labelledby="nvt-pyr-h">
        <h2 class="nvt-h" id="nvt-pyr-h" data-tour="network.management.pyramid"><span><svg class="nvm-ico"><use href="#nvm-i-crown"/></svg>พีระมิดผู้บริหาร {{ $maxLevels }} ชั้น</span><small>แตะชั้นเพื่อดูรายชื่อ</small></h2>

        @unless($isBiz)
            <p class="nvt-empty">คุณยังเป็น <b>ผู้บริโภค</b> จึงยังไม่มีผังผู้บริหาร — อัปเกรดเป็นนักธุรกิจด้านขวาเพื่อเริ่มรับค่าบริหารสายงาน</p>
        @endunless

        @include('user.mlm.partials.mg-pyramid', [
            'topName' => auth()->user()->name,
            'topLabel' => 'คุณ ('.($isBiz ? 'นักธุรกิจ' : 'ผู้บริโภค').')',
        ])
        <p class="nvt-muted nvt-stage__hint">ยอดบาทในแต่ละชั้น = ค่าบริหารที่คุณได้รับจากชั้นนั้นเดือนนี้</p>
    </section>

    {{-- ขวา: ผู้แนะนำ / อัปเกรด · รายการล่าสุด · ที่มาเงิน --}}
    <div class="nvt-col">
        @if($isBiz)
            <section class="nvm-card nvt-box" aria-labelledby="nvt-up-h" data-tour="network.management.parent">
                <h2 class="nvt-h" id="nvt-up-h"><span><svg class="nvm-ico"><use href="#nvm-i-up"/></svg>ผู้แนะนำในผังผู้บริหาร</span></h2>
                @if($summary['management_parent'])
                    <div class="nvt-person">
                        <span class="nvt-av">{{ mb_strtoupper(mb_substr(trim((string) ($summary['management_parent']['name'] ?? '')) ?: 'U', 0, 1)) }}</span>
                        <div><b>{{ $summary['management_parent']['name'] ?? '-' }}</b><br><small class="nvt-muted">รหัสสมาชิก {{ $summary['management_parent']['member_code'] }}</small></div>
                    </div>
                @else
                    <p class="nvt-muted">คุณอยู่บนสุดของผังผู้บริหาร</p>
                @endif
            </section>
        @else
            <section class="nvm-card nvt-cta" aria-labelledby="nvt-upg-h" data-tour="network.management.upgrade" x-data="{ busy: false }">
                <svg class="nvm-ico nvt-cta__crown"><use href="#nvm-i-crown"/></svg>
                <h3 id="nvt-upg-h">อัปเกรดเป็นนักธุรกิจ</h3>
                <p>เข้าผังผู้บริหาร รับค่าบริหารสายงานจาก GP ค่าเที่ยวไรเดอร์ และค่าหิ้ว ลึก {{ $maxLevels }} ชั้น ไม่ต้องรักษายอด PV — ผังผู้บริโภคของคุณยังอยู่เหมือนเดิม</p>
                <form method="POST" action="{{ route('user.mlm.management.upgrade') }}" @submit="busy = true">
                    @csrf
                    <label class="nvm-sr" for="nvt-ref">รหัสนักธุรกิจที่แนะนำคุณ (ไม่บังคับ)</label>
                    <input id="nvt-ref" type="text" name="referral_code" maxlength="64" value="{{ old('referral_code', $suggestedCode ?? '') }}"
                           placeholder="รหัสนักธุรกิจที่แนะนำคุณ (ไม่บังคับ)" autocomplete="off">
                    @error('referral_code')<p class="nvt-err">{{ $message }}</p>@enderror
                    @if (! empty($suggestedCode))
                        <p class="nvt-okmsg">ระบบเติมรหัสนักธุรกิจที่แนะนำคุณไว้ให้แล้ว (ตามสายผู้แนะนำตัวจริง) · เว้นว่างไว้ ระบบก็ต่อสายใต้คนนี้ให้เหมือนกัน</p>
                    @else
                        <p class="nvt-okmsg">สายผู้แนะนำของคุณยังไม่มีนักธุรกิจ · ไม่ใส่รหัส ระบบจะต่อสายให้ใต้รหัสกลางของผังผู้บริหาร</p>
                    @endif
                    <button type="submit" class="nvm-btn nvm-btn--gold" :disabled="busy">
                        <span x-show="! busy">อัปเกรดเป็นนักธุรกิจ</span><span x-show="busy" x-cloak>กำลังอัปเกรด…</span>
                    </button>
                </form>
            </section>
        @endif

        @if($isBiz)
            <section class="nvm-card nvt-box" aria-labelledby="nvt-pay-h">
                <h2 class="nvt-h" id="nvt-pay-h" data-tour="network.management.latest"><span><svg class="nvm-ico"><use href="#nvm-i-cash"/></svg>รายการค่าบริหารล่าสุด</span></h2>
                @if(count($summary['payouts']['latest']))
                    <ul class="nvt-list">
                        @foreach(array_slice($summary['payouts']['latest'], 0, 8) as $row)
                            <li>
                                <span>{{ in_array($row['source'], ['trip', 'errand', 'service'], true) ? '' : 'ออเดอร์' }}{{ $row['source_label'] }} #{{ $row['order_number'] ?? '—' }} <small>· ชั้น {{ $row['level'] }}</small><br><small>{{ $fmtDate($row['created_at']) }}</small></span>
                                <span class="amt">฿{{ number_format($row['amount'], 2) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="nvt-empty">ยังไม่มีค่าบริหาร — จะเกิดเมื่อออเดอร์ในสายของคุณส่งสำเร็จ</p>
                @endif
            </section>
        @endif

        <section class="nvm-card nvt-box" aria-labelledby="nvt-gp-h" data-tour="network.management.source">
            <h2 class="nvt-h" id="nvt-gp-h"><span><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>ค่าบริหารมาจากไหน</span></h2>
            <p class="nvt-muted">ค่า GP ของออเดอร์ที่ส่งสำเร็จ แบ่งเป็น</p>
            <div class="nvt-split" role="img" aria-label="สัดส่วนแบ่งค่า GP">
                @foreach($split as [$label, $pct, $color])
                    @if($pct > 0)
                        <span class="nvt-split__seg" style="flex: {{ (float) $pct }}; background: {{ $color }}">{{ $pctTxt($pct) }}</span>{{-- สัดส่วนจากค่าตั้งจริง --}}
                    @endif
                @endforeach
            </div>
            <ul class="nvt-split-legend">
                @foreach($split as [$label, $pct, $color])
                    <li><i style="background: {{ $color }}"></i>{{ $label }} {{ $pctTxt($pct) }}</li>
                @endforeach
            </ul>
            <p class="nvt-muted nvt-mt">คุณได้รับจาก "ค่าบริหารสายงาน" ตามชั้นที่ผู้ซื้ออยู่ใต้คุณ ชั้นที่ไม่มีนักธุรกิจคืนกองกลาง · "ผู้ดูแลเขตของร้าน" คือคีย์แมนหรือผู้จัดการเขตที่แอดมินอนุมัติ ได้เฉพาะออเดอร์ของร้านในเขตที่ดูแล แยกจากผังนี้</p>
            <p class="nvt-muted nvt-mt">ค่าเที่ยวไรเดอร์และค่าหิ้วแบ่งด้วยสัดส่วนเดียวกัน: ไรเดอร์ได้ส่วนของตัวเองก่อน แล้วนำ {{ $pctTxt($riderFeePool) }} ของค่าเที่ยวหรือค่าหิ้วมาแบ่ง ค่าบริหารสายงานทั้ง {{ $maxLevels }} ชั้นรวมกันจึงได้ {{ $pctTxt($riderFeeManagement) }} ของค่าเที่ยวหรือค่าหิ้ว · GP ที่นำมาแบ่งหักแคชแบ็กและคูปองที่แพลตฟอร์มออกให้แล้ว · งานช่างที่ลูกค้าจ่ายผ่านแพลตฟอร์มมีค่า GP แบ่งด้วยสัดส่วนเดียวกับออเดอร์</p>
        </section>
    </div>
</div>

@if($isBiz)
{{-- ล่าง: รายชื่อนักธุรกิจรายชั้น + ค้นหา --}}
@include('user.mlm.partials.mg-levels')
@endif

@endif
</div>
@endsection

@push('scripts')
@include('user.mlm.partials.mg-script')
@endpush
