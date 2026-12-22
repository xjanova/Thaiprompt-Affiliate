@extends('layouts.admin-royal')

@section('title', 'AI Monitoring Dashboard')

@section('content')
<div x-data="aiMonitor()">
    <x-royal.page-header title="ติดตามระบบ AI" icon="fa-chart-line" sub="อัปเดตตัวเลขอัตโนมัติทุก 5 วินาที">
        <span class="tr-pill" :class="offline ? 'is-danger' : 'is-success'">
            <i class="fas" :class="loading ? 'fa-rotate fa-spin' : (offline ? 'fa-triangle-exclamation' : 'fa-circle')" aria-hidden="true"></i>
            <span x-text="offline ? 'อัปเดตไม่สำเร็จ' : 'สดตอนนี้'">สดตอนนี้</span>
        </span>
    </x-royal.page-header>

    {{-- ตัวเลขสด: JS เขียนทับ [data-value] จึงใช้โครง tr-stats ตรง ๆ --}}
    <div class="tr-card tr-stats mb-4">
        <div class="tr-stat" x-ref="cpu">
            <i class="fas fa-microchip" aria-hidden="true"></i>
            <span class="tr-stat-t">
                <span class="tr-stat-l">การใช้งาน CPU</span>
                <span class="tr-stat-v"><b data-value>{{ number_format($summary['cpu_usage'], 1) }}%</b><span class="tr-pill" :class="level(data.cpu_usage).tone" x-text="level(data.cpu_usage).text"></span></span>
            </span>
        </div>
        <div class="tr-stat" x-ref="memory">
            <i class="fas fa-memory" aria-hidden="true"></i>
            <span class="tr-stat-t">
                <span class="tr-stat-l">การใช้หน่วยความจำ</span>
                <span class="tr-stat-v"><b data-value>{{ number_format($summary['memory_usage'], 1) }}%</b><span class="tr-pill" :class="level(data.memory_usage).tone" x-text="level(data.memory_usage).text"></span></span>
            </span>
        </div>
        <div class="tr-stat" x-ref="requests">
            <i class="fas fa-right-left" aria-hidden="true"></i>
            <span class="tr-stat-t">
                <span class="tr-stat-l">คำขอต่อนาที</span>
                <span class="tr-stat-v"><b data-value>{{ number_format($summary['requests_per_minute']) }}</b><span class="tr-hint" x-text="trend.requests">คงที่</span></span>
            </span>
        </div>
        <div class="tr-stat" x-ref="conversations">
            <i class="fas fa-comments" aria-hidden="true"></i>
            <span class="tr-stat-t">
                <span class="tr-stat-l">การสนทนาที่ใช้งานอยู่</span>
                <span class="tr-stat-v"><b data-value>{{ number_format($summary['active_conversations']) }}</b><span class="tr-hint" x-text="trend.conversations">คงที่</span></span>
            </span>
        </div>
    </div>

    <div class="grid xl:grid-cols-2 gap-4">
        @foreach([
            'requestsChart' => ['ปริมาณคำขอ', 'fa-chart-area'],
            'responseTimeChart' => ['เวลาตอบสนอง (ms)', 'fa-gauge-high'],
            'cpuChart' => ['แนวโน้มการใช้ CPU (%)', 'fa-microchip'],
            'memoryChart' => ['แนวโน้มการใช้หน่วยความจำ (%)', 'fa-memory'],
        ] as $canvas => [$label, $icon])
            <x-royal.card :title="$label" :icon="$icon" hint="24 ชั่วโมงที่ผ่านมา">
                <div class="relative h-[260px]"><canvas id="{{ $canvas }}" aria-label="{{ $label }}" role="img"></canvas></div>
            </x-royal.card>
        @endforeach
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
function aiMonitor() {
    return {
        data: @js($summary),
        loading: false,
        offline: false,
        trend: { requests: 'คงที่', conversations: 'คงที่' },

        level(value) {
            if (value < 70) return { tone: 'is-success', text: 'ปกติ' };
            if (value < 85) return { tone: 'is-warning', text: 'เตือน' };
            return { tone: 'is-danger', text: 'วิกฤต' };
        },
        diff(current, previous) {
            const d = current - previous;
            if (Math.abs(d) < 0.1) return 'คงที่';
            return (d > 0 ? 'เพิ่มขึ้น +' : 'ลดลง ') + d.toFixed(1);
        },
        set(ref, text) { this.$refs[ref].querySelector('[data-value]').textContent = text; },

        init() {
            // รอให้สคริปต์ Chart.js ท้ายหน้าโหลดเสร็จก่อน
            document.addEventListener('DOMContentLoaded', () => this.charts(), { once: true });
            if (document.readyState === 'complete') this.charts();
            this.timer = setInterval(() => this.update(), 5000);
        },
        destroy() { clearInterval(this.timer); },

        async charts() {
            if (typeof Chart === 'undefined' || this.drawn) return;
            this.drawn = true;
            const css = getComputedStyle(document.documentElement);
            const color = (name) => css.getPropertyValue(name).trim();
            const metrics = { requests: 'requestsChart', response_time: 'responseTimeChart', cpu: 'cpuChart', memory: 'memoryChart' };
            for (const [metric, id] of Object.entries(metrics)) {
                try {
                    const res = await fetch(`/admin/ai-monitoring/timeseries?metric=${metric}`, { headers: { 'Accept': 'application/json' } });
                    const json = await res.json();
                    new Chart(document.getElementById(id), {
                        type: 'line',
                        data: { labels: json.data.labels, datasets: [{ data: json.data.data, borderColor: color('--tr-chart'), backgroundColor: color('--tr-chart') + '22', borderWidth: 2, fill: true, tension: 0.3, pointRadius: 0 }] },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            interaction: { intersect: false, mode: 'index' },
                            plugins: { legend: { display: false } },
                            scales: {
                                x: { grid: { display: false }, ticks: { maxTicksLimit: 10, color: color('--tr-muted') } },
                                y: { beginAtZero: true, grid: { color: color('--tr-line') }, ticks: { maxTicksLimit: 6, color: color('--tr-muted') } },
                            },
                        },
                    });
                } catch (e) {
                    this.offline = true;
                }
            }
        },

        async update() {
            if (this.loading || document.hidden) return;
            this.loading = true;
            try {
                const res = await fetch('/admin/ai-monitoring/dashboard-summary', { headers: { 'Accept': 'application/json' } });
                if (!res.ok) throw new Error(res.status);
                const next = (await res.json()).data;
                this.trend = {
                    requests: this.diff(next.requests_per_minute, this.data.requests_per_minute),
                    conversations: this.diff(next.active_conversations, this.data.active_conversations),
                };
                this.data = next;
                this.set('cpu', Number(next.cpu_usage).toFixed(1) + '%');
                this.set('memory', Number(next.memory_usage).toFixed(1) + '%');
                this.set('requests', Number(next.requests_per_minute).toLocaleString());
                this.set('conversations', Number(next.active_conversations).toLocaleString());
                this.offline = false;
            } catch (e) {
                this.offline = true;
            } finally {
                this.loading = false;
            }
        },
    };
}
</script>
@endpush
