{{-- ฟอร์มเพิ่ม/แก้ไขสัญลักษณ์ฝัน — โครง "ฟอร์ม" --}}
@extends('layouts.admin-royal')

@section('title', $symbol ? 'แก้ไขสัญลักษณ์ฝัน' : 'เพิ่มสัญลักษณ์ฝัน')

@section('content')
<x-royal.page-header :title="$symbol ? 'แก้ไข — ฝันเห็น'.$symbol->keyword_th : 'เพิ่มสัญลักษณ์ฝัน'" icon="fa-cloud-moon"
    sub="ความหมาย เลขเด็ด และลางบอกเหตุของสัญลักษณ์" :back="route('admin.fortune.horoscope-public.dream.index')" />

<div class="space-y-4 md:space-y-5">
    <form action="{{ $symbol
            ? route('admin.fortune.horoscope-public.dream.update', $symbol)
            : route('admin.fortune.horoscope-public.dream.store') }}"
          method="POST" data-once>
        @csrf
        @if($symbol)
            @method('PUT')
        @endif

        <section class="tr-card">
            <x-royal.section title="ข้อมูลสัญลักษณ์" icon="fa-book-open">
                <div class="grid md:grid-cols-2 gap-4">
                    <div>
                        <label class="tr-label" for="f-cat">หมวดหมู่ <span class="req">*</span></label>
                        <select id="f-cat" name="category_id" required class="tr-select">
                            <option value="">— เลือกหมวดหมู่ —</option>
                            @foreach($categories as $cat)
                                <option value="{{ $cat->id }}" @selected(old('category_id', $symbol?->category_id) == $cat->id)>{{ $cat->icon }} {{ $cat->name_th }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="tr-label" for="f-key">คำสำคัญ (keyword) <span class="req">*</span></label>
                        <input id="f-key" type="text" name="keyword_th" value="{{ old('keyword_th', $symbol?->keyword_th) }}" placeholder="เช่น งู, น้ำท่วม, ไฟไหม้" required class="tr-input">
                        <p class="tr-help">หน้าเว็บแสดงเป็น "ฝันเห็น" ตามด้วยคำนี้</p>
                    </div>
                </div>
                <div>
                    <label class="tr-label" for="f-meaning">ความหมาย <span class="req">*</span></label>
                    <textarea id="f-meaning" name="meaning_th" rows="4" required class="tr-textarea" placeholder="อธิบายความหมายของสัญลักษณ์นี้ในฝัน...">{{ old('meaning_th', $symbol?->meaning_th) }}</textarea>
                </div>
            </x-royal.section>

            <x-royal.section title="เลขเด็ดและลาง" icon="fa-clover">
                <div class="grid md:grid-cols-2 gap-4">
                    <div>
                        <label class="tr-label" for="f-num">เลขเด็ด</label>
                        <input id="f-num" type="text" name="lucky_numbers" value="{{ old('lucky_numbers', is_array($symbol?->lucky_numbers) ? implode(', ', $symbol->lucky_numbers) : '') }}" placeholder="เช่น 12, 34, 56" class="tr-input">
                        <p class="tr-help">คั่นด้วยจุลภาคหรือเว้นวรรค</p>
                    </div>
                    <div>
                        <label class="tr-label" for="f-int">ระดับความเข้มข้น <span class="req">*</span></label>
                        <select id="f-int" name="intensity" required class="tr-select">
                            @for($i = 1; $i <= 5; $i++)
                                <option value="{{ $i }}" @selected(old('intensity', $symbol?->intensity ?? 3) == $i)>ระดับ {{ $i }}</option>
                            @endfor
                        </select>
                    </div>
                </div>
                <label class="tr-option">
                    <input type="hidden" name="is_good_omen" value="0">
                    <input type="checkbox" name="is_good_omen" value="1" class="tr-switch" @checked(old('is_good_omen', $symbol?->is_good_omen ?? true))>
                    <span>
                        <span class="block font-semibold">ลางดี</span>
                        <span class="tr-help block">เปิด = สัญลักษณ์มงคล · ปิด = สัญลักษณ์เตือนให้ระวัง</span>
                    </span>
                </label>
            </x-royal.section>

            <x-royal.section title="สถานะการใช้งาน" icon="fa-toggle-on">
                <label class="tr-option">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" class="tr-switch" @checked(old('is_active', $symbol?->is_active ?? true))>
                    <span>
                        <span class="block font-semibold">เปิดใช้งาน</span>
                        <span class="tr-help block">แสดงสัญลักษณ์นี้ในหน้าเว็บ</span>
                    </span>
                </label>
            </x-royal.section>
        </section>

        <x-royal.savebar :label="$symbol ? 'บันทึกการแก้ไข' : 'เพิ่มสัญลักษณ์'" :cancel="route('admin.fortune.horoscope-public.dream.index')" />
    </form>
</div>
@endsection
