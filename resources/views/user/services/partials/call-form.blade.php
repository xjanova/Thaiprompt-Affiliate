{{--
    ฟอร์มเรียกบริการตามอาชีพ (ธีมโนวา) — ใช้ร่วมกันระหว่างหน้าหมวดอาชีพและหน้าบริการที่มีราคาอ้างอิง
    รับ: $category · $trade (TradeCatalog::publicForm) · $service (ไม่มี = เรียกจากหน้าหมวด)
    - คำถามทุกข้อมาจาก config/service_trades.php เพิ่ม/แก้อาชีพได้โดยไม่ต้องแตะหน้านี้
    - จ่ายผ่านระบบเฉพาะค่าธรรมเนียมต่อบิล ค่างานตกลงกันหลังมีคนรับงาน จ่ายกันเองหรือจ่ายผ่านแพลตฟอร์มก็ได้
    - หน้าที่ include ต้องโหลด services-nfc.css + orders-shipping.css
--}}
@include('shop.orders.partials.map')

@php
    $service = $service ?? null;
    $cfUser = auth()->user();
    $cfWho = $trade['provider'];
    $cfFee = (float) $trade['fee'];
    $cfBaht = fn ($n) => number_format((float) $n, fmod((float) $n, 1.0) == 0.0 ? 0 : 2);
    $cfPlace = $trade['place'];
    $cfBalance = (float) ($cfUser?->wallet?->balance ?? 0);
    $cfShort = $cfBalance < $cfFee;

    // 🪙 เหรียญ TPIX (เมื่อเปิดรับ + รู้ราคา) — เหรียญเข้ากระเป๋าก่อน แล้วจ่ายค่าธรรมเนียมให้อัตโนมัติ · เซิร์ฟเวอร์ตรวจเพดานซ้ำเสมอ
    $cfTpixSettings = app(\App\Services\TpixPay\TpixPaySettings::class);
    $cfTpix = $cfTpixSettings->paymentsEnabled() ? app(\App\Services\TpixPay\TpixPriceService::class)->spot() : null;
    if ($cfTpix && (float) $cfTpixSettings->maxPerPaymentThb() > 0 && $cfFee > (float) $cfTpixSettings->maxPerPaymentThb()) {
        $cfTpix = null;
    }
    $cfPay = old('payment_method', $cfTpix && $cfShort ? 'tpix' : 'wallet');

    // ตัวเลือกของบริการที่มีราคาอ้างอิง (ส่งให้ผู้ให้บริการเห็น ไม่คิดเงินผ่านระบบ)
    $cfOptions = $service
        ? collect(is_array($service->options) ? $service->options : [])->filter(fn ($o) => is_array($o) && filled($o['name'] ?? null))->values()
        : collect();

    $cfWhere = match ($cfPlace) {
        'roadside' => 'ตำแหน่งที่รถจอดอยู่',
        'route' => $trade['route_labels'][0] ?? 'จุดรับ',
        default => 'สถานที่ให้ไปบริการ',
    };
    $cfTo = $trade['route_labels'][1] ?? 'ปลายทาง';
    $cfMapsKey = config('services.google_maps.api_key');

    // ที่อยู่ที่บันทึกไว้ → แตะเลือกได้ ไม่ต้องพิมพ์ซ้ำ (งานรถเสียใช้ตำแหน่งที่รถจอด ไม่ใช่ที่บ้าน)
    $cfAddresses = $cfPlace === 'roadside' || ! $cfUser
        ? collect()
        : \App\Models\ShippingAddress::where('user_id', $cfUser->id)->orderByDesc('is_default')->latest('id')->limit(6)->get()
            ->map(fn ($a) => [
                'title' => $a->recipient_name ?: 'ที่อยู่ที่บันทึกไว้',
                'address' => trim(implode(' ', array_filter([$a->address_line_1, $a->address_line_2, $a->sub_district, $a->district, $a->province, $a->postal_code]))),
                'lat' => $a->hasLocation() ? (float) $a->latitude : null,
                'lng' => $a->hasLocation() ? (float) $a->longitude : null,
            ])->filter(fn ($a) => $a['address'] !== '')->values();

    $cfg = [
        'topics' => array_values(array_map('strval', (array) old('topics', []))),
        'multi' => (bool) $trade['topic']['multi'],
        'hints' => collect($trade['topic']['options'])->filter(fn ($o) => ! empty($o['hint']))->pluck('hint', 'key')->all(),
        'when' => old('urgency', $trade['now'] ? 'now' : 'schedule'),
        'at' => (string) old('scheduled_at', ''),
        'mode' => old('mode', 'onsite'),
        'place' => $cfPlace,
        'from' => ['lat' => old('customer_latitude'), 'lng' => old('customer_longitude')],
        'to' => ['lat' => old('destination.latitude'), 'lng' => old('destination.longitude')],
        'address' => (string) old('customer_address', ''),
        'maxPhotos' => (int) $trade['max_photos'],
        'pay' => $cfPay,
        'walletOk' => ! $cfShort,
        'addresses' => $cfAddresses->all(),
        // เก็บคำตอบไว้ในแท็บนี้ (ไปเติมเงินแล้วกลับมาไม่ต้องกรอกใหม่) · มีค่าจากเซิร์ฟเวอร์แล้ว = ไม่เอาของเก่ามาทับ
        'draftKey' => 'nvm-sn-draft:'.$cfUser?->id.':'.($service ? 's'.$service->id : 'c'.$category->id),
        'fresh' => ! session()->hasOldInput(),
        'hoursUrl' => $category ? route('user.services.call-hours', $category) : null,
    ];
    $cfStep = 0;
