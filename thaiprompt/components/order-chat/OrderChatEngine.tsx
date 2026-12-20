/**
 * 📞🎤 เครื่องโทร + อัด/เล่นข้อความเสียงของแชทออเดอร์ — WebView ที่ซ่อนอยู่ในหน้าแชท
 *
 * เปิดหน้า {WEBSITE}/order-chat/call-engine (resources/views/order-chat/call-engine.blade.php)
 * หน้านั้นไม่มีข้อมูลผู้ใช้และไม่เรียก API — แอปทำ signaling เองผ่าน /api/v1/order-chat/* แล้วสั่งหน้าเว็บ
 * ด้วย injectJavaScript(window.__ocCmd({...})) · หน้าเว็บตอบกลับด้วย postMessage(JSON)
 *
 * ทำไมใช้ WebView: แอปยังไม่มี native WebRTC / expo-audio — WebView ของเครื่องมี WebRTC + MediaRecorder อยู่แล้ว
 * (หลักเดียวกับหน้าส่งภาพไลฟ์ app/merchant/live/broadcast.tsx)
 *
 * ปิดตัวเองอัตโนมัติ (ปุ่มโทร/อัดเสียงถูกซ่อน) เมื่อ:
 *   - build นี้ไม่มี react-native-webview · ไม่ได้ประกาศสิทธิ์ไมโครโฟน (isMicrophoneDeclaredInBuild)
 *   - WebView ของเครื่องไม่มี RTCPeerConnection / MediaRecorder (หน้าเว็บบอกใน {type:'ready', webrtc, recorder})
 */

import React, { forwardRef, useCallback, useImperativeHandle, useRef } from 'react';
import { StyleSheet, View } from 'react-native';
import type { WebView as WebViewType, WebViewMessageEvent } from 'react-native-webview';
import { APP_INFO } from '@/config/appConfig';
import { isMicrophoneDeclaredInBuild } from '@/components/merchant/live';

// react-native-webview เป็น native module → โหลดแบบ lazy (build ที่ไม่มี = ไม่มีโทร/อัดเสียง แต่แชทยังใช้ได้)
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

/** build นี้มีของพร้อมให้เปิดเครื่องโทรไหม (ยังไม่รู้ว่า WebView ของเครื่องมี WebRTC — ต้องรอ ready) */
export const canUseCallEngine = (): boolean => !!loadWebView() && isMicrophoneDeclaredInBuild();

const ENGINE_URL = `${APP_INFO.WEBSITE.replace(/\/+$/, '')}/order-chat/call-engine`;

