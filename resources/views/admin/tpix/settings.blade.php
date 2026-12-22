@extends('layouts.admin-v3')

@section('title', 'TPIX Settings')

@section('content')
<div class="space-y-6">
    {{-- Header --}}
    <div class="rounded-xl p-8 text-white relative overflow-hidden bg-tr-navy">
        <div class="absolute top-0 right-0 -mt-4 -mr-4 w-40 h-40 opacity-10 rounded-full tr-card" border border-white/20 dark:border-white/10></div>
        <div class="absolute bottom-0 left-0 -mb-4 -ml-4 w-32 h-32 opacity-10 rounded-full tr-card" border border-white/20 dark:border-white/10></div>
        <div class="relative z-10">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold mb-2 flex items-center gap-3">
                        <span class="text-5xl">⚙️</span>
                        <span>TPIX Settings</span>
                    </h1>
                    <p class="text-white/80">การตั้งค่าสกุลเงิน TPIX และระบบ Blockchain</p>
                </div>
                <a href="{{ route('admin.tpix.dashboard') }}" class="px-4 py-2 bg-opacity-20 hover:bg-opacity-30 text-sm font-semibold transition tr-card">
                    ← Dashboard
                </a>
            </div>
        </div>
    </div>

    {{-- Settings Form --}}
    <form action="{{ route('admin.tpix.update-settings') }}" method="POST">
        @csrf
        @method('PUT')

        {{-- Price Settings --}}
        <div class="p-6 mb-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center gap-2">
                <span>💰</span>
                <span>ราคาและอัตราแลกเปลี่ยน</span>
            </h2>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                {{-- Manual Price THB --}}
                <div>
                    <label class="block text-sm font-semibold text-tr-ink mb-2">
                        ราคา TPIX (บาท)
                    </label>
                    <div class="relative">
                        <input
                            type="number"
                            step="0.01"
                            name="manual_price_thb"
                            value="{{ old('manual_price_thb', $tpixCurrency->manual_price_thb ?? 1) }}"
                            class="w-full px-4 py-3 border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition tr-card"
                            required
                        >
                        <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                            <span class="text-tr-muted">฿</span>
                        </div>
                    </div>
                    <p class="mt-1 text-xs text-tr-muted">ราคา 1 TPIX เป็นเงินบาท</p>
                    @error('manual_price_thb')
                        <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Exchange Fee --}}
                <div>
                    <label class="block text-sm font-semibold text-tr-ink mb-2">
                        ค่าธรรมเนียมแลกเปลี่ยน (%)
                    </label>
                    <div class="relative">
                        <input
                            type="number"
                            step="0.01"
                            min="0"
                            max="100"
                            name="exchange_fee_percentage"
                            value="{{ old('exchange_fee_percentage', $tpixCurrency->exchange_fee_percentage ?? 1) }}"
                            class="w-full px-4 py-3 border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition tr-card"
                            required
                        >
                        <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                            <span class="text-tr-muted">%</span>
                        </div>
                    </div>
                    <p class="mt-1 text-xs text-tr-muted">เปอร์เซ็นต์ค่าธรรมเนียมการแลกเปลี่ยน</p>
                </div>
            </div>
        </div>

        {{-- Deposit Settings --}}
        <div class="p-6 mb-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center gap-2">
                <span>📥</span>
                <span>การฝาก (Deposit)</span>
            </h2>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                {{-- Min Deposit --}}
                <div>
                    <label class="block text-sm font-semibold text-tr-ink mb-2">
                        จำนวนฝากขั้นต่ำ
                    </label>
                    <div class="relative">
                        <input
                            type="number"
                            step="0.01"
                            min="0"
                            name="min_deposit"
                            value="{{ old('min_deposit', $tpixCurrency->min_deposit ?? 10) }}"
                            class="w-full px-4 py-3 border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition tr-card"
                            required
                        >
                        <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                            <span class="text-tr-muted">TPIX</span>
                        </div>
                    </div>
                </div>

                {{-- Deposit Enabled --}}
                <div class="flex items-center pt-8">
                    <label class="flex items-center cursor-pointer">
                        <input
                            type="checkbox"
                            name="deposit_enabled"
                            value="1"
                            {{ old('deposit_enabled', $tpixCurrency->deposit_enabled ?? true) ? 'checked' : '' }}
                            class="w-5 h-5 text-tr-info border-tr-field rounded focus:ring-tr-gold-line focus:ring-2 bg-tr-sunken"
                        >
                        <span class="ml-3 text-sm font-semibold text-tr-ink">
                            เปิดใช้งานการฝาก
                        </span>
                    </label>
                </div>
            </div>
        </div>

        {{-- Withdrawal Settings --}}
        <div class="p-6 mb-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center gap-2">
                <span>📤</span>
                <span>การถอน (Withdrawal)</span>
            </h2>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                {{-- Min Withdrawal --}}
                <div>
                    <label class="block text-sm font-semibold text-tr-ink mb-2">
                        จำนวนถอนขั้นต่ำ
                    </label>
                    <div class="relative">
                        <input
                            type="number"
                            step="0.01"
                            min="0"
                            name="min_withdrawal"
                            value="{{ old('min_withdrawal', $tpixCurrency->min_withdrawal ?? 10) }}"
                            class="w-full px-4 py-3 border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition tr-card"
                            required
                        >
                        <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                            <span class="text-tr-muted">TPIX</span>
                        </div>
                    </div>
                </div>

                {{-- Max Withdrawal --}}
                <div>
                    <label class="block text-sm font-semibold text-tr-ink mb-2">
                        จำนวนถอนสูงสุด
                    </label>
                    <div class="relative">
                        <input
                            type="number"
                            step="0.01"
                            min="0"
                            name="max_withdrawal"
                            value="{{ old('max_withdrawal', $tpixCurrency->max_withdrawal ?? '') }}"
                            class="w-full px-4 py-3 border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition tr-card"
                            placeholder="ไม่จำกัด"
                        >
                        <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                            <span class="text-tr-muted">TPIX</span>
                        </div>
                    </div>
                </div>

                {{-- Withdrawal Fee --}}
                <div>
                    <label class="block text-sm font-semibold text-tr-ink mb-2">
                        ค่าธรรมเนียมการถอน
                    </label>
                    <div class="relative">
                        <input
                            type="number"
                            step="0.01"
                            min="0"
                            name="withdrawal_fee"
                            value="{{ old('withdrawal_fee', $tpixCurrency->withdrawal_fee ?? 0) }}"
                            class="w-full px-4 py-3 border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition tr-card"
                            required
                        >
                        <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none">
                            <span class="text-tr-muted">TPIX</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mt-4 flex items-center">
                <label class="flex items-center cursor-pointer">
                    <input
                        type="checkbox"
                        name="withdrawal_enabled"
                        value="1"
                        {{ old('withdrawal_enabled', $tpixCurrency->withdrawal_enabled ?? true) ? 'checked' : '' }}
                        class="w-5 h-5 text-tr-info border-tr-field rounded focus:ring-tr-gold-line focus:ring-2 bg-tr-sunken"
                    >
                    <span class="ml-3 text-sm font-semibold text-tr-ink">
                        เปิดใช้งานการถอน
                    </span>
                </label>
            </div>
        </div>

        {{-- Blockchain Settings --}}
        <div class="p-6 mb-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center gap-2">
                <span>⛓️</span>
                <span>การตั้งค่า Blockchain</span>
            </h2>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                {{-- Confirmations Required --}}
                <div>
                    <label class="block text-sm font-semibold text-tr-ink mb-2">
                        จำนวน Block Confirmations
                    </label>
                    <input
                        type="number"
                        min="1"
                        max="100"
                        name="confirmations_required"
                        value="{{ old('confirmations_required', $tpixCurrency->confirmations_required ?? 3) }}"
                        class="w-full px-4 py-3 border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition tr-card"
                        required
                    >
                    <p class="mt-1 text-xs text-tr-muted">จำนวนยืนยันก่อนถือว่าธุรกรรมสำเร็จ</p>
                </div>

                {{-- Exchange Enabled --}}
                <div class="flex items-center pt-8">
                    <label class="flex items-center cursor-pointer">
                        <input
                            type="checkbox"
                            name="exchange_enabled"
                            value="1"
                            {{ old('exchange_enabled', $tpixCurrency->exchange_enabled ?? true) ? 'checked' : '' }}
                            class="w-5 h-5 text-tr-info border-tr-field rounded focus:ring-tr-gold-line focus:ring-2 bg-tr-sunken"
                        >
                        <span class="ml-3 text-sm font-semibold text-tr-ink">
                            เปิดใช้งานการแลกเปลี่ยน
                        </span>
                    </label>
                </div>
            </div>
        </div>

        {{-- Payment Gateway --}}
        <div class="p-6 mb-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center gap-2">
                <span>💳</span>
                <span>Payment Gateway</span>
            </h2>

            <div class="flex items-center">
                <label class="flex items-center cursor-pointer">
                    <input
                        type="checkbox"
                        name="payment_gateway_enabled"
                        value="1"
                        {{ old('payment_gateway_enabled', $tpixCurrency->payment_gateway_enabled ?? false) ? 'checked' : '' }}
                        class="w-5 h-5 text-tr-info border-tr-field rounded focus:ring-tr-gold-line focus:ring-2 bg-tr-sunken"
                    >
                    <span class="ml-3 text-sm font-semibold text-tr-ink">
                        เปิดใช้งาน TPIX Payment Gateway
                    </span>
                </label>
            </div>
            <p class="mt-2 text-sm text-tr-muted">
                อนุญาตให้ใช้ TPIX เป็นช่องทางชำระเงินในระบบ
            </p>
        </div>

        {{-- Submit Button --}}
        <div class="flex items-center gap-4">
            <button
                type="submit"
                class="px-8 py-4 font-bold rounded-xl transform transition duration-300 bg-tr-primary text-tr-on-primary"
            >
                <span class="flex items-center gap-2">
                    <span>💾</span>
                    <span>บันทึกการตั้งค่า</span>
                </span>
            </button>
            <a
                href="{{ route('admin.tpix.dashboard') }}"
                class="px-6 py-4 hover:bg-tr-sunken text-tr-ink font-semibold rounded-xl transition bg-tr-sunken"
            >
                ยกเลิก
            </a>
        </div>
    </form>
</div>
@endsection
