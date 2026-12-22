{{-- รายงาน POS --}}
@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'รายงาน POS')

@section('content')
@include('admin.unified-reports._head', ['title' => 'รายงาน POS', 'icon' => 'fa-cash-register', 'sub' => 'ยอดขายหน้าร้าน', 'type' => 'pos'])

@php
    $s = $report['summary'] ?? [];
    $hours = collect($report['peak_hours'] ?? []);
    $hourLabels = $hours->map(fn ($h) => sprintf('%02d:00', data_get($h, 'hour', 0)))->all();
    $methodLabels = ['cash' => 'เงินสด', 'card' => 'บัตร', 'credit_card' => 'บัตรเครดิต', 'debit_card' => 'บัตรเดบิต', 'qr' => 'สแกน QR', 'qr_code' => 'สแกน QR', 'promptpay' => 'พร้อมเพย์', 'transfer' => 'โอนเงิน', 'bank_transfer' => 'โอนเงิน', 'wallet' => 'กระเป๋าเงิน'];
@endphp

<div class="space-y-4 md:space-y-5">
    <div class="grid grid-cols-2 xl:grid-cols-3 gap-3 md:gap-4">
        <x-royal.kpi label="ธุรกรรมทั้งหมด" icon="fa-receipt" :value="number_format($s['total_transactions'] ?? 0)" />
        <x-royal.kpi label="รายได้รวม" icon="fa-baht-sign" tone="success" :value="'฿'.number_format($s['total_revenue'] ?? 0, 2)" />
        <x-royal.kpi label="เฉลี่ย/ธุรกรรม" icon="fa-calculator" tone="info" class="col-span-2 xl:col-span-1" :value="'฿'.number_format($s['average_transaction'] ?? 0, 2)" />
    </div>

    {{-- จำนวนธุรกรรมกับยอดเงินคนละหน่วย จึงแยกเป็นสองกราฟ --}}
    <div class="grid xl:grid-cols-2 gap-4 md:gap-5">
        @include('admin.unified-reports._chart', ['title' => 'ธุรกรรมตามชั่วโมง', 'icon' => 'fa-clock', 'cfg' => [
            'type' => 'bar', 'labels' => $hourLabels,
            'series' => [['label' => 'ธุรกรรม', 'data' => $hours->map(fn ($h) => data_get($h, 'transactions', 0))->all(), 'color' => '--tr-chart']],
        ]])
        @include('admin.unified-reports._chart', ['title' => 'ยอดขายตามชั่วโมง', 'icon' => 'fa-baht-sign', 'cfg' => [
            'type' => 'bar', 'money' => true, 'labels' => $hourLabels,
            'series' => [['label' => 'ยอดขาย', 'data' => $hours->map(fn ($h) => data_get($h, 'revenue', 0))->all(), 'color' => '--tr-gold-line']],
        ]])
    </div>

    <x-royal.card title="วิธีชำระเงิน" icon="fa-credit-card" flush>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>วิธีชำระ</th><th class="num">รายการ</th><th class="num">ยอดรวม</th></tr></thead>
                <tbody>
                    @forelse(($report['payment_methods'] ?? []) as $row)
                        <tr>
                            <td data-label="วิธีชำระ">{{ $methodLabels[data_get($row, 'payment_method')] ?? data_get($row, 'payment_method') ?? '—' }}</td>
                            <td data-label="รายการ" class="num">{{ number_format(data_get($row, 'count', 0)) }}</td>
                            <td data-label="ยอดรวม" class="num">฿{{ number_format(data_get($row, 'total', 0), 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="full"><x-royal.empty /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-royal.card>
</div>
@endsection
