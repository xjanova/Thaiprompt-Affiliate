/**
 * 🏅 ของแต่งเกียรติยศ — แสดงสีชื่อ / ป้ายข้างชื่อ / กรอบรูป ที่ผู้ใช้ "ได้รับจากคนอื่น"
 *
 * ใช้:
 *   <DecoratedName name={rider.display_name} cosmetics={rider.cosmetics} style={typography.bodyStrong} />
 *   <DecoratedName inline …/>        ← อยู่ใน <Text> ของประโยค (คอมเมนต์ไลฟ์) — ไม่ขยับ เบาสุดสำหรับรายการยาว
 *   <FramedAvatar cosmetics={…} size={40}><Image …/></FramedAvatar>
 *
 * - ไม่มีของแต่ง (null) = ชื่อ/รูปแบบเดิมทุกอย่าง
 * - ไล่สีชื่อทำทีละตัวอักษร (สระ/วรรณยุกต์ไทยติดกับพยัญชนะ) — ไม่ต้องใช้ masked-view
 * - แอนิเมชันใช้ Reanimated (วิ่งบน UI thread) · ผู้ใช้ตั้ง "ลดการเคลื่อนไหว" = ภาพนิ่ง
 * - สีทั้งหมดผ่านการกรอง #RRGGBB ที่ giftsApi แล้ว
 */

import React, { useEffect, useMemo } from 'react';
import { StyleSheet, View, type StyleProp, type TextStyle, type ViewStyle } from 'react-native';
import Animated, {
  Easing,
  cancelAnimation,
  useAnimatedStyle,
  useReducedMotion,
  useSharedValue,
  withRepeat,
  withSequence,
  withTiming,
} from 'react-native-reanimated';
import { LinearGradient } from 'expo-linear-gradient';
import { Text } from '@/components/ui/Text';
import type { CosmeticRef, UserCosmetics } from '@/services/api/giftsApi';

const FALLBACK_GOLD = '#D4A017';

// =====================================================
// ตัวช่วยสี
// =====================================================

const hexToRgb = (hex: string): [number, number, number] => {
  const h = /^#[0-9A-Fa-f]{6}$/.test(hex) ? hex.slice(1) : FALLBACK_GOLD.slice(1);
  return [parseInt(h.slice(0, 2), 16), parseInt(h.slice(2, 4), 16), parseInt(h.slice(4, 6), 16)];
};

const toHex = (n: number) => Math.max(0, Math.min(255, Math.round(n))).toString(16).padStart(2, '0');

/** สีที่ตำแหน่ง t (0–1) บนแถบไล่สี */
const colorAt = (colors: string[], t: number): string => {
  if (colors.length === 0) return FALLBACK_GOLD;
  if (colors.length === 1) return colors[0];
  const pos = Math.max(0, Math.min(1, t)) * (colors.length - 1);
  const i = Math.min(colors.length - 2, Math.floor(pos));
  const f = pos - i;
  const a = hexToRgb(colors[i]);
  const b = hexToRgb(colors[i + 1]);
  return `#${toHex(a[0] + (b[0] - a[0]) * f)}${toHex(a[1] + (b[1] - a[1]) * f)}${toHex(a[2] + (b[2] - a[2]) * f)}`;
};

/** LinearGradient ต้องมีอย่างน้อย 2 สี */
const gradientColors = (colors: string[]): [string, string, ...string[]] => {
  const c = colors.length ? colors : [FALLBACK_GOLD];
  return (c.length === 1 ? [c[0], c[0]] : c) as [string, string, ...string[]];
};

/**
 * แยกชื่อเป็นตัวอักษรที่ "ห้ามแยก" (สระบน/ล่าง วรรณยุกต์ไทย + เครื่องหมายผสม ติดตัวหน้า)
 * ชื่อยาวมากรวมเป็นก้อน (ไม่ต้องสร้าง span เป็นร้อย)
 */
