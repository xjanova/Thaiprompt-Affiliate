/**
 * จ่ายค่างาน — จ่ายกันเองหรือจ่ายผ่านแพลตฟอร์ม (ลูกค้า) และสถานะเงินที่พักไว้ (ทั้งสองฝ่าย)
 *
 * ปุ่มทั้งหมดขึ้นกับ can_* จาก server · ยอดและกติกามาจาก server เท่านั้น แอปไม่คำนวณ GP เอง
 */

import React, { useRef, useState } from 'react';
import { Alert, StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, Chip, Icon, PriceText, SectionHeader, formatBaht, resultHaptic } from '@/components/ui';
import { FormField, NoticeBar } from './ServiceKit';
import { useTheme, spacing, radii, typography } from '@/theme';
import type { ApiResult } from '@/services/api/client';
import { formatThaiDateTimeShort } from '@/utils/serviceBooking';
import { JOB_REPORT_TYPES, jobPaymentTitle, type JobPayment } from '@/utils/serviceTrades';

interface Props {
  payment: JobPayment;
  /** คำเรียกอีกฝ่าย เช่น ลูกค้า / หมอนวด */
  other: string;
  viewer: 'customer' | 'provider';
  pay?: (amount: number) => Promise<ApiResult<unknown>>;
  confirm?: () => Promise<ApiResult<unknown>>;
  report?: (type: string, description: string) => Promise<ApiResult<unknown>>;
  giveBack?: () => Promise<ApiResult<unknown>>;
  onTopUp?: () => void;
  onChanged: () => Promise<void> | void;
}

