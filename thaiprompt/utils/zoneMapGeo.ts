/**
 * 🗺️ เรขาคณิตแผนที่เขตผู้จัดการ (ใช้ไฟล์ TopoJSON เดียวกับเว็บ /data/thailand-zones.topo.json)
 *
 * - ถอด TopoJSON เอง (ย้ายจาก resources/js/zone-map.js) ไม่ต้องเพิ่มแพ็กเกจ
 * - ฉายแผนที่แบบ Mercator ลงพื้นที่กว้าง MAP_W หน่วย (สูงตามสัดส่วนประเทศ) — เหมือนเว็บ
 * - เตรียม path ของ SVG ไว้ล่วงหน้า 2 ระดับ: ละเอียด (ดูจังหวัด/ภาค) และหยาบ (ดูทั้งประเทศ วาดเร็ว)
 * - แตะบนแผนที่ → หาอำเภอด้วย point-in-polygon จากพิกัดที่ฉายแล้ว (ไม่พึ่ง onPress ของแต่ละ path)
 *
 * ไฟล์นี้เป็นฟังก์ชันล้วน ไม่แตะ React/เครือข่าย → เทสต์ได้ใน jest
 */

export type RegionKey = 'North' | 'Northeast' | 'Central' | 'East' | 'West' | 'South';

/** ชื่อภาค (ตรงกับเว็บ + ZoneMapService::REGIONS) */
export const REGION_NAMES: Record<RegionKey, string> = {
  North: 'ภาคเหนือ',
  Northeast: 'ภาคอีสาน',
  Central: 'ภาคกลาง',
  East: 'ภาคตะวันออก',
  West: 'ภาคตะวันตก',
  South: 'ภาคใต้',
};

/** สีนีออนประจำภาค — ใช้ระบายอำเภอที่ยังว่าง (ตรงกับเว็บ) */
export const REGION_HUES: Record<RegionKey, string> = {
  North: '#34d399',
  Northeast: '#c084fc',
  Central: '#38bdf8',
  East: '#fb923c',
  West: '#f472b6',
  South: '#60a5fa',
};

/** พิกัดอยู่ในกรอบประเทศไทยไหม (ตรงกับที่ server ตรวจตอนบันทึกออฟฟิศ) */
export const inThailand = (lat: number, lng: number): boolean =>
  Number.isFinite(lat) && Number.isFinite(lng) && lat >= 5.5 && lat <= 20.6 && lng >= 97.3 && lng <= 105.7;

/** ความกว้างพื้นที่ฉาย (หน่วย viewBox) */
export const MAP_W = 1000;

type Pt = [number, number];
type Ring = Pt[];

interface TopoGeometry {
  type: 'Polygon' | 'MultiPolygon';
  arcs: number[][] | number[][][];
  properties?: Record<string, unknown>;
}

export interface Topology {
  type: 'Topology';
  arcs: number[][][];
  transform?: { scale: [number, number]; translate: [number, number] };
  objects: Record<string, { type: string; geometries: TopoGeometry[] }>;
}

export type Bounds = [number, number, number, number]; // x0, y0, x1, y1

export interface MapShape {
  /** path ละเอียด */
  d: string;
  /** path หยาบ (ตัดจุดที่ห่างกันน้อยกว่า ~1.5 หน่วย) — ใช้ตอนดูทั้งประเทศ */
  dLow: string;
  bounds: Bounds;
  /** วงรอบที่ฉายแล้ว (polygon → rings) ใช้หาจุดที่แตะ */
  polys: Ring[][];
}

export interface AmphoeShape extends MapShape {
  code: string;
  name: string;
  proCode: string;
  proName: string;
  region: RegionKey;
  /** ตำแหน่งป้ายชื่อ (จาก lat/lon ใน TopoJSON) */
  label: Pt;
}

export interface ProvinceShape extends MapShape {
  code: string;
  name: string;
  region: RegionKey;
  label: Pt;
}

export interface RegionShape extends MapShape {
  key: RegionKey;
  name: string;
  label: Pt;
}

