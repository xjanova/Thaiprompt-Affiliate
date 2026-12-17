/**
 * แท็บ "ผังผู้บริโภค" — สมาชิกทุกคนที่สมัครต่อจากคุณ ลึก 5 ชั้น (เหมือนหน้าเว็บ /user/mlm/genealogy)
 *
 * - วงแหวน 5 ชั้น แตะจุดดูชื่อ/รหัส/ชั้น แล้วเปิดเส้นทางในผังได้
 * - จำนวนสมาชิกแต่ละชั้น
 * - ไล่ดูทีละชั้น: แถบเส้นทาง (กดย้อนได้) + รายชื่อของชั้นที่กำลังดู · ค้นหาชื่อ/รหัส แล้วพาไปหาคนนั้น
 * ไม่แสดงตัวเลขเงิน/คะแนน/สถานะรักษายอด (นโยบาย Google Play — รายละเอียดเหล่านั้นอยู่บนเว็บ)
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Pressable, RefreshControl, ScrollView, StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, EmptyState, Icon, SectionHeader, tapHaptic } from '@/components/ui';
import { useTheme, spacing, radii, typography } from '@/theme';
import {
  getTreeChildren,
  searchConsumerTree,
  type MemberTreeData,
  type TreeChild,
  type TreeChildrenPage,
  type TreeMember,
  type TreeSearchHit,
} from '@/services/api/memberTreeApi';
import { MemberRings } from './MemberRings';
import { MemberRow, NoteLine, SearchField, TypeTag, useTreeSearch } from './TreeKit';
import { fmtCount } from './memberTreeLogic';

export interface ConsumerTreePanelProps {
  data: MemberTreeData;
  header: React.ReactNode;
  meAvatar?: string | null;
  refreshing: boolean;
  onRefresh: () => void;
  /** เปลี่ยนค่า = โหลดรายชื่อชั้น 1 ใหม่ (หลังดึงรีเฟรช) */
  reloadToken: number;
  onOpenPath: (code: string) => void;
  onInvite: () => void;
}

