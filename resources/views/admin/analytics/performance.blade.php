{{-- หน้า: ประสิทธิภาพระบบ — ใช้โครงร่วม _metric-page --}}
@include('admin.analytics._metric-page', [
    'pageTitle' => 'ประสิทธิภาพระบบ',
    'icon' => 'fa-gauge-high',
    'sub' => 'การใช้ CPU หน่วยความจำ ดิสก์ และเวลาตอบสนอง',
    'endpoint' => route('admin.analytics.performance'),
    'filter' => ['param' => 'hours', 'options' => ['1' => '1 ชั่วโมงล่าสุด', '6' => '6 ชั่วโมงล่าสุด', '24' => '24 ชั่วโมงล่าสุด', '168' => '7 วันล่าสุด'], 'default' => 24],
    'kpis' => [
        ['key' => 'avg_response_time', 'label' => 'เวลาตอบสนองเฉลี่ย', 'icon' => 'fa-stopwatch', 'agg' => 'last', 'unit' => 'ms', 'digits' => 0, 'tone' => 'gold'],
        ['key' => 'cpu_usage', 'label' => 'CPU', 'icon' => 'fa-microchip', 'agg' => 'last', 'unit' => '%', 'digits' => 1, 'tone' => 'gold'],
        ['key' => 'memory_usage', 'label' => 'หน่วยความจำ', 'icon' => 'fa-memory', 'agg' => 'last', 'unit' => '%', 'digits' => 1, 'tone' => 'gold'],
        ['key' => 'disk_usage', 'label' => 'พื้นที่ดิสก์', 'icon' => 'fa-hard-drive', 'agg' => 'last', 'unit' => '%', 'digits' => 1, 'tone' => 'gold'],
    ],
    'charts' => [
        ['title' => 'เวลาตอบสนองเฉลี่ย', 'icon' => 'fa-chart-line', 'unit' => 'ms', 'series' => [['key' => 'avg_response_time', 'label' => 'เวลาตอบสนอง (ms)', 'color' => '--tr-chart']]],
        ['title' => 'การใช้ทรัพยากร', 'icon' => 'fa-chart-line', 'unit' => '%', 'series' => [['key' => 'cpu_usage', 'label' => 'CPU %', 'color' => '--tr-chart'], ['key' => 'memory_usage', 'label' => 'หน่วยความจำ %', 'color' => '--tr-gold-line'], ['key' => 'disk_usage', 'label' => 'ดิสก์ %', 'color' => '--tr-success']]],
    ],
])
