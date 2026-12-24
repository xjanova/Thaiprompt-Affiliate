{{--
    บัตรแนะนำตัว (นามบัตรอิเล็กทรอนิกส์ + ไฟล์พิมพ์) — User\BusinessCardController::index
    ตัวแปร: $designs, $categories, $logos, $fontsUrl, $state (ค่าที่บันทึก), $values (ข้อมูลเต็มของเจ้าของบัตร), $defaultTitle, $customPhoto, $share
    - ตัวอย่างบนจอ รูป และ PDF วาดด้วยตัวเดียวกัน (theme-nova/member/business-card.js) เห็นอย่างไรได้ไฟล์อย่างนั้น
    - ค่าการจัดวางของแต่ละแบบอยู่ที่ config/business_cards.php
--}}
@extends('layouts.user-nova')

@section('title', 'บัตรแนะนำตัว')

@php
    $bcV = fn ($f) => asset('theme-nova/member/'.$f).'?v='.filemtime(public_path('theme-nova/member/'.$f));
    $bcProfile = route('user.profile');
    $bcFields = [
        ['photo', 'camera', 'รูปของคุณ', null],
        ['title', 'award', 'ตำแหน่ง', null],
        ['phone', null, 'เบอร์โทร', $values['phone']],
        ['line', 'line', 'LINE ID', null],
        ['email', 'send', 'อีเมล', $values['email']],
        ['code', 'id', 'รหัสสมาชิก', $values['code']],
        ['province', 'pin', 'จังหวัด', $values['province']],
    ];
    $bcConfig = [
        'designs' => $designs, 'logos' => $logos, 'state' => $state, 'values' => $values, 'defaultTitle' => $defaultTitle,
        'customPhoto' => $customPhoto, 'share' => $share, 'maxTexts' => \App\Services\BusinessCardService::MAX_TEXTS, 'csrf' => csrf_token(),
        'urls' => [
            'update' => route('user.business-card.update'), 'photo' => route('user.business-card.photo.store'),
            'preview' => route('user.business-card.preview'), 'reset' => route('user.business-card.reset-link'),
        ],
    ];
@endphp

@push('styles')
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="{{ $fontsUrl }}">
    <link rel="stylesheet" href="{{ $bcV('business-card.css') }}">
@endpush

@section('content')
<div class="nvm-stack nvm-bc-page" x-data="nvmBusinessCard(@js($bcConfig))">

<section class="nvm-ph" aria-labelledby="nvm-bc-h">
    <div class="nvm-ph__in">
        <div class="nvm-ph__txt">
            <div class="nvm-eyebrow nvm-latin">Business card</div>
            <h1 id="nvm-bc-h">บัตรแนะนำตัว</h1>
            <p class="nvm-ph__lead">นามบัตรพร้อม QR ชวนต่อสายงาน ส่งเป็นลิงก์หรือพิมพ์เป็นบัตรจริงได้</p>
        </div>
    </div>
</section>

