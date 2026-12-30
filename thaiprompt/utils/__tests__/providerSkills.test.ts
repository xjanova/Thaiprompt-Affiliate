/**
 * ความถนัดของผู้รับงาน — อ่านจาก server เลือก/ยกเลิก และข้อมูลที่ส่งกลับ
 *
 * รัน: npx jest utils/__tests__/providerSkills.test.ts
 */

import { describe, expect, it } from '@jest/globals';
import {
  EMPTY_SKILLS,
  cleanYears,
  normalizeSkillForm,
  normalizeSkills,
  skillSummary,
  skillsBody,
  skillsFormEntries,
  toGender,
  toggleMatch,
  toggleTopic,
} from '../providerSkills';
import { stepNumber } from '../serviceTrades';

describe('providerSkills', () => {
  it('อ่านฟอร์มจาก server และรุ่นเก่าที่ไม่ส่งมา = null', () => {
    const form = normalizeSkillForm({
      topic: { label: 'งานที่ทำได้', options: [{ key: 'interpret', label: 'ล่ามพูด' }, { key: '', label: 'x' }] },
      match: [{ key: 'language', label: 'ใช้ภาษาอะไรได้', options: [{ key: 'en', label: 'อังกฤษ' }] }, { key: 'empty', options: [] }],
      asks_gender: true,
    });
    expect(form?.topic.options).toHaveLength(1);
    expect(form?.match.map((m) => m.key)).toEqual(['language']);
    expect(form?.asksGender).toBe(true);
    expect(normalizeSkillForm(undefined)).toBeNull();
    expect(normalizeSkillForm({ topic: { options: [] } })).toBeNull();
  });

  it('ความถนัดว่างที่ PHP ส่งมาเป็น [] ไม่พัง', () => {
    expect(normalizeSkills({ topics: [], match: [], years: null })).toEqual(EMPTY_SKILLS);
    expect(normalizeSkills({ topics: ['a'], match: { language: ['en'] }, years: 7 })).toEqual({ topics: ['a'], match: { language: ['en'] }, years: '7', does: '', not: '' });
    expect(toGender('other')).toBeNull();
    expect(toGender('female')).toBe('female');
  });

  it('เลือกแล้วกดซ้ำ = ยกเลิก และสรุปถูก', () => {
    let s = toggleTopic(EMPTY_SKILLS, 'interpret');
    s = toggleMatch(s, 'language', 'en');
    s = toggleMatch(s, 'language', 'zh');
    expect(skillSummary(s)).toBe('เลือกความถนัดไว้ 3 ข้อ');
    s = toggleMatch(toggleTopic(s, 'interpret'), 'language', 'en');
    expect(s).toEqual({ topics: [], match: { language: ['zh'] }, years: '', does: '', not: '' });
    expect(skillSummary(undefined)).toBe('รับทุกแบบ');
    expect(skillSummary({ ...EMPTY_SKILLS, years: '5' })).toBe('รับทุกแบบ · ประสบการณ์ 5 ปี');
    expect(cleanYears('99')).toBe('60');
    expect(cleanYears('0ก')).toBe('');
  });

  it('ส่งเฉพาะประเภทที่เลือกอยู่ และส่งปีกับขอบเขตงานเสมอเพื่อให้ล้างได้', () => {
    const body = skillsBody([3, 4], { 3: { topics: ['a'], match: { q: ['x', 'y'] }, years: '2', does: ' ล้างแอร์ผนัง ', not: '' }, 9: { ...EMPTY_SKILLS, topics: ['z'] } });
    expect(Object.keys(body)).toEqual(['3', '4']);
    expect(skillsFormEntries(body)).toEqual([
      ['skills[3][years]', '2'],
      ['skills[3][does]', 'ล้างแอร์ผนัง'],
      ['skills[3][not]', ''],
      ['skills[3][topics][]', 'a'],
      ['skills[3][match][q][]', 'x'],
      ['skills[3][match][q][]', 'y'],
      ['skills[4][years]', ''],
      // ประเภทที่ไม่ได้กรอกก็ต้องส่งค่าว่าง: server ถือว่าไม่ส่งสองช่องนี้มา = แอปรุ่นเก่า แล้วคงข้อความเดิมไว้
      ['skills[4][does]', ''],
      ['skills[4][not]', ''],
    ]);
  });

  it('ปุ่ม − + อยู่ในช่วงที่กำหนด', () => {
    expect(stepNumber('', 1, 1, 5)).toBe('1');
    expect(stepNumber('5', 1, 1, 5)).toBe('5');
    expect(stepNumber('1', -1, 1, 5)).toBe('1');
    expect(stepNumber('2', 1)).toBe('3');
  });
});
