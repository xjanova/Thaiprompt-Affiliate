/**
 * รายละเอียดงานไรเดอร์ — ขั้นตอนส่งของตั้งแต่รับงานจนส่งสำเร็จ
 *
 * - ปุ่มที่แสดง = job.allowed_actions จาก server เท่านั้น (RIDER-APP-03/04: ไม่ค้างที่ accepted/delivered)
 * - ส่งสำเร็จ = ถ่ายรูป (บังคับ) + ยืนยันเก็บเงินสดเมื่อมี COD → POST /deliver (RIDER-APP-09)
 * - ส่งไม่สำเร็จ = เลือกเหตุผล (+ รายละเอียดเมื่อเลือก "อื่นๆ") · คืนงาน = ก่อนรับของเท่านั้น
 * - ติดตามตำแหน่ง: เริ่มเมื่อรับงาน หยุดเมื่อจบ/ยกเลิก/คืนงาน — ไม่ผูกกับการเปิดปิดหน้านี้ (RIDER-APP-12)
 * - ตำแหน่งสดของลูกค้าแสดงเฉพาะเมื่อลูกค้าแชร์มา
 * - ส่งสำเร็จ → ฉลอง "รับทรัพย์!" พร้อมยอดที่ได้จริงจาก server
 * - ไรเดอร์รอบ 2: งานที่ job.handover.required = ส่งมอบด้วยการสแกน QR ใส่กัน / ทางสำรองรูป 2 รอบ
 *   (components/rider/RiderHandoverPanel) แทนปุ่ม "ส่งสำเร็จ" · งานเก่า (required = false) ใช้ขั้นตอนเดิมทุกอย่าง
 *   ยอด "คุณได้รับ" = rider_total (ค่าส่ง + โบนัสร้าน) · หน้านี้กันแคปหน้าจอ (useSensitiveScreen)
 * - สแกนรับของที่ร้าน (2026-12-17): server ส่ง pickup_scan แทน picked_up → ปุ่ม "สแกน QR ที่ร้าน"
 *   (components/rider/RiderPickupScanSheet — กล้อง + รหัส 6 หลักของร้าน + พิกัดสด) แทนปุ่ม "รับของแล้ว"
 *
 * หน้าตา: การ์ดฮีโร่น้ำเงินลายกนก (ค่าส่งทอง + ตัวเลขระยะทาง + แถบขั้นตอน 5 ขั้น)
 *         → การ์ดเส้นทางจุดรับ/จุดส่ง (จุดหมายตอนนี้เด่น) → รายละเอียด → แถบปุ่มทองท้ายจอ
 * - ทำงานมือเดียว (2026-12-25): ปุ่มหลักอยู่ล่างจอทุกขั้น (components/rider/jobBar) · ปุ่มสถานะ + นำทางเป็นปุ่มเดียว
 *   รับงานแล้วแผนที่ไปร้านเปิดเอง · รับของแล้วกดครั้งเดียว = เริ่มไปส่ง + แผนที่ไปหาลูกค้า · จอไม่ดับระหว่างมีงาน
 *   งานที่เปิดมาไม่ว่างแล้ว → เสนองานที่ใกล้ที่สุดให้กดรับแทน (NearestJobOffer)
 *
 * params: id (ไม่ส่ง = งานปัจจุบัน), accepted=1 (เพิ่งรับงานจากหน้ารายการ → เปิดแผนที่ไปร้านให้ครั้งเดียว)
 */

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Alert, AppState, Platform, Pressable, RefreshControl, StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { router, useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useTheme, spacing, radii, typography, shadowStyle, withAlpha } from '@/theme';
import {
  Button3D,
  Card3D,
  Chip,
  EmptyState,
  Icon,
  Pill,
  PriceText,
  Screen,
  formatBaht,
  resultHaptic,
  type IconName,
} from '@/components/ui';
import { TourScrollView, TourTarget } from '@/components/eve/tour/EveTour';
import { num } from '@/services/api/client';
import {
  deliverRiderJob,
  failRiderJob,
  getCurrentJob,
  getRiderJob,
  releaseRiderJob,
  updateRiderJobStatus,
  type RiderFailReason,
  type RiderJobAction,
  type RiderJobDetail,
  type RiderJobPoint,
} from '@/services/api/riderApi';
import { addNotificationReceivedListener } from '@/services/notifications';
import {
  FRESH_FIX_MAX_AGE_MS,
  getCurrentCoords,
  getJobTrackingState,
  isLocationServiceEnabled,
  startJobTracking,
  stopJobTrackingFor,
  subscribeLocationIgnored,
  type TrackingMode,
} from '@/services/location';
import { showPreciseLocationHelp, useRiderPermissionFlow } from '@/components/rider/useRiderPermissionFlow';
import { useAcceptJob } from '@/components/rider/useAcceptJob';
import { takeNotificationAccept } from '@/components/alerts/notificationActions';
import { RiderSheet } from '@/components/rider/RiderSheet';
import { JobCompleteCelebration } from '@/components/rider/JobCompleteCelebration';
import { RiderHandoverPanel, type HandoverBusyKind } from '@/components/rider/RiderHandoverPanel';
import { RiderTripCostCard } from '@/components/rider/RiderTripCostCard';
import { RiderErrandCard } from '@/components/rider/RiderErrandCard';
import { RiderPickupScanSheet } from '@/components/rider/RiderPickupScanSheet';
import { NearestJobOffer } from '@/components/rider/NearestJobOffer';
import { jobBarActions, jobDestination, type JobBarAction } from '@/components/rider/jobBar';
import { CargoWeightPills, JobCargoList, hasCargo, hasCargoItems } from '@/components/rider/JobCargoList';
import { PartyModerationPanel } from '@/components/moderation/PartyModerationPanel';
import { clearHandoverCache } from '@/components/rider/handoverCache';
import { useSensitiveScreen } from '@/hooks/useSensitiveScreen';
import { useKeepScreenOn } from '@/hooks/useKeepScreenOn';
import { takePhoto } from '@/components/rider/photo';
import {
  FAIL_REASONS,
  JOB_STATUS_LABEL,
  JOB_STATUS_TONE,
  JOB_STEPS,
  RELEASE_REASONS,
  callPhone,
  failedHalfFeeOf,
  formatAgo,
  formatKm,
  formatMinutes,
  formatThaiDateTime,
  formatTime,
  isActiveJobStatus,
  isFinishedJobStatus,
  openNavigation,
  riderTotalOf,
  shopBonusOf,
  carryFeeOf,
  stepIndexForStatus,
  type NavigationPoint,
} from '@/components/rider/riderHelpers';
import {
  ActionIcon,
  DottedLine,
  FocusInput,
  IconTile,
  NavyCard,
  NoticeCard,
  StopDot,
  TextAction,
} from '@/components/rider/RiderVisuals';
import { OrderChatButton } from '@/components/order-chat/OrderChatButton';
import { QuickMessages, type QuickMessage } from '@/components/order-chat/QuickMessages';
import { applyQueuedStatus, isQueuedStatusStale, type QueueableRiderStatus } from '@/components/rider/queuedStatus';
import { shopPrepText } from '@/components/rider/shopPrepText';
import { dropQueued, enqueueAction, getQueuedActions, useActionQueue } from '@/services/actionQueue';
import { useAuthStore } from '@/stores/authStore';
import { lastClockOffset } from '@/utils/serverClock';

const POLL_MS = 20_000;

/** รอ sheet ปิดสนิทก่อนแสดง Alert/หน้าฉลอง */
const SHEET_SETTLE_MS = 450;

const wait = (ms: number) => new Promise<void>((resolve) => setTimeout(resolve, ms));

type SheetKind = 'pickup' | 'deliver' | 'fail' | 'release';

/** ช่วงเดินทาง = ขั้นที่บันทึกสถานะแล้วเปิดแผนที่ในปุ่มเดียว */
type Leg = 'picking_up' | 'delivering';

/**
 * รอผลบันทึกสถานะก่อนเปิดแผนที่ไม่เกินเท่านี้
 * รอสั้นๆ เพื่อไม่พาไปงานที่เพิ่งถูกยกเลิก · เน็ตช้ากว่านี้ = เปิดแผนที่ก่อน ไม่ให้ไรเดอร์ยืนรอ
 */
const LEG_STATUS_WAIT_MS = 2500;

/** ข้อความสำเร็จรูปตามช่วงของงาน (ทุกคนในออเดอร์เห็น จึงต้องบอกให้ชัดว่าถึงไหน) */
const QUICK_TO_SHOP: readonly QuickMessage[] = [
  { label: 'ถึงร้านแล้ว', body: 'ถึงร้านแล้วนะครับ/ค่ะ รอรับของอยู่' },
  { label: 'อีก 5 นาทีถึงร้าน', body: 'อีก 5 นาทีถึงร้านนะครับ/ค่ะ' },
];
const QUICK_TO_CUSTOMER: readonly QuickMessage[] = [
  { label: 'ถึงแล้ว', body: 'ถึงแล้วนะครับ/ค่ะ' },
  { label: 'อีก 5 นาทีถึง', body: 'อีก 5 นาทีถึงนะครับ/ค่ะ' },
];

/** งานไม่ใช่ของเรา/เปลี่ยนสถานะไปแล้ว → ห้ามพาไปต่อ */
const JOB_CHANGED_CODES = ['INVALID_TRANSITION', 'JOB_NOT_FOUND', 'NOT_YOUR_JOB', 'HANDOVER_REQUIRED', 'PICKUP_SCAN_REQUIRED'];
const isJobChanged = (code: string): boolean => JOB_CHANGED_CODES.includes(code) || code.startsWith('HANDOVER_');

/** หน้าตาปุ่มของแต่ละขั้น — การกระทำหลักทุกขั้นเป็นปุ่มทอง (primary) ตามระบบดีไซน์ */
const ACTION_LOOK: Record<JobBarAction, { title: string; icon: IconName; variant: 'primary' | 'success' | 'danger' | 'ghost' }> = {
  accept: { title: 'รับงานนี้', icon: 'hand-tap', variant: 'primary' },
  picking_up: { title: 'นำทางไปร้าน', icon: 'navigation-arrow', variant: 'primary' },
  picked_up: { title: 'รับของแล้ว', icon: 'package', variant: 'primary' },
  delivering: { title: 'นำทางไปหาลูกค้า', icon: 'navigation-arrow', variant: 'primary' },
  deliver: { title: 'ส่งสำเร็จ', icon: 'check-circle', variant: 'primary' },
  fail: { title: 'ส่งไม่สำเร็จ', icon: 'warning', variant: 'ghost' },
  release: { title: 'คืนงาน', icon: 'arrow-counter-clockwise', variant: 'ghost' },
  // ขั้นส่งมอบ (ไรเดอร์รอบ 2) — สแกนอยู่แถบท้ายจอ · ถ่ายรูป 2 รอบอยู่ในแผงส่งมอบ (อยู่ในตารางนี้ให้ชนิดข้อมูลครบ)
  handover_scan: { title: 'สแกน QR ของลูกค้า', icon: 'scan', variant: 'primary' },
  arrival_photo: { title: 'ถ่ายรูปรอบ 1', icon: 'camera', variant: 'primary' },
  waited_photo: { title: 'ถ่ายรูปรอบ 2', icon: 'camera', variant: 'primary' },
  // สแกนรับของที่ร้าน (แทน "รับของแล้ว" เมื่อ server บังคับสแกน)
  pickup_scan: { title: 'สแกน QR ที่ร้าน', icon: 'scan', variant: 'primary' },
  // เปิดแผนที่อีกครั้งระหว่างทาง (ไม่เปลี่ยนสถานะงาน)
  navigate_pickup: { title: 'นำทางไปร้าน', icon: 'navigation-arrow', variant: 'ghost' },
  navigate_dropoff: { title: 'นำทางไปหาลูกค้า', icon: 'navigation-arrow', variant: 'ghost' },
};

const STEP_HINT: Record<string, string> = {
  pending: 'กดรับแล้วแผนที่ไปร้านเปิดให้ทันที เห็นที่อยู่เต็มและเบอร์ติดต่อหลังรับงาน',
  accepted: 'กด "นำทางไปร้าน" ระบบแจ้งร้านและลูกค้าให้ด้วยว่าคุณกำลังไป',
  picking_up: 'ถึงร้านแล้วตรวจของให้ครบ จากนั้นกด "รับของแล้ว"',
  picked_up: 'ได้ของแล้ว กด "นำทางไปหาลูกค้า" ลูกค้าจะรู้ทันทีว่าคุณกำลังไป',
  delivering: 'ถึงลูกค้าแล้ว ส่งของ ถ่ายรูป แล้วกด "ส่งสำเร็จ"',
};

