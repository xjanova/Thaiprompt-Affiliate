{{--
    📦 ส่งของด่วน ฝั่งผู้ซื้อ — ข้อมูลจาก ExpressDeliveryService::forBuyer() ($ex)
    เรียกคนส่ง POST orders.courier {weight*, vehicle*, note} · ล็อกค่าเรียกจากกระเป๋า กดซ้ำไม่ตัดซ้ำ
    จุดรับ ปลายทาง และรายการของมาจากคำสั่งซื้อ ผู้ซื้อเลือกแค่น้ำหนักกับรถ
--}}
@php
    $exBooking = $ex['booking'];
    $exCourier = $exBooking['courier'] ?? null;
    $exFee = number_format($ex['call_fee'], $ex['call_fee'] == (int) $ex['call_fee'] ? 0 : 2);
    $exMap = fn (?array $p) => $p && ($p['latitude'] ?? null) !== null ? 'https://www.google.com/maps/search/?api=1&query='.$p['latitude'].','.$p['longitude'] : null;
@endphp
<section class="nvm-card nvm-box" id="courier" aria-labelledby="nvm-os-od-ex-h" data-tour="order.order-detail.express">
    <div class="nvm-sec-h"><div><small class="nvm-latin">Express</small><h2 id="nvm-os-od-ex-h">{{ $ex['name'] }}</h2></div></div>

    <div class="nvm-os-who">
        <span class="nvm-os-who__av">@if($exCourier && $exCourier['photo'])<img src="{{ $exCourier['photo'] }}" alt="" loading="lazy">@else<svg class="nvm-ico"><use href="#nvm-i-scooter"/></svg>@endif</span>
        <div class="nvm-os-who__t">
            <b>{{ $ex['stage_text'] }}</b>
            @if($ex['stage'] === 'ready_to_call' || $ex['stage'] === 'preparing')
                <small>{{ $ex['price_note'] }}</small>
            @elseif($ex['stage'] === 'searching')
                <small>ล็อกค่าเรียก {{ $exFee }} บาทไว้แล้ว ถ้าไม่มีคนรับ คืนเต็มจำนวน</small>
            @elseif($ex['stage'] === 'delivered' && $ex['auto_confirm_at'])
                <small>มีปัญหาให้แจ้งก่อน {{ \Illuminate\Support\Carbon::parse($ex['auto_confirm_at'])->timezone('Asia/Bangkok')->format('d/m/Y H:i') }} น. หลังจากนั้นเงินจะเข้าร้าน</small>
            @endif
        </div>
    </div>

    @if($ex['nobody_found'])
        <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>รอบที่แล้วยังไม่มีคนส่งรับงาน คืนค่าเรียกให้แล้ว เรียกใหม่หรือไปรับที่ร้านเองได้</p>
    @endif

    @if($ex['can_call'])
        <form method="POST" action="{{ route('orders.courier', $order->id) }}" class="nvm-form nvm-gap-t" x-data="{ weight: @js(old('weight', $ex['form']['weight'])), vehicle: @js(old('vehicle', $ex['form']['vehicle'])), busy: false }"
              @submit="if (busy) { $event.preventDefault(); return; } busy = true">
            @csrf
            <dl class="nvm-kv">
                <dt>รับของที่</dt><dd>{{ $ex['pickup']['store_name'] ?? '-' }}</dd>
                <dt>ส่งถึง</dt><dd>{{ $ex['destination']['name'] }} {{ $ex['destination']['address'] }}</dd>
                <dt>ของที่ส่ง</dt><dd>{{ $ex['items_text'] }}</dd>
            </dl>
            <fieldset class="nvm-field" style="border:0; padding:0; margin:0;">
                <legend class="nvm-label">น้ำหนักรวมประมาณ <em>*</em></legend>
                <div class="nvm-sn-picks">
                    @foreach($ex['form']['weights'] as $opt)
                        <label class="nvm-sn-pick"><input type="radio" name="weight" value="{{ $opt['key'] }}" x-model="weight" required><span>{{ $opt['label'] }}</span></label>
                    @endforeach
                </div>
                @error('weight')<span class="nvm-err">{{ $message }}</span>@enderror
            </fieldset>
            <fieldset class="nvm-field" style="border:0; padding:0; margin:0;">
                <legend class="nvm-label">รถที่ใช้ <em>*</em></legend>
                <div class="nvm-sn-picks">
                    @foreach($ex['form']['vehicles'] as $opt)
                        <label class="nvm-sn-pick"><input type="radio" name="vehicle" value="{{ $opt['key'] }}" x-model="vehicle" required><span>{{ $opt['label'] }}</span></label>
                    @endforeach
                </div>
                @error('vehicle')<span class="nvm-err">{{ $message }}</span>@enderror
            </fieldset>
            <div class="nvm-field">
                <label class="nvm-label" for="od-courier-note">บอกคนส่งเพิ่ม</label>
                <input id="od-courier-note" name="note" class="nvm-input @error('note') is-bad @enderror" maxlength="300" value="{{ old('note') }}" placeholder="เช่น ของแตกง่าย โทรก่อนถึง">
                @error('note')<span class="nvm-err">{{ $message }}</span>@enderror
            </div>
            <button type="submit" class="nvm-btn nvm-btn--gold nvm-btn--block" :disabled="busy || ! weight || ! vehicle" data-tour="order.order-detail.express-call">
                <svg class="nvm-ico"><use href="#nvm-i-scooter"/></svg><span x-text="busy ? 'กำลังเรียก…' : 'เรียกคนส่งของ ค่าเรียก {{ $exFee }} บาท'">เรียกคนส่งของ ค่าเรียก {{ $exFee }} บาท</span>
            </button>
            @if(session('courier_error_code') === \App\Exceptions\ShopException::INSUFFICIENT_BALANCE)
                <a class="nvm-btn nvm-btn--line nvm-btn--block" href="{{ route('user.wallet.index') }}"><svg class="nvm-ico"><use href="#nvm-i-wallet"/></svg>ไปเติมเงินเข้ากระเป๋า</a>
            @endif
        </form>
    @elseif($ex['call_blocked_reason'] && $ex['stage'] === 'ready_to_call')
        <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>{{ $ex['call_blocked_reason'] }}</p>
    @endif

    @if($order->canConfirmReceived())
        <div class="nvm-os-acts nvm-gap-t">@include('shop.orders.partials.confirm-received')</div>
    @endif

    @if($exBooking)
        <div class="nvm-os-acts nvm-gap-t">
            <a class="nvm-btn nvm-btn--gold nvm-btn--sm" href="{{ $exBooking['url'] }}"><svg class="nvm-ico"><use href="#nvm-i-scooter"/></svg>{{ $exCourier ? 'คุยและตกลงค่าวิ่งกับคนส่ง' : 'ดูงานเรียกคนส่ง' }}</a>
        </div>
    @endif

    {{-- รหัสชุดเดียวกับที่คนส่งใช้: ผู้ซื้อไปรับเองก็ยื่นรหัสนี้ให้ร้าน --}}
    @if($ex['code'])
        <details class="nvm-gap-t">
            <summary class="nvm-label" style="cursor:pointer; min-height:44px; display:flex; align-items:center;">จะไปรับที่ร้านเอง</summary>
            <div style="text-align:center;">
                <small>ยื่นรหัสนี้ให้ร้านตอนรับของ</small>
                <div class="nvm-num nvm-foil" style="font-size:40px; font-weight:800; letter-spacing:10px; margin-top:6px;">{{ $ex['code'] }}</div>
                <small>ห้ามบอกรหัสนี้กับใครก่อนได้ของ คนส่งที่รับงานเห็นรหัสในหน้างานของเขาเอง</small>
            </div>
            <div class="nvm-os-acts nvm-gap-t">
                @if($exMap($ex['pickup']))
                    <a class="nvm-btn nvm-btn--line nvm-btn--sm" target="_blank" rel="noopener" href="{{ $exMap($ex['pickup']) }}"><svg class="nvm-ico"><use href="#nvm-i-pin"/></svg>แผนที่ไปร้าน</a>
                @endif
                @if(! empty($ex['pickup']['phone']))
                    <a class="nvm-btn nvm-btn--line nvm-btn--sm" href="tel:{{ preg_replace('/[^0-9+]/', '', (string) $ex['pickup']['phone']) }}"><svg class="nvm-ico"><use href="#nvm-i-id"/></svg>โทรหาร้าน</a>
                @endif
            </div>
        </details>
    @endif
</section>
