/**
 * สิทธิ์กล้อง + ไมโครโฟน สำหรับหน้าส่งภาพไลฟ์จากกล้องมือถือ (โหมด WebRTC / WHIP)
 *
 * หน้าส่งภาพ (resources/views/live/broadcast.blade.php) ขอทั้งภาพและเสียงพร้อมกันใน getUserMedia
 * ขาดไมโครโฟนอย่างเดียว = เปิดกล้องไม่ได้ทั้งหมด → ต้องได้ทั้งสองสิทธิ์ก่อนเปิดหน้าส่งภาพ
 *
 * ⚠️ iOS: ถ้าแอปรุ่นนั้นไม่มี NSMicrophoneUsageDescription แล้วไปอ่าน/ขอสิทธิ์ไมค์ผ่าน expo-camera
 *    = แอปล้มทันที (RCTFatal ใน CameraPermissionsRequester.swift) จึงต้องเช็คก่อนแตะสิทธิ์ไมค์ทุกครั้ง
 * ⚠️ Android: RECORD_AUDIO อยู่ใน blockedPermissions = ขอไม่ได้ และหน้าตั้งค่าของเครื่องก็ไม่มีให้เปิด
 *    → ทั้งสองกรณีถือว่า "แอปรุ่นนี้ยังส่งภาพจากกล้องไม่ได้" (ต้องอัปเดตแอป)
 *
 * เช็คจาก config ที่ฝังมากับตัวแอป (Constants.expoConfig — แอปนี้ไม่มี expo-updates จึงตรงกับ binary เสมอ)
 */

import { useCallback, useEffect, useRef, useState } from 'react';
import { AppState, Linking, Platform } from 'react-native';
import Constants from 'expo-constants';
import { Camera, type PermissionResponse } from 'expo-camera';

const RECORD_AUDIO = 'android.permission.RECORD_AUDIO';

const isRecordAudio = (p: unknown): boolean => p === RECORD_AUDIO || p === 'RECORD_AUDIO';

/** ค่าที่ตั้งให้ปลั๊กอินตัวหนึ่งใน app.json (undefined = ไม่ได้ใช้ปลั๊กอินนั้น) */
const pluginOptions = (name: string): Record<string, unknown> | undefined => {
  const plugins = (Constants.expoConfig?.plugins ?? []) as unknown[];
  for (const entry of plugins) {
    if (entry === name) return {};
    if (Array.isArray(entry) && entry[0] === name) {
      const options = entry[1];
      return options && typeof options === 'object' ? (options as Record<string, unknown>) : {};
    }
  }
  return undefined;
};

/** ปลั๊กอินที่ตั้ง microphonePermission: false = ตอน build ลบคำอธิบายไมค์ของ iOS ทิ้ง และ (image-picker) บล็อก RECORD_AUDIO ของ Android */
const MIC_PLUGINS = ['expo-camera', 'expo-image-picker'];

/**
 * แอปรุ่นนี้ประกาศสิทธิ์ไมโครโฟนไว้หรือไม่ (ไม่รู้ = ถือว่าไม่มี เพื่อกันแอปล้มบน iOS)
 *
 * ⚠️ ค่า infoPlist ใน app.json ไม่ใช่ค่าสุดท้าย — ปลั๊กอินที่ตั้ง microphonePermission: false
 *    จะลบ NSMicrophoneUsageDescription ทิ้งตอน build จึงต้องเช็คปลั๊กอินก่อนเสมอ
 */
export const isMicrophoneDeclaredInBuild = (): boolean => {
  const config = Constants.expoConfig;
  if (!config) return false;
  const camera = pluginOptions('expo-camera');
  const micTurnedOff = MIC_PLUGINS.some((name) => pluginOptions(name)?.microphonePermission === false);

  if (Platform.OS === 'ios') {
    if (micTurnedOff) return false;
    const plist = (config.ios?.infoPlist ?? {}) as Record<string, unknown>;
    const fromPlist = plist.NSMicrophoneUsageDescription;
    if (typeof fromPlist === 'string' && fromPlist.trim() !== '') return true;
    // ปลั๊กอิน expo-camera ใส่คำอธิบายไมค์ให้เองเมื่อไม่ได้ตั้ง microphonePermission: false
    return camera !== undefined;
  }

  if (Platform.OS === 'android') {
    if (pluginOptions('expo-image-picker')?.microphonePermission === false) return false;
    if ((config.android?.blockedPermissions ?? []).some(isRecordAudio)) return false;
    if ((config.android?.permissions ?? []).some(isRecordAudio)) return true;
    return camera !== undefined && camera.recordAudioAndroid !== false;
  }

  return false;
};

