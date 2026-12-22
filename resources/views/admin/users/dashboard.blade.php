@extends('layouts.admin-royal')

@section('title', 'แดชบอร์ดของ ' . $user->name)

@php
    $months = $chartData->map(fn ($d) => ['month' => $d->month, 'total' => (float) $d->total, 'count' => (int) $d->count])->values();
    $max = max(1, (float) $months->max('total'));
@endphp

@section('content')
<div class="space-y-5">
    <x-royal.page-header :title="'แดชบอร์ดของ ' . $user->name" icon="fa-chart-line"
        :sub="$user->email . ' · ' . $user->getRoleDisplayName() . ' · สมาชิกตั้งแต่ ' . optional($user->created_at)->format('d/m/Y')"
        :back="route('admin.users.index')">
        <a href="{{ route('admin.users.show', $user) }}" class="tr-btn"><i class="fas fa-id-card"></i> รายละเอียดผู้ใช้</a>
    </x-royal.page-header>

    <x-royal.stats :items="[
        ['label' => 'คอมมิชชั่นทั้งหมด', 'value' => number_format($stats['total_commissions']), 'icon' => 'fa-list', 'unit' => 'รายการ'],
        ['label' => 'รอดำเนินการ', 'value' => number_format($stats['pending_commissions']), 'icon' => 'fa-clock', 'tone' => 'warning', 'unit' => 'รายการ'],
        ['label' => 'อนุมัติแล้ว', 'value' => number_format($stats['approved_commissions']), 'icon' => 'fa-circle-check', 'tone' => 'info', 'unit' => 'รายการ'],
        ['label' => 'รายได้ทั้งหมด (จ่ายแล้ว)', 'value' => '฿' . number_format($stats['total_earnings'], 2), 'icon' => 'fa-coins', 'tone' => 'success'],
    ]" />

    <div class="grid xl:grid-cols-3 gap-4 items-start">
        <x-royal.card title="คอมมิชชั่นรายเดือน" hint="(6 เดือนล่าสุด)" icon="fa-chart-column" class="xl:col-span-2">
            @if($months->isNotEmpty())
                <div class="tr-bars mt-2">
                    @foreach([1, .5] as $f)
                        <span class="grid-l" style="bottom: {{ $f * 100 }}%;"><span>฿{{ number_format($max * $f) }}</span></span>
                    @endforeach
                    @foreach($months as $m)
                        <div class="tr-bar" tabindex="0">
                            <i style="height: {{ round($m['total'] / $max * 100, 1) }}%;"></i>
                            <span class="tip">{{ $m['month'] }} · ฿{{ number_format($m['total'], 2) }} · {{ number_format($m['count']) }} รายการ</span>
                        </div>
                    @endforeach
                </div>
                <div class="tr-bars-x">
                    @foreach($months as $m)<span>{{ $m['month'] }}</span>@endforeach
                </div>
            @else
                <x-royal.empty title="ยังไม่มีข้อมูลคอมมิชชั่น" icon="fa-chart-column" />
            @endif
        </x-royal.card>

        <x-royal.card title="สถานะคอมมิชชั่น" icon="fa-list-check">
            <dl class="tr-dl">
                <div><dt><x-royal.status value="pending" /></dt><dd class="tr-num">{{ number_format($stats['pending_commissions']) }} รายการ</dd></div>
                <div><dt><x-royal.status value="approved" /></dt><dd class="tr-num">{{ number_format($stats['approved_commissions']) }} รายการ</dd></div>
                <div><dt><x-royal.status value="paid" /></dt><dd class="tr-num">{{ number_format($stats['paid_commissions']) }} รายการ · ฿{{ number_format($stats['total_earnings'], 2) }}</dd></div>
                <div><dt>ยอดรอจ่าย (รอดำเนินการ + อนุมัติแล้ว)</dt><dd class="tr-num">฿{{ number_format($stats['pending_earnings'], 2) }}</dd></div>
            </dl>
        </x-royal.card>
    </div>

    <x-royal.card title="คอมมิชชั่นล่าสุด" icon="fa-clock-rotate-left" flush>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>วันที่</th><th>ที่มา</th><th>ประเภท</th><th class="num">จำนวน</th><th>สถานะ</th></tr></thead>
                <tbody>
                    @forelse($recentCommissions as $commission)
                        <tr>
                            <td data-label="วันที่" class="tr-num">{{ optional($commission->created_at)->format('d/m/Y H:i') }}</td>
                            <td data-label="ที่มา">{{ $commission->source_type ? class_basename($commission->source_type) . ' #' . $commission->source_id : '-' }}</td>
                            <td data-label="ประเภท">{{ ucfirst($commission->type) }}</td>
                            <td data-label="จำนวน" class="num font-semibold">฿{{ number_format($commission->commission_amount, 2) }}</td>
                            <td data-label="สถานะ"><x-royal.status :value="$commission->status" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="full"><x-royal.empty title="ยังไม่มีข้อมูลคอมมิชชั่น" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-royal.card>
</div>
@endsection
