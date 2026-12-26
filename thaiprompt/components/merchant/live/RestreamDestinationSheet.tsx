/**
 * แผ่นเพิ่ม / แก้ปลายทางส่งต่อไลฟ์ (Facebook / YouTube / TikTok / RTMP อื่น)
 *
 * ช่องเดียวกับหน้าเว็บ /seller/live/restream: แพลตฟอร์ม · ชื่อเรียก · ที่อยู่เซิร์ฟเวอร์ (RTMP URL) · คีย์สตรีม
 * กติกาเดียวกับ server (LiveRestreamService::saveDestination):
 *   - URL ว่าง = ใช้ค่าเริ่มต้นของแพลตฟอร์ม (TikTok / อื่นๆ ไม่มีค่าเริ่มต้น ร้านต้องวางเอง)
 *   - URL ต้องขึ้นต้นด้วย rtmp:// หรือ rtmps:// ไม่มีช่องว่าง ยาวไม่เกิน 500
 *   - คีย์สตรีม: ตอนเพิ่มต้องมี · ตอนแก้เว้นว่าง = ใช้คีย์เดิม · ห้ามมีช่องว่าง ยาวไม่เกิน 500
 *   - ชื่อเรียกว่าง = ใช้ชื่อแพลตฟอร์ม (ไม่เกิน 100 ตัวอักษร)
 * เปลี่ยนแพลตฟอร์ม → เติม URL เริ่มต้นให้ ถ้าช่องว่างอยู่หรือยังเป็นค่าเริ่มต้นของแพลตฟอร์มเดิม
 *
 * onSubmit คืน ApiFailure (แผ่นแสดงข้อความใต้ช่องที่ผิด) หรือ null = เรียบร้อย (ผู้เรียกปิดแผ่นเอง)
 *
 * ⚠️ คีย์สตรีมเป็นความลับ: อยู่ใน state ของแผ่นนี้เท่านั้น ห้าม log / ห้ามเก็บลงเครื่อง / ห้ามใส่ใน Alert
 *    ปิดแผ่นเมื่อไหร่ล้างคีย์ทิ้งทันที · ช่องกรอกปิดการเดาคำ/บันทึกรหัสผ่านอัตโนมัติ
 */

import React, { useEffect, useRef, useState } from 'react';
import { Alert, Platform, Pressable, StyleSheet, View } from 'react-native';
import { Text, TextInput } from '@/components/ui/Text';
import { Chip, Icon, resultHaptic, type IconName } from '@/components/ui';
import { Field, FormSheet } from '@/components/shop';
import { ErrorNote } from '@/components/seller';
import type { IconTileTone } from '@/components/merchant';
import { isThaiText, type ApiFailure } from '@/services/api/client';
import {
  RESTREAM_PLATFORMS,
  type RestreamDestination,
  type RestreamDestinationInput,
  type RestreamPlatform,
} from '@/services/api/sellerLiveApi';
import { useTheme, radii, spacing, typography } from '@/theme';
import { PLATFORM_HELP, PLATFORM_LABEL } from './liveHelpers';

/** ชื่อเรียกยาวสุด (validation ของ SellerLiveApiController::saveDestination) */
const LABEL_MAX = 100;
/** URL / คีย์สตรีมยาวสุด */
const URL_MAX = 500;
const KEY_MAX = 500;

/** ชื่อเรียกเริ่มต้นเมื่อร้านเว้นว่าง (ตรงกับ server) */
const DEFAULT_LABEL: Record<RestreamPlatform, string> = {
  facebook: 'Facebook',
  youtube: 'YouTube',
  tiktok: 'TikTok',
  custom: 'ปลายทางอื่น',
};

/** ไอคอน + โทนสีของแต่ละแพลตฟอร์ม (ใช้ทั้งในแผ่นนี้และรายการปลายทาง) */
export const RESTREAM_PLATFORM_LOOK: Record<RestreamPlatform, { icon: IconName; tone: IconTileTone }> = {
  facebook: { icon: 'users-three', tone: 'info' },
  youtube: { icon: 'play-circle', tone: 'danger' },
  tiktok: { icon: 'device-mobile', tone: 'neutral' },
  custom: { icon: 'broadcast', tone: 'navy' },
};

