{{--
 | ออเดอร์ตลาดสด (admin.fresh-market.orders) — ธีม V4
 | ตัวแปรจาก Admin\FreshMarketController@orders: $orders (paginator, with buyer, seller, listing), $statuses [order_status => ชื่อไทย]
 | ตัวกรอง GET: status (รองรับชื่อเก่า confirmed/ready_for_pickup), payment_status (pending|paid|released|refunded), delivery_type (pickup|rider), search
 | ใช้คอลัมน์จริง order_status / seller_earning — กดแถวเพื่อจัดการ (ยกเลิก/คืนเงิน/ปิดออเดอร์/เรียกไรเดอร์ใหม่) ที่หน้ารายละเอียด
--}}
@extends('layouts.admin-royal')

@section('title', 'ออเดอร์ตลาดสด')

@section('content')
@include('admin.riders.partials.v4-kit')
@php
    $paymentStatuses = ['pending' => 'รอชำระ / เก็บปลายทาง', 'paid' => 'ชำระแล้ว (ระบบถือเงิน)', 'released' => 'โอนให้ร้านแล้ว', 'refunded' => 'คืนเงินแล้ว'];
    $deliveryTypes = ['rider' => 'ไรเดอร์ส่ง', 'pickup' => 'ลูกค้ารับเอง'];
    $currentStatus = \App\Models\FreshMarketOrder::normalizeStatus(request('status'));
    $hasFilter = request()->hasAny(['status', 'payment_status', 'delivery_type', 'search']);
@endphp
<x-royal.page-header title="ออเดอร์ตลาดสด" icon="fa-receipt" sub="ติดตามทุกออเดอร์ และเข้าไปยกเลิก/คืนเงิน ปิดออเดอร์ หรือเรียกไรเดอร์ใหม่ได้ที่หน้ารายละเอียด" :back="route('admin.fresh-market.dashboard')" />

