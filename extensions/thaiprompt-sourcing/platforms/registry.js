/**
 * ทะเบียนแพลตฟอร์ม
 *
 * เพิ่มแพลตฟอร์มใหม่: สร้างไฟล์ platforms/<ชื่อ>.js ที่ export object แบบเดียวกับ lazada
 * แล้วเพิ่มลงในรายการด้านล่าง และเพิ่มโดเมนใน host_permissions ของ manifest.json
 *
 * รูปแบบของแพลตฟอร์ม
 *   id        ชื่อที่เซิร์ฟเวอร์ส่งมาใน job.platform
 *   jobs      {[type]: async (payload, {timeoutMs, leaseMs, payment, allow}) => data}  โยน JobError เมื่อทำไม่สำเร็จ
 *   tidy      async () => string[]  เก็บกวาดของที่งานก่อนทิ้งไว้ในบัญชี คืนเหตุผลของสิ่งที่ตัดสินใจปล่อยไว้
 *   describe  (type, payload) => ข้อความไทยบอกว่ากำลังทำอะไร
 *   shrink    (type, data, step) => data ที่เล็กลง หรือ null เมื่อย่อต่อไม่ได้แล้ว
 */
import { lazada } from './lazada.js';

const platforms = new Map([lazada].map((platform) => [platform.id, platform]));

export const allPlatforms = () => [...platforms.values()];

export function findPlatform(id) {
  return platforms.get(id) ?? null;
}

export function findHandler(platform, type) {
  return platform && Object.hasOwn(platform.jobs, type) ? platform.jobs[type] : null;
}
