<?php

use App\Models\AiApiKey;
use App\Models\FortuneTellingSetting;
use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ย้ายคีย์ ElevenLabs เดิม (ตาราง settings คีย์เดียว) เข้า AI Key Pool เพื่อหมุนหลายบัญชีได้
 *
 * รันซ้ำได้: พูลมีคีย์เดียวกันอยู่แล้วไม่เพิ่มซ้ำ · ถอดรหัสไม่ได้ = ไม่แตะแถวเดิม
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings') || ! Schema::hasTable('ai_api_keys') || ! Schema::hasColumn('ai_api_keys', 'last_test_passed_at')) {
            return;
        }

        $secret = (new FortuneTellingSetting)->getElevenlabsApiKey();
        if ($secret === null) {
            return;
        }

        DB::transaction(function () use ($secret) {
            $exists = AiApiKey::forProvider('elevenlabs')->get()->contains(fn (AiApiKey $k) => $k->api_key === $secret);
            if (! $exists) {
                AiApiKey::create([
                    'name' => 'ElevenLabs หลัก',
                    'provider' => 'elevenlabs',
                    'api_key' => $secret,
                    'purpose' => 'tts',
                    'priority' => 50,
                    'is_active' => true,
                    // คีย์นี้ผ่านการทดสอบตอนบันทึกและใช้งานจริงอยู่แล้ว
                    'last_test_passed_at' => now(),
                    'last_test_message' => 'ย้ายมาจากหน้าเสียงตัวละคร',
                ]);
            }
            Setting::where('key', FortuneTellingSetting::ELEVENLABS_KEY_SETTING)->delete();
        });
    }

    /** คืนคีย์ที่สำคัญสุดกลับไปที่เดิม (โค้ดรุ่นก่อนรู้จักคีย์เดียว) — ไม่ลบคีย์ในพูล */
    public function down(): void
    {
        if (! Schema::hasTable('settings') || ! Schema::hasTable('ai_api_keys')) {
            return;
        }

        $key = AiApiKey::forProvider('elevenlabs')->where('is_active', true)->orderByDesc('priority')->orderBy('id')->first();
        if ($key) {
            Setting::set(FortuneTellingSetting::ELEVENLABS_KEY_SETTING, Crypt::encryptString($key->api_key), 'encrypted', 'fortune_voice');
        }
    }
};
