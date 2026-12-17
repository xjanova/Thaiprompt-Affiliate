/**
 * วงแหวนผังผู้บริโภค 5 ชั้นรอบตัวเรา (ดีไซน์เดียวกับหน้าเว็บ /user/mlm/genealogy)
 *
 * - วงเส้นประ 5 วง วาดด้วย react-native-svg · จุดสมาชิกเป็นปุ่มจริง (hitSlop ให้กดง่าย) สีตามประเภทสมาชิก
 * - วงละไม่เกิน ring_sample คน ที่เกินแสดงเป็นป้าย "+N"
 * - แตะจุด = onSelect(สมาชิก) · ตรงกลางเป็นรูปของฉัน
 */

import React, { useMemo, useState } from 'react';
import { Pressable, StyleSheet, View, type LayoutChangeEvent } from 'react-native';
import Svg, { Circle } from 'react-native-svg';
import { Text } from '@/components/ui/Text';
import { PersonAvatar } from '@/components/people/PersonAvatar';
import { useTheme, typography } from '@/theme';
import type { TreeMember, TreeRing } from '@/services/api/memberTreeApi';
import { fmtCount, layoutRings, ringRadiusPct, typeLabel } from './memberTreeLogic';

const MAX_SIZE = 360;
const PIN = 14;
/** ระยะห่างกลางจุดถึงกลางจุดบนวงอย่างน้อย (จุด 14 + พื้นที่แตะรอบละ 3) — แตะแล้วไม่โดนคนข้างๆ */
const PIN_GAP = 20;
const PIN_SLOP = 3;

export interface MemberRingsProps {
  rings: TreeRing[];
  meName: string;
  meAvatar?: string | null;
  selectedCode?: string | null;
  onSelect: (member: TreeMember) => void;
}

export const MemberRings: React.FC<MemberRingsProps> = ({ rings, meName, meAvatar, selectedCode, onSelect }) => {
  const { colors } = useTheme();
  const [width, setWidth] = useState(0);
  const size = Math.min(width, MAX_SIZE);
  const { pins, mores } = useMemo(() => layoutRings(rings, size, PIN_GAP), [rings, size]);

  const onLayout = (e: LayoutChangeEvent) => {
    const w = Math.round(e.nativeEvent.layout.width);
    if (w > 0 && w !== width) setWidth(w);
  };

  return (
    <View style={styles.wrap} onLayout={onLayout}>
      {size > 0 && (
        <View
          style={{ width: size, height: size }}
          accessible={false}
          accessibilityLabel="วงแหวนสมาชิกชั้น 1 ถึง 5"
        >
          <Svg width={size} height={size}>
            {rings.map((ring) => (
              <Circle
                key={`ring-${ring.level}`}
                cx={size / 2}
                cy={size / 2}
                r={(ringRadiusPct(ring.level) / 100) * size}
                stroke={colors.border}
                strokeWidth={1.2}
                strokeDasharray="4 5"
                fill="none"
              />
            ))}
          </Svg>

          {/* ป้ายเลขชั้นบนวง (ด้านบน) */}
          {rings.map((ring) => {
            const top = size / 2 - (ringRadiusPct(ring.level) / 100) * size - 9;
            return (
              <View
                key={`tag-${ring.level}`}
                pointerEvents="none"
                style={[styles.levelTag, { top, left: size / 2 - 22, backgroundColor: colors.background }]}
              >
                <Text style={[typography.micro, { color: colors.textFaint }]}>ชั้น {ring.level}</Text>
              </View>
            );
          })}

          {pins.map((p) => {
            const biz = p.type === 'business';
            const selected = selectedCode === p.code;
            return (
              <Pressable
                key={`pin-${p.code}`}
                onPress={() => onSelect(p)}
                hitSlop={PIN_SLOP}
                accessibilityRole="button"
                accessibilityLabel={`${p.name} ชั้น ${p.level} ${typeLabel(p.type)}`}
                style={[
                  styles.pin,
                  {
                    left: (p.x / 100) * size - PIN / 2,
                    top: (p.y / 100) * size - PIN / 2,
                    backgroundColor: biz ? colors.gold : colors.info,
                    borderColor: selected ? colors.textStrong : colors.card,
                    transform: [{ scale: selected ? 1.35 : 1 }],
                  },
                ]}
              />
            );
          })}

          {mores.map((m) => (
            <View
              key={`more-${m.level}`}
              pointerEvents="none"
              style={[
                styles.more,
                { left: (m.x / 100) * size - 18, top: (m.y / 100) * size - 10, backgroundColor: colors.card, borderColor: colors.border },
              ]}
            >
              <Text style={[typography.micro, { color: colors.textMuted }]}>+{fmtCount(m.n)}</Text>
            </View>
          ))}

          <View pointerEvents="none" style={[styles.me, { left: size / 2 - 26, top: size / 2 - 26 }]}>
            <PersonAvatar uri={meAvatar} name={meName} size={52} ring="gold" />
          </View>
        </View>
      )}
    </View>
  );
};

const styles = StyleSheet.create({
  wrap: {
    width: '100%',
    alignItems: 'center',
  },
  levelTag: {
    position: 'absolute',
    width: 44,
    alignItems: 'center',
    borderRadius: 8,
  },
  pin: {
    position: 'absolute',
    width: PIN,
    height: PIN,
    borderRadius: PIN / 2,
    borderWidth: 2,
  },
  more: {
    position: 'absolute',
    minWidth: 36,
    paddingHorizontal: 4,
    alignItems: 'center',
    borderRadius: 10,
    borderWidth: 1,
  },
  me: {
    position: 'absolute',
  },
});
