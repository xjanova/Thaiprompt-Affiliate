{{--
 | แนบสลิปของออเดอร์ + ผลตรวจ — ธีม V4 (frontend-v4)
 | ข้อมูลจาก CheckoutController@slip: $order, $slipBill (บิลสลิปใบล่าสุด|null), $reviewing (กำลังรอตรวจ), $bills (บิลที่แนบสลิปได้)
 | ตรวจผ่าน = เงินเข้ากระเป๋าก่อน แล้วระบบหักจ่ายออเดอร์ให้ (PaymentService::payOrderFromTopup)
 --}}
@extends('layouts.frontend-v4')

@section('title', 'แนบสลิป #'.$order->order_number)

@php
    $slClosed = in_array($order->status, ['cancelled', 'refunded'], true);
    $slCheck = (array) data_get($slipBill?->metadata, 'slip_check', []);
    $slDecision = $slCheck['decision'] ?? null;
    $slMessage = \App\Services\Wallet\WalletSlipAutoApprover::customerMessage($slCheck);
    $slCount = $slipBill ? count(\App\Support\Wallet\TopupSlips::all($slipBill->metadata)) : 0;
    $slCanAdd = $reviewing && $slCount < \App\Support\Wallet\TopupSlips::MAX;
    $slCredited = ! $reviewing && $slipBill?->status === 'completed';
    $slAmount = (float) data_get($slipBill?->metadata, 'original_amount', $slipBill?->amount ?? 0);

    [$slIcon, $slTitle, $slLead] = match (true) {
        $reviewing && $slDecision === 'duplicate' => ['fa-triangle-exclamation', 'สลิปนี้ใช้ไปแล้ว', $slMessage],
        $reviewing && $slDecision !== null => ['fa-user-check', 'รอแอดมินตรวจสลิป', $slMessage],
        $reviewing => ['fa-magnifying-glass-dollar', 'กำลังตรวจสลิป', 'ระบบกำลังตรวจกับธนาคาร หน้านี้อัปเดตเอง'],
        $slCredited => ['fa-wallet', 'เงินเข้ากระเป๋าแล้ว', 'เงินที่โอนมา ฿'.number_format($slAmount, 2).' อยู่ในกระเป๋าของคุณ'],
        default => ['fa-receipt', 'แนบสลิปการโอน', 'เงินยังไม่ขึ้นใช่ไหม แนบสลิปได้เลย ไม่ต้องโอนซ้ำ'],
    };
@endphp

@section('content')
<x-theme-v4.shop-kit />
<x-theme-v4.public-header active="orders" />

