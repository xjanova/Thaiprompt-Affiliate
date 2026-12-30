{{-- ค่างานที่ลูกค้าจ่ายผ่านแพลตฟอร์ม (ฝั่งผู้รับงาน) — รับ $booking, $pay (JobPayments::present แบบ provider) --}}
@php
    $baht = fn ($n) => \App\Services\ServiceTrades\JobPayments::baht($n);
    $gpText = rtrim(rtrim(number_format((float) $pay['gp_percent'], 2), '0'), '.').'%';
    $dueText = $pay['release_due_at'] ? \App\Support\RiderWebUi::date($pay['release_due_at']).' น.' : null;
@endphp
<div x-data="{ back: false, busy: false }">
    <div class="nvm-status {{ $pay['state'] === 'released' ? '' : 'is-warn' }}">
        <svg class="nvm-ico"><use href="#nvm-i-{{ $pay['state'] === 'released' ? 'check' : 'lock' }}"/></svg>
        <span>{{ ['held' => 'ลูกค้าจ่ายแล้ว ระบบพักเงินไว้', 'disputed' => 'ลูกค้าแจ้งปัญหา เงินพักไว้รอทีมงานตัดสิน', 'released' => 'เข้ากระเป๋าคุณแล้ว', 'refunded' => 'คืนลูกค้าแล้ว'][$pay['state']] ?? '' }}
            @if($pay['state'] === 'held')<small>{{ $dueText ? 'ลูกค้ายืนยันเมื่อไรเงินเข้าทันที ถ้าไม่กดอะไร เข้าเองวันที่ '.$dueText : 'จบงานแล้วลูกค้ายืนยัน เงินเข้ากระเป๋าทันที ไม่กดอะไรภายใน '.$pay['release_hours'].' ชั่วโมงก็เข้าเอง' }}</small>@endif
        </span>
    </div>
    @if($pay['state'] !== 'refunded')
        <dl class="nvm-kv nvm-gap-t">
            <dt>ลูกค้าจ่าย</dt><dd class="nvm-num">{{ $baht($pay['amount']) }}</dd>
            @if($pay['refunded_amount'] > 0)<dt>คืนลูกค้าตามผลตัดสิน</dt><dd class="nvm-num">-{{ $baht($pay['refunded_amount']) }}</dd>@endif
            <dt>ค่าบริการแพลตฟอร์ม (GP {{ $gpText }})</dt><dd class="nvm-num">-{{ $baht($pay['gp_amount']) }}</dd>
            <dt class="nvm-kv__total">คุณได้รับ</dt><dd class="nvm-kv__total nvm-num">{{ $baht($pay['provider_amount']) }}</dd>
        </dl>
    @endif
    @if($pay['can_return'])
        <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm nvm-gap-t" x-show="! back" x-on:click="back = true">คืนเงินให้ลูกค้า</button>
        <form method="POST" action="{{ route('provider.bookings.payment.return', $booking) }}" x-show="back" x-cloak class="nvm-gap-t" x-on:submit="busy ? $event.preventDefault() : busy = true">
            @csrf
            <p class="nvm-desc">คืน {{ $baht($pay['amount']) }} เต็มจำนวนให้ลูกค้าทันที ใช้ตอนตกลงกันว่าไม่ทำแล้ว หรือต้องตกลงราคาใหม่</p>
            <div class="nvm-filter__btns"><button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" x-on:click="back = false">ปิด</button><button type="submit" class="nvm-btn nvm-btn--bad nvm-btn--sm" :disabled="busy">ยืนยันคืนเงิน</button></div>
        </form>
    @endif
</div>
