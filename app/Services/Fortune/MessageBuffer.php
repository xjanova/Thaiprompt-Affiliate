<?php

namespace App\Services\Fortune;

use Illuminate\Contracts\Cache\Repository;

/**
 * 📦 (2026-05-20 Phase 4) Message Buffer — รวมข้อความที่ลูกค้าพิมพ์ติด ๆ กัน
 *
 * User spec 2026-05-20: "ลูกค้าอาจพิมพ์ยังไม่ครบ ให้ใช้ช่วงเวลาดีเลย์นี้คอยดูว่า
 *   เขาพิมพ์อะไรมา แล้วค่อยนำมารวมแล้วคุยต่อ ให้มีผลทั้งหมด"
 *
 * Pattern: Debounce
 *   - ลูกค้าพิมพ์ "ขอบคุณ"          (t=0)   → append + dispatch job delay N sec
 *   - ลูกค้าพิมพ์ "อยากถามต่อ"     (t=2s)  → append + dispatch job delay N sec
 *   - ลูกค้าพิมพ์ "เรื่องคนรัก"     (t=5s)  → append + dispatch job delay N sec
 *   - (silence)                     (t=8s)  → job แรก fire — เห็นว่า last_at < N → skip
 *   - (silence)                     (t=10s) → job ที่สอง fire — เห็นว่า last_at ≥ N → flush + AI
 *
 * Storage: DurableCache (prod = redis DB ของคิว ที่ deploy ไม่ล้าง · dev/เทสต์ = cache หลัก) per scope+userId
 *   🛟 (2026-11-15) เดิมอยู่ Laravel Cache หลัก → `cache:clear` ตอน deploy ล้างทิ้ง → ลูกค้าพิมพ์แล้วไม่มีใครตอบ
 * TTL: 5 นาที — กัน buffer ค้างถ้า job หาย
 *
 * Scope strings:
 *   • 'celtic_q'       — Celtic Q2+ chat (Phase 4a)
 *   • 'deep_qa'        — Deep 39 Q&A    (Phase 4b — future)
 *   • 'chat'           — Chat ปกติ       (Phase 4c — future)
 */
class MessageBuffer
{
    protected const KEY_PREFIX = 'msgbuf';

    protected const TTL_SECONDS = 300; // 5 นาที

    /** อายุป้าย "เพิ่ง flush/ล้างไปแล้ว" — ยาวกว่าหน้าต่าง debounce ทุกแบบ ให้ job ตัวท้าย ๆ ยังเห็น */
    protected const FLUSHED_MARK_TTL_SECONDS = 180;

    /** ที่เก็บที่ deploy ไม่ล้าง (ดู DurableCache) */
    protected function store(): Repository
    {
        return DurableCache::store();
    }

    /**
     * Append message → return buffer stats
     *
     * @return array{count: int, first_at: float, last_at: float}
     */
    public function append(string $scope, string $userId, string $text): array
    {
        $key = $this->key($scope, $userId);
        $now = microtime(true);

        $buf = $this->store()->get($key, []);
        $buf[] = [
            'text' => $text,
            'at' => $now,
        ];

        $this->store()->put($key, $buf, self::TTL_SECONDS);
        // ข้อความชุดใหม่เข้ามา → ป้าย "เพิ่ง flush" ของชุดก่อนไม่เกี่ยวแล้ว
        $this->store()->forget($this->flushedKey($scope, $userId));

        return [
            'count' => count($buf),
            'first_at' => $buf[0]['at'],
            'last_at' => $now,
        ];
    }

    /**
     * Peek buffer (no flush)
     *
     * @return array รายการ messages [{text, at}, ...]
     */
    public function peek(string $scope, string $userId): array
    {
        return $this->store()->get($this->key($scope, $userId), []);
    }