export type BroadcastPermissionState =
  | { kind: 'checking' }
  | { kind: 'granted' }
  /** ยังไม่ได้สิทธิ์ · blocked = ปฏิเสธถาวร ต้องไปเปิดในการตั้งค่าของเครื่อง */
  | { kind: 'denied'; blocked: boolean; camera: boolean; microphone: boolean }
  /** แอปรุ่นนี้ไม่ได้ประกาศสิทธิ์ไมโครโฟน — ต้องอัปเดตแอป */
  | { kind: 'unsupported' };

const evaluate = (camera: PermissionResponse, microphone: PermissionResponse): BroadcastPermissionState => {
  if (camera.granted && microphone.granted) return { kind: 'granted' };
  const blocked =
    (!camera.granted && camera.canAskAgain === false) || (!microphone.granted && microphone.canAskAgain === false);
  return { kind: 'denied', blocked, camera: camera.granted, microphone: microphone.granted };
};

/**
 * ขอสิทธิ์กล้อง + ไมโครโฟน (ขอให้อัตโนมัติครั้งแรกที่เปิดหน้า)
 * - กลับมาจากหน้าตั้งค่าของเครื่อง (แอปกลับมาอยู่หน้าจอ) → ตรวจใหม่เอง
 * - request(): ปฏิเสธถาวร = เปิดหน้าตั้งค่า · ไม่งั้นขอใหม่
 *
 * @param enabled false = ยังไม่ต้องขอ (เช่น ลิงก์ส่งภาพหมดอายุ)
 */
export const useBroadcastPermissions = (enabled: boolean) => {
  const [state, setState] = useState<BroadcastPermissionState>({ kind: 'checking' });
  const mountedRef = useRef(true);
  const busyRef = useRef(false);
  const stateRef = useRef(state);
  stateRef.current = state;

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  const check = useCallback(async (ask: boolean) => {
    if (busyRef.current) return;
    // ⚠️ ต้องเช็คก่อนแตะสิทธิ์ไมค์ (iOS ไม่มีคำอธิบายไมค์ = แอปล้ม)
    if (!isMicrophoneDeclaredInBuild()) {
      if (mountedRef.current) setState({ kind: 'unsupported' });
      return;
    }
    busyRef.current = true;
    try {
      let camera = await Camera.getCameraPermissionsAsync();
      let microphone = await Camera.getMicrophonePermissionsAsync();
      if (ask) {
        if (!camera.granted && camera.canAskAgain) camera = await Camera.requestCameraPermissionsAsync();
        if (!microphone.granted && microphone.canAskAgain) microphone = await Camera.requestMicrophonePermissionsAsync();
      }
      if (mountedRef.current) setState(evaluate(camera, microphone));
    } catch {
      if (mountedRef.current) setState({ kind: 'denied', blocked: false, camera: false, microphone: false });
    } finally {
      busyRef.current = false;
    }
  }, []);

  // เปิดหน้า → ขอสิทธิ์ทันที (ผู้ขายกด "เปิดกล้อง" มาเองแล้ว)
  useEffect(() => {
    if (enabled) check(true);
  }, [enabled, check]);

  // กลับมาจากหน้าตั้งค่า → อ่านสิทธิ์ใหม่ (ไม่ขอซ้ำ)
  useEffect(() => {
    if (!enabled) return undefined;
    const sub = AppState.addEventListener('change', (next) => {
      if (next === 'active' && stateRef.current.kind !== 'granted') check(false);
    });
    return () => sub.remove();
  }, [enabled, check]);

  const request = useCallback(async () => {
    const current = stateRef.current;
    if (current.kind === 'denied' && current.blocked) {
      try {
        await Linking.openSettings();
      } catch {
        // เปิดหน้าตั้งค่าไม่ได้ — ผู้ใช้ไปเปิดเองได้
      }
      return;
    }
    await check(true);
  }, [check]);

  return { state, request };
};
