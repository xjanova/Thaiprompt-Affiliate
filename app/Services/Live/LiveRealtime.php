<?php

namespace App\Services\Live;

use App\Events\Live\LiveSessionEvent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * แจ้งหน้าดูว่าข้อมูลไลฟ์เปลี่ยน: ล้างแคชสถานะ (ให้ polling รอบถัดไปได้ของใหม่) + broadcast ถ้าเปิดไว้
 */
class LiveRealtime
{
    public static function stateCacheKey(int $sessionId): string
    {
        return 'live:state:'.$sessionId;
    }

    /**
     * @param  array<string, mixed>  $data  ห้ามมีข้อมูลลับ
     */
    public function push(int $sessionId, string $type, array $data = [], bool $invalidate = true): void
    {
        // คอมเมนต์ไม่อยู่ในแคชสถานะ จึงไม่ต้องล้าง (ล้างทุกคอมเมนต์ = แคชไม่มีประโยชน์ตอนคนดูเยอะ)
        if ($invalidate) {
            Cache::forget(self::stateCacheKey($sessionId));
        }

        if (in_array(config('broadcasting.default'), [null, 'null', 'log'], true)) {
            return;
        }

        try {
            event(new LiveSessionEvent($sessionId, $type, $data));
        } catch (\Throwable $e) {
            // broadcast ล้มต้องไม่ทำให้การเริ่มไลฟ์/คอมเมนต์ล้มตาม — หน้าดูยังได้ข้อมูลจาก polling
            Log::warning('Live broadcast failed', ['session_id' => $sessionId, 'type' => $type, 'error' => $e->getMessage()]);
        }
    }
}
