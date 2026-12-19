/**
 * GiftAnimationOverlay — แอนิเมชันฉลองตอนมีคนส่งของขวัญ (เต็มจอ แต่ไม่บังการกด: pointerEvents="none")
 *
 * ใช้: วางไว้ชั้นบนสุดของหน้าจอ (นอก ScrollView) แล้วสั่งเล่นผ่าน ref
 *   const overlayRef = useRef<GiftAnimationOverlayHandle>(null);
 *   overlayRef.current?.play({ emoji: '🐋', animation: 'whale', tier: 'legendary', title: 'สมชาย ส่ง ปลาวาฬ x1' });
 *   <GiftAnimationOverlay ref={overlayRef} />
 *
 * - แต่ละคีย์มีท่าของตัวเอง: ปลาวาฬว่ายข้ามจอ · กลีบดอกไม้ร่วง · รถสปอร์ตพุ่งผ่าน · จรวดพุ่งขึ้น · หัวใจลอย · กาแฟ/ช่อดอกไม้เด้งกลางจอ · ทิป = เหรียญร่วง
 *   คีย์ที่ไม่รู้จัก → อีโมจิระเบิดออกจากกลางจอ (จำนวน/ขนาดตาม tier)
 * - ยาว ~2–3 วินาที · มาหลายอันพร้อมกัน = เข้าคิวเล่นทีละอัน (คิวเต็ม = ทิ้งอันเก่าสุดที่ยังไม่เล่น)
 * - ผู้ใช้เปิด "ลดการเคลื่อนไหว" → แสดงเป็นป้ายจางเข้า-ออกสั้นๆ แทน
 * - ใช้ Animated ของ RN + native driver (ค่าเดียวขับทุกชิ้น ไม่หน่วง JS thread)
 */

import React, { forwardRef, useCallback, useEffect, useImperativeHandle, useMemo, useRef, useState } from 'react';
import { AccessibilityInfo, Animated, Easing, StyleSheet, View, useWindowDimensions } from 'react-native';
import { Text } from '@/components/ui/Text';
import { useTheme, radii, spacing, typography, withAlpha } from '@/theme';
import type { GiftTier } from '@/services/api/giftsApi';

export interface GiftOverlayEvent {
  /** อีโมจิของสติ๊กเกอร์ */
  emoji: string;
  /** คีย์แอนิเมชันจาก server */
  animation: string;
  tier: GiftTier;
  /** ข้อความบนป้าย เช่น "สมชาย ส่ง ปลาวาฬ x2" */
  title?: string;
  /** บรรทัดรอง เช่น ยอดเงิน */
  subtitle?: string;
  /** จำนวนชิ้น (ใช้เพิ่มความแน่นของแอนิเมชันเล็กน้อย) */
  quantity?: number;
}

export interface GiftAnimationOverlayHandle {
  play: (event: GiftOverlayEvent) => void;
  clear: () => void;
}

/** เก็บคิวไว้ไม่เกินนี้ (ไลฟ์คนส่งรัวๆ ไม่ให้เล่นค้างเป็นนาที) */
const MAX_QUEUE = 8;
const REDUCED_MS = 1400;

interface QueuedEvent extends GiftOverlayEvent {
  key: number;
}

// =====================================================
// ชิ้นส่วนแอนิเมชัน — ทุกชิ้นขับด้วย progress เดียว (0→1)
// =====================================================

interface Particle {
  emoji: string;
  size: number;
  /** ช่วงเวลาของชิ้นนี้ (สัดส่วนของ progress) */
  t: [number, number];
  /** คีย์เฟรม (กระจายเท่าๆ กันในช่วง t) — พิกัดคือจุดศูนย์กลางของอีโมจิ */
  x: number[];
  y: number[];
  o?: number[];
  s?: number[];
  /** องศา */
  r?: number[];
}

const rand = (min: number, max: number) => min + Math.random() * (max - min);
const pick = <T,>(list: T[]): T => list[Math.floor(Math.random() * list.length)];

const tierScale: Record<GiftTier, number> = { small: 1, medium: 1.25, large: 1.6, legendary: 2 };
const tierCount: Record<GiftTier, number> = { small: 8, medium: 12, large: 16, legendary: 22 };

