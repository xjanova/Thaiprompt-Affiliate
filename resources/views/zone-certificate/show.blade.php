{{--
 | ใบประกาศแต่งตั้งผู้จัดการเขตแบบออนไลน์ (สาธารณะ) — 2026-12-18
 | ทำหน้าที่เหมือนใบประกาศอิเล็กทรอนิกส์: แสดงใบประกาศ + หนังสือแต่งตั้ง + สถานะตรวจสอบ (มีผล / หมดอายุ / เพิกถอน)
 | หน้าเดี่ยว ไม่ผูก layout ของเว็บ (ให้คนนอกที่สแกน QR เปิดได้เร็ว ไม่ต้องล็อกอิน) · ธีมกรมท่า-ทองตามใบประกาศ
 --}}
@php
    $zpTitle = 'ใบประกาศแต่งตั้ง'.$a->position_title.' — '.$a->appointee_name;
    $zpDesc = 'Thaiprompt Platform แต่งตั้ง '.$a->appointee_name.' เป็น'.$a->position_title.' รับผิดชอบพื้นที่ '.$a->territorySummary().' · เลขที่ '.$a->appointment_no;
    $statusMap = [
        'valid' => ['label' => 'ตรวจสอบแล้ว · ใบประกาศนี้ยังมีผล', 'detail' => 'ออกโดย Thaiprompt Platform จริง และยังไม่ถูกเพิกถอน', 'cls' => 'ok', 'icon' => '✓'],
        'expired' => ['label' => 'ใบประกาศนี้หมดอายุแล้ว', 'detail' => 'ออกโดย Thaiprompt Platform จริง แต่สิ้นสุดเมื่อ '.\App\Models\ZoneManagerAppointment::thaiDate($a->end_date), 'cls' => 'warn', 'icon' => '!'],
        'revoked' => ['label' => 'ใบประกาศนี้ถูกเพิกถอนแล้ว', 'detail' => 'เพิกถอนเมื่อ '.\App\Models\ZoneManagerAppointment::thaiDate($a->revoked_at).' — ผู้ถือไม่ได้ดำรงตำแหน่งนี้แล้ว', 'cls' => 'bad', 'icon' => '✕'],
    ];
    $st = $statusMap[$status];
