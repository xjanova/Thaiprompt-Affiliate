@extends('layouts.admin-royal')

@section('title', 'สร้างการจองใหม่')

@section('content')
<x-royal.page-header title="สร้างการจองใหม่" icon="fa-calendar-plus" sub="เพิ่มการจองโรงแรมด้วยตนเอง" :back="route('admin.hotels.bookings.index')" />

<form action="{{ route('admin.hotels.bookings.store') }}" method="POST" data-once
      x-data="{ hotel: @js((string) old('hotel_id', '')), checkIn: @js(old('check_in_date', '')), checkOut: @js(old('check_out_date', '')),
                get nights() { const d = (new Date(this.checkOut) - new Date(this.checkIn)) / 86400000; return d > 0 ? Math.ceil(d) : 0; } }">
    @csrf
    <div class="grid xl:grid-cols-3 gap-5 items-start">
        <div class="grid gap-5 min-w-0">
            <x-royal.card title="โรงแรมและห้องพัก" icon="fa-hotel">
                <div class="grid gap-4">
                <div>
                    <label class="tr-label" for="bc-hotel_id">เลือกโรงแรม <span class="req">*</span></label>
                    <select id="bc-hotel_id" name="hotel_id" class="tr-select" required x-model="hotel" @change="$refs.room.value = ''">
                        <option value="">-- เลือกโรงแรม --</option>
                        @foreach($hotels as $hotel)
                            <option value="{{ $hotel->id }}">{{ $hotel->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="tr-label" for="bc-room_type_id">ประเภทห้อง <span class="req">*</span></label>
                    <select id="bc-room_type_id" name="room_type_id" class="tr-select" required x-ref="room">
                        <option value="">-- เลือกประเภทห้อง --</option>
                        @foreach($roomTypes as $roomType)
                            {{-- แสดงเฉพาะประเภทห้องของโรงแรมที่เลือก --}}
                            <option value="{{ $roomType->id }}" data-hotel-id="{{ $roomType->hotel_id }}" :hidden="hotel !== '{{ $roomType->hotel_id }}'" :disabled="hotel !== '{{ $roomType->hotel_id }}'" @selected(old('room_type_id') == $roomType->id)>{{ $roomType->name }} (฿{{ number_format($roomType->base_price, 2) }}/คืน)</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="tr-label" for="bc-number_of_rooms">จำนวนห้อง <span class="req">*</span></label>
                    <input type="number" id="bc-number_of_rooms" name="number_of_rooms" class="tr-input" value="{{ old('number_of_rooms', '1') }}" min="1" required @error('number_of_rooms') aria-invalid="true" @enderror>
                    @error('number_of_rooms')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                </div>
            </x-royal.card>

            <x-royal.card title="วันที่เข้าพัก" icon="fa-calendar-days">
                <div class="grid md:grid-cols-2 gap-4">
                <div>
                    <label class="tr-label" for="bc-check_in_date">วันเช็คอิน <span class="req">*</span></label>
                    <input type="date" id="bc-check_in_date" name="check_in_date" class="tr-input" value="{{ old('check_in_date') }}" x-model="checkIn" required @error('check_in_date') aria-invalid="true" @enderror>
                    @error('check_in_date')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="bc-check_out_date">วันเช็คเอาท์ <span class="req">*</span></label>
                    <input type="date" id="bc-check_out_date" name="check_out_date" class="tr-input" value="{{ old('check_out_date') }}" x-model="checkOut" required @error('check_out_date') aria-invalid="true" @enderror>
                    @error('check_out_date')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                </div>
                <div class="tr-total mt-4"><span class="tr-hint">จำนวนคืน</span><b><span x-text="nights">0</span> คืน</b></div>
            </x-royal.card>
        </div>

        <x-royal.card title="ข้อมูลผู้เข้าพัก" icon="fa-user">
            <div class="grid gap-4">
                <div>
                    <label class="tr-label" for="bc-guest_name">ชื่อผู้เข้าพัก <span class="req">*</span></label>
                    <input type="text" id="bc-guest_name" name="guest_name" class="tr-input" value="{{ old('guest_name') }}" required @error('guest_name') aria-invalid="true" @enderror>
                    @error('guest_name')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="bc-guest_email">อีเมลผู้เข้าพัก <span class="req">*</span></label>
                    <input type="email" id="bc-guest_email" name="guest_email" class="tr-input" value="{{ old('guest_email') }}" required @error('guest_email') aria-invalid="true" @enderror>
                    @error('guest_email')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="bc-guest_phone">เบอร์โทรผู้เข้าพัก <span class="req">*</span></label>
                    <input type="tel" id="bc-guest_phone" name="guest_phone" class="tr-input" value="{{ old('guest_phone') }}" required @error('guest_phone') aria-invalid="true" @enderror>
                    @error('guest_phone')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="bc-user_id">เลือกผู้ใช้ (ถ้ามี)</label>
                    <select id="bc-user_id" name="user_id" class="tr-select">
                        <option value="">-- เลือกผู้ใช้ --</option>
                        @foreach($users as $user)
                            <option value="{{ $user->id }}" @selected(old('user_id') == $user->id)>{{ $user->name }} ({{ $user->email }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="tr-label" for="bc-number_of_adults">จำนวนผู้ใหญ่ <span class="req">*</span></label>
                    <input type="number" id="bc-number_of_adults" name="number_of_adults" class="tr-input" value="{{ old('number_of_adults', '2') }}" min="1" required @error('number_of_adults') aria-invalid="true" @enderror>
                    @error('number_of_adults')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="tr-label" for="bc-number_of_children">จำนวนเด็ก</label>
                    <input type="number" id="bc-number_of_children" name="number_of_children" class="tr-input" value="{{ old('number_of_children', '0') }}" min="0" @error('number_of_children') aria-invalid="true" @enderror>
                    @error('number_of_children')<p class="tr-error">{{ $message }}</p>@enderror
                </div>
                </div>
            </div>
        </x-royal.card>

        <div class="grid gap-5 min-w-0">
            <x-royal.card title="การชำระเงินและสถานะ" icon="fa-credit-card">
                <div class="grid gap-4">
                <div>
                    <label class="tr-label" for="bc-payment_method">วิธีชำระเงิน <span class="req">*</span></label>
                    <select id="bc-payment_method" name="payment_method" class="tr-select" required>
                        <option value="cash" @selected(old('payment_method') === 'cash')>เงินสด</option>
                        <option value="credit_card" @selected(old('payment_method') === 'credit_card')>บัตรเครดิต</option>
                        <option value="bank_transfer" @selected(old('payment_method') === 'bank_transfer')>โอนเงิน</option>
                        <option value="promptpay" @selected(old('payment_method') === 'promptpay')>พร้อมเพย์</option>
                    </select>
                </div>
                <div>
                    <label class="tr-label" for="bc-payment_status">สถานะการชำระเงิน <span class="req">*</span></label>
                    <select id="bc-payment_status" name="payment_status" class="tr-select" required>
                        <option value="pending" @selected(old('payment_status') === 'pending')>รอชำระเงิน</option>
                        <option value="paid" @selected(old('payment_status') === 'paid')>ชำระแล้ว</option>
                    </select>
                </div>
                <div>
                    <label class="tr-label" for="bc-status">สถานะการจอง <span class="req">*</span></label>
                    <select id="bc-status" name="status" class="tr-select" required>
                        <option value="pending" @selected(old('status') === 'pending')>รอชำระเงิน</option>
                        <option value="confirmed" @selected(old('status') === 'confirmed')>ยืนยันแล้ว</option>
                    </select>
                </div>
                <p class="tr-help m-0">สถานะ "ยืนยันแล้ว" ระบบจะบันทึกเป็นชำระแล้วด้วย · วิธีชำระเงินยังไม่ถูกบันทึกลงการจอง</p>
                </div>
            </x-royal.card>

            <x-royal.card title="คำขอพิเศษ" icon="fa-comment">
                <label class="tr-sr" for="bc-special">คำขอพิเศษ</label>
                <textarea id="bc-special" name="special_requests" rows="4" class="tr-textarea" placeholder="กรอกคำขอพิเศษ เช่น ชั้นสูง, เตียงเสริม, ห้องปลอดบุหรี่ ฯลฯ">{{ old('special_requests') }}</textarea>
            </x-royal.card>

            <div class="grid gap-3">
                <button type="submit" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-floppy-disk" aria-hidden="true"></i> สร้างการจอง</button>
                <a href="{{ route('admin.hotels.bookings.index') }}" class="tr-btn tr-btn-block">ยกเลิก</a>
            </div>
        </div>
    </div>
</form>
@endsection
