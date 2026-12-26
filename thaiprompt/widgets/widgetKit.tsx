/**
 * ชิ้นส่วนวิดเจ็ต (react-native-android-widget) — ธีมรอยัล น้ำเงินกรมท่า-ทอง ตรงกับแอป
 *
 * วิดเจ็ตวาดด้วย primitive ของไลบรารีเท่านั้น (FlexWidget / TextWidget) — ใช้ StyleSheet/สีของแอปตรงๆ ไม่ได้
 * สีจึงนิยามซ้ำที่นี่ (ค่าเดียวกับ theme/tokens: navy950/800, gold500/300) พื้นเข้มทั้งโหมดสว่าง/มืด
 * ฟอนต์ใช้ของระบบ (ไทยอ่านได้เสมอ) — ไม่ฝังฟอนต์ให้ build เบา
 */

import React from 'react';
import { FlexWidget, TextWidget } from 'react-native-android-widget';
import { formatClock, isStale } from './widgetModel';

export const W = {
  bgFrom: '#0C1A33',
  bgTo: '#16315C',
  tile: '#1B3A68',
  tileHot: '#3A2F12',
  line: '#2B4C80',
  text: '#FFFFFF',
  muted: '#A9BBD8',
  gold: '#E8C36A',
  goldDeep: '#CFA349',
  onGold: '#3A2A06',
  ok: '#4ADE80',
  warn: '#FBBF24',
  danger: '#F87171',
} as const;

type TextColor = `#${string}`;

/** หัววิดเจ็ต: ชื่อ + (ขวา) เวลาอัปเดต/ป้ายข้อมูลเก่า */
export const WidgetHeader: React.FC<{ title: string; subtitle?: string; at: number; fromCache: boolean; compact?: boolean }> = ({
  title,
  subtitle,
  at,
  fromCache,
  compact = false,
}) => {
  const stale = fromCache || isStale(at);
  return (
    <FlexWidget style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', width: 'match_parent' }}>
      <FlexWidget style={{ flexDirection: 'column', flex: 1 }}>
        <TextWidget text={title} maxLines={1} truncate="END" style={{ fontSize: compact ? 12 : 13, fontWeight: '700', color: W.gold as TextColor }} />
        {!!subtitle && !compact && (
          <TextWidget text={subtitle} maxLines={1} truncate="END" style={{ fontSize: 11, color: W.muted as TextColor }} />
        )}
      </FlexWidget>
      <FlexWidget
        clickAction="REFRESH"
        accessibilityLabel="รีเฟรชวิดเจ็ต"
        style={{ paddingHorizontal: 8, paddingVertical: 3, borderRadius: 10, backgroundColor: W.tile }}
      >
        <TextWidget
          text={stale ? `↻ ${formatClock(at)} · เก่า` : `↻ ${formatClock(at)}`}
          style={{ fontSize: 10, color: (stale ? W.warn : W.muted) as TextColor }}
        />
      </FlexWidget>
    </FlexWidget>
  );
};

/** ช่องตัวเลขใหญ่ (นับออเดอร์ ฯลฯ) — hot = เน้นทอง เมื่อมีงานที่ต้องทำ */
export const CountTile: React.FC<{ label: string; value: number | string; hot?: boolean; uri: string; compact?: boolean }> = ({
  label,
  value,
  hot = false,
  uri,
  compact = false,
}) => (
  <FlexWidget
    clickAction="OPEN_URI"
    clickActionData={{ uri }}
    accessibilityLabel={`${label} ${value}`}
    style={{
      flex: 1,
      flexDirection: 'column',
      alignItems: 'center',
      justifyContent: 'center',
      paddingVertical: compact ? 6 : 8,
      borderRadius: 14,
      backgroundColor: hot ? W.tileHot : W.tile,
      borderWidth: hot ? 1 : 0,
      borderColor: W.goldDeep,
    }}
  >
    <TextWidget text={String(value)} style={{ fontSize: compact ? 22 : 28, fontWeight: '800', color: (hot ? W.gold : W.text) as TextColor }} />
    <TextWidget text={label} maxLines={1} truncate="END" style={{ fontSize: compact ? 10 : 11, color: W.muted as TextColor }} />
  </FlexWidget>
);

/** พื้นวิดเจ็ต (ไล่เฉดน้ำเงิน) — แตะที่ว่าง = เปิดลิงก์หลัก */
export const WidgetRoot: React.FC<{ uri: string; children: React.ReactNode; label: string }> = ({ uri, children, label }) => (
  <FlexWidget
    clickAction="OPEN_URI"
    clickActionData={{ uri }}
    accessibilityLabel={label}
    style={{
      width: 'match_parent',
      height: 'match_parent',
      flexDirection: 'column',
      justifyContent: 'space-between',
      padding: 12,
      borderRadius: 22,
      backgroundGradient: { from: W.bgFrom, to: W.bgTo, orientation: 'TL_BR' },
    }}
  >
    {children}
  </FlexWidget>
);

/** ข้อความกลางจอ (ยังไม่ล็อกอิน / ผิดพลาด / ยังไม่ใช่ไรเดอร์) พร้อมปุ่มหลัก */
export const MessageBody: React.FC<{ title: string; hint: string; cta: string; uri: string; tone?: 'gold' | 'warn' }> = ({
  title,
  hint,
  cta,
  uri,
  tone = 'gold',
}) => (
  <FlexWidget style={{ flexDirection: 'column', alignItems: 'center', justifyContent: 'center', flex: 1, width: 'match_parent' }}>
    <TextWidget text={title} maxLines={2} truncate="END" style={{ fontSize: 15, fontWeight: '700', color: W.text as TextColor, textAlign: 'center' }} />
    <TextWidget text={hint} maxLines={2} truncate="END" style={{ fontSize: 11, color: W.muted as TextColor, textAlign: 'center', marginTop: 2 }} />
    <FlexWidget
      clickAction="OPEN_URI"
      clickActionData={{ uri }}
      accessibilityLabel={cta}
      style={{
        marginTop: 8,
        paddingHorizontal: 16,
        paddingVertical: 7,
        borderRadius: 16,
        backgroundColor: tone === 'gold' ? W.goldDeep : W.warn,
      }}
    >
      <TextWidget text={cta} style={{ fontSize: 12, fontWeight: '700', color: W.onGold as TextColor }} />
    </FlexWidget>
  </FlexWidget>
);

/** แถวสถานะเล็ก (จุดสี + ข้อความ) */
export const StatusDot: React.FC<{ color: string; label: string; strong?: boolean }> = ({ color, label, strong = false }) => (
  <FlexWidget style={{ flexDirection: 'row', alignItems: 'center' }}>
    <FlexWidget style={{ width: 9, height: 9, borderRadius: 5, backgroundColor: color as TextColor, marginRight: 6 }} />
    <TextWidget text={label} maxLines={1} truncate="END" style={{ fontSize: 12, fontWeight: strong ? '700' : '500', color: W.text as TextColor }} />
  </FlexWidget>
);
