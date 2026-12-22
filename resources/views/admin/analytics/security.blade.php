{{-- หน้า: สถิติความปลอดภัย — ใช้โครงร่วม _metric-page --}}
@include('admin.analytics._metric-page', [
    'pageTitle' => 'สถิติความปลอดภัย',
    'icon' => 'fa-shield-halved',
    'sub' => 'การเข้าสู่ระบบไม่สำเร็จ การบล็อก IP และ CAPTCHA',
    'endpoint' => route('admin.analytics.security'),
    'filter' => ['param' => 'hours', 'options' => ['1' => '1 ชั่วโมงล่าสุด', '6' => '6 ชั่วโมงล่าสุด', '24' => '24 ชั่วโมงล่าสุด', '168' => '7 วันล่าสุด'], 'default' => 24],
    'kpis' => [
        ['key' => 'failed_logins', 'label' => 'เข้าสู่ระบบไม่สำเร็จ', 'icon' => 'fa-lock', 'agg' => 'sum', 'unit' => '', 'digits' => 0, 'tone' => 'danger'],
        ['key' => 'blocked_ips', 'label' => 'IP ที่ถูกบล็อก (ล่าสุด)', 'icon' => 'fa-ban', 'agg' => 'last', 'unit' => '', 'digits' => 0, 'tone' => 'warning'],
        ['key' => 'auto_bans', 'label' => 'แบนอัตโนมัติ', 'icon' => 'fa-user-slash', 'agg' => 'sum', 'unit' => '', 'digits' => 0, 'tone' => 'gold'],
        ['key' => 'captcha_failures', 'label' => 'CAPTCHA ไม่ผ่าน', 'icon' => 'fa-robot', 'agg' => 'sum', 'unit' => '', 'digits' => 0, 'tone' => 'info'],
    ],
    'charts' => [
        ['title' => 'เข้าสู่ระบบไม่สำเร็จ', 'icon' => 'fa-chart-line', 'unit' => 'ครั้ง', 'series' => [['key' => 'failed_logins', 'label' => 'ไม่สำเร็จ', 'color' => '--tr-danger']]],
        ['title' => 'IP ที่ถูกบล็อก', 'icon' => 'fa-chart-line', 'unit' => 'IP', 'series' => [['key' => 'blocked_ips', 'label' => 'บล็อก', 'color' => '--tr-chart']]],
        ['title' => 'แบนอัตโนมัติ', 'icon' => 'fa-chart-line', 'unit' => 'ครั้ง', 'series' => [['key' => 'auto_bans', 'label' => 'แบน', 'color' => '--tr-gold-line']]],
        ['title' => 'CAPTCHA ไม่ผ่าน', 'icon' => 'fa-chart-line', 'unit' => 'ครั้ง', 'series' => [['key' => 'captcha_failures', 'label' => 'ไม่ผ่าน', 'color' => '--tr-violet']]],
    ],
])
