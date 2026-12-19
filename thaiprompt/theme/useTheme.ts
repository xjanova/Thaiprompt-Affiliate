/**
 * useTheme — ดึงชุดสีตามโหมดมืด/สว่าง
 *
 * ลำดับการตัดสินใจ:
 *   1. ผู้ใช้ตั้งธีมในหน้า "ตั้งค่า" (useAppStore.themeMode = light | dark) → ใช้ค่านั้น
 *   2. themeMode = system → ตามระบบ (useColorScheme)
 *   0. (ก่อนข้อ 1) อยู่ใต้ <ThemeOverrideProvider> → ใช้ธีมนั้น — หน้าร้านที่ผู้ขายเลือกเทมเพลต (เช่น Royal Night = มืดเสมอ)
 */

import { createContext, createElement, useContext, useMemo, type ReactNode } from 'react';
import { useColorScheme } from 'react-native';
import { useAppStore } from '@/stores/appStore';
import {
  darkColors,
  darkGradients,
  lightColors,
  lightGradients,
  buttonEdgeColors,
  type ThemeColors,
  type ThemeGradients,
} from './tokens';

export interface AppTheme {
  isDark: boolean;
  colors: ThemeColors;
  gradients: ThemeGradients;
  buttonEdges: (typeof buttonEdgeColors)['light'] | (typeof buttonEdgeColors)['dark'];
}

/** ธีมคงที่ (ใช้นอก component เช่นใน StyleSheet ที่ไม่ขึ้นกับโหมด) */
export const LIGHT_THEME: AppTheme = {
  isDark: false,
  colors: lightColors,
  gradients: lightGradients,
  buttonEdges: buttonEdgeColors.light,
};

export const DARK_THEME: AppTheme = {
  isDark: true,
  colors: darkColors,
  gradients: darkGradients,
  buttonEdges: buttonEdgeColors.dark,
};

/** ธีมเฉพาะกิ่ง (null = ใช้ธีมของแอปตามปกติ) */
const ThemeOverrideContext = createContext<AppTheme | null>(null);

/**
 * hook หลักของธีม
 *
 * @example
 * const { colors, gradients, isDark } = useTheme();
 * <View style={{ backgroundColor: colors.background }} />
 */
export const useTheme = (): AppTheme => {
  const override = useContext(ThemeOverrideContext);
  const systemScheme = useColorScheme();
  const themeMode = useAppStore((state) => state.themeMode);

  const isDark = themeMode === 'system' ? systemScheme === 'dark' : themeMode === 'dark';

  const appTheme = useMemo(() => (isDark ? DARK_THEME : LIGHT_THEME), [isDark]);
  return override ?? appTheme;
};

/**
 * ครอบส่วนของจอให้ใช้ธีมที่กำหนด — ทุก component ข้างในที่เรียก useTheme() จะได้ธีมนี้
 *
 * @example
 * <ThemeOverrideProvider theme={storeTheme}><Screen>...</Screen></ThemeOverrideProvider>
 */
export const ThemeOverrideProvider = ({ theme, children }: { theme: AppTheme | null; children?: ReactNode }) =>
  createElement(ThemeOverrideContext.Provider, { value: theme }, children);
