@extends('layouts.seller-v4')

@section('title', 'อันดับสินค้า')

@section('content')
<div class="an-page">
    <x-seller-kit.header title="อันดับสินค้า" crumb="ร้านค้า · วิเคราะห์" subtitle="เรียงตามยอดขายที่ได้รับจริง หักที่คืนแล้ว รวมทั้งออนไลน์และขายหน้าร้าน" />

    @include('seller.analytics.partials.nav')

    <x-analytics.period :period="$period" />

    @if($products->isEmpty())
        <div class="tp-card an-card"><div class="an-empty"><i class="fas fa-box-open" aria-hidden="true"></i><strong>ยังไม่มียอดขายในช่วงนี้</strong><p>ลองเลือกช่วงเวลาที่ยาวขึ้น</p><a class="an-link" href="{{ route('seller.products.index') }}">ไปหน้าสินค้า</a></div></div>
    @else
        <div class="an-kpis is-trio" data-tour="shop.an-products.top">
            @foreach($products->take(3) as $p)
                <div class="an-kpi">
                    <span class="an-kpi-l">อันดับ {{ $loop->iteration }}</span>
                    <strong style="font-size:15px; line-height:1.45; color:var(--an-ink); overflow-wrap:anywhere;">{{ $p->name }}</strong>
                    <span class="an-kpi-v">฿{{ number_format($p->net) }}</span>
                    <x-analytics.delta :change="$p->change" :previous="$p->previous" />
                    <span class="an-kpi-n">{{ number_format($p->share, 0) }}% ของยอดร้าน</span>
                </div>
            @endforeach
        </div>

        <section class="tp-card an-card" aria-labelledby="an-products" data-tour="shop.an-products.table">
            <div class="an-card-h"><h2 id="an-products">ทุกสินค้าที่ขายได้</h2><p>"พอขายอีก" คิดจากความเร็วที่ขายได้ในช่วงที่เลือก</p></div>
            <table class="an-table is-cards">
                <thead><tr><th>สินค้า</th><th class="num">ยอดขาย</th><th>เทียบช่วงก่อน</th><th class="num">ขายได้</th><th class="num">ออเดอร์</th><th class="num">ของเหลือ</th><th>พอขายอีก</th></tr></thead>
                <tbody>
                    @foreach($products as $p)
                        <tr>
                            <td>@if($p->edit_id)<a href="{{ route('seller.products.edit', $p->edit_id) }}" style="color:inherit;">{{ $p->name }}</a>@else{{ $p->name }}@endif</td>
                            <td class="num" data-label="ยอดขาย">฿{{ number_format($p->net) }}</td>
                            <td data-label="เทียบช่วงก่อน"><x-analytics.delta :change="$p->change" :previous="$p->previous" /></td>
                            <td class="num" data-label="ขายได้">{{ number_format($p->quantity) }} ชิ้น</td>
                            <td class="num" data-label="ออเดอร์">{{ number_format($p->orders) }}</td>
                            <td class="num" data-label="ของเหลือ">{{ $p->stock === null ? 'ไม่นับ' : number_format($p->stock) }}</td>
                            <td data-label="พอขายอีก">@if($p->stock !== null && $p->stock <= 0)<span class="an-tag is-bad">หมดแล้ว</span>@elseif($p->days_left === null)-@elseif($p->days_left <= 7)<span class="an-tag is-warn">{{ max(1, $p->days_left) }} วัน</span>@else{{ $p->days_left > 365 ? 'เกิน 1 ปี' : number_format($p->days_left).' วัน' }}@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif

    @if($idle->isNotEmpty())
        <section class="tp-card an-card" id="idle" aria-labelledby="an-idle">
            <div class="an-card-h"><h2 id="an-idle">มีของแต่ไม่มีคนซื้อใน 60 วัน</h2><p>ลองเปลี่ยนรูป ลดราคา หรือจัดคู่กับตัวขายดี เรียงจากมูลค่าที่ค้างอยู่มากสุด</p></div>
            <table class="an-table is-cards is-tri">
                <thead><tr><th>สินค้า</th><th class="num">ราคา</th><th class="num">ของเหลือ</th><th class="num">มูลค่าที่ค้าง</th></tr></thead>
                <tbody>
                    @foreach($idle as $p)
                        <tr>
                            <td><a href="{{ route('seller.products.edit', $p->id) }}" style="color:inherit;">{{ $p->name }}</a></td>
                            <td class="num" data-label="ราคา">฿{{ number_format((float) $p->price) }}</td>
                            <td class="num" data-label="ของเหลือ">{{ number_format((int) $p->stock_quantity) }}</td>
                            <td class="num" data-label="มูลค่าที่ค้าง">฿{{ number_format((float) $p->price * (int) $p->stock_quantity) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif
</div>
@endsection
