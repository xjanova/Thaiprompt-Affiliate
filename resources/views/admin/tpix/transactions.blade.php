@extends('layouts.admin-royal')

@section('title', 'TPIX Transactions')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="ธุรกรรม TPIX" icon="fa-right-left" sub="ธุรกรรมทั้งหมดในระบบ TPIX Blockchain" :back="route('admin.tpix.dashboard')" />

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="จำนวนรายการ (ตามตัวกรอง)" :value="number_format($stats['total_count'])" icon="fa-list" />
        <x-royal.kpi label="ยืนยันแล้วทั้งระบบ" :value="number_format($stats['confirmed_count'])" icon="fa-circle-check" tone="success" />
        <x-royal.kpi label="รอดำเนินการทั้งระบบ" :value="number_format($stats['pending_count'])" icon="fa-clock" tone="warning" />
        <x-royal.kpi label="ยอดรวม (ตามตัวกรอง)" :value="number_format($stats['total_amount'], 2)" unit="TPIX" icon="fa-coins" />
    </div>

    <section class="tr-card">
        <form method="GET" action="{{ route('admin.tpix.transactions') }}" class="tr-filter grid-cols-1 sm:grid-cols-2 xl:grid-cols-6">
            <div>
                <label class="tr-label" for="f-type">ประเภท</label>
                <select id="f-type" name="type" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    @foreach(['deposit' => 'ฝาก', 'withdrawal' => 'ถอน', 'transfer' => 'โอน', 'swap' => 'แลกเปลี่ยน'] as $value => $text)
                        <option value="{{ $value }}" @selected(request('type') == $value)>{{ $text }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="tr-label" for="f-status">สถานะ</label>
                <select id="f-status" name="status" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    @foreach(['pending' => 'รอดำเนินการ', 'confirmed' => 'ยืนยันแล้ว', 'failed' => 'ไม่สำเร็จ'] as $value => $text)
                        <option value="{{ $value }}" @selected(request('status') == $value)>{{ $text }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="tr-label" for="f-from">จากวันที่</label>
                <input id="f-from" type="date" name="date_from" value="{{ request('date_from') }}" class="tr-input">
            </div>
            <div>
                <label class="tr-label" for="f-to">ถึงวันที่</label>
                <input id="f-to" type="date" name="date_to" value="{{ request('date_to') }}" class="tr-input">
            </div>
            <div>
                <label class="tr-label" for="f-search">ค้นหา</label>
                <input id="f-search" type="search" name="search" value="{{ request('search') }}" placeholder="TX Hash, ที่อยู่..." class="tr-input">
            </div>
            <div class="flex gap-2">
                <button type="submit" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-filter" aria-hidden="true"></i>กรอง</button>
                <a href="{{ route('admin.tpix.transactions') }}" class="tr-btn" aria-label="รีเซ็ตตัวกรอง" title="รีเซ็ตตัวกรอง"><i class="fas fa-rotate-left" aria-hidden="true"></i></a>
            </div>
        </form>
    </section>

    <x-royal.card :title="'ธุรกรรม ('.number_format($transactions->total()).' รายการ)'" icon="fa-list" :flush="true">
        @if($transactions->isEmpty())
            <x-royal.empty title="ไม่พบธุรกรรม" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>TX Hash</th><th>ประเภท</th><th>ผู้ใช้</th><th class="num">จำนวน</th><th>สถานะ</th><th>เวลา</th><th class="act">จัดการ</th></tr></thead>
                    <tbody>
                        @foreach($transactions as $tx)
                            <tr>
                                <td data-label="TX Hash" class="font-mono">{{ $tx->tx_hash ? \Illuminate\Support\Str::limit($tx->tx_hash, 16) : '-' }}</td>
                                <td data-label="ประเภท">@include('admin.tpix.partials.badges', ['part' => 'type'])</td>
                                <td data-label="ผู้ใช้"><span>{{ $tx->user->name ?? '-' }}<span class="sub">{{ $tx->user->email ?? '' }}</span></span></td>
                                <td data-label="จำนวน" class="num"><b>{{ number_format($tx->amount, 4) }}</b> TPIX</td>
                                <td data-label="สถานะ">@include('admin.tpix.partials.badges', ['part' => 'status'])</td>
                                <td data-label="เวลา">{{ $tx->created_at->format('d/m/Y H:i') }}</td>
                                <td data-label="จัดการ" class="act"><a href="{{ route('admin.tpix.transactions.details', $tx->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i>ดู</a></td>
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