/** ที่อยู่เซิร์ฟเวอร์ต้องเป็น rtmp:// หรือ rtmps:// มีชื่อเครื่อง และไม่มีช่องว่าง */
const isRtmpUrl = (url: string): boolean => /^rtmps?:\/\/[^\s/?#]+\S*$/i.test(url);

type FieldKey = 'platform' | 'label' | 'url' | 'key';
type FieldErrors = Partial<Record<FieldKey, string>>;

/** ข้อความ validation รายช่องจาก server (เอาเฉพาะภาษาไทย ไม่มี = ใช้ข้อความสำรอง) */
const serverFieldError = (failure: ApiFailure, key: string, fallback: string): string | undefined => {
  const list = failure.errors?.[key];
  if (!Array.isArray(list) || list.length === 0) return undefined;
  const thai = list.find((item) => isThaiText(item));
  return thai ?? fallback;
};

/**
 * แปลงผลล้มเหลวจาก server เป็นข้อความใต้ช่อง
 * LiveException VALIDATION_ERROR ไม่บอกชื่อช่อง → ดูจากเนื้อความ (URL / คีย์ / แพลตฟอร์ม)
 */
const mapFailure = (failure: ApiFailure): { fields: FieldErrors; formError: string | null } => {
  const fields: FieldErrors = {
    platform: serverFieldError(failure, 'platform', 'แพลตฟอร์มไม่ถูกต้อง'),
    label: serverFieldError(failure, 'label', `ชื่อเรียกต้องไม่เกิน ${LABEL_MAX} ตัวอักษร`),
    url: serverFieldError(failure, 'rtmp_url', 'URL เซิร์ฟเวอร์ต้องขึ้นต้นด้วย rtmp:// หรือ rtmps://'),
    key: serverFieldError(failure, 'stream_key', 'คีย์สตรีมไม่ถูกต้อง'),
  };
  const hasField = Object.values(fields).some(Boolean);
  if (!hasField && failure.code === 'VALIDATION_ERROR') {
    const msg = failure.message;
    if (/url|เซิร์ฟเวอร์/i.test(msg)) fields.url = msg;
    else if (msg.includes('คีย์')) fields.key = msg;
    else if (msg.includes('แพลตฟอร์ม')) fields.platform = msg;
  }
  return { fields, formError: Object.values(fields).some(Boolean) ? null : failure.message };
};

export interface RestreamDestinationSheetProps {
  visible: boolean;
  /** null = เพิ่มปลายทางใหม่ */
  destination: RestreamDestination | null;
  /** URL เริ่มต้นของแต่ละแพลตฟอร์ม (จาก GET /seller/live/restream) */
  defaultUrls: Record<RestreamPlatform, string>;
  /** บันทึก — คืน ApiFailure ให้แผ่นแสดงข้อความ หรือ null = เรียบร้อย/ผู้เรียกจัดการแล้ว */
  onSubmit: (input: RestreamDestinationInput) => Promise<ApiFailure | null>;
  onClose: () => void;
}

export const RestreamDestinationSheet: React.FC<RestreamDestinationSheetProps> = ({
  visible,
  destination,
  defaultUrls,
  onSubmit,
  onClose,
}) => {
  const { colors } = useTheme();
  const isEdit = !!destination;

  const [platform, setPlatform] = useState<RestreamPlatform>('facebook');
  const [label, setLabel] = useState('');
  const [url, setUrl] = useState('');
  // ⚠️ ความลับ — ล้างทุกครั้งที่ปิดแผ่น
  const [streamKey, setStreamKey] = useState('');
  const [revealed, setRevealed] = useState(false);
  const [keyFocused, setKeyFocused] = useState(false);
  const [errors, setErrors] = useState<FieldErrors>({});
  const [formError, setFormError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const mountedRef = useRef(true);
  const busyRef = useRef(false);
  /** ค่าตอนเปิดแผ่น (ใช้เช็คว่าแก้อะไรไปหรือยังก่อนปิด) */
  const initialRef = useRef<{ platform: RestreamPlatform; label: string; url: string }>({
    platform: 'facebook',
    label: '',
    url: '',
  });

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  // เปิดแผ่น → เติมค่าเดิม / ค่าเริ่มต้น · ปิดแผ่น → ล้างคีย์สตรีมทิ้งทันที
  const destinationId = destination?.id ?? 0;
  useEffect(() => {
    if (!visible) {
      setStreamKey('');
      setRevealed(false);
      return;
    }
    const p: RestreamPlatform = destination?.platform ?? 'facebook';
    const l = destination?.label ?? '';
    const u = destination ? destination.rtmp_url : defaultUrls[p] ?? '';
    initialRef.current = { platform: p, label: l, url: u };
    setPlatform(p);
    setLabel(l);
    setUrl(u);
    setStreamKey('');
    setRevealed(false);
    setErrors({});
    setFormError(null);
    // ค่าเริ่มต้นอ่านตอนเปิดแผ่นเท่านั้น (ไม่ให้ข้อมูลที่โหลดใหม่ทับสิ่งที่กำลังพิมพ์)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [visible, destinationId]);

  const clearError = (key: FieldKey) => {
    if (errors[key]) setErrors((e) => ({ ...e, [key]: undefined }));
    if (formError) setFormError(null);
  };

  const pickPlatform = (next: RestreamPlatform) => {
    if (busy || next === platform) return;
    // URL ยังว่าง หรือยังเป็นค่าเริ่มต้นของแพลตฟอร์มเดิม → เปลี่ยนเป็นค่าเริ่มต้นของแพลตฟอร์มใหม่
    const current = url.trim();
    if (current === '' || current === (defaultUrls[platform] ?? '')) {
      setUrl(defaultUrls[next] ?? '');
    }
    setPlatform(next);
    setErrors((e) => ({ ...e, platform: undefined, url: undefined }));
    setFormError(null);
  };

  // ---------- ปิดแผ่น (กรอกค้างไว้ → ถามก่อน) ----------
  const requestClose = () => {
    if (busyRef.current) return;
    const init = initialRef.current;
    const dirty =
      streamKey.trim() !== '' || platform !== init.platform || label.trim() !== init.label.trim() || url.trim() !== init.url.trim();
    if (!dirty) {
      onClose();
      return;
    }
    Alert.alert('ทิ้งข้อมูลที่กรอกไว้?', 'ข้อมูลปลายทางที่ยังไม่บันทึกจะหายไป', [
      { text: 'กรอกต่อ', style: 'cancel' },
      { text: 'ทิ้งข้อมูล', style: 'destructive', onPress: onClose },
    ]);
  };

  // ---------- บันทึก ----------
  const submit = async () => {
    if (busyRef.current) return;
    setFormError(null);

    const next: FieldErrors = {};
    const cleanLabel = label.trim();
    let cleanUrl = url.trim();
    // คีย์ที่คัดลอกมามักติดขึ้นบรรทัดใหม่/ช่องว่างท้าย — ตัดหัวท้ายให้ (server ก็ตัดเหมือนกัน)
    const cleanKey = streamKey.trim();

    if (cleanLabel.length > LABEL_MAX) next.label = `ชื่อเรียกต้องไม่เกิน ${LABEL_MAX} ตัวอักษร`;

    if (cleanUrl === '') cleanUrl = defaultUrls[platform] ?? '';
    if (cleanUrl === '') {
      next.url =
        platform === 'tiktok'
          ? 'กรุณาวาง Server URL จาก TikTok (ขึ้นต้นด้วย rtmp:// หรือ rtmps://)'
          : 'กรุณาใส่ที่อยู่เซิร์ฟเวอร์ (ขึ้นต้นด้วย rtmp:// หรือ rtmps://)';
    } else if (cleanUrl.length > URL_MAX) {
      next.url = `ที่อยู่เซิร์ฟเวอร์ยาวเกิน ${URL_MAX} ตัวอักษร`;
    } else if (!isRtmpUrl(cleanUrl)) {
      next.url = 'URL เซิร์ฟเวอร์ต้องขึ้นต้นด้วย rtmp:// หรือ rtmps:// และห้ามมีช่องว่าง';
    }

    if (cleanKey === '') {
      if (!isEdit) next.key = 'กรุณาวางคีย์สตรีม (stream key) ของปลายทาง';
    } else if (/\s/.test(cleanKey)) {
      next.key = 'คีย์สตรีมไม่ถูกต้อง (ห้ามมีช่องว่าง)';
    } else if (cleanKey.length > KEY_MAX) {
      next.key = `คีย์สตรีมยาวเกิน ${KEY_MAX} ตัวอักษร`;
    }

    setErrors(next);
    if (next.label || next.url || next.key) {
      resultHaptic('warning');
      return;
    }

    const input: RestreamDestinationInput = {
      platform,
      label: cleanLabel || DEFAULT_LABEL[platform],
      rtmp_url: cleanUrl,
    };
    // ตอนแก้: ไม่ส่งคีย์ = server ใช้คีย์เดิม
    if (cleanKey !== '') input.stream_key = cleanKey;

    busyRef.current = true;
    setBusy(true);
    const failure = await onSubmit(input);
    busyRef.current = false;
    if (!mountedRef.current) return;
    setBusy(false);
    if (!failure) return;

    resultHaptic('error');
    const mapped = mapFailure(failure);
    setErrors(mapped.fields);
    setFormError(mapped.formError);
  };

  const platformDefault = defaultUrls[platform] ?? '';
  const keyError = errors.key;

  return (
    <FormSheet
      visible={visible}
      title={isEdit ? 'แก้ไขปลายทาง' : 'เพิ่มปลายทาง'}
      description={
        isEdit && destination
          ? destination.label
          : 'วางที่อยู่เซิร์ฟเวอร์และคีย์สตรีมจากบัญชี Facebook / YouTube / TikTok ของร้าน'
      }
      icon="share-network"
      submitLabel={isEdit ? 'บันทึกการแก้ไข' : 'บันทึกปลายทาง'}
      onSubmit={submit}
      onClose={requestClose}
      busy={busy}
      cancelLabel="ยกเลิก"
    >
      {/* แพลตฟอร์ม */}
      <Text style={[typography.caption, styles.label, styles.gapLg, { color: colors.textMuted }]}>แพลตฟอร์ม</Text>
      <View style={styles.chipRow} accessibilityRole="radiogroup">
        {RESTREAM_PLATFORMS.map((p) => (
          <Chip
            key={p}
            label={PLATFORM_LABEL[p]}
            icon={RESTREAM_PLATFORM_LOOK[p].icon}
            selected={platform === p}
            disabled={busy}
            onPress={() => pickPlatform(p)}
            size="sm"
            accessibilityLabel={`แพลตฟอร์ม ${PLATFORM_LABEL[p]}`}
          />
        ))}
      </View>
      {!!errors.platform && <Text style={[typography.caption, styles.gapXs, { color: colors.danger }]}>{errors.platform}</Text>}

      {/* วิธีหาคีย์ของแพลตฟอร์มที่เลือก */}
      <View style={[styles.helpBox, { backgroundColor: colors.inset, borderColor: colors.border }]}>
        <Icon name="info" size={16} color={colors.textMuted} style={styles.helpIcon} />
        <Text style={[typography.caption, styles.flex, { color: colors.textMuted }]}>{PLATFORM_HELP[platform]}</Text>
      </View>

      <Field
        label="ชื่อเรียก"
        value={label}
        onChangeText={(v) => {
          setLabel(v);
          clearError('label');
        }}
        placeholder={`เช่น เพจร้าน (เว้นว่าง = ${DEFAULT_LABEL[platform]})`}
        maxLength={LABEL_MAX}
        editable={!busy}
        error={errors.label}
      />

      <Field
        label="ที่อยู่เซิร์ฟเวอร์ (RTMP URL)"
        required={!platformDefault}
        value={url}
        onChangeText={(v) => {
          setUrl(v);
          clearError('url');
        }}
        placeholder={platformDefault || 'rtmps://...'}
        keyboardType="url"
        autoCapitalize="none"
        autoCorrect={false}
        autoComplete="off"
        maxLength={URL_MAX}
        editable={!busy}
        error={errors.url}
        hint={
          platformDefault
            ? `ใช้ค่าเริ่มต้นของ ${PLATFORM_LABEL[platform]} ได้เลย (เว้นว่าง = ค่าเริ่มต้น)`
            : 'ต้องขึ้นต้นด้วย rtmp:// หรือ rtmps://'
        }
      />

      {/* คีย์สตรีม — ช่องกรอกแบบซ่อนค่า กดรูปตาเพื่อดู */}
      <View style={styles.field}>
        <Text style={[typography.caption, styles.label, { color: colors.textMuted }]}>
          {isEdit ? 'คีย์สตรีมใหม่ (Stream key)' : 'คีย์สตรีม (Stream key)'}
          {!isEdit ? <Text style={{ color: colors.danger }}> *</Text> : null}
        </Text>
        <View
          style={[
            styles.keyBox,
            {
              backgroundColor: colors.inset,
              borderColor: keyError ? colors.danger : keyFocused ? colors.gold : colors.border,
            },
          ]}
        >
          <TextInput
            value={streamKey}
            onChangeText={(v) => {
              setStreamKey(v);
              clearError('key');
            }}
            onFocus={() => setKeyFocused(true)}
            onBlur={() => setKeyFocused(false)}
            secureTextEntry={!revealed}
            // ปิดการเดาคำ/จำรหัสผ่าน — คีย์ต้องไม่ไปค้างในคีย์บอร์ดหรือที่เก็บรหัสผ่าน
            autoCapitalize="none"
            autoCorrect={false}
            spellCheck={false}
            autoComplete="off"
            textContentType="none"
            importantForAutofill="no"
            keyboardType={revealed && Platform.OS === 'android' ? 'visible-password' : 'default'}
            maxLength={KEY_MAX}
            editable={!busy}
            placeholder={isEdit ? 'เว้นว่าง = ใช้คีย์เดิม' : 'วางคีย์สตรีมที่นี่'}
            placeholderTextColor={colors.textFaint}
            accessibilityLabel={isEdit ? 'คีย์สตรีมใหม่' : 'คีย์สตรีม'}
            style={[typography.body, styles.keyInput, { color: colors.textStrong }]}
          />
          <Pressable
            onPress={() => setRevealed((r) => !r)}
            accessibilityRole="button"
            accessibilityLabel={revealed ? 'ซ่อนคีย์สตรีม' : 'ดูคีย์สตรีม'}
            hitSlop={4}
            style={({ pressed }) => [styles.eyeBtn, { opacity: pressed ? 0.6 : 1 }]}
          >
            <Icon name={revealed ? 'eye-slash' : 'eye'} size={20} color={colors.textMuted} />
          </Pressable>
        </View>
        {keyError ? (
          <View style={styles.messageRow}>
            <Icon name="warning-circle" size={14} color={colors.danger} weight="fill" style={styles.messageIcon} />
            <Text style={[typography.caption, styles.flex, { color: colors.danger }]}>{keyError}</Text>
          </View>
        ) : (
          <Text style={[typography.caption, styles.gapXs, { color: colors.textFaint }]}>
            {isEdit && destination
              ? `คีย์ปัจจุบัน ${destination.stream_key_masked} · เว้นว่าง = ใช้คีย์เดิม`
              : 'คัดลอกจากหน้าไลฟ์ของแพลตฟอร์มปลายทาง'}
          </Text>
        )}
      </View>

      <View style={styles.lockRow}>
        <Icon name="lock" size={14} color={colors.textFaint} />
        <Text style={[typography.caption, styles.flex, { color: colors.textFaint }]}>
          คีย์สตรีมถูกเข้ารหัสก่อนเก็บ และไม่แสดงซ้ำในแอป (เห็นแค่ 4 ตัวท้าย)
        </Text>
      </View>

      {!!formError && <ErrorNote text={formError} />}
    </FormSheet>
  );
};

const styles = StyleSheet.create({
  flex: {
    flex: 1,
  },
  gapXs: {
    marginTop: spacing.xs,
  },
  gapLg: {
    marginTop: spacing.lg,
  },
  label: {
    marginBottom: spacing.xs,
    fontWeight: '600',
  },
  chipRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
  },
  helpBox: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
    borderWidth: 1,
    borderRadius: radii.md,
    padding: spacing.md,
    marginTop: spacing.md,
  },
  helpIcon: {
    marginTop: 1,
  },
  field: {
    marginTop: spacing.md,
  },
  keyBox: {
    flexDirection: 'row',
    alignItems: 'center',
    minHeight: 48,
    borderRadius: 14,
    borderWidth: 1,
    paddingLeft: spacing.md,
    paddingRight: spacing.xxs,
  },
  keyInput: {
    flex: 1,
    paddingVertical: spacing.sm,
  },
  eyeBtn: {
    width: 44,
    height: 44,
    alignItems: 'center',
    justifyContent: 'center',
  },
  messageRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 5,
    marginTop: spacing.xs,
  },
  messageIcon: {
    marginTop: 1.5,
  },
  lockRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.xs,
    marginTop: spacing.md,
  },
});

export default RestreamDestinationSheet;
