/**
 * แท็บ "รายชื่อ" — สมาชิกในผังผู้บริโภค 5 ชั้นทั้งหมด (เหมือนหน้าเว็บ /user/mlm/team)
 *
 * กรองผู้บริโภค/นักธุรกิจ · ค้นหาชื่อหรือรหัส · เลื่อนลงโหลดเพิ่มทีละ 20 คน · แตะชื่อ = ดูเส้นทางในทั้งสองผัง
 * ไม่แสดงอีเมล/เบอร์/ตัวเลขเงินของสมาชิกคนอื่น
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, FlatList, RefreshControl, StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Chip, EmptyState } from '@/components/ui';
import { useTheme, spacing, typography } from '@/theme';
import {
  getTreeMembers,
  type MemberFilter,
  type MemberListItem,
  type MemberListPage,
  type MemberTreeData,
} from '@/services/api/memberTreeApi';
import { MemberRow, NoteLine, SearchField } from './TreeKit';
import { fmtCount, fmtThaiDate } from './memberTreeLogic';

export interface MemberListPanelProps {
  data: MemberTreeData;
  header: React.ReactNode;
  /** ดึงรีเฟรช: หน้าแม่โหลดภาพรวมใหม่ + แผงนี้โหลดหน้าแรกใหม่ */
  onRefresh: () => void;
  refreshing: boolean;
  reloadToken: number;
  onOpenPath: (code: string) => void;
  onInvite: () => void;
}

const FILTERS: Array<{ key: MemberFilter; label: string }> = [
  { key: 'all', label: 'ทั้งหมด' },
  { key: 'consumer', label: 'ผู้บริโภค' },
  { key: 'business', label: 'นักธุรกิจ' },
];

