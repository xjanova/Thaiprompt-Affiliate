{{--
 | ผลตรวจบัตรจาก QR — IdCardVerifyController::show (สาธารณะ ไม่ต้องล็อกอิน)
 | ⚠️ ใช้ได้เฉพาะ $result (IdCardService::verify) ห้ามส่ง model User/Rider เข้ามาในหน้านี้
 | ตัวแปร: $result{valid, label|null, type?, name?, photo?, rows?}, $checkedAt
 --}}
@php
    $isRider = ($result['type'] ?? null) === 'rider';
    $title = $result['valid'] ? $result['label'].'ใช้ได้' : ($result['label'] ? $result['label'].'นี้ใช้ไม่ได้' : 'ไม่พบบัตรนี้');
@endphp
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · Thai Prompt</title>
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <link rel="icon" href="{{ asset('images/brand/favicon-32.png') }}">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Kanit:wght@500;600&family=Sarabun:wght@400;600&display=swap">
    <style>
        :root { --bg: #f3f5f9; --paper: #fff; --ink: #141a2b; --ink2: #566079; --line: #dfe4ee; --ok: #0b6b3f; --ok-bg: #e2f5ea; --bad: #a11722; --bad-bg: #fde8e8; }
        @media (prefers-color-scheme: dark) { :root { --bg: #070d1c; --paper: #101a31; --ink: #f1f4fb; --ink2: #aab4ca; --line: #243150; --ok: #7be0ab; --ok-bg: #0d3325; --bad: #ffa3a3; --bad-bg: #3f1218; } }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; background: var(--bg); color: var(--ink); font: 16px/1.6 'Sarabun', system-ui, sans-serif; }
        main { max-width: 460px; margin: 0 auto; padding: 22px 16px 48px; }
        .logo img { display: block; height: 40px; margin: 0 auto 18px; }
        .card { overflow: hidden; border-radius: 20px; background: var(--paper); box-shadow: inset 0 0 0 1px var(--line); }
        .status { display: flex; align-items: center; gap: 12px; padding: 16px 20px; }
        .status svg { flex: none; width: 34px; height: 34px; }
        .status h1 { margin: 0; font: 600 21px/1.35 'Kanit', sans-serif; }
        .status small { display: block; font-size: 13.5px; }
        .ok { background: var(--ok-bg); color: var(--ok); }
        .bad { background: var(--bad-bg); color: var(--bad); }
        .who { padding: 22px 20px 6px; text-align: center; }
        .who img, .who i { display: grid; place-items: center; width: 168px; height: 210px; margin: 0 auto 14px; border-radius: 16px; object-fit: cover; object-position: 50% 18%; background: var(--bg); color: var(--ink2); font: 500 14px 'Sarabun', sans-serif; }
        .who b { display: block; font: 600 23px/1.4 'Kanit', sans-serif; overflow-wrap: anywhere; }
        dl { margin: 10px 20px 0; }
        dl div { display: flex; justify-content: space-between; gap: 14px; padding: 11px 0; border-top: 1px solid var(--line); }
        dt { flex: none; color: var(--ink2); }
        dd { margin: 0; font-weight: 600; text-align: right; overflow-wrap: anywhere; }
        .tip { margin: 0; padding: 16px 20px 20px; color: var(--ink2); font-size: 14.5px; }
    </style>
</head>
<body>
<main>
    <a class="logo" href="{{ url('/') }}"><picture><source srcset="{{ asset('images/brand/thaiprompt-logo-dark.png') }}" media="(prefers-color-scheme: dark)"><img src="{{ asset('images/brand/thaiprompt-logo-light.png') }}" alt="Thai Prompt"></picture></a>
    <div class="card">
        <div class="status {{ $result['valid'] ? 'ok' : 'bad' }}" role="status">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="{{ $result['valid'] ? 'M7.5 12.5l3 3 6-6.5' : 'M8.5 8.5l7 7m0-7l-7 7' }}"/></svg>
            <div><h1>{{ $title }}</h1><small>ตรวจเมื่อ {{ $checkedAt->thaidate('j M Y H:i') }} น.</small></div>
        </div>
        @if($result['valid'])
            <div class="who">
                @if($result['photo'])<img src="{{ $result['photo'] }}" alt="รูปเจ้าของบัตร" width="168" height="210">@else<i>ไม่มีรูปในระบบ</i>@endif
                <b>{{ $result['name'] }}</b>
            </div>
            <dl>@foreach($result['rows'] as $label => $value)<div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endforeach</dl>
            <p class="tip">เทียบชื่อและรูปกับคนที่ถือบัตร ถ้าไม่ตรงกัน{{ $isRider ? ' อย่ามอบของหรือเงินให้ และแจ้ง Thai Prompt' : ' แสดงว่าไม่ใช่เจ้าของบัตร' }}</p>
        @else
            <p class="tip">{{ $result['label'] ? 'บัญชีเจ้าของบัตรไม่ได้เปิดใช้งานอยู่ในขณะนี้' : 'บัตรอาจถูกยกเลิกหรือออกใบใหม่แทนแล้ว หรือลิงก์ไม่ครบ ขอให้เจ้าของเปิดบัตรล่าสุดในบัญชี Thai Prompt แล้วสแกนอีกครั้ง' }}{{ $isRider ? ' อย่ามอบของหรือเงินให้ผู้ถือบัตรนี้' : '' }}</p>
        @endif
    </div>
</main>
</body>
</html>
