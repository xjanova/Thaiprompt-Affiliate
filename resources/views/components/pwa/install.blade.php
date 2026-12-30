{{--
 | 📲 แถบชวนติดตั้งแอป — วางก่อน </body>
 |
 | <x-pwa.install />                   แอปสมาชิก
 | <x-pwa.install app="admin" />       แอปหลังบ้าน
 | <x-pwa.install :bottom="92" />      ยกพ้นแถบเมนูล่างบนมือถือ (px)
 |
 | พฤติกรรม:
 | - Android/คอม (Chrome, Edge, Samsung): รอ event beforeinstallprompt แล้วโชว์ปุ่ม "ติดตั้ง" → เปิดหน้าต่างติดตั้งของเบราว์เซอร์
 | - iPhone/iPad Safari: ไม่มีปุ่มติดตั้งให้เรียก → โชว์วิธี "แชร์ → เพิ่มไปยังหน้าจอโฮม"
 | - เปิดเป็นแอปอยู่แล้ว / อยู่ในเบราว์เซอร์ของ LINE, Facebook, IG, TikTok (ติดตั้งไม่ได้) → ไม่โชว์
 | - กดปิด → ไม่ถามอีก 14 วัน (localStorage tp_pwa_dismissed_at)
 | - ปุ่มไหนก็ได้ที่มี data-pwa-install จะเรียกติดตั้ง/โชว์วิธีได้ หรือเรียก window.tpPwaInstall()
 |
 | สไตล์อยู่ใน public/theme-nova/pwa-install.css (ไฟล์แยก เพราะใช้ข้ามหลายธีมที่โหลด CSS ต่างกัน
 | และ public/build ถูก commit ไว้ — ใช้คลาส Tailwind ใหม่ต้อง build ทั้งชุด)
 --}}
@props(['app' => 'member', 'bottom' => 16])
@php
    $pwaSite = \App\Models\SiteSetting::getSetting();
    $pwaName = $pwaSite->app_name ?: ($pwaSite->site_name ?: config('app.brand_name', 'Thai Prompt'));
    $pwaTitle = $app === 'admin' ? 'ติดตั้งแอปหลังบ้าน' : 'ติดตั้งแอป '.$pwaName;
    $pwaCssVer = is_file(public_path('theme-nova/pwa-install.css')) ? filemtime(public_path('theme-nova/pwa-install.css')) : 1;
@endphp
<link rel="stylesheet" href="{{ asset('theme-nova/pwa-install.css') }}?v={{ $pwaCssVer }}">
<div id="tp-pwa-install" class="tp-pwa" role="dialog" aria-live="polite" aria-label="{{ $pwaTitle }}"
     data-mode="prompt" data-bottom="{{ (int) $bottom }}" hidden>
    <img class="tp-pwa__icon" src="{{ asset('images/brand/maskable-192.png') }}" alt="" width="48" height="48">
    <div class="tp-pwa__body">
        <p class="tp-pwa__title">{{ $pwaTitle }}</p>
        <p class="tp-pwa__text tp-pwa__text--prompt">เปิดได้จากหน้าจอหลัก เต็มจอเหมือนแอป ไม่ต้องพิมพ์ที่อยู่เว็บ</p>
        <p class="tp-pwa__text tp-pwa__text--ios">
            แตะปุ่ม <span class="tp-pwa__share" aria-label="แชร์"><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M12 2l4 4h-3v9h-2V6H8l4-4zm-7 9h3v2H7v7h10v-7h-1v-2h3v11H5V11z"/></svg></span>
            ด้านล่างของ Safari แล้วเลือก <b>“เพิ่มไปยังหน้าจอโฮม”</b>
        </p>
    </div>
    <div class="tp-pwa__actions">
        <button type="button" class="tp-pwa__go" data-pwa-go>ติดตั้ง</button>
        <button type="button" class="tp-pwa__close" data-pwa-close aria-label="ไว้ทีหลัง">ไว้ทีหลัง</button>
    </div>
