/**
 * RiderPresenceKeeper — ส่งตำแหน่งของไรเดอร์ที่ "เปิดรับงานอยู่" จากทุกหน้าของแอป (วางครั้งเดียวใน app/_layout.tsx)
 *
 * ทำไม: เดิมส่งเฉพาะตอนเปิดหน้าไรเดอร์/งานใกล้ฉันค้างไว้ ไปดูหน้ารายได้หรือแชทเกิน 15 นาที server ก็ปิดรับงานให้
 *       ร้านจึงเห็นตำแหน่งเก่าหรือไม่เห็นไรเดอร์เลย
 *
 * - ตัวจับเวลาเดียวของทั้งแอป (45 วิ) ทำงานเฉพาะ: ล็อกอินแล้ว + เคยเปิดรับงานในเครื่องนี้ + แอปอยู่ด้านหน้า
 *   ผู้ใช้ทั่วไปไม่เสีย API สักครั้ง · พับแอป/ล็อกจอ = หยุดทันที (ไม่ติดตามเบื้องหลัง สิทธิ์และข้อความยินยอมเหมือนเดิม)
 * - ระหว่างมีงาน ตัวติดตามงาน (services/location) ส่งอยู่แล้ว → ไม่ส่งซ้ำ · จุดอื่นเพิ่งส่ง = ข้ามรอบนี้
 * - กลับเข้าแอปแล้ว server ปิดรับงานให้ไปแล้ว → บอกให้ชัดหนึ่งครั้ง พร้อมปุ่มเริ่มรับงานอีกครั้ง
 *   (หน้าไรเดอร์มีการ์ดบอกค้างไว้แล้ว จึงไม่เด้งซ้ำตรงนั้น)
 */

import React, { useCallback, useEffect, useRef } from 'react';
import { Alert, AppState, type AppStateStatus } from 'react-native';
import { router, usePathname } from 'expo-router';
import { useAuthStore } from '@/stores/authStore';
import { getRiderStatus } from '@/services/api/riderApi';
import { getJobTrackingState, getLastLocationSentAt, pingRiderPresence } from '@/services/location';
import { PRESENCE_PING_MS, PRESENCE_RECHECK_MS, shouldPing } from './riderPresence';
import { useRiderPresenceStore } from './riderPresenceStore';
import { useRiderAvailability } from './useRiderAvailability';
import { useRiderPermissionFlow } from './useRiderPermissionFlow';

export const RiderPresenceKeeper: React.FC = () => {
  const userId = useAuthStore((s) => (s.isAuthenticated && s.isInitialized ? (s.user?.id ?? null) : null));
  const id = userId === null ? null : String(userId);
  const online = useRiderPresenceStore((s) => id !== null && s.presence.userId === id && s.presence.online);
  const needAlert = useRiderPresenceStore(
    (s) => id !== null && s.presence.userId === id && s.presence.autoOffline && !s.presence.alerted
  );

  const pathname = usePathname();
  const pathRef = useRef(pathname);
  pathRef.current = pathname;

  const flow = useRiderPermissionFlow();
  const { goOnline } = useRiderAvailability(flow);
  const goOnlineRef = useRef(goOnline);
  goOnlineRef.current = goOnline;
  const goingOnlineRef = useRef(false);
  const consentRef = useRef(true);

  // จำค่าของบัญชีนี้จากเครื่อง (แอปถูกปิดไประหว่างเปิดรับงาน)
  useEffect(() => {
    if (id !== null) useRiderPresenceStore.getState().hydrate(id).catch(() => {});
  }, [id]);

  /** ถาม server ตรงๆ ว่ายังเปิดรับงานอยู่ไหม (แยก "ระบบปิดให้" กับ "บัญชีถูกระงับ" ได้) */
  const confirmStatus = useCallback(async (forId: string) => {
    const requestedAt = Date.now();
    const result = await getRiderStatus();
    if (!result.success) return;
    const store = useRiderPresenceStore.getState();
    // เปลี่ยนบัญชี / กดหยุดรับงานเองไประหว่างรอคำตอบ → ไม่ใช้ผลนี้
    if (store.presence.userId !== forId || !store.presence.online) return;
    const rider = result.data?.rider ?? null;
    consentRef.current = !!rider?.permissions?.location_consent;
    store.report(forId, {
      type: 'server',
      availability: rider ? (rider.active_job_id ? 'busy' : rider.availability) : 'offline',
      active: rider?.status === 'approved',
    }, requestedAt);
  }, []);

  // ---------- ตัวจับเวลาเดียวของทั้งแอป ----------
  useEffect(() => {
    if (id === null || !online) return undefined;
    let stopped = false;
    let running = false;
    let appActive = AppState.currentState === 'active';
    let lastRecheckAt = 0;

    /** recheck = เพิ่งเปิด/กลับเข้าแอป → ต้องรู้สถานะจริงจาก server แม้หา GPS ไม่ได้ */
    const tick = async (recheck: boolean) => {
      if (stopped || running || !appActive) return;
      running = true;
      try {
        const presence = useRiderPresenceStore.getState().presence;
        const now = Date.now();
        // มีงานอยู่ → ตัวติดตามงานส่งตำแหน่งเอง
        if (await getJobTrackingState()) return;
        if (stopped) return;

        const sent = shouldPing(presence, getLastLocationSentAt(), now) ? await pingRiderPresence() : undefined;
        if (stopped) return;

        if (sent?.availability === 'offline') {
          await confirmStatus(id);
        } else if (sent === null && recheck && now - lastRecheckAt >= PRESENCE_RECHECK_MS) {
          // ส่งตำแหน่งไม่ได้ (GPS ปิด/สิทธิ์ถูกถอน) → ถามสถานะเฉยๆ
          lastRecheckAt = now;
          await confirmStatus(id);
        }
      } catch {
        // รอบหน้าลองใหม่
      } finally {
        running = false;
      }
    };

    tick(true);
    const timer = setInterval(() => tick(false), PRESENCE_PING_MS);
    const sub = AppState.addEventListener('change', (state: AppStateStatus) => {
      const wasActive = appActive;
      appActive = state === 'active';
      if (appActive && !wasActive) tick(true);
    });
    return () => {
      stopped = true;
      clearInterval(timer);
      sub.remove();
    };
  }, [id, online, confirmStatus]);

  // ---------- ระบบปิดรับงานให้ไปแล้ว → บอกหนึ่งครั้ง ----------
  useEffect(() => {
    if (!needAlert || id === null) return;
    useRiderPresenceStore.getState().report(id, { type: 'alerted' });
    if (pathRef.current === '/rider') return; // หน้าไรเดอร์มีการ์ดบอก + ปุ่มอยู่แล้ว

    Alert.alert(
      'ตอนนี้คุณไม่ได้รับงานอยู่',
      'ระบบปิดรับงานให้แล้ว ส่วนใหญ่เพราะไม่ได้รับตำแหน่งจากแอปนานเกินไป ตอนนี้ร้านมองไม่เห็นคุณ และงานใหม่จะไม่เข้า',
      [
        { text: 'พักก่อน', style: 'cancel' },
        {
          text: 'เริ่มรับงานอีกครั้ง',
          onPress: async () => {
            if (goingOnlineRef.current) return;
            goingOnlineRef.current = true;
            try {
              const ok = await goOnlineRef.current({ hasConsent: consentRef.current });
              if (ok) router.push('/rider' as never);
            } finally {
              goingOnlineRef.current = false;
            }
          },
        },
      ]
    );
  }, [needAlert, id]);

  return <>{flow.element}</>;
};

export default RiderPresenceKeeper;