/** คำแนะนำงานฝากซื้อ — ตามขั้นของการแจ้งราคา ไม่ใช่ขั้นของงานส่ง */
const STEP_HINT_ERRAND: Record<string, string> = {
  accepted: 'ไปที่ร้าน ดูราคา แล้วแจ้งราคาในการ์ด "ฝากซื้อ" ก่อนซื้อ',
  priced: 'รอลูกค้ายืนยันราคา อย่าเพิ่งซื้อ',
  buying: 'ลูกค้ายืนยันแล้ว ซื้อของแล้วกด "รับของแล้ว" พร้อมถ่ายรูปใบเสร็จ',
};

/** คำแนะนำเมื่อต้องสแกนรับของที่ร้าน (แทนข้อความ "กดรับของแล้ว") */
const STEP_HINT_SCAN: Record<string, string> = {
  accepted: 'กด "นำทางไปร้าน" ถึงร้านแล้วกด "สแกน QR ที่ร้าน" ที่มือถือของร้าน',
  picking_up: 'ถึงร้านแล้วตรวจของให้ครบ จากนั้นกด "สแกน QR ที่ร้าน" (หรือขอรหัส 6 หลักจากร้าน)',
};

/** คำแนะนำตอนถึงลูกค้าของงานที่ส่งมอบด้วย QR (แทนข้อความ "กดส่งสำเร็จ") */
const STEP_HINT_HANDOVER = 'ถึงลูกค้าแล้ว กด "สแกน QR ของลูกค้า" (กล้องใช้ไม่ได้ กรอกรหัส 6 หลักด้านบนแทน)';

// =====================================================
// ชิ้นส่วนย่อย
// =====================================================

const STEP_CIRCLE = 34;

/** แถบขั้นตอน 5 ขั้นบนการ์ดน้ำเงิน (เสร็จ = ทอง · ตอนนี้ = วงทองเรือง · ยังไม่ถึง = กระจก) */
const StepProgress: React.FC<{ job: RiderJobDetail }> = ({ job }) => {
  const { colors, gradients } = useTheme();
  const current = stepIndexForStatus(job.status);
  const failedOrCancelled = job.status === 'failed' || job.status === 'cancelled';
  const times: Record<string, string | null | undefined> = {
    accepted: job.timeline?.accepted_at ?? job.accepted_at,
    picked_up: job.timeline?.picked_up_at,
    completed: job.timeline?.completed_at ?? job.timeline?.delivered_at ?? job.completed_at,
  };
  const showCounter = !failedOrCancelled && current >= 0;

  return (
    <View style={[styles.progress, { borderTopColor: colors.headerGlassBorder }]}>
      <View style={styles.progressHead}>
        <Text style={[typography.overline, { color: colors.onHeaderMuted }]}>ความคืบหน้า</Text>
        {showCounter && (
          <Text style={[typography.caption, { color: colors.goldLight }]}>
            ขั้นที่ {Math.min(current + 1, JOB_STEPS.length)}/{JOB_STEPS.length}
          </Text>
        )}
      </View>
      <View style={styles.stepsRow}>
        {JOB_STEPS.map((step, index) => {
          const done = !failedOrCancelled && index < current;
          const active = !failedOrCancelled && index === current;
          const isLast = index === JOB_STEPS.length - 1;
          const complete = active && isLast;
          const reached = done || active;
          const nextReached = !failedOrCancelled && index + 1 <= current;
          const time = times[step.key];
          const stateText = done || complete ? 'เสร็จแล้ว' : active ? 'ขั้นตอนตอนนี้' : 'ยังไม่ถึง';
          return (
            <View
              key={step.key}
              style={styles.stepCol}
              accessible
              accessibilityLabel={`${step.label} ${stateText}${time && reached ? ` เวลา ${formatTime(time)}` : ''}`}
            >
              <View style={styles.stepTrack}>
                <View style={styles.stepLines} pointerEvents="none">
                  <View
                    style={[
                      styles.flex,
                      { backgroundColor: index === 0 ? 'transparent' : reached ? colors.gold : colors.headerGlassBorder },
                    ]}
                  />
                  <View
                    style={[
                      styles.flex,
                      { backgroundColor: isLast ? 'transparent' : nextReached ? colors.gold : colors.headerGlassBorder },
                    ]}
                  />
                </View>
                {complete ? (
                  <LinearGradient colors={gradients.success} style={styles.stepCircle}>
                    <Icon name={step.icon} size={17} color={colors.textOnAccent} weight="fill" />
                  </LinearGradient>
                ) : done ? (
                  <LinearGradient colors={gradients.primary} style={styles.stepCircle}>
                    <Icon name="check" size={16} color={colors.textOnGold} weight="bold" />
                  </LinearGradient>
                ) : active ? (
                  <View
                    style={[
                      styles.stepCircle,
                      styles.stepCircleActive,
                      {
                        borderColor: colors.goldLight,
                        backgroundColor: colors.navyDeep,
                        boxShadow: `0px 0px 16px 2px ${withAlpha(colors.gold, 0.55)}`,
                      },
                    ]}
                  >
                    <Icon name={step.icon} size={17} color={colors.goldLight} weight="fill" />
                  </View>
                ) : (
                  <View
                    style={[
                      styles.stepCircle,
                      styles.stepCircleIdle,
                      { backgroundColor: colors.navyDeep, borderColor: colors.headerGlassBorder },
                    ]}
                  >
                    <Icon name={step.icon} size={16} color={colors.onHeaderMuted} />
                  </View>
                )}
              </View>
              <Text
                numberOfLines={2}
                style={[
                  typography.micro,
                  styles.stepLabel,
                  { color: active ? colors.goldLight : done ? colors.onHeader : colors.onHeaderMuted },
                ]}
              >
                {step.label}
              </Text>
              {!!time && reached && (
                <Text style={[typography.micro, styles.stepTime, { color: colors.onHeaderMuted }]}>{formatTime(time)}</Text>
              )}
            </View>
          );
        })}
      </View>
    </View>
  );
};

/**
 * จุดรับ/จุดส่งในการ์ดเส้นทาง
 * current = จุดหมายตอนนี้ → จุดมีวงแสง + ป้าย (ปุ่มนำทางใหญ่อยู่แถบท้ายจอ ในการ์ดเป็นปุ่มไอคอนทั้งสองจุด)
 */
const StopBlock: React.FC<{
  kind: 'pickup' | 'dropoff';
  point: RiderJobPoint;
  canContact: boolean;
  current: boolean;
  /** เปิดนำทาง (หน้าจอเลือกโหมดตามพาหนะ + เตือน iOS ก่อนสลับแอป) */
  onNavigate: (point: NavigationPoint) => unknown;
  isLast?: boolean;
}> = ({ kind, point, canContact, current, onNavigate, isLast = false }) => {
  const { colors } = useTheme();
  const isPickup = kind === 'pickup';
  const title = isPickup ? 'จุดรับของ' : 'จุดส่งของ';
  const name = point?.name || (isPickup ? 'ร้านค้า' : point?.area || 'ลูกค้า');
  const address = point?.address || (!isPickup ? point?.area : null);
  const showPhone = canContact && !!point?.phone;

  return (
    <View style={styles.stop}>
      <View style={styles.stopRail}>
        <StopDot kind={kind} size={13} halo={current} />
        {!isLast && <DottedLine style={styles.stopLine} />}
      </View>
      <View style={[styles.flex, !isLast && styles.stopBodyGap]}>
        <View style={styles.stopHead}>
          <View style={styles.flex}>
            <View style={styles.stopLabelRow}>
              <Text style={[typography.overline, { color: colors.textMuted }]}>{title}</Text>
              {current && <Pill label="จุดหมายตอนนี้" tone="gold" icon="target" />}
            </View>
            <Text style={[typography.h3, { color: colors.textStrong }]} numberOfLines={2}>
              {name}
            </Text>
          </View>
          <View style={styles.stopActions}>
            {showPhone && (
              <ActionIcon
                icon="phone"
                label={`โทรหา${isPickup ? 'ร้าน' : 'ลูกค้า'}`}
                onPress={() => callPhone(point.phone)}
              />
            )}
            <ActionIcon icon="navigation-arrow" label={`นำทางไป${title}`} onPress={() => onNavigate(point)} />
          </View>
        </View>

        {/* ชื่อกับที่อยู่เป็นค่าเดียวกัน (จุดส่งโดยประมาณ = ชื่อย่าน) → แสดงครั้งเดียว */}
        {!!address && address !== name && (
          <Text style={[typography.bodySm, styles.stopText, { color: colors.text }]}>{address}</Text>
        )}
        {point?.is_approximate && (
          <View style={styles.inlineRow}>
            <Icon name="map-pin" size={14} color={colors.textMuted} />
            <Text style={[typography.caption, styles.flex, { color: colors.textMuted }]}>
              แสดงพื้นที่โดยประมาณ — ที่อยู่เต็มและเบอร์โทรจะแสดงหลังรับงาน
            </Text>
          </View>
        )}
        {!!point?.notes && (
          <View style={[styles.noteBox, { backgroundColor: colors.warningSoft }]}>
            <Icon name="note-pencil" size={16} color={colors.warning} />
            <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>{point.notes}</Text>
          </View>
        )}
      </View>
    </View>
  );
};

const PhotoSlot: React.FC<{
  uri: string | null;
  label: string;
  required?: boolean;
  onTake: () => unknown;
  onClear?: () => void;
}> = ({ uri, label, required, onTake, onClear }) => {
  const { colors } = useTheme();
  if (uri) {
    return (
      <View style={styles.photoWrap}>
        <View style={[styles.photoFrame, { backgroundColor: colors.inset }]}>
          <Image source={{ uri }} style={styles.photo} contentFit="cover" />
          <View style={[styles.photoBadge, { backgroundColor: colors.success, borderColor: colors.card }]}>
            <Icon name="check" size={14} color={colors.textOnAccent} weight="bold" />
          </View>
        </View>
        <View style={styles.photoActions}>
          <Button3D title="ถ่ายใหม่" icon="camera" size="sm" variant="secondary" onPress={onTake} style={styles.flex} />
          {!!onClear && !required && <Button3D title="ไม่ใช้รูป" size="sm" variant="ghost" onPress={onClear} />}
        </View>
      </View>
    );
  }
  return (
    <Pressable
      onPress={() => onTake()}
      accessibilityRole="button"
      accessibilityLabel={label}
      style={({ pressed }) => [
        styles.photoEmpty,
        {
          borderColor: required ? colors.gold : colors.border,
          backgroundColor: colors.inset,
          opacity: pressed ? 0.8 : 1,
        },
      ]}
    >
      <IconTile icon="camera" tone={required ? 'gold' : 'navy'} size={52} />
      <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{label}</Text>
      <Pill label={required ? 'จำเป็น' : 'ไม่บังคับ'} tone={required ? 'gold' : 'neutral'} style={{ alignSelf: 'center' }} />
    </Pressable>
  );
};

/** หัวการ์ดรายละเอียด: ช่องไอคอน + ชื่อการ์ด */
const CardHead: React.FC<{ icon: IconName; title: string; tone?: 'navy' | 'gold' }> = ({ icon, title, tone = 'navy' }) => {
  const { colors } = useTheme();
  return (
    <View style={styles.cardHead}>
      <IconTile icon={icon} tone={tone} size={36} />
      <Text style={[typography.h3, { color: colors.textStrong }]}>{title}</Text>
    </View>
  );
};

// =====================================================
// หน้าจอ
// =====================================================

