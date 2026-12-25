<?php

namespace App\Support;

/**
 * 🖼️ รุ่นภาพของ OpenAI ที่ระบบใช้ — จุดเดียวที่ต้องแก้เมื่อ OpenAI ออกรุ่นใหม่หรือปิดรุ่นเก่า
 *
 * ทำไมต้องมี: ชื่อรุ่นถูกบันทึกไว้ในตั้งค่าและในแคมเปญ พอ OpenAI ปิดรุ่นนั้น ภาพจะล้มทุกโพสต์เงียบๆ
 * ค่าที่บันทึกไว้จึงต้องผ่าน resolve() ก่อนยิงเสมอ (รุ่นที่ปิดแล้ว → รุ่นที่ใช้ได้)
 *
 * ที่มา (อ่าน 2026-12-25):
 *   - วันปิดรุ่น: https://developers.openai.com/api/docs/deprecations
 *   - พารามิเตอร์และราคา: https://developers.openai.com/api/docs/guides/image-generation
 *   - ลองสร้างภาพจริงด้วยคีย์ prod แล้ว (sunburst, 1024x1024, medium): 28 วินาที ใช้ 1,449 token ภาพ = $0.0435
 *     ส่วน flare เห็นแค่ใน GET /v1/models ยังไม่ได้ลองสร้างภาพจริง
 */
final class OpenAiImageModels
{
    public const SUNBURST = 'gpt-image-2.6-sunburst';

    public const FLARE = 'gpt-image-2.6-flare';

    public const DEFAULT = self::SUNBURST;

    /**
     * รุ่นที่ให้แอดมินเลือก — สองรุ่นนี้ราคาเท่ากัน ต่างกันที่ความละเอียดกับความเร็ว
     * ราคาในป้าย = ภาพ 1024x1024 คุณภาพ medium (ราว 0.043 ดอลลาร์)
     */
    public const MODELS = [
        self::SUNBURST => 'gpt-image-2.6-sunburst (ละเอียด แนะนำ) 💰 ราว $0.04/ภาพ',
        self::FLARE => 'gpt-image-2.6-flare (เร็วกว่า) 💰 ราว $0.04/ภาพ',
    ];

    /** รุ่นที่ OpenAI ปิดแล้วหรือมีกำหนดปิด → รุ่นที่ใช้แทน */
    public const RETIRED = [
        'gpt-image-2' => self::SUNBURST,        // ปิด 10 ก.พ. 2027
        'gpt-image-1.5' => self::SUNBURST,      // ปิดแล้ว 1 ธ.ค. 2026
        'gpt-image-1-mini' => self::FLARE,      // ปิดแล้ว 1 ธ.ค. 2026
        'chatgpt-image-latest' => self::SUNBURST, // ปิดแล้ว 1 ธ.ค. 2026
        'gpt-image-1' => self::SUNBURST,        // ปิดแล้ว 23 ต.ค. 2026
        'dall-e-3' => self::SUNBURST,           // ปิดแล้ว 12 พ.ค. 2026
        'dall-e-2' => self::SUNBURST,           // ปิดแล้ว 12 พ.ค. 2026
    ];

    /** ระบุเองเสมอ ไม่ปล่อยเป็น auto — auto ให้โมเดลเลือกคุณภาพเอง ต้นทุนต่อภาพจะคาดเดาไม่ได้ */
    public const DEFAULT_QUALITY = 'medium';

    /** xhigh/max มีจริงแต่แพงกว่า medium 2-5 เท่า จึงไม่เปิดให้ใช้ */
    private const QUALITIES = ['low', 'medium', 'high'];

    private const DEFAULT_SIZE = '1024x1024';

    /**
     * ขนาดที่ระบบใช้ — ทุกค่าผ่านกติกาของรุ่น 2.6 แล้ว
     * (ด้านละไม่เกิน 3840 และหาร 16 ลงตัว · สัดส่วนไม่เกิน 3:1 · รวม 655,360 ถึง 8,294,400 พิกเซล)
     */
    private const SIZES = ['1024x1024', '1536x1024', '1024x1536', '1024x768', '768x1024', '1792x1024', '1024x1792'];

    /** รุ่นที่ปิดแล้ว → รุ่นแทน · ค่าอื่นคืนตามเดิม (ใช้ตอนแสดงค่าที่บันทึกไว้) */
    public static function replacementFor(string $model): string
    {
        return self::RETIRED[$model] ?? $model;
    }

    /** ชื่อรุ่นที่ยิงได้จริงเสมอ — ค่าว่างหรือค่าที่ไม่รู้จักได้รุ่นเริ่มต้น */
    public static function resolve(?string $model): string
    {
        $model = self::replacementFor(trim((string) $model));

        return isset(self::MODELS[$model]) ? $model : self::DEFAULT;
    }

    /**
     * body ของ POST /v1/images/generations
     *
     * ⚠️ ห้ามเพิ่ม response_format หรือ style — เป็นของ DALL-E เท่านั้น รุ่น gpt-image ตีกลับ 400
     *    (ผลลัพธ์เป็น b64_json อยู่แล้ว)
     *
     * @return array{model: string, prompt: string, n: int, size: string, quality: string}
     */
    public static function body(?string $model, string $prompt, int $count = 1, ?string $size = null, ?string $quality = null): array
    {
        return [
            'model' => self::resolve($model),
            'prompt' => $prompt,
            'n' => max(1, $count),
            'size' => in_array($size, self::SIZES, true) ? $size : self::DEFAULT_SIZE,
            'quality' => in_array($quality, self::QUALITIES, true) ? $quality : self::DEFAULT_QUALITY,
        ];
    }
}
