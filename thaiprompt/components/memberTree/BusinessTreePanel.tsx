/**
 * แท็บ "ผังผู้บริหาร" — เฉพาะสมาชิกนักธุรกิจ ลึก 20 ชั้น ต่อตามผู้แนะนำตัวจริง (เหมือนหน้าเว็บ /user/mlm/management)
 *
 * - ยังเป็นผู้บริโภค: การ์ดอัปเกรดเป็นนักธุรกิจ (เติมรหัสผู้แนะนำให้ · ถามยืนยันก่อน · กดซ้ำไม่อัปเกรดซ้ำ)
 * - เป็นนักธุรกิจแล้ว: ผู้แนะนำในผัง · ภาพรวม · แถบจำนวนนักธุรกิจ 20 ชั้น (แตะดูรายชื่อทีละหน้า) · ค้นหา
 * ไม่แสดงตัวเลขเงิน/อัตรา/สัดส่วนการแบ่ง (นโยบาย Google Play — รายละเอียดเหล่านั้นอยู่บนเว็บ)
 * ใช้แถบแนวนอนแทนรูปทรงพีระมิดของหน้าเว็บ
 */

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { ActivityIndicator, Alert, Pressable, RefreshControl, ScrollView, StyleSheet, View } from 'react-native';
import { Text, TextInput } from '@/components/ui/Text';
import {
  Button3D,
  Card3D,
  EmptyState,
  Icon,
  Pill,
  SectionHeader,
  WebsiteButton,
  resultHaptic,
  tapHaptic,
} from '@/components/ui';
import { useTheme, spacing, radii, typography, MIN_TOUCH } from '@/theme';
import {
  getBusinessLevel,
  searchBusinessTree,
  upgradeToBusiness,
  type BusinessLevelPage,
  type BusinessMember,
  type MemberTreeData,
} from '@/services/api/memberTreeApi';
import { InitialBadge, MemberRow, NoteLine, SearchField, useTreeSearch } from './TreeKit';
import { fmtCount, fmtThaiDate, tierRatio } from './memberTreeLogic';

export interface BusinessTreePanelProps {
  data: MemberTreeData;
  header: React.ReactNode;
  refreshing: boolean;
  onRefresh: () => void;
  /** อัปเกรดสำเร็จ → หน้าแม่โหลดภาพรวมใหม่ */
  onUpgraded: () => void;
}

/** หน้าเว็บที่มีรายละเอียดเงื่อนไขนักธุรกิจ (เปิดแบบล็อกอินให้) */
const WEB_DETAIL_PATH = '/user/mlm/management';

export const BusinessTreePanel: React.FC<BusinessTreePanelProps> = ({ data, header, refreshing, onRefresh, onUpgraded }) => {
  const { colors } = useTheme();
  const biz = data.business;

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
        ผังผู้บริหารนับเฉพาะนักธุรกิจ ลึก {biz.max_levels} ชั้น ต่อตามผู้แนะนำตัวจริง (ข้ามผู้บริโภคที่อยู่ระหว่างกลาง)
      </NoteLine>

      {biz.is_business ? <BusinessView data={data} /> : <UpgradeCard data={data} onUpgraded={onUpgraded} />}

      <Card3D padding={spacing.lg} shadow="sm" style={styles.gap}>
        <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>ดูเงื่อนไขและรายละเอียดเพิ่มเติมบนเว็บไซต์</Text>
        <WebsiteButton path={WEB_DETAIL_PATH} label="เปิดผังผู้บริหารบนเว็บ" size="sm" icon="globe" style={styles.webBtn} />
      </Card3D>
    </ScrollView>
  );
};

// =====================================================
// ยังเป็นผู้บริโภค → อัปเกรด
// =====================================================

