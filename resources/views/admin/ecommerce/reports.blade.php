@extends('layouts.admin-royal')

@section('title', 'รายงานยอดขายอีคอมเมิร์ซ')

@php
    $c = [
        'ok' => 'var(--tr-success)',
        'bad' => 'var(--tr-danger)',
        'warn' => 'var(--tr-warning)',
        'info' => 'var(--tr-info)',
        'violet' => 'var(--tr-gold-ink)',
        'teal' => 'var(--tr-chart)',
        'mute' => 'var(--ink2)',
    ];
    $th = 'padding:11px 14px; text-align:left; font-size:11px; font-weight:700; color:var(--ink2); letter-spacing:.3px; white-space:nowrap;';
    $td = 'padding:11px 14px; font-size:13px; color:var(--ink); vertical-align:middle;';
    $lbl = 'display:block; font-size:12px; color:var(--ink2); font-weight:600; margin-bottom:6px;';
    $money = fn ($v, $d = 0) => '฿' . number_format((float) $v, $d);

    $periodLabels = [
        'today' => 'วันนี้', 'yesterday' => 'เมื่อวาน', 'week' => '7 วัน',
        'month' => '30 วัน', 'quarter' => '3 เดือน', 'year' => '1 ปี',
    ];
    $customRange = request()->filled('date_from') && request()->filled('date_to');

    // กราฟยอดขายรายวัน (CSS bars) — ช่วงยาวมากจะบีบแท่งให้แคบลงเอง
    $salesRows = collect($salesReport ?? [])->values();
    $salesMax = (float) ($salesRows->max('revenue') ?: 0);

    $statusColorMap = [
        'yellow' => $c['warn'], 'blue' => $c['info'], 'indigo' => $c['violet'], 'teal' => $c['teal'],
        'green' => $c['ok'], 'red' => $c['bad'], 'gray' => $c['mute'],
    ];
    $statusTotal = (int) collect($orderStatusDistribution ?? [])->sum('count');

    $retention = ($customerStats['total_customers'] ?? 0) > 0
        ? round((($customerStats['returning_customers'] ?? 0) / $customerStats['total_customers']) * 100, 1)
        : 0;
    $moneySplit = $moneySplit ?? null;
    $growth = function ($v) use ($c) {
        $v = (float) $v;
        if ($v == 0.0) {
            return '<span class="text-tr-muted">คงที่</span>';
        }
        $color = $v > 0 ? $c['ok'] : $c['bad'];
        $arrow = $v > 0 ? '▲' : '▼';

        return '<span class="font-bold" style="color:'.$color.'">'.$arrow.' '.number_format(abs($v), 1).'%</span>';
    };
@endphp

@section('content')
<x-royal.page-header title="รายงานยอดขาย" icon="fa-chart-column" :sub="'ช่วง '.(\Illuminate\Support\Carbon::parse($dateFrom)->format('d/m/Y')).' – '.(\Illuminate\Support\Carbon::parse($dateTo)->format('d/m/Y'))">
        <a href="{{ route('admin.unified-reports.export', ['type' => 'ecommerce', 'period' => 'custom', 'start_date' => $dateFrom, 'end_date' => $dateTo]) }}" class="tr-btn"><i class="fas fa-file-pdf" aria-hidden="true"></i> ส่งออก</a>
            <a href="{{ route('admin.unified-reports.export-csv', ['type' => 'ecommerce', 'period' => 'custom', 'start_date' => $dateFrom, 'end_date' => $dateTo]) }}" class="tr-btn"><i class="fas fa-file-csv" aria-hidden="true"></i> CSV</a>
    </x-royal.page-header>