export interface ZoneMapModel {
  width: number;
  height: number;
  amphoes: AmphoeShape[];
  provinces: ProvinceShape[];
  regions: RegionShape[];
  ampByCode: Record<string, AmphoeShape>;
  proByCode: Record<string, ProvinceShape>;
  regByKey: Partial<Record<RegionKey, RegionShape>>;
  /** ฉายพิกัดจริง (lng, lat) → จุดบนแผนที่ */
  project: (lng: number, lat: number) => Pt;
}

// ---------------------------------------------------------------------------
// TopoJSON → GeoJSON-ish (เหมือนเว็บ)
// ---------------------------------------------------------------------------

export const decodeArcs = (topo: Topology): Pt[][] => {
  const t = topo.transform || { scale: [1, 1] as [number, number], translate: [0, 0] as [number, number] };
  return topo.arcs.map((arc) => {
    let x = 0;
    let y = 0;
    return arc.map((p) => {
      x += p[0];
      y += p[1];
      return [x * t.scale[0] + t.translate[0], y * t.scale[1] + t.translate[1]] as Pt;
    });
  });
};

export const ringFrom = (arcs: Pt[][], idxs: number[]): Ring => {
  const pts: Ring = [];
  idxs.forEach((i, k) => {
    let a = i < 0 ? arcs[~i].slice().reverse() : arcs[i];
    if (k > 0) a = a.slice(1);
    for (const p of a) pts.push(p);
  });
  return pts;
};

/** geometry → รายการ polygon (แต่ละ polygon = วงนอก + รู) ในพิกัด lng/lat */
const polygonsOf = (g: TopoGeometry, arcs: Pt[][]): Ring[][] => {
  if (g.type === 'Polygon') return [(g.arcs as number[][]).map((r) => ringFrom(arcs, r))];
  return (g.arcs as number[][][]).map((poly) => poly.map((r) => ringFrom(arcs, r)));
};

// ---------------------------------------------------------------------------
// ฉายแผนที่ + สร้าง path
// ---------------------------------------------------------------------------

const RAD = Math.PI / 180;
const merc = (lon: number, lat: number): Pt => [lon, Math.log(Math.tan(Math.PI / 4 + (lat * RAD) / 2)) / RAD];

const r1 = (n: number) => Math.round(n * 10) / 10;

/** ต่อวงรอบเป็นคำสั่ง path (minDist > 0 = ข้ามจุดที่ใกล้จุดก่อนหน้าเกินไป) */
const ringPath = (ring: Ring, minDist: number): string => {
  if (ring.length < 3) return '';
  let out = '';
  let lx = NaN;
  let ly = NaN;
  let kept = 0;
  const last = ring.length - 1;
  for (let i = 0; i < ring.length; i++) {
    const [x, y] = ring[i];
    if (minDist > 0 && kept > 0 && i !== last && Math.abs(x - lx) < minDist && Math.abs(y - ly) < minDist) continue;
    out += (kept === 0 ? 'M' : 'L') + r1(x) + ' ' + r1(y);
    lx = x;
    ly = y;
    kept++;
  }
  return kept >= 3 ? out + 'Z' : '';
};

const shapeOf = (polysLngLat: Ring[][], proj: (lng: number, lat: number) => Pt): MapShape => {
  let x0 = Infinity;
  let y0 = Infinity;
  let x1 = -Infinity;
  let y1 = -Infinity;
  const polys = polysLngLat.map((poly) =>
    poly.map((ring) =>
      ring.map(([lng, lat]) => {
        const p = proj(lng, lat);
        if (p[0] < x0) x0 = p[0];
        if (p[0] > x1) x1 = p[0];
        if (p[1] < y0) y0 = p[1];
        if (p[1] > y1) y1 = p[1];
        return p;
      })
    )
  );
  let d = '';
  let dLow = '';
  for (const poly of polys) {
    for (const ring of poly) {
      d += ringPath(ring, 0);
      dLow += ringPath(ring, 1.5);
    }
  }
  return { d, dLow, bounds: [x0, y0, x1, y1], polys };
};

const centerOf = (b: Bounds): Pt => [(b[0] + b[2]) / 2, (b[1] + b[3]) / 2];

const str = (v: unknown): string => (typeof v === 'string' ? v : v == null ? '' : String(v));

