{{--
    เขตที่คนยังไม่ได้รับอนุมัติถืออยู่ — แอดมินย้ายให้คนที่อนุมัติแล้ว หรือปล่อยให้ว่าง (2026-12-23)
    ใช้ภายใน x-data="gpSplitForm()" แต่อยู่นอกฟอร์มตั้งค่า (HTML ซ้อนฟอร์มไม่ได้)

    ส่งรหัสอำเภอที่ติ๊กไปตรง ๆ → หน้าที่เปิดค้างไว้ไม่ไปโดนเขตที่เพิ่งจองเพิ่ม · ยืนยันก่อนส่งด้วย data-confirm ที่ปุ่ม

    ตัวแปร: $unapprovedZones [{user_id, name, count, areas: [{code, label}]}] · $zoneRecipients (id, name)
--}}
<div class="tr-card p-5 scroll-mt-24" id="zone-claims">
    <div class="text-base font-semibold mb-1"><i class="fas fa-user-clock text-tr-warning"></i> เขตที่คนยังไม่ได้รับอนุมัติถืออยู่ ({{ number_format(array_sum(array_column($unapprovedZones, 'count'))) }} อำเภอ · {{ count($unapprovedZones) }} คน)</div>
    <div class="text-xs text-tr-muted mb-3 max-w-[820px] leading-relaxed">
        ส่วนแบ่งกองคีย์แมนของเขตพวกนี้เข้ากระเป๋ากลาง และคนที่อนุมัติแล้วจองทับไม่ได้ตอนเปิดให้ทุกคนจอง ·
        ถ้าคนนี้ดูแลเขตจริง ให้ติ๊ก "คีย์แมน GP" หรือ "ผู้จัดการเขต" ในตารางด้านบน ไม่ต้องย้าย ·
        ย้ายแล้วมีผลกับออเดอร์ที่สั่งหลังจากนี้
    </div>
    <div class="mb-3 text-xs font-bold text-tr-warning" x-show="anyDirty()" x-cloak>
        <i class="fas fa-circle-exclamation"></i> ตารางด้านบนมีการแก้ที่ยังไม่บันทึก — กดบันทึกก่อน แล้วค่อยย้ายหรือปล่อยเขต
    </div>

    <div class="flex flex-col gap-3">
        @foreach($unapprovedZones as $holder)
            <form class="p-3 rounded-xl bg-tr-raised" method="POST" action="{{ route('admin.pricing.gp-split.zones') }}"
                  data-holder="#{{ $holder['user_id'] }} {{ $holder['name'] }}"
                  x-data="{
                      n: {{ $holder['count'] }}, to: '',
                      count() { this.n = this.$root.querySelectorAll('input[name=\'codes[]\']:checked').length; },
                      pick(on) { this.$root.querySelectorAll('input[name=\'codes[]\']').forEach(c => { c.checked = on; }); this.count(); },
                  }">
                @csrf
                <input type="hidden" name="from_user_id" value="{{ $holder['user_id'] }}">
                <div class="flex flex-wrap items-center gap-2 mb-1">
                    <span class="font-bold text-sm break-words min-w-0">#{{ $holder['user_id'] }} {{ $holder['name'] }}</span>
                    <span class="tr-pill is-warning">ถืออยู่ {{ number_format($holder['count']) }} อำเภอ</span>
                </div>

                <details>
                    <summary class="flex items-center gap-2 min-h-[44px] cursor-pointer text-sm">
                        <i class="fas fa-list-check text-tr-gold-ink"></i> เลือกอำเภอ (เลือกอยู่ <b x-text="n">{{ $holder['count'] }}</b>)
                    </summary>
                    <div class="flex flex-wrap gap-2 mb-1">
                        <button type="button" class="tr-btn tr-btn-sm min-h-[44px]" @click="pick(true)">เลือกทั้งหมด</button>
                        <button type="button" class="tr-btn tr-btn-sm min-h-[44px]" @click="pick(false)">ไม่เลือกเลย</button>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-4 max-h-[300px] overflow-y-auto">
                        @foreach($holder['areas'] as $area)
                            <label class="flex items-center gap-2.5 min-h-[44px] cursor-pointer text-sm">
                                <input class="w-[18px] h-[18px] flex-none" type="checkbox" name="codes[]" value="{{ $area['code'] }}" checked autocomplete="off" @change="count()">
                                <span class="min-w-0 break-words">{{ $area['label'] }}</span>
                            </label>
                        @endforeach
                    </div>
                </details>

                <div class="flex flex-wrap items-end gap-2.5 mt-2">
                    <label class="flex-1 min-w-[220px] text-xs font-bold">ย้ายให้
                        <select class="tr-input w-full min-h-[44px] mt-1" name="to_user_id" required autocomplete="off"
                                @change="to = $event.target.value ? $event.target.selectedOptions[0].text : ''">
                            <option value="">{{ $zoneRecipients->isEmpty() ? 'ยังไม่มีคนที่อนุมัติแล้ว' : 'เลือกคนที่อนุมัติแล้ว' }}</option>
                            @foreach($zoneRecipients as $person)
                                <option value="{{ $person->id }}">#{{ $person->id }} {{ $person->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" name="mode" value="transfer" class="tr-btn tr-btn-primary min-h-[44px]" :disabled="n === 0 || anyDirty()"
                            data-confirm-title="ย้ายเขต" data-confirm-ok="ย้ายเขต"
                            data-confirm="ย้ายเขตที่เลือกของ #{{ $holder['user_id'] }} {{ $holder['name'] }} ให้คนที่เลือก?"
                            :data-confirm="'ย้าย ' + n + ' อำเภอ จาก ' + $root.dataset.holder + '\nให้ ' + to + '?\n\nออเดอร์ที่สั่งหลังจากนี้ ส่วนแบ่งกองคีย์แมนเป็นของคนใหม่'">
                        <i class="fas fa-right-left" aria-hidden="true"></i> ย้ายเขต
                    </button>
                    {{-- formnovalidate: ปล่อยเขตไม่ต้องเลือกคนรับ --}}
                    <button type="submit" name="mode" value="release" formnovalidate class="tr-btn min-h-[44px] text-tr-danger" :disabled="n === 0 || anyDirty()"
                            data-confirm-title="ปล่อยเขต" data-confirm-ok="ปล่อยเขต" data-confirm-tone="danger"
                            data-confirm="ปล่อยเขตที่เลือกของ #{{ $holder['user_id'] }} {{ $holder['name'] }} ให้ว่าง?"
                            :data-confirm="'ปล่อย ' + n + ' อำเภอของ ' + $root.dataset.holder + ' ให้ว่าง?\n\nคนนี้จะเสียเขตที่จองไว้ และคนอื่นจองต่อได้ทันที'">
                        <i class="fas fa-link-slash" aria-hidden="true"></i> ปล่อยเขต
                    </button>
                </div>
            </form>
        @endforeach
    </div>
</div>
