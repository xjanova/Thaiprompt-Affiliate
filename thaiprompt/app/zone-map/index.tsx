/**
 * 🗺️ แผนที่ผู้จัดการเขต — ทำใหม่ในแอป (เจ้าของสั่ง 2026-12-22: "ควรทำใหม่บนแอพไม่ใช่ส่งไปหน้าเว็บ")
 *
 * ทำงานเหมือนหน้าเว็บ /user/zone-map (API ชุดเดียวกัน /api/v1/zone-map):
 * - แผนที่เจาะลึก ทั้งประเทศ → ภาค → จังหวัด → อำเภอ · ค้นหาชื่อจังหวัด/อำเภอ
 * - ดูว่าใครดูแลอำเภอไหน · แตะผู้จัดการ = ไฮไลต์เขตของคนนั้น · แชทหาผู้จัดการเขต
 * - ผู้จัดการเขต (บริษัทกำหนด): จอง/ยกเลิกอำเภอ ทั้งอำเภอเดียวหรือทั้งจังหวัด (ยืนยันก่อนทุกครั้ง)
 *   ลงชื่อ/รูป/สี และปักหมุดออฟฟิศที่หน้า /zone-map/profile
 * - คนที่จองเขตไม่ได้ (data.me.nearbyOnly) เห็นหน้า "ผู้จัดการเขตใกล้คุณ" แทนแผนที่ทั้งประเทศ → ZoneNearbyView (2026-12-25)
 */

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Alert, Pressable, StyleSheet, View, useWindowDimensions } from 'react-native';
import { router, useFocusEffect } from 'expo-router';
import { Text, TextInput } from '@/components/ui/Text';
import { Button3D, Card3D, Chip, EmptyState, Icon, IconButton, Screen } from '@/components/ui';
import { openInGoogleMaps } from '@/components/ui/LiveMap';
import { resultHaptic, selectionHaptic } from '@/components/ui/haptics';
import { TourTarget } from '@/components/eve/tour/EveTour';
import { SkeletonCard } from '@/components/merchant/SkeletonBlock';
import { PersonAvatar } from '@/components/people/PersonAvatar';
import { ZoneIncomeCard } from '@/components/zoneMap/ZoneIncomeCard';
import { ZoneMapCanvas, type ZoneLevel } from '@/components/zoneMap/ZoneMapCanvas';
import { ZoneNearbyView } from '@/components/zoneMap/ZoneNearbyView';
import { cachedZoneModel, loadZoneModel } from '@/components/zoneMap/loadZoneModel';
import {
  claimAmphoes,
  getZoneMap,
  releaseAmphoes,
  type ZoneManager,
  type ZoneMapData,
} from '@/services/api/zoneMapApi';
import {
  REGION_NAMES,
  searchPlaces,
  unionBounds,
  type AmphoeShape,
  type Bounds,
  type RegionKey,
  type ZoneMapModel,
} from '@/utils/zoneMapGeo';
import { isFeatureEnabled } from '@/config/appConfig';
import { useTheme, radii, spacing, typography } from '@/theme';

type LoadState = { kind: 'loading' } | { kind: 'ready' } | { kind: 'error'; message: string };

