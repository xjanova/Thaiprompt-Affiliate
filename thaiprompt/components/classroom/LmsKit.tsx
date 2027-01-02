/**
 * ชิ้นส่วน UI ของหลักสูตรครบชุด (2026-12-20) — ธีมรอยัล น้ำเงินกรมท่า-ทอง
 *
 * - LevelSummaryCard : การ์ดน้ำเงิน เลเวล + แถบ XP + ตรา/ใบประกาศ/วันต่อเนื่อง (XP ไม่ใช่เงิน — ไม่มีเหรียญ)
 * - LmsCourseCard    : การ์ดหลักสูตรทั่วไปในแคตตาล็อก
 * - MyCourseTile     : การ์ดเล็กแนวนอน "คอร์สของฉัน"
 * - ChoiceList       : ตัวเลือกของคำถาม (วงกลม = ข้อเดียว/ถูกผิด · สี่เหลี่ยม = หลายคำตอบ)
 * - ResultReviewCard : เฉลยรายข้อ (ถูก/ผิด + คำตอบของคุณ + คำตอบที่ถูก + คำอธิบาย)
 * - RewardBanner     : XP ที่ได้ · ตราใหม่ · จบหลักสูตร · ใบประกาศ
 * - BadgeMedal       : วงกลมไอคอนตรา (ได้แล้ว = ทอง · ยังไม่ได้ = จาง)
 *
 * ไอคอนตรา/หมวดจาก server เป็นอีโมจิ → ไม่แสดง ใช้ไอคอนเส้นแทน (badgeIconName / categoryIconName)
 */

import React from 'react';
import { Pressable, ScrollView, StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Image } from 'expo-image';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, Icon, Pill, selectionHaptic } from '@/components/ui';
import { useTheme, radii, spacing, typography } from '@/theme';
import { ProgressBar } from './ClassroomKit';
import {
  badgeIconName,
  categoryIconName,
  choicesText,
  courseProgressPct,
  formatThaiDuration,
  formatXp,
  isChoiceSelected,
  levelProgress,
  questionTypeHint,
  streakLabel,
  xpGainLabel,
  type AnswerableQuestion,
} from './classroomLogic';
import type { LmsAnswerValue, LmsBadge, LmsCourseSummary, LmsResultItem, LmsSummary } from './lmsApi';

/** ตัวอักษรนำหน้าตัวเลือก */
export const CHOICE_MARKS = ['ก', 'ข', 'ค', 'ง', 'จ', 'ฉ', 'ช', 'ซ'];

// =====================================================
// การ์ดเลเวล / XP
// =====================================================

export interface LevelSummaryCardProps {
  summary: LmsSummary;
  onPressAchievements?: () => void;
  onPressCertificates?: () => void;
  /** แสดงแถว "ชื่อบนใบประกาศ" ให้กดแก้ (server รุ่นเก่าไม่ส่งชื่อมา = ไม่แสดง) */
  onPressName?: () => void;
  style?: StyleProp<ViewStyle>;
}

interface LevelStatProps {
  icon: 'medal' | 'certificate' | 'fire';
  value: string;
  label: string;
  onPress?: () => void;
  a11y: string;
}

const LevelStat: React.FC<LevelStatProps> = ({ icon, value, label, onPress, a11y }) => {
  const { colors } = useTheme();
  return (
    <Pressable
      onPress={onPress}
      disabled={!onPress}
      accessibilityRole={onPress ? 'button' : 'text'}
      accessibilityLabel={a11y}
      style={({ pressed }) => [
        styles.statTile,
        { backgroundColor: colors.headerGlass, borderColor: colors.headerGlassBorder },
        pressed && !!onPress && styles.pressed,
      ]}
    >
      <Icon name={icon} size={18} color={colors.goldLight} weight="fill" />
      <Text style={[typography.h3, { color: colors.onHeader }]}>{value}</Text>
      <Text numberOfLines={1} style={[typography.micro, { color: colors.onHeaderMuted }]}>
        {label}
      </Text>
    </Pressable>
  );
};

