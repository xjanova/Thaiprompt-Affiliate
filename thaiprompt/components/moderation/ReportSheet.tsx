/**
 * ReportSheet — bottom sheet รายงานอีกฝ่ายในออเดอร์/งานเดียวกัน (ผู้ซื้อ · ร้าน · ไรเดอร์)
 *
 * - โหลดหัวข้อจาก server ตามบทบาทของผู้ถูกรายงานทุกครั้งที่เปิด (หัวข้อปรับได้ที่ server)
 * - เลือกหัวข้อ (บังคับ) + รายละเอียด (ไม่บังคับ) + ติ๊ก "บล็อกด้วย"
 * - ส่งแล้ว onSubmitted(alsoBlocked) · 409 ALREADY_REPORTED = ถือว่ารายงานแล้ว
 * - ปิดระหว่างส่งไม่ได้ (busy) · unmount ระหว่างรอ = ไม่ setState
 */

import React, { useEffect, useRef, useState } from 'react';
import { ActivityIndicator, StyleSheet, View } from 'react-native';
import { RiderSheet } from '@/components/rider/RiderSheet';
import { Button3D, Chip } from '@/components/ui';
import { Text, TextInput } from '@/components/ui/Text';
import { useTheme, spacing, radii, typography } from '@/theme';
import {
  getReportCategories,
  submitReport,
  ROLE_LABELS,
  type ModerationSource,
  type PartyRole,
  type ReportCategory,
} from '@/services/api/moderationApi';

export interface ReportSheetProps {
  visible: boolean;
  onClose: () => void;
  targetUserId: number;
  targetRole: PartyRole;
  targetName: string;
  sourceType: ModerationSource;
  sourceId: number;
  actorRole?: PartyRole;
  /** ไม่แสดงตัวเลือก "บล็อกด้วย" (บล็อกอยู่แล้ว) */
  alreadyBlocked?: boolean;
  onSubmitted?: (alsoBlocked: boolean, message: string) => void;
}

const MAX_DETAIL = 1000;

export const ReportSheet: React.FC<ReportSheetProps> = ({
  visible,
  onClose,
  targetUserId,
  targetRole,
  targetName,
  sourceType,
  sourceId,
  actorRole,
  alreadyBlocked = false,
  onSubmitted,
}) => {
  const { colors } = useTheme();
  const [categories, setCategories] = useState<ReportCategory[]>([]);
  const [loading, setLoading] = useState(false);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [category, setCategory] = useState<string | null>(null);
  const [detail, setDetail] = useState('');
  const [alsoBlock, setAlsoBlock] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const mounted = useRef(true);

  useEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
    };
  }, []);

  // เปิดใหม่ = เริ่มฟอร์มใหม่ + โหลดหัวข้อ
  useEffect(() => {
    if (!visible) return;
    setCategory(null);
    setDetail('');
    setAlsoBlock(false);
    setError(null);
    setLoadError(null);
    setLoading(true);
    let cancelled = false;
    getReportCategories(targetRole).then((result) => {
      if (cancelled || !mounted.current) return;
      setLoading(false);
      if (result.success) {
        setCategories(result.data);
      } else {
        setLoadError(result.message);
      }
    });
    return () => {
      cancelled = true;
    };
  }, [visible, targetRole]);

  const submit = async () => {
    if (busy) return;
    if (!category) {
      setError('กรุณาเลือกหัวข้อที่ต้องการรายงาน');
      return;
    }
    setBusy(true);
    setError(null);
    const result = await submitReport({
      reporter_role: actorRole,
      target_user_id: targetUserId,
      target_role: targetRole,
      category,
      detail: detail.trim() || undefined,
      source_type: sourceType,
      source_id: sourceId,
      also_block: alsoBlock && !alreadyBlocked,
    });
    if (!mounted.current) return;
    setBusy(false);
    if (result.success) {
      onSubmitted?.(alsoBlock && !alreadyBlocked, result.message || 'ส่งรายงานแล้ว ทีมงานจะตรวจสอบโดยเร็ว');
      onClose();
      return;
    }
    if (result.code === 'ALREADY_REPORTED') {
      onSubmitted?.(false, result.message);
      onClose();
      return;
    }
    setError(result.message);
  };

  return (
    <RiderSheet
      visible={visible}
      onClose={onClose}
      busy={busy}
      title={`รายงาน${ROLE_LABELS[targetRole]}`}
      subtitle={targetName}
      icon="flag"
      tone="danger"
      footer={
        <Button3D
          title="ส่งรายงาน"
          variant="danger"
          fullWidth
          loading={busy}
          disabled={busy || !category}
          onPress={submit}
        />
      }
    >
      <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>เกิดอะไรขึ้น?</Text>
      {loading ? (
        <ActivityIndicator style={styles.loader} color={colors.gold} />
      ) : loadError ? (
        <Text style={[typography.bodySm, { color: colors.danger }]}>{loadError}</Text>
      ) : (
        <View style={styles.chips}>
          {categories.map((c) => (
            <Chip
              key={c.key}
              label={c.label}
              selected={category === c.key}
              tone="danger"
              onPress={() => setCategory(c.key)}
              disabled={busy}
            />
          ))}
        </View>
      )}

      <Text style={[typography.bodyStrong, styles.label, { color: colors.textStrong }]}>รายละเอียดเพิ่มเติม (ไม่บังคับ)</Text>
      <TextInput
        value={detail}
        onChangeText={(t) => setDetail(t.slice(0, MAX_DETAIL))}
        multiline
        numberOfLines={3}
        editable={!busy}
        placeholder="เล่าสิ่งที่เกิดขึ้นสั้นๆ ช่วยให้ทีมงานตรวจสอบได้เร็วขึ้น"
        placeholderTextColor={colors.textFaint}
        style={[
          typography.body,
          styles.input,
          { color: colors.text, backgroundColor: colors.inset, borderColor: colors.border },
        ]}
      />

      {!alreadyBlocked && (
        <Chip
          label={alsoBlock ? '✓ บล็อกคนนี้ด้วย' : 'บล็อกคนนี้ด้วย (จะไม่ถูกจับคู่กันอีก)'}
          selected={alsoBlock}
          onPress={() => setAlsoBlock((v) => !v)}
          disabled={busy}
          style={styles.blockChip}
        />
      )}

      {!!error && <Text style={[typography.bodySm, styles.error, { color: colors.danger }]}>{error}</Text>}

      <Text style={[typography.caption, styles.note, { color: colors.textMuted }]}>
        ทีมงานจะตรวจสอบก่อนหักคะแนน · อีกฝ่ายไม่เห็นว่าใครรายงาน
      </Text>
    </RiderSheet>
  );
};

const styles = StyleSheet.create({
  loader: { marginVertical: spacing.lg },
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
  error: { marginTop: spacing.md },
  note: { marginTop: spacing.md },
});

export default ReportSheet;
