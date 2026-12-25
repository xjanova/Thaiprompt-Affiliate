/**
 * น้อง Eve — แนบรูปและพูดผ่านไมค์ (แถบพิมพ์ใน resources/views/components/eve/widget.blade.php)
 *
 * อยู่ในขอบเขต Alpine ของ eveWidget(): input / photo / mic / busy / messages / send() / speak() เป็นของแชท
 * ไมค์: ใช้ตัวถอดเสียงของเบราว์เซอร์ก่อน (ฟรี เห็นคำขึ้นทันที) → ไม่มีหรือใช้ไม่ได้ อัดเสียงส่งให้เซิร์ฟเวอร์ถอด
 * mic: '' | start (รออนุญาต) | listen (กำลังฟัง) | text (กำลังถอดเสียง)
 */
function eveMedia(config) {
    var MAX_SIDE = 1600, MAX_RECORD_MS = 30000, SILENCE_MS = 1800, START_WAIT_MS = 12000;
    var REC_TYPES = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg;codecs=opus'];
    var Speech = window.SpeechRecognition || window.webkitSpeechRecognition;
    var canRecord = !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia && window.MediaRecorder);
    var picker = null;
    // ของที่ไม่ต้องให้ Alpine ติดตาม · seq เปลี่ยน = รอบเก่าถูกยกเลิก callback ที่มาช้าต้องไม่ทำอะไร
    var seq = 0, speech = null, recorder = null, stream = null, meter = null, timers = [];

    function release() {
        timers.forEach(function (t) { clearTimeout(t); clearInterval(t); });
        timers = [];
        if (stream) stream.getTracks().forEach(function (t) { t.stop(); });   // ไฟไมค์ของเครื่องต้องดับ
        if (meter) { try { meter.close(); } catch (e) {} }
        stream = meter = speech = recorder = null;
    }

    return {
        micReady: !!config.voice && window.isSecureContext !== false && !!(Speech || canRecord),
        micSay: '',          // ข้อความบนแถบใต้แชท (วิธีแก้เมื่อไมค์/รูปใช้ไม่ได้)
        typed: '',           // ข้อความที่พิมพ์ไว้ก่อนกดไมค์
        speechBroken: !Speech,

        init() {
            picker = this.$el.querySelector('input[type=file]');
            this.$watch('open', (open) => { if (!open) this.cancelMic(); });
            window.addEventListener('pagehide', () => this.cancelMic());
        },

        // ───────── รูป ─────────

        pickPhoto() { if (picker && !this.busy && !this.mic) picker.click(); },

        paste(event) {
            var files = event.clipboardData ? Array.from(event.clipboardData.files || []) : [];
            var file = files.find((f) => /^image\//.test(f.type));
            if (!file || !config.photo) return;
            event.preventDefault();
            this.attach(file);
        },

        async attach(file) {
            if (picker) picker.value = '';
            if (!file || this.busy) return;
            this.micSay = '';
            // กำลังลงสินค้าอยู่ → รูปที่แนบคือรูปสินค้า
            if (this.productCard === 'open') { this.$dispatch('eve-product:photo', { file: file }); return; }
            try {
                var blob = await this.shrink(file);
                this.dropPhoto();
                this.photo = { blob: blob, url: URL.createObjectURL(blob) };
            } catch (e) {
                this.micSay = 'เปิดรูปนี้ไม่ได้ค่ะ ลองถ่ายใหม่ หรือเลือกรูป JPG หรือ PNG';
            }
        },

        /** ย่อและแปลงเป็น JPEG ในเครื่อง — ส่งเร็วบนเน็ตมือถือ และพิกัดในรูปไม่ถูกส่งออกไป */
        async shrink(file) {
            var url = URL.createObjectURL(file);
            try {
                var img = await new Promise((resolve, reject) => {
                    var i = new Image();
                    i.onload = () => resolve(i);
                    i.onerror = () => reject(new Error('decode'));
                    i.src = url;
                });
                var scale = Math.min(1, MAX_SIDE / Math.max(img.naturalWidth, img.naturalHeight));
                var canvas = document.createElement('canvas');
                canvas.width = Math.max(1, Math.round(img.naturalWidth * scale));
                canvas.height = Math.max(1, Math.round(img.naturalHeight * scale));
                var ctx = canvas.getContext('2d');
                ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, canvas.width, canvas.height);
                ctx.drawImage(img, 0, 0, canvas.width, canvas.height);

                return await new Promise((resolve, reject) => canvas.toBlob((b) => b ? resolve(b) : reject(new Error('blob')), 'image/jpeg', 0.86));
            } finally {
                URL.revokeObjectURL(url);
            }
        },

        dropPhoto() { if (this.photo) URL.revokeObjectURL(this.photo.url); this.photo = null; },

        /** รูปนี้คือสินค้าที่จะขาย → ส่งต่อให้การ์ดลงสินค้า พร้อมข้อความที่พิมพ์มา */
        listPhoto() {
            var photo = this.photo, text = this.input.trim();
            if (!photo || this.busy) return;
            this.photo = null; this.input = '';
            this.messages.push({ role: 'user', content: 'ลงขายสินค้าในรูปนี้', image: photo.url });
            this.scroll();
            this.$dispatch('eve-product:photo', { file: photo.blob, text: text });
        },

        submit() {
            if (this.mic) return;
            this.micSay = '';
            if (this.photo && config.canList && /ลงขาย|(ลง|เพิ่ม|ขึ้น|กรอก)\s*(ขาย)?\s*(สินค้า|เมนู)/.test(this.input)) this.listPhoto();
            else this.send();
        },

        // ───────── ไมค์ ─────────

        toggleMic() {
            if (this.mic === 'text') return;
            if (this.mic) { this.stopMic(); return; }
            if (this.busy) return;
            this.stopSpeak();            // ไม่งั้นไมค์จะได้ยินเสียงน้อง Eve เอง
            this.micSay = '';
            this.typed = this.input.trim();
            this.mic = 'start';
            seq++;
            if (this.speechBroken) this.record(seq); else this.listen(seq);
        },

        /** พูดจบแล้ว → ปิดรับเสียงและส่ง */
        stopMic() {
            if (speech) {
                var mine = seq;
                try { speech.stop(); } catch (e) {}
                // Safari บางรุ่นไม่ส่ง onend หลัง stop()
                timers.push(setTimeout(() => { if (mine === seq) this.heard(mine, speech && speech.eveText || ''); }, 1500));
            } else if (recorder && recorder.state !== 'inactive') recorder.stop();
            else this.cancelMic();       // ยังรอหน้าต่างขออนุญาตอยู่
        },

        cancelMic() {
            if (!this.mic) return;
            seq++;
            var old = speech, rec = recorder;
            release();
            if (old) { try { old.abort(); } catch (e) {} }
            if (rec && rec.state !== 'inactive') { try { rec.stop(); } catch (e) {} }
            this.mic = '';
            this.input = this.typed;
        },

        listen(mine) {
            var r = speech = new Speech(), problem = '';
            r.lang = 'th-TH'; r.interimResults = true; r.continuous = false; r.maxAlternatives = 1;
            r.eveText = '';
            r.onstart = () => { if (mine === seq) { this.mic = 'listen'; clearTimeout(wait); } };
            r.onresult = (e) => {
                if (mine !== seq) return;
                r.eveText = Array.from(e.results).map((x) => x[0].transcript).join('').trim();
                this.input = this.join(r.eveText);
            };
            r.onerror = (e) => { problem = e.error || 'unknown'; };
            r.onend = () => {
                if (mine !== seq) return;
                if (r.eveText) { this.heard(mine, r.eveText); return; }
                if (problem === 'not-allowed' && canRecord) { this.checkBlocked(mine); return; }
                if (!problem || problem === 'no-speech' || problem === 'aborted') { this.heard(mine, ''); return; }
                if (problem === 'audio-capture') { this.failMic(mine, 'ไม่พบไมค์ในเครื่องนี้ค่ะ ต่อไมค์แล้วกดใหม่ หรือพิมพ์แทนได้เลย'); return; }
                this.fallback(mine);     // network / service-not-allowed / language-not-supported
            };
            // เบราว์เซอร์ในแอปบางตัวมี API แต่ไม่เคยเริ่มฟัง
            var wait = setTimeout(() => { if (mine === seq && this.mic === 'start') { r.onend = null; try { r.abort(); } catch (e) {} this.fallback(mine); } }, START_WAIT_MS);
            timers.push(wait);
            try { r.start(); } catch (e) { this.fallback(mine); }
        },

        /** ไม่อนุญาตจริง หรือแค่เบราว์เซอร์นี้ห้ามถอดเสียงเอง (Safari แบบติดตั้งบนหน้าจอ) → อัดเสียงแทนได้ */
        async checkBlocked(mine) {
            var state = '';
            try { state = (await navigator.permissions.query({ name: 'microphone' })).state; } catch (e) {}
            if (mine !== seq) return;
            if (state === 'denied') this.failMic(mine, config.blocked); else this.fallback(mine);
        },

        fallback(mine) {
            if (mine !== seq) return;
            release();
            this.speechBroken = true;    // รอบต่อไปไม่ต้องลองทางที่ใช้ไม่ได้อีก
            if (canRecord) this.record(mine);
            else this.failMic(mine, 'เบราว์เซอร์นี้ใช้ไมค์ไม่ได้ค่ะ ลองเปิดเว็บด้วย Chrome หรือ Safari หรือพิมพ์แทนได้เลย');
        },

        async record(mine) {
            this.mic = 'start';
            var got;
            try {
                got = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } });
            } catch (e) {
                this.failMic(mine, e && e.name === 'NotFoundError' ? 'ไม่พบไมค์ในเครื่องนี้ค่ะ ต่อไมค์แล้วกดใหม่ หรือพิมพ์แทนได้เลย'
                    : e && e.name === 'NotReadableError' ? 'ไมค์ถูกแอปอื่นใช้อยู่ค่ะ ปิดแอปนั้นแล้วกดใหม่' : config.blocked);
                return;
            }
            if (mine !== seq) { got.getTracks().forEach((t) => t.stop()); return; }   // ยกเลิกระหว่างรออนุญาต
            stream = got;
            var type = REC_TYPES.find((t) => { try { return MediaRecorder.isTypeSupported(t); } catch (e) { return false; } });
            var chunks = [], rec;
            try {
                rec = recorder = new MediaRecorder(stream, type ? { mimeType: type, audioBitsPerSecond: 32000 } : {});
            } catch (e) { this.failMic(mine, 'เบราว์เซอร์นี้อัดเสียงไม่ได้ค่ะ พิมพ์แทนได้เลยนะคะ'); return; }
            rec.ondataavailable = (e) => { if (e.data && e.data.size) chunks.push(e.data); };
            rec.onstop = () => {
                if (mine !== seq) return;
                var mime = (rec.mimeType || type || 'audio/webm').split(';')[0];
                release();
                this.transcribe(mine, new Blob(chunks, { type: mime }), /mp4|aac/.test(mime) ? 'm4a' : (/ogg/.test(mime) ? 'ogg' : 'webm'));
            };
            rec.start(250);
            this.mic = 'listen';
            var stop = () => { if (mine === seq && rec.state !== 'inactive') rec.stop(); };
            timers.push(setTimeout(stop, MAX_RECORD_MS));
            this.stopWhenQuiet(stop);
        },

        /** พูดจบแล้วเงียบ → หยุดเอง (วัดเสียงไม่ได้ก็กดปุ่มหยุดเองได้) */
        stopWhenQuiet(stop) {
            try {
                var AC = window.AudioContext || window.webkitAudioContext;
                meter = new AC();
                if (meter.state === 'suspended') meter.resume();
                var an = meter.createAnalyser(), buf = new Uint8Array(1024), spoke = 0, last = 0;
                an.fftSize = 1024;
                meter.createMediaStreamSource(stream).connect(an);
                timers.push(setInterval(() => {
                    an.getByteTimeDomainData(buf);
                    var sum = 0;
                    for (var i = 0; i < buf.length; i++) { var v = (buf[i] - 128) / 128; sum += v * v; }
                    if (Math.sqrt(sum / buf.length) > 0.03) { spoke++; last = Date.now(); }
                    else if (spoke >= 3 && Date.now() - last > SILENCE_MS) stop();
                }, 100));
            } catch (e) { /* หยุดด้วยปุ่มแทน */ }
        },

        async transcribe(mine, blob, ext) {
            if (blob.size < 1000) { this.heard(mine, ''); return; }
            this.mic = 'text';
            var body = new FormData(), res = null, data = null, ctrl = new AbortController();
            body.append('audio', blob, 'speech.' + ext);
            timers.push(setTimeout(() => ctrl.abort(), 45000));
            try {
                res = await fetch(config.voiceUrl, {
                    method: 'POST', body: body, signal: ctrl.signal,
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || this.csrf },
                });
                data = await res.json().catch(() => null);
            } catch (e) { /* ข้อความรวมด้านล่าง */ }
            if (mine !== seq) return;
            if (res && res.ok && data && data.success) { this.heard(mine, data.data.text); return; }
            this.failMic(mine, !res ? 'เชื่อมต่อไม่ได้ค่ะ ตรวจอินเทอร์เน็ตแล้วกดไมค์ใหม่นะคะ'
                : res.status === 419 ? 'หน้านี้เปิดค้างไว้นานค่ะ รีเฟรชหน้าแล้วพูดใหม่นะคะ'
                : (data && data.code && data.message) || (res.status === 429 ? 'กดไมค์ถี่ไปนิดค่ะ รอสักครู่แล้วลองใหม่นะคะ' : 'ฟังไม่สำเร็จค่ะ ลองพูดใหม่ หรือพิมพ์แทนนะคะ'));
        },

        /** จบรอบไมค์: ได้คำ → ส่งเลย · ไม่ได้ → บอกให้ลองใหม่ */
        heard(mine, text) {
            if (mine !== seq) return;
            text = String(text || '').trim();
            if (!text) { this.failMic(mine, 'ยังไม่ได้ยินเสียงค่ะ กดไมค์แล้วพูดใกล้ๆ อีกครั้งนะคะ'); return; }
            seq++;
            release();
            this.mic = '';
            this.input = this.join(text);
            this.submit();
        },

        failMic(mine, message) {
            if (mine !== seq) return;
            this.cancelMic();
            this.micSay = message;
        },

        join(text) { return ((this.typed ? this.typed + ' ' : '') + text).slice(0, 500); },
    };
}