<div class="nvm-bc-work">
    {{-- ── ตัวอย่างบัตร ── --}}
    <section class="nvm-card nvm-box nvm-bc-left" aria-label="ตัวอย่างบัตร">
        <div class="nvm-bc-bar">
            <div class="nvm-seg" role="group" aria-label="ด้านของบัตร">
                <button type="button" :class="side === 'front' && 'is-on'" :aria-pressed="side === 'front'" @click="flip('front')">ด้านหน้า</button>
                <button type="button" :class="side === 'back' && 'is-on'" :aria-pressed="side === 'back'" @click="flip('back')">ด้านหลัง</button>
            </div>
            <span class="nvm-bc-status" role="status" :class="(status === 'invalid' || status === 'error') && 'is-bad'">
                <span x-show="status === 'saving'" x-cloak>กำลังบันทึก…</span>
                <span x-show="status === 'saved'" x-cloak>บันทึกแล้ว</span>
                <span x-show="status === 'invalid'" x-cloak>ยังไม่ได้บันทึก มีช่องที่ต้องแก้</span>
                <span x-show="status === 'error'" x-cloak><span x-text="statusText"></span> <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" @click="save()">ลองใหม่</button></span>
            </span>
        </div>

        <div class="nvm-bc-stage" x-ref="stage" @pointerdown.self="sel = null">
            <canvas x-ref="canvas" role="img" :aria-label="'ตัวอย่างบัตร' + (side === 'front' ? 'ด้านหน้า' : 'ด้านหลัง')" @pointerdown="sel = null"></canvas>
            <div class="nvm-bc-hit" role="button" tabindex="0" aria-label="รูปบนบัตร ลากเพื่อย้าย หรือใช้ปุ่มลูกศร" data-hit="photo"
                 x-show="side === 'front' && boxes.photo" x-cloak :style="boxStyle(side === 'front' ? boxes.photo : null)"
                 :class="{ 'is-on': sel === 'photo', 'is-crop': photoMode === 'crop' }"
                 @pointerdown="startDrag($event, 'photo')" @pointermove="moveDrag($event)" @pointerup="endDrag($event)" @pointercancel="endDrag($event)"
                 @keydown="nudge($event, 'photo')" @focus="sel = 'photo'">
                <span class="nvm-bc-grip" data-grip x-show="sel === 'photo'"></span>
            </div>
            <template x-for="(t, i) in layout.texts" :key="t.id">
                <div class="nvm-bc-hit" role="button" tabindex="0" :aria-label="'ข้อความ ' + t.t + ' ลากเพื่อย้าย หรือใช้ปุ่มลูกศร'" data-hit="text"
                     x-show="t.side === side && boxes.texts[i]" :style="boxStyle(t.side === side ? boxes.texts[i] : null)"
                     :class="sel === t.id && 'is-on'"
                     @pointerdown="startDrag($event, 'text', t)" @pointermove="moveDrag($event)" @pointerup="endDrag($event)" @pointercancel="endDrag($event)"
                     @keydown="nudge($event, 'text', t)" @focus="sel = t.id">
                    <span class="nvm-bc-grip" data-grip x-show="sel === t.id"></span>
                </div>
            </template>
        </div>
        <p class="nvm-err" x-show="drawError" x-cloak x-text="drawError"></p>
        <p class="nvm-bc-tip">แตะรูปหรือข้อความที่เพิ่ม แล้วลากไปวาง · ดึงจุดสีน้ำเงินเพื่อย่อขยาย</p>

        <div class="nvm-bc-acts">
            <button type="button" class="nvm-btn nvm-btn--gold" @click="exportImage()" :disabled="busy !== ''"><svg class="nvm-ico"><use href="#nvm-i-down"/></svg><span x-text="busy === 'image' ? 'กำลังสร้างรูป…' : (side === 'front' ? 'บันทึกรูปหน้าบัตร' : 'บันทึกรูปหลังบัตร')">บันทึกรูปหน้าบัตร</span></button>
            <button type="button" class="nvm-btn nvm-btn--line" @click="addText()" :disabled="layout.texts.length >= maxTexts"><svg class="nvm-ico"><use href="#nvm-i-plus"/></svg>เพิ่มข้อความ</button>
            <button type="button" class="nvm-btn nvm-btn--line" @click="$refs.file.click()" :disabled="busy !== ''"><svg class="nvm-ico"><use href="#nvm-i-camera"/></svg><span x-text="busy === 'photo' ? 'กำลังอัปโหลด…' : 'เปลี่ยนรูป'">เปลี่ยนรูป</span></button>
        </div>
        <input type="file" x-ref="file" hidden accept="image/jpeg,image/png,image/webp" @change="upload($event)">
    </section>

    <div class="nvm-stack">
        {{-- ── เลือกแบบ ── --}}
        <section class="nvm-card nvm-box" aria-labelledby="nvm-bc-d-h">
            <div class="nvm-sec-h"><div><h2 id="nvm-bc-d-h">เลือกแบบบัตร</h2></div></div>
            <div class="nvm-bc-cats" x-ref="cats" role="group" aria-label="หมวดของแบบบัตร">
                @foreach($categories as $cat => $label)
                    <button type="button" class="nvm-bc-cat" :class="category === @js($cat) && 'is-on'" :aria-pressed="category === @js($cat)" @click="openCategory(@js($cat))">{{ $label }} <small>{{ collect($designs)->where('category', $cat)->count() }}</small></button>
                @endforeach
            </div>
            <div class="nvm-bc-grid" role="group" aria-label="แบบบัตร" x-ref="designs">
                @foreach($designs as $id => $d)
                    <button type="button" class="nvm-bc-opt" x-show="category === @js($d['category'])" @if($d['category'] !== $designs[$state['design']]['category']) x-cloak @endif :class="design === @js($id) && 'is-on'" :aria-pressed="design === @js($id)" @click="pick(@js($id))">
                        <canvas data-thumb="{{ $id }}" width="418" height="251" aria-hidden="true"></canvas>
                        <b>{{ $d['name'] }}<svg class="nvm-ico" x-show="design === @js($id)" x-cloak><use href="#nvm-i-check"/></svg></b>
                        <small>{{ $d['mood'] }}</small>
                    </button>
                @endforeach
            </div>
        </section>

        {{-- ── รูป ── --}}
        <section class="nvm-card nvm-box" aria-labelledby="nvm-bc-p-h" x-show="visible.photo && photo" x-cloak>
            <div class="nvm-sec-h"><div><h2 id="nvm-bc-p-h">ปรับรูป</h2></div></div>
            <div class="nvm-bc-tune">
                <div class="nvm-seg" role="group" aria-label="ลากแล้วให้ขยับอะไร">
                    <button type="button" :class="photoMode === 'move' && 'is-on'" :aria-pressed="photoMode === 'move'" @click="photoMode = 'move'; flip('front'); sel = 'photo'">ย้ายกรอบรูป</button>
                    <button type="button" :class="photoMode === 'crop' && 'is-on'" :aria-pressed="photoMode === 'crop'" @click="photoMode = 'crop'; flip('front'); sel = 'photo'">เลื่อนรูปในกรอบ</button>
                </div>
                <label class="nvm-bc-range">ขนาดกรอบ<input type="range" min="40" max="200" :value="photoScale()" @input="setPhotoScale(+$event.target.value)"><output x-text="photoScale() + '%'"></output></label>
                <label class="nvm-bc-range">ซูมรูป<input type="range" min="100" max="400" :value="Math.round(layout.crop.z * 100)" @input="layout.crop.z = $event.target.value / 100; changed()"><output x-text="Math.round(layout.crop.z * 100) + '%'"></output></label>
                <div class="nvm-bc-photo">
                    <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" @click="resetPhoto()">คืนตำแหน่งเดิม</button>
                    <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" x-show="customPhoto" @click="profilePhoto()" :disabled="busy !== ''">ใช้รูปโปรไฟล์</button>
                </div>
            </div>
            <p class="nvm-note" x-show="boxes.photo && boxes.photo.ppi < 180"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>รูปนี้เล็กเมื่อเทียบกับขนาดบนบัตร พิมพ์แล้วอาจไม่คม ลองใช้รูปที่ใหญ่ขึ้นหรือลดซูม</p>
        </section>

        {{-- ── ข้อความเพิ่มเติม ── --}}
        <section class="nvm-card nvm-box" aria-labelledby="nvm-bc-x-h">
            <div class="nvm-sec-h">
                <div><h2 id="nvm-bc-x-h">ข้อความเพิ่มเติม</h2></div>
                <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" @click="addText()" :disabled="layout.texts.length >= maxTexts"><svg class="nvm-ico"><use href="#nvm-i-plus"/></svg>เพิ่ม</button>
            </div>
            <p class="nvm-note" x-show="! layout.texts.length"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>เช่น คติประจำใจ ชื่อร้าน หรือบริการของคุณ เพิ่มแล้วลากวางบนบัตรได้ทั้งสองด้าน</p>
            <template x-for="(t, i) in layout.texts" :key="t.id">
                <div class="nvm-bc-text">
                    <label class="nvm-field"><span class="nvm-label" x-text="'ข้อความที่ ' + (i + 1) + (t.side === 'front' ? ' · ด้านหน้า' : ' · ด้านหลัง')"></span>
                        <textarea class="nvm-input" rows="2" maxlength="{{ \App\Services\BusinessCardService::MAX_TEXT_LENGTH }}" :id="'nvm-bc-t-' + t.id" :class="textError(i) && 'is-bad'" x-model="t.t" @focus="selectText(t)" @input="changed()"></textarea></label>
                    <span class="nvm-err" x-show="textError(i)" x-text="textError(i)"></span>
                    <div class="nvm-bc-text__row">
                        <label class="nvm-bc-range">ขนาด<input type="range" min="1.8" max="9" step="0.1" x-model.number="t.size" @input="changed()"><output x-text="Math.round(t.size * 2.835) + ' pt'"></output></label>
                        <template x-for="c in [['name', 'สีหลัก'], ['accent', 'สีเน้น'], ['sub', 'สีรอง']]" :key="c[0]">
                            <button type="button" class="nvm-bc-dot" :class="t.color === c[0] && 'is-on'" :style="'--dot:' + colorOf(c[0])" :aria-label="c[1]" :title="c[1]" :aria-pressed="t.color === c[0]" @click="t.color = c[0]; changed()"></button>
                        </template>
                        <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" :aria-pressed="t.bold" @click="t.bold = ! t.bold; changed()" x-text="t.bold ? 'ตัวหนา' : 'ตัวบาง'"></button>
                        <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" @click="removeText(t.id)"><svg class="nvm-ico"><use href="#nvm-i-x"/></svg>ลบ</button>
                    </div>
                </div>
            </template>
        </section>

        {{-- ── เลือกเปิดเผย ── --}}
        <section class="nvm-card nvm-box" aria-labelledby="nvm-bc-v-h">
            <div class="nvm-sec-h"><div><h2 id="nvm-bc-v-h">ข้อมูลที่แสดงบนบัตร</h2></div></div>
            <div class="nvm-prefs nvm-bc-prefs">
                @foreach($bcFields as [$key, $icon, $label, $value])
                    @php $missing = in_array($key, ['phone', 'email', 'province'], true) && ! $value; @endphp
                    <label class="nvm-pref">
                        <span class="nvm-pref__ic">@if($icon)<svg class="nvm-ico"><use href="#nvm-i-{{ $icon }}"/></svg>@else<svg class="nvm-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M6.6 3.5l2.6.6 1.4 3.6-1.8 1.6a13 13 0 0 0 5.9 5.9l1.6-1.8 3.6 1.4.6 2.6c.1.9-.6 1.8-1.6 1.8C10.6 19.2 4.8 13.4 4.8 5.1c0-1 .9-1.7 1.8-1.6z"/></svg>@endif</span>
                        <span class="nvm-pref__t"><b>{{ $label }}</b>
                            @if($missing)
                                <small>ยังไม่มีข้อมูล <a href="{{ $bcProfile }}">เพิ่มในโปรไฟล์</a></small>
                            @elseif($value)
                                <small>{{ $value }}</small>
                            @elseif($key === 'photo')
                                <small x-text="photo ? (customPhoto ? 'รูปที่เลือกเฉพาะบัตร' : 'รูปโปรไฟล์') : 'ยังไม่มีรูป กดเปลี่ยนรูปเพื่อเพิ่ม'"></small>
                            @endif
                        </span>
                        <span class="nvm-sw"><input type="checkbox" role="switch" aria-label="แสดง{{ $label }}" x-model="visible.{{ $key }}" @change="changed()" @disabled($missing)><i></i></span>
                    </label>
                    @if($key === 'title')
                        <div class="nvm-bc-in" x-show="visible.title">
                            <input type="text" class="nvm-input" maxlength="60" aria-label="ตำแหน่งบนบัตร" placeholder="{{ $defaultTitle }}" x-model="title" @input="changed()" :class="errors.title && 'is-bad'">
                            <span class="nvm-err" x-show="errors.title" x-text="errors.title"></span>
                        </div>
                    @elseif($key === 'line')
                        <div class="nvm-bc-in" x-show="visible.line">
                            <input type="text" class="nvm-input" maxlength="40" aria-label="LINE ID" placeholder="LINE ID ที่ให้คนอื่นแอดได้" autocapitalize="off" autocomplete="off" spellcheck="false" x-model="line_id" @input="changed()" :class="errors.line_id && 'is-bad'">
                            <span class="nvm-err" x-show="errors.line_id" x-text="errors.line_id"></span>
                        </div>
                    @endif
                @endforeach
            </div>
            <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-lock"/></svg>ช่องที่ปิดจะไม่อยู่ในลิงก์ รูป และไฟล์พิมพ์ ส่วน QR มีรหัสแนะนำของคุณอยู่ในลิงก์สมัครเสมอ เพื่อให้คนที่สแกนเข้าทีมคุณ</p>
        </section>

        {{-- ── แชร์ ── --}}
        <section class="nvm-card nvm-box" aria-labelledby="nvm-bc-s-h">
            <div class="nvm-sec-h"><div><h2 id="nvm-bc-s-h">แชร์เป็นลิงก์</h2></div></div>
            <label class="nvm-pref">
                <span class="nvm-pref__ic"><svg class="nvm-ico"><use href="#nvm-i-out"/></svg></span>
                <span class="nvm-pref__t"><b>เปิดลิงก์บัตร</b><small>คนที่มีลิงก์เห็นบัตรนี้ได้โดยไม่ต้องล็อกอิน ปิดเมื่อไรก็ได้</small></span>
                <span class="nvm-sw"><input type="checkbox" role="switch" aria-label="เปิดลิงก์บัตร" x-model="is_shared" @change="changed()"><i></i></span>
            </label>
            <div class="nvm-bc-share" x-show="is_shared && share.url" x-cloak>
                <div class="nvm-copy nvm-copy--box"><code x-text="share.url"></code><button type="button" @click="copyLink()"><svg class="nvm-ico"><use href="#nvm-i-copy"/></svg>คัดลอก</button></div>
                <div class="nvm-filter__btns">
                    <a class="nvm-btn nvm-btn--gold" :href="lineShare()" target="_blank" rel="noopener"><svg class="nvm-ico"><use href="#nvm-i-line"/></svg>ส่งทาง LINE</a>
                    <a class="nvm-btn nvm-btn--line" :href="share.url" target="_blank" rel="noopener">ดูหน้าที่คนอื่นเห็น</a>
                    <button type="button" class="nvm-btn nvm-btn--line" @click="askReset()">เปลี่ยนลิงก์</button>
                </div>
            </div>
        </section>

        {{-- ── พิมพ์ ── --}}
        <section class="nvm-card nvm-box" aria-labelledby="nvm-bc-f-h">
            <div class="nvm-sec-h"><div><h2 id="nvm-bc-f-h">พิมพ์เป็นนามบัตร</h2></div></div>
            <div class="nvm-bc-files">
                <button type="button" class="nvm-btn nvm-btn--gold" @click="exportPdf('single')" :disabled="busy !== ''"><svg class="nvm-ico"><use href="#nvm-i-down"/></svg><span x-text="busy === 'single' ? 'กำลังสร้างไฟล์…' : 'PDF ส่งโรงพิมพ์'">PDF ส่งโรงพิมพ์</span></button>
                <p class="nvm-note">หน้าและหลัง ขนาด 90 × 54 มม. มีขอบเผื่อตัดด้านละ 3 มม. ไฟล์เป็นสี RGB ถ้าโรงพิมพ์ขอ CMYK ให้โรงพิมพ์แปลงได้</p>
                <button type="button" class="nvm-btn nvm-btn--line" @click="exportPdf('sheet')" :disabled="busy !== ''"><svg class="nvm-ico"><use href="#nvm-i-grid"/></svg><span x-text="busy === 'sheet' ? 'กำลังสร้างไฟล์…' : 'PDF แผ่น A4 (8 ใบ)'">PDF แผ่น A4 (8 ใบ)</span></button>
                <p class="nvm-note">ปริ๊นเองที่บ้าน ตั้งขนาด 100% พิมพ์สองหน้าแบบพลิกด้านยาว แล้วตัดตามเส้นที่ขอบกระดาษ</p>
            </div>
        </section>
    </div>
