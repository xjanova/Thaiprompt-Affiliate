/**
 * อนุญาตให้แอพจันทราเข้าสู่ระบบด้วยบัญชี Thaiprompt นี้ (thaiprompt://juntra-link)
 *
 * เปิดจาก JuntraLinkActivity (modules/juntra-link) หลังตรวจแล้วว่าผู้เรียกคือแอพจันทราตัวจริง
 * ตั๋วอ่านจากโมดูลเนทีฟเท่านั้น — ไม่รับตั๋วจากพารามิเตอร์ของลิงก์ (ลิงก์จากเว็บปลอมคำขอไม่ได้)
 * ไม่ได้กดอะไร = ไม่ส่งอะไรไปเซิร์ฟเวอร์ · ไม่อนุญาต = ทิ้งตั๋ว แอพจันทราหมดเวลาเอง
 */

import React, { useCallback, useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { router, useFocusEffect } from 'expo-router';
import { Screen } from '@/components/ui/Screen';
import { Text } from '@/components/ui/Text';
import { Button3D } from '@/components/ui/Button3D';
import { useAuthStore } from '@/stores/authStore';
import { approveJuntraLogin } from '@/services/juntraLink';
import { clearJuntraTicket, pendingJuntraTicket, returnToJuntra } from '@/modules/juntra-link';
import { useTheme, spacing, typography } from '@/theme';

export default function JuntraLinkScreen() {
  const { colors } = useTheme();
  const isAuthenticated = useAuthStore((state) => state.isAuthenticated);
  const user = useAuthStore((state) => state.user);
  const [ticket, setTicket] = useState<string | null>(() => pendingJuntraTicket());
  const [error, setError] = useState<string | null>(null);
  const [done, setDone] = useState(false);

  // กลับมาหน้านี้หลังไปเข้าสู่ระบบ / ตั๋วหมดอายุระหว่างเปิดค้าง — อ่านจากโมดูลใหม่ทุกครั้ง
  useFocusEffect(
    useCallback(() => {
      if (!done) setTicket(pendingJuntraTicket());
    }, [done])
  );

  const leave = () => {
    if (router.canGoBack()) router.back();
    else router.replace('/(tabs)');
  };

  const approve = async () => {
    const current = pendingJuntraTicket();
    if (!current || current !== ticket) {
      setTicket(current);
      setError('คำขอหมดอายุแล้ว กรุณาเริ่มใหม่จากแอพจันทรา');
      return;
    }
    setError(null);
    const result = await approveJuntraLogin(current);
    if (!result.ok) {
      // ตั๋วใช้ไม่ได้อีกแล้ว = ทิ้ง · ล่มชั่วคราว = เก็บไว้ให้กดซ้ำ
      if (result.reason === 'used' || result.reason === 'invalid') {
        clearJuntraTicket();
        setTicket(null);
      }
      setError(result.message);
      return;
    }
    clearJuntraTicket();
    setDone(true);
    if (!returnToJuntra()) leave();
  };

  const decline = () => {
    clearJuntraTicket();
    setTicket(null);
    if (!returnToJuntra()) leave();
  };

  const body = () => {
    if (done) {
      return (
        <>
          <Text style={[typography.h3, { color: colors.textStrong }]}>อนุญาตแล้ว</Text>
          <Text style={[typography.body, styles.text, { color: colors.textMuted }]}>
            กลับไปที่แอพจันทราได้เลย ระบบจะเข้าสู่ระบบให้อัตโนมัติ
          </Text>
          <Button3D title="กลับหน้าแรก" variant="ghost" fullWidth onPress={leave} />
        </>
      );
    }
    if (!ticket) {
      return (
        <>
          <Text style={[typography.h3, { color: colors.textStrong }]}>ไม่พบคำขอเข้าสู่ระบบ</Text>
          <Text style={[typography.body, styles.text, { color: colors.textMuted }]}>
            เริ่มจากปุ่ม "เข้าสู่ระบบด้วยแอพ Thaiprompt" ในแอพจันทรา คำขอมีอายุ 5 นาที
          </Text>
          {error ? <Text style={[typography.body, styles.text, { color: colors.danger }]}>{error}</Text> : null}
          <Button3D title="กลับ" variant="ghost" fullWidth onPress={leave} />
        </>
      );
    }
    if (!isAuthenticated) {
      return (
        <>
          <Text style={[typography.h3, { color: colors.textStrong }]}>เข้าสู่ระบบ Thaiprompt ก่อน</Text>
          <Text style={[typography.body, styles.text, { color: colors.textMuted }]}>
            แอพจันทราขอใช้บัญชี Thaiprompt ของคุณ เข้าสู่ระบบแล้วกลับมาที่หน้านี้เพื่อกดอนุญาต
          </Text>
          <Button3D title="เข้าสู่ระบบ" fullWidth onPress={() => router.push('/login')} />
          <Button3D title="ไม่อนุญาต" variant="ghost" fullWidth onPress={decline} />
        </>
      );
    }
    return (
      <>
        <Text style={[typography.h3, { color: colors.textStrong }]}>ให้แอพจันทราเข้าสู่ระบบด้วยบัญชีนี้?</Text>
        <Text style={[typography.body, styles.text, { color: colors.text }]}>
          {user?.name || 'บัญชีของคุณ'}
          {user?.email ? `\n${user.email}` : ''}
        </Text>
        <Text style={[typography.caption, styles.text, { color: colors.textMuted }]}>
          แอพจันทราจะเห็นชื่อ อีเมล และรหัสบัญชี Thaiprompt ของคุณ กดอนุญาตเฉพาะเมื่อคุณเพิ่งกดปุ่มนี้ในแอพจันทราเอง
        </Text>
        {error ? <Text style={[typography.body, styles.text, { color: colors.danger }]}>{error}</Text> : null}
        <Button3D title="อนุญาต" loadingText="กำลังอนุญาต..." fullWidth onPress={approve} />
        <Button3D title="ไม่อนุญาต" variant="ghost" fullWidth onPress={decline} />
      </>
    );
  };

  return (
    <Screen title="เข้าสู่ระบบแอพจันทรา" showBack onBack={leave}>
      <View style={styles.body}>{body()}</View>
    </Screen>
  );
}

const styles = StyleSheet.create({
  body: {
    gap: spacing.md,
    paddingVertical: spacing.xl,
  },
  text: {
    lineHeight: 24,
  },
});
