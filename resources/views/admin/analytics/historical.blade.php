{{-- หน้า: ข้อมูลย้อนหลัง — ใช้โครงร่วม _metric-page --}}
@include('admin.analytics._metric-page', [
    'pageTitle' => 'ข้อมูลระบบย้อนหลัง',
    'icon' => 'fa-clock-rotate-left',
    'sub' => 'แนวโน้มคำขอ เวลาตอบสนอง ข้อผิดพลาด และผู้ใช้งาน',
    'endpoint' => route('admin.analytics.historical'),
    'filter' => ['param' => 'period', 'options' => ['24h' => '24 ชั่วโมงล่าสุด', '7d' => '7 วันล่าสุด', '30d' => '30 วันล่าสุด'], 'default' => '7d'],
    'kpis' => [
        ['key' => 'request_rate', 'label' => 'คำขอ/วินาที สูงสุด', 'icon' => 'fa-bolt', 'agg' => 'max', 'unit' => '', 'digits' => 2],
        ['key' => 'avg_response_time', 'label' => 'เวลาตอบสนอง (ล่าสุด)', 'icon' => 'fa-stopwatch', 'agg' => 'last', 'unit' => 'ms', 'digits' => 0],
        ['key' => 'error_count', 'label' => 'ข้อผิดพลาดรวม', 'icon' => 'fa-triangle-exclamation', 'agg' => 'sum', 'unit' => '', 'digits' => 0, 'tone' => 'danger'],
        ['key' => 'active_users', 'label' => 'ผู้ใช้งานสูงสุด', 'icon' => 'fa-users', 'agg' => 'max', 'unit' => '', 'digits' => 0, 'tone' => 'info'],
    ],
    'charts' => [
        ['title' => 'อัตราคำขอ', 'icon' => 'fa-chart-line', 'unit' => 'ครั้ง/วินาที', 'series' => [['key' => 'request_rate', 'label' => 'คำขอ/วินาที', 'color' => '--tr-chart']]],
        ['title' => 'เวลาตอบสนอง', 'icon' => 'fa-chart-line', 'unit' => 'ms', 'series' => [['key' => 'avg_response_time', 'label' => 'เฉลี่ย (ms)', 'color' => '--tr-chart']]],
        ['title' => 'อัตราข้อผิดพลาด', 'icon' => 'fa-chart-line', 'unit' => '%', 'series' => [['key' => 'error_rate', 'label' => 'Error Rate %', 'color' => '--tr-danger']]],
        ['title' => 'ผู้ใช้งาน', 'icon' => 'fa-chart-line', 'unit' => 'คน', 'series' => [['key' => 'active_users', 'label' => 'ผู้ใช้งาน', 'color' => '--tr-chart']]],
    ],
])