const UpgradeCard: React.FC<{ data: MemberTreeData; onUpgraded: () => void }> = ({ data, onUpgraded }) => {
  const { colors } = useTheme();
  const suggested = data.business.suggested_code;
  const [code, setCode] = useState(suggested ?? '');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const busyRef = useRef(false);
  const mounted = useRef(true);

  useEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
    };
  }, []);

  const submit = async () => {
    // กดซ้ำ/กดยืนยันสองครั้ง = ส่งครั้งเดียว (เซิร์ฟเวอร์ก็กันซ้ำอีกชั้น)
    if (busyRef.current) return;
    busyRef.current = true;
    setBusy(true);
    setError(null);
    const result = await upgradeToBusiness(code);
    busyRef.current = false;
    if (!mounted.current) return;
    setBusy(false);
    if (result.success) {
      resultHaptic('success');
      Alert.alert('เรียบร้อย', result.message || 'อัปเกรดเป็นนักธุรกิจเรียบร้อย คุณอยู่ในผังผู้บริหารแล้ว');
      onUpgraded();
    } else {
      resultHaptic('error');
      setError(result.message);
    }
  };

  const confirm = () => {
    if (busyRef.current) return;
    Alert.alert(
      'อัปเกรดเป็นนักธุรกิจ?',
      `${code.trim() ? `ต่อในผังใต้รหัส ${code.trim()}` : 'ระบบจะจัดตำแหน่งในผังให้อัตโนมัติ'}\n\nอัปเกรดแล้วเปลี่ยนกลับเองในแอปไม่ได้ ต้องติดต่อทีมงาน · ผังผู้บริโภคของคุณยังอยู่เหมือนเดิม`,
      [
        { text: 'ยกเลิก', style: 'cancel' },
        { text: 'อัปเกรด', onPress: () => void submit() },
      ]
    );
  };

  return (
    <Card3D gradientBorder padding={spacing.xl} style={styles.gap}>
      <View style={styles.upHead}>
        <View style={[styles.crown, { backgroundColor: colors.goldSoft }]}>
          <Icon name="crown-simple" size={26} color={colors.goldDeep} weight="fill" />
        </View>
        <View style={styles.flex}>
          <Text style={[typography.serifSm, { color: colors.textStrong }]}>อัปเกรดเป็นนักธุรกิจ</Text>
          <Text style={[typography.caption, { color: colors.textMuted }]}>ตอนนี้คุณเป็นผู้บริโภค</Text>
        </View>
      </View>
      <Text style={[typography.body, styles.upBody, { color: colors.text }]}>
        เข้าผังผู้บริหาร เพื่อดูและจัดการสมาชิกนักธุรกิจที่ต่อจากคุณได้ลึก {data.business.max_levels} ชั้น — ผังผู้บริโภคของคุณยังอยู่เหมือนเดิม
      </Text>

      <Text style={[typography.caption, styles.label, { color: colors.textMuted }]}>รหัสนักธุรกิจที่แนะนำคุณ (ไม่บังคับ)</Text>
      <TextInput
        value={code}
        onChangeText={(t) => {
          setCode(t);
          if (error) setError(null);
        }}
        placeholder="เช่น 3FA9C21B"
        placeholderTextColor={colors.textFaint}
        autoCapitalize="characters"
        autoCorrect={false}
        maxLength={64}
        editable={!busy}
        accessibilityLabel="รหัสนักธุรกิจที่แนะนำคุณ ไม่บังคับ"
        style={[
          typography.body,
          styles.input,
          { color: colors.text, backgroundColor: colors.inset, borderColor: error ? colors.danger : colors.border },
        ]}
      />
      {error ? (
        <Text style={[typography.caption, { color: colors.danger }]}>{error}</Text>
      ) : (
        <Text style={[typography.caption, { color: colors.textMuted }]}>
          {suggested
            ? 'ระบบเติมรหัสนักธุรกิจที่แนะนำคุณไว้ให้แล้ว (ตามผู้แนะนำตัวจริง) · ลบออกได้ ระบบจะจัดตำแหน่งในผังให้อัตโนมัติ'
            : 'ไม่ใส่รหัส ระบบจะจัดตำแหน่งในผังให้อัตโนมัติ'}
        </Text>
      )}

      <Button3D
        title="อัปเกรดเป็นนักธุรกิจ"
        icon="crown-simple"
        loading={busy}
        loadingText="กำลังอัปเกรด…"
        disabled={busy}
        fullWidth
        onPress={confirm}
        style={styles.upBtn}
      />
    </Card3D>
  );
};

// =====================================================
// เป็นนักธุรกิจแล้ว → ผู้แนะนำ · ภาพรวม · 20 ชั้น · ค้นหา
// =====================================================

