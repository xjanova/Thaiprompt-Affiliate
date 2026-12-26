/**
 * 💰 ส่วนแบ่งจากออเดอร์ในเขตของฉันเดือนนี้ (เจ้าของสั่ง 2026-12-23) — เห็นเฉพาะผู้จัดการเขต/คีย์แมน
 *
 * ร้านในอำเภอที่ดูแลขายได้ = ได้กองคีย์แมนของออเดอร์นั้นทั้งก้อน · ออเดอร์ในเขตมากได้มาก ไม่หารจำนวนคน
 * (2026-12-25) รวมส่วนแบ่งจากค่าเที่ยวไรเดอร์และค่าหิ้วที่ไปรับของในเขตด้วย
 * ตัวเลขตรงกับหน้าเว็บ /user/zone-map (KeymanZoneReport ฝั่ง server)
 */

import React from 'react';
import { StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Card3D, Icon, formatBaht } from '@/components/ui';
import type { ZoneIncome } from '@/services/api/zoneMapApi';
import { spacing, typography, useTheme } from '@/theme';

/** แสดงกี่อำเภอ ที่เหลือรวมเป็นบรรทัดเดียว (คนหนึ่งดูแลได้ถึง 150 อำเภอ) */
const MAX_ROWS = 5;

const count = (n: number): string => n.toLocaleString('th-TH');

export function ZoneIncomeCard({ income }: { income: ZoneIncome }) {
  const { colors } = useTheme();
  const rest = income.rows.slice(MAX_ROWS);
  const muted = [typography.caption, { color: colors.textMuted }];

  return (
    <Card3D style={styles.card}>
      <View style={styles.head}>
        <Icon name="hand-coins" size={20} color={colors.gold} />
        <View style={styles.grow}>
          <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>ส่วนแบ่งจากออเดอร์ในเขตเดือนนี้</Text>
          <Text style={muted}>
            {count(income.orders)} ออเดอร์ · GP {formatBaht(income.gp, { decimals: 2 })}
            {income.feePercent > 0 ? ` · ${count(income.jobs)} เที่ยว/งานหิ้ว` : ''}
          </Text>
        </View>
        <Text style={[typography.h3, { color: colors.goldDeep }]}>{formatBaht(income.paid, { decimals: 2 })}</Text>
      </View>

      {!income.approved ? (
        <Text style={[typography.caption, styles.gap, { color: colors.warning }]}>
          บริษัทยังไม่ได้อนุมัติคุณเป็นคีย์แมนหรือผู้จัดการเขต จองเขตอย่างเดียวจึงยังไม่ได้ส่วนแบ่ง
        </Text>
      ) : null}

      {income.rows.slice(0, MAX_ROWS).map((r) => (
        <View key={r.ampCode ?? r.label} style={[styles.row, { borderTopColor: colors.divider }]}>
          <View style={styles.grow}>
            <Text style={[typography.body, { color: colors.text }]} numberOfLines={1}>
              {r.label}
            </Text>
            <Text style={muted}>
              {count(r.orders)} ออเดอร์
              {income.feePercent > 0 ? ` · ${count(r.jobs)} เที่ยว/งานหิ้ว` : ''}
            </Text>
          </View>
          <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{formatBaht(r.amount, { decimals: 2 })}</Text>
        </View>
      ))}
      {rest.length ? (
        <Text style={[muted, styles.gap]}>
          อีก {count(rest.length)} อำเภอ รวม {formatBaht(rest.reduce((sum, r) => sum + r.amount, 0), { decimals: 2 })}
        </Text>
      ) : null}

      <Text style={[muted, styles.gap]}>
        ร้านในอำเภอที่คุณดูแลขายได้ คุณได้ {income.percent}% ของ GP ออเดอร์นั้น
        {income.feePercent > 0 ? ` และ ${income.feePercent}% ของค่าเที่ยวกับค่าหิ้วที่ไรเดอร์มารับของในอำเภอของคุณ` : ''} ไม่หารกับคีย์แมนคนอื่น นับเมื่อเงินเข้ากระเป๋าแล้ว ยังไม่หักค่าถอนและภาษี
      </Text>
    </Card3D>
  );
}

const styles = StyleSheet.create({
  card: { marginTop: spacing.md },
  head: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  grow: { flex: 1, minWidth: 0 },
  gap: { marginTop: spacing.sm },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    marginTop: spacing.sm,
    paddingTop: spacing.sm,
    borderTopWidth: StyleSheet.hairlineWidth,
  },
});