const splitGlyphs = (name: string): string[] => {
  const parts = name.match(/[^\u0E31\u0E34-\u0E3A\u0E47-\u0E4E\u0300-\u036F\uFE0F\u200D][\u0E31\u0E34-\u0E3A\u0E47-\u0E4E\u0300-\u036F\uFE0F\u200D]*/gu) ?? [name];
  if (parts.length <= 40) return parts;
  const size = Math.ceil(parts.length / 40);
  const out: string[] = [];
  for (let i = 0; i < parts.length; i += size) out.push(parts.slice(i, i + size).join(''));
  return out;
};

/** ข้อความอ่านออกเสียง "ชื่อ · สีทอง ได้รับจาก … · ป้ายมงกุฎ ได้รับจาก …" */
export const cosmeticsA11yLabel = (name: string, cos: UserCosmetics | null | undefined): string => {
  if (!cos) return name;
  const parts = [name];
  if (cos.name_color) parts.push(`${cos.name_color.name_th} ได้รับจาก ${cos.name_color.given_by}`);
  cos.badges.forEach((b) => parts.push(`ป้าย${b.name_th} ได้รับจาก ${b.given_by}`));
  return parts.join(' · ');
};

// =====================================================
// แอนิเมชันวนซ้ำ (หยุดเมื่อลดการเคลื่อนไหว / ไม่มีเอฟเฟกต์)
// =====================================================

const useLoop = (active: boolean, duration: number) => {
  const reduce = useReducedMotion();
  const v = useSharedValue(0);
  useEffect(() => {
    if (!active || reduce) {
      cancelAnimation(v);
      v.value = 0;
      return;
    }
    v.value = 0;
    v.value = withRepeat(withTiming(1, { duration, easing: Easing.linear }), -1, false);
    return () => cancelAnimation(v);
  }, [active, reduce, duration, v]);
  return v;
};

// =====================================================
// ชื่อ (สี/ไล่สี + เรืองแสง)
// =====================================================

const ColoredGlyphs: React.FC<{ name: string; colorRef: CosmeticRef; style?: StyleProp<TextStyle> }> = ({ name, colorRef, style }) => {
  const glyphs = useMemo(() => splitGlyphs(name), [name]);
  const glow: TextStyle | null =
    colorRef.effect === 'glow' ? { textShadowColor: colorRef.colors[0] ?? FALLBACK_GOLD, textShadowRadius: 6, textShadowOffset: { width: 0, height: 0 } } : null;
  if (colorRef.colors.length <= 1) {
    return <Text style={[style, { color: colorRef.colors[0] ?? FALLBACK_GOLD }, glow]}>{name}</Text>;
  }
  const last = Math.max(1, glyphs.length - 1);
  return (
    <Text style={[style, glow]}>
      {glyphs.map((g, i) => (
        <Text key={i} style={{ color: colorAt(colorRef.colors, i / last) }}>
          {g}
        </Text>
      ))}
    </Text>
  );
};

export interface DecoratedNameProps {
  name: string;
  cosmetics?: UserCosmetics | null;
  /** สไตล์ตัวอักษรของชื่อ (ไม่มีของแต่ง = ใช้สีจากสไตล์นี้) */
  style?: StyleProp<TextStyle>;
  /** อยู่ใน <Text> ของประโยค — คืน span ล้วน (ไม่ขยับ) */
  inline?: boolean;
  showBadges?: boolean;
  numberOfLines?: number;
  /** ขนาดป้าย (px) โหมดบล็อก */
  badgeSize?: number;
  containerStyle?: StyleProp<ViewStyle>;
}

/**
 * ชื่อพร้อมสีเกียรติยศ + ป้ายข้างชื่อ
 */
