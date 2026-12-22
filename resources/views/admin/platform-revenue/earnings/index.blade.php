@extends('layouts.admin-royal')

@section('title', 'บัญชีรายได้สมาชิก')

@section('content')
@php
    $trStatus = ['pending' => ['warning', 'fa-clock', 'รอดำเนินการ'], 'available' => ['success', 'fa-circle-check', 'ถอนได้'], 'processing' => ['info', 'fa-spinner', 'กำลังถอน'], 'paid' => ['info', 'fa-money-bill-transfer', 'จ่ายแล้ว'], 'held' => ['warning', 'fa-lock', 'ถูกระงับ'], 'cancelled' => ['neutral', 'fa-ban', 'ยกเลิก']];
    $trType = ['seller_sale' => ['fa-store', 'รายได้ขาย'], 'mlm_commission' => ['fa-sitemap', 'คอมมิชชั่นสายงาน'], 'affiliate_commission' => ['fa-link', 'Affiliate Commission']];
@endphp
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="บัญชีรายได้สมาชิก" icon="fa-coins" sub="Earnings Ledger: บันทึกรายได้ของผู้ใช้ทั้งหมด" :back="route('admin.platform-revenue.index')" />

    <x-royal.stats :items="[
        ['label' => 'รายได้รวม (Gross)', 'value' => '฿'.number_format($stats['total_gross'], 2), 'icon' => 'fa-coins'],
        ['label' => 'ค่าธรรมเนียมรวม', 'value' => '฿'.number_format($stats['total_fees'], 2), 'icon' => 'fa-percent', 'tone' => 'warning'],
        ['label' => 'รายได้สุทธิรวม', 'value' => '฿'.number_format($stats['total_net'], 2), 'icon' => 'fa-sack-dollar', 'tone' => 'success'],
    ]" />

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.platform-revenue.earnings.index')" :keep="['user_id']">
            <select name="status" class="tr-select" aria-label="สถานะ">
                <option value="">ทุกสถานะ</option>
                @foreach($trStatus as $value => $meta)
                    <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $meta[2] }}</option>
                @endforeach
            </select>
            <select name="earning_type" class="tr-select" aria-label="ประเภท">
                <option value="">ทุกประเภท</option>
                @foreach($trType as $value => $meta)
                    <option value="{{ $value }}" @selected(($filters['earning_type'] ?? '') === $value)>{{ $meta[1] }}</option>
                @endforeach
            </select>
            <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="tr-input" aria-label="จากวันที่" title="จากวันที่">
            <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="tr-input" aria-label="ถึงวันที่" title="ถึงวันที่">
        </x-royal.toolbar>
        @if($earnings->isEmpty())
            <x-royal.empty title="ไม่พบรายการ" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ID</th><th>ผู้ใช้</th><th>ประเภท</th><th class="num">ยอด Gross</th><th class="num">ค่า Fee</th><th class="num">ยอดสุทธิ</th><th>สถานะ</th><th>ถอนได้</th><th>วันที่</th></tr></thead>
                    <tbody>
                        @foreach($earnings as $earning)
                            @php($s = $trStatus[$earning->status] ?? ['neutral', 'fa-circle', $earning->status])
                            <tr>
                                <td data-label="ID" class="tr-num">#{{ $earning->id }}</td>
                                <td data-label="ผู้ใช้"><i class="fas fa-user text-tr-gold-ink mr-2" aria-hidden="true"></i>{{ $earning->user->name ?? 'User #'.$earning->user_id }}</td>
                                <td data-label="ประเภท"><span><i class="fas {{ $trType[$earning->earning_type][0] ?? 'fa-coins' }} text-tr-gold-ink mr-2" aria-hidden="true"></i>{{ $trType[$earning->earning_type][1] ?? $earning->type_label }}</span></td>
                                <td data-label="ยอด Gross" class="num">฿{{ number_format($earning->gross_amount, 2) }}</td>
                                <td data-label="ค่า Fee" class="num text-tr-danger">-฿{{ number_format($earning->platform_fee, 2) }}</td>
                                <td data-label="ยอดสุทธิ" class="num"><b>฿{{ number_format($earning->net_amount, 2) }}</b></td>
                                <td data-label="สถานะ"><x-royal.status :tone="$s[0]" :icon="$s[1]" :label="$s[2]" /></td>
                                <td data-label="ถอนได้">{{ $earning->available_at ? $earning->available_at->format('d/m/Y') : '-' }}</td>
                                <td data-label="วันที่" class="whitespace-nowrap"><span>{{ $earning->created_at->format('d/m/Y') }}<span class="sub">{{ $earning->created_at->format('H:i') }} น.</span></span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    {{ $earnings->links('components.royal.pagination') }}
</div>
@endsection
