<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 🗄️ (เจ้าของสั่ง 2027-01-03) จัดห้องเรียนเป็นชั้น: ขั้นต้น ขั้นกลาง ขั้นสูง และเสริมความรู้
 *
 * - classroom_categories.is_extra = หมวดที่ไปอยู่ชั้นเสริมความรู้ (ทำคลิปด้วย AI, เทคนิคการขาย)
 * - ปรับระดับของหลักสูตรตั้งต้นให้ตรงกับความยากจริง เฉพาะคอร์สที่ยังเป็นระดับเดิม (แอดมินเปลี่ยนเองแล้ว = ไม่แตะ) · รันซ้ำได้
 */
return new class extends Migration
{
    /** seed_key => [ระดับเดิม, ระดับใหม่] */
    private const LEVELS = [
        'seller-rules' => ['beginner', 'intermediate'],
        'seller-tools' => ['beginner', 'intermediate'],
        'partner-tools' => ['beginner', 'intermediate'],
        'seller-growth' => ['intermediate', 'advanced'],
        'business-pro' => ['intermediate', 'advanced'],
        'system-pro' => ['intermediate', 'advanced'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('classroom_categories') || ! Schema::hasColumn('classroom_courses', 'seed_key')) {
            return;
        }

        if (! Schema::hasColumn('classroom_categories', 'is_extra')) {
            Schema::table('classroom_categories', function (Blueprint $table) {
                $table->boolean('is_extra')->default(false)->after('is_active');
            });
        }

        DB::table('classroom_categories')->insertOrIgnore([
            'name' => 'เทคนิคการขาย', 'slug' => 'sales-skill', 'icon' => '💬', 'sort_order' => 6, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('classroom_categories')->whereIn('slug', ['ai-video', 'sales-skill'])->update(['is_extra' => true]);

        $ids = DB::table('classroom_categories')->pluck('id', 'slug');
        DB::table('classroom_courses')->where('seed_key', 'sales-craft')->where('category_id', $ids['marketing'] ?? 0)
            ->update(['category_id' => $ids['sales-skill']]);

        foreach (self::LEVELS as $seed => [$old, $new]) {
            DB::table('classroom_courses')->where('seed_key', $seed)->where('level', $old)->update(['level' => $new]);
        }
    }

    public function down(): void
    {
        foreach (self::LEVELS as $seed => [$old, $new]) {
            DB::table('classroom_courses')->where('seed_key', $seed)->where('level', $new)->update(['level' => $old]);
        }
        if (Schema::hasColumn('classroom_categories', 'is_extra')) {
            Schema::table('classroom_categories', fn (Blueprint $table) => $table->dropColumn('is_extra'));
        }
    }
};
