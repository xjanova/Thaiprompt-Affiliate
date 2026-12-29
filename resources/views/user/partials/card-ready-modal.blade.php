{{-- กล่อง "ไฟล์พร้อมแล้ว" บนมือถือ ใช้คู่กับ card-export.js (ต้องโหลด business-card.css) --}}
<div class="nvm-modal" :class="{ 'is-open': ready }" x-show="ready" x-cloak x-transition.opacity role="dialog" aria-modal="true" aria-labelledby="nvm-bc-r-h" @click.self="ready = null" @keydown.escape.window="ready = null">
    <div class="nvm-card nvm-modal__box">
        <h2 id="nvm-bc-r-h" x-text="ready ? ready.label + ' พร้อมแล้ว' : ''"></h2>
        <p x-text="ready && ready.image ? 'กดค้างที่รูปเพื่อบันทึกลงเครื่อง หรือใช้ปุ่มด้านล่าง' : 'กดปุ่มด้านล่างเพื่อเก็บไฟล์'"></p>
        <img class="nvm-bc-ready" x-show="ready && ready.image" :src="ready ? ready.src : ''" alt="{{ $readyAlt ?? 'รูปบัตรที่สร้างเสร็จแล้ว' }}">
        <p class="nvm-note" x-show="inApp && ready && ! ready.image"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>แอปนี้อาจบันทึกไฟล์ PDF ไม่ได้ ถ้ากดแล้วไม่มีอะไรเกิดขึ้น ให้เปิดหน้านี้ใน Chrome หรือ Safari</p>
        <div class="nvm-filter__btns nvm-bc-wrap">
            <button type="button" class="nvm-btn nvm-btn--gold" x-show="ready && ready.canShare" @click="readyShare()"><svg class="nvm-ico"><use href="#nvm-i-send"/></svg>แชร์หรือบันทึก</button>
            <button type="button" class="nvm-btn nvm-btn--line" x-show="! inApp" @click="readySave()"><svg class="nvm-ico"><use href="#nvm-i-load"/></svg>ดาวน์โหลด</button>
            <button type="button" class="nvm-btn nvm-btn--line" x-show="inApp" @click="openOutside()">เปิดในเบราว์เซอร์</button>
            <button type="button" class="nvm-btn nvm-btn--line" @click="ready = null">ปิด</button>
        </div>
    </div>
</div>
