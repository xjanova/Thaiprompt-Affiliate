{{-- ปรับผัง 4 มุมมอง (gnp-* / gnx-* / gnb-* / gnw-*) ให้เข้าชุดกรมท่า-ทอง: สีจากโทเคนกลาง ไม่ไล่สี ไม่มีอีโมจิ
     ต้อง include ท้ายบล็อก styles เพื่อให้ชนะสไตล์ในหน้า --}}
<style>
.tr-content .gnp { --gnp-pv:var(--tr-success); --gnp-mg:var(--tr-violet); --gnp-ok:var(--tr-success); --gnp-warn:var(--tr-warning); --gnp-bad:var(--tr-danger); }
.tr-content .gnp-trail span { background:var(--tr-success-fill); }
.tr-content .gnp :is(.gnp-av, .gnb-av, .gnx-initial, .gnp-panel__av > span) { background:var(--tr-primary); color:var(--tr-on-primary); }
.tr-content .gnp .gnx-avatar { background:var(--rank, var(--gnp-pv)); }
.tr-content .gnp .gnx-card::before { background:var(--rank, var(--gnp-pv)); }
/* พื้นกระดาน: เหลือเส้นตาราง เอาแสงเรืองออก */
.tr-content .gnp .gnx-bg { background-image:linear-gradient(var(--gnx-grid) 1px, transparent 1px), linear-gradient(90deg, var(--gnx-grid) 1px, transparent 1px); background-size:32px 32px; }
/* ไอคอนอีโมจิของตัววาดผังกลาง (workflow-diagram.js / org-chart-viewer.js) — มีข้อความกำกับอยู่แล้ว */
.tr-content .gnp :is(.wf-stat-icon, .n8n-stat-icon) { display:none; }
</style>
