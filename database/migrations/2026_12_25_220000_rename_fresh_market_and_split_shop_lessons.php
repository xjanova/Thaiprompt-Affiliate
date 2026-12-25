<?php

use App\Models\ClassroomCourse;
use Database\Seeders\ClassroomCurriculumSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * เปลี่ยนชื่อ "ตลาดสด" เป็น "ตลาดไทยพร้อม" ในข้อความที่เก็บในฐานข้อมูล + แยกบทเรียนร้านสองแบบ (เจ้าของสั่ง 2026-12-25)
 *
 * - แก้ข้อความในบทเรียนเดิมโดยไม่สร้างใหม่: id ความคืบหน้า และใบประกาศของผู้เรียนอยู่ครบ
 * - ไม่แตะข้อความที่ลูกค้าพิมพ์เอง (แชต) ประวัติแจ้งเตือน และชื่อสถานที่จริงของสาขาแบรนด์ (shop_brand_branches)
 * - deploy.sh ไม่รัน db:seed จึงใส่หลักสูตร "เปิดร้านตลาดไทยพร้อม" และบทใหม่จากที่นี่ · รันซ้ำได้
 */
return new class extends Migration
{
    /** คำที่ยาวกว่าต้องมาก่อน ไม่อย่างนั้นจะได้ "ตลาดไทยพร้อมไทยพร้อม" */
    private const MARKET = [
        'ตลาดสดไทยพร้อม' => 'ตลาดไทยพร้อม',
        'ร้านตลาดสดของฉัน' => 'จัดการร้านตลาดไทยพร้อม',
        'ตลาดสดของฉัน' => 'จัดการร้านตลาดไทยพร้อม',
        'ตลาดสด' => 'ตลาดไทยพร้อม',
    ];

    private const SHOP = [
        'ร้านค้าออนไลน์' => 'ร้าน e-commerce',
        'ร้านออนไลน์' => 'ร้าน e-commerce',
    ];

    private const LESSON = [
        'เมนู **สมัครเปิดร้าน**' => 'เมนู **เปิดร้าน e-commerce**',
        '**ร้านของฉัน**' => '**ร้าน e-commerce ของฉัน**',
        'ในหน้าร้านของฉัน' => 'ในหน้าร้าน e-commerce ของฉัน',
        'เปิดร้านค้าบนไทยพร้อม' => 'เปิดร้าน e-commerce บนไทยพร้อม',
    ];

    /** บทที่ตั้งใจเล่าว่าเดิมชื่ออะไร ต้องไม่ถูกแทนที่ */
    private const KEEP = ['ชื่อใหม่ของ "ตลาดสด"', 'เดิมชื่อตลาดสด'];

    /** หลักสูตรร้าน e-commerce ที่เปลี่ยนชื่อ: seed_key => ชื่อเดิม (แอดมินตั้งชื่อเองแล้ว = ไม่แตะ) */
    private const OLD_TITLES = [
        'seller-start' => 'เริ่มต้นเปิดร้านบน Thai Prompt',
        'seller-orders-money' => 'จัดการออเดอร์ เงิน และคะแนนร้าน',
        'seller-growth' => 'ร้านโตจริง: ราคา ลูกค้า และตัวเลข',
        'seller-tools' => 'เครื่องมือร้านค้า ใช้เป็นครบทุกหน้า',
    ];

    public function up(): void
    {
        $this->replace('fresh_market_settings', ['brand_name', 'welcome_message', 'ai_system_prompt'], self::MARKET);
        $this->replace('mobile_banners', ['title', 'subtitle', 'description'], self::MARKET);
        $this->replace('ai_bot_profiles', ['system_prompt'], self::MARKET);
        $this->replace('app_releases', ['release_notes_md'], self::MARKET);
        $this->replace('wallet_settings', ['label', 'description'], self::MARKET + self::SHOP);
        $this->replace('classroom_courses', ['title', 'description'], self::MARKET + self::SHOP);
        $this->replace('classroom_modules', ['title'], self::MARKET + self::SHOP);
        $this->replace('classroom_lessons', ['title', 'summary', 'content'], self::MARKET + self::SHOP + self::LESSON);
        $this->replace('classroom_questions', ['question', 'explanation'], self::MARKET + self::SHOP + self::LESSON);
        $this->replaceChoices();
        $this->spaceAfterShopName('wallet_settings', ['label', 'description']);
        $this->spaceAfterShopName('classroom_courses', ['title', 'description']);
        $this->spaceAfterShopName('classroom_modules', ['title']);
        $this->spaceAfterShopName('classroom_lessons', ['title', 'summary', 'content']);
        $this->spaceAfterShopName('classroom_questions', ['question', 'explanation']);

        // หมวดสินค้าของร้าน e-commerce: เป็นชนิดสินค้า ไม่ใช่ชื่อตลาด
        if (Schema::hasColumn('product_categories', 'slug')) {
            DB::table('product_categories')->where('slug', 'fresh-market')->where('name', 'ตลาดสด ของสด')->update(['name' => 'ผักและของสด']);
        }

        // แก้เฉพาะเมื่อค่าเริ่มต้นยังเป็นชื่อเดิม — ALTER ใน MySQL commit ทันที รันซ้ำแล้วต้องไม่มีผลอะไร
        $brand = collect(Schema::hasTable('fresh_market_settings') ? Schema::getColumns('fresh_market_settings') : [])->firstWhere('name', 'brand_name');
        if ($brand !== null && trim((string) $brand['default'], "'") !== 'ตลาดไทยพร้อม') {
            Schema::table('fresh_market_settings', function (Blueprint $table) {
                $table->string('brand_name')->default('ตลาดไทยพร้อม')->change();
            });
        }

        $this->splitLessons();
    }

    public function down(): void
    {
        // ไม่ย้อนกลับ — หลังแทนที่แล้วแยกไม่ได้ว่าแถวไหนเคยใช้ชื่อเดิม และไม่ลบบทเรียนที่มีคนเรียนแล้ว
    }

    /**
     * @param  array<int, string>  $columns
     * @param  array<string, string>  $pairs
     */
    private function replace(string $table, array $columns, array $pairs): void
    {
        foreach ($columns as $column) {
            if (! Schema::hasColumn($table, $column)) {
                continue;
            }

            foreach ($pairs as $old => $new) {
                $query = DB::table($table)->where($column, 'like', '%'.$old.'%');
                foreach (self::KEEP as $keep) {
                    $query->where($column, 'not like', '%'.$keep.'%');
                }
                $query->update([$column => DB::raw(sprintf(
                    'REPLACE(`%s`, %s, %s)',
                    $column,
                    DB::getPdo()->quote($old),
                    DB::getPdo()->quote($new)
                ))]);
            }
        }
    }

    /**
     * เดิมเขียนติดกันว่า "ร้านออนไลน์ยืนยัน" คำใหม่เป็นอังกฤษจึงต้องเว้นวรรคก่อนคำไทย
     *
     * @param  array<int, string>  $columns
     */
    private function spaceAfterShopName(string $table, array $columns): void
    {
        foreach ($columns as $column) {
            if (! Schema::hasColumn($table, $column)) {
                continue;
            }

            foreach (DB::table($table)->where($column, 'like', '%ร้าน e-commerce%')->pluck($column, 'id') as $id => $text) {
                $spaced = $this->spaced((string) $text);
                if ($spaced !== $text) {
                    DB::table($table)->where('id', $id)->update([$column => $spaced]);
                }
            }
        }
    }

    private function spaced(string $text): string
    {
        return preg_replace('/ร้าน e-commerce(?=\p{Thai})/u', 'ร้าน e-commerce ', $text) ?? $text;
    }

    /**
     * ตัวเลือกคำตอบเก็บเป็น JSON แบบ \uXXXX ค้นด้วย LIKE ไม่เจอ จึงแก้ทีละแถว
     */
    private function replaceChoices(): void
    {
        if (! Schema::hasColumn('classroom_questions', 'choices')) {
            return;
        }

        DB::table('classroom_questions')->select('id', 'choices')->orderBy('id')->each(function (object $row) {
            $choices = json_decode((string) $row->choices, true);
            if (! is_array($choices)) {
                return;
            }
            $renamed = array_map(fn ($c) => is_string($c) ? $this->spaced(strtr($c, self::MARKET + self::SHOP)) : $c, $choices);
            if ($renamed !== $choices) {
                DB::table('classroom_questions')->where('id', $row->id)->update(['choices' => json_encode($renamed)]);
            }
        });
    }

    private function splitLessons(): void
    {
        if (! Schema::hasColumn('classroom_courses', 'seed_key') || ! Schema::hasTable('classroom_modules')) {
            return;
        }

        try {
            $curricula = collect(ClassroomCurriculumSeeder::curricula())->keyBy('seed_key');
            foreach (self::OLD_TITLES as $seedKey => $oldTitle) {
                ClassroomCourse::query()->where('seed_key', $seedKey)->where('title', $oldTitle)->update([
                    'title' => $curricula[$seedKey]['title'],
                    'description' => $curricula[$seedKey]['description'],
                ]);
            }

            ClassroomCurriculumSeeder::addMissingLessons('seller-start', ['ร้าน e-commerce ต่างจากตลาดไทยพร้อมอย่างไร']);
            ClassroomCurriculumSeeder::addMissingLessons('seller-tools', ['ไลฟ์สดขายของ: เตรียมบนเว็บ ออกอากาศจากแอป', 'แบบฝึกหัด: ไลฟ์สด']);

            // เรื่องร้านตลาดย้ายไปหลักสูตรของตลาดไทยพร้อมแล้ว — ปิดไว้เฉย ๆ ไม่ลบ ความคืบหน้าเดิมจึงยังอยู่
            $tools = ClassroomCourse::query()->where('seed_key', 'seller-tools')->value('id');
            if ($tools !== null) {
                DB::table('classroom_lessons')->where('course_id', $tools)->where('title', 'หนึ่งวันของร้านตลาดไทยพร้อม')->update(['is_active' => false]);
                DB::table('classroom_questions')->where('course_id', $tools)->whereIn('question', [
                    'เมื่อร้านตลาดไทยพร้อมเปิดร้าน คนที่กดติดตามจะได้รับแจ้งเตือน',
                    'ร้านตลาดไทยพร้อมต้องยืนยันตัวตนก่อนจึงจะเริ่มขายได้',
                ])->update(['is_active' => false]);
            }

            // หลักสูตรที่มี seed_key แล้วถูกข้าม จึงเพิ่มเฉพาะ market-shop
            (new ClassroomCurriculumSeeder)->run();
        } catch (\Throwable $e) {
            Log::warning('แยกบทเรียนร้านสองแบบใน migration ล้มเหลว (non-blocking) — รัน php artisan db:seed --class=ClassroomCurriculumSeeder เองได้', [
                'error' => class_basename($e),
                'message' => mb_substr($e->getMessage(), 0, 300),
            ]);
        }
    }
};
