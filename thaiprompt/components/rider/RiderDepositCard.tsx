/**
 * 🛡️ การ์ดเงินประกันไรเดอร์ (2026-12-17)
 *
 * - แถบความคืบหน้า วางแล้ว / ยอดรวม · ครบแล้ว = สีเขียว
 * - ไรเดอร์เลือกยอดหักต่อบิลเอง (POST /rider/deposit-plan) → ระบบหักทุกบิลจนครบ ไม่หักเกินยอดที่ขาด/รายได้ของบิล
 * - เติมเงินประกันเองจากยอดในกระเป๋า (POST /rider/deposit-topup) → เพิ่มวงเงินรับงานบิลใหญ่
 * - วงเงินรับงาน: บิลรวมไม่เกิน order_cap · บิลต่ำกว่า free_order_limit รับได้ทุกงาน
 *
 * server รุ่นเก่าไม่ส่ง target → ไม่แสดงการ์ด
 */
import React, { useEffect, useState } from 'react';
import { Alert, StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, Icon, Pill, resultHaptic } from '@/components/ui';
import { useTheme, spacing, typography } from '@/theme';
import { setRiderDepositPlan, topUpRiderDeposit, type RiderDeposit } from '@/services/api/riderApi';
import { FocusInput } from './RiderVisuals';

const baht = (n: number | null | undefined): string =>
  `฿${(Number(n) || 0).toLocaleString('th-TH', { minimumFractionDigits: 0, maximumFractionDigits: 2 })}`;

export interface RiderDepositCardProps {
  deposit: RiderDeposit | null | undefined;
  /** บันทึกสำเร็จ → โหลดสถานะไรเดอร์ใหม่ */
  onChanged: () => void;
}

