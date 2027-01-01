/**
 * อวาตาร์น้อง Eve ในแอป — ตัวเดียวกับบนเว็บ (<x-eve.avatar>)
 *
 * crop = ซูมเฉพาะหน้าเป็นวงกลม (แบบเดียวกับการ์ดสอนบนเว็บ) · ไม่ crop = เต็มตัว
 * emotion: idle / talking (ปากขยับ) / thinking / happy · กะพริบตาเองทุก ~4.6 วิ
 * happy เป็นท่าชั่วครู่ (ตาปิดโค้ง ปากอ้า): ครบ HAPPY_MS หรือพูดจบแล้ว = กลับหน้าปกติเอง ไม่ค้าง
 * เครื่องที่ตั้ง "ลดการเคลื่อนไหว" = ไม่กะพริบ ปากค้างท่าแง้ม (เหมือนเว็บ)
 */

import React, { useEffect, useId, useState } from 'react';
import { AccessibilityInfo, Image, type StyleProp, View, type ViewStyle } from 'react-native';
import Svg, { ClipPath, Defs, Ellipse, G, Path, Rect, Text as SvgText } from 'react-native-svg';
import {
  BROWS,
  EVE_COLORS,
  type EveEmotion,
  type EveViseme,
  eyes,
  HAPPY_EYES,
  mouth,
  mouthPath,
  nextViseme,
  NOSE,
} from './eveFace';

// eslint-disable-next-line @typescript-eslint/no-require-imports
const BODY = require('@/assets/images/eve/eve-body.webp');

const BLINK_EVERY_MS = 4600;
const BLINK_MS = 140;
/** หน้าดีใจโชว์นานเท่านี้แล้วกลับหน้าปกติ (เท่ากับ HAPPY_MS ใน eve/widget.blade.php บนเว็บ) */
const HAPPY_MS = 2600;

export interface EveAvatarProps {
  size: number;
  crop?: boolean;
  emotion?: EveEmotion;
  style?: StyleProp<ViewStyle>;
}

/** อารมณ์ที่วาดจริง — ผู้เรียกส่ง happy ค้างไว้ได้ หน้าไม่ค้างตาม */
function useShownEmotion(asked: EveEmotion): EveEmotion {
  const [last, setLast] = useState(asked);
  const [happyOver, setHappyOver] = useState(false);
  // ปรับตอนเรนเดอร์ (ไม่ใช่ใน effect) — พูดจบแล้วต้องไม่แวบเป็นหน้าดีใจก่อนกลับหน้าปกติ
  if (last !== asked) {
    setLast(asked);
    setHappyOver(last === 'talking');
  }
  useEffect(() => {
    if (asked !== 'happy' || happyOver) return undefined;
    const timer = setTimeout(() => setHappyOver(true), HAPPY_MS);
    return () => clearTimeout(timer);
  }, [asked, happyOver]);
  return asked === 'happy' && happyOver ? 'idle' : asked;
}

