@extends('layouts.admin-royal')

@section('title', 'รายงาน TPIX')

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: รายงาน TPIX
     ข้อมูลจาก Admin\TpixPayAdminController@reports → TpixPayReportService::report() (แคช 60 วินาที)
       $report = [kpi, daily, price, statuses, top_payers, action_items, generated_at], $exportFrom, $exportTo
     ════════════════════════════════════════════════════════════ --}}
@php
    $k = $report['kpi'];
    $tpx = fn ($v, $d = 2) => \App\Services\TpixPay\TpixAmount::display((string) $v, $d);
    $statusNames = [
        'pending' => 'รอโอน', 'confirming' => 'รอยืนยันบนเชน', 'paid' => 'ชำระแล้ว', 'credited_wallet' => 'เติมเข้ากระเป๋า',
        'late' => 'โอนหลังหมดเวลา', 'expired' => 'หมดเวลา', 'cancelled' => 'ยกเลิก', 'failed' => 'ไม่ผ่าน',
    ];
    $hasPrice = count($report['price']['labels']) > 0;
    $hasDaily = array_sum($report['daily']['count']) > 0;
    $chartPayload = ['daily' => $report['daily'], 'price' => $report['price'], 'statuses' => $report['statuses'], 'statusNames' => $statusNames];
@endphp

