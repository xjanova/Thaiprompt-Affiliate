/**
 * ชั้นเรียนของห้องเรียนเศรษฐี (เจ้าของสั่ง 2027-01-03) — ระดับ → กลุ่มอาชีพ → หลักสูตร
 *
 * หน้าเว็บ (user/classroom/partials/shelves.blade.php) ใช้โครง ภาพ และข้อมูลชุดเดียวกัน (GET /classroom/shelves)
 * - LevelGrid       : การ์ดระดับ 2 x 2 ขั้นต้น / ขั้นกลาง / ขั้นสูง / เสริมความรู้
 * - GroupChips      : ทั้งหมด · ทุกคน · ไรเดอร์ · คนซื้อ · คนขาย · นักธุรกิจ · ผู้จัดการเขต (เฉพาะที่มีในระดับนั้น)
 * - ShelfGroupHead  : หัวกลุ่มพร้อมภาพ
 * - ShelfCourseCard : การ์ดหลักสูตรแถวเตี้ย ภาพซ้าย ข้อความขวา
 */

import React from 'react';
import { Pressable, StyleSheet, View } from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Image } from 'expo-image';
import { Text } from '@/components/ui/Text';
import { Card3D, Icon, Pill, selectionHaptic } from '@/components/ui';
import { TrainingSeal } from '@/components/badges/TrustSeals';
import { useTheme, radii, spacing, typography } from '@/theme';
import { ProgressBar } from './ClassroomKit';
import { categoryIconName, courseProgressPct, formatThaiDuration } from './classroomLogic';
import type { LmsShelfCourse, LmsShelfGroup, LmsShelfLevel } from './lmsApi';

/** ภาพที่มากับแอป (ไฟล์เดียวกับบนเว็บ) — กลุ่มใหม่ที่แอปยังไม่รู้จักใช้ภาพจาก server */
const LEVEL_ART: Record<string, number> = {
  beginner: require('@/assets/images/classroom/levels/beginner.webp'),
  intermediate: require('@/assets/images/classroom/levels/intermediate.webp'),
  advanced: require('@/assets/images/classroom/levels/advanced.webp'),
  extra: require('@/assets/images/classroom/levels/extra.webp'),
};

const GROUP_ART: Record<string, number> = {
  all: require('@/assets/images/classroom/levels/group-all.webp'),
  rider: require('@/assets/images/classroom/levels/group-rider.webp'),
  buyer: require('@/assets/images/classroom/levels/group-buyer.webp'),
  seller: require('@/assets/images/classroom/levels/group-seller.webp'),
  partner: require('@/assets/images/classroom/levels/group-partner.webp'),
  zone: require('@/assets/images/classroom/levels/group-zone.webp'),
  'ai-video': require('@/assets/images/classroom/levels/group-ai-video.webp'),
  'sales-skill': require('@/assets/images/classroom/levels/group-sales-skill.webp'),
};

const artSource = (bundled: number | undefined, url: string | null) => bundled ?? (url ? { uri: url } : undefined);

// =====================================================
// ระดับ
// =====================================================

export const LevelGrid: React.FC<{ levels: LmsShelfLevel[]; selected: string; onSelect: (key: string) => void }> = ({ levels, selected, onSelect }) => {
  const { colors, gradients } = useTheme();
  return (
    <View style={styles.levels}>
      {levels.map((level) => {
        const on = level.key === selected;
        const count = level.completed_count > 0 ? `จบแล้ว ${level.completed_count} จาก ${level.course_count}` : `${level.course_count} หลักสูตร`;
        return (
          <Pressable
            key={level.key}
            onPress={() => {
              selectionHaptic();
              onSelect(level.key);
            }}
            accessibilityRole="button"
            accessibilityState={{ selected: on }}
            accessibilityLabel={`${level.label} ${level.hint} ${count}`}
            style={({ pressed }) => [styles.levelCell, pressed && styles.pressed]}
          >
            <LinearGradient
              colors={on ? gradients.navy : [colors.card, colors.card]}
              start={{ x: 0, y: 0 }}
              end={{ x: 1, y: 1 }}
              style={[styles.level, { borderColor: on ? colors.gold : colors.border }]}
            >
              <Image source={artSource(LEVEL_ART[level.key], level.image)} style={styles.levelArt} contentFit="contain" />
              <Text style={[typography.h3, { color: on ? colors.onHeader : colors.textStrong }]}>{level.label}</Text>
              <Text style={[typography.caption, { color: on ? colors.onHeaderMuted : colors.textMuted }]}>{level.hint}</Text>
              <Text style={[typography.caption, styles.levelCount, { color: on ? colors.goldLight : colors.goldDeep }]}>{count}</Text>
              <View style={[styles.levelBase, { backgroundColor: on ? colors.gold : colors.border }]} />
            </LinearGradient>
          </Pressable>
        );
      })}
    </View>
  );
};

