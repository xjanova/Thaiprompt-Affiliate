{{--
 | 📞🎤 เครื่องโทร + อัด/เล่นเสียงของแชทออเดอร์สำหรับแอป (2026-12-20) — GET /order-chat/call-engine
 |
 | แอปเปิดหน้านี้ใน WebView ที่ซ่อนอยู่ในหน้าแชท (ไม่มีข้อมูลผู้ใช้ ไม่ต้องล็อกอิน · ไม่เรียก API เอง)
 | แอปทำ signaling ผ่าน /api/v1/order-chat/* ด้วย token ของแอปเอง แล้วสั่งหน้านี้ผ่าน injectJavaScript:
 |   window.__ocCmd({cmd: ...})
 |
 | คำสั่ง (cmd):
 |   start {iceServers}            เปิดไมค์ + สร้างสาย            → {type:'mic', ok}
 |   offer                         สร้าง offer                     → {type:'offer', sdp}
 |   answer {sdp}                  รับ offer สร้าง answer           → {type:'answer', sdp}
 |   remoteAnswer {sdp}            ใส่ answer ของอีกฝั่ง
 |   candidates {list}             candidate ของอีกฝั่ง
 |   mute {on} · hangup            ปิดไมค์ · ปิดสาย
 |   recStart {maxSeconds}         อัดข้อความเสียง                 → {type:'recStarted'} | {type:'recTick', seconds}
 |   recStop · recCancel           จบ/ยกเลิก                      → {type:'recDone', mime, ext, durationMs, base64}
 |   play {url, id} · stopPlay     เล่น/หยุดข้อความเสียง            → {type:'playState', id, playing, ended}
 | เหตุการณ์อื่น: {type:'ready', webrtc, recorder, calls} · {type:'candidate', candidate} · {type:'state', state}
 |               {type:'error', scope, reason}
--}}
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Thaiprompt call engine</title>
</head>
<body style="margin:0;background:transparent">
@include('order-chat._rtc-script')
<script>
(function () {
    'use strict';
    var callsEnabled = @json((bool) $callsEnabled);
    var peer = null;
    var recorder = null;
    var player = null;
    var playingId = null;

    function send(msg) {
        var raw = JSON.stringify(msg);
        try {
            if (window.ReactNativeWebView && window.ReactNativeWebView.postMessage) {
                window.ReactNativeWebView.postMessage(raw);
                return;
            }
            if (window.parent && window.parent !== window) {
                window.parent.postMessage(raw, '*');
            }
        } catch (e) { /* แอปปิด WebView ไปแล้ว */ }
    }

    function fail(scope, reason) {
        send({ type: 'error', scope: scope, reason: String(reason || 'unknown').slice(0, 120) });
    }

    function closePeer() {
        if (peer) {
            peer.close();
            peer = null;
        }
    }

    function stopPlayer(ended) {
        if (player) {
            try { player.pause(); } catch (e) { /* หยุดไปแล้ว */ }
            player = null;
        }
        if (playingId !== null) {
            send({ type: 'playState', id: playingId, playing: false, ended: !!ended });
            playingId = null;
        }
    }

    function blobToBase64(blob) {
        return new Promise(function (resolve, reject) {
            var reader = new FileReader();
            reader.onload = function () {
                var s = String(reader.result || '');
                resolve(s.indexOf(',') >= 0 ? s.slice(s.indexOf(',') + 1) : s);
            };
            reader.onerror = reject;
            reader.readAsDataURL(blob);
        });
    }

    var handlers = {
        start: function (c) {
            if (!window.OrderChatPeer.supported()) {
                return fail('call', 'unsupported');
            }
            closePeer();
            stopPlayer(false);
            peer = new window.OrderChatPeer(c.iceServers || [], {
                onCandidate: function (cand) { send({ type: 'candidate', candidate: cand }); },
                onState: function (state) { send({ type: 'state', state: state }); },
            });
            peer.openMic().then(function () {
                send({ type: 'mic', ok: true });
            }).catch(function (e) {
                send({ type: 'mic', ok: false });
                fail('call', e && e.name ? e.name : 'mic');
                closePeer();
            });
        },
        offer: function () {
            if (!peer) {
                return fail('call', 'no-peer');
            }
            peer.createOffer().then(function (sdp) { send({ type: 'offer', sdp: sdp }); })
                .catch(function (e) { fail('call', e && e.name); });
        },
        answer: function (c) {
            if (!peer) {
                return fail('call', 'no-peer');
            }
            peer.acceptOffer(String(c.sdp || '')).then(function (sdp) { send({ type: 'answer', sdp: sdp }); })
                .catch(function (e) { fail('call', e && e.name); });
        },
        remoteAnswer: function (c) {
            if (peer) {
                peer.setAnswer(String(c.sdp || '')).catch(function (e) { fail('call', e && e.name); });
            }
        },
        candidates: function (c) {
            if (peer && Array.isArray(c.list)) {
                peer.addRemoteCandidates(c.list);
            }
        },
        mute: function (c) {
            if (peer) {
                peer.setMuted(!!c.on);
            }
        },
        hangup: function () {
            closePeer();
        },
        recStart: function (c) {
            if (!window.OrderChatRecorder.supported()) {
                return fail('rec', 'unsupported');
            }
            if (recorder) {
                recorder.cancel();
            }
            stopPlayer(false);
            recorder = new window.OrderChatRecorder();
            var max = Math.max(5, Math.min(120, Number(c.maxSeconds) || 60));
            recorder.start(max, function (s) { send({ type: 'recTick', seconds: s }); }, function () { handlers.recStop(); })
                .then(function () { send({ type: 'recStarted' }); })
                .catch(function (e) { recorder = null; fail('rec', e && e.name ? e.name : 'mic'); });
        },
        recStop: function () {
            if (!recorder) {
                return;
            }
            var rec = recorder;
            recorder = null;
            rec.stop().then(function (out) {
                if (!out) {
                    return fail('rec', 'empty');
                }
                return blobToBase64(out.blob).then(function (b64) {
                    send({ type: 'recDone', mime: out.mime, ext: out.ext, durationMs: out.durationMs, base64: b64 });
                });
            }).catch(function () { fail('rec', 'encode'); });
        },
        recCancel: function () {
            if (recorder) {
                recorder.cancel();
                recorder = null;
            }
        },
        play: function (c) {
            var url = String(c.url || '');
            if (!/^https:\/\//i.test(url)) {
                return fail('play', 'url');
            }
            stopPlayer(false);
            playingId = c.id === undefined ? null : c.id;
            player = new Audio(url);
            player.onended = function () { stopPlayer(true); };
            player.onerror = function () { var id = playingId; stopPlayer(false); fail('play', 'load:' + id); };
            var p = player.play();
            if (p && p.catch) {
                p.catch(function () { var id = playingId; stopPlayer(false); fail('play', 'blocked:' + id); });
            }
            send({ type: 'playState', id: playingId, playing: true, ended: false });
        },
        stopPlay: function () {
            stopPlayer(false);
        },
    };

    window.__ocCmd = function (c) {
        try {
            if (c && typeof c.cmd === 'string' && handlers.hasOwnProperty(c.cmd)) {
                handlers[c.cmd](c);
            }
        } catch (e) {
            fail('cmd', e && e.message);
        }
    };

    window.addEventListener('pagehide', function () {
        closePeer();
        if (recorder) {
            recorder.cancel();
        }
        stopPlayer(false);
    });

    send({
        type: 'ready',
        webrtc: window.OrderChatPeer.supported(),
        recorder: window.OrderChatRecorder.supported(),
        calls: callsEnabled,
    });
})();
</script>
</body>
</html>
