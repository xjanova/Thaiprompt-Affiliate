/**
 * 🏅 ตู้ของขวัญ / ของแต่งเกียรติยศ — ของที่ "คนอื่นมอบให้" (ซื้อให้ตัวเองไม่ได้)
 *
 * - GET  /gifts/cosmetics                     → ของทั้งหมดในตู้ + ที่สวมอยู่ + จำนวนป้ายสูงสุด
 * - POST /gifts/cosmetics/{id}/equip|unequip  → สวม/ถอด (server คืนตู้ทั้งหมดใหม่ — ไม่ต้องเดาสถานะเอง)
 * - สีชื่อ/กรอบรูป: สวมได้ทีละชิ้น (สวมชิ้นใหม่ = แทนชิ้นเดิม) · ป้ายข้างชื่อ: สวมได้ไม่เกิน limits.max_badges
 * - ของมีวันหมดอายุ = สวมได้จนถึงวันนั้น · ถาวร = เก็บไว้เลือกสวมเมื่อไหร่ก็ได้
 * - หมดอายุ/ถูกเพิกถอน = แสดงเป็นสีจาง ถอดได้แต่สวมไม่ได้
 * - โหลดครั้งแรกแสดงตัวหมุน · ดึงลงรีเฟรชไม่กระพริบทั้งหน้า · กดซ้ำระหว่างรอไม่ยิงซ้ำ · ออกจากหน้าระหว่างรอ = ไม่ setState
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, StyleSheet, View } from 'react-native';
import { Button3D, Card3D, EmptyState, Pill, Screen, SectionHeader, resultHaptic } from '@/components/ui';
import { Text } from '@/components/ui/Text';
import { CosmeticBadge, DecoratedName, FramedAvatar } from '@/components/gifts';
import { PersonAvatar } from '@/components/people/PersonAvatar';
import { useAuthStore } from '@/stores/authStore';
import { isFeatureEnabled } from '@/config/appConfig';
import { useTheme, radii, spacing, typography } from '@/theme';
import {
  cosmeticKindLabel,
  equipCosmetic,
  getCosmeticInventory,
  unequipCosmetic,
  type CosmeticInventory,
  type CosmeticKind,
  type OwnedCosmetic,
} from '@/services/api/giftsApi';

const KIND_ORDER: CosmeticKind[] = ['name_color', 'badge', 'frame'];

/** "ถาวร" / "ใช้ได้ถึง 20 ม.ค. 70" / "หมดอายุแล้ว" / "ถูกเพิกถอน" */
const statusText = (c: OwnedCosmetic): string => {
  if (c.revoked) return 'ถูกเพิกถอน';
  if (c.expired) return 'หมดอายุแล้ว';
  if (c.permanent || !c.expires_at) return 'ถาวร';
  const t = Date.parse(c.expires_at);
  if (Number.isNaN(t)) return 'มีวันหมดอายุ';
  return `ใช้ได้ถึง ${new Date(t).toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: '2-digit' })}`;
};

