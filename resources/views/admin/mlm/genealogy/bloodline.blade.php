{{--
    สายเลือด (admin.mlm.genealogy.bloodline) · ธีม V4 นวลทองคำ

    แสดงเส้นทางจากบนสุดของสาย ลงมาถึงสมาชิกที่เลือก — เห็นว่าใครแนะนำต่อกันมา
    - เส้นทางเป็นแถวป้ายชื่อ (อ่านง่ายบนมือถือ) + ผังการ์ดซูม/เลื่อนได้
    - การ์ด: สถานะรักษายอด + PV เดือนนี้ + ป้ายมงกุฎ "นักธุรกิจ" · คนที่เลือกมีกรอบทอง
    - แตะการ์ด = แผงข้อมูล → ดูสายเลือดของคนนั้น / ผังใต้คนนั้น / โปรไฟล์
    - ไบนารี: ตัวเลือก "สายไบนารี" แสดงเฉพาะเมื่อเปิด binary_enabled

    ข้อมูล: Admin\MlmPlanController::treePageData()
    API:   admin.mlm.members.bloodline-data (?type=unilevel|binary)
    ตัววาด: public/assets/js/org-chart-viewer.js (ใช้ร่วมกับหน้าอื่น — หน้านี้ต่อยอดด้วย class GnOrg ไม่แก้ไฟล์เดิม)

    (2026-12-18) ย้ายจาก admin-v3 → admin-v4 · เลือกสมาชิกด้วยช่องค้นหาแทน dropdown 100 แถว
                 · ตัววาดจัดเป็นสายเดียว (children) เสมอ — เดิมเลือก Binary แล้วเห็นแค่คนบนสุด
                   เพราะ API สายเลือดส่ง children ทั้งสองแบบ แต่ตัววาดโหมด binary อ่าน left/right
                 · การ์ด/แผงข้อมูลภาษาไทย (เดิม Active / refs / View Details) · ข้อความผิดพลาดค้างในหน้าแทน alert()
--}}
@extends('layouts.admin-v4')

@section('title', 'สายเลือด · ผังผู้บริโภค (PV)')

@php
    $binaryEnabled = $binaryEnabled ?? false;
    $memberNotFound = $memberNotFound ?? null;

    $gnCurrent = 'admin.mlm.genealogy.bloodline';
    $gnViews = [
        ['admin.mlm.genealogy.index', 'ผังหลัก', 'fa-diagram-project', route('admin.mlm.genealogy.index')],
        ['admin.mlm.genealogy.workflow', 'ผังงาน', 'fa-sitemap', route('admin.mlm.genealogy.workflow')],
        ['admin.mlm.genealogy.bloodline', 'สายเลือด', 'fa-route', route('admin.mlm.genealogy.bloodline')],
        ['admin.mlm.genealogy.bloodline.workflow', 'สายเลือดแบบผังงาน', 'fa-share-nodes', route('admin.mlm.genealogy.bloodline.workflow')],
    ];
    $gnManagementUrl = $managementUrl ?? route('admin.mlm.reports.dashboard').'#mg';

    $gnCfg = [
        'members' => $memberSearchList ?? [],
        'focusId' => $focusMemberId ?? null,
        'binaryEnabled' => (bool) $binaryEnabled,
        'dataUrl' => route('admin.mlm.members.bloodline-data', ['member' => '__ID__']),
        'showUrl' => route('admin.mlm.members.show', ['member' => '__ID__']),
        'indexUrl' => route('admin.mlm.genealogy.index'),
    ];
@endphp

@push('styles')
<style>
/* ===== สายเลือด — คลาส gnp-* (ส่วนหน้า) / gnb-* (การ์ดบนผัง) ใช้ตัวแปรธีม V4 รองรับโหมดมืด ===== */
.gnp { --gnp-pv:#2f9b6c; --gnp-mg:#7b5bd6; --gnp-ok:#5aa07e; --gnp-warn:#e0a52e; --gnp-bad:#d9534f;
       display:flex; flex-direction:column; gap:16px; }

/* หัวหน้า + ตัวสลับมุมมอง */
.gnp-head { display:flex; flex-wrap:wrap; align-items:flex-end; justify-content:space-between; gap:14px; }
.gnp-crumb { font-size:11px; color:var(--ink2); font-weight:600; letter-spacing:.4px; }
.gnp-title { font-family:var(--tp-font-num); font-size:clamp(22px,4vw,28px); font-weight:800; margin:4px 0 0; }
.gnp-sub { font-size:12.5px; color:var(--ink2); margin:6px 0 0; max-width:720px; line-height:1.6; }
.gnp-views { display:flex; flex-wrap:wrap; gap:6px; padding:5px; border-radius:16px; box-shadow:var(--inset-sm); }
.gnp-view { display:inline-flex; align-items:center; justify-content:center; gap:7px; min-height:44px; padding:0 13px; border-radius:12px;
            font-size:12.5px; font-weight:600; color:var(--ink2); text-decoration:none; transition:box-shadow .15s ease, color .15s ease; }
.gnp-view:hover { color:var(--ink); }
.gnp-view.is-on { color:var(--deep1); background:var(--surf); box-shadow:var(--raise); }
.gnp-view--mg { color:var(--gnp-mg); }
.gnp-view--mg i { color:var(--accent1); }
@media (max-width: 640px) { .gnp-views { width:100%; } .gnp-view { flex:1 1 calc(50% - 6px); } }

