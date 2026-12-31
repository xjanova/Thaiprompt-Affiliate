// เก็บ File, canvas และ Web Audio นอก Alpine proxy ให้ WebRTC ใช้ native objects
const canvas = (width, height) => Object.assign(document.createElement('canvas'), { width, height });

function paint(target, source) {
    const w = source.videoWidth || source.naturalWidth || source.width;
    const h = source.videoHeight || source.naturalHeight || source.height;
    if (!w || !h) return;
    const scale = Math.min(target.width / w, target.height / h);
    const ctx = target.getContext('2d');
    ctx.fillStyle = '#070d20';
    ctx.fillRect(0, 0, target.width, target.height);
    ctx.drawImage(source, (target.width - w * scale) / 2, (target.height - h * scale) / 2, w * scale, h * scale);
}

function thumbnail(source) {
    const thumb = canvas(192, 108);
    paint(thumb, source);
    return thumb.toDataURL('image/jpeg', .8);
}

function dispose(item) {
    item.removed = true;
    item.viewer?.destroy();
    if (item.video) {
        item.video.pause();
        item.video.removeAttribute('src');
        item.video.load();
    }
    item.audio?.close().catch(() => {});
    if (item.url) URL.revokeObjectURL(item.url);
}

async function prepare(item) {
    const { file } = item;
    if (item.kind === 'PowerPoint') {
        if (file.size > 80 * 1048576) throw new Error('ไฟล์ PowerPoint เกิน 80 MB');
        const { PPTXViewer } = await import('pptxviewjs');
        if (item.removed) return;
        item.viewer = new PPTXViewer({ enableThumbnails: false, autoChartRerenderDelayMs: 0 });
        await item.viewer.loadFile(file);
        item.pages = item.viewer.getSlideCount();
        if (!item.pages) throw new Error('ไม่พบสไลด์');
        item.source = canvas(1600, 900);
        await item.viewer.renderSlide(0, item.source);
    } else {
        item.url = URL.createObjectURL(file);
        if (item.kind === 'วิดีโอ') {
            const v = item.video = item.source = document.createElement('video');
            v.playsInline = true;
            v.preload = 'auto';
            await new Promise((resolve, reject) => {
                const timeout = setTimeout(reject, 20000);
                v.onloadeddata = () => { clearTimeout(timeout); resolve(); };
                v.onerror = v.onabort = () => { clearTimeout(timeout); reject(); };
                v.src = item.url;
            });
        } else {
            item.source = new Image();
            item.source.src = item.url;
            await item.source.decode();
        }
    }
}

// กระดานเดียวต่อการส่งหนึ่งครั้ง วาดแยกจากหน้าควบคุมเพื่อไม่ให้ปุ่ม/ชื่อไฟล์ติดไปด้วย
function start(item, quiet) {
    const video = item.video;
    const board = video ? canvas(1280, 720) : canvas(1600, 900);
    const stream = board.captureStream(video ? 30 : 5);
    const draw = () => paint(board, item.source);
    const timer = setInterval(draw, video ? 1000 / 30 : 750);
    const stop = () => {
        clearInterval(timer);
        stream.getTracks().forEach(t => t.stop());
        video?.pause();
        if (item.audio) item.audio.suspend().catch(() => {});
    };
    try {
        draw();
        if (video) {
            if (!item.audio) {
                item.audio = new AudioContext();
                item.node = item.audio.createMediaElementSource(video);
                // ปิดเฉพาะลำโพงของเครื่องนี้ได้ โดยไม่ลดเสียงที่ส่งเข้าห้อง
                item.monitor = item.audio.createGain();
                item.node.connect(item.monitor);
                item.monitor.connect(item.audio.destination);
            }
            item.monitor.gain.value = quiet ? 0 : 1;
            const output = item.audio.createMediaStreamDestination();
            item.node.connect(output);
            stream.addTrack(output.stream.getAudioTracks()[0]);
            video.currentTime = 0;
            const ready = item.audio.resume();
            return { stream, ready, draw, monitor: item.monitor, stop() { item.node.disconnect(output); stop(); } };
        }
        return { stream, draw, stop };
    } catch (e) {
        stop();
        throw e;
    }
}

