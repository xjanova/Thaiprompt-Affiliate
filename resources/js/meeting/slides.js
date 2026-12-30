/**
 * เปิดสไลด์ PDF ด้วย pdf.js แล้ววาดลง canvas ให้พอดีจอ (ใช้รุ่น legacy เพื่อมือถือรุ่นเก่า)
 */
import PdfWorker from 'pdfjs-dist/legacy/build/pdf.worker.mjs?worker';

export class SlideDeck {
    ready = false;

    #doc = null;

    #url = '';

    #job = null;

    #seq = 0;

    #still = { page: 0, canvas: null, busy: false };

    async open(url) {
        this.close();
        this.#url = url;
        const pdfjs = await import('pdfjs-dist/legacy/build/pdf.mjs');
        if (!pdfjs.GlobalWorkerOptions.workerPort) pdfjs.GlobalWorkerOptions.workerPort = new PdfWorker();
        const doc = await pdfjs.getDocument({ url, withCredentials: true, isEvalSupported: false }).promise;
        if (this.#url !== url) { doc.destroy(); throw new Error('stale'); }
        this.#doc = doc;
        this.ready = true;
        return doc.numPages;
    }

    close() {
        this.#url = '';
        this.ready = false;
        this.#job?.cancel();
        this.#job = null;
        this.#doc?.destroy();
        this.#doc = null;
        this.#still = { page: 0, canvas: null, busy: false };
    }

    /**
     * ภาพหน้านี้สำหรับไฟล์บันทึก กว้าง 1600 พิกเซลเสมอ ไม่ขึ้นกับขนาดจอของคนที่บันทึก
     * intent 'print' = วาดได้แม้แท็บถูกบังอยู่ · หน้าใหม่ยังวาดไม่เสร็จให้ภาพเดิมไปก่อน
     */
    still(page) {
        const s = this.#still;
        if (this.#doc && s.page !== page && !s.busy) {
            s.busy = true;
            (async () => {
                const p = await this.#doc.getPage(page);
                const view = p.getViewport({ scale: 1600 / p.getViewport({ scale: 1 }).width });
                const canvas = document.createElement('canvas');
                canvas.width = Math.floor(view.width);
                canvas.height = Math.floor(view.height);
                await p.render({ canvasContext: canvas.getContext('2d'), viewport: view, intent: 'print' }).promise;
                Object.assign(s, { page, canvas });
            })().catch((e) => { s.page = page; console.warn('slide', e?.name); }).finally(() => { s.busy = false; });
        }
        return s.canvas;
    }

    async draw(canvas, page, box) {
        const doc = this.#doc;
        if (!doc || !box.clientWidth) return;
        const seq = ++this.#seq;
        try {
            const p = await doc.getPage(page);
            if (seq !== this.#seq) return;
            const base = p.getViewport({ scale: 1 });
            const fit = Math.min(box.clientWidth / base.width, box.clientHeight / base.height);
            const ratio = Math.min(window.devicePixelRatio || 1, 2);
            const view = p.getViewport({ scale: fit * ratio });
            // วาดลง canvas สำรองก่อน แล้วค่อยสลับ จอจึงไม่กะพริบตอนเปลี่ยนหน้า
            const buffer = document.createElement('canvas');
            buffer.width = Math.floor(view.width);
            buffer.height = Math.floor(view.height);
            this.#job?.cancel();
            this.#job = p.render({ canvasContext: buffer.getContext('2d'), viewport: view });
            await this.#job.promise;
            if (seq !== this.#seq) return;
            canvas.width = buffer.width;
            canvas.height = buffer.height;
            canvas.style.width = Math.floor(view.width / ratio) + 'px';
            canvas.style.height = Math.floor(view.height / ratio) + 'px';
            canvas.getContext('2d').drawImage(buffer, 0, 0);
        } catch (e) {
            if (e?.name !== 'RenderingCancelledException') console.warn('slide', e?.name);
        }
    }
}
