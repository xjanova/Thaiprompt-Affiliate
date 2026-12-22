@extends('layouts.admin-royal')

@section('title', 'TPIX Settings')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="ตั้งค่า TPIX" icon="fa-gear" sub="การตั้งค่าสกุลเงิน TPIX และระบบ Blockchain" :back="route('admin.tpix.dashboard')" />

    <form action="{{ route('admin.tpix.update-settings') }}" method="POST" class="space-y-4" data-once>
        @csrf
        @method('PUT')

        <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
            <x-royal.card title="ราคาและอัตราแลกเปลี่ยน" icon="fa-coins">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="tr-label" for="manual_price_thb">ราคา TPIX (บาท)</label>
                        <div class="tr-affix"><input id="manual_price_thb" type="number" step="0.01" min="0" name="manual_price_thb" value="{{ old('manual_price_thb', $tpixCurrency->manual_price_thb ?? 1) }}" class="tr-input" required><span>฿</span></div>
                        <p class="tr-help">ราคา 1 TPIX เป็นเงินบาท</p>
                        @error('manual_price_thb')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="tr-label" for="exchange_fee_percentage">ค่าธรรมเนียมแลกเปลี่ยน (%)</label>
                        <div class="tr-affix"><input id="exchange_fee_percentage" type="number" step="any" min="0" max="100" name="exchange_fee_percentage" value="{{ old('exchange_fee_percentage', $tpixCurrency->exchange_fee_percentage ?? 1) }}" class="tr-input" required><span>%</span></div>
                        <p class="tr-help">เปอร์เซ็นต์ค่าธรรมเนียมการแลกเปลี่ยน</p>
                    </div>
                </div>
            </x-royal.card>

            <x-royal.card title="การฝาก (Deposit)" icon="fa-arrow-down">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-start">
                    <div>
                        <label class="tr-label" for="min_deposit">จำนวนฝากขั้นต่ำ</label>
                        <div class="tr-affix"><input id="min_deposit" type="number" step="any" min="0" name="min_deposit" value="{{ old('min_deposit', $tpixCurrency->min_deposit ?? 10) }}" class="tr-input" required><span>TPIX</span></div>
                    </div>
                    <label class="tr-option md:mt-7">
                        <input type="checkbox" name="deposit_enabled" value="1" @checked(old('deposit_enabled', $tpixCurrency->deposit_enabled ?? true)) class="tr-switch">
                        <span>เปิดใช้งานการฝาก</span>
                    </label>
                </div>
            </x-royal.card>

            <x-royal.card class="xl:col-span-2" title="การถอน (Withdrawal)" icon="fa-arrow-up">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="tr-label" for="min_withdrawal">จำนวนถอนขั้นต่ำ</label>
                        <div class="tr-affix"><input id="min_withdrawal" type="number" step="any" min="0" name="min_withdrawal" value="{{ old('min_withdrawal', $tpixCurrency->min_withdrawal ?? 10) }}" class="tr-input" required><span>TPIX</span></div>
                    </div>
                    <div>
                        <label class="tr-label" for="max_withdrawal">จำนวนถอนสูงสุด</label>
                        <div class="tr-affix"><input id="max_withdrawal" type="number" step="any" min="0" name="max_withdrawal" value="{{ old('max_withdrawal', $tpixCurrency->max_withdrawal ?? '') }}" class="tr-input" placeholder="ไม่จำกัด"><span>TPIX</span></div>
                    </div>
                    <div>
                        <label class="tr-label" for="withdrawal_fee">ค่าธรรมเนียมการถอน</label>
                        <div class="tr-affix"><input id="withdrawal_fee" type="number" step="any" min="0" name="withdrawal_fee" value="{{ old('withdrawal_fee', $tpixCurrency->withdrawal_fee ?? 0) }}" class="tr-input" required><span>TPIX</span></div>
                    </div>
                </div>
                <label class="tr-option mt-4">
                    <input type="checkbox" name="withdrawal_enabled" value="1" @checked(old('withdrawal_enabled', $tpixCurrency->withdrawal_enabled ?? true)) class="tr-switch">
                    <span>เปิดใช้งานการถอน</span>
                </label>
            </x-royal.card>

            <x-royal.card title="การตั้งค่า Blockchain" icon="fa-cubes">
                <label class="tr-label" for="confirmations_required">จำนวน Block Confirmations</label>
                <input id="confirmations_required" type="number" min="1" max="100" name="confirmations_required" value="{{ old('confirmations_required', $tpixCurrency->confirmations_required ?? 3) }}" class="tr-input" required>
                <p class="tr-help">จำนวนยืนยันก่อนถือว่าธุรกรรมสำเร็จ</p>
                <label class="tr-option mt-4">
                    <input type="checkbox" name="exchange_enabled" value="1" @checked(old('exchange_enabled', $tpixCurrency->exchange_enabled ?? true)) class="tr-switch">
                    <span>เปิดใช้งานการแลกเปลี่ยน</span>
                </label>
            </x-royal.card>

            <x-royal.card title="Payment Gateway" icon="fa-credit-card">
                <label class="tr-option">
                    <input type="checkbox" name="payment_gateway_enabled" value="1" @checked(old('payment_gateway_enabled', $tpixCurrency->payment_gateway_enabled ?? false)) class="tr-switch">
                    <span>เปิดใช้งาน TPIX Payment Gateway</span>
                </label>
                <p class="tr-help">อนุญาตให้ใช้ TPIX เป็นช่องทางชำระเงินในระบบ</p>
            </x-royal.card>
        </div>

        <div class="flex justify-end gap-3">
            <a href="{{ route('admin.tpix.dashboard') }}" class="tr-btn">ยกเลิก</a>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i>บันทึกการตั้งค่า</button>
        </div>
    </form>
</div>
@endsection
