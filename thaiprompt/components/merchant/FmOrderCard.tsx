/**
 * FmOrderCard — การ์ดออเดอร์ตลาดไทยพร้อมฝั่งร้าน (รายการ + ตัวเลือก + หมายเหตุ + ปุ่มตามสถานะ)
 *
 * - แถบสีด้านซ้ายบอกสถานะ (ใหม่ = ส้ม, กำลังทำ = ทอง/ฟ้า, พร้อม = เขียว, ยกเลิก = แดง) + ป้ายสถานะพร้อมไอคอน
 * - ปุ่มแสดงตาม allowed_actions ที่ server ส่งมาเท่านั้น — ขั้นถัดไปเป็นปุ่มทองใหญ่ ยกเลิกเป็นปุ่มรองเล็ก
 * - onAction คืน Promise → ปุ่มหมุนโหลดและกันกดซ้ำให้เอง
 * - เรียกไรเดอร์ใหม่ (2026-12-18): พร้อมส่งแต่ไม่มีงานไรเดอร์ที่ดำเนินอยู่ (can_call_rider) → ข้อความ + ปุ่ม call_rider
 * - กดรับพร้อมบอกเวลา (2026-12-25): ปุ่มใหญ่ 10/15/20 นาทีแทนปุ่มรับ · กำลังทำ = นับถอยหลัง + ขอเวลาเพิ่ม + เรียกไรเดอร์ก่อน (PrepTime)
 * - กดตอนเน็ตหลุด (2026-12-25): แทนปุ่มด้วย "รอเน็ตกลับมา แล้วแอปส่งให้เอง" (services/actionQueue)
 * - สแกนรับของที่ร้าน (2026-12-17): ไรเดอร์รับงานแล้วยังไม่ได้รับของ → การ์ด "ให้ไรเดอร์สแกนรับของ" (RiderPickupQrCard)
 */

import React from 'react';
import { StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Image } from 'expo-image';
import { Button3D, Card3D, Icon, Pill, PriceText, formatBaht, type IconName } from '@/components/ui';
import { callPhone, openHttpsLink } from '@/components/shop';
import { fmImageUrl, type FmSellerAction, type FmSellerOrder } from '@/services/api/taladsodSellerApi';
import { useTheme, radii, spacing, toneColors, typography } from '@/theme';
import { TrainingBadgeSeal } from '@/components/badges/TrustSeals';
import { riderEtaText } from '@/components/rider/riderEtaText';
import { dropQueued, useQueuedAction } from '@/services/actionQueue';
import type { OrderCase } from '@/services/api/orderCasesApi';
import { OrderCaseLink } from './OrderCaseKit';
import { PREP_EXTEND_MINUTES, PrepStatus, PrepTimePicker, QueuedNotice } from './PrepTime';
import type { FmActionInput } from './useFmOrderActions';
import { PICKUP_QR_JOB_STATUSES, RiderPickupQrCard } from './RiderPickupQrCard';
import {
  FM_STATUS_ICON,
  FM_STATUS_LABEL,
  FM_STATUS_TONE,
  fmActionLook,
  fmRiderStatusText,
  sortFmActions,
  timeAgoTh,
} from './fmHelpers';

export interface FmOrderCardProps {
  order: FmSellerOrder;
  onAction: (order: FmSellerOrder, action: FmSellerAction, input?: FmActionInput) => unknown;
  /** ไฮไลต์ (มาจากแจ้งเตือน) */
  highlighted?: boolean;
  /** เวลาปัจจุบัน (ให้หน้าจอส่งมาเพื่อไม่ให้ทุกการ์ดตั้งนาฬิกาเอง) */
  now?: number;
  /** ไรเดอร์สแกนรับของสำเร็จ → หน้าจอโหลดรายการใหม่ */
  onRiderPickedUp?: () => void;
  /** เรื่องที่แอดมินตรวจของออเดอร์นี้ (ไม่มี = ไม่แสดงลิงก์) */
  orderCase?: OrderCase | null;
}