</div>

{{-- ไฟล์พร้อมบันทึก (มือถือ) --}}
<div class="nvm-modal" x-show="ready" x-cloak x-transition.opacity role="dialog" aria-modal="true" aria-labelledby="nvm-bc-r-h" @click.self="ready = null" @keydown.escape.window="ready = null">
    <div class="nvm-card nvm-modal__box">
        <h2 id="nvm-bc-r-h" x-text="ready ? ready.label + ' พร้อมแล้ว' : ''"></h2>
        <p x-text="ready && ready.image ? 'กดค้างที่รูปเพื่อบันทึกลงเครื่อง หรือใช้ปุ่มด้านล่าง' : 'กดปุ่มด้านล่างเพื่อเก็บไฟล์'"></p>
        <img class="nvm-bc-ready" x-show="ready && ready.image" :src="ready ? ready.src : ''" alt="รูปบัตรที่สร้างเสร็จแล้ว">
        <p class="nvm-note" x-show="inApp && ready && ! ready.image"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>แอปนี้อาจบันทึกไฟล์ PDF ไม่ได้ ถ้ากดแล้วไม่มีอะไรเกิดขึ้น ให้เปิดหน้านี้ใน Chrome หรือ Safari</p>
        <div class="nvm-filter__btns nvm-bc-wrap">
            <button type="button" class="nvm-btn nvm-btn--gold" x-show="ready && ready.canShare" @click="readyShare()"><svg class="nvm-ico"><use href="#nvm-i-send"/></svg>แชร์หรือบันทึก</button>
            <button type="button" class="nvm-btn nvm-btn--line" x-show="! inApp" @click="readySave()"><svg class="nvm-ico"><use href="#nvm-i-down"/></svg>ดาวน์โหลด</button>
            <button type="button" class="nvm-btn nvm-btn--line" x-show="inApp" @click="openOutside()">เปิดในเบราว์เซอร์</button>
            <button type="button" class="nvm-btn nvm-btn--line" @click="ready = null">ปิด</button>
        </div>
    </div>
</div>

{{-- ยืนยัน --}}
<div class="nvm-modal" x-show="ask" x-cloak x-transition.opacity role="dialog" aria-modal="true" aria-labelledby="nvm-bc-a-h" @click.self="ask = null" @keydown.escape.window="ask = null">
    <div class="nvm-card nvm-modal__box">
        <h2 id="nvm-bc-a-h" x-text="ask ? ask.title : ''"></h2>
        <p x-text="ask ? ask.text : ''"></p>
        <div class="nvm-filter__btns">
            <button type="button" class="nvm-btn nvm-btn--line" @click="ask = null">ยกเลิก</button>
            <button type="button" class="nvm-btn nvm-btn--gold" @click="confirmAsk()" x-text="ask ? ask.ok : ''"></button>
        </div>
    </div>
</div>

</div>
@endsection

@push('scripts')
    <script src="{{ $bcV('business-card.js') }}"></script>
    <script src="{{ $bcV('business-card-print.js') }}"></script>
    <script src="{{ $bcV('business-card-editor.js') }}"></script>
@endpush
