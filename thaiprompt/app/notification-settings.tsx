/**
 * ตั้งค่าการแจ้งเตือน — ธีมรอยัล น้ำเงินกรมท่า-ทอง
 *
 * - สถานะสิทธิ์แจ้งเตือนของเครื่อง + ปุ่มเปิด (ขอสิทธิ์ของระบบ → ลงทะเบียน push token กับ server)
 * - ปฏิเสธถาวร → พาไปตั้งค่าเครื่อง · กลับมาจากตั้งค่า → ตรวจสิทธิ์ใหม่อัตโนมัติ
 * - ประเภทการแจ้งเตือน = ช่องแจ้งเตือนจริงของ Android (ออเดอร์/ข้อความ/โปรโมชั่น ฯลฯ) ปิดเปิดได้ในตั้งค่าเครื่อง
 *   (ไม่มีสวิตช์หลอกที่กดแล้วไม่ได้บันทึกที่ไหน)
 * - ทดสอบ = ให้เซิร์ฟเวอร์ยิง push จริงมาที่เครื่อง (2026-10-13) — เดิมเป็นแจ้งเตือนในเครื่องเอง
 *   ทำให้ดูเหมือนใช้ได้ทั้งที่เซิร์ฟเวอร์ส่งไม่ถึง · ยังไม่ได้ผูก token → ลงทะเบียนใหม่แล้วลองอีกครั้ง
 * - ไม่แสดง push token บนจอ (PLAY-22)
 * - 🚨 แจ้งเตือนสำคัญ (ออเดอร์ร้าน / ไรเดอร์ถึงร้าน / งานใหม่): ปิดในแอปไม่ได้ หยุดเมื่อปิดร้านหรือหยุดรับงาน
 *   ร้านและไรเดอร์เห็นผลตรวจเครื่องพร้อมปุ่มแก้ (AlertHealthBanner)
 * - 🔊 เสียงน้องพร้อม: สวิตช์รายเครื่อง (ส่งไปกับการลงทะเบียน token) + กดฟังเสียงแต่ละสถานการณ์ผ่านช่องแจ้งเตือนจริง
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Alert, AppState, Linking, Platform, StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import * as Notifications from 'expo-notifications';
import { router } from 'expo-router';
import { useAuthStore } from '@/stores/authStore';
import {
  getVoiceAlertsEnabled,
  isPushNotificationSupported,
  previewVoiceAlert,
  registerForPushNotifications,
  requestNotificationPermission,
  setVoiceAlertsEnabled,
} from '@/services/notifications';
import { sendTestPush } from '@/services/api/accountApi';
import { checkIsSeller } from '@/services/api/merchantApi';
import { checkIsFreshMarketSeller } from '@/services/api/taladsodSellerApi';
import { getRiderStatus } from '@/services/api/riderApi';
import { AlertHealthBanner } from '@/components/alerts/AlertHealthBanner';
import { Button3D, Card3D, Chip, EmptyState, Icon, Pill, Screen, resultHaptic, type IconName } from '@/components/ui';
import { MenuGroup, MenuRow, ThemedSwitch, type MenuTone } from '@/components/profile';
import { VOICE_ALERT_CLIPS, VOICE_ROLE_LABEL, type VoiceAlertRole } from '@/constants/voiceAlerts';

/** แท็บฟังเสียงน้องพร้อมตามบทบาท */
const VOICE_ROLES: Array<{ role: VoiceAlertRole; icon: IconName }> = [
  { role: 'seller', icon: 'storefront' },
  { role: 'buyer', icon: 'shopping-bag' },
  { role: 'rider', icon: 'moped' },
];
import { useTheme, radii, spacing, typography } from '@/theme';

type PermissionState = 'granted' | 'denied' | 'undetermined';

