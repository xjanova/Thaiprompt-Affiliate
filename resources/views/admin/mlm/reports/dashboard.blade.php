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
<style>
/* แดชบอร์ดสายงาน (แอดมิน) — คลาส mld-* ใช้ตัวแปรธีม V4 (--ink/--ink2/--surf/--accent*) จึงรองรับโหมดมืดอัตโนมัติ */
.mld { --mld-pv:#2f9b6c; --mld-mg:#7b5bd6; --mld-ok:#4f9e7e; --mld-warn:#d99a2b; --mld-bad:#d9534f;
       display:flex; flex-direction:column; gap:20px; }
.mld-head { display:flex; flex-wrap:wrap; align-items:flex-end; justify-content:space-between; gap:14px; }
.mld-crumb { font-size:11px; color:var(--ink2); font-weight:600; letter-spacing:.4px; }
.mld-title { font-family:var(--tp-font-num); font-size:clamp(22px,4vw,30px); font-weight:800; margin:4px 0 0; }
.mld-sub { font-size:12.5px; color:var(--ink2); margin:6px 0 0; max-width:780px; line-height:1.65; }
.mld-actions { display:flex; flex-wrap:wrap; gap:8px; }
.mld-actions .tp-btn { min-height:44px; }
.mld-h { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:8px 12px; margin:0 0 12px; font-weight:700; font-size:15px; }
.mld-h > span { display:flex; align-items:center; gap:9px; }
.mld-h > span > i { color:var(--accent2); }
.mld-h small { font-weight:500; font-size:11.5px; color:var(--ink2); }
.mld-muted { color:var(--ink2); font-size:12px; line-height:1.6; margin:0; }
.mld-empty { color:var(--ink2); font-size:12.5px; text-align:center; padding:18px 8px; margin:0; }
.mld-link { color:var(--deep1); font-weight:700; font-size:12px; text-decoration:none; display:inline-flex; align-items:center; gap:6px; min-height:32px; }
.mld-link:hover { text-decoration:underline; }

