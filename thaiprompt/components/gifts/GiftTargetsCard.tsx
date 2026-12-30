/**
 * GiftTargetsCard — ปุ่ม "ให้ทิป / ส่งสติ๊กเกอร์" ต่อผู้รับแต่ละคนในออเดอร์ (ไรเดอร์ / ร้าน)
 *
 * - ถาม GET /gifts/targets?context_type=&context_id= — server ตัดสินว่าให้ทิปใครได้ (ว่าง/ผิดพลาด = ไม่แสดงอะไรเลย)
 * - refreshKey เปลี่ยน (เช่น สถานะออเดอร์เปลี่ยน) → ถามใหม่ เพราะสิทธิ์ให้ทิปมักเปิดหลังส่งของแล้ว
 * - กดปุ่ม → เปิด GiftSheet ของผู้รับคนนั้น (แท็บทิป หรือ สติ๊กเกอร์)
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import { Image } from 'expo-image';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, Icon } from '@/components/ui';
import {
  getGiftTargets,
  recipientRoleLabel,
  type GiftContextType,
  type GiftSend,
  type GiftTarget,
} from '@/services/api/giftsApi';
import { isFeatureEnabled } from '@/config/appConfig';
import { useTheme, radii, spacing, typography } from '@/theme';
import { GiftSheet, type GiftSheetTab } from './GiftSheet';

export interface GiftTargetsCardProps {
  contextType: GiftContextType;
  contextId: number;
  /** เปลี่ยนค่า = โหลดรายชื่อผู้รับใหม่ (ส่งสถานะออเดอร์มา) */
  refreshKey?: string | number | null;
  style?: StyleProp<ViewStyle>;
  onSent?: (gift: GiftSend) => void;
}

/** build Play เหลือแต่ทิป (สติ๊กเกอร์เป็นของดิจิทัล ต้องจ่ายผ่าน Play Billing) */
const digitalGifts = isFeatureEnabled('DIGITAL_GIFTS_ENABLED');

export const GiftTargetsCard: React.FC<GiftTargetsCardProps> = ({ contextType, contextId, refreshKey, style, onSent }) => {
  const { colors } = useTheme();
  const [targets, setTargets] = useState<GiftTarget[]>([]);
  const [open, setOpen] = useState<{ target: GiftTarget; tab: GiftSheetTab } | null>(null);
  const mountedRef = useRef(true);
  const seqRef = useRef(0);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const load = useCallback(async () => {
    if (!contextId) return;
    seqRef.current += 1;
    const seq = seqRef.current;
    const res = await getGiftTargets(contextType, contextId);
    if (!mountedRef.current || seq !== seqRef.current) return;
    // ผิดพลาด = เก็บของเดิมไว้ (ฟีเจอร์เสริม ไม่ต้องเตือนผู้ใช้)
    if (res.success) setTargets(res.data);
  }, [contextType, contextId]);

  useEffect(() => {
    load();
  }, [load, refreshKey]);

  if (targets.length === 0) return null;

  return (
    <>
      <Card3D padding={spacing.lg} radius={20} style={style}>
        <View style={styles.titleRow}>
          <View style={[styles.titleIcon, { backgroundColor: colors.goldSoft }]}>
            <Icon name="gift" size={20} color={colors.goldDeep} weight="fill" />
          </View>
          <View style={styles.flex}>
            <Text style={[typography.h3, { color: colors.textStrong }]}>{digitalGifts ? 'ขอบคุณด้วยทิปหรือสติ๊กเกอร์' : 'ขอบคุณด้วยทิป'}</Text>
            <Text style={[typography.caption, { color: colors.textMuted }]}>ส่งกำลังใจให้คนที่ดูแลออเดอร์นี้ (ตัดจากกระเป๋าเงิน)</Text>
          </View>
        </View>

        {targets.map((t) => (
          <View
            key={`${t.recipient_role}-${t.recipient_user_id}`}
            style={[styles.targetRow, { backgroundColor: colors.inset, borderColor: colors.border }]}
          >
            <View style={styles.person}>
              {t.avatar_url ? (
                <Image source={{ uri: t.avatar_url }} style={[styles.avatar, { backgroundColor: colors.card }]} contentFit="cover" />
              ) : (
                <View style={[styles.avatar, styles.center, { backgroundColor: colors.goldSoft }]}>
                  <Icon name={t.recipient_role === 'store' ? 'storefront' : t.recipient_role === 'rider' ? 'moped' : 'user'} size={20} color={colors.goldDeep} weight="fill" />
                </View>
              )}
              <View style={styles.flex}>
                <Text numberOfLines={1} style={[typography.bodyStrong, { color: colors.textStrong }]}>
                  {t.name}
                </Text>
                <Text style={[typography.caption, { color: colors.textMuted }]}>{recipientRoleLabel(t.recipient_role)}</Text>
              </View>
            </View>
            <View style={styles.buttons}>
              <Button3D
                title="ให้ทิป"
                icon="coins"
                size="sm"
                variant="secondary"
                onPress={() => setOpen({ target: t, tab: 'tip' })}
                style={styles.flex}
                accessibilityLabel={`ให้ทิป ${t.name}`}
              />
              {digitalGifts && (
                <Button3D
                  title="ส่งสติ๊กเกอร์"
                  icon="gift"
                  size="sm"
                  onPress={() => setOpen({ target: t, tab: 'sticker' })}
                  style={styles.flex}
                  accessibilityLabel={`ส่งสติ๊กเกอร์ให้ ${t.name}`}
                />
              )}
            </View>
          </View>
        ))}
      </Card3D>

      <GiftSheet
        visible={!!open}
        onClose={() => setOpen(null)}
        contextType={contextType}
        contextId={contextId}
        recipientRole={open?.target.recipient_role ?? 'rider'}
        recipientUserId={open?.target.recipient_user_id || undefined}
        recipientName={open?.target.name}
        initialTab={open?.tab ?? 'tip'}
        onSent={onSent}
      />
    </>
  );
};

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  center: {
    alignItems: 'center',
    justifyContent: 'center',
  },
  titleRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  titleIcon: {
    width: 40,
    height: 40,
    borderRadius: 13,
    alignItems: 'center',
    justifyContent: 'center',
  },
  targetRow: {
    marginTop: spacing.md,
    padding: spacing.md,
    borderRadius: radii.md,
    borderWidth: 1,
    gap: spacing.sm,
  },
  person: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
  },
  avatar: {
    width: 40,
    height: 40,
    borderRadius: 20,
  },
  buttons: {
    flexDirection: 'row',
    gap: spacing.sm,
  },
});

export default GiftTargetsCard;
