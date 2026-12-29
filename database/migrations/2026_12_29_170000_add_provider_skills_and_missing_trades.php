<?php

use App\Services\ServiceTrades\TradeCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ผู้รับงานบอกความถนัดต่อประเภทงานได้ (งานที่ทำได้ ภาษา ประเภทรถ ฯลฯ) + เพศ (ลูกค้าบางงานขอหญิงหรือชาย)
     * และเพิ่มหมวดอาชีพที่ยังไม่มี (ส่งแก๊สและน้ำ รับซื้อของเก่า ตรวจบ้าน ออกแบบ บัญชี)
     */
    public function up(): void
    {
        if (Schema::hasTable('service_provider_categories')) {
            // null = รับทุกแบบ (ผู้รับงานเดิมทุกคน)
            if (! Schema::hasColumn('service_provider_categories', 'skills')) {
                Schema::table('service_provider_categories', fn (Blueprint $t) => $t->json('skills')->nullable());
            }
            // ฐานข้อมูลบางเครื่องสร้างตารางก่อนมีคอลัมน์นี้
            if (! Schema::hasColumn('service_provider_categories', 'experience_years')) {
                Schema::table('service_provider_categories', fn (Blueprint $t) => $t->integer('experience_years')->nullable());
            }
        }

        if (Schema::hasTable('service_providers') && ! Schema::hasColumn('service_providers', 'gender')) {
            Schema::table('service_providers', fn (Blueprint $t) => $t->string('gender', 10)->nullable()->after('phone'));
        }

        $this->addMissingCategories();
    }

    /** มี slug นี้หรือมีหมวดชื่อเดียวกับอาชีพนี้อยู่แล้ว (รวมที่ลบไว้) = ไม่แตะ */
    private function addMissingCategories(): void
    {
        if (! Schema::hasTable('service_categories')) {
            return;
        }

        $catalog = app(TradeCatalog::class);
        $covered = DB::table('service_categories')->get(['slug', 'name'])
            ->map(fn ($row) => $catalog->slugFor($row->slug, $row->name))
            ->filter()->unique()->all();

        foreach (['gas-water', 'scrap-buyer', 'home-inspection', 'design-media', 'accounting-tax'] as $slug) {
            $category = config("service_trades.trades.{$slug}.category");
            if (! is_array($category) || in_array($slug, $covered, true)) {
                continue;
            }

            DB::table('service_categories')->insertOrIgnore([
                'name' => $category['name'],
                'slug' => $slug,
                'description' => $category['description'],
                'icon' => "/icons/services/{$slug}.svg",
                'image' => "/icons/services/{$slug}.svg",
                'color' => $category['color'],
                'is_active' => true,
                'is_featured' => false,
                'sort_order' => $category['sort_order'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('service_provider_categories') && Schema::hasColumn('service_provider_categories', 'skills')) {
            Schema::table('service_provider_categories', fn (Blueprint $t) => $t->dropColumn('skills'));
        }
        if (Schema::hasTable('service_providers') && Schema::hasColumn('service_providers', 'gender')) {
            Schema::table('service_providers', fn (Blueprint $t) => $t->dropColumn('gender'));
        }
        // หมวดที่เพิ่มไว้ไม่ลบ: อาจมีผู้ให้บริการและการจองผูกอยู่แล้ว
    }
};