/* แถบควบคุม */
.gnp-bar { position:relative; z-index:30; display:flex; flex-wrap:wrap; align-items:center; gap:10px; padding:12px; }
.gnp-search { position:relative; flex:1 1 260px; min-width:0; }
.gnp-search__box { display:flex; align-items:center; gap:10px; padding:0 14px; min-height:46px; }
.gnp-search__box > i { color:var(--ink2); font-size:13px; }
.gnp-search__box input { flex:1; min-width:0; min-height:44px; border:0; outline:0; background:transparent; color:var(--ink); font-family:inherit; font-size:13.5px; }
.gnp-search__box input::placeholder { color:var(--ink2); }
.gnp-drop { position:absolute; z-index:60; left:0; right:0; top:calc(100% + 8px); max-height:320px; overflow-y:auto; padding:6px;
            border-radius:16px; background:var(--surf); box-shadow:var(--card-shadow); }
.gnp-opt { width:100%; display:flex; align-items:center; gap:10px; min-height:48px; padding:6px 10px; border:0; border-radius:12px;
           background:transparent; color:var(--ink); font-family:inherit; text-align:left; cursor:pointer; }
.gnp-opt:hover, .gnp-opt:focus-visible { box-shadow:var(--inset-sm); outline:0; }
.gnp-av { flex:none; width:34px; height:34px; border-radius:11px; display:grid; place-items:center; color:#fff; font-weight:700; font-size:13px;
          background:linear-gradient(135deg, var(--accent1), var(--accent2)); }
