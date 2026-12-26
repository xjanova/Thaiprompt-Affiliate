/**
 * แผ่นร้องเรียนเรื่องในเขต — ส่งถึงทีมงานเป็นตั๋ว ได้เลขที่เรื่องไว้ติดตาม (ชุดเดียวกับเว็บ)
 *
 * ร้องเรียนตัวผู้จัดการเขต = ถึงทีมงานเท่านั้น: ไม่มีตัวเลือกส่งให้ผู้จัดการเขต และ server ไม่ส่งต่อแม้แอปส่งค่ามา
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Alert, Pressable, StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Button3D, Chip, Icon, openWebsite } from '@/components/ui';
import { resultHaptic, selectionHaptic } from '@/components/ui/haptics';
import { Field, FormSheet } from '@/components/shop/FormSheet';
import { useMountedRef } from '@/components/taladsod/hooks';
import { useTheme, radii, spacing, typography } from '@/theme';
import {
  ZONE_TOPIC_MANAGER,
  sendZoneComplaint,
  type NearbyZone,
  type ZoneComplaintResult,
  type ZoneComplaintTopic,
} from '@/services/api/zoneMapApi';

export interface ZoneComplaintSheetProps {
  /** เขตที่กดร้องเรียน · null = ปิดแผ่น */
  zoneCode: string | null;
  zones: NearbyZone[];
  topics: ZoneComplaintTopic[];
  meId: number;
  onChat: (managerId: number, ampCode: string) => void;
  onClose: () => void;
}

const MIN_DETAILS = 10;
const MAX_DETAILS = 2000;
/** รอแผ่นปิดก่อนเปิดหน้าอื่น (iOS เปิดซ้อนแผ่นที่กำลังปิดไม่ได้) */
const CLOSE_MS = 350;

