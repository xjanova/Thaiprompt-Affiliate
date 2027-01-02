{{--
    ตัวบัตร + ปุ่มใช้งาน ของบัตรสมาชิกและบัตรไรเดอร์ (ธีมโนวา)
    ตัวแปร: $card (IdCardService::bundle), $fontsUrl, $file (ชื่อไฟล์ดาวน์โหลด), $cropUrl (บันทึกการปรับรูป), $photoHint [ข้อความ, ลิงก์, ปุ่ม]|null, $inviteUrl (หน้าลิงก์แนะนำ ไม่ส่ง = ไม่แสดง)
--}}
@php
    $idcV = fn ($f) => asset('theme-nova/member/'.$f).'?v='.filemtime(public_path('theme-nova/member/'.$f));
    $idcLabel = $card['spec']['label'];
    $idcTall = $card['spec']['size']['h'] > $card['spec']['size']['w'];
@endphp

@push('styles')
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="{{ $fontsUrl }}">
    <link rel="stylesheet" href="{{ $idcV('business-card.css') }}">
    <link rel="stylesheet" href="{{ $idcV('id-card.css') }}">
@endpush

<div class="nvm-stack" x-data="tpIdCard({{ \Illuminate\Support\Js::from(['card' => $card, 'file' => $file, 'cropUrl' => $cropUrl]) }})">
    <section class="nvm-card nvm-box" aria-label="{{ $idcLabel }}">
        <div data-tour="network.id-card.card" class="nvm-idc {{ $idcTall ? 'nvm-idc--tall' : '' }}" style="--idc-ratio: {{ $card['spec']['size']['w'] }} / {{ $card['spec']['size']['h'] }}">
            <figure>
                <div class="nvm-idc-stage">
                    <canvas x-ref="front" role="img" aria-label="{{ $idcLabel }}ของ {{ $card['data']['name'] }} ด้านหน้า"></canvas>
                    <div class="nvm-idc-hit" role="button" tabindex="0" aria-label="รูปบนบัตร ลากเพื่อเลื่อน หรือใช้ปุ่มลูกศร กดบวกหรือลบเพื่อซูม" x-show="tune && box" x-cloak :style="boxStyle()"
                         @pointerdown="startDrag($event)" @pointermove="moveDrag($event)" @pointerup="endDrag($event)" @pointercancel="endDrag($event)" @keydown="nudge($event)"></div>
                </div>
                <figcaption>ด้านหน้า</figcaption></figure>
            <figure><canvas x-ref="back" role="img" aria-label="ด้านหลังบัตร"></canvas><figcaption>ด้านหลัง</figcaption></figure>
        </div>
        <p class="nvm-note" x-show="drawError" x-cloak role="alert"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg><span>แสดงบัตรไม่สำเร็จ ตรวจอินเทอร์เน็ตแล้ว <button type="button" class="nvm-idc-retry" @click="draw()">ลองใหม่</button></span></p>
        @if($photoHint)
            <p class="nvm-note nvm-idc-hint"><svg class="nvm-ico"><use href="#nvm-i-camera"/></svg><span>{{ $photoHint[0] }} <a href="{{ $photoHint[1] }}">{{ $photoHint[2] }}</a></span></p>
        @endif
        @if($inviteUrl ?? null)
            <p class="nvm-note nvm-idc-hint"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg><span>QR บนบัตรนี้ใช้ตรวจสอบบัตรเท่านั้น ถ้าจะชวนเพื่อนสมัคร <a href="{{ $inviteUrl }}">ใช้ลิงก์แนะนำ</a></span></p>
        @endif
        <div class="nvm-idc-tune" x-show="tune && box" x-cloak>
            <p>ลากรูปบนบัตรให้ใบหน้าอยู่กลางกรอบ แล้วเลื่อนแถบเพื่อซูม ต้องเห็นใบหน้าชัดเจน</p>
            <label class="nvm-bc-range">ซูมรูป<input type="range" min="100" max="400" :value="Math.round(crop.z * 100)" @input="setZoom(+$event.target.value)"><output x-text="Math.round(crop.z * 100) + '%'"></output></label>
            <div class="nvm-idc-tune__acts">
                <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" @click="resetCrop()">คืนตำแหน่งเดิม</button>
                <span role="status">
                    <span x-show="status === 'saving'" x-cloak>กำลังบันทึก…</span>
                    <span x-show="status === 'saved'" x-cloak>บันทึกแล้ว</span>
                    <span x-show="status === 'error'" x-cloak>บันทึกไม่สำเร็จ <button type="button" class="nvm-idc-retry" @click="saveCrop()">ลองใหม่</button></span>
                </span>
            </div>
        </div>
        <div class="nvm-idc-acts" data-tour="network.id-card.buttons">
            <button type="button" class="nvm-btn nvm-btn--gold" @click="show = true"><svg class="nvm-ico"><use href="#nvm-i-qr"/></svg>แสดงบัตรเต็มจอ</button>
            <button type="button" class="nvm-btn nvm-btn--line" x-show="box" x-cloak @click="tune = ! tune" :aria-expanded="tune"><svg class="nvm-ico"><use href="#nvm-i-camera"/></svg><span x-text="tune ? 'ปรับรูปเสร็จแล้ว' : 'ปรับรูปบนบัตร'">ปรับรูปบนบัตร</span></button>
            <button type="button" class="nvm-btn nvm-btn--line" @click="exportImage('front')" :disabled="busy !== ''"><svg class="nvm-ico"><use href="#nvm-i-down"/></svg><span x-text="busy === 'front' ? 'กำลังสร้างรูป…' : 'บันทึกรูปหน้าบัตร'">บันทึกรูปหน้าบัตร</span></button>
            <button type="button" class="nvm-btn nvm-btn--line" @click="exportImage('back')" :disabled="busy !== ''"><svg class="nvm-ico"><use href="#nvm-i-down"/></svg><span x-text="busy === 'back' ? 'กำลังสร้างรูป…' : 'บันทึกรูปหลังบัตร'">บันทึกรูปหลังบัตร</span></button>
        </div>
    </section>

    <section id="print" class="nvm-card nvm-box nvm-idc-printbox" aria-labelledby="nvm-idc-print">
        <div class="nvm-sec-h"><div><small class="nvm-latin">Print</small><h2 id="nvm-idc-print">พิมพ์เป็นบัตรจริง</h2></div></div>
        <div class="nvm-idc-prints" data-tour="network.id-card.print">
            <button type="button" class="nvm-idc-print" @click="exportPdf('fold')" :disabled="busy !== ''">
                <b x-text="busy === 'fold' ? 'กำลังสร้างไฟล์…' : 'พิมพ์เองที่บ้าน (A4)'">พิมพ์เองที่บ้าน (A4)</b>
                <small>บัตร 1 ใบ หน้ากับหลังติดกัน พิมพ์ขนาดจริง 100% ตัด พับครึ่ง แล้วเคลือบ</small>
            </button>
            <button type="button" class="nvm-idc-print" @click="exportPdf('single')" :disabled="busy !== ''">
                <b x-text="busy === 'single' ? 'กำลังสร้างไฟล์…' : 'ส่งร้านพิมพ์บัตร PVC'">ส่งร้านพิมพ์บัตร PVC</b>
                <small>ขนาดมาตรฐานเท่าบัตรเครดิต 2 หน้า พร้อมส่วนเผื่อตัด 3 มม.{{ $idcTall ? ' และรอยเจาะสายคล้อง' : '' }}</small>
            </button>
        </div>
    </section>

    {{-- แสดงบัตรให้คนอื่นดู: บัตร + QR ขนาดใหญ่ --}}
    <div class="nvm-modal" x-show="show" x-cloak x-transition.opacity role="dialog" aria-modal="true" aria-label="แสดง{{ $idcLabel }}" @click.self="show = false" @keydown.escape.window="show = false">
        <div class="nvm-card nvm-modal__box nvm-idc-show">
            <img :src="frontSrc" alt="{{ $idcLabel }}ของ {{ $card['data']['name'] }}" class="{{ $idcTall ? 'is-tall' : '' }}">
            <canvas x-ref="qr" role="img" aria-label="QR ตรวจสอบบัตร"></canvas>
            <p>สแกนเพื่อตรวจสอบว่าบัตรนี้ใช้ได้</p>
            <button type="button" class="nvm-btn nvm-btn--line" @click="show = false">ปิด</button>
        </div>
    </div>

    @include('user.partials.card-ready-modal')
</div>

@push('scripts')
    <script src="{{ $idcV('business-card.js') }}"></script>
    <script src="{{ $idcV('business-card-print.js') }}"></script>
    <script src="{{ $idcV('id-card.js') }}"></script>
    <script src="{{ $idcV('card-export.js') }}"></script>
    <script src="{{ $idcV('id-card-page.js') }}"></script>
@endpush
