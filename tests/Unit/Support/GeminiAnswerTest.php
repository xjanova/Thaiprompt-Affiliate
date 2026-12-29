<?php

namespace Tests\Unit\Support;

use App\Support\GeminiAnswer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * คำตอบ Gemini ที่แบ่งมาหลายชิ้นต้องถึงลูกค้าครบ
 */
class GeminiAnswerTest extends TestCase
{
    #[DataProvider('answers')]
    public function test_reads_the_whole_answer(mixed $data, string $expected): void
    {
        $this->assertSame($expected, GeminiAnswer::text($data));
    }

    /** @return array<string, array{0: mixed, 1: string}> */
    public static function answers(): array
    {
        $wrap = fn (mixed $parts): array => ['candidates' => [['content' => ['parts' => $parts]]]];

        return [
            'ชิ้นเดียว' => [$wrap([['text' => 'ได้ค่ะ']]), 'ได้ค่ะ'],
            'หลายชิ้น' => [$wrap([['text' => 'การเปิดร้าน e'], ['text' => '-commerce'], ['text' => '', 'thoughtSignature' => 'x']]), 'การเปิดร้าน e-commerce'],
            'ความคิดของโมเดลไม่ใช่คำตอบ' => [$wrap([['text' => 'คิดในใจ', 'thought' => true], ['text' => 'ได้ค่ะ']]), 'ได้ค่ะ'],
            'มีชิ้นที่ไม่ใช่ข้อความ' => [$wrap([['functionCall' => ['name' => 'x']], ['text' => 'ได้ค่ะ']]), 'ได้ค่ะ'],
            'ไม่มีชิ้นเลย' => [['candidates' => [['finishReason' => 'SAFETY']]], ''],
            'ถูกบล็อกทั้งคำถาม' => [['promptFeedback' => ['blockReason' => 'SAFETY']], ''],
            'ตอบกลับไม่ใช่ JSON' => [null, ''],
        ];
    }
}
