/**
 * PartyModerationPanel — การ์ด "ความน่าไว้ใจ & รายงานปัญหา" ของออเดอร์/งาน
 *
 * แสดงทุกฝ่ายอื่นในธุรกรรม (ผู้ซื้อเห็นร้าน+ไรเดอร์ · ร้านเห็นผู้ซื้อ+ไรเดอร์ · ไรเดอร์เห็นผู้ซื้อ+ร้าน)
 * พร้อมคะแนน + ปุ่มรายงาน + ปุ่มบล็อก
 *
 * - ไม่ใช่ฝ่ายในธุรกรรม / โหลดไม่ได้ / ยังไม่มีอีกฝ่าย = ไม่แสดงอะไร (การ์ดเสริม ห้ามทำให้หน้าหลักพัง)
 * - refreshKey เปลี่ยน = โหลดใหม่ (เช่นหน้าออเดอร์ดึงข้อมูลใหม่หลังมีไรเดอร์รับงาน)
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import { router } from 'expo-router';
import { Button3D, Card3D, SectionHeader } from '@/components/ui';
import { Text } from '@/components/ui/Text';
import { useTheme, spacing, typography } from '@/theme';
import {
  getSourceParties,
  type ModerationSource,
  type PartyRole,
  type SourceParty,
} from '@/services/api/moderationApi';
import { ReputationBadge } from './ReputationBadge';
import { BlockButton } from './BlockButton';
import { ReportSheet } from './ReportSheet';

export interface PartyModerationPanelProps {
  source: ModerationSource;
  sourceId: number;
  refreshKey?: string | number;
  style?: StyleProp<ViewStyle>;
}

export const PartyModerationPanel: React.FC<PartyModerationPanelProps> = ({ source, sourceId, refreshKey, style }) => {
  const { colors } = useTheme();
  const [parties, setParties] = useState<SourceParty[]>([]);
  const [myRole, setMyRole] = useState<PartyRole | undefined>(undefined);
  const [reporting, setReporting] = useState<SourceParty | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const mounted = useRef(true);

  useEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
    };
  }, []);

  const load = useCallback(async () => {
    if (!(sourceId > 0)) return;
    const result = await getSourceParties(source, sourceId);
    if (!mounted.current) return;
    if (result.success) {
      setParties(result.data.parties);
      // ลำดับเดียวกับ server: ไรเดอร์ → ผู้ให้บริการ → ร้าน → ผู้ซื้อ
      const roles = result.data.my_roles;
      setMyRole((['rider', 'provider', 'store', 'buyer'] as PartyRole[]).find((r) => roles.includes(r)));
    } else {
      setParties([]);
    }
  }, [source, sourceId]);

  useEffect(() => {
    void load();
  }, [load, refreshKey]);

  const update = (party: SourceParty, patch: Partial<SourceParty>) =>
    setParties((list) => list.map((p) => (p.user_id === party.user_id && p.role === party.role ? { ...p, ...patch } : p)));

  if (parties.length === 0) return null;

  return (
    <Card3D style={style} contentStyle={styles.card}>
      <SectionHeader title="ความน่าไว้ใจ & รายงานปัญหา" />
      {parties.map((party, index) => (
        <View
          key={`${party.role}:${party.user_id}`}
          style={[styles.row, index > 0 && { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: colors.divider }]}
        >
          <Text style={[typography.caption, { color: colors.textMuted }]}>{party.role_label}</Text>
          <Text style={[typography.bodyStrong, { color: colors.textStrong }]} numberOfLines={1}>
            {party.name}
          </Text>
          <ReputationBadge reputation={party.reputation} detail />
          <View style={styles.actions}>
            <Button3D
              title={party.reported_by_me ? 'รายงานแล้ว' : 'รายงาน'}
              variant="ghost"
              size="sm"
              disabled={party.reported_by_me}
              onPress={() => setReporting(party)}
            />
            <BlockButton
              targetUserId={party.user_id}
              targetRole={party.role}
              targetName={party.name}
              blocked={party.blocked_by_me}
              actorRole={myRole}
              sourceType={source}
              sourceId={sourceId}
              onChange={(blocked) => update(party, { blocked_by_me: blocked })}
            />
          </View>
        </View>
      ))}

      {!!notice && <Text style={[typography.bodySm, styles.notice, { color: colors.success }]}>{notice}</Text>}

      <Button3D
        title="รายชื่อที่บล็อก"
        variant="ghost"
        size="sm"
        onPress={() => router.push('/blocked-parties' as any)}
        style={styles.link}
      />

      {reporting && (
        <ReportSheet
          visible={!!reporting}
          onClose={() => setReporting(null)}
          targetUserId={reporting.user_id}
          targetRole={reporting.role}
          targetName={reporting.name}
          sourceType={source}
          sourceId={sourceId}
          actorRole={myRole}
          alreadyBlocked={reporting.blocked_by_me}
          onSubmitted={(alsoBlocked, message) => {
            update(reporting, { reported_by_me: true, ...(alsoBlocked ? { blocked_by_me: true } : {}) });
            setNotice(message);
          }}
        />
      )}
    </Card3D>
  );
};

const styles = StyleSheet.create({
  card: { padding: spacing.lg, gap: spacing.sm },
  row: { paddingVertical: spacing.md, gap: spacing.xs },
  actions: { flexDirection: 'row', gap: spacing.sm, marginTop: spacing.xs },
  notice: { marginTop: spacing.xs },
  link: { alignSelf: 'flex-start' },
});

export default PartyModerationPanel;
