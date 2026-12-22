/**
 * หน้าน้อง Eve ในแอปต้องตรงกับบนเว็บ (avatar.blade.php) — อ่านค่าจาก CSS จริงมาเทียบ
 *
 * รัน: npx jest components/eve/__tests__/eveFace.test.ts
 */

import * as fs from 'fs';
import * as path from 'path';
import { describe, expect, it } from '@jest/globals';
import { BROWS, EVE_COLORS, type EveViseme, eyes, mouth, mouthPath, nextViseme, NOSE } from '../eveFace';

const blade = path.resolve(__dirname, '../../../../resources/views/components/eve/avatar.blade.php');
const css = fs.existsSync(blade) ? fs.readFileSync(blade, 'utf8') : '';
const num = (re: RegExp): number => Number(re.exec(css)?.[1]);

(css ? describe : describe.skip)('ตรงกับ CSS บนเว็บ', () => {
  it('ตา: ตำแหน่งและขนาดเดียวกับ .eve-eye', () => {
    const left = num(/\.eve-eye\.l\{left:([\d.]+)%/);
    const w = num(/\.eve-eye\{[^}]*width:([\d.]+)%/);
    const top = num(/\.eve-eye\{[^}]*top:([\d.]+)%/);
    const [l, r] = eyes('idle');
    expect(l.eye.cx - l.eye.rx).toBeCloseTo(383 + (254 * left) / 100);
    expect(r.eye.cx + r.eye.rx).toBeCloseTo(637 - (254 * left) / 100);
    expect(l.eye.rx * 2).toBeCloseTo((254 * w) / 100);
    expect(l.eye.cy - l.eye.ry).toBeCloseTo(175 + (210 * top) / 100);
  });
  it('คิ้วสมมาตรซ้ายขวา · จมูกอยู่กลางหน้า', () => {
    expect((BROWS[0].cx + BROWS[1].cx) / 2).toBeCloseTo(510);
    expect(NOSE.cx).toBeCloseTo(510);
  });
  it('รูปปากตอนพูดทุกแบบ: กว้าง/สูงเท่ากับคลาส eve-v-*', () => {
    for (const v of ['mbp', 'aa', 'ee', 'oo', 'eh', 'fv', 'rest'] as EveViseme[]) {
      const m = mouth('talking', v);
      if (m.kind !== 'open') throw new Error(v);
      const rule = new RegExp(`\\.eve-v-${v} \\.eve-mouth\\{width:([\\d.]+)%;height:([\\d.]+)%`).exec(css);
      expect(m.w).toBeCloseTo((254 * Number(rule?.[1])) / 100);
      expect(m.h).toBeCloseTo((210 * Number(rule?.[2])) / 100);
    }
  });
  it('สีตา คิ้ว จมูก ลิ้น เป็นสีเดียวกับเว็บ', () => {
    for (const c of [EVE_COLORS.eye, EVE_COLORS.brow, EVE_COLORS.nose, EVE_COLORS.smile, EVE_COLORS.tongue]) expect(css).toContain(c);
  });
});

describe('ท่าปาก', () => {
  it('อารมณ์อื่นไม่ใช้ปากพูด · เส้นรอบปากไม่มีเลขเสีย', () => {
    expect(mouth('idle', 'aa').kind).toBe('smile');
    for (const e of ['talking', 'happy'] as const) {
      const m = mouth(e, 'oo');
      if (m.kind !== 'open') throw new Error(e);
      expect(mouthPath(m)).not.toMatch(/NaN|undefined|--/);
    }
  });
  it('เลี่ยงท่าซ้ำติดกัน', () => {
    const seq = [0, 0.25];   // สุ่มได้ aa ซ้ำ → สุ่มใหม่ได้ ee
    expect(nextViseme('aa', () => seq.shift() ?? 0)).toBe('ee');
  });
});
