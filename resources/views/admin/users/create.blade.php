@extends('layouts.admin-royal')

@section('title', 'สร้างผู้ใช้ใหม่')

@section('content')
<div class="space-y-5">
    <x-royal.page-header title="สร้างผู้ใช้ใหม่" icon="fa-user-plus" sub="เพิ่มผู้ใช้งานเข้าสู่ระบบ" :back="route('admin.users.index')" />

    <div class="grid xl:grid-cols-3 gap-4 items-start">
        <x-royal.card title="ข้อมูลผู้ใช้" icon="fa-pen-to-square" class="xl:col-span-2">
            <form action="{{ route('admin.users.store') }}" method="POST" class="space-y-5" data-once>
                @csrf
                <div class="grid md:grid-cols-2 gap-4">
                    <div>
                        <label for="name" class="tr-label">ชื่อ <span class="req">*</span></label>
                        <input type="text" id="name" name="name" value="{{ old('name') }}" required placeholder="ชื่อ-นามสกุล" class="tr-input" @error('name') aria-invalid="true" @enderror>
                        @error('name')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="email" class="tr-label">อีเมล <span class="req">*</span></label>
                        <input type="email" id="email" name="email" value="{{ old('email') }}" required placeholder="example@email.com" class="tr-input" @error('email') aria-invalid="true" @enderror>
                        @error('email')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="password" class="tr-label">รหัสผ่าน <span class="req">*</span></label>
                        <input type="password" id="password" name="password" required autocomplete="new-password" placeholder="อย่างน้อย 8 ตัวอักษร" class="tr-input" @error('password') aria-invalid="true" @enderror>
                        <p class="tr-help">รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร</p>
                        @error('password')<p class="tr-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="password_confirmation" class="tr-label">ยืนยันรหัสผ่าน <span class="req">*</span></label>
                        <input type="password" id="password_confirmation" name="password_confirmation" required autocomplete="new-password" placeholder="กรอกรหัสผ่านอีกครั้ง" class="tr-input">
                    </div>
                    @include('admin.users._role-field', ['current' => $roles->firstWhere('name', 'user')?->id])
                </div>

                <div class="tr-alert is-info">
                    <i class="fas fa-circle-info" aria-hidden="true"></i>
                    <div>ผู้ใช้ที่สร้างขึ้นจะต้องยืนยันอีเมลก่อนใช้งานระบบบางส่วน</div>
                </div>

                <div class="flex flex-wrap justify-end gap-2 pt-4 border-t border-tr-line">
                    <a href="{{ route('admin.users.index') }}" class="tr-btn">ยกเลิก</a>
                    <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-user-plus"></i> สร้างผู้ใช้</button>
                </div>
            </form>
        </x-royal.card>

        <x-royal.card title="เคล็ดลับ" icon="fa-lightbulb">
            <ul class="space-y-3 text-tr-muted">
                <li class="flex gap-2"><i class="fas fa-circle-check text-tr-gold-ink mt-1" aria-hidden="true"></i><span>ใช้อีเมลที่ถูกต้องเพื่อให้ผู้ใช้สามารถรับอีเมลยืนยันได้</span></li>
                <li class="flex gap-2"><i class="fas fa-circle-check text-tr-gold-ink mt-1" aria-hidden="true"></i><span>รหัสผ่านที่แข็งแกร่งควรมีตัวพิมพ์เล็ก พิมพ์ใหญ่ ตัวเลข และอักขระพิเศษ</span></li>
                <li class="flex gap-2"><i class="fas fa-circle-check text-tr-gold-ink mt-1" aria-hidden="true"></i><span>ให้บทบาทที่เหมาะสมกับหน้าที่ของผู้ใช้</span></li>
                <li class="flex gap-2"><i class="fas fa-circle-check text-tr-gold-ink mt-1" aria-hidden="true"></i><span>Super Admin ควรมีเพียงไม่กี่คนเพื่อความปลอดภัย</span></li>
            </ul>
        </x-royal.card>
    </div>
</div>
@endsection
