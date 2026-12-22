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
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="ธุรกรรมวันนี้" :value="number_format($stats['total_today'])" icon="fa-chart-column" tone="info" />
        <x-royal.kpi label="ยอดวันนี้" :value="'฿'.number_format($stats['volume_today'], 2)" icon="fa-coins" tone="success" />
        <x-royal.kpi label="รอดำเนินการ" :value="number_format($stats['total_pending'])" icon="fa-clock" tone="warning" />
        <x-royal.kpi label="ล้มเหลว" :value="number_format($stats['total_failed'])" icon="fa-circle-xmark" tone="danger" />
    </div>

    <form method="GET" action="{{ route('admin.wallet.all-transactions') }}" class="tr-card tr-filter grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6" aria-label="กรองข้อมูล">
        @if(request('wallet_id')){{-- มาจากหน้ากระเป๋าใบเดียว: กรองซ้ำแล้วยังอยู่ที่ใบเดิม --}}
            <input type="hidden" name="wallet_id" value="{{ request('wallet_id') }}">
        @endif
        <div>
            <label for="f_search" class="tr-label">ค้นหา</label>
            <input id="f_search" type="text" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="รหัส, ชื่อ, อีเมล..." class="tr-input">
        </div>
        <div>
            <label for="f_type" class="tr-label">ประเภท</label>
            <select id="f_type" name="type" class="tr-select">
                <option value="">ทั้งหมด</option>
                @foreach($transactionTypes as $key => $label)
                    <option value="{{ $key }}" {{ ($filters['type'] ?? '') == $key ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="f_status" class="tr-label">สถานะ</label>
            <select id="f_status" name="status" class="tr-select">
                <option value="">ทั้งหมด</option>
                <option value="completed" {{ ($filters['status'] ?? '') == 'completed' ? 'selected' : '' }}>สำเร็จ</option>
                <option value="pending" {{ ($filters['status'] ?? '') == 'pending' ? 'selected' : '' }}>รอดำเนินการ</option>
                <option value="failed" {{ ($filters['status'] ?? '') == 'failed' ? 'selected' : '' }}>ล้มเหลว</option>
                <option value="cancelled" {{ ($filters['status'] ?? '') == 'cancelled' ? 'selected' : '' }}>ยกเลิก</option>
            </select>
        </div>
        <div>
            <label for="f_from" class="tr-label">จากวันที่</label>
            <input id="f_from" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="tr-input">
        </div>
        <div>
            <label for="f_to" class="tr-label">ถึงวันที่</label>
            <input id="f_to" type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="tr-input">
        </div>
        <div class="flex gap-2">
            <button type="submit" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
            <a href="{{ route('admin.wallet.all-transactions') }}" class="tr-btn">ล้าง</a>
        </div>
    </form>

    <section class="tr-card">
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
                            <td data-label="วันที่" class="whitespace-nowrap">{{ $transaction->created_at->format('d/m/Y H:i') }}</td>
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
