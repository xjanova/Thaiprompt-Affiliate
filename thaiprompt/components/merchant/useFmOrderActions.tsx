/**
 * useFmOrderActions — ทุกอย่างที่เกิดเมื่อร้านกดปุ่มบนออเดอร์ตลาดไทยพร้อม (ใช้ร่วมกัน: หน้ารายการ + กระดานรวม)
 *
 * - กันกดซ้ำต่อออเดอร์ · แผ่นเลือกขนาด/โบนัส/ไรเดอร์ · แผ่นเหตุผลยกเลิก · ยืนยันรับเงินสด
 * - ทำสำเร็จ → หยุดเสียงเตือนวนของออเดอร์นั้นทันที + ส่งออเดอร์ล่าสุดให้หน้าจอ
 * - เน็ตหลุดตอนกดรับ/เริ่มเตรียม/พร้อม/ส่งมอบ (2026-12-25) → เก็บเข้าคิว แอปส่งให้เองเมื่อเน็ตกลับมา
 *
 * @example
 * const { handleAction, sheets } = useFmOrderActions({ onUpdated, onStale, onNotice });
 * return <Screen>...{sheets}</Screen>;
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Alert } from 'react-native';
import { formatBaht, resultHaptic } from '@/components/ui';
import { stopOrderAlarm } from '@/components/alerts/orderAlarmService';
import { useMountedRef } from '@/components/taladsod/hooks';
import { enqueueAction, useActionQueue } from '@/services/actionQueue';
import { getFmRiderCandidates } from '@/services/api/merchantApi';
import type { DeclinePayload } from '@/services/api/orderCasesApi';
import { fmSellerOrderAction, type FmSellerAction, type FmSellerOrder } from '@/services/api/taladsodSellerApi';
import { useAuthStore } from '@/stores/authStore';
import { DeclineReasonSheet } from './DeclineReasonSheet';
import { RiderBoostSheet, type RiderBoostChoice } from './RiderBoostSheet';
import { fmActionLook } from './fmHelpers';
import { parsePickOutcome, pickOutcomeTitle } from './riderPickText';

/** ส่งซ้ำแล้วไม่เกิดผลสองครั้ง (server ตอบเหมือนเดิมเมื่อถึงสถานะแล้ว) → เก็บเข้าคิวตอนเน็ตหลุดได้ */
const QUEUEABLE: readonly FmSellerAction[] = ['accept', 'prepare', 'ready', 'handover'];

/** ออเดอร์เปลี่ยนไปจากที่เห็นบนจอแล้ว → โหลดใหม่ */
const STALE_CODES = [
  'INVALID_TRANSITION',
  'CONFLICT',
  'ORDER_NOT_FOUND',
  'VALIDATION_ERROR',
  'CUSTOMER_RIDER_LOCKED',
  'PREP_TIME_NOT_SET',
  'PREP_TIME_LIMIT',
];

export interface FmActionInput {
  /** accept / extend_prep: เวลาทำ (นาที) */
  prepMinutes?: number;
}

export interface UseFmOrderActionsOptions {
  /** ออเดอร์ล่าสุดหลังทำสำเร็จ */
  onUpdated: (order: FmSellerOrder) => void;
  /** ข้อมูลบนจอเก่าแล้ว → โหลดรายการใหม่ */
  onStale: () => void;
  onNotice: (tone: 'success' | 'warning', text: string) => void;
  onCancelled?: () => void;
}

/** ถามยืนยันแบบ Promise (Alert ของระบบ) */
const confirmAsync = (title: string, message: string, okLabel: string): Promise<boolean> =>
  new Promise((resolve) => {
    Alert.alert(
      title,
      message,
      [
        { text: 'ยังก่อน', style: 'cancel', onPress: () => resolve(false) },
        { text: okLabel, onPress: () => resolve(true) },
      ],
      { cancelable: true, onDismiss: () => resolve(false) }
    );
  });

const queuedLabel = (order: FmSellerOrder, action: FmSellerAction, input?: FmActionInput): string => {
  const what = fmActionLook(action, order.delivery_type).label;
  return `${order.order_number} · ${what}${action === 'accept' && input?.prepMinutes ? ` ${input.prepMinutes} นาที` : ''}`;
};

