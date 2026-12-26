<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * 🤖 (2026-12-16) ให้บอท AI ของ LINE OA หลักตอบด้วย OpenAI gpt-6-luna
 *
 * gpt-6-luna = รุ่น Luna ล่าสุดตามเอกสาร OpenAI (ตรงกับ default ใน AiApiKey::MODELS_BY_PROVIDER)
 *
 * สิ่งที่ทำ (ข้อมูลอย่างเดียว ไม่แตะโครงตาราง):
 *   1. ให้มีแถว provider 'openai' และเปิดใช้งาน
 *   2. ให้มีแถวโมเดล openai / gpt-6-luna (ราคาต่อ 1K token: เข้า $0.0001 ออก $0.0005)
 *   3. ชี้บอทของ OA หลักไปที่ openai / gpt-6-luna
 *      เลือกบอทด้วยกติกาเดียวกับ AiBotProfile::mainLineOaBot()
 *      (LINE_MAIN_AI_BOT_ID ก่อน ไม่มีก็บอทของแอดมินที่เปิดอยู่ id น้อยสุด) — ไม่แตะบอทของสมาชิก
 *
 * ไม่มีคีย์ในไฟล์นี้: OpenAiService อ่านคีย์จาก config ของ provider → pool คีย์ (ai_api_keys) → OPENAI_API_KEY
 */
return new class extends Migration
{
    private const MODEL = 'gpt-6-luna';

    public function up(): void
    {
        if (! Schema::hasTable('ai_providers') || ! Schema::hasTable('ai_models') || ! Schema::hasTable('ai_bot_profiles')) {
            return;
        }

        // หาบอทของ OA หลักก่อน — ไม่มีบอท (เช่น ฐานข้อมูลใหม่/ตอนรันเทสต์) ก็ไม่ต้องแตะอะไรเลย
        //   ปล่อยให้ seeder สร้าง provider/โมเดลตามปกติ และไม่ชนกับ unique(name) ของ ai_providers
        $botId = $this->mainBotId();
        if (! $botId) {
            Log::info('Migration gpt-6-luna: ไม่พบบอท AI ของ OA หลัก (บอทของแอดมินที่เปิดอยู่) — ข้าม');

            return;
        }

        $now = now();

        // 1) provider openai
        $providerId = DB::table('ai_providers')->where('name', 'openai')->value('id');
        if (! $providerId) {
            $providerId = DB::table('ai_providers')->insertGetId([
                'name' => 'openai',
                'display_name' => 'OpenAI',
                'provider_type' => 'cloud',
                'api_endpoint' => 'https://api.openai.com/v1',
                'is_active' => true,
                'is_available' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            DB::table('ai_providers')->where('id', $providerId)->update([
                'is_active' => true,
                'is_available' => true,
                'updated_at' => $now,
            ]);
        }

        // 2) โมเดล gpt-6-luna
        $modelData = [
            'display_name' => 'GPT-6 Luna',
            'description' => 'รุ่น Luna ล่าสุดของ OpenAI — เร็วและถูก ใช้ตอบแชท LINE OA',
            'context_window' => 1050000,
            'max_output_tokens' => 128000,
            'is_active' => true,
            'pricing' => json_encode(['input' => 0.0001, 'output' => 0.0005]),
            'updated_at' => $now,
        ];

        $modelId = DB::table('ai_models')
            ->where('provider_id', $providerId)
            ->where('model_identifier', self::MODEL)
            ->value('id');

        if ($modelId) {
            DB::table('ai_models')->where('id', $modelId)->update($modelData);
        } else {
            $modelId = DB::table('ai_models')->insertGetId(array_merge($modelData, [
                'provider_id' => $providerId,
                'model_identifier' => self::MODEL,
                'created_at' => $now,
            ]));
        }

        // 3) ชี้บอทของ OA หลัก
        $before = DB::table('ai_bot_profiles')->where('id', $botId)->first(['provider_id', 'model_id']);

        DB::table('ai_bot_profiles')->where('id', $botId)->update([
            'provider_id' => $providerId,
            'model_id' => $modelId,
            'updated_at' => $now,
        ]);

        Log::info('Migration gpt-6-luna: ชี้บอท OA หลักไปที่ openai/gpt-6-luna แล้ว', [
            'bot_id' => $botId,
            'old_provider_id' => $before->provider_id ?? null,
            'old_model_id' => $before->model_id ?? null,
        ]);
    }

    public function down(): void
    {
        // ไม่ย้อนกลับอัตโนมัติ — ค่าเดิมอยู่ใน log ของ up() ถ้าต้องการย้อนให้ตั้งในหน้าแอดมิน
        Log::info('Migration gpt-6-luna: down() ไม่ย้อนการตั้งค่าบอท');
    }

    /**
     * กติกาเดียวกับ AiBotProfile::mainLineOaBot() แต่เขียนด้วย query builder
     * (migration ไม่ควรพึ่ง model ที่อาจเปลี่ยนในอนาคต)
     */
    private function mainBotId(): ?int
    {
        $base = fn () => DB::table('ai_bot_profiles')
            ->where('ai_bot_profiles.is_active', true)
            ->when(Schema::hasColumn('ai_bot_profiles', 'deleted_at'), fn ($q) => $q->whereNull('ai_bot_profiles.deleted_at'));

        $configuredId = config('services.line.main_ai_bot_id');
        if (! empty($configuredId)) {
            $id = $base()->where('ai_bot_profiles.id', (int) $configuredId)->value('ai_bot_profiles.id');
            if ($id) {
                return (int) $id;
            }
        }

        if (! Schema::hasTable('users')) {
            return null;
        }

        $id = $base()
            ->join('users', 'users.id', '=', 'ai_bot_profiles.owner_id')
            ->where(function ($q) {
                $q->where('users.is_super_admin', true)
                    ->orWhere('users.role', 'admin');
            })
            ->orderBy('ai_bot_profiles.id')
            ->value('ai_bot_profiles.id');

        return $id ? (int) $id : null;
    }
};
