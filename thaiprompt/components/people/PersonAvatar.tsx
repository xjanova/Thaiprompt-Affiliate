/**
 * PersonAvatar — รูปคน (ไรเดอร์/ผู้ซื้อ/เจ้าของร้าน) ในวงทอง + จุดออนไลน์
 *
 * - รูปจาก server เป็นรูปลายน้ำเสมอ (THAI PROMPT · VIEWER ...) — แอปแค่แสดง ห้ามบันทึกลงเครื่อง
 * - ไม่มีรูป/โหลดรูปไม่ขึ้น = อักษรแรกของชื่อ (ฟอนต์มีเชิง สีทอง) บนพื้นน้ำเงินกรมท่า หรือไอคอนคน
 * - online = จุดเขียวมุมขวาล่าง (ขอบสีการ์ด) · online={false} = จุดเทา · ไม่ส่ง = ไม่แสดงจุด
 * - verified = ตรา "ยืนยันตัวตนแล้ว" มุมขวาล่าง (มีจุดออนไลน์อยู่แล้ว → ย้ายไปมุมขวาบน)
 * - training = ตรา "ผ่านการอบรม" (ห้องเรียน) มุมซ้ายของขอบเดียวกัน — ค่าดิบ training_badge จาก server
 *   รูปเป็นรูปอะไรก็ได้ที่ผู้ใช้เลือก ความน่าเชื่อถือดูจากป้ายนี้
 * - frame = 🏅 กรอบรูปเกียรติยศที่คนอื่นมอบให้ (cosmetics.frame) → วงรอบรูปเป็นสีของกรอบแทนวงทอง หนาขึ้นเล็กน้อย
 *   (ภาพนิ่ง ไม่ขยับ — ใช้ในรายการยาวได้ · จุดออนไลน์/ตรายังอยู่ตำแหน่งเดิม)
 *
 * @example
 * <PersonAvatar uri={rider.photo_url} name={rider.display_name} size={56} online />
 */

import React, { memo, useEffect, useState } from 'react';
import { StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Text } from '@/components/ui/Text';
import { Icon } from '@/components/ui/Icon';
import { useTheme, FONT } from '@/theme';
import { VerifiedBadge } from './VerifiedBadge';
import { TrainingBadgeSeal } from '@/components/badges/TrustSeals';
import type { TrainingRole } from '@/components/badges/trainingBadge';
import type { CosmeticRef } from '@/services/api/giftsApi';

export interface PersonAvatarProps {
  uri?: string | null;
  /** ชื่อ (ใช้ทำอักษรย่อ + accessibilityLabel) */
  name?: string;
  /** เส้นผ่านศูนย์กลางรวมวง (ค่าเริ่มต้น 48) */
  size?: number;
  /** วงทองรอบรูป (ค่าเริ่มต้น gold) */
  ring?: 'gold' | 'none';
  /** จุดสถานะออนไลน์ (ไม่ส่ง = ไม่แสดง) */
  online?: boolean;
  /** สีขอบของจุดออนไลน์ (ปกติ = สีการ์ดที่วางอยู่) */
  surfaceColor?: string;
  /** ยืนยันตัวตนแล้ว (จาก server เท่านั้น) → ตรายืนยันที่มุมรูป */
  verified?: boolean;
  /**
   * training_badge ดิบจาก payload (ห้องเรียน) → ตรา "ผ่านการอบรม" มุมซ้ายของขอบเดียวกับตรายืนยันตัวตน
   * ไม่มี / ยังไม่ผ่าน = ไม่แสดง
   */
  training?: unknown;
  /** บทบาทของคนในรูป (ใช้เมื่อ server ไม่ส่ง role ในตรา) */
  trainingRole?: TrainingRole;
  /** 🏅 กรอบรูปเกียรติยศ (null/ไม่ส่ง = วงทองปกติ) */
  frame?: CosmeticRef | null;
  style?: StyleProp<ViewStyle>;
}

/** อักษรแรกของชื่อ (ข้ามสระหน้า เ แ โ ใ ไ และวรรณยุกต์) */
export const initialOfName = (name: string | null | undefined): string | null => {
  for (const ch of String(name || '').trim()) {
    if (/\s/.test(ch)) break;
    if (/[เ-ไัิ-ฺ็-๎]/.test(ch)) continue;
    return ch.toUpperCase();
  }
  return null;
};

