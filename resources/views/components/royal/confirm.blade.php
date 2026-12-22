{{--
 | หน้าต่างยืนยันก่อนส่งฟอร์ม (แทน confirm() ของเบราว์เซอร์) — อยู่ใน layouts/admin-royal แล้ว
 |
 | ใส่ที่ <form>:
 |   data-confirm="ข้อความ"            ← บังคับ (ขึ้นบรรทัดใหม่ได้ด้วย \n)
 |   data-confirm-title="หัวข้อ"        ← ไม่ใส่ = "ยืนยันการทำรายการ"
 |   data-confirm-ok="ข้อความบนปุ่ม"    ← ไม่ใส่ = "ยืนยัน"
 |   data-confirm-tone="danger"        ← ปุ่มแดง (ลบ/ปฏิเสธ/ระงับ)
 |   data-confirm-amount="฿9,990.00"   ← โชว์ยอดตัวใหญ่ (ฟอร์มอนุมัติเงิน)
 |
 | ใส่ data-confirm ที่ปุ่ม submit ก็ได้ — ค่าที่ปุ่มชนะค่าที่ฟอร์ม
 | ใช้ data-once ที่ <form> อย่างเดียว = ไม่ถาม แต่กันกดส่งซ้ำ
 |
 | ปุ่มที่ยิง AJAX เอง (ไม่มีฟอร์ม): if (! await trAsk('ข้อความ', { title, ok, tone: 'danger', amount })) return;
 |
 | ดักที่ document แบบ capture จึงทำงานก่อน @submit ของ Alpine — กดยกเลิกแล้ว handler เดิมไม่ถูกเรียก
 --}}
<dialog class="tr-dialog" id="tr-confirm" aria-labelledby="tr-confirm-title">
    <div class="tr-modal-h" data-head>
        <i class="fas fa-circle-question" aria-hidden="true"></i>
        <h2 id="tr-confirm-title"></h2>
    </div>
    <div class="tr-modal-b">
        <div class="tr-total mb-3" data-amount-box hidden><b data-amount></b></div>
        <p data-text style="margin:0; white-space:pre-line;"></p>
    </div>
    <div class="tr-modal-f">
        <button type="button" class="tr-btn" data-cancel>ยกเลิก</button>
        <button type="button" class="tr-btn tr-btn-primary" data-ok>ยืนยัน</button>
    </div>
</dialog>
<script>
(function () {
    const dlg = document.getElementById('tr-confirm');
    const $ = (s) => dlg.querySelector(s);
    let form = null, submitter = null, answer = null;

    /** อ่านค่าจากปุ่มที่กดก่อน แล้วค่อยถอยไปที่ฟอร์ม */
    const opt = (f, b, key) => (b && b.dataset[key]) || f.dataset[key] || '';

    /** เติมข้อความแล้วเปิดหน้าต่าง (ใช้ร่วมกันทั้งฟอร์มและ trAsk) */
    const show = (text, o) => {
        const danger = o.tone === 'danger';
        $('h2').textContent = o.title || 'ยืนยันการทำรายการ';
        $('[data-text]').textContent = text;
        $('[data-amount]').textContent = o.amount || '';
        $('[data-amount-box]').hidden = !o.amount;
        $('[data-head]').classList.toggle('is-danger', danger);
        $('[data-ok]').textContent = o.ok || 'ยืนยัน';
        $('[data-ok]').className = 'tr-btn ' + (danger ? 'tr-btn-danger' : 'tr-btn-primary');
        dlg.showModal();
        // รายการอันตราย: ให้โฟกัสปุ่มยกเลิกก่อน กันเผลอกด Enter
        (danger ? $('[data-cancel]') : $('[data-ok]')).focus();
    };

    /** ถามยืนยันจาก JS คืน Promise<boolean> — มีหน้าต่างอื่นเปิดค้างอยู่ = ถือว่าไม่ยืนยัน (กันกดซ้ำ) */
    window.trAsk = (text, o = {}) => {
        if (typeof dlg.showModal !== 'function') return Promise.resolve(window.confirm(text));
        if (dlg.open) return Promise.resolve(false);
        return new Promise((resolve) => { answer = resolve; show(text, o); });
    };

    document.addEventListener('submit', (e) => {
        const f = e.target, b = e.submitter;
        if (!(f instanceof HTMLFormElement)) return;
        // ส่งไปแล้ว กันกดซ้ำ
        if (f._trSent) { e.preventDefault(); e.stopImmediatePropagation(); return; }

        const text = opt(f, b, 'confirm');
        if (text && !f._trOk) {
            e.preventDefault();
            e.stopImmediatePropagation();
            // เบราว์เซอร์เก่าที่ไม่มี <dialog> → ใช้ confirm() เดิม
            if (typeof dlg.showModal !== 'function') {
                if (window.confirm(text)) { f._trOk = true; f.requestSubmit ? f.requestSubmit(b || undefined) : f.submit(); }
                return;
            }
            form = f; submitter = b;
            show(text, { title: opt(f, b, 'confirmTitle'), ok: opt(f, b, 'confirmOk'), tone: opt(f, b, 'confirmTone'), amount: opt(f, b, 'confirmAmount') });
            return;
        }
        f._trOk = false;

        // กันส่งซ้ำ เฉพาะฟอร์มที่ยืนยันแล้วหรือขอไว้ — เช็คหลัง handler อื่นทำงานว่าถูกยกเลิกหรือไม่
        if ((text || 'once' in f.dataset) && f.target !== '_blank') {
            setTimeout(() => {
                if (e.defaultPrevented) return;
                f._trSent = true;
                if (b) b.setAttribute('aria-busy', 'true');
            });
        }
    }, true);

    $('[data-cancel]').addEventListener('click', () => dlg.close());
    dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
    $('[data-ok]').addEventListener('click', () => {
        const f = form, b = submitter;
        if (answer) { answer(true); answer = null; }
        dlg.close();
        if (!f || !f.isConnected) return;
        f._trOk = true;
        f.requestSubmit(b && b.isConnected ? b : undefined);
        // ช่องไม่ผ่านการตรวจของเบราว์เซอร์ → submit ไม่เกิด ต้องล้างสถานะเพื่อถามใหม่รอบหน้า
        f._trOk = false;
    });
    dlg.addEventListener('close', () => { form = null; submitter = null; if (answer) { answer(false); answer = null; } });

    // กด Back กลับมาหน้าเดิม (bfcache) → เปิดให้ส่งใหม่ได้
    window.addEventListener('pageshow', (e) => {
        if (!e.persisted) return;
        document.querySelectorAll('form').forEach((f) => { f._trSent = false; f._trOk = false; });
        document.querySelectorAll('[aria-busy="true"]').forEach((b) => b.removeAttribute('aria-busy'));
    });
})();
</script>
