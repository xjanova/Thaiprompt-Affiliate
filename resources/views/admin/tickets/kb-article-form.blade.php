@extends('layouts.admin-royal')

@section('own-errors', '1')

@section('title', isset($article) ? 'แก้ไขบทความ' : 'เขียนบทความใหม่')

@section('content')
{{--
    ฟอร์มบทความฐานความรู้ (ธีม V4 นวลทองคำ)
    ใช้ร่วมกันทั้งสร้างและแก้ไข — คง route/ฟิลด์/old() เดิม 100%
--}}
@php $isEdit = isset($article); @endphp

<div class="space-y-4 md:space-y-5">

    {{-- ===== Header ===== --}}
    <x-royal.page-header :title="$isEdit ? 'แก้ไขบทความ' : 'เขียนบทความใหม่'" icon="fa-pen-to-square" sub="บทความช่วยเหลือที่ผู้ใช้ค้นหาอ่านเองได้" :back="route('admin.tickets.kb-articles.index')">
        <button type="submit" form="kbArticleForm" class="tr-btn tr-btn-primary">
            <i class="fas fa-save"></i> {{ $isEdit ? 'บันทึกการแก้ไข' : 'เผยแพร่บทความ' }}
        </button>
    </x-royal.page-header>

    {{-- ===== ฟอร์ม ===== --}}
    <form id="kbArticleForm" method="POST"
          action="{{ $isEdit ? route('admin.tickets.kb-articles.update', $article->id) : route('admin.tickets.kb-articles.store') }}" class="min-w-0">
        @csrf
        @if($isEdit)
            @method('PUT')
        @endif

        {{-- เนื้อหาบทความ --}}
        <section class="tr-card">
        <x-royal.section title="เนื้อหาบทความ" icon="fa-file-lines">

            <div class="mb-4">
                <label for="title" class="tr-label">
                    หัวข้อ <span class="req">*</span>
                </label>
                <input class="tr-input" type="text" name="title" id="title" required
                           value="{{ old('title', $article->title ?? '') }}"
                           placeholder="เช่น วิธีรีเซ็ตรหัสผ่าน">
                @error('title')
                    <p class="tr-error">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="content" class="tr-label">
                    เนื้อหา <span class="req">*</span>
                </label>
                <textarea class="tr-textarea" name="content" id="content" rows="15" required
                              placeholder="เขียนขั้นตอนให้ผู้ใช้ทำตามได้เอง...">{{ old('content', $article->content ?? '') }}</textarea>
                <p class="tr-help">รองรับ Markdown พื้นฐาน</p>
                @error('content')
                    <p class="tr-error">{{ $message }}</p>
                @enderror
            </div>
        </x-royal.section>

        {{-- การจัดหมวดหมู่ --}}
        <x-royal.section title="การจัดหมวดหมู่" icon="fa-folder-tree">

            <div class="grid gap-4 sm:grid-cols-2 mb-4">
                <div>
                    <label for="category_id" class="tr-label">หมวดหมู่</label>
                    <select class="tr-select" name="category_id" id="category_id">
                            <option value="">เลือกหมวดหมู่</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}" {{ old('category_id', $article->category_id ?? '') == $category->id ? 'selected' : '' }}>
                                    {{ $category->name }}
                                </option>
                            @endforeach
                        </select>
                </div>

                <div>
                    <label for="tags" class="tr-label">แท็ก (คั่นด้วยคอมม่า)</label>
                    <input class="tr-input" type="text" name="tags" id="tags"
                               value="{{ old('tags', $isEdit && $article->tags ? implode(', ', $article->tags) : '') }}"
                               placeholder="password, login, account">
                </div>
            </div>

            <label class="flex items-center gap-2.5 p-3 rounded-lg border border-tr-border cursor-pointer">
                {{-- hidden 0 นำหน้า: ไม่ติ๊กแล้วต้องบันทึกเป็น "ส่วนตัว" ได้จริง --}}
                <input type="hidden" name="is_public" value="0">
                <input type="checkbox" name="is_public" id="is_public" value="1"
                       {{ old('is_public', $article->is_public ?? true) ? 'checked' : '' }}
                       class="tr-check">
                <span class="font-semibold">
                    <i class="fas fa-globe" ></i>เผยแพร่สาธารณะ (ผู้ใช้ทั่วไปอ่านได้)
                </span>
            </label>
        </x-royal.section>
        </section>

        {{-- ปุ่มล่าง --}}
        <div class="tr-savebar">
            <span class="flex-1"></span>
            <a href="{{ route('admin.tickets.kb-articles.index') }}" class="tr-btn">ยกเลิก</a>
            <button type="submit" class="tr-btn tr-btn-primary">
                <i class="fas fa-save"></i> {{ $isEdit ? 'บันทึกการแก้ไข' : 'เผยแพร่บทความ' }}
            </button>
        </div>
    </form>
</div>
@endsection
