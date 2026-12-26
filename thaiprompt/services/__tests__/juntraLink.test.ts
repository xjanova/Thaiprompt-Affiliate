/**
 * ทดสอบตัวอนุญาตให้แอพจันทราเข้าสู่ระบบ — แปลงผลจากเซิร์ฟเวอร์เป็นเหตุผลที่หน้าจอใช้ตัดสินใจ
 *
 * รัน: npx jest services/__tests__/juntraLink.test.ts
 */

import { beforeEach, describe, expect, it, jest } from '@jest/globals';

const mockApiPost = jest.fn<(...args: unknown[]) => Promise<unknown>>();
jest.mock('@/services/api/client', () => ({ apiPost: (...args: unknown[]) => mockApiPost(...args) }));

import { approveJuntraLogin } from '../juntraLink';

const TICKET = 'a'.repeat(64);

describe('approveJuntraLogin', () => {
  beforeEach(() => {
    mockApiPost.mockReset();
  });

  it('posts the ticket and reports success', async () => {
    mockApiPost.mockResolvedValue({ success: true, data: { expires_in: 300 }, message: '', status: 200 });
    await expect(approveJuntraLogin(TICKET)).resolves.toEqual({ ok: true });
    expect(mockApiPost).toHaveBeenCalledWith('/juntra-link/approve', { ticket: TICKET }, expect.any(Object));
  });

  it('never sends a malformed ticket', async () => {
    const result = await approveJuntraLogin('A'.repeat(64));
    expect(result).toMatchObject({ ok: false, reason: 'invalid' });
    expect(mockApiPost).not.toHaveBeenCalled();
  });

  it.each([
    [409, 'used'],
    [403, 'blocked'],
    [422, 'invalid'],
    [401, 'signed_out'],
    [500, 'failed'],
    [0, 'failed'],
  ])('maps HTTP %d to %s', async (status, reason) => {
    mockApiPost.mockResolvedValue({ success: false, code: 'X', status, message: 'ข้อความจากเซิร์ฟเวอร์' });
    const result = await approveJuntraLogin(TICKET);
    expect(result).toMatchObject({ ok: false, reason });
    if (!result.ok) {
      expect(result.message).toBe(reason === 'failed' ? 'อนุญาตไม่สำเร็จ กรุณาลองใหม่อีกครั้ง' : 'ข้อความจากเซิร์ฟเวอร์');
    }
  });
});
