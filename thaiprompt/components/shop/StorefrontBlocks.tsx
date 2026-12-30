/**
 * หน้าร้านที่ผู้ขายจัดเอง (Store Builder V5) — ส่วนต่าง ๆ ของหน้าร้านในแอป
 *
 * ข้อมูลมาจาก GET /mobile/stores/{id} → data.storefront (ชุดเดียวกับหน้าร้านบนเว็บ /store/{slug})
 * - storefrontTheme(): แปลงพาเลตต์ของเทมเพลตเป็นธีมแอป (Royal Night = มืดเสมอ, Fresh Cream / Gallery = สว่าง)
 * - แบนเนอร์สไลด์ · คูปองร้าน (คัดลอกโค้ด) · หมวดหมู่ (กรองสินค้า) · สินค้าแนะนำ · โปรโมชัน · รีวิวร้าน
 * - ลิงก์ที่ผู้ขายใส่เองเปิดเฉพาะ https:// ในเบราว์เซอร์ในแอป · ปุ่มติดต่อร้านเปิดได้แค่ https:// และ tel:
 */

import React, { useEffect, useMemo, useRef, useState } from 'react';
import {
  Linking,
  Pressable,
  ScrollView,
  StyleSheet,
  View,
  useWindowDimensions,
  type NativeScrollEvent,
  type NativeSyntheticEvent,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import * as Clipboard from 'expo-clipboard';
import * as WebBrowser from 'expo-web-browser';
import { Text } from '@/components/ui/Text';
import { Icon } from '@/components/ui/Icon';
import { SectionHeader } from '@/components/ui/SectionHeader';
import { resultHaptic, selectionHaptic } from '@/components/ui/haptics';
import { ProductCard } from './ProductCard';
import type { StorefrontPayload } from '@/services/api/shopApi';
import { ReportContentButton } from '@/components/moderation/ReportContentButton';
import { DARK_THEME, LIGHT_THEME, spacing, typography, useTheme, type AppTheme } from '@/theme';

// =====================================================
// ธีมของเทมเพลต
// =====================================================

const isHex = (v: unknown): v is string => typeof v === 'string' && /^#(?:[0-9a-f]{3}){1,2}$/i.test(v);
const isColor = (v: unknown): v is string => typeof v === 'string' && (isHex(v) || /^rgba?\([\d\s.,%]+\)$/i.test(v));

/** ความสว่างของสี hex (0–1) · รูปแบบอื่น = null */
const luminance = (hex: string): number | null => {
  if (!isHex(hex)) return null;
  const h = hex.length === 4 ? hex.replace(/[0-9a-f]/gi, '$&$&') : hex;
  const [r, g, b] = [1, 3, 5].map((i) => {
    const v = parseInt(h.slice(i, i + 2), 16) / 255;
    return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
  });
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};

/** ค่าความต่างของสองสี (1–21) · คำนวณไม่ได้ = NaN */
const contrastRatio = (a: string, b: string): number => {
  const la = luminance(a);
  const lb = luminance(b);
  if (la === null || lb === null) return NaN;
  return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
};

/** สีไอคอนบนพื้นสีร้าน: ขาวหรือเข้ม แล้วแต่ว่าอันไหนอ่านออก */
const onBrand = (brand: string): string => ((luminance(brand) ?? 0) > 0.36 ? '#1B1408' : '#FFFFFF');

/**
 * ธีมแอปตามเทมเพลตหน้าร้าน — ใช้กับ <ThemeOverrideProvider> ครอบทั้งจอร้าน
 * ค่าสีที่ไม่ถูกรูปแบบ → คงสีเดิมของธีมแอป (กัน server ส่งค่าแปลกมาแล้วจอพัง)
 */
export const storefrontTheme = (sf: StorefrontPayload | null | undefined): AppTheme | null => {
  if (!sf || !sf.palette) return null;
  const base = sf.dark ? DARK_THEME : LIGHT_THEME;
  const p = sf.palette;
  const pick = (value: unknown, fallback: string) => (isColor(value) ? value : fallback);
  const card = pick(p.card, base.colors.card);
  const accent = pick(p.accent, base.colors.gold);
  // สีที่ร้านตั้งเองใช้เป็นสีตัวหนังสือ (ราคา โค้ดคูปอง) → จางเกินไปบนการ์ดให้กลับไปใช้สีของเทมเพลต
  const own = sf.colors?.primary;
  const brand = isColor(own) && !(contrastRatio(own, card) < 2.2) ? own : accent;
  const brandLight = pick(sf.colors?.secondary, pick(p.accent_light, base.colors.goldLight));

  return {
    ...base,
    colors: {
      ...base.colors,
      background: pick(p.background, base.colors.background),
      surface: pick(p.surface, base.colors.surface),
      card,
      border: pick(p.border, base.colors.border),
      divider: pick(p.border, base.colors.divider),
      text: pick(p.text, base.colors.text),
      textStrong: pick(p.text, base.colors.textStrong),
      textMuted: pick(p.text_muted, base.colors.textMuted),
      gold: brand,
      goldDeep: brand,
      goldLight: brandLight,
      success: pick(p.success, base.colors.success),
      danger: pick(p.sale, base.colors.danger),
    },
  };
};

// =====================================================
// ลิงก์
// =====================================================

/** เปิดลิงก์ที่ผู้ขายใส่เอง — https:// เท่านั้น ในเบราว์เซอร์ในแอป */
export const openSellerLink = async (link: string | null | undefined): Promise<void> => {
  if (!link || !/^https:\/\/[^\s]+$/i.test(link)) return;
  try {
    await WebBrowser.openBrowserAsync(link);
  } catch {
    // เปิดไม่ได้ก็เงียบไว้
  }
};

/** ปุ่มติดต่อร้าน (LINE OA / โทร) — รับแค่ https:// และ tel: */
export const openContact = async (href: string | null | undefined): Promise<void> => {
  if (!href) return;
  if (/^tel:[+\d][\d\s-]{2,20}$/.test(href)) {
    Linking.openURL(href).catch(() => undefined);
    return;
  }
  if (/^https:\/\/[^\s]+$/i.test(href)) {
    Linking.openURL(href).catch(() => openSellerLink(href));
  }
};

// =====================================================
// แบนเนอร์สไลด์
// =====================================================

const SLIDE_INTERVAL = 5000;

export const StorefrontSlides: React.FC<{ slides: StorefrontPayload['slides'] }> = ({ slides }) => {
  const { colors, gradients } = useTheme();
  const { width } = useWindowDimensions();
  const slideWidth = width - spacing.screen * 2;
  const height = Math.round(slideWidth * 0.46);
  const scrollRef = useRef<ScrollView>(null);
  const [index, setIndex] = useState(0);
  const touching = useRef(false);
  const list = useMemo(() => (Array.isArray(slides) ? slides.filter((s) => !!s?.image) : []), [slides]);

  // เลื่อนเองทุก 5 วิ (หยุดระหว่างนิ้วแตะ) — ล้าง timer ทุกครั้งที่ออกจากจอ
  useEffect(() => {
    if (list.length < 2) return;
    const timer = setInterval(() => {
      if (touching.current) return;
      setIndex((prev) => {
        const next = (prev + 1) % list.length;
        scrollRef.current?.scrollTo({ x: next * slideWidth, animated: true });
        return next;
      });
    }, SLIDE_INTERVAL);
    return () => clearInterval(timer);
  }, [list.length, slideWidth]);

  if (list.length === 0) return null;

  const onEnd = (e: NativeSyntheticEvent<NativeScrollEvent>) => {
    touching.current = false;
    const next = Math.round(e.nativeEvent.contentOffset.x / Math.max(1, slideWidth));
    setIndex(Math.max(0, Math.min(list.length - 1, next)));
  };

  return (
    <View style={styles.block}>
      <ScrollView
        ref={scrollRef}
        horizontal
        pagingEnabled
        showsHorizontalScrollIndicator={false}
        onScrollBeginDrag={() => {
          touching.current = true;
        }}
        onMomentumScrollEnd={onEnd}
        style={[styles.slider, { width: slideWidth, height }]}
      >
        {list.map((slide, i) => (
          <Pressable
            key={`${slide.image}-${i}`}
            onPress={() => openSellerLink(slide.link)}
            disabled={!slide.link}
            accessibilityRole={slide.link ? 'link' : 'image'}
            accessibilityLabel={slide.title || `แบนเนอร์ร้าน ${i + 1}`}
            style={{ width: slideWidth, height }}
          >
            <Image source={{ uri: slide.image }} style={StyleSheet.absoluteFill} contentFit="cover" transition={150} />
            {!!(slide.title || slide.subtitle) && (
              <>
                <LinearGradient colors={gradients.bannerScrim} style={StyleSheet.absoluteFill} />
                <View style={styles.slideText}>
                  {!!slide.title && (
                    <Text numberOfLines={2} style={[typography.h3, styles.onPhoto]}>
                      {slide.title}
                    </Text>
                  )}
                  {!!slide.subtitle && (
                    <Text numberOfLines={2} style={[typography.caption, styles.onPhotoMuted]}>
                      {slide.subtitle}
                    </Text>
                  )}
                </View>
              </>
            )}
          </Pressable>
        ))}
      </ScrollView>
      {list.length > 1 && (
        <View style={styles.dots} accessibilityElementsHidden importantForAccessibility="no-hide-descendants">
          {list.map((_, i) => (
            <View
              key={i}
              style={[styles.dot, { backgroundColor: i === index ? colors.gold : colors.border }, i === index && styles.dotOn]}
            />
          ))}
        </View>
      )}
    </View>
  );
};

// =====================================================
// คูปองร้าน
// =====================================================

/** URL ไอคอนจากเซิร์ฟเวอร์ใช้ได้ไหม (http/https เท่านั้น) */
const isRemoteUrl = (url: unknown): url is string => typeof url === 'string' && /^https?:\/\//i.test(url);

/** ไอคอนหัวข้อส่วนจากชุดของเทมเพลต (ภาพจาก ChatGPT) — ไม่มี URL ใช้ไอคอนเส้นเดิม */
const secIcon = (url: string | null | undefined, fallback: string): React.ReactNode =>
  isRemoteUrl(url) ? <Image source={{ uri: url }} style={styles.secIcon} contentFit="contain" /> : fallback;

export const StorefrontCoupons: React.FC<{ coupons: StorefrontPayload['coupons']; iconUrl?: string | null }> = ({
  coupons,
  iconUrl,
}) => {
  const { colors } = useTheme();
  const [copied, setCopied] = useState<number | null>(null);
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);

  useEffect(
    () => () => {
      if (timer.current) clearTimeout(timer.current);
    },
    []
  );

  if (!Array.isArray(coupons) || coupons.length === 0) return null;

  const copy = async (id: number, code: string) => {
    try {
      await Clipboard.setStringAsync(code);
      resultHaptic('success');
      setCopied(id);
      if (timer.current) clearTimeout(timer.current);
      timer.current = setTimeout(() => setCopied(null), 1800);
    } catch {
      resultHaptic('error');
    }
  };

  return (
    <View style={styles.block}>
      <SectionHeader title="คูปองร้าน" icon={secIcon(iconUrl, 'ticket')} subtitle="แตะเพื่อคัดลอกโค้ด แล้วใช้ตอนชำระเงิน" />
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.hList} style={styles.bleed}>
        {coupons.map((c) => {
          const done = copied === c.id;
          return (
            <Pressable
              key={c.id}
              onPress={() => copy(c.id, c.code)}
              accessibilityRole="button"
              accessibilityLabel={`คูปอง ${c.title} ${c.condition} โค้ด ${c.code} แตะเพื่อคัดลอก`}
              style={({ pressed }) => [
                styles.coupon,
                { backgroundColor: colors.card, borderColor: colors.gold },
                pressed && styles.pressed,
              ]}
            >
              <View style={[styles.couponIcon, { backgroundColor: colors.gold }]}>
                <Icon name={c.type === 'free_shipping' ? 'truck' : 'ticket'} size={18} color={onBrand(colors.gold)} weight="fill" />
              </View>
              <View style={styles.flexOne}>
                <Text numberOfLines={1} style={[typography.bodyStrong, { color: colors.textStrong }]}>
                  {c.title}
                </Text>
                <Text numberOfLines={1} style={[typography.micro, { color: colors.textMuted }]}>
                  {c.condition}
                </Text>
                <View style={styles.couponCodeRow}>
                  <Text numberOfLines={1} style={[typography.caption, styles.code, { color: colors.goldDeep }]}>
                    {c.code}
                  </Text>
                  <Icon name={done ? 'check' : 'copy'} size={14} color={done ? colors.success : colors.textMuted} />
                  {done && <Text style={[typography.micro, { color: colors.success }]}>คัดลอกแล้ว</Text>}
                </View>
              </View>
            </Pressable>
          );
        })}
      </ScrollView>
    </View>
  );
};

