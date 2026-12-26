{{--
 | รายละเอียดฝากซื้อ (taladsod.errands.show) — ธีม V4
 | Controller: FreshMarket\BrandErrandController@show · ตัวแปร: $errand, $handover (HandoverBuyer|null), $receiptUrl (รูปใบเสร็จที่ไรเดอร์ถ่าย|null), $compensation (ค่าเสียเวลาถ้ายกเลิกตอนนี้)
 | สด: ถาม taladsod.errands.status ทุก 10 วินาที — version เปลี่ยน = โหลดหน้าใหม่
 --}}
@extends('layouts.frontend-v4')

@section('title', 'ฝากซื้อ #'.$errand->order_number)
@section('meta')
    <meta name="robots" content="noindex">
@endsection

@php
    $E = \App\Models\BrandErrand::class;
    $status = $errand->status;
    $tone = match ($status) { $E::STATUS_COMPLETED => 'ok', $E::STATUS_CANCELLED => 'muted', $E::STATUS_REVIEW => 'bad', $E::STATUS_PRICED => 'warn', default => 'info' };
    $baht = fn ($n) => '฿'.number_format((float) $n, 2);
    $canCancel = in_array($status, [$E::STATUS_SEARCHING, $E::STATUS_ACCEPTED, $E::STATUS_PRICED], true);
    $job = $errand->riderJob;
    $showRider = $errand->rider && ! $errand->isTerminal();
    $tracking = $showRider ? $job?->tracking_url : null;
    $cancelText = $compensation > 0
        ? 'ไรเดอร์เดินทางไปแล้ว ยกเลิกตอนนี้จะหักค่าเสียเวลาให้ไรเดอร์ประมาณ '.$baht($compensation).' ที่เหลือคืนเข้ากระเป๋า ยืนยันยกเลิกไหม'
        : 'ยกเลิกรายการนี้และรับเงินคืนเต็มจำนวนไหม';
    $pollCfg = ['url' => route('taladsod.errands.status', $errand), 'version' => \App\Http\Controllers\FreshMarket\BrandErrandController::version($errand), 'watch' => ! $errand->isTerminal()];
@endphp

@section('content')
<x-theme-v4.shop-kit />
@include('taladsod.partials.kit')
<x-theme-v4.public-header active="taladsod" :search="false" />

