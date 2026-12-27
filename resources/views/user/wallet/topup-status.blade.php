{{--
    สถานะรายการเติมเงิน (ธีมโนวาเต็ม) — รอ/กำลังตรวจ ระบบเช็คซ้ำให้อัตโนมัติจนสำเร็จหรือหมดอายุ
--}}
@extends('layouts.user-nova')

@section('title', 'สถานะการเติมเงิน')

@php
    $nvR = fn ($name) => \Illuminate\Support\Facades\Route::has($name);
    $st = $transaction->status;
    $expired = ! $transaction->isCompleted() && $transaction->isExpired();
    $meta = [
        'completed' => ['ชำระเงินสำเร็จ', 'ok', 'deposit', 'เงินเข้ากระเป๋าเรียบร้อยแล้ว'],
        'processing' => ['กำลังตรวจสอบการชำระ', 'info', 'hourglass', 'ระบบกำลังยืนยันยอด หน้านี้อัปเดตเองเมื่อเสร็จ'],
        'pending' => ['รอการชำระเงิน', 'warn', 'hourglass', 'ยังไม่ได้รับการชำระสำหรับรายการนี้'],
        'failed' => ['ชำระเงินไม่สำเร็จ', 'bad', 'empty', 'รายการนี้ไม่สำเร็จ ลองสร้างรายการใหม่'],
        'cancelled' => ['ยกเลิกแล้ว', 'bad', 'empty', 'รายการนี้ถูกยกเลิก'],
    ];
    [$label, $tone, $art, $lead] = $meta[$st] ?? [$st, 'info', 'hourglass', ''];
    if ($expired && in_array($st, ['pending', 'processing'], true)) {
        [$label, $tone, $art, $lead] = ['รายการหมดอายุ', 'bad', 'empty', 'เลยเวลาชำระแล้ว หากโอนไปแล้วแจ้งฝ่ายสนับสนุนพร้อมรหัสรายการ'];
    }
    $methodLabels = ['promptpay' => 'พร้อมเพย์', 'bank_transfer' => 'โอนธนาคาร', 'bank_transfer_slip' => 'โอนธนาคาร (แนบสลิป)', 'credit_card' => 'บัตรเครดิต', 'pending' => 'ยังไม่เลือก'];
    $payAmount = (float) $transaction->amount;
    $creditAmount = (float) data_get($transaction->metadata, 'original_amount', $payAmount);
    $satang = round($payAmount - $creditAmount, 2);
    $walletLabel = \App\Models\Wallet::typeLabel(\App\Support\Wallet\TopupWallet::of($transaction));
    $isOpen = in_array($st, ['pending', 'processing'], true);
    $live = $isOpen && ! $expired;
    $isBank = $transaction->payment_method === 'bank_transfer';
    $isSlip = $transaction->payment_method === 'bank_transfer_slip';

    // 🏦 (2026-12-25) บิลที่ยังรอเงินเข้า — บอกให้โอนก่อน ไม่ใช่ "กำลังตรวจสอบ"
    if ($live && ($isBank || $transaction->payment_method === 'promptpay')) {
        [$label, $tone, $art, $lead] = ['รอรับยอดโอน', 'warn', 'hourglass', $satang > 0
            ? 'โอนตามยอดนี้ให้ตรงทุกสตางค์ อย่าปัดเศษ'
            : 'โอนตามยอดนี้ เงินเข้าแล้วหน้านี้อัปเดตเอง'];
    }
    if ($expired && $isBank && $isOpen) {
        $lead = 'เลยเวลาชำระแล้ว ถ้าโอนไปแล้ว แนบสลิปด้านล่างได้เลย ไม่ต้องโอนซ้ำ';
    }

    // 💸 (2026-12-26) ตัวเลขใหญ่สุด = เงินที่ต้องโอนจริง · เดิมโชว์ยอดเข้ากระเป๋า ลูกค้าจึงโอนไม่ครบเศษสตางค์
    $toPay = $live && ! $isSlip && $transaction->payment_method !== 'pending';
    [$heroLabel, $heroAmount] = match (true) {
        $toPay => [$isBank || $transaction->payment_method === 'promptpay' ? 'ยอดที่ต้องโอน' : 'ยอดที่ต้องชำระ', $payAmount],
        $st === 'completed' => ['ยอดเข้า'.$walletLabel, $creditAmount],
        default => ['ยอดที่ขอเติม', $creditAmount],
    };

    // 🧾 สลิปของบิลนี้ — แนบเพิ่มในบิลเดิมได้ตลอดที่บิลยังเปิด (โอนเพิ่ม/แนบผิดใบ)
    $slips = $slips ?? [];
    $maxSlips = \App\Support\Wallet\TopupSlips::MAX;
    $slipsFull = count($slips) >= $maxSlips;
    $canAttachSlip = ($isBank || $isSlip) && $isOpen && ! $slipsFull && $nvR('user.wallet.topup.slip');

    // 🧾 (2026-12-21) บิลโอนธนาคาร + แนบสลิป — ระบบตรวจ SlipOK เอง ไม่หมดอายุ
    $slipDecision = $slipCheck['decision'] ?? null;
    $needsNewSlip = $isSlip && $isOpen && $slipDecision === 'duplicate';
    if ($isSlip && $isOpen) {
        [$label, $tone, $art, $lead] = match (true) {
            $needsNewSlip => ['สลิปนี้ใช้ไปแล้ว', 'bad', 'empty', $slipMessage],
            (bool) $slipDecision => ['รอแอดมินตรวจสลิป', 'warn', 'hourglass', ($slipMessage ?? 'แอดมินจะตรวจสอบและเติมเงินให้ภายใน 24 ชั่วโมง').' ระหว่างนี้ไม่ต้องโอนซ้ำ'],
            default => ['กำลังตรวจสลิปอัตโนมัติ', 'info', 'hourglass', 'ได้รับสลิปแล้ว ระบบกำลังตรวจกับธนาคาร หน้านี้อัปเดตเองเมื่อเสร็จ ไม่ต้องโอนซ้ำ'],
        };
        // เช็คซ้ำเฉพาะระหว่างรอผลตรวจอัตโนมัติ — ส่งให้แอดมินแล้วไม่ต้องเช็คถี่
        $live = ! $slipDecision;
    }

    // 💰 เติมเงินไปแล้วแต่ยังมีสลิปใบอื่น/ยอดเกินที่แอดมินยังไม่ได้จัดการ
    $overpay = (array) data_get($transaction->metadata, 'overpay', []);
    $otherSlips = $st === 'completed' && empty($overpay['resolved_at']) ? (int) ($overpay['other_slips'] ?? 0) : 0;
    if ($isSlip && $st === 'failed') {
        $lead = 'แอดมินปฏิเสธรายการนี้'.($transaction->notes ? ': '.$transaction->notes : '').' — หากมีข้อสงสัยติดต่อฝ่ายสนับสนุน';
    }
