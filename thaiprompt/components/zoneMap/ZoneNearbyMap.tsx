/**
 * แผนที่เล็กของหน้า "ผู้จัดการเขตใกล้คุณ" — เขตที่อยู่และเขตรอบๆ มีหมายเลขตรงกับรายการใต้แผนที่
 *
 * แตะหมุดหรือพื้นที่เขตเพื่อเลือก (โปรแกรมอ่านจอใช้รายการแทนได้ครบ)
 */

import React, { memo, useCallback, useMemo, useState } from 'react';
import { Pressable, StyleSheet, View, type GestureResponderEvent, type LayoutChangeEvent } from 'react-native';
import Svg, { Circle, G, Path, Text as SvgText } from 'react-native-svg';
import { Text } from '@/components/ui/Text';
import { useTheme, spacing, typography } from '@/theme';
import { amphoeAt, fitViewBox, screenToMap, unionBounds, type ZoneMapModel } from '@/utils/zoneMapGeo';
import type { NearbyZone } from '@/services/api/zoneMapApi';

export interface ZoneNearbyMapProps {
  model: ZoneMapModel;
  zones: NearbyZone[];
  /** เขตที่อยู่ (หรือที่เลือกเอง) */
  here: string;
  hereWord: string;
  selected: string;
  onSelect: (code: string) => void;
}

/** แตะห่างหมุดได้ไม่เกินเท่านี้ (px) — เขตในเมืองเล็กกว่านิ้ว */
const PIN_REACH = 24;

const ZoneNearbyMapBase: React.FC<ZoneNearbyMapProps> = ({ model, zones, here, hereWord, selected, onSelect }) => {
  const { colors } = useTheme();
  const [boxW, setBoxW] = useState(0);
  const height = Math.round(Math.min(Math.max(boxW * 0.78, 220), 380));

  const onLayout = useCallback((e: LayoutChangeEvent) => {
    const w = Math.round(e.nativeEvent.layout.width);
    setBoxW((prev) => (prev === w ? prev : w));
  }, []);

  const view = useMemo(() => {
    const bounds = unionBounds(zones.map((z) => model.ampByCode[z.code]).filter(Boolean));
    if (!bounds || boxW <= 0) return null;
    const vb = fitViewBox(bounds, boxW / height, 0.06);
    return {
      vb,
      px: vb.w / boxW,
      shapes: model.amphoes.filter(
        ({ bounds: b }) => b[2] > vb.x && b[0] < vb.x + vb.w && b[3] > vb.y && b[1] < vb.y + vb.h
      ),
    };
  }, [model, zones, boxW, height]);

  const onPress = useCallback(
    (e: GestureResponderEvent) => {
      if (!view) return;
      const [x, y] = screenToMap(view.vb, boxW, height, e.nativeEvent.locationX, e.nativeEvent.locationY);
      let best: { code: string; dist: number } | null = null;
      for (const z of zones) {
        const at = model.ampByCode[z.code]?.label;
        if (!at) continue;
        const dist = Math.hypot(at[0] - x, at[1] - y) / view.px;
        if (dist <= PIN_REACH && (!best || dist < best.dist)) best = { code: z.code, dist };
      }
      const code = best?.code ?? amphoeAt(model, x, y)?.code;
      if (code && zones.some((z) => z.code === code)) onSelect(code);
    },
    [view, boxW, height, zones, model, onSelect]
  );

  if (!zones.some((z) => model.ampByCode[z.code])) return null;

  const byCode = Object.fromEntries(zones.map((z) => [z.code, z]));
  const selectedShape = model.ampByCode[selected];

  return (
    <View>
      <View style={[styles.box, { height, backgroundColor: colors.inset }]} onLayout={onLayout}>
        {view ? (
          <Pressable
            onPress={onPress}
            style={StyleSheet.absoluteFill}
            accessibilityRole="image"
            accessibilityLabel="แผนที่เขตรอบตัวคุณ หมายเลขตรงกับรายชื่อเขตด้านล่าง"
          >
            <Svg width={boxW} height={height} viewBox={`${view.vb.x} ${view.vb.y} ${view.vb.w} ${view.vb.h}`}>
              {view.shapes.map((a) => {
                const z = byCode[a.code];
                return (
                  <Path
                    key={a.code}
                    d={a.d}
                    fill={!z ? colors.textFaint : z.manager ? colors.info : colors.card}
                    fillOpacity={!z ? 0.12 : z.manager ? 0.45 : 1}
                    stroke={colors.textFaint}
                    strokeOpacity={0.7}
                    strokeWidth={0.8 * view.px}
                    strokeLinejoin="round"
                  />
                );
              })}
              {/* เขตที่เลือกวาดทีหลัง เส้นขอบไม่ถูกเขตข้างๆ ทับ */}
              {selectedShape ? (
                <Path d={selectedShape.d} fill="none" stroke={colors.gold} strokeWidth={3 * view.px} strokeLinejoin="round" />
              ) : null}
              {zones.map((z, i) => {
                const at = model.ampByCode[z.code]?.label;
                if (!at) return null;
                const on = z.code === selected;
                return (
                  <G key={z.code}>
                    {z.code === here ? <Circle cx={at[0]} cy={at[1]} r={19 * view.px} fill={colors.gold} fillOpacity={0.35} /> : null}
                    <Circle
                      cx={at[0]}
                      cy={at[1]}
                      r={12 * view.px}
                      fill={on ? colors.gold : colors.navyFill}
                      stroke="#FFFFFF"
                      strokeWidth={2 * view.px}
                    />
                    <SvgText
                      x={at[0]}
                      y={at[1] + 4.6 * view.px}
                      fontSize={13 * view.px}
                      fontWeight="700"
                      fill={on ? colors.textOnGold : '#FFFFFF'}
                      textAnchor="middle"
                    >
                      {String(i + 1)}
                    </SvgText>
                  </G>
                );
              })}
            </Svg>
          </Pressable>
        ) : null}
      </View>
      <View style={[styles.legend, { borderTopColor: colors.divider }]}>
        {[
          { label: 'มีผู้จัดการเขต', color: colors.info, opacity: 0.45 },
          { label: 'ทีมงานดูแล', color: colors.card, opacity: 1 },
          { label: hereWord, color: colors.gold, opacity: 0.6 },
        ].map((it) => (
          <View key={it.label} style={styles.legendItem}>
            <View style={[styles.swatch, { borderColor: colors.textFaint }]}>
              <View style={[StyleSheet.absoluteFill, { backgroundColor: it.color, opacity: it.opacity }]} />
            </View>
            <Text style={[typography.caption, { color: colors.textMuted }]}>{it.label}</Text>
          </View>
        ))}
      </View>
    </View>
  );
};

export const ZoneNearbyMap = memo(ZoneNearbyMapBase);

const styles = StyleSheet.create({
  box: { width: '100%', overflow: 'hidden' },
  legend: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    columnGap: spacing.lg,
    rowGap: spacing.xs,
    paddingHorizontal: spacing.lg,
    paddingVertical: spacing.md,
    borderTopWidth: StyleSheet.hairlineWidth,
  },
  legendItem: { flexDirection: 'row', alignItems: 'center', gap: spacing.xs },
  swatch: { width: 14, height: 14, borderRadius: 4, borderWidth: 1, overflow: 'hidden' },
});
