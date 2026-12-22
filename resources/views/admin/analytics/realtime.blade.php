@extends('layouts.admin-royal')

@section('title', 'ระบบแบบเรียลไทม์')

{{-- หน้า: สถิติระบบสด — ดึง AnalyticsController@realtime?ajax=1 ทุก 5 วินาที แล้วต่อจุดกราฟในเบราว์เซอร์ --}}
@section('content')
<div x-data="trRealtime()">
    <x-royal.page-header title="ระบบแบบเรียลไทม์" icon="fa-bolt" sub="อัปเดตทุก 5 วินาที" :back="route('admin.analytics.index')">
        <span class="tr-pill" x-bind:class="failed ? 'is-danger' : 'is-success'">
            <i class="fas fa-circle" aria-hidden="true"></i><span x-text="failed ? 'ดึงข้อมูลไม่ได้' : 'อัปเดต ' + updatedAt">กำลังโหลด</span>
        </span>
    </x-royal.page-header>

    <div class="space-y-4 md:space-y-5">
        <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
            <x-royal.kpi label="ผู้ใช้งานขณะนี้" icon="fa-users" value=""><span class="tr-kpi-value block" x-text="show('active_users')">—</span></x-royal.kpi>
            <x-royal.kpi label="คำขอต่อวินาที" icon="fa-bolt" value=""><span class="tr-kpi-value block" x-text="show('request_rate', 1)">—</span></x-royal.kpi>
            <x-royal.kpi label="CPU (%)" icon="fa-microchip" value=""><span class="tr-kpi-value block" x-text="show('cpu_usage', 1)">—</span></x-royal.kpi>
            <x-royal.kpi label="หน่วยความจำ (%)" icon="fa-memory" value=""><span class="tr-kpi-value block" x-text="show('memory_usage', 1)">—</span></x-royal.kpi>
        </div>

        <div class="tr-alert" x-bind:class="healthTone()">
            <i class="fas fa-heart-pulse" aria-hidden="true"></i>
            <div>
                <strong x-text="healthText()">กำลังตรวจสอบสุขภาพระบบ</strong>
                <ul x-show="(health?.issues || []).length" x-cloak>
                    <template x-for="issue in (health?.issues || [])" :key="issue"><li x-text="issue"></li></template>
                </ul>
            </div>
        </div>

        <div class="grid xl:grid-cols-2 gap-4 md:gap-5">
            <x-royal.card title="ทรัพยากรระบบ" hint="(%)" icon="fa-server">
                <div class="relative h-64"><canvas id="systemChart" role="img" aria-label="กราฟ CPU และหน่วยความจำ"></canvas></div>
            </x-royal.card>
            <x-royal.card title="อัตราคำขอ" hint="(ครั้ง/วินาที)" icon="fa-bolt">
                <div class="relative h-64"><canvas id="requestChart" role="img" aria-label="กราฟอัตราคำขอ"></canvas></div>
            </x-royal.card>
            <x-royal.card title="เวลาตอบสนองเฉลี่ย" hint="(ms)" icon="fa-stopwatch">
                <div class="relative h-64"><canvas id="responseTimeChart" role="img" aria-label="กราฟเวลาตอบสนอง"></canvas></div>
            </x-royal.card>
            <x-royal.card title="รหัสตอบกลับ HTTP" icon="fa-globe">
                <div class="relative h-64"><canvas id="httpStatusChart" role="img" aria-label="กราฟรหัสตอบกลับ HTTP"></canvas></div>
            </x-royal.card>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
