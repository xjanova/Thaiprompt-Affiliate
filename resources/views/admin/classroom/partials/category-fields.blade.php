{{--
    ช่องกรอกหมวดหลักสูตร — ใช้ทั้งฟอร์มเพิ่มและแก้ไข
    ต้องส่ง: $prefix (คำนำหน้า id), $bag (MessageBag), $v (array: name, slug, icon, sort_order, is_active)
--}}
<div class="ac-form-grid">
    <div>
        <label class="ac-label" for="{{ $prefix }}_name">ชื่อหมวด</label>
        <input id="{{ $prefix }}_name" name="name" class="tp-input" maxlength="100" required value="{{ $v['name'] }}" placeholder="เช่น ขายของออนไลน์">
        @if($bag->has('name')) <div class="ac-error">{{ $bag->first('name') }}</div> @endif
    </div>
    <div>
        <label class="ac-label" for="{{ $prefix }}_slug">slug (ไม่บังคับ)</label>
        <input id="{{ $prefix }}_slug" name="slug" class="tp-input" maxlength="120" value="{{ $v['slug'] }}" placeholder="online-selling">
        <div class="ac-help">a-z ตัวเลข และขีด (-) · เว้นว่าง = สร้างจากชื่อ</div>
        @if($bag->has('slug')) <div class="ac-error">{{ $bag->first('slug') }}</div> @endif
    </div>
    <div>
        <label class="ac-label" for="{{ $prefix }}_icon">ไอคอน (อีโมจิ)</label>
        <input id="{{ $prefix }}_icon" name="icon" class="tp-input" maxlength="16" value="{{ $v['icon'] }}" placeholder="🛒">
        @if($bag->has('icon')) <div class="ac-error">{{ $bag->first('icon') }}</div> @endif
    </div>
    <div>
        <label class="ac-label" for="{{ $prefix }}_sort">ลำดับ</label>
        <input id="{{ $prefix }}_sort" name="sort_order" type="number" min="0" max="9999" class="tp-input" value="{{ $v['sort_order'] }}">
        @if($bag->has('sort_order')) <div class="ac-error">{{ $bag->first('sort_order') }}</div> @endif
    </div>
</div>
<label class="ac-row" style="gap:8px; cursor:pointer;">
    <input type="hidden" name="is_active" value="0">
    <input type="checkbox" name="is_active" value="1" @checked($v['is_active']) style="width:18px; height:18px;">
    <span style="color:var(--ink); font-weight:600;">แสดงหมวดนี้ในหน้าห้องเรียน</span>
</label>
