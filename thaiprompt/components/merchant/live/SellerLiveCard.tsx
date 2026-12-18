/**
 * การ์ดไลฟ์ของร้าน (หน้ารายการไลฟ์ฝั่งผู้ขาย) + ป้ายสถานะไลฟ์ภาษาไทย
 *
 * แตะการ์ด → หน้าควบคุมไลฟ์ /merchant/live/{id}
 * บรรทัดเวลา: กำลังไลฟ์ = เริ่มกี่โมง + คนดูตอนนี้ · ยังไม่เริ่ม = เวลานัด · จบแล้ว = วันที่จบ
 */

import React from 'react';
import { StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import { router } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Card3D, Icon, Pill, usePressGuard } from '@/components/ui';
import { ThumbImage, formatThaiDateTime } from '@/components/shop';
import type { LiveCard } from '@/services/api/liveApi';
import { useTheme, radii, spacing, typography } from '@/theme';
import { formatClock, formatCount, liveStatusLabel, liveStatusTone } from './liveHelpers';

export const LiveStatusPill: React.FC<{ status: string; style?: StyleProp<ViewStyle> }> = ({ status, style }) => (
  <Pill
    label={liveStatusLabel(status)}
    tone={liveStatusTone(status)}
    icon={status === 'live' ? 'broadcast' : status === 'scheduled' ? 'clock' : undefined}
    style={style}
  />
);

export interface SellerLiveCardProps {
  live: LiveCard;
  style?: StyleProp<ViewStyle>;
}

export const SellerLiveCard: React.FC<SellerLiveCardProps> = ({ live, style }) => {
  const { colors } = useTheme();
  const { run: open } = usePressGuard(() => router.push(`/merchant/live/${live.id}` as never));

  const when =
    live.status === 'live'
      ? `เริ่ม ${formatClock(live.started_at)} น. · คนดูตอนนี้ ${formatCount(live.viewer_count)}`
      : live.status === 'scheduled'
        ? live.scheduled_at
          ? `นัดไลฟ์ ${formatThaiDateTime(live.scheduled_at)}`
          : 'ยังไม่ได้ตั้งเวลา — เริ่มได้ทุกเมื่อ'
        : live.ended_at
          ? `${live.status === 'cancelled' ? 'ยกเลิกเมื่อ' : 'จบเมื่อ'} ${formatThaiDateTime(live.ended_at)}`
          : liveStatusLabel(live.status);

  return (
    <Card3D
      onPress={open}
      padding={spacing.md}
      radius={radii.xl}
      shadow="sm"
      gradientBorder={live.status === 'live'}
      style={style}
      accessibilityLabel={`ไลฟ์ ${live.title} ${liveStatusLabel(live.status)} แตะเพื่อจัดการ`}
    >
      <View style={styles.row}>
        <View>
          <ThumbImage uri={live.cover_image} size={76} radius={18} />
          {live.status === 'live' && (
            <View style={[styles.liveDot, { backgroundColor: colors.danger, borderColor: colors.card }]} />
          )}
        </View>
        <View style={styles.body}>
          <Text numberOfLines={2} style={[typography.bodyStrong, { color: colors.textStrong }]}>
            {live.title || 'ไลฟ์สด'}
          </Text>
          <View style={styles.pillRow}>
            <LiveStatusPill status={live.status} />
          </View>
          <Text numberOfLines={1} style={[typography.caption, { color: colors.textMuted }]}>
            {when}
          </Text>
          {(live.status === 'live' || live.likes_count > 0) && (
            <View style={styles.stats}>
              <Icon name="heart" size={13} color={colors.textFaint} />
              <Text style={[typography.micro, { color: colors.textMuted }]}>{formatCount(live.likes_count)}</Text>
              {!live.comments_enabled && (
                <>
                  <Icon name="chat-circle-dots" size={13} color={colors.textFaint} />
                  <Text style={[typography.micro, { color: colors.textMuted }]}>ปิดคอมเมนต์</Text>
                </>
              )}
            </View>
          )}
        </View>
        <Icon name="caret-right" size={18} color={colors.textFaint} />
      </View>
    </Card3D>
  );
};

const styles = StyleSheet.create({
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  body: {
    flex: 1,
    gap: 3,
  },
  pillRow: {
    flexDirection: 'row',
  },
  stats: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
  },
  liveDot: {
    position: 'absolute',
    top: -3,
    right: -3,
    width: 14,
    height: 14,
    borderRadius: 7,
    borderWidth: 2,
  },
});
