/**
 * SheetEntrance — กรอบ bottom sheet ที่ "กดได้ทันทีที่เห็น" (ใช้แทน entering={SlideInDown.springify()})
 *
 * ทำไมต้องมี (2026-11-21 · ผู้ใช้บางรุ่น: ปุ่มในป๊อบอัพ "อัปเดตเลย" ต้องกดหลายครั้ง / ต้องรอก่อนถึงกดได้)
 *   - layout animation แบบสปริง (SlideInDown.springify) ใน <Modal> ของ Android กว่าจะนิ่งเกิน 1 วินาที
 *     บนเครื่องช้า/ตอนแอปเพิ่งเปิดยิ่งนานกว่านั้น ระหว่างนั้นปุ่มเลื่อนอยู่ใต้นิ้ว → Pressable ถือว่านิ้ว
 *     เลื่อนออกนอกปุ่ม ไม่นับเป็นการกด และบางเครื่องกล่องรับแตะของ layout animation ยังค้างที่ตำแหน่งเดิม
 *   - ตัวนี้ใช้ transform ธรรมดา (translateY + opacity) แบบ timing สั้น 180ms → Android hit-test ตาม
 *     transform ถูกต้องตลอดเวลา และนิ่งเร็วจนกดได้แทบทันที · เปิด "ลดภาพเคลื่อนไหว" = ไม่เลื่อนเลย
 *
 * useBackdropGuard: แตะพื้นหลังภายใน 450ms แรกหลังเปิด = ไม่นับ
 *   (ป๊อบอัพเด้งขึ้นตอนผู้ใช้กำลังแตะหน้าเดิมอยู่ → แตะนั้นไปโดนพื้นหลัง = ปิดป๊อบอัพทิ้งโดยไม่ตั้งใจ)
 *
 * @example
 * const guard = useBackdropGuard(visible);
 * <Modal visible={visible} transparent animationType="fade">
 *   <Pressable style={StyleSheet.absoluteFill} onPress={guard(close)} />
 *   <SheetEntrance style={styles.sheet}>...</SheetEntrance>
 * </Modal>
 */

import React, { useCallback, useEffect, useRef } from 'react';
import type { StyleProp, ViewStyle } from 'react-native';
import Animated, {
  Easing,
  useAnimatedStyle,
  useReducedMotion,
  useSharedValue,
  withTiming,
} from 'react-native-reanimated';

/** ระยะเวลาเลื่อนขึ้น — สั้นพอให้กดได้ทันที แต่ยังเห็นว่าเลื่อนขึ้นมา */
export const SHEET_ENTER_MS = 180;
/** ระยะที่เลื่อนขึ้น (px) */
const SHEET_ENTER_OFFSET = 28;
/** ไม่นับแตะพื้นหลังช่วงแรกหลังเปิด */
export const BACKDROP_GUARD_MS = 450;

export interface SheetEntranceProps {
  children?: React.ReactNode;
  style?: StyleProp<ViewStyle>;
  /** bottom = เลื่อนขึ้นจากล่าง (bottom sheet) · zoom = ขยายจากกลางจอ (การ์ดกลางจอ) */
  from?: 'bottom' | 'zoom';
  /** ส่งต่อให้ screen reader รู้ว่าเป็นหน้าต่าง modal (ค่าเริ่มต้น true) */
  accessibilityViewIsModal?: boolean;
}

/** วางไว้ "ใน" <Modal> — mount ใหม่ทุกครั้งที่เปิด จึงเล่นแอนิเมชันเองทุกครั้ง */
export const SheetEntrance: React.FC<SheetEntranceProps> = ({
  children,
  style,
  from = 'bottom',
  accessibilityViewIsModal = true,
}) => {
  const zoom = from === 'zoom';
  const reduceMotion = useReducedMotion();
  const progress = useSharedValue(reduceMotion ? 1 : 0);

  useEffect(() => {
    if (reduceMotion) {
      progress.value = 1;
      return;
    }
    progress.value = withTiming(1, { duration: SHEET_ENTER_MS, easing: Easing.out(Easing.cubic) });
  }, [progress, reduceMotion]);

  const animated = useAnimatedStyle(() => ({
    opacity: 0.6 + 0.4 * progress.value,
    transform: zoom
      ? [{ scale: 0.92 + 0.08 * progress.value }]
      : [{ translateY: (1 - progress.value) * SHEET_ENTER_OFFSET }],
  }));

  return (
    <Animated.View accessibilityViewIsModal={accessibilityViewIsModal} style={[style, animated]}>
      {children}
    </Animated.View>
  );
};

/**
 * ห่อ handler ของพื้นหลัง: ไม่ทำงานในช่วงสั้นๆ หลังป๊อบอัพเพิ่งเปิด
 * @param visible สถานะเปิดของป๊อบอัพ (นับเวลาใหม่ทุกครั้งที่เปลี่ยนเป็น true)
 */
export const useBackdropGuard = (visible: boolean, guardMs: number = BACKDROP_GUARD_MS) => {
  const openedAtRef = useRef(visible ? Date.now() : 0);

  useEffect(() => {
    if (visible) openedAtRef.current = Date.now();
  }, [visible]);

  return useCallback(
    (handler: () => void) => () => {
      if (Date.now() - openedAtRef.current < guardMs) return;
      handler();
    },
    [guardMs]
  );
};

export default SheetEntrance;