export const LevelSummaryCard: React.FC<LevelSummaryCardProps> = ({ summary, onPressAchievements, onPressCertificates, onPressName, style }) => {
  const { colors, gradients } = useTheme();
  const lp = levelProgress(summary.level);

  return (
    <LinearGradient colors={gradients.navy} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={[styles.levelCard, style]}>
      <View style={styles.levelHead}>
        <View style={[styles.levelBadge, { backgroundColor: colors.headerGlass, borderColor: colors.gold }]}>
          <Text style={[typography.micro, { color: colors.onHeaderMuted }]}>เลเวล</Text>
          <Text style={[typography.h2, { color: colors.goldLight }]}>{summary.level.level}</Text>
        </View>
        <View style={styles.flex}>
          <Text style={[typography.overline, { color: colors.goldLight }]}>ความก้าวหน้าการเรียน</Text>
          <View style={styles.inline}>
            <Icon name="lightning" size={16} color={colors.goldLight} weight="fill" />
            <Text style={[typography.h3, { color: colors.onHeader }]}>{formatXp(summary.xp)}</Text>
          </View>
          <Text style={[typography.caption, { color: colors.onHeaderMuted }]}>{lp.caption}</Text>
        </View>
      </View>
      <ProgressBar pct={lp.pct} onDark height={8} style={styles.levelBar} accessibilityLabel={`${lp.title} ${lp.caption}`} />
      <View style={styles.statRow}>
        <LevelStat
          icon="medal"
          value={`${summary.badges_earned}/${summary.badges_total}`}
          label="ตราที่ได้"
          onPress={onPressAchievements}
          a11y={`ตราที่ได้ ${summary.badges_earned} จาก ${summary.badges_total}${onPressAchievements ? ' แตะเพื่อดูตราทั้งหมด' : ''}`}
        />
        <LevelStat
          icon="certificate"
          value={String(summary.certificates)}
          label="ใบประกาศ"
          onPress={onPressCertificates}
          a11y={`ใบประกาศ ${summary.certificates} ใบ${onPressCertificates ? ' แตะเพื่อดูใบประกาศ' : ''}`}
        />
        <LevelStat
          icon="fire"
          value={String(summary.current_streak)}
          label="วันต่อเนื่อง"
          onPress={onPressAchievements}
          a11y={streakLabel(summary.current_streak)}
        />
      </View>
      {!!onPressName && !!summary.certificate_name && (
        <Pressable
          onPress={onPressName}
          accessibilityRole="button"
          accessibilityLabel={`ชื่อบนใบประกาศ ${summary.certificate_name} แตะเพื่อแก้ไข`}
          style={({ pressed }) => [
            styles.nameRow,
            { backgroundColor: colors.headerGlass, borderColor: colors.headerGlassBorder },
            pressed && styles.pressed,
          ]}
        >
          <View style={styles.flex}>
            <Text style={[typography.micro, { color: colors.onHeaderMuted }]}>ชื่อบนใบประกาศ</Text>
            <Text style={[typography.bodyStrong, { color: colors.onHeader }]}>{summary.certificate_name}</Text>
            {summary.certificates_other_name > 0 && (
              <Text style={[typography.micro, { color: colors.onHeaderMuted }]}>
                ใบเดิม {summary.certificates_other_name} ใบยังเป็นชื่ออื่น
              </Text>
            )}
          </View>
          <Icon name="pencil-simple" size={16} color={colors.goldLight} />
          <Text style={[typography.caption, { color: colors.goldLight }]}>แก้ไข</Text>
        </Pressable>
      )}
    </LinearGradient>
  );
};

// =====================================================
// การ์ดหลักสูตรทั่วไป (แคตตาล็อก)
// =====================================================

export interface LmsCourseCardProps {
  course: LmsCourseSummary;
  onPress: () => void;
}

