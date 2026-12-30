{{--
 | หน้า "รู้จักเรา" แบบโรงหนัง (เจ้าของสั่ง 2026-12-30)
 | จอใหญ่ฉายหนัง "ไทยพร้อม เราคือใคร?" จากช่อง YouTube ทางการ → เลือกฉาก → เรื่องย่อ → ห้าเสาหลัก → ตัวเลขจริง → เครดิต → ตั๋วเริ่มใช้งาน
 |
 | - รหัสหนังอยู่ที่ config/marketing_library.php (about_film) · ภาพนิ่งและตัวอย่างไม่มีเสียงตัดจากหนังเรื่องเดียวกัน (public/images/about)
 | - ยังไม่กดฉาย = ไม่โหลดอะไรจาก YouTube · ไม่มี JavaScript = ปุ่มฉายเปิดหนังที่ YouTube
 | - หน้านี้มืดเสมอทั้งโหมดสว่างและมืด (โรงหนัง) · ตัวเลขมาจาก PublicStats เท่านั้น ห้ามพิมพ์ตัวเลขเอง
 --}}
@extends('layouts.frontend-v4')

@section('title', 'ไทยพร้อม เราคือใคร')
@section('meta_description', 'ดูหนังสั้น "ไทยพร้อม เราคือใคร" รู้จักคนที่อยู่เบื้องหลังแพลตฟอร์มของคนไทย ที่เริ่มจากชุมชน เพื่อให้คนไทยมีงานทำใกล้บ้าน')
@section('body_class', 'cin-body')

@php
    $film = config('marketing_library.about_film');
    $watchUrl = 'https://www.youtube.com/watch?v='.$film['id'];
    $img = fn (string $file) => asset('images/about/'.$file).'?v='.(@filemtime(public_path('images/about/'.$file)) ?: 1);
    $to = fn (string $name, string $fallback) => \Illuminate\Support\Facades\Route::has($name) ? route($name) : url($fallback);
    $clock = fn (int $s) => intdiv($s, 60).':'.str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT);

    // ช่วงของหนัง (วินาที) ตรงกับสารบัญใต้คลิปใน YouTube
    $scenes = [
        [0, 'ทำไมต้องทิ้งบ้านไปหากิน'],
        [24, 'โปรแกรมเมอร์กลุ่มหนึ่งกับเศรษฐกิจพอเพียง'],
        [50, 'จากเด็กติดเกม สู่ผู้ก่อตั้งบริษัท'],
        [105, 'ก่อตั้งไม่ถึงเดือน โควิดก็บุก'],
        [135, 'ลงพื้นที่ ทำงานกับชุมชน'],
        [164, 'ไทยพร้อม แพลตฟอร์มที่ไม่ได้มาเล่น ๆ'],
        [198, 'ดร.วิรุฬห์ ชลหาญ ผู้ร่วมนำทัพ'],
        [231, 'เป้าหมายของเรา'],
        [270, 'พร้อมกลับบ้าน ไปด้วยกัน'],
    ];

    $pillars = [
        ['svc-ecommerce', 'ร้านค้าและตลาดไทยพร้อม', 'ซื้อของจากร้านทั่วไทย หรือสั่งอาหารและของสดจากร้านใกล้บ้าน'],
        ['svc-delivery', 'ไรเดอร์', 'คนในพื้นที่รับส่งอาหารและสินค้าให้คนในพื้นที่'],
        ['svc-wallet', 'กระเป๋าเงิน', 'เติม จ่าย รับเงิน และดูประวัติทุกรายการในที่เดียว'],
        ['svc-affiliate', 'ปันผลและพันธมิตร', 'เมื่อเกิดการซื้อจริง ระบบแบ่งส่วนให้คนที่ช่วยกันสร้าง ตามกติกาที่เปิดให้อ่าน'],
        ['svc-blockchain', 'บล็อกเชนของเราเอง', 'เชน TPIX ที่ทีมเราพัฒนา ใช้เก็บข้อมูลที่ตรวจย้อนหลังได้'],
    ];

    $board = [
        ['products', 'สินค้าพร้อมขาย'],
        ['shops', 'ร้านค้าที่เปิดอยู่'],
        ['members', 'สมาชิก'],
        ['signups_7d', 'สมาชิกใหม่ 7 วันล่าสุด'],
    ];

    $tickets = [
        [$to('storefront.index', '/storefront'), 'ผู้ซื้อ', 'ช้อปของดี', 'ดูสินค้าได้เลย ไม่ต้องสมัครก่อน'],
        [$to('taladsod.landing.seller', '/taladsod'), 'ร้านค้า', 'เปิดร้าน', 'ร้านอาหาร ของสด หรือรถเข็นก็เปิดได้'],
        [auth()->check() ? $to('user.rider.dashboard', '/user/rider') : $to('taladsod.landing.rider', '/taladsod'), 'ไรเดอร์', 'วิ่งงานใกล้บ้าน', 'รับงานในพื้นที่ของคุณเอง'],
    ];
