/**
 * ชิ้นส่วนใช้ร่วมของหน้าผังสมาชิก — ป้ายประเภท · ช่องค้นหา · แท็บสลับผัง · แถวรายชื่อ · การ์ดของฉัน · hook ค้นหา
 * สีจาก useTheme() เท่านั้น (รองรับโหมดมืด) · Text/TextInput จาก '@/components/ui/Text'
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import { Text, TextInput } from '@/components/ui/Text';
import { Card3D, Icon, Pill, selectionHaptic, type IconName } from '@/components/ui';
import { PersonAvatar } from '@/components/people/PersonAvatar';
import { useTheme, spacing, radii, typography, MIN_TOUCH } from '@/theme';
import type { ApiResult } from '@/services/api/client';
import type { MemberType } from '@/services/api/memberTreeApi';
import { fmtCount, initialOf, typeLabel } from './memberTreeLogic';

// =====================================================
// ป้ายประเภทสมาชิก
// =====================================================

export const TypeTag: React.FC<{ type: MemberType | string; style?: StyleProp<ViewStyle> }> = ({ type, style }) => {
  const { colors } = useTheme();
  const biz = type === 'business';
  return (
    <Pill
      label={typeLabel(type)}
      tone={biz ? 'gold' : 'info'}
      icon={<Icon name={biz ? 'crown-simple' : 'shopping-bag'} size={12} color={biz ? colors.goldDeep : colors.info} />}
      style={style}
    />
  );
};

// =====================================================
// วงกลมตัวอักษรแรก (สมาชิกคนอื่นไม่โหลดรูป — ส่งแค่ชื่อ/รหัส)
// =====================================================

export const InitialBadge: React.FC<{ name: string | null | undefined; type?: MemberType | string; size?: number }> = ({
  name,
  type,
  size = 40,
}) => {
  const { colors } = useTheme();
  const biz = type === 'business';
  return (
    <View
      style={[
        styles.initial,
        {
          width: size,
          height: size,
          borderRadius: size / 2,
          backgroundColor: biz ? colors.goldSoft : colors.navySoft,
          borderColor: biz ? colors.gold : colors.border,
        },
      ]}
    >
      <Text style={[typography.bodyStrong, { color: biz ? colors.goldDeep : colors.navy, fontSize: size * 0.4 }]}>
        {initialOf(name)}
      </Text>
    </View>
  );
};

// =====================================================
// ช่องค้นหา
// =====================================================

export const SearchField: React.FC<{
  value: string;
  onChangeText: (text: string) => void;
  placeholder?: string;
  busy?: boolean;
  style?: StyleProp<ViewStyle>;
}> = ({ value, onChangeText, placeholder = 'ค้นหาชื่อหรือรหัสสมาชิก', busy, style }) => {
  const { colors } = useTheme();
  return (
    <View style={[styles.search, { backgroundColor: colors.inset, borderColor: colors.border }, style]}>
      <Icon name="magnifying-glass" size={18} color={colors.textMuted} />
      <TextInput
        value={value}
        onChangeText={onChangeText}
        placeholder={placeholder}
        placeholderTextColor={colors.textFaint}
        maxLength={60}
        autoCorrect={false}
        autoCapitalize="none"
        returnKeyType="search"
        accessibilityLabel={placeholder}
        style={[typography.body, styles.searchInput, { color: colors.text }]}
      />
      {busy ? (
        <ActivityIndicator size="small" color={colors.gold} />
      ) : value.length > 0 ? (
        <Pressable
          onPress={() => onChangeText('')}
          hitSlop={12}
          accessibilityRole="button"
          accessibilityLabel="ล้างคำค้น"
        >
          <Icon name="x-circle" size={18} color={colors.textFaint} />
        </Pressable>
      ) : null}
    </View>
  );
};

// =====================================================
// แท็บสลับผัง
// =====================================================

export interface SegmentOption<K extends string> {
  key: K;
  label: string;
  icon: IconName;
}

export function SegmentedTabs<K extends string>({
  options,
  value,
  onChange,
}: {
  options: SegmentOption<K>[];
  value: K;
  onChange: (key: K) => void;
}) {
  const { colors } = useTheme();
  return (
    <View
      style={[styles.segment, { backgroundColor: colors.surface, borderColor: colors.border }]}
      accessibilityRole="tablist"
    >
      {options.map((opt) => {
        const on = opt.key === value;
        return (
          <Pressable
            key={opt.key}
            onPress={() => {
              if (!on) {
                selectionHaptic();
                onChange(opt.key);
              }
            }}
            accessibilityRole="tab"
            accessibilityState={{ selected: on }}
            accessibilityLabel={opt.label}
            style={[styles.segmentItem, on && { backgroundColor: colors.card, borderColor: colors.gold }]}
          >
            <Icon name={opt.icon} size={16} color={on ? colors.goldDeep : colors.textMuted} weight={on ? 'fill' : 'regular'} />
            <Text
              numberOfLines={1}
              style={[typography.caption, { color: on ? colors.textStrong : colors.textMuted, fontWeight: on ? '700' : '500' }]}
            >
              {opt.label}
            </Text>
          </Pressable>
        );
      })}
    </View>
  );
}

// =====================================================
// แถวรายชื่อสมาชิก
// =====================================================

export const MemberRow: React.FC<{
  name: string | null | undefined;
  type?: MemberType | string;
  /** บรรทัดรอง (รหัส · ชั้น · วันที่) */
  meta?: string;
  /** ข้อความเล็กด้านขวาบรรทัดรอง เช่น "ต่ออีก 3 คน" */
  hint?: string;
  highlighted?: boolean;
  /** แสดงลูกศร = กดแล้วไปต่อ */
  chevron?: boolean;
  onPress?: () => void;
  /** ปุ่มดูเส้นทาง (ไอคอนด้านขวา) */
  onPath?: () => void;
  accessibilityLabel?: string;
}> = ({ name, type, meta, hint, highlighted, chevron, onPress, onPath, accessibilityLabel }) => {
  const { colors } = useTheme();
  const body = (
    <>
      <InitialBadge name={name} type={type} />
      <View style={styles.flex}>
        <View style={styles.rowTitle}>
          <Text numberOfLines={1} style={[typography.bodyStrong, styles.shrink, { color: colors.textStrong }]}>
            {name || 'สมาชิก'}
          </Text>
          {type === 'business' ? <TypeTag type="business" /> : null}
        </View>
        {!!meta && (
          <Text numberOfLines={1} style={[typography.caption, { color: colors.textMuted }]}>
            {meta}
          </Text>
        )}
        {!!hint && (
          <Text numberOfLines={1} style={[typography.caption, { color: colors.goldDeep }]}>
            {hint}
          </Text>
        )}
      </View>
    </>
  );

  return (
    <View
      style={[
        styles.row,
        { borderColor: highlighted ? colors.gold : colors.divider, backgroundColor: highlighted ? colors.goldSoft : 'transparent' },
      ]}
    >
      {onPress ? (
        <Pressable
          onPress={onPress}
          accessibilityRole="button"
          accessibilityLabel={accessibilityLabel || name || 'สมาชิก'}
          style={({ pressed }) => [styles.rowMain, pressed && { opacity: 0.7 }]}
        >
          {body}
          {chevron ? <Icon name="caret-right" size={16} color={colors.textFaint} weight="bold" /> : null}
        </Pressable>
      ) : (
        <View style={styles.rowMain}>{body}</View>
      )}
      {onPath ? (
        <Pressable
          onPress={onPath}
          hitSlop={8}
          accessibilityRole="button"
          accessibilityLabel={`ดูเส้นทางในผังของ ${name || 'สมาชิก'}`}
          style={({ pressed }) => [styles.pathBtn, { backgroundColor: colors.navySoft }, pressed && { opacity: 0.7 }]}
        >
          <Icon name="path" size={18} color={colors.navy} />
        </Pressable>
      ) : null}
    </View>
  );
};

