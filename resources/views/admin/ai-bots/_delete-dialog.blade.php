{{-- ยืนยันลบบอท · ใช้ state deleting + confirmDelete() ของ x-data หน้าแม่ --}}
<div class="tr-modal" x-show="deleting" x-cloak @keydown.escape.window="deleting = null" @click.self="deleting = null">
    <div class="tr-modal-box" role="dialog" aria-modal="true" aria-label="ยืนยันการลบ">
        <div class="tr-modal-h is-danger"><i class="fas fa-trash" aria-hidden="true"></i><h2>ลบ Bot</h2></div>
        <div class="tr-modal-b">ต้องการลบ Bot <b x-text="deleting?.name"></b> ใช่หรือไม่? การกระทำนี้ย้อนกลับไม่ได้</div>
        <div class="tr-modal-f">
            <button type="button" class="tr-btn" @click="deleting = null">ยกเลิก</button>
            <button type="button" class="tr-btn tr-btn-danger" @click="confirmDelete()">ลบ</button>
        </div>
    </div>
</div>
