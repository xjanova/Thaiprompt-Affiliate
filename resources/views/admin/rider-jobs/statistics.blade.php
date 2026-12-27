{{--
 | สถิติงานไรเดอร์ (admin.rider-jobs.statistics) — ธีม V4 (กราฟแท่ง CSS .tp-bars ไม่ต้องโหลด Chart.js)
 | ตัวแปรจาก Admin\RiderJobController@statistics:
 |   $stats (แถว date|month, total, completed, cancelled, failed, revenue, rider_earnings, platform_fee), $topRiders (completed_jobs_count),
 |   $period daily|monthly, $startDate, $endDate, $pageTitle
--}}
@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'สถิติงานไรเดอร์')

@section('content')
@include('admin.riders.partials.v4-kit')
@php
    $labelKey = $period === 'monthly' ? 'month' : 'date';
    $rows = $stats->map(fn ($row) => [
        'label' => (string) ($row->{$labelKey} ?? ''),
        'total' => (int) $row->total,
        'completed' => (int) $row->completed,
        'cancelled' => (int) $row->cancelled,
        'failed' => (int) $row->failed,
        'revenue' => round((float) $row->revenue, 2),
        'rider_earnings' => round((float) $row->rider_earnings, 2),
        'platform_fee' => round((float) $row->platform_fee, 2),
    ])->values();
    $totalJobs = $rows->sum('total');
    $totalCompleted = $rows->sum('completed');
    $totalLost = $rows->sum('cancelled') + $rows->sum('failed');
    $totalRevenue = $rows->sum('revenue');
    $totalRider = $rows->sum('rider_earnings');
    $totalPlatform = $rows->sum('platform_fee');
    $maxJobs = max(1, (int) $rows->max(fn ($r) => max($r['completed'], $r['cancelled'] + $r['failed'])));
    $maxMoney = max(1, (float) $rows->max('revenue'));
    $shortLabel = function (string $label) use ($period) {
        try {
            return $period === 'monthly'
                ? \Illuminate\Support\Carbon::createFromFormat('Y-m', $label)->thaidate('M y')
                : \Illuminate\Support\Carbon::parse($label)->format('d/m');
        } catch (\Throwable) {
            return $label;
        }
    };
@endphp
<x-royal.page-header title="สถิติงานไรเดอร์" icon="fa-chart-line" :sub="\Illuminate\Support\Carbon::parse($startDate)->thaidate('j M Y').' – '.\Illuminate\Support\Carbon::parse($endDate)->thaidate('j M Y').' · '.($period === 'monthly' ? 'รายเดือน' : 'รายวัน')" :back="route('admin.rider-jobs.index')" />

