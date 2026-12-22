/**
 * เสียงน้อง Eve ในแอป (services/eveVoice) — ตัดท่อนแบบเดียวกับเว็บ + เล่นต่อกัน + หยุดได้ + ไม่ค้างเมื่อโหลดเสียงไม่ได้
 *
 * รัน: npx jest services/__tests__/eveVoice.test.ts
 */

import { afterEach, describe, expect, it, jest } from '@jest/globals';

type Listener = (status: any) => void;
const players: { uri: string; listener: Listener | null; played: boolean; removed: boolean }[] = [];

jest.mock('expo-audio', () => ({
  setAudioModeAsync: () => Promise.resolve(),
  createAudioPlayer: ({ uri }: { uri: string }) => {
    const p = { uri, listener: null as Listener | null, played: false, removed: false };
    players.push(p);
    return {
      play: () => {
        p.played = true;
      },
      pause: () => undefined,
      remove: () => {
        p.removed = true;
      },
      addListener: (_event: string, cb: Listener) => {
        p.listener = cb;
        return { remove: () => undefined };
      },
    };
  },
}));

import {
  LOAD_TIMEOUT_MS,
  TTS_CHUNK_MAX,
  chunkForTts,
  chunkTimeoutMs,
  isSpeaking,
  minReadMs,
  onVoicePlaying,
  speak,
  stopSpeaking,
  ttsUrl,
} from '../eveVoice';

const flush = async () => {
  for (let i = 0; i < 5; i++) await Promise.resolve();
};

afterEach(() => {
  stopSpeaking();
  players.length = 0;
  jest.useRealTimers();
});

describe('chunkForTts', () => {
  it('ข้อความสั้นได้ท่อนเดียว · ตัดเครื่องหมาย markdown และ [ป้าย] ออก', () => {
    expect(chunkForTts('สวัสดีค่ะ ยินดีต้อนรับ')).toEqual(['สวัสดีค่ะ ยินดีต้อนรับ']);
    expect(chunkForTts('**กด** ปุ่ม [ไอคอน] ถัดไป')).toEqual(['กด ปุ่ม ถัดไป']);
    expect(chunkForTts('   ')).toEqual([]);
    expect(chunkForTts(undefined as unknown as string)).toEqual([]);
  });

  it('ข้อความยาวตัดหลังคำลงท้าย ทุกท่อนไม่เกิน 170 ตัว และไม่ทำข้อความหาย', () => {
    const sentence = 'ขั้นนี้ให้กรอกชื่อร้านของคุณในช่องด้านบนค่ะ ';
    const text = sentence.repeat(12);
    const chunks = chunkForTts(text);
    expect(chunks.length).toBeGreaterThan(1);
    for (const c of chunks) expect(c.length).toBeLessThanOrEqual(TTS_CHUNK_MAX);
    expect(chunks.join(' ').replace(/\s+/g, '')).toBe(text.replace(/\s+/g, ''));
  });

  it('ประโยคยาวไม่มีจุดตัด → ตัดที่ช่องว่าง หรือตัดตรง 170 ถ้าไม่มีช่องว่าง', () => {
    const words = Array.from({ length: 60 }, (_, i) => `คำที่${i}`).join(' ');
    for (const c of chunkForTts(words)) expect(c.length).toBeLessThanOrEqual(TTS_CHUNK_MAX);
    const solid = 'ก'.repeat(400);
    const parts = chunkForTts(solid);
    expect(parts.map((p) => p.length)).toEqual([170, 170, 60]);
  });

  it('ขึ้นบรรทัดใหม่ถูกแปลงเป็นช่องว่าง (คีย์แคชเดียวกับเว็บ)', () => {
    expect(chunkForTts('หัวข้อ\nเนื้อหา')).toEqual(['หัวข้อ เนื้อหา']);
  });
});

