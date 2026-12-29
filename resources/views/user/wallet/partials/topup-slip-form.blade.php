{{--
    🧾 ฟอร์มแนบสลิปในหน้าบิลเติมเงิน (ใช้ตัวแปรของ user/wallet/topup-status)
    ตัวแปร: $transaction $slips $maxSlips $needsNewSlip
--}}
{{-- โอนยอดไม่ตรง โอนเพิ่ม หรือแนบผิดใบ → แนบสลิปกับบิลใบเดิม ไม่ต้องสร้างรายการใหม่ --}}
<form method="POST" action="{{ route('user.wallet.topup.slip', $transaction->transaction_id) }}" enctype="multipart/form-data" class="nvm-form nvm-gap-t" x-data="{ sending: false }" @submit="if (sending) { $event.preventDefault(); return; } sending = true" @pageshow.window="sending = false">
    @csrf
    <div class="nvm-field">
        <label class="nvm-label" for="ts-slip">{{ $slips ? 'โอนเพิ่ม หรือแนบผิดใบ? แนบสลิปเพิ่ม' : 'โอนแล้ว แนบสลิป' }}</label>
        <input id="ts-slip" type="file" name="slip" accept="image/jpeg,image/png" required class="nvm-input nvm-file @error('slip') is-bad @enderror">
        @error('slip')<span class="nvm-err" role="alert">{{ $message }}</span>@enderror
        @if($slips)
            <span class="nvm-help">แนบได้อีก {{ $maxSlips - count($slips) }} ใบ · ยังไม่ได้โอนเพิ่ม ไม่ต้องแนบ และไม่ต้องโอนซ้ำ</span>
        @else
            <span class="nvm-help">โอนยอดไม่ตรงก็แนบได้ <b>ไม่ต้องโอนใหม่</b> · ให้เห็นยอด เวลาโอน และ QR ในสลิป ถ้าสลิปไม่มี QR แอดมินจะตรวจให้</span>
        @endif
    </div>
    <div class="nvm-filter__btns">
        <button type="submit" class="nvm-btn {{ $slips && ! $needsNewSlip ? 'nvm-btn--line' : 'nvm-btn--gold' }}" :disabled="sending"><svg class="nvm-ico"><use href="#nvm-i-send"/></svg><span x-text="sending ? 'กำลังส่ง…' : '{{ $slips ? 'ส่งสลิปเพิ่ม' : 'ส่งสลิป' }}'">{{ $slips ? 'ส่งสลิปเพิ่ม' : 'ส่งสลิป' }}</span></button>
    </div>
</form>