function GiftWardrobeScreenContent() {
  const { colors } = useTheme();
  const user = useAuthStore((s) => s.user);
  const [data, setData] = useState<CosmeticInventory | null>(null);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [note, setNote] = useState<string | null>(null);
  const [busyId, setBusyId] = useState<number | null>(null);
  const mounted = useRef(true);
  const busyRef = useRef(false);

  useEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
    };
  }, []);

  const load = useCallback(async (isRefresh = false) => {
    if (isRefresh) setRefreshing(true);
    const res = await getCosmeticInventory();
    if (!mounted.current) return;
    setLoading(false);
    setRefreshing(false);
    if (res.success) {
      setData(res.data);
      setError(null);
    } else {
      setError(res.message);
    }
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  const toggle = async (c: OwnedCosmetic) => {
    if (busyRef.current) return;
    busyRef.current = true;
    setBusyId(c.id);
    setNote(null);
    const res = c.equipped ? await unequipCosmetic(c.id) : await equipCosmetic(c.id);
    busyRef.current = false;
    if (!mounted.current) return;
    setBusyId(null);
    if (res.success) {
      setData(res.data);
      resultHaptic('success');
      return;
    }
    resultHaptic('error');
    setNote(res.message);
    // ของหมดอายุ/ถูกเพิกถอนระหว่างเปิดหน้า → โหลดตู้ใหม่ให้ตรงกับ server
    if (res.code === 'COSMETIC_EXPIRED' || res.code === 'NOT_FOUND' || res.code === 'NOT_ELIGIBLE') void load(true);
  };

  const equipped = data?.equipped ?? null;
  const displayName = user?.name || 'ชื่อของคุณ';
  const badgeCount = equipped?.badges.length ?? 0;

  const renderPreview = (c: OwnedCosmetic) => {
    if (c.kind === 'name_color') {
      return (
        <DecoratedName
          name={displayName}
          cosmetics={{ name_color: c, badges: [], frame: null }}
          style={[typography.bodyStrong, { color: colors.textStrong }]}
        />
      );
    }
    if (c.kind === 'badge') return <CosmeticBadge badge={c} size={34} animated={c.usable} />;
    return (
      <FramedAvatar cosmetics={{ name_color: null, badges: [], frame: c }} size={38}>
        <View style={[styles.placeholder, { backgroundColor: colors.navyFill }]}>
          <Text style={[typography.bodyStrong, { color: colors.goldLight }]}>{displayName.slice(0, 1)}</Text>
        </View>
      </FramedAvatar>
    );
  };

  return (
    <Screen
      title="ตู้ของขวัญ / ของแต่ง"
      subtitle="ของเกียรติยศที่คนอื่นมอบให้คุณ เลือกสวมได้เอง"
      refreshing={refreshing}
      onRefresh={() => void load(true)}
    >
      {loading ? (
        <ActivityIndicator style={styles.loader} color={colors.gold} />
      ) : (
        <View style={styles.stack}>
          {!!error && !data && (
            <Card3D contentStyle={styles.card}>
              <Text style={[typography.bodySm, { color: colors.danger }]}>{error}</Text>
              <Button3D title="ลองใหม่" icon="arrows-clockwise" size="sm" variant="secondary" onPress={() => load()} />
            </Card3D>
          )}

          {/* ตัวอย่างหน้าตาที่คนอื่นเห็น */}
          {!!data && (
            <Card3D gradientBorder contentStyle={styles.card}>
              <SectionHeader title="คนอื่นเห็นคุณแบบนี้" subtitle="ในคอมเมนต์ไลฟ์ การ์ดไรเดอร์ และหัวร้าน" />
              <View style={styles.previewRow}>
                <PersonAvatar uri={user?.avatar} name={displayName} size={60} frame={equipped?.frame} />
                <View style={styles.flex}>
                  <DecoratedName
                    name={displayName}
                    cosmetics={equipped}
                    style={[typography.h3, { color: colors.textStrong }]}
                    badgeSize={22}
                  />
                  <Text style={[typography.caption, { color: colors.textMuted }]}>
                    ป้ายข้างชื่อ {badgeCount}/{data.limits.max_badges} อัน
                  </Text>
                </View>
              </View>
            </Card3D>
          )}

          {!!note && (
            <View style={[styles.note, { backgroundColor: colors.dangerSoft }]} accessibilityLiveRegion="polite">
              <Text style={[typography.caption, { color: colors.text }]}>{note}</Text>
            </View>
          )}

          {!!data && data.items.length === 0 && (
            <EmptyState
              icon="medal"
              title="ยังไม่มีของแต่งในตู้"
              message="สีชื่อ ป้ายวิบวับ และกรอบรูป เป็นเกียรติที่คนอื่นมอบให้เท่านั้น ซื้อให้ตัวเองไม่ได้ — บริการดีๆ แล้วลูกค้าจะมอบให้เอง"
            />
          )}

          {!!data &&
            KIND_ORDER.map((kind) => {
              const list = data.items.filter((c) => c.kind === kind);
              if (list.length === 0) return null;
              return (
                <Card3D key={kind} contentStyle={styles.card}>
                  <SectionHeader
                    title={cosmeticKindLabel(kind)}
                    subtitle={kind === 'badge' ? `สวมได้พร้อมกัน ${data.limits.max_badges} อัน` : 'สวมได้ทีละชิ้น — สวมชิ้นใหม่จะแทนชิ้นเดิม'}
                  />
                  {list.map((c, index) => (
                    <View
                      key={c.id}
                      style={[
                        styles.row,
                        index > 0 && { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: colors.divider },
                        !c.usable && styles.faded,
                      ]}
                    >
                      <View style={styles.preview}>{renderPreview(c)}</View>
                      <View style={styles.flex}>
                        <Text numberOfLines={1} style={[typography.bodyStrong, { color: colors.textStrong }]}>
                          {c.emoji} {c.name_th}
                        </Text>
                        <Text numberOfLines={1} style={[typography.caption, { color: colors.textMuted }]}>
                          ได้รับจาก {c.given_by}
                        </Text>
                        <View style={styles.pills}>
                          <Pill
                            size="sm"
                            label={statusText(c)}
                            tone={!c.usable ? 'neutral' : c.permanent ? 'gold' : 'info'}
                          />
                          {c.equipped && <Pill size="sm" label="สวมอยู่" tone="success" icon="check" />}
                        </View>
                      </View>
                      {(c.usable || c.equipped) && (
                        <Button3D
                          title={c.equipped ? 'ถอด' : 'สวม'}
                          size="sm"
                          variant={c.equipped ? 'secondary' : 'primary'}
                          loading={busyId === c.id}
                          disabled={busyId !== null}
                          onPress={() => toggle(c)}
                          accessibilityLabel={`${c.equipped ? 'ถอด' : 'สวม'}${cosmeticKindLabel(c.kind)} ${c.name_th}`}
                        />
                      )}
                    </View>
                  ))}
                </Card3D>
              );
            })}
        </View>
      )}
    </Screen>
  );
}

/** build Play ปิดหน้านี้ (ลิงก์จากแจ้งเตือนหรือ Eve ยังพามาถึงได้) */
export default function GiftWardrobeScreen() {
  if (!isFeatureEnabled('DIGITAL_GIFTS_ENABLED')) {
    return (
      <Screen title="ตู้ของขวัญ">
        <EmptyState title="ยังไม่มีในแอปรุ่นนี้" message="ให้ทิปไรเดอร์และร้านได้ในหน้าออเดอร์" />
      </Screen>
    );
  }
  return <GiftWardrobeScreenContent />;
}

const styles = StyleSheet.create({
  loader: { marginTop: spacing.xxxl },
  stack: { gap: spacing.lg, paddingBottom: spacing.xxxl },
  card: { padding: spacing.lg, gap: spacing.sm },
  previewRow: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.md, paddingVertical: spacing.md },
  preview: { width: 84, minHeight: 48, alignItems: 'center', justifyContent: 'center' },
  placeholder: { flex: 1, alignSelf: 'stretch', alignItems: 'center', justifyContent: 'center' },
  pills: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.xs, marginTop: 2 },
  flex: { flex: 1, gap: spacing.xxs, minWidth: 0 },
  faded: { opacity: 0.5 },
  note: { padding: spacing.md, borderRadius: radii.md },
});
