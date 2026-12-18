{{--
    ผังงาน — ผังผู้บริโภค (PV) แบบลากโหนดได้อิสระ (admin.mlm.genealogy.workflow) · ธีม V4 นวลทองคำ

    - การ์ดสมาชิกบนผังงาน: สถานะรักษายอด + PV + ป้ายมงกุฎ "นักธุรกิจ"
    - ลากการ์ด / แพน / ซูม / เต็มจอ / เลือกหลายใบ (Shift+ลาก) — ตำแหน่งที่ลากไม่บันทึกลงระบบ
    - แตะการ์ด = แผงข้อมูล → เจาะดูสายงานคนนั้น / ดูสายเลือด / โปรไฟล์
    - ส่งออกผังที่เห็นเป็นไฟล์ JSON
    - ไบนารี: ตัวเลือกแสดงเฉพาะเมื่อเปิด binary_enabled

    ข้อมูล: Admin\MlmPlanController::treePageData()
    API:   admin.mlm.members.tree-data (?type=unilevel|binary&depth=)
    ตัววาด: public/assets/js/workflow-diagram.js (ใช้ร่วม — หน้านี้ต่อยอดด้วย class GnFlow ไม่แก้ไฟล์เดิม)

    (2026-12-18) ย้ายจาก admin-v3 → admin-v4 · เลือกสมาชิกด้วยช่องค้นหาแทน dropdown 100 แถว
                 · วางผังตามความกว้างของสายงาน (เดิมการ์ดชั้นลึกซ้อนทับกัน)
                 · id โหนดเป็น string ให้ตรง data-node-id (เดิมคลิก/ลากการ์ดไม่ติด เพราะ Map ใช้ id ตัวเลข)
                 · ผังไบนารี (left/right) แปลงเป็น children ก่อนวาด (เดิมเห็นแค่คนบนสุด)
                 · ข้อความผิดพลาดเป็นไทยค้างในหน้า แทน alert()
--}}
@extends('layouts.admin-v4')

@section('title', 'ผังงาน · ผังผู้บริโภค (PV)')

@php
    $binaryEnabled = $binaryEnabled ?? false;
    $memberNotFound = $memberNotFound ?? null;

    $gnCurrent = 'admin.mlm.genealogy.workflow';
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
        'dataUrl' => route('admin.mlm.members.tree-data', ['member' => '__ID__']),
        'showUrl' => route('admin.mlm.members.show', ['member' => '__ID__']),
        'indexUrl' => route('admin.mlm.genealogy.index'),
        'bloodlineUrl' => route('admin.mlm.genealogy.bloodline'),
        'exportPrefix' => 'genealogy',
    ];
@endphp

@push('styles')
<style>
/* ===== ผังงาน — คลาส gnp-* (ส่วนหน้า) / gnw-* (การ์ดบนผังงาน) ใช้ตัวแปรธีม V4 รองรับโหมดมืด ===== */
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
.gnp-select { width:auto; min-height:46px; padding:0 12px; font-size:13px; cursor:pointer; }
.gnp-bar .tp-btn { min-height:44px; }
.gnp-bar .tp-btn[disabled] { opacity:.5; cursor:not-allowed; }

/* คำอธิบายสัญลักษณ์ + กล่องแจ้งเตือน + บรรทัด "กำลังดู" */
.gnp-legend { display:flex; flex-wrap:wrap; align-items:center; gap:6px 14px; margin:0; font-size:12px; color:var(--ink2); }
.gnp-legend > span { display:inline-flex; align-items:center; gap:6px; }
.gnp-dot { display:inline-block; width:8px; height:8px; border-radius:50%; background:var(--ink2); }
.gnp-dot.is-active { background:var(--gnp-ok); }
.gnp-dot.is-grace { background:var(--gnp-warn); }
.gnp-dot.is-inactive { background:var(--gnp-bad); }
.gnp-note { display:flex; align-items:flex-start; gap:10px; margin:0; padding:12px 14px; border-radius:15px; box-shadow:var(--inset-sm);
            font-size:12.5px; line-height:1.6; overflow-wrap:anywhere; }
