/**
 * ArticleView — แสดงเนื้อหาบทความ (content_html ที่ server ทำความสะอาดแล้ว) ใน WebView สูงตามเนื้อหา
 *
 * - วางในหน้าจอที่เลื่อนได้ (Screen) → WebView ไม่เลื่อนเอง แต่บอกความสูงกลับมา (postMessage) แล้วขยายตาม
 * - สีตัวอักษร/พื้น/ลิงก์ตามธีม (โหมดมืดรองรับ) · รูปไม่ล้นจอ · ตารางเลื่อนแนวนอนได้
 * - แตะลิงก์ในบทความ → เปิดนอกแอป (เฉพาะ http/https) — หน้าบทความไม่เปลี่ยนไปที่อื่น
 * - react-native-webview โหลดแบบ lazy (build ที่ไม่มี native module = แสดงข้อความล้วนแทน ไม่ล้ม)
 */

import React, { useCallback, useMemo, useState } from 'react';
import { Linking, StyleSheet, View } from 'react-native';
import type { WebView as WebViewType, WebViewMessageEvent } from 'react-native-webview';
import { Text } from '@/components/ui/Text';
import { openWebUrl } from '@/components/ui/WebsiteButton';
import { APP_INFO } from '@/config/appConfig';
import { webSessionPathOf } from '@/utils/linking';
import { useTheme, radii, spacing, typography } from '@/theme';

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

/** ต้นทางของเว็บเรา — รูป/ลิงก์แบบ relative ในบทความชี้มาที่นี่ */
const ARTICLE_BASE_URL = (() => {
  const m = /^https:\/\/[^/]+/i.exec(APP_INFO.WEBSITE || '');
  return `${m ? m[0] : 'https://main.thaiprompt.online'}/`;
})();

