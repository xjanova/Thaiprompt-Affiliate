/**
 * ผู้จัดการเขตใกล้คุณ — หน้าเขตของคนที่จองเขตไม่ได้ (เจ้าของสั่ง 2026-12-25) ตรงกับหน้าเว็บ /user/zone-map
 *
 * - หาเขตจาก: ตำแหน่งเครื่องตอนนี้ → อำเภอที่เลือกเอง → ที่อยู่ของบัญชี (server ตัดสิน และส่งมาเฉพาะเขตรอบตัว)
 * - เคยอนุญาตตำแหน่งแล้ว = ใช้ตำแหน่งตอนนี้เลย · ยังไม่เคย = รอให้กดปุ่มก่อน ไม่เด้งถามเอง
 * - พิกัดอยู่ในหน่วยความจำของหน้านี้เท่านั้น ไม่เก็บลงเครื่องและไม่เขียนลง log
 * - แผนที่โหลดไม่ขึ้น → รายชื่อเขต แชท และร้องเรียนยังใช้ได้
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Pressable, RefreshControl, ScrollView, StyleSheet, View } from 'react-native';
import { router } from 'expo-router';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, EmptyState, Icon, IconButton, Screen } from '@/components/ui';
import { openInGoogleMaps } from '@/components/ui/LiveMap';
import { selectionHaptic } from '@/components/ui/haptics';
import { TourScrollView, TourTarget } from '@/components/eve/tour/EveTour';
import { PersonAvatar } from '@/components/people/PersonAvatar';
import { SkeletonCard } from '@/components/merchant/SkeletonBlock';
import { useMountedRef } from '@/components/taladsod/hooks';
import { useBuyerLocation } from '@/components/taladsod/useBuyerLocation';
import {
  getNearbyZones,
  type NearbyFrom,
  type NearbyPlace,
  type ZoneMapData,
  type ZoneNearby,
} from '@/services/api/zoneMapApi';
import type { ZoneMapModel } from '@/utils/zoneMapGeo';
import { useTheme, radii, spacing, typography } from '@/theme';
import { cachedZoneModel, loadZoneModel } from './loadZoneModel';
import { ZoneComplaintSheet } from './ZoneComplaintSheet';
import { ZoneNearbyMap } from './ZoneNearbyMap';
import { ZonePickerSheet } from './ZonePickerSheet';

export interface ZoneNearbyViewProps {
  data: ZoneMapData;
  /** โหลดตัวเลขข้อความที่ยังไม่อ่านใหม่ */
  reload: () => Promise<unknown>;
  openChat: (managerId: number, ampCode: string) => void;
}

const FROM_TEXT: Record<NearbyFrom, string> = {
  gps: 'ตามตำแหน่งของคุณตอนนี้',
  picked: 'ตามอำเภอที่คุณเลือก',
  address: 'ตามที่อยู่จัดส่งของคุณ',
  shop: 'ตามที่ตั้งร้านของคุณ',
  claim: 'ตามเขตที่คุณเคยจอง',
};