export const LmsCourseCard: React.FC<LmsCourseCardProps> = ({ course, onPress }) => {
  const { colors } = useTheme();
  const pct = courseProgressPct(course);
  const status = course.course_completed
    ? { label: 'เรียนจบแล้ว', tone: 'success' as const }
    : course.enrolled
      ? { label: pct > 0 ? `กำลังเรียน ${pct}%` : 'ลงทะเบียนแล้ว', tone: 'info' as const }
      : null;
  const duration = course.estimated_seconds || course.total_seconds;

  return (
    <Card3D
      onPress={onPress}
      padding={0}
      style={styles.courseCard}
      accessibilityLabel={`${course.title}${status ? ` ${status.label}` : ''}`}
      accessibilityHint="เปิดรายละเอียดหลักสูตร"
    >
      {!!course.cover_url && (
        <Image source={{ uri: course.cover_url }} style={styles.cover} contentFit="cover" transition={150} accessibilityIgnoresInvertColors />
      )}
      <View style={styles.courseBody}>
        <View style={styles.courseTop}>
          {!course.cover_url && (
            <View style={[styles.iconTile, { backgroundColor: colors.navySoft }]}>
              <Icon name={categoryIconName(course.category?.slug)} size={24} color={colors.navy} />
            </View>
          )}
          <View style={styles.flex}>
            <View style={styles.pillRow}>
              {course.is_featured && <Pill label="แนะนำ" tone="gold" icon="star" />}
              {!!status && <Pill label={status.label} tone={status.tone} />}
              {!!course.level_label && <Pill label={course.level_label} tone="neutral" />}
            </View>
            <Text numberOfLines={2} style={[typography.h3, styles.gapXs, { color: colors.textStrong }]}>
              {course.title}
            </Text>
          </View>
        </View>
        {!!course.description && (
          <Text numberOfLines={2} style={[typography.bodySm, styles.gapSm, { color: colors.textMuted }]}>
            {course.description}
          </Text>
        )}
        <View style={[styles.metaRow, styles.gapSm]}>
          <View style={styles.inline}>
            <Icon name="book-open" size={14} color={colors.textMuted} />
            <Text style={[typography.caption, { color: colors.textMuted }]}>
              {course.lesson_count} บท{duration > 0 ? ` · ${formatThaiDuration(duration)}` : ''}
            </Text>
          </View>
          {course.xp_reward > 0 && (
            <View style={styles.inline}>
              <Icon name="lightning" size={14} color={colors.goldDeep} weight="fill" />
              <Text style={[typography.caption, { color: colors.goldDeep }]}>{xpGainLabel(course.xp_reward)}</Text>
            </View>
          )}
          {!!course.category && (
            <Text numberOfLines={1} style={[typography.caption, { color: colors.textFaint }]}>
              {course.category.name}
            </Text>
          )}
        </View>
        {course.enrolled && !course.course_completed && (
          <ProgressBar pct={pct} height={6} style={styles.gapSm} accessibilityLabel={`ความคืบหน้า ${pct} เปอร์เซ็นต์`} />
        )}
      </View>
    </Card3D>
  );
};

// =====================================================
// คอร์สของฉัน (แนวนอน)
// =====================================================

export interface MyCourseRowProps {
  courses: LmsCourseSummary[];
  onOpen: (course: LmsCourseSummary) => void;
  onResume: (course: LmsCourseSummary) => void;
}

export const MyCourseRow: React.FC<MyCourseRowProps> = ({ courses, onOpen, onResume }) => {
  const { colors } = useTheme();
  return (
    <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.myRow}>
      {courses.map((course) => {
        const pct = courseProgressPct(course);
        const canResume = !course.course_completed && !!course.resume_lesson_id;
        return (
          <Card3D
            key={course.id}
            onPress={() => onOpen(course)}
            padding={spacing.md}
            style={styles.myTile}
            accessibilityLabel={`${course.title} ${course.course_completed ? 'เรียนจบแล้ว' : `ความคืบหน้า ${pct} เปอร์เซ็นต์`}`}
            accessibilityHint="เปิดหลักสูตร"
          >
            <View style={styles.inline}>
              <View style={[styles.iconTileSm, { backgroundColor: course.course_completed ? colors.successSoft : colors.navySoft }]}>
                <Icon
                  name={course.course_completed ? 'check-circle' : categoryIconName(course.category?.slug)}
                  size={18}
                  color={course.course_completed ? colors.success : colors.navy}
                  weight={course.course_completed ? 'fill' : undefined}
                />
              </View>
              <Text style={[typography.caption, styles.flex, { color: course.course_completed ? colors.success : colors.goldDeep }]}>
                {course.course_completed ? 'เรียนจบแล้ว' : `${pct}%`}
              </Text>
            </View>
            <Text numberOfLines={2} style={[typography.bodyStrong, styles.myTitle, { color: colors.textStrong }]}>
              {course.title}
            </Text>
            <ProgressBar pct={course.course_completed ? 100 : pct} height={5} successWhenFull style={styles.gapSm} />
            {canResume ? (
              <Button3D title="เรียนต่อ" icon="play" size="sm" variant="navy" onPress={() => onResume(course)} style={styles.gapSm} />
            ) : (
              <Button3D title="ดูหลักสูตร" size="sm" variant="secondary" onPress={() => onOpen(course)} style={styles.gapSm} />
            )}
          </Card3D>
        );
      })}
    </ScrollView>
  );
};

