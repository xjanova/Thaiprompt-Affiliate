<?php

namespace Tests\Unit;

use App\Services\Kyc\KycImageConverter;
use App\Services\Kyc\KycImageTooLargeException;
use Intervention\Image\Interfaces\ImageInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Tests\Concerns\MakesKycPhotos;

/**
 * 🐛 (2026-12-24) รูป KYC จากกล้องมือถือต้องไม่ทำให้หน่วยความจำหมดที่ memory_limit 256M เท่า production
 *
 * แยกโปรเซสทุกเคส — ถ้าโค้ดถอยหลัง fatal จะล้มเฉพาะเคสนั้น ไม่พาทั้งชุดเทสต์ล้ม
 */
#[RunTestsInSeparateProcesses]
class KycImageConverterTest extends TestCase
{
    use MakesKycPhotos;

    /**
     * @return array<string, array{0: int, 1: int, 2: int, 3: int, 4: int}> กว้าง, สูง, EXIF orientation, กว้าง/สูงที่คาดหวัง
     */
    public static function photos(): array
    {
        return [
            '16MP หมุน (เคสที่ล้มจริง)' => [4624, 3472, 6, 1802, 2400],
            '48MP หมุน' => [8000, 6000, 6, 1800, 2400],
        ];
    }

    #[DataProvider('photos')]
    public function test_large_photo_is_processed_at_256m(int $width, int $height, int $orientation, int $expectedWidth, int $expectedHeight): void
    {
        $photo = $this->kycPhoto($width, $height, $orientation);
        ini_set('memory_limit', '256M');

        $converter = new KycImageConverter;
        $webp = $converter->process($photo, KycImageConverter::MAX_EDGE, fn (ImageInterface $image): string => (string) $image->toWebp(90));

        $size = getimagesizefromstring($webp);
        $this->assertSame([$expectedWidth, $expectedHeight], [$size[0], $size[1]]);
        // เพดานที่ยกชั่วคราวต้องกลับเป็นค่าเดิม
        $this->assertSame('256M', ini_get('memory_limit'));
    }

    public function test_orientation_is_applied_and_small_photo_is_not_enlarged(): void
    {
        // แถบแดงด้านซ้ายของไฟล์ + orientation 6 (หมุนตามเข็ม 90°) → แถบแดงต้องอยู่ด้านบน
        $photo = $this->kycPhoto(800, 600, 6);

        $png = (new KycImageConverter)->process($photo, KycImageConverter::MAX_EDGE, fn (ImageInterface $image): string => (string) $image->toPng());

        $image = imagecreatefromstring($png);
        $this->assertSame([600, 800], [imagesx($image), imagesy($image)]);
        $top = imagecolorsforindex($image, imagecolorat($image, 300, 20));
        $bottom = imagecolorsforindex($image, imagecolorat($image, 300, 780));
        $this->assertGreaterThan(200, $top['red']);
        $this->assertLessThan(80, $bottom['red']);
    }

    public function test_photo_over_pixel_limit_is_refused_before_decoding(): void
    {
        $this->expectException(KycImageTooLargeException::class);

        (new KycImageConverter)->process($this->hugePngHeader(), KycImageConverter::MAX_EDGE, fn (): string => '');
    }

    public function test_photo_is_refused_when_memory_cannot_be_reserved(): void
    {
        $photo = $this->kycPhoto(4624, 3472);
        // หน่วยความจำของคำขอถูกใช้ไปมากแล้ว ยกถึงเพดานสูงสุดก็ยังไม่พอ → ต้องปฏิเสธ ไม่ใช่ลองเปิดแล้ว fatal
        ini_set('memory_limit', '500M');
        $used = str_repeat('x', 400 * 1024 * 1024);

        try {
            (new KycImageConverter)->process($photo, KycImageConverter::MAX_EDGE, fn (): string => '');
            $this->fail('ต้องปฏิเสธรูป');
        } catch (KycImageTooLargeException $e) {
            $this->assertStringContainsString('ความละเอียดสูงเกินไป', $e->getMessage());
        }

        $this->assertSame('500M', ini_get('memory_limit'));
        unset($used);
    }
}
