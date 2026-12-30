{{--
    รายละเอียดงาน (provider.bookings.show)
    ตัวแปร: booking, job (null = งานรุ่นเดิมที่จ่ายค่างานผ่านระบบ), opened (รับงานแล้ว = เห็นชื่อ เบอร์ ที่อยู่เต็ม), provider, pageTitle
--}}
@extends('layouts.provider-nova')

@section('title', $pageTitle)

@php
    $ui = \App\Support\RiderWebUi::class;
    $panel = \App\Support\ProviderPanel::class;
    $state = $panel::jobStatus($booking);
    $icon = \App\Support\TradeArt::large($panel::categoryOf($booking));
    $steps = $job['steps'] ?? ['เริ่มเดินทาง', 'เริ่มบริการ', 'เสร็จสิ้น'];
    $phone = $booking->contact_phone ?: $booking->user?->phone;
    $waiting = in_array($booking->status, \App\Models\ServiceBooking::AWAITING_PROVIDER_STATUSES, true);
    $working = $booking->isAccepted();
    $spot = $opened ? $booking->locations->firstWhere('type', 'service_location') : null;
    $spotLines = $spot ? array_filter([
        trim(implode(' ', array_filter([$spot->building_name, $spot->floor_number ? 'ชั้น '.$spot->floor_number : null, $spot->room_number ? 'ห้อง '.$spot->room_number : null]))),
        $spot->landmark ? 'จุดสังเกต: '.$spot->landmark : null,
    ]) : [];

    // ความคืบหน้า: รับงาน → เดินทาง → ทำงาน → จบงาน
    $at = ['provider_accepted' => 1, 'provider_on_way' => 1, 'in_progress' => 2, 'completed' => 4][$booking->status] ?? 0; // = จำนวนขั้นที่ผ่านแล้ว
    $moving = $booking->status !== 'provider_accepted'; // เพิ่งรับงาน = ยังไม่ออกเดินทาง
    $progress = collect(['รับงาน', 'เดินทาง', 'ทำงาน', 'จบงาน'])->map(fn ($label, $i) => ['label' => $label, 'state' => $i < $at ? 'done' : ($i === $at && $moving ? 'current' : 'todo')])->all();

    $next = match ($booking->status) {
        'provider_accepted' => ['provider.bookings.start-journey', $steps[0]],
        'provider_on_way' => ['provider.bookings.start-service', $steps[1]],
        default => null,
    };
@endphp

