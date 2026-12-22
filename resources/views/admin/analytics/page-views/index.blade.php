@extends('layouts.admin-royal')

@section('title', 'สถิติการเข้าชมเว็บ')

{{-- หน้า: ภาพรวมการเข้าชม — PageViewAnalyticsController@index (กราฟรายวันเป็น 30 วันเสมอ ส่วนอื่นตามช่วงที่เลือก) --}}
@section('content')
@php
    $deviceNames = ['desktop' => 'คอมพิวเตอร์', 'mobile' => 'มือถือ', 'tablet' => 'แท็บเล็ต'];
    $devices = $deviceStats->map(fn ($d) => ['label' => $deviceNames[$d->device_type] ?? ($d->device_type ?: 'ไม่ทราบ'), 'views' => (int) $d->views])->values();
@endphp

<x-royal.page-header title="สถิติการเข้าชมเว็บ" icon="fa-eye" sub="พฤติกรรมผู้ใช้และหน้าที่ถูกเข้าชม (ไม่นับบอต)">
    @include('admin.analytics.page-views._period')
    <a href="{{ route('admin.analytics.page-views.export', ['period' => $period]) }}" class="tr-btn"><i class="fas fa-download" aria-hidden="true"></i> CSV</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <nav class="tr-tabs" aria-label="รายงานการเข้าชม">
        <a href="{{ route('admin.analytics.page-views.index', ['period' => $period]) }}" class="tr-tab" aria-current="page">ภาพรวม</a>
        <a href="{{ route('admin.analytics.page-views.realtime') }}" class="tr-tab"><i class="fas fa-bolt" aria-hidden="true"></i> เรียลไทม์</a>
        <a href="{{ route('admin.analytics.page-views.pages', ['period' => $period]) }}" class="tr-tab">หน้าทั้งหมด</a>
        <a href="{{ route('admin.analytics.page-views.sources', ['period' => $period]) }}" class="tr-tab">แหล่งที่มา</a>
        <a href="{{ route('admin.analytics.page-views.devices', ['period' => $period]) }}" class="tr-tab">อุปกรณ์</a>
    </nav>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="Page Views ทั้งหมด" icon="fa-eye" :value="number_format($summary['total_views'])" />
        <x-royal.kpi label="ผู้เยี่ยมชม (เซสชันไม่ซ้ำ)" icon="fa-users" :value="number_format($summary['unique_visitors'])" />
        <x-royal.kpi label="ผู้ใช้ที่ล็อกอิน" icon="fa-user-check" :value="number_format($summary['unique_users'])" />
        <x-royal.kpi label="หน้าต่อเซสชัน" icon="fa-file-lines" :value="$summary['avg_pages_per_session']" />
    </div>

    <div class="grid xl:grid-cols-3 gap-4 md:gap-5">
        <x-royal.card title="การเข้าชมรายวัน" hint="(30 วันล่าสุด)" icon="fa-chart-line" class="xl:col-span-2">
            <div class="relative h-72"><canvas id="dailyViewsChart" role="img" aria-label="กราฟการเข้าชมรายวัน"></canvas></div>
        </x-royal.card>
        <x-royal.card title="อุปกรณ์ที่ใช้" icon="fa-mobile-screen">
            @if($devices->isNotEmpty())
                <div class="relative h-72"><canvas id="deviceChart" role="img" aria-label="กราฟสัดส่วนอุปกรณ์"></canvas></div>
            @else
                <x-royal.empty icon="fa-mobile-screen" />
            @endif
        </x-royal.card>
    </div>

    <div class="grid xl:grid-cols-2 gap-4 md:gap-5">
        <x-royal.card title="หน้าที่เข้าชมมากที่สุด" icon="fa-fire" flush>
            <x-slot:actions><a href="{{ route('admin.analytics.page-views.pages', ['period' => $period]) }}" class="tr-btn tr-btn-sm">ดูทั้งหมด</a></x-slot:actions>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>หน้า</th><th class="num">Views</th></tr></thead>
                    <tbody>
                        @forelse($topPages as $page)
                            <tr>
                                <td data-label="หน้า"><span class="block break-all">{{ $page->path }}@if($page->route_name)<span class="sub">{{ $page->route_name }}</span>@endif</span></td>
                                <td data-label="Views" class="num">{{ number_format($page->views) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="full"><x-royal.empty /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-royal.card>

        <x-royal.card title="เว็บต้นทาง" icon="fa-link" flush>
            <x-slot:actions><a href="{{ route('admin.analytics.page-views.sources', ['period' => $period]) }}" class="tr-btn tr-btn-sm">ดูทั้งหมด</a></x-slot:actions>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>แหล่งที่มา</th><th class="num">ครั้ง</th></tr></thead>
                    <tbody>
                        @forelse($topReferrers as $referrer)
                            <tr>
                                <td data-label="แหล่งที่มา"><span class="break-all">{{ $referrer->referrer_domain }}</span></td>
                                <td data-label="ครั้ง" class="num">{{ number_format($referrer->visits) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="full"><x-royal.empty title="ยังไม่มีข้อมูลเว็บต้นทาง" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-royal.card>
    </div>

    <x-royal.card title="เบราว์เซอร์ที่ใช้" icon="fa-globe">
        @if($browserStats->isNotEmpty())
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
                @foreach($browserStats as $browser)
                    <div class="rounded-lg bg-tr-sunken p-4 text-center">
                        <div class="tr-num text-lg font-bold text-tr-ink">{{ number_format($browser->views) }}</div>
                        <div class="text-sm text-tr-muted truncate">{{ $browser->browser }}</div>
                    </div>
                @endforeach
            </div>
        @else
            <x-royal.empty icon="fa-globe" />
        @endif
    </x-royal.card>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
    const daily = @json($dailyStats);
    const devices = @json($devices);
    const css = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();
    let charts = [];

    function render() {
        if (typeof Chart === 'undefined') return;
        charts.forEach((c) => c.destroy());
        charts = [];
        Chart.defaults.font.family = css('--tr-font');
        const legend = { position: 'bottom', labels: { color: css('--tr-ink'), boxWidth: 12 } };
        const axis = { ticks: { color: css('--tr-muted'), maxTicksLimit: 8, maxRotation: 0 }, grid: { color: css('--tr-line') } };
        const line = (label, key, color) => ({ label, data: daily.map((d) => Number(d[key])), borderColor: css(color), backgroundColor: css(color), borderWidth: 2, tension: 0.2 });

        charts.push(new Chart(document.getElementById('dailyViewsChart'), {
            type: 'line',
            data: { labels: daily.map((d) => d.date), datasets: [line('Page Views', 'views', '--tr-chart'), line('ผู้เยี่ยมชมไม่ซ้ำ', 'unique_visitors', '--tr-gold-line')] },
            options: { responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false }, plugins: { legend }, scales: { x: axis, y: { ...axis, beginAtZero: true } } },
        }));

        const device = document.getElementById('deviceChart');
        if (device) {
            charts.push(new Chart(device, {
                type: 'doughnut',
                data: { labels: devices.map((d) => d.label), datasets: [{ data: devices.map((d) => d.views), backgroundColor: ['--tr-chart', '--tr-gold-line', '--tr-success', '--tr-violet', '--tr-danger'].map(css), borderColor: css('--tr-surface'), borderWidth: 2 }] },
                options: { responsive: true, maintainAspectRatio: false, cutout: '60%', plugins: { legend } },
            }));
        }
    }

    render();
    new MutationObserver(render).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
})();
</script>
@endpush
