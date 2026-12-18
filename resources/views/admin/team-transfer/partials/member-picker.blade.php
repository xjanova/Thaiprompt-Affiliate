{{--
    ช่องค้นหาสมาชิก + รายการผล — ใช้ในหน้า "ย้ายทีมโดยตรง" (admin/team-transfer/direct)
    ต้องอยู่ใน x-data="mldDirectTransfer(...)" · ซ่อนตัวเองเมื่อเลือกสมาชิกช่องนี้แล้ว
    พารามิเตอร์: $key = member|sponsor|parent (ชื่อกล่องใน boxes และชื่อค่าที่เลือก) · $label · $placeholder
--}}
<div class="mld-picker" x-show="!{{ $key }}">
    <label class="mld-field">
        <span class="mld-label">{{ $label }}</span>
        <span class="tp-card mld-search">
            <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
            <input type="search" data-picker="{{ $key }}" x-model="boxes.{{ $key }}.q" @input.debounce.300ms="search('{{ $key }}')" @keydown.enter.prevent="search('{{ $key }}')"
                   placeholder="{{ $placeholder }}" autocomplete="off" maxlength="100">
            <i class="fas fa-spinner fa-spin" x-show="boxes.{{ $key }}.state === 'loading'" aria-hidden="true"></i>
        </span>
    </label>

    <p class="mld-muted mld-picker__state" x-show="boxes.{{ $key }}.state === 'idle'">พิมพ์อย่างน้อย 2 ตัวอักษร — ชื่อ · อีเมล · รหัสสมาชิก</p>
    <p class="mld-muted mld-picker__state" x-show="boxes.{{ $key }}.state === 'empty'" role="status">ไม่พบสมาชิกที่ใช้งานอยู่ที่ตรงกับคำค้นนี้</p>
    <p class="mld-err mld-picker__state" x-show="boxes.{{ $key }}.state === 'error'" role="alert">ค้นหาไม่สำเร็จ — ลองอีกครั้ง หรือรีเฟรชหน้า (อาจหมดเวลาเข้าสู่ระบบ)</p>

    <div class="mld-picklist" x-show="boxes.{{ $key }}.results.length > 0">
        <template x-for="row in boxes.{{ $key }}.results" :key="row.id">
            <button type="button" class="mld-pick mld-person" @click="pick('{{ $key }}', row)" :disabled="isSelf('{{ $key }}', row)">
                <span class="mld-av" :class="row.is_business ? 'mld-av--mg' : 'mld-av--pv'" x-text="initial(row.user_name)" aria-hidden="true"></span>
                <span class="mld-person__txt">
                    <b x-text="row.user_name"></b>
                    <small x-text="row.member_code + (row.user_email ? ' · ' + row.user_email : '')"></small>
                </span>
                <span class="mld-tag" :class="row.is_business ? 'mld-tag--mg' : 'mld-tag--pv'" x-text="row.is_business ? 'นักธุรกิจ' : 'ผู้บริโภค'"></span>
            </button>
        </template>
    </div>
</div>
