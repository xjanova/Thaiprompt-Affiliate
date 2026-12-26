/**
 * ชิ้นส่วน UI ของคู่มือใช้งานทีละขั้น — ธีมรอยัล น้ำเงินกรมท่า-ทอง
 *
 * - GuideCard     : การ์ดคู่มือหนึ่งเล่มในหน้าห้องเรียน (ภาพปก · กลุ่มผู้ใช้ · จำนวนบท/ขั้นตอน)
 * - GuideStepCard : ขั้นตอนหนึ่งขั้น = ภาพหน้าจอจริง + กรอบหมายเลขชี้ปุ่ม/ช่อง + รายการคำอธิบาย
 *                   แตะรายการคำอธิบาย → กรอบบนภาพเน้น · แตะภาพ → ดูเต็มจอ
 * - GuideInviteCard : ป้ายลิงก์ "คู่มือ" วางในหน้าร้าน/ไรเดอร์ (ไม่มีคู่มือของกลุ่มนั้น = ไม่แสดง)
 */

import React, { useEffect, useState } from 'react';
import { Modal, Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { Image } from 'expo-image';
import { router } from 'expo-router';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Text } from '@/components/ui/Text';
import { Card3D, Icon, Pill, iconFromLegacy, type IconName } from '@/components/ui';
import { useTheme, radii, spacing, typography } from '@/theme';
import { GUIDE_ROLE_LABEL, getGuides, type GuideStep, type GuideSummary } from './guideApi';

// =====================================================
// การ์ดคู่มือ (หน้าห้องเรียน)
// =====================================================

export interface GuideCardProps {
  guide: GuideSummary;
  onPress: () => void;
  /** บทที่อ่านจบแล้ว (0–100) — ไม่ส่ง = ไม่แสดงแถบ */
  progressPct?: number;
}

export const GuideCard: React.FC<GuideCardProps> = ({ guide, onPress, progressPct }) => {
  const { colors } = useTheme();
  const roleName = GUIDE_ROLE_LABEL[guide.role];
  return (
    <Card3D
      onPress={onPress}
      padding={spacing.lg}
      style={styles.guideCard}
      accessibilityLabel={`คู่มือ ${guide.title} ${guide.chapter_count} บท ${guide.step_count} ขั้นตอน`}
      accessibilityHint="เปิดคู่มือทีละขั้น"
    >
      <View style={styles.guideTop}>
        {guide.cover_url ? (
          <Image source={{ uri: guide.cover_url }} style={[styles.cover, { backgroundColor: colors.inset }]} contentFit="cover" accessibilityIgnoresInvertColors />
        ) : (
          <View style={[styles.cover, styles.coverEmpty, { backgroundColor: colors.goldSoft }]}>
            <Icon name="book-open" size={28} color={colors.goldDeep} />
          </View>
        )}
        <View style={styles.flex}>
          <View style={styles.pillRow}>
            <Pill label="คู่มือใช้งาน" tone="gold" icon="book-open" />
            {!!roleName && <Pill label={roleName} />}
          </View>
          <Text numberOfLines={2} style={[typography.h3, styles.titleGap, { color: colors.textStrong }]}>
            {guide.title}
          </Text>
        </View>
      </View>
      {!!guide.summary && (
        <Text numberOfLines={2} style={[typography.bodySm, styles.gapTop, { color: colors.textMuted }]}>
          {guide.summary}
        </Text>
      )}
      <View style={[styles.metaRow, styles.gapTop]}>
        <Text style={[typography.caption, { color: colors.textMuted }]}>
          {guide.chapter_count} บท · {guide.step_count} ขั้นตอน · ไม่ต้องสอบ
        </Text>
        <Icon name="caret-right" size={16} color={colors.textFaint} />
      </View>
      {typeof progressPct === 'number' && progressPct > 0 && (
        <View style={[styles.track, styles.gapTop, { backgroundColor: colors.inset }]} accessibilityLabel={`อ่านแล้ว ${progressPct}%`}>
          <View style={[styles.fill, { width: `${Math.min(100, progressPct)}%`, backgroundColor: progressPct >= 100 ? colors.success : colors.gold }]} />
        </View>
      )}
    </Card3D>
  );
};

