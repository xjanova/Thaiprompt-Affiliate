/**
 * รายละเอียดออเดอร์ของร้าน — GET /seller/orders/{id} + POST /seller/orders/{id}/action (SHOP-11 / SHOP-13)
 *
 * - แสดงปุ่มเฉพาะที่อยู่ใน allowed_actions จาก server เท่านั้น:
 *     confirm (ยืนยันรับออเดอร์) · request_rider (เรียกไรเดอร์) · ship (เลขพัสดุ + ขนส่ง)
 *     deliver (ยืนยันส่งถึง) · cancel (ต้องเลือกเหตุผล — DeclineReasonSheet)
 * - 📦 ส่งของด่วน (2026-12-30): "ของพร้อมส่ง" → ผู้ซื้อเรียกคนส่งเอง → สแกนรหัสของคนที่มารับ (ปุ่มชุดเดียวกับรับที่ร้าน)
 * - ออเดอร์ที่จ่ายแล้วแต่ร้านยกเลิกหรือไม่กดรับ = มีลิงก์ไปเรื่องที่แอดมินตรวจ
 * - 409 ACTION_NOT_ALLOWED → แจ้งแล้วโหลดใหม่ (มีคนกดไปก่อน/สถานะเปลี่ยน)
 * - รีเฟรชอัตโนมัติ (ไรเดอร์กำลังวิ่ง 15 วินาที, ปกติ 30 วินาที) + ดึงลงเพื่อรีเฟรช
 * - ค่าธรรมเนียม GP และรายรับสุทธิของร้านมาจาก server
 * - แท็บ "แชทกับลูกค้า" (?tab=chat — push แชทพามาที่นี่) ใช้แผงแชทเดียวกับฝั่งผู้ซื้อ
 *   GET/POST /seller/orders/{id}/messages · ป้ายตัวเลข = ข้อความลูกค้าที่ยังไม่อ่าน (detail.chat.unread)
 *
 * - สแกนรับของที่ร้าน (2026-12-17): ไรเดอร์รับงานแล้วแต่ยังไม่ได้รับของ → การ์ด "ให้ไรเดอร์สแกนรับของ"
 *   (QR หมุนเวียน + รหัส 6 หลัก — components/merchant/RiderPickupQrCard) ซ่อนเองเมื่อไรเดอร์รับของแล้ว
 *
 * หน้าตา: การ์ดสถานะ (ช่องไอคอนสีตามสถานะ) → การ์ดขั้นตอนถัดไป (ปุ่มใหญ่) → ไรเดอร์ → ที่อยู่ → สินค้า → ยอด → เส้นเวลาพัสดุ
 */

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { ActivityIndicator, Alert, StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { TourTarget } from '@/components/eve/tour/EveTour';
import { Image } from 'expo-image';
import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useAuthStore } from '@/stores/authStore';
import { getSellerOrderMessages, sendSellerOrderMessage } from '@/services/api/sellerChatApi';
import {
  getSellerOrder,
  getShippingProviders,
  sellerOrderAction,
  type SellerOrderAction,
  type SellerOrderActionBody,
  type SellerOrderDetail,
  type ShippingProvider,
} from '@/services/api/merchantApi';
import { isTrustedWebUrl } from '@/utils/linking';
import {
  Button3D,
  Card3D,
  Chip,
  EmptyState,
  Icon,
  Pill,
  PriceText,
  Screen,
  SectionHeader,
  formatBaht,
  resultHaptic,
  type IconName,
} from '@/components/ui';
import {
  ACTIVE_RIDER_STATUSES,
  Field,
  FormSheet,
  ORDER_STATUS_TONE,
  callPhone,
  formatThaiDateTime,
  openHttpsLink,
  toNumber,
} from '@/components/shop';
import { OrderChatPanel } from '@/components/shop/OrderChatPanel';
import { IconTile, NoticeBanner, RiderBoostSheet, type RiderBoostChoice } from '@/components/merchant';
import { QrScannerSheet } from '@/components/handover/QrScannerSheet';
import { looksLikePickupQr, normalizeSellerPickup, pickupLockMinutesLeft } from '@/utils/storePickup';
import { normalizeSellerExpress } from '@/utils/expressDelivery';
import { RiderPickupQrCard } from '@/components/merchant/RiderPickupQrCard';
import { DeclineReasonSheet } from '@/components/merchant/DeclineReasonSheet';
import { OrderCaseLink } from '@/components/merchant/OrderCaseKit';
import { useOrderCases } from '@/components/merchant/useOrderCases';
import type { DeclinePayload } from '@/services/api/orderCasesApi';
import { stopOrderAlarm } from '@/components/alerts/orderAlarmService';
import { addNotificationReceivedListener } from '@/services/notifications';
import { parsePickOutcome, pickOutcomeTitle } from '@/components/merchant/riderPickText';
import { riderEtaText } from '@/components/rider/riderEtaText';
import { PartyModerationPanel } from '@/components/moderation/PartyModerationPanel';
import { VerifiedBadge, isVerifiedFlag } from '@/components/people/VerifiedBadge';
import { TrainingBadgeSeal } from '@/components/badges/TrustSeals';
import { takeNotificationAccept } from '@/components/alerts/notificationActions';
import { useSensitiveScreen } from '@/hooks/useSensitiveScreen';
import { useKeepScreenOn } from '@/hooks/useKeepScreenOn';
import { normalizeCustomerLock } from '@/services/api/riderSocialApi';
import { useTheme, radii, spacing, typography } from '@/theme';
import { OrderChatButton } from '@/components/order-chat/OrderChatButton';

const RIDER_POLL_MS = 15000;
const POLL_MS = 30000;

const ACTION_SUCCESS: Record<SellerOrderAction, string> = {
  confirm: 'ยืนยันรับออเดอร์แล้ว เริ่มเตรียมสินค้าได้เลย',
  request_rider: 'เรียกไรเดอร์แล้ว ระบบกำลังหาไรเดอร์ใกล้ร้าน',
  boost_rider: 'อัปเดตโบนัสแล้ว ระบบแจ้งไรเดอร์ใกล้ร้านอีกรอบ',
  ship: 'บันทึกการจัดส่งแล้ว ลูกค้าจะได้รับเลขพัสดุ',
  deliver: 'ยืนยันส่งถึงแล้ว',
  cancel: 'ยกเลิกออเดอร์แล้ว',
  pickup_ready: 'แจ้งลูกค้าแล้วว่าพร้อมให้มารับ',
  pickup_complete: 'ส่งมอบของให้ลูกค้าแล้ว ออเดอร์เสร็จสิ้น เงินเข้ากระเป๋าร้านแล้ว',
};

/** แถวข้อมูลเล็ก: ไอคอนเส้น + ข้อความ */
const MetaLine: React.FC<{
  icon: IconName;
  color: string;
  children: React.ReactNode;
  variant?: 'bodySm' | 'caption' | 'micro';
  /** ตราต่อท้ายข้อความ (เช่น ตรา "ผ่านการอบรม" ของลูกค้า) */
  badge?: React.ReactNode;
}> = ({ icon, color, children, variant = 'caption', badge }) => (
  <View style={styles.metaLine}>
    <Icon name={icon} size={variant === 'bodySm' ? 16 : 14} color={color} style={styles.metaIcon} />
    {badge ? (
      <View style={[styles.flex, styles.metaBadgeRow]}>
        <Text style={[typography[variant], styles.shrink, { color }]}>{children}</Text>
        {badge}
      </View>
    ) : (
      <Text style={[typography[variant], styles.flex, { color }]}>{children}</Text>
    )}
  </View>
);

