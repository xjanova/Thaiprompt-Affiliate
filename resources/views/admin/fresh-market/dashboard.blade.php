{{--
 | แดชบอร์ดตลาดไทยพร้อม (admin.fresh-market.dashboard) — ธีม V4
 | ตัวแปรจาก Admin\FreshMarketController@dashboard:
 |   $stats{total_sellers,active_sellers,unverified_sellers,total_listings,active_listings,total_orders,pending_orders,active_orders,
 |          delivery_failed_orders,completed_orders,total_revenue,total_platform_fees,outstanding_gp_debt,total_categories},
 |   $recentOrders (buyer, seller), $recentSellers (user)
--}}
@extends('layouts.admin-royal')

@section('title', 'แดชบอร์ดตลาดไทยพร้อม')

@section('content')
@include('admin.riders.partials.v4-kit')
<x-royal.page-header title="ตลาดไทยพร้อม" icon="fa-carrot" sub="ภาพรวมร้าน สินค้า ออเดอร์ และค่าธรรมเนียมของตลาดไทยพร้อม">
        <a href="{{ route('admin.fresh-market.orders', ['status' => 'pending']) }}" class="tr-btn"><i class="fas fa-hourglass-half" aria-hidden="true"></i> รอร้านยืนยัน <span class="tr-pill is-warning">{{ number_format($stats['pending_orders'] ?? 0) }}</span></a>
                <a href="{{ route('admin.fresh-market.sellers', ['status' => 'unverified']) }}" class="tr-btn"><i class="fas fa-user-clock" aria-hidden="true"></i> ร้านรอยืนยัน <span class="tr-pill is-warning">{{ number_format($stats['unverified_sellers'] ?? 0) }}</span></a>
                <a href="{{ route('admin.fresh-market.settings') }}" class="tr-btn tr-btn-primary"><i class="fas fa-gear" aria-hidden="true"></i> ตั้งค่า</a>
    </x-royal.page-header>

<div x-data="{}" class="space-y-4 md:space-y-5">

    @if (($stats['delivery_failed_orders'] ?? 0) > 0)
        <a href="{{ route('admin.fresh-market.orders', ['status' => 'delivery_failed']) }}" class="tr-card hover:border-tr-gold-line ![padding:14px_18px] ![border-left:4px_solid_var(--w-bad)] !no-underline !text-tr-ink flex !items-center !gap-[12px]"
