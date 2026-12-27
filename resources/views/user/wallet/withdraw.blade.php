@extends('layouts.user-nova')

@section('title', 'ถอนเงิน')

@php
    // ถอนเงิน — ธีมโนวาเต็ม · ค่าธรรมเนียม/ภาษี/ยอดสุทธิมาจากเซิร์ฟเวอร์ (user.wallet.withdraw.preview) หน้าเว็บไม่คิดเลขเอง
    $nvR = fn ($name) => \Illuminate\Support\Facades\Route::has($name);
    $minAmount = max(1, (float) $feePolicy['min_amount']);
    // ถอนได้จริง = ยอดในกระเป๋า − เงินเก็บปลายทางที่ไรเดอร์ต้องนำส่ง (คิดจากเซิร์ฟเวอร์)
    $maxAmount = min($withdrawable, (float) $feePolicy['max_amount']);
    // ยอดที่ถอนได้ไม่ถึงขั้นต่ำ → ฟอร์มยังโชว์แต่กดส่งไม่ได้ พร้อมบอกเหตุผล
    $canWithdraw = $maxAmount >= $minAmount;
    // 🧾 มียอดค้างชำระ → ถอนไม่ได้จนกว่าจะหักครบ บอกตั้งแต่ก่อนกรอกฟอร์ม
    $debtMessage = $debtMessage ?? null;
    $turnstile = config('turnstile.enabled') && config('turnstile.site_key') && config('turnstile.points.withdrawal_request');
    $last4 = fn ($no) => substr(preg_replace('/[^0-9A-Za-z]/', '', (string) $no), -4);
    // 🏦 (2026-12-21) บัญชีที่เลือกได้ = ยืนยันแล้ว (เมื่อสวิตช์บังคับเปิด) — บัญชีอื่นโชว์สถานะแต่กดเลือกไม่ได้
    $requireVerifiedBank = $requireVerifiedBank ?? true;
    $usable = fn ($m) => ! $requireVerifiedBank || $m->is_verified;
    $usableMethods = $paymentMethods->filter($usable);
    $hasUsable = $usableMethods->isNotEmpty();
    // ส่งไม่ผ่านแล้วกลับมา → เลือกบัญชีเดิม ไม่งั้นใช้บัญชีค่าเริ่มต้น (เฉพาะบัญชีที่เลือกได้)
    $pickedMethod = (string) old('payment_method_id', optional($usableMethods->firstWhere('is_default', true) ?? $usableMethods->first())->id);
    // 💰 (2026-12-26) ตัวเลขใหญ่บนสุดต้องไม่บอกว่า "ถอนได้" ถ้าตอนนี้ยังถอนไม่ได้จริง
    $canSubmit = $canWithdraw && $hasUsable && ! $debtMessage;
    $heroLabel = match (true) {
        ! $canSubmit => 'ยอดใน'.$wallet->type_label.' (ยังถอนไม่ได้)',
        $maxAmount < $withdrawable => 'ถอนได้สูงสุดต่อครั้ง',
        default => 'ถอนได้ตอนนี้',
    };
    [$balInt, $balDec] = explode('.', number_format($canSubmit ? $maxAmount : (float) $wallet->balance, 2));
    // ชื่อบัญชีในหน้าต่างยืนยัน
    $accountText = fn ($m) => match ($m->type) {
        'bank_transfer' => $m->bank_name.' •••• '.$last4($m->account_number).' · '.$m->account_name,
        'promptpay' => 'พร้อมเพย์ •••• '.$last4($m->account_number).' · '.$m->account_name,
        'paypal' => 'PayPal · '.$m->paypal_email,
        default => (string) $m->name,
    };
    $vChip = [
        'verified' => ['nvm-chip--ok', 'ยืนยันแล้ว'],
        'pending' => ['nvm-chip--warn', 'รอตรวจสอบ'],
        'rejected' => ['nvm-chip--bad', 'ไม่ผ่าน'],
        'needs_proof' => ['nvm-chip--warn', 'ยังไม่ได้ส่งรูปหน้าสมุดบัญชี'],
    ];