const asRegion = (v: unknown): RegionKey => {
  const s = str(v) as RegionKey;
  return s in REGION_NAMES ? s : 'Central';
};

/**
 * สร้างโมเดลแผนที่ทั้งชุดจาก TopoJSON (ใช้เวลาราว 100–300ms บนมือถือ → เรียกครั้งเดียวแล้วเก็บไว้)
 * ข้อมูลผิดรูป → โยน Error ให้หน้าจอแสดง "โหลดแผนที่ไม่สำเร็จ"
 */
export const buildZoneMapModel = (topo: Topology): ZoneMapModel => {
  if (!topo || topo.type !== 'Topology' || !Array.isArray(topo.arcs) || !topo.objects?.amphoe || !topo.objects?.region) {
    throw new Error('invalid topology');
  }
  const arcs = decodeArcs(topo);

  // หากรอบประเทศในพิกัดเมอร์เคเตอร์จากชั้นภาค (เหมือนเว็บ)
  const regionPolys = topo.objects.region.geometries.map((g) => polygonsOf(g, arcs));
  let mx0 = Infinity;
  let my0 = Infinity;
  let mx1 = -Infinity;
  let my1 = -Infinity;
  for (const polys of regionPolys) {
    for (const poly of polys) {
      for (const ring of poly) {
        for (const [lng, lat] of ring) {
          const [x, y] = merc(lng, lat);
          if (x < mx0) mx0 = x;
          if (x > mx1) mx1 = x;
          if (y < my0) my0 = y;
          if (y > my1) my1 = y;
        }
      }
    }
  }
  if (!Number.isFinite(mx0) || mx1 <= mx0) throw new Error('empty topology');
  const s = MAP_W / (mx1 - mx0);
  const height = (my1 - my0) * s;
  const project = (lng: number, lat: number): Pt => {
    const [x, y] = merc(lng, lat);
    return [(x - mx0) * s, (my1 - y) * s];
  };

  const regions: RegionShape[] = topo.objects.region.geometries.map((g, i) => {
    const shape = shapeOf(regionPolys[i], project);
    const key = asRegion(g.properties?.reg_royin);
    return { ...shape, key, name: REGION_NAMES[key], label: centerOf(shape.bounds) };
  });

  const provinces: ProvinceShape[] = (topo.objects.province?.geometries || []).map((g) => {
    const shape = shapeOf(polygonsOf(g, arcs), project);
    return {
      ...shape,
      code: str(g.properties?.pro_code),
      name: str(g.properties?.pro_th),
      region: asRegion(g.properties?.reg_royin),
      label: centerOf(shape.bounds),
    };
  });

  const amphoes: AmphoeShape[] = topo.objects.amphoe.geometries.map((g) => {
    const p = g.properties || {};
    const shape = shapeOf(polygonsOf(g, arcs), project);
    const lat = Number(p.lat);
    const lon = Number(p.lon);
    return {
      ...shape,
      code: str(p.amp_code),
      name: str(p.amp_th),
      proCode: str(p.pro_code),
      proName: str(p.pro_th),
      region: asRegion(p.reg_royin),
      label: Number.isFinite(lat) && Number.isFinite(lon) ? project(lon, lat) : centerOf(shape.bounds),
    };
  });

  return {
    width: MAP_W,
    height,
    amphoes,
    provinces,
    regions,
    ampByCode: Object.fromEntries(amphoes.map((a) => [a.code, a])),
    proByCode: Object.fromEntries(provinces.map((p) => [p.code, p])),
    regByKey: Object.fromEntries(regions.map((r) => [r.key, r])),
    project,
  };
};

// ---------------------------------------------------------------------------
// หาจุดที่แตะ / จัดกรอบภาพ
// ---------------------------------------------------------------------------

const inRing = (x: number, y: number, ring: Ring): boolean => {
  let inside = false;
  for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
    const [xi, yi] = ring[i];
    const [xj, yj] = ring[j];
    if (yi > y !== yj > y && x < ((xj - xi) * (y - yi)) / (yj - yi) + xi) inside = !inside;
  }
  return inside;
};

