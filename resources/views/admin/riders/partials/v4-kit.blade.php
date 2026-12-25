{{--
 | ชุดเครื่องมือกลางของหน้า V4 ฝั่งแอดมิน (ไรเดอร์ / งานไรเดอร์ / ตลาดไทยพร้อม)
 |
 | - โทนสีสถานะ (--w-ok / --w-warn / --w-bad / --w-info / --w-violet) อิงพาเลตต์ toast ของ layout admin-v4
 |   ทุกสีมีค่าสำรองอยู่ใน var() เท่านั้น → Theme Studio ตั้ง --tp-ok ฯลฯ ทับได้ภายหลัง
 | - โมดัลยืนยันการกระทำ (ส่งฟอร์ม POST จริง + CSRF) เรียกได้จากทุกปุ่มด้วย
 |     $dispatch('w1-action', { url, title, message, reason: 'required'|'optional'|'none', confirm, tone, fields: {...}, checkbox: {...} })
 |   ปุ่มที่เรียกต้องอยู่ใต้ x-data สักตัว (หน้า V4 ครอบ root ด้วย x-data="{}" แล้ว)
 |
 | ใช้งาน: @include('admin.riders.partials.v4-kit') หนึ่งครั้งต่อหน้า (ภายใน section content)
--}}
@once
@push('styles')
<style>
    :root {
        --w-ok: var(--tr-success);
        --w-warn: var(--tr-warning);
        --w-bad: var(--tr-danger);
        --w-info: var(--tr-info);
        --w-violet: var(--tr-violet, var(--tr-info));
        --w-on: #fff;
    }
    .w1-row { transition: background .15s ease; }
    .w1-row:hover { background: color-mix(in srgb, var(--accent1) 7%, transparent); }
    .w1-link { color: var(--deep1); text-decoration: none; font-weight: 600; }
    .w1-link:hover { text-decoration: underline; }
</style>
@endpush

{{-- โมดัลยืนยันการกระทำ (component ลอยของตัวเอง — มี x-data ของตัวเอง) --}}
<div x-data="w1ActionModal()" x-show="open" x-cloak
     @w1-action.window="show($event.detail)"
     @keydown.escape.window="close()">
    <div class="fixed flex items-center justify-center p-4" style="inset:0; z-index:90; background:rgba(0,0,0,.52); -webkit-backdrop-filter:blur(2px); backdrop-filter:blur(2px)"
         @click.self="close()">
        <form method="POST" :action="url" class="tr-card w-full max-w-[480px] p-5 overflow-y-auto" style="max-height:calc(100vh - 32px)"
              @submit="if (submitting) { $event.preventDefault(); return; } submitting = true">
            @csrf
            <template x-for="(value, name) in fields" :key="name">
                <input type="hidden" :name="name" :value="value">
            </template>

            <div class="flex items-start gap-3 mb-3.5">
                <span class="grid shrink-0 place-items-center rounded-xl border border-tr-gold-line bg-tr-raised text-tr-gold-ink w-10 h-10 text-base"
                      :style="{ color: 'var(' + toneVar() + ')' }">
                    <i class="fas" :class="icon"></i>
                </span>
                <div class="flex-1 min-w-0">
                    <div class="font-semibold text-base" x-text="title"></div>
                    <p class="mt-1.5 text-sm text-tr-muted leading-relaxed whitespace-pre-line" x-text="message"></p>
                </div>
                <button type="button" class="tr-btn tr-btn-sm w-[34px] h-[34px]" @click="close()" title="ปิด">
                    <i class="fas fa-xmark"></i>
                </button>
            </div>

            <template x-if="reasonMode !== 'none'">
                <div class="mb-3.5">
                    <label class="block text-xs text-tr-muted font-semibold mb-1.5">
                        <span x-text="reasonLabel"></span>
                        <span x-show="reasonMode === 'required'" class="text-tr-danger">*</span>
                    </label>
                    <textarea name="reason" rows="3" class="tr-textarea resize-y"
                              x-model="reason"
                              :required="reasonMode === 'required'"
                              :minlength="reasonMode === 'required' ? 3 : null"
                              maxlength="500"
                              :placeholder="placeholder"></textarea>
                    <div class="text-xs text-tr-muted mt-1 text-right" x-text="reason.length + ' / 500'"></div>
                </div>
            </template>

            <template x-if="checkbox">
                <label class="flex items-start gap-2.5 py-2.5 px-3 rounded-xl mb-3.5 cursor-pointer text-sm border border-tr-line">
                    <input class="tr-check mt-0.5" type="checkbox" value="1" :name="checkbox.name" x-model="checkboxChecked">
                    <span>
                        <span class="font-semibold" x-text="checkbox.label"></span>
                        <span class="block text-tr-muted text-xs mt-0.5" x-show="checkbox.hint" x-text="checkbox.hint"></span>
                    </span>
                </label>
            </template>

            <div class="flex gap-2.5 flex-wrap">
                <button type="button" class="tr-btn flex-1 min-w-[120px]" @click="close()">ยกเลิก</button>
                <button type="submit" class="tr-btn flex-1 min-w-[120px] disabled:opacity-50 disabled:cursor-not-allowed"
                        :class="tone === 'bad' ? 'tr-btn-danger' : (tone === 'ok' ? 'tr-btn-success' : 'tr-btn-primary')"
                        :disabled="blocked()">
                    <i class="fas" :class="submitting ? 'fa-spinner fa-spin' : icon"></i>
                    <span x-text="submitting ? 'กำลังดำเนินการ...' : confirmLabel"></span>
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
    /* โมดัลยืนยันการกระทำของหน้าแอดมิน V4 — ส่งฟอร์มจริง (ไม่ใช้ AJAX) ผลลัพธ์กลับมาเป็น flash */
    function w1ActionModal() {
        return {
            open: false,
            submitting: false,
            url: '',
            title: '',
            message: '',
            icon: 'fa-circle-question',
            tone: 'info',
            confirmLabel: 'ยืนยัน',
            reasonMode: 'none',
            reasonLabel: 'เหตุผล',
            placeholder: '',
            reason: '',
            fields: {},
            checkbox: null,
            checkboxChecked: false,
            show(detail) {
                const d = detail || {};
                this.url = d.url || '';
                this.title = d.title || 'ยืนยันการทำรายการ';
                this.message = d.message || '';
                this.icon = d.icon || 'fa-circle-question';
                this.tone = d.tone || 'info';
                this.confirmLabel = d.confirm || 'ยืนยัน';
                this.reasonMode = d.reason || 'none';
                this.reasonLabel = d.reasonLabel || 'เหตุผล';
                this.placeholder = d.placeholder || 'ระบุเหตุผล (บันทึกในประวัติ)';
                this.reason = d.reasonValue || '';
                this.fields = d.fields || {};
                this.checkbox = d.checkbox || null;
                this.checkboxChecked = !!(d.checkbox && d.checkbox.checked);
                this.submitting = false;
                this.open = !!this.url;
            },
            close() {
                if (this.submitting) return;
                this.open = false;
            },
            blocked() {
                return this.submitting || (this.reasonMode === 'required' && this.reason.trim().length < 3);
            },
            toneVar() {
                const map = { ok: '--w-ok', warn: '--w-warn', bad: '--w-bad', info: '--w-info', violet: '--w-violet', gold: '--accent1' };
                return map[this.tone] || '--w-info';
            },
        };
    }
</script>
@endpush
@endonce
