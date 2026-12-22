@extends('layouts.admin-royal')

@section('title', 'เพิ่มคลังความรู้ - ' . $bot->name)

@section('content')
<x-royal.page-header title="เพิ่มคลังความรู้" icon="fa-book" :sub="'สำหรับ ' . ($bot->display_name ?: $bot->name)" :back="route('admin.knowledge-bases.index', $bot->id)" />

@unless($embeddingReady)
    <x-royal.alert tone="warning" title="ต้องตั้งค่า OpenAI ก่อน" class="mb-4">
        ยังบันทึกไม่ได้จนกว่าจะเพิ่มหรือเปิดใช้งานผู้ให้บริการ OpenAI ที่
        <a href="{{ route('admin.ai-providers.index') }}" class="text-tr-link underline">หน้า AI Providers</a>
    </x-royal.alert>
@endunless

<form action="{{ route('admin.knowledge-bases.store', $bot->id) }}" method="POST" enctype="multipart/form-data" data-once
      x-data="{ type: @js(old('type', 'text')), fileName: '' }" class="grid xl:grid-cols-3 gap-4 items-start">
    @csrf

    <x-royal.card title="ข้อมูลคลังความรู้" icon="fa-pen" class="xl:col-span-2">
        <div class="space-y-4">
            <div>
                <label class="tr-label" for="kb-name">ชื่อคลังความรู้ <span class="req">*</span></label>
                <input id="kb-name" type="text" name="name" class="tr-input" value="{{ old('name') }}" placeholder="เช่น คู่มือการใช้งานผลิตภัณฑ์" required @error('name') aria-invalid="true" @enderror>
                @error('name')<p class="tr-error">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="tr-label" for="kb-desc">คำอธิบาย</label>
                <textarea id="kb-desc" name="description" class="tr-textarea" rows="2" placeholder="คำอธิบายสั้น ๆ เกี่ยวกับเนื้อหาในเอกสาร">{{ old('description') }}</textarea>
                @error('description')<p class="tr-error">{{ $message }}</p>@enderror
            </div>

            <fieldset class="m-0 p-0 border-0">
                <legend class="tr-label">ประเภทเอกสาร <span class="req">*</span></legend>
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    @foreach([
                        'text' => ['fa-align-left', 'ข้อความ', 'พิมพ์เอง'],
                        'pdf' => ['fa-file-pdf', 'PDF', 'อัปโหลด PDF'],
                        'docx' => ['fa-file-word', 'DOCX', 'อัปโหลด Word'],
                        'url' => ['fa-link', 'URL', 'จากเว็บไซต์'],
                    ] as $value => [$icon, $label, $hint])
                        <label class="tr-option">
                            <input type="radio" class="tr-check" name="type" value="{{ $value }}" x-model="type">
                            <span>
                                <b class="block"><i class="fas {{ $icon }} text-tr-gold-ink" aria-hidden="true"></i> {{ $label }}</b>
                                <span class="tr-hint">{{ $hint }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                @error('type')<p class="tr-error">{{ $message }}</p>@enderror
            </fieldset>

            <div x-show="type === 'text'">
                <label class="tr-label" for="kb-content">เนื้อหา <span class="req">*</span></label>
                <textarea id="kb-content" name="content" class="tr-textarea" rows="12" placeholder="พิมพ์หรือวางเนื้อหาที่นี่...">{{ old('content') }}</textarea>
                <p class="tr-help">แนะนำให้มีความยาวอย่างน้อย 100 ตัวอักษร</p>
                @error('content')<p class="tr-error">{{ $message }}</p>@enderror
            </div>

            <div x-show="type === 'url'" x-cloak>
                <label class="tr-label" for="kb-url">URL <span class="req">*</span></label>
                <input id="kb-url" type="url" name="url" class="tr-input" value="{{ old('url') }}" placeholder="https://example.com/article" :disabled="type !== 'url'">
                <p class="tr-help">ระบบจะดึงเนื้อหาจาก URL ให้อัตโนมัติ</p>
                @error('url')<p class="tr-error">{{ $message }}</p>@enderror
            </div>

            <div x-show="type === 'pdf' || type === 'docx'" x-cloak>
                <label class="tr-label" for="kb-file">อัปโหลดไฟล์ <span class="req">*</span></label>
                <input id="kb-file" type="file" name="file" class="tr-input" accept=".pdf,.docx,.doc,.txt,.md" @change="fileName = $event.target.files[0] ? $event.target.files[0].name + ' (' + ($event.target.files[0].size / 1048576).toFixed(2) + ' MB)' : ''">
                <p class="tr-help">รองรับ PDF, DOCX, DOC, TXT, MD (สูงสุด 10MB)</p>
                <p class="tr-help" x-show="fileName" x-text="fileName"></p>
                @error('file')<p class="tr-error">{{ $message }}</p>@enderror
            </div>
        </div>
    </x-royal.card>

    <div class="space-y-4">
        <x-royal.card title="ข้อมูลเพิ่มเติม" icon="fa-circle-info">
            <ul class="list-disc pl-5 space-y-1 text-tr-muted">
                <li>ระบบจะแบ่งเอกสารเป็นชิ้นส่วน (chunks) อัตโนมัติเพื่อให้ค้นหาได้ดี</li>
                <li>Embeddings สร้างด้วย OpenAI หรือ Local AI (ถ้าเปิดใช้งาน)</li>
                <li>เวลาประมวลผลขึ้นกับขนาดเอกสาร (โดยปกติ 1-5 นาที)</li>
                <li>ใช้งานได้เมื่อสถานะเป็น "เสร็จสมบูรณ์"</li>
            </ul>
        </x-royal.card>
        <div class="flex gap-2">
            <a href="{{ route('admin.knowledge-bases.index', $bot->id) }}" class="tr-btn flex-1">ยกเลิก</a>
            <button type="submit" class="tr-btn tr-btn-primary flex-1" @disabled(! $embeddingReady)>
                <i class="fas fa-check" aria-hidden="true"></i> สร้างคลังความรู้
            </button>
        </div>
    </div>
</form>
@endsection