export const DecoratedName: React.FC<DecoratedNameProps> = ({
  name,
  cosmetics,
  style,
  inline = false,
  showBadges = true,
  numberOfLines = 1,
  badgeSize = 18,
  containerStyle,
}) => {
  const nameColor = cosmetics?.name_color ?? null;
  const badges = showBadges ? cosmetics?.badges ?? [] : [];
  const pulse = useLoop(!inline && !!nameColor && (nameColor.effect === 'pulse' || nameColor.effect === 'shimmer'), nameColor?.effect === 'pulse' ? 1800 : 2600);
  const pulseStyle = useAnimatedStyle(() => ({
    opacity: 1 - Math.sin(pulse.value * Math.PI) * 0.22,
  }));

  if (inline) {
    // span ล้วน: ชื่อ + ป้ายเป็นอีโมจิบนพื้นสีอ่อน (คอมเมนต์ไลฟ์ 200 แถว ไม่มีแอนิเมชัน)
    return (
      <Text style={style}>
        {nameColor ? <ColoredGlyphs name={name} colorRef={nameColor} /> : name}
        {badges.map((b) => (
          <Text key={b.id} style={{ backgroundColor: `${b.colors[0] ?? FALLBACK_GOLD}33` }} accessibilityLabel={`ป้าย${b.name_th} ได้รับจาก ${b.given_by}`}>
            {' '}
            {b.emoji}
            {' '}
          </Text>
        ))}
      </Text>
    );
  }

  if (!nameColor && badges.length === 0) {
    // ไม่มีของแต่ง = Text เดิม · ใช้ containerStyle ด้วย (flex/flexShrink) ให้เลย์เอาต์เหมือนตอนมีของแต่ง
    return (
      <Text numberOfLines={numberOfLines} style={[containerStyle as StyleProp<TextStyle>, style]}>
        {name}
      </Text>
    );
  }

  return (
    <View style={[styles.row, containerStyle]} accessible accessibilityLabel={cosmeticsA11yLabel(name, cosmetics)}>
      <Animated.View style={[styles.shrink, nameColor ? pulseStyle : null]}>
        {nameColor ? (
          <Text numberOfLines={numberOfLines} style={style}>
            <ColoredGlyphs name={name} colorRef={nameColor} />
          </Text>
        ) : (
          <Text numberOfLines={numberOfLines} style={style}>
            {name}
          </Text>
        )}
      </Animated.View>
      {badges.map((b) => (
        <CosmeticBadge key={b.id} badge={b} size={badgeSize} />
      ))}
    </View>
  );
};

// =====================================================
// ป้ายข้างชื่อ (วงกลมไล่สี + อีโมจิ + แสงวิ่ง)
// =====================================================

export const CosmeticBadge: React.FC<{ badge: CosmeticRef; size?: number; animated?: boolean }> = ({ badge, size = 18, animated = true }) => {
  const fx = badge.effect;
  const loop = useLoop(animated && (fx === 'shimmer' || fx === 'pulse' || fx === 'bounce'), fx === 'shimmer' ? 2600 : 1600);
  const bodyStyle = useAnimatedStyle(() => {
    if (fx === 'pulse') return { transform: [{ scale: 1 + Math.sin(loop.value * Math.PI) * 0.08 }] };
    if (fx === 'bounce') return { transform: [{ translateY: -Math.abs(Math.sin(loop.value * Math.PI)) * 3 }] };
    return {};
  });
  const sweepStyle = useAnimatedStyle(() => ({
    transform: [{ translateX: (loop.value * 2.6 - 1.3) * size }, { rotate: '20deg' }],
  }));

  return (
    <Animated.View
      style={[
        styles.badge,
        { width: size, height: size, borderRadius: size / 2 },
        fx === 'glow' && { shadowColor: badge.colors[0] ?? FALLBACK_GOLD, shadowOpacity: 0.9, shadowRadius: 5, shadowOffset: { width: 0, height: 0 }, elevation: 3 },
        bodyStyle,
      ]}
      accessibilityLabel={`ป้าย${badge.name_th} ได้รับจาก ${badge.given_by}`}
    >
      <LinearGradient colors={gradientColors(badge.colors)} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={[StyleSheet.absoluteFill, { borderRadius: size / 2 }]} />
      <Text allowFontScaling={false} style={{ fontSize: size * 0.62, lineHeight: size * 0.82 }}>
        {badge.emoji}
      </Text>
      {fx === 'shimmer' && (
        <Animated.View pointerEvents="none" style={[styles.sweep, { width: size * 0.45, height: size * 1.6, top: -size * 0.3 }, sweepStyle]} />
      )}
    </Animated.View>
  );
};