<x-royal.page-header title="รายงาน TPIX" icon="fa-chart-column" :back="route('admin.tpix-pay.index')"
    :sub="'TPIX Chain '.config('tpix_pay.chain_id').' · อัปเดต '.\Illuminate\Support\Carbon::parse($report['generated_at'])->format('d/m/Y H:i:s').' · ตัวเลขแคชไว้ 1 นาที'">
    <a href="{{ route('admin.tpix-pay.index') }}" class="tr-btn"><i class="fas fa-list" aria-hidden="true"></i> รายการชำระ / ตั้งค่า</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">

    {{-- ── ตัวเลขสรุป ── --}}
    <x-royal.stats :items="[
        ['label' => 'รับแล้ววันนี้', 'value' => '฿'.number_format($k['today']['thb'], 2), 'icon' => 'fa-calendar-day', 'tone' => 'success', 'note' => $tpx($k['today']['tpix']).' TPIX · '.number_format($k['today']['count']).' รายการ'],
        ['label' => 'รับแล้ว 7 วัน', 'value' => '฿'.number_format($k['d7']['thb'], 2), 'icon' => 'fa-calendar-week', 'tone' => 'success', 'note' => $tpx($k['d7']['tpix']).' TPIX · '.number_format($k['d7']['count']).' รายการ'],
        ['label' => 'อัตราแปลง (30 วัน)', 'value' => $k['conversion_pct'] === null ? '—' : number_format($k['conversion_pct'], 1).'%', 'icon' => 'fa-percent', 'note' => 'ได้รับเงิน '.number_format($k['quotes_settled']).' จาก '.number_format($k['quotes_issued']).' ใบที่ออก'],
        ['label' => 'รอแอดมินอนุมัติ', 'value' => number_format($k['review_count']), 'icon' => 'fa-user-check', 'tone' => $k['review_count'] > 0 ? 'warning' : null, 'note' => 'เหรียญเข้าแล้วแต่ติดเพดาน → ตรวจในรายการ', 'href' => route('admin.tpix-pay.index', ['status' => 'late'])],
    ]" />

    <div class="tr-report">
    {{-- ── ยอดรับรายวัน ── --}}
    <x-royal.card title="ยอดรับรายวัน 30 วัน" hint="(แยกตามประเภท)" icon="fa-chart-column">
        <x-slot:actions>
            <div class="flex gap-1" role="group" aria-label="หน่วยของกราฟ">
                <button type="button" class="tr-btn tr-btn-sm tr-btn-primary" data-unit="thb" aria-pressed="true">บาท</button>
                <button type="button" class="tr-btn tr-btn-sm" data-unit="tpix" aria-pressed="false">TPIX</button>
            </div>
        </x-slot:actions>
        <p class="tr-hero"><span>รับแล้ว 30 วัน · {{ $tpx($k['d30']['tpix']) }} TPIX · {{ number_format($k['d30']['count']) }} รายการ</span><b data-kpi="thb30">฿{{ number_format($k['d30']['thb'], 2) }}</b></p>
        @if($hasDaily)
            <div class="relative h-60 sm:h-72"><canvas id="trpDaily" role="img" aria-label="กราฟยอดรับรายวัน"></canvas></div>
        @else
            <x-royal.empty icon="fa-chart-column" title="ยังไม่มีรายการที่ได้รับเงินใน 30 วัน" />
        @endif
    </x-royal.card>

    {{-- ── สรุปยอด ── --}}
    <x-royal.card title="สรุปยอด" icon="fa-coins" flush>
        <ul class="tr-list">
            <li><div><i class="fas fa-divide" aria-hidden="true"></i><span>ยอดเฉลี่ยต่อรายการ (30 วัน)<small class="block tr-hint">จากรายการที่ได้รับเงินแล้ว</small></span><b>฿{{ number_format($k['avg_ticket_thb'], 2) }}</b></div></li>
            <li><div><i class="fas fa-file-invoice" aria-hidden="true"></i><span>ใบเสนอยอดที่ยังเปิด<small class="block tr-hint">รอโอน / รอยืนยันบนเชน (ยังไม่หมดเวลา)</small></span><b>{{ number_format($k['open_count']) }}</b></div></li>
            <li><a href="{{ route('admin.tpix-pay.index', ['status' => 'credited_wallet']) }}"><i class="fas fa-wallet" aria-hidden="true"></i><span>ได้เหรียญแต่เติมเข้ากระเป๋าแทน (30 วัน)<small class="block tr-hint">{{ $tpx($k['credited_wallet']['tpix']) }} TPIX · {{ number_format($k['credited_wallet']['count']) }} รายการ</small></span><b>฿{{ number_format($k['credited_wallet']['thb'], 2) }}</b><i class="fas fa-chevron-right" aria-hidden="true"></i></a></li>
        </ul>
    </x-royal.card>
    </div>

    <div class="grid xl:grid-cols-2 gap-4 md:gap-5">
        {{-- ── ราคา (บาทกับ USD แยกคนละกราฟ แกนเดียว) ── --}}
        <x-royal.card title="ราคา TPIX 7 วัน" :hint="'· เส้นประ = ค่าเฉลี่ย '.\App\Services\TpixPay\TpixPayReportService::TWAP_MINUTES.' นาที'" icon="fa-chart-line">
            @if($hasPrice)
                <div class="relative h-60 sm:h-72"><canvas id="trpPrice" role="img" aria-label="กราฟราคา TPIX (บาท)"></canvas></div>
                <div class="relative h-40 mt-4"><canvas id="trpPriceUsd" role="img" aria-label="กราฟราคา TPIX (USD)"></canvas></div>
            @else
                <x-royal.empty icon="fa-chart-line" title="ยังไม่มีข้อมูลราคาย้อนหลัง (ตัวสแกนบันทึกราคานาทีละครั้ง)" />
            @endif
        </x-royal.card>

        {{-- ── สภาพคล่อง ── --}}
        <x-royal.card title="สภาพคล่องพูล DEX 7 วัน" icon="fa-water">
            @if($hasPrice)
                <div class="relative h-52"><canvas id="trpPool" role="img" aria-label="กราฟสภาพคล่องพูล (USDT)"></canvas></div>
                <div class="relative h-52 mt-4"><canvas id="trpPoolTpix" role="img" aria-label="กราฟสภาพคล่องพูล (TPIX)"></canvas></div>
            @else
                <x-royal.empty icon="fa-water" title="ยังไม่มีข้อมูลสภาพคล่องย้อนหลัง" />
            @endif
        </x-royal.card>
    </div>

    <div class="grid xl:grid-cols-2 gap-4 md:gap-5">
        {{-- ── สถานะ ── --}}
        <x-royal.card title="สถานะใบเสนอยอด" hint="(ออกใน 30 วัน)" icon="fa-chart-pie">
            @if(count($report['statuses']) > 0)
                <div class="relative h-60"><canvas id="trpStatus" role="img" aria-label="กราฟสัดส่วนสถานะ"></canvas></div>
            @else
                <x-royal.empty icon="fa-chart-pie" title="ยังไม่มีใบเสนอยอดใน 30 วัน" />
            @endif
        </x-royal.card>

        {{-- ── ส่งออก CSV ── --}}
        <x-royal.card title="ส่งออกรายการชำระ (CSV)" icon="fa-file-csv">
            <form method="GET" action="{{ route('admin.tpix-pay.export') }}" class="space-y-3">
                <p class="tr-hint m-0">ตามวันที่ออกใบ · เปิดใน Excel ได้ภาษาไทย · ครั้งละไม่เกิน 366 วัน</p>
                <div class="grid sm:grid-cols-3 gap-3">
                    <div>
                        <label class="tr-label" for="trp-from">ตั้งแต่วันที่</label>
                        <input id="trp-from" type="date" name="from" required value="{{ old('from', $exportFrom) }}" class="tr-input">
                        @error('from')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="trp-to">ถึงวันที่</label>
                        <input id="trp-to" type="date" name="to" required value="{{ old('to', $exportTo) }}" class="tr-input">
                        @error('to')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="trp-status">สถานะ</label>
                        <select id="trp-status" name="status" class="tr-select">
                            <option value="">ทุกสถานะ</option>
                            <option value="settled">ได้รับเงินแล้วทั้งหมด</option>
                            @foreach($statusNames as $val => $name)
                                <option value="{{ $val }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div><button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-download" aria-hidden="true"></i> ดาวน์โหลด CSV</button></div>
            </form>
        </x-royal.card>
    </div>

    {{-- ── ผู้จ่ายสูงสุด ── --}}
    <x-royal.card title="ผู้จ่ายสูงสุด 30 วัน" hint="(ตามมูลค่าบาท)" icon="fa-trophy" flush>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr><th>#</th><th>ผู้ใช้</th><th class="num">รายการ</th><th class="num">บาท</th><th class="num">TPIX</th><th>จ่ายล่าสุด</th></tr>
                </thead>
                <tbody>
                    @forelse($report['top_payers'] as $i => $row)
                        <tr>
                            <td data-label="อันดับ" class="tr-num"><b>{{ $i + 1 }}</b></td>
                            <td data-label="ผู้ใช้"><span class="block">{{ $row['name'] }}<span class="sub">#{{ $row['user_id'] }}{{ $row['email'] ? ' · '.$row['email'] : '' }}</span></span></td>
                            <td data-label="รายการ" class="num">{{ number_format($row['count']) }}</td>
                            <td data-label="บาท" class="num"><b>฿{{ number_format($row['thb'], 2) }}</b></td>
                            <td data-label="TPIX" class="num">{{ $tpx($row['tpix'], 4) }}</td>
                            <td data-label="จ่ายล่าสุด" class="whitespace-nowrap">{{ $row['last_paid'] ? \Illuminate\Support\Carbon::parse($row['last_paid'])->format('d/m/Y H:i') : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="full"><x-royal.empty icon="fa-trophy" title="ยังไม่มีผู้จ่ายใน 30 วัน" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-royal.card>

    {{-- ── รายการรอจัดการ ── --}}
    <x-royal.card title="รายการที่ต้องจัดการ" hint="· โอนหลังหมดเวลา / ค้างยืนยันบนเชนเกิน 10 นาที" icon="fa-clipboard-list" flush>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr><th>รายการ</th><th>ผู้ใช้</th><th class="num">บาท</th><th class="num">TPIX</th><th>สถานะ</th><th>อัปเดต</th><th class="act">ดำเนินการ</th></tr>
                </thead>
                <tbody>
                    @forelse($report['action_items'] as $item)
                        <tr>
                            <td data-label="รายการ"><b class="tr-num">{{ $item['reference'] }}</b></td>
                            <td data-label="ผู้ใช้"><span class="block">{{ $item['user_name'] ?? '—' }}<span class="sub">#{{ $item['user_id'] }}</span></span></td>
                            <td data-label="บาท" class="num">฿{{ number_format($item['amount_thb'], 2) }}</td>
                            <td data-label="TPIX" class="num">{{ $tpx($item['amount_tpix'], 8) }}</td>
                            <td data-label="สถานะ">
                                <span class="block">
                                    {{ $statusNames[$item['status']] ?? $item['status'] }}
                                    @if($item['needs_review'])<span class="block mt-1"><x-royal.status tone="warning" icon="fa-triangle-exclamation" label="รออนุมัติเติมเข้ากระเป๋า" /></span>@endif
                                </span>
                            </td>
                            <td data-label="อัปเดต" class="whitespace-nowrap">{{ $item['updated_at'] }}</td>
                            <td class="act"><a href="{{ route('admin.tpix-pay.index', ['status' => $item['status'], 'q' => $item['reference']]) }}" class="tr-btn tr-btn-sm"><i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i> เปิดในรายการ</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="full"><x-royal.empty icon="fa-circle-check" title="ไม่มีรายการค้าง" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-royal.card>
</div>

<script type="application/json" id="trpData">@json($chartPayload)</script>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
    // กราฟรายงาน TPIX — สีอ่านจากตัวแปร --tr-* และวาดใหม่เมื่อสลับสว่าง/มืด
    const el = document.getElementById('trpData');
    if (!el || typeof Chart === 'undefined') return;
    const D = JSON.parse(el.textContent);
    const charts = {};
    let unit = 'thb';

    const css = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();
    const fmt = (v, d) => Number(v).toLocaleString('th-TH', { maximumFractionDigits: d });
    const palette = () => ({
        ink: css('--tr-ink'), muted: css('--tr-muted'), line: css('--tr-line'), border: css('--tr-border'),
        surface: css('--tr-surface'), chart: css('--tr-chart'), gold: css('--tr-gold-line'),
    });
    const tooltipStyle = (c) => ({ backgroundColor: c.surface, titleColor: c.ink, bodyColor: c.ink, borderColor: c.border, borderWidth: 1 });

    function baseOpts(c) {
        return {
            responsive: true, maintainAspectRatio: false, animation: false,
            interaction: { mode: 'index', intersect: false },
            plugins: { legend: { labels: { color: c.ink, boxWidth: 12 } }, tooltip: tooltipStyle(c) },
            scales: {
                x: { ticks: { color: c.muted, maxRotation: 0, autoSkip: true, maxTicksLimit: 8 }, grid: { color: c.line } },
                y: { ticks: { color: c.muted }, grid: { color: c.line }, beginAtZero: true },
            },
        };
    }

    function dailyDatasets(c) {
        const src = D.daily[unit];
        const bar = { stack: 's', maxBarThickness: 38, borderSkipped: 'bottom' };
        const top = { topLeft: 4, topRight: 4 };
        return [
            // มุมโค้งเฉพาะยอดบนสุดของแท่งซ้อน
            { ...bar, label: 'คำสั่งซื้อ', data: src.order, backgroundColor: c.chart, borderRadius: (ctx) => Number(src.wallet_topup[ctx.dataIndex]) > 0 ? 0 : top },
            { ...bar, label: 'เติมเงินเข้ากระเป๋า', data: src.wallet_topup, backgroundColor: c.gold, borderRadius: top },
        ];
    }

    // กราฟเส้นแกนเดียว: title = หน่วยของแกน
    function lineChart(c, id, title, labels, datasets) {
        const canvas = document.getElementById(id);
        if (!canvas) return;
        const o = baseOpts(c);
        o.elements = { point: { radius: 0 } };
        o.scales.y = { beginAtZero: false, ticks: { color: c.muted }, grid: { color: c.line }, title: { display: true, text: title, color: c.muted } };
        charts[id] = new Chart(canvas, { type: 'line', data: { labels, datasets: datasets.map((d) => ({ borderWidth: 2, tension: .2, ...d })) }, options: o });
    }

    function render() {
        Object.keys(charts).forEach((key) => { charts[key].destroy(); delete charts[key]; });
        const c = palette();
        Chart.defaults.font.family = css('--tr-font');

        const daily = document.getElementById('trpDaily');
        if (daily) {
            const o = baseOpts(c);
            o.scales.x.stacked = true; o.scales.y.stacked = true;
            o.plugins.tooltip.callbacks = { label: (ctx) => ctx.dataset.label + ': ' + (unit === 'thb' ? '฿' + fmt(ctx.raw, 2) : fmt(ctx.raw, 4) + ' TPIX') };
            charts.daily = new Chart(daily, { type: 'bar', data: { labels: D.daily.labels, datasets: dailyDatasets(c) }, options: o });
        }

        const P = D.price;
        lineChart(c, 'trpPrice', 'บาท', P.labels, [
            { label: 'ราคา (บาท)', data: P.thb, borderColor: c.chart, backgroundColor: c.chart },
            { label: 'ค่าเฉลี่ย 30 นาที (บาท)', data: P.twap, borderColor: c.gold, backgroundColor: c.gold, borderDash: [5, 4] },
        ]);
        lineChart(c, 'trpPriceUsd', 'USD', P.labels, [{ label: 'ราคา (USD)', data: P.usd, borderColor: c.chart, backgroundColor: c.chart }]);
        lineChart(c, 'trpPool', 'USDT', P.labels, [{ label: 'USDT ในพูล', data: P.reserve_usdt, borderColor: c.chart, backgroundColor: c.chart }]);
        lineChart(c, 'trpPoolTpix', 'TPIX', P.labels, [{ label: 'TPIX ในพูล', data: P.reserve_tpix, borderColor: c.gold, backgroundColor: c.gold }]);

        const status = document.getElementById('trpStatus');
        if (status) {
            const colors = {
                pending: css('--tr-warning'), confirming: css('--tr-info'), paid: css('--tr-success'), credited_wallet: c.chart,
                late: c.gold, expired: css('--tr-field'), cancelled: c.border, failed: css('--tr-danger'),
            };
            const keys = Object.keys(D.statuses);
            charts.status = new Chart(status, { type: 'doughnut', data: {
                labels: keys.map((k) => D.statusNames[k] || k),
                datasets: [{ data: keys.map((k) => D.statuses[k]), backgroundColor: keys.map((k) => colors[k] || c.muted), borderColor: c.surface, borderWidth: 2 }],
            }, options: { responsive: true, maintainAspectRatio: false, animation: false, cutout: '62%',
                plugins: { legend: { position: 'right', labels: { color: c.ink, boxWidth: 12 } }, tooltip: tooltipStyle(c) } } });
        }
    }

    // สลับหน่วยกราฟรายวัน บาท ↔ TPIX
    const unitButtons = document.querySelectorAll('button[data-unit]');
    unitButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            unit = btn.dataset.unit;
            unitButtons.forEach((b) => {
                b.setAttribute('aria-pressed', String(b === btn));
                b.classList.toggle('tr-btn-primary', b === btn);
            });
            if (charts.daily) { charts.daily.data.datasets = dailyDatasets(palette()); charts.daily.update(); }
        });
    });

    render();

    // สลับโหมดมืด = class .dark บน <html> → วาดใหม่ให้สีอ่านได้ (หน่วงกันวาดถี่)
    let t = null;
    new MutationObserver(() => { clearTimeout(t); t = setTimeout(render, 120); })
        .observe(document.documentElement, { attributes: true, attributeFilter: ['class', 'style'] });
})();
</script>
@endpush
