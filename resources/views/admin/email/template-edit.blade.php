@extends('layouts.admin-royal')

@section('title', 'แก้ไขเทมเพลตอีเมล')

@section('content')
<x-royal.page-header title="แก้ไขเทมเพลตอีเมล" icon="fa-file-lines" :sub="$template->name" :back="route('admin.email.templates.index')" />

<form action="{{ route('admin.email.templates.update', $template) }}" method="POST" class="grid xl:grid-cols-3 gap-4 md:gap-5 items-start" data-once>
    @csrf
    @method('PUT')

    <x-royal.card title="เนื้อหา" icon="fa-pen" class="xl:col-span-2">
        <div class="space-y-4">
            <div>
                <label class="tr-label">หัวข้ออีเมล (Subject) <span class="req">*</span></label>
                <input type="text" name="subject" value="{{ old('subject', $template->subject) }}" placeholder="ยินดีต้อนรับสู่ @{{app_name}}" class="tr-input w-full" required>
            </div>
            <div>
                <label class="tr-label">เนื้อหา HTML <span class="req">*</span></label>
                <textarea name="body_html" rows="16" class="tr-textarea w-full font-mono text-sm" required>{{ old('body_html', $template->body_html) }}</textarea>
                <p class="tr-hint mt-1">ใช้ HTML และตัวแปรได้</p>
            </div>
            <div>
                <label class="tr-label">เนื้อหา Plain Text</label>
                <textarea name="body_text" rows="7" class="tr-textarea w-full font-mono text-sm" placeholder="สำหรับโปรแกรมอีเมลที่ไม่รองรับ HTML">{{ old('body_text', $template->body_text) }}</textarea>
            </div>
        </div>
    </x-royal.card>

    <div class="space-y-4 md:space-y-5 min-w-0">
        <x-royal.card title="การตั้งค่า" icon="fa-sliders">
            <div class="space-y-4">
                <div>
                    <label class="tr-label">ชื่อ Template</label>
                    <input type="text" value="{{ $template->name }}" disabled class="tr-input w-full">
                <p class="tr-hint mt-1">ไม่สามารถแก้ไขชื่อได้</p>
                </div>
                <div>
                    <label class="tr-label">หมวดหมู่ <span class="req">*</span></label>
                    <select name="category" class="tr-select w-full" required>
                        <option value="system" @selected(old('category', $template->category) === 'system')>System - ระบบ</option>
                        <option value="transactional" @selected(old('category', $template->category) === 'transactional')>Transactional - ธุรกรรม</option>
                        <option value="marketing" @selected(old('category', $template->category) === 'marketing')>Marketing - การตลาด</option>
                    </select>
                </div>
                <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" class="tr-check" @checked($errors->any() ? old('is_active') : $template->is_active)> <span>เปิดใช้งาน</span></label>
                <div>
                    <label class="tr-label">Variables (คั่นด้วยจุลภาค)</label>
                    <input type="text" name="variables" value="{{ old('variables', is_array($template->variables) ? implode(', ', $template->variables) : '') }}" placeholder="user_name, app_name, activation_link" class="tr-input w-full">
                    <p class="tr-hint mt-1">ตัวแปรที่ใช้บ่อย: user_name, user_email, app_name, app_url, amount, action_url (ในเนื้อหาเขียนเป็น @{{user_name}})</p>
                </div>
                <div>
                    <label class="tr-label">คำอธิบาย</label>
                    <textarea name="description" rows="3" class="tr-textarea w-full">{{ old('description', $template->description) }}</textarea>
                </div>
            </div>
        </x-royal.card>
        <div class="flex flex-wrap gap-2">
            <button type="submit" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกการแก้ไข</button>
            <a href="{{ route('admin.email.templates.index') }}" class="tr-btn">ยกเลิก</a>
        </div>
        <button type="submit" form="delete-form" class="tr-btn tr-btn-danger w-full"><i class="fas fa-trash-can" aria-hidden="true"></i> ลบ Template</button>
    </div>
</form>

<form id="delete-form" action="{{ route('admin.email.templates.destroy', $template) }}" method="POST"
      data-confirm="คุณแน่ใจหรือไม่ที่จะลบ Template นี้?" data-confirm-tone="danger">
    @csrf
    @method('DELETE')
</form>
@endsection