// =====================================================
// ตัวเลือกของคำถาม
// =====================================================

export interface ChoiceListProps {
  question: AnswerableQuestion;
  value: LmsAnswerValue | undefined;
  onPick: (choiceIndex: number) => void;
  disabled?: boolean;
}

export const ChoiceList: React.FC<ChoiceListProps> = ({ question, value, onPick, disabled = false }) => {
  const { colors } = useTheme();
  const multiple = question.type === 'multiple';
  return (
    <View accessibilityRole={multiple ? undefined : 'radiogroup'}>
      <Text style={[typography.caption, styles.hint, { color: colors.textMuted }]}>{questionTypeHint(question.type)}</Text>
      {question.choices.map((choice, ci) => {
        const selected = isChoiceSelected(value, ci);
        const mark = CHOICE_MARKS[ci] ?? String(ci + 1);
        return (
          <Pressable
            key={ci}
            disabled={disabled}
            onPress={() => {
              selectionHaptic();
              onPick(ci);
            }}
            accessibilityRole={multiple ? 'checkbox' : 'radio'}
            accessibilityState={{ checked: selected, disabled }}
            accessibilityLabel={`${mark}. ${choice}`}
            style={({ pressed }) => [
              styles.choice,
              {
                backgroundColor: selected ? colors.goldSoft : pressed ? colors.inset : colors.card,
                borderColor: selected ? colors.gold : colors.border,
              },
            ]}
          >
            <View
              style={[
                styles.choiceMark,
                multiple ? styles.choiceMarkSquare : styles.choiceMarkRound,
                { backgroundColor: selected ? colors.navyFill : colors.inset, borderColor: selected ? colors.gold : colors.border },
              ]}
            >
              {multiple && selected ? (
                <Icon name="check" size={16} color={colors.goldLight} weight="bold" />
              ) : (
                <Text style={[styles.choiceMarkText, { color: selected ? colors.goldLight : colors.textMuted }]}>{mark}</Text>
              )}
            </View>
            <Text style={[typography.body, styles.flex, { color: colors.textStrong }]}>{choice}</Text>
            {selected && !multiple && <Icon name="check-circle" size={20} color={colors.goldDeep} weight="fill" />}
          </Pressable>
        );
      })}
    </View>
  );
};

// =====================================================
// เฉลยรายข้อ
// =====================================================

export interface ResultReviewCardProps {
  number: number;
  item: LmsResultItem;
  /** ใช้เมื่อผลจาก server ไม่ส่งคำถาม/ตัวเลือกมา (server รุ่นเก่า) */
  fallbackQuestion?: string;
  fallbackChoices?: readonly string[];
  style?: StyleProp<ViewStyle>;
}

