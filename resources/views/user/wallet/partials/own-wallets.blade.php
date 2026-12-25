{{--
 | กระเป๋าแยกตามที่มาของเงิน: ส่วนตัว · ร้านตลาดไทยพร้อม · ร้าน e-commerce (หน้ากระเป๋าเงินสมาชิก)
 | ตัวแปร: $wallet (ส่วนตัว), $ownWallets (WalletService::ownWalletCards) — POST user.wallet.move {from, to, move_amount, move_pin}
 --}}
@php
    $owR = fn ($name, $params = []) => \Illuminate\Support\Facades\Route::has($name) ? route($name, $params) : null;
    $owLook = [
        'personal' => ['img' => 'wallet', 'en' => 'Personal', 'manage' => null, 'text' => null],
        'market' => ['img' => 'basket', 'en' => 'Thaiphrom market', 'manage' => $owR('taladsod.seller.dashboard'), 'text' => 'จัดการร้านตลาดไทยพร้อม'],
        'shop' => ['img' => 'store', 'en' => 'E-commerce', 'manage' => auth()->user()?->hasRole(['seller']) ? $owR('seller.wallet.index') : null, 'text' => 'กระเป๋าหลังร้าน e-commerce'],
    ];
    $owLabels = collect($ownWallets)->pluck('label', 'type')->all();
    $owTotal = collect($ownWallets)->sum('balance');
    // ค่าที่กรอกค้างไว้ (ย้ายไม่ผ่าน) — ไม่มี = จากกระเป๋าร้านใบแรกเข้าส่วนตัว
    $owTypes = array_keys($owLabels);
    $owFrom = in_array(old('from'), $owTypes, true) ? old('from') : ($owTypes[1] ?? 'personal');
    $owTo = in_array(old('to'), $owTypes, true) && old('to') !== $owFrom ? old('to') : 'personal';
@endphp
<section aria-labelledby="nvm-ow-h" data-tour="wallet.index.shop">
    <div class="nvm-sec-h">
        <div><small class="nvm-latin">My wallets</small><h2 id="nvm-ow-h">กระเป๋าแยกตามร้าน</h2></div>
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
                <p>{{ $card['description'] }}@if($card['pending'] > 0)<br>รอโอนเข้าบัญชี <span class="nvm-num">฿{{ number_format($card['pending'], 2) }}</span>@endif</p>
                <div class="nvm-ow__acts">
                    @if($card['balance'] > 0)
                        <a class="nvm-btn nvm-btn--gold nvm-btn--sm" href="{{ route('user.wallet.withdraw', $card['type'] === 'personal' ? [] : ['wallet' => $card['type']]) }}" aria-label="ถอนเงินจาก{{ $card['label'] }}"><svg class="nvm-ico"><use href="#nvm-i-cash"/></svg>ถอนเงิน</a>
                    @endif
                    @if($look['manage'])
                        <a class="nvm-btn nvm-btn--line nvm-btn--sm" href="{{ $look['manage'] }}">{{ $look['text'] }}</a>
                    @endif
                </div>
            </article>
        @endforeach
    </div>

    <details class="nvm-card nvm-box nvm-gap-t" @if($errors->hasAny(['from', 'to', 'move_amount', 'move_pin']) || old('move_amount')) open @endif>
        <summary class="nvm-ow__sum"><svg class="nvm-ico"><use href="#nvm-i-swap"/></svg>ย้ายเงินระหว่างกระเป๋าของฉัน</summary>
        <form method="POST" action="{{ route('user.wallet.move') }}" class="nvm-form nvm-gap-t"
              x-data="{ busy: false, from: @js($owFrom), to: @js($owTo), types: @js($owTypes) }"
              x-effect="if (from === to) to = types.find((t) => t !== from)"
              @submit="busy = true" @pageshow.window="busy = false">
            @csrf
            <div class="nvm-ow__pair">
                <div class="nvm-field">
                    <label class="nvm-label" for="mv-from">จาก</label>
                    <select id="mv-from" name="from" class="nvm-input" x-model="from" required>
                        @foreach($owLabels as $type => $label)
                            <option value="{{ $type }}" @selected($owFrom === $type)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="nvm-field">
                    <label class="nvm-label" for="mv-to">ไป</label>
                    <select id="mv-to" name="to" class="nvm-input" x-model="to" required>
                        @foreach($owLabels as $type => $label)
                            <option value="{{ $type }}" :disabled="from === @js($type)" @selected($owTo === $type)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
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
            <span class="nvm-help">ไม่มีค่าธรรมเนียม · ทุกใบใช้ PIN เดียวกัน · ภาษีตอนถอนยังคิดตามที่มาเดิมของเงิน</span>
            <button type="submit" class="nvm-btn nvm-btn--line" :disabled="busy">ย้ายเงิน</button>
        </form>
    </details>
</section>
