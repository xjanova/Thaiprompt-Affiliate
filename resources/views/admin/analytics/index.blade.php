@extends('layouts.admin-royal')

@section('title', 'การวิเคราะห์ระบบ')

{{-- หน้า: ภาพรวมสถิติระบบ — AnalyticsController@index ($summary) + กราฟดึงผ่าน ?ajax=1 --}}
@section('content')
@php
    $health = $summary['health'] ?? ['status' => 'unknown'];
    $now = $summary['current'] ?? null;
    [$healthTone, $healthText] = match($health['status'] ?? 'unknown') {
        'healthy' => ['is-success', 'ระบบทำงานปกติ'],
        'warning' => ['is-warning', 'มีบางส่วนต้องตรวจสอบ'],
        'critical' => ['is-danger', 'หลายส่วนมีปัญหา'],
        default => ['', 'ยังไม่มีสถิติระบบ'],
    };
@endphp
<div x-data="analyticsManager()">
    <x-royal.page-header title="การวิเคราะห์ระบบ" icon="fa-chart-line" sub="ติดตามประสิทธิภาพและสถานะของระบบ">
        <button type="button" class="tr-btn" @click="refreshMetrics()" :disabled="loading">
            <i class="fas fa-rotate" :class="loading && 'fa-spin'" aria-hidden="true"></i> รีเฟรช
        </button>
        <a href="{{ route('admin.analytics.export') }}?days=7" class="tr-btn"><i class="fas fa-download" aria-hidden="true"></i> CSV 7 วัน</a>
        <button type="button" class="tr-btn tr-btn-primary" @click="collectMetrics()" :disabled="collecting">
            <i class="fas fa-database" aria-hidden="true"></i> เก็บสถิติตอนนี้
        </button>
    </x-royal.page-header>

    <div class="space-y-4 md:space-y-5">
        <div class="tr-alert {{ $healthTone }}">
            <i class="fas fa-heart-pulse" aria-hidden="true"></i>
            <div>
                <strong>{{ $healthText }}</strong> · อัปเดตล่าสุด <span x-text="lastUpdate">{{ now()->format('H:i:s') }}</span>
                @if(!empty($health['issues']))
                    <ul>@foreach($health['issues'] as $issue)<li>{{ $issue }}</li>@endforeach</ul>
                @endif
            </div>
        </div>

        <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
            <x-royal.kpi label="ผู้ใช้งานขณะนี้" icon="fa-users" value="" :note="'สูงสุด 24 ชม. '.number_format($summary['peak_users_24h'] ?? 0)">
                <span class="tr-kpi-value block" x-text="show('active_users')">{{ number_format($now->active_users ?? 0) }}</span>
            </x-royal.kpi>
            <x-royal.kpi label="คำขอต่อวินาที" icon="fa-bolt" value="" :note="'สูงสุด 24 ชม. '.number_format($summary['peak_requests_24h'] ?? 0, 1)">
                <span class="tr-kpi-value block" x-text="show('request_rate', 1)">{{ number_format($now->request_rate ?? 0, 1) }}</span>
            </x-royal.kpi>
            <x-royal.kpi label="เวลาตอบสนองเฉลี่ย (ms)" icon="fa-stopwatch" value="" :note="'P95 '.number_format($now->p95_response_time ?? 0).' ms'">
                <span class="tr-kpi-value block" x-text="show('avg_response_time')">{{ number_format($now->avg_response_time ?? 0) }}</span>
            </x-royal.kpi>
            <x-royal.kpi label="CPU (%)" icon="fa-microchip" value="">
                <span class="tr-kpi-value block" x-text="show('cpu_usage', 1)">{{ number_format($now->cpu_usage ?? 0, 1) }}</span>
            </x-royal.kpi>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-3 2xl:grid-cols-5 gap-3 md:gap-4">
            <x-royal.kpi label="หน่วยความจำ (%)" icon="fa-memory" value="">
                <span class="tr-kpi-value block" x-text="show('memory_usage', 1)">{{ number_format($now->memory_usage ?? 0, 1) }}</span>
            </x-royal.kpi>
            <x-royal.kpi label="Cache Hit Rate (%)" icon="fa-box-archive" value="">
                <span class="tr-kpi-value block" x-text="show('cache_hit_rate', 1)">{{ number_format($now->cache_hit_rate ?? 0, 1) }}</span>
            </x-royal.kpi>
            <x-royal.kpi label="การเชื่อมต่อฐานข้อมูล" icon="fa-database" value="" :note="'สูงสุดที่ตั้งไว้ '.number_format($now->db_connections_total ?? 151)">
                <span class="tr-kpi-value block" x-text="show('db_connections_active')">{{ number_format($now->db_connections_active ?? 0) }}</span>
            </x-royal.kpi>
            <x-royal.kpi label="อัตราข้อผิดพลาด (%)" icon="fa-triangle-exclamation" tone="warning" value="">
                <span class="tr-kpi-value block" x-text="show('error_rate', 2)">{{ number_format($now->error_rate ?? 0, 2) }}</span>
            </x-royal.kpi>
            <x-royal.kpi label="IP ที่ถูกบล็อก" icon="fa-shield-halved" tone="danger" value="">
                <span class="tr-kpi-value block" x-text="show('blocked_ips')">{{ number_format($now->blocked_ips ?? 0) }}</span>
            </x-royal.kpi>
        </div>

        {{-- กราฟ: กราฟละ 1 แกน y --}}
        <div class="grid xl:grid-cols-2 gap-4 md:gap-5">
            <x-royal.card title="ผู้ใช้งาน" icon="fa-users">
                <x-slot:actions>
                    <select class="tr-select" style="width:auto;" x-model="trafficPeriod" @change="loadTrafficData()" aria-label="ช่วงเวลาผู้ใช้งานและคำขอ">
                        <option value="1">1 ชั่วโมง</option>
                        <option value="24">24 ชั่วโมง</option>
                        <option value="168">7 วัน</option>
                    </select>
                </x-slot:actions>
                <div class="relative h-64"><canvas id="trafficChart" role="img" aria-label="กราฟผู้ใช้งาน"></canvas></div>
            </x-royal.card>

            <x-royal.card title="อัตราคำขอ" hint="(ครั้ง/วินาที)" icon="fa-bolt">
                <div class="relative h-64"><canvas id="requestRateChart" role="img" aria-label="กราฟอัตราคำขอ"></canvas></div>
            </x-royal.card>

            <x-royal.card title="ประสิทธิภาพระบบ" hint="(%)" icon="fa-server">
                <x-slot:actions>
                    <select class="tr-select" style="width:auto;" x-model="perfPeriod" @change="loadPerformanceData()" aria-label="ช่วงเวลาประสิทธิภาพ">
                        <option value="1">1 ชั่วโมง</option>
                        <option value="24">24 ชั่วโมง</option>
                        <option value="168">7 วัน</option>
                    </select>
                </x-slot:actions>
                <div class="relative h-64"><canvas id="performanceChart" role="img" aria-label="กราฟ CPU หน่วยความจำ ดิสก์"></canvas></div>
            </x-royal.card>

            <x-royal.card title="การกระจายเวลาตอบสนอง" hint="(ms · รอบล่าสุด)" icon="fa-stopwatch">
                <div class="relative h-64"><canvas id="responseTimeChart" role="img" aria-label="กราฟเวลาตอบสนอง"></canvas></div>
            </x-royal.card>

            <x-royal.card title="รหัสตอบกลับ HTTP" hint="(รอบล่าสุด)" icon="fa-globe">
                <div class="relative h-64"><canvas id="httpStatusChart" role="img" aria-label="กราฟรหัสตอบกลับ HTTP"></canvas></div>
            </x-royal.card>

            <x-royal.card title="การเชื่อมต่อฐานข้อมูล" hint="(24 ชม.)" icon="fa-database">
                <div class="relative h-64"><canvas id="databaseChart" role="img" aria-label="กราฟการเชื่อมต่อฐานข้อมูล"></canvas></div>
            </x-royal.card>

            <x-royal.card title="Cache Hit Rate" hint="(% · 24 ชม.)" icon="fa-box-archive" class="xl:col-span-2">
                <div class="relative h-64"><canvas id="cacheChart" role="img" aria-label="กราฟอัตราพบในแคช"></canvas></div>
            </x-royal.card>
        </div>

        <x-royal.card title="ความสามารถในการรองรับผู้ใช้งาน" icon="fa-bullseye">
            <div class="grid md:grid-cols-3 gap-3 md:gap-4 mb-4">
                <div class="tr-total">
                    <span class="tr-hint">การใช้งานปัจจุบัน</span>
                    <b>{{ number_format($now->active_users ?? 0) }} users</b>
                    <span class="tr-hint">{{ number_format(($now->active_users ?? 0) / 2000 * 100, 1) }}% ของความจุที่แนะนำ</span>
                </div>
                <div class="tr-total">
                    <span class="tr-hint">ความจุที่แนะนำ</span>
                    <b>1,000 - 2,000</b>
                    <span class="tr-hint">Concurrent users (การตั้งค่าปัจจุบัน)</span>
                </div>
                <div class="tr-total">
                    <span class="tr-hint">ความจุสูงสุด (หลังปรับปรุง)</span>
                    <b>5,000 - 10,000</b>
                    <span class="tr-hint">With Redis + Octane/Swoole</span>
                </div>
            </div>
            <h3 class="font-semibold text-tr-ink mb-2">คำแนะนำในการปรับปรุง</h3>
            <ul class="space-y-2 text-sm text-tr-muted">
                <li><i class="fas fa-check text-tr-success mr-2" aria-hidden="true"></i><strong>Phase 1 (Quick Wins):</strong> เปิดใช้ Redis, เพิ่ม Database Indexes → +50% capacity</li>
                <li><i class="fas fa-bolt text-tr-info mr-2" aria-hidden="true"></i><strong>Phase 2 (Medium):</strong> ติดตั้ง Laravel Octane/Swoole → +200-300% performance</li>
                <li><i class="fas fa-rocket text-tr-gold-ink mr-2" aria-hidden="true"></i><strong>Phase 3 (Long-term):</strong> Horizontal Scaling, Read Replicas → Support 10,000+ users</li>
            </ul>
        </x-royal.card>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
