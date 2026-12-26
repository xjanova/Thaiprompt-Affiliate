/**
 * BlockButton — ปุ่มบล็อก/ปลดบล็อกอีกฝ่าย (ผู้ซื้อ · ร้าน · ไรเดอร์)
 *
 * - บล็อกต้องกดยืนยันก่อน · ปลดบล็อกทำทันที
 * - กดซ้ำระหว่างส่งไม่ได้ · ผลลัพธ์แจ้งกลับผ่าน onChange (ให้หน้าจออัปเดตสถานะเอง)
 * - unmount ระหว่างรอ = ไม่ setState
 */

import React, { useEffect, useRef, useState } from 'react';
import { Alert } from 'react-native';
import { Button3D } from '@/components/ui';
import {
  blockParty,
  unblockParty,
  ROLE_LABELS,
  type ModerationSource,
  type PartyRole,
} from '@/services/api/moderationApi';

export interface BlockButtonProps {
  targetUserId: number;
  targetRole: PartyRole;
  targetName: string;
  blocked: boolean;
  /** บทบาทของฉัน (ไม่ส่ง = server หาจากธุรกรรม) */
  actorRole?: PartyRole;
  sourceType?: ModerationSource;
  sourceId?: number;
  onChange?: (blocked: boolean) => void;
  size?: 'sm' | 'md';
}

export const BlockButton: React.FC<BlockButtonProps> = ({
  targetUserId,
  targetRole,
  targetName,
  blocked,
  actorRole,
  sourceType,
  sourceId,
  onChange,
  size = 'sm',
}) => {
  const [busy, setBusy] = useState(false);
  const mounted = useRef(true);
  useEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
    };
  }, []);

  const run = async () => {
    if (busy) return;
    setBusy(true);
    const result = blocked
      ? await unblockParty({ actor_role: actorRole, target_user_id: targetUserId, target_role: targetRole })
      : await blockParty({
          actor_role: actorRole,
          target_user_id: targetUserId,
          target_role: targetRole,
          source_type: sourceType,
          source_id: sourceId,
        });
    if (!mounted.current) return;
    setBusy(false);
    if (!result.success) {
      Alert.alert('ทำรายการไม่สำเร็จ', result.message);
      return;
    }
    onChange?.(!blocked);
  };

  const onPress = () => {
    if (blocked) {
      void run();
      return;
    }
    Alert.alert(
      `บล็อก${ROLE_LABELS[targetRole]}?`,
      `"${targetName}" จะไม่ถูกจับคู่กับคุณอีก ปลดบล็อกได้ภายหลังที่เมนู "รายชื่อที่บล็อก"`,
      [
        { text: 'ยกเลิก', style: 'cancel' },
        { text: 'บล็อก', style: 'destructive', onPress: () => void run() },
      ]
    );
  };

  return (
    <Button3D
      title={blocked ? 'ปลดบล็อก' : 'บล็อก'}
      variant={blocked ? 'secondary' : 'ghost'}
      size={size}
      loading={busy}
      disabled={busy}
      onPress={onPress}
    />
  );
};

export default BlockButton;
