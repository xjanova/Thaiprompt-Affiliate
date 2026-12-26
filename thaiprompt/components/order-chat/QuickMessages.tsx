/**
 * QuickMessages — ข้อความสำเร็จรูป กดครั้งเดียวส่งเข้าแชทของออเดอร์ (ไม่ต้องเปิดห้องแชท ไม่ต้องพิมพ์)
 *
 * - ส่งแล้วขึ้น "ส่งแล้ว" และกดซ้ำไม่ได้ 30 วินาที (มือลั่นแล้วลูกค้าไม่ได้ข้อความรัวๆ)
 * - ส่งไม่ผ่าน = บอกใต้ปุ่ม กดปุ่มเดิมอีกครั้งใช้รหัสเดิม (ครั้งแรกถึงแล้วแต่คำตอบหาย = ไม่ซ้ำ)
 * - ไม่เก็บเข้าคิวตอนเน็ตหลุด: "อีก 5 นาที" ที่ไปถึงช้าครึ่งชั่วโมง = บอกผิด
 * - ห้องปิดแล้ว = ซ่อน
 */

import React, { useEffect, useRef, useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Chip, resultHaptic } from '@/components/ui';
import { newIdempotencyKey } from '@/services/api/client';
import { sendOrderChatMessage, type OrderChatType } from '@/services/api/orderChatApi';
import { useTheme, spacing, typography } from '@/theme';

const COOLDOWN_MS = 30_000;

export interface QuickMessage {
  /** บนปุ่ม (สั้น) */
  label: string;
  /** ข้อความจริงที่ส่ง */
  body: string;
}

export interface QuickMessagesProps {
  type: OrderChatType;
  orderId: number;
  messages: readonly QuickMessage[];
}

export const QuickMessages: React.FC<QuickMessagesProps> = ({ type, orderId, messages }) => {
  const { colors } = useTheme();
  const [sent, setSent] = useState<Record<string, boolean>>({});
  const [sending, setSending] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [closed, setClosed] = useState(false);
  const mountedRef = useRef(true);
  const busyRef = useRef(false);
  const timersRef = useRef(new Set<ReturnType<typeof setTimeout>>());
  /** รหัสของข้อความที่ยังไม่รู้ผล */
  const keysRef = useRef<Record<string, string>>({});

  useEffect(() => {
    const timers = timersRef.current;
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
      timers.forEach(clearTimeout);
      timers.clear();
    };
  }, []);

  const send = async (message: QuickMessage) => {
    if (busyRef.current || sent[message.body]) return;
    busyRef.current = true;
    setSending(message.body);
    setError(null);
    const key = (keysRef.current[message.body] ??= newIdempotencyKey());
    const res = await sendOrderChatMessage(type, orderId, { type: 'quick', body: message.body, client_uuid: key });
    busyRef.current = false;
    if (res.success || res.status !== 0) delete keysRef.current[message.body];
    if (!mountedRef.current) return;
    setSending(null);

    if (res.success) {
      resultHaptic('success');
      setSent((prev) => ({ ...prev, [message.body]: true }));
      const timer = setTimeout(() => {
        timersRef.current.delete(timer);
        if (mountedRef.current) setSent((prev) => ({ ...prev, [message.body]: false }));
      }, COOLDOWN_MS);
      timersRef.current.add(timer);
      return;
    }
    resultHaptic('error');
    if (res.code === 'ORDER_CHAT_READ_ONLY' || res.code === 'ORDER_CHAT_NOT_FOUND') setClosed(true);
    else setError(res.status === 0 ? 'ไม่มีเน็ต ข้อความยังไม่ถูกส่ง แตะอีกครั้งเมื่อมีสัญญาณ' : res.message);
  };

  if (closed || messages.length === 0) return null;

  return (
    <View style={styles.wrap}>
      <View style={styles.row}>
        {messages.map((m) => (
          <Chip
            key={m.body}
            label={sending === m.body ? 'กำลังส่ง...' : sent[m.body] ? 'ส่งแล้ว' : m.label}
            icon={sent[m.body] ? 'check' : 'paper-plane-tilt'}
            tone={sent[m.body] ? 'success' : 'gold'}
            disabled={sending !== null || !!sent[m.body]}
            onPress={() => send(m)}
            accessibilityLabel={sent[m.body] ? `ส่งแล้ว ${m.body}` : `ส่งข้อความ ${m.body}`}
          />
        ))}
      </View>
      {!!error && (
        <Text style={[typography.caption, { color: colors.danger }]} accessibilityLiveRegion="polite">
          {error}
        </Text>
      )}
    </View>
  );
};

const styles = StyleSheet.create({
  wrap: { gap: spacing.xs, marginBottom: spacing.sm },
  row: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm },
});

export default QuickMessages;
