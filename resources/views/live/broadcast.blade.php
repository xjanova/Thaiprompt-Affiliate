{{--
 | หน้าส่งภาพไลฟ์สำหรับ WebView ในแอปผู้ขาย (โหมด WebRTC / WHIP)
 | ข้อมูลจาก LiveController@broadcast:
 |   $live     App\Models\LiveSession
 |   $whipUrl  URL ส่งภาพของ Cloudflare Stream — ⚠️ ความลับของผู้ไลฟ์ หน้านี้เปิดได้ด้วยลิงก์มีลายเซ็นเท่านั้น
 |   $pingUrl  ลิงก์สัญญาณชีพ (มีลายเซ็น) — เรียกทุก 30 วิ ระหว่างส่งภาพ ให้ live:tick รู้ว่าผู้ไลฟ์ยังอยู่
 |
 | หน้านี้ทำแค่ "ส่งภาพจากกล้อง" — การเปิดไลฟ์ให้คนดูเห็น (POST /api/v1/seller/live/{id}/start) แอปเป็นคนสั่ง
 | แจ้งสถานะกลับแอปผ่าน window.ReactNativeWebView.postMessage({type, ...})
 | ข้อจำกัดของโหมดนี้: อัดเก็บไม่ได้ และส่งต่อไป Facebook/YouTube/TikTok ไม่ได้ (ต้องใช้โหมด RTMPS)
 --}}
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, user-scalable=no">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>ส่งภาพไลฟ์ · {{ $live->title }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-screen overflow-hidden bg-black text-white">
<div x-data="liveBroadcaster(@js(['whipUrl' => $whipUrl, 'pingUrl' => $pingUrl, 'sessionId' => (int) $live->id]))" class="relative flex h-full flex-col">
    <video x-ref="preview" autoplay muted playsinline class="absolute inset-0 h-full w-full object-cover" :class="facing === 'user' ? '-scale-x-100' : ''"></video>

    <div class="relative z-10 flex items-center justify-between gap-2 bg-gradient-to-b from-black/70 to-transparent p-4">
        <div class="min-w-0">
            <div class="truncate text-sm font-bold">{{ $live->title }}</div>
            <div class="mt-0.5 flex items-center gap-2 text-xs">
                <span class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 font-bold"
                      :class="state === 'publishing' ? 'bg-red-600' : 'bg-white/20'">
                    <span class="h-2 w-2 rounded-full bg-white" :class="state === 'publishing' ? 'animate-pulse' : ''"></span>
                    <span x-text="stateLabel"></span>
                </span>
            </div>
        </div>
    </div>

    <div x-show="error" x-text="error" class="relative z-10 mx-4 rounded-xl bg-rose-600/90 px-4 py-3 text-sm font-semibold" role="alert"></div>

    <div class="relative z-10 mt-auto flex items-center justify-center gap-3 bg-gradient-to-t from-black/80 to-transparent p-5 pb-8">
        <button type="button" @click="toggleMic()" :disabled="!stream"
                class="flex h-12 w-12 items-center justify-center rounded-full bg-white/20 text-lg backdrop-blur disabled:opacity-40"
                :aria-label="micOn ? 'ปิดไมค์' : 'เปิดไมค์'">
            <span x-text="micOn ? '🎙️' : '🔇'"></span>
        </button>

        <button type="button" @click="state === 'publishing' || state === 'connecting' ? stop() : publish()" :disabled="!stream || busy"
                class="min-h-[52px] flex-1 rounded-full px-6 text-base font-extrabold shadow-lg transition active:scale-95 disabled:opacity-50"
                :class="state === 'publishing' || state === 'connecting' ? 'bg-white text-red-600' : 'bg-red-600 text-white'">
            <span x-text="buttonLabel"></span>
        </button>

        <button type="button" @click="switchCamera()" :disabled="!stream || busy"
                class="flex h-12 w-12 items-center justify-center rounded-full bg-white/20 text-lg backdrop-blur disabled:opacity-40"
                aria-label="สลับกล้อง">🔄</button>
    </div>
</div>

