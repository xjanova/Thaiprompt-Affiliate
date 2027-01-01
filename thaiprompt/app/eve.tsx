/**
 * คุยกับน้อง Eve — พิมพ์ · ส่งรูปหรือสลิป · พูด (สมองเดียวกับหน้าเว็บ)
 *
 * - ผู้เยี่ยมชมคุยได้ · สมาชิกจำบทสนทนาไว้ 7 วันบน server ล้างได้เองที่ปุ่มถังขยะ
 * - ทุกคำตอบของ AI มีปุ่มรายงาน (นโยบาย Google Play เรื่องเนื้อหาที่ AI สร้าง)
 * - ห้ามมีอีโมจิในข้อความของน้อง Eve (เจ้าของสั่ง 2026-12-20)
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Alert, FlatList, KeyboardAvoidingView, Modal, Pressable, StyleSheet, View } from 'react-native';
import { Image } from 'expo-image';
import * as WebBrowser from 'expo-web-browser';
import { router, useFocusEffect } from 'expo-router';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Button3D, formatBaht, GlassIconButton, Icon, openWebsite, Screen, tapHaptic, Text, TextInput } from '@/components/ui';
import { EveAvatar } from '@/components/eve/EveAvatar';
import type { EveEmotion } from '@/components/eve/eveFace';
import { pickListingPhotosFromLibrary, takeListingPhoto } from '@/components/merchant/listingPhotos';
import { MAX_SECONDS, useEveMic } from '@/hooks/useEveMic';
import {
  askEve,
  forgetEveMemory,
  getEveMemory,
  getEveStatus,
  reportEveReply,
  sendEvePhoto,
  transcribeForEve,
  type EveAction,
  type EveMood,
  type EveProduct,
  type EveReply,
  type EveStatus,
} from '@/services/api/eveChatApi';
import type { ApiResult } from '@/services/api/client';
import { onVoicePlaying, speak, stopSpeaking } from '@/services/eveVoice';
import { useAuthStore } from '@/stores/authStore';
import { useEveTourPrefs } from '@/stores/eveTourPrefsStore';
import { palette, radii, spacing, typography, useTheme } from '@/theme';
import { appPathOf, webTargetOf } from '@/utils/eveLinks';

const GREETING = 'สวัสดีค่ะ น้อง Eve ยินดีช่วยค่ะ ถามเรื่องการใช้งาน ให้หาสินค้า หรือส่งรูปมาให้ดูก็ได้นะคะ';
const STARTERS = ['ออเดอร์ของฉันถึงไหนแล้ว', 'หาของกินใกล้บ้าน', 'เติมเงินยังไง', 'อยากเปิดร้านขายของ'];
const MAX_TEXT = 500;

interface Message {
  id: number;
  role: 'user' | 'assistant';
  content: string;
  photo?: string;
  products?: EveProduct[];
  actions?: EveAction[];
  choices?: { label: string; text: string }[];
  /** คำตอบจาก AI ที่รายงานได้ (คำทักทายและข้อความแจ้งปัญหาไม่ใช่) */
  reportable?: boolean;
  reported?: boolean;
  /** ส่งไม่สำเร็จ → กดส่งข้อความเดิมอีกครั้งได้ */
  retry?: { text: string; photo?: string };
}

/** หน้าหลังตอบเสร็จ — ท่าคิดมาจาก busy เท่านั้น ตอบแล้วต้องไม่ค้างตาเหลือบบน */
const EMOTION: Record<EveMood, EveEmotion> = { happy: 'happy', thinking: 'idle', concerned: 'idle', calm: 'idle' };

