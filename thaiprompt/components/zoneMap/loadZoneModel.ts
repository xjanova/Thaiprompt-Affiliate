/**
 * โมเดลแผนที่เขต — สร้างครั้งเดียวต่อเวอร์ชันไฟล์ ใช้ร่วมกันทั้งแผนที่ทั้งประเทศและหน้า "ผู้จัดการเขตใกล้คุณ"
 */

import { InteractionManager } from 'react-native';
import { loadZoneTopology } from '@/services/api/zoneMapApi';
import { buildZoneMapModel, type ZoneMapModel } from '@/utils/zoneMapGeo';

let memo: { version: string; model: ZoneMapModel } | null = null;

/** โมเดลที่สร้างไว้แล้ว (เปิดหน้าซ้ำแสดงได้ทันที) */
export const cachedZoneModel = (): ZoneMapModel | null => memo?.model ?? null;

/** โหลดไฟล์แผนที่แล้วสร้างโมเดล — โหลดไม่ได้หรือไฟล์เสีย = โยน Error ให้หน้าจอบอกผู้ใช้ */
export const loadZoneModel = async (url: string, version: string): Promise<ZoneMapModel> => {
  if (memo?.version === version) return memo.model;
  const topo = await loadZoneTopology(url, version);
  // คำนวณหลังแอนิเมชันเปิดหน้าจบ (ไม่ให้กระตุก)
  await new Promise<void>((resolve) => InteractionManager.runAfterInteractions(() => resolve()));
  memo = { version, model: buildZoneMapModel(topo) };
  return memo.model;
};