>
            <i class="fas fa-triangle-exclamation [color:var(--w-bad)]"></i>
            <span class="flex-1 text-[13.5px]"><b class="tr-num">{{ number_format($stats['delivery_failed_orders']) }}</b> ออเดอร์จัดส่งไม่สำเร็จ ต้องตัดสินใจ — เรียกไรเดอร์ใหม่ หรือยกเลิกและคืนเงิน</span>
            <i class="fas fa-chevron-right text-tr-muted"></i>
        </a>
    @endif

    {{-- ===== ตัวเลขสรุป ===== --}}
    <x-royal.stats :items="[
        ['label' => 'ร้านค้าทั้งหมด', 'value' => number_format($stats['total_sellers'] ?? 0), 'icon' => 'fa-store', 'href' => route('admin.fresh-market.sellers'), 'note' => 'เปิดขาย '.number_format($stats['active_sellers'] ?? 0).' ร้าน'],
        ['label' => 'สินค้าที่เปิดขาย', 'value' => number_format($stats['active_listings'] ?? 0), 'icon' => 'fa-carrot', 'tone' => 'success', 'href' => route('admin.fresh-market.listings', ['status' => 'active']), 'note' => 'ทั้งหมด '.number_format($stats['total_listings'] ?? 0).' · '.number_format($stats['total_categories'] ?? 0).' หมวด'],
        ['label' => 'ออเดอร์ทั้งหมด', 'value' => number_format($stats['total_orders'] ?? 0), 'icon' => 'fa-receipt', 'tone' => 'info', 'href' => route('admin.fresh-market.orders'), 'note' => 'สำเร็จ '.number_format($stats['completed_orders'] ?? 0).' · ยังไม่จบ '.number_format($stats['active_orders'] ?? 0)],
        ['label' => 'ยอดขายสำเร็จ', 'value' => '฿'.number_format($stats['total_revenue'] ?? 0, 2), 'icon' => 'fa-sack-dollar', 'href' => route('admin.fresh-market.commissions'), 'note' => 'ค่า GP ฿'.number_format($stats['total_platform_fees'] ?? 0, 2)],
        ['label' => 'ค่า GP ค้างชำระ (COD)', 'value' => '฿'.number_format($stats['outstanding_gp_debt'] ?? 0, 2), 'icon' => 'fa-file-invoice-dollar', 'tone' => ($stats['outstanding_gp_debt'] ?? 0) > 0 ? 'warning' : null, 'href' => route('admin.fresh-market.commissions')],
    ]" />

    <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,440px),1fr))] gap-[16px] items-start">
        {{-- ===== ออเดอร์ล่าสุด ===== --}}
        <div class="tr-card !p-0 !overflow-hidden">
            <div class="flex justify-between items-center gap-[10px] [padding:14px_18px]">
                <div class="text-base font-semibold"><i class="fas fa-receipt"></i> ออเดอร์ล่าสุด</div>
                <a href="{{ route('admin.fresh-market.orders') }}" class="w1-link text-[12.5px]">ดูทั้งหมด →</a>
            </div>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <tbody>
                        @forelse ($recentOrders as $order)
                            <tr class="w1-row [box-shadow:inset_0_1px_0_color-mix(in_srgb,var(--ink2)_14%,transparent)]">
                                <td class="[padding:10px_18px]">
                                    <a href="{{ route('admin.fresh-market.orders.show', $order) }}" class="w1-link tr-num">#{{ $order->order_number }}</a>
                                    <div class="text-xs text-tr-muted">{{ $order->buyer?->name ?? '-' }} · {{ $order->seller?->shop_name ?? '-' }}</div>
                                </td>
                                <td class="tr-num [padding:10px_12px] text-right">฿{{ number_format((float) $order->total_amount, 2) }}</td>
                                <td class="[padding:10px_18px] text-right">@include('admin.riders.partials.status', ['statusKind' => 'fm_order', 'statusValue' => $order->order_status, 'statusLabel' => null])</td>
                            </tr>
                        @empty
                            <tr><td class="p-[30px] text-center text-tr-muted">ยังไม่มีออเดอร์</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- ===== ร้านค้าล่าสุด ===== --}}
        <div class="tr-card !p-0 !overflow-hidden">
            <div class="flex justify-between items-center gap-[10px] [padding:14px_18px]">
                <div class="text-base font-semibold"><i class="fas fa-store"></i> ร้านค้าที่สมัครล่าสุด</div>
                <a href="{{ route('admin.fresh-market.sellers') }}" class="w1-link text-[12.5px]">ดูทั้งหมด →</a>
            </div>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <tbody>
                        @forelse ($recentSellers as $seller)
                            <tr class="w1-row [box-shadow:inset_0_1px_0_color-mix(in_srgb,var(--ink2)_14%,transparent)]">
                                <td class="[padding:10px_18px]">
                                    <div class="flex items-center gap-[10px]">
                                        <span class="grid shrink-0 place-items-center rounded-xl border border-tr-gold-line bg-tr-raised text-tr-gold-ink w-[34px] h-[34px] rounded-[50%] font-extrabold">{{ mb_substr($seller->shop_name ?: 'ร', 0, 1) }}</span>
                                        <div class="min-w-0">
                                            <a href="{{ route('admin.fresh-market.sellers.show', $seller) }}" class="w1-link text-tr-ink">{{ $seller->shop_name }}</a>
                                            <div class="text-xs text-tr-muted">{{ $seller->user?->name ?? '-' }} · {{ number_format((int) $seller->total_listings) }} สินค้า</div>
                                        </div>
                                    </div>
                                </td>
                                <td class="[padding:10px_18px] text-right">@include('admin.riders.partials.status', ['statusKind' => 'seller', 'statusValue' => $seller->status_key, 'statusLabel' => null])</td>
                            </tr>
                        @empty
                            <tr><td class="p-[30px] text-center text-tr-muted">ยังไม่มีร้านค้า</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- ===== ทางลัด ===== --}}
    <div class="grid [grid-template-columns:repeat(auto-fit,minmax(150px,1fr))] gap-[12px]">
        @foreach ([
            ['admin.fresh-market.sellers', 'fa-user-tie', 'ผู้ขาย'],
            ['admin.fresh-market.listings', 'fa-carrot', 'สินค้า'],
            ['admin.fresh-market.orders', 'fa-receipt', 'ออเดอร์'],
            ['admin.fresh-market.categories', 'fa-folder-tree', 'หมวดหมู่'],
            ['admin.fresh-market.commissions', 'fa-percent', 'ค่าธรรมเนียม'],
            ['admin.rider-jobs.index', 'fa-motorcycle', 'งานไรเดอร์'],
            ['admin.fresh-market.test-line', 'fa-comment-dots', 'ทดสอบ LINE'],
        ] as [$shortcutRoute, $shortcutIcon, $shortcutLabel])
            <a href="{{ route($shortcutRoute) }}" class="tr-card hover:border-tr-gold-line !p-[14px] flex !items-center !gap-[10px] !no-underline !text-tr-ink !font-semibold !text-[13px]">
                <span class="grid shrink-0 place-items-center rounded-xl border border-tr-gold-line bg-tr-raised text-tr-gold-ink w-[34px] h-[34px] text-[14px]"><i class="fas {{ $shortcutIcon }}"></i></span>
                {{ $shortcutLabel }}
            </a>
        @endforeach
    </div>
</div>
@endsection
