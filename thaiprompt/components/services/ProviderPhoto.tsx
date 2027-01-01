/**
 * รูปของช่าง — ถ่าย/เลือกรูป (ตรวจขนาดไฟล์) + กล่องแสดงรูปพร้อมปุ่ม
 */

import React from 'react';
import { Alert, Linking, StyleSheet, View } from 'react-native';
import { Image } from 'expo-image';
import * as ImagePicker from 'expo-image-picker';
import { Text } from '@/components/ui/Text';
import { Button3D, Icon } from '@/components/ui';
import { useTheme, spacing, radii, typography } from '@/theme';
import type { PickedImage } from '@/services/api/providerApi';

/** ถ่าย/เลือกรูป (ตรวจขนาดไฟล์) — ยกเลิก/ไม่ได้สิทธิ์ = null */
export const pickPhoto = async (source: 'camera' | 'library', maxBytes: number, avatar = false): Promise<PickedImage | null> => {
  try {
    if (source === 'camera') {
      const perm = await ImagePicker.requestCameraPermissionsAsync();
      if (perm.status !== 'granted') {
        Alert.alert('เปิดสิทธิ์กล้องก่อนนะ', 'ไปที่การตั้งค่าเครื่อง แล้วอนุญาตให้ใช้กล้อง', [
          { text: 'ไว้ก่อน', style: 'cancel' },
          { text: 'เปิดการตั้งค่า', onPress: () => Linking.openSettings().catch(() => {}) },
        ]);
        return null;
      }
    }
    const options: ImagePicker.ImagePickerOptions = { mediaTypes: ['images'], quality: 0.6, allowsEditing: avatar || source === 'library', aspect: avatar ? [1, 1] : undefined };
    const result = source === 'camera' ? await ImagePicker.launchCameraAsync(options) : await ImagePicker.launchImageLibraryAsync(options);
    const asset = !result.canceled ? result.assets?.[0] : null;
    if (!asset?.uri) return null;
    if (typeof asset.fileSize === 'number' && asset.fileSize > maxBytes) {
      Alert.alert('รูปใหญ่เกินไป', `ขนาดรูปต้องไม่เกิน ${Math.round(maxBytes / 1024 / 1024)} MB ลองถ่ายใหม่นะ`);
      return null;
    }
    return { uri: asset.uri };
  } catch {
    Alert.alert(source === 'camera' ? 'เปิดกล้องไม่ได้' : 'เปิดคลังรูปไม่ได้', 'ลองใหม่อีกครั้งนะ');
    return null;
  }
};

/** กล่องรูป + ปุ่มถ่าย/เลือก */
export const PhotoBox: React.FC<{
  uri?: string | null;
  icon: 'identification-card' | 'user-circle';
  hint: string;
  actions: Array<{ label: string; icon: 'camera' | 'image'; onPress: () => unknown }>;
}> = ({ uri, icon, hint, actions }) => {
  const { colors } = useTheme();
  return (
    <View style={[styles.photoBox, { backgroundColor: colors.inset, borderColor: colors.border }]}>
      {uri ? (
        <Image source={{ uri }} style={styles.photo} contentFit="cover" />
      ) : (
        <View style={[styles.photo, styles.center, { backgroundColor: colors.navySoft }]}>
          <Icon name={icon} size={30} color={colors.navy} />
        </View>
      )}
      <View style={styles.flex}>
        <Text style={[typography.caption, { color: colors.textMuted }]}>{hint}</Text>
        <View style={[styles.row, styles.gapTop]}>
          {actions.map((a) => (
            <Button3D key={a.label} title={a.label} icon={a.icon} size="sm" variant="secondary" onPress={a.onPress} />
          ))}
        </View>
      </View>
    </View>
  );
};

const styles = StyleSheet.create({
  flex: { flex: 1 },
  center: { alignItems: 'center', justifyContent: 'center' },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm, flexWrap: 'wrap' },
  gapTop: { marginTop: spacing.sm },
  photoBox: { flexDirection: 'row', alignItems: 'center', gap: spacing.md, padding: spacing.md, borderRadius: radii.md, borderWidth: 1 },
  photo: { width: 84, height: 60, borderRadius: 12 },
});
