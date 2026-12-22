@extends('layouts.admin-royal')

@section('title', 'ธุรกรรม NFC')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="ธุรกรรม NFC" icon="fa-right-left" sub="รายการธุรกรรมบัตร NFC ทั้งหมดในระบบ" class="!mb-0">
        <a href="{{ route('admin.nfc.dashboard') }}" class="tr-btn"><i class="fas fa-gauge-high" aria-hidden="true"></i> แดชบอร์ด NFC</a>
    </x-royal.page-header>

    <div class="grid grid-cols-2 md:grid-cols-3 2xl:grid-cols-6 gap-3 md:gap-4">
        <x-royal.kpi label="ธุรกรรมทั้งหมด" :value="number_format($statistics['total_transactions'])" icon="fa-receipt" />
        <x-royal.kpi label="ธุรกรรมวันนี้" :value="number_format($statistics['today_transactions'])" icon="fa-calendar-day" />
        <x-royal.kpi label="สำเร็จ" :value="number_format($statistics['completed_transactions'])" icon="fa-circle-check" tone="success" />
        <x-royal.kpi label="ล้มเหลว" :value="number_format($statistics['failed_transactions'])" icon="fa-circle-xmark" tone="danger" />
        <x-royal.kpi label="ยอดชำระวันนี้" :value="'฿'.number_format($statistics['total_amount_today'], 2)" icon="fa-coins" />
        <x-royal.kpi label="ยอดชำระเดือนนี้" :value="'฿'.number_format($statistics['total_amount_this_month'], 2)" icon="fa-chart-line" />
    </div>

    <form method="GET" action="{{ route('admin.nfc-transactions.index') }}" class="tr-card p-4 grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3 items-end">
        <label class="block"><span class="tr-label"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</span>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="รหัสธุรกรรม เลขบัตร ผู้ใช้..." class="tr-input"></label>
        <label class="block"><span class="tr-label"><i class="fas fa-tag" aria-hidden="true"></i> ประเภทธุรกรรม</span>
            <select name="type" class="tr-select">
                <option value="">ทั้งหมด</option>
                <option value="payment" @selected(request('type') === 'payment')>ชำระเงิน</option>
                <option value="topup" @selected(request('type') === 'topup')>เติมเงิน</option>
                <option value="refund" @selected(request('type') === 'refund')>คืนเงิน</option>
                <option value="transfer" @selected(request('type') === 'transfer')>โอนเงิน</option>
                <option value="verification" @selected(request('type') === 'verification')>ยืนยันบัตร</option>
            </select></label>
        <label class="block"><span class="tr-label"><i class="fas fa-circle-info" aria-hidden="true"></i> สถานะ</span>
            <select name="status" class="tr-select">
                <option value="">ทั้งหมด</option>
                <option value="pending" @selected(request('status') === 'pending')>รอดำเนินการ</option>
                <option value="processing" @selected(request('status') === 'processing')>กำลังดำเนินการ</option>
                <option value="completed" @selected(request('status') === 'completed')>สำเร็จ</option>
                <option value="failed" @selected(request('status') === 'failed')>ล้มเหลว</option>
                <option value="cancelled" @selected(request('status') === 'cancelled')>ยกเลิก</option>
                <option value="refunded" @selected(request('status') === 'refunded')>คืนเงินแล้ว</option>
            </select></label>
        <label class="block"><span class="tr-label"><i class="fas fa-credit-card" aria-hidden="true"></i> บัตร NFC</span>
            <select name="card_id" class="tr-select">
                <option value="">ทั้งหมด</option>
                @foreach($cards as $c)<option value="{{ $c->id }}" @selected(request('card_id') == $c->id)>{{ $c->card_number }}</option>@endforeach
            </select></label>
        <label class="block"><span class="tr-label"><i class="fas fa-tower-broadcast" aria-hidden="true"></i> เครื่องอ่าน</span>
            <select name="reader_id" class="tr-select">
                <option value="">ทั้งหมด</option>
                @foreach($readers as $r)<option value="{{ $r->id }}" @selected(request('reader_id') == $r->id)>{{ $r->name }}</option>@endforeach
            </select></label>
        <label class="block"><span class="tr-label"><i class="fas fa-calendar" aria-hidden="true"></i> วันที่เริ่มต้น</span>
            <input type="date" name="date_from" value="{{ request('date_from') }}" class="tr-input"></label>
        <label class="block"><span class="tr-label"><i class="fas fa-calendar-check" aria-hidden="true"></i> วันที่สิ้นสุด</span>
            <input type="date" name="date_to" value="{{ request('date_to') }}" class="tr-input"></label>
        <div class="flex flex-wrap gap-2">
            <button type="submit" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
            <a href="{{ route('admin.nfc-transactions.index') }}" class="tr-btn"><i class="fas fa-rotate" aria-hidden="true"></i> รีเซ็ต</a>
            <a href="{{ route('admin.nfc-transactions.export', request()->only(['status', 'type', 'date_from', 'date_to'])) }}" class="tr-btn"><i class="fas fa-file-csv" aria-hidden="true"></i> ส่งออก CSV</a>
        </div>
    </form>

    <x-royal.card :title="'พบธุรกรรม '.number_format($transactions->total()).' รายการ'" icon="fa-receipt" flush>
        @if($transactions->isEmpty())
            <x-royal.empty icon="fa-receipt" title="ไม่พบธุรกรรม" text="ลองปรับเปลี่ยนตัวกรองหรือค้นหาใหม่" />
        @else
            <div class="tr-table-wrap"><table class="tr-table">
                <thead><tr><th>ธุรกรรม</th><th>บัตร / ผู้ใช้</th><th>เครื่องอ่าน / สถานที่</th><th>ประเภท</th><th class="num">จำนวนเงิน</th><th class="num">ยอดคงเหลือ</th><th>สถานะ</th><th>วันที่/เวลา</th><th class="act">จัดการ</th></tr></thead>
                <tbody>
                    @foreach($transactions as $tx)
                        <tr>
                            <td data-label="ธุรกรรม"><span class="tr-code" title="{{ $tx->transaction_id }}">{{ \Illuminate\Support\Str::limit($tx->transaction_id, 16) }}</span>
                                @if($tx->receipt_number)<span class="sub">{{ $tx->receipt_number }}</span>@endif</td>
                            <td data-label="บัตร / ผู้ใช้">
                                @if($tx->nfcCard){{ $tx->nfcCard->card_name ?: $tx->nfcCard->card_number }}<span class="sub">{{ $tx->nfcCard->masked_card_number }}@if($tx->user) · {{ $tx->user->name }}@endif</span>@else - @endif
                            </td>
                            <td data-label="เครื่องอ่าน / สถานที่">{{ $tx->nfcReader?->name ?? '-' }}@if($tx->location)<span class="sub"><i class="fas fa-location-dot" aria-hidden="true"></i> {{ \Illuminate\Support\Str::limit($tx->location, 30) }}</span>@endif</td>
                            <td data-label="ประเภท">@include('admin.nfc._tx-type')</td>
                            <td data-label="จำนวนเงิน" class="num">@include('admin.nfc._tx-amount')</td>
                            <td data-label="ยอดคงเหลือ" class="num">฿{{ number_format($tx->balance_after, 2) }}<span class="sub">ก่อน ฿{{ number_format($tx->balance_before, 2) }}</span></td>
                            <td data-label="สถานะ">@include('admin.nfc._tx-status')</td>
                            <td data-label="วันที่/เวลา">{{ $tx->created_at->format('d/m/Y') }}<span class="sub">{{ $tx->created_at->format('H:i:s') }}</span></td>
                            <td class="act"><a href="{{ route('admin.nfc-transactions.show', $tx) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดู</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            @if($transactions->hasPages())
                <div class="p-4">{{ $transactions->appends(request()->except('page'))->links('components.royal.pagination') }}</div>
            @endif
        @endif
    </x-royal.card>
</div>
@endsection