@endphp

<form class="nvm-form nvm-sn-call" method="POST" enctype="multipart/form-data" novalidate
      action="{{ $service ? route('user.services.store-booking', $service) : route('user.services.call', $category) }}"
      x-data="nvmServiceCall(@js($cfg))" x-ref="form" @submit="submit($event)" @input.debounce.400ms="keep()" @change="keep()" @pageshow.window="busy = false">
    @csrf

    <p class="nvm-note" x-show="restored" x-cloak><svg class="nvm-ico"><use href="#nvm-i-check"/></svg><span>ใส่คำตอบที่กรอกค้างไว้ให้แล้ว <button type="button" class="nvm-link" @click="forget()">เริ่มกรอกใหม่</button></span></p>

    @if($trade['safety'])
        <p class="nvm-sn-safe" role="note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg><span>{{ $trade['safety'] }}</span></p>
    @endif

    {{-- ── 1. เรื่องที่ต้องการ ── --}}
    <fieldset class="nvm-field" data-tour="service.detail.options" data-need="topics" data-msg="กรุณาเลือก: {{ $trade['topic']['label'] }}">
        <legend class="nvm-sn-step"><i class="nvm-num">{{ ++$cfStep }}</i>{{ $trade['topic']['label'] }} <em>*</em>@if($trade['topic']['multi'])<small>เลือกได้หลายข้อ</small>@endif</legend>
        <div class="nvm-sn-topics">
            @foreach($trade['topic']['options'] as $o)
                <label class="nvm-opt">
                    <input type="{{ $trade['topic']['multi'] ? 'checkbox' : 'radio' }}" name="topics[]" value="{{ $o['key'] }}" @checked(in_array((string) $o['key'], $cfg['topics'], true)) @change="readTopics()">
                    <span><b>{{ $o['label'] }}</b></span>
                </label>
            @endforeach
        </div>
        <template x-for="h in topicHints()" :key="h">
            <p class="nvm-sn-hint"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg><span x-text="h"></span></p>
        </template>
        @error('topics')<span class="nvm-err">{{ $message }}</span>@enderror
    </fieldset>

    {{-- ── 2. คำถามของอาชีพ ── --}}
    @if($trade['questions'] !== [] || $cfOptions->isNotEmpty())
        <div class="nvm-sn-step"><i class="nvm-num">{{ ++$cfStep }}</i>รายละเอียดให้{{ $cfWho }}เตรียมตัว</div>
    @endif
    @foreach($trade['questions'] as $q)
        @php
            $qk = $q['key'];
            $qName = "answers[{$qk}]";
            $qId = "nvm-sn-q-{$qk}";
            $qOld = old("answers.{$qk}");
            $qOldList = array_map('strval', array_filter((array) $qOld, 'is_scalar'));
        @endphp
        <fieldset class="nvm-field" @if($q['private']) data-private @endif @if($q['for'] !== []) x-show="rel(@js($q['for']))" :disabled="! rel(@js($q['for']))" x-cloak @endif
                  @if($q['required']) data-need="{{ $qk }}" data-msg="กรุณาตอบ: {{ $q['label'] }}" @endif>
            <legend class="nvm-label"><span id="{{ $qId }}-l">{{ $q['label'] }}</span>@if($q['required']) <em>*</em>@endif @if($q['private'])<small class="nvm-sn-prv">เห็นหลังรับงานเท่านั้น</small>@endif</legend>
            @if(in_array($q['type'], ['choice', 'multi'], true))
                <div class="nvm-sn-picks">
                    @foreach($q['options'] as $o)
                        <label class="nvm-sn-pick">
                            <input type="{{ $q['type'] === 'multi' ? 'checkbox' : 'radio' }}" name="{{ $qName }}{{ $q['type'] === 'multi' ? '[]' : '' }}" value="{{ $o['key'] }}" @checked(in_array((string) $o['key'], $qOldList, true))>
                            <span>{{ $o['label'] }}</span>
                        </label>
                    @endforeach
                </div>
            @elseif($q['type'] === 'number')
                <span class="nvm-sn-unit">
                    <span class="nvm-sn-qty">
                    <button type="button" @click="bump($el, -1)" aria-label="ลด">−</button>
                    <input id="{{ $qId }}" aria-labelledby="{{ $qId }}-l" class="nvm-input nvm-num" type="number" inputmode="numeric" name="{{ $qName }}" min="{{ $q['min'] }}" max="{{ $q['max'] }}" value="{{ is_scalar($qOld) ? $qOld : '' }}" placeholder="{{ $q['placeholder'] ?? $q['min'] }}">
                    <button type="button" @click="bump($el, 1)" aria-label="เพิ่ม">+</button>
                    </span>
                    @if($q['unit'])<b>{{ $q['unit'] }}</b>@endif
                </span>
            @else
                <input id="{{ $qId }}" aria-labelledby="{{ $qId }}-l" class="nvm-input" type="text" name="{{ $qName }}" maxlength="200" value="{{ is_scalar($qOld) ? $qOld : '' }}" placeholder="{{ $q['placeholder'] }}">
            @endif
            @error("answers.{$qk}")<span class="nvm-err">{{ $message }}</span>@enderror
        </fieldset>
    @endforeach
    @if($cfOptions->isNotEmpty())
        <fieldset class="nvm-field">
            <legend class="nvm-label">ตัวเลือกเพิ่มเติม <small class="nvm-sn-prv">ราคาอ้างอิง จ่ายกับ{{ $cfWho }}</small></legend>
            <div class="nvm-sn-picks">
                @foreach($cfOptions as $option)
                    <label class="nvm-sn-pick">
                        <input type="checkbox" name="selected_options[]" value="{{ $option['name'] }}" @checked(in_array((string) $option['name'], array_map('strval', (array) old('selected_options', [])), true))>
                        <span>{{ $option['name'] }}@if((float) ($option['price'] ?? 0) > 0) <b class="nvm-num">+{{ $cfBaht($option['price']) }} บาท</b>@endif</span>
                    </label>
                @endforeach
            </div>
        </fieldset>
    @endif

    {{-- ── 3. เวลา ── --}}
    <fieldset class="nvm-field" data-tour="service.detail.time">
        <legend class="nvm-sn-step"><i class="nvm-num">{{ ++$cfStep }}</i>ต้องการเมื่อไร <em>*</em></legend>
        @if($trade['now'])
            <div class="nvm-sn-picks">
                <label class="nvm-sn-pick"><input type="radio" name="urgency" value="now" x-model="when"><span>ตอนนี้เลย</span></label>
                <label class="nvm-sn-pick"><input type="radio" name="urgency" value="schedule" x-model="when"><span>นัดวันและเวลา</span></label>
            </div>
        @else
            <input type="hidden" name="urgency" value="schedule">
        @endif
        <div class="nvm-field" @if($trade['now']) x-show="when === 'schedule'" x-cloak @endif>
            <div class="nvm-sn-picks" aria-label="เวลาที่เลือกบ่อย">
                <template x-for="t in quick" :key="t.v"><button type="button" class="nvm-sn-pick nvm-sn-pick--btn" :class="at === t.v && 'is-on'" @click="at = t.v" x-text="t.l"></button></template>
            </div>
            <label class="nvm-sr" for="nvm-sn-at">วันและเวลานัด</label>
            <input id="nvm-sn-at" class="nvm-input nvm-num" type="datetime-local" name="scheduled_at" x-model="at" :min="minAt" :disabled="when === 'now'">
            <small class="nvm-sn-sub">ปรับเวลากันใหม่ได้ตอนคุยกับ{{ $cfWho }}</small>
        </div>
        <div class="nvm-sn-hint" role="status" x-show="off.message" x-cloak>
            <svg class="nvm-ico"><use href="#nvm-i-clock"/></svg>
            <span><span x-text="off.message"></span> <span x-text="when === 'now' ? 'เรียกไว้ก่อนได้ ไม่มีคนรับคืนค่าธรรมเนียมเต็มจำนวน' : 'นัดเวลานี้ได้ แต่อาจไม่มีคนรับ'"></span>
                <button type="button" class="nvm-link" x-show="off.local" @click="when = 'schedule'; at = off.local; keep()" x-text="'นัด' + off.text"></button></span>
        </div>
        @error('scheduled_at')<span class="nvm-err">{{ $message }}</span>@enderror
        <span class="nvm-err" x-show="miss === 'when'" x-cloak>กรุณาเลือกวันและเวลานัด</span>
    </fieldset>

    {{-- ── 4. สถานที่ ── --}}
    <div class="nvm-field" data-tour="service.detail.location" x-ref="where">
        <div class="nvm-sn-step"><i class="nvm-num">{{ ++$cfStep }}</i>{{ $cfWhere }} <em>*</em></div>
        @if($cfPlace === 'flexible')
            <div class="nvm-sn-picks">
                <label class="nvm-sn-pick"><input type="radio" name="mode" value="onsite" x-model="mode"><span>ให้มาหาที่บ้าน</span></label>
                <label class="nvm-sn-pick"><input type="radio" name="mode" value="online" x-model="mode"><span>ทำออนไลน์</span></label>
            </div>
        @endif
        <div class="nvm-sn-loc" x-show="mode !== 'online'">
            @if($cfAddresses->isNotEmpty())
                <div class="nvm-sn-addrs" role="group" aria-label="ที่อยู่ที่บันทึกไว้">
                    <template x-for="(a, i) in addresses" :key="i">
                        <button type="button" class="nvm-sn-pick nvm-sn-pick--btn" :class="address === a.address && 'is-on'" @click="useAddress(a)"><span><b x-text="a.title"></b><small x-text="a.address"></small></span></button>
                    </template>
                </div>
            @endif
            <div class="nvm-sn-pinbar">
                <button type="button" class="nvm-btn nvm-btn--gold nvm-btn--sm" @click="locate()" :disabled="locating"><svg class="nvm-ico"><use href="#nvm-i-pin"/></svg><span x-text="locating ? 'กำลังหาตำแหน่ง' : 'ใช้ตำแหน่งที่อยู่ตอนนี้'">ใช้ตำแหน่งที่อยู่ตอนนี้</span></button>
                @if($cfPlace === 'route')
                    <div class="nvm-sn-picks">
                        <button type="button" class="nvm-sn-pick nvm-sn-pick--btn" :class="target === 'from' && 'is-on'" @click="target = 'from'">ปักหมุด{{ $cfWhere }}</button>
                        <button type="button" class="nvm-sn-pick nvm-sn-pick--btn" :class="target === 'to' && 'is-on'" @click="target = 'to'">ปักหมุด{{ $cfTo }}</button>
                    </div>
                @endif
            </div>
            <div class="nvm-os-map nvm-os-map--sm" x-ref="map" role="application" aria-label="แผนที่ แตะเพื่อปักหมุด ลากหมุดเพื่อปรับ"></div>
            <small class="nvm-sn-sub" x-text="from.lat ? 'ปักหมุดแล้ว ลากหมุดหรือแตะแผนที่เพื่อปรับได้' : 'แตะแผนที่เพื่อปักหมุด หรือกดปุ่มด้านบน'">แตะแผนที่เพื่อปักหมุด หรือกดปุ่มด้านบน</small>
            <span class="nvm-err" x-show="locError" x-text="locError" x-cloak></span>
            <span class="nvm-err" x-show="miss === 'pin'" x-cloak>กรุณาปักหมุดตำแหน่งบนแผนที่</span>
            @error('customer_latitude')<span class="nvm-err">{{ $message }}</span>@enderror
            <input type="hidden" name="customer_latitude" :value="mode === 'online' ? '' : (from.lat ?? '')">
            <input type="hidden" name="customer_longitude" :value="mode === 'online' ? '' : (from.lng ?? '')">

            @if($cfPlace === 'roadside')
                <div class="nvm-field" data-need="landmark" data-msg="กรุณาบอกจุดสังเกตใกล้รถ">
                    <label class="nvm-label" for="nvm-sn-lm">จุดสังเกตใกล้รถ <em>*</em></label>
                    <input id="nvm-sn-lm" class="nvm-input" type="text" name="landmark" maxlength="255" value="{{ old('landmark') }}" placeholder="เช่น เลยปั๊ม ปตท. ขาเข้าเมือง หลัก กม. 12">
                    @error('landmark')<span class="nvm-err">{{ $message }}</span>@enderror
                </div>
                <div class="nvm-field">
                    <label class="nvm-label" for="nvm-sn-addr">ถนนหรือที่อยู่ <small class="nvm-sn-prv">ถ้ารู้</small></label>
                    <input id="nvm-sn-addr" class="nvm-input" type="text" name="customer_address" maxlength="500" x-model="address" placeholder="เช่น ถนนมิตรภาพ ขาออก อ.เมือง">
                </div>
            @else
                <div class="nvm-field" data-need="address" data-msg="กรุณาใส่ที่อยู่">
                    <label class="nvm-label" for="nvm-sn-addr">ที่อยู่ <em>*</em></label>
                    <textarea id="nvm-sn-addr" class="nvm-input nvm-textarea" name="customer_address" rows="2" maxlength="500" x-model="address" placeholder="บ้านเลขที่ ซอย ถนน ตำบล อำเภอ จังหวัด"></textarea>
                    @error('customer_address')<span class="nvm-err">{{ $message }}</span>@enderror
                </div>
                <details class="nvm-sn-more" @if(old('building_name') || old('floor_number') || old('room_number') || old('landmark')) open @endif>
                    <summary>อาคาร ชั้น ห้อง จุดสังเกต</summary>
                    <div class="nvm-sn-2col">
                        <div class="nvm-field"><label class="nvm-label" for="nvm-sn-bd">อาคาร / หมู่บ้าน</label><input id="nvm-sn-bd" class="nvm-input" type="text" name="building_name" maxlength="255" value="{{ old('building_name') }}"></div>
                        <div class="nvm-field"><label class="nvm-label" for="nvm-sn-fl">ชั้น</label><input id="nvm-sn-fl" class="nvm-input" type="text" name="floor_number" maxlength="50" value="{{ old('floor_number') }}"></div>
                        <div class="nvm-field"><label class="nvm-label" for="nvm-sn-rm">ห้อง</label><input id="nvm-sn-rm" class="nvm-input" type="text" name="room_number" maxlength="50" value="{{ old('room_number') }}"></div>
                        <div class="nvm-field"><label class="nvm-label" for="nvm-sn-lm">จุดสังเกต</label><input id="nvm-sn-lm" class="nvm-input" type="text" name="landmark" maxlength="255" value="{{ old('landmark') }}" placeholder="เช่น รั้วสีเขียว"></div>
                    </div>
                </details>
            @endif

            @if($cfPlace === 'route')
                <div class="nvm-field" data-need="destination" data-msg="กรุณาใส่{{ $cfTo }}">
                    <label class="nvm-label" for="nvm-sn-to">{{ $cfTo }} <em>*</em></label>
                    <textarea id="nvm-sn-to" class="nvm-input nvm-textarea" name="destination[address]" rows="2" maxlength="500" placeholder="ชื่อสถานที่หรือที่อยู่">{{ old('destination.address') }}</textarea>
                    @error('destination.address')<span class="nvm-err">{{ $message }}</span>@enderror
                    <input type="hidden" name="destination[latitude]" :value="to.lat ?? ''">
                    <input type="hidden" name="destination[longitude]" :value="to.lng ?? ''">
                </div>
            @endif
            <small class="nvm-sn-sub">ก่อนรับงาน {{ $cfWho }}เห็นแค่ย่านและระยะทาง ที่อยู่เต็มเปิดให้เห็นหลังรับงาน</small>
        </div>
    </div>

    {{-- ── ใครอาจได้งานนี้ + ขอบเขตงานที่เขาบอกไว้ ── --}}
    <section class="nvm-field" data-tour="service.detail.people" x-show="people.length" x-cloak aria-live="polite">
        <div class="nvm-sn-step">{{ $cfWho }}ที่รับงานแบบนี้แถวนี้ <small>ดูขอบเขตงานก่อนเรียก</small></div>
        <ul class="nvm-sn-people">
            <template x-for="(p, i) in people" :key="i">
                <li>
                    <span class="nvm-sn-people__av"><img x-show="p.photo" :src="p.photo" alt="" loading="lazy"><svg class="nvm-ico" x-show="! p.photo"><use href="#nvm-i-user"/></svg></span>
                    <div>
                        <b x-text="p.name"></b>
                        <small class="nvm-num" x-text="[p.rating > 0 && p.reviews > 0 ? '★ ' + Number(p.rating).toFixed(1) + ' (' + p.reviews + ' รีวิว)' : 'ยังไม่มีรีวิว', p.years ? 'ประสบการณ์ ' + p.years + ' ปี' : ''].filter(Boolean).join(' · ')"></small>
                        <span class="nvm-chip nvm-chip--ok" x-show="p.ready">พร้อมรับงาน</span>
                        <p x-show="p.skills.length" x-text="'รับ: ' + p.skills.join(' · ')"></p>
                        <p x-show="p.does" x-text="'ทำได้: ' + p.does"></p>
                        <p x-show="p.not" x-text="'ไม่รับ: ' + p.not"></p>
                    </div>
                </li>
            </template>
        </ul>
        <small class="nvm-sn-sub">ระบบส่งให้คนที่ตรงและใกล้ที่สุดก่อน รับงานแล้วโทรและแชตคุยรายละเอียดกันได้ทันที</small>
    </section>

    {{-- ── 5. รูปและข้อความ ── --}}
    <div class="nvm-field">
        <div class="nvm-sn-step"><i class="nvm-num">{{ ++$cfStep }}</i>รูปและข้อความถึง{{ $cfWho }} <small>ไม่บังคับ</small></div>
        @if($trade['photo'])
            <small class="nvm-sn-sub">{{ $trade['photo'] }}</small>
            <div class="nvm-sn-photos">
                <template x-for="(p, i) in previews" :key="p">
                    <figure><img :src="p" alt=""><button type="button" @click="dropPhoto(i)" aria-label="เอารูปออก"><svg class="nvm-ico"><use href="#nvm-i-x"/></svg></button></figure>
                </template>
                <label x-show="previews.length < {{ (int) $trade['max_photos'] }}" class="nvm-sn-photos__add">
                    <svg class="nvm-ico"><use href="#nvm-i-camera"/></svg><span>เพิ่มรูป</span>
                    <input type="file" accept="image/*" multiple x-ref="picker" @change="addPhotos($event)">
                </label>
            </div>
            <input type="file" name="photos[]" multiple hidden x-ref="photos">
            @if($errors->has('photos') || $errors->has('photos.*'))<span class="nvm-err">{{ $errors->first('photos') ?: $errors->first('photos.*') }}</span>@endif
        @endif
        <label class="nvm-sr" for="nvm-sn-note">ข้อความถึง{{ $cfWho }}</label>
        <textarea id="nvm-sn-note" class="nvm-input nvm-textarea" name="customer_notes" rows="2" maxlength="1000" placeholder="บอกเพิ่มเติมได้ เช่น ที่จอดรถ สุนัข หรือสิ่งที่กังวล">{{ old('customer_notes') }}</textarea>
    </div>

    {{-- ── 6. ผู้ติดต่อ ── --}}
    <details class="nvm-sn-more" data-tour="service.detail.contact" @if($errors->has('contact_phone') || blank($cfUser?->phone)) open @endif>
        <summary>ผู้ติดต่อ: {{ old('contact_name', $cfUser?->name) }}@if(filled(old('contact_phone', $cfUser?->phone))) · <span class="nvm-num">{{ old('contact_phone', $cfUser?->phone) }}</span>@endif</summary>
        <div class="nvm-sn-2col">
            <div class="nvm-field"><label class="nvm-label" for="nvm-sn-cn">ชื่อผู้ติดต่อ</label><input id="nvm-sn-cn" class="nvm-input" type="text" name="contact_name" maxlength="255" value="{{ old('contact_name', $cfUser?->name) }}" autocomplete="name"></div>
            <div class="nvm-field"><label class="nvm-label" for="nvm-sn-cp">เบอร์โทรสำรอง</label><input id="nvm-sn-cp" class="nvm-input nvm-num" type="tel" name="contact_phone" maxlength="20" value="{{ old('contact_phone', $cfUser?->phone) }}" autocomplete="tel">@error('contact_phone')<span class="nvm-err">{{ $message }}</span>@enderror</div>
        </div>
    </details>

    {{-- ── 7. ค่าธรรมเนียม ── --}}
    <div class="nvm-sn-fee" data-tour="service.detail.total">
        <div><span>ค่าธรรมเนียมต่อบิล</span><b class="nvm-num">{{ $cfBaht($cfFee) }} บาท</b></div>
        <p>ค่างานตกลงกับ{{ $cfWho }}หลังรับงาน โทรและแชตกันในระบบได้ฟรี @if(\App\Services\ServiceTrades\JobPayments::enabled()) แล้วเลือกจ่ายกันเอง หรือจ่ายผ่านแพลตฟอร์มให้พักเงินไว้จนงานเสร็จ @else แล้วจ่ายกันโดยตรง @endif</p>
        <p>กดเรียกแล้วระบบล็อก {{ $cfBaht($cfFee) }} บาทไว้ในกระเป๋าก่อน ตัดเมื่อมีคนรับงานเท่านั้น ไม่มีคนรับหรือยกเลิกก่อนมีคนรับ ปลดล็อกให้ทันที</p>
        <p>{{ $cfWho }}ยกเลิกหลังรับงาน คืนให้เต็มจำนวน ถ้าคุณยกเลิกหลังมีคนรับงานแล้ว ไม่คืนค่าธรรมเนียม</p>
    </div>
    <fieldset class="nvm-field" data-tour="service.detail.payment">
        <legend class="nvm-label">จ่ายค่าธรรมเนียมด้วย</legend>
        <div class="nvm-opts nvm-opts--2">
            <label class="nvm-opt">
                <input type="radio" name="payment_method" value="wallet" x-model="pay" @checked($cfPay === 'wallet')>
                <span class="nvm-opt__ic"><svg class="nvm-ico"><use href="#nvm-i-wallet"/></svg></span>
                <span><b>กระเป๋าเงิน</b><small class="nvm-num">ยอดคงเหลือ ฿{{ number_format($cfBalance, 2) }}</small></span>
            </label>
            @if($cfTpix)
                <label class="nvm-opt">
                    <input type="radio" name="payment_method" value="tpix" x-model="pay" @checked($cfPay === 'tpix')>
                    <span class="nvm-opt__ic"><svg class="nvm-ico"><use href="#nvm-i-cash"/></svg></span>
                    <span><b>เหรียญ TPIX</b><small class="nvm-num">ประมาณ {{ number_format($cfFee / max((float) $cfTpix['price_thb'], 0.000001), 4) }} TPIX</small></span>
                </label>
            @endif
        </div>
        @if($cfShort)
            <p class="nvm-note is-bad" x-show="pay === 'wallet'"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg><span>ยอดในกระเป๋าไม่พอค่าธรรมเนียม <a href="{{ route('user.wallet.topup') }}">เติมเงิน</a> ก่อน แล้วกลับมาเรียก</span></p>
        @endif
        @error('payment_method')<span class="nvm-err">{{ $message }}</span>@enderror
    </fieldset>

    <p class="nvm-err" role="alert" x-show="missText" x-text="missText" x-cloak></p>
    <button type="submit" class="nvm-btn nvm-btn--gold nvm-w-full" data-tour="service.detail.submit" :disabled="busy || (pay === 'wallet' && ! walletOk)">
        <svg class="nvm-ico"><use href="#nvm-i-check"/></svg><span x-text="busy ? 'กำลังส่ง' : @js($trade['call'].' · '.$cfBaht($cfFee).' บาท')">{{ $trade['call'] }} · {{ $cfBaht($cfFee) }} บาท</span>
    </button>
