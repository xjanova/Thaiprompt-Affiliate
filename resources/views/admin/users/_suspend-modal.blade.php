{{-- หน้าต่างระงับบัญชี (ใช้ร่วมหน้ารายชื่อและหน้ารายละเอียด) — ต้องอยู่ใน x-data ที่มีตัวแปร sel --}}
<div class="tr-modal" x-show="sel" x-cloak @keydown.escape.window="sel = null" @click.self="sel = null">
    <form class="tr-modal-box" method="POST" :action="sel && sel.suspendUrl" data-once role="dialog" aria-modal="true" aria-labelledby="suspend-title">
        @csrf
        <div class="tr-modal-h is-danger">
            <i class="fas fa-ban" aria-hidden="true"></i>
            <h2 id="suspend-title">ระงับบัญชี</h2>
        </div>
        <div class="tr-modal-b">
            <p class="mb-1 font-semibold" x-text="sel?.name"></p>
            <p class="tr-hint mb-3">ออกจากระบบทุกเครื่องทันที ถ้าเป็นไรเดอร์จะปิดรับงานให้ด้วย ยกเลิกการระงับภายหลังได้</p>
            <label for="suspend-reason" class="tr-label">เหตุผล (ทีมงานเห็นเท่านั้น)</label>
            <textarea id="suspend-reason" name="reason" maxlength="500" class="tr-textarea"></textarea>
        </div>
        <div class="tr-modal-f">
            <button type="button" class="tr-btn" @click="sel = null">ยกเลิก</button>
            <button type="submit" class="tr-btn tr-btn-danger">ระงับบัญชี</button>
        </div>
    </form>
</div>
