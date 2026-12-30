{{--
 | รอการชำระเงิน (QR พร้อมเพย์ / โอนธนาคาร) — ธีม V4 (frontend-v4)
 | ข้อมูลจาก CheckoutController@paymentProcessing: $order, $transaction, $paymentData (qr_code, qr_code_image, ref_no), $promptpayInfo
 | ⚠️ ห้ามรีโหลดหน้าเอง (หมดเวลาแล้วรีโหลด = ระบบออกยอดใหม่ ลูกค้าโอนซ้ำ) — ตรวจสถานะด้วย AJAX GET orders.show (JSON) ทุก 10 วินาที
 --}}
@extends('layouts.frontend-v4')

@section('title', 'รอการชำระเงิน #'.$order->order_number)

@php
    // ⚡ ยอดทศนิยมเฉพาะตัวสำหรับ SMS Checker (สำรองกรณีรายการเก่ายังไม่มี) — คงตรรกะเดิมไว้
    $smsDebug = ['method' => $transaction->payment_method];
    if (in_array($transaction->payment_method, ['promptpay', 'bank_transfer'], true)) {
        $meta = $transaction->metadata ?? [];
        $amountHasDecimal = ($transaction->amount != floor($transaction->amount));
        if (empty($meta['unique_amount_id']) && ! $amountHasDecimal) {
            try {
                $ua = \App\Models\UniquePaymentAmount::generate(
                    $transaction->amount,
                    $transaction->id,
                    $transaction->type ?? 'order',
                    config('smschecker.unique_amount_expiry', 60)
                );
                if ($ua) {
                    $meta['original_amount'] = $transaction->amount;
                    $meta['unique_amount_id'] = $ua->id;
                    $meta['decimal_suffix'] = $ua->decimal_suffix;
                    $transaction->update(['amount' => $ua->unique_amount, 'metadata' => $meta]);
                    $transaction = $transaction->fresh();
                } else {
                    $smsDebug['error'] = 'generate_returned_null';
                    \Illuminate\Support\Facades\Log::warning('SMS Checker BLADE: generate() returned null for txn #'.$transaction->id);
                }
            } catch (\Throwable $e) {
                $smsDebug['error'] = 'generate_failed';
                \Illuminate\Support\Facades\Log::error('SMS Checker BLADE error: '.$e->getMessage());
            }
        }
    }

    $ppMethod = $order->payment_method;
    $ppAmount = (float) $transaction->amount;
    $ppOriginal = isset($transaction->metadata['original_amount']) ? (float) $transaction->metadata['original_amount'] : null;
    $ppQr = $paymentData['qr_code_image'] ?? ($paymentData['qr_code'] ?? null);
    $ppQrIsImage = is_string($ppQr) && (str_starts_with($ppQr, 'data:image/') || preg_match('#^https?://#i', $ppQr));

    // บัญชีรับโอน: ร้าน Enterprise ที่รับเงินตรง → บัญชีร้าน · อื่นๆ → บัญชีบริษัทบัญชีเดียวกับหน้าเติมเงิน
    // (2026-12-29) เดิมโชว์ทุกบัญชีที่เปิดไว้ ลูกค้าโอนเข้าบัญชีที่ระบบไม่ได้รับแจ้งเตือน ออเดอร์จึงค้างรอชำระ
    $ppCompany = app(\App\Services\Payment\CompanyBankAccount::class);
    $ppBankAccounts = \App\Models\VendorStore::directBankAccounts($transaction->store_id);
    $ppSellerStore = $ppBankAccounts->isNotEmpty() ? \App\Models\VendorStore::whereKey($transaction->store_id)->value('store_name') : null;
    $ppGoesThroughWallet = \App\Services\Payment\DirectPaymentWallet::appliesTo((string) $ppMethod, $transaction->store_id);
    if ($ppBankAccounts->isEmpty() && ($ppCompanyAccount = $ppCompany->resolve())) {
        $ppBankAccounts = collect([(object) $ppCompanyAccount]);
    }
    $ppDefaultAccount = $ppBankAccounts->first();
    // มือถือที่ฟังแจ้งเตือนธนาคารออนไลน์อยู่ = โอนตรงยอดแล้วตัดเอง · ไม่อยู่ = ขอสลิปตั้งแต่แรก ห้ามให้ลูกค้ารอเก้อ
    // พร้อมเพย์: QR อาจเป็นของบัญชีอื่นที่ไม่ใช่บัญชีหลัก ต้องถามบัญชีที่เงินเข้าจริง
    $ppQrAccount = $ppMethod === 'promptpay' && ! empty($promptpayInfo['bank_account_id'])
        ? \App\Models\PaymentBankAccount::find($promptpayInfo['bank_account_id']) : null;
    $ppAutoIn = ! $ppGoesThroughWallet || $ppCompany->smsListening($ppQrAccount);
    $ppCanSlip = $ppGoesThroughWallet && in_array($ppMethod, ['promptpay', 'bank_transfer'], true);
    $ppWallet = round((float) \App\Models\Wallet::personal()->where('user_id', $order->user_id)->value('balance'), 2);
    $ppCanUseWallet = $ppWallet + 0.0001 >= (float) $order->total_amount;

    // คำสั่งซื้ออื่นจากการกดสั่งครั้งเดียวกัน (สินค้าหลายร้าน = แยกออเดอร์ละร้าน แต่ละออเดอร์มี QR ของตัวเอง)
    $ppSiblings = $order->checkout_group
        ? \App\Models\Order::where('user_id', $order->user_id)
            ->where('checkout_group', $order->checkout_group)
            ->where('id', '!=', $order->id)
            ->orderBy('id')
            ->get(['id', 'order_number', 'total_amount', 'payment_status', 'payment_method', 'status'])
        : collect();
