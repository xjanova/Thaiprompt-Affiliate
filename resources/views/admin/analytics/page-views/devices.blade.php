@extends('layouts.admin-royal')

@section('title', 'อุปกรณ์และเบราว์เซอร์')

@section('content')
@php
    $deviceNames = ['desktop' => ['คอมพิวเตอร์', 'fa-desktop'], 'mobile' => ['มือถือ', 'fa-mobile-screen'], 'tablet' => ['แท็บเล็ต', 'fa-tablet-screen-button']];
    $groups = [
        ['id' => 'browserChart', 'title' => 'เบราว์เซอร์ที่ใช้', 'icon' => 'fa-globe', 'col' => 'เบราว์เซอร์', 'field' => 'browser', 'rows' => $browserStats],
        ['id' => 'platformChart', 'title' => 'ระบบปฏิบัติการ', 'icon' => 'fa-laptop', 'col' => 'ระบบ', 'field' => 'platform', 'rows' => $platformStats],
    ];
@endphp

<x-royal.page-header title="อุปกรณ์และเบราว์เซอร์" icon="fa-mobile-screen" sub="อุปกรณ์ที่ผู้เข้าชมใช้ (ไม่นับบอต)">
    @include('admin.analytics.page-views._period')
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    @include('admin.analytics.page-views._tabs')

    @if($deviceStats->isNotEmpty())
        @php
            $deviceItems = $deviceStats->map(function ($device) use ($deviceNames) {
                $meta = $deviceNames[$device->device_type] ?? [$device->device_type ?: 'ไม่ทราบ', 'fa-circle-question'];

                return ['label' => $meta[0], 'icon' => $meta[1], 'value' => number_format($device->views), 'unit' => 'ครั้ง'];
            })->values()->all();
        @endphp
        <x-royal.stats :items="$deviceItems" />
    @endif

    <div class="grid xl:grid-cols-2 gap-4 md:gap-5">
        @foreach($groups as $group)
            <x-royal.card :title="$group['title']" :icon="$group['icon']" flush>
                @if($group['rows']->isNotEmpty())
                    {{-- แท่งแนวนอนสีเดียว: หมวดมีได้หลายสิบ ใช้สีแยกหมวดไม่ไหว --}}
                    <div class="px-5 pb-3"><div class="relative h-64"><canvas id="{{ $group['id'] }}" role="img" aria-label="กราฟ{{ $group['title'] }}"></canvas></div></div>
                @endif
                <div class="tr-table-wrap">
                    <table class="tr-table">
                        <thead><tr><th>{{ $group['col'] }}</th><th class="num">ครั้ง</th></tr></thead>
                        <tbody>
                            @forelse($group['rows'] as $row)
                                <tr>
                                    <td data-label="{{ $group['col'] }}">{{ $row->{$group['field']} }}</td>
                                    <td data-label="ครั้ง" class="num">{{ number_format($row->views) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="2" class="full"><x-royal.empty /></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-royal.card>
        @endforeach
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
    const sets = {
        browserChart: @json($browserStats->map(fn ($r) => ['label' => $r->browser, 'views' => (int) $r->views])->values()),
        platformChart: @json($platformStats->map(fn ($r) => ['label' => $r->platform, 'views' => (int) $r->views])->values()),
    };
    const css = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();
    let charts = [];

    function render() {
        if (typeof Chart === 'undefined') return;
        charts.forEach((c) => c.destroy());
        charts = [];
        Chart.defaults.font.family = css('--tr-font');
        const axis = { ticks: { color: css('--tr-muted') }, grid: { color: css('--tr-line') } };
        Object.entries(sets).forEach(([id, rows]) => {
            const canvas = document.getElementById(id);
            if (!canvas) return;
            const top = rows.slice(0, 8);
            charts.push(new Chart(canvas, {
                type: 'bar',
                data: { labels: top.map((r) => r.label), datasets: [{ label: 'ครั้ง', data: top.map((r) => r.views), backgroundColor: css('--tr-chart'), borderRadius: 4 }] },
                options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { ...axis, beginAtZero: true }, y: axis } },
            }));
        });
    }

    render();
    new MutationObserver(render).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
})();
</script>
@endpush