/** ตัดแท็กออกเหลือข้อความ (ใช้เมื่อเครื่องไม่มี WebView) */
export const htmlToPlainText = (html: string): string =>
  html
    .replace(/<\s*(script|style)[^>]*>[\s\S]*?<\s*\/\s*\1\s*>/gi, '')
    .replace(/<\s*br\s*\/?>/gi, '\n')
    .replace(/<\s*\/\s*(p|div|h[1-6]|li|tr|blockquote)\s*>/gi, '\n')
    .replace(/<[^>]+>/g, '')
    .replace(/&nbsp;/g, ' ')
    .replace(/&amp;/g, '&')
    .replace(/&lt;/g, '<')
    .replace(/&gt;/g, '>')
    .replace(/&quot;/g, '"')
    .replace(/&#39;/g, "'")
    .replace(/\n{3,}/g, '\n\n')
    .trim();

interface ArticleColors {
  text: string;
  strong: string;
  muted: string;
  link: string;
  border: string;
  inset: string;
}

const buildArticleHtml = (content: string, c: ArticleColors): string => `<!DOCTYPE html>
<html lang="th"><head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1" />
<style>
  html, body { margin: 0; padding: 0; background: transparent; }
  body { color: ${c.text}; font-family: -apple-system, 'Sukhumvit Set', 'Noto Sans Thai', Roboto, sans-serif;
         font-size: 16.5px; line-height: 1.75; word-wrap: break-word; overflow-wrap: anywhere; -webkit-text-size-adjust: 100%; }
  #wrap { padding: 2px 2px 8px; }
  h1, h2, h3, h4 { color: ${c.strong}; line-height: 1.4; margin: 1.1em 0 0.45em; }
  h1 { font-size: 1.35em; } h2 { font-size: 1.22em; } h3 { font-size: 1.1em; }
  p { margin: 0 0 0.9em; }
  a { color: ${c.link}; }
  img, video, iframe { max-width: 100% !important; height: auto; border-radius: 12px; }
  ul, ol { padding-left: 1.3em; margin: 0 0 0.9em; }
  li { margin-bottom: 0.3em; }
  blockquote { margin: 0 0 0.9em; padding: 0.6em 0.9em; border-left: 3px solid ${c.link}; background: ${c.inset}; border-radius: 8px; color: ${c.muted}; }
  table { display: block; overflow-x: auto; border-collapse: collapse; margin: 0 0 0.9em; max-width: 100%; }
  th, td { border: 1px solid ${c.border}; padding: 6px 8px; }
  code, pre { background: ${c.inset}; border-radius: 6px; }
  pre { padding: 10px; overflow-x: auto; }
  hr { border: 0; border-top: 1px solid ${c.border}; margin: 1.2em 0; }
</style></head>
<body><div id="wrap">${content}</div>
<script>
(function () {
  var last = 0;
  function post() {
    var h = Math.ceil(document.getElementById('wrap').getBoundingClientRect().height);
    if (h > 0 && Math.abs(h - last) > 1 && window.ReactNativeWebView) {
      last = h;
      window.ReactNativeWebView.postMessage(JSON.stringify({ t: 'h', h: h }));
    }
  }
  window.addEventListener('load', post);
  Array.prototype.forEach.call(document.images, function (img) { img.addEventListener('load', post); img.addEventListener('error', post); });
  if (window.ResizeObserver) { new ResizeObserver(post).observe(document.getElementById('wrap')); }
  setTimeout(post, 50); setTimeout(post, 400); setTimeout(post, 1500);
  post();
})();
true;
</script>
</body></html>`;

export interface ArticleViewProps {
  html: string;
}

export const ArticleView: React.FC<ArticleViewProps> = ({ html }) => {
  const { colors } = useTheme();
  const WebView = useMemo(loadWebView, []);
  const [height, setHeight] = useState(240);

  const page = useMemo(
    () =>
      buildArticleHtml(html, {
        text: colors.text,
        strong: colors.textStrong,
        muted: colors.textMuted,
        link: colors.goldDeep,
        border: colors.border,
        inset: colors.inset,
      }),
    [html, colors.text, colors.textStrong, colors.textMuted, colors.goldDeep, colors.border, colors.inset]
  );

  const onMessage = useCallback((event: WebViewMessageEvent) => {
    try {
      const msg = JSON.parse(event.nativeEvent.data);
      if (msg && msg.t === 'h' && typeof msg.h === 'number' && Number.isFinite(msg.h)) {
        // เพดานกันค่าผิดปกติ (บทความยาวมากยังเลื่อนอ่านได้ทั้งหน้า)
        setHeight(Math.min(60_000, Math.max(80, Math.ceil(msg.h) + 8)));
      }
    } catch {
      // ข้อความอื่นจากหน้าเว็บ = ไม่สนใจ
    }
  }, []);

  if (!WebView) {
    return (
      <Text selectable style={[typography.body, styles.plain, { color: colors.text }]}>
        {htmlToPlainText(html)}
      </Text>
    );
  }

  return (
    <View style={[styles.frame, { height }]}>
      <WebView
        source={{ html: page, baseUrl: ARTICLE_BASE_URL }}
        originWhitelist={['*']}
        onMessage={onMessage}
        // หน้าแรกโหลดได้ · แตะลิงก์ = เปิดนอกแอป (http/https เท่านั้น) และไม่เปลี่ยนหน้าบทความ
        onShouldStartLoadWithRequest={(req) => {
          const url = req.url || '';
          if (url === 'about:blank' || url === ARTICLE_BASE_URL || url.startsWith('data:')) return true;
          if ((req as { isTopFrame?: boolean }).isTopFrame === false) return true;
          if (/^https?:\/\//i.test(url)) (webSessionPathOf(url) ? openWebUrl(url) : Linking.openURL(url)).catch(() => {});
          return false;
        }}
        javaScriptEnabled
        domStorageEnabled={false}
        allowFileAccess={false}
        allowsLinkPreview={false}
        setSupportMultipleWindows={false}
        javaScriptCanOpenWindowsAutomatically={false}
        mixedContentMode="never"
        scrollEnabled={false}
        bounces={false}
        overScrollMode="never"
        showsVerticalScrollIndicator={false}
        style={styles.web}
        containerStyle={styles.web}
      />
    </View>
  );
};

const styles = StyleSheet.create({
  frame: {
    width: '100%',
    borderRadius: radii.md,
    overflow: 'hidden',
  },
  web: {
    flex: 1,
    backgroundColor: 'transparent',
  },
  plain: {
    paddingVertical: spacing.sm,
  },
});