</div>
<script>
    (function () {
        // กันวางซ้ำ (layout + หน้าใส่เอง)
        if (window.__tpPwaInstall) { return; }
        window.__tpPwaInstall = true;

        var el = document.getElementById('tp-pwa-install');
        if (!el) { return; }

        var KEY = 'tp_pwa_dismissed_at';
        var QUIET_DAYS = 14;
        var ua = navigator.userAgent || '';
        var standalone = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone === true;
        // เบราว์เซอร์ในแอป LINE/Facebook/IG/TikTok ติดตั้งไม่ได้ — อย่ากวน
        var inAppBrowser = /Line\/|FBAN|FBAV|Instagram|TikTok|musical_ly/i.test(ua);
        var isIos = /iphone|ipad|ipod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        var isIosSafari = isIos && /Safari/i.test(ua) && !/CriOS|FxiOS|EdgiOS|OPiOS/i.test(ua);
        var deferred = null;

        el.style.setProperty('--tp-pwa-bottom', (parseInt(el.getAttribute('data-bottom'), 10) || 16) + 'px');

        function quiet() {
            try { return Date.now() - (parseInt(localStorage.getItem(KEY), 10) || 0) < QUIET_DAYS * 864e5; } catch (e) { return false; }
        }
        function remember() {
            try { localStorage.setItem(KEY, String(Date.now())); } catch (e) {}
        }
        // ปุ่มลอยน้อง Eve อยู่มุมเดียวกัน — ยกขึ้นเหนือแถบระหว่างที่แถบโชว์ ไม่งั้นบังปุ่ม "ติดตั้ง"
        function liftEve() {
            var eve = document.querySelector('.eve-w');
            var lift = 0;
            if (eve && !el.hidden) {
                lift = (parseFloat(getComputedStyle(el).bottom) || 0) + el.offsetHeight + 12 - (parseFloat(getComputedStyle(eve).bottom) || 0);
            }
            document.documentElement.style.setProperty('--tp-pwa-lift', Math.max(0, Math.round(lift)) + 'px');
        }
        function show(mode) {
            el.setAttribute('data-mode', mode);
            el.hidden = false;
            liftEve();
            window.requestAnimationFrame(function () { el.classList.add('is-in'); });
        }
        function hide(rememberIt) {
            el.classList.remove('is-in');
            window.setTimeout(function () { el.hidden = true; liftEve(); }, 250);
            if (rememberIt) { remember(); }
        }
        function install() {
            if (deferred) {
                var ev = deferred;
                deferred = null; // ใช้ได้ครั้งเดียว — กันกดรัว
                ev.prompt();
                ev.userChoice.then(function (r) { hide(r && r.outcome !== 'accepted'); }).catch(function () { hide(false); });
                return;
            }
            if (isIos) { show('ios'); }
        }

        window.tpPwaInstall = install;
        window.addEventListener('resize', liftEve);

        window.addEventListener('beforeinstallprompt', function (e) {
            e.preventDefault();
            deferred = e;
            document.documentElement.classList.add('tp-pwa-can-install');
            if (!standalone && !inAppBrowser && !quiet()) { show('prompt'); }
        });
        window.addEventListener('appinstalled', function () {
            deferred = null;
            document.documentElement.classList.remove('tp-pwa-can-install');
            hide(true);
        });

        el.querySelector('[data-pwa-go]').addEventListener('click', install);
        el.querySelector('[data-pwa-close]').addEventListener('click', function () { hide(true); });
        document.addEventListener('click', function (e) {
            var t = e.target && e.target.closest ? e.target.closest('[data-pwa-install]') : null;
            if (t) { e.preventDefault(); install(); }
        });

        // iPhone Safari ไม่มี event ให้รอ → บอกวิธีหลังเปิดหน้า 4 วินาที
        if (isIosSafari && !standalone && !quiet()) {
            window.setTimeout(function () { if (el.hidden) { show('ios'); } }, 4000);
        }
    })();
</script>