export const ZoneNearbyView: React.FC<ZoneNearbyViewProps> = ({ data, reload, openChat }) => {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();
  const mountedRef = useMountedRef();
  const { element: consentSheet, request, peek, locating } = useBuyerLocation();

  const [found, setFound] = useState<Extract<ZoneNearby, { status: 'ok' }> | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [note, setNote] = useState<string | null>(null);
  const [selected, setSelected] = useState('');
  const [refreshing, setRefreshing] = useState(false);
  const [picking, setPicking] = useState(false);
  const [complaintZone, setComplaintZone] = useState<string | null>(null);
  const [model, setModel] = useState<ZoneMapModel | null>(cachedZoneModel);
  const [mapFailed, setMapFailed] = useState(false);

  const scrollRef = useRef<ScrollView>(null);
  const detailY = useRef(0);
  /** คำขอล่าสุด — คำตอบของคำขอเก่าที่มาช้าถูกทิ้ง (เลือกที่ใหม่ระหว่างรอ) */
  const seq = useRef(0);
  const place = useRef<NearbyPlace>(null);

  // ---------------- หาเขต ----------------
  const find = useCallback(
    async (next: NearbyPlace) => {
      const mine = ++seq.current;
      setLoading(true);
      const res = await getNearbyZones(next);
      if (!mountedRef.current || mine !== seq.current) return;
      setLoading(false);
      if (!res.success) {
        setError(res.message);
        return;
      }
      setError(null);
      if (res.data.status === 'outside') {
        setNote('ตำแหน่งตอนนี้อยู่นอกประเทศไทย เลือกอำเภอที่ต้องการดูได้เลย');
        return;
      }
      if (res.data.status !== 'ok') return;
      place.current = next;
      setNote(null);
      setFound(res.data);
      setSelected(res.data.here);
    },
    [mountedRef]
  );

  /** ใช้ตำแหน่งแบบเงียบถ้าเคยอนุญาตแล้ว ไม่ได้ก็ใช้ fallback */
  const findQuietly = useCallback(
    async (fallback: NearbyPlace) => {
      const mine = ++seq.current;
      setLoading(true);
      const at = await peek();
      if (!mountedRef.current || mine !== seq.current) return;
      await find(at ? { lat: at.latitude, lng: at.longitude } : fallback);
    },
    [peek, find, mountedRef]
  );

  useEffect(() => {
    findQuietly(null);
  }, [findQuietly]);

  const locate = useCallback(async () => {
    setNote(null);
    const at = await request('zone');
    if (!mountedRef.current) return;
    if (at) {
      await find({ lat: at.latitude, lng: at.longitude });
    } else {
      setNote('ยังไม่ได้ใช้ตำแหน่งตอนนี้ กดเลือกอำเภอเองเพื่อดูเขตที่ต้องการได้เลย');
    }
  }, [request, find, mountedRef]);

  const pick = useCallback(
    (ampCode: string) => {
      setPicking(false);
      setNote(null);
      find({ ampCode });
    },
    [find]
  );

  // ---------------- แผนที่และรายชื่ออำเภอ ----------------
  const { topoUrl, topoVersion } = data;
  const loadMap = useCallback(async () => {
    setMapFailed(false);
    try {
      const m = await loadZoneModel(topoUrl, topoVersion);
      if (mountedRef.current) setModel(m);
    } catch {
      if (mountedRef.current) setMapFailed(true);
    }
  }, [topoUrl, topoVersion, mountedRef]);

  useEffect(() => {
    loadMap();
  }, [loadMap]);

  const onRefresh = useCallback(async () => {
    setRefreshing(true);
    if (mapFailed) loadMap();
    const last = place.current;
    await Promise.all([reload(), last && 'ampCode' in last ? find(last) : findQuietly(last)]);
    if (mountedRef.current) setRefreshing(false);
  }, [mapFailed, loadMap, reload, find, findQuietly, mountedRef]);

  const select = useCallback((code: string) => {
    selectionHaptic();
    setSelected(code);
  }, []);

  // ---------------- แสดงผล ----------------
  const zones = found?.zones ?? [];
  const zone = zones.find((z) => z.code === selected) ?? null;
  const manager = zone?.manager ?? null;
  const office = manager?.office ?? null;
  const here = zones.find((z) => z.code === found?.here) ?? null;
  // เลือกอำเภอเอง = ไม่ได้แปลว่าตัวอยู่ตรงนั้น
  const hereWord = found?.from === 'picked' ? 'เขตที่คุณเลือก' : 'เขตที่คุณอยู่';

  return (
    <Screen
      title="ผู้จัดการเขตใกล้คุณ"
      subtitle="สอบถาม ขอความช่วยเหลือ หรือร้องเรียน"
      scroll={false}
      right={
        <TourTarget id="network.zone-near.messages">
          <IconButton
            icon="chats"
            label="ข้อความของคุณ"
            badge={data.me.unread || undefined}
            onPress={() => router.push('/zone-map/chat')}
          />
        </TourTarget>
      }
    >
      <TourScrollView
        ref={scrollRef}
        style={styles.flex}
        contentContainerStyle={[styles.content, { paddingBottom: spacing.xxl + insets.bottom }]}
        showsVerticalScrollIndicator={false}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={onRefresh}
            tintColor={colors.gold}
            colors={[colors.gold]}
            progressBackgroundColor={colors.card}
          />
        }
      >
        {/* ตอนนี้ดูเขตไหน + หาเขต */}
        <Card3D>
          <View style={styles.row} accessibilityLiveRegion="polite">
            <Icon name="map-pin" size={26} color={colors.gold} weight="fill" />
            <View style={styles.flex}>
              <Text style={[typography.h3, { color: colors.textStrong }]}>
                {locating ? 'กำลังหาตำแหน่งของคุณ…' : here ? here.label : loading ? 'กำลังหาเขตของคุณ…' : 'ยังไม่รู้ว่าคุณอยู่เขตไหน'}
              </Text>
              <Text style={[typography.caption, { color: colors.textMuted }]}>
                {found && here ? FROM_TEXT[found.from] : 'กดใช้ตำแหน่งตอนนี้ หรือเลือกอำเภอเอง'}
              </Text>
            </View>
          </View>
          <View style={styles.finders}>
            <TourTarget id="network.zone-near.locate" style={styles.finder}>
              <Button3D title="ใช้ตำแหน่งตอนนี้" icon="crosshair" fullWidth loading={locating} onPress={locate} />
            </TourTarget>
            <TourTarget id="network.zone-near.pick" style={styles.finder}>
              <Button3D title="เลือกอำเภอเอง" icon="map-pin-line" variant="secondary" fullWidth onPress={() => setPicking(true)} />
            </TourTarget>
          </View>
          {note ? (
            <Text accessibilityLiveRegion="polite" style={[typography.bodySm, styles.note, { color: colors.text, backgroundColor: colors.warningSoft }]}>
              {note}
            </Text>
          ) : null}
        </Card3D>

        {/* โหลดใหม่ไม่สำเร็จแต่ยังมีเขตเดิมให้ดู */}
        {error && found ? (
          <Text accessibilityLiveRegion="polite" style={[typography.bodySm, styles.note, { color: colors.danger, backgroundColor: colors.dangerSoft }]}>
            {error}
          </Text>
        ) : null}

        {!found ? (
          loading ? (
            <View style={styles.block}>
              <SkeletonCard lines={3} withTile />
              <SkeletonCard lines={4} style={styles.block} />
            </View>
          ) : error ? (
            <EmptyState variant="error" title="โหลดข้อมูลเขตไม่สำเร็จ" message={error} actionLabel="ลองใหม่" onAction={() => findQuietly(null)} />
          ) : (
            <EmptyState
              icon="map-trifold"
              title="บอกตำแหน่งของคุณก่อน"
              message="แล้วเราจะแสดงผู้จัดการเขตที่ดูแลพื้นที่ใกล้คุณ ตำแหน่งนี้ใช้หาเขตเท่านั้น ไม่มีการบันทึก"
            />
          )
        ) : null}

        {/* ผู้จัดการของเขตที่เลือก */}
        {found && zone ? (
          <TourTarget
            id="network.zone-near.detail"
            style={[styles.block, loading && styles.stale]}
            onLayout={(e) => {
              detailY.current = e.nativeEvent.layout.y;
            }}
          >
            <Card3D>
              <Text style={[typography.caption, { color: colors.goldDeep }]}>
                {zone.code === found.here ? hereWord : `ห่างจาก${hereWord}ราว ${zone.km} กม.`}
              </Text>
              <Text accessibilityRole="header" style={[typography.h2, { color: colors.textStrong }]}>
                {zone.label}
              </Text>
              {zone.shops > 0 ? (
                <Text style={[typography.bodySm, { color: colors.textMuted }]}>มีร้านในระบบ {zone.shops.toLocaleString('th-TH')} ร้าน</Text>
              ) : null}

              {manager ? (
                <>
                  <View style={[styles.row, styles.manager]}>
                    <View style={[styles.ring, { borderColor: manager.color }]}>
                      <PersonAvatar uri={manager.photo || null} name={manager.name} size={52} ring="none" />
                    </View>
                    <View style={styles.flex}>
                      <Text style={[typography.caption, { color: colors.textMuted }]}>
                        {manager.id === data.me.id ? 'เขตนี้อยู่ในความดูแลของคุณ' : 'ผู้จัดการเขต'}
                      </Text>
                      <Text style={[typography.h3, { color: colors.textStrong }]}>{manager.name}</Text>
                    </View>
                  </View>
                  {office ? (
                    <View style={[styles.office, { backgroundColor: colors.inset }]}>
                      <View style={styles.officeTitle}>
                        <Icon name="buildings" size={18} color={colors.gold} />
                        <Text style={[typography.bodyStrong, styles.flex, { color: colors.textStrong }]}>{office.name || 'ออฟฟิศผู้จัดการเขต'}</Text>
                      </View>
                      {office.hours ? <Text style={[typography.bodySm, { color: colors.text }]}>{office.hours}</Text> : null}
                      {office.address ? <Text style={[typography.bodySm, { color: colors.text }]}>{office.address}</Text> : null}
                      <Button3D
                        title="นำทางไปออฟฟิศ"
                        icon="navigation-arrow"
                        size="sm"
                        variant="ghost"
                        onPress={() => openInGoogleMaps(office.lat, office.lng)}
                      />
                    </View>
                  ) : null}
                  {manager.id !== data.me.id ? (
                    <Button3D
                      title="แชทกับผู้จัดการเขต"
                      icon="chat-circle-dots"
                      fullWidth
                      style={styles.action}
                      onPress={() => openChat(manager.id, zone.code)}
                    />
                  ) : null}
                </>
              ) : (
                <>
                  <Text style={[typography.body, styles.action, { color: colors.textMuted }]}>
                    เขตนี้ยังไม่มีผู้จัดการเขต ทีมงานไทยพร้อมดูแลให้โดยตรง
                  </Text>
                  <Button3D title="ติดต่อทีมงาน" icon="headset" fullWidth style={styles.action} onPress={() => router.push('/support')} />
                </>
              )}
              {data.complaintTopics.length ? (
                <TourTarget id="network.zone-near.complain" style={styles.action}>
                  <Button3D
                    title="ร้องเรียนเรื่องในเขตนี้"
                    icon="megaphone"
                    variant="secondary"
                    fullWidth
                    onPress={() => setComplaintZone(zone.code)}
                  />
                </TourTarget>
              ) : null}
            </Card3D>
          </TourTarget>
        ) : null}

        {found && model ? (
          <Card3D padding={0} style={[styles.block, styles.map]}>
            <ZoneNearbyMap model={model} zones={found.zones} here={found.here} hereWord={hereWord} selected={selected} onSelect={select} />
          </Card3D>
        ) : null}
        {found && !model && mapFailed ? (
          <Text style={[typography.caption, styles.block, { color: colors.textMuted }]}>โหลดแผนที่ไม่สำเร็จ ดูรายชื่อเขตด้านล่างได้ตามปกติ</Text>
        ) : null}

        {/* เขตที่อยู่และเขตรอบๆ */}
        {found ? (
          <TourTarget id="network.zone-near.list" style={[styles.block, loading && styles.stale]}>
            <Card3D padding={spacing.sm}>
              <Text accessibilityRole="header" style={[typography.h3, styles.listTitle, { color: colors.textStrong }]}>
                {hereWord}และเขตรอบๆ
              </Text>
              {found.zones.map((z, i) => {
                const on = z.code === selected;
                const right = z.code !== found.here ? `${z.km} กม.` : found.from === 'picked' ? 'ที่เลือก' : 'คุณอยู่ที่นี่';
                const who = z.manager?.name ?? 'ยังไม่มีผู้จัดการเขต';
                return (
                  <Pressable
                    key={z.code}
                    onPress={() => {
                      select(z.code);
                      scrollRef.current?.scrollTo({ y: Math.max(0, detailY.current - spacing.md), animated: true });
                    }}
                    accessibilityRole="button"
                    accessibilityState={{ selected: on }}
                    accessibilityLabel={`${i + 1} ${z.label} ${who} ${right}`}
                    style={({ pressed }) => [
                      styles.zone,
                      { borderColor: on ? colors.gold : 'transparent', backgroundColor: on ? colors.goldSoft : 'transparent', opacity: pressed ? 0.6 : 1 },
                    ]}
                  >
                    <View style={[styles.number, { backgroundColor: on ? colors.gold : colors.navyFill }]}>
                      <Text style={[typography.caption, { fontWeight: '700', color: on ? colors.textOnGold : colors.textOnAccent }]}>{i + 1}</Text>
                    </View>
                    <View style={styles.flex}>
                      <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{z.label}</Text>
                      <Text style={[typography.caption, { color: colors.textMuted }]}>{who}</Text>
                    </View>
                    <Text style={[typography.caption, { color: colors.textMuted }]}>{right}</Text>
                  </Pressable>
                );
              })}
            </Card3D>
          </TourTarget>
        ) : null}
      </TourScrollView>

      {consentSheet}
      <ZonePickerSheet visible={picking} model={model} failed={mapFailed} onRetry={loadMap} onPick={pick} onClose={() => setPicking(false)} />
      <ZoneComplaintSheet
        zoneCode={complaintZone}
        zones={zones}
        topics={data.complaintTopics}
        meId={data.me.id}
        onChat={openChat}
        onClose={() => setComplaintZone(null)}
      />
    </Screen>
  );
};

