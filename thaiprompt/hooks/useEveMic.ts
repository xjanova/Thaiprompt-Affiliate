/**
 * ไมค์สำหรับพูดกับน้อง Eve — อัดเสียงสั้นๆ แล้วคืนไฟล์ให้ส่งไปถอดเป็นข้อความ
 *
 * - ขอสิทธิ์ตอนกดไมค์เท่านั้น · ปฏิเสธถาวร → พาไปตั้งค่าเครื่อง
 * - ครบ MAX_SECONDS หยุดเองแล้วส่ง · ออกจากจอหรือสลับแอประหว่างอัด = ทิ้งเสียง
 */

import { useCallback, useEffect, useRef, useState } from 'react';
import { Alert, AppState, Linking } from 'react-native';
import {
  AudioQuality,
  getRecordingPermissionsAsync,
  IOSOutputFormat,
  requestRecordingPermissionsAsync,
  setAudioModeAsync,
  useAudioRecorder,
  type RecordingOptions,
} from 'expo-audio';
import { isMicrophoneDeclaredInBuild } from '@/components/merchant/live/broadcastPermissions';

export const MAX_SECONDS = 45;

/** เสียงพูดอย่างเดียว ไฟล์เล็ก (45 วิ ≈ 270 KB · server รับไม่เกิน 768 KB) */
const SPEECH: RecordingOptions = {
  extension: '.m4a',
  sampleRate: 22050,
  numberOfChannels: 1,
  bitRate: 48000,
  android: { outputFormat: 'mpeg4', audioEncoder: 'aac' },
  ios: { outputFormat: IOSOutputFormat.MPEG4AAC, audioQuality: AudioQuality.MEDIUM, linearPCMBitDepth: 16, linearPCMIsBigEndian: false, linearPCMIsFloat: false },
  web: { mimeType: 'audio/webm', bitsPerSecond: 48000 },
};

const askPermission = async (): Promise<boolean> => {
  let mic = await getRecordingPermissionsAsync();
  if (!mic.granted && mic.canAskAgain) mic = await requestRecordingPermissionsAsync();
  if (mic.granted) return true;
  Alert.alert('ต้องการสิทธิ์ไมโครโฟน', 'เปิดสิทธิ์ไมโครโฟนให้แอปในการตั้งค่าของเครื่อง เพื่อพูดกับน้อง Eve หรือพิมพ์แทนก็ได้', [
    { text: 'ไว้ก่อน', style: 'cancel' },
    { text: 'เปิดการตั้งค่า', onPress: () => Linking.openSettings().catch(() => {}) },
  ]);
  return false;
};

export const useEveMic = (onRecorded: (uri: string) => void) => {
  const recorder = useAudioRecorder(SPEECH);
  /** null = ไม่ได้อัด */
  const [seconds, setSeconds] = useState<number | null>(null);
  const active = useRef(false);
  const starting = useRef(false);
  const mounted = useRef(true);
  const deliver = useRef(onRecorded);
  deliver.current = onRecorded;

  const finish = useCallback(
    async (send: boolean) => {
      if (!active.current) return;
      active.current = false;
      if (mounted.current) setSeconds(null);
      try {
        await recorder.stop();
      } catch {
        send = false;   // อัดไม่ทันเริ่ม หรือระบบหยุดไปแล้ว
      }
      setAudioModeAsync({ allowsRecording: false, playsInSilentMode: true }).catch(() => undefined);
      if (send && mounted.current && recorder.uri) deliver.current(recorder.uri);
    },
    [recorder]
  );

  const start = useCallback(async () => {
    if (active.current || starting.current) return;
    starting.current = true;
    try {
      if (!(await askPermission()) || !mounted.current) return;
      await setAudioModeAsync({ allowsRecording: true, playsInSilentMode: true });
      await recorder.prepareToRecordAsync();
      if (!mounted.current) return;
      recorder.record();
      active.current = true;
      setSeconds(0);
    } catch {
      Alert.alert('เปิดไมค์ไม่ได้', 'อาจมีแอปอื่นใช้ไมค์อยู่ ลองใหม่อีกครั้ง หรือพิมพ์แทนนะคะ');
    } finally {
      starting.current = false;
    }
  }, [recorder]);

  const recording = seconds !== null;
  useEffect(() => {
    if (!recording) return undefined;
    const began = Date.now();
    const timer = setInterval(() => {
      const passed = Math.floor((Date.now() - began) / 1000);
      if (passed >= MAX_SECONDS) finish(true);
      else setSeconds(passed);
    }, 500);
    const sub = AppState.addEventListener('change', (next) => {
      if (next === 'background') finish(false);
    });
    return () => {
      clearInterval(timer);
      sub.remove();
    };
  }, [recording, finish]);

  useEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
      // ตัวอัดถูกคืนหน่วยความจำพร้อมจอ — แค่คืนโหมดเสียงของเครื่อง
      if (active.current) setAudioModeAsync({ allowsRecording: false, playsInSilentMode: true }).catch(() => undefined);
      active.current = false;
    };
  }, []);

  return { supported: isMicrophoneDeclaredInBuild(), seconds, start, send: () => finish(true), cancel: () => finish(false) };
};
