@extends('layouts.admin-royal')

@section('title', 'สร้างเทมเพลตอีเมล')

@section('content')
<x-royal.page-header title="สร้างเทมเพลตอีเมล" icon="fa-file-lines" sub="เทมเพลตอีเมลสำหรับใช้งานในระบบ" :back="route('admin.email.templates.index')" />

<form action="{{ route('admin.email.templates.store') }}" method="POST" class="grid xl:grid-cols-3 gap-4 md:gap-5 items-start" data-once>
    @csrf

    <x-royal.card title="เนื้อหา" icon="fa-pen" class="xl:col-span-2">
        <div class="space-y-4">
            <div>
                <label class="tr-label">หัวข้ออีเมล (Subject) <span class="req">*</span></label>
                <input type="text" name="subject" value="{{ old('subject') }}" placeholder="ยินดีต้อนรับสู่ @{{app_name}}" class="tr-input w-full" required>
            </div>
            <div>
                <label class="tr-label">เนื้อหา HTML <span class="req">*</span></label>
                <textarea name="body_html" rows="16" class="tr-textarea w-full font-mono text-sm" required>{{ old('body_html') }}</textarea>
                <p class="tr-hint mt-1">ใช้ HTML และตัวแปรได้</p>
            </div>
            <div>
                <label class="tr-label">เนื้อหา Plain Text</label>
                <textarea name="body_text" rows="7" class="tr-textarea w-full font-mono text-sm" placeholder="สำหรับโปรแกรมอีเมลที่ไม่รองรับ HTML">{{ old('body_text') }}</textarea>
            </div>
        </div>
    </x-royal.card>

    <div class="space-y-4 md:space-y-5 min-w-0">
        <x-royal.card title="การตั้งค่า" icon="fa-sliders">
            <div class="space-y-4">
                <div>
                    <label class="tr-label">ชื่อ Template <span class="req">*</span></label>
                    <input type="text" name="name" value="{{ old('name') }}" placeholder="welcome_email" class="tr-input w-full" required>
                <p class="tr-hint mt-1">ใช้ snake_case เช่น welcome_email, password_reset</p>
                </div>
                <div>
                    <label class="tr-label">หมวดหมู่ <span class="req">*</span></label>
                    <select name="category" class="tr-select w-full" required>
                        <option value="system" @selected(old('category') === 'system')>System - ระบบ</option>
                        <option value="transactional" @selected(old('category') === 'transactional')>Transactional - ธุรกรรม</option>
                        <option value="marketing" @selected(old('category') === 'marketing')>Marketing - การตลาด</option>
                    </select>
                </div>
            <div>
                <label class="tr-label">ภาษา <span class="req">*</span></label>
                <select name="language" class="tr-select w-full" required>
                    <option value="th" @selected(old('language') === 'th')>ไทย (TH)</option>
                    <option value="en" @selected(old('language') === 'en')>English (EN)</option>
                </select>
            </div>
                <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" class="tr-check" @checked($errors->any() ? old('is_active') : true)> <span>เปิดใช้งาน</span></label>
                <div>
                    <label class="tr-label">Variables (คั่นด้วยจุลภาค)</label>
                    <input type="text" name="variables" value="{{ old('variables') }}" placeholder="user_name, app_name, activation_link" class="tr-input w-full">
                    <p class="tr-hint mt-1">ตัวแปรที่ใช้บ่อย: user_name, user_email, app_name, app_url, amount, action_url (ในเนื้อหาเขียนเป็น @{{user_name}})</p>
                </div>
                <div>
                    <label class="tr-label">คำอธิบาย</label>
                    <textarea name="description" rows="3" class="tr-textarea w-full">{{ old('description') }}</textarea>
                </div>
            </div>
        </x-royal.card>
        <div class="flex flex-wrap gap-2">
            <button type="submit" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึก Template</button>
            <a href="{{ route('admin.email.templates.index') }}" class="tr-btn">ยกเลิก</a>
        </div>
    </div>
</form>
@endsection
