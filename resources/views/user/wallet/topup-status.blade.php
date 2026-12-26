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
    $live = in_array($st, ['pending', 'processing'], true) && ! $expired;

    // 🏦 (2026-12-25) บิลโอนธนาคารยอดเฉพาะ — บอกให้โอนก่อน ไม่ใช่ "กำลังตรวจสอบ" · แนบสลิปได้ตลอดที่บิลยังเปิด
    $canAttachSlip = $transaction->payment_method === 'bank_transfer' && in_array($st, ['pending', 'processing'], true)
        && $nvR('user.wallet.topup.slip');
    if ($canAttachSlip && ! $expired) {
        [$label, $tone, $art, $lead] = ['รอรับยอดโอน', 'warn', 'hourglass', 'โอนตามยอดด้านล่างให้ตรงทุกสตางค์ เงินเข้าแล้วหน้านี้อัปเดตเอง'];
    }

    // 🧾 (2026-12-21) บิลโอนธนาคาร + แนบสลิป — ระบบตรวจ SlipOK เอง ไม่หมดอายุ
    $isSlip = $transaction->payment_method === 'bank_transfer_slip';
    $slipDecision = $slipCheck['decision'] ?? null;
    if ($isSlip && in_array($st, ['pending', 'processing'], true)) {
        [$label, $tone, $art, $lead] = $slipDecision
            ? ['รอแอดมินตรวจสลิป', 'warn', 'hourglass', $slipMessage ?? 'แอดมินจะตรวจสอบและเติมเงินให้ภายใน 24 ชั่วโมง']
            : ['กำลังตรวจสลิปอัตโนมัติ', 'info', 'hourglass', 'ระบบกำลังตรวจสลิปกับธนาคาร หน้านี้อัปเดตเองเมื่อเสร็จ'];
        // เช็คซ้ำเฉพาะระหว่างรอผลตรวจอัตโนมัติ — ส่งให้แอดมินแล้วไม่ต้องเช็คถี่
        $live = ! $slipDecision;
    }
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
            <div class="nvm-bal">
                <small>ยอดเข้ากระเป๋า</small>
                @php [$cInt, $cDec] = explode('.', number_format($creditAmount, 2)); @endphp
                <b class="nvm-foil nvm-num">฿{{ $cInt }}<span>.{{ $cDec }}</span></b>
            </div>
        </div>
        <img class="nvm-ph__art" src="{{ asset('images/nova/wallet/'.$art.'.webp') }}" alt="" width="200" height="200">
    </div>
</section>

