<?php

namespace Tests\Unit;

use App\Services\Media\ImageTooLargeException;
use App\Services\Media\SafeImage;
use App\Services\WebPService;
use Intervention\Image\Interfaces\ImageInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Tests\Concerns\MakesKycPhotos;
use Tests\Concerns\MeasuresPeakMemory;

/**
 * 🐛 (2026-12-25) ตัวเปิดรูปกลางของทุกจุดอัปโหลด ต้องไม่ทำให้หน่วยความจำหมดที่ memory_limit 256M เท่า production
 *
 * แยกโปรเซสทุกเคส — ถ้าโค้ดถอยหลัง fatal จะล้มเฉพาะเคสนั้น ไม่พาทั้งชุดเทสต์ล้ม
 */
#[RunTestsInSeparateProcesses]
class SafeImageTest extends TestCase
{
    use MakesKycPhotos;
    use MeasuresPeakMemory;

    /** 48 ล้านพิกเซล: โค้ดเดิมใช้เกิน 500 MB · โค้ดใหม่ราว 190-210 MB */
    private const MAX_EXTRA_MEMORY = 300 * 1024 * 1024;

    /**
     * @return array<string, array{0: int, 1: int, 2: int, 3: int, 4: int, 5: array{0: int, 1: int}}>
     */
    public static function photos(): array
    {
        return [
            // กว้าง, สูง, EXIF orientation, กรอบกว้าง, กรอบสูง (หลังหมุน), ขนาดที่คาดหวัง
            'รูปสินค้า 16MP หมุน' => [4624, 3472, 6, 1200, 1200, [901, 1200]],
            'รูปสินค้า 48MP หมุน' => [8000, 6000, 6, 1200, 1200, [900, 1200]],
            'แบนเนอร์ร้าน 16MP ไม่หมุน' => [4624, 3472, 1, 1920, 600, [799, 600]],
            'แบนเนอร์ร้าน 16MP หมุน (กรอบไม่จัตุรัส)' => [4624, 3472, 6, 1920, 600, [451, 600]],
        ];
    }

    #[DataProvider('photos')]
    public function test_large_photo_fits_the_box_at_256m(int $width, int $height, int $orientation, int $maxWidth, int $maxHeight, array $expected): void
    {
        $photo = $this->kycPhoto($width, $height, $orientation);
        ini_set('memory_limit', '256M');

        $webp = '';
        $extra = $this->peakMemoryOf(function () use ($photo, $maxWidth, $maxHeight, &$webp) {
            $webp = (new SafeImage)->process($photo, $maxWidth, $maxHeight, fn (ImageInterface $image): string => (string) $image->toWebp(85));
        });

        $this->assertLessThan(self::MAX_EXTRA_MEMORY, $extra);
        $size = getimagesizefromstring($webp);
        $this->assertSame($expected, [$size[0], $size[1]]);
        // เพดานที่ยกชั่วคราวต้องกลับเป็นค่าเดิม
        $this->assertSame('256M', ini_get('memory_limit'));
    }

    /**
     * สลิป/สมุดบัญชี: ไม่มีกรอบ จำกัดแค่พิกเซลรวม
     *
     * @return array<string, array{0: int, 1: int}>
     */
    public static function documents(): array
    {
        return ['16MP' => [4624, 3472], '48MP' => [8000, 6000]];
    }

    #[DataProvider('documents')]
    public function test_large_document_photo_is_capped_by_total_pixels_at_256m(int $width, int $height): void
    {
        $photo = $this->kycPhoto($width, $height, 6);
        ini_set('memory_limit', '256M');

        $webp = '';
        $extra = $this->peakMemoryOf(function () use ($photo, &$webp) {
            $webp = (new SafeImage)->process($photo, null, null, fn (ImageInterface $image): string => (string) $image->toWebp(85), WebPService::MAX_OUTPUT_PIXELS);
        });

        $this->assertLessThan(self::MAX_EXTRA_MEMORY, $extra);
        [$w, $h] = getimagesizefromstring($webp);
        $this->assertGreaterThan($w, $h, 'ต้องหมุนเป็นแนวตั้งตาม EXIF');
        $this->assertLessThanOrEqual(WebPService::MAX_OUTPUT_PIXELS, $w * $h);
        $this->assertGreaterThan(5_900_000, $w * $h, 'ต้องไม่ย่อเกินจำเป็น ตัวหนังสือต้องยังอ่านออก');
    }

    public function test_long_slip_screenshot_keeps_its_size(): void
    {
        $webp = (new SafeImage)->process($this->kycPhoto(1080, 5000), null, null, fn (ImageInterface $image): string => (string) $image->toWebp(85), WebPService::MAX_OUTPUT_PIXELS);

        $size = getimagesizefromstring($webp);
        $this->assertSame([1080, 5000], [$size[0], $size[1]]);
    }

    public function test_small_photo_is_rotated_but_not_enlarged(): void
    {
        // แถบแดงด้านซ้ายของไฟล์ + orientation 6 (หมุนตามเข็ม 90°) → แถบแดงต้องอยู่ด้านบน
        $png = (new SafeImage)->process($this->kycPhoto(800, 600, 6), 1920, 1920, fn (ImageInterface $image): string => (string) $image->toPng());

        $image = imagecreatefromstring($png);
        $this->assertSame([600, 800], [imagesx($image), imagesy($image)]);
        $this->assertGreaterThan(200, imagecolorsforindex($image, imagecolorat($image, 300, 20))['red']);
        $this->assertLessThan(80, imagecolorsforindex($image, imagecolorat($image, 300, 780))['red']);
    }

    public function test_transparent_png_stays_transparent(): void
    {
        $source = imagecreatetruecolor(2000, 1000);
        imagealphablending($source, false);
        imagesavealpha($source, true);
        imagefilledrectangle($source, 0, 0, 1999, 999, imagecolorallocatealpha($source, 0, 0, 0, 127));
        imagefilledrectangle($source, 1000, 0, 1999, 999, imagecolorallocatealpha($source, 200, 0, 0, 0));
        ob_start();
        imagepng($source);
        $bytes = (string) ob_get_clean();

        $png = (new SafeImage)->process($bytes, 1200, 1200, fn (ImageInterface $image): string => (string) $image->toPng());

        $image = imagecreatefromstring($png);
        $this->assertSame([1200, 600], [imagesx($image), imagesy($image)]);
        $this->assertSame(127, imagecolorsforindex($image, imagecolorat($image, 100, 300))['alpha']);
        $this->assertSame(0, imagecolorsforindex($image, imagecolorat($image, 1000, 300))['alpha']);
    }

    public function test_photo_over_pixel_limit_is_refused_before_decoding(): void
    {
        $this->expectException(ImageTooLargeException::class);

        (new SafeImage)->process($this->hugePngHeader(), 1200, 1200, fn (): string => '');
    }

    public function test_unreadable_file_is_a_plain_runtime_exception(): void
    {
        try {
            (new SafeImage)->process('not an image', 1200, 1200, fn (): string => '');
            $this->fail('ต้องปฏิเสธไฟล์');
        } catch (\RuntimeException $e) {
            $this->assertNotInstanceOf(ImageTooLargeException::class, $e);
        }
    }
}