// =====================================================
// ขั้นตอนหนึ่งขั้น (ภาพ + กรอบชี้)
// =====================================================

/** ความสูงของภาพบนจอไม่เกินสัดส่วนนี้ของความกว้าง (ภาพมือถือสูงมาก — จำกัดไว้ แตะดูเต็มได้) */
const MAX_ASPECT = 1.9;

interface ShotProps {
  step: GuideStep;
  active: number | null;
  /** โหมดเต็มจอ: ไม่จำกัดความสูง */
  full?: boolean;
}

const Shot: React.FC<ShotProps> = ({ step, active, full = false }) => {
  const { colors } = useTheme();
  const ratio =
    step.image_width > 0 && step.image_height > 0 ? step.image_height / step.image_width : 2.16;
  const shown = full ? ratio : Math.min(ratio, MAX_ASPECT);
  const cropped = !full && ratio > MAX_ASPECT;
  return (
    <View style={[styles.shotFrame, { aspectRatio: 1 / shown, borderColor: colors.border, backgroundColor: colors.inset }]}>
      <Image
        source={{ uri: step.image_url as string }}
        style={styles.shotImg}
        contentFit="cover"
        contentPosition="top"
        transition={150}
        accessibilityIgnoresInvertColors
        accessibilityLabel={`ภาพหน้าจอจริง: ${step.title}`}
      />
      {step.marks.map((mark) => {
        if (!mark.box) return null;
        // ภาพถูกตัดท้าย (cropped): กรอบที่อยู่เกินส่วนที่เห็นไม่วาด (ยังอ่านได้จากรายการข้างล่าง/ดูเต็มจอ)
        const top = cropped ? (mark.box.y * ratio) / shown : mark.box.y;
        const height = cropped ? (mark.box.h * ratio) / shown : mark.box.h;
        if (top >= 100) return null;
        const on = active === mark.n;
        return (
          <View
            key={mark.n}
            pointerEvents="none"
            style={[
              styles.mark,
              {
                left: `${mark.box.x}%`,
                top: `${top}%`,
                width: `${mark.box.w}%`,
                height: `${Math.min(height, 100 - top)}%`,
                borderColor: on ? colors.gold : colors.danger,
                backgroundColor: on ? 'rgba(207,163,73,0.28)' : 'rgba(220,38,38,0.10)',
                borderWidth: on ? 3 : 2,
              },
            ]}
          >
            <View style={[styles.markNo, { backgroundColor: on ? colors.gold : colors.danger }]}>
              <Text style={[styles.markNoText, { color: on ? colors.textOnGold : colors.textOnAccent }]}>{mark.n}</Text>
            </View>
          </View>
        );
      })}
    </View>
  );
};

export interface GuideStepCardProps {
  step: GuideStep;
  /** เปิดหน้าจริงบนเว็บ (ไม่ส่ง = ไม่มีปุ่ม) */
  onOpenWeb?: (step: GuideStep) => void;
}