// =====================================================
// กลุ่มอาชีพ
// =====================================================

export const GroupChips: React.FC<{ groups: LmsShelfGroup[]; selected: string; onSelect: (key: string) => void }> = ({ groups, selected, onSelect }) => {
  const { colors } = useTheme();
  const items = [{ key: '', label: 'ทั้งหมด', count: 0, image: null as string | null }, ...groups.map((g) => ({ key: g.key, label: g.label, count: g.course_ids.length, image: g.image }))];
  return (
    <View style={styles.chips}>
      {items.map((item) => {
        const on = item.key === selected;
        const fg = on ? colors.textOnGold : colors.text;
        return (
          <Pressable
            key={item.key || 'every'}
            onPress={() => {
              selectionHaptic();
              onSelect(item.key);
            }}
            accessibilityRole="button"
            accessibilityState={{ selected: on }}
            accessibilityLabel={item.count > 0 ? `${item.label} ${item.count} หลักสูตร` : item.label}
            style={({ pressed }) => [
              styles.chip,
              !item.key && styles.chipAll,
              { backgroundColor: on ? colors.gold : colors.card, borderColor: on ? colors.gold : colors.border },
              pressed && styles.pressed,
            ]}
          >
            {!!item.key && <Image source={artSource(GROUP_ART[item.key], item.image)} style={styles.chipArt} contentFit="contain" />}
            <Text style={[typography.bodySm, styles.chipText, { color: fg }]}>{item.label}</Text>
            {item.count > 0 && <Text style={[typography.micro, { color: fg }]}>{item.count}</Text>}
          </Pressable>
        );
      })}
    </View>
  );
};

export const ShelfGroupHead: React.FC<{ group: LmsShelfGroup }> = ({ group }) => {
  const { colors } = useTheme();
  return (
    <View style={styles.groupHead}>
      <Image source={artSource(GROUP_ART[group.key], group.image)} style={styles.groupArt} contentFit="contain" />
      <View style={styles.flex}>
        <Text accessibilityRole="header" style={[typography.h3, { color: colors.textStrong }]}>
          {group.label}
        </Text>
        {!!group.hint && <Text style={[typography.caption, { color: colors.textMuted }]}>{group.hint}</Text>}
      </View>
    </View>
  );
};

// =====================================================
// การ์ดหลักสูตร
// =====================================================