// =====================================================
// กรอบรูป (วงแหวนไล่สีรอบรูปโปรไฟล์/โลโก้ร้าน)
// =====================================================

export interface FramedAvatarProps {
  cosmetics?: UserCosmetics | null;
  /** ขนาดรูปข้างใน (px) */
  size: number;
  /** ความหนากรอบ (ค่าเริ่มต้น ~8% ของรูป อย่างน้อย 2px) */
  thickness?: number;
  children: React.ReactNode;
  style?: StyleProp<ViewStyle>;
}

/**
 * กรอบรูปเกียรติยศ — ไม่มีกรอบ = คืนรูปเดิมตรงๆ (ไม่เปลี่ยนเลย์เอาต์)
 */
export const FramedAvatar: React.FC<FramedAvatarProps> = ({ cosmetics, size, thickness, children, style }) => {
  const frame = cosmetics?.frame ?? null;
  const ring = Math.max(2, Math.round(thickness ?? size * 0.08));
  const outer = size + ring * 2;
  const fx = frame?.effect;
  const loop = useLoop(!!frame && (fx === 'spin' || fx === 'pulse' || fx === 'shimmer'), fx === 'spin' ? 4000 : 1800);
  const ringStyle = useAnimatedStyle(() => {
    if (fx === 'spin') return { transform: [{ rotate: `${loop.value * 360}deg` }] };
    if (fx === 'pulse' || fx === 'shimmer') return { transform: [{ scale: 1 + Math.sin(loop.value * Math.PI) * 0.05 }] };
    return {};
  });

  if (!frame) return <View style={style}>{children}</View>;

  return (
    <View
      style={[{ width: outer, height: outer }, styles.center, style]}
      accessible
      accessibilityLabel={`กรอบ${frame.name_th} ได้รับจาก ${frame.given_by}`}
    >
      <Animated.View
        pointerEvents="none"
        style={[
          StyleSheet.absoluteFill,
          { borderRadius: outer / 2 },
          fx === 'glow' && { shadowColor: frame.colors[0] ?? FALLBACK_GOLD, shadowOpacity: 0.9, shadowRadius: 8, shadowOffset: { width: 0, height: 0 }, elevation: 4 },
          ringStyle,
        ]}
      >
        <LinearGradient
          colors={gradientColors(frame.colors.length > 1 ? [...frame.colors, frame.colors[0]] : frame.colors)}
          start={{ x: 0, y: 0 }}
          end={{ x: 1, y: 1 }}
          style={[StyleSheet.absoluteFill, { borderRadius: outer / 2 }]}
        />
      </Animated.View>
      <View style={[styles.center, styles.clip, { width: size, height: size, borderRadius: size / 2 }]}>{children}</View>
    </View>
  );
};

const styles = StyleSheet.create({
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    minWidth: 0,
    flexShrink: 1,
  },
  shrink: {
    flexShrink: 1,
    minWidth: 0,
  },
  badge: {
    alignItems: 'center',
    justifyContent: 'center',
    overflow: 'hidden',
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.6)',
  },
  sweep: {
    position: 'absolute',
    left: '30%',
    backgroundColor: 'rgba(255,255,255,0.55)',
  },
  center: {
    alignItems: 'center',
    justifyContent: 'center',
  },
  clip: {
    overflow: 'hidden',
  },
});
