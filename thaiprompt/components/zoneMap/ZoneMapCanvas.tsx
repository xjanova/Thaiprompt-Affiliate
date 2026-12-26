/**
 * 🗺️ ผืนแผนที่ประเทศไทยแบ่งตามเขตผู้จัดการ (react-native-svg) — ทำใหม่ในแอป ไม่ส่งไปหน้าเว็บ (เจ้าของสั่ง 2026-12-22)
 *
 * เจาะลึกแบบเดียวกับเว็บ: ทั้งประเทศ → ภาค → จังหวัด → อำเภอ
 * - เปลี่ยนระดับ = เปลี่ยน viewBox (เส้นคมทุกระดับ ไม่ต้องขยายภาพ)
 * - วาดเฉพาะของที่อยู่ในระดับที่ดู (ทั้งประเทศใช้เส้นแบบหยาบ) → ลื่นบนมือถือรุ่นเล็ก
 * - แตะ → แปลงจุดบนจอเป็นพิกัดแผนที่ แล้วหาอำเภอด้วย point-in-polygon (ไม่ผูก onPress กับ path นับร้อย)
 * - สีอำเภอ = สีผู้จัดการที่จอง · ยังว่าง = สีนีออนประจำภาคแบบจาง
 */

import React, { memo, useCallback, useMemo, useState } from 'react';
import { Pressable, StyleSheet, View, type GestureResponderEvent, type LayoutChangeEvent } from 'react-native';
import Svg, { Circle, G, Path, Text as SvgText } from 'react-native-svg';
import { useTheme } from '@/theme';
import {
  REGION_HUES,
  amphoeAt,
  fitViewBox,
  screenToMap,
  type AmphoeShape,
  type Bounds,
  type RegionKey,
  type ZoneMapModel,
} from '@/utils/zoneMapGeo';
import type { ZoneManager } from '@/services/api/zoneMapApi';

export type ZoneLevel = 'country' | 'region' | 'province';

export interface ZoneMapCanvasProps {
  model: ZoneMapModel;
  level: ZoneLevel;
  region: RegionKey | null;
  province: string | null;
  selected: string | null;
  claims: Record<string, number>;
  managersById: Record<number, ZoneManager>;
  /** ผู้จัดการที่กำลังดูเขต (อำเภออื่นจางลง) */
  focusManager: number | null;
  /** บังคับกรอบภาพ (เช่น ซูมไปเขตของผู้จัดการที่เลือก) — null = ตามระดับ */
  fitBounds: Bounds | null;
  height: number;
  onTapAmphoe: (a: AmphoeShape) => void;
  onTapEmpty: () => void;
}

const FREE_OPACITY = 0.5;

