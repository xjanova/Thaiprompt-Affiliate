@extends('layouts.admin-royal')

@section('title', 'ประวัติการถอนเงิน')

@section('content')
<x-royal.page-header title="ประวัติการถอนเงิน" icon="fa-clock-rotate-left" sub="คำขอถอนเงินทุกสถานะ" />

@include('admin.wallet._nav', ['current' => 'withdrawals'])

<div class="space-y-4 md:space-y-5">
    @include('admin.wallet._scope')
    <x-royal.stats :items="[
        ['label' => 'รอดำเนินการ', 'value' => number_format($stats['pending_count']), 'unit' => 'รายการ', 'icon' => 'fa-clock', 'tone' => 'warning', 'href' => route('admin.withdrawals.pending')],
        ['label' => 'ยอดรอถอน', 'value' => '฿'.number_format($stats['pending_amount'], 2), 'icon' => 'fa-coins'],
        ['label' => 'อนุมัติวันนี้', 'value' => number_format($stats['approved_today']), 'unit' => 'รายการ', 'icon' => 'fa-circle-check', 'tone' => 'info'],
        ['label' => 'โอนวันนี้', 'value' => number_format($stats['completed_today']), 'unit' => 'รายการ', 'icon' => 'fa-money-bill-transfer', 'tone' => 'success'],
    ]" />

    <section class="tr-card">
        @include('admin.withdrawals._tabs', ['current' => (string) $filters['status']])
        <x-royal.toolbar :action="route('admin.withdrawals.index')">
            <select name="status" class="tr-select" aria-label="สถานะ">
                <option value="">ทุกสถานะ</option>
                @foreach(['pending' => 'รอดำเนินการ', 'processing' => 'กำลังดำเนินการ', 'approved' => 'อนุมัติแล้ว', 'completed' => 'โอนเรียบร้อย', 'rejected' => 'ปฏิเสธ', 'cancelled' => 'ยกเลิก'] as $v => $l)
                    <option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>
                @endforeach
            </select>
            <select name="payment_type" class="tr-select" aria-label="ช่องทางรับเงิน">
                <option value="">ทุกช่องทาง</option>
                @foreach(['promptpay' => 'PromptPay', 'bank_transfer' => 'โอนธนาคาร', 'stripe' => 'Stripe', 'paypal' => 'PayPal'] as $v => $l)
                    <option value="{{ $v }}" @selected($filters['payment_type'] === $v)>{{ $l }}</option>
                @endforeach
            </select>
            <select name="wallet_type" class="tr-select" aria-label="กระเป๋า">
                <option value="">ทุกกระเป๋า</option>
                @foreach(\App\Models\Wallet::TYPES as $v)
                    <option value="{{ $v }}" @selected($filters['wallet_type'] === $v)>{{ \App\Models\Wallet::typeLabel($v) }}</option>
                @endforeach
            </select>
            <select name="due" class="tr-select" aria-label="รอบโอน">
                <option value="">ทุกรอบโอน</option>
                <option value="1" @selected($filters['due'])>ถึงรอบโอนแล้ว</option>
            </select>
            <input type="date" name="date_from" value="{{ $filters['date_from'] }}" class="tr-input" aria-label="ตั้งแต่วันที่" title="ตั้งแต่วันที่">
            <input type="date" name="date_to" value="{{ $filters['date_to'] }}" class="tr-input" aria-label="ถึงวันที่" title="ถึงวันที่">
            <x-royal.sort-select :sort="$sort" />
            @if($filters['user_id'])<input type="hidden" name="user_id" value="{{ $filters['user_id'] }}">@endif
        </x-royal.toolbar>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>คำขอ</th><th>ผู้ขอถอน</th><th>ช่องทาง</th><x-royal.sort-th :sort="$sort" key-name="amount" class="num">ยอดถอน</x-royal.sort-th><x-royal.sort-th :sort="$sort" key-name="net" class="num">ยอดสุทธิ</x-royal.sort-th><th>สถานะ</th><x-royal.sort-th :sort="$sort" key-name="payout">รอบโอน</x-royal.sort-th><x-royal.sort-th :sort="$sort" key-name="created">วันที่</x-royal.sort-th><th class="act">รายละเอียด</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($withdrawals as $withdrawal)
                        <tr>
                            <td data-label="คำขอ"><a class="tr-link" href="{{ route('admin.withdrawals.show', $withdrawal->id) }}" title="{{ $withdrawal->request_id }}">{{ Str::limit($withdrawal->request_id, 14) }}</a><span class="sub">{{ $withdrawal->wallet_label }}</span></td>
                            <td data-label="ผู้ขอถอน"><span><a href="{{ route('admin.wallet.member', $withdrawal->user_id) }}" class="tr-link">{{ $withdrawal->user->name ?? 'ผู้ใช้ #'.$withdrawal->user_id }}</a><span class="sub">{{ $withdrawal->user->email ?? '' }}</span></span></td>
                            <td data-label="ช่องทาง">{{ $withdrawal->paymentMethod?->type_label ?? '—' }}</td>
                            <td data-label="ยอดถอน" class="num">฿{{ number_format($withdrawal->amount, 2) }}</td>
                            <td data-label="ยอดสุทธิ" class="num"><b>฿{{ number_format($withdrawal->net_amount, 2) }}</b></td>
                            <td data-label="สถานะ"><x-royal.status :value="$withdrawal->status" :label="$withdrawal->status_label" /></td>
                            <td data-label="รอบโอน" class="whitespace-nowrap">{{ $withdrawal->payout_date?->format('d/m/Y') ?? '—' }}@if($withdrawal->isOpen() && $withdrawal->payout_date && $withdrawal->isDue()) <span class="tr-pill">ถึงรอบ</span>@endif</td>
                            <td data-label="วันที่" class="whitespace-nowrap">{{ $withdrawal->created_at->format('d/m/Y H:i') }}</td>
                            <td class="act"><a href="{{ route('admin.withdrawals.show', $withdrawal->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> เปิด</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="full"><x-royal.empty title="ไม่มีคำขอถอนเงิน" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $withdrawals->links('components.royal.pagination') }}
</div>
@endsection
