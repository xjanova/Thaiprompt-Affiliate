@extends('layouts.admin-royal')

@section('title', 'ใบเสนอราคา '.$softwareQuotation->quotation_number)

@php
    $q = $softwareQuotation;
    $tones = ['pending' => 'warning', 'reviewed' => 'info', 'sent' => 'info', 'accepted' => 'success', 'converted' => 'success', 'rejected' => 'danger'];
@endphp

@section('content')
<x-royal.page-header :title="$q->quotation_number" icon="fa-file-signature" sub="ใบเสนอราคาซอฟต์แวร์" :back="route('admin.software-quotations.index')">
    <x-royal.status :tone="$tones[$q->status] ?? 'neutral'" :label="$q->status_label" />
    <a href="{{ route('admin.software-quotations.edit', $q) }}" class="tr-btn tr-btn-primary"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
</x-royal.page-header>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-5 items-start">
    <div class="xl:col-span-2 space-y-5">
        <x-royal.card title="รายการ" icon="fa-list" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>รายการ</th><th class="num">จำนวน</th><th class="num">ราคาต่อหน่วย</th><th class="num">ค่าติดตั้ง</th><th class="num">รายเดือน</th><th class="num">รวม</th></tr></thead>
                    <tbody>
                        @forelse($q->items as $item)
                            <tr>
                                <td data-label="รายการ"><div>{{ $item->item_name }}@if($item->item_description)<span class="sub">{{ $item->item_description }}</span>@endif</div></td>
                                <td data-label="จำนวน" class="num">{{ number_format($item->quantity) }}</td>
                                <td data-label="ราคาต่อหน่วย" class="num">฿{{ number_format($item->unit_price, 2) }}</td>
                                <td data-label="ค่าติดตั้ง" class="num">฿{{ number_format($item->setup_fee, 2) }}</td>
                                <td data-label="รายเดือน" class="num">฿{{ number_format($item->monthly_fee, 2) }}</td>
                                <td data-label="รวม" class="num">฿{{ number_format($item->subtotal, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><x-royal.empty title="ไม่มีรายการ" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-royal.card>

        @if($q->notes || $q->admin_notes)
            <x-royal.card title="หมายเหตุ" icon="fa-note-sticky">
                @if($q->notes)<p class="tr-hint mb-1">จากลูกค้า</p><p class="whitespace-pre-line">{{ $q->notes }}</p>@endif
                @if($q->admin_notes)<p class="tr-hint mt-3 mb-1">ของแอดมิน</p><p class="whitespace-pre-line">{{ $q->admin_notes }}</p>@endif
            </x-royal.card>
        @endif
    </div>

    <div class="space-y-5">
        <x-royal.card title="ยอดเงิน" icon="fa-calculator">
            <dl class="tr-dl">
                <div><dt>ยอดรวมรายการ</dt><dd class="tr-num">฿{{ number_format($q->subtotal, 2) }}</dd></div>
                <div><dt>ส่วนลด ({{ rtrim(rtrim(number_format($q->discount_percentage, 2), '0'), '.') }}%)</dt><dd class="tr-num">-฿{{ number_format($q->discount_amount, 2) }}</dd></div>
                <div><dt>ภาษี ({{ rtrim(rtrim(number_format($q->tax_rate, 2), '0'), '.') }}%)</dt><dd class="tr-num">฿{{ number_format($q->tax_amount, 2) }}</dd></div>
                <div><dt><b>ยอดสุทธิ</b></dt><dd class="tr-num"><b>฿{{ number_format($q->total_amount, 2) }}</b></dd></div>
                <div><dt>ยืนราคาถึง</dt><dd>{{ $q->valid_until?->format('d/m/Y') ?? '-' }}</dd></div>
            </dl>
        </x-royal.card>

        <x-royal.card title="ลูกค้า" icon="fa-circle-user">
            <dl class="tr-dl">
                <div><dt>ชื่อ</dt><dd>{{ $q->customer_name }}</dd></div>
                <div><dt>อีเมล</dt><dd>{{ $q->customer_email }}</dd></div>
                <div><dt>โทร</dt><dd>{{ $q->customer_phone ?: '-' }}</dd></div>
                @if($q->company_name)<div><dt>บริษัท</dt><dd>{{ $q->company_name }}</dd></div>@endif
                @if($q->company_address)<div><dt>ที่อยู่</dt><dd>{{ $q->company_address }}</dd></div>@endif
                @if($q->tax_id)<div><dt>เลขผู้เสียภาษี</dt><dd>{{ $q->tax_id }}</dd></div>@endif
                @if($q->softwareProduct)<div><dt>สินค้า</dt><dd>{{ $q->softwareProduct->name }}</dd></div>@endif
                @if($q->order)<div><dt>คำสั่งซื้อ</dt><dd><a class="tr-link" href="{{ route('admin.ecommerce.orders.show', $q->order->id) }}">#{{ $q->order->order_number }}</a></dd></div>@endif
                @foreach($q->installmentPlan as $plan){{-- ความสัมพันธ์เป็น hasMany --}}
                    <div><dt>แผนผ่อน</dt><dd><a class="tr-link" href="{{ route('admin.installment-plans.show', $plan->id) }}">{{ $plan->plan_number }}</a></dd></div>
                @endforeach
            </dl>
        </x-royal.card>
    </div>
</div>
@endsection
