/**
 * ReportContentButton — ปุ่ม "แจ้งปัญหา" ของเนื้อหาหนึ่งชิ้น + แผ่นล่างในตัว
 *
 * - ต้องเข้าสู่ระบบก่อนจึงแจ้งได้ (ยังไม่เข้า → พาไปหน้าเข้าสู่ระบบ)
 * - variant "link" = ปุ่มตัวหนังสือเล็กท้ายหน้า · "icon" = ธงอย่างเดียว (แถวรีวิว / หัวหน้าจอ)
 */

import React, { useState } from 'react';
import { Alert, Pressable, StyleSheet, type StyleProp, type ViewStyle } from 'react-native';
import { router } from 'expo-router';
import { Button3D, Icon } from '@/components/ui';
import type { ContentReportResult } from '@/services/api/moderationApi';
import { useAuthStore } from '@/stores/authStore';
import { useTheme, spacing } from '@/theme';
import { CONTENT_LABELS, ContentReportSheet, type ContentReportTarget } from './ContentReportSheet';

export interface ReportContentButtonProps {
  target: ContentReportTarget;
  variant?: 'link' | 'icon';
  /** สีไอคอน (วางบนหัวน้ำเงินต้องส่งสีอ่อน) */
  iconColor?: string;
  style?: StyleProp<ViewStyle>;
  onReported?: (result: ContentReportResult) => void;
}

/** ยังไม่เข้าสู่ระบบ → ชวนเข้าก่อน แล้วตอบ false */
export const ensureSignedInToReport = (): boolean => {
  if (useAuthStore.getState().isAuthenticated) return true;
  Alert.alert('เข้าสู่ระบบก่อนนะ', 'เข้าสู่ระบบแล้วแจ้งปัญหาได้เลย', [
    { text: 'ไว้ทีหลัง', style: 'cancel' },
    { text: 'เข้าสู่ระบบ', onPress: () => router.push('/login') },
  ]);
  return false;
};

export const ReportContentButton: React.FC<ReportContentButtonProps> = ({ target, variant = 'link', iconColor, style, onReported }) => {
  const { colors } = useTheme();
  const [open, setOpen] = useState(false);
  const label = `แจ้งปัญหา${CONTENT_LABELS[target.type]}`;
  const start = () => {
    if (ensureSignedInToReport()) setOpen(true);
  };

  return (
    <>
      {variant === 'icon' ? (
        <Pressable
          onPress={start}
          hitSlop={12}
          accessibilityRole="button"
          accessibilityLabel={label}
          style={({ pressed }) => [styles.icon, { opacity: pressed ? 0.6 : 1 }, style]}
        >
          <Icon name="flag" size={16} color={iconColor ?? colors.textMuted} />
        </Pressable>
      ) : (
        <Button3D title={label} icon="flag" variant="ghost" size="sm" onPress={start} style={style} />
      )}
      <ContentReportSheet target={open ? target : null} onClose={() => setOpen(false)} onReported={onReported} />
    </>
  );
};

const styles = StyleSheet.create({
  icon: { padding: spacing.xs },
});

export default ReportContentButton;
