/**
 * ตัวช่วยของหน้าผังสมาชิก (ฟังก์ชันล้วน ไม่แตะ React)
 *
 * คำในแอป (นโยบาย Google Play): พูดถึงแค่โครงสร้างผัง — ชื่อ รหัส ชั้น ประเภทสมาชิก
 * ห้ามมีคำเรื่องรายได้ คอมมิชชั่น ค่าบริหาร โบนัส เปอร์เซ็นต์ คะแนน PV รักษายอด พีระมิด ดาวน์ไลน์/อัปไลน์ สายงาน MLM
 */

import type { MemberType, TreeRing, TreeMember } from '@/services/api/memberTreeApi';

/** ชื่อประเภทสมาชิก */
export const typeLabel = (type: MemberType | string | null | undefined): string =>
  type === 'business' ? 'นักธุรกิจ' : 'ผู้บริโภค';

/** ตัวเลขแบบไทย มีจุลภาค */
export const fmtCount = (value: number | null | undefined): string => {
  const n = Number(value);
  return Number.isFinite(n) ? Math.round(n).toLocaleString('th-TH') : '0';
};

/** วันที่สั้นแบบไทย เช่น "18 ธ.ค. 69" · ค่าผิด = "-" */
export const fmtThaiDate = (iso: string | null | undefined): string => {
  if (!iso) return '-';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '-';
  try {
    return d.toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: '2-digit' });
  } catch {
    return `${d.getDate()}/${d.getMonth() + 1}/${d.getFullYear()}`;
  }
};

/** ตัวอักษรแรกของชื่อ (ใช้ในวงกลมแทนรูป) */
export const initialOf = (name: string | null | undefined): string => {
  const trimmed = (name || '').trim();
  return trimmed ? trimmed.charAt(0).toUpperCase() : '?';
};

// =====================================================
// วงแหวน 5 ชั้น (ผังผู้บริโภค)
// =====================================================

/** รัศมีของวงชั้นที่ level เป็น % ของความกว้างกล่อง (วง 1 ในสุด · วง 5 = 49% เกือบเต็มกล่อง) */
export const ringRadiusPct = (level: number): number => 14 + level * 7;

export interface RingPin extends TreeMember {
  /** ตำแหน่งกลางจุด เป็น % ของกล่อง */
  x: number;
  y: number;
}

export interface RingMore {
  level: number;
  /** จำนวนที่ไม่ได้วาดเป็นจุด */
  n: number;
  x: number;
  y: number;
}

/**
 * วางจุดสมาชิกรอบวงของแต่ละชั้น (หมุนแต่ละวงไม่ให้จุดเรียงตรงกัน) + ป้าย "+N" เมื่อคนเกินที่วาด
 * สูตรเดียวกับหน้าเว็บ (genealogy.blade.php)
 *
 * sizePx + minGapPx: จอมือถือเล็กกว่าเว็บ — วงหนึ่งวาดได้ไม่เกิน (ความยาวรอบวง ÷ minGapPx) จุด
 * จุดไม่ซ้อนกันและพื้นที่แตะไม่ทับกัน ที่เหลือรวมเข้าป้าย "+N"
 * วงที่มีป้าย "+N" เว้นช่องบนวงไว้ให้ป้าย (labelPx) — ป้ายไม่บังจุด และแตะจุดได้ทุกจุด
 */
export const layoutRings = (
  rings: TreeRing[],
  sizePx?: number,
  minGapPx = 20,
  labelPx = 44
): { pins: RingPin[]; mores: RingMore[] } => {
  const pins: RingPin[] = [];
  const mores: RingMore[] = [];
  for (const ring of rings) {
    const r = ringRadiusPct(ring.level);
    const offset = ring.level * 0.7;

    if (!sizePx || sizePx <= 0) {
      // ยังไม่รู้ขนาดจอ — วางแบบหน้าเว็บ
      const n = ring.members.length;
      ring.members.forEach((m, j) => {
        const a = offset + (2 * Math.PI * j) / Math.max(n, 1);
        pins.push({ ...m, x: 50 + r * Math.cos(a), y: 50 + r * Math.sin(a) });
      });
      if (ring.count > n) {
        mores.push({ level: ring.level, n: ring.count - n, x: 50 + r * 0.72, y: 50 - r * 0.72 });
      }
      continue;
    }

    const radiusPx = (r / 100) * sizePx;
    const circ = 2 * Math.PI * radiusPx;
    const overflow = ring.count > ring.members.length || ring.members.length > Math.floor(circ / minGapPx);
    const gapAngle = overflow ? Math.min(Math.PI, labelPx / radiusPx) : 0;
    const fit = Math.max(1, Math.floor((circ - (overflow ? labelPx : 0)) / minGapPx));
    const members = ring.members.slice(0, fit);
    const n = members.length;
    members.forEach((m, j) => {
      const a = overflow
        ? offset + gapAngle / 2 + ((2 * Math.PI - gapAngle) * (j + 0.5)) / n
        : offset + (2 * Math.PI * j) / Math.max(n, 1);
      pins.push({ ...m, x: 50 + r * Math.cos(a), y: 50 + r * Math.sin(a) });
    });
    if (ring.count > n) {
      // ป้ายอยู่กลางช่องที่เว้นไว้
      mores.push({ level: ring.level, n: ring.count - n, x: 50 + r * Math.cos(offset), y: 50 + r * Math.sin(offset) });
    }
  }
  return { pins, mores };
};

// =====================================================
// แถบรายชั้น (ผังผู้บริหาร 20 ชั้น)
// =====================================================

/** ความยาวแถบของชั้น (0..1) เทียบกับชั้นที่มีคนมากสุด — มีคน = อย่างน้อย 0.08 ให้มองเห็น */
export const tierRatio = (count: number, max: number): number => {
  if (count <= 0 || max <= 0) return 0;
  return Math.max(0.08, Math.min(1, count / max));
};