export const PersonAvatar: React.FC<PersonAvatarProps> = memo(
  ({ uri, name, size = 48, ring = 'gold', online, surfaceColor, verified = false, training, trainingRole, frame, style }) => {
    const { colors, gradients } = useTheme();
    const [failed, setFailed] = useState(false);

    // รูปเปลี่ยน (เช่น URL ลายเซ็นใหม่) → ลองโหลดใหม่
    useEffect(() => {
      setFailed(false);
    }, [uri]);

    // 🏅 มีกรอบเกียรติยศ = แสดงวงเสมอ (แม้ ring='none') ด้วยสีของกรอบ
    const framed = !!frame && frame.colors.length > 0;
    const showRing = ring === 'gold' || framed;
    const ringWidth = showRing ? Math.max(framed ? 3 : 2, Math.round(size * (framed ? 0.07 : 0.045))) : 0;
    const gap = showRing ? Math.max(1.5, Math.round(size * 0.03)) : 0;
    const ringColors = (framed
      ? frame!.colors.length === 1
        ? [frame!.colors[0], frame!.colors[0]]
        : frame!.colors
      : gradients.gold) as unknown as typeof gradients.gold;
    const inner = size - (ringWidth + gap) * 2;
    const dot = Math.max(10, Math.round(size * 0.24));
    const badge = Math.max(14, Math.round(size * 0.3));
    const initial = initialOfName(name);
    const showImage = !!uri && !failed;

    const face = (
      <View
        style={[
          styles.center,
          {
            width: inner,
            height: inner,
            borderRadius: inner / 2,
            backgroundColor: colors.navyFill,
            overflow: 'hidden',
          },
        ]}
      >
        {showImage ? (
          <Image
            source={{ uri: uri as string }}
            style={{ width: inner, height: inner }}
            contentFit="cover"
            transition={120}
            // รูปลายน้ำอายุสั้น — ไม่เก็บลงดิสก์
            cachePolicy="memory"
            onError={() => setFailed(true)}
            accessibilityIgnoresInvertColors
          />
        ) : initial ? (
          <Text style={{ fontFamily: FONT.serif, fontSize: Math.round(inner * 0.42), lineHeight: Math.round(inner * 0.6), color: colors.goldLight }}>
            {initial}
          </Text>
        ) : (
          <Icon name="user" size={Math.round(inner * 0.5)} color={colors.goldLight} weight="fill" />
        )}
      </View>
    );

    return (
      <View
        style={[{ width: size, height: size }, style]}
        accessible
        accessibilityRole="image"
        accessibilityLabel={`รูปของ ${name || 'ผู้ใช้'}${verified ? ' ยืนยันตัวตนแล้ว' : ''}${online === true ? ' ออนไลน์อยู่' : ''}${framed ? ` · กรอบ${frame!.name_th} ได้รับจาก ${frame!.given_by}` : ''}`}
      >
        {showRing ? (
          <LinearGradient
            colors={ringColors}
            start={{ x: 0.1, y: 0 }}
            end={{ x: 0.9, y: 1 }}
            style={[styles.center, { width: size, height: size, borderRadius: size / 2 }]}
          >
            <View
              style={[
                styles.center,
                { width: size - ringWidth * 2, height: size - ringWidth * 2, borderRadius: size / 2, backgroundColor: surfaceColor ?? colors.card },
              ]}
            >
              {face}
            </View>
          </LinearGradient>
        ) : (
          face
        )}
        {online !== undefined && (
          <View
            style={[
              styles.dot,
              {
                width: dot,
                height: dot,
                borderRadius: dot / 2,
                borderWidth: Math.max(2, Math.round(dot * 0.2)),
                borderColor: surfaceColor ?? colors.card,
                backgroundColor: online ? colors.success : colors.textFaint,
              },
            ]}
          />
        )}
        {verified && (
          <VerifiedBadge
            size={badge}
            ringColor={surfaceColor ?? colors.card}
            style={[styles.badge, online !== undefined ? styles.badgeTop : styles.badgeBottom]}
          />
        )}
        {training !== undefined && training !== null && (
          // ตราอบรมวางมุมซ้ายของขอบเดียวกับตรายืนยันตัวตน (มุมขวามีตรายืนยัน/จุดออนไลน์อยู่แล้ว) · compact = ไม่มีป้ายข้อความ
          <TrainingBadgeSeal
            value={training}
            role={trainingRole}
            size={badge}
            compact
            ringColor={surfaceColor ?? colors.card}
            style={[styles.trainingBadge, online !== undefined ? styles.badgeTop : styles.badgeBottom]}
          />
        )}
      </View>
    );
  }
);

PersonAvatar.displayName = 'PersonAvatar';

const styles = StyleSheet.create({
  center: {
    alignItems: 'center',
    justifyContent: 'center',
  },
  dot: {
    position: 'absolute',
    right: 0,
    bottom: 0,
  },
  badge: {
    position: 'absolute',
    right: -2,
  },
  trainingBadge: {
    position: 'absolute',
    left: -2,
  },
  badgeBottom: {
    bottom: -2,
  },
  badgeTop: {
    top: -2,
  },
});

export default PersonAvatar;
