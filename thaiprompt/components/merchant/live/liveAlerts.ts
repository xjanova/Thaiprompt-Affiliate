/**
 * แจ้งผลล้มเหลวของคำสั่งไลฟ์ (เริ่มไลฟ์ / ส่งต่อ / ซื้อแพ็ก ฯลฯ) พร้อมปุ่มไปแก้ต่อทันที
 *
 * ข้อความใช้ของ server (ภาษาไทยอยู่แล้ว) — ที่นี่แค่เติมปุ่มตาม code:
 *   LIVE_ALREADY_RUNNING   → ไปไลฟ์ที่กำลังออกอากาศอยู่ (data.live_session_id)
 *   INSUFFICIENT_BALANCE   → เติมเงิน (data.required / data.available)
 *   RESTREAM_PASS_REQUIRED → ไปหน้าส่งต่อเพื่อซื้อแพ็ก
 */

import { Alert } from 'react-native';
import { router } from 'expo-router';
import type { ApiFailure } from '@/services/api/client';
import { formatMoney } from './liveHelpers';

export const alertLiveFailure = (title: string, failure: ApiFailure, currentLiveId?: number): void => {
  const data = failure.data && typeof failure.data === 'object' ? (failure.data as Record<string, unknown>) : {};

  if (failure.code === 'LIVE_ALREADY_RUNNING') {
    const runningId = Number(data.live_session_id);
    if (Number.isSafeInteger(runningId) && runningId > 0 && runningId !== currentLiveId) {
      Alert.alert(title, failure.message, [
        { text: 'ปิด', style: 'cancel' },
        { text: 'ไปไลฟ์ที่เปิดอยู่', onPress: () => router.replace(`/merchant/live/${runningId}` as never) },
      ]);
      return;
    }
  }

  if (failure.code === 'INSUFFICIENT_BALANCE') {
    const required = Number(data.required);
    const available = Number(data.available);
    const detail =
      Number.isFinite(required) && Number.isFinite(available)
        ? `\nต้องใช้ ${formatMoney(required)} · ในกระเป๋ามี ${formatMoney(available)}`
        : '';
    Alert.alert(title, `${failure.message}${detail}`, [
      { text: 'ปิด', style: 'cancel' },
      { text: 'เติมเงิน', onPress: () => router.push('/wallet-topup' as never) },
    ]);
    return;
  }

  if (failure.code === 'RESTREAM_PASS_REQUIRED') {
    Alert.alert(title, failure.message, [
      { text: 'ปิด', style: 'cancel' },
      { text: 'ไปซื้อแพ็กส่งต่อ', onPress: () => router.push('/merchant/live/restream' as never) },
    ]);
    return;
  }

  Alert.alert(title, failure.message);
};
