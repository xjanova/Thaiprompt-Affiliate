{{-- กระเป๋าร้านค้า / กระเป๋าไรเดอร์ บนหน้ากระเป๋าเงินสมาชิก · ตัวแปร: $own (Wallet) --}}
@php
    $isRiderWallet = $own->isRider();
@endphp
<section class="nvm-card nvm-box" aria-labelledby="nvm-own-{{ $own->type }}" data-tour="wallet.index.{{ $own->type }}">
    <div class="nvm-sec-h">
        <div><small class="nvm-latin">{{ $isRiderWallet ? 'Rider wallet' : 'Shop wallet' }}</small><h2 id="nvm-own-{{ $own->type }}">{{ $own->type_label }}</h2></div>
        <b class="nvm-num">฿{{ number_format((float) $own->balance, 2) }}</b>
    </div>
    <p class="nvm-help">{{ $isRiderWallet ? 'รายได้ค่าส่งและเงินประกันอยู่ใบนี้' : 'เงินจากการขายของร้านเข้าใบนี้' }} แยกจากกระเป๋าส่วนตัว ย้ายเงินข้ามใบไม่ได้ · ใช้ PIN เดียวกัน</p>
    <p class="nvm-help">รอบโอน: {{ \App\Support\Wallet\PayoutRound::text($own->type) }} · ไม่มีค่าธรรมเนียมการถอน</p>
    <div class="nvm-filter__btns nvm-gap-t">
        @if((float) $own->balance > 0)
            <a class="nvm-btn nvm-btn--gold nvm-btn--sm" href="{{ route('user.wallet.withdraw', ['wallet' => $own->type]) }}"><svg class="nvm-ico"><use href="#nvm-i-cash"/></svg>ถอนเงิน</a>
        @endif
        <a class="nvm-btn nvm-btn--line nvm-btn--sm" href="{{ route('user.wallet.topup', ['wallet' => $own->type]) }}"><svg class="nvm-ico"><use href="#nvm-i-plus"/></svg>เติมเงิน</a>
        <a class="nvm-btn nvm-btn--line nvm-btn--sm" href="{{ route('user.wallet.transactions', ['wallet' => $own->type]) }}"><svg class="nvm-ico"><use href="#nvm-i-history"/></svg>ประวัติ</a>
    </div>
</section>
