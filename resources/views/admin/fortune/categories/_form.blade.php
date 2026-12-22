{{-- ช่องกรอกหมวดหมู่ (ใช้ร่วม create/edit) · $category = null ตอนสร้างใหม่ --}}
@php
    $tpCat = $category ?? null;
    $tpVal = fn (string $k, $d = '') => old($k, $tpCat?->{$k} ?? $d);
    $tpActive = (bool) (session()->hasOldInput() ? old('is_active') : ($tpCat?->is_active ?? true));
@endphp
<div x-data="{
        name: @js($tpVal('name')), slug: @js($tpVal('slug')), icon: @js($tpVal('icon')), color: @js($tpVal('color', '#C9A24B')),
        presets: ['💕', '💰', '💼', '🏠', '🩺', '📚', '⭐', '🔮', '🌙', '🍀'],
        get pickerColor() { const c = (this.color || '').trim(); return /^#[0-9a-fA-F]{6}$/.test(c) ? c : '#C9A24B'; },
        makeSlug() {
            const name = (this.name || '').trim();
            if (!name) { this.$dispatch('notify', { type: 'warning', message: 'กรุณากรอกชื่อหมวดหมู่ก่อนสร้าง Slug' }); return; }
            this.slug = name.toLowerCase().replace(/[^a-z0-9\u0E00-\u0E7F\s-]/g, '').replace(/\s+/g, '-').replace(/-+/g, '-').replace(/^-+|-+$/g, '') || ('category-' + Date.now());
            this.$dispatch('notify', { type: 'success', message: 'สร้าง Slug เรียบร้อย: ' + this.slug });
        },
     }" class="space-y-4 md:space-y-5">
    <x-royal.section title="ข้อมูลหมวดหมู่" icon="fa-tag">
        <div class="grid md:grid-cols-2 gap-4">
            <div>
                <label class="tr-label" for="fc-name">ชื่อหมวดหมู่ <span class="req">*</span></label>
                <input type="text" id="fc-name" name="name" required maxlength="100" x-model="name" value="{{ $tpVal('name') }}" placeholder="เช่น ความรัก, การเงิน, สุขภาพ" class="tr-input">
                @error('name')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="tr-label" for="fc-slug">Slug (ตัวระบุใน URL)</label>
                <div class="flex gap-2">
                    <input type="text" id="fc-slug" name="slug" maxlength="100" x-model="slug" value="{{ $tpVal('slug') }}" placeholder="love, money, health" class="tr-input">
                    <button type="button" class="tr-btn" title="สร้าง slug จากชื่อ" aria-label="สร้าง slug จากชื่อ" @click="makeSlug()"><i class="fas fa-wand-magic-sparkles" aria-hidden="true"></i></button>
                </div>
                @error('slug')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="tr-label" for="fc-icon">ไอคอน (อีโมจิ หรือชื่อ class)</label>
                <input type="text" id="fc-icon" name="icon" maxlength="50" x-model="icon" value="{{ $tpVal('icon') }}" placeholder="fa-heart" class="tr-input">
                <div class="flex flex-wrap gap-1 mt-2">
                    <template x-for="e in presets" :key="e">
                        <button type="button" class="tr-btn tr-btn-sm" :aria-label="'ใช้ไอคอน ' + e" :aria-pressed="icon === e" @click="icon = e" x-text="e"></button>
                    </template>
                </div>
                @error('icon')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="tr-label" for="fc-color">สี <span class="req">*</span></label>
                <div class="flex gap-2">
                    <input type="color" aria-label="เลือกสี" :value="pickerColor" @input="color = $event.target.value" class="w-12 h-10 rounded border border-tr-border">
                    <input type="text" id="fc-color" name="color" required maxlength="20" x-model="color" value="{{ $tpVal('color', '#C9A24B') }}" placeholder="#C9A24B" class="tr-input">
                </div>
                @error('color')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="tr-label" for="fc-order">ลำดับการแสดง <span class="req">*</span></label>
                <input type="number" id="fc-order" name="order" required min="0" value="{{ $tpVal('order', 0) }}" class="tr-input">
                @error('order')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
            </div>
            <div>
                <span class="tr-label">สถานะ</span>
                <label class="tr-check-row"><input type="checkbox" name="is_active" value="1" class="tr-check" @checked($tpActive)> เปิดใช้งาน</label>
            </div>
        </div>
    </x-royal.section>

    <x-royal.section title="คำอธิบายและบริบท AI" icon="fa-robot">
        <div class="space-y-4">
            <div>
                <label class="tr-label" for="fc-desc">คำอธิบาย</label>
                <textarea id="fc-desc" name="description" rows="3" placeholder="อธิบายสั้น ๆ เกี่ยวกับหมวดหมู่นี้" class="tr-textarea">{{ $tpVal('description') }}</textarea>
                @error('description')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="tr-label" for="fc-prompt">Prompt Context (บริบทสำหรับ AI)</label>
                <textarea id="fc-prompt" name="prompt_context" rows="3" placeholder="บริบทเพิ่มเติมสำหรับ AI ในหมวดหมู่นี้" class="tr-textarea">{{ $tpVal('prompt_context') }}</textarea>
                <p class="tr-help">บริบทที่จะส่งให้ AI เพื่อให้ทำนายได้ตรงกับหมวดหมู่</p>
                @error('prompt_context')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="tr-label" for="fc-examples">ตัวอย่างคำถาม (บรรทัดละ 1 คำถาม)</label>
                <textarea id="fc-examples" name="example_questions" rows="3" placeholder="ใส่ตัวอย่างคำถาม แยกบรรทัดละ 1 คำถาม" class="tr-textarea">{{ $tpVal('example_questions') }}</textarea>
                @error('example_questions')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
            </div>
        </div>
    </x-royal.section>
</div>