    /**
     * Flush buffer → return combined messages + clear cache
     *
     * 🔒 (2026-06-22) Atomic flush — กัน double-flush race
     *   เดิม `Cache::get` + `Cache::forget` แยกกัน = ไม่ atomic. ถ้า 2 job (ProcessBufferedChatMessageJob)
     *   ของ user เดียวกัน fire พร้อมกันใน sub-second เดียว → ทั้งคู่ผ่าน isReadyToFlush + ทั้งคู่ get
     *   buffer ก้อนเดียวกัน "ก่อน" ตัวใด forget → flush ซ้ำ → ตอบ AI 2 ครั้ง (เปลือง token + ส่งซ้ำหาลูกค้า).
     *   Fix: ครอบ get+forget ด้วย `Cache::lock` (prod cache=redis → SET NX atomic). job ที่ "ไม่ได้ lock"
     *   (มีตัวอื่นกำลัง flush) → `$lock->get(Closure)` คืน false → คืน empty → caller เห็น combined ว่าง → skip.
     *   หมายเหตุ: lock แก้เฉพาะ "ตอบซ้ำ" — กรณี flush สำเร็จแต่ส่ง AI ล้มทีหลัง (tries=1) ข้อความยังหายได้
     *   = ปัญหาคนละจุด (flush-before-confirm) ยังเปิดอยู่.
     *
     * @return array{messages: array, count: int, combined: string, first_at: ?float, last_at: ?float}
     */
    public function flush(string $scope, string $userId): array
    {
        $key = $this->key($scope, $userId);

        // 🔒 ครอบ get+forget ด้วย lock — ให้มี job เดียวที่ดึง buffer ก้อนนี้ออกไปได้
        //    non-blocking: ไม่ได้ lock = false → ไม่รอ, ถือว่า job อื่นจัดการแล้ว
        $lock = $this->store()->lock(self::KEY_PREFIX.'-flush:'.$scope.':'.$userId, 10);

        $buf = $lock->get(function () use ($key, $scope, $userId) {
            $b = $this->store()->get($key, []);
            $this->store()->forget($key);
            if (! empty($b)) {
                $this->markFlushed($scope, $userId);
            }

            return $b;
        });

        // $buf === false → ไม่ได้ lock (job อื่นกำลัง flush) | empty($buf) → buffer ว่างจริง
        if ($buf === false || empty($buf)) {
            return [
                'messages' => [],
                'count' => 0,
                'combined' => '',
                'first_at' => null,
                'last_at' => null,
            ];
        }

        $texts = array_map(fn ($m) => $m['text'] ?? '', $buf);
        // รวมด้วย newline — ให้ AI เห็นเป็น message แยกบรรทัด
        $combined = implode("\n", array_filter($texts, fn ($t) => trim($t) !== ''));

        return [
            'messages' => $buf,
            'count' => count($buf),
            'combined' => $combined,
            'first_at' => $buf[0]['at'],
            'last_at' => end($buf)['at'],
        ];
    }

    /**
     * Manual clear (admin override / error recovery)
     */
    public function clear(string $scope, string $userId): void
    {
        $this->store()->forget($this->key($scope, $userId));
        // ตั้งใจล้าง (เช่นแอดมินคุยเองแล้ว) — ไม่ใช่ข้อความหาย
        $this->markFlushed($scope, $userId);
    }

    /**
     * 🔎 (2026-11-15) buffer ว่างเพราะ "มีคนหยิบ/ล้างไปแล้ว" ใช่ไหม
     *
     * job ที่ตื่นมาเจอ buffer ว่างมี 2 กรณีที่หน้าตาเหมือนกัน:
     *   • job ตัวก่อนหน้า flush ไปตอบแล้ว / แอดมินล้าง → ปกติ (คืน true)
     *   • buffer หายไปเอง (ที่เก็บถูกล้าง, TTL หมดก่อน job ตื่น) → ลูกค้าไม่ได้คำตอบ (คืน false)
     * เดิมทั้งสองกรณี log ว่า "buffer ยังใหม่ → skip" จึงไล่หาข้อความที่หายไม่เจอ
     */
    public function wasRecentlyFlushed(string $scope, string $userId): bool
    {
        return (bool) $this->store()->get($this->flushedKey($scope, $userId), false);
    }

    protected function markFlushed(string $scope, string $userId): void
    {
        $this->store()->put($this->flushedKey($scope, $userId), true, self::FLUSHED_MARK_TTL_SECONDS);
    }

    protected function flushedKey(string $scope, string $userId): string
    {
        return self::KEY_PREFIX.'-flushed:'.$scope.':'.$userId;
    }

