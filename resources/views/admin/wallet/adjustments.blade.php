@extends('layouts.admin-royal')

@section('title', 'ประวัติปรับยอดโดยแอดมิน')

@section('content')
{{-- บันทึกตรวจสอบ (audit trail) ทุกรายการที่แอดมินแตะยอดเงินในกระเป๋า — อ่านอย่างเดียว --}}
<x-royal.page-header title="ประวัติปรับยอดโดยแอดมิน" icon="fa-user-shield" sub="ใครทำ · เมื่อไร · ยอดก่อน/หลัง · เหตุผล · IP — แก้ไขหรือลบไม่ได้">
    <a href="{{ route('admin.wallet.all') }}" class="tr-btn"><i class="fas fa-wallet" aria-hidden="true"></i> กระเป๋าผู้ใช้ทั้งหมด</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    {{-- สรุปตามตัวกรอง --}}
    <div class="grid grid-cols-2 lg:grid-cols-3 gap-3 md:gap-4">
        <x-royal.kpi label="จำนวนรายการ" :value="number_format((int) ($summary->total_count ?? 0))" icon="fa-list" tone="info" class="col-span-2 lg:col-span-1" />
        <x-royal.kpi label="ยอดเพิ่มเข้ากระเป๋า (เติม/คืน/รับโอน)" :value="'฿'.number_format((float) ($summary->total_in ?? 0), 2)" icon="fa-arrow-down" tone="success" />
        <x-royal.kpi label="ยอดออกจากกระเป๋า (หัก/โอนออก)" :value="'฿'.number_format((float) ($summary->total_out ?? 0), 2)" icon="fa-arrow-up" tone="danger"
                     note="การย้อนรายการนับแยก ไม่อยู่ในสองยอดนี้" />
    </div>

    {{-- ตัวกรอง --}}
    <form method="GET" action="{{ route('admin.wallet.adjustments') }}" class="tr-card tr-filter grid-cols-1 sm:grid-cols-2 lg:grid-cols-5">
        @if(! empty($filters['wallet_id']))
            <input type="hidden" name="wallet_id" value="{{ (int) $filters['wallet_id'] }}">
        @endif
        <div class="sm:col-span-2">
            <label for="f_search" class="tr-label">ค้นหา</label>
            <input id="f_search" type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="ชื่อ/อีเมลเจ้าของ, Wallet Address, เหตุผล, ชื่อแอดมิน" class="tr-input">
        </div>
        <div>
            <label for="f_action" class="tr-label">ประเภท</label>
            <select id="f_action" name="action" class="tr-select">
                <option value="">ทั้งหมด</option>
                @foreach($actionLabels as $key => $label)
                    <option value="{{ $key }}" @selected(($filters['action'] ?? '') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="f_from" class="tr-label">ตั้งแต่วันที่</label>
            <input id="f_from" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="tr-input">
        </div>
        <div>
            <label for="f_to" class="tr-label">ถึงวันที่</label>
            <input id="f_to" type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="tr-input">
        </div>
        <div class="sm:col-span-2 lg:col-span-5 flex flex-col sm:flex-row gap-2 sm:justify-end">
            @if(array_filter($filters))
                <a href="{{ route('admin.wallet.adjustments') }}" class="tr-btn">ล้างตัวกรอง</a>
            @endif
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-filter" aria-hidden="true"></i> กรอง</button>
        </div>
    </form>

    {{-- ตาราง --}}
    <section class="tr-card">
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>เวลา</th><th>กระเป๋า / เจ้าของ</th><th>ประเภท</th><th class="num">จำนวน</th><th class="num">ยอดก่อน → หลัง</th><th>เหตุผล</th><th>แอดมิน</th></tr></thead>
                <tbody>
                    @forelse($adjustments as $adj)
                        <tr>
                            <td data-label="เวลา" class="whitespace-nowrap"><span>{{ $adj->created_at->format('d/m/Y') }}<span class="sub">{{ $adj->created_at->format('H:i:s') }}</span></span></td>
                            <td data-label="กระเป๋า / เจ้าของ">
                                <span><a href="{{ route('admin.wallet.show', $adj->wallet_id) }}" class="tr-link">{{ $adj->user->name ?? 'ผู้ใช้ #'.$adj->user_id }}</a>
                                <span class="sub tr-code">{{ $adj->wallet->wallet_address ?? '-' }}</span></span>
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
