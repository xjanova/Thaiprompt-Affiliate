{{-- หน้าต่างยกเลิกการจอง — ผู้เรียกตั้ง cancelUrl / cancelNo ใน x-data --}}
<dialog class="tr-dialog" x-ref="cancelModal" aria-labelledby="hbCancelTitle">
    <form method="POST" :action="cancelUrl" data-once>
        @csrf
        <div class="tr-modal-h is-danger"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><h2 id="hbCancelTitle">ยกเลิกการจอง <span x-text="cancelNo"></span></h2></div>
        <div class="tr-modal-b">
            <p class="mt-0">ระบบจะบันทึกยอดคืนเงินตามกติกาการยกเลิกของการจองนี้ และเปิดห้องให้จองใหม่</p>
            <label class="tr-label" for="hb-reason">กรุณาระบุเหตุผลในการยกเลิก <span class="req">*</span></label>
            <textarea id="hb-reason" name="reason" rows="3" class="tr-textarea" required></textarea>
        </div>
        <div class="tr-modal-f">
            <button type="button" class="tr-btn" onclick="this.closest('dialog').close()">ปิด</button>
            <button type="submit" class="tr-btn tr-btn-danger">ยืนยันยกเลิกการจอง</button>
        </div>
    </form>
</dialog>
