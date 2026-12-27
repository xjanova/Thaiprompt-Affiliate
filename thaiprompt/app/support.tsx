/**
 * ช่วยเหลือ / ติดต่อทีมงาน — ระบบ Ticket (ธีมรอยัล น้ำเงินกรมท่า-ทอง)
 *
 * - รายการเรื่องที่แจ้ง (ไอคอนตามหมวด) + สถานะ + ป้าย "มีข้อความใหม่จากทีมงาน"
 * - แจ้งเรื่องใหม่ในแผ่นล่าง (หัวข้อ · หมวด · รายละเอียด) · ตรวจช่องว่างก่อนส่ง
 * - เปิดเรื่อง = หัวน้ำเงิน + บทสนทนา (ข้อความเรา = ฟองน้ำเงิน · ทีมงาน = ฟองขาว) + ตอบกลับ (กันกดส่งซ้ำ)
 *   เรื่องที่แก้ไขแล้ว = ให้คะแนนดาวได้
 * - ข้อความผิดพลาดเป็นภาษาไทยเสมอ (ข้อความจาก server ที่ไม่ใช่ภาษาไทยจะไม่แสดง)
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Alert,
  FlatList,
  KeyboardAvoidingView,
  Modal,
  Pressable,
  RefreshControl,
  ScrollView,
  StyleSheet,
  View,
} from 'react-native';
import { Text, TextInput } from '@/components/ui/Text';
import Animated, { FadeInDown } from 'react-native-reanimated';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { router, useFocusEffect } from 'expo-router';
import { useAuthStore } from '@/stores/authStore';
import {
  createTicket,
  getTicket,
  getTickets,
  rateTicket,
  replyTicket,
  type Ticket,
  type TicketMessage,
} from '@/services/api';
import { isThaiText } from '@/services/api/client';
import {
  Button3D,
  Card3D,
  Chip,
  EmptyState,
  GlassIconButton,
  Icon,
  Pill,
  RoyalHeader,
  Screen,
  resultHaptic,
  type IconName,
} from '@/components/ui';
import { FormSheet, Field } from '@/components/shop';
import { IconTile } from '@/components/profile';
import { useTheme, radii, spacing, typography, type Tone } from '@/theme';

/** ความโค้งของแผ่นเนื้อหาใต้หัวน้ำเงิน (เท่ากับ <Screen>) */
const SHEET_RADIUS = 26;

const CATEGORIES: Array<{ value: string; label: string; icon: IconName }> = [
  { value: 'general', label: 'ทั่วไป', icon: 'chat-circle-dots' },
  { value: 'account', label: 'บัญชี', icon: 'user' },
  { value: 'payment', label: 'การชำระเงิน', icon: 'credit-card' },
  { value: 'order', label: 'คำสั่งซื้อ', icon: 'receipt' },
  { value: 'rider', label: 'ไรเดอร์', icon: 'moped' },
  { value: 'technical', label: 'แอปใช้งานไม่ได้', icon: 'device-mobile' },
  { value: 'complaint', label: 'ร้องเรียน', icon: 'warning' },
  { value: 'suggestion', label: 'ข้อเสนอแนะ', icon: 'lightning' },
];

/** ไอคอนของหมวด (ไม่รู้จัก = ไอคอนแชท) */
const categoryIcon = (value: string): IconName =>
  CATEGORIES.find((c) => c.value === value)?.icon ?? 'chat-circle-dots';

const STATUS_TONE: Record<string, Tone> = {
  open: 'info',
  in_progress: 'warning',
  waiting: 'gold',
  resolved: 'success',
  closed: 'neutral',
};

const thaiOr = (message: unknown, fallback: string): string => (isThaiText(message) ? (message as string) : fallback);

// =====================================================
// รายละเอียดเรื่อง (บทสนทนา)
// =====================================================

