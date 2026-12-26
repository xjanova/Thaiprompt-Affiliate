@extends('layouts.admin-royal')

@section('title', 'ธุรกรรมกระเป๋าแพลตฟอร์ม')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="ธุรกรรมกระเป๋าแพลตฟอร์ม" icon="fa-right-left" sub="รายการเข้า-ออกทั้งหมดของกระเป๋าแพลตฟอร์ม" :back="route('admin.platform-revenue.index')" />

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.platform-revenue.transactions')">
            <select name="wallet_id" class="tr-select" aria-label="กระเป๋า">
                <option value="">ทุกกระเป๋า</option>
                @foreach($wallets as $wallet)
                    <option value="{{ $wallet->id }}" @selected(($filters['wallet_id'] ?? '') == $wallet->id)>{{ $wallet->name }}</option>
                @endforeach
            </select>
            <select name="type" class="tr-select" aria-label="ประเภท">
                <option value="">ทุกประเภท</option>
                @foreach(['income' => 'รายรับ', 'expense' => 'รายจ่าย', 'transfer_in' => 'โอนเข้า', 'transfer_out' => 'โอนออก', 'adjustment' => 'ปรับยอด', 'refund' => 'คืนเงิน'] as $value => $text)
                    <option value="{{ $value }}" @selected(($filters['type'] ?? '') === $value)>{{ $text }}</option>
                @endforeach
            </select>
            <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="tr-input" aria-label="จากวันที่" title="จากวันที่">
            <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="tr-input" aria-label="ถึงวันที่" title="ถึงวันที่">
        </x-royal.toolbar>
        @if($transactions->isEmpty())
            <x-royal.empty title="ไม่พบรายการ" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ID</th><th>กระเป๋า</th><th>ประเภท</th><th class="num">จำนวน</th><th class="num">ยอดหลังรายการ</th><th>รายละเอียด</th><th>อ้างอิง</th><th>เวลา</th></tr></thead>
                    <tbody>
                        @foreach($transactions as $tx)
                            <tr>
                                <td data-label="ID" class="tr-num">#{{ $tx->id }}</td>
                                <td data-label="กระเป๋า">{{ $tx->wallet->name ?? '-' }}</td>
                                <td data-label="ประเภท">@include('admin.platform-revenue.partials.type')</td>
                                <td data-label="จำนวน" class="num">@include('admin.platform-revenue.partials.amount')</td>
                                <td data-label="ยอดหลังรายการ" class="num">฿{{ number_format($tx->balance_after, 2) }}</td>
                                <td data-label="รายละเอียด">{{ \Illuminate\Support\Str::limit($tx->description, 80) }}</td>
                                <td data-label="อ้างอิง">{{ $tx->reference_type ? $tx->reference_type.'#'.$tx->reference_id : '-' }}</td>
                                <td data-label="เวลา" class="whitespace-nowrap"><span>{{ $tx->created_at->format('d/m/Y') }}<span class="sub">{{ $tx->created_at->format('H:i') }} น.</span></span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    {{ $transactions->links('components.royal.pagination') }}
</div>
@endsection
