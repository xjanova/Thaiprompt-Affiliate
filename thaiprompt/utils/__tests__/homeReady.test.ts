/** แตะแจ้งเตือนตอนแอปปิดอยู่ — หน้าที่เปิดต้องไม่โดนการพาไปแท็บหลักทับหาย */

const mockPush = jest.fn();
let mockAuth = { isInitialized: true, isAuthenticated: true };

jest.mock('expo-router', () => ({ router: { push: (path: string) => mockPush(path) } }));
jest.mock('@/components/ui/WebsiteButton', () => ({ openWebsite: async () => 'session' }));
jest.mock('@/stores/authStore', () => ({
  useAuthStore: { getState: () => mockAuth, subscribe: () => () => undefined },
}));

import { HOME_WAIT_MS, LAUNCH_WINDOW_MS, markHomeReady, resetHomeReady } from '../homeReady';
import { openNotificationTarget } from '../openNotification';

const JOB = { type: 'rider_job_offer', job_id: 7 };
const flush = async () => {
  for (let i = 0; i < 5; i += 1) await Promise.resolve();
};

beforeEach(() => {
  jest.useFakeTimers();
  mockPush.mockClear();
  mockAuth = { isInitialized: true, isAuthenticated: true };
  resetHomeReady();
});
afterEach(() => jest.useRealTimers());

it('เปิดแอปใหม่และล็อกอินอยู่ → รอแท็บหลักขึ้นก่อนแล้วค่อยเปิดหน้างาน', async () => {
  openNotificationTarget(JOB);
  await flush();
  expect(mockPush).not.toHaveBeenCalled();
  markHomeReady();
  await flush();
  expect(mockPush).toHaveBeenCalledTimes(1);
  expect(mockPush.mock.calls[0][0]).toContain('/rider-job-detail?id=7');
});

it('แท็บหลักไม่ขึ้นสักที (เปิดด้วยลิงก์) → ไปต่อเองเมื่อครบเวลา ไม่ค้าง', async () => {
  openNotificationTarget(JOB);
  await flush();
  jest.advanceTimersByTime(HOME_WAIT_MS);
  await flush();
  expect(mockPush).toHaveBeenCalledTimes(1);
});

it('เปิดแอปมานานแล้ว / แท็บหลักขึ้นแล้ว / ยังไม่ล็อกอิน → ไม่รอ', async () => {
  jest.setSystemTime(Date.now() + LAUNCH_WINDOW_MS);
  openNotificationTarget(JOB);
  await flush();
  expect(mockPush).toHaveBeenCalledTimes(1);

  resetHomeReady();
  markHomeReady();
  openNotificationTarget(JOB);
  await flush();
  expect(mockPush).toHaveBeenCalledTimes(2);

  resetHomeReady();
  mockAuth = { isInitialized: true, isAuthenticated: false };
  openNotificationTarget(JOB);
  await flush();
  expect(mockPush).toHaveBeenCalledTimes(3);
});