<div x-data="{}" class="space-y-4 md:space-y-5">

    {{-- ===== ตัวกรอง ===== --}}
    <section class="tr-card tp-card !p-0 !overflow-hidden">
        @php
            $trKeep = ['payment_status' => request('payment_status'), 'delivery_type' => request('delivery_type'), 'search' => request('search')];
            $trTabs = [['label' => 'ทุกสถานะ', 'href' => route('admin.fresh-market.orders', array_filter($trKeep)), 'active' => $currentStatus === null, 'count' => $tabCounts[''] ?? null]];
            foreach ($statuses as $value => $label) {
                $trTabs[] = ['label' => $label, 'href' => route('admin.fresh-market.orders', array_filter(['status' => $value] + $trKeep)), 'active' => $currentStatus === $value, 'count' => $tabCounts[$value] ?? null, 'hot' => $value === 'delivery_failed'];
            }
        @endphp
        <x-royal.tabs label="สถานะออเดอร์" :items="$trTabs" />
        <x-royal.toolbar :action="route('admin.fresh-market.orders')" search="search" placeholder="เลขออเดอร์ ชื่อผู้ซื้อ หรือชื่อร้าน">
            <input type="hidden" name="status" value="{{ $currentStatus }}">
            <select name="payment_status" class="tr-select">
                <option value="">การชำระเงินทั้งหมด</option>
                @foreach ($paymentStatuses as $value => $label)
                    <option value="{{ $value }}" @selected(request('payment_status') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="delivery_type" class="tr-select">
                <option value="">การจัดส่งทั้งหมด</option>
                @foreach ($deliveryTypes as $value => $label)
                    <option value="{{ $value }}" @selected(request('delivery_type') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <x-slot:actions><span class="tr-hint">ทั้งหมด {{ number_format($orders->total()) }} ออเดอร์</span></x-slot:actions>
        </x-royal.toolbar>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>ออเดอร์</th>
                        <th>ผู้ซื้อ / ร้าน</th>
                        <th>สินค้า</th>
                        <th class="num">ยอดเงิน</th>
                        <th>การชำระเงิน</th>
                        <th>สถานะ</th>
                        <th class="num"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($orders as $order)
                        <tr class="w1-row [box-shadow:inset_0_1px_0_color-mix(in_srgb,var(--ink2)_14%,transparent)]">
                            <td data-label="ออเดอร์">
                                <a href="{{ route('admin.fresh-market.orders.show', $order) }}" class="w1-link tp-num">#{{ $order->order_number }}</a>
                                <div class="text-[11.5px] text-tr-muted">{{ $order->created_at?->thaidate('j M Y H:i') }}</div>
                                <div class="text-[11.5px] text-tr-muted"><i class="fas {{ $order->delivery_type === 'rider' ? 'fa-motorcycle' : 'fa-person-walking' }}"></i> {{ $deliveryTypes[$order->delivery_type] ?? $order->delivery_type }}</div>
                            </td>
                            <td data-label="ผู้ซื้อ / ร้าน">
                                <div>{{ $order->buyer?->name ?? '-' }}</div>
                                <div class="text-[11.5px]">
                                    @if ($order->seller)
                                        <a href="{{ route('admin.fresh-market.sellers.show', $order->seller_id) }}" class="w1-link">{{ $order->seller->shop_name }}</a>
                                    @else
                                        <span class="text-tr-muted">-</span>
                                    @endif
                                </div>
                            </td>
                            <td class="max-w-[260px]" data-label="สินค้า">
                                {{-- ออเดอร์หลายรายการ: สรุปทุกรายการ (ออเดอร์เก่าใช้สินค้าเดียวจากคอลัมน์เดิม) --}}
                                @php $itemsSummary = $order->riderItemsSummary(); @endphp
                                <div class="overflow-hidden [text-overflow:ellipsis] whitespace-nowrap" title="{{ $itemsSummary }}">{{ $itemsSummary }}</div>
                            </td>
                            <td data-label="ยอดเงิน" class="num whitespace-nowrap">
                                <b>฿{{ number_format((float) $order->total_amount, 2) }}</b>
                                @if ((float) $order->delivery_fee > 0)
                                    <div class="text-[11.5px] text-tr-muted">+ ค่าส่ง ฿{{ number_format((float) $order->delivery_fee, 2) }}</div>
                                @endif
                                @if ((float) $order->refunded_amount > 0)
                                    <div class="text-[11.5px] [color:color-mix(in_srgb,var(--w-violet)_74%,var(--ink))]">คืนแล้ว ฿{{ number_format((float) $order->refunded_amount, 2) }}</div>
                                @endif
                            </td>
                            <td data-label="การชำระเงิน">
                                <div class="text-[12px] mb-[4px]">{{ $order->payment_method === 'cod' ? 'เก็บเงินปลายทาง' : ($order->payment_method === 'wallet' || $order->payment_method === 'escrow' ? 'Wallet' : $order->payment_method) }}</div>
                                @include('admin.riders.partials.status', ['statusKind' => 'payment', 'statusValue' => $order->payment_status, 'statusLabel' => $order->payment_status_label])
                            </td>
                            <td data-label="สถานะ">@include('admin.riders.partials.status', ['statusKind' => 'fm_order', 'statusValue' => $order->order_status, 'statusLabel' => null])</td>
                            <td class="num">
                                <a href="{{ route('admin.fresh-market.orders.show', $order) }}" class="tp-btn tp-btn-sm tp-btn-primary"><i class="fas fa-eye"></i> จัดการ</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="full"><x-royal.empty :title="($hasFilter ? 'ไม่พบออเดอร์ตามเงื่อนไขที่เลือก' : 'ยังไม่มีออเดอร์ตลาดสด')" icon="fa-receipt" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if ($orders->hasPages())
        <div>{{ $orders->links('components.royal.pagination') }}</div>
    @endif
</div>
@endsection