@section('content')
<div class="nvm-stack" x-data="{ ask: null, sent: false }">
    <section class="nvm-ph" aria-labelledby="pv-job-h">
        <div class="nvm-ph__in">
            <div class="nvm-ph__txt">
                <div class="nvm-eyebrow nvm-num">{{ $booking->booking_number }}</div>
                <h1 id="pv-job-h">{{ $job['headline'] ?? $booking->display_name }}</h1>
                <p class="nvm-ph__lead">{{ $booking->display_name }} · {{ $job ? $job['when_text'] : $booking->scheduled_at?->format('d/m/Y H:i').' น.' }}</p>
                <div class="nvm-pills"><span class="nvm-pill {{ ['ok' => 'nvm-pill--ok', 'warn' => 'nvm-pill--warn', 'info' => 'nvm-pill--gold'][$state['tone']] ?? 'nvm-pill--glass' }}"><svg class="nvm-ico"><use href="#nvm-i-{{ $state['icon'] }}"/></svg>{{ $state['text'] }}</span></div>
            </div>
            @if($icon)<img class="nvm-ph__art" src="{{ $icon }}" alt="" width="140" height="140">@endif
        </div>
    </section>

    @if($at > 0)
        <div class="nvm-card nvm-box">@include('user.rider.partials.steps', ['steps' => $progress, 'stepsLabel' => 'ความคืบหน้างาน'])</div>
    @endif

    {{-- ── ปุ่มหลัก ─────────────────────────────────────── --}}
    @if($waiting || $working)
        <section class="nvm-card nvm-box nvm-pv-stack" aria-label="ทำรายการกับงานนี้" data-tour="provider.job.actions">
            @if($waiting)
                @if($booking->provider_response_deadline)
                    <span class="nvm-pv-count" x-data="pvCountdown(@js($booking->provider_response_deadline->toIso8601String()))" :class="late ? 'is-late' : ''"><svg class="nvm-ico"><use href="#nvm-i-clock"/></svg><span class="nvm-num" x-text="text"></span></span>
                @endif
                <div class="nvm-pv-answer">
                    <form method="POST" action="{{ route('provider.bookings.accept', $booking) }}" x-on:submit="sent ? $event.preventDefault() : sent = true">@csrf<button type="submit" class="nvm-btn nvm-btn--gold" :disabled="sent"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>รับงานนี้</button></form>
                    <button type="button" class="nvm-btn nvm-btn--line" x-on:click="$dispatch('pv-reject', { url: @js(route('provider.bookings.reject', $booking)) })">ไม่รับ</button>
                </div>
            @else
                <div class="nvm-rd-acts">
                    @if($next)
                        <form method="POST" action="{{ route($next[0], $booking) }}" x-on:submit="sent ? $event.preventDefault() : sent = true">@csrf<button type="submit" class="nvm-btn nvm-btn--gold" :disabled="sent"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>{{ $next[1] }}</button></form>
                    @elseif($booking->status === 'in_progress')
                        <button type="button" class="nvm-btn nvm-btn--gold" x-on:click="ask = 'complete'"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>{{ $steps[2] }}</button>
                    @endif
                    @if($phone && ! $job)
                        <a class="nvm-btn nvm-btn--line" href="tel:{{ $phone }}">โทรหาลูกค้า</a>
                    @endif
                    @unless($job['online'] ?? false)
                        <a class="nvm-btn nvm-btn--line" href="{{ route('provider.bookings.track', $booking) }}"><svg class="nvm-ico"><use href="#nvm-i-pin"/></svg>แผนที่นำทาง</a>
                    @endunless
                    @if($job && $job['can_withdraw'])
                        <button type="button" class="nvm-btn nvm-btn--line" x-on:click="ask = 'withdraw'">ไปไม่ได้ คืนงาน</button>
                    @endif
                </div>
            @endif
        </section>
    @endif

    @if($job && $job['can_chat'])
        {{-- แชตและโทรในระบบกับลูกค้า --}}
        @include('order-chat._widget', ['chatType' => 'service', 'chatOrderId' => $booking->id])
    @endif

    {{-- 📦 ส่งของด่วน: ต้องไปรับของออเดอร์ไหน + รหัสที่ต้องยื่นให้ร้าน --}}
    @if($job['order'] ?? null)
        <section class="nvm-card nvm-box" aria-labelledby="pv-order-h" data-tour="provider.job.order">
            <div class="nvm-sec-h"><div><small class="nvm-latin">Order</small><h2 id="pv-order-h">รับของที่ {{ $job['order']['store_name'] }}</h2></div></div>
            <dl class="nvm-kv">
                <dt>คำสั่งซื้อ</dt><dd class="nvm-num">#{{ $job['order']['order_number'] }}</dd>
                <dt>จำนวนของ</dt><dd class="nvm-num">{{ number_format($job['order']['items_count']) }} ชิ้น</dd>
            </dl>
            @if($job['order']['code'])
                <div class="nvm-gap-t" style="text-align:center;">
                    <small>ยื่นรหัสนี้ให้ร้านตอนรับของ</small>
                    <div class="nvm-num nvm-foil" style="font-size:40px; font-weight:800; letter-spacing:10px; margin-top:6px;">{{ $job['order']['code'] }}</div>
                </div>
                <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>ตรวจของกับร้านก่อนยื่นรหัส ร้านกรอกรหัสแล้วค่อยเริ่มงานส่งได้</p>
            @elseif($job['order']['handed_over'])
                <p class="nvm-note is-ok"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>รับของจากร้านแล้ว</p>
            @endif
        </section>
    @endif

    <div class="nvm-split">
        <div class="nvm-stack">
            @if($job)
                <section class="nvm-card nvm-box" aria-labelledby="pv-in-h" data-tour="provider.job.intake">
                    <div class="nvm-sec-h"><div><small class="nvm-latin">Request</small><h2 id="pv-in-h">สิ่งที่ลูกค้าแจ้ง</h2></div></div>
                    @include('provider.bookings._intake', ['job' => $job])
                </section>
                @if($job['can_propose'] || $job['agreement'])
                    @include('provider.bookings._agreement', ['booking' => $booking, 'job' => $job])
                @endif
                @if($job['checklist'] !== [] && ! in_array($booking->status, ['completed', 'cancelled'], true))
                    <section class="nvm-card nvm-box" aria-labelledby="pv-chk-h">
                        <div class="nvm-sec-h"><div><small class="nvm-latin">Checklist</small><h2 id="pv-chk-h">ก่อนออกไปทำงาน</h2></div></div>
                        <div class="nvm-pv-lines">
                            @foreach($job['checklist'] as $line)<p class="nvm-pv-line"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg><span>{{ $line }}</span></p>@endforeach
                        </div>
                    </section>
                @endif
            @elseif($booking->items->isNotEmpty())
                <section class="nvm-card nvm-box" aria-labelledby="pv-items-h">
                    <div class="nvm-sec-h"><div><small class="nvm-latin">Items</small><h2 id="pv-items-h">รายการที่จอง</h2></div></div>
                    <dl class="nvm-kv">@foreach($booking->items as $item)<dt>{{ $item->name }}@if($item->quantity > 1) x{{ $item->quantity }}@endif</dt><dd class="nvm-num">฿{{ number_format((float) $item->subtotal, 2) }}</dd>@endforeach</dl>
                </section>
            @endif
            @if(! $job && $opened && $booking->customer_notes)
                <section class="nvm-card nvm-box" aria-labelledby="pv-note-h">
                    <div class="nvm-sec-h"><div><small class="nvm-latin">Notes</small><h2 id="pv-note-h">หมายเหตุจากลูกค้า</h2></div></div>
                    <p class="nvm-rd-pre">{{ $booking->customer_notes }}</p>
                </section>
            @endif
        </div>

        <div class="nvm-stack">
            <section class="nvm-card nvm-box" aria-labelledby="pv-cus-h" data-tour="provider.job.customer">
                <div class="nvm-sec-h"><div><small class="nvm-latin">Customer</small><h2 id="pv-cus-h">ลูกค้าและสถานที่</h2></div></div>
                @if($opened)
                    <dl class="nvm-kv">
                        <dt>ชื่อ</dt><dd>{{ $booking->contact_name ?: $booking->user?->name }}</dd>
                        @if($phone && $working)<dt>เบอร์สำรอง</dt><dd><a class="nvm-link nvm-num" href="tel:{{ $phone }}">{{ $phone }}</a></dd>@endif
                    </dl>
                @else
                    <p class="nvm-pv-line"><svg class="nvm-ico"><use href="#nvm-i-lock"/></svg><span>ชื่อ เบอร์ และที่อยู่เต็มเปิดให้ดูหลังรับงาน</span></p>
                @endif
                @if($booking->customer_address)
                    <div class="nvm-pv-lines nvm-gap-t">
                        <p class="nvm-pv-line"><svg class="nvm-ico"><use href="#nvm-i-pin"/></svg><span>{{ $opened ? $booking->customer_address : (\App\Services\ServiceTrades\BookingIntakePresenter::roughArea((string) $booking->customer_address) ?? 'ดูที่อยู่ได้หลังรับงาน') }}</span></p>
                        @foreach($spotLines as $line)<p class="nvm-pv-line"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg><span>{{ $line }}</span></p>@endforeach
                    </div>
                    @if($opened && $booking->customer_latitude && $booking->customer_longitude)
                        <a class="nvm-btn nvm-btn--line nvm-btn--sm nvm-gap-t" href="https://www.google.com/maps/dir/?api=1&destination={{ $booking->customer_latitude }},{{ $booking->customer_longitude }}" target="_blank" rel="noopener"><svg class="nvm-ico"><use href="#nvm-i-up"/></svg>เปิด Google Maps</a>
                    @endif
                @endif
            </section>

            <section class="nvm-card nvm-box" aria-labelledby="pv-pay-h" data-tour="provider.job.money">
                <div class="nvm-sec-h"><div><small class="nvm-latin">Income</small><h2 id="pv-pay-h">ค่างาน</h2></div></div>
                @if($job)
                    @if($job['agreed_price'] !== null)<dl class="nvm-kv"><dt>ราคาที่ตกลงกัน</dt><dd class="nvm-num nvm-kv__total">฿{{ $ui::money($job['agreed_price']) }}</dd></dl>@endif
                    @if($job['payment'] && $job['payment']['state'] !== 'none')
                        @include('provider.bookings._payment', ['booking' => $booking, 'pay' => $job['payment']])
                    @endif
                    @if(! $job['payment'] || in_array($job['payment']['state'], ['none', 'refunded'], true))
                    <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-cash"/></svg><span>เก็บจากลูกค้าโดยตรงได้เต็มจำนวน ถ้าลูกค้าเลือกจ่ายผ่านแพลตฟอร์ม ระบบพักเงินให้และหัก GP {{ $gpPercent }}% จากค่างาน@if($job['reference_price']) · ลูกค้าเห็นราคาอ้างอิง {{ number_format((float) $job['reference_price'], 0) }} บาท @endif</span></p>
                    @endif
                @else
                    <dl class="nvm-kv">
                        <dt>ราคารวม</dt><dd class="nvm-num">฿{{ number_format((float) $booking->total_amount, 2) }}</dd>
                        <dt>ค่าแพลตฟอร์ม ({{ $ui::money($booking->platform_fee_percentage) }}%)</dt><dd class="nvm-num">-฿{{ number_format((float) $booking->platform_fee_amount, 2) }}</dd>
                        @if((float) $booking->provider_pv_amount > 0)<dt>ค่าการตลาด ({{ $ui::money($booking->provider_pv_percentage) }}%)</dt><dd class="nvm-num">-฿{{ number_format((float) $booking->provider_pv_amount, 2) }}</dd>@endif
                        <dt class="nvm-kv__total">คุณได้รับ</dt><dd class="nvm-kv__total nvm-num">฿{{ number_format((float) $booking->provider_earnings, 2) }}</dd>
                    </dl>
                    <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-wallet"/></svg>เข้ากระเป๋าเงินของคุณหลังจบงาน</p>
                @endif
            </section>
        </div>
    </div>

    {{-- ── ยืนยันก่อนจบงาน ───────────────────────────────── --}}
    @if($booking->status === 'in_progress')
        <div class="nvm-modal" :class="ask === 'complete' && 'is-open'" x-show="ask === 'complete'" x-cloak x-transition.opacity role="dialog" aria-modal="true" aria-labelledby="pv-done-h" x-on:click.self="ask = null" x-on:keydown.escape.window="ask = null">
            <form class="nvm-card nvm-modal__box" method="POST" action="{{ route('provider.bookings.complete', $booking) }}" x-on:submit="sent ? $event.preventDefault() : sent = true">
                @csrf
                <h2 id="pv-done-h">จบงานนี้ใช่ไหม</h2>
                <p>{{ $job && $job['agreed_price'] === null ? 'งานนี้ยังไม่ได้ใส่ราคาที่ตกลงกัน ถ้าจบเลย หน้ารายได้จะไม่นับยอดของงานนี้' : (($job['payment']['state'] ?? null) === 'held' ? 'จบแล้วย้อนกลับไม่ได้ ลูกค้าตรวจงานแล้วยืนยัน ค่างานจะเข้ากระเป๋าคุณ' : 'จบแล้วย้อนกลับไม่ได้ และลูกค้าจะให้คะแนนคุณได้') }}</p>
                <div class="nvm-filter__btns"><button type="button" class="nvm-btn nvm-btn--line" x-on:click="ask = null">ยังก่อน</button><button type="submit" class="nvm-btn nvm-btn--gold" :disabled="sent">จบงาน</button></div>
            </form>
        </div>
    @endif

    @if($job && $job['can_withdraw'])
        <div class="nvm-modal" :class="ask === 'withdraw' && 'is-open'" x-show="ask === 'withdraw'" x-cloak x-transition.opacity role="dialog" aria-modal="true" aria-labelledby="pv-wd-h" x-on:click.self="ask = null" x-on:keydown.escape.window="ask = null">
            <form class="nvm-card nvm-modal__box" method="POST" action="{{ route('provider.bookings.withdraw', $booking) }}" x-on:submit="sent ? $event.preventDefault() : sent = true">
                @csrf
                <h2 id="pv-wd-h">คืนงานนี้</h2>
                <p>ระบบจะหาคนใหม่ให้ลูกค้าทันที โทรบอกลูกค้าก่อนจะดีที่สุด{{ in_array($job['payment']['state'] ?? null, ['held', 'disputed'], true) ? ' ค่างานที่พักไว้คืนลูกค้าเต็มจำนวน' : '' }}</p>
                <label class="nvm-sr" for="pv-wd-r">เหตุผล</label>
                <textarea id="pv-wd-r" class="nvm-input" name="reason" required rows="3" maxlength="500" placeholder="เหตุผล เช่น รถเสีย ติดงานด่วน"></textarea>
                <div class="nvm-filter__btns"><button type="button" class="nvm-btn nvm-btn--line" x-on:click="ask = null">ปิด</button><button type="submit" class="nvm-btn nvm-btn--bad" :disabled="sent">คืนงาน</button></div>
            </form>
        </div>
    @endif
</div>
@if($waiting)
    @include('provider.partials.reject-modal')
@endif
@endsection

@push('scripts')
    @include('provider.partials.scripts')
@endpush