/** ช่องแจ้งเตือนของแอป (ตรงกับ setNotificationChannelAsync ใน services/notifications) */
const CHANNELS: Array<{ id: string; name: string; desc: string; icon: IconName; tone: MenuTone }> = [
  { id: 'orders', name: 'ออเดอร์และงานส่ง', desc: 'ออเดอร์ใหม่ สถานะจัดส่ง งานไรเดอร์', icon: 'receipt', tone: 'success' },
  { id: 'important', name: 'สำคัญ', desc: 'ความปลอดภัยบัญชี การเงิน', icon: 'shield-check', tone: 'danger' },
  { id: 'messages', name: 'ข้อความ', desc: 'ข้อความจากร้าน ทีมงาน และเรื่องที่แจ้ง', icon: 'chat-circle-dots', tone: 'info' },
  { id: 'promotions', name: 'โปรโมชั่น', desc: 'ข่าวสารและดีลพิเศษ (เสียงเบา)', icon: 'gift', tone: 'warning' },
  { id: 'default', name: 'ทั่วไป', desc: 'แจ้งเตือนอื่นๆ จากแอป', icon: 'bell', tone: 'gold' },
];

const openDeviceSettings = () => {
  Linking.openSettings().catch(() => {
    Alert.alert('เปิดตั้งค่าไม่ได้', 'ไปที่ตั้งค่าเครื่อง > แอป > Thai Prompt APP > การแจ้งเตือน');
  });
};