export default function ZoneMapScreen() {
  const { colors } = useTheme();
  const { width: winW, height: winH } = useWindowDimensions();
  const mapHeight = Math.round(Math.min(Math.max(winW * 1.15, 320), winH * 0.62));

  const [load, setLoad] = useState<LoadState>({ kind: 'loading' });
  const [data, setData] = useState<ZoneMapData | null>(null);
  const [model, setModel] = useState<ZoneMapModel | null>(cachedZoneModel);
  const [refreshing, setRefreshing] = useState(false);

  const [level, setLevel] = useState<ZoneLevel>('country');
  const [region, setRegion] = useState<RegionKey | null>(null);
  const [province, setProvince] = useState<string | null>(null);
  const [selected, setSelected] = useState<string | null>(null);
  const [focusManager, setFocusManager] = useState<number | null>(null);
  const [search, setSearch] = useState('');
  const [busy, setBusy] = useState(false);
  const busyRef = useRef(false);
  const mountedRef = useRef(true);
  useEffect(
    () => () => {
      mountedRef.current = false;
    },
    []
  );

  // ---------------- โหลดข้อมูล ----------------
  // มีข้อมูลแล้ว → โหลดซ้ำล้มก็ยังแสดงของเดิม (ไม่เด้งหน้า error)
  const hasDataRef = useRef(false);
  const reload = useCallback(async (): Promise<ZoneMapData | null> => {
    const res = await getZoneMap();
    if (!mountedRef.current) return null;
    if (!res.success) {
      if (!hasDataRef.current) setLoad({ kind: 'error', message: res.message });
      return null;
    }
    hasDataRef.current = true;
    setData(res.data);
    return res.data;
  }, []);

  const loadMap = useCallback(async (d: ZoneMapData) => {
    setLoad({ kind: 'loading' });
    try {
      const m = await loadZoneModel(d.topoUrl, d.topoVersion);
      if (!mountedRef.current) return;
      setModel(m);
      setLoad({ kind: 'ready' });
    } catch {
      if (mountedRef.current) setLoad({ kind: 'error', message: 'โหลดแผนที่ไม่สำเร็จ ตรวจสอบอินเทอร์เน็ตแล้วลองใหม่' });
    }
  }, []);

  const init = useCallback(async () => {
    setLoad({ kind: 'loading' });
    const d = await reload();
    if (!d || !mountedRef.current) return;
    // หน้าใกล้คุณโหลดแผนที่เอง (แผนที่ล้ม รายชื่อเขตและแชทยังต้องใช้ได้)
    if (d.me.nearbyOnly) setLoad({ kind: 'ready' });
    else await loadMap(d);
  }, [reload, loadMap]);

  useEffect(() => {
    init();
  }, [init]);

  // เพิ่งได้สิทธิ์จองเขตระหว่างเปิดหน้านี้ไว้ → เปลี่ยนเป็นแผนที่ทั้งประเทศ
  useEffect(() => {
    if (data && !data.me.nearbyOnly && !model && load.kind === 'ready') loadMap(data);
  }, [data, model, load.kind, loadMap]);

  // กลับมาจากหน้าแชท/โปรไฟล์ → อัปเดตตัวเลขยังไม่อ่าน + ข้อมูลผู้จัดการ (เงียบๆ ไม่หมุนเต็มจอ)
  const firstFocus = useRef(true);
  useFocusEffect(
    useCallback(() => {
      if (firstFocus.current) {
        firstFocus.current = false;
        return;
      }
      reload();
    }, [reload])
  );

  const onRefresh = useCallback(async () => {
    setRefreshing(true);
    await reload();
    if (mountedRef.current) setRefreshing(false);
  }, [reload]);

  const managersById = useMemo(() => {
    const out: Record<number, ZoneManager> = {};
    for (const m of data?.managers || []) out[m.id] = m;
    return out;
  }, [data]);

  const me = data?.me;
  const claims = data?.claims || {};
  const myCount = useMemo(
    () => (me ? Object.values(claims).filter((uid) => uid === me.id).length : 0),
    [claims, me]
  );

  // ---------------- นำทางบนแผนที่ ----------------
  const goCountry = useCallback(() => {
    setLevel('country');
    setRegion(null);
    setProvince(null);
    setSelected(null);
    setFocusManager(null);
  }, []);

  const goRegion = useCallback((key: RegionKey) => {
    setLevel('region');
    setRegion(key);
    setProvince(null);
    setSelected(null);
    setFocusManager(null);
  }, []);

  const goProvince = useCallback(
    (code: string) => {
      const p = model?.proByCode[code];
      if (!p) return;
      setLevel('province');
      setRegion(p.region);
      setProvince(code);
      setSelected(null);
      setFocusManager(null);
    },
    [model]
  );

  const selectAmp = useCallback(
    (code: string) => {
      const a = model?.ampByCode[code];
      if (!a) return;
      if (province !== a.proCode) goProvince(a.proCode);
      setSelected(code);
      setFocusManager(null);
    },
    [model, province, goProvince]
  );

  const onTapAmphoe = useCallback(
    (a: AmphoeShape) => {
      selectionHaptic();
      if (focusManager) {
        setFocusManager(null);
      }
      if (level === 'country') return goRegion(a.region);
      if (level === 'region') {
        if (a.region !== region) return goRegion(a.region);
        return goProvince(a.proCode);
      }
      if (a.proCode !== province) return goProvince(a.proCode);
      setSelected((cur) => (cur === a.code ? null : a.code));
    },
    [level, region, province, focusManager, goRegion, goProvince]
  );

  const onTapEmpty = useCallback(() => {
    setSelected(null);
    setFocusManager(null);
  }, []);

  const goUp = useCallback(() => {
    if (focusManager) return setFocusManager(null);
    if (level === 'province' && region) return goRegion(region);
    if (level === 'region') return goCountry();
  }, [focusManager, level, region, goRegion, goCountry]);

  const fitBounds = useMemo<Bounds | null>(() => {
    if (!focusManager || !model) return null;
    const mine = model.amphoes.filter((a) => claims[a.code] === focusManager);
    if (mine.length) return unionBounds(mine);
    const office = managersById[focusManager]?.office;
    if (office) {
      const [x, y] = model.project(office.lng, office.lat);
      return [x - 25, y - 25, x + 25, y + 25];
    }
    return null;
  }, [focusManager, model, claims, managersById]);

  const toggleFocus = useCallback(
    (m: ZoneManager) => {
      selectionHaptic();
      if (focusManager === m.id) return setFocusManager(null);
      setLevel('country');
      setRegion(null);
      setProvince(null);
      setSelected(null);
      setFocusManager(m.id);
    },
    [focusManager]
  );

  // ---------------- ค้นหา ----------------
  const results = useMemo(() => (model && search.trim() ? searchPlaces(model, search, 8) : []), [model, search]);

  const pickPlace = useCallback(
    (r: { kind: 'province' | 'amphoe'; code: string }) => {
      setSearch('');
      if (r.kind === 'province') goProvince(r.code);
      else selectAmp(r.code);
    },
    [goProvince, selectAmp]
  );

  // ---------------- จอง / ยกเลิก ----------------
  const ensureProfile = useCallback((): boolean => {
    if (!me?.keyman) return false;
    if (me.hasProfile) return true;
    Alert.alert('ลงชื่อผู้จัดการเขตก่อน', 'ตั้งชื่อ รูป และสีประจำตัวก่อน แล้วค่อยจองพื้นที่นะ', [
      { text: 'ไว้ก่อน', style: 'cancel' },
      { text: 'ลงชื่อเลย', onPress: () => router.push('/zone-map/profile') },
    ]);
    return false;
  }, [me]);

  const runClaim = useCallback(
    async (codes: string[]) => {
      if (busyRef.current || !codes.length || !ensureProfile()) return;
      busyRef.current = true;
      setBusy(true);
      try {
        const res = await claimAmphoes(codes);
        if (!mountedRef.current) return;
        resultHaptic(res.success ? 'success' : 'error');
        if (res.success) {
          Alert.alert('จองพื้นที่', res.message);
        } else if (res.code === 'NEED_PROFILE') {
          ensureProfile();
        } else {
          Alert.alert('จองไม่สำเร็จ', res.message);
        }
        await reload();
      } finally {
        busyRef.current = false;
        if (mountedRef.current) setBusy(false);
      }
    },
    [ensureProfile, reload]
  );

  const runRelease = useCallback(
    (codes: string[], label: string) => {
      if (busyRef.current || !codes.length) return;
      Alert.alert('ยกเลิกการจอง', `ยืนยันยกเลิกการจอง ${label}?\nพื้นที่จะกลับเป็น "ว่าง" และคนอื่นจองได้ทันที`, [
        { text: 'ไม่ยกเลิก', style: 'cancel' },
        {
          text: 'ยกเลิกการจอง',
          style: 'destructive',
          onPress: async () => {
            if (busyRef.current) return;
            busyRef.current = true;
            setBusy(true);
            try {
              const res = await releaseAmphoes(codes);
              if (!mountedRef.current) return;
              resultHaptic(res.success ? 'success' : 'error');
              if (!res.success) Alert.alert('ยกเลิกไม่สำเร็จ', res.message);
              await reload();
            } finally {
              busyRef.current = false;
              if (mountedRef.current) setBusy(false);
            }
          },
        },
      ]);
    },
    [reload]
  );

  const provinceStats = useMemo(() => {
    if (!model || !province || !me) return null;
    const amps = model.amphoes.filter((a) => a.proCode === province);
    const free = amps.filter((a) => !claims[a.code]).map((a) => a.code);
    const mine = amps.filter((a) => claims[a.code] === me.id).map((a) => a.code);
    return { total: amps.length, free, mine };
  }, [model, province, claims, me]);

  const claimProvince = useCallback(() => {
    if (!provinceStats || !model || !province) return;
    if (!provinceStats.free.length) return Alert.alert('จองทั้งจังหวัด', 'จังหวัดนี้ไม่มีอำเภอว่างแล้ว');
    if (!ensureProfile()) return;
    Alert.alert('จองทั้งจังหวัด', `จองอำเภอที่ว่างทั้งหมด ${provinceStats.free.length} อำเภอใน จ.${model.proByCode[province]?.name || ''}?`, [
      { text: 'ไว้ก่อน', style: 'cancel' },
      { text: 'จองเลย', onPress: () => runClaim(provinceStats.free) },
    ]);
  }, [provinceStats, model, province, ensureProfile, runClaim]);

  // ---------------- ข้อความบนหน้า ----------------
  const areaTitle = useMemo(() => {
    if (!model) return null;
    if (focusManager && managersById[focusManager]) {
      const m = managersById[focusManager];
      return { name: m.name, sub: `ดูแล ${m.count} อำเภอ · แตะแผนที่เพื่อกลับ` };
    }
    if (level === 'province' && province && model.proByCode[province]) {
      const n = model.amphoes.filter((a) => a.proCode === province).length;
      return { name: 'จังหวัด' + model.proByCode[province].name, sub: `${n} อำเภอ · แตะอำเภอเพื่อดูรายละเอียด` };
    }
    if (level === 'region' && region) {
      const p = model.provinces.filter((f) => f.region === region).length;
      const a = model.amphoes.filter((f) => f.region === region).length;
      return { name: REGION_NAMES[region], sub: `${p} จังหวัด · ${a} อำเภอ · แตะจังหวัดเพื่อซูม` };
    }
    return { name: 'ประเทศไทย', sub: `${model.provinces.length} จังหวัด · ${model.amphoes.length} อำเภอ · แตะภาคเพื่อซูม` };
  }, [model, level, region, province, focusManager, managersById]);

  const zoneText = useCallback(
    (m: ZoneManager) => {
      if (!m.provinces.length) return m.office ? 'มีออฟฟิศ · ยังไม่จองพื้นที่' : 'ยังไม่จองพื้นที่';
      const first = m.provinces[0];
      const reg = model?.provinces.find((p) => p.name === first)?.region;
      return first + (reg ? ` (${REGION_NAMES[reg].replace('ภาค', '')})` : '') + (m.provinces.length > 1 ? ` +${m.provinces.length - 1}` : '');
    },
    [model]
  );

  // ผู้จัดการที่มีเขตในพื้นที่ที่ดูอยู่ขึ้นก่อน · แถวที่ server ปิดชื่อไว้ไม่ใช่คนจริง ไม่ขึ้นรายชื่อ
  const managerList = useMemo(() => {
    const list = (data?.managers || []).filter((m) => !m.hidden);
    if (!model || level === 'country') return list;
    const ids = new Set<number>();
    for (const a of model.amphoes) {
      const inScope = level === 'province' ? a.proCode === province : a.region === region;
      if (inScope && claims[a.code]) ids.add(claims[a.code]);
    }
    return [...list].sort((x, y) => Number(ids.has(y.id)) - Number(ids.has(x.id)));
  }, [data, model, level, region, province, claims]);

  const openChat = useCallback((userId: number, amp?: string | null) => {
    router.push({ pathname: '/zone-map/chat/[id]', params: amp ? { id: String(userId), amp } : { id: String(userId) } });
  }, []);

  // ---------------- แสดงผล ----------------
  if (data?.me.nearbyOnly) return <ZoneNearbyView data={data} reload={reload} openChat={openChat} />;

  // ยังไม่รู้ว่าเป็นผู้จัดการเขตหรือไม่ → ไม่วาดแผนที่ทั้งประเทศให้เห็นแวบหนึ่งแล้วเปลี่ยนหน้า
  if (!data && load.kind !== 'error') {
    return (
      <Screen title="ผู้จัดการเขต">
        <SkeletonCard lines={2} withTile />
        <SkeletonCard lines={5} style={styles.block} />
      </Screen>
    );
  }

  const headerRight = (
    <TourTarget id="network.zone-map.chat">
      <IconButton
        icon="chats"
        label="แชทผู้จัดการเขต"
        badge={me?.unread || undefined}
        onPress={() => router.push('/zone-map/chat')}
      />
    </TourTarget>
  );

  if (load.kind === 'error' && (!data || !model)) {
    return (
      <Screen title="แผนที่ผู้จัดการเขต" right={headerRight}>
        <EmptyState variant="error" message={load.message} actionLabel="ลองใหม่" onAction={init} />
      </Screen>
    );
  }

  const sel = selected && model ? model.ampByCode[selected] : null;
  const selOwner = sel ? claims[sel.code] : undefined;
  const selManager = selOwner ? managersById[selOwner] : undefined;
  const crumbs: { label: string; onPress: () => void }[] = [{ label: 'ประเทศไทย', onPress: goCountry }];
  if (region) crumbs.push({ label: REGION_NAMES[region], onPress: () => goRegion(region) });
  if (province && model?.proByCode[province]) crumbs.push({ label: model.proByCode[province].name, onPress: () => goProvince(province) });

  return (
    <Screen title="แผนที่ผู้จัดการเขต" right={headerRight} refreshing={refreshing} onRefresh={onRefresh}>
      {/* ค้นหาจังหวัด/อำเภอ */}
      <TourTarget id="network.zone-map.search" style={[styles.search, { backgroundColor: colors.card, borderColor: colors.border }]}>
        <Icon name="magnifying-glass" size={18} color={colors.textMuted} />
        <TextInput
          value={search}
          onChangeText={setSearch}
          placeholder="ค้นหาจังหวัด หรืออำเภอ"
          placeholderTextColor={colors.textFaint}
          style={[typography.body, styles.searchInput, { color: colors.text }]}
          returnKeyType="search"
          maxLength={40}
          accessibilityLabel="ค้นหาจังหวัดหรืออำเภอ"
        />
        {search ? (
          <Pressable onPress={() => setSearch('')} hitSlop={10} accessibilityRole="button" accessibilityLabel="ล้างคำค้นหา">
            <Icon name="x" size={16} color={colors.textMuted} />
          </Pressable>
        ) : null}
      </TourTarget>
      {results.length ? (
        <View style={[styles.results, { backgroundColor: colors.card, borderColor: colors.border }]}>
          {results.map((r) => (
            <Pressable
              key={r.kind + r.code}
              onPress={() => pickPlace(r)}
              style={[styles.resultRow, { borderBottomColor: colors.divider }]}
              accessibilityRole="button"
            >
              <Icon name={r.kind === 'province' ? 'map-trifold' : 'map-pin'} size={16} color={colors.gold} />
              <Text style={[typography.bodyStrong, { color: colors.textStrong, flex: 1 }]}>{r.label}</Text>
              <Text style={[typography.caption, { color: colors.textMuted }]}>{r.sub}</Text>
            </Pressable>
          ))}
        </View>
      ) : search.trim() && model ? (
        <Text style={[typography.caption, styles.noResult, { color: colors.textMuted }]}>ไม่พบชื่อนี้ ลองพิมพ์ชื่อจังหวัดหรืออำเภออีกครั้ง</Text>
      ) : null}

      {/* เส้นทางระดับ */}
      <View style={styles.crumbs}>
        {crumbs.map((c, i) => (
          <React.Fragment key={c.label}>
            {i > 0 ? <Icon name="caret-right" size={12} color={colors.textFaint} /> : null}
            <Chip label={c.label} size="sm" selected={i === crumbs.length - 1} onPress={c.onPress} />
          </React.Fragment>
        ))}
      </View>

      {/* แผนที่ */}
      <TourTarget id="network.zone-map.map">
        <Card3D padding={0} style={styles.mapCard}>
          {model && load.kind === 'ready' ? (
            <ZoneMapCanvas
              model={model}
              level={level}
              region={region}
              province={province}
              selected={selected}
              claims={claims}
              managersById={managersById}
              focusManager={focusManager}
              fitBounds={fitBounds}
              height={mapHeight}
              onTapAmphoe={onTapAmphoe}
              onTapEmpty={onTapEmpty}
            />
          ) : (
            <View style={[styles.mapLoading, { height: mapHeight }]}>
              <Icon name="map-trifold" size={36} color={colors.textFaint} />
              <Text style={[typography.caption, { color: colors.textMuted }]}>กำลังโหลดแผนที่…</Text>
            </View>
          )}
          {areaTitle ? (
            <View style={[styles.areaBar, { borderTopColor: colors.divider }]}>
              <View style={{ flex: 1 }}>
                <Text style={[typography.bodyStrong, { color: colors.goldDeep }]}>{areaTitle.name}</Text>
                <Text style={[typography.caption, { color: colors.textMuted }]}>{areaTitle.sub}</Text>
              </View>
              {level !== 'country' || focusManager ? (
                <Button3D title="ย้อนกลับ" size="sm" variant="ghost" icon={<Icon name="arrow-left" size={16} color={colors.text} />} onPress={goUp} />
              ) : null}
            </View>
          ) : null}
        </Card3D>
      </TourTarget>

      {/* จังหวัดที่ดูอยู่: จอง/ยกเลิกทั้งจังหวัด (ผู้จัดการเขต) */}
      {me?.keyman && level === 'province' && provinceStats && !sel ? (
        <Card3D style={styles.block}>
          <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>
            ว่าง {provinceStats.free.length} · ของคุณ {provinceStats.mine.length} · ทั้งหมด {provinceStats.total} อำเภอ
          </Text>
          <View style={styles.actions}>
            <Button3D
              title="จองอำเภอว่างทั้งจังหวัด"
              size="sm"
              disabled={busy || !provinceStats.free.length}
              loading={busy}
              onPress={claimProvince}
              style={{ flex: 1 }}
            />
            {provinceStats.mine.length ? (
              <Button3D
                title="ยกเลิกของฉัน"
                size="sm"
                variant="danger"
                disabled={busy}
                onPress={() => runRelease(provinceStats.mine, `ทั้งหมด ${provinceStats.mine.length} อำเภอของคุณในจังหวัดนี้`)}
              />
            ) : null}
          </View>
        </Card3D>
      ) : null}

      {/* อำเภอที่เลือก */}
      {sel ? (
        <Card3D style={styles.block}>
          <View style={styles.rowCenter}>
            <Icon name="map-pin" size={22} color={colors.gold} />
            <View style={{ flex: 1 }}>
              <Text style={[typography.h3, { color: colors.textStrong }]}>อ.{sel.name}</Text>
              <Text style={[typography.caption, { color: colors.textMuted }]}>
                จ.{sel.proName} · {REGION_NAMES[sel.region]}
              </Text>
            </View>
            <Pressable onPress={() => setSelected(null)} hitSlop={10} accessibilityRole="button" accessibilityLabel="ปิดรายละเอียดอำเภอ">
              <Icon name="x" size={18} color={colors.textMuted} />
            </Pressable>
          </View>

          {selManager?.hidden ? (
            <Text style={[typography.body, styles.freeText, { color: colors.textMuted }]}>อำเภอนี้มีผู้ดูแลแล้ว</Text>
          ) : selManager ? (
            <View style={[styles.owner, { borderColor: selManager.color }]}>
              <PersonAvatar uri={selManager.photo || null} name={selManager.name} size={40} ring="none" />
              <View style={{ flex: 1 }}>
                <Text style={[typography.caption, { color: colors.textMuted }]}>
                  {selOwner === me?.id ? 'อำเภอนี้อยู่ในความดูแลของคุณ' : 'ผู้จัดการเขตที่ดูแล'}
                </Text>
                <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{selManager.name}</Text>
              </View>
              {selOwner !== me?.id ? (
                <Button3D title="แชท" size="sm" icon={<Icon name="chat-circle-dots" size={16} color={colors.textOnGold} />} onPress={() => openChat(selManager.id, sel.code)} />
              ) : null}
            </View>
          ) : (
            <Text style={[typography.body, styles.freeText, { color: colors.textMuted }]}>
              {me?.keyman ? 'อำเภอนี้ยังว่าง จองเป็นเขตของคุณได้เลย' : 'อำเภอนี้ยังไม่มีผู้จัดการเขต'}
            </Text>
          )}

          {me?.keyman ? (
            <View style={styles.actions}>
              {!selOwner ? (
                <Button3D title="จองอำเภอนี้" fullWidth disabled={busy} loading={busy} onPress={() => runClaim([sel.code])} />
              ) : selOwner === me.id ? (
                <Button3D title="ยกเลิกการจอง" fullWidth variant="danger" disabled={busy} onPress={() => runRelease([sel.code], 'อ.' + sel.name)} />
              ) : null}
            </View>
          ) : null}
        </Card3D>
      ) : null}

      {/* ผู้จัดการเขต: สถานะของฉัน */}
      {me?.keyman ? (
        <TourTarget id="network.zone-map.mine">
          <Card3D style={styles.block}>
            <View style={styles.rowCenter}>
              <Icon name="crosshair" size={20} color={colors.gold} />
              <View style={{ flex: 1 }}>
                <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>
                  {me.hasProfile ? `เขตของคุณ ${myCount}/${data?.maxClaims ?? 150} อำเภอ` : 'คุณเป็นผู้จัดการเขตได้'}
                </Text>
                <Text style={[typography.caption, { color: colors.textMuted }]}>
                  {me.hasProfile ? 'แก้ชื่อ รูป สี และปักหมุดออฟฟิศได้ที่ปุ่มด้านขวา' : 'ลงชื่อ รูป และสีประจำตัวก่อน แล้วค่อยจองอำเภอบนแผนที่'}
                </Text>
              </View>
              <Button3D
                title={me.hasProfile ? 'ข้อมูลของฉัน' : 'ลงชื่อ'}
                size="sm"
                variant={me.hasProfile ? 'secondary' : 'primary'}
                onPress={() => router.push('/zone-map/profile')}
              />
            </View>
          </Card3D>
        </TourTarget>
      ) : null}

      {isFeatureEnabled('NETWORK_CONTENT_ENABLED') && me?.keyman && data?.income ? <ZoneIncomeCard income={data.income} /> : null}

      {/* รายชื่อผู้จัดการเขต */}
      <TourTarget id="network.zone-map.managers">
        <Text style={[typography.h3, styles.sectionTitle, { color: colors.textStrong }]}>
          ผู้จัดการเขต ({managerList.length})
        </Text>
      </TourTarget>
      {data && !managerList.length ? (
        data.managers.length ? (
          <EmptyState compact icon="users-three" title="ยังไม่มีผู้จัดการเขตใกล้ที่อยู่ของคุณ" message="แตะอำเภอบนแผนที่เพื่อดูว่ามีคนดูแลหรือยัง" />
        ) : (
          <EmptyState compact icon="users-three" title="ยังไม่มีผู้จัดการเขต" message="เมื่อผู้จัดการเขตจองพื้นที่ จะแสดงที่นี่" />
        )
      ) : null}
      {managerList.map((m) => {
        const focused = focusManager === m.id;
        return (
          <Card3D
            key={m.id}
            onPress={() => toggleFocus(m)}
            style={[styles.managerCard, focused ? { borderColor: m.color, borderWidth: 2 } : null]}
            accessibilityLabel={`${m.name} ดูแล ${m.count} อำเภอ แตะเพื่อดูเขตบนแผนที่`}
          >
            <View style={styles.rowCenter}>
              <View style={[styles.colorRing, { borderColor: m.color }]}>
                <PersonAvatar uri={m.photo || null} name={m.name} size={44} ring="none" />
              </View>
              <View style={{ flex: 1 }}>
                <Text style={[typography.bodyStrong, { color: colors.textStrong }]} numberOfLines={1}>
                  {m.name}
                  {m.id === me?.id ? ' (คุณ)' : ''}
                </Text>
                <Text style={[typography.caption, { color: colors.textMuted }]} numberOfLines={1}>
                  {zoneText(m)} · {m.count} อำเภอ
                </Text>
                {m.office ? (
                  <Pressable
                    onPress={() => openInGoogleMaps(m.office!.lat, m.office!.lng)}
                    hitSlop={6}
                    style={styles.officeRow}
                    accessibilityRole="link"
                    accessibilityLabel={`เปิดแผนที่ออฟฟิศของ ${m.name}`}
                  >
                    <Icon name="buildings" size={14} color={colors.gold} />
                    <Text style={[typography.caption, { color: colors.goldDeep, flex: 1 }]} numberOfLines={1}>
                      {m.office.name || 'ออฟฟิศ'}
                      {m.office.hours ? ` · ${m.office.hours}` : ''}
                    </Text>
                  </Pressable>
                ) : null}
              </View>
              {m.id !== me?.id ? (
                <IconButton icon="chat-circle-dots" label={`แชทกับ ${m.name}`} onPress={() => openChat(m.id)} />
              ) : null}
            </View>
          </Card3D>
        );
      })}
      <View style={{ height: spacing.xxl }} />
    </Screen>
  );
}

