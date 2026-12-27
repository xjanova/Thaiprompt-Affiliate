@extends('layouts.admin-royal')

@section('title', 'สร้างผู้ใช้ใหม่')

@section('content')
<div class="space-y-5">
    <x-royal.page-header title="สร้างผู้ใช้ใหม่" icon="fa-user-plus" sub="เพิ่มผู้ใช้งานเข้าสู่ระบบ" :back="route('admin.users.index')" />

    <div class="grid xl:grid-cols-3 gap-4 items-start">
        <form action="{{ route('admin.users.store') }}" method="POST" class="xl:col-span-2 min-w-0" data-once>
                @csrf
            <section class="tr-card">
            <x-royal.section title="ข้อมูลผู้ใช้" icon="fa-pen-to-square">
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
            </x-royal.section>
            </section>
                <x-royal.savebar label="สร้างผู้ใช้" :cancel="route('admin.users.index')" />
            </form>

        <x-royal.card title="ก่อนสร้าง" icon="fa-lightbulb">
            <ul class="space-y-3 text-tr-muted">
                <li class="flex gap-2"><i class="fas fa-circle-check text-tr-gold-ink mt-1" aria-hidden="true"></i><span>ถ้าต้องการให้อยู่ในสายงานของใคร ให้เพิ่มที่ <a href="{{ route('admin.mlm.members.create') }}" class="tr-link">เพิ่มสมาชิกสายงาน</a> ต่อ</span></li>
                <li class="flex gap-2"><i class="fas fa-circle-check text-tr-gold-ink mt-1" aria-hidden="true"></i><span>รหัสผ่านที่แข็งแกร่งควรมีตัวพิมพ์เล็ก พิมพ์ใหญ่ ตัวเลข และอักขระพิเศษ</span></li>
                <li class="flex gap-2"><i class="fas fa-circle-check text-tr-gold-ink mt-1" aria-hidden="true"></i><span>ร้านและไรเดอร์ให้เจ้าตัวสมัครเอง ไม่ต้องตั้งบทบาทล่วงหน้า</span></li>
                <li class="flex gap-2"><i class="fas fa-circle-check text-tr-gold-ink mt-1" aria-hidden="true"></i><span>เพิ่มผู้ดูแลระบบแล้ว ให้กำหนดสิทธิ์เรื่องเงินและคีย์ระบบเป็นรายคนต่อ</span></li>
            </ul>
        </x-royal.card>
    </div>
</div>
@endsection