/** แชทกับลูกค้า — ผูกแผงแชทกลางเข้ากับ API ฝั่งร้าน */
const SellerChatPanel: React.FC<{ orderId: number; canSend: boolean; isRider: boolean; onRead: () => void }> = ({
  orderId,
  canSend,
  isRider,
  onRead,
}) => {
  const fetchPage = useCallback((page: number) => getSellerOrderMessages(orderId, { page, per_page: 50 }), [orderId]);
  const send = useCallback(
    (message: string, clientId: string) => sendSellerOrderMessage(orderId, message, clientId),
    [orderId]
  );
  const quickReplies = useMemo(
    () => [
      'ได้รับออเดอร์แล้ว กำลังเตรียมสินค้าให้',
      isRider ? 'เรียกไรเดอร์แล้ว รอรับของได้เลย' : 'จัดส่งแล้ว ดูเลขพัสดุได้ในคำสั่งซื้อ',
      'ขอบคุณที่อุดหนุนร้านเรานะ',
    ],
    [isRider]
  );
  return (
    <OrderChatPanel
      fetchPage={fetchPage}
      send={send}
      canSend={canSend}
      placeholder="พิมพ์ข้อความถึงลูกค้า"
      inputLabel="ข้อความถึงลูกค้า"
      emptyText="ยังไม่มีข้อความ ทักลูกค้าเพื่อแจ้งความคืบหน้าหรือสอบถามรายละเอียดได้เลย"
      quickReplies={quickReplies}
      onRead={onRead}
    />
  );
};

