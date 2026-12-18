{{--
    ผังผู้บริโภค (PV) ของสมาชิกคนเดียว (แอดมิน) — MlmMemberController::genealogy · ธีม V4 (คลาส mld-* ใน public/theme-v4/admin-mlm.css)
    ตัววาดผัง: public/assets/js/org-chart-viewer.js (รองรับโหมดมืดผ่าน html.dark ของธีม V4)

    (2026-12-18) ยกจาก admin-v3 → V4 · ป้ายภาษาไทย · ไม่มีชื่อแผน/รายได้รวม · Binary เฉพาะเมื่อเปิด binary_enabled
                 · แตะโหนด = หน้าต่างรายละเอียดของตัววาดผัง · ผังผู้บริหารของคนนี้ = ลิงก์ไปหน้าผังผู้บริหาร
    ตัวแปร: $member, $treeData, $treeType ('unilevel'|'binary'), $maxDepth, $binaryEnabled,
           $directReferrals · $consumerTeamTotal (นับจากผังจริง ไม่ใช้ตัวนับที่เก็บไว้ซึ่งอาจค้าง)
--}}
@extends('layouts.admin-v4')

@section('title', 'ผังผู้บริโภค · '.($member->user?->name ?? $member->member_code))

@push('styles')
@include('admin.mlm.partials.styles')
<style>
/* กล่องผัง — ความสูงตามจอ (ตัววาดผังต้องการกล่องที่มีความสูงแน่นอน) */
.mlg-chart { height:calc(100vh - 360px); min-height:460px; max-height:820px; padding:0; overflow:hidden; }
@media (max-width: 768px) { .mlg-chart { height:calc(100vh - 280px); min-height:380px; } }
.mlg-chart > div { width:100%; height:100%; }
.mlg-ctrl { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; padding:14px 16px; }
.mlg-ctrl label { font-size:12px; font-weight:700; color:var(--ink2); display:flex; align-items:center; gap:8px; }
.mlg-ctrl select { min-width:130px; }
.mlg-legend { display:flex; flex-wrap:wrap; gap:8px 14px; font-size:11.5px; color:var(--ink2); }
.mlg-legend i { display:inline-block; width:9px; height:9px; border-radius:50%; margin-right:5px; vertical-align:middle; }
</style>
@endpush

@php
    $num = fn ($v) => number_format((int) $v);
    $name = $member->user?->name ?? $member->member_code;
    $isBiz = $member->isBusiness();
    $isBinary = $treeType === 'binary';
@endphp

