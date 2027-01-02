{{--
    ช่องกรอกหมวดหลักสูตร — ใช้ทั้งฟอร์มเพิ่มและแก้ไข
    ต้องส่ง: $prefix (คำนำหน้า id), $bag (MessageBag), $v (array: name, slug, icon, sort_order, is_active, is_extra)
--}}
<div class="grid gap-3.5 grid-cols-[repeat(auto-fit,minmax(min(100%,200px),1fr))]">
    <div>
        <label class="tr-label" for="{{ $prefix }}_name">ชื่อหมวด</label>
        <input id="{{ $prefix }}_name" name="name" class="tr-input" maxlength="100" required value="{{ $v['name'] }}" placeholder="เช่น ขายของออนไลน์">
        @if($bag->has('name')) <div class="tr-error">{{ $bag->first('name') }}</div> @endif
    </div>
    <div>
        <label class="tr-label" for="{{ $prefix }}_slug">slug (ไม่บังคับ)</label>
        <input id="{{ $prefix }}_slug" name="slug" class="tr-input" maxlength="120" value="{{ $v['slug'] }}" placeholder="online-selling">
        <div class="tr-help">a-z ตัวเลข และขีด (-) · เว้นว่าง = สร้างจากชื่อ</div>
        @if($bag->has('slug')) <div class="tr-error">{{ $bag->first('slug') }}</div> @endif
    </div>
    <div>
        <label class="tr-label" for="{{ $prefix }}_icon">ไอคอน (อีโมจิ)</label>
        <input id="{{ $prefix }}_icon" name="icon" class="tr-input" maxlength="16" value="{{ $v['icon'] }}" placeholder="🛒">
        @if($bag->has('icon')) <div class="tr-error">{{ $bag->first('icon') }}</div> @endif
    </div>
    <div>
        <label class="tr-label" for="{{ $prefix }}_sort">ลำดับ</label>
        <input id="{{ $prefix }}_sort" name="sort_order" type="number" min="0" max="9999" class="tr-input" value="{{ $v['sort_order'] }}">
        @if($bag->has('sort_order')) <div class="tr-error">{{ $bag->first('sort_order') }}</div> @endif
    </div>
</div>
<label class="flex flex-wrap items-center gap-2 cursor-pointer">
    <input type="hidden" name="is_active" value="0">
    <input class="w-[18px] h-[18px]" type="checkbox" name="is_active" value="1" @checked($v['is_active'])>
    <span class="text-tr-ink font-semibold">แสดงหมวดนี้ในหน้าห้องเรียน</span>
</label>
<label class="flex flex-wrap items-center gap-2 cursor-pointer">
    <input type="hidden" name="is_extra" value="0">
    <input class="w-[18px] h-[18px]" type="checkbox" name="is_extra" value="1" @checked($v['is_extra'])>
    <span class="text-tr-ink font-semibold">อยู่ชั้นเสริมความรู้ (ไม่แยกขั้นต้น กลาง สูง)</span>
</label>
