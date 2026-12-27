<?php

use App\Services\ServiceTrades\TradeCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * เรียกบริการแบบใหม่: เก็บคำตอบตามอาชีพ + ค่าธรรมเนียมต่อบิล + ข้อตกลงราคา/เวลา และเพิ่มหมวดอาชีพที่ยังไม่มี
     */
    public function up(): void
    {
        if (Schema::hasTable('service_bookings')) {
            $columns = [
                'category_id' => fn (Blueprint $t) => $t->foreignId('category_id')->nullable()->after('service_id')
                    ->constrained('service_categories')->nullOnDelete(),
                // null = การจองรุ่นเดิม (ราคาเต็มผ่านระบบ) · call_fee = จ่ายค่าธรรมเนียมเรียก ค่างานตกลงกันเอง
                'fee_model' => fn (Blueprint $t) => $t->string('fee_model', 20)->nullable()->after('category_id'),
                'intake' => fn (Blueprint $t) => $t->json('intake')->nullable()->after('metadata'),
                'agreement' => fn (Blueprint $t) => $t->json('agreement')->nullable()->after('intake'),
                'agreed_price' => fn (Blueprint $t) => $t->decimal('agreed_price', 12, 2)->nullable()->after('agreement'),
                // เริ่มหาผู้ให้บริการรอบล่าสุดเมื่อไร (ผู้ให้บริการคืนงาน = เริ่มนับใหม่)
                'search_started_at' => fn (Blueprint $t) => $t->timestamp('search_started_at')->nullable()->after('agreed_price'),
            ];

            foreach ($columns as $name => $add) {
                if (! Schema::hasColumn('service_bookings', $name)) {
                    Schema::table('service_bookings', $add);
                }
            }
        }

        $this->addMissingCategories();
    }

    /**
     * หมวดของอาชีพใหม่ (รถเสีย รถยก ช่างกุญแจ พี่เลี้ยงเด็ก ฯลฯ) 
     *
     * มี slug นี้อยู่แล้ว (รวมที่ลบไว้) หรือมีหมวดชื่อเดียวกับอาชีพนี้อยู่แล้ว = ไม่แตะ กันหมวดซ้ำ
     */
    private function addMissingCategories(): void
    {
        if (! Schema::hasTable('service_categories')) {
            return;
        }

        $catalog = app(TradeCatalog::class);
        $covered = DB::table('service_categories')->get(['slug', 'name'])
            ->map(fn ($row) => $catalog->slugFor($row->slug, $row->name))
            ->filter()->unique()->all();

        foreach ((array) config('service_trades.trades', []) as $slug => $trade) {
            $category = $trade['category'] ?? null;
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
                'is_featured' => $category['is_featured'] ?? false,
                'sort_order' => $category['sort_order'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('service_bookings')) {
            return;
        }

        if (Schema::hasColumn('service_bookings', 'category_id')) {
            Schema::table('service_bookings', fn (Blueprint $t) => $t->dropConstrainedForeignId('category_id'));
        }
        foreach (['fee_model', 'intake', 'agreement', 'agreed_price', 'search_started_at'] as $name) {
            if (Schema::hasColumn('service_bookings', $name)) {
                Schema::table('service_bookings', fn (Blueprint $t) => $t->dropColumn($name));
            }
        }
        // หมวดที่เพิ่มไว้ไม่ลบ: อาจมีผู้ให้บริการและการจองผูกอยู่แล้ว
    }
};