describe('ttsUrl / minReadMs / chunkTimeoutMs', () => {
  it('ลิงก์เสียงชี้ไป /eve/tts ของเว็บ พร้อมเข้ารหัสข้อความ', () => {
    const url = ttsUrl('สวัสดี & ลาก่อน');
    expect(url).toMatch(/^https:\/\/.+\/eve\/tts\?q=/);
    expect(decodeURIComponent(url.split('?q=')[1])).toBe('สวัสดี & ลาก่อน');
  });

  it('เวลาอ่านขั้นต่ำ 1.5–6 วินาทีตามความยาว', () => {
    expect(minReadMs('')).toBe(1500);
    expect(minReadMs('ก'.repeat(50))).toBe(3000);
    expect(minReadMs('ก'.repeat(500))).toBe(6000);
  });

  it('เพดานเวลาต่อท่อนไม่เกิน 30 วินาที และไม่น้อยกว่าเวลาโหลด', () => {
    expect(chunkTimeoutMs('')).toBe(LOAD_TIMEOUT_MS);
    expect(chunkTimeoutMs('ก'.repeat(170))).toBeLessThanOrEqual(30000);
  });
});

describe('speak', () => {
  it('เล่นทีละท่อนจนจบ แล้ว resolve true', async () => {
    const text = 'ขั้นนี้ให้กรอกชื่อร้านของคุณในช่องด้านบนค่ะ '.repeat(8);
    const expected = chunkForTts(text).length;
    const p = speak(text);
    for (let i = 0; i < expected; i++) {
      await flush();
      expect(players.length).toBe(i + 1);
      expect(players[i].played).toBe(true);
      expect(isSpeaking()).toBe(true);
      players[i].listener?.({ playing: true, currentTime: 1 });
      players[i].listener?.({ didJustFinish: true });
    }
    await expect(p).resolves.toBe(true);
    expect(players.every((x) => x.removed)).toBe(true);
    expect(isSpeaking()).toBe(false);
  });

  it('สั่งหยุดกลางคัน → resolve false และไม่เล่นท่อนที่เหลือ', async () => {
    const p = speak('ท่อนแรกค่ะ '.repeat(40));
    await flush();
    expect(players.length).toBe(1);
    stopSpeaking();
    await expect(p).resolves.toBe(false);
    await flush();
    expect(players.length).toBe(1);
  });

  it('พูดใหม่ทับ = เสียงเก่าหยุดทันที', async () => {
    const first = speak('ข้อความเก่าค่ะ');
    await flush();
    const second = speak('ข้อความใหม่ค่ะ');
    await expect(first).resolves.toBe(false);
    await flush();
    expect(players[0].removed).toBe(true);
    players[1].listener?.({ didJustFinish: true });
    await expect(second).resolves.toBe(true);
  });

  it('เสียงโหลดไม่ขึ้น (เน็ตหลุด) → ข้ามภายใน 8 วินาที ไม่ค้างรอ 30 วินาที', async () => {
    jest.useFakeTimers();
    const p = speak('สวัสดีค่ะ');
    await flush();
    expect(players.length).toBe(1);
    jest.advanceTimersByTime(LOAD_TIMEOUT_MS);
    await flush();
    await expect(p).resolves.toBe(true);
  });

  it('เสียงเริ่มเล่นแล้ว = ไม่ถูกตัดตอนครบเวลาโหลด', async () => {
    jest.useFakeTimers();
    const p = speak('สวัสดีค่ะ');
    await flush();
    players[0].listener?.({ playing: true, currentTime: 0.2 });
    jest.advanceTimersByTime(LOAD_TIMEOUT_MS);
    await flush();
    expect(players[0].removed).toBe(false);
    players[0].listener?.({ didJustFinish: true });
    await expect(p).resolves.toBe(true);
  });

  it('บอกว่าเสียงออกลำโพงจริงเมื่อไหร่ (ใช้ขยับปากน้อง Eve) — เริ่มเมื่อเล่นจริง จบ/หยุดแล้วเป็น false', async () => {
    const seen: boolean[] = [];
    const off = onVoicePlaying((on) => seen.push(on));
    const p = speak('สวัสดีค่ะ');
    await flush();
    expect(seen).toEqual([false]);   // กำลังโหลด ยังไม่ขยับปาก
    players[0].listener?.({ playing: true, currentTime: 0.1 });
    expect(seen).toEqual([false, true]);
    stopSpeaking();
    await p;
    expect(seen).toEqual([false, true, false]);
    off();
  });

  it('ข้อความว่าง → false ทันที ไม่สร้างเครื่องเล่น', async () => {
    await expect(speak('  ')).resolves.toBe(false);
    expect(players.length).toBe(0);
  });
});