export default function NotificationSettingsScreen() {
  const { colors } = useTheme();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const userId = useAuthStore((s) => (s.isAuthenticated ? (s.user?.id ?? null) : null));

  const [loading, setLoading] = useState(true);
  const [permission, setPermission] = useState<PermissionState>('undetermined');
  const [canAskAgain, setCanAskAgain] = useState(true);
  const [supported] = useState(isPushNotificationSupported());
  const [enabling, setEnabling] = useState(false);

  const mountedRef = useRef(true);
  const enablingRef = useRef(false);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const checkPermission = useCallback(async () => {
    try {
      const res = await Notifications.getPermissionsAsync();
      if (!mountedRef.current) return;
      setPermission(res.status === 'granted' ? 'granted' : res.status === 'denied' ? 'denied' : 'undetermined');
      setCanAskAgain(res.canAskAgain !== false);
    } catch {
      // อ่านสิทธิ์ไม่ได้ → ถือว่ายังไม่ได้เปิด
    } finally {
      if (mountedRef.current) setLoading(false);
    }
  }, []);

  useEffect(() => {
    checkPermission();
    // กลับมาจากตั้งค่าเครื่อง → ตรวจใหม่
    const sub = AppState.addEventListener('change', (state) => {
      if (state === 'active') checkPermission();
    });
    return () => sub.remove();
  }, [checkPermission]);

  const enable = async () => {
    if (enablingRef.current) return;
    if (permission === 'denied' && !canAskAgain) {
      openDeviceSettings();
      return;
    }
    enablingRef.current = true;
    setEnabling(true);
    try {
      const granted = await requestNotificationPermission();
      if (!mountedRef.current) return;
      if (!granted) {
        await checkPermission();
        Alert.alert('ยังไม่ได้เปิดแจ้งเตือน', 'เปิดได้ในตั้งค่าเครื่อง จะได้ไม่พลาดออเดอร์และงานส่งนะ', [
          { text: 'ไว้ก่อน', style: 'cancel' },
          { text: 'เปิดการตั้งค่า', onPress: openDeviceSettings },
        ]);
        return;
      }
      setPermission('granted');
      if (isAuthenticated) {
        const token = await registerForPushNotifications();
        if (!mountedRef.current) return;
        if (!token) {
          Alert.alert('เปิดแล้ว แต่ยังลงทะเบียนเครื่องนี้กับระบบไม่สำเร็จ', 'ลองกดอีกครั้งภายหลัง ถ้ายังไม่ได้ ให้อัปเดตแอปเป็นรุ่นล่าสุด');
          return;
        }
      }
      resultHaptic('success');
    } finally {
      enablingRef.current = false;
      if (mountedRef.current) setEnabling(false);
    }
  };

  const [testing, setTesting] = useState(false);
  const testingRef = useRef(false);

  const sendTest = async () => {
    if (testingRef.current) return;
    testingRef.current = true;
    setTesting(true);
    try {
      let result = await sendTestPush();
      // ยังไม่ได้ผูก token กับบัญชี → ลงทะเบียนใหม่แล้วลองอีกครั้ง
      if (!result.success && result.code === 'NO_PUSH_TOKEN') {
        const token = await registerForPushNotifications();
        if (token) {
          result = await sendTestPush();
        }
      }
      if (!mountedRef.current) return;
      if (result.success) {
        resultHaptic('success');
        Alert.alert('ส่งแล้ว', 'รอสักครู่ แจ้งเตือนทดสอบจะเด้งขึ้นที่เครื่องนี้ ถ้าไม่ขึ้นภายใน 1 นาที ลองปิดแล้วเปิดแอปใหม่');
      } else {
        resultHaptic('error');
        Alert.alert('ยังส่งแจ้งเตือนไม่ได้', result.message);
      }
    } finally {
      testingRef.current = false;
      if (mountedRef.current) setTesting(false);
    }
  };

  // ---------- 🔊 เสียงน้องพร้อม ----------
  const [voiceOn, setVoiceOn] = useState(true);
  const [voiceRole, setVoiceRole] = useState<VoiceAlertRole>('seller');
  const [playing, setPlaying] = useState<string | null>(null);
  const voiceSavingRef = useRef(false);

  useEffect(() => {
    getVoiceAlertsEnabled().then((on) => {
      if (mountedRef.current) setVoiceOn(on);
    });
  }, []);

  const toggleVoice = async (next: boolean) => {
    if (voiceSavingRef.current) return;
    voiceSavingRef.current = true;
    setVoiceOn(next);
    try {
      const saved = await setVoiceAlertsEnabled(next);
      if (!mountedRef.current) return;
      if (!saved && isAuthenticated && permission === 'granted') {
        Alert.alert('บันทึกในเครื่องแล้ว', 'ยังส่งค่าไปที่ระบบไม่ได้ ระบบจะอัปเดตให้ตอนเปิดแอปครั้งหน้า');
      }
      resultHaptic('success');
    } finally {
      voiceSavingRef.current = false;
    }
  };

  const playVoice = async (key: string) => {
    if (playing) return;
    setPlaying(key);
    try {
      const ok = await previewVoiceAlert(key);
      if (!mountedRef.current) return;
      if (!ok) {
        Alert.alert('ยังเล่นเสียงไม่ได้', 'เปิดการแจ้งเตือนของแอปก่อน แล้วลองกดฟังอีกครั้ง');
      }
    } finally {
      // กันกดรัวระหว่างเสียงกำลังพูด (คลิปยาวไม่เกินราว 8 วินาที)
      setTimeout(() => {
        if (mountedRef.current) setPlaying(null);
      }, 1500);
    }
  };

  // ---------- 🚨 แจ้งเตือนสำคัญ: เฉพาะบัญชีที่เป็นร้านหรือไรเดอร์ ----------
  const [workRoles, setWorkRoles] = useState({ shop: false, rider: false });

  useEffect(() => {
    setWorkRoles({ shop: false, rider: false });
    if (userId === null) return undefined;
    let current = true;
    Promise.all([
      checkIsSeller(userId).catch(() => false),
      checkIsFreshMarketSeller(userId).catch(() => false),
      getRiderStatus()
        .then((res) => res.success && !!res.data?.rider)
        .catch(() => false),
    ]).then(([seller, freshSeller, rider]) => {
      if (current) setWorkRoles({ shop: seller || freshSeller, rider });
    });
    return () => {
      current = false;
    };
  }, [userId]);

  // เป็นทั้งร้านและไรเดอร์ → ดูตามแท็บเสียงที่เลือกอยู่
  const alertRole =
    workRoles.rider && (!workRoles.shop || voiceRole === 'rider') ? 'rider' : workRoles.shop ? 'shop' : null;

  if (loading) {
    return (
      <Screen title="การแจ้งเตือน" scroll={false}>
        <ActivityIndicator size="large" color={colors.gold} style={styles.loader} />
      </Screen>
    );
  }

  const granted = permission === 'granted';

  return (
    <Screen title="การแจ้งเตือน" subtitle="ไม่พลาดออเดอร์ งานส่ง และความเคลื่อนไหวของเงิน">
      {!supported && (
        <View style={[styles.notice, { backgroundColor: colors.warningSoft }]}>
          <Icon name="warning" size={20} color={colors.warning} weight="fill" />
          <View style={styles.flex}>
            <Text style={[typography.bodyStrong, { color: colors.warning }]}>เครื่องนี้รับแจ้งเตือนไม่ได้</Text>
            <Text style={[typography.bodySm, { color: colors.textMuted }]}>
              อีมูเลเตอร์ไม่รองรับการแจ้งเตือน ลองบนมือถือจริงนะ
            </Text>
          </View>
        </View>
      )}

      {/* ---------- สถานะ ---------- */}
      <Card3D gradientBorder padding={spacing.lg} style={styles.block}>
        <View style={styles.statusRow}>
          <View style={[styles.statusIcon, { backgroundColor: granted ? colors.successSoft : colors.dangerSoft }]}>
            <Icon
              name={granted ? 'bell-ringing' : 'bell-simple'}
              size={28}
              color={granted ? colors.success : colors.danger}
              weight="fill"
            />
          </View>
          <View style={styles.flex}>
            <Text style={[typography.h2, { color: colors.textStrong }]}>{granted ? 'เปิดแจ้งเตือนอยู่' : 'ยังไม่ได้เปิดแจ้งเตือน'}</Text>
            <Text style={[typography.bodySm, { color: colors.textMuted }]}>
              {granted
                ? 'ออเดอร์ใหม่และงานส่งจะเด้งทันที'
                : permission === 'denied' && !canAskAgain
                  ? 'ถูกปิดไว้ในตั้งค่าเครื่อง แตะปุ่มด้านล่างเพื่อไปเปิด'
                  : 'เปิดไว้จะได้ไม่พลาดออเดอร์และงานส่ง'}
            </Text>
          </View>
          <Pill label={granted ? 'เปิด' : 'ปิด'} tone={granted ? 'success' : 'danger'} size="md" />
        </View>

        {granted ? (
          <View style={styles.buttons}>
            <Button3D title={testing ? 'กำลังส่ง…' : 'ทดสอบ'} icon="paper-plane-tilt" variant="secondary" onPress={sendTest} disabled={testing} style={styles.flex} />
            <Button3D title="ดูการแจ้งเตือน" icon="bell" variant="navy" onPress={() => router.push('/notifications')} style={styles.flex} />
          </View>
        ) : (
          <Button3D
            title={permission === 'denied' && !canAskAgain ? 'เปิดในตั้งค่าเครื่อง' : 'เปิดการแจ้งเตือน'}
            icon="bell-ringing"
            size="lg"
            fullWidth
            disabled={!supported}
            loading={enabling}
            onPress={enable}
            style={styles.gapTop}
          />
        )}
      </Card3D>

      {/* ---------- 🚨 แจ้งเตือนสำคัญ ---------- */}
      {alertRole && (
        <>
          <MenuGroup
            title="แจ้งเตือนสำคัญ"
            subtitle={
              Platform.OS === 'android'
                ? 'ดังแม้ปิดเสียงเครื่อง ใช้ระดับเสียงปลุก ปิดในแอปไม่ได้'
                : 'ปิดในแอปไม่ได้ · iPhone ต้องเปิดสวิตช์เสียงข้างเครื่องไว้'
            }
          >
            {workRoles.shop && (
              <MenuRow
                icon="storefront"
                tone="danger"
                title="ออเดอร์เข้า ไรเดอร์ใกล้ถึงร้าน"
                subtitle="ดังทุกครั้งที่ร้านเปิดอยู่ หยุดเมื่อปิดร้านเท่านั้น"
              />
            )}
            {workRoles.rider && (
              <MenuRow icon="moped" tone="danger" title="งานใหม่ของไรเดอร์" subtitle="ดังระหว่างเปิดรับงาน หยุดเมื่อปิดรับงาน" />
            )}
          </MenuGroup>
          {granted && <AlertHealthBanner key={alertRole} role={alertRole} always style={styles.alertBox} />}
        </>
      )}

      {/* ---------- 🔊 เสียงน้องพร้อม ---------- */}
      <MenuGroup title="เสียงน้องพร้อม" subtitle="ออเดอร์เข้า ไรเดอร์ใกล้ถึง ถึงเวลาสแกนรับของ — น้องพร้อมพูดบอกทันที แม้ปิดแอปอยู่">
        <MenuRow
          icon="bell-ringing"
          tone="gold"
          title="เปิดเสียงน้องพร้อม"
          subtitle={
            voiceOn
              ? 'แจ้งเตือนออเดอร์และไรเดอร์เป็นเสียงพูด'
              : alertRole
                ? 'ปิดอยู่ เรื่องทั่วไปเป็นเสียงปกติ ส่วนแจ้งเตือนสำคัญยังดังเหมือนเดิม'
                : 'ปิดอยู่ แจ้งเตือนเป็นเสียงปกติของเครื่อง'
          }
          right={<ThemedSwitch value={voiceOn} onValueChange={toggleVoice} accessibilityLabel="เปิดเสียงน้องพร้อม" />}
        />
        {voiceOn && (
          <View style={styles.voiceRoles}>
            {VOICE_ROLES.map(({ role, icon }) => (
              <Chip
                key={role}
                label={VOICE_ROLE_LABEL[role]}
                icon={<Icon name={icon} size={16} color={voiceRole === role ? colors.textStrong : colors.textMuted} />}
                selected={voiceRole === role}
                onPress={() => setVoiceRole(role)}
                size="sm"
              />
            ))}
          </View>
        )}
        {voiceOn &&
          VOICE_ALERT_CLIPS.filter((clip) => clip.role === voiceRole).map((clip) => (
            <MenuRow
              key={clip.key}
              icon="play-circle"
              tone="gold"
              title={clip.name.replace(/^[^:]+:\s*/, '')}
              subtitle={`“${clip.text}”`}
              onPress={() => playVoice(clip.key)}
              disabled={!granted || (playing !== null && playing !== clip.key)}
              right={playing === clip.key ? <ActivityIndicator size="small" color={colors.gold} /> : undefined}
              accessibilityLabel={`ฟังเสียงน้องพร้อม ${clip.name}`}
            />
          ))}
      </MenuGroup>

      {/* ---------- ประเภท ---------- */}
      <MenuGroup
        title="ประเภทการแจ้งเตือน"
        subtitle={Platform.OS === 'android' ? 'ปิด-เปิดแต่ละประเภทได้ในตั้งค่าเครื่อง' : 'ปรับเสียงและรูปแบบได้ในตั้งค่าเครื่อง'}
      >
        {CHANNELS.map((ch) => (
          <MenuRow key={ch.id} icon={ch.icon} tone={ch.tone} title={ch.name} subtitle={ch.desc} />
        ))}
        <View style={styles.channelFooter}>
          <Button3D title="ปรับในตั้งค่าเครื่อง" icon="gear-six" variant="secondary" size="sm" onPress={openDeviceSettings} />
        </View>
      </MenuGroup>

      {!isAuthenticated && (
        <EmptyState
          compact
          icon="lock-key"
          title="เข้าสู่ระบบเพื่อรับแจ้งเตือนของบัญชี"
          message="ออเดอร์ งานส่ง และกระเป๋าเงินจะแจ้งมาที่เครื่องนี้หลังเข้าสู่ระบบ"
          actionLabel="เข้าสู่ระบบ"
          onAction={() => router.push('/login')}
        />
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  loader: {
    marginTop: spacing.xxxl,
  },
  block: {
    marginBottom: spacing.xxl,
  },
  notice: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.md,
    padding: spacing.md,
    borderRadius: radii.lg,
    marginBottom: spacing.lg,
  },
  statusRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  statusIcon: {
    width: 56,
    height: 56,
    borderRadius: 19,
    alignItems: 'center',
    justifyContent: 'center',
  },
  buttons: {
    flexDirection: 'row',
    gap: spacing.sm,
    marginTop: spacing.lg,
  },
  gapTop: {
    marginTop: spacing.lg,
  },
  alertBox: {
    marginBottom: spacing.xxl,
  },
  voiceRoles: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
  },
  channelFooter: {
    padding: spacing.md,
    alignItems: 'flex-start',
  },
});
