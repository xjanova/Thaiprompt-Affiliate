/**
 * หน้าของน้อง Eve — ตัวเดียวกับบนเว็บ (resources/views/components/eve/avatar.blade.php)
 *
 * ตัว/ผม = ภาพ eve-body.webp (แปลงจาก public/images/eve/eve-body.svg ของเว็บ ที่ลบตา/ปากออกแล้ว)
 * คิ้ว ตา จมูก ปาก = วาดทับด้วยรูปทรงด้านล่าง ตำแหน่งแปลงจาก % ใน CSS ของเว็บ มาเป็นหน่วยเดียว
 *   ภาพทั้งตัว = 1000 x 1000 · กรอบหน้าใน CSS (left 38.3% top 17.5% width 25.4% height 21%) = x 383 y 175 กว้าง 254 สูง 210
 *
 * ⚠️ แก้หน้าบนเว็บเมื่อไหร่ ต้องแก้ที่นี่ให้ตรงกัน
 */

export type EveEmotion = 'idle' | 'talking' | 'thinking' | 'happy';
export type EveViseme = 'rest' | 'mbp' | 'aa' | 'ee' | 'oo' | 'eh' | 'fv';

const FX = 383;
const FY = 175;
const FW = 254;
const FH = 210;
const px = (p: number) => FX + (FW * p) / 100;
const py = (p: number) => FY + (FH * p) / 100;
const pw = (p: number) => (FW * p) / 100;
const ph = (p: number) => (FH * p) / 100;

export const EVE_COLORS = {
  brow: '#5a4a52',
  eye: '#3a2d3a',
  nose: '#e3a890',
  smile: '#b56b7e',
  teeth: '#ffffff',
  tongue: '#d4657f',
  spark: '#ffce4d',
  dots: '#7a5cff',
};

export type Ellipse = { cx: number; cy: number; rx: number; ry: number };

const box = (left: number, top: number, w: number, h: number): Ellipse => ({
  cx: px(left + w / 2),
  cy: py(top + h / 2),
  rx: pw(w) / 2,
  ry: ph(h) / 2,
});

export const BROWS = [
  { ...box(12, 16, 19, 3.4), rotate: -7 },
  { ...box(69, 16, 19, 3.4), rotate: 7 },
];
export const NOSE = box(47.5, 55, 5, 6);

/** ตา + ประกายในตา · thinking = ตาเหลือบบน */
export function eyes(emotion: EveEmotion): { eye: Ellipse; hi: Ellipse; hi2: Ellipse }[] {
  const thinking = emotion === 'thinking';
  const top = thinking ? 34 : 38;
  const h = thinking ? 20 : 25;
  const hiTop = thinking ? 6 : 12;
  return [20, 63].map((left) => ({
    eye: box(left, top, 17, h),
    // % ของประกายเทียบกับขนาดตา (กว้าง 17% ของหน้า)
    hi: box(left + 17 * 0.44, top + (h * hiTop) / 100, 17 * 0.34, h * 0.3),
    hi2: box(left + 17 * 0.16, top + h * 0.66, 17 * 0.2, h * 0.18),
  }));
}

/** ตาโค้งตอนดีใจ — เส้นโค้งลง (เว็บใช้ border-bottom ของกล่องมน) */
export const HAPPY_EYES = [20, 63].map((left) => {
  const x1 = px(left);
  const x2 = px(left + 17);
  const y = py(46 + 12 * 0.6);
  return `M ${x1} ${y} Q ${(x1 + x2) / 2} ${y + ph(12) * 0.8} ${x2} ${y}`;
});

export type Mouth =
  | { kind: 'smile'; d: string }
  | {
    kind: 'open';
    x: number; y: number; w: number; h: number;
    /** รัศมีมุม (แนวนอน/แนวตั้ง) */
    rx: number; ry: number;
    inside: string; lip: string;
    /** เส้นแบ่งในปาก/ริมฝีปากล่าง (0-1 ของความสูง) */
    split: number;
    /** ความสูงฟันบน 0-1 ของความสูงปาก (0 = ไม่เห็นฟัน) */
    teeth: number;
    tongue: number;
    /** มนเฉพาะด้านล่าง (ยิ้มกว้าง) */
    bottomOnly?: boolean;
  };