export function presentation() {
    const items = new Map();
    let sequence = 0;
    let active = null;
    let queue = Promise.resolve();

    return {
        tray: [],
        presenting: null,
        fileBusy: false,
        slideBusy: false,
        supportsFiles: !!HTMLCanvasElement.prototype.captureStream,

        addFiles(input) {
            for (const file of input.files) {
                if (this.tray.length >= 12) { this.toast('เตรียมได้ครั้งละ 12 ไฟล์'); break; }
                const kind = /\.pptx$/i.test(file.name) ? 'PowerPoint'
                    : /^video\//.test(file.type) || /\.(mp4|webm|mov|m4v)$/i.test(file.name) ? 'วิดีโอ'
                    : /^image\/(png|jpeg|webp|gif|avif)$/i.test(file.type) ? 'ภาพ' : null;
                if (!kind) { this.toast('ใช้ภาพ วิดีโอ หรือ PowerPoint แบบ .pptx'); continue; }
                const id = ++sequence;
                const item = { id, file, kind };
                items.set(id, item);
                this.tray.push({ id, name: file.name, kind, thumb: '', error: '', pages: 0 });
                // เปิดทีละไฟล์ ลดหน่วยความจำตอนเลือกหลายสไลด์พร้อมกัน
                queue = queue.then(async () => {
                    const row = this.tray.find(f => f.id === id);
                    if (!row) return;
                    try {
                        await prepare(item);
                        if (item.removed) return;
                        row.pages = item.pages || 0;
                        row.thumb = thumbnail(item.source);
                    } catch (e) {
                        row.error = /[ก-๙]/.test(e?.message || '') ? e.message : 'เปิดไม่ได้ ตรวจชนิดไฟล์หรือใช้ไฟล์อื่น';
                        if (!item.removed) dispose(item);
                    }
                });
            }
            if (input instanceof HTMLInputElement) input.value = '';
        },

        removeFile(id) {
            if (this.fileBusy || this.presenting?.id === id) return;
            const item = items.get(id);
            if (item && !item.removed) dispose(item);
            items.delete(id);
            this.tray = this.tray.filter(f => f.id !== id);
        },

        async presentFile(id) {
            const item = items.get(id);
            if (this.fileBusy || this.publishing || !this.can.share || !item || item.removed) return;
            if (this.presenting?.id === id) { this.modal = ''; return; }
            this.fileBusy = true;
            const version = this.shareVersion;
            let next;
            try {
                next = start(item, this.quiet);
                await next.ready;
                if (version !== this.shareVersion || !await this.publishShare(next.stream, !!item.video) || version !== this.shareVersion) {
                    next.stop();
                    return;
                }
                active = next;
                this.presenting = {
                    id, name: item.file.name, kind: item.kind, page: item.page || 1, pages: item.pages || 0,
                    video: !!item.video, paused: true, time: 0, duration: item.video?.duration || 0,
                };
                this.modal = '';
                if (item.video) {
                    this.applyFileSound();
                    const v = item.video;
                    const update = () => {
                        if (active !== next) return;
                        this.presenting.time = v.currentTime;
                        this.presenting.paused = v.paused;
                    };
                    v.ontimeupdate = v.onpause = v.onplay = update;
                    await v.play().catch(() => { if (active === next) this.toast('กดเล่นเพื่อเริ่มวิดีโอ'); });
                }
            } catch {
                next?.stop();
                if (version === this.shareVersion) this.toast('นำเสนอไม่ได้ ลองเปิดด้วย Chrome บนคอมพิวเตอร์');
            } finally { this.fileBusy = false; }
        },

        async turnFile(delta) {
            const item = items.get(this.presenting?.id);
            const session = active;
            const page = this.presenting?.page + delta;
            if (this.slideBusy || !item?.viewer || page < 1 || page > item.pages) return;
            this.slideBusy = true;
            try {
                const next = canvas(1600, 900);
                await item.viewer.renderSlide(page - 1, next);
                if (active !== session || item.id !== this.presenting?.id) return;
                item.source = next;
                item.page = this.presenting.page = page;
                active.draw();
                this.tray.find(row => row.id === item.id).thumb = thumbnail(next);
            } catch { this.toast('เปิดสไลด์หน้านี้ไม่ได้'); }
            finally { this.slideBusy = false; }
        },

        applyFileSound() {
            if (active?.monitor) active.monitor.gain.value = this.quiet ? 0 : 1;
        },

        playFile(time) {
            const video = items.get(this.presenting?.id)?.video;
            if (!video) return;
            if (time != null) video.currentTime = Number(time);
            else if (video.paused) video.play().catch(() => this.toast('เล่นวิดีโอไม่ได้'));
            else video.pause();
        },

        releaseFile(clear = false) {
            active?.stop();
            active = null;
            this.presenting = null;
            if (clear) {
                for (const item of items.values()) if (!item.removed) dispose(item);
                items.clear();
                this.tray = [];
            }
        },
    };
}
