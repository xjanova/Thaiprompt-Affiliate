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
    <form method="GET" class="tr-card tr-filter grid-cols-1 sm:grid-cols-2 lg:grid-cols-5">
        <div>
            <label for="f_type" class="tr-label">ประเภท</label>
            <select id="f_type" name="type" class="tr-select">
                <option value="">ทั้งหมด</option>
                <option value="deposit" {{ request('type') == 'deposit' ? 'selected' : '' }}>ฝากเงิน</option>
                <option value="withdrawal" {{ request('type') == 'withdrawal' ? 'selected' : '' }}>ถอนเงิน</option>
                <option value="transfer_in" {{ request('type') == 'transfer_in' ? 'selected' : '' }}>รับโอน</option>
                <option value="transfer_out" {{ request('type') == 'transfer_out' ? 'selected' : '' }}>โอนออก</option>
                <option value="commission" {{ request('type') == 'commission' ? 'selected' : '' }}>คอมมิชชั่น</option>
            </select>
        </div>
        <div>
            <label for="f_status" class="tr-label">สถานะ</label>
            <select id="f_status" name="status" class="tr-select">
                <option value="">ทั้งหมด</option>
                <option value="completed" {{ request('status') == 'completed' ? 'selected' : '' }}>สำเร็จ</option>
                <option value="pending" {{ request('status') == 'pending' ? 'selected' : '' }}>รอดำเนินการ</option>
                <option value="failed" {{ request('status') == 'failed' ? 'selected' : '' }}>ล้มเหลว</option>
            </select>
        </div>
        <div>
            <label for="f_from" class="tr-label">จากวันที่</label>
            <input id="f_from" type="date" name="date_from" value="{{ request('date_from') }}" class="tr-input">
        </div>
        <div>
            <label for="f_to" class="tr-label">ถึงวันที่</label>
            <input id="f_to" type="date" name="date_to" value="{{ request('date_to') }}" class="tr-input">
        </div>
        <div class="flex gap-2">
            <button type="submit" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
            <a href="{{ route('admin.wallet.transactions') }}" class="tr-btn">ล้างตัวกรอง</a>
        </div>
    </form>

    <section class="tr-card">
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
                            <td data-label="วันที่" class="whitespace-nowrap">{{ $transaction->created_at->format('d/m/Y H:i:s') }}</td>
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
