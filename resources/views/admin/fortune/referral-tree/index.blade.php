{{-- ผังสายงานดูดวง (L1/L2) — หน้าพิเศษ: หัวหน้า + แถบเลือก + ผังเต็มความกว้าง
     OrgChartViewer (lib กลาง) · ข้อมูลจาก admin.fortune.referral-tree.tree-data --}}
@extends('layouts.admin-royal')

@section('title', 'ผังสายงานดูดวง')

@section('content')
<x-royal.page-header title="ผังสายงานดูดวง" icon="fa-sitemap" sub="โครงสร้างการแนะนำเพื่อนดูดวง L1/L2" />

<div class="space-y-4 md:space-y-5">
    <section class="tr-card">
        <div class="flex flex-wrap items-end gap-3 p-4">
            <div class="flex-1 min-w-0" style="min-width:min(16rem,100%);">
                <label class="tr-label" for="member-selector">สมาชิก</label>
                <select id="member-selector" class="tr-select">
                    <option value="">-- เลือกสมาชิก --</option>
                    @foreach($members as $member)
                        <option value="{{ $member->id }}" data-code="{{ $member->member_code }}">{{ $member->member_code }} - {{ $member->user->name ?? 'Unknown' }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="tr-label" for="depth-selector">ความลึก</label>
                <select id="depth-selector" class="tr-select">
                    <option value="3">3 ระดับ</option>
                    <option value="5" selected>5 ระดับ</option>
                    <option value="7">7 ระดับ</option>
                    <option value="10">10 ระดับ</option>
                </select>
            </div>
            <button id="btn-view-tree" type="button" class="tr-btn tr-btn-primary"><i class="fas fa-eye" aria-hidden="true"></i> แสดงผังสายงาน</button>
        </div>
    </section>

    <section class="tr-card">
        <div class="tr-card-h pb-3">
            <i class="fas fa-sitemap" aria-hidden="true"></i>
            <h2>โครงสร้างสายงาน</h2>
            <div id="current-member-info" class="tr-card-act tr-hint" style="display:none;">กำลังดู: <span id="current-member-name"></span></div>
        </div>
        <div class="px-4 pb-4">
            <div id="org-chart-shell" class="rounded-xl border border-tr-border overflow-hidden min-h-[520px]" style="height:calc(100vh - 320px)">
                <div class="w-full h-full" id="fortune-tree-container"></div>
            </div>
            <p class="tr-help">ลากเพื่อเลื่อน · scroll หรือบีบนิ้วเพื่อซูม · L1 = สายตรง, L2 = ผู้แนะนำของผู้แนะนำ</p>
        </div>
    </section>
</div>
@endsection

@push('scripts')
{{-- ซ่อนอีโมจิของตัววาดผังกลาง (มีข้อความกำกับอยู่แล้ว) --}}
<style>#fortune-tree-container .n8n-stat-icon, #fortune-tree-container .wf-stat-icon { display:none; }</style>
{{-- org-tree viz lib เดิม (เก็บ logic 100% — เป็น org tree ไม่ใช่ data chart) --}}
<script src="{{ asset('assets/js/org-chart-viewer.js') }}?v={{ @filemtime(public_path('assets/js/org-chart-viewer.js')) ?: '1' }}"></script>
<style>
    /* ปรับความสูง container ผังให้ responsive (ย้ายมาจาก styles stack เดิม) */
    @media (max-width: 768px) {
        #org-chart-shell {
            height: calc(100vh - 360px) !important;
            min-height: 400px !important;
        }
    }
</style>
<script>
document.addEventListener('DOMContentLoaded', function() {
    let viewer = null;
    const container = document.getElementById('fortune-tree-container');
    const memberSelector = document.getElementById('member-selector');
    const depthSelector = document.getElementById('depth-selector');
    const btnView = document.getElementById('btn-view-tree');
    const currentMemberInfo = document.getElementById('current-member-info');
    const currentMemberName = document.getElementById('current-member-name');

    /**
     * โหลดและแสดงผังสายงานดูดวง
     * คง AJAX endpoint + payload เดิม 100%
     */
    async function loadFortuneTree() {
        const memberId = memberSelector.value;
        const depth = depthSelector.value;

        if (!memberId) {
            // แจ้งเตือนผ่าน toast ของ layout V4 (fallback alert)
            window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'warning', message: 'กรุณาเลือกสมาชิก' } }));
            return;
        }

        // แสดงชื่อสมาชิกที่เลือก
        const selectedOption = memberSelector.options[memberSelector.selectedIndex];
        currentMemberName.textContent = selectedOption.text;
        currentMemberInfo.style.display = '';

        // สร้าง viewer ถ้ายังไม่มี
        if (!viewer) {
            viewer = new OrgChartViewer(container, {
                treeType: 'unilevel',
                maxDepth: parseInt(depth),
                nodeWidth: window.innerWidth < 768 ? 160 : 200,
                nodeHeight: window.innerWidth < 768 ? 110 : 120,
                horizontalSpacing: window.innerWidth < 768 ? 20 : 40,
                verticalSpacing: window.innerWidth < 768 ? 80 : 100
            });
        } else {
            viewer.options.maxDepth = parseInt(depth);
            viewer.showLoading();
        }

        // Fetch tree data จาก API (endpoint + query เดิม)
        try {
            const response = await fetch(`/admin/fortune/referral-tree/${memberId}/tree-data?depth=${depth}`);
            const result = await response.json();

            if (result.success && result.data) {
                viewer.setData(result.data);
            } else {
                viewer.hideLoading();
                window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: 'ไม่พบข้อมูลผังสายงาน' } }));
            }
        } catch (error) {
            console.error('Error loading fortune tree:', error);
            if (viewer) viewer.hideLoading();
            window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: 'เกิดข้อผิดพลาดในการโหลดข้อมูล' } }));
        }
    }

    // Event Listeners
    btnView.addEventListener('click', loadFortuneTree);

    // เปลี่ยน depth ให้โหลดใหม่
    depthSelector.addEventListener('change', function() {
        if (viewer && memberSelector.value) {
            loadFortuneTree();
        }
    });

    // Auto-load สมาชิกคนแรกถ้ามี
    const firstMember = memberSelector.querySelector('option:nth-child(2)');
    if (firstMember) {
        memberSelector.value = firstMember.value;
        loadFortuneTree();
    }

    // จัดการ responsive resize ของผัง
    let resizeTimeout;
    window.addEventListener('resize', function() {
        clearTimeout(resizeTimeout);
        resizeTimeout = setTimeout(() => {
            if (viewer) {
                viewer.options.nodeWidth = window.innerWidth < 768 ? 160 : 200;
                viewer.options.nodeHeight = window.innerWidth < 768 ? 110 : 120;
                viewer.options.horizontalSpacing = window.innerWidth < 768 ? 20 : 40;
                viewer.options.verticalSpacing = window.innerWidth < 768 ? 80 : 100;

                if (viewer.data) {
                    viewer.nodeCount = 0;
                    viewer.maxDepthReached = 0;
                    viewer.render();
                    viewer.fitToScreen();
                }
            }
        }, 250);
    });
});
</script>
@endpush