export default function MerchantOrderDetailScreen() {
  // open = เปิดขั้นนั้นทันที (มาจากปุ่มบนกระดานออเดอร์): rider | ship | pickup
  const { id, tab, open } = useLocalSearchParams<{ id: string; tab?: string; open?: string }>();
  const orderId = /^\d+$/.test(String(id || '')) ? Number(id) : 0;
  const { colors } = useTheme();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  // ชื่อ/ที่อยู่/เบอร์ลูกค้า → กันแคปหน้าจอ (ไรเดอร์รอบ 2)
  useSensitiveScreen('merchant-order-detail');

  const [detail, setDetail] = useState<SellerOrderDetail | null>(null);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<{ message: string; code: string } | null>(null);
  const [acting, setActing] = useState<SellerOrderAction | null>(null);
  const [activeTab, setActiveTab] = useState<'detail' | 'chat'>(tab === 'chat' ? 'chat' : 'detail');

  const [shipOpen, setShipOpen] = useState(false);
  const [providers, setProviders] = useState<ShippingProvider[]>([]);
  const [providersLoading, setProvidersLoading] = useState(false);
  const [providerId, setProviderId] = useState<number | 'other' | null>(null);
  const [providerName, setProviderName] = useState('');
  const [trackingNo, setTrackingNo] = useState('');

  const [cancelOpen, setCancelOpen] = useState(false);
  /** แผ่นขนาดของ/โบนัส: request = ตอนเรียกไรเดอร์ · boost = เพิ่มโบนัสระหว่างรอ */
  const [boostSheet, setBoostSheet] = useState<'request' | 'boost' | null>(null);

  // รับที่ร้าน: แผ่นสแกน QR ของลูกค้า (+ กรอกรหัส 6 หลักสำรอง)
  const [pickupScanOpen, setPickupScanOpen] = useState(false);
  const [pickupScanMode, setPickupScanMode] = useState<'camera' | 'code'>('camera');
  const [pickupBusy, setPickupBusy] = useState(false);
  const [pickupError, setPickupError] = useState<string | null>(null);
  const [pickupResetKey, setPickupResetKey] = useState(0);

  const mountedRef = useRef(true);
  const loadingRef = useRef(false);
  const actingRef = useRef(false);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const load = useCallback(
    async (mode: 'initial' | 'refresh' | 'silent') => {
      if (!isAuthenticated || !orderId) {
        setLoading(false);
        if (!orderId) setError({ message: 'ไม่พบคำสั่งซื้อนี้', code: 'ORDER_NOT_FOUND' });
        return;
      }
      if (mode === 'silent' && (loadingRef.current || actingRef.current)) return;
      loadingRef.current = true;
      if (mode === 'initial') setLoading(true);
      if (mode === 'refresh') setRefreshing(true);
      const res = await getSellerOrder(orderId);
      loadingRef.current = false;
      if (!mountedRef.current) return;
      if (res.success && res.data) {
        setDetail(res.data);
        setError(null);
      } else if (!res.success && (mode !== 'silent' || !detail)) {
        setError({ message: res.message, code: res.code });
      }
      setLoading(false);
      setRefreshing(false);
    },
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [isAuthenticated, orderId]
  );

  useEffect(() => {
    load('initial');
  }, [load]);

  useEffect(() => {
    if (tab === 'chat') setActiveTab('chat');
  }, [tab]);

  // เปิดแชทแล้ว = ข้อความลูกค้าถูกอ่าน → ล้างป้ายตัวเลขทันที ไม่ต้องรอรีเฟรชรอบหน้า
  const clearChatUnread = useCallback(() => {
    setDetail((prev) => (prev?.chat && prev.chat.unread > 0 ? { ...prev, chat: { ...prev.chat, unread: 0 } } : prev));
  }, []);

  const order = detail?.order;
  const rider = detail?.rider ?? null;
  const riderActive = !!rider && ACTIVE_RIDER_STATUSES.includes(rider.status);
  const isOpen = !!order && !['completed', 'cancelled', 'refunded'].includes(order.status);
  // เตรียมของตามออเดอร์/ยื่น QR ให้ไรเดอร์สแกน → จอไม่ดับ · ออเดอร์จบแล้วปล่อยตามปกติ
  useKeepScreenOn('merchant-order-detail', isOpen);

  // เรื่องที่แอดมินตรวจของออเดอร์นี้ (จ่ายแล้วเท่านั้น) — โหลดใหม่เมื่อสถานะเปลี่ยน
  const orderStatus = order?.status;
  const { caseOf, refresh: refreshCase } = useOrderCases('shop', isAuthenticated && orderId ? orderId : null);
  const caseStatusRef = useRef(orderStatus);
  useEffect(() => {
    // ครั้งแรกที่ออเดอร์โหลดเสร็จ useOrderCases โหลดให้แล้ว
    if (caseStatusRef.current && orderStatus && caseStatusRef.current !== orderStatus) refreshCase();
    caseStatusRef.current = orderStatus;
  }, [orderStatus, refreshCase]);

  // ร้านไม่กดรับ = มีเรื่องใหม่โดยสถานะออเดอร์ไม่เปลี่ยน → ฟังแจ้งเตือนระหว่างเปิดหน้านี้อยู่
  useFocusEffect(
    useCallback(() => {
      const sub = addNotificationReceivedListener((notification) => {
        const data = notification?.request?.content?.data as Record<string, unknown> | undefined;
        if (data?.type === 'shop_order_case') refreshCase();
      });
      return () => sub.remove();
    }, [refreshCase])
  );

  useFocusEffect(
    useCallback(() => {
      if (!isOpen) return undefined;
      const timer = setInterval(() => load('silent'), riderActive ? RIDER_POLL_MS : POLL_MS);
      return () => clearInterval(timer);
    }, [isOpen, riderActive, load])
  );

  // ---------- ทำรายการ ----------
  const perform = async (body: SellerOrderActionBody): Promise<boolean> => {
    if (actingRef.current) return false;
    actingRef.current = true;
    setActing(body.action);
    const res = await sellerOrderAction(orderId, body);
    actingRef.current = false;
    // ร้านจัดการออเดอร์นี้แล้ว → เสียงเตือนวนต้องเงียบทันที แม้ออกจากหน้านี้ไปแล้ว
    if (res.success) stopOrderAlarm('shop', orderId);
    if (!mountedRef.current) return false;
    setActing(null);

    if (res.success && res.data) {
      resultHaptic('success');
      setDetail(res.data);
      // ร้านเลือกไรเดอร์เอง → บอกตามจริงว่างานไปหาคนที่เลือกหรือเปล่า
      const outcome = body.action === 'request_rider' ? parsePickOutcome(res.data.pick_outcome) : null;
      Alert.alert(outcome ? pickOutcomeTitle(outcome) : 'เรียบร้อย', outcome?.message || res.message || ACTION_SUCCESS[body.action]);
      return true;
    }
    if (!res.success) {
      resultHaptic('error');
      if (res.code === 'ACTION_NOT_ALLOWED' && res.data?.rider_code) {
        // ระบบไรเดอร์ปฏิเสธ (เช่น นอกพื้นที่ / พิกัดไม่ถูกต้อง / COD เกินวงเงิน) — สถานะออเดอร์ไม่ได้เปลี่ยน
        Alert.alert('เรียกไรเดอร์ไม่สำเร็จ', res.message);
      } else if (res.code === 'ACTION_NOT_ALLOWED') {
        Alert.alert('ทำรายการนี้ไม่ได้แล้ว', `${res.message}\nสถานะออเดอร์อาจเปลี่ยนไป กำลังโหลดใหม่ให้`);
        load('silent');
      } else {
        Alert.alert('ทำรายการไม่สำเร็จ', res.message);
      }
    }
    return false;
  };

  const confirmOrder = () => perform({ action: 'confirm' });

  // ขนาดของ + โบนัส (2026-12-16): server ใหม่ส่ง rider_boost → เลือกขนาด/โบนัสในแผ่นก่อนเรียก · server เก่า = ถามยืนยันแบบเดิม
  const requestRider = () => {
    if (detail?.rider_boost) {
      setBoostSheet('request');
      return;
    }
    Alert.alert('เรียกไรเดอร์?', 'ระบบจะส่งงานให้ไรเดอร์ใกล้ร้านทันที เตรียมของให้พร้อมก่อนไรเดอร์มาถึงนะ', [
      { text: 'ยังก่อน', style: 'cancel' },
      { text: 'เรียกไรเดอร์', onPress: () => perform({ action: 'request_rider' }) },
    ]);
  };

  const submitBoost = async (choice: RiderBoostChoice) => {
    const ok = await perform({ action: boostSheet === 'boost' ? 'boost_rider' : 'request_rider', ...choice });
    if (ok && mountedRef.current) setBoostSheet(null);
  };

  const markDelivered = () => {
    Alert.alert('ยืนยันว่าส่งถึงแล้ว?', 'ใช้เมื่อลูกค้าได้รับพัสดุแล้วเท่านั้น', [
      { text: 'ยังไม่ถึง', style: 'cancel' },
      { text: 'ส่งถึงแล้ว', onPress: () => perform({ action: 'deliver' }) },
    ]);
  };

  const openShip = async () => {
    setShipOpen(true);
    setTrackingNo(detail?.tracking.tracking_number || '');
    if (providers.length > 0 || providersLoading) return;
    setProvidersLoading(true);
    const res = await getShippingProviders();
    if (!mountedRef.current) return;
    setProvidersLoading(false);
    if (res.success && Array.isArray(res.data)) setProviders(res.data);
  };

  const submitShip = async () => {
    const tracking = trackingNo.trim();
    if (tracking.length < 4) {
      Alert.alert('กรอกเลขพัสดุก่อนนะ', 'เลขพัสดุต้องยาวอย่างน้อย 4 ตัวอักษร');
      return;
    }
    if (providerId === null || (providerId === 'other' && !providerName.trim())) {
      Alert.alert('เลือกขนส่งก่อนนะ', 'เลือกบริษัทขนส่ง หรือพิมพ์ชื่อขนส่งเอง');
      return;
    }
    const ok = await perform({
      action: 'ship',
      tracking_number: tracking.slice(0, 100),
      ...(providerId === 'other' ? { provider: providerName.trim().slice(0, 100) } : { shipping_provider_id: providerId }),
    });
    if (ok && mountedRef.current) setShipOpen(false);
  };

  // ---------- รับที่ร้าน ----------
  const markPickupReady = () => {
    const toCourier = detail?.order.delivery_method === 'express';
    Alert.alert(toCourier ? 'ของพร้อมส่งแล้ว?' : 'ของพร้อมให้รับแล้ว?', toCourier ? 'ระบบจะแจ้งผู้ซื้อให้เรียกคนส่งมารับของที่ร้าน แพ็กของให้เรียบร้อยก่อนนะ' : 'ระบบจะแจ้งเตือนลูกค้าให้มารับที่ร้าน แพ็กของให้เรียบร้อยก่อนนะ', [
      { text: 'ยังก่อน', style: 'cancel' },
      { text: 'แจ้งลูกค้า', onPress: () => perform({ action: 'pickup_ready' }) },
    ]);
  };

  const openPickupScan = (mode: 'camera' | 'code') => {
    setPickupScanMode(mode);
    setPickupError(null);
    setPickupScanOpen(true);
  };

  // ปุ่ม "รับออเดอร์" บนแจ้งเตือน → ยืนยันรับให้ทันทีที่โหลดเสร็จ
  useEffect(() => {
    if (!detail || !takeNotificationAccept('shop_order', orderId)) return;
    if ((detail.allowed_actions || []).includes('confirm')) confirmOrder();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [detail]);

  // มาจากปุ่มบนกระดาน → เปิดแผ่นของขั้นนั้นครั้งเดียว · server ไม่อนุญาตแล้ว = อยู่หน้ารายละเอียดเฉยๆ
  const openedFromBoardRef = useRef(false);
  useEffect(() => {
    if (!open || !detail || openedFromBoardRef.current) return;
    openedFromBoardRef.current = true;
    const can = (action: SellerOrderAction) => (detail.allowed_actions || []).includes(action);
    if (open === 'rider' && can('request_rider')) requestRider();
    else if (open === 'ship' && can('ship')) openShip();
    else if (open === 'pickup' && can('pickup_complete')) openPickupScan('camera');
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, detail]);

  /**
   * ส่งข้อความดิบจาก QR หรือรหัส 6 หลักให้ server ตรวจ (แอปไม่ตรวจรหัสเอง)
   * ผิด = 422 (เหลือกี่ครั้ง) → แสดงในแผ่นแล้วให้ลองใหม่ · ผิดเกิน = 429 ล็อก 10 นาที → ปิดแผ่น
   */
  const submitPickupCode = async (code: string) => {
    if (actingRef.current) return;
    actingRef.current = true;
    setPickupBusy(true);
    setActing('pickup_complete');
    setPickupError(null);
    const res = await sellerOrderAction(orderId, { action: 'pickup_complete', code: code.slice(0, 200) });
    actingRef.current = false;
    if (!mountedRef.current) return;
    setPickupBusy(false);
    setActing(null);

    if (res.success && res.data) {
      resultHaptic('success');
      setDetail(res.data);
      setPickupScanOpen(false);
      Alert.alert('ส่งมอบเรียบร้อย', res.message || ACTION_SUCCESS.pickup_complete);
      return;
    }
    if (res.success) return;
    resultHaptic('error');
    if (res.status === 429) {
      setPickupScanOpen(false);
      Alert.alert('ใส่รหัสผิดหลายครั้ง', res.message || 'ล็อกการยืนยันรับของ 10 นาที ลองใหม่อีกครั้งภายหลัง');
      load('silent');
      return;
    }
    if (res.code === 'PICKUP_CODE_INVALID') {
      const left = Number(res.data?.attempts_left);
      setPickupError(
        `${res.message || 'รหัสไม่ถูกต้อง'}${Number.isFinite(left) && !/\d/.test(res.message || '') ? ` (เหลืออีก ${left} ครั้ง)` : ''}`
      );
      setPickupResetKey((k) => k + 1);
      return;
    }
    if (res.code === 'ACTION_NOT_ALLOWED') {
      setPickupScanOpen(false);
      Alert.alert('ทำรายการนี้ไม่ได้แล้ว', `${res.message}\nสถานะออเดอร์อาจเปลี่ยนไป กำลังโหลดใหม่ให้`);
      load('silent');
      return;
    }
    // เน็ตหลุด/ระบบขัดข้อง → ให้ลองส่งค่าเดิมได้อีก
    setPickupError(res.message || 'ยืนยันไม่สำเร็จ ลองใหม่อีกครั้ง');
    setPickupResetKey((k) => k + 1);
  };

  const onPickupScanned = (data: string) => {
    // QR อื่นที่ไม่ใช่ QR รับของ → ไม่ยิงไป server (กันนับเป็นครั้งที่ผิด)
    if (!looksLikePickupQr(data)) {
      setPickupError('QR นี้ไม่ใช่ QR รับของ ให้ลูกค้าเปิดหน้าคำสั่งซื้อในแอปแล้วสแกนใหม่');
      return;
    }
    submitPickupCode(data);
  };

  /** ยกเลิกออเดอร์ — ส่งไม่สำเร็จ = คืนข้อความให้แผ่นเหตุผลแสดง ของที่กรอกไว้ไม่หาย */
  const submitCancel = async (payload: DeclinePayload): Promise<string | null> => {
    if (actingRef.current) return 'กำลังทำรายการอื่นอยู่ รอสักครู่แล้วลองใหม่';
    actingRef.current = true;
    setActing('cancel');
    const res = await sellerOrderAction(orderId, { action: 'cancel', ...payload });
    actingRef.current = false;
    if (res.success) stopOrderAlarm('shop', orderId);
    if (!mountedRef.current) return null;
    setActing(null);

    if (res.success) {
      resultHaptic('success');
      if (res.data) setDetail(res.data);
      else load('silent');
      setCancelOpen(false);
      Alert.alert('เรียบร้อย', res.message || ACTION_SUCCESS.cancel);
      return null;
    }
    resultHaptic('error');
    if (res.code === 'ACTION_NOT_ALLOWED') {
      // ออเดอร์เปลี่ยนสถานะไปแล้ว กรอกเหตุผลต่อไม่มีประโยชน์
      setCancelOpen(false);
      Alert.alert('ทำรายการนี้ไม่ได้แล้ว', `${res.message}\nสถานะออเดอร์อาจเปลี่ยนไป กำลังโหลดใหม่ให้`);
      load('silent');
      return null;
    }
    return res.message;
  };

  // ---------- render ----------
  if (!isAuthenticated) {
    return (
      <Screen title="ออเดอร์" scroll={false}>
        <EmptyState art="store" title="เข้าสู่ระบบก่อนนะ" actionLabel="เข้าสู่ระบบ" onAction={() => router.push('/login')} />
      </Screen>
    );
  }

  if (loading && !detail) {
    return (
      <Screen title="ออเดอร์" scroll={false}>
        <ActivityIndicator size="large" color={colors.gold} style={styles.loader} />
      </Screen>
    );
  }

  if (!detail || !order) {
    const notFound = error?.code === 'ORDER_NOT_FOUND' || error?.code === 'NOT_FOUND';
    if (error?.code === 'STORE_PENDING') {
      return (
        <Screen title="ออเดอร์" scroll={false}>
          <EmptyState
            icon="hourglass"
            title="คำขอเปิดร้านรอตรวจสอบ"
            message={error.message}
            actionLabel="ดูสถานะคำขอ"
            onAction={() => router.push('/merchant/apply' as never)}
          />
        </Screen>
      );
    }
    return (
      <Screen title="ออเดอร์" scroll={false}>
        <EmptyState
          variant={notFound ? 'empty' : 'error'}
          icon={notFound ? 'magnifying-glass' : error?.code === 'STORE_SUSPENDED' ? 'prohibit' : undefined}
          title={notFound ? 'ไม่พบออเดอร์นี้' : undefined}
          message={notFound ? 'ออเดอร์นี้ไม่ใช่ของร้านคุณ หรือถูกลบไปแล้ว' : error?.message}
          actionLabel={notFound ? 'ดูออเดอร์ทั้งหมด' : 'ลองใหม่'}
          onAction={notFound ? () => router.replace('/merchant/orders' as never) : () => load('initial')}
        />
      </Screen>
    );
  }

  const allowed = new Set(detail.allowed_actions || []);
  // มีแต่ยกเลิก/เพิ่มค่าไรเดอร์ = ยังไม่มีอะไรให้ร้านทำ → ต้องบอกว่ากำลังรออะไร ไม่ใช่ชวนให้ยกเลิก
  const hasNext = [...allowed].some((a) => a !== 'cancel' && a !== 'boost_rider');
  // 💛 ลูกค้าล็อกไรเดอร์คนโปรด → แผ่นเรียกไรเดอร์แสดง "ลูกค้าเลือกไรเดอร์ไว้แล้ว" แทนตัวเลือก
  const customerLock = normalizeCustomerLock(detail.customer_rider_lock);
  const shipping = detail.shipping;
  const totals = detail.totals;
  const isRider = order.delivery_method === 'rider';
  const pickup = normalizeSellerPickup(detail.pickup);
  const isPickup = order.delivery_method === 'pickup' || !!pickup;
  const express = normalizeSellerExpress(detail.express);
  const pickupLockMinutes = pickupLockMinutesLeft(pickup?.code_locked_until ?? express?.code_locked_until ?? null);
  // ยอดที่ร้านได้รับจริง (server คิดให้) — แถวที่เป็น 0 ไม่แสดง · บวก = เงินเข้า, ลบ = ถูกหัก
  const payout = detail.totals.payout ?? null;
  const payoutRows = payout
    ? [
        { label: 'ค่า GP', amount: -toNumber(payout.platform_fee) },
        { label: 'ภาษีมูลค่าเพิ่ม (VAT)', amount: -toNumber(payout.vat_amount) },
        { label: 'ค่าแนะนำ', amount: -toNumber(payout.referral_amount) },
        { label: 'ค่าส่งพัสดุที่ร้านได้รับ', amount: toNumber(payout.shipping_income) },
        { label: 'ส่วนลดคูปองของร้าน', amount: -toNumber(payout.store_discount_deduction) },
        { label: 'ค่าส่งที่ร้านออกแทนลูกค้า', amount: -toNumber(payout.delivery_subsidy) },
        { label: 'คูปองค่าส่งของร้าน', amount: -toNumber(payout.store_shipping_discount) },
        { label: 'โบนัสที่ร้านเติมให้ไรเดอร์', amount: -toNumber(payout.rider_bonus) },
      ].filter((row) => row.amount !== 0)
    : [];
  const hasLatLng =
    !!shipping &&
    shipping.latitude !== null &&
    shipping.latitude !== undefined &&
    shipping.longitude !== null &&
    shipping.longitude !== undefined &&
    Number.isFinite(Number(shipping.latitude)) &&
    Number.isFinite(Number(shipping.longitude));

  const chatUnread = toNumber(detail.chat?.unread);
  const chatCanSend = detail.chat ? !!detail.chat.can_send : !['cancelled', 'refunded'].includes(order.status);
  const tabs = (
    <View style={styles.tabs}>
      <Chip label="รายละเอียด" icon="receipt" selected={activeTab === 'detail'} onPress={() => setActiveTab('detail')} />
      <Chip
        label="แชทกับลูกค้า"
        icon="chat-circle-dots"
        selected={activeTab === 'chat'}
        count={chatUnread > 0 ? chatUnread : undefined}
        onPress={() => setActiveTab('chat')}
        accessibilityLabel={chatUnread > 0 ? `แชทกับลูกค้า มีข้อความใหม่ ${chatUnread} ข้อความ` : 'แชทกับลูกค้า'}
      />
    </View>
  );

  if (activeTab === 'chat') {
    return (
      <Screen title={detail.customer?.name || 'แชทกับลูกค้า'} subtitle={order.order_number} scroll={false}>
        <View style={styles.chatTabs}>{tabs}</View>
        <SellerChatPanel orderId={order.id} canSend={chatCanSend} isRider={order.delivery_method === 'rider'} onRead={clearChatUnread} />
      </Screen>
    );
  }

  const statusTone = ORDER_STATUS_TONE[order.status] || 'neutral';
  // ข้อความรอขั้นตอนถัดไป (ไม่มีปุ่มให้กด)
  const waiting: { icon: IconName; text: string } =
    order.payment_status !== 'paid' && order.payment_method !== 'cod'
      ? { icon: 'hourglass', text: 'รอลูกค้าชำระเงิน ชำระแล้วจะยืนยันออเดอร์ได้' }
      : riderActive
        ? { icon: 'moped', text: 'ไรเดอร์กำลังดำเนินการ ติดตามสถานะได้ด้านล่าง' }
        : express
          ? { icon: 'moped', text: express.stage_text }
        : { icon: 'hourglass', text: 'รอขั้นตอนถัดไป ระบบจะอัปเดตให้อัตโนมัติ' };

  return (
    <Screen
      title="ออเดอร์"
      subtitle={order.order_number}
      refreshing={refreshing}
      onRefresh={() => {
        load('refresh');
        refreshCase();
      }}
    >
      <TourTarget id="shop.order-app.tabs">{tabs}</TourTarget>

      {/* ---------- 💬📞 แชท + โทรกับลูกค้า/ไรเดอร์ในระบบ (เฉพาะออเดอร์ส่งด้วยไรเดอร์ — server ตัดสิน) ---------- */}
      <OrderChatButton type="shop" orderId={order.id} />

      {/* ---------- หัว ---------- */}
      <TourTarget id="shop.order-app.status">
      <Card3D gradientBorder padding={spacing.lg} style={styles.block}>
        <View style={styles.rowBetween}>
          <IconTile icon="receipt" tone={statusTone} />
          <View style={styles.flex}>
            <Text style={[typography.caption, { color: colors.textMuted }]}>สถานะ</Text>
            <Text style={[typography.h2, { color: colors.textStrong }]}>{order.status_label}</Text>
          </View>
          <Pill
            label={order.payment_method === 'cod' && order.payment_status !== 'paid' ? 'เก็บเงินปลายทาง' : order.payment_status_label || order.payment_status}
            tone={order.payment_status === 'paid' ? 'success' : order.payment_method === 'cod' ? 'info' : 'warning'}
          />
        </View>
        <View style={[styles.meta, { borderTopColor: colors.divider }]}>
          <MetaLine
            icon="user"
            color={colors.text}
            variant="bodySm"
            badge={
              detail.customer?.training_badge ? (
                <TrainingBadgeSeal value={detail.customer.training_badge} role="buyer" size={15} />
              ) : undefined
            }
          >
            {detail.customer?.name || 'ลูกค้า'}
          </MetaLine>
          <MetaLine icon={isPickup ? 'storefront' : isRider || express ? 'moped' : 'package'} color={colors.textMuted}>
            {isPickup ? 'ลูกค้ารับที่ร้าน' : isRider ? 'ส่งด้วยไรเดอร์' : express ? express.name : 'ส่งพัสดุ'} · {order.payment_method_label || order.payment_method} ·{' '}
            {order.payment_status_label || order.payment_status}
          </MetaLine>
          <MetaLine icon="clock" color={colors.textFaint}>
            สั่งเมื่อ {formatThaiDateTime(order.created_at)}
          </MetaLine>
          {order.is_multi_seller && (
            <MetaLine icon="info" color={colors.info}>
              ออเดอร์นี้มีสินค้าจากหลายร้าน แสดงเฉพาะของร้านคุณ
            </MetaLine>
          )}
          {!!order.cancellation_reason && (
            <MetaLine icon="x-circle" color={colors.danger}>
              เหตุผลที่ยกเลิก: {order.cancellation_reason}
            </MetaLine>
          )}
        </View>
      </Card3D>
      </TourTarget>
      <OrderCaseLink item={caseOf(order.id)} style={styles.block} />

      {/* ---------- ข้อความใหม่จากลูกค้า ---------- */}
      {chatUnread > 0 && (
        <Card3D
          onPress={() => setActiveTab('chat')}
          padding={spacing.md}
          style={styles.block}
          accessibilityLabel={`ลูกค้าส่งข้อความมา ${chatUnread} ข้อความ แตะเพื่อตอบ`}
        >
          <View style={styles.titleRow}>
            <IconTile icon="chat-circle-dots" tone="gold" size={40} />
            <View style={styles.flex}>
              <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>ลูกค้าส่งข้อความถึงร้าน</Text>
              <Text style={[typography.caption, { color: colors.textMuted }]}>มี {chatUnread} ข้อความใหม่ แตะเพื่อตอบ</Text>
            </View>
            <Icon name="caret-right" size={18} color={colors.textFaint} />
          </View>
        </Card3D>
      )}

      {!hasNext && isOpen && (
        <TourTarget id="shop.order-app.waiting">
        <Card3D variant="flat" padding={spacing.md} style={styles.block}>
          <View style={styles.titleRow}>
            <IconTile icon={waiting.icon} tone="neutral" size={36} />
            <Text style={[typography.bodySm, styles.flex, { color: colors.textMuted }]}>{waiting.text}</Text>
          </View>
        </Card3D>
        </TourTarget>
      )}
      {/* ---------- ปุ่มดำเนินการ (ตาม allowed_actions) ---------- */}
      {allowed.size > 0 && (
        <TourTarget id="shop.order-app.actions">
        <Card3D padding={spacing.lg} style={styles.block}>
          <View style={styles.titleRow}>
            <IconTile icon="hand-tap" tone="gold" size={36} />
            <Text style={[typography.h3, styles.flex, { color: colors.textStrong }]}>{hasNext ? 'ขั้นตอนถัดไป' : 'จัดการออเดอร์'}</Text>
          </View>
          <View style={styles.actions}>
            {allowed.has('confirm') && (
              <Button3D title="ยืนยันรับออเดอร์" icon="check-circle" size="lg" fullWidth loading={acting === 'confirm'} disabled={!!acting} onPress={confirmOrder} />
            )}
            {allowed.has('request_rider') && (
              <TourTarget id="shop.order-app.call-rider">
                <Button3D title="เรียกไรเดอร์" icon="moped" variant="primary" size="lg" fullWidth loading={acting === 'request_rider'} disabled={!!acting} onPress={requestRider} />
              </TourTarget>
            )}
            {allowed.has('ship') && (
              <TourTarget id="shop.order-app.ship">
                <Button3D title="แจ้งจัดส่งพัสดุ" icon="package" size="lg" fullWidth loading={acting === 'ship'} disabled={!!acting} onPress={openShip} />
              </TourTarget>
            )}
            {allowed.has('pickup_ready') && (
              <Button3D
                title={express ? 'ของพร้อมส่ง' : 'พร้อมให้รับแล้ว'}
                icon={express ? 'package' : 'storefront'}
                size="lg"
                fullWidth
                loading={acting === 'pickup_ready'}
                disabled={!!acting}
                onPress={markPickupReady}
              />
            )}
            {allowed.has('pickup_complete') && (
              <>
                <Button3D
                  title={express ? 'คนส่งมารับ สแกน QR' : 'ลูกค้ามารับ สแกน QR'}
                  icon="scan"
                  variant="primary"
                  size="lg"
                  fullWidth
                  loading={acting === 'pickup_complete'}
                  disabled={!!acting || pickupLockMinutes > 0}
                  onPress={() => openPickupScan('camera')}
                />
                <Button3D
                  title={express ? 'กรอกรหัส 6 หลักจากคนส่ง' : 'กรอกรหัส 6 หลักจากลูกค้า'}
                  icon="key"
                  variant="ghost"
                  size="md"
                  fullWidth
                  disabled={!!acting || pickupLockMinutes > 0}
                  onPress={() => openPickupScan('code')}
                />
              </>
            )}
            {allowed.has('deliver') && (
              <Button3D title="ยืนยันส่งถึงแล้ว" icon="seal-check" variant="primary" size="md" fullWidth loading={acting === 'deliver'} disabled={!!acting} onPress={markDelivered} />
            )}
            {allowed.has('cancel') && (
              <Button3D
                title="ยกเลิกออเดอร์"
                icon={<Icon name="x-circle" size={18} color={colors.danger} />}
                variant="secondary"
                size="md"
                fullWidth
                disabled={!!acting}
                textStyle={{ color: colors.danger }}
                onPress={() => setCancelOpen(true)}
              />
            )}
          </View>
        </Card3D>
        </TourTarget>
      )}
      {/* ปุ่มเรียกไรเดอร์ถูกซ่อนเพราะตั้งค่าร้านไม่พร้อม → บอกเหตุผล + ทางไปแก้ */}
      {!!detail.rider_request_blocked_reason && isOpen && (
        <Card3D padding={spacing.md} style={styles.block}>
          <NoticeBanner tone="warning" text={detail.rider_request_blocked_reason} />
          <Button3D
            title="ไปตั้งค่าร้าน"
            icon="gear-six"
            variant="secondary"
            size="md"
            fullWidth
            style={{ marginTop: spacing.sm }}
            onPress={() => router.push('/merchant/store-settings' as never)}
          />
        </Card3D>
      )}

      {/* ---------- รับที่ร้าน ---------- */}
      {isPickup && (
        <TourTarget id="shop.order-app.pickup">
        <Card3D padding={spacing.lg} style={styles.block}>
          <View style={styles.rowBetween}>
            <IconTile icon="storefront" tone={pickup?.status === 'ready' ? 'gold' : 'navy'} />
            <Text style={[typography.h3, styles.flex, { color: colors.textStrong }]}>ลูกค้ามารับที่ร้าน</Text>
            {!!pickup && <Pill label={pickup.status_label} tone={pickup.status === 'picked_up' ? 'success' : pickup.status === 'ready' ? 'gold' : 'neutral'} />}
          </View>
          <View style={[styles.meta, { borderTopColor: colors.divider }]}>
            {pickup?.status === 'preparing' && (
              <MetaLine icon="info" color={colors.textMuted}>
                เตรียมของเสร็จแล้วกด "พร้อมให้รับแล้ว" ระบบจะแจ้งเตือนลูกค้าให้มารับ
              </MetaLine>
            )}
            {pickup?.status === 'ready' && (
              <MetaLine icon="info" color={colors.textMuted}>
                ลูกค้ามาถึงแล้ว สแกน QR ในแอปของลูกค้า หรือขอรหัส 6 หลัก เงินจะเข้ากระเป๋าร้านทันทีที่ยืนยัน
              </MetaLine>
            )}
            {!!pickup?.ready_at && (
              <MetaLine icon="clock" color={colors.textFaint}>
                แจ้งพร้อมรับเมื่อ {formatThaiDateTime(pickup.ready_at)}
              </MetaLine>
            )}
            {!!pickup?.picked_up_at && (
              <MetaLine icon="check-circle" color={colors.success}>
                ลูกค้ารับของแล้วเมื่อ {formatThaiDateTime(pickup.picked_up_at)}
              </MetaLine>
            )}
            {pickupLockMinutes > 0 && (
              <MetaLine icon="lock-key" color={colors.danger}>
                ใส่รหัสผิดหลายครั้ง ล็อกการยืนยันอีกประมาณ {pickupLockMinutes} นาที
              </MetaLine>
            )}
          </View>
        </Card3D>
        </TourTarget>
      )}

      {/* ---------- 📦 ส่งของด่วน ---------- */}
      {!!express && (
        <TourTarget id="shop.order-app.express">
        <Card3D padding={spacing.lg} style={styles.block}>
          <View style={styles.rowBetween}>
            <IconTile icon="moped" tone="gold" />
            <View style={styles.flex}>
              <Text style={[typography.caption, { color: colors.textMuted }]}>{express.name}</Text>
              <Text style={[typography.h3, { color: colors.textStrong }]}>{express.stage_text}</Text>
            </View>
          </View>
          <View style={[styles.meta, { borderTopColor: colors.divider }]}>
            {!!express.courier && (
              <MetaLine icon="user" color={colors.text}>
                คนส่ง {express.courier.name}
              </MetaLine>
            )}
            {allowed.has('pickup_complete') && (
              <MetaLine icon="lock-key" color={colors.textMuted}>
                สแกนหรือขอรหัสก่อนยื่นของทุกครั้ง ผู้ซื้อมารับเองก็ใช้รหัสเดียวกัน
              </MetaLine>
            )}
            {!['completed', 'cancelled'].includes(express.stage) && (
              <MetaLine icon="wallet" color={colors.textMuted}>
                เงินเข้ากระเป๋าร้านเมื่อผู้ซื้อได้ของแล้ว
              </MetaLine>
            )}
            {pickupLockMinutes > 0 && (
              <MetaLine icon="lock-key" color={colors.danger}>
                ใส่รหัสผิดหลายครั้ง ล็อกการยืนยันอีกประมาณ {pickupLockMinutes} นาที
              </MetaLine>
            )}
          </View>
        </Card3D>
        </TourTarget>
      )}

      {/* ---------- ไรเดอร์ ---------- */}
      {isRider && rider && (
        <TourTarget id="shop.order-app.rider">
        <Card3D padding={spacing.lg} style={styles.block}>
          <View style={styles.rowBetween}>
            <IconTile icon="moped" tone={riderActive ? 'gold' : 'navy'} />
            <Text style={[typography.h3, styles.flex, { color: colors.textStrong }]}>ไรเดอร์</Text>
            <Pill label={rider.status_label} tone={riderActive ? 'gold' : 'neutral'} />
          </View>
          {rider.status === 'pending' && (
            <View style={[styles.titleRow, styles.gapTop]}>
              <ActivityIndicator size="small" color={colors.gold} />
              <Text style={[typography.bodySm, { color: colors.textMuted }]}>กำลังหาไรเดอร์ใกล้ร้าน…</Text>
            </View>
          )}
          {/* ขนาดของ + โบนัส (2026-12-16): ยังไม่มีคนรับ → ร้านเพิ่มโบนัสได้ ระบบแจ้งไรเดอร์อีกรอบ */}
          {allowed.has('boost_rider') && !!detail.rider_boost && (
            <View style={styles.gapTop}>
              {detail.rider_boost.current_bonus > 0 && (
                <Text style={[typography.caption, { color: colors.textMuted }]}>
                  {detail.rider_boost.package_size_text} · โบนัสตอนนี้ {formatBaht(detail.rider_boost.current_bonus)}
                </Text>
              )}
              <Button3D
                title="ยังไม่มีคนรับ? เพิ่มโบนัส"
                icon="coins"
                size="md"
                variant="secondary"
                fullWidth
                loading={acting === 'boost_rider'}
                disabled={!!acting}
                onPress={() => setBoostSheet('boost')}
                style={styles.gapTopSm}
              />
            </View>
          )}
          {!!rider.rider && (
            <View style={[styles.riderRow, { backgroundColor: colors.inset }]}>
              <IconTile icon="user" size={40} />
              <View style={styles.flex}>
                <View style={styles.riderNameRow}>
                  <Text numberOfLines={1} style={[typography.bodyStrong, styles.shrink, { color: colors.textStrong }]}>
                    {rider.rider.name || 'ไรเดอร์'}
                  </Text>
                  {isVerifiedFlag(rider.rider.verified) && <VerifiedBadge size={15} />}
                  <TrainingBadgeSeal value={rider.rider.training_badge} role="rider" size={15} />
                </View>
                {!!rider.rider.vehicle_plate && (
                  <Text style={[typography.caption, { color: colors.textMuted }]}>ทะเบียน {rider.rider.vehicle_plate}</Text>
                )}
              </View>
              {!!rider.rider.phone && (
                <Button3D title="โทร" icon="phone" size="sm" variant="secondary" onPress={() => callPhone(rider.rider?.phone)} />
              )}
            </View>
          )}
          {/* ไรเดอร์ถึงร้าน/ถึงลูกค้าในกี่นาที — ตำแหน่งเก่า = server ไม่ส่ง = ไม่แสดง */}
          {riderActive && !!riderEtaText(rider, 'shop') && (
            <View style={[styles.titleRow, styles.gapTop]}>
              <Icon name="clock" size={17} color={colors.success} />
              <Text style={[typography.bodyStrong, styles.flex, { color: colors.success }]}>{riderEtaText(rider, 'shop')}</Text>
            </View>
          )}
          {isTrustedWebUrl(rider.tracking_url) && (
            <Button3D
              title="ดูตำแหน่งไรเดอร์แบบสด"
              icon="map-trifold"
              size="sm"
              variant="secondary"
              onPress={() => openHttpsLink(rider.tracking_url, 'ติดตามไรเดอร์')}
              style={styles.gapTop}
            />
          )}
        </Card3D>
        </TourTarget>
      )}

      {/* ---------- ให้ไรเดอร์สแกนรับของ (ไรเดอร์รับงานแล้ว ยังไม่ได้รับของ) ---------- */}
      {isRider && rider && (
        <RiderPickupQrCard source="shop" orderId={order.id} jobStatus={rider.status} onPickedUp={() => load('silent')} />
      )}

      {/* ---------- คะแนน + รายงาน/บล็อก ผู้ซื้อและไรเดอร์ของออเดอร์นี้ ---------- */}
      <PartyModerationPanel source="shop" sourceId={order.id} refreshKey={`${order.status}:${rider?.status ?? ''}`} style={styles.block} />

      {/* ---------- ที่อยู่ลูกค้า ---------- */}
      {shipping && (
        <TourTarget id="shop.order-app.address">
          <SectionHeader title={isPickup ? 'ข้อมูลติดต่อลูกค้า' : 'ส่งถึง'} style={styles.section} />
          <Card3D padding={spacing.lg} style={styles.block}>
            <View style={styles.addressRow}>
              <IconTile icon="map-pin" />
              <View style={styles.flex}>
                <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{shipping.name}</Text>
                <Text style={[typography.bodySm, styles.gapTopSm, { color: colors.text }]}>{shipping.full_address}</Text>
                {!!shipping.notes && (
                  <Text style={[typography.caption, styles.gapTopSm, { color: colors.textMuted }]}>หมายเหตุที่อยู่: {shipping.notes}</Text>
                )}
              </View>
            </View>
            <View style={styles.buttonRow}>
              {!!shipping.phone && (
                <Button3D title="โทรหาลูกค้า" icon="phone" size="sm" variant="secondary" onPress={() => callPhone(shipping.phone)} style={styles.flex} />
              )}
              {hasLatLng && (
                <Button3D
                  title="เปิดแผนที่"
                  icon="map-trifold"
                  size="sm"
                  variant="secondary"
                  onPress={() =>
                    openHttpsLink(
                      `https://www.google.com/maps/search/?api=1&query=${Number(shipping.latitude)},${Number(shipping.longitude)}`,
                      'เปิดแผนที่'
                    )
                  }
                  style={styles.flex}
                />
              )}
            </View>
          </Card3D>
        </TourTarget>
      )}
      {!!order.note && (
        <Card3D variant="flat" padding={spacing.md} style={styles.block}>
          <View style={styles.titleRow}>
            <IconTile icon="note-pencil" tone="gold" size={36} />
            <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>หมายเหตุจากลูกค้า: {order.note}</Text>
          </View>
        </Card3D>
      )}

      {/* ---------- สินค้า ---------- */}
      <TourTarget id="shop.order-app.items">
      <SectionHeader title="สินค้าของร้านคุณ" style={styles.section} />
      <Card3D padding={spacing.lg} style={styles.block}>
        {detail.items.map((item, i) => (
          <View key={item.id} style={[styles.itemRow, i > 0 && { borderTopColor: colors.divider, borderTopWidth: 1 }]}>
            {item.product_image ? (
              <Image source={{ uri: item.product_image }} style={[styles.thumb, { backgroundColor: colors.inset }]} contentFit="cover" />
            ) : (
              <IconTile icon="package" size={56} />
            )}
            <View style={styles.flex}>
              {/* แสดงชื่อเต็ม — ตัวเลือกสี/ขนาดต่อท้ายชื่อ ถ้าตัดบรรทัดร้านจะแพ็กผิด */}
              <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{item.product_name}</Text>
              {!!item.variant_label && (
                <View style={[styles.variant, { backgroundColor: colors.goldSoft }]}>
                  <Text style={[typography.bodyStrong, { color: colors.goldDeep }]}>ตัวเลือก: {item.variant_label}</Text>
                </View>
              )}
              <Text style={[typography.caption, { color: colors.textMuted }]}>
                {formatBaht(item.unit_price)} × {toNumber(item.quantity)}
              </Text>
              <Text style={[typography.micro, { color: colors.textMuted }]}>
                GP {toNumber(item.gp_rate)}% ({formatBaht(item.gp_amount)}) · รับสุทธิ {formatBaht(item.seller_earning)}
              </Text>
            </View>
            <PriceText amount={item.total} size="sm" tone="strong" />
          </View>
        ))}
      </Card3D>
      </TourTarget>

      {/* ---------- ยอด ---------- */}
      {/* 💰 (2026-11-13) มี payout จาก server → แสดง "ยอดที่ร้านได้รับจริง" ทีละบรรทัด (ทุกบรรทัดบวกลบกันลงตัว)
          เดิมโชว์ "รายรับสุทธิ" = ค่าสินค้าหลัง GP ซึ่งไม่หักโบนัสไรเดอร์/ค่าส่งที่ร้านออกแทน และไม่รวมค่าส่งพัสดุ */}
      <TourTarget id="shop.order-app.earning">
      <Card3D variant="inset" padding={spacing.lg} style={styles.block}>
        {payout ? (
          <>
            <View style={styles.rowBetween}>
              <Text style={[typography.body, { color: colors.text }]}>ยอดสินค้าของร้าน</Text>
              <PriceText amount={payout.items_gross} size="sm" tone="strong" />
            </View>
            {payoutRows.map((row) => (
              <View key={row.label} style={[styles.rowBetween, styles.gapTopSm]}>
                <Text style={[typography.body, styles.flex, { color: colors.text }]}>{row.label}</Text>
                <PriceText amount={row.amount} size="sm" tone={row.amount > 0 ? 'success' : 'default'} signed={row.amount > 0} />
              </View>
            ))}
            <View style={[styles.rowBetween, styles.total, { borderTopColor: colors.divider }]}>
              <Text style={[typography.h3, styles.flex, { color: colors.textStrong }]}>
                {payout.final ? 'ร้านได้รับจริง' : 'ร้านจะได้รับ (ประมาณการ)'}
              </Text>
              <PriceText amount={payout.net_payout} size="lg" tone="success" />
            </View>
            {isRider && toNumber(totals.shipping_fee) > 0 && (
              <Text style={[typography.caption, styles.gapTopSm, { color: colors.textMuted }]}>
                ค่าส่งที่ลูกค้าจ่าย {formatBaht(totals.shipping_fee, { decimals: 2 })} เป็นของไรเดอร์ ไม่นับเป็นรายได้ร้าน
              </Text>
            )}
            {!payout.final && (
              <Text style={[typography.caption, styles.gapTopSm, { color: colors.textMuted }]}>
                ยอดจริงสรุปตอนออเดอร์สำเร็จ ตามอัตราค่าธรรมเนียม ณ วันนั้น
              </Text>
            )}
          </>
        ) : (
          <>
            <View style={styles.rowBetween}>
              <Text style={[typography.body, { color: colors.text }]}>ยอดสินค้าของร้าน</Text>
              <PriceText amount={totals.items_total} size="sm" tone="strong" />
            </View>
            <View style={[styles.rowBetween, styles.gapTopSm]}>
              <Text style={[typography.body, { color: colors.text }]}>ค่า GP</Text>
              <PriceText amount={-toNumber(totals.gp_amount)} size="sm" tone="default" />
            </View>
            {totals.shipping_fee !== null && totals.shipping_fee !== undefined && (
              <View style={[styles.rowBetween, styles.gapTopSm]}>
                <Text style={[typography.caption, { color: colors.textMuted }]}>ค่าส่งที่ลูกค้าจ่าย</Text>
                <PriceText amount={totals.shipping_fee} size="xs" tone="muted" />
              </View>
            )}
            <View style={[styles.rowBetween, styles.total, { borderTopColor: colors.divider }]}>
              <Text style={[typography.h3, styles.flex, { color: colors.textStrong }]}>ค่าสินค้าส่วนของร้าน</Text>
              <PriceText amount={totals.seller_earning} size="lg" tone="success" />
            </View>
          </>
        )}
        {totals.order_total !== null && totals.order_total !== undefined && (
          <Text style={[typography.caption, styles.gapTopSm, { color: colors.textMuted }]}>
            ยอดที่ลูกค้าจ่ายทั้งออเดอร์ {formatBaht(totals.order_total, { decimals: 2 })}
          </Text>
        )}
      </Card3D>
      </TourTarget>

      {/* ---------- การจัดส่งพัสดุ ---------- */}
      {!isRider && !isPickup && (!!detail.tracking.tracking_number || detail.tracking_history.length > 0) && (
        <TourTarget id="shop.order-app.tracking">
          <SectionHeader title="การจัดส่ง" style={styles.section} />
          <Card3D padding={spacing.lg} style={styles.block}>
            {!!detail.tracking.tracking_number && (
              <View style={[styles.trackBox, { backgroundColor: colors.inset }]}>
                <IconTile icon="truck" tone="gold" size={40} />
                <View style={styles.flex}>
                  <Text style={[typography.caption, { color: colors.textMuted }]}>{detail.tracking.shipping_provider || 'เลขพัสดุ'}</Text>
                  <Text selectable style={[typography.h3, { color: colors.textStrong }]}>
                    {detail.tracking.tracking_number}
                  </Text>
                </View>
              </View>
            )}
            {detail.tracking_history.map((h, i) => (
              <View key={h.id} style={styles.historyRow}>
                {/* เส้นเวลา: จุดทอง = ล่าสุด */}
                <View style={styles.timeline}>
                  <View
                    style={[
                      styles.timelineDot,
                      { backgroundColor: i === 0 ? colors.gold : colors.card, borderColor: i === 0 ? colors.gold : colors.border },
                    ]}
                  />
                  {i < detail.tracking_history.length - 1 && <View style={[styles.timelineLine, { backgroundColor: colors.divider }]} />}
                </View>
                <View style={[styles.flex, styles.historyBody]}>
                  <Text style={[typography.bodyStrong, { color: i === 0 ? colors.textStrong : colors.text }]}>{h.title}</Text>
                  {!!h.description && <Text style={[typography.caption, { color: colors.text }]}>{h.description}</Text>}
                  <Text style={[typography.micro, { color: colors.textFaint }]}>
                    {[formatThaiDateTime(h.tracked_at), h.location].filter(Boolean).join(' · ')}
                  </Text>
                </View>
              </View>
            ))}
          </Card3D>
        </TourTarget>
      )}

      {/* ---------- แจ้งจัดส่ง ---------- */}
      <FormSheet
        visible={shipOpen}
        icon="package"
        title="แจ้งจัดส่งพัสดุ"
        description="เลือกขนส่งและกรอกเลขพัสดุ ลูกค้าจะติดตามพัสดุได้ทันที"
        submitLabel="บันทึกการจัดส่ง"
        submitDisabled={trackingNo.trim().length < 4 || providerId === null || (providerId === 'other' && !providerName.trim())}
        onSubmit={submitShip}
        busy={acting === 'ship'}
        onClose={() => setShipOpen(false)}
        cancelLabel="ปิด"
      >
        <Text style={[typography.caption, styles.gapTop, { color: colors.textMuted }]}>บริษัทขนส่ง</Text>
        {providersLoading ? (
          <ActivityIndicator color={colors.gold} style={styles.gapTopSm} />
        ) : (
          <View style={styles.chipWrap}>
            {providers.map((p) => (
              <Chip key={p.id} label={p.name} size="sm" selected={providerId === p.id} onPress={() => setProviderId(p.id)} />
            ))}
            <Chip label="อื่นๆ" size="sm" selected={providerId === 'other'} onPress={() => setProviderId('other')} />
          </View>
        )}
        {providerId === 'other' && (
          <Field label="ชื่อขนส่ง" value={providerName} onChangeText={setProviderName} maxLength={100} placeholder="เช่น ส่งเอง, ไปรษณีย์ไทย" />
        )}
        <Field
          label="เลขพัสดุ"
          required
          value={trackingNo}
          onChangeText={(v) => setTrackingNo(v.replace(/\s/g, '').toUpperCase())}
          autoCapitalize="characters"
          autoCorrect={false}
          maxLength={100}
          placeholder="เช่น TH0123456789"
        />
      </FormSheet>

      {/* ---------- ยกเลิก ---------- */}
      <RiderBoostSheet
        visible={boostSheet !== null}
        mode={boostSheet === 'boost' ? 'boost' : 'request'}
        options={detail.rider_boost}
        orderId={order.id}
        customerLock={customerLock}
        busy={acting === 'request_rider' || acting === 'boost_rider'}
        onSubmit={submitBoost}
        onClose={() => setBoostSheet(null)}
      />

      <DeclineReasonSheet
        visible={cancelOpen}
        targetKey={order.id}
        title="ยกเลิกออเดอร์"
        description={
          order.payment_status === 'paid'
            ? 'ลูกค้าจ่ายเงินแล้ว ระบบจะคืนเงินเข้ากระเป๋าของลูกค้าอัตโนมัติ'
            : 'ลูกค้าจะได้รับแจ้งเตือนพร้อมเหตุผลที่คุณเลือก'
        }
        submitLabel="ยืนยันยกเลิกออเดอร์"
        isPaid={order.payment_status === 'paid'}
        onSubmit={submitCancel}
        onClose={() => setCancelOpen(false)}
      />

      {/* รับที่ร้าน: สแกน QR ของลูกค้า (ตัวสแกนเดียวกับที่ใช้ส่งมอบกับไรเดอร์) + กรอกรหัส 6 หลักสำรอง */}
      <QrScannerSheet
        visible={pickupScanOpen}
        title={express ? 'สแกน QR รับของ' : 'สแกน QR รับของของลูกค้า'}
        onClose={() => {
          if (!pickupBusy) setPickupScanOpen(false);
        }}
        onScanned={onPickupScanned}
        initialMode={pickupScanMode}
        busy={pickupBusy}
        hint={pickupError || (express ? 'ให้คนส่งเปิดหน้างาน แล้ววาง QR ให้อยู่ในกรอบ' : 'ให้ลูกค้าเปิดหน้าคำสั่งซื้อในแอป แล้ววาง QR ให้อยู่ในกรอบ')}
        codeError={pickupError}
        scanResetKey={pickupResetKey}
        codeFallback={{
          length: 6,
          onSubmit: submitPickupCode,
          label: `สแกนไม่ได้? กรอกรหัส 6 หลักจาก${express ? 'คนส่ง' : 'ลูกค้า'}`,
          hint: express ? 'ขอให้คนส่งอ่านรหัส 6 หลักใต้ QR ในหน้างาน' : 'ขอให้ลูกค้าอ่านรหัส 6 หลักใต้ QR ในหน้าคำสั่งซื้อ',
        }}
      />
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  tabs: {
    flexDirection: 'row',
    gap: spacing.sm,
    marginBottom: spacing.lg,
  },
  chatTabs: {
    paddingHorizontal: spacing.screen,
  },
  loader: {
    marginTop: spacing.xxxl,
  },
  block: {
    marginBottom: spacing.md,
  },
  section: {
    marginTop: spacing.sm,
  },
  rowBetween: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: spacing.sm,
  },
  meta: {
    borderTopWidth: 1,
    marginTop: spacing.md,
    paddingTop: spacing.md,
    gap: spacing.xs,
  },
  metaLine: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
  },
  metaBadgeRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
  },
  metaIcon: {
    marginTop: 2,
  },
  titleRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  actions: {
    gap: spacing.sm,
    marginTop: spacing.lg,
  },
  gapTop: {
    marginTop: spacing.md,
  },
  gapTopSm: {
    marginTop: spacing.xs,
  },
  variant: {
    alignSelf: 'flex-start',
    borderRadius: radii.sm,
    paddingHorizontal: spacing.sm,
    paddingVertical: 2,
    marginVertical: 2,
  },
  riderRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    marginTop: spacing.md,
    borderRadius: radii.lg,
    padding: spacing.sm,
    paddingRight: spacing.md,
  },
  riderNameRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
  },
  shrink: {
    flexShrink: 1,
  },
  addressRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.md,
  },
  buttonRow: {
    flexDirection: 'row',
    gap: spacing.sm,
    marginTop: spacing.lg,
  },
  itemRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    paddingVertical: spacing.md,
  },
  thumb: {
    width: 56,
    height: 56,
    borderRadius: 15,
  },
  total: {
    borderTopWidth: 1,
    marginTop: spacing.md,
    paddingTop: spacing.md,
  },
  trackBox: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    borderRadius: radii.md,
    padding: spacing.md,
    marginBottom: spacing.md,
  },
  historyRow: {
    flexDirection: 'row',
    gap: spacing.md,
  },
  timeline: {
    width: 14,
    alignItems: 'center',
    paddingTop: 5,
  },
  timelineDot: {
    width: 12,
    height: 12,
    borderRadius: 6,
    borderWidth: 2,
  },
  timelineLine: {
    flex: 1,
    width: 2,
    marginTop: 3,
    borderRadius: 1,
  },
  historyBody: {
    paddingBottom: spacing.md,
    gap: spacing.xxs,
  },
  chipWrap: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
    marginTop: spacing.sm,
  },
});
