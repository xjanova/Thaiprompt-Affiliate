@extends('layouts.admin-royal')

@section('title', 'ภาพรวมกระเป๋าคริปโต')

@section('content')
@php
    // ตัดศูนย์ท้ายทศนิยม (คอลัมน์เก็บ 18 ตำแหน่ง)
    $coin = fn ($v) => str_contains((string) $v, '.') ? rtrim(rtrim((string) $v, '0'), '.') : (string) $v;
    $txStatus = [
        'pending' => ['warning', 'fa-clock', 'รอดำเนินการ'], 'broadcasted' => ['info', 'fa-tower-broadcast', 'ส่งเข้าเครือข่ายแล้ว'],
        'confirming' => ['info', 'fa-spinner', 'รอการยืนยัน'], 'confirmed' => ['success', 'fa-circle-check', 'ยืนยันแล้ว'],
        'completed' => ['success', 'fa-circle-check', 'สำเร็จ'], 'failed' => ['danger', 'fa-circle-xmark', 'ล้มเหลว'],
        'cancelled' => ['neutral', 'fa-ban', 'ยกเลิก'], 'reviewing' => ['info', 'fa-magnifying-glass', 'กำลังตรวจสอบ'],
    ];
    $volumeMax = max(1, collect($volumeData)->max('total'));
