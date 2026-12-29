/* กล่องพรอมต์ในบทเรียน: คัดลอก + เติมคำของตัวเอง
   ใช้ไฟล์เดียวกันทั้งหน้าเว็บและ WebView ของแอป (ClassroomLessonMedia::forApp) ซึ่งไม่มี Alpine จึงเขียนเป็น JS ล้วน */
(function () {
    'use strict';
    if (window.crLessonMedia) return;
    window.crLessonMedia = true;

    function box(el) { return el && el.closest ? el.closest('.nvm-cr-prompt') : null; }

    document.addEventListener('input', function (e) {
        var name = e.target.getAttribute && e.target.getAttribute('data-slot-input');
        if (!name) return;
        var text = e.target.value.trim();
        Array.prototype.forEach.call(box(e.target).querySelectorAll('[data-slot]'), function (slot) {
            if (slot.getAttribute('data-slot') === name) slot.textContent = text || slot.getAttribute('data-default');
        });
    });

    // ทางสำรองเมื่อเบราว์เซอร์ไม่ให้ใช้ clipboard API (WebView รุ่นเก่า หรือหน้าไม่ใช่ https)
    function copyOld(text) {
        var area = document.createElement('textarea');
        area.value = text;
        area.setAttribute('readonly', '');
        area.className = 'nvm-cr-prompt__clip';
        document.body.appendChild(area);
        area.select();
        area.setSelectionRange(0, text.length);
        var ok = false;
        try { ok = document.execCommand('copy'); } catch (err) { ok = false; }
        area.remove();
        return ok;
    }

    function tell(button, ok) {
        clearTimeout(button.crTimer);
        button.textContent = ok ? 'คัดลอกแล้ว' : 'กดค้างที่ข้อความเพื่อคัดลอก';
        button.crTimer = setTimeout(function () { button.textContent = 'คัดลอก'; }, 2200);
    }

    document.addEventListener('click', function (e) {
        var button = e.target.closest ? e.target.closest('[data-copy]') : null;
        if (!button || !box(button)) return;
        var text = box(button).querySelector('pre').textContent.trim();
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(function () { tell(button, true); }, function () { tell(button, copyOld(text)); });
        } else {
            tell(button, copyOld(text));
        }
    });
})();