export const ShelfCourseCard: React.FC<{ course: LmsShelfCourse; onPress: () => void }> = ({ course, onPress }) => {
  const { colors } = useTheme();
  const pct = courseProgressPct(course);
  const studying = course.enrolled && !course.course_completed;
  const duration = course.estimated_seconds || course.total_seconds;
  const status = course.course_completed ? 'เรียนจบแล้ว' : studying ? `เรียนแล้ว ${course.completed_lessons}/${course.lesson_count} บท` : '';
  const mustPass = course.required ? `ต้องสอบผ่านก่อน${course.role === 'rider' ? 'รับงาน' : 'เปิดร้าน'}` : '';

  return (
    <Card3D
      onPress={onPress}
      padding={0}
      style={styles.card}
      accessibilityLabel={[course.title, mustPass, status].filter(Boolean).join(' ')}
      accessibilityHint="เปิดรายละเอียดหลักสูตร"
    >
      <View style={styles.cardRow}>
        <View style={[styles.cover, { backgroundColor: colors.navySoft }]}>
          {course.cover_url ? (
            <Image source={{ uri: course.cover_url }} style={StyleSheet.absoluteFill} contentFit="cover" transition={150} accessibilityIgnoresInvertColors />
          ) : course.kind === 'role_training' && course.role && GROUP_ART[course.role] ? (
            <Image source={GROUP_ART[course.role]} style={styles.coverArt} contentFit="contain" />
          ) : (
            <Icon name={categoryIconName(course.category?.slug)} size={34} color={colors.navy} />
          )}
        </View>
        <View style={styles.cardBody}>
          <Text numberOfLines={1} style={[typography.micro, { color: colors.goldDeep }]}>
            {[course.category?.name, course.shelf_label].filter(Boolean).join(' · ')}
          </Text>
          <Text numberOfLines={3} style={[typography.bodyStrong, { color: colors.textStrong }]}>
            {course.title}
          </Text>
          <Text numberOfLines={1} style={[typography.caption, { color: colors.textMuted }]}>
            {course.lesson_count > 0 ? `${course.lesson_count} บท${duration > 0 ? ` · ${formatThaiDuration(duration)}` : ''}` : 'บทเรียนเร็วๆ นี้'}
          </Text>
          {!!mustPass && <Pill label={mustPass} tone="gold" />}
          {course.certified ? (
            <View style={styles.sealRow}>
              <TrainingSeal size={20} needsRefresh={course.needs_refresh} />
              <Text style={[typography.caption, styles.flex, { color: course.needs_refresh ? colors.textMuted : colors.success }]}>
                {course.needs_refresh ? 'กติกาอัปเดตแล้ว ควรทบทวน' : 'ผ่านการอบรม'}
              </Text>
            </View>
          ) : (
            !!status && <Text style={[typography.caption, { color: course.course_completed ? colors.success : colors.textMuted }]}>{status}</Text>
          )}
          {studying && <ProgressBar pct={pct} height={5} accessibilityLabel={`ความคืบหน้า ${pct} เปอร์เซ็นต์`} />}
        </View>
      </View>
    </Card3D>
  );
};

const styles = StyleSheet.create({
  flex: { flex: 1 },
  pressed: { opacity: 0.85 },
  levels: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm },
  levelCell: { flexBasis: '47%', flexGrow: 1 },
  level: { flex: 1, borderRadius: radii.xl, borderWidth: 1.5, paddingHorizontal: spacing.md, paddingTop: spacing.sm, paddingBottom: spacing.md, overflow: 'hidden' },
  levelArt: { width: 74, height: 74 },
  levelCount: { marginTop: spacing.xs, fontWeight: '700' },
  levelBase: { position: 'absolute', left: 0, right: 0, bottom: 0, height: 4 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm },
  chip: { flexDirection: 'row', alignItems: 'center', gap: 6, minHeight: 44, paddingLeft: 8, paddingRight: 14, borderRadius: radii.pill, borderWidth: 1 },
  chipAll: { paddingLeft: 16, paddingRight: 16 },
  chipArt: { width: 30, height: 30 },
  chipText: { fontWeight: '600' },
  groupHead: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm, marginTop: spacing.lg, marginBottom: spacing.sm },
  groupArt: { width: 48, height: 48 },
  card: { marginBottom: spacing.sm },
  cardRow: { flexDirection: 'row', borderRadius: radii.xl, overflow: 'hidden' },
  cover: { width: 112, minHeight: 112, alignItems: 'center', justifyContent: 'center' },
  coverArt: { width: 84, height: 84 },
  cardBody: { flex: 1, gap: 4, paddingHorizontal: spacing.md, paddingVertical: spacing.sm },
  sealRow: { flexDirection: 'row', alignItems: 'center', gap: 6 },
});