const BusinessView: React.FC<{ data: MemberTreeData }> = ({ data }) => {
  const { colors } = useTheme();
  const biz = data.business;
  const filled = biz.levels.filter((l) => l.count > 0).length;
  const max = useMemo(() => Math.max(0, ...biz.levels.map((l) => l.count)), [biz.levels]);

  // ---------- รายชื่อรายชั้น ----------
  const [open, setOpen] = useState<number | null>(null);
  const [page, setPage] = useState<BusinessLevelPage | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const seq = useRef(0);
  const mounted = useRef(true);

  useEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
    };
  }, []);

  const fetchLevel = useCallback(async (level: number, p: number) => {
    const my = ++seq.current;
    setLoading(true);
    setError(null);
    const result = await getBusinessLevel(level, p);
    if (!mounted.current || my !== seq.current) return;
    if (result.success) {
      setPage(result.data);
    } else {
      setPage(null);
      setError(result.message);
    }
    setLoading(false);
  }, []);

  const toggle = (level: number) => {
    tapHaptic();
    if (open === level) {
      seq.current++;
      setOpen(null);
      setLoading(false);
      return;
    }
    setOpen(level);
    setPage(null);
    fetchLevel(level, 1);
  };

  // ---------- ค้นหา ----------
  const search = useTreeSearch<BusinessMember & { level: number }>(searchBusinessTree);

  return (
    <>
      {/* ผู้แนะนำในผังผู้บริหาร + ภาพรวม */}
      <Card3D padding={spacing.lg} style={styles.gap}>
        <SectionHeader title="ผู้แนะนำในผังผู้บริหาร" />
        {biz.parent ? (
          <View style={styles.person}>
            <InitialBadge name={biz.parent.name} type="business" size={44} />
            <View style={styles.flex}>
              <Text numberOfLines={1} style={[typography.bodyStrong, { color: colors.textStrong }]}>
                {biz.parent.name || '-'}
              </Text>
              <Text style={[typography.caption, { color: colors.textMuted }]}>รหัสสมาชิก {biz.parent.member_code || '-'}</Text>
            </View>
          </View>
        ) : (
          <Text style={[typography.body, { color: colors.textMuted }]}>คุณอยู่บนสุดของผังผู้บริหาร</Text>
        )}

        <View style={[styles.statRows, { borderTopColor: colors.divider }]}>
          <StatLine label="นักธุรกิจในผังของคุณ" value={`${fmtCount(biz.total_downline)} คน`} />
          <StatLine label="ชั้นที่มีนักธุรกิจ" value={`${filled} / ${biz.max_levels}`} />
          <StatLine label="เป็นนักธุรกิจตั้งแต่" value={fmtThaiDate(data.me.business_since)} />
        </View>
      </Card3D>

      {/* แถบ 20 ชั้น */}
      <Card3D padding={spacing.lg} style={styles.gap}>
        <SectionHeader title={`นักธุรกิจแต่ละชั้น (${biz.max_levels} ชั้น)`} subtitle="แตะชั้นเพื่อดูรายชื่อ" />
        {biz.total_downline === 0 && (
          <Text style={[typography.caption, styles.pad, { color: colors.textMuted }]}>
            ยังไม่มีนักธุรกิจในผังของคุณ — เมื่อคนที่คุณแนะนำอัปเกรดเป็นนักธุรกิจ จะแสดงที่นี่
          </Text>
        )}
        {biz.levels.map((lv) => {
          const has = lv.count > 0;
          const isOpen = open === lv.level;
          return (
            <View key={lv.level}>
              <Pressable
                onPress={() => toggle(lv.level)}
                disabled={!has}
                accessibilityRole="button"
                accessibilityState={{ expanded: isOpen, disabled: !has }}
                accessibilityLabel={`ชั้น ${lv.level} มีนักธุรกิจ ${lv.count} คน`}
                style={({ pressed }) => [styles.tier, pressed && { opacity: 0.7 }]}
              >
                <Text style={[typography.caption, styles.tierLabel, { color: has ? colors.textStrong : colors.textFaint }]}>
                  ชั้น {lv.level}
                </Text>
                <View style={[styles.tierTrack, { backgroundColor: colors.inset }]}>
                  {has && (
                    <View
                      style={[
                        styles.tierFill,
                        {
                          width: `${Math.round(tierRatio(lv.count, max) * 100)}%`,
                          backgroundColor: isOpen ? colors.gold : colors.goldSoft,
                          borderColor: colors.gold,
                        },
                      ]}
                    />
                  )}
                </View>
                <Text style={[typography.caption, styles.tierCount, { color: has ? colors.textStrong : colors.textFaint }]}>
                  {has ? `${fmtCount(lv.count)} คน` : '—'}
                </Text>
                {has ? (
                  <Icon name={isOpen ? 'caret-up' : 'caret-down'} size={14} color={colors.textFaint} />
                ) : (
                  <View style={styles.caretSpace} />
                )}
              </Pressable>

              {isOpen && (
                <View style={[styles.levelList, { borderColor: colors.divider }]}>
                  {loading ? (
                    <ActivityIndicator color={colors.gold} style={styles.loader} />
                  ) : error ? (
                    <EmptyState compact variant="error" message={error} onAction={() => fetchLevel(lv.level, 1)} />
                  ) : page && page.level === lv.level ? (
                    <>
                      {page.data.map((m, i) => (
                        <BusinessRow key={`${m.member_code}-${i}`} member={m} index={(page.page - 1) * page.per_page + i + 1} />
                      ))}
                      {page.last_page > 1 && (
                        <View style={styles.pager}>
                          <Button3D
                            title="ก่อนหน้า"
                            variant="secondary"
                            size="sm"
                            disabled={page.page <= 1}
                            onPress={() => fetchLevel(lv.level, page.page - 1)}
                          />
                          <Text style={[typography.caption, { color: colors.textMuted }]}>
                            หน้า {page.page} / {page.last_page}
                          </Text>
                          <Button3D
                            title="ถัดไป"
                            variant="secondary"
                            size="sm"
                            disabled={page.page >= page.last_page}
                            onPress={() => fetchLevel(lv.level, page.page + 1)}
                          />
                        </View>
                      )}
                    </>
                  ) : null}
                </View>
              )}
            </View>
          );
        })}
      </Card3D>

      {/* ค้นหา */}
      {biz.total_downline > 0 && (
        <Card3D padding={spacing.lg} style={styles.gap}>
          <SectionHeader title="ค้นหานักธุรกิจในผัง" subtitle={`ลึก ${biz.max_levels} ชั้น`} />
          <SearchField value={search.q} onChangeText={search.onChange} busy={search.searching} />
          {search.active &&
            (search.error ? (
              <Text style={[typography.caption, styles.pad, { color: colors.danger }]}>{search.error}</Text>
            ) : !search.searching && search.hits.length === 0 ? (
              <Text style={[typography.caption, styles.pad, { color: colors.textMuted }]}>
                ไม่พบนักธุรกิจที่ตรงกับคำค้นในผังของคุณ
              </Text>
            ) : (
              search.hits.map((m, i) => <BusinessRow key={`s-${m.member_code}-${i}`} member={m} level={m.level} />)
            ))}
        </Card3D>
      )}
    </>
  );
};

