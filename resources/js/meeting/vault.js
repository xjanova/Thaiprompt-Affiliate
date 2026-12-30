/**
 * ที่พักไฟล์บันทึกการประชุมในเครื่องของคนที่บันทึก (IndexedDB) — เขียนลงดิสก์ทุก 2 วินาที ไม่กองไว้ในแรม
 * แท็บปิดหรือเครื่องดับกลางคัน ส่วนที่บันทึกไปแล้วจึงยังอยู่ เปิดหน้าห้องอีกครั้งแล้วเซฟได้
 */
const KEEP_DAYS = 7;
let opening = null;

function open() {
    opening ??= new Promise((ok, fail) => {
        const req = indexedDB.open('mt-recordings', 1);
        req.onupgradeneeded = () => {
            req.result.createObjectStore('files', { keyPath: 'id' });
            req.result.createObjectStore('chunks', { keyPath: ['id', 'n'] });
            req.result.createObjectStore('folder');
        };
        req.onsuccess = () => ok(req.result);
        req.onerror = () => { opening = null; fail(req.error); };
    });
    return opening;
}

async function run(mode, work) {
    const db = await open();
    return new Promise((ok, fail) => {
        const tx = db.transaction(['files', 'chunks', 'folder'], mode);
        const req = work(tx.objectStore('files'), tx.objectStore('chunks'), tx.objectStore('folder'));
        tx.oncomplete = () => ok(req?.result);
        tx.onabort = tx.onerror = () => fail(tx.error || req?.error);
    });
}

const range = (id) => IDBKeyRange.bound([id, 0], [id, Infinity]);

export const saveFile = (file) => run('readwrite', (files) => files.put(file));
export const addChunk = (id, n, blob) => run('readwrite', (files, chunks) => chunks.put({ id, n, blob }));
export const dropFile = (id) => run('readwrite', (files, chunks) => { files.delete(id); return chunks.delete(range(id)); });

const lockOf = (id) => `mt-rec-${id}`;

/** จองไฟล์ไว้ระหว่างบันทึก (คืนฟังก์ชันปล่อย) — แท็บปิดหรือค้าง เบราว์เซอร์ปล่อยให้เองทันที ไฟล์จึงขึ้นให้กู้ได้เลย */
export function holdFile(id) {
    return new Promise((ready) => {
        if (!navigator.locks) { ready(() => {}); return; }
        navigator.locks.request(lockOf(id), () => new Promise((free) => { ready(free); })).catch(() => ready(() => {}));
    });
}

/** ไฟล์นี้กำลังบันทึกอยู่ไหม (แท็บนี้หรือแท็บอื่น) — เบราว์เซอร์เก่าจองไม่ได้ ดูจากเวลาที่ชิ้นล่าสุดเข้ามาแทน */
async function recordingNow() {
    const held = await navigator.locks?.query().then((q) => new Set(q.held.map((l) => l.name))).catch(() => null);
    return (f) => !f.done && (held ? held.has(lockOf(f.id)) : Date.now() - f.touched < 8000);
}

/**
 * ไฟล์ที่พักอยู่ในเครื่องนี้ ใหม่สุดก่อน แล้วลบของเก่าทิ้งเอง
 * เขียนลงโฟลเดอร์ที่เลือกสำเร็จ = เก็บสำรองอีก 1 วัน · นอกนั้นเก็บ 7 วัน เพราะเบราว์เซอร์ไม่บอกว่าดาวน์โหลดสำเร็จจริงไหม
 */
export async function listFiles() {
    const all = await run('readonly', (files) => files.getAll());
    const old = (f) => f.at < Date.now() - (f.savedIn ? 1 : KEEP_DAYS) * 864e5;
    await Promise.all(all.filter(old).map((f) => dropFile(f.id)));
    const live = await recordingNow();
    return all.filter((f) => !old(f) && !live(f) && f.bytes > 5000).sort((a, b) => b.at - a.at);
}

/** รวมทุกชิ้นเป็นไฟล์เดียว (เบราว์เซอร์อ่านจากดิสก์ให้เอง ไฟล์ใหญ่จึงไม่กินแรม) */
export async function readFile(file) {
    const rows = await run('readonly', (files, chunks) => chunks.getAll(range(file.id)));
    const parts = rows.sort((a, b) => a.n - b.n).map((r) => r.blob);
    if (parts.length) parts[0] = await stampDuration(parts[0], file);
    return new Blob(parts, { type: file.type });
}

/**
 * เบราว์เซอร์เขียนหัวไฟล์ก่อนรู้ว่าจะยาวเท่าไร โปรแกรมดูวิดีโอจึงขึ้นความยาว 0 และเลื่อนไม่ได้
 * บันทึกจบแล้วรู้เวลาจริง จึงใส่ความยาวลงหัวไฟล์ให้ (อ่านหัวไฟล์ไม่ออก = ใช้ไฟล์เดิม)
 */
async function stampDuration(first, file) {
    if (!file.ms) return first;
    try {
        const bytes = new Uint8Array(await first.arrayBuffer());
        const done = file.type.includes('mp4') ? stampMp4(bytes, file.ms) : stampWebm(bytes, file.ms);
        return done ? new Blob([done], { type: first.type }) : first;
    } catch { return first; }
}

