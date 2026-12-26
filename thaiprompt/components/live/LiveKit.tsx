/**
 * ชิ้นส่วนไลฟ์สดที่ใช้ร่วมกัน — การ์ดไลฟ์ (ปก + ป้าย LIVE + คนดู + ร้าน) และแถบ "กำลังไลฟ์" ในหน้าช้อป
 *
 * - การ์ดแตะแล้วไปหน้าดู /live/{id}
 * - แถบ LiveStrip โหลดเอง (GET /live) และซ่อนตัวเองเมื่อไม่มีไลฟ์ — ระบบไลฟ์ปิด = server ตอบว่าง = ไม่เห็นอะไร
 */

import React, { useCallback, useRef, useState } from 'react';
import { ScrollView, StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { router, useFocusEffect } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Card3D, Icon, SectionHeader, usePressGuard } from '@/components/ui';
import { formatThaiDateTime } from '@/components/shop';
import { getLiveLists, type LiveCard } from '@/services/api/liveApi';
import { useTheme, palette, radii, spacing, typography } from '@/theme';

/** ตัวเลขย่อ 1.2K */
export const compactCount = (n: number): string => {
  if (n >= 1_000_000) return `${+(n / 1_000_000).toFixed(1)}M`;
  if (n >= 1_000) return `${+(n / 1_000).toFixed(1)}K`;
  return String(Math.max(0, Math.round(n)));
};

/** ป้ายสถานะไลฟ์ (สีแดง = กำลังไลฟ์) */
export const LiveBadge: React.FC<{ status: string; style?: StyleProp<ViewStyle> }> = ({ status, style }) => {
  const { colors } = useTheme();
  const isLive = status === 'live';
  const label = isLive ? 'LIVE' : status === 'scheduled' ? 'เร็วๆ นี้' : 'ย้อนหลัง';
  return (
    <View style={[styles.badge, { backgroundColor: isLive ? colors.danger : 'rgba(0,0,0,0.55)' }, style]}>
      {isLive && <View style={[styles.dot, { backgroundColor: palette.white }]} />}
      <Text style={[typography.micro, styles.badgeText]}>{label}</Text>
    </View>
  );
};

export interface LiveCardTileProps {
  live: LiveCard;
  width?: number;
  style?: StyleProp<ViewStyle>;
}

export const LiveCardTile: React.FC<LiveCardTileProps> = ({ live, width, style }) => {
  const { colors } = useTheme();
  const { run: open } = usePressGuard(() => router.push(`/live/${live.id}` as never));
  const when =
    live.status === 'scheduled'
      ? live.scheduled_at
        ? `เริ่ม ${formatThaiDateTime(live.scheduled_at)}`
        : 'นัดไลฟ์ไว้'
      : live.status === 'live'
        ? `${compactCount(live.viewer_count)} คนดูอยู่`
        : live.ended_at
          ? `ไลฟ์เมื่อ ${formatThaiDateTime(live.ended_at, false)}`
          : 'ดูย้อนหลัง';

  return (
    <Card3D
      onPress={open}
      padding={0}
      radius={radii.xl}
      shadow="sm"
      style={[width ? { width } : null, style]}
      accessibilityLabel={`ไลฟ์ ${live.title} ของร้าน ${live.store?.name ?? ''}`}
    >
      <View style={[styles.cover, { backgroundColor: colors.navyFill }]}>
        {live.cover_image ? (
          <Image source={{ uri: live.cover_image }} style={StyleSheet.absoluteFill} contentFit="cover" transition={150} />
        ) : (
          <View style={[StyleSheet.absoluteFill, styles.center]}>
            <Icon name="broadcast" size={34} color={colors.goldLight} />
          </View>
        )}
        <LinearGradient colors={['transparent', 'rgba(0,0,0,0.6)']} style={styles.scrim} />
        <LiveBadge status={live.status} style={styles.badgePos} />
        <View style={styles.coverMeta}>
          <Icon name={live.status === 'live' ? 'eye' : 'clock'} size={13} color={palette.white} />
          <Text numberOfLines={1} style={[typography.micro, styles.coverMetaText]}>
            {when}
          </Text>
        </View>
      </View>
      <View style={styles.body}>
        <Text numberOfLines={2} style={[typography.bodyStrong, { color: colors.textStrong }]}>
          {live.title || 'ไลฟ์สด'}
        </Text>
        <View style={styles.storeRow}>
          {live.store?.logo ? (
            <Image source={{ uri: live.store.logo }} style={[styles.logo, { backgroundColor: colors.inset }]} contentFit="cover" />
          ) : (
            <Icon name="storefront" size={14} color={colors.textMuted} />
          )}
          <Text numberOfLines={1} style={[typography.caption, styles.flex, { color: colors.textMuted }]}>
            {live.store?.name ?? 'ร้านค้า'}
          </Text>
        </View>
      </View>
    </Card3D>
  );
};

