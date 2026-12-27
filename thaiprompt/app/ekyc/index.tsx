/**
 * ยืนยันตัวตนด้วย AI — หน้าแนะนำ + ยินยอม PDPA (ตามแบบ Main.png)
 *
 * - อธิบาย 3 ขั้น (ถ่ายบัตร → ถ่ายใบหน้า → AI ตรวจ) + ความปลอดภัยของข้อมูล
 * - ต้องติ๊กยินยอมก่อนเสมอ (ข้อมูลชีวภาพ — PDPA) แล้วปุ่ม "เริ่มยืนยันตัวตน" จึงกดได้ → POST /ekyc/sessions
 * - ยืนยันแล้ว → บอกว่าเรียบร้อย · รอเจ้าหน้าที่ตรวจ / ยังตรวจคำขอก่อนหน้าอยู่ → พาไปหน้าผล · ลองครบโควตาวันนี้ → ปุ่มปิดพร้อมเหตุผล
 * - ?from=checkout|rider|seller|withdraw → ข้อความหัวหน้า + ปุ่มกลับไปทำต่อในหน้าผล
 * - เลือกเอกสาร (2026-11-10): รายการจาก server (status.documents) · เอกสารที่ AI ยังอ่านเองไม่ได้ บอกชัดว่าเจ้าหน้าที่ตรวจ
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Alert, Pressable, StyleSheet, View } from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { router, useLocalSearchParams } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, EmptyState, Icon, Screen, resultHaptic } from '@/components/ui';
import { IconTile } from '@/components/profile';
import { EkycShell, InfoNote, useEkycExit } from '@/components/ekyc/EkycKit';
import { useMountedRef } from '@/components/taladsod/hooks';
import { useSensitiveScreen } from '@/hooks/useSensitiveScreen';
import { useAuthStore } from '@/stores/authStore';
import { useEkycStore } from '@/stores/ekycStore';
import {
  DEFAULT_EKYC_DOCUMENTS,
  EKYC_APP_OUTDATED_MESSAGE,
  getEkycStatus,
  isSessionUsable,
  type EkycDocumentOption,
} from '@/services/api/ekycApi';
import { APP_UPDATE_ROUTE, isAppUpdateSupported } from '@/services/appUpdate';
import { IS_PLAY_BUILD, openPlayStoreListing } from '@/config/distribution';
import { goResultForCode } from '@/services/ekyc/flow';
import { isKycGateContext, KYC_GATE_COPY, type KycGateContext } from '@/services/ekyc/kycGate';
import { glowStyle, radii, spacing, typography, useTheme } from '@/theme';

const SUBTITLE: Record<KycGateContext, string> = {
  checkout: 'ทำครั้งเดียว แล้วกลับไปทำรายการต่อได้เลย',
  rider: 'ต้องทำก่อนเริ่มรับงานไรเดอร์',
  seller: 'ต้องทำก่อนส่งคำขอเปิดร้าน',
  withdraw: 'ต้องทำก่อนถอนเงิน',
  profile: 'ทำครั้งเดียว ใช้ได้ทุกบริการ',
};

const STEPS: { icon: 'identification-card' | 'scan-smiley' | 'cpu'; title: string; text: string; gold?: boolean }[] = [
  { icon: 'identification-card', title: '1. ถ่ายบัตรหรือเอกสาร', text: 'AI จับขอบบัตรและถ่ายให้เอง อ่านข้อมูลบนบัตรอัตโนมัติ' },
  { icon: 'scan-smiley', title: '2. ถ่ายใบหน้า', text: 'ทำตามคำสั่งสั้นๆ เช่น กระพริบตา หันหน้า เพื่อยืนยันว่าเป็นคนจริง' },
  { icon: 'cpu', title: '3. AI ตรวจและอนุมัติ', text: 'เทียบใบหน้ากับรูปในบัตร ส่วนใหญ่ผ่านทันทีภายในไม่กี่วินาที', gold: true },
];

export default function EkycIntroScreen() {
  useSensitiveScreen('ekyc-intro');
  const { colors, gradients, isDark } = useTheme();
  const params = useLocalSearchParams<{ from?: string }>();
  const mountedRef = useMountedRef();
  const exit = useEkycExit();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);

  const from: KycGateContext = isKycGateContext(params.from) ? params.from : 'profile';
  const status = useEkycStore((s) => s.status);
  const docType = useEkycStore((s) => s.docType);
  const [consent, setConsent] = useState(false);
  const [starting, setStarting] = useState(false);
  const [legacyOnly, setLegacyOnly] = useState(false);
  const [loadFailed, setLoadFailed] = useState(false);
  const startingRef = useRef(false);

  // จำว่ามาจากการกระทำไหน (หน้าผลใช้ทำปุ่มกลับไปทำต่อ) + เริ่มขั้นตอนใหม่ทุกครั้งที่เปิดหน้านี้
  useEffect(() => {
    const store = useEkycStore.getState();
    store.resetFlow();
    store.setFrom(from);
  }, [from]);

  const refresh = useCallback(async () => {
    const res = await getEkycStatus();
    if (!mountedRef.current) return;
    if (!res.success) {
      // server ยังไม่มีระบบ eKYC (404) → ใช้การส่งเอกสารแบบเดิมแทน (ไม่ขังผู้ใช้)
      if (res.status === 404) setLegacyOnly(true);
      else setLoadFailed(true);
      return;
    }
    setLoadFailed(false);
    useEkycStore.getState().setStatus(res.data);
    // รอเจ้าหน้าที่ตรวจอยู่ / ยังตรวจคำขอก่อนหน้า → ดูผลแทน (ถ่ายใหม่ได้จากหน้าผลถ้า server ให้ can_retake)
    if (res.data.processing || (res.data.kyc_status === 'pending' && !res.data.can_start)) {
      router.replace('/ekyc/result' as never);
    }
  }, [mountedRef]);

  useEffect(() => {
    if (isAuthenticated) refresh();
  }, [isAuthenticated, refresh]);

  const start = async () => {
    if (startingRef.current || !consent) return;
    startingRef.current = true;
    setStarting(true);
    const res = await useEkycStore.getState().startSession();
    startingRef.current = false;
    if (!mountedRef.current) return;
    setStarting(false);

    if (res.success) {
      if (!isSessionUsable(res.data)) {
        resultHaptic('error');
        // Android: ไปหน้าอัปเดตในแอปได้เลย (ดาวน์โหลดจากเซิร์ฟเวอร์ของเรา)
        Alert.alert(
          'อัปเดตแอปก่อนนะ',
          EKYC_APP_OUTDATED_MESSAGE,
          IS_PLAY_BUILD
            ? [
                { text: 'ไว้ก่อน', style: 'cancel' },
                { text: 'อัปเดตใน Play Store', onPress: () => openPlayStoreListing().catch(() => {}) },
              ]
            : isAppUpdateSupported()
            ? [
                { text: 'ไว้ก่อน', style: 'cancel' },
                { text: 'อัปเดตแอป', onPress: () => router.push(APP_UPDATE_ROUTE as never) },
              ]
            : undefined
        );
        return;
      }
      resultHaptic('success');
      router.push('/ekyc/capture' as never);
      return;
    }

    resultHaptic('error');
    if (res.code === 'EKYC_ALREADY_VERIFIED') {
      await useEkycStore.getState().loadStatus(true);
      return;
    }
    if (res.code === 'EKYC_TOO_MANY_ATTEMPTS') {
      useEkycStore.getState().loadStatus(true);
      Alert.alert('ลองครบแล้ววันนี้', res.message);
      return;
    }
    // รอเจ้าหน้าที่ตรวจ / ยังตรวจคำขอก่อนหน้าอยู่ → หน้าผล (ห้ามเริ่มรอบใหม่ทับ)
    if (res.code === 'EKYC_PENDING_REVIEW' || res.code === 'EKYC_PROCESSING') {
      goResultForCode(res.code);
      return;
    }
    Alert.alert('เริ่มยืนยันตัวตนไม่สำเร็จ', res.message);
  };

  if (!isAuthenticated) {
    return (
      <Screen title="ยืนยันตัวตน" scroll={false}>
        <EmptyState icon="user-circle" title="เข้าสู่ระบบก่อนนะ" actionLabel="เข้าสู่ระบบ" onAction={() => router.push('/login')} />
      </Screen>
    );
  }

  const verified = !!status?.verified;
  const blocked = !verified && !!status && !status.can_start && status.kyc_status !== 'pending';
  const documents = status?.documents ?? DEFAULT_EKYC_DOCUMENTS;

  /** ป้ายบอกว่าเอกสารนี้อนุมัติเองได้ไหม */
  const autoBadge = (doc: EkycDocumentOption): { text: string; color: string } =>
    doc.auto === true
      ? { text: 'AI อนุมัติได้ทันที', color: colors.success }
      : doc.auto === 'mrz'
        ? { text: 'AI อนุมัติได้ถ้ามีแถบ <<<', color: colors.info }
        : { text: 'เจ้าหน้าที่ตรวจให้', color: colors.textMuted };

  const hero = (
    <View style={styles.heroRow}>
      <LinearGradient
        colors={gradients.primary}
        start={{ x: 0, y: 0 }}
        end={{ x: 1, y: 1 }}
        style={[styles.heroIcon, glowStyle(colors.gold, 0.6)]}
      >
        <Icon name={verified ? 'seal-check' : 'shield-check'} size={30} color={colors.textOnGold} weight={verified ? 'fill' : 'regular'} />
      </LinearGradient>
      <View style={styles.flex}>
        <Text style={[typography.serifSm, { color: colors.onHeader }]}>
          {verified ? 'ยืนยันตัวตนเรียบร้อยแล้ว' : 'ยืนยันตัวตนด้วย AI'}
        </Text>
        <Text style={[typography.bodySm, { color: colors.onHeaderMuted }]}>
          ครั้งเดียว ใช้ได้ทั้งถอนเงิน รับงาน และเปิดร้าน
        </Text>
      </View>
    </View>
  );

  const bottom = legacyOnly ? (
    <Button3D
      title="ส่งเอกสารยืนยันตัวตน"
      icon="identification-card"
      size="lg"
      fullWidth
      onPress={() => router.replace('/kyc' as never)}
    />
  ) : verified ? (
    <Button3D title={KYC_GATE_COPY[from].returnLabel} icon="check-circle" size="lg" fullWidth onPress={exit} />
  ) : (
    <Button3D
      title={blocked ? 'วันนี้ลองครบแล้ว ลองใหม่พรุ่งนี้' : 'เริ่มยืนยันตัวตน · ประมาณ 1 นาที'}
      size="lg"
      fullWidth
      disabled={!consent || blocked}
      loading={starting}
      loadingText="กำลังเริ่ม…"
      onPress={start}
      accessibilityHint={consent ? undefined : 'ติ๊กยินยอมให้ใช้ข้อมูลก่อน'}
    />
  );

  return (
    <EkycShell title="ยืนยันตัวตน" subtitle={SUBTITLE[from]} hero={hero} step={verified ? 5 : 1} onBack={exit} bottom={bottom}>
      <Card3D padding={0} radius={22}>
        {STEPS.map((item, index) => (
          <View key={item.title} style={[styles.stepRow, index > 0 && { borderTopWidth: 1, borderTopColor: colors.divider }]}>
            <IconTile icon={item.icon} tone={item.gold ? 'gold' : 'navy'} />
            <View style={styles.flex}>
              <Text style={[typography.h3, { color: colors.textStrong }]}>{item.title}</Text>
              <Text style={[typography.bodySm, { color: colors.textMuted }]}>{item.text}</Text>
            </View>
          </View>
        ))}
      </Card3D>

      {!verified && !legacyOnly && documents.length > 1 && (
        <Card3D padding={0} radius={22}>
          <Text style={[typography.h3, styles.docTitle, { color: colors.textStrong }]}>ใช้เอกสารอะไรยืนยัน</Text>
          {documents.map((doc) => {
            const selected = doc.type === docType;
            const badge = autoBadge(doc);
            return (
              <Pressable
                key={doc.type}
                onPress={() => useEkycStore.getState().setDocType(doc.type)}
                accessibilityRole="radio"
                accessibilityState={{ checked: selected }}
                accessibilityLabel={`${doc.label} ${badge.text}`}
                style={({ pressed }) => [
                  styles.docRow,
                  { borderTopColor: colors.divider, opacity: pressed ? 0.75 : 1 },
                  selected && { backgroundColor: colors.goldSoft },
                ]}
              >
                <View
                  style={[
                    styles.radio,
                    { borderColor: selected ? colors.gold : colors.textFaint },
                  ]}
                >
                  {selected && <View style={[styles.radioDot, { backgroundColor: colors.gold }]} />}
                </View>
                <View style={styles.flex}>
                  <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{doc.label}</Text>
                  {!!doc.hint && <Text style={[typography.caption, { color: colors.textMuted }]}>{doc.hint}</Text>}
                  <Text style={[typography.micro, { color: badge.color }]}>{badge.text}</Text>
                </View>
              </Pressable>
            );
          })}
        </Card3D>
      )}

      <InfoNote icon="lock" title="ข้อมูลของคุณปลอดภัย">
        <View style={styles.noteBody}>
          <Text style={[typography.bodySm, { color: colors.text }]}>
            รูปบัตรและรูปใบหน้าเข้ารหัสเก็บบนเซิร์ฟเวอร์ไทยพร้อม ประมวลผลด้วย AI ของเราเอง ไม่ส่งให้บริษัทอื่น
            เจ้าหน้าที่ดูได้เฉพาะกรณีต้องตรวจสอบ และลบได้เมื่อลบบัญชี
          </Text>
          <Text style={[typography.bodySm, { color: colors.text }]}>
            รูปโปรไฟล์ของคุณยังเปลี่ยนเป็นรูปอะไรก็ได้ตามใจ รูปยืนยันตัวตนจะไม่ถูกแสดงให้คนอื่นเห็น
          </Text>
        </View>
      </InfoNote>

      {!verified && !legacyOnly && (
        <Pressable
          onPress={() => setConsent((v) => !v)}
          accessibilityRole="checkbox"
          accessibilityState={{ checked: consent }}
          accessibilityLabel="ยินยอมให้ไทยพร้อมเก็บและใช้ข้อมูลบนเอกสารยืนยันตัวตนและใบหน้าเพื่อยืนยันตัวตน"
          style={[
            styles.consent,
            {
              backgroundColor: isDark ? colors.goldSoft : colors.surface,
              borderColor: consent ? colors.gold : colors.border,
            },
          ]}
        >
          <View
            style={[
              styles.checkbox,
              consent
                ? { backgroundColor: colors.navyFill, borderColor: colors.navyFill }
                : { backgroundColor: colors.card, borderColor: colors.textFaint },
            ]}
          >
            {consent && <Icon name="check" size={18} color={colors.goldLight} weight="bold" />}
          </View>
          <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>
            ข้าพเจ้ายินยอมให้ไทยพร้อมเก็บและใช้ข้อมูลบนเอกสารยืนยันตัวตนที่เลือก (บัตรประชาชน ใบขับขี่ หรือหนังสือเดินทาง)
            และข้อมูลชีวภาพ (ใบหน้า) เพื่อยืนยันตัวตนและป้องกันการทุจริต{' '}
            <Text
              onPress={() => router.push('/privacy' as never)}
              accessibilityRole="link"
              style={[typography.bodySm, styles.link, { color: colors.goldDeep }]}
            >
              อ่านนโยบายความเป็นส่วนตัว
            </Text>
          </Text>
        </Pressable>
      )}

      {legacyOnly && (
        <View style={[styles.warn, { backgroundColor: colors.infoSoft }]}>
          <Icon name="info" size={18} color={colors.info} />
          <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>
            ระบบยืนยันตัวตนด้วย AI ยังไม่เปิดใช้ในตอนนี้ ส่งรูปบัตรและเซลฟี่ให้เจ้าหน้าที่ตรวจแทนได้เลย
          </Text>
        </View>
      )}

      {loadFailed && !status && (
        <View style={[styles.warn, { backgroundColor: colors.warningSoft }]}>
          <Icon name="warning-circle" size={18} color={colors.warning} />
          <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>
            โหลดสถานะยืนยันตัวตนไม่สำเร็จ
          </Text>
          <Button3D title="ลองใหม่" size="sm" variant="secondary" onPress={refresh} />
        </View>
      )}

      {blocked && (
        <View style={[styles.warn, { backgroundColor: colors.warningSoft }]}>
          <Icon name="clock" size={18} color={colors.warning} />
          <Text style={[typography.bodySm, styles.flex, { color: colors.text }]}>
            วันนี้ลองยืนยันตัวตนครบจำนวนครั้งแล้ว ลองใหม่ได้พรุ่งนี้ หรือติดต่อทีมงานที่หน้าช่วยเหลือ
          </Text>
        </View>
      )}
    </EkycShell>
  );
}

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  heroRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.lg,
  },
  heroIcon: {
    width: 64,
    height: 64,
    borderRadius: 20,
    alignItems: 'center',
    justifyContent: 'center',
  },
  stepRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    padding: spacing.lg,
  },
  noteBody: {
    gap: spacing.sm,
  },
  consent: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.md,
    borderRadius: radii.lg,
    borderWidth: 1.5,
    padding: spacing.lg,
  },
  checkbox: {
    width: 28,
    height: 28,
    borderRadius: 8,
    borderWidth: 2,
    alignItems: 'center',
    justifyContent: 'center',
  },
  link: {
    fontWeight: '700',
    textDecorationLine: 'underline',
  },
  docTitle: {
    paddingHorizontal: spacing.lg,
    paddingTop: spacing.lg,
    paddingBottom: spacing.sm,
  },
  docRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    paddingHorizontal: spacing.lg,
    paddingVertical: spacing.md,
    minHeight: 56,
    borderTopWidth: 1,
  },
  radio: {
    width: 24,
    height: 24,
    borderRadius: 12,
    borderWidth: 2,
    alignItems: 'center',
    justifyContent: 'center',
  },
  radioDot: {
    width: 12,
    height: 12,
    borderRadius: 6,
  },
  warn: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    borderRadius: radii.lg,
    padding: spacing.md,
  },
});