function stampMp4(bytes, ms) {
    const view = new DataView(bytes.buffer);
    const name = (at) => String.fromCharCode(...bytes.subarray(at + 4, at + 8));
    let done = false;
    // เดินเฉพาะกล่องหัวไฟล์ (moov) · mvhd และ mdhd มีหน่วยเวลาของตัวเอง ส่วน tkhd และ mehd ใช้หน่วยของ mvhd
    let scale = 1000;
    const put = (at, wide, value) => { if (wide) view.setBigUint64(at, BigInt(value)); else view.setUint32(at, value); };
    const walk = (from, to) => {
        for (let at = from; at + 8 <= to;) {
            const size = view.getUint32(at);
            if (size < 8 || at + size > to) return;
            const kind = name(at);
            const wide = bytes[at + 8] === 1;
            if (['moov', 'trak', 'mdia', 'mvex'].includes(kind)) walk(at + 8, at + size);
            else if (kind === 'mvhd' || kind === 'mdhd') {
                const unit = view.getUint32(at + (wide ? 28 : 20));
                if (kind === 'mvhd') scale = unit;
                put(at + (wide ? 32 : 24), wide, Math.round(ms * unit / 1000));
                done = true;
            } else if (kind === 'tkhd') put(at + (wide ? 36 : 28), wide, Math.round(ms * scale / 1000));
            else if (kind === 'mehd') put(at + 12, wide, Math.round(ms * scale / 1000));
            at += size;
        }
    };
    walk(0, bytes.length);
    return done ? bytes : null;
}

function stampWebm(bytes, ms) {
    // Segment ความยาวไม่รู้จบ → Info (1549A966) · เติม Duration (4489, float64) ต่อท้าย Info · หน่วยตาม TimecodeScale (ปกติ 1 ms)
    const find = (sig, from, to) => {
        for (let i = from; i < Math.min(to, bytes.length - sig.length); i += 1) if (sig.every((b, k) => bytes[i + k] === b)) return i;
        return -1;
    };
    const info = find([0x15, 0x49, 0xa9, 0x66], 0, 4096);
    if (info < 0) return null;
    const head = bytes[info + 4];
    const width = Math.clz32(head) - 23;
    if (width < 1 || width > 8) return null;
    let size = head & (0xff >> width);
    for (let i = 1; i < width; i += 1) size = size * 256 + bytes[info + 4 + i];
    const start = info + 4 + width;
    const end = start + size;
    if (end > bytes.length || find([0x44, 0x89], start, end) >= 0) return null;
    const extra = new Uint8Array(11);
    extra.set([0x44, 0x89, 0x88]);
    new DataView(extra.buffer).setFloat64(3, ms);
    const grown = new Uint8Array(8);
    new DataView(grown.buffer).setBigUint64(0, BigInt(size + extra.length));
    grown[0] = 0x01;
    const out = new Uint8Array(info + 4 + 8 + size + extra.length + (bytes.length - end));
    let at = 0;
    for (const piece of [bytes.subarray(0, info + 4), grown, bytes.subarray(start, end), extra, bytes.subarray(end)]) { out.set(piece, at); at += piece.length; }
    return out;
}

/**
 * โฟลเดอร์ที่เลือกไว้เก็บไฟล์บันทึก (Chrome และ Edge บนคอม) — จำไว้แยกตามไอดี ครั้งหน้าไม่ต้องเลือกใหม่
 * เบราว์เซอร์อื่นหรือยังไม่เลือก = ลงโฟลเดอร์ดาวน์โหลดตามปกติ
 */
export const canPickFolder = () => 'showDirectoryPicker' in window;
export const loadFolder = (owner) => run('readonly', (files, chunks, folder) => folder.get(owner)).catch(() => null);
export const forgetFolder = (owner) => run('readwrite', (files, chunks, folder) => folder.delete(owner));

export async function pickFolder(owner) {
    const dir = await window.showDirectoryPicker({ id: 'meeting-rec', mode: 'readwrite', startIn: 'videos' });
    await run('readwrite', (files, chunks, folder) => folder.put(dir, owner));
    return dir;
}

/** ยังเขียนลงโฟลเดอร์นี้ได้ไหม — ask = ให้เบราว์เซอร์ถามอนุญาต (ต้องเรียกจากการกดปุ่มเท่านั้น) */
export async function folderReady(dir, ask = false) {
    if (!dir) return false;
    try {
        if (await dir.queryPermission({ mode: 'readwrite' }) === 'granted') return true;
        return ask && await dir.requestPermission({ mode: 'readwrite' }) === 'granted';
    } catch { return false; }
}

/** เขียนไฟล์ลงโฟลเดอร์ที่เลือก ชื่อซ้ำเติมเลขต่อท้าย ไม่ทับไฟล์เดิม — คืนชื่อไฟล์ที่ได้ */
export async function writeToFolder(dir, name, blob) {
    const dot = name.lastIndexOf('.');
    for (let i = 1; i < 100; i += 1) {
        const free = i === 1 ? name : `${name.slice(0, dot)} (${i})${name.slice(dot)}`;
        const taken = await dir.getFileHandle(free).then(() => true, (e) => { if (e.name === 'NotFoundError') return false; if (e.name === 'TypeMismatchError') return true; throw e; });
        if (taken) continue;
        const target = await dir.getFileHandle(free, { create: true });
        try {
            await blob.stream().pipeTo(await target.createWritable());
        } catch (e) {
            await dir.removeEntry(free).catch(() => {});
            throw e;
        }
        return free;
    }
    throw new Error('name');
}

export async function lowSpace() {
    const { quota = Infinity, usage = 0 } = await navigator.storage?.estimate?.().catch(() => ({})) || {};
    return quota - usage < 1.5e9;
}
