/**
 * LivePlayer — กรอบวิดีโอไลฟ์สด (เครื่องเล่น Cloudflare Stream ใน WebView) อัตราส่วน 16:9
 *
 * - ใช้ playback.player_url ตัวเดียวกับหน้าเว็บ (/live/{id}) — ไลฟ์อยู่ = เล่นเอง (ปิดเสียงไว้ก่อน แตะเพื่อเปิดเสียง)
 * - player_url เป็น null (ยังไม่เริ่ม / จบแล้วไม่มีไฟล์อัด) → ภาพปก + ข้อความสถานะแทน
 * - react-native-webview เป็น native module → โหลดแบบ lazy (build ที่ไม่มี = การ์ดแจ้งให้อัปเดตแอป ไม่ล้มทั้งแอป)
 * - หน้าเล่นห้ามพาออกไปโดเมนอื่น (กดโลโก้แล้วหลุดออกจากไลฟ์)
 * - WebContent ถูกระบบปิด (เบื้องหลังนาน / หน่วยความจำต่ำ) → โหลดใหม่เอง
 */

import React, { useCallback, useMemo, useState } from 'react';
import { ActivityIndicator, StyleSheet, View } from 'react-native';
import { Image } from 'expo-image';
import type { WebView as WebViewType } from 'react-native-webview';
import { Text } from '@/components/ui/Text';
import { Button3D, Icon } from '@/components/ui';
import { useTheme, palette, radii, spacing, typography } from '@/theme';

let webViewComponent: typeof WebViewType | null | undefined;
const loadWebView = (): typeof WebViewType | null => {
  if (webViewComponent !== undefined) return webViewComponent;
  try {
    // eslint-disable-next-line @typescript-eslint/no-require-imports
    webViewComponent = (require('react-native-webview') as { WebView: typeof WebViewType }).WebView ?? null;
  } catch {
    webViewComponent = null;
  }
  return webViewComponent;
};

/** รับเฉพาะ https ของ Cloudflare Stream (กันค่าแปลกจาก server ไปเปิดเว็บอื่น) */
const playerHost = (url: string | null): string | null => {
  if (!url) return null;
  const m = /^https:\/\/([a-z0-9.-]+)\//i.exec(url);
  if (!m) return null;
  const host = m[1].toLowerCase();
  return host.endsWith('.cloudflarestream.com') || host === 'iframe.videodelivery.net' || host === 'videodelivery.net'
    ? host
    : null;
};

export interface LivePlayerProps {
  playerUrl: string | null;
  /** ไลฟ์อยู่ → เล่นอัตโนมัติ · ดูย้อนหลัง → ให้ผู้ใช้กดเล่นเอง */
  isLive: boolean;
  cover: string | null;
  /** ข้อความเมื่อยังไม่มีวิดีโอ (เช่น "ไลฟ์ยังไม่เริ่ม") */
  placeholder: string;
}

export const LivePlayer: React.FC<LivePlayerProps> = ({ playerUrl, isLive, cover, placeholder }) => {
  const { colors } = useTheme();
  const WebView = useMemo(loadWebView, []);
  const [webKey, setWebKey] = useState(0);
  const [loading, setLoading] = useState(true);
  const [failed, setFailed] = useState(false);

  const host = playerHost(playerUrl);
  const src = host && playerUrl ? playerUrl + (isLive ? '?autoplay=true&muted=true' : '') : null;

  const reload = useCallback(() => {
    setFailed(false);
    setLoading(true);
    setWebKey((k) => k + 1);
  }, []);

  if (!src) {
    return (
      <View style={[styles.frame, styles.center, { backgroundColor: colors.navyFill }]}>
        {!!cover && <Image source={{ uri: cover }} style={[StyleSheet.absoluteFill, styles.dim]} contentFit="cover" />}
        <Icon name={isLive ? 'broadcast' : 'play-circle'} size={34} color={colors.goldLight} />
        <Text style={[typography.bodyStrong, styles.centerText, { color: colors.onHeader }]}>{placeholder}</Text>
      </View>
    );
  }

  if (!WebView) {
    return (
      <View style={[styles.frame, styles.center, { backgroundColor: colors.navyFill }]}>
        <Icon name="warning-circle" size={30} color={colors.goldLight} />
        <Text style={[typography.bodySm, styles.centerText, { color: colors.onHeader }]}>
          แอปรุ่นนี้ยังเล่นวิดีโอไลฟ์ไม่ได้ อัปเดตแอปก่อนนะ
        </Text>
      </View>
    );
  }

  return (
    <View style={[styles.frame, { backgroundColor: palette.black }]}>
      <WebView
        key={`${webKey}:${src}`}
        source={{ uri: src }}
        originWhitelist={['https://*']}
        onShouldStartLoadWithRequest={(req) => {
          // iframe ย่อยโหลดได้ · หน้าหลักต้องอยู่ที่โฮสต์ของเครื่องเล่นเท่านั้น
          if ((req as { isTopFrame?: boolean }).isTopFrame === false) return true;
          return playerHost(req.url) === host;
        }}
        onLoadEnd={() => setLoading(false)}
        onError={() => {
          setLoading(false);
          setFailed(true);
        }}
        onRenderProcessGone={reload}
        onContentProcessDidTerminate={reload}
        javaScriptEnabled
        domStorageEnabled
        allowsInlineMediaPlayback
        mediaPlaybackRequiresUserAction={false}
        allowsFullscreenVideo
        allowFileAccess={false}
        allowsLinkPreview={false}
        setSupportMultipleWindows={false}
        javaScriptCanOpenWindowsAutomatically={false}
        mixedContentMode="never"
        scrollEnabled={false}
        bounces={false}
        overScrollMode="never"
        style={styles.web}
        containerStyle={styles.web}
      />
      {loading && !failed && (
        <View style={[StyleSheet.absoluteFill, styles.center]} pointerEvents="none">
          <ActivityIndicator color={colors.goldLight} size="large" />
        </View>
      )}
      {failed && (
        <View style={[StyleSheet.absoluteFill, styles.center, { backgroundColor: colors.navyFill }]}>
          <Icon name="wifi-slash" size={28} color={colors.goldLight} />
          <Text style={[typography.bodySm, styles.centerText, { color: colors.onHeader }]}>โหลดวิดีโอไม่สำเร็จ</Text>
          <Button3D title="ลองโหลดใหม่" icon="arrows-clockwise" size="sm" variant="primary" onPress={reload} />
        </View>
      )}
    </View>
  );
};

const styles = StyleSheet.create({
  frame: {
    width: '100%',
    aspectRatio: 16 / 9,
    borderRadius: radii.lg,
    overflow: 'hidden',
  },
  web: {
    flex: 1,
    backgroundColor: palette.black,
  },
  center: {
    alignItems: 'center',
    justifyContent: 'center',
    padding: spacing.lg,
    gap: spacing.sm,
  },
  centerText: {
    textAlign: 'center',
  },
  dim: {
    opacity: 0.3,
  },
});
