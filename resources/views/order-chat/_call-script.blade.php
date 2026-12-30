{{--
 | 📞 การโทรในระบบบนหน้าเว็บ (Alpine) — ใช้ร่วมกัน 3 ที่ (2026-12-30)
 |   - order-chat/_widget.blade.php            : แชท/โทรของออเดอร์
 |   - components/shop/call-button.blade.php    : ปุ่ม "โทรหาร้าน" ที่หน้าร้านและหน้าสินค้า
 |   - components/seller/shop-call.blade.php    : จอรับสายสอบถามในหน้าเว็บของร้าน
 |
 | ต้องโหลด order-chat/_rtc-script ก่อนไฟล์นี้
 | window.orderCallApi(method, url, body) : เรียก JSON → { ok, status, data, code, message } (ไม่ throw)
 | window.orderCallMixin(opts)            : ค่า + ฟังก์ชันของสาย 1 สาย เอาไป Object.assign กับคอมโพเนนต์
 |   opts.callsBase                 /order-chat/calls
 |   opts.iceUrl(callId|null)       ลิงก์ขอ ICE servers (null = ก่อนโทรออก)
 |   opts.stopOnIceError            true = เซิร์ฟเวอร์ไม่ให้โทร (ขอ ICE ไม่ผ่าน) → บอกเหตุผลเลย ไม่ต้องขอไมค์
 |   opts.onCallClosed()            จอสายปิดแล้ว (this = คอมโพเนนต์)
 |   opts.keepRingingOnMicError     true = เครื่องนี้เปิดไมค์ไม่ได้ ไม่ต้องตัดสาย (ร้านอาจรับจากเครื่องอื่นได้)
 |   opts.leaveRinging              true = ปิดหน้า/เปลี่ยนหน้าตอนสายยังดังเข้า ไม่ต้องปฏิเสธสาย (หน้าถัดไปดังต่อ)
--}}
<script>
(function () {
    'use strict';
    if (window.orderCallMixin) {
        return;
    }

    var MIC_ERROR = 'เปิดไมโครโฟนไม่ได้ อนุญาตสิทธิ์ไมโครโฟนในเบราว์เซอร์แล้วลองใหม่นะ';
    var CLOSED = ['ended', 'declined', 'missed', 'cancelled', 'failed'];

    function csrf() {
        return (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    }

    window.orderCallApi = function (method, url, body) {
        var headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() };
        var opts = { method: method, headers: headers, credentials: 'same-origin' };
        if (body instanceof FormData) {
            opts.body = body;
        } else if (body !== undefined) {
            headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(body);
        }
        return fetch(url, opts).then(function (res) {
            if (res.status === 304) {
                return { ok: true, status: 304, data: null, etag: res.headers.get('ETag') };
            }
            return res.json().catch(function () { return {}; }).then(function (json) {
                return {
                    ok: res.ok && json.success !== false,
                    status: res.status,
                    data: json.data,
                    code: json.code || null,
                    message: json.message || (res.status === 419 ? 'หน้าเว็บหมดอายุ รีเฟรชหน้าแล้วลองใหม่นะ' : 'เกิดข้อผิดพลาด ลองใหม่อีกครั้งนะ'),
                    etag: res.headers.get('ETag'),
                };
            });
        }).catch(function () {
            return { ok: false, status: 0, data: null, code: 'NETWORK', message: 'เชื่อมต่อไม่ได้ ตรวจสอบอินเทอร์เน็ตแล้วลองใหม่นะ' };
        });
    };
    var api = window.orderCallApi;

    window.orderCallMixin = function (opts) {
        return {
            rtcOk: !!(window.OrderChatPeer && window.OrderChatPeer.supported()),
            error: '',
            call: null,
            callPhase: 'idle',
            callBusy: false,
            muted: false,
            peer: null,
            candidateAfter: 0,
            outbox: [],
            outboxTimer: null,
            callTimer: null,
            clock: 0,
            tick: null,
            __t: 0,

            /** ปิดหน้า/เปลี่ยนหน้าระหว่างมีสาย → วางสายให้ (ไม่ให้อีกฝ่ายรอเก้อ) */
            watchPageLeave: function () {
                var self = this;
                window.addEventListener('pagehide', function () {
                    if (!self.call || self.callPhase === 'ended' || (opts.leaveRinging && self.callPhase === 'incoming')) {
                        return;
                    }
                    navigator.sendBeacon && navigator.sendBeacon(opts.callsBase + '/' + self.call.id + '/hangup', new Blob([JSON.stringify({ _token: csrf() })], { type: 'application/json' }));
                });
                window.addEventListener('beforeunload', function (e) {
                    if (self.call && ['outgoing', 'connecting', 'active'].indexOf(self.callPhase) !== -1) {
                        e.preventDefault();
                        e.returnValue = '';
                    }
                });
            },

            /** สายจากเซิร์ฟเวอร์ — สายเรียกเข้าหาฉัน = เปิดจอรับสาย */
            handleActiveCall: function (c) {
                if (!c || this.call || this.callBusy) {
                    return;
                }
                if (c.status === 'ringing' && !c.is_caller) {
                    this.error = '';
                    this.call = c;
                    this.callPhase = 'incoming';
                    this.startCallPoll();
                }
            },

            ice: function (callId) {
                return api('GET', opts.iceUrl.call(this, callId || null)).then(function (r) {
                    if (!r.ok && !callId && opts.stopOnIceError) {
                        throw { callMessage: r.message };
                    }
                    return r.ok && r.data ? r.data.ice_servers : [];
                });
            },

            makePeer: function (iceServers) {
                var self = this;
                this.peer = new window.OrderChatPeer(iceServers, {
                    onCandidate: function (c) { self.queueCandidate(c); },
                    onState: function (state) {
                        if (state === 'connected' && self.call && self.callPhase !== 'ended') {
                            self.callPhase = 'active';
                            if (!self.clock) {
                                self.clock = Date.now();
                            }
                        }
                        if (state === 'failed' && self.call && self.callPhase !== 'ended') {
                            self.endCall('failed');
                        }
                    },
                });
            },

            /** โทรออก: เปิดไมค์ → สร้าง offer → POST url {...body, offer_sdp} */
            placeCall: function (url, body) {
                var self = this;
                if (!this.rtcOk || this.call || this.callBusy) {
                    return Promise.resolve(false);
                }
                this.callBusy = true;
                this.error = '';
                return this.ice(null).then(function (servers) {
                    self.makePeer(servers);
                    return self.peer.openMic();
                }).then(function () {
                    return self.peer.createOffer();
                }).then(function (sdp) {
                    return api('POST', url, Object.assign({}, body || {}, { offer_sdp: sdp }));
                }).then(function (r) {
                    self.callBusy = false;
                    if (!r.ok) {
                        self.cleanupCall();
                        self.error = r.message;
                        return false;
                    }
                    self.call = r.data;
                    self.callPhase = 'outgoing';
                    self.flushCandidates();
                    self.startCallPoll();
                    return true;
                }).catch(function (e) {
                    self.callBusy = false;
                    self.cleanupCall();
                    self.error = (e && e.callMessage) || MIC_ERROR;
                    return false;
                });
            },

            acceptCall: function () {
                var self = this;
                if (!this.call || this.callBusy || this.callPhase !== 'incoming' || !this.call.offer_sdp) {
                    return;
                }
                this.callBusy = true;
                this.error = '';
                var callId = this.call.id;
                this.ice(callId).then(function (servers) {
                    self.makePeer(servers);
                    return self.peer.openMic();
                }).then(function () {
                    if (!self.call || self.call.id !== callId || self.callPhase !== 'incoming' || !self.peer) {
                        return null; // ผู้โทรวางไปก่อนระหว่างขอไมค์
                    }
                    return self.peer.acceptOffer(self.call.offer_sdp).then(function (answer) {
                        return api('POST', opts.callsBase + '/' + callId + '/accept', { answer_sdp: answer });
                    });
                }).then(function (r) {
                    self.callBusy = false;
                    if (!r) {
                        return;
                    }
                    if (!r.ok) {
                        self.cleanupCall();
                        self.error = r.message;
                        return;
                    }
                    self.call = r.data;
                    self.callPhase = 'connecting';
                    self.flushCandidates();
                }).catch(function () {
                    self.callBusy = false;
                    self.outbox = [];
                    if (!self.call || self.call.id !== callId || self.callPhase !== 'incoming') {
                        return; // สายจบไปแล้วระหว่างขอไมค์
                    }
                    self.error = MIC_ERROR;
                    if (opts.keepRingingOnMicError) {
                        self.closePeer();
                        return;
                    }
                    api('POST', opts.callsBase + '/' + callId + '/hangup', { reason: 'failed' });
                    self.cleanupCall();
                });
            },

            declineCall: function () {
                if (this.call) {
                    api('POST', opts.callsBase + '/' + this.call.id + '/decline');
                }
                this.cleanupCall();
            },

            hangup: function () {
                this.endCall('hangup');
            },

            endCall: function (reason) {
                if (!this.call || this.callPhase === 'ended') {
                    return;
                }
                var id = this.call.id;
                var failed = reason === 'failed';
                this.call = Object.assign({}, this.call, { status: failed ? 'failed' : 'ended', status_text: failed ? 'เชื่อมต่อไม่สำเร็จ' : 'วางสายแล้ว' });
                this.callPhase = 'ended';
                api('POST', opts.callsBase + '/' + id + '/hangup', { reason: failed ? 'failed' : 'hangup' });
                this.closePeer();
                this.closeLater(id, 1500);
            },

            /** ค้างผลของสายไว้ให้อ่านสักครู่แล้วปิดจอ (ถ้ามีสายใหม่เข้ามาแทนแล้ว ไม่แตะ) */
            closeLater: function (id, ms) {
                var self = this;
                setTimeout(function () {
                    if (self.call && self.call.id === id && self.callPhase === 'ended') {
                        self.cleanupCall();
                    }
                }, ms);
            },

            toggleMute: function () {
                this.muted = !this.muted;
                if (this.peer) {
                    this.peer.setMuted(this.muted);
                }
            },

            queueCandidate: function (c) {
                var self = this;
                this.outbox.push(c);
                // ผู้รับที่ยังไม่ได้กดรับสำเร็จ เก็บไว้ก่อน (อาจเป็นเครื่องที่รับไม่ทัน)
                if (this.call && this.callPhase !== 'incoming' && !this.outboxTimer) {
                    this.outboxTimer = setTimeout(function () { self.flushCandidates(); }, 250);
                }
            },

            flushCandidates: function () {
                var self = this;
                clearTimeout(this.outboxTimer);
                this.outboxTimer = null;
                if (!this.call || !this.outbox.length) {
                    return;
                }
                var batch = this.outbox.splice(0, 20);
                api('POST', opts.callsBase + '/' + this.call.id + '/candidates', { candidates: batch }).then(function () {
                    if (self.outbox.length) {
                        self.flushCandidates();
                    }
                });
            },

            startCallPoll: function () {
                var self = this;
                clearInterval(this.callTimer);
                var ms = (this.call && this.call.poll_ms) || 1500;
                this.callTimer = setInterval(function () { self.pollCall(); }, ms);
                clearInterval(this.tick);
                this.tick = setInterval(function () { self.__t = Date.now(); }, 1000);
            },

            pollCall: function () {
                var self = this;
                if (!this.call || this.callPhase === 'ended') {
                    return;
                }
                var id = this.call.id;
                api('GET', opts.callsBase + '/' + id + '?candidate_after=' + this.candidateAfter).then(function (r) {
                    if (!self.call || self.call.id !== id || self.callPhase === 'ended') {
                        return;
                    }
                    if (!r.ok) {
                        if (r.status === 404 || r.status === 409) {
                            self.cleanupCall();
                        }
                        return;
                    }
                    var c = r.data;
                    if (CLOSED.indexOf(c.status) !== -1) {
                        self.call = c;
                        self.callPhase = 'ended';
                        self.closePeer();
                        self.closeLater(id, 2000);
                        return;
                    }
                    // เครื่องอื่นของฉันรับสายนี้ไปแล้ว → เครื่องนี้เลิกดัง
                    if (c.status === 'accepted' && self.callPhase === 'incoming') {
                        if (!self.callBusy) {
                            self.cleanupCall();
                        }
                        return;
                    }
                    self.call = Object.assign({}, c, { offer_sdp: c.offer_sdp || self.call.offer_sdp });
                    if (self.peer && c.answer_sdp && c.is_caller) {
                        self.peer.setAnswer(c.answer_sdp).then(function () {
                            if (self.callPhase === 'outgoing') {
                                self.callPhase = 'connecting';
                            }
                        }).catch(function () { self.endCall('failed'); });
                    }
                    if (self.peer && c.candidates && c.candidates.length) {
                        self.candidateAfter = c.candidates[c.candidates.length - 1].id;
                        self.peer.addRemoteCandidates(c.candidates.map(function (x) { return x.candidate; }));
                    }
                });
            },

            closePeer: function () {
                if (this.peer) {
                    this.peer.close();
                    this.peer = null;
                }
            },

            cleanupCall: function () {
                var had = !!this.call;
                clearInterval(this.callTimer);
                clearInterval(this.tick);
                clearTimeout(this.outboxTimer);
                this.callTimer = null;
                this.tick = null;
                this.outboxTimer = null;
                this.outbox = [];
                this.closePeer();
                this.call = null;
                this.callPhase = 'idle';
                this.candidateAfter = 0;
                this.muted = false;
                this.clock = 0;
                if (had && opts.onCallClosed) {
                    opts.onCallClosed.call(this);
                }
            },

            callStatusText: function () {
                void this.__t;
                if (!this.call) {
                    return '';
                }
                if (this.callPhase === 'outgoing') {
                    return 'กำลังเรียกสาย…';
                }
                if (this.callPhase === 'connecting') {
                    return 'กำลังเชื่อมต่อ…';
                }
                if (this.callPhase === 'ended') {
                    return this.call.status_text || 'วางสายแล้ว';
                }
                if (this.callPhase === 'active' && this.clock) {
                    var s = Math.floor((Date.now() - this.clock) / 1000);
                    return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
                }
                return '';
            },
        };
    };
})();
</script>
