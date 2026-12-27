/**
 * 📷 รูปหลักไม่ผ่าน AI (กฎเดียวกับเว็บ): เปลี่ยนรูป หรือยืนยันใช้รูปเดิมแล้วรอแอดมินอนุมัติก่อนขึ้นขาย
 *
 * server ตอบ 422 + data.can_confirm = ยืนยันได้ → ส่งคำขอเดิมซ้ำพร้อม confirm_photo_review
 * สินค้าต้องห้าม can_confirm เป็น false → ไม่ถาม แสดงข้อความจาก server ตามปกติ
 */

import { Alert } from 'react-native';
import type { ApiResult } from '@/services/api/client';

/** ผู้ขายเลือกเปลี่ยนรูป = ยังไม่ได้บันทึก (ไม่ใช่ error — หน้าจอไม่ต้องเด้งเตือนซ้ำ) */
export const PHOTO_NOT_CONFIRMED = 'PHOTO_NOT_CONFIRMED';

/** ข้อความบอกผู้ขายใต้หัวข้อรูป */
export const PHOTO_CHECK_HINT =
  'AI ตรวจเฉพาะรูปหลักก่อนบันทึก ดูว่ามืด เบลอ หรือไม่ตรงกับชื่อสินค้าไหม รูปอื่นไม่ตรวจ';

export const PHOTO_WAITING =
  'รอแอดมินอนุมัติรูปหลัก สินค้ายังไม่ขึ้นขาย เปลี่ยนรูปหลักให้ผ่านการตรวจแล้วขึ้นขายได้ทันที';

const askToConfirm = (issue: string): Promise<boolean> =>
  new Promise((resolve) => {
    Alert.alert(
      'รูปหลักยังไม่ผ่านการตรวจ',
      `${issue}\n\nเปลี่ยนรูปแล้วขึ้นขายได้เลย หรือใช้รูปนี้โดยสินค้าจะยังไม่ขึ้นขายจนกว่าแอดมินอนุมัติ`,
      [
        { text: 'เปลี่ยนรูป', style: 'cancel', onPress: () => resolve(false) },
        { text: 'ใช้รูปนี้ รออนุมัติ', onPress: () => resolve(true) },
      ],
      { cancelable: false }
    );
  });

/**
 * ส่งคำขอที่อาจเปลี่ยนรูปหลักหรือชื่อสินค้า — ถามผู้ขายเมื่อ server บอกว่ายืนยันได้
 * @param isActive false = ออกจากหน้าหรือยกเลิกไปแล้ว ไม่ต้องถามและไม่ส่งซ้ำ
 */
export const sendWithPhotoConfirm = async <T>(
  send: (confirmPhoto: boolean) => Promise<ApiResult<T>>,
  isActive: () => boolean = () => true
): Promise<ApiResult<T>> => {
  const first = await send(false);
  if (first.success || first.data?.can_confirm !== true || !isActive()) return first;

  const issue = typeof first.data.photo_issue === 'string' && first.data.photo_issue ? first.data.photo_issue : first.message;
  if ((await askToConfirm(issue)) && isActive()) return send(true);

  return { ...first, code: PHOTO_NOT_CONFIRMED, message: `ยังไม่ได้บันทึก: ${issue} เปลี่ยนรูปหลักแล้วลองอีกครั้งนะ` };
};
