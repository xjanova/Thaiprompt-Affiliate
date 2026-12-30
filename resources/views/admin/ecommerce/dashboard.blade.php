@extends('layouts.admin-royal')

@section('title', 'แดชบอร์ดอีคอมเมิร์ซ')

@php
    $c = [
        'ok' => 'var(--tr-success)',
        'bad' => 'var(--tr-danger)',
        'warn' => 'var(--tr-warning)',
        'info' => 'var(--tr-info)',
        'violet' => 'var(--tr-gold-ink)',
        'mute' => 'var(--ink2)',
    ];
    $pill = fn (string $color) => "background:color-mix(in srgb, {$color} 16%, transparent); color:{$color};";
    $th = 'padding:11px 14px; text-align:left; font-size:11px; font-weight:700; color:var(--ink2); letter-spacing:.3px; white-space:nowrap;';
    $td = 'padding:11px 14px; font-size:13px; color:var(--ink); vertical-align:middle;';
    $money = fn ($v, $d = 0) => '฿' . number_format((float) $v, $d);
    $thMonths = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];

    // กราฟยอดขาย 12 เดือน (CSS .tp-bars)
    $chartRows = collect($monthlyRevenue ?? [])->values();
    $chartMax = (float) ($chartRows->max('total') ?: 0);

    // สัดส่วนสถานะออเดอร์ (conic-gradient)
    $statusMeta = [
        'pending' => ['รอดำเนินการ', $c['warn']],
        'paid' => ['จ่ายแล้ว รอเตรียม', 'var(--tr-chart)'],
        'processing' => ['กำลังเตรียม', $c['info']],
        'shipped' => ['ส่งแล้ว', $c['violet']],
        'delivered' => ['ถึงแล้ว รอกดรับ', 'var(--tr-gold)'],
        'completed' => ['สำเร็จ', $c['ok']],
        'cancelled' => ['ยกเลิก', $c['bad']],
        'refunded' => ['คืนเงิน', $c['mute']],
    ];
    $statusTotal = array_sum(array_map('intval', $orderStatusData ?? []));
    $segments = [];
    $acc = 0;
    foreach ($statusMeta as $key => [$label, $color]) {
        $n = (int) ($orderStatusData[$key] ?? 0);
        if ($statusTotal > 0 && $n > 0) {
            $from = $acc / $statusTotal * 100;
            $acc += $n;
            $to = $acc / $statusTotal * 100;
            $segments[] = "{$color} ".round($from, 2).'% '.round($to, 2).'%';
        }
    }
    $donut = $segments ? 'conic-gradient('.implode(', ', $segments).')' : 'conic-gradient(color-mix(in srgb, var(--ink2) 25%, transparent) 0 100%)';

    $statusColor = [
        'pending' => $c['warn'], 'paid' => $c['info'], 'processing' => $c['info'], 'shipped' => $c['violet'],
        'delivered' => $c['ok'], 'completed' => $c['ok'], 'cancelled' => $c['bad'], 'refunded' => $c['mute'],
    ];
    $moneySplit = $moneySplit ?? null;
    $gpInfo = $gpInfo ?? null;
    $revenueRoute = collect(['admin.revenue-share.index', 'admin.revenue-share.edit', 'admin.pricing.index', 'admin.pricing-settings.index'])
        ->first(fn ($r) => \Illuminate\Support\Facades\Route::has($r));
@endphp

@section('content')
<x-royal.page-header title="แดชบอร์ดอีคอมเมิร์ซ" icon="fa-chart-line" sub="ภาพรวมสินค้า ออเดอร์ ยอดขาย และส่วนแบ่งรายได้ของแพลตฟอร์ม">
        <a href="{{ route('admin.ecommerce.reports') }}" class="tr-btn"><i class="fas fa-chart-column" aria-hidden="true"></i> รายงาน</a>
            <a href="{{ route('admin.storefront.vendor-stores.index') }}" class="tr-btn"><i class="fas fa-store" aria-hidden="true"></i> ร้านค้า</a>
            <a href="{{ route('admin.ecommerce.orders.index') }}" class="tr-btn tr-btn-primary"><i class="fas fa-receipt" aria-hidden="true"></i> คำสั่งซื้อ</a>
    </x-royal.page-header>

