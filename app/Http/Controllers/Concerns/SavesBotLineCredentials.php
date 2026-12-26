<?php

namespace App\Http\Controllers\Concerns;

use App\Models\AiBotProfile;
use App\Models\ChatbotPlatformIntegration;
use Illuminate\Http\Request;

/**
 * 🔐 ช่องเชื่อม LINE OA ในฟอร์มบอท (ใช้ร่วมกันทั้งฟอร์มสมาชิกและฟอร์มแอดมิน)
 *
 * บันทึกลง chatbot_platform_integrations ที่เดียวกับ API เชื่อมต่อแพลตฟอร์ม โมเดลเข้ารหัสค่าลับให้เอง
 * ค่าลับไม่ถูกพิมพ์กลับลงหน้า: เว้นว่าง = ใช้ค่าเดิม · ติ๊ก clear_line_credentials = ลบทิ้ง
 */
trait SavesBotLineCredentials
{
    /** ชื่อช่องในฟอร์ม => คอลัมน์ใน chatbot_platform_integrations */
    private const LINE_FIELDS = [
        'line_oa_channel_id' => 'line_channel_id',
        'line_oa_channel_secret' => 'line_channel_secret',
        'line_oa_access_token' => 'line_channel_access_token',
    ];

    /**
     * กฎตรวจช่อง LINE — ไม่กรอกเลยก็ได้ แต่ถ้ากรอกต้องครบทั้งชุด
     */
    private function lineCredentialRules(Request $request, ?AiBotProfile $bot = null): array
    {
        if ($request->boolean('clear_line_credentials') || ! $request->hasAny(array_keys(self::LINE_FIELDS))) {
            return [];
        }

        $saved = $bot?->lineIntegration;
        $required = $saved || $request->anyFilled(array_keys(self::LINE_FIELDS));
        // เปลี่ยนไปใช้ Channel อื่น = ค่าลับเดิมใช้ไม่ได้แล้ว ต้องกรอกใหม่
        $sameChannel = $saved && $request->input('line_oa_channel_id') === $saved->line_channel_id;

        $rules = [];
        foreach (self::LINE_FIELDS as $field => $column) {
            $keepsOld = $field !== 'line_oa_channel_id' && $sameChannel && filled($saved->{$column});
            $rules[$field] = [$required && ! $keepsOld ? 'required' : 'nullable', 'string', 'max:'.($field === 'line_oa_access_token' ? 1000 : 255)];
        }

        return $rules;
    }

    private function lineCredentialMessages(): array
    {
        return [
            'line_oa_channel_id.required' => 'กรุณากรอก LINE Channel ID (ถ้าไม่ต้องการเชื่อม LINE แล้ว ให้ติ๊กลบค่าที่บันทึกไว้)',
            'line_oa_channel_secret.required' => 'กรุณากรอก LINE Channel Secret ของ Channel นี้',
            'line_oa_access_token.required' => 'กรุณากรอก LINE Channel Access Token ของ Channel นี้',
        ];
    }

    /**
     * บันทึกหรือลบค่าเชื่อม LINE OA — เรียกหลัง validate ด้วย lineCredentialRules() แล้วเท่านั้น
     */
    private function saveLineCredentials(Request $request, AiBotProfile $bot): void
    {
        $line = $bot->lineIntegration;

        if ($request->boolean('clear_line_credentials')) {
            // ลบแบบ soft delete แถวยังอยู่ จึงต้องล้างค่าลับออกด้วย
            $line?->update(['line_channel_secret' => null, 'line_channel_access_token' => null]);
            $line?->delete();
            $bot->unsetRelation('lineIntegration');

            return;
        }

        if (! $request->filled('line_oa_channel_id')) {
            return;
        }

        $line ??= new ChatbotPlatformIntegration([
            'bot_profile_id' => $bot->id,
            'platform_type' => 'line',
            'is_active' => true,
        ]);

        foreach (self::LINE_FIELDS as $field => $column) {
            if ($request->filled($field)) {
                $line->{$column} = $request->input($field);
            }
        }

        if ($line->isDirty()) {
            $line->save();
            $line->markAsConnected();
        }

        $bot->setRelation('lineIntegration', $line);
    }
}
