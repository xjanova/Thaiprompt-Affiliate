@extends('layouts.admin-royal')

@section('title', 'ออเดอร์ที่มีข้อความยังไม่อ่าน')

@php
    $th = 'padding:12px 14px; text-align:left; font-size:11px; font-weight:700; color:var(--ink2); letter-spacing:.3px; white-space:nowrap;';
    $td = 'padding:12px 14px; font-size:13px; color:var(--ink); vertical-align:middle;';
@endphp

@section('content')
{{-- ออเดอร์ที่ลูกค้า/ร้านส่งข้อความมาแล้วแอดมินยังไม่เปิดอ่าน (ECommerceController@ordersWithUnreadMessages) --}}
<x-royal.page-header title="ข้อความยังไม่อ่าน" icon="fa-comments" sub="ออเดอร์ที่มีข้อความจากลูกค้าหรือร้านค้ารอให้ทีมงานตอบ">
        <a href="{{ route('admin.ecommerce.orders.index') }}" class="tr-btn"><i class="fas fa-arrow-left" aria-hidden="true"></i> รายการออเดอร์</a>
    </x-royal.page-header>

<div class="space-y-4 md:space-y-5">

    <div class="tp-card !p-0 !overflow-hidden">
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>ออเดอร์</th>
                        <th>ลูกค้า</th>
                        <th>สถานะ</th>
                        <th>ข้อความล่าสุด</th>
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($orders as $order)
                        <tr class="[border-top:1px_solid_color-mix(in_srgb,var(--ink2)_12%,transparent)]">
                            <td class="whitespace-nowrap" data-label="ออเดอร์">
                                <a href="{{ route('admin.ecommerce.orders.show', $order) }}" class="tp-num font-bold [color:var(--deep1)] no-underline">#{{ $order->order_number }}</a>
                                <div class="tp-num text-[11.5px] text-tr-muted">฿{{ number_format((float) $order->total_amount, 2) }}</div>
                            </td>
                            <td data-label="ลูกค้า">
                                <div class="font-semibold">{{ $order->user?->name ?? 'ไม่ระบุ' }}</div>
                                <div class="text-[11.5px] text-tr-muted">{{ $order->user?->email }}</div>
                            </td>
                            <td class="whitespace-nowrap" data-label="สถานะ"><span class="tp-pill tp-pill-soft">{{ $order->status_label }}</span></td>
                            <td class="whitespace-nowrap text-tr-muted" data-label="ข้อความล่าสุด">
                                {{ $order->last_message_at ? $order->last_message_at->diffForHumans() : '-' }}
                            </td>
                            <td class="act whitespace-nowrap">
                                <a href="{{ route('admin.ecommerce.orders.tracking', ['order' => $order, 'tab' => 'chat']) }}" class="tp-btn tp-btn-sm tp-btn-primary"><i class="fas fa-reply"></i> เปิดแชท</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="full"><x-royal.empty title="อ่านข้อความครบทุกออเดอร์แล้ว" icon="fa-circle-check" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($orders->hasPages())
        <div>{{ $orders->links('components.royal.pagination') }}</div>
    @endif
</div>
@endsection