<main class="ts-scope" style="flex:1; padding-bottom:96px;" x-data="tsErrandWatch({{ \Illuminate\Support\Js::from($pollCfg) }})">
    <div class="sf-wrap">
        @include('taladsod.partials.nav', ['active' => 'brands'])

        <section class="ts-stack" style="padding-top:8px;">
            <div data-tour="market.errand.status">
                <a href="{{ route('taladsod.errands.index') }}" class="ts-link ts-small"><i class="fas fa-arrow-left" aria-hidden="true"></i> รายการฝากซื้อของฉัน</a>
                <h1 class="ts-h1" style="margin-top:6px;">{{ $errand->branchName() }}</h1>
                <div class="ts-row" style="gap:8px; margin-top:6px;">
                    <span class="ts-pill ts-tone-{{ $tone }}">{{ $errand->status_text }}</span>
                    <span class="ts-muted ts-small">#{{ $errand->order_number }}</span>
                </div>
            </div>

            <template x-if="changed">
                <div class="ts-refresh" role="status"><b>มีความคืบหน้าใหม่</b><button type="button" class="tp-btn tp-btn-sm" x-on:click="location.reload()">ดูล่าสุด</button></div>
            </template>

            @if($status === $E::STATUS_PRICED)
                <div data-tour="market.errand.price" class="tp-card ts-stack" role="region" aria-label="ยืนยันราคา">
                    <h2 class="ts-h2">ไรเดอร์แจ้งราคาแล้ว {{ $baht($errand->goodsTotal()) }}</h2>
                    <div class="ts-kv"><span>ค่าสินค้าหน้าร้าน</span><b>{{ $baht($errand->item_price) }}</b></div>
                    <div class="ts-kv"><span>ค่าหิ้วของไรเดอร์</span><b>{{ $baht($errand->service_fee) }}</b></div>
                    <p class="ts-muted ts-small">งบที่คุณพักไว้ {{ $baht($errand->budget_amount) }} ส่วนที่เหลือ {{ $baht($errand->budget_amount - $errand->goodsTotal()) }} คืนให้หลังส่งถึง หลังยืนยันแล้วยกเลิกเองไม่ได้ เพราะไรเดอร์ออกเงินซื้อ</p>
                    <form method="POST" action="{{ route('taladsod.errands.approve', $errand) }}" x-on:submit="lock($event)">
                        @csrf
                        <input type="hidden" name="price" value="{{ $errand->item_price }}">
                        <input type="hidden" name="service_fee" value="{{ $errand->service_fee }}">
                        <button type="submit" class="ts-btn3d ts-tone-gold" :disabled="busy"><i class="fas fa-check" aria-hidden="true"></i> ยืนยันราคา ให้ซื้อเลย</button>
                    </form>
                </div>
            @endif

            @if($status === $E::STATUS_DELIVERING && $handover)
                <div data-tour="market.errand.receive" class="tp-card ts-stack" role="region" aria-label="รับของ">
                    <h2 class="ts-h2">รับของจากไรเดอร์</h2>
                    @if(! empty($handover['code']))
                        <p class="ts-muted ts-small">ตรวจของให้ครบก่อน แล้วบอกรหัสนี้กับไรเดอร์เพื่อปิดงาน</p>
                        <b class="tp-num" style="font-size:34px; letter-spacing:6px;">{{ $handover['code'] }}</b>
                    @endif
                    @if($handover['can_confirm_received'])
                        <form method="POST" action="{{ route('taladsod.errands.received', $errand) }}" x-on:submit="ask($event, 'ได้รับของครบแล้วใช่ไหม ระบบจะจ่ายเงินให้ไรเดอร์ทันที')">
                            @csrf
                            <button type="submit" class="tp-btn tp-btn-primary" :disabled="busy">ได้รับของแล้ว</button>
                        </form>
                    @endif
                    @if($handover['status'] === 'disputed')
                        <p class="ts-err">คุณแจ้งปัญหาแล้ว ทีมงานกำลังตรวจสอบ เงินยังพักอยู่กับระบบ</p>
                    @endif
                    @if($handover['can_dispute'])
                        <details>
                            <summary class="ts-link ts-small" style="cursor:pointer; min-height:44px; display:flex; align-items:center;">แจ้งปัญหาการรับของ</summary>
                            <form method="POST" action="{{ route('taladsod.errands.dispute', $errand) }}" class="ts-stack" style="gap:10px;" x-on:submit="lock($event)">
                                @csrf
                                <label class="ts-label" for="er-reason">พบปัญหาอะไร</label>
                                <select id="er-reason" name="reason" class="tp-input" required>
                                    <option value="not_received">ไม่ได้รับของ</option>
                                    <option value="wrong_item">ของไม่ตรงหรือไม่ครบ</option>
                                    <option value="damaged">ของเสียหาย</option>
                                    <option value="other">อื่น ๆ</option>
                                </select>
                                <textarea name="note" class="tp-input" maxlength="1000" aria-label="รายละเอียด" placeholder="รายละเอียดเพิ่มเติม"></textarea>
                                <button type="submit" class="tp-btn" :disabled="busy">ส่งให้ทีมงานตรวจสอบ</button>
                            </form>
                        </details>
                    @endif
                </div>
            @endif

            @if($errors->any())<p class="ts-err" role="alert">{{ $errors->first() }}</p>@endif

            <div class="ts-grid" style="--ts-min:300px; align-items:start;">
                <div data-tour="market.errand.items" class="tp-card ts-stack">
                    <h2 class="ts-h2">รายการ</h2>
                    @foreach($errand->items as $item)
                        <div class="ts-kv"><span>{{ $item['name'] }}@if(! empty($item['note'])) <small>({{ $item['note'] }})</small>@endif</span><b>x{{ $item['qty'] }}</b></div>
                    @endforeach
                    <div class="ts-muted ts-small">ส่งที่ {{ $errand->delivery_address }}</div>
                    @if($errand->buyer_note)<div class="ts-muted ts-small">โน้ต: {{ $errand->buyer_note }}</div>@endif
                </div>

                <div data-tour="market.errand.money" class="tp-card">
                    <h2 class="ts-h2">เงิน</h2>
                    <div class="ts-kv"><span>จ่ายไว้</span><b>{{ $baht($errand->paid_amount) }}</b></div>
                    <div class="ts-kv"><span>· งบค่าสินค้า + ค่าหิ้ว</span><span>{{ $baht($errand->budget_amount) }}</span></div>
                    <div class="ts-kv"><span>· ค่าส่ง (รวมค่าอ้อมไปร้าน {{ $baht($errand->detour_fee) }})</span><span>{{ $baht($errand->delivery_fee) }}</span></div>
                    @if($errand->rider_bonus_amount > 0)<div class="ts-kv"><span>· ทิปไรเดอร์</span><span>{{ $baht($errand->rider_bonus_amount) }}</span></div>@endif
                    @if($errand->item_price !== null)<div class="ts-kv"><span>ค่าสินค้าหน้าร้าน</span><b>{{ $baht($errand->item_price) }}</b></div>
                        <div class="ts-kv"><span>ค่าหิ้วของไรเดอร์</span><b>{{ $baht($errand->service_fee) }}</b></div>@endif
                    @if($receiptUrl)<a class="tp-btn tp-btn-sm" style="margin-top:8px;" target="_blank" rel="noopener" href="{{ $receiptUrl }}"><i class="fas fa-receipt" aria-hidden="true"></i> ดูรูปใบเสร็จ</a>@endif
                    @if($errand->rider_compensation > 0)<div class="ts-kv"><span>ค่าเสียเวลาไรเดอร์</span><b>{{ $baht($errand->rider_compensation) }}</b></div>@endif
                    @if($errand->escrow_status !== 'held')<div class="ts-kv"><span>คืนเข้ากระเป๋าแล้ว</span><b>{{ $baht($errand->refunded_amount) }}</b></div>@endif
                    @if($errand->cancel_reason)<p class="ts-help">{{ $errand->cancel_reason }}</p>@endif
                </div>

                @if($showRider)
                    <div data-tour="market.errand.rider" class="tp-card ts-stack">
                        <h2 class="ts-h2">ไรเดอร์</h2>
                        <b>{{ $errand->rider->full_name }}</b>
                        <div class="ts-row">
                            @if($errand->rider->phone)<a class="tp-btn tp-btn-sm" href="tel:{{ preg_replace('/[^0-9+]/', '', $errand->rider->phone) }}"><i class="fas fa-phone" aria-hidden="true"></i> โทร</a>@endif
                            @if($tracking)<a class="tp-btn tp-btn-sm" href="{{ $tracking }}"><i class="fas fa-map-location-dot" aria-hidden="true"></i> ดูตำแหน่งไรเดอร์</a>@endif
                        </div>
                    </div>
                @endif
            </div>

            @if($canCancel)
                <form data-tour="market.errand.cancel" method="POST" action="{{ route('taladsod.errands.cancel', $errand) }}" x-on:submit="ask($event, {{ \Illuminate\Support\Js::from($cancelText) }})">
                    @csrf
                    <button type="submit" class="tp-btn" :disabled="busy"><i class="fas fa-xmark" aria-hidden="true"></i> {{ $status === $E::STATUS_PRICED ? 'ไม่รับราคานี้ ยกเลิก' : 'ยกเลิกรายการ' }}</button>
                    @if($compensation > 0)<p class="ts-help">ไรเดอร์เดินทางไปแล้ว ถ้ายกเลิกตอนนี้จะหักค่าเสียเวลาประมาณ {{ $baht($compensation) }} จากเงินคืน</p>@endif
                </form>
            @elseif($status === $E::STATUS_BUYING)
                <p class="ts-help">ไรเดอร์กำลังซื้อของ ถ้ามีปัญหาโทรหาไรเดอร์หรือติดต่อทีมงาน</p>
            @endif
        </section>
    </div>
</main>
<x-theme-v4.public-footer />
@endsection

@push('scripts')
<script>
    window.tsErrandWatch = function (cfg) {
        let timer = null;
        return {
            busy: false, changed: false,
            init() {
                if (!cfg.watch) { return; }
                timer = setInterval(async () => {
                    if (document.hidden || this.busy || this.changed) { return; }
                    const r = await window.ts.get(cfg.url);
                    if (!r.ok || r.data.version === cfg.version) { return; }
                    // กำลังพิมพ์แบบฟอร์มอยู่ → ขึ้นแถบให้กดเอง ไม่โหลดทับ
                    const el = document.activeElement;
                    if (el && ['TEXTAREA', 'SELECT', 'INPUT'].includes(el.tagName)) { this.changed = true; return; }
                    window.location.reload();
                }, 10000);
            },
            destroy() { clearInterval(timer); },
            lock(e) { if (this.busy) { e.preventDefault(); return; } this.busy = true; },
            ask(e, text) { if (this.busy || !window.confirm(text)) { e.preventDefault(); return; } this.busy = true; }
        };
    };
</script>
@endpush
