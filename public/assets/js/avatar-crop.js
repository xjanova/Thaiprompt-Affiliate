window.cropAvatarInput = async function (input) {
    const source = input.files?.[0];
    if (!source) return null;

    input.value = '';
    const url = URL.createObjectURL(source);
    const image = new Image();
    const dialog = document.createElement('dialog');
    dialog.setAttribute('aria-label', 'จัดกรอบรูปโปรไฟล์');
    dialog.style.cssText = 'width:min(360px,92vw);max-height:90vh;padding:16px;border:1px solid #aaa;border-radius:12px;background:#fff;color:#152037';
    dialog.innerHTML = `
        <form method="dialog" style="display:grid;gap:10px">
            <h2 style="font-weight:bold">จัดกรอบรูปโปรไฟล์</h2>
            <canvas width="768" height="768" aria-hidden="true" style="width:100%;height:auto;touch-action:none;cursor:grab;border-radius:8px"></canvas>
            <label>ซูม <input type="range" min="1" max="4" step="0.01" value="1"></label>
            <label>เลื่อนซ้าย–ขวา <input type="range" min="-1" max="1" step="0.01" value="0"></label>
            <label>เลื่อนขึ้น–ลง <input type="range" min="-1" max="1" step="0.01" value="0"></label>
            <div style="display:flex;justify-content:flex-end;gap:12px">
                <button value="cancel">ยกเลิก</button>
                <button value="apply" style="background:#152037;color:white;padding:6px 12px;border-radius:6px">ใช้รูปนี้</button>
            </div>
        </form>`;

    try {
        image.src = url;
        await image.decode();

        const canvas = dialog.querySelector('canvas');
        const context = canvas.getContext('2d');
        const [zoom, horizontal, vertical] = dialog.querySelectorAll('input');
        const size = canvas.width;
        const baseScale = size / Math.min(image.naturalWidth, image.naturalHeight);
        const dimensions = () => {
            const scale = baseScale * Number(zoom.value);
            return [image.naturalWidth * scale, image.naturalHeight * scale];
        };
        const draw = () => {
            const [width, height] = dimensions();
            context.fillStyle = '#ffffff';
            context.fillRect(0, 0, size, size);
            context.drawImage(image, (size - width) * (1 - Number(horizontal.value)) / 2,
                (size - height) * (1 - Number(vertical.value)) / 2, width, height);
        };
        dialog.addEventListener('input', draw);

        let lastPoint = null;
        canvas.addEventListener('pointerdown', (event) => {
            if (!event.isPrimary || event.button !== 0) return;
            canvas.setPointerCapture(event.pointerId);
            lastPoint = [event.clientX, event.clientY];
        });
        canvas.addEventListener('lostpointercapture', () => { lastPoint = null; });
        canvas.addEventListener('pointermove', (event) => {
            if (!lastPoint || !canvas.hasPointerCapture(event.pointerId)) return;
            const [width, height] = dimensions();
            const factor = size / canvas.getBoundingClientRect().width;
            const move = (control, delta, overflow) => {
                if (overflow > 0) control.value = Math.max(-1, Math.min(1, Number(control.value) + delta * factor * 2 / overflow));
            };
            move(horizontal, event.clientX - lastPoint[0], width - size);
            move(vertical, event.clientY - lastPoint[1], height - size);
            lastPoint = [event.clientX, event.clientY];
            draw();
        });

        draw();
        document.body.append(dialog);
        const result = new Promise((resolve) => dialog.addEventListener('close', () => resolve(dialog.returnValue), { once: true }));
        dialog.showModal();
        if (await result !== 'apply') return null;

        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.9));
        if (!blob) throw new Error('Could not export avatar');
        const file = new File([blob], 'avatar.jpg', { type: 'image/jpeg' });
        const transfer = new DataTransfer();
        transfer.items.add(file);
        input.files = transfer.files;
        return file;
    } finally {
        dialog.remove();
        URL.revokeObjectURL(url);
    }
};
