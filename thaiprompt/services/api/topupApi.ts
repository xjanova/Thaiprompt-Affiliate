/**
 * เติมเงินด้วยการโอนธนาคาร: บิลที่ค้างอยู่ + แนบสลิปกับบิลเดิม
 * (สร้างบิลและเช็คสถานะใช้ initializeWalletTopup / checkPaymentStatus ใน services/api.ts)
 */

import type { PaymentTransaction } from '@/services/api';
import { apiGet, apiUpload, fileFromUri, type ApiResult } from './client';

/** บิลโอนธนาคารที่ยังไม่จบ ใหม่สุดก่อน (อ่านไม่ได้ = ไม่มี) */
export const getPendingBankTopups = async (): Promise<PaymentTransaction[]> => {
  const res = await apiGet<PaymentTransaction[]>('/wallet/topup/pending');
  return res.success && Array.isArray(res.data) ? res.data.filter((bill) => !!bill?.transaction_id) : [];
};

export const attachTopupSlip = (transactionId: string, uri: string): Promise<ApiResult<PaymentTransaction>> => {
  const form = new FormData();
  form.append('slip', fileFromUri(uri, 'slip') as unknown as Blob);
  return apiUpload<PaymentTransaction>(`/wallet/topup/${encodeURIComponent(transactionId)}/slip`, form, {
    fallbackMessage: 'ส่งสลิปไม่สำเร็จ ลองใหม่อีกครั้งนะ',
  });
};
