{{-- เอกสารภาษีสำหรับพิมพ์ A4 — สีขาวดำเสมอ ไม่ตามโหมดมืด · ตัวแปร: $title, $backUrl · เนื้อหา: @section('sheets') --}}
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }}</title>
    <link rel="stylesheet" href="{{ asset('theme-nova/tax-document.css') }}?v={{ filemtime(public_path('theme-nova/tax-document.css')) }}">
</head>
<body>
    <nav class="bar">
        <a href="{{ $backUrl }}">กลับ</a>
        <button type="button" onclick="window.print()">พิมพ์ / บันทึก PDF</button>
    </nav>
    @yield('sheets')
</body>
</html>
