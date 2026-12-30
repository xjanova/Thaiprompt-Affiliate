@extends('layouts.admin-royal')

@section('title', 'คำสั่งซื้อร้านค้า')

@php
    // โทนสีสถานะ — ใช้ตัวแปร CSS (มีค่าสำรอง) ให้เปลี่ยนตามธีม/โหมดมืดได้
    $c = [
        'ok' => 'var(--tr-success)',
        'bad' => 'var(--tr-danger)',
        'warn' => 'var(--tr-warning)',
        'info' => 'var(--tr-info)',
        'violet' => 'var(--tr-gold-ink)',
        'mute' => 'var(--ink2)',
    ];
    $pill = fn (string $color) => "background:color-mix(in srgb, {$color} 16%, transparent); color:{$color};";

    $statusColor = [
        'pending' => $c['warn'], 'paid' => $c['info'], 'processing' => $c['info'],
        'shipped' => $c['violet'], 'delivered' => $c['ok'], 'completed' => $c['ok'],
        'cancelled' => $c['bad'], 'refunded' => $c['mute'],
    ];
    $statusOptions = [
        'pending' => 'รอดำเนินการ / รอชำระ', 'paid' => 'ชำระแล้ว รอร้านยืนยัน', 'processing' => 'กำลังเตรียมสินค้า',
        'shipped' => 'จัดส่งแล้ว', 'delivered' => 'ส่งถึงแล้ว', 'completed' => 'สำเร็จ',
        'cancelled' => 'ยกเลิก', 'refunded' => 'คืนเงิน',
    ];
    $paymentColor = ['pending' => $c['warn'], 'paid' => $c['ok'], 'failed' => $c['bad'], 'refunded' => $c['mute']];

    $th = 'padding:12px 14px; text-align:left; font-size:11px; font-weight:700; color:var(--ink2); letter-spacing:.3px; white-space:nowrap;';
    $td = 'padding:12px 14px; font-size:13px; color:var(--ink); vertical-align:middle;';
    $lbl = 'display:block; font-size:12px; color:var(--ink2); font-weight:600; margin-bottom:6px;';
    $stats = $stats ?? [];
@endphp

@section('content')
<x-royal.page-header title="คำสั่งซื้อร้านค้า" icon="fa-receipt" sub="ติดตามออเดอร์ทุกร้าน สถานะการชำระเงิน และการจัดส่ง">
        <a href="{{ route('admin.ecommerce.orders.unread-messages') }}" class="tr-btn">
                <i class="fas fa-comments" aria-hidden="true"></i> ข้อความยังไม่อ่าน
                @if(($stats['unread_messages'] ?? 0) > 0)
                    <span class="tr-count">{{ number_format($stats['unread_messages']) }}</span>
                @endif
            </a>
            <a href="{{ route('admin.ecommerce.reports') }}" class="tr-btn"><i class="fas fa-chart-column" aria-hidden="true"></i> รายงานยอดขาย</a>
    </x-royal.page-header>

