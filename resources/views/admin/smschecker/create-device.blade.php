@extends('layouts.admin-royal')

@section('title', 'เพิ่มอุปกรณ์ SMS Checker')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="เพิ่มอุปกรณ์ SMS Checker" icon="fa-mobile-screen" sub="ลงทะเบียนอุปกรณ์ Android ใหม่เพื่อรับ SMS แจ้งเตือน" :back="route('admin.smschecker.devices')" class="!mb-0" />

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
        <x-royal.card title="ข้อมูลอุปกรณ์" icon="fa-pen" class="xl:col-span-2">
            <form method="POST" action="{{ route('admin.smschecker.device-store') }}" class="space-y-4" data-once>
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="device_name" class="tr-label"><i class="fas fa-mobile-screen text-tr-gold-ink" aria-hidden="true"></i> ชื่ออุปกรณ์ <span class="req">*</span></label>
                        <input type="text" id="device_name" name="device_name" value="{{ old('device_name') }}" required class="tr-input" placeholder='เช่น "Samsung Galaxy S24" หรือ "เครื่องสำนักงาน"'>
                        @error('device_name')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="user_id" class="tr-label"><i class="fas fa-user text-tr-gold-ink" aria-hidden="true"></i> User ID เจ้าของ (ไม่บังคับ)</label>
                        <input type="number" id="user_id" name="user_id" value="{{ old('user_id') }}" class="tr-input" placeholder="เช่น 1">
                        <p class="tr-help">ID ของผู้ใช้ที่เป็นเจ้าของอุปกรณ์</p>
                        @error('user_id')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้างอุปกรณ์</button>
                    <a href="{{ route('admin.smschecker.devices') }}" class="tr-btn">ยกเลิก</a>
                </div>
            </form>
        </x-royal.card>

        <x-royal.card title="ข้อมูลที่สร้างอัตโนมัติ" icon="fa-key">
            <dl class="tr-dl">
                <div><dt>Device ID</dt><dd>SMSCHK-XXXXXXXX</dd></div>
                <div><dt>API Key</dt><dd>ข้อความสุ่ม 64 ตัว</dd></div>
                <div><dt>Secret Key</dt><dd>ข้อความสุ่ม 64 ตัว</dd></div>
            </dl>
            <p class="tr-hint mb-0">หลังสร้างเสร็จ นำ API Key และ Secret Key ไปตั้งค่าในแอป Android SMS Checker</p>
        </x-royal.card>
    </div>
</div>
@endsection