const ZoneMapCanvasBase: React.FC<ZoneMapCanvasProps> = ({
  model,
  level,
  region,
  province,
  selected,
  claims,
  managersById,
  focusManager,
  fitBounds,
  height,
  onTapAmphoe,
  onTapEmpty,
}) => {
  const { colors, isDark } = useTheme();
  const [boxW, setBoxW] = useState(0);

  const onLayout = useCallback((e: LayoutChangeEvent) => {
    const w = Math.round(e.nativeEvent.layout.width);
    setBoxW((prev) => (prev === w ? prev : w));
  }, []);

  const aspect = boxW > 0 ? boxW / height : 0.6;

  // กรอบภาพตามระดับที่ดู
  const vb = useMemo(() => {
    let b: Bounds = [0, 0, model.width, model.height];
    if (fitBounds) b = fitBounds;
    else if (level === 'province' && province && model.proByCode[province]) b = model.proByCode[province].bounds;
    else if (level === 'region' && region && model.regByKey[region]) b = model.regByKey[region]!.bounds;
    return fitViewBox(b, aspect, level === 'country' && !fitBounds ? 0.03 : 0.08);
  }, [model, level, region, province, fitBounds, aspect]);

  // หน่วยแผนที่ต่อ 1 พิกเซล — ใช้กำหนดความหนาเส้น/ขนาดตัวอักษรให้คงที่บนจอ
  const px = boxW > 0 ? Math.max(vb.w / boxW, vb.h / height) : 1;

  const fillFor = useCallback(
    (a: AmphoeShape) => {
      const owner = claims[a.code];
      if (!owner) return REGION_HUES[a.region];
      return managersById[owner]?.color || '#94a3b8';
    },
    [claims, managersById]
  );

  const inScope = useCallback(
    (a: AmphoeShape) => {
      if (level === 'province') return a.proCode === province;
      if (level === 'region') return a.region === region;
      return true;
    },
    [level, province, region]
  );

  const border = isDark ? 'rgba(255,255,255,0.55)' : 'rgba(15,23,42,0.55)';
  const thin = isDark ? 'rgba(255,255,255,0.22)' : 'rgba(15,23,42,0.22)';
  const labelFill = isDark ? '#f8fafc' : '#0f172a';
  const labelHalo = isDark ? 'rgba(2,6,23,0.85)' : 'rgba(255,255,255,0.9)';

  // ชั้นอำเภอ
  const amphoeLayer = useMemo(() => {
    const out: React.ReactNode[] = [];
    for (const a of model.amphoes) {
      const scope = inScope(a);
      // ระดับภาค/จังหวัด: วาดเฉพาะในภาคเดียวกัน (นอกนั้นแสดงเป็นเงาภาคจางๆ ด้านล่าง)
      if (level !== 'country' && a.region !== region) continue;
      const owner = claims[a.code];
      let opacity = owner ? 0.92 : FREE_OPACITY;
      if (focusManager) opacity = owner === focusManager ? 0.95 : 0.12;
      else if (!scope) opacity *= 0.3;
      out.push(
        <Path
          key={a.code}
          d={level === 'country' ? a.dLow : a.d}
          fill={fillFor(a)}
          fillOpacity={opacity}
          stroke={level === 'country' ? 'none' : thin}
          strokeWidth={0.6 * px}
          strokeLinejoin="round"
        />
      );
    }
    return out;
  }, [model, level, region, inScope, claims, focusManager, fillFor, thin, px]);

  // เงาภาคอื่น (ระดับภาค/จังหวัด)
  const otherRegions = useMemo(
    () =>
      level === 'country'
        ? null
        : model.regions
            .filter((r) => r.key !== region)
            .map((r) => <Path key={r.key} d={r.dLow} fill={colors.textFaint} fillOpacity={0.12} stroke={thin} strokeWidth={0.6 * px} />),
    [model, level, region, colors.textFaint, thin, px]
  );

  // เส้นขอบจังหวัด/ภาค
  const borders = useMemo(() => {
    if (level === 'country') {
      return model.regions.map((r) => <Path key={r.key} d={r.dLow} fill="none" stroke={border} strokeWidth={1 * px} strokeLinejoin="round" />);
    }
    return model.provinces
      .filter((p) => p.region === region)
      .map((p) => (
        <Path
          key={p.code}
          d={p.d}
          fill="none"
          stroke={border}
          strokeWidth={(p.code === province ? 2 : 1) * px}
          strokeLinejoin="round"
        />
      ));
  }, [model, level, region, province, border, px]);

  // ป้ายชื่อ: ทั้งประเทศ = ชื่อภาค · ภาค = ชื่อจังหวัด · จังหวัด = ชื่ออำเภอ
  const labels = useMemo(() => {
    const fs = (level === 'province' ? 10 : level === 'region' ? 9.5 : 12) * px;
    const items: { key: string; x: number; y: number; text: string }[] =
      level === 'country'
        ? model.regions.map((r) => ({ key: r.key, x: r.label[0], y: r.label[1], text: r.name }))
        : level === 'region'
          ? model.provinces.filter((p) => p.region === region).map((p) => ({ key: p.code, x: p.label[0], y: p.label[1], text: p.name }))
          : model.amphoes.filter((a) => a.proCode === province).map((a) => ({ key: a.code, x: a.label[0], y: a.label[1], text: a.name }));
    // วาด 2 ชั้น: ขอบเรืองรอบตัวอักษร แล้วตัวอักษรทับ (อ่านออกบนทุกสี)
    return items.map((it) => (
      <G key={it.key}>
        <SvgText
          x={it.x}
          y={it.y}
          fontSize={fs}
          fontWeight="700"
          fill={labelHalo}
          stroke={labelHalo}
          strokeWidth={fs * 0.3}
          strokeLinejoin="round"
          textAnchor="middle"
          alignmentBaseline="middle"
        >
          {it.text}
        </SvgText>
        <SvgText x={it.x} y={it.y} fontSize={fs} fontWeight="700" fill={labelFill} textAnchor="middle" alignmentBaseline="middle">
          {it.text}
        </SvgText>
      </G>
    ));
  }, [model, level, region, province, px, labelFill, labelHalo]);

  // อำเภอที่เลือก (ขอบทองหนา)
  const selectedShape = selected ? model.ampByCode[selected] : null;

  // หมุดออฟฟิศของผู้จัดการ
  const pins = useMemo(() => {
    const out: React.ReactNode[] = [];
    for (const m of Object.values(managersById)) {
      if (!m.office) continue;
      if (focusManager && m.id !== focusManager) continue;
      const [x, y] = model.project(m.office.lng, m.office.lat);
      out.push(
        <G key={m.id}>
          <Circle cx={x} cy={y} r={7 * px} fill="#ffffff" fillOpacity={0.95} />
          <Circle cx={x} cy={y} r={5 * px} fill={m.color} />
        </G>
      );
    }
    return out;
  }, [managersById, focusManager, model, px]);

  const onPress = useCallback(
    (e: GestureResponderEvent) => {
      if (boxW <= 0) return;
      const [mx, my] = screenToMap(vb, boxW, height, e.nativeEvent.locationX, e.nativeEvent.locationY);
      const hit = amphoeAt(model, mx, my);
      if (hit) onTapAmphoe(hit);
      else onTapEmpty();
    },
    [boxW, vb, height, model, onTapAmphoe, onTapEmpty]
  );

  return (
    <View style={[styles.box, { height }]} onLayout={onLayout}>
      {boxW > 0 ? (
        <Pressable
          onPress={onPress}
          style={StyleSheet.absoluteFill}
          accessibilityRole="image"
          accessibilityLabel="แผนที่ประเทศไทยแบ่งตามเขตผู้จัดการ แตะภาค จังหวัด หรืออำเภอเพื่อดูรายละเอียด"
        >
          <Svg width={boxW} height={height} viewBox={`${vb.x} ${vb.y} ${vb.w} ${vb.h}`} preserveAspectRatio="xMidYMid meet">
            {otherRegions}
            {amphoeLayer}
            {borders}
            {selectedShape ? (
              <Path d={selectedShape.d} fill="#fbbf24" fillOpacity={0.25} stroke="#f59e0b" strokeWidth={3 * px} strokeLinejoin="round" />
            ) : null}
            {pins}
            {labels}
          </Svg>
        </Pressable>
      ) : null}
    </View>
  );
};

export const ZoneMapCanvas = memo(ZoneMapCanvasBase);

const styles = StyleSheet.create({
  box: { width: '100%', overflow: 'hidden' },
});