<script>
    /**
     * ตัวส่งภาพ WHIP (WebRTC-HTTP Ingestion) ไป Cloudflare Stream
     */
    function liveBroadcaster(config) {
        return {
            state: 'idle', // idle | preview | connecting | publishing | stopped
            error: '',
            busy: false,
            stream: null,
            pc: null,
            resourceUrl: null,
            facing: 'user',
            micOn: true,
            pingTimer: null,

            async init() {
                window.addEventListener('pagehide', () => this.stop());
                await this.openCamera();
            },

            get stateLabel() {
                return { idle: 'กำลังเปิดกล้อง', preview: 'พร้อมส่งภาพ', connecting: 'กำลังเชื่อมต่อ', publishing: 'กำลังส่งภาพ', stopped: 'หยุดส่งภาพแล้ว' }[this.state];
            },

            get buttonLabel() {
                if (this.state === 'connecting') { return 'กำลังเชื่อมต่อ… แตะเพื่อยกเลิก'; }
                return this.state === 'publishing' ? 'หยุดส่งภาพ' : 'เริ่มส่งภาพ';
            },

            notifyApp(type, extra) {
                try {
                    if (window.ReactNativeWebView) {
                        window.ReactNativeWebView.postMessage(JSON.stringify(Object.assign({ type: type, sessionId: config.sessionId }, extra || {})));
                    }
                } catch (e) { /* เปิดในเบราว์เซอร์ธรรมดาก็ใช้งานได้ */ }
            },

            async openCamera() {
                this.error = '';
                if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                    this.error = 'อุปกรณ์นี้ไม่รองรับการส่งภาพจากกล้อง กรุณาอัปเดตแอป';
                    this.notifyApp('error', { reason: 'unsupported' });
                    return;
                }

                try {
                    const next = await navigator.mediaDevices.getUserMedia({
                        video: { facingMode: this.facing, width: { ideal: 1280 }, height: { ideal: 720 }, frameRate: { ideal: 30 } },
                        audio: { echoCancellation: true, noiseSuppression: true }
                    });

                    // สลับกล้องระหว่างส่งภาพ: เปลี่ยนแทร็กในการเชื่อมต่อเดิม ไม่ต้องต่อใหม่
                    if (this.pc) {
                        for (const sender of this.pc.getSenders()) {
                            const track = sender.track && next.getTracks().find((t) => t.kind === sender.track.kind);
                            if (track) { await sender.replaceTrack(track); }
                        }
                    }

                    if (this.stream) { this.stream.getTracks().forEach((t) => t.stop()); }
                    this.stream = next;
                    this.stream.getAudioTracks().forEach((t) => { t.enabled = this.micOn; });
                    this.$refs.preview.srcObject = next;
                    if (this.state === 'idle' || this.state === 'stopped') { this.state = 'preview'; }
                    this.notifyApp('ready');
                } catch (e) {
                    this.error = e && e.name === 'NotAllowedError'
                        ? 'แอปยังไม่ได้รับอนุญาตให้ใช้กล้องและไมโครโฟน กรุณาเปิดสิทธิ์ในการตั้งค่าเครื่อง'
                        : 'เปิดกล้องไม่สำเร็จ กรุณาปิดแอปอื่นที่ใช้กล้องแล้วลองใหม่';
                    this.notifyApp('error', { reason: 'camera' });
                }
            },

            async switchCamera() {
                if (this.busy) { return; }
                this.busy = true;
                this.facing = this.facing === 'user' ? 'environment' : 'user';
                await this.openCamera();
                this.busy = false;
            },

            toggleMic() {
                this.micOn = !this.micOn;
                if (this.stream) { this.stream.getAudioTracks().forEach((t) => { t.enabled = this.micOn; }); }
            },

            async publish() {
                if (this.busy || !this.stream || this.pc) { return; }
                this.busy = true;
                this.error = '';
                this.state = 'connecting';

                try {
                    const pc = new RTCPeerConnection({ iceServers: [{ urls: 'stun:stun.cloudflare.com:3478' }], bundlePolicy: 'max-bundle' });
                    this.pc = pc;
                    this.stream.getTracks().forEach((track) => pc.addTransceiver(track, { direction: 'sendonly' }));

                    pc.addEventListener('connectionstatechange', () => {
                        if (this.pc !== pc) { return; }
                        if (pc.connectionState === 'connected') {
                            this.state = 'publishing';
                            this.startPing();
                            this.notifyApp('publishing');
                        } else if (pc.connectionState === 'failed' || pc.connectionState === 'disconnected') {
                            this.error = 'สัญญาณหลุด กรุณาตรวจสอบอินเทอร์เน็ตแล้วกดเริ่มส่งภาพอีกครั้ง';
                            this.stop(true);
                        }
                    });

                    await pc.setLocalDescription(await pc.createOffer());
                    await this.waitForIce(pc);

                    const controller = new AbortController();
                    const timer = setTimeout(() => controller.abort(), 15000);
                    let res;
                    try {
                        res = await fetch(config.whipUrl, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/sdp' },
                            body: pc.localDescription.sdp,
                            signal: controller.signal,
                            referrerPolicy: 'no-referrer'
                        });
                    } finally {
                        clearTimeout(timer);
                    }

                    if (!res.ok) { throw new Error('whip ' + res.status); }
                    if (this.pc !== pc) { return; } // ผู้ใช้กดยกเลิกระหว่างรอ

                    const location = res.headers.get('Location');
                    this.resourceUrl = location ? new URL(location, config.whipUrl).toString() : null;
                    await pc.setRemoteDescription({ type: 'answer', sdp: await res.text() });
                } catch (e) {
                    if (this.state !== 'stopped') {
                        this.error = 'เริ่มส่งภาพไม่สำเร็จ กรุณาตรวจสอบอินเทอร์เน็ตแล้วลองใหม่';
                        this.stop(true);
                    }
                } finally {
                    this.busy = false;
                }
            },

            waitForIce(pc) {
                // รอรวบรวมเส้นทางเชื่อมต่อให้ครบ แต่ไม่เกิน 2 วินาที (เครือข่ายมือถือบางแห่งไม่เคยครบ)
                return new Promise((resolve) => {
                    if (pc.iceGatheringState === 'complete') { resolve(); return; }
                    const timer = setTimeout(resolve, 2000);
                    pc.addEventListener('icegatheringstatechange', () => {
                        if (pc.iceGatheringState === 'complete') { clearTimeout(timer); resolve(); }
                    });
                });
            },

            // สัญญาณชีพ: ระหว่างส่งภาพบอกเซิร์ฟเวอร์ทุก 30 วิ ว่าผู้ไลฟ์ยังอยู่ · เซิร์ฟเวอร์ตอบ active=false = ไลฟ์จบแล้ว
            startPing() {
                this.stopPing();
                const beat = async () => {
                    try {
                        const res = await fetch(config.pingUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                        const json = res.ok ? await res.json() : null;
                        if (json && json.data && json.data.active === false && this.pc) {
                            this.error = 'ไลฟ์นี้จบแล้ว';
                            this.stop(true);
                        }
                    } catch (e) { /* เน็ตสะดุดชั่วคราว รอบหน้าลองใหม่ */ }
                };
                beat();
                this.pingTimer = setInterval(beat, 30000);
            },

            stopPing() {
                if (this.pingTimer) { clearInterval(this.pingTimer); this.pingTimer = null; }
            },

            stop(keepError) {
                this.stopPing();
                const pc = this.pc;
                this.pc = null;
                if (pc) { try { pc.close(); } catch (e) { /* ข้าม */ } }

                // แจ้ง Cloudflare ว่าเลิกส่ง (ไม่สำเร็จก็ไม่เป็นไร — ปิดการเชื่อมต่อไปแล้ว)
                if (this.resourceUrl) {
                    try { fetch(this.resourceUrl, { method: 'DELETE', keepalive: true, referrerPolicy: 'no-referrer' }).catch(() => {}); } catch (e) { /* ข้าม */ }
                    this.resourceUrl = null;
                }

                if (!keepError) { this.error = ''; }
                if (this.state === 'publishing' || this.state === 'connecting') {
                    this.state = this.stream ? 'preview' : 'stopped';
                    this.notifyApp('stopped');
                }
            }
        };
    }
</script>
</body>
</html>
