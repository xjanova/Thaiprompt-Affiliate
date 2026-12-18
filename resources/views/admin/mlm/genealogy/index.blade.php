{{--
    ผังผู้บริโภค (PV) — มุมมองหลัก (admin.mlm.genealogy.index) · ธีม V4 นวลทองคำ

    - การ์ดสมาชิก: avatar + rank ring + PV + สถานะ + ป้ายมงกุฎ "นักธุรกิจ"
    - ลากย้ายโหนด / แพน / ซูม (เมาส์ + ทัช) · ย่อ-ขยายสายงาน · เจาะสายงาน + breadcrumb
    - ค้นหาสมาชิก (สมาชิกล่าสุด 100 คน · Enter = ค้นด้วยรหัสทั้งระบบผ่าน ?member=)
    - ไบนารี: ตัวเลือกแสดงเฉพาะเมื่อเปิด binary_enabled ในตั้งค่า MLM

    ข้อมูล: Admin\MlmPlanController::treePageData() → $memberSearchList, $focusMemberId, $memberNotFound,
            $binaryEnabled, $managementUrl
    API:   admin.mlm.members.tree-data (?type=unilevel|binary&depth=)
    ตัววาด: public/assets/js/genealogy-nexus.js (ใช้ร่วม — หน้านี้ต่อยอดด้วย class GnNexus ไม่แก้ไฟล์เดิม)

    (2026-12-18) ย้ายจาก admin-v3 → admin-v4 · ตัดคำว่า "ประเภทผัง"/Binary ที่โชว์ตลอด
                 · แก้ init() ถูกเรียกซ้ำ 2 ครั้ง (Alpine เรียก init() เองอยู่แล้ว + x-init) ทำให้มีตัววาดซ้อนกัน
                 · ข้อความโหลดไม่สำเร็จค้างไว้พร้อมปุ่มลองใหม่ (เดิมกระพริบแล้วหาย)
--}}
@extends('layouts.admin-v4')

@section('title', 'ผังผู้บริโภค (PV)')

@php
    $binaryEnabled = $binaryEnabled ?? false;
    $memberNotFound = $memberNotFound ?? null;

    // ลิงก์สลับมุมมอง 4 แบบ (+ ผังผู้บริหาร แยกไว้ท้ายสุด)
    $gnCurrent = 'admin.mlm.genealogy.index';
    $gnViews = [
        ['admin.mlm.genealogy.index', 'ผังหลัก', 'fa-diagram-project', route('admin.mlm.genealogy.index')],
        ['admin.mlm.genealogy.workflow', 'ผังงาน', 'fa-sitemap', route('admin.mlm.genealogy.workflow')],
        ['admin.mlm.genealogy.bloodline', 'สายเลือด', 'fa-route', route('admin.mlm.genealogy.bloodline')],
        ['admin.mlm.genealogy.bloodline.workflow', 'สายเลือดแบบผังงาน', 'fa-share-nodes', route('admin.mlm.genealogy.bloodline.workflow')],
    ];
    $gnManagementUrl = $managementUrl ?? route('admin.mlm.reports.dashboard').'#mg';

    // ค่าตั้งต้นส่งให้ Alpine (array ธรรมดาเท่านั้น — แปลงเป็น JSON ตอนใส่ x-data)
    $gnCfg = [
        'members' => $memberSearchList ?? [],
        'focusId' => $focusMemberId ?? null,
        'binaryEnabled' => (bool) $binaryEnabled,
        'treeDataUrl' => route('admin.mlm.members.tree-data', ['member' => '__ID__']),
        'showUrl' => route('admin.mlm.members.show', ['member' => '__ID__']),
        'bloodlineUrl' => route('admin.mlm.genealogy.bloodline'),
    ];
@endphp

@push('styles')
<style>
/* ===== ผังผู้บริโภค — คลาส gnp-* (ส่วนหน้า) / gnx-* (ตัววาด) ใช้ตัวแปรธีม V4 จึงรองรับโหมดมืดอัตโนมัติ ===== */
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
.gnp-tools { display:flex; gap:6px; }
.gnp-tools .tp-icon-btn { width:44px; height:44px; }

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

/* พื้นที่ผัง */
.gnp-stage { position:relative; height:calc(100vh - 300px); min-height:520px; border-radius:22px; overflow:hidden; box-shadow:var(--inset); background:var(--surf); }
@media (max-width: 768px) { .gnp-stage { height:calc(100vh - 210px); min-height:440px; } }
.gnp-canvas { position:absolute; inset:0; }
.gnp-trail { position:absolute; top:12px; left:12px; z-index:30; display:flex; flex-wrap:wrap; align-items:center; gap:6px; max-width:calc(100% - 210px); }
.gnp-trail button, .gnp-trail span { max-width:180px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; min-height:36px; padding:0 12px;
                                     border-radius:11px; font-family:inherit; font-size:12px; font-weight:600; line-height:36px; }
