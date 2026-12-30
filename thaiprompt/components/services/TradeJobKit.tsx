/**
 * สรุปงานตามอาชีพ + ข้อตกลงราคาและเวลา — ใช้ร่วมกันทั้งฝั่งลูกค้าและผู้ให้บริการ
 *
 * ข้อมูลที่แต่ละฝ่ายเห็นถูกคัดมาจาก server แล้ว (ก่อนรับงานไม่มีที่อยู่เต็ม/คำตอบส่วนตัว)
 */

import React, { useMemo, useRef, useState } from 'react';
import { Alert, Linking, Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { Image } from 'expo-image';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, Chip, Icon, PriceText, SectionHeader, formatBaht, resultHaptic } from '@/components/ui';
import { FormField, InfoRow, NoticeBar } from './ServiceKit';
import { useTheme, spacing, radii, typography } from '@/theme';
import type { ApiResult } from '@/services/api/client';
import type { AgreementInput } from '@/services/api/serviceBookingApi';
import { buildDayOptions, buildTimeSlots, combineDayTime, formatThaiDateTimeShort } from '@/utils/serviceBooking';
import { agreementTitle, parsePriceInput, type TradeJob } from '@/utils/serviceTrades';

/** สิ่งที่ลูกค้าแจ้งมา: คำตอบ · ข้อความ · รูป */
export const TradeJobSummary: React.FC<{ job: TradeJob; title: string }> = ({ job, title }) => {
  const { colors } = useTheme();
  const rows = job.answers.length + (job.notes ? 1 : 0) + (job.reference_price ? 1 : 0);
  if (rows === 0 && job.photos.length === 0 && !job.has_hidden) return null;
  return (
    <>
      <SectionHeader title={title} />
      <Card3D padding={spacing.lg} style={styles.block}>
        {job.answers.map((x) => (
          <View key={x.key} style={styles.answer}>
            <Text style={[typography.caption, styles.answerLabel, { color: colors.textMuted }]}>{x.label}</Text>
            <Text style={[typography.bodyStrong, styles.flex, { color: colors.textStrong }]}>{x.text}</Text>
          </View>
        ))}
        {!!job.reference_price && (
          <View style={styles.answer}>
            <Text style={[typography.caption, styles.answerLabel, { color: colors.textMuted }]}>ราคาอ้างอิง</Text>
            <Text style={[typography.bodyStrong, styles.flex, { color: colors.textStrong }]}>{formatBaht(job.reference_price)}</Text>
          </View>
        )}
        {!!job.notes && <Text style={[typography.body, styles.gapTop, { color: colors.text }]}>{job.notes}</Text>}
        {job.photos.length > 0 && (
          <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.photos}>
            {job.photos.map((uri, i) => (
              <Pressable key={uri} onPress={() => Linking.openURL(uri).catch(() => {})} accessibilityRole="imagebutton" accessibilityLabel={`เปิดรูปที่ ${i + 1}`}>
                <Image source={{ uri }} style={styles.photo} contentFit="cover" />
              </Pressable>
            ))}
          </ScrollView>
        )}
        {job.has_hidden && <NoticeBar icon="lock-key" text="มีรายละเอียดเพิ่ม เปิดให้เห็นหลังรับงาน" style={styles.gapTop} />}
      </Card3D>
    </>
  );
};

/** รายการเตรียมตัว (ลูกค้า) / ควรถามและเตรียม (ผู้ให้บริการ) */
export const TradeChecklist: React.FC<{ items: string[]; title: string }> = ({ items, title }) => {
  const { colors } = useTheme();
  if (items.length === 0) return null;
  return (
    <>
      <SectionHeader title={title} />
      <Card3D padding={spacing.lg} style={styles.block}>
        {items.map((t) => (
          <View key={t} style={styles.check}>
            <Icon name="check" size={16} color={colors.goldDeep} weight="bold" />
            <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>{t}</Text>
          </View>
        ))}
      </Card3D>
    </>
  );
};