@endphp

@push('scripts')
@if($turnstile)
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
@endif
@endpush

@section('content')

<section class="nvm-ph" aria-labelledby="nvm-wd-h">
    <div class="nvm-ph__in">
        <div class="nvm-ph__txt">
            @if($nvR('user.wallet.index'))
                <a class="nvm-ph__back" href="{{ route('user.wallet.index') }}"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>กระเป๋าเงิน</a>
            @endif
            <div class="nvm-eyebrow nvm-latin">Withdraw</div>
            <h1 id="nvm-wd-h">ถอนเงินจาก{{ $wallet->type_label }}</h1>
            <p class="nvm-ph__lead">แอดมินตรวจแล้วโอนเป็นรอบ ไม่ใช่โอนทันที · ขอวันนี้ ได้รอบ{{ $payout['next'] }}</p>
            <div data-tour="wallet.withdraw.balance" class="nvm-bal">
                <small>{{ $heroLabel }}</small>
                <b class="nvm-foil nvm-num">฿{{ $balInt }}<span>.{{ $balDec }}</span></b>
                @if($heldForCod > 0)
                    <p>ยอดในกระเป๋า ฿{{ number_format((float) $wallet->balance, 2) }} · กันไว้นำส่งเงินเก็บปลายทาง ฿{{ number_format($heldForCod, 2) }}</p>
                @endif
                @if($pendingAmount > 0)
                    <p>คำขอถอนที่ยังไม่โอน ฿{{ number_format($pendingAmount, 2) }} หักจากกระเป๋าไปแล้ว</p>
                @endif
            </div>
        </div>
        <img class="nvm-ph__art" src="{{ asset('images/nova/wallet/withdraw.webp') }}" alt="" width="200" height="200">
    </div>
</section>

@if($debtMessage)
    <section data-tour="wallet.withdraw.blocked" class="nvm-card nvm-alert" role="status">
        <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg></span>
        <div class="nvm-alert__txt">
            <b>มียอดค้างชำระ ยังถอนเงินไม่ได้</b>
            <p>{{ $debtMessage }}</p>
            @if($nvR('user.wallet.debts'))
                <p><a class="nvm-link" href="{{ route('user.wallet.debts') }}">ดูรายการค้างชำระ →</a></p>
            @endif
        </div>
    </section>
@endif

@if(! $canWithdraw && $paymentMethods->isNotEmpty())
    <section data-tour="wallet.withdraw.blocked" class="nvm-card nvm-alert" role="status">
        <img class="nvm-alert__img" src="{{ asset('images/nova/wallet/scale.webp') }}" alt="" width="58" height="58" loading="lazy">
        <div class="nvm-alert__txt">
            <b>ยอดที่ถอนได้ยังไม่ถึงขั้นต่ำ</b>
            <p>ถอนได้ตั้งแต่ ฿{{ number_format($minAmount, 2) }} ขึ้นไป ตอนนี้ถอนได้ ฿{{ number_format($withdrawable, 2) }}</p>
        </div>
    </section>
@endif

@if($paymentMethods->isNotEmpty() && ! $hasUsable)
    {{-- มีบัญชีแต่ยังไม่มีบัญชีไหนผ่านการยืนยัน → บอกตรง ๆ ว่าทำไมยังถอนไม่ได้ + ทางไปส่งรูป --}}
    <section data-tour="wallet.withdraw.blocked" class="nvm-card nvm-alert" role="status">
        <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg></span>
        <div class="nvm-alert__txt">
            <b>บัญชีรับเงินยังไม่ผ่านการยืนยัน</b>
            <p>ถอนเงินได้เฉพาะบัญชีที่แอดมินตรวจรูปหน้าสมุดบัญชีแล้ว — ส่งรูปหรือดูสถานะได้ที่หน้าบัญชีรับเงิน</p>
            @if($nvR('user.wallet.payment-methods'))
                <p><a class="nvm-link" href="{{ route('user.wallet.payment-methods') }}">ไปหน้าบัญชีรับเงิน →</a></p>
            @endif
        </div>
    </section>
@endif

