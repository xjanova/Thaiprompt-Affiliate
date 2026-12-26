/**
 * ตรรกะของตัวเลือกสินค้า (สี / ขนาด) — แยกจากหน้าจอเพื่อทดสอบได้โดยไม่ต้องเปิดแอป
 *
 * กติกาเดียวกับเว็บ (ProductVariantService) · หน้าจอใช้ผ่าน ProductOptionsEditor และ app/merchant/products/[id].tsx
 */

export const MAX_OPTION_GROUPS = 2;
export const MAX_OPTION_VALUES = 20;
export const MAX_OPTION_ROWS = 100;

export interface OptionGroupState {
  name: string;
  values: string[];
}

export interface OptionRowState {
  key: string;
  values: string[];
  price: string;
  stock: string;
  orig_stock: number | null;
  sku: string;
  active: boolean;
}

export interface OptionsState {
  enabled: boolean;
  groups: OptionGroupState[];
  rows: OptionRowState[];
}

/** รูปที่ server ส่งมา (SellerProductService::present → options) */
export interface ApiOptionsState {
  enabled: boolean;
  options: { name: string; values: string[] }[];
  rows: { values: string[]; price: string | number; stock: number; orig_stock?: number | null; sku?: string | null; active: boolean }[];
}

const keyOf = (values: string[]) => JSON.stringify(values.map((v) => String(v).trim().toLowerCase()));

export const emptyOptions = (): OptionsState => ({ enabled: false, groups: [], rows: [] });

export const optionsFromApi = (api: ApiOptionsState | null | undefined): OptionsState => {
  if (!api || !api.enabled) return emptyOptions();
  return {
    enabled: true,
    groups: (api.options ?? []).map((g) => ({ name: g.name ?? '', values: Array.isArray(g.values) ? [...g.values] : [] })),
    rows: (api.rows ?? []).map((r) => ({
      key: keyOf(r.values ?? []),
      values: [...(r.values ?? [])],
      price: String(r.price ?? ''),
      stock: String(r.stock ?? 0),
      orig_stock: typeof r.orig_stock === 'number' ? r.orig_stock : r.stock ?? null,
      sku: r.sku ?? '',
      active: !!r.active,
    })),
  };
};

/** สร้างตารางทุกแบบใหม่จากกลุ่ม คงค่าที่กรอกไว้ของแบบเดิม */
export const rebuildRows = (groups: OptionGroupState[], previous: OptionRowState[], defaultPrice: string): OptionRowState[] => {
  const known = new Map(previous.map((r) => [r.key, r]));
  const filled = groups.filter((g) => g.values.length > 0);
  let combos: string[][] = filled.length ? [[]] : [];
  filled.forEach((g) => {
    const next: string[][] = [];
    combos.forEach((prefix) => g.values.forEach((v) => next.push([...prefix, v])));
    combos = next;
  });
  return combos.slice(0, MAX_OPTION_ROWS).map((values) => {
    const key = keyOf(values);
    const old = known.get(key);
    return old
      ? { ...old, values }
      : { key, values, price: defaultPrice, stock: '0', orig_stock: null, sku: '', active: true };
  });
};

export const optionsTotalStock = (state: OptionsState): number =>
  state.rows.filter((r) => r.active).reduce((sum, r) => sum + Math.max(0, parseInt(r.stock, 10) || 0), 0);

export const optionsToJson = (state: OptionsState): string =>
  state.enabled
    ? JSON.stringify({
        enabled: true,
        options: state.groups.map((g) => ({ name: g.name.trim(), values: g.values })),
        rows: state.rows.map((r) => ({
          values: r.values,
          price: r.price.trim(),
          stock: r.stock.trim() === '' ? '0' : r.stock.trim(),
          orig_stock: r.orig_stock,
          sku: r.sku.trim(),
          active: r.active,
        })),
      })
    : JSON.stringify({ enabled: false });

