{{--
 | ใบประกาศแต่งตั้งผู้จัดการเขต (แนวนอน) — วางตัวอักษรทับลายพื้นหลังที่ออกแบบด้วย ChatGPT
 | (ต้นฉบับลาย docs/design/zone-appointment/cert-bg-v1.png → public/images/zone-appointment/cert-bg.jpg)
 | ตัวแปร: $a = ZoneManagerAppointment, $qr = SVG QR ของลิงก์ออนไลน์, $signature = data URI ลายเซ็น (อาจ null)
 --}}
@php
    $zcRevoked = $a->status === \App\Models\ZoneManagerAppointment::STATUS_REVOKED;
    // ขนาดตัวอักษรชื่อตามความยาว (นับตัวอักษรที่กินที่ ไม่นับวรรณยุกต์/สระบน-ล่าง)
    $zcNameLen = mb_strlen(preg_replace('/[\x{0E31}\x{0E34}-\x{0E3A}\x{0E47}-\x{0E4E}]/u', '', $a->appointee_name));
    $zcNameCls = $zcNameLen <= 18 ? '' : ($zcNameLen <= 24 ? 'zc-name--md' : ($zcNameLen <= 30 ? 'zc-name--sm' : 'zc-name--xs'));
@endphp
<div class="zc-cert" role="img" aria-label="ใบประกาศแต่งตั้ง {{ $a->appointee_name }} ตำแหน่ง{{ $a->position_title }}">
    <div class="zc-abs zc-logo"><img src="{{ asset('images/brand/thaiprompt-logo-light.png') }}" alt="Thai Prompt"></div>

    <div class="zc-abs zc-title">ใบประกาศแต่งตั้ง</div>
    <div class="zc-abs zc-title-en">CERTIFICATE OF APPOINTMENT</div>
    <div class="zc-abs zc-no">เลขที่ {{ $a->appointment_no }}</div>

    <div class="zc-abs zc-intro">Thaiprompt Platform โดยบริษัท เอ็กซ์แมน เอ็นเตอร์ไพรส์ จำกัด ขอประกาศแต่งตั้ง</div>
    <div class="zc-abs zc-name {{ $zcNameCls }}"><span>{{ $a->appointee_name }}</span></div>
    <div class="zc-abs zc-position">ให้ดำรงตำแหน่ง <b>{{ $a->position_title }}</b></div>
    <div class="zc-abs zc-area">รับผิดชอบพื้นที่ {{ $a->territorySummary() }}</div>
    <div class="zc-abs zc-date">
        ทั้งนี้ ตั้งแต่วันที่ {{ \App\Models\ZoneManagerAppointment::thaiDate($a->effective_date) }}
        @if ($a->end_date) ถึงวันที่ {{ \App\Models\ZoneManagerAppointment::thaiDate($a->end_date) }} @else เป็นต้นไป @endif
    </div>

    <div class="zc-sign">
        <div class="zc-sig-img">
            @if ($signature)<img src="{{ $signature }}" alt="ลายมือชื่อ {{ $a->signer_name }}">@endif
        </div>
        <div class="zc-line"></div>
        <div class="zc-signer">({{ $a->signer_name }})</div>
        <div class="zc-signer-title">{{ $a->signer_title }}</div>
    </div>

    <div class="zc-medal"><img src="{{ asset('images/brand/thaiprompt-mark.png') }}" alt=""></div>

    <div class="zc-verify">
        <div class="zc-qr">{!! $qr !!}</div>
        <div class="zc-code">{{ $a->verify_code }}</div>
        <div class="zc-hint">สแกนเพื่อตรวจสอบใบประกาศนี้ออนไลน์</div>
    </div>

    @if ($zcRevoked)
        <div class="zc-void">เพิกถอนแล้ว<small>{{ \App\Models\ZoneManagerAppointment::thaiDate($a->revoked_at) }}</small></div>
    @endif
</div>
@once
    <script>
        // ย่อชื่อบนใบประกาศจนพอดีกรอบ (หลังโหลดฟอนต์ Charm) — ไม่ตัดตัวอักษร ไม่ใส่ "…"
        (function () {
            function fit() {
                document.querySelectorAll('.zc-cert .zc-name').forEach(function (box) {
                    var span = box.firstElementChild;
                    if (!span) return;
                    box.style.fontSize = '';
                    // ตั้งเป็นหน่วย cqw (สัดส่วนกับความกว้างใบประกาศ) → ตอนพิมพ์ขนาดจริงก็ยังพอดีเท่ากับบนจอ
                    var cw = box.closest('.zc-cert').clientWidth || 1;
                    var size = parseFloat(getComputedStyle(box).fontSize) / cw * 100;
                    for (var i = 0; i < 30 && span.offsetWidth > box.clientWidth && size > 1.5; i++) {
                        size *= 0.95;
                        box.style.fontSize = size + 'cqw';
                    }
                });
            }
            (document.fonts ? document.fonts.ready : Promise.resolve()).then(fit);
            window.addEventListener('resize', fit);
            window.addEventListener('beforeprint', fit);
        })();
    </script>
@endonce
