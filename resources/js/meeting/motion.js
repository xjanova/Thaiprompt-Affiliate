/**
 * อนิเมชันของห้องประชุม: คนเข้าโผล่พร้อมแสงวาบ คนออกจางหาย ทุกช่องเลื่อนไปที่ใหม่เอง
 * จอแชร์/สไลด์เปิดตัวพร้อมแสงวิ่ง และเปลี่ยนธีมด้วยคลื่นแสงทั้งจอ
 *
 * ขยับเฉพาะ transform / opacity และหยุดทั้งหมดเมื่อเครื่องตั้งค่า "ลดการเคลื่อนไหว"
 */
const still = window.matchMedia('(prefers-reduced-motion: reduce)');
const SPRING = 'cubic-bezier(.2, 1.25, .35, 1)';
const GLIDE = 'cubic-bezier(.22, .9, .25, 1)';

function sweep(el) {
    el.classList.remove('mt-sweep');
    void el.offsetWidth;
    el.classList.add('mt-sweep');
    setTimeout(() => el.classList.remove('mt-sweep'), 1000);
}

/** ตำแหน่งจริงบนจอ ไม่นับ transform ที่กำลังเล่นอยู่ */
function place(el) {
    const host = el.offsetParent?.getBoundingClientRect() || { left: 0, top: 0 };
    return { x: host.left + el.offsetLeft, y: host.top + el.offsetTop, w: el.offsetWidth, h: el.offsetHeight };
}

export class TileMotion {
    #grid = null;

    #root = null;

    #last = new Map();

    #watchers = [];

    #resizedAt = 0;

    #queued = false;

    attach(grid, root) {
        this.detach();
        this.#grid = grid;
        this.#root = root;
        const again = () => this.#queue();
        const nodes = new MutationObserver((list) => { list.forEach((m) => m.removedNodes.forEach((el) => this.#leave(el))); again(); });
        nodes.observe(grid, { childList: true });
        const size = new ResizeObserver(again);
        size.observe(grid);
        const onResize = () => { this.#resizedAt = performance.now(); };
        window.addEventListener('resize', onResize);
        this.#watchers = [() => nodes.disconnect(), () => size.disconnect(), () => window.removeEventListener('resize', onResize)];
        again();
    }

    detach() {
        this.#watchers.forEach((stop) => stop());
        this.#watchers = [];
        this.#last.clear();
        this.#grid = null;
    }

    #queue() {
        if (this.#queued) return;
        this.#queued = true;
        queueMicrotask(() => { this.#queued = false; this.#settle(); });
    }

    #settle() {
        if (!this.#grid?.isConnected) return;
        const quiet = still.matches || document.hidden || performance.now() - this.#resizedAt < 250;
        const next = new Map();
        let fresh = 0;
        for (const el of this.#grid.querySelectorAll(':scope > .mt-tile')) {
            if (!el.offsetWidth) continue;
            const now = place(el);
            const old = this.#last.get(el);
            next.set(el, now);
            if (quiet) continue;
            if (!old) this.#enter(el, fresh++);
            else if (Math.abs(old.x - now.x) + Math.abs(old.y - now.y) + Math.abs(old.w - now.w) > 3) this.#move(el, old, now);
        }
        this.#last = next;
    }

    #enter(el, order) {
        const delay = Math.min(order * 55, 600);
        el.animate([
            { opacity: 0, transform: 'scale(.55) translateY(28px)', filter: 'brightness(2.6)' },
            { opacity: 1, transform: 'scale(1.03)', filter: 'brightness(1.5)', offset: .6 },
            { opacity: 1, transform: 'none', filter: 'none' },
        ], { duration: 620, delay, easing: GLIDE, fill: 'backwards' });
        setTimeout(() => sweep(el), delay + 180);
    }

    #move(el, old, now) {
        el.animate([
            { transformOrigin: '0 0', transform: `translate(${old.x - now.x}px, ${old.y - now.y}px) scale(${old.w / now.w}, ${old.h / now.h})` },
            { transformOrigin: '0 0', transform: 'none' },
        ], { duration: 560, easing: GLIDE });
    }

    #leave(el) {
        const old = this.#last.get(el);
        if (!old || el.isConnected || still.matches || document.hidden) return;
        const ghost = document.createElement('div');
        ghost.className = 'mt-ghost';
        Object.assign(ghost.style, { left: `${old.x}px`, top: `${old.y}px`, width: `${old.w}px`, height: `${old.h}px` });
        const face = el.querySelector('.mt-face img');
        if (face) { const img = new Image(); img.referrerPolicy = 'no-referrer'; img.src = face.src; ghost.append(img); }
        this.#root.append(ghost);
        ghost.animate([
            { opacity: .95, transform: 'none', filter: 'brightness(1.8)' },
            { opacity: 0, transform: 'scale(.4) translateY(-40px)', filter: 'brightness(3)' },
        ], { duration: 520, easing: 'ease-in' }).finished.catch(() => {}).then(() => ghost.remove());
    }
}

/** จอใหญ่ (แชร์จอ / สไลด์ / ขยายคน) เปิดตัว */
export function reveal(el) {
    if (!el || still.matches) return;
    el.animate([
        { opacity: 0, transform: 'perspective(1200px) rotateX(10deg) scale(.86)', filter: 'brightness(2.2)' },
        { opacity: 1, transform: 'none', filter: 'none' },
    ], { duration: 640, easing: SPRING });
    sweep(el);
}

/** พลิกหน้าสไลด์ไปทางซ้ายหรือขวา */
export function turnPage(el, step) {
    if (!el || still.matches) return;
    const side = step > 0 ? 1 : -1;
    el.animate([
        { opacity: 0, transform: `perspective(1400px) translateX(${side * 9}%) rotateY(${side * -14}deg) scale(.96)`, filter: 'brightness(1.7)' },
        { opacity: 1, transform: 'none', filter: 'none' },
    ], { duration: 460, easing: GLIDE });
    if (el.parentElement) sweep(el.parentElement);
}

/** คลื่นแสงทั้งจอตอนเปลี่ยนธีมหรือเข้าห้อง */
export function flash(wave, scene) {
    if (still.matches) return;
    wave?.animate([
        { opacity: .95, transform: 'translate(-50%, -50%) scale(0)' },
        { opacity: .85, transform: 'translate(-50%, -50%) scale(1.6)', offset: .45 },
        { opacity: 0, transform: 'translate(-50%, -50%) scale(3)' },
    ], { duration: 1050, easing: 'cubic-bezier(.3, .6, .3, 1)' });
    scene?.animate([{ transform: 'scale(1.16)', filter: 'brightness(2)' }, { transform: 'none', filter: 'none' }], { duration: 1300, easing: GLIDE });
}
