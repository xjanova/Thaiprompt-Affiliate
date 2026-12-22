@extends('layouts.admin-v3')

@section('title', 'สร้าง Email Template')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink">สร้าง Email Template</h1>
            <p class="mt-1 text-sm text-tr-muted">สร้าง Template อีเมลสำหรับใช้งานในระบบ</p>
        </div>
        <a href="{{ route('admin.email.templates.index') }}" class="px-4 py-2 rounded-xl hover:bg-tr-sunken bg-tr-surface border border-tr-border text-tr-ink">
            ← กลับ
        </a>
    </div>

    <!-- Form -->
    <form action="{{ route('admin.email.templates.store') }}" method="POST" class="p-6 space-y-6 tr-card">
        @csrf

        <!-- Basic Info -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">
                    ชื่อ Template <span class="text-tr-danger">*</span>
                </label>
                <input type="text" name="name" value="{{ old('name') }}"
                       placeholder="welcome_email"
                       class="w-full rounded-md border-tr-field @error('name') border-tr-danger @enderror"
                       required>
                @error('name')
                    <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
                @enderror
                <p class="mt-1 text-xs text-tr-muted">ใช้ snake_case เช่น welcome_email, password_reset</p>
            </div>

            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">
                    หมวดหมู่ <span class="text-tr-danger">*</span>
                </label>
                <select name="category" class="w-full rounded-md border-tr-field" required>
                    <option value="system">System - ระบบ</option>
                    <option value="transactional">Transactional - ธุรกรรม</option>
                    <option value="marketing">Marketing - การตลาด</option>
                </select>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">
                    ภาษา <span class="text-tr-danger">*</span>
                </label>
                <select name="language" class="w-full rounded-md border-tr-field" required>
                    <option value="th">ไทย (TH)</option>
                    <option value="en">English (EN)</option>
                </select>
            </div>

            <div class="flex items-center">
                <label class="flex items-center cursor-pointer">
                    <input type="checkbox" name="is_active" value="1" checked class="rounded border-tr-field text-tr-info shadow-sm focus:border-tr-gold-line focus:ring focus:ring-tr-gold-line focus:ring-opacity-50">
                    <span class="ml-2 text-sm text-tr-ink">เปิดใช้งาน</span>
                </label>
            </div>
        </div>

        <!-- Subject -->
        <div>
            <label class="block text-sm font-medium text-tr-ink mb-2">
                หัวข้ออีเมล (Subject) <span class="text-tr-danger">*</span>
            </label>
            <input type="text" name="subject" value="{{ old('subject') }}"
                   placeholder="ยินดีต้อนรับสู่ @{{app_name}}"
                   class="w-full rounded-md border-tr-field @error('subject') border-tr-danger @enderror"
                   required>
            @error('subject')
                <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
            @enderror
        </div>

        <!-- Body HTML -->
        <div>
            <label class="block text-sm font-medium text-tr-ink mb-2">
                เนื้อหา HTML <span class="text-tr-danger">*</span>
            </label>
            <textarea name="body_html" rows="10"
                      class="w-full rounded-md border-tr-field font-mono text-sm @error('body_html') border-tr-danger @enderror"
                      required>{{ old('body_html') }}</textarea>
            @error('body_html')
                <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
            @enderror
            <p class="mt-1 text-xs text-tr-muted">สามารถใช้ HTML Tags และ Variables ได้</p>
        </div>

        <!-- Body Text -->
        <div>
            <label class="block text-sm font-medium text-tr-ink mb-2">
                เนื้อหา Plain Text
            </label>
            <textarea name="body_text" rows="6"
                      class="w-full rounded-md border-tr-field font-mono text-sm"
                      placeholder="ใช้สำหรับ email client ที่ไม่รองรับ HTML">{{ old('body_text') }}</textarea>
            <p class="mt-1 text-xs text-tr-muted">Optional - สำหรับ email client ที่ไม่รองรับ HTML</p>
        </div>

        <!-- Variables -->
        <div>
            <label class="block text-sm font-medium text-tr-ink mb-2">
                Variables (คั่นด้วยจุลภาค)
            </label>
            <input type="text" name="variables" value="{{ old('variables') }}"
                   placeholder="user_name, app_name, activation_link"
                   class="w-full rounded-md border-tr-field">
            <p class="mt-1 text-xs text-tr-muted">ตัวแปรที่ใช้ใน Template เช่น user_name, app_name</p>
        </div>

        <!-- Description -->
        <div>
            <label class="block text-sm font-medium text-tr-ink mb-2">
                คำอธิบาย
            </label>
            <textarea name="description" rows="3"
                      class="w-full rounded-md border-tr-field">{{ old('description') }}</textarea>
        </div>

        <!-- Variables Help -->
        <div class="border border-tr-info rounded-xl p-4 bg-tr-info-soft">
            <h4 class="font-medium text-tr-info mb-2">💡 Variables ที่ใช้ได้</h4>
            <div class="grid grid-cols-2 md:grid-cols-3 gap-2 text-sm text-tr-info">
                <code class="px-2 py-1 rounded bg-tr-info-soft">@{{user_name}}</code>
                <code class="px-2 py-1 rounded bg-tr-info-soft">@{{user_email}}</code>
                <code class="px-2 py-1 rounded bg-tr-info-soft">@{{app_name}}</code>
                <code class="px-2 py-1 rounded bg-tr-info-soft">@{{app_url}}</code>
                <code class="px-2 py-1 rounded bg-tr-info-soft">@{{amount}}</code>
                <code class="px-2 py-1 rounded bg-tr-info-soft">@{{action_url}}</code>
            </div>
        </div>

        <!-- Actions -->
        <div class="flex items-center justify-end space-x-4 pt-6 border-t border-tr-border">
            <a href="{{ route('admin.email.templates.index') }}" class="px-6 py-2 text-tr-ink rounded-xl hover:bg-tr-sunken bg-tr-sunken">
                ยกเลิก
            </a>
            <button type="submit" class="px-6 py-2 rounded-xl hover:bg-tr-primary-hover bg-tr-primary text-tr-on-primary">
                บันทึก Template
            </button>
        </div>
    </form>
</div>
@endsection
