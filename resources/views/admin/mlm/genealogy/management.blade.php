{{--
    ผังผู้บริหาร (แอดมิน · ทั้งระบบ) — MlmReportController::managementPage · ธีม V4 (คลาส mld-* ใน public/theme-v4/admin-mlm.css)

    ผังนี้มีเฉพาะนักธุรกิจ (mlm_members.member_type = business) · เงินมาจากค่า GP ของออเดอร์ที่ส่งสำเร็จ แบ่งสูงสุด 20 ชั้น
    แยกจากผังผู้บริโภค (PV) ชัดเจน — ผังผู้บริโภคอยู่ที่ admin.mlm.genealogy.index
    ตัวแปร: $config (GpSplitService::config) · $management (MlmAdminOverviewService::managementTree) · $focus (?MlmMember) · $focusNote · $maxLevels
--}}
@extends('layouts.admin-v4')

@section('title', 'ผังผู้บริหาร')

@push('styles')
@include('admin.mlm.partials.styles')
@endpush

@php
    $baht = fn ($v) => '฿'.number_format((float) $v, 2);
    $num = fn ($v) => number_format((int) $v);
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.').'%';
    $mg = $management;
    $root = $mg['root'];
@endphp

@section('content')
<div class="mld">

    <header class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · ผัง</div>
            <h1 class="mld-title">ผังผู้บริหาร</h1>
            <p class="mld-sub">
                ผังของนักธุรกิจเท่านั้น — ได้ค่าบริหารสายงาน {{ $pct($config['management_percent']) }} ของค่า GP แบ่งสูงสุด {{ $maxLevels }} ชั้น
                · ผู้บริโภคไม่อยู่ในผังนี้และไม่นับเป็นชั้น · เลื่อนสมาชิกเป็นนักธุรกิจได้ที่หน้ารายละเอียดสมาชิก
            </p>
        </div>
        <div class="mld-actions">
            <a href="{{ route('admin.pricing.gp-split') }}" class="tp-btn"><i class="fas fa-sliders"></i> ตั้งค่า GP · CEO · คีย์แมน · รากกลาง</a>
            <a href="{{ route('admin.mlm.reports.dashboard') }}" class="tp-btn"><i class="fas fa-chart-pie"></i> แดชบอร์ด</a>
            {{-- พีระมิด 20 ชั้น หน้าตาเดียวกับหน้าสมาชิก (MlmManagementTreeController) --}}
            <a href="{{ route('admin.mlm.reports.management', $focus ? ['member' => $focus->id] : []) }}" class="tp-btn"><i class="fas fa-layer-group"></i> ดูแบบพีระมิด</a>
        </div>
    </header>

    <nav class="mld-tabs" aria-label="เลือกผัง">
        <a href="{{ route('admin.mlm.genealogy.index') }}"><i class="fas fa-leaf"></i> ผังผู้บริโภค (PV)</a>
        <a href="{{ route('admin.mlm.genealogy.management') }}" class="is-on" aria-current="page"><i class="fas fa-crown"></i> ผังผู้บริหาร</a>
    </nav>

    @if($focusNote)
        <div class="mld-alert mld-alert--warn" role="status"><i class="fas fa-triangle-exclamation"></i><div>{{ $focusNote }}</div></div>
    @endif

    @if(! $root)
        <div class="mld-alert mld-alert--warn" role="status">
            <i class="fas fa-triangle-exclamation"></i>
            <div>ยังไม่ได้ตั้ง <b>รากกลางผังผู้บริหาร</b> — คนที่อัปเกรดโดยไม่กรอกรหัสและไม่มีนักธุรกิจบนสายผู้แนะนำ จะอยู่บนสุดของผังเอง · <a class="mld-link" href="{{ route('admin.pricing.gp-split') }}">ตั้งรากกลาง</a></div>
        </div>
    @elseif(! $root['usable'])
        <div class="mld-alert mld-alert--bad" role="alert">
            <i class="fas fa-circle-xmark"></i>
            <div>รากกลาง {{ $root['name'] }} ({{ $root['code'] }}) ใช้ไม่ได้แล้ว (ถูกลบ หรือถูกเปลี่ยนเป็นผู้บริโภค) — <a class="mld-link" href="{{ route('admin.pricing.gp-split') }}">ตั้งรากกลางใหม่</a></div>
        </div>
    @endif

    <div class="mld-kpis">
        <div class="tp-card mld-kpi mld-tree-mg">
            <span class="mld-kpi__ic"><i class="fas fa-crown"></i></span>
            <div>
                <div class="mld-kpi__lbl">นักธุรกิจทั้งหมด</div>
                <div class="mld-kpi__val">{{ $num($mg['business']) }}</div>
                <div class="mld-kpi__sub">บนสุดของผัง {{ $num($mg['tops']) }} สาย</div>
            </div>
        </div>
        <div class="tp-card mld-kpi mld-tree-mg">
            <span class="mld-kpi__ic"><i class="fas fa-house"></i></span>
            <div>
                <div class="mld-kpi__lbl">รากกลาง</div>
                <div class="mld-kpi__val is-text">{{ $root ? $root['name'] : 'ยังไม่ได้ตั้ง' }}</div>
                <div class="mld-kpi__sub">{{ $root ? $root['code'] : 'ตั้งที่หน้าแบ่งค่า GP' }}</div>
            </div>
        </div>
        <div class="tp-card mld-kpi mld-tree-mg">
            <span class="mld-kpi__ic"><i class="fas fa-coins"></i></span>
            <div>
                <div class="mld-kpi__lbl">ค่าบริหารที่จ่ายเดือนนี้</div>
                <div class="mld-kpi__val">{{ $baht($mg['paid_month']) }}</div>
                <div class="mld-kpi__sub">ผู้รับ {{ $num($mg['earners_month']) }} คน</div>
            </div>
        </div>
        <div class="tp-card mld-kpi mld-tree-mg">
            <span class="mld-kpi__ic"><i class="fas fa-layer-group"></i></span>
            <div>
                <div class="mld-kpi__lbl">ชั้นที่ตั้งอัตราไว้</div>
                <div class="mld-kpi__val">{{ $num($mg['levels_set']) }} / {{ $maxLevels }}</div>
                <div class="mld-kpi__sub">ชั้นที่ไม่มีคน → กระเป๋ากลาง</div>
            </div>
        </div>
    </div>

    @if($focus)
        <p class="mld-muted"><i class="fas fa-location-crosshairs"></i> เปิดที่สายของ <b>{{ $focus->user?->name ?? $focus->member_code }}</b> ({{ $focus->member_code }}) — กด "บนสุดของผัง" เพื่อดูทั้งระบบ</p>
    @endif

    @include('admin.mlm.partials.management-browser', [
        'hasBusiness' => $mg['business'] > 0,
        'startId' => $focus?->id,
        'browserTitle' => 'สำรวจผังผู้บริหาร',
    ])

    {{-- อัตราต่อชั้น (อ่านอย่างเดียว — แก้ที่หน้าแบ่งค่า GP) --}}
    <section class="tp-card mld-card" aria-labelledby="mg-rate-h">
        <div class="mld-h">
            <span id="mg-rate-h"><i class="fas fa-award"></i> อัตราค่าบริหารต่อชั้น</span>
            <small>% ของก้อนค่าบริหารสายงาน · แก้ได้ที่หน้าแบ่งค่า GP</small>
        </div>
        @if($mg['levels_set'] === 0)
            <p class="mld-empty">ยังไม่ได้ตั้งอัตรารายชั้น — ค่าบริหารสายงานทั้งก้อนเข้ากระเป๋ากลาง</p>
        @else
            <div class="mld-scroll">
                <table class="mld-table">
                    <thead><tr><th>ชั้น</th><th class="r">สัดส่วนของก้อน</th><th class="r">% ของ GP ทั้งออเดอร์</th><th class="r">จ่ายเดือนนี้</th></tr></thead>
                    <tbody>
                        @foreach($mg['levels'] as $row)
                            @continue($row['share'] <= 0 && $row['paid_month'] <= 0)
                            <tr>
                                <td>ชั้น {{ $row['level'] }}</td>
                                <td class="r">{{ $pct($row['share']) }}</td>
                                <td class="r">{{ $pct($row['gp_percent']) }}</td>
                                <td class="r">{{ $baht($row['paid_month']) }}<small>{{ $num($row['payouts_month']) }} รายการ</small></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
@endsection
