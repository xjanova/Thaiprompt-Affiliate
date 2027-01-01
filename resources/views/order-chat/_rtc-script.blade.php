{{--
 | 💬📞 ตัวช่วย WebRTC + อัดเสียงของแชทออเดอร์ (2026-12-20) — ใช้ร่วมกัน 2 ที่
 |   - order-chat/_widget.blade.php      : หน้าออเดอร์บนเว็บ (ผู้ซื้อ · ร้าน · ไรเดอร์)
 |   - order-chat/call-engine.blade.php  : หน้าเครื่องโทรที่แอปเปิดใน WebView
 |
 | window.OrderChatPeer      : ห่อ RTCPeerConnection เสียงอย่างเดียว (offer/answer + trickle ICE)
 |                             สายที่เซิร์ฟเวอร์ให้บันทึก (record_url ติดมากับ iceServers) อัดเสียงสองฝั่งส่งขึ้นเองเป็นช่วง
 | window.OrderChatRecorder  : อัดข้อความเสียงด้วย MediaRecorder (webm/opus · mp4/aac · ogg) จำกัดความยาว
 | ไม่มี signaling ในไฟล์นี้ — ผู้เรียกส่ง SDP/candidate ผ่าน API เอง
--}}
<script>
(function () {
    'use strict';
    if (window.OrderChatPeer) {
        return;
    }

    /** เบราว์เซอร์/WebView นี้โทรได้ไหม (มี WebRTC + ขอไมค์ได้ + เป็น https หรือ localhost) */
    function rtcSupported() {
        try {
            return !!(window.RTCPeerConnection && navigator.mediaDevices && navigator.mediaDevices.getUserMedia && window.isSecureContext !== false);
        } catch (e) {
            return false;
        }
    }

    /**
     * สายเสียงหนึ่งสาย — handlers: onCandidate(init) · onState(state) · onRemoteAudio()
     */
    function OrderChatPeer(iceServers, handlers) {
        this.handlers = handlers || {};
        this.stream = null;
        this.remoteQueue = [];
        this.closed = false;
        this.recordUrl = pickRecordUrl(iceServers);
        this.recording = null;
        this.remoteStream = null;
        this.audio = new Audio();
        this.audio.autoplay = true;
        this.audio.setAttribute('playsinline', '');

        var self = this;
        this.pc = new RTCPeerConnection({ iceServers: Array.isArray(iceServers) ? iceServers : [] });
        this.pc.onicecandidate = function (e) {
            if (e.candidate && self.handlers.onCandidate) {
                self.handlers.onCandidate(typeof e.candidate.toJSON === 'function' ? e.candidate.toJSON() : {
                    candidate: e.candidate.candidate,
                    sdpMid: e.candidate.sdpMid,
                    sdpMLineIndex: e.candidate.sdpMLineIndex,
                });
            }
        };
        this.pc.ontrack = function (e) {
            var stream = (e.streams && e.streams[0]) || new MediaStream([e.track]);
            self.audio.srcObject = stream;
            self.remoteStream = stream;
            self._maybeRecord();
            var p = self.audio.play();
            if (p && p.catch) {
                p.catch(function () { /* autoplay ถูกบล็อก — ผู้ใช้กดปุ่มอยู่แล้วจึงแทบไม่เกิด */ });
            }
            if (self.handlers.onRemoteAudio) {
                self.handlers.onRemoteAudio();
            }
        };
        var report = function () {
            var state = self.pc.connectionState || self.pc.iceConnectionState;
            self._maybeRecord();
            if (self.handlers.onState) {
                self.handlers.onState(state);
            }
        };
        this.pc.onconnectionstatechange = report;
        this.pc.oniceconnectionstatechange = function () {
            if (!('connectionState' in self.pc)) {
                report();
            }
        };
    }

    OrderChatPeer.supported = rtcSupported;

    /** เปิดไมค์ + ใส่เสียงเข้าสาย (ปฏิเสธสิทธิ์ = throw) */
    OrderChatPeer.prototype.openMic = function () {
        var self = this;
        return navigator.mediaDevices.getUserMedia({
            audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true },
            video: false,
        }).then(function (stream) {
            if (self.closed) {
                stream.getTracks().forEach(function (t) { t.stop(); });
                throw new Error('closed');
            }
            self.stream = stream;
            stream.getTracks().forEach(function (t) { self.pc.addTrack(t, stream); });
        });
    };

    OrderChatPeer.prototype.createOffer = function () {
        var pc = this.pc;
        return pc.createOffer({ offerToReceiveAudio: true }).then(function (offer) {
            return pc.setLocalDescription(offer);
        }).then(function () {
            return pc.localDescription.sdp;
        });
    };

    OrderChatPeer.prototype.acceptOffer = function (sdp) {
        var self = this;
        var pc = this.pc;
        return pc.setRemoteDescription({ type: 'offer', sdp: sdp }).then(function () {
            return self._flushRemote();
        }).then(function () {
            return pc.createAnswer();
        }).then(function (answer) {
            return pc.setLocalDescription(answer);
        }).then(function () {
            return pc.localDescription.sdp;
        });
    };

    /** ใส่ answer ครั้งเดียว (โพลสายเรียกซ้ำได้ — คืน promise เดิม ไม่ setRemoteDescription ซ้อน) */
    OrderChatPeer.prototype.setAnswer = function (sdp) {
        var self = this;
        if (!this._answerPromise) {
            this._answerPromise = this.pc.setRemoteDescription({ type: 'answer', sdp: sdp }).then(function () {
                return self._flushRemote();
            });
        }
        return this._answerPromise;
    };

    /** candidate ของอีกฝั่ง (ยังไม่มี remote description = เก็บไว้ก่อน) */
    OrderChatPeer.prototype.addRemoteCandidates = function (list) {
        var self = this;
        (list || []).forEach(function (c) {
            if (c && c.candidate) {
                self.remoteQueue.push(c);
            }
        });
        if (!this.pc.remoteDescription) {
            return Promise.resolve();
        }
        return this._flushRemote();
    };

    OrderChatPeer.prototype._flushRemote = function () {
        var pc = this.pc;
        var queue = this.remoteQueue.splice(0);
        return Promise.all(queue.map(function (c) {
            return pc.addIceCandidate(c).catch(function () { /* candidate เสีย 1 ตัวไม่ทำให้สายล้ม */ });
        }));
    };

    OrderChatPeer.prototype.setMuted = function (muted) {
        if (this.stream) {
            this.stream.getAudioTracks().forEach(function (t) { t.enabled = !muted; });
        }
    };

    /** เริ่มบันทึกเมื่อสายติดและมีเสียงครบสองฝั่ง — อัดไม่ได้ก็คุยต่อได้ตามปกติ */
    OrderChatPeer.prototype._maybeRecord = function () {
        var state = this.pc.connectionState || this.pc.iceConnectionState;
        if (!this.recordUrl || this.recording || this.closed || !this.stream || !this.remoteStream
            || (state !== 'connected' && state !== 'completed')) {
            return;
        }
        try {
            this.recording = new CallRecording(this.recordUrl, this.stream, this.remoteStream);
        } catch (e) {
            this.recordUrl = null;
        }
    };

    OrderChatPeer.prototype.close = function () {
        this.closed = true;
        if (this.recording) {
            this.recording.finish();
            this.recording = null;
        }
        try {
            if (this.stream) {
                this.stream.getTracks().forEach(function (t) { t.stop(); });
            }
        } catch (e) { /* ปิดไปแล้ว */ }
        try {
            this.pc.close();
        } catch (e) { /* ปิดไปแล้ว */ }
        try {
            this.audio.pause();
            this.audio.srcObject = null;
        } catch (e) { /* ไม่มีเสียง */ }
    };

    // =====================================================
    // บันทึกเสียงสาย (หลักฐานกันโกง) — ส่งขึ้นทุก 10 วินาที ปิดหน้ากลางสายจึงหายแค่ช่วงท้าย
    // =====================================================

    /** ลิงก์ส่งเสียงที่เซิร์ฟเวอร์ลงชื่อไว้ (รับเฉพาะทางในเว็บเดียวกัน) */
    function pickRecordUrl(iceServers) {
        var list = Array.isArray(iceServers) ? iceServers : [];
        for (var i = 0; i < list.length; i++) {
            var url = list[i] && list[i].record_url;
            if (typeof url === 'string' && url.indexOf('/api/v1/order-chat/recordings') === 0) {
                return url;
            }
        }
        return null;
    }

    function CallRecording(url, local, remote) {
        var self = this;
        var type = pickRecType();
        var Ctx = window.AudioContext || window.webkitAudioContext;
        if (type === null || !Ctx) {
            throw new Error('unsupported');
        }
        this.url = url;
        this.queue = [];
        this.seq = 0;
        this.tries = 0;
        this.busy = false;
        this.dead = false;
        this.ending = false;
        this.ctx = new Ctx();
        try {
            var out = this.ctx.createMediaStreamDestination();
            this.ctx.createMediaStreamSource(local).connect(out);
            this.ctx.createMediaStreamSource(remote).connect(out);
            if (this.ctx.state === 'suspended') {
                this.ctx.resume().catch(function () { /* เบราว์เซอร์ไม่ให้เริ่ม = ได้ไฟล์เงียบ */ });
            }
            this.rec = type
                ? new MediaRecorder(out.stream, { mimeType: type, audioBitsPerSecond: 24000 })
                : new MediaRecorder(out.stream);
            this.rec.ondataavailable = function (e) {
                if (e.data && e.data.size > 0) {
                    self.queue.push({ seq: self.seq++, blob: e.data, last: false });
                    self._pump();
                }
            };
            this.rec.onstop = function () {
                self.queue.push({ seq: self.seq, blob: null, last: true });
                self._pump();
                self.ctx.close().catch(function () { /* ปิดไปแล้ว */ });
            };
            this.rec.start(10000);
        } catch (e) {
            this.ctx.close().catch(function () { /* ปิดไปแล้ว */ });
            throw e;
        }
    }

    CallRecording.prototype.finish = function () {
        this.ending = true;
        try {
            if (this.rec.state !== 'inactive') {
                this.rec.stop();
            }
        } catch (e) { /* หยุดไปแล้ว */ }
    };

    /** ส่งทีละชิ้นตามลำดับ (ไฟล์ต่อกันได้เฉพาะเรียงครบ) — เน็ตสะดุดลองใหม่ เซิร์ฟเวอร์ไม่รับ = เลิกส่ง */
    CallRecording.prototype._pump = function () {
        var self = this;
        if (this.busy || this.dead || !this.queue.length) {
            return;
        }
        this.busy = true;
        var item = this.queue[0];
        var again = function () {
            self.tries++;
            if (self.tries > 8) {
                self.dead = true;
                self.queue = [];
                return;
            }
            setTimeout(function () { self.busy = false; self._pump(); }, Math.min(15000, 500 * Math.pow(2, self.tries)));
        };
        fetch(this.url, {
            method: 'POST',
            body: item.blob || '',
            credentials: 'omit',
            // ปิดหน้าทันทีหลังวางสาย เบราว์เซอร์ยังส่งชิ้นท้ายให้ (รับได้ไม่เกิน 64 KB)
            keepalive: this.ending && (!item.blob || item.blob.size < 60000),
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/octet-stream',
                'X-Rec-Seq': String(item.seq),
                'X-Rec-Last': item.last ? '1' : '0',
            },
        }).then(function (res) {
            if (res.ok) {
                self.queue.shift();
                self.tries = 0;
                self.busy = false;
                self._pump();
            } else if (res.status >= 500 || res.status === 429) {
                again();
            } else {
                self.dead = true;
                self.queue = [];
            }
        }).catch(again);
    };

    // =====================================================
    // อัดข้อความเสียง
    // =====================================================

    var REC_TYPES = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg;codecs=opus', 'audio/ogg'];

    function pickRecType() {
        if (!window.MediaRecorder) {
            return null;
        }
        for (var i = 0; i < REC_TYPES.length; i++) {
            try {
                if (!MediaRecorder.isTypeSupported || MediaRecorder.isTypeSupported(REC_TYPES[i])) {
                    return REC_TYPES[i];
                }
            } catch (e) { /* ลองชนิดถัดไป */ }
        }
        return '';
    }

    /**
     * ตัวอัดเสียง — start(maxSeconds, onTick, onAutoStop) · stop() → Promise<{blob, mime, durationMs, ext}> · cancel()
     */
    function OrderChatRecorder() {
        this.rec = null;
        this.stream = null;
        this.chunks = [];
        this.startedAt = 0;
        this.timer = null;
        this.resolveStop = null;
    }

    OrderChatRecorder.supported = function () {
        try {
            return !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia && window.MediaRecorder && pickRecType() !== null);
        } catch (e) {
            return false;
        }
    };

    OrderChatRecorder.prototype.start = function (maxSeconds, onTick, onAutoStop) {
        var self = this;
        var type = pickRecType();
        return navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true }, video: false })
            .then(function (stream) {
                self.stream = stream;
                self.chunks = [];
                self.rec = type ? new MediaRecorder(stream, { mimeType: type, audioBitsPerSecond: 32000 }) : new MediaRecorder(stream);
                self.rec.ondataavailable = function (e) {
                    if (e.data && e.data.size > 0) {
                        self.chunks.push(e.data);
                    }
                };
                self.rec.onstop = function () {
                    var durationMs = Date.now() - self.startedAt;
                    var mime = (self.rec && self.rec.mimeType) || type || 'audio/webm';
                    var blob = new Blob(self.chunks, { type: mime.split(';')[0] });
                    self._release();
                    if (self.resolveStop) {
                        var ext = /mp4|aac|m4a/.test(mime) ? 'm4a' : (/ogg/.test(mime) ? 'ogg' : 'webm');
                        self.resolveStop({ blob: blob, mime: mime.split(';')[0], durationMs: durationMs, ext: ext });
                        self.resolveStop = null;
                    }
                };
                self.startedAt = Date.now();
                self.rec.start(250);
                self.timer = setInterval(function () {
                    var sec = Math.floor((Date.now() - self.startedAt) / 1000);
                    if (onTick) {
                        onTick(sec);
                    }
                    if (sec >= maxSeconds && onAutoStop) {
                        onAutoStop();
                    }
                }, 250);
            });
    };

    OrderChatRecorder.prototype.stop = function () {
        var self = this;
        return new Promise(function (resolve) {
            if (!self.rec || self.rec.state === 'inactive') {
                self._release();
                resolve(null);
                return;
            }
            self.resolveStop = resolve;
            self.rec.stop();
        });
    };

    OrderChatRecorder.prototype.cancel = function () {
        this.resolveStop = null;
        try {
            if (this.rec && this.rec.state !== 'inactive') {
                this.rec.stop();
            }
        } catch (e) { /* หยุดไปแล้ว */ }
        this._release();
    };

    OrderChatRecorder.prototype._release = function () {
        if (this.timer) {
            clearInterval(this.timer);
            this.timer = null;
        }
        if (this.stream) {
            this.stream.getTracks().forEach(function (t) { t.stop(); });
            this.stream = null;
        }
    };

    window.OrderChatPeer = OrderChatPeer;
    window.OrderChatRecorder = OrderChatRecorder;
})();
</script>
