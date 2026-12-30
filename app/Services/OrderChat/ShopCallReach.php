<?php

namespace App\Services\OrderChat;

use App\Models\FreshMarketSeller;
use App\Models\MobileDevice;
use App\Models\VendorStore;
use App\Support\NongPromptVoice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * 📡 ร้านรับสายสอบถามได้จริงไหมตอนนี้ (เจ้าของ 2026-12-30: "ร้านจะต้องมีแอพก่อนเพื่อรับสาย หรือรับที่หน้าเว็บก็ได้")
 *
 *   - แอป : เครื่องที่ล็อกอินอยู่ มี push token แอปรุ่น ≥ order_chat.shop_calls.min_app_version และเพิ่งเปิดแอปไม่นาน
 *   - เว็บ : หน้าร้านเปิดค้างอยู่ (หน้าเว็บถามสายเข้าทุก listen_ms → จดเวลาไว้ในแคช web_seconds)
 */
class ShopCallReach
{
    /**
     * ช่องแจ้งเตือน + เสียงกริ่งของสายเข้าในแอป (มีตั้งแต่ min_app_version)
     * ต้องตรงกับ CALL_CHANNEL_ID / CALL_SOUND ใน thaiprompt/constants/callAlert.ts (มี test ตรวจ)
     */
    public const RINGTONE = ['key' => 'incoming_call', 'channel' => 'incoming_call', 'sound' => 'incoming_call.wav'];

    /**
     * ช่องเงียบของสายที่ไม่ต้องรับแล้ว (รับที่เครื่องอื่น/ปฏิเสธ) — แทนที่แจ้งเตือนที่กำลังดังด้วยป้ายเดียวกัน
     * ต้องตรงกับ CALL_DONE_CHANNEL_ID ใน thaiprompt/constants/callAlert.ts
     */
    public const SILENT = ['key' => 'incoming_call', 'channel' => 'call_done', 'sound' => 'default'];

    /** ป้ายแจ้งเตือนของสาย — ป้ายเดิม = Android แทนที่รายการเดิมในถาด */
    public static function pushTag(int $callId): string
    {
        return "shop-call-{$callId}";
    }

    public function canReceive(int $ownerId): bool
    {
        return $ownerId > 0 && ($this->webOpen($ownerId) || self::callDevices($ownerId)->isNotEmpty());
    }

    /**
     * หน้าเว็บร้านแจ้งว่ายังเปิดอยู่และรับสายได้
     */
    public function markWebOpen(int $ownerId): void
    {
        try {
            Cache::put(self::webKey($ownerId), 1, (int) config('order_chat.shop_calls.web_seconds', 40));
        } catch (\Throwable) {
            // แคชล่ม = ถือว่าไม่ได้เปิดหน้าเว็บ
        }
    }

    public function webOpen(int $ownerId): bool
    {
        try {
            return Cache::has(self::webKey($ownerId));
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * เครื่องของผู้ใช้ที่เปิดจอรับสายสอบถามได้
     *
     * @return Collection<int, MobileDevice>
     */
    public static function callDevices(int $userId): Collection
    {
        $minimum = (string) config('order_chat.shop_calls.min_app_version', '3.412.0');

        return MobileDevice::query()
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->whereNotNull('push_token')
            ->where('last_active_at', '>=', now()->subDays((int) config('order_chat.shop_calls.app_active_days', 14)))
            ->get(['id', 'push_token', 'app_version'])
            ->filter(fn (MobileDevice $device) => $device->push_token !== '' && NongPromptVoice::versionAtLeast($device->app_version, $minimum))
            ->values();
    }

    /**
     * ผู้ใช้คนนี้เป็นเจ้าของร้านที่ลูกค้าโทรสอบถามได้ไหม (หน้าเว็บร้านของคนอื่น เช่น พนักงาน ไม่ต้องถามสายเข้า)
     */
    public function ownsShop(int $userId): bool
    {
        return FreshMarketSeller::query()->where('user_id', $userId)->exists()
            || VendorStore::query()->where('user_id', $userId)
                ->where(fn ($q) => $q->whereNull('store_type')
                    ->orWhereNotIn('store_type', [VendorStore::STORE_TYPE_LAZADA, VendorStore::STORE_TYPE_ALIEXPRESS]))
                ->exists();
    }

    private static function webKey(int $ownerId): string
    {
        return "shop_call:web:{$ownerId}";
    }
}
