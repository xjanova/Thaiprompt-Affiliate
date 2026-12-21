/**
 * build Google Play: ต้องไม่โหลด/ไม่เปิดรับ/ไม่แสดงเหรียญ TPIX · build เว็บ (APK) ทำงานเหมือนเดิม
 */

const mockGetTpixPrice = jest.fn(async () => ({
  success: true,
  data: { spot: { price_thb: 2, price_thb_display: '฿2.00', updated_at: null }, payments_enabled: true, show_prices: true },
}));

jest.mock('@/services/api/tpixApi', () => ({ getTpixPrice: mockGetTpixPrice }));

const loadStore = (distribution: string | undefined) => {
  if (distribution === undefined) delete process.env.EXPO_PUBLIC_DISTRIBUTION;
  else process.env.EXPO_PUBLIC_DISTRIBUTION = distribution;
  let mod: typeof import('../tpixPriceStore') | undefined;
  jest.isolateModules(() => {
    mod = require('../tpixPriceStore');
  });
  return mod!.useTpixPriceStore;
};

describe('tpixPriceStore ตามช่องทางแจกแอป', () => {
  afterEach(() => {
    delete process.env.EXPO_PUBLIC_DISTRIBUTION;
    mockGetTpixPrice.mockClear();
  });

  it('build Google Play → ปิดรับ ไม่แสดงราคา และไม่ยิง API', async () => {
    const store = loadStore('play');
    await store.getState().refresh();
    const s = store.getState();
    expect(s.paymentsEnabled).toBe(false);
    expect(s.showPrices).toBe(false);
    expect(s.spot).toBeNull();
    expect(mockGetTpixPrice).not.toHaveBeenCalled();
  });

  it('build เว็บ (APK) → โหลดราคาและเปิดรับตาม server', async () => {
    const store = loadStore(undefined);
    await store.getState().refresh();
    const s = store.getState();
    expect(mockGetTpixPrice).toHaveBeenCalledTimes(1);
    expect(s.paymentsEnabled).toBe(true);
    expect(s.showPrices).toBe(true);
    expect(s.spot?.price_thb).toBe(2);
  });
});
