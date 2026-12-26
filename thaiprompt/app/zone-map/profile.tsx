/**
 * 🧭 ข้อมูลผู้จัดการเขต + ปักหมุดออฟฟิศ (ในแอป) — เฉพาะผู้จัดการเขตที่บริษัทกำหนด
 *
 * - ชื่อที่แสดงบนแผนที่ · สีประจำตัว (จากชุดสีของ server) · รูป (ถ่าย/เลือกจากคลัง)
 * - ออฟฟิศ: แตะแผนที่/ลากหมุด หรือใช้ตำแหน่งปัจจุบัน + ชื่อ ที่อยู่ เวลาทำการ · เอาหมุดออกต้องยืนยัน
 * - เปิดซ้ำ = เติมค่าเดิมให้ แก้แล้วบันทึกทับ
 * - ต้องอยู่ในประเทศไทย (เช็คก่อนส่ง และ server เช็คอีกชั้น)
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Alert, Image, Linking, Pressable, StyleSheet, View } from 'react-native';
import { router } from 'expo-router';
import * as ImagePicker from 'expo-image-picker';
import * as Location from 'expo-location';
import { Text, TextInput } from '@/components/ui/Text';
import { Button3D, Card3D, EmptyState, Icon, LiveMap, Screen } from '@/components/ui';
import { resultHaptic, selectionHaptic } from '@/components/ui/haptics';
import { SkeletonCard } from '@/components/merchant/SkeletonBlock';
import { getCurrentCoords, RECENT_FIX_MAX_AGE_MS } from '@/services/location';
import {
  getZoneMap,
  removeZoneOffice,
  saveZoneOffice,
  saveZoneProfile,
  type ZoneManager,
  type ZoneMapData,
} from '@/services/api/zoneMapApi';
import { inThailand } from '@/utils/zoneMapGeo';
import { radii, spacing, typography, useTheme } from '@/theme';

type State = { kind: 'loading' } | { kind: 'ready'; data: ZoneMapData } | { kind: 'error'; message: string };

export default function ZoneManagerProfileScreen() {
  const { colors } = useTheme();
  const [state, setState] = useState<State>({ kind: 'loading' });
  const [mine, setMine] = useState<ZoneManager | null>(null);

  // ฟอร์มโปรไฟล์
  const [name, setName] = useState('');
  const [color, setColor] = useState<string | null>(null);
  const [photoUri, setPhotoUri] = useState<string | null>(null);
  const [savingProfile, setSavingProfile] = useState(false);

  // ฟอร์มออฟฟิศ
  const [pin, setPin] = useState<{ latitude: number; longitude: number } | null>(null);
  const [officeName, setOfficeName] = useState('');
  const [officeAddress, setOfficeAddress] = useState('');
  const [officeHours, setOfficeHours] = useState('');
  const [savingOffice, setSavingOffice] = useState(false);
  const [locating, setLocating] = useState(false);

  const busyRef = useRef(false);
  const mountedRef = useRef(true);
  useEffect(
    () => () => {
      mountedRef.current = false;
    },
    []
  );

  const fillFrom = useCallback((data: ZoneMapData) => {
    const row = data.managers.find((m) => m.id === data.me.id) || null;
    setMine(row);
    setName(row?.name || data.me.suggestedName || '');
    setColor(row?.color || data.palette[0] || null);
    if (row?.office) {
      setPin({ latitude: row.office.lat, longitude: row.office.lng });
      setOfficeName(row.office.name || '');
      setOfficeAddress(row.office.address || '');
      setOfficeHours(row.office.hours || '');
    }
  }, []);

  const load = useCallback(async () => {
    setState({ kind: 'loading' });
    const res = await getZoneMap();
    if (!mountedRef.current) return;
    if (!res.success) return setState({ kind: 'error', message: res.message });
    setState({ kind: 'ready', data: res.data });
    fillFrom(res.data);
  }, [fillFrom]);

  useEffect(() => {
    load();
  }, [load]);

  // ---------------- รูป ----------------
  const pickFrom = async (source: 'camera' | 'library') => {
    try {
      if (source === 'camera') {
        const perm = await ImagePicker.requestCameraPermissionsAsync();
        if (perm.status !== 'granted') {
          if (perm.canAskAgain === false) {
            Alert.alert('เปิดสิทธิ์กล้องก่อนนะ', 'ไปที่การตั้งค่าเครื่อง แล้วอนุญาตให้ใช้กล้อง', [
              { text: 'ไว้ก่อน', style: 'cancel' },
              { text: 'เปิดการตั้งค่า', onPress: () => Linking.openSettings().catch(() => {}) },
            ]);
          }
          return;
        }
      }
      const opts: ImagePicker.ImagePickerOptions = { mediaTypes: ['images'], allowsEditing: true, aspect: [1, 1], quality: 0.7 };
      const result = source === 'camera' ? await ImagePicker.launchCameraAsync(opts) : await ImagePicker.launchImageLibraryAsync(opts);
      const asset = result.canceled ? null : result.assets?.[0];
      if (!asset?.uri) return;
      if (asset.fileSize && asset.fileSize > 5 * 1024 * 1024) {
        Alert.alert('รูปใหญ่เกินไป', 'รูปต้องมีขนาดไม่เกิน 5 MB');
        return;
      }
      if (mountedRef.current) setPhotoUri(asset.uri);
    } catch {
      Alert.alert('เปิดรูปไม่ได้', 'ลองใหม่อีกครั้งนะ');
    }
  };

  const changePhoto = () =>
    Alert.alert('รูปผู้จัดการเขต', undefined, [
      { text: 'ถ่ายรูป', onPress: () => pickFrom('camera') },
      { text: 'เลือกจากคลังรูป', onPress: () => pickFrom('library') },
      { text: 'ยกเลิก', style: 'cancel' },
    ]);

  // ---------------- บันทึกโปรไฟล์ ----------------
  const saveProfile = async () => {
    const clean = name.trim();
    if (!clean) return Alert.alert('กรอกชื่อก่อนนะ', 'กรุณากรอกชื่อที่จะแสดงบนแผนที่');
    if (busyRef.current) return;
    busyRef.current = true;
    setSavingProfile(true);
    try {
      const res = await saveZoneProfile({ displayName: clean, color, photoUri });
      if (!mountedRef.current) return;
      resultHaptic(res.success ? 'success' : 'error');
      if (!res.success) return Alert.alert('บันทึกไม่สำเร็จ', res.message);
      setPhotoUri(null);
      if (res.data) setMine((cur) => ({ ...(res.data as ZoneManager), office: res.data?.office ?? cur?.office ?? null }));
      setState((cur) => (cur.kind === 'ready' ? { kind: 'ready', data: { ...cur.data, me: { ...cur.data.me, hasProfile: true } } } : cur));
      Alert.alert('บันทึกแล้ว', res.message);
    } finally {
      busyRef.current = false;
      if (mountedRef.current) setSavingProfile(false);
    }
  };

  // ---------------- ออฟฟิศ ----------------
  const useMyLocation = async () => {
    if (locating) return;
    setLocating(true);
    try {
      const perm = await Location.requestForegroundPermissionsAsync();
      if (perm.status !== 'granted') {
        Alert.alert('ยังไม่ได้อนุญาตตำแหน่ง', 'แตะบนแผนที่เพื่อปักหมุดเองได้เลย หรือเปิดสิทธิ์ตำแหน่งในการตั้งค่าเครื่อง');
        return;
      }
      const c = await getCurrentCoords({ accuracy: 'high', timeoutMs: 10_000, maxAgeMs: RECENT_FIX_MAX_AGE_MS });
      if (!mountedRef.current) return;
      if (!c) return Alert.alert('ยังหาตำแหน่งไม่เจอ', 'ลองออกไปที่โล่งอีกครั้ง หรือแตะบนแผนที่เพื่อปักหมุดเอง');
      if (!inThailand(c.latitude, c.longitude)) return Alert.alert('อยู่นอกประเทศไทย', 'ตำแหน่งออฟฟิศต้องอยู่ในประเทศไทย');
      selectionHaptic();
      setPin({ latitude: c.latitude, longitude: c.longitude });
    } finally {
      if (mountedRef.current) setLocating(false);
    }
  };

  const onPick = useCallback((c: { latitude: number; longitude: number }) => {
    if (!inThailand(c.latitude, c.longitude)) {
      Alert.alert('อยู่นอกประเทศไทย', 'ตำแหน่งออฟฟิศต้องอยู่ในประเทศไทย');
      return;
    }
    setPin(c);
  }, []);

  const saveOffice = async () => {
    if (!pin) return Alert.alert('ยังไม่ได้ปักหมุด', 'แตะบนแผนที่ หรือกด "ใช้ตำแหน่งปัจจุบัน" ก่อนนะ');
    if (!inThailand(pin.latitude, pin.longitude)) return Alert.alert('อยู่นอกประเทศไทย', 'ตำแหน่งออฟฟิศต้องอยู่ในประเทศไทย');
    if (busyRef.current) return;
    busyRef.current = true;
    setSavingOffice(true);
    try {
      const res = await saveZoneOffice({ lat: pin.latitude, lng: pin.longitude, name: officeName, address: officeAddress, hours: officeHours });
      if (!mountedRef.current) return;
      resultHaptic(res.success ? 'success' : 'error');
      if (!res.success) return Alert.alert('บันทึกไม่สำเร็จ', res.message);
      if (res.data) setMine(res.data);
      Alert.alert('บันทึกแล้ว', res.message);
    } finally {
      busyRef.current = false;
      if (mountedRef.current) setSavingOffice(false);
    }
  };

  const removeOffice = () =>
    Alert.alert('เอาหมุดออฟฟิศออก', 'ออฟฟิศจะหายจากแผนที่ทันที ปักใหม่ได้ภายหลัง', [
      { text: 'ไว้ก่อน', style: 'cancel' },
      {
        text: 'เอาออก',
        style: 'destructive',
        onPress: async () => {
          if (busyRef.current) return;
          busyRef.current = true;
          setSavingOffice(true);
          try {
            const res = await removeZoneOffice();
            if (!mountedRef.current) return;
            resultHaptic(res.success ? 'success' : 'error');
            if (!res.success) return Alert.alert('ทำไม่สำเร็จ', res.message);
            setPin(null);
            setOfficeName('');
            setOfficeAddress('');
            setOfficeHours('');
            setMine((cur) => (cur ? { ...cur, office: null } : cur));
          } finally {
            busyRef.current = false;
            if (mountedRef.current) setSavingOffice(false);
          }
        },
      },
    ]);

  // ---------------- แสดงผล ----------------
  if (state.kind === 'loading') {
    return (
      <Screen title="ข้อมูลผู้จัดการเขต">
        <SkeletonCard />
        <SkeletonCard />
      </Screen>
    );
  }
  if (state.kind === 'error') {
    return (
      <Screen title="ข้อมูลผู้จัดการเขต">
        <EmptyState variant="error" message={state.message} actionLabel="ลองใหม่" onAction={load} />
      </Screen>
    );
  }
  const { data } = state;
  if (!data.me.keyman) {
    return (
      <Screen title="ข้อมูลผู้จัดการเขต">
        <EmptyState
          icon="lock"
          title="เฉพาะผู้จัดการเขต"
          message="เฉพาะผู้ที่บริษัทกำหนดเป็นผู้จัดการเขตเท่านั้นที่ลงชื่อและปักหมุดออฟฟิศได้ — แชทติดต่อผู้จัดการเขตจากแผนที่ได้เลย"
          actionLabel="กลับไปที่แผนที่"
          onAction={() => (router.canGoBack() ? router.back() : router.replace('/zone-map'))}
        />
      </Screen>
    );
  }

  const hasProfile = data.me.hasProfile || !!mine;
  const previewUri = photoUri || mine?.photo || data.me.suggestedPhoto || null;

  return (
    <Screen title="ข้อมูลผู้จัดการเขต">
      {/* โปรไฟล์ */}
      <Card3D>
        <Text style={[typography.h3, { color: colors.textStrong }]}>{hasProfile ? 'ชื่อ รูป และสีบนแผนที่' : 'ลงชื่อผู้จัดการเขต'}</Text>
        <Text style={[typography.caption, styles.help, { color: colors.textMuted }]}>
          คนที่เปิดแผนที่จะเห็นชื่อ รูป และสีนี้บนพื้นที่ที่คุณดูแล
        </Text>

        <View style={styles.photoRow}>
          <Pressable onPress={changePhoto} accessibilityRole="button" accessibilityLabel="เปลี่ยนรูปผู้จัดการเขต">
            <View style={[styles.photoRing, { borderColor: color || colors.gold }]}>
              {previewUri ? (
                <Image source={{ uri: previewUri }} style={styles.photo} />
              ) : (
                <View style={[styles.photo, styles.photoEmpty, { backgroundColor: colors.inset }]}>
                  <Icon name="camera" size={26} color={colors.textMuted} />
                </View>
              )}
            </View>
          </Pressable>
          <View style={{ flex: 1 }}>
            <Text style={[typography.caption, { color: colors.textMuted }]}>ชื่อที่แสดง</Text>
            <TextInput
              value={name}
              onChangeText={setName}
              maxLength={80}
              placeholder="เช่น ทีมขอนแก่น"
              placeholderTextColor={colors.textFaint}
              style={[styles.input, typography.body, { color: colors.text, backgroundColor: colors.inset, borderColor: colors.border }]}
              accessibilityLabel="ชื่อที่แสดงบนแผนที่"
            />
          </View>
        </View>

        {data.palette.length ? (
          <>
            <Text style={[typography.caption, styles.label, { color: colors.textMuted }]}>สีประจำตัว</Text>
            <View style={styles.palette}>
              {data.palette.map((c) => {
                const on = c.toLowerCase() === (color || '').toLowerCase();
                return (
                  <Pressable
                    key={c}
                    onPress={() => {
                      selectionHaptic();
                      setColor(c);
                    }}
                    style={[styles.swatch, { backgroundColor: c, borderColor: on ? colors.textStrong : 'transparent' }]}
                    accessibilityRole="radio"
                    accessibilityState={{ selected: on }}
                    accessibilityLabel={`สี ${c}`}
                  >
                    {on ? <Icon name="check" size={16} color="#ffffff" weight="bold" /> : null}
                  </Pressable>
                );
              })}
            </View>
          </>
        ) : null}

        <Button3D
          title={hasProfile ? 'บันทึกข้อมูล' : 'ลงชื่อผู้จัดการเขต'}
          fullWidth
          loading={savingProfile}
          disabled={savingProfile || savingOffice}
          onPress={saveProfile}
          style={styles.mainBtn}
        />
      </Card3D>

      {/* ออฟฟิศ */}
      <Card3D style={styles.block}>
        <Text style={[typography.h3, { color: colors.textStrong }]}>ออฟฟิศของคุณ</Text>
        {!hasProfile ? (
          <Text style={[typography.body, styles.help, { color: colors.textMuted }]}>ลงชื่อผู้จัดการเขตด้านบนก่อน แล้วค่อยปักหมุดออฟฟิศ</Text>
        ) : (
          <>
            <Text style={[typography.caption, styles.help, { color: colors.textMuted }]}>แตะบนแผนที่หรือลากหมุดไปที่ออฟฟิศ</Text>
            <LiveMap
              markers={pin ? [{ id: 'office', kind: 'pin', latitude: pin.latitude, longitude: pin.longitude, label: officeName.trim() || 'ออฟฟิศ' }] : []}
              height={220}
              onPick={onPick}
              draggableId="office"
              openTargetId={pin ? 'office' : null}
              accessibilityLabel="แผนที่ปักหมุดออฟฟิศ"
              style={styles.map}
            />
            <Button3D
              title="ใช้ตำแหน่งปัจจุบัน"
              size="sm"
              variant="secondary"
              loading={locating}
              disabled={locating}
              icon={<Icon name="crosshair" size={16} color={colors.text} />}
              onPress={useMyLocation}
              style={styles.locBtn}
            />

            <Text style={[typography.caption, styles.label, { color: colors.textMuted }]}>ชื่อออฟฟิศ</Text>
            <TextInput
              value={officeName}
              onChangeText={setOfficeName}
              maxLength={120}
              placeholder="เช่น ออฟฟิศสาขาขอนแก่น"
              placeholderTextColor={colors.textFaint}
              style={[styles.input, typography.body, { color: colors.text, backgroundColor: colors.inset, borderColor: colors.border }]}
            />
            <Text style={[typography.caption, styles.label, { color: colors.textMuted }]}>ที่อยู่</Text>
            <TextInput
              value={officeAddress}
              onChangeText={setOfficeAddress}
              maxLength={255}
              multiline
              placeholder="บ้านเลขที่ ถนน ตำบล"
              placeholderTextColor={colors.textFaint}
              style={[styles.input, styles.multi, typography.body, { color: colors.text, backgroundColor: colors.inset, borderColor: colors.border }]}
            />
            <Text style={[typography.caption, styles.label, { color: colors.textMuted }]}>เวลาทำการ</Text>
            <TextInput
              value={officeHours}
              onChangeText={setOfficeHours}
              maxLength={120}
              placeholder="เช่น จันทร์–ศุกร์ 9:00–18:00"
              placeholderTextColor={colors.textFaint}
              style={[styles.input, typography.body, { color: colors.text, backgroundColor: colors.inset, borderColor: colors.border }]}
            />

            <Button3D
              title={mine?.office ? 'บันทึกออฟฟิศ' : 'ปักหมุดออฟฟิศ'}
              fullWidth
              loading={savingOffice}
              disabled={savingOffice || savingProfile || !pin}
              onPress={saveOffice}
              style={styles.mainBtn}
            />
            {mine?.office ? (
              <Button3D title="เอาหมุดออฟฟิศออก" fullWidth variant="ghost" disabled={savingOffice} onPress={removeOffice} style={styles.removeBtn} />
            ) : null}
          </>
        )}
      </Card3D>
      <View style={{ height: spacing.xxl }} />
    </Screen>
  );
}

const styles = StyleSheet.create({
  help: { marginTop: spacing.xs },
  photoRow: { flexDirection: 'row', alignItems: 'center', gap: spacing.lg, marginTop: spacing.lg },
  photoRing: { borderWidth: 3, borderRadius: 999, padding: 2 },
  photo: { width: 76, height: 76, borderRadius: 38 },
  photoEmpty: { alignItems: 'center', justifyContent: 'center' },
  input: { borderWidth: 1, borderRadius: radii.md, paddingHorizontal: spacing.md, paddingVertical: 10, marginTop: spacing.xs, minHeight: 44 },
  multi: { minHeight: 70, textAlignVertical: 'top' },
  label: { marginTop: spacing.md },
  palette: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm, marginTop: spacing.xs },
  swatch: { width: 38, height: 38, borderRadius: 19, borderWidth: 3, alignItems: 'center', justifyContent: 'center' },
  mainBtn: { marginTop: spacing.lg },
  removeBtn: { marginTop: spacing.sm },
  block: { marginTop: spacing.md },
  map: { marginTop: spacing.sm, borderRadius: radii.md, overflow: 'hidden' },
  locBtn: { marginTop: spacing.sm, alignSelf: 'flex-start' },
});
