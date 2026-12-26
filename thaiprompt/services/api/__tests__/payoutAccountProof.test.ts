/**
 * ส่งรูปหน้าสมุดบัญชี (POST /wallet/bank-accounts/{id}/proof) — ฟิลด์ verification_proof แบบ multipart
 */

const mockApiUpload = jest.fn(async (..._args: unknown[]) => ({ success: true, data: { id: 7 } }));

jest.mock('../client', () => {
  const actual = jest.requireActual('../client');
  return { ...actual, apiUpload: (...args: unknown[]) => mockApiUpload(...args) };
});

import { uploadPayoutAccountProof } from '../accountApi';

describe('uploadPayoutAccountProof', () => {
  it('ส่งรูปเป็น verification_proof ไปที่บัญชีนั้น', async () => {
    const appended: Array<[string, unknown]> = [];
    const RealFormData = global.FormData;
    (global as any).FormData = class {
      append(key: string, value: unknown) {
        appended.push([key, value]);
      }
    };
    try {
      await uploadPayoutAccountProof(7, 'file:///cache/passbook.png');
    } finally {
      (global as any).FormData = RealFormData;
    }
    expect(mockApiUpload).toHaveBeenCalledTimes(1);
    expect(mockApiUpload.mock.calls[0][0]).toBe('/wallet/bank-accounts/7/proof');
    expect(appended).toEqual([['verification_proof', { uri: 'file:///cache/passbook.png', name: 'bank-proof-7.png', type: 'image/png' }]]);
  });
});
