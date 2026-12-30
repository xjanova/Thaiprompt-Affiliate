@extends('layouts.admin-royal')

@section('title', 'รายงานรายได้แพลตฟอร์ม')

@section('content')
@php
    use App\Services\Analytics\PlatformIncome;

    $trMonth = fn ($m) => \Carbon\Carbon::create(2000, (int) $m, 1)->locale('th')->monthName;
    $trRows = collect($reports);
    $trScope = $period === 'daily' ? $trMonth($month).' '.($year + 543) : 'ปี '.($year + 543);
    $trFrom = \Carbon\CarbonImmutable::create($year, $period === 'daily' ? $month : 1, 1);
    $trTo = $period === 'daily' ? $trFrom->endOfMonth() : $trFrom->endOfYear();
    $trBars = fn (array $values, array $labels) => collect($values)->filter(fn ($v) => abs($v) >= 0.01)->sortDesc()
        ->map(fn ($v, $k) => ['label' => $labels[$k], 'value' => ($v < 0 ? '-' : '').'฿'.number_format(abs($v), 2), 'share' => max(0, $v / max(array_merge([0.01], $summary['by_revenue'], $summary['by_cost'])) * 100)])->values()->all();
    $trEarned = $trBars($summary['by_revenue'], PlatformIncome::REVENUE_LABELS);
    $trSpent = $trBars($summary['by_cost'], PlatformIncome::COST_LABELS);
@endphp
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="รายงานรายได้แพลตฟอร์ม" icon="fa-table" sub="เฉพาะเงินที่เป็นของไทยพร้อม ไม่รวมเงินที่ถือไว้แทนคนอื่น" :back="route('admin.platform-revenue.index')">
        <a href="{{ route('admin.platform-revenue.reports.export', ['date_from' => $trFrom->toDateString(), 'date_to' => $trTo->toDateString()]) }}" class="tr-btn"><i class="fas fa-file-export" aria-hidden="true"></i>ส่งออกรายการ{{ $trScope }}</a>
    </x-royal.page-header>

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.platform-revenue.reports')">
            <select name="period" class="tr-select" aria-label="ช่วงเวลา">
                <option value="monthly" @selected($period === 'monthly')>รายเดือน</option>
                <option value="daily" @selected($period === 'daily')>รายวัน</option>
            </select>
            <select name="year" class="tr-select" aria-label="ปี">
                @for($y = now()->year; $y >= now()->year - 5; $y--)
                    <option value="{{ $y }}" @selected($year === $y)>{{ $y + 543 }}</option>
                @endfor
            </select>
            @if($period === 'daily')
                <select name="month" class="tr-select" aria-label="เดือน">
                    @for($m = 1; $m <= 12; $m++)
                        <option value="{{ $m }}" @selected($month === $m)>{{ $trMonth($m) }}</option>
                    @endfor
                </select>
            @endif
        </x-royal.toolbar>
    </section>

    <x-royal.stats :items="[
        ['label' => 'รายได้ '.$trScope, 'value' => '฿'.number_format($summary['income'], 2), 'icon' => 'fa-arrow-trend-up', 'tone' => 'success'],
        ['label' => 'จ่ายออก '.$trScope, 'value' => '฿'.number_format($summary['expense'], 2), 'icon' => 'fa-arrow-trend-down', 'tone' => 'danger'],
        ['label' => 'คงเหลือ '.$trScope, 'value' => ($summary['net'] < 0 ? '-' : '').'฿'.number_format(abs($summary['net']), 2), 'icon' => 'fa-scale-balanced', 'tone' => $summary['net'] < 0 ? 'danger' : 'info', 'note' => 'ยังไม่หักค่าเซิร์ฟเวอร์ ค่าแรง และภาษี'],
        ['label' => 'รายการในสมุดเงิน', 'value' => number_format($summary['transaction_count']), 'unit' => 'รายการ', 'icon' => 'fa-list'],
    ]" />

    <div class="tr-report">
    <x-royal.card :title="($period === 'daily' ? 'รายวัน ' : 'รายเดือน ').$trScope" icon="fa-table" :flush="true">
        @if($trRows->isEmpty())
            <x-royal.empty title="ไม่พบข้อมูลรายงาน" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>{{ $period === 'daily' ? 'วันที่' : 'เดือน' }}</th><th class="num">รายได้</th><th class="num">จ่ายออก</th><th class="num">คงเหลือ</th><th class="num">รายการ</th></tr></thead>
                    <tbody>
                        @foreach($trRows as $report)
                            <tr>
                                <td data-label="{{ $period === 'daily' ? 'วันที่' : 'เดือน' }}">{{ $report['date']->locale('th')->isoFormat($period === 'daily' ? 'D MMM' : 'MMMM') }}</td>
                                <td data-label="รายได้" class="num">฿{{ number_format($report['income'], 2) }}</td>
                                <td data-label="จ่ายออก" class="num">฿{{ number_format($report['expense'], 2) }}</td>
                                <td data-label="คงเหลือ" class="num"><b class="{{ $report['net'] < 0 ? 'text-tr-danger' : '' }}">฿{{ number_format($report['net'], 2) }}</b></td>
                                <td data-label="รายการ" class="num">{{ number_format($report['transaction_count']) }}</td>
                            </tr>
                        @endforeach
                        <tr class="bg-tr-raised">
                            <td data-label="สรุป"><b>รวมทั้งหมด</b></td>
                            <td data-label="รายได้" class="num"><b>฿{{ number_format($trRows->sum('income'), 2) }}</b></td>
                            <td data-label="จ่ายออก" class="num"><b>฿{{ number_format($trRows->sum('expense'), 2) }}</b></td>
                            <td data-label="คงเหลือ" class="num"><b class="{{ $trRows->sum('net') < 0 ? 'text-tr-danger' : '' }}">฿{{ number_format($trRows->sum('net'), 2) }}</b></td>
                            <td data-label="รายการ" class="num"><b>{{ number_format($trRows->sum('transaction_count')) }}</b></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        @endif
    </x-royal.card>

        <x-royal.card title="รายได้และจ่ายออกแยกประเภท" icon="fa-coins" flush>
            <p class="an-sub">รายได้</p>
            @if($trEarned === [])<p class="an-foot">ยังไม่มีรายได้</p>@else<x-analytics.bars :items="$trEarned" />@endif
            <p class="an-sub">จ่ายออก</p>
            @if($trSpent === [])<p class="an-foot">ยังไม่มีรายจ่าย</p>@else<x-analytics.bars :items="$trSpent" cost />@endif
            @if($summary['withheld_tax'] > 0)
                <p class="an-foot pt-3">ภาษีหัก ณ ที่จ่ายที่รอนำส่ง ฿{{ number_format($summary['withheld_tax'], 2) }} ไม่นับเป็นรายได้</p>
            @endif
        </x-royal.card>
    </div>
</div>
@endsection