@endphp

@section('content')

<section class="nvm-ph" aria-labelledby="nvm-ts-h">
    <div class="nvm-ph__in">
        <div data-tour="wallet.topup-status.state" class="nvm-ph__txt">
            @if($nvR('user.wallet.index'))
                <a class="nvm-ph__back" href="{{ route('user.wallet.index') }}"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>กระเป๋าเงิน</a>
            @endif
            <div class="nvm-eyebrow nvm-latin">Top up status</div>
            <h1 id="nvm-ts-h">{{ $label }}</h1>
            <p class="nvm-ph__lead">{{ $lead }}</p>
            @if($toPay)
                {{-- สตางค์ตัวเท่ากันกับบาท — เศษคือส่วนที่ลูกค้าพลาดบ่อยที่สุด --}}
                <div class="nvm-bal nvm-bal--pay" x-data>
                    <small>{{ $heroLabel }}</small>
                    <b class="nvm-foil nvm-num">฿{{ number_format($heroAmount, 2) }}</b>
                    <button type="button" class="nvm-btn nvm-btn--gold" @click="nvmCopy(@js(number_format($heroAmount, 2, '.', '')), 'คัดลอกยอดแล้ว')"><svg class="nvm-ico"><use href="#nvm-i-copy"/></svg>คัดลอกยอด</button>
                    <p>เข้า{{ $walletLabel }} ฿{{ number_format($creditAmount, 2) }}@if($satang > 0) · เศษ ฿{{ number_format($satang, 2) }} ใช้บอกว่าเป็นยอดของคุณ ไม่เข้ากระเป๋า@endif</p>
                </div>
            @else
                <div class="nvm-bal">
                    <small>{{ $heroLabel }}</small>
                    @php [$cInt, $cDec] = explode('.', number_format($heroAmount, 2)); @endphp
                    <b class="nvm-foil nvm-num">฿{{ $cInt }}<span>.{{ $cDec }}</span></b>
                </div>
            @endif
        </div>
        <img class="nvm-ph__art" src="{{ asset('images/nova/wallet/'.$art.'.webp') }}" alt="" width="200" height="200">
    </div>