export default function EveChatScreen() {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const loadPrefs = useEveTourPrefs((p) => p.load);
  const sound = useEveTourPrefs((p) => p.sound);
  const setSound = useEveTourPrefs((p) => p.setSound);

  const nextId = useRef(1);
  const [messages, setMessages] = useState<Message[]>(() => [{ id: 0, role: 'assistant', content: GREETING }]);
  const messagesRef = useRef(messages);
  messagesRef.current = messages;
  const [status, setStatus] = useState<EveStatus | null>(null);
  const [text, setText] = useState('');
  const [photo, setPhoto] = useState<string | null>(null);
  const [photoMenu, setPhotoMenu] = useState(false);
  const [reporting, setReporting] = useState<Message | null>(null);
  const [busy, setBusy] = useState<'answer' | 'hear' | null>(null);
  const busyRef = useRef(false);
  const [mood, setMood] = useState<EveMood>('happy');
  const [talking, setTalking] = useState(false);
  const listRef = useRef<FlatList<Message>>(null);
  /** ออกจากจอ / เปลี่ยนบัญชี / ล้างบทสนทนา → คำตอบที่ค้างอยู่ของรอบเก่าใช้ไม่ได้แล้ว */
  const session = useRef(0);

  const add = useCallback((message: Omit<Message, 'id'>) => {
    setMessages((current) => [...current, { ...message, id: nextId.current++ }]);
  }, []);

  useEffect(() => onVoicePlaying(setTalking), []);
  const focused = useRef(true);
  useFocusEffect(
    useCallback(() => {
      focused.current = true;
      return () => {
        focused.current = false;   // ไปจออื่นแล้ว คำตอบที่เพิ่งมาถึงต้องไม่พูดออกลำโพง
        stopSpeaking();
      };
    }, [])
  );

  // เปิดจอ หรือเข้า-ออกจากระบบ → เริ่มใหม่ด้วยความจำของบัญชีนั้น
  useEffect(() => {
    const mine = ++session.current;
    busyRef.current = false;
    setBusy(null);
    setMessages([{ id: 0, role: 'assistant', content: GREETING }]);
    loadPrefs();
    getEveStatus().then((res) => {
      if (mine === session.current && res.success) setStatus(res.data);
    });
    if (isAuthenticated) {
      getEveMemory().then((res) => {
        if (mine !== session.current || !res.success || !res.data.turns?.length) return;
        const old = res.data.turns.map((t) => ({ ...t, id: nextId.current++, reportable: t.role === 'assistant' }));
        setMessages((current) => [current[0], ...old, ...current.slice(1)]);
      });
    }
    return () => {
      session.current += 1;
    };
  }, [isAuthenticated, loadPrefs]);

  const send = useCallback(
    async (rawText: string, uri?: string | null) => {
      const message = rawText.trim().slice(0, MAX_TEXT);
      if ((!message && !uri) || busyRef.current) return;
      busyRef.current = true;
      const mine = session.current;
      stopSpeaking();
      const history = messagesRef.current
        .filter((m) => m.id !== 0 && !m.retry && m.content)
        .map(({ role, content }) => ({ role, content }));
      add({ role: 'user', content: message, photo: uri ?? undefined });
      setBusy('answer');
      setMood('thinking');

      const res: ApiResult<EveReply> = uri ? await sendEvePhoto(uri, message) : await askEve(message, history);
      if (mine !== session.current) return;
      busyRef.current = false;
      setBusy(null);

      if (!res.success) {
        setMood('concerned');
        // server ตอบมาแล้ว (โควตาหมด รูปเปิดไม่ได้) = ส่งซ้ำก็ได้คำตอบเดิม · ส่งไม่ถึงจึงให้ลองใหม่
        const unreached = res.status === 0 || res.status >= 429;
        add({ role: 'assistant', content: res.message, retry: unreached ? { text: message, photo: uri ?? undefined } : undefined });
        return;
      }
      const { reply, products, actions, choices } = res.data;
      setMood(res.data.mood);
      add({ role: 'assistant', content: reply, products, actions, choices, reportable: true });
      if (focused.current && useEveTourPrefs.getState().sound) speak(reply).catch(() => undefined);
    },
    [add]
  );

  const submit = () => {
    if (busyRef.current) return;
    tapHaptic();
    const [message, uri] = [text, photo];
    setText('');
    setPhoto(null);
    send(message, uri);
  };

  const retry = (message: Message) => {
    if (!message.retry || busyRef.current) return;
    const { text: again, photo: uri } = message.retry;
    // เอาคำถามเดิมกับข้อความแจ้งปัญหาออก แล้วส่งใหม่ ไม่ให้ค้างซ้ำสองชุด
    const all = messagesRef.current;
    const at = all.findIndex((m) => m.id === message.id);
    messagesRef.current = all.filter((m, i) => i !== at && !(i === at - 1 && m.role === 'user'));
    setMessages(messagesRef.current);
    send(again, uri);
  };

  const heard = useCallback(
    async (uri: string) => {
      if (busyRef.current) return;
      busyRef.current = true;
      const mine = session.current;
      setBusy('hear');
      const res = await transcribeForEve(uri);
      if (mine !== session.current) return;
      busyRef.current = false;
      setBusy(null);
      const said = res.success ? String(res.data?.text ?? '').trim() : '';
      if (said) send(said);
      else add({ role: 'assistant', content: res.success ? 'ไม่ได้ยินเสียงพูดค่ะ ลองพูดใหม่ใกล้ไมค์อีกนิดนะคะ' : res.message });
    },
    [add, send]
  );
  const mic = useEveMic(heard);

  const startMic = () => {
    if (busyRef.current) return;
    tapHaptic();
    stopSpeaking();
    mic.start();
  };

  const choosePhoto = (pick: () => Promise<string[]>) => {
    setPhotoMenu(false);
    // รอแผ่นเลือกปิดก่อน — iOS เปิดกล้องซ้อน Modal ที่กำลังปิดไม่ได้
    setTimeout(async () => {
      const [uri] = await pick();
      if (uri) setPhoto(uri);
    }, 350);
  };

  const openAction = async (action: EveAction) => {
    tapHaptic();
    if (action.say) {
      send(action.say);
      return;
    }
    const path = appPathOf(action);
    if (path) {
      router.push(path as never);
      return;
    }
    if (!action.url) return;
    const target = webTargetOf(action.url);
    if ((await openWebsite(target.path, target.query)) === 'failed') Alert.alert('เปิดเว็บไซต์ไม่ได้', 'ลองใหม่อีกครั้งนะคะ');
  };

  const openProduct = (product: EveProduct) => {
    tapHaptic();
    if (!product.external && product.id > 0) router.push(`/product/${product.id}` as never);
    else if (/^https:\/\//i.test(product.url)) WebBrowser.openBrowserAsync(product.url).catch(() => undefined);
  };

  const forget = () => {
    const clear = () => {
      session.current += 1;
      busyRef.current = false;
      stopSpeaking();
      setBusy(null);
      setMood('happy');
      setMessages([{ id: 0, role: 'assistant', content: GREETING }]);
    };
    Alert.alert(
      'ล้างบทสนทนา',
      isAuthenticated ? 'ลบสิ่งที่คุยกับน้อง Eve ทั้งในแอปและบนเว็บไซต์ ลบแล้วเรียกคืนไม่ได้' : 'ลบบทสนทนาบนหน้าจอนี้',
      [
        { text: 'ยกเลิก', style: 'cancel' },
        {
          text: 'ล้าง',
          style: 'destructive',
          onPress: async () => {
            if (isAuthenticated) {
              const res = await forgetEveMemory();
              if (!res.success) {
                Alert.alert('ล้างไม่สำเร็จ', res.message);
                return;
              }
            }
            clear();
          },
        },
      ]
    );
  };

  const sendReport = async (reason: string) => {
    const target = reporting;
    setReporting(null);
    if (!target) return;
    const at = messages.findIndex((m) => m.id === target.id);
    const question = messages.slice(0, at).reverse().find((m) => m.role === 'user')?.content;
    const res = await reportEveReply({ reason, reply: target.content, question: question || undefined });
    if (res.success) setMessages((current) => current.map((m) => (m.id === target.id ? { ...m, reported: true } : m)));
    Alert.alert(res.success ? 'ส่งรายงานแล้ว' : 'ส่งรายงานไม่สำเร็จ', res.message);
  };

  const toggleSound = () => {
    if (sound) stopSpeaking();
    setSound(!sound);
  };

  const lastId = messages[messages.length - 1]?.id;
  const chip = (key: string, label: string, onPress: () => void, disabled = false) => (
    <Pressable
      key={key}
      onPress={onPress}
      disabled={disabled}
      accessibilityRole="button"
      style={({ pressed }) => [styles.chip, { backgroundColor: colors.card, borderColor: colors.gold, opacity: pressed || disabled ? 0.6 : 1 }]}
    >
      <Text style={[typography.bodySm, { color: colors.goldDeep }]}>{label}</Text>
    </Pressable>
  );

  const renderMessage = ({ item }: { item: Message }) => {
    const mine = item.role === 'user';
    return (
      <View style={[styles.row, mine ? styles.rowMine : styles.rowEve]}>
        <View style={styles.col}>
          <View style={[styles.bubble, { backgroundColor: mine ? colors.navyFill : colors.card, borderColor: mine ? colors.navyFill : colors.border }]}>
            {!!item.photo && <Image source={{ uri: item.photo }} style={styles.photo} contentFit="cover" accessibilityLabel="รูปที่ส่งให้น้อง Eve" />}
            {!!item.content && (
              <Text selectable style={[typography.body, { color: mine ? palette.white : colors.text }]}>
                {item.content}
              </Text>
            )}
          </View>

          {item.products?.map((product, i) => (
            <Pressable
              key={`${product.id}-${i}`}
              onPress={() => openProduct(product)}
              accessibilityRole="button"
              accessibilityLabel={`ดูสินค้า ${product.name}`}
              style={({ pressed }) => [styles.product, { backgroundColor: colors.card, borderColor: colors.border, opacity: pressed ? 0.7 : 1 }]}
            >
              {product.image ? (
                <Image source={{ uri: product.image }} style={[styles.productImage, { backgroundColor: colors.inset }]} contentFit="cover" />
              ) : (
                <View style={[styles.productImage, styles.center, { backgroundColor: colors.inset }]}>
                  <Icon name="shopping-bag-open" size={22} color={colors.textFaint} />
                </View>
              )}
              <View style={styles.flex}>
                <Text numberOfLines={2} style={[typography.bodySm, { color: colors.text }]}>
                  {product.name}
                </Text>
                <Text style={[typography.bodyStrong, { color: colors.goldDeep }]}>{formatBaht(product.price)}</Text>
              </View>
              <Icon name={product.external ? 'arrow-square-out' : 'caret-right'} size={16} color={colors.textFaint} />
            </Pressable>
          ))}

          {!!item.actions?.length && (
            <View style={styles.chips}>{item.actions.map((action, i) => chip(`${i}`, action.label, () => openAction(action), !!action.say && busy !== null))}</View>
          )}
          {/* ตัวเลือกคำตอบใช้ได้กับคำถามล่าสุดเท่านั้น */}
          {!!item.choices?.length && item.id === lastId && (
            <View style={styles.chips}>{item.choices.map((choice, i) => chip(`${i}`, choice.label, () => send(choice.text), busy !== null))}</View>
          )}
          {item.id === 0 && messages.length === 1 && (
            <View style={styles.chips}>{STARTERS.map((starter) => chip(starter, starter, () => send(starter), busy !== null))}</View>
          )}
          {!!item.retry && item.id === lastId && <View style={styles.chips}>{chip('retry', 'ส่งอีกครั้ง', () => retry(item), busy !== null)}</View>}

          {item.reportable && (
            <Pressable
              onPress={() => setReporting(item)}
              disabled={item.reported}
              hitSlop={8}
              accessibilityRole="button"
              accessibilityLabel="รายงานคำตอบนี้"
              style={styles.report}
            >
              <Icon name="flag" size={12} color={colors.textFaint} />
              <Text style={[typography.caption, { color: colors.textFaint }]}>{item.reported ? 'รายงานแล้ว' : 'รายงาน'}</Text>
            </Pressable>
          )}
        </View>
      </View>
    );
  };

  const canSend = busy === null && (!!text.trim() || !!photo);
  const micReady = mic.supported && status?.voice === true;
  const bottom = { paddingBottom: insets.bottom + spacing.sm };

  return (
    <KeyboardAvoidingView style={[styles.flex, { backgroundColor: colors.background }]} behavior="padding">
      <Screen
        title="น้อง Eve"
        subtitle="ผู้ช่วย AI อาจตอบผิดได้"
        scroll={false}
        right={
          <View style={styles.headerRight}>
            <GlassIconButton icon={sound ? 'speaker-high' : 'speaker-slash'} accessibilityLabel={sound ? 'ปิดเสียงพูด' : 'เปิดเสียงพูด'} onPress={toggleSound} />
            <GlassIconButton icon="trash" accessibilityLabel="ล้างบทสนทนา" onPress={forget} />
          </View>
        }
      >
        <FlatList
          ref={listRef}
          data={messages}
          keyExtractor={(m) => String(m.id)}
          renderItem={renderMessage}
          contentContainerStyle={styles.list}
          keyboardShouldPersistTaps="handled"
          onContentSizeChange={() => listRef.current?.scrollToEnd({ animated: true })}
          ListHeaderComponent={
            <View style={styles.hero}>
              <EveAvatar size={104} crop emotion={talking ? 'talking' : busy ? 'thinking' : EMOTION[mood]} />
              <Pressable onPress={() => router.push('/privacy' as never)} accessibilityRole="link" style={styles.aiNotice}>
                <Text style={[typography.caption, styles.aiNoticeText, { color: colors.textMuted }]}>
                  ข้อความ รูป และเสียงที่ส่ง จะไปประมวลผลที่ผู้ให้บริการ AI ภายนอก อย่าส่งรหัสผ่านหรือเลขบัตร{' '}
                  <Text style={[typography.caption, { color: colors.goldDeep }]}>ดูนโยบาย</Text>
                </Text>
              </Pressable>
            </View>
          }
          ListFooterComponent={
            busy ? (
              <View style={styles.waiting} accessibilityLiveRegion="polite">
                <ActivityIndicator size="small" color={colors.gold} />
                <Text style={[typography.bodySm, { color: colors.textMuted }]}>{busy === 'hear' ? 'กำลังฟังที่คุณพูด' : 'น้อง Eve กำลังคิด'}</Text>
              </View>
            ) : null
          }
        />

        <View style={[styles.composer, bottom, { backgroundColor: colors.surface, borderTopColor: colors.divider }]}>
          {!!photo && (
            <View style={styles.attached}>
              <Image source={{ uri: photo }} style={styles.thumb} contentFit="cover" accessibilityLabel="รูปที่เลือกไว้" />
              <Text style={[typography.bodySm, styles.flex, { color: colors.textMuted }]}>พิมพ์คำถามเพิ่มได้ หรือกดส่งเลย</Text>
              <Pressable onPress={() => setPhoto(null)} hitSlop={8} style={styles.iconBtn} accessibilityRole="button" accessibilityLabel="เอารูปออก">
                <Icon name="x-circle" size={22} color={colors.textMuted} />
              </Pressable>
            </View>
          )}
          {mic.seconds !== null ? (
            <View style={styles.inputRow}>
              <View style={[styles.recDot, { backgroundColor: colors.danger }]} />
              <Text style={[typography.bodyStrong, styles.flex, { color: colors.text }]}>
                กำลังฟัง {mic.seconds}/{MAX_SECONDS} วินาที
              </Text>
              <Button3D title="ยกเลิก" size="sm" variant="ghost" onPress={mic.cancel} />
              <Button3D title="ส่ง" size="sm" variant="success" icon="paper-plane-tilt" onPress={mic.send} />
            </View>
          ) : (
            <View style={styles.inputRow}>
              {status?.photo === true && (
                <Pressable onPress={() => setPhotoMenu(true)} disabled={busy !== null} style={styles.iconBtn} accessibilityRole="button" accessibilityLabel="ส่งรูปหรือสลิป">
                  <Icon name="camera" size={22} color={colors.goldDeep} />
                </Pressable>
              )}
              <TextInput
                value={text}
                onChangeText={setText}
                placeholder="ถามน้อง Eve ได้เลย"
                placeholderTextColor={colors.textFaint}
                multiline
                maxLength={MAX_TEXT}
                accessibilityLabel="ข้อความถึงน้อง Eve"
                style={[styles.input, typography.body, { backgroundColor: colors.inset, color: colors.text, borderColor: colors.border }]}
              />
              {micReady && !text.trim() && !photo ? (
                <Pressable
                  onPress={startMic}
                  disabled={busy !== null}
                  style={[styles.sendBtn, { backgroundColor: colors.navyFill, opacity: busy ? 0.5 : 1 }]}
                  accessibilityRole="button"
                  accessibilityLabel="พูดกับน้อง Eve"
                >
                  <Icon name="microphone" size={20} color={palette.white} weight="fill" />
                </Pressable>
              ) : (
                <Pressable
                  onPress={submit}
                  disabled={!canSend}
                  style={[styles.sendBtn, { backgroundColor: colors.navyFill, opacity: canSend ? 1 : 0.5 }]}
                  accessibilityRole="button"
                  accessibilityLabel="ส่งข้อความ"
                >
                  <Icon name="paper-plane-tilt" size={20} color={palette.white} weight="fill" />
                </Pressable>
              )}
            </View>
          )}
        </View>
      </Screen>

      <Modal visible={photoMenu || !!reporting} transparent animationType="fade" onRequestClose={() => { setPhotoMenu(false); setReporting(null); }}>
        <Pressable style={[styles.backdrop, { backgroundColor: colors.overlay }]} onPress={() => { setPhotoMenu(false); setReporting(null); }}>
          <Pressable style={[styles.sheet, { backgroundColor: colors.card, paddingBottom: insets.bottom + spacing.lg }]} onPress={() => undefined}>
            {photoMenu ? (
              <>
                <Text style={[typography.h3, { color: colors.textStrong }]}>ส่งรูปให้น้อง Eve</Text>
                <Text style={[typography.bodySm, { color: colors.textMuted }]}>ให้ช่วยดูสินค้า หน้าจอที่ติดปัญหา หรือตรวจสลิปโอนเงินได้</Text>
                <Button3D title="ถ่ายรูป" icon="camera" fullWidth onPress={() => choosePhoto(takeListingPhoto)} />
                <Button3D title="เลือกจากคลังรูป" icon="image" variant="secondary" fullWidth onPress={() => choosePhoto(() => pickListingPhotosFromLibrary(1))} />
              </>
            ) : (
              <>
                <Text style={[typography.h3, { color: colors.textStrong }]}>รายงานคำตอบนี้</Text>
                <Text style={[typography.bodySm, { color: colors.textMuted }]}>ทีมงานจะได้รับคำตอบนี้พร้อมคำถามก่อนหน้า เพื่อตรวจและแก้ไข</Text>
                {(status?.report_reasons ?? [{ code: 'other', label: 'แจ้งทีมงาน' }]).map((reason) => (
                  <Pressable
                    key={reason.code}
                    onPress={() => sendReport(reason.code)}
                    accessibilityRole="button"
                    style={[styles.reason, { borderBottomColor: colors.divider }]}
                  >
                    <Text style={[typography.body, styles.flex, { color: colors.text }]}>{reason.label}</Text>
                    <Icon name="caret-right" size={16} color={colors.textFaint} />
                  </Pressable>
                ))}
              </>
            )}
          </Pressable>
        </Pressable>
      </Modal>
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  aiNotice: {
    marginTop: spacing.sm,
    paddingHorizontal: spacing.lg,
  },
  aiNoticeText: {
    textAlign: 'center',
  },
  flex: { flex: 1 },
  center: { alignItems: 'center', justifyContent: 'center' },
  headerRight: { flexDirection: 'row', gap: spacing.sm },
  hero: { alignItems: 'center', paddingBottom: spacing.sm },
  list: { paddingHorizontal: spacing.md, paddingVertical: spacing.md, gap: spacing.md, flexGrow: 1 },
  row: { flexDirection: 'row' },
  rowMine: { justifyContent: 'flex-end' },
  rowEve: { justifyContent: 'flex-start' },
  col: { maxWidth: '86%', gap: spacing.sm },
  bubble: { borderRadius: radii.lg, borderWidth: StyleSheet.hairlineWidth, paddingHorizontal: spacing.md, paddingVertical: spacing.sm, gap: spacing.sm },
  photo: { width: 200, height: 200, borderRadius: radii.md },
  product: { flexDirection: 'row', alignItems: 'center', gap: spacing.md, padding: spacing.sm, borderRadius: radii.md, borderWidth: StyleSheet.hairlineWidth },
  productImage: { width: 56, height: 56, borderRadius: radii.sm },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm },
  chip: { minHeight: 40, justifyContent: 'center', paddingHorizontal: spacing.md, borderRadius: radii.pill, borderWidth: 1 },
  report: { flexDirection: 'row', alignItems: 'center', gap: 4, alignSelf: 'flex-start', paddingHorizontal: spacing.xs },
  waiting: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm, paddingTop: spacing.md },
  composer: { borderTopWidth: StyleSheet.hairlineWidth, paddingTop: spacing.sm, paddingHorizontal: spacing.sm, gap: spacing.sm },
  attached: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm },
  thumb: { width: 52, height: 52, borderRadius: radii.sm },
  inputRow: { flexDirection: 'row', alignItems: 'flex-end', gap: spacing.xs },
  iconBtn: { width: 44, height: 44, alignItems: 'center', justifyContent: 'center' },
  input: {
    flex: 1,
    minHeight: 44,
    maxHeight: 120,
    borderRadius: radii.lg,
    borderWidth: StyleSheet.hairlineWidth,
    paddingHorizontal: spacing.md,
    paddingTop: 10,
    paddingBottom: 10,
  },
  sendBtn: { width: 44, height: 44, borderRadius: 22, alignItems: 'center', justifyContent: 'center' },
  recDot: { width: 12, height: 12, borderRadius: 6, marginHorizontal: spacing.sm, alignSelf: 'center' },
  backdrop: { flex: 1, justifyContent: 'flex-end' },
  sheet: { borderTopLeftRadius: radii.xxl, borderTopRightRadius: radii.xxl, padding: spacing.lg, gap: spacing.md },
  reason: { flexDirection: 'row', alignItems: 'center', minHeight: 48, borderBottomWidth: StyleSheet.hairlineWidth },
});
