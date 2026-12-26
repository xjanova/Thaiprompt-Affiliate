/**
 * deliveryTime — ข้อความเวลาส่งในหน้าชำระเงิน (logic ล้วน)
 *
 * เดิมแอปบอก "ส่งถึงราว 12:15" จากเวลาวิ่งร้าน → ลูกค้าอย่างเดียว ไม่รวมร้านเตรียมของและไรเดอร์ไปร้าน → ดูเหมือนส่งช้าทุกออเดอร์
 * - server ส่งช่วงเวลามา (eta_min/max_minutes) = บอกเป็นช่วง "30–45 นาที"
 * - server รุ่นเก่ามีแค่เวลาวิ่ง = เรียกว่า "ช่วงส่ง" เท่านั้น ห้ามบอกว่าได้ของเมื่อไหร่
 * - ห้ามแปลงเป็นเวลานาฬิกา
 */

export interface DeliveryTimeQuote {
  /** เวลาวิ่งร้าน → ลูกค้า (นาที) */
  estimated_minutes?: number | null;
  /** ช่วงเวลาที่จะได้ของนับจากกดสั่ง (นาที) — server รุ่นเก่าไม่ส่ง */
  eta_min_minutes?: number | null;
  eta_max_minutes?: number | null;
  prep_minutes?: number | null;
  rider_to_shop_minutes?: number | null;
}

const minutesOf = (value: unknown): number | null => {
  const n = typeof value === 'string' ? parseFloat(value) : value;
  return typeof n === 'number' && Number.isFinite(n) && n > 0 ? Math.round(n) : null;
};

/** "30–45 นาที" — ไม่ครบ/ค่าผิด = null */
export const etaRangeText = (quote: DeliveryTimeQuote): string | null => {
  const min = minutesOf(quote.eta_min_minutes);
  const max = minutesOf(quote.eta_max_minutes);
  if (min === null || max === null || max < min) return null;
  return min === max ? `${max} นาที` : `${min}–${max} นาที`;
};

/** "~10 นาที" ของช่วงร้าน → ลูกค้า */
export const travelText = (quote: DeliveryTimeQuote): string | null => {
  const minutes = minutesOf(quote.estimated_minutes);
  return minutes === null ? null : `~${minutes} นาที`;
};

/** ข้อความสั้นบรรทัดเดียว: "ได้ของใน 30–45 นาที" หรือ "ช่วงส่ง ~10 นาที" */
export const quoteTimeText = (quote: DeliveryTimeQuote): string | null => {
  const range = etaRangeText(quote);
  if (range) return `ได้ของใน ${range}`;
  const travel = travelText(quote);
  return travel ? `ช่วงส่ง ${travel}` : null;
};

/** อธิบายว่าช่วงเวลารวมอะไรบ้าง (ไม่มีช่วงเวลา = null) */
export const etaExplainText = (quote: DeliveryTimeQuote): string | null => {
  if (!etaRangeText(quote)) return null;
  const prep = minutesOf(quote.prep_minutes);
  const toShop = minutesOf(quote.rider_to_shop_minutes);
  const parts = [prep ? `ร้านเตรียมของ ~${prep} นาที` : null, toShop ? `ไรเดอร์ไปร้าน ~${toShop} นาที` : null].filter(Boolean);
  return parts.length > 0 ? `นับจากกดสั่ง เผื่อ${parts.join(' และ')}แล้ว เป็นเวลาโดยประมาณ` : 'นับจากกดสั่ง เป็นเวลาโดยประมาณ';
};

/** สั่งหลายร้าน: เวลาของร้านที่ช้าที่สุด — มีร้านไหนไม่บอกช่วงเวลา = ไม่บอกช่วงรวม */
export const slowestQuote = (quotes: DeliveryTimeQuote[]): DeliveryTimeQuote => {
  const maxOf = (key: keyof DeliveryTimeQuote, needAll: boolean): number | null => {
    const values = quotes.map((q) => minutesOf(q[key]));
    if (values.length === 0 || (needAll && values.some((v) => v === null))) return null;
    return Math.max(0, ...values.map((v) => v ?? 0)) || null;
  };
  return {
    estimated_minutes: maxOf('estimated_minutes', false),
    eta_min_minutes: maxOf('eta_min_minutes', true),
    eta_max_minutes: maxOf('eta_max_minutes', true),
  };
};