@endphp

@section('meta')
    <meta property="og:title" content="ไทยพร้อม เราคือใคร?">
    <meta property="og:type" content="video.other">
    <meta property="og:url" content="{{ route('about') }}">
    <meta property="og:image" content="https://i.ytimg.com/vi/{{ $film['id'] }}/maxresdefault.jpg">
    <link rel="preload" as="image" href="{{ $img('screen.webp') }}" fetchpriority="high">
    <script type="application/ld+json">{!! json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'VideoObject',
        'name' => 'ไทยพร้อม เราคือใคร?',
        'description' => 'หนังแนะนำคนที่อยู่เบื้องหลังไทยพร้อม แพลตฟอร์มของคนไทยที่เริ่มจากชุมชน',
        'thumbnailUrl' => 'https://i.ytimg.com/vi/'.$film['id'].'/maxresdefault.jpg',
        'uploadDate' => $film['published_at'],
        'duration' => 'PT'.intdiv($film['seconds'], 60).'M'.($film['seconds'] % 60).'S',
        'embedUrl' => 'https://www.youtube-nocookie.com/embed/'.$film['id'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
@endsection

@push('styles')
<style>
.cin-body{background:#08070a}
.cin-body .tp-lava{display:none}
.cin{--ink:#f5ecd9;--dim:#bcae97;--gold:#e6b85f;--wine:#7a1220;--paper:#f3e8cf;--serif:'Trirong','Anuphan',serif;
    background:#08070a;color:var(--ink);font-family:'Anuphan',sans-serif;font-size:16px;line-height:1.7;overflow:hidden}
.cin *{box-sizing:border-box}
.cin h1,.cin h2,.cin h3,.cin p{margin:0;text-wrap:balance}
.cin h2{font-family:var(--serif);font-weight:700;font-size:clamp(26px,4.2vw,42px);line-height:1.3}
.cin a:focus-visible,.cin button:focus-visible{outline:3px solid var(--gold);outline-offset:4px}
.cin section{scroll-margin-top:64px}
.cin-in{width:min(100% - 32px,1180px);margin-inline:auto}

/* ── โรงหนัง ── */
.cin-hall{--edge:.08;--w:min(100vw,calc((100svh - 262px)*2.116),1400px);position:relative;isolation:isolate;overflow:hidden;
    background:radial-gradient(60% 55% at 50% 40%,#3a1a1b 0,#170c10 55%,#08070a 100%)}
.cin-hall::before,.cin-hall::after{content:"";position:absolute;z-index:-1;top:12%;width:220px;height:420px;background:linear-gradient(#f3cf86,#8a5a1e) 50% 30%/8px 54px no-repeat,radial-gradient(50% 42% at 50% 30%,rgba(240,176,92,.30),transparent 70%);transition:opacity 1.2s}
.cin-hall::before{left:-40px}.cin-hall::after{right:-40px}
.cin-stage{position:relative;width:max(var(--w),300px);max-width:100%;margin-inline:auto;padding-top:clamp(34px,5.4vw,66px)}
.cin-screen{position:relative;width:calc(100% - 200%*var(--edge));margin-inline:auto;aspect-ratio:16/9;container-type:inline-size;background:#000;overflow:hidden;box-shadow:0 0 0 6px #050406,0 0 90px 10px rgba(240,170,90,.26)}
.cin-screen>img,.cin-screen>video,.cin-screen iframe{position:absolute;inset:0;width:100%;height:100%;border:0;object-fit:cover}
.cin-screen>video{opacity:0;transition:opacity .9s}
.cin-screen>video.is-on{opacity:1}
.cin-bill{position:absolute;inset:0;display:flex;align-items:flex-end;justify-content:space-between;gap:16px;padding:clamp(14px,3.4vw,40px);background:linear-gradient(0deg,rgba(5,4,8,.88) 0,rgba(5,4,8,.42) 38%,transparent 68%)}
.cin-bill h1{font-family:var(--serif);font-weight:700;line-height:1.22;white-space:nowrap;font-size:clamp(30px,9.4cqw,104px);text-shadow:0 2px 24px rgba(0,0,0,.7)}
.cin-bill h1 span{display:block;font-size:.42em;color:var(--gold)}
.cin-play{display:inline-flex;align-items:center;gap:12px;flex:none;min-height:48px;padding:10px 22px 10px 12px;border-radius:99px;background:linear-gradient(180deg,#f8d98e,#d99f3c);color:#241203;font-weight:700;font-size:clamp(15px,1.6vw,19px);text-decoration:none;box-shadow:0 10px 34px rgba(0,0,0,.5);transition:transform .2s,filter .2s}
.cin-play:hover{transform:translateY(-2px);filter:brightness(1.07)}
.cin-play i{display:grid;place-items:center;width:34px;height:34px;border-radius:50%;background:#241203;color:#f8d98e;font-size:13px;padding-left:2px}

/* ม่าน: พับเข้าข้างแล้วค้างไว้เป็นขอบจอ */
.cin-cur{position:absolute;z-index:2;top:0;bottom:-10px;width:51%;pointer-events:none;
    background:linear-gradient(180deg,rgba(0,0,0,.5),transparent 24%,transparent 70%,rgba(0,0,0,.6)),
        repeating-linear-gradient(90deg,#3b0710 0,#8d1626 3.2%,#a31e30 4.6%,#6a0f1c 7%,#2f050c 9.6%,#3b0710 10%);
    transform:scaleX(calc(var(--edge)*1.98));animation:cin-open 2.6s .35s cubic-bezier(.65,.02,.2,1) backwards;box-shadow:0 0 40px rgba(0,0,0,.7)}
.cin-cur--l{left:0;transform-origin:0 0}.cin-cur--r{right:0;transform-origin:100% 0}
@keyframes cin-open{from{transform:scaleX(1)}}
.cin-val{position:absolute;z-index:3;inset:0 0 auto;left:50%;width:100vw;transform:translateX(-50%);height:clamp(40px,6.4vw,82px);pointer-events:none;filter:drop-shadow(0 8px 12px rgba(0,0,0,.6))}
.cin-val svg{display:block;width:100%;height:100%}

.cin-row{position:relative;z-index:4;display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:4px 22px;min-height:56px;padding:12px 16px 6px;text-align:center;text-wrap:balance;font-size:15px;color:var(--dim)}
.cin-row a,.cin-row button{display:inline-flex;align-items:center;gap:8px;min-height:44px;background:none;border:0;padding:0 4px;color:var(--gold);font:inherit;font-weight:600;text-decoration:underline;text-underline-offset:5px;cursor:pointer}

.cin-seats{position:relative;height:clamp(74px,12vw,128px);margin-top:4px}
.cin-seats svg{position:absolute;inset:0;width:100%;height:100%}
.cin-seats::before{content:"";position:absolute;inset:-70px 0 0;background:radial-gradient(48% 50% at 50% 50%,rgba(242,178,100,.24),transparent 100%);transition:opacity 1.2s}
.cin-hall.is-dark::before,.cin-hall.is-dark::after{opacity:0}
.cin-hall.is-dark .cin-seats::before{opacity:.45}

/* แผ่นนับถอยหลัง บังช่วงที่ YouTube กำลังโหลด */
.cin-lead{position:absolute;inset:0;z-index:1;display:grid;place-items:center;background:#cfc3a8;color:#17120c;transition:opacity .4s}
.cin-lead::before{content:"";position:absolute;inset:0;background:linear-gradient(#17120c,#17120c) 50% 0/2px 100% no-repeat,linear-gradient(#17120c,#17120c) 0 50%/100% 2px no-repeat}
.cin-lead b{position:relative;display:grid;place-items:center;height:62%;aspect-ratio:1;border-radius:50%;background:#cfc3a8;box-shadow:inset 0 0 0 3px #17120c,inset 0 0 0 12px #cfc3a8,inset 0 0 0 14px #17120c;font:800 clamp(56px,13vw,170px)/1 'Sora',sans-serif}
.cin-lead.is-off{opacity:0;pointer-events:none}

/* ── ฟิล์ม ── */
.cin-film{padding:clamp(44px,7vw,84px) 0 0}
.cin-strip{margin-top:24px;padding:26px 0;overflow-x:auto;overscroll-behavior-x:contain;scroll-snap-type:x proximity;scrollbar-color:#6b5532 #17110b;background:#17110b}
.cin-reel{position:relative;display:flex;gap:10px;width:max-content;padding:0 max(16px,calc((100vw - 1180px)/2))}
.cin-reel::before,.cin-reel::after{content:"";position:absolute;left:0;right:0;height:11px;background:repeating-linear-gradient(90deg,transparent 0 9px,#4a3a24 9px 23px,transparent 23px 32px);border-radius:2px}
.cin-reel::before{top:-19px}.cin-reel::after{bottom:-19px}
.cin-cell{display:flex;flex-direction:column;justify-content:flex-start;flex:none;width:clamp(212px,23vw,272px);scroll-snap-align:center;padding:0;border:0;background:none;color:inherit;font:inherit;text-align:left;cursor:pointer}
.cin-cell span{position:relative;display:block;aspect-ratio:16/9;overflow:hidden;background:#000}
.cin-cell img{width:100%;height:100%;object-fit:cover;filter:sepia(.28) brightness(.82);transition:filter .3s,transform .5s}
.cin-cell:hover img,.cin-cell:focus-visible img,.cin-cell[aria-current=true] img{filter:none;transform:scale(1.05)}
.cin-cell[aria-current=true] span{box-shadow:0 0 0 3px var(--gold)}
.cin-cell time{position:absolute;left:8px;bottom:8px;padding:1px 8px;background:rgba(0,0,0,.76);font:600 14px/1.6 'Sora',sans-serif;color:var(--gold)}
.cin-cell strong{display:block;padding:10px 4px 2px;font-weight:600;font-size:16px;line-height:1.5}

/* ── เรื่องย่อ: จอกว้าง + ซับไตเติล ── */
.cin-story{display:grid;gap:clamp(44px,7vw,92px);padding:clamp(56px,9vw,120px) 0}
.cin-take{display:grid;gap:clamp(18px,3.4vw,48px);align-items:center}
.cin-scope{position:relative;margin:0;overflow:hidden;background:#000}
.cin-scope img{display:block;width:100%;aspect-ratio:2.39;object-fit:cover}
.cin-scope figcaption{position:absolute;inset:auto 0 0;padding:44px 16px clamp(10px,2vw,20px);text-align:center;font-weight:600;font-size:clamp(16px,2vw,22px);line-height:1.5;color:#fff3c4;text-shadow:0 0 3px #000,0 1px 5px #000;background:linear-gradient(0deg,rgba(0,0,0,.72),transparent)}
.cin-take p{margin-top:14px;font-size:clamp(16px,1.5vw,18px);line-height:1.85;color:#d9cdb6;max-width:60ch;text-wrap:pretty}

/* ── โปสเตอร์ห้าเสาหลัก ── */
.cin-wall{padding:clamp(48px,7vw,88px) 0;background:linear-gradient(180deg,#3d0a13,#22060c)}
.cin-wall>div>p{margin-top:8px;color:#e4cfc0;max-width:60ch}
.cin-posters{display:grid;grid-template-columns:repeat(2,1fr);gap:clamp(12px,1.8vw,22px);margin:30px 0 0;padding:0;list-style:none}
.cin-posters li{display:flex;flex-direction:column;background:#fdf3e2;color:#1d1a2b;border:5px solid #17110b;box-shadow:0 0 0 2px #a97f38,0 18px 34px rgba(0,0,0,.42)}
.cin-posters img{width:100%;aspect-ratio:4/3;object-fit:cover}
.cin-posters div{padding:4px 16px 20px}
.cin-posters h3{font-family:var(--serif);font-weight:700;font-size:clamp(18px,1.7vw,21px);line-height:1.4}
.cin-posters p{margin-top:6px;font-size:15px;line-height:1.65;color:#4b4557;text-wrap:pretty}
.cin-posters li:last-child:nth-child(odd){grid-column:1/-1}

/* ── ป้ายไฟหน้าโรง ── */
.cin-sign{padding:clamp(56px,8vw,100px) 0}
.cin-board{padding:18px;border-radius:10px;background:radial-gradient(circle,#ffe9ad 0 3px,#e09a2c 3.6px 4.4px,transparent 5px) 0 0/18px 18px round,#4d0d18;box-shadow:0 0 70px rgba(240,170,80,.22)}
.cin-board>div{padding:clamp(18px,3vw,34px);background:linear-gradient(180deg,#fffaf0,#f1e6cb);box-shadow:inset 0 0 40px rgba(224,154,44,.28);color:#141018}
.cin-board h2{font-size:clamp(21px,2.6vw,30px);text-align:center}
.cin-board dl{display:grid;grid-template-columns:repeat(2,1fr);gap:22px 12px;margin:20px 0 0;text-align:center}
.cin-board dl div{display:flex;flex-direction:column-reverse;justify-content:flex-end}
.cin-board dd{margin:0;font:800 clamp(34px,6vw,66px)/1.1 'Sora',sans-serif;letter-spacing:-.02em;font-variant-numeric:tabular-nums}
.cin-board dt{font-weight:600;font-size:16px;line-height:1.45}

/* ── เครดิตท้ายเรื่อง ── */
.cin-cred{padding:clamp(20px,4vw,40px) 0 clamp(56px,8vw,100px);text-align:center}
.cin-cast{display:grid;grid-template-columns:repeat(2,minmax(0,290px));justify-content:center;gap:clamp(16px,5vw,72px);margin:34px 0 44px}
.cin-cast img{width:100%;aspect-ratio:4/5;object-fit:cover;-webkit-mask-image:linear-gradient(#000 74%,transparent);mask-image:linear-gradient(#000 74%,transparent)}
.cin-cast span{display:block;color:var(--dim);font-size:15px;line-height:1.5}
.cin-cast h3{font-family:var(--serif);font-weight:700;font-size:clamp(19px,2.6vw,27px);line-height:1.4}
.cin-cast p{margin-top:8px;font-size:15px;color:#d9cdb6}
.cin-roll{display:grid;gap:10px;margin:0 auto;max-width:760px}
.cin-roll div{display:grid;grid-template-columns:1fr 1.35fr;gap:20px}
.cin-roll dt{text-align:right;color:var(--dim)}
.cin-roll dd{margin:0;text-align:left;font-weight:600}

/* ── ตั๋ว ── */
.cin-box{padding:clamp(52px,8vw,96px) 0;background:linear-gradient(180deg,#22060c,#4a0c17);text-align:center}
.cin-tix{display:grid;gap:18px;margin:30px 0 32px}
.cin-tix a{display:flex;align-items:stretch;min-height:128px;color:#2b0b10;text-decoration:none;text-align:left;filter:drop-shadow(0 12px 18px rgba(0,0,0,.4));transition:transform .25s}
.cin-tix a:hover{transform:translateY(-5px) rotate(-.6deg)}
.cin-tix em,.cin-tix span{background:var(--paper);-webkit-mask:var(--m);mask:var(--m)}
.cin-tix em{--m:radial-gradient(circle 11px at 100% 0,transparent 97%,#000) 0 0/100% 51% no-repeat,radial-gradient(circle 11px at 100% 100%,transparent 97%,#000) 0 100%/100% 51% no-repeat;
    display:grid;place-items:center;flex:none;width:92px;font:700 18px/1.2 var(--serif);font-style:normal;color:var(--paper);background:var(--wine);white-space:nowrap;border-right:2px dashed rgba(243,232,207,.6)}
.cin-tix span{--m:radial-gradient(circle 11px at 0 0,transparent 97%,#000) 0 0/100% 51% no-repeat,radial-gradient(circle 11px at 0 100%,transparent 97%,#000) 0 100%/100% 51% no-repeat;
    flex:1;display:flex;flex-direction:column;justify-content:center;padding:18px 22px}
.cin-tix b{font-family:var(--serif);font-size:25px;line-height:1.35}
.cin-tix small{font-size:15px;line-height:1.5;color:#5d3b36}
.cin-note{margin-top:26px!important;font-size:14px;color:#cdb3a6}

@media(min-width:700px){
    .cin-posters{grid-template-columns:repeat(5,1fr)}
    .cin-posters li:last-child:nth-child(odd){grid-column:auto}
    .cin-board dl{grid-template-columns:repeat(4,1fr)}
    .cin-tix{grid-template-columns:repeat(3,1fr)}
}
@media(min-width:700px) and (max-width:1020px){
    .cin-posters{grid-template-columns:repeat(6,1fr)}
    .cin-posters li{grid-column:span 2}
    .cin-posters li:nth-child(n+4),.cin-posters li:last-child:nth-child(odd){grid-column:span 3}
    .cin-tix{grid-template-columns:1fr}
}
@media(min-width:960px){
    .cin-take{grid-template-columns:7fr 5fr}
    .cin-take:nth-child(even){grid-template-columns:5fr 7fr}
    .cin-take:nth-child(even) .cin-scope{order:2}
}
@media(max-width:640px){
    .cin-hall{--edge:.045;--w:100vw}
    .cin-bill{flex-direction:column;align-items:flex-start;justify-content:flex-end;gap:8px}
    .cin-play{padding:6px 18px 6px 8px}
}
@media(prefers-reduced-motion:reduce){
    .cin-cur{animation:none}
    .cin *{transition:none!important}
}
</style>
@endpush

@section('content')
<x-theme-v4.public-header active="about" />

<main class="cin"
      x-data="{
          at: null, src: '', loaded: false, count: 3, timer: null,
          play(second) {
              const again = this.at !== null;
              this.at = second; this.loaded = false; this.count = 3;
              this.src = @js('https://www.youtube-nocookie.com/embed/'.$film['id'].'?autoplay=1&rel=0&playsinline=1&start=') + second;
              this.$refs.preview.pause();
              clearInterval(this.timer);
              this.timer = setInterval(() => { this.count > 1 ? this.count-- : this.lift(); }, 900);
              if (again || second > 0) { this.$refs.hall.scrollIntoView({ block: 'start', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }); }
          },
          lift() { clearInterval(this.timer); this.loaded = true; },
          stop() { clearInterval(this.timer); this.at = null; this.src = ''; setTimeout(() => this.$refs.play.focus({ preventScroll: true }), 80); },
          preview() {
              if (matchMedia('(prefers-reduced-motion: reduce)').matches || (navigator.connection && navigator.connection.saveData)) { return; }
              setTimeout(() => { if (this.at === null) { const v = this.$refs.preview; v.src = v.dataset.src; v.play().then(() => v.classList.add('is-on')).catch(() => {}); } }, 3200);
          },
      }"
      x-init="preview()">

    {{-- ════════ โรงหนัง ════════ --}}
    <section class="cin-hall" x-ref="hall" :class="at !== null && 'is-dark'" aria-label="โรงหนังไทยพร้อม">
        <div class="cin-stage">
            <div class="cin-val" aria-hidden="true">
                <svg preserveAspectRatio="none" viewBox="0 0 1200 80">
                    <defs>
                        <linearGradient id="cin-v" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#2c050b"/><stop offset=".55" stop-color="#8d1626"/><stop offset="1" stop-color="#5c0d18"/></linearGradient>
                        <pattern id="cin-p" width="150" height="80" patternUnits="userSpaceOnUse">
                            <path d="M0 0H150V44Q75 96 0 44Z" fill="url(#cin-v)"/>
                            <path d="M22 0Q34 40 58 66M128 0Q116 40 92 66M75 0V70" stroke="#3b0710" stroke-width="5" fill="none" opacity=".55"/>
                            <path d="M0 44Q75 96 150 44" stroke="#e6b85f" stroke-width="5" fill="none"/>
                        </pattern>
                    </defs>
                    <rect width="1200" height="77" fill="url(#cin-p)"/>
                </svg>
            </div>
            <i class="cin-cur cin-cur--l" aria-hidden="true"></i>
            <i class="cin-cur cin-cur--r" aria-hidden="true"></i>

            <div class="cin-screen" data-tour="site.about.screen">
                <img src="{{ $img('screen.webp') }}" width="1280" height="720" alt="แม่ ยาย และหลาน เดินจูงมือกันกลับบ้านกลางทุ่งนายามเช้า" fetchpriority="high">
                <video x-ref="preview" data-src="{{ $img('preview.mp4') }}" muted playsinline preload="none" aria-hidden="true" tabindex="-1" @ended="$el.classList.remove('is-on')"></video>

                <div class="cin-bill" x-show="at === null">
                    <h1><span>ไทยพร้อม</span>เราคือใคร</h1>
                    <a class="cin-play" x-ref="play" href="{{ $watchUrl }}" target="_blank" rel="noopener" @click.prevent="play(0)">
                        <i class="fas fa-play" aria-hidden="true"></i> ฉายหนัง {{ $clock($film['seconds']) }} นาที
                    </a>
                </div>

                <template x-if="src">
                    <div>
                        <iframe :src="src" title="หนัง ไทยพร้อม เราคือใคร" allow="autoplay; encrypted-media; fullscreen; picture-in-picture" allowfullscreen
                                referrerpolicy="strict-origin-when-cross-origin" @load="setTimeout(() => lift(), 500)"></iframe>
                        <div class="cin-lead" :class="loaded && 'is-off'" aria-hidden="true"><b x-text="count"></b></div>
                    </div>
                </template>
            </div>
        </div>

        <div class="cin-row">
            <span x-show="at === null">หนังสั้นเล่าว่าใครอยู่เบื้องหลังไทยพร้อม และเราทำไปเพื่ออะไร</span>
            <button type="button" x-show="at !== null" x-cloak @click="stop()"><i class="fas fa-lightbulb" aria-hidden="true"></i> หยุดฉายและเปิดไฟ</button>
            <a x-show="at !== null" x-cloak href="{{ $watchUrl }}" target="_blank" rel="noopener">เปิดดูใน YouTube</a>
        </div>

        <div class="cin-seats" aria-hidden="true">
            <svg>
                <defs>
                    <pattern id="cin-s1" width="74" height="90" patternUnits="userSpaceOnUse"><path d="M5 90V26Q5 8 23 8H51Q69 8 69 26V90Z" fill="#3a0c14"/><path d="M8 26Q8 10 23 10H51Q66 10 66 26" stroke="#c98a4a" stroke-opacity=".55" stroke-width="2" fill="none"/></pattern>
                    <pattern id="cin-s2" width="104" height="120" x="-30" y="42" patternUnits="userSpaceOnUse"><path d="M6 120V30Q6 6 30 6H74Q98 6 98 30V120Z" fill="#14070b"/><path d="M9 30Q9 8 30 8H74Q95 8 95 30" stroke="#a8652f" stroke-opacity=".4" stroke-width="2" fill="none"/></pattern>
                </defs>
                <rect width="100%" height="90" fill="url(#cin-s1)"/>
                <rect y="42" width="100%" height="100" fill="url(#cin-s2)"/>
            </svg>
        </div>
    </section>

    {{-- ════════ เลือกฉาก ════════ --}}
    <section class="cin-film" data-tour="site.about.scenes">
        <div class="cin-in"><h2>เลือกดูเฉพาะฉากก็ได้</h2></div>
        <div class="cin-strip">
            <div class="cin-reel">
                @foreach($scenes as $i => [$second, $name])
                    <button type="button" class="cin-cell" @click="play({{ $second }})" :aria-current="at === {{ $second }} ? 'true' : 'false'">
                        <span>
                            <img src="{{ $img('scene-'.($i + 1).'.webp') }}" width="480" height="270" alt="" loading="lazy" decoding="async">
                            <time>{{ $clock($second) }}</time>
                        </span>
                        <strong>{{ $name }}</strong>
                    </button>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ════════ เรื่องย่อ ════════ --}}
    <section class="cin-in cin-story">
        <div class="cin-take">
            <figure class="cin-scope">
                <img src="{{ $img('scope-door.webp') }}" width="1280" height="536" alt="ประตูบ้านไม้เปิดออกเห็นทุ่งนายามเช้า" loading="lazy" decoding="async">
                <figcaption>แล้วถ้างาน... กลับมาอยู่ที่บ้านเราได้ล่ะ</figcaption>
            </figure>
            <div>
                <h2>เริ่มจากคำถามเดียว</h2>
                <p>โปรแกรมเมอร์ไทยกลุ่มหนึ่งเห็นคนต้องทิ้งบ้านเกิดไปหางานในเมืองใหญ่ จึงน้อมนำหลักปรัชญาของเศรษฐกิจพอเพียงมาเป็นแนวทาง แล้วลงมือสร้างแพลตฟอร์มของคนไทยที่เริ่มจากชุมชน</p>
            </div>
        </div>
        <div class="cin-take">
            <figure class="cin-scope">
                <img src="{{ $img('scope-home.webp') }}" width="1280" height="536" alt="ไรเดอร์ไทยพร้อมนั่งกินข้าวเย็นกับแม่ที่บ้าน" loading="lazy" decoding="async">
                <figcaption>แล้วกลับมากินข้าวเย็นกับแม่</figcaption>
            </figure>
            <div>
                <h2>เป้าหมายไม่ใช่แค่ยอดขาย</h2>
                <p>เราอยากเห็นไรเดอร์ได้วิ่งงานในอำเภอบ้านเกิด และอยากให้เงินหนึ่งบาทหมุนจากร้านค้า ถึงไรเดอร์ ถึงเกษตรกร แล้วยังอยู่ในชุมชน</p>
            </div>
        </div>
    </section>

    {{-- ════════ ห้าเสาหลัก ════════ --}}
    <section class="cin-wall" id="services">
        <div class="cin-in">
            <h2>ห้าเสาหลักของเรา</h2>
            <p>ทั้งห้าเรื่องทำงานต่อกันในแพลตฟอร์มเดียว ใช้บัญชีเดียว</p>
            <ul class="cin-posters" data-tour="site.about.services">
                @foreach($pillars as [$art, $name, $text])
                    <li>
                        <img src="{{ asset('images/art/'.$art.'.webp') }}" width="900" height="676" alt="" loading="lazy" decoding="async">
                        <div><h3>{{ $name }}</h3><p>{{ $text }}</p></div>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    {{-- ════════ ตัวเลขจริง ════════ --}}
    <section class="cin-in cin-sign">
        <div class="cin-board"><div>
            <h2>ไทยพร้อมวันนี้</h2>
            <dl>
                @foreach($board as [$key, $label])
                    <div><dt>{{ $label }}</dt><dd>{{ number_format($stats[$key] ?? 0) }}</dd></div>
                @endforeach
            </dl>
        </div></div>
    </section>

    {{-- ════════ เครดิต ════════ --}}
    <section class="cin-in cin-cred">
        <h2>คนที่อยู่เบื้องหลัง</h2>
        <div class="cin-cast">
            <div>
                <img src="{{ $img('president.webp') }}" width="480" height="600" alt="บุญณราช อุปเสน" loading="lazy" decoding="async">
                <span>ประธานบริษัท</span>
                <h3>บุญณราช อุปเสน</h3>
                <p>เรียนเขียนโปรแกรมด้วยตัวเอง จนเป็นอาจารย์สอนคอมพิวเตอร์และผู้ก่อตั้งบริษัท</p>
            </div>
            <div>
                <img src="{{ $img('ceo.webp') }}" width="480" height="600" alt="ดร.วิรุฬห์ ชลหาญ" loading="lazy" decoding="async">
                <span>ประธานเจ้าหน้าที่บริหาร (CEO)</span>
                <h3>ดร.วิรุฬห์ ชลหาญ</h3>
                <p>ผู้ร่วมนำทัพไทยพร้อม</p>
            </div>
        </div>
        <dl class="cin-roll">
            <div><dt>บริษัทผู้พัฒนา</dt><dd>XMAN ENTERPRISE</dd></div>
            <div><dt>ก่อตั้งเมื่อ</dt><dd>27 มกราคม 2563</dd></div>
            <div><dt>แนวทาง</dt><dd>หลักปรัชญาของเศรษฐกิจพอเพียง</dd></div>
            <div><dt>นักแสดงนำ</dt><dd>ร้านค้า ไรเดอร์ เกษตรกร และสมาชิกทุกคน</dd></div>
        </dl>
    </section>

    {{-- ════════ ตั๋ว ════════ --}}
    <section class="cin-box">
        <div class="cin-in">
            <h2>เรื่องต่อไป คุณอยากเป็นใคร</h2>
            <div class="cin-tix" data-tour="site.about.start">
                @foreach($tickets as [$href, $seat, $name, $text])
                    <a href="{{ $href }}"><em>{{ $seat }}</em><span><b>{{ $name }}</b><small>{{ $text }}</small></span></a>
                @endforeach
            </div>
            @auth
                <a class="cin-play" href="{{ $to('user.dashboard', '/') }}"><i class="fas fa-arrow-right" aria-hidden="true"></i> ไปที่แดชบอร์ด</a>
            @else
                <a class="cin-play" href="{{ $to('register', '/register') }}"><i class="fas fa-user-plus" aria-hidden="true"></i> สมัครสมาชิกฟรี</a>
            @endauth
            <p class="cin-note">ภาพในหน้านี้มาจากหนัง ไทยพร้อม เราคือใคร บางภาพเป็นภาพประกอบบรรยากาศ</p>
        </div>
    </section>
</main>

<x-theme-v4.public-footer />
@endsection
