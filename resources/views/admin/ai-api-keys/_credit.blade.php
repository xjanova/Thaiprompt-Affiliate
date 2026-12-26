{{-- 💳 เครดิตคงเหลือของคีย์เดียว — ต้องอยู่ใน x-data ที่ spread aiKeyCredits() (_credit-script) · รับ $key จาก getKeysWithStats() --}}
@if($key['credit']['supported'])
    <div class="text-sm" x-data="{ id: {{ $key['id'] }}, get c() { return credits[this.id] } }">
        <div class="flex items-center gap-2 justify-end md:justify-start">
            <span class="tr-num font-semibold" :class="'text-tr-' + c.tone" x-text="c.text || (c.checked ? 'ไม่ทราบยอด' : 'ยังไม่ได้เช็ค')">{{ $key['credit']['text'] ?? 'ยังไม่ได้เช็ค' }}</span>
            <button type="button" class="tr-btn tr-btn-sm tr-btn-ghost" title="เช็คเครดิตใหม่ (ไม่เสียเครดิต)" aria-label="เช็คเครดิตใหม่" @click="checkCredit(id, true)" :disabled="!!creditBusy[id]">
                <i class="fas fa-rotate" :class="{ 'fa-spin': creditBusy[id] }" aria-hidden="true"></i>
            </button>
        </div>
        <div x-show="c.percent !== null" class="border border-tr-border bg-tr-sunken w-full h-1.5 rounded-full mt-1 overflow-hidden">
            <div class="h-full rounded-full" :style="`width:${c.percent}%; background:var(--tr-${c.tone})`"></div>
        </div>
        <div class="text-xs text-tr-muted mt-1" x-show="c.checked || c.reset">
            <span x-show="c.reset">รอบใหม่ <span x-text="c.reset"></span> · </span><span x-show="c.checked">เช็คเมื่อ <span x-text="c.checked"></span></span>
        </div>
        <div class="text-xs text-tr-danger mt-0.5" x-show="c.error" x-text="'เช็คไม่ได้: ' + c.error"></div>
        <div class="text-xs text-tr-muted mt-0.5" x-show="c.note && !c.error" x-text="c.note"></div>
    </div>
@else
    <span class="text-xs text-tr-muted" title="{{ $key['credit']['note'] }}">ค่ายนี้เช็คผ่าน API ไม่ได้</span>
@endif