<div class="space-y-4 md:space-y-5" x-data="{}">
    {{-- ===== ตัวกรอง ===== --}}
    <form method="GET" action="{{ route('admin.rider-jobs.statistics') }}" class="tr-card tp-card p-4 grid grid-cols-[repeat(auto-fit,minmax(min(100%,160px),1fr))] gap-3 items-end"
         >
        <label class="block">
            <span class="block text-xs text-tr-muted font-semibold mb-1.5">แสดงแบบ</span>
            <select name="period" class="tr-select">
                <option value="daily" @selected($period === 'daily')>รายวัน</option>
                <option value="monthly" @selected($period === 'monthly')>รายเดือน</option>
            </select>
        </label>
        <label class="block">
            <span class="block text-xs text-tr-muted font-semibold mb-1.5">ตั้งแต่วันที่</span>
            <input type="date" name="start_date" value="{{ $startDate }}" class="tr-input">
        </label>
        <label class="block">
            <span class="block text-xs text-tr-muted font-semibold mb-1.5">ถึงวันที่</span>
            <input type="date" name="end_date" value="{{ $endDate }}" class="tr-input">
        </label>
        <div class="flex gap-2 flex-wrap">
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-filter" aria-hidden="true"></i> แสดงผล</button>
            <a href="{{ route('admin.rider-jobs.statistics', ['start_date' => now()->subDays(6)->format('Y-m-d'), 'end_date' => now()->format('Y-m-d')]) }}" class="tr-btn">7 วัน</a>
            <a href="{{ route('admin.rider-jobs.statistics', ['period' => 'monthly', 'start_date' => now()->subMonths(11)->startOfMonth()->format('Y-m-d'), 'end_date' => now()->format('Y-m-d')]) }}" class="tr-btn">12 เดือน</a>
        </div>
    </form>

    <x-royal.stats :items="[
        ['label' => 'งานทั้งหมด', 'value' => number_format($totalJobs), 'icon' => 'fa-box'],
        ['label' => 'สำเร็จ', 'value' => number_format($totalCompleted), 'icon' => 'fa-circle-check', 'tone' => 'success', 'note' => $totalJobs > 0 ? 'อัตราสำเร็จ '.number_format($totalCompleted / $totalJobs * 100, 1).'%' : null],
        ['label' => 'ยกเลิก / ส่งไม่สำเร็จ', 'value' => number_format($totalLost), 'icon' => 'fa-ban', 'tone' => 'danger'],
        ['label' => 'ค่าส่งรวม (งานสำเร็จ)', 'value' => '฿'.number_format($totalRevenue, 2), 'icon' => 'fa-coins', 'tone' => 'info'],
        ['label' => 'ระบบหักจากค่าส่ง', 'value' => '฿'.number_format($totalPlatform, 2), 'icon' => 'fa-building', 'note' => 'จ่ายไรเดอร์ ฿'.number_format($totalRider, 2)],
    ]" />

    @if ($rows->isEmpty())
        <section class="tr-card"><x-royal.empty icon="fa-chart-column" title="ไม่มีงานไรเดอร์ในช่วงเวลาที่เลือก" /></section>
    @else
        <div class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,420px),1fr))] gap-4">
            {{-- จำนวนงาน --}}
            <div class="tr-card p-4">
                <div class="flex justify-between items-center gap-2.5 mb-3.5">
                    <div class="text-base font-semibold"><i class="fas fa-chart-column"></i> จำนวนงาน</div>
                    <div class="flex gap-2.5 text-xs text-tr-muted">
                        <span><span class="bg-tr-gold inline-block w-2.5 h-2.5 rounded-md"></span> สำเร็จ</span>
                        <span><span class="bg-tr-danger-fill text-white inline-block w-2.5 h-2.5 rounded-md"></span> ยกเลิก/ไม่สำเร็จ</span>
                    </div>
                </div>
                <div class="overflow-x-auto pb-1">
                    <div class="flex items-stretch gap-1 h-[220px]" style="min-width:{{ max(300, $rows->count() * 34) }}px">
                        @foreach ($rows as $row)
                            <div class="flex-1 flex flex-col items-center gap-1 min-w-0" title="{{ $row['label'] }}: สำเร็จ {{ $row['completed'] }} · ยกเลิก {{ $row['cancelled'] }} · ไม่สำเร็จ {{ $row['failed'] }}">
                                <div class="flex-1 w-full flex items-end justify-center gap-0.5">
                                    <i class="block w-2.5 rounded-t bg-tr-gold" style="height:{{ max(2, round($row['completed'] / $maxJobs * 100)) }}%"></i>
                                    <i class="block w-2.5 rounded-t bg-tr-danger-fill" style="height:{{ max(2, round(($row['cancelled'] + $row['failed']) / $maxJobs * 100)) }}%"></i>
                                </div>
                                <span class="text-[11px] text-tr-muted whitespace-nowrap">{{ $shortLabel($row['label']) }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            {{-- รายได้ --}}
            <div class="tr-card p-4">
                <div class="flex justify-between items-center gap-2.5 mb-3.5">
                    <div class="text-base font-semibold"><i class="fas fa-sack-dollar"></i> ค่าส่ง (งานสำเร็จ)</div>
                    <div class="flex gap-2.5 text-xs text-tr-muted">
                        <span><span class="bg-tr-gold inline-block w-2.5 h-2.5 rounded-md"></span> ค่าส่งรวม</span>
                        <span><span class="bg-tr-success-fill text-white inline-block w-2.5 h-2.5 rounded-md"></span> ไรเดอร์ได้</span>
                    </div>
                </div>
                <div class="overflow-x-auto pb-1">
                    <div class="flex items-stretch gap-1 h-[220px]" style="min-width:{{ max(300, $rows->count() * 34) }}px">
                        @foreach ($rows as $row)
                            <div class="flex-1 flex flex-col items-center gap-1 min-w-0" title="{{ $row['label'] }}: ค่าส่ง ฿{{ number_format($row['revenue'], 2) }} · ไรเดอร์ ฿{{ number_format($row['rider_earnings'], 2) }}">
                                <div class="flex-1 w-full flex items-end justify-center gap-0.5">
                                    <i class="block w-2.5 rounded-t bg-tr-gold" style="height:{{ max(2, round($row['revenue'] / $maxMoney * 100)) }}%"></i>
                                    <i class="block w-2.5 rounded-t bg-tr-success-fill" style="height:{{ max(2, round($row['rider_earnings'] / $maxMoney * 100)) }}%"></i>
                                </div>
                                <span class="text-[11px] text-tr-muted whitespace-nowrap">{{ $shortLabel($row['label']) }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        {{-- ตารางรายละเอียด --}}
        <div class="tr-card p-0 overflow-hidden">
            <div class="text-base font-semibold py-3.5 px-4"><i class="fas fa-table"></i> ตัวเลขราย{{ $period === 'monthly' ? 'เดือน' : 'วัน' }}</div>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr>
                            <th>{{ $period === 'monthly' ? 'เดือน' : 'วันที่' }}</th>
                            <th class="num">ทั้งหมด</th>
                            <th class="num">สำเร็จ</th>
                            <th class="num">ยกเลิก</th>
                            <th class="num">ไม่สำเร็จ</th>
                            <th class="num">ค่าส่งรวม</th>
                            <th class="num">ไรเดอร์ได้</th>
                            <th class="num">ระบบหัก</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows->reverse() as $row)
                            <tr>
                                <td data-label="{{ $period === 'monthly' ? 'เดือน' : 'วันที่' }}">{{ $period === 'monthly' ? $shortLabel($row['label']) : \Illuminate\Support\Carbon::parse($row['label'])->thaidate('j M Y') }}</td>
                                <td data-label="ทั้งหมด" class="num">{{ number_format($row['total']) }}</td>
                                <td data-label="สำเร็จ" class="num text-tr-success">{{ number_format($row['completed']) }}</td>
                                <td data-label="ยกเลิก" class="num">{{ number_format($row['cancelled']) }}</td>
                                <td data-label="ไม่สำเร็จ" class="num">{{ number_format($row['failed']) }}</td>
                                <td data-label="ค่าส่งรวม" class="num">฿{{ number_format($row['revenue'], 2) }}</td>
                                <td data-label="ไรเดอร์ได้" class="num">฿{{ number_format($row['rider_earnings'], 2) }}</td>
                                <td data-label="ระบบหัก" class="num">฿{{ number_format($row['platform_fee'], 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- ===== ไรเดอร์ยอดเยี่ยม ===== --}}
    <div class="tr-card p-0 overflow-hidden">
        <div class="text-base font-semibold py-3.5 px-4"><i class="fas fa-trophy text-tr-gold-ink"></i> ไรเดอร์ส่งสำเร็จมากที่สุด</div>
        @if ($topRiders->count() > 0)
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr>
                            <th>อันดับ</th>
                            <th>ไรเดอร์</th>
                            <th class="num">งานสำเร็จช่วงนี้</th>
                            <th class="num">คะแนน</th>
                            <th class="num">รายได้สะสม</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php \App\Services\Classroom\CourseHonours::prime($topRiders->pluck('user_id')); @endphp
                        @foreach ($topRiders as $index => $rider)
                            <tr>
                                <td data-label="อันดับ">@if($index < 3)<i class="fas fa-medal text-tr-gold-ink" aria-hidden="true"></i> @endif#{{ $index + 1 }}</td>
                                <td data-label="ไรเดอร์">
                                    <a href="{{ route('admin.riders.show', $rider) }}" class="tr-link">{{ $rider->full_name }}</a> <x-course-honours :user="$rider->user_id" :size="20" />
                                    <div class="text-xs text-tr-muted">{{ $rider->phone }}</div>
                                </td>
                                <td data-label="งานสำเร็จช่วงนี้" class="num"><b>{{ number_format($rider->completed_jobs_count) }}</b> งาน</td>
                                <td data-label="คะแนน" class="num"><i class="fas fa-star text-tr-gold-ink"></i> {{ number_format((float) $rider->rating, 1) }}</td>
                                <td data-label="รายได้สะสม" class="num">฿{{ number_format((float) $rider->total_earnings, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-royal.empty icon="fa-trophy" title="ยังไม่มีไรเดอร์ส่งงานสำเร็จในช่วงเวลาที่เลือก" />
        @endif
    </div>
</div>
@endsection