export const JobPaymentCard: React.FC<Props> = ({ payment: p, other, viewer, pay, confirm, report, giveBack, onTopUp, onChanged }) => {
  const { colors } = useTheme();
  const [reporting, setReporting] = useState(false);
  const [type, setType] = useState<string>(JOB_REPORT_TYPES[0].key);
  const [detail, setDetail] = useState('');
  const busyRef = useRef(false);
  const customer = viewer === 'customer';

  const run = async (fn?: () => Promise<ApiResult<unknown>>) => {
    if (!fn || busyRef.current) return;
    busyRef.current = true;
    try {
      const res = await fn();
      resultHaptic(res.success ? 'success' : 'error');
      if (res.success) setReporting(false);
      Alert.alert(res.success ? 'เรียบร้อย' : 'ยังไม่สำเร็จ', res.message);
      await onChanged();
    } finally {
      busyRef.current = false;
    }
  };

  /** ทุกปุ่มที่เงินเดินต้องถามย้ำพร้อมยอด */
  const ask = (title: string, text: string, action: string, fn?: () => Promise<ApiResult<unknown>>) =>
    new Promise<void>((resolve) => {
      Alert.alert(title, text, [
        { text: 'ยังก่อน', style: 'cancel', onPress: () => resolve() },
        { text: action, onPress: () => run(fn).finally(resolve) },
      ], { cancelable: true, onDismiss: () => resolve() });
    });

  const sendReport = () => {
    if (detail.trim().length < 5) {
      Alert.alert('เล่าเพิ่มอีกนิด', 'บอกว่าเกิดอะไรขึ้น ทีมงานจะได้ช่วยถูก');
      return;
    }
    return run(report ? () => report(type, detail.trim()) : undefined);
  };

  if (p.can_pay) {
    const short = p.wallet_available !== null && p.wallet_available < p.amount;
    return (
      <>
        <SectionHeader title="จ่ายค่างาน" subtitle="เลือกแบบไหนก็ได้ ยอดที่คุณจ่ายเท่ากัน" />
        <View style={styles.block}>
          <Card3D padding={spacing.lg}>
            <Way icon="hand-coins" title="จ่ายกันเอง" />
            <Bullet text={`จ่ายให้${other}ตรง ๆ ตามที่ตกลงกัน`} />
            <Bullet text={`${other}ได้เต็ม ${formatBaht(p.amount)}`} />
            <Bullet text="แพลตฟอร์มไม่ได้ถือเงินก้อนนี้ ถ้ามีปัญหาต้องตกลงคืนกันเอง" />
            <Text style={[typography.caption, styles.gapTop, { color: colors.textMuted }]}>เหมาะเมื่อมั่นใจกันแล้ว ไม่ต้องกดอะไร</Text>
          </Card3D>
          <Card3D padding={spacing.lg} style={styles.gapTop}>
            <Way icon="lock-key" title="จ่ายผ่านแพลตฟอร์ม" />
            <Bullet text={`ระบบพักเงินไว้ก่อน ${other}ยังไม่ได้เงิน`} />
            <Bullet text="งานเรียบร้อยแล้วคุณกดยืนยัน เงินถึงจ่ายออก" />
            <Bullet text="มีปัญหา แจ้งทีมงานได้ก่อนเงินออก" />
            <Bullet text={`${other}ได้ ${formatBaht(p.provider_amount)} หลังหักค่าบริการแพลตฟอร์ม ${p.gp_percent}%`} />
            {short ? (
              <>
                <NoticeBar tone="warning" icon="wallet" text={`ยอดใช้ได้ในกระเป๋า ${formatBaht(p.wallet_available ?? 0)} ยังไม่พอ`} style={styles.gapTop} />
                {!!onTopUp && <Button3D title="เติมเงิน" variant="secondary" icon="wallet" fullWidth onPress={onTopUp} style={styles.gapTop} />}
              </>
            ) : (
              <Button3D
                title={`จ่าย ${formatBaht(p.amount)}`}
                icon="wallet"
                fullWidth
                onPress={() =>
                  ask(
                    `จ่าย ${formatBaht(p.amount)} จากกระเป๋าเงิน?`,
                    `ระบบพักเงินไว้จนคุณยืนยันว่างานเรียบร้อย หรือครบ ${p.release_hours} ชั่วโมงหลังจบงานโดยไม่มีการแจ้งปัญหา ยกเลิกก่อนเริ่มงานได้คืนเต็มจำนวน`,
                    'จ่าย',
                    pay ? () => pay(p.amount) : undefined
                  )
                }
                style={styles.gapTop}
              />
            )}
          </Card3D>
        </View>
      </>
    );
  }

  if (p.state === 'none') return null;

  const due = p.release_due_at ? formatThaiDateTimeShort(p.release_due_at) : null;
  const text = {
    held: customer
      ? due
        ? `${other}แจ้งว่างานเสร็จแล้ว ตรวจงานแล้วกดยืนยัน ถ้าไม่กดอะไร ระบบจ่ายให้เอง ${due}`
        : p.can_confirm
          ? 'งานเรียบร้อยแล้วกดยืนยันได้เลย มีปัญหาให้แจ้งก่อน เงินจะยังไม่ออก'
          : `${other}ยังไม่ได้เงินก้อนนี้ ยกเลิกก่อนเริ่มงานได้คืนเต็มจำนวน`
      : due
        ? `ลูกค้ายืนยันเมื่อไรเงินเข้าทันที ถ้าไม่กดอะไร เข้าเอง ${due}`
        : `จบงานแล้วลูกค้ายืนยัน เงินเข้ากระเป๋าทันที ไม่กดอะไรภายใน ${p.release_hours} ชั่วโมงก็เข้าเอง`,
    disputed: 'ทีมงานดูแชต ข้อตกลง และสิ่งที่ทั้งสองฝ่ายแจ้ง แล้วตัดสินว่าคืนเท่าไร',
    released: p.refunded_amount > 0 ? `คืนลูกค้า ${formatBaht(p.refunded_amount)} ตามผลที่ทีมงานตัดสิน` : null,
    refunded: null,
  }[p.state];

  return (
    <>
      <SectionHeader title="ค่างานที่จ่ายผ่านแพลตฟอร์ม" />
      <Card3D padding={spacing.lg} style={styles.block}>
        <Text style={[typography.bodyStrong, { color: p.state === 'released' ? colors.success : colors.textStrong }]}>{jobPaymentTitle(p.state, viewer)}</Text>
        <PriceText amount={p.state === 'refunded' ? p.refunded_amount : customer ? p.amount : p.provider_amount} size="xl" tone="gold" bold />
        {!customer && p.state !== 'refunded' && (
          <Text style={[typography.caption, { color: colors.textMuted }]}>
            ลูกค้าจ่าย {formatBaht(p.amount)} หัก GP {p.gp_percent}% {formatBaht(p.gp_amount)}
          </Text>
        )}
        {!!text && <Text style={[typography.bodySm, styles.gapTop, { color: colors.text }]}>{text}</Text>}

        {(p.can_confirm || p.can_report) && !reporting && (
          <View style={[styles.row, styles.gapTop]}>
            {p.can_report && <Button3D title="แจ้งปัญหา" variant="secondary" onPress={() => setReporting(true)} style={styles.flex} />}
            {p.can_confirm && (
              <Button3D
                title="งานเรียบร้อย"
                icon="check"
                onPress={() => ask('งานเรียบร้อยแล้วใช่ไหม', `ยืนยันแล้วค่างานเข้ากระเป๋า${other}ทันที เรียกคืนไม่ได้`, 'ยืนยัน จ่ายเลย', confirm)}
                style={styles.flex}
              />
            )}
          </View>
        )}

        {p.can_report && reporting && (
          <View>
            <View style={[styles.chips, styles.gapTop]}>
              {JOB_REPORT_TYPES.map((t) => (
                <Chip key={t.key} size="sm" label={t.label} selected={type === t.key} onPress={() => setType(t.key)} />
              ))}
            </View>
            <FormField label="เกิดอะไรขึ้น" value={detail} onChangeText={setDetail} multiline maxLength={2000} placeholder="เล่าให้ทีมงานเข้าใจ และบอกว่าอยากให้ช่วยอย่างไร" />
            <View style={[styles.row, styles.gapTop]}>
              <Button3D title="กลับ" variant="secondary" onPress={() => setReporting(false)} style={styles.flex} />
              <Button3D title="ส่งและพักเงินไว้" onPress={sendReport} loadingText="กำลังส่ง..." style={styles.flex} />
            </View>
          </View>
        )}

        {p.can_return && (
          <Button3D
            title="คืนเงินให้ลูกค้า"
            variant="ghost"
            fullWidth
            onPress={() => ask(`คืน ${formatBaht(p.amount)} ให้ลูกค้า?`, 'คืนเต็มจำนวนทันที ใช้ตอนตกลงกันว่าไม่ทำแล้ว หรือต้องตกลงราคาใหม่', 'คืนเงิน', giveBack)}
            style={styles.gapTop}
          />
        )}
      </Card3D>
    </>
  );
};

const Way: React.FC<{ icon: 'hand-coins' | 'lock-key'; title: string }> = ({ icon, title }) => {
  const { colors } = useTheme();
  return (
    <View style={styles.way}>
      <View style={[styles.wayIcon, { backgroundColor: colors.goldSoft }]}>
        <Icon name={icon} size={19} color={colors.goldDeep} />
      </View>
      <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{title}</Text>
    </View>
  );
};

const Bullet: React.FC<{ text: string }> = ({ text }) => {
  const { colors } = useTheme();
  return (
    <View style={styles.bullet}>
      <Icon name="check" size={15} color={colors.goldDeep} weight="bold" />
      <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>{text}</Text>
    </View>
  );
};

const styles = StyleSheet.create({
  flex: { flex: 1 },
  block: { marginBottom: spacing.lg },
  gapTop: { marginTop: spacing.md },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm },
  way: { flexDirection: 'row', alignItems: 'center', gap: spacing.md, marginBottom: spacing.sm },
  wayIcon: { width: 34, height: 34, borderRadius: radii.md, alignItems: 'center', justifyContent: 'center' },
  bullet: { flexDirection: 'row', alignItems: 'flex-start', gap: spacing.sm, paddingVertical: 3 },
});
