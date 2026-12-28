{{-- กล่องบอกเหตุผลที่ไม่รับงาน — เปิดด้วย $dispatch('pv-reject', { url, name }) วางหนึ่งครั้งต่อหน้า นอกส่วนที่อัปเดตเอง --}}
<div x-data="{ job: null, reason: '', sent: false }" x-on:pv-reject.window="job = $event.detail; reason = ''; sent = false; $nextTick(() => $refs.reason.focus())">
    <div class="nvm-modal" :class="job && 'is-open'" x-show="job" x-cloak x-transition.opacity role="dialog" aria-modal="true" aria-labelledby="pv-reject-h" x-on:click.self="job = null" x-on:keydown.escape.window="job = null">
        <form class="nvm-card nvm-modal__box" method="POST" :action="job ? job.url : ''" x-on:submit="sent ? $event.preventDefault() : sent = true">
            @csrf
            <h2 id="pv-reject-h">ไม่รับงานนี้</h2>
            <p>ระบบจะหาคนอื่นให้ลูกค้าทันที และงานนี้จะไม่กลับมาหาคุณอีก</p>
            <div class="nvm-picks">
                @foreach(['ติดงานอื่น', 'ไกลเกินไป', 'ไม่ว่างเวลานั้น', 'ไม่ถนัดงานนี้'] as $pick)
                    <button type="button" x-on:click="reason = @js($pick)" :class="reason === @js($pick) ? 'is-on' : ''">{{ $pick }}</button>
                @endforeach
            </div>
            <label class="nvm-sr" for="pv-reject-reason">เหตุผล</label>
            <textarea id="pv-reject-reason" class="nvm-input nvm-gap-t" name="reason" rows="2" maxlength="500" required x-ref="reason" x-model="reason" placeholder="หรือพิมพ์เหตุผลเอง"></textarea>
            <div class="nvm-filter__btns">
                <button type="button" class="nvm-btn nvm-btn--line" x-on:click="job = null">กลับ</button>
                <button type="submit" class="nvm-btn nvm-btn--bad" :disabled="sent || ! reason.trim()">ไม่รับงาน</button>
            </div>
        </form>
    </div>
</div>