    /**
     * เช็คว่า buffer "พร้อม flush" หรือยัง — ใช้ใน Job เพื่อตัดสินใจ
     *
     * @param  int  $windowSeconds  ระยะเวลา debounce
     * @param  bool  $fromFirstMessage  โหมดการนับเวลา:
     *                                  • true  = นับจาก "ข้อความแรก" (fixed window / เพดาน) —
     *                                  เก็บได้สูงสุด windowSeconds นับจากข้อความแรกแล้ว
     *                                  ตอบเสมอ. การพิมพ์ใหม่ "ไม่ reset" นาฬิกา → กันไม่ให้
     *                                  รวมเลยเกินค่าที่ตั้ง (owner spec 2026-06-22 "เก็บแค่ N วิ")
     *                                  • false = นับจาก "ข้อความล่าสุด" (silence-based debounce, legacy)
     * @return bool true ถ้าพร้อม flush
     */
    public function isReadyToFlush(string $scope, string $userId, int $windowSeconds, bool $fromFirstMessage = false): bool
    {
        $buf = $this->peek($scope, $userId);
        if (empty($buf)) {
            return false;
        }

        $now = microtime(true);

        // ✅ (2026-06-22) Fixed-window mode — วัดจาก "ข้อความแรก"
        //   เดิม (silence-based) วัดจากข้อความล่าสุด → ลูกค้าพิมพ์เรื่อย ๆ ห่าง < window
        //   = นาฬิกา reset ทุกครั้ง → รอรวมนานเกิน window จริง (เคส 60s บานเป็น 2-3 นาที)
        //   ใหม่: เก็บครบ window จากข้อความแรกแล้วตอบทีเดียว — เพดานตายตัว ไม่ reset
        if ($fromFirstMessage) {
            $firstAt = $buf[0]['at'] ?? $now;

            return ($now - $firstAt) >= $windowSeconds;
        }

        $lastAt = end($buf)['at'] ?? 0;

        return ($now - $lastAt) >= $windowSeconds;
    }

    /**
     * ⏳ (2026-09-02 FTU-260902-V9628) พร้อมตอบหรือยัง — แบบ "รอจนเล่าจบ" + เพดานแข็ง
     *
     * ต่างจาก isReadyToFlush() ตรงที่รับ **เพดานรวม** มาด้วย จึงใช้หน้าต่างยาวได้อย่างปลอดภัย:
     *   • เงียบครบ $windowSeconds นับจากข้อความล่าสุด → ตอบ (trailing debounce เหมือนเดิม)
     *   • หรือ ครบ $maxSeconds นับจากข้อความแรกในชุด → ตอบทันทีแม้ยังพิมพ์อยู่
     *
     * เพดานคือตัวที่ทำให้ขยายหน้าต่างเป็น 50 วิได้โดยไม่เสี่ยง "รอไม่รู้จบ" —
     * ลูกค้าที่พิมพ์ทุก 40 วินาทีติดกันจะได้คำตอบภายใน $maxSeconds เสมอ
     *
     * @param  int  $windowSeconds  เงียบกี่วินาทีถึงถือว่าพิมพ์จบ
     * @param  int  $maxSeconds  เพดานรวมนับจากข้อความแรก (<=0 = ไม่มีเพดาน)
     */
    public function isSettled(string $scope, string $userId, int $windowSeconds, int $maxSeconds = 0): bool
    {
        $buf = $this->peek($scope, $userId);
        if (empty($buf)) {
            return false;
        }

        $now = microtime(true);

        // เพดานแข็งก่อน — พิมพ์ไม่หยุดจริงๆ ก็ต้องได้คำตอบ
        if ($maxSeconds > 0) {
            $firstAt = $buf[0]['at'] ?? $now;
            if (($now - $firstAt) >= $maxSeconds) {
                return true;
            }
        }

        $lastAt = end($buf)['at'] ?? 0;

        return ($now - $lastAt) >= $windowSeconds;
    }

    protected function key(string $scope, string $userId): string
    {
        return self::KEY_PREFIX.':'.$scope.':'.$userId;
    }
}