function EveAvatarBase({ size, crop = false, emotion: asked = 'idle', style }: EveAvatarProps) {
  const emotion = useShownEmotion(asked);
  const clipId = `eve-mouth-${useId().replace(/[^\w-]/g, '')}`;
  const [reduced, setReduced] = useState(false);
  const [blinking, setBlinking] = useState(false);
  const [viseme, setViseme] = useState<EveViseme>('rest');

  useEffect(() => {
    let alive = true;
    AccessibilityInfo.isReduceMotionEnabled()
      .then((on) => { if (alive) setReduced(on); })
      .catch(() => undefined);
    return () => { alive = false; };
  }, []);

  // กะพริบตา (ตอนดีใจตาโค้งอยู่แล้ว / ตอนคิดตาเหลือบบน ไม่ต้องกะพริบ — เหมือนเว็บ)
  const canBlink = !reduced && (emotion === 'idle' || emotion === 'talking');
  useEffect(() => {
    if (!canBlink) { setBlinking(false); return undefined; }
    let close: ReturnType<typeof setTimeout> | null = null;
    const loop = setInterval(() => {
      setBlinking(true);
      close = setTimeout(() => setBlinking(false), BLINK_MS);
    }, BLINK_EVERY_MS);
    return () => { clearInterval(loop); if (close) clearTimeout(close); };
  }, [canBlink]);

  // ปากขยับตอนพูด — สลับรูปทุก 90-150 ms ใกล้จังหวะพยางค์
  useEffect(() => {
    if (emotion !== 'talking') { setViseme('rest'); return undefined; }
    if (reduced) { setViseme('eh'); return undefined; }
    let timer: ReturnType<typeof setTimeout>;
    const tick = () => {
      setViseme((v) => nextViseme(v));
      timer = setTimeout(tick, 90 + Math.random() * 60);
    };
    tick();
    return () => clearTimeout(timer);
  }, [emotion, reduced]);

  // crop: ภาพทั้งตัวใหญ่ 270% เลื่อนให้หน้าอยู่กลางวง (ค่าเดียวกับ .eve-crop บนเว็บ)
  const full = crop ? size * 2.7 : size;
  const inner = crop
    ? { position: 'absolute' as const, width: full, height: full, left: -0.88 * size, top: -0.18 * size }
    : { width: full, height: full };
  const m = mouth(emotion, viseme);

  return (
    <View
      style={[{ width: size, height: size }, crop && { borderRadius: size / 2, overflow: 'hidden', backgroundColor: '#e9e0fd' }, style]}
      accessible
      accessibilityRole="image"
      accessibilityLabel="น้อง Eve"
      pointerEvents="none"
    >
      <View style={inner}>
        <Image source={BODY} style={{ width: full, height: full }} resizeMode="stretch" fadeDuration={0} />
        <Svg width={full} height={full} viewBox="0 0 1000 1000" style={{ position: 'absolute', left: 0, top: 0 }}>
          {BROWS.map((b) => (
            <Ellipse key={b.rotate} cx={b.cx} cy={b.cy} rx={b.rx} ry={b.ry} fill={EVE_COLORS.brow} transform={`rotate(${b.rotate} ${b.cx} ${b.cy})`} />
          ))}

          {emotion === 'happy'
            ? HAPPY_EYES.map((d) => <Path key={d} d={d} stroke={EVE_COLORS.eye} strokeWidth={13} strokeLinecap="round" fill="none" />)
            : eyes(emotion).map(({ eye, hi, hi2 }) => (
              blinking ? (
                <Ellipse key={eye.cx} cx={eye.cx} cy={eye.cy} rx={eye.rx} ry={eye.ry * 0.12} fill={EVE_COLORS.eye} />
              ) : (
                <G key={eye.cx}>
                  <Ellipse {...eye} fill={EVE_COLORS.eye} />
                  <Ellipse {...hi} fill="#ffffff" />
                  <Ellipse {...hi2} fill="#ffffff" opacity={0.7} />
                </G>
              )
            ))}

          <Ellipse {...NOSE} fill={EVE_COLORS.nose} opacity={0.7} />

          {m.kind === 'smile' ? (
            <Path d={m.d} stroke={EVE_COLORS.smile} strokeWidth={9} strokeLinecap="round" fill="none" />
          ) : (
            <>
              <Defs>
                <ClipPath id={clipId}><Path d={mouthPath(m)} /></ClipPath>
              </Defs>
              <G clipPath={`url(#${clipId})`}>
                <Rect x={m.x} y={m.y} width={m.w} height={m.h} fill={m.inside} />
                {m.tongue > 0 && (
                  <Ellipse cx={m.x + m.w / 2} cy={m.y + m.h * 0.84} rx={m.w * 0.31} ry={m.h * 0.22} fill={EVE_COLORS.tongue} opacity={m.tongue} />
                )}
                <Rect x={m.x} y={m.y + m.h * m.split} width={m.w} height={m.h * (1 - m.split)} fill={m.lip} />
                {m.teeth > 0 && <Rect x={m.x} y={m.y} width={m.w} height={m.h * m.teeth} fill={EVE_COLORS.teeth} />}
              </G>
            </>
          )}

          {!crop && emotion === 'happy' && <SvgText x={640} y={225} fontSize={64} fill={EVE_COLORS.spark}>✦</SvgText>}
          {!crop && emotion === 'thinking' && <SvgText x={650} y={215} fontSize={40} fill={EVE_COLORS.dots}>●●●</SvgText>}
        </Svg>
      </View>
    </View>
  );
}

export const EveAvatar = React.memo(EveAvatarBase);