.gnp-opt__txt { flex:1; min-width:0; }
.gnp-opt__txt b, .gnp-opt__txt small { display:block; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.gnp-opt__txt b { font-size:13px; }
.gnp-opt__txt small { font-size:11px; color:var(--ink2); font-family:var(--tp-font-num); }
.gnp-drop__empty { margin:0; padding:12px; font-size:12.5px; color:var(--ink2); line-height:1.6; }
.gnp-pill-xs { font-size:9.5px; padding:3px 8px; flex:none; }
.gnp-seg { display:inline-flex; gap:4px; padding:4px; border-radius:14px; box-shadow:var(--inset-sm); }
.gnp-seg button { min-height:40px; padding:0 14px; border:0; border-radius:11px; background:transparent; color:var(--ink2);
                  font-family:inherit; font-size:12.5px; font-weight:700; cursor:pointer; }
.gnp-seg button.is-on { background:var(--surf); color:var(--gnp-pv); box-shadow:var(--raise); }
.gnp-tag { display:inline-flex; align-items:center; gap:7px; min-height:44px; padding:0 14px; border-radius:14px; box-shadow:var(--inset-sm);
           font-size:12.5px; font-weight:700; color:var(--gnp-pv); }

/* คำอธิบายสัญลักษณ์ + กล่องแจ้งเตือน */
.gnp-legend { display:flex; flex-wrap:wrap; align-items:center; gap:6px 14px; margin:0; font-size:12px; color:var(--ink2); }
.gnp-legend > span { display:inline-flex; align-items:center; gap:6px; }
.gnp-dot { display:inline-block; width:8px; height:8px; border-radius:50%; background:var(--ink2); }
.gnp-dot.is-active { background:var(--gnp-ok); }
.gnp-dot.is-grace { background:var(--gnp-warn); }
.gnp-dot.is-inactive { background:var(--gnp-bad); }
.gnp-note { display:flex; align-items:flex-start; gap:10px; margin:0; padding:12px 14px; border-radius:15px; box-shadow:var(--inset-sm);
            font-size:12.5px; line-height:1.6; overflow-wrap:anywhere; }
.gnp-note > i { color:var(--gnp-warn); margin-top:3px; }

/* เส้นทางจากบนสุด → คนที่เลือก (แถวป้ายชื่อ) */
.gnp-path { padding:14px 16px; }
.gnp-path__h { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:6px 12px; margin:0 0 10px; font-size:13.5px; font-weight:700; }
.gnp-path__h small { font-weight:500; font-size:11.5px; color:var(--ink2); }
.gnp-path ol { list-style:none; margin:0; padding:0; display:flex; flex-wrap:wrap; align-items:center; gap:6px; }
.gnp-path li { display:inline-flex; align-items:center; gap:6px; min-width:0; }
.gnp-path li + li::before { content:'\203A'; color:var(--ink2); font-size:15px; }
.gnp-path button { display:inline-flex; align-items:center; gap:6px; max-width:220px; min-height:40px; padding:0 12px; border:0; border-radius:11px; cursor:pointer;
                   font-family:inherit; font-size:12px; font-weight:600; color:var(--ink); background:var(--surf); box-shadow:var(--raise); }
.gnp-path button span { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; min-width:0; }
.gnp-path button i { color:var(--accent1); flex:none; }
.gnp-path button.is-target { color:#fff; background:linear-gradient(135deg, var(--accent1), var(--accent2)); }
.gnp-path button.is-target i { color:#fff; }

/* พื้นที่ผัง */
.gnp-stage { position:relative; height:calc(100vh - 340px); min-height:520px; border-radius:22px; overflow:hidden; box-shadow:var(--inset); background:var(--surf); }
@media (max-width: 768px) { .gnp-stage { height:calc(100vh - 210px); min-height:440px; } }
.gnp-canvas { position:absolute; inset:0; }
.gnp-empty { position:absolute; inset:0; z-index:30; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:10px;
             padding:20px; text-align:center; color:var(--ink2); font-size:13px; background:var(--surf); }
.gnp-empty > i { font-size:34px; opacity:.5; }
.gnp-err { position:absolute; left:12px; right:12px; bottom:12px; z-index:45; display:flex; flex-wrap:wrap; align-items:center; gap:8px 12px;
           padding:10px 12px 10px 14px; border-radius:15px; background:var(--surf); box-shadow:var(--card-shadow); font-size:12.5px; }
.gnp-err > i { color:var(--gnp-bad); }
.gnp-err > span { flex:1 1 200px; min-width:0; }
.gnp-err .tp-btn { min-height:44px; }

/* แผงรายละเอียดสมาชิก */
.gnp-panel { position:absolute; top:0; right:0; bottom:0; z-index:50; width:min(100%, 360px); padding:10px; }
.gnp-panel__in { height:100%; display:flex; flex-direction:column; border-radius:20px; overflow:hidden; background:var(--surf); box-shadow:var(--card-shadow); }
.gnp-panel__head { position:relative; display:flex; align-items:center; gap:14px; padding:18px 58px 14px 18px; }
.gnp-panel__x { position:absolute; top:10px; right:10px; width:44px; height:44px; border:0; border-radius:13px; cursor:pointer;
                color:var(--ink2); background:var(--surf); box-shadow:var(--raise); }
.gnp-panel__av { flex:none; width:58px; height:58px; border-radius:18px; display:grid; place-items:center; color:#fff; font-size:22px; font-weight:800;
                 background:linear-gradient(135deg, var(--accent1), var(--accent2)); box-shadow:var(--raise); }
.gnp-panel__who { min-width:0; }
.gnp-panel__name { margin:0; font-size:17px; font-weight:800; line-height:1.3; overflow-wrap:anywhere;
                   display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; }
.gnp-panel__code { font-family:var(--tp-font-num); font-size:11.5px; color:var(--ink2); }
.gnp-panel__pills { display:flex; flex-wrap:wrap; gap:6px; margin-top:7px; }
.gnp-st { color:#fff; }
.gnp-st.is-active { background:var(--gnp-ok); }
.gnp-st.is-grace { background:var(--gnp-warn); }
.gnp-st.is-inactive { background:var(--gnp-bad); }
.gnp-panel__body { flex:1; overflow-y:auto; display:flex; flex-direction:column; gap:14px; padding:0 18px 14px; }
.gnp-stats { display:grid; grid-template-columns:1fr 1fr; gap:9px; }
.gnp-stat { padding:11px 12px; border-radius:14px; box-shadow:var(--inset-sm); min-width:0; }
.gnp-stat small { display:block; font-size:11px; color:var(--ink2); }
.gnp-stat b { display:block; margin-top:2px; font-family:var(--tp-font-num); font-size:17px; font-weight:800; color:var(--deep1); overflow:hidden; text-overflow:ellipsis; }
.gnp-panel__foot { display:flex; flex-direction:column; gap:8px; padding:12px 18px 16px; }
.gnp-panel__foot .tp-btn { width:100%; min-height:44px; text-decoration:none; }

/* อธิบายสั้นๆ */
.gnp-info { display:grid; grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:14px; }
.gnp-info__item { display:flex; gap:12px; align-items:flex-start; }
.gnp-info__item .tp-tile { width:40px; height:40px; border-radius:12px; font-size:16px; }
.gnp-info__item b { display:block; font-size:13.5px; }
.gnp-info__item p { margin:3px 0 0; font-size:12px; line-height:1.6; color:var(--ink2); }

/* ===== ตัววาด OrgChartViewer — ทับสีเดิมด้วยตัวแปรธีม (specificity 3 คลาส ชนะสไตล์ในตัววาด รวมถึง .dark) ===== */
.gnp .gnp-stage .n8n-chart-wrapper { --n8n-bg:var(--surf); --n8n-node-bg:color-mix(in srgb, var(--sl) 55%, var(--surf)); --n8n-text:var(--ink);
       --n8n-text-muted:var(--ink2); --n8n-border:color-mix(in srgb, var(--ink2) 28%, transparent); --n8n-primary:var(--accent2);
       min-height:0; border-radius:0; font-family:var(--tp-font); }
.gnp .gnp-stage .n8n-loading { background:color-mix(in srgb, var(--surf) 88%, transparent); }
.gnp .gnp-stage .n8n-loading p { color:var(--ink2); }
.gnp .gnp-stage .n8n-connection { stroke:color-mix(in srgb, var(--gnp-pv) 70%, transparent); }
.gnp .gnp-stage .n8n-ctrl-btn { width:40px; height:40px; }
.dark .gnp .n8n-minimap-canvas { filter:invert(1) hue-rotate(180deg); opacity:.85; }
/* การ์ดสมาชิก (วาดเองใน GnOrg.drawNode) */
.gnb-node { cursor:pointer; }
.gnb-card { box-sizing:border-box; width:100%; height:100%; display:flex; flex-direction:column; justify-content:space-between; gap:4px; padding:8px 10px 8px 13px;
            border-radius:14px; overflow:hidden; position:relative; color:var(--ink); font-family:var(--tp-font);
            background:color-mix(in srgb, var(--sl) 55%, var(--surf)); border:1.5px solid color-mix(in srgb, var(--ink2) 30%, transparent);
            transition:border-color .2s ease, transform .2s ease; }
.gnb-card::before { content:''; position:absolute; left:0; top:10px; bottom:10px; width:4px; border-radius:3px; background:var(--ink2); }
.gnb-card--active::before { background:var(--gnp-ok); }
.gnb-card--grace::before { background:var(--gnp-warn); }
.gnb-card--inactive::before { background:var(--gnp-bad); }
.gnb-node:hover .gnb-card { border-color:var(--accent1); transform:translateY(-2px); }
.gnb-card.is-biz { border-color:color-mix(in srgb, var(--accent1) 70%, transparent); }
.gnb-card.is-target { border:2.5px solid var(--accent2); box-shadow:0 0 0 3px color-mix(in srgb, var(--accent1) 25%, transparent); }
.gnb-top { display:flex; align-items:center; justify-content:space-between; gap:6px; min-width:0; }
.gnb-st { font-size:10px; font-weight:700; white-space:nowrap; color:var(--ink2); }
.gnb-card--active .gnb-st { color:var(--gnp-ok); }
.gnb-card--grace .gnb-st { color:var(--gnp-warn); }
.gnb-card--inactive .gnb-st { color:var(--gnp-bad); }
.gnb-biz { display:inline-flex; align-items:center; gap:3px; padding:2px 7px; border-radius:999px; font-size:9.5px; font-weight:800; line-height:1.3;
           white-space:nowrap; color:#fff; background:linear-gradient(135deg, var(--accent1), var(--accent2)); }
.gnb-who { display:flex; align-items:center; gap:8px; min-width:0; }
.gnb-av { flex:none; width:30px; height:30px; border-radius:9px; display:grid; place-items:center; color:#fff; font-size:12px; font-weight:800;
          background:linear-gradient(135deg, var(--accent1), var(--deep2)); }
.gnb-txt { min-width:0; flex:1; }
.gnb-txt b, .gnb-txt small { display:block; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.gnb-txt b { font-size:13px; }
.gnb-txt small { font-family:var(--tp-font-num); font-size:10.5px; color:var(--ink2); }
.gnb-meta { display:flex; flex-wrap:wrap; gap:2px 10px; font-size:10.5px; color:var(--ink2); }
.gnb-meta b { font-family:var(--tp-font-num); color:var(--gnp-pv); }
.gnp .gnb-port { fill:var(--surf); stroke:var(--gnp-pv); stroke-width:2; }
.gnp .gnb-port--out { fill:var(--gnp-pv); stroke:var(--surf); }
.gnp .gnb-you { fill:var(--deep2); font-family:var(--tp-font); font-size:12px; font-weight:800; }
</style>
@endpush

@section('content')
<div class="gnp" x-data="gnBloodPage(@js($gnCfg))">

    {{-- ================= หัวหน้า + สลับมุมมอง ================= --}}
    <header class="gnp-head">
        <div>
            <div class="gnp-crumb">หลังบ้าน · ระบบ MLM · ผัง</div>
            <h1 class="gnp-title">สายเลือด</h1>
            <p class="gnp-sub">เส้นทางจากบนสุดของสาย ลงมาถึงสมาชิกที่เลือก ในผังผู้บริโภค (PV) — เห็นว่าใครแนะนำต่อกันมาจนถึงคนนี้</p>
        </div>
        <nav class="gnp-views" aria-label="สลับมุมมองผัง">
            @foreach($gnViews as [$gnRoute, $gnLabel, $gnIcon, $gnUrl])
                <a href="{{ $gnUrl }}" :href="viewUrl(@js($gnUrl))"
                   class="gnp-view {{ $gnRoute === $gnCurrent ? 'is-on' : '' }}"
                   @if($gnRoute === $gnCurrent) aria-current="page" @endif>
                    <i class="fas {{ $gnIcon }}" aria-hidden="true"></i> {{ $gnLabel }}
                </a>
            @endforeach
            <a href="{{ $gnManagementUrl }}" class="gnp-view gnp-view--mg"><i class="fas fa-crown" aria-hidden="true"></i> ผังผู้บริหาร</a>
        </nav>
    </header>

    @if($memberNotFound)
        <p class="gnp-note" role="status">
            <i class="fas fa-circle-info" aria-hidden="true"></i>
            <span>ไม่พบสมาชิก “{{ $memberNotFound }}” — แสดงสมาชิกล่าสุดแทน ลองค้นด้วยรหัสสมาชิกเต็ม หรือเลือกจากช่องค้นหาด้านล่าง</span>
        </p>
    @endif

    {{-- ================= แถบควบคุม ================= --}}
    <section class="tp-card gnp-bar" aria-label="ตัวควบคุมสายเลือด">
        <div class="gnp-search" @click.outside="searchOpen = false">
            <label class="tp-well gnp-search__box">
                <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
                <input type="search" x-model="search" autocomplete="off" aria-label="ค้นหาสมาชิก"
                       placeholder="ค้นหาชื่อ หรือ รหัสสมาชิก…"
                       @focus="searchOpen = true" @input="searchOpen = true"
                       @keydown.enter.prevent="pickFirst()" @keydown.escape="searchOpen = false">
            </label>
            <div class="gnp-drop" x-show="searchOpen" x-cloak x-transition.opacity role="listbox" aria-label="ผลการค้นหาสมาชิก">
                <template x-for="m in filteredMembers().slice(0, 30)" :key="m.id">
                    <button type="button" class="gnp-opt" role="option" @click="pickMember(m)">
                        <span class="gnp-av" x-text="initial(m.name)"></span>
                        <span class="gnp-opt__txt"><b x-text="m.name"></b><small x-text="m.code"></small></span>
                        <span class="tp-pill tp-pill-gold gnp-pill-xs" x-show="m.business"><i class="fas fa-crown" aria-hidden="true"></i> นักธุรกิจ</span>
                    </button>
                </template>
                <p class="gnp-drop__empty" x-show="!filteredMembers().length" x-text="emptyHint()"></p>
            </div>
        </div>

        {{-- สายที่ดู: สายผู้แนะนำ (ผังผู้บริโภค PV) เป็นค่าเริ่มต้น · สายไบนารีเฉพาะเมื่อเปิดใช้ --}}
        @if($binaryEnabled)
            <div class="gnp-seg" role="group" aria-label="เลือกสาย">
                <button type="button" :class="treeType === 'unilevel' && 'is-on'" :aria-pressed="String(treeType === 'unilevel')" @click="setTreeType('unilevel')">ผังผู้บริโภค (PV)</button>
                <button type="button" :class="treeType === 'binary' && 'is-on'" :aria-pressed="String(treeType === 'binary')" @click="setTreeType('binary')">สายไบนารี</button>
            </div>
        @else
            <span class="gnp-tag"><i class="fas fa-leaf" aria-hidden="true"></i> ผังผู้บริโภค (PV)</span>
        @endif
    </section>

    {{-- คำอธิบายสัญลักษณ์ (บรรทัดเดียว) --}}
    <p class="gnp-legend">
        <span><span class="tp-pill tp-pill-gold gnp-pill-xs"><i class="fas fa-crown" aria-hidden="true"></i> นักธุรกิจ</span> อยู่ในผังผู้บริหารด้วย · การ์ดไม่มีป้าย = ผู้บริโภค</span>
        <span><i class="gnp-dot is-active"></i>รักษายอด</span>
        <span><i class="gnp-dot is-grace"></i>ผ่อนผัน</span>
        <span><i class="gnp-dot is-inactive"></i>ไม่รักษายอด</span>
        <span>กรอบทอง = คนที่เลือก</span>
    </p>

    {{-- ================= เส้นทาง (แถวป้ายชื่อ) ================= --}}
    <section class="tp-card gnp-path" x-show="path.length" x-cloak aria-label="เส้นทางสายเลือด">
        <h2 class="gnp-path__h">
            <span><i class="fas fa-route" aria-hidden="true"></i> เส้นทางจากบนสุด</span>
            <small x-text="pathSummary()"></small>
        </h2>
        <ol>
            <template x-for="(p, i) in path" :key="p.id">
                <li>
                    <button type="button" :class="p.is_target && 'is-target'" :title="p.name + (p.member_code ? ' · ' + p.member_code : '')" @click="selected = p.data">
                        <i class="fas fa-crown" aria-hidden="true" x-show="p.business"></i>
                        <span x-text="p.name"></span>
                    </button>
                </li>
            </template>
        </ol>
    </section>

    {{-- ================= ผัง ================= --}}
    <section class="gnp-stage" aria-label="ผังสายเลือด">
        <div id="bloodline-container" class="gnp-canvas"></div>

        <div class="gnp-empty" x-show="!members.length" x-cloak>
            <i class="fas fa-users-slash" aria-hidden="true"></i>
            <p>ยังไม่มีสมาชิก MLM ในระบบ — สายเลือดจะแสดงเมื่อมีสมาชิก</p>
        </div>

        <div class="gnp-err" x-show="loadError" x-cloak role="alert">
            <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
            <span x-text="loadError"></span>
            <button type="button" class="tp-btn tp-btn-sm" @click="retry()" x-show="pendingId"><i class="fas fa-rotate-right" aria-hidden="true"></i> ลองใหม่</button>
        </div>

        {{-- แผงรายละเอียด --}}
        <aside class="gnp-panel" x-show="selected" x-cloak x-transition.opacity.duration.200ms aria-label="ข้อมูลสมาชิก">
            <div class="gnp-panel__in">
                <div class="gnp-panel__head">
                    <button type="button" class="gnp-panel__x" @click="selected = null" aria-label="ปิด"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                    <span class="gnp-panel__av" x-text="initial(selected && selected.name)"></span>
                    <div class="gnp-panel__who">
                        <h3 class="gnp-panel__name" :title="selected && selected.name" x-text="(selected && selected.name) || 'ไม่ระบุชื่อ'"></h3>
                        <div class="gnp-panel__code" x-text="selected && selected.member_code"></div>
                        <div class="gnp-panel__pills">
                            <span class="tp-pill tp-pill-gold" x-show="isBusiness(selected)"><i class="fas fa-crown" aria-hidden="true"></i> นักธุรกิจ</span>
                            <span class="tp-pill tp-pill-soft" x-show="!isBusiness(selected)">ผู้บริโภค</span>
                            <span class="tp-pill gnp-st" :class="statusOf(selected).cls" x-text="statusOf(selected).label"></span>
                            <span class="tp-pill tp-pill-soft" x-show="selected && selected.rank_name" x-text="selected && selected.rank_name"></span>
                        </div>
                    </div>
                </div>
                <div class="gnp-panel__body">
                    <div class="gnp-stats">
                        <div class="gnp-stat"><small>PV สะสม</small><b x-text="fmt(selected && selected.total_pv)"></b></div>
                        <div class="gnp-stat"><small>PV เดือนนี้</small><b x-text="fmt(selected && selected.monthly_pv)"></b></div>
                        <div class="gnp-stat"><small>แนะนำตรง</small><b x-text="fmt(selected && selected.direct_referrals)"></b></div>
                        <div class="gnp-stat"><small>ทีมทั้งหมด</small><b x-text="fmt(selected && selected.total_team_members)"></b></div>
                    </div>
                </div>
                <div class="gnp-panel__foot">
                    <button type="button" class="tp-btn tp-btn-primary" @click="openBloodline(selected)" x-show="selected && !selected.is_target">
                        <i class="fas fa-route" aria-hidden="true"></i> ดูสายเลือดของคนนี้
                    </button>
                    <a class="tp-btn" :href="linkWithMember(cfgUrl('indexUrl'), selected && selected.id)"><i class="fas fa-diagram-project" aria-hidden="true"></i> ดูผังใต้คนนี้</a>
                    <a class="tp-btn" :href="memberShowUrl(selected)"><i class="fas fa-id-card" aria-hidden="true"></i> โปรไฟล์สมาชิก</a>
                </div>
            </div>
        </aside>
    </section>

    {{-- ================= อธิบายสั้นๆ ================= --}}
    <section class="tp-card gnp-info" aria-label="สายเลือดคืออะไร">
        <div class="gnp-info__item">
            <span class="tp-tile"><i class="fas fa-route" aria-hidden="true"></i></span>
            <div>
                <b>สายเลือด</b>
                <p>ไล่ขึ้นจากคนที่เลือกไปหาผู้แนะนำทีละชั้นจนถึงบนสุด — ใช้ตรวจว่าสมาชิกมาจากสายไหน ใครแนะนำต่อกันมา</p>
            </div>
        </div>
        <div class="gnp-info__item">
            <span class="tp-tile"><i class="fas fa-diagram-project" aria-hidden="true"></i></span>
            <div>
                <b>ผังหลัก / ผังงาน</b>
                <p>ไล่ลงจากคนที่เลือก — แสดงทีมที่อยู่ใต้คนนั้น ว่ามีใครบ้าง กี่ชั้น</p>
            </div>
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/js/org-chart-viewer.js') }}"></script>
<script>
/** escape ข้อความก่อนใส่ใน HTML/attribute (รวม " และ ') */
function gnEsc(s) {
    return String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

/** ชื่อสมาชิก — API ส่ง 'Unknown' เมื่อไม่มีผู้ใช้ผูกอยู่ → แสดงเป็นไทย */
function gnName(d) {
    const s = d && d.name;
    return !s || s === 'Unknown' ? 'ไม่ระบุชื่อ' : s;
}

/** แก้ชื่อทั้งสายให้เป็นไทย (สายเลือดเป็นเส้นเดียว แต่ไล่ children ทั้งหมดเผื่อไว้) */
function gnNormalize(n, depth = 0) {
    if (!n || typeof n !== 'object' || depth > 200) return n;
    n.name = gnName(n);
    if (Array.isArray(n.children)) n.children.forEach((c) => gnNormalize(c, depth + 1));
    return n;
}

/** สถานะรักษายอด → คีย์สี + ป้ายไทย */
function gnStatus(d) {
    const s = d && (d.retention_status || d.status);
    if (s === 'active') return { key: 'active', label: 'รักษายอด' };
    if (s === 'grace_period') return { key: 'grace', label: 'ผ่อนผัน' };
    if (s === 'suspended') return { key: 'inactive', label: 'ถูกระงับ' };
    return { key: 'inactive', label: 'ไม่รักษายอด' };
}

function gnFmt(v) {
    const n = parseFloat(v) || 0;
    if (n >= 1000000) return (n / 1000000).toFixed(1) + 'M';
    if (n >= 1000) return (n / 1000).toFixed(1) + 'K';
    return n % 1 === 0 ? n.toLocaleString('th-TH') : n.toFixed(1);
}

function gnIsSmall() { return window.innerWidth < 768; }

/** เรียก API แบบไม่โยน error — คืน { ok, data } หรือ { ok:false, error(ไทย), aborted } */
async function gnFetchJson(url, signal) {
    let res;
    try {
        res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal });
    } catch (e) {
        if (e && e.name === 'AbortError') return { ok: false, aborted: true };
        return { ok: false, error: 'เชื่อมต่อเซิร์ฟเวอร์ไม่ได้ — ตรวจอินเทอร์เน็ตแล้วกดลองใหม่' };
    }
    if (res.status === 401 || res.status === 419) return { ok: false, error: 'เซสชันหมดอายุ — กรุณาเข้าสู่ระบบใหม่' };
    if (res.status === 403) return { ok: false, error: 'บัญชีนี้ไม่มีสิทธิ์ดูผังสมาชิก' };
    if (res.status === 404) return { ok: false, error: 'ไม่พบสมาชิกคนนี้ (อาจถูกลบไปแล้ว)' };
    let json = null;
    try { json = await res.json(); } catch (e) { json = null; }
    if (!res.ok || !json || !json.success || !json.data) {
        return { ok: false, error: 'โหลดสายเลือดไม่สำเร็จ' + (res.ok ? '' : ' (รหัส ' + res.status + ')') + ' — กดลองใหม่อีกครั้ง' };
    }
    return { ok: true, data: json.data };
}

/**
 * ตัววาดสายเลือด — ต่อยอด OrgChartViewer (ไฟล์ใช้ร่วม) โดยไม่แก้ไฟล์เดิม:
 *  - ป้ายในตัววาดเป็นภาษาไทย · การ์ดใช้สีธีม V4 + ป้าย "นักธุรกิจ" + ป้าย "คนที่เลือก"
 *  - แตะการ์ด → ส่งให้แผงข้อมูลของหน้า (ไม่ใช้ modal ภาษาอังกฤษของตัววาด)
 */
function gnMakeOrg(el, options) {
    if (typeof window.OrgChartViewer === 'undefined' || !el) return null;
    if (!window.GnOrg) {
        window.GnOrg = class extends window.OrgChartViewer {
            createDOM() {
                super.createDOM();
                const labels = this.container.querySelectorAll('.n8n-stat-label');
                if (labels[0]) labels[0].textContent = 'คน';
                if (labels[1]) labels[1].textContent = 'ชั้น';
                // เปลี่ยนเฉพาะข้อความ (คงไอคอน svg ไว้)
                const mini = this.container.querySelector('.n8n-minimap-title');
                const miniText = mini && Array.from(mini.childNodes).reverse().find((t) => t.nodeType === 3 && t.textContent.trim());
                if (miniText) miniText.textContent = ' ภาพรวม';
                const help = this.container.querySelector('.n8n-help');
                if (help) help.innerHTML = '<div class="n8n-help-item"><kbd>ล้อเมาส์</kbd> ซูม</div>'
                    + '<div class="n8n-help-item"><kbd>ลาก</kbd> เลื่อน</div>'
                    + '<div class="n8n-help-item"><kbd>แตะการ์ด</kbd> ดูข้อมูล</div>';
                const loadingText = this.container.querySelector('.n8n-loading p');
                if (loadingText) loadingText.textContent = 'กำลังโหลดสายเลือด…';
            }

            drawNode(node, x, y) {
                const w = this.options.nodeWidth;
                const h = this.options.nodeHeight;
                const st = gnStatus(node);
                const biz = node.member_type === 'business';
                const name = node.name || 'ไม่ระบุชื่อ';
                const initial = (name.trim().charAt(0) || '?').toUpperCase();

                const g = document.createElementNS('http://www.w3.org/2000/svg', 'g');
                g.setAttribute('class', 'n8n-node gnb-node');
                g.setAttribute('transform', `translate(${x - w / 2}, ${y})`);
                g.innerHTML = `
                    <foreignObject width="${w}" height="${h}">
                        <div xmlns="http://www.w3.org/1999/xhtml" class="gnb-card gnb-card--${st.key}${biz ? ' is-biz' : ''}${node.is_target ? ' is-target' : ''}">
                            <div class="gnb-top">
                                <span class="gnb-st">● ${st.label}</span>
                                ${biz ? '<span class="gnb-biz"><i class="fas fa-crown" aria-hidden="true"></i> นักธุรกิจ</span>' : ''}
                            </div>
                            <div class="gnb-who">
                                <span class="gnb-av">${gnEsc(initial)}</span>
                                <span class="gnb-txt"><b title="${gnEsc(name)}">${gnEsc(name)}</b><small>${gnEsc(node.member_code || '')}</small></span>
                            </div>
                            <div class="gnb-meta">
                                <span title="PV เดือนนี้"><b>${gnFmt(node.monthly_pv)}</b> PV</span>
                                <span><b>${gnFmt(node.direct_referrals)}</b> แนะนำตรง</span>
                            </div>
                        </div>
                    </foreignObject>
                    <circle class="gnb-port" cx="${w / 2}" cy="0" r="5"/>
                    <circle class="gnb-port gnb-port--out" cx="${w / 2}" cy="${h}" r="5"/>
                    ${node.is_target ? `<text class="gnb-you" x="${w / 2}" y="${h + 24}" text-anchor="middle">▲ คนที่เลือก</text>` : ''}`;

                // แตะ/คลิก = เปิดแผงข้อมูล (ไม่นับตอนลากเลื่อนผัง)
                g.addEventListener('click', (e) => {
                    e.stopPropagation();
                    if (this.hasDragged) return;
                    this.showNodeDetail(node);
                });
                g.addEventListener('touchend', (e) => {
                    if (!this.hasDragged && e.changedTouches.length === 1) {
                        e.preventDefault();
                        e.stopPropagation();
                        this.isDragging = false;
                        this.showNodeDetail(node);
                    }
                });

                this.nodesGroup.appendChild(g);
            }

            showNodeDetail(node) {
                if (this.isFullscreen && typeof this.exitFullscreen === 'function') this.exitFullscreen();
                if (typeof this.options.onNodeClick === 'function') this.options.onNodeClick(node);
            }
        };
    }
    return new window.GnOrg(el, options);
}

/**
 * Alpine component หน้าสายเลือด
 * ตัววาด / AbortController เก็บใน closure (ไม่ใส่ใน state ของ Alpine)
 */
function gnBloodPage(cfg) {
    let viewer = null;
    let ctrl = null;
    let seq = 0;
    let small = gnIsSmall();

    const sizes = () => ({
        nodeWidth: small ? 168 : 210,
        nodeHeight: small ? 104 : 110,
        horizontalSpacing: small ? 20 : 40,
        verticalSpacing: small ? 140 : 150,
    });

    /** ข้อมูลโหนดล้วน (ตัด children ออก) สำหรับแผงข้อมูล */
    const plain = (n) => {
        const d = {};
        Object.keys(n || {}).forEach((k) => { if (k !== 'children') d[k] = n[k]; });
        return d;
    };

    return {
        members: cfg.members || [],
        binaryEnabled: !!cfg.binaryEnabled,
        search: '',
        searchOpen: false,
        treeType: 'unilevel',
        currentId: null,
        pendingId: null,
        path: [],
        loadError: '',
        selected: null,

        // Alpine เรียก init() ให้เองครั้งเดียว
        init() {
            // สายเลือดเป็นเส้นเดียวลงมา (API ส่ง children ทั้งสองแบบ) → จัดผังแบบ unilevel เสมอ
            viewer = gnMakeOrg(document.getElementById('bloodline-container'), Object.assign({
                treeType: 'unilevel',
                maxDepth: 50,
                onNodeClick: (node) => { this.selected = plain(node); },
            }, sizes()));
            if (!viewer) {
                this.loadError = 'เปิดตัววาดผังไม่สำเร็จ กรุณารีเฟรชหน้า';
                return;
            }

            const start = cfg.focusId || (this.members[0] && this.members[0].id);
            if (start) this.load(start);
            else viewer.hideLoading();

            let t = null;
            window.addEventListener('resize', () => {
                clearTimeout(t);
                t = setTimeout(() => {
                    if (!viewer || !viewer.data) return;
                    small = gnIsSmall();
                    Object.assign(viewer.options, sizes());
                    viewer.nodeCount = 0;
                    viewer.maxDepthReached = 0;
                    viewer.nodePositions.clear();
                    viewer.render();
                    this.fit();
                }, 250);
            });
        },

        // ---------- ค้นหาสมาชิก ----------
        filteredMembers() {
            const q = this.search.trim().toLowerCase();
            if (!q) return this.members;
            return this.members.filter((m) =>
                (m.name || '').toLowerCase().includes(q) || (m.code || '').toLowerCase().includes(q));
        },

        emptyHint() {
            if (!this.members.length) return 'ยังไม่มีสมาชิกในระบบ';
            return 'ไม่พบ “' + this.search.trim() + '” ในสมาชิกล่าสุด 100 คน — กด Enter เพื่อค้นด้วยรหัสสมาชิกทั้งระบบ';
        },

        pickMember(m) {
            this.search = '';
            this.searchOpen = false;
            this.load(m.id);
        },

        pickFirst() {
            const q = this.search.trim();
            if (!q) return;
            const list = this.filteredMembers();
            if (list.length) {
                this.pickMember(list[0]);
                return;
            }
            window.location.href = window.location.pathname + '?member=' + encodeURIComponent(q);
        },

        // ---------- โหลดสายเลือด ----------
        async load(id) {
            if (!viewer || !id) return;
            this.selected = null;
            this.loadError = '';
            this.pendingId = id;

            if (ctrl) ctrl.abort();
            ctrl = new AbortController();
            const mySeq = ++seq;

            viewer.showLoading();
            const url = cfg.dataUrl.replace('__ID__', encodeURIComponent(id)) + '?type=' + encodeURIComponent(this.treeType);
            const res = await gnFetchJson(url, ctrl.signal);
            if (mySeq !== seq) return; // มีคำขอใหม่กว่าแซงไปแล้ว

            if (!res.ok) {
                viewer.hideLoading();
                if (!res.aborted) this.loadError = res.error;
                return;
            }

            gnNormalize(res.data);
            viewer.setData(res.data);
            this.fit();
            this.path = this.buildPath(res.data);
            const target = this.path.length ? this.path[this.path.length - 1] : null;
            this.currentId = target ? target.id : id;
            this.syncUrl(this.currentId);
        },

        /** ผังยาวเกินจอ → ย่อให้เห็นทั้งสาย · สั้น = คงขนาดจริง (อ่านง่ายกว่า) */
        fit() {
            if (!viewer || !viewer.data) return;
            const rect = viewer.canvas.getBoundingClientRect();
            const b = viewer.calculateBounds();
            if (b.height + 160 > rect.height || b.width + 80 > rect.width) viewer.fitToScreen();
            else viewer.resetView();
        },

        /** ไล่จากบนสุดตาม children[0] จนถึงคนที่เลือก */
        buildPath(root) {
            const out = [];
            let n = root;
            let guard = 0;
            while (n && guard < 200) {
                out.push({
                    id: n.id,
                    name: n.name || 'ไม่ระบุชื่อ',
                    member_code: n.member_code || '',
                    business: n.member_type === 'business',
                    is_target: !!n.is_target,
                    data: plain(n),
                });
                n = Array.isArray(n.children) && n.children.length ? n.children[0] : null;
                guard++;
            }
            return out;
        },

        pathSummary() {
            const up = this.path.length - 1;
            if (up <= 0) return 'คนนี้อยู่บนสุดของสาย (ไม่มีผู้แนะนำ)';
            return 'ห่างจากบนสุด ' + up + ' ชั้น';
        },

        retry() { if (this.pendingId) this.load(this.pendingId); },

        setTreeType(type) {
            if (!this.binaryEnabled && type !== 'unilevel') return;
            if (this.treeType === type) return;
            this.treeType = type;
            const id = this.currentId || this.pendingId;
            if (id) this.load(id);
        },

        openBloodline(node) {
            if (node && node.id) this.load(node.id);
        },

        // ---------- ลิงก์ ----------
        cfgUrl(key) { return cfg[key]; },

        linkWithMember(base, id) { return id ? base + '?member=' + encodeURIComponent(id) : base; },

        viewUrl(base) { return this.linkWithMember(base, this.currentId); },

        syncUrl(id) {
            try {
                history.replaceState(null, '', window.location.pathname + '?member=' + encodeURIComponent(id));
            } catch (e) { /* แก้ URL ไม่ได้ก็ใช้งานต่อได้ */ }
        },

        memberShowUrl(node) {
            return node && node.id ? cfg.showUrl.replace('__ID__', encodeURIComponent(node.id)) : '#';
        },

        // ---------- แสดงผล ----------
        isBusiness(node) { return !!node && node.member_type === 'business'; },

        statusOf(node) {
            const s = gnStatus(node);
            return { cls: 'is-' + s.key, label: s.label };
        },

        initial(name) { return ((name || '?').trim().charAt(0) || '?').toUpperCase(); },

        fmt(v) { return gnFmt(v); },
    };
}
</script>
@endpush
