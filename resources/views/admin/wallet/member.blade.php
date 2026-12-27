@extends('layouts.admin-royal')

@section('title', 'การเงินของ '.$member->name)

@php
    $money = fn ($n) => '฿'.number_format((float) $n, 2);
    $pendingTotal = $wallets->sum(fn ($w) => (float) $w->pending_withdrawal);
    $personal = $wallets->firstWhere('type', \App\Models\Wallet::TYPE_PERSONAL);
@endphp

@section('content')
<x-royal.page-header :title="$member->name ?: 'ผู้ใช้ #'.$member->id" icon="fa-wallet" :sub="collect([$member->member_number, $member->email, $member->phone])->filter()->implode(' · ')" :back="route('admin.wallet.all')">
    @if($personal)
        <a href="{{ route('admin.wallet.show', ['id' => $personal->id, 'panel' => 'credit']) }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เติม/หักเงินส่วนตัว</a>
    @endif
    @if($member->deleted_at)
        <x-royal.status tone="danger" icon="fa-user-slash" label="บัญชีถูกลบแล้ว" />
    @else
        <a href="{{ route('admin.users.show', $member->id) }}" class="tr-btn"><i class="fas fa-user" aria-hidden="true"></i> โปรไฟล์</a>
    @endif
</x-royal.page-header>

@include('admin.wallet._nav', ['current' => 'members'])