</section>

<div class="nvm-split" @if($live) x-data="nvmTopupWatch(@js(route('user.wallet.topup.check', $transaction->transaction_id)), @js(optional($transaction->expired_at)->toIso8601String()), @js($isSlip))" @endif>
    <div class="nvm-stack">
    @if($otherSlips > 0)
        <section class="nvm-card nvm-alert nvm-alert--info" role="status">
            <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg></span>
            <div class="nvm-alert__txt">
                <b>ยังมีสลิปอีก {{ $otherSlips }} ใบที่แอดมินกำลังตรวจ</b>
                <p>ไม่ต้องแนบสลิปเดิมในรายการใหม่ ถ้าเป็นเงินที่โอนเพิ่ม แอดมินจะจัดการให้</p>
            </div>
        </section>
    @endif

    @if(! empty($companyAccount) || $canAttachSlip || $slips)
    <section class="nvm-card nvm-box" aria-labelledby="nvm-tsb-h">
        <div class="nvm-sec-h">
            <div><small class="nvm-latin">Bank transfer</small><h2 id="nvm-tsb-h">{{ $slips ? 'สลิปที่แนบแล้ว '.count($slips).' ใบ' : (empty($companyAccount) ? 'แนบสลิปการโอน' : 'โอนเข้าบัญชีนี้') }}</h2></div>
        </div>
        @if(! empty($companyAccount))
            {{-- 🏦 บิลโอนธนาคาร — บัญชีบริษัท + ยอดตรงทุกสตางค์ --}}
            <div data-tour="wallet.topup-status.bank">
                @include('user.wallet.partials.company-account', ['account' => $companyAccount, 'amount' => $payAmount, 'qr' => $companyQr ?? null])
            </div>
        @endif
        @if($slips)
            <ul class="nvm-slips">
                @foreach(array_reverse($slips) as $slip)
                    <li>
                        <b>ใบที่ {{ $slip['no'] }} <small class="nvm-num">แนบ {{ $slip['at']->format('d/m/Y H:i') }}</small></b>
                        {{-- บิลปิดแล้ว: ข้อความ "แอดมินจะตรวจ…" ไม่จริงอีกต่อไป เหลือเฉพาะใบที่ตรวจผ่าน --}}
                        @if($isOpen || $slip['approved'])<span>{{ $slip['message'] }}</span>@endif
                    </li>
                @endforeach
            </ul>
        @endif
        @if($canAttachSlip)
            {{-- 🧾 โอนยอดไม่ตรง โอนเพิ่ม หรือแนบผิดใบ → แนบสลิปกับบิลใบเดิม ไม่ต้องสร้างรายการใหม่ --}}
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
        @elseif($isSlip && $isOpen && $slipsFull)
            <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg><span>แนบครบ {{ $maxSlips }} ใบแล้ว ถ้ามีข้อมูลเพิ่ม แจ้งฝ่ายสนับสนุนพร้อมรหัสรายการ</span></p>
        @endif
    </section>
    @endif

    <section class="nvm-card nvm-box" aria-labelledby="nvm-tsd-h">
        <div class="nvm-sec-h">
            <div><small class="nvm-latin">Details</small><h2 id="nvm-tsd-h">รายละเอียดรายการ</h2></div>
            <span class="nvm-chip nvm-chip--{{ $tone }}">{{ $label }}</span>
        </div>
        <dl data-tour="wallet.topup-status.detail" class="nvm-kv">
            <dt>รหัสรายการ</dt><dd class="nvm-num">{{ $transaction->transaction_id }}</dd>
            <dt>{{ $toPay ? $heroLabel : ($st === 'completed' && ! $isSlip ? 'ยอดที่ชำระ' : 'ยอดในบิล') }}</dt><dd class="nvm-num">฿{{ number_format($payAmount, 2) }}</dd>
            @if($satang > 0 && $satang < 1)
                {{-- 🐛 (2026-10-29) เดิมโชว์แค่ยอดที่มีสตางค์จับคู่ (เช่น 500.37) แต่เข้ากระเป๋าจริง 500 ลูกค้าเข้าใจว่าเงินหาย --}}
                <dt>เศษสตางค์จับคู่ (ไม่เข้ากระเป๋า)</dt><dd class="nvm-num">฿{{ number_format($satang, 2) }}</dd>
            @endif
            <dt>ช่องทาง</dt><dd>{{ $methodLabels[$transaction->payment_method] ?? $transaction->payment_method }}</dd>
            <dt>สร้างเมื่อ</dt><dd class="nvm-num">{{ $transaction->created_at->format('d/m/Y H:i') }}</dd>
            @if($transaction->paid_at)
                <dt>ชำระเมื่อ</dt><dd class="nvm-num">{{ $transaction->paid_at->format('d/m/Y H:i') }}</dd>
            @elseif($transaction->expired_at)
                <dt>หมดอายุ</dt><dd class="nvm-num">{{ $transaction->expired_at->format('d/m/Y H:i') }}</dd>
            @endif
            <dt class="nvm-kv__total">{{ $st === 'completed' ? 'เข้า' : 'จะเข้า' }}{{ $walletLabel }}</dt><dd class="nvm-num nvm-kv__total">฿{{ number_format($creditAmount, 2) }}</dd>
        </dl>
        @if($live)
            <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-clock"/></svg><span x-text="left !== null ? 'เช็คสถานะอัตโนมัติ · เหลือเวลา ' + clock : 'เช็คสถานะอัตโนมัติทุก 5 วินาที'">เช็คสถานะอัตโนมัติทุก 5 วินาที</span></p>
        @endif
        <div data-tour="wallet.topup-status.actions" class="nvm-filter__btns nvm-gap-t">
            @if($st === 'pending' && ! $expired && ! $isSlip && $nvR('user.wallet.topup.payment'))
                <a class="nvm-btn nvm-btn--gold" href="{{ route('user.wallet.topup.payment', $transaction->transaction_id) }}"><svg class="nvm-ico"><use href="#nvm-i-card"/></svg>ชำระเงินต่อ</a>
            @elseif(($expired || in_array($st, ['failed', 'cancelled'], true)) && $nvR('user.wallet.topup'))
                <a class="nvm-btn {{ $canAttachSlip ? 'nvm-btn--line' : 'nvm-btn--gold' }}" href="{{ route('user.wallet.topup') }}"><svg class="nvm-ico"><use href="#nvm-i-plus"/></svg>{{ $canAttachSlip ? 'ยังไม่ได้โอน สร้างใหม่' : 'สร้างรายการใหม่' }}</a>
            @endif
            @if($nvR('user.wallet.index'))
                <a class="nvm-btn nvm-btn--line" href="{{ route('user.wallet.index') }}"><svg class="nvm-ico"><use href="#nvm-i-wallet"/></svg>กระเป๋าเงิน</a>
            @endif
        </div>
    </section>
    </div>

    <aside data-tour="wallet.topup-status.help" class="nvm-card nvm-box" aria-labelledby="nvm-tsh-h">
        <div class="nvm-sec-h"><div><small class="nvm-latin">Need help?</small><h2 id="nvm-tsh-h">{{ $isOpen ? 'ยอดยังไม่เข้า?' : 'รายการนี้ปิดแล้ว' }}</h2></div></div>
        <ol class="nvm-steps">
            @if($transaction->isCompleted())
                <li>ดูยอดเงินเข้าได้ที่ประวัติธุรกรรมในกระเป๋าเงิน</li>
                <li><div class="min-w-0 flex-1">โอนเกินหรือโอนซ้ำ แจ้งฝ่ายสนับสนุนพร้อมสลิปและรหัส <span class="nvm-num">{{ $transaction->transaction_id }}</span></div></li>
            @elseif(! $isOpen)
                <li><div class="min-w-0 flex-1">โอนเงินไปแล้ว ไม่ต้องโอนซ้ำ แจ้งฝ่ายสนับสนุนพร้อมสลิปและรหัส <span class="nvm-num">{{ $transaction->transaction_id }}</span></div></li>
                <li>ยังไม่ได้โอน สร้างรายการใหม่ได้ที่หน้าฝากเงิน</li>
            @elseif($isSlip)
                <li>ระบบตรวจสลิปกับธนาคารอัตโนมัติ ผ่านแล้วเงินเข้าทันที</li>
                <li>ถ้าตรวจอัตโนมัติไม่ได้ แอดมินตรวจและอนุมัติภายใน 24 ชั่วโมง</li>
                <li>ระหว่างรอ ไม่ต้องโอนซ้ำและไม่ต้องสร้างรายการใหม่ ถ้าโอนเพิ่มไปแล้ว แนบสลิปเพิ่มในรายการนี้</li>
            @elseif($isBank)
                <li>โอนแล้ว แนบสลิปในหน้านี้ ระบบตรวจกับธนาคารให้อัตโนมัติ</li>
                <li>โอนยอดไม่ตรง ไม่ต้องโอนซ้ำ แนบสลิปใบที่โอนไปแล้วได้เลย</li>
                @if($expired)
                    <li>ยังไม่ได้โอน สร้างรายการใหม่ได้ที่หน้าฝากเงิน</li>
                @else
                    <li><div class="min-w-0 flex-1">ปิดหน้านี้ได้ กลับมาเปิดต่อจากหน้าฝากเงิน รหัสรายการ <span class="nvm-num">{{ $transaction->transaction_id }}</span></div></li>
                @endif
            @else
            <li>ตรวจว่าโอนยอดตรงทุกสตางค์ตามที่หน้าชำระแสดง</li>
            <li>ระบบธนาคารอาจช้า 1–5 นาที หน้านี้อัปเดตเอง</li>
            <li><div class="min-w-0 flex-1">เกิน 10 นาที แจ้งฝ่ายสนับสนุนพร้อมรหัส <span class="nvm-num">{{ $transaction->transaction_id }}</span> และสลิป</div></li>
            @endif
        </ol>
    </aside>
