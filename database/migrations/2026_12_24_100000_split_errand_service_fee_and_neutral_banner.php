<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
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
        if (Schema::hasTable('brand_errands') && ! Schema::hasColumn('brand_errands', 'service_fee')) {
            Schema::table('brand_errands', function (Blueprint $table) {
                $table->decimal('service_fee', 10, 2)->default(0)->after('item_price'); // ค่าหิ้วที่ไรเดอร์ตั้ง (แยกจากราคาหน้าร้าน)
            });
        }

        $this->swapBanner(self::OLD_BANNER, self::NEW_BANNER);
    }

    public function down(): void
    {
        $this->swapBanner(self::NEW_BANNER, self::OLD_BANNER);

        if (Schema::hasTable('brand_errands') && Schema::hasColumn('brand_errands', 'service_fee')) {
            Schema::table('brand_errands', fn (Blueprint $table) => $table->dropColumn('service_fee'));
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
