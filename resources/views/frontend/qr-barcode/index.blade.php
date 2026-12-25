{{--
 | สตูดิโอ QR — ผู้เยี่ยมชมใช้ได้เลย · สมาชิกได้สินค้าจากร้าน ลิงก์ติดตาม และคลังเพิ่ม
 | ตรรกะทั้งหมด: public/theme-nova/member/qr-studio.js · ตัววาด: qr-art.js · ค่าที่เลือกได้: config/qr_studio.php
 --}}
@extends(auth()->check() ? 'layouts.user-nova' : 'layouts.app')

@section('title', 'สตูดิโอ QR')

@php
    $qsImg = asset('images/qr');
    $qsKinds = [
        'product' => ['bag', 'สินค้าในร้าน', 'เลือกแล้วได้ลิงก์เลย'],
        'mine' => ['shop', 'ลิงก์ของฉัน', 'หน้าร้าน ลิงก์ชวน'],
        'url' => ['link', 'ลิงก์เว็บ', 'เว็บไหนก็ได้'],
        'line' => ['line', 'LINE', 'เพิ่มเพื่อน'],
        'wifi' => ['wifi', 'WiFi', 'สแกนแล้วต่อเลย'],
        'phone' => ['phone', 'เบอร์โทร', 'สแกนแล้วโทร'],
        'vcard' => ['vcard', 'นามบัตร', 'บันทึกรายชื่อ'],
        'map' => ['map', 'แผนที่', 'พามาที่ร้าน'],
        'text' => ['text', 'ข้อความ', 'อะไรก็ได้'],
        'email' => ['email', 'อีเมล', 'พร้อมหัวข้อ'],
        'sms' => ['sms', 'SMS', 'พร้อมข้อความ'],
    ];
    $qsBodies = ['square' => 'เหลี่ยม', 'soft' => 'มนนุ่ม', 'dots' => 'จุดกลม', 'liquid' => 'หยดน้ำ', 'bars' => 'แท่งตั้ง', 'lines' => 'เส้นนอน', 'leaf' => 'ใบไม้', 'diamond' => 'ข้าวหลามตัด'];
    $qsFrames = ['square' => 'เหลี่ยม', 'rounded' => 'มน', 'circle' => 'วงกลม', 'leaf' => 'ใบไม้', 'thai' => 'ย่อมุมไทย'];
    $qsBalls = ['square' => 'เหลี่ยม', 'rounded' => 'มน', 'circle' => 'กลม', 'leaf' => 'ใบไม้', 'diamond' => 'ข้าวหลามตัด'];
    $qsLayouts = ['qr' => ['QR อย่างเดียว', 'ไปวางในงานของคุณ'], 'frame' => ['กรอบคำชวน', 'มีข้อความชวนสแกน'], 'poster' => ['โปสเตอร์', 'ตั้งโต๊ะหรือติดผนัง'], 'tag' => ['ป้ายราคา', 'ติดชั้นวางสินค้า']];
    $qsCta = ['pill' => 'ป้ายมน', 'bubble' => 'กล่องคำพูด', 'ticket' => 'ตั๋ว', 'ribbon' => 'ริบบิ้น', 'phone' => 'มือถือ'];
    $qsWords = ['สแกนเลย', 'สแกนสั่งซื้อ', 'สแกนดูเมนู', 'สแกนรับส่วนลด', 'เพิ่มเพื่อน LINE', 'สแกนต่อ WiFi'];
@endphp

