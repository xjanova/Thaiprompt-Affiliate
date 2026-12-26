{{--
 | ฟอร์มแบนเนอร์หน้าร้าน (ใช้ร่วม create/edit) — ธีม V4
 | ตัวแปร: $banner (StoreBanner|null), $gradientOptions (class => label), $categories (หมวดหลัก), $action, $method ('POST'|'PUT')
 | ฟิลด์ตรงกับ StorefrontSettingsController@storeBanner/updateBanner
 --}}
@php
    $b = $banner ?? null;
    $lbl = 'display:block; font-size:12px; color:var(--ink2); font-weight:600; margin-bottom:6px;';
    $hint = 'font-size:11.5px; color:var(--ink2); margin-top:5px;';
    $bad = 'var(--tr-danger)';
    $currentGradient = old('gradient', $b?->gradient ?? '');
    $location = old('location', $b?->location ?? 'homepage');
@endphp

@if($errors->any())
    <div class="tr-card ![padding:14px_18px]" style="border-left:4px solid {{ $bad }};">
        <div class="font-bold mb-[6px]" style="color:{{ $bad }};"><i class="fas fa-circle-exclamation"></i> บันทึกไม่สำเร็จ</div>
        <ul class="m-0 pl-[18px] text-[13px]">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    </div>
@endif

<form method="POST" action="{{ $action }}" enctype="multipart/form-data"
      x-data="{ busy: false, location: @js($location), preview: null, removeImage: false, grad: @js((string) $currentGradient),
                title: @js((string) old('title', $b?->title ?? '')), subtitle: @js((string) old('subtitle', $b?->subtitle ?? '')), cta: @js((string) old('cta_text', $b?->cta_text ?? '')),
                pick(e) { const f = e.target.files[0]; if (f && f.size > 5 * 1024 * 1024) { this.$dispatch('notify', { type: 'error', message: 'ขนาดไฟล์ต้องไม่เกิน 5MB' }); e.target.value = ''; return; } this.preview = f ? URL.createObjectURL(f) : null; if (f) this.removeImage = false; } }"
      @submit="busy = true" data-once>
    @csrf
    @if(($method ?? 'POST') === 'PUT')
        @method('PUT')
    @endif

    {{-- ===== คอลัมน์หลัก ===== --}}
    
        {{-- ตัวอย่างสด --}}
        <div class="tr-card !p-0 !overflow-hidden">
            <div class="[position:relative] [aspect-ratio:16/6] [background:linear-gradient(120deg,var(--accent1),var(--accent2))]">
                <template x-if="preview"><img class="[position:absolute] [inset:0] w-full h-full object-cover" :src="preview" alt=""></template>
                @if($b?->image_url)
                    <img class="[position:absolute] [inset:0] w-full h-full object-cover" x-show="!preview && !removeImage" src="{{ $b->image_url }}" alt="">
                @endif
                <div class="[position:absolute] [inset:0] [background:linear-gradient(90deg,rgba(0,0,0,.45),transparent_70%)]"></div>
                <div class="[position:absolute] [left:22px] [top:50%] [transform:translateY(-50%)] [color:var(--tp-on-accent,#fff)] max-w-[70%]">
                    <div class="font-extrabold [font-size:clamp(16px,3vw,24px)] [line-height:1.2]" x-text="title || 'หัวข้อแบนเนอร์'"></div>
                    <div class="text-[13px] [opacity:.9] mt-[4px]" x-text="subtitle"></div>
                    <span x-show="cta" class="inline-block mt-[10px] [padding:7px_14px] rounded-[10px] [background:var(--tp-on-accent,#fff)] [color:var(--deep1)] font-bold text-[12.5px]" x-text="cta"></span>
                </div>
            </div>
            <div class="[padding:8px_14px] text-xs text-tr-muted">ตัวอย่างโดยประมาณ — หน้าร้านจริงจะปรับขนาดตามจอ</div>
        </div>

<section class="tr-card tr-card p-0">
        <x-royal.section title="ข้อความบนแบนเนอร์" icon="fa-heading">
            <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,200px),1fr))] gap-[14px]">
                <div class="[grid-column:1_/_-1]">
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">หัวข้อ</label>
                    <input type="text" name="title" x-model="title" maxlength="200" class="tr-input" placeholder="เช่น ลดสูงสุด 50% ทั้งร้าน">
                </div>
                <div class="[grid-column:1_/_-1]">
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">คำอธิบาย</label>
                    <input type="text" name="subtitle" x-model="subtitle" maxlength="300" class="tr-input">
                </div>
                <div>
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ป้าย (Badge)</label>
                    <input type="text" name="badge" value="{{ old('badge', $b?->badge) }}" maxlength="50" class="tr-input" placeholder="เช่น HOT">
                </div>
                <div>
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ตัวเลขเด่น</label>
                    <input type="text" name="highlight_text" value="{{ old('highlight_text', $b?->highlight_text) }}" maxlength="50" class="tr-input" placeholder="เช่น 50%">
                </div>
                <div>
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">คำกำกับตัวเลขเด่น</label>
                    <input type="text" name="highlight_label" value="{{ old('highlight_label', $b?->highlight_label) }}" maxlength="50" class="tr-input" placeholder="เช่น ส่วนลดสูงสุด">
                </div>
                <div>
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ข้อความปุ่ม</label>
                    <input type="text" name="cta_text" x-model="cta" maxlength="50" class="tr-input" placeholder="เช่น ช้อปเลย">
                </div>
                <div class="[grid-column:1_/_-1]">
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ลิงก์ปุ่ม (URL เต็ม)</label>
                    <input type="url" name="cta_url" value="{{ old('cta_url', $b?->cta_url) }}" maxlength="500" class="tr-input" placeholder="https://...">
                </div>
            </div>