@if($errors->any() || session('error'))
    <section class="nvm-card nvm-alert nvm-alert--bad" role="alert">
        <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg></span>
        <div class="nvm-alert__txt">
            <b>ถอนเงินไม่สำเร็จ</b>
            @if(session('error'))<p>{{ session('error') }}</p>@endif
            @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    </section>
@endif

<div class="nvm-split">
    <section class="nvm-card nvm-box" aria-labelledby="nvm-wdf-h">
        <div class="nvm-sec-h"><div><small class="nvm-latin">Request</small><h2 id="nvm-wdf-h">แบบฟอร์มถอนเงิน</h2></div></div>

        @if($paymentMethods->isEmpty())
            <div data-tour="wallet.withdraw.blocked" class="nvm-empty">
                <img src="{{ asset('images/nova/wallet/bank.webp') }}" alt="" width="86" height="86" loading="lazy">
                <b>ยังไม่มีบัญชีรับเงิน{{ $hasOtherAccounts ? 'สำหรับ'.$wallet->type_label : '' }}</b>
                {{ $hasOtherAccounts ? 'บัญชีที่มีอยู่ตั้งไว้ให้กระเป๋าใบอื่น ไปติ๊กเลือก'.$wallet->type_label.'ให้บัญชีเดิม หรือเพิ่มบัญชีใหม่' : 'เพิ่มบัญชีธนาคารหรือพร้อมเพย์ก่อน แล้วกลับมาถอนได้ทันที' }}
                @if($nvR('user.wallet.payment-methods'))
                    <div><a class="nvm-btn nvm-btn--gold nvm-btn--sm" href="{{ route('user.wallet.payment-methods') }}"><svg class="nvm-ico"><use href="#nvm-i-plus"/></svg>{{ $hasOtherAccounts ? 'ตั้งค่าบัญชีรับเงิน' : 'เพิ่มบัญชีรับเงิน' }}</a></div>
                @endif
            </div>
        @else
            <form method="POST" action="{{ route('user.wallet.withdraw.submit') }}" class="nvm-form" x-ref="form"
                  x-data="nvmWithdraw({ url: @js(route('user.wallet.withdraw.preview')), wallet: @js($wallet->type), amount: @js((string) old('amount', '')), max: {{ $maxAmount }}, can: @js($canSubmit), method: @js($pickedMethod), accounts: @js($usableMethods->mapWithKeys(fn ($m) => [(string) $m->id => $accountText($m)])) })"
                  @submit.prevent="review()" @pageshow.window="busy = false; asking = false">
                @csrf
                <input type="hidden" name="wallet" value="{{ $wallet->type }}">
                {{-- ยอดที่ลูกค้าเห็นตอนกดยืนยัน — ถ้าเงินในกระเป๋าหรืออัตราเปลี่ยนไปแล้ว ระบบจะให้ดูยอดใหม่ก่อน --}}
                <input type="hidden" name="expected_net_amount" :value="result ? result.net_amount : ''">

                <div data-tour="wallet.withdraw.method" class="nvm-field">
                    <span class="nvm-label" id="nvm-pm-lbl">บัญชีรับเงิน <em>*</em></span>
                    <div class="nvm-opts" role="radiogroup" aria-labelledby="nvm-pm-lbl">
                        @foreach($paymentMethods as $method)
                            @php
                                $canPick = $usable($method);
                                [$vCls, $vTxt] = $vChip[$method->verification_state] ?? $vChip['pending'];
                            @endphp
                            <label class="nvm-opt {{ $canPick ? '' : 'opacity-60 cursor-not-allowed' }}" @if(! $canPick) aria-disabled="true" @endif>
                                <input type="radio" name="payment_method_id" value="{{ $method->id }}" x-model="method" required @checked($canPick && $pickedMethod === (string) $method->id) @disabled(! $canPick)>
                                <img src="{{ asset('images/nova/wallet/'.($method->type === 'promptpay' ? 'qr' : ($method->type === 'paypal' ? 'transfer' : 'bank')).'.webp') }}" alt="" width="44" height="44" loading="lazy">
                                <span>
                                    @if($method->type === 'bank_transfer')
                                        <b>{{ $method->bank_name }}</b>
                                        <small>{{ $method->account_name }} · <span class="nvm-num">•••• {{ $last4($method->account_number) }}</span></small>
                                    @elseif($method->type === 'promptpay')
                                        <b>พร้อมเพย์</b>
                                        <small>{{ $method->account_name }} · <span class="nvm-num">•••• {{ $last4($method->account_number) }}</span></small>
                                    @elseif($method->type === 'paypal')
                                        <b>PayPal</b>
                                        <small>{{ $method->paypal_email }}</small>
                                    @else
                                        <b>{{ $method->name }}</b>
                                    @endif
                                    @if($method->is_default)<span class="nvm-chip nvm-chip--gold">ค่าเริ่มต้น</span>@endif
                                    <span class="nvm-chip {{ $vCls }}">{{ $vTxt }}</span>
                                    @if(! $canPick)
                                        <small>
                                            @if($method->verification_state === 'rejected')
                                                ไม่ผ่านการตรวจ: {{ $method->rejection_reason ?: 'ไม่ระบุเหตุผล' }} — ส่งรูปใหม่ที่หน้าบัญชีรับเงิน
                                            @elseif($method->verification_state === 'needs_proof')
                                                ส่งรูปหน้าสมุดบัญชีที่หน้าบัญชีรับเงินก่อน จึงจะใช้ถอนได้
                                            @else
                                                รอแอดมินตรวจสอบหน้าสมุดบัญชี — ยังเลือกไม่ได้
                                            @endif
                                        </small>
                                    @endif
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @if($nvR('user.wallet.payment-methods'))
                        <span class="nvm-help">บัญชีไม่อยู่ในรายการ? <a class="nvm-link" href="{{ route('user.wallet.payment-methods') }}">จัดการบัญชีรับเงิน</a></span>
                    @endif
                </div>

                <div data-tour="wallet.withdraw.amount" class="nvm-field">
                    <label class="nvm-label" for="wd-amount">จำนวนเงินที่ถอน (บาท) <em>*</em></label>
                    <div class="nvm-amount"><span>฿</span><input id="wd-amount" type="number" name="amount" step="0.01" min="{{ $minAmount }}" max="{{ $maxAmount }}" inputmode="decimal" required class="nvm-input @error('amount') is-bad @enderror" placeholder="0.00" x-model="amount" @input="queue()"></div>
                    @if($canWithdraw)
                        <div class="nvm-picks">
                            <button type="button" @click="amount = String(max); load()">{{ $maxAmount < $withdrawable ? 'ถอนสูงสุด' : 'ถอนทั้งหมด' }} ฿{{ number_format($maxAmount, 2) }}</button>
                        </div>
                        <span class="nvm-help">ขั้นต่ำ ฿{{ number_format($minAmount, 2) }} · สูงสุด ฿{{ number_format($maxAmount, 2) }}</span>
                        <span class="nvm-err" x-show="amt > max" x-cloak>เกินยอดที่ถอนได้ ถอนได้สูงสุด ฿{{ number_format($maxAmount, 2) }}</span>
                    @endif
                </div>

                {{-- สรุปยอดสุทธิ — ตัวเลขจากเซิร์ฟเวอร์ (สูตรเดียวกับตอนสร้างคำขอ) --}}
                <div data-tour="wallet.withdraw.summary" class="nvm-mini" x-show="amt > 0" x-cloak aria-live="polite">
                    <div class="nvm-net" :class="loading ? 'opacity-50' : ''" x-show="result">
                        <small>เงินที่จะเข้าบัญชี</small>
                        <b class="nvm-num" x-text="'฿' + fmt(result?.net_amount)"></b>
                    </div>
                    <dl class="nvm-kv" :class="loading ? 'opacity-50' : ''" x-show="result">
                        <dt>หักจากกระเป๋า</dt><dd class="nvm-num" x-text="'฿' + fmt(result?.amount)"></dd>
                        <dt>ค่าธรรมเนียม</dt><dd class="nvm-num" x-text="cut(result?.fee)"></dd>
                        <dt x-show="lines.length">ภาษีหัก ณ ที่จ่าย</dt><dd class="nvm-num" x-show="lines.length" x-text="cut(result?.tax)"></dd>
                        <dt>เหลือในกระเป๋า</dt><dd class="nvm-num" x-text="'฿' + fmt(result?.balance_after)"></dd>
                        <dt>รอบโอน</dt><dd x-text="result?.payout_date_text"></dd>
                    </dl>
                    <div x-show="result && lines.length" :class="loading ? 'opacity-50' : ''">
                        <span class="nvm-help block mt-2" x-text="result?.tax_note"></span>
                        <template x-for="line in (lines.length > 1 || result?.tax_platform_share > 0 ? lines : [])" :key="line.source">
                            <span class="nvm-help nvm-num block mt-1" x-text="lineText(line)"></span>
                        </template>
                    </div>
                    <span class="nvm-help" x-show="loading && ! result">กำลังคำนวณยอดที่จะได้รับ…</span>
                    <span class="nvm-err" x-show="error" x-text="error" role="alert"></span>
                </div>

                @if($wallet->hasPIN())
                    {{-- PIN เฉพาะกระเป๋าที่ตั้งไว้ — ลูกค้าที่ไม่เคยตั้ง PIN ไม่ต้องกรอก --}}
                    <div class="nvm-field">
                        <label class="nvm-label" for="wd-pin">PIN กระเป๋าเงิน (6 หลัก) <em>*</em></label>
                        <input id="wd-pin" type="password" name="pin" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" autocomplete="off" required class="nvm-input @error('pin') is-bad @enderror" placeholder="••••••">
                        <span class="nvm-help">กรอก PIN เพื่อยืนยันการถอนเงิน</span>
                    </div>
                @endif

                <div class="nvm-field">
                    <label class="nvm-label" for="wd-note">หมายเหตุ (ถ้ามี)</label>
                    <textarea id="wd-note" name="user_note" rows="3" maxlength="500" class="nvm-input" placeholder="ไม่เกิน 500 ตัวอักษร">{{ old('user_note') }}</textarea>
                </div>

                @if($turnstile)
                    <div class="nvm-turnstile">
                        <div class="cf-turnstile" data-sitekey="{{ config('turnstile.site_key') }}" data-theme="{{ config('turnstile.theme') }}" data-size="{{ config('turnstile.size') }}"></div>
                    </div>
                @endif

                <div data-tour="wallet.withdraw.submit" class="nvm-filter__btns">
                    <a href="{{ route('user.wallet.index') }}" class="nvm-btn nvm-btn--line">ยกเลิก</a>
                    <button type="submit" class="nvm-btn nvm-btn--gold" :disabled="! can || busy || loading || amt > max"><svg class="nvm-ico"><use href="#nvm-i-cash"/></svg><span x-text="! can ? 'ยังถอนไม่ได้' : (busy ? 'กำลังส่งคำขอ…' : 'ตรวจยอดและยืนยัน')">ตรวจยอดและยืนยัน</span></button>
                </div>

                {{-- ทวนก่อนส่ง: เงินออกจากกระเป๋าเท่าไร เข้าบัญชีไหน เท่าไร เมื่อไร --}}
                <div class="nvm-modal" :class="{ 'is-open': asking }" x-show="asking" x-cloak x-transition.opacity role="dialog" aria-modal="true" aria-labelledby="nvm-wdc-h" @click.self="if (! busy) asking = false" @keydown.escape.window="if (! busy) asking = false">
                    <div class="nvm-card nvm-modal__box">
                        <h2 id="nvm-wdc-h" tabindex="-1" x-ref="ask">ยืนยันถอนเงิน?</h2>
                        <div class="nvm-net">
                            <small>เงินที่จะเข้าบัญชี</small>
                            <b class="nvm-num" x-text="'฿' + fmt(result?.net_amount)"></b>
                        </div>
                        <dl class="nvm-kv">
                            <dt>เข้าบัญชี</dt><dd x-text="accounts[method] || ''"></dd>
                            <dt>รอบโอน</dt><dd x-text="result?.payout_date_text"></dd>
                            <dt>หักจากกระเป๋า</dt><dd class="nvm-num" x-text="'฿' + fmt(result?.amount)"></dd>
                            <dt>ค่าธรรมเนียม</dt><dd class="nvm-num" x-text="cut(result?.fee)"></dd>
                            <dt x-show="lines.length">ภาษีหัก ณ ที่จ่าย</dt><dd class="nvm-num" x-show="lines.length" x-text="cut(result?.tax)"></dd>
                        </dl>
                        <p class="nvm-note nvm-gap-t"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg><span>ส่งแล้วเงินออกจากกระเป๋าทันที แอดมินตรวจก่อนโอนตามรอบ ระหว่างรอตรวจยกเลิกได้ เงินคืนเข้ากระเป๋าเต็มยอด</span></p>
                        <div class="nvm-filter__btns">
                            <button type="button" class="nvm-btn nvm-btn--line" :disabled="busy" @click="asking = false">แก้ไข</button>
                            <button type="button" class="nvm-btn nvm-btn--gold" :disabled="busy" @click="send()"><span x-text="busy ? 'กำลังส่งคำขอ…' : 'ยืนยันถอนเงิน'">ยืนยันถอนเงิน</span></button>
                        </div>
                    </div>
                </div>
            </form>
        @endif
    </section>

    <div class="nvm-stack">
        <aside data-tour="wallet.withdraw.rules" class="nvm-card nvm-box" aria-labelledby="nvm-rule-h">
            <div class="nvm-sec-h"><div><small class="nvm-latin">Conditions</small><h2 id="nvm-rule-h">เงื่อนไขการถอนเงิน</h2></div></div>
            <ol class="nvm-steps">
                <li>ถอนขั้นต่ำ ฿{{ number_format($minAmount) }}</li>
                <li>ส่งคำขอแล้วเงินออกจากกระเป๋าทันที ระหว่างรอตรวจยกเลิกได้ เงินคืนเข้ากระเป๋าเต็มยอด</li>
                <li><div class="min-w-0 flex-1">{{ $feePolicy['fee_text'] }}</div></li>
                @if($taxPolicy)
                    {{-- ภาษีตามที่มาของเงิน — ที่มาที่มีเงินอยู่ในกระเป๋าขึ้นก่อน --}}
                    {{-- ข้อความทั้งหมดต้องอยู่ในกล่องเดียว: li ของ nvm-steps เป็น flex ลูกหลายตัวจะเรียงเป็นคอลัมน์แคบ --}}
                    <li><div class="min-w-0 flex-1">ภาษีดูจากที่มาของเงินในกระเป๋า
                        @foreach($taxPolicy as $rule)
                            <span class="nvm-help block mt-1"><b>{{ $rule['label'] }}@if($rule['is_yours']) (มีในกระเป๋าคุณ)@endif</b> — {{ $rule['reason'] }}</span>
                        @endforeach
                        <span class="nvm-help block mt-1">{{ $taxMixedNote }}</span>
                    </div></li>
                @endif
                <li><div class="min-w-0 flex-1">{{ $wallet->type_label }}โอนเข้าบัญชี{{ $payout['text'] }}<span class="nvm-help block mt-1">{{ $payout['cutoff'] }}</span></div></li>
                <li>ชื่อบัญชีรับเงินต้องตรงกับชื่อที่ยืนยันตัวตน (KYC)</li>
                @if($requireVerifiedBank)
                    <li>ถอนได้เฉพาะบัญชีที่แอดมินยืนยันหน้าสมุดบัญชีแล้ว</li>
                @endif
                {{-- (2026-10-29) เดิมเขียน "รีเซ็ตได้ที่หน้าโปรไฟล์" แต่หน้าเว็บไม่มีที่ตั้ง/รีเซ็ต PIN — รีเซ็ตได้ทางแอดมินเท่านั้น --}}
                <li>เก็บ PIN เป็นความลับ · ลืม PIN แจ้งฝ่ายสนับสนุนเพื่อรีเซ็ต</li>
                <li>พบปัญหาการถอนเงิน ติดต่อฝ่ายสนับสนุน</li>
            </ol>
        </aside>
        @if($nvR('user.wallet.withdrawals'))
            <a data-tour="wallet.withdraw.requests" class="nvm-card nvm-alert nvm-alert--info" href="{{ route('user.wallet.withdrawals') }}">
                <img class="nvm-alert__img" src="{{ asset('images/nova/wallet/hourglass.webp') }}" alt="" width="58" height="58" loading="lazy">
                <div class="nvm-alert__txt">
                    <b>คำขอถอนเงินของฉัน</b>
                    <p>ดูสถานะ รอบโอน หรือยกเลิกคำขอที่ยังรอตรวจ</p>
                </div>
                <div class="nvm-alert__side"><small>ดูทั้งหมด →</small></div>
            </a>
        @endif
    </div>
