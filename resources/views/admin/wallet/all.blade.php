@extends('layouts.admin-royal')

@section('title', 'กระเป๋าสมาชิกทั้งหมด')

@php
    $view = $byMember ? null : 'wallets';
    $typeIcons = ['personal' => 'fa-wallet', 'market' => 'fa-basket-shopping', 'shop' => 'fa-store', 'rider' => 'fa-motorcycle'];
    $shortTypes = ['personal' => 'ส่วนตัว', 'market' => 'ร้านตลาด', 'shop' => 'ร้าน e-com', 'rider' => 'ไรเดอร์'];
    // ลิงก์ที่คงตัวกรองเดิมไว้ เปลี่ยนเฉพาะค่าที่ส่งมา
    $with = fn (array $change) => route('admin.wallet.all', array_filter(array_merge(request()->except(['page', 'export']), $change), fn ($v) => $v !== null && $v !== ''));
    $money = fn ($n) => '฿'.number_format((float) $n, 2);
    $statusTabs = [];
    foreach (['' => ['ทุกสถานะ', 'fa-list'], 'active' => ['ใช้งานได้', 'fa-circle-check'], 'locked' => ['ถูกล็อก', 'fa-lock'], 'suspended' => ['ระงับ', 'fa-pause']] as $key => [$label, $icon]) {
        $statusTabs[] = ['label' => $label, 'icon' => $icon, 'href' => $with(['status' => $key]), 'active' => (string) $filters['status'] === $key, 'count' => $statusCounts[$key] ?? 0];
    }
@endphp

@section('content')
<x-royal.page-header title="กระเป๋าสมาชิกทั้งหมด" icon="fa-wallet" sub="กดชื่อเพื่อดูการเงินทั้งหมดของคนนั้น · กดยอดเพื่อเปิดกระเป๋าใบนั้น · กดหัวตารางเพื่อเรียงลำดับ">
    <a href="{{ $with(['export' => 'csv']) }}" class="tr-btn"><i class="fas fa-file-arrow-down" aria-hidden="true"></i> ส่งออก CSV</a>
</x-royal.page-header>