export const ResultReviewCard: React.FC<ResultReviewCardProps> = ({ number, item, fallbackQuestion, fallbackChoices, style }) => {
  const { colors } = useTheme();
  const question = item.question || fallbackQuestion || 'คำถาม';
  const choices = item.choices.length > 0 ? item.choices : fallbackChoices ?? [];
  const mine = choicesText(choices, item.chosen_indexes);
  const right = choicesText(choices, item.correct_indexes);
  const multiple = item.type === 'multiple';

  return (
    <Card3D padding={spacing.lg} style={[styles.reviewCard, style]}>
      <View style={styles.reviewHead}>
        <Text style={[typography.micro, styles.flex, { color: colors.textFaint }]}>ข้อ {number}</Text>
        <Pill label={item.correct ? 'ถูก' : 'ผิด'} tone={item.correct ? 'success' : 'danger'} icon={item.correct ? 'check-circle' : 'x-circle'} />
      </View>
      <Text style={[typography.bodyStrong, styles.gapXs, { color: colors.textStrong }]}>{question}</Text>
      <View style={styles.reviewLine}>
        <Icon
          name={item.correct ? 'check-circle' : 'x-circle'}
          size={16}
          color={item.correct ? colors.success : colors.danger}
          weight="fill"
        />
        <Text style={[typography.bodySm, styles.flex, { color: item.correct ? colors.success : colors.danger }]}>
          คำตอบของคุณ: {mine || 'ไม่ได้ตอบ'}
        </Text>
      </View>
      {!item.correct && !!right && (
        <View style={styles.reviewLine}>
          <Icon name="check-circle" size={16} color={colors.success} weight="fill" />
          <Text style={[typography.bodySm, styles.flex, { color: colors.success }]}>
            {multiple ? 'คำตอบที่ถูกทั้งหมด' : 'คำตอบที่ถูก'}: {right}
          </Text>
        </View>
      )}
      {!!item.explanation && (
        <View style={[styles.explain, { backgroundColor: colors.inset }]}>
          <Icon name="info" size={15} color={colors.info} />
          <Text style={[typography.caption, styles.flex, { color: colors.text }]}>{item.explanation}</Text>
        </View>
      )}
    </Card3D>
  );
};

// =====================================================
// ตรา
// =====================================================

export const BadgeMedal: React.FC<{ badge: Pick<LmsBadge, 'key' | 'rule'>; earned: boolean; size?: number }> = ({ badge, earned, size = 52 }) => {
  const { colors } = useTheme();
  return (
    <View
      style={[
        styles.medal,
        {
          width: size,
          height: size,
          borderRadius: size / 2,
          backgroundColor: earned ? colors.goldSoft : colors.inset,
          borderColor: earned ? colors.gold : colors.border,
        },
      ]}
    >
      <Icon name={badgeIconName(badge)} size={size * 0.48} color={earned ? colors.goldDeep : colors.textFaint} weight={earned ? 'fill' : undefined} />
    </View>
  );
};

// =====================================================
// รางวัลหลังเรียน/ทำแบบฝึกหัด/สอบ
// =====================================================

export interface RewardBannerProps {
  xp: number;
  badges: LmsBadge[];
  courseCompleted?: boolean;
  /** มีใบประกาศออกให้ในครั้งนี้ */
  hasCertificate?: boolean;
  onOpenCertificates?: () => void;
  style?: StyleProp<ViewStyle>;
}