@endphp

@section('content')
<x-theme-v4.shop-kit />
<x-theme-v4.public-header active="orders" />

<main style="flex:1; padding-bottom:40px;"
      x-data="tpPaymentWait({{ \Illuminate\Support\Js::from([
          'statusUrl' => route('orders.show', $order->id),
          'successUrl' => route('checkout.success', $order->id),
          'expiresAt' => optional($transaction->expired_at)->toIso8601String(),
          // เปิดบิลครบ 3 นาทีแล้วเงินยังไม่เข้า = ชวนแนบสลิป (เท่ากับหน้าเติมเงิน)
          'lateInMs' => $ppCanSlip && $ppAutoIn ? 1000 * max(0, 180 - (int) abs(now()->diffInSeconds($transaction->created_at))) : null,
      ]) }})">
    @if(config('app.debug'))
        <section class="sf-wrap" style="padding-top:12px; max-width:760px;">
            <div class="sf-note sf-note-info tp-num" style="font-size:11.5px;">
                <strong>🔍 ข้อมูลตรวจสอบ (debug)</strong> — รายการ #{{ $transaction->id }} · {{ $transaction->status }} · ฿{{ $transaction->amount }} · ออเดอร์ {{ $order->payment_status }}
                @if(isset($smsDebug['error'])) · ⚠️ {{ $smsDebug['error'] }} @endif
            </div>
        </section>
    @endif

    <section class="sf-wrap" style="padding-top:22px; max-width:760px; text-align:center;">
        <span class="tp-tile" style="width:64px; height:64px; border-radius:20px; font-size:28px; margin:0 auto;"><i class="fas fa-hourglass-half" style="animation:tpPulse 1.8s ease-in-out infinite;"></i></span>
        <h1 class="sf-h1" style="margin-top:12px;" x-text="expired ? 'หมดเวลาโอนยอดนี้แล้ว' : 'รอการชำระเงิน'">รอการชำระเงิน</h1>
        <p class="tp-muted" style="margin:6px 0 0;">คำสั่งซื้อ #{{ $order->order_number }}<span x-show="left && !expired" x-cloak> · โอนภายใน <strong class="tp-num" style="color:var(--deep2);" x-text="left"></strong> นาที</span></p>
    </section>

    @if(session('error'))
        <section class="sf-wrap" style="padding-top:14px; max-width:760px;"><div class="sf-note sf-note-err" role="alert">{{ session('error') }}</div></section>
    @endif

    {{-- หมดเวลา: ซ่อน QR/เลขบัญชีเดิม ไม่ออกยอดใหม่ให้เงียบๆ (ลูกค้าอาจเพิ่งโอนยอดเดิมไป) --}}
    <section class="sf-wrap sf-stack" style="padding-top:18px; max-width:760px;" x-show="expired" x-cloak>
        <div class="tp-card sf-stack" style="gap:12px;">
            <p style="margin:0; color:var(--ink); line-height:1.65;">อย่าโอนตามยอดเดิม <strong class="tp-num">฿{{ number_format($ppAmount, 2) }}</strong> แล้ว{{ $ppCanSlip ? ' ถ้าโอนไปก่อนหมดเวลา แนบสลิปได้เลย ไม่ต้องโอนซ้ำ' : ' ถ้าโอนไปก่อนหมดเวลา รอระบบยืนยันสักครู่ ไม่ต้องโอนซ้ำ' }}</p>
            <a href="{{ route('checkout.payment', $order->id) }}" class="sf-btn3d is-block" style="min-height:52px;"><i class="fas fa-rotate-right"></i> ยังไม่ได้โอน ขอยอดใหม่</a>
        </div>
    </section>

    <section class="sf-wrap sf-stack" style="padding-top:18px; max-width:760px;">
        @if($ppMethod === 'promptpay')
            <div x-show="!expired" data-tour="order.processing.promptpay" class="tp-card" style="text-align:center; padding:clamp(18px, 4vw, 30px);">
                <div class="tp-section-h" style="margin-bottom:4px;"><i class="fas fa-qrcode" style="color:var(--deep1);"></i> สแกน QR พร้อมเพย์</div>
                <p class="tp-muted" style="margin:0 0 16px; font-size:13px;">เปิดแอปธนาคาร แล้วสแกน QR ด้านล่าง</p>
                <div style="display:inline-block; padding:16px; border-radius:22px; background:var(--on-accent, #fff); box-shadow:var(--card-shadow);">
                    @if($ppQrIsImage)
                        <img src="{{ $ppQr }}" alt="QR พร้อมเพย์ สำหรับคำสั่งซื้อ {{ $order->order_number }}" style="width:min(260px, 64vw); height:auto; display:block;">
                    @else
                        <div style="width:min(260px, 64vw); aspect-ratio:1/1; display:grid; place-items:center; color:var(--ink2); font-size:13px;">สร้าง QR ไม่สำเร็จ กรุณาโหลดหน้าใหม่</div>
                    @endif
                </div>
                <div style="margin-top:16px;">
                    <div class="tp-muted" style="font-size:12.5px;">ยอดที่ต้องโอน (ตรงทุกหลัก)</div>
                    <div style="display:flex; align-items:center; justify-content:center; gap:10px; flex-wrap:wrap;">
                        <span class="tp-num" style="font-size:clamp(30px, 6vw, 40px); font-weight:800; color:var(--deep1);">฿{{ number_format($ppAmount, 2) }}</span>
                        <button type="button" class="tp-btn tp-btn-sm" @click="copy(@js(number_format($ppAmount, 2, '.', '')))"><i class="fas fa-copy"></i> คัดลอกยอด</button>
                    </div>
                    @if($ppOriginal !== null && abs($ppOriginal - $ppAmount) > 0.001)
                        <div class="tp-muted" style="font-size:12px;">ราคาสินค้า ฿{{ number_format($ppOriginal, 2) }} + เศษสตางค์สำหรับยืนยันอัตโนมัติ</div>
                    @endif
                </div>
                @if(! empty($promptpayInfo['promptpay_id']))
                    <div style="margin-top:14px; padding:12px 14px; border-radius:16px; background:var(--surf); box-shadow:var(--inset-sm); text-align:left;">
                        <div class="sf-row"><span>ชื่อบัญชี</span><strong>{{ $promptpayInfo['promptpay_name'] ?? '-' }}</strong></div>
                        <div class="sf-row" style="margin-top:6px;"><span>{{ ($promptpayInfo['promptpay_type'] ?? 'phone') === 'phone' ? 'เบอร์พร้อมเพย์' : 'เลขพร้อมเพย์' }}</span><strong class="tp-num">{{ $promptpayInfo['promptpay_id'] }}</strong></div>
                    </div>
                @endif
                @if(! empty($paymentData['ref_no']))
                    <div class="tp-muted" style="margin-top:10px; font-size:12.5px;">เลขอ้างอิง <span class="tp-num" style="font-weight:800; color:var(--ink);">{{ $paymentData['ref_no'] }}</span></div>
                @endif
            </div>
        @elseif($ppMethod === 'bank_transfer')
            <div x-show="!expired" data-tour="order.processing.bank" class="tp-card sf-stack" style="gap:12px;">
                <div class="tp-section-h"><i class="fas fa-building-columns" style="color:var(--deep1);"></i> โอนเงินผ่านธนาคาร</div>
                <div style="text-align:center;">
                    <div class="tp-muted" style="font-size:12.5px;">ยอดที่ต้องโอน (ตรงทุกหลัก)</div>
                    <div class="tp-num" style="font-size:clamp(30px, 6vw, 40px); font-weight:800; color:var(--deep1);">฿{{ number_format($ppAmount, 2) }}</div>
                    <button type="button" class="tp-btn tp-btn-sm" @click="copy(@js(number_format($ppAmount, 2, '.', '')))"><i class="fas fa-copy"></i> คัดลอกยอด</button>
                </div>
                @if($ppSellerStore)
                    <div class="sf-note sf-note-warn"><i class="fas fa-circle-info"></i> โอนเข้าบัญชีของร้าน {{ $ppSellerStore }} โดยตรง</div>
                @endif
                @if($ppDefaultAccount)
                    <div style="padding:14px; border-radius:16px; background:var(--surf); box-shadow:var(--inset-sm);">
                        <div class="sf-row"><span>ธนาคาร</span><strong>{{ $ppDefaultAccount->bank_name }}</strong></div>
                        <div class="sf-row" style="margin-top:6px;"><span>ชื่อบัญชี</span><strong>{{ $ppDefaultAccount->account_name }}</strong></div>
                        <div class="sf-row" style="margin-top:6px; align-items:center;"><span>เลขบัญชี</span>
                            <span style="display:flex; align-items:center; gap:8px;"><strong class="tp-num" style="font-size:17px;">{{ $ppDefaultAccount->account_number }}</strong>
                                <button type="button" class="tp-btn tp-btn-sm" @click="copy(@js((string) $ppDefaultAccount->account_number))" aria-label="คัดลอกเลขบัญชี"><i class="fas fa-copy"></i></button>
                            </span>
                        </div>
                        @if($ppDefaultAccount->branch ?? null)
                            <div class="sf-row" style="margin-top:6px;"><span>สาขา</span><strong>{{ $ppDefaultAccount->branch }}</strong></div>
                        @endif
                    </div>
                    @if($ppBankAccounts->count() > 1)
                        <details>
                            <summary class="tp-muted" style="cursor:pointer; font-size:13px; font-weight:600;">บัญชีอื่น ({{ $ppBankAccounts->count() - 1 }})</summary>
                            <div style="display:flex; flex-direction:column; gap:8px; margin-top:8px;">
                                @foreach($ppBankAccounts->where('id', '!=', $ppDefaultAccount->id) as $acc)
                                    <div style="padding:10px 12px; border-radius:14px; background:var(--surf); box-shadow:var(--raise); font-size:13px;">
                                        <strong>{{ $acc->bank_name }}</strong> · {{ $acc->account_name }} · <span class="tp-num">{{ $acc->account_number }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </details>
                    @endif
                @else
                    <div class="sf-note sf-note-warn">ยังไม่มีบัญชีธนาคารสำหรับรับโอน กรุณาติดต่อทีมงาน</div>
                @endif
            </div>
        @else
            <div class="tp-card sf-note sf-note-info">คำสั่งซื้อนี้ชำระด้วย {{ \App\Support\Shop\PaymentMethod::labelTh($ppMethod) }} — ระบบกำลังตรวจสอบสถานะให้อัตโนมัติ</div>
        @endif

        <div x-show="!expired" class="sf-note sf-note-info">
            <strong>โอนให้ตรงทุกสตางค์</strong> เศษสตางค์บอกระบบว่าเป็นเงินของคุณ
            @if($ppGoesThroughWallet)
                <br><i class="fas fa-wallet"></i> เงินเข้ากระเป๋าของคุณก่อน แล้วระบบหัก ฿{{ number_format((float) $order->total_amount, 2) }} จ่ายคำสั่งซื้อนี้ให้ทันที{{ $ppOriginal !== null && $ppAmount - $ppOriginal > 0.001 ? ' เศษ ฿'.number_format($ppAmount - $ppOriginal, 2).' อยู่ในกระเป๋าของคุณ' : '' }}
            @endif
        </div>

        <div data-tour="order.processing.status" class="tp-card" style="display:flex; align-items:center; gap:14px;">
            <span class="tp-tile" style="width:46px; height:46px; flex:none; font-size:18px;"><i class="fas fa-rotate" :class="checking && 'fa-spin'"></i></span>
            <div style="flex:1; min-width:0;">
                @if($ppAutoIn)
                    <div style="font-weight:800; color:var(--ink);" x-text="late ? 'ยังไม่เห็นยอดเข้า' : 'โอนแล้วเปิดหน้านี้ไว้ ระบบยืนยันให้เอง'">โอนแล้วเปิดหน้านี้ไว้ ระบบยืนยันให้เอง</div>
                    <div class="tp-muted" style="font-size:12.5px;" x-text="late ? 'ถ้าโอนแล้ว แนบสลิปด้านล่างได้เลย ไม่ต้องโอนซ้ำ' : 'เงินเข้าแล้วหน้านี้ไปหน้าสั่งซื้อสำเร็จเอง ไม่ต้องรีเฟรช'">เงินเข้าแล้วหน้านี้ไปหน้าสั่งซื้อสำเร็จเอง ไม่ต้องรีเฟรช</div>
                @else
                    <div style="font-weight:800; color:var(--ink);">โอนแล้วแนบสลิปด้านล่าง</div>
                    <div class="tp-muted" style="font-size:12.5px;">ตอนนี้ระบบแจ้งเงินเข้าอัตโนมัติขัดข้อง สลิปช่วยให้ยืนยันได้เร็วขึ้น</div>
                @endif
            </div>
        </div>

        @if($ppCanSlip)
            <details data-tour="order.processing.slip" class="tp-card" x-ref="slip" @if(! $ppAutoIn) open @endif>
                <summary style="cursor:pointer; font-weight:700; color:var(--ink);">{{ $ppAutoIn ? 'โอนไปแล้วแต่หน้านี้ยังไม่เปลี่ยน? แนบสลิป' : 'แนบสลิปการโอน' }}</summary>
                <div style="padding-top:14px;">@include('shop.partials.order-slip-form', ['slipBills' => collect([$transaction])])</div>
            </details>
        @endif

        <div class="tp-card sf-stack" style="gap:10px;" data-tour="order.processing.change">
            <div style="font-weight:700; color:var(--ink);">ยังไม่ได้โอน? เปลี่ยนวิธีจ่ายได้</div>
            @if($ppCanUseWallet)
                <form method="POST" action="{{ route('checkout.payment.process', $order->id) }}" x-data="{ busy: false }" @submit="if (busy) { $event.preventDefault(); return; } busy = true" @pageshow.window="busy = false">
                    @csrf
                    <input type="hidden" name="payment_method" value="wallet">
                    <button type="submit" class="sf-btn3d is-alt is-block" :disabled="busy"><i class="fas fa-wallet"></i> จ่าย ฿{{ number_format((float) $order->total_amount, 2) }} จากกระเป๋า (มี ฿{{ number_format($ppWallet, 2) }})</button>
                </form>
            @endif
            <a href="{{ route('checkout.payment', $order->id) }}" class="tp-btn" style="text-decoration:none; height:46px;"><i class="fas fa-arrows-rotate"></i> เลือกวิธีจ่ายอื่น</a>
        </div>

        @if($ppSiblings->isNotEmpty())
            <div data-tour="order.processing.siblings" class="tp-card sf-stack" style="gap:10px;">
                <div class="tp-section-h"><i class="fas fa-store" style="color:var(--deep1);"></i> คำสั่งซื้ออื่นจากการสั่งครั้งนี้</div>
                <p class="tp-muted" style="margin:0; font-size:12.5px;">สินค้ามาจากหลายร้าน ระบบแยกเป็นคำสั่งซื้อละร้าน — ชำระให้ครบทุกรายการ</p>
                @foreach($ppSiblings as $sib)
                    <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap; padding:10px 12px; border-radius:14px; background:var(--surf); box-shadow:var(--raise);">
                        <span style="flex:1; min-width:160px;"><strong class="tp-num">#{{ $sib->order_number }}</strong> · ฿{{ number_format((float) $sib->total_amount, 2) }}</span>
                        @if($sib->payment_status === 'paid')
                            <span class="tp-pill tp-pill-soft"><i class="fas fa-check"></i> ชำระแล้ว</span>
                        @elseif(in_array($sib->payment_method, ['promptpay', 'bank_transfer'], true))
                            {{-- พร้อมเพย์มี QR รอแล้ว · โอนธนาคารยังไม่มีบิลจนกว่าจะเปิดหน้าชำระเงินของออเดอร์นั้น --}}
                            <a href="{{ route($sib->payment_method === 'promptpay' ? 'checkout.processing' : 'checkout.payment', $sib->id) }}" class="tp-btn tp-btn-sm tp-btn-primary" style="text-decoration:none;">ชำระรายการนี้</a>
                        @else
                            <a href="{{ route('orders.show', $sib->id) }}" class="tp-btn tp-btn-sm" style="text-decoration:none;">ดูคำสั่งซื้อ</a>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif

        <div data-tour="order.processing.next" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:10px;">
            <a href="{{ route('orders.show', $order->id) }}" class="sf-btn3d is-soft">ดูคำสั่งซื้อ</a>
            <a href="{{ route('storefront.index') }}" class="sf-btn3d is-soft">กลับไปร้านค้า</a>
        </div>
    </section>
</main>

<x-theme-v4.public-footer />
@endsection

@push('scripts')
<script>
    /**
     * รอเงินเข้า: โพลสถานะออเดอร์ทุก 10 วิ (ห้ามรีโหลดหน้า — หมดเวลาแล้วรีโหลดจะได้ยอดใหม่) + นับถอยหลังหมดอายุ
     */
    function tpPaymentWait(cfg) {
        return {
            checking: false,
            left: '',
            expired: false,
            late: false,
            init() {
                setInterval(() => this.check(), 10000);
                if (cfg.lateInMs !== null) { setTimeout(() => this.nudge(), cfg.lateInMs); }
                if (cfg.expiresAt) {
                    const end = new Date(cfg.expiresAt).getTime();
                    const tick = () => {
                        const d = Math.max(0, end - Date.now());
                        const m = Math.floor(d / 60000);
                        const s = Math.floor(d % 60000 / 1000);
                        this.left = String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
                        if (d === 0 && !this.expired) {
                            this.expired = true;
                            if (this.$refs.slip) { this.$refs.slip.open = true; }
                        }
                    };
                    tick();
                    setInterval(tick, 1000);
                }
            },
            nudge() {
                // ยังอยู่ในแอปธนาคาร → รอให้กลับมาก่อน แล้วให้เวลาแจ้งเตือนวิ่งมาอีกนิด
                if (document.hidden) {
                    document.addEventListener('visibilitychange', () => setTimeout(() => this.nudge(), 30000), { once: true });
                    return;
                }
                this.late = true;
                if (this.$refs.slip) { this.$refs.slip.open = true; }
            },
            async check() {
                if (this.checking) { return; }
                this.checking = true;
                try {
                    const res = await fetch(cfg.statusUrl, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                    if (res.ok) {
                        const data = await res.json();
                        if (data.order && data.order.payment_status === 'paid') {
                            window.location.href = cfg.successUrl;
                        }
                    }
                } catch (e) {
                    // เงียบไว้ รอบถัดไปลองใหม่
                } finally {
                    this.checking = false;
                }
            },
            copy(text) {
                if (navigator.clipboard) {
                    navigator.clipboard.writeText(text).then(() => window.tpShop.notify('คัดลอกแล้ว', 'success')).catch(() => {});
                }
            }
        };
    }
</script>
@endpush
