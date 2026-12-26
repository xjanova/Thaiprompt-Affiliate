{{-- หน้า: สถิติธุรกิจ — ใช้โครงร่วม _metric-page --}}
@include('admin.analytics._metric-page', [
    'pageTitle' => 'สถิติธุรกิจ',
    'icon' => 'fa-briefcase',
    'sub' => 'ค่าที่ระบบบันทึกไว้แต่ละรอบ (ยอดของวันนั้น ณ เวลาที่เก็บ)',
    'endpoint' => route('admin.analytics.business'),
    'filter' => ['param' => 'days', 'options' => ['7' => '7 วันล่าสุด', '30' => '30 วันล่าสุด', '90' => '90 วันล่าสุด'], 'default' => 30],
    'kpis' => [
        ['key' => 'revenue_today', 'label' => 'รายได้วันนี้ (ล่าสุด)', 'icon' => 'fa-sack-dollar', 'agg' => 'last', 'unit' => 'บาท', 'digits' => 2, 'tone' => 'success'],
        ['key' => 'new_users_today', 'label' => 'สมาชิกใหม่วันนี้', 'icon' => 'fa-user-plus', 'agg' => 'last', 'unit' => '', 'digits' => 0, 'tone' => 'gold'],
        ['key' => 'transactions_today', 'label' => 'ธุรกรรมวันนี้', 'icon' => 'fa-receipt', 'agg' => 'last', 'unit' => '', 'digits' => 0, 'tone' => 'gold'],
        ['key' => 'active_affiliates', 'label' => 'Affiliate ที่ใช้งาน', 'icon' => 'fa-handshake', 'agg' => 'last', 'unit' => '', 'digits' => 0, 'tone' => 'info'],
    ],
    'charts' => [
        ['title' => 'รายได้สะสมของวัน', 'icon' => 'fa-chart-line', 'unit' => 'บาท', 'series' => [['key' => 'revenue_today', 'label' => 'รายได้', 'color' => '--tr-success']]],
        ['title' => 'สมาชิกใหม่', 'icon' => 'fa-chart-line', 'unit' => 'คน', 'series' => [['key' => 'new_users_today', 'label' => 'สมาชิกใหม่', 'color' => '--tr-chart']]],
        ['title' => 'ธุรกรรม', 'icon' => 'fa-chart-line', 'unit' => 'รายการ', 'series' => [['key' => 'transactions_today', 'label' => 'ธุรกรรม', 'color' => '--tr-gold-line']]],
        ['title' => 'ผู้ใช้ออนไลน์และ Affiliate', 'icon' => 'fa-chart-line', 'unit' => 'คน', 'series' => [['key' => 'users_online', 'label' => 'ออนไลน์', 'color' => '--tr-chart'], ['key' => 'active_affiliates', 'label' => 'Affiliate', 'color' => '--tr-violet']]],
    ],
])
