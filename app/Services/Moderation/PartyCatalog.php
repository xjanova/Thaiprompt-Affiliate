<?php

namespace App\Services\Moderation;

/**
 * แคตตาล็อกของระบบบล็อก/รายงานข้ามฝ่าย — บทบาท หมวดรายงาน คะแนนตั้งต้น
 *
 * ฝ่าย (party) = (user_id, role) · role ∈ buyer | store | rider | provider
 * หมวดรายงานแยกตามบทบาทของ "ผู้ถูกรายงาน" (รายงานไรเดอร์เลือกได้เฉพาะหมวดของไรเดอร์)
 * points = คะแนนที่หักตั้งต้นเมื่อรายงานถูกยืนยัน (แอดมินปรับได้ตอนตัดสิน)
 */
final class PartyCatalog
{
    public const ROLE_BUYER = 'buyer';

    public const ROLE_STORE = 'store';

    public const ROLE_RIDER = 'rider';

    /** ผู้ให้บริการของงานเรียกบริการ (ช่าง หมอนวด ครู ฯลฯ) */
    public const ROLE_PROVIDER = 'provider';

    public const ROLES = [self::ROLE_BUYER, self::ROLE_STORE, self::ROLE_RIDER, self::ROLE_PROVIDER];

    public const ROLE_LABELS = [
        self::ROLE_BUYER => 'ผู้ซื้อ',
        self::ROLE_STORE => 'ร้านค้า',
        self::ROLE_RIDER => 'ไรเดอร์',
        self::ROLE_PROVIDER => 'ผู้ให้บริการ',
    ];

    /** ชื่อย่อของธุรกรรมที่ใช้ใน API/ฟอร์ม → คลาสโมเดล */
    public const SOURCE_ALIASES = [
        'shop' => \App\Models\Order::class,
        'fresh-market' => \App\Models\FreshMarketOrder::class,
        'rider-job' => \App\Models\RiderJob::class,
        'service' => \App\Models\ServiceBooking::class,
    ];

    /** หมวดรายงานต่อบทบาทของผู้ถูกรายงาน: key => [label, points] */
    public const CATEGORIES = [
        self::ROLE_RIDER => [
            'late_no_show' => ['มาช้า/ไม่มารับ', 10],
            'rude' => ['พูดจาไม่สุภาพ', 10],
            'damaged' => ['ของเสียหาย', 15],
            'extra_money' => ['ขอเงินเพิ่ม', 20],
            'unsafe_driving' => ['ขับขี่อันตราย', 15],
            'harassment' => ['คุกคาม/ไม่ปลอดภัย', 25],
            'other' => ['อื่นๆ', 5],
        ],
        self::ROLE_STORE => [
            'not_as_described' => ['ของไม่ตรงปก', 15],
            'long_wait' => ['ให้รอนาน', 5],
            'rude' => ['พูดจาไม่สุภาพ', 10],
            'wrong_items' => ['ของไม่ครบ/ผิดรายการ', 10],
            'bad_quality' => ['ของไม่สด/คุณภาพแย่', 10],
            'extra_money' => ['เก็บเงินเพิ่ม/เกินราคา', 20],
            'other' => ['อื่นๆ', 5],
        ],
        self::ROLE_PROVIDER => [
            'late_no_show' => ['มาช้า/ไม่มาตามนัด', 10],
            'rude' => ['พูดจาไม่สุภาพ', 10],
            'bad_work' => ['งานไม่เรียบร้อย/ไม่ตรงที่ตกลง', 15],
            'extra_money' => ['เก็บเงินเกินที่ตกลง', 20],
            'damaged' => ['ทำของเสียหาย', 15],
            'harassment' => ['คุกคาม/ไม่ปลอดภัย', 25],
            'other' => ['อื่นๆ', 5],
        ],
        self::ROLE_BUYER => [
            'no_receive' => ['ไม่รับของ/ติดต่อไม่ได้', 15],
            'wrong_address' => ['ที่อยู่ผิด/ปักหมุดผิด', 10],
            'rude' => ['พูดจาไม่สุภาพ', 10],
            'prank_order' => ['สั่งแกล้ง/ยกเลิกบ่อย', 20],
            'harassment' => ['คุกคาม/ไม่ปลอดภัย', 25],
            'other' => ['อื่นๆ', 5],
        ],
    ];

    public const STATUS_OPEN = 'open';

    public const STATUS_UPHELD = 'upheld';

    public const STATUS_DISMISSED = 'dismissed';

    public const STATUS_VOIDED = 'voided';

    public const STATUSES = [self::STATUS_OPEN, self::STATUS_UPHELD, self::STATUS_DISMISSED, self::STATUS_VOIDED];

    public const STATUS_LABELS = [
        self::STATUS_OPEN => 'รอตรวจสอบ',
        self::STATUS_UPHELD => 'ยืนยันแล้ว',
        self::STATUS_DISMISSED => 'ไม่ผิด',
        self::STATUS_VOIDED => 'ปลดคะแนนแล้ว',
    ];

    /** สถานะที่ยังนับคะแนน (dismissed/voided = 0) */
    public const COUNTED_STATUSES = [self::STATUS_OPEN, self::STATUS_UPHELD];

    public static function isRole(?string $role): bool
    {
        return in_array($role, self::ROLES, true);
    }

    public static function roleLabel(string $role): string
    {
        return self::ROLE_LABELS[$role] ?? $role;
    }

    /**
     * หมวดของบทบาทนี้ในรูปที่ส่งให้ UI
     *
     * @return array<int, array{key: string, label: string, points: int}>
     */
    public static function categoriesFor(string $role): array
    {
        $out = [];
        foreach (self::CATEGORIES[$role] ?? [] as $key => [$label, $points]) {
            $out[] = ['key' => $key, 'label' => $label, 'points' => $points];
        }

        return $out;
    }

    public static function isCategory(string $role, ?string $category): bool
    {
        return $category !== null && isset(self::CATEGORIES[$role][$category]);
    }

    public static function categoryLabel(string $role, string $category): string
    {
        return self::CATEGORIES[$role][$category][0] ?? 'อื่นๆ';
    }

    public static function categoryPoints(string $role, string $category): int
    {
        return (int) (self::CATEGORIES[$role][$category][1] ?? 5);
    }

    /** คลาสของธุรกรรมจากชื่อย่อ (หรือชื่อคลาสเต็มที่อยู่ในรายการ) — ไม่รู้จัก = null */
    public static function sourceClass(?string $type): ?string
    {
        if ($type === null || $type === '') {
            return null;
        }
        if (isset(self::SOURCE_ALIASES[$type])) {
            return self::SOURCE_ALIASES[$type];
        }

        return in_array($type, self::SOURCE_ALIASES, true) ? $type : null;
    }

    /** ชื่อย่อของคลาสธุรกรรม (ใช้ตอบ API) */
    public static function sourceAlias(?string $class): ?string
    {
        if ($class === null) {
            return null;
        }
        $alias = array_search($class, self::SOURCE_ALIASES, true);

        return $alias === false ? null : (string) $alias;
    }
}