@endphp
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $zpTitle }} · Thai Prompt</title>
    <meta name="description" content="{{ $zpDesc }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $zpTitle }}">
    <meta property="og:description" content="{{ $zpDesc }}">
    <meta property="og:url" content="{{ $url }}">
    <meta property="og:image" content="{{ asset('images/zone-appointment/cert-bg.jpg') }}">
    <meta name="twitter:card" content="summary_large_image">
    <link rel="icon" href="{{ asset('images/brand/favicon-32.png') }}">
    @include('zone-appointments.partials.styles')
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0; min-height: 100vh; font-family: 'Sarabun', sans-serif; color: #e9ecf6;
            background:
                radial-gradient(1200px 600px at 50% -10%, rgba(230, 198, 110, .18), transparent 60%),
                radial-gradient(900px 500px at 100% 100%, rgba(40, 80, 170, .35), transparent 60%),
                linear-gradient(180deg, #08142f, #0b1b3f 40%, #0a1733);
        }
        a { color: inherit; }
        .zp-wrap { max-width: 1120px; margin: 0 auto; padding: 18px 16px 48px; }
        .zp-top { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 18px; }
        .zp-top img { height: 40px; }
        .zp-top a.zp-home { font-size: 14px; opacity: .8; text-decoration: none; border: 1px solid rgba(230, 198, 110, .35); padding: 8px 14px; border-radius: 999px; }

        .zp-status { display: flex; align-items: center; gap: 14px; padding: 14px 18px; border-radius: 16px; margin-bottom: 18px; backdrop-filter: blur(8px); }
        .zp-status .zp-ico { flex: none; width: 44px; height: 44px; border-radius: 50%; display: grid; place-items: center; font-weight: 800; font-size: 22px; color: #fff; }
        .zp-status b { display: block; font-size: 17px; }
        .zp-status span { font-size: 13.5px; opacity: .85; }
        .zp-status.ok { background: rgba(16, 185, 129, .12); border: 1px solid rgba(52, 211, 153, .45); }
        .zp-status.ok .zp-ico { background: linear-gradient(135deg, #10b981, #059669); box-shadow: 0 0 22px rgba(16, 185, 129, .55); }
        .zp-status.warn { background: rgba(245, 158, 11, .12); border: 1px solid rgba(251, 191, 36, .5); }
        .zp-status.warn .zp-ico { background: linear-gradient(135deg, #f59e0b, #d97706); }
        .zp-status.bad { background: rgba(239, 68, 68, .12); border: 1px solid rgba(248, 113, 113, .5); }
        .zp-status.bad .zp-ico { background: linear-gradient(135deg, #ef4444, #b91c1c); }

        .zp-tabs { display: flex; gap: 8px; margin-bottom: 12px; }
        .zp-tabs button {
            min-height: 42px; padding: 0 18px; border-radius: 999px; border: 1px solid rgba(230, 198, 110, .35);
            background: transparent; color: #f3e6bf; font: inherit; font-size: 15px; cursor: pointer;
        }
        .zp-tabs button[aria-selected="true"] { background: linear-gradient(180deg, #f2d98a, #c9a24a); color: #0b1b3f; font-weight: 700; border-color: #f2d98a; }

        .zp-frame { border-radius: 14px; padding: 10px; background: linear-gradient(135deg, rgba(242, 217, 138, .6), rgba(201, 162, 74, .25) 40%, rgba(242, 217, 138, .55)); box-shadow: 0 30px 80px -20px rgba(0, 0, 0, .7); }
        .zp-frame .zc-cert { border-radius: 6px; }
        .zp-letter-holder { overflow: hidden; border-radius: 6px; background: #fff; }
        .zp-letter-holder .zc-letter { transform-origin: top left; }

        .zp-grid { display: grid; grid-template-columns: 1fr; gap: 16px; margin-top: 18px; }
        @media (min-width: 900px) { .zp-grid { grid-template-columns: 1.4fr 1fr; } }
        .zp-card { border-radius: 16px; padding: 18px; background: rgba(255, 255, 255, .05); border: 1px solid rgba(230, 198, 110, .22); }
        .zp-card h3 { margin: 0 0 10px; font-size: 15px; color: #f2d98a; font-weight: 700; letter-spacing: .02em; }
        .zp-dl { display: grid; grid-template-columns: 120px 1fr; gap: 6px 12px; margin: 0; font-size: 14.5px; }
        .zp-dl dt { opacity: .65; }
        .zp-dl dd { margin: 0; }
        .zp-prov { font-size: 14px; line-height: 1.6; margin: 0; padding-left: 18px; }
        .zp-prov li { margin-bottom: 4px; }
        .zp-prov small { opacity: .65; }

        .zp-actions { display: flex; flex-wrap: wrap; gap: 8px; }
        .zp-btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 6px; min-height: 44px; padding: 0 16px; border-radius: 12px;
            border: 1px solid rgba(230, 198, 110, .4); background: rgba(255, 255, 255, .04); color: #f3e6bf; font: inherit; font-size: 14.5px;
            text-decoration: none; cursor: pointer; flex: 1 1 180px; transition: transform .15s ease, background .15s ease;
        }
        .zp-btn:hover { transform: translateY(-1px); background: rgba(230, 198, 110, .12); }
        .zp-btn.gold { background: linear-gradient(180deg, #f2d98a, #c9a24a); color: #0b1b3f; font-weight: 700; border-color: #f2d98a; }
        .zp-foot { margin-top: 28px; text-align: center; font-size: 12.5px; opacity: .6; line-height: 1.7; }
        .zp-toast { position: fixed; left: 50%; bottom: 24px; transform: translateX(-50%); background: #0b1b3f; border: 1px solid #c9a24a; color: #f3e6bf; padding: 10px 18px; border-radius: 999px; font-size: 14px; opacity: 0; transition: opacity .2s; pointer-events: none; }
        .zp-toast.show { opacity: 1; }
        @media (prefers-reduced-motion: reduce) { .zp-btn { transition: none; } }
    </style>
</head>
<body>
<div class="zp-wrap">
    <header class="zp-top">
        <a href="{{ url('/') }}"><img src="{{ asset('images/brand/thaiprompt-logo-dark.png') }}" alt="Thai Prompt"></a>
        <a class="zp-home" href="{{ url('/') }}">ไปที่ thaiprompt.online →</a>
    </header>

    <section class="zp-status {{ $st['cls'] }}" role="status">
        <div class="zp-ico" aria-hidden="true">{{ $st['icon'] }}</div>
        <div>
            <b>{{ $st['label'] }}</b>
            <span>{{ $st['detail'] }} · รหัสตรวจสอบ {{ $a->verify_code }}</span>
        </div>
    </section>

    <div class="zp-tabs" role="tablist">
        <button type="button" role="tab" aria-selected="true" data-tab="cert">🏅 ใบประกาศ</button>
        <button type="button" role="tab" aria-selected="false" data-tab="letter">📄 หนังสือแต่งตั้ง</button>
    </div>

    <div class="zp-frame">
        <div data-pane="cert">
            @include('zone-appointments.partials.certificate')
        </div>
        <div data-pane="letter" hidden>
            <div class="zp-letter-holder" id="zpLetterHolder">
                @include('zone-appointments.partials.letter')
            </div>
        </div>
    </div>

    <div class="zp-grid">
        <section class="zp-card">
            <h3>รายละเอียดการแต่งตั้ง</h3>
            <dl class="zp-dl">
                <dt>ผู้ได้รับแต่งตั้ง</dt><dd><b>{{ $a->appointee_name }}</b></dd>
                <dt>ตำแหน่ง</dt><dd>{{ $a->position_title }}</dd>
                <dt>เลขที่</dt><dd>{{ $a->appointment_no }}</dd>
                <dt>มีผลตั้งแต่</dt><dd>{{ \App\Models\ZoneManagerAppointment::thaiDate($a->effective_date) }}{{ $a->end_date ? ' ถึง '.\App\Models\ZoneManagerAppointment::thaiDate($a->end_date) : '' }}</dd>
                <dt>ลงนามโดย</dt><dd>{{ $a->signer_name }}<br><small style="opacity:.7">{{ $a->signer_title }}</small></dd>
                <dt>เขตรับผิดชอบ</dt>
                <dd>
                    <ul class="zp-prov">
                        @foreach ($a->territory as $p)
                            <li><b>{{ $p['province'] ?? '' }}</b> <small>{{ count($p['amphoes'] ?? []) }} อำเภอ</small><br><small>{{ implode(' · ', $p['amphoes'] ?? []) }}</small></li>
                        @endforeach
                    </ul>
                </dd>
            </dl>
        </section>

        <section class="zp-card">
            <h3>พิมพ์ · บันทึก · แชร์</h3>
            <div class="zp-actions">
                <a class="zp-btn gold" href="{{ route('zone-certificate.print', ['code' => $a->verify_code, 'type' => 'certificate']) }}?autoprint=1" target="_blank" rel="noopener">🖨️ พิมพ์ใบประกาศ</a>
                <a class="zp-btn" href="{{ route('zone-certificate.print', ['code' => $a->verify_code, 'type' => 'letter']) }}?autoprint=1" target="_blank" rel="noopener">📄 พิมพ์หนังสือแต่งตั้ง</a>
                <button type="button" class="zp-btn" id="zpCopy">🔗 คัดลอกลิงก์</button>
                <a class="zp-btn" href="https://social-plugins.line.me/lineit/share?url={{ urlencode($url) }}" target="_blank" rel="noopener">💬 แชร์ทาง LINE</a>
                <a class="zp-btn" href="https://www.facebook.com/sharer/sharer.php?u={{ urlencode($url) }}" target="_blank" rel="noopener">📘 แชร์ทาง Facebook</a>
            </div>
            <p style="font-size:13px;opacity:.7;margin:14px 0 0;line-height:1.6">
                ใบประกาศนี้ตรวจสอบได้ตลอดเวลาจากลิงก์นี้หรือ QR บนเอกสาร หากถูกเพิกถอนหรือหมดอายุ หน้านี้จะแสดงสถานะทันที
            </p>
        </section>
    </div>

    <footer class="zp-foot">
        ออกโดย Thaiprompt Platform · บริษัท เอ็กซ์แมน เอ็นเตอร์ไพรส์ จำกัด<br>
        {{ $url }}
    </footer>
</div>
<div class="zp-toast" id="zpToast">คัดลอกลิงก์แล้ว</div>

<script>
    (function () {
        // สลับแท็บ ใบประกาศ / หนังสือแต่งตั้ง
        var tabs = document.querySelectorAll('[data-tab]');
        tabs.forEach(function (t) {
            t.addEventListener('click', function () {
                tabs.forEach(function (o) { o.setAttribute('aria-selected', o === t ? 'true' : 'false'); });
                document.querySelectorAll('[data-pane]').forEach(function (p) { p.hidden = p.dataset.pane !== t.dataset.tab; });
                fitLetter();
            });
        });

        // ย่อหนังสือ A4 ให้พอดีกรอบ (ขนาดจริง 210 มม. ≈ 794px)
        var holder = document.getElementById('zpLetterHolder');
        function fitLetter() {
            if (!holder || holder.offsetParent === null) return;
            var letter = holder.querySelector('.zc-letter');
            var s = holder.clientWidth / letter.offsetWidth;
            letter.style.transform = 'scale(' + s + ')';
            holder.style.height = (letter.offsetHeight * s) + 'px';
        }
        window.addEventListener('resize', fitLetter);

        // คัดลอกลิงก์
        var toast = document.getElementById('zpToast');
        document.getElementById('zpCopy').addEventListener('click', function () {
            var url = @json($url);
            var done = function () { toast.classList.add('show'); setTimeout(function () { toast.classList.remove('show'); }, 1600); };
            if (navigator.clipboard) { navigator.clipboard.writeText(url).then(done, function () { window.prompt('คัดลอกลิงก์นี้', url); }); }
            else { window.prompt('คัดลอกลิงก์นี้', url); }
        });
    })();
</script>
</body>
</html>
