@extends('layouts.admin-royal')

@section('title', 'เติมเงินบัตร NFC')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="เติมเงินบัตร NFC" icon="fa-money-bill-wave" :sub="'เติมเงินเข้าบัตร '.$nfcCard->card_number" :back="route('admin.nfc-cards.show', $nfcCard)" class="!mb-0" />

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
        <form action="{{ route('admin.nfc-cards.topup', $nfcCard) }}" method="POST" class="xl:col-span-2" x-data="{
            amount: @js((string) old('amount', '')),
            quickAmounts: [100, 500, 1000, 5000, 10000],
            setAmount(value) { this.amount = value; this.$refs.amountInput.focus(); },
            get newBalance() { return @js((float) $nfcCard->balance) + (parseFloat(this.amount) || 0); },
            formatNumber(num) { return new Intl.NumberFormat('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(num); },
        }">
            @csrf
            <x-royal.card title="จำนวนเงินที่ต้องการเติม" icon="fa-coins">
                <div class="space-y-4">
                    <x-royal.alert tone="info">ยอดเงินปัจจุบัน <b>฿{{ number_format($nfcCard->balance, 2) }}</b></x-royal.alert>
                    <div>
                        <span class="tr-label"><i class="fas fa-bolt" aria-hidden="true"></i> จำนวนเงินด่วน</span>
                        <div class="grid grid-cols-3 md:grid-cols-5 gap-2">
                            <template x-for="quickAmount in quickAmounts" :key="quickAmount">
                                <button type="button" class="tr-btn" :class="amount == quickAmount && 'tr-btn-primary'" @click="setAmount(quickAmount)" x-text="'฿' + quickAmount.toLocaleString()"></button>
                            </template>
                        </div>
                    </div>
                    <label class="block"><span class="tr-label">จำนวนเงินที่ต้องการเติม (บาท) <span class="text-tr-danger">*</span></span>
                        <input type="number" name="amount" x-ref="amountInput" x-model="amount" min="1" step="0.01" required placeholder="0.00" class="tr-input text-2xl font-bold">
                        <span class="tr-hint">ขั้นต่ำ 1 บาท</span></label>
                    <div x-show="amount > 0" x-cloak class="rounded-xl border border-tr-success bg-tr-success-soft p-4 flex flex-wrap items-center justify-between gap-2">
                        <span>ยอดเงินหลังเติม</span>
                        <b class="text-2xl text-tr-success">฿<span x-text="formatNumber(newBalance)"></span></b>
                    </div>
                    <label class="block"><span class="tr-label">หมายเหตุ (ไม่บังคับ)</span>
                        <textarea name="notes" rows="3" class="tr-textarea" placeholder="บันทึกรายละเอียดการเติมเงิน เช่น เหตุผล, ผู้อนุมัติ ฯลฯ">{{ old('notes') }}</textarea></label>
                    <div class="flex flex-wrap justify-end gap-2">
                        <a href="{{ route('admin.nfc-cards.show', $nfcCard) }}" class="tr-btn">ยกเลิก</a>
                        <button type="submit" :disabled="!amount || amount <= 0" class="tr-btn tr-btn-primary"><i class="fas fa-check" aria-hidden="true"></i> ยืนยันเติมเงิน</button>
                    </div>
                </div>
            </x-royal.card>
        </form>

        <div class="space-y-4 md:space-y-5">
            <x-royal.card title="ข้อมูลบัตร" icon="fa-credit-card">
                <dl class="tr-dl">
                    <div><dt>เลขบัตร</dt><dd><span class="tr-code">{{ $nfcCard->card_number }}</span></dd></div>
                    @if($nfcCard->card_name)<div><dt>ชื่อบัตร</dt><dd>{{ $nfcCard->card_name }}</dd></div>@endif
                    <div><dt>ประเภท</dt><dd>{{ ['standard' => 'มาตรฐาน', 'premium' => 'พรีเมียม', 'vip' => 'วีไอพี'][$nfcCard->card_type] ?? $nfcCard->card_type }}</dd></div>
                    @if($nfcCard->user)<div><dt>ผู้ถือบัตร</dt><dd>{{ $nfcCard->user->name }}<br><span class="tr-hint">{{ $nfcCard->user->email }}</span></dd></div>@endif
                </dl>
            </x-royal.card>
            <x-royal.card title="ธุรกรรมล่าสุด" icon="fa-clock-rotate-left">
                @forelse($nfcCard->transactions()->latest()->limit(5)->get() as $tx)
                    <div class="flex items-center justify-between gap-3 py-2 border-b border-tr-border">
                        <span>{{ $tx->type_label }}<span class="tr-hint block">{{ $tx->created_at->format('d/m/Y H:i') }}</span></span>
                        <span>@include('admin.nfc._tx-amount')</span>
                    </div>
                @empty
                    <x-royal.empty icon="fa-receipt" title="ยังไม่มีธุรกรรม" />
                @endforelse
            </x-royal.card>
            <x-royal.card title="ข้อมูลการเติมเงิน" icon="fa-circle-info">
                <ul class="list-disc pl-5 m-0 space-y-1">
                    <li>จำนวนเงินจะถูกเพิ่มเข้าบัตรทันที</li>
                    <li>ธุรกรรมจะถูกบันทึกในประวัติ</li>
                    <li>ไม่มีค่าธรรมเนียมการเติมเงิน</li>
                </ul>
            </x-royal.card>
        </div>
    </div>
</div>
@endsection
