/**
 * ใบประกาศของฉัน (ห้องเรียน) — GET /classroom/certificates
 *
 * - ใบละการ์ด: ชื่อหลักสูตร · ชื่อผู้รับ · วันที่ออก · คะแนน (ถ้ามี) · เลขที่ใบประกาศ
 * - "เปิดใบประกาศ" = หน้าตรวจสอบบนเว็บ (verify_url · https เท่านั้น) · "แชร์" = ส่งลิงก์ตรวจสอบ/เลขที่ให้คนอื่น
 * - server รุ่นเก่ายังไม่มีเส้นนี้ (404) → "ยังไม่เปิดให้บริการ"
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Linking, Share, StyleSheet, View } from 'react-native';
import { router, useFocusEffect } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, EmptyState, Icon, Screen } from '@/components/ui';
import { SkeletonCard } from '@/components/merchant/SkeletonBlock';
import { getLmsCertificates, type LmsCertificate } from '@/components/classroom/lmsApi';
import { formatThaiDateTime } from '@/components/shop/helpers';
import { useTheme, radii, spacing, typography } from '@/theme';

type LoadState =
  | { kind: 'loading' }
  | { kind: 'ready'; items: LmsCertificate[] }
  | { kind: 'unavailable' }
  | { kind: 'error'; message: string };

const shareCertificate = (cert: LmsCertificate) => {
  const lines = [`ใบประกาศนียบัตร "${cert.course_title}"`];
  if (cert.recipient_name) lines.push(`ผู้รับ: ${cert.recipient_name}`);
  lines.push(`เลขที่: ${cert.code}`);
  if (cert.verify_url) lines.push(`ตรวจสอบได้ที่ ${cert.verify_url}`);
  Share.share({ message: lines.join('\n'), title: cert.course_title }).catch(() => {});
};

const CertificateCard: React.FC<{ cert: LmsCertificate }> = ({ cert }) => {
  const { colors } = useTheme();
  const issued = formatThaiDateTime(cert.issued_at, false);
  return (
    <Card3D padding={spacing.lg} style={styles.card} gradientBorder accessibilityLabel={`ใบประกาศ ${cert.course_title} เลขที่ ${cert.code}`}>
      <View style={styles.row}>
        <View style={[styles.iconTile, { backgroundColor: colors.goldSoft }]}>
          <Icon name="certificate" size={26} color={colors.goldDeep} />
        </View>
        <View style={styles.flex}>
          <Text style={[typography.overline, { color: colors.goldDeep }]}>ใบประกาศนียบัตร</Text>
          <Text numberOfLines={3} style={[typography.h3, { color: colors.textStrong }]}>
            {cert.course_title}
          </Text>
        </View>
      </View>

      <View style={[styles.facts, { backgroundColor: colors.inset }]}>
        {!!cert.recipient_name && (
          <View style={styles.fact}>
            <Text style={[typography.caption, { color: colors.textMuted }]}>ผู้รับ</Text>
            <Text style={[typography.bodySm, styles.factValue, { color: colors.text }]}>{cert.recipient_name}</Text>
          </View>
        )}
        {!!issued && (
          <View style={styles.fact}>
            <Text style={[typography.caption, { color: colors.textMuted }]}>วันที่ออก</Text>
            <Text style={[typography.bodySm, styles.factValue, { color: colors.text }]}>{issued}</Text>
          </View>
        )}
        {cert.score !== null && cert.total !== null && cert.total > 0 && (
          <View style={styles.fact}>
            <Text style={[typography.caption, { color: colors.textMuted }]}>คะแนนสอบ</Text>
            <Text style={[typography.bodySm, styles.factValue, { color: colors.text }]}>
              {cert.score}/{cert.total}
            </Text>
          </View>
        )}
        <View style={styles.fact}>
          <Text style={[typography.caption, { color: colors.textMuted }]}>เลขที่</Text>
          <Text selectable style={[typography.bodyStrong, styles.factValue, styles.code, { color: colors.textStrong }]}>
            {cert.code}
          </Text>
        </View>
      </View>

      <View style={styles.actions}>
        {!!cert.verify_url && (
          <Button3D
            title="เปิดใบประกาศ"
            icon="arrow-square-out"
            size="sm"
            onPress={() => {
              if (cert.verify_url) Linking.openURL(cert.verify_url).catch(() => {});
            }}
            style={styles.flex}
            accessibilityHint="เปิดหน้าตรวจสอบใบประกาศบนเว็บไซต์"
          />
        )}
        <Button3D title="แชร์" icon="share-network" size="sm" variant="secondary" onPress={() => shareCertificate(cert)} style={styles.flex} />
      </View>
      {!!cert.course_id && (
        <Button3D
          title="ดูหลักสูตร"
          icon="book-open"
          size="sm"
          variant="ghost"
          onPress={() => router.push(`/classroom/${cert.course_id}` as never)}
          style={styles.courseLink}
        />
      )}
    </Card3D>
  );
};

export default function ClassroomCertificatesScreen() {
  const [state, setState] = useState<LoadState>({ kind: 'loading' });
  const [refreshing, setRefreshing] = useState(false);
  const mountedRef = useRef(true);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const load = useCallback(async () => {
    const res = await getLmsCertificates();
    if (!mountedRef.current) return;
    if (res.success) setState({ kind: 'ready', items: res.data });
    else if (res.status === 404) setState({ kind: 'unavailable' });
    else setState((prev) => (prev.kind === 'ready' ? prev : { kind: 'error', message: res.message }));
  }, []);

  useFocusEffect(
    useCallback(() => {
      load().catch(() => {});
    }, [load])
  );

  const onRefresh = async () => {
    setRefreshing(true);
    try {
      await load();
    } finally {
      if (mountedRef.current) setRefreshing(false);
    }
  };

  if (state.kind === 'loading') {
    return (
      <Screen title="ใบประกาศของฉัน">
        <View accessibilityLabel="กำลังโหลดใบประกาศ">
          <SkeletonCard lines={4} withTile style={styles.card} />
          <SkeletonCard lines={4} withTile style={styles.card} />
        </View>
      </Screen>
    );
  }

  if (state.kind === 'unavailable' || state.kind === 'error') {
    return (
      <Screen title="ใบประกาศของฉัน" scroll={false}>
        {state.kind === 'unavailable' ? (
          <EmptyState
            icon="certificate"
            title="ยังไม่เปิดให้บริการ"
            message="ระบบใบประกาศกำลังจะมาเร็วๆ นี้"
            actionLabel="กลับห้องเรียนเศรษฐี"
            onAction={() => router.back()}
          />
        ) : (
          <EmptyState variant="error" message={state.message} onAction={load} secondaryActionLabel="กลับ" onSecondaryAction={() => router.back()} />
        )}
      </Screen>
    );
  }

  return (
    <Screen title="ใบประกาศของฉัน" subtitle="ห้องเรียนเศรษฐี" refreshing={refreshing} onRefresh={onRefresh}>
      {state.items.length === 0 ? (
        <EmptyState
          compact
          icon="certificate"
          title="ยังไม่มีใบประกาศ"
          message="เรียนจบหลักสูตรที่มีใบประกาศ แล้วใบประกาศจะแสดงที่นี่"
          actionLabel="ไปเลือกหลักสูตร"
          onAction={() => router.back()}
        />
      ) : (
        state.items.map((cert) => <CertificateCard key={`${cert.id}-${cert.code}`} cert={cert} />)
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  card: {
    marginBottom: spacing.md,
  },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  iconTile: {
    width: 52,
    height: 52,
    borderRadius: 17,
    alignItems: 'center',
    justifyContent: 'center',
  },
  facts: {
    marginTop: spacing.md,
    padding: spacing.md,
    borderRadius: radii.md,
    gap: spacing.xs,
  },
  fact: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: spacing.md,
  },
  factValue: {
    flexShrink: 1,
    textAlign: 'right',
  },
  code: {
    letterSpacing: 0.5,
  },
  actions: {
    flexDirection: 'row',
    gap: spacing.sm,
    marginTop: spacing.md,
  },
  courseLink: {
    marginTop: spacing.sm,
    alignSelf: 'center',
  },
});