/**
 * แถบ "กำลังไลฟ์" ในหน้าช้อป — โหลดทุกครั้งที่กลับมาที่หน้า (ไม่มีสปินเนอร์) · ไม่มีไลฟ์ = ไม่แสดง
 */
export const LiveStrip: React.FC<{ style?: StyleProp<ViewStyle>; bleedStyle?: StyleProp<ViewStyle> }> = ({ style, bleedStyle }) => {
  const [items, setItems] = useState<LiveCard[]>([]);
  const busyRef = useRef(false);

  useFocusEffect(
    useCallback(() => {
      let alive = true;
      if (!busyRef.current) {
        busyRef.current = true;
        getLiveLists()
          .then((res) => {
            if (!alive || !res.success) return;
            // กำลังไลฟ์ก่อน แล้วตามด้วยที่นัดไว้ (ย้อนหลังดูได้ในหน้ารวม)
            setItems([...res.data.live, ...res.data.upcoming].slice(0, 10));
          })
          .catch(() => {})
          .finally(() => {
            busyRef.current = false;
          });
      }
      return () => {
        alive = false;
      };
    }, [])
  );

  if (items.length === 0) return null;
  const liveCount = items.filter((i) => i.status === 'live').length;

  return (
    <View style={style}>
      <SectionHeader
        title={liveCount > 0 ? 'กำลังไลฟ์' : 'ไลฟ์เร็วๆ นี้'}
        subtitle="ซื้อของราคาพิเศษระหว่างไลฟ์"
        actionLabel="ดูทั้งหมด"
        onAction={() => router.push('/live' as never)}
      />
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.strip} style={bleedStyle}>
        {items.map((l) => (
          <LiveCardTile key={l.id} live={l} width={220} />
        ))}
      </ScrollView>
    </View>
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
  cover: {
    width: '100%',
    aspectRatio: 16 / 10,
    borderTopLeftRadius: radii.xl,
    borderTopRightRadius: radii.xl,
    overflow: 'hidden',
  },
  scrim: {
    position: 'absolute',
    left: 0,
    right: 0,
    bottom: 0,
    height: '55%',
  },
  badge: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    paddingHorizontal: 8,
    paddingVertical: 3,
    borderRadius: radii.sm,
  },
  badgePos: {
    position: 'absolute',
    top: spacing.sm,
    left: spacing.sm,
  },
  dot: {
    width: 6,
    height: 6,
    borderRadius: 3,
  },
  badgeText: {
    color: palette.white,
    fontWeight: '700',
  },
  coverMeta: {
    position: 'absolute',
    left: spacing.sm,
    right: spacing.sm,
    bottom: spacing.sm,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
  },
  coverMetaText: {
    color: palette.white,
    flex: 1,
  },
  body: {
    padding: spacing.md,
    gap: spacing.xs,
  },
  storeRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
  },
  logo: {
    width: 18,
    height: 18,
    borderRadius: 9,
  },
  strip: {
    gap: spacing.md,
    paddingHorizontal: spacing.screen,
    paddingVertical: spacing.sm,
  },
});
