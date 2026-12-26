<?php

namespace App\Support;

use App\Models\Setting;

/**
 * 🔊 แคตตาล็อกเสียงแจ้งเตือน "น้องพร้อม" ในแอป Thai Prompt APP
 *
 * แต่ละสถานการณ์ = คลิปเสียงน้องพร้อมที่อัดสำเร็จไว้แล้ว (ElevenLabs เสียง Mira) ฝังอยู่ในแอป
 *   - ไฟล์: thaiprompt/assets/sounds/np_{key}.wav (สร้างด้วย scripts/voice-alerts/generate-nongprompt-voices.php)
 *   - Android: ช่องแจ้งเตือน np_{key} ที่แอปสร้างไว้ผูกเสียงนี้ (ดังแม้ปิดแอปอยู่)
 *   - iOS: ส่งชื่อไฟล์ใน sound ของ push
 *
 * ⚠️ ช่องแจ้งเตือนที่เครื่องไม่มี = Android ไม่แสดงแจ้งเตือนเลย
 *   → ใช้ช่องเสียงเฉพาะเครื่องที่แอปรุ่น ≥ MIN_APP_VERSION และผู้ใช้ไม่ได้ปิดเสียงน้องพร้อม (deviceSupports)
 *   เครื่องอื่นได้แจ้งเตือนข้อความตามช่องเดิม
 *
 * 🚨 (2026-12-23) เสียงปลุก (ALARM_KEYS): ออเดอร์ของร้าน / ไรเดอร์ถึงร้าน / งานใหม่ของไรเดอร์ ต้องดังแม้เครื่องปิดเสียง
 *   → แอปรุ่น ≥ ALARM_MIN_APP_VERSION มีช่อง al_{key} ที่เล่นผ่านเสียงปลุกของเครื่อง (ไฟล์เสียงเดิม np_{key}.wav)
 *   สวิตช์เสียงน้องพร้อมในแอปปิดเสียงปลุกไม่ได้ · ร้านปิดอยู่ = ไม่ใช้ช่องเสียงปลุก (ตัดสินที่ OrderPushPolicy)
 *
 * ต้องตรงกับ thaiprompt/constants/voiceAlerts.ts (มี test ตรวจ)
 * แก้บทพูด = ต้องสร้างไฟล์เสียงใหม่ + build แอปใหม่
 */
final class NongPromptVoice
{
    /** แอปรุ่นแรกที่มีไฟล์เสียง + ช่องแจ้งเตือนน้องพร้อม */
    public const MIN_APP_VERSION = '3.401.0';

    /** แอปรุ่นแรกที่มีช่องเสียงปลุก al_{key} (3.403.0 = versionCode 60) */
    public const ALARM_MIN_APP_VERSION = '3.403.0';

    /**
     * คลิปที่ต้องดังเสมอแม้เครื่องปิดเสียง — ต้องตรงกับ ALARM_KEYS ใน thaiprompt/constants/voiceAlerts.ts (มี test ตรวจ)
     *
     * @var array<int, string>
     */
    public const ALARM_KEYS = [
        'seller_new_order',
        'seller_order_reminder',
        'seller_order_urgent',
        'seller_rider_near',
        'seller_rider_arrived',
        'rider_new_job',
    ];