</form>

@push('scripts')
@if($cfMapsKey)
    <script>window.nvmSnMapsReady = function () {};</script>
    <script src="https://maps.googleapis.com/maps/api/js?key={{ urlencode($cfMapsKey) }}&callback=nvmSnMapsReady" async defer></script>
@endif
<script>
/**
 * ฟอร์มเรียกบริการ — แสดงคำถามตามเรื่องที่เลือก · ปักหมุดบนแผนที่ · แนบรูป · ชี้ช่องที่ยังไม่ครบ · กันกดซ้ำ
 */
function nvmServiceCall(cfg) {
    const pad = (n) => String(n).padStart(2, '0');
    // datetime-local ไม่มีโซนเวลา → ใช้เวลาท้องถิ่นของเครื่อง
    const stamp = (d) => d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
    const num = (v) => { const n = parseFloat(v); return Number.isFinite(n) && n !== 0 ? n : null; };

    return {
        topics: cfg.topics, when: cfg.when, at: cfg.at, mode: cfg.mode, address: cfg.address, pay: cfg.pay, walletOk: cfg.walletOk,
        from: { lat: num(cfg.from.lat), lng: num(cfg.from.lng) },
        to: { lat: num(cfg.to.lat), lng: num(cfg.to.lng) },
        addresses: cfg.addresses, restored: false,
        target: 'from', minAt: '', quick: [], previews: [], locating: false, locError: '', miss: '', missText: '', busy: false,
        off: { message: '', text: '', local: '' }, people: [], offTimer: null, offSeq: 0,

        init() {
            this.minAt = stamp(new Date(Date.now() + 15 * 60000));
            const at = (days, h) => { const d = new Date(); d.setDate(d.getDate() + days); d.setHours(h, 0, 0, 0); return d; };
            this.quick = [['วันนี้ 18:00', at(0, 18)], ['พรุ่งนี้ 09:00', at(1, 9)], ['พรุ่งนี้ 13:00', at(1, 13)], ['พรุ่งนี้ 18:00', at(1, 18)]]
                .filter((q) => q[1].getTime() > Date.now() + 3600000).map((q) => ({ l: q[0], v: stamp(q[1]) }));
            if (cfg.fresh) { this.restore(); }
            this.$nextTick(() => this.mount());
            ['when', 'at', 'from', 'mode', 'topics'].forEach((k) => this.$watch(k, () => this.askHours()));
            this.askHours();
        },

        /** เวลาที่เลือกมีคนทำงานไหม และใครอาจได้งานนี้ — ถามเซิร์ฟเวอร์หลังหยุดเปลี่ยนค่าครู่หนึ่ง ถามไม่ได้ = ไม่แสดงอะไร */
        askHours() {
            clearTimeout(this.offTimer);
            const seq = ++this.offSeq;
            this.off = { message: '', text: '', local: '' };
            if (! cfg.hoursUrl || (this.when !== 'now' && ! this.at)) { this.people = []; return; }
            this.offTimer = setTimeout(async () => {
                const q = new URLSearchParams(this.when === 'now' ? { urgency: 'now' } : { urgency: 'schedule', at: this.at });
                this.topics.forEach((t) => q.append('topics[]', t));
                if (this.mode === 'online') { q.set('mode', 'online'); }
                if (this.mode !== 'online' && this.from.lat) { q.set('latitude', this.from.lat); q.set('longitude', this.from.lng); }
                try {
                    const res = await fetch(cfg.hoursUrl + '?' + q, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    const body = res.ok ? await res.json() : null;
                    if (seq !== this.offSeq || ! body || ! body.data) { return; }
                    this.people = body.data.people || [];
                    if (! body.data.off_hours) { return; }
                    this.off = { message: body.data.message || '', text: body.data.next_text || '', local: body.data.next_local || '' };
                } catch (e) { /* ออฟไลน์อยู่ → เรียกได้ตามปกติ */ }
            }, 500);
        },

        // ── จำคำตอบไว้ในแท็บนี้ ──
        keep() {
            try {
                const skip = ['_token', 'topics[]', 'urgency', 'scheduled_at', 'mode', 'customer_address', 'customer_latitude', 'customer_longitude', 'destination[latitude]', 'destination[longitude]', 'payment_method', 'photos[]'];
                const hidden = new Set(Array.from(this.$root.querySelectorAll('[data-private] [name]')).map((i) => i.name));
                const fields = Array.from(new FormData(this.$root).entries()).filter((e) => typeof e[1] === 'string' && e[1] !== '' && ! skip.includes(e[0]) && ! hidden.has(e[0]));
                sessionStorage.setItem(cfg.draftKey, JSON.stringify({ f: fields, topics: this.topics, when: this.when, at: this.at, mode: this.mode, address: this.address, from: this.from, to: this.to }));
            } catch (e) { /* เบราว์เซอร์ปิดที่เก็บข้อมูล → กรอกตามปกติ */ }
        },
        restore() {
            let d = null;
            try { d = JSON.parse(sessionStorage.getItem(cfg.draftKey)); } catch (e) { return; }
            if (! d || ! Array.isArray(d.f) || ! Array.isArray(d.topics)) { return; }
            const inputs = Array.from(this.$root.elements);
            this.topics = d.topics.filter((k) => inputs.some((i) => i.name === 'topics[]' && i.value === k));
            inputs.filter((i) => i.name === 'topics[]').forEach((i) => { i.checked = this.topics.includes(i.value); });
            d.f.forEach(([name, value]) => inputs.filter((i) => i.name === name).forEach((i) => {
                if (i.type === 'radio' || i.type === 'checkbox') { i.checked = i.checked || i.value === value; } else if (i.type !== 'hidden') { i.value = value; }
            }));
            if (inputs.some((i) => i.name === 'urgency' && i.value === d.when)) { this.when = d.when; }
            if (d.at && d.at > this.minAt) { this.at = d.at; }
            if (['onsite', 'online'].includes(d.mode)) { this.mode = d.mode; }
            this.address = String(d.address || this.address);
            ['from', 'to'].forEach((w) => { if (d[w] && num(d[w].lat)) { this[w] = { lat: num(d[w].lat), lng: num(d[w].lng) }; } });
            this.restored = this.topics.length > 0 || this.address !== cfg.address;
        },
        forget() {
            this.drop();
            location.reload();
        },
        drop() { try { sessionStorage.removeItem(cfg.draftKey); } catch (e) { /* ไม่มีที่เก็บก็ไม่มีอะไรให้ล้าง */ } },

        /** ปุ่ม − + ของช่องตัวเลข (อยู่ในช่วงที่กำหนดเสมอ) */
        bump(button, step) {
            const i = button.parentElement.querySelector('input');
            const min = i.min === '' ? 0 : Number(i.min), max = i.max === '' ? 999999 : Number(i.max);
            const next = i.value === '' ? min : Number(i.value) + step;
            i.value = Math.min(max, Math.max(min, next));
            i.dispatchEvent(new Event('change', { bubbles: true }));
        },
        useAddress(a) {
            this.address = a.address;
            if (a.lat) {
                this.setPin('from', a.lat, a.lng);
                const m = this.$refs.map._m;
                if (m) { m.setView([a.lat, a.lng], 17); }
            }
            this.keep();
        },

        readTopics() {
            this.topics = Array.from(this.$refs.form.querySelectorAll('input[name="topics[]"]:checked')).map((i) => i.value);
            this.missText = '';
        },
        rel(keys) { return keys.some((k) => this.topics.includes(k)); },
        topicHints() { return this.topics.map((k) => cfg.hints[k]).filter(Boolean); },

        // ── แผนที่ (ตัวแผนที่เก็บนอก Alpine — proxy ทำให้ Leaflet ลากหมุดเพี้ยน) ──
        mount() {
            const el = this.$refs.map;
            if (! el || el._m || ! window.nvmOsMap || ! window.nvmOsMap.ready()) { return; }
            const p = this.from.lat ? this.from : { lat: 15.87, lng: 100.99 };
            el._m = window.nvmOsMap.create(el, p.lat, p.lng, this.from.lat ? 16 : 6);
            el._pins = {};
            if (this.from.lat) { this.draw('from'); }
            if (this.to.lat) { this.draw('to'); }
            el._m.on('click', (e) => this.setPin(this.target, e.latlng.lat, e.latlng.lng));
        },
        draw(which) {
            const el = this.$refs.map, p = this[which];
            if (! el._m || ! p.lat) { return; }
            if (el._pins[which]) { el._pins[which].setLatLng([p.lat, p.lng]); return; }
            const pin = el._pins[which] = window.nvmOsMap.pin(el._m, p.lat, p.lng, which === 'to' ? 'shop' : 'home');
            pin.dragging && pin.dragging.enable();
            pin.on('dragend', () => { const ll = pin.getLatLng(); this[which] = { lat: ll.lat, lng: ll.lng }; this.keep(); });
        },
        setPin(which, lat, lng) {
            this[which] = { lat: lat, lng: lng };
            if (this.miss === 'pin') { this.miss = ''; this.missText = ''; }
            this.draw(which);
            this.keep();
        },
        locate() {
            this.locError = '';
            if (! navigator.geolocation) { this.locError = 'เครื่องนี้หาตำแหน่งไม่ได้ แตะแผนที่เพื่อปักหมุดแทน'; return; }
            this.locating = true;
            navigator.geolocation.getCurrentPosition((pos) => {
                this.locating = false;
                this.setPin('from', pos.coords.latitude, pos.coords.longitude);
                const m = this.$refs.map._m;
                if (m) { m.setView([this.from.lat, this.from.lng], 17); }
                this.reverse();
            }, (err) => {
                this.locating = false;
                this.locError = err.code === 1 ? 'ยังไม่ได้อนุญาตให้ใช้ตำแหน่ง เปิดสิทธิ์แล้วลองใหม่ หรือแตะแผนที่เพื่อปักหมุด' : 'หาตำแหน่งไม่สำเร็จ ลองใหม่ หรือแตะแผนที่เพื่อปักหมุด';
            }, { enableHighAccuracy: true, timeout: 15000 });
        },
        async reverse() {
            // เติมที่อยู่ให้เมื่อช่องยังว่าง (ไม่ทับสิ่งที่ลูกค้าพิมพ์เอง)
            if (! (window.google && google.maps && google.maps.Geocoder) || this.address.trim()) { return; }
            try {
                const res = await new google.maps.Geocoder().geocode({ location: { lat: this.from.lat, lng: this.from.lng } });
                if (res.results && res.results[0] && ! this.address.trim()) { this.address = res.results[0].formatted_address; }
            } catch (e) { /* ลูกค้าพิมพ์ที่อยู่เองได้ */ }
        },

        // ── รูป: ช่องเลือกรูปเติมได้หลายรอบ แล้วรวมใส่ช่องที่ส่งจริง ──
        files: [],
        syncPhotos() {
            const dt = new DataTransfer();
            this.files.forEach((f) => dt.items.add(f));
            this.$refs.photos.files = dt.files;
        },
        addPhotos(event) {
            for (const f of Array.from(event.target.files || [])) {
                if (this.files.length >= cfg.maxPhotos) { break; }
                if (! f.type.startsWith('image/')) { continue; }
                this.files.push(f);
                this.previews.push(URL.createObjectURL(f));
            }
            event.target.value = '';
            this.syncPhotos();
        },
        dropPhoto(i) {
            URL.revokeObjectURL(this.previews[i]);
            this.previews.splice(i, 1);
            this.files.splice(i, 1);
            this.syncPhotos();
        },

        /** ช่องบังคับช่องแรกที่ยังว่าง (ข้ามช่องที่ซ่อนอยู่) */
        firstMissing() {
            for (const box of this.$refs.form.querySelectorAll('[data-need]')) {
                if (box.disabled || box.offsetParent === null) { continue; }
                const inputs = Array.from(box.querySelectorAll('input, textarea')).filter((i) => i.type !== 'hidden');
                const ok = inputs.some((i) => (i.type === 'radio' || i.type === 'checkbox') ? i.checked : i.value.trim() !== '');
                if (! ok) { return { box: box, key: box.dataset.need, text: box.dataset.msg }; }
            }
            return null;
        },
        submit(event) {
            if (this.busy) { event.preventDefault(); return; }
            this.miss = '';
            this.missText = '';
            let bad = null;
            if (this.when !== 'now' && ! this.at) { bad = { box: document.getElementById('nvm-sn-at'), key: 'when', text: 'กรุณาเลือกวันและเวลานัด' }; }
            if (! bad && this.mode !== 'online' && ! this.from.lat) { bad = { box: this.$refs.where, key: 'pin', text: 'กรุณาปักหมุดตำแหน่งบนแผนที่' }; }
            const need = this.firstMissing();
            // เลื่อนไปช่องที่อยู่บนสุดก่อน จะได้ไล่กรอกลงมาทางเดียว
            if (need && (! bad || (need.box.compareDocumentPosition(bad.box) & Node.DOCUMENT_POSITION_FOLLOWING))) { bad = need; }
            if (bad) {
                event.preventDefault();
                this.miss = bad.key;
                this.missText = bad.text;
                bad.box.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }
            this.busy = true;
            this.drop();
        },
    };
}
</script>
@endpush
