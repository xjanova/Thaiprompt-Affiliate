<?php

namespace App\Services\AI;

use App\Models\AiProvider;
use App\Services\AiApiKeyPoolService;
use Illuminate\Support\Facades\Log;

/**
 * หา API key และ endpoint ของ provider ที่บอท AI (AiBotProfile) ใช้
 *
 * 🩹 (2026-12-16) เดิม BaseAiService อ่าน key จาก config['api_key'] แต่ EmbeddingService
 *   อ่านจาก $provider->api_key ซึ่งไม่มีคอลัมน์นี้ในตาราง ai_providers → embedding ได้ key ว่าง
 *   → คลังความรู้ (RAG) ค้นไม่เจออะไรเลยแบบเงียบๆ
 *   รวมที่อ่าน key ไว้ที่เดียวเพื่อให้ทั้งแชทและ embedding ใช้ key ชุดเดียวกัน
 *
 * ลำดับการหา key:
 *   1. config['api_key'] ของ provider (ตั้งจากหน้าแอดมินจัดการ AI Provider)
 *   2. Pool คีย์ AI (ai_api_keys) ของ provider นั้น — purpose 'chat'
 *   3. ค่าใน config/services.php เช่น services.openai.api_key (OPENAI_API_KEY ใน .env)
 */
class ProviderCredentials
{
    /**
     * endpoint ค่าเริ่มต้นเมื่อ provider ไม่ได้ตั้ง api_endpoint ไว้
     */
    private const DEFAULT_ENDPOINTS = [
        'openai' => 'https://api.openai.com/v1',
        'anthropic' => 'https://api.anthropic.com/v1',
    ];

    public static function apiKey(AiProvider $provider): string
    {
        $config = is_array($provider->config) ? $provider->config : [];
        if (! empty($config['api_key'])) {
            return (string) $config['api_key'];
        }

        $name = (string) $provider->name;

        try {
            $poolKey = app(AiApiKeyPoolService::class)->getApiKey($name, 'chat');
            if (! empty($poolKey)) {
                return (string) $poolKey;
            }
        } catch (\Throwable $e) {
            // pool ใช้ไม่ได้ (เช่น ยังไม่มีตาราง) → ไปลองค่าใน config ต่อ ไม่ให้แชทล้ม
            Log::warning('ProviderCredentials: อ่าน key จาก pool ไม่ได้', [
                'provider' => $name,
                'error' => $e->getMessage(),
            ]);
        }

        return (string) (config("services.{$name}.api_key") ?? '');
    }

    public static function endpoint(AiProvider $provider): string
    {
        $endpoint = trim((string) ($provider->api_endpoint ?? ''));
        if ($endpoint === '') {
            $endpoint = self::DEFAULT_ENDPOINTS[(string) $provider->name] ?? '';
        }

        return rtrim($endpoint, '/');
    }
}
