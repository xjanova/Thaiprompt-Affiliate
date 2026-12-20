@extends('layouts.seller-v4')

@section('title', 'รายงานยอดขาย')

{{--
 | รายงานยอดขายของร้าน — ย้ายจากเปลือก Arrow X มาเปลือกร้านค้า (โนวา) 2026-12-18
 | ข้อมูลและการคำนวณเหมือนเดิมทุกตัว เปลี่ยนแค่หน้าตา (คลาส tp-* + ตัวแปรสีของธีม)
 --}}
@php
    $srPaidTotal = $salesData->sum(fn ($item) => $item->order->payment_status === 'paid' ? $item->seller_earning : 0);
    $srAvg = $salesData->count() > 0 ? $srPaidTotal / $salesData->count() : 0;
    $srStatus = [
        'completed' => ['สำเร็จ', '#5aa07e'],
        'processing' => ['กำลังดำเนินการ', '#5689b8'],
        'pending' => ['รอดำเนินการ', '#e0a52e'],
        'cancelled' => ['ยกเลิก', '#d9534f'],
    ];
    $srTh = 'padding:13px 16px; font-size:11px; font-weight:700; color:var(--ink2); letter-spacing:.4px;';
@endphp

@section('content')
<div style="display:flex; flex-direction:column; gap:18px;">

    <x-seller-v4.header title="รายงานยอดขาย" subtitle="รายงานและวิเคราะห์ยอดขายของคุณ" icon="📊" :back="route('seller.dashboard')">
        <a href="{{ route('seller.analytics.index') }}" class="tp-btn tp-btn-primary" data-tour="shop.sales.analytics" style="padding:10px 18px; text-decoration:none; font-weight:700; font-size:13.5px;">ดู Analytics</a>
    </x-seller-v4.header>

    {{-- ตัวเลขสรุป --}}
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(190px, 1fr)); gap:14px;" data-tour="shop.sales.stats">
        @foreach([
            ['💰', 'ยอดขายรวม', '฿'.number_format($srPaidTotal, 2)],
            ['📦', 'รายการทั้งหมด', number_format($salesData->total())],
            ['📈', 'ยอดขายเฉลี่ย', '฿'.number_format($srAvg, 2)],
            ['✅', 'สำเร็จ', number_format($salesData->where('status', 'completed')->count())],
        ] as [$srIcon, $srLabel, $srValue])
            <div class="tp-card" style="padding:18px 20px; display:flex; align-items:center; gap:14px;">
                <span class="tp-tile" style="width:46px; height:46px; border-radius:14px; font-size:21px; flex:none;">{{ $srIcon }}</span>
                <div style="min-width:0;">
                    <div style="font-size:12.5px; color:var(--ink2); font-weight:600;">{{ $srLabel }}</div>
                    <div class="tp-num" style="font-size:22px; font-weight:800; color:var(--ink); overflow-wrap:anywhere;">{{ $srValue }}</div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- ตารางรายการขาย --}}
    <div class="tp-card" style="padding:0; overflow:hidden;" data-tour="shop.sales.table">
        <div style="padding:18px 20px 12px;">
            <h2 class="tp-section-h" style="margin:0;">📝 รายการขาย</h2>
        </div>

        @if($salesData->count() > 0)
            <div style="overflow-x:auto;">
                <table style="width:100%; border-collapse:collapse; min-width:760px;">
                    <thead>
                        <tr style="background:color-mix(in srgb, var(--ink2) 8%, transparent);">
                            <th style="{{ $srTh }} text-align:left;">เลขที่คำสั่งซื้อ</th>
                            <th style="{{ $srTh }} text-align:left;">สินค้า</th>
                            <th style="{{ $srTh }} text-align:center;">จำนวน</th>
                            <th style="{{ $srTh }} text-align:right;">รายได้</th>
                            <th style="{{ $srTh }} text-align:center;">สถานะ</th>
                            <th style="{{ $srTh }} text-align:center;">วันที่</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($salesData as $item)
                            @php [$srLabel, $srColor] = $srStatus[$item->status] ?? [$item->status, '#9a8f7c']; @endphp
                            <tr style="border-top:1px solid color-mix(in srgb, var(--ink2) 13%, transparent);">
                                <td style="padding:14px 16px;">
                                    <a href="{{ route('seller.orders.show', $item->order_id) }}" style="color:var(--deep1); font-weight:700; text-decoration:none;">
                                        #{{ $item->order->order_number }}
                                    </a>
                                </td>
                                <td style="padding:14px 16px;">
                                    <p style="font-weight:700; color:var(--ink); margin:0; font-size:13.5px;">{{ $item->product->name ?? 'N/A' }}</p>
                                    @if($item->variant_name)
                                        <p style="font-size:11.5px; color:var(--ink2); margin:2px 0 0;">{{ $item->variant_name }}</p>
                                    @endif
                                </td>
                                <td style="padding:14px 16px; text-align:center;">
                                    <span class="tp-pill tp-pill-soft tp-num">{{ $item->quantity }}</span>
                                </td>
                                <td style="padding:14px 16px; text-align:right;" @if($loop->first) data-tour="shop.sales.earning" @endif>
                                    <p class="tp-num" style="font-weight:800; color:#5aa07e; margin:0;">฿{{ number_format($item->seller_earning, 2) }}</p>
                                    <p style="font-size:11.5px; color:var(--ink2); margin:2px 0 0;">ราคา: ฿{{ number_format($item->price * $item->quantity, 2) }}</p>
                                </td>
                                <td style="padding:14px 16px; text-align:center;">
                                    <span class="tp-pill" style="color:{{ $srColor }}; background:color-mix(in srgb, {{ $srColor }} 14%, transparent);">{{ $srLabel }}</span>
                                </td>
                                <td style="padding:14px 16px; text-align:center; font-size:13px; color:var(--ink);">
                                    {{ $item->created_at->format('d/m/Y') }}<br>
                                    <span style="font-size:11.5px; color:var(--ink2);">{{ $item->created_at->format('H:i') }}</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div style="padding:16px 20px;">
                {{ $salesData->links() }}
            </div>
        @else
            <div style="text-align:center; padding:48px 24px 56px;">
                <span style="font-size:52px; display:block; margin-bottom:12px;">📊</span>
                <h3 style="font-size:17px; font-weight:800; color:var(--ink); margin:0 0 6px;">ยังไม่มียอดขาย</h3>
                <p style="color:var(--ink2); font-size:14px; margin:0 0 20px;">เริ่มขายสินค้าเพื่อดูรายงานยอดขาย</p>
                <a href="{{ route('seller.products.index') }}" class="tp-btn tp-btn-primary" style="display:inline-block; padding:11px 22px; text-decoration:none; font-weight:700;">จัดการสินค้า</a>
            </div>
        @endif
    </div>
</div>
@endsection
