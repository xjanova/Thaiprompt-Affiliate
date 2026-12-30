{{-- รายงานการเงิน/กระเป๋าเงิน --}}
@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'รายงานการเงิน')

@section('content')
@include('admin.unified-reports._head', ['title' => 'รายงานการเงิน', 'icon' => 'fa-wallet', 'sub' => 'กระเป๋าเงิน การฝากและการถอน', 'type' => 'finance'])

@php
    $s = $report['summary'] ?? [];
    $net = $s['net_flow'] ?? 0;
    $flow = collect($report['daily_flow'] ?? []);
    $typeLabels = ['deposit' => 'เงินเข้า (เติมเงิน ขายของ ค่ารอบ แคชแบ็ก)', 'withdrawal' => 'เงินออก (ถอนและจ่ายค่าของ)', 'withdraw' => 'ถอน', 'transfer' => 'โอน', 'transfer_in' => 'รับโอน', 'transfer_out' => 'โอนออก', 'commission' => 'คอมมิชชั่น', 'payment' => 'ชำระเงิน', 'purchase' => 'ซื้อสินค้า', 'refund' => 'คืนเงิน', 'bonus' => 'โบนัส', 'fee' => 'ค่าธรรมเนียม'];
@endphp

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'ยอดคงเหลือรวม', 'value' => '฿'.number_format($s['total_balance'] ?? 0, 2), 'icon' => 'fa-wallet'],
        ['label' => 'สมาชิกเติมเงิน', 'value' => '฿'.number_format($s['total_deposits'] ?? 0, 2), 'icon' => 'fa-arrow-down', 'tone' => 'success'],
        ['label' => 'โอนถอนให้แล้ว', 'value' => '฿'.number_format($s['total_withdrawals'] ?? 0, 2), 'icon' => 'fa-arrow-up', 'tone' => 'danger'],
        ['label' => 'เข้าลบออก', 'value' => '฿'.number_format($net, 2), 'icon' => 'fa-scale-balanced', 'tone' => $net >= 0 ? 'success' : 'danger', 'note' => 'เงินเติมลบเงินถอน'],
    ]" />

    <div class="tr-report">
        @include('admin.unified-reports._chart', ['title' => 'เงินเติมเข้าและถอนออก', 'icon' => 'fa-chart-column', 'cfg' => [
            'type' => 'bar', 'money' => true,
            'labels' => $flow->pluck('date')->all(),
            'series' => [
                ['label' => 'ฝาก', 'data' => $flow->pluck('deposits')->all(), 'color' => '--tr-success'],
                ['label' => 'ถอน', 'data' => $flow->pluck('withdrawals')->all(), 'color' => '--tr-danger'],
            ],
        ]])

        <x-royal.card title="รายการในกระเป๋าทั้งหมด" icon="fa-list" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ประเภท</th><th class="num">รายการ</th><th class="num">ยอดรวม</th></tr></thead>
                    <tbody>
                        @forelse(($report['transaction_types'] ?? []) as $row)
                            <tr>
                                <td data-label="ประเภท">{{ $typeLabels[data_get($row, 'type')] ?? data_get($row, 'type', '—') }}</td>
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

    <div class="grid gap-4 md:gap-5">
        <x-royal.card title="กระเป๋าเงินยอดสูงสุด" icon="fa-trophy" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>#</th><th>สมาชิก</th><th class="num">ยอดคงเหลือ</th></tr></thead>
                    <tbody>
                        @forelse(($report['top_wallets'] ?? []) as $i => $wallet)
                            <tr>
                                <td data-label="#">{{ $i + 1 }}</td>
                                <td data-label="สมาชิก">{{ data_get($wallet, 'user.name') ?? '—' }}</td>
                                <td data-label="ยอดคงเหลือ" class="num">฿{{ number_format(data_get($wallet, 'balance', 0), 2) }}</td>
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
