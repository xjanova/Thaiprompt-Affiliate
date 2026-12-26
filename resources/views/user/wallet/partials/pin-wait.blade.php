{{--
    ⏳ (2026-12-23) PIN แรกที่ตั้งบนเว็บยังโอนเงินออกไม่ได้ช่วงแรก — แสดงแทนฟอร์มโอน พร้อมทางยืนยันตัวเพื่อใช้ทันที
    รับ $pinWait (WalletService::webPinWaitMessage)
--}}
<section data-tour="wallet.pin.gate" class="nvm-card nvm-box" aria-labelledby="nvm-pinw-h">
    <div class="nvm-sec-h"><div><small class="nvm-latin">Security</small><h2 id="nvm-pinw-h">PIN ยังโอนเงินไม่ได้</h2></div></div>
    <p class="nvm-help">{{ $pinWait }}</p>
    <p class="nvm-help nvm-gap-t">ช่วงรอนี้กันคนอื่นที่ใช้เครื่องของคุณตั้ง PIN แล้วโอนเงินออก ถ้าคุณไม่ได้ตั้ง PIN เอง กรุณาติดต่อทีมงานทันที</p>
    <div class="nvm-filter__btns nvm-gap-t">
        <a class="nvm-btn nvm-btn--line" href="{{ route('user.wallet.index') }}">ไว้ทีหลัง</a>
        <a class="nvm-btn nvm-btn--gold" href="{{ route('account.confirm', ['purpose' => 'wallet-pin', 'back' => request()->getRequestUri()]) }}"><svg class="nvm-ico"><use href="#nvm-i-lock"/></svg>ยืนยันตัว</a>
    </div>
</section>
