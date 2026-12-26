{{--
    การ์ดกราฟ (แกน y เดียว) · $title $icon $cfg = ['type'=>'line|bar','labels'=>[],'series'=>[['label','data','color'=>'--tr-*']],'money'=>bool,'horizontal'=>bool]
    สีอ่านจากตัวแปร CSS ของธีม และวาดใหม่เมื่อสลับธีม
--}}
<x-royal.card :title="$title" :icon="$icon" class="{{ $class ?? '' }}">
    @if(count($cfg['labels'] ?? []) > 0)
        <div class="relative" style="height:{{ $height ?? 280 }}px;">
            <canvas data-tr-chart="{{ json_encode($cfg) }}" role="img" aria-label="{{ $title }}"></canvas>
        </div>
    @else
        <x-royal.empty title="ยังไม่มีข้อมูลในช่วงเวลานี้" icon="fa-chart-simple" />
    @endif
</x-royal.card>

@once
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
    var charts = [];
    function css(name) { return getComputedStyle(document.documentElement).getPropertyValue(name).trim(); }
    function draw() {
        if (typeof Chart === 'undefined') return;
        charts.forEach(function (c) { c.destroy(); });
        charts = [];
        document.querySelectorAll('canvas[data-tr-chart]').forEach(function (el) {
            var cfg = JSON.parse(el.getAttribute('data-tr-chart'));
            var horizontal = !!cfg.horizontal;
            var money = function (v) { return (cfg.money ? '฿' : '') + Number(v).toLocaleString('th-TH'); };
            var valueAxis = { beginAtZero: true, grid: { color: css('--tr-line') }, ticks: { color: css('--tr-muted'), precision: 0, callback: money } };
            var labelAxis = { grid: { display: false }, ticks: { color: css('--tr-muted') } };
            charts.push(new Chart(el, {
                type: cfg.type,
                data: {
                    labels: cfg.labels,
                    datasets: cfg.series.map(function (s) {
                        var color = css(s.color);
                        return { label: s.label, data: s.data.map(Number), borderColor: color, backgroundColor: color,
                            borderWidth: 2, borderRadius: 4, maxBarThickness: 36, tension: 0.3, pointRadius: 2 };
                    })
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    indexAxis: horizontal ? 'y' : 'x',
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { display: cfg.series.length > 1, labels: { color: css('--tr-ink') } },
                        tooltip: { callbacks: { label: function (ctx) { return ctx.dataset.label + ': ' + money(ctx.raw); } } }
                    },
                    scales: horizontal ? { x: valueAxis, y: labelAxis } : { x: labelAxis, y: valueAxis }
                }
            }));
        });
    }
    document.addEventListener('DOMContentLoaded', function () {
        draw();
        new MutationObserver(draw).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
    });
})();
</script>
@endpush
@endonce
