/**
 * ตัวจัดการงานของวิดเจ็ต (headless) + ตัวสั่งรีเฟรชจากในแอป
 *
 * ระบบ Android ปลุกงานนี้เมื่อ: วางวิดเจ็ตใหม่ (WIDGET_ADDED) · ครบรอบอัปเดต (WIDGET_UPDATE ทุก ≥30 นาที)
 * · ย่อ/ขยาย (WIDGET_RESIZED) · ผู้ใช้แตะปุ่มรีเฟรช (WIDGET_CLICK + clickAction REFRESH)
 * การแตะช่องอื่น (OPEN_URI) ระบบเปิดแอปให้เองโดยไม่ผ่านงานนี้
 *
 * ต้องลงทะเบียนที่ index.js (global scope) เพื่อให้ตอนระบบปลุกแอปเบื้องหลังหา handler เจอเสมอ
 */

import React from 'react';
import { Platform } from 'react-native';
import {
  registerWidgetTaskHandler,
  requestWidgetUpdate,
  type WidgetInfo,
  type WidgetTaskHandlerProps,
} from 'react-native-android-widget';
import { NpOrderWidget } from './NpOrderWidget';
import { NpRiderWidget } from './NpRiderWidget';
import { clearWidgetCache, loadOrderWidget, loadRiderWidget, readHideAmounts } from './widgetData';

export const WIDGET_ORDERS = 'NpOrders';
export const WIDGET_RIDER = 'NpRider';

const renderOrders = async (info: Pick<WidgetInfo, 'width'>) => {
  const [state, hideAmounts] = await Promise.all([loadOrderWidget(), readHideAmounts()]);
  return <NpOrderWidget model={state.model} at={state.at} fromCache={state.fromCache} hideAmounts={hideAmounts} width={info.width} />;
};

const renderRider = async (info: Pick<WidgetInfo, 'width'>) => {
  const [state, hideAmounts] = await Promise.all([loadRiderWidget(), readHideAmounts()]);
  return <NpRiderWidget model={state.model} at={state.at} fromCache={state.fromCache} hideAmounts={hideAmounts} width={info.width} />;
};

/** handler หลัก — ทุกข้อผิดพลาดถูกกลืน (วิดเจ็ตต้องไม่ล้มทั้งแอปที่ปลุกเบื้องหลัง) */
export const widgetTaskHandler = async (props: WidgetTaskHandlerProps): Promise<void> => {
  try {
    const { widgetInfo, widgetAction, clickAction, renderWidget } = props;

    if (widgetAction === 'WIDGET_DELETED') return;
    // คลิกที่ไม่ใช่ REFRESH (ถ้ามี) ไม่ต้องวาดใหม่
    if (widgetAction === 'WIDGET_CLICK' && clickAction !== 'REFRESH') return;

    switch (widgetInfo.widgetName) {
      case WIDGET_ORDERS:
        renderWidget(await renderOrders(widgetInfo));
        break;
      case WIDGET_RIDER:
        renderWidget(await renderRider(widgetInfo));
        break;
      default:
        break;
    }
  } catch {
    // ไม่ทำอะไร: วิดเจ็ตคงหน้าจอเดิม
  }
};

/** ลงทะเบียน handler (Android เท่านั้น) — เรียกที่ index.js */
export const registerWidgets = (): void => {
  if (Platform.OS !== 'android') return;
  registerWidgetTaskHandler(widgetTaskHandler);
};

/**
 * สั่งให้วิดเจ็ตทุกตัวบนหน้าจอหลักโหลดใหม่ — เรียกตอนแอปกลับมาหน้าจอ / ล็อกอิน / ตั้งค่าซ่อนยอดเงิน
 * ไม่มีวิดเจ็ตวางอยู่ = ไม่ทำอะไร · ผิดพลาด = เงียบ
 */
export const refreshAllWidgets = async (): Promise<void> => {
  if (Platform.OS !== 'android') return;
  try {
    await Promise.all([
      requestWidgetUpdate({ widgetName: WIDGET_ORDERS, renderWidget: renderOrders }),
      requestWidgetUpdate({ widgetName: WIDGET_RIDER, renderWidget: renderRider }),
    ]);
  } catch {
    // เงียบ
  }
};

/**
 * ออกจากระบบ: ล้างแคช แล้ววาดวิดเจ็ตเป็นสถานะ "เข้าสู่ระบบ" ทันที (ไม่ค้างยอด/ชื่อร้านของคนเก่า)
 * เรียกหลังลบ token แล้วเท่านั้น (loader จะเห็นว่าไม่มี token)
 */
export const resetWidgetsOnLogout = async (): Promise<void> => {
  await clearWidgetCache();
  await refreshAllWidgets();
};