.gnp-trail button { border:0; cursor:pointer; color:var(--ink); background:var(--surf); box-shadow:var(--raise); }
.gnp-trail span { color:#fff; background:linear-gradient(135deg, var(--gnp-pv), color-mix(in srgb, var(--gnp-pv) 65%, #000)); }
.gnp-hud { position:absolute; top:12px; right:12px; z-index:30; display:flex; flex-wrap:wrap; justify-content:flex-end; gap:6px; }
.gnp-hud span { padding:7px 11px; border-radius:11px; font-size:12px; font-weight:600; color:var(--ink); background:var(--surf); box-shadow:var(--raise); }
.gnp-hud b { font-family:var(--tp-font-num); color:var(--gnp-pv); }
@media (max-width: 640px) { .gnp-trail { max-width:calc(100% - 24px); top:56px; } .gnp-hud .is-wide { display:none; } }
.gnp-empty { position:absolute; inset:0; z-index:30; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:10px;
             padding:20px; text-align:center; color:var(--ink2); font-size:13px; }
.gnp-empty > i { font-size:34px; opacity:.5; }
.gnp-foot-note { position:absolute; left:50%; bottom:14px; z-index:30; transform:translateX(-50%); max-width:calc(100% - 24px); margin:0;
                 padding:8px 14px; border-radius:12px; background:var(--surf); box-shadow:var(--raise); pointer-events:none;
                 font-size:12.5px; color:var(--ink2); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.gnp-foot-note b { color:var(--ink); }
.gnp-err { position:absolute; left:12px; right:12px; bottom:12px; z-index:45; display:flex; flex-wrap:wrap; align-items:center; gap:8px 12px;
           padding:10px 12px 10px 14px; border-radius:15px; background:var(--surf); box-shadow:var(--card-shadow); font-size:12.5px; }
.gnp-err > i { color:var(--gnp-bad); }
.gnp-err > span { flex:1 1 200px; min-width:0; }
.gnp-err .tp-btn { min-height:44px; }
.gnp-help { display:flex; flex-wrap:wrap; justify-content:center; gap:4px 18px; margin:0; font-size:11.5px; color:var(--ink2); }

/* แผงรายละเอียดสมาชิก (เลื่อนเข้าจากขวา) */
.gnp-panel { position:absolute; top:0; right:0; bottom:0; z-index:50; width:min(100%, 360px); padding:10px; }
.gnp-panel__in { height:100%; display:flex; flex-direction:column; border-radius:20px; overflow:hidden; background:var(--surf); box-shadow:var(--card-shadow); }
.gnp-panel__head { position:relative; display:flex; align-items:center; gap:14px; padding:18px 58px 14px 18px; }
.gnp-panel__x { position:absolute; top:10px; right:10px; width:44px; height:44px; border:0; border-radius:13px; cursor:pointer;
                color:var(--ink2); background:var(--surf); box-shadow:var(--raise); }
.gnp-panel__av { flex:none; width:58px; height:58px; border-radius:50%; padding:2px; }
.gnp-panel__av img, .gnp-panel__av span { width:100%; height:100%; border-radius:50%; object-fit:cover; display:grid; place-items:center;
                                          color:#fff; font-size:22px; font-weight:800; background:linear-gradient(135deg, var(--accent1), var(--accent2)); }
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
.gnp-rows .is-low { color:var(--gnp-bad); }
.gnp-panel__foot { display:flex; flex-direction:column; gap:8px; padding:12px 18px 16px; }
.gnp-panel__foot .tp-btn { width:100%; min-height:44px; text-decoration:none; }

/* ===== ตัววาด GenealogyNexus (gnx-*) — สีจากธีม V4 ===== */
.gnp { --gnx-surface:var(--surf); --gnx-grid:color-mix(in srgb, var(--ink2) 13%, transparent);
       --gnx-card-bg:color-mix(in srgb, var(--sl) 55%, var(--surf)); --gnx-card-border:color-mix(in srgb, var(--ink2) 30%, transparent);
       --gnx-text:var(--ink); --gnx-text-dim:var(--ink2); --gnx-edge:color-mix(in srgb, var(--ink2) 55%, transparent);
       --gnx-edge-hot:var(--gnp-pv); --gnx-glow:color-mix(in srgb, var(--gnp-pv) 35%, transparent); }
/* ไม่ตั้ง position ที่ .gnx-container — #nexus-canvas ใช้ .gnp-canvas (absolute) อยู่แล้ว */
.gnx-container { width:100%; height:100%; overflow:hidden; background:var(--gnx-surface); touch-action:none; user-select:none; cursor:grab; }
.gnx-container.gnx-panning { cursor:grabbing; }
.gnx-bg { position:absolute; inset:-200px; pointer-events:none; opacity:.8;
          background-image:radial-gradient(ellipse 60% 50% at 30% 20%, var(--gnx-glow) 0%, transparent 60%),
                           linear-gradient(var(--gnx-grid) 1px, transparent 1px), linear-gradient(90deg, var(--gnx-grid) 1px, transparent 1px);
          background-size:100% 100%, 44px 44px, 44px 44px; }
.gnx-edges { position:absolute; inset:0; width:100%; height:100%; overflow:visible; pointer-events:none; }
.gnx-world { position:absolute; top:0; left:0; transform-origin:0 0; will-change:transform; }
.gnx-edge { fill:none; stroke:var(--gnx-edge); stroke-width:2; transition:stroke .25s; }
.gnx-edge-hot { stroke:var(--gnx-edge-hot); stroke-width:2.5; stroke-dasharray:7 5; animation:gnx-flow 1s linear infinite; filter:drop-shadow(0 0 4px var(--gnx-glow)); }
.gnx-edge-ghost { stroke-dasharray:4 6; opacity:.45; }
@keyframes gnx-flow { to { stroke-dashoffset:-12; } }
.gnx-node { position:absolute; top:0; left:0; will-change:transform; cursor:pointer; transition:opacity .25s, filter .25s; }
.gnx-node.gnx-entering { opacity:0; }
.gnx-node.gnx-leaving { opacity:0; pointer-events:none; }
.gnx-node.gnx-dragging { z-index:30; }
.gnx-node.gnx-dragging .gnx-card { box-shadow:0 18px 44px -8px var(--gnx-glow); transform:scale(1.04); }
.gnx-card { position:relative; display:flex; align-items:center; gap:10px; height:96px; padding:10px 12px; border-radius:16px; overflow:hidden;
            background:var(--gnx-card-bg); border:1px solid var(--gnx-card-border); box-shadow:var(--raise);
            transition:box-shadow .25s, transform .25s, border-color .25s; }
.gnx-card::before { content:''; position:absolute; inset:0 0 auto 0; height:3px; opacity:.9; background:linear-gradient(90deg, var(--rank, var(--gnp-pv)), transparent 80%); }
.gnx-node:hover .gnx-card { border-color:var(--rank, var(--gnp-pv)); box-shadow:0 10px 30px -6px var(--gnx-glow); }
.gnx-node.gnx-selected .gnx-card { border-color:var(--gnx-edge-hot); box-shadow:0 0 0 2px var(--gnx-edge-hot), 0 14px 38px -8px var(--gnx-glow); }
.gnx-avatar { flex-shrink:0; width:52px; height:52px; padding:2px; border-radius:50%;
              background:conic-gradient(from 210deg, var(--rank, var(--gnp-pv)), transparent 65%, var(--rank, var(--gnp-pv))); }
.gnx-avatar img, .gnx-avatar .gnx-initial { display:flex; align-items:center; justify-content:center; width:100%; height:100%; border-radius:50%;
              object-fit:cover; color:#fff; font-size:20px; font-weight:800; background:linear-gradient(135deg, var(--accent1), var(--deep2)); }
.gnx-info { flex:1; min-width:0; }
.gnx-name { font-size:13.5px; font-weight:700; color:var(--gnx-text); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.gnx-code { font-family:var(--tp-font-num); font-size:11px; color:var(--gnx-text-dim); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.gnx-code i { font-style:normal; font-weight:600; }
.gnx-chips { display:flex; gap:4px; margin-top:5px; }
.gnx-chip { padding:4px 7px; border-radius:8px; font-size:10px; font-weight:700; line-height:1; white-space:nowrap; }
.gnx-chip-l { color:var(--gnp-pv); background:color-mix(in srgb, var(--gnp-pv) 16%, transparent); }
.gnx-chip-r { color:var(--deep1); background:color-mix(in srgb, var(--accent1) 18%, transparent); }
.gnx-status { position:absolute; top:9px; right:10px; width:9px; height:9px; border-radius:50%; }
.gnx-status.is-active { background:var(--gnp-ok); animation:gnx-pulse 2s infinite; }
.gnx-status.is-grace { background:var(--gnp-warn); }
.gnx-status.is-inactive { background:var(--gnp-bad); }
@keyframes gnx-pulse { 0% { box-shadow:0 0 0 0 rgba(90,160,126,.55); } 70% { box-shadow:0 0 0 7px rgba(90,160,126,0); } 100% { box-shadow:0 0 0 0 rgba(90,160,126,0); } }
.gnx-toggle { position:absolute; left:50%; bottom:-13px; z-index:5; transform:translateX(-50%); display:flex; align-items:center; justify-content:center;
              min-width:26px; height:26px; padding:0 7px; border-radius:999px; border:1.5px solid var(--gnx-edge-hot); cursor:pointer;
              background:var(--gnx-card-bg); color:var(--gnx-edge-hot); font-size:12px; font-weight:800; transition:transform .2s, box-shadow .2s; }
.gnx-toggle:hover { transform:translateX(-50%) scale(1.15); box-shadow:0 0 12px var(--gnx-glow); }
.gnx-toggle-minus { font-size:15px; line-height:1; }
/* ป้ายมงกุฎ "นักธุรกิจ" — แปะเป็นแถบเหนือการ์ด (อยู่นอก .gnx-card ที่ overflow:hidden) */
.gnx-biz { position:absolute; top:-10px; left:14px; z-index:6; display:inline-flex; align-items:center; gap:4px; padding:3px 9px; border-radius:999px;
           font-size:10px; font-weight:800; line-height:1.2; color:#fff; white-space:nowrap; pointer-events:none;
           background:linear-gradient(135deg, var(--accent1), var(--accent2)); box-shadow:var(--raise); }
.gnx-node.gnx-is-biz .gnx-card { border-color:color-mix(in srgb, var(--accent1) 65%, transparent); }
/* ช่องว่างไบนารี (ghost slot) */
.gnx-ghost { cursor:default; }
.gnx-ghost-inner { display:flex; flex-direction:column; align-items:center; justify-content:center; gap:2px; height:96px; border-radius:16px;
                   border:1.5px dashed var(--gnx-card-border); color:var(--gnx-text-dim); font-size:11px; opacity:.65; }
.gnx-ghost-plus { font-size:18px; opacity:.7; }
/* กำลังโหลด + minimap */
.gnx-loading { position:absolute; inset:0; z-index:40; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:14px;
               background:color-mix(in srgb, var(--gnx-surface) 75%, transparent); color:var(--gnx-text-dim); font-size:14px; }
.gnx-loading.hidden { display:none; }
.gnx-loading .gnx-error { color:var(--gnp-bad); font-weight:600; }
.gnx-orbit { position:relative; width:54px; height:54px; }
.gnx-orbit span { position:absolute; inset:0; border:2.5px solid transparent; border-top-color:var(--gnx-edge-hot); border-radius:50%; animation:gnx-spin 1.1s linear infinite; }
.gnx-orbit span:nth-child(2) { inset:8px; animation-duration:.85s; animation-direction:reverse; opacity:.7; }
.gnx-orbit span:nth-child(3) { inset:16px; animation-duration:.65s; opacity:.45; }
@keyframes gnx-spin { to { transform:rotate(360deg); } }
.gnx-minimap { position:absolute; right:14px; bottom:14px; z-index:20; border-radius:12px; cursor:crosshair;
               background:color-mix(in srgb, var(--gnx-surface) 85%, transparent); box-shadow:var(--raise); }
@media (max-width: 640px) { .gnx-minimap { display:none; } }
@media (prefers-reduced-motion: reduce) { .gnx-edge-hot, .gnx-status.is-active { animation:none; } }
</style>
@endpush

@section('content')
<div class="gnp" x-data="genealogyNexus(@js($gnCfg))">

    {{-- ================= หัวหน้า + สลับมุมมอง ================= --}}
    <header class="gnp-head">
        <div>
            <div class="gnp-crumb">หลังบ้าน · ระบบ MLM · ผัง</div>
            <h1 class="gnp-title">ผังผู้บริโภค (PV)</h1>
            <p class="gnp-sub">ผังที่จ่ายคอมจากคะแนน PV ของสินค้า — สมาชิกทุกคนอยู่ในผังนี้ ลากการ์ด ซูม หรือแตะเพื่อดูข้อมูลและเจาะดูสายงานของแต่ละคน</p>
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
        {{-- ค้นหาสมาชิก (combobox) --}}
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

        {{-- ผังที่แสดง: ผังผู้บริโภค (PV) เป็นค่าเริ่มต้น · ไบนารีเฉพาะเมื่อเปิดใช้ --}}
        @if($binaryEnabled)
            <div class="gnp-seg" role="group" aria-label="เลือกผัง">
                <button type="button" :class="treeType === 'unilevel' && 'is-on'" :aria-pressed="String(treeType === 'unilevel')" @click="setTreeType('unilevel')">ผังผู้บริโภค (PV)</button>
                <button type="button" :class="treeType === 'binary' && 'is-on'" :aria-pressed="String(treeType === 'binary')" @click="setTreeType('binary')">ผังไบนารี</button>
            </div>
        @else
            <span class="gnp-tag"><i class="fas fa-leaf" aria-hidden="true"></i> ผังผู้บริโภค (PV)</span>
        @endif

        {{-- ความลึก --}}
        <select x-model="depth" @change="reload()" class="tp-well tp-input gnp-select" aria-label="ความลึกของผัง">
            <option value="3">ลึก 3 ชั้น</option>
            <option value="5">ลึก 5 ชั้น</option>
            <option value="7">ลึก 7 ชั้น</option>
            <option value="10">ลึก 10 ชั้น</option>
        </select>

        {{-- ปุ่มจัดการมุมมอง --}}
        <div class="gnp-tools">
            <button type="button" class="tp-icon-btn" @click="zoom(1.25)" title="ซูมเข้า" aria-label="ซูมเข้า"><i class="fas fa-plus" aria-hidden="true"></i></button>
            <button type="button" class="tp-icon-btn" @click="zoom(0.8)" title="ซูมออก" aria-label="ซูมออก"><i class="fas fa-minus" aria-hidden="true"></i></button>
            <button type="button" class="tp-icon-btn" @click="fit()" title="จัดให้พอดีจอ (หรือดับเบิลคลิกพื้นหลัง)" aria-label="จัดให้พอดีจอ"><i class="fas fa-expand" aria-hidden="true"></i></button>
            <button type="button" class="tp-icon-btn" @click="resetPositions()" title="รีเซ็ตตำแหน่งการ์ดที่ลากย้าย" aria-label="รีเซ็ตตำแหน่งการ์ด"><i class="fas fa-rotate-left" aria-hidden="true"></i></button>
        </div>
    </section>

    {{-- คำอธิบายสัญลักษณ์ (บรรทัดเดียว) --}}
    <p class="gnp-legend">
        <span><span class="tp-pill tp-pill-gold gnp-pill-xs"><i class="fas fa-crown" aria-hidden="true"></i> นักธุรกิจ</span> อยู่ในผังผู้บริหารด้วย · การ์ดไม่มีป้าย = ผู้บริโภค</span>
        <span><i class="gnp-dot is-active"></i>รักษายอด</span>
        <span><i class="gnp-dot is-grace"></i>ผ่อนผัน</span>
        <span><i class="gnp-dot is-inactive"></i>ไม่รักษายอด</span>
        <span x-show="treeType === 'binary'" x-cloak>L / R = PV ขาซ้าย / ขาขวา</span>
    </p>

    {{-- ================= ผัง + breadcrumb + HUD + แผงรายละเอียด ================= --}}
    <section class="gnp-stage" aria-label="ผังผู้บริโภค">
        {{-- breadcrumb การเจาะสายงาน --}}
        <div class="gnp-trail" x-show="trail.length || rootName" x-cloak>
            <template x-for="(t, i) in trail" :key="t.id">
                <button type="button" @click="jumpTrail(i)" :title="t.name" x-text="t.name"></button>
            </template>
            <span :title="rootName" x-text="rootName"></span>
        </div>

        {{-- สถิติผังที่เห็นอยู่ --}}
        <div class="gnp-hud" x-show="stats.nodes" x-cloak>
            <span><i class="fas fa-users" aria-hidden="true"></i> <b x-text="stats.nodes"></b> คน</span>
            <span><i class="fas fa-layer-group" aria-hidden="true"></i> <b x-text="stats.depth"></b> ชั้น</span>
            <span class="is-wide">PV รวม <b x-text="formatPv(stats.totalPv)"></b></span>
        </div>

        {{-- ตัว canvas --}}
        <div id="nexus-canvas" class="gnp-canvas"></div>

        {{-- ยังไม่มีสมาชิกในระบบ --}}
        <div class="gnp-empty" x-show="!members.length" x-cloak>
            <i class="fas fa-users-slash" aria-hidden="true"></i>
            <p>ยังไม่มีสมาชิก MLM ในระบบ — ผังจะแสดงเมื่อมีสมาชิกคนแรก</p>
        </div>

        {{-- มีสมาชิกแต่ยังไม่มีสายงานใต้คนนี้ (ป้ายเล็กด้านล่าง ไม่บังการลาก) --}}
        <p class="gnp-foot-note" x-show="members.length && stats.nodes === 1 && !loadError" x-cloak>
            ยังไม่มีผู้ที่ <b x-text="rootName"></b> แนะนำต่อ
        </p>

        {{-- โหลดไม่สำเร็จ (ค้างไว้จนกดลองใหม่) --}}
        <div class="gnp-err" x-show="loadError" x-cloak role="alert">
            <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
            <span x-text="loadError"></span>
            <button type="button" class="tp-btn tp-btn-sm" @click="retry()"><i class="fas fa-rotate-right" aria-hidden="true"></i> ลองใหม่</button>
        </div>

        {{-- แผงรายละเอียด --}}
        <aside class="gnp-panel" x-show="selected" x-cloak x-transition.opacity.duration.200ms aria-label="ข้อมูลสมาชิก">
            <div class="gnp-panel__in">
                <div class="gnp-panel__head">
                    <button type="button" class="gnp-panel__x" @click="selected = null" aria-label="ปิด"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                    <div class="gnp-panel__av" :style="'background:conic-gradient(from 210deg,' + rankColor() + ', transparent 65%,' + rankColor() + ')'">
                        <template x-if="selected && selected.avatar_url">
                            <img :src="selected.avatar_url" alt="">
                        </template>
                        <template x-if="!(selected && selected.avatar_url)">
                            <span x-text="initial(selected && selected.name)"></span>
                        </template>
                    </div>
                    <div class="gnp-panel__who">
                        <h3 class="gnp-panel__name" :title="selected && selected.name" x-text="(selected && selected.name) || 'ไม่ระบุชื่อ'"></h3>
                        <div class="gnp-panel__code" x-text="selected && selected.member_code"></div>
                        <div class="gnp-panel__pills">
                            <span class="tp-pill tp-pill-gold" x-show="isBusiness(selected)"><i class="fas fa-crown" aria-hidden="true"></i> นักธุรกิจ</span>
                            <span class="tp-pill tp-pill-soft" x-show="!isBusiness(selected)">ผู้บริโภค</span>
                            <span class="tp-pill gnp-st" :class="statusClass(selected)" x-text="statusLabel(selected)"></span>
                            <span class="tp-pill tp-pill-soft" x-show="selected && selected.rank_name" x-text="selected && selected.rank_name"></span>
                        </div>
                    </div>
                </div>

                <div class="gnp-panel__body">
                    <div class="gnp-stats">
                        <template x-for="card in statCards()" :key="card.label">
                            <div class="gnp-stat"><small x-text="card.label"></small><b x-text="card.value"></b></div>
                        </template>
                    </div>
                    <ul class="gnp-rows">
                        <li><span>อีเมล</span><b :title="selected && selected.email" x-text="(selected && selected.email) || '—'"></b></li>
                        <li><span>สมัครเมื่อ</span><b x-text="(selected && selected.joined_at) || '—'"></b></li>
                        <li><span>แนะนำตรง</span><b><span x-text="(selected && selected.direct_referrals) || 0"></span> คน</b></li>
                        <li x-show="selected && selected.retention_days_left !== null && selected.retention_days_left !== undefined">
                            <span>รักษายอดเหลือ</span>
                            <b :class="selected && selected.retention_days_left <= 3 && 'is-low'"><span x-text="selected && selected.retention_days_left"></span> วัน</b>
                        </li>
                    </ul>
                </div>

                <div class="gnp-panel__foot">
                    <button type="button" class="tp-btn tp-btn-primary" @click="drillDown()" x-show="selected && selected.id !== currentRootId">
                        <i class="fas fa-bolt" aria-hidden="true"></i> เจาะดูสายงานคนนี้
                    </button>
                    <a class="tp-btn" :href="bloodlineUrl(selected)"><i class="fas fa-route" aria-hidden="true"></i> ดูสายเลือดคนนี้</a>
                    <a class="tp-btn" :href="memberShowUrl(selected)"><i class="fas fa-id-card" aria-hidden="true"></i> โปรไฟล์สมาชิก</a>
                </div>
            </div>
        </aside>
    </section>

    {{-- ================= วิธีใช้สั้นๆ ================= --}}
    <p class="gnp-help">
        <span>ลากพื้นหลัง = เลื่อน</span>
        <span>ลากการ์ด = ย้ายตำแหน่ง</span>
        <span>ล้อเมาส์ / บีบนิ้ว = ซูม</span>
        <span>แตะการ์ด = ดูข้อมูล</span>
        <span>ปุ่มใต้การ์ด = ย่อ/ขยายสายงาน</span>
        <span>ดับเบิลคลิกพื้นหลัง = พอดีจอ</span>
    </p>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/js/genealogy-nexus.js') }}?v=4.0.0"></script>
<script>
/**
 * สร้างตัววาดผัง — ต่อยอด GenealogyNexus (ไฟล์ใช้ร่วม) โดยไม่แก้ไฟล์เดิม:
 *  - ติดป้ายมงกุฎ "นักธุรกิจ" บนการ์ดที่ member_type = business
 *  - แจ้ง error ออกมาให้หน้าแสดงค้างไว้ (ตัววาดเดิมโชว์แล้วซ่อนทันที)
 * คืน null ถ้าไฟล์ตัววาดโหลดไม่ขึ้น (หน้าจะแสดงข้อความแทน ไม่พังทั้งหน้า)
 */
function gnMakeNexus(el, options) {
    if (typeof window.GenealogyNexus === 'undefined' || !el) return null;
    if (!window.GnNexus) {
        window.GnNexus = class extends window.GenealogyNexus {
            updateNodeEl(nodeEl, node) {
                super.updateNodeEl(nodeEl, node);
                if (node.isGhost) return;
                const biz = node.member_type === 'business';
                nodeEl.classList.toggle('gnx-is-biz', biz);
                if (biz) {
                    nodeEl.insertAdjacentHTML('beforeend',
                        '<span class="gnx-biz" title="นักธุรกิจ — อยู่ในผังผู้บริหารด้วย"><i class="fas fa-crown" aria-hidden="true"></i> นักธุรกิจ</span>');
                }
            }

            showError(msg) {
                super.showError(msg);
                if (typeof this.options.onError === 'function') this.options.onError(msg);
            }

            // API ส่งชื่อ 'Unknown' เมื่อสมาชิกไม่มีผู้ใช้ผูกอยู่ → แสดงเป็นไทยทั้งผัง
            setData(tree) {
                const fix = (n, d) => {
                    if (!n || typeof n !== 'object' || d > 50) return;
                    if (n.id !== undefined && (!n.name || n.name === 'Unknown')) n.name = 'ไม่ระบุชื่อ';
                    (Array.isArray(n.children) ? n.children : []).forEach((c) => fix(c, d + 1));
                    fix(n.left, d + 1);
                    fix(n.right, d + 1);
                };
                fix(tree, 0);
                super.setData(tree);
            }
        };
    }
    return new window.GnNexus(el, options);
}

/**
 * Alpine component หน้าผังผู้บริโภค
 * ตัววาดเก็บในตัวแปร closure (ไม่ใส่ใน state ของ Alpine — กัน proxy ห่อ Map/DOM ทุกเฟรม)
 */
function genealogyNexus(cfg) {
    let nexus = null;

    return {
        members: cfg.members || [],
        binaryEnabled: !!cfg.binaryEnabled,
        search: '',
        searchOpen: false,
        treeType: 'unilevel',
        depth: '5',
        selected: null,
        stats: { nodes: 0, depth: 0, totalPv: 0 },
        trail: [],
        rootName: '',
        currentRootId: null,
        pendingId: null,
        loadError: '',

        // Alpine เรียก init() ให้เองครั้งเดียว — ห้ามใส่ x-init="init()" ซ้ำ (จะได้ตัววาดซ้อน 2 ตัว)
        init() {
            nexus = gnMakeNexus(document.getElementById('nexus-canvas'), {
                treeDataUrlTemplate: cfg.treeDataUrl.replace('__ID__', ':id'),
                treeType: this.treeType,
                depth: parseInt(this.depth, 10),
                onSelect: (node) => {
                    // คัดเฉพาะ field ข้อมูล — ตัด reference ภายใน (parent/children/DOM)
                    const clean = {};
                    Object.keys(node).forEach((k) => {
                        if (!k.startsWith('_') && !['parent', 'children', 'slots', 'left', 'right'].includes(k)) {
                            clean[k] = node[k];
                        }
                    });
                    this.selected = clean;
                },
                onRootChange: (root, trail) => {
                    this.loadError = '';
                    this.rootName = root.name || 'ไม่ระบุชื่อ';
                    this.currentRootId = root.id;
                    this.trail = trail.map((t) => ({ id: t.id, name: t.name || 'ไม่ระบุชื่อ' }));
                    this.syncUrl(root.id);
                },
                onStats: (s) => { this.stats = s; },
                onError: () => {
                    this.loadError = 'โหลดผังไม่สำเร็จ — ผังที่เห็นอาจเป็นของคนก่อนหน้า ตรวจการเชื่อมต่อแล้วกดลองใหม่';
                },
            });

            if (!nexus) {
                this.loadError = 'เปิดตัววาดผังไม่สำเร็จ กรุณารีเฟรชหน้า';
                return;
            }

            const start = cfg.focusId || (this.members[0] && this.members[0].id);
            if (start) this.loadMember(start);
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
            this.loadMember(m.id);
        },

        /** Enter: เลือกคนแรกที่ตรง · ไม่ตรงใครในรายชื่อ = ให้เซิร์ฟเวอร์หาด้วยรหัส/id ทั้งระบบ */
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

        // ---------- โหลด / เจาะสายงาน ----------
        loadMember(id, pushTrail = false) {
            if (!nexus) return;
            this.selected = null;
            this.loadError = '';
            this.pendingId = id;
            nexus.load(id, pushTrail);
        },

        retry() {
            const id = this.pendingId || this.currentRootId;
            if (id) this.loadMember(id);
        },

        drillDown() {
            if (!this.selected || this.selected.id === this.currentRootId) {
                this.selected = null;
                return;
            }
            this.loadMember(this.selected.id, true);
        },

        jumpTrail(index) {
            const target = this.trail[index];
            if (!target || !nexus) return;
            // ตัด trail ให้เหลือก่อนตำแหน่งที่กด แล้วโหลด root นั้น (คง trail ที่ตัดแล้วไว้)
            this.trail = this.trail.slice(0, index);
            nexus.trail = this.trail.map((t) => ({ id: t.id, name: t.name }));
            this.selected = null;
            this.loadError = '';
            this.pendingId = target.id;
            nexus.load(target.id, false, false);
        },

        setTreeType(type) {
            if (!this.binaryEnabled && type !== 'unilevel') return;
            if (this.treeType === type || !nexus) return;
            this.treeType = type;
            nexus.setTreeType(type);
            this.reload();
        },

        reload() {
            if (!nexus) return;
            nexus.setDepth(parseInt(this.depth, 10));
            const id = this.currentRootId || this.pendingId;
            if (id) this.loadMember(id);
        },

        // ---------- ซูม / จัดจอ ----------
        zoom(f) { if (nexus) nexus.zoomBy(f); },
        fit() { if (nexus) nexus.fitToScreen(); },
        resetPositions() { if (nexus) nexus.resetPositions(); },

        // ---------- ลิงก์ ----------
        /** ลิงก์ไปมุมมองอื่น พร้อมพาสมาชิกที่กำลังดูไปด้วย */
        viewUrl(base) {
            return this.currentRootId ? base + '?member=' + encodeURIComponent(this.currentRootId) : base;
        },

        syncUrl(id) {
            try {
                history.replaceState(null, '', window.location.pathname + '?member=' + encodeURIComponent(id));
            } catch (e) { /* บางเบราว์เซอร์ห้ามแก้ URL — ไม่กระทบการใช้งาน */ }
        },

        memberShowUrl(node) {
            return node ? cfg.showUrl.replace('__ID__', encodeURIComponent(node.id)) : '#';
        },

        bloodlineUrl(node) {
            return node ? cfg.bloodlineUrl + '?member=' + encodeURIComponent(node.id) : cfg.bloodlineUrl;
        },

        // ---------- แสดงผล ----------
        statCards() {
            const s = this.selected || {};
            const f = (v) => this.formatPv(v);
            if (this.treeType === 'binary') {
                return [
                    { label: 'PV สะสม', value: f(s.total_pv) },
                    { label: 'PV เดือนนี้', value: f(s.monthly_pv) },
                    { label: 'PV ขาซ้าย', value: f(s.left_leg_pv) },
                    { label: 'PV ขาขวา', value: f(s.right_leg_pv) },
                ];
            }
            return [
                { label: 'PV สะสม', value: f(s.total_pv) },
                { label: 'PV เดือนนี้', value: f(s.monthly_pv) },
                { label: 'PV ทีมรวม', value: f(s.total_team_pv) },
                { label: 'รายได้รวม', value: '฿' + f(s.total_earnings) },
            ];
        },

        isBusiness(node) { return !!node && node.member_type === 'business'; },

        rankColor() { return (this.selected && this.selected.rank_color) || 'var(--accent1)'; },

        initial(name) { return ((name || '?').trim().charAt(0) || '?').toUpperCase(); },

        statusLabel(node) {
            const s = node && (node.retention_status || node.status);
            if (s === 'active') return 'รักษายอด';
            if (s === 'grace_period') return 'ผ่อนผัน';
            return 'ไม่รักษายอด';
        },

        statusClass(node) {
            const s = node && (node.retention_status || node.status);
            if (s === 'active') return 'is-active';
            if (s === 'grace_period') return 'is-grace';
            return 'is-inactive';
        },

        formatPv(v) {
            const n = parseFloat(v) || 0;
            if (n >= 1000000) return (n / 1000000).toFixed(1) + 'M';
            if (n >= 1000) return (n / 1000).toFixed(1) + 'K';
            return n % 1 === 0 ? n.toLocaleString('th-TH') : n.toFixed(1);
        },
    };
}
</script>
@endpush