<div class="space-y-4 md:space-y-5">

    {{-- ===== KPI ===== --}}
    @if(!empty($stats))
        @php
        $trStats = [];
        foreach ([
                ['ทั้งหมด', $stats['total'] ?? 0, 'fa-layer-group', null, []],
                ['รอดำเนินการ', $stats['pending'] ?? 0, 'fa-clock', $c['warn'], ['status' => 'pending']],
                ['ต้องเตรียม/ส่ง', $stats['to_fulfil'] ?? 0, 'fa-box-open', $c['info'], ['status' => 'processing']],
                ['กำลังขนส่ง', $stats['shipped'] ?? 0, 'fa-truck-fast', $c['violet'], ['status' => 'shipped']],
                ['ยังไม่ชำระ', $stats['unpaid'] ?? 0, 'fa-wallet', $c['bad'], ['payment_status' => 'pending']],
            ] as [$label, $value, $icon, $color, $query]) {
            $trStats[] = ['label' => $label, 'value' => number_format($value), 'icon' => $icon, 'href' => route('admin.ecommerce.orders.index', $query), 'tone' => collect(['danger', 'warning', 'success', 'info'])->first(fn ($t) => str_contains((string) $color, $t))];
        }
    @endphp
    <x-royal.stats :items="$trStats" />
    @endif

    {{-- ===== ตัวกรอง ===== --}}
    <section class="tr-card tr-card !p-0 !overflow-hidden">
        <x-royal.toolbar :action="route('admin.ecommerce.orders.index')" search="search" placeholder="เลขที่คำสั่งซื้อ ชื่อ หรืออีเมลลูกค้า">
            <select aria-label="สถานะออเดอร์" name="status" class="tr-select">
                    <option value="">ทุกสถานะ</option>
                    @foreach($statusOptions as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            <select aria-label="การชำระเงิน" name="payment_status" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    <option value="pending" @selected(request('payment_status') === 'pending')>รอชำระเงิน</option>
                    <option value="paid" @selected(request('payment_status') === 'paid')>ชำระแล้ว</option>
                    <option value="failed" @selected(request('payment_status') === 'failed')>ชำระไม่สำเร็จ</option>
                    <option value="refunded" @selected(request('payment_status') === 'refunded')>คืนเงินแล้ว</option>
                </select>
            <select aria-label="การจัดส่ง" name="delivery_method" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    <option value="parcel" @selected(request('delivery_method') === 'parcel')>พัสดุ</option>
                    <option value="rider" @selected(request('delivery_method') === 'rider')>ไรเดอร์ (POS)</option>
                    <option value="express" @selected(request('delivery_method') === 'express')>ส่งของด่วน</option>
                    <option value="pickup" @selected(request('delivery_method') === 'pickup')>รับที่ร้าน</option>
                </select>
            <input aria-label="ตั้งแต่วันที่" title="ตั้งแต่วันที่" type="date" name="date_from" value="{{ request('date_from') }}" class="tr-input">
            <input aria-label="ถึงวันที่" title="ถึงวันที่" type="date" name="date_to" value="{{ request('date_to') }}" class="tr-input">
            <x-slot:actions><span class="tr-hint">พบ <span class="tr-num">{{ number_format($orders->total()) }}</span> รายการ</span></x-slot:actions>
        </x-royal.toolbar>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>เลขที่</th>
                        <th>ลูกค้า</th>
                        <th>ร้าน</th>
                        <th class="num">ยอดรวม</th>
                        <th>สถานะ</th>
                        <th>ชำระเงิน</th>
                        <th>จัดส่ง</th>
                        <th>วันที่</th>
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($orders as $order)
                        @php
                            $sColor = $statusColor[$order->status] ?? $c['mute'];
                            $pColor = $paymentColor[$order->payment_status] ?? $c['mute'];
                            $onWheels = $order->isRiderDelivery() || $order->isExpressDelivery();
                        @endphp
                        <tr class="[border-top:1px_solid_color-mix(in_srgb,var(--ink2)_12%,transparent)]">
                            <td class="whitespace-nowrap" data-label="เลขที่">
                                <a href="{{ route('admin.ecommerce.orders.show', $order) }}" class="tr-num font-bold [color:var(--deep1)] no-underline">#{{ $order->order_number }}</a>
                                @if($order->has_unread_messages)
                                    <span class="tr-pill" style="{{ $pill($c['bad']) }} margin-left:4px;" title="มีข้อความยังไม่อ่าน"><i class="fas fa-comment-dots"></i></span>
                                @endif
                                <div class="text-xs text-tr-muted mt-[2px]">{{ number_format($order->items->sum('quantity')) }} ชิ้น</div>
                            </td>
                            <td data-label="ลูกค้า">
                                <div class="font-semibold max-w-[190px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap">{{ $order->user?->name ?: 'ไม่ระบุ' }}</div>
                                <div class="text-xs text-tr-muted max-w-[190px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap">{{ $order->user?->email }}</div>
                            </td>
                            <td data-label="ร้าน">
                                @if($order->store)
                                    <a class="text-tr-ink no-underline max-w-[160px] inline-block overflow-hidden [text-overflow:ellipsis] whitespace-nowrap" href="{{ route('admin.storefront.vendor-stores.show', $order->store) }}">{{ $order->store->store_name }}</a>
                                @else
                                    <span class="text-tr-muted">หลายร้าน / ไม่ระบุ</span>
                                @endif
                            </td>
                            <td data-label="ยอดรวม" class="num whitespace-nowrap">
                                <span class="tr-num font-bold">฿{{ number_format((float) $order->total_amount, 2) }}</span>
                                <div class="text-xs text-tr-muted">{{ \App\Support\Shop\PaymentMethod::labelTh($order->payment_method) }}</div>
                            </td>
                            <td class="whitespace-nowrap" data-label="สถานะ"><span class="tr-pill" style="{{ $pill($sColor) }}">{{ $order->status_label }}</span></td>
                            <td class="whitespace-nowrap" data-label="ชำระเงิน"><span class="tr-pill" style="{{ $pill($pColor) }}">{{ \App\Services\Shop\ShopPresenter::paymentStatusLabel($order->payment_status) }}</span></td>
                            <td class="whitespace-nowrap text-tr-muted" data-label="จัดส่ง">
                                <i class="fas {{ $onWheels ? 'fa-motorcycle' : ($order->isStorePickup() ? 'fa-store' : 'fa-box') }}" aria-hidden="true"></i> {{ $order->deliveryLabel() }}
                                @if($order->tracking_number)
                                    <div class="tr-num text-xs">{{ $order->tracking_number }}</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap" data-label="วันที่">
                                <div>{{ $order->created_at?->format('d/m/Y') }}</div>
                                <div class="text-xs text-tr-muted">{{ $order->created_at?->format('H:i') }}</div>
                            </td>
                            <td class="act whitespace-nowrap">
                                <a href="{{ route('admin.ecommerce.orders.show', $order) }}" class="tr-btn tr-btn-sm tr-btn-primary"><i class="fas fa-eye"></i> ดู</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="full"><x-royal.empty title="ไม่พบคำสั่งซื้อตามเงื่อนไขนี้" icon="fa-inbox" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if($orders->hasPages())
        <div>{{ $orders->links('components.royal.pagination') }}</div>
    @endif
</div>
@endsection
