/**
 * เลือกประเภทงานที่รับ + ความถนัดของแต่ละประเภท (ใช้ทั้งใบสมัครและโปรไฟล์ช่าง)
 *
 * ตัวเลือกความถนัดเป็นชุดเดียวกับที่ลูกค้าตอบ (server ส่งมาใน registration-options) · ไม่เลือก = รับทุกแบบ
 */

import React, { useMemo, useState } from 'react';
import { Pressable, StyleSheet, View } from 'react-native';
import { Text } from '@/components/ui/Text';
import { Card3D, Chip, Icon, selectionHaptic } from '@/components/ui';
import { CategoryBadge, FormField, categoryIconName } from './ServiceKit';
import { useTheme, spacing, radii, typography } from '@/theme';
import type { ProviderCategoryOption } from '@/services/api/providerApi';
import { groupCategories } from '@/utils/serviceTrades';
import {
  EMPTY_SKILLS,
  GENDER_CHOICES,
  MAX_SCOPE,
  MAX_TRADES,
  cleanYears,
  skillSummary,
  toggleMatch,
  toggleTopic,
  type Gender,
  type SkillMap,
  type TradeSkills,
} from '@/utils/providerSkills';

interface Props {
  categories: ProviderCategoryOption[];
  picked: number[];
  onToggle: (id: number) => void;
  skills: SkillMap;
  onSkills: (id: number, next: TradeSkills) => void;
  error?: string | null;
}