export const ZoneComplaintSheet: React.FC<ZoneComplaintSheetProps> = ({ zoneCode, zones, topics, meId, onChat, onClose }) => {
  const { colors } = useTheme();
  const mountedRef = useMountedRef();
  const sendingRef = useRef(false);
  const [code, setCode] = useState('');
  const [topic, setTopic] = useState('');
  const [details, setDetails] = useState('');
  const [tell, setTell] = useState(false);
  const [sending, setSending] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [done, setDone] = useState<(ZoneComplaintResult & { code: string; managerId: number | null }) | null>(null);

  // เปิดใหม่ = เขตที่กดมา · ข้อความที่พิมพ์ค้างไว้ยังอยู่ (เผลอปิดแผ่นไม่ต้องพิมพ์ใหม่)
  useEffect(() => {
    if (!zoneCode) return;
    setCode(zoneCode);
    setTell(false);
    setError(null);
    setDone(null);
  }, [zoneCode]);

  const zone = zones.find((z) => z.code === code) ?? null;
  const manager = zone?.manager && zone.manager.id !== meId ? zone.manager : null;
  const canTell = !!manager && topic !== '' && topic !== ZONE_TOPIC_MANAGER;

  const submit = useCallback(async () => {
    if (sendingRef.current) return;
    const problem = !topic
      ? 'กรุณาเลือกเรื่องที่ร้องเรียน'
      : details.trim().length < MIN_DETAILS
        ? `เล่ารายละเอียดเพิ่มอีกนิด (อย่างน้อย ${MIN_DETAILS} ตัวอักษร)`
        : null;
    setError(problem);
    if (problem) return;

    sendingRef.current = true;
    setSending(true);
    try {
      const res = await sendZoneComplaint({ ampCode: code, topic, details, tellManager: canTell && tell });
      if (!mountedRef.current) return;
      resultHaptic(res.success ? 'success' : 'error');
      if (!res.success) {
        setError(res.message);
        return;
      }
      setDone({ ...res.data, code, managerId: res.data.manager && manager ? manager.id : null });
      setTopic('');
      setDetails('');
      setTell(false);
    } finally {
      sendingRef.current = false;
      if (mountedRef.current) setSending(false);
    }
  }, [topic, details, code, canTell, tell, manager, mountedRef]);

  const closeThen = useCallback(
    (next: () => void) => {
      onClose();
      setTimeout(next, CLOSE_MS);
    },
    [onClose]
  );

  const follow = useCallback(() => {
    if (!done) return;
    const path = done.ticketId > 0 ? `/user/tickets/${done.ticketId}` : '/user/tickets';
    closeThen(async () => {
      if ((await openWebsite(path)) === 'failed') Alert.alert('เปิดเว็บไซต์ไม่สำเร็จ', 'ลองใหม่อีกครั้งนะ');
    });
  }, [done, closeThen]);

  if (done) {
    return (
      <FormSheet
        visible={!!zoneCode}
        icon="check-circle"
        title="ส่งเรื่องแล้ว"
        description="ทีมงานจะตอบกลับในเรื่องนี้ และแจ้งเตือนคุณเมื่อมีคำตอบ"
        submitLabel="ติดตามเรื่องนี้"
        onSubmit={follow}
        onClose={onClose}
      >
        <View style={[styles.ticket, { backgroundColor: colors.inset }]}>
          <Text style={[typography.caption, { color: colors.textMuted }]}>เลขที่เรื่อง</Text>
          <Text selectable style={[typography.h2, { color: colors.textStrong }]}>
            {done.ticketNumber}
          </Text>
        </View>
        {done.manager ? (
          <Text style={[typography.body, styles.gap, { color: colors.text }]}>{done.manager} ได้รับเรื่องในแชทแล้ว</Text>
        ) : null}
        {done.managerId ? (
          <Button3D
            title="เปิดแชทกับผู้จัดการเขต"
            variant="secondary"
            fullWidth
            style={styles.gap}
            onPress={() => closeThen(() => onChat(done.managerId!, done.code))}
          />
        ) : null}
      </FormSheet>
    );
  }

  return (
    <FormSheet
      visible={!!zoneCode}
      icon="megaphone"
      title="ร้องเรียนเรื่องในพื้นที่"
      description="เรื่องส่งถึงทีมงานไทยพร้อม แล้วคุณติดตามคำตอบได้จากเลขที่เรื่อง"
      submitLabel="ส่งเรื่องถึงทีมงาน"
      onSubmit={submit}
      busy={sending}
      error={error}
      onClose={onClose}
    >
      <Text style={[typography.caption, styles.label, { color: colors.textMuted }]}>เขตที่เกิดเรื่อง</Text>
      <View style={styles.chips}>
        {zones.map((z) => (
          <Chip
            key={z.code}
            label={z.label}
            size="sm"
            selected={z.code === code}
            disabled={sending}
            onPress={() => {
              // เปลี่ยนเขต = คนละผู้จัดการเขต ต้องยินยอมใหม่
              if (z.code !== code) setTell(false);
              setCode(z.code);
            }}
          />
        ))}
      </View>

      <Text style={[typography.caption, styles.label, { color: colors.textMuted }]}>เรื่องอะไร</Text>
      <View style={styles.chips}>
        {topics.map((t) => (
          <Chip
            key={t.key}
            label={t.label}
            selected={t.key === topic}
            disabled={sending}
            onPress={() => {
              setTopic(t.key);
              setError(null);
            }}
          />
        ))}
      </View>
      {topic === ZONE_TOPIC_MANAGER ? (
        <View style={[styles.note, { backgroundColor: colors.infoSoft }]}>
          <Icon name="lock" size={18} color={colors.info} />
          <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>เรื่องนี้ส่งถึงทีมงานเท่านั้น ผู้จัดการเขตไม่เห็น</Text>
        </View>
      ) : null}

      <Field
        label="รายละเอียด"
        required
        multiline
        value={details}
        onChangeText={(v) => {
          setDetails(v);
          setError(null);
        }}
        editable={!sending}
        maxLength={MAX_DETAILS}
        placeholder="เกิดอะไรขึ้น ที่ไหน เมื่อไหร่ ถ้ามีเลขออเดอร์หรือชื่อร้าน ใส่มาด้วย"
      />

      {canTell ? (
        <Pressable
          onPress={() => {
            selectionHaptic();
            setTell((v) => !v);
          }}
          disabled={sending}
          accessibilityRole="checkbox"
          accessibilityState={{ checked: tell, disabled: sending }}
          accessibilityLabel="ให้ผู้จัดการเขตช่วยดูด้วย"
          style={[styles.tell, { borderColor: tell ? colors.gold : colors.border, backgroundColor: tell ? colors.goldSoft : 'transparent' }]}
        >
          <View
            style={[
              styles.checkbox,
              tell
                ? { backgroundColor: colors.navyFill, borderColor: colors.navyFill }
                : { backgroundColor: colors.card, borderColor: colors.textFaint },
            ]}
          >
            {tell ? <Icon name="check" size={16} color={colors.goldLight} weight="bold" /> : null}
          </View>
          <View style={styles.flex}>
            <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>ให้ผู้จัดการเขตช่วยดูด้วย</Text>
            <Text style={[typography.caption, { color: colors.textMuted }]}>
              ผู้จัดการเขตจะเห็นชื่อคุณและเรื่องนี้ในแชท แล้วคุยต่อกันได้
            </Text>
          </View>
        </Pressable>
      ) : null}
    </FormSheet>
  );
};

const styles = StyleSheet.create({
  flex: { flex: 1 },
  gap: { marginTop: spacing.md },
  label: { marginTop: spacing.md, marginBottom: spacing.xs, fontWeight: '600' },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm },
  note: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm, marginTop: spacing.md, padding: spacing.md, borderRadius: radii.md },
  ticket: { marginTop: spacing.lg, padding: spacing.lg, borderRadius: radii.md, alignItems: 'center' },
  tell: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    marginTop: spacing.md,
    padding: spacing.md,
    borderRadius: radii.md,
    borderWidth: 1,
  },
  checkbox: { width: 26, height: 26, borderRadius: 8, borderWidth: 1.5, alignItems: 'center', justifyContent: 'center' },
});
