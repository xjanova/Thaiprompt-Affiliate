<?php

namespace Tests\Unit\Support;

use App\Support\OpenAiImageModels;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * รุ่นภาพ OpenAI: รุ่นที่ปิดแล้วต้องได้รุ่นที่ใช้ได้ และ body ต้องมีเฉพาะพารามิเตอร์ที่รุ่น 2.6 รับ
 */
class OpenAiImageModelsTest extends TestCase
{
    /** @return array<string, array{0: string|null, 1: string}> */
    public static function savedModels(): array
    {
        return [
            'gpt-image-2' => ['gpt-image-2', 'gpt-image-2.6-sunburst'],
            'gpt-image-1.5' => ['gpt-image-1.5', 'gpt-image-2.6-sunburst'],
            'gpt-image-1' => ['gpt-image-1', 'gpt-image-2.6-sunburst'],
            'gpt-image-1-mini' => ['gpt-image-1-mini', 'gpt-image-2.6-flare'],
            'dall-e-3' => ['dall-e-3', 'gpt-image-2.6-sunburst'],
            'รุ่นใหม่คงเดิม' => ['gpt-image-2.6-flare', 'gpt-image-2.6-flare'],
            'ค่าว่าง' => ['', 'gpt-image-2.6-sunburst'],
            'ไม่เคยตั้ง' => [null, 'gpt-image-2.6-sunburst'],
            'รุ่นของค่ายอื่น' => ['flux', 'gpt-image-2.6-sunburst'],
        ];
    }

    #[DataProvider('savedModels')]
    public function test_saved_model_resolves_to_a_working_model(?string $saved, string $expected): void
    {
        $this->assertSame($expected, OpenAiImageModels::resolve($saved));
        $this->assertSame($expected, OpenAiImageModels::body($saved, 'x')['model']);
    }

    public function test_retired_models_are_not_offered_and_point_to_offered_ones(): void
    {
        $this->assertSame([], array_intersect_key(OpenAiImageModels::RETIRED, OpenAiImageModels::MODELS));
        foreach (OpenAiImageModels::RETIRED as $replacement) {
            $this->assertArrayHasKey($replacement, OpenAiImageModels::MODELS);
        }
    }

    public function test_body_has_only_parameters_the_new_models_accept(): void
    {
        foreach (array_keys(OpenAiImageModels::MODELS) as $model) {
            $this->assertSame([
                'model' => $model,
                'prompt' => 'lotus',
                'n' => 1,
                'size' => '1024x1024',
                'quality' => 'medium',
            ], OpenAiImageModels::body($model, 'lotus'));
        }
    }

    public function test_old_dalle_quality_and_unknown_size_fall_back_to_safe_values(): void
    {
        foreach (['standard', 'hd', 'max', null] as $quality) {
            $this->assertSame('medium', OpenAiImageModels::body(null, 'x', quality: $quality)['quality']);
        }
        $this->assertSame('high', OpenAiImageModels::body(null, 'x', quality: 'high')['quality']);
        $this->assertSame('1024x1024', OpenAiImageModels::body(null, 'x', size: '512x512')['size']);
        $this->assertSame(1, OpenAiImageModels::body(null, 'x', 0)['n']);
    }

    /** กติกาขนาดจากเอกสาร OpenAI — ขนาดที่ระบบส่งต้องไม่โดนตีกลับ 400 */
    public function test_every_size_we_send_follows_the_documented_rules(): void
    {
        foreach (['1024x1024', '1536x1024', '1024x1536', '1024x768', '768x1024', '1792x1024', '1024x1792'] as $size) {
            $this->assertSame($size, OpenAiImageModels::body(null, 'x', size: $size)['size']);

            [$w, $h] = array_map('intval', explode('x', $size));
            $this->assertSame([0, 0], [$w % 16, $h % 16], $size);
            $this->assertLessThanOrEqual(3840, max($w, $h), $size);
            $this->assertLessThanOrEqual(3, max($w, $h) / min($w, $h), $size);
            $this->assertGreaterThanOrEqual(655360, $w * $h, $size);
            $this->assertLessThanOrEqual(8294400, $w * $h, $size);
        }
    }
}
