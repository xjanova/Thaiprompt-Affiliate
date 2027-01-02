{{--
 | กระเป๋าแยกตามที่มาของเงิน: ส่วนตัว · ร้านตลาดไทยพร้อม · ร้าน e-commerce · ไรเดอร์ (หน้ากระเป๋าเงินสมาชิก)
 | ตัวแปร: $wallet (ส่วนตัว), $ownWallets (WalletService::ownWalletCards), $moveSources + $moveFeeText (OwnWalletTransferService)
 --}}
@php
    $owR = fn ($name, $params = []) => \Illuminate\Support\Facades\Route::has($name) ? route($name, $params) : null;
    $owLook = [
        'personal' => ['img' => 'wallet', 'en' => 'Personal', 'manage' => null, 'text' => null],
        'market' => ['img' => 'basket', 'en' => 'Thaiphrom market', 'manage' => $owR('taladsod.seller.dashboard'), 'text' => 'จัดการร้านตลาดไทยพร้อม'],
        'shop' => ['img' => 'store', 'en' => 'E-commerce', 'manage' => auth()->user()?->hasRole(['seller']) ? $owR('seller.wallet.index') : null, 'text' => 'กระเป๋าหลังร้าน e-commerce'],
        'rider' => ['img' => 'scooter', 'en' => 'Rider', 'manage' => $owR('user.rider.earnings'), 'text' => 'รายได้ไรเดอร์'],
    ];
    $owTotal = collect($ownWallets)->sum('balance');
    // เปิดฟอร์มย้ายเงินให้เลยเมื่อมาจากปุ่มหน้าอื่น (?move=shop) หรือส่งไม่ผ่านแล้วกลับมา
    $owWanted = old('move_from', request()->query('move'));
    $owOpen = is_string($owWanted) && isset($moveSources[$owWanted]);
@endphp
<section aria-labelledby="nvm-ow-h" data-tour="wallet.index.shop"
    @if($moveSources) x-data="nvmOwnMove({ url: @js(route('user.wallet.move.preview')), sources: @js($moveSources), from: @js($owOpen ? $owWanted : array_key_first($moveSources)), amount: @js((string) old('move_amount', '')), open: @js($owOpen) })" @endif>
    <div class="nvm-sec-h">
        <div><small class="nvm-latin">My wallets</small><h2 id="nvm-ow-h">กระเป๋าของฉันแต่ละใบ</h2></div>
        <small>รวมทุกใบ <b class="nvm-num">฿{{ number_format($owTotal, 2) }}</b></small>
    </div>
    <div class="nvm-ow">
        @foreach($ownWallets as $card)
            @php($look = $owLook[$card['type']])
            <article class="nvm-card nvm-ow__card nvm-ow__card--{{ $card['type'] }}">
                <div class="nvm-ow__top">
                    <img src="{{ asset('images/nova/icons/'.$look['img'].'.webp') }}" alt="" width="54" height="54" loading="lazy">
                    <div><h3>{{ $card['label'] }}</h3><small class="nvm-latin">{{ $look['en'] }}</small></div>
                </div>
                <b class="nvm-ow__amt nvm-num">฿{{ number_format($card['balance'], 2) }}</b>
                <p>{{ $card['description'] }}@if($card['pending'] > 0)<br>รอโอนเข้าบัญชี <span class="nvm-num">฿{{ number_format($card['pending'], 2) }}</span>@endif @if(($card['held'] ?? 0) > 0)<br>ล็อกไว้ <span class="nvm-num">฿{{ number_format($card['held'], 2) }}</span> ยังไม่ตัด@endif<br>รอบโอน: {{ \App\Support\Wallet\PayoutRound::text($card['type']) }}</p>
                <div class="nvm-ow__acts">
                    @if($card['balance'] > 0)
                        <a class="nvm-btn nvm-btn--gold nvm-btn--sm" href="{{ route('user.wallet.withdraw', $card['type'] === 'personal' ? [] : ['wallet' => $card['type']]) }}" aria-label="ถอนเงินจาก{{ $card['label'] }}"><svg class="nvm-ico"><use href="#nvm-i-cash"/></svg>ถอนเงิน</a>
                    @endif
                    @if(isset($moveSources[$card['type']]))
                        <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" @click="show(@js($card['type']))" aria-label="ย้ายเงินจาก{{ $card['label'] }}เข้ากระเป๋าส่วนตัว"><svg class="nvm-ico"><use href="#nvm-i-swap"/></svg>ย้ายเข้าส่วนตัว</button>
                    @endif
                    <a class="nvm-btn nvm-btn--line nvm-btn--sm" href="{{ route('user.wallet.topup', $card['type'] === 'personal' ? [] : ['wallet' => $card['type']]) }}" aria-label="เติมเงินเข้า{{ $card['label'] }}"><svg class="nvm-ico"><use href="#nvm-i-plus"/></svg>เติมเงิน</a>
                    <a class="nvm-btn nvm-btn--line nvm-btn--sm" href="{{ route('user.wallet.transactions', $card['type'] === 'personal' ? [] : ['wallet' => $card['type']]) }}" aria-label="ประวัติ{{ $card['label'] }}"><svg class="nvm-ico"><use href="#nvm-i-history"/></svg>ประวัติ</a>
                    @if($look['manage'])
                        <a class="nvm-btn nvm-btn--line nvm-btn--sm" href="{{ $look['manage'] }}">{{ $look['text'] }}</a>
                    @endif
                </div>
            </article>
        @endforeach
    </div>

    @if($moveSources)
        @include('user.wallet.partials.own-move')
    @endif

    <p class="nvm-help nvm-gap-t">ถอนเข้าบัญชีหรือเติมเงินแยกใบ · ย้ายได้ทางเดียวคือเข้ากระเป๋าส่วนตัว ({{ $moveFeeText }}) · ทุกใบใช้ PIN เดียวกัน · {{ \App\Support\Wallet\PayoutRound::CUTOFF_TEXT }}</p>
</section>