const styles = StyleSheet.create({
  search: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    borderWidth: 1,
    borderRadius: radii.lg,
    paddingHorizontal: spacing.md,
    minHeight: 46,
  },
  searchInput: { flex: 1, paddingVertical: spacing.sm },
  results: { marginTop: spacing.xs, borderWidth: 1, borderRadius: radii.md, overflow: 'hidden' },
  resultRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm + 2,
    borderBottomWidth: StyleSheet.hairlineWidth,
  },
  noResult: { marginTop: spacing.xs, marginLeft: spacing.xs },
  crumbs: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: spacing.xs, marginTop: spacing.md },
  mapCard: { marginTop: spacing.sm, overflow: 'hidden' },
  mapLoading: { alignItems: 'center', justifyContent: 'center', gap: spacing.sm },
  areaBar: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
    borderTopWidth: StyleSheet.hairlineWidth,
  },
  block: { marginTop: spacing.md },
  rowCenter: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  actions: { flexDirection: 'row', gap: spacing.sm, marginTop: spacing.md },
  owner: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    marginTop: spacing.md,
    padding: spacing.sm,
    borderRadius: radii.md,
    borderWidth: 2,
  },
  freeText: { marginTop: spacing.md },
  sectionTitle: { marginTop: spacing.xl, marginBottom: spacing.sm },
  managerCard: { marginBottom: spacing.sm },
  colorRing: { borderWidth: 3, borderRadius: 999, padding: 1 },
  officeRow: { flexDirection: 'row', alignItems: 'center', gap: 4, marginTop: 2 },
});
