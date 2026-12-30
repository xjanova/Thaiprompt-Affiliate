<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 📞 สายสอบถามร้าน: ลูกค้าโทรถามร้านผ่านระบบโดยยังไม่มีออเดอร์ (เจ้าของ 2026-12-30)
 *
 * ลูกค้า 1 คน + ร้าน 1 ร้าน = 1 แถว · ตัวสายอยู่ใน order_calls ผ่านห้องชนิด OrderConversation::TYPE_INQUIRY
 * กติกาโทรทั้งหมดอยู่ที่ App\Services\OrderChat\ShopInquiryCallService
 *
 * @property int $id
 * @property string $shop_type fresh-market | store
 * @property int $shop_id
 * @property int $buyer_user_id
 * @property \Illuminate\Support\Carbon|null $last_called_at
 */
class ShopInquiry extends Model
{
    /** ร้านตลาดไทยพร้อม (fresh_market_sellers) */
    public const SHOP_FRESH_MARKET = 'fresh-market';

    /** ร้าน e-commerce (vendor_stores) */
    public const SHOP_STORE = 'store';

    protected $table = 'shop_inquiries';

    protected $fillable = [
        'shop_type',
        'shop_id',
        'buyer_user_id',
        'last_called_at',
    ];

    protected $casts = [
        'shop_id' => 'integer',
        'buyer_user_id' => 'integer',
        'last_called_at' => 'datetime',
    ];

    /**
     * ลูกค้าที่โทรถาม
     */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_user_id');
    }

    /**
     * โหลดร้านจากชนิด + id (ไม่รู้จัก/ไม่พบ = null)
     */
    public static function findShop(string $type, int $shopId): FreshMarketSeller|VendorStore|null
    {
        if ($shopId <= 0) {
            return null;
        }

        return match ($type) {
            self::SHOP_FRESH_MARKET => FreshMarketSeller::query()->find($shopId),
            self::SHOP_STORE => VendorStore::query()->find($shopId),
            default => null,
        };
    }

    public static function typeOf(FreshMarketSeller|VendorStore $shop): string
    {
        return $shop instanceof FreshMarketSeller ? self::SHOP_FRESH_MARKET : self::SHOP_STORE;
    }

    public static function nameOf(FreshMarketSeller|VendorStore $shop): string
    {
        $name = $shop instanceof FreshMarketSeller ? $shop->shop_name : $shop->store_name;

        return trim((string) $name) !== '' ? trim((string) $name) : 'ร้านค้า';
    }
}