function analyticsManager() {
    const charts = {}; // เก็บนอก Alpine กัน proxy ครอบ object ของ Chart.js
    const css = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();
    const timeLabel = (m) => new Date(m.recorded_at).toLocaleTimeString('th-TH', { hour: '2-digit', minute: '2-digit' });
    const num = (v) => v === null || v === undefined ? null : Number(v);

    function make(id, type, labels, items, extra = {}) {
        const c = document.getElementById(id);
        if (!c) return;
        const axes = type === 'doughnut' ? {} : {
            x: { ticks: { color: css('--tr-muted'), maxRotation: 0, autoSkip: true, maxTicksLimit: 8 }, grid: { color: css('--tr-line') } },
            y: { beginAtZero: true, max: extra.max, ticks: { color: css('--tr-muted') }, grid: { color: css('--tr-line') } },
        };
        charts[id] = new Chart(c, {
            type,
            data: { labels, datasets: items.map(([label, color, data]) => ({
                label, data: data || [],
                borderColor: Array.isArray(color) ? css('--tr-surface') : css(color),
                backgroundColor: Array.isArray(color) ? color.map(css) : css(color),
                borderWidth: 2, tension: 0.2,
            })) },
            options: {
                responsive: true, maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: { legend: { display: items.length > 1 || type === 'doughnut', labels: { color: css('--tr-ink'), boxWidth: 12 } } },
                scales: axes,
            },
        });
    }

    return {
        metrics: @json($summary['current'] ?? (object) []),
        loading: false,
        collecting: false,
        lastUpdate: '{{ now()->format('H:i:s') }}',
        trafficPeriod: '24',
        perfPeriod: '24',

        init() {
            this.initCharts();
            this.loadAllData();
            this.startAutoRefresh();
            new MutationObserver(() => { this.initCharts(); this.loadAllData(); })
                .observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
        },

        // ค่าทศนิยมมาจาก cast decimal จึงเป็น string ต้องแปลงก่อนจัดรูป
        show(key, digits = 0) {
            return Number(this.metrics?.[key] ?? 0).toLocaleString('th-TH', { maximumFractionDigits: digits });
        },

        initCharts() {
            if (typeof Chart === 'undefined') return;
            Object.values(charts).forEach((c) => c.destroy());
            Chart.defaults.font.family = css('--tr-font');
            const m = this.metrics || {};

            make('trafficChart', 'line', [], [['ผู้ใช้งาน', '--tr-chart']]);
            make('requestRateChart', 'line', [], [['คำขอ/วินาที', '--tr-chart']]);
            make('performanceChart', 'line', [], [['CPU %', '--tr-chart'], ['หน่วยความจำ %', '--tr-gold-line'], ['ดิสก์ %', '--tr-success']], { max: 100 });
            make('responseTimeChart', 'bar', ['Average', 'P50', 'P95', 'P99'],
                [['ms', '--tr-chart', [num(m.avg_response_time), num(m.p50_response_time), num(m.p95_response_time), num(m.p99_response_time)]]]);
            make('httpStatusChart', 'doughnut', ['2xx Success', '3xx Redirect', '4xx Client Error', '5xx Server Error'],
                [['ครั้ง', ['--tr-success', '--tr-chart', '--tr-gold-line', '--tr-danger'], [m.http_2xx || 0, m.http_3xx || 0, m.http_4xx || 0, m.http_5xx || 0]]]);
            make('databaseChart', 'line', [], [['การเชื่อมต่อ', '--tr-chart']]);
            make('cacheChart', 'line', [], [['Hit Rate %', '--tr-success']], { max: 100 });
        },

        async fetchRows(url) {
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                const data = await response.json();
                return data.success ? data.data : null;
            } catch (error) {
                console.error('Failed to load chart data:', error);
                return null;
            }
        },

        fill(id, rows, keys) {
            const chart = charts[id];
            if (!chart || !rows) return;
            chart.data.labels = rows.map(timeLabel);
            keys.forEach((key, i) => { chart.data.datasets[i].data = rows.map((m) => num(m[key])); });
            chart.update();
        },

        async loadAllData() {
            await Promise.all([
                this.loadTrafficData(),
                this.loadPerformanceData(),
                this.loadDatabaseData(),
                this.loadCacheData()
            ]);
        },

        async loadTrafficData() {
            const rows = await this.fetchRows(`{{ route('admin.analytics.traffic') }}?hours=${this.trafficPeriod}&ajax=1`);
            this.fill('trafficChart', rows, ['active_users']);
            this.fill('requestRateChart', rows, ['request_rate']);
        },

        async loadPerformanceData() {
            const rows = await this.fetchRows(`{{ route('admin.analytics.performance') }}?hours=${this.perfPeriod}&ajax=1`);
            this.fill('performanceChart', rows, ['cpu_usage', 'memory_usage', 'disk_usage']);
        },

        async loadDatabaseData() {
            const rows = await this.fetchRows('{{ route('admin.analytics.database') }}?hours=24&ajax=1');
            this.fill('databaseChart', rows, ['db_connections_active']);
        },

        async loadCacheData() {
            const rows = await this.fetchRows('{{ route('admin.analytics.cache') }}?hours=24&ajax=1');
            this.fill('cacheChart', rows, ['cache_hit_rate']);
        },

        async refreshMetrics() {
            this.loading = true;
            try {
                const response = await fetch('{{ route('admin.analytics.realtime') }}?ajax=1', { headers: { Accept: 'application/json' } });
                const data = await response.json();

                if (data.success) {
                    this.metrics = data.data.metrics || {};
                    this.lastUpdate = new Date().toLocaleTimeString('th-TH');
                }
            } catch (error) {
                console.error('Failed to refresh metrics:', error);
            } finally {
                this.loading = false;
            }
        },

        async collectMetrics() {
            this.collecting = true;
            try {
                const response = await fetch('{{ route('admin.analytics.collect') }}', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }
                });
                const data = await response.json();
                if (!data.success) throw new Error('collect failed');

                this.$dispatch('notify', { type: 'success', message: 'เก็บสถิติเรียบร้อยแล้ว' });
                await this.refreshMetrics();
                this.initCharts();
                await this.loadAllData();
            } catch (error) {
                console.error('Failed to collect metrics:', error);
                this.$dispatch('notify', { type: 'error', message: 'เก็บสถิติไม่สำเร็จ' });
            } finally {
                this.collecting = false;
            }
        },

        startAutoRefresh() {
            // Refresh metrics every 30 seconds
            setInterval(() => {
                this.refreshMetrics();
            }, 30000);

            // Refresh charts every 5 minutes
            setInterval(() => {
                this.loadAllData();
            }, 300000);
        }
    };
}
</script>
@endpush
