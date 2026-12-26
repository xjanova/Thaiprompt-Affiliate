/**
 * วิดเจ็ต "ออเดอร์" (NpOrders) — หน้าจอหลักของมือถือ
 *
 * ร้านค้า : ออเดอร์รอยืนยัน / รอส่ง / กำลังส่ง (แตะแต่ละช่อง = เปิดรายการออเดอร์ที่กรองไว้) + ยอดขายวันนี้ + ไรเดอร์ที่กำลังไป
 * ผู้ซื้อ  : ออเดอร์ล่าสุดของฉัน + สถานะ (แตะ = เปิดรายการออเดอร์)
 * ยังไม่ล็อกอิน / เชื่อมต่อไม่ได้ : ข้อความไทย + ปุ่มเปิดแอป
 * กว้างน้อยกว่า ~200dp = โหมดกะทัดรัด (2 ช่องตัวเลข)
 */

import React from 'react';
import { FlexWidget, TextWidget } from 'react-native-android-widget';
import { CountTile, MessageBody, W, WidgetHeader, WidgetRoot } from './widgetKit';
import { WIDGET_LINKS, formatMoney, type OrderWidgetModel } from './widgetModel';

export interface NpOrderWidgetProps {
  model: OrderWidgetModel;
  at: number;
  fromCache: boolean;
  hideAmounts: boolean;
  /** ความกว้างของวิดเจ็ต (dp) */
  width: number;
}

type TextColor = `#${string}`;

export const NpOrderWidget: React.FC<NpOrderWidgetProps> = ({ model, at, fromCache, hideAmounts, width }) => {
  const compact = width > 0 && width < 200;

  if (model.kind === 'logged_out') {
    return (
      <WidgetRoot uri={WIDGET_LINKS.login} label="เข้าสู่ระบบ Thai Prompt">
        <MessageBody title="ออเดอร์" hint="เข้าสู่ระบบในแอปเพื่อดูออเดอร์" cta="เปิดแอป" uri={WIDGET_LINKS.login} />
      </WidgetRoot>
    );
  }

  if (model.kind === 'error') {
    return (
      <WidgetRoot uri={WIDGET_LINKS.buyerOrders} label="ออเดอร์">
        <MessageBody title="ออเดอร์" hint={model.message} cta="↻ ลองใหม่" uri={WIDGET_LINKS.buyerOrders} tone="warn" />
      </WidgetRoot>
    );
  }

  if (model.kind === 'seller') {
    const todo = model.toConfirm + model.toShip;
    return (
      <WidgetRoot uri={WIDGET_LINKS.merchantOrders} label={`ออเดอร์ร้าน ${model.storeName}`}>
        <WidgetHeader title="ออเดอร์ร้าน" subtitle={model.storeName} at={at} fromCache={fromCache} compact={compact} />
        <FlexWidget style={{ flexDirection: 'row', width: 'match_parent', flexGap: 8, height: compact ? 56 : 70 }}>
          <CountTile label="รอยืนยัน" value={model.toConfirm} hot={model.toConfirm > 0} uri={WIDGET_LINKS.merchantToConfirm} compact={compact} />
          <CountTile label="รอส่ง" value={model.toShip} hot={model.toShip > 0} uri={WIDGET_LINKS.merchantToShip} compact={compact} />
          {!compact && <CountTile label="กำลังส่ง" value={model.shipping} uri={WIDGET_LINKS.merchantShipping} />}
        </FlexWidget>
        <FlexWidget style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', width: 'match_parent' }}>
          <TextWidget
            text={todo > 0 ? `มี ${todo} ออเดอร์รอจัดการ` : 'ไม่มีออเดอร์ค้าง'}
            maxLines={1}
            truncate="END"
            style={{ fontSize: 11, color: (todo > 0 ? W.gold : W.muted) as TextColor }}
          />
          <TextWidget
            text={`ขายวันนี้ ${formatMoney(model.todaySales, hideAmounts)}`}
            maxLines={1}
            style={{ fontSize: 12, fontWeight: '700', color: W.text as TextColor }}
          />
        </FlexWidget>
        {!compact && model.riderActive > 0 && (
          <TextWidget text={`ไรเดอร์กำลังไปรับของ ${model.riderActive} งาน`} style={{ fontSize: 11, color: W.ok as TextColor }} />
        )}
      </WidgetRoot>
    );
  }

  // ผู้ซื้อ
  const latest = model.latest;
  return (
    <WidgetRoot uri={WIDGET_LINKS.buyerOrders} label="ออเดอร์ของฉัน">
      <WidgetHeader title="ออเดอร์ของฉัน" subtitle={model.activeCount > 0 ? `ที่ยังไม่จบ ${model.activeCount} รายการ` : undefined} at={at} fromCache={fromCache} compact={compact} />
      {latest ? (
        <FlexWidget style={{ flexDirection: 'column', width: 'match_parent' }}>
          <TextWidget text={latest.itemName} maxLines={compact ? 1 : 2} truncate="END" style={{ fontSize: 14, fontWeight: '700', color: W.text as TextColor }} />
          <FlexWidget style={{ flexDirection: 'row', alignItems: 'center', marginTop: 4 }}>
            <FlexWidget style={{ paddingHorizontal: 8, paddingVertical: 2, borderRadius: 10, backgroundColor: (latest.active ? W.goldDeep : W.tile) as TextColor }}>
              <TextWidget
                text={latest.statusLabel}
                maxLines={1}
                style={{ fontSize: 11, fontWeight: '700', color: (latest.active ? W.onGold : W.muted) as TextColor }}
              />
            </FlexWidget>
            <TextWidget
              text={`  ${latest.itemsCount > 1 ? `${latest.itemsCount} ชิ้น · ` : ''}${formatMoney(latest.total, hideAmounts)}`}
              maxLines={1}
              style={{ fontSize: 11, color: W.muted as TextColor }}
            />
          </FlexWidget>
        </FlexWidget>
      ) : (
        <TextWidget text="ยังไม่มีออเดอร์ แตะเพื่อเปิดแอปแล้วเลือกซื้อของ" maxLines={2} style={{ fontSize: 12, color: W.muted as TextColor }} />
      )}
      <TextWidget text="แตะเพื่อดูออเดอร์ทั้งหมด ›" style={{ fontSize: 11, color: W.gold as TextColor }} />
    </WidgetRoot>
  );
};