@endphp
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="ภาพรวมกระเป๋าคริปโต" icon="fa-coins" sub="ภาพรวมระบบจัดการสกุลเงินดิจิทัล" class="!mb-0">
        <a href="{{ route('admin.crypto.transactions') }}" class="tr-btn"><i class="fas fa-right-left" aria-hidden="true"></i> ธุรกรรม</a>
        <a href="{{ route('admin.crypto.settings') }}" class="tr-btn"><i class="fas fa-gear" aria-hidden="true"></i> ตั้งค่า</a>
        <form action="{{ route('admin.crypto.scan-deposits') }}" method="POST" data-confirm="สแกนหารายการฝากบนบล็อกเชนตอนนี้ใช่ไหม" data-confirm-ok="สแกน">
            @csrf
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-satellite-dish" aria-hidden="true"></i> สแกนฝากเงิน</button>
        </form>
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="กระเป๋าทั้งหมด" :value="number_format($stats['total_wallets'])" icon="fa-wallet" :href="route('admin.crypto.wallets')"
                     :note="'ใช้งาน '.number_format($stats['active_wallets']).' · ผู้ใช้ '.number_format($stats['total_users']).' คน'" />
        <x-royal.kpi label="ฝากรอดำเนินการ" :value="number_format($stats['pending_deposits'])" icon="fa-circle-down" tone="info"
                     :href="route('admin.crypto.transactions', ['type' => 'deposit', 'status' => 'pending'])"
                     :note="'ยืนยันใน 24 ชม. '.number_format($stats['deposits_24h']).' รายการ'" />
        <x-royal.kpi label="ถอนรอดำเนินการ" :value="number_format($stats['pending_withdrawals'])" icon="fa-circle-up" tone="warning"
                     :href="route('admin.crypto.withdrawals', ['status' => 'pending'])"
                     :note="'ยืนยันใน 24 ชม. '.number_format($stats['withdrawals_24h']).' รายการ · รีวิว '.number_format($stats['reviewing_withdrawals'])" />
        <x-royal.kpi label="ปริมาณ 24 ชั่วโมง" :value="'฿'.number_format($stats['total_volume_24h'], 0)" icon="fa-chart-line" note="เฉพาะรายการที่สำเร็จและมีมูลค่าเป็นบาท" />
    </div>

    <x-royal.card title="ปริมาณธุรกรรมรายวัน" icon="fa-chart-column" hint="30 วันย้อนหลัง · เฉพาะรายการที่สำเร็จ">
        {{-- จอเล็กเลื่อนดูกราฟแนวนอนได้ --}}
        <div class="overflow-x-auto"><div class="min-w-[560px] pt-3">
        <div class="tr-bars">
            <span class="grid-l" style="top:0"><span>฿{{ number_format($volumeMax) }}</span></span>
            <span class="grid-l" style="top:50%"><span>฿{{ number_format($volumeMax / 2) }}</span></span>
            @foreach($volumeData as $day)
                <div class="tr-bar" tabindex="0">
                    <i style="height: {{ $day['total'] > 0 ? round($day['total'] / $volumeMax * 100, 2) : 0 }}%"></i>
                    <span class="tip"><b>{{ \Carbon\Carbon::parse($day['date'])->format('d/m') }}</b> ฝากและซื้อ ฿{{ number_format($day['deposits'], 2) }} · ถอนและขาย ฿{{ number_format($day['withdrawals'], 2) }}</span>
                </div>
            @endforeach
        </div>
        <div class="tr-bars-x">
            @foreach($volumeData as $i => $day)
                <span>{{ $i % 5 === 0 ? \Carbon\Carbon::parse($day['date'])->format('d/m') : '' }}</span>
            @endforeach
        </div>
        </div></div>
    </x-royal.card>

    <x-royal.card title="สถิติตามสกุลเงิน" icon="fa-coins">
        <x-slot:actions><a href="{{ route('admin.crypto.currencies') }}" class="tr-btn tr-btn-sm"><i class="fas fa-gear" aria-hidden="true"></i> จัดการสกุลเงิน</a></x-slot:actions>
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
            @forelse($currencyStats as $currency)
                @php($iconFile = 'icons/cryptocurrency/'.strtolower($currency->code).'.svg')
                <div class="rounded-[10px] border border-tr-border p-4 bg-tr-raised">
                    <div class="flex items-center gap-3 mb-3">
                        @if(file_exists(public_path($iconFile)))
                            <img src="{{ asset($iconFile) }}" alt="" class="w-9 h-9">
                        @else
                            <span class="w-9 h-9 grid place-items-center rounded-full border border-tr-gold-line text-tr-gold-ink font-bold">{{ strtoupper(substr($currency->code, 0, 1)) }}</span>
                        @endif
                        <span class="min-w-0 flex-1">
                            <b class="block truncate">{{ $currency->code }}</b>
                            <span class="tr-hint block truncate">{{ $currency->name }}</span>
                        </span>
                        <x-royal.status :value="$currency->is_active ? 'active' : 'inactive'" />
                    </div>
                    <dl class="tr-dl text-[13px]">
                        <div><dt>ธุรกรรม (30 วัน)</dt><dd class="tr-num">{{ number_format($currency->transactions_count ?? 0) }}</dd></div>
                        <div><dt>ค่าธรรมเนียมถอน</dt><dd class="tr-num">{{ $coin($currency->withdrawal_fee ?? 0) }} {{ $currency->withdrawal_fee_type === 'percentage' ? '%' : $currency->code }}</dd></div>
                    </dl>
                </div>
            @empty
                <div class="col-span-full"><x-royal.empty icon="fa-coins" title="ยังไม่มีสกุลเงินดิจิทัล" /></div>
            @endforelse
        </div>
    </x-royal.card>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4 md:gap-5 items-start">
        <x-royal.card title="ธุรกรรมล่าสุด" icon="fa-clock-rotate-left">
            <x-slot:actions><a href="{{ route('admin.crypto.transactions') }}" class="tr-btn tr-btn-sm">ดูทั้งหมด <i class="fas fa-arrow-right" aria-hidden="true"></i></a></x-slot:actions>
            <div class="max-h-96 overflow-y-auto divide-y divide-tr-line">
                @forelse($recentTransactions as $transaction)
                    @php($st = $txStatus[$transaction->status] ?? ['neutral', 'fa-circle', $transaction->status])
                    <div class="flex items-center gap-3 py-3">
                        <i class="fas {{ $transaction->is_incoming ? 'fa-circle-down text-tr-success' : 'fa-circle-up text-tr-warning' }} text-xl" aria-hidden="true"></i>
                        <div class="flex-1 min-w-0">
                            <b class="block truncate">{{ $transaction->user->name ?? 'ไม่ระบุ' }}</b>
                            <span class="tr-hint block">{{ $transaction->typeLabel() }} {{ $coin($transaction->amount) }} {{ $transaction->currency->code ?? '' }} · ฿{{ number_format($transaction->amount_thb ?? 0, 2) }} · {{ $transaction->created_at->diffForHumans() }}</span>
                        </div>
                        <x-royal.status :tone="$st[0]" :icon="$st[1]" :label="$st[2]" />
                    </div>
                @empty
                    <x-royal.empty title="ยังไม่มีธุรกรรม" />
                @endforelse
            </div>
        </x-royal.card>

        <x-royal.card title="คำขอถอนรอดำเนินการ" icon="fa-hourglass-half">
            <x-slot:actions><a href="{{ route('admin.crypto.withdrawals') }}" class="tr-btn tr-btn-sm">ดูทั้งหมด <i class="fas fa-arrow-right" aria-hidden="true"></i></a></x-slot:actions>
            <div class="max-h-96 overflow-y-auto divide-y divide-tr-line">
                @forelse($pendingWithdrawals as $withdrawal)
                    @php($st = $txStatus[$withdrawal->status] ?? ['neutral', 'fa-circle', $withdrawal->status])
                    <div class="flex items-center gap-3 py-3">
                        <i class="fas fa-money-bill-transfer text-xl text-tr-gold-ink" aria-hidden="true"></i>
                        <div class="flex-1 min-w-0">
                            <b class="block truncate">{{ $withdrawal->user->name ?? 'ไม่ระบุ' }}</b>
                            <span class="tr-hint block">{{ $coin($withdrawal->amount) }} {{ $withdrawal->currency->code ?? '' }} · {{ $withdrawal->created_at->diffForHumans() }}</span>
                            <span class="tr-code text-tr-muted block truncate">{{ $withdrawal->to_address }}</span>
                        </div>
                        <x-royal.status :tone="$st[0]" :icon="$st[1]" :label="$st[2]" />
                    </div>
                @empty
                    <x-royal.empty icon="fa-circle-check" title="ไม่มีคำขอถอนที่รอดำเนินการ" />
                @endforelse
            </div>
        </x-royal.card>
    </div>
</div>
@endsection
