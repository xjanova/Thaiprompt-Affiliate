{{--
 | ย้ายเงินจากกระเป๋าร้าน/ไรเดอร์เข้ากระเป๋าส่วนตัว — อยู่ใน x-data nvmOwnMove ของ own-wallets
 | ตัวแปร: $wallet (ส่วนตัว), $moveSources (ชนิด => label, max), $moveFeeText, $moveRequirement (สิ่งที่ต้องทำก่อน หรือ null)
 | ค่าธรรมเนียมและยอดเข้ากระเป๋ามาจากเซิร์ฟเวอร์ (user.wallet.move.preview) หน้าเว็บไม่คิดเลขเอง
 --}}
<form method="POST" action="{{ route('user.wallet.move') }}" class="nvm-card nvm-box nvm-form nvm-gap-t" id="own-move" x-show="open" x-cloak
      @submit="if (busy || loading || ! result || ! result.can_submit) { $event.preventDefault(); return; } busy = true" @pageshow.window="busy = false" aria-labelledby="nvm-mv-h">
    @csrf
    <input type="hidden" name="move_expected_net" :value="result ? result.net_amount : ''">
    <div class="nvm-sec-h"><div><small class="nvm-latin">Move to personal</small><h2 id="nvm-mv-h">ย้ายเงินเข้ากระเป๋าส่วนตัว</h2></div></div>

    @if($moveRequirement)
        <p class="nvm-note" role="alert"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg><span>{{ $moveRequirement['text'] }}</span></p>
        <div class="nvm-filter__btns">
            <button type="button" class="nvm-btn nvm-btn--line" @click="open = false">ปิด</button>
            <a class="nvm-btn nvm-btn--gold" href="{{ route($moveRequirement['route']) }}">{{ $moveRequirement['button'] }}</a>
        </div>
    @else
    @foreach($errors->get('move_*') as $messages)
        @foreach($messages as $message)<span class="nvm-err" role="alert">{{ $message }}</span>@endforeach
    @endforeach

    <div class="nvm-field">
        <label class="nvm-label" for="mv-from">ย้ายจาก <em>*</em></label>
        <select id="mv-from" name="move_from" class="nvm-input" required x-model="from" @change="load()">
            @foreach($moveSources as $type => $source)
                <option value="{{ $type }}">{{ $source['label'] }} · ฿{{ number_format($source['max'], 2) }}</option>
            @endforeach
        </select>
    </div>

    <div class="nvm-field">
        <label class="nvm-label" for="mv-amount">จำนวนเงินที่ย้าย (บาท) <em>*</em></label>
        <div class="nvm-amount"><span>฿</span><input id="mv-amount" x-ref="amount" type="number" name="move_amount" step="0.01" min="0.01" inputmode="decimal" required class="nvm-input" placeholder="0.00" x-model="amount" @input="queue()"></div>
        <div class="nvm-picks"><button type="button" @click="amount = String(max); load()">ย้ายทั้งหมด ฿<span x-text="fmt(max)"></span></button></div>
        <span class="nvm-help">{{ $moveFeeText }} หักจากยอดที่ย้าย ย้ายครั้งเดียวจึงคุ้มกว่าแบ่งหลายครั้ง</span>
    </div>

    <div class="nvm-mini" x-show="amt > 0" aria-live="polite">
        <div class="nvm-net" x-show="result && ! error" :class="loading ? 'opacity-50' : ''">
            <small>เงินที่จะเข้ากระเป๋าส่วนตัว</small>
            <b class="nvm-num" x-text="'฿' + fmt(result?.net_amount)"></b>
        </div>
        <dl class="nvm-kv" x-show="result && ! error" :class="loading ? 'opacity-50' : ''">
            <dt>หักจากกระเป๋าต้นทาง</dt><dd class="nvm-num" x-text="'฿' + fmt(result?.amount)"></dd>
            <dt>ค่าธรรมเนียม</dt><dd class="nvm-num" x-text="Number(result?.fee) > 0 ? '-฿' + fmt(result.fee) : 'ไม่มี'"></dd>
            <dt>เหลือในกระเป๋าต้นทาง</dt><dd class="nvm-num" x-text="'฿' + fmt(result?.balance_after)"></dd>
        </dl>
        <span class="nvm-help" x-show="loading && ! result">กำลังคำนวณค่าธรรมเนียม…</span>
        <span class="nvm-err" x-show="error" x-text="error" role="alert"></span>
    </div>

    @if($wallet->hasPIN())
        <div class="nvm-field">
            <label class="nvm-label" for="mv-pin">PIN กระเป๋าเงิน (6 หลัก) <em>*</em></label>
            <input id="mv-pin" type="password" name="move_pin" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" autocomplete="off" required class="nvm-input" placeholder="••••••">
        </div>
    @endif

    <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg><span>เงินเข้าทันที ย้ายแล้วย้ายกลับไม่ได้ · ถอนเข้าบัญชีจากกระเป๋าเดิมโดยตรงไม่เสียค่าธรรมเนียม · ภาษีคิดตอนถอนตามที่มาเดิมของเงิน</span></p>

    <div class="nvm-filter__btns">
        <button type="button" class="nvm-btn nvm-btn--line" :disabled="busy" @click="open = false">ยกเลิก</button>
        <button type="submit" class="nvm-btn nvm-btn--gold" :disabled="busy || loading || ! result || ! result.can_submit"><svg class="nvm-ico"><use href="#nvm-i-swap"/></svg><span x-text="busy ? 'กำลังย้ายเงิน…' : 'ยืนยันย้ายเงิน'">ยืนยันย้ายเงิน</span></button>
    </div>
    @endif