// =====================================================
// หมวดหมู่ (แตะ = กรองสินค้าในร้าน)
// =====================================================

export const StorefrontCategories: React.FC<{
  title: string;
  categories: StorefrontPayload['categories'];
  selected: number | null;
  onSelect: (id: number | null) => void;
  /** ไอคอนหัวข้อ + ไอคอนปุ่ม "ทั้งหมด" ของชุดเทมเพลต */
  iconUrl?: string | null;
  allIconUrl?: string | null;
}> = ({ title, categories, selected, onSelect, iconUrl, allIconUrl }) => {
  const { colors } = useTheme();
  if (!Array.isArray(categories) || categories.length === 0) return null;

  // ไอคอนชุดของเทมเพลตมาก่อน รองลงมาคือภาพหมวดที่แอดมินตั้งไว้
  const item = (id: number | null, name: string, iconImage: string | null | undefined, image: string | null) => {
    const art = isRemoteUrl(iconImage) ? iconImage : null;
    const on = selected === id;
    return (
      <Pressable
        key={id ?? 'all'}
        onPress={() => {
          selectionHaptic();
          onSelect(on && id !== null ? null : id);
        }}
        accessibilityRole="button"
        accessibilityState={{ selected: on }}
        accessibilityLabel={id === null ? 'สินค้าทุกหมวด' : `หมวด ${name}`}
        style={({ pressed }) => [styles.cat, pressed && styles.pressed]}
      >
        <View
          style={[
            styles.catIcon,
            art
              ? { backgroundColor: colors.card, borderColor: on ? colors.gold : colors.border, borderWidth: on ? 2 : 1 }
              : { backgroundColor: on ? colors.gold : colors.card, borderColor: on ? colors.gold : colors.border },
          ]}
        >
          {art ? (
            <Image source={{ uri: art }} style={styles.catArt} contentFit="contain" />
          ) : image ? (
            <Image source={{ uri: image }} style={styles.catImage} contentFit="cover" />
          ) : (
            <Icon name={id === null ? 'squares-four' : 'tag'} size={22} color={on ? onBrand(colors.gold) : colors.goldDeep} />
          )}
        </View>
        <Text numberOfLines={2} style={[typography.micro, styles.catName, { color: on ? colors.goldDeep : colors.text }]}>
          {name}
        </Text>
      </Pressable>
    );
  };

  return (
    <View style={styles.block}>
      <SectionHeader title={title || 'หมวดหมู่สินค้า'} icon={secIcon(iconUrl, 'squares-four')} />
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.hList} style={styles.bleed}>
        {item(null, 'ทั้งหมด', allIconUrl, null)}
        {categories.map((c) => item(c.id, c.name, c.icon_image, c.image))}
      </ScrollView>
    </View>
  );
};

