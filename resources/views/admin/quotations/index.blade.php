@extends('layouts.admin-royal')

@section('title', 'ใบเสนอราคาซอฟต์แวร์')

{{-- ตัวแปรจาก SoftwareQuotationManagementController@index: $quotations, $stats --}}
@php($tones = ['pending' => 'warning', 'reviewed' => 'info', 'sent' => 'info', 'accepted' => 'success', 'converted' => 'success', 'rejected' => 'danger'])

@section('content')
<x-royal.page-header title="ใบเสนอราคาซอฟต์แวร์" icon="fa-file-signature" sub="คำขอใบเสนอราคาของลูกค้า" />

<div class="space-y-5">
    <x-royal.stats :items="[
        ['label' => 'ทั้งหมด', 'value' => number_format($stats['total']), 'icon' => 'fa-file-lines'],
        ['label' => 'รอการตรวจสอบ', 'value' => number_format($stats['pending']), 'icon' => 'fa-clock', 'tone' => 'warning', 'href' => route('admin.software-quotations.index', ['status' => 'pending'])],
        ['label' => 'ส่งแล้ว', 'value' => number_format($stats['sent']), 'icon' => 'fa-paper-plane', 'tone' => 'info', 'href' => route('admin.software-quotations.index', ['status' => 'sent'])],
        ['label' => 'ลูกค้ายอมรับ', 'value' => number_format($stats['accepted']), 'icon' => 'fa-handshake', 'tone' => 'success', 'href' => route('admin.software-quotations.index', ['status' => 'accepted'])],
        ['label' => 'เป็นคำสั่งซื้อแล้ว', 'value' => number_format($stats['converted']), 'icon' => 'fa-cart-shopping', 'tone' => 'success', 'href' => route('admin.software-quotations.index', ['status' => 'converted'])],
    ]" />

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.software-quotations.index')" search="search" placeholder="เลขที่, ชื่อ, อีเมลลูกค้า">
            <select name="status" class="tr-select" aria-label="สถานะ">
                <option value="">ทุกสถานะ</option>
                @foreach(['draft' => 'ร่าง', 'pending' => 'รอการตรวจสอบ', 'reviewed' => 'ตรวจสอบแล้ว', 'sent' => 'ส่งแล้ว', 'accepted' => 'ลูกค้ายอมรับ', 'rejected' => 'ลูกค้าปฏิเสธ', 'expired' => 'หมดอายุ', 'converted' => 'แปลงเป็นคำสั่งซื้อแล้ว'] as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <input type="date" name="date_from" value="{{ request('date_from') }}" class="tr-input" aria-label="ตั้งแต่วันที่" title="ตั้งแต่วันที่">
            <input type="date" name="date_to" value="{{ request('date_to') }}" class="tr-input" aria-label="ถึงวันที่" title="ถึงวันที่">
        </x-royal.toolbar>
        @if($quotations->count())
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>เลขที่</th><th>ลูกค้า</th><th>สินค้า</th><th class="num">ยอดรวม</th><th>สถานะ</th><th class="act">จัดการ</th></tr></thead>
                    <tbody>
                        @foreach($quotations as $q)
                            <tr>
                                <td data-label="เลขที่"><div><a class="tr-link" href="{{ route('admin.software-quotations.show', $q) }}">{{ $q->quotation_number }}</a><span class="sub">{{ $q->created_at?->format('d/m/Y') }}</span><span class="sub">{{ $q->created_at?->format('H:i') }} น.</span></div></td>
                                <td data-label="ลูกค้า"><div>{{ $q->customer_name }}<span class="sub">{{ $q->customer_email }}</span></div></td>
                                <td data-label="สินค้า">{{ $q->softwareProduct?->name ?? '-' }}</td>
                                <td data-label="ยอดรวม" class="num">฿{{ number_format($q->total_amount, 2) }}</td>
                                <td data-label="สถานะ"><x-royal.status :tone="$tones[$q->status] ?? 'neutral'" :label="$q->status_label" /></td>
                                <td data-label="จัดการ" class="act">
                                    <a href="{{ route('admin.software-quotations.show', $q) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดู</a>
                                    <a href="{{ route('admin.software-quotations.edit', $q) }}" class="tr-btn tr-btn-sm"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-royal.empty title="ไม่พบใบเสนอราคา" icon="fa-file-signature" />
        @endif
    </section>

    {{ $quotations->withQueryString()->links('components.royal.pagination') }}
</div>
@endsection