export const MemberListPanel: React.FC<MemberListPanelProps> = ({
  data,
  header,
  onRefresh,
  refreshing,
  reloadToken,
  onOpenPath,
  onInvite,
}) => {
  const { colors } = useTheme();
  const [filter, setFilter] = useState<MemberFilter>('all');
  const [q, setQ] = useState('');
  const [items, setItems] = useState<MemberListItem[]>([]);
  const [counts, setCounts] = useState<MemberListPage['type_counts'] | null>(null);
  const [pageInfo, setPageInfo] = useState<MemberListPage['pagination'] | null>(null);
  const [loading, setLoading] = useState(false);
  const [loadingMore, setLoadingMore] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const seq = useRef(0);
  const mounted = useRef(true);
  const debounce = useRef<ReturnType<typeof setTimeout> | null>(null);
  // ตัวกรองล่าสุด (debounce อ่านจากที่นี่ ไม่ใช้ค่าที่ค้างใน closure ตอนพิมพ์)
  const filterRef = useRef<MemberFilter>(filter);
  filterRef.current = filter;
  // ตัวกรอง + คำค้นของรายการที่แสดงอยู่ — โหลดหน้าถัดไปต้องใช้ชุดนี้ ไม่ใช่คำที่กำลังพิมพ์
  const shown = useRef<{ filter: MemberFilter; q: string }>({ filter: 'all', q: '' });

  useEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
      if (debounce.current) clearTimeout(debounce.current);
    };
  }, []);

  /** โหลดหน้า page (1 = เริ่มใหม่แทนรายการเดิม) — เปลี่ยนตัวกรอง/คำค้นระหว่างโหลด คำตอบเก่าถูกทิ้ง */
  const load = useCallback(async (nextFilter: MemberFilter, nextQ: string, page: number) => {
    const my = ++seq.current;
    if (page === 1) setLoading(true);
    else setLoadingMore(true);
    setError(null);
    const result = await getTreeMembers({ type: nextFilter, q: nextQ, page });
    if (!mounted.current || my !== seq.current) return;
    if (result.success) {
      if (page === 1) shown.current = { filter: nextFilter, q: nextQ };
      setItems((prev) => {
        if (page === 1) return result.data.items;
        // มีคนสมัครใหม่ระหว่างเลื่อน = แถวเลื่อนข้ามหน้า → ตัดตัวซ้ำ (key ของรายการต้องไม่ซ้ำ)
        const seen = new Set(prev.map((i) => i.code));
        return [...prev, ...result.data.items.filter((i) => !seen.has(i.code))];
      });
      setCounts(result.data.type_counts);
      setPageInfo(result.data.pagination);
    } else {
      setError(result.message);
    }
    setLoading(false);
    setLoadingMore(false);
  }, []);

  // ตัวกรองเปลี่ยน / ดึงรีเฟรช → โหลดหน้าแรกทันที
  useEffect(() => {
    load(filter, q, 1);
    // q โหลดผ่าน debounce ด้านล่าง
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [filter, reloadToken, load]);

  const onChangeQ = (text: string) => {
    setQ(text);
    if (debounce.current) clearTimeout(debounce.current);
    const term = text.trim();
    // พิมพ์ 1 ตัวอักษรยังไม่ค้น (เซิร์ฟเวอร์กรองเมื่อ ≥ 2) — ลบจนว่างโหลดรายการเต็มกลับมา
    if (term.length === 1) return;
    debounce.current = setTimeout(() => load(filterRef.current, text, 1), 400);
  };

  const loadMore = () => {
    if (loading || loadingMore || error || !pageInfo || pageInfo.current_page >= pageInfo.last_page) return;
    load(shown.current.filter, shown.current.q, pageInfo.current_page + 1);
  };

  const direct = data.direct;
  const filtered = filter !== 'all' || q.trim().length >= 2;

  const listHeader = (
    <View>
      {header}
      <NoteLine style={styles.gap}>
        แตะชื่อสมาชิกเพื่อดูเส้นทางของเขาในทั้งสองผัง — ผังผู้บริโภคนับทุกคน · ผังผู้บริหารนับเฉพาะนักธุรกิจ
      </NoteLine>
      <Text style={[typography.caption, styles.gapSm, { color: colors.textMuted }]}>
        แนะนำโดยตรง {fmtCount(direct.total)} คน · ใช้งานอยู่ {fmtCount(direct.active)} · สมัครเดือนนี้ {fmtCount(direct.this_month)}
      </Text>
      <SearchField value={q} onChangeText={onChangeQ} busy={loading && items.length > 0} style={styles.gapSm} />
      <View style={[styles.filters, styles.gap]}>
        {FILTERS.map((f) => (
          <Chip
            key={f.key}
            label={f.label}
            count={counts ? counts[f.key] : undefined}
            selected={filter === f.key}
            tone={f.key === 'business' ? 'gold' : f.key === 'consumer' ? 'info' : 'neutral'}
            onPress={() => setFilter(f.key)}
            accessibilityLabel={`แสดง${f.label}`}
          />
        ))}
      </View>
      {error && items.length > 0 ? (
        <Text style={[typography.caption, styles.gapSm, { color: colors.danger }]}>{error}</Text>
      ) : null}
    </View>
  );

  const renderItem = ({ item }: { item: MemberListItem }) => {
    const meta = [
      item.code,
      item.level ? `ชั้น ${item.level}` : null,
      item.referrer ? `ผู้แนะนำ: ${item.referrer}` : null,
      `สมัคร ${fmtThaiDate(item.joined_at)}`,
    ].filter(Boolean);
    return (
      <MemberRow
        name={item.name}
        type={item.type}
        meta={meta.join(' · ')}
        chevron
        onPress={() => onOpenPath(item.code)}
        accessibilityLabel={`${item.name} แตะเพื่อดูเส้นทางในผัง`}
      />
    );
  };

  const empty = loading ? (
    <ActivityIndicator color={colors.gold} style={styles.loader} />
  ) : error ? (
    <EmptyState compact variant="error" message={error} onAction={() => load(filter, q, 1)} />
  ) : filtered ? (
    <EmptyState compact title="ไม่พบสมาชิกตามเงื่อนไข" message="ลองเปลี่ยนคำค้นหรือตัวกรอง" />
  ) : (
    <EmptyState
      compact
      art="gift"
      title="ยังไม่มีสมาชิกในผัง"
      message="แชร์รหัสแนะนำให้เพื่อน เมื่อเพื่อนสมัครแล้วรายชื่อจะแสดงที่นี่"
      actionLabel="ชวนเพื่อน"
      onAction={onInvite}
    />
  );

  return (
    <FlatList
      data={loading && items.length === 0 ? [] : items}
      keyExtractor={(item) => item.code}
      renderItem={renderItem}
      ListHeaderComponent={listHeader}
      ListEmptyComponent={empty}
      ListFooterComponent={loadingMore ? <ActivityIndicator color={colors.gold} style={styles.loader} /> : null}
      onEndReached={loadMore}
      onEndReachedThreshold={0.4}
      keyboardShouldPersistTaps="handled"
      showsVerticalScrollIndicator={false}
      contentContainerStyle={styles.content}
      refreshControl={<RefreshControl refreshing={refreshing} onRefresh={onRefresh} tintColor={colors.gold} colors={[colors.gold]} />}
    />
  );
};

const styles = StyleSheet.create({
  content: {
    paddingHorizontal: spacing.screen,
    paddingTop: spacing.md,
    paddingBottom: spacing.xxxl * 2,
  },
  gap: { marginBottom: spacing.lg },
  gapSm: { marginBottom: spacing.sm },
  loader: { marginVertical: spacing.lg },
  filters: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
  },
});
