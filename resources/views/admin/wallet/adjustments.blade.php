@extends('layouts.admin-royal')

@section('title', 'ประวัติปรับยอดโดยแอดมิน')

@section('content')
{{-- บันทึกตรวจสอบ (audit trail) ทุกรายการที่แอดมินแตะยอดเงินในกระเป๋า — อ่านอย่างเดียว --}}
<x-royal.page-header title="ประวัติปรับยอดโดยแอดมิน" icon="fa-user-shield" sub="ใครทำ · เมื่อไร · ยอดก่อน/หลัง · เหตุผล · IP — แก้ไขหรือลบไม่ได้">
    <a href="{{ route('admin.wallet.all') }}" class="tr-btn"><i class="fas fa-wallet" aria-hidden="true"></i> กระเป๋าผู้ใช้ทั้งหมด</a>
</x-royal.page-header>

@include('admin.wallet._nav', ['current' => 'adjustments'])

<div class="space-y-4 md:space-y-5">
    @include('admin.wallet._scope')
    {{-- สรุปตามตัวกรอง --}}
    <x-royal.stats :items="[
        ['label' => 'จำนวนรายการ', 'value' => number_format((int) ($summary->total_count ?? 0)), 'icon' => 'fa-list', 'tone' => 'info'],
        ['label' => 'ยอดเพิ่มเข้ากระเป๋า (เติม/คืน/รับโอน)', 'value' => '฿'.number_format((float) ($summary->total_in ?? 0), 2), 'icon' => 'fa-arrow-down', 'tone' => 'success'],
        ['label' => 'ยอดออกจากกระเป๋า (หัก/โอนออก)', 'value' => '฿'.number_format((float) ($summary->total_out ?? 0), 2), 'icon' => 'fa-arrow-up', 'tone' => 'danger', 'note' => 'การย้อนรายการนับแยก ไม่อยู่ในสองยอดนี้'],
    ]" />

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.wallet.adjustments')" search="search" placeholder="ชื่อ/อีเมลเจ้าของ, Wallet Address, เหตุผล, ชื่อแอดมิน">
            @if(! empty($filters['wallet_id']))<input type="hidden" name="wallet_id" value="{{ (int) $filters['wallet_id'] }}">@endif
            @if(! empty($filters['user_id']))<input type="hidden" name="user_id" value="{{ (int) $filters['user_id'] }}">@endif
            <select name="action" class="tr-select" aria-label="ประเภท">
                <option value="">ทุกประเภท</option>
                @foreach($actionLabels as $key => $label)
                    <option value="{{ $key }}" @selected(($filters['action'] ?? '') === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="tr-input" aria-label="ตั้งแต่วันที่" title="ตั้งแต่วันที่">
            <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="tr-input" aria-label="ถึงวันที่" title="ถึงวันที่">
            <x-royal.sort-select :sort="$sort" />
        </x-royal.toolbar>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><x-royal.sort-th :sort="$sort" key-name="created">เวลา</x-royal.sort-th><th>กระเป๋า / เจ้าของ</th><th>ประเภท</th><x-royal.sort-th :sort="$sort" key-name="amount" class="num">จำนวน</x-royal.sort-th><th class="num">ยอดก่อน → หลัง</th><th>เหตุผล</th><x-royal.sort-th :sort="$sort" key-name="admin">แอดมิน</x-royal.sort-th></tr></thead>
                <tbody>
                    @forelse($adjustments as $adj)
                        <tr>
                            <td data-label="เวลา" class="whitespace-nowrap"><span>{{ $adj->created_at->format('d/m/Y') }}<span class="sub">{{ $adj->created_at->format('H:i:s') }} น.</span></span></td>
                            <td data-label="กระเป๋า / เจ้าของ">
                                <span><a href="{{ route('admin.wallet.member', $adj->user_id) }}" class="tr-link">{{ $adj->user->name ?? 'ผู้ใช้ #'.$adj->user_id }}</a>
                                <a href="{{ route('admin.wallet.show', $adj->wallet_id) }}" class="sub tr-link" title="{{ $adj->wallet->wallet_address ?? '' }}">{{ $adj->wallet->type_label ?? 'กระเป๋า #'.$adj->wallet_id }}</a></span>
                            </td>
                            <td data-label="ประเภท" class="whitespace-nowrap">{{ $adj->action_label }}</td>
                            <td data-label="จำนวน" class="num"><b class="{{ $adj->is_credit ? 'text-tr-success' : 'text-tr-danger' }}">{{ $adj->is_credit ? '+' : '−' }}฿{{ number_format((float) $adj->amount, 2) }}</b></td>
                            <td data-label="ยอดก่อน → หลัง" class="num">
                                <span>฿{{ number_format((float) $adj->balance_before, 2) }} → ฿{{ number_format((float) $adj->balance_after, 2) }}
                                @if($adj->walletTransaction)
                                    <span class="sub tr-code">{{ $adj->walletTransaction->transaction_id }}</span>
                                @endif
                                </span>
                            </td>
                            <td data-label="เหตุผล" class="break-words md:max-w-xs">{{ $adj->reason }}</td>
                            <td data-label="แอดมิน" class="whitespace-nowrap"><span>{{ $adj->admin_name ?? 'ไม่ทราบ' }}<span class="sub">{{ $adj->ip_address }}</span></span></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="full"><x-royal.empty icon="fa-user-shield" title="ยังไม่มีรายการ{{ array_filter($filters) ? 'ที่ตรงกับตัวกรอง' : '' }}" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $adjustments->links('components.royal.pagination') }}
</div>
@endsection
