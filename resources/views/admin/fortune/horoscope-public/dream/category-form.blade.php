{{-- ฟอร์มเพิ่ม/แก้ไขหมวดหมู่ฝัน — โครง "ฟอร์ม" --}}
@extends('layouts.admin-royal')

@section('title', $category ? 'แก้ไขหมวดหมู่ฝัน' : 'เพิ่มหมวดหมู่ฝัน')

@section('content')
<x-royal.page-header :title="$category ? 'แก้ไขหมวด '.$category->name_th : 'เพิ่มหมวดหมู่ฝัน'" icon="fa-folder-open"
    sub="ชื่อ ไอคอน สี และลำดับของหมวดสัญลักษณ์ฝัน" :back="route('admin.fortune.horoscope-public.dream.categories')" />

<div class="space-y-4 md:space-y-5">
    <form action="{{ $category
            ? route('admin.fortune.horoscope-public.dream.categories.update', $category)
            : route('admin.fortune.horoscope-public.dream.categories.store') }}"
          method="POST" data-once
          x-data="{ colorHex: @js(old('color_hex', $category?->color_hex ?? '#818cf8')) }">
        @csrf
        @if($category)
            @method('PUT')
        @endif

        <section class="tr-card">
            <x-royal.section title="ข้อมูลหมวดหมู่" icon="fa-folder-open">
                <div class="grid md:grid-cols-2 gap-4">
                    <div>
                        <label class="tr-label" for="f-name">ชื่อหมวดหมู่ (ไทย) <span class="req">*</span></label>
                        <input id="f-name" type="text" name="name_th" value="{{ old('name_th', $category?->name_th) }}" placeholder="เช่น สัตว์, คน, ธรรมชาติ" class="tr-input" required>
                    </div>
                    <div>
                        <label class="tr-label" for="f-slug">Slug (URL)</label>
                        <input id="f-slug" type="text" name="slug" value="{{ old('slug', $category?->slug) }}" placeholder="สร้างอัตโนมัติถ้าปล่อยว่าง" class="tr-input">
                    </div>
                </div>
                <div>
                    <label class="tr-label" for="f-desc">คำอธิบาย</label>
                    <textarea id="f-desc" name="description_th" rows="2" placeholder="อธิบายหมวดหมู่สั้นๆ" class="tr-textarea">{{ old('description_th', $category?->description_th) }}</textarea>
                </div>
            </x-royal.section>

            <x-royal.section title="การแสดงผล" icon="fa-palette">
                <div class="grid md:grid-cols-3 gap-4">
                    <div>
                        <label class="tr-label" for="f-icon">ไอคอน (Emoji)</label>
                        <input id="f-icon" type="text" name="icon" value="{{ old('icon', $category?->icon) }}" class="tr-input">
                    </div>
                    <div>
                        <label class="tr-label" for="f-color">สี (hex) <span class="req">*</span></label>
                        <div class="flex gap-2">
                            <input id="f-color" type="color" name="color_hex" x-model="colorHex" class="h-11 w-14 shrink-0 rounded-lg border border-tr-border">
                            <input type="text" class="tr-input" x-model="colorHex" readonly aria-label="ค่าสี">
                        </div>
                    </div>
                    <div>
                        <label class="tr-label" for="f-sort">ลำดับ <span class="req">*</span></label>
                        <input id="f-sort" type="number" name="sort_order" value="{{ old('sort_order', $category?->sort_order ?? 0) }}" min="0" class="tr-input" required>
                    </div>
                </div>
                <label class="tr-option">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" class="tr-switch" @checked(old('is_active', $category?->is_active ?? true))>
                    <span class="font-semibold">เปิดใช้งาน</span>
                </label>
            </x-royal.section>
        </section>

        <x-royal.savebar :label="$category ? 'บันทึก' : 'เพิ่มหมวดหมู่'" :cancel="route('admin.fortune.horoscope-public.dream.categories')" />
    </form>
</div>
@endsection
