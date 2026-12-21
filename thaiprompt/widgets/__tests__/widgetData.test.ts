/**
 * ตัวโหลดข้อมูลวิดเจ็ต: ออกจากระบบ/สลับบัญชีระหว่างรอผล ต้องไม่เก็บ/วาดข้อมูลของบัญชีเดิม
 */

const mockStore: Record<string, string> = {};
let mockToken: string | null = 'tok-A';

jest.mock('@react-native-async-storage/async-storage', () => ({
  __esModule: true,
  default: {
    getItem: jest.fn(async (k: string) => (k in mockStore ? mockStore[k] : null)),
    setItem: jest.fn(async (k: string, v: string) => {
      mockStore[k] = v;
    }),
    removeItem: jest.fn(async (k: string) => {
      delete mockStore[k];
    }),
    multiRemove: jest.fn(async (keys: string[]) => {
      keys.forEach((k) => delete mockStore[k]);
    }),
  },
}));

jest.mock('expo-secure-store', () => ({
  getItemAsync: jest.fn(async () => mockToken),
}));

import { loadOrderWidget } from '../widgetData';

const summary = (name: string) => ({
  ok: true,
  status: 200,
  json: async () => ({ success: true, data: { store: { name }, counts: { to_confirm: 2 }, sales: { today: 900 } } }),
});

describe('loadOrderWidget', () => {
  beforeEach(() => {
    Object.keys(mockStore).forEach((k) => delete mockStore[k]);
    mockToken = 'tok-A';
  });

  it('ล็อกอินอยู่ → โหมดร้าน + เก็บแคช', async () => {
    global.fetch = jest.fn(async () => summary('ร้าน A')) as any;
    const res = await loadOrderWidget();
    expect(res.model.kind).toBe('seller');
    expect(mockStore['np.widget.order.v1']).toContain('ร้าน A');
  });

  it('ออกจากระบบระหว่างรอผล → logged_out และไม่เก็บแคชของบัญชีเดิม', async () => {
    global.fetch = jest.fn(async () => {
      mockToken = null; // ผู้ใช้กดออกจากระบบขณะคำขอยังไม่ตอบ
      return summary('ร้าน A');
    }) as any;
    const res = await loadOrderWidget();
    expect(res.model.kind).toBe('logged_out');
    expect(mockStore['np.widget.order.v1']).toBeUndefined();
  });

  it('สลับบัญชีระหว่างรอผล → โหลดใหม่ด้วยบัญชีปัจจุบัน', async () => {
    let call = 0;
    global.fetch = jest.fn(async () => {
      call += 1;
      if (call === 1) {
        mockToken = 'tok-B';
        return summary('ร้าน A');
      }
      return summary('ร้าน B');
    }) as any;
    const res = await loadOrderWidget();
    expect(res.model.kind === 'seller' && res.model.storeName).toBe('ร้าน B');
    expect(mockStore['np.widget.order.v1']).not.toContain('ร้าน A');
  });
});
