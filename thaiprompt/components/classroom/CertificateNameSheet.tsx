/**
 * แผ่นตั้งชื่อบนใบประกาศ — เปิดจากการ์ดแรกของห้องเรียน (เหมือนการ์ดแรกบนเว็บ)
 *
 * บันทึกแล้วใบเดิมทุกใบเปลี่ยนชื่อตาม · ชื่อใช้ไม่ได้ = server ตอบเหตุผลภาษาไทย แสดงใต้ช่อง แผ่นไม่ปิด
 */

import React, { useEffect, useRef, useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { Text, TextInput } from '@/components/ui/Text';
import { ConsentSheet } from '@/components/ui';
import { useTheme, spacing, typography } from '@/theme';
import { setCertificateName, type LmsSummary } from './lmsApi';

/** เท่ากับ CertificateName::MAX_LENGTH ที่ server */
const MAX_LENGTH = 80;

export interface CertificateNameSheetProps {
  visible: boolean;
  summary: LmsSummary;
  onClose: () => void;
  onSaved: (summary: LmsSummary) => void;
}

export const CertificateNameSheet: React.FC<CertificateNameSheetProps> = ({ visible, summary, onClose, onSaved }) => {
  const { colors } = useTheme();
  const [name, setName] = useState('');
  const [error, setError] = useState<string | null>(null);
  const mountedRef = useRef(true);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  // เปิดใหม่ทุกครั้ง = เริ่มจากชื่อที่ใช้อยู่
  useEffect(() => {
    if (!visible) return;
    setName(summary.certificate_name ?? '');
    setError(null);
  }, [visible, summary.certificate_name]);

  const save = async () => {
    setError(null);
    const res = await setCertificateName(name);
    if (!mountedRef.current) return;
    if (res.success) onSaved(res.data);
    else setError(res.message);
  };

  return (
    <ConsentSheet
      visible={visible}
      title="ชื่อบนใบประกาศ"
      description="ใส่ชื่อจริงและนามสกุล ตรวจตัวสะกดก่อนบันทึก"
      acceptLabel="บันทึกชื่อ"
      declineLabel="ยกเลิก"
      acceptDisabled={name.trim().length === 0}
      onAccept={save}
      onDecline={onClose}
      footnote={
        summary.certificates > 0
          ? `ใบเดิม ${summary.certificates} ใบจะเปลี่ยนเป็นชื่อนี้ด้วย ใบที่พิมพ์ไว้แล้วให้พิมพ์ใหม่`
          : undefined
      }
    >
      <View style={styles.field}>
        <TextInput
          value={name}
          onChangeText={(text) => {
            setName(text);
            setError(null);
          }}
          maxLength={MAX_LENGTH}
          autoCorrect={false}
          autoComplete="name"
          placeholder="เช่น สมชาย ใจดี"
          placeholderTextColor={colors.textFaint}
          accessibilityLabel="ชื่อที่จะพิมพ์บนใบประกาศ"
          style={[
            typography.body,
            styles.input,
            { color: colors.textStrong, backgroundColor: colors.inset, borderColor: error ? colors.danger : colors.border },
          ]}
        />
        {!!error && (
          <Text accessibilityRole="alert" style={[typography.caption, { color: colors.danger }]}>
            {error}
          </Text>
        )}
      </View>
    </ConsentSheet>
  );
};

const styles = StyleSheet.create({
  field: {
    marginTop: spacing.lg,
    gap: spacing.sm,
  },
  input: {
    minHeight: 52,
    paddingHorizontal: spacing.md,
    borderRadius: 14,
    borderWidth: 1,
  },
});
