/**
 * 📞 สายจากลูกค้า — คนที่โทรสอบถามร้านและสายที่ไม่ได้รับ (ร้านตลาดไทยพร้อม + ร้าน e-commerce ของบัญชีนี้)
 *
 * GET /order-chat/shop-calls/recent (50 สายล่าสุด · ไม่มีเบอร์โทร) · บล็อก = ลูกค้าคนนั้นโทรและสั่งของจากร้านไม่ได้
 */

import React, { useCallback, useRef, useState } from 'react';
import { ActivityIndicator, Alert, FlatList, RefreshControl, StyleSheet, View } from 'react-native';
import { useFocusEffect } from 'expo-router';
import { Text } from '@/components/ui/Text';
import { Button3D, Card3D, EmptyState, Icon, Pill, Screen, resultHaptic } from '@/components/ui';
import { formatThaiDateTime } from '@/components/shop';
import { TourTarget } from '@/components/eve/tour/EveTour';
import { blockShopCaller, getRecentShopCalls, type ShopCallLog } from '@/services/api/orderChatApi';
import { spacing, typography, useTheme } from '@/theme';

export default function MerchantCallsScreen() {
  const { colors } = useTheme();
  const [calls, setCalls] = useState<ShopCallLog[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [refreshing, setRefreshing] = useState(false);
  const [blocking, setBlocking] = useState<number | null>(null);
  const aliveRef = useRef(true);

  const load = useCallback(async () => {
    const res = await getRecentShopCalls();
    if (!aliveRef.current) return;
    setRefreshing(false);
    if (res.success) {
      setCalls(res.data.calls);
      setError(null);
    } else {
      setError(res.status === 404 ? 'ระบบโทรสอบถามร้านยังไม่เปิดใช้' : res.message);
    }
  }, []);

  useFocusEffect(
    useCallback(() => {
      aliveRef.current = true;
      load();
      return () => {
        aliveRef.current = false;
      };
    }, [load])
  );

  const block = (item: ShopCallLog) =>
    Alert.alert(`บล็อก ${item.caller_name}`, 'บล็อกแล้วลูกค้าคนนี้จะโทรหาและสั่งของจากร้านคุณไม่ได้', [
      { text: 'ไม่บล็อก', style: 'cancel' },
      {
        text: 'บล็อก',
        style: 'destructive',
        onPress: async () => {
          setBlocking(item.id);
          const res = await blockShopCaller(item.id);
          if (!aliveRef.current) return;
          setBlocking(null);
          resultHaptic(res.success ? 'success' : 'error');
          Alert.alert(res.success ? 'บล็อกแล้ว' : 'บล็อกไม่สำเร็จ', res.success ? 'ลูกค้าคนนี้โทรหาร้านคุณไม่ได้แล้ว' : res.message);
          if (res.success) load();
        },
      },
    ]);

  return (
    <Screen title="สายจากลูกค้า" subtitle="คนที่โทรสอบถามร้านของคุณ" scroll={false}>
      {calls === null && !error ? (
        <View style={styles.center}>
          <ActivityIndicator color={colors.navy} size="large" />
        </View>
      ) : (
        <FlatList
          data={calls ?? []}
          keyExtractor={(item) => String(item.id)}
          contentContainerStyle={styles.list}
          refreshControl={
            <RefreshControl
              refreshing={refreshing}
              onRefresh={() => {
                setRefreshing(true);
                load();
              }}
            />
          }
          ListHeaderComponent={
            <TourTarget id="shop.calls.head">
              <Text style={[typography.bodySm, { color: colors.textMuted }]}>
                ลูกค้าโทรได้ตอนร้านเปิด รับสายได้ในแอปนี้เมื่อเปิดการแจ้งเตือนไว้ หรือเปิดหน้าเว็บร้านค้างไว้ ไม่มีใครเห็นเบอร์ของกัน
              </Text>
            </TourTarget>
          }
          ListEmptyComponent={
            error ? (
              <View style={styles.center}>
                <EmptyState icon="phone" title="โหลดรายการสายไม่ได้" message={error} />
                <Button3D title="ลองใหม่" icon="arrows-clockwise" size="sm" variant="secondary" onPress={load} />
              </View>
            ) : (
              <EmptyState icon="phone" title="ยังไม่มีลูกค้าโทรเข้ามา" message="เมื่อมีลูกค้าโทรสอบถามร้าน รายการจะแสดงที่นี่" />
            )
          }
          renderItem={({ item }) => (
            <Card3D padding={spacing.md} radius={18} shadow="sm">
              <View style={styles.row}>
                <Icon name="phone" size={24} color={item.missed ? colors.danger : colors.success} weight="fill" />
                <View style={styles.flex}>
                  <Text style={[typography.bodyStrong, { color: colors.textStrong }]} numberOfLines={1}>{item.caller_name}</Text>
                  <Text style={[typography.bodySm, { color: item.missed ? colors.danger : colors.text }]}>{item.status_text}</Text>
                  <Text style={[typography.caption, { color: colors.textMuted }]} numberOfLines={1}>
                    {item.called_at ? `${formatThaiDateTime(item.called_at)} · ` : ''}{item.shop_name}
                  </Text>
                </View>
                {item.blocked ? (
                  <Pill label="บล็อกแล้ว" />
                ) : (
                  <Button3D
                    title="บล็อก"
                    size="sm"
                    variant="ghost"
                    loading={blocking === item.id}
                    onPress={() => block(item)}
                    accessibilityLabel={`บล็อก ${item.caller_name}`}
                  />
                )}
              </View>
            </Card3D>
          )}
        />
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  center: { flex: 1, alignItems: 'center', justifyContent: 'center', gap: spacing.md, padding: spacing.xl },
  list: { padding: spacing.screen, gap: spacing.md, flexGrow: 1 },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
});
