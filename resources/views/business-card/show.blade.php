{{--
 | บัตรแนะนำตัวแบบลิงก์สาธารณะ — BusinessCardShareController::show
 | ⚠️ ใช้ได้เฉพาะตัวแปร $data (publicPayload) ซึ่งมีแต่ช่องที่เจ้าของเปิด ห้ามส่ง model User เข้ามาในหน้านี้
 | หน้าเดี่ยว ไม่ผูก layout ของเว็บ คนสแกน/รับลิงก์เปิดได้เร็วโดยไม่ต้องล็อกอิน
 --}}
@php
    $bcV = fn ($f) => asset('theme-nova/member/'.$f).'?v='.filemtime(public_path('theme-nova/member/'.$f));
    $bcTitle = 'บัตรแนะนำตัวของ '.$data['name'];
    $bcDesc = isset($data['title']) ? $data['title'].' · Thai Prompt' : 'บัตรแนะนำตัวสมาชิก Thai Prompt';
    $bcLine = isset($data['line']) ? 'https://line.me/R/ti/p/'.(str_starts_with($data['line'], '@') ? '' : '~').rawurlencode($data['line']) : null;
    $bcLinks = array_filter([
        isset($data['phone']) ? ['โทร', $data['phone'], 'tel:'.preg_replace('/[^0-9+]/', '', $data['phone'])] : null,
        $bcLine ? ['LINE', $data['line'], $bcLine] : null,
        isset($data['email']) ? ['อีเมล', $data['email'], 'mailto:'.$data['email']] : null,
        isset($data['code']) ? ['รหัสสมาชิก', $data['code'], null] : null,
        isset($data['province']) ? ['จังหวัด', $data['province'], null] : null,
    ]);
@endphp
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $bcTitle }} · Thai Prompt</title>
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="strict-origin-when-cross-origin">
    <meta name="description" content="{{ $bcDesc }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $bcTitle }}">
    <meta property="og:description" content="{{ $bcDesc }}">
    <meta property="og:url" content="{{ $pageUrl }}">
    <meta property="og:image" content="{{ $previewUrl }}">
    <meta name="twitter:card" content="summary_large_image">
    <link rel="icon" href="{{ asset('images/brand/favicon-32.png') }}">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="{{ $fontsUrl }}">
    <style>
        :root { --bg: #f4f0e7; --paper: #fff; --ink: #141a2b; --ink2: #5a6072; --line: rgba(148, 103, 20, .2); --gold: #7a5413; }
        @media (prefers-color-scheme: dark) { :root { --bg: #060b1b; --paper: #0f1830; --ink: #f3ecda; --ink2: #b3b5c4; --line: rgba(245, 210, 127, .18); --gold: #f0c96a; } }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; background: var(--bg); color: var(--ink); font-family: '{{ $design['fonts']['body'] }}', 'Sarabun', system-ui, sans-serif; line-height: 1.55; }
        main { max-width: 620px; margin: 0 auto; padding: 22px 16px 48px; }
        .top { display: flex; align-items: center; justify-content: space-between; margin-bottom: 18px; }
        .top img { height: 40px; display: block; }
        .card { position: relative; aspect-ratio: 90 / 54; border-radius: 14px; overflow: hidden; background: {{ $design['colors']['base'] }}; box-shadow: 0 24px 60px -24px rgba(10, 14, 30, .6); }
        .card canvas { display: block; width: 100%; height: 100%; }
        .btn { display: flex; align-items: center; justify-content: center; width: 100%; min-height: 52px; padding: 0 20px; border: 0; border-radius: 999px; font: inherit; font-size: 16px; font-weight: 600; text-decoration: none; cursor: pointer; }
        .btn-gold { margin-top: 20px; background: linear-gradient(180deg, #fbe3a8, #d4a64a); color: #1a1405; }
        .btn-line { min-height: 40px; width: auto; font-size: 14px; background: transparent; color: var(--gold); box-shadow: inset 0 0 0 1px var(--line); }
        h1 { margin: 24px 0 0; font-size: 24px; line-height: 1.4; overflow-wrap: anywhere; }
        .pos { margin: 2px 0 0; color: var(--gold); overflow-wrap: anywhere; }
        dl { margin: 18px 0 0; border-radius: 16px; background: var(--paper); box-shadow: inset 0 0 0 1px var(--line); }
        dl div { display: flex; gap: 14px; padding: 13px 18px; }
        dl div + div { border-top: 1px solid var(--line); }
        dt { flex: 0 0 92px; color: var(--ink2); }
        dd { margin: 0; min-width: 0; font-weight: 600; overflow-wrap: anywhere; }
        dd a { color: var(--gold); }
        :focus-visible { outline: 3px solid #2f7bff; outline-offset: 2px; }
    </style>
</head>
<body>
<main>
    <div class="top">
        <a href="{{ url('/') }}"><picture><source srcset="{{ $logos['dark'] }}" media="(prefers-color-scheme: dark)"><img src="{{ $logos['light'] }}" alt="Thai Prompt"></picture></a>
        <button type="button" class="btn btn-line" id="flip" hidden>ดูด้านหลัง</button>
    </div>
    <div class="card"><canvas id="card" role="img" aria-label="{{ $bcTitle }}"></canvas></div>
    <a class="btn btn-gold" href="{{ $data['url'] }}">สมัครสมาชิกกับ {{ \Illuminate\Support\Str::limit($data['name'], 40) }}</a>

    <h1>{{ $data['name'] }}</h1>
    @isset($data['title'])<p class="pos">{{ $data['title'] }}</p>@endisset
    @if($bcLinks)
        <dl>
            @foreach($bcLinks as [$label, $text, $href])
                <div><dt>{{ $label }}</dt><dd>@if($href)<a href="{{ $href }}">{{ $text }}</a>@else{{ $text }}@endif</dd></div>
            @endforeach
        </dl>
    @endif
</main>
<script src="{{ $bcV('business-card.js') }}"></script>
<script>
    (function () {
        const args = @js(['design' => $design, 'data' => $data, 'base' => ['logos' => $logos]]);
        const canvas = document.getElementById('card');
        const flip = document.getElementById('flip');
        let side = 'front';
        async function draw() {
            const px = Math.min(1500, canvas.parentNode.clientWidth * Math.max(1.5, window.devicePixelRatio || 1));
            const out = await TpBusinessCard.render(Object.assign({}, args, { side: side, dpi: px / TpBusinessCard.TRIM_W * 25.4 }));
            canvas.width = out.width;
            canvas.height = out.height;
            canvas.getContext('2d').drawImage(out, 0, 0);
            flip.hidden = false;
        }
        flip.addEventListener('click', () => {
            side = side === 'front' ? 'back' : 'front';
            flip.textContent = side === 'front' ? 'ดูด้านหลัง' : 'ดูด้านหน้า';
            draw();
        });
        // รูปสมาชิกโหลดไม่ได้ → แสดงบัตรแบบไม่มีรูปแทนการ์ดเปล่า
        draw().catch(() => { delete args.data.photo; return draw(); }).catch(() => {});
    })();
</script>
</body>
</html>
