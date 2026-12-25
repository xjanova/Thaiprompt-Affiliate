<?php

namespace App\Services\AiGen;

use App\Support\OpenAiImageModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * OpenAI Provider (gpt-image-2.6)
 *
 * เชื่อมต่อ OpenAI API สำหรับเจนภาพ — รายชื่อรุ่นและ body อยู่ที่ OpenAiImageModels
 *
 * @see https://developers.openai.com/api/docs/guides/image-generation
 */
class OpenaiProvider extends BaseAiGenProvider
{
    /**
     * โมเดลที่รองรับ (หน้าแคมเปญอ่านรายชื่อจาก const นี้)
     */
    protected const MODELS = OpenAiImageModels::MODELS;

    /**
     * เจนภาพด้วย OpenAI API
     */
    public function generateImage(string $prompt, array $parameters = []): array
    {
        $apiKey = $this->getConfig('api_key');
        $baseUrl = $this->getConfig('api_endpoint', 'https://api.openai.com/v1');

        if (! $apiKey) {
            return ['success' => false, 'error' => 'OpenAI API key ยังไม่ได้ตั้งค่า'];
        }

        $data = OpenAiImageModels::body(
            $parameters['model'] ?? null,
            $prompt,
            min((int) ($parameters['num_images'] ?? 1), 4),
            $parameters['size'] ?? null,
            $parameters['quality'] ?? null,
        );

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer '.$apiKey,
                'Content-Type' => 'application/json',
            ])->timeout(120)->post($baseUrl.'/images/generations', $data);

            if (! $response->successful()) {
                $errorBody = $response->json();

                return ['success' => false, 'error' => 'OpenAI error: '.($errorBody['error']['message'] ?? $response->body())];
            }

            $result = $response->json();
            $images = [];

            if (isset($result['data']) && is_array($result['data'])) {
                foreach ($result['data'] as $index => $imageData) {
                    $saved = $this->saveBase64Image($imageData['b64_json'] ?? '', 'openai', $index);
                    if ($saved) {
                        $images[] = ['url' => $saved['url'], 'thumbnail' => $saved['url']];
                    }
                }
            }

            if (empty($images)) {
                return ['success' => false, 'error' => 'ไม่ได้รับภาพจาก OpenAI'];
            }

            return [
                'success' => true,
                'generation_id' => $result['created'] ?? Str::uuid()->toString(),
                'status' => 'completed',
                'images' => $images,
                'data' => ['model' => $data['model'], 'provider' => 'openai', 'images' => $images],
            ];
        } catch (\Exception $e) {
            return ['success' => false, 'error' => 'OpenAI request failed: '.$e->getMessage()];
        }
    }

    public function generateVideo(string $prompt, array $parameters = []): array
    {
        return ['success' => false, 'error' => 'OpenAI ไม่รองรับการสร้างวิดีโอ'];
    }

    public function checkStatus(string $generationId): array
    {
        return ['success' => true, 'status' => 'completed', 'data' => ['id' => $generationId, 'status' => 'completed']];
    }

    public function getResult(string $generationId): array
    {
        return $this->checkStatus($generationId);
    }

    public function isConfigured(): bool
    {
        return ! empty($this->getConfig('api_key'));
    }

    public function testConnection(): array
    {
        $apiKey = $this->getConfig('api_key');
        if (! $apiKey) {
            return ['success' => false, 'message' => 'API key ยังไม่ได้ตั้งค่า'];
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer '.$apiKey,
            ])->timeout(15)->get('https://api.openai.com/v1/models');

            return [
                'success' => $response->successful(),
                'message' => $response->successful() ? 'เชื่อมต่อ OpenAI สำเร็จ' : 'เชื่อมต่อล้มเหลว: '.$response->body(),
            ];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => 'เชื่อมต่อล้มเหลว: '.$e->getMessage()];
        }
    }

    protected function saveBase64Image(string $base64Data, string $providerName, int $index = 0): ?array
    {
        if (empty($base64Data)) {
            return null;
        }

        try {
            $imageData = base64_decode($base64Data);
            $filename = $providerName.'_'.date('Ymd_His').'_'.$index.'_'.Str::random(8).'.png';
            $path = 'ai-gen/'.$providerName.'/'.date('Y/m').'/'.$filename;
            Storage::disk('public')->put($path, $imageData);

            return ['url' => Storage::disk('public')->url($path), 'path' => $path, 'filename' => $filename];
        } catch (\Exception $e) {
            return null;
        }
    }
}