/** จุดอยู่ในรูปทรงไหม (คิดรูในโพลิกอนด้วย) */
export const shapeContains = (shape: MapShape, x: number, y: number): boolean => {
  const [x0, y0, x1, y1] = shape.bounds;
  if (x < x0 || x > x1 || y < y0 || y > y1) return false;
  for (const poly of shape.polys) {
    if (!poly.length || !inRing(x, y, poly[0])) continue;
    let hole = false;
    for (let k = 1; k < poly.length; k++) {
      if (inRing(x, y, poly[k])) {
        hole = true;
        break;
      }
    }
    if (!hole) return true;
  }
  return false;
};

/** อำเภอที่อยู่ใต้จุด (null = ทะเล/นอกประเทศ) */
export const amphoeAt = (model: ZoneMapModel, x: number, y: number): AmphoeShape | null => {
  for (const a of model.amphoes) {
    if (shapeContains(a, x, y)) return a;
  }
  return null;
};

export interface ViewBox {
  x: number;
  y: number;
  w: number;
  h: number;
}

/**
 * กรอบภาพที่พอดีกับขอบเขต b ในกรอบจอสัดส่วน aspect (= กว้าง/สูง) พร้อมขอบเผื่อ pad (สัดส่วน)
 * ผลลัพธ์มีสัดส่วนเท่ากรอบจอเสมอ → แปลงจุดแตะกลับเป็นพิกัดแผนที่ได้ตรง
 */
export const fitViewBox = (b: Bounds, aspect: number, pad: number = 0.08): ViewBox => {
  const bw = Math.max(b[2] - b[0], 1);
  const bh = Math.max(b[3] - b[1], 1);
  let w = bw * (1 + pad * 2);
  let h = bh * (1 + pad * 2);
  if (w / h > aspect) h = w / aspect;
  else w = h * aspect;
  const cx = (b[0] + b[2]) / 2;
  const cy = (b[1] + b[3]) / 2;
  return { x: cx - w / 2, y: cy - h / 2, w, h };
};

/** จุดแตะบนจอ (px) → พิกัดแผนที่ (viewBox ต้องสัดส่วนเท่ากรอบจอ — จาก fitViewBox) */
export const screenToMap = (vb: ViewBox, boxW: number, boxH: number, sx: number, sy: number): Pt => {
  const scale = Math.min(boxW / vb.w, boxH / vb.h);
  const ox = (boxW - vb.w * scale) / 2;
  const oy = (boxH - vb.h * scale) / 2;
  return [vb.x + (sx - ox) / scale, vb.y + (sy - oy) / scale];
};

/** รวมขอบเขตหลายรูปทรง */
export const unionBounds = (shapes: { bounds: Bounds }[]): Bounds | null => {
  if (!shapes.length) return null;
  let a = Infinity;
  let b = Infinity;
  let c = -Infinity;
  let d = -Infinity;
  for (const s of shapes) {
    a = Math.min(a, s.bounds[0]);
    b = Math.min(b, s.bounds[1]);
    c = Math.max(c, s.bounds[2]);
    d = Math.max(d, s.bounds[3]);
  }
  return [a, b, c, d];
};

/** ค้นหาจังหวัด/อำเภอจากชื่อ (ไทย) — ใส่ตัวอักษรอย่างน้อย 1 ตัว · คืนไม่เกิน limit รายการ */
export const searchPlaces = (
  model: ZoneMapModel,
  query: string,
  limit: number = 8
): { kind: 'province' | 'amphoe'; code: string; label: string; sub: string }[] => {
  const q = query.trim().replace(/^(จังหวัด|จ\.|อำเภอ|อ\.|เขต)\s*/, '');
  if (!q) return [];
  const out: { kind: 'province' | 'amphoe'; code: string; label: string; sub: string }[] = [];
  for (const p of model.provinces) {
    if (p.name.includes(q)) out.push({ kind: 'province', code: p.code, label: 'จ.' + p.name, sub: REGION_NAMES[p.region] });
    if (out.length >= limit) return out;
  }
  for (const a of model.amphoes) {
    if (a.name.includes(q)) out.push({ kind: 'amphoe', code: a.code, label: 'อ.' + a.name, sub: 'จ.' + a.proName });
    if (out.length >= limit) return out;
  }
  return out;
};