<div class="space-y-4 md:space-y-5">

    {{-- ===== KPI หลัก ===== --}}
    @php
        $trStats = [];
        foreach ([
            ['สินค้าทั้งหมด', number_format($stats['total_products'] ?? 0), 'fa-box', null, route('admin.ecommerce.products.index'), 'ใช้งาน '.number_format($stats['active_products'] ?? 0)],
            ['คำสั่งซื้อทั้งหมด', number_format($stats['total_orders'] ?? 0), 'fa-receipt', $c['info'], route('admin.ecommerce.orders.index'), $orderGrowth === null ? 'เดือนก่อนยังไม่มีออเดอร์' : 'เดือนนี้ '.($orderGrowth >= 0 ? '+' : '').number_format($orderGrowth, 1).'%'],
            ['ยอดขาย หักเงินคืนแล้ว', $money($stats['total_revenue'] ?? 0), 'fa-sack-dollar', $c['ok'], route('admin.ecommerce.reports'), 'เดือนนี้ '.$money($stats['monthly_revenue'] ?? 0).($revenueGrowth === null ? '' : ' ('.($revenueGrowth >= 0 ? '+' : '').number_format($revenueGrowth, 1).'%)')],
            ['รอดำเนินการ', number_format($stats['pending_orders'] ?? 0), 'fa-clock', $c['warn'], route('admin.ecommerce.orders.index', ['status' => 'pending']), 'กำลังเตรียม '.number_format($stats['processing_orders'] ?? 0)],
        ] as [$label, $value, $icon, $color, $url, $sub]) {
            $trStats[] = ['label' => $label, 'value' => $value, 'icon' => $icon, 'href' => $url, 'tone' => collect(['danger', 'warning', 'success', 'info'])->first(fn ($t) => str_contains((string) $color, $t))];
        }
    @endphp
    <x-royal.stats :items="$trStats" />

    {{-- ===== ส่วนแบ่งรายได้แพลตฟอร์ม ===== --}}
    @if($moneySplit)
        <div class="tr-card p-5">
            <div class="flex justify-between gap-[10px] flex-wrap items-center mb-[14px]">
                <div>
                    <div class="text-base font-semibold"><i class="fas fa-scale-balanced [color:var(--accent1)]"></i> เงินที่แบ่งจากออเดอร์ร้านค้า (สะสม)</div>
                    <div class="text-[12px] text-tr-muted mt-[3px]">รวมจากกระเป๋าแพลตฟอร์ม — แบ่งอัตโนมัติเมื่อออเดอร์ชำระเงินแล้ว</div>
                </div>
                <div class="flex gap-[8px] flex-wrap items-center">
                    @if($gpInfo)
                        @if($gpInfo['promo_active'])
                            <span class="tr-pill" style="{{ $pill($c['ok']) }}"><i class="fas fa-gift" aria-hidden="true"></i> แคมเปญฟรีค่า GP ทุกร้าน{{ $gpInfo['promo_ends_at'] ? ' ถึง '.$gpInfo['promo_ends_at']->format('d/m/Y') : '' }}</span>
                        @else
                            <span class="tr-pill">ร้านใหม่ฟรีค่า GP เดือนแรก</span>
                            <span class="tr-pill">GP ร้านไม่มีแพ็กเกจ {{ rtrim(rtrim(number_format($gpInfo['default_rate'], 2), '0'), '.') }}% · ขั้นต่ำ {{ rtrim(rtrim(number_format($gpInfo['min_rate'], 2), '0'), '.') }}%</span>
                        @endif
                        <span class="tr-pill">{{ $gpInfo['mlm_enabled'] ? 'ระบบค่าแนะนำ: เปิด' : 'ระบบค่าแนะนำ: ปิด' }}</span>
                    @endif
                    @if($revenueRoute)
                        <a href="{{ route($revenueRoute) }}" class="tr-btn tr-btn-sm"><i class="fas fa-sliders"></i> ตั้งค่าส่วนแบ่ง & GP</a>
                    @endif
                </div>
            </div>
            <div class="grid [grid-template-columns:repeat(auto-fit,minmax(150px,1fr))] gap-[12px]">
                @foreach([
                    ['ค่า GP แพลตฟอร์ม', $moneySplit['gp'], $c['info'], 'fa-percent'],
                    ['VAT ที่เก็บแทน', $moneySplit['vat'], $c['violet'], 'fa-file-invoice'],
                    ['กองทุนผู้แนะนำ', $moneySplit['referral_pool'], $c['warn'], 'fa-people-arrows'],
                    ['พักเงินให้ผู้ขาย', $moneySplit['seller_escrow'], $c['ok'], 'fa-vault'],
                    ['รายได้ร้านทางการ', $moneySplit['official_shop'], $c['mute'], 'fa-crown'],
                ] as [$label, $value, $color, $icon])
                    <div class="rounded-lg border border-tr-border bg-tr-sunken [padding:12px_14px]">
                        <div class="text-xs text-tr-muted font-semibold"><i class="fas {{ $icon }}" style="color:{{ $color }};"></i> {{ $label }}</div>
                        <div class="tr-num text-[19px] font-extrabold mt-[3px]">{{ $money($value, 2) }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- ===== กราฟ ===== --}}
    <div class="flex flex-wrap gap-[16px]">
        <div class="tr-card ![flex:2_1_420px] !min-w-0 p-5">
            <div class="flex justify-between gap-[10px] flex-wrap mb-[14px]">
                <div class="text-base font-semibold"><i class="fas fa-chart-column [color:var(--accent1)]"></i> ยอดขาย 12 เดือนล่าสุด</div>
                <span class="tr-pill tr-num">รวม {{ $money($chartRows->sum('total')) }}</span>
            </div>
            @if($chartMax > 0)
                <div class="overflow-x-auto">
                    <div class="tp-bars h-[190px]" style="min-width:{{ max(320, $chartRows->count() * 46) }}px;">
                        @foreach($chartRows as $i => $r)
                            @php
                                $parts = explode('-', (string) $r->month);
                                $mLabel = isset($parts[1]) ? ($thMonths[(int) $parts[1]] ?? $r->month) : $r->month;
                                $h = max(3, round(((float) $r->total / $chartMax) * 100));
                            @endphp
                            <div class="col" title="{{ $r->month }} · {{ $money($r->total) }} · {{ number_format((int) $r->orders) }} ออเดอร์">
                                <div class="stack"><i class="bar a" style="height:{{ $h }}%; animation-delay:{{ $i * 40 }}ms;"></i></div>
                                <span class="lbl">{{ $mLabel }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @else
                <div class="text-center text-tr-muted [padding:40px_0] text-[13px]">ยังไม่มีรายได้จากออเดอร์ที่ชำระแล้ว</div>
            @endif
        </div>

        <div class="tr-card ![flex:1_1_280px] !min-w-0 p-5">
            <div class="text-base font-semibold mb-[14px]"><i class="fas fa-chart-pie [color:var(--accent1)]"></i> สถานะออเดอร์</div>
            <div class="flex items-center gap-[18px] flex-wrap">
                <div class="w-[130px] h-[130px] rounded-[50%] [box-shadow:var(--raise)] grid place-items-center flex-none" style="background:{{ $donut }};">
                    <div class="w-[78px] h-[78px] rounded-[50%] [background:var(--card-bg)] [box-shadow:var(--inset-sm)] grid place-items-center">
                        <div class="text-center">
                            <div class="tr-num text-[20px] font-extrabold [line-height:1]">{{ number_format($statusTotal) }}</div>
                            <div class="text-xs text-tr-muted">ออเดอร์</div>
                        </div>
                    </div>
                </div>
                <div class="flex-1 min-w-[130px] flex flex-col gap-[8px]">
                    @foreach($statusMeta as $key => [$label, $color])
                        <a class="flex justify-between gap-[8px] text-[13px] text-tr-ink no-underline" href="{{ route('admin.ecommerce.orders.index', ['status' => $key]) }}">
                            <span><i class="fas fa-circle text-xs" style="color:{{ $color }};"></i> {{ $label }}</span>
                            <span class="tr-num font-bold">{{ number_format((int) ($orderStatusData[$key] ?? 0)) }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    {{-- ===== ตัวเลขรอง ===== --}}
    <x-royal.stats :items="[
        ['label' => 'ใกล้หมดสต็อก', 'value' => number_format((int) ($stats['low_stock'] ?? 0)), 'icon' => 'fa-triangle-exclamation', 'tone' => 'warning', 'href' => route('admin.ecommerce.products.index', ['stock_status' => 'low_stock'])],
        ['label' => 'สินค้าหมด', 'value' => number_format((int) ($stats['out_of_stock'] ?? 0)), 'icon' => 'fa-circle-xmark', 'tone' => 'danger', 'href' => route('admin.ecommerce.products.index', ['stock_status' => 'out_of_stock'])],
        ['label' => 'ลูกค้าที่สั่งซื้อ', 'value' => number_format((int) ($stats['total_customers'] ?? 0)), 'icon' => 'fa-users', 'tone' => 'info'],
        ['label' => 'หมวดหมู่', 'value' => number_format((int) ($stats['total_categories'] ?? 0)), 'icon' => 'fa-tags', 'href' => route('admin.ecommerce.categories.index')],
        ['label' => 'รีวิว (เฉลี่ย '.number_format((float) ($stats['average_rating'] ?? 0), 1).'/5)', 'value' => number_format((int) ($stats['total_reviews'] ?? 0)), 'icon' => 'fa-star', 'href' => route('admin.ecommerce.reviews.index')],
    ]" />

    {{-- ===== ออเดอร์ล่าสุด + สต็อกต่ำ ===== --}}
    <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,340px),1fr))] gap-[16px]">
        <div class="tr-card !p-0 !overflow-hidden">
            <div class="[padding:14px_18px] flex justify-between items-center [box-shadow:var(--inset-sm)]">
                <div class="text-base font-semibold">ออเดอร์ล่าสุด</div>
                <a class="text-[12.5px] [color:var(--deep1)]" href="{{ route('admin.ecommerce.orders.index') }}">ดูทั้งหมด →</a>
            </div>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <tbody>
                        @forelse($recentOrders as $order)
                            <tr class="[border-top:1px_solid_color-mix(in_srgb,var(--ink2)_12%,transparent)]">
                                <td class="[padding:11px_14px] text-[13px] text-tr-ink [vertical-align:middle]">
                                    <a href="{{ route('admin.ecommerce.orders.show', $order) }}" class="tr-num font-bold [color:var(--deep1)] no-underline">#{{ $order->order_number }}</a>
                                    <div class="text-xs text-tr-muted">{{ $order->user?->name ?? 'ไม่ระบุ' }} · {{ $order->created_at?->format('d/m H:i') }}</div>
                                </td>
                                <td class="[padding:11px_14px] text-[13px] text-tr-ink [vertical-align:middle] text-right whitespace-nowrap">
                                    <div class="tr-num font-bold">{{ $money($order->total_amount, 2) }}</div>
                                    <span class="tr-pill" style="{{ $pill($statusColor[$order->status] ?? $c['mute']) }}">{{ $order->status_label }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr><td class="p-[34px] text-center text-tr-muted">ยังไม่มีออเดอร์</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="tr-card !p-0 !overflow-hidden">
            <div class="[padding:14px_18px] flex justify-between items-center [box-shadow:var(--inset-sm)]">
                <div class="text-base font-semibold">สินค้าใกล้หมด</div>
                <a class="text-[12.5px] [color:var(--deep1)]" href="{{ route('admin.ecommerce.products.index', ['stock_status' => 'low_stock']) }}">ดูทั้งหมด →</a>
            </div>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr><th>สินค้า</th><th class="num">คงเหลือ</th><th></th></tr>
                    </thead>
                    <tbody>
                        @forelse($lowStockProducts as $product)
                            <tr class="[border-top:1px_solid_color-mix(in_srgb,var(--ink2)_12%,transparent)]">
                                <td data-label="สินค้า">
                                    <div class="font-semibold max-w-[230px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap">{{ $product->name }}</div>
                                    <div class="text-xs text-tr-muted">SKU: {{ $product->sku ?: '-' }}</div>
                                </td>
                                <td data-label="คงเหลือ" class="num">
                                    <span class="tr-num font-extrabold" style="color:{{ (int) $product->stock_quantity <= 0 ? $c['bad'] : $c['warn'] }};">{{ number_format((int) $product->stock_quantity) }}</span>
                                </td>
                                <td class="num"><a href="{{ route('admin.ecommerce.products.show', $product) }}" class="tr-btn tr-btn-sm">ดู</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="full"><x-royal.empty title="สต็อกสินค้าปกติทุกรายการ" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- ===== สินค้าขายดี ===== --}}
    @if(isset($topProducts) && $topProducts->where('total_sales', '>', 0)->isNotEmpty())
        <div class="tr-card p-5">
            <div class="text-base font-semibold mb-[12px]"><i class="fas fa-fire [color:var(--accent1)]"></i> สินค้าขายดี</div>
            @php $topMax = max(1, (int) $topProducts->max('total_sales')); @endphp
            <div class="flex flex-col gap-[10px]">
                @foreach($topProducts->where('total_sales', '>', 0) as $product)
                    <a class="grid [grid-template-columns:minmax(0,1fr)_90px] gap-[10px] items-center no-underline text-tr-ink" href="{{ route('admin.ecommerce.products.show', $product) }}">
                        <div class="min-w-0">
                            <div class="text-[13px] font-semibold overflow-hidden [text-overflow:ellipsis] whitespace-nowrap">{{ $product->name }}</div>
                            <div class="rounded-lg border border-tr-border bg-tr-sunken h-[8px] rounded-[6px] mt-[5px] overflow-hidden">
                                <div class="h-full [background:var(--tr-gold)] rounded-[6px]" style="width:{{ round(((int) $product->total_sales / $topMax) * 100) }}%;"></div>
                            </div>
                        </div>
                        <div class="tr-num text-right font-bold">{{ number_format((int) $product->total_sales) }} ชิ้น</div>
                    </a>
                @endforeach
            </div>
        </div>
    @endif
</div>
@endsection
