@extends('layouts.admin-royal')

@section('title', 'แก้ไขบัตร NFC')

@section('content')
@php
    $state = ['active' => ['success', 'fa-circle-check', 'ใช้งานอยู่'], 'inactive' => ['neutral', 'fa-circle-xmark', 'ไม่ใช้งาน'], 'blocked' => ['danger', 'fa-ban', 'บล็อก'], 'suspended' => ['warning', 'fa-circle-pause', 'พักการใช้งาน'], 'expired' => ['warning', 'fa-clock', 'หมดอายุ'], 'pending' => ['warning', 'fa-clock', 'รอเปิดใช้งาน']][$nfcCard->status] ?? ['neutral', 'fa-circle', $nfcCard->status];
    $expires = old('expires_at', $nfcCard->expires_at?->format('Y-m-d'));
@endphp
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="แก้ไขบัตร NFC" icon="fa-pen" :sub="$nfcCard->card_number" :back="route('admin.nfc-cards.show', $nfcCard)" class="!mb-0">
        <a href="{{ route('admin.nfc-cards.topup-form', $nfcCard) }}" class="tr-btn"><i class="fas fa-money-bill-wave" aria-hidden="true"></i> เติมเงิน</a>
        @if(!$nfcCard->is_paired)
            <a href="{{ route('admin.nfc-cards.pair-form', $nfcCard) }}" class="tr-btn"><i class="fas fa-link" aria-hidden="true"></i> จับคู่กับผู้ใช้</a>
        @endif
        <a href="{{ route('admin.nfc-cards.show', $nfcCard) }}" class="tr-btn"><i class="fas fa-eye" aria-hidden="true"></i> ดูรายละเอียดเต็ม</a>
    </x-royal.page-header>

    <form action="{{ route('admin.nfc-cards.update', $nfcCard) }}" method="POST" class="space-y-4 md:space-y-5"
          x-data="{ hasExpiry: @js((bool) $expires), hasCreditLimit: @js((float) old('credit_limit', $nfcCard->credit_limit) > 0) }">
        @csrf
        @method('PUT')
        <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
            <x-royal.card title="ข้อมูลบัตร" icon="fa-credit-card">
                <div class="space-y-4">
                    <div><span class="tr-label">เลขบัตร</span><span class="tr-code block">{{ $nfcCard->card_number }}</span>
                        <span class="tr-hint"><i class="fas fa-lock" aria-hidden="true"></i> เลขบัตรไม่สามารถแก้ไขได้</span></div>
                    <label class="block"><span class="tr-label">ชื่อบัตร</span>
                        <input type="text" name="card_name" value="{{ old('card_name', $nfcCard->card_name) }}" placeholder="เช่น บัตรพนักงาน, บัตร VIP" class="tr-input"></label>
                    <div><span class="tr-label">ประเภทบัตร <span class="text-tr-danger">*</span></span>
                        @include('admin.nfc-cards._type-radios', ['selected' => old('card_type', $nfcCard->card_type)])</div>
                </div>
            </x-royal.card>

            <x-royal.card title="วงเงินและวันหมดอายุ" icon="fa-wallet">
                <div class="space-y-4">
                    <div>
                        <label class="flex items-center gap-2 cursor-pointer mb-2">
                            {{-- ปิดวงเงิน = ส่ง 0 (ของเดิมช่องถูก disable ค่าเก่าจึงค้าง) --}}
                            <input type="checkbox" class="tr-check" x-model="hasCreditLimit" @change="if (!hasCreditLimit) $refs.credit.value = 0"> เปิดใช้วงเงินเครดิต
                        </label>
                        <input type="number" name="credit_limit" x-ref="credit" value="{{ old('credit_limit', $nfcCard->credit_limit) }}" min="0" step="0.01" :readonly="!hasCreditLimit" class="tr-input" aria-label="วงเงินเครดิต (บาท)">
                        <span class="tr-hint">วงเงินสูงสุดที่ใช้เกินยอดคงเหลือได้ (บาท)</span>
                    </div>
                    <div>
                        <label class="flex items-center gap-2 cursor-pointer mb-2">
                            <input type="checkbox" class="tr-check" x-model="hasExpiry" @change="if (!hasExpiry) $refs.expires.value = ''"> กำหนดวันหมดอายุ
                        </label>
                        <div x-show="hasExpiry" x-cloak>
                            <input type="date" name="expires_at" x-ref="expires" value="{{ $expires }}" @if(! $nfcCard->expires_at?->isPast()) min="{{ date('Y-m-d') }}" @endif :required="hasExpiry" class="tr-input" aria-label="วันหมดอายุ">
                            <span class="tr-hint">บัตรจะใช้งานไม่ได้หลังวันที่กำหนด</span>
                        </div>
                    </div>
                    <x-royal.alert tone="info">ยอดคงเหลือปัจจุบัน <b>฿{{ number_format($nfcCard->balance, 2) }}</b> — หากต้องการเติมเงิน กรุณาใช้ฟังก์ชัน "เติมเงิน" แทน</x-royal.alert>
                </div>
            </x-royal.card>

            <x-royal.card title="หมายเหตุและสถานะ" icon="fa-circle-info">
                <textarea name="notes" rows="4" class="tr-textarea" aria-label="หมายเหตุ" placeholder="บันทึกข้อมูลเพิ่มเติมเกี่ยวกับบัตรนี้...">{{ old('notes', $nfcCard->notes) }}</textarea>
                <dl class="tr-dl mt-3">
                    <div><dt>สถานะ</dt><dd><x-royal.status :tone="$state[0]" :icon="$state[1]" :label="$state[2]" /></dd></div>
                    <div><dt>การจับคู่</dt><dd>{{ $nfcCard->is_paired ? 'จับคู่แล้ว' : 'ยังไม่ได้จับคู่' }}</dd></div>
                    <div><dt>สร้างเมื่อ</dt><dd>{{ $nfcCard->created_at->format('d/m/Y H:i') }}</dd></div>
                </dl>
            </x-royal.card>
        </div>

        <div class="tr-card p-4 flex flex-wrap justify-end gap-2">
            <a href="{{ route('admin.nfc-cards.show', $nfcCard) }}" class="tr-btn">ยกเลิก</a>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกการแก้ไข</button>
        </div>
    </form>
</div>
@endsection