    /**
     * key => [role ผู้ฟัง, ชื่อช่องแจ้งเตือน (ผู้ใช้เห็นในตั้งค่า Android), บทพูด]
     *
     * @var array<string, array{role: string, name: string, text: string}>
     */
    public const CLIPS = [
        // ── ร้านค้า ──
        'seller_new_order' => [
            'role' => 'seller',
            'name' => 'ร้าน: ออเดอร์ใหม่',
            'text' => 'ติ๊งต่อง! มีออเดอร์ใหม่เข้ามาแล้วค่ะ รีบกดรับออเดอร์เลยนะคะ',
        ],
        'seller_order_reminder' => [
            'role' => 'seller',
            'name' => 'ร้าน: เตือนออเดอร์ที่ยังไม่รับ',
            'text' => 'ออเดอร์ยังรอร้านกดรับอยู่นะคะ ลูกค้ากำลังรออยู่ค่ะ',
        ],
        'seller_order_urgent' => [
            'role' => 'seller',
            'name' => 'ร้าน: ออเดอร์ใกล้หมดเวลารับ',
            'text' => 'ด่วนเลยค่ะ! ออเดอร์ใกล้หมดเวลาแล้ว กดรับตอนนี้เลยนะคะ',
        ],
        'seller_rider_coming' => [
            'role' => 'seller',
            'name' => 'ร้าน: ได้ไรเดอร์แล้ว',
            'text' => 'ได้ไรเดอร์แล้วค่ะ กำลังมารับของที่ร้าน เตรียมของให้พร้อมนะคะ',
        ],
        'seller_rider_near' => [
            'role' => 'seller',
            'name' => 'ร้าน: ไรเดอร์ใกล้ถึงร้าน',
            'text' => 'ไรเดอร์ใกล้ถึงร้านแล้วค่ะ แพ็กของให้พร้อมส่งได้เลยนะคะ',
        ],
        'seller_rider_arrived' => [
            'role' => 'seller',
            'name' => 'ร้าน: ไรเดอร์ถึงร้านแล้ว',
            'text' => 'ไรเดอร์มาถึงร้านแล้วค่ะ ส่งของให้ไรเดอร์ได้เลยนะคะ',
        ],

        // ── ผู้ซื้อ ──
        'buyer_shop_accepted' => [
            'role' => 'buyer',
            'name' => 'ผู้ซื้อ: ร้านรับออเดอร์แล้ว',
            'text' => 'ร้านรับออเดอร์แล้วค่ะ กำลังเตรียมของให้นะคะ',
        ],
        'buyer_shop_slow' => [
            'role' => 'buyer',
            'name' => 'ผู้ซื้อ: ร้านยังไม่รับออเดอร์',
            'text' => 'ร้านยังไม่ได้กดรับออเดอร์นะคะ น้องพร้อมกำลังตามร้านให้อยู่ค่ะ',
        ],
        'buyer_shop_timeout' => [
            'role' => 'buyer',
            'name' => 'ผู้ซื้อ: ร้านไม่รับออเดอร์ตามเวลา',
            'text' => 'ขอโทษนะคะ ร้านยังไม่รับออเดอร์ภายในเวลาที่กำหนด เปิดแอปเพื่อเลือกรอต่อ หรือยกเลิกได้เลยค่ะ',
        ],
        'buyer_rider_assigned' => [
            'role' => 'buyer',
            'name' => 'ผู้ซื้อ: ได้ไรเดอร์แล้ว',
            'text' => 'ได้ไรเดอร์แล้วค่ะ กำลังไปรับของที่ร้านให้นะคะ',
        ],
        'buyer_rider_picked_up' => [
            'role' => 'buyer',
            'name' => 'ผู้ซื้อ: ไรเดอร์รับของแล้ว',
            'text' => 'ไรเดอร์รับของแล้ว กำลังเดินทางไปส่งให้นะคะ',
        ],
        'buyer_rider_near' => [
            'role' => 'buyer',
            'name' => 'ผู้ซื้อ: ไรเดอร์ใกล้ถึง',
            'text' => 'ไรเดอร์ใกล้ถึงแล้วค่ะ เตรียมตัวออกไปรับของได้เลยนะคะ',
        ],
        'buyer_rider_arrived' => [
            'role' => 'buyer',
            'name' => 'ผู้ซื้อ: ไรเดอร์มาถึงแล้ว',
            'text' => 'ไรเดอร์มาถึงแล้วค่ะ ออกไปรับของได้เลยนะคะ',
        ],
        'buyer_handover_ready' => [
            'role' => 'buyer',
            'name' => 'ผู้ซื้อ: สแกนรับของ / บอกรหัส',
            'text' => 'ไรเดอร์มาถึงแล้วค่ะ เปิดแอปสแกนคิวอาร์ของไรเดอร์ หรือบอกรหัสหกหลักให้ไรเดอร์ เพื่อยืนยันรับของได้เลยค่ะ',
        ],
        'buyer_delivered' => [
            'role' => 'buyer',
            'name' => 'ผู้ซื้อ: ส่งของถึงแล้ว',
            'text' => 'ส่งของถึงแล้วค่ะ ขอบคุณที่อุดหนุนนะคะ',
        ],

        // ── ไรเดอร์ ──
        'rider_new_job' => [
            'role' => 'rider',
            'name' => 'ไรเดอร์: งานใหม่',
            'text' => 'มีงานส่งใหม่ใกล้คุณค่ะ รีบกดรับงานก่อนนะคะ',
        ],
        'rider_near_shop' => [
            'role' => 'rider',
            'name' => 'ไรเดอร์: ใกล้ถึงร้าน',
            'text' => 'ใกล้ถึงร้านแล้วค่ะ เตรียมรับของจากร้านนะคะ',
        ],
        'rider_near_customer' => [
            'role' => 'rider',
            'name' => 'ไรเดอร์: ใกล้ถึงจุดส่ง',
            'text' => 'ใกล้ถึงจุดส่งแล้วค่ะ โทรหาลูกค้า แล้วเตรียมส่งของได้เลยนะคะ',
        ],
        'rider_handover_ready' => [
            'role' => 'rider',
            'name' => 'ไรเดอร์: เตรียมปิดงานด้วยรหัส',
            'text' => 'ใกล้ถึงจุดส่งแล้วค่ะ ให้ลูกค้าสแกนคิวอาร์ หรือขอรหัสหกหลักจากลูกค้าเพื่อปิดงานนะคะ',
        ],
    ];