interface TicketDetail {
  ticket: {
    id: number;
    ticketNumber: string;
    subject: string;
    categoryText: string;
    status: string;
    statusText: string;
    satisfactionRating?: number;
  };
  messages: TicketMessage[];
}

const TicketDetailModal: React.FC<{
  ticketId: number | null;
  onClose: () => void;
  onChanged: () => void;
}> = ({ ticketId, onClose, onChanged }) => {
  const { colors, gradients } = useTheme();
  const insets = useSafeAreaInsets();
  const [detail, setDetail] = useState<TicketDetail | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [reply, setReply] = useState('');
  const [sending, setSending] = useState(false);
  const [rating, setRating] = useState(0);
  const mountedRef = useRef(true);
  const sendingRef = useRef(false);
  const listRef = useRef<FlatList<TicketMessage>>(null);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const load = useCallback(async (id: number, silent = false) => {
    if (!silent) setLoading(true);
    const response = await getTicket(id);
    if (!mountedRef.current) return;
    setLoading(false);
    if (response?.success && response.data) {
      setDetail({ ticket: response.data.ticket, messages: response.data.messages || [] });
      setError(null);
    } else if (!silent) {
      setError(thaiOr(response?.message, 'เปิดเรื่องนี้ไม่สำเร็จ ลองใหม่อีกครั้งนะ'));
    }
  }, []);

  useEffect(() => {
    if (ticketId) {
      setDetail(null);
      setReply('');
      setRating(0);
      load(ticketId);
    }
  }, [ticketId, load]);

  const send = async () => {
    const text = reply.trim();
    if (!ticketId || !text || sendingRef.current) return;
    sendingRef.current = true;
    setSending(true);
    const response = await replyTicket(ticketId, text);
    sendingRef.current = false;
    if (!mountedRef.current) return;
    setSending(false);
    if (response.success) {
      resultHaptic('success');
      setReply('');
      await load(ticketId, true);
      onChanged();
      setTimeout(() => listRef.current?.scrollToEnd({ animated: true }), 150);
    } else {
      resultHaptic('error');
      Alert.alert('ส่งข้อความไม่สำเร็จ', thaiOr(response.message, 'ลองใหม่อีกครั้งนะ'));
    }
  };

  const submitRating = async () => {
    if (!ticketId || rating < 1) return;
    const response = await rateTicket(ticketId, rating);
    if (!mountedRef.current) return;
    if (response.success) {
      resultHaptic('success');
      await load(ticketId, true);
      onChanged();
    } else {
      Alert.alert('ให้คะแนนไม่สำเร็จ', thaiOr(response.message, 'ลองใหม่อีกครั้งนะ'));
    }
  };

  const t = detail?.ticket;
  const closed = t?.status === 'closed';
  const canRate = !!t && (t.status === 'resolved' || t.status === 'closed') && !t.satisfactionRating;

  return (
    <Modal visible={ticketId !== null} animationType="slide" onRequestClose={onClose} statusBarTranslucent>
      <KeyboardAvoidingView
        style={[styles.flex, { backgroundColor: gradients.hero[gradients.hero.length - 1] }]}
        behavior="padding"
      >
        {/* ---------- หัวน้ำเงิน ---------- */}
        <RoyalHeader
          ornamentTop={insets.top - 18}
          ornamentWidth={200}
          style={{ paddingTop: insets.top + spacing.xs, paddingBottom: SHEET_RADIUS + spacing.md }}
        >
          <View style={styles.modalHeader}>
            <View style={styles.flex}>
              <Text style={[typography.serif, { color: colors.onHeader }]} numberOfLines={1}>
                {t ? `#${t.ticketNumber}` : error ? 'เปิดเรื่องไม่สำเร็จ' : 'กำลังเปิด...'}
              </Text>
              {!!t && (
                <Text style={[typography.bodySm, { color: colors.onHeaderMuted, marginTop: -2 }]} numberOfLines={1}>
                  {t.subject}
                </Text>
              )}
            </View>
            <GlassIconButton icon="x" weight="bold" accessibilityLabel="ปิด" onPress={onClose} />
          </View>
        </RoyalHeader>

        {/* ---------- แผ่นงาช้าง: บทสนทนา ---------- */}
        <View style={[styles.modalSheet, { backgroundColor: colors.background }]}>
          {loading && !detail ? (
            <ActivityIndicator size="large" color={colors.gold} style={styles.loader} />
          ) : error && !detail ? (
            <EmptyState compact variant="error" message={error} onAction={() => ticketId && load(ticketId)} />
          ) : (
            <>
              {!!t && (
                <View style={styles.metaRow}>
                  <Pill label={t.statusText} tone={STATUS_TONE[t.status] || 'neutral'} size="md" />
                  {!!t.categoryText && <Pill label={t.categoryText} tone="neutral" size="md" />}
                </View>
              )}
              <FlatList
                ref={listRef}
                data={detail?.messages || []}
                keyExtractor={(item) => String(item.id)}
                contentContainerStyle={styles.messages}
                onContentSizeChange={() => listRef.current?.scrollToEnd({ animated: false })}
                renderItem={({ item }) => {
                  const mine = !item.isFromAdmin;
                  return (
                    <View
                      style={[
                        styles.bubble,
                        mine
                          ? [styles.bubbleMine, { backgroundColor: colors.navyFill }]
                          : [styles.bubbleTeam, { backgroundColor: colors.card, borderColor: colors.border }],
                      ]}
                    >
                      <View style={styles.bubbleHead}>
                        {!mine && <Icon name="shield-check" size={13} color={colors.goldDeep} weight="fill" />}
                        <Text style={[typography.micro, { color: mine ? colors.goldLight : colors.goldDeep }]}>
                          {mine ? 'คุณ' : 'ทีมงาน'}
                        </Text>
                      </View>
                      <Text style={[typography.body, { color: mine ? colors.onHeader : colors.textStrong }]}>
                        {item.message}
                      </Text>
                      <Text
                        style={[
                          typography.micro,
                          styles.bubbleTime,
                          { color: mine ? colors.onHeaderMuted : colors.textFaint },
                        ]}
                      >
                        {item.createdAt}
                      </Text>
                    </View>
                  );
                }}
                ListFooterComponent={
                  canRate ? (
                    <Card3D gradientBorder padding={spacing.lg} style={styles.rateCard} contentStyle={styles.rateContent}>
                      <Text style={[typography.h3, { color: colors.textStrong }]}>ทีมงานช่วยได้ดีแค่ไหน?</Text>
                      <View style={styles.stars}>
                        {[1, 2, 3, 4, 5].map((n) => (
                          <Pressable
                            key={n}
                            onPress={() => setRating(n)}
                            hitSlop={6}
                            accessibilityRole="button"
                            accessibilityLabel={`ให้ ${n} ดาว`}
                            accessibilityState={{ selected: rating >= n }}
                          >
                            <Icon
                              name="star"
                              size={34}
                              color={rating >= n ? colors.gold : colors.textFaint}
                              weight={rating >= n ? 'fill' : 'regular'}
                            />
                          </Pressable>
                        ))}
                      </View>
                      <Button3D title="ส่งคะแนน" size="sm" disabled={rating < 1} onPress={submitRating} />
                    </Card3D>
                  ) : null
                }
              />
              {!closed && (
                <View
                  style={[
                    styles.replyBar,
                    {
                      borderTopColor: colors.divider,
                      backgroundColor: colors.card,
                      paddingBottom: Math.max(insets.bottom, spacing.sm) + spacing.xs,
                    },
                  ]}
                >
                  <TextInput
                    value={reply}
                    onChangeText={setReply}
                    placeholder="พิมพ์ข้อความถึงทีมงาน..."
                    placeholderTextColor={colors.textFaint}
                    multiline
                    maxLength={2000}
                    accessibilityLabel="ข้อความตอบกลับ"
                    style={[typography.body, styles.replyInput, { backgroundColor: colors.inset, color: colors.textStrong, borderColor: colors.border }]}
                  />
                  <Button3D title="ส่ง" icon="paper-plane-tilt" size="md" disabled={!reply.trim()} loading={sending} onPress={send} />
                </View>
              )}
            </>
          )}
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
};

// =====================================================
// หน้าหลัก
// =====================================================

export default function SupportScreen() {
  const { colors } = useTheme();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);

  const [tickets, setTickets] = useState<Ticket[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [selectedId, setSelectedId] = useState<number | null>(null);

  const [createOpen, setCreateOpen] = useState(false);
  const [subject, setSubject] = useState('');
  const [category, setCategory] = useState('general');
  const [message, setMessage] = useState('');
  const [formError, setFormError] = useState<string | null>(null);
  const [subjectError, setSubjectError] = useState<string | null>(null);
  const [creating, setCreating] = useState(false);

  const mountedRef = useRef(true);
  const requestIdRef = useRef(0);
  const loadedRef = useRef(false);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const load = useCallback(
    async (mode: 'initial' | 'refresh' | 'silent') => {
      if (!isAuthenticated) {
        setLoading(false);
        return;
      }
      const requestId = ++requestIdRef.current;
      if (mode === 'refresh') setRefreshing(true);
      const response = await getTickets();
      if (!mountedRef.current || requestId !== requestIdRef.current) return;
      if (response?.success && response.data) {
        setTickets(Array.isArray(response.data.tickets) ? response.data.tickets : []);
        setError(null);
        loadedRef.current = true;
      } else if (mode !== 'silent') {
        setError('โหลดรายการไม่สำเร็จ ตรวจสอบอินเทอร์เน็ตแล้วลองใหม่นะ');
      }
      setLoading(false);
      setRefreshing(false);
    },
    [isAuthenticated]
  );

  useFocusEffect(
    useCallback(() => {
      // จำว่าโหลดแล้วเฉพาะตอนสำเร็จ — ครั้งแรกพลาด กลับมาหน้านี้ต้องแจ้งข้อผิดพลาดได้อีก
      load(loadedRef.current ? 'silent' : 'initial');
    }, [load])
  );

  const openCreate = () => {
    setFormError(null);
    setSubjectError(null);
    setCreateOpen(true);
  };

  const submitCreate = async () => {
    if (creating) return;
    if (subject.trim().length < 3) {
      setSubjectError('ใส่หัวข้อสั้นๆ อย่างน้อย 3 ตัวอักษร');
      return;
    }
    if (message.trim().length < 5) {
      setFormError('เล่ารายละเอียดเพิ่มอีกนิด ทีมงานจะช่วยได้เร็วขึ้น');
      return;
    }
    setCreating(true);
    setFormError(null);
    const response = await createTicket({ subject: subject.trim(), category, message: message.trim() });
    if (!mountedRef.current) return;
    setCreating(false);
    if (response.success) {
      resultHaptic('success');
      setCreateOpen(false);
      setSubject('');
      setMessage('');
      setCategory('general');
      Alert.alert('ส่งเรื่องแล้ว', `เลขที่เรื่อง #${response.data?.ticketNumber || '-'} ทีมงานจะตอบกลับโดยเร็ว`);
      load('silent');
    } else {
      resultHaptic('error');
      setFormError(thaiOr(response.message, 'ส่งเรื่องไม่สำเร็จ ลองใหม่อีกครั้งนะ'));
    }
  };

  if (!isAuthenticated) {
    return (
      <Screen title="ช่วยเหลือ" scroll={false}>
        <EmptyState
          icon="headset"
          title="เข้าสู่ระบบก่อนนะ"
          message="เข้าสู่ระบบเพื่อแจ้งปัญหาหรือสอบถามทีมงาน"
          actionLabel="เข้าสู่ระบบ"
          onAction={() => router.push('/login')}
        />
      </Screen>
    );
  }

  const renderTicket = ({ item, index }: { item: Ticket; index: number }) => (
    <Animated.View entering={index < 10 ? FadeInDown.delay(index * 30).duration(220) : undefined}>
      <Card3D
        onPress={() => setSelectedId(item.id)}
        padding={spacing.md}
        radius={radii.lg}
        shadow="sm"
        gradientBorder={item.hasUnreadAdminMessage}
        style={styles.card}
        accessibilityLabel={`เรื่อง ${item.subject} สถานะ ${item.statusText}${item.hasUnreadAdminMessage ? ' มีข้อความใหม่จากทีมงาน' : ''}`}
      >
        <View style={styles.ticketRow}>
          <IconTile icon={categoryIcon(item.category)} />
          <View style={styles.flex}>
            <View style={styles.rowBetween}>
              <Text style={[typography.caption, { color: colors.goldDeep }]}>#{item.ticketNumber}</Text>
              <Pill label={item.statusText} tone={STATUS_TONE[item.status] || 'neutral'} />
            </View>
            <Text style={[typography.bodyStrong, styles.subject, { color: colors.textStrong }]} numberOfLines={2}>
              {item.subject}
            </Text>
            <View style={styles.rowBetween}>
              <Text style={[typography.caption, styles.flex, { color: colors.textMuted }]} numberOfLines={1}>
                {item.categoryText} · {item.messageCount.toLocaleString('th-TH')} ข้อความ
              </Text>
              {item.hasUnreadAdminMessage && (
                <Pill
                  label="ข้อความใหม่"
                  tone="danger"
                  icon={<View style={[styles.newDot, { backgroundColor: colors.danger }]} />}
                />
              )}
            </View>
          </View>
        </View>
      </Card3D>
    </Animated.View>
  );

  return (
    <Screen
      title="ช่วยเหลือ"
      subtitle="แจ้งปัญหาหรือสอบถามทีมงาน"
      scroll={false}
      right={<Button3D title="แจ้งเรื่อง" icon="plus" size="sm" onPress={openCreate} />}
    >
      <FlatList
        data={tickets}
        keyExtractor={(item) => String(item.id)}
        renderItem={renderTicket}
        contentContainerStyle={styles.list}
        showsVerticalScrollIndicator={false}
        ListHeaderComponent={
          <Card3D padding={spacing.md} shadow="sm" style={styles.intro}>
            <View style={styles.introRow}>
              <IconTile icon="clock" tone="gold" size={40} />
              <Text style={[typography.bodySm, styles.flex, { color: colors.textMuted }]}>
                ทีมงานตอบกลับในเวลาทำการ เรื่องด่วนเกี่ยวกับออเดอร์หรือการเงินจะได้รับการดูแลก่อน
              </Text>
            </View>
          </Card3D>
        }
        ListEmptyComponent={
          loading ? (
            <ActivityIndicator size="large" color={colors.gold} style={styles.loader} />
          ) : error ? (
            <EmptyState compact variant="error" message={error} onAction={() => load('initial')} />
          ) : (
            <EmptyState
              compact
              icon="chat-circle-dots"
              title="ยังไม่เคยแจ้งเรื่อง"
              message="มีปัญหาหรืออยากถามอะไร แจ้งทีมงานได้เลย"
              actionLabel="แจ้งเรื่องใหม่"
              onAction={openCreate}
            />
          )
        }
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => load('refresh')}
            tintColor={colors.gold}
            colors={[colors.gold]}
            progressBackgroundColor={colors.card}
          />
        }
      />

      {/* FormSheet วาด prop icon เป็นตัวอักษร — ไม่ส่งไอคอน (แอปเลิกใช้อีโมจิเป็นไอคอน) */}
      <FormSheet
        visible={createOpen}
        title="แจ้งเรื่องใหม่"
        description="เล่าให้ละเอียดหน่อย เช่น เลขออเดอร์ เวลาที่เกิดปัญหา"
        submitLabel="ส่งเรื่อง"
        onSubmit={submitCreate}
        busy={creating}
        cancelLabel="ยกเลิก"
        onClose={() => setCreateOpen(false)}
      >
        <Field
          label="หัวข้อ"
          required
          value={subject}
          onChangeText={(v) => {
            setSubject(v);
            setSubjectError(null);
          }}
          placeholder="เช่น ถอนเงินแล้วยังไม่เข้าบัญชี"
          maxLength={150}
          error={subjectError}
        />
        <Text style={[typography.caption, styles.catLabel, { color: colors.textMuted }]}>หมวด</Text>
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.cats}>
          {CATEGORIES.map((c) => (
            <Chip key={c.value} label={c.label} icon={c.icon} size="sm" selected={category === c.value} onPress={() => setCategory(c.value)} />
          ))}
        </ScrollView>
        <Field
          label="รายละเอียด"
          required
          value={message}
          onChangeText={(v) => {
            setMessage(v);
            setFormError(null);
          }}
          placeholder="อธิบายปัญหาหรือคำถามของคุณ"
          multiline
          maxLength={2000}
          error={formError}
        />
      </FormSheet>

      <TicketDetailModal ticketId={selectedId} onClose={() => setSelectedId(null)} onChanged={() => load('silent')} />
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  list: {
    paddingHorizontal: spacing.screen,
    paddingTop: spacing.md,
    paddingBottom: spacing.xxxl * 2,
  },
  intro: {
    marginBottom: spacing.lg,
  },
  introRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  loader: {
    marginTop: spacing.xxxl,
  },
  card: {
    marginBottom: spacing.sm,
  },
  ticketRow: {
    flexDirection: 'row',
    gap: spacing.md,
  },
  rowBetween: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: spacing.sm,
  },
  subject: {
    marginVertical: spacing.xs,
  },
  newDot: {
    width: 6,
    height: 6,
    borderRadius: 3,
  },
  catLabel: {
    marginTop: spacing.md,
    marginBottom: spacing.xs,
  },
  cats: {
    gap: spacing.xs,
  },
  modalHeader: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    paddingHorizontal: spacing.screen,
    paddingTop: spacing.sm,
  },
  modalSheet: {
    flex: 1,
    marginTop: -SHEET_RADIUS,
    borderTopLeftRadius: SHEET_RADIUS,
    borderTopRightRadius: SHEET_RADIUS,
    overflow: 'hidden',
  },
  metaRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.xs,
    paddingHorizontal: spacing.screen,
    paddingTop: spacing.lg,
  },
  messages: {
    padding: spacing.screen,
    gap: spacing.sm,
  },
  bubble: {
    maxWidth: '86%',
    borderRadius: radii.lg,
    padding: spacing.md,
  },
  bubbleMine: {
    alignSelf: 'flex-end',
    borderBottomRightRadius: radii.xs,
  },
  bubbleTeam: {
    alignSelf: 'flex-start',
    borderWidth: 1,
    borderBottomLeftRadius: radii.xs,
  },
  bubbleHead: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    marginBottom: 2,
  },
  bubbleTime: {
    marginTop: spacing.xs,
  },
  rateCard: {
    marginTop: spacing.md,
  },
  rateContent: {
    alignItems: 'center',
    gap: spacing.sm,
  },
  stars: {
    flexDirection: 'row',
    gap: spacing.sm,
  },
  replyBar: {
    flexDirection: 'row',
    alignItems: 'flex-end',
    gap: spacing.sm,
    paddingHorizontal: spacing.screen,
    paddingTop: spacing.sm,
    borderTopWidth: 1,
  },
  replyInput: {
    flex: 1,
    minHeight: 48,
    maxHeight: 120,
    borderRadius: radii.md,
    borderWidth: 1,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
  },
});