/* เช็คลิสต์ */
.mld-check__list { list-style:none; margin:0; padding:0; display:grid; grid-template-columns:repeat(auto-fit,minmax(260px,1fr)); gap:10px; }
.mld-check__list li { display:flex; align-items:flex-start; gap:10px; padding:11px 13px; border-radius:15px; box-shadow:var(--inset-sm); }
.mld-check__list li > i { font-size:16px; margin-top:2px; flex:none; }
.mld-check__list li.is-ok > i { color:var(--mld-ok); }
.mld-check__list li.is-warn > i { color:var(--mld-warn); }
.mld-check__list li.is-bad > i { color:var(--mld-bad); }
.mld-check__txt { flex:1; min-width:0; }
.mld-check__txt b { display:block; font-size:13px; }
.mld-check__txt span { display:block; font-size:11.5px; color:var(--ink2); line-height:1.5; margin-top:2px; }
.mld-check__go { flex:none; align-self:center; font-size:11.5px; font-weight:700; color:var(--deep1); text-decoration:none; padding:6px 4px; }
.mld-pill-warn { color:#fff; background:var(--mld-warn); }
.mld-pill-ok { color:#fff; background:var(--mld-ok); }

/* ระดับสมาชิก */
.mld-tiers { display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:14px; }
.mld-tier { position:relative; display:flex; flex-direction:column; gap:4px; text-decoration:none; color:var(--ink); padding:18px; overflow:hidden; }
.mld-tier::after { content:''; position:absolute; right:-28px; top:-28px; width:110px; height:110px; border-radius:50%; background:color-mix(in srgb, var(--tc) 13%, transparent); }
.mld-tier__ic { width:42px; height:42px; border-radius:13px; display:grid; place-items:center; color:#fff; font-size:17px; background:linear-gradient(135deg, var(--tc), color-mix(in srgb, var(--tc) 70%, #000)); box-shadow:var(--raise); }
.mld-tier__lbl { font-size:12.5px; font-weight:700; color:var(--ink2); margin-top:8px; }
.mld-tier__n { font-size:26px; font-weight:800; line-height:1.15; }
.mld-tier__n.is-text { font-size:17px; font-family:var(--tp-font); }
.mld-tier__desc { font-size:11.5px; color:var(--ink2); line-height:1.5; }
.mld-tier__tag { position:absolute; top:14px; right:14px; z-index:1; font-size:9.5px; }
.mld-tier--pv { --tc:var(--mld-pv); }
.mld-tier--mg { --tc:var(--mld-mg); }
.mld-tier--km { --tc:#8a6cff; }
.mld-tier--ceo { --tc:#14b8a6; }
.mld-strip { display:flex; flex-wrap:wrap; gap:8px 18px; margin-top:12px; font-size:12px; color:var(--ink2); }
.mld-strip b { color:var(--ink); font-family:var(--tp-font-num); }
.mld-dot { display:inline-block; width:8px; height:8px; border-radius:50%; margin-right:6px; vertical-align:middle; }

/* การแบ่ง GP */
.mld-split { display:flex; height:34px; border-radius:12px; overflow:hidden; box-shadow:var(--inset-sm); margin:10px 0 14px; }
.mld-split > span { flex:var(--w) 1 0; display:grid; place-items:center; color:#fff; font-size:11.5px; font-weight:700; min-width:0; overflow:hidden; white-space:nowrap; text-shadow:0 1px 2px rgba(0,0,0,.2); }
.mld-gp { display:grid; grid-template-columns:minmax(0,1.5fr) minmax(0,1fr); gap:18px; }
@media (max-width: 1024px) { .mld-gp { grid-template-columns:minmax(0,1fr); } }
.mld-table { width:100%; border-collapse:collapse; font-size:12.5px; }
.mld-table th { text-align:left; font-size:11px; color:var(--ink2); font-weight:600; padding:6px 8px; }
.mld-table td { padding:9px 8px; border-top:1px dashed color-mix(in srgb, var(--ink2) 22%, transparent); vertical-align:top; }
.mld-table .r { text-align:right; white-space:nowrap; font-family:var(--tp-font-num); }
.mld-table td small { display:block; color:var(--ink2); font-size:11px; }
.mld-scroll { overflow-x:auto; }
.mld-people { display:flex; flex-direction:column; gap:10px; }
.mld-person { display:flex; align-items:center; gap:11px; padding:10px 12px; border-radius:15px; box-shadow:var(--inset-sm); }
.mld-av { flex:none; width:38px; height:38px; border-radius:12px; display:grid; place-items:center; color:#fff; font-weight:700; background:linear-gradient(135deg, var(--ac, var(--accent1)), color-mix(in srgb, var(--ac, var(--accent2)) 70%, #000)); }
.mld-person__txt { flex:1; min-width:0; }
.mld-person__txt b { display:block; font-size:13px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.mld-person__txt small { display:block; font-size:11px; color:var(--ink2); overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.mld-person__amt { text-align:right; font-family:var(--tp-font-num); font-size:12px; font-weight:700; white-space:nowrap; }
.mld-person__amt small { display:block; font-weight:500; color:var(--ink2); font-size:10.5px; }
.mld-person.is-bad { outline:1px dashed var(--mld-bad); }
.mld-sublbl { font-size:11.5px; font-weight:700; color:var(--ink2); margin:4px 0 0; }

/* สลับผัง */
.mld-switch { display:grid; grid-template-columns:1fr 1fr; gap:12px; }
.mld-switch button { cursor:pointer; border:0; font-family:inherit; display:flex; align-items:center; justify-content:center; gap:12px; min-height:64px; padding:10px 14px; border-radius:18px; color:var(--ink); background:var(--surf); box-shadow:var(--raise); text-align:left; transition:box-shadow .18s ease, color .18s ease; }
.mld-switch button i { font-size:22px; }
.mld-switch button span { font-weight:800; font-size:15px; line-height:1.2; }
.mld-switch button small { display:block; font-weight:500; font-size:11px; color:var(--ink2); }
.mld-switch .is-pv i { color:var(--mld-pv); }
.mld-switch .is-mg i { color:var(--mld-mg); }
.mld-switch .is-pv.is-on { color:#fff; background:linear-gradient(135deg, var(--mld-pv), color-mix(in srgb, var(--mld-pv) 65%, #000)); box-shadow:var(--card-shadow), 0 0 0 2px color-mix(in srgb, var(--mld-pv) 45%, transparent); }
.mld-switch .is-mg.is-on { color:#fff; background:linear-gradient(135deg, var(--mld-mg), color-mix(in srgb, var(--mld-mg) 60%, #000)); box-shadow:var(--card-shadow), 0 0 0 2px color-mix(in srgb, var(--accent1) 60%, transparent); }
.mld-switch .is-on i, .mld-switch .is-on small { color:#fff; }
@media (max-width: 560px) { .mld-switch button { flex-direction:column; text-align:center; gap:4px; } .mld-switch button span { font-size:13px; } }
.mld-note { display:flex; flex-wrap:wrap; align-items:center; gap:6px 14px; margin:14px 0; padding:11px 14px; border-radius:14px; font-size:12.5px; box-shadow:var(--inset-sm); }
.mld-note > i { color:var(--accent2); }
.mld-note .y { color:var(--mld-ok); font-weight:600; }
.mld-note .n { color:var(--mld-bad); font-weight:600; }
.mld-panel { display:flex; flex-direction:column; gap:16px; }
.mld-kpis { display:grid; grid-template-columns:repeat(auto-fit,minmax(190px,1fr)); gap:14px; }
.mld-kpi { display:flex; align-items:center; gap:13px; padding:16px; }
.mld-kpi__ic { flex:none; width:44px; height:44px; border-radius:14px; display:grid; place-items:center; color:#fff; font-size:17px; background:linear-gradient(135deg, var(--tc), color-mix(in srgb, var(--tc) 68%, #000)); box-shadow:var(--raise); }
.mld-kpi__lbl { font-size:12px; color:var(--ink2); font-weight:600; }
.mld-kpi__val { font-family:var(--tp-font-num); font-size:22px; font-weight:800; line-height:1.15; }
.mld-kpi__sub { font-size:11px; color:var(--ink2); }
.mld-tree-pv { --tc:var(--mld-pv); }
.mld-tree-mg { --tc:var(--mld-mg); }
.mld-cols { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,1.35fr) minmax(0,1fr); gap:16px; align-items:start; }
@media (max-width: 1180px) { .mld-cols { grid-template-columns:minmax(0,1fr) minmax(0,1fr); } .mld-cols > .mld-wide { grid-column:1 / -1; } }
@media (max-width: 720px) { .mld-cols { grid-template-columns:minmax(0,1fr); } }
.mld-col { display:flex; flex-direction:column; gap:16px; min-width:0; }
.mld-rows { list-style:none; margin:0; padding:0; }
.mld-rows li { display:flex; align-items:center; justify-content:space-between; gap:10px; padding:9px 2px; border-top:1px dashed color-mix(in srgb, var(--ink2) 22%, transparent); font-size:12.5px; }
.mld-rows li:first-child { border-top:0; }
.mld-rows .amt { font-family:var(--tp-font-num); font-weight:700; white-space:nowrap; text-align:right; }
.mld-rows .amt small { display:block; font-weight:500; color:var(--ink2); font-size:10.5px; }
.mld-chips { display:flex; flex-wrap:wrap; gap:7px; margin-top:10px; }
.mld-chip-on { color:#fff; background:var(--mld-ok); }
.mld-chip-off { color:var(--ink2); background:color-mix(in srgb, var(--ink2) 14%, transparent); }

/* พีระมิด 20 ชั้น */
.mld-pyr { display:flex; flex-direction:column; align-items:center; gap:4px; }
.mld-tier-row { width:var(--w); min-width:min(100%, 260px); display:flex; align-items:center; justify-content:space-between; gap:8px; padding:6px 12px; border-radius:11px; font-size:11.5px;
    color:var(--ink); background:linear-gradient(90deg, color-mix(in srgb, var(--mld-mg) 18%, var(--surf)), color-mix(in srgb, var(--accent1) 16%, var(--surf))); box-shadow:var(--raise); }
.mld-tier-row b { font-weight:800; white-space:nowrap; }
.mld-tier-row .mid { flex:1; text-align:center; color:var(--ink2); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.mld-tier-row .amt { font-family:var(--tp-font-num); font-weight:700; white-space:nowrap; }
.mld-tier-row.is-off { background:transparent; box-shadow:var(--inset-sm); color:var(--ink2); }
.mld-pyr__top { display:flex; flex-direction:column; align-items:center; gap:4px; margin-bottom:6px; }
.mld-pyr__top i { color:var(--accent1); font-size:22px; }
.mld-pyr__top span { font-size:11px; font-weight:700; color:var(--ink2); }

/* ตัวสำรวจผังผู้บริหาร */
.mld-search { display:flex; align-items:center; gap:10px; padding:4px 14px; min-height:46px; }
.mld-search i { color:var(--ink2); }
.mld-search input { flex:1; min-width:0; border:0; outline:0; background:transparent; color:var(--ink); font-family:inherit; font-size:13.5px; min-height:40px; }
.mld-crumbs { display:flex; flex-wrap:wrap; align-items:center; gap:4px 6px; margin:12px 0; font-size:12px; }
.mld-crumbs button { cursor:pointer; border:0; background:var(--surf); box-shadow:var(--raise); color:var(--ink); font-family:inherit; font-size:12px; font-weight:600; padding:6px 11px; border-radius:10px; min-height:34px; max-width:220px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.mld-crumbs button.is-cur { box-shadow:var(--inset-sm); color:var(--deep1); }
.mld-crumbs i { color:var(--ink2); font-size:10px; }
.mld-nodes { display:grid; grid-template-columns:repeat(auto-fill,minmax(280px,1fr)); gap:10px; }
.mld-node { display:flex; align-items:center; gap:10px; padding:10px 12px; border-radius:15px; box-shadow:var(--raise); background:var(--surf); }
.mld-node.is-owner { box-shadow:var(--inset-sm); grid-column:1 / -1; }
.mld-node__main { flex:1; min-width:0; cursor:pointer; border:0; background:transparent; color:var(--ink); font-family:inherit; text-align:left; display:flex; align-items:center; gap:10px; min-height:44px; padding:0; }
.mld-node__main[disabled] { cursor:default; }
.mld-node__txt { flex:1; min-width:0; }
.mld-node__txt b { display:block; font-size:13px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.mld-node__txt small { display:block; font-size:11px; color:var(--ink2); overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.mld-node__meta { flex:none; text-align:right; font-size:11px; color:var(--ink2); }
.mld-node__meta b { display:block; font-family:var(--tp-font-num); color:var(--ink); font-size:12px; }
.mld-node__go { flex:none; width:44px; height:44px; display:grid; place-items:center; border-radius:12px; color:var(--ink2); text-decoration:none; }
.mld-node__go:hover { color:var(--deep1); box-shadow:var(--inset-sm); }
.mld-badge-root { font-size:9.5px; padding:2px 7px; }
.mld-pager { display:flex; align-items:center; justify-content:center; gap:10px; margin-top:12px; font-size:12px; color:var(--ink2); }
.mld-err { color:var(--mld-bad); font-size:12.5px; margin:8px 0; }
</style>
@endpush

@section('content')
<div class="mld">

    {{-- ================= หัวหน้า ================= --}}
    <header class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบ MLM · แดชบอร์ด</div>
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

                {{-- ตัวสำรวจผังผู้บริหารทั้งระบบ --}}
                <section class="tp-card" aria-labelledby="mld-br-h"
                         x-data="mldMgTree(@js(route('admin.mlm.reports.management-tree')), @js(route('admin.mlm.reports.management-search')), {{ $mg['business'] > 0 ? 'true' : 'false' }})">
                    <div class="mld-h">
                        <span id="mld-br-h"><i class="fas fa-sitemap"></i> สำรวจผังผู้บริหารทั้งระบบ</span>
                        <small>เริ่มจากนักธุรกิจบนสุด · แตะชื่อเพื่อกางลูกทีมนักธุรกิจ ·
                            <a href="{{ route('admin.mlm.reports.management') }}"><i class="fas fa-crown"></i> ดูแบบพีระมิด (หน้าตาเดียวกับสมาชิก)</a></small>
                    </div>

                    <template x-if="! hasBusiness">
                        <p class="mld-empty">ยังไม่มีนักธุรกิจในผังผู้บริหาร — ค่าบริหารสายงานทั้งก้อนเข้ากระเป๋ากลางจนกว่าจะมีนักธุรกิจ</p>
                    </template>

                    <div x-show="hasBusiness">
                        <label class="mld-search tp-well">
                            <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
                            <span class="sr-only">ค้นหานักธุรกิจในผังผู้บริหาร</span>
                            <input type="search" x-model="q" @input.debounce.350ms="search()" @keydown.enter.prevent="search()" maxlength="60"
                                   placeholder="ค้นหานักธุรกิจ: ชื่อ · อีเมล · เบอร์ · รหัสสมาชิก" autocomplete="off">
                        </label>

                        {{-- ผลค้นหา --}}
                        <div x-show="q.trim().length >= 2" x-cloak style="margin-top:12px;">
                            <p class="mld-muted" x-show="searching">กำลังค้นหา…</p>
                            <p class="mld-empty" x-show="! searching && hits.length === 0">ไม่พบนักธุรกิจที่ตรงกับคำค้น</p>
                            <div class="mld-nodes" x-show="hits.length">
                                <template x-for="h in hits" :key="'s' + h.id">
                                    <div class="mld-node">
                                        <button type="button" class="mld-node__main" @click="open(h.id)" :aria-label="'เปิดสายงานของ ' + h.name">
                                            <span class="mld-av" style="--ac: var(--mld-mg)" x-text="ini(h.name)"></span>
                                            <span class="mld-node__txt">
                                                <b x-text="h.name"></b>
                                                <small x-text="(h.code || '-') + ' · แม่: ' + (h.parent ? h.parent.name + ' (' + (h.parent.code || '-') + ')' : 'บนสุดของผัง')"></small>
                                            </span>
                                            <span class="mld-node__meta"><b x-text="h.children"></b>ลูกทีม</span>
                                        </button>
                                        <a class="mld-node__go" :href="h.url" title="เปิดหน้าสมาชิก" :aria-label="'เปิดหน้าสมาชิก ' + h.name"><i class="fas fa-id-card"></i></a>
                                    </div>
                                </template>
                            </div>
                        </div>

                        {{-- สายงาน --}}
                        <div x-show="q.trim().length < 2">
                            <nav class="mld-crumbs" aria-label="ตำแหน่งในผัง">
                                <button type="button" :class="{ 'is-cur': ! data || ! data.owner }" @click="load(null)"><i class="fas fa-house"></i> บนสุดของผัง</button>
                                <template x-for="p in (data ? data.path : [])" :key="'p' + p.id">
                                    <span style="display:contents;"><i class="fas fa-chevron-right" aria-hidden="true"></i><button type="button" @click="load(p.id)" x-text="p.name"></button></span>
                                </template>
                                <template x-if="data && data.owner">
                                    <span style="display:contents;"><i class="fas fa-chevron-right" aria-hidden="true"></i><button type="button" class="is-cur" x-text="data.owner.name"></button></span>
                                </template>
                            </nav>

                            <p class="mld-muted" x-show="loading">กำลังโหลด…</p>
                            <p class="mld-err" x-show="err" x-text="err"></p>

                            <div class="mld-nodes" x-show="! loading && data">
                                <template x-if="data && data.owner">
                                    <div class="mld-node is-owner">
                                        <span class="mld-av" style="--ac: var(--accent1)" x-text="ini(data.owner.name)"></span>
                                        <span class="mld-node__txt">
                                            <b><span x-text="data.owner.name"></span> <span class="tp-pill tp-pill-gold mld-badge-root" x-show="data.owner.is_root">รากกลาง</span></b>
                                            <small x-text="(data.owner.code || '-') + (data.owner.email ? ' · ' + data.owner.email : '') + ' · ลูกทีมนักธุรกิจ ' + data.total + ' คน'"></small>
                                        </span>
                                        <span class="mld-node__meta"><b x-text="baht(data.owner.paid_month)"></b>เดือนนี้</span>
                                        <a class="mld-node__go" :href="data.owner.url" title="เปิดหน้าสมาชิก"><i class="fas fa-id-card"></i></a>
                                    </div>
                                </template>

                                <template x-for="n in (data ? data.items : [])" :key="'n' + n.id">
                                    <div class="mld-node">
                                        <button type="button" class="mld-node__main" :disabled="n.children === 0" @click="load(n.id)"
                                                :aria-label="n.children ? ('กางลูกทีมของ ' + n.name) : (n.name + ' ยังไม่มีลูกทีมนักธุรกิจ')">
                                            <span class="mld-av" style="--ac: var(--mld-mg)" x-text="ini(n.name)"></span>
                                            <span class="mld-node__txt">
                                                <b><span x-text="n.name"></span> <span class="tp-pill tp-pill-gold mld-badge-root" x-show="n.is_root">รากกลาง</span></b>
                                                <small x-text="(n.code || '-') + ' · ' + statusTh(n.status) + (n.since ? ' · ตั้งแต่ ' + n.since : '')"></small>
                                            </span>
                                            <span class="mld-node__meta"><b x-text="n.children"></b>ลูกทีม<template x-if="n.paid_month > 0"><span style="display:block;" x-text="baht(n.paid_month)"></span></template></span>
                                            <i class="fas fa-chevron-right" x-show="n.children > 0" style="color:var(--ink2);" aria-hidden="true"></i>
                                        </button>
                                        <a class="mld-node__go" :href="n.url" title="เปิดหน้าสมาชิก" :aria-label="'เปิดหน้าสมาชิก ' + n.name"><i class="fas fa-id-card"></i></a>
                                    </div>
                                </template>
                            </div>

                            <p class="mld-empty" x-show="! loading && data && data.items.length === 0"
                               x-text="data && data.owner ? 'คนนี้ยังไม่มีลูกทีมนักธุรกิจ' : 'ไม่พบนักธุรกิจบนสุดของผัง'"></p>

                            <div class="mld-pager" x-show="data && data.last_page > 1">
                                <button type="button" class="tp-btn tp-btn-sm" :disabled="loading || !data || data.page <= 1" @click="data && load(cur, data.page - 1)">ก่อนหน้า</button>
                                <span x-text="data ? ('หน้า ' + data.page + ' / ' + data.last_page + ' · ' + data.total + ' คน') : ''"></span>
                                <button type="button" class="tp-btn tp-btn-sm" :disabled="loading || !data || data.page >= data.last_page" @click="data && load(cur, data.page + 1)">ถัดไป</button>
                            </div>
                        </div>
                    </div>
                </section>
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

/**
 * ตัวสำรวจผังผู้บริหาร — โหลดทีละระดับ (บนสุด → ลูกนักธุรกิจตรง) จาก route แอดมิน
 * คำขอที่ตอบช้ากว่าคำขอใหม่ถูกทิ้ง (seq) กดสลับเร็ว ๆ แล้วรายชื่อไม่สลับผิดคน
 */
function mldMgTree(treeUrl, searchUrl, hasBusiness) {
    return {
        hasBusiness, data: null, cur: null, loading: false, err: '', seq: 0,
        q: '', hits: [], searching: false, sseq: 0,

        init() { if (this.hasBusiness) { this.load(null); } },

        async load(parent, page = 1) {
            const my = ++this.seq;
            this.loading = true; this.err = '';
            try {
                const url = new URL(treeUrl, location.origin);
                if (parent) { url.searchParams.set('parent', parent); }
                url.searchParams.set('page', page);
                const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const json = await res.json().catch(() => ({}));
                if (my !== this.seq) { return; }
                if (! res.ok || ! json.success) { throw new Error(json.message || 'โหลดผังไม่สำเร็จ ลองใหม่อีกครั้ง'); }
                this.data = json.data;
                this.cur = parent;
            } catch (e) {
                if (my === this.seq) { this.err = e.message || 'โหลดผังไม่สำเร็จ ลองใหม่อีกครั้ง'; }
            } finally {
                if (my === this.seq) { this.loading = false; }
            }
        },

        open(id) { this.q = ''; this.hits = []; this.load(id); },

        async search() {
            const q = this.q.trim();
            const my = ++this.sseq;
            if (q.length < 2) { this.hits = []; this.searching = false; return; }
            this.searching = true;
            try {
                const res = await fetch(searchUrl + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const json = await res.json().catch(() => ({}));
                if (my === this.sseq) { this.hits = (res.ok && json.success) ? json.data : []; }
            } catch (e) {
                if (my === this.sseq) { this.hits = []; }
            } finally {
                if (my === this.sseq) { this.searching = false; }
            }
        },

        ini(name) { return ((name || '?').trim().charAt(0) || '?').toUpperCase(); },
        baht(v) { return '฿' + Number(v || 0).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
        statusTh(s) { return ({ active: 'ใช้งาน', inactive: 'ไม่ใช้งาน', suspended: 'ระงับ' })[s] || s || '-'; },
    };
}
</script>
@endpush
