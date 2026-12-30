/**
 * 💬 ห้องแชทกับผู้จัดการเขต / สมาชิกที่ทักมา (ในแอป)
 *
 * - ?amp=<รหัสอำเภอ> = คุยถึงอำเภอนั้น (แนบไปกับข้อความแรกที่ส่ง เหมือนเว็บ)
 * - ดึงข้อความใหม่ทุก 5 วินาทีระหว่างเปิดหน้า (ขอเฉพาะที่ใหม่กว่า id ล่าสุด) · เปิดอ่าน = server ทำเครื่องหมายอ่านแล้ว
 * - ส่งไม่ได้ (สมาชิกทักกันเอง) → ปิดช่องพิมพ์พร้อมเหตุผลจาก server
 * - กดส่งซ้ำระหว่างรอ = ไม่ส่งซ้ำ · ส่งล้ม = คืนข้อความในช่องพิมพ์
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import {
  ActivityIndicator,
  FlatList,
  KeyboardAvoidingView,
  Pressable,
  StyleSheet,
  View,
} from 'react-native';
import { router, useLocalSearchParams } from 'expo-router';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Text, TextInput } from '@/components/ui/Text';
import { EmptyState, Icon, Screen } from '@/components/ui';
import { resultHaptic } from '@/components/ui/haptics';
import { useFocusedInterval } from '@/components/taladsod';
import { formatChatTime } from '@/components/zoneMap/chatTime';
import { getZoneMessages, sendZoneMessage, type ZoneMessage, type ZonePeer } from '@/services/api/zoneMapApi';
import { ReportContentButton } from '@/components/moderation/ReportContentButton';
import { palette, radii, spacing, typography, useTheme } from '@/theme';

const MAX_LEN = 1000;

export default function ZoneChatRoomScreen() {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();
  const params = useLocalSearchParams<{ id?: string; amp?: string }>();
  const peerId = Number.parseInt(String(params.id ?? ''), 10);
  const ampParam = typeof params.amp === 'string' && /^\d{3,6}$/.test(params.amp) ? params.amp : null;

  const [peer, setPeer] = useState<ZonePeer | null>(null);
  const [messages, setMessages] = useState<ZoneMessage[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [loaded, setLoaded] = useState(false);
  const [text, setText] = useState('');
  const [sending, setSending] = useState(false);
  const sendingRef = useRef(false);
  const lastIdRef = useRef(0);
  const ampSentRef = useRef(false);
  const listRef = useRef<FlatList<ZoneMessage>>(null);
  const mountedRef = useRef(true);
  useEffect(
    () => () => {
      mountedRef.current = false;
    },
    []
  );

  const fetchNew = useCallback(async () => {
    if (!(peerId > 0)) return;
    const res = await getZoneMessages(peerId, lastIdRef.current);
    if (!mountedRef.current) return;
    if (!res.success) {
      if (!loaded) setError(res.message);
      return;
    }
    setError(null);
    setPeer(res.data.peer);
    if (res.data.messages.length) {
      setMessages((cur) => {
        const seen = new Set(cur.map((m) => m.id));
        const add = res.data.messages.filter((m) => !seen.has(m.id));
        return add.length ? [...cur, ...add] : cur;
      });
      lastIdRef.current = Math.max(lastIdRef.current, ...res.data.messages.map((m) => m.id));
    }
    setLoaded(true);
  }, [peerId, loaded]);

  useFocusedInterval(fetchNew, 5_000, peerId > 0, true);

  const send = useCallback(async () => {
    const body = text.trim();
    if (!body || sendingRef.current || !(peerId > 0)) return;
    sendingRef.current = true;
    setSending(true);
    setText('');
    try {
      const res = await sendZoneMessage(peerId, body, ampSentRef.current ? null : ampParam);
      if (!mountedRef.current) return;
      if (res.success) {
        ampSentRef.current = true;
        resultHaptic('success');
        await fetchNew();
      } else {
        resultHaptic('error');
        setText(body);
        setError(res.message);
      }
    } finally {
      sendingRef.current = false;
      if (mountedRef.current) setSending(false);
    }
  }, [text, peerId, ampParam, fetchNew]);

  const renderItem = useCallback(
    ({ item }: { item: ZoneMessage }) => (
      <View style={[styles.bubbleRow, item.mine ? styles.right : styles.left]}>
        <View
          style={[
            styles.bubble,
            item.mine ? { backgroundColor: colors.navyFill } : { backgroundColor: colors.card, borderColor: colors.border, borderWidth: 1 },
          ]}
        >
          {item.amp ? (
            <View style={styles.ampTag}>
              <Icon name="map-pin" size={12} color={item.mine ? palette.white : colors.gold} />
              <Text style={[typography.micro, { color: item.mine ? palette.white : colors.goldDeep }]}>{item.amp}</Text>
            </View>
          ) : null}
          <Text style={[typography.body, { color: item.mine ? palette.white : colors.text }]}>{item.body}</Text>
          <Text style={[typography.micro, styles.time, { color: item.mine ? 'rgba(255,255,255,0.7)' : colors.textFaint }]}>
            {formatChatTime(item.at)}
          </Text>
        </View>
      </View>
    ),
    [colors]
  );

  if (!(peerId > 0)) {
    return (
      <Screen title="แชทผู้จัดการเขต">
        <EmptyState variant="error" message="ไม่พบห้องแชทนี้" actionLabel="กลับ" onAction={() => (router.canGoBack() ? router.back() : router.replace('/zone-map'))} />
      </Screen>
    );
  }

  if (!loaded && error) {
    return (
      <Screen title="แชทผู้จัดการเขต">
        <EmptyState variant="error" message={error} actionLabel="ลองใหม่" onAction={fetchNew} />
      </Screen>
    );
  }

  const canSend = peer?.canSend ?? false;

  return (
    <Screen title={peer?.name || 'แชทผู้จัดการเขต'} subtitle={ampParam && !ampSentRef.current ? 'คุยเรื่องพื้นที่ที่เลือกจากแผนที่' : undefined} scroll={false} right={
      messages.some((m) => !m.mine) ? (
        <ReportContentButton
          variant="icon"
          iconColor={colors.onHeader}
          target={{ type: 'zone_chat', id: peerId, name: peer?.name }}
          onReported={(r) => {
            if (r.blocked) fetchNew(); // server ปิดช่องส่งของห้องนี้แล้ว
          }}
        />
      ) : undefined
    }>
      <KeyboardAvoidingView style={styles.flex} behavior="padding" keyboardVerticalOffset={insets.top + 60}>
        {!loaded ? (
          <View style={styles.center}>
            <ActivityIndicator color={colors.gold} />
          </View>
        ) : (
          <FlatList
            ref={listRef}
            data={messages}
            keyExtractor={(m) => String(m.id)}
            renderItem={renderItem}
            contentContainerStyle={styles.list}
            onContentSizeChange={() => listRef.current?.scrollToEnd({ animated: false })}
            keyboardShouldPersistTaps="handled"
            ListEmptyComponent={
              <Text style={[typography.bodySm, styles.empty, { color: colors.textMuted }]}>
                {canSend ? 'ยังไม่มีข้อความ ทักทายเพื่อสอบถามเรื่องพื้นที่ได้เลย' : 'ยังไม่มีข้อความ'}
              </Text>
            }
          />
        )}

        {error && loaded ? <Text style={[typography.caption, styles.errorText, { color: colors.danger }]}>{error}</Text> : null}

        {loaded && !canSend ? (
          <View style={[styles.closed, { backgroundColor: colors.inset, paddingBottom: insets.bottom + spacing.sm }]}>
            <Text style={[typography.bodySm, { color: colors.textMuted, textAlign: 'center' }]}>
              {peer?.denyReason || 'ส่งข้อความหาสมาชิกคนนี้ไม่ได้'}
            </Text>
          </View>
        ) : loaded ? (
          <View style={[styles.composer, { backgroundColor: colors.surface, borderTopColor: colors.divider, paddingBottom: insets.bottom + spacing.sm }]}>
            <TextInput
              value={text}
              onChangeText={setText}
              placeholder="พิมพ์ข้อความ…"
              placeholderTextColor={colors.textFaint}
              multiline
              maxLength={MAX_LEN}
              style={[styles.input, typography.body, { backgroundColor: colors.inset, color: colors.text, borderColor: colors.border }]}
              accessibilityLabel="พิมพ์ข้อความ"
            />
            <Pressable
              onPress={send}
              disabled={sending || !text.trim()}
              style={[styles.sendBtn, { backgroundColor: colors.navyFill, opacity: sending || !text.trim() ? 0.5 : 1 }]}
              accessibilityRole="button"
              accessibilityLabel="ส่งข้อความ"
            >
              {sending ? <ActivityIndicator color={palette.white} size="small" /> : <Icon name="paper-plane-tilt" size={20} color={palette.white} weight="fill" />}
            </Pressable>
          </View>
        ) : null}
      </KeyboardAvoidingView>
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  center: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  list: { padding: spacing.md, gap: spacing.sm, flexGrow: 1 },
  empty: { textAlign: 'center', marginTop: spacing.xxl },
  bubbleRow: { flexDirection: 'row' },
  left: { justifyContent: 'flex-start' },
  right: { justifyContent: 'flex-end' },
  bubble: { maxWidth: '82%', borderRadius: radii.lg, paddingHorizontal: spacing.md, paddingVertical: spacing.sm },
  ampTag: { flexDirection: 'row', alignItems: 'center', gap: 4, marginBottom: 2 },
  time: { alignSelf: 'flex-end', marginTop: 2 },
  errorText: { textAlign: 'center', paddingHorizontal: spacing.md, paddingBottom: spacing.xs },
  closed: { paddingHorizontal: spacing.lg, paddingTop: spacing.md },
  composer: {
    flexDirection: 'row',
    alignItems: 'flex-end',
    gap: spacing.sm,
    paddingHorizontal: spacing.md,
    paddingTop: spacing.sm,
    borderTopWidth: StyleSheet.hairlineWidth,
  },
  input: { flex: 1, minHeight: 44, maxHeight: 120, borderWidth: 1, borderRadius: radii.lg, paddingHorizontal: spacing.md, paddingVertical: 10 },
  sendBtn: { width: 44, height: 44, borderRadius: 22, alignItems: 'center', justifyContent: 'center' },
});