<div class="space-y-4 md:space-y-5">

    {{-- ===== เลือกช่วงเวลา ===== --}}
    <div class="tr-card ![padding:16px_18px] flex !flex-wrap !gap-[14px] !items-end !justify-between">
        <nav class="tr-tabs" aria-label="ช่วงเวลา">
            @foreach($periodLabels as $key => $label)
                @php $activePeriod = ! $customRange && ($period ?? 'month') === $key; @endphp
                <a href="{{ route('admin.ecommerce.reports', ['period' => $key]) }}" class="tr-tab" @if($activePeriod) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <form class="flex gap-[10px] flex-wrap items-end" method="GET" action="{{ route('admin.ecommerce.reports') }}">
            <div>
                <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ตั้งแต่</label>
                <input type="date" name="date_from" value="{{ $customRange ? request('date_from') : $dateFrom }}" class="tr-input" required>
            </div>
            <div>
                <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ถึง</label>
                <input type="date" name="date_to" value="{{ $customRange ? request('date_to') : $dateTo }}" class="tr-input" required>
            </div>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-calendar-check"></i> ดูช่วงนี้</button>
        </form>
    </div>

    {{-- ===== สรุป ===== --}}
    <div class="tr-card tr-stats">
        @foreach([
            ['fa-sack-dollar', 'ยอดขาย (ชำระแล้ว)', $money($summary['total_revenue'] ?? 0), $growth($summary['revenue_growth'] ?? 0), 'เทียบช่วงก่อน'],
            ['fa-receipt', 'คำสั่งซื้อ', number_format($summary['total_orders'] ?? 0), $growth($summary['orders_growth'] ?? 0), '· สำเร็จ '.number_format($summary['completed_orders'] ?? 0).' · ยกเลิก '.number_format($summary['cancelled_orders'] ?? 0)],
            ['fa-basket-shopping', 'ยอดเฉลี่ยต่อออเดอร์', $money($summary['average_order_value'] ?? 0), '', 'รอดำเนินการ '.number_format($summary['pending_orders'] ?? 0).' ออเดอร์'],
            ['fa-boxes-stacked', 'ชิ้นที่ขายได้', number_format($summary['total_items_sold'] ?? 0), '', 'จากออเดอร์ที่ชำระแล้ว'],
        ] as [$icon, $label, $value, $trend, $note])
            <div class="tr-stat">
                <i class="fas {{ $icon }}" aria-hidden="true"></i>
                <span class="tr-stat-t">
                    <span class="tr-stat-l">{{ $label }}</span>
                    <span class="tr-stat-v"><b>{{ $value }}</b><span class="tr-hint">{!! $trend !!} {{ $note }}</span></span>
                </span>
            </div>
        @endforeach
    </div>

    {{-- ===== ส่วนแบ่งแพลตฟอร์มในช่วงนี้ ===== --}}
    @if($moneySplit)
        <div class="tr-card p-5">
            <div class="text-base font-semibold mb-[4px]"><i class="fas fa-scale-balanced [color:var(--accent1)]"></i> การแบ่งเงินในช่วงนี้</div>
            <div class="text-[12px] text-tr-muted mb-[12px]">GP เข้ากระเป๋าแพลตฟอร์ม · VAT เก็บแทนร้านที่จด VAT · ค่าแนะนำเข้ากองทุนผู้แนะนำ · ส่วนผู้ขายพักไว้จนลูกค้าได้รับของ</div>
            <div class="grid [grid-template-columns:repeat(auto-fit,minmax(150px,1fr))] gap-[12px]">
                @foreach([
                    ['ค่า GP แพลตฟอร์ม', $moneySplit['gp'], $c['info']],
                    ['VAT', $moneySplit['vat'], $c['violet']],
                    ['กองทุนผู้แนะนำ', $moneySplit['referral_pool'], $c['warn']],
                    ['พักเงินให้ผู้ขาย', $moneySplit['seller_escrow'], $c['ok']],
                    ['รายได้ร้านทางการ', $moneySplit['official_shop'], $c['mute']],
                ] as [$label, $value, $color])
                    <div class="rounded-lg border border-tr-border bg-tr-sunken [padding:12px_14px]">
                        <div class="text-xs text-tr-muted font-semibold">{{ $label }}</div>
                        <div class="tr-num text-[18px] font-extrabold mt-[2px]" style="color:{{ $color }};">{{ $money($value, 2) }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- ===== กราฟยอดขายรายวัน ===== --}}
    <div class="tr-card p-5">
        <div class="flex justify-between gap-[10px] flex-wrap mb-[14px]">
            <div class="text-base font-semibold"><i class="fas fa-chart-column [color:var(--accent1)]"></i> แนวโน้มยอดขายรายวัน</div>
            <span class="tr-pill tr-num">{{ $salesRows->count() }} วันที่มียอดขาย</span>
        </div>
        @if($salesMax > 0)
            <div class="overflow-x-auto">
                <div class="tp-bars h-[200px] gap-[6px]" style="min-width:{{ max(320, $salesRows->count() * 30) }}px;">
                    @foreach($salesRows as $i => $r)
                        @php $h = max(3, round(((float) $r->revenue / $salesMax) * 100)); @endphp
                        <div class="col" title="{{ \Illuminate\Support\Carbon::parse($r->date)->format('d/m/Y') }} · {{ $money($r->revenue) }} · {{ number_format((int) $r->orders) }} ออเดอร์">
                            <div class="stack"><i class="bar a w-[70%]" style="height:{{ $h }}%; animation-delay:{{ min($i * 25, 800) }}ms;"></i></div>
                            <span class="lbl">{{ \Illuminate\Support\Carbon::parse($r->date)->format('d/m') }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @else
            <div class="text-center text-tr-muted [padding:40px_0] text-[13px]">ไม่มียอดขายที่ชำระแล้วในช่วงนี้</div>
        @endif
    </div>

    <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr))] gap-[16px]">
        {{-- สถานะออเดอร์ --}}
        <div class="tr-card p-5">
            <div class="text-base font-semibold mb-[12px]"><i class="fas fa-list-check [color:var(--accent1)]"></i> สถานะคำสั่งซื้อ</div>
            @forelse($orderStatusDistribution as $row)
                @php $pct = $statusTotal > 0 ? round($row->count / $statusTotal * 100, 1) : 0; $col = $statusColorMap[$row->color] ?? $c['mute']; @endphp
                <div class="mb-[10px]">
                    <div class="flex justify-between text-[13px]">
                        <span><i class="fas fa-circle text-xs" style="color:{{ $col }};"></i> {{ $row->label }}</span>
                        <span class="tr-num"><strong>{{ number_format($row->count) }}</strong> <span class="text-tr-muted">({{ $pct }}%)</span></span>
                    </div>
                    <div class="rounded-lg border border-tr-border bg-tr-sunken h-[8px] rounded-[6px] mt-[5px] overflow-hidden">
                        <div class="h-full rounded-[6px]" style="width:{{ $pct }}%; background:{{ $col }};"></div>
                    </div>
                </div>
            @empty
                <div class="text-[13px] text-tr-muted">ไม่มีคำสั่งซื้อในช่วงนี้</div>
            @endforelse
        </div>

        {{-- ลูกค้า --}}
        <div class="tr-card p-5">
            <div class="text-base font-semibold mb-[12px]"><i class="fas fa-users [color:var(--accent1)]"></i> ลูกค้า</div>
            <div class="grid [grid-template-columns:repeat(3,minmax(0,1fr))] gap-[10px]">
                @foreach([
                    ['ลูกค้าทั้งหมด', $customerStats['total_customers'] ?? 0],
                    ['ลูกค้าซื้อซ้ำ', $customerStats['returning_customers'] ?? 0],
                    ['ลูกค้าใหม่', $customerStats['new_customers'] ?? 0],
                ] as [$label, $value])
                    <div class="rounded-lg border border-tr-border bg-tr-sunken p-[10px] text-center">
                        <div class="tr-num text-[20px] font-extrabold">{{ number_format($value) }}</div>
                        <div class="text-xs text-tr-muted">{{ $label }}</div>
                    </div>
                @endforeach
            </div>
            <div class="mt-[14px]">
                <div class="flex justify-between text-[13px]"><span>อัตราซื้อซ้ำ</span><span class="tr-num font-extrabold">{{ $retention }}%</span></div>
                <div class="rounded-lg border border-tr-border bg-tr-sunken h-[10px] rounded-[6px] mt-[6px] overflow-hidden">
                    <div class="h-full [background:var(--tr-gold)] rounded-[6px]" style="width:{{ min(100, $retention) }}%;"></div>
                </div>
            </div>
        </div>
    </div>

    <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,360px),1fr))] gap-[16px]">
        {{-- สินค้าขายดี --}}
        <div class="tr-card !p-0 !overflow-hidden">
            <div class="[padding:14px_18px] flex justify-between items-center [box-shadow:var(--inset-sm)]">
                <div class="text-base font-semibold">สินค้าขายดี 10 อันดับ</div>
                <a class="text-[12.5px] [color:var(--deep1)]" href="{{ route('admin.ecommerce.products.index', ['sort_by' => 'sales_count']) }}">ดูสินค้า →</a>
            </div>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>#</th><th>สินค้า</th><th class="num">ขาย</th><th class="num">ยอดขาย</th></tr></thead>
                    <tbody>
                        @forelse($topProducts->where('total_sales', '>', 0) as $i => $product)
                            <tr class="[border-top:1px_solid_color-mix(in_srgb,var(--ink2)_12%,transparent)]">
                                <td class="w-[34px]" data-label="#">{{ $loop->iteration }}</td>
                                <td data-label="สินค้า"><a class="text-tr-ink no-underline block max-w-[220px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap" href="{{ route('admin.ecommerce.products.show', $product) }}">{{ $product->name }}</a></td>
                                <td data-label="ขาย" class="num">{{ number_format((int) $product->total_sales) }}</td>
                                <td data-label="ยอดขาย" class="num font-bold">{{ $money($product->total_revenue) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="full"><x-royal.empty title="ยังไม่มีสินค้าที่ขายได้ในช่วงนี้" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- หมวดหมู่ --}}
        <div class="tr-card p-5">
            <div class="text-base font-semibold mb-[12px]"><i class="fas fa-tags [color:var(--accent1)]"></i> ยอดขายตามหมวดหมู่</div>
            @php $catRows = collect($categoryPerformance ?? [])->where('total_revenue', '>', 0)->take(10); @endphp
            @forelse($catRows as $cat)
                <div class="mb-[10px]">
                    <div class="flex justify-between gap-[8px] text-[13px]">
                        <span class="overflow-hidden [text-overflow:ellipsis] whitespace-nowrap">{{ $cat->name }}</span>
                        <span class="tr-num whitespace-nowrap"><strong>{{ $money($cat->total_revenue) }}</strong> <span class="text-tr-muted">{{ $cat->percentage }}%</span></span>
                    </div>
                    <div class="rounded-lg border border-tr-border bg-tr-sunken h-[8px] rounded-[6px] mt-[5px] overflow-hidden">
                        <div class="h-full [background:var(--tr-gold)] rounded-[6px]" style="width:{{ min(100, (float) $cat->percentage) }}%;"></div>
                    </div>
                </div>
            @empty
                <div class="text-[13px] text-tr-muted">ยังไม่มียอดขายตามหมวดหมู่ในช่วงนี้</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
