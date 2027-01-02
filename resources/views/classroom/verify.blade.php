{{--
    ตรวจสอบใบประกาศเรียนจบหลักสูตร (classroom.verify) — สาธารณะ ไม่ต้องล็อกอิน
    Controller: ClassroomCertificateVerifyController@show (ไม่พบ = สถานะ 404 แต่ยังแสดงหน้านี้)
    ตัวแปร: certificate (ClassroomPresenter::certificatePayload | null), code (รหัสที่ค้น ตัวพิมพ์ใหญ่แล้ว)
    หน้าเดี่ยว ไม่ผูก layout ของเว็บ (คนนอกที่สแกน/เปิดลิงก์เปิดได้เร็ว) · แสดงเฉพาะข้อมูลที่พิมพ์อยู่บนใบประกาศ
--}}
@php
    $issued = ($certificate['issued_at'] ?? null) ? \Illuminate\Support\Carbon::parse($certificate['issued_at'])->timezone(config('app.timezone'))->locale('th') : null;
    $issuedText = $issued ? $issued->translatedFormat('j F').' พ.ศ. '.($issued->year + 543) : '-';
@endphp
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $certificate ? 'ตรวจสอบใบประกาศ '.$certificate['code'] : 'ไม่พบใบประกาศ' }} · Thai Prompt</title>
    @if($certificate)
        <meta property="og:title" content="ใบประกาศนียบัตร: {{ $certificate['course_title'] }}">
        <meta property="og:description" content="ตรวจสอบได้ว่าออกโดยห้องเรียนไทยพร้อมจริง · รหัส {{ $certificate['code'] }}">
        <meta property="og:image" content="{{ $certificate['design_url'] }}">
        <meta name="twitter:card" content="summary_large_image">
    @endif
    <link rel="icon" href="{{ asset('images/brand/favicon-32.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Anuphan:wght@400;600;700&family=Charm:wght@700&family=Cinzel:wght@600&family=Trirong:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('theme-nova/member/classroom-certificate.css') }}?v={{ filemtime(public_path('theme-nova/member/classroom-certificate.css')) }}">
</head>
<body class="crt-body">
<div class="crt-wrap">
    <div class="crt-bar">
        <a href="{{ url('/') }}">Thai Prompt</a>
    </div>

    @if($certificate)
        <div class="crt-status is-ok" role="status">
            <span class="crt-status__ic" aria-hidden="true">✓</span>
            <div><b>ตรวจสอบแล้ว · ใบประกาศนี้ออกโดย Thai Prompt จริง</b><span>ชื่อผู้รับเป็นชื่อล่าสุดที่เจ้าของใบตั้งไว้ ถ้าไม่ตรงกับใบที่พิมพ์มา ให้ขอใบล่าสุดจากเจ้าของ</span></div>
        </div>

        @include('classroom.partials.certificate-sheet', ['showScore' => false])

        <section class="crt-panel crt-noprint" aria-labelledby="crt-h">
            <h1 id="crt-h">ใบประกาศเรียนจบหลักสูตร</h1>
            <dl class="crt-kv">
                <dt>ผู้รับ</dt><dd>{{ $certificate['recipient_name'] }}</dd>
                <dt>หลักสูตร</dt><dd>{{ $certificate['course_title'] }}</dd>
                <dt>วันที่ออก</dt><dd>{{ $issuedText }}</dd>
                <dt>รหัสใบประกาศ</dt><dd class="crt-code">{{ $certificate['code'] }}</dd>
            </dl>
        </section>
    @else
        <div class="crt-status is-bad" role="alert">
            <span class="crt-status__ic" aria-hidden="true">✕</span>
            <div><b>ไม่พบใบประกาศ</b><span>รหัสนี้ไม่ตรงกับใบประกาศใดในระบบ</span></div>
        </div>
        <section class="crt-panel crt-empty">
            <h1>ไม่พบใบประกาศรหัส {{ $code }}</h1>
            <p>ตรวจสอบว่าพิมพ์รหัสถูกต้อง (รูปแบบ TPC-XXXX-XXXX) หรือขอลิงก์ตรวจสอบจากเจ้าของใบประกาศอีกครั้ง</p>
        </section>
    @endif

    <p class="crt-note">หน้านี้ใช้ยืนยันใบประกาศเรียนจบหลักสูตรจากห้องเรียน Thai Prompt เท่านั้น</p>
</div>
</body>
</html>