// =====================================================
// สินค้าแนะนำ
// =====================================================

export const StorefrontFeatured: React.FC<{
  title: string;
  products: StorefrontPayload['featured'];
  iconUrl?: string | null;
}> = ({ title, products, iconUrl }) => {
  const { width } = useWindowDimensions();
  if (!Array.isArray(products) || products.length === 0) return null;
  const cardWidth = Math.min(200, Math.floor((width - spacing.screen * 2 - spacing.md) / 2.2));

  return (
    <View style={styles.block}>
      <SectionHeader title={title || 'สินค้าแนะนำ'} icon={secIcon(iconUrl, 'sparkle')} />
      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.hList} style={styles.bleed}>
        {products.map((p) => (
          <ProductCard key={p.id} product={p} width={cardWidth} />
        ))}
      </ScrollView>
    </View>
  );
};

// =====================================================
// โปรโมชัน
// =====================================================

export const StorefrontPromotion: React.FC<{ promotion: StorefrontPayload['promotion'] }> = ({ promotion }) => {
  const { colors, gradients } = useTheme();
  const { width } = useWindowDimensions();
  if (!promotion || (!promotion.image && !promotion.text)) return null;
  const boxWidth = width - spacing.screen * 2;
  const linkable = !!promotion.link && /^https:\/\//i.test(promotion.link);

  return (
    <Pressable
      onPress={() => openSellerLink(promotion.link)}
      disabled={!linkable}
      accessibilityRole={linkable ? 'link' : 'text'}
      accessibilityLabel={promotion.text || 'โปรโมชันของร้าน'}
      style={({ pressed }) => [styles.block, styles.promo, { borderColor: colors.border }, pressed && linkable && styles.pressed]}
    >
      {promotion.image ? (
        <View style={{ width: boxWidth, height: Math.round(boxWidth * 0.38) }}>
          <Image source={{ uri: promotion.image }} style={StyleSheet.absoluteFill} contentFit="cover" />
          {!!promotion.text && (
            <>
              <LinearGradient colors={gradients.bannerScrim} style={StyleSheet.absoluteFill} />
              <Text numberOfLines={2} style={[typography.bodyStrong, styles.onPhoto, styles.promoText]}>
                {promotion.text}
              </Text>
            </>
          )}
        </View>
      ) : (
        <View style={[styles.promoPlain, { backgroundColor: colors.goldSoft }]}>
          <Icon name="megaphone" size={20} color={colors.goldDeep} weight="fill" />
          <Text style={[typography.bodyStrong, styles.flexOne, { color: colors.textStrong }]}>{promotion.text}</Text>
          {linkable && <Icon name="caret-right" size={16} color={colors.textMuted} />}
        </View>
      )}
    </Pressable>
  );
};

