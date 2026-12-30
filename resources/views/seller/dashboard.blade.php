{{--
 | แดชบอร์ดร้านค้า (seller.dashboard) — ธีมโนวาเต็ม · ดีไซน์ v5 (2026-12-20) ออกแบบใหม่จากต้นแบบ ChatGPT
 | ต้นแบบภาพ: docs/design/seller-dashboard-v5/*.png · สไตล์: public/theme-nova/member/seller-dashboard.css (nvm-sd-*)
 | Controller: Seller\DashboardController@index
 | ตัวแปร: $store, $package, $todayRevenue, $totalRevenue, $salesGrowth, $completedSales, $pendingSales, $totalSales,
 |         $totalProducts, $activeProducts, $lowStockProducts, $outOfStockProducts, $monthlyRevenue (12 × [month 'M Y', total]),
 |         $dailyRevenue (30 × [date Y-m-d, total]), $todo [ship, stock, reviews, chats], $recentOrders, $topProducts,
 |         $totalVisitors, $conversionRate, $giftTotals [count, amount], $slogans
 | ผัง: หัวร้าน → [คอลัมน์หลัก: KPI · กราฟ · ออเดอร์ · ขายดี] + [คอลัมน์ข้าง: สิ่งที่ต้องทำ · ทางลัด · สถิติ · ทิป · คำขวัญ]
 |      มือถือเรียงใหม่ด้วย order (nvm-sd-o1..o9) ให้ "สิ่งที่ต้องทำ/ทางลัด" ขึ้นก่อนกราฟ
 --}}
@extends('layouts.seller-nova')

@section('title', 'แดชบอร์ดร้านค้า - '.($store->store_name ?? 'ร้านค้าของคุณ'))

@php
    $ui = \App\Support\Seller\SellerUi::class;
    $thMonths = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
    $baht = fn ($n, $dec = 0) => '฿'.number_format((float) $n, $dec);

    // ── ข้อมูลกราฟ: รายวัน 30 วัน + รายเดือน 12 เดือน (Alpine สลับ 7 วัน / 30 วัน / 12 เดือน) ──
    $daily = collect($dailyRevenue ?? []);
    $chartDaily = [
        'v' => $daily->map(fn ($r) => (float) $r['total'])->values()->all(),
        'l' => $daily->map(function ($r) use ($thMonths) {
            $d = \Illuminate\Support\Carbon::parse($r['date']);

            return $d->day.' '.$thMonths[$d->month - 1];
        })->values()->all(),
    ];
    $monthly = collect($monthlyRevenue ?? []);
    $chartMonthly = [
        'v' => $monthly->map(fn ($r) => (float) ($r['total'] ?? 0))->values()->all(),
        // 'Jan 2026' → 'ม.ค.' (ปีไม่โชว์บนแกน — tooltip มีปี พ.ศ.)
        'l' => $monthly->map(function ($r) use ($thMonths) {
            try {
                $d = \Illuminate\Support\Carbon::createFromFormat('!M Y', (string) $r['month']);

                return $thMonths[$d->month - 1].' '.substr((string) ($d->year + 543), -2);
            } catch (\Throwable $e) {
                return (string) ($r['month'] ?? '');
            }
        })->values()->all(),
    ];

    // ── เส้นกราฟเล็กในการ์ด KPI — วาดจากประวัติจริงเท่านั้น (การ์ดที่ไม่มีประวัติไม่วาดเส้นปลอม) ──
    $sparkOf = function (array $vals) {
        if (count($vals) < 2 || array_sum($vals) <= 0) {
            return null;
        }
        $mx = max($vals);
        $mn = min($vals);
        $n = count($vals);
        $pts = [];
        foreach (array_values($vals) as $i => $v) {
            $pts[] = [round($i * 120 / ($n - 1), 1), round(34 - (($v - $mn) / (($mx - $mn) ?: 1)) * 28 + 2, 1)];
        }

        return ['line' => collect($pts)->map(fn ($p, $i) => ($i ? 'L' : 'M').$p[0].' '.$p[1])->implode(''), 'last' => end($pts)];
    };
    $sparkDaily = $sparkOf(array_slice($chartDaily['v'], -14));
    $sparkMonthly = $sparkOf($chartMonthly['v']);

    $stockAlert = (int) ($lowStockProducts ?? 0) + (int) ($outOfStockProducts ?? 0);
    $growth = (float) ($salesGrowth ?? 0);

    // การ์ด KPI: [ป้าย, ไอคอน, ค่า, ลิงก์, เส้นกราฟ]
    $kpis = [
        ['รายได้วันนี้', 'nvm-sd-i-coins', $baht($todayRevenue ?? 0), route('seller.analytics.index'), $sparkDaily],
        ['รายได้ทั้งหมด', 'nvm-sd-i-chart', $baht($totalRevenue ?? 0), route('seller.analytics.index'), $sparkMonthly],
        ['คำสั่งซื้อรอดำเนินการ', 'nvm-i-cart', number_format((int) ($pendingSales ?? 0)), route('seller.orders.index'), null],
        ['สินค้าทั้งหมด', 'nvm-sd-i-box', number_format((int) ($totalProducts ?? 0)), route('seller.products.index'), null],
    ];

    // สิ่งที่ต้องทำวันนี้: [ไอคอน, ป้าย, จำนวน, ลิงก์]
    $todo = $todo ?? ['ship' => 0, 'stock' => 0, 'reviews' => 0, 'chats' => 0];
    $todoRows = [
        ['nvm-sd-i-truck', 'ออเดอร์รอจัดส่ง', (int) $todo['ship'], route('seller.orders.pending-shipping')],
        ['nvm-sd-i-box', 'สินค้าใกล้หมด / หมดสต็อก', (int) $todo['stock'], route('seller.products.index', ['stock' => ($lowStockProducts ?? 0) > 0 ? 'low_stock' : 'out_of_stock'])],
        ['nvm-sd-i-star', 'รีวิวรอตอบ', (int) $todo['reviews'], route('seller.store-rating.index')],
        ['nvm-sd-i-chat', 'แชทยังไม่อ่าน', (int) $todo['chats'], route('seller.messages.unread')],
    ];
    $todoTotal = array_sum(array_column($todoRows, 2));

    // ทางลัด 3×2: [ไอคอน, ป้าย, ลิงก์, แท็บใหม่]
    $shortcuts = [
        ['nvm-i-plus', 'เพิ่มสินค้า', route('seller.products.create'), false],
        ['nvm-sd-i-doc', 'ดูออเดอร์', route('seller.orders.index'), false],
        ['nvm-sd-i-tag', 'วางแผนราคา', route('seller.pricing.planner'), false],
        ['nvm-sd-i-brush', 'แต่งร้าน', route('seller.store.layout.index'), false],
        ['nvm-sd-i-chart', 'รายงาน', route('seller.analytics.index'), false],
    ];
    // (2026-09-25 · SELLER-10) หน้าการตลาดยังไม่มี view ในบางรุ่น → โชว์ปุ่มเมื่อหน้าพร้อม ไม่งั้นใช้ "หน้าร้าน" แทน
    $shortcuts[] = view()->exists('seller.marketing.index')
        ? ['nvm-sd-i-mega', 'การตลาด', route('seller.marketing.index'), false]
        : ['nvm-sd-i-eye', 'หน้าร้าน', $store->store_url, true];
@endphp

@push('styles')<link rel="stylesheet" href="{{ asset('theme-nova/member/seller-dashboard.css') }}?v={{ filemtime(public_path('theme-nova/member/seller-dashboard.css')) }}">@endpush

@section('content')
{{-- ไอคอนเส้นเพิ่มเติมของหน้านี้ (ชุดหลัก #nvm-i-* ไม่มี) + พื้นไล่สีใต้กราฟ --}}
<svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false">
    <defs>
        <linearGradient id="nvm-sd-area" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f0c96a" stop-opacity=".42"/><stop offset="1" stop-color="#f0c96a" stop-opacity="0"/></linearGradient>
    </defs>
    <symbol id="nvm-sd-i-chart" viewBox="0 0 24 24"><path d="M4 20V11M10 20V5M16 20v-7M21 20H3"/></symbol>
    <symbol id="nvm-sd-i-coins" viewBox="0 0 24 24"><ellipse cx="12" cy="6" rx="7" ry="3"/><path d="M5 6v6c0 1.7 3.1 3 7 3s7-1.3 7-3V6"/><path d="M5 12v6c0 1.7 3.1 3 7 3s7-1.3 7-3v-6"/></symbol>
    <symbol id="nvm-sd-i-box" viewBox="0 0 24 24"><path d="m12 3 8 4.5v9L12 21l-8-4.5v-9z"/><path d="m4 7.5 8 4.5 8-4.5M12 12v9"/></symbol>
    <symbol id="nvm-sd-i-truck" viewBox="0 0 24 24"><path d="M2.5 6h11v10h-11z"/><path d="M13.5 9.5h4l3 3.5v3h-7"/><circle cx="7" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/></symbol>
    <symbol id="nvm-sd-i-star" viewBox="0 0 24 24"><path d="m12 3.5 2.6 5.3 5.9.9-4.2 4.1 1 5.8L12 16.9l-5.3 2.7 1-5.8L3.5 9.7l5.9-.9z"/></symbol>
    <symbol id="nvm-sd-i-chat" viewBox="0 0 24 24"><path d="M4 5h16v11H9l-5 4z"/><path d="M8.5 10.5h.01M12 10.5h.01M15.5 10.5h.01"/></symbol>
    <symbol id="nvm-sd-i-doc" viewBox="0 0 24 24"><path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4M9 12h6M9 16h6"/></symbol>
    <symbol id="nvm-sd-i-tag" viewBox="0 0 24 24"><path d="M3.5 12.5 12 4h8v8l-8.5 8.5z"/><circle cx="16" cy="8" r="1.4"/></symbol>
    <symbol id="nvm-sd-i-brush" viewBox="0 0 24 24"><path d="M4 9.5 12 4l8 5.5V20H4z"/><path d="M4 9.5h16M9 20v-5h6v5"/></symbol>
    <symbol id="nvm-sd-i-mega" viewBox="0 0 24 24"><path d="M3.5 10v4h3l7 4.5v-13l-7 4.5z"/><path d="M17 9a4 4 0 0 1 0 6M6.5 14l1 5h2.5l-1-4.5"/></symbol>
    <symbol id="nvm-sd-i-eye" viewBox="0 0 24 24"><path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/></symbol>
    <symbol id="nvm-sd-i-link" viewBox="0 0 24 24"><path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/></symbol>
    <symbol id="nvm-sd-i-funnel" viewBox="0 0 24 24"><path d="M3.5 5h17l-6.5 8v6l-4 1.5V13z"/></symbol>
    <symbol id="nvm-sd-i-todo" viewBox="0 0 24 24"><rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V2.8h6V4M8.5 10l1.5 1.5L13 8.5M8.5 15.5h7"/></symbol>
</svg>

<div class="nvm-stack">

{{-- ════════ ร้านหยุดรับออเดอร์อยู่ (พักร้านเอง / นอกเวลาเปิด) ════════ --}}
@if($store->accepting_orders === false)
    <section class="nvm-card nvm-alert" role="status" data-tour="shop.dashboard.paused">
        <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-clock"/></svg></span>
        <div class="nvm-alert__txt"><b>หยุดรับออเดอร์ชั่วคราว</b><p>ลูกค้าสั่งซื้อไม่ได้จนกว่าคุณจะเปิดร้าน{{ $store->closed_message ? ' · ข้อความที่ลูกค้าเห็น: '.$store->closed_message : '' }}</p></div>
        <form method="POST" action="{{ route('seller.store.accepting-orders') }}" x-data="{ sending: false }" x-on:submit="sending = true" @pageshow.window="sending = false">
            @csrf
            <input type="hidden" name="accepting_orders" value="1">
            <button type="submit" class="nvm-btn nvm-btn--gold nvm-btn--sm" :disabled="sending">เปิดรับออเดอร์</button>
        </form>
    </section>
@elseif($store->orderBlockReason() !== null)
    <section class="nvm-card nvm-alert" role="status" data-tour="shop.dashboard.paused">
        <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-clock"/></svg></span>
        <div class="nvm-alert__txt"><b>อยู่นอกเวลาเปิดร้าน</b><p>{{ $store->orderBlockReason() }} · ลูกค้าสั่งซื้อไม่ได้ตอนนี้</p></div>
        <a class="nvm-btn nvm-btn--line nvm-btn--sm" href="{{ route('seller.store.settings') }}#opening">แก้เวลาเปิดร้าน</a>
    </section>
@endif

{{-- ════════ หัวร้าน ════════ --}}
<section class="nvm-card nvm-sd-head" aria-labelledby="sd-store-h" data-tour="shop.dashboard.head">
    @if($store->store_logo && $store->logo_url)
        <img class="nvm-sd-logo" src="{{ $store->logo_url }}" alt="โลโก้ {{ $store->store_name }}" width="64" height="64">
    @else
        <span class="nvm-sd-logo nvm-sd-logo--ph" aria-hidden="true"><svg class="nvm-ico"><use href="#nvm-i-store"/></svg></span>
    @endif
    <div class="nvm-sd-head__txt">
        <h1 id="sd-store-h">{{ $store->store_name }}</h1>
        <div class="nvm-sd-tags" data-tour="shop.dashboard.tags">
            <a class="nvm-chip nvm-sd-slug nvm-num" href="{{ $store->store_url }}" target="_blank" rel="noopener" title="เปิดหน้าร้าน">
                <svg class="nvm-ico"><use href="#nvm-sd-i-link"/></svg>{{ $store->store_slug }}
            </a>
            @if($store->is_verified)
                <span class="nvm-chip nvm-chip--ok"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>ยืนยันแล้ว</span>
            @endif
            @if($package)
                <span class="nvm-chip nvm-chip--gold">{{ $package->display_name }}</span>
                @if($store->subscription_status === 'trial')
                    <span class="nvm-chip nvm-chip--info"><svg class="nvm-ico"><use href="#nvm-i-clock"/></svg>ทดลองใช้: {{ $store->trial_ends_at ? $store->trial_ends_at->diffForHumans() : 'ไม่ระบุ' }}</span>
                @endif
            @else
                <a class="nvm-chip nvm-chip--warn" href="{{ route('seller.packages') }}">ยังไม่เลือกแพ็คเกจ — เลือกเลย</a>
            @endif
        </div>
    </div>
    <div class="nvm-sd-head__acts" data-tour="shop.dashboard.actions">
        @if($store->accepting_orders !== false)
            <form method="POST" action="{{ route('seller.store.accepting-orders') }}" x-data="{ sending: false }" @pageshow.window="sending = false"
                  x-on:submit="if (! confirm('พักร้านชั่วคราวใช่ไหม ลูกค้าจะสั่งซื้อไม่ได้จนกว่าคุณจะเปิดอีกครั้ง')) { $event.preventDefault(); return; } sending = true">
                @csrf
                <input type="hidden" name="accepting_orders" value="0">
                <button type="submit" class="nvm-btn nvm-btn--line nvm-btn--sm" :disabled="sending"><svg class="nvm-ico"><use href="#nvm-i-clock"/></svg>พักร้าน</button>
            </form>
        @endif
        <a href="{{ route('seller.store.settings') }}" class="nvm-btn nvm-btn--line nvm-btn--sm"><svg class="nvm-ico"><use href="#nvm-i-gear"/></svg>ตั้งค่าร้าน</a>
        <a href="{{ $store->store_url }}" target="_blank" rel="noopener" class="nvm-btn nvm-btn--line nvm-btn--sm"><svg class="nvm-ico"><use href="#nvm-sd-i-eye"/></svg>ดูหน้าร้าน</a>
        <a href="{{ route('seller.products.create') }}" class="nvm-btn nvm-btn--gold nvm-btn--sm"><svg class="nvm-ico"><use href="#nvm-i-plus"/></svg>เพิ่มสินค้า</a>
    </div>
</section>

{{-- ── ป้ายชวนเข้าห้องเรียน ── --}}
<x-nova.learn-banner :user="auth()->user()" audience="seller" />

<div class="nvm-sd-grid">

    {{-- ════════════════ คอลัมน์หลัก ════════════════ --}}
    <div class="nvm-sd-col">

        {{-- ── KPI 4 ใบ ── --}}
        <section class="nvm-sd-kpis nvm-sd-o1" aria-label="สรุปตัวเลขร้าน" data-tour="shop.dashboard.kpis">
            @foreach($kpis as $i => [$label, $icon, $value, $href, $spark])
                <a class="nvm-card nvm-sd-kpi" href="{{ $href }}">
                    <div class="nvm-sd-kpi__top">
                        <span class="nvm-sd-tile"><svg class="nvm-ico"><use href="#{{ $icon }}"/></svg></span>
                        <span class="nvm-sd-kpi__lbl">{{ $label }}</span>
                    </div>
                    <div class="nvm-sd-kpi__val nvm-num">{{ $value }}</div>
                    <div class="nvm-sd-kpi__foot">
                        @if($i === 1 && $growth != 0)
                            <span class="nvm-delta {{ $growth > 0 ? 'nvm-delta--up' : 'nvm-delta--down' }}" title="เทียบเดือนก่อน"><svg class="nvm-ico"><use href="#nvm-i-{{ $growth > 0 ? 'up' : 'down' }}"/></svg>{{ number_format(abs($growth), 1) }}%</span>
                            <span>{{ number_format((int) ($completedSales ?? 0)) }} ออเดอร์สำเร็จ</span>
                        @elseif($i === 1)
                            <span>{{ number_format((int) ($completedSales ?? 0)) }} ออเดอร์สำเร็จ</span>
                        @elseif($i === 0)
                            <span>รวมเฉพาะออเดอร์ที่ชำระแล้ว</span>
                        @elseif($i === 2)
                            <span>จากทั้งหมด {{ number_format((int) ($totalSales ?? 0)) }} รายการ</span>
                        @elseif($stockAlert > 0)
                            <span class="nvm-chip nvm-chip--warn">{{ number_format($stockAlert) }} ใกล้หมด/หมด</span>
                        @else
                            <span>{{ number_format((int) ($activeProducts ?? 0)) }} เปิดขาย</span>
                        @endif
                    </div>
                    @if($spark)
                        <svg class="nvm-spark" viewBox="0 0 120 38" preserveAspectRatio="none" aria-hidden="true">
                            <path d="{{ $spark['line'] }}L120 38L0 38Z" fill="url(#nvm-spark-fill)"/>
                            <path d="{{ $spark['line'] }}" fill="none" stroke="#d4a64a" stroke-width="2" vector-effect="non-scaling-stroke" stroke-linejoin="round"/>
                        </svg>
                    @endif
                </a>
            @endforeach
        </section>

        {{-- ── กราฟรายได้ ── --}}
        <section class="nvm-card nvm-sd-chart nvm-sd-o4" aria-labelledby="sd-chart-h" data-tour="shop.dashboard.chart"
                 x-data="sdChart({{ \Illuminate\Support\Js::from($chartDaily) }}, {{ \Illuminate\Support\Js::from($chartMonthly) }})">
            <div class="nvm-sec-h">
                <div><small class="nvm-latin">Revenue</small><h2 id="sd-chart-h">รายได้</h2></div>
                <div class="nvm-seg" role="group" aria-label="ช่วงเวลา">
                    <button type="button" :class="range === '7d' ? 'is-on' : ''" :aria-pressed="range === '7d'" @click="setRange('7d')">7 วัน</button>
                    <button type="button" :class="range === '30d' ? 'is-on' : ''" :aria-pressed="range === '30d'" @click="setRange('30d')">30 วัน</button>
                    <button type="button" :class="range === '12m' ? 'is-on' : ''" :aria-pressed="range === '12m'" @click="setRange('12m')">12 เดือน</button>
                </div>
            </div>
            <div class="nvm-sd-sum">
                <b class="nvm-num" x-text="money(sum)">{{ $baht(array_sum($chartDaily['v'])) }}</b>
                <span x-text="caption">รวม 30 วันล่าสุด</span>
            </div>

            <div x-show="sum > 0" @if(array_sum($chartDaily['v']) <= 0) x-cloak @endif>
                <div class="nvm-sd-plot" @mouseleave="hover = null">
                    <div class="nvm-sd-yax nvm-num" aria-hidden="true"><template x-for="t in ticks" :key="t"><span x-text="short(t)"></span></template></div>
                    <svg viewBox="0 0 100 100" preserveAspectRatio="none" role="img" :aria-label="'กราฟรายได้ ' + caption">
                        <g class="grid"><line x1="0" x2="100" y1="0" y2="0"/><line x1="0" x2="100" y1="25" y2="25"/><line x1="0" x2="100" y1="50" y2="50"/><line x1="0" x2="100" y1="75" y2="75"/><line x1="0" x2="100" y1="100" y2="100"/></g>
                        <path class="area" :d="areaPath"/>
                        <path class="line" :d="linePath"/>
                    </svg>
                    <span class="nvm-sd-dot" :style="dotStyle"></span>
                    <span class="nvm-sd-tip nvm-num" x-show="hover !== null" x-cloak :style="tipStyle"><span x-text="money(point.v)"></span><small x-text="point.l"></small></span>
                    <div class="nvm-sd-hit" x-ref="hit" @mousemove="track($event)" @touchstart.passive="track($event.touches[0])" @touchmove.passive="track($event.touches[0])"></div>
                </div>
                <div class="nvm-sd-xax" aria-hidden="true"><template x-for="(l, i) in xLabels" :key="range + i"><span x-text="l"></span></template></div>
            </div>
            <div class="nvm-empty" x-show="sum <= 0" @if(array_sum($chartDaily['v']) > 0) x-cloak @endif>
                <img src="{{ asset('images/nova/deco/coins.webp') }}" alt="" width="86" height="86" loading="lazy">
                <b>ยังไม่มีรายได้ในช่วงนี้</b>
                เมื่อมีออเดอร์ที่ชำระแล้ว กราฟจะเริ่มเติบโตที่นี่
            </div>
        </section>

        {{-- ── ป้ายแนะนำเครื่องมือ ── --}}
        <x-nova.tools-banner area="seller" class="nvm-sd-o5" />

        {{-- ── คำสั่งซื้อล่าสุด ── --}}
        <section class="nvm-card nvm-box nvm-sd-o5" aria-labelledby="sd-orders-h" data-tour="shop.dashboard.recent-orders">
            <div class="nvm-sec-h">
                <div><small class="nvm-latin">Recent orders</small><h2 id="sd-orders-h">คำสั่งซื้อล่าสุด</h2></div>
                <a href="{{ route('seller.orders.index') }}">ดูทั้งหมด<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg></a>
            </div>
            @if($recentOrders->isEmpty())
                <div class="nvm-empty">
                    <img src="{{ asset('images/nova/icons/bag.webp') }}" alt="" width="86" height="86" loading="lazy">
                    <b>ยังไม่มีคำสั่งซื้อ</b>
                    คำสั่งซื้อจะแสดงที่นี่เมื่อมีลูกค้าสั่งซื้อสินค้าจากร้านคุณ
                    <div><a href="{{ route('seller.products.create') }}" class="nvm-btn nvm-btn--gold nvm-btn--sm"><svg class="nvm-ico"><use href="#nvm-i-plus"/></svg>เพิ่มสินค้าชิ้นแรก</a></div>
                </div>
            @else
                <div class="nvm-sd-orders" role="list">
                    <div class="nvm-sd-orow nvm-sd-orow--h" aria-hidden="true">
                        <span>เลขที่</span><span>ลูกค้า</span><span class="nvm-sd-amt">ยอดรวม</span><span class="nvm-sd-st">สถานะ</span><span class="nvm-sd-date">วันที่</span><span></span>
                    </div>
                    @foreach($recentOrders as $order)
                        @php
                            $buyer = $order->user->name ?? 'ลูกค้า';
                            // อักษรย่อบนป้าย: ตัดคำนำหน้า "คุณ" ออกก่อน ไม่งั้นทุกคนได้ "ค" เหมือนกันหมด
                            $initial = mb_substr(trim(preg_replace('/^คุณ\s*/u', '', $buyer)) ?: $buyer, 0, 1);
                        @endphp
                        <a href="{{ route('seller.orders.show', $order) }}" class="nvm-sd-orow" role="listitem">
                            <span class="nvm-sd-ono nvm-num" title="#{{ $order->order_number }}">#{{ $order->order_number }}</span>
                            <span class="nvm-sd-who"><i aria-hidden="true">{{ $initial }}</i><span>{{ $buyer }}</span></span>
                            <span class="nvm-sd-amt nvm-num">{{ $baht($order->total_amount, 2) }}</span>
                            <span class="nvm-sd-st"><span class="nvm-chip {{ $ui::orderTone($order->status) !== 'muted' ? 'nvm-chip--'.$ui::orderTone($order->status) : '' }}">{{ $order->status_label }}</span></span>
                            <span class="nvm-sd-date nvm-num">{{ $order->created_at->format('d/m/Y') }}<small>{{ $order->created_at->format('H:i') }} น.</small></span>
                            <svg class="nvm-ico" aria-hidden="true"><use href="#nvm-i-chev"/></svg>
                        </a>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- ── สินค้าขายดี Top 5 ── --}}
        @if($topProducts->isNotEmpty())
            <section class="nvm-card nvm-box nvm-sd-o6" aria-labelledby="sd-top-h" data-tour="shop.dashboard.top-products">
                <div class="nvm-sec-h">
                    <div><small class="nvm-latin">Best sellers</small><h2 id="sd-top-h">สินค้าขายดี Top 5</h2></div>
                    <a href="{{ route('seller.products.index') }}">ดูทั้งหมด<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg></a>
                </div>
                <div class="nvm-sd-top">
                    @foreach($topProducts as $index => $product)
                        {{-- ใช้ accessor url (รองรับทั้ง URL เต็มและ path ใน storage) — image_url ดิบเป็น path ได้ = รูปแตก --}}
                        @php $img = $product->images->sortByDesc('is_primary')->first(); $imgUrl = $img?->url; @endphp
                        <a href="{{ route('seller.products.edit', $product->id) }}" class="nvm-sd-prod">
                            <span class="nvm-sd-prod__img">
                                @if($imgUrl)
                                    <img src="{{ $imgUrl }}" alt="รูปสินค้า {{ $product->name }}" loading="lazy">
                                @else
                                    <svg class="nvm-ico" aria-hidden="true"><use href="#nvm-sd-i-box"/></svg>
                                @endif
                                <span class="nvm-sd-rank nvm-num">{{ $index + 1 }}</span>
                            </span>
                            <b>{{ $product->name }}</b>
                            <span class="nvm-sd-prod__price nvm-num">{{ $baht($product->price) }}</span>
                            <small class="nvm-num">ขายแล้ว {{ number_format((int) ($product->sales_count ?? 0)) }} ชิ้น</small>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif
    </div>

    {{-- ════════════════ คอลัมน์ข้าง ════════════════ --}}
    <aside class="nvm-sd-col nvm-sd-col--side" aria-label="งานและทางลัดของร้าน">

        {{-- ── สิ่งที่ต้องทำวันนี้ ── --}}
        <section class="nvm-card nvm-box nvm-sd-o2" aria-labelledby="sd-todo-h" data-tour="shop.dashboard.todo">
            <div class="nvm-sec-h"><div><small class="nvm-latin">To-do today</small><h2 id="sd-todo-h">สิ่งที่ต้องทำวันนี้</h2></div></div>
            @if($todoTotal === 0)
                <p class="nvm-sd-allok"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>เรียบร้อยดี ไม่มีงานค้าง</p>
            @endif
            <ul class="nvm-sd-todo">
                @foreach($todoRows as [$icon, $label, $count, $href])
                    <li>
                        <a href="{{ $href }}" class="{{ $count === 0 ? 'is-zero' : '' }}">
                            <svg class="nvm-ico" aria-hidden="true"><use href="#{{ $icon }}"/></svg>
                            <span class="nvm-sd-todo__l">{{ $label }}</span>
                            <span class="nvm-chip nvm-num {{ $count > 0 ? 'nvm-chip--gold' : '' }}">{{ number_format($count) }}</span>
                            <svg class="nvm-ico" aria-hidden="true"><use href="#nvm-i-chev"/></svg>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>

        {{-- ── ทางลัด ── --}}
        <section class="nvm-card nvm-box nvm-sd-o3" aria-labelledby="sd-acts-h" data-tour="shop.dashboard.shortcuts">
            <div class="nvm-sec-h"><div><small class="nvm-latin">Shortcuts</small><h2 id="sd-acts-h">ทางลัด</h2></div></div>
            <div class="nvm-sd-acts">
                @foreach($shortcuts as [$icon, $label, $href, $blank])
                    <a href="{{ $href }}" class="nvm-sd-act" @if($blank) target="_blank" rel="noopener" @endif>
                        <svg class="nvm-ico" aria-hidden="true"><use href="#{{ $icon }}"/></svg>{{ $label }}
                    </a>
                @endforeach
            </div>
        </section>

        {{-- ── สถิติร้าน ── --}}
        <section class="nvm-card nvm-sd-stats nvm-sd-o7" aria-label="สถิติร้าน" data-tour="shop.dashboard.stats">
            <div class="nvm-sd-stat">
                <svg class="nvm-ico" aria-hidden="true"><use href="#nvm-i-users"/></svg>
                <small>คนเข้าร้าน 30 วัน</small>
                <b class="nvm-num">{{ number_format((int) ($totalVisitors ?? 0)) }}</b>
            </div>
            <div class="nvm-sd-stat">
                <svg class="nvm-ico" aria-hidden="true"><use href="#nvm-sd-i-funnel"/></svg>
                <small>ซื้อต่อคนเข้าร้าน 100 คน</small>
                <b class="nvm-num">{{ $conversionRate === null ? '-' : number_format((float) $conversionRate, 1) }}</b>
            </div>
            <a class="nvm-sd-stat" href="{{ route('seller.store-rating.index') }}">
                <svg class="nvm-ico" aria-hidden="true"><use href="#nvm-sd-i-star"/></svg>
                <small>คะแนนร้าน</small>
                <b class="nvm-num">{{ number_format((float) ($store->rating_average ?? 0), 1) }} <span class="nvm-sd-star" aria-hidden="true">★</span></b>
            </a>
            <a class="nvm-sd-stat" href="{{ route('seller.store-rating.index') }}">
                <svg class="nvm-ico" aria-hidden="true"><use href="#nvm-sd-i-chat"/></svg>
                <small>รีวิว</small>
                <b class="nvm-num">{{ number_format((int) ($store->rating_count ?? 0)) }}</b>
            </a>
        </section>

        {{-- ── ทิปและของขวัญ ── --}}
        <section class="nvm-card nvm-sd-gift nvm-sd-o8" aria-label="ทิปและของขวัญจากลูกค้า" data-tour="shop.dashboard.gifts">
            <span class="nvm-sd-tile"><svg class="nvm-ico" aria-hidden="true"><use href="#nvm-i-gift"/></svg></span>
            <div class="nvm-sd-gift__txt">
                <b>ทิปและของขวัญจากลูกค้า</b>
                <small class="nvm-num">
                    @if((int) ($giftTotals['count'] ?? 0) > 0)
                        {{ number_format((int) $giftTotals['count']) }} ครั้ง · เข้ากระเป๋าแล้ว
                    @else
                        ลูกค้าส่งให้ได้จากหน้าออเดอร์และห้องไลฟ์
                    @endif
                </small>
            </div>
            <span class="nvm-sd-gift__amt nvm-num">{{ $baht($giftTotals['amount'] ?? 0, ((float) ($giftTotals['amount'] ?? 0)) == floor((float) ($giftTotals['amount'] ?? 0)) ? 0 : 2) }}</span>
        </section>

        {{-- ── รายงานเช้า (เปิด/ปิด) ── --}}
        <x-seller.morning-report class="nvm-sd-o8" data-tour="shop.dashboard.morning" />

        {{-- ── คำขวัญ (สลับอัตโนมัติ) ── --}}
        @php $sloganList = collect($slogans ?? [])->values(); @endphp
        <section class="nvm-card nvm-sd-quote nvm-sd-o9" aria-label="พันธสัญญาจากเรา"
                 x-data="sdSlogans({{ \Illuminate\Support\Js::from($sloganList->map(fn ($s) => ['c' => $s->content ?? '', 'a' => $s->author ?? '', 'k' => $s->category_name ?? ''])) }})"
                 @mouseenter="paused = true" @mouseleave="paused = false">
            <small x-text="cur.k || 'พันธสัญญาจากเรา'">พันธสัญญาจากเรา</small>
            <p x-text="cur.c || 'เราช่วยคุณ คุณช่วยเรา ไทยช่วยไทย'">{{ $sloganList->first()->content ?? 'เราช่วยคุณ คุณช่วยเรา ไทยช่วยไทย' }}</p>
            <em x-show="cur.a" x-text="'— ' + cur.a" @if(empty($sloganList->first()?->author)) x-cloak @endif>{{ $sloganList->first()?->author ? '— '.$sloganList->first()->author : '' }}</em>
            <div class="nvm-sd-dots" x-show="list.length > 1" @if($sloganList->count() <= 1) x-cloak @endif>
                <template x-for="(s, i) in list" :key="i">
                    <button type="button" :class="i === idx ? 'is-on' : ''" @click="idx = i" :aria-label="'คำขวัญที่ ' + (i + 1)"></button>
                </template>
            </div>
        </section>
    </aside>
