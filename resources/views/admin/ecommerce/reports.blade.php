{{-- รายงานยอดขายร้านค้าออนไลน์: ขายได้เท่าไร อะไรขายดี ลูกค้าเก่ากลับมาไหม (ข้อมูลจาก SalesBySource และ EcommerceAnalytics) --}}
@extends('layouts.admin-royal')

@section('title', 'รายงานยอดขายร้านค้าออนไลน์')

@section('content')
@php
    $baht = fn ($v) => ($v < 0 ? '-' : '').'฿'.number_format(abs($v));
    $statusLabels = [
        'pending' => 'ยังไม่จ่าย', 'paid' => 'จ่ายแล้ว รอเตรียม', 'processing' => 'กำลังเตรียม', 'shipped' => 'ส่งแล้ว',
        'delivered' => 'ถึงแล้ว รอกดรับ', 'completed' => 'สำเร็จ', 'cancelled' => 'ยกเลิก', 'refunded' => 'คืนเงิน',
    ];
    $best = max(1, (int) $topProducts->max('quantity'));
    $allPlaced = max(1, array_sum($placed));
@endphp
<x-royal.page-header title="รายงานยอดขาย" icon="fa-chart-column" sub="ร้านค้าออนไลน์ทุกร้าน">
    <a href="{{ route('admin.unified-reports.export', ['type' => 'ecommerce'] + $period->query()) }}" class="tr-btn"><i class="fas fa-file-excel" aria-hidden="true"></i> Excel</a>
    <a href="{{ route('admin.unified-reports.export-csv', ['type' => 'ecommerce'] + $period->query()) }}" class="tr-btn"><i class="fas fa-file-csv" aria-hidden="true"></i> CSV</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-analytics.period :period="$period" />

    <div class="an-kpis is-five">
        @foreach($metrics as $metric)
            <x-analytics.kpi :metric="$metric" :hero="$loop->first" />
        @endforeach
    </div>

    @if($now && $before)
        <x-royal.card title="แนวโน้ม" icon="fa-chart-line">
            <x-analytics.line-chart :open="$period->isOpen()" title="แนวโน้มยอดขายร้านค้าออนไลน์" :labels="array_values($period->buckets())" :previous-labels="array_values($period->buckets(true))" :series="[
                'net' => ['label' => 'ยอดขาย', 'unit' => 'baht', 'now' => array_column($now['buckets'], 'net'), 'before' => array_column($before['buckets'], 'net')],
                'orders' => ['label' => 'ออเดอร์', 'unit' => 'count', 'now' => array_column($now['buckets'], 'orders'), 'before' => array_column($before['buckets'], 'orders')],
            ]" />
        </x-royal.card>
    @endif

    <div class="grid xl:grid-cols-2 gap-4 md:gap-5 items-start">
        <x-royal.card title="สินค้าขายดี" icon="fa-fire" hint="ค่าสินค้าหลังหักที่คืน ไม่รวมค่าส่ง" flush>
            <x-slot:actions><a class="tr-link" href="{{ route('admin.ecommerce.products.index', ['sort_by' => 'sales_count']) }}">ดูสินค้า</a></x-slot:actions>
            @if($topProducts->isEmpty())
                <x-royal.empty title="ยังไม่มีสินค้าที่ขายได้ในช่วงเวลานี้" icon="fa-box-open" />
            @else
                <x-analytics.bars :items="$topProducts->map(fn ($p) => [
                    'label' => $p->name, 'value' => number_format($p->quantity).' ชิ้น', 'share' => $p->quantity / $best * 100,
                    'href' => $p->product_id ? route('admin.ecommerce.products.show', $p->product_id) : null, 'left' => $baht($p->net),
                ])->all()" />
            @endif
        </x-royal.card>

        <div class="space-y-4 md:space-y-5">
            <x-royal.card title="หมวดหมู่ที่ทำเงิน" icon="fa-tags" flush>
                @if($categories->isEmpty())
                    <x-royal.empty title="ยังไม่มียอดขายในช่วงเวลานี้" icon="fa-tags" />
                @else
                    <x-analytics.bars :items="$categories->take(8)->map(fn ($c) => ['label' => $c->name, 'value' => $baht($c->net), 'share' => $c->share, 'href' => null, 'left' => number_format($c->share, 1).'% ของทั้งหมด', 'right' => number_format($c->quantity).' ชิ้น'])->all()" />
                @endif
            </x-royal.card>

            <x-royal.card title="ลูกค้า" icon="fa-users">
                <dl class="tr-dl">
                    <div><dt>ซื้อครั้งแรก</dt><dd class="tr-num">{{ number_format($customers['new']) }} คน</dd></div>
                    <div><dt>เคยซื้อก่อนช่วงนี้แล้วกลับมา</dt><dd class="tr-num">{{ number_format($customers['returning']) }} คน{{ $customers['returning_rate'] === null ? '' : ' ('.number_format($customers['returning_rate'], 0).'%)' }}</dd></div>
                    <div><dt>ซื้อมากกว่าหนึ่งครั้งในช่วงนี้</dt><dd class="tr-num">{{ number_format($customers['twice']) }} คน</dd></div>
                </dl>
            </x-royal.card>
        </div>
    </div>

    <div class="grid xl:grid-cols-2 gap-4 md:gap-5 items-start">
        <x-royal.card title="ออเดอร์ที่สั่งเข้ามา" icon="fa-list-check" hint="นับตามวันที่สั่ง ดูสถานะตอนนี้" flush>
            @if($placed === [])
                <x-royal.empty title="ยังไม่มีออเดอร์ในช่วงเวลานี้" icon="fa-receipt" />
            @else
                <x-analytics.bars :items="collect($placed)->map(fn ($n, $status) => [
                    'label' => $statusLabels[$status] ?? $status, 'value' => number_format($n), 'share' => $n / $allPlaced * 100, 'href' => route('admin.ecommerce.orders.index', ['status' => $status]),
                ])->values()->all()" />
            @endif
        </x-royal.card>

        <x-royal.card title="เงินที่แบ่งจากออเดอร์" icon="fa-scale-balanced" hint="ตามวันที่ลงสมุดเงิน">
            <dl class="tr-dl">
                @foreach(['gp' => 'ค่า GP ของไทยพร้อม', 'official_shop' => 'ขายของร้านทางการ', 'referral_pool' => 'กองทุนผู้แนะนำ', 'vat' => 'VAT ที่เก็บแทน', 'seller_escrow' => 'พักไว้ให้ผู้ขาย'] as $key => $label)
                    <div><dt>{{ $label }}</dt><dd class="tr-num">{{ $baht($moneySplit[$key]) }}</dd></div>
                @endforeach
            </dl>
            <p class="tr-hint mt-2">ยังไม่หักรายการที่คืนเงินภายหลัง รายได้สุทธิของไทยพร้อมดูได้ที่<a class="tr-link" href="{{ route('admin.unified-reports.executive', $period->query()) }}">หน้าภาพรวม</a></p>
        </x-royal.card>
    </div>
</div>
@endsection
