<?php

namespace App\Support;

use App\Models\FreshMarketSeller;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Models\VendorStore;
use Illuminate\Support\Facades\Cache;

/**
 * ตัวเลขของแพลตฟอร์มที่โชว์ให้คนทั่วไปเห็น — นับจากฐานข้อมูลจริงที่เดียว
 *
 * 🐛 (2026-12-26) หน้าสมัครสมาชิกเคยฝังเลขตั้งต้นไว้ในโค้ดแล้วสุ่มบวกเพิ่มในเบราว์เซอร์
 *    เปิดพร้อมกันสามจอได้เลขไม่ตรงกันสักจอ เจ้าของสั่งให้ตัวเลขที่โชว์ตรงตามจริง
 *
 * ⚠️ หน้าไหนจะโชว์จำนวนสมาชิก/สินค้า/ร้าน ให้เรียกจากที่นี่ ห้ามพิมพ์ตัวเลขลงใน Blade หรือ JS
 */
final class PublicStats
{
    public const CACHE_KEY = 'public_stats_v1';

    /** นับใหม่ทุก 1 นาที — พอให้ทุกจอเห็นเลขเดียวกันโดยไม่ต้องนับทุกครั้งที่เปิดหน้า */
    private const TTL_SECONDS = 60;

    /**
     * ดึงตัวเลขจริงทั้งชุด
     *
     * @return array{members: int, signups_today: int, signups_7d: int, products: int, categories: int, shops: int}
     */
    public static function all(): array
    {
        return Cache::remember(self::CACHE_KEY, self::TTL_SECONDS, fn (): array => [
            'members' => User::count(),
            'signups_today' => User::where('created_at', '>=', now()->startOfDay())->count(),
            'signups_7d' => User::where('created_at', '>=', now()->subDays(7))->count(),
            'products' => Product::publicVisible()->count(),
            'categories' => ProductCategory::where('is_active', true)->count(),
            // ร้าน e-commerce + ร้านตลาดไทยพร้อม ที่เปิดอยู่
            'shops' => VendorStore::where('is_active', true)->count() + FreshMarketSeller::active()->count(),
        ]);
    }
}
