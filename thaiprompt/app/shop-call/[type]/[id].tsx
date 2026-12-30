/**
 * 📞 โทรสอบถามร้าน — /shop-call/{fresh-market|store}/{shopId} (ยังไม่มีออเดอร์ · โทรได้ตอนร้านเปิด)
 *
 * กดปุ่ม "โทรหาร้าน" แล้วเข้าหน้านี้ = โทรให้เลย · เปิดจากลิงก์ = ต้องกดโทรเอง
 * เครื่องโทร (OrderChatEngine) อยู่ในหน้านี้ → ออกจากหน้า = วางสาย
 */

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { ActivityIndicator, StyleSheet, View } from 'react-native';
import { router, useLocalSearchParams } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Button3D, EmptyState, Icon, Screen } from '@/components/ui';
import { CallPanel } from '@/components/order-chat/CallPanel';
import { OrderChatEngine, canUseCallEngine, type EngineEvent, type OrderChatEngineHandle } from '@/components/order-chat/OrderChatEngine';
import { takeCallPress } from '@/components/order-chat/shopCallIntent';
import { useVoiceCall } from '@/components/order-chat/useVoiceCall';
import {
  getShopCallIceServers,
  getShopCallStatus,
  isShopCallType,
  startShopCall,
  type ShopCallStatus,
} from '@/services/api/orderChatApi';
import { spacing, typography, useTheme } from '@/theme';

const goBack = () => (router.canGoBack() ? router.back() : router.replace('/(tabs)' as never));

export default function ShopCallScreen() {
  const params = useLocalSearchParams<{ type?: string; id?: string }>();
  const type = isShopCallType(params.type) ? params.type : null;
  const shopId = /^\d+$/.test(String(params.id ?? '')) ? Number(params.id) : 0;
  const { colors } = useTheme();

  const engineAllowed = useMemo(() => canUseCallEngine(), []);
  const [engine, setEngine] = useState<'loading' | 'ready' | 'unavailable'>(engineAllowed ? 'loading' : 'unavailable');
  const engineRef = useRef<OrderChatEngineHandle>(null);
  const [status, setStatus] = useState<ShopCallStatus | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [autoDial] = useState(() => (type ? takeCallPress(type, shopId) : false));
  const dialledRef = useRef(false);
  const mountedRef = useRef(true);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const { callState, dial, accept, decline, hangup, toggleMute, handleEngineEvent } = useVoiceCall({
    engineRef,
    usable: engine === 'ready',
    onClosed: goBack,
  });

  const load = useCallback(async () => {
    if (!type || !shopId) return;
    setLoading(true);
    setError(null);
    const res = await getShopCallStatus(type, shopId);
    if (!mountedRef.current) return;
    setLoading(false);
    if (res.success) setStatus(res.data);
    else setError(res.status === 404 ? 'ไม่พบร้านนี้' : res.message);
  }, [type, shopId]);

  useEffect(() => {
    load();
  }, [load]);

  const shopName = status?.shop?.name ?? 'ร้านค้า';
  const call = useCallback(() => {
    if (!type || !shopId) return;
    dial({
      target: { name: shopName, role_label: 'ร้านค้า' },
      iceServers: () => getShopCallIceServers(type, shopId),
      start: (offerSdp) => startShopCall(type, shopId, offerSdp),
    });
  }, [type, shopId, shopName, dial]);

  // มาจากปุ่มโทรหาร้าน → โทรให้เลยเมื่อพร้อมทั้งร้านและเครื่องโทร (ครั้งเดียว)
  useEffect(() => {
    if (!autoDial || dialledRef.current || engine !== 'ready' || !status?.can_call) return;
    dialledRef.current = true;
    call();
  }, [autoDial, engine, status, call]);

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
    if (callState.phase !== 'idle') hangup(true);
    setEngine('unavailable');
  }, [callState.phase, hangup]);

  const waiting = loading || (engine === 'loading' && !!status?.can_call);
  const problem =
    !type || !shopId || (status && !status.available) ? 'ร้านนี้ยังโทรผ่านระบบไม่ได้'
      : error ?? (status && !status.can_call ? status.reason : null)
        ?? (engine === 'unavailable' ? 'เครื่องนี้โทรในแอปไม่ได้ ลองอัปเดตแอปหรือโทรจากหน้าเว็บของร้าน' : null);

  return (
    <Screen title="โทรหาร้าน" subtitle={status?.shop?.name} scroll={false}>
      <View style={styles.body}>
        {problem ? (
          <>
            <EmptyState icon="phone" title="โทรตอนนี้ไม่ได้" message={problem} />
            <Button3D title="ลองใหม่" icon="arrows-clockwise" variant="secondary" onPress={load} />
            <Button3D title="กลับ" variant="ghost" onPress={goBack} />
          </>
        ) : waiting ? (
          <>
            <ActivityIndicator color={colors.navy} size="large" />
            <Text style={[typography.body, { color: colors.textMuted }]}>กำลังเตรียมสาย…</Text>
          </>
        ) : (
          <>
            <Icon name="phone" size={56} color={colors.success} weight="fill" />
            <Text style={[typography.h2, styles.center, { color: colors.textStrong }]}>{shopName}</Text>
            <Text style={[typography.bodySm, styles.center, { color: colors.textMuted }]}>
              โทรผ่านอินเทอร์เน็ต ไม่เสียค่าโทร ร้านเห็นชื่อย่อของคุณ แต่ไม่เห็นเบอร์โทร
            </Text>
            <Button3D title="โทรเลย" icon="phone" variant="success" size="lg" onPress={call} disabled={callState.phase !== 'idle'} />
          </>
        )}
      </View>
      {engineAllowed && <OrderChatEngine ref={engineRef} onEvent={onEngineEvent} onUnavailable={onEngineUnavailable} />}
      <CallPanel
        state={callState}
        about={`สอบถาม ${shopName}`}
        usable={engine === 'ready'}
        onAccept={accept}
        onDecline={decline}
        onHangup={() => hangup(false)}
        onToggleMute={toggleMute}
      />
    </Screen>
  );
}

const styles = StyleSheet.create({
  body: { flex: 1, alignItems: 'center', justifyContent: 'center', gap: spacing.md, padding: spacing.xl },
  center: { textAlign: 'center' },
});