export const RiderDepositCard: React.FC<RiderDepositCardProps> = ({ deposit, onChanged }) => {
  const { colors } = useTheme();
  const [perBill, setPerBill] = useState(deposit?.per_bill ? String(deposit.per_bill) : '');
  const [topup, setTopup] = useState('');
  const [saving, setSaving] = useState(false);
  const [toppingUp, setToppingUp] = useState(false);

  useEffect(() => {
    if (deposit?.per_bill) setPerBill(String(deposit.per_bill));
  }, [deposit?.per_bill]);

  const target = Number(deposit?.target) || 0;
  const installmentOn = !!deposit?.installment?.enabled;
  const collected = Number(deposit?.collected ?? deposit?.amount) || 0;
  if (!deposit || target <= 0 || deposit.status === 'refunded' || (!installmentOn && collected <= 0)) return null;

  const complete = !!deposit.complete;
  const pct = Math.max(0, Math.min(100, (collected / target) * 100));
  const minBill = Number(deposit.installment?.min_per_bill) || 1;
  const maxBill = Number(deposit.installment?.max_per_bill) || target;
  const fillColor = complete ? colors.success : colors.gold;

  const savePlan = async () => {
    const value = Number(perBill);
    if (!Number.isFinite(value) || value < minBill || value > maxBill) {
      Alert.alert('ยอดหักต่อบิลไม่ถูกต้อง', `เลือกได้ตั้งแต่ ${baht(minBill)} ถึง ${baht(maxBill)}`);
      return;
    }
    setSaving(true);
    const result = await setRiderDepositPlan(value);
    setSaving(false);
    resultHaptic(result.success ? 'success' : 'error');
    if (result.success) {
      onChanged();
    } else {
      Alert.alert('บันทึกไม่สำเร็จ', result.message);
    }
  };

  const confirmTopUp = () => {
    const value = Number(topup);
    if (!Number.isFinite(value) || value < 1) {
      Alert.alert('ยอดเติมไม่ถูกต้อง', 'เติมเงินประกันได้ตั้งแต่ ฿1 ขึ้นไป');
      return;
    }
    Alert.alert('เติมเงินประกัน', `ย้ายเงิน ${baht(value)} จากกระเป๋าไปเป็นเงินประกันไรเดอร์?`, [
      { text: 'ยกเลิก', style: 'cancel' },
      {
        text: 'เติมเงิน',
        onPress: async () => {
          setToppingUp(true);
          const result = await topUpRiderDeposit(value);
          setToppingUp(false);
          resultHaptic(result.success ? 'success' : 'error');
          if (result.success) {
            setTopup('');
            onChanged();
          } else {
            Alert.alert('เติมไม่สำเร็จ', result.message);
          }
        },
      },
    ]);
  };

  return (
    <Card3D
      padding={spacing.md}
      style={[styles.block, complete && { borderColor: colors.success, borderWidth: 1.5, backgroundColor: colors.successSoft }]}
    >
      <View style={styles.headRow}>
        <Icon name="shield-check" size={20} color={complete ? colors.success : colors.goldDeep} weight="fill" />
        <Text style={[typography.bodyStrong, styles.flex, { color: colors.textStrong }]}>เงินประกันไรเดอร์</Text>
        {complete ? <Pill label="ครบแล้ว" tone="success" /> : null}
      </View>

      <View style={styles.meterRow}>
        <Text style={[typography.caption, { color: colors.textMuted }]}>วางแล้ว</Text>
        <Text style={[typography.bodyStrong, { color: complete ? colors.success : colors.textStrong }]}>
          {baht(collected)} / {baht(target)}
        </Text>
      </View>
      <View
        style={[styles.track, { backgroundColor: colors.inset }]}
        accessibilityRole="progressbar"
        accessibilityValue={{ min: 0, max: 100, now: Math.round(pct) }}
      >
        <View style={[styles.fill, { width: `${pct}%`, backgroundColor: fillColor }]} />
      </View>

      {!complete && installmentOn ? (
        <>
          <Text style={[typography.bodySm, styles.gap, { color: colors.textMuted }]}>
            ขาดอีก {baht(deposit.remaining)} — ระบบหักจากค่าวิ่งทุกบิลตามยอดที่คุณเลือกจนครบ (ไม่หักเกินยอดที่ขาด และไม่เกินรายได้ของบิลนั้น)
          </Text>
          <Text style={[typography.caption, styles.gap, { color: colors.textMuted }]}>
            หักต่อบิล (บาท) · {baht(minBill)}–{baht(maxBill)}
          </Text>
          <FocusInput
            value={perBill}
            onChangeText={setPerBill}
            keyboardType="decimal-pad"
            placeholder="เช่น 20"
            accessibilityLabel="ยอดหักเงินประกันต่อบิล"
          />
          <Button3D
            title={deposit.per_bill ? 'เปลี่ยนยอดหักต่อบิล' : 'เริ่มหักต่อบิล'}
            size="sm"
            loading={saving}
            loadingText="กำลังบันทึก…"
            disabled={!perBill}
            onPress={savePlan}
            style={styles.gap}
          />
        </>
      ) : null}

      {deposit.order_cap !== null && deposit.order_cap !== undefined ? (
        <Text style={[typography.caption, styles.gap, { color: colors.textMuted }]}>
          รับงานบิลรวมได้ไม่เกิน {baht(deposit.order_cap)} · บิลต่ำกว่า {baht(deposit.free_order_limit)} รับได้ทุกงาน
        </Text>
      ) : null}

      <Text style={[typography.caption, styles.gapLg, { color: colors.textMuted }]}>
        เติมเงินประกันเองจากยอดในกระเป๋า (เพิ่มวงเงินรับงานบิลใหญ่)
      </Text>
      <FocusInput
        value={topup}
        onChangeText={setTopup}
        keyboardType="decimal-pad"
        placeholder="เช่น 100"
        accessibilityLabel="ยอดเติมเงินประกัน"
      />
      <Button3D
        title="เติมเงินประกัน"
        size="sm"
        variant="secondary"
        loading={toppingUp}
        loadingText="กำลังเติม…"
        disabled={!topup}
        onPress={confirmTopUp}
        style={styles.gap}
      />
    </Card3D>
  );
};

const styles = StyleSheet.create({
  block: { marginBottom: spacing.md },
  headRow: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm, marginBottom: spacing.sm },
  flex: { flex: 1 },
  meterRow: { flexDirection: 'row', justifyContent: 'space-between', marginBottom: 6 },
  track: { height: 12, borderRadius: 12, overflow: 'hidden' },
  fill: { height: 12, borderRadius: 12 },
  gap: { marginTop: spacing.sm },
  gapLg: { marginTop: spacing.md, marginBottom: 4 },
});
