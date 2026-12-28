{{--
 | 🎓 เมนู "ห้องเรียนเศรษฐี" ตัวเด่นบนสุดของเมนูข้างทุกแผง (สมาชิก / ร้านค้า / ไรเดอร์ / ผู้ให้บริการ)
 | ข้อมูลมาจาก config/menus.php (รายการที่มี featured) — ห้ามเขียนชื่อหรือลิงก์ลงไฟล์นี้
 | ยังไม่เคยเข้าห้องเรียน = มีลูกศรขยับชี้ (App\Services\Classroom\ClassroomFirstVisit)
 | สไตล์อยู่ในไฟล์นี้ เพราะวางในเมนูหลายธีม และเมนูถูกวาดหลัง stack styles ไปแล้ว
 |
 | props: menu    array   รายการเมนูจาก MenuService
 |        active  bool    อยู่ในห้องเรียนตอนนี้ (ไม่ส่ง = ดูจาก route)
 |        expand  string  เงื่อนไข Alpine ที่เมนูกางอยู่ (เมนูที่ย่อเหลือไอคอนได้)
 --}}
@props(['menu', 'active' => null, 'expand' => null])
@php
    $cmOn = $active ?? request()->routeIs('user.classroom.*');
    $cmFirst = app(\App\Services\Classroom\ClassroomFirstVisit::class)->pending(auth()->user());
@endphp
@once
<style>
.cm-link{position:relative;isolation:isolate;display:flex;align-items:center;gap:11px;flex:none;min-height:66px;margin:2px 0 10px;padding:8px 12px 8px 9px;border-radius:18px;overflow:hidden;text-decoration:none!important;color:#fff6dc!important;background:radial-gradient(120% 160% at 0% 0%,#24407a 0%,#13244c 46%,#0a1430 100%);box-shadow:inset 0 0 0 1.5px rgba(245,210,127,.62),0 10px 24px -12px rgba(232,178,71,.75);transition:transform .25s ease,box-shadow .25s ease}
.cm-link:hover{transform:translateY(-1px);box-shadow:inset 0 0 0 1.5px #f5d27f,0 14px 30px -12px rgba(232,178,71,.95)}
.cm-link:focus-visible{outline:3px solid #f5d27f;outline-offset:2px}
.cm-link.is-on{background:radial-gradient(120% 160% at 0% 0%,#4a3a12 0%,#2a2210 45%,#0f1630 100%)}
.cm-link::after{content:"";position:absolute;z-index:-1;top:-40%;bottom:-40%;left:-45%;width:34%;transform:rotate(18deg);background:linear-gradient(90deg,transparent,rgba(255,240,200,.3),transparent);animation:cm-shine 5.5s ease-in-out infinite}
.cm-link img{width:50px;height:50px;flex:none;object-fit:contain;filter:drop-shadow(0 5px 8px rgba(0,0,0,.45))}
.cm-link__t{flex:1;min-width:0;line-height:1.25}
.cm-link__t b{display:block;font-size:15.5px;font-weight:800;color:#ffe3a0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.cm-link__t small{display:block;margin-top:2px;font-size:11.5px;color:#d5dcf0}
.cm-link__go{flex:none;display:grid;place-items:center;width:34px;height:34px;border-radius:50%;color:#1b1503;background:linear-gradient(180deg,#ffe9b0,#e5ac3d);animation:cm-point 1s ease-in-out infinite}
.cm-link__go svg{width:20px;height:20px;fill:none;stroke:currentColor;stroke-width:3;stroke-linecap:round;stroke-linejoin:round}
.cm-link.is-first{animation:cm-glow 1.6s ease-in-out infinite}
.cm-link.is-first .cm-link__t small{color:#ffe3a0;font-weight:700}
@keyframes cm-shine{0%,62%{left:-45%}100%{left:130%}}
@keyframes cm-point{0%,100%{transform:translateX(4px)}50%{transform:translateX(-5px)}}
@keyframes cm-glow{0%,100%{box-shadow:inset 0 0 0 1.5px rgba(245,210,127,.7),0 0 0 0 rgba(245,210,127,.5)}50%{box-shadow:inset 0 0 0 2px #ffe3a0,0 0 0 6px rgba(245,210,127,.14),0 0 24px rgba(245,210,127,.55)}}
@media (prefers-reduced-motion:reduce){.cm-link,.cm-link::after,.cm-link__go{animation:none!important;transition:none}}
</style>
@endonce
<a {{ $attributes->class(['cm-link', 'is-on' => $cmOn, 'is-first' => $cmFirst]) }} href="{{ $menu['url'] ?? '#' }}" data-tour="learn.nav.classroom" title="{{ $menu['label'] }}" @if($cmOn) aria-current="page" @endif>
    <img src="{{ asset($menu['image']) }}" alt="" width="50" height="50">
    <span class="cm-link__t" @if($expand) x-show="{{ $expand }}" @endif>
        <b>{{ $menu['label'] }}</b>
        <small>{{ $cmFirst ? 'เริ่มที่นี่ก่อน เรียนฟรี' : 'เรียนฟรี ลงมือทำได้จริง' }}</small>
    </span>
    @if($cmFirst)
        <span class="cm-link__go" aria-hidden="true" @if($expand) x-show="{{ $expand }}" @endif><svg viewBox="0 0 24 24"><path d="M20 12H5M11 5.5 4.5 12l6.5 6.5"/></svg></span>
    @endif
</a>
