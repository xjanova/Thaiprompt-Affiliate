{{--
    เกณฑ์คุณสมบัติผู้จัดการเขต (เจ้าของสั่ง 2026-12-30) — ฟอร์มแยกจากฟอร์มตั้งค่า GP (HTML ซ้อนฟอร์มไม่ได้)

    ตัวแปร: $zoneRules {enabled, min_bills, trial_days, deadline, reminders, course_ids, courses, candidates}
--}}
<form class="tr-card p-5 scroll-mt-24" id="zone-rules" method="POST" action="{{ route('admin.pricing.gp-split.zone-rules') }}"
      x-data="{ on: {{ $zoneRules['enabled'] ? 'true' : 'false' }} }">
    @csrf
    <div class="text-base font-semibold mb-1"><i class="fas fa-list-check text-tr-gold-ink"></i> เกณฑ์คุณสมบัติผู้จัดการเขต</div>
    <div class="text-xs text-tr-muted mb-3 max-w-[820px] leading-relaxed">
        คนที่อยากเป็นผู้จัดการเขตต้องกดเข้ารับการสอบเอง → เรียนจบและสอบผ่านครบจึงจองเขตได้ → จองเขตแรกแล้วเริ่มจับเวลาทำผลงาน (นับเฉพาะบิลที่ไรเดอร์ส่งเสร็จ นับทันทีตั้งแต่จองอำเภอ คนที่ถือเขตอยู่แล้วไม่ต้องรอสมัครหรือสอบผ่าน) → ครบแล้วติ๊กผู้จัดการเขตให้ในตารางด้านบน ·
        คนที่เป็นผู้จัดการเขตอยู่แล้วและหนังสือที่ออกไปแล้วไม่ถูกถอด
    </div>

    <label class="flex items-center gap-2.5 min-h-[44px] cursor-pointer text-sm font-bold">
        <input type="hidden" name="enabled" value="0">
        <input class="w-[18px] h-[18px] flex-none" type="checkbox" name="enabled" value="1" x-model="on" @checked($zoneRules['enabled']) autocomplete="off">
        ใช้เกณฑ์นี้
    </label>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mt-2 max-w-[820px]">
        <label class="block text-xs font-bold">บิลขั้นต่ำ (0 = ไม่ต้องมี)
            <input class="tr-input w-full min-h-[44px] mt-1" type="number" name="min_bills" min="0" max="100000" step="1" inputmode="numeric" required value="{{ $zoneRules['min_bills'] }}">
        </label>
        <label class="block text-xs font-bold">ต้องผ่านก่อนวันที่ (เว้นว่าง = ไม่กำหนด)
            <input class="tr-input w-full min-h-[44px] mt-1" type="date" name="deadline" value="{{ $zoneRules['deadline'] }}">
        </label>
        <label class="block text-xs font-bold">ถ้าไม่มีวันกำหนด ให้เวลา (วัน)
            <input class="tr-input w-full min-h-[44px] mt-1" type="number" name="trial_days" min="1" max="3650" step="1" inputmode="numeric" required value="{{ $zoneRules['trial_days'] }}">
        </label>
    </div>
    <p class="text-xs text-tr-muted mt-1 max-w-[820px] leading-relaxed">
        เมื่อถึงวันกำหนด ระบบปล่อยเขตและหมุดออฟฟิศคืนเองจากทุกคนที่ถือเขตแต่ยังไม่ผ่านและยังไม่ได้รับอนุมัติ รวมคนที่จองไว้ก่อนมีเกณฑ์นี้ · คนที่ยกเลิกเขตเองหรือถูกปลดเขต (โดยระบบหรือแอดมิน) จองอำเภอเดิมซ้ำไม่ได้ {{ \App\Services\ZoneMapService::REBOOK_HOURS }} ชั่วโมง คนอื่นจองได้ทันที · เลื่อนวันกำหนดมีผลกับคนที่จับเวลาอยู่ด้วย ·
        พ้นวันกำหนดแล้ว คนที่เริ่มใหม่ได้เวลาตามจำนวนวัน นับจากวันที่จองเขตแรกหลังสอบผ่าน · หลังวันกำหนด ถ้าเอาใครออกจากรายชื่อผู้จัดการเขต เขตของคนนั้นที่จองก่อนวันกำหนดจะถูกปล่อยด้วย
    </p>

    <label class="flex items-center gap-2.5 min-h-[44px] cursor-pointer text-sm font-bold mt-2">
        <input type="hidden" name="reminders" value="0">
        <input class="w-[18px] h-[18px] flex-none" type="checkbox" name="reminders" value="1" @checked($zoneRules['reminders']) autocomplete="off">
        เตือนผู้ถือเขตก่อนหมดเวลา
    </label>
    <p class="text-xs text-tr-muted max-w-[820px] leading-relaxed">
        ส่งในเว็บและแอปเมื่อเหลือ 30, 14, 7, 3 และ 1 วัน บอกว่าแต่ละคนขาดอะไร คนละไม่เกิน 1 ครั้งต่อรอบเตือน · ไม่ส่งทาง LINE · เปิดแล้วเริ่มส่งภายใน 1 ชั่วโมง ช่วง 9:00 ถึง 20:00 น. ·
        เมื่อมีคนผ่านครบทุกข้อ ระบบแจ้งแอดมินเสมอแม้ปิดสวิตช์นี้
    </p>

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

@if($zoneRules['enabled'] && $zoneRules['candidates'] !== [])
    @php($statusText = ['studying' => 'กำลังเรียนและสอบ', 'booking' => 'สอบผ่านครบ รอจองเขต', 'trial' => 'กำลังทำผลงาน', 'expired' => 'หมดเวลา', 'passed' => 'ครบ รออนุมัติ'])
    <div class="tr-card p-5 scroll-mt-24" id="zone-candidates">
        <div class="text-base font-semibold mb-1"><i class="fas fa-user-graduate text-tr-gold-ink"></i> คนที่เข้ารับการสอบเป็นผู้จัดการเขต</div>
        <div class="text-xs text-tr-muted mb-3">คนที่ขึ้นว่า "ครบ รออนุมัติ" เพิ่มไอดีในตารางด้านบนแล้วติ๊กผู้จัดการเขตได้เลย · แสดง 100 คนล่าสุด</div>
        <ul class="flex flex-col gap-2">
            @foreach($zoneRules['candidates'] as $c)
                <li class="p-3 rounded-xl bg-tr-raised text-sm">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-bold break-words min-w-0">#{{ $c['id'] }} {{ $c['name'] }}</span>
                        <span class="tr-pill {{ $c['passed'] ? 'is-success' : ($c['status'] === 'expired' ? 'is-warning' : '') }}">{{ $statusText[$c['status']] ?? '' }}</span>
                    </div>
                    <div class="text-xs text-tr-muted mt-1">
                        เรียนจบ {{ $c['learned'] }}/{{ count($c['courses']) }} · สอบผ่าน {{ $c['examined'] }}/{{ count($c['courses']) }} · บิล {{ number_format($c['bills']) }}/{{ number_format($c['min_bills']) }}{{ $c['ends_at'] ? ' · ครบกำหนด '.$c['ends_at']->format('d/m/').($c['ends_at']->year + 543).$c['ends_at']->format(' H:i') : '' }}
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
@endif
