{{--
    ตัวใบประกาศเรียนจบหลักสูตร (A4 แนวนอน) — ใช้ร่วมกันทั้งหน้าพิมพ์ของเจ้าของและหน้าตรวจสอบสาธารณะ
    พื้นหลังวาดด้วย ChatGPT แยก 6 สาย (public/images/classroom/certificates/{field}.jpg) ไม่มีตัวหนังสือในภาพ
    คอร์สสร้างคลิปด้วย AI มีแบบของตัวเอง 3 ระดับ พื้นเข้ม (ลายจาก Meta AI ไม่มีโลโก้ของ Meta) — CourseHonours::SPECIAL_CERTIFICATES
    ชื่อ คอร์ส วันที่ รหัส QR พิมพ์ทับด้วยระบบ · ขนาดทุกอย่างเป็น cqw = สัดส่วนกับความกว้างใบ จอเล็กกับกระดาษจึงเหมือนกัน
    ตัวแปร: certificate (ClassroomPresenter::certificatePayload), showScore (bool — หน้าสาธารณะไม่แสดงคะแนน)
--}}
@php
    $crtIssued = $certificate['issued_at'] ? \Illuminate\Support\Carbon::parse($certificate['issued_at'])->timezone(config('app.timezone')) : null;
    // นับเฉพาะตัวที่กินที่ (ไม่นับวรรณยุกต์/สระบน-ล่าง) เพื่อเลือกขนาดตั้งต้น แล้วสคริปต์ย่อต่อถ้ายังล้น
    $crtLen = fn (string $t): int => mb_strlen((string) preg_replace('/[\x{0E31}\x{0E34}-\x{0E3A}\x{0E47}-\x{0E4E}]/u', '', $t));
    $crtNameLen = $crtLen($certificate['recipient_name']);
    $crtCourseLen = $crtLen($certificate['course_title']);
    $crtAi = str_starts_with($certificate['design'], 'ai-');
@endphp
<main class="crt-sheet crt-sheet--{{ $certificate['design'] }}{{ $crtAi ? ' crt-sheet--ai' : '' }}" aria-label="ใบประกาศนียบัตรของ {{ $certificate['recipient_name'] }}">
    <img class="crt-bg" src="{{ $certificate['design_url'] }}" alt="">

    <header class="crt-head">
        <img class="crt-logo" src="{{ asset($crtAi ? 'images/brand/thaiprompt-logo-dark.png' : 'images/brand/thaiprompt-logo-light.png') }}" alt="Thai Prompt">
        <h1 class="crt-title">ใบประกาศนียบัตร</h1>
        <div class="crt-en">Certificate of Completion</div>
    </header>

    <div class="crt-mid">
        <p class="crt-sub">ห้องเรียนไทยพร้อมขอมอบใบประกาศฉบับนี้ไว้เพื่อแสดงว่า</p>
        <p class="crt-name {{ $crtNameLen > 30 ? 'crt-name--xs' : ($crtNameLen > 20 ? 'crt-name--sm' : '') }}" data-crt-fit="width"><span>{{ $certificate['recipient_name'] }}</span></p>
        <p class="crt-sub">ได้เรียนจบหลักสูตร</p>
        <p class="crt-course {{ $crtCourseLen > 90 ? 'crt-course--xs' : ($crtCourseLen > 45 ? 'crt-course--sm' : '') }}" data-crt-fit="height"><span>{{ $certificate['course_title'] }}</span></p>
        <p class="crt-tier">{{ $certificate['level_label'] ?? ($certificate['is_core'] ? 'หลักสูตรหลัก' : 'หลักสูตรเสริม') }} · {{ $crtAi ? 'สร้างคอนเทนต์วิดีโอด้วย AI' : $certificate['field_label'] }}</p>
        @if($showScore && $certificate['score'] !== null && $certificate['total'])
            <p class="crt-score">ผลสอบท้ายหลักสูตร <b>{{ $certificate['score'] }}/{{ $certificate['total'] }}</b> คะแนน</p>
        @endif
    </div>

    <footer class="crt-foot">
        <div class="crt-cell">
            <small>ออกให้เมื่อ</small>
            <b>{{ $crtIssued ? \App\Models\ZoneManagerAppointment::thaiDate($crtIssued) : '-' }}</b>
            <i></i>
            <small>ออกโดย ห้องเรียนไทยพร้อม · Thaiprompt Platform</small>
            @if($crtAi)
                <small class="crt-url">หลักสูตรของไทยพร้อม ไม่ใช่ใบรับรองของ Meta</small>
            @endif
        </div>
        <img class="crt-trophy" src="{{ $certificate['trophy_url'] }}" alt="">
        <div class="crt-cell">
            @if($certificate['verify_url'])
                <div class="crt-qr" aria-hidden="true">{!! app(\App\Services\ZoneAppointmentService::class)->qrSvg($certificate['verify_url']) !!}</div>
            @endif
            <b class="crt-code">{{ $certificate['code'] }}</b>
            <small>สแกนหรือเปิดลิงก์เพื่อตรวจสอบใบประกาศ</small>
            @if($certificate['verify_url'])
                <small class="crt-url">{{ $certificate['verify_url'] }}</small>
            @endif
        </div>
    </footer>
</main>
<script>
    // ย่อชื่อ (กว้าง) และชื่อหลักสูตร (สูง) ให้พอดีช่องหลังฟอนต์โหลด — ไม่ตัดตัวอักษร · เก็บเป็น cqw ตอนพิมพ์จึงพอดีเท่าจอ
    (function () {
        function fit() {
            document.querySelectorAll('[data-crt-fit]').forEach(function (box) {
                var text = box.firstElementChild, wide = box.dataset.crtFit === 'width';
                box.style.fontSize = '';
                var width = box.closest('.crt-sheet').clientWidth || 1;
                var size = parseFloat(getComputedStyle(box).fontSize) / width * 100;
                for (var i = 0; i < 40 && size > 1 && (wide ? text.offsetWidth > box.clientWidth : text.offsetHeight > width * 0.081); i++) {
                    size *= 0.95;
                    box.style.fontSize = size + 'cqw';
                }
            });
        }
        (document.fonts ? document.fonts.ready : Promise.resolve()).then(fit);
        window.addEventListener('load', fit);
        window.addEventListener('resize', fit);
    })();
</script>
