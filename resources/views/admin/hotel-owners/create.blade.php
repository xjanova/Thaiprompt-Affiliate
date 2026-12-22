@extends('layouts.admin-royal')

@section('title', 'เพิ่มเจ้าของโรงแรมใหม่')

@section('content')
<x-royal.page-header title="เพิ่มเจ้าของโรงแรมใหม่" icon="fa-user-plus" sub="กรอกข้อมูลเจ้าของโรงแรมและกำหนดสิทธิ์การเข้าถึง" :back="route('admin.hotel-owners.index')" />

<form method="POST" action="{{ route('admin.hotel-owners.store') }}" data-once>
    @csrf
    <div class="grid xl:grid-cols-3 gap-5 items-start">
        <x-royal.card title="ข้อมูลส่วนตัว" icon="fa-address-card">
            <div class="grid gap-4">
                <div>
                    <label class="tr-label" for="name">ชื่อ-นามสกุล <span class="req">*</span></label>
                    <input type="text" name="name" id="name" required value="{{ old('name') }}" class="tr-input" placeholder="กรอกชื่อ-นามสกุลเจ้าของโรงแรม" @error('name') aria-invalid="true" @enderror>
                    @error('name')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="email">อีเมล <span class="req">*</span></label>
                    <input type="email" name="email" id="email" required value="{{ old('email') }}" class="tr-input" placeholder="example@hotel.com" @error('email') aria-invalid="true" @enderror>
                    @error('email')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="phone">เบอร์โทรศัพท์</label>
                    <input type="text" name="phone" id="phone" value="{{ old('phone') }}" class="tr-input" placeholder="08X-XXX-XXXX" @error('phone') aria-invalid="true" @enderror>
                    @error('phone')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="ตั้งค่ารหัสผ่าน" icon="fa-key">
            <div class="grid gap-4">
                <div>
                    <label class="tr-label" for="password">รหัสผ่าน <span class="req">*</span></label>
                    <input type="password" name="password" id="password" required class="tr-input" placeholder="อย่างน้อย 8 ตัวอักษร" minlength="8" autocomplete="new-password" @error('password') aria-invalid="true" @enderror>
                    @error('password')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="password_confirmation">ยืนยันรหัสผ่าน <span class="req">*</span></label>
                    <input type="password" name="password_confirmation" id="password_confirmation" required class="tr-input" placeholder="กรอกรหัสผ่านอีกครั้ง" autocomplete="new-password" @error('password_confirmation') aria-invalid="true" @enderror>
                    @error('password_confirmation')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="กำหนดโรงแรม (ไม่บังคับ)" icon="fa-hotel">
            <label class="tr-label" for="managed_hotel_id">เลือกโรงแรมที่ต้องการมอบหมาย</label>
            <select name="managed_hotel_id" id="managed_hotel_id" class="tr-select" @error('managed_hotel_id') aria-invalid="true" @enderror>
                <option value="">-- ไม่กำหนดโรงแรม --</option>
                @foreach($availableHotels as $hotel)
                    <option value="{{ $hotel->id }}" {{ old('managed_hotel_id') == $hotel->id ? 'selected' : '' }}>{{ $hotel->name }} ({{ $hotel->city }})</option>
                @endforeach
            </select>
            @error('managed_hotel_id')<p class="tr-error">{{ $message }}</p>@enderror
            <p class="tr-help">คุณสามารถเลือกโรงแรมที่ต้องการให้เจ้าของคนนี้ดูแล หรือข้ามไปก่อนและกำหนดทีหลัง</p>
            @if($availableHotels->isEmpty())
                <div class="tr-alert is-warning mt-3"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><div>ขณะนี้ไม่มีโรงแรมที่ยังไม่มีเจ้าของ คุณสามารถกำหนดโรงแรมทีหลังได้</div></div>
            @endif
        </x-royal.card>
    </div>

    <div class="flex flex-wrap justify-end gap-3 mt-5">
        <a href="{{ route('admin.hotel-owners.index') }}" class="tr-btn">ยกเลิก</a>
        <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกข้อมูล</button>
    </div>
</form>
@endsection
