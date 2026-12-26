<?php

namespace App\Services\Fortune;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;

/**
 * 🛟 (2026-11-15) ที่เก็บชั่วคราวที่ deploy ล้างไม่ได้ — ของลูกค้าที่ "กำลังรอคำตอบ"
 *
 * ต้นเหตุ: deploy.sh รัน `php artisan cache:clear` 2 รอบ (STEP 8 + STEP 14)
 *   ซึ่ง `RedisStore::flush()` = `flushdb()` ล้าง redis DB ของ cache ทั้งก้อน (ไม่ใช่ลบตาม prefix)
 *   ⇒ ข้อความลูกค้าที่พักรอรวม (MessageBuffer) / reply token ที่ฝากไว้ / คำถามที่รอตอบซ้ำ หายหมด
 *   แล้ว job ที่ตื่นมาเจอ buffer ว่าง → ข้ามเงียบ ๆ = ลูกค้าพิมพ์แล้วไม่มีใครตอบ
 *
 * เคสจริง:
 *   - 2026-08-21 FTU-260821-K9664 — ลูกค้าจ่าย 39฿ ถาม 3 ข้อระหว่าง deploy ไม่ได้คำตอบเลย
 *   - 2026-11-15 ลูกค้า LINE พิมพ์ 20:55:38 · deploy ล้างแคช ~20:55:46 · job 20:56:16 เจอ buffer ว่าง
 *
 * วิธีแก้: ของกลุ่มนี้ย้ายไป store `durable` (redis connection `default` = DB เดียวกับคิว/เซสชัน)
 *   `cache:clear` ล้างเฉพาะ store หลัก จึงไม่แตะ · job ในคิวก็อยู่ DB เดียวกัน = รอดไปด้วยกัน
 *
 * ⚠️ ใช้กับของที่ "หายแล้วลูกค้าเสียหาย" เท่านั้น — ค่าตั้ง/ผลคำนวณที่อยากให้ deploy ล้าง ต้องอยู่ cache ปกติ
 *
 * @example
 * DurableCache::store()->put('msgbuf:chat:U123', $messages, 300);
 */
class DurableCache
{
    /** ชื่อ store ใน config/cache.php */
    public const STORE = 'durable';

    /**
     * คืน store ที่ deploy ไม่ล้าง
     *
     * - cache หลักเป็น redis (prod) → store `durable`
     * - อย่างอื่น (array ในเทสต์ / file บนเครื่อง dev) → store หลักตามเดิม พฤติกรรมไม่เปลี่ยน
     */
    public static function store(): Repository
    {
        if (config('cache.default') === 'redis' && is_array(config('cache.stores.'.self::STORE))) {
            return Cache::store(self::STORE);
        }

        return Cache::store();
    }
}
