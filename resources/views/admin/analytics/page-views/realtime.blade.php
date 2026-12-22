@extends('layouts.admin-royal')

@section('title', 'การเข้าชมแบบเรียลไทม์')

@section('content')
<div x-data="trLiveViews()">
    <x-royal.page-header title="การเข้าชมแบบเรียลไทม์" icon="fa-bolt" sub="อัปเดตทุก 10 วินาที" :back="route('admin.analytics.page-views.index')">
        <span class="tr-pill" x-bind:class="failed ? 'is-danger' : 'is-success'">
            <i class="fas fa-circle" aria-hidden="true"></i><span x-text="failed ? 'ดึงข้อมูลไม่ได้' : 'ออนไลน์'">ออนไลน์</span>
        </span>
    </x-royal.page-header>

    <div class="space-y-4 md:space-y-5">
        <div class="tr-total">
            <span class="tr-hint">ผู้ใช้ที่ Active ตอนนี้ (5 นาทีล่าสุด)</span>
            <b id="active-counter" x-text="active">—</b>
        </div>

        <div class="grid xl:grid-cols-3 gap-4 md:gap-5">
            <x-royal.card title="การเข้าชมรายนาที" hint="(1 ชั่วโมงล่าสุด)" icon="fa-chart-column" class="xl:col-span-2">
                <div class="relative h-72"><canvas id="hourlyChart" role="img" aria-label="กราฟการเข้าชมรายนาที"></canvas></div>
            </x-royal.card>

            <x-royal.card title="หน้าที่กำลังดูตอนนี้" icon="fa-fire">
                {{-- x-text เท่านั้น: path มาจากคำขอของผู้เข้าชม ห้ามต่อเป็น HTML --}}
                <dl class="tr-dl max-h-72 overflow-y-auto" x-show="pages.length" x-cloak>
                    <template x-for="page in pages" :key="page.path">
                        <div><dt class="break-all" x-text="page.path"></dt><dd class="tr-num" x-text="page.views"></dd></div>
                    </template>
                </dl>
                <p class="tr-hint text-center py-8 m-0" x-show="!pages.length" x-text="loaded ? 'ไม่มีการเข้าชมในขณะนี้' : 'กำลังโหลด...'">กำลังโหลด...</p>
            </x-royal.card>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
function trLiveViews() {
    let chart = null; // เก็บนอก Alpine กัน proxy ครอบ object ของ Chart.js
    let rows = [];
    const css = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();

    function draw() {
        if (typeof Chart === 'undefined') return;
        chart?.destroy();
        Chart.defaults.font.family = css('--tr-font');
        const axis = { ticks: { color: css('--tr-muted'), maxRotation: 0 }, grid: { color: css('--tr-line') } };
        chart = new Chart(document.getElementById('hourlyChart'), {
            type: 'bar',
            data: { labels: rows.map((d) => String(d.minute).slice(-5)), datasets: [{ label: 'Page Views', data: rows.map((d) => Number(d.views)), backgroundColor: css('--tr-chart'), borderRadius: 4 }] },
            options: { responsive: true, maintainAspectRatio: false, animation: false, plugins: { legend: { display: false } }, scales: { x: axis, y: { ...axis, beginAtZero: true } } },
        });
    }

    return {
        active: '—',
        pages: [],
        loaded: false,
        failed: false,

        init() {
            this.$nextTick(() => { draw(); this.tick(); });
            setInterval(() => this.tick(), 10000);
            new MutationObserver(draw).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
        },

        async tick() {
            try {
                const res = await fetch(@js(route('admin.analytics.page-views.realtime-data')), { headers: { Accept: 'application/json' } });
                const json = await res.json();
                if (!res.ok || !json.success) throw new Error('load failed');
                this.active = Number(json.data.active_now).toLocaleString('th-TH');
                this.pages = json.data.current_pages;
                rows = json.data.last_hour;
                this.failed = false;
                this.loaded = true;
                draw();
            } catch (e) {
                console.error('Error fetching realtime data:', e);
                this.failed = true;
            }
        },
    };
}
</script>
@endpush
