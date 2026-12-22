@extends('layouts.admin-royal')

@section('title', 'ธุรกรรมคริปโต')

@section('content')
@php
    $coin = fn ($v) => str_contains((string) $v, '.') ? rtrim(rtrim((string) $v, '0'), '.') : (string) $v;
    $statusMap = [
        'pending' => ['warning', 'fa-clock', 'รอดำเนินการ'], 'broadcasted' => ['info', 'fa-tower-broadcast', 'ส่งเข้าเครือข่ายแล้ว'],
        'confirming' => ['info', 'fa-spinner', 'รอการยืนยัน'], 'confirmed' => ['success', 'fa-circle-check', 'ยืนยันแล้ว'],
        'completed' => ['success', 'fa-circle-check', 'สำเร็จ'], 'failed' => ['danger', 'fa-circle-xmark', 'ล้มเหลว'],
        'cancelled' => ['neutral', 'fa-ban', 'ยกเลิก'],
    ];
    $typeKeys = ['deposit', 'withdrawal', 'transfer_in', 'transfer_out', 'exchange_buy', 'exchange_sell', 'payment', 'refund', 'gas_fee'];
    $typeNames = [];
    foreach ($typeKeys as $key) { $typeNames[$key] = (new \App\Models\CryptoTransaction(['type' => $key]))->typeLabel(); }
@endphp
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="ธุรกรรมคริปโต" icon="fa-right-left" sub="ติดตามรายการฝาก ถอน และโอนทั้งหมด" :back="route('admin.crypto.dashboard')" class="!mb-0" />

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="รายการตามตัวกรอง" :value="number_format($transactions->total())" icon="fa-list" />
        <x-royal.kpi label="ฝากเงินในหน้านี้" :value="number_format($transactions->where('type', 'deposit')->count())" icon="fa-circle-down" tone="success" />
        <x-royal.kpi label="ถอนเงินในหน้านี้" :value="number_format($transactions->where('type', 'withdrawal')->count())" icon="fa-circle-up" tone="warning" />
        <x-royal.kpi label="รอดำเนินการในหน้านี้" :value="number_format($transactions->where('status', 'pending')->count())" icon="fa-clock" tone="info" />
    </div>

    <section class="tr-card">
        <form method="GET" class="tr-filter grid-cols-1 sm:grid-cols-2 xl:grid-cols-[1fr_1fr_1fr_1.4fr_auto]">
            <div>
                <label class="tr-label" for="f-type">ประเภท</label>
                <select id="f-type" name="type" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    @foreach($typeNames as $value => $label)<option value="{{ $value }}" @selected(request('type') === $value)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="tr-label" for="f-status">สถานะ</label>
                <select id="f-status" name="status" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    @foreach($statusMap as $value => $info)<option value="{{ $value }}" @selected(request('status') === $value)>{{ $info[2] }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="tr-label" for="f-currency">สกุลเงิน</label>
                <select id="f-currency" name="currency" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    @foreach($currencies as $currency)<option value="{{ $currency->code }}" @selected(request('currency') === $currency->code)>{{ $currency->code }} - {{ $currency->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="tr-label" for="f-hash">TX Hash</label>
                <input id="f-hash" type="text" name="tx_hash" value="{{ request('tx_hash') }}" class="tr-input" placeholder="ค้นหา TX Hash">
            </div>
            <div class="flex gap-2">
                <button type="submit" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-filter" aria-hidden="true"></i> กรอง</button>
                <a href="{{ route('admin.crypto.transactions') }}" class="tr-btn">ล้าง</a>
            </div>
        </form>
    </section>

    <x-royal.card title="รายการธุรกรรม" icon="fa-list" :hint="number_format($transactions->total()).' รายการ'" flush>
        @if($transactions->isEmpty())
            <x-royal.empty title="ไม่พบธุรกรรม" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ผู้ใช้</th><th>ประเภท</th><th class="num">จำนวน</th><th class="num">มูลค่า (THB)</th><th>TX Hash</th><th>สถานะ</th><th>วันที่</th><th class="act">จัดการ</th></tr></thead>
                    <tbody>
                        @foreach($transactions as $transaction)
                            @php($st = $statusMap[$transaction->status] ?? ['neutral', 'fa-circle', $transaction->status])
                            <tr>
                                <td data-label="ผู้ใช้"><span>{{ $transaction->user->name ?? 'ไม่ระบุ' }}<span class="sub">ID: {{ $transaction->user_id }}</span></span></td>
                                <td data-label="ประเภท" class="whitespace-nowrap">
                                    <span><i class="fas {{ $transaction->is_incoming ? 'fa-circle-down text-tr-success' : 'fa-circle-up text-tr-warning' }}" aria-hidden="true"></i> {{ $transaction->typeLabel() }}</span>
                                </td>
                                <td data-label="จำนวน" class="num"><b>{{ $coin($transaction->amount) }} {{ $transaction->currency->code ?? '' }}</b></td>
                                <td data-label="มูลค่า (THB)" class="num">฿{{ number_format($transaction->amount_thb ?? 0, 2) }}</td>
                                <td data-label="TX Hash">
                                    @if($transaction->tx_hash)
                                        <span class="tr-code" title="{{ $transaction->tx_hash }}">{{ substr($transaction->tx_hash, 0, 10) }}...{{ substr($transaction->tx_hash, -8) }}</span>
                                    @else
                                        <span class="text-tr-muted">-</span>
                                    @endif
                                </td>
                                <td data-label="สถานะ"><x-royal.status :tone="$st[0]" :icon="$st[1]" :label="$st[2]" /></td>
                                <td data-label="วันที่" class="whitespace-nowrap">{{ $transaction->created_at->format('d/m/Y H:i') }}</td>
                                <td class="act"><a href="{{ route('admin.crypto.wallets', ['user_id' => $transaction->user_id]) }}" class="tr-btn tr-btn-sm"><i class="fas fa-wallet" aria-hidden="true"></i> ดูกระเป๋า</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-royal.card>

    {{ $transactions->appends(request()->query())->links('components.royal.pagination') }}
</div>
@endsection
