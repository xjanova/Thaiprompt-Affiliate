{{--
 | รายงานค่าธรรมเนียมตลาดสด (admin.fresh-market.commissions) — ธีม V4
 | ตัวแปรจาก Admin\FreshMarketController@commissions:
 |   $stats{total_platform_fees,total_seller_earnings,total_cashback,total_referral_fees,outstanding_gp_debt,total_refunded,total_mlm_processed(จำนวนออเดอร์)},
 |   $recentOrders (ออเดอร์สำเร็จ 20 ล่าสุด with buyer, seller)
 | ใช้คอลัมน์จริง seller_earning / platform_fee / gp_rate (ไม่มีคอลัมน์ mlm_commission / seller_amount)
--}}
@extends('layouts.admin-royal')

@section('title', 'ค่าธรรมเนียมตลาดสด')

@section('content')
@include('admin.riders.partials.v4-kit')
@php
    $gp = (float) ($stats['total_platform_fees'] ?? 0);
    $sellerNet = (float) ($stats['total_seller_earnings'] ?? 0);
    $cashback = (float) ($stats['total_cashback'] ?? 0);
    $grossPie = max(0.01, $gp + $sellerNet);
    $gpShare = round($gp / $grossPie * 100, 1);
    try {
        $currentGpRate = app(\App\Services\Pricing\PricingEngine::class)->gpRateForFreshListing(new \App\Models\FreshMarketListing);
    } catch (\Throwable) {
        $currentGpRate = null;
    }
@endphp
<x-royal.page-header title="ค่าธรรมเนียมและส่วนแบ่ง" icon="fa-coins" :sub="'ค่า GP ที่ใช้กับออเดอร์ใหม่ตอนนี้: '.($currentGpRate !== null ? rtrim(rtrim(number_format($currentGpRate, 2), '0'), '.').'%' : '-').' ตั้งค่า →'" :back="route('admin.fresh-market.dashboard')" />

