/**
 * รายชื่อที่บล็อก + คะแนนของฉัน + รายงานที่ฉันโดน (ผู้ซื้อ · ร้าน · ไรเดอร์)
 *
 * - GET /moderation/blocks · ปลดบล็อกต้องกดยืนยันก่อน (POST /moderation/blocks/remove)
 * - รายงานที่ฉันโดน: เห็นหัวข้อ/สถานะ ไม่เห็นผู้รายงาน (GET /moderation/reports?scope=against_me)
 * - ดึงลงเพื่อรีเฟรช · โหลดครั้งแรกแสดงตัวหมุน รีเฟรชไม่กระพริบทั้งหน้า
 * - ออกจากหน้าระหว่างโหลด = ไม่ setState
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Alert, StyleSheet, View } from 'react-native';
import { Button3D, Card3D, EmptyState, Pill, Screen, SectionHeader } from '@/components/ui';
import { Text } from '@/components/ui/Text';
import { useTheme, spacing, typography, type Tone } from '@/theme';
import {
  getMyBlocks,
  getMyReports,
  unblockParty,
  type BlockedParty,
  type MyReport,
  type ReportStatus,
} from '@/services/api/moderationApi';

const STATUS_TONE: Record<ReportStatus, Tone> = {
  open: 'warning',
  upheld: 'danger',
  dismissed: 'neutral',
  voided: 'success',
};

export default function BlockedPartiesScreen() {
  const { colors } = useTheme();
  const [blocks, setBlocks] = useState<BlockedParty[]>([]);
  const [againstMe, setAgainstMe] = useState<MyReport[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [busyId, setBusyId] = useState<number | null>(null);
  const mounted = useRef(true);

  useEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
    };
  }, []);

  const load = useCallback(async (isRefresh = false) => {
    if (isRefresh) setRefreshing(true);
    const [blockResult, reportResult] = await Promise.all([getMyBlocks(), getMyReports(true)]);
    if (!mounted.current) return;
    setLoading(false);
    setRefreshing(false);
    if (blockResult.success) {
      setBlocks(blockResult.data);
      setError(null);
    } else {
      setError(blockResult.message);
    }
    if (reportResult.success) setAgainstMe(reportResult.data);
    else setError(reportResult.message);
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  const unblock = (item: BlockedParty) => {
    if (busyId !== null) return;
    Alert.alert('ปลดบล็อก?', `${item.target_role_label} "${item.target_name}" จะถูกจับคู่กับคุณได้อีก`, [
      { text: 'ยกเลิก', style: 'cancel' },
      {
        text: 'ปลดบล็อก',
        onPress: async () => {
          setBusyId(item.id);
          const result = await unblockParty({
            actor_role: item.my_role,
            target_user_id: item.target_user_id,
            target_role: item.target_role,
          });
          if (!mounted.current) return;
          setBusyId(null);
          if (!result.success) {
            Alert.alert('ปลดบล็อกไม่สำเร็จ', result.message);
            return;
          }
          setBlocks((list) => list.filter((b) => b.id !== item.id));
        },
      },
    ]);
  };

  return (
    <Screen
      title="รายชื่อที่บล็อก"
      subtitle="บล็อกแล้วระบบจะไม่จับคู่คุณกับคนนั้นอีก"
      refreshing={refreshing}
      onRefresh={() => void load(true)}
    >
      {loading ? (
        <ActivityIndicator style={styles.loader} color={colors.gold} />
      ) : (
        <View style={styles.stack}>
          {!!error && blocks.length === 0 && againstMe.length === 0 ? (
            <EmptyState variant="error" message={error} onAction={() => load()} />
          ) : (
            !!error && <Text style={[typography.bodySm, { color: colors.danger }]}>{error}</Text>
          )}

          {(!error || blocks.length > 0 || againstMe.length > 0) && (
          <>
          <Card3D contentStyle={styles.card}>
            <SectionHeader title="ที่ฉันบล็อกไว้" />
            {blocks.length === 0 ? (
              <EmptyState compact icon="shield" title="ยังไม่ได้บล็อกใคร" message="บล็อกได้จากหน้าออเดอร์หรือหน้างานไรเดอร์" />
            ) : (
              blocks.map((item, index) => (
                <View
                  key={item.id}
                  style={[styles.row, index > 0 && { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: colors.divider }]}
                >
                  <View style={styles.flex}>
                    <Text style={[typography.caption, { color: colors.textMuted }]}>{item.target_role_label}</Text>
                    <Text style={[typography.bodyStrong, { color: colors.textStrong }]} numberOfLines={1}>
                      {item.target_name}
                    </Text>
                    {!!item.reason && (
                      <Text style={[typography.caption, { color: colors.textMuted }]} numberOfLines={2}>
                        {item.reason}
                      </Text>
                    )}
                  </View>
                  <Button3D
                    title="ปลดบล็อก"
                    variant="secondary"
                    size="sm"
                    loading={busyId === item.id}
                    disabled={busyId !== null}
                    onPress={() => unblock(item)}
                  />
                </View>
              ))
            )}
          </Card3D>

          <Card3D contentStyle={styles.card}>
            <SectionHeader title="รายงานที่ฉันโดน" subtitle="ไม่แสดงชื่อผู้รายงาน · ไม่เป็นธรรมติดต่อทีมงานเพื่อขอปลดคะแนน" />
            {againstMe.length === 0 ? (
              <EmptyState compact icon="check" title="ไม่มีรายงานถึงคุณ" message="รักษามาตรฐานนี้ไว้นะ" />
            ) : (
              againstMe.map((report, index) => (
                <View
                  key={report.id}
                  style={[styles.row, index > 0 && { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: colors.divider }]}
                >
                  <View style={styles.flex}>
                    <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{report.category_label}</Text>
                    <Text style={[typography.caption, { color: colors.textMuted }]}>
                      หัก {report.penalty_points} คะแนน{report.status === 'open' ? ' (รอตรวจ นับครึ่งเดียว)' : ''}
                    </Text>
                  </View>
                  <Pill tone={STATUS_TONE[report.status]} label={report.status_label || report.status} />
                </View>
              ))
            )}
          </Card3D>
          </>
          )}
        </View>
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  loader: { marginTop: spacing.xxxl },
  stack: { gap: spacing.lg, paddingBottom: spacing.xxxl },
  card: { padding: spacing.lg, gap: spacing.sm },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.md, paddingVertical: spacing.md },
  flex: { flex: 1, gap: spacing.xxs },
});