// =====================================================
// การ์ดของฉัน (หัวทุกแท็บ)
// =====================================================

export const MeCard: React.FC<{
  name: string;
  avatarUri?: string | null;
  memberCode: string | null;
  type: MemberType;
  stats: Array<{ label: string; value: number }>;
}> = ({ name, avatarUri, memberCode, type, stats }) => {
  const { colors } = useTheme();
  return (
    <Card3D gradientBorder padding={spacing.lg} style={styles.meCard}>
      <View style={styles.meTop}>
        <PersonAvatar uri={avatarUri} name={name} size={52} ring="gold" />
        <View style={styles.flex}>
          <Text numberOfLines={1} style={[typography.serifSm, { color: colors.textStrong }]}>
            {name}
          </Text>
          <Text numberOfLines={1} selectable style={[typography.caption, { color: colors.textMuted }]}>
            รหัสสมาชิก {memberCode || '-'}
          </Text>
        </View>
        <TypeTag type={type} />
      </View>
      {stats.length > 0 && (
        <View style={[styles.meStats, { borderTopColor: colors.divider }]}>
          {stats.map((s) => (
            <View key={s.label} style={styles.meStat}>
              <Text style={[typography.h2, { color: colors.textStrong }]}>{fmtCount(s.value)}</Text>
              <Text numberOfLines={2} style={[typography.micro, styles.center, { color: colors.textMuted }]}>
                {s.label}
              </Text>
            </View>
          ))}
        </View>
      )}
    </Card3D>
  );
};

