@extends('layouts.admin-v3')

@section('title', $pageTitle ?? 'Revenue Reports')

@section('content')
<div class="">
    <div class="">
        {{-- Header --}}
        <div class="mb-8">
            <div class="flex justify-between items-center">
                <div>
                    <h1 class="text-2xl font-bold text-white mb-2 flex items-center gap-3">
                        <i class="fas fa-file-alt text-tr-gold"></i>
                        {{ $pageTitle ?? 'Revenue Reports' }}
                    </h1>
                    <p class="text-white/60">รายงานรายได้และรายจ่ายของ Platform</p>
                </div>
                <div class="flex gap-3">
                    <a href="{{ route('admin.platform-revenue.index') }}"
                       class="px-4 py-2 border border-white/30 rounded-xl text-white hover:bg-white/20 transition bg-white/15">
                        <i class="fas fa-arrow-left mr-2"></i>กลับ
                    </a>
                </div>
            </div>
        </div>

        {{-- Filters --}}
        <div class="rounded-xl p-6 border border-white/20 mb-8 bg-white/15">
            <form method="GET" class="flex flex-wrap gap-4 items-end">
                <div>
                    <label class="block text-white/60 text-sm mb-2">ช่วงเวลา</label>
                    <select name="period" class="border border-tr-border rounded-xl px-4 py-2 text-tr-ink bg-white/15">
                        <option value="monthly" {{ $period === 'monthly' ? 'selected' : '' }}>รายเดือน</option>
                        <option value="daily" {{ $period === 'daily' ? 'selected' : '' }}>รายวัน</option>
                    </select>
                </div>
                <div>
                    <label class="block text-white/60 text-sm mb-2">ปี</label>
                    <select name="year" class="border border-tr-border rounded-xl px-4 py-2 text-tr-ink bg-white/15">
                        @for($y = now()->year; $y >= now()->year - 5; $y--)
                            <option value="{{ $y }}" {{ $year == $y ? 'selected' : '' }}>{{ $y }}</option>
                        @endfor
                    </select>
                </div>
                @if($period === 'daily')
                <div>
                    <label class="block text-white/60 text-sm mb-2">เดือน</label>
                    <select name="month" class="border border-tr-border rounded-xl px-4 py-2 text-tr-ink bg-white/15">
                        @for($m = 1; $m <= 12; $m++)
                            <option value="{{ $m }}" {{ $month == $m ? 'selected' : '' }}>
                                {{ \Carbon\Carbon::create(null, $m)->locale('th')->monthName }}
                            </option>
                        @endfor
                    </select>
                </div>
                @endif
                <button type="submit" class="px-6 py-2 rounded-xl text-white hover:opacity-90 transition bg-tr-success-fill">
                    <i class="fas fa-search mr-2"></i>ค้นหา
                </button>
            </form>
        </div>

        {{-- Summary Cards --}}
        <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
            <div class="rounded-xl p-6 border border-tr-success bg-tr-success-soft">
                <div class="text-tr-muted text-sm mb-1">รายได้รวม (ปี {{ $year }})</div>
                <div class="text-3xl font-bold text-tr-success">฿{{ number_format($summary['income'] ?? 0, 2) }}</div>
            </div>
            <div class="rounded-xl p-6 border border-tr-danger bg-tr-danger-soft">
                <div class="text-tr-muted text-sm mb-1">รายจ่ายรวม (ปี {{ $year }})</div>
                <div class="text-3xl font-bold text-tr-danger">฿{{ number_format($summary['expense'] ?? 0, 2) }}</div>
            </div>
            <div class="rounded-xl p-6 border border-tr-info bg-tr-info-soft">
                <div class="text-tr-muted text-sm mb-1">กำไรสุทธิ (ปี {{ $year }})</div>
                <div class="text-3xl font-bold {{ ($summary['net'] ?? 0) >= 0 ? 'text-tr-info' : 'text-tr-danger' }}">
                    ฿{{ number_format($summary['net'] ?? 0, 2) }}
                </div>
            </div>
            <div class="rounded-xl p-6 border border-tr-gold-line bg-tr-raised">
                <div class="text-tr-muted text-sm mb-1">จำนวน Transactions</div>
                <div class="text-3xl font-bold text-tr-gold-ink">{{ number_format($summary['transaction_count'] ?? 0) }}</div>
            </div>
        </div>

        {{-- Reports Table --}}
        <div class="rounded-xl border border-white/20 overflow-hidden bg-white/15">
            <div class="p-6 border-b border-white/10">
                <h2 class="text-xl font-bold text-white">
                    @if($period === 'daily')
                        รายงานรายวัน - {{ \Carbon\Carbon::create($year, $month)->locale('th')->monthName }} {{ $year }}
                    @else
                        รายงานรายเดือน - ปี {{ $year }}
                    @endif
                </h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-white/15">
                        <tr>
                            <th class="px-6 py-4 text-left text-white/60 text-sm font-medium">
                                {{ $period === 'daily' ? 'วันที่' : 'เดือน' }}
                            </th>
                            <th class="px-6 py-4 text-right text-white/60 text-sm font-medium">รายได้</th>
                            <th class="px-6 py-4 text-right text-white/60 text-sm font-medium">รายจ่าย</th>
                            <th class="px-6 py-4 text-right text-white/60 text-sm font-medium">กำไรสุทธิ</th>
                            <th class="px-6 py-4 text-right text-white/60 text-sm font-medium">Transactions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/10">
                        @forelse($reports as $report)
                        <tr class="hover:bg-white/20 transition">
                            <td class="px-6 py-4 text-white">
                                @if($period === 'daily')
                                    {{ \Carbon\Carbon::parse($report['date'])->locale('th')->format('j M Y') }}
                                @else
                                    {{ $report['month_name'] ?? '' }}
                                @endif
                            </td>
                            <td class="px-6 py-4 text-right text-tr-gold font-medium">
                                ฿{{ number_format($report['income'] ?? 0, 2) }}
                            </td>
                            <td class="px-6 py-4 text-right text-tr-gold font-medium">
                                ฿{{ number_format($report['expense'] ?? 0, 2) }}
                            </td>
                            <td class="px-6 py-4 text-right font-medium {{ ($report['net'] ?? 0) >= 0 ? 'text-tr-gold' : 'text-tr-gold' }}">
                                ฿{{ number_format($report['net'] ?? 0, 2) }}
                            </td>
                            <td class="px-6 py-4 text-right text-white/60">
                                {{ number_format($report['transaction_count'] ?? 0) }}
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="px-6 py-12 text-center text-white/40">
                                <i class="fas fa-inbox text-4xl mb-3"></i>
                                <p>ไม่พบข้อมูลรายงาน</p>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                    @if(count($reports) > 0)
                    <tfoot class="border-t border-white/20 bg-white/15">
                        <tr>
                            <td class="px-6 py-4 text-white font-bold">รวมทั้งหมด</td>
                            <td class="px-6 py-4 text-right text-tr-gold font-bold">
                                ฿{{ number_format(collect($reports)->sum('income'), 2) }}
                            </td>
                            <td class="px-6 py-4 text-right text-tr-gold font-bold">
                                ฿{{ number_format(collect($reports)->sum('expense'), 2) }}
                            </td>
                            <td class="px-6 py-4 text-right font-bold {{ collect($reports)->sum('net') >= 0 ? 'text-tr-gold' : 'text-tr-gold' }}">
                                ฿{{ number_format(collect($reports)->sum('net'), 2) }}
                            </td>
                            <td class="px-6 py-4 text-right text-white/60 font-bold">
                                {{ number_format(collect($reports)->sum('transaction_count')) }}
                            </td>
                        </tr>
                    </tfoot>
                    @endif
                </table>
            </div>
        </div>

        {{-- Wallet Breakdown (if available) --}}
        @if(isset($summary['by_wallet']) && count($summary['by_wallet']) > 0)
        <div class="mt-8 rounded-xl border border-white/20 overflow-hidden bg-white/15">
            <div class="p-6 border-b border-white/10">
                <h2 class="text-xl font-bold text-white">รายได้แยกตาม Wallet (ปี {{ $year }})</h2>
            </div>
            <div class="p-6">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                    @foreach($summary['by_wallet'] as $slug => $amount)
                    <div class="rounded-xl p-4 bg-white/15">
                        <div class="text-white/60 text-sm mb-1">{{ ucfirst(str_replace('_', ' ', $slug)) }}</div>
                        <div class="text-xl font-bold text-white">฿{{ number_format($amount, 2) }}</div>
                    </div>
                    @endforeach
                </div>
            </div>
        </div>
        @endif
    </div>
</div>
@endsection