export const GuideStepCard: React.FC<GuideStepCardProps> = ({ step, onOpenWeb }) => {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();
  const [active, setActive] = useState<number | null>(null);
  const [zoom, setZoom] = useState(false);

  return (
    <Card3D padding={spacing.lg} style={styles.stepCard} accessibilityLabel={`ขั้นที่ ${step.number} ${step.title}`}>
      <View style={styles.pillRow}>
        <Pill label={`ขั้นที่ ${step.number}`} tone="gold" />
      </View>
      <Text style={[typography.h3, styles.titleGap, { color: colors.textStrong }]}>{step.title}</Text>
      {!!step.body && <Text style={[typography.body, styles.gapTop, { color: colors.text }]}>{step.body}</Text>}

      {!!step.image_url && (
        <>
          <Pressable
            onPress={() => setZoom(true)}
            style={styles.gapTop}
            accessibilityRole="imagebutton"
            accessibilityLabel={`ดูภาพหน้าจอเต็ม ขั้นที่ ${step.number}`}
            accessibilityHint="แตะเพื่อดูภาพเต็มจอ"
          >
            <Shot step={step} active={active} />
            <Text style={[typography.micro, styles.zoomHint, { color: colors.textFaint }]}>แตะภาพเพื่อดูเต็มจอ</Text>
          </Pressable>

          <Modal visible={zoom} animationType="fade" transparent onRequestClose={() => setZoom(false)} statusBarTranslucent>
            <View style={[styles.zoomWrap, { backgroundColor: colors.overlay, paddingTop: insets.top + spacing.sm, paddingBottom: insets.bottom + spacing.sm }]}>
              <Pressable
                onPress={() => setZoom(false)}
                style={styles.zoomClose}
                hitSlop={12}
                accessibilityRole="button"
                accessibilityLabel="ปิดภาพเต็มจอ"
              >
                <Icon name="x" size={26} color="#FFFFFF" />
              </Pressable>
              <ScrollView contentContainerStyle={styles.zoomScroll} showsVerticalScrollIndicator={false}>
                <Shot step={step} active={active} full />
              </ScrollView>
            </View>
          </Modal>
        </>
      )}

      {step.marks.length > 0 && (
        <View style={[styles.legend, styles.gapTop]} accessibilityLabel="ปุ่มและช่องในภาพ">
          {step.marks.map((mark) => {
            const on = active === mark.n;
            return (
              <Pressable
                key={mark.n}
                onPress={() => setActive((prev) => (prev === mark.n ? null : mark.n))}
                style={[styles.legendRow, { backgroundColor: on ? colors.goldSoft : colors.inset, borderColor: on ? colors.gold : 'transparent' }]}
                accessibilityRole="button"
                accessibilityState={{ selected: on }}
                accessibilityLabel={`หมายเลข ${mark.n}: ${mark.text}`}
              >
                <View style={[styles.legendNo, { backgroundColor: on ? colors.gold : colors.danger }]}>
                  <Text style={[styles.markNoText, { color: on ? colors.textOnGold : colors.textOnAccent }]}>{mark.n}</Text>
                </View>
                <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>{mark.text}</Text>
              </Pressable>
            );
          })}
        </View>
      )}

      {!!step.tip && (
        <View style={[styles.note, styles.gapTop, { backgroundColor: colors.infoSoft }]}>
          <Icon name="info" size={18} color={colors.info} />
          <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>{step.tip}</Text>
        </View>
      )}
      {!!step.warn && (
        <View style={[styles.note, styles.gapTop, { backgroundColor: colors.warningSoft }]}>
          <Icon name="warning" size={18} color={colors.warning} weight="fill" />
          <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>{step.warn}</Text>
        </View>
      )}

      {!!step.open_url && !!onOpenWeb && (
        <Pressable onPress={() => onOpenWeb(step)} style={[styles.gapTop, styles.openRow]} accessibilityRole="link" accessibilityLabel="เปิดหน้านี้บนเว็บไซต์">
          <Icon name="arrow-square-out" size={16} color={colors.goldDeep} />
          <Text style={[typography.bodySm, { color: colors.goldDeep }]}>เปิดหน้านี้บนเว็บไซต์</Text>
        </Pressable>
      )}
    </Card3D>
  );
};

// =====================================================
// ป้ายลิงก์ไปคู่มือ (หน้าร้าน/ไรเดอร์)
// =====================================================

export interface GuideInviteCardProps {
  /** role ของคู่มือที่ต้องการ: seller | rider | buyer */
  role: string;
}

/**
 * การ์ดเล็ก "ดูคู่มือใช้งาน" — โหลดรายการคู่มือแล้วหยิบเล่มแรกของ role นั้น
 * ไม่มีคู่มือ / server รุ่นเก่า (404) / โหลดไม่ได้ = ไม่แสดงอะไรเลย (ไม่ขึ้น error ให้ผู้ใช้)
 */