export const ConsumerTreePanel: React.FC<ConsumerTreePanelProps> = ({
  data,
  header,
  meAvatar,
  refreshing,
  onRefresh,
  reloadToken,
  onOpenPath,
  onInvite,
}) => {
  const { colors } = useTheme();
  const tree = data.consumer;

  // ---------- วงแหวน ----------
  const [selected, setSelected] = useState<TreeMember | null>(null);

  // ---------- ไล่ดูทีละชั้น ----------
  const [cols, setCols] = useState<TreeChildrenPage[]>([]);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [hitCode, setHitCode] = useState<string | null>(null);
  const seq = useRef(0);
  const mounted = useRef(true);

  useEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
    };
  }, []);

  /** โหลดรายชื่อตามเส้นทาง (null = ชั้น 1 ของฉัน) แล้วแทนทั้งชุด — กดซ้ำเร็วๆ คำตอบเก่าถูกทิ้ง */
  const loadChain = useCallback(async (codes: Array<string | null>, highlight: string | null = null) => {
    const my = ++seq.current;
    setLoading(true);
    setError(null);
    const out: TreeChildrenPage[] = [];
    for (const code of codes) {
      const result = await getTreeChildren(code);
      if (!mounted.current || my !== seq.current) return;
      if (!result.success) {
        setError(result.message);
        break;
      }
      out.push(result.data);
    }
    if (out.length > 0) setCols(out);
    setHitCode(highlight);
    setLoading(false);
  }, []);

  useEffect(() => {
    loadChain([null]);
  }, [loadChain, reloadToken]);

  /** กดคนที่มีคนต่อ = ลงไปดูชั้นถัดไป */
  const expand = useCallback(
    async (index: number, member: TreeChild) => {
      tapHaptic();
      const my = ++seq.current;
      setLoading(true);
      setError(null);
      const result = await getTreeChildren(member.code);
      if (!mounted.current || my !== seq.current) return;
      if (result.success) {
        setCols((prev) => [...prev.slice(0, index + 1), result.data]);
        setHitCode(null);
      } else {
        setError(result.message);
      }
      setLoading(false);
    },
    []
  );

  /** กดแถบเส้นทาง = ย้อนกลับไปชั้นนั้น */
  const cut = (index: number) => {
    seq.current++; // ทิ้งคำขอที่ค้างอยู่
    setLoading(false);
    setError(null);
    setCols((prev) => prev.slice(0, index + 1));
  };

  // ---------- ค้นหา ----------
  const search = useTreeSearch<TreeSearchHit>(searchConsumerTree);

  const openHit = (hit: TreeSearchHit) => {
    search.clear();
    // เส้นทาง: ชั้น 1 ของฉัน → ...แม่ของคนนั้น แล้วไฮไลต์คนนั้นในรายชื่อ
    loadChain([null, ...hit.path.slice(0, -1)], hit.code);
  };

  const current = cols[cols.length - 1];
  const empty = tree.team_total === 0;

  return (
    <ScrollView
      style={styles.flex}
      contentContainerStyle={styles.content}
      showsVerticalScrollIndicator={false}
      keyboardShouldPersistTaps="handled"
      refreshControl={<RefreshControl refreshing={refreshing} onRefresh={onRefresh} tintColor={colors.gold} colors={[colors.gold]} />}
    >
      {header}

      <NoteLine style={styles.gap}>
        ผังผู้บริโภคนับสมาชิกทุกคนที่สมัครต่อจากคุณ ลึก {tree.max_levels} ชั้น · แตะจุดหรือชื่อเพื่อดูเส้นทางในผัง
      </NoteLine>

      {/* ---------- วงแหวน ---------- */}
      <Card3D padding={spacing.lg} style={styles.gap}>
        <SectionHeader title={`สมาชิกรอบตัวคุณ ${tree.max_levels} ชั้น`} subtitle={`รวม ${fmtCount(tree.team_total)} คน`} />
        {empty ? (
          <EmptyState
            compact
            art="gift"
            title="ยังไม่มีสมาชิกในผัง"
            message="แชร์รหัสแนะนำให้เพื่อน เมื่อเพื่อนสมัครแล้วจะแสดงที่นี่"
            actionLabel="ชวนเพื่อน"
            onAction={onInvite}
          />
        ) : (
          <>
            <MemberRings
              rings={tree.rings}
              meName={data.me.name}
              meAvatar={meAvatar}
              selectedCode={selected?.code}
              onSelect={(m) => {
                tapHaptic();
                setSelected(m);
              }}
            />
            {selected ? (
              <View style={[styles.pop, { backgroundColor: colors.surface, borderColor: colors.border }]}>
                <View style={styles.popHead}>
                  <Text numberOfLines={1} style={[typography.bodyStrong, styles.flex, { color: colors.textStrong }]}>
                    {selected.name}
                  </Text>
                  <TypeTag type={selected.type} />
                  <Pressable
                    onPress={() => setSelected(null)}
                    hitSlop={12}
                    accessibilityRole="button"
                    accessibilityLabel="ปิด"
                  >
                    <Icon name="x" size={18} color={colors.textMuted} />
                  </Pressable>
                </View>
                <Text style={[typography.caption, { color: colors.textMuted }]}>
                  รหัส {selected.code} · ชั้น {selected.level}
                </Text>
                <Button3D
                  title="ดูเส้นทางในผัง"
                  icon="path"
                  variant="secondary"
                  size="sm"
                  onPress={() => onOpenPath(selected.code)}
                  style={styles.popBtn}
                />
              </View>
            ) : (
              <Text style={[typography.caption, styles.center, { color: colors.textFaint }]}>
                แตะจุดเพื่อดูสมาชิก · วงละไม่เกิน {tree.ring_sample} คน ดูครบทุกคนได้ที่ "ไล่ดูทีละชั้น"
              </Text>
            )}
            <View style={styles.legend}>
              <View style={styles.legendItem}>
                <View style={[styles.dot, { backgroundColor: colors.info }]} />
                <Text style={[typography.micro, { color: colors.textMuted }]}>ผู้บริโภค</Text>
              </View>
              <View style={styles.legendItem}>
                <View style={[styles.dot, { backgroundColor: colors.gold }]} />
                <Text style={[typography.micro, { color: colors.textMuted }]}>นักธุรกิจ</Text>
              </View>
            </View>
          </>
        )}
      </Card3D>

      {/* ---------- จำนวนต่อชั้น ---------- */}
      <View style={[styles.levels, styles.gap]}>
        {tree.level_counts.map((lv) => (
          <View key={lv.level} style={[styles.levelBox, { backgroundColor: colors.card, borderColor: colors.border }]}>
            <Text style={[typography.micro, { color: colors.textMuted }]}>ชั้น {lv.level}</Text>
            <Text style={[typography.h3, { color: colors.textStrong }]}>{fmtCount(lv.count)}</Text>
          </View>
        ))}
      </View>

      {/* ---------- ไล่ดูทีละชั้น + ค้นหา ---------- */}
      {!empty && (
        <Card3D padding={spacing.lg} style={styles.gap}>
          <SectionHeader title="ไล่ดูทีละชั้น" subtitle={`สูงสุด ${tree.max_levels} ชั้น`} />
          <SearchField value={search.q} onChangeText={search.onChange} busy={search.searching} style={styles.searchGap} />

          {search.active ? (
            <View>
              {search.error ? (
                <Text style={[typography.caption, { color: colors.danger }]}>{search.error}</Text>
              ) : !search.searching && search.hits.length === 0 ? (
                <Text style={[typography.caption, styles.pad, { color: colors.textMuted }]}>
                  ไม่พบสมาชิกที่ตรงกับคำค้นในผังผู้บริโภค {tree.max_levels} ชั้นของคุณ
                </Text>
              ) : (
                search.hits.map((h) => (
                  <MemberRow
                    key={`hit-${h.code}`}
                    name={h.name}
                    type={h.type}
                    meta={`${h.code} · ชั้น ${h.level}`}
                    chevron
                    onPress={() => openHit(h)}
                    onPath={() => onOpenPath(h.code)}
                    accessibilityLabel={`${h.name} ชั้น ${h.level} แตะเพื่อไปที่รายชื่อ`}
                  />
                ))
              )}
            </View>
          ) : (
            <>
              {/* แถบเส้นทาง */}
              <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.crumbs}>
                {cols.map((c, i) => {
                  const last = i === cols.length - 1;
                  return (
                    <View key={`crumb-${i}-${c.owner.code}`} style={styles.crumbItem}>
                      {i > 0 && <Icon name="caret-right" size={12} color={colors.textFaint} />}
                      <Pressable
                        onPress={() => cut(i)}
                        disabled={last}
                        accessibilityRole="button"
                        accessibilityLabel={i === 0 ? 'กลับไปชั้น 1' : `กลับไปที่ ${c.owner.name}`}
                        style={[
                          styles.crumb,
                          { borderColor: last ? colors.gold : colors.border, backgroundColor: last ? colors.goldSoft : colors.surface },
                        ]}
                      >
                        <Text numberOfLines={1} style={[typography.caption, { color: last ? colors.goldDeep : colors.text }]}>
                          {i === 0 ? 'ฉัน (ชั้น 1)' : `${c.owner.name} (ชั้น ${c.level})`}
                        </Text>
                      </Pressable>
                    </View>
                  );
                })}
              </ScrollView>

              {error ? (
                <EmptyState compact variant="error" message={error} onAction={() => loadChain([null])} />
              ) : null}

              {current ? (
                <>
                  <Text style={[typography.caption, styles.pad, { color: colors.textMuted }]}>
                    ชั้น {current.level} · {cols.length === 1 ? 'แนะนำโดยตรง' : `ต่อจาก ${current.owner.name}`} ·{' '}
                    {fmtCount(current.total)} คน
                    {current.total > current.members.length
                      ? ` (แสดง ${fmtCount(current.members.length)} คนแรก ใช้ช่องค้นหาหาคนที่เหลือ)`
                      : ''}
                  </Text>
                  {current.members.length === 0 ? (
                    <Text style={[typography.caption, styles.pad, { color: colors.textFaint }]}>ยังไม่มีสมาชิก</Text>
                  ) : (
                    current.members.map((m) => (
                      <MemberRow
                        key={`m-${m.code}`}
                        name={m.name}
                        type={m.type}
                        meta={`${m.code} · ชั้น ${m.level}`}
                        hint={m.expandable ? `มีคนสมัครต่ออีก ${fmtCount(m.children)} คน` : undefined}
                        highlighted={hitCode === m.code}
                        chevron={m.expandable}
                        onPress={() => (m.expandable ? expand(cols.length - 1, m) : onOpenPath(m.code))}
                        onPath={() => onOpenPath(m.code)}
                        accessibilityLabel={
                          m.expandable ? `${m.name} แตะเพื่อดูชั้นถัดไป` : `${m.name} แตะเพื่อดูเส้นทางในผัง`
                        }
                      />
                    ))
                  )}
                </>
              ) : null}

              {loading && <ActivityIndicator color={colors.gold} style={styles.loader} />}
            </>
          )}
        </Card3D>
      )}
    </ScrollView>
  );
};

