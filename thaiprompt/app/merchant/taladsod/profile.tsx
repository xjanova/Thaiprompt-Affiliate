/**
 * ตั้งค่าร้านตลาดไทยพร้อม — แทนหน้าเว็บ /taladsod/seller/profile
 *
 * - GET /seller/profile → เติมฟอร์ม (ชื่อร้าน แนะนำร้าน เบอร์ ที่อยู่ ตำบล/อำเภอ/จังหวัด หมุดร้าน)
 * - PUT /seller/profile ส่งทุกช่อง (ช่องไม่บังคับที่ลบออก = null) → เติมฟอร์มใหม่จากผลของ server
 * - เวลาเปิด-ปิดรายวัน (opening_hours): ปิดสวิตช์ = ไม่จำกัดเวลา (ส่ง null) · ส่งเฉพาะเมื่อแก้ · server เก่าไม่มีช่องนี้ = ซ่อน
 * - รูปร้าน: อัปโหลดทันที (≤5MB) ไม่ทับฟอร์มที่กำลังแก้ · ออกจากหน้า = ยกเลิกการอัปโหลด
 * - ลูกค้ายังมองไม่เห็นร้าน → ShopStatusCard (เหตุผลจาก server) · กลับมาหน้านี้ = เช็คสถานะใหม่
 * - ร้านเคลื่อนที่/ประจำที่ สลับที่หน้าร้านของฉัน (การ์ดเปิดร้าน) — หน้านี้แค่บอกสถานะ
 * - ดึงลงเพื่อรีเฟรช: เติมฟอร์มใหม่เฉพาะตอนยังไม่ได้แก้ (ไม่ทับสิ่งที่กำลังพิมพ์)
 * - ยังไม่บันทึกแล้วจะออก → ถามก่อนทิ้งการแก้ไข
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Alert, KeyboardAvoidingView, Platform, StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Image } from 'expo-image';
import { router, useFocusEffect, useNavigation } from 'expo-router';
import { usePreventRemove } from 'expo-router/react-navigation';
import { useAuthStore } from '@/stores/authStore';
import {
  FM_SHOP_IMAGE_MAX_BYTES,
  getFmSellerProfile,
  updateFmSellerProfile,
  uploadFmShopImage,
} from '@/services/api/taladsodSellerManageApi';
import { fmImageUrl, type FmSellerProfile } from '@/services/api/taladsodSellerApi';
import { defaultOpeningHours, normalizeOpeningHours, type StoreWeekHours } from '@/services/api/sellerStoreApi';
import { openingHoursError } from '@/utils/storeHours';
import { Button3D, Card3D, EmptyState, Icon, Pill, Screen, resultHaptic } from '@/components/ui';
import { StickyBar } from '@/components/shop';
import { IconTile, NoticeBanner, ShopStatusCard } from '@/components/merchant';
import {
  DAY_LABELS,
  FormCard,
  OpeningHoursEditor,
  choosePhotoSource,
  hoursForSave,
  pickImages,
  serializeHours,
} from '@/components/seller';
import {
  ShopInfoForm,
  serializeShopDraft,
  shopDraftFrom,
  shopErrorsFromServer,
  toShopBody,
  validateShopDraft,
  type ShopDraft,
  type ShopDraftErrors,
} from '@/components/merchant/ShopInfoForm';
import { SkeletonCard } from '@/components/merchant/SkeletonBlock';
import { useTheme, radii, spacing, typography } from '@/theme';

/** เวลาเปิด-ปิดที่กำลังแก้ (enabled = false → ไม่จำกัดเวลา) */
interface HoursDraft {
  enabled: boolean;
  hours: StoreWeekHours;
}

const hoursDraftFrom = (raw: unknown): HoursDraft => {
  const hours = normalizeOpeningHours(raw);
  return { enabled: hours !== null, hours: hours ?? defaultOpeningHours() };
};

type LoadState = { kind: 'loading' } | { kind: 'not_seller' } | { kind: 'error'; message: string } | { kind: 'ready' };

