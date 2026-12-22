@extends('layouts.admin-v3')

@section('title', 'เพิ่มอุปกรณ์ SMS Checker')

@section('content')
<div class="space-y-6">
    {{-- Header --}}
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink">
                ➕ เพิ่มอุปกรณ์ SMS Checker
            </h1>
            <p class="text-tr-muted mt-1">
                ลงทะเบียนอุปกรณ์ Android ใหม่เพื่อรับ SMS notifications
            </p>
        </div>
        <a href="{{ route('admin.smschecker.devices') }}"
           class="px-4 py-2 text-tr-ink rounded-lg hover:bg-tr-sunken transition bg-tr-sunken">
            ← กลับ
        </a>
    </div>

    {{-- ฟอร์ม --}}
    <div class="rounded-xl p-6 max-w-2xl bg-tr-surface">
        <form method="POST" action="{{ route('admin.smschecker.device-store') }}">
            @csrf

            <div class="space-y-6">
                {{-- ชื่ออุปกรณ์ --}}
                <div>
                    <label for="device_name" class="block text-sm font-medium text-tr-ink mb-1">
                        ชื่ออุปกรณ์ <span class="text-tr-danger">*</span>
                    </label>
                    <input type="text" id="device_name" name="device_name"
                           value="{{ old('device_name') }}" required
                           placeholder='เช่น "Samsung Galaxy S24" หรือ "เครื่องสำนักงาน"'
                           class="w-full px-4 py-2 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line @error('device_name') border-tr-danger @enderror">
                    @error('device_name')
                        <p class="text-tr-danger text-sm mt-1">{{ $message }}</p>
                    @enderror
                </div>

                {{-- เจ้าของ (ไม่บังคับ) --}}
                <div>
                    <label for="user_id" class="block text-sm font-medium text-tr-ink mb-1">
                        User ID เจ้าของ (ไม่บังคับ)
                    </label>
                    <input type="number" id="user_id" name="user_id"
                           value="{{ old('user_id') }}"
                           placeholder="เช่น 1"
                           class="w-full px-4 py-2 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line @error('user_id') border-tr-danger @enderror">
                    @error('user_id')
                        <p class="text-tr-danger text-sm mt-1">{{ $message }}</p>
                    @enderror
                    <p class="text-xs text-tr-muted mt-1">
                        ระบุ User ID ของผู้ใช้ที่เป็นเจ้าของอุปกรณ์ (ไม่จำเป็นต้องระบุ)
                    </p>
                </div>

                {{-- ข้อมูลที่จะสร้างอัตโนมัติ --}}
                <div class="rounded-lg p-4 bg-tr-info-soft">
                    <h3 class="text-sm font-medium text-tr-info mb-2">ข้อมูลที่สร้างอัตโนมัติ</h3>
                    <ul class="text-sm text-tr-info space-y-1">
                        <li>• <strong>Device ID</strong> - SMSCHK-XXXXXXXX (สุ่มอัตโนมัติ)</li>
                        <li>• <strong>API Key</strong> - 64-char hex string (สุ่มอัตโนมัติ)</li>
                        <li>• <strong>Secret Key</strong> - 64-char hex string (สุ่มอัตโนมัติ)</li>
                    </ul>
                    <p class="text-xs text-tr-info mt-2">
                        หลังสร้างเสร็จ นำ API Key และ Secret Key ไปตั้งค่าในแอพ Android SMS Checker
                    </p>
                </div>

                {{-- ปุ่มบันทึก --}}
                <div class="flex items-center space-x-3">
                    <button type="submit"
                            class="px-6 py-3 rounded-lg hover:bg-tr-primary-hover transition font-medium bg-tr-primary text-tr-on-primary">
                        📱 สร้างอุปกรณ์
                    </button>
                    <a href="{{ route('admin.smschecker.devices') }}"
                       class="px-6 py-3 text-tr-ink rounded-lg hover:bg-tr-sunken transition bg-tr-sunken">
                        ยกเลิก
                    </a>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection
