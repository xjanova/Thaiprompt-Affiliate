/**
 * วิดเจ็ต "ไรเดอร์" (NpRider) — หน้าจอหลักของมือถือ
 *
 * - สถานะ ออนไลน์ / ออฟไลน์ / ติดงาน (จุดสี) · แตะ = เปิดหน้าไรเดอร์ (เปิด-ปิดรับงานต้องทำในแอป เพราะต้องใช้ GPS/ยินยอมตำแหน่ง)
 * - งานที่กำลังทำ (ชื่องาน · สถานะ · ค่าส่งที่ไรเดอร์ได้) → แตะ = หน้างานปัจจุบัน
 * - ไม่มีงาน: จำนวนงานว่างใกล้ๆ (ออนไลน์เท่านั้น) → แตะ = รายการงาน
 * - รายได้ค่าส่งวันนี้ + จำนวนงานที่ส่งแล้ว (ตัวเลขตามที่ server ส่ง ซ่อนได้จากตั้งค่า)
 * - ไม่ใช่ไรเดอร์ = ชวนสมัคร · ยังไม่อนุมัติ = บอกสถานะ
 */

import React from 'react';
import { FlexWidget, TextWidget } from 'react-native-android-widget';
import { MessageBody, StatusDot, W, WidgetHeader, WidgetRoot } from './widgetKit';
import { WIDGET_LINKS, formatMoney, type RiderWidgetModel } from './widgetModel';

export interface NpRiderWidgetProps {
  model: RiderWidgetModel;
  at: number;
  fromCache: boolean;
  hideAmounts: boolean;
  width: number;
}

type TextColor = `#${string}`;

export const NpRiderWidget: React.FC<NpRiderWidgetProps> = ({ model, at, fromCache, hideAmounts, width }) => {
  const compact = width > 0 && width < 200;

  if (model.kind === 'logged_out') {
    return (
      <WidgetRoot uri={WIDGET_LINKS.login} label="เข้าสู่ระบบ Thai Prompt">
        <MessageBody title="ไรเดอร์" hint="เข้าสู่ระบบในแอปเพื่อดูงานและรายได้วันนี้" cta="เปิดแอป" uri={WIDGET_LINKS.login} />
      </WidgetRoot>
    );
  }

  if (model.kind === 'error') {
    return (
      <WidgetRoot uri={WIDGET_LINKS.riderHome} label="ไรเดอร์">
        <MessageBody title="ไรเดอร์" hint={model.message} cta="↻ ลองใหม่" uri={WIDGET_LINKS.riderHome} tone="warn" />
      </WidgetRoot>
    );
  }

  if (model.kind === 'not_rider') {
    return (
      <WidgetRoot uri={WIDGET_LINKS.riderHome} label="สมัครเป็นไรเดอร์">
        <MessageBody title="ยังไม่ได้เป็นไรเดอร์" hint="ส่งของหารายได้ตามเวลาที่สะดวก สมัครได้ในแอป" cta="สมัครไรเดอร์" uri={WIDGET_LINKS.riderHome} />
      </WidgetRoot>
    );
  }

  const online = model.availability === 'online';
  const busy = model.availability === 'busy' || !!model.current;
  const approved = model.accountStatus === 'approved';
  const dotColor = !approved ? W.warn : busy ? W.goldDeep : online ? W.ok : W.muted;
  const statusLabel = !approved
    ? model.accountStatusText || 'รอการตรวจสอบ'
    : busy
      ? 'กำลังส่งงาน'
      : online
        ? 'ออนไลน์ พร้อมรับงาน'
        : 'ออฟไลน์';
  const target = model.current ? WIDGET_LINKS.riderHome : online ? WIDGET_LINKS.riderJobs : WIDGET_LINKS.riderHome;

  return (
    <WidgetRoot uri={target} label="ไรเดอร์">
      <WidgetHeader title="ไรเดอร์" at={at} fromCache={fromCache} compact={compact} />

      <FlexWidget style={{ flexDirection: 'column', width: 'match_parent' }}>
        <StatusDot color={dotColor} label={statusLabel} strong />
        {model.current ? (
          <FlexWidget style={{ flexDirection: 'column', marginTop: 6, padding: 8, borderRadius: 12, backgroundColor: W.tileHot, width: 'match_parent' }}>
            <TextWidget text={model.current.title} maxLines={1} truncate="END" style={{ fontSize: 13, fontWeight: '700', color: W.text as TextColor }} />
            <TextWidget
              text={`${model.current.statusText}${model.current.fee > 0 ? ` · ได้ ${formatMoney(model.current.fee, hideAmounts)}` : ''}`}
              maxLines={1}
              truncate="END"
              style={{ fontSize: 11, color: W.gold as TextColor }}
            />
          </FlexWidget>
        ) : approved && online ? (
          <TextWidget
            text={model.availableJobs === null ? 'แตะเพื่อดูงานใกล้คุณ' : model.availableJobs > 0 ? `มีงานว่างใกล้คุณ ${model.availableJobs} งาน ›` : 'ยังไม่มีงานว่างตอนนี้'}
            maxLines={1}
            style={{ fontSize: 12, fontWeight: '600', color: (model.availableJobs ? W.gold : W.muted) as TextColor, marginTop: 4 }}
          />
        ) : approved ? (
          <TextWidget text="แตะเพื่อเปิดแอปแล้วกดออนไลน์รับงาน" maxLines={1} style={{ fontSize: 11, color: W.muted as TextColor, marginTop: 4 }} />
        ) : null}
      </FlexWidget>

      {approved && (
        <FlexWidget style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', width: 'match_parent' }}>
          <TextWidget text={`วันนี้ส่งแล้ว ${model.todayJobs} งาน`} maxLines={1} style={{ fontSize: 11, color: W.muted as TextColor }} />
          <TextWidget
            text={`ค่าส่ง ${formatMoney(model.todayEarnings, hideAmounts)}`}
            maxLines={1}
            style={{ fontSize: compact ? 13 : 15, fontWeight: '800', color: W.gold as TextColor }}
          />
        </FlexWidget>
      )}
    </WidgetRoot>
  );
};
