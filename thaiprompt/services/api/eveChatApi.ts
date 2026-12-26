/**
 * คุยกับน้อง Eve — สมองตัวเดียวกับหน้าเว็บ (routes/api_v1/eve_chat.php)
 * ไม่ต้องล็อกอินก็คุยได้ · ล็อกอินแล้ว server จำบทสนทนาให้ 7 วัน
 */

import { apiDelete, apiGet, apiPost, apiUpload, fileFromUri, newIdempotencyKey, num, type ApiResult } from './client';

export type EveMood = 'happy' | 'thinking' | 'concerned' | 'calm';
export type EveTurn = { role: 'user' | 'assistant'; content: string };

export interface EveProduct {
  id: number;
  name: string;
  price: number;
  image: string | null;
  url: string;
  /** สินค้าของร้านนอก (เปิดในเบราว์เซอร์) */
  external: boolean;
}

/** app = จอในแอป · say = ส่งข้อความนี้แทนผู้ใช้ · url + route = หน้าเว็บ (มีจอในแอปที่ตรงกันจะเปิดจอนั้น) */
export interface EveAction {
  label: string;
  url?: string;
  route?: string;
  params?: Record<string, string>;
  app?: string;
  say?: string;
}

export interface EveReply {
  reply: string;
  mood: EveMood;
  products: EveProduct[];
  actions: EveAction[];
  choices: { label: string; text: string }[];
}

export interface EveStatus {
  photo: boolean;
  voice: boolean;
  report_reasons: { code: string; label: string }[];
}

/** รหัสสุ่มของการเปิดแอปครั้งนี้ — ให้ผู้เยี่ยมชมถามต่อเรื่องรูปที่เพิ่งส่งได้ (ไม่ผูกกับตัวบุคคล) */
const visitor = newIdempotencyKey();
const headers = { 'X-Eve-Visitor': visitor };

/** AI ใช้เวลาคิดได้นานกว่า API ทั่วไป */
const ANSWER_TIMEOUT = 60000;

const list = <T>(value: unknown): T[] => (Array.isArray(value) ? value : []);

const toReply = (raw: any): EveReply => ({
  reply: String(raw?.reply ?? '').trim(),
  mood: ['happy', 'thinking', 'concerned', 'calm'].includes(raw?.mood) ? raw.mood : 'happy',
  products: list<any>(raw?.products)
    .map((p) => ({
      id: num(p?.id),
      name: String(p?.name ?? ''),
      price: num(p?.price),
      image: typeof p?.image === 'string' ? p.image : null,
      url: String(p?.url ?? ''),
      external: p?.external === true,
    }))
    .filter((p) => p.name !== ''),
  actions: list<EveAction>(raw?.actions).filter((a) => !!a?.label),
  choices: list<{ label: string; text: string }>(raw?.choices).filter((c) => !!c?.label && !!c?.text),
});

const mapReply = (result: ApiResult<unknown>): ApiResult<EveReply> =>
  result.success ? { ...result, data: toReply(result.data) } : (result as ApiResult<EveReply>);

export const getEveStatus = () => apiGet<EveStatus>('/eve/status');

export const askEve = async (message: string, history: EveTurn[]): Promise<ApiResult<EveReply>> =>
  mapReply(
    await apiPost('/eve/chat', { message, history: history.slice(-12).map((t) => ({ ...t, content: t.content.slice(0, 1000) })) }, { headers, timeout: ANSWER_TIMEOUT })
  );

export const sendEvePhoto = async (uri: string, message: string): Promise<ApiResult<EveReply>> => {
  const form = new FormData();
  form.append('photo', fileFromUri(uri, 'photo') as unknown as Blob);
  if (message) form.append('message', message);
  return mapReply(await apiUpload('/eve/photo', form, { headers, fallbackMessage: 'ส่งรูปไม่สำเร็จค่ะ ลองใหม่อีกครั้งนะคะ' }));
};

/** เสียงพูด → ข้อความ (ไฟล์เสียงไม่ถูกเก็บ) */
export const transcribeForEve = (uri: string): Promise<ApiResult<{ text: string }>> => {
  const form = new FormData();
  form.append('audio', { uri, name: 'voice.m4a', type: 'audio/mp4' } as unknown as Blob);
  return apiUpload<{ text: string }>('/eve/voice', form, { headers, fallbackMessage: 'ฟังไม่สำเร็จค่ะ ลองพูดใหม่ หรือพิมพ์แทนนะคะ' });
};

export const getEveMemory = () => apiGet<{ turns: EveTurn[] }>('/eve/memory');

export const forgetEveMemory = () => apiDelete<null>('/eve/memory');

export const reportEveReply = (payload: { reason: string; reply: string; question?: string }) =>
  apiPost<null>('/eve/report', { ...payload, reply: payload.reply.slice(0, 2000), question: payload.question?.slice(0, 500) });
