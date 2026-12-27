/**
 * 💬📞 ปุ่ม "แชท & โทรในระบบ" บนหน้าออเดอร์ (ผู้ซื้อ · ร้าน · ไรเดอร์)
 *
 * ถามป้าย GET /order-chat/{type}/{id}/badge ตอนหน้าได้โฟกัส + ทุก 20 วินาที
 * - ไม่ใช่ผู้ร่วมห้อง / ออเดอร์ไม่มีห้อง (เช่น ส่งพัสดุ) / ปิดระบบ / server รุ่นเก่า (404) = ไม่แสดงอะไรเลย
 * - มีสายเรียกเข้าหาฉัน = ปุ่มกลายเป็น "รับสาย" พาไปหน้าแชทพร้อมจอรับสาย
 */

import React, { useCallback, useRef, useState } from 'react';
import { AppState, Pressable, StyleSheet, View } from 'react-native';
import { router, useFocusEffect } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Icon, tapHaptic } from '@/components/ui';
import { getOrderChatBadge, orderChatNoun, type OrderChatBadge, type OrderChatType } from '@/services/api/orderChatApi';
import { radii, spacing, typography, useTheme, withAlpha } from '@/theme';

const POLL_MS = 20_000;

interface Props {
  type: OrderChatType;
  orderId: number;
}

export const OrderChatButton: React.FC<Props> = ({ type, orderId }) => {
  const { colors } = useTheme();
  const [badge, setBadge] = useState<OrderChatBadge | null>(null);
  const busy = useRef(false);

  const load = useCallback(async () => {
    if (!orderId || busy.current) return;
    busy.current = true;
    const res = await getOrderChatBadge(type, orderId);
    busy.current = false;
    if (res.success) setBadge(res.data);
  }, [type, orderId]);

  useFocusEffect(
    useCallback(() => {
      load();
      let timer: ReturnType<typeof setInterval> | null = setInterval(load, POLL_MS);
      const sub = AppState.addEventListener('change', (next) => {
        if (next === 'active') {
          load();
          if (!timer) timer = setInterval(load, POLL_MS);
        } else if (timer) {
          clearInterval(timer);
          timer = null;
        }
      });
      return () => {
        if (timer) clearInterval(timer);
        sub.remove();
      };
    }, [load])
  );

  if (!badge || !badge.available) return null;

  const incoming = badge.incoming_call && badge.incoming_call.order.type === type && badge.incoming_call.order.id === orderId
    ? badge.incoming_call
    : null;
  const tone = incoming ? colors.success : colors.navy;

  const open = () => {
    tapHaptic();
    router.push(
      (incoming ? `/order-chat/${type}/${orderId}?call=${incoming.id}` : `/order-chat/${type}/${orderId}`) as never
    );
  };

  return (
    <Pressable
      onPress={open}
      accessibilityRole="button"
      accessibilityLabel={incoming ? `สายเรียกเข้าจาก ${incoming.peer.name} แตะเพื่อรับสาย` : 'เปิดแชทและโทรในระบบ'}
      style={({ pressed }) => [
        styles.card,
        { backgroundColor: incoming ? withAlpha(tone, 0.1) : colors.card, borderColor: incoming ? withAlpha(tone, 0.35) : colors.border, opacity: pressed ? 0.85 : 1 },
      ]}
    >
      <View style={[styles.iconWrap, { backgroundColor: withAlpha(tone, 0.16) }]}>
        <Icon name={incoming ? 'phone' : 'chat-circle-dots'} size={24} color={tone} weight="fill" />
      </View>
      <View style={styles.flex}>
        <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>
          {incoming ? `สายเรียกเข้า · ${incoming.peer.role_label}` : 'แชท & โทรในระบบ'}
        </Text>
        <Text style={[typography.caption, { color: colors.textMuted }]} numberOfLines={2}>
          {incoming
            ? `${incoming.peer.name} กำลังโทรหาคุณ แตะเพื่อรับสาย`
            : badge.writable
              ? (type === 'service' ? 'คุยรายละเอียด ราคา และเวลานัด ส่งรูปหรือโทรผ่านเน็ต ไม่เสียค่าโทร' : 'คุยกับทุกฝ่ายในออเดอร์นี้ ส่งรูป ข้อความเสียง หรือโทรผ่านเน็ต ไม่เสียค่าโทร')
              : `${orderChatNoun(type)}นี้จบแล้ว เปิดดูข้อความเก่าได้`}
        </Text>
      </View>
      {badge.unread > 0 && !incoming ? (
        <View style={[styles.badge, { backgroundColor: colors.danger }]}>
          <Text style={[typography.micro, { color: colors.textOnAccent }]}>{badge.unread > 99 ? '99+' : badge.unread}</Text>
        </View>
      ) : (
        <Icon name="caret-right" size={18} color={colors.textMuted} />
      )}
    </Pressable>
  );
};

const styles = StyleSheet.create({
  card: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    padding: spacing.md,
    borderRadius: radii.lg,
    borderWidth: 1,
    marginVertical: spacing.sm,
    minHeight: 64,
  },
  iconWrap: { width: 44, height: 44, borderRadius: 22, alignItems: 'center', justifyContent: 'center' },
  flex: { flex: 1 },
  badge: { minWidth: 24, height: 24, borderRadius: 12, paddingHorizontal: 6, alignItems: 'center', justifyContent: 'center' },
});
