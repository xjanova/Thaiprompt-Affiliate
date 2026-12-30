/**
 * ตัวแทน livekit-client สำหรับถ่ายภาพบทเรียนห้องประชุม (ใช้เฉพาะ capture-meeting.cjs ไม่ขึ้นเว็บจริง)
 *
 * หน้าห้อง ปุ่ม และเซิร์ฟเวอร์เป็นของจริงทั้งหมด ไฟล์นี้แทนเฉพาะตัวรับส่งภาพเสียงผ่านรีเลย์
 * จึงถ่ายภาพซ้ำได้ทุกเครื่องโดยไม่ต้องมีรีเลย์และรหัสลับ · คนในห้องมาจาก window.__stage ที่สคริปต์ตั้งให้
 */
import { RoomEvent, Track } from 'livekit-real';

export { AudioPresets, DisconnectReason, RoomEvent, ScreenSharePresets, Track, VideoPresets } from 'livekit-real';

const { Source, Kind } = Track;
// เลขแหล่งสัญญาณตามโปรโตคอลของ LiveKit (สิทธิ์จริงมาจากบัตรเข้าห้องที่เซิร์ฟเวอร์ออกให้)
const SOURCE_NUMBER = { camera: 1, microphone: 2, screen_share: 3, screen_share_audio: 4 };
let sid = 0;

class StageTrack {
    attachedElements = [];

    constructor(source, media) {
        this.source = source;
        this.kind = source === Source.Microphone || source === Source.ScreenShareAudio ? Kind.Audio : Kind.Video;
        this.mediaStreamTrack = media;
    }

    attach(el = document.createElement(this.kind)) {
        el.srcObject = new MediaStream(this.mediaStreamTrack ? [this.mediaStreamTrack] : []);
        el.play?.().catch(() => {});
        this.attachedElements.push(el);
        return el;
    }

    detach(el) {
        const out = el ? [el] : this.attachedElements;
        this.attachedElements = this.attachedElements.filter((x) => !out.includes(x));
        out.forEach((x) => { x.srcObject = null; });
        return el || out;
    }

    setVolume() {}
}

class Person {
    trackPublications = new Map();

    constructor({ identity, name, role = 'member', avatar = '', hand = 0, mic = false, rec = false }) {
        this.identity = identity;
        this.name = name;
        this.metadata = JSON.stringify({ role, avatar });
        this.attributes = { ...(hand && { hand: String(hand) }), ...(rec && { rec: 'on' }) };
        if (mic) this.add(Source.Microphone, null);
    }

    add(source, media) {
        const track = new StageTrack(source, media);
        const pub = { trackSid: `TR_${++sid}`, source, kind: track.kind, track, isMuted: false, isSubscribed: true };
        this.trackPublications.set(pub.trackSid, pub);
        return pub;
    }

    getTrackPublication(source) { return [...this.trackPublications.values()].find((p) => p.source === source); }

    get isMicrophoneEnabled() { const pub = this.getTrackPublication(Source.Microphone); return !!pub && !pub.isMuted; }

    get audioTrackPublications() { return new Map([...this.trackPublications].filter(([, p]) => p.kind === Kind.Audio)); }

    get videoTrackPublications() { return new Map([...this.trackPublications].filter(([, p]) => p.kind === Kind.Video)); }
}

class Me extends Person {
    constructor(room, pass) {
        super({ identity: pass.sub, name: pass.name });
        this.room = room;
        this.metadata = pass.metadata;
        this.permissions = {
            canPublish: pass.video.canPublish,
            canPublishData: pass.video.canPublishData,
            canPublishSources: pass.video.canPublishSources.map((s) => SOURCE_NUMBER[s]),
        };
    }

    async setMicrophoneEnabled(on) {
        const pub = this.getTrackPublication(Source.Microphone);
        if (pub) pub.isMuted = !on;
        else if (on) this.add(Source.Microphone, (await navigator.mediaDevices.getUserMedia({ audio: true })).getAudioTracks()[0]);
        this.room.emit(RoomEvent.LocalTrackPublished);
    }

    async setCameraEnabled() {}

    async setScreenShareEnabled() { await this.unpublishTracks([...this.trackPublications.values()].filter((p) => /screen/.test(p.source)).map((p) => p.track)); }

    async publishTrack(media, { source }) { this.add(source, media); this.room.emit(RoomEvent.LocalTrackPublished); }

    async unpublishTracks(tracks) {
        [...this.trackPublications.values()].filter((p) => tracks.includes(p.track)).forEach((p) => {
            this.trackPublications.delete(p.trackSid);
            this.room.emit(RoomEvent.LocalTrackUnpublished, p);
        });
    }

    async publishData() {}
}

/** ภาพจอที่คนอื่นกำลังแชร์ = ภาพหน้าเว็บจริงที่สคริปต์ถ่ายไว้ */
async function screenOf(url) {
    const img = new Image();
    img.src = url;
    await img.decode();
    const canvas = document.createElement('canvas');
    canvas.width = img.naturalWidth;
    canvas.height = img.naturalHeight;
    const draw = () => canvas.getContext('2d').drawImage(img, 0, 0);
    draw();
    setInterval(draw, 200);
    return canvas.captureStream(10).getVideoTracks()[0];
}

export class Room {
    remoteParticipants = new Map();

    metadata = '';

    canPlaybackAudio = true;

    #on = new Map();

    on(event, run) { this.#on.set(event, [...(this.#on.get(event) || []), run]); return this; }

    emit(event, ...args) { (this.#on.get(event) || []).forEach((run) => run(...args)); }

    async connect(url, token) {
        const raw = atob(token.split('.')[1].replace(/-/g, '+').replace(/_/g, '/'));
        this.localParticipant = new Me(this, JSON.parse(new TextDecoder().decode(Uint8Array.from(raw, (c) => c.charCodeAt(0)))));
        for (const data of window.__stage?.people || []) {
            const person = new Person(data);
            if (data.screen) person.add(Source.ScreenShare, await screenOf(data.screen));
            if (data.screenSound) person.add(Source.ScreenShareAudio, null);
            this.remoteParticipants.set(person.identity, person);
        }
        window.__stageRoom = this;
        const loud = (window.__stage?.people || []).filter((p) => p.speaking).map((p) => this.remoteParticipants.get(p.identity));
        setTimeout(() => this.emit(RoomEvent.ActiveSpeakersChanged, loud), 50);
    }

    async startAudio() {}

    async switchActiveDevice() {}

    async disconnect() {}
}
