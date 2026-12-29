{{--
    💸 บิลโอนธนาคารที่ยังไม่จบ (2026-12-26) — ขึ้นบนหน้าฝากเงินและหน้าเติมเงิน กันสร้างบิลใหม่แล้วโอนซ้ำ
    ตัวแปร: $openTopups จาก PaymentGatewayService::openBankTopups()
--}}
@foreach($openTopups ?? [] as $bill)
    @php $billHasSlip = $bill->payment_method === \App\Services\PaymentGatewayService::BANK_SLIP_METHOD; @endphp
    <a @if($loop->first) data-tour="wallet.deposit.open-bill" @endif class="nvm-card nvm-alert {{ $billHasSlip ? 'nvm-alert--info' : '' }}" href="{{ route('user.wallet.topup.status', $bill->transaction_id) }}">
        <img class="nvm-alert__img" src="{{ asset('images/nova/wallet/hourglass.webp') }}" alt="" width="58" height="58" loading="lazy">
        <div class="nvm-alert__txt">
            @if($billHasSlip)
                <b>ได้รับสลิปแล้ว รอตรวจ</b>
                <p>ไม่ต้องโอนซ้ำ · ส่งเมื่อ <span class="nvm-num">{{ $bill->created_at->format('d/m/Y H:i') }}</span></p>
            @else
                <b>มีบิลที่ยังรอยอดโอน</b>
                <p>โอนแล้วเงินยังไม่เข้า เปิดบิลนี้เพื่อแนบสลิป อย่าโอนซ้ำ · ยังไม่ได้โอน ใช้บิลนี้ต่อได้ถึง <span class="nvm-num">{{ $bill->expired_at->format('d/m/Y H:i') }}</span></p>
            @endif
        </div>
        <div class="nvm-alert__side">
            <small>{{ $billHasSlip ? 'ยอดที่ขอเติม' : 'ยอดที่ต้องโอน' }}</small>
            <b class="nvm-num">฿{{ number_format($billHasSlip ? (float) data_get($bill->metadata, 'original_amount', $bill->amount) : (float) $bill->amount, 2) }}</b>
            <small>เปิดบิล →</small>
        </div>
    </a>
@endforeach
