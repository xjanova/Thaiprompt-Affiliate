{{--
    ใบประกาศเรียนจบหลักสูตร (user.classroom.certificate) — หน้าพิมพ์ A4 แนวนอน เฉพาะเจ้าของ
    Controller: User\ClassroomController@certificate (ของคนอื่น/ไม่มี = 404)
    ตัวแปร: certificate (ClassroomPresenter::certificatePayload), pageTitle
    หน้าเดี่ยว ไม่ผูก layout ของเว็บ (พิมพ์ได้สะอาด ไม่มีเมนู) · สไตล์ theme-nova/member/classroom-certificate.css
--}}
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $pageTitle ?? 'ใบประกาศ' }} · Thai Prompt</title>
    <link rel="icon" href="{{ asset('images/brand/favicon-32.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Anuphan:wght@400;600;700&family=Charm:wght@700&family=Cinzel:wght@600&family=Trirong:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('theme-nova/member/classroom-certificate.css') }}?v={{ filemtime(public_path('theme-nova/member/classroom-certificate.css')) }}">
</head>
<body class="crt-body">
<div class="crt-wrap">
    <div class="crt-bar crt-noprint">
        <a href="{{ route('user.classroom.certificates') }}">← ใบประกาศของฉัน</a>
        <button type="button" class="crt-btn crt-btn--gold" id="crt-print">🖨️ พิมพ์ / บันทึกเป็น PDF</button>
    </div>

    @include('classroom.partials.certificate-sheet', ['showScore' => true])

    <p class="crt-note crt-noprint">ตั้งค่าเครื่องพิมพ์เป็นกระดาษ A4 แนวนอน และเปิด "พิมพ์ภาพพื้นหลัง" เพื่อให้สีกรอบครบ · ส่งลิงก์ตรวจสอบให้ผู้อื่นยืนยันได้ว่าใบนี้ออกโดย Thai Prompt จริง</p>
</div>
<script>
    // ปุ่มพิมพ์ (ไม่ใช้ onclick ในแท็ก)
    document.getElementById('crt-print').addEventListener('click', function () { window.print(); });
</script>
</body>
</html>
