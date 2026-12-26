<?php

namespace Tests\Unit\FreshMarketBot;

use App\Services\FreshMarketBot\MaleVoice;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * 🧔 พี่ตลาดพูดเป็นผู้ชายเสมอ — ตัวแปลงเสียง + ข้อความตายตัวในโค้ดบอต
 */
class PhiTaladVoiceTest extends TestCase
{
    public static function femaleLines(): array
    {
        return [
            ['สวัสดีค่ะ', 'สวัสดีครับ'],
            ['มีอะไรให้ช่วยไหมคะ?', 'มีอะไรให้ช่วยไหมครับ?'],
            ['ลองใหม่นะคะ 😊', 'ลองใหม่นะครับ 😊'],
            ['สนใจไหมคะกดปุ่มได้เลยค่ะ', 'สนใจไหมครับกดปุ่มได้เลยครับ'],
            ['ดิฉันช่วยหาให้ค่ะ', 'ผมช่วยหาให้ครับ'],
            ['ขอบคุณค่า', 'ขอบคุณครับ'],
            ['ได้เลยค่าาา', 'ได้เลยครับ'],
            ['ได้ค๊ะ', 'ได้ครับ'],
            ['ได้ครับ/ค่ะ', 'ได้ครับ'],
            ['หนูช่วยดูให้ค่ะ', 'ผมช่วยดูให้ครับ'],
            ['น้องตลาดยินดีช่วยค่ะ', 'พี่ตลาดยินดีช่วยครับ'],
            ['พี่ตลาดเป็นผู้หญิงค่ะ', 'พี่ตลาดเป็นผู้ชายครับ'],
        ];
    }

    #[DataProvider('femaleLines')]
    public function test_female_words_become_male(string $in, string $out): void
    {
        $this->assertSame($out, MaleVoice::guard($in));
        $this->assertFalse(MaleVoice::hasFemaleVoice($out));
    }

    /** คำที่มี "คะ" หรือ "ค่า" อยู่ข้างในแต่ไม่ใช่หางเสียง ห้ามเพี้ยน */
    public function test_ordinary_words_are_untouched(): void
    {
        foreach ([
            'คะน้า 20 บาท ได้คะแนนสะสม', 'ค่าส่ง 10 บาท ค่าธรรมเนียม ค่า GP', 'ร้านค้าและลูกค้า สินค้า', 'ขอบคุณลูกค้าทุกท่านครับ',
            'หนูนาผัดเผ็ด', 'ฉันทะ', 'คุ้มค่ามากครับ', 'ไหนคะน้าไหนกวางตุ้ง', 'แล้วคะแนนล่ะครับ', 'มูลค่า 100 บาท', 'ของมีค่า',
        ] as $text) {
            $this->assertSame($text, MaleVoice::guard($text));
        }
    }

    public function test_blunt_ai_answer_gets_a_polite_male_ending(): void
    {
        $this->assertSame('ร้านเปิดแล้วครับ 😊', MaleVoice::speak('ร้านเปิดแล้ว 😊'));
        $this->assertSame("ลองแบบนี้ครับ:\n1. ถ่ายรูปสวย", MaleVoice::speak("ลองแบบนี้:\n1. ถ่ายรูปสวย"));
        $this->assertSame('ผมช่วยได้ครับ', MaleVoice::speak('ผมช่วยได้ครับ'));
        $this->assertSame('', MaleVoice::speak(''));
        $this->assertSame('OK 👍', MaleVoice::speak('OK 👍'));
    }

    /** ข้อความตายตัวทุกบรรทัดของบอต (ไม่นับคอมเมนต์และคำที่รับจากลูกค้า) */
    public function test_no_fixed_bot_message_speaks_as_a_woman(): void
    {
        $root = dirname(__DIR__, 3);
        $files = array_merge([
            $root.'/app/Services/FreshMarketChannelManager.php',
            $root.'/app/Services/FreshMarketAIService.php',
            $root.'/app/Services/FreshMarketLineService.php',
            $root.'/app/Http/Controllers/FreshMarketWebhookController.php',
            $root.'/app/Models/FreshMarketSetting.php',
            $root.'/database/seeders/FreshMarketSeeder.php',
        ], array_diff((array) glob($root.'/app/Services/FreshMarketBot/*.php'), [
            // รายการคำที่ต้องรับจากลูกค้า/ตัวแปลงเอง
            $root.'/app/Services/FreshMarketBot/MaleVoice.php',
            $root.'/app/Services/FreshMarketBot/MarketIntent.php',
        ]));

        $strings = 0;
        foreach ($files as $file) {
            foreach (token_get_all((string) file_get_contents($file)) as $token) {
                if (! is_array($token) || ! in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
                    continue;
                }
                $strings++;
                // คำทักของลูกค้า และรายการหางเสียงที่บอตต้องอ่านออก
                if ($token[1] === "'สวัสดีค่ะ'" || str_contains($token[1], '(?:ค่ะ|คะ่|คะ|ค่า|')) {
                    continue;
                }
                $this->assertFalse(MaleVoice::hasFemaleVoice($token[1]), basename($file).":{$token[2]} ยังพูดเป็นผู้หญิง: {$token[1]}");
            }
        }
        $this->assertGreaterThan(500, $strings);
    }
}