</form>

@push('scripts')
<script>
    document.addEventListener('alpine:init', function () {
        window.Alpine.data('nvmOwnMove', function (o) {
            return {
                open: false, from: o.from, amount: o.amount, sources: o.sources,
                result: null, error: '', loading: false, busy: false, timer: null, seq: 0,
                init() { if (o.open) this.show(this.from); },
                get amt() { var a = parseFloat(this.amount); return isNaN(a) || a <= 0 ? 0 : a; },
                get max() { return (this.sources[this.from] || {}).max || 0; },
                fmt(n) { return Number(n || 0).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
                show(type) {
                    this.from = type;
                    this.open = true;
                    this.load();
                    setTimeout(() => { window.scrollTo({ top: document.getElementById('own-move').getBoundingClientRect().top + window.scrollY - 84 }); if (this.$refs.amount) this.$refs.amount.focus({ preventScroll: true }); }, 60);
                },
                queue() {
                    clearTimeout(this.timer);
                    this.loading = this.amt > 0;
                    this.timer = setTimeout(() => this.load(), 350);
                },
                async load() {
                    clearTimeout(this.timer);
                    const seq = ++this.seq;
                    this.error = '';
                    if (this.amt <= 0) { this.result = null; this.loading = false; return; }
                    this.loading = true;
                    try {
                        const res = await fetch(o.url + '?' + new URLSearchParams({ move_from: this.from, move_amount: this.amount }), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                        const json = await res.json().catch(() => ({}));
                        if (seq !== this.seq) return; // พิมพ์ยอดใหม่ไปแล้ว → ทิ้งคำตอบเก่า
                        this.result = res.ok && json.success ? json.data : null;
                        this.error = this.result ? (this.result.errors[0] || '') : (json.message || 'คำนวณค่าธรรมเนียมไม่สำเร็จ กรุณาลองใหม่');
                    } catch (e) {
                        if (seq !== this.seq) return;
                        this.result = null;
                        this.error = 'เชื่อมต่อไม่ได้ กรุณาลองใหม่';
                    } finally {
                        if (seq === this.seq) this.loading = false;
                    }
                },
            };
        });
    });
</script>
@endpush
