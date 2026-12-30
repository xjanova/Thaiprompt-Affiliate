/**
 * BoardOrderCard — การ์ดออเดอร์แบบย่อบนกระดานรวม (2026-12-25)
 *
 * อ่านจากระยะแขน: เลขท้ายออเดอร์ + รายการตัวใหญ่ · หมายเหตุตัวแดง · เวลาที่เหลือ · ปุ่มขั้นถัดไปปุ่มเดียว
 * ร้านตลาดไทยพร้อมกับร้าน e-commerce หน้าตาเดียวกัน ต่างกันที่ป้ายบอกร้าน
 */

import React, { useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { router } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, Icon, Pill, formatBaht, type IconName } from '@/components/ui';
import { callPhone } from '@/components/shop';
import { riderEtaText } from '@/components/rider/riderEtaText';
import { dropQueued, useQueuedAction, type QueuedKind } from '@/services/actionQueue';
import type { SellerOrderAction } from '@/services/api/merchantApi';
import type { BoardCard } from '@/services/api/sellerBoardApi';
import type { FmSellerAction, FmSellerOrder } from '@/services/api/taladsodSellerApi';
import { useTheme, radii, spacing, typography } from '@/theme';
import { fmActionLook, fmRiderStatusText, sortFmActions, timeAgoTh } from './fmHelpers';
import { PREP_EXTEND_MINUTES, PrepStatus, PrepTimePicker, QueuedNotice } from './PrepTime';
import { PICKUP_QR_JOB_STATUSES, RiderPickupQrCard } from './RiderPickupQrCard';
import type { FmActionInput } from './useFmOrderActions';
import { shopActionLook, nextShopAction } from './useShopOrderActions';

export interface BoardOrderCardProps {
  card: BoardCard;
  now: number;
  /** มาจากแจ้งเตือน */
  highlighted?: boolean;
  onFmAction: (order: FmSellerOrder, action: FmSellerAction, input?: FmActionInput) => unknown;
  onShopAction: (order: { id: number; order_number: string }, action: SellerOrderAction) => unknown;
  onRiderPickedUp: () => void;
}

/** เลขท้าย 4 ตัว — เรียกกันในครัว/กับไรเดอร์ */
export const shortOrderNo = (orderNumber: string): string => {
  const clean = orderNumber.replace(/[^0-9A-Za-z]/g, '');
  return clean.length > 4 ? `#${clean.slice(-4).toUpperCase()}` : `#${clean}`;
};

const DELIVERY: Record<string, { label: string; icon: IconName }> = {
  rider: { label: 'ไรเดอร์', icon: 'moped' },
  express: { label: 'ส่งของด่วน', icon: 'moped' },
  pickup: { label: 'มารับเอง', icon: 'storefront' },
  parcel: { label: 'ส่งพัสดุ', icon: 'package' },
};

interface CardView {
  orderNumber: string;
  createdAt: string | null;
  detailPath: string;
  delivery: string;
  codAmount: number | null;
  items: Array<{ key: string; name: string; quantity: number; options?: string | null; note?: string | null }>;
  note: string | null;
  rider: { status: string; label: string | null; name: string | null; phone: string | null; eta: unknown } | null;
  queueKind: QueuedKind;
}

const viewOf = (card: BoardCard): CardView => {
  if (card.source === 'fresh-market') {
    const o = card.order;
    const isCod = o.payment_method === 'cod';
    return {
      orderNumber: o.order_number,
      createdAt: o.created_at,
      detailPath: `/merchant/taladsod/orders?focus=${o.id}`,
      delivery: o.delivery_type,
      codAmount: isCod ? o.grand_total || o.total_amount : null,
      items:
        o.items.length > 0
          ? o.items.map((i) => ({ key: String(i.id || i.title), name: i.title, quantity: i.quantity, options: i.options_label, note: i.note }))
          : [{ key: 'summary', name: o.items_summary || 'รายการสินค้า', quantity: 0 }],
      note: o.delivery_notes,
      rider: o.rider_job
        ? { status: o.rider_job.status, label: o.rider_job.status_label ?? null, name: o.rider_job.rider_name, phone: o.rider_job.rider_phone, eta: o.rider_job }
        : null,
      queueKind: 'fm_order',
    };
  }
  const o = card.order;
  return {
    orderNumber: o.order_number,
    createdAt: o.created_at,
    detailPath: `/merchant/order/${o.id}`,
    delivery: o.delivery_method ?? 'parcel',
    codAmount: o.payment_method === 'cod' ? o.seller_total : null,
    items: o.items.map((i, index) => ({ key: `${index}-${i.name}`, name: i.name, quantity: i.quantity })),
    note: o.note,
    rider: o.rider
      ? { status: o.rider.status, label: o.rider.status_label, name: o.rider.rider_name, phone: o.rider.rider_phone, eta: o.rider }
      : null,
    queueKind: 'shop_order',
  };
};