@section('content')
<div class="mld">

    <header class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · สมาชิก · ผัง</div>
            <h1 class="mld-title">{{ $isBinary ? 'ผัง Binary' : 'ผังผู้บริโภค (PV)' }} ของ {{ $name }}</h1>
            <p class="mld-sub">
                {{ $member->member_code }} ·
                @if($isBiz)
                    <span class="mld-tag mld-tag--mg"><i class="fas fa-crown"></i> นักธุรกิจ</span>
                @else
                    <span class="mld-tag mld-tag--pv"><i class="fas fa-leaf"></i> ผู้บริโภค</span>
                @endif
                · แตะกล่องสมาชิกเพื่อดูรายละเอียด
            </p>
        </div>
        <div class="mld-actions">
            <a href="{{ route('admin.mlm.members.show', $member) }}" class="tp-btn"><i class="fas fa-id-card"></i> หน้าสมาชิก</a>
            <a href="{{ route('admin.mlm.members.index') }}" class="tp-btn"><i class="fas fa-arrow-left"></i> กลับรายชื่อ</a>
        </div>
    </header>

    <nav class="mld-tabs" aria-label="เลือกผัง">
        <a href="{{ route('admin.mlm.members.genealogy', ['member' => $member, 'depth' => $maxDepth]) }}" class="{{ $isBinary ? '' : 'is-on' }}" @if(! $isBinary) aria-current="page" @endif>
            <i class="fas fa-leaf"></i> ผังผู้บริโภค (PV)
        </a>
        @if($isBiz)
            <a href="{{ route('admin.mlm.genealogy.management', ['member' => $member->id]) }}"><i class="fas fa-crown"></i> ผังผู้บริหาร</a>
        @endif
        @if($binaryEnabled)
            <a href="{{ route('admin.mlm.members.genealogy', ['member' => $member, 'type' => 'binary', 'depth' => $maxDepth]) }}" class="{{ $isBinary ? 'is-on' : '' }}" @if($isBinary) aria-current="page" @endif>
                <i class="fas fa-code-branch"></i> Binary
            </a>
        @endif
    </nav>

    @unless($isBiz)
        <p class="mld-muted"><i class="fas fa-circle-info"></i> สมาชิกนี้เป็นผู้บริโภค จึงไม่มีผังผู้บริหาร — เลื่อนเป็นนักธุรกิจได้ที่หน้าสมาชิก</p>
    @endunless

    <div class="tp-card mlg-ctrl">
        <label for="mlg-depth">
            <i class="fas fa-layer-group"></i> แสดงลึก
            <select id="mlg-depth" class="mld-input" aria-label="ความลึกของผัง">
                {{-- ค่าที่ส่งมาทาง URL (1–10) ที่ไม่อยู่ในชุดปกติ ให้มีในรายการด้วย ไม่งั้นช่องจะโชว์ค่าผิด --}}
                @foreach(collect([3, 5, 7, 10, (int) $maxDepth])->unique()->sort()->values() as $d)
                    <option value="{{ $d }}" @selected($maxDepth === $d)>{{ $d }} ชั้น</option>
                @endforeach
            </select>
        </label>
        <div class="mlg-legend" aria-label="ความหมายของสี">
            <span><i style="background:#10b981"></i>ใช้งาน</span>{{-- สีต้องตรงกับที่ org-chart-viewer.js ใช้ --}}
            <span><i style="background:#f59e0b"></i>ช่วงผ่อนผัน</span>
            <span><i style="background:#6b7280"></i>ไม่ใช้งาน</span>
            <span><i style="background:#ef4444"></i>ระงับ</span>
        </div>
    </div>

    @if($treeData)
        <div class="tp-card mlg-chart"><div id="org-chart-viewer" role="img" aria-label="ผังสายงานของ {{ $name }}"></div></div>
    @else
        <div class="tp-card mld-card">
            <p class="mld-empty"><i class="fas fa-triangle-exclamation"></i> โหลดผังไม่สำเร็จ — ลองรีเฟรชหน้า หรือเลือกความลึกน้อยลง (ระบบบันทึกสาเหตุไว้แล้ว)</p>
        </div>
    @endif

    <div class="mld-kpis">
        <div class="tp-card mld-kpi mld-tree-pv">
            <span class="mld-kpi__ic"><i class="fas fa-users"></i></span>
            <div><div class="mld-kpi__lbl">คนในผังที่แสดง</div><div class="mld-kpi__val" id="mlg-node-count">-</div><div class="mld-kpi__sub">ลึกสุด {{ $maxDepth }} ชั้น</div></div>
        </div>
        @if($isBinary)
            <div class="tp-card mld-kpi mld-tree-pv">
                <span class="mld-kpi__ic"><i class="fas fa-arrow-left"></i></span>
                <div><div class="mld-kpi__lbl">ขาซ้าย</div><div class="mld-kpi__val">{{ $num($member->left_leg_members) }}</div><div class="mld-kpi__sub">คน</div></div>
            </div>
            <div class="tp-card mld-kpi mld-tree-pv">
                <span class="mld-kpi__ic"><i class="fas fa-arrow-right"></i></span>
                <div><div class="mld-kpi__lbl">ขาขวา</div><div class="mld-kpi__val">{{ $num($member->right_leg_members) }}</div><div class="mld-kpi__sub">คน</div></div>
            </div>
        @else
            <div class="tp-card mld-kpi mld-tree-pv">
                <span class="mld-kpi__ic"><i class="fas fa-user-plus"></i></span>
                <div><div class="mld-kpi__lbl">แนะนำตรง</div><div class="mld-kpi__val">{{ $num($directReferrals) }}</div><div class="mld-kpi__sub">สมัครด้วยรหัสของคนนี้</div></div>
            </div>
            <div class="tp-card mld-kpi mld-tree-pv">
                <span class="mld-kpi__ic"><i class="fas fa-users"></i></span>
                <div><div class="mld-kpi__lbl">ทีมผังผู้บริโภค</div><div class="mld-kpi__val">{{ $num($consumerTeamTotal) }}</div><div class="mld-kpi__sub">5 ชั้นที่ได้คอม PV</div></div>
            </div>
            <div class="tp-card mld-kpi mld-tree-pv">
                <span class="mld-kpi__ic"><i class="fas fa-layer-group"></i></span>
                <div><div class="mld-kpi__lbl">ชั้นลึกสุดที่มีคน</div><div class="mld-kpi__val" id="mlg-max-depth">-</div><div class="mld-kpi__sub">ในช่วงที่แสดง</div></div>
            </div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/js/org-chart-viewer.js') }}?v={{ @filemtime(public_path('assets/js/org-chart-viewer.js')) ?: '1' }}"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const treeData = @json($treeData);

    // เปลี่ยนความลึก = โหลดหน้าใหม่พร้อมค่าเดิมอื่น ๆ
    document.getElementById('mlg-depth').addEventListener('change', function () {
        const url = new URL(window.location.href);
        url.searchParams.set('depth', this.value);
        window.location.href = url.toString();
    });

    if (! treeData || typeof OrgChartViewer === 'undefined') { return; }

    const small = () => window.innerWidth < 768;
    const viewer = new OrgChartViewer('org-chart-viewer', {
        treeType: @json($treeType),
        maxDepth: {{ (int) $maxDepth }},
        nodeWidth: small() ? 160 : 200,
        nodeHeight: small() ? 110 : 120,
        horizontalSpacing: small() ? 20 : 40,
        verticalSpacing: small() ? 80 : 100,
        // แตะโหนด = ตัววาดผังเปิดหน้าต่างรายละเอียดเอง (มีปุ่ม "เปิดหน้าสมาชิก" / "ดูผังของคนนี้")
    });
    viewer.setData(treeData);

    setTimeout(function () {
        const n = document.getElementById('mlg-node-count');
        const d = document.getElementById('mlg-max-depth');
        if (n) { n.textContent = Number(viewer.nodeCount || 0).toLocaleString('th-TH'); }
        if (d) { d.textContent = viewer.maxDepthReached ?? '-'; }
    }, 100);

    // ปรับขนาดตามจอ
    let t;
    window.addEventListener('resize', function () {
        clearTimeout(t);
        t = setTimeout(function () {
            Object.assign(viewer.options, {
                nodeWidth: small() ? 160 : 200,
                nodeHeight: small() ? 110 : 120,
                horizontalSpacing: small() ? 20 : 40,
                verticalSpacing: small() ? 80 : 100,
            });
            viewer.nodeCount = 0;
            viewer.maxDepthReached = 0;
            viewer.render();
            viewer.fitToScreen();
        }, 250);
    });
});
</script>
@endpush
