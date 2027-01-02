<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * 🐝 (2027-01-02) ทางเข้าชุมชน "รังไทยพร้อม" จากเว็บหลัก
 *
 * รังยังไม่เปิดสาธารณะ = ปุ่มขึ้นเฉพาะซูเปอร์แอดมิน · เปิดที่ /hq ของรังแล้ว ปุ่มขึ้นให้ทุกคนเอง (ไม่ต้องเปิดซ้ำที่นี่)
 * หน้าเว็บอ่านจากแคชอย่างเดียว ไม่รอเครือข่าย — คำสั่ง hive:status ถามสถานะทุก 5 นาที
 */
class HiveLink
{
    private const KEY = 'hive:open';

    public static function url(): string
    {
        return rtrim((string) config('services.hive.url'), '/');
    }

    /** ปลายทางของปุ่ม: ล็อกอินด้วยบัญชีไทยพร้อมให้เอง แล้วเข้าหน้าแรกของรัง */
    public static function enterUrl(): string
    {
        return self::url().'/login?next=/';
    }

    public static function isOpen(): bool
    {
        return Cache::get(self::KEY) === true;
    }

    public static function visibleTo(?User $user): bool
    {
        return self::url() !== '' && (self::isOpen() || ($user !== null && $user->isSuperAdmin()));
    }

    /** ถามสถานะล่าสุดจากรัง — ถามไม่ได้ให้คงค่าเดิมไว้ */
    public static function refresh(): bool
    {
        $response = Http::connectTimeout(5)->timeout(10)->acceptJson()->get(self::url().'/api/status');
        $open = $response->successful() ? $response->json('open') : null;
        if (! is_bool($open)) {
            return false;
        }
        Cache::forever(self::KEY, $open);

        return true;
    }
}
