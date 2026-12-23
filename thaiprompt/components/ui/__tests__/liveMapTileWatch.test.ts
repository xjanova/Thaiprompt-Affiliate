/**
 * ทดสอบตัวเฝ้าภาพพื้นแผนที่ (eta-15) — รันโค้ดตัวเดียวกับที่ฝังในหน้าแผนที่
 *
 * รัน: npx jest components/ui/__tests__/liveMapTileWatch.test.ts
 */

import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import { TILE_FAIL_LIMIT, TILE_WAIT_MS, TILE_WATCH_JS } from '../liveMapTileWatch';

interface Watch {
  start: () => void;
  error: () => void;
  loaded: () => void;
  stop: () => void;
}

const make = (onBroken: () => void): Watch =>
  new Function('onBroken', 'limit', 'waitMs', `${TILE_WATCH_JS} return tileWatch(onBroken,limit,waitMs);`)(
    onBroken,
    TILE_FAIL_LIMIT,
    TILE_WAIT_MS
  );

describe('tileWatch', () => {
  beforeEach(() => {
    jest.useFakeTimers();
  });
  afterEach(() => {
    jest.useRealTimers();
  });

  it('พลาดหลายครั้งโดยไม่เคยได้ภาพเลย → สลับแผนที่สำรองครั้งเดียว', () => {
    const onBroken = jest.fn();
    const w = make(onBroken);
    w.start();
    for (let i = 0; i < TILE_FAIL_LIMIT - 1; i++) w.error();
    expect(onBroken).not.toHaveBeenCalled();
    w.error();
    w.error();
    jest.advanceTimersByTime(TILE_WAIT_MS * 2);
    expect(onBroken).toHaveBeenCalledTimes(1);
  });

  it('พลาดครั้งเดียวแล้วเงียบจนครบเวลา → สลับ', () => {
    const onBroken = jest.fn();
    const w = make(onBroken);
    w.start();
    w.error();
    jest.advanceTimersByTime(TILE_WAIT_MS - 1);
    expect(onBroken).not.toHaveBeenCalled();
    jest.advanceTimersByTime(1);
    expect(onBroken).toHaveBeenCalledTimes(1);
  });

  it('เคยได้ภาพแล้ว / เน็ตช้าแต่ไม่พลาด → ไม่สลับ', () => {
    const onBroken = jest.fn();
    const w = make(onBroken);
    w.start();
    w.loaded();
    for (let i = 0; i < TILE_FAIL_LIMIT * 3; i++) w.error();
    jest.advanceTimersByTime(TILE_WAIT_MS * 2);
    expect(onBroken).not.toHaveBeenCalled();

    w.start(); // เปลี่ยนธีม = เริ่มนับใหม่
    jest.advanceTimersByTime(TILE_WAIT_MS * 2);
    expect(onBroken).not.toHaveBeenCalled();
  });
});
