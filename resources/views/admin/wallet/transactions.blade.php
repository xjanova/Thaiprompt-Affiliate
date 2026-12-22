@extends('layouts.admin-royal')

@section('title', 'ประวัติธุรกรรม')

@php
    $typeIcons = [
        'deposit' => 'fa-money-bill-wave', 'withdrawal' => 'fa-money-bill-transfer', 'transfer_in' => 'fa-arrow-down', 'transfer_out' => 'fa-arrow-up',
        'commission' => 'fa-coins', 'refund' => 'fa-rotate-left', 'fee' => 'fa-credit-card', 'bonus' => 'fa-gift', 'cashback' => 'fa-percent',
    ];
@endphp

@section('content')
<x-royal.page-header title="ประวัติธุรกรรมทั้งหมด" icon="fa-receipt" :sub="'กระเป๋าเงิน: '.$wallet->wallet_address" :back="route('admin.wallet.index')" />

<div class="space-y-4 md:space-y-5">
    @php
        $status = (string) request('status');
        $keepQuery = request()->except(['status', 'page']);
        $tabs = [['label' => 'ทั้งหมด', 'href' => route('admin.wallet.transactions', $keepQuery), 'active' => $status === '', 'count' => $statusCounts->sum(), 'icon' => 'fa-list']];
        foreach (['completed' => ['สำเร็จ', 'fa-circle-check'], 'pending' => ['รอดำเนินการ', 'fa-clock'], 'failed' => ['ล้มเหลว', 'fa-circle-xmark']] as $key => $meta) {
            $tabs[] = ['label' => $meta[0], 'href' => route('admin.wallet.transactions', $keepQuery + ['status' => $key]), 'active' => $status === $key, 'count' => (int) ($statusCounts[$key] ?? 0), 'icon' => $meta[1]];
        }
    @endphp

    <section class="tr-card">
        <x-royal.tabs label="สถานะธุรกรรม" :items="$tabs" />
        <x-royal.toolbar :action="route('admin.wallet.transactions')" :keep="['status']">
            <select name="type" class="tr-select" aria-label="ประเภท">
                <option value="">ทุกประเภท</option>
                @foreach(['deposit' => 'ฝากเงิน', 'withdrawal' => 'ถอนเงิน', 'transfer_in' => 'รับโอน', 'transfer_out' => 'โอนออก', 'commission' => 'คอมมิชชั่น'] as $key => $label)
                    <option value="{{ $key }}" {{ request('type') == $key ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
            <input type="date" name="date_from" value="{{ request('date_from') }}" class="tr-input" aria-label="จากวันที่" title="จากวันที่">
            <input type="date" name="date_to" value="{{ request('date_to') }}" class="tr-input" aria-label="ถึงวันที่" title="ถึงวันที่">
        </x-royal.toolbar>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>ID ธุรกรรม</th><th>ประเภท</th><th class="num">จำนวน</th><th class="num">ยอดก่อน</th><th class="num">ยอดหลัง</th><th>รายละเอียด</th><th>สถานะ</th><th>วันที่</th></tr></thead>
                <tbody>
                    @forelse($transactions as $transaction)
                        <tr>
                            <td data-label="ID ธุรกรรม"><span class="tr-code">{{ $transaction->transaction_id }}</span></td>
                            <td data-label="ประเภท" class="whitespace-nowrap">
                                <span><i class="fas {{ $typeIcons[$transaction->type] ?? 'fa-receipt' }} w-5 text-center text-tr-gold-ink" aria-hidden="true"></i> {{ $transaction->type_label }}</span>
                            </td>
                            <td data-label="จำนวน" class="num"><b class="{{ in_array($transaction->type, ['deposit', 'transfer_in', 'commission', 'bonus', 'refund', 'cashback']) ? 'text-tr-success' : 'text-tr-danger' }}">{{ $transaction->formatted_amount }}</b></td>
                            <td data-label="ยอดก่อน" class="num">฿{{ number_format($transaction->balance_before, 2) }}</td>
                            <td data-label="ยอดหลัง" class="num">฿{{ number_format($transaction->balance_after, 2) }}</td>
                            <td data-label="รายละเอียด">
                                <span>{{ $transaction->description }}
                                @if($transaction->related_wallet_id)
                                    <span class="sub">
                                        {{ in_array($transaction->type, ['transfer_in']) ? 'จาก:' : 'ไปยัง:' }}
                                        {{ $transaction->relatedWallet->wallet_address ?? 'N/A' }}
                                    </span>
                                @endif
                                </span>
                            </td>
                            <td data-label="สถานะ"><x-royal.status :value="$transaction->status" :label="$transaction->status_label" /></td>
                            <td data-label="วันที่" class="whitespace-nowrap"><span>{{ $transaction->created_at->format('d/m/Y') }}<span class="sub">{{ $transaction->created_at->format('H:i') }} น.</span></span></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="full"><x-royal.empty icon="fa-inbox" title="ไม่พบธุรกรรม" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $transactions->links('components.royal.pagination') }}
</div>
@endsection
