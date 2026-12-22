@extends('layouts.admin-royal')

@section('title', 'ตั้งค่าระบบคริปโต')

@section('content')
<x-royal.page-header title="ตั้งค่าระบบคริปโต" icon="fa-gear" sub="กำหนดค่าระบบจัดการสกุลเงินดิจิทัล" :back="route('admin.crypto.dashboard')" />

<div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
    <form action="{{ route('admin.crypto.settings.update') }}" method="POST" class="xl:col-span-2 space-y-4 md:space-y-5" data-once>
        @csrf

        <x-royal.alert tone="warning">หน้านี้ยังบันทึกค่าไม่ได้ ค่าที่แสดงอ่านจากไฟล์ตั้งค่าของเซิร์ฟเวอร์</x-royal.alert>

        <x-royal.card title="การอนุมัติอัตโนมัติ" icon="fa-circle-check" hint="การอนุมัติถอนเงินอัตโนมัติ">
            <div class="space-y-4">
                <label class="tr-option">
                    <input type="checkbox" name="auto_approve_enabled" value="1" class="tr-switch" @checked(old('auto_approve_enabled', $settings['auto_approve_enabled'] ?? true))>
                    <span><b class="block">เปิดใช้งานการอนุมัติอัตโนมัติ</b><span class="tr-hint">อนุมัติคำขอถอนเงินที่อยู่ในขีดจำกัดโดยอัตโนมัติ</span></span>
                </label>
                <div>
                    <label class="tr-label" for="max_auto_approve_amount"><i class="fas fa-coins text-tr-gold-ink" aria-hidden="true"></i> จำนวนเงินสูงสุดที่อนุมัติอัตโนมัติ (THB)</label>
                    <input id="max_auto_approve_amount" type="number" name="max_auto_approve_amount" value="{{ old('max_auto_approve_amount', $settings['max_auto_approve_amount'] ?? 100000) }}" min="0" step="1000" required class="tr-input md:max-w-sm">
                    <p class="tr-help">คำขอถอนที่มีมูลค่าเกินกว่านี้จะต้องได้รับการอนุมัติด้วยตนเอง</p>
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="การสแกนและประมวลผล" icon="fa-rotate" hint="ความถี่ในการตรวจสอบบล็อกเชน">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="tr-label" for="deposit_scan_interval"><i class="fas fa-satellite-dish text-tr-gold-ink" aria-hidden="true"></i> ช่วงเวลาสแกนฝากเงิน (วินาที)</label>
                    <input id="deposit_scan_interval" type="number" name="deposit_scan_interval" value="{{ old('deposit_scan_interval', $settings['deposit_scan_interval'] ?? 30) }}" min="10" max="300" step="10" required class="tr-input">
                    <p class="tr-help">ระบบจะสแกนบล็อกเชนเพื่อหาการฝากเงินทุก ๆ (วินาที)</p>
                </div>
                <div>
                    <label class="tr-label" for="withdrawal_process_interval"><i class="fas fa-money-bill-transfer text-tr-gold-ink" aria-hidden="true"></i> ช่วงเวลาประมวลผลถอนเงิน (วินาที)</label>
                    <input id="withdrawal_process_interval" type="number" name="withdrawal_process_interval" value="{{ old('withdrawal_process_interval', $settings['withdrawal_process_interval'] ?? 60) }}" min="30" max="600" step="10" required class="tr-input">
                    <p class="tr-help">ระบบจะประมวลผลคำขอถอนเงินที่รออนุมัติทุก ๆ (วินาที)</p>
                </div>
            </div>
        </x-royal.card>

        <div class="flex flex-wrap justify-end gap-2">
            <a href="{{ route('admin.crypto.dashboard') }}" class="tr-btn">ยกเลิก</a>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกการตั้งค่า</button>
        </div>
    </form>

    <div class="space-y-4 md:space-y-5">
        <x-royal.card title="ค่าปัจจุบัน" icon="fa-circle-info">
            <dl class="tr-dl">
                <div><dt>อนุมัติอัตโนมัติ</dt><dd><x-royal.status :tone="($settings['auto_approve_enabled'] ?? true) ? 'success' : 'neutral'" :icon="($settings['auto_approve_enabled'] ?? true) ? 'fa-circle-check' : 'fa-circle-minus'" :label="($settings['auto_approve_enabled'] ?? true) ? 'เปิด' : 'ปิด'" /></dd></div>
                <div><dt>จำนวนสูงสุด</dt><dd class="tr-num">฿{{ number_format($settings['max_auto_approve_amount'] ?? 100000) }}</dd></div>
                <div><dt>สแกนฝาก</dt><dd class="tr-num">{{ $settings['deposit_scan_interval'] ?? 30 }} วินาที</dd></div>
                <div><dt>ประมวลผลถอน</dt><dd class="tr-num">{{ $settings['withdrawal_process_interval'] ?? 60 }} วินาที</dd></div>
            </dl>
        </x-royal.card>
        <x-royal.alert tone="warning">
            <strong>คำเตือนสำคัญ</strong>
            <ul>
                <li>การตั้งค่าช่วงเวลาสแกนที่สั้นเกินไปอาจทำให้เกิดภาระต่อ Blockchain Node</li>
                <li>การอนุมัติอัตโนมัติควรมีขีดจำกัดที่เหมาะสมเพื่อความปลอดภัย</li>
                <li>แนะนำให้ตรวจสอบ Transaction Logs เป็นประจำ</li>
            </ul>
        </x-royal.alert>
    </div>
</div>
@endsection
