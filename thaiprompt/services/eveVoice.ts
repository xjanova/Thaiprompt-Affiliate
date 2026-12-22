/**
 * เสียงพูดของน้อง Eve ในแอป — เสียงเดียวกับหน้าเว็บ
 *
 * ใช้พร็อกซีเสียงของเว็บเรา GET {WEBSITE}/eve/tts?q=ข้อความ (public · ไม่ใช่ AI · แคชไฟล์ที่เซิร์ฟเวอร์)
 *   - endpoint รับได้ไม่เกิน 300 ตัวอักษร → ตัดเป็นท่อนละ ≤170 ตัวแบบเดียวกับเว็บ (chunkForTts ใน eve/widget.blade.php)
 *   - เล่นทีละท่อนต่อกันจนจบ · เรียก speak() ใหม่ = หยุดของเก่าทันที (เปลี่ยนขั้นแล้วเสียงเก่าต้องเงียบ)
 *   - ท่อนไหนโหลดไม่ได้/ค้าง → ข้ามไปท่อนถัดไป ไม่ให้คิวค้าง (ผู้เรียกรอ promise ได้เสมอ)
 *
 * expo-audio โหลดแบบ require ตอนใช้จริง: แอปรุ่นที่ยังไม่มีโมดูลเนทีฟนี้ / ตอนเทสต์ = เงียบ ไม่ล้ม
 */

import { APP_INFO } from '@/config/appConfig';

/** ความยาวสูงสุดต่อท่อน (endpoint รับ 300 — เผื่อไว้แบบเดียวกับเว็บ) */
export const TTS_CHUNK_MAX = 170;
/** เสียงยังไม่เริ่มเล่นภายในเวลานี้ (เน็ตหลุด/โหลดไม่ได้) = ข้ามท่อนนี้ — ปุ่ม ถัดไป ไม่ค้างนาน */
export const LOAD_TIMEOUT_MS = 8000;
/** เพดานเวลาต่อท่อน = เวลาโหลด + ~110ms ต่อตัวอักษร (ไม่เกิน 30 วิ) — เล่นนานเกินนี้ = ถือว่าค้าง ข้ามไป */
export const chunkTimeoutMs = (chunk: string): number => Math.min(30000, LOAD_TIMEOUT_MS + chunk.length * 110);

/**
 * ตัดข้อความเป็นท่อนสำหรับ TTS — ตัดหลังคำลงท้าย (ค่ะ/คะ/ครับ) หรือเครื่องหมาย แล้วรวมให้ใกล้ 170 ตัว
 * ประโยคยาวที่ไม่มีจุดตัดเลย → ตัดที่ช่องว่างใกล้ 170 ที่สุด (ภาษาไทยเว้นวรรคระหว่างวลี)
 *
 * @example chunkForTts('สวัสดีค่ะ ยินดีต้อนรับ') // ['สวัสดีค่ะ ยินดีต้อนรับ']
 */
