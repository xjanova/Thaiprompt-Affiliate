{{--
 | โครงหน้าสถิติระบบรายหมวด — อ่านแถวข้อมูลจริงจาก system_analytics ที่ AnalyticsController คืนมาใน data[]
 |   $pageTitle, $icon, $sub, $endpoint (URL), $filter = ['param' => 'hours', 'options' => [...], 'default' => 24]
 |   $kpis   = [['key' => คอลัมน์, 'label', 'icon', 'unit', 'digits', 'tone', 'agg' => last|sum|max], ...]
 |   $charts = [['title', 'icon', 'unit', 'series' => [['key','label','color' => ชื่อตัวแปร --tr-*]]], ...]  (1 กราฟ = 1 แกน y)
 --}}
@extends('layouts.admin-royal')

@section('title', $pageTitle)

@section('content')
<div x-data="trMetricPage({
        endpoint: @js($endpoint),
        param: @js($filter['param']),
        value: @js((string) $filter['default']),
        kpis: @js($kpis),
        charts: @js($charts),
    })">
    <x-royal.page-header :title="$pageTitle" :icon="$icon" :sub="$sub">
        <select class="tr-select" style="width:auto;" x-model="value" @change="load()" aria-label="ช่วงเวลา">
            @foreach($filter['options'] as $val => $label)
                <option value="{{ $val }}">{{ $label }}</option>
            @endforeach
        </select>
    </x-royal.page-header>

    <div class="space-y-4 md:space-y-5">
        @include('admin.analytics._tabs')

        <div class="tr-alert is-danger" x-show="failed" x-cloak>
            <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
            <div>โหลดข้อมูลไม่สำเร็จ <button type="button" class="tr-btn tr-btn-sm ml-2" @click="load()">ลองอีกครั้ง</button></div>
        </div>

        @php
            // ค่าเป็น HtmlString เพื่อให้ Alpine เติมตัวเลขหลังโหลดข้อมูล
            $statItems = collect($kpis)->values()->map(fn ($k, $i) => [
                'label' => $k['label'], 'icon' => $k['icon'], 'tone' => ($k['tone'] ?? 'gold') === 'gold' ? null : $k['tone'],
                'value' => new \Illuminate\Support\HtmlString('<span x-text="kpiValue('.$i.')">—</span>'),
            ])->all();
        @endphp
        <x-royal.stats :items="$statItems" />

        <div class="tr-card" x-show="!loading && !failed && rows.length === 0" x-cloak>
            <x-royal.empty icon="fa-chart-line" title="ยังไม่มีข้อมูลในช่วงเวลานี้"
                           text="ระบบเก็บสถิติเป็นรอบ (คำสั่ง analytics:collect) เมื่อมีข้อมูลแล้วกราฟจะแสดงที่นี่" />
        </div>

        <div class="grid xl:grid-cols-2 gap-4 md:gap-5" x-show="rows.length > 0" x-cloak>
            @foreach($charts as $i => $chart)
                <x-royal.card :title="$chart['title']" :icon="$chart['icon'] ?? 'fa-chart-line'">
                    <div class="relative h-64"><canvas id="trMetric{{ $i }}" role="img" aria-label="กราฟ{{ $chart['title'] }}"></canvas></div>
                </x-royal.card>
            @endforeach
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
function trMetricPage(cfg) {
    const instances = []; // เก็บนอก Alpine กัน proxy ครอบ object ของ Chart.js
    const css = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();

    return {
        value: cfg.value,
        rows: [],
        loading: true,
        failed: false,

        init() {
            this.load();
            new MutationObserver(() => this.draw())
                .observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
        },

        async load() {
            this.loading = true;
            this.failed = false;
            try {
                const res = await fetch(`${cfg.endpoint}?${cfg.param}=${encodeURIComponent(this.value)}&ajax=1`, { headers: { Accept: 'application/json' } });
                const json = await res.json();
                if (!res.ok || !json.success) throw new Error('load failed');
                // historical คืน data.metrics ส่วนหน้าอื่นคืน data เป็นแถวตรง ๆ
                this.rows = Array.isArray(json.data) ? json.data : (json.data?.metrics ?? []);
            } catch (e) {
                console.error(e);
                this.rows = [];
                this.failed = true;
            }
            this.loading = false;
            this.$nextTick(() => this.draw());
        },

        kpiValue(i) {
            const k = cfg.kpis[i];
            const nums = this.rows.map((r) => r[k.key]).filter((v) => v !== null && v !== undefined).map(Number);
            if (!nums.length) return '—';
            let v = nums[nums.length - 1];
            if (k.agg === 'sum') v = nums.reduce((a, b) => a + b, 0);
            if (k.agg === 'max') v = Math.max(...nums);
            return v.toLocaleString('th-TH', { maximumFractionDigits: k.digits ?? 0 }) + (k.unit ? ' ' + k.unit : '');
        },

        draw() {
            instances.splice(0).forEach((c) => c.destroy());
            if (!this.rows.length || typeof Chart === 'undefined') return;
            const labels = this.rows.map((r) => new Date(r.recorded_at).toLocaleString('th-TH', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }));
            Chart.defaults.font.family = css('--tr-font');

            cfg.charts.forEach((chart, i) => {
                const canvas = document.getElementById('trMetric' + i);
                if (!canvas) return;
                instances.push(new Chart(canvas, {
                    type: 'line',
                    data: {
                        labels,
                        datasets: chart.series.map((s) => ({
                            label: s.label,
                            data: this.rows.map((r) => r[s.key] === null ? null : Number(r[s.key])),
                            borderColor: css(s.color),
                            backgroundColor: css(s.color),
                            borderWidth: 2,
                            tension: 0.2,
                        })),
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: false,
                        interaction: { mode: 'index', intersect: false },
                        elements: { point: { radius: this.rows.length > 60 ? 0 : 2 } },
                        plugins: { legend: { labels: { color: css('--tr-ink'), boxWidth: 12 } } },
                        scales: {
                            x: { ticks: { color: css('--tr-muted'), maxRotation: 0, autoSkip: true, maxTicksLimit: 8 }, grid: { color: css('--tr-line') } },
                            y: { beginAtZero: true, ticks: { color: css('--tr-muted') }, grid: { color: css('--tr-line') }, title: { display: !!chart.unit, text: chart.unit || '', color: css('--tr-muted') } },
                        },
                    },
                }));
            });
        },
    };
}
</script>
@endpush
