/**
 * น้อง Eve — โหมดสอนการใช้งาน (สปอตไลต์ทีละขั้น แบบจับมือทำ)
 *
 * ข้อมูลบทสอนมาจากเซิร์ฟเวอร์ชุดเดียวกับแอป (resources/eve-tours/*.json ผ่าน EveTourCatalog)
 * หน้าเว็บฝังมาให้ใน window.__EVE_TOURS__ = { page, topics:[บทสอนเต็มของหน้านี้], index:[สารบัญทั้งระบบ] }
 * ไม่เรียก AI เลย — ทุกขั้นเป็นข้อความที่เขียนไว้ล่วงหน้า
 *
 * การทำงาน
 *  - หรี่ทั้งจอด้วยแผ่นทึบ 4 ด้านรอบ "ช่องสปอตไลต์" → กดนอกกรอบไม่ได้ (แผ่นทึบรับคลิกไว้เอง)
 *  - action=info   : ในกรอบก็กดไม่ได้ (มีแผ่นใสบังไว้) อ่านแล้วกด "ถัดไป"
 *  - action=input  : พิมพ์ในกรอบได้ · require=true ต้องกรอกก่อนถึงกด "ถัดไป" ได้
 *  - action=select : เลือกในกรอบได้ (radio/select/ปุ่มตัวเลือก) · require=true ต้องเลือกก่อน
 *  - action=click  : กรอบกระพริบ ต้องกดตรงนั้นถึงจะไปต่อ · navigates=true = กดแล้วเปลี่ยนหน้า → สอนต่อหน้าถัดไป
 *  - จอเล็ก: เลื่อนจอไปที่จุดโฟกัสให้เอง แล้ววางการ์ดคำอธิบายไว้ฝั่งตรงข้าม
 *  - ไม่ทำตามสักพัก / กดนอกกรอบ → น้อง Eve เตือนว่าต้องทำอะไร
 *  - ปุ่ม "ยกเลิกการสอน" อยู่มุมจอและในการ์ดตลอด · กด Esc ก็ออกได้
 *
 *  - locked=true   : ไม่มีปุ่มยกเลิก (พาเข้าห้องเรียนครั้งแรก) มีลูกศรชี้เป้า · หาเป้าไม่เจอ = เลิกเอง ไม่ขังผู้ใช้
 *
 * ⚠️ ห้ามมีอีโมจิในข้อความใดๆ ของโหมดนี้ (เจ้าของสั่ง)
 */
