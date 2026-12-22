@extends('layouts.admin-v3')

@section('title', 'แก้ไขบัตร NFC')

@section('own-errors', '1')

@section('content')
<div class="">
    {{-- Header --}}
    <div class="flex items-center gap-3 mb-6">
        <a href="{{ route('admin.nfc-cards.show', $nfcCard) }}"
           class="text-tr-muted hover:text-tr-ink transition-colors">
            <i class="fas fa-arrow-left text-xl"></i>
        </a>
        <div class="flex-1">
            <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
                <i class="fas fa-edit text-tr-info"></i>
                แก้ไขบัตร NFC
            </h1>
            <p class="text-sm text-tr-muted mt-1">
                แก้ไขข้อมูลบัตร: <span class="font-mono font-semibold">{{ $nfcCard->card_number }}</span>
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

    {{-- Form Card --}}
    <div class="rounded-xl border border-tr-border bg-tr-surface">
        <form action="{{ route('admin.nfc-cards.update', $nfcCard) }}" method="POST" x-data="{
            cardType: '{{ old('card_type', $nfcCard->card_type) }}',
            hasExpiry: {{ old('expires_at', $nfcCard->expires_at) ? 'true' : 'false' }},
            hasCreditLimit: {{ old('credit_limit', $nfcCard->credit_limit) > 0 ? 'true' : 'false' }}
        }">
            @csrf
            @method('PUT')

            <div class="p-6 space-y-6">
                {{-- Card Info Section (Read-only) --}}
                <div class="border-b border-tr-border pb-6">
                    <h2 class="text-xl font-semibold text-tr-ink mb-4 flex items-center gap-2">
                        <i class="fas fa-info-circle text-tr-info"></i>
                        ข้อมูลบัตร
                    </h2>

                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                        {{-- Card Number (Read-only) --}}
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">
                                <i class="fas fa-credit-card mr-1"></i>
                                เลขบัตร
                            </label>
                            <div class="px-4 py-3 border border-tr-border rounded-lg font-mono text-tr-ink bg-tr-sunken">
                                {{ $nfcCard->card_number }}
                            </div>
                            <p class="text-xs text-tr-muted mt-1">
                                <i class="fas fa-lock"></i>
                                เลขบัตรไม่สามารถแก้ไขได้
                            </p>
                        </div>

                        {{-- Card Name --}}
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">
                                <i class="fas fa-tag mr-1"></i>
                                ชื่อบัตร
                            </label>
                            <input type="text"
                                   name="card_name"
                                   value="{{ old('card_name', $nfcCard->card_name) }}"
                                   placeholder="เช่น บัตรพนักงาน, บัตร VIP"
                                   class="w-full px-4 py-3 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
                        </div>
                    </div>
                </div>

                {{-- Card Type Section --}}
                <div class="border-b border-tr-border pb-6">
                    <h2 class="text-xl font-semibold text-tr-ink mb-4 flex items-center gap-2">
                        <i class="fas fa-layer-group text-tr-gold-ink"></i>
                        ประเภทบัตร
                    </h2>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        {{-- Standard Card --}}
                        <label class="relative cursor-pointer">
                            <input type="radio"
                                   name="card_type"
                                   value="standard"
                                   x-model="cardType"
                                   {{ old('card_type', $nfcCard->card_type) === 'standard' ? 'checked' : '' }}
                                   class="peer sr-only">
                            <div class="border-2 border-tr-border peer-checked:border-tr-info peer-checked:bg-tr-info-soft rounded-xl p-6 transition-all">
                                <div class="text-center">
                                    <i class="fas fa-star text-4xl text-tr-muted peer-checked:text-tr-info mb-3"></i>
                                    <h3 class="font-semibold text-tr-ink mb-1">มาตรฐาน</h3>
                                    <p class="text-sm text-tr-muted">บัตรทั่วไป</p>
                                </div>
                            </div>
                        </label>

                        {{-- Premium Card --}}
                        <label class="relative cursor-pointer">
                            <input type="radio"
                                   name="card_type"
                                   value="premium"
                                   x-model="cardType"
                                   {{ old('card_type', $nfcCard->card_type) === 'premium' ? 'checked' : '' }}
                                   class="peer sr-only">
                            <div class="border-2 border-tr-border peer-checked:border-tr-gold-line peer-checked:bg-tr-raised rounded-xl p-6 transition-all">
                                <div class="text-center">
                                    <i class="fas fa-gem text-4xl text-tr-muted peer-checked:text-tr-gold-ink mb-3"></i>
                                    <h3 class="font-semibold text-tr-ink mb-1">พรีเมียม</h3>
                                    <p class="text-sm text-tr-muted">สิทธิพิเศษเพิ่ม</p>
                                </div>
                            </div>
                        </label>

                        {{-- VIP Card --}}
                        <label class="relative cursor-pointer">
                            <input type="radio"
                                   name="card_type"
                                   value="vip"
                                   x-model="cardType"
                                   {{ old('card_type', $nfcCard->card_type) === 'vip' ? 'checked' : '' }}
                                   class="peer sr-only">
                            <div class="border-2 border-tr-border peer-checked:border-tr-warning peer-checked:bg-tr-warning-soft rounded-xl p-6 transition-all">
                                <div class="text-center">
                                    <i class="fas fa-crown text-4xl text-tr-muted peer-checked:text-tr-warning mb-3"></i>
                                    <h3 class="font-semibold text-tr-ink mb-1">วีไอพี</h3>
                                    <p class="text-sm text-tr-muted">สิทธิสูงสุด</p>
                                </div>
                            </div>
                        </label>
                    </div>
                </div>

                {{-- Limits Section --}}
                <div class="border-b border-tr-border pb-6">
                    <h2 class="text-xl font-semibold text-tr-ink mb-4 flex items-center gap-2">
                        <i class="fas fa-wallet text-tr-success"></i>
                        วงเงิน
                    </h2>

                    <div class="grid grid-cols-1 lg:grid-cols-1 gap-6">
                        {{-- Credit Limit --}}
                        <div>
                            <label class="flex items-center justify-between mb-2">
                                <span class="text-sm font-medium text-tr-ink">
                                    <i class="fas fa-credit-card mr-1"></i>
                                    วงเงินเครดิต (บาท)
                                </span>
                                <label class="flex items-center gap-2">
                                    <input type="checkbox"
                                           x-model="hasCreditLimit"
                                           class="rounded border-tr-field text-tr-info focus:ring-tr-gold-line">
                                    <span class="text-xs text-tr-muted">เปิดใช้งาน</span>
                                </label>
                            </label>
                            <input type="number"
                                   name="credit_limit"
                                   value="{{ old('credit_limit', $nfcCard->credit_limit) }}"
                                   min="0"
                                   step="0.01"
                                   x-bind:disabled="!hasCreditLimit"
                                   class="w-full px-4 py-3 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line disabled:bg-tr-sunken disabled:cursor-not-allowed">
                            <p class="text-xs text-tr-muted mt-1">
                                <i class="fas fa-info-circle"></i>
                                วงเงินสูงสุดที่สามารถใช้เกินยอดคงเหลือ
                            </p>
                        </div>
                    </div>

                    {{-- Current Balance Info --}}
                    <div class="mt-4 p-4 rounded-lg border border-tr-info bg-tr-info-soft">
                        <div class="flex items-center gap-2 text-sm text-tr-ink">
                            <i class="fas fa-info-circle text-tr-info"></i>
                            <span>ยอดคงเหลือปัจจุบัน:</span>
                            <span class="font-bold text-tr-info">฿{{ number_format($nfcCard->balance, 2) }}</span>
                        </div>
                        <p class="text-xs text-tr-muted mt-1 ml-6">
                            หากต้องการเติมเงิน กรุณาใช้ฟังก์ชัน "เติมเงิน" แทน
                        </p>
                    </div>
                </div>

                {{-- Expiry Date Section --}}
                <div class="border-b border-tr-border pb-6">
                    <h2 class="text-xl font-semibold text-tr-ink mb-4 flex items-center gap-2">
                        <i class="fas fa-calendar-alt text-tr-warning"></i>
                        วันหมดอายุ
                    </h2>

                    <div>
                        <label class="flex items-center gap-2 mb-3">
                            <input type="checkbox"
                                   x-model="hasExpiry"
                                   class="rounded border-tr-field text-tr-info focus:ring-tr-gold-line">
                            <span class="text-sm text-tr-ink">กำหนดวันหมดอายุ</span>
                        </label>

                        <div x-show="hasExpiry" x-transition class="max-w-md">
                            <input type="date"
                                   name="expires_at"
                                   value="{{ old('expires_at', $nfcCard->expires_at ? $nfcCard->expires_at->format('Y-m-d') : '') }}"
                                   min="{{ date('Y-m-d') }}"
                                   x-bind:required="hasExpiry"
                                   class="w-full px-4 py-3 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
                            <p class="text-xs text-tr-muted mt-1">
                                <i class="fas fa-info-circle"></i>
                                บัตรจะหมดอายุและไม่สามารถใช้งานได้หลังวันที่กำหนด
                            </p>
                        </div>
                    </div>
                </div>

                {{-- Notes Section --}}
                <div>
                    <h2 class="text-xl font-semibold text-tr-ink mb-4 flex items-center gap-2">
                        <i class="fas fa-sticky-note text-tr-warning"></i>
                        หมายเหตุ
                    </h2>

                    <textarea name="notes"
                              rows="4"
                              placeholder="บันทึกข้อมูลเพิ่มเติมเกี่ยวกับบัตรนี้..."
                              class="w-full px-4 py-3 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line resize-none">{{ old('notes', $nfcCard->notes) }}</textarea>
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
                        class="px-8 py-3 rounded-lg font-semibold transition-all flex items-center gap-2 bg-tr-primary text-tr-on-primary">
                    <i class="fas fa-save"></i>
                    บันทึกการแก้ไข
                </button>
            </div>
        </form>
    </div>

    {{-- Card Status Info --}}
    <div class="mt-6 grid grid-cols-1 md:grid-cols-2 gap-6">
        {{-- Card Status --}}
        <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
            <h3 class="font-semibold text-tr-ink mb-4 flex items-center gap-2">
                <i class="fas fa-info-circle text-tr-info"></i>
                สถานะบัตร
            </h3>
            <div class="space-y-3 text-sm">
                <div class="flex justify-between">
                    <span class="text-tr-muted">สถานะ:</span>
                    <span class="font-semibold">
                        @if($nfcCard->status === 'active')
                            <span class="text-tr-success">
                                <i class="fas fa-check-circle"></i> ใช้งานอยู่
                            </span>
                        @elseif($nfcCard->status === 'blocked')
                            <span class="text-tr-danger">
                                <i class="fas fa-ban"></i> บล็อก
                            </span>
                        @else
                            <span class="text-tr-muted">
                                <i class="fas fa-times-circle"></i> ไม่ใช้งาน
                            </span>
                        @endif
                    </span>
                </div>
                <div class="flex justify-between">
                    <span class="text-tr-muted">การจับคู่:</span>
                    <span class="font-semibold">
                        @if($nfcCard->is_paired)
                            <span class="text-tr-info">
                                <i class="fas fa-link"></i> จับคู่แล้ว
                            </span>
                        @else
                            <span class="text-tr-muted">
                                <i class="fas fa-unlink"></i> ยังไม่ได้จับคู่
                            </span>
                        @endif
                    </span>
                </div>
                <div class="flex justify-between">
                    <span class="text-tr-muted">สร้างเมื่อ:</span>
                    <span class="font-semibold text-tr-ink">
                        {{ $nfcCard->created_at->format('d/m/Y H:i') }}
                    </span>
                </div>
            </div>
        </div>

        {{-- Quick Actions --}}
        <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
            <h3 class="font-semibold text-tr-ink mb-4 flex items-center gap-2">
                <i class="fas fa-bolt text-tr-warning"></i>
                การจัดการด่วน
            </h3>
            <div class="space-y-2">
                <a href="{{ route('admin.nfc-cards.topup-form', $nfcCard) }}"
                   class="block w-full px-4 py-2 hover:opacity-90 text-white rounded-lg font-medium transition-colors text-center bg-tr-success-fill">
                    <i class="fas fa-money-bill-wave mr-2"></i>
                    เติมเงิน
                </a>
                @if(!$nfcCard->is_paired)
                    <a href="{{ route('admin.nfc-cards.pair-form', $nfcCard) }}"
                       class="block w-full px-4 py-2 hover:bg-tr-primary-hover rounded-lg font-medium transition-colors text-center bg-tr-primary text-tr-on-primary">
                        <i class="fas fa-link mr-2"></i>
                        จับคู่กับผู้ใช้
                    </a>
                @endif
                <a href="{{ route('admin.nfc-cards.show', $nfcCard) }}"
                   class="block w-full px-4 py-2 hover:bg-tr-primary-hover rounded-lg font-medium transition-colors text-center bg-tr-primary text-tr-on-primary">
                    <i class="fas fa-eye mr-2"></i>
                    ดูรายละเอียดเต็ม
                </a>
            </div>
        </div>
    </div>
</div>
@endsection
