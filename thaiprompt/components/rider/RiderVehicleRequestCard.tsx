/**
 * คำขอเปลี่ยนรถที่รอแอดมินอนุมัติ / เพิ่งไม่ผ่าน (rider.vehicle_request จาก server)
 *
 * ระหว่างรอ ไรเดอร์ใช้รถคันเดิมรับงานต่อได้ตามปกติ · ยกเลิกคำขอได้ (ถามยืนยันก่อน รูปเอกสารคันใหม่ถูกลบ)
 */

import React, { useEffect, useRef, useState } from 'react';
import { Alert, StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import { router } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Button3D, Pill, resultHaptic } from '@/components/ui';
import { useTheme, spacing, typography } from '@/theme';
import { cancelRiderVehicleRequest, type RiderStatus, type RiderVehicleRequest } from '@/services/api/riderApi';
import { NoticeCard } from './RiderVisuals';

export interface RiderVehicleRequestCardProps {
  request: RiderVehicleRequest;
  /** ไม่ส่ง = ไม่แสดงปุ่มยกเลิก */
  onCancelled?: (rider: RiderStatus) => void;
  /** อยู่หน้าเอกสารแล้ว = ไม่ต้องมีปุ่มไปหน้าเอกสาร */
  hideDocumentsButton?: boolean;
  style?: StyleProp<ViewStyle>;
}

export const RiderVehicleRequestCard: React.FC<RiderVehicleRequestCardProps> = ({ request, onCancelled, hideDocumentsButton, style }) => {
  const { colors } = useTheme();
  const [cancelling, setCancelling] = useState(false);
  const mountedRef = useRef(true);
  const pending = request.status === 'pending';
  const missing = pending && request.documents_missing.length > 0;

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const cancel = async () => {
    if (cancelling) return;
    setCancelling(true);
    const res = await cancelRiderVehicleRequest();
    if (!mountedRef.current) return;
    setCancelling(false);
    resultHaptic(res.success ? 'success' : 'error');
    if (res.success) onCancelled?.(res.data.rider);
    else Alert.alert('ยกเลิกคำขอไม่สำเร็จ', res.message);
  };

  return (
    <NoticeCard
      icon="moped"
      tone={pending ? 'warning' : 'danger'}
      title={pending ? 'คำขอเปลี่ยนรถ' : 'คำขอเปลี่ยนรถไม่ผ่าน'}
      message={
        pending
          ? 'ระหว่างรออนุมัติ ใช้รถคันเดิมรับงานต่อได้ตามปกติ'
          : `เหตุผล: ${request.reject_reason || 'ไม่ระบุ'} — ใช้รถคันเดิมรับงานต่อได้ และแก้ข้อมูลส่งคำขอใหม่ได้`
      }
      style={style}
    >
      <View style={styles.body}>
        <Pill label={request.status_text} tone={pending ? 'warning' : 'danger'} />
        {request.comparison
          .filter((row) => row.changed)
          .map((row) => (
            <View key={row.field} style={styles.row}>
              <Text style={[typography.caption, styles.name, { color: colors.textMuted }]}>{row.label}</Text>
              <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>
                {row.from ?? 'ไม่มี'} → <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{row.to ?? 'ไม่มี'}</Text>
              </Text>
            </View>
          ))}
        {missing && (
          <Text style={[typography.bodySm, { color: colors.danger }]}>
            ต้องแนบ{request.documents_missing_text}ของรถคันใหม่ แอดมินจึงอนุมัติได้
          </Text>
        )}
        {pending && (
          <View style={styles.actions}>
            {missing && !hideDocumentsButton && (
              <Button3D title="แนบเอกสาร" icon="camera" size="sm" onPress={() => router.push('/rider-documents' as never)} />
            )}
            {!!onCancelled && (
              <Button3D
                title="ยกเลิกคำขอ"
                size="sm"
                variant="ghost"
                loading={cancelling}
                onPress={() =>
                  Alert.alert('ยกเลิกคำขอเปลี่ยนรถ?', 'รูปเอกสารของรถคันใหม่ที่แนบไว้จะถูกลบ และใช้รถคันเดิมต่อ', [
                    { text: 'ไม่ยกเลิก', style: 'cancel' },
                    { text: 'ยกเลิกคำขอ', style: 'destructive', onPress: () => void cancel() },
                  ])
                }
              />
            )}
          </View>
        )}
      </View>
    </NoticeCard>
  );
};

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  body: {
    gap: spacing.sm,
    alignItems: 'flex-start',
  },
  row: {
    flexDirection: 'row',
    gap: spacing.sm,
  },
  name: {
    width: 96,
  },
  actions: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
  },
});