export const GuideInviteCard: React.FC<GuideInviteCardProps> = ({ role }) => {
  const { colors } = useTheme();
  const [guide, setGuide] = useState<GuideSummary | null>(null);

  useEffect(() => {
    let alive = true;
    getGuides()
      .then((res) => {
        if (alive && res.success) setGuide(res.data.find((g) => g.role === role) ?? null);
      })
      .catch(() => {});
    return () => {
      alive = false;
    };
  }, [role]);

  if (!guide) return null;
  const icon: IconName = iconFromLegacy('📖') ?? 'book-open';
  return (
    <Card3D
      onPress={() => router.push(`/classroom/guide/${guide.slug}` as never)}
      padding={spacing.md}
      style={styles.invite}
      accessibilityLabel={`คู่มือ ${guide.title}`}
      accessibilityHint="เปิดคู่มือทีละขั้น"
    >
      <View style={styles.inviteRow}>
        <View style={[styles.inviteIcon, { backgroundColor: colors.goldSoft }]}>
          <Icon name={icon} size={22} color={colors.goldDeep} />
        </View>
        <View style={styles.flex}>
          <Text numberOfLines={1} style={[typography.h3, { color: colors.textStrong }]}>
            คู่มือใช้งานทีละขั้น
          </Text>
          <Text numberOfLines={1} style={[typography.caption, { color: colors.textMuted }]}>
            {guide.chapter_count} บท · {guide.step_count} ขั้นตอน จากหน้าจอจริง
          </Text>
        </View>
        <Icon name="caret-right" size={18} color={colors.textFaint} />
      </View>
    </Card3D>
  );
};

const styles = StyleSheet.create({
  flex: { flex: 1 },
  guideCard: { marginBottom: spacing.md },
  guideTop: { flexDirection: 'row', gap: spacing.md },
  cover: { width: 64, height: 96, borderRadius: radii.md },
  coverEmpty: { alignItems: 'center', justifyContent: 'center' },
  pillRow: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.xs },
  titleGap: { marginTop: spacing.xs },
  gapTop: { marginTop: spacing.md },
  metaRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  track: { height: 6, borderRadius: 3, overflow: 'hidden' },
  fill: { height: 6, borderRadius: 3 },
  stepCard: { marginBottom: spacing.md },
  shotFrame: { width: '100%', borderRadius: radii.lg, borderWidth: 1, overflow: 'hidden' },
  shotImg: { width: '100%', height: '100%' },
  mark: { position: 'absolute', borderRadius: 8 },
  markNo: {
    position: 'absolute',
    top: -10,
    left: -10,
    minWidth: 22,
    height: 22,
    borderRadius: 11,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 4,
  },
  markNoText: { fontSize: 12, fontWeight: '700', lineHeight: 16 },
  zoomHint: { textAlign: 'center', marginTop: spacing.xs },
  zoomWrap: { flex: 1 },
  zoomClose: { alignSelf: 'flex-end', padding: spacing.sm, marginRight: spacing.sm },
  zoomScroll: { paddingHorizontal: spacing.lg, paddingBottom: spacing.xl },
  legend: { gap: spacing.sm },
  legendRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    paddingVertical: spacing.sm,
    paddingHorizontal: spacing.md,
    borderRadius: radii.md,
    borderWidth: 1,
    minHeight: 44,
  },
  legendNo: { width: 24, height: 24, borderRadius: 12, alignItems: 'center', justifyContent: 'center' },
  note: { flexDirection: 'row', gap: spacing.sm, padding: spacing.md, borderRadius: radii.md, alignItems: 'flex-start' },
  openRow: { flexDirection: 'row', alignItems: 'center', gap: spacing.xs, minHeight: 44 },
  invite: { marginTop: spacing.md },
  inviteRow: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  inviteIcon: { width: 44, height: 44, borderRadius: radii.md, alignItems: 'center', justifyContent: 'center' },
});