const StatLine: React.FC<{ label: string; value: string }> = ({ label, value }) => {
  const { colors } = useTheme();
  return (
    <View style={styles.statLine}>
      <Text style={[typography.body, styles.flex, { color: colors.textMuted }]}>{label}</Text>
      <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{value}</Text>
    </View>
  );
};

const BusinessRow: React.FC<{ member: BusinessMember; index?: number; level?: number }> = ({ member, index, level }) => {
  const parts = [
    index ? `#${index}` : null,
    member.member_code,
    level ? `ชั้น ${level}` : null,
    `เป็นนักธุรกิจเมื่อ ${fmtThaiDate(member.business_since)}`,
  ].filter(Boolean);
  return (
    <View>
      <MemberRow name={member.name} type="business" meta={parts.join(' · ')} />
      {member.status && member.status !== 'active' ? (
        <Pill label="ไม่ได้ใช้งาน" tone="neutral" style={styles.inactive} />
      ) : null}
    </View>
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
  pad: { paddingVertical: spacing.sm },
  loader: { marginVertical: spacing.md },
  webBtn: { marginTop: spacing.md, alignSelf: 'flex-start' },
  upHead: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  crown: {
    width: 52,
    height: 52,
    borderRadius: 26,
    alignItems: 'center',
    justifyContent: 'center',
  },
  upBody: { marginTop: spacing.md },
  label: { marginTop: spacing.lg, marginBottom: spacing.xs },
  input: {
    minHeight: MIN_TOUCH,
    paddingHorizontal: spacing.md,
    borderRadius: radii.md,
    borderWidth: 1,
    marginBottom: spacing.xs,
  },
  upBtn: { marginTop: spacing.lg },
  person: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  statRows: { marginTop: spacing.md, paddingTop: spacing.sm, borderTopWidth: 1 },
  statLine: { flexDirection: 'row', alignItems: 'center', paddingVertical: spacing.xs },
  tier: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    minHeight: MIN_TOUCH,
  },
  tierLabel: { width: 48 },
  tierTrack: {
    flex: 1,
    height: 14,
    borderRadius: 7,
    overflow: 'hidden',
  },
  tierFill: {
    height: '100%',
    borderRadius: 7,
    borderWidth: 1,
  },
  tierCount: { width: 64, textAlign: 'right' },
  caretSpace: { width: 14 },
  levelList: {
    marginBottom: spacing.sm,
    paddingLeft: spacing.sm,
    borderLeftWidth: 2,
  },
  pager: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    marginTop: spacing.sm,
  },
  inactive: { alignSelf: 'flex-start', marginLeft: 56, marginTop: -spacing.xs, marginBottom: spacing.xs },
});
