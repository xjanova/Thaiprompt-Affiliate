{{-- รายงานภาพรวมผู้บริหาร: สรุปทุกระบบพร้อมกราฟและส่งออก --}}
@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'รายงานภาพรวมผู้บริหาร')

@section('content')
@include('admin.unified-reports._head', [
    'title' => 'รายงานภาพรวมผู้บริหาร', 'icon' => 'fa-chart-column', 'type' => 'executive', 'csv' => true,
    'sub' => 'ช่วงเวลา: '.($summary['period']['start'] ?? '-').' ถึง '.($summary['period']['end'] ?? '-'),
])

@php
    $users = $summary['users'] ?? [];
    $revenue = $summary['revenue'] ?? [];
    $mlm = $summary['mlm'] ?? [];
    $shop = $summary['ecommerce'] ?? [];
    $wallet = $summary['wallet'] ?? [];
    $net = $wallet['net_flow'] ?? 0;
    $revenueTrends = collect($trends['revenue'] ?? []);
    $userTrends = collect($trends['users'] ?? []);
    $sources = ['ecommerce' => 'E-commerce', 'hotel' => 'โรงแรม', 'pos' => 'POS', 'service' => 'บริการ'];
@endphp

<div class="space-y-4 md:space-y-5">
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="ผู้ใช้ทั้งหมด" icon="fa-users" tone="info" :value="number_format($users['total'] ?? 0)" :note="'+'.number_format($users['new'] ?? 0).' ใหม่'" />
        <x-royal.kpi label="รายได้รวม" icon="fa-baht-sign" tone="success" :value="'฿'.number_format($revenue['total'] ?? 0, 2)" />
        <x-royal.kpi label="Affiliates" icon="fa-people-group" :value="number_format($mlm['total_affiliates'] ?? 0)" :note="'+'.number_format($mlm['new_affiliates'] ?? 0).' ใหม่'" />
        <x-royal.kpi label="คำสั่งซื้อ" icon="fa-bag-shopping" tone="warning" :value="number_format($shop['total_orders'] ?? 0)" :note="number_format($shop['completed_orders'] ?? 0).' สำเร็จ'" />
    </div>

    <div class="grid xl:grid-cols-2 gap-4 md:gap-5">
        @include('admin.unified-reports._chart', ['title' => 'แนวโน้มรายได้', 'icon' => 'fa-chart-line', 'cfg' => [
            'type' => 'line', 'money' => true,
            'labels' => $revenueTrends->pluck('date')->all(),
            'series' => [['label' => 'รายได้', 'data' => $revenueTrends->pluck('total')->all(), 'color' => '--tr-chart']],
        ]])
        @include('admin.unified-reports._chart', ['title' => 'ผู้ใช้ใหม่', 'icon' => 'fa-user-plus', 'cfg' => [
            'type' => 'bar',
            'labels' => $userTrends->pluck('date')->all(),
            'series' => [['label' => 'ผู้ใช้ใหม่', 'data' => $userTrends->pluck('count')->all(), 'color' => '--tr-gold-line']],
        ]])
    </div>

    <div class="grid xl:grid-cols-3 gap-4 md:gap-5">
        <x-royal.card title="รายได้ตามแหล่ง" icon="fa-money-bill-trend-up" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>แหล่ง</th><th class="num">รายได้</th></tr></thead>
                    <tbody>
                        @foreach($sources as $key => $label)
                            <tr>
                                <td data-label="แหล่ง">{{ $label }}</td>
                                <td data-label="รายได้" class="num">฿{{ number_format($revenue[$key] ?? 0, 2) }}</td>
                            </tr>
                        @endforeach
                        <tr>
                            <td data-label="แหล่ง"><strong>รวม</strong></td>
                            <td data-label="รายได้" class="num"><strong>฿{{ number_format($revenue['total'] ?? 0, 2) }}</strong></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </x-royal.card>

        <x-royal.card title="คอมมิชชั่นสายงาน" icon="fa-hand-holding-dollar">
            <dl class="tr-dl">
                <div><dt>คอมมิชชั่นรวม</dt><dd class="tr-num">฿{{ number_format($mlm['total_commissions'] ?? 0, 2) }}</dd></div>
                <div><dt>จ่ายแล้ว</dt><dd class="tr-num text-tr-success">฿{{ number_format($mlm['paid_commissions'] ?? 0, 2) }}</dd></div>
                <div><dt>รอจ่าย</dt><dd class="tr-num text-tr-warning">฿{{ number_format($mlm['pending_commissions'] ?? 0, 2) }}</dd></div>
            </dl>
        </x-royal.card>

        <x-royal.card title="กระเป๋าเงิน" icon="fa-wallet">
            <dl class="tr-dl">
                <div><dt>ยอดคงเหลือรวม</dt><dd class="tr-num">฿{{ number_format($wallet['total_balance'] ?? 0, 2) }}</dd></div>
                <div><dt>ฝากรวม</dt><dd class="tr-num">฿{{ number_format($wallet['total_deposits'] ?? 0, 2) }}</dd></div>
                <div><dt>ถอนรวม</dt><dd class="tr-num">฿{{ number_format($wallet['total_withdrawals'] ?? 0, 2) }}</dd></div>
                <div><dt>Net Flow</dt><dd class="tr-num {{ $net >= 0 ? 'text-tr-success' : 'text-tr-danger' }}">฿{{ number_format($net, 2) }}</dd></div>
            </dl>
        </x-royal.card>
    </div>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="AI Bot" icon="fa-robot" tone="info" :href="route('admin.unified-reports.ai_bot', ['period' => $period])"
            :value="number_format($summary['ai_bot']['total_bots'] ?? 0)" :note="number_format($summary['ai_bot']['active_bots'] ?? 0).' ใช้งานอยู่'" />
        <x-royal.kpi label="โรงแรม" icon="fa-hotel" :href="route('admin.unified-reports.hotel', ['period' => $period])"
            :value="'฿'.number_format($summary['hotel']['total_revenue'] ?? 0, 0)" :note="number_format($summary['hotel']['total_bookings'] ?? 0).' การจอง'" />
        <x-royal.kpi label="POS" icon="fa-cash-register" :href="route('admin.unified-reports.pos', ['period' => $period])"
            :value="'฿'.number_format($summary['pos']['total_revenue'] ?? 0, 0)" :note="number_format($summary['pos']['total_transactions'] ?? 0).' ธุรกรรม'" />
        <x-royal.kpi label="Crypto/TPIX" icon="fa-coins" tone="warning" :href="route('admin.unified-reports.crypto', ['period' => $period])"
            :value="number_format($summary['crypto']['total_volume'] ?? 0, 4)" :note="number_format($summary['crypto']['total_transactions'] ?? 0).' ธุรกรรม'" />
    </div>

    <p class="tr-hint text-right">รายงานสร้างเมื่อ: {{ \Illuminate\Support\Carbon::parse($summary['generated_at'] ?? now())->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</p>
</div>
@endsection
