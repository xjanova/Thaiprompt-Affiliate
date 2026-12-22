@extends('layouts.admin-royal')

@section('title', 'ธุรกรรมทั้งหมด')

@php
    $typeIcons = [
        'deposit' => 'fa-money-bill-wave', 'withdrawal' => 'fa-money-bill-transfer', 'transfer_in' => 'fa-arrow-down', 'transfer_out' => 'fa-arrow-up',
        'commission' => 'fa-coins', 'refund' => 'fa-rotate-left', 'fee' => 'fa-credit-card', 'bonus' => 'fa-gift', 'cashback' => 'fa-percent',
    ];
@endphp

@section('content')
<x-royal.page-header title="ธุรกรรมทั้งหมดในระบบ" icon="fa-list" sub="ดูและจัดการธุรกรรมกระเป๋าเงินทั้งหมด" :back="route('admin.wallet.all')">
    <a href="{{ route('admin.wallet.export-transactions', request()->all()) }}" class="tr-btn"><i class="fas fa-file-arrow-down" aria-hidden="true"></i> Export CSV</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'ธุรกรรมวันนี้', 'value' => number_format($stats['total_today']), 'unit' => 'รายการ', 'icon' => 'fa-chart-column', 'tone' => 'info'],
        ['label' => 'ยอดวันนี้', 'value' => '฿'.number_format($stats['volume_today'], 2), 'icon' => 'fa-coins', 'tone' => 'success'],
        ['label' => 'รอดำเนินการ', 'value' => number_format($stats['total_pending']), 'unit' => 'รายการ', 'icon' => 'fa-clock', 'tone' => 'warning'],
        ['label' => 'ล้มเหลว', 'value' => number_format($stats['total_failed']), 'unit' => 'รายการ', 'icon' => 'fa-circle-xmark', 'tone' => 'danger'],
    ]" />

    @php
        $status = (string) ($filters['status'] ?? '');
        $keepQuery = request()->except(['status', 'page']);
        $tabs = [['label' => 'ทั้งหมด', 'href' => route('admin.wallet.all-transactions', $keepQuery), 'active' => $status === '', 'count' => $statusCounts->sum(), 'icon' => 'fa-list']];
        foreach (['completed' => ['สำเร็จ', 'fa-circle-check'], 'pending' => ['รอดำเนินการ', 'fa-clock'], 'processing' => ['กำลังดำเนินการ', 'fa-spinner'], 'failed' => ['ล้มเหลว', 'fa-circle-xmark'], 'cancelled' => ['ยกเลิก', 'fa-ban']] as $key => $meta) {
            $tabs[] = ['label' => $meta[0], 'href' => route('admin.wallet.all-transactions', $keepQuery + ['status' => $key]), 'active' => $status === $key, 'count' => (int) ($statusCounts[$key] ?? 0), 'icon' => $meta[1]];
        }
    @endphp

    <section class="tr-card">
        <x-royal.tabs label="สถานะธุรกรรม" :items="$tabs" />
        <x-royal.toolbar :action="route('admin.wallet.all-transactions')" search="search" placeholder="รหัส, ชื่อ, อีเมล..." :keep="['status']">
            {{-- มาจากหน้ากระเป๋าใบเดียว: กรองซ้ำแล้วยังอยู่ที่ใบเดิม --}}
            @if(request('wallet_id'))<input type="hidden" name="wallet_id" value="{{ request('wallet_id') }}">@endif
            @if(request('user_id'))<input type="hidden" name="user_id" value="{{ request('user_id') }}">@endif
            <select name="type" class="tr-select" aria-label="ประเภท">
                <option value="">ทุกประเภท</option>
                @foreach($transactionTypes as $key => $label)
                    <option value="{{ $key }}" {{ ($filters['type'] ?? '') == $key ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
            <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="tr-input" aria-label="จากวันที่" title="จากวันที่">
            <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="tr-input" aria-label="ถึงวันที่" title="ถึงวันที่">
        </x-royal.toolbar>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>รหัสธุรกรรม</th><th>ผู้ใช้</th><th>ประเภท</th><th class="num">จำนวนเงิน</th><th class="num">ยอดก่อน/หลัง</th><th>สถานะ</th><th>วันที่</th><th class="act">การจัดการ</th></tr></thead>
                <tbody>
                    @forelse($transactions as $transaction)
                        <tr>
                            <td data-label="รหัสธุรกรรม"><span class="tr-code">{{ Str::limit($transaction->transaction_id, 15) }}</span></td>
                            <td data-label="ผู้ใช้">
                                <span>{{ $transaction->wallet->user->name ?? 'N/A' }}<span class="sub">{{ $transaction->wallet->user->email ?? 'N/A' }}</span></span>
                            </td>
                            <td data-label="ประเภท" class="whitespace-nowrap">
                                <span><i class="fas {{ $typeIcons[$transaction->type] ?? 'fa-receipt' }} w-5 text-center text-tr-gold-ink" aria-hidden="true"></i> {{ $transaction->type_label }}</span>
                            </td>
                            <td data-label="จำนวนเงิน" class="num">
                                <b class="{{ in_array($transaction->type, ['deposit', 'transfer_in', 'commission', 'bonus', 'refund', 'cashback']) ? 'text-tr-success' : 'text-tr-danger' }}">{{ in_array($transaction->type, ['deposit', 'transfer_in', 'commission', 'bonus', 'refund', 'cashback']) ? '+' : '-' }}฿{{ number_format($transaction->amount, 2) }}</b>
                            </td>
                            <td data-label="ยอดก่อน/หลัง" class="num">
                                <span><span class="sub">฿{{ number_format($transaction->balance_before, 2) }}</span>→ ฿{{ number_format($transaction->balance_after, 2) }}</span>
                            </td>
                            <td data-label="สถานะ"><x-royal.status :value="$transaction->status" :label="$transaction->status_label" /></td>
                            <td data-label="วันที่" class="whitespace-nowrap"><span>{{ $transaction->created_at->format('d/m/Y') }}<span class="sub">{{ $transaction->created_at->format('H:i') }} น.</span></span></td>
                            <td class="act"><a href="{{ route('admin.wallet.show', $transaction->wallet_id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-wallet" aria-hidden="true"></i> ดูกระเป๋า</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="full"><x-royal.empty icon="fa-inbox" title="ไม่พบธุรกรรม" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $transactions->withQueryString()->links('components.royal.pagination') }}
</div>
@endsection
