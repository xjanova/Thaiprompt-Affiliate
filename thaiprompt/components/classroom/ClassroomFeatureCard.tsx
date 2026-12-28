/**
 * การ์ดห้องเรียนเศรษฐี — เมนูเด่นบนสุดของหน้าหลักและหน้า "ฉัน"
 * first = ยังไม่เคยเข้าเรียน → มีลูกศรขยับชี้ (ปิดการเคลื่อนไหวในเครื่องไว้ = ลูกศรนิ่ง)
 */

import React, { useEffect, useRef, useState } from 'react';
import { AccessibilityInfo, Animated, Easing, Pressable, type StyleProp, StyleSheet, View, type ViewStyle } from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { router } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Icon } from '@/components/ui/Icon';
import { CLASSROOM_NAME } from '@/services/api/classroomStartApi';
import { radii, spacing, typography } from '@/theme';

interface Props {
  first?: boolean;
  title?: string;
  subtitle?: string;
  onPress?: () => void;
  style?: StyleProp<ViewStyle>;
}

const GOLD = '#F5D27F';

export function ClassroomFeatureCard({ first = false, title = CLASSROOM_NAME, subtitle, onPress, style }: Props) {
  const nudge = useRef(new Animated.Value(0)).current;
  const [still, setStill] = useState(false);

  useEffect(() => {
    let alive = true;
    AccessibilityInfo.isReduceMotionEnabled()
      .then((on) => { if (alive) setStill(on); })
      .catch(() => undefined);
    return () => { alive = false; };
  }, []);

  useEffect(() => {
    nudge.setValue(0);
    if (!first || still) return undefined;
    const loop = Animated.loop(
      Animated.sequence([
        Animated.timing(nudge, { toValue: -9, duration: 430, easing: Easing.inOut(Easing.ease), useNativeDriver: true }),
        Animated.timing(nudge, { toValue: 0, duration: 430, easing: Easing.inOut(Easing.ease), useNativeDriver: true }),
      ])
    );
    loop.start();
    return () => loop.stop();
  }, [first, still, nudge]);

  const caption = subtitle ?? (first ? 'เริ่มที่นี่ก่อน เรียนฟรี' : 'เรียนฟรี ลงมือทำได้จริง');

  return (
    <Pressable
      onPress={onPress ?? (() => router.push('/classroom' as never))}
      accessibilityRole="button"
      accessibilityLabel={`${title} ${caption}`}
      style={({ pressed }) => [style, { opacity: pressed ? 0.88 : 1 }]}
    >
      <LinearGradient colors={['#28478A', '#13244C', '#0A1430']} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={styles.card}>
        <Image source={require('@/assets/images/classroom/millionaire.webp')} style={styles.art} contentFit="contain" />
        <View style={styles.text}>
          <Text style={[typography.h3, styles.title]}>{title}</Text>
          <Text style={[typography.bodySm, styles.caption]}>{caption}</Text>
        </View>
        {first ? (
          <Animated.View style={[styles.arrow, { transform: [{ translateX: nudge }] }]}>
            <Icon name="arrow-left" size={22} color="#1B1503" weight="bold" />
          </Animated.View>
        ) : (
          <Icon name="caret-right" size={18} color={GOLD} weight="bold" />
        )}
      </LinearGradient>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  card: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    minHeight: 84,
    paddingVertical: spacing.sm,
    paddingHorizontal: spacing.md,
    borderRadius: radii.xl,
    borderWidth: 1.5,
    borderColor: GOLD,
  },
  art: { width: 66, height: 66 },
  text: { flex: 1 },
  title: { color: '#FFE3A0' },
  caption: { color: '#D5DCF0' },
  arrow: { width: 40, height: 40, borderRadius: 20, alignItems: 'center', justifyContent: 'center', backgroundColor: GOLD },
});