// =====================================================
// รีวิวร้าน
// =====================================================

const Stars: React.FC<{ value: number; size?: number }> = ({ value, size = 13 }) => {
  const { colors } = useTheme();
  return (
    <View style={styles.stars}>
      {[1, 2, 3, 4, 5].map((n) => (
        <Icon key={n} name="star" size={size} color={n <= Math.round(value) ? colors.gold : colors.border} weight="fill" />
      ))}
    </View>
  );
};

export const StorefrontReviews: React.FC<{ reviews: StorefrontPayload['reviews']; iconUrl?: string | null }> = ({
  reviews,
  iconUrl,
}) => {
  const { colors } = useTheme();
  if (!reviews || !reviews.total) return null;
  const items = Array.isArray(reviews.items) ? reviews.items.slice(0, 3) : [];
  const average = Number(reviews.average) || 0;

  return (
    <View style={styles.block}>
      <SectionHeader title="รีวิวจากลูกค้า" icon={secIcon(iconUrl, 'star')} subtitle={`${reviews.total} รีวิว`} />
      <View style={[styles.revSummary, { backgroundColor: colors.card, borderColor: colors.border }]}>
        <Text style={[typography.display, styles.revScore, { color: colors.textStrong }]}>{average.toFixed(1)}</Text>
        <View style={styles.flexOne}>
          <Stars value={average} size={16} />
          <Text style={[typography.caption, { color: colors.textMuted }]}>จากลูกค้า {reviews.total} คน</Text>
        </View>
      </View>
      {items.map((r) => (
        <View key={r.id} style={[styles.revCard, { backgroundColor: colors.card, borderColor: colors.border }]}>
          <View style={styles.revHead}>
            <Text numberOfLines={1} style={[typography.bodyStrong, styles.flexOne, { color: colors.textStrong }]}>
              {r.name}
            </Text>
            <Stars value={r.rating} />
            <ReportContentButton variant="icon" target={{ type: 'product_review', id: r.id, name: r.name }} />
          </View>
          {r.verified && (
            <View style={styles.revVerified}>
              <Icon name="seal-check" size={12} color={colors.success} weight="fill" />
              <Text style={[typography.micro, { color: colors.success }]}>ซื้อจริง</Text>
            </View>
          )}
          {!!r.comment && (
            <Text numberOfLines={4} style={[typography.bodySm, { color: colors.text }]}>
              {r.comment}
            </Text>
          )}
          {!!r.seller_response && (
            <View style={[styles.revReply, { backgroundColor: colors.surface }]}>
              <Text style={[typography.micro, { color: colors.goldDeep }]}>ร้านตอบกลับ</Text>
              <Text numberOfLines={3} style={[typography.caption, { color: colors.textMuted }]}>
                {r.seller_response}
              </Text>
            </View>
          )}
        </View>
      ))}
    </View>
  );
};

