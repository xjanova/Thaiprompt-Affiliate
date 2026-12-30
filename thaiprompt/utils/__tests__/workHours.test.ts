import { applyToOpenDays, dayNote, defaultWorkHours, normalizeWorkHours, setDay, typeTime, workHoursBody, workHoursError } from '../workHours';

describe('workHours', () => {
  it('คนใหม่เริ่มที่รับทุกเวลา ไม่ถูกตัดงานเอง', () => {
    const h = defaultWorkHours();
    expect(h.mode).toBe('any');
    expect(workHoursError(h)).toBeNull();
    expect(workHoursBody(h)).toEqual({ mode: 'any', days: h.days, urgent_anytime: false });
  });

  it('server รุ่นเก่าไม่ส่งเวลาทำงาน = null', () => {
    expect(normalizeWorkHours(undefined)).toBeNull();
    expect(normalizeWorkHours({ days: [] })).toBeNull();
  });

  it('อ่านค่าจาก server ครบ 7 วัน วันที่ไม่ส่งมา = หยุด', () => {
    const h = normalizeWorkHours({ mode: 'set', days: [{ day: 5, on: true, start: '20:00', end: '04:00' }], urgent_anytime: true, on_shift: false, next_shift_text: 'วันนี้ 20:00 น.' });
    expect(h?.days).toHaveLength(7);
    expect(h?.days.filter((d) => d.on).map((d) => d.day)).toEqual([5]);
    expect(h?.urgent_anytime).toBe(true);
    expect(h?.next_shift_text).toBe('วันนี้ 20:00 น.');
  });

  it('ใส่เวลาเดียวกันเฉพาะวันที่เปิด', () => {
    const h = applyToOpenDays({ ...defaultWorkHours(), mode: 'set' }, '20:00', '06:00');
    expect(h.days[0]).toMatchObject({ start: '20:00', end: '06:00' });
    expect(h.days[6]).toMatchObject({ on: false, start: '08:00' });
    expect(dayNote(h.days[0])).toBe('เลิกวันถัดไป');
    expect(dayNote({ day: 1, on: true, start: '00:00', end: '00:00' })).toBe('ครบ 24 ชั่วโมง');
    expect(dayNote({ day: 1, on: true, start: '08:00', end: '18:00' })).toBeNull();
  });

  it('พิมพ์ตัวเลขแล้วขั้น : ให้เอง และบอกวันที่เวลาไม่ครบ', () => {
    expect(typeTime('0830')).toBe('08:30');
    expect(typeTime('08:3')).toBe('08:3');
    expect(typeTime('8')).toBe('8');
    const h = setDay({ ...defaultWorkHours(), mode: 'set' }, 2, { start: '8' });
    expect(workHoursError(h)).toContain('อังคาร');
    expect(workHoursError({ ...h, days: h.days.map((d) => ({ ...d, on: false })) })).toContain('อย่างน้อยหนึ่งวัน');
  });
});