</div>

</div>
@endsection

@push('scripts')
<script>
/**
 * แดชบอร์ดร้านค้า v5 — กราฟรายได้ (7 วัน / 30 วัน / 12 เดือน) + คำขวัญสลับอัตโนมัติ
 * ข้อมูลส่งด้วย Js::from (ห้ามใช้ไดเรกทีฟ json ที่มีวงเล็บซ้อน — Blade compiler พัง)
 */
document.addEventListener('alpine:init', () => {
    const baht = n => '฿' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: Number(n) % 1 ? 2 : 0, maximumFractionDigits: 2 });
    // ตัวเลขแกน Y แบบย่อ: 12,500 → 12.5K · 1,200,000 → 1.2M
    const short = n => n >= 1e6 ? (n / 1e6).toFixed(n % 1e6 ? 1 : 0) + 'M' : n >= 1e3 ? (n / 1e3).toFixed(n % 1e3 ? 1 : 0) + 'K' : String(Math.round(n));
    // ขั้นสเกลสวย ๆ (1, 2, 2.5, 5 × 10^n) ให้เส้นกริด 4 ช่องอ่านง่าย
    const niceMax = mx => {
        if (mx <= 0) return 4;
        const raw = mx / 4, p = Math.pow(10, Math.floor(Math.log10(raw)));
        const step = [1, 2, 2.5, 5, 10].map(m => m * p).find(s => s >= raw);
        return step * 4;
    };

    Alpine.data('sdChart', (daily, monthly) => ({
        range: '30d',
        hover: null,
        money: baht,
        short,
        setRange(r) { this.range = r; this.hover = null; },
        get src() {
            if (this.range === '12m') return { v: monthly.v, l: monthly.l };
            const n = this.range === '7d' ? 7 : 30;
            return { v: daily.v.slice(-n), l: daily.l.slice(-n) };
        },
        get sum() { return this.src.v.reduce((a, b) => a + b, 0); },
        get caption() { return this.range === '7d' ? 'รวม 7 วันล่าสุด' : this.range === '30d' ? 'รวม 30 วันล่าสุด' : 'รวม 12 เดือนล่าสุด'; },
        get top() { return niceMax(Math.max(0, ...this.src.v)); },
        get ticks() { const t = this.top; return [t, t * .75, t * .5, t * .25, 0]; },
        // จุดบนกราฟเป็น % ของกรอบ (x 0–100, y 0–100 จากบน)
        get pts() {
            const v = this.src.v, n = v.length, t = this.top;
            return v.map((y, i) => [n > 1 ? (i / (n - 1)) * 100 : 50, 100 - (y / t) * 100]);
        },
        // เส้นโค้งนุ่ม (monotone-ish ด้วยจุดควบคุมกึ่งกลาง) — ไม่พุ่งเกินกรอบเพราะใช้ y ของจุดเดิม
        get linePath() {
            const p = this.pts;
            if (!p.length) return '';
            let d = `M${p[0][0]},${p[0][1]}`;
            for (let i = 1; i < p.length; i++) {
                const mx = (p[i - 1][0] + p[i][0]) / 2;
                d += ` C${mx},${p[i - 1][1]} ${mx},${p[i][1]} ${p[i][0]},${p[i][1]}`;
            }
            return d;
        },
        get areaPath() { const p = this.pts; return p.length ? `${this.linePath} L${p[p.length - 1][0]},100 L${p[0][0]},100 Z` : ''; },
        // จุดที่ชี้อยู่ (ไม่ได้ชี้ = จุดล่าสุด)
        get point() {
            const i = this.hover ?? this.src.v.length - 1;
            return { v: this.src.v[i] ?? 0, l: this.src.l[i] ?? '', x: this.pts[i]?.[0] ?? 0, y: this.pts[i]?.[1] ?? 100 };
        },
        get dotStyle() { return `left:${this.point.x}%;top:${this.point.y}%`; },
        get tipStyle() { return `left:${Math.min(92, Math.max(8, this.point.x))}%;top:${this.point.y}%`; },
        // แกน X: 7 วัน = ทุกวัน · 30 วัน = ทุก 5 วัน · 12 เดือน = ทุกเดือน
        get xLabels() {
            const l = this.src.l;
            if (this.range !== '30d') return l;
            return l.filter((_, i) => i % 5 === 0 || i === l.length - 1);
        },
        track(e) {
            if (!e) return;
            // ใช้ x-ref — ใน event handler ค่า $el คือตัว .nvm-sd-hit เอง หา selector ลูกจะได้ null
            const r = this.$refs.hit.getBoundingClientRect();
            const n = this.src.v.length;
            if (!n || !r.width) return;
            const x = Math.min(1, Math.max(0, (e.clientX - r.left) / r.width));
            this.hover = Math.round(x * (n - 1));
        },
    }));

    // คำขวัญสลับทุก 6 วิ — หยุดเองเมื่อซ่อนแท็บ/เอาเมาส์ชี้ · ล้าง timer เมื่อการ์ดถูกถอดจากหน้า
    Alpine.data('sdSlogans', (list) => ({
        list: Array.isArray(list) ? list : [],
        idx: 0,
        paused: false,
        _t: null,
        get cur() { return this.list[this.idx] || { c: '', a: '', k: '' }; },
        init() {
            if (this.list.length < 2 || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            this._t = setInterval(() => {
                if (document.hidden || this.paused) return;
                this.idx = (this.idx + 1) % this.list.length;
            }, 6000);
        },
        destroy() { clearInterval(this._t); },
    }));
});
</script>
@endpush