const styles = StyleSheet.create({
  block: {
    marginBottom: spacing.xl,
  },
  /** ให้แถวเลื่อนแนวนอนยาวชนขอบจอขวา */
  bleed: {
    marginRight: -spacing.screen,
  },
  hList: {
    gap: spacing.md,
    paddingRight: spacing.screen,
  },
  flexOne: {
    flex: 1,
  },
  pressed: {
    opacity: 0.85,
    transform: [{ scale: 0.98 }],
  },
  slider: {
    borderRadius: 18,
    overflow: 'hidden',
  },
  slideText: {
    position: 'absolute',
    left: spacing.lg,
    right: spacing.lg,
    bottom: spacing.lg,
    gap: 2,
  },
  onPhoto: {
    color: '#FFFFFF',
  },
  onPhotoMuted: {
    color: 'rgba(255,255,255,0.86)',
  },
  dots: {
    flexDirection: 'row',
    justifyContent: 'center',
    gap: 6,
    marginTop: spacing.sm,
  },
  dot: {
    width: 6,
    height: 6,
    borderRadius: 3,
  },
  dotOn: {
    width: 18,
  },
  coupon: {
    width: 236,
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    padding: spacing.md,
    borderRadius: 16,
    borderWidth: 1,
    borderStyle: 'dashed',
  },
  couponIcon: {
    width: 40,
    height: 40,
    borderRadius: 12,
    alignItems: 'center',
    justifyContent: 'center',
  },
  couponCodeRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    marginTop: 4,
  },
  code: {
    fontWeight: '700',
    letterSpacing: 1,
    flexShrink: 1,
  },
  cat: {
    width: 72,
    alignItems: 'center',
    gap: 6,
  },
  catIcon: {
    width: 60,
    height: 60,
    borderRadius: 20,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
    overflow: 'hidden',
  },
  catImage: {
    width: '100%',
    height: '100%',
  },
  catArt: {
    width: 46,
    height: 46,
  },
  secIcon: {
    width: 30,
    height: 30,
  },
  catName: {
    textAlign: 'center',
  },
  promo: {
    borderRadius: 18,
    borderWidth: 1,
    overflow: 'hidden',
  },
  promoText: {
    position: 'absolute',
    left: spacing.lg,
    right: spacing.lg,
    bottom: spacing.md,
  },
  promoPlain: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    padding: spacing.lg,
  },
  stars: {
    flexDirection: 'row',
    gap: 1,
  },
  revSummary: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.lg,
    padding: spacing.lg,
    borderRadius: 16,
    borderWidth: 1,
    marginBottom: spacing.md,
  },
  revScore: {
    fontVariant: ['tabular-nums'],
  },
  revCard: {
    padding: spacing.md,
    borderRadius: 16,
    borderWidth: 1,
    gap: 6,
    marginBottom: spacing.sm,
  },
  revHead: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
  },
  revVerified: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
  },
  revReply: {
    padding: spacing.sm,
    borderRadius: 10,
    gap: 2,
  },
});