</div>

@push('scripts')
<script>
    // ถอนเงิน: ถามค่าธรรมเนียม/ภาษี/ยอดสุทธิจากเซิร์ฟเวอร์ (หน้าเว็บไม่คิดเลขเอง) + กันกดส่งซ้ำ
    document.addEventListener('alpine:init', function () {
        window.Alpine.data('nvmWithdraw', function (o) {
            return {
                amount: o.amount,
                max: o.max,
                can: o.can,
                method: o.method,
                accounts: o.accounts,
                busy: false,
                asking: false,
                result: null,
                error: '',
                loading: false,
                timer: null,
                seq: 0,
                init() { if (this.amt > 0) this.load(); },
                get amt() { var a = parseFloat(this.amount); return isNaN(a) || a <= 0 ? 0 : a; },
                get lines() { return (this.result && this.result.tax_breakdown) || []; },
                fmt(n) { return Number(n || 0).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
                cut(n) { return Number(n) > 0 ? '-฿' + this.fmt(n) : 'ไม่มี'; },
                lineText(l) {
                    return l.label + ' ฿' + this.fmt(l.amount)
                        + (l.rate > 0 ? ' หักภาษี ' + l.rate + '% = ฿' + this.fmt(l.tax) : ' ไม่หักภาษี')
                        + (l.platform_share > 0 ? ' (แพลตฟอร์มออกให้อีก ฿' + this.fmt(l.platform_share) + ')' : '');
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
                        const res = await fetch(o.url + '?wallet=' + encodeURIComponent(o.wallet) + '&amount=' + encodeURIComponent(this.amount), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                        const json = await res.json().catch(() => ({}));
                        if (seq !== this.seq) return; // พิมพ์ยอดใหม่ไปแล้ว → ทิ้งคำตอบเก่า
                        if (! res.ok || ! json.success) {
                            this.result = null;
                            this.error = json.message || 'คำนวณยอดที่จะได้รับไม่สำเร็จ กรุณาลองใหม่';
                            return;
                        }
                        this.result = json.data;
                        this.error = (json.data.errors || [])[0] || '';
                    } catch (e) {
                        if (seq !== this.seq) return;
                        this.result = null;
                        this.error = 'เชื่อมต่อไม่ได้ กรุณาลองใหม่';
                    } finally {
                        if (seq === this.seq) this.loading = false;
                    }
                },
                // กดปุ่มหลัก = เปิดหน้าต่างทวนยอดก่อนเสมอ (กด Enter ตอนยอดใหม่ยังไม่มา → รอยอดจริงจากเซิร์ฟเวอร์ก่อน)
                async review() {
                    if (this.busy || this.asking || ! this.can) return;
                    if (! this.result || this.loading) await this.load();
                    if (! this.result || this.loading || ! this.result.can_submit) return;
                    this.asking = true;
                    setTimeout(() => this.$refs.ask.focus(), 60); // x-show แสดงกล่องช้ากว่า $nextTick
                },
                send() {
                    if (this.busy || ! this.asking || ! this.result || ! this.result.can_submit) return;
                    this.busy = true;
                    this.$nextTick(() => this.$refs.form.submit());
                },
            };
        });
    });
</script>
@endpush
@endsection
