@extends('layouts.admin-royal')

@section('title', 'แก้ไขข้อมูลเจ้าของโรงแรม')

@section('content')
<x-royal.page-header title="แก้ไขข้อมูลเจ้าของโรงแรม" icon="fa-user-pen" :sub="'แก้ไขข้อมูลของ '.$hotelOwner->name" :back="route('admin.hotel-owners.show', $hotelOwner->id)" />

<form method="POST" action="{{ route('admin.hotel-owners.update', $hotelOwner->id) }}" data-once>
    @csrf
    @method('PUT')
    <div class="grid xl:grid-cols-3 gap-5 items-start">
        <x-royal.card title="ข้อมูลส่วนตัว" icon="fa-address-card">
            <div class="grid gap-4">
                <div>
                    <label class="tr-label" for="name">ชื่อ-นามสกุล <span class="req">*</span></label>
                    <input type="text" name="name" id="name" required value="{{ old('name', $hotelOwner->name) }}" class="tr-input" placeholder="กรอกชื่อ-นามสกุลเจ้าของโรงแรม" @error('name') aria-invalid="true" @enderror>
                    @error('name')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="email">อีเมล <span class="req">*</span></label>
                    <input type="email" name="email" id="email" required value="{{ old('email', $hotelOwner->email) }}" class="tr-input" placeholder="example@hotel.com" @error('email') aria-invalid="true" @enderror>
                    @error('email')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="phone">เบอร์โทรศัพท์</label>
                    <input type="text" name="phone" id="phone" value="{{ old('phone', $hotelOwner->phone) }}" class="tr-input" placeholder="08X-XXX-XXXX" @error('phone') aria-invalid="true" @enderror>
                    @error('phone')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="เปลี่ยนรหัสผ่าน (ไม่บังคับ)" icon="fa-key">
            <div class="grid gap-4">
                <p class="tr-help m-0">หากไม่ต้องการเปลี่ยนรหัสผ่าน ให้เว้นช่องนี้ว่างไว้</p>
                <div>
                    <label class="tr-label" for="password">รหัสผ่านใหม่</label>
                    <input type="password" name="password" id="password" class="tr-input" placeholder="อย่างน้อย 8 ตัวอักษร" minlength="8" autocomplete="new-password" @error('password') aria-invalid="true" @enderror>
                    @error('password')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="password_confirmation">ยืนยันรหัสผ่านใหม่</label>
                    <input type="password" name="password_confirmation" id="password_confirmation" class="tr-input" placeholder="กรอกรหัสผ่านอีกครั้ง" autocomplete="new-password" @error('password_confirmation') aria-invalid="true" @enderror>
                    @error('password_confirmation')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </x-royal.card>

        <x-royal.card title="โรงแรมที่ดูแล" icon="fa-hotel">
            <label class="tr-label" for="managed_hotel_id">เลือกโรงแรมที่ต้องการมอบหมาย</label>
            <select name="managed_hotel_id" id="managed_hotel_id" class="tr-select" @error('managed_hotel_id') aria-invalid="true" @enderror>
                <option value="">-- ไม่กำหนดโรงแรม --</option>
                @foreach($availableHotels as $hotel)
                    <option value="{{ $hotel->id }}" {{ old('managed_hotel_id', $hotelOwner->managed_hotel_id) == $hotel->id ? 'selected' : '' }}>{{ $hotel->name }} ({{ $hotel->city }})</option>
                @endforeach
            </select>
            @error('managed_hotel_id')<p class="tr-error">{{ $message }}</p>@enderror
            @if($hotelOwner->managedHotel)
                <p class="tr-help">กำลังดูแล: <strong>{{ $hotelOwner->managedHotel->name }}</strong></p>
            @endif
            @if($availableHotels->isEmpty())
                <div class="tr-alert is-warning mt-3"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><div>ขณะนี้ไม่มีโรงแรมที่ว่างให้เลือก</div></div>
            @endif
        </x-royal.card>
    </div>

    <div class="flex flex-wrap justify-end gap-3 mt-5">
        <a href="{{ route('admin.hotel-owners.show', $hotelOwner->id) }}" class="tr-btn">ยกเลิก</a>
        <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกการแก้ไข</button>
    </div>
</form>
@endsection