export const useFmOrderActions = ({ onUpdated, onStale, onNotice, onCancelled }: UseFmOrderActionsOptions) => {
  const mountedRef = useMountedRef();
  const actingRef = useRef(new Set<number>());
  const callbacksRef = useRef({ onUpdated, onStale, onNotice, onCancelled });
  callbacksRef.current = { onUpdated, onStale, onNotice, onCancelled };

  const [cancelTarget, setCancelTarget] = useState<FmSellerOrder | null>(null);
  /**
   * ready = กดพร้อมส่ง (เรียกไรเดอร์) · boost_rider = เพิ่มโบนัสระหว่างรอ
   * call_rider = เรียกไรเดอร์ใหม่ หรือเรียกก่อนของเสร็จ (ครั้งแรกของออเดอร์ → เลือกขนาด/โบนัสได้ด้วย)
   */
  const [boostTarget, setBoostTarget] = useState<{ order: FmSellerOrder; action: 'ready' | 'boost_rider' | 'call_rider' } | null>(null);
  const [boostBusy, setBoostBusy] = useState(false);

  // ปุ่มที่ค้างไว้เพิ่งถูกส่ง/ถูกทิ้ง → สถานะบนจอเก่าแล้ว
  const queuedCount = useActionQueue().filter((i) => i.kind === 'fm_order').length;
  const prevQueuedRef = useRef(queuedCount);
  useEffect(() => {
    if (queuedCount < prevQueuedRef.current) callbacksRef.current.onStale();
    prevQueuedRef.current = queuedCount;
  }, [queuedCount]);

  const runAction = useCallback(
    async (order: FmSellerOrder, action: FmSellerAction, input?: FmActionInput, rider?: RiderBoostChoice): Promise<boolean> => {
      if (actingRef.current.has(order.id)) return false;
      actingRef.current.add(order.id);
      try {
        const res = await fmSellerOrderAction(order.id, action, undefined, rider, undefined, input?.prepMinutes);

        if (!res.success && res.status === 0 && QUEUEABLE.includes(action)) {
          const userId = useAuthStore.getState().user?.id;
          if (userId) {
            // ร้านจัดการแล้ว แค่ส่งไม่ออก → เสียงเตือนวนต้องเงียบด้วย
            stopOrderAlarm('fresh-market', order.id);
            await enqueueAction({
              userId: Number(userId),
              kind: 'fm_order',
              targetId: order.id,
              action,
              payload: { prep_minutes: input?.prepMinutes, rider },
              label: queuedLabel(order, action, input),
            });
            resultHaptic('warning');
            return true;
          }
        }

        // ร้านจัดการออเดอร์นี้แล้ว → เสียงเตือนวนต้องเงียบทันที แม้ออกจากหน้านี้ไปแล้ว
        if (res.success) stopOrderAlarm('fresh-market', order.id);
        if (!mountedRef.current) return false;
        if (res.success) {
          resultHaptic('success');
          callbacksRef.current.onUpdated(res.data);
          // ร้านเลือกไรเดอร์เองแต่คนนั้นไม่ว่างแล้ว → ต้องบอกให้เห็นชัด (แถบแจ้งหายเองใน 2-3 วินาที ร้านจะนั่งรอผิดคน)
          const outcome = parsePickOutcome(res.data.pick_outcome);
          if (outcome && outcome.status !== 'sent') Alert.alert(pickOutcomeTitle(outcome), outcome.message);
          callbacksRef.current.onNotice('success', res.message || fmActionLook(action, order.delivery_type).done);
          return true;
        }
        resultHaptic('error');
        Alert.alert('ทำรายการไม่สำเร็จ', res.message);
        if (STALE_CODES.includes(res.code)) callbacksRef.current.onStale();
        return false;
      } finally {
        actingRef.current.delete(order.id);
      }
    },
    [mountedRef]
  );

  const handleAction = useCallback(
    async (order: FmSellerOrder, action: FmSellerAction, input?: FmActionInput): Promise<void> => {
      if (action === 'cancel') {
        setCancelTarget(order);
        return;
      }
      // ส่งด้วยไรเดอร์ + server ใหม่: เลือกขนาด/โบนัสก่อนกดพร้อมส่ง และตอนเพิ่มโบนัส (server เก่า = กดพร้อมส่งตามเดิม)
      if ((action === 'ready' && order.delivery_type === 'rider' && order.rider_boost && !order.rider_job) || action === 'boost_rider') {
        if (!order.rider_boost) return;
        setBoostTarget({ order, action });
        return;
      }
      // 🛵 เรียกไรเดอร์ (ใหม่ / ก่อนของเสร็จ): ให้ร้านเลือกวิธีเรียก
      if (action === 'call_rider' && order.delivery_type === 'rider') {
        setBoostTarget({ order, action });
        return;
      }
      if (action === 'handover' && order.payment_method === 'cod') {
        const ok = await confirmAsync(
          'ส่งมอบและรับเงินแล้ว?',
          `ยืนยันว่าลูกค้ารับของและจ่ายเงินสด ${formatBaht(order.grand_total || order.total_amount)} แล้ว`,
          'ยืนยัน'
        );
        if (!ok) return;
      }
      await runAction(order, action, input);
    },
    [runAction]
  );

  const submitBoost = async (choice: RiderBoostChoice) => {
    if (!boostTarget || boostBusy) return;
    setBoostBusy(true);
    const ok = await runAction(boostTarget.order, boostTarget.action, undefined, choice);
    if (!mountedRef.current) return;
    setBoostBusy(false);
    if (ok) setBoostTarget(null);
  };

  /** ยกเลิกออเดอร์ — ส่งไม่สำเร็จ = คืนข้อความให้แผ่นเหตุผลแสดง ของที่กรอกไว้ไม่หาย */
  const submitCancel = async (payload: DeclinePayload): Promise<string | null> => {
    const order = cancelTarget;
    if (!order) return null;
    if (actingRef.current.has(order.id)) return 'กำลังทำรายการอื่นของออเดอร์นี้อยู่ รอสักครู่แล้วลองใหม่';
    actingRef.current.add(order.id);
    try {
      const res = await fmSellerOrderAction(order.id, 'cancel', payload.reason, undefined, payload.reason_code);
      if (res.success) stopOrderAlarm('fresh-market', order.id);
      if (!mountedRef.current) return null;
      if (res.success) {
        resultHaptic('success');
        setCancelTarget(null);
        callbacksRef.current.onUpdated(res.data);
        callbacksRef.current.onNotice('success', res.message || fmActionLook('cancel', order.delivery_type).done);
        callbacksRef.current.onCancelled?.();
        return null;
      }
      resultHaptic('error');
      if (['INVALID_TRANSITION', 'CONFLICT', 'ORDER_NOT_FOUND', 'HANDOVER_PENDING'].includes(res.code)) callbacksRef.current.onStale();
      if (['INVALID_TRANSITION', 'ORDER_NOT_FOUND'].includes(res.code)) {
        // ออเดอร์เปลี่ยนสถานะไปแล้ว กรอกเหตุผลต่อไม่มีประโยชน์
        setCancelTarget(null);
        Alert.alert('ยกเลิกออเดอร์นี้ไม่ได้แล้ว', res.message);
        return null;
      }
      return res.message;
    } finally {
      actingRef.current.delete(order.id);
    }
  };

  const callingEarly = boostTarget?.action === 'call_rider' && boostTarget.order.can_call_rider_early;
  const sheets = (
    <>
      <RiderBoostSheet
        visible={!!boostTarget}
        mode={boostTarget?.action === 'boost_rider' ? 'boost' : 'request'}
        options={boostTarget?.order.rider_boost}
        busy={boostBusy}
        title={
          boostTarget?.action === 'ready'
            ? 'ของพร้อมแล้ว เรียกไรเดอร์'
            : callingEarly
              ? 'เรียกไรเดอร์มารอเลย'
              : boostTarget?.action === 'call_rider'
                ? 'เรียกไรเดอร์ใหม่'
                : undefined
        }
        submitLabel={boostTarget?.action === 'ready' ? 'พร้อมส่ง + เรียกไรเดอร์' : undefined}
        // 🛵 (2026-12-20) เลือกไรเดอร์ได้ตอนเรียก (ทุกคนที่ว่างใกล้ร้าน / เลือกเอง + ดาว) · ลูกค้าล็อกไว้ = แสดงป้ายแทนตัวเลือก
        orderId={boostTarget && boostTarget.action !== 'boost_rider' ? boostTarget.order.id : undefined}
        customerLock={boostTarget?.order.customer_rider_lock ?? null}
        loadCandidates={getFmRiderCandidates}
        pickOnly={boostTarget?.action === 'call_rider' && !callingEarly}
        onSubmit={submitBoost}
        onClose={() => setBoostTarget(null)}
      />

      <DeclineReasonSheet
        visible={!!cancelTarget}
        targetKey={cancelTarget?.id ?? null}
        title="ยกเลิกออเดอร์นี้?"
        description={
          cancelTarget
            ? `${cancelTarget.order_number} · ลูกค้าจะได้รับแจ้งเตือนพร้อมเหตุผล${cancelTarget.payment_method !== 'cod' ? ' และได้เงินคืนเข้ากระเป๋า' : ''}`
            : undefined
        }
        submitLabel="ยืนยันยกเลิก"
        isPaid={cancelTarget?.payment_status === 'paid'}
        onSubmit={submitCancel}
        onClose={() => setCancelTarget(null)}
      />
    </>
  );

  return { handleAction, sheets };
};

export default useFmOrderActions;
