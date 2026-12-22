/**
 * ทดสอบการเริ่มรอบใหม่ของ eKYC (ถ่ายใบหน้าใหม่ = ส่งรูปเอกสารเดิมเข้ารอบใหม่)
 *
 * รัน: npx jest services/ekyc/__tests__/flow.test.ts
 */

import { beforeEach, describe, expect, it, jest } from '@jest/globals';
import { correctEkycIdCard, uploadEkycIdCard } from '@/services/api/ekycApi';
import { useEkycStore } from '@/stores/ekycStore';
import { restartEkycSession } from '../flow';

jest.mock('expo-router', () => ({ router: { replace: jest.fn() } }));
jest.mock('@/stores/authStore', () => ({ useAuthStore: { getState: () => ({ refreshUser: jest.fn() }) } }));
jest.mock('@/services/ekyc/tempFiles', () => ({ dropTempFile: jest.fn(), dropTempFiles: jest.fn() }));
jest.mock('@/services/api/ekycApi', () => ({
  createEkycSession: jest.fn(async () => ({ success: true, data: { session_id: 's2', challenges: ['blink'] } })),
  getEkycStatus: jest.fn(),
  isSessionUsable: () => true,
  uploadEkycIdCard: jest.fn(async () => ({ success: true, data: { status: 'ok' } })),
  correctEkycIdCard: jest.fn(async () => ({ success: true, data: null })),
  EKYC_APP_OUTDATED_MESSAGE: '',
}));

describe('restartEkycSession', () => {
  beforeEach(() => {
    jest.clearAllMocks();
    useEkycStore.getState().resetFlow();
  });

  it.each(['passport', 'thai_dl', 'thai_id'] as const)('ถ่ายใบหน้าใหม่ → ส่งรูปเดิมพร้อมชนิดเอกสารเดิม (%s)', async (docType) => {
    useEkycStore.getState().setDocType(docType);
    useEkycStore.getState().setCard('file:///card.jpg');
    expect(await restartEkycSession('face')).toEqual({ kind: 'face' });
    expect(uploadEkycIdCard).toHaveBeenCalledWith('s2', 'file:///card.jpg', docType);
  });

  it('ชื่ออังกฤษที่ผู้ใช้แก้ไว้ (พาสปอร์ต) ถูกส่งซ้ำเข้ารอบใหม่', async () => {
    useEkycStore.getState().setDocType('passport');
    useEkycStore.getState().setCard('file:///card.jpg');
    useEkycStore.getState().setCorrections({ name_en: 'HANAKO TANAKA' });
    expect(await restartEkycSession('face')).toEqual({ kind: 'face' });
    expect(correctEkycIdCard).toHaveBeenCalledWith('s2', { name_en: 'HANAKO TANAKA' });
  });

  it('ถ่ายเอกสารใหม่ → ไม่ส่งรูปเดิม', async () => {
    useEkycStore.getState().setCard('file:///card.jpg');
    expect(await restartEkycSession('card')).toEqual({ kind: 'capture' });
    expect(uploadEkycIdCard).not.toHaveBeenCalled();
  });
});
