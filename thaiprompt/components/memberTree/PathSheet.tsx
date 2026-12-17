/**
 * หน้าต่างล่าง "เส้นทางในผัง" ของสมาชิกหนึ่งคน (เหมือนกล่องเส้นทางในหน้าเว็บ /user/mlm/team)
 *
 * - ผังผู้บริโภค: คุณ → … → เขา พร้อมเลขชั้นใต้คุณ
 * - ผังผู้บริหาร: เฉพาะนักธุรกิจนับชั้น · ผู้บริโภคระหว่างกลางแสดงเป็น "ข้าม"
 * เปิดคนใหม่ระหว่างโหลด คำตอบเก่าถูกทิ้ง · ปิดหน้าต่างระหว่างโหลดก็ไม่ setState หลังปิด
 */

import React, { useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Modal, Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Text } from '@/components/ui/Text';
import { EmptyState, Icon } from '@/components/ui';
import { useTheme, spacing, radii, typography } from '@/theme';
import { getMemberPath, type MemberPath } from '@/services/api/memberTreeApi';
import { InitialBadge, TypeTag } from './TreeKit';
import { typeLabel } from './memberTreeLogic';

export interface PathSheetProps {
  /** รหัสสมาชิกที่จะดู (null = ปิด) */
  code: string | null;
  onClose: () => void;
}

export const PathSheet: React.FC<PathSheetProps> = ({ code, onClose }) => {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();
  const [data, setData] = useState<MemberPath | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [retry, setRetry] = useState(0);
  const seq = useRef(0);

  useEffect(() => {
    const my = ++seq.current;
    if (!code) {
      setLoading(false);
      return;
    }
    setData(null);
    setError(null);
    setLoading(true);
    getMemberPath(code).then((result) => {
      if (my !== seq.current) return;
      if (result.success) setData(result.data);
      else setError(result.message);
      setLoading(false);
    });
    return () => {
      // เปลี่ยนคน/ปิดหน้าต่าง → คำตอบที่ค้างอยู่ไม่ต้องใช้แล้ว
      seq.current++;
    };
  }, [code, retry]);

  const mgNote = (m: MemberPath['management']): string =>
    !m.me_business
      ? 'คุณยังเป็นผู้บริโภค จึงยังไม่มีผังผู้บริหาร — อัปเกรดเป็นนักธุรกิจได้ที่แท็บผังผู้บริหาร'
      : `สมาชิกคนนี้ไม่ได้อยู่ในผังผู้บริหารของคุณ (หรือลึกเกิน 20 ชั้น)`;

  return (
    <Modal visible={!!code} transparent animationType="slide" onRequestClose={onClose} statusBarTranslucent>
      <View style={styles.root}>
        <Pressable style={[StyleSheet.absoluteFill, { backgroundColor: colors.overlay }]} onPress={onClose} accessibilityLabel="ปิด" />
        <View
          style={[
            styles.sheet,
            { backgroundColor: colors.card, borderColor: colors.border, paddingBottom: Math.max(insets.bottom, spacing.lg) },
          ]}
        >
          <View style={[styles.grabber, { backgroundColor: colors.divider }]} />
          <View style={styles.head}>
            <Icon name="path" size={20} color={colors.goldDeep} />
            <Text style={[typography.h2, styles.flex, { color: colors.textStrong }]}>เส้นทางในผัง</Text>
            <Pressable onPress={onClose} hitSlop={12} accessibilityRole="button" accessibilityLabel="ปิด">
              <Icon name="x" size={22} color={colors.textMuted} />
            </Pressable>
          </View>

          <ScrollView contentContainerStyle={styles.body} showsVerticalScrollIndicator={false}>
            {loading ? (
              <ActivityIndicator color={colors.gold} style={styles.loader} />
            ) : error ? (
              <EmptyState compact variant="error" message={error} onAction={() => setRetry((n) => n + 1)} />
            ) : data ? (
              <>
                <View style={styles.target}>
                  <InitialBadge name={data.target.name} type={data.target.type} size={44} />
                  <View style={styles.flex}>
                    <Text numberOfLines={1} style={[typography.bodyStrong, { color: colors.textStrong }]}>
                      {data.target.name}
                    </Text>
                    <Text style={[typography.caption, { color: colors.textMuted }]}>รหัสสมาชิก {data.target.code}</Text>
                  </View>
                  <TypeTag type={data.target.type} />
                </View>

                {/* ผังผู้บริโภค */}
                <View style={[styles.block, { borderColor: colors.border, backgroundColor: colors.surface }]}>
                  <View style={styles.blockHead}>
                    <Icon name="shopping-bag" size={16} color={colors.info} />
                    <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>ในผังผู้บริโภค</Text>
                  </View>
                  <ChainNode label="คุณ" sub="จุดเริ่มต้น" />
                  {data.consumer.map((n) => (
                    <ChainNode key={`c-${n.code}`} label={n.name} sub={`${typeLabel(n.type)} · ${n.code}`} level={n.level} />
                  ))}
                  <Text style={[typography.caption, styles.result, { color: colors.goldDeep }]}>
                    = ชั้น {data.consumer.length} ใต้คุณ
                  </Text>
                </View>

                {/* ผังผู้บริหาร */}
                <View style={[styles.block, { borderColor: colors.border, backgroundColor: colors.surface }]}>
                  <View style={styles.blockHead}>
                    <Icon name="crown-simple" size={16} color={colors.goldDeep} />
                    <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>ในผังผู้บริหาร</Text>
                  </View>
                  {data.management.nodes.length > 0 ? (
                    <>
                      <ChainNode label="คุณ" sub="จุดเริ่มต้น" />
                      {data.management.nodes.map((n) => (
                        <ChainNode
                          key={`m-${n.code}`}
                          label={n.name}
                          sub={n.skipped ? 'ข้าม — ผู้บริโภคไม่นับชั้น' : `นักธุรกิจ · ${n.code}`}
                          level={n.skipped ? null : n.mgmt_level}
                          skipped={n.skipped}
                        />
                      ))}
                    </>
                  ) : null}
                  {data.management.in_tree && data.management.level ? (
                    <Text style={[typography.caption, styles.result, { color: colors.goldDeep }]}>
                      = ชั้น {data.management.level} ในผังผู้บริหารของคุณ
                    </Text>
                  ) : (
                    <Text style={[typography.caption, { color: colors.textMuted }]}>{mgNote(data.management)}</Text>
                  )}
                </View>
              </>
            ) : null}
          </ScrollView>
        </View>
      </View>
    </Modal>
  );
};

