{{--
    🔐 (2026-12-22) ตั้ง PIN กระเป๋าเงินครั้งแรก — แสดงแทนฟอร์มโอนเมื่อยังไม่มี PIN (โอนเงินต้องมี PIN ทุกกระเป๋า)
    ใช้ endpoint เดียวกับหน้าส่งของขวัญ (gifts.pin) · ตั้งสำเร็จแล้วโหลดหน้าเดิมใหม่
--}}
<section data-tour="wallet.pin.gate" class="nvm-card nvm-box" aria-labelledby="nvm-pin-h" x-data="nvmPinSetup(@js(route('gifts.pin')))">
    <div class="nvm-sec-h"><div><small class="nvm-latin">Security</small><h2 id="nvm-pin-h">ตั้ง PIN ก่อนโอนเงิน</h2></div></div>
    <p class="nvm-help">PIN 6 หลักใช้ยืนยันทุกครั้งที่โอนเงินออก กันคนอื่นโอนเงินคุณตอนลืมออกจากระบบ</p>
    <form class="nvm-form nvm-gap-t" @submit.prevent="save()">
        <div class="nvm-field">
            <label class="nvm-label" for="ps-pin">PIN ใหม่ (6 หลัก) <em>*</em></label>
            <input id="ps-pin" type="password" maxlength="6" inputmode="numeric" autocomplete="new-password" class="nvm-input nvm-pin" x-model="pin" placeholder="••••••">
        </div>
        <div class="nvm-field">
            <label class="nvm-label" for="ps-pin2">ใส่ PIN อีกครั้ง <em>*</em></label>
            <input id="ps-pin2" type="password" maxlength="6" inputmode="numeric" autocomplete="new-password" class="nvm-input nvm-pin" x-model="pin2" placeholder="••••••">
        </div>
        <span class="nvm-err" role="alert" x-show="err" x-cloak x-text="err"></span>
        <div class="nvm-filter__btns">
            <a href="{{ route('user.wallet.index') }}" class="nvm-btn nvm-btn--line">ไว้ทีหลัง</a>
            <button type="submit" class="nvm-btn nvm-btn--gold" :disabled="busy"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg><span x-text="busy ? 'กำลังบันทึก…' : 'ตั้ง PIN'">ตั้ง PIN</span></button>
        </div>
        <p class="nvm-help">PIN ที่ตั้งบนเว็บใช้โอนเงินได้หลัง {{ \App\Services\Pos\PosCurrentStaffService::WEB_PIN_WAIT_HOURS }} ชั่วโมง หรือยืนยันตัวเพื่อใช้ทันที</p>
        <p class="nvm-help">อย่าใช้เลขเรียงหรือเลขซ้ำ · ไม่มีใครขอ PIN จากคุณ รวมถึงทีมงาน</p>
    </form>
</section>

@push('scripts')
<script>
    document.addEventListener('alpine:init', function () {
        window.Alpine.data('nvmPinSetup', function (url) {
            return {
                pin: '', pin2: '', err: '', busy: false,
                save() {
                    if (this.busy) return;
                    this.err = '';
                    if (! /^\d{6}$/.test(this.pin)) { this.err = 'PIN ต้องเป็นตัวเลข 6 หลัก'; return; }
                    if (this.pin !== this.pin2) { this.err = 'PIN สองช่องไม่ตรงกัน'; return; }
                    var self = this; this.busy = true;
                    fetch(url, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                        body: JSON.stringify({ pin: this.pin, pin_confirmation: this.pin2 }),
                    }).then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { s: r.status, j: j }; }); })
                      .then(function (res) {
                          // ตั้งสำเร็จ หรือตั้งไว้แล้วจากอีกแท็บ → โหลดหน้าใหม่ให้ขึ้นฟอร์มโอน
                          if (res.j.success || res.j.code === 'PIN_ALREADY_SET') { window.location.reload(); return; }
                          self.busy = false; self.pin = ''; self.pin2 = '';
                          self.err = res.j.message || (res.s === 429 ? 'ลองถี่เกินไป รอสักครู่แล้วลองใหม่' : 'ตั้ง PIN ไม่สำเร็จ');
                      })
                      .catch(function () { self.busy = false; self.err = 'เชื่อมต่อไม่ได้ ลองใหม่อีกครั้ง'; });
                },
            };
        });
    });
</script>
@endpush
