@extends('layouts.admin-royal')

@section('title', 'สถิติ Cashback')

@section('content')
<x-royal.page-header title="รายงานสถิติ Cashback" icon="fa-chart-line" sub="ข้อมูลและการวิเคราะห์ระบบคืนเงิน" :back="route('admin.cashback.index')" />

<div class="space-y-4 md:space-y-5">
    {{-- ช่วงวันที่ --}}
    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.cashback.statistics')">
            <input type="date" name="start_date" value="{{ $startDate ? $startDate->format('Y-m-d') : '' }}" class="tr-input" aria-label="วันที่เริ่มต้น" title="วันที่เริ่มต้น">
            <input type="date" name="end_date" value="{{ $endDate ? $endDate->format('Y-m-d') : '' }}" class="tr-input" aria-label="วันที่สิ้นสุด" title="วันที่สิ้นสุด">
        </x-royal.toolbar>
    </section>

    <x-royal.stats :items="[
        ['label' => 'คำสั่งซื้อที่มี Cashback', 'value' => number_format($stats['total_orders'] ?? 0), 'unit' => 'คำสั่งซื้อ', 'icon' => 'fa-bag-shopping', 'tone' => 'info'],
        ['label' => 'Cashback เฉลี่ย', 'value' => '฿'.number_format($stats['average_cashback'] ?? 0, 2), 'unit' => '/คำสั่งซื้อ', 'icon' => 'fa-chart-simple'],
        ['label' => 'การตั้งค่าที่ใช้งาน', 'value' => number_format($stats['active_settings'] ?? 0), 'unit' => 'รายการ', 'icon' => 'fa-gear', 'tone' => 'success'],
    ]" />

    <div class="tr-report">
    {{-- แนวโน้มรายเดือน --}}
    <x-royal.card title="แนวโน้ม Cashback รายเดือน" icon="fa-calendar" flush>
        <p class="tr-hero px-4 md:px-[22px] pt-3"><span>Cashback ที่จ่ายจริง</span><b>฿{{ number_format($stats['net_cashback'] ?? 0, 2) }}</b></p>
        @if(($stats['clawed_back'] ?? 0) > 0)<p class="tr-hint px-4 md:px-[22px]">จ่าย ฿{{ number_format($stats['total_cashback'], 2) }} ดึงกลับจากออเดอร์ที่คืนเงิน ฿{{ number_format($stats['clawed_back'], 2) }} ตารางด้านล่างเป็นยอดก่อนดึงกลับ</p>@endif
        @if(isset($stats['monthly_trend']) && count($stats['monthly_trend']) > 0)
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr><th>เดือน</th><th class="num">จำนวนคำสั่งซื้อ</th><th class="num">Cashback รวม</th><th class="num">Cashback เฉลี่ย</th></tr>
                    </thead>
                    <tbody>
                        @foreach($stats['monthly_trend'] as $month => $data)
                            <tr>
                                <td data-label="เดือน"><b>{{ $month }}</b></td>
                                <td data-label="จำนวนคำสั่งซื้อ" class="num">{{ number_format($data['count'] ?? 0) }}</td>
                                <td data-label="Cashback รวม" class="num"><b>฿{{ number_format($data['total'] ?? 0, 2) }}</b></td>
                                <td data-label="Cashback เฉลี่ย" class="num">฿{{ number_format($data['average'] ?? 0, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-royal.empty title="ยังไม่มีข้อมูลแนวโน้มรายเดือน" />
        @endif
    </x-royal.card>

    {{-- ผู้ใช้สูงสุด --}}
    <x-royal.card title="ผู้ใช้ที่ได้รับ Cashback สูงสุด" hint="(Top 10)" icon="fa-users" flush>
        @if(isset($stats['top_users']) && count($stats['top_users']) > 0)
            <ul class="tr-list">
                @foreach($stats['top_users'] as $index => $user)
                    <li><div>
                        <i class="tr-num not-italic">{{ $index + 1 }}</i>
                        <span>{{ $user['name'] ?? 'N/A' }}<small class="block tr-hint">{{ $user['email'] ?? '' }} · {{ number_format($user['count'] ?? 0) }} คำสั่งซื้อ</small></span>
                        <b>฿{{ number_format($user['total'] ?? 0, 2) }}</b>
                    </div></li>
                @endforeach
            </ul>
        @else
            <x-royal.empty title="ยังไม่มีข้อมูลผู้ใช้" icon="fa-users" />
        @endif
    </x-royal.card>
    </div>
</div>
@endsection
