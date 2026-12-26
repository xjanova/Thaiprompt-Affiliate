{{-- แท็บหน้าย่อยของ "ภาพรวมระบบ" (ทางเข้าเดียวของหน้าสถิติรายหมวด) --}}
@php
    $trTabs = collect([
        'index' => ['ภาพรวม', 'fa-gauge-high'], 'realtime' => ['เรียลไทม์', 'fa-bolt'], 'historical' => ['ย้อนหลัง', 'fa-clock-rotate-left'],
        'performance' => ['ประสิทธิภาพ', 'fa-server'], 'database' => ['ฐานข้อมูล', 'fa-database'], 'cache' => ['แคช', 'fa-box-archive'],
        'traffic' => ['การใช้งาน', 'fa-globe'], 'business' => ['ธุรกิจ', 'fa-briefcase'], 'security' => ['ความปลอดภัย', 'fa-shield-halved'],
        'capacity' => ['ความจุ', 'fa-microchip'],
    ])->map(fn ($t, $k) => ['label' => $t[0], 'icon' => $t[1], 'href' => route('admin.analytics.'.$k), 'active' => request()->routeIs('admin.analytics.'.$k)])->values()->all();
@endphp
<x-royal.tabs label="หน้าย่อยการวิเคราะห์ระบบ" :items="$trTabs" class="tr-card" />
