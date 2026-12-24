/**
 * RiderTaxNote — บอกไรเดอร์ว่าตอนถอนถูกหักภาษีเท่าไร และแพลตฟอร์มออกให้เท่าไร (หน้ารายได้ไรเดอร์)
 *
 * อัตราและเหตุผลมาจาก server (tax_policy แถว source = rider) ห้ามฮาร์ดโค้ดตัวเลขในแอป
 * โหลดไม่สำเร็จ / server รุ่นเก่า / ปิดการหักภาษี = ไม่แสดงอะไร (ข้อมูลเสริม ไม่ต้องขึ้น error)
 */

import React, { useEffect, useState } from 'react';
import type { StyleProp, ViewStyle } from 'react-native';
import { NoticeCard } from '@/components/rider/RiderVisuals';
import { getWithdrawInfo, type WithdrawTaxRule } from '@/services/api/accountApi';
import { taxRateLabel, taxRuleReason } from '@/utils/walletMath';

export interface RiderTaxNoteProps {
  /** เปลี่ยนค่า = โหลดใหม่ (ดึงลงรีเฟรช) */
  refreshKey?: number;
  style?: StyleProp<ViewStyle>;
}

export const RiderTaxNote: React.FC<RiderTaxNoteProps> = ({ refreshKey = 0, style }) => {
  const [rule, setRule] = useState<WithdrawTaxRule | null>(null);

  useEffect(() => {
    let alive = true;
    getWithdrawInfo().then((result) => {
      // โหลดไม่ได้ = คงข้อความเดิมไว้
      if (alive && result.success) setRule(result.data.tax_policy.find((r) => r.source === 'rider') ?? null);
    });
    return () => {
      alive = false;
    };
  }, [refreshKey]);

  if (!rule) return null;
  return (
    <NoticeCard
      icon="percent"
      tone="gold"
      title={`ภาษีตอนถอนเงิน: ${taxRateLabel(rule.rate)}`}
      message={taxRuleReason(rule)}
      style={style}
    />
  );
};

export default RiderTaxNote;