/** แถวข้อมูลเล็ก: ไอคอนเส้น + ข้อความ (+ ตราต่อท้ายข้อความ) (+ ปุ่มด้านขวา) · lines = 0 → ไม่จำกัดบรรทัด */
const MetaRow: React.FC<{
  icon: IconName;
  color: string;
  children: React.ReactNode;
  right?: React.ReactNode;
  lines?: number;
  badge?: React.ReactNode;
}> = ({ icon, color, children, right, lines = 1, badge }) => (
  <View style={styles.metaRow}>
    <Icon name={icon} size={16} color={color} style={styles.metaIcon} />
    {badge ? (
      <View style={[styles.flex, styles.badgeRow]}>
        <Text style={[typography.bodySm, styles.shrink, { color }]} numberOfLines={lines > 0 ? lines : undefined}>
          {children}
        </Text>
        {badge}
      </View>
    ) : (
      <Text style={[typography.bodySm, styles.flex, { color }]} numberOfLines={lines > 0 ? lines : undefined}>
        {children}
      </Text>
    )}
    {right}
  </View>
);

export const FmOrderCard: React.FC<FmOrderCardProps> = ({
  order,
  onAction,
  highlighted = false,
  now,
  onRiderPickedUp,
  orderCase,
}) => {
  const { colors } = useTheme();
  const status = order.order_status;
  const tone = FM_STATUS_TONE[status] || 'neutral';
  const t = toneColors(tone, colors);
  const actions = sortFmActions(order.allowed_actions);
  // ปุ่มที่กดไว้ตอนเน็ตหลุดยังรอส่ง → ซ่อนปุ่มสถานะ (กดซ้อนจะเรียงผิดขั้น)
  const queued = useQueuedAction('fm_order', order.id);
  // รอรับ หรือรับไปแล้วแบบไม่บอกเวลา (เว็บ/LINE) → ให้กดเลือกเวลาทำแทนปุ่มเดิม
  const askPrep = order.supports_prep_time && (actions.includes('accept') || (actions.includes('prepare') && !order.prep_due_at));
  const primary = queued ? [] : actions.filter((a) => a !== 'cancel' && !(askPrep && (a === 'accept' || a === 'prepare')));
  const canCancel = !queued && actions.includes('cancel');
  const isCod = order.payment_method === 'cod';
  const riderEta = riderEtaText(order.rider_job, 'shop');

  return (
    <Card3D
      padding={0}
      radius={radii.xl}
      shadow="md"
      gradientBorder={highlighted}
      style={styles.card}
      contentStyle={styles.clip}
      accessibilityLabel={`ออเดอร์ ${order.order_number} ${order.status_label || FM_STATUS_LABEL[status]}`}
    >
      {/* แถบสีสถานะด้านซ้าย */}
      <View style={[styles.stripe, { backgroundColor: t.fg }]} />
      <View style={styles.body}>
        {/* ---------- หัว ---------- */}
        <View style={styles.headRow}>
          <View style={styles.flex}>
            {/* เลขออเดอร์ต้องเห็นครบ (จอแคบ = ย่อฟอนต์แทนการตัดท้าย) */}
            <Text style={[typography.h3, { color: colors.textStrong }]} numberOfLines={1} adjustsFontSizeToFit minimumFontScale={0.8}>
              {order.order_number}
            </Text>
            <View style={styles.timeRow}>
              <Icon name="clock" size={13} color={colors.textFaint} />
              <Text style={[typography.caption, { color: colors.textFaint }]}>{timeAgoTh(order.created_at, now)}</Text>
            </View>
          </View>
          <Pill
            label={order.status_label || FM_STATUS_LABEL[status] || status}
            icon={FM_STATUS_ICON[status]}
            tone={tone}
            size="md"
          />
        </View>

        <View style={styles.pills}>
          <Pill
            label={order.delivery_type === 'rider' ? 'ส่งด้วยไรเดอร์' : 'ลูกค้ามารับเอง'}
            icon={order.delivery_type === 'rider' ? 'moped' : 'storefront'}
            tone={order.delivery_type === 'rider' ? 'info' : 'neutral'}
          />
          <Pill
            label={isCod ? 'เก็บเงินปลายทาง' : order.payment_status_label || 'จ่ายแล้ว'}
            icon={isCod ? 'money' : 'wallet'}
            tone={isCod ? 'warning' : 'success'}
          />
        </View>

        {/* ---------- รายการ ---------- */}
        <View style={[styles.items, { borderColor: colors.divider }]}>
          {order.items.length === 0 ? (
            <Text style={[typography.body, { color: colors.text }]}>{order.items_summary || 'รายการสินค้า'}</Text>
          ) : (
            order.items.map((item) => {
              const img = fmImageUrl(item.image_url);
              return (
                <View key={item.id || `${item.listing_id}-${item.title}`} style={styles.itemRow}>
                  {img ? (
                    <Image source={{ uri: img }} style={[styles.thumb, { backgroundColor: colors.inset }]} contentFit="cover" />
                  ) : (
                    <View style={[styles.thumb, styles.center, { backgroundColor: colors.inset }]}>
                      <Icon name="basket" size={22} color={colors.textFaint} />
                    </View>
                  )}
                  <View style={styles.flex}>
                    <View style={styles.titleRow}>
                      <View style={[styles.qty, { backgroundColor: colors.goldSoft }]}>
                        <Text style={[typography.micro, { color: colors.goldDeep }]}>{item.quantity}×</Text>
                      </View>
                      <Text style={[typography.bodyStrong, styles.flex, { color: colors.textStrong }]} numberOfLines={2}>
                        {item.title}
                      </Text>
                    </View>
                    {!!item.options_label && (
                      <View style={styles.subRow}>
                        <Icon name="plus" size={12} color={colors.textMuted} weight="bold" />
                        <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>{item.options_label}</Text>
                      </View>
                    )}
                    {!!item.note && (
                      <View style={styles.subRow}>
                        <Icon name="note-pencil" size={13} color={colors.warning} />
                        <Text style={[typography.bodySm, styles.flex, { color: colors.warning }]}>{item.note}</Text>
                      </View>
                    )}
                  </View>
                  <PriceText amount={item.line_total} size="sm" tone="strong" />
                </View>
              );
            })
          )}
        </View>

        {/* ---------- ลูกค้า / การจัดส่ง ---------- */}
        {(!!order.buyer ||
          (order.delivery_type === 'rider' && !!order.delivery_address) ||
          !!order.delivery_notes ||
          !!order.rider_job ||
          (status === 'cancelled' && !!order.cancel_reason)) && (
          <View style={[styles.metaBox, { borderTopColor: colors.divider }]}>
            {!!order.buyer && (
              <MetaRow
                icon="user"
                color={colors.text}
                badge={
                  order.buyer.training_badge ? (
                    <TrainingBadgeSeal value={order.buyer.training_badge} role="buyer" size={15} compact />
                  ) : undefined
                }
                right={
                  order.buyer.phone ? (
                    <Button3D
                      title="โทร"
                      icon="phone"
                      size="sm"
                      variant="secondary"
                      onPress={() => callPhone(order.buyer?.phone)}
                    />
                  ) : null
                }
              >
                {order.buyer.name}
              </MetaRow>
            )}
            {order.delivery_type === 'rider' && !!order.delivery_address && (
              <MetaRow icon="map-pin" color={colors.textMuted} lines={2}>
                {order.delivery_address}
              </MetaRow>
            )}
            {!!order.delivery_notes && (
              <MetaRow icon="chat-circle-dots" color={colors.warning} lines={3}>
                {order.delivery_notes}
              </MetaRow>
            )}
            {!!order.rider_job && (
              <MetaRow
                icon="moped"
                color={colors.info}
              >
                {fmRiderStatusText(order.rider_job.status, order.rider_job.status_label)}
                {order.rider_job.rider_name ? ` · ${order.rider_job.rider_name}` : ''}
              </MetaRow>
            )}
            {/* ถึงร้าน/ถึงลูกค้าในกี่นาที — ตำแหน่งเก่าหรือ server รุ่นเก่า = ไม่แสดง */}
            {!!riderEta && (
              <MetaRow icon="clock" color={colors.success}>
                {riderEta}
              </MetaRow>
            )}
            {/* โทร + ติดตาม แสดงคู่กัน (เดิมปุ่มติดตามหายไปพอดีตอนไรเดอร์กำลังมา) */}
            {!!order.rider_job && (!!order.rider_job.rider_phone || !!order.rider_job.tracking_url) && (
              <View style={styles.riderButtons}>
                {!!order.rider_job.tracking_url && (
                  <Button3D
                    title="ติดตาม"
                    icon="map-trifold"
                    size="sm"
                    variant="secondary"
                    onPress={() => openHttpsLink(order.rider_job?.tracking_url, 'ติดตามไรเดอร์')}
                  />
                )}
                {!!order.rider_job.rider_phone && (
                  <Button3D
                    title="โทรหาไรเดอร์"
                    icon="phone"
                    size="sm"
                    variant="secondary"
                    onPress={() => callPhone(order.rider_job?.rider_phone)}
                  />
                )}
              </View>
            )}
            {status === 'cancelled' && !!order.cancel_reason && (
              <MetaRow icon="x-circle" color={colors.danger} lines={0}>
                เหตุผลที่ยกเลิก: {order.cancel_reason}
              </MetaRow>
            )}
          </View>
        )}

        <OrderCaseLink item={orderCase} style={styles.caseLink} />

        {/* ---------- ให้ไรเดอร์สแกนรับของ (ไรเดอร์รับงานแล้ว ยังไม่ได้รับของ) ---------- */}
        {order.delivery_type === 'rider' && !!order.rider_job && PICKUP_QR_JOB_STATUSES.includes(order.rider_job.status) && (
          <RiderPickupQrCard
            source="fresh-market"
            orderId={order.id}
            jobStatus={order.rider_job.status}
            onPickedUp={onRiderPickedUp}
            style={styles.pickupQr}
          />
        )}

        {/* ---------- ยอด ---------- */}
        <View style={[styles.totalRow, { backgroundColor: colors.inset }]}>
          <View style={styles.flex}>
            <Text style={[typography.caption, { color: colors.textMuted }]}>
              {isCod ? 'เก็บจากลูกค้า' : 'ยอดออเดอร์'}
              {order.delivery_fee > 0 ? ` (รวมค่าส่ง ${formatBaht(order.delivery_fee)})` : ''}
            </Text>
            <PriceText amount={order.grand_total || order.total_amount} size="lg" tone="strong" />
          </View>
          {(order.seller_net_final || order.order_status !== 'cancelled') && (
          <View style={styles.right}>
            <Text style={[typography.caption, { color: colors.textMuted }]}>
              {order.seller_net_final ? 'ร้านได้รับ' : 'ร้านจะได้รับ'}
            </Text>
            <PriceText amount={order.seller_net} size="md" tone="success" />
            {order.rider_bonus_amount + order.delivery_subsidy_amount > 0 && (
              <Text style={[typography.micro, { color: colors.textMuted }]}>
                หักค่าไรเดอร์ที่ร้านออก {formatBaht(order.rider_bonus_amount + order.delivery_subsidy_amount)} แล้ว
              </Text>
            )}
          </View>
          )}
        </View>

        {/* 💛 (2026-12-20) ลูกค้าล็อกไรเดอร์คนโปรด — ล็อกยังมีผล + ไรเดอร์ว่าง = ร้านเลือกคนอื่นไม่ได้ (server ตัดสิน) */}
        {!!order.customer_rider_lock && order.delivery_type === 'rider' && (
          <MetaRow icon="heart" color={order.customer_rider_lock.pick_disabled ? colors.warning : colors.textMuted} lines={0}>
            {`ลูกค้าเลือกไรเดอร์ ${order.customer_rider_lock.rider.display_name} · ${order.customer_rider_lock.status_label}${
              order.customer_rider_lock.pick_disabled ? ' — ร้านเลือกไรเดอร์คนอื่นไม่ได้' : ''
            }`}
          </MetaRow>
        )}

        {/* ---------- เวลาทำ ---------- */}
        <PrepStatus
          order={order}
          now={now}
          onExtend={() => onAction(order, 'extend_prep', { prepMinutes: PREP_EXTEND_MINUTES })}
          onCallRider={() => onAction(order, 'call_rider')}
          style={styles.block}
        />
        {!!queued && <QueuedNotice item={queued} onCancel={() => dropQueued('fm_order', order.id)} style={styles.block} />}
        {askPrep && !queued && (
          <View style={styles.block}>
            <PrepTimePicker
              title={actions.includes('accept') ? undefined : 'เริ่มทำ ใช้เวลากี่นาที'}
              onPick={(minutes) => onAction(order, 'accept', { prepMinutes: minutes })}
              onSkip={actions.includes('accept') ? () => onAction(order, 'accept') : () => onAction(order, 'prepare')}
              skipLabel={actions.includes('accept') ? undefined : 'เริ่มทำโดยไม่บอกเวลา'}
            />
          </View>
        )}

        {/* ---------- ปุ่ม ---------- */}
        {primary.length > 0 && (
          <View style={styles.actions}>
            {primary.map((action) => {
              const look = fmActionLook(action, order.delivery_type);
              return (
                <Button3D
                  key={action}
                  title={look.label}
                  icon={look.icon}
                  variant={look.variant}
                  size="lg"
                  fullWidth
                  onPress={() => onAction(order, action)}
                />
              );
            })}
          </View>
        )}
        {/* เรียกไรเดอร์ใหม่ (2026-12-18): เรียกไม่สำเร็จตอนกดพร้อมส่ง / งานถูกยกเลิกก่อนไรเดอร์รับของ */}
        {order.can_call_rider && !queued && (
          <View style={[styles.callRider, { backgroundColor: colors.inset, borderColor: colors.border }]}>
            <View style={styles.metaRow}>
              <Icon name="warning-circle" size={16} color={colors.warning} weight="fill" style={styles.metaIcon} />
              <Text style={[typography.bodySm, styles.flex, { color: colors.textStrong }]}>
                ออเดอร์นี้ยังไม่มีไรเดอร์มารับของ กดเรียกไรเดอร์ใหม่ได้เลย ถ้ายังเรียกไม่สำเร็จ ระบบจะแจ้งสาเหตุในแจ้งเตือนของร้าน
              </Text>
            </View>
            <Button3D
              title={fmActionLook('call_rider', order.delivery_type).label}
              icon={fmActionLook('call_rider', order.delivery_type).icon}
              variant="primary"
              size="lg"
              fullWidth
              onPress={() => onAction(order, 'call_rider')}
            />
          </View>
        )}
        {/* ขนาดของ + โบนัส (2026-12-16): งานรอไรเดอร์อยู่ → ร้านเพิ่มโบนัสได้ (server ไม่ใส่ใน allowed_actions — ดูจาก rider_boost.job_open) */}
        {!!order.rider_boost?.job_open && (
          <Button3D
            title={fmActionLook('boost_rider', order.delivery_type).label}
            icon="coins"
            variant="secondary"
            size="md"
            fullWidth
            onPress={() => onAction(order, 'boost_rider')}
            style={styles.cancel}
          />
        )}
        {canCancel && (
          <Button3D
            title="ยกเลิกออเดอร์"
            icon={<Icon name="x-circle" size={16} color={colors.danger} />}
            variant="secondary"
            size="sm"
            onPress={() => onAction(order, 'cancel')}
            style={styles.cancel}
            textStyle={{ color: colors.danger }}
          />
        )}
      </View>
    </Card3D>
  );
};

