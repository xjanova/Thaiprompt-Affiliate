/**
 * 426 APP_UPDATE_REQUIRED → เรียกตัวจัดการ "พาไปหน้าอัปเดต" · ข้อความเข้าสู่ระบบไม่สำเร็จเป็นภาษาไทยเสมอ
 * รัน: npx jest services/api/__tests__/appUpdateRequired.test.ts
 */
import { AxiosError, type InternalAxiosRequestConfig } from 'axios';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import { apiClient, login } from '@/services/api';
import { apiGet, setAppUpdateRequiredHandler } from '../client';

jest.mock('expo-secure-store', () => ({
  getItemAsync: jest.fn(async () => null),
  setItemAsync: jest.fn(),
  deleteItemAsync: jest.fn(),
}));
jest.mock('@/config/appConfig', () => ({ APP_REQUEST_BUILD: 50 }));
jest.mock('@/stores/syncStore', () => ({
  useSyncStore: {
    getState: () => ({
      startSync: jest.fn(), completeSync: jest.fn(), failSync: jest.fn(), setStatus: jest.fn(), isConnected: true,
    }),
  },
}));

const rejectWith = (config: InternalAxiosRequestConfig, status: number, data: unknown) =>
  new AxiosError('Request failed', 'ERR_BAD_REQUEST', config, undefined, {
    config, status, statusText: 'Error', headers: {}, data,
  });

describe('426 app update required', () => {
  beforeEach(() => { jest.useFakeTimers(); });
  afterEach(() => {
    setAppUpdateRequiredHandler(null);
    jest.clearAllTimers();
    jest.useRealTimers();
  });

  it('calls the registered handler and keeps the Thai server message', async () => {
    const handler = jest.fn();
    setAppUpdateRequiredHandler(handler);
    apiClient.defaults.adapter = async (config) => {
      throw rejectWith(config, 426, {
        success: false,
        code: 'APP_UPDATE_REQUIRED',
        message: 'กรุณาอัปเดตแอป Thai Prompt APP เป็นรุ่นล่าสุดก่อนรับงาน',
        data: { min_build: 51 },
      });
    };
    const result = await apiGet('/rider/jobs');
    expect(handler).toHaveBeenCalledWith({
      message: 'กรุณาอัปเดตแอป Thai Prompt APP เป็นรุ่นล่าสุดก่อนรับงาน',
      minBuild: 51,
    });
    expect(result).toMatchObject({ success: false, code: 'APP_UPDATE_REQUIRED', status: 426 });
  });

  it('does not call the handler for other errors', async () => {
    const handler = jest.fn();
    setAppUpdateRequiredHandler(handler);
    apiClient.defaults.adapter = async (config) => { throw rejectWith(config, 422, { message: 'x' }); };
    await apiGet('/rider/jobs');
    expect(handler).not.toHaveBeenCalled();
  });
});

describe('login failure message', () => {
  beforeEach(() => { jest.useFakeTimers(); });
  afterEach(() => {
    jest.clearAllTimers();
    jest.useRealTimers();
  });

  it.each([
    [429, { message: 'Too many login attempts. Please try again in 30 minutes.', retry_after: 1800 }, 'ลองเข้าสู่ระบบผิดหลายครั้งเกินไป กรุณารออีก 30 นาทีแล้วลองใหม่'],
    [429, { message: 'Too Many Attempts.' }, 'ลองเข้าสู่ระบบถี่เกินไป กรุณารอสักครู่แล้วลองใหม่'],
    [401, { message: 'Unauthenticated.' }, 'อีเมลหรือรหัสผ่านไม่ถูกต้อง'],
    [422, { message: 'อีเมลหรือรหัสผ่านไม่ถูกต้อง' }, 'อีเมลหรือรหัสผ่านไม่ถูกต้อง'],
  ])('HTTP %s → Thai message', async (status, data, expected) => {
    apiClient.defaults.adapter = async (config) => { throw rejectWith(config, status, data); };
    const result = await login('a@b.co', 'password1');
    expect(result.success).toBe(false);
    expect(result.message).toBe(expected);
  });

  it('never shows an English 5xx body', async () => {
    apiClient.defaults.adapter = async (config) => { throw rejectWith(config, 500, { message: 'Server Error' }); };
    const result = await login('a@b.co', 'password1');
    expect(result.message).not.toBe('Server Error');
    expect(/[฀-๿]/.test(result.message || '')).toBe(true);
  });
});