<div class="space-y-4 md:space-y-5">
    @if($wallets->isEmpty())
        <section class="tr-card"><x-royal.empty icon="fa-wallet" title="สมาชิกคนนี้ยังไม่มีกระเป๋าเงิน" text="ระบบเปิดกระเป๋าให้เองเมื่อสมาชิกเข้าหน้ากระเป๋าหรือมีเงินเข้าครั้งแรก" /></section>
    @else
        @include('admin.wallet._wallet-cards', ['wallets' => $wallets])
    @endif

    <x-royal.stats :items="[
        ['label' => 'ยอดรวมทุกกระเป๋า', 'value' => $money($wallets->sum(fn ($w) => (float) $w->balance)), 'icon' => 'fa-coins', 'note' => $wallets->count().' ใบ', 'href' => route('admin.wallet.all-transactions', ['user_id' => $member->id])],
        ['label' => 'รอถอน', 'value' => $money($pendingTotal), 'icon' => 'fa-hourglass-half', 'tone' => $pendingTotal > 0 ? 'warning' : null, 'note' => $openWithdrawals.' คำขอ', 'href' => route('admin.withdrawals.index', ['user_id' => $member->id])],
        ['label' => 'หนี้ค้างชำระ', 'value' => $money($activeDebt), 'icon' => 'fa-file-invoice-dollar', 'tone' => $activeDebt > 0 ? 'danger' : null, 'href' => route('admin.platform-revenue.debts.index', ['user_id' => $member->id])],
        ['label' => 'แอดมินเคยปรับยอด', 'value' => 'ดูประวัติ', 'icon' => 'fa-user-shield', 'href' => route('admin.wallet.adjustments', ['user_id' => $member->id])],
        ['label' => 'ล็อก · PIN · ความปลอดภัย', 'value' => 'ดูบันทึก', 'icon' => 'fa-shield-halved', 'href' => route('admin.wallet.all-logs', ['user_id' => $member->id])],
        ['label' => 'กระเป๋าคริปโต', 'value' => 'เปิดดู', 'icon' => 'fa-coins', 'href' => route('admin.crypto.wallets', ['user_id' => $member->id])],
    ]" />

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
        <x-royal.card title="ธุรกรรมล่าสุดทุกกระเป๋า" icon="fa-clock-rotate-left" flush class="xl:col-span-2 min-w-0">
            <x-slot:actions><a class="tr-link" href="{{ route('admin.wallet.all-transactions', ['user_id' => $member->id]) }}">ดูทั้งหมด</a></x-slot:actions>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>วันที่</th><th>กระเป๋า</th><th>รายการ</th><th class="num">จำนวน</th><th class="num">ยอดหลัง</th></tr></thead>
                    <tbody>
                        @forelse($transactions as $transaction)
                            <tr>
                                <td data-label="วันที่" class="whitespace-nowrap">{{ $transaction->created_at->format('d/m/Y H:i') }}</td>
                                <td data-label="กระเป๋า"><a href="{{ route('admin.wallet.show', $transaction->wallet_id) }}" class="tr-link">{{ $transaction->wallet?->type_label ?? 'กระเป๋า #'.$transaction->wallet_id }}</a></td>
                                <td data-label="รายการ"><span>{{ $transaction->type_label }}<span class="sub">{{ Str::limit($transaction->description, 60) }}</span>@include('admin.wallet._tx-link')</span></td>
                                <td data-label="จำนวน" class="num"><b class="{{ $transaction->isIncoming() ? 'text-tr-success' : 'text-tr-danger' }}">{{ $transaction->formatted_amount }}</b></td>
                                <td data-label="ยอดหลัง" class="num">{{ $money($transaction->balance_after) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="full"><x-royal.empty icon="fa-receipt" title="ยังไม่มีธุรกรรม" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-royal.card>

        <div class="space-y-4 md:space-y-5 min-w-0">
            <x-royal.card title="คำขอถอนล่าสุด" icon="fa-money-bill-transfer">
                <x-slot:actions><a class="tr-link" href="{{ route('admin.withdrawals.index', ['user_id' => $member->id]) }}">ดูทั้งหมด</a></x-slot:actions>
                @forelse($withdrawals as $withdrawal)
                    <a href="{{ route('admin.withdrawals.show', $withdrawal->id) }}" class="flex items-center justify-between gap-3 py-3 no-underline text-tr-ink hover:bg-tr-raised {{ $loop->first ? '' : 'border-t border-tr-border' }}">
                        <span><b class="tr-num">{{ $money($withdrawal->amount) }}</b><span class="block tr-hint">{{ $withdrawal->created_at->format('d/m/Y') }} · {{ $withdrawal->wallet_label }}</span></span>
                        <x-royal.status :value="$withdrawal->status" :label="$withdrawal->status_label" />
                    </a>
                @empty
                    <x-royal.empty icon="fa-money-bill-transfer" title="ไม่เคยขอถอน" />
                @endforelse
            </x-royal.card>

            <x-royal.card title="บัญชีรับเงิน" icon="fa-building-columns">
                @if($payoutAccounts->isNotEmpty() && auth()->user()->hasPermission('approve_withdrawals'))
                    <x-slot:actions><a class="tr-link" href="{{ route('admin.payout-accounts.index', ['q' => $member->email, 'status' => $payoutAccounts->first()->verification_state]) }}">เปิดหน้าตรวจ</a></x-slot:actions>
                @endif
                @forelse($payoutAccounts as $account)
                    <div class="flex items-center justify-between gap-3 py-3 {{ $loop->first ? '' : 'border-t border-tr-border' }}">
                        <span class="min-w-0"><b>{{ $account->bank_name ?: $account->type_label }}</b> <span class="tr-num">{{ $account->masked_account_number }}</span><span class="block tr-hint">{{ $account->account_name }} · {{ $account->wallet_types_label }}</span></span>
                        @if($account->is_verified)<x-royal.status value="verified" />
                        @elseif($account->verification_state === 'rejected')<x-royal.status value="rejected" label="ไม่ผ่าน" />
                        @else<x-royal.status tone="warning" icon="fa-clock" :label="$account->verification_state === 'pending' ? 'รอตรวจ' : 'ยังไม่ส่งหลักฐาน'" />@endif
                    </div>
                @empty
                    <x-royal.empty icon="fa-building-columns" title="ยังไม่ได้เพิ่มบัญชีรับเงิน" />
                @endforelse
            </x-royal.card>
        </div>
    </div>
</div>
@endsection
