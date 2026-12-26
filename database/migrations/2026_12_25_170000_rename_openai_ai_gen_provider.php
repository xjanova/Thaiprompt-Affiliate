<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * เปลี่ยนชื่อผู้ให้บริการภาพ "OpenAI (DALL-E 3)" เป็น "OpenAI (gpt-image-2.6)"
 *
 * OpenAI ปิด DALL-E 3 ไปแล้วเมื่อ 12 พ.ค. 2026 และ deploy ไม่รัน AiGenSeeder ซ้ำ
 * จึงต้องแก้แถวเดิมที่นี่ — แตะเฉพาะแถวที่ยังเป็นชื่อเดิมจาก seeder (ชื่อที่แอดมินแก้เองคงไว้)
 */
return new class extends Migration
{
    private const OLD = [
        'name' => 'OpenAI (DALL-E 3)',
        'description' => 'เจนภาพด้วย DALL-E 3 และ gpt-image-1 จาก OpenAI - คุณภาพสูง เข้าใจ prompt ได้ดี',
    ];

    private const NEW = [
        'name' => 'OpenAI (gpt-image-2.6)',
        'description' => 'เจนภาพด้วย gpt-image-2.6 จาก OpenAI - คุณภาพสูง เข้าใจ prompt ได้ดี',
    ];

    public function up(): void
    {
        $this->replace(self::OLD, self::NEW);
    }

    public function down(): void
    {
        $this->replace(self::NEW, self::OLD);
    }

    private function replace(array $from, array $to): void
    {
        if (! Schema::hasTable('ai_gen_providers')) {
            return;
        }

        foreach ($from as $column => $value) {
            DB::table('ai_gen_providers')
                ->where('slug', 'openai')
                ->where($column, $value)
                ->update([$column => $to[$column]]);
        }
    }
};