export default function RiderJobDetailScreen() {
  const { colors, gradients } = useTheme();
  const insets = useSafeAreaInsets();
  // ที่อยู่/เบอร์ลูกค้า + QR ส่งมอบ → กันแคปหน้าจอ/อัดหน้าจอ
  useSensitiveScreen('rider-job-detail');
  const params = useLocalSearchParams<{ id?: string; accepted?: string; moved?: string }>();
  const paramId = useMemo(() => {
    const n = Number(params.id);
    return Number.isInteger(n) && n > 0 ? n : null;
  }, [params.id]);

  const [jobId, setJobId] = useState<number | null>(paramId);
  /** งานล่าสุดจาก server */
  const [serverJob, setJob] = useState<RiderJobDetail | null>(null);
  /** ปุ่มสถานะที่กดตอนเน็ตหลุด รอส่ง */
  const actionQueue = useActionQueue();
  const queuedSteps = useMemo(
    () => (serverJob ? actionQueue.filter((i) => i.kind === 'rider_status' && i.targetId === serverJob.id) : []),
    [actionQueue, serverJob]
  );
  /** งานตามที่ไรเดอร์เห็น — กดไปแล้วถึงไหน หน้านี้ไปถึงนั่น แม้ server ยังไม่รู้ */
  const job = useMemo(() => (serverJob ? applyQueuedStatus(serverJob, queuedSteps) : null), [serverJob, queuedSteps]);
  const [noJob, setNoJob] = useState(false);
  const [initialLoading, setInitialLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<{ code: string; message: string } | null>(null);
  const [trackingMode, setTrackingMode] = useState<TrackingMode | 'none' | null>(null);
  const [gpsOff, setGpsOff] = useState(false);
  /** server ไม่ใช้ตำแหน่งที่เครื่องนี้ส่ง (คลาดเกิน 1 กม.) — หายเองเมื่อส่งครั้งถัดไปที่ใช้ได้ */
  const [locationIgnored, setLocationIgnored] = useState(false);
  /** ร้านเคลื่อนที่ย้ายจุดรับของก่อนไรเดอร์ไปรับ (push rider_job_update event pickup_moved) */
  const [pickupMoved, setPickupMoved] = useState(params.moved === '1');

  const [sheet, setSheet] = useState<SheetKind | null>(null);
  const [sheetBusy, setSheetBusy] = useState(false);
  const [photoUri, setPhotoUri] = useState<string | null>(null);
  const [codConfirmed, setCodConfirmed] = useState(false);
  const [note, setNote] = useState('');
  const [failReason, setFailReason] = useState<RiderFailReason | null>(null);
  const [releaseReason, setReleaseReason] = useState<string | null>(null);
  /** แผ่นสแกน QR ที่ร้าน (รับของ) */
  const [pickupScanOpen, setPickupScanOpen] = useState(false);
  /** กำลังบันทึกสถานะก่อนเปิดแผนที่ (ปุ่มหมุนโหลด) */
  const [legBusy, setLegBusy] = useState<Leg | null>(null);
  /** แผงส่งมอบกำลังส่งอะไรอยู่ (สแกน/กรอกรหัส/ส่งรูป) — ปุ่มสแกนท้ายจอต้องหมุน/ล็อกตาม */
  const [handoverBusy, setHandoverBusy] = useState<HandoverBusyKind>(null);
  /** งานที่รู้แล้วว่ามีคนรับไป/ถูกยกเลิก — ไม่เสนอซ้ำในการ์ดงานใกล้ที่สุด */
  const [goneIds, setGoneIds] = useState<readonly number[]>([]);
  const [celebration, setCelebration] = useState<{
    amount: number;
    walletBalance: number | null;
    settled: boolean;
    message: string;
    jobNumber: string;
  } | null>(null);

  const mountedRef = useRef(true);
  const requestIdRef = useRef(0);
  const actionBusyRef = useRef(false);
  const jobIdRef = useRef<number | null>(paramId);
  jobIdRef.current = jobId;
  const bgOfferedRef = useRef(false);
  /** สั่งเปิดกล้องสแกนลูกค้าในแผงส่งมอบจากปุ่มท้ายจอ */
  const openHandoverScanRef = useRef<(() => void) | null>(null);
  /** เปิดแผนที่ไปร้านให้เองหลังรับงานจากหน้ารายการแล้ว (ครั้งเดียวต่อการเปิดหน้านี้) */
  const autoLegRef = useRef(false);
  /** iOS: เตือนเรื่องตำแหน่งหยุดส่งก่อนสลับไป Google Maps แล้ว (ครั้งเดียวต่อการเปิดหน้านี้) */
  const navWarnedRef = useRef(false);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  useEffect(() => {
    setJobId(paramId);
  }, [paramId]);

  useEffect(() => subscribeLocationIgnored((reason) => setLocationIgnored(reason !== null)), []);

  /** ตัวติดตามตำแหน่งต้องตรงกับสถานะงาน (ไม่ผูกกับการเปิด/ปิดหน้านี้) */
  const syncTracking = useCallback(async (target: RiderJobDetail) => {
    if (!target.is_mine) return;
    if (isActiveJobStatus(target.status)) {
      const mode = await startJobTracking(target.id);
      if (mountedRef.current) setTrackingMode(mode);
    } else if (isFinishedJobStatus(target.status)) {
      // งานจบ/รอปลดเงินแล้ว → รูปส่งมอบที่ค้างในเครื่องไม่ใช้แล้ว ลบทิ้ง (M1)
      clearHandoverCache(target.id).catch(() => {});
      await stopJobTrackingFor(target.id);
      if (mountedRef.current) setTrackingMode('none');
    }
  }, []);

  const load = useCallback(
    async (mode: 'initial' | 'refresh' | 'poll') => {
      const requestId = ++requestIdRef.current;
      if (mode === 'initial') setInitialLoading(true);
      if (mode === 'refresh') setRefreshing(true);

      // อ่านจาก ref: ฟังก์ชันที่เริ่มก่อนเปลี่ยนงาน (รับงานใกล้ที่สุดแทนใบเดิม) ต้องโหลดงานใบใหม่ ไม่ใช่ใบเก่า
      const targetId = jobIdRef.current;
      if (targetId) {
        const result = await getRiderJob(targetId);
        if (!mountedRef.current || requestId !== requestIdRef.current) return;
        if (result.success && result.data?.job) {
          setJob(result.data.job);
          setNoJob(false);
          setError(null);
          syncTracking(result.data.job).catch(() => {});
        } else if (!result.success) {
          // งานเปิดรับที่มีคนอื่นรับไปแล้ว → server ตอบ NOT_YOUR_JOB/JOB_NOT_FOUND
          if (mode !== 'poll' || result.code === 'NOT_YOUR_JOB' || result.code === 'JOB_NOT_FOUND') {
            setError({ code: result.code, message: result.message });
          }
        }
      } else {
        const result = await getCurrentJob();
        if (!mountedRef.current || requestId !== requestIdRef.current) return;
        if (result.success) {
          const current = result.data?.has_job ? result.data.job : null;
          setJob(current);
          setNoJob(!current);
          setError(null);
          if (current) {
            setJobId(current.id);
            syncTracking(current).catch(() => {});
          }
        } else if (mode !== 'poll') {
          setError({ code: result.code, message: result.message });
        }
      }

      if (mountedRef.current && requestId === requestIdRef.current) {
        setInitialLoading(false);
        setRefreshing(false);
      }
    },
    // jobId อยู่ใน deps เพื่อให้เปลี่ยนงานแล้วโหลดใหม่ (useFocusEffect ผูกกับ load)
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [jobId, syncTracking]
  );

  const flow = useRiderPermissionFlow();

  const { accept, acceptingId } = useAcceptJob({
    flow,
    onGone: (goneId) => {
      setGoneIds((prev) => (prev.includes(goneId) ? prev : [...prev, goneId]));
      if (goneId === jobIdRef.current) load('refresh');
    },
    onAccepted: (accepted, tracking) => {
      if (!mountedRef.current) return;
      if (!accepted?.id) {
        load('refresh');
        return;
      }
      // อาจเป็นงานใกล้ที่สุดที่เสนอแทนใบเดิม → ล้าง "งานนี้ไม่ว่างแล้ว" ของใบเดิมด้วย
      setError(null);
      setNoJob(false);
      setJob(accepted);
      setTrackingMode(tracking);
      setJobId(accepted.id);
      // รับแล้วไปร้านเลย — ไม่ต้องกดนำทางอีกครั้ง
      autoLegRef.current = true;
      startLeg(accepted, 'picking_up', tracking);
    },
  });

  // ปุ่ม "รับงาน" บนแจ้งเตือน → รับให้ทันทีที่งานโหลดเสร็จ (มีคนรับไปก่อน = หน้านี้บอกเองอยู่แล้ว)
  useEffect(() => {
    if (!serverJob || !takeNotificationAccept('rider_job', serverJob.id)) return;
    if (serverJob.allowed_actions?.includes('accept')) accept(serverJob.id).catch(() => {});
  }, [serverJob, accept]);

  // เปิดหน้านี้: โหลด + poll + ฟังแจ้งเตือนของงานนี้
  useFocusEffect(
    useCallback(() => {
      load(job ? 'poll' : 'initial');
      isLocationServiceEnabled().then((on) => mountedRef.current && setGpsOff(!on)).catch(() => {});
      getJobTrackingState()
        .then((s) => mountedRef.current && setTrackingMode((prev) => prev ?? (s ? s.mode : 'none')))
        .catch(() => {});

      const timer = setInterval(() => {
        load('poll');
        isLocationServiceEnabled().then((on) => mountedRef.current && setGpsOff(!on)).catch(() => {});
      }, POLL_MS);
      const sub = addNotificationReceivedListener((notification) => {
        const data = notification?.request?.content?.data as Record<string, unknown> | undefined;
        // ส่งมอบสำเร็จ / แอดมินตัดสินเรื่องร้องเรียน → โหลดสถานะงานใหม่
        if (data?.type === 'handover_completed' || data?.type === 'handover_resolved') {
          load('poll');
          return;
        }
        if (data?.type === 'rider_job_update' || data?.type === 'rider_account') {
          // ร้านย้ายจุดรับของ (งานนี้) → ดึงพิกัดใหม่ + แจ้งให้เห็นชัดๆ (ค่าส่งไม่เปลี่ยน)
          const pushedJobId = Number(data?.job_id);
          if (
            data?.type === 'rider_job_update' &&
            data?.event === 'pickup_moved' &&
            (!Number.isInteger(pushedJobId) || pushedJobId <= 0 || pushedJobId === jobIdRef.current)
          ) {
            setPickupMoved(true);
            resultHaptic('warning');
          }
          load('poll');
        }
      });
      return () => {
        clearInterval(timer);
        sub.remove();
      };
      // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [load])
  );

  // เปิดแผ่น "ส่งไม่สำเร็จ" ค้างไว้ แล้ว server ตัดสิทธิ์ทิ้ง (ลูกค้ายืนยันรับของ/ร้องเรียน/วางของแล้ว) → ปิดแผ่น
  // ปุ่มในหน้าตาม allowed_actions อยู่แล้ว — ตรงนี้กันแผ่นที่เปิดก่อนสถานะเปลี่ยน (ไม่ใช่ระหว่างกำลังส่ง)
  const failAllowed = !!job?.allowed_actions?.includes('fail');
  useEffect(() => {
    if (sheet === 'fail' && !failAllowed && !sheetBusy) setSheet(null);
  }, [sheet, failAllowed, sheetBusy]);

  // ปุ่มที่ค้างส่งไปแล้ว → โหลดสถานะจริง · server ไปไกลกว่าปุ่มที่ค้าง (สแกนรับของไปแล้ว/งานจบ) → ไม่ต้องส่งแล้ว
  const queuedCount = queuedSteps.length;
  const lastQueued = queuedSteps[queuedCount - 1]?.action;
  const prevQueuedRef = useRef(0);
  useEffect(() => {
    if (queuedCount < prevQueuedRef.current) load('poll');
    prevQueuedRef.current = queuedCount;
  }, [queuedCount, load]);
  useEffect(() => {
    if (serverJob && lastQueued && isQueuedStatusStale(serverJob, lastQueued)) dropQueued('rider_status', serverJob.id).catch(() => {});
  }, [serverJob, lastQueued]);

  // เพิ่งรับงานแต่ติดตามได้แค่ตอนเปิดแอป → เสนอ "ติดตามต่อแม้ปิดหน้าจอ" (ครั้งเดียว ข้ามได้)
  const offerBackground = flow.offerBackground;
  const activeJobId = job && job.is_mine && isActiveJobStatus(job.status) ? job.id : null;
  // ระหว่างมีงาน: วางมือถือบนแฮนด์/ยื่นให้สแกนได้โดยจอไม่ดับ · งานจบแล้วปล่อยตามปกติ
  useKeepScreenOn('rider-job', activeJobId !== null);
  useEffect(() => {
    if (!activeJobId || trackingMode !== 'foreground' || bgOfferedRef.current) return undefined;
    const timer = setTimeout(async () => {
      if (bgOfferedRef.current) return; // startLeg ถามไปแล้วก่อนเปิดแผนที่
      bgOfferedRef.current = true;
      const granted = await offerBackground();
      if (granted && mountedRef.current) {
        const mode = await startJobTracking(activeJobId);
        if (mountedRef.current) setTrackingMode(mode);
      }
    }, 800);
    return () => clearTimeout(timer);
  }, [activeJobId, trackingMode, offerBackground]);

  // รับงานจากหน้ารายการ (accepted=1) → โหลดงานเสร็จและรู้โหมดติดตามแล้ว เปิดแผนที่ไปร้านให้เลยครั้งเดียว
  useEffect(() => {
    if (params.accepted !== '1' || autoLegRef.current) return;
    if (!job || !job.is_mine || job.id !== paramId || job.status !== 'accepted' || trackingMode === null) return;
    autoLegRef.current = true;
    startLeg(job, 'picking_up', trackingMode);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [params.accepted, paramId, job, trackingMode]);

  // =====================================================
  // การกระทำ
  // =====================================================

  const resetSheet = () => {
    setPhotoUri(null);
    setCodConfirmed(false);
    setNote('');
    setFailReason(null);
    setReleaseReason(null);
  };

  const openSheet = (kind: SheetKind) => {
    resetSheet();
    setSheet(kind);
  };

  const closeSheet = () => {
    if (sheetBusy) return;
    setSheet(null);
  };

  /** ทำต่อหลัง sheet ปิดสนิท (iOS แสดง Alert/Modal ใหม่ระหว่าง Modal เดิมกำลังปิดไม่ได้) */
  const afterSheetClosed = (fn: () => void) => {
    setTimeout(() => {
      if (mountedRef.current) fn();
    }, SHEET_SETTLE_MS);
  };

  /** error ของขั้นตอนงาน → ข้อความไทย + รีเฟรชเมื่อสถานะเปลี่ยนไปแล้ว */
  const handleActionError = (result: { code: string; message: string }, title: string) => {
    resultHaptic('error');
    // HANDOVER_REQUIRED = งานนี้ต้องส่งมอบด้วย QR (server เปลี่ยนเงื่อนไขระหว่างเปิดหน้า) → โหลดใหม่ให้เห็นแผงส่งมอบ
    // HANDOVER_* อื่น (เช่น ลูกค้ายืนยันรับของแล้ว/ร้องเรียน → แจ้งส่งไม่สำเร็จไม่ได้) = สถานะเปลี่ยน ใช้ข้อความไทยของ server
    if (isJobChanged(result.code)) {
      const hadSheet = sheet !== null;
      setSheet(null);
      const show = () => Alert.alert('สถานะงานเปลี่ยนไปแล้ว', result.message);
      if (hadSheet) afterSheetClosed(show);
      else show();
      load('refresh');
      return;
    }
    Alert.alert(title, result.message);
  };

  /**
   * ออกเดินทาง: บันทึกสถานะ + เปิดแผนที่ในการกดครั้งเดียว (ไปร้าน / ไปหาลูกค้า)
   *
   * - งานถูกยกเลิก/ย้ายไรเดอร์ไปแล้ว → ไม่เปิดแผนที่ แจ้งแล้วโหลดงานใหม่
   * - เน็ตช้า/หลุด → เปิดแผนที่ก่อน แล้วจำปุ่มไว้ ส่งให้เองเมื่อมีสัญญาณ (ไม่ต้องกดซ้ำ)
   * - รับ target มาตรงๆ เพราะเรียกได้ก่อน state `job` จะอัปเดต (เพิ่งรับงาน / เพิ่งสแกนรับของ)
   */
  /** เน็ตหลุดตอนกด → จำไว้ส่งทีหลัง · false = จำไม่ได้ (ไม่รู้ว่าใครล็อกอินอยู่) */
  const queueStatus = async (target: RiderJobDetail, status: QueueableRiderStatus): Promise<boolean> => {
    const userId = Number(useAuthStore.getState().user?.id);
    if (!userId) return false;
    await enqueueAction({
      userId,
      kind: 'rider_status',
      targetId: target.id,
      action: status,
      label: `งาน ${target.job_number} · ${JOB_STATUS_LABEL[status]}`,
    });
    resultHaptic('warning');
    return true;
  };

  /** ขั้นก่อนหน้าของงานนี้ยังรอส่งอยู่ → ขั้นใหม่ต้องต่อคิว (ส่งแซงกัน server จะบอกว่าสถานะไม่ถูกต้อง) */
  const hasQueuedStep = (id: number): boolean => getQueuedActions().some((i) => i.kind === 'rider_status' && i.targetId === id);

  const startLeg = async (target: RiderJobDetail, leg: Leg, tracking: TrackingMode | 'none' | null = trackingMode) => {
    if (actionBusyRef.current) return;
    actionBusyRef.current = true;
    setLegBusy(leg);
    try {
      let mode = tracking;
      // ติดตามได้แค่ตอนเปิดแอป → ถาม "ตลอดเวลา" ก่อนสลับไปแผนที่ (ถามทีหลังจะไปซ้อนกับแอปแผนที่)
      if (mode === 'foreground' && !bgOfferedRef.current) {
        bgOfferedRef.current = true;
        if (await flow.offerBackground()) {
          mode = await startJobTracking(target.id);
          if (mountedRef.current) setTrackingMode(mode);
        }
        await wait(SHEET_SETTLE_MS);
        if (!mountedRef.current) return;
      }

      if (hasQueuedStep(target.id) && (await queueStatus(target, leg))) {
        if (mountedRef.current) {
          navigateTo(leg === 'picking_up' ? target.pickup : target.dropoff, { vehicleType: target.rider?.vehicle_type, tracking: mode });
        }
        return;
      }

      const request = updateRiderJobStatus(target.id, leg);
      const early = await Promise.race([request, wait(LEG_STATUS_WAIT_MS).then(() => null)]);
      if (!mountedRef.current) return;
      if (early && !early.success && isJobChanged(early.code)) {
        handleActionError(early, 'อัปเดตสถานะไม่สำเร็จ');
        return;
      }

      // สลับแอปไปเองระหว่างรอ → ไม่ดึงกลับมาเปิดแผนที่
      if (AppState.currentState !== 'background') {
        navigateTo(leg === 'picking_up' ? target.pickup : target.dropoff, {
          vehicleType: target.rider?.vehicle_type,
          tracking: mode,
        });
      }

      const result = early ?? (await request);
      // จำก่อนเช็คว่าหน้ายังเปิดอยู่: ไรเดอร์สลับไปแผนที่/ออกจากหน้านี้แล้ว ปุ่มที่กดก็ต้องไม่หาย
      if (!result.success && result.status === 0 && (await queueStatus(target, leg))) return;
      if (!mountedRef.current) return;
      if (result.success) {
        resultHaptic('success');
        if (result.data?.job) {
          // ผลของรอบโหลดที่เริ่มก่อนกดปุ่ม ห้ามทับสถานะใหม่นี้
          requestIdRef.current += 1;
          setInitialLoading(false);
          setRefreshing(false);
          setJob(result.data.job);
          syncTracking(result.data.job).catch(() => {});
        } else {
          load('refresh');
        }
      } else if (isJobChanged(result.code)) {
        handleActionError(result, 'อัปเดตสถานะไม่สำเร็จ');
      } else {
        resultHaptic('error');
        Alert.alert(
          'ยังแจ้งร้านและลูกค้าไม่ได้',
          `${result.message}\n\nเดินทางต่อได้เลย แล้วกด "${ACTION_LOOK[leg].title}" อีกครั้งเมื่อมีสัญญาณ`
        );
      }
    } finally {
      actionBusyRef.current = false;
      if (mountedRef.current) setLegBusy(null);
    }
  };

  const runStatus = async (status: 'picked_up', photo?: string) => {
    if (!job || actionBusyRef.current) return;
    actionBusyRef.current = true;
    try {
      if (!photo && hasQueuedStep(job.id) && (await queueStatus(job, status))) {
        if (mountedRef.current) setSheet(null);
        return;
      }
      const result = await updateRiderJobStatus(job.id, status, photo);
      if (!result.success && result.status === 0 && !photo && (await queueStatus(job, status))) {
        if (mountedRef.current) setSheet(null);
        return;
      }
      if (!mountedRef.current) return;
      if (!result.success && result.status === 0 && photo && !job.errand) {
        // รูปต้องรอเน็ต แต่งานไม่ต้องรอ — ให้ไรเดอร์เลือกเอง ไม่ทิ้งรูปเงียบๆ
        const target = job;
        resultHaptic('warning');
        Alert.alert('เน็ตหลุด ยังส่งรูปไม่ได้', 'บันทึกว่ารับของแล้วโดยไม่มีรูปได้เลย หรือรอเน็ตแล้วส่งพร้อมรูปอีกครั้ง', [
          { text: 'รอส่งพร้อมรูป', style: 'cancel' },
          {
            text: 'บันทึกไม่มีรูป',
            onPress: async () => {
              if ((await queueStatus(target, status)) && mountedRef.current) setSheet(null);
            },
          },
        ]);
        return;
      }
      if (result.success) {
        resultHaptic('success');
        setSheet(null);
        if (result.data?.job) {
          setJob(result.data.job);
          syncTracking(result.data.job).catch(() => {});
        } else {
          load('refresh');
        }
      } else {
        handleActionError(result, 'อัปเดตสถานะไม่สำเร็จ');
      }
    } finally {
      actionBusyRef.current = false;
    }
  };

  const submitPickup = async () => {
    setSheetBusy(true);
    try {
      await runStatus('picked_up', photoUri || undefined);
    } finally {
      if (mountedRef.current) setSheetBusy(false);
    }
  };

  const submitDeliver = async () => {
    if (!job || actionBusyRef.current) return;
    if (!photoUri) {
      Alert.alert('ถ่ายรูปก่อนนะ', 'ถ่ายรูปตอนส่งของให้ลูกค้าเป็นหลักฐาน');
      return;
    }
    if (job.cod_amount > 0 && !codConfirmed) {
      Alert.alert('ยืนยันเก็บเงินก่อนนะ', `ติ๊กยืนยันว่าเก็บเงินสด ${formatBaht(job.cod_amount)} จากลูกค้าแล้ว`);
      return;
    }
    actionBusyRef.current = true;
    setSheetBusy(true);
    try {
      // พิกัดตอนส่งของต้องเป็นตำแหน่งตอนนี้จริง — ตำแหน่งล่าสุดของเครื่องที่เก่าเกิน 30 วิ ไม่ส่ง (เซิร์ฟเวอร์จะใช้ตำแหน่งล่าสุดที่รู้แทน)
      const coords = await getCurrentCoords({ accuracy: 'high', timeoutMs: 8000, maxAgeMs: FRESH_FIX_MAX_AGE_MS });
      const result = await deliverRiderJob(job.id, {
        photoUri,
        latitude: coords?.latitude,
        longitude: coords?.longitude,
        codCollected: job.cod_amount > 0 ? true : undefined,
        note: note.trim() || undefined,
      });
      if (!mountedRef.current) return;
      if (result.success) {
        setSheet(null);
        const done = result.data?.job;
        if (done) setJob(done);
        await stopJobTrackingFor(job.id);
        if (!mountedRef.current) return;
        setTrackingMode('none');
        const earned = result.data?.earnings;
        const payload = {
          // ยอดที่ได้จริง = ส่วนแบ่งค่าส่ง + โบนัสร้าน (rider_total จาก server) — เดิมใช้ rider_earnings = ขาดโบนัส
          amount: num(earned?.rider_total, riderTotalOf(done ?? job)),
          walletBalance: earned && typeof earned.wallet_balance === 'number' ? earned.wallet_balance : null,
          settled: earned?.settled !== false,
          message: result.message,
          jobNumber: job.job_number,
        };
        afterSheetClosed(() => setCelebration(payload));
      } else {
        handleActionError(result, 'ส่งงานไม่สำเร็จ');
      }
    } finally {
      actionBusyRef.current = false;
      if (mountedRef.current) setSheetBusy(false);
    }
  };

  const submitFail = async () => {
    if (!job || actionBusyRef.current) return;
    if (!failReason) {
      Alert.alert('เลือกเหตุผลก่อนนะ', 'บอกทีมงานหน่อยว่าทำไมส่งไม่สำเร็จ');
      return;
    }
    if (failReason === 'other' && note.trim().length < 3) {
      Alert.alert('เล่าเพิ่มอีกนิด', 'เมื่อเลือก "อื่นๆ" ต้องระบุรายละเอียดด้วยนะ');
      return;
    }
    actionBusyRef.current = true;
    setSheetBusy(true);
    try {
      const result = await failRiderJob(job.id, {
        reasonCode: failReason,
        note: note.trim() || undefined,
        photoUri: photoUri || undefined,
      });
      if (!mountedRef.current) return;
      if (result.success) {
        resultHaptic('warning');
        setSheet(null);
        if (result.data?.job) setJob(result.data.job);
        await stopJobTrackingFor(job.id);
        if (mountedRef.current) setTrackingMode('none');
        const message = result.message || 'ทีมงานจะติดต่อเพื่อจัดการคืนสินค้า';
        afterSheetClosed(() => Alert.alert('บันทึกแล้ว', message));
      } else {
        handleActionError(result, 'บันทึกไม่สำเร็จ');
      }
    } finally {
      actionBusyRef.current = false;
      if (mountedRef.current) setSheetBusy(false);
    }
  };

  const submitRelease = async () => {
    if (!job || actionBusyRef.current) return;
    actionBusyRef.current = true;
    setSheetBusy(true);
    try {
      const reason = releaseReason === 'อื่นๆ' ? note.trim() : releaseReason || note.trim();
      const result = await releaseRiderJob(job.id, reason || undefined);
      if (!mountedRef.current) return;
      if (result.success) {
        resultHaptic('success');
        setSheet(null);
        await stopJobTrackingFor(job.id);
        const message = result.message || 'ระบบจะหาไรเดอร์คนอื่นให้';
        afterSheetClosed(() => {
          router.replace('/rider-jobs' as never);
          Alert.alert('คืนงานแล้ว', message);
        });
      } else {
        handleActionError(result, 'คืนงานไม่สำเร็จ');
      }
    } finally {
      actionBusyRef.current = false;
      if (mountedRef.current) setSheetBusy(false);
    }
  };

  const shootingRef = useRef(false);
  const shootPhoto = async () => {
    if (shootingRef.current || sheetBusy) return;
    shootingRef.current = true;
    try {
      const uri = await takePhoto();
      if (uri && mountedRef.current) setPhotoUri(uri);
    } finally {
      shootingRef.current = false;
    }
  };

  const onAction = (action: JobBarAction): (() => unknown) => {
    switch (action) {
      case 'accept':
        return () => (job ? accept(job.id) : undefined);
      case 'picking_up':
      case 'delivering':
        return () => (job ? startLeg(job, action) : undefined);
      case 'navigate_pickup':
        return () => (job ? navigateTo(job.pickup) : undefined);
      case 'navigate_dropoff':
        return () => (job ? navigateTo(job.dropoff) : undefined);
      case 'handover_scan':
        return () => openHandoverScanRef.current?.();
      case 'picked_up':
        return () => openSheet('pickup');
      case 'pickup_scan':
        return () => setPickupScanOpen(true);
      case 'deliver':
        return () => openSheet('deliver');
      case 'fail':
        return () => openSheet('fail');
      case 'release':
        return () => openSheet('release');
      default:
        return () => undefined;
    }
  };

  const enableLocation = async () => {
    if (!job) return;
    if (await flow.ensureForeground()) {
      const mode = await startJobTracking(job.id);
      if (mountedRef.current) setTrackingMode(mode);
    }
  };

  const upgradeToBackground = async () => {
    if (!job) return;
    if (await flow.offerBackground({ force: true })) {
      const mode = await startJobTracking(job.id);
      if (mountedRef.current) setTrackingMode(mode);
    }
  };

  /**
   * เปิด Google Maps ตามพาหนะของไรเดอร์ (มอเตอร์ไซค์ = เส้นทางสองล้อ)
   * iPhone ที่ให้ตำแหน่งแค่ "ขณะใช้แอป": สลับไป Google Maps แล้วตำแหน่งหยุดส่ง → บอกก่อนหนึ่งครั้ง (ไปต่อได้ ไม่บล็อก)
   */
  const navigateTo = (
    point: NavigationPoint,
    /** เพิ่งรับงาน: state ของหน้ายังไม่อัปเดต ต้องส่งค่าล่าสุดมาเอง */
    latest?: { vehicleType?: string | null; tracking: TrackingMode | 'none' | null }
  ) => {
    const vehicleType = latest?.vehicleType ?? job?.rider?.vehicle_type;
    const tracking = latest ? latest.tracking : trackingMode;
    const go = () => openNavigation(point, vehicleType);
    if (Platform.OS === 'ios' && tracking === 'foreground' && !navWarnedRef.current) {
      navWarnedRef.current = true;
      Alert.alert(
        'ออกจากแอปแล้วตำแหน่งจะหยุดส่ง',
        'iPhone เครื่องนี้ให้ตำแหน่งแค่ "ขณะใช้แอป" ถ้าสลับไป Google Maps นานๆ ลูกค้าจะไม่เห็นคุณ และระบบอาจคืนงานให้คนอื่น\n\nเปิดเป็น "ตลอดเวลา" จะส่งตำแหน่งต่อได้ (ใช้เฉพาะช่วงมีงาน)',
        [
          { text: 'นำทางต่อ', style: 'cancel', onPress: go },
          { text: 'เปิด "ตลอดเวลา"', onPress: () => upgradeToBackground() },
        ]
      );
      return;
    }
    go();
  };

  // ---------- สแกนรับของที่ร้าน (2026-12-17) ----------

  /** สแกน QR/กรอกรหัสร้านสำเร็จ → ปิดแผ่น + โหลดงานใหม่ + กดครั้งเดียวไปหาลูกค้าได้เลย */
  const handlePickedUpByScan = (message: string) => {
    setPickupScanOpen(false);
    load('refresh');
    const target = job;
    afterSheetClosed(() =>
      Alert.alert('รับของเรียบร้อย', message, [
        { text: 'ไว้ก่อน', style: 'cancel' },
        { text: ACTION_LOOK.delivering.title, onPress: () => (target ? startLeg(target, 'delivering') : undefined) },
      ])
    );
  };

  /** สถานะงานเปลี่ยนระหว่างสแกน (ถูกยกเลิก/ย้ายไรเดอร์/รับของไปแล้ว) → ปิดแผ่น + แจ้ง + โหลดใหม่ */
  const handlePickupJobChanged = (message: string) => {
    setPickupScanOpen(false);
    load('refresh');
    afterSheetClosed(() => Alert.alert('สถานะงานเปลี่ยนไปแล้ว', message));
  };

  // ---------- ส่งมอบของ (ไรเดอร์รอบ 2) ----------

  /** สแกนใส่กันครบ 2 ฝ่าย → หยุดแชร์ตำแหน่ง + โหลดงานใหม่ + ฉลอง (ยอด = rider_total จาก server) */
  const handleHandoverCompleted = async ({ amount }: { amount: number }) => {
    if (!job) return;
    const done = job;
    await stopJobTrackingFor(done.id);
    if (!mountedRef.current) return;
    setTrackingMode('none');
    load('refresh');
    afterSheetClosed(() =>
      setCelebration({
        amount,
        walletBalance: null,
        settled: true,
        // งานเก็บเงินปลายทาง: ค่าส่งอยู่ในเงินสดที่เก็บมา ระบบ "หัก" ส่วนที่ต้องนำส่งจากกระเป๋า — ห้ามบอกว่าเงินเข้ากระเป๋า
        message: done.is_cod
          ? 'ส่งมอบสำเร็จ ลูกค้ายืนยันรับของแล้ว ค่าส่งของคุณอยู่ในเงินสดที่เก็บมา ระบบหักส่วนที่ต้องนำส่งจากกระเป๋าให้อัตโนมัติ'
          : 'ส่งมอบสำเร็จ ลูกค้ายืนยันรับของแล้ว ระบบโอนรายได้เข้ากระเป๋าให้อัตโนมัติ',
        jobNumber: done.job_number,
      })
    );
  };

  /** วางของด้วยทางสำรองแล้ว → งานรอปลดเงิน (หยุดแชร์ตำแหน่ง รับงานใหม่ได้) */
  const handleAwaitingRelease = async () => {
    if (!job) return;
    await stopJobTrackingFor(job.id);
    if (!mountedRef.current) return;
    setTrackingMode('none');
    load('refresh');
  };

  // =====================================================
  // สถานะพิเศษ
  // =====================================================

  const screenTitle = job ? `งาน …${job.job_number.slice(-4)}` : 'งานของฉัน';

  if (initialLoading && !job) {
    return (
      <Screen title={screenTitle}>
        <EmptyState icon="hourglass" title="กำลังโหลดงาน..." message="รอสักครู่นะ" />
      </Screen>
    );
  }

  const gone = error?.code === 'NOT_YOUR_JOB' || error?.code === 'JOB_NOT_FOUND';

  // งานที่เปิดดูอยู่ (ยังไม่ใช่งานเรา) มีคนรับไปแล้ว → ไม่ค้างรายละเอียดที่กดอะไรไม่ได้ เสนองานใกล้ที่สุดแทน
  if (!job || (gone && !job.is_mine)) {
    if (noJob) {
      return (
        <Screen title="งานของฉัน" onRefresh={() => load('refresh')} refreshing={refreshing}>
          <EmptyState
            art="scooter"
            title="ยังไม่มีงานที่กำลังส่ง"
            message="ไปดูงานใกล้คุณ แล้วกดรับงานแรกกันเลย"
            actionLabel="ดูงานใกล้ฉัน"
            onAction={() => router.replace('/rider-jobs' as never)}
          />
        </Screen>
      );
    }
    return (
      <Screen title={screenTitle} onRefresh={() => load('refresh')} refreshing={refreshing}>
        {gone ? (
          <>
            {/* แถบสั้น ไม่ใช่หน้าว่างเต็มจอ — ปุ่มรับงานใบใหม่ต้องเห็นได้โดยไม่ต้องเลื่อนบนจอเล็ก */}
            <NoticeCard
              icon="prohibit"
              tone="warning"
              title="งานนี้ไม่ว่างแล้ว"
              message="มีไรเดอร์คนอื่นรับไปแล้ว หรืองานถูกยกเลิก"
              style={styles.block}
            />
            <NearestJobOffer
              excludeIds={jobId ? [jobId, ...goneIds] : goneIds}
              acceptingId={acceptingId}
              onAccept={accept}
            />
          </>
        ) : (
          <EmptyState variant="error" message={error?.message} onAction={() => load('initial')} />
        )}
        {flow.element}
      </Screen>
    );
  }

  // =====================================================
  // เนื้อหา
  // =====================================================

  const isMine = job.is_mine;
  const active = isMine && isActiveJobStatus(job.status);
  const finished = isFinishedJobStatus(job.status);
  const goneWhileViewing = gone;
  const allowed = new Set<RiderJobAction>(job.allowed_actions || []);
  /** งานส่งมอบด้วย QR — ไม่มีปุ่ม "ส่งสำเร็จ" (กันไว้แม้ server จะยังส่ง deliver มา) */
  const handoverRequired = !!job.handover?.required;
  const showHandover =
    isMine &&
    handoverRequired &&
    (allowed.has('handover_scan') ||
      allowed.has('arrival_photo') ||
      allowed.has('waited_photo') ||
      job.status === 'delivering' ||
      job.status === 'awaiting_release');
  const { primary, secondary } = jobBarActions(job);
  const hasFlowButton = !!primary || !!secondary;
  /** ปุ่มสแกนลูกค้าอยู่แถบท้ายจอแล้ว → แผงส่งมอบไม่ต้องมีปุ่มซ้ำ */
  const scanInBar = primary === 'handover_scan' || secondary === 'handover_scan';
  /** ปุ่มท้ายจอหมุนโหลดระหว่างรอผล */
  const barLoading = (action: JobBarAction): { loading: boolean; loadingText?: string } => {
    if (action === 'accept') return { loading: acceptingId === job.id, loadingText: 'กำลังรับงาน...' };
    if (action === 'picking_up' || action === 'delivering') return { loading: legBusy === action, loadingText: 'กำลังเปิดแผนที่...' };
    if (action === 'handover_scan') return { loading: handoverBusy === 'scan', loadingText: 'กำลังยืนยัน...' };
    return { loading: false };
  };
  const barDisabled = (action: JobBarAction): boolean =>
    action === 'handover_scan' && handoverBusy !== null && handoverBusy !== 'scan';
  const hasSideActions = allowed.has('fail') || allowed.has('release');
  /** คำแนะนำขั้นนี้ — ต้องสแกนรับของที่ร้าน = บอกให้สแกน (ไม่ใช่กดรับของแล้ว) */
  const stepHint =
    (isMine && job.errand ? STEP_HINT_ERRAND[job.errand.status] : undefined) ??
    (allowed.has('pickup_scan') ? STEP_HINT_SCAN[job.status] : undefined) ??
    (primary === 'handover_scan' ? STEP_HINT_HANDOVER : undefined) ??
    STEP_HINT[job.status];
  const showActionBar = !goneWhileViewing && (hasFlowButton || hasSideActions || (isMine && finished));
  const tripKm = formatKm(job.distance_km);
  const toPickup = formatKm(job.distance_to_pickup_km);
  const eta = formatMinutes(job.estimated_duration_minutes);
  const live = active ? job.customer_live_location : null;
  /** ยอดที่ไรเดอร์ได้จริง (ค่าส่ง + โบนัสร้าน) และโบนัสจากร้าน — ตัวเลขจาก server */
  const riderTotal = riderTotalOf(job);
  const shopBonus = shopBonusOf(job);
  const carryFee = carryFeeOf(job);
  /** งานส่งไม่สำเร็จแต่ได้ค่าวิ่งครึ่งหนึ่งเข้ากระเป๋าแล้ว (0 = ไม่ได้) */
  const halfFee = failedHalfFeeOf(job);
  /** งานไม่จบสวย: บอกว่า "ไม่ได้รับ" เฉพาะเมื่อรู้แน่ (server รุ่นเก่าไม่บอกค่าวิ่งครึ่งหนึ่ง → ไม่ฟันธง) */
  const unpaidLabel =
    job.status === 'cancelled' ? 'ไม่ได้รับ' : job.status === 'failed' ? (typeof job.failed_half_fee === 'number' ? 'ไม่ได้รับ' : 'งานไม่สำเร็จ') : null;

  // ---------- หน้าตาเท่านั้น (ไม่กระทบขั้นตอนงาน) ----------
  /** จุดหมายตอนนี้: ยังไม่ได้ของ = จุดรับ · ได้ของแล้ว = จุดส่ง */
  const destination = jobDestination(job);
  /** ของที่ร้านเสร็จหรือยัง — ถึงก่อนของเสร็จจะได้ไม่ต้องรีบ (โหลดใหม่ทุก 20 วินาทีพร้อมงาน) */
  const prep = isMine && destination === 'pickup' ? shopPrepText(job.shop_prep, Date.now(), lastClockOffset()) : null;
  /** ตัวเลขใต้ค่าส่งบนการ์ดฮีโร่ */
  const heroStats = [
    tripKm ? { key: 'trip', value: tripKm, label: 'ระยะส่ง' } : null,
    toPickup && !finished ? { key: 'pickup', value: toPickup, label: 'ห่างจุดรับ' } : null,
    // เวลาจากร้านถึงลูกค้าเท่านั้น ไม่รวมช่วงขี่ไปร้าน
    eta && !finished ? { key: 'eta', value: eta, label: 'ช่วงส่ง' } : null,
  ].filter((s): s is { key: string; value: string; label: string } => !!s);
  const proofPhotos = [
    { key: 'pickup', label: 'ตอนรับของ', uri: job.photos?.pickup },
    { key: 'delivery', label: 'ตอนส่งของ', uri: job.photos?.delivery },
    { key: 'failure', label: 'ส่งไม่สำเร็จ', uri: job.photos?.failure },
  ].filter((p) => !!p.uri);

  return (
    <Screen
      title={screenTitle}
      subtitle={job.job_type_text}
      scroll={false}
      right={<Pill label={job.status_text || JOB_STATUS_LABEL[job.status]} tone={JOB_STATUS_TONE[job.status] || 'neutral'} />}
    >
      <TourScrollView
        style={styles.flex}
        contentContainerStyle={[styles.content, { paddingBottom: showActionBar ? 220 + insets.bottom : spacing.xxxl }]}
        showsVerticalScrollIndicator={false}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => load('refresh')}
            tintColor={colors.gold}
            colors={[colors.gold]}
            progressBackgroundColor={colors.card}
          />
        }
      >
        {/* ---------- 💬📞 แชท + โทรกับร้าน/ลูกค้าในระบบ (ไม่เสียค่าโทร) ---------- */}
        {isMine && !!job.order_chat && (
          <TourTarget id="rider.app.job.chat">
            <OrderChatButton type={job.order_chat.type} orderId={job.order_chat.order_id} />
            {active && (
              <QuickMessages
                key={destination ?? 'none'}
                type={job.order_chat.type}
                orderId={job.order_chat.order_id}
                messages={destination === 'pickup' ? QUICK_TO_SHOP : QUICK_TO_CUSTOMER}
              />
            )}
          </TourTarget>
        )}
        {queuedCount > 0 && !finished && (
          <NoticeCard
            icon="wifi-slash"
            tone="warning"
            title="ไม่มีเน็ต แต่จำไว้ให้แล้ว"
            message={`"${job.status_text || JOB_STATUS_LABEL[job.status]}" จะแจ้งร้านและลูกค้าให้เองเมื่อเน็ตกลับมา ทำงานต่อได้เลย`}
            style={styles.block}
          />
        )}

        {/* ---------- ป้ายสถานะพิเศษ ---------- */}
        {params.accepted === '1' && job.status === 'accepted' && isMine && (
          <NoticeCard
            icon="check-circle"
            tone="success"
            title="รับงานสำเร็จ!"
            message={'กำลังเปิดแผนที่ไปร้านให้ ถ้าไม่เปิด กดปุ่ม "นำทางไปร้าน" ด้านล่างได้เลย'}
            gradientBorder
            style={styles.block}
          />
        )}
        {goneWhileViewing && (
          <NoticeCard icon="prohibit" tone="neutral" title="งานนี้ไม่ว่างแล้ว" message={error?.message} style={styles.block} />
        )}
        {job.status === 'cancelled' && (
          <NoticeCard
            icon="x-circle"
            tone="danger"
            title="งานนี้ถูกยกเลิกแล้ว"
            titleColor={colors.danger}
            message={job.cancellation?.reason || 'ไม่ต้องไปรับหรือส่งของแล้ว ระบบหยุดแชร์ตำแหน่งให้เรียบร้อย'}
            style={styles.block}
          />
        )}
        {job.status === 'failed' && (
          <NoticeCard
            icon="warning-circle"
            tone="danger"
            title="ส่งไม่สำเร็จ"
            titleColor={colors.danger}
            message={
              <>
                <Text style={[typography.bodySm, { color: colors.text }]}>
                  {job.failure?.reason_text || 'บันทึกแล้ว'}
                  {job.failure?.note ? ` — ${job.failure.note}` : ''}
                </Text>
                <Text style={[typography.caption, { color: colors.textMuted }]}>ทีมงานจะติดต่อเพื่อจัดการคืนสินค้า</Text>
              </>
            }
            style={styles.block}
          />
        )}
        {active && gpsOff && (
          <NoticeCard
            icon="warning"
            tone="danger"
            title="GPS ของเครื่องปิดอยู่"
            titleColor={colors.danger}
            message="ลูกค้าจะไม่เห็นตำแหน่งของคุณ เปิด GPS ในแถบด่วนของเครื่องได้เลย"
            style={styles.block}
          />
        )}
        {active && !gpsOff && locationIgnored && (
          <NoticeCard
            icon="crosshair"
            tone="warning"
            title="เปิดตำแหน่งแม่นยำก่อนนะ"
            message="ตำแหน่งที่เครื่องส่งมาคลาดเกิน 1 กม. ระบบจึงยังไม่ใช้ ลูกค้าไม่เห็นว่าคุณอยู่ไหน และอาจกดส่งของไม่ได้ ถ้าเปิดไว้แล้ว ลองออกไปที่โล่ง"
            style={styles.block}
          >
            <Button3D title="ดูวิธีเปิด" icon="gear-six" size="sm" variant="navy" onPress={showPreciseLocationHelp} style={styles.alignStart} />
          </NoticeCard>
        )}
        {job.status === 'pending' && !!job.locked_by_store && (
          <NoticeCard
            icon="storefront"
            tone="gold"
            title={`${job.pickup?.name || 'ร้าน'}เลือกคุณให้รับงานนี้`}
            message="รับงานก่อนเปิดให้ไรเดอร์คนอื่น"
            style={styles.block}
          />
        )}
        {job.status === 'pending' && !!job.locked_by_buyer && (
          <NoticeCard
            icon="heart"
            tone="danger"
            title={`${job.buyer?.display_name || 'ลูกค้าประจำ'}ล็อกเรียกคุณโดยตรง`}
            message={
              job.buyer && job.buyer.hearts_given > 0
                ? `ลูกค้าประจำ · ให้หัวใจคุณ ${job.buyer.hearts_given.toLocaleString('th-TH')} ดวง · รับงานก่อนเปิดให้ไรเดอร์คนอื่น`
                : 'รับงานก่อนเปิดให้ไรเดอร์คนอื่น'
            }
            style={styles.block}
          />
        )}

        {/* ---------- ส่งมอบของ: สแกน QR ใส่กัน / ทางสำรองรูป 2 รอบ ---------- */}
        {showHandover && !goneWhileViewing && (
          <TourTarget id="rider.app.job.handover">
            <RiderHandoverPanel
              key={job.id}
              job={job}
              ensureLocation={flow.ensureForeground}
              onCompleted={handleHandoverCompleted}
              onAwaitingRelease={handleAwaitingRelease}
              onJobChanged={() => load('poll')}
              scanInBar={scanInBar}
              openScanRef={openHandoverScanRef}
              onBusyChange={setHandoverBusy}
            />
          </TourTarget>
        )}

        {/* ---------- ฮีโร่: ค่าส่ง + ความคืบหน้า ---------- */}
        <TourTarget id="rider.app.job.hero">
          <NavyCard goldBorder padding={0} style={styles.block}>
            <View style={styles.heroTop}>
              <View style={styles.heroHead}>
                <Text style={[typography.caption, { color: colors.onHeaderMuted }]}>
                  {job.status === 'completed'
                    ? 'ค่าส่งที่คุณได้รับ'
                    : halfFee > 0
                      ? 'ได้ค่าวิ่งครึ่งหนึ่ง (งานส่งไม่สำเร็จ)'
                      : unpaidLabel
                        ? `ค่าส่งของงานนี้ (${unpaidLabel === 'ไม่ได้รับ' ? 'ไม่ได้รับ — งานไม่สำเร็จ' : unpaidLabel})`
                        : 'ค่าส่งที่คุณจะได้รับ'}
                </Text>
                {job.status === 'completed' && (
                  <Pill
                    label={job.earnings_settled ? 'เข้ากระเป๋าแล้ว' : 'กำลังโอนเข้ากระเป๋า'}
                    tone={job.earnings_settled ? 'success' : 'info'}
                    icon="wallet"
                  />
                )}
              </View>
              <PriceText
                amount={halfFee > 0 ? halfFee : riderTotal}
                size="xl"
                style={[typography.moneyLg, { color: colors.goldLight }]}
              />
              {carryFee > 0 && halfFee === 0 && (
                <Text style={[typography.caption, { color: colors.onHeaderMuted }]}>รวมค่าหิ้ว {formatBaht(carryFee)} หลังหักส่วนของระบบ</Text>
              )}
              {shopBonus > 0 && halfFee === 0 && (
                <Text style={[typography.caption, { color: colors.onHeaderMuted }]}>
                  {job.errand ? 'รวมทิปจากลูกค้า' : 'รวมโบนัสจากร้าน'} {formatBaht(shopBonus)}
                  {job.bonus_raised ? ' (ร้านเพิ่มให้ระหว่างรอ)' : ''}
                </Text>
              )}
              {/* ขนาดของ (2026-12-16): ร้านบอกว่าของใหญ่/หนัก → เตรียมกล่อง/ที่วางก่อนไปรับ */}
              {(job.package_size === 'medium' || job.package_size === 'large') && (
                <Pill label={job.package_size_text || 'ของชิ้นใหญ่'} tone="warning" icon="package" />
              )}
              {/* ⚖️ ของหนัก/หนักมาก + ค่าของหนักที่ร้านจ่าย (2026-12-20) */}
              {!!job.cargo?.is_heavy || !!job.cargo?.is_overweight ? (
                <View style={styles.cargoPills}>
                  <CargoWeightPills cargo={job.cargo} />
                </View>
              ) : null}
              {heroStats.length > 0 && (
                <View style={[styles.heroStats, { borderTopColor: colors.headerGlassBorder }]}>
                  {heroStats.map((stat, index) => (
                    <View
                      key={stat.key}
                      style={[
                        styles.heroStat,
                        index > 0 && { borderLeftWidth: 1, borderLeftColor: colors.headerGlassBorder },
                      ]}
                    >
                      <Text numberOfLines={1} style={[typography.bodyStrong, { color: colors.onHeader }]}>
                        {stat.value}
                      </Text>
                      <Text numberOfLines={1} style={[typography.micro, { color: colors.onHeaderMuted }]}>
                        {stat.label}
                      </Text>
                    </View>
                  ))}
                </View>
              )}
            </View>

            {job.status !== 'pending' && (
              <TourTarget id="rider.app.job.progress">
                <StepProgress job={job} />
              </TourTarget>
            )}

            {job.is_cod && (
              <TourTarget id="rider.app.job.cod">
                <View style={[styles.codBar, { backgroundColor: colors.warningSoft }]}>
                  <View style={styles.codLeft}>
                    <Icon name="money" size={19} color={colors.warning} weight="fill" />
                    <Text style={[typography.bodyStrong, { color: colors.text }]}>เก็บเงินสดจากลูกค้า</Text>
                  </View>
                  <PriceText amount={job.cod_amount} size="lg" tone="strong" />
                </View>
              </TourTarget>
            )}
          </NavyCard>
        </TourTarget>

        {/* ---------- ระยะจริงจาก GPS + ต้นทุนเที่ยว (แสดงให้เห็น ยังไม่จ่ายจริง) ---------- */}
        {isMine && !!job.trip_cost && (
          <TourTarget id="rider.app.job.trip-cost">
            <RiderTripCostCard trip={job.trip_cost} style={styles.block} />
          </TourTarget>
        )}

        {/* ---------- ตำแหน่งสดของลูกค้า (เฉพาะเมื่อแชร์มา) ---------- */}
        {!!live && (
          <TourTarget id="rider.app.job.live">
            <NoticeCard
              icon="broadcast"
              tone="success"
              title="ลูกค้าแชร์ตำแหน่งสด"
              message={`อัปเดต ${formatAgo(live.updated_at)}`}
              gradientBorder={gradients.success}
              style={styles.block}
            >
              <Button3D
                title="นำทางไปหาลูกค้า"
                icon="navigation-arrow"
                variant="primary"
                size="sm"
                onPress={() => navigateTo({ latitude: live.latitude, longitude: live.longitude })}
                style={styles.alignStart}
              />
            </NoticeCard>
          </TourTarget>
        )}

        {/* ---------- จุดรับ / จุดส่ง ---------- */}
        {pickupMoved && !finished && !['picked_up', 'delivering'].includes(job.status) && (
          <NoticeCard
            icon="map-pin"
            tone="warning"
            title="ร้านย้ายจุดรับของแล้ว"
            message="ร้านรถเข็นขยับไปจุดใหม่ ตำแหน่งจุดรับด้านล่างอัปเดตแล้ว กดนำทางอีกครั้งได้เลย (ค่าส่งเท่าเดิม)"
            onClose={() => setPickupMoved(false)}
            closeLabel="ปิดข้อความร้านย้ายจุดรับของ"
            style={styles.block}
          />
        )}
        {!!prep && (
          <NoticeCard
            icon={prep.ready ? 'check-circle' : 'cooking-pot'}
            tone={prep.ready ? 'success' : 'gold'}
            title={prep.title}
            message={prep.message}
            style={styles.block}
          />
        )}
        <TourTarget id="rider.app.job.stops">
          <Card3D style={styles.block} padding={spacing.lg}>
            <StopBlock
              kind="pickup"
              point={job.pickup}
              canContact={isMine && !finished}
              current={destination === 'pickup'}
              onNavigate={navigateTo}
            />
            <StopBlock
              kind="dropoff"
              point={job.dropoff}
              canContact={isMine && !finished}
              current={destination === 'dropoff'}
              onNavigate={navigateTo}
              isLast
            />
          </Card3D>
        </TourTarget>

        {/* ---------- รายการของ / ค่าส่ง ---------- */}
        {!!job.errand && (
          <RiderErrandCard
            jobId={job.id}
            errand={job.errand}
            onJob={(next) => {
              setJob(next);
              syncTracking(next).catch(() => {});
            }}
            onError={handleActionError}
          />
        )}

        {!job.errand && (!!job.items_summary || !!job.description || hasCargo(job.cargo)) && (
          <Card3D style={styles.block} padding={spacing.lg}>
            <CardHead icon="receipt" title="รายการ" />
            {/* ของที่ต้องส่ง + รูป + น้ำหนัก/ค่าของหนัก (2026-12-20) · ไม่มีรายการ = ข้อความสรุปแบบเดิม */}
            {!hasCargoItems(job.cargo) && (!!job.items_summary || !!job.description) && (
              <Text style={[typography.body, { color: colors.text }]}>{job.items_summary || job.description}</Text>
            )}
            {hasCargo(job.cargo) && <JobCargoList cargo={job.cargo} />}
          </Card3D>
        )}

        <TourTarget id="rider.app.job.fees">
          <Card3D variant="inset" style={styles.block} padding={spacing.lg}>
            <CardHead icon="coins" title="ค่าส่งงานนี้" tone="gold" />
            <View style={styles.feeRow}>
              <Text style={[typography.bodySm, { color: colors.textMuted }]}>ค่าส่งรวม</Text>
              <PriceText amount={job.total_fee} size="sm" />
            </View>
            {job.platform_fee > 0 && (
              <View style={styles.feeRow}>
                <Text style={[typography.bodySm, { color: colors.textMuted }]}>ค่าบริการระบบ</Text>
                <PriceText amount={-job.platform_fee} size="sm" tone="muted" />
              </View>
            )}
            {shopBonus > 0 && (
              <View style={styles.feeRow}>
                <Text style={[typography.bodySm, { color: colors.textMuted }]}>โบนัสจากร้าน (ได้เต็ม)</Text>
                <PriceText amount={shopBonus} size="sm" tone="success" signed />
              </View>
            )}
            <View style={[styles.feeRow, styles.feeTotal, { borderTopColor: colors.divider }]}>
              <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>
                {halfFee > 0
                  ? 'ยอดเต็มถ้าส่งสำเร็จ'
                  : unpaidLabel
                    ? `ยอดของงาน (${unpaidLabel})`
                    : 'คุณได้รับ'}
              </Text>
              <PriceText amount={riderTotal} size={halfFee > 0 ? 'sm' : 'lg'} tone={halfFee > 0 ? 'muted' : 'gold'} />
            </View>
            {halfFee > 0 && (
              <View style={styles.feeRow}>
                <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>ได้ค่าวิ่งครึ่งหนึ่ง (เข้ากระเป๋าแล้ว)</Text>
                <PriceText amount={halfFee} size="lg" tone="success" />
              </View>
            )}
            {handoverRequired && !job.is_cod && (
              <View style={styles.inlineRow}>
                <Icon name="lock" size={14} color={colors.textMuted} />
                <Text style={[typography.caption, styles.flex, { color: colors.textMuted }]}>
                  ลูกค้าจ่ายแล้ว เงินพักไว้ในระบบ จ่ายให้คุณเมื่อส่งมอบของสำเร็จ
                </Text>
              </View>
            )}
          </Card3D>
        </TourTarget>

        {/* ---------- รูปหลักฐาน ---------- */}
        {proofPhotos.length > 0 && (
          <Card3D style={styles.block} padding={spacing.lg}>
            <CardHead icon="camera" title="รูปหลักฐาน" />
            <View style={styles.photoRow}>
              {proofPhotos.map((p) => (
                <View key={p.key} style={styles.proofItem}>
                  <Image
                    source={{ uri: p.uri as string }}
                    style={[styles.proof, { backgroundColor: colors.inset, borderColor: colors.border }]}
                    contentFit="cover"
                    accessibilityLabel={`รูป${p.label}`}
                  />
                  <Text style={[typography.caption, { color: colors.textMuted }]}>{p.label}</Text>
                </View>
              ))}
            </View>
          </Card3D>
        )}

        {/* ---------- สถานะการแชร์ตำแหน่ง ---------- */}
        {active && trackingMode !== null && (
          <TourTarget id="rider.app.job.tracking">
            <Card3D variant="inset" style={styles.block} padding={spacing.md}>
              {trackingMode === 'background' ? (
                <View style={styles.trackRow}>
                  <IconTile icon="broadcast" tone="success" size={36} />
                  <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>
                    กำลังแชร์ตำแหน่งให้ลูกค้า (ทำงานแม้ปิดหน้าจอ) · หยุดเองเมื่อจบงาน
                  </Text>
                </View>
              ) : trackingMode === 'foreground' ? (
                <>
                  <View style={styles.trackRow}>
                    <IconTile icon="broadcast" tone="warning" size={36} />
                    <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>
                      แชร์ตำแหน่งเฉพาะตอนเปิดแอปไว้ — ถ้าปิดหน้าจอหรือสลับไปแอปอื่น ตำแหน่งจะหยุดส่ง
                      และถ้าหยุดส่งนานก่อนรับของ ระบบจะคืนงานนี้ให้ไรเดอร์คนอื่น
                    </Text>
                  </View>
                  <Button3D
                    title="ให้ติดตามต่อแม้ปิดหน้าจอ"
                    icon="broadcast"
                    size="sm"
                    variant="secondary"
                    onPress={upgradeToBackground}
                    style={styles.gapTop}
                  />
                </>
              ) : trackingMode === 'none' ? (
                <>
                  <View style={styles.trackRow}>
                    <IconTile icon="warning" tone="danger" size={36} />
                    <Text style={[typography.bodySm, styles.flex, { color: colors.danger }]}>
                      ยังไม่ได้แชร์ตำแหน่ง ลูกค้าจะไม่เห็นว่าคุณอยู่ไหน
                    </Text>
                  </View>
                  <Button3D title="อนุญาตตำแหน่ง" icon="map-pin" size="sm" onPress={enableLocation} style={styles.gapTop} />
                </>
              ) : null}
            </Card3D>
          </TourTarget>
        )}

        {/* ---------- คะแนน + รายงาน/บล็อก ผู้ซื้อและร้านของงานนี้ (เฉพาะงานของฉัน) ---------- */}
        {isMine && <PartyModerationPanel source="rider-job" sourceId={job.id} refreshKey={job.status} style={styles.block} />}

        {!!job.created_at && (
          <Text style={[typography.caption, styles.meta, { color: colors.textFaint }]}>
            สร้างงาน {formatThaiDateTime(job.created_at)} · {job.job_number}
          </Text>
        )}
      </TourScrollView>

      {/* ---------- แถบปุ่มด้านล่าง ---------- */}
      {showActionBar && (
        <View
          style={[
            styles.actionBar,
            { backgroundColor: colors.card, paddingBottom: Math.max(insets.bottom, spacing.md), borderTopColor: colors.divider },
            shadowStyle('lg', colors.shadowDark),
          ]}
        >
          {!!stepHint && (hasFlowButton || (isMine && !!job.errand && !finished)) && (
            <View style={styles.hintRow}>
              <Icon name="info" size={15} color={colors.goldDeep} weight="fill" />
              <Text style={[typography.caption, styles.hintText, { color: colors.textMuted }]}>{stepHint}</Text>
            </View>
          )}
          {!!primary && (
            <TourTarget id="rider.app.job.primary">
              <Button3D
                title={ACTION_LOOK[primary].title}
                icon={ACTION_LOOK[primary].icon}
                variant={ACTION_LOOK[primary].variant === 'ghost' ? 'primary' : ACTION_LOOK[primary].variant}
                size="lg"
                fullWidth
                {...barLoading(primary)}
                disabled={barDisabled(primary)}
                onPress={onAction(primary)}
              />
            </TourTarget>
          )}
          {!!secondary && (
            <TourTarget id="rider.app.job.secondary">
              <Button3D
                title={ACTION_LOOK[secondary].title}
                icon={ACTION_LOOK[secondary].icon}
                variant="secondary"
                fullWidth
                {...barLoading(secondary)}
                disabled={barDisabled(secondary)}
                onPress={onAction(secondary)}
                style={styles.gapTop}
              />
            </TourTarget>
          )}
          {hasSideActions && (
            <TourTarget id="rider.app.job.side" style={styles.sideRow}>
              {allowed.has('release') && (
                <TextAction icon="arrow-counter-clockwise" title="คืนงาน" onPress={onAction('release')} />
              )}
              {allowed.has('release') && allowed.has('fail') && (
                <View style={[styles.sideDivider, { backgroundColor: colors.divider }]} />
              )}
              {allowed.has('fail') && (
                <TextAction icon="warning" title="ส่งไม่สำเร็จ" onPress={onAction('fail')} color={colors.danger} />
              )}
            </TourTarget>
          )}
          {isMine && finished && !hasFlowButton && (
            <TourTarget id="rider.app.job.next-job">
              <Button3D
                title="หางานต่อ"
                icon="moped"
                size="lg"
                fullWidth
                onPress={() => router.replace('/rider-jobs' as never)}
              />
            </TourTarget>
          )}
          {!isMine && job.status === 'pending' && !hasFlowButton && (
            <Text style={[typography.caption, styles.hint, { color: colors.textMuted }]}>
              ตอนนี้ยังรับงานนี้ไม่ได้ — กดเริ่มรับงานที่หน้าไรเดอร์ก่อนนะ
            </Text>
          )}
        </View>
      )}

      {/* ---------- สแกน QR ที่ร้าน (รับของ) ---------- */}
      {isMine && (
        <RiderPickupScanSheet
          visible={pickupScanOpen}
          jobId={job.id}
          ensureLocation={flow.ensureForeground}
          onClose={() => setPickupScanOpen(false)}
          onPickedUp={handlePickedUpByScan}
          onJobChanged={handlePickupJobChanged}
        />
      )}

      {/* ---------- sheet: รับของแล้ว ---------- */}
      <RiderSheet
        visible={sheet === 'pickup'}
        icon="package"
        title="ได้ของครบแล้วใช่ไหม?"
        subtitle={
          job.errand
            ? 'ถ่ายรูปใบเสร็จพร้อมสินค้า ใช้เป็นหลักฐานรับค่าสินค้าคืน'
            : 'ถ่ายรูปของที่รับมาได้ (ไม่บังคับ) ช่วยยืนยันถ้ามีปัญหาภายหลัง'
        }
        busy={sheetBusy}
        onClose={closeSheet}
        footer={
          <>
            <Button3D
              title="ยืนยันรับของแล้ว"
              icon="check-circle"
              size="lg"
              fullWidth
              disabled={!!job.errand && !photoUri}
              onPress={submitPickup}
            />
            <Button3D title="ยังก่อน" variant="ghost" size="sm" onPress={closeSheet} disabled={sheetBusy} />
          </>
        }
      >
        <PhotoSlot
          uri={photoUri}
          label={job.errand ? 'ถ่ายรูปใบเสร็จและของ' : 'ถ่ายรูปของที่รับ'}
          required={!!job.errand}
          onTake={shootPhoto} onClear={() => setPhotoUri(null)} />
      </RiderSheet>

      {/* ---------- sheet: ส่งสำเร็จ ---------- */}
      <RiderSheet
        visible={sheet === 'deliver'}
        icon="check-circle"
        tone="success"
        title="ส่งของสำเร็จ"
        subtitle="ถ่ายรูปตอนส่งของให้ลูกค้าเป็นหลักฐาน"
        busy={sheetBusy}
        onClose={closeSheet}
        footer={
          <>
            <Button3D
              title="ยืนยันส่งสำเร็จ"
              icon="seal-check"
              variant="primary"
              size="lg"
              fullWidth
              disabled={!photoUri || (job.cod_amount > 0 && !codConfirmed)}
              loadingText="กำลังบันทึก..."
              onPress={submitDeliver}
            />
            <Button3D title="ยังก่อน" variant="ghost" size="sm" onPress={closeSheet} disabled={sheetBusy} />
          </>
        }
      >
        <PhotoSlot uri={photoUri} label="ถ่ายรูปส่งของ" required onTake={shootPhoto} />
        {job.cod_amount > 0 && (
          <Card3D
            onPress={() => setCodConfirmed((v) => !v)}
            variant={codConfirmed ? 'raised' : 'inset'}
            gradientBorder={codConfirmed ? gradients.success : false}
            padding={spacing.md}
            accessibilityLabel={`เก็บเงินสด ${formatBaht(job.cod_amount)} แล้ว`}
            accessibilityRole="checkbox"
            accessibilityState={{ checked: codConfirmed }}
          >
            <View style={styles.checkRow}>
              <View
                style={[
                  styles.checkbox,
                  {
                    borderColor: codConfirmed ? colors.success : colors.textFaint,
                    backgroundColor: codConfirmed ? colors.success : 'transparent',
                  },
                ]}
              >
                {codConfirmed && <Icon name="check" size={17} color={colors.textOnAccent} weight="bold" />}
              </View>
              <View style={styles.flex}>
                <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>
                  เก็บเงินสด {formatBaht(job.cod_amount)} แล้ว
                </Text>
                <Text style={[typography.caption, { color: colors.textMuted }]}>
                  ระบบจะหักยอดนำส่งจากกระเป๋าของคุณ พร้อมบันทึกรายได้ให้ทันที
                </Text>
              </View>
              <Icon name="money" size={22} color={codConfirmed ? colors.success : colors.warning} weight="fill" />
            </View>
          </Card3D>
        )}
        <FocusInput
          value={note}
          onChangeText={setNote}
          placeholder="หมายเหตุ (ไม่บังคับ) เช่น ฝากไว้กับ รปภ."
          maxLength={500}
          multiline
          accessibilityLabel="หมายเหตุการส่ง"
        />
      </RiderSheet>

      {/* ---------- sheet: ส่งไม่สำเร็จ ---------- */}
      <RiderSheet
        visible={sheet === 'fail'}
        icon="warning"
        tone="danger"
        title="ส่งไม่สำเร็จ"
        subtitle="เลือกเหตุผล ทีมงานจะติดต่อเพื่อจัดการต่อ"
        busy={sheetBusy}
        onClose={closeSheet}
        footer={
          <>
            <Button3D
              title="ยืนยันส่งไม่สำเร็จ"
              variant="danger"
              size="lg"
              fullWidth
              disabled={!failReason || (failReason === 'other' && note.trim().length < 3)}
              onPress={submitFail}
            />
            <Button3D title="กลับไปส่งต่อ" variant="ghost" size="sm" onPress={closeSheet} disabled={sheetBusy} />
          </>
        }
      >
        <View style={styles.chips}>
          {FAIL_REASONS.map((r) => (
            <Chip
              key={r.code}
              label={r.label}
              icon={r.icon}
              selected={failReason === r.code}
              tone="danger"
              onPress={() => setFailReason(r.code)}
            />
          ))}
        </View>
        <FocusInput
          value={note}
          onChangeText={setNote}
          placeholder={failReason === 'other' ? 'เล่ารายละเอียด (จำเป็น)' : 'รายละเอียดเพิ่มเติม (ไม่บังคับ)'}
          maxLength={1000}
          multiline
          accessibilityLabel="รายละเอียดที่ส่งไม่สำเร็จ"
        />
        <PhotoSlot uri={photoUri} label="ถ่ายรูปประกอบ" onTake={shootPhoto} onClear={() => setPhotoUri(null)} />
      </RiderSheet>

      {/* ---------- sheet: คืนงาน ---------- */}
      <RiderSheet
        visible={sheet === 'release'}
        icon="arrow-counter-clockwise"
        tone="warning"
        title="คืนงานนี้?"
        subtitle="ระบบจะหาไรเดอร์คนอื่นให้ คืนงานบ่อยอาจมีผลกับการรับงานครั้งถัดไป"
        busy={sheetBusy}
        onClose={closeSheet}
        footer={
          <>
            <Button3D
              title="ยืนยันคืนงาน"
              variant="danger"
              size="lg"
              fullWidth
              disabled={releaseReason === 'อื่นๆ' && note.trim().length < 3}
              onPress={submitRelease}
            />
            <Button3D title="ไม่คืนแล้ว" variant="ghost" size="sm" onPress={closeSheet} disabled={sheetBusy} />
          </>
        }
      >
        <View style={styles.chips}>
          {[...RELEASE_REASONS, 'อื่นๆ'].map((r) => (
            <Chip key={r} label={r} selected={releaseReason === r} onPress={() => setReleaseReason(r)} />
          ))}
        </View>
        {releaseReason === 'อื่นๆ' && (
          <FocusInput
            value={note}
            onChangeText={setNote}
            placeholder="บอกเหตุผลสั้นๆ"
            maxLength={255}
            accessibilityLabel="เหตุผลที่คืนงาน"
          />
        )}
      </RiderSheet>

      <JobCompleteCelebration
        visible={!!celebration}
        amount={celebration?.amount ?? 0}
        walletBalance={celebration?.walletBalance}
        settled={celebration?.settled}
        message={celebration?.message}
        jobNumber={celebration?.jobNumber}
        onNextJob={() => {
          setCelebration(null);
          router.replace('/rider-jobs' as never);
        }}
        onViewEarnings={() => {
          setCelebration(null);
          router.replace('/rider-earnings' as never);
        }}
        onClose={() => setCelebration(null)}
      />

      {flow.element}
    </Screen>
  );
}

const styles = StyleSheet.create({
  cargoPills: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.xs },
  flex: {
    flex: 1,
  },
  content: {
    paddingHorizontal: spacing.screen,
    paddingTop: spacing.md,
  },
  block: {
    marginBottom: spacing.lg,
  },
  gapTop: {
    marginTop: spacing.sm,
  },
  alignStart: {
    alignSelf: 'flex-start',
  },
  // ---------- ฮีโร่ ----------
  heroTop: {
    paddingHorizontal: spacing.lg + 2,
    paddingTop: spacing.lg + 2,
    paddingBottom: spacing.lg,
  },
  heroHead: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: spacing.sm,
  },
  heroStats: {
    flexDirection: 'row',
    marginTop: spacing.md,
    paddingTop: spacing.md,
    borderTopWidth: 1,
  },
  heroStat: {
    flex: 1,
    paddingHorizontal: spacing.sm,
    gap: 1,
  },
  progress: {
    borderTopWidth: 1,
    paddingTop: spacing.md,
    paddingBottom: spacing.lg,
    paddingHorizontal: spacing.sm,
  },
  progressHead: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    paddingHorizontal: spacing.sm + 2,
    marginBottom: spacing.md,
  },
  stepsRow: {
    flexDirection: 'row',
  },
  stepCol: {
    flex: 1,
    alignItems: 'center',
  },
  stepTrack: {
    alignSelf: 'stretch',
    height: STEP_CIRCLE,
    alignItems: 'center',
    justifyContent: 'center',
  },
  stepLines: {
    position: 'absolute',
    left: 0,
    right: 0,
    top: STEP_CIRCLE / 2 - 1,
    height: 2,
    flexDirection: 'row',
  },
  stepCircle: {
    width: STEP_CIRCLE,
    height: STEP_CIRCLE,
    borderRadius: STEP_CIRCLE / 2,
    alignItems: 'center',
    justifyContent: 'center',
  },
  stepCircleActive: {
    borderWidth: 2,
  },
  stepCircleIdle: {
    borderWidth: 1,
  },
  stepLabel: {
    textAlign: 'center',
    marginTop: 6,
    paddingHorizontal: 2,
  },
  stepTime: {
    textAlign: 'center',
    fontVariant: ['tabular-nums'],
  },
  codBar: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: spacing.sm,
    paddingHorizontal: spacing.lg + 2,
    paddingVertical: spacing.md,
  },
  codLeft: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    flexShrink: 1,
  },
  // ---------- จุดรับ/ส่ง ----------
  stop: {
    flexDirection: 'row',
    gap: spacing.md,
  },
  stopRail: {
    width: 25,
    alignItems: 'center',
    paddingTop: 2,
  },
  stopLine: {
    flex: 1,
    marginTop: spacing.xs,
  },
  stopBodyGap: {
    paddingBottom: spacing.lg,
  },
  stopHead: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
  },
  stopLabelRow: {
    flexDirection: 'row',
    alignItems: 'center',
    flexWrap: 'wrap',
    gap: spacing.sm,
    marginBottom: 2,
  },
  stopActions: {
    flexDirection: 'row',
    gap: spacing.sm,
  },
  stopText: {
    marginTop: spacing.xs,
  },
  inlineRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 5,
    marginTop: spacing.sm,
  },
  noteBox: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
    borderRadius: radii.md,
    padding: spacing.md,
    marginTop: spacing.sm,
  },
  // ---------- การ์ดรายละเอียด ----------
  cardHead: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    marginBottom: spacing.md,
  },
  feeRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    paddingVertical: spacing.xs,
  },
  feeTotal: {
    borderTopWidth: 1,
    marginTop: spacing.xs,
    paddingTop: spacing.sm,
  },
  photoRow: {
    flexDirection: 'row',
    gap: spacing.sm,
  },
  proofItem: {
    flex: 1,
    gap: spacing.xs,
    alignItems: 'center',
  },
  proof: {
    width: '100%',
    aspectRatio: 1,
    borderRadius: radii.lg,
    borderWidth: 1,
  },
  trackRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  meta: {
    textAlign: 'center',
    marginTop: spacing.sm,
  },
  // ---------- แถบปุ่มท้ายจอ ----------
  actionBar: {
    position: 'absolute',
    left: 0,
    right: 0,
    bottom: 0,
    paddingHorizontal: spacing.screen,
    paddingTop: spacing.md,
    borderTopWidth: 1,
    borderTopLeftRadius: radii.xl,
    borderTopRightRadius: radii.xl,
  },
  hintRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 6,
    marginBottom: spacing.sm + 2,
    paddingHorizontal: spacing.sm,
  },
  hintText: {
    flexShrink: 1,
    textAlign: 'center',
  },
  hint: {
    textAlign: 'center',
    marginBottom: spacing.sm,
  },
  sideRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: spacing.md,
    marginTop: spacing.xs,
  },
  sideDivider: {
    width: 1,
    height: 18,
  },
  // ---------- sheet ----------
  photoWrap: {
    gap: spacing.sm,
  },
  photoFrame: {
    borderRadius: radii.lg,
    overflow: 'hidden',
  },
  photo: {
    width: '100%',
    height: 220,
  },
  photoBadge: {
    position: 'absolute',
    top: spacing.sm,
    right: spacing.sm,
    width: 26,
    height: 26,
    borderRadius: 13,
    borderWidth: 2,
    alignItems: 'center',
    justifyContent: 'center',
  },
  photoActions: {
    flexDirection: 'row',
    gap: spacing.sm,
    alignItems: 'center',
  },
  photoEmpty: {
    height: 176,
    borderRadius: radii.lg,
    borderWidth: 1.5,
    borderStyle: 'dashed',
    alignItems: 'center',
    justifyContent: 'center',
    gap: spacing.sm,
  },
  checkRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  checkbox: {
    width: 28,
    height: 28,
    borderRadius: 9,
    borderWidth: 2,
    alignItems: 'center',
    justifyContent: 'center',
  },
  chips: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
  },
});