/** สร้างชิ้นส่วนตามคีย์แอนิเมชัน */
const buildParticles = (ev: GiftOverlayEvent, w: number, h: number): { particles: Particle[]; duration: number } => {
  const scale = tierScale[ev.tier] ?? 1;
  const extra = Math.min(6, Math.max(0, (ev.quantity ?? 1) - 1));
  const count = (tierCount[ev.tier] ?? 8) + extra;
  const big = 64 * scale;
  const cx = w / 2;
  const cy = h / 2;
  const out: Particle[] = [];

  switch (ev.animation) {
    case 'heart': {
      // หัวใจลอยขึ้นจากด้านล่าง ส่ายซ้ายขวา
      const hearts = ['❤️', '💖', '💗', '💕', ev.emoji];
      for (let i = 0; i < count + 4; i += 1) {
        const x0 = rand(w * 0.15, w * 0.85);
        const drift = rand(-50, 50);
        const start = rand(0, 0.45);
        out.push({
          emoji: pick(hearts),
          size: rand(26, 44) * Math.min(scale, 1.4),
          t: [start, Math.min(1, start + rand(0.45, 0.6))],
          x: [x0, x0 + drift, x0 - drift / 2, x0 + drift],
          y: [h + 30, h * 0.7, h * 0.45, h * 0.2],
          o: [0, 1, 1, 0],
          s: [0.6, 1, 1.1, 0.9],
        });
      }
      return { particles: out, duration: 2600 };
    }
    case 'flower':
    case 'bouquet': {
      // กลีบดอกไม้ร่วงจากด้านบน หมุนไปมา (ช่อดอกไม้ = มีช่อใหญ่เด้งกลางจอด้วย)
      const petals = ['🌸', '🌺', '🌷', '💮', '🏵️'];
      for (let i = 0; i < count + 6; i += 1) {
        const x0 = rand(0, w);
        const start = rand(0, 0.4);
        const sway = rand(30, 70);
        out.push({
          emoji: pick(petals),
          size: rand(22, 38),
          t: [start, Math.min(1, start + rand(0.5, 0.6))],
          x: [x0, x0 + sway, x0 - sway, x0 + sway / 2],
          y: [-40, h * 0.35, h * 0.7, h + 40],
          o: [0, 1, 1, 0.2],
          r: [0, rand(90, 200), rand(-60, 60), rand(200, 360)],
        });
      }
      if (ev.animation === 'bouquet') {
        out.push({
          emoji: ev.emoji || '💐',
          size: big * 1.3,
          t: [0.05, 0.95],
          x: [cx, cx, cx, cx, cx],
          y: [cy, cy, cy - 10, cy, cy],
          o: [0, 1, 1, 1, 0],
          s: [0.2, 1.25, 1, 1.05, 0.8],
          r: [-20, 8, -4, 0, 0],
        });
      }
      return { particles: out, duration: 2800 };
    }
    case 'coffee': {
      // แก้วกาแฟเด้งกลางจอ + ไอร้อนลอยขึ้น
      out.push({
        emoji: ev.emoji || '☕',
        size: big * 1.2,
        t: [0, 1],
        x: [cx, cx, cx, cx, cx],
        y: [cy + 40, cy, cy, cy, cy - 20],
        o: [0, 1, 1, 1, 0],
        s: [0.3, 1.2, 1, 1, 0.9],
      });
      for (let i = 0; i < 7; i += 1) {
        const x0 = cx + rand(-30, 30);
        const start = 0.15 + i * 0.08;
        out.push({
          emoji: pick(['💨', '✨', '♨️']),
          size: rand(20, 30),
          t: [start, Math.min(1, start + 0.4)],
          x: [x0, x0 + rand(-20, 20), x0 + rand(-30, 30)],
          y: [cy - big * 0.5, cy - big, cy - big * 1.6],
          o: [0, 0.9, 0],
        });
      }
      return { particles: out, duration: 2200 };
    }
    case 'sports_car': {
      // รถสปอร์ตพุ่งจากซ้ายไปขวา + ควันตามหลัง
      const y0 = h * 0.62;
      out.push({
        emoji: ev.emoji || '🏎️',
        size: big * 1.3,
        t: [0.05, 0.75],
        x: [-big * 1.5, cx - 30, cx + 30, w + big * 1.5],
        y: [y0, y0 - 4, y0 + 4, y0],
        s: [1, 1.05, 1.05, 1],
      });
      for (let i = 0; i < 10; i += 1) {
        const start = 0.08 + i * 0.05;
        const xHit = -big + (w + big * 2) * (i / 10);
        out.push({
          emoji: pick(['💨', '💨', '✨']),
          size: rand(24, 36),
          t: [start, Math.min(1, start + 0.35)],
          x: [xHit, xHit - 40],
          y: [y0 + rand(-6, 14), y0 + rand(-10, 20)],
          o: [0.9, 0],
          s: [0.6, 1.4],
        });
      }
      return { particles: out, duration: 2400 };
    }
    case 'whale': {
      // ปลาวาฬว่ายข้ามจอจากขวาไปซ้ายแบบโยกขึ้นลง + ฟองน้ำ
      const y0 = h * 0.45;
      out.push({
        emoji: ev.emoji || '🐋',
        size: big * 1.6,
        t: [0, 1],
        x: [w + big * 1.6, w * 0.7, w * 0.45, w * 0.2, -big * 1.6],
        y: [y0, y0 - 24, y0 + 18, y0 - 16, y0],
        r: [-6, 4, -4, 4, -6],
      });
      for (let i = 0; i < 14; i += 1) {
        const start = rand(0.1, 0.75);
        const x0 = w * (1 - start) + rand(-30, 30);
        out.push({
          emoji: pick(['💦', '🫧', '💧']),
          size: rand(16, 28),
          t: [start, Math.min(1, start + 0.3)],
          x: [x0, x0 + rand(-20, 20)],
          y: [y0 - big * 0.6, y0 - big * 1.4],
          o: [0.9, 0],
        });
      }
      return { particles: out, duration: 3200 };
    }
    case 'rocket': {
      // จรวดพุ่งขึ้นจากด้านล่าง + ไฟ/ประกายตามหลัง
      out.push({
        emoji: ev.emoji || '🚀',
        size: big * 1.3,
        t: [0.05, 0.85],
        x: [cx - 20, cx - 10, cx, cx + 10],
        y: [h + big, h * 0.6, h * 0.3, -big * 2],
        r: [-45, -45, -45, -45],
        s: [0.9, 1, 1.1, 1.2],
      });
      for (let i = 0; i < 14; i += 1) {
        const start = 0.1 + i * 0.045;
        const yHit = h + big - (h + big * 3) * ((start - 0.05) / 0.8);
        out.push({
          emoji: pick(['🔥', '✨', '💫', '⭐']),
          size: rand(18, 32),
          t: [start, Math.min(1, start + 0.3)],
          x: [cx + rand(-14, 14), cx + rand(-60, 60)],
          y: [yHit + big * 0.6, yHit + big * 1.2],
          o: [1, 0],
          s: [1, 0.4],
        });
      }
      return { particles: out, duration: 2600 };
    }
    case 'tip': {
      // เหรียญ/ธนบัตรร่วงจากบน + ถุงเงินเด้งกลางจอ
      for (let i = 0; i < count + 4; i += 1) {
        const x0 = rand(w * 0.05, w * 0.95);
        const start = rand(0, 0.4);
        out.push({
          emoji: pick(['🪙', '💰', '💵', '✨']),
          size: rand(22, 36),
          t: [start, Math.min(1, start + rand(0.4, 0.55))],
          x: [x0, x0 + rand(-20, 20)],
          y: [-40, h + 40],
          r: [0, rand(-200, 200)],
        });
      }
      out.push({
        emoji: ev.emoji || '💰',
        size: big * 1.2,
        t: [0, 0.9],
        x: [cx, cx, cx, cx],
        y: [cy, cy, cy, cy],
        o: [0, 1, 1, 0],
        s: [0.3, 1.2, 1, 0.9],
      });
      return { particles: out, duration: 2400 };
    }
    default: {
      // ไม่รู้จักคีย์ → อีโมจิระเบิดออกจากกลางจอ ตาม tier
      out.push({
        emoji: ev.emoji || '🎁',
        size: big * 1.2,
        t: [0, 0.9],
        x: [cx, cx, cx, cx],
        y: [cy, cy, cy, cy],
        o: [0, 1, 1, 0],
        s: [0.2, 1.3, 1, 0.9],
      });
      for (let i = 0; i < count; i += 1) {
        const angle = (Math.PI * 2 * i) / count + rand(-0.2, 0.2);
        const dist = rand(0.25, 0.45) * Math.min(w, h) * Math.min(scale, 1.5);
        const start = rand(0.05, 0.2);
        out.push({
          emoji: i % 3 === 0 ? '✨' : ev.emoji || '🎁',
          size: rand(20, 34),
          t: [start, Math.min(1, start + 0.6)],
          x: [cx, cx + Math.cos(angle) * dist],
          y: [cy, cy + Math.sin(angle) * dist],
          o: [1, 0],
          s: [0.4, 1.1],
        });
      }
      return { particles: out, duration: 2200 };
    }
  }
};

