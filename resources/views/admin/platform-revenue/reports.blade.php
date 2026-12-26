@extends('layouts.admin-royal')

@section('title', 'รายงานรายได้แพลตฟอร์ม')

@section('content')
@php
    $trMonth = fn ($m) => \Carbon\Carbon::create(2000, (int) $m, 1)->locale('th')->monthName;
    $trRows = collect($reports);
    $trWalletName = ['fee' => 'ค่า Fee', 'vat' => 'VAT', 'mlm_pool' => 'กองทุนสายงาน'];
@endphp
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="รายงานรายได้แพลตฟอร์ม" icon="fa-chart-line" sub="รายได้และรายจ่ายของแพลตฟอร์ม" :back="route('admin.platform-revenue.index')">
        <a href="{{ route('admin.platform-revenue.reports.export') }}" class="tr-btn" title="ส่งออกรายการของเดือนปัจจุบัน"><i class="fas fa-file-export" aria-hidden="true"></i>ส่งออก CSV เดือนนี้</a>
    </x-royal.page-header>

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.platform-revenue.reports')">
            <select name="period" class="tr-select" aria-label="ช่วงเวลา">
                <option value="monthly" @selected($period === 'monthly')>รายเดือน</option>
                <option value="daily" @selected($period === 'daily')>รายวัน</option>
            </select>
            <select name="year" class="tr-select" aria-label="ปี">
                @for($y = now()->year; $y >= now()->year - 5; $y--)
                    <option value="{{ $y }}" @selected($year == $y)>{{ $y }}</option>
                @endfor
            </select>
            @if($period === 'daily')
                <select name="month" class="tr-select" aria-label="เดือน">
                    @for($m = 1; $m <= 12; $m++)
                        <option value="{{ $m }}" @selected($month == $m)>{{ $trMonth($m) }}</option>
                    @endfor
                </select>
            @endif
        </x-royal.toolbar>
    </section>

    <x-royal.stats :items="[
        ['label' => 'รายได้รวม ปี '.$year, 'value' => '฿'.number_format($summary['income'] ?? 0, 2), 'icon' => 'fa-arrow-trend-up', 'tone' => 'success'],
        ['label' => 'รายจ่ายรวม ปี '.$year, 'value' => '฿'.number_format($summary['expense'] ?? 0, 2), 'icon' => 'fa-arrow-trend-down', 'tone' => 'danger'],
        ['label' => 'จำนวนธุรกรรม', 'value' => number_format($summary['transaction_count'] ?? 0), 'unit' => 'รายการ', 'icon' => 'fa-list'],
    ]" />

    <div class="tr-report">
    <x-royal.card :title="$period === 'daily' ? 'รายงานรายวัน '.$trMonth($month).' '.$year : 'รายงานรายเดือน ปี '.$year" icon="fa-table" :flush="true">
        <p class="tr-hero px-4 md:px-[22px] pt-3"><span>กำไรสุทธิ ปี {{ $year }}</span><b class="{{ ($summary['net'] ?? 0) < 0 ? 'text-tr-danger' : '' }}">฿{{ number_format($summary['net'] ?? 0, 2) }}</b></p>
        @if($trRows->isEmpty())
            <x-royal.empty title="ไม่พบข้อมูลรายงาน" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>{{ $period === 'daily' ? 'วันที่' : 'เดือน' }}</th><th class="num">รายได้</th><th class="num">รายจ่าย</th><th class="num">กำไรสุทธิ</th><th class="num">ธุรกรรม</th></tr></thead>
                    <tbody>
                        @foreach($trRows as $report)
                            <tr>
                                <td data-label="{{ $period === 'daily' ? 'วันที่' : 'เดือน' }}">{{ $period === 'daily' ? \Carbon\Carbon::parse($report['date'])->locale('th')->isoFormat('D MMM YYYY') : $trMonth($report['month']) }}</td>
                                <td data-label="รายได้" class="num">฿{{ number_format($report['income'] ?? 0, 2) }}</td>
                                <td data-label="รายจ่าย" class="num">฿{{ number_format($report['expense'] ?? 0, 2) }}</td>
                                <td data-label="กำไรสุทธิ" class="num"><b class="{{ ($report['net'] ?? 0) < 0 ? 'text-tr-danger' : '' }}">฿{{ number_format($report['net'] ?? 0, 2) }}</b></td>
                                <td data-label="ธุรกรรม" class="num">{{ number_format($report['transaction_count'] ?? 0) }}</td>
                            </tr>
                        @endforeach
                        <tr class="bg-tr-raised">
                            <td data-label="สรุป"><b>รวมทั้งหมด</b></td>
                            <td data-label="รายได้" class="num"><b>฿{{ number_format($trRows->sum('income'), 2) }}</b></td>
                            <td data-label="รายจ่าย" class="num"><b>฿{{ number_format($trRows->sum('expense'), 2) }}</b></td>
                            <td data-label="กำไรสุทธิ" class="num"><b class="{{ $trRows->sum('net') < 0 ? 'text-tr-danger' : '' }}">฿{{ number_format($trRows->sum('net'), 2) }}</b></td>
                            <td data-label="ธุรกรรม" class="num"><b>{{ number_format($trRows->sum('transaction_count')) }}</b></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        @endif
    </x-royal.card>

        <x-royal.card :title="'รายได้แยกตามกระเป๋า ปี '.$year" icon="fa-wallet" flush>
            @if(isset($summary['by_wallet']) && count($summary['by_wallet']) > 0)
                <ul class="tr-list">
                    @foreach($summary['by_wallet'] as $slug => $amount)
                        <li><div>
                            <i class="fas fa-wallet" aria-hidden="true"></i>
                            <span>{{ $trWalletName[$slug] ?? ucfirst(str_replace('_', ' ', $slug)) }}</span>
                            <b>฿{{ number_format($amount, 2) }}</b>
                        </div></li>
                    @endforeach
                </ul>
            @else
                <x-royal.empty title="ไม่มีรายได้แยกตามกระเป๋า" icon="fa-wallet" />
            @endif
            @if(($summary['withheld_tax'] ?? 0) > 0)
                <p class="px-4 pt-3 text-sm text-tr-muted">ภาษีหัก ณ ที่จ่ายที่รอนำส่ง <b class="tr-num text-tr-ink">฿{{ number_format($summary['withheld_tax'], 2) }}</b> ไม่นับเป็นรายได้</p>
            @endif
            <div class="p-4"><div class="tr-total"><span class="text-tr-muted">กำไรสุทธิ ปี {{ $year }}</span><b>฿{{ number_format($summary['net'] ?? 0, 2) }}</b></div></div>
        </x-royal.card>
    </div>
</div>
@endsection
