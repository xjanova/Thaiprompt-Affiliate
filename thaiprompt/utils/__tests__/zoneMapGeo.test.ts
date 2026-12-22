/**
 * เรขาคณิตแผนที่เขตผู้จัดการ (utils/zoneMapGeo) — ถอด TopoJSON · ฉายแผนที่ · แตะหาอำเภอ · กรอบภาพ · ค้นหา
 *
 * ใช้ไฟล์แผนที่จริงของเว็บ (public/data/thailand-zones.topo.json) ถ้ามี + ชุดข้อมูลจำลองเล็กๆ
 * รัน: npx jest utils/__tests__/zoneMapGeo.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import * as fs from 'fs';
import * as path from 'path';
import {
  amphoeAt,
  buildZoneMapModel,
  decodeArcs,
  fitViewBox,
  inThailand,
  ringFrom,
  screenToMap,
  searchPlaces,
  shapeContains,
  unionBounds,
  type Topology,
} from '../zoneMapGeo';

// สี่เหลี่ยม 2 อำเภอติดกัน (ใช้ arc ร่วมกันตรงกลาง) ในจังหวัดเดียว ภาคเดียว
const square: Topology = {
  type: 'Topology',
  transform: { scale: [0.01, 0.01], translate: [100, 13] },
  arcs: [
    [[0, 0], [0, 100]], // 0: เส้นกลาง (100,13) → (100,14)
    [[0, 100], [-100, 0], [0, -100], [100, 0]], // 1: วงซ้าย จบที่จุดเริ่มเส้นกลาง
    [[0, 0], [100, 0], [0, 100], [-100, 0]], // 2: วงขวา
  ],
  objects: {
    amphoe: {
      type: 'GeometryCollection',
      geometries: [
        { type: 'Polygon', arcs: [[0, 1]], properties: { amp_code: '9901', amp_th: 'ซ้าย', pro_code: '99', pro_th: 'ทดสอบ', reg_royin: 'Central', lat: 13.5, lon: 99.5 } },
        { type: 'Polygon', arcs: [[2, ~0]], properties: { amp_code: '9902', amp_th: 'ขวา', pro_code: '99', pro_th: 'ทดสอบ', reg_royin: 'Central', lat: 13.5, lon: 100.5 } },
      ],
    },
    province: {
      type: 'GeometryCollection',
      geometries: [{ type: 'Polygon', arcs: [[1, 2]], properties: { pro_code: '99', pro_th: 'ทดสอบ', reg_royin: 'Central' } }],
    },
    region: {
      type: 'GeometryCollection',
      geometries: [{ type: 'MultiPolygon', arcs: [[[1, 2]]], properties: { reg_royin: 'Central' } }],
    },
  },
};

describe('decodeArcs / ringFrom', () => {
  it('ถอดพิกัดแบบสะสม (delta) + transform', () => {
    const arcs = decodeArcs(square);
    expect(arcs[0][0]).toEqual([100, 13]);
    expect(arcs[0][1][0]).toBeCloseTo(100);
    expect(arcs[0][1][1]).toBeCloseTo(14);
  });

  it('arc ติดลบ = ย้อนทิศ และไม่ซ้ำจุดต่อ', () => {
    const arcs = decodeArcs(square);
    const ring = ringFrom(arcs, [2, ~0]);
    // วงขวา 4 จุด + เส้นกลางย้อนทิศ (ตัดจุดแรกที่ซ้ำ) 1 จุด = 5 จุด ปิดวงที่ (100,13)
    expect(ring.length).toBe(5);
    expect(ring[ring.length - 1][0]).toBeCloseTo(100);
    expect(ring[ring.length - 1][1]).toBeCloseTo(13);
  });
});

describe('buildZoneMapModel (ข้อมูลจำลอง)', () => {
  const model = buildZoneMapModel(square);

  it('กว้าง 1000 หน่วย สูงตามสัดส่วน · มีครบทุกชั้น', () => {
    expect(model.width).toBe(1000);
    expect(model.height).toBeGreaterThan(400);
    expect(model.amphoes.map((a) => a.code)).toEqual(['9901', '9902']);
    expect(model.proByCode['99'].name).toBe('ทดสอบ');
    expect(model.regByKey.Central?.name).toBe('ภาคกลาง');
  });

  it('path ขึ้นต้น M ปิดด้วย Z · แบบหยาบสั้นกว่าหรือเท่าแบบละเอียด', () => {
    for (const a of model.amphoes) {
      expect(a.d).toMatch(/^M[\d.\- ]+L.*Z$/);
      expect(a.dLow.length).toBeLessThanOrEqual(a.d.length);
    }
  });

  it('แตะกลางอำเภอซ้าย/ขวา → ได้อำเภอนั้น · แตะนอกประเทศ → null', () => {
    const [lx, ly] = model.project(99.5, 13.5);
    const [rx, ry] = model.project(100.5, 13.5);
    expect(amphoeAt(model, lx, ly)?.code).toBe('9901');
    expect(amphoeAt(model, rx, ry)?.code).toBe('9902');
    expect(amphoeAt(model, -50, -50)).toBeNull();
  });

  it('ข้อมูลผิดรูป → โยน Error', () => {
    expect(() => buildZoneMapModel({} as Topology)).toThrow();
    expect(() => buildZoneMapModel({ ...square, objects: { amphoe: square.objects.amphoe } } as Topology)).toThrow();
  });
});

describe('fitViewBox / screenToMap', () => {
  it('กรอบภาพมีสัดส่วนเท่ากรอบจอเสมอ และครอบขอบเขตทั้งหมด', () => {
    const vb = fitViewBox([100, 100, 300, 200], 0.75, 0);
    expect(vb.w / vb.h).toBeCloseTo(0.75);
    expect(vb.x).toBeLessThanOrEqual(100);
    expect(vb.x + vb.w).toBeGreaterThanOrEqual(300);
    expect(vb.y).toBeLessThanOrEqual(100);
    expect(vb.y + vb.h).toBeGreaterThanOrEqual(200);
  });

  it('จุดแตะบนจอแปลงกลับเป็นพิกัดแผนที่ถูกต้อง (มุม/กลางจอ)', () => {
    const vb = fitViewBox([0, 0, 400, 300], 360 / 480, 0);
    const [x0, y0] = screenToMap(vb, 360, 480, 0, 0);
    expect(x0).toBeCloseTo(vb.x);
    expect(y0).toBeCloseTo(vb.y);
    const [cx, cy] = screenToMap(vb, 360, 480, 180, 240);
    expect(cx).toBeCloseTo(200);
    expect(cy).toBeCloseTo(150);
  });

  it('unionBounds รวมขอบเขต · รายการว่าง = null', () => {
    expect(unionBounds([{ bounds: [0, 0, 1, 1] }, { bounds: [-2, 3, 0, 5] }])).toEqual([-2, 0, 1, 5]);
    expect(unionBounds([])).toBeNull();
  });
});

describe('inThailand', () => {
  it('กรอบพิกัดตรงกับ server', () => {
    expect(inThailand(13.7563, 100.5018)).toBe(true);
    expect(inThailand(35.6, 139.7)).toBe(false);
    expect(inThailand(NaN, 100)).toBe(false);
  });
});

// ---------------------------------------------------------------------------
// ไฟล์แผนที่จริงของเว็บ
// ---------------------------------------------------------------------------
const topoPath = path.resolve(__dirname, '../../../public/data/thailand-zones.topo.json');
const hasRealTopo = fs.existsSync(topoPath);

(hasRealTopo ? describe : describe.skip)('แผนที่จริง thailand-zones.topo.json', () => {
  const model = hasRealTopo ? buildZoneMapModel(JSON.parse(fs.readFileSync(topoPath, 'utf8'))) : (null as never);

  it('928 อำเภอ 77 จังหวัด 6 ภาค', () => {
    expect(model.amphoes.length).toBe(928);
    expect(model.provinces.length).toBe(77);
    expect(model.regions.length).toBe(6);
  });

  it('แตะที่ศาลาว่าการกรุงเทพฯ (ถนนดินสอ) → อ.พระนคร (1001)', () => {
    const [x, y] = model.project(100.5016, 13.7525);
    const hit = amphoeAt(model, x, y);
    expect(hit?.code).toBe('1001');
    expect(hit?.proName).toBe('กรุงเทพมหานคร');
  });

  it('จุดป้ายชื่อของอำเภอส่วนใหญ่อยู่ในอำเภอตัวเอง', () => {
    const inside = model.amphoes.filter((a) => shapeContains(a, a.label[0], a.label[1])).length;
    expect(inside / model.amphoes.length).toBeGreaterThan(0.9);
  });

  it('ค้นหา "ขอนแก่น" เจอจังหวัดก่อน · "อ.เมือง" ไม่เกิน 8 รายการ', () => {
    const r = searchPlaces(model, 'ขอนแก่น');
    expect(r[0]).toMatchObject({ kind: 'province', label: 'จ.ขอนแก่น' });
    expect(searchPlaces(model, 'อ.เมือง').length).toBe(8);
    expect(searchPlaces(model, '   ')).toEqual([]);
  });
});
