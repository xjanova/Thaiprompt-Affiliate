/**
 * โหลดเรื่องที่แอดมินตรวจ เพื่อแสดงลิงก์ในหน้าออเดอร์และตัวเลขในหน้าร้าน
 *
 * โหลดแบบเงียบ: โหลดไม่ได้หรือ server รุ่นเก่า = ไม่แสดงอะไร ไม่รบกวนหน้าออเดอร์
 * โหลดใหม่ทุกครั้งที่กลับมาหน้านั้น (เช่น เพิ่งส่งเหตุผลเสร็จ)
 */

import { useCallback, useEffect, useRef, useState } from 'react';
import { useFocusEffect } from 'expo-router';
import {
  getOrderCases,
  indexCasesByOrder,
  isOrderCasesUnsupported,
  type OrderCase,
  type OrderCaseSource,
} from '@/services/api/orderCasesApi';

/** จำนวนเรื่องล่าสุดที่ใช้จับคู่กับรายการออเดอร์ (ค่าสูงสุดที่ server ให้ต่อหน้า) */
const MAP_SIZE = 50;

/**
 * เรื่องของออเดอร์ แยกตามเลขออเดอร์
 * orderId: ระบุ = เฉพาะใบนั้น · ไม่ส่ง = เรื่องล่าสุดของร้าน · null = ยังไม่ต้องโหลด
 */
export const useOrderCases = (
  source: OrderCaseSource,
  orderId?: number | null
): { caseOf: (id: number) => OrderCase | null; refresh: () => void } => {
  const [cases, setCases] = useState<Record<number, OrderCase>>({});
  const mountedRef = useRef(true);
  const requestRef = useRef(0);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const refresh = useCallback(() => {
    const requestId = ++requestRef.current;
    if (orderId === null || (orderId !== undefined && !(orderId > 0))) {
      setCases({});
      return;
    }
    getOrderCases({ source, order_id: orderId, per_page: MAP_SIZE }).then((res) => {
      if (!mountedRef.current || requestId !== requestRef.current) return;
      if (res.success) setCases(indexCasesByOrder(res.data.cases, source));
      else if (isOrderCasesUnsupported(res)) setCases({});
    });
  }, [source, orderId]);

  useFocusEffect(
    useCallback(() => {
      refresh();
    }, [refresh])
  );

  const caseOf = useCallback((id: number) => cases[id] ?? null, [cases]);
  return { caseOf, refresh };
};

/** จำนวนเรื่องที่รอเหตุผลจากร้าน — null = ยังไม่รู้ หรือ server ไม่มีระบบนี้ (ซ่อนเมนู) */
export const useNeedsReasonCount = (): number | null => {
  const [count, setCount] = useState<number | null>(null);
  useFocusEffect(
    useCallback(() => {
      let active = true;
      getOrderCases({ filter: 'needs_reason', per_page: 1 }).then((res) => {
        if (!active) return;
        if (res.success) setCount(res.data.needs_reason_count);
        else if (isOrderCasesUnsupported(res)) setCount(null);
      });
      return () => {
        active = false;
      };
    }, [])
  );
  return count;
};