const styles = StyleSheet.create({
  riderButtons: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
  },
  callRider: {
    gap: spacing.sm,
    marginTop: spacing.md,
    padding: spacing.md,
    borderRadius: radii.lg,
    borderWidth: 1,
  },
  card: {
    marginBottom: spacing.md,
  },
  clip: {
    overflow: 'hidden',
  },
  stripe: {
    position: 'absolute',
    left: 0,
    top: 0,
    bottom: 0,
    width: 5,
  },
  body: {
    padding: spacing.lg,
    paddingLeft: spacing.lg + 5,
  },
  flex: {
    flex: 1,
  },
  shrink: {
    flexShrink: 1,
  },
  badgeRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
  },
  center: {
    alignItems: 'center',
    justifyContent: 'center',
  },
  headRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
  },
  timeRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    marginTop: 1,
  },
  pills: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.xs,
    marginTop: spacing.md,
  },
  items: {
    marginTop: spacing.md,
    paddingTop: spacing.md,
    borderTopWidth: 1,
    gap: spacing.md,
  },
  itemRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.md,
  },
  thumb: {
    width: 48,
    height: 48,
    borderRadius: 12,
  },
  titleRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 6,
  },
  qty: {
    minWidth: 26,
    height: 20,
    borderRadius: 6,
    paddingHorizontal: 5,
    marginTop: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  subRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 5,
    marginTop: 3,
  },
  caseLink: {
    marginTop: spacing.md,
  },
  block: {
    marginTop: spacing.md,
  },
  pickupQr: {
    marginTop: spacing.md,
    marginBottom: 0,
  },
  metaBox: {
    marginTop: spacing.md,
    paddingTop: spacing.sm,
    borderTopWidth: 1,
    gap: spacing.xs,
  },
  metaRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    minHeight: 32,
  },
  metaIcon: {
    marginTop: 1,
  },
  totalRow: {
    flexDirection: 'row',
    alignItems: 'flex-end',
    marginTop: spacing.md,
    borderRadius: radii.md,
    paddingVertical: spacing.sm,
    paddingHorizontal: spacing.md,
  },
  right: {
    alignItems: 'flex-end',
  },
  actions: {
    marginTop: spacing.md,
    gap: spacing.sm,
  },
  cancel: {
    alignSelf: 'center',
    marginTop: spacing.md,
  },
});

export default FmOrderCard;
