{{--
 | วางไว้ในฟอร์มสินค้า: บอกกติกาตรวจรูปหลัก + ตรวจกับ AI ก่อนส่งฟอร์มจริง (ไฟล์ที่เลือกไว้ไม่หาย)
 | ไม่ผ่านเพราะรูป → เลือกเปลี่ยนรูป หรือยืนยันใช้รูปนี้แล้วรอแอดมินอนุมัติ (confirm_photo_review)
 | เซิร์ฟเวอร์: Http\Controllers\Concerns\ChecksProductPhoto · ปิด JS = ใช้ช่องติ๊กยืนยันหลังหน้าโหลดใหม่
 | item = Product หรือ FreshMarketListing ที่กำลังแก้ (null = สร้างใหม่)
--}}
@props(['item' => null])
@php
    $heldMessage = $item?->photoReviewMessage();
    $heldNote = $item?->photoReviewStatus() === 'rejected'
        ? \App\Models\ProductPhotoReview::where('reviewable_type', $item->getMorphClass())->where('reviewable_id', $item->id)->latest('id')->value('note')
        : null;
@endphp

<div {{ $attributes->class('tp-photo-check') }} data-photo-check>
    @if($heldMessage)
        <p class="tp-photo-check__held" role="status">{{ $heldMessage }}@if($heldNote) (เหตุผล: {{ $heldNote }})@endif</p>
    @endif
    <p>AI ตรวจเฉพาะ<b>รูปหลัก</b>ที่ใช้โชว์ 1 รูป ว่าสว่างพอ ไม่เบลอ และตรงกับชื่อสินค้า รูปอื่นไม่ตรวจ ผ่านแล้วบันทึกขึ้นขายได้เลย ถ้าไม่ผ่านแต่ยืนยันใช้รูปนี้ ต้องรอแอดมินอนุมัติก่อนขึ้นขาย</p>
    <label @unless(session('photo_can_confirm')) hidden @endunless>
        <input type="checkbox" name="confirm_photo_review" value="1"> ยืนยันใช้รูปนี้ และรอแอดมินอนุมัติก่อนขึ้นขาย
    </label>

    <dialog aria-labelledby="tp-photo-check-h">
        <h2 id="tp-photo-check-h"></h2>
        <p data-text aria-live="polite"></p>
        <div class="tp-photo-check__acts">
            <button type="button" data-change>กลับไปแก้ไข</button>
            <button type="button" data-confirm>ยืนยันใช้รูปนี้</button>
        </div>
    </dialog>
</div>

@once
<style>
    .tp-photo-check { font-size: 13px; line-height: 1.6; margin-top: 12px; }
    .tp-photo-check p { margin: 0 0 6px; }
    .tp-photo-check [hidden] { display: none !important; }
    .tp-photo-check__held { font-weight: 700; color: #b45309; }
    .dark .tp-photo-check__held { color: #fbbf24; }
    .tp-photo-check dialog { max-width: min(420px, calc(100vw - 32px)); margin: auto; padding: 22px; border: 0; border-radius: 18px; background: #fff; color: #1f2937; box-shadow: 0 20px 60px rgba(0, 0, 0, .35); }
    .dark .tp-photo-check dialog { background: #1f2937; color: #f3f4f6; }
    .tp-photo-check dialog::backdrop { background: rgba(0, 0, 0, .55); }
    .tp-photo-check dialog h2 { margin: 0 0 8px; font-size: 18px; font-weight: 800; }
    .tp-photo-check dialog p { font-size: 14px; }
    .tp-photo-check__acts { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 16px; }
    .tp-photo-check__acts button { flex: 1 1 150px; min-height: 44px; padding: 8px 14px; border: 1px solid currentColor; border-radius: 12px; background: transparent; color: inherit; font: inherit; font-weight: 700; cursor: pointer; }
    .tp-photo-check__acts button[data-change] { background: #1d4ed8; border-color: #1d4ed8; color: #fff; }
</style>
<script>
(() => {
    const box = document.currentScript.parentElement.querySelector('[data-photo-check]');
    const form = box?.closest('form');
    if (!form || !window.fetch || !window.HTMLDialogElement) return;

    const dialog = box.querySelector('dialog');
    const title = dialog.querySelector('h2');
    const text = dialog.querySelector('[data-text]');
    const acts = dialog.querySelector('.tp-photo-check__acts');
    const confirmBtn = dialog.querySelector('[data-confirm]');
    const confirmInput = box.querySelector('[name=confirm_photo_review]');
    let ready = false, busy = false;

    const show = (heading, message, buttons) => {
        title.textContent = heading;
        text.textContent = message;
        acts.hidden = !buttons;
        confirmBtn.hidden = buttons !== 'confirm';
        if (!dialog.open) dialog.showModal();
    };
    const send = () => {
        ready = true;
        if (dialog.open) dialog.close();
        form.requestSubmit();
    };
    // ส่งไปตรวจแค่รูปที่จะเป็นรูปหลัก ไม่ต้องอัปโหลดรูปอื่นสองรอบ
    const payload = () => {
        const data = new FormData();
        let firstImage = false;
        for (const [name, value] of new FormData(form)) {
            if (value instanceof File) {
                if (!value.size) continue;
                if (name !== 'main_image' && (name !== 'images[]' || firstImage)) continue;
                if (name === 'images[]') firstImage = true;
            }
            data.append(name, value);
        }
        data.append('photo_check_only', '1');
        return data;
    };

    dialog.addEventListener('cancel', (e) => { if (busy) e.preventDefault(); });
    dialog.querySelector('[data-change]').addEventListener('click', () => dialog.close());
    confirmBtn.addEventListener('click', () => { confirmInput.checked = true; send(); });
    window.addEventListener('pageshow', () => { ready = false; });

    form.addEventListener('submit', async (e) => {
        if (ready || confirmInput.checked) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        if (busy) return;
        busy = true;
        show('กำลังตรวจรูปหลัก', 'รอสักครู่ ใช้เวลาไม่กี่วินาที', null);

        let result = null;
        try {
            const response = await fetch(form.action, {
                method: 'POST', body: payload(), credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: AbortSignal.timeout ? AbortSignal.timeout(60000) : undefined,
            });
            if (!response.redirected && ![401, 419].includes(response.status) && response.status !== 500) result = await response.json();
        } catch (error) { /* ตรวจล่วงหน้าไม่ได้ → ส่งฟอร์มปกติ เซิร์ฟเวอร์ตรวจอีกครั้งอยู่แล้ว */ }
        busy = false;

        if (!result || result.success) { send(); return; }
        if (result.can_confirm) {
            show('รูปหลักยังไม่ผ่าน', result.photo_issue + ' เปลี่ยนรูปแล้วขึ้นขายได้ทันที หรือยืนยันใช้รูปนี้ แล้วรอแอดมินอนุมัติก่อนขึ้นขาย', 'confirm');
        } else {
            show('ยังบันทึกไม่ได้', Object.values(result.errors || {}).flat()[0] || result.message || 'กรุณาลองใหม่อีกครั้ง', 'close');
        }
    }, true);
})();
</script>
@endonce