export const BoardOrderCard: React.FC<BoardOrderCardProps> = ({
  card,
  now,
  highlighted = false,
  onFmAction,
  onShopAction,
  onRiderPickedUp,
}) => {
  const { colors } = useTheme();
  const view = viewOf(card);
  const [showQr, setShowQr] = useState(false);
  const queued = useQueuedAction(view.queueKind, card.order.id);
  const fm = card.source === 'fresh-market' ? card.order : null;
  const delivery = DELIVERY[view.delivery] ?? DELIVERY.parcel;
  const eta = view.rider ? riderEtaText(view.rider.eta, 'shop') : null;
  const canScan = !!view.rider && PICKUP_QR_JOB_STATUSES.includes(view.rider.status);

  // ---------- ปุ่มขั้นถัดไป ----------
  const fmActions = fm ? sortFmActions(fm.allowed_actions) : [];
  const askPrep = !!fm && fm.supports_prep_time && (fmActions.includes('accept') || (fmActions.includes('prepare') && !fm.prep_due_at));
  const fmNext = fm ? (fmActions.find((a) => a !== 'cancel') ?? (fm.can_call_rider ? 'call_rider' : null)) : null;
  const shopNext = card.source === 'shop' ? nextShopAction(card.order.allowed_actions) : null;

  const renderAction = () => {
    if (queued) return <QueuedNotice item={queued} onCancel={() => dropQueued(view.queueKind, card.order.id)} />;
    if (fm && askPrep) {
      const accepting = fmActions.includes('accept');
      return (
        <PrepTimePicker
          title={accepting ? undefined : 'เริ่มทำ ใช้เวลากี่นาที'}
          onPick={(minutes) => onFmAction(fm, 'accept', { prepMinutes: minutes })}
          onSkip={() => onFmAction(fm, accepting ? 'accept' : 'prepare')}
          skipLabel={accepting ? undefined : 'เริ่มทำโดยไม่บอกเวลา'}
        />
      );
    }
    if (fm && fmNext) {
      const look = fmActionLook(fmNext, fm.delivery_type);
      return <Button3D title={look.label} icon={look.icon} size="lg" fullWidth onPress={() => onFmAction(fm, fmNext)} />;
    }
    if (card.source === 'shop' && shopNext) {
      const look = shopActionLook(shopNext, card.order.delivery_method);
      return (
        <Button3D title={look?.label ?? 'ทำต่อ'} icon={look?.icon} size="lg" fullWidth onPress={() => onShopAction(card.order, shopNext)} />
      );
    }
    return null;
  };

  return (
    <Card3D
      padding={spacing.md}
      radius={radii.xl}
      shadow="sm"
      gradientBorder={highlighted}
      contentStyle={styles.body}
      style={styles.card}
      accessibilityLabel={`ออเดอร์ ${view.orderNumber}`}
    >
      <View style={styles.head}>
        <Text style={[typography.h2, { color: colors.textStrong }]}>{shortOrderNo(view.orderNumber)}</Text>
        <Text style={[typography.caption, styles.flex, { color: colors.textMuted }]} numberOfLines={1}>
          {timeAgoTh(view.createdAt, now)}
        </Text>
        <Button3D
          title="รายละเอียด"
          size="sm"
          variant="ghost"
          onPress={() => router.push(view.detailPath as never)}
          accessibilityLabel={`ดูรายละเอียดออเดอร์ ${view.orderNumber}`}
        />
      </View>

      <View style={styles.pills}>
        <Pill label={card.source === 'shop' ? 'ร้าน e-commerce' : 'ตลาดไทยพร้อม'} tone={card.source === 'shop' ? 'info' : 'gold'} />
        <Pill label={delivery.label} icon={delivery.icon} tone="neutral" />
        {view.codAmount !== null && <Pill label={`เก็บเงินสด ${formatBaht(view.codAmount)}`} icon="money" tone="warning" />}
      </View>

      <View style={styles.items}>
        {view.items.map((item) => (
          <View key={item.key}>
            <View style={styles.itemRow}>
              {item.quantity > 0 && <Text style={[typography.h3, styles.qty, { color: colors.goldDeep }]}>{item.quantity}×</Text>}
              <Text style={[typography.h3, styles.flex, { color: colors.textStrong }]}>{item.name}</Text>
            </View>
            {!!item.options && <Text style={[typography.body, styles.indent, { color: colors.text }]}>{item.options}</Text>}
            {!!item.note && <Text style={[typography.bodyStrong, styles.indent, { color: colors.danger }]}>{item.note}</Text>}
          </View>
        ))}
      </View>

      {!!view.note && (
        <View style={[styles.note, { backgroundColor: colors.dangerSoft }]}>
          <Icon name="note-pencil" size={18} color={colors.danger} />
          <Text style={[typography.bodyStrong, styles.flex, { color: colors.danger }]}>{view.note}</Text>
        </View>
      )}

      {!!fm && (
        <PrepStatus
          order={fm}
          now={now}
          onExtend={() => onFmAction(fm, 'extend_prep', { prepMinutes: PREP_EXTEND_MINUTES })}
          onCallRider={() => onFmAction(fm, 'call_rider')}
        />
      )}

      {!!view.rider && (
        <View style={styles.riderRow}>
          <Icon name="moped" size={18} color={colors.info} />
          <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>
            {eta ?? fmRiderStatusText(view.rider.status, view.rider.label)}
            {view.rider.name ? ` · ${view.rider.name}` : ''}
          </Text>
          {!!view.rider.phone && (
            <Button3D title="โทร" icon="phone" size="sm" variant="secondary" onPress={() => callPhone(view.rider?.phone)} />
          )}
        </View>
      )}

      {canScan &&
        (showQr ? (
          <RiderPickupQrCard source={card.source} orderId={card.order.id} jobStatus={view.rider?.status} onPickedUp={onRiderPickedUp} style={styles.qr} />
        ) : (
          <Button3D title="ไรเดอร์ถึงแล้ว เปิด QR ให้สแกน" icon="qr-code" variant="secondary" fullWidth onPress={() => setShowQr(true)} />
        ))}

      {renderAction()}

      {/* รับไม่ได้ (ของหมด) ต้องบอกเหตุผล — ร้าน e-commerce ทำในหน้ารายละเอียด */}
      {!!fm && !queued && card.column === 'new' && fmActions.includes('cancel') && (
        <Button3D title="ของหมด / ปฏิเสธ" variant="ghost" size="sm" onPress={() => onFmAction(fm, 'cancel')} style={styles.self} textStyle={{ color: colors.danger }} />
      )}
    </Card3D>
  );
};

const styles = StyleSheet.create({
  card: { marginBottom: spacing.md },
  body: { gap: spacing.sm },
  flex: { flex: 1 },
  self: { alignSelf: 'center' },
  head: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm },
  pills: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.xs },
  items: { gap: spacing.xs },
  itemRow: { flexDirection: 'row', gap: spacing.sm },
  qty: { minWidth: 28 },
  indent: { marginLeft: 28 + spacing.sm },
  note: { flexDirection: 'row', gap: spacing.sm, padding: spacing.sm, borderRadius: radii.md },
  riderRow: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm },
  qr: { marginBottom: 0 },
});

export default BoardOrderCard;
