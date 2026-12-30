{{-- รายงาน E-commerce: ยอดขาย สินค้า คำสั่งซื้อ --}}
@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'รายงาน E-commerce')

@section('content')
@include('admin.unified-reports._head', ['title' => 'รายงาน E-commerce', 'icon' => 'fa-cart-shopping', 'sub' => 'ยอดขาย สินค้า และคำสั่งซื้อ', 'type' => 'ecommerce'])

@php
    $s = $report['summary'] ?? [];
    // สินค้า/หมวดมาจาก DB::table() จึงเป็น stdClass — อ่านด้วย data_get() เท่านั้น
    $products = collect($report['top_products'] ?? []);
    $categories = collect($report['sales_by_category'] ?? []);
    $statusLabels = ['pending' => 'รอดำเนินการ', 'processing' => 'กำลังดำเนินการ', 'confirmed' => 'ยืนยันแล้ว', 'paid' => 'ชำระแล้ว', 'shipped' => 'จัดส่งแล้ว', 'delivered' => 'ส่งถึงแล้ว', 'completed' => 'สำเร็จ', 'cancelled' => 'ยกเลิก', 'refunded' => 'คืนเงิน', 'failed' => 'ไม่สำเร็จ'];
@endphp

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'คำสั่งซื้อทั้งหมด', 'value' => number_format($s['total_orders'] ?? 0), 'icon' => 'fa-bag-shopping'],
        ['label' => 'จ่ายเงินแล้ว', 'value' => number_format($s['paid_orders'] ?? 0), 'icon' => 'fa-circle-check', 'tone' => 'success', 'note' => 'นับตามวันที่จ่าย'],
        ['label' => 'ยอดขาย', 'value' => '฿'.number_format($s['total_revenue'] ?? 0, 2), 'icon' => 'fa-baht-sign', 'note' => ($s['refunded'] ?? 0) > 0 ? 'หักเงินคืน ฿'.number_format($s['refunded'], 2).' แล้ว' : 'เฉพาะที่จ่ายแล้ว'],
        ['label' => 'เฉลี่ยต่อออเดอร์ที่จ่าย', 'value' => '฿'.number_format($s['average_order_value'] ?? 0, 2), 'icon' => 'fa-calculator', 'tone' => 'info'],
    ]" />

    <div class="tr-report">
        @include('admin.unified-reports._chart', ['title' => 'ยอดขายตามหมวดหมู่', 'icon' => 'fa-tags', 'cfg' => [
            'type' => 'bar', 'money' => true, 'horizontal' => true,
            'labels' => $categories->map(fn ($c) => data_get($c, 'name') ?? '—')->all(),
            'series' => [['label' => 'ยอดขาย', 'data' => $categories->map(fn ($c) => data_get($c, 'total_revenue', 0))->all(), 'color' => '--tr-chart']],
        ]])

        <x-royal.card title="สถานะคำสั่งซื้อ" icon="fa-list-check" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>สถานะ</th><th class="num">รายการ</th></tr></thead>
                    <tbody>
                        @forelse(($report['order_status_distribution'] ?? []) as $row)
                            <tr>
                                <td data-label="สถานะ">{{ $statusLabels[data_get($row, 'status')] ?? data_get($row, 'status', '—') }}</td>
                                <td data-label="รายการ" class="num">{{ number_format(data_get($row, 'count', 0)) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="full"><x-royal.empty /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-royal.card>
    </div>

    <div class="grid gap-4 md:gap-5">
        <x-royal.card title="สินค้าขายดี" icon="fa-ranking-star" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>#</th><th>สินค้า</th><th class="num">ขายได้</th><th class="num">ยอดขาย</th></tr></thead>
                    <tbody>
                        @forelse($products as $i => $product)
                            <tr>
                                <td data-label="#">{{ $i + 1 }}</td>
                                <td data-label="สินค้า">{{ data_get($product, 'name') ?? '—' }}</td>
                                <td data-label="ขายได้" class="num">{{ number_format(data_get($product, 'total_sold', 0)) }}</td>
                                <td data-label="ยอดขาย" class="num">฿{{ number_format(data_get($product, 'total_revenue', 0), 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="full"><x-royal.empty /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-royal.card>

    </div>

</div>
@endsection
