/**
 * 📦 การ์ด "ส่งของด่วน" ในหน้าคำสั่งซื้อของผู้ซื้อ (2026-12-30)
 *   - ขั้นตอนตอนนี้จาก server (stage_text)
 *   - ของพร้อมแล้ว → เลือกน้ำหนัก + รถ แล้วเรียกคนส่งของ (ล็อกค่าเรียกจากกระเป๋า · ค่าวิ่งตกลงกับคนส่ง)
 *   - เรียกแล้ว → เปิดหน้างานเพื่อคุยและตกลงค่าวิ่ง
 *   - ไปรับที่ร้านเองได้ด้วยรหัส 6 หลัก (ซ่อนไว้จนกดดู)
 * จุดรับ ปลายทาง และรายการของมาจากคำสั่งซื้อ ผู้ซื้อไม่ต้องกรอกซ้ำ
 */

import React, { useEffect, useRef, useState } from 'react';
import { Alert, StyleSheet, View } from 'react-native';
import { router } from 'expo-router';
import QRCode from 'react-native-qrcode-svg';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, Chip, resultHaptic } from '@/components/ui';
import { Field } from '@/components/shop/FormSheet';
import { IconTile, NoticeBanner, ThumbImage } from '@/components/shop/ShopKit';
import { PickupPointBlock } from '@/components/shop/PickupPointBlock';
import { formatThaiDateTime } from '@/components/shop/helpers';
import { callOrderCourier, type ShopOrder } from '@/services/api/shopApi';
import { feeText, type ExpressChoice, type OrderExpress } from '@/utils/expressDelivery';
import { useTheme, LIGHT_THEME, spacing, typography } from '@/theme';

interface ExpressOrderCardProps {
  orderId: number;
  express: OrderExpress;
  /** ออเดอร์ล่าสุดหลังเรียกสำเร็จ */
  onCalled: (order: ShopOrder) => void;
  /** สถานะเปลี่ยนไปแล้ว (เช่น ร้านยกเลิก) → โหลดใหม่ */
  onStale: () => void;
  style?: object;
}

const Choices: React.FC<{ title: string; options: ExpressChoice[]; value: string | null; onChange: (key: string) => void }> = ({
  title,
  options,
  value,
  onChange,
}) => {
  const { colors } = useTheme();
  return (
    <View style={styles.gapTop}>
      <Text style={[typography.bodySm, { color: colors.textStrong }]}>{title}</Text>
      <View style={styles.chips}>
        {options.map((o) => (
          <Chip key={o.key} label={o.label} selected={value === o.key} onPress={() => onChange(o.key)} />
        ))}
      </View>
    </View>
  );
};

