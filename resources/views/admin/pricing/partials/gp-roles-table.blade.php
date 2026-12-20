{{--
    ตารางบทบาท "ใครเป็นใคร · ได้อะไร" ของหน้าแบ่งค่า GP — ใช้ภายใน x-data="gpSplitForm()"
    (เจ้าของสั่ง 2026-12-20: "คงแบบแยกแต่เห็นชัดเจนที่หลังบ้าน ว่าใครเป็นใครใครได้ เป็นตารางแก้ไขชัดเจนกว่าเดิม")

    1 คน = 1 แถว · ติ๊กบทบาทแยกกัน: CEO (1 คน) / คีย์แมน GP (แบ่ง % คีย์แมนเท่ากัน) / ผู้จัดการเขต (จองเขตได้ ไม่ได้ GP)
    รายชื่อยังเก็บในค่าตั้งเดิม 3 ตัวแยกกัน — ฟอร์มส่งผ่าน hidden input ceo_user_id / keymen_user_ids / zone_manager_user_ids เหมือนเดิม
    แก้ในตารางยังไม่มีผลจนกดบันทึก · เอาสิทธิ์ที่บันทึกไว้ออก (ติ๊กออก/ลบแถว) ต้องยืนยันก่อน

    ตัวแปร: $roleRows (Admin\GpSplitSettingsController::index) · $zoneOpenToAll
--}}
@push('styles')
<style>
    /* ตารางบทบาท: กล่องกว้าง = ตาราง 6 คอลัมน์ · กล่องแคบ (มือถือ/แท็บเล็ต/เมนูข้างเปิด) = การ์ดต่อคน ปุ่มบทบาทเรียงแถวเดียว
       ใช้ container query (ความกว้างของกล่องตาราง ไม่ใช่ของจอ) เพราะเมนูข้างกินที่ไปแล้ว */
    .gpr-table { container-type:inline-size; }
    .gpr-head, .gpr-row { display:grid; grid-template-columns:minmax(0,2.1fr) repeat(3, 124px) minmax(0,2.4fr) 48px; gap:10px; align-items:center; }
    .gpr-head { font-size:11.5px; font-weight:700; color:var(--ink2); padding:0 12px 4px; }
    .gpr-row { padding:10px 12px; border-radius:14px; background:var(--surf); box-shadow:var(--raise); }
    .gpr-role { display:flex; align-items:center; justify-content:center; gap:6px; min-height:44px; padding:0 8px; border-radius:11px; cursor:pointer; font-size:12px; font-weight:700; color:var(--ink2); box-shadow:var(--inset-sm); user-select:none; }
    .gpr-role.is-on { color:#fff; background:linear-gradient(135deg,var(--accent1),var(--accent2)); box-shadow:var(--raise); }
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

<div class="tp-card" style="padding:20px;">
    <div class="tp-section-h" style="margin-bottom:4px;"><i class="fas fa-users-gear" style="color:var(--accent2);"></i> ใครเป็นใคร · ได้อะไร</div>
    <div style="font-size:12px; color:var(--ink2); margin-bottom:14px; max-width:820px;">
        1 คน = 1 แถว · ติ๊กบทบาทได้หลายอย่างในคนเดียว ·
        <b>CEO</b> ได้ % CEO ของ GP (1 คน) ·
        <b>คีย์แมน GP</b> แบ่ง % คีย์แมนเท่ากันทุกคน ·
        <b>ผู้จัดการเขต</b> จองอำเภอ/ปักหมุดออฟฟิศบนแผนที่เขต และออกหนังสือแต่งตั้งได้ แต่ไม่ได้ส่วนแบ่ง GP
        · แก้ในตารางแล้วต้องกด "บันทึก" ด้านล่างจึงมีผล
    </div>

    {{-- สวิตช์เปิดให้ทุกคนจองเขต (2026-12-19) — แสดงสถานะตอนนี้ให้เห็นชัด --}}
    <div style="padding:12px 14px; border-radius:14px; box-shadow:var(--inset-sm); margin-bottom:14px;">
        <div style="display:flex; flex-wrap:wrap; align-items:center; gap:10px;">
            <span style="font-weight:800; font-size:13px;"><i class="fas fa-map-location-dot" style="color:var(--accent2);"></i> การจองเขตบนแผนที่ ตอนนี้:</span>
            <span class="tp-pill" :class="zoneOpenSaved ? 'tp-pill-gold' : 'tp-pill-soft'" x-text="zoneOpenSaved ? 'เปิดให้สมาชิกทุกคน' : 'เฉพาะผู้จัดการเขตในตาราง'">{{ $zoneOpenToAll ? 'เปิดให้สมาชิกทุกคน' : 'เฉพาะผู้จัดการเขตในตาราง' }}</span>
            <span x-show="zoneOpen !== zoneOpenSaved" x-cloak class="tp-pill tp-pill-soft" style="color:var(--tp-warn, #d99a2b);">ยังไม่บันทึก</span>
        </div>
        <label style="display:inline-flex; align-items:center; gap:10px; min-height:44px; cursor:pointer; margin-top:4px;">
            <input type="hidden" name="zone_open_to_all" value="0">
            <input type="checkbox" name="zone_open_to_all" value="1" x-model="zoneOpen" @checked($zoneOpenToAll) style="width:18px; height:18px;">
            <span style="font-weight:700;">เปิดให้สมาชิกทุกคนจองเขตได้</span>
        </label>
        <div style="font-size:11.5px; color:var(--ink2);">
            ติ๊กไว้ = ทุกคนสมัครผู้จัดการเขต จองอำเภอ และปักหมุดออฟฟิศได้ · ไม่ติ๊ก = เฉพาะคนที่ติ๊ก "ผู้จัดการเขต" ในตาราง (คนอื่นเห็นแค่รายละเอียดและแชทติดต่อ) · หนังสือแต่งตั้งออกได้เฉพาะคนที่ติ๊ก "ผู้จัดการเขต" เสมอ
        </div>
    </div>

    {{-- ค่าที่ส่งไปบันทึก (รายชื่อแยก 3 ชุดเหมือนเดิม) — ค่าใน value= ใช้ตอน JS ไม่ทำงาน --}}
    <input type="hidden" name="ceo_user_id" value="{{ collect($roleRows)->firstWhere('roles.ceo', true)['id'] ?? '' }}" :value="idsText('ceo')">
    <input type="hidden" name="keymen_user_ids" value="{{ collect($roleRows)->where('roles.keyman', true)->pluck('id')->implode(', ') }}" :value="idsText('keyman')">
    <input type="hidden" name="zone_manager_user_ids" value="{{ collect($roleRows)->where('roles.zone', true)->pluck('id')->implode(', ') }}" :value="idsText('zone')">

    {{-- สรุปสั้น --}}
    <div style="display:flex; flex-wrap:wrap; gap:8px; margin-bottom:12px; font-size:12px;">
        <span class="tp-pill tp-pill-soft"><span x-text="ceoRow() ? 'CEO: #' + ceoRow().id + ' ' + (ceoRow().name || '') : 'ยังไม่มี CEO — ส่วน CEO เข้ากระเป๋ากลาง'"></span></span>
        <span class="tp-pill tp-pill-soft"><span x-text="countRole('keyman') ? 'คีย์แมน GP ' + countRole('keyman') + ' คน · คนละ ' + fmt(perKeymanPercent()) + '%' : 'ยังไม่มีคีย์แมน — ส่วนคีย์แมนเข้ากระเป๋ากลาง'"></span></span>
        <span class="tp-pill tp-pill-soft"><span x-text="'ผู้จัดการเขต ' + countRole('zone') + ' คน'"></span></span>
    </div>

    @foreach(['ceo_user_id', 'keymen_user_ids', 'zone_manager_user_ids'] as $field)
        @error($field)
            <div style="font-size:12.5px; color:var(--tp-bad, #d9534f); margin-bottom:8px;"><i class="fas fa-triangle-exclamation"></i> {{ $message }}</div>
        @enderror
    @endforeach

    {{-- ค้นหาเพื่อเพิ่มแถว (Enter = ค้นทันที ไม่ส่งฟอร์ม · Esc = ปิดรายการ) --}}
    <div @click.outside="search.add.close()" style="margin-bottom:12px; max-width:560px;">
        <label for="gs-add-q" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">เพิ่มคนเข้าตาราง</label>
        <input id="gs-add-q" type="search" class="tp-input" autocomplete="off" enterkeyhint="search" maxlength="100"
               x-model="search.add.q"
               @input="search.add.onInput()"
               @keydown.enter.prevent="search.add.run()"
               @keydown.escape="search.add.close()"
               @focus="search.add.reopen()"
               placeholder="ค้นหาชื่อ อีเมล เบอร์โทร รหัสสมาชิก หรือไอดี (อย่างน้อย 2 ตัวอักษร)"
               style="width:100%; min-height:44px;">
        <div x-show="search.add.open" x-cloak style="margin-top:6px;">
            <div style="max-height:300px; overflow-y:auto; overscroll-behavior:contain; padding:6px; border-radius:13px; box-shadow:var(--inset-sm); display:flex; flex-direction:column; gap:6px;">
                <div x-show="search.add.q.trim().length < 2" style="padding:10px 12px; font-size:12.5px; color:var(--ink2);">พิมพ์อย่างน้อย 2 ตัวอักษร</div>
                <div x-show="search.add.loading" style="padding:10px 12px; font-size:12.5px; color:var(--ink2);"><i class="fas fa-spinner fa-spin"></i> กำลังค้นหา…</div>
                <div x-show="!search.add.loading && search.add.error" style="padding:10px 12px; font-size:12.5px; color:var(--tp-bad, #d9534f);" x-text="search.add.error"></div>
                <div x-show="!search.add.loading && !search.add.error && search.add.searchedQ !== null && search.add.results.length === 0"
                     style="padding:10px 12px; font-size:12.5px; color:var(--ink2);">ไม่พบผู้ใช้ที่ตรงกับคำค้น</div>
                <template x-for="u in search.add.results" :key="u.id">
                    <button type="button" @click="addRow(u)"
                            style="width:100%; min-height:44px; display:flex; align-items:center; justify-content:space-between; gap:10px; text-align:left; padding:8px 12px; border:0; border-radius:11px; background:var(--surf); box-shadow:var(--raise); color:var(--ink); font-family:inherit; cursor:pointer;">
                        <span style="min-width:0; overflow-wrap:anywhere;">
                            <span style="font-weight:700; font-size:13px;" x-text="'#' + u.id + ' ' + (u.name || '-')"></span>
                            <span x-show="u.blocked" style="font-size:11.5px; font-weight:700; color:var(--tp-bad, #d9534f);">· ถูกระงับ</span>
                            <br x-show="userSub(u, true)">
                            <span x-show="userSub(u, true)" style="font-size:11.5px; color:var(--ink2);" x-text="userSub(u, true)"></span>
                        </span>
                        <span style="flex:none; display:flex; flex-direction:column; align-items:flex-end; gap:4px;">
                            <span class="tp-pill tp-pill-soft" x-show="u.member_type" x-text="typeLabel(u.member_type)"></span>
                            <span class="tp-pill tp-pill-gold" x-show="findRow(u.id)">อยู่ในตารางแล้ว</span>
                        </span>
                    </button>
                </template>
            </div>
        </div>
        <div x-show="notice" x-cloak style="margin-top:6px; font-size:12px; color:var(--accent2); font-weight:700;" x-text="notice"></div>
    </div>

    <div x-show="anyDirty()" x-cloak style="margin-bottom:10px; font-size:12.5px; font-weight:700; color:var(--tp-warn, #d99a2b);">
        <i class="fas fa-circle-exclamation"></i> มีการแก้ในตารางที่ยังไม่บันทึก — กด "บันทึก" ด้านล่างเพื่อให้มีผล
    </div>

    {{-- ตาราง --}}
    <div class="gpr-table" role="table" aria-label="ตารางบทบาทและสิทธิ์" style="display:flex; flex-direction:column; gap:8px;">
        <div class="gpr-head" role="row">
            <span role="columnheader">ผู้ใช้</span>
            <span role="columnheader" style="text-align:center;">CEO</span>
            <span role="columnheader" style="text-align:center;">คีย์แมน GP</span>
            <span role="columnheader" style="text-align:center;">ผู้จัดการเขต</span>
            <span role="columnheader">ได้อะไรตอนนี้</span>
            <span role="columnheader" style="text-align:center;">ลบ</span>
        </div>

        <div x-show="rows.length === 0" x-cloak style="padding:18px; text-align:center; font-size:13px; color:var(--ink2); border-radius:14px; box-shadow:var(--inset-sm);">
            ยังไม่มีใครในตาราง — ค้นหาด้านบนเพื่อเพิ่มคน
        </div>

        <template x-for="r in rows" :key="r.id">
            <div class="gpr-row" role="row" :style="r.flash ? 'outline:2px solid var(--accent2); outline-offset:2px;' : ''">
                {{-- ผู้ใช้ --}}
                <div class="gpr-user" role="cell" style="display:flex; align-items:center; gap:10px; min-width:0;">
                    <template x-if="r.avatar">
                        <img :src="r.avatar" alt="" loading="lazy" referrerpolicy="no-referrer" style="width:40px; height:40px; flex:none; border-radius:50%; object-fit:cover; box-shadow:var(--raise);">
                    </template>
                    <template x-if="!r.avatar">
                        <span aria-hidden="true" style="width:40px; height:40px; flex:none; border-radius:50%; display:grid; place-items:center; font-weight:800; color:#fff; background:linear-gradient(135deg,var(--accent1),var(--accent2));" x-text="initial(r)"></span>
                    </template>
                    <span style="min-width:0; overflow-wrap:anywhere; line-height:1.35;">
                        <span style="font-weight:800; font-size:13px;" x-text="'#' + r.id + ' ' + (r.found === false ? 'ไม่พบผู้ใช้' : (r.name || '-'))"></span>
                        <span x-show="r.blocked" style="font-size:11.5px; font-weight:700; color:var(--tp-bad, #d9534f);">(ถูกระงับ)</span>
                        <span x-show="isDirty(r)" class="tp-pill tp-pill-soft" style="font-size:10.5px; color:var(--tp-warn, #d99a2b);">ยังไม่บันทึก</span>
                        <br>
                        <span style="font-size:11.5px; color:var(--ink2);" x-text="userSub(r, true) || (r.found === false ? 'ลบแถวนี้ก่อนบันทึก' : '')"></span>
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
                <div class="gpr-gets" role="cell" style="display:flex; flex-direction:column; gap:3px; font-size:12px; min-width:0;">
                    <template x-for="(g, i) in gets(r)" :key="i">
                        <span :style="'color:' + ({ok:'var(--tp-ok, #4f9e7e)', warn:'var(--tp-warn, #d99a2b)', bad:'var(--tp-bad, #d9534f)'}[g.tone] || 'var(--ink)')">
                            <i class="fas" :class="g.icon" style="width:16px; text-align:center;"></i> <span x-text="g.text"></span>
                        </span>
                    </template>
                </div>

                {{-- ลบแถว --}}
                <div class="gpr-del" role="cell" style="display:flex; justify-content:center;">
                    <button type="button" class="tp-icon-btn" @click="removeRow(r)" :aria-label="'ลบแถว #' + r.id" title="ลบแถว"
                            style="min-width:44px; min-height:44px; color:var(--tp-bad, #d9534f);"><i class="fas fa-trash-can"></i></button>
                </div>
            </div>
        </template>
    </div>
</div>