const styles = StyleSheet.create({
  flex: { flex: 1 },
  content: { paddingHorizontal: spacing.screen, paddingTop: spacing.md },
  block: { marginTop: spacing.md },
  stale: { opacity: 0.6 },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  finders: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm, marginTop: spacing.md },
  // จอมือถือวางซ้อนกัน (คู่กันแล้วชื่อปุ่มโดนตัด) · จอกว้างค่อยวางคู่
  finder: { flexGrow: 1, flexBasis: 220 },
  note: { marginTop: spacing.md, padding: spacing.md, borderRadius: radii.md, overflow: 'hidden' },
  manager: { marginTop: spacing.md },
  ring: { borderWidth: 3, borderRadius: 999, padding: 1 },
  office: { marginTop: spacing.md, padding: spacing.md, borderRadius: radii.md, gap: spacing.xs },
  officeTitle: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm },
  action: { marginTop: spacing.md },
  map: { overflow: 'hidden' },
  listTitle: { paddingHorizontal: spacing.sm, paddingTop: spacing.sm, paddingBottom: spacing.xs },
  zone: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    minHeight: 60,
    paddingHorizontal: spacing.sm,
    paddingVertical: spacing.sm,
    borderRadius: radii.md,
    borderWidth: 1,
  },
  number: { width: 32, height: 32, borderRadius: 16, alignItems: 'center', justifyContent: 'center' },
});