export const ExpressOrderCard: React.FC<ExpressOrderCardProps> = ({ orderId, express, onCalled, onStale, style }) => {
  const { colors } = useTheme();
  const [weight, setWeight] = useState<string | null>(express.form.weight);
  const [vehicle, setVehicle] = useState<string | null>(express.form.vehicle);
  const [note, setNote] = useState('');
  const [busy, setBusy] = useState(false);
  const [showCode, setShowCode] = useState(false);
  const busyRef = useRef(false);
  const mountedRef = useRef(true);
  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const fee = feeText(express.call_fee);
  const courier = express.booking?.courier ?? null;
  const hint =
    express.stage === 'preparing' || express.stage === 'ready_to_call'
      ? express.price_note
      : express.stage === 'searching'
        ? `ล็อกค่าเรียก ${fee} บาทไว้แล้ว ถ้าไม่มีคนรับ คืนเต็มจำนวน`
        : express.stage === 'delivered' && express.auto_confirm_at
          ? `มีปัญหาให้แจ้งก่อน ${formatThaiDateTime(express.auto_confirm_at)} หลังจากนั้นเงินจะเข้าร้าน`
          : null;

  const submit = async () => {
    if (busyRef.current || !weight || !vehicle) return;
    busyRef.current = true;
    setBusy(true);
    const res = await callOrderCourier(orderId, { weight, vehicle, ...(note.trim() ? { note: note.trim() } : {}) });
    busyRef.current = false;
    if (!mountedRef.current) return;
    setBusy(false);
    if (res.success) {
      resultHaptic('success');
      onCalled(res.data);
      Alert.alert('เรียกคนส่งของแล้ว', res.message || 'กำลังหาคนส่งมารับของ');
      return;
    }
    resultHaptic('error');
    if (res.code === 'INSUFFICIENT_BALANCE') {
      Alert.alert('ยอดเงินในกระเป๋าไม่พอ', res.message, [
        { text: 'ไว้ก่อน', style: 'cancel' },
        { text: 'เติมเงิน', onPress: () => router.push('/wallet-topup' as never) },
      ]);
      return;
    }
    Alert.alert('เรียกคนส่งของไม่สำเร็จ', res.message);
    // เน็ตหลุดกลางทาง = อาจเรียกสำเร็จแล้ว ดูสถานะจริงก่อนให้กดใหม่
    onStale();
  };

  const confirmCall = () =>
    Alert.alert(
      'เรียกคนส่งของ?',
      `ล็อกค่าเรียก ${fee} บาทจากกระเป๋าเงิน ไม่มีคนรับคืนเต็มจำนวน\nมีคนรับงานแล้วยกเลิก จะไม่คืนค่าเรียก\nค่าวิ่งตกลงกับคนส่งโดยตรง`,
      [
        { text: 'ยังก่อน', style: 'cancel' },
        { text: `เรียก ${fee} บาท`, onPress: submit },
      ]
    );

  return (
    <Card3D gradientBorder={express.can_call} padding={spacing.lg} radius={20} style={style}>
      <View style={styles.head}>
        {courier?.photo ? (
          <ThumbImage uri={courier.photo} size={44} radius={22} />
        ) : (
          <IconTile icon="moped" tone="gold" weight="fill" />
        )}
        <View style={styles.flex}>
          <Text style={[typography.caption, { color: colors.textMuted }]}>{express.name}</Text>
          <Text style={[typography.h3, { color: colors.textStrong }]}>{express.stage_text}</Text>
        </View>
      </View>
      {!!hint && <Text style={[typography.bodySm, styles.gapTopSm, { color: colors.textMuted }]}>{hint}</Text>}

      {express.nobody_found && (
        <NoticeBanner
          tone="info"
          icon="info"
          text="รอบที่แล้วยังไม่มีคนส่งรับงาน คืนค่าเรียกให้แล้ว เรียกใหม่หรือไปรับที่ร้านเองได้"
          style={styles.gapTop}
        />
      )}

      {express.can_call && (
        <>
          <View style={[styles.route, { backgroundColor: colors.inset, borderColor: colors.border }]}>
            <Text style={[typography.caption, { color: colors.textMuted }]}>รับของที่ {express.pickup?.store_name ?? 'ร้านค้า'}</Text>
            <Text style={[typography.caption, { color: colors.textMuted }]}>
              ส่งถึง {[express.destination.name, express.destination.address].filter(Boolean).join(' ')}
            </Text>
            {!!express.items_text && (
              <Text style={[typography.caption, { color: colors.textMuted }]}>ของที่ส่ง {express.items_text}</Text>
            )}
          </View>
          <Choices title="น้ำหนักรวมประมาณ" options={express.form.weights} value={weight} onChange={setWeight} />
          <Choices title="รถที่ใช้" options={express.form.vehicles} value={vehicle} onChange={setVehicle} />
          <Field
            label="บอกคนส่งเพิ่ม (ไม่บังคับ)"
            value={note}
            onChangeText={setNote}
            maxLength={300}
            placeholder="เช่น ของแตกง่าย โทรก่อนถึง"
            containerStyle={styles.gapTop}
          />
          <Button3D
            title={!weight ? 'เลือกน้ำหนักก่อน' : `เรียกคนส่งของ ${fee} บาท`}
            icon="moped"
            size="lg"
            fullWidth
            loading={busy}
            disabled={busy || !weight || !vehicle}
            onPress={confirmCall}
            style={styles.gapTop}
          />
        </>
      )}
      {!express.can_call && express.stage === 'ready_to_call' && !!express.call_blocked_reason && (
        <NoticeBanner tone="warning" icon="info" text={express.call_blocked_reason} style={styles.gapTop} />
      )}

      {!!express.booking && (
        <Button3D
          title={courier ? 'คุยและตกลงค่าวิ่งกับคนส่ง' : 'ดูงานเรียกคนส่ง'}
          icon="moped"
          size="md"
          fullWidth
          onPress={() => router.push(`/services/bookings/${express.booking!.id}` as never)}
          style={styles.gapTop}
        />
      )}

      {!!express.code && (
        <>
          <Button3D
            title={showCode ? 'ซ่อนรหัสรับของ' : 'จะไปรับที่ร้านเอง'}
            icon="storefront"
            variant="ghost"
            size="sm"
            onPress={() => setShowCode((v) => !v)}
            style={styles.gapTopSm}
          />
          {showCode && (
            <View style={styles.codeWrap}>
              {!!express.qr_payload && (
                <View
                  style={[styles.qrBox, { backgroundColor: LIGHT_THEME.colors.card }]}
                  accessible
                  accessibilityLabel="QR รับของ ให้ร้านสแกน"
                >
                  <QRCode
                    value={express.qr_payload}
                    size={180}
                    color={LIGHT_THEME.colors.navyFill}
                    backgroundColor={LIGHT_THEME.colors.card}
                  />
                </View>
              )}
              <Text
                selectable
                style={[styles.code, { color: colors.textStrong }]}
                accessibilityLabel={`รหัสรับของ ${express.code.split('').join(' ')}`}
              >
                {express.code.slice(0, 3)} {express.code.slice(3)}
              </Text>
              <NoticeBanner
                tone="warning"
                icon="lock-key"
                text="ยื่นรหัสนี้ให้ร้านตอนรับของ ห้ามบอกใครก่อนได้ของ คนส่งที่รับงานเห็นรหัสในหน้างานของเขาเอง"
                style={styles.gapTopSm}
              />
              <View style={styles.point}>
                <PickupPointBlock point={express.pickup} />
              </View>
            </View>
          )}
        </>
      )}
    </Card3D>
  );
};

const styles = StyleSheet.create({
  head: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  flex: { flex: 1 },
  gapTop: { marginTop: spacing.md },
  gapTopSm: { marginTop: spacing.sm },
  route: { marginTop: spacing.md, padding: spacing.md, borderRadius: 14, borderWidth: 1, gap: 4 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm, marginTop: spacing.sm },
  codeWrap: { alignItems: 'center', marginTop: spacing.md },
  qrBox: { padding: 12, borderRadius: 20 },
  code: { fontSize: 40, lineHeight: 48, fontWeight: '800', letterSpacing: 6, fontVariant: ['tabular-nums'], marginTop: spacing.sm },
  point: { marginTop: spacing.md, alignSelf: 'stretch' },
});

export default ExpressOrderCard;