/** แปลงคีย์เฟรมของชิ้นเป็นค่า Animated (interpolate ภายในช่วงเวลาของชิ้น) */
const track = (progress: Animated.Value, t: [number, number], values: number[], suffix?: string) => {
  const [a, b] = t;
  const end = Math.max(a + 0.001, b);
  if (values.length === 1) {
    return suffix ? `${values[0]}${suffix}` : values[0];
  }
  const inputRange = values.map((_, i) => a + ((end - a) * i) / (values.length - 1));
  return progress.interpolate({
    inputRange,
    outputRange: suffix ? values.map((v) => `${v}${suffix}`) : values,
    extrapolate: 'clamp',
  });
};

// =====================================================
// เล่นหนึ่งเหตุการณ์
// =====================================================

const GiftPlayer: React.FC<{ event: QueuedEvent; reduceMotion: boolean; onDone: () => void }> = ({
  event,
  reduceMotion,
  onDone,
}) => {
  const { colors, isDark } = useTheme();
  const { width, height } = useWindowDimensions();
  const progress = useRef(new Animated.Value(0)).current;
  const doneRef = useRef(onDone);
  doneRef.current = onDone;

  // สร้างชิ้นครั้งเดียวต่อเหตุการณ์ (ไม่สุ่มใหม่ทุก render)
  const plan = useMemo(
    () => (reduceMotion ? { particles: [], duration: REDUCED_MS } : buildParticles(event, width, height)),
    // ขนาดจอเปลี่ยนกลางแอนิเมชันไม่ต้องสร้างใหม่
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [event.key, reduceMotion]
  );

  useEffect(() => {
    progress.setValue(0);
    const anim = Animated.timing(progress, {
      toValue: 1,
      duration: plan.duration,
      easing: Easing.linear,
      useNativeDriver: true,
    });
    anim.start(({ finished }) => {
      if (finished) doneRef.current();
    });
    return () => anim.stop();
  }, [plan, progress]);

  // ป้ายชื่อคนส่ง: จางเข้า-ค้าง-จางออก
  const bannerOpacity = progress.interpolate({ inputRange: [0, 0.12, 0.85, 1], outputRange: [0, 1, 1, 0], extrapolate: 'clamp' });
  const bannerShift = progress.interpolate({ inputRange: [0, 0.12], outputRange: [-12, 0], extrapolate: 'clamp' });

  const banner = (!!event.title || reduceMotion) && (
    <Animated.View
      style={[
        styles.banner,
        reduceMotion && styles.bannerCenter,
        {
          backgroundColor: withAlpha(isDark ? '#141925' : '#FFFFFF', 0.94),
          borderColor: colors.gold,
          opacity: bannerOpacity,
          transform: reduceMotion ? [] : [{ translateY: bannerShift }],
        },
      ]}
    >
      <Text style={styles.bannerEmoji}>{event.emoji || '🎁'}</Text>
      <View style={styles.bannerText}>
        {!!event.title && (
          <Text numberOfLines={2} style={[typography.bodyStrong, { color: colors.textStrong }]}>
            {event.title}
          </Text>
        )}
        {!!event.subtitle && (
          <Text numberOfLines={1} style={[typography.caption, { color: colors.goldDeep }]}>
            {event.subtitle}
          </Text>
        )}
      </View>
    </Animated.View>
  );

  return (
    <View style={StyleSheet.absoluteFill} pointerEvents="none">
      {plan.particles.map((p, i) => {
        const half = p.size / 2;
        const transform: any[] = [
          { translateX: track(progress, p.t, p.x.map((v) => v - half)) },
          { translateY: track(progress, p.t, p.y.map((v) => v - half)) },
        ];
        if (p.s) transform.push({ scale: track(progress, p.t, p.s) });
        if (p.r) transform.push({ rotate: track(progress, p.t, p.r, 'deg') });
        // ก่อนถึงเวลาของชิ้น = ซ่อน (กันชิ้นค้างที่จุดเริ่ม)
        const visible = progress.interpolate({
          inputRange: [0, Math.max(0, p.t[0] - 0.001), p.t[0], p.t[1], Math.min(1, p.t[1] + 0.001)],
          outputRange: [0, 0, 1, 1, 0],
          extrapolate: 'clamp',
        });
        const opacity = p.o ? Animated.multiply(visible, track(progress, p.t, p.o) as Animated.AnimatedInterpolation<number>) : visible;
        return (
          <Animated.Text
            key={i}
            allowFontScaling={false}
            style={[styles.particle, { fontSize: p.size, lineHeight: p.size * 1.2, width: p.size * 1.3, opacity, transform }]}
          >
            {p.emoji}
          </Animated.Text>
        );
      })}
      {banner}
    </View>
  );
};

