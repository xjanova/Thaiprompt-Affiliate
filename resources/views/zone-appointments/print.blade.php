{{--
 | หน้าพิมพ์ออฟไลน์ของหนังสือแต่งตั้ง ($type = letter, A4 แนวตั้ง) หรือใบประกาศ ($type = certificate, A4 แนวนอน)
 | เปิดได้จาก (1) หน้าจัดการของ CEO/ซูเปอร์แอดมิน (2) ลิงก์ใบประกาศออนไลน์ · กด "พิมพ์" → เลือกเครื่องพิมพ์หรือบันทึกเป็น PDF
 | ?autoprint=1 → เปิดหน้าต่างพิมพ์ให้เลยหลังโหลดฟอนต์/รูปเสร็จ
 --}}
@php($isCert = $type === 'certificate')
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $isCert ? 'ใบประกาศแต่งตั้ง' : 'หนังสือแต่งตั้ง' }} {{ $a->appointment_no }} · {{ $a->appointee_name }}</title>
    @include('zone-appointments.partials.styles')
    <style>
        /* ใบประกาศ: เต็มหน้าไม่มีขอบ · หนังสือ: ขอบหน้าแบบหนังสือราชการ (ซ้าย 3 ซม.) ให้หน้า 2 ไม่ชนขอบกระดาษ */
        @page { size: A4 {{ $isCert ? 'landscape' : 'portrait' }}; margin: {{ $isCert ? '0' : '15mm 18mm 15mm 25mm' }}; }
        html, body { margin: 0; background: #1c2333; }
        .zc-bar {
            position: sticky; top: 0; z-index: 10; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: center;
            padding: 10px 14px; background: rgba(11, 27, 63, .96); color: #f3e6bf; font-family: 'Sarabun', sans-serif; font-size: 14px;
            box-shadow: 0 2px 12px rgba(0, 0, 0, .35);
        }
        .zc-bar a, .zc-bar button {
            display: inline-flex; align-items: center; gap: 6px; min-height: 40px; padding: 0 16px; border-radius: 999px;
            border: 1px solid rgba(230, 198, 110, .55); background: transparent; color: #f3e6bf; font: inherit; text-decoration: none; cursor: pointer;
        }
        .zc-bar .zc-primary { background: linear-gradient(180deg, #f2d98a, #c9a24a); color: #0b1b3f; font-weight: 700; border-color: #f2d98a; }
        .zc-bar .zc-note { opacity: .75; font-size: 12.5px; flex-basis: 100%; text-align: center; }
        .zc-stage { padding: 24px 12px 40px; display: flex; justify-content: center; }
        .zc-sheet { box-shadow: 0 10px 40px rgba(0, 0, 0, .5); background: #fff; }
        .zc-sheet.cert { width: min(297mm, 100%); }
        .zc-sheet.cert .zc-paper { padding: 0; }
        @media print {
            html, body { background: #fff; }
            .zc-bar { display: none !important; }
            .zc-stage { padding: 0; display: block; }
            .zc-sheet { box-shadow: none; }
            /* 297 × 198 มม. (3:2) วางกลางแนวตั้งของ A4 แนวนอน 297 × 210 */
            .zc-sheet.cert { width: 297mm; margin: 6mm 0 0; }
            /* หนังสือ: ใช้ขอบจาก @page แทน padding · กรอบทองเป็นของหน้าจอเท่านั้น (ตัดข้ามหน้าแล้วไม่สวย) */
            .zc-letter { width: auto; min-height: 0; padding: 0; }
            .zc-letter::before, .zc-letter::after { display: none; }
            .zc-letter h2, .zc-letter tr { break-inside: avoid; break-after: avoid-page; }
            .zc-letter tr { break-after: auto; }
        }
        @media screen and (max-width: 820px) {
            .zc-sheet.letter { transform-origin: top center; }
        }
    </style>
</head>
<body>
    <nav class="zc-bar">
        <a href="{{ $backUrl }}">← กลับ</a>
        {{-- สลับไปอีกเอกสาร: ทั้งเส้นทางในระบบ (/{id}/letter) และลิงก์ออนไลน์ (/print/letter) ลงท้ายด้วยชนิดเอกสารเหมือนกัน --}}
        <a href="{{ preg_replace('#/(letter|certificate)$#', $isCert ? '/letter' : '/certificate', url()->current()) }}">
            {{ $isCert ? '📄 ดูหนังสือแต่งตั้ง' : '🏅 ดูใบประกาศ' }}
        </a>
        <button type="button" class="zc-primary" onclick="window.print()">🖨️ พิมพ์ / บันทึกเป็น PDF</button>
        <span class="zc-note">
            {{ $isCert ? 'ตั้งค่าเครื่องพิมพ์: A4 แนวนอน · ขอบกระดาษ "ไม่มี" · เปิด "กราฟิกพื้นหลัง"' : 'ตั้งค่าเครื่องพิมพ์: A4 แนวตั้ง · ขอบกระดาษ "ไม่มี" · เปิด "กราฟิกพื้นหลัง"' }}
        </span>
    </nav>

    <main class="zc-stage">
        <div class="zc-sheet {{ $isCert ? 'cert' : 'letter' }}">
            @if ($isCert)
                @include('zone-appointments.partials.certificate')
            @else
                @include('zone-appointments.partials.letter')
            @endif
        </div>
    </main>

    <script>
        // หน้าจอแคบ: ย่อกระดาษ A4 ให้พอดีจอ (ตอนพิมพ์ใช้ขนาดจริง)
        (function () {
            var sheet = document.querySelector('.zc-sheet.letter');
            if (!sheet) return;
            function fit() {
                var w = window.innerWidth - 24, full = sheet.scrollWidth || 794;
                var s = Math.min(1, w / full);
                sheet.style.transform = s < 1 ? 'scale(' + s + ')' : '';
                sheet.style.transformOrigin = 'top center';
                sheet.style.marginBottom = s < 1 ? (-(1 - s) * sheet.scrollHeight) + 'px' : '';
            }
            window.addEventListener('resize', fit);
            fit();
            window.addEventListener('beforeprint', function () { sheet.style.transform = ''; sheet.style.marginBottom = ''; });
            window.addEventListener('afterprint', fit);
        })();

        @if (request()->boolean('autoprint'))
            // รอฟอนต์และรูปโหลดครบก่อนเปิดหน้าต่างพิมพ์ (ไม่งั้นตัวอักษรไทยเพี้ยน/รูปหาย)
            window.addEventListener('load', function () {
                (document.fonts ? document.fonts.ready : Promise.resolve()).then(function () { setTimeout(function () { window.print(); }, 300); });
            });
        @endif
    </script>
</body>
</html>
