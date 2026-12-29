/**
 * ภาพไอคอนอาชีพ — ทุกอาชีพในไฟล์ resources/service-trades ต้องได้ภาพของตัวเอง ไม่ใช่กระดิ่งกลางหรือภาพของอาชีพอื่น
 */
import { existsSync, readFileSync, readdirSync } from 'fs';
import { join } from 'path';
import { SERVICE_ART, serviceArtKey, type ServiceArtKey } from '@/constants/serviceArt';

const ROOT = join(__dirname, '../../..');
const TRADES = join(ROOT, 'resources/service-trades');

/** slug ฝั่งเว็บที่ใช้ชื่อไฟล์ภาพคนละชื่อในแอป (ชุดแรก) */
const LEGACY: Record<string, ServiceArtKey> = {
  'massage-spa': 'massage', 'hair-salon': 'hair', 'air-conditioner': 'aircon', electrician: 'electric',
  plumber: 'plumbing', 'appliance-repair': 'appliance', 'house-cleaning': 'cleaning', 'car-wash': 'carwash',
  'parcel-delivery': 'parcel', 'ride-hailing': 'ride', tutoring: 'tutor', 'fitness-training': 'fitness',
  'pet-services': 'pet', 'nursing-care': 'nursing', photography: 'photo', gardening: 'garden', others: 'other',
};

const files = readdirSync(TRADES).filter((f) => f.endsWith('.php')).map((f) => readFileSync(join(TRADES, f), 'utf8'));

/** ชื่อหมวดชุดแรกอยู่ใน seeder ส่วนหมวดที่เพิ่มทีหลังตั้งชื่อไว้ในไฟล์อาชีพ */
const names: Record<string, string> = {};
for (const m of readFileSync(join(ROOT, 'database/seeders/ServiceCategorySeeder.php'), 'utf8').matchAll(
  /'name' => '([^']+)',\s*'slug' => '([a-z-]+)'/g,
)) {
  names[m[2]] = m[1];
}
const slugs: string[] = [];
for (const src of files) {
  for (const block of src.split(/^(?= {4}'[a-z-]+' => \[)/m).slice(1)) {
    const slug = /'([a-z-]+)'/.exec(block)![1];
    slugs.push(slug);
    const own = /'category' => \['name' => '([^']+)'/.exec(block);
    if (own) names[slug] = own[1];
  }
}
const trades = slugs.map((slug) => [slug, names[slug]] as const);

describe('serviceArt', () => {
  it('อ่านรายการอาชีพได้ครบ', () => {
    expect(trades.length).toBeGreaterThanOrEqual(46);
    expect(trades.filter(([, name]) => !name)).toEqual([]);
  });

  it.each(trades)('%s (%s) ได้ภาพของตัวเอง', (slug, name) => {
    const key = serviceArtKey(name);
    expect(key).toBe(LEGACY[slug] ?? slug);
    expect(SERVICE_ART[key]).toBeDefined();
    expect(existsSync(join(ROOT, 'thaiprompt/assets/images/services', `${key}.webp`))).toBe(true);
    // เว็บมีไฟล์ครบทั้งขนาดปกติและขนาดเล็ก
    expect(existsSync(join(ROOT, 'public/images/nova/trades', `${slug}.webp`))).toBe(true);
    expect(existsSync(join(ROOT, 'public/images/nova/trades', `${slug}-sm.webp`))).toBe(true);
  });

  it('ชื่อที่แอดมินตั้งเองยังจับได้ และชื่อว่างใช้กระดิ่ง', () => {
    expect(serviceArtKey('ซ่อมแอร์')).toBe('aircon');
    expect(serviceArtKey('ล้างรถถึงบ้าน')).toBe('carwash');
    expect(serviceArtKey('ซ่อมรถ')).toBe('car-mechanic');
    expect(serviceArtKey('ช่างทั่วไป')).toBe('handyman');
    expect(serviceArtKey('')).toBe('other');
  });
});