.gnp-note > i { color:var(--gnp-warn); margin-top:3px; }
.gnp-viewing { display:flex; flex-wrap:wrap; align-items:center; gap:6px 10px; min-width:0; margin:0; font-size:12.5px; color:var(--ink2); }
.gnp-viewing b { color:var(--ink); max-width:min(60vw, 420px); overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.gnp-viewing .tp-num { font-size:11.5px; }
.gnp-viewing .tp-btn { min-height:44px; }

/* พื้นที่ผัง */
.gnp-stage { position:relative; height:calc(100vh - 320px); min-height:520px; border-radius:22px; overflow:hidden; box-shadow:var(--inset); background:var(--surf); }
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
.gnp-help { display:flex; flex-wrap:wrap; justify-content:center; gap:4px 18px; margin:0; font-size:11.5px; color:var(--ink2); }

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
.gnp-rows { list-style:none; margin:0; padding:0; }
.gnp-rows li { display:flex; justify-content:space-between; gap:12px; padding:8px 2px; font-size:12.5px;
               border-top:1px dashed color-mix(in srgb, var(--ink2) 22%, transparent); }
.gnp-rows li:first-child { border-top:0; }
.gnp-rows li > span { color:var(--ink2); flex:none; }
.gnp-rows li > b { min-width:0; text-align:right; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.gnp-panel__foot { display:flex; flex-direction:column; gap:8px; padding:12px 18px 16px; }
.gnp-panel__foot .tp-btn { width:100%; min-height:44px; text-decoration:none; }

/* ===== ตัววาด WorkflowDiagram — ทับสีเดิมด้วยตัวแปรธีม (specificity 3 คลาส ชนะสไตล์ในตัววาด รวมถึง .dark) ===== */
.gnp .gnp-stage .wf-diagram-wrapper { --wf-bg:var(--surf); --wf-node-bg:color-mix(in srgb, var(--sl) 55%, var(--surf)); --wf-text:var(--ink);
       --wf-text-muted:var(--ink2); --wf-border:color-mix(in srgb, var(--ink2) 28%, transparent); --wf-primary:var(--accent2);
       min-height:0; border-radius:0; font-family:var(--tp-font); }
.gnp .gnp-stage .wf-loading { background:color-mix(in srgb, var(--surf) 88%, transparent); color:var(--ink2); }
.gnp .gnp-stage .wf-connection { stroke:color-mix(in srgb, var(--gnp-pv) 70%, transparent); }
.gnp .gnp-stage .wf-ctrl-btn { width:40px; height:40px; }
.gnp .gnp-stage .wf-delete-selected { display:none; }
.dark .gnp .wf-minimap-canvas { filter:invert(1) hue-rotate(180deg); opacity:.85; }
/* การ์ดสมาชิก (วาดเองใน GnFlow.renderNodes) */
.gnp .gnw-body { fill:color-mix(in srgb, var(--sl) 55%, var(--surf)); stroke:color-mix(in srgb, var(--ink2) 35%, transparent); stroke-width:1.5; }
.gnp .gnw-node.is-biz .gnw-body { stroke:color-mix(in srgb, var(--accent1) 70%, transparent); stroke-width:2; }
.gnp .gnw-node.is-target .gnw-body { stroke:var(--accent2); stroke-width:3; }
.gnp .gnw-bar { fill:var(--ink2); }
.gnp .gnw-bar--active { fill:var(--gnp-ok); }
.gnp .gnw-bar--grace { fill:var(--gnp-warn); }
.gnp .gnw-bar--inactive { fill:var(--gnp-bad); }
.gnp .gnw-port { fill:var(--surf); stroke:var(--gnp-pv); stroke-width:2; }
.gnp .gnw-port--out { fill:var(--gnp-pv); stroke:var(--surf); }
.gnw-card { height:100%; display:flex; flex-direction:column; justify-content:center; gap:3px; min-width:0; color:var(--ink); font-family:var(--tp-font); }
.gnw-top { display:flex; align-items:center; justify-content:space-between; gap:6px; min-width:0; }
.gnw-st { font-size:10px; font-weight:700; white-space:nowrap; color:var(--ink2); }
.gnw-st--active { color:var(--gnp-ok); }
.gnw-st--grace { color:var(--gnp-warn); }
.gnw-st--inactive { color:var(--gnp-bad); }
.gnw-biz { display:inline-flex; align-items:center; gap:3px; padding:2px 7px; border-radius:999px; font-size:9.5px; font-weight:800; line-height:1.3;
           white-space:nowrap; color:#fff; background:linear-gradient(135deg, var(--accent1), var(--accent2)); }
.gnw-name { font-size:13.5px; font-weight:700; line-height:1.3; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.gnw-meta { display:flex; align-items:center; justify-content:space-between; gap:6px; font-size:10.5px; color:var(--ink2); min-width:0; }
.gnw-meta span { font-family:var(--tp-font-num); overflow:hidden; text-overflow:ellipsis; white-space:nowrap; min-width:0; }
.gnw-meta b { font-family:var(--tp-font-num); color:var(--gnp-pv); white-space:nowrap; }
</style>
@endpush

@section('content')
<div class="gnp" x-data="gnFlowPage(@js($gnCfg))">

    {{-- ================= หัวหน้า + สลับมุมมอง ================= --}}
    <header class="gnp-head">
        <div>
            <div class="gnp-crumb">หลังบ้าน · ระบบ MLM · ผัง</div>
            <h1 class="gnp-title">ผังงาน · ผังผู้บริโภค (PV)</h1>
            <p class="gnp-sub">ผังเดียวกับผังหลักในรูปแบบผังงาน ลากการ์ดจัดตำแหน่งได้อิสระ ซูม เลื่อน และส่งออกเป็นไฟล์ได้ — ตำแหน่งที่ลากไม่บันทึกลงระบบ</p>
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
    <section class="tp-card gnp-bar" aria-label="ตัวควบคุมผัง">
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

        @if($binaryEnabled)
            <div class="gnp-seg" role="group" aria-label="เลือกผัง">
                <button type="button" :class="treeType === 'unilevel' && 'is-on'" :aria-pressed="String(treeType === 'unilevel')" @click="setTreeType('unilevel')">ผังผู้บริโภค (PV)</button>
                <button type="button" :class="treeType === 'binary' && 'is-on'" :aria-pressed="String(treeType === 'binary')" @click="setTreeType('binary')">ผังไบนารี</button>
            </div>
        @else
            <span class="gnp-tag"><i class="fas fa-leaf" aria-hidden="true"></i> ผังผู้บริโภค (PV)</span>
        @endif

        <select x-model="depth" @change="reload()" class="tp-well tp-input gnp-select" aria-label="ความลึกของผัง">
            <option value="3">ลึก 3 ชั้น</option>
            <option value="5">ลึก 5 ชั้น</option>
            <option value="7">ลึก 7 ชั้น</option>
            <option value="10">ลึก 10 ชั้น</option>
        </select>

        <button type="button" class="tp-btn" @click="exportData()" :disabled="!nodeCount" title="ส่งออกผังที่เห็นเป็นไฟล์ JSON">
            <i class="fas fa-file-arrow-down" aria-hidden="true"></i> ส่งออก JSON
        </button>
    </section>

    {{-- คำอธิบายสัญลักษณ์ (บรรทัดเดียว) --}}
    <p class="gnp-legend">
        <span><span class="tp-pill tp-pill-gold gnp-pill-xs"><i class="fas fa-crown" aria-hidden="true"></i> นักธุรกิจ</span> อยู่ในผังผู้บริหารด้วย · การ์ดไม่มีป้าย = ผู้บริโภค</span>
        <span><i class="gnp-dot is-active"></i>รักษายอด</span>
        <span><i class="gnp-dot is-grace"></i>ผ่อนผัน</span>
        <span><i class="gnp-dot is-inactive"></i>ไม่รักษายอด</span>
        <span>ตัวเลข PV บนการ์ด = PV เดือนนี้</span>
    </p>

    {{-- กำลังดูใคร + ย้อนกลับหลังเจาะสายงาน --}}
    <p class="gnp-viewing" x-show="currentId" x-cloak>
        <span>กำลังดูสายงานของ</span>
        <b :title="currentName" x-text="currentName"></b>
        <span class="tp-num" x-text="currentCode"></span>
        <span x-show="nodeCount">· <span x-text="nodeCount"></span> คนในผังที่เห็น</span>
        <span x-show="noDownline">· ยังไม่มีผู้ที่คนนี้แนะนำต่อ</span>
        <button type="button" class="tp-btn tp-btn-sm" x-show="backStack.length" @click="goBack()">
            <i class="fas fa-arrow-left" aria-hidden="true"></i> กลับไปคนก่อนหน้า
        </button>
    </p>

    {{-- ================= ผัง ================= --}}
    <section class="gnp-stage" aria-label="ผังงาน">
        <div id="workflow-diagram" class="gnp-canvas"></div>

        <div class="gnp-empty" x-show="!members.length" x-cloak>
            <i class="fas fa-users-slash" aria-hidden="true"></i>
            <p>ยังไม่มีสมาชิก MLM ในระบบ — ผังจะแสดงเมื่อมีสมาชิกคนแรก</p>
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
                    <ul class="gnp-rows">
                        <li x-show="selected && selected.email"><span>อีเมล</span><b :title="selected && selected.email" x-text="selected && selected.email"></b></li>
                        <li x-show="selected && selected.joined_at"><span>สมัครเมื่อ</span><b x-text="selected && selected.joined_at"></b></li>
                        <li x-show="selected && selected.total_team_pv !== undefined"><span>PV ทีมรวม</span><b x-text="fmt(selected && selected.total_team_pv)"></b></li>
                    </ul>
                </div>
                <div class="gnp-panel__foot">
                    <button type="button" class="tp-btn tp-btn-primary" @click="drillDown()" x-show="selected && String(selected.id) !== String(currentId)">
                        <i class="fas fa-bolt" aria-hidden="true"></i> เจาะดูสายงานคนนี้
                    </button>
                    <a class="tp-btn" :href="linkWithMember(cfgUrl('bloodlineUrl'), selected && selected.id)"><i class="fas fa-route" aria-hidden="true"></i> ดูสายเลือดคนนี้</a>
                    <a class="tp-btn" :href="memberShowUrl(selected)"><i class="fas fa-id-card" aria-hidden="true"></i> โปรไฟล์สมาชิก</a>
                </div>
            </div>
        </aside>
    </section>

    <p class="gnp-help">
        <span>ลากพื้นหลัง = เลื่อน</span>
        <span>ลากการ์ด = ย้ายตำแหน่ง</span>
        <span>ล้อเมาส์ / บีบนิ้ว = ซูม</span>
        <span>แตะการ์ด = ดูข้อมูล</span>
        <span>Shift + ลาก = เลือกหลายใบ</span>
    </p>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/js/workflow-diagram.js') }}"></script>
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

/**
 * แปลงผังจาก API เป็นรูปเดียว { id(string), raw, children[] }
 * - unilevel ใช้ children[] · binary ใช้ left/right → children (ซ้ายก่อนขวา)
 * - raw ตัด children/left/right ออก (ไฟล์ส่งออกไม่บวมซ้ำซ้อน)
 */
function gnToTree(raw) {
    if (!raw || typeof raw !== 'object' || raw.id === undefined || raw.id === null) return null;
    const kids = [];
    if (Array.isArray(raw.children)) {
        raw.children.forEach((c) => { const t = gnToTree(c); if (t) kids.push(t); });
    }
    ['left', 'right'].forEach((side) => {
        if (raw[side]) { const t = gnToTree(raw[side]); if (t) kids.push(t); }
    });
    const data = {};
    Object.keys(raw).forEach((k) => { if (!['children', 'left', 'right'].includes(k)) data[k] = raw[k]; });
    data.name = gnName(raw);
    return { id: String(raw.id), raw: data, children: kids };
}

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
        return { ok: false, error: 'โหลดผังไม่สำเร็จ' + (res.ok ? '' : ' (รหัส ' + res.status + ')') + ' — กดลองใหม่อีกครั้ง' };
    }
    return { ok: true, data: json.data };
}

/**
 * ตัววาดผังงาน — ต่อยอด WorkflowDiagram (ไฟล์ใช้ร่วม) โดยไม่แก้ไฟล์เดิม:
 *  - ป้ายในตัววาดเป็นภาษาไทย · การ์ดใช้สีธีม V4 + ป้าย "นักธุรกิจ"
 *  - loadTree(): วางตำแหน่งตามความกว้างของสายงาน (การ์ดไม่ซ้อน) และใช้ id แบบ string
 *  - แตะการ์ด → ส่งให้แผงข้อมูลของหน้า (ไม่ใช้ modal ภาษาอังกฤษของตัววาด)
 */
function gnMakeFlow(el, options) {
    if (typeof window.WorkflowDiagram === 'undefined' || !el) return null;
    if (!window.GnFlow) {
        window.GnFlow = class extends window.WorkflowDiagram {
            createDOM() {
                super.createDOM();
                const labels = this.container.querySelectorAll('.wf-stat-label');
                if (labels[0]) labels[0].textContent = 'คน';
                if (labels[1]) labels[1].textContent = 'เส้นเชื่อม';
                const mini = this.container.querySelector('.wf-minimap-title');
                if (mini) mini.textContent = 'ภาพรวม';
                const help = this.container.querySelector('.wf-help');
                if (help) help.innerHTML = '<div class="wf-help-item"><kbd>ล้อเมาส์</kbd> ซูม</div>'
                    + '<div class="wf-help-item"><kbd>ลากพื้น</kbd> เลื่อน</div>'
                    + '<div class="wf-help-item"><kbd>ลากการ์ด</kbd> ย้าย</div>';
            }

            /** วางผัง: ใบ (คนที่ไม่มีลูก) เรียงซ้าย→ขวา แล้วพ่อแม่อยู่กึ่งกลางเหนือลูก */
            loadTree(root, opts = {}) {
                this.nodes.clear();
                this.connections = [];
                this.selectedNodes.clear();
                this.selectedConnection = null;

                const w = this.options.nodeWidth;
                const gapX = opts.gapX || 36;
                const levelH = opts.levelHeight || 150;
                let cursor = 0;

                const place = (n, depth) => {
                    let x;
                    if (n.children.length) {
                        const xs = n.children.map((c) => place(c, depth + 1));
                        x = (xs[0] + xs[xs.length - 1]) / 2;
                        n.children.forEach((c) => this.connections.push({ from: n.id, fromPort: 0, to: c.id, toPort: 0 }));
                    } else {
                        x = cursor * (w + gapX);
                        cursor++;
                    }
                    this.nodes.set(n.id, {
                        id: n.id,
                        x,
                        y: depth * levelH,
                        label: n.raw.name || 'ไม่ระบุชื่อ',
                        subtitle: n.raw.member_code || '',
                        color: this.getStatusColor(n.raw.retention_status || n.raw.status),
                        inputs: depth > 0 ? 1 : 0,
                        outputs: n.children.length ? 1 : 0,
                        data: n.raw,
                    });
                    return x;
                };
                place(root, 0);

                this.render();
                this.hideLoading();
                this.updateStats();
                this.updateToolbar();
                this.fitToView();
            }

            renderNodes() {
                this.nodesLayer.innerHTML = '';
                const w = this.options.nodeWidth;
                const h = this.options.nodeHeight;
                const r = this.options.portRadius;

                this.nodes.forEach((node, id) => {
                    const d = node.data || {};
                    const st = gnStatus(d);
                    const biz = d.member_type === 'business';
                    const g = document.createElementNS('http://www.w3.org/2000/svg', 'g');
                    g.setAttribute('class', 'wf-node gnw-node'
                        + (this.selectedNodes.has(id) ? ' selected' : '')
                        + (biz ? ' is-biz' : '')
                        + (d.is_target ? ' is-target' : ''));
                    g.setAttribute('transform', `translate(${node.x}, ${node.y})`);
                    g.dataset.nodeId = id;
                    g.innerHTML = `
                        <rect class="wf-node-body gnw-body" x="0" y="0" width="${w}" height="${h}" rx="14"/>
                        <rect class="gnw-bar gnw-bar--${st.key}" x="0" y="10" width="5" height="${h - 20}" rx="2.5"/>
                        <foreignObject x="13" y="7" width="${w - 23}" height="${h - 14}">
                            <div xmlns="http://www.w3.org/1999/xhtml" class="gnw-card">
                                <div class="gnw-top">
                                    <span class="gnw-st gnw-st--${st.key}">● ${st.label}</span>
                                    ${biz ? '<span class="gnw-biz"><i class="fas fa-crown" aria-hidden="true"></i> นักธุรกิจ</span>' : ''}
                                </div>
                                <div class="gnw-name" title="${gnEsc(node.label)}">${gnEsc(node.label)}</div>
                                <div class="gnw-meta"><span>${gnEsc(node.subtitle)}</span><b title="PV เดือนนี้">${gnFmt(d.monthly_pv)} PV</b></div>
                            </div>
                        </foreignObject>
                        ${node.inputs > 0 ? `<circle class="wf-port gnw-port" cx="${w / 2}" cy="0" r="${r}" data-port-type="input" data-port-index="0"/>` : ''}
                        ${node.outputs > 0 ? `<circle class="wf-port gnw-port gnw-port--out" cx="${w / 2}" cy="${h}" r="${r}" data-port-type="output" data-port-index="0"/>` : ''}`;
                    this.nodesLayer.appendChild(g);
                });
            }

            showNodeDetail(node) {
                // อยู่ในโหมดเต็มจอ แผงข้อมูลจะถูกบัง → ออกจากเต็มจอก่อน
                if (document.fullscreenElement && document.exitFullscreen) document.exitFullscreen();
                if (typeof this.options.onNodeClick === 'function') this.options.onNodeClick(node);
            }

            // ผังสมาชิกไม่มีการลบ/แก้ไข/คัดลอกการ์ด — "ลบ" ในจอทำให้เข้าใจผิดว่าลบสมาชิก (ปุ่ม Delete/เมนูคลิกขวาจึงไม่ทำอะไร)
            deleteSelected() {}

            onContextMenu(e) { e.preventDefault(); }
        };
    }
    return new window.GnFlow(el, options);
}

/**
 * Alpine component หน้าผังงาน
 * ตัววาด / AbortController เก็บใน closure (ไม่ใส่ใน state ของ Alpine)
 */
function gnFlowPage(cfg) {
    let diagram = null;
    let ctrl = null;
    let seq = 0;
    let lastTree = null;
    let small = gnIsSmall();

    return {
        members: cfg.members || [],
        binaryEnabled: !!cfg.binaryEnabled,
        search: '',
        searchOpen: false,
        treeType: 'unilevel',
        depth: '5',
        currentId: null,
        currentName: '',
        currentCode: '',
        pendingId: null,
        backStack: [],
        nodeCount: 0,
        noDownline: false,
        loadError: '',
        selected: null,

        // Alpine เรียก init() ให้เองครั้งเดียว
        init() {
            diagram = gnMakeFlow(document.getElementById('workflow-diagram'), {
                editable: true,
                snapToGrid: true,
                showGrid: true,
                gridSize: 20,
                nodeWidth: small ? 184 : 210,
                nodeHeight: small ? 84 : 90,
                animateConnections: true,
                onNodeClick: (node) => { this.selected = Object.assign({}, node.data || {}); },
            });
            if (!diagram) {
                this.loadError = 'เปิดตัววาดผังไม่สำเร็จ กรุณารีเฟรชหน้า';
                return;
            }

            const start = cfg.focusId || (this.members[0] && this.members[0].id);
            if (start) this.load(start);
            else diagram.hideLoading();

            // เปลี่ยนขนาดจอข้ามจุดมือถือ/เดสก์ท็อป → ปรับขนาดการ์ดแล้ววางใหม่ · ไม่ข้าม = แค่จัดให้พอดีจอ
            let t = null;
            window.addEventListener('resize', () => {
                clearTimeout(t);
                t = setTimeout(() => {
                    if (!diagram) return;
                    const nowSmall = gnIsSmall();
                    if (nowSmall !== small && lastTree) {
                        small = nowSmall;
                        diagram.options.nodeWidth = small ? 184 : 210;
                        diagram.options.nodeHeight = small ? 84 : 90;
                        diagram.loadTree(lastTree, this.layout());
                    } else if (diagram.nodes.size) {
                        diagram.fitToView();
                    }
                }, 250);
            });
        },

        layout() { return { gapX: small ? 24 : 36, levelHeight: small ? 130 : 150 }; },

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
            this.backStack = [];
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

        // ---------- โหลดผัง ----------
        async load(id) {
            if (!diagram || !id) return;
            this.selected = null;
            this.loadError = '';
            this.pendingId = id;

            if (ctrl) ctrl.abort();
            ctrl = new AbortController();
            const mySeq = ++seq;

            diagram.showLoading();
            const url = cfg.dataUrl.replace('__ID__', encodeURIComponent(id))
                + '?type=' + encodeURIComponent(this.treeType) + '&depth=' + encodeURIComponent(this.depth);
            const res = await gnFetchJson(url, ctrl.signal);
            if (mySeq !== seq) return; // มีคำขอใหม่กว่าแซงไปแล้ว

            if (!res.ok) {
                diagram.hideLoading();
                if (!res.aborted) this.loadError = res.error;
                return;
            }
            const tree = gnToTree(res.data);
            if (!tree) {
                diagram.hideLoading();
                this.loadError = 'ไม่พบข้อมูลผังของสมาชิกคนนี้';
                return;
            }

            lastTree = tree;
            diagram.loadTree(tree, this.layout());
            this.currentId = tree.raw.id;
            this.currentName = tree.raw.name || 'ไม่ระบุชื่อ';
            this.currentCode = tree.raw.member_code || '';
            this.nodeCount = diagram.nodes.size;
            this.noDownline = !tree.children.length;
            this.syncUrl(tree.raw.id);
        },

        retry() { if (this.pendingId) this.load(this.pendingId); },

        reload() { const id = this.currentId || this.pendingId; if (id) this.load(id); },

        setTreeType(type) {
            if (!this.binaryEnabled && type !== 'unilevel') return;
            if (this.treeType === type) return;
            this.treeType = type;
            this.reload();
        },

        drillDown() {
            if (!this.selected || String(this.selected.id) === String(this.currentId)) return;
            if (this.currentId) this.backStack.push(this.currentId);
            this.load(this.selected.id);
        },

        goBack() {
            const id = this.backStack.pop();
            if (id) this.load(id);
        },

        /** ส่งออกผังที่เห็น (ตำแหน่งที่ลาก + ข้อมูลสมาชิก) เป็นไฟล์ JSON */
        exportData() {
            if (!diagram || !diagram.nodes.size) {
                this.$dispatch('notify', { type: 'warning', message: 'ยังไม่มีผังให้ส่งออก' });
                return;
            }
            const blob = new Blob([JSON.stringify(diagram.getData(), null, 2)], { type: 'application/json' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = cfg.exportPrefix + '-' + (this.currentCode || this.currentId || 'tree') + '-' + new Date().toISOString().split('T')[0] + '.json';
            document.body.appendChild(a);
            a.click();
            a.remove();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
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
