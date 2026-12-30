{{--
    เกณฑ์คุณสมบัติผู้จัดการเขต (เจ้าของสั่ง 2026-12-30) — ฟอร์มแยกจากฟอร์มตั้งค่า GP (HTML ซ้อนฟอร์มไม่ได้)

    ตัวแปร: $zoneRules {enabled, min_bills, course_ids, courses}
--}}
<form class="tr-card p-5 scroll-mt-24" id="zone-rules" method="POST" action="{{ route('admin.pricing.gp-split.zone-rules') }}"
      x-data="{ on: {{ $zoneRules['enabled'] ? 'true' : 'false' }} }">
    @csrf
    <div class="text-base font-semibold mb-1"><i class="fas fa-list-check text-tr-gold-ink"></i> เกณฑ์คุณสมบัติผู้จัดการเขต</div>
    <div class="text-xs text-tr-muted mb-3 max-w-[820px] leading-relaxed">
        ต้องเรียนจบและสอบผ่านทุกหลักสูตรที่เลือก และมีบิลที่แบ่งปันผลแล้วในอำเภอที่ตัวเองจองไว้ครบตามจำนวน ·
        ตรวจตอนติ๊กผู้จัดการเขตให้คนใหม่ และตอนออกหนังสือแต่งตั้ง · คนที่เป็นผู้จัดการเขตอยู่แล้วและหนังสือที่ออกไปแล้วไม่ถูกถอด
    </div>

    <label class="flex items-center gap-2.5 min-h-[44px] cursor-pointer text-sm font-bold">
        <input type="hidden" name="enabled" value="0">
        <input class="w-[18px] h-[18px] flex-none" type="checkbox" name="enabled" value="1" x-model="on" @checked($zoneRules['enabled']) autocomplete="off">
        ใช้เกณฑ์นี้
    </label>

    @unless(\App\Services\ZoneMapService::configuredOpenToAll())
        <div class="my-2 text-xs font-bold text-tr-warning" x-show="on">
            <i class="fas fa-circle-exclamation"></i> ตอนนี้ปิดการจองเขตสำหรับทุกคน คนใหม่จึงจองอำเภอและสะสมบิลเองไม่ได้ — เปิด "ให้ทุกคนจองเขตได้" ด้านบน หรือตั้งบิลขั้นต่ำเป็น 0
        </div>
    @endunless

    <label class="block text-xs font-bold mt-2 max-w-[260px]">บิลขั้นต่ำ (0 = ไม่ต้องมี)
        <input class="tr-input w-full min-h-[44px] mt-1" type="number" name="min_bills" min="0" max="100000" step="1" inputmode="numeric" required value="{{ $zoneRules['min_bills'] }}">
    </label>

    <fieldset class="mt-4">
        <legend class="text-xs font-bold">หลักสูตรที่ต้องเรียนจบและสอบผ่าน</legend>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-4 mt-1">
            @forelse($zoneRules['courses'] as $course)
                <label class="flex items-center gap-2.5 min-h-[44px] cursor-pointer text-sm">
                    <input class="w-[18px] h-[18px] flex-none" type="checkbox" name="course_ids[]" value="{{ $course->id }}" @checked(in_array($course->id, $zoneRules['course_ids'])) autocomplete="off">
                    <span class="min-w-0 break-words">{{ $course->title }}</span>
                </label>
            @empty
                <p class="text-sm text-tr-muted">ยังไม่มีหลักสูตรที่เปิดอยู่และมีข้อสอบ</p>
            @endforelse
        </div>
        <p class="text-xs text-tr-muted mt-1">แสดงเฉพาะหลักสูตรที่เปิดอยู่และมีข้อสอบ ถ้าปิดหลักสูตรทีหลัง ระบบจะไม่นับหลักสูตรนั้น</p>
    </fieldset>

    <div class="mt-3 text-xs font-bold text-tr-warning" x-show="anyDirty()" x-cloak>
        <i class="fas fa-circle-exclamation"></i> ตารางด้านบนมีการแก้ที่ยังไม่บันทึก — กดบันทึกก่อน แล้วค่อยบันทึกเกณฑ์
    </div>
    <button type="submit" class="tr-btn tr-btn-primary min-h-[44px] mt-3" :disabled="anyDirty()"><i class="fas fa-save" aria-hidden="true"></i> บันทึกเกณฑ์</button>
</form>
