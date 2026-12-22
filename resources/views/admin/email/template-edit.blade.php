@extends('layouts.admin-v3')

@section('title', 'แก้ไข Email Template')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink">แก้ไข Email Template</h1>
            <p class="mt-1 text-sm text-tr-muted">{{ $template->name }}</p>
        </div>
        <a href="{{ route('admin.email.templates.index') }}" class="px-4 py-2 rounded-xl hover:bg-tr-sunken bg-tr-surface border border-tr-border text-tr-ink">
            ← กลับ
        </a>
    </div>

    <!-- Form -->
    <form action="{{ route('admin.email.templates.update', $template) }}" method="POST" class="p-6 space-y-6 tr-card">
        @csrf
        @method('PUT')

        <!-- Basic Info -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">
                    ชื่อ Template
                </label>
                <input type="text" value="{{ $template->name }}" disabled
                       class="w-full rounded-md border-tr-field cursor-not-allowed bg-tr-sunken">
                <p class="mt-1 text-xs text-tr-muted">ไม่สามารถแก้ไขชื่อได้</p>
            </div>

            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">
                    หมวดหมู่ <span class="text-tr-danger">*</span>
                </label>
                <select name="category" class="w-full rounded-md border-tr-field" required>
                    <option value="system" {{ $template->category === 'system' ? 'selected' : '' }}>System - ระบบ</option>
                    <option value="transactional" {{ $template->category === 'transactional' ? 'selected' : '' }}>Transactional - ธุรกรรม</option>
                    <option value="marketing" {{ $template->category === 'marketing' ? 'selected' : '' }}>Marketing - การตลาด</option>
                </select>
            </div>
        </div>

        <div class="flex items-center">
            <label class="flex items-center cursor-pointer">
                <input type="checkbox" name="is_active" value="1" {{ $template->is_active ? 'checked' : '' }} class="rounded border-tr-field text-tr-info shadow-sm focus:border-tr-gold-line focus:ring focus:ring-tr-gold-line focus:ring-opacity-50">
                <span class="ml-2 text-sm text-tr-ink">เปิดใช้งาน</span>
            </label>
        </div>

        <!-- Subject -->
        <div>
            <label class="block text-sm font-medium text-tr-ink mb-2">
                หัวข้ออีเมล (Subject) <span class="text-tr-danger">*</span>
            </label>
            <input type="text" name="subject" value="{{ old('subject', $template->subject) }}"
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
            <textarea name="body_html" rows="15"
                      class="w-full rounded-md border-tr-field font-mono text-sm @error('body_html') border-tr-danger @enderror"
                      required>{{ old('body_html', $template->body_html) }}</textarea>
            @error('body_html')
                <p class="mt-1 text-sm text-tr-danger">{{ $message }}</p>
            @enderror
        </div>

        <!-- Body Text -->
        <div>
            <label class="block text-sm font-medium text-tr-ink mb-2">
                เนื้อหา Plain Text
            </label>
            <textarea name="body_text" rows="8"
                      class="w-full rounded-md border-tr-field font-mono text-sm">{{ old('body_text', $template->body_text) }}</textarea>
        </div>

        <!-- Variables -->
        <div>
            <label class="block text-sm font-medium text-tr-ink mb-2">
                Variables (คั่นด้วยจุลภาค)
            </label>
            <input type="text" name="variables" value="{{ old('variables', is_array($template->variables) ? implode(', ', $template->variables) : '') }}"
                   class="w-full rounded-md border-tr-field">
        </div>

        <!-- Description -->
        <div>
            <label class="block text-sm font-medium text-tr-ink mb-2">
                คำอธิบาย
            </label>
            <textarea name="description" rows="3"
                      class="w-full rounded-md border-tr-field">{{ old('description', $template->description) }}</textarea>
        </div>

        <!-- Actions -->
        <div class="flex items-center justify-between pt-6 border-t border-tr-border">
            <button type="button" onclick="confirmDelete()" class="px-6 py-2 text-white rounded-xl hover:opacity-90 bg-tr-danger-fill">
                🗑️ ลบ Template
            </button>
            <div class="flex items-center space-x-4">
                <a href="{{ route('admin.email.templates.index') }}" class="px-6 py-2 text-tr-ink rounded-xl hover:bg-tr-sunken bg-tr-sunken">
                    ยกเลิก
                </a>
                <button type="submit" class="px-6 py-2 rounded-xl hover:bg-tr-primary-hover bg-tr-primary text-tr-on-primary">
                    บันทึกการแก้ไข
                </button>
            </div>
        </div>
    </form>

    <!-- Delete Form -->
    <form id="delete-form" action="{{ route('admin.email.templates.destroy', $template) }}" method="POST" class="hidden">
        @csrf
        @method('DELETE')
    </form>
</div>

<script>
function confirmDelete() {
    if (confirm('คุณแน่ใจหรือไม่ที่จะลบ Template นี้?')) {
        document.getElementById('delete-form').submit();
    }
}
</script>
@endsection
