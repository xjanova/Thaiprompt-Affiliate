@extends('layouts.admin-v3')

@section('title', 'เติมเงินบัตร NFC')

@section('own-errors', '1')

@section('content')
<div class="">
    {{-- Header --}}
    <div class="flex items-center gap-3 mb-6">
        <a href="{{ route('admin.nfc-cards.show', $nfcCard) }}"
           class="text-tr-muted hover:text-tr-ink transition-colors">
            <i class="fas fa-arrow-left text-xl"></i>
        </a>
        <div>
            <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
                <i class="fas fa-money-bill-wave text-tr-success"></i>
                เติมเงินบัตร NFC
            </h1>
            <p class="text-sm text-tr-muted mt-1">
                เติมเงินเข้าบัตร <span class="font-mono font-semibold">{{ $nfcCard->card_number }}</span>
            </p>
        </div>
    </div>

    {{-- Error Messages --}}
    @if($errors->any())
        <div class="border-l-4 border-tr-danger text-tr-danger px-6 py-4 rounded-lg mb-6 bg-tr-danger-soft">
            <div class="flex items-start gap-3">
                <i class="fas fa-exclamation-circle text-xl mt-0.5"></i>
                <div class="flex-1">
                    <h3 class="font-semibold mb-2">พบข้อผิดพลาด:</h3>
                    <ul class="list-disc list-inside space-y-1">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Main Form --}}
        <div class="lg:col-span-2">
            <div class="rounded-xl border border-tr-border bg-tr-surface">
                <form action="{{ route('admin.nfc-cards.topup', $nfcCard) }}" method="POST" x-data="{
                    amount: '',
                    quickAmounts: [100, 500, 1000, 5000, 10000],
                    setAmount(value) {
                        this.amount = value;
                        $refs.amountInput.focus();
                    },
                    get newBalance() {
                        const currentBalance = {{ $nfcCard->balance }};
                        const topupAmount = parseFloat(this.amount) || 0;
                        return (currentBalance + topupAmount).toFixed(2);
                    },
                    formatNumber(num) {
                        return new Intl.NumberFormat('th-TH', {
                            minimumFractionDigits: 2,
                            maximumFractionDigits: 2
                        }).format(num);
                    }
                }">
                    @csrf

                    <div class="p-6 space-y-6">
                        {{-- Current Balance Display --}}
                        <div class="p-4 rounded-lg border border-tr-info bg-tr-info-soft">
                            <div class="flex items-center justify-between">
                                <div>
                                    <div class="text-sm text-tr-muted mb-1">ยอดเงินปัจจุบัน</div>
                                    <div class="text-3xl font-bold text-tr-info">
                                        ฿{{ number_format($nfcCard->balance, 2) }}
                                    </div>
                                </div>
                                <i class="fas fa-wallet text-4xl text-tr-info"></i>
                            </div>
                        </div>

                        {{-- Quick Amount Buttons --}}
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-3">
                                <i class="fas fa-zap mr-1"></i>
                                จำนวนเงินด่วน
                            </label>
                            <div class="grid grid-cols-3 md:grid-cols-5 gap-3">
                                <template x-for="quickAmount in quickAmounts" :key="quickAmount">
                                    <button type="button"
                                            @click="setAmount(quickAmount)"
                                            :class="amount == quickAmount ? 'text-white bg-tr-success-fill' : 'text-tr-ink hover:bg-tr-success-soft bg-tr-surface'"
                                            class="px-4 py-3 border border-tr-border rounded-lg font-semibold transition-colors">
                                        <span x-text="'฿' + quickAmount.toLocaleString()"></span>
                                    </button>
                                </template>
                            </div>
                        </div>

                        {{-- Amount Input --}}
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">
                                <i class="fas fa-money-bill mr-1"></i>
                                จำนวนเงินที่ต้องการเติม (บาท) <span class="text-tr-danger">*</span>
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                    <span class="text-tr-muted text-xl font-bold">฿</span>
                                </div>
                                <input type="number"
                                       name="amount"
                                       x-ref="amountInput"
                                       x-model="amount"
                                       min="1"
                                       step="0.01"
                                       required
                                       placeholder="0.00"
                                       class="w-full pl-12 pr-4 py-4 border-2 border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line text-2xl font-bold">
                            </div>
                            <p class="text-xs text-tr-muted mt-1">
                                <i class="fas fa-info-circle"></i>
                                กรอกจำนวนเงินที่ต้องการเติม ขั้นต่ำ 1 บาท
                            </p>
                        </div>

                        {{-- New Balance Preview --}}
                        <div x-show="amount > 0" x-transition class="p-4 rounded-lg border-2 border-tr-success bg-tr-success-soft">
                            <div class="flex items-center justify-between mb-2">
                                <span class="text-sm font-medium text-tr-ink">ยอดเงินหลังเติม:</span>
                                <span class="text-2xl font-bold text-tr-success">
                                    ฿<span x-text="formatNumber(newBalance)"></span>
                                </span>
                            </div>
                            <div class="flex items-center gap-2 text-xs text-tr-muted">
                                <i class="fas fa-calculator"></i>
                                <span>
                                    {{ number_format($nfcCard->balance, 2) }}
                                    <span class="mx-1">+</span>
                                    <span x-text="formatNumber(amount)"></span>
                                    <span class="mx-1">=</span>
                                    <span x-text="formatNumber(newBalance)"></span>
                                </span>
                            </div>
                        </div>

                        {{-- Notes --}}
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">
                                <i class="fas fa-sticky-note mr-1"></i>
                                หมายเหตุ (ไม่บังคับ)
                            </label>
                            <textarea name="notes"
                                      rows="3"
                                      placeholder="บันทึกรายละเอียดการเติมเงิน เช่น เหตุผล, ผู้อนุมัติ ฯลฯ"
                                      class="w-full px-4 py-3 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line resize-none">{{ old('notes') }}</textarea>
                        </div>
                    </div>

                    {{-- Form Actions --}}
                    <div class="px-6 py-4 rounded-b-xl flex justify-between items-center gap-4 bg-tr-sunken">
                        <a href="{{ route('admin.nfc-cards.show', $nfcCard) }}"
                           class="px-6 py-3 border border-tr-border text-tr-ink rounded-lg font-semibold hover:bg-tr-sunken transition-colors flex items-center gap-2 bg-tr-surface">
                            <i class="fas fa-times"></i>
                            ยกเลิก
                        </a>

                        <button type="submit"
                                x-bind:disabled="!amount || amount <= 0"
                                class="px-8 py-3 text-white rounded-lg font-semibold transition-all flex items-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed bg-tr-success-fill">
                            <i class="fas fa-check"></i>
                            ยืนยันเติมเงิน
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Card Info Sidebar --}}
        <div class="space-y-6">
            {{-- Card Preview --}}
            <div class="rounded-xl p-6 text-white bg-tr-navy">
                <h3 class="font-semibold text-white/85 mb-4 flex items-center gap-2">
                    <i class="fas fa-credit-card"></i>
                    ข้อมูลบัตร
                </h3>

                <div class="space-y-3">
                    <div>
                        <div class="text-xs text-white/85 mb-1">เลขบัตร</div>
                        <div class="font-mono font-bold text-lg">{{ $nfcCard->card_number }}</div>
                    </div>

                    @if($nfcCard->card_name)
                        <div>
                            <div class="text-xs text-white/85 mb-1">ชื่อบัตร</div>
                            <div class="font-semibold">{{ $nfcCard->card_name }}</div>
                        </div>
                    @endif

                    <div>
                        <div class="text-xs text-white/85 mb-1">ประเภท</div>
                        <div class="font-semibold">
                            @if($nfcCard->card_type === 'standard')
                                <i class="fas fa-star mr-1"></i>มาตรฐาน
                            @elseif($nfcCard->card_type === 'premium')
                                <i class="fas fa-gem mr-1"></i>พรีเมียม
                            @elseif($nfcCard->card_type === 'vip')
                                <i class="fas fa-crown mr-1"></i>วีไอพี
                            @endif
                        </div>
                    </div>

                    @if($nfcCard->user)
                        <div class="pt-3 mt-3 border-t border-tr-success">
                            <div class="text-xs text-white/85 mb-1">ผู้ถือบัตร</div>
                            <div class="font-semibold">{{ $nfcCard->user->name }}</div>
                            <div class="text-xs text-white/85 mt-1">{{ $nfcCard->user->email }}</div>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Transaction History Preview --}}
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <h3 class="font-semibold text-tr-ink mb-4 flex items-center gap-2">
                    <i class="fas fa-history text-tr-warning"></i>
                    ธุรกรรมล่าสุด
                </h3>

                @if($nfcCard->transactions && $nfcCard->transactions()->count() > 0)
                    <div class="space-y-2">
                        @foreach($nfcCard->transactions()->latest()->limit(5)->get() as $transaction)
                            <div class="flex items-center justify-between py-2 border-b border-tr-border last:border-0">
                                <div>
                                    <div class="text-xs text-tr-muted">
                                        {{ $transaction->created_at->format('d/m/Y H:i') }}
                                    </div>
                                    <div class="text-sm font-medium text-tr-ink">
                                        {{ $transaction->type }}
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="font-bold {{ $transaction->amount >= 0 ? 'text-tr-success' : 'text-tr-danger' }}">
                                        {{ $transaction->amount >= 0 ? '+' : '' }}฿{{ number_format(abs($transaction->amount), 2) }}
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="text-center py-6 text-tr-muted">
                        <i class="fas fa-receipt text-3xl mb-2 text-tr-muted"></i>
                        <p class="text-sm">ยังไม่มีธุรกรรม</p>
                    </div>
                @endif
            </div>

            {{-- Info Card --}}
            <div class="rounded-xl p-6 border border-tr-warning bg-tr-warning-soft">
                <h3 class="font-semibold text-tr-ink mb-3 flex items-center gap-2">
                    <i class="fas fa-info-circle text-tr-warning"></i>
                    ข้อมูลการเติมเงิน
                </h3>
                <ul class="space-y-2 text-sm text-tr-ink">
                    <li class="flex items-start gap-2">
                        <i class="fas fa-check text-tr-success mt-0.5"></i>
                        <span>จำนวนเงินจะถูกเพิ่มเข้าบัตรทันที</span>
                    </li>
                    <li class="flex items-start gap-2">
                        <i class="fas fa-check text-tr-success mt-0.5"></i>
                        <span>ผู้ถือบัตรจะได้รับการแจ้งเตือน (ถ้ามี)</span>
                    </li>
                    <li class="flex items-start gap-2">
                        <i class="fas fa-check text-tr-success mt-0.5"></i>
                        <span>ธุรกรรมจะถูกบันทึกในประวัติ</span>
                    </li>
                    <li class="flex items-start gap-2">
                        <i class="fas fa-check text-tr-success mt-0.5"></i>
                        <span>ไม่มีค่าธรรมเนียมการเติมเงิน</span>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</div>
@endsection

@push('styles')
<style>
    /* Remove number input spinners */
    input[type=number]::-webkit-inner-spin-button,
    input[type=number]::-webkit-outer-spin-button {
        -webkit-appearance: none;
        margin: 0;
    }

    input[type=number] {
        -moz-appearance: textfield;
    }
</style>
@endpush