    /** มีคลิปนี้ไหม */
    public static function exists(?string $key): bool
    {
        return is_string($key) && isset(self::CLIPS[$key]);
    }

    /** ช่องแจ้งเตือน Android ของคลิป */
    public static function channel(string $key): string
    {
        return 'np_'.$key;
    }

    /** คลิปนี้เป็นเสียงปลุก (ดังแม้เครื่องปิดเสียง) ไหม */
    public static function isAlarm(?string $key): bool
    {
        return is_string($key) && in_array($key, self::ALARM_KEYS, true);
    }

    /** ช่องเสียงปลุก Android ของคลิป (แอปรุ่น ≥ ALARM_MIN_APP_VERSION เท่านั้น) */
    public static function alarmChannel(string $key): string
    {
        return 'al_'.$key;
    }

    /** ชื่อไฟล์เสียงในแอป (Android res/raw + iOS bundle) */
    public static function sound(string $key): string
    {
        return 'np_'.$key.'.wav';
    }

    /**
     * ข้อมูลส่ง push ของคลิป (null = ไม่มีคลิปนี้ / ปิดทั้งระบบ)
     *
     * @return array{key: string, channel: string, sound: string}|null
     */
    public static function clip(?string $key): ?array
    {
        if (! self::exists($key) || ! self::enabled()) {
            return null;
        }

        return ['key' => $key, 'channel' => self::channel($key), 'sound' => self::sound($key)];
    }

    /** สวิตช์ปิดเสียงน้องพร้อมทั้งระบบ (settings.voice_alerts.enabled) */
    public static function enabled(): bool
    {
        try {
            return (bool) Setting::get('voice_alerts.enabled', true);
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * เครื่องนี้เล่นเสียงน้องพร้อมได้ไหม
     *
     * @param  string|null  $appVersion  mobile_devices.app_version (เช่น 3.401.0)
     * @param  mixed  $voiceAlerts  mobile_devices.voice_alerts (null = ไม่เคยตั้ง = เปิด)
     */
    public static function deviceSupports(?string $appVersion, mixed $voiceAlerts = null): bool
    {
        if ($voiceAlerts !== null && ! (bool) $voiceAlerts) {
            return false;
        }

        return self::versionAtLeast($appVersion, self::minAppVersion());
    }

    /**
     * เครื่องนี้มีช่องเสียงปลุก al_{key} ไหม — ดูแค่รุ่นแอป (สวิตช์เสียงน้องพร้อมในแอปไม่มีผลกับเสียงปลุก)
     */
    public static function deviceSupportsAlarm(?string $appVersion): bool
    {
        return self::versionAtLeast($appVersion, self::alarmMinAppVersion());
    }

    /** รุ่นแอปต่ำสุด (แอดมินเลื่อนได้ผ่าน settings.voice_alerts.min_app_version ถ้าบิลด์ไหนพลาด) */
    public static function minAppVersion(): string
    {
        return self::versionSetting('voice_alerts.min_app_version', self::MIN_APP_VERSION);
    }

    /** รุ่นแอปต่ำสุดของช่องเสียงปลุก (แอดมินเลื่อนได้ผ่าน settings.voice_alerts.alarm_min_app_version) */
    public static function alarmMinAppVersion(): string
    {
        return self::versionSetting('voice_alerts.alarm_min_app_version', self::ALARM_MIN_APP_VERSION);
    }

    private static function versionSetting(string $key, string $default): string
    {
        try {
            $value = trim((string) Setting::get($key, $default));
        } catch (\Throwable) {
            $value = $default;
        }

        return preg_match('/^\d+(\.\d+){0,3}$/', $value) ? $value : $default;
    }

    /** รุ่นที่อ่านไม่ออก (ว่าง / dev build) = ถือว่าไม่รองรับ เพราะส่งไปช่องที่ไม่มี = ไม่เห็นแจ้งเตือนเลย */
    private static function versionAtLeast(?string $appVersion, string $minimum): bool
    {
        $version = trim((string) $appVersion);
        if ($version === '' || ! preg_match('/^\d+(\.\d+){0,3}$/', $version)) {
            return false;
        }

        return version_compare($version, $minimum, '>=');
    }
}
