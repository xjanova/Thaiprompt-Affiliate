/**
 * ActionQueueHost — ตัวส่งปุ่มสถานะที่ค้างไว้ตอนเน็ตหลุด (ติดตั้งครั้งเดียวที่ app/_layout.tsx)
 *
 * ลองส่งเมื่อ: เปิดแอป · กลับเข้าแอป · เน็ตกลับมา · มีของใหม่เข้าคิว · ทุก 15 วินาทีระหว่างยังมีของค้าง
 * ส่งไม่ได้ถาวร → บอกผู้ใช้เป็นกล่องข้อความ (เรื่องออเดอร์/งานจริง เงียบไม่ได้)
 */

import { useEffect, useRef } from 'react';
import { Alert, AppState } from 'react-native';
import NetInfo from '@react-native-community/netinfo';
import { stopOrderAlarm } from '@/components/alerts/orderAlarmService';
import { useAuthStore } from '@/stores/authStore';
import { fmSellerOrderAction, type FmSellerAction } from '@/services/api/taladsodSellerApi';
import { sellerOrderAction, type SellerOrderAction } from '@/services/api/merchantApi';
import { updateRiderJobStatus } from '@/services/api/riderApi';
import {
  clearActionQueue,
  flushActionQueue,
  hydrateActionQueue,
  remainingPrepMinutes,
  useActionQueue,
  type QueuedAction,
  type SendResult,
} from '@/services/actionQueue';

const RETRY_MS = 15_000;

type RiderStep = 'picking_up' | 'picked_up' | 'delivering';

/** ส่งหนึ่งรายการไป server */
export const sendQueuedAction = async (item: QueuedAction, now: number): Promise<SendResult> => {
  if (item.kind === 'rider_status') return updateRiderJobStatus(item.targetId, item.action as RiderStep);

  if (item.kind === 'shop_order') {
    const result = await sellerOrderAction(item.targetId, { action: item.action as SellerOrderAction });
    if (result.success) stopOrderAlarm('shop', item.targetId);
    return result;
  }

  const result = await fmSellerOrderAction(
    item.targetId,
    item.action as FmSellerAction,
    undefined,
    item.payload?.rider,
    undefined,
    remainingPrepMinutes(item, now)
  );
  if (result.success) stopOrderAlarm('fresh-market', item.targetId);
  return result;
};

const notifyDropped = (
  item: QueuedAction,
  reason: { kind: 'expired' } | { kind: 'rejected'; code: string; message: string }
): void => {
  // ไรเดอร์: สถานะบน server ไปไกลกว่าปุ่มที่ค้างแล้ว (เช่น สแกนรับของไปแล้ว) = ไม่ต้องรบกวน หน้างานแสดงสถานะล่าสุดเอง
  if (item.kind === 'rider_status' && reason.kind === 'rejected' && reason.code === 'INVALID_TRANSITION') return;
  // ร้าน e-commerce: ครั้งแรกส่งถึงแล้วแต่คำตอบหาย → ส่งซ้ำ = ACTION_NOT_ALLOWED (ออเดอร์ถูกยกเลิก ร้านได้แจ้งเตือนแยกอยู่แล้ว)
  if (item.kind === 'shop_order' && reason.kind === 'rejected' && reason.code === 'ACTION_NOT_ALLOWED') return;
  Alert.alert(
    'ส่งปุ่มที่กดไว้ไม่ได้',
    reason.kind === 'expired'
      ? `${item.label}\nไม่มีเน็ตนานเกินไป เปิดดูสถานะล่าสุดแล้วกดใหม่อีกครั้งนะ`
      : `${item.label}\n${reason.message}`
  );
};

export const ActionQueueHost: React.FC = () => {
  const userId = useAuthStore((s) => s.user?.id ?? null);
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const queue = useActionQueue();
  const activeUserId = isAuthenticated && userId ? Number(userId) : null;
  const userIdRef = useRef(activeUserId);
  userIdRef.current = activeUserId;
  const wasSignedInRef = useRef(false);

  const flush = useRef(() => {
    flushActionQueue({ userId: userIdRef.current, send: sendQueuedAction, onDropped: notifyDropped }).catch(() => {});
  }).current;

  useEffect(() => {
    hydrateActionQueue().catch(() => {});
  }, []);

  // ออกจากระบบจริง = ทิ้งของค้างทั้งหมด (ตอนเปิดแอปที่ยังตรวจ token ไม่เสร็จ ไม่ถือว่าออกจากระบบ)
  useEffect(() => {
    if (activeUserId) {
      wasSignedInRef.current = true;
      flush();
    } else if (wasSignedInRef.current) {
      wasSignedInRef.current = false;
      clearActionQueue().catch(() => {});
    }
  }, [activeUserId, flush]);

  // มีของใหม่เข้าคิว → ลองส่งทันที (เช่น กดขั้นต่อไปตอนเน็ตกลับมาแล้วแต่ขั้นก่อนหน้ายังไม่ทันส่ง)
  const waitingCount = queue.length;
  useEffect(() => {
    if (waitingCount > 0) flush();
  }, [waitingCount, flush]);

  const waiting = waitingCount > 0 && activeUserId !== null;
  useEffect(() => {
    if (!waiting) return undefined;
    const timer = setInterval(flush, RETRY_MS);
    const app = AppState.addEventListener('change', (state) => {
      if (state === 'active') flush();
    });
    // เน็ตกลับมา → ส่งเลย ไม่รอครบรอบ (ตัวฟังตอบสถานะปัจจุบันทันทีที่สมัคร = ลองส่งครั้งแรกด้วย)
    const unsubscribe = NetInfo.addEventListener((state) => {
      if (state.isConnected) flush();
    });
    return () => {
      clearInterval(timer);
      app.remove();
      unsubscribe();
    };
  }, [waiting, flush]);

  return null;
};

export default ActionQueueHost;