export function chunkForTts(text: string): string[] {
  const clean = (text || '').replace(/\[[^\]]*\]/g, '').replace(/[*_#`>]/g, '').trim();
  if (!clean) return [];

  let parts: string[];
  try {
    parts = clean.split(new RegExp('(?<=(?:ค่ะ|คะ|ครับ|[.!?\\n]))'));
  } catch {
    parts = clean.split(/([.!?\n])/).filter(Boolean);
  }

  const out: string[] = [];
  let buf = '';
  for (const p of parts) {
    if ((buf + p).length > TTS_CHUNK_MAX) {
      if (buf.trim()) out.push(buf.trim());
      buf = p;
    } else {
      buf += p;
    }
  }
  if (buf.trim()) out.push(buf.trim());

  const capped: string[] = [];
  for (const c of out) {
    if (c.length <= TTS_CHUNK_MAX) { capped.push(c); continue; }
    let rest = c;
    while (rest.length > TTS_CHUNK_MAX) {
      let cut = rest.lastIndexOf(' ', TTS_CHUNK_MAX);
      if (cut < 60) cut = TTS_CHUNK_MAX;
      capped.push(rest.slice(0, cut).trim());
      rest = rest.slice(cut).trim();
    }
    if (rest) capped.push(rest);
  }
  // endpoint ตัดอักขระควบคุม/บรรทัดใหม่เองอยู่แล้ว แต่ส่งให้สะอาดตั้งแต่ต้น (คีย์แคชเดียวกับเว็บ)
  return capped.map((c) => c.replace(/\s+/g, ' ').trim()).filter(Boolean);
}

/** ลิงก์ไฟล์เสียงของ 1 ท่อน */
export const ttsUrl = (chunk: string): string => `${APP_INFO.WEBSITE}/eve/tts?q=${encodeURIComponent(chunk)}`;

/**
 * เวลาอ่านขั้นต่ำของข้อความ (มิลลิวินาที) — ใช้ตอนปิดเสียง เพื่อไม่ให้กดผ่านโดยไม่อ่าน
 * ~60ms ต่อตัวอักษร (อ่านไทยราว 15 ตัว/วินาที) · อย่างน้อย 1.5 วิ · ไม่เกิน 6 วิ
 */
export const minReadMs = (text: string): number => Math.min(6000, Math.max(1500, Math.round((text || '').length * 60)));

type Player = {
  play: () => void;
  pause: () => void;
  remove: () => void;
  addListener: (event: string, cb: (status: any) => void) => { remove: () => void };
};

type AudioModule = {
  createAudioPlayer: (source: { uri: string }) => Player;
  setAudioModeAsync?: (mode: Record<string, unknown>) => Promise<void>;
};

let audioModule: AudioModule | null | undefined;
const loadAudio = (): AudioModule | null => {
  if (audioModule !== undefined) return audioModule;
  try {
    // eslint-disable-next-line @typescript-eslint/no-require-imports
    audioModule = require('expo-audio') as AudioModule;
    audioModule.setAudioModeAsync?.({ playsInSilentMode: true, interruptionMode: 'duckOthers' }).catch(() => undefined);
  } catch {
    audioModule = null;   // แอปรุ่นที่ไม่มีโมดูลเสียง → เงียบ
  }
  return audioModule;
};

type Entry = {
  player: Player;
  sub: { remove: () => void } | null;
  timers: ReturnType<typeof setTimeout>[];
  done: () => void;
};

let seq = 0;
let current: Entry | null = null;

// เสียงกำลังออกลำโพงจริงไหม — อวาตาร์น้อง Eve ใช้ขยับปากให้ตรงกับเสียง
let playing = false;
const listeners = new Set<(on: boolean) => void>();
const setPlaying = (on: boolean) => {
  if (playing === on) return;
  playing = on;
  listeners.forEach((cb) => cb(on));
};

/** ติดตามว่าเสียงกำลังเล่นอยู่ไหม (เรียก cb ทันทีด้วยค่าปัจจุบัน) — คืนฟังก์ชันเลิกติดตาม */
export function onVoicePlaying(cb: (on: boolean) => void): () => void {
  listeners.add(cb);
  cb(playing);
  return () => { listeners.delete(cb); };
}

const releaseCurrent = () => {
  const cur = current;
  current = null;
  setPlaying(false);
  if (!cur) return;
  cur.timers.forEach(clearTimeout);
  try { cur.sub?.remove(); } catch { /* ignore */ }
  try { cur.player.pause(); } catch { /* ignore */ }
  try { cur.player.remove(); } catch { /* ignore */ }
  cur.done();
};

/** หยุดเสียงที่กำลังพูด (คิวที่เหลือยกเลิกทั้งหมด) */
export function stopSpeaking(): void {
  seq++;
  releaseCurrent();
}

/** เล่น 1 ท่อน — resolve เมื่อจบ/ล้มเหลว/ค้าง/ถูกหยุด (ไม่ reject) */
const playChunk = (mod: AudioModule, chunk: string): Promise<void> =>
  new Promise((resolve) => {
    let settled = false;
    const done = () => { if (!settled) { settled = true; resolve(); } };
    let player: Player;
    try {
      player = mod.createAudioPlayer({ uri: ttsUrl(chunk) });
    } catch {
      done();
      return;
    }
    const entry: Entry = { player, sub: null, timers: [], done };
    current = entry;
    const finish = () => { if (current === entry) releaseCurrent(); else done(); };
    let started = false;
    try {
      entry.sub = player.addListener('playbackStatusUpdate', (status: any) => {
        if (status?.playing || (typeof status?.currentTime === 'number' && status.currentTime > 0)) {
          started = true;
          if (current === entry && !status?.didJustFinish) setPlaying(true);
        }
        if (status?.didJustFinish || status?.error) finish();
      });
    } catch { /* ไม่มี event = พึ่ง timeout */ }
    entry.timers.push(setTimeout(() => { if (!started) finish(); }, LOAD_TIMEOUT_MS));
    entry.timers.push(setTimeout(finish, chunkTimeoutMs(chunk)));
    try { player.play(); } catch { finish(); }
  });

/**
 * พูดข้อความ (หยุดของเก่าก่อน) — resolve เมื่อพูดจบทุกท่อน หรือถูกหยุด/พูดไม่ได้
 * @returns true = พูดครบจริง · false = ถูกหยุดกลางคัน / ไม่มีโมดูลเสียง / ข้อความว่าง
 */
export async function speak(text: string): Promise<boolean> {
  stopSpeaking();
  const mySeq = seq;
  const chunks = chunkForTts(text);
  const mod = loadAudio();
  if (!chunks.length || !mod) return false;
  for (const chunk of chunks) {
    if (mySeq !== seq) return false;
    await playChunk(mod, chunk);
  }
  if (mySeq !== seq) return false;
  current = null;
  return true;
}

/** กำลังพูดอยู่ไหม */
export const isSpeaking = (): boolean => current !== null;
