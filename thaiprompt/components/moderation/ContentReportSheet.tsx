/**
 * ContentReportSheet — แผ่นล่างแจ้งเนื้อหาไม่เหมาะสม (ไลฟ์ · คอมเมนต์ · สินค้า · รีวิว · ร้าน · แชทเขต)
 *
 * - ต่างจาก ReportSheet: ไม่ต้องมีออเดอร์ร่วมกัน และไม่หักคะแนนใครทันที ทีมงานตรวจก่อน
 * - หัวข้อโหลดจาก server · โหลดไม่ได้ใช้ชุดสำรองในแอป (ต้องแจ้งได้เสมอ)
 * - "บล็อกด้วย" → จำเลขเจ้าของเนื้อหาใน blockedUsersStore คอมเมนต์ของคนนั้นหายจากจอทันที
 * - ปิดระหว่างส่งไม่ได้ · unmount ระหว่างรอ = ไม่ setState
 */

import React, { useEffect, useRef, useState } from 'react';
import { Alert, StyleSheet, View } from 'react-native';
import { RiderSheet } from '@/components/rider/RiderSheet';
import { Button3D, Chip } from '@/components/ui';
import { Text, TextInput } from '@/components/ui/Text';
import {
  FALLBACK_CONTENT_REASONS,
  getContentReportReasons,
  submitContentReport,
  type ContentReportReason,
  type ContentReportResult,
  type ReportableContent,
} from '@/services/api/moderationApi';
import { useAuthStore } from '@/stores/authStore';
import { useBlockedUsersStore } from '@/stores/blockedUsersStore';
import { useTheme, radii, spacing, typography } from '@/theme';

export interface ContentReportTarget {
  type: ReportableContent;
  id: number;
  /** ชื่อที่แสดงใต้หัวแผ่น (ชื่อสินค้า / ชื่อคนคอมเมนต์) */
  name?: string;
}

export interface ContentReportSheetProps {
  /** null = ปิด */
  target: ContentReportTarget | null;
  onClose: () => void;
  onReported?: (result: ContentReportResult) => void;
}

const MAX_DETAIL = 1000;
/** รอแผ่นล่างปิดก่อนเปิด Alert (iOS เปิดซ้อน modal ไม่ขึ้น) */
const AFTER_CLOSE_MS = 350;

export const CONTENT_LABELS: Record<ReportableContent, string> = {
  live: 'ไลฟ์นี้',
  live_comment: 'คอมเมนต์นี้',
  product: 'สินค้านี้',
  product_review: 'รีวิวนี้',
  store: 'ร้านนี้',
  market_shop: 'ร้านนี้',
  market_listing: 'เมนูนี้',
  zone_chat: 'แชทนี้',
};

