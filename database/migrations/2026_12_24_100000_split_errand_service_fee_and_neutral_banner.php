<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** คอลัมน์ใหม่ => [ตาราง, ต่อจากคอลัมน์] */
    private const COLUMNS = [
        'service_fee' => ['brand_errands', 'item_price'], // ค่าหิ้วที่ไรเดอร์ตั้ง (แยกจากราคาหน้าร้าน)
        'service_fee_platform' => ['brand_errands', 'service_fee'], // ส่วนของระบบในค่าหิ้ว ล็อกตอนแจ้งราคา
        'carry_fee' => ['rider_jobs', 'shop_bonus'], // ค่าหิ้วที่ไรเดอร์ได้จริงของงาน (หลังลูกค้ายืนยันราคา)
    ];

    private const CAMPAIGNS = ['brand-shops-2026-home', 'brand-shops-2026-market'];

    private const OLD_BANNER = [
        'title' => 'KFC ใกล้คุณอยู่ตรงไหน?',
        'subtitle' => "ดูสาขา KFC · Swensen's · พันธุ์ไทย · 7-Eleven บนแผนที่",
    ];

    private const NEW_BANNER = [
        'title' => 'หาร้านใกล้คุณบนแผนที่',
        'subtitle' => 'ดูตำแหน่งร้านอาหาร ร้านกาแฟ ไอศกรีม และร้านสะดวกซื้อ',
    ];

    /**
     * ฝากซื้อ: แยกค่าหิ้วของไรเดอร์ออกจากราคาสินค้า · แบนเนอร์หน้าแรกไม่ใช้ชื่อแบรนด์เรียกลูกค้า
     */
    public function up(): void
    {
        foreach (self::COLUMNS as $name => [$table, $after]) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, $name)) {
                Schema::table($table, fn (Blueprint $t) => $t->decimal($name, 10, 2)->default(0)->after($after));
            }
        }

        $this->swapBanner(self::OLD_BANNER, self::NEW_BANNER);
    }

    public function down(): void
    {
        $this->swapBanner(self::NEW_BANNER, self::OLD_BANNER);

        foreach (self::COLUMNS as $name => [$table]) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $name)) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn($name));
            }
        }
    }

    /**
     * เปลี่ยนทีละช่องเฉพาะที่ยังเป็นข้อความเดิม (ข้อความที่แอดมินแก้เองไม่ถูกทับ)
     *
     * @param  array<string, string>  $from
     * @param  array<string, string>  $to
     */
    private function swapBanner(array $from, array $to): void
    {
        if (! Schema::hasTable('mobile_banners') || ! Schema::hasColumn('mobile_banners', 'campaign_key')) {
            return;
        }

        foreach ($from as $column => $text) {
            DB::table('mobile_banners')->whereIn('campaign_key', self::CAMPAIGNS)->where($column, $text)->update([$column => $to[$column], 'updated_at' => now()]);
        }

        // เปลี่ยนเวอร์ชัน cache ให้เว็บและแอปอ่านแบนเนอร์ใหม่ทันที (cache ใช้ไม่ได้ = หมดอายุเองใน 5 นาที)
        rescue(fn () => Cache::forever('app_banners:version', (string) now()->getTimestampMs()), null, false);
    }
};