// =====================================================
// ข้อความหมายเหตุสั้น
// =====================================================

export const NoteLine: React.FC<{ icon?: IconName; children: React.ReactNode; style?: StyleProp<ViewStyle> }> = ({
  icon = 'info',
  children,
  style,
}) => {
  const { colors } = useTheme();
  return (
    <View style={[styles.note, { backgroundColor: colors.navySoft }, style]}>
      <Icon name={icon} size={16} color={colors.navy} />
      <Text style={[typography.caption, styles.flex, { color: colors.text }]}>{children}</Text>
    </View>
  );
};

// =====================================================
// hook ค้นหาแบบหน่วงเวลา (พิมพ์ต่อเนื่องไม่ยิงทุกตัวอักษร · คำตอบเก่าที่มาช้าถูกทิ้ง)
// =====================================================

export function useTreeSearch<T>(searchFn: (q: string) => Promise<ApiResult<T[]>>, delayMs: number = 400) {
  const [q, setQ] = useState('');
  const [hits, setHits] = useState<T[]>([]);
  const [searching, setSearching] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const seq = useRef(0);
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const mounted = useRef(true);

  useEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
      if (timer.current) clearTimeout(timer.current);
    };
  }, []);

  const onChange = useCallback(
    (text: string) => {
      setQ(text);
      if (timer.current) clearTimeout(timer.current);
      const my = ++seq.current;
      const term = text.trim();
      if (term.length < 2) {
        setHits([]);
        setSearching(false);
        setError(null);
        return;
      }
      setSearching(true);
      timer.current = setTimeout(async () => {
        const result = await searchFn(term);
        if (!mounted.current || my !== seq.current) return;
        if (result.success) {
          setHits(Array.isArray(result.data) ? result.data : []);
          setError(null);
        } else {
          setHits([]);
          setError(result.message);
        }
        setSearching(false);
      }, delayMs);
    },
    [searchFn, delayMs]
  );

  const clear = useCallback(() => onChange(''), [onChange]);

  return { q, onChange, clear, hits, searching, error, active: q.trim().length >= 2 };
}

const styles = StyleSheet.create({
  flex: { flex: 1, minWidth: 0 },
  shrink: { flexShrink: 1 },
  center: { textAlign: 'center' },
  initial: {
    alignItems: 'center',
    justifyContent: 'center',
    borderWidth: 1.5,
  },
  search: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    minHeight: MIN_TOUCH,
    paddingHorizontal: spacing.md,
    borderRadius: radii.md,
    borderWidth: 1,
  },
  searchInput: {
    flex: 1,
    paddingVertical: spacing.sm,
  },
  segment: {
    flexDirection: 'row',
    padding: spacing.xs,
    borderRadius: radii.lg,
    borderWidth: 1,
    gap: spacing.xs,
  },
  segmentItem: {
    flex: 1,
    minHeight: MIN_TOUCH,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: spacing.xs,
    paddingHorizontal: spacing.xs,
    borderRadius: radii.md,
    borderWidth: 1,
    borderColor: 'transparent',
  },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    borderBottomWidth: 1,
    borderRadius: radii.sm,
    paddingRight: spacing.xs,
  },
  rowMain: {
    flex: 1,
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    minHeight: 60,
    paddingVertical: spacing.sm,
    paddingHorizontal: spacing.xs,
  },
  rowTitle: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.xs,
  },
  pathBtn: {
    width: MIN_TOUCH - 4,
    height: MIN_TOUCH - 4,
    borderRadius: radii.pill,
    alignItems: 'center',
    justifyContent: 'center',
  },
  meCard: {
    marginBottom: spacing.lg,
  },
  meTop: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  meStats: {
    flexDirection: 'row',
    marginTop: spacing.md,
    paddingTop: spacing.md,
    borderTopWidth: 1,
  },
  meStat: {
    flex: 1,
    alignItems: 'center',
    paddingHorizontal: spacing.xs,
  },
  note: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
    padding: spacing.md,
    borderRadius: radii.md,
  },
});