</x-royal.section>

        <x-royal.section title="รูปภาพ / สีพื้น" icon="fa-image">
            <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">รูปแบนเนอร์ (JPG, PNG, WebP ไม่เกิน 5MB · แนะนำ 1600×600)</label>
            <input type="file" name="image" accept="image/*" class="tr-input ![padding:9px_12px]" @change="pick($event)">
            @if($b?->image_url)
                <label class="flex items-center gap-[8px] text-[12.5px] mt-[10px] cursor-pointer">
                    <input class="[accent-color:var(--accent1)] w-[16px] h-[16px]" type="checkbox" name="remove_image" value="1" x-model="removeImage"> ลบรูปปัจจุบัน (ใช้สีพื้นแทน)
                </label>
            @endif

            <div class="block text-[12px] text-tr-muted font-semibold mb-[6px] mt-[16px]">สีพื้นเมื่อไม่มีรูป (ไล่เฉดของหน้าร้าน)</div>
            <div class="grid [grid-template-columns:repeat(auto-fill,minmax(min(100%,150px),1fr))] gap-[10px]">
                <label class="cursor-pointer flex flex-col gap-[4px]">
                    <input class="[position:absolute] [opacity:0] [pointer-events:none]" type="radio" name="gradient" value="" x-model="grad">
                    <div class="rounded-lg border border-tr-border bg-tr-sunken h-[52px] rounded-[12px] grid place-items-center text-[12px] text-tr-muted"
                         :style="{ boxShadow: grad === '' ? '0 0 0 3px var(--accent1)' : '' }">ไม่ใช้</div>
                    <span class="text-xs text-tr-muted">ใช้รูปอย่างเดียว</span>
                </label>
                @foreach($gradientOptions as $value => $label)
                    {{-- สีไล่เฉดเป็น "ข้อมูล" ของหน้าร้าน (คลาส Tailwind ที่หน้าร้านใช้จริง) ไม่ใช่สีของหลังบ้าน --}}
                    <label class="cursor-pointer flex flex-col gap-[4px]" title="{{ $label }}">
                        <input class="[position:absolute] [opacity:0] [pointer-events:none]" type="radio" name="gradient" value="{{ $value }}" x-model="grad">
                        <div class="bg-gradient-to-r {{ $value }} h-[52px] rounded-[12px]"
                             :style="{ boxShadow: grad === @js($value) ? '0 0 0 3px var(--accent1)' : 'var(--raise)' }"></div>
                        <span class="text-xs text-tr-muted overflow-hidden [text-overflow:ellipsis] whitespace-nowrap">{{ $label }}</span>
                    </label>
                @endforeach
            </div>
</x-royal.section>

    {{-- ===== แถบข้าง ===== --}}
    
        <x-royal.section title="การแสดงผล" icon="fa-sliders">
            <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">ตำแหน่งที่แสดง</label>
            <select name="location" x-model="location" class="tr-select">
                <option value="homepage">หน้าแรก</option>
                <option value="category">หน้าหมวดหมู่</option>
            </select>
            <div class="mt-[12px]" x-show="location === 'category'" x-cloak>
                <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">หมวดหมู่ <span style="color:{{ $bad }};">*</span></label>
                <select name="category_slug" class="tr-select" :required="location === 'category'" :disabled="location !== 'category'">
                    <option value="">-- เลือกหมวดหมู่ --</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->slug }}" @selected(old('category_slug', $b?->category_slug) === $category->slug)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
            <label class="block text-[12px] text-tr-muted font-semibold mb-[6px] mt-[12px]">ลำดับการแสดง (น้อย = แสดงก่อน)</label>
            <input type="number" name="sort_order" min="0" value="{{ old('sort_order', $b?->sort_order ?? 0) }}" class="tr-input tr-num">
            <input type="hidden" name="is_active" value="0">
            <label class="flex items-center gap-[8px] text-[13px] mt-[12px] cursor-pointer">
                <input class="[accent-color:var(--accent1)] w-[18px] h-[18px]" type="checkbox" name="is_active" value="1" @checked((bool) old('is_active', $b?->is_active ?? true))> เปิดใช้งานแบนเนอร์
            </label>
</x-royal.section>

        <x-royal.section title="ช่วงเวลาแสดง" icon="fa-calendar-days">
            <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">เริ่ม</label>
            <input type="datetime-local" name="start_at" value="{{ old('start_at', $b?->start_at?->format('Y-m-d\TH:i')) }}" class="tr-input">
            <label class="block text-[12px] text-tr-muted font-semibold mb-[6px] mt-[12px]">สิ้นสุด</label>
            <input type="datetime-local" name="end_at" value="{{ old('end_at', $b?->end_at?->format('Y-m-d\TH:i')) }}" class="tr-input">
            <div class="text-xs text-tr-muted mt-[5px]">เว้นว่าง = แสดงตลอดจนกว่าจะปิด</div>
</x-royal.section>
</section>

<x-royal.savebar label="บันทึก" :cancel="route('admin.storefront.banners.index')" />
</form>
