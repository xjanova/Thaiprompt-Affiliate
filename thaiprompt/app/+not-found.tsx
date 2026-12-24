/**
 * ไม่พบหน้านี้ — ลิงก์เก่า/ผิด หรือหน้าที่มีเฉพาะบนเว็บไซต์
 * (ไม่มีไฟล์นี้ expo-router จะแสดงหน้า "Unmatched Route" ภาษาอังกฤษ)
 */

import React from 'react';
import { router } from 'expo-router';
import { EmptyState, Screen } from '@/components/ui';

export default function NotFoundScreen() {
  return (
    <Screen title="ไม่พบหน้านี้" scroll={false}>
      <EmptyState
        icon="magnifying-glass"
        title="ไม่พบหน้านี้ในแอป"
        message="ลิงก์อาจเก่าหรือไม่ถูกต้อง ลองเริ่มจากหน้าแรกนะ"
        actionLabel="ไปหน้าแรก"
        onAction={() => router.replace('/(tabs)' as never)}
      />
    </Screen>
  );
}