export default function TaladsodShopProfileScreen() {
  const { colors } = useTheme();
  const navigation = useNavigation();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);

  const [state, setState] = useState<LoadState>({ kind: 'loading' });
  const [profile, setProfile] = useState<FmSellerProfile | null>(null);
  const [refreshing, setRefreshing] = useState(false);
  const [draft, setDraft] = useState<ShopDraft | null>(null);
  const [baseline, setBaseline] = useState('');
  const [errors, setErrors] = useState<ShopDraftErrors>({});
  const [formError, setFormError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const [hours, setHours] = useState<HoursDraft>(() => hoursDraftFrom(null));
  const [hoursBaseline, setHoursBaseline] = useState('none');
  const [hoursError, setHoursError] = useState<string | null>(null);
  const [uploading, setUploading] = useState(false);

  const uploadBusyRef = useRef(false);
  const uploadAbortRef = useRef<AbortController | null>(null);
  const loadedRef = useRef(false);
  const mountedRef = useRef(true);
  const noticeTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
  const dirtyRef = useRef(false);
  const savingRef = useRef(false);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
      uploadAbortRef.current?.abort();
      if (noticeTimerRef.current) clearTimeout(noticeTimerRef.current);
    };
  }, []);

  const flash = useCallback((text: string) => {
    if (!mountedRef.current) return;
    if (noticeTimerRef.current) clearTimeout(noticeTimerRef.current);
    setNotice(text);
    noticeTimerRef.current = setTimeout(() => mountedRef.current && setNotice(null), 3500);
  }, []);

  const applyProfile = (p: FmSellerProfile) => {
    const d = shopDraftFrom(p);
    setProfile(p);
    setDraft(d);
    setBaseline(serializeShopDraft(d));
    const h = hoursDraftFrom(p.opening_hours);
    setHours(h);
    setHoursBaseline(serializeHours(h.enabled, h.hours));
    setHoursError(null);
    setErrors({});
    setFormError(null);
  };

  const load = useCallback(
    async (mode: 'initial' | 'refresh' | 'silent') => {
      if (!isAuthenticated) return;
      if (mode === 'refresh') setRefreshing(true);
      const res = await getFmSellerProfile();
      if (!mountedRef.current) return;
      setRefreshing(false);
      if (res.success) {
        // กำลังบันทึกอยู่ → ผลบันทึกจะเติมฟอร์มเอง ผลโหลดรอบนี้อาจเก่ากว่า
        if (savingRef.current) return;
        if (mode === 'initial' || !dirtyRef.current) applyProfile(res.data);
        else setProfile(res.data);
        loadedRef.current = true;
        setState({ kind: 'ready' });
      } else if (mode === 'silent') {
        return;
      } else if (res.code === 'NOT_SELLER') {
        setState({ kind: 'not_seller' });
      } else if (mode === 'refresh') {
        flash(res.message);
      } else {
        setState({ kind: 'error', message: res.message });
      }
    },
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [isAuthenticated]
  );

  // เปิดหน้า = โหลดเต็ม · กลับมาจากหน้าอื่น = เช็คสถานะเงียบๆ
  useFocusEffect(
    useCallback(() => {
      load(loadedRef.current ? 'silent' : 'initial');
    }, [load])
  );

  const hoursDirty = serializeHours(hours.enabled, hours.hours) !== hoursBaseline;
  const dirty = !!draft && (serializeShopDraft(draft) !== baseline || hoursDirty);
  dirtyRef.current = dirty;

  usePreventRemove(dirty, ({ data }) => {
    if (saving) {
      Alert.alert('กำลังบันทึก', 'รอสักครู่ ระบบกำลังบันทึกข้อมูลร้าน');
      return;
    }
    Alert.alert('ยังไม่ได้บันทึก', 'มีการแก้ไขที่ยังไม่บันทึก ออกจากหน้านี้แล้วการแก้ไขจะหายไป', [
      { text: 'อยู่ต่อ', style: 'cancel' },
      { text: 'ทิ้งการแก้ไข', style: 'destructive', onPress: () => navigation.dispatch(data.action) },
    ]);
  });

  const save = async () => {
    if (!draft || saving || !dirty) return;
    const found = validateShopDraft(draft);
    const badHours = hoursDirty && hours.enabled ? openingHoursError(hours.hours, DAY_LABELS) : null;
    setErrors(found);
    setHoursError(badHours);
    if (Object.keys(found).length > 0 || badHours) {
      resultHaptic('warning');
      setFormError('ตรวจช่องที่มีข้อความสีแดงก่อนนะ');
      return;
    }
    setFormError(null);
    setSaving(true);
    savingRef.current = true;
    const res = await updateFmSellerProfile({
      ...toShopBody(draft),
      ...(hoursDirty ? { opening_hours: hoursForSave(hours.enabled, hours.hours) } : {}),
    });
    savingRef.current = false;
    if (!mountedRef.current) return;
    setSaving(false);
    if (res.success) {
      resultHaptic('success');
      applyProfile(res.data);
      flash(res.message || 'บันทึกข้อมูลร้านเรียบร้อยแล้ว');
      return;
    }
    resultHaptic('error');
    if (res.code === 'NOT_SELLER') {
      setState({ kind: 'not_seller' });
      return;
    }
    const serverErrors = shopErrorsFromServer(res.errors);
    if (Object.keys(serverErrors).length > 0) setErrors(serverErrors);
    const hoursKey = Object.keys(res.errors ?? {}).find((key) => key.startsWith('opening_hours'));
    if (hoursKey) setHoursError(res.errors?.[hoursKey]?.[0] ?? null);
    setFormError(res.message);
  };

  const changeHours = (next: HoursDraft) => {
    setHours(next);
    setHoursError(null);
    setFormError(null);
  };

  /** เปลี่ยนรูปร้าน — อัปโหลดทันที ไม่แตะฟอร์มที่กำลังแก้ */
  const changeImage = async () => {
    if (uploadBusyRef.current || saving) return;
    uploadBusyRef.current = true;
    try {
      const source = await choosePhotoSource(profile?.shop_image ? 'เปลี่ยนรูปร้าน' : 'เพิ่มรูปร้าน');
      if (!source || !mountedRef.current) return;
      const picked = await pickImages({ source, max: 1, maxBytes: FM_SHOP_IMAGE_MAX_BYTES, aspect: [1, 1] });
      if (!picked?.uris[0] || !mountedRef.current) return;

      const controller = new AbortController();
      uploadAbortRef.current = controller;
      setUploading(true);
      const res = await uploadFmShopImage(picked.uris[0], controller.signal);
      uploadAbortRef.current = null;
      if (!mountedRef.current || controller.signal.aborted) return;
      setUploading(false);
      if (res.success) {
        resultHaptic('success');
        setProfile((prev) => (prev ? { ...prev, shop_image: res.data.shop_image } : res.data));
        flash(res.message || 'เปลี่ยนรูปร้านแล้ว');
      } else {
        resultHaptic('error');
        Alert.alert('อัปโหลดไม่สำเร็จ', res.message);
      }
    } finally {
      uploadBusyRef.current = false;
    }
  };

  // =====================================================
  // แสดงผล
  // =====================================================

  if (!isAuthenticated) {
    return (
      <Screen title="ตั้งค่าร้าน" scroll={false}>
        <EmptyState art="store" title="เข้าสู่ระบบก่อนนะ" actionLabel="เข้าสู่ระบบ" onAction={() => router.push('/login')} />
      </Screen>
    );
  }

  const renderBody = () => {
    switch (state.kind) {
      case 'loading':
        return (
          <View style={styles.skeleton}>
            <SkeletonCard lines={2} withTile />
            <SkeletonCard lines={4} withTile />
            <SkeletonCard lines={4} withTile />
          </View>
        );
      case 'not_seller':
        return (
          <EmptyState
            art="cart"
            title="ยังไม่มีร้านในตลาดไทยพร้อม"
            message="สมัครเปิดร้านก่อน แล้วค่อยตั้งค่าร้านได้"
            actionLabel="สมัครเปิดร้าน"
            onAction={() => router.replace('/merchant/taladsod/register' as never)}
          />
        );
      case 'error':
        return <EmptyState compact variant="error" message={state.message} onAction={() => load('initial')} />;
      case 'ready':
        if (!draft || !profile) return null;
        return (
          <>
            {!!notice && <NoticeBanner tone="success" text={notice} style={styles.block} />}
            <ShopStatusCard shop={profile} style={styles.block} />

            {/* ---------- รูปร้าน ---------- */}
            <Card3D padding={spacing.lg} shadow="sm" style={styles.block}>
              <View style={styles.statusRow}>
                <View style={[styles.photo, { backgroundColor: colors.inset, borderColor: colors.border }]}>
                  {fmImageUrl(profile.shop_image) ? (
                    <Image source={{ uri: fmImageUrl(profile.shop_image) as string }} style={styles.photoImage} contentFit="cover" transition={120} />
                  ) : (
                    <Icon name="storefront" size={32} color={colors.textFaint} />
                  )}
                </View>
                <View style={styles.flex}>
                  <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>รูปร้าน</Text>
                  <Text style={[typography.caption, { color: colors.textMuted }]}>
                    ลูกค้าเห็นรูปนี้ในหน้าตลาดไทยพร้อมและหน้าร้าน ไฟล์ไม่เกิน 5MB
                  </Text>
                  <Button3D
                    title={profile.shop_image ? 'เปลี่ยนรูป' : 'เพิ่มรูป'}
                    icon="camera"
                    size="sm"
                    variant="secondary"
                    loading={uploading}
                    loadingText="กำลังอัปโหลด…"
                    disabled={saving}
                    onPress={changeImage}
                    style={styles.photoButton}
                  />
                </View>
              </View>
            </Card3D>

            {/* ---------- สถานะร้าน ---------- */}
            <Card3D padding={spacing.lg} shadow="sm">
              <View style={styles.statusRow}>
                <IconTile icon={profile.is_mobile ? 'shopping-cart-simple' : 'storefront'} tone="gold" />
                <View style={styles.flex}>
                  <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>
                    {profile.is_mobile ? 'ร้านเคลื่อนที่ (รถเข็น/ตลาดนัด)' : 'ร้านประจำที่'}
                  </Text>
                  <Text style={[typography.caption, { color: colors.textMuted }]}>
                    {profile.is_mobile
                      ? 'ลูกค้าไม่เห็นหมุดด้านล่าง เห็นเฉพาะตำแหน่งตอนเปิดร้าน'
                      : 'ลูกค้าเห็นหมุดร้านด้านล่าง ใช้คำนวณระยะทางและค่าส่ง'}
                  </Text>
                </View>
              </View>
              <View style={styles.pills}>
                {profile.is_verified ? (
                  <Pill label="ร้านยืนยันแล้ว" tone="success" icon="seal-check" />
                ) : (
                  // kyc_required = true เฉพาะ server รุ่นเก่า (ร้านตลาดไทยพร้อมไม่ต้องยืนยันตัวตนแล้ว)
                  <Pill label={profile.kyc_required ? 'รอยืนยันตัวตน' : 'รอทีมงานยืนยัน'} tone="warning" icon="hourglass" />
                )}
                {!!profile.status_label && <Pill label={profile.status_label} tone="neutral" />}
              </View>
              <Text style={[typography.caption, styles.note, { color: colors.textFaint }]}>
                สลับร้านเคลื่อนที่/ประจำที่ ได้ที่การ์ดเปิดร้านในหน้าร้านของฉัน
              </Text>
            </Card3D>

            {/* ---------- เวลาเปิด-ปิดรายวัน (server เก่าไม่ส่งช่องนี้ = ซ่อน) ---------- */}
            {profile.opening_hours !== undefined && (
              <FormCard icon="clock" title="เวลาเปิด-ปิดร้าน" subtitle="นอกเวลานี้ลูกค้าสั่งไม่ได้ แม้เปิดร้านไว้" style={styles.section}>
                <OpeningHoursEditor
                  enabled={hours.enabled}
                  onEnabledChange={(enabled) => changeHours({ ...hours, enabled })}
                  hours={hours.hours}
                  onHoursChange={(next) => changeHours({ ...hours, hours: next })}
                  error={hoursError}
                  enabledText="รับออเดอร์เฉพาะช่วงเวลาที่ตั้งไว้ และต้องกดเปิดร้านด้วย"
                  disabledText="ไม่จำกัดเวลา = รับออเดอร์ทุกเวลาที่เปิดร้านอยู่"
                  disabled={saving}
                />
              </FormCard>
            )}

            {/* ---------- ค่าตอบแทนไรเดอร์ (ไรเดอร์รอบ 2) — หน้าแยก บันทึกแยกจากฟอร์มนี้ ---------- */}
            <Card3D
              padding={spacing.lg}
              shadow="sm"
              style={styles.section}
              onPress={() =>
                router.push(
                  `/merchant/rider-pay?kind=fresh${profile.shop_name ? `&name=${encodeURIComponent(profile.shop_name)}` : ''}` as never
                )
              }
              accessibilityLabel="ค่าตอบแทนไรเดอร์ ตั้งโบนัสไรเดอร์และส่งฟรี"
            >
              <View style={styles.statusRow}>
                <IconTile icon="moped" tone="gold" />
                <View style={styles.flex}>
                  <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>ค่าตอบแทนไรเดอร์</Text>
                  <Text style={[typography.caption, { color: colors.textMuted }]}>
                    เติมโบนัสให้ไรเดอร์รับงานไวขึ้น หรือเปิดส่งฟรี · มีผู้ช่วย AI แนะนำ
                  </Text>
                </View>
                <Icon name="caret-right" size={18} color={colors.textFaint} />
              </View>
            </Card3D>

            <View style={styles.section}>
              <ShopInfoForm
                value={draft}
                onChange={(next) => {
                  setDraft(next);
                  setFormError(null);
                }}
                errors={errors}
                onClearError={(key) => setErrors((prev) => ({ ...prev, [key]: undefined }))}
                disabled={saving}
              />
            </View>
          </>
        );
      default:
        return null;
    }
  };

  const ready = state.kind === 'ready' && !!draft;

  return (
    <KeyboardAvoidingView style={styles.flex} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <Screen
        title="ตั้งค่าร้าน"
        subtitle="รูปร้าน เวลาเปิด-ปิด เบอร์โทร ที่อยู่ และหมุดร้าน"
        right={dirty ? <Pill label="ยังไม่บันทึก" tone="warning" /> : undefined}
        refreshing={refreshing}
        onRefresh={saving ? undefined : () => load('refresh')}
        contentStyle={ready ? styles.withBar : undefined}
      >
        {renderBody()}
      </Screen>

      {ready && (
        <StickyBar style={styles.bar}>
          {!!formError && <NoticeBanner tone="danger" text={formError} />}
          <Button3D
            title={dirty ? 'บันทึกข้อมูลร้าน' : 'ข้อมูลร้านบันทึกแล้ว'}
            icon={dirty ? 'check-circle' : 'seal-check'}
            variant={dirty ? 'primary' : 'secondary'}
            size="lg"
            fullWidth
            disabled={!dirty}
            loading={saving}
            loadingText="กำลังบันทึก…"
            onPress={save}
          />
        </StickyBar>
      )}
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  withBar: {
    paddingBottom: 150,
  },
  skeleton: {
    gap: spacing.lg,
  },
  block: {
    marginBottom: spacing.md,
  },
  section: {
    marginTop: spacing.lg,
  },
  statusRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  pills: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.xs,
    marginTop: spacing.md,
  },
  note: {
    marginTop: spacing.sm,
  },
  photo: {
    width: 88,
    height: 88,
    borderRadius: radii.lg,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
    overflow: 'hidden',
  },
  photoImage: {
    width: '100%',
    height: '100%',
  },
  photoButton: {
    marginTop: spacing.sm,
    alignSelf: 'flex-start',
  },
  bar: {
    gap: spacing.xs,
  },
});
