{{--
 | กระเป๋าร้านค้า + ย้ายเงินระหว่างกระเป๋าของตัวเอง (หน้ากระเป๋าเงินสมาชิก)
 | ตัวแปร: $wallet (ส่วนตัว), $shopWallet (ร้านค้า) — POST user.wallet.move {to, move_amount, move_pin}
 --}}
<section class="nvm-card nvm-box" aria-labelledby="nvm-shopw-h" data-tour="wallet.index.shop">
    <div class="nvm-sec-h">
        <div><small class="nvm-latin">Shop wallet</small><h2 id="nvm-shopw-h">กระเป๋าร้านค้า</h2></div>
        <b class="nvm-num">฿{{ number_format((float) $shopWallet->balance, 2) }}</b>
    </div>
    <p class="nvm-help">เงินจากการขายของร้านเข้ากระเป๋านี้ แยกจากกระเป๋าส่วนตัว · ใช้ PIN เดียวกัน</p>
    @if((float) $shopWallet->balance > 0)
        <div class="nvm-gap-t"><a class="nvm-btn nvm-btn--gold nvm-btn--sm" href="{{ route('user.wallet.withdraw', ['wallet' => 'shop']) }}"><svg class="nvm-ico"><use href="#nvm-i-cash"/></svg>ถอนจากกระเป๋าร้านค้า</a></div>
    @endif

    <form method="POST" action="{{ route('user.wallet.move') }}" class="nvm-form nvm-gap-t" x-data="{ busy: false }" @submit="busy = true" @pageshow.window="busy = false">
        @csrf
        <div class="nvm-field">
            <label class="nvm-label" for="mv-to">ย้ายเงินระหว่างกระเป๋า</label>
            <select id="mv-to" name="to" class="nvm-input" required>
                <option value="personal" @selected(old('to') !== 'shop')>กระเป๋าร้านค้า → กระเป๋าส่วนตัว</option>
                <option value="shop" @selected(old('to') === 'shop')>กระเป๋าส่วนตัว → กระเป๋าร้านค้า</option>
            </select>
        </div>
        <div class="nvm-field">
            <label class="nvm-label" for="mv-amount">จำนวนเงิน (บาท)</label>
            <div class="nvm-amount"><span>฿</span><input id="mv-amount" class="nvm-input" type="number" name="move_amount" step="0.01" min="0.01" inputmode="decimal" value="{{ old('move_amount') }}" required></div>
        </div>
        @if($wallet->hasPIN())
            <div class="nvm-field">
                <label class="nvm-label" for="mv-pin">PIN กระเป๋าเงิน</label>
                <input id="mv-pin" type="password" name="move_pin" maxlength="6" inputmode="numeric" autocomplete="off" class="nvm-input nvm-pin" required>
            </div>
        @endif
        <span class="nvm-help">ไม่มีค่าธรรมเนียม · ภาษีตอนถอนยังคิดตามที่มาเดิมของเงิน</span>
        <button type="submit" class="nvm-btn nvm-btn--line" :disabled="busy">ย้ายเงิน</button>
    </form>
</section>
