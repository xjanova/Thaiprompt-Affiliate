@extends('layouts.admin-v3')

@section('title', 'สร้างผู้ใช้ใหม่')

@section('content')
<div class="space-y-6">
    {{-- Back Link --}}
    <div>
        <a href="{{ route('admin.users.index') }}" class="inline-flex items-center gap-2 px-4 py-2 hover:bg-tr-sunken rounded-lg transition-all text-tr-ink bg-tr-sunken">
            <i class="fas fa-arrow-left"></i>
            กลับไปรายการผู้ใช้
        </a>
    </div>

    {{-- Premium Hero Header --}}
    <div class="relative overflow-hidden rounded-xl p-8 bg-tr-navy">
        {{-- Animated Background Orbs --}}
        <div class="absolute inset-0 opacity-10">
            <div class="absolute top-0 right-0 w-96 h-96 rounded-full blur-3xl animate-pulse bg-tr-surface"></div>
            <div class="absolute bottom-0 left-0 w-96 h-96 rounded-full blur-3xl animate-pulse bg-tr-surface" style="animation-delay: 0.5s"></div>
        </div>

        {{-- Floating Icons --}}
        <div class="absolute inset-0 overflow-hidden pointer-events-none">
            <div class="absolute text-white/10 text-8xl top-10 right-20" style="animation: float 6s ease-in-out infinite">
                <i class="fas fa-user-plus"></i>
            </div>
        </div>

        {{-- Header Content --}}
        <div class="relative z-10">
            <div class="flex items-center gap-4">
                <div class="p-4 tr-card">
                    <i class="fas fa-user-plus text-4xl text-tr-ink drop-shadow-lg"></i>
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-white drop-shadow-lg">สร้างผู้ใช้ใหม่</h1>
                    <p class="text-white/85 text-lg mt-1">เพิ่มผู้ใช้งานเข้าสู่ระบบ</p>
                </div>
            </div>
        </div>
    </div>

