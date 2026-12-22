@extends('layouts.admin-v3')

@section('title', 'ตั้งค่าระบบคริปโต')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="rounded-xl p-8 text-white relative overflow-hidden bg-tr-navy">
        <div class="absolute top-0 right-0 -mt-4 -mr-4 w-40 h-40 opacity-10 rounded-full bg-tr-surface"></div>
        <div class="absolute bottom-0 left-0 -mb-4 -ml-4 w-32 h-32 opacity-10 rounded-full bg-tr-surface"></div>
        <div class="relative z-10">
            <h1 class="text-2xl font-bold mb-2">⚙️ ตั้งค่าระบบคริปโต</h1>
            <p class="text-white/85">กำหนดค่าระบบจัดการสกุลเงินดิจิทัล</p>
        </div>
    </div>

    <!-- Success/Error Messages -->
    @if(session('success'))
        <div class="border-l-4 border-tr-success text-tr-success p-4 rounded-lg bg-tr-success-soft" role="alert">
            <div class="flex items-center">
                <svg class="w-6 h-6 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <p class="font-semibold">{{ session('success') }}</p>
            </div>
        </div>
    @endif

    @if(session('error'))
        <div class="border-l-4 border-tr-danger text-tr-danger p-4 rounded-lg bg-tr-danger-soft" role="alert">
            <div class="flex items-center">
                <svg class="w-6 h-6 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <p class="font-semibold">{{ session('error') }}</p>
            </div>
        </div>
    @endif

    <!-- Settings Form -->
    <form action="{{ route('admin.crypto.settings.update') }}" method="POST" class="space-y-6">
        @csrf

        <!-- Auto Approval Settings -->
        <div class="rounded-xl p-6 bg-tr-surface">
            <div class="flex items-center mb-6">
                <div class="w-12 h-12 rounded-xl flex items-center justify-center text-tr-gold-ink text-2xl mr-4 bg-tr-raised border border-tr-gold-line">
                    ✓
                </div>
                <div>
                    <h2 class="text-2xl font-bold text-tr-ink">การอนุมัติอัตโนมัติ</h2>
                    <p class="text-sm text-tr-muted">ตั้งค่าการอนุมัติการถอนเงินอัตโนมัติ</p>
                </div>
            </div>

            <div class="space-y-4">
                <!-- Enable Auto Approval -->
                <div class="flex items-center justify-between p-4 rounded-lg bg-tr-sunken">
                    <div>
                        <label class="text-lg font-semibold text-tr-ink">เปิดใช้งานการอนุมัติอัตโนมัติ</label>
                        <p class="text-sm text-tr-muted">อนุมัติคำขอถอนเงินที่อยู่ในขีดจำกัดโดยอัตโนมัติ</p>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" name="auto_approve_enabled" value="1" {{ ($settings['auto_approve_enabled'] ?? true) ? 'checked' : '' }} class="sr-only peer">
                        <div class="w-14 h-7 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-0.5 after:start-[4px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-6 after:w-6 after:transition-all peer-checked:bg-tr-success-fill bg-tr-sunken"></div>
                    </label>
                </div>

                <!-- Max Auto Approve Amount -->
                <div>
                    <label class="block text-sm font-semibold text-tr-ink mb-2">
                        จำนวนเงินสูงสุดที่อนุมัติอัตโนมัติ (THB)
                    </label>
                    <input type="number" name="max_auto_approve_amount" value="{{ $settings['max_auto_approve_amount'] ?? 100000 }}"
                           min="0" step="1000" required
                           class="w-full px-4 py-3 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
                    <p class="mt-2 text-sm text-tr-muted">
                        คำขอถอนที่มีมูลค่าเกินกว่านี้จะต้องได้รับการอนุมัติด้วยตนเอง
                    </p>
                </div>
            </div>
        </div>

        <!-- Scanning & Processing Settings -->
        <div class="rounded-xl p-6 bg-tr-surface">
            <div class="flex items-center mb-6">
                <div class="w-12 h-12 rounded-xl flex items-center justify-center text-tr-gold-ink text-2xl mr-4 bg-tr-raised border border-tr-gold-line">
                    🔄
                </div>
                <div>
                    <h2 class="text-2xl font-bold text-tr-ink">การสแกนและประมวลผล</h2>
                    <p class="text-sm text-tr-muted">ความถี่ในการตรวจสอบ Blockchain</p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- Deposit Scan Interval -->
                <div>
                    <label class="block text-sm font-semibold text-tr-ink mb-2">
                        ช่วงเวลาการสแกนฝากเงิน (วินาที)
                    </label>
                    <input type="number" name="deposit_scan_interval" value="{{ $settings['deposit_scan_interval'] ?? 30 }}"
                           min="10" max="300" step="10" required
                           class="w-full px-4 py-3 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
                    <p class="mt-2 text-sm text-tr-muted">
                        ระบบจะสแกน Blockchain เพื่อตรวจหาการฝากเงินทุก ๆ (วินาที)
                    </p>
                </div>

                <!-- Withdrawal Process Interval -->
                <div>
                    <label class="block text-sm font-semibold text-tr-ink mb-2">
                        ช่วงเวลาการประมวลผลถอนเงิน (วินาที)
                    </label>
                    <input type="number" name="withdrawal_process_interval" value="{{ $settings['withdrawal_process_interval'] ?? 60 }}"
                           min="30" max="600" step="10" required
                           class="w-full px-4 py-3 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
                    <p class="mt-2 text-sm text-tr-muted">
                        ระบบจะประมวลผลคำขอถอนเงินที่รออนุมัติทุก ๆ (วินาที)
                    </p>
                </div>
            </div>
        </div>

        <!-- Important Notice -->
        <div class="border-l-4 border-tr-warning p-6 rounded-lg bg-tr-warning-soft">
            <div class="flex items-start">
                <svg class="w-6 h-6 text-tr-warning mr-3 flex-shrink-0 mt-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                </svg>
                <div>
                    <h3 class="text-lg font-bold text-tr-warning mb-2">⚠️ คำเตือนสำคัญ</h3>
                    <ul class="list-disc list-inside text-sm text-tr-warning space-y-1">
                        <li>การตั้งค่าช่วงเวลาสแกนที่สั้นเกินไปอาจทำให้เกิดภาระต่อ Blockchain Node</li>
                        <li>การอนุมัติอัตโนมัติควรมีขีดจำกัดที่เหมาะสมเพื่อความปลอดภัย</li>
                        <li>แนะนำให้ตรวจสอบ Transaction Logs เป็นประจำ</li>
                        <li>การเปลี่ยนแปลงการตั้งค่าจะมีผลทันทีหลังจากบันทึก</li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Save Button -->
        <div class="flex justify-end gap-4">
            <a href="{{ route('admin.crypto.dashboard') }}"
               class="px-6 py-3 hover:bg-tr-sunken text-tr-ink font-semibold rounded-lg transform transition duration-200 bg-tr-sunken">
                ยกเลิก
            </a>
            <button type="submit"
                    class="px-8 py-3 font-semibold rounded-lg transform transition duration-200 flex items-center bg-tr-primary text-tr-on-primary">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                </svg>
                บันทึกการตั้งค่า
            </button>
        </div>
    </form>

    <!-- Current Settings Info -->
    <div class="rounded-xl p-6 bg-tr-info-soft">
        <h3 class="text-lg font-bold text-tr-ink mb-4">📊 ค่าการตั้งค่าปัจจุบัน</h3>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="rounded-lg p-4 bg-tr-surface">
                <p class="text-sm text-tr-muted">อนุมัติอัตโนมัติ</p>
                <p class="text-xl font-bold {{ ($settings['auto_approve_enabled'] ?? true) ? 'text-tr-success' : 'text-tr-danger' }}">
                    {{ ($settings['auto_approve_enabled'] ?? true) ? 'เปิด' : 'ปิด' }}
                </p>
            </div>
            <div class="rounded-lg p-4 bg-tr-surface">
                <p class="text-sm text-tr-muted">จำนวนสูงสุด</p>
                <p class="text-xl font-bold text-tr-info">
                    ฿{{ number_format($settings['max_auto_approve_amount'] ?? 100000) }}
                </p>
            </div>
            <div class="rounded-lg p-4 bg-tr-surface">
                <p class="text-sm text-tr-muted">สแกนฝาก</p>
                <p class="text-xl font-bold text-tr-gold-ink">
                    {{ $settings['deposit_scan_interval'] ?? 30 }}s
                </p>
            </div>
            <div class="rounded-lg p-4 bg-tr-surface">
                <p class="text-sm text-tr-muted">ประมวลผลถอน</p>
                <p class="text-xl font-bold text-tr-gold-ink">
                    {{ $settings['withdrawal_process_interval'] ?? 60 }}s
                </p>
            </div>
        </div>
    </div>
</div>
@endsection