<div x-data="{}" class="space-y-4 md:space-y-5">

    {{-- ===== ตัวเลขสรุป ===== --}}
    <div class="grid [grid-template-columns:repeat(auto-fit,minmax(175px,1fr))] gap-[14px]">
        @include('admin.riders.partials.kpi', ['kpiIcon' => 'fa-building', 'kpiValue' => '฿'.number_format($gp, 2), 'kpiLabel' => 'ค่า GP แพลตฟอร์ม', 'kpiTone' => null, 'kpiHref' => null, 'kpiHint' => 'จากออเดอร์ที่เสร็จสิ้น', 'kpiPulse' => false])
        @include('admin.riders.partials.kpi', ['kpiIcon' => 'fa-store', 'kpiValue' => '฿'.number_format($sellerNet, 2), 'kpiLabel' => 'ร้านได้รับสุทธิ', 'kpiTone' => 'ok', 'kpiHref' => null, 'kpiHint' => null, 'kpiPulse' => false])
        @include('admin.riders.partials.kpi', ['kpiIcon' => 'fa-gift', 'kpiValue' => '฿'.number_format($cashback, 2), 'kpiLabel' => 'แคชแบ็คจ่ายผู้ซื้อ', 'kpiTone' => 'info', 'kpiHref' => null, 'kpiHint' => null, 'kpiPulse' => false])
        @include('admin.riders.partials.kpi', ['kpiIcon' => 'fa-user-plus', 'kpiValue' => '฿'.number_format((float) ($stats['total_referral_fees'] ?? 0), 2), 'kpiLabel' => 'ค่าแนะนำร้าน', 'kpiTone' => 'violet', 'kpiHref' => null, 'kpiHint' => null, 'kpiPulse' => false])
        @include('admin.riders.partials.kpi', ['kpiIcon' => 'fa-file-invoice-dollar', 'kpiValue' => '฿'.number_format((float) ($stats['outstanding_gp_debt'] ?? 0), 2), 'kpiLabel' => 'ค่า GP ค้างชำระ (COD)', 'kpiTone' => ($stats['outstanding_gp_debt'] ?? 0) > 0 ? 'warn' : null, 'kpiHref' => null, 'kpiHint' => null, 'kpiPulse' => false])
        @include('admin.riders.partials.kpi', ['kpiIcon' => 'fa-rotate-left', 'kpiValue' => '฿'.number_format((float) ($stats['total_refunded'] ?? 0), 2), 'kpiLabel' => 'คืนเงินผู้ซื้อทั้งหมด', 'kpiTone' => 'bad', 'kpiHref' => null, 'kpiHint' => null, 'kpiPulse' => false])
        @include('admin.riders.partials.kpi', ['kpiIcon' => 'fa-sitemap', 'kpiValue' => number_format((int) ($stats['total_mlm_processed'] ?? 0)), 'kpiLabel' => 'ออเดอร์ที่คำนวณค่าแนะนำแล้ว', 'kpiTone' => null, 'kpiHref' => null, 'kpiHint' => 'นับเป็นจำนวนออเดอร์ ไม่ใช่ยอดเงิน', 'kpiPulse' => false])
    </div>

    {{-- ===== สัดส่วนยอดขาย ===== --}}
    <div class="tr-card !p-[20px]">
        <div class="text-base font-semibold mb-[12px]"><i class="fas fa-chart-pie"></i> ยอดขายสำเร็จแบ่งให้ใคร</div>
        <div class="flex flex-wrap gap-[22px] items-center">
            <div class="w-[150px] h-[150px] rounded-[50%] flex-none [box-shadow:var(--raise)] [position:relative]" style="background:conic-gradient(var(--accent1) 0 {{ $gpShare }}%, var(--w-ok) {{ $gpShare }}% 100%);">
                <div class="[position:absolute] [inset:24px] rounded-[50%] [background:var(--surf)] grid place-items-center text-center [box-shadow:var(--inset-sm)]">
                    <span><b class="tr-num text-[18px]">{{ $gpShare }}%</b><br><span class="text-xs text-tr-muted">เป็นค่า GP</span></span>
                </div>
            </div>
            <div class="flex-1 min-w-[220px] flex flex-col gap-[10px] text-[13px]">
                <div class="flex items-center gap-[10px]"><span class="w-[12px] h-[12px] rounded-[4px] [background:var(--accent1)]"></span><span class="flex-1">ค่า GP แพลตฟอร์ม</span><b class="tr-num">฿{{ number_format($gp, 2) }}</b></div>
                <div class="flex items-center gap-[10px]"><span class="w-[12px] h-[12px] rounded-[4px] [background:var(--w-ok)]"></span><span class="flex-1">ร้านได้รับ</span><b class="tr-num">฿{{ number_format($sellerNet, 2) }}</b></div>
                <div class="h-px bg-tr-line"></div>
                <div class="text-[12px] text-tr-muted [line-height:1.6]">
                    ตลาดสด: ร้านตั้ง "ราคาร้าน" · ส่งไรเดอร์ = ราคาร้าน + GP (GP บวกบนราคาที่ลูกค้าเห็น ร้านได้ราคาร้านเต็ม) · รับเองที่ร้านไม่มี GP
                    · ไม่มี VAT ทุกช่องทาง (ไม่บวกผู้ซื้อ ไม่หักร้าน) · ไม่มีค่าแนะนำหักจากร้าน · แคชแบ็คตามโปรแพลตฟอร์มออกจากกระเป๋าแพลตฟอร์ม
                    · ออเดอร์เก็บเงินปลายทางเดิม ร้านรับเงินสดเอง ค่า GP จึงตั้งเป็นยอดค้างแล้วหักจากวอลเลตร้านภายหลัง
                </div>
            </div>
        </div>
        @include('admin.fresh-market.partials.channel-pricing-example', ['exampleGpRate' => $currentGpRate])
    </div>

    {{-- ===== ออเดอร์สำเร็จล่าสุด ===== --}}
    <div class="tr-card !p-0 !overflow-hidden">
        <div class="text-base font-semibold [padding:14px_18px]"><i class="fas fa-receipt"></i> ออเดอร์สำเร็จล่าสุด</div>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>ออเดอร์</th>
                        <th>ร้าน</th>
                        <th>ยอดขาย</th>
                        <th>ค่า GP</th>
                        <th>แคชแบ็ค</th>
                        <th>ร้านได้รับ</th>
                        <th>เสร็จเมื่อ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recentOrders as $order)
                        <tr class="w1-row tr-num text-right [box-shadow:inset_0_1px_0_color-mix(in_srgb,var(--ink2)_14%,transparent)]">
                            <td data-label="ออเดอร์"><a href="{{ route('admin.fresh-market.orders.show', $order) }}" class="w1-link">#{{ $order->order_number }}</a></td>
                            <td data-label="ร้าน">{{ $order->seller?->shop_name ?? '-' }}</td>
                            <td data-label="ยอดขาย">฿{{ number_format((float) $order->total_amount, 2) }}</td>
                            <td data-label="ค่า GP">฿{{ number_format((float) $order->platform_fee, 2) }} <span class="text-xs text-tr-muted">({{ $order->gp_rate !== null ? rtrim(rtrim(number_format((float) $order->gp_rate, 2), '0'), '.') : '-' }}%)</span></td>
                            <td data-label="แคชแบ็ค">฿{{ number_format((float) $order->cashback_amount, 2) }}</td>
                            <td class="font-bold" data-label="ร้านได้รับ">฿{{ number_format((float) $order->seller_earning, 2) }}</td>
                            <td class="text-tr-muted whitespace-nowrap" data-label="เสร็จเมื่อ">{{ ($order->completed_at ?? $order->updated_at)?->thaidate('j M Y H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="full"><x-royal.empty title="ยังไม่มีออเดอร์ที่เสร็จสิ้น" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