function trRealtime() {
    const charts = {}; // เก็บนอก Alpine กัน proxy ครอบ object ของ Chart.js
    const points = [];
    const MAX = 120; // 10 นาที ที่ 5 วินาที/จุด
    const css = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();
    const series = {
        systemChart: { type: 'line', max: 100, items: [['cpu_usage', 'CPU %', '--tr-chart'], ['memory_usage', 'หน่วยความจำ %', '--tr-gold-line']] },
        requestChart: { type: 'line', items: [['request_rate', 'คำขอ/วินาที', '--tr-chart']] },
        responseTimeChart: { type: 'line', items: [['avg_response_time', 'เฉลี่ย (ms)', '--tr-chart']] },
        httpStatusChart: { type: 'bar', stacked: true, items: [['http_2xx', '2xx สำเร็จ', '--tr-chart'], ['http_3xx', '3xx เปลี่ยนเส้นทาง', '--tr-gold-line'], ['http_4xx', '4xx ฝั่งผู้ใช้', '--tr-violet'], ['http_5xx', '5xx เซิร์ฟเวอร์', '--tr-danger']] },
    };

    function draw() {
        if (typeof Chart === 'undefined') return;
        Chart.defaults.font.family = css('--tr-font');
        Object.entries(series).forEach(([id, cfg]) => {
            charts[id]?.destroy();
            charts[id] = new Chart(document.getElementById(id), {
                type: cfg.type,
                data: {
                    labels: points.map((p) => p.t),
                    datasets: cfg.items.map(([key, label, color]) => ({
                        label, data: points.map((p) => Number(p[key] || 0)),
                        borderColor: css(color), backgroundColor: css(color), borderWidth: 2, tension: 0.2,
                    })),
                },
                options: {
                    responsive: true, maintainAspectRatio: false, animation: false,
                    plugins: { legend: { labels: { color: css('--tr-ink'), boxWidth: 12 } } },
                    scales: {
                        x: { stacked: !!cfg.stacked, ticks: { color: css('--tr-muted'), maxRotation: 0, autoSkip: true, maxTicksLimit: 6 }, grid: { color: css('--tr-line') } },
                        y: { stacked: !!cfg.stacked, beginAtZero: true, max: cfg.max, ticks: { color: css('--tr-muted') }, grid: { color: css('--tr-line') } },
                    },
                },
            });
        });
    }

    return {
        metrics: {},
        health: null,
        failed: false,
        updatedAt: '',

        init() {
            this.$nextTick(() => { draw(); this.tick(); });
            setInterval(() => this.tick(), 5000);
            new MutationObserver(draw).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
        },

        async tick() {
            try {
                const res = await fetch(@js(route('admin.analytics.realtime').'?ajax=1'), { headers: { Accept: 'application/json' } });
                const json = await res.json();
                if (!res.ok || !json.success) throw new Error('load failed');
                this.failed = false;
                this.health = json.data.health;
                this.updatedAt = new Date().toLocaleTimeString('th-TH');
                // ยังไม่เคยเก็บสถิติ = metrics เป็น null → ไม่ต่อจุดศูนย์ปลอมลงกราฟ
                if (!json.data.metrics) return;
                this.metrics = json.data.metrics;
                points.push({ ...this.metrics, t: this.updatedAt });
                if (points.length > MAX) points.shift();
                draw();
            } catch (e) {
                console.error(e);
                this.failed = true;
            }
        },

        // ค่าทศนิยมมาจาก cast decimal จึงเป็น string ต้องแปลงก่อนจัดรูป
        show(key, digits = 0) {
            const v = this.metrics[key];
            return v === null || v === undefined ? '—' : Number(v).toLocaleString('th-TH', { maximumFractionDigits: digits });
        },

        healthText() {
            return { healthy: 'ระบบทำงานปกติ', warning: 'มีบางส่วนต้องตรวจสอบ', critical: 'หลายส่วนมีปัญหา', unknown: 'ยังไม่มีสถิติระบบ' }[this.health?.status] || 'กำลังตรวจสอบสุขภาพระบบ';
        },

        healthTone() {
            return { healthy: 'is-success', warning: 'is-warning', critical: 'is-danger' }[this.health?.status] || '';
        },
    };
}
</script>
@endpush
