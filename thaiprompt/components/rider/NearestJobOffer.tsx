/**
 * NearestJobOffer — "งานที่ใกล้คุณที่สุดตอนนี้" ใช้ตอนงานที่เปิดมาไม่ว่างแล้ว (แตะแจ้งเตือนช้าไป/มีคนรับไปก่อน)
 *
 * - ดึงรายการงานเดียวกับหน้า "งานใกล้ฉัน" (GET /rider/jobs/available) แล้วเลือกใบที่จุดรับใกล้ที่สุด 1 ใบ
 * - กดรับได้จากการ์ดนี้เลย ไม่ต้องย้อนกลับไปหน้ารายการ
 * - มีงานค้างอยู่ → ปุ่มไปงานปัจจุบัน · ไม่มีงาน/โหลดไม่ได้/ปิดรับงานอยู่ → ปุ่มไปหน้ารายการ (หน้านั้นบอกเหตุผล + ปุ่มแก้)
 */

import React, { useCallback, useEffect, useRef, useState } from 'react';
import { StyleSheet, View } from 'react-native';
import { router } from 'expo-router';
import { spacing, typography, useTheme } from '@/theme';
import { Button3D, SectionHeader } from '@/components/ui';
import { Text } from '@/components/ui/Text';
import { getAvailableJobs, rejectRiderJob, type RiderJobSummary } from '@/services/api/riderApi';
import { getCurrentCoords } from '@/services/location';
import { JobOfferCard } from './JobOfferCard';
import { nearestJob } from './jobBar';

export interface NearestJobOfferProps {
  /** งานที่รู้แล้วว่าไม่ว่าง — ไม่เสนอซ้ำ (เปลี่ยนค่า = หาใหม่) */
  excludeIds: readonly number[];
  acceptingId: number | null;
  onAccept: (jobId: number) => Promise<void>;
}

type State =
  | { kind: 'loading' }
  | { kind: 'job'; job: RiderJobSummary }
  | { kind: 'busy'; activeJobId: number | null }
  | { kind: 'none' };

export const NearestJobOffer: React.FC<NearestJobOfferProps> = ({ excludeIds, acceptingId, onAccept }) => {
  const { colors } = useTheme();
  const [state, setState] = useState<State>({ kind: 'loading' });
  /** งานที่กด "ข้าม" จากการ์ดนี้ */
  const [skipped, setSkipped] = useState<readonly number[]>([]);
  const requestIdRef = useRef(0);

  // ใช้ข้อความเป็น key — array ใหม่ที่ค่าเดิมไม่ทำให้โหลดซ้ำ
  const excludeKey = [...excludeIds, ...skipped].sort((a, b) => a - b).join(',');

  const find = useCallback(async () => {
    const requestId = ++requestIdRef.current;
    setState({ kind: 'loading' });
    const coords = await getCurrentCoords({ timeoutMs: 4000 }).catch(() => null);
    const result = await getAvailableJobs(
      coords ? { latitude: coords.latitude, longitude: coords.longitude } : undefined
    );
    if (requestId !== requestIdRef.current) return;
    if (result.success && result.data?.reason === 'busy') {
      setState({ kind: 'busy', activeJobId: result.data.active_job_id ?? null });
      return;
    }
    const excluded = new Set(excludeKey ? excludeKey.split(',').map(Number) : []);
    const job = result.success ? nearestJob(result.data?.jobs, excluded) : null;
    setState(job ? { kind: 'job', job } : { kind: 'none' });
  }, [excludeKey]);

  useEffect(() => {
    find();
    return () => {
      // ออกจากหน้า/หาใหม่ → ทิ้งผลของรอบเก่า
      requestIdRef.current += 1;
    };
  }, [find]);

  const skip = async (job: RiderJobSummary) => {
    setSkipped((prev) => [...prev, job.id]);
    await rejectRiderJob(job.id); // ซ่อนไม่สำเร็จก็ไม่เป็นไร รอบหน้าอาจเห็นอีก
  };

  if (state.kind === 'loading') {
    return (
      <Text style={[typography.bodySm, styles.center, { color: colors.textMuted }]}>กำลังหางานที่ใกล้คุณที่สุด...</Text>
    );
  }

  if (state.kind === 'busy') {
    return (
      <Button3D
        title="ไปที่งานปัจจุบัน"
        icon="navigation-arrow"
        size="lg"
        fullWidth
        onPress={() =>
          router.replace((state.activeJobId ? `/rider-job-detail?id=${state.activeJobId}` : '/rider-job-detail') as never)
        }
      />
    );
  }

  return (
    <View>
      {state.kind === 'job' && (
        <>
          <SectionHeader title="งานที่ใกล้คุณที่สุดตอนนี้" icon="moped" />
          <JobOfferCard
            job={state.job}
            accepting={acceptingId === state.job.id}
            disabled={acceptingId !== null}
            onAccept={() => onAccept(state.job.id)}
            onSkip={() => skip(state.job)}
            onOpen={() => router.replace(`/rider-job-detail?id=${state.job.id}` as never)}
          />
        </>
      )}
      <Button3D
        title={state.kind === 'job' ? 'ดูงานทั้งหมด' : 'ดูงานอื่น'}
        icon="moped"
        size="lg"
        variant={state.kind === 'job' ? 'secondary' : 'primary'}
        fullWidth
        onPress={() => router.replace('/rider-jobs' as never)}
        style={styles.gapTop}
      />
    </View>
  );
};

const styles = StyleSheet.create({
  center: {
    textAlign: 'center',
  },
  gapTop: {
    marginTop: spacing.md,
  },
});

export default NearestJobOffer;