interface AgreementProps {
  job: TradeJob;
  /** คำเรียกอีกฝ่าย เช่น ลูกค้า / หมอนวด */
  other: string;
  propose: (input: AgreementInput) => Promise<ApiResult<unknown>>;
  respond: (accept: boolean, proposedAt: string | null) => Promise<ApiResult<unknown>>;
  /** โหลดงานใหม่หลังส่ง/ตอบ */
  onChanged: () => Promise<void> | void;
}

export const AgreementCard: React.FC<AgreementProps> = ({ job, other, propose, respond, onChanged }) => {
  const { colors } = useTheme();
  const deal = job.agreement;
  const [open, setOpen] = useState(false);
  const [price, setPrice] = useState('');
  const [note, setNote] = useState('');
  const [moveTime, setMoveTime] = useState(false);
  const days = useMemo(() => buildDayOptions(14), []);
  const [dayKey, setDayKey] = useState(days[0]?.key ?? '');
  const [time, setTime] = useState<string | null>(null);
  const busyRef = useRef(false);

  if (!deal && !job.can_propose) return null;

  const day = days.find((d) => d.key === dayKey) || days[0];
  const slots = day ? buildTimeSlots(day.date, { startHour: 6, endHour: 22 }) : [];

  const run = async (fn: () => Promise<ApiResult<unknown>>) => {
    if (busyRef.current) return;
    busyRef.current = true;
    try {
      const res = await fn();
      resultHaptic(res.success ? 'success' : 'error');
      if (res.success) setOpen(false);
      else Alert.alert('ยังไม่สำเร็จ', res.message);
      await onChanged();
    } finally {
      busyRef.current = false;
    }
  };

  const startEdit = () => {
    setPrice(deal?.price != null ? String(deal.price) : '');
    setNote(deal?.note ?? '');
    setMoveTime(false);
    setTime(null);
    setOpen(true);
  };

  const send = () => {
    const amount = parsePriceInput(price);
    if (Number.isNaN(amount)) {
      Alert.alert('ใส่ค่างานเป็นตัวเลข', 'เช่น 500');
      return;
    }
    if (moveTime && !time) {
      Alert.alert('เลือกเวลานัดก่อนนะ');
      return;
    }
    // ไม่เปลี่ยนเวลา แต่เคยเสนอเวลาไว้ → ส่งเวลาเดิมไปด้วย ไม่ให้หายไปจากสรุป
    const kept = deal?.scheduled_at && Date.parse(deal.scheduled_at) > Date.now() ? deal.scheduled_at : null;
    const at = moveTime && time && day ? combineDayTime(day.date, time) : kept;
    if (amount === null && !at) {
      Alert.alert('ใส่ค่างานหรือเวลานัดก่อนนะ');
      return;
    }
    return run(() => propose({ price: amount, scheduled_at: at, note: note.trim() }));
  };

  const accept = () =>
    new Promise<void>((resolve) => {
      const lines = [deal?.price != null ? `ค่างาน ${formatBaht(deal.price)}` : null, deal?.scheduled_at ? `นัด ${formatThaiDateTimeShort(deal.scheduled_at)}` : null, deal?.note]
        .filter(Boolean)
        .join('\n');
      Alert.alert('ตกลงตามนี้ไหม', lines, [
        { text: 'ยังก่อน', style: 'cancel', onPress: () => resolve() },
        { text: 'ตกลง', onPress: () => run(() => respond(true, deal?.proposed_at ?? null)).finally(resolve) },
      ], { cancelable: true, onDismiss: () => resolve() });
    });

  return (
    <>
      <SectionHeader title="ราคาและเวลาที่ตกลงกัน" />
      <Card3D padding={spacing.lg} style={styles.block}>
        {deal ? (
          <>
            <Text style={[typography.bodyStrong, { color: deal.status === 'accepted' ? colors.success : colors.textStrong }]}>{agreementTitle(deal, other)}</Text>
            {deal.price != null && <PriceText amount={deal.price} size="xl" tone="gold" bold />}
            {!!deal.scheduled_at && <Text style={[typography.body, { color: colors.textStrong }]}>นัด {formatThaiDateTimeShort(deal.scheduled_at)}</Text>}
            {!!deal.note && <Text style={[typography.bodySm, { color: colors.text }]}>{deal.note}</Text>}
            {deal.can_respond && !open && (
              <View style={[styles.row, styles.gapTop]}>
                <Button3D title="ขอคุยเพิ่ม" variant="secondary" onPress={() => run(() => respond(false, deal.proposed_at))} style={styles.flex} />
                <Button3D title="ตกลง" icon="check" onPress={accept} style={styles.flex} />
              </View>
            )}
          </>
        ) : (
          !open && <Text style={[typography.bodySm, { color: colors.text }]}>โทรหรือแชตกับ{other}ให้ลงตัวก่อน แล้วส่งสรุปให้กดยืนยัน จะได้เข้าใจตรงกัน ตกลงแล้วค่อยเลือกวิธีจ่าย</Text>
        )}

        {job.can_propose && !open && (
          <Button3D title={deal ? 'แก้ราคาหรือเวลา' : 'ส่งสรุปราคาและเวลา'} variant={deal ? 'ghost' : 'secondary'} icon="note-pencil" fullWidth onPress={startEdit} style={styles.gapTop} />
        )}
        {job.can_propose && open && (
          <View>
            <FormField label="ค่างาน (บาท)" value={price} onChangeText={setPrice} keyboardType="decimal-pad" maxLength={12} placeholder="เช่น 500" />
            <View style={[styles.chips, styles.gapTop]}>
              <Chip label="เวลาเดิม" size="sm" selected={!moveTime} onPress={() => setMoveTime(false)} />
              <Chip label="เปลี่ยนเวลานัด" size="sm" icon="calendar" selected={moveTime} onPress={() => setMoveTime(true)} />
            </View>
            {moveTime && (
              <>
                <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.photos}>
                  {days.map((d) => (
                    <Chip
                      key={d.key}
                      size="sm"
                      label={`${d.label} ${d.sub}`}
                      selected={d.key === dayKey}
                      onPress={() => {
                        setDayKey(d.key);
                        setTime(null);
                      }}
                    />
                  ))}
                </ScrollView>
                {slots.length === 0 ? (
                  <NoticeBar tone="warning" icon="clock" text="วันนี้เลยเวลาแล้ว เลือกวันถัดไปนะ" style={styles.gapTop} />
                ) : (
                  <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.photos}>
                    {slots.map((s) => (
                      <Chip key={s} size="sm" label={s} selected={time === s} onPress={() => setTime(s)} />
                    ))}
                  </ScrollView>
                )}
              </>
            )}
            <FormField label="รายละเอียด ไม่บังคับ" value={note} onChangeText={setNote} maxLength={300} placeholder="เช่น รวมค่าอะไหล่แล้ว" />
            <View style={[styles.row, styles.gapTop]}>
              <Button3D title="กลับ" variant="secondary" onPress={() => setOpen(false)} style={styles.flex} />
              <Button3D title={`ส่งให้${other}`} onPress={send} loadingText="กำลังส่ง..." style={styles.flex} />
            </View>
          </View>
        )}
      </Card3D>
    </>
  );
};

/** ปลายทางของงานที่มีสองจุด (รถยก ขนย้าย ส่งของ พาไปหาหมอ) */
export const DestinationRow: React.FC<{ job: TradeJob; last?: boolean }> = ({ job, last }) =>
  job.destination ? <InfoRow icon="flag" label={job.destination.label} value={job.destination.address || '-'} last={last} /> : null;

const styles = StyleSheet.create({
  flex: { flex: 1 },
  block: { marginBottom: spacing.lg },
  gapTop: { marginTop: spacing.md },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm },
  answer: { flexDirection: 'row', gap: spacing.md, paddingVertical: 5 },
  answerLabel: { width: 116, paddingTop: 2 },
  photos: { gap: spacing.sm, paddingTop: spacing.md },
  photo: { width: 96, height: 96, borderRadius: radii.md },
  check: { flexDirection: 'row', alignItems: 'flex-start', gap: spacing.sm, paddingVertical: 4 },
});
