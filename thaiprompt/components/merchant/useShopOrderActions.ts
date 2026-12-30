/**
 * useShopOrderActions — ปุ่มของออเดอร์ร้าน e-commerce บนกระดานรวม (2026-12-25)
 *
 * - confirm (ยืนยันรับ) = กดครั้งเดียวจบ · pickup_ready (พร้อมให้รับ) = ถามยืนยันก่อน เพราะแจ้งลูกค้าทันที
 * - เรียกไรเดอร์ / แจ้งพัสดุ / สแกนรับของ ต้องกรอกหรือใช้กล้อง → เปิดหน้าออเดอร์ที่ขั้นนั้นเลย (?open=)
 * - เน็ตหลุดตอนกดสองปุ่มแรก → เก็บเข้าคิว แอปส่งให้เอง (services/actionQueue)
 */

import { useCallback, useEffect, useRef } from 'react';
import { Alert } from 'react-native';
import { router } from 'expo-router';
import { resultHaptic, type IconName } from '@/components/ui';
import { stopOrderAlarm } from '@/components/alerts/orderAlarmService';
import { useMountedRef } from '@/components/taladsod/hooks';
import { enqueueAction, useActionQueue } from '@/services/actionQueue';
import { sellerOrderAction, type SellerOrderAction } from '@/services/api/merchantApi';
import { useAuthStore } from '@/stores/authStore';

/** ส่งซ้ำได้อย่างปลอดภัย (server ปฏิเสธซ้ำโดยไม่เปลี่ยนอะไร) */
export const SHOP_QUEUEABLE: readonly SellerOrderAction[] = ['confirm', 'pickup_ready'];

export const SHOP_ACTION_LOOK: Partial<Record<SellerOrderAction, { label: string; icon: IconName; open?: string }>> = {
  confirm: { label: 'ยืนยันรับออเดอร์', icon: 'check-circle' },
  request_rider: { label: 'ของพร้อม เรียกไรเดอร์', icon: 'moped', open: 'rider' },
  ship: { label: 'แจ้งจัดส่งพัสดุ', icon: 'package', open: 'ship' },
  pickup_ready: { label: 'พร้อมให้มารับแล้ว', icon: 'storefront' },
  pickup_complete: { label: 'ลูกค้ามารับ สแกน QR', icon: 'scan', open: 'pickup' },
};

/** ป้ายปุ่มตามวิธีส่ง — 📦 ส่งของด่วนใช้ปุ่มชุดเดียวกับรับที่ร้าน แต่คนที่มารับคือคนส่ง */
export const shopActionLook = (action: SellerOrderAction, deliveryMethod?: string | null) => {
  if (deliveryMethod === 'express' && action === 'pickup_ready') return { label: 'ของพร้อมส่ง', icon: 'package' as IconName };
  if (deliveryMethod === 'express' && action === 'pickup_complete') {
    return { label: 'คนส่งมารับ สแกน QR', icon: 'scan' as IconName, open: 'pickup' };
  }
  return SHOP_ACTION_LOOK[action];
};

/** ขั้นถัดไปของออเดอร์ (ปุ่มเดียวบนการ์ด) — ไม่มี = null */
export const nextShopAction = (allowed: readonly SellerOrderAction[]): SellerOrderAction | null =>
  (['confirm', 'request_rider', 'pickup_complete', 'pickup_ready', 'ship'] as SellerOrderAction[]).find((a) => allowed.includes(a)) ?? null;

export const useShopOrderActions = ({
  onChanged,
  onNotice,
}: {
  onChanged: (orderId: number, action: SellerOrderAction) => void;
  onNotice: (tone: 'success' | 'warning', text: string) => void;
}) => {
  const mountedRef = useMountedRef();
  const actingRef = useRef(new Set<number>());
  const callbacksRef = useRef({ onChanged, onNotice });
  callbacksRef.current = { onChanged, onNotice };

  const run = useCallback(
    async (order: { id: number; order_number: string; delivery_method?: string | null }, action: SellerOrderAction): Promise<void> => {
      if (actingRef.current.has(order.id)) return;
      actingRef.current.add(order.id);
      try {
        const res = await sellerOrderAction(order.id, { action });
        const userId = useAuthStore.getState().user?.id;
        if (!res.success && res.status === 0 && SHOP_QUEUEABLE.includes(action) && userId) {
          stopOrderAlarm('shop', order.id);
          await enqueueAction({
            userId: Number(userId),
            kind: 'shop_order',
            targetId: order.id,
            action,
            label: `${order.order_number} · ${shopActionLook(action, order.delivery_method)?.label ?? 'อัปเดตออเดอร์'}`,
          });
          resultHaptic('warning');
          return;
        }
        if (res.success) stopOrderAlarm('shop', order.id);
        if (!mountedRef.current) return;
        if (res.success) {
          resultHaptic('success');
          callbacksRef.current.onNotice('success', res.message || 'เรียบร้อย');
        } else {
          resultHaptic('error');
          Alert.alert('ทำรายการไม่สำเร็จ', res.message);
        }
        callbacksRef.current.onChanged(order.id, action);
      } finally {
        actingRef.current.delete(order.id);
      }
    },
    [mountedRef]
  );

  // ปุ่มที่ค้างไว้ถูกส่ง/ถูกทิ้งแล้ว → โหลดกระดานใหม่
  const queuedCount = useActionQueue().filter((i) => i.kind === 'shop_order').length;
  const prevRef = useRef(queuedCount);
  useEffect(() => {
    if (queuedCount < prevRef.current) callbacksRef.current.onChanged(0, 'confirm');
    prevRef.current = queuedCount;
  }, [queuedCount]);

  const handleShopAction = useCallback(
    async (order: { id: number; order_number: string; delivery_method?: string | null }, action: SellerOrderAction): Promise<void> => {
      const express = order.delivery_method === 'express';
      const open = SHOP_ACTION_LOOK[action]?.open;
      if (open) {
        router.push(`/merchant/order/${order.id}?open=${open}` as never);
        return;
      }
      if (action === 'pickup_ready') {
        const ok = await new Promise<boolean>((resolve) => {
          Alert.alert(
            express ? 'ของพร้อมส่งแล้ว?' : 'ของพร้อมให้รับแล้ว?',
            express ? 'ระบบจะแจ้งผู้ซื้อให้เรียกคนส่งมารับของที่ร้าน' : 'ระบบจะแจ้งเตือนลูกค้าให้มารับที่ร้าน',
            [
              { text: 'ยังก่อน', style: 'cancel', onPress: () => resolve(false) },
              { text: 'แจ้งลูกค้า', onPress: () => resolve(true) },
            ],
            { cancelable: true, onDismiss: () => resolve(false) }
          );
        });
        if (!ok) return;
      }
      await run(order, action);
    },
    [run]
  );

  return { handleShopAction };
};

export default useShopOrderActions;
