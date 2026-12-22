{{--
    ช่องค้นหาสมาชิก + รายการผล — ใช้ในหน้า "ย้ายทีมโดยตรง" (admin/team-transfer/direct)
    ต้องอยู่ใน x-data="mldDirectTransfer(...)" · ซ่อนตัวเองเมื่อเลือกสมาชิกช่องนี้แล้ว
    พารามิเตอร์: $key = member|sponsor|parent (ชื่อกล่องใน boxes และชื่อค่าที่เลือก) · $label · $placeholder
--}}
<div class="relative" x-show="!{{ $key }}">
    <label class="flex flex-col gap-1.5 min-w-0">
        <span class="tr-label">{{ $label }}</span>
        <span class="tr-card tr-card-body flex items-center gap-2.5">
            <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
            <input type="search" data-picker="{{ $key }}" x-model="boxes.{{ $key }}.q" @input.debounce.300ms="search('{{ $key }}')" @keydown.enter.prevent="search('{{ $key }}')"
                   placeholder="{{ $placeholder }}" autocomplete="off" maxlength="100">
            <i class="fas fa-spinner fa-spin" x-show="boxes.{{ $key }}.state === 'loading'" aria-hidden="true"></i>
        </span>
    </label>

    <p class="text-xs text-tr-muted mt-2 mx-0.5" x-show="boxes.{{ $key }}.state === 'idle'">พิมพ์อย่างน้อย 2 ตัวอักษร — ชื่อ · อีเมล · รหัสสมาชิก</p>
    <p class="text-xs text-tr-muted mt-2 mx-0.5" x-show="boxes.{{ $key }}.state === 'empty'" role="status">ไม่พบสมาชิกที่ใช้งานอยู่ที่ตรงกับคำค้นนี้</p>
    <p class="tr-error mt-2 mx-0.5" x-show="boxes.{{ $key }}.state === 'error'" role="alert">ค้นหาไม่สำเร็จ — ลองอีกครั้ง หรือรีเฟรชหน้า (อาจหมดเวลาเข้าสู่ระบบ)</p>

    <div class="flex flex-col gap-2 mt-2.5 max-h-[340px] overflow-y-auto p-0.5" x-show="boxes.{{ $key }}.results.length > 0">
        <template x-for="row in boxes.{{ $key }}.results" :key="row.id">
            <button type="button" class="w-full min-h-[52px] text-left cursor-pointer rounded-lg border border-tr-border bg-tr-surface hover:border-tr-gold-line disabled:opacity-50 disabled:cursor-not-allowed flex items-center gap-3 p-2.5 [&.is-bad]:border-dashed [&.is-bad]:border-tr-danger [&.is-picked]:border-tr-gold-line" @click="pick('{{ $key }}', row)" :disabled="isSelf('{{ $key }}', row)">
                <span class="flex-none w-[38px] h-[38px] rounded-lg grid place-items-center font-bold text-white bg-[var(--ac,var(--tr-navy))]" :class="row.is_business ? '[--ac:var(--tr-violet-fill)]' : '[--ac:var(--tr-success-fill)]'" x-text="initial(row.user_name)" aria-hidden="true"></span>
                <span class="flex-1 min-w-0 [&>b]:block [&>b]:truncate [&>small]:block [&>small]:truncate [&>small]:text-xs [&>small]:text-tr-muted">
                    <b x-text="row.user_name"></b>
                    <small x-text="row.member_code + (row.user_email ? ' · ' + row.user_email : '')"></small>
                </span>
                <span class="tr-pill" :class="row.is_business ? 'is-info' : 'is-success'" x-text="row.is_business ? 'นักธุรกิจ' : 'ผู้บริโภค'"></span>
            </button>
        </template>
    </div>
</div>
