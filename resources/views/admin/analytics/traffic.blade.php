{{-- หน้า: สถิติการใช้งานระบบ — ใช้โครงร่วม _metric-page --}}
@include('admin.analytics._metric-page', [
    'pageTitle' => 'สถิติการใช้งานระบบ',
    'icon' => 'fa-globe',
    'sub' => 'ผู้ใช้งาน อัตราคำขอ และรหัสตอบกลับ HTTP',
    'endpoint' => route('admin.analytics.traffic'),
    'filter' => ['param' => 'hours', 'options' => ['1' => '1 ชั่วโมงล่าสุด', '6' => '6 ชั่วโมงล่าสุด', '24' => '24 ชั่วโมงล่าสุด', '168' => '7 วันล่าสุด'], 'default' => 24],
    'kpis' => [
        ['key' => 'active_users', 'label' => 'ผู้ใช้งานขณะนี้', 'icon' => 'fa-users', 'agg' => 'last', 'unit' => '', 'digits' => 0, 'tone' => 'gold'],
        ['key' => 'request_rate', 'label' => 'คำขอต่อวินาที', 'icon' => 'fa-bolt', 'agg' => 'last', 'unit' => '', 'digits' => 2, 'tone' => 'gold'],
        ['key' => 'http_2xx', 'label' => 'ตอบกลับสำเร็จ (2xx)', 'icon' => 'fa-circle-check', 'agg' => 'sum', 'unit' => '', 'digits' => 0, 'tone' => 'success'],
        ['key' => 'http_5xx', 'label' => 'เซิร์ฟเวอร์ผิดพลาด (5xx)', 'icon' => 'fa-triangle-exclamation', 'agg' => 'sum', 'unit' => '', 'digits' => 0, 'tone' => 'danger'],
    ],
    'charts' => [
        ['title' => 'ผู้ใช้งานและเซสชัน', 'icon' => 'fa-chart-line', 'unit' => 'คน', 'series' => [['key' => 'active_users', 'label' => 'ผู้ใช้งาน', 'color' => '--tr-chart'], ['key' => 'active_sessions', 'label' => 'เซสชัน', 'color' => '--tr-gold-line']]],
        ['title' => 'อัตราคำขอ', 'icon' => 'fa-chart-line', 'unit' => 'ครั้ง/วินาที', 'series' => [['key' => 'request_rate', 'label' => 'คำขอ/วินาที', 'color' => '--tr-chart']]],
        ['title' => 'รหัสตอบกลับ HTTP', 'icon' => 'fa-chart-line', 'unit' => 'ครั้ง', 'series' => [['key' => 'http_2xx', 'label' => '2xx สำเร็จ', 'color' => '--tr-chart'], ['key' => 'http_3xx', 'label' => '3xx เปลี่ยนเส้นทาง', 'color' => '--tr-gold-line'], ['key' => 'http_4xx', 'label' => '4xx ฝั่งผู้ใช้', 'color' => '--tr-violet'], ['key' => 'http_5xx', 'label' => '5xx เซิร์ฟเวอร์', 'color' => '--tr-danger']]],
    ],
])