export const ContentReportSheet: React.FC<ContentReportSheetProps> = ({ target, onClose, onReported }) => {
  const { colors } = useTheme();
  const userId = useAuthStore((s) => s.user?.id ?? null);
  const [reasons, setReasons] = useState<ContentReportReason[]>(FALLBACK_CONTENT_REASONS);
  const [reason, setReason] = useState<string | null>(null);
  const [detail, setDetail] = useState('');
  const [alsoBlock, setAlsoBlock] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const mounted = useRef(true);
  // ค้างชื่อไว้ระหว่างแผ่นกำลังเลื่อนปิด
  const lastTarget = useRef<ContentReportTarget | null>(null);
  if (target) lastTarget.current = target;
  const shown = target ?? lastTarget.current;
  const openKey = target ? `${target.type}:${target.id}` : null;

  useEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
    };
  }, []);

  // เปิดใหม่ = เริ่มฟอร์มใหม่
  useEffect(() => {
    if (!openKey) return undefined;
    setReason(null);
    setDetail('');
    setAlsoBlock(false);
    setError(null);
    let cancelled = false;
    getContentReportReasons().then((res) => {
      if (!cancelled && mounted.current && res.success && res.data.length > 0) setReasons(res.data);
    });
    return () => {
      cancelled = true;
    };
  }, [openKey]);

  const submit = async () => {
    if (busy || !target) return;
    if (!reason) {
      setError('กรุณาเลือกเหตุผล');
      return;
    }
    setBusy(true);
    setError(null);
    const res = await submitContentReport({
      content_type: target.type,
      content_id: target.id,
      reason,
      detail: detail.trim() || undefined,
      also_block: alsoBlock,
    });
    if (res.success && res.data.blocked && res.data.owner_user_id) {
      useBlockedUsersStore.getState().add(userId, res.data.owner_user_id);
    }
    if (!mounted.current) return;
    setBusy(false);
    if (!res.success) {
      setError(res.message);
      return;
    }
    onReported?.(res.data);
    onClose();
    const blockNote = !alsoBlock
      ? ''
      : res.data.blocked
        ? '\nบล็อกแล้ว ปลดได้ที่ ตั้งค่า > รายชื่อที่บล็อก & รายงาน'
        : '\nแต่ยังบล็อกไม่สำเร็จ ลองอีกครั้งภายหลัง';
    setTimeout(() => Alert.alert('รับเรื่องแล้ว', `ขอบคุณที่แจ้ง ทีมงานจะตรวจสอบ${blockNote}`), AFTER_CLOSE_MS);
  };

  return (
    <RiderSheet
      visible={!!target}
      onClose={onClose}
      busy={busy}
      title={shown ? `แจ้งปัญหา${CONTENT_LABELS[shown.type]}` : 'แจ้งปัญหา'}
      subtitle={shown?.name}
      icon="flag"
      tone="danger"
      footer={<Button3D title="ส่งเรื่อง" variant="danger" fullWidth loading={busy} disabled={busy || !reason} onPress={submit} />}
    >
      <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>มีปัญหาเรื่องอะไร</Text>
      <View style={styles.chips}>
        {reasons.map((r) => (
          <Chip key={r.code} label={r.label} selected={reason === r.code} tone="danger" onPress={() => setReason(r.code)} disabled={busy} />
        ))}
      </View>

      <Text style={[typography.bodyStrong, styles.label, { color: colors.textStrong }]}>รายละเอียดเพิ่มเติม (ไม่บังคับ)</Text>
      <TextInput
        value={detail}
        onChangeText={(t) => setDetail(t.slice(0, MAX_DETAIL))}
        multiline
        numberOfLines={3}
        editable={!busy}
        accessibilityLabel="รายละเอียดเพิ่มเติม"
        placeholder="เล่าสั้นๆ ว่าเจออะไร"
        placeholderTextColor={colors.textFaint}
        style={[typography.body, styles.input, { color: colors.text, backgroundColor: colors.inset, borderColor: colors.border }]}
      />

      <Chip
        label={alsoBlock ? '✓ บล็อกเจ้าของเนื้อหานี้ด้วย' : 'บล็อกเจ้าของเนื้อหานี้ด้วย'}
        selected={alsoBlock}
        onPress={() => setAlsoBlock((v) => !v)}
        disabled={busy}
        style={styles.blockChip}
      />

      {!!error && <Text style={[typography.bodySm, styles.note, { color: colors.danger }]}>{error}</Text>}

      <Text style={[typography.caption, styles.note, { color: colors.textMuted }]}>เจ้าของเนื้อหาไม่เห็นว่าใครเป็นคนแจ้ง</Text>
    </RiderSheet>
  );
};

const styles = StyleSheet.create({
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm, marginTop: spacing.sm },
  label: { marginTop: spacing.lg },
  input: {
    marginTop: spacing.sm,
    minHeight: 84,
    borderWidth: 1,
    borderRadius: radii.md,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
    textAlignVertical: 'top',
  },
  blockChip: { marginTop: spacing.md, alignSelf: 'flex-start' },
  note: { marginTop: spacing.md },
});

export default ContentReportSheet;
