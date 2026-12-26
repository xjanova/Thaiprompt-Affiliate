{{-- หน้า: สถิติแคช — ใช้โครงร่วม _metric-page --}}
@include('admin.analytics._metric-page', [
    'pageTitle' => 'สถิติแคช',
    'icon' => 'fa-box-archive',
    'sub' => 'อัตราพบข้อมูลในแคช หน่วยความจำ และจำนวนคีย์',
    'endpoint' => route('admin.analytics.cache'),
    'filter' => ['param' => 'hours', 'options' => ['1' => '1 ชั่วโมงล่าสุด', '6' => '6 ชั่วโมงล่าสุด', '24' => '24 ชั่วโมงล่าสุด', '168' => '7 วันล่าสุด'], 'default' => 24],
    'kpis' => [
        ['key' => 'cache_hit_rate', 'label' => 'อัตราพบในแคช (Hit Rate)', 'icon' => 'fa-bullseye', 'agg' => 'last', 'unit' => '%', 'digits' => 1, 'tone' => 'success'],
        ['key' => 'cache_hits', 'label' => 'พบในแคช (Hits)', 'icon' => 'fa-check', 'agg' => 'sum', 'unit' => '', 'digits' => 0, 'tone' => 'gold'],
        ['key' => 'cache_misses', 'label' => 'ไม่พบในแคช (Misses)', 'icon' => 'fa-xmark', 'agg' => 'sum', 'unit' => '', 'digits' => 0, 'tone' => 'warning'],
        ['key' => 'cache_keys_count', 'label' => 'จำนวนคีย์', 'icon' => 'fa-key', 'agg' => 'last', 'unit' => '', 'digits' => 0, 'tone' => 'gold'],
    ],
    'charts' => [
        ['title' => 'อัตราพบในแคช', 'icon' => 'fa-chart-line', 'unit' => '%', 'series' => [['key' => 'cache_hit_rate', 'label' => 'Hit Rate %', 'color' => '--tr-success']]],
        ['title' => 'Hits เทียบ Misses', 'icon' => 'fa-chart-line', 'unit' => 'ครั้ง', 'series' => [['key' => 'cache_hits', 'label' => 'Hits', 'color' => '--tr-chart'], ['key' => 'cache_misses', 'label' => 'Misses', 'color' => '--tr-gold-line']]],
        ['title' => 'จำนวนคีย์', 'icon' => 'fa-chart-line', 'unit' => 'คีย์', 'series' => [['key' => 'cache_keys_count', 'label' => 'คีย์', 'color' => '--tr-chart']]],
    ],
])
