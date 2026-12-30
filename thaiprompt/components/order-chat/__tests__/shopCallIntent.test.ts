import { afterEach, describe, expect, it, jest } from '@jest/globals';
import { rememberCallPress, takeCallPress } from '../shopCallIntent';

afterEach(() => { jest.useRealTimers(); });

describe('กดปุ่มโทรหาร้าน', () => {
  it('โทรให้เลยได้ครั้งเดียว เฉพาะร้านที่กด', () => {
    rememberCallPress('store', 5);
    expect(takeCallPress('fresh-market', 5)).toBe(false);
    rememberCallPress('store', 5);
    expect(takeCallPress('store', 5)).toBe(true);
    expect(takeCallPress('store', 5)).toBe(false);
  });

  it('เปิดจากลิงก์ (ไม่ได้กดปุ่ม) หรือกดไว้นานแล้ว = ไม่โทรเอง', () => {
    expect(takeCallPress('store', 5)).toBe(false);
    jest.useFakeTimers();
    rememberCallPress('store', 5);
    jest.advanceTimersByTime(6000);
    expect(takeCallPress('store', 5)).toBe(false);
  });
});
