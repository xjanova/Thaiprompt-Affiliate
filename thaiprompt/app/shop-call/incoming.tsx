/**
 * 📞 รับสายจากลูกค้าที่โทรสอบถามร้าน — /shop-call/incoming?call={id} (เปิดจากแจ้งเตือนสายเข้า)
 *
 * ร้านมีหลายเครื่อง (แอปหลายเครื่อง + หน้าเว็บ): เครื่องแรกที่กดรับได้คุย เครื่องอื่นหยุดเอง
 * ปิดหน้านี้โดยไม่กดปฏิเสธ = สายยังเรียกที่เครื่องอื่นต่อ
 */

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { ActivityIndicator, StyleSheet, View } from 'react-native';
import { router, useLocalSearchParams } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Button3D, EmptyState, Screen } from '@/components/ui';
import { CallPanel } from '@/components/order-chat/CallPanel';
import { OrderChatEngine, canUseCallEngine, type EngineEvent, type OrderChatEngineHandle } from '@/components/order-chat/OrderChatEngine';
import { useVoiceCall } from '@/components/order-chat/useVoiceCall';
import { callPushTag } from '@/constants/callAlert';
import { getOrderCall } from '@/services/api/orderChatApi';
import { dismissAlerts } from '@/services/notifications';
import { spacing, typography, useTheme } from '@/theme';

const openList = () => router.replace('/merchant/calls' as never);

export default function IncomingShopCallScreen() {
  const params = useLocalSearchParams<{ call?: string }>();
  const callId = /^\d+$/.test(String(params.call ?? '')) ? Number(params.call) : 0;
  const { colors } = useTheme();

  const engineAllowed = useMemo(() => canUseCallEngine(), []);
  const [engine, setEngine] = useState<'loading' | 'ready' | 'unavailable'>(engineAllowed ? 'loading' : 'unavailable');
  const engineRef = useRef<OrderChatEngineHandle>(null);
  const [message, setMessage] = useState<string | null>(null);

  const { callState, receive, accept, decline, hangup, toggleMute, handleEngineEvent } = useVoiceCall({
    engineRef,
    usable: engine === 'ready',
    onClosed: openList,
    leaveRinging: true,
  });

  const load = useCallback(async () => {
    if (!callId) {
      openList();
      return;
    }
    setMessage(null);
    const res = await getOrderCall(callId, 0);
    if (!res.success) {
      setMessage(res.status === 404 ? 'ไม่พบสายนี้' : res.message);
      return;
    }
    if (!receive(res.data)) {
      setMessage(res.data.status === 'accepted' ? 'รับสายจากอีกเครื่องแล้ว' : 'สายนี้จบแล้ว');
    }
  }, [callId, receive]);

  useEffect(() => {
    load();
  }, [load]);

  // เปิดจอรับสายแล้ว → หยุดเสียงกริ่งในถาดแจ้งเตือนของเครื่องนี้
  useEffect(() => {
    if (callId) dismissAlerts([callPushTag(callId), `np-${callPushTag(callId)}`]);
  }, [callId]);

  const onEngineEvent = useCallback(
    (e: EngineEvent) => {
      if (e.type === 'ready') {
        setEngine(e.webrtc && e.calls ? 'ready' : 'unavailable');
        return;
      }
      handleEngineEvent(e);
    },
    [handleEngineEvent]
  );
  const onEngineUnavailable = useCallback(() => {
    if (callState.phase !== 'idle' && callState.phase !== 'incoming') hangup(true);
    setEngine('unavailable');
  }, [callState.phase, hangup]);

  return (
    <Screen title="สายจากลูกค้า" scroll={false}>
      <View style={styles.body}>
        {message ? (
          <>
            <EmptyState icon="phone" title={message} message="ดูชื่อลูกค้าและสายที่ไม่ได้รับได้ในรายการสาย" />
            <Button3D title="ดูรายการสาย" icon="phone" onPress={openList} />
          </>
        ) : (
          <>
            <ActivityIndicator color={colors.navy} size="large" />
            <Text style={[typography.body, { color: colors.textMuted }]}>กำลังเปิดสาย…</Text>
          </>
        )}
      </View>
      {engineAllowed && <OrderChatEngine ref={engineRef} onEvent={onEngineEvent} onUnavailable={onEngineUnavailable} />}
      <CallPanel
        state={callState}
        about={`สอบถาม ${callState.call?.order.number ?? 'ร้านของคุณ'}`}
        usable={engine === 'ready'}
        unusableText={engine === 'loading' ? 'กำลังเตรียมเครื่องรับสาย…' : 'เครื่องนี้รับสายในแอปไม่ได้ รับจากหน้าเว็บร้านแทนได้'}
        onAccept={accept}
        onDecline={decline}
        onHangup={() => hangup(false)}
        onToggleMute={toggleMute}
        onBackWhileRinging={openList}
      />
    </Screen>
  );
}

const styles = StyleSheet.create({
  body: { flex: 1, alignItems: 'center', justifyContent: 'center', gap: spacing.md, padding: spacing.xl },
});
