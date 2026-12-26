/**
 * อนุญาตให้แอพจันทราเข้าสู่ระบบด้วยบัญชี Thaiprompt ที่ล็อกอินอยู่
 *
 * POST /juntra-link/approve {ticket} — เซิร์ฟเวอร์เก็บแค่ sha256(ตั๋ว) · ตั๋วเดียวอนุญาตได้ครั้งเดียว · อายุ 5 นาที
 * (ดู app/Http/Controllers/Api/V1/JuntraAppLinkController.php)
 */
import { apiPost } from '@/services/api/client';

export type JuntraApproveResult =
  | { ok: true }
  | { ok: false; reason: 'used' | 'blocked' | 'invalid' | 'signed_out' | 'failed'; message: string };

const MESSAGES = {
  used: 'คำขอนี้ถูกใช้ไปแล้ว กรุณาเริ่มใหม่จากแอพจันทรา',
  blocked: 'บัญชีนี้ถูกระงับการใช้งาน',
  invalid: 'คำขอเข้าสู่ระบบไม่ถูกต้อง กรุณาเริ่มใหม่จากแอพจันทรา',
  signed_out: 'กรุณาเข้าสู่ระบบ Thaiprompt ก่อน',
  failed: 'อนุญาตไม่สำเร็จ กรุณาลองใหม่อีกครั้ง',
} as const;

export async function approveJuntraLogin(ticket: string): Promise<JuntraApproveResult> {
  if (!/^[a-f0-9]{64}$/.test(ticket)) {
    return { ok: false, reason: 'invalid', message: MESSAGES.invalid };
  }

  const result = await apiPost<{ expires_in?: number }>('/juntra-link/approve', { ticket }, {
    fallbackMessage: MESSAGES.failed,
  });
  if (result.success) {
    return { ok: true };
  }

  const reason =
    result.status === 409 ? 'used'
      : result.status === 403 ? 'blocked'
        : result.status === 422 ? 'invalid'
          : result.status === 401 ? 'signed_out'
            : 'failed';
  // ข้อความไทยจากเซิร์ฟเวอร์ (ถ้ามี) อ่านง่ายกว่า · เครือข่ายล่ม/5xx ใช้ข้อความกลาง
  const message = reason !== 'failed' && result.message ? result.message : MESSAGES[reason];
  return { ok: false, reason, message };
}