/** host ของ https URL (ไม่พึ่ง URL polyfill) */
const hostOf = (url: string | null | undefined): string | null => {
  if (typeof url !== 'string') return null;
  const m = /^https:\/\/([^/?#@\s]+)(?:[/?#]|$)/i.exec(url.trim());
  return m ? m[1].toLowerCase().replace(/:\d+$/, '') : null;
};
const ENGINE_HOST = hostOf(ENGINE_URL);

export type EngineEvent =
  | { type: 'ready'; webrtc: boolean; recorder: boolean; calls: boolean }
  | { type: 'mic'; ok: boolean }
  | { type: 'offer'; sdp: string }
  | { type: 'answer'; sdp: string }
  | { type: 'candidate'; candidate: { candidate: string; sdpMid?: string | null; sdpMLineIndex?: number | null } }
  | { type: 'state'; state: string }
  | { type: 'recStarted' }
  | { type: 'recTick'; seconds: number }
  | { type: 'recDone'; mime: string; ext: string; durationMs: number; base64: string }
  | { type: 'playState'; id: number | null; playing: boolean; ended: boolean }
  | { type: 'error'; scope: string; reason: string };

export type EngineCommand =
  | { cmd: 'start'; iceServers: unknown[] }
  | { cmd: 'offer' }
  | { cmd: 'answer'; sdp: string }
  | { cmd: 'remoteAnswer'; sdp: string }
  | { cmd: 'candidates'; list: unknown[] }
  | { cmd: 'mute'; on: boolean }
  | { cmd: 'hangup' }
  | { cmd: 'recStart'; maxSeconds: number }
  | { cmd: 'recStop' }
  | { cmd: 'recCancel' }
  | { cmd: 'play'; url: string; id: number }
  | { cmd: 'stopPlay' };

const EVENT_TYPES = new Set([
  'ready', 'mic', 'offer', 'answer', 'candidate', 'state', 'recStarted', 'recTick', 'recDone', 'playState', 'error',
]);

/** แปลงข้อความจากหน้าเว็บแบบปลอดภัย (ไม่ใช่ JSON / type ไม่รู้จัก = ทิ้ง) · ข้อความเสียงยาวได้ถึง ~4.5 MB */
const parseEvent = (raw: unknown): EngineEvent | null => {
  if (typeof raw !== 'string' || raw.length === 0 || raw.length > 6_000_000) return null;
  try {
    const data = JSON.parse(raw) as Record<string, unknown>;
    if (!data || typeof data !== 'object' || typeof data.type !== 'string' || !EVENT_TYPES.has(data.type)) return null;
    return data as unknown as EngineEvent;
  } catch {
    return null;
  }
};

export interface OrderChatEngineHandle {
  send: (command: EngineCommand) => void;
}

interface Props {
  onEvent: (event: EngineEvent) => void;
  /** หน้าเว็บโหลดไม่ขึ้น / WebView ล้ม → ปิดโทร+อัดเสียง (แชทยังใช้ได้) */
  onUnavailable: () => void;
}

/**
 * WebView ขนาด 1×1 (มองไม่เห็น) — ต้อง mount ค้างไว้ตลอดที่หน้าแชทเปิดอยู่ ไม่งั้นสาย/การอัดเสียงหยุด
 */
export const OrderChatEngine = forwardRef<OrderChatEngineHandle, Props>(({ onEvent, onUnavailable }, ref) => {
  const WebView = loadWebView();
  const webRef = useRef<WebViewType>(null);

  useImperativeHandle(
    ref,
    () => ({
      send: (command: EngineCommand) => {
        try {
          // JSON.stringify ปลอดภัยสำหรับฝังใน JS (ไม่มีข้อความผู้ใช้ — มีแต่ SDP/candidate/ลิงก์ไฟล์ของเรา)
          webRef.current?.injectJavaScript(`window.__ocCmd && window.__ocCmd(${JSON.stringify(command)});true;`);
        } catch {
          // WebView ถูกถอดไปแล้ว
        }
      },
    }),
    []
  );

  const onMessage = useCallback(
    (e: WebViewMessageEvent) => {
      if (!ENGINE_HOST || hostOf(e.nativeEvent.url) !== ENGINE_HOST) return;
      const event = parseEvent(e.nativeEvent.data);
      if (event) onEvent(event);
    },
    [onEvent]
  );

  if (!WebView || !ENGINE_HOST) return null;

  return (
    <View style={styles.hidden} pointerEvents="none" accessibilityElementsHidden importantForAccessibility="no-hide-descendants">
      <WebView
        ref={webRef}
        source={{ uri: ENGINE_URL }}
        originWhitelist={['https://*']}
        onShouldStartLoadWithRequest={(req) => req.url === 'about:blank' || hostOf(req.url) === ENGINE_HOST}
        onMessage={onMessage}
        onHttpError={onUnavailable}
        onError={onUnavailable}
        onRenderProcessGone={onUnavailable}
        onContentProcessDidTerminate={onUnavailable}
        javaScriptEnabled
        domStorageEnabled={false}
        allowsInlineMediaPlayback
        mediaPlaybackRequiresUserAction={false}
        mediaCapturePermissionGrantType="grantIfSameHostElseDeny"
        allowFileAccess={false}
        allowFileAccessFromFileURLs={false}
        allowUniversalAccessFromFileURLs={false}
        allowsLinkPreview={false}
        setSupportMultipleWindows={false}
        javaScriptCanOpenWindowsAutomatically={false}
        mixedContentMode="never"
        cacheEnabled
        thirdPartyCookiesEnabled={false}
        sharedCookiesEnabled={false}
        incognito
        geolocationEnabled={false}
        scrollEnabled={false}
      />
    </View>
  );
});

OrderChatEngine.displayName = 'OrderChatEngine';

const styles = StyleSheet.create({
  hidden: {
    position: 'absolute',
    width: 1,
    height: 1,
    opacity: 0,
    left: 0,
    top: 0,
    overflow: 'hidden',
  },
});