/** ไม่มีอะไรให้ฉลอง (XP 0 ไม่มีตรา ไม่จบหลักสูตร ไม่มีใบประกาศ) = ไม่แสดง */
export const RewardBanner: React.FC<RewardBannerProps> = ({ xp, badges, courseCompleted = false, hasCertificate = false, onOpenCertificates, style }) => {
  const { colors } = useTheme();
  if (xp <= 0 && badges.length === 0 && !courseCompleted && !hasCertificate) return null;
  return (
    <Card3D padding={spacing.lg} gradientBorder style={style} accessibilityLabel="รางวัลจากการเรียน">
      {xp > 0 && (
        <View style={styles.inline} accessibilityLiveRegion="polite">
          <View style={[styles.iconTileSm, { backgroundColor: colors.goldSoft }]}>
            <Icon name="lightning" size={18} color={colors.goldDeep} weight="fill" />
          </View>
          <Text style={[typography.h3, { color: colors.goldDeep }]}>{xpGainLabel(xp)}</Text>
          <Text style={[typography.caption, styles.flex, { color: colors.textMuted }]}>คะแนนประสบการณ์การเรียน</Text>
        </View>
      )}
      {badges.map((b) => (
        <View key={`${b.id}-${b.key}`} style={[styles.inline, styles.gapSm]}>
          <BadgeMedal badge={b} earned size={36} />
          <View style={styles.flex}>
            <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>ได้ตราใหม่: {b.name}</Text>
            {!!b.description && <Text style={[typography.caption, { color: colors.textMuted }]}>{b.description}</Text>}
          </View>
        </View>
      ))}
      {courseCompleted && (
        <View style={[styles.inline, styles.gapSm]}>
          <View style={[styles.iconTileSm, { backgroundColor: colors.successSoft }]}>
            <Icon name="graduation-cap" size={18} color={colors.success} weight="fill" />
          </View>
          <Text style={[typography.bodyStrong, styles.flex, { color: colors.success }]}>เรียนจบหลักสูตรนี้แล้ว</Text>
        </View>
      )}
      {hasCertificate && (
        <View style={[styles.inline, styles.gapSm]}>
          <View style={[styles.iconTileSm, { backgroundColor: colors.navySoft }]}>
            <Icon name="certificate" size={18} color={colors.navy} />
          </View>
          <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>ได้รับใบประกาศนียบัตรแล้ว</Text>
          {!!onOpenCertificates && <Button3D title="ดูใบประกาศ" size="sm" variant="secondary" onPress={onOpenCertificates} />}
        </View>
      )}
    </Card3D>
  );
};

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  inline: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
  },
  pressed: {
    opacity: 0.75,
  },
  gapXs: {
    marginTop: spacing.xs,
  },
  gapSm: {
    marginTop: spacing.sm,
  },
  levelCard: {
    borderRadius: radii.xl,
    padding: spacing.lg,
  },
  levelHead: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  levelBadge: {
    width: 64,
    height: 64,
    borderRadius: 32,
    borderWidth: 2,
    alignItems: 'center',
    justifyContent: 'center',
  },
  levelBar: {
    marginTop: spacing.md,
  },
  statRow: {
    flexDirection: 'row',
    gap: spacing.sm,
    marginTop: spacing.md,
  },
  statTile: {
    flex: 1,
    alignItems: 'center',
    paddingVertical: spacing.sm,
    borderRadius: radii.md,
    borderWidth: 1,
    gap: 2,
  },
  nameRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.xs,
    minHeight: 48,
    marginTop: spacing.sm,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
    borderRadius: radii.md,
    borderWidth: 1,
  },
  courseCard: {
    marginBottom: spacing.md,
    overflow: 'hidden',
  },
  cover: {
    width: '100%',
    height: 132,
    borderTopLeftRadius: radii.xl,
    borderTopRightRadius: radii.xl,
  },
  courseBody: {
    padding: spacing.lg,
  },
  courseTop: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  iconTile: {
    width: 48,
    height: 48,
    borderRadius: 15,
    alignItems: 'center',
    justifyContent: 'center',
  },
  iconTileSm: {
    width: 34,
    height: 34,
    borderRadius: 11,
    alignItems: 'center',
    justifyContent: 'center',
  },
  pillRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.xs,
  },
  metaRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    alignItems: 'center',
    columnGap: spacing.md,
    rowGap: spacing.xs,
  },
  myRow: {
    gap: spacing.md,
    paddingRight: spacing.lg,
    paddingBottom: spacing.xs,
  },
  myTile: {
    width: 220,
  },
  myTitle: {
    marginTop: spacing.sm,
    minHeight: 40,
  },
  hint: {
    marginBottom: spacing.xs,
  },
  choice: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    padding: spacing.md,
    borderRadius: radii.md,
    borderWidth: 1.5,
    marginTop: spacing.sm,
    minHeight: 52,
  },
  choiceMark: {
    width: 30,
    height: 30,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
  },
  choiceMarkRound: {
    borderRadius: 15,
  },
  choiceMarkSquare: {
    borderRadius: 8,
  },
  choiceMarkText: {
    fontSize: 14,
    fontWeight: '700',
  },
  reviewCard: {
    marginTop: spacing.md,
  },
  reviewHead: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
  },
  reviewLine: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
    marginTop: spacing.sm,
  },
  explain: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
    marginTop: spacing.md,
    padding: spacing.sm + 2,
    borderRadius: radii.md,
  },
  medal: {
    borderWidth: 1.5,
    alignItems: 'center',
    justifyContent: 'center',
  },
});