export const SkillPicker: React.FC<Props> = ({ categories, picked, onToggle, skills, onSkills, error }) => {
  const { colors } = useTheme();
  const [q, setQ] = useState('');
  const [open, setOpen] = useState<number | null>(null);

  const groups = useMemo(() => {
    const word = q.trim().toLowerCase();
    const hits = word ? categories.filter((c) => `${c.name} ${c.keywords ?? ''}`.toLowerCase().includes(word)) : categories;
    return groupCategories(hits);
  }, [categories, q]);

  const full = picked.length >= MAX_TRADES;
  const chosen = picked.map((id) => categories.find((c) => c.id === id)).filter((c): c is ProviderCategoryOption => !!c?.skill_form);

  return (
    <View>
      <Text style={[typography.caption, { color: colors.textMuted }]}>{`เลือกได้ไม่เกิน ${MAX_TRADES} ประเภท · เลือกแล้ว ${picked.length}`}</Text>
      <FormField label="ค้นหางาน" value={q} onChangeText={setQ} placeholder="เช่น ล้างแอร์ สอนคณิต ขับรถ" autoCapitalize="none" maxLength={60} />
      {groups.length === 0 && <Text style={[typography.caption, styles.gapTop, { color: colors.textMuted }]}>ไม่พบงานที่ตรงกับคำค้น ลองคำอื่นนะ</Text>}
      {groups.map((g) => (
        <View key={g.title} style={styles.group}>
          {!!g.title && <Text style={[typography.overline, { color: colors.textMuted }]}>{g.title}</Text>}
          <View style={[styles.chips, styles.gapTop]}>
            {g.items.map((c) => {
              const on = picked.includes(c.id);
              return <Chip key={c.id} label={c.name} icon={categoryIconName(c.name, c.icon)} tone="gold" selected={on} disabled={full && !on} onPress={() => onToggle(c.id)} />;
            })}
          </View>
        </View>
      ))}
      {!!error && <Text style={[typography.caption, styles.gapTop, { color: colors.danger }]}>{error}</Text>}

      {chosen.length > 0 && (
        <View style={styles.group}>
          <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>บอกความถนัด</Text>
          <Text style={[typography.caption, { color: colors.textMuted }]}>เลือกเฉพาะที่ทำได้ งานที่ไม่ตรงจะไม่ส่งมา ถ้าไม่เลือกเลย ระบบถือว่ารับทุกแบบ</Text>
          {chosen.map((c) => {
            const form = c.skill_form!;
            const mine = skills[c.id] ?? EMPTY_SKILLS;
            const isOpen = open === c.id || (open === null && chosen.length === 1);
            return (
              <Card3D key={c.id} variant="inset" padding={0} radius={radii.lg} style={styles.gapTop}>
                <Pressable
                  onPress={() => {
                    selectionHaptic();
                    setOpen(isOpen ? 0 : c.id);
                  }}
                  accessibilityRole="button"
                  accessibilityState={{ expanded: isOpen }}
                  accessibilityLabel={`ความถนัดงาน ${c.name}`}
                  style={styles.head}
                >
                  <CategoryBadge name={c.name} size={40} />
                  <View style={styles.flex}>
                    <Text style={[typography.bodyStrong, { color: colors.textStrong }]}>{c.name}</Text>
                    <Text style={[typography.caption, { color: colors.textMuted }]}>{skillSummary(mine)}</Text>
                  </View>
                  <Icon name={isOpen ? 'caret-up' : 'caret-down'} size={18} color={colors.textMuted} />
                </Pressable>
                {isOpen && (
                  <View style={styles.body}>
                    <Text style={[typography.bodySm, { color: colors.textStrong }]}>{form.topic.label}</Text>
                    <View style={[styles.chips, styles.gapTop]}>
                      {form.topic.options.map((o) => (
                        <Chip key={o.key} size="sm" label={o.label} selected={mine.topics.includes(o.key)} onPress={() => onSkills(c.id, toggleTopic(mine, o.key))} />
                      ))}
                    </View>
                    {form.match.map((m) => (
                      <View key={m.key} style={styles.group}>
                        <Text style={[typography.bodySm, { color: colors.textStrong }]}>{m.label}</Text>
                        <View style={[styles.chips, styles.gapTop]}>
                          {m.options.map((o) => (
                            <Chip key={o.key} size="sm" label={o.label} selected={(mine.match[m.key] ?? []).includes(o.key)} onPress={() => onSkills(c.id, toggleMatch(mine, m.key, o.key))} />
                          ))}
                        </View>
                      </View>
                    ))}
                    <FormField label="ประสบการณ์ (ปี)" value={mine.years} onChangeText={(t) => onSkills(c.id, { ...mine, years: cleanYears(t) })} keyboardType="number-pad" placeholder="0" hint="ลูกค้าเห็นก่อนเรียก" maxLength={2} />
                    <FormField label="ขอบเขตงานที่ทำได้" value={mine.does} onChangeText={(t) => onSkills(c.id, { ...mine, does: t })} multiline maxLength={MAX_SCOPE} placeholder="เช่น ล้างแอร์ผนังทุกยี่ห้อ ขึ้นที่สูงได้ไม่เกินสองชั้น" hint="ลูกค้าเห็นก่อนเรียก ไม่ต้องใส่เบอร์หรือไลน์" />
                    <FormField label="งานที่ไม่รับ (ไม่บังคับ)" value={mine.not} onChangeText={(t) => onSkills(c.id, { ...mine, not: t })} multiline maxLength={MAX_SCOPE} placeholder="เช่น ไม่รับแอร์ฝังฝ้า ไม่รับย้ายเครื่อง" />
                  </View>
                )}
              </Card3D>
            );
          })}
        </View>
      )}
    </View>
  );
};

/** เพศ — ใช้เมื่อลูกค้าขอผู้ให้บริการหญิงหรือชาย */
export const GenderPicker: React.FC<{ value: Gender | null; onChange: (g: Gender | null) => void }> = ({ value, onChange }) => {
  const { colors } = useTheme();
  return (
    <View style={styles.group}>
      <Text style={[typography.bodySm, { color: colors.textStrong }]}>เพศ</Text>
      <View style={[styles.chips, styles.gapTop]}>
        {GENDER_CHOICES.map((g) => (
          <Chip key={g.label} label={g.label} selected={value === g.key} onPress={() => onChange(g.key)} />
        ))}
      </View>
      <Text style={[typography.caption, styles.gapTop, { color: colors.textMuted }]}>ใช้เมื่อลูกค้าขอผู้ให้บริการหญิงหรือชาย เช่น งานนวด ดูแลผู้ป่วย พี่เลี้ยงเด็ก</Text>
    </View>
  );
};

const styles = StyleSheet.create({
  flex: { flex: 1 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm },
  gapTop: { marginTop: spacing.sm },
  group: { marginTop: spacing.lg },
  head: { flexDirection: 'row', alignItems: 'center', gap: spacing.md, padding: spacing.md, minHeight: 56 },
  body: { paddingHorizontal: spacing.md, paddingBottom: spacing.lg },
});
