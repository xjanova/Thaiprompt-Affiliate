/**
 * วิธีจ่ายเงินที่ Lazada ที่เลือกได้ในหน้าตั้งค่า
 * ไม่มีเก็บเงินปลายทาง (ลูกค้าจะถูกเก็บเงินซ้ำ) และไม่มีคิวอาร์พร้อมเพย์ (ต้องมีคนสแกน)
 */
export const PAYMENTS = {
  wallet: 'วอลเลต Lazada',
  card: 'บัตรที่บันทึกไว้ใน Lazada',
  truemoney: 'ทรูมันนี่ที่ผูกไว้กับ Lazada',
};

export const DEFAULT_PAYMENT = 'wallet';

/**
 * การ์ดวิธีจ่ายในหน้าสรุปยอดคือวิธีไหน · ไม่แน่ใจ หรือยังไม่ได้ผูกไว้ = null
 * @param {{title:string, note:string}} card
 */
export function paymentKind({ title = '', note = '' }) {
  if (/^(วอลเล็ต|วอลเลต)\s*lazada$|^lazada wallet$/i.test(title)) return 'wallet';
  const text = `${title} ${note}`;
  // ทรูมันนี่ที่ผูกแล้วขึ้นชื่อเป็นเบอร์โทรที่ปิดไว้บางส่วน
  if (/ทรูมันนี่|true\s*money/i.test(text)) return /^\+?\d[\d\s]*\*{2,}/.test(title) ? 'truemoney' : null;
  if (/เพิ่มบัตร|ผูกบัตร|add (a |new )?card|^\+/i.test(text)) return null;
  return /[*•·xX]{2,}[\s-]*\d{4}(?!\d)/.test(text) ? 'card' : null;
}
