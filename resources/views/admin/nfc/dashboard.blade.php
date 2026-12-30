@extends('layouts.admin-royal')

@section('title', 'NFC Dashboard')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="แดชบอร์ดบัตร NFC" icon="fa-gauge-high" sub="ภาพรวมระบบบัตร NFC Tap-to-Pay" class="!mb-0">
        <a href="{{ route('admin.nfc-cards.index') }}" class="tr-btn"><i class="fas fa-credit-card" aria-hidden="true"></i> จัดการบัตร</a>
        <a href="{{ route('admin.nfc-cards.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> ออกบัตรใหม่</a>
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6 gap-3 md:gap-4">
        <x-royal.kpi label="บัตรทั้งหมด" :value="number_format($totalCards)" icon="fa-credit-card" :href="route('admin.nfc-cards.index')" />
        <x-royal.kpi label="บัตรใช้งาน" :value="number_format($activeCards)" icon="fa-circle-check" tone="success" />
        <x-royal.kpi label="บัตรถูกบล็อก" :value="number_format($blockedCards)" icon="fa-ban" tone="danger" />
        <x-royal.kpi label="ยอดเงินรวม" :value="'฿'.number_format($totalBalance, 2)" icon="fa-wallet" />
        <x-royal.kpi label="ธุรกรรมวันนี้" :value="number_format($todayTransactions)" icon="fa-right-left" />
        <x-royal.kpi label="จ่ายด้วยบัตรวันนี้" :value="'฿'.number_format($todayVolume, 2)" icon="fa-chart-line" />
    </div>

    <x-royal.card title="แนวโน้ม 7 วันล่าสุด" icon="fa-chart-line">
        @if($weeklyStats->isEmpty())
            <x-royal.empty icon="fa-chart-line" title="ยังไม่มีธุรกรรมใน 7 วันล่าสุด" />
        @else
            <div class="relative h-72"><canvas id="weeklyTrendChart" aria-label="กราฟจำนวนธุรกรรมและยอดเงิน 7 วัน" role="img"></canvas></div>
        @endif
    </x-royal.card>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4 md:gap-5 items-start">
        <x-royal.card :title="'ยอดเงินต่ำกว่า ฿500 ('.$lowBalanceCards->count().' บัตร)'" icon="fa-triangle-exclamation" flush>
            @if($lowBalanceCards->isEmpty())
                <x-royal.empty icon="fa-circle-check" title="ไม่มีบัตรที่มียอดเงินต่ำ" />
            @else
                <div class="tr-table-wrap"><table class="tr-table">
                    <thead><tr><th>ผู้ใช้</th><th>บัตร</th><th class="num">ยอดเงิน</th><th class="act">จัดการ</th></tr></thead>
                    <tbody>
                        @foreach($lowBalanceCards as $card)
                            <tr>
                                <td data-label="ผู้ใช้">{{ $card->user?->name ?? 'ยังไม่จับคู่' }}@if($card->user)<span class="sub">{{ $card->user->email }}</span>@endif</td>
                                <td data-label="บัตร">{{ $card->card_name ?: '-' }}<span class="sub">{{ $card->masked_card_number }}</span></td>
                                <td data-label="ยอดเงิน" class="num"><b class="{{ $card->balance < 100 ? 'text-tr-danger' : 'text-tr-warning' }}">฿{{ number_format($card->balance, 2) }}</b></td>
                                <td class="act"><a href="{{ route('admin.nfc-cards.show', $card) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดู</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </x-royal.card>

        <x-royal.card title="ธุรกรรมล่าสุด" icon="fa-clock-rotate-left" flush>
            <x-slot:actions><a href="{{ route('admin.nfc-transactions.index') }}" class="tr-btn tr-btn-sm">ดูทั้งหมด <i class="fas fa-arrow-right" aria-hidden="true"></i></a></x-slot:actions>
            @if($recentTransactions->isEmpty())
                <x-royal.empty icon="fa-receipt" title="ยังไม่มีธุรกรรม" />
            @else
                <div class="tr-table-wrap"><table class="tr-table">
                    <thead><tr><th>บัตร</th><th>ประเภท</th><th class="num">จำนวน</th><th>สถานะ</th><th class="act">ดู</th></tr></thead>
                    <tbody>
                        @foreach($recentTransactions as $tx)
                            <tr>
                                <td data-label="บัตร">{{ $tx->card?->card_name ?: ($tx->card?->card_number ?? '-') }}<span class="sub">{{ $tx->user?->name }} · {{ $tx->created_at->format('d/m/Y H:i') }}</span></td>
                                <td data-label="ประเภท">@include('admin.nfc._tx-type')</td>
                                <td data-label="จำนวน" class="num">@include('admin.nfc._tx-amount')</td>
                                <td data-label="สถานะ">@include('admin.nfc._tx-status')</td>
                                <td class="act"><a href="{{ route('admin.nfc-transactions.show', $tx) }}" class="tr-btn tr-btn-sm" aria-label="ดูรายละเอียดธุรกรรม" title="ดูรายละเอียด"><i class="fas fa-eye" aria-hidden="true"></i></a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </x-royal.card>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const ctx = document.getElementById('weeklyTrendChart');
    if (!ctx || typeof Chart === 'undefined') return;
    const data = @json($weeklyStats);
    // สีดึงจากธีม
    const css = (v) => getComputedStyle(document.documentElement).getPropertyValue(v).trim();
    const gold = css('--tr-gold') || '#b8902f', ink = css('--tr-ink') || '#1b2440';
    new Chart(ctx, {
        data: {
            labels: data.map(i => new Date(i.date).toLocaleDateString('th-TH', { month: 'short', day: 'numeric' })),
            datasets: [
                { type: 'line', label: 'จำนวนธุรกรรม', data: data.map(i => i.count), borderColor: ink, backgroundColor: ink, borderWidth: 2, tension: 0.3, yAxisID: 'y' },
                { type: 'bar', label: 'จ่ายด้วยบัตร (฿)', data: data.map(i => parseFloat(i.volume)), backgroundColor: gold, maxBarThickness: 48, yAxisID: 'y1' },
            ],
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            scales: {
                y: { beginAtZero: true, position: 'left', ticks: { precision: 0 } },
                y1: { beginAtZero: true, position: 'right', grid: { drawOnChartArea: false }, ticks: { callback: (v) => '฿' + v.toLocaleString('th-TH') } },
            },
        },
    });
});
</script>
@endpush