const ChainNode: React.FC<{ label: string; sub: string; level?: number | null; skipped?: boolean }> = ({
  label,
  sub,
  level,
  skipped,
}) => {
  const { colors } = useTheme();
  return (
    <View style={[styles.node, skipped && styles.skipped]}>
      <View style={styles.rail}>
        <View style={[styles.dot, { backgroundColor: skipped ? colors.textFaint : colors.gold }]} />
        <View style={[styles.line, { backgroundColor: colors.divider }]} />
      </View>
      <View style={styles.flex}>
        <Text numberOfLines={1} style={[typography.body, { color: skipped ? colors.textMuted : colors.textStrong }]}>
          {label}
        </Text>
        <Text numberOfLines={1} style={[typography.micro, { color: colors.textFaint }]}>
          {sub}
        </Text>
      </View>
      {level ? (
        <View style={[styles.levelPill, { backgroundColor: colors.goldSoft }]}>
          <Text style={[typography.micro, { color: colors.goldDeep }]}>ชั้น {level}</Text>
        </View>
      ) : null}
    </View>
  );
};

const styles = StyleSheet.create({
  root: { flex: 1, justifyContent: 'flex-end' },
  flex: { flex: 1, minWidth: 0 },
  sheet: {
    maxHeight: '86%',
    borderTopLeftRadius: radii.xxl,
    borderTopRightRadius: radii.xxl,
    borderWidth: 1,
    paddingTop: spacing.sm,
  },
  grabber: { alignSelf: 'center', width: 44, height: 5, borderRadius: 3, marginBottom: spacing.sm },
  head: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    paddingHorizontal: spacing.xl,
    paddingBottom: spacing.sm,
  },
  body: { paddingHorizontal: spacing.xl, paddingBottom: spacing.lg, gap: spacing.md },
  loader: { marginVertical: spacing.xxl },
  target: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  block: { borderWidth: 1, borderRadius: radii.lg, padding: spacing.md },
  blockHead: { flexDirection: 'row', alignItems: 'center', gap: spacing.xs, marginBottom: spacing.sm },
  result: { marginTop: spacing.sm, fontWeight: '700' },
  node: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm, minHeight: 44 },
  skipped: { opacity: 0.75 },
  rail: { width: 14, alignItems: 'center', alignSelf: 'stretch', justifyContent: 'center' },
  dot: { width: 10, height: 10, borderRadius: 5 },
  line: { position: 'absolute', top: 30, bottom: -14, width: 2 },
  levelPill: { paddingHorizontal: spacing.sm, paddingVertical: 2, borderRadius: radii.pill },
});