/** ตรวจก่อนส่ง (ข้อความไทย) — null = ผ่าน */
export const validateOptions = (state: OptionsState, maxPrice: number): string | null => {
  if (!state.enabled) return null;
  const groups = state.groups.filter((g) => g.name.trim() !== '' || g.values.length > 0);
  if (groups.length === 0) return 'เพิ่มกลุ่มตัวเลือกอย่างน้อย 1 กลุ่ม หรือปิดการใช้ตัวเลือก';
  const names = new Set<string>();
  for (const g of groups) {
    const name = g.name.trim();
    if (!name) return 'ตั้งชื่อกลุ่มตัวเลือก เช่น สี หรือ ขนาด';
    if (names.has(name.toLowerCase())) return `ชื่อกลุ่ม "${name}" ซ้ำกัน`;
    names.add(name.toLowerCase());
    if (g.values.length === 0) return `กลุ่ม "${name}" ต้องมีตัวเลือกอย่างน้อย 1 ค่า`;
  }
  if (state.rows.length === 0) return 'เพิ่มตัวเลือกอย่างน้อย 1 แบบ';
  for (const r of state.rows) {
    const label = r.values.join(' / ');
    const price = Number(r.price);
    if (!r.price.trim() || !Number.isFinite(price) || price <= 0 || price > maxPrice) {
      return `ราคาของตัวเลือก "${label}" ต้องมากกว่า 0 และไม่เกิน ${maxPrice.toLocaleString('th-TH')} บาท`;
    }
    const stock = r.stock.trim() === '' ? 0 : Number(r.stock);
    if (!Number.isInteger(stock) || stock < 0 || stock > 1_000_000) return `สต็อกของตัวเลือก "${label}" ต้องเป็นจำนวนเต็ม 0 ถึง 1,000,000`;
    if (r.sku.length > 100) return `SKU ของตัวเลือก "${label}" ยาวเกิน 100 ตัวอักษร`;
  }
  if (!state.rows.some((r) => r.active)) return 'ต้องเปิดขายอย่างน้อย 1 ตัวเลือก';
  return null;
};

// =====================================================
// ส่งตัวเลือกตอนบันทึก (2026-12-23)
// =====================================================

/** ฟิลด์ตัวเลือกที่แนบไปกับการบันทึกสินค้า — ว่าง = ไม่แตะตัวเลือกบน server */
export interface OptionsPayload {
  variants_json?: string;
  remove_variants?: true;
}

/** ผู้ขายปิดตัวเลือกของสินค้าที่เคยมีตัวเลือกอยู่ → ต้องถามยืนยันก่อน (server จะลบทุกแบบ) */
export const isRemovingOptions = (state: OptionsState, base: OptionsState): boolean => base.enabled && !state.enabled;

/**
 * เลือกว่าจะส่งอะไรให้ server
 *
 * เดิมส่ง variants_json ทุกครั้งที่บันทึก → แก้แค่รายละเอียดสินค้า ตัวเลือกก็ถูกลบ/เขียนทับ
 * ตอนนี้ส่งเฉพาะเมื่อผู้ขายแก้ตัวเลือกจริง และการลบต้องมี remove_variants กำกับ (เรียกหลังผู้ขายกดยืนยันแล้วเท่านั้น)
 */
export const optionsPayload = (state: OptionsState, base: OptionsState): OptionsPayload => {
  if (isRemovingOptions(state, base)) return { variants_json: optionsToJson(state), remove_variants: true };
  const json = optionsToJson(state);
  return json === optionsToJson(base) ? {} : { variants_json: json };
};

/**
 * สต็อกของบางแบบเปลี่ยนระหว่างแก้ไข (มีคนซื้อ) → ใช้สต็อกล่าสุดเป็นค่าเทียบ แล้วให้ผู้ขายกดบันทึกอีกครั้งได้
 *
 * แบบที่ผู้ขายไม่ได้แก้สต็อก = ใช้ตัวเลขล่าสุด · แบบที่แก้เอง = คงตัวเลขที่พิมพ์ไว้ · ช่องอื่น (ราคา/SKU/เปิดขาย) คงที่แก้ไว้
 */
export const rebaseOptionStock = (state: OptionsState, base: OptionsState, fresh: OptionsState): OptionsState => {
  const baseRows = new Map(base.rows.map((r) => [r.key, r]));
  const freshRows = new Map(fresh.rows.map((r) => [r.key, r]));
  return {
    ...state,
    rows: state.rows.map((row) => {
      const latest = freshRows.get(row.key);
      if (!latest) return row;
      const before = baseRows.get(row.key);
      const edited = !before || before.stock !== row.stock;
      return { ...row, orig_stock: latest.orig_stock, stock: edited ? row.stock : latest.stock };
    }),
  };
};
