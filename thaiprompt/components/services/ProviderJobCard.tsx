/**
 * การ์ดงานของช่าง (รายการงานใหม่ / กำลังทำ / ประวัติ)
 */

import React, { useEffect, useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Card3D, Icon, Pill, PriceText } from '@/components/ui';
import { CategoryBadge } from './ServiceKit';
import { useTheme, spacing, radii, typography } from '@/theme';
import type { ProviderJob } from '@/services/api/providerApi';
import { formatCountdown, formatDurationMinutes, formatThaiDateTimeShort, providerJobLabel, providerJobTone } from '@/utils/serviceBooking';

/** นับถอยหลังถึงเส้นตายตอบรับ (อัปเดตทุกวินาที เฉพาะเมื่อมี deadline) */
export const useCountdown = (deadline: string | null | undefined): string | null => {
  const [now, setNow] = useState(() => Date.now());
  useEffect(() => {
    if (!deadline) return undefined;
    const t = setInterval(() => setNow(Date.now()), 1000);
    return () => clearInterval(t);
  }, [deadline]);
  return formatCountdown(deadline, now);
};

export const ProviderJobCard: React.FC<{ job: ProviderJob; onPress: () => void }> = ({ job, onPress }) => {
  const { colors } = useTheme();
  const countdown = useCountdown(job.actions.can_accept ? job.response_deadline : null);
  const duration = formatDurationMinutes(job.duration_minutes);
  const area = job.location?.address;
  return (
    <Card3D onPress={onPress} padding={spacing.md} radius={radii.lg} style={styles.card} accessibilityLabel={`งาน ${job.booking_number}`}>
      <View style={styles.row}>
        <CategoryBadge name={job.service?.category?.name || job.service?.name || ''} icon={job.service?.category?.icon} color={job.service?.category?.color} size={44} />
        <View style={styles.flex}>
          <Text numberOfLines={1} style={[typography.bodyStrong, { color: colors.textStrong }]}>
            {job.job?.headline || job.service?.name || 'งานบริการ'}
          </Text>
          <Text style={[typography.caption, { color: colors.textMuted }]}>
            {job.job ? `${job.job.name} · ${job.job.when_text}` : `${formatThaiDateTimeShort(job.scheduled_at)}${duration ? ` · ${duration}` : ''}`}
          </Text>
        </View>
        {job.job ? (
          job.job.urgent ? <Pill label="ด่วน" tone="danger" icon="lightning" /> : null
        ) : (
          <View style={styles.money}>
            <PriceText amount={job.provider_earnings || job.total_amount} size="md" tone="gold" bold />
            <Text style={[typography.micro, { color: colors.textMuted }]}>รายได้ของคุณ</Text>
          </View>
        )}
      </View>
      {!!area && (
        <View style={[styles.row, styles.gapTop]}>
          <Icon name="map-pin" size={15} color={colors.textMuted} />
          <Text numberOfLines={1} style={[typography.caption, styles.flex, { color: colors.text }]}>
            {area}
            {job.distance_km != null ? ` · ${job.distance_km.toFixed(1)} กม.` : ''}
          </Text>
        </View>
      )}
      <View style={[styles.row, styles.gapTop]}>
        <Pill label={providerJobLabel(job.status, job.status_text)} tone={providerJobTone(job.status)} />
        <View style={styles.flex} />
        {!!countdown && (
          <View style={[styles.countdown, { backgroundColor: colors.warningSoft }]}>
            <Icon name="timer" size={14} color={colors.warning} weight="fill" />
            <Text style={[typography.caption, { color: colors.warning }]}>ตอบรับภายใน {countdown}</Text>
          </View>
        )}
      </View>
    </Card3D>
  );
};

const styles = StyleSheet.create({
  flex: { flex: 1 },
  card: { marginBottom: spacing.md },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm + 2 },
  gapTop: { marginTop: spacing.sm },
  money: { alignItems: 'flex-end' },
  countdown: { flexDirection: 'row', alignItems: 'center', gap: 4, paddingHorizontal: spacing.sm, paddingVertical: 3, borderRadius: radii.sm },
});
