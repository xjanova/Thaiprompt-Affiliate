{{-- หน้าต่างยกเว้นหนี้ (ใช้ร่วมหน้า list / show / user) · เปิดด้วย $dispatch('waive-debt', url) --}}
<div x-data="{ open: false, action: '' }" x-on:waive-debt.window="action = $event.detail; open = true" x-show="open" x-cloak x-on:keydown.escape.window="open = false" class="tr-modal">
    <form method="POST" :action="action" class="tr-modal-box" role="dialog" aria-modal="true" aria-label="ยกเว้นหนี้" x-on:click.outside="open = false" data-once>
        @csrf
        <div class="tr-modal-h"><i class="fas fa-hand-holding-dollar" aria-hidden="true"></i><h2>ยกเว้นหนี้</h2></div>
        <div class="tr-modal-b">
            <label class="tr-label" for="waive-reason">เหตุผลในการยกเว้น <span class="req">*</span></label>
            <textarea id="waive-reason" name="reason" rows="3" required maxlength="500" class="tr-textarea" placeholder="ระบุเหตุผล..."></textarea>
        </div>
        <div class="tr-modal-f">
            <button type="button" class="tr-btn" x-on:click="open = false">ยกเลิก</button>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-check" aria-hidden="true"></i>ยืนยันยกเว้น</button>
        </div>
    </form>
</div>