@include('admin.wallet._nav', ['current' => 'members'])

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="collect($typeTotals)->map(fn ($t, $type) => [
        'label' => \App\Models\Wallet::typeLabel($type), 'value' => $money($t['balance']), 'icon' => $typeIcons[$type],
        'note' => number_format($t['count']).' ใบ', 'href' => route('admin.wallet.all', ['view' => 'wallets', 'type' => $type]),
    ])->prepend([
        'label' => 'ยอดรวมทุกกระเป๋า', 'value' => $money(collect($typeTotals)->sum('balance')), 'icon' => 'fa-coins', 'tone' => 'info',
        'note' => number_format(collect($typeTotals)->sum('count')).' ใบ', 'href' => route('admin.wallet.all'),
    ])->values()->all()" />

    <section class="tr-card">
        <div class="flex flex-wrap items-center gap-2 px-4 pt-4 pb-2" role="group" aria-label="มุมมอง">
            <a href="{{ $with(['view' => null, 'sort' => null]) }}" @if($byMember) aria-current="true" @endif class="tr-btn tr-btn-sm {{ $byMember ? 'tr-btn-primary' : '' }}"><i class="fas fa-users" aria-hidden="true"></i> รวมต่อสมาชิก</a>
            <a href="{{ $with(['view' => 'wallets', 'sort' => null]) }}" @if(! $byMember) aria-current="true" @endif class="tr-btn tr-btn-sm {{ $byMember ? '' : 'tr-btn-primary' }}"><i class="fas fa-wallet" aria-hidden="true"></i> แยกรายใบ</a>
        </div>
        <x-royal.tabs label="สถานะกระเป๋า" :items="$statusTabs" />
        <x-royal.toolbar :action="route('admin.wallet.all')" search="search" placeholder="ชื่อ อีเมล เบอร์โทร เลขสมาชิก หรือ Wallet Address" :keep="['view', 'status']">
            <select name="type" class="tr-select" aria-label="ชนิดกระเป๋า">
                <option value="">ทุกชนิดกระเป๋า</option>
                @foreach(\App\Models\Wallet::TYPE_LABELS as $type => $label)
                    <option value="{{ $type }}" @selected($filters['type'] === $type)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="attention" class="tr-select" aria-label="เรื่องที่ต้องดู">
                <option value="">ทุกเรื่อง</option>
                @foreach(\App\Services\Wallet\AdminWalletDirectory::ATTENTION as $key => $label)
                    <option value="{{ $key }}" @selected($filters['attention'] === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <input type="number" name="min_balance" value="{{ $filters['min_balance'] }}" step="0.01" class="tr-input tr-num" placeholder="ยอดขั้นต่ำ" aria-label="ยอดขั้นต่ำ">
            <input type="number" name="max_balance" value="{{ $filters['max_balance'] }}" step="0.01" class="tr-input tr-num" placeholder="ยอดสูงสุด" aria-label="ยอดสูงสุด">
            <x-royal.sort-select :sort="$sort" />
            <select name="per_page" class="tr-select" aria-label="จำนวนต่อหน้า" onchange="this.form.requestSubmit()">
                @foreach([20, 50, 100] as $n)<option value="{{ $n }}" @selected($rows->perPage() === $n)>{{ $n }} ต่อหน้า</option>@endforeach
            </select>
        </x-royal.toolbar>

        <div class="tr-table-wrap">
            <table class="tr-table">
                @if($byMember)
                    <thead><tr>
                        <x-royal.sort-th :sort="$sort" key-name="name">สมาชิก</x-royal.sort-th>
                        @foreach($shortTypes as $label)<th class="num">{{ $label }}</th>@endforeach
                        <x-royal.sort-th :sort="$sort" key-name="balance" class="num">ยอดรวม</x-royal.sort-th>
                        <x-royal.sort-th :sort="$sort" key-name="pending" class="num">รอถอน</x-royal.sort-th>
                        <x-royal.sort-th :sort="$sort" key-name="debt" class="num">หนี้</x-royal.sort-th>
                        <x-royal.sort-th :sort="$sort" key-name="moved">เคลื่อนไหวล่าสุด</x-royal.sort-th>
                        <th class="act">จัดการ</th>
                    </tr></thead>
                    <tbody>
                        @forelse($rows as $member)
                            <tr>
                                <td data-label="สมาชิก">
                                    <span>
                                        <a href="{{ route('admin.wallet.member', $member->id) }}" class="tr-link font-semibold">{{ $member->name ?: 'ผู้ใช้ #'.$member->id }}</a>
                                        <span class="sub">{{ $member->member_number ?: $member->email }}</span>
                                        @if($member->deleted_at)<span class="sub !text-tr-danger">บัญชีถูกลบแล้ว</span>
                                        @elseif($member->blocked_at)<span class="sub !text-tr-danger">บัญชีถูกระงับ</span>@endif
                                        @if($member->w_restricted > 0)<span class="sub !text-tr-danger"><i class="fas fa-lock" aria-hidden="true"></i> มีกระเป๋าที่ใช้ไม่ได้ {{ $member->w_restricted }} ใบ</span>@endif
                                    </span>
                                </td>
                                @foreach($shortTypes as $type => $label)
                                    <td data-label="{{ $label }}" class="num">
                                        @if($member->{'w_'.$type.'_id'})<a href="{{ route('admin.wallet.show', $member->{'w_'.$type.'_id'}) }}" class="tr-link">{{ number_format((float) $member->{'w_'.$type}, 2) }}</a>@else<span class="text-tr-muted">—</span>@endif
                                    </td>
                                @endforeach
                                <td data-label="ยอดรวม" class="num"><b class="{{ $member->w_total < 0 ? 'text-tr-danger' : '' }}">{{ $money($member->w_total) }}</b></td>
                                <td data-label="รอถอน" class="num">@if($member->pending_withdrawal > 0)<a href="{{ route('admin.withdrawals.index', ['user_id' => $member->id]) }}" class="tr-link">{{ number_format((float) $member->pending_withdrawal, 2) }}</a>@else<span class="text-tr-muted">—</span>@endif</td>
                                <td data-label="หนี้" class="num">@if($member->active_debt > 0)<a href="{{ route('admin.platform-revenue.debts.index', ['user_id' => $member->id]) }}" class="tr-link !text-tr-danger">{{ number_format((float) $member->active_debt, 2) }}</a>@else<span class="text-tr-muted">—</span>@endif</td>
                                <td data-label="เคลื่อนไหวล่าสุด" class="whitespace-nowrap">{{ $member->w_moved_at ? \Illuminate\Support\Carbon::parse($member->w_moved_at)->format('d/m/Y H:i') : '—' }}</td>
                                <td class="act">
                                    <a href="{{ route('admin.wallet.member', $member->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> เปิด</a>
                                    @component('admin.users._row-menu')
                                        @if($member->w_personal_id)
                                            <a href="{{ route('admin.wallet.show', ['id' => $member->w_personal_id, 'panel' => 'credit']) }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-plus" aria-hidden="true"></i> เติมเงิน (ส่วนตัว)</a>
                                            <a href="{{ route('admin.wallet.show', ['id' => $member->w_personal_id, 'panel' => 'debit']) }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-minus" aria-hidden="true"></i> หักเงิน (ส่วนตัว)</a>
                                        @endif
                                        <a href="{{ route('admin.wallet.all-transactions', ['user_id' => $member->id]) }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-list" aria-hidden="true"></i> ธุรกรรมทุกกระเป๋า</a>
                                        <a href="{{ route('admin.withdrawals.index', ['user_id' => $member->id]) }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-money-bill-transfer" aria-hidden="true"></i> คำขอถอน</a>
                                        @unless($member->deleted_at)<a href="{{ route('admin.users.show', $member->id) }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-user" aria-hidden="true"></i> โปรไฟล์</a>@endunless
                                    @endcomponent
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="full"><x-royal.empty icon="fa-wallet" title="ไม่พบสมาชิก" text="ลองเปลี่ยนคำค้นหรือกดล้างตัวกรอง" /></td></tr>
                        @endforelse
                    </tbody>
                @else
                    <thead><tr>
                        <x-royal.sort-th :sort="$sort" key-name="name">เจ้าของ</x-royal.sort-th>
                        <th>กระเป๋า</th>
                        <x-royal.sort-th :sort="$sort" key-name="balance" class="num">ยอดคงเหลือ</x-royal.sort-th>
                        <x-royal.sort-th :sort="$sort" key-name="pending" class="num">รอถอน</x-royal.sort-th>
                        <x-royal.sort-th :sort="$sort" key-name="income" class="num">รายรับสะสม</x-royal.sort-th>
                        <x-royal.sort-th :sort="$sort" key-name="expense" class="num">รายจ่ายสะสม</x-royal.sort-th>
                        <th>สถานะ</th>
                        <x-royal.sort-th :sort="$sort" key-name="moved">เคลื่อนไหวล่าสุด</x-royal.sort-th>
                        <th class="act">จัดการ</th>
                    </tr></thead>
                    <tbody>
                        @forelse($rows as $wallet)
                            <tr>
                                <td data-label="เจ้าของ"><span><a href="{{ route('admin.wallet.member', $wallet->user_id) }}" class="tr-link font-semibold">{{ $wallet->user->name ?? 'ผู้ใช้ #'.$wallet->user_id }}</a><span class="sub">{{ $wallet->user->member_number ?? $wallet->user->email ?? '' }}</span>@if($wallet->user?->deleted_at)<span class="sub !text-tr-danger">บัญชีถูกลบแล้ว</span>@endif</span></td>
                                <td data-label="กระเป๋า"><span>{{ $wallet->type_label }}<span class="sub tr-code">{{ $wallet->wallet_address }}</span></span></td>
                                <td data-label="ยอดคงเหลือ" class="num"><a href="{{ route('admin.wallet.show', $wallet->id) }}" class="tr-link font-semibold">{{ $money($wallet->balance) }}</a></td>
                                <td data-label="รอถอน" class="num">@if($wallet->pending_withdrawal > 0)<a href="{{ route('admin.withdrawals.index', ['user_id' => $wallet->user_id, 'wallet_type' => $wallet->type]) }}" class="tr-link">{{ number_format((float) $wallet->pending_withdrawal, 2) }}</a>@else<span class="text-tr-muted">—</span>@endif</td>
                                <td data-label="รายรับสะสม" class="num">{{ number_format((float) $wallet->total_income, 2) }}</td>
                                <td data-label="รายจ่ายสะสม" class="num">{{ number_format((float) $wallet->total_expense, 2) }}</td>
                                <td data-label="สถานะ">@include('admin.wallet._wallet-status')</td>
                                <td data-label="เคลื่อนไหวล่าสุด" class="whitespace-nowrap">{{ $wallet->last_transaction_at?->format('d/m/Y H:i') ?? '—' }}</td>
                                <td class="act">
                                    <a href="{{ route('admin.wallet.show', $wallet->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> เปิด</a>
                                    @component('admin.users._row-menu')
                                        <a href="{{ route('admin.wallet.show', ['id' => $wallet->id, 'panel' => 'credit']) }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-plus" aria-hidden="true"></i> เติมเงิน</a>
                                        <a href="{{ route('admin.wallet.show', ['id' => $wallet->id, 'panel' => 'debit']) }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-minus" aria-hidden="true"></i> หักเงิน</a>
                                        <a href="{{ route('admin.wallet.show', ['id' => $wallet->id, 'panel' => 'transfer']) }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-right-left" aria-hidden="true"></i> โอนไปกระเป๋าอื่น</a>
                                        <a href="{{ route('admin.wallet.all-transactions', ['wallet_id' => $wallet->id]) }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-list" aria-hidden="true"></i> ธุรกรรม</a>
                                    @endcomponent
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="full"><x-royal.empty icon="fa-wallet" title="ไม่พบกระเป๋าเงิน" text="ลองเปลี่ยนคำค้นหรือกดล้างตัวกรอง" /></td></tr>
                        @endforelse
                    </tbody>
                @endif
            </table>
        </div>
    </section>

    {{ $rows->links('components.royal.pagination') }}
</div>
@endsection
