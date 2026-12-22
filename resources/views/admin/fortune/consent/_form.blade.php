{{-- ช่องกรอกรูปกติกา (ใช้ร่วม create/edit) · $image = null ตอนอัปโหลดใหม่ --}}
@php
    // ขอบเขตการใช้งานรูป (key ตรงกับ validate ใน controller)
    $tpScopes = [
        'both' => 'อ่านกติกา + ตอนยกเลิก',
        'all' => 'ทุกจังหวะ (กติกา + ยกเลิก + หมดเวลา)',
        'consent' => 'เฉพาะตอนอ่านกติกา',
        'cancel' => 'เฉพาะตอนยกเลิก (เบี้ยว)',
        'expire' => 'เฉพาะตอนหมดเวลาเอง (นุ่ม)',
    ];
    $tpImg = $image ?? null;
    $tpScope = old('usage_scope', $tpImg->usage_scope ?? 'both');
    $tpActive = (bool) (session()->hasOldInput() ? old('is_active') : ($tpImg->is_active ?? true));
@endphp
<div class="space-y-4 md:space-y-5" x-data="{ preview: null, pick(e) { const f = e.target.files[0]; this.preview = f ? URL.createObjectURL(f) : null; } }">
    <x-royal.section title="ข้อมูลรูป" icon="fa-circle-info">
        <div class="grid md:grid-cols-2 gap-4">
            <div>
                <label class="tr-label" for="ci-name">ชื่อรูป (ภายใน) <span class="req">*</span></label>
                <input id="ci-name" type="text" name="name" required maxlength="100" value="{{ old('name', $tpImg->name ?? '') }}" placeholder="เช่น รูปเตือนกติกา #1" class="tr-input">
            </div>
            <div>
                <label class="tr-label" for="ci-desc">คำอธิบาย</label>
                <input id="ci-desc" type="text" name="description" maxlength="500" value="{{ old('description', $tpImg->description ?? '') }}" placeholder="คำอธิบายเพิ่มเติม (ไม่บังคับ)" class="tr-input">
            </div>
            <div>
                <label class="tr-label" for="ci-scope">ใช้รูปนี้ตอนไหน <span class="req">*</span></label>
                <select id="ci-scope" name="usage_scope" class="tr-select">
                    @foreach($tpScopes as $val => $label)
                        <option value="{{ $val }}" @selected($tpScope === $val)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="tr-label" for="ci-sort">ลำดับ (sort)</label>
                <input id="ci-sort" type="number" name="sort_order" min="0" value="{{ old('sort_order', $tpImg->sort_order ?? '') }}" placeholder="0" class="tr-input">
            </div>
            <label class="tr-check-row"><input type="checkbox" name="is_active" value="1" class="tr-check" @checked($tpActive)> {{ $tpImg ? 'เปิดใช้งาน' : 'เปิดใช้งานทันที' }}</label>
        </div>
    </x-royal.section>

    <x-royal.section title="รูปภาพ" icon="fa-image">
        <label class="tr-label" for="ci-image">
            @if($tpImg) เปลี่ยนรูป (เว้นว่าง = ใช้รูปเดิม) @else เลือกรูป <span class="req">*</span> @endif
        </label>
        <input id="ci-image" type="file" name="image" accept="image/png,image/jpeg" @required(! $tpImg) @change="pick($event)" class="tr-input">
        <p class="tr-help">รองรับ PNG / JPG ขนาดไม่เกิน 10MB</p>
        @error('image')<p class="tr-help text-tr-danger">{{ $message }}</p>@enderror
        <template x-if="preview">
            <div class="mt-3">
                <p class="tr-hint">ตัวอย่างรูปที่เลือก</p>
                <img :src="preview" alt="ตัวอย่างรูปที่เลือก" class="max-h-72 rounded-lg border border-tr-border">
            </div>
        </template>
    </x-royal.section>
</div>
