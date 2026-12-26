@extends('layouts.admin-royal')

@section('title', 'รายได้แพลตฟอร์ม')

@section('content')
@php($trWalletIcon = ['fee' => 'fa-coins', 'vat' => 'fa-receipt', 'mlm_pool' => 'fa-users', 'admin_shop' => 'fa-store', 'admin_services' => 'fa-bell-concierge', 'refund_pool' => 'fa-rotate-left', 'withholding_tax' => 'fa-landmark'])
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="รายได้แพลตฟอร์ม" icon="fa-chart-pie" sub="ภาพรวมรายได้และการเงินของแพลตฟอร์ม">
        <a href="{{ route('admin.platform-revenue.wallets.index') }}" class="tr-btn"><i class="fas fa-wallet" aria-hidden="true"></i>กระเป๋าเงิน</a>
        <a href="{{ route('admin.platform-revenue.reports') }}" class="tr-btn"><i class="fas fa-chart-line" aria-hidden="true"></i>รายงาน</a>
        <a href="{{ route('admin.platform-revenue.transactions') }}" class="tr-btn tr-btn-primary"><i class="fas fa-list" aria-hidden="true"></i>รายการธุรกรรม</a>
    </x-royal.page-header>

    <x-royal.stats :items="[
        ['label' => 'รายได้วันนี้', 'value' => '฿'.number_format($todayStats['total'], 2), 'icon' => 'fa-arrow-trend-up', 'tone' => 'success'],
        ['label' => 'ค่า Fee เดือนนี้', 'value' => '฿'.number_format($monthlyStats['by_wallet']['fee'] ?? 0, 2), 'icon' => 'fa-coins'],
        ['label' => 'VAT เดือนนี้', 'value' => '฿'.number_format($monthlyStats['by_wallet']['vat'] ?? 0, 2), 'icon' => 'fa-receipt'],
        ['label' => 'กองทุนสายงานเดือนนี้', 'value' => '฿'.number_format($monthlyStats['by_wallet']['mlm_pool'] ?? 0, 2), 'icon' => 'fa-users'],
        ['label' => 'ภาษีหัก ณ ที่จ่ายเดือนนี้ (รอนำส่ง ไม่ใช่รายได้)', 'value' => '฿'.number_format($monthlyStats['withheld_tax'], 2), 'icon' => 'fa-landmark'],
    ]" />

    <div class="tr-report">
        <x-royal.card title="รายได้ 30 วันล่าสุด" icon="fa-chart-line">
            <p class="tr-hero"><span>รายได้รวมเดือนนี้</span><b>฿{{ number_format($monthlyStats['total'], 2) }}</b></p>
            <div class="h-80"><canvas id="revenueChart" role="img" aria-label="กราฟรายได้ 30 วันล่าสุด"></canvas></div>
        </x-royal.card>

        <x-royal.card title="ยอดในกระเป๋าแพลตฟอร์ม" icon="fa-wallet" flush>
            <ul class="tr-list">
                @foreach($wallets as $wallet)
                    <li><a href="{{ route('admin.platform-revenue.wallets.show', $wallet) }}">
                        <i class="fas {{ $trWalletIcon[$wallet->slug] ?? 'fa-piggy-bank' }}" aria-hidden="true"></i>
                        <span>{{ $wallet->name }}<small class="block tr-hint">วันนี้ +฿{{ number_format($wallet->slug === \App\Models\PlatformWallet::SLUG_WITHHOLDING_TAX ? $todayStats['withheld_tax'] : ($todayStats['by_wallet'][$wallet->slug] ?? 0), 2) }}</small></span>
                        <b>฿{{ number_format($wallet->balance, 2) }}</b><i class="fas fa-chevron-right" aria-hidden="true"></i>
                    </a></li>
                @endforeach
            </ul>
            <div class="p-4"><div class="tr-total"><span class="text-tr-muted">ยอดรวมทุกกระเป๋า</span><b>฿{{ number_format($totalBalance, 2) }}</b></div></div>
        </x-royal.card>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
        {{-- คำขอถอนเงินที่รออนุมัติ (withdrawal_requests) --}}
        <x-royal.card title="คำขอถอนเงินรออนุมัติ" icon="fa-clock">
            <x-slot:actions>
                <a href="{{ route('admin.withdrawals.index') }}" class="tr-btn tr-btn-sm">ดูทั้งหมด <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
            </x-slot:actions>
            @if($pendingPayouts->isEmpty())
                <x-royal.empty title="ไม่มีคำขอถอนเงินรออนุมัติ" icon="fa-circle-check" />
            @else
                <div class="space-y-2">
                    @foreach($pendingPayouts as $payout)
                        <a href="{{ route('admin.withdrawals.show', $payout) }}" class="flex items-center justify-between gap-3 p-3 rounded-lg border border-tr-line hover:border-tr-gold-line">
                            <span class="min-w-0">
                                <span class="block font-medium text-tr-ink truncate"><i class="fas fa-user text-tr-gold-ink mr-2" aria-hidden="true"></i>{{ $payout->user->name ?? 'User #'.$payout->user_id }}</span>
                                <span class="block text-xs text-tr-muted truncate">{{ $payout->request_id }}</span>
                            </span>
                            <span class="text-right flex-none">
                                <b class="tr-num block text-tr-ink">฿{{ number_format($payout->net_amount, 2) }}</b>
                                <span class="block text-xs text-tr-muted">{{ $payout->created_at->locale('th')->diffForHumans() }}</span>
                            </span>
                        </a>
                    @endforeach
                </div>
            @endif
            <div class="mt-4 pt-3 border-t border-tr-line flex justify-between text-sm">
                <span class="text-tr-muted">รอดำเนินการ: {{ $payoutStats['pending_count'] ?? 0 }} รายการ</span>
                <b class="tr-num text-tr-ink">฿{{ number_format($payoutStats['pending_amount'] ?? 0, 2) }}</b>
            </div>
        </x-royal.card>

        <x-royal.card title="สถานะหนี้" icon="fa-file-invoice-dollar">
            <x-slot:actions>
                <a href="{{ route('admin.platform-revenue.debts.index') }}" class="tr-btn tr-btn-sm">ดูทั้งหมด <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
            </x-slot:actions>
            <dl class="tr-dl">
                <div><dt><i class="fas fa-triangle-exclamation text-tr-danger mr-2" aria-hidden="true"></i>หนี้ค้างชำระ</dt><dd class="tr-num">{{ $debtStats['active']['count'] ?? 0 }} รายการ</dd></div>
                <div><dt><i class="fas fa-circle-check text-tr-success mr-2" aria-hidden="true"></i>ชำระแล้ว</dt><dd class="tr-num">{{ $debtStats['paid']['count'] ?? 0 }} รายการ</dd></div>
                <div><dt>ยอดหนี้คงค้าง</dt><dd class="tr-num">฿{{ number_format($debtStats['active']['amount'] ?? 0, 2) }}</dd></div>
                <div><dt>อัตราการเก็บหนี้</dt><dd class="tr-num">{{ number_format($debtStats['collection_rate'] ?? 0, 1) }}%</dd></div>
            </dl>
        </x-royal.card>
    </div>

    <x-royal.card title="ธุรกรรมล่าสุด" icon="fa-list" :flush="true">
        <x-slot:actions>
            <a href="{{ route('admin.platform-revenue.transactions') }}" class="tr-btn tr-btn-sm">ดูทั้งหมด <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
        </x-slot:actions>
        @if($recentTransactions->isEmpty())
            <x-royal.empty title="ไม่มีข้อมูล" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>กระเป๋า</th><th>ประเภท</th><th class="num">จำนวน</th><th>รายละเอียด</th><th>เวลา</th></tr></thead>
                    <tbody>
                        @foreach($recentTransactions as $tx)
                            <tr>
                                <td data-label="กระเป๋า">{{ $tx->wallet->name ?? '-' }}</td>
                                <td data-label="ประเภท">@include('admin.platform-revenue.partials.type')</td>
                                <td data-label="จำนวน" class="num">@include('admin.platform-revenue.partials.amount')</td>
                                <td data-label="รายละเอียด">{{ \Illuminate\Support\Str::limit($tx->description, 80) }}</td>
                                <td data-label="เวลา">{{ $tx->created_at->locale('th')->diffForHumans() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-royal.card>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const el = document.getElementById('revenueChart');
    if (!el || typeof Chart === 'undefined') return;
    const chartData = @json($revenueChart);
    const css = (n) => getComputedStyle(document.documentElement).getPropertyValue(n).trim();
    const line = (label, data, token) => ({ label, data, borderColor: css(token), backgroundColor: css(token), tension: 0.3, pointRadius: 2 });
    new Chart(el, {
        type: 'line',
        data: {
            labels: chartData.labels,
            datasets: [
                line('ค่า Fee', chartData.fee, '--tr-chart'),
                line('VAT', chartData.vat, '--tr-success'),
                line('กองทุนสายงาน', chartData.mlm_pool, '--tr-gold-line'),
                line('ถอนออก', chartData.payout, '--tr-danger'),
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom', labels: { color: css('--tr-muted') } } },
            scales: {
                x: { ticks: { color: css('--tr-muted') }, grid: { color: css('--tr-line') } },
                y: { ticks: { color: css('--tr-muted') }, grid: { color: css('--tr-line') } },
            },
        },
    });
});
</script>
@endpush