// =====================================================
// ตัว overlay + คิว
// =====================================================

export const GiftAnimationOverlay = forwardRef<GiftAnimationOverlayHandle>(function GiftAnimationOverlay(_props, ref) {
  const [queue, setQueue] = useState<QueuedEvent[]>([]);
  const [reduceMotion, setReduceMotion] = useState(false);
  const keyRef = useRef(0);

  // ผู้ใช้เปิด "ลดการเคลื่อนไหว" → เล่นแบบป้ายสั้น
  useEffect(() => {
    let alive = true;
    AccessibilityInfo.isReduceMotionEnabled()
      .then((on) => {
        if (alive) setReduceMotion(on);
      })
      .catch(() => {});
    const sub = AccessibilityInfo.addEventListener('reduceMotionChanged', (on) => setReduceMotion(on));
    return () => {
      alive = false;
      sub.remove();
    };
  }, []);

  useImperativeHandle(
    ref,
    () => ({
      play: (event) => {
        keyRef.current += 1;
        const item: QueuedEvent = { ...event, key: keyRef.current };
        setQueue((prev) => {
          const next = [...prev, item];
          // คิวเต็ม → ทิ้งอันที่ยังไม่เล่นที่เก่าสุด (อันแรกกำลังเล่นอยู่ ไม่ตัดกลางคัน)
          return next.length > MAX_QUEUE ? [next[0], ...next.slice(next.length - (MAX_QUEUE - 1))] : next;
        });
      },
      clear: () => setQueue([]),
    }),
    []
  );

  const current = queue[0];
  const onDone = useCallback(() => setQueue((prev) => prev.slice(1)), []);

  if (!current) return null;
  return (
    <View style={[StyleSheet.absoluteFill, styles.root]} pointerEvents="none">
      <GiftPlayer key={current.key} event={current} reduceMotion={reduceMotion} onDone={onDone} />
    </View>
  );
});

const styles = StyleSheet.create({
  root: {
    zIndex: 999,
    elevation: 999,
  },
  particle: {
    position: 'absolute',
    left: 0,
    top: 0,
    textAlign: 'center',
  },
  banner: {
    position: 'absolute',
    top: '14%',
    alignSelf: 'center',
    maxWidth: '86%',
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    paddingVertical: spacing.sm,
    paddingHorizontal: spacing.lg,
    borderRadius: radii.pill,
    borderWidth: 1.5,
  },
  bannerCenter: {
    top: '42%',
  },
  bannerEmoji: {
    fontSize: 28,
    lineHeight: 36,
  },
  bannerText: {
    flexShrink: 1,
  },
});

export default GiftAnimationOverlay;