<main style="flex:1; padding-bottom:40px;" @if($reviewing) x-data="tpSlipWatch({{ \Illuminate\Support\Js::from([
    'url' => route('user.wallet.topup.check', $slipBill->transaction_id),
    'decision' => $slDecision,
]) }})" @endif>
    <section class="sf-wrap" style="padding-top:22px; max-width:680px; text-align:center;" data-tour="order.slip.state">
        <span class="tp-tile" style="width:68px; height:68px; border-radius:22px; font-size:28px; margin:0 auto;"><i class="fas {{ $slIcon }}"></i></span>
        <h1 class="sf-h1" style="margin-top:12px;">{{ $slTitle }}</h1>
        <p style="margin:8px auto 0; max-width:480px; color:var(--ink2); line-height:1.65;">{{ $slLead }}</p>
        <p class="tp-muted" style="margin:6px 0 0; font-size:13px;">คำสั่งซื้อ #{{ $order->order_number }} · ฿{{ number_format((float) $order->total_amount, 2) }}</p>
    </section>

    <section class="sf-wrap sf-stack" style="padding-top:18px; max-width:680px;">
        @if(session('error'))
            <div class="sf-note sf-note-err" role="alert"><i class="fas fa-circle-exclamation"></i> {{ session('error') }}</div>
        @endif

        @if($reviewing)
            <div class="tp-card" data-tour="order.slip.steps">
                <ol style="margin:0; padding:0; list-style:none; display:flex; flex-direction:column; gap:14px;">
                    @foreach([
                        ['ได้รับสลิปแล้ว '.$slCount.' ใบ', true],
                        [$slDecision ? 'แอดมินตรวจสลิป (ไม่เกิน 24 ชั่วโมง)' : 'ตรวจสลิปกับธนาคาร', false],
                        ['เงินเข้ากระเป๋าของคุณ', false],
                        [$slClosed ? 'ใช้หรือถอนเงินได้ (คำสั่งซื้อนี้ถูกยกเลิกแล้ว)' : 'ระบบหักจ่ายคำสั่งซื้อนี้ให้เอง', false],
                    ] as $i => [$text, $done])
                        <li style="display:flex; align-items:center; gap:12px;">
                            <span class="tp-num" style="width:30px; height:30px; flex:none; border-radius:50%; display:grid; place-items:center; font-weight:800; font-size:13px; {{ $done ? 'color:var(--on-accent, #fff); background:linear-gradient(135deg, var(--sf-ok, #4f9e7e), var(--sf-ok2, #3b8467));' : 'color:var(--ink); background:var(--surf); box-shadow:var(--inset-sm);' }}">@if($done)<i class="fas fa-check"></i>@else{{ $i + 1 }}@endif</span>
                            <span style="font-weight:{{ $done ? 800 : 600 }}; color:var(--ink);">{{ $text }}</span>
                        </li>
                    @endforeach
                </ol>
            </div>
            <div class="sf-note sf-note-info">ไม่ต้องโอนซ้ำ และปิดหน้านี้ได้ ระบบแจ้งเตือนเมื่อเงินเข้า</div>

            @if($slCanAdd)
                <details class="tp-card" @if($slDecision === 'duplicate' || $errors->has('slip')) open @endif data-tour="order.slip.form">
                    <summary style="cursor:pointer; font-weight:700; color:var(--ink);">โอนเพิ่ม หรือแนบผิดใบ? แนบสลิปอีกใบ</summary>
                    <div style="padding-top:14px;">@include('shop.partials.order-slip-form', ['slipBills' => collect(), 'slipMore' => true])</div>
                </details>
            @endif
        @elseif($slCredited)
            <div class="tp-card sf-stack" style="gap:12px;">
                @if($order->canRetryPayment())
                    <a href="{{ route('checkout.payment', $order->id) }}" class="sf-btn3d is-block" style="min-height:52px;"><i class="fas fa-wallet"></i> จ่ายคำสั่งซื้อนี้ด้วยกระเป๋าเงิน</a>
                @else
                    <div class="sf-note sf-note-warn">คำสั่งซื้อนี้ปิดไปแล้ว ใช้เงินในกระเป๋าสั่งใหม่ได้</div>
                    <a href="{{ route('storefront.index') }}" class="sf-btn3d is-block"><i class="fas fa-bag-shopping"></i> ช้อปต่อ</a>
                @endif
                <a href="{{ route('user.wallet.index') }}" class="tp-btn" style="text-decoration:none; height:46px;"><i class="fas fa-wallet"></i> ดูกระเป๋าเงิน</a>
            </div>
        @elseif($slipBill?->status === 'failed')
            <div class="sf-note sf-note-warn" role="status">สลิปที่แนบไว้ก่อนหน้านี้ตรวจไม่ผ่าน{{ $slipBill->notes ? ': '.$slipBill->notes : '' }}</div>
        @endif

        @if(! $reviewing && $bills->isNotEmpty())
            <div class="tp-card" data-tour="order.slip.form">
                @if($slClosed)
                    <div class="sf-note sf-note-info" style="margin-bottom:12px;">คำสั่งซื้อนี้ถูกยกเลิกแล้ว เงินที่ตรวจผ่านจะเข้ากระเป๋าของคุณ ใช้สั่งใหม่หรือถอนได้</div>
                @endif
                @include('shop.partials.order-slip-form', ['slipBills' => $bills])
            </div>
        @endif

        <a href="{{ route('orders.show', $order->id) }}" class="tp-btn" style="text-decoration:none; height:46px;"><i class="fas fa-arrow-left"></i> กลับไปดูคำสั่งซื้อ</a>
    </section>
</main>

<x-theme-v4.public-footer />
<x-eve.widget surface="storefront" />
@endsection

@if($reviewing)
@push('scripts')
<script>
    /** เฝ้าผลตรวจสลิป: มีผลใหม่ = โหลดหน้าใหม่ (จ่ายสำเร็จแล้วเซิร์ฟเวอร์พาไปหน้าสั่งซื้อสำเร็จเอง) */
    function tpSlipWatch(cfg) {
        return {
            busy: false,
            init() {
                // รอแอดมิน = เช็คห่างขึ้น
                setInterval(() => this.check(), cfg.decision ? 30000 : 5000);
            },
            async check() {
                if (this.busy || document.hidden || document.querySelector('input[type=file]')?.value) { return; }
                this.busy = true;
                try {
                    const res = await fetch(cfg.url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                    const d = res.ok ? (await res.json()).data : null;
                    if (d && (!['pending', 'processing'].includes(d.status) || (d.slip_check || null) !== cfg.decision)) {
                        window.location.reload();
                    }
                } catch (e) {
                    // เงียบไว้ รอบถัดไปลองใหม่
                } finally {
                    this.busy = false;
                }
            }
        };
    }
</script>
@endpush
@endif
