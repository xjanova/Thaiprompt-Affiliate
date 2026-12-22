{{--
    ผังผู้บริโภค (PV) ของสมาชิกคนเดียว (แอดมิน) — MlmMemberController::genealogy · ธีม admin-royal (tr-*)
    ตัววาดผัง: public/assets/js/org-chart-viewer.js (รองรับโหมดมืดผ่าน html.dark)

    (2026-12-18) ยกจาก admin-v3 → V4 · ป้ายภาษาไทย · ไม่มีชื่อแผน/รายได้รวม · Binary เฉพาะเมื่อเปิด binary_enabled
                 · แตะโหนด = หน้าต่างรายละเอียดของตัววาดผัง · ผังผู้บริหารของคนนี้ = ลิงก์ไปหน้าผังผู้บริหาร
    ตัวแปร: $member, $treeData, $treeType ('unilevel'|'binary'), $maxDepth, $binaryEnabled,
           $directReferrals · $consumerTeamTotal (นับจากผังจริง ไม่ใช้ตัวนับที่เก็บไว้ซึ่งอาจค้าง)
--}}
@extends('layouts.admin-royal')

@section('title', 'ผังผู้บริโภค · '.($member->user?->name ?? $member->member_code))

@push('styles')
<style>
/* กล่องผัง — ความสูงตามจอ (ตัววาดผังต้องการกล่องที่มีความสูงแน่นอน) */
.mlg-chart { height:calc(100vh - 360px); min-height:460px; max-height:820px; padding:0; overflow:hidden; }
@media (max-width: 768px) { .mlg-chart { height:calc(100vh - 280px); min-height:380px; } }
.mlg-chart > div { width:100%; height:100%; }
/* ตัวเลขจำนวนคน/ชั้นของตัววาดผัง ซ้ำกับการ์ดสรุปด้านล่าง → ซ่อน */
.mlg-chart .n8n-stats { display:none !important; }
.mlg-ctrl { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; padding:14px 16px; }
.mlg-ctrl label { font-size:12px; font-weight:700; color:var(--tr-muted); display:flex; align-items:center; gap:8px; }
.mlg-ctrl select { width:auto; min-width:130px; }
.mlg-legend { display:flex; flex-wrap:wrap; gap:8px 14px; font-size:11.5px; color:var(--tr-muted); }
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
<div class="space-y-4 md:space-y-5">

    <x-royal.page-header :title="($isBinary ? 'ผัง Binary' : 'ผังผู้บริโภค (PV)').' ของ '.$name" icon="fa-sitemap" class="!mb-0" :sub="$member->member_code.' · '.($isBiz ? 'นักธุรกิจ' : 'ผู้บริโภค').' · แตะกล่องสมาชิกเพื่อดูรายละเอียด'" :back="route('admin.mlm.members.index')">
        <a href="{{ route('admin.mlm.members.show', $member) }}" class="tr-btn"><i class="fas fa-id-card" aria-hidden="true"></i> หน้าสมาชิก</a>
    </x-royal.page-header>

    <nav class="tr-tabs" aria-label="เลือกผัง">
        <a href="{{ route('admin.mlm.members.genealogy', ['member' => $member, 'depth' => $maxDepth]) }}" class="tr-tab" @if(! $isBinary) aria-current="page" @endif>
            <i class="fas fa-leaf"></i> ผังผู้บริโภค (PV)
        </a>
        @if($isBiz)
            <a class="tr-tab" href="{{ route('admin.mlm.genealogy.management', ['member' => $member->id]) }}"><i class="fas fa-crown"></i> ผังผู้บริหาร</a>
        @endif
        @if($binaryEnabled)
            <a href="{{ route('admin.mlm.members.genealogy', ['member' => $member, 'type' => 'binary', 'depth' => $maxDepth]) }}" class="tr-tab" @if($isBinary) aria-current="page" @endif>
                <i class="fas fa-code-branch"></i> Binary
            </a>
        @endif
    </nav>

    @unless($isBiz)
        <p class="tr-hint"><i class="fas fa-circle-info"></i> สมาชิกนี้เป็นผู้บริโภค จึงไม่มีผังผู้บริหาร — เลื่อนเป็นนักธุรกิจได้ที่หน้าสมาชิก</p>
    @endunless

    <div class="tr-card mlg-ctrl">
        <label for="mlg-depth">
            <i class="fas fa-layer-group"></i> แสดงลึก
            <select id="mlg-depth" class="tr-select" aria-label="ความลึกของผัง">
                {{-- ค่าที่ส่งมาทาง URL (1–10) ที่ไม่อยู่ในชุดปกติ ให้มีในรายการด้วย ไม่งั้นช่องจะโชว์ค่าผิด --}}
                @foreach(collect([3, 5, 7, 10, (int) $maxDepth])->unique()->sort()->values() as $d)
                    <option value="{{ $d }}" @selected($maxDepth === $d)>{{ $d }} ชั้น</option>
                @endforeach
            </select>
        </label>
        <div class="mlg-legend" aria-label="ความหมายของสี">
            <span><i class="bg-tr-success-fill"></i>ใช้งาน</span>{{-- สีต้องตรงกับที่ org-chart-viewer.js ใช้ --}}
            <span><i class="bg-tr-warning-fill"></i>ช่วงผ่อนผัน</span>
            <span><i style="background:var(--tr-muted)"></i>ไม่ใช้งาน</span>
            <span><i class="bg-tr-danger-fill"></i>ระงับ</span>
        </div>
    </div>

    @if($treeData)
        <div class="tr-card mlg-chart"><div id="org-chart-viewer" role="img" aria-label="ผังสายงานของ {{ $name }}"></div></div>
    @else
        <div class="tr-card tr-card-body">
            <p class="tr-empty"><i class="fas fa-triangle-exclamation"></i> โหลดผังไม่สำเร็จ — ลองรีเฟรชหน้า หรือเลือกความลึกน้อยลง (ระบบบันทึกสาเหตุไว้แล้ว)</p>
        </div>
    @endif

    @php
        // ตัวเลขสองช่องเติมด้วย JS หลังวาดผังเสร็จ (คง id เดิม)
        $live = fn (string $id) => new \Illuminate\Support\HtmlString('<span id="'.$id.'">-</span>');
        $kpis = [['label' => 'คนในผังที่แสดง', 'value' => $live('mlg-node-count'), 'icon' => 'fa-users', 'note' => 'ลึกสุด '.$maxDepth.' ชั้น']];
        if ($isBinary) {
            $kpis[] = ['label' => 'ขาซ้าย', 'value' => $num($member->left_leg_members), 'icon' => 'fa-arrow-left', 'unit' => 'คน'];
            $kpis[] = ['label' => 'ขาขวา', 'value' => $num($member->right_leg_members), 'icon' => 'fa-arrow-right', 'unit' => 'คน'];
        } else {
            $kpis[] = ['label' => 'แนะนำตรง', 'value' => $num($directReferrals), 'icon' => 'fa-user-plus', 'note' => 'สมัครด้วยรหัสของคนนี้'];
            $kpis[] = ['label' => 'ทีมผังผู้บริโภค', 'value' => $num($consumerTeamTotal), 'icon' => 'fa-users', 'note' => '5 ชั้นที่ได้คอม PV'];
            $kpis[] = ['label' => 'ชั้นลึกสุดที่มีคน', 'value' => $live('mlg-max-depth'), 'icon' => 'fa-layer-group', 'note' => 'ในช่วงที่แสดง'];
        }
    @endphp
    <x-royal.stats :items="$kpis" />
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