(function () {
    'use strict';
    if (window.EveTour) return;

    var PENDING_KEY = 'eve-tour-pending';
    var AUTO_KEY = 'eve-tour-seen:';
    var PENDING_TTL = 10 * 60 * 1000;      // สอนต่อข้ามหน้าได้ภายใน 10 นาที
    var IDLE_MS = 9000;                      // ไม่ทำอะไรนานเท่านี้ → เตือน
    var PAD = 8;                             // ระยะเผื่อรอบเป้า (px)
    var SMALL = 640;                         // จอเล็ก (px)

    function data() { return window.__EVE_TOURS__ || { page: null, topics: [], index: [] }; }
    function $(tag, cls, html) {
        var el = document.createElement(tag);
        if (cls) el.className = cls;
        if (html != null) el.textContent = html;
        return el;
    }
    function visible(el) {
        if (!el || !el.getBoundingClientRect) return false;
        var r = el.getBoundingClientRect();
        if (r.width < 1 || r.height < 1) return false;
        var cs = window.getComputedStyle(el);
        // .nvm-rv = ส่วนที่ค่อยๆ โผล่ตอนเลื่อนถึง (ยังจางอยู่ก่อนเลื่อน) → นับว่ามีบนหน้า ตัวขับจะเลื่อนไปหาเอง
        var reveals = el.classList && el.classList.contains('nvm-rv');
        return cs.visibility !== 'hidden' && cs.display !== 'none' && (reveals || parseFloat(cs.opacity || '1') > 0.02);
    }
    /** ชื่อเป้าทั้งหมดที่หน้านี้มี รวมของใน <template x-if> ที่ยังไม่ถูกวาด */
    function anchorsOf(root, into) {
        var i, list = root.querySelectorAll('[data-tour]'), inner = root.querySelectorAll('template');
        for (i = 0; i < list.length; i++) into[list[i].getAttribute('data-tour')] = true;
        for (i = 0; i < inner.length; i++) if (inner[i].content) anchorsOf(inner[i].content, into);
        return into;
    }

    /**
     * ตัดขั้นไม่บังคับที่หน้านี้ไม่มีทางแสดงออกก่อนเริ่ม (เช่นปุ่มของคนละสิทธิ์)
     * ไม่งั้นผู้เรียนต้องรอขั้นละ 2.5 วิ และเลข "ขั้นที่ x จาก y" ไม่ตรงกับที่เห็น
     * บทที่พาข้ามหน้า (navigates) ไม่ตัด เพราะเลขขั้นต้องตรงกันทุกหน้า
     */
    function fitToPage(tour) {
        if (tour.steps.some(function (s) { return s.navigates; })) return tour;
        var have = anchorsOf(document, {});
        var steps = tour.steps.filter(function (s) { return !s.optional || !s.target || have[s.target]; });
        if (!steps.length || steps.length === tour.steps.length) return tour;
        var copy = {};
        for (var k in tour) copy[k] = tour[k];
        copy.steps = steps;
        return copy;
    }

    function findTarget(key) {
        if (!key) return null;
        var list = document.querySelectorAll('[data-tour="' + String(key).replace(/"/g, '') + '"]');
        for (var i = 0; i < list.length; i++) if (visible(list[i])) return list[i];
        return null;
    }
    function fieldIn(el) {
        if (!el) return null;
        if (/^(INPUT|SELECT|TEXTAREA)$/.test(el.tagName) || el.isContentEditable) return el;
        return el.querySelector('input:not([type=hidden]):not([disabled]),select,textarea,[contenteditable="true"]');
    }
    function hasValue(el) {
        if (!el) return false;
        var radios = el.querySelectorAll ? el.querySelectorAll('input[type=radio],input[type=checkbox]') : [];
        if (radios.length) { for (var i = 0; i < radios.length; i++) if (radios[i].checked) return true; }
        if (el.matches && el.matches('input[type=radio],input[type=checkbox]')) return el.checked;
        var f = fieldIn(el);
        if (f) {
            if (f.matches('input[type=radio],input[type=checkbox]')) return f.checked;
            if (f.isContentEditable) return f.textContent.trim() !== '';
            if (f.type === 'file') return f.files && f.files.length > 0;
            return String(f.value || '').trim() !== '';
        }
        // ปุ่มตัวเลือกแบบกำหนดเอง (aria-pressed / aria-checked / คลาส active)
        return !!el.querySelector('[aria-pressed="true"],[aria-checked="true"],[aria-selected="true"]');
    }

    // มีกล่องที่เลื่อนได้จริง (ตามทิศ dy) อยู่ระหว่าง node กับ boundary ไหม — ไว้ตัดสินว่าให้เลื่อนในกรอบได้
    function scrollableWithin(node, boundary, dy) {
        for (var n = node; n && n !== document.body && n !== document.documentElement; n = n.parentElement) {
            var cs = window.getComputedStyle(n);
            if (/(auto|scroll)/.test(cs.overflowY) && n.scrollHeight > n.clientHeight + 1) {
                if (dy < 0 ? n.scrollTop > 0 : n.scrollTop + n.clientHeight < n.scrollHeight - 1) return true;
            }
            if (n === boundary) break;
        }
        return false;
    }

    var SCROLL_KEYS = { ' ': 1, PageUp: 1, PageDown: 1, Home: 1, End: 1, ArrowUp: 1, ArrowDown: 1 };

    var T = {
        sound: (function () { try { return localStorage.getItem('eve-tour-sound') !== '0'; } catch (e) { return true; } })(),
        /** วิดเจ็ต Eve ตั้งค่านี้ระหว่างกำลังพูด — ระหว่างพูดจะไม่เตือนทับ */
        speaking: false,
        tour: null, i: 0, el: null, rect: null, raf: 0, idle: 0, waitTimer: 0, done: false, satisfied: false,
        root: null, panes: null, ring: null, shield: null, card: null, exitBtn: null,

        /** บทสอนเต็มของหน้านี้ */
        topics: function () { return data().topics || []; },
        /** สารบัญทุกเรื่องทั้งระบบ (ไม่มีขั้นตอน) */
        index: function () { return data().index || []; },
        get active() { return !!this.tour; },

        find: function (id) {
            var t = this.topics(), first = data().first;
            if (first && first.id === id) return first;
            for (var i = 0; i < t.length; i++) if (t[i].id === id) return t[i];
            return null;
        },

        start: function (id, at) {
            var tour = typeof id === 'string' ? this.find(id) : id;
            if (!tour || !tour.steps || !tour.steps.length) return false;
            tour = fitToPage(tour);
            this.stop(true);
            this.tour = tour;
            this.i = Math.max(0, Math.min(at || 0, tour.steps.length - 1));
            this.build();
            this.bind();
            this.emit('start', { tour: tour.id });
            this.show();
            return true;
        },

        stop: function (silent) {
            if (!this.tour) return;
            var id = this.tour.id, finished = this.done;
            // เริ่มเองไปแล้ว + ผู้ใช้ยกเลิกหรือเรียนจบ → ไม่เริ่มเองซ้ำในรอบเบราว์เซอร์นี้
            try { sessionStorage.setItem(AUTO_KEY + id, '1'); } catch (e) {}
            cancelAnimationFrame(this.raf); this.raf = 0;
            clearTimeout(this.idle); clearTimeout(this.waitTimer); clearTimeout(this.lost); this.lost = 0;
            this.unbind();
            if (this.root) this.root.remove();
            if (this.exitBtn) this.exitBtn.remove();
            this.root = this.panes = this.ring = this.shield = this.card = this.exitBtn = this.arrow = null;
            this.tour = null; this.el = null; this.rect = null; this.done = false;
            document.documentElement.classList.remove('eve-touring', 'evt-locked');
            if (!silent) {
                try { sessionStorage.removeItem(PENDING_KEY); } catch (e) {}
                this.emit('end', { tour: id, finished: finished });
            }
        },

        step: function () { return this.tour ? this.tour.steps[this.i] : null; },

        // ── สร้างชั้นสปอตไลต์ ────────────────────────────────────────
        build: function () {
            var root = $('div', 'evt-root');
            root.setAttribute('role', 'dialog');
            root.setAttribute('aria-modal', 'true');
            root.setAttribute('aria-label', 'น้อง Eve กำลังสอนการใช้งาน');
            var panes = ['t', 'l', 'r', 'b'].map(function (s) {
                var p = $('div', 'evt-pane evt-' + s);
                root.appendChild(p);
                return p;
            });
            var ring = $('div', 'evt-ring');
            var shield = $('div', 'evt-shield');
            root.appendChild(ring);
            root.appendChild(shield);

            var card = $('div', 'evt-card');
            card.innerHTML =
                '<div class="evt-hd"><div class="evt-ava"></div><div class="evt-hdt">' +
                '<div class="evt-tour"></div><div class="evt-count"></div></div>' +
                '<button type="button" class="evt-sound" aria-pressed="true"></button></div>' +
                '<div class="evt-bar"><i></i></div>' +
                '<div class="evt-title"></div><div class="evt-body"></div>' +
                '<div class="evt-hint" role="status" aria-live="polite"></div>' +
                '<div class="evt-ft"><button type="button" class="evt-cancel">ยกเลิกการสอน</button>' +
                '<span class="evt-sp"></span>' +
                '<button type="button" class="evt-prev">ย้อนกลับ</button>' +
                '<button type="button" class="evt-next">ถัดไป</button></div>';
            var tpl = document.getElementById('eve-tour-ava');
            if (tpl && tpl.content) card.querySelector('.evt-ava').appendChild(tpl.content.cloneNode(true));
            root.appendChild(card);

            var exit = $('button', 'evt-exit', 'ยกเลิกการสอน');
            exit.type = 'button';

            document.body.appendChild(root);
            document.body.appendChild(exit);
            document.documentElement.classList.add('eve-touring');

            var self = this;
            var snd = card.querySelector('.evt-sound');
            var paintSound = function () {
                snd.textContent = self.sound ? 'เสียง: เปิด' : 'เสียง: ปิด';
                snd.setAttribute('aria-pressed', self.sound ? 'true' : 'false');
            };
            paintSound();
            snd.onclick = function () {
                self.sound = !self.sound;
                try { localStorage.setItem('eve-tour-sound', self.sound ? '1' : '0'); } catch (e) {}
                paintSound();
                self.emit('sound', { on: self.sound });
            };
            card.querySelector('.evt-cancel').onclick = function () { self.stop(); };
            exit.onclick = function () { self.stop(); };
            card.querySelector('.evt-prev').onclick = function () { self.go(self.i - 1); };
            card.querySelector('.evt-next').onclick = function () { self.next(); };
            // 🟢 ปุ่มที่ติด data-tour-pass กดได้เสมอแม้อยู่ใต้ฉากมืด (เช่น ปุ่มสมัครด้วย LINE — เจ้าของสั่ง 2026-12-21)
            panes.forEach(function (p) {
                p.addEventListener('click', function (e) {
                    e.preventDefault();
                    var pass = self.passAt(e.clientX, e.clientY);
                    if (pass) self.pass(pass); else self.outside();
                });
            });
            shield.addEventListener('click', function (e) {
                e.preventDefault();
                var pass = self.passAt(e.clientX, e.clientY);
                if (pass) self.pass(pass); else self.outside(true);
            });

            if (this.tour.locked) {
                document.documentElement.classList.add('evt-locked');
                this.arrow = $('div', 'evt-arrow');
                this.arrow.setAttribute('aria-hidden', 'true');
                this.arrow.innerHTML = '<svg viewBox="0 0 24 24"><path d="M2.5 12 11 4v4.6h10.5v6.8H11V20z"/></svg>';
                root.appendChild(this.arrow);
            }

            this.root = root; this.panes = panes; this.ring = ring; this.shield = shield; this.card = card; this.exitBtn = exit;
        },

        bind: function () {
            var self = this;
            this._key = function (e) {
                if (!self.tour) return;
                if (e.key !== 'Escape') return;
                e.preventDefault();
                // ล็อกอยู่ = Esc ต้องไม่ไปปิดลิ้นชักเมนูที่กำลังชี้ด้วย
                if (self.tour.locked) { e.stopImmediatePropagation(); self.outside(); return; }
                self.stop();
            };
            // คลิก/เปลี่ยนค่า "ในกรอบ" = ผู้ใช้ทำตามแล้ว (ใช้ capture เพื่อเห็นก่อนหน้าเว็บจะเปลี่ยนหน้า)
            this._click = function (e) {
                var s = self.step();
                if (!s || !self.el || !self.el.contains(e.target)) return;
                self.poke();
                if (s.action === 'click') {
                    if (s.navigates || self.isLeaving(e.target)) self.savePending(self.i + 1);
                    setTimeout(function () { if (self.tour && self.step() === s) self.next(true); }, 60);
                }
            };
            this._change = function (e) {
                if (self.el && self.el.contains(e.target)) { self.poke(); self.refreshNext(); }
            };
            // โฟกัสหลุดไปนอกกรอบ (กด Tab) → ดึงกลับมาที่การ์ด
            this._focus = function (e) {
                if (!self.tour) return;
                var t = e.target;
                if (self.card.contains(t) || t === self.exitBtn || (self.el && self.el.contains(t) && self.step().action !== 'info')) return;
                var btn = self.tour.locked && self.step().action === 'click' && self.el ? self.el
                    : self.card.querySelector('.evt-next:not([disabled])') || self.card.querySelector('.evt-cancel');
                if (btn) btn.focus({ preventScroll: true });
            };
            this._resize = function () { self.scrollTo(false); };
            // 🔒 ระหว่างสอนห้ามเลื่อนหน้าจอหนีจุดโฟกัส (เจ้าของสั่ง 2026-12-20)
            //    เลื่อนได้เฉพาะ: ในการ์ดคำอธิบาย และกล่องที่เลื่อนได้จริงภายในกรอบที่สอน (เช่นรายการยาวในกรอบ)
            //    ตัวขับยังเลื่อนหน้าไปหาจุดถัดไปเองได้ (window.scrollTo ไม่โดนบล็อก)
            this._touchY = 0;
            this._touchStart = function (e) { self._touchY = e.touches && e.touches[0] ? e.touches[0].clientY : 0; };
            this._wheel = function (e) {
                if (!self.tour) return;
                var t = e.target, dy = e.deltaY;
                if (e.type === 'touchmove') {
                    var y = e.touches && e.touches[0] ? e.touches[0].clientY : self._touchY;
                    dy = self._touchY - y;
                    if (e.touches && e.touches.length > 1) return;   // ซูมสองนิ้วยังทำได้
                }
                if (self.card && self.card.contains(t) && scrollableWithin(t, self.card, dy)) return;
                if (self.el && self.el.contains(t) && scrollableWithin(t, self.el, dy)) return;
                if (e.cancelable) e.preventDefault();
            };
            this._keyScroll = function (e) {
                if (!self.tour || !SCROLL_KEYS[e.key]) return;
                var t = e.target;
                if (t && (/^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName) || t.isContentEditable)) return;
                if (t && t.tagName === 'BUTTON' && e.key === ' ') return;
                e.preventDefault();
            };
            document.addEventListener('keydown', this._key, true);
            document.addEventListener('click', this._click, true);
            document.addEventListener('input', this._change, true);
            document.addEventListener('change', this._change, true);
            document.addEventListener('focusin', this._focus, true);
            window.addEventListener('resize', this._resize);
            document.addEventListener('wheel', this._wheel, { capture: true, passive: false });
            document.addEventListener('touchstart', this._touchStart, { capture: true, passive: true });
            document.addEventListener('touchmove', this._wheel, { capture: true, passive: false });
            document.addEventListener('keydown', this._keyScroll, true);
        },
        unbind: function () {
            document.removeEventListener('keydown', this._key, true);
            document.removeEventListener('click', this._click, true);
            document.removeEventListener('input', this._change, true);
            document.removeEventListener('change', this._change, true);
            document.removeEventListener('focusin', this._focus, true);
            window.removeEventListener('resize', this._resize);
            document.removeEventListener('wheel', this._wheel, { capture: true });
            document.removeEventListener('touchstart', this._touchStart, { capture: true });
            document.removeEventListener('touchmove', this._wheel, { capture: true });
            document.removeEventListener('keydown', this._keyScroll, true);
        },

        /** ปุ่ม data-tour-pass ที่อยู่ใต้ฉากมืดตรงจุดที่กด (null = ไม่มี) */
        passAt: function (x, y) {
            if (!this.root) return null;
            var root = this.root, found = null;
            root.style.visibility = 'hidden';
            try {
                var el = document.elementFromPoint(x, y);
                found = el && el.closest ? el.closest('[data-tour-pass]') : null;
            } finally {
                root.style.visibility = '';
            }
            return found;
        },
        /** กดปุ่ม data-tour-pass แทนผู้ใช้ — ปุ่มที่พาออกจากหน้า (เช่นสมัครด้วย LINE) = จบการสอนก่อน */
        pass: function (el) {
            var a = el.closest('a');
            var newTab = a && (a.getAttribute('target') || '').toLowerCase() === '_blank';
            if (!newTab && this.isLeaving(el)) this.stop();
            el.click();
        },
        isLeaving: function (node) {
            var a = node.closest && node.closest('a[href],button[type=submit],input[type=submit]');
            if (!a) return false;
            if (a.tagName === 'A') { var h = a.getAttribute('href') || ''; return h && h.charAt(0) !== '#' && !/^javascript:/i.test(h); }
            return true;
        },
        savePending: function (at) {
            if (!this.tour || at >= this.tour.steps.length) return;
            try { sessionStorage.setItem(PENDING_KEY, JSON.stringify({ id: this.tour.id, step: at, t: Date.now(), from: window.location.href })); } catch (e) {}
        },

        // ── แสดงขั้นปัจจุบัน ─────────────────────────────────────────
        show: function (skipping) {
            var s = this.step(), self = this;
            if (!s) return;
            clearTimeout(this.waitTimer);
            this.satisfied = false;
            this.el = null;
            this.hint('');
            this.paint(s);

            if (!s.target) { this.place(); this.emit('step', this.payload()); this.armIdle(); return; }

            // รอเป้าโผล่สูงสุด ~2.5 วิ (หน้าที่ใช้ Alpine x-show / โหลดช้า)
            // ถ้าเพิ่งข้ามขั้นก่อนหน้ามา แปลว่าหน้าโหลดเสร็จแล้ว รอแค่ 0.3 วิ
            var tries = 0, most = skipping ? 3 : 25;
            (function look() {
                if (!self.tour || self.step() !== s) return;
                var el = findTarget(s.target);
                if (el) {
                    self.el = el;
                    self.scrollTo(true);
                    self.focusField();
                    self.refreshNext();
                    self.emit('step', self.payload());
                    self.armIdle();
                    self.loop();
                    return;
                }
                if (++tries < most) { self.waitTimer = setTimeout(look, 100); return; }
                // ไม่เจอเป้าบนหน้านี้
                if (self.tour.locked) { self.stop(); return; }
                if (s.optional) { self.go(self.i + (self._dir < 0 ? -1 : 1), true); return; }
                self.place();
                self.hint('จุดนี้ไม่ได้แสดงอยู่บนหน้าจอตอนนี้ค่ะ อ่านคำอธิบายแล้วกด ถัดไป ได้เลย');
                self.refreshNext(true);
                self.emit('step', self.payload());
            })();
        },

        payload: function () {
            var s = this.step();
            return { tour: this.tour.id, index: this.i, total: this.tour.steps.length, title: s.title, body: s.body, action: s.action || 'info', sound: this.sound };
        },

        paint: function (s) {
            var c = this.card, n = this.tour.steps.length;
            c.querySelector('.evt-tour').textContent = this.tour.title;
            c.querySelector('.evt-count').textContent = 'ขั้นที่ ' + (this.i + 1) + ' จาก ' + n;
            c.querySelector('.evt-bar i').style.width = Math.round(((this.i + 1) / n) * 100) + '%';
            c.querySelector('.evt-title').textContent = s.title;
            c.querySelector('.evt-body').textContent = s.body;
            c.querySelector('.evt-prev').style.visibility = this.i > 0 ? 'visible' : 'hidden';
            var action = s.action || 'info';
            this.root.setAttribute('data-action', action);
            this.shield.style.display = action === 'info' ? 'block' : 'none';
            this.ring.classList.toggle('evt-blink', action !== 'info');
            var next = c.querySelector('.evt-next');
            next.textContent = this.i === n - 1 ? 'เสร็จสิ้น' : (action === 'click' ? 'ข้ามขั้นนี้' : 'ถัดไป');
            next.classList.toggle('evt-ghost', action === 'click');
            next.style.display = this.tour.locked && action === 'click' ? 'none' : '';
            c.querySelector('.evt-count').style.display = this.tour.locked && n === 1 ? 'none' : '';
            c.querySelector('.evt-bar').style.display = this.tour.locked && n === 1 ? 'none' : '';
            c.classList.remove('evt-in'); void c.offsetWidth; c.classList.add('evt-in');
        },

        refreshNext: function (force) {
            var s = this.step(), btn = this.card && this.card.querySelector('.evt-next');
            if (!s || !btn) return;
            var ok = true;
            if (!force && s.require && (s.action === 'input' || s.action === 'select')) ok = hasValue(this.el);
            btn.disabled = !ok;
            if (ok && !this.satisfied && s.require) { this.satisfied = true; this.hint(''); }
        },

        focusField: function () {
            var s = this.step();
            if (!s || s.action !== 'input') return;
            var f = fieldIn(this.el);
            if (f && f.focus) setTimeout(function () { try { f.focus({ preventScroll: true }); } catch (e) {} }, 380);
        },

        next: function (byTarget) {
            var s = this.step();
            if (!s) return;
            if (!byTarget && s.require && (s.action === 'input' || s.action === 'select') && this.el && !hasValue(this.el)) {
                this.hint(s.action === 'input' ? 'กรอกข้อมูลในช่องที่ไฮไลต์ก่อนนะคะ แล้วค่อยกด ถัดไป' : 'เลือกตัวเลือกในกรอบที่ไฮไลต์ก่อนนะคะ');
                this.shake();
                return;
            }
            if (this.i >= this.tour.steps.length - 1) { this.done = true; this.stop(); return; }
            this.go(this.i + 1);
        },

        go: function (to, skipping) {
            if (!this.tour) return;
            if (to < 0 || to >= this.tour.steps.length) {
                if (to >= this.tour.steps.length) { this.done = true; this.stop(); }
                return;
            }
            if (!skipping) this._dir = to < this.i ? -1 : 1;
            this.i = to;
            this.show(skipping);
        },

        // ── เตือนเมื่อไม่ทำตาม ───────────────────────────────────────
        poke: function () { this.armIdle(); },
        armIdle: function () {
            var self = this, s = this.step();
            clearTimeout(this.idle);
            if (!s) return;
            this.idle = setTimeout(function () {
                if (!self.tour || self.step() !== s) return;
                // น้อง Eve ยังอ่านคำอธิบายไม่จบ → ยังไม่เตือน (ไม่พูดทับ) นับใหม่อีกรอบ
                if (T.speaking) { self.armIdle(); return; }
                var a = s.action || 'info';
                var msg = a === 'click' ? 'ยังไม่ได้กดเลยค่ะ ลองกดตรงกรอบที่กระพริบอยู่ เพื่อไปขั้นต่อไป'
                    : a === 'input' ? (hasValue(self.el) ? 'กรอกครบแล้วกด ถัดไป ได้เลยค่ะ' : 'ลองพิมพ์ในช่องที่ไฮไลต์อยู่ แล้วกด ถัดไป ค่ะ')
                    : a === 'select' ? (hasValue(self.el) ? 'เลือกแล้วกด ถัดไป ได้เลยค่ะ' : 'ลองเลือกตัวเลือกในกรอบที่ไฮไลต์อยู่ค่ะ')
                    : 'อ่านจบแล้วกด ถัดไป ได้เลยค่ะ หรือกด ยกเลิกการสอน เพื่อออก';
                self.hint(msg);
                self.shake();
                self.emit('idle', { tour: self.tour.id, index: self.i, message: msg, sound: self.sound });
                self.armIdle();
            }, IDLE_MS);
        },
        outside: function (insideInfo) {
            var s = this.step();
            if (!s) return;
            var a = s.action || 'info';
            this.hint(insideInfo ? 'ขั้นนี้ให้ดูก่อนค่ะ อ่านแล้วกด ถัดไป'
                : a === 'click' ? 'ระหว่างสอนกดได้เฉพาะในกรอบที่กระพริบค่ะ'
                : a === 'info' ? 'ระหว่างสอนกดนอกกรอบไม่ได้ค่ะ กด ถัดไป เพื่อไปต่อ หรือ ยกเลิกการสอน'
                : 'ระหว่างสอนใช้ได้เฉพาะในกรอบที่ไฮไลต์ค่ะ');
            this.shake();
            if (this.ring) { this.ring.classList.remove('evt-flash'); void this.ring.offsetWidth; this.ring.classList.add('evt-flash'); }
        },
        hint: function (msg) {
            if (!this.card) return;
            var h = this.card.querySelector('.evt-hint');
            h.textContent = msg || '';
            h.style.display = msg ? 'block' : 'none';
            if (this.el || !this.step() || !this.step().target) this.place();
        },
        shake: function () {
            var c = this.card;
            if (!c) return;
            c.classList.remove('evt-shake'); void c.offsetWidth; c.classList.add('evt-shake');
        },

        // ── ตำแหน่ง ──────────────────────────────────────────────────
        scrollTo: function (smooth) {
            if (!this.el) { this.place(); return; }
            var r = this.el.getBoundingClientRect(), vh = window.innerHeight, small = window.innerWidth < SMALL;
            // จอเล็ก: การ์ดกินที่ราวครึ่งล่าง → ดันเป้าไปไว้ช่วงบนของจอ · จอใหญ่: กึ่งกลาง
            var want = small ? Math.max(70, vh * 0.16) : (vh - r.height) / 2;
            var off = r.top - want;
            var fits = r.top >= 60 && r.bottom <= vh - (small ? vh * 0.45 : 60);
            if (!fits || small) {
                var y = window.scrollY + off;
                window.scrollTo({ top: Math.max(0, y), behavior: smooth ? 'smooth' : 'auto' });
            }
            // ข้างในกล่องที่เลื่อนได้เอง (ตาราง/แผงข้าง) ก็ต้องเลื่อนให้เห็นด้วย
            try { this.el.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: smooth ? 'smooth' : 'auto' }); } catch (e) {}
            this.place();
        },

        loop: function () {
            var self = this;
            cancelAnimationFrame(this.raf);
            (function tick() {
                if (!self.tour) return;
                if (self.el) {
                    if (!self.el.isConnected || !visible(self.el)) {
                        // เป้าหายไปจากหน้า (เช่นกดแล้วแผงปิด) → ลองหาตัวใหม่
                        var again = findTarget(self.step() && self.step().target);
                        if (again) self.el = again;
                        // โหมดล็อกแล้วเป้าหายไปจริง (ลิ้นชักถูกปิด/หน้าเปลี่ยน) → ปล่อยผู้ใช้ ไม่ขังไว้หลังฉากมืด
                        else if (self.tour.locked && !self.lost) {
                            self.lost = setTimeout(function () {
                                self.lost = 0;
                                if (self.tour && self.tour.locked && !findTarget(self.step() && self.step().target)) self.stop();
                            }, 1500);
                        }
                    }
                    var r = self.el.getBoundingClientRect(), o = self.rect;
                    if (!o || Math.abs(o.top - r.top) > 0.5 || Math.abs(o.left - r.left) > 0.5 || Math.abs(o.width - r.width) > 0.5 || Math.abs(o.height - r.height) > 0.5) self.place();
                }
                self.raf = requestAnimationFrame(tick);
            })();
        },

        place: function () {
            if (!this.root) return;
            var vw = window.innerWidth, vh = window.innerHeight, small = vw < SMALL;
            var card = this.card;
            card.style.maxWidth = small ? (vw - 20) + 'px' : '380px';

            if (!this.el) {
                this.rect = null;
                // ไม่มีเป้า → หรี่ทั้งจอ การ์ดกลางจอ
                this.setPane(0, 0, 0, vw, vh); this.setPane(1, 0, 0, 0, 0); this.setPane(2, 0, 0, 0, 0); this.setPane(3, 0, 0, 0, 0);
                this.ring.style.display = 'none'; this.shield.style.display = 'none';
                if (this.arrow) this.arrow.style.display = 'none';
                var cw = Math.min(card.offsetWidth || 360, vw - 20), ch = card.offsetHeight || 200;
                card.style.left = Math.round((vw - cw) / 2) + 'px';
                card.style.top = Math.round(Math.max(10, (vh - ch) / 2)) + 'px';
                return;
            }

            var r = this.el.getBoundingClientRect();
            this.rect = { top: r.top, left: r.left, width: r.width, height: r.height };
            var x = Math.max(0, r.left - PAD), y = Math.max(0, r.top - PAD);
            var x2 = Math.min(vw, r.right + PAD), y2 = Math.min(vh, r.bottom + PAD);
            if (y2 < y) y2 = y; if (x2 < x) x2 = x;
            this.setPane(0, 0, 0, vw, y);                 // บน
            this.setPane(3, 0, y2, vw, vh - y2);          // ล่าง
            this.setPane(1, 0, y, x, y2 - y);             // ซ้าย
            this.setPane(2, x2, y, vw - x2, y2 - y);      // ขวา
            var ring = this.ring;
            ring.style.display = 'block';
            ring.style.left = x + 'px'; ring.style.top = y + 'px';
            ring.style.width = (x2 - x) + 'px'; ring.style.height = (y2 - y) + 'px';
            var sh = this.shield;
            sh.style.display = (this.step() && (this.step().action || 'info') === 'info') ? 'block' : 'none';
            sh.style.left = x + 'px'; sh.style.top = y + 'px';
            sh.style.width = (x2 - x) + 'px'; sh.style.height = (y2 - y) + 'px';

            // ลูกศร: ชี้จากด้านขวาของเป้า ไม่มีที่ค่อยชี้ขึ้นจากข้างใต้ (เป้าอยู่ล่างจอ = ชี้ลงจากข้างบน)
            if (this.arrow) {
                var a = this.arrow.style, size = 58, below = y2 + size + 6 < vh * 0.62;
                a.display = 'block';
                if (vw - x2 > size + 14) { a.left = (x2 + 8) + 'px'; a.top = ((y + y2) / 2 - size / 2) + 'px'; a.setProperty('--r', '0deg'); }
                else { a.left = ((x + x2) / 2 - size / 2) + 'px'; a.top = (below ? y2 + 6 : y - size - 6) + 'px'; a.setProperty('--r', below ? '90deg' : '-90deg'); }
            }

            // วางการ์ด
            var cw2 = Math.min(card.offsetWidth || 360, vw - 20), ch2 = card.offsetHeight || 200, gap = this.arrow && vw - x2 <= 72 ? 70 : 14, left, top;
            if (small) {
                // จอเล็ก: การ์ดชิดขอบล่าง ถ้าเป้าอยู่ครึ่งล่างจริงๆ ค่อยย้ายขึ้นบน
                left = 10;
                top = (r.top + r.height / 2) > vh * 0.55 ? 54 : vh - ch2 - 10;   // 54 = เว้นที่ให้ปุ่มยกเลิกมุมบน
            } else {
                left = Math.min(Math.max(10, r.left + r.width / 2 - cw2 / 2), vw - cw2 - 10);
                if (vh - y2 - gap >= ch2 + 10) top = y2 + gap;
                else if (y - gap >= ch2 + 10) top = y - gap - ch2;
                else if (vw - x2 - gap >= cw2 + 10) { left = x2 + gap; top = Math.min(Math.max(10, r.top), vh - ch2 - 10); }
                else if (x - gap >= cw2 + 10) { left = x - gap - cw2; top = Math.min(Math.max(10, r.top), vh - ch2 - 10); }
                else top = vh - ch2 - 10;
            }
            card.style.left = Math.round(left) + 'px';
            card.style.top = Math.round(Math.max(10, top)) + 'px';
        },
        setPane: function (k, x, y, w, h) {
            var p = this.panes[k].style;
            p.left = x + 'px'; p.top = y + 'px'; p.width = Math.max(0, w) + 'px'; p.height = Math.max(0, h) + 'px';
        },

        emit: function (name, detail) {
            try { window.dispatchEvent(new CustomEvent('eve-tour:' + name, { detail: detail || {} })); } catch (e) {}
        },

        /** สอนต่อจากหน้าก่อน (ขั้นที่กดแล้วเปลี่ยนหน้า) หรือเริ่มจากลิงก์ ?eve_tour=<id> */
        resume: function () {
            var p = null;
            try { p = JSON.parse(sessionStorage.getItem(PENDING_KEY) || 'null'); sessionStorage.removeItem(PENDING_KEY); } catch (e) {}
            // from = หน้าเดิมที่กด → ถ้ายังอยู่หน้าเดิม (กดแล้วไม่ได้เปลี่ยนหน้า/รีเฟรช) ไม่ต้องสอนต่อ
            if (p && p.id && p.from !== window.location.href && Date.now() - (p.t || 0) < PENDING_TTL && this.find(p.id)) {
                this.start(p.id, p.step || 0);
                return;
            }
            var m = /[?&]eve_tour=([\w.\-]+)/.exec(window.location.search);
            if (m && this.find(m[1])) { this.start(m[1], 0); return; }
            // หน้าที่ตั้งให้สอนเอง (หน้าสมัครจากลิงก์แนะนำ) — ข้ามถ้าเคยยกเลิก/เรียนจบในรอบนี้
            var auto = data().autostart, first = data().first, seen = null;
            // เข้าห้องเรียนครั้งแรก: เซิร์ฟเวอร์เป็นคนบอกว่ายังไม่เคยเข้า → รีเฟรช/เปิดหน้าใหม่แล้วต้องพาไปอีก
            try { seen = auto && !(first && first.id === auto) && sessionStorage.getItem(AUTO_KEY + auto); } catch (e) {}
            if (auto && !seen && this.find(auto)) {
                var self = this;
                setTimeout(function () { if (!self.tour) self.start(auto, 0); }, 700);
            }
        },
    };

    window.EveTour = T;
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { setTimeout(function () { T.resume(); }, 250); });
    else setTimeout(function () { T.resume(); }, 250);
})();
