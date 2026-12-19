{{--
    ช่องเลือกผู้ใช้หนึ่งชุดของหน้าแบ่งค่า GP (ค้นหาแล้วแตะเลือก) — ใช้ภายใน x-data="gpSplitForm()"
    $kind: ceo (1 คน) | keymen (คีย์แมน ได้ส่วนแบ่ง GP) | zone (ผู้จัดการเขต ไม่ได้ส่วนแบ่ง GP — ข้อ 5 เจ้าของตัดสิน 2026-12-19)
    $label: หัวข้อของช่อง
--}}
<div style="min-width:0;">
    <label for="gs-{{ $kind }}-q" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">{{ $label }}</label>

    {{-- ชิปผู้ที่เลือกแล้ว + ปุ่มเอาออก --}}
    <div style="display:flex; flex-wrap:wrap; gap:6px;">
        <template x-for="u in chips('{{ $kind }}')" :key="u.id">
            <span class="tp-pill tp-pill-soft" style="min-height:44px; max-width:100%; padding:0 0 0 12px; gap:2px; font-size:12.5px; line-height:1.3;">
                <span style="min-width:0; overflow-wrap:anywhere; padding:4px 0;">
                    <span style="font-weight:800;" x-text="'#' + u.id + ' ' + (u.found === false ? 'ไม่พบผู้ใช้' : (u.name || '-'))"></span>
                    <span x-show="u.blocked" style="color:var(--tp-bad, #d9534f);">(ถูกระงับ)</span>
                    <br x-show="userSub(u, false)">
                    <span x-show="userSub(u, false)" style="font-size:11px; font-weight:600; opacity:.8;" x-text="userSub(u, false)"></span>
                </span>
                <button type="button" @click="unpick('{{ $kind }}', u.id)" :aria-label="'เอา #' + u.id + ' ออก'" title="เอาออก"
                        style="flex:none; min-width:44px; min-height:44px; border:0; background:transparent; color:inherit; cursor:pointer; font-size:20px; line-height:1;">&times;</button>
            </span>
        </template>
    </div>

    <div style="font-size:11.5px; color:var(--ink2); margin:6px 0 8px;">
        @if($kind === 'ceo')
            <span x-show="ceo" x-cloak>ได้ <span x-text="fmt(parts.ceo_percent)"></span>% ของ GP</span>
            <span x-show="!ceo" x-cloak>ยังไม่ได้ตั้ง — ส่วนของ CEO เข้ากระเป๋ากลาง</span>
        @elseif($kind === 'zone')
            <span x-show="zone.length" x-cloak><span x-text="zone.length"></span> คน · ไม่ได้รับส่วนแบ่ง GP จากรายชื่อนี้</span>
            <span x-show="!zone.length" x-cloak>ยังไม่ได้ตั้ง — ยังไม่มีใครจองเขตบนแผนที่ได้</span>
        @else
            <span x-show="keymen.length" x-cloak>
                <span x-text="keymen.length"></span> คน · แต่ละคนได้ <span x-text="fmt(perKeymanPercent())"></span>% ของ GP
            </span>
            <span x-show="!keymen.length" x-cloak>ยังไม่ได้ตั้ง — ส่วนนี้เข้ากระเป๋ากลาง</span>
        @endif
    </div>
    <div x-show="chips('{{ $kind }}').some(u => u.found === false)" x-cloak style="font-size:12px; color:var(--tp-bad, #d9534f); margin-bottom:8px;">
        <i class="fas fa-triangle-exclamation"></i> มีไอดีที่ไม่พบผู้ใช้ — กด × เอาออกก่อนบันทึก
    </div>
    @error(['ceo' => 'ceo_user_id', 'keymen' => 'keymen_user_ids', 'zone' => 'zone_manager_user_ids'][$kind])
        <div style="font-size:12px; color:var(--tp-bad, #d9534f); margin-bottom:8px;"><i class="fas fa-triangle-exclamation"></i> {{ $message }}</div>
    @enderror

    {{-- ช่องค้นหา + รายการผล (Enter = ค้นทันที ไม่ส่งฟอร์ม · Esc = ปิดรายการ) --}}
    <div @click.outside="search.{{ $kind }}.close()">
        <input id="gs-{{ $kind }}-q" type="search" class="tp-input" autocomplete="off" enterkeyhint="search" maxlength="100"
               x-model="search.{{ $kind }}.q"
               @input="search.{{ $kind }}.onInput()"
               @keydown.enter.prevent="search.{{ $kind }}.run()"
               @keydown.escape="search.{{ $kind }}.close()"
               @focus="search.{{ $kind }}.reopen()"
               placeholder="{{ ['ceo' => 'ค้นหาเพื่อเลือก CEO', 'keymen' => 'ค้นหาเพื่อเพิ่มคีย์แมน', 'zone' => 'ค้นหาเพื่อเพิ่มผู้จัดการเขต'][$kind] }}"
               style="width:100%; min-height:44px;">

        <div x-show="search.{{ $kind }}.open" x-cloak style="margin-top:6px;">
            <div style="max-height:280px; overflow-y:auto; overscroll-behavior:contain; padding:6px; border-radius:13px; box-shadow:var(--inset-sm); display:flex; flex-direction:column; gap:6px;">
                <div x-show="search.{{ $kind }}.q.trim().length < 2" style="padding:10px 12px; font-size:12.5px; color:var(--ink2);">พิมพ์อย่างน้อย 2 ตัวอักษร</div>
                <div x-show="search.{{ $kind }}.loading" style="padding:10px 12px; font-size:12.5px; color:var(--ink2);"><i class="fas fa-spinner fa-spin"></i> กำลังค้นหา…</div>
                <div x-show="!search.{{ $kind }}.loading && search.{{ $kind }}.error" style="padding:10px 12px; font-size:12.5px; color:var(--tp-bad, #d9534f);" x-text="search.{{ $kind }}.error"></div>
                <div x-show="!search.{{ $kind }}.loading && !search.{{ $kind }}.error && search.{{ $kind }}.searchedQ !== null && search.{{ $kind }}.results.length === 0"
                     style="padding:10px 12px; font-size:12.5px; color:var(--ink2);">ไม่พบผู้ใช้ที่ตรงกับคำค้น</div>
                <template x-for="u in search.{{ $kind }}.results" :key="u.id">
                    <button type="button" @click="pick('{{ $kind }}', u)"
                            style="width:100%; min-height:44px; display:flex; align-items:center; justify-content:space-between; gap:10px; text-align:left; padding:8px 12px; border:0; border-radius:11px; background:var(--surf); box-shadow:var(--raise); color:var(--ink); font-family:inherit; cursor:pointer;">
                        <span style="min-width:0; overflow-wrap:anywhere;">
                            <span style="font-weight:700; font-size:13px;" x-text="'#' + u.id + ' ' + (u.name || '-')"></span>
                            <span x-show="u.blocked" style="font-size:11.5px; font-weight:700; color:var(--tp-bad, #d9534f);">· ถูกระงับ</span>
                            <br x-show="userSub(u, true)">
                            <span x-show="userSub(u, true)" style="font-size:11.5px; color:var(--ink2);" x-text="userSub(u, true)"></span>
                        </span>
                        <span style="flex:none; display:flex; flex-direction:column; align-items:flex-end; gap:4px;">
                            <span class="tp-pill tp-pill-soft" x-show="u.member_type" x-text="typeLabel(u.member_type)"></span>
                            <span class="tp-pill tp-pill-gold" x-show="isPicked('{{ $kind }}', u)">เลือกอยู่</span>
                        </span>
                    </button>
                </template>
            </div>
        </div>
    </div>
</div>