@section('content')
@include('frontend.qr-barcode.partials.base')
<script type="application/json" id="qr-studio-config">{!! json_encode($studio, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>

<div @class(['qs', 'qs--guest' => ! auth()->check()]) x-data="qrStudio">
    {{-- ── หัวหน้า ── --}}
    <header class="qs-hero">
        <div class="qs-hero__txt">
            <span class="qs-eyebrow">สตูดิโอ QR</span>
            <h1>QR สวยระดับป้ายหน้าร้าน สแกนติดจริง</h1>
            <p>แต่งสี รูปทรง โลโก้ แล้วได้ป้ายพร้อมพิมพ์ ใช้ฟรี วาดบนเครื่องของคุณเอง</p>
            <div class="qs-hero__acts">
                @auth
                    <a class="nvm-btn nvm-btn--gold" href="{{ route('qr-barcode.library') }}"><svg class="nvm-ico"><use href="#nvm-i-grid"/></svg>คลัง QR ของฉัน</a>
                @else
                    <button type="button" class="nvm-btn nvm-btn--gold" @click="login()"><svg class="nvm-ico"><use href="#nvm-i-user"/></svg>เข้าสู่ระบบ ทำ QR จากสินค้า</button>
                @endauth
                <a class="nvm-btn nvm-btn--ghost" href="{{ route('qr-barcode.scanner') }}"><svg class="nvm-ico"><use href="#nvm-i-camera"/></svg>สแกน QR</a>
            </div>
        </div>
        <div class="qs-hero__art" aria-hidden="true">
            <img class="qs-hero__eve" src="{{ asset('images/classroom/eve-marketer.webp') }}" alt="" decoding="async">
            <img class="qs-hero__fly qs-hero__fly--a" src="{{ $qsImg }}/icons/bag.webp" alt="">
            <img class="qs-hero__fly qs-hero__fly--b" src="{{ $qsImg }}/icons/wifi.webp" alt="">
            <img class="qs-hero__fly qs-hero__fly--c" src="{{ $qsImg }}/icons/map.webp" alt="">
        </div>
    </header>

    <div class="qs-modes" data-tour="marketing.qr.type" role="tablist" aria-label="ชนิดของโค้ด">
        <button type="button" role="tab" :aria-selected="mode === 'qrcode'" :class="mode === 'qrcode' && 'is-on'" @click="mode = 'qrcode'"><svg class="nvm-ico"><use href="#nvm-i-qr"/></svg>QR Code</button>
        <button type="button" role="tab" :aria-selected="mode === 'barcode'" :class="mode === 'barcode' && 'is-on'" @click="mode = 'barcode'; step = 1"><span class="qs-barico" aria-hidden="true"></span>บาร์โค้ด</button>
    </div>

    <div class="qs-grid">
        <div class="qs-work">
            {{-- ── แถบขั้นตอน (QR เท่านั้น) ── --}}
            <nav class="qs-steps" data-tour="marketing.qr.steps" x-show="mode === 'qrcode'" aria-label="ขั้นตอน">
                @foreach([1 => 'เนื้อหา', 2 => 'แต่งสวย', 3 => 'ทำป้าย'] as $n => $name)
                    <button type="button" :class="{ 'is-on': step === {{ $n }}, 'is-done': {{ $n }} < step }" :aria-current="step === {{ $n }} ? 'step' : null" @click="step = {{ $n }}"><i>{{ $n }}</i><span>{{ $name }}</span></button>
                @endforeach
            </nav>

            {{-- ══ ขั้น 1: เนื้อหา ══ --}}
            <section class="nvm-card qs-panel" data-step="1" x-show="mode === 'qrcode' && step === 1">
                <h2>อยากให้สแกนแล้วได้อะไร</h2>
                <div class="qs-kinds" data-tour="marketing.qr.kinds" role="radiogroup" aria-label="ชนิดเนื้อหา">
                    @foreach($qsKinds as $id => [$icon, $name, $hint])
                        <button type="button" role="radio" :aria-checked="kind === '{{ $id }}'" :class="kind === '{{ $id }}' && 'is-on'" @click="setKind('{{ $id }}')">
                            <img src="{{ $qsImg }}/icons/{{ $icon }}.webp" alt="" width="52" height="52" loading="lazy"><b>{{ $name }}</b><small>{{ $hint }}</small>
                        </button>
                    @endforeach
                </div>

                <div class="qs-form">
                    {{-- สินค้าในร้าน --}}
                    <div x-show="kind === 'product'">
                        @auth
                            @include('frontend.qr-barcode.partials.products')
                        @else
                            <div class="qs-gate"><img src="{{ $qsImg }}/icons/shop.webp" alt="" width="84" height="84"><div><b>ทำ QR จากสินค้าในร้านของคุณ</b><p>เข้าสู่ระบบแล้วเลือกสินค้าได้เลย ชื่อ ราคา รูป และลิงก์มาครบ พิมพ์ป้ายทั้งร้านพร้อมกันได้ สิ่งที่ทำค้างไว้ไม่หาย</p><button type="button" class="nvm-btn nvm-btn--gold" @click="login()">เข้าสู่ระบบ</button></div></div>
                        @endauth
                    </div>

                    {{-- หน้าร้าน / ลิงก์ชวน --}}
                    <div x-show="kind === 'mine'">
                        @auth
                            <div class="qs-links" role="radiogroup" aria-label="ลิงก์ของฉัน">
                                <template x-for="l in cfg.links" :key="l.type">
                                    <button type="button" role="radio" :aria-checked="!! link && link.type === l.type" :class="link && link.type === l.type && 'is-on'" @click="chooseLink(l)">
                                        <img :src="l.image || '{{ $qsImg }}/icons/' + (l.type === 'referral' ? 'vcard' : 'shop') + '.webp'" alt="" width="56" height="56">
                                        <span><b x-text="l.label"></b><small x-text="l.hint" :class="! l.live && 'is-warn'"></small></span>
                                        <svg class="nvm-ico"><use href="#nvm-i-check"/></svg>
                                    </button>
                                </template>
                            </div>
                            <div class="nvm-empty" x-show="! cfg.links.length"><img src="{{ asset('images/nova/deco/lantern.webp') }}" alt=""><b>ยังไม่มีลิงก์ของคุณ</b>เปิดร้านหรือสมัครเป็นนักธุรกิจก่อน แล้วลิงก์จะขึ้นที่นี่เอง</div>
                        @else
                            <div class="qs-gate"><img src="{{ $qsImg }}/icons/vcard.webp" alt="" width="84" height="84"><div><b>ลิงก์หน้าร้านและลิงก์ชวนเพื่อน</b><p>เข้าสู่ระบบแล้วลิงก์ของคุณจะขึ้นมาให้เลือก ไม่ต้องคัดลอกมาวางเอง</p><button type="button" class="nvm-btn nvm-btn--gold" @click="login()">เข้าสู่ระบบ</button></div></div>
                        @endauth
                    </div>

                    <div x-show="kind === 'url'" class="nvm-field">
                        <label class="nvm-label" for="qs-url">ลิงก์เว็บ</label>
                        <input class="nvm-input" id="qs-url" type="url" inputmode="url" autocomplete="off" placeholder="เช่น facebook.com/ชื่อเพจ" x-model="f.url" :class="error() && 'is-bad'">
                    </div>

                    <div x-show="kind === 'line'" class="nvm-field">
                        <label class="nvm-label" for="qs-line">LINE ID หรือลิงก์เพิ่มเพื่อน</label>
                        <input class="nvm-input" id="qs-line" autocomplete="off" placeholder="เช่น myshop หรือ @myshop" x-model="f.line" :class="error() && 'is-bad'">
                        <span class="nvm-help">บัญชีร้าน (LINE OA) ใส่ @ นำหน้าด้วยนะคะ</span>
                    </div>

                    <div x-show="kind === 'phone'" class="nvm-field">
                        <label class="nvm-label" for="qs-phone">เบอร์โทร</label>
                        <input class="nvm-input" id="qs-phone" type="tel" inputmode="tel" placeholder="เช่น 081 234 5678" x-model="f.phone" :class="error() && 'is-bad'">
                    </div>

                    <div x-show="kind === 'wifi'" class="qs-two">
                        <div class="nvm-field"><label class="nvm-label" for="qs-ssid">ชื่อ WiFi</label><input class="nvm-input" id="qs-ssid" autocomplete="off" x-model="f.ssid"></div>
                        <div class="nvm-field"><label class="nvm-label" for="qs-pass">รหัสผ่าน WiFi</label><input class="nvm-input" id="qs-pass" type="text" autocomplete="off" spellcheck="false" x-model="f.pass" :disabled="f.sec === 'nopass'" :class="f.sec === 'nopass' && 'nvm-input--off'"></div>
                        <div class="nvm-field"><label class="nvm-label" for="qs-sec">การป้องกัน</label><select class="nvm-input" id="qs-sec" x-model="f.sec"><option value="WPA">WPA / WPA2 / WPA3 (ทั่วไป)</option><option value="WEP">WEP (รุ่นเก่า)</option><option value="nopass">ไม่มีรหัสผ่าน</option></select></div>
                        <label class="nvm-check qs-mid"><input type="checkbox" :checked="!! f.hide" @change="f.hide = $event.target.checked ? '1' : ''">WiFi นี้ซ่อนชื่อไว้</label>
                        @auth<p class="nvm-note qs-wide"><svg class="nvm-ico"><use href="#nvm-i-lock"/></svg>ถ้ากดเก็บเข้าคลัง รหัส WiFi จะถูกเก็บในบัญชีของคุณด้วย ถ้าไม่อยากให้เก็บ ให้กดดาวน์โหลดอย่างเดียว</p>@endauth
                    </div>

                    <div x-show="kind === 'vcard'" class="qs-two">
                        <div class="nvm-field"><label class="nvm-label" for="qs-name">ชื่อ</label><input class="nvm-input" id="qs-name" x-model="f.name"></div>
                        <div class="nvm-field"><label class="nvm-label" for="qs-tel">เบอร์โทร</label><input class="nvm-input" id="qs-tel" type="tel" inputmode="tel" x-model="f.tel"></div>
                        <div class="nvm-field"><label class="nvm-label" for="qs-org">ร้านหรือบริษัท</label><input class="nvm-input" id="qs-org" x-model="f.org"></div>
                        <div class="nvm-field"><label class="nvm-label" for="qs-role">ตำแหน่ง</label><input class="nvm-input" id="qs-role" x-model="f.role"></div>
                        <div class="nvm-field"><label class="nvm-label" for="qs-mail">อีเมล</label><input class="nvm-input" id="qs-mail" type="email" x-model="f.mail"></div>
                        <div class="nvm-field"><label class="nvm-label" for="qs-web">เว็บไซต์</label><input class="nvm-input" id="qs-web" type="url" x-model="f.web"></div>
                        <div class="nvm-field qs-wide"><label class="nvm-label" for="qs-addr">ที่อยู่</label><input class="nvm-input" id="qs-addr" x-model="f.addr"></div>
                    </div>

                    <div x-show="kind === 'map'" class="nvm-field">
                        <label class="nvm-label" for="qs-place">ชื่อสถานที่ หรือลิงก์จาก Google Maps</label>
                        <input class="nvm-input" id="qs-place" autocomplete="off" placeholder="เช่น ตลาดไทยพร้อมบางใหญ่ นนทบุรี" x-model="f.place" :class="error() && 'is-bad'">
                        <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm qs-self" @click="locate()"><svg class="nvm-ico"><use href="#nvm-i-pin"/></svg>ใช้ตำแหน่งที่ฉันอยู่ตอนนี้</button>
                    </div>

                    <div x-show="kind === 'text'" class="nvm-field">
                        <label class="nvm-label" for="qs-text">ข้อความ</label>
                        <textarea class="nvm-input" id="qs-text" rows="4" maxlength="1200" placeholder="สแกนแล้วจะเห็นข้อความนี้ ไม่ต้องต่ออินเทอร์เน็ต" x-model="f.text"></textarea>
                    </div>

                    <div x-show="kind === 'email'" class="qs-two">
                        <div class="nvm-field"><label class="nvm-label" for="qs-mailto">ส่งถึงอีเมล</label><input class="nvm-input" id="qs-mailto" type="email" x-model="f.mailto" :class="error() && 'is-bad'"></div>
                        <div class="nvm-field"><label class="nvm-label" for="qs-subject">หัวข้อ</label><input class="nvm-input" id="qs-subject" x-model="f.subject"></div>
                        <div class="nvm-field qs-wide"><label class="nvm-label" for="qs-body">ข้อความเริ่มต้น</label><textarea class="nvm-input" id="qs-body" rows="3" maxlength="600" x-model="f.body"></textarea></div>
                    </div>

                    <div x-show="kind === 'sms'" class="qs-two">
                        <div class="nvm-field"><label class="nvm-label" for="qs-smsto">ส่งถึงเบอร์</label><input class="nvm-input" id="qs-smsto" type="tel" inputmode="tel" x-model="f.smsto"></div>
                        <div class="nvm-field"><label class="nvm-label" for="qs-smsbody">ข้อความเริ่มต้น</label><input class="nvm-input" id="qs-smsbody" maxlength="300" x-model="f.smsbody"></div>
                    </div>

                    <p class="nvm-err qs-err" x-show="error()" x-text="error()" role="alert"></p>

                    {{-- ลิงก์ติดตาม --}}
                    <div class="qs-track" x-show="isLink() && ! pick.multi">
                        @auth
                            <label class="qs-switch"><input type="checkbox" x-model="tracked"><i aria-hidden="true"></i><span><b>ลิงก์ติดตาม</b><small>นับว่ามีคนสแกนกี่ครั้ง และเปลี่ยนปลายทางทีหลังได้โดยไม่ต้องพิมพ์ป้ายใหม่</small></span></label>
                            <label class="qs-switch" x-show="tracked && cfg.canRefer && ! (kind === 'mine' && link && link.type === 'referral')"><input type="checkbox" x-model="refer"><i aria-hidden="true"></i><span><b>คนที่สแกนแล้วสมัครใหม่ ให้อยู่ในสายงานของฉัน</b><small>ใช้กับคนที่ยังไม่เป็นสมาชิกและสมัครหลังสแกนภายใน 30 นาที ถ้าเขามีคนชวนอยู่ก่อนแล้วจะไม่เปลี่ยน</small></span></label>
                            <p class="nvm-note" x-show="tracked && kind === 'url'"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>เว็บนอกระบบบางเว็บจะมีหน้าบอกปลายทางให้ลูกค้ากดต่อหนึ่งครั้ง เพื่อความปลอดภัย</p>
                        @else
                            <button type="button" class="qs-switch qs-switch--off" @click="login()"><i aria-hidden="true"></i><span><b>ลิงก์ติดตาม <em>สำหรับสมาชิก</em></b><small>นับยอดสแกน และเปลี่ยนปลายทางทีหลังได้โดยไม่ต้องพิมพ์ป้ายใหม่</small></span></button>
                        @endauth
                    </div>
                </div>
                <div class="qs-next" x-show="! pick.multi || kind !== 'product'"><button type="button" class="nvm-btn nvm-btn--gold" @click="step = 2">ต่อไป แต่งให้สวย<svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg></button></div>
            </section>

            {{-- ══ ขั้น 2: แต่งสวย ══ --}}
            <section class="nvm-card qs-panel" data-step="2" x-show="mode === 'qrcode' && step === 2" x-cloak>
                <h2>แบบสำเร็จรูป</h2>
                <div class="qs-looks">
                    <template x-for="l in looks" :key="l.id">
                        <button type="button" :class="look === l.id && 'is-on'" :aria-pressed="look === l.id" @click="applyLook(l)"><img :src="thumb(Object.assign({ body: 'liquid', frame: 'rounded', ball: 'circle' }, l.s))" alt="" width="96" height="96"><span x-text="l.name"></span></button>
                    </template>
                </div>

                <h3>รูปทรงจุด</h3>
                <div class="qs-shapes qs-shapes--body">
                    @foreach($qsBodies as $id => $name)
                        <button type="button" :class="style.body === '{{ $id }}' && 'is-on'" :aria-pressed="style.body === '{{ $id }}'" @click="set('body', '{{ $id }}')"><span><img :src="thumb({ body: '{{ $id }}' })" alt=""></span><small>{{ $name }}</small></button>
                    @endforeach
                </div>
                <div class="qs-two qs-two--gap">
                    <div>
                        <h3>กรอบมุม</h3>
                        <div class="qs-shapes qs-shapes--eye">
                            @foreach($qsFrames as $id => $name)
                                <button type="button" :class="style.frame === '{{ $id }}' && 'is-on'" :aria-pressed="style.frame === '{{ $id }}'" @click="set('frame', '{{ $id }}')"><span><img :src="thumb({ frame: '{{ $id }}' })" alt=""></span><small>{{ $name }}</small></button>
                            @endforeach
                        </div>
                    </div>
                    <div>
                        <h3>จุดในมุม</h3>
                        <div class="qs-shapes qs-shapes--eye">
                            @foreach($qsBalls as $id => $name)
                                <button type="button" :class="style.ball === '{{ $id }}' && 'is-on'" :aria-pressed="style.ball === '{{ $id }}'" @click="set('ball', '{{ $id }}')"><span><img :src="thumb({ ball: '{{ $id }}' })" alt=""></span><small>{{ $name }}</small></button>
                            @endforeach
                        </div>
                    </div>
                </div>

                <h3>สี</h3>
                <div class="qs-colors">
                    <div class="nvm-seg" role="group" aria-label="แบบสี">
                        <button type="button" :class="style.fill === 'solid' && 'is-on'" @click="setFill('solid')">สีเดียว</button>
                        <button type="button" :class="style.fill === 'linear' && 'is-on'" @click="setFill('linear')">ไล่สี</button>
                        <button type="button" :class="style.fill === 'radial' && 'is-on'" @click="setFill('radial')">ไล่จากกลาง</button>
                    </div>
                    <div class="qs-swatches">
                        <label class="qs-color"><input type="color" :value="style.c1" @input="set('c1', $event.target.value)"><span>สี QR</span></label>
                        <label class="qs-color" x-show="style.fill !== 'solid'"><input type="color" :value="style.c2" @input="set('c2', $event.target.value)"><span>สีที่สอง</span></label>
                        <label class="qs-color"><input type="color" :value="style.eye || style.c1" @input="set('eye', $event.target.value)"><span>สีกรอบมุม</span></label>
                        <label class="qs-color"><input type="color" :value="style.eyeball || style.eye || style.c1" @input="set('eyeball', $event.target.value)"><span>สีจุดในมุม</span></label>
                        <label class="qs-color" x-show="! style.clear"><input type="color" :value="style.bg" @input="set('bg', $event.target.value)"><span>พื้นหลัง</span></label>
                    </div>
                    <div class="qs-row">
                        <label class="nvm-check"><input type="checkbox" :checked="style.clear" @change="set('clear', $event.target.checked)">พื้นหลังโปร่งใส</label>
                        <button type="button" class="nvm-link" x-show="style.eye || style.eyeball" @click="set('eye', null); set('eyeball', null)">ใช้สีมุมเดียวกับ QR</button>
                        <label class="qs-range" x-show="style.fill === 'linear'"><span>ทิศไล่สี</span><input type="range" min="0" max="360" step="15" :value="style.angle" @input="set('angle', Number($event.target.value))"></label>
                    </div>
                </div>

                <h3>โลโก้ตรงกลาง</h3>
                <div class="qs-logos">
                    <button type="button" :class="style.logo === 'none' && 'is-on'" @click="set('logo', 'none')" aria-label="ไม่ใส่โลโก้"><svg class="nvm-ico"><use href="#nvm-i-close"/></svg><small>ไม่ใส่</small></button>
                    <button type="button" x-show="source() && source().image" :class="style.logo === 'source' && 'is-on'" @click="set('logo', 'source')"><img :src="source() ? source().image : ''" alt=""><small>รูปของฉัน</small></button>
                    <button type="button" :class="style.logo === 'upload' && 'is-on'" @click="style.logoData && style.logo !== 'upload' ? set('logo', 'upload') : $refs.logo.click()"><template x-if="style.logoData"><img :src="style.logoData" alt=""></template><svg class="nvm-ico" x-show="! style.logoData"><use href="#nvm-i-plus"/></svg><small x-text="style.logoData ? (style.logo === 'upload' ? 'เปลี่ยนรูป' : 'โลโก้ฉัน') : 'อัปโหลด'"></small></button>
                    <button type="button" :class="style.logo === 'brand' && 'is-on'" @click="set('logo', 'brand')"><img src="{{ asset('images/brand/thaiprompt-mark.png') }}" alt=""><small>ไทยพร้อม</small></button>
                    @foreach(['shop' => 'ร้านค้า', 'food' => 'อาหาร', 'heart' => 'หัวใจ', 'star' => 'ดาว', 'phone' => 'โทร', 'line' => 'แชต', 'wifi' => 'WiFi', 'pin' => 'แผนที่'] as $id => $name)
                        <button type="button" :class="style.logo === '{{ $id }}' && 'is-on'" @click="set('logo', '{{ $id }}')"><svg class="qs-logoico" viewBox="0 0 24 24" aria-hidden="true"><path fill-rule="evenodd" :d="window.QrArt.ICONS['{{ $id }}']"/></svg><small>{{ $name }}</small></button>
                    @endforeach
                    <input type="file" class="nvm-sr" x-ref="logo" accept="image/png,image/jpeg,image/webp" tabindex="-1" aria-label="เลือกรูปโลโก้" @change="uploadLogo($event)">
                </div>
                <div class="qs-row" x-show="style.logo !== 'none'">
                    <label class="qs-range"><span>ขนาดโลโก้</span><input type="range" min="12" max="28" step="1" :value="style.logoSize" @input="set('logoSize', Number($event.target.value))"></label>
                    <div class="nvm-seg" role="group" aria-label="แผ่นรองโลโก้">
                        <button type="button" :class="style.plate === 'circle' && 'is-on'" @click="set('plate', 'circle')">รองวงกลม</button>
                        <button type="button" :class="style.plate === 'rounded' && 'is-on'" @click="set('plate', 'rounded')">รองเหลี่ยม</button>
                        <button type="button" :class="style.plate === 'none' && 'is-on'" @click="set('plate', 'none')">ไม่รอง</button>
                    </div>
                </div>
                <div class="qs-next"><button type="button" class="nvm-btn nvm-btn--line" @click="step = 1">ย้อนกลับ</button><button type="button" class="nvm-btn nvm-btn--gold" @click="step = 3">ต่อไป ทำป้าย<svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg></button></div>
            </section>

            {{-- ══ ขั้น 3: ทำป้าย ══ --}}
            <section class="nvm-card qs-panel" data-step="3" x-show="mode === 'qrcode' && step === 3" x-cloak>
                <h2>เอาไปใช้แบบไหน</h2>
                <div class="qs-layouts" role="radiogroup" aria-label="แบบไฟล์">
                    @foreach($qsLayouts as $id => [$name, $hint])
                        <button type="button" role="radio" :aria-checked="card.layout === '{{ $id }}'" :class="card.layout === '{{ $id }}' && 'is-on'" @click="setLayout('{{ $id }}')"><span class="qs-lay qs-lay--{{ $id }}" aria-hidden="true"><i></i></span><b>{{ $name }}</b><small>{{ $hint }}</small></button>
                    @endforeach
                </div>

                <div x-show="card.layout === 'frame'">
                    <h3>แบบกรอบ</h3>
                    <div class="nvm-picks">
                        @foreach($qsCta as $id => $name)
                            <button type="button" :class="card.frame === '{{ $id }}' && 'is-on'" :aria-pressed="card.frame === '{{ $id }}'" @click="card.frame = '{{ $id }}'">{{ $name }}</button>
                        @endforeach
                    </div>
                </div>

                <div x-show="card.layout === 'poster'">
                    <h3>พื้นหลัง</h3>
                    <div class="qs-posters" role="radiogroup" aria-label="พื้นหลังโปสเตอร์">
                        @foreach($studio['options']['posters'] as $id => $theme)
                            <button type="button" role="radio" :aria-checked="card.poster === '{{ $id }}'" :class="card.poster === '{{ $id }}' && 'is-on'" @click="setPoster('{{ $id }}')"><img src="{{ $qsImg }}/posters/{{ $id }}-sm.webp" alt="" width="120" height="180" loading="lazy"><small>{{ $theme['name'] }}</small></button>
                        @endforeach
                    </div>
                </div>

                <div class="qs-cardform" x-show="card.layout !== 'qr'">
                    <div class="nvm-field" x-show="card.layout === 'poster' || (card.layout === 'frame' && card.frame === 'phone')">
                        <label class="nvm-label" for="qs-c-head">หัวข้อใหญ่</label>
                        <input class="nvm-input" id="qs-c-head" maxlength="80" x-model="card.headline" @input="touch('headline')">
                    </div>
                    <div class="nvm-field">
                        <label class="nvm-label" for="qs-c-cta">ข้อความชวนสแกน</label>
                        <input class="nvm-input" id="qs-c-cta" maxlength="40" x-model="card.cta" @input="touch('cta')">
                        <div class="nvm-picks qs-words">
                            @foreach($qsWords as $w)<button type="button" :class="card.cta === '{{ $w }}' && 'is-on'" @click="card.cta = '{{ $w }}'; touch('cta')">{{ $w }}</button>@endforeach
                        </div>
                    </div>
                    <div class="qs-two" x-show="card.layout === 'poster' || card.layout === 'tag'">
                        <div class="nvm-field"><label class="nvm-label" for="qs-c-name">ชื่อสินค้าหรือบริการ</label><input class="nvm-input" id="qs-c-name" maxlength="120" x-model="card.name" @input="touch('name')"></div>
                        <div class="nvm-field"><label class="nvm-label" for="qs-c-price">ราคา</label><input class="nvm-input" id="qs-c-price" maxlength="40" placeholder="เช่น ฿120" x-model="card.price" @input="touch('price')"></div>
                    </div>
                    <div class="nvm-field" x-show="card.layout !== 'frame' || card.frame === 'phone'"><label class="nvm-label" for="qs-c-shop">ชื่อร้าน</label><input class="nvm-input" id="qs-c-shop" maxlength="80" x-model="card.shop" @input="touch('shop')"></div>
                    <div class="qs-row">
                        <label class="qs-color" x-show="card.layout === 'frame' || card.layout === 'tag'"><input type="color" x-model="card.color"><span>สีป้าย</span></label>
                        <label class="nvm-check" x-show="card.layout === 'poster' && source() && source().image"><input type="checkbox" x-model="card.image">ใส่รูปสินค้าบนโปสเตอร์</label>
                    </div>
                </div>
                <div class="qs-next"><button type="button" class="nvm-btn nvm-btn--line" @click="step = 2">ย้อนกลับ</button></div>
            </section>

            {{-- ══ บาร์โค้ด ══ --}}
            <section class="nvm-card qs-panel" data-tour="marketing.qr.barcode" x-show="mode === 'barcode'" x-cloak>
                <h2>บาร์โค้ดสินค้า</h2>
                <div class="qs-bars" role="radiogroup" aria-label="รูปแบบบาร์โค้ด">
                    <template x-for="(b, id) in bars" :key="id"><button type="button" role="radio" :aria-checked="barFormat === id" :class="barFormat === id && 'is-on'" @click="barFormat = id"><b x-text="b.name"></b><small x-text="b.use"></small></button></template>
                </div>
                <div class="qs-form">
                    <div class="nvm-field">
                        <label class="nvm-label" for="qs-bar">รหัส</label>
                        <input class="nvm-input" id="qs-bar" autocomplete="off" x-model="barValue" :placeholder="'เช่น ' + bars[barFormat].sample" :class="(error() || (barBad && barValue)) && 'is-bad'">
                        <span class="nvm-help" x-show="! error() && ! (barBad && barValue)" x-text="bars[barFormat].hint"></span>
                        <span class="nvm-err" x-show="error()" x-text="error()" role="alert"></span>
                        <span class="nvm-err" x-show="! error() && barBad && barValue" role="alert">หลักตรวจสอบตัวสุดท้ายไม่ถูกต้อง ลองตัดออกหนึ่งหลัก ระบบจะเติมให้เอง</span>
                    </div>
                    <div class="nvm-field"><label class="nvm-label" for="qs-barlabel">ข้อความเหนือบาร์โค้ด (ไม่ใส่ก็ได้)</label><input class="nvm-input" id="qs-barlabel" maxlength="60" placeholder="เช่น ชื่อสินค้า 120 บาท" x-model="bar.label"></div>
                    <div class="qs-row">
                        <label class="qs-color"><input type="color" x-model="bar.color"><span>สี</span></label>
                        <label class="qs-range"><span>ความสูง</span><input type="range" min="30" max="160" step="5" x-model.number="bar.height"></label>
                        <label class="qs-range"><span>ความหนา</span><input type="range" min="1" max="4" step="1" x-model.number="bar.width"></label>
                        <label class="nvm-check"><input type="checkbox" x-model="bar.text">แสดงตัวเลขใต้บาร์</label>
                    </div>
                    <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>เลข EAN และ UPC สำหรับขายในห้างต้องขอจากสถาบันรหัสสากล ถ้าใช้ในร้านตัวเองเลือก CODE 128 ได้เลย</p>
                </div>
            </section>
        </div>

        {{-- ══ ตัวอย่างสด ══ --}}
        <aside class="qs-side" x-ref="side">
            <div class="nvm-card qs-view">
                <div class="qs-stage" data-tour="marketing.qr.preview" :class="mode === 'barcode' ? 'is-bar' : 'is-' + card.layout">
                    <div class="qs-frame" x-show="mode === 'qrcode'">
                        <canvas x-ref="big" width="900" height="900" role="img" :aria-label="'ตัวอย่าง QR ' + titleText()"></canvas>
                        <img class="qs-frame__img" src="{{ $qsImg }}/frame.webp" alt="" x-show="card.layout === 'qr'">
                    </div>
                    <canvas class="qs-barview" x-ref="bar" x-show="mode === 'barcode'" role="img" aria-label="ตัวอย่างบาร์โค้ด"></canvas>
                    <span class="qs-stage__tag" x-show="sample()">ตัวอย่าง</span>
                </div>

                <div class="qs-health" x-show="mode === 'qrcode' && ! sample()" x-cloak :class="'is-' + health.level">
                    <b><svg class="nvm-ico"><use :href="health.level === 'good' ? '#nvm-i-check' : '#nvm-i-info'"/></svg><span x-text="{ good: 'สแกนง่าย', warn: 'พอสแกนได้', bad: 'สแกนยาก' }[health.level]"></span></b>
                    <span x-text="'พิมพ์กว้างอย่างน้อย ' + health.cm + ' ซม.'"></span>
                    <template x-for="t in health.tips" :key="t"><small x-text="t"></small></template>
                </div>
                <p class="qs-hint" x-show="sample()" x-text="kind === 'product' && mode === 'qrcode' ? 'เลือกสินค้าแล้วของจริงจะขึ้นตรงนี้ทันที' : 'กรอกข้อมูลแล้วของจริงจะขึ้นตรงนี้ทันที'">กรอกข้อมูลแล้วของจริงจะขึ้นตรงนี้ทันที</p>
                <p class="nvm-note is-bad" x-show="missing === 'image'" x-cloak><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>รูปนี้มาจากเว็บอื่นที่ไม่อนุญาตให้นำมาใช้ จึงยังไม่ขึ้นบนป้าย</p>
                <p class="nvm-note is-bad" x-show="drawError" x-cloak><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>วาดตัวอย่างไม่สำเร็จ ลองรีเฟรชหน้านี้</p>
                <p class="nvm-note" x-show="source() && ! source().live" x-cloak><svg class="nvm-ico"><use href="#nvm-i-info"/></svg><span x-text="source() ? source().hint : ''"></span></p>
                <p class="nvm-note" x-show="pending()" x-cloak><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>ลิงก์ติดตามจะสร้างให้ตอนกดดาวน์โหลดหรือเก็บเข้าคลัง</p>
                <p class="qs-short" x-show="isTracked() && saved && saved.is_dynamic && text() === saved.encoded" x-cloak><svg class="nvm-ico"><use href="#nvm-i-qr"/></svg><span x-text="saved ? saved.encoded.replace(/^https?:\/\//, '') : ''"></span><button type="button" class="nvm-link" @click="window.nvmCopy ? window.nvmCopy(saved.encoded) : navigator.clipboard.writeText(saved.encoded)">คัดลอก</button></p>

                <div class="qs-acts" data-tour="marketing.qr.download">
                    <button type="button" class="nvm-btn nvm-btn--gold qs-main" :disabled="!! busy || (mode === 'barcode' && barBad)" @click="png()"><svg class="nvm-ico"><use href="#nvm-i-load"/></svg><span x-text="busy === 'png' ? 'กำลังทำไฟล์' : 'ดาวน์โหลดรูป PNG'"></span></button>
                    <button type="button" class="nvm-btn nvm-btn--line" :disabled="!! busy" x-show="mode === 'barcode' || card.layout === 'qr'" @click="svg()">SVG</button>
                    <button type="button" class="nvm-btn nvm-btn--line" :disabled="!! busy" x-show="canCopy" @click="copyImage()"><svg class="nvm-ico"><use href="#nvm-i-copy"/></svg>คัดลอกรูป</button>
                    <button type="button" class="nvm-btn nvm-btn--line" :disabled="!! busy || (mode === 'barcode' && barBad)" @click="openPrint()"><svg class="nvm-ico"><use href="#nvm-i-card"/></svg>พิมพ์</button>
                </div>
                <label class="qs-px"><span>ความละเอียด</span><select class="nvm-input" x-model.number="px"><option value="1024">1024 px สำหรับโพสต์</option><option value="2048">2048 px คมชัด</option><option value="4096">4096 px งานพิมพ์ใหญ่</option></select></label>

                @auth
                    <div class="qs-save" data-tour="marketing.qr.save">
                        <label class="nvm-label" for="qs-title">ชื่อในคลัง</label>
                        <div><input class="nvm-input" id="qs-title" maxlength="100" :value="titleTouched ? title : (sample() ? '' : titleText())" @input="title = $event.target.value; titleTouched = title.trim() !== ''" placeholder="ตั้งชื่อให้จำง่าย"><button type="button" class="nvm-btn nvm-btn--line" :disabled="saving || (mode === 'barcode' && barBad)" @click="save()"><span x-text="saving ? 'กำลังเก็บ' : (saved ? 'บันทึก' : 'เก็บเข้าคลัง')"></span></button></div>
                    </div>
                @endauth
            </div>
        </aside>
    </div>

    {{-- แถบลอยบนมือถือ: เห็น QR ตลอดระหว่างแต่ง --}}
    <div class="qs-dock" x-show="! print.open && ! ready">
        <button type="button" class="qs-dock__see" @click="$refs.side.scrollIntoView({ behavior: 'smooth', block: 'start' })" aria-label="ดูตัวอย่างใหญ่"><canvas x-ref="mini" width="160" height="160"></canvas></button>
        <span class="qs-dock__txt"><b x-text="sample() ? 'ตัวอย่าง' : (mode === 'barcode' ? 'พร้อมใช้' : { good: 'สแกนง่าย', warn: 'พอสแกนได้', bad: 'สแกนยาก' }[health.level])"></b><small x-text="sample() ? 'กรอกข้อมูลก่อนนะคะ' : titleText()"></small></span>
        <button type="button" class="nvm-btn nvm-btn--gold nvm-btn--sm" :disabled="!! busy || (mode === 'barcode' && barBad)" @click="png()"><svg class="nvm-ico"><use href="#nvm-i-load"/></svg>โหลดรูป</button>
    </div>

    {{-- กล่องพิมพ์ --}}
    <div class="nvm-modal" :class="print.open && 'is-open'" x-show="print.open" x-cloak x-transition.opacity role="dialog" aria-modal="true" aria-labelledby="qs-print-h" @click.self="! busy && closePrint()" @keydown.escape.window="! busy && closePrint()">
        <div class="nvm-card nvm-modal__box qs-print">
            <h2 id="qs-print-h" x-text="print.batch ? 'พิมพ์ป้าย ' + print.batch.length + ' สินค้า' : 'พิมพ์บนกระดาษ A4'"></h2>
            <p>ได้ไฟล์ PDF ขนาดจริงพร้อมเส้นตัด ตอนสั่งพิมพ์เลือก "ขนาดจริง 100%"</p>
            <template x-if="print.batch"><canvas class="qs-print__pv" x-ref="batch" role="img" aria-label="ตัวอย่างป้าย"></canvas></template>
            <div class="qs-sizes" role="radiogroup" aria-label="ขนาด">
                <template x-for="s in sizes()" :key="s.id"><button type="button" role="radio" :aria-checked="print.size === s.id" :class="print.size === s.id && 'is-on'" @click="setSize(s.id)" x-text="s.name"></button></template>
            </div>
            <div class="qs-copies"><label for="qs-copies" x-text="print.batch ? 'จำนวนต่อสินค้า' : 'จำนวนใบ'"></label><input class="nvm-input" id="qs-copies" type="number" inputmode="numeric" min="1" max="200" x-model="print.copies"><span x-text="print.open ? 'ใช้กระดาษ ' + pages() + ' แผ่น' : ''"></span></div>
            <div class="nvm-filter__btns"><button type="button" class="nvm-btn nvm-btn--line" :disabled="!! busy" @click="closePrint()">ยกเลิก</button><button type="button" class="nvm-btn nvm-btn--gold" :disabled="!! busy" @click="pdf()"><span x-text="busy === 'pdf' ? 'กำลังทำไฟล์' : 'ดาวน์โหลด PDF'"></span></button></div>
        </div>
    </div>

    @include('user.partials.card-ready-modal', ['readyAlt' => 'รูป QR ที่สร้างเสร็จแล้ว'])
</div>
@endsection

@push('scripts')
    @foreach(['vendor/qr-libs.js', 'member/qr-art.js', 'member/card-export.js', 'member/business-card-print.js', 'member/qr-studio.js'] as $qsFile)
        <script src="{{ asset('theme-nova/'.$qsFile) }}?v={{ filemtime(public_path('theme-nova/'.$qsFile)) }}"></script>
    @endforeach
@endpush
