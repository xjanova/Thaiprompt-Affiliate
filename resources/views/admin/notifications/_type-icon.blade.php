{{-- ไอคอนตามประเภทแจ้งเตือน · ต้องส่ง $type --}}
<span class="tr-page-ic" aria-hidden="true"><i class="fas {{ [
    'system' => 'fa-gear', 'announcement' => 'fa-bullhorn', 'alert' => 'fa-triangle-exclamation',
    'wallet' => 'fa-wallet', 'withdrawal' => 'fa-money-bill-transfer', 'deposit' => 'fa-piggy-bank',
    'transfer' => 'fa-right-left', 'commission' => 'fa-coins',
][$type] ?? 'fa-bell' }}"></i></span>