const styles = StyleSheet.create({
  flex: { flex: 1, minWidth: 0 },
  content: {
    paddingHorizontal: spacing.screen,
    paddingTop: spacing.md,
    paddingBottom: spacing.xxxl * 2,
  },
  gap: { marginBottom: spacing.lg },
  searchGap: { marginBottom: spacing.md },
  pad: { paddingVertical: spacing.sm },
  center: { textAlign: 'center', marginTop: spacing.sm },
  loader: { marginVertical: spacing.md },
  pop: {
    marginTop: spacing.md,
    padding: spacing.md,
    borderRadius: radii.md,
    borderWidth: 1,
    gap: spacing.xs,
  },
  popHead: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
  },
  popBtn: {
    marginTop: spacing.sm,
    alignSelf: 'flex-start',
  },
  legend: {
    flexDirection: 'row',
    justifyContent: 'center',
    gap: spacing.lg,
    marginTop: spacing.md,
  },
  legendItem: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.xs,
  },
  dot: {
    width: 10,
    height: 10,
    borderRadius: 5,
  },
  levels: {
    flexDirection: 'row',
    gap: spacing.sm,
  },
  levelBox: {
    flex: 1,
    alignItems: 'center',
    paddingVertical: spacing.sm,
    borderRadius: radii.md,
    borderWidth: 1,
  },
  crumbs: {
    alignItems: 'center',
    gap: spacing.xs,
    paddingBottom: spacing.sm,
  },
  crumbItem: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.xs,
  },
  crumb: {
    maxWidth: 180,
    minHeight: 36,
    justifyContent: 'center',
    paddingHorizontal: spacing.md,
    borderRadius: radii.pill,
    borderWidth: 1,
  },
});