const MOUTH_TOP = 64;

const smile = (w: number, h: number): Mouth => {
  const x1 = px(50) - pw(w) / 2;
  const x2 = px(50) + pw(w) / 2;
  const y = py(MOUTH_TOP) + ph(h) * 0.5;
  return { kind: 'smile', d: `M ${x1} ${y} Q ${px(50)} ${y + ph(h) * 0.95} ${x2} ${y}` };
};

const open = (
  w: number, h: number, radius: number, split: number,
  extra: { inside?: string; lip?: string; teeth?: number; tongue?: number; bottomOnly?: boolean } = {},
): Mouth => ({
  kind: 'open',
  x: px(50) - pw(w) / 2,
  y: py(MOUTH_TOP),
  w: pw(w),
  h: ph(h),
  rx: (pw(w) * radius) / 100,
  ry: (ph(h) * radius) / 100,
  inside: extra.inside ?? '#8e3450',
  lip: extra.lip ?? '#c75d76',
  split: split / 100,
  teeth: extra.teeth ?? 0,
  tongue: extra.tongue ?? 0,
  bottomOnly: extra.bottomOnly,
});

/** รูปปากตอนพูด — ตัวเลขชุดเดียวกับคลาส eve-v-* บนเว็บ */
const VISEMES: Record<EveViseme, Mouth> = {
  mbp: open(19, 5, 40, 34),
  aa: open(20, 27, 44, 80, { inside: '#7d2c45', tongue: 0.85 }),
  ee: open(27, 11, 32, 62, { teeth: 0.34 }),
  oo: open(11, 16, 50, 58, { inside: '#7d2c45', lip: '#d0687f' }),
  eh: open(18, 16, 42, 72, { tongue: 0.45 }),
  fv: open(16, 9, 26, 50, { lip: '#d0687f', teeth: 0.56 }),
  rest: open(15, 8, 44, 46),
};

export function mouth(emotion: EveEmotion, viseme: EveViseme = 'rest'): Mouth {
  if (emotion === 'talking') return VISEMES[viseme] ?? VISEMES.rest;
  if (emotion === 'thinking') return smile(11, 7);
  if (emotion === 'happy') return open(24, 19, 50, 40, { inside: '#ffffff', lip: '#9a3b54', bottomOnly: true });
  return smile(17, 10);
}

/** ลำดับสุ่มแบบถ่วงน้ำหนักเดียวกับเว็บ (_visemeRandom) — เลี่ยงท่าซ้ำติดกัน */
const POOL: EveViseme[] = ['aa', 'eh', 'ee', 'oo', 'eh', 'aa', 'oo', 'ee', 'mbp', 'fv'];
export function nextViseme(prev: EveViseme, random: () => number = Math.random): EveViseme {
  const pick = () => POOL[Math.min(POOL.length - 1, Math.floor(random() * POOL.length))];
  const v = pick();
  return v === prev ? pick() : v;
}

/** เส้นรอบปากแบบอ้า (สี่เหลี่ยมมุมมน หรือมนเฉพาะล่าง) */
export function mouthPath(m: Extract<Mouth, { kind: 'open' }>): string {
  const { x, y, w, h } = m;
  const rx = Math.min(m.rx, w / 2);
  const ry = Math.min(m.bottomOnly ? m.ry * 1.7 : m.ry, m.bottomOnly ? h : h / 2);
  const bottom = `V ${y + h - ry} A ${rx} ${ry} 0 0 1 ${x + w - rx} ${y + h} H ${x + rx} A ${rx} ${ry} 0 0 1 ${x} ${y + h - ry}`;
  if (m.bottomOnly) return `M ${x} ${y} H ${x + w} ${bottom} Z`;
  return `M ${x + rx} ${y} H ${x + w - rx} A ${rx} ${ry} 0 0 1 ${x + w} ${y + ry} ${bottom} V ${y + ry} A ${rx} ${ry} 0 0 1 ${x + rx} ${y} Z`;
}
