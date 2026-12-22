{{-- รายงาน Crypto/TPIX --}}
@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'รายงาน Crypto/TPIX')

@section('content')
@include('admin.unified-reports._head', ['title' => 'รายงาน Crypto/TPIX', 'icon' => 'fa-coins', 'sub' => 'ธุรกรรมและปริมาณ', 'type' => 'crypto'])

@php
    $s = $report['summary'] ?? [];
    $types = collect($report['transaction_types'] ?? []);
    $typeLabels = ['deposit' => 'ฝาก', 'withdrawal' => 'ถอน', 'transfer' => 'โอน', 'buy' => 'ซื้อ', 'sell' => 'ขาย', 'swap' => 'แลกเปลี่ยน', 'reward' => 'รางวัล', 'stake' => 'Stake', 'unstake' => 'Unstake'];
    $typeName = fn ($row) => $typeLabels[data_get($row, 'type')] ?? (data_get($row, 'type') ?: '—');
@endphp

<div class="space-y-4 md:space-y-5">
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 md:gap-4">
        <x-royal.kpi label="ธุรกรรมทั้งหมด" icon="fa-right-left" :value="number_format($s['total_transactions'] ?? 0)" />
        <x-royal.kpi label="ปริมาณรวม" icon="fa-coins" tone="warning" :value="number_format($s['total_volume'] ?? 0, 8)" />
    </div>

    <div class="grid xl:grid-cols-2 gap-4 md:gap-5">
        @include('admin.unified-reports._chart', ['title' => 'จำนวนธุรกรรมตามประเภท', 'icon' => 'fa-chart-bar', 'cfg' => [
            'type' => 'bar', 'horizontal' => true,
            'labels' => $types->map($typeName)->all(),
            'series' => [['label' => 'ธุรกรรม', 'data' => $types->map(fn ($r) => data_get($r, 'count', 0))->all(), 'color' => '--tr-chart']],
        ]])

        <x-royal.card title="ประเภทธุรกรรม" icon="fa-list" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ประเภท</th><th class="num">ธุรกรรม</th><th class="num">ปริมาณ</th></tr></thead>
                    <tbody>
                        @forelse($types as $row)
                            <tr>
                                <td data-label="ประเภท">{{ $typeName($row) }}</td>
                                <td data-label="ธุรกรรม" class="num">{{ number_format(data_get($row, 'count', 0)) }}</td>
                                <td data-label="ปริมาณ" class="num">{{ number_format(data_get($row, 'total', 0), 8) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="full"><x-royal.empty /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-royal.card>
    </div>
</div>
@endsection
