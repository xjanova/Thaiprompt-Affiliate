{{--
    ตารางบทบาท "ใครเป็นใคร · ได้อะไร" ของหน้าแบ่งค่า GP — ใช้ภายใน x-data="gpSplitForm()"
    (เจ้าของสั่ง 2026-12-20: "คงแบบแยกแต่เห็นชัดเจนที่หลังบ้าน ว่าใครเป็นใครใครได้ เป็นตารางแก้ไขชัดเจนกว่าเดิม")

    1 คน = 1 แถว · ติ๊กบทบาทแยกกัน: CEO (1 คน) / คีย์แมน GP / ผู้จัดการเขต (สองอย่างหลังได้ % คีย์แมนเฉพาะออเดอร์ในเขตที่ดูแล)
    รายชื่อยังเก็บในค่าตั้งเดิม 3 ตัวแยกกัน — ฟอร์มส่งผ่าน hidden input ceo_user_id / keymen_user_ids / zone_manager_user_ids เหมือนเดิม
    แก้ในตารางยังไม่มีผลจนกดบันทึก · เอาสิทธิ์ที่บันทึกไว้ออก (ติ๊กออก/ลบแถว) ต้องยืนยันก่อน

    ตัวแปร: $roleRows (Admin\GpSplitSettingsController::index) · $zoneOpenToAll · $shopsWithoutZone · $unapprovedZones
--}}
@push('styles')
<style>
    /* ตารางบทบาท: กล่องกว้าง = ตาราง 6 คอลัมน์ · กล่องแคบ (มือถือ/แท็บเล็ต/เมนูข้างเปิด) = การ์ดต่อคน ปุ่มบทบาทเรียงแถวเดียว
       ใช้ container query (ความกว้างของกล่องตาราง ไม่ใช่ของจอ) เพราะเมนูข้างกินที่ไปแล้ว */
    .gpr-table { container-type:inline-size; }
    .gpr-head, .gpr-row { display:grid; grid-template-columns:minmax(0,2.1fr) repeat(3, 124px) minmax(0,2.4fr) 48px; gap:10px; align-items:center; }
    .gpr-head { font-size:11.5px; font-weight:700; color:var(--ink2); padding:0 12px 4px; }
    .gpr-row { padding:10px 12px; border-radius:14px; background:var(--tr-raised); border:1px solid var(--tr-line); }
    .gpr-role { display:flex; align-items:center; justify-content:center; gap:6px; min-height:44px; padding:0 8px; border-radius:11px; cursor:pointer; font-size:12px; font-weight:700; color:var(--ink2); background:var(--tr-surface); border:1px solid var(--tr-border); user-select:none; }
    .gpr-role.is-on { color:#10223F; background:var(--tr-gold); border-color:var(--tr-gold-line); }
    .gpr-role input { width:18px; height:18px; margin:0; accent-color:var(--accent2); }
    @container (max-width: 879px) {
        .gpr-head { display:none; }
        .gpr-row { grid-template-columns:repeat(3, minmax(0,1fr)); position:relative; }
        .gpr-user { grid-column:1 / -1; padding-right:52px; }
        .gpr-del { position:absolute; top:8px; right:10px; }
        .gpr-gets { grid-column:1 / -1; }
    }
    /* มือถือจอแคบ: ช่องติ๊กอยู่บน ชื่อบทบาทอยู่ล่าง (ชื่อไม่ถูกบีบจนขาดบรรทัด) */
    @container (max-width: 420px) {
        .gpr-role { flex-direction:column; gap:2px; min-height:52px; padding:6px 4px; font-size:11.5px; text-align:center; line-height:1.2; }
    }
</style>
@endpush

<div class="tr-card p-5">
    <div class="text-base font-semibold mb-1"><i class="fas fa-users-gear text-tr-gold-ink"></i> ใครเป็นใคร · ได้อะไร</div>
    <div class="text-xs text-tr-muted mb-3.5 max-w-[820px]">
        1 คน = 1 แถว · ติ๊กบทบาทได้หลายอย่างในคนเดียว ·
        <b>CEO</b> ได้ % CEO ของยอดที่นำมาแบ่ง (1 คน) ·
        <b>คีย์แมน GP</b> และ <b>ผู้จัดการเขต</b> ได้ % คีย์แมน เฉพาะออเดอร์ของร้านและงานที่ไรเดอร์ไปรับของในอำเภอที่ตัวเองจองไว้ ·
        ทั้งสองบทบาทจองอำเภอ/ปักหมุดออฟฟิศได้เสมอ · ออกหนังสือแต่งตั้งได้เฉพาะ<b>ผู้จัดการเขต</b>
        · แก้ในตารางแล้วต้องกด "บันทึก" ด้านล่างจึงมีผล
    </div>

    {{-- กติกากองคีย์แมน (เจ้าของสั่ง 2026-12-23) --}}
    <div class="py-3 px-3.5 rounded-xl mb-3.5 text-sm" style="box-shadow:var(--inset-sm)">
        <div class="font-bold mb-1"><i class="fas fa-map-pin text-tr-gold-ink"></i> ส่วนแบ่งกองคีย์แมนจ่ายตามเขตของร้าน</div>
        <ul class="list-disc pl-5 text-xs text-tr-muted leading-relaxed">
            <li>ออเดอร์เกิดที่ร้านในอำเภอไหน ผู้ดูแลอำเภอนั้นได้ทั้งก้อนคนเดียว ออเดอร์ในเขตมากได้มาก ไม่หารจำนวนคีย์แมน (<a class="tr-link" href="{{ route('admin.pricing.gp-split.zone-totals') }}">ดูยอดรายอำเภอ</a>)</li>
            <li>นับคนที่ดูแลเขตอยู่ในวันที่ลูกค้าสั่งซื้อ คนที่มาจองทีหลังไม่ได้เงินของออเดอร์ก่อนหน้า</li>
            <li>ต้องติ๊ก "คีย์แมน GP" หรือ "ผู้จัดการเขต" ให้ก่อน การจองเขตเองอย่างเดียวไม่ได้เงิน และเริ่มนับออเดอร์ตั้งแต่วันที่ติ๊กให้ ไม่ย้อนหลัง</li>
            <li>ติ๊ก "ผู้จัดการเขต" ให้คนใหม่ได้เมื่อผ่าน<a class="tr-link" href="#zone-rules">เกณฑ์คุณสมบัติ</a> คนที่ติ๊กไว้ก่อนแล้วไม่ถูกถอด</li>
            <li>เขตของร้านนับตอนลูกค้าสั่งซื้อ ร้านแก้ที่อยู่ทีหลังไม่เปลี่ยนคนรับเงิน</li>
            <li>เขตที่ไม่มีผู้ดูแล ยังไม่อนุมัติ หรือร้านที่ไม่รู้เขต ส่วนนี้เข้ากระเป๋ากลาง</li>
        </ul>
        @if($shopsWithoutZone === null)
            <div class="mt-2.5 text-xs"><b class="text-tr-warning"><i class="fas fa-triangle-exclamation"></i> อ่านไฟล์แผนที่อำเภอไม่ได้</b> <span class="text-tr-muted">การแบ่งเงินของออเดอร์ที่ต้องหาเขตจะรอไว้ก่อนจนกว่าไฟล์จะกลับมา ไม่เข้ากระเป๋ากลาง</span></div>
        @elseif($shopsWithoutZone !== [])
            <div class="mt-2.5 text-xs">
                <b class="text-tr-warning"><i class="fas fa-triangle-exclamation"></i> ร้านที่ยังไม่รู้เขต{{ count($shopsWithoutZone) >= 20 ? ' (แสดง 20 ร้านแรก)' : '' }}:</b>
                <ul class="list-disc pl-5 mt-1 leading-relaxed">
                    @foreach($shopsWithoutZone as $shop)
                        <li><b>{{ $shop['type'] === 'food' ? 'ร้านอาหาร' : 'ร้านค้า' }} #{{ $shop['id'] }} {{ $shop['name'] }}</b> <span class="text-tr-muted">{{ $shop['reason'] }}</span></li>
                    @endforeach
                </ul>
                <div class="text-tr-muted mt-1">ร้านแก้ได้เองที่ตั้งค่าร้าน — แก้แล้วมีผลกับออเดอร์ใหม่</div>
            </div>
        @endif
        @if($unapprovedZones !== [])
            <div class="mt-2.5 text-xs">
                <b class="text-tr-warning"><i class="fas fa-triangle-exclamation"></i> มี {{ number_format(array_sum(array_column($unapprovedZones, 'count'))) }} อำเภอที่คนยังไม่ได้รับอนุมัติถืออยู่</b>
                <a class="inline-flex items-center min-h-[44px] underline text-tr-gold-ink font-bold" href="#zone-claims">ย้ายหรือปล่อยเขต</a>
            </div>
        @endif
    </div>

    {{-- สวิตช์เปิดให้ทุกคนจองเขต (2026-12-19) — แสดงสถานะตอนนี้ให้เห็นชัด --}}
    <div class="py-3 px-3.5 rounded-xl mb-3.5" style="box-shadow:var(--inset-sm)">
        <div class="flex flex-wrap items-center gap-2.5">
            <span class="font-bold text-sm"><i class="fas fa-map-location-dot text-tr-gold-ink"></i> การจองเขตบนแผนที่ ตอนนี้:</span>
            <span class="tr-pill" :class="zoneOpenSaved ? 'is-warning' : ''" x-text="zoneOpenSaved ? 'เปิดให้สมาชิกทุกคน' : 'เฉพาะคีย์แมนและผู้จัดการเขตในตาราง'">{{ $zoneOpenToAll ? 'เปิดให้สมาชิกทุกคน' : 'เฉพาะคีย์แมนและผู้จัดการเขตในตาราง' }}</span>
            <span x-show="zoneOpen !== zoneOpenSaved" x-cloak class="tr-pill text-tr-warning">ยังไม่บันทึก</span>
        </div>
        <label class="inline-flex items-center gap-2.5 min-h-[44px] cursor-pointer mt-1">
            <input type="hidden" name="zone_open_to_all" value="0">
            <input class="w-[18px] h-[18px]" type="checkbox" name="zone_open_to_all" value="1" x-model="zoneOpen" @checked($zoneOpenToAll)>
            <span class="font-bold">เปิดให้สมาชิกทุกคนจองเขตได้</span>
        </label>
        @if(\App\Services\ZoneManagerQualification::enabled())
            <div class="text-xs text-tr-warning font-bold leading-relaxed">
                ตอนนี้ใช้<a class="tr-link" href="#zone-rules">เกณฑ์คุณสมบัติ</a>อยู่ คนใหม่จองเขตได้เมื่อกดเข้ารับการสอบและสอบผ่านครบ สวิตช์นี้จึงเหลือผลอย่างเดียว: ติ๊กไว้ = เขตที่คนยังไม่สอบเคยจองไว้ยังแสดงบนแผนที่และไม่ถูกจองทับ
            </div>
        @endif
        <div class="text-xs text-tr-muted">
            {{ \App\Services\ZoneManagerQualification::enabled() ? 'เมื่อปิดเกณฑ์คุณสมบัติ: ' : '' }}ติ๊กไว้ = ทุกคนสมัครผู้จัดการเขต จองอำเภอ และปักหมุดออฟฟิศได้ · ไม่ติ๊ก = เฉพาะคนที่ติ๊ก "คีย์แมน GP" หรือ "ผู้จัดการเขต" ในตาราง (คนอื่นเห็นแค่รายละเอียดและแชทติดต่อ) · หนังสือแต่งตั้งออกได้เฉพาะคนที่ติ๊ก "ผู้จัดการเขต" เสมอ
        </div>
    </div>

    {{-- ค่าที่ส่งไปบันทึก (รายชื่อแยก 3 ชุดเหมือนเดิม) — ค่าใน value= ใช้ตอน JS ไม่ทำงาน --}}
    <input type="hidden" name="ceo_user_id" value="{{ collect($roleRows)->firstWhere('roles.ceo', true)['id'] ?? '' }}" :value="idsText('ceo')">
    <input type="hidden" name="keymen_user_ids" value="{{ collect($roleRows)->where('roles.keyman', true)->pluck('id')->implode(', ') }}" :value="idsText('keyman')">
    <input type="hidden" name="zone_manager_user_ids" value="{{ collect($roleRows)->where('roles.zone', true)->pluck('id')->implode(', ') }}" :value="idsText('zone')">

    {{-- สรุปสั้น --}}
    <div class="flex flex-wrap gap-2 mb-3 text-xs">
        <span class="tr-pill"><span x-text="ceoRow() ? 'CEO: #' + ceoRow().id + ' ' + (ceoRow().name || '') : 'ยังไม่มี CEO — ส่วน CEO เข้ากระเป๋ากลาง'"></span></span>
        <span class="tr-pill"><span x-text="areaHolders() ? 'มีเขตและอนุมัติแล้ว ' + areaHolders() + ' คน · ได้ ' + fmt(parts.keymen_percent) + '% ของยอดที่นำมาแบ่งในเขตตัวเอง' : 'ยังไม่มีผู้ดูแลเขตที่อนุมัติ — ส่วนคีย์แมนเข้ากระเป๋ากลาง'"></span></span>
        <span class="tr-pill"><span x-text="'ผู้จัดการเขต ' + countRole('zone') + ' คน'"></span></span>
    </div>

    @foreach(['ceo_user_id', 'keymen_user_ids', 'zone_manager_user_ids'] as $field)
        @error($field)
            <div class="text-xs text-tr-danger mb-2"><i class="fas fa-triangle-exclamation"></i> {{ $message }}</div>
        @enderror
    @endforeach

    {{-- ค้นหาเพื่อเพิ่มแถว (Enter = ค้นทันที ไม่ส่งฟอร์ม · Esc = ปิดรายการ) --}}
    <div class="mb-3 max-w-[560px]" @click.outside="search.add.close()">
        <label class="block text-xs font-bold mb-1.5" for="gs-add-q">เพิ่มคนเข้าตาราง</label>
        <input id="gs-add-q" type="search" class="tr-input w-full min-h-[44px]" autocomplete="off" enterkeyhint="search" maxlength="100"
               x-model="search.add.q"
               @input="search.add.onInput()"
               @keydown.enter.prevent="search.add.run()"
               @keydown.escape="search.add.close()"
               @focus="search.add.reopen()"
               placeholder="ค้นหาชื่อ อีเมล เบอร์โทร รหัสสมาชิก หรือไอดี (อย่างน้อย 2 ตัวอักษร)"
              >
        <div class="mt-1.5" x-show="search.add.open" x-cloak>
            <div class="max-h-[300px] overflow-y-auto p-1.5 rounded-xl flex flex-col gap-1.5" style="overscroll-behavior:contain; box-shadow:var(--inset-sm)">
                <div class="py-2.5 px-3 text-xs text-tr-muted" x-show="search.add.q.trim().length < 2">พิมพ์อย่างน้อย 2 ตัวอักษร</div>
                <div class="py-2.5 px-3 text-xs text-tr-muted" x-show="search.add.loading"><i class="fas fa-spinner fa-spin"></i> กำลังค้นหา…</div>
                <div class="py-2.5 px-3 text-xs text-tr-danger" x-show="!search.add.loading && search.add.error" x-text="search.add.error"></div>
                <div class="py-2.5 px-3 text-xs text-tr-muted" x-show="!search.add.loading && !search.add.error && search.add.searchedQ !== null && search.add.results.length === 0"
                    >ไม่พบผู้ใช้ที่ตรงกับคำค้น</div>
                <template x-for="u in search.add.results" :key="u.id">
                    <button class="w-full min-h-[44px] flex items-center justify-between gap-2.5 text-left py-2 px-3 border-0 rounded-xl bg-tr-surface text-tr-ink cursor-pointer" type="button" @click="addRow(u)"
                            style="box-shadow:var(--raise); font-family:inherit">
                        <span class="min-w-0" style="overflow-wrap:anywhere">
                            <span class="font-bold text-sm" x-text="'#' + u.id + ' ' + (u.name || '-')"></span>
                            <span class="text-xs font-bold text-tr-danger" x-show="u.blocked">· ถูกระงับ</span>
                            <br x-show="userSub(u, true)">
                            <span class="text-xs text-tr-muted" x-show="userSub(u, true)" x-text="userSub(u, true)"></span>
                        </span>
                        <span class="flex-none flex flex-col items-end gap-1">
                            <span class="tr-pill" x-show="u.member_type" x-text="typeLabel(u.member_type)"></span>
                            <span class="tr-pill is-warning" x-show="findRow(u.id)">อยู่ในตารางแล้ว</span>
                        </span>
                    </button>
                </template>
            </div>
        </div>
        <div class="mt-1.5 text-xs text-tr-gold-ink font-bold" x-show="notice" x-cloak x-text="notice"></div>
    </div>

    <div class="mb-2.5 text-xs font-bold text-tr-warning" x-show="anyDirty()" x-cloak>
        <i class="fas fa-circle-exclamation"></i> มีการแก้ในตารางที่ยังไม่บันทึก — กด "บันทึก" ด้านล่างเพื่อให้มีผล
    </div>

    {{-- ตาราง --}}
    <div class="gpr-table flex flex-col gap-2" role="table" aria-label="ตารางบทบาทและสิทธิ์">
        <div class="gpr-head" role="row">
            <span role="columnheader">ผู้ใช้</span>
            <span class="text-center" role="columnheader">CEO</span>
            <span class="text-center" role="columnheader">คีย์แมน GP</span>
            <span class="text-center" role="columnheader">ผู้จัดการเขต</span>
            <span role="columnheader">ได้อะไรตอนนี้</span>
            <span class="text-center" role="columnheader">ลบ</span>
        </div>

        <div class="p-4 text-center text-sm text-tr-muted rounded-xl" x-show="rows.length === 0" x-cloak style="box-shadow:var(--inset-sm)">
            ยังไม่มีใครในตาราง — ค้นหาด้านบนเพื่อเพิ่มคน
        </div>

        <template x-for="r in rows" :key="r.id">
            <div class="gpr-row" role="row" :style="r.flash ? 'outline:2px solid var(--accent2); outline-offset:2px;' : ''">
                {{-- ผู้ใช้ --}}
                <div class="gpr-user flex items-center gap-2.5 min-w-0" role="cell">
                    <template x-if="r.avatar">
                        <img class="w-10 h-10 flex-none rounded-full object-cover" :src="r.avatar" alt="" loading="lazy" referrerpolicy="no-referrer" style="box-shadow:var(--raise)">
                    </template>
                    <template x-if="!r.avatar">
                        <span class="w-10 h-10 flex-none rounded-full grid font-bold bg-tr-gold" aria-hidden="true" style="place-items:center; color:#10223F" x-text="initial(r)"></span>
                    </template>
                    <span class="min-w-0 leading-snug" style="overflow-wrap:anywhere">
                        <span class="font-bold text-sm" x-text="'#' + r.id + ' ' + (r.found === false ? 'ไม่พบผู้ใช้' : (r.name || '-'))"></span>
                        <span class="text-xs font-bold text-tr-danger" x-show="r.blocked">(ถูกระงับ)</span>
                        <span x-show="isDirty(r)" class="tr-pill text-xs text-tr-warning">ยังไม่บันทึก</span>
                        <br>
                        <span class="text-xs text-tr-muted" x-text="userSub(r, true) || (r.found === false ? 'ลบแถวนี้ก่อนบันทึก' : '')"></span>
                    </span>
                </div>

                {{-- บทบาท 3 ช่อง --}}
                <template x-for="role in ['ceo', 'keyman', 'zone']" :key="role">
                    <label class="gpr-role" role="cell" :class="r.roles[role] ? 'is-on' : ''" :title="roleLabel(role)">
                        <input type="checkbox" :checked="r.roles[role]" @click="toggleRole(r, role, $event)" :aria-label="roleLabel(role) + ' — #' + r.id">
                        <span x-text="roleLabel(role)"></span>
                    </label>
                </template>

                {{-- ได้อะไร --}}
                <div class="gpr-gets flex flex-col gap-0.5 text-xs min-w-0" role="cell">
                    <template x-for="(g, i) in gets(r)" :key="i">
                        <span :style="'color:' + ({ok:'var(--tr-success)', warn:'var(--tr-warning)', bad:'var(--tr-danger)'}[g.tone] || 'var(--ink)')">
                            <i class="fas w-4 text-center" :class="g.icon"></i> <span x-text="g.text"></span>
                        </span>
                    </template>
                </div>

                {{-- ลบแถว --}}
                <div class="gpr-del flex justify-center" role="cell">
                    <button type="button" class="tr-btn tr-btn-sm min-w-[44px] min-h-[44px] text-tr-danger" @click="removeRow(r)" :aria-label="'ลบแถว #' + r.id" title="ลบแถว"
                           ><i class="fas fa-trash-can"></i></button>
                </div>
            </div>
        </template>
    </div>
</div>