<div class="max-w-2xl mx-auto">
    <div class="border border-tr-border rounded-xl p-8 bg-tr-surface">
        <h2 class="text-xl font-bold text-tr-ink mb-6 flex items-center gap-2">
            <i class="fas fa-edit text-tr-success"></i>
            ข้อมูลผู้ใช้
        </h2>

        <!-- Create Form -->
        <form action="{{ route('admin.users.store') }}" method="POST" class="space-y-6">
            @csrf

            <!-- Name -->
            <div>
                <label for="name" class="block text-sm font-medium text-tr-ink mb-2">
                    ชื่อ <span class="text-tr-danger">*</span>
                </label>
                <input type="text"
                       id="name"
                       name="name"
                       value="{{ old('name') }}"
                       required
                       placeholder="ชื่อ-นามสกุล"
                       class="w-full px-4 py-3 border-2 border-tr-field text-tr-ink placeholder-tr-muted rounded-xl focus:outline-none transition-all duration-200 bg-tr-surface @error('name') border-tr-danger @enderror">
                @error('name')
                    <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                @enderror
            </div>

            <!-- Email -->
            <div>
                <label for="email" class="block text-sm font-medium text-tr-ink mb-2">
                    อีเมล <span class="text-tr-danger">*</span>
                </label>
                <input type="email"
                       id="email"
                       name="email"
                       value="{{ old('email') }}"
                       required
                       placeholder="example@email.com"
                       class="w-full px-4 py-3 border-2 border-tr-field text-tr-ink placeholder-tr-muted rounded-xl focus:outline-none transition-all duration-200 bg-tr-surface @error('email') border-tr-danger @enderror">
                @error('email')
                    <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                @enderror
            </div>

            <!-- Password -->
            <div>
                <label for="password" class="block text-sm font-medium text-tr-ink mb-2">
                    รหัสผ่าน <span class="text-tr-danger">*</span>
                </label>
                <input type="password"
                       id="password"
                       name="password"
                       required
                       placeholder="อย่างน้อย 8 ตัวอักษร"
                       class="w-full px-4 py-3 border-2 border-tr-field text-tr-ink placeholder-tr-muted rounded-xl focus:outline-none transition-all duration-200 bg-tr-surface @error('password') border-tr-danger @enderror">
                <p class="mt-1 text-sm text-tr-muted">
                    รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร
                </p>
                @error('password')
                    <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                @enderror
            </div>

            <!-- Password Confirmation -->
            <div>
                <label for="password_confirmation" class="block text-sm font-medium text-tr-ink mb-2">
                    ยืนยันรหัสผ่าน <span class="text-tr-danger">*</span>
                </label>
                <input type="password"
                       id="password_confirmation"
                       name="password_confirmation"
                       required
                       placeholder="กรอกรหัสผ่านอีกครั้ง"
                       class="w-full px-4 py-3 border-2 border-tr-field text-tr-ink placeholder-tr-muted rounded-xl focus:outline-none transition-all duration-200 bg-tr-surface">
            </div>

            <!-- Role -->
            <div>
                <label for="role" class="block text-sm font-medium text-tr-ink mb-2">
                    Role <span class="text-tr-danger">*</span>
                </label>
                <select id="role"
                        name="role"
                        required
                        class="w-full px-4 py-3 border-2 border-tr-field text-tr-ink rounded-xl focus:outline-none transition-all duration-200 bg-tr-surface @error('role') border-tr-danger @enderror">
                    <option value="">-- เลือก Role --</option>
                    <option value="user" {{ old('role') === 'user' ? 'selected' : '' }}>
                        User - ผู้ใช้ทั่วไป
                    </option>
                    <option value="admin" {{ old('role') === 'admin' ? 'selected' : '' }}>
                        Admin - ผู้ดูแลระบบ
                    </option>
                    <option value="super_admin" {{ old('role') === 'super_admin' ? 'selected' : '' }}>
                        Super Admin - ผู้ดูแลระบบสูงสุด
                    </option>
                </select>

                <p class="mt-2 text-sm text-tr-muted">
                    <strong>คำอธิบาย:</strong><br>
                    • <strong>User:</strong> สามารถใช้งานระบบพื้นฐานได้<br>
                    • <strong>Admin:</strong> สามารถจัดการระบบและดูข้อมูลทั้งหมด<br>
                    • <strong>Super Admin:</strong> สิทธิ์สูงสุด สามารถทำทุกอย่างได้
                </p>

                @error('role')
                    <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                @enderror
            </div>

            <!-- Information Box -->
            <div class="border-l-4 border-tr-info p-4 rounded-xl bg-tr-sunken">
                <div class="flex">
                    <div class="flex-shrink-0">
                        <svg class="h-5 w-5 text-tr-info" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"/>
                        </svg>
                    </div>
                    <div class="ml-3">
                        <p class="text-sm text-tr-info">
                            <strong>หมายเหตุ:</strong> ผู้ใช้ที่สร้างขึ้นจะต้องยืนยันอีเมลก่อนใช้งานระบบบางส่วน
                        </p>
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="flex items-center justify-between pt-6 border-t border-tr-border">
                <a href="{{ route('admin.users.index') }}"
                   class="px-5 py-2.5 text-tr-ink border border-tr-border rounded-xl hover:bg-tr-sunken transition-all duration-200 bg-tr-sunken">
                    ยกเลิก
                </a>

                <button type="submit"
                        style="background: var(--arrow-x-primary-gradient)"
                        class="px-6 py-2.5 text-tr-ink font-semibold rounded-xl focus:outline-none transition-all duration-200 transform">
                    สร้างผู้ใช้
                </button>
            </div>
        </form>
    </div>

    {{-- Tips Card --}}
    <div class="mt-6 border-l-4 border-tr-warning rounded-xl p-6 bg-tr-warning-soft">
        <div class="flex items-start gap-3">
            <div class="flex-shrink-0">
                <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-tr-warning-soft">
                    <i class="fas fa-lightbulb text-tr-warning text-xl"></i>
                </div>
            </div>
            <div class="flex-1">
                <h3 class="font-bold text-tr-warning mb-3 text-lg">💡 เคล็ดลับการสร้างผู้ใช้</h3>
                <ul class="text-sm text-tr-warning space-y-2">
                    <li class="flex items-start gap-2">
                        <i class="fas fa-check-circle text-tr-warning mt-0.5"></i>
                        <span>ใช้อีเมลที่ถูกต้องเพื่อให้ผู้ใช้สามารถรับอีเมลยืนยันได้</span>
                    </li>
                    <li class="flex items-start gap-2">
                        <i class="fas fa-check-circle text-tr-warning mt-0.5"></i>
                        <span>รหัสผ่านที่แข็งแกร่งควรมีตัวพิมพ์เล็ก พิมพ์ใหญ่ ตัวเลข และอักขระพิเศษ</span>
                    </li>
                    <li class="flex items-start gap-2">
                        <i class="fas fa-check-circle text-tr-warning mt-0.5"></i>
                        <span>พิจารณาให้ Role ที่เหมาะสมกับหน้าที่ของผู้ใช้</span>
                    </li>
                    <li class="flex items-start gap-2">
                        <i class="fas fa-check-circle text-tr-warning mt-0.5"></i>
                        <span>Super Admin ควรมีเพียงไม่กี่คนเพื่อความปลอดภัย</span>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</div>
</div>
@endsection