</div>

@if($live)
    @push('scripts')
    <script>
        // เช็คซ้ำทุก 5 วินาที → สำเร็จหรือหมดอายุแล้วรีโหลดให้เห็นผล (หยุดเช็คทันที)
        document.addEventListener('alpine:init', function () {
            window.Alpine.data('nvmTopupWatch', function (url, expires, slip) {
                return {
                    left: null, poll: null, timer: null, busy: false, rounds: 0,
                    get clock() { var m = Math.floor(this.left / 60), s = this.left % 60; if (m >= 60) return Math.floor(m / 60) + ' ชม. ' + (m % 60) + ' นาที'; return m + ':' + String(s).padStart(2, '0') + ' นาที'; },
                    init() {
                        var self = this;
                        if (expires) {
                            var end = new Date(expires).getTime();
                            var tick = function () { self.left = Math.max(0, Math.round((end - Date.now()) / 1000)); };
                            tick(); this.timer = setInterval(tick, 1000);
                        }
                        this.poll = setInterval(function () {
                            // กำลังเลือกรูปสลิปอยู่ → ไม่รีโหลดทับ
                            var file = document.getElementById('ts-slip');
                            if (self.busy || document.hidden || (file && file.files.length)) return;
                            // บิลสลิป: ตรวจอัตโนมัติไม่ควรเกิน ~3 นาที — เลยนั้นหยุดเช็ค (แอดมินรับช่วงต่อ)
                            if (slip && ++self.rounds > 36) { self.destroy(); return; }
                            self.busy = true;
                            fetch(url, { headers: { 'Accept': 'application/json' } })
                                .then(function (r) { return r.json(); })
                                .then(function (j) { if (j.success && j.data && (j.data.is_completed || j.data.is_expired || (slip && j.data.slip_check) || ['failed', 'cancelled'].indexOf(j.data.status) !== -1)) { self.destroy(); window.location.reload(); } })
                                .catch(function () {})
                                .finally(function () { self.busy = false; });
                        }, 5000);
                    },
                    destroy() { clearInterval(this.poll); clearInterval(this.timer); },
                };
            });
        });
    </script>
    @endpush
@endif
@endsection
