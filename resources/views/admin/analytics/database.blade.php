{{-- หน้า: สถิติฐานข้อมูล — ใช้โครงร่วม _metric-page --}}
@include('admin.analytics._metric-page', [
    'pageTitle' => 'สถิติฐานข้อมูล',
    'icon' => 'fa-database',
    'sub' => 'การเชื่อมต่อและคิวรีที่ช้า',
    'endpoint' => route('admin.analytics.database'),
    'filter' => ['param' => 'hours', 'options' => ['1' => '1 ชั่วโมงล่าสุด', '6' => '6 ชั่วโมงล่าสุด', '24' => '24 ชั่วโมงล่าสุด', '168' => '7 วันล่าสุด'], 'default' => 24],
    'kpis' => [
        ['key' => 'db_connections_active', 'label' => 'การเชื่อมต่อที่ใช้อยู่', 'icon' => 'fa-plug', 'agg' => 'last', 'unit' => '', 'digits' => 0, 'tone' => 'gold'],
        ['key' => 'db_connections_total', 'label' => 'จำนวนเชื่อมต่อสูงสุดที่ตั้งไว้', 'icon' => 'fa-server', 'agg' => 'last', 'unit' => '', 'digits' => 0, 'tone' => 'info'],
        ['key' => 'db_slow_queries', 'label' => 'คิวรีช้าในช่วงนี้', 'icon' => 'fa-hourglass-half', 'agg' => 'sum', 'unit' => '', 'digits' => 0, 'tone' => 'warning'],
        ['key' => 'db_avg_query_time', 'label' => 'เวลาคิวรีเฉลี่ย', 'icon' => 'fa-stopwatch', 'agg' => 'last', 'unit' => 'ms', 'digits' => 1, 'tone' => 'gold'],
    ],
    'charts' => [
        ['title' => 'การเชื่อมต่อที่ใช้อยู่', 'icon' => 'fa-chart-line', 'unit' => 'ครั้ง', 'series' => [['key' => 'db_connections_active', 'label' => 'การเชื่อมต่อ', 'color' => '--tr-chart']]],
        ['title' => 'คิวรีช้า', 'icon' => 'fa-chart-line', 'unit' => 'รายการ', 'series' => [['key' => 'db_slow_queries', 'label' => 'คิวรีช้า', 'color' => '--tr-danger']]],
    ],
])
