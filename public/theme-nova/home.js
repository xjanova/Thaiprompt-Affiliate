/*
 * หน้าแรกไทยพร้อม — แบนเนอร์เลื่อน · คลิปในแบนเนอร์ · ปุ่มเลื่อนแถวสินค้า · ร้านและของใกล้บ้าน
 * ไม่มีสคริปต์นี้หน้าก็ยังใช้ได้ครบ: แบนเนอร์/แถวสินค้าเลื่อนด้วยนิ้ว ภาพนิ่งแสดงแทนคลิป
 */
(function () {
    'use strict';
    var root = document.querySelector('.hm-page');
    if (!root) return;

    var reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var smooth = reduced ? 'auto' : 'smooth';

    /* ---------- แบนเนอร์เลื่อน ---------- */
    root.querySelectorAll('[data-hm-car]').forEach(function (car) {
        var track = car.querySelector('[data-hm-track]');
        var slides = car.querySelectorAll('[data-hm-slide]');
        var dots = car.querySelectorAll('[data-hm-dot]');
        var pauseBtn = car.querySelector('[data-hm-pause]');
        if (!track || slides.length < 2) return;

        var index = 0;
        var playing = !reduced;   // เลื่อนเองจนกว่าผู้ใช้จะแตะ — แตะแล้วไม่แย่งเลื่อนอีก
        var visible = false;
        var hover = false;
        var ticking = false;

        function paint() {
            ticking = false;
            var next = Math.round(track.scrollLeft / Math.max(1, track.clientWidth));
            next = Math.max(0, Math.min(slides.length - 1, next));
            if (next === index) return;
            index = next;
            dots.forEach(function (d, i) {
                if (i === index) d.setAttribute('aria-current', 'true'); else d.removeAttribute('aria-current');
            });
        }
        function go(i) {
            track.scrollTo({ left: ((i + slides.length) % slides.length) * track.clientWidth, behavior: smooth });
        }
        function setPlaying(on) {
            playing = on;
            if (!pauseBtn) return;
            pauseBtn.setAttribute('aria-label', on ? 'หยุดเลื่อนแบนเนอร์' : 'เลื่อนแบนเนอร์อัตโนมัติ');
            pauseBtn.querySelector('i').className = 'fas ' + (on ? 'fa-pause' : 'fa-play');
        }

        track.addEventListener('scroll', function () {
            if (!ticking) { ticking = true; requestAnimationFrame(paint); }
        }, { passive: true });
        track.addEventListener('pointerdown', function () { setPlaying(false); }, { passive: true });
        track.addEventListener('wheel', function (e) { if (Math.abs(e.deltaX) > Math.abs(e.deltaY)) setPlaying(false); }, { passive: true });
        dots.forEach(function (d) {
            d.addEventListener('click', function () { setPlaying(false); go(Number(d.getAttribute('data-hm-dot'))); });
        });
        car.querySelector('[data-hm-prev]').addEventListener('click', function () { setPlaying(false); go(index - 1); });
        car.querySelector('[data-hm-next]').addEventListener('click', function () { setPlaying(false); go(index + 1); });
        car.addEventListener('mouseenter', function () { hover = true; });
        car.addEventListener('mouseleave', function () { hover = false; });
        if (pauseBtn) {
            pauseBtn.hidden = false;
            pauseBtn.addEventListener('click', function () { setPlaying(!playing); });
            setPlaying(playing);
        }
        // หมุนจอ/ย่อหน้าต่าง: ให้ค้างอยู่ใบเดิม ไม่ค้างครึ่งใบ
        var lastWidth = track.clientWidth;
        window.addEventListener('resize', function () {
            if (track.clientWidth === lastWidth) return;
            lastWidth = track.clientWidth;
            track.scrollTo({ left: index * lastWidth, behavior: 'auto' });
        });
        if ('IntersectionObserver' in window) {
            new IntersectionObserver(function (es) { visible = es[0].isIntersecting; }, { threshold: 0.5 }).observe(car);
        }
        setInterval(function () {
            if (playing && visible && !hover && !document.hidden && !car.contains(document.activeElement)) go(index + 1);
        }, 7000);
    });

    /* ---------- ปุ่มเลื่อนแถวสินค้า (จอใหญ่) ---------- */
    root.querySelectorAll('[data-hm-rail]').forEach(function (rail) {
        var box = document.createElement('div');
        box.className = 'hm-railbox';
        rail.parentNode.insertBefore(box, rail);
        box.appendChild(rail);

        function arrow(dir, label, icon) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'hm-round';
            b.setAttribute(dir < 0 ? 'data-hm-rail-prev' : 'data-hm-rail-next', '');
            b.setAttribute('aria-label', label);
            b.innerHTML = '<i class="fas ' + icon + '" aria-hidden="true"></i>';
            b.disabled = true;
            b.addEventListener('click', function () { rail.scrollBy({ left: dir * rail.clientWidth * 0.85, behavior: smooth }); });
            box.appendChild(b);
            return b;
        }
        var prev = arrow(-1, 'ดูสินค้าก่อนหน้า', 'fa-chevron-left');
        var next = arrow(1, 'ดูสินค้าถัดไป', 'fa-chevron-right');
        var ticking = false;
        function paint() {
            ticking = false;
            prev.disabled = rail.scrollLeft < 8;
            next.disabled = rail.scrollLeft + rail.clientWidth > rail.scrollWidth - 8;
        }
        function queue() { if (!ticking) { ticking = true; requestAnimationFrame(paint); } }
        rail.addEventListener('scroll', queue, { passive: true });
        window.addEventListener('resize', queue);
        queue();
    });

    /* ---------- สินค้าแนะนำ ----------
       รู้ตำแหน่ง (หรือผู้ใช้ลบตำแหน่ง) = ขอแถวใหม่ที่คิดระยะแล้ว · พลาด = แถวเดิมยังอยู่
       นับ "เห็น" ครั้งเดียวต่อการเปิดหน้า และ "กด" เมื่อเข้าดูสินค้า ใช้ดูผลในหลังบ้านเท่านั้น */
    (function () {
        var rail = root.querySelector('[data-hm-picks]');
        if (!rail || !window.fetch || !window.URLSearchParams) return;
        var token = document.querySelector('meta[name="csrf-token"]');
        var seq = 0, last = '', counted = false;

        function tell(what, ids) {
            if (!ids.length) return;
            fetch(rail.getAttribute('data-seen'), {
                method: 'POST', keepalive: true, credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token ? token.content : '' },
                body: JSON.stringify({ what: what, ids: ids })
            }).catch(function () { /* สถิติหายได้ ไม่กระทบการซื้อ */ });
        }
        window.addEventListener('hm-place', function (e) {
            var q = e.detail ? new URLSearchParams({ lat: e.detail.lat, lng: e.detail.lng }).toString() : '';
            if (q === last) return;
            last = q;
            var my = ++seq;
            fetch(rail.getAttribute('data-hm-picks') + (q ? '?' + q : ''), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (r) {
                    if (my !== seq || !r.success || !r.html.trim()) return;
                    if (rail.scrollLeft > 8 || rail.contains(document.activeElement)) return;   // กำลังเลือกอยู่ ไม่สลับของใต้มือ
                    rail.innerHTML = r.html;
                    rail.dispatchEvent(new Event('scroll'));
                })
                .catch(function () { /* แถวเดิมยังใช้ได้ */ });
        });
        rail.addEventListener('click', function (e) {
            var link = e.target.closest('a'), item = e.target.closest('[data-hm-pick]');
            if (link && item) tell('clicks', [Number(item.getAttribute('data-hm-pick'))]);
        });
        if ('IntersectionObserver' in window) {
            var io = new IntersectionObserver(function (es) {
                if (counted || !es[0].isIntersecting) return;
                counted = true;
                io.disconnect();
                tell('views', Array.prototype.map.call(rail.querySelectorAll('[data-hm-pick]'), function (n) { return Number(n.getAttribute('data-hm-pick')); }));
            }, { threshold: 0.4 });
            io.observe(rail);
        }
    })();

    /* ---------- ใกล้บ้านคุณ ----------
       ตำแหน่งเก็บในเครื่องนี้เท่านั้น (hm_place) ปัดเหลือ 4 ตำแหน่ง · ผู้ใช้กดลบได้
       ค่า "off" = ผู้ใช้กดลบแล้ว ห้ามหาตำแหน่งเองอีกแม้เบราว์เซอร์เคยอนุญาต */
    (function () {
        var box = root.querySelector('[data-hm-near]');
        var api = box && box.getAttribute('data-hm-near');
        if (!api || !window.fetch || !window.URLSearchParams) return;

        var KEY = 'hm_place';
        var HOUR = 3600000;
        function el(name) { return box.querySelector('[data-hm-' + name + ']'); }
        var where = el('place'), say = el('say'), more = el('more'), km = el('km'), form = el('place-form');
        var locateBtn = el('locate'), chooseBtn = el('choose'), province = el('province'), district = el('district');
        var shops = el('shops'), items = el('items'), itemsTitle = el('items-title'), all = el('near-all');
        var chips = box.querySelectorAll('[data-hm-radius]');
        var choices = box.getAttribute('data-choices').split(',').map(Number);
        var allHtml = items ? items.innerHTML : '';
        var allText = say.getAttribute('data-all');
        var act = el('act'), change = el('change');
        var allHref = all.getAttribute('href');
        var place = null, places = null, seq = 0;

        function read() {
            try { return JSON.parse(localStorage.getItem(KEY)); } catch (e) { return null; }
        }
        function write(v) {
            try { localStorage.setItem(KEY, JSON.stringify(v)); } catch (e) { /* โหมดส่วนตัว: ใช้ได้เฉพาะหน้านี้ */ }
        }
        function share() {
            // ช่องค้นหาด้านบนใช้ตำแหน่งเดียวกัน
            var known = place && place.lat != null;
            window.hmPlace = known ? { lat: place.lat, lng: place.lng, radius: place.radius } : null;
            window.dispatchEvent(new CustomEvent('hm-place', { detail: window.hmPlace }));
            all.href = known ? box.getAttribute('data-search') + '?' + new URLSearchParams(window.hmPlace) : allHref;
        }
        function fill(rail, html) {
            if (!rail) return;
            rail.innerHTML = html;
            rail.hidden = html.trim() === '';
            rail.scrollLeft = 0;
            rail.dispatchEvent(new Event('scroll'));   // ปุ่มเลื่อนซ้าย-ขวาคำนวณใหม่
        }
        function button(text, fn) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'hm-btn hm-btn--gold';
            b.textContent = text;
            b.addEventListener('click', fn);
            more.appendChild(b);
        }
        function paintPlace() {
            where.textContent = place ? (place.label || 'ตำแหน่งของคุณ') : 'คุณอยู่แถวไหน';
            km.hidden = change.hidden = !place;
            openAct(!place);
            chips.forEach(function (c) { c.setAttribute('aria-pressed', String(!!place && Number(c.getAttribute('data-hm-radius')) === place.radius)); });
        }
        function showAll() {
            fill(shops, '');
            fill(items, allHtml);
            if (itemsTitle) itemsTitle.hidden = true;
        }

        function result(d) {
            more.textContent = '';
            fill(shops, d.shops_html);
            if (d.listings > 0) {
                fill(items, d.listings_html);
                if (itemsTitle) { itemsTitle.hidden = false; itemsTitle.textContent = 'ของกินของสดในระยะ ' + d.radius_km + ' กม.'; }
            } else {
                fill(items, allHtml);
                if (itemsTitle) { itemsTitle.hidden = !allHtml.trim(); itemsTitle.textContent = 'ระหว่างนี้ ดูของจากทั้งตลาด'; }
            }

            if (d.shops > 0) {
                say.textContent = 'มีร้านเปิดอยู่ ' + d.shops + ' ร้าน ในระยะ ' + d.radius_km + ' กม. จากคุณ'
                    + (d.rider_max_km ? ' · ไรเดอร์ส่งได้ไกลสุด ' + d.rider_max_km + ' กม. จากร้าน ไกลกว่านั้นไปรับเองที่ร้านได้' : '');
            } else if (d.listings > 0) {
                say.textContent = 'ร้านในระยะ ' + d.radius_km + ' กม. ยังไม่เปิดตอนนี้ ดูเมนูและกดติดตามร้านไว้ก่อนได้';
            } else if (d.nearest_km) {
                say.textContent = 'ในระยะ ' + d.radius_km + ' กม. ยังไม่มีร้าน ร้านใกล้ที่สุดอยู่ห่าง ' + d.nearest_km + ' กม.';
                var wider = choices.filter(function (c) { return c >= d.nearest_km && c > d.radius_km; })[0];
                if (wider) button('ขยายเป็น ' + wider + ' กม.', function () { setRadius(wider); });
            } else {
                say.textContent = 'แถวนี้ยังไม่มีร้านในตลาดไทยพร้อม ขายของกินของสดอยู่ มาเปิดร้านแรกในพื้นที่ได้เลย';
                more.appendChild(el('tpl-open').content.cloneNode(true));
            }
        }

        function load() {
            var my = ++seq;
            var q = place.amp ? { amp: place.amp } : { lat: place.lat, lng: place.lng };
            q.radius = place.radius;
            var stop = window.AbortController ? new AbortController() : null;
            var timer = setTimeout(function () { if (stop) stop.abort(); }, 15000);
            more.textContent = '';
            say.textContent = 'กำลังหาร้านใกล้คุณ';
            box.setAttribute('aria-busy', 'true');
            paintPlace();
            fetch(api + '?' + new URLSearchParams(q), { headers: { Accept: 'application/json' }, signal: stop ? stop.signal : undefined })
                .then(function (r) { return r.json().catch(function () { return {}; }); })
                .then(function (r) {
                    if (my !== seq) return;
                    if (!r.success) throw new Error(r.code ? r.message : '');
                    place.lat = r.data.lat;
                    place.lng = r.data.lng;
                    place.label = r.data.place ? 'แถว ' + r.data.place : 'ตำแหน่งของคุณ';
                    write(place);
                    paintPlace();
                    share();
                    result(r.data);
                })
                .catch(function (e) {
                    if (my !== seq) return;
                    say.textContent = (e && e.name === 'Error' && e.message) || 'เชื่อมต่อไม่ได้ ตรวจอินเทอร์เน็ตแล้วลองใหม่';
                    button('ลองใหม่', load);
                })
                .finally(function () { clearTimeout(timer); if (my === seq) box.removeAttribute('aria-busy'); });
        }

        function use(p) {
            p.radius = (place && place.radius) || (read() || {}).radius || Number(box.getAttribute('data-radius'));
            if (choices.indexOf(p.radius) < 0) p.radius = Number(box.getAttribute('data-radius'));
            p.at = Date.now();
            place = p;
            openForm(false);
            load();
        }
        function setRadius(v) {
            if (!place) return;
            place.radius = v;
            load();
        }

        /* GPS — quiet = หาเองตอนเปิดหน้า ล้มเหลวแล้วไม่ต้องเตือน */
        function locate(quiet) {
            var label = locateBtn.querySelector('span');
            function done() { locateBtn.removeAttribute('aria-disabled'); label.textContent = 'ใช้ตำแหน่งของฉัน'; }
            function fail(text) {
                done();
                if (quiet) return;
                say.textContent = text;
                openAct(true);
                openForm(true);
            }
            if (locateBtn.getAttribute('aria-disabled')) return;
            if (!navigator.geolocation) { fail('เครื่องนี้หาตำแหน่งไม่ได้ เลือกจังหวัดและอำเภอเองได้เลย'); return; }
            locateBtn.setAttribute('aria-disabled', 'true');
            label.textContent = 'กำลังหาตำแหน่ง';
            navigator.geolocation.getCurrentPosition(function (pos) {
                done();
                if (quiet && place && place.amp) return;   // ระหว่างรอ ผู้ใช้เลือกอำเภอเองไปแล้ว
                use({ lat: +pos.coords.latitude.toFixed(4), lng: +pos.coords.longitude.toFixed(4) });
            }, function (err) {
                fail(err.code === 1
                    ? 'ยังไม่ได้อนุญาตให้ใช้ตำแหน่ง เลือกจังหวัดและอำเภอเองได้เลย'
                    : 'หาตำแหน่งไม่เจอ ลองเปิด GPS หรือเลือกจังหวัดและอำเภอเอง');
            }, { enableHighAccuracy: false, timeout: 12000, maximumAge: 5 * 60000 });
        }

        /* เลือกอำเภอเอง — รายชื่อโหลดเมื่อเปิดกล่องเท่านั้น */
        function options(select, first, rows) {
            select.textContent = '';
            [['', first]].concat(rows).forEach(function (r) { select.appendChild(new Option(r[1], r[0])); });
        }
        function fillDistricts(code) {
            var rows = places && places[province.value];
            options(district, rows ? 'เลือกอำเภอ / เขต' : 'เลือกจังหวัดก่อน', rows || []);
            district.disabled = !rows;
            if (code) district.value = code;
        }
        function openAct(on) {   // รู้ตำแหน่งแล้ว = พับปุ่มเก็บ เหลือ "เปลี่ยน"
            act.hidden = !on;
            change.setAttribute('aria-expanded', String(on));
        }
        function openForm(on) {
            form.hidden = !on;
            chooseBtn.setAttribute('aria-expanded', String(on));
            if (!on || places) return;
            fetch(box.getAttribute('data-places'), { headers: { Accept: 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (r) {
                    if (!r.success) throw new Error();
                    places = r.data;
                    options(province, 'เลือกจังหวัด', Object.keys(places).map(function (n) { return [n, n]; }));
                    if (!place || !place.amp) return;
                    Object.keys(places).some(function (n) {
                        if (!places[n].some(function (d) { return d[0] === place.amp; })) return false;
                        province.value = n;
                        fillDistricts(place.amp);
                        return true;
                    });
                })
                .catch(function () { options(province, 'โหลดรายชื่อไม่ได้ ปิดแล้วเปิดใหม่', []); });
        }

        locateBtn.addEventListener('click', function (e) { e.preventDefault(); locate(false); });
        locateBtn.addEventListener('keydown', function (e) { if (e.key === ' ') { e.preventDefault(); locate(false); } });
        chooseBtn.addEventListener('click', function () { openForm(form.hidden); });
        change.addEventListener('click', function () { openAct(act.hidden); if (act.hidden) openForm(false); });
        province.addEventListener('change', function () { fillDistricts(); });
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (district.value) { use({ amp: district.value }); change.focus({ preventScroll: true }); }
        });
        chips.forEach(function (c) { c.addEventListener('click', function () { setRadius(Number(c.getAttribute('data-hm-radius'))); }); });
        el('forget').addEventListener('click', function () {
            seq++;
            place = null;
            write('off');
            box.removeAttribute('aria-busy');
            more.textContent = '';
            say.textContent = allText;
            showAll();
            paintPlace();
            share();
            chooseBtn.focus({ preventScroll: true });
        });

        /* เปิดหน้า: ใช้ที่เคยเลือกไว้ (อำเภอ 30 วัน / GPS 12 ชม.) · เคยอนุญาตแล้ว = หาให้เองเงียบ ๆ */
        var saved = read();
        if (saved === 'off') return;
        if (saved && (saved.amp || saved.lat != null) && Date.now() - saved.at < (saved.amp ? 720 : 12) * HOUR) {
            place = saved;
            if (choices.indexOf(place.radius) < 0) place.radius = Number(box.getAttribute('data-radius'));
            load();
            if (saved.amp || Date.now() - saved.at < HOUR / 2) return;
        }
        if (navigator.permissions && navigator.permissions.query) {
            navigator.permissions.query({ name: 'geolocation' }).then(function (st) { if (st.state === 'granted') locate(true); }).catch(function () {});
        }
    })();

    /* ---------- คลิปในแบนเนอร์ ----------
       เล่นเฉพาะใบที่เห็นอยู่ โหลดไฟล์เมื่อจะเล่นจริง · ประหยัดเน็ต/เครื่องช้า/ปิดภาพเคลื่อนไหว = ภาพนิ่ง */
    var clips = root.querySelectorAll('video[data-hm-clip]');
    var net = navigator.connection || {};
    var weak = net.saveData || /(^|-)(2g|3g)$/.test(net.effectiveType || '') || (navigator.deviceMemory && navigator.deviceMemory <= 2);
    if (!clips.length || reduced || weak || !('IntersectionObserver' in window)) return;

    var seen = new Map();
    function sync() {
        // มือถือเล่นทีละคลิป จอใหญ่ได้พร้อมกัน 3 (แบนเนอร์ + ป้าย 2 ใบ)
        var room = window.matchMedia('(min-width: 1100px)').matches ? 3 : 1;
        clips.forEach(function (v) {   // เรียงตามหน้า: แบนเนอร์ได้สิทธิ์ก่อนป้าย
            var on = !document.hidden && room > 0 && (seen.get(v) || 0) >= 0.6;
            if (!on) { if (!v.paused) v.pause(); return; }
            room--;
            if (!v.src) {
                // โชว์คลิปเมื่อมีเฟรมของตัวเองจริงแล้วเท่านั้น ไม่งั้นบางเครื่องเห็นเฟรมค้างของคลิปก่อนหน้า
                var show = function () { v.classList.add('is-on'); };
                if (v.requestVideoFrameCallback) v.requestVideoFrameCallback(function () { v.requestVideoFrameCallback(show); });
                else v.addEventListener('timeupdate', show, { once: true });
                v.src = v.getAttribute('data-src');
            }
            if (v.paused) { var p = v.play(); if (p && p.catch) p.catch(function () { /* เล่นเองไม่ได้ = ภาพนิ่งยังอยู่ */ }); }
        });
    }
    function start() {
        var io = new IntersectionObserver(function (es) {
            es.forEach(function (e) { seen.set(e.target, e.intersectionRatio); });
            sync();
        }, { threshold: [0, 0.3, 0.6, 0.9] });
        clips.forEach(function (v) { io.observe(v); });
        document.addEventListener('visibilitychange', sync);
    }
    // รอหน้าโหลดเสร็จก่อน คลิปจะได้ไม่แย่งเน็ตกับรูปสินค้า
    function idle() { (window.requestIdleCallback || function (f) { return setTimeout(f, 600); })(start, { timeout: 2500 }); }
    if (document.readyState === 'complete') idle(); else window.addEventListener('load', idle, { once: true });
})();