<div class="nvm-split" @if($live) x-data="nvmTopupWatch(@js(route('user.wallet.topup.check', $transaction->transaction_id)), @js(optional($transaction->expired_at)->toIso8601String()), @js($isSlip))" @endif>
    <section class="nvm-card nvm-box" aria-labelledby="nvm-tsd-h">
        <div class="nvm-sec-h">
            <div><small class="nvm-latin">Details</small><h2 id="nvm-tsd-h">รายละเอียดรายการ</h2></div>
            <span class="nvm-chip nvm-chip--{{ $tone }}">{{ $label }}</span>
        </div>
        <dl data-tour="wallet.topup-status.detail" class="nvm-kv">
            <dt>รหัสรายการ</dt><dd class="nvm-num">{{ $transaction->transaction_id }}</dd>
            <dt>ยอดที่ชำระ</dt><dd class="nvm-num">฿{{ number_format($payAmount, 2) }}</dd>
            @if(abs($creditAmount - $payAmount) >= 0.005)
                {{-- 🐛 (2026-10-29) เดิมโชว์แค่ยอดที่มีสตางค์จับคู่ (เช่น 500.37) แต่เข้ากระเป๋าจริง 500 ลูกค้าเข้าใจว่าเงินหาย --}}
                <dt>สตางค์จับคู่อัตโนมัติ</dt><dd class="nvm-num">฿{{ number_format($payAmount - $creditAmount, 2) }}</dd>
            @endif
            <dt>ช่องทาง</dt><dd>{{ $methodLabels[$transaction->payment_method] ?? $transaction->payment_method }}</dd>
            <dt>สร้างเมื่อ</dt><dd class="nvm-num">{{ $transaction->created_at->format('d/m/Y H:i') }}</dd>
            @if($transaction->paid_at)
                <dt>ชำระเมื่อ</dt><dd class="nvm-num">{{ $transaction->paid_at->format('d/m/Y H:i') }}</dd>
            @elseif($transaction->expired_at)
                <dt>หมดอายุ</dt><dd class="nvm-num">{{ $transaction->expired_at->format('d/m/Y H:i') }}</dd>
            @endif
            @if($isSlip && ! empty($slipMessage))
                <dt>ผลตรวจสลิป</dt><dd>{{ $slipMessage }}</dd>
            @endif
            <dt class="nvm-kv__total">เข้า{{ \App\Models\Wallet::typeLabel(\App\Support\Wallet\TopupWallet::of($transaction)) }}</dt><dd class="nvm-num nvm-kv__total">฿{{ number_format($creditAmount, 2) }}</dd>
        </dl>
        @if(! empty($companyAccount))
            {{-- 🏦 บิลโอนธนาคาร (จับคู่ด้วย SMS) — บัญชีบริษัท + ยอดตรงทุกสตางค์ --}}
            <div data-tour="wallet.topup-status.bank" class="nvm-gap-t">
                @include('user.wallet.partials.company-account', ['account' => $companyAccount, 'amount' => $payAmount, 'qr' => $companyQr ?? null])
            </div>
        @endif
        @if($canAttachSlip)
            {{-- 🧾 ทางสำรอง: ระบบยังไม่เห็นเงินเข้า / โอนยอดไม่ตรง → แนบสลิปกับบิลใบเดิม --}}
            <form method="POST" action="{{ route('user.wallet.topup.slip', $transaction->transaction_id) }}" enctype="multipart/form-data" class="nvm-form nvm-gap-t" x-data="{ sending: false }" @submit="sending = true">
                @csrf
                <div class="nvm-field">
                    <label class="nvm-label" for="ts-slip">โอนแล้วแต่เงินยังไม่เข้า? แนบสลิป</label>
                    <input id="ts-slip" type="file" name="slip" accept="image/jpeg,image/png" required class="nvm-input nvm-file @error('slip') is-bad @enderror">
                    @error('slip')<span class="nvm-help">{{ $message }}</span>@enderror
                    <span class="nvm-help">รอ 1–5 นาทีก่อน ถ้ายังไม่เข้าหรือโอนยอดไม่ตรง ให้แนบสลิปที่เห็น QR ยอด และเวลาโอน</span>
                </div>
                <div class="nvm-filter__btns">
                    <button type="submit" class="nvm-btn nvm-btn--line" :disabled="sending"><svg class="nvm-ico"><use href="#nvm-i-send"/></svg><span x-text="sending ? 'กำลังส่ง…' : 'ส่งสลิป'">ส่งสลิป</span></button>
                </div>
            </form>
        @endif
        @if($live)
            <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-clock"/></svg><span x-text="left !== null ? 'เช็คสถานะอัตโนมัติ · เหลือเวลา ' + clock : 'เช็คสถานะอัตโนมัติทุก 5 วินาที'">เช็คสถานะอัตโนมัติทุก 5 วินาที</span></p>
        @endif
        <div data-tour="wallet.topup-status.actions" class="nvm-filter__btns nvm-gap-t">
            @if($st === 'pending' && ! $expired && ! $isSlip && $nvR('user.wallet.topup.payment'))
                <a class="nvm-btn nvm-btn--gold" href="{{ route('user.wallet.topup.payment', $transaction->transaction_id) }}"><svg class="nvm-ico"><use href="#nvm-i-card"/></svg>ชำระเงินต่อ</a>
            @elseif(($expired || in_array($st, ['failed', 'cancelled'], true)) && $nvR('user.wallet.topup'))
                <a class="nvm-btn nvm-btn--gold" href="{{ route('user.wallet.topup') }}"><svg class="nvm-ico"><use href="#nvm-i-plus"/></svg>สร้างรายการใหม่</a>
            @endif
            @if($nvR('user.wallet.index'))
                <a class="nvm-btn nvm-btn--line" href="{{ route('user.wallet.index') }}"><svg class="nvm-ico"><use href="#nvm-i-wallet"/></svg>กระเป๋าเงิน</a>
            @endif
        </div>
    </section>

    <aside data-tour="wallet.topup-status.help" class="nvm-card nvm-box" aria-labelledby="nvm-tsh-h">
        <div class="nvm-sec-h"><div><small class="nvm-latin">Need help?</small><h2 id="nvm-tsh-h">ยอดยังไม่เข้า?</h2></div></div>
        <ol class="nvm-steps">
            @if($isSlip)
                <li>ระบบตรวจสลิปกับธนาคารอัตโนมัติ ผ่านแล้วเงินเข้าทันที</li>
                <li>ถ้าตรวจอัตโนมัติไม่ได้ แอดมินตรวจและอนุมัติภายใน 24 ชั่วโมง</li>
            @else
            <li>ตรวจว่าโอนยอดตรงทุกสตางค์ตามที่หน้าชำระแสดง</li>
            <li>ระบบธนาคารอาจช้า 1–5 นาที หน้านี้อัปเดตเอง</li>
            <li>เกิน 10 นาที แจ้งฝ่ายสนับสนุนพร้อมรหัส <span class="nvm-num">{{ $transaction->transaction_id }}</span> และสลิป</li>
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
