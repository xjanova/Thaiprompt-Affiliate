<?php

namespace Tests\Unit\Services;

use App\Services\Fortune\SlipQrReader;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Tests\Concerns\MeasuresPeakMemory;

/**
 * 🐛 (2026-12-25) รูปเกินเพดานพิกเซลต้องข้ามการถอด QR จริงๆ
 *
 * เดิมข้ามแค่ขั้นย่อ แล้วส่งรูปเต็มให้ตัวถอด QR ซึ่งเก็บค่าสีทุกพิกเซลลงอาเรย์ → หน่วยความจำหมด
 */
#[RunTestsInSeparateProcesses]
class SlipQrLargePhotoTest extends TestCase
{
    use MeasuresPeakMemory;

    public function test_photo_over_the_pixel_limit_is_skipped_without_decoding(): void
    {
        $image = imagecreate(5000, 5000); // แบบ palette 1 ไบต์/พิกเซล เตรียมรูปใหญ่ได้โดยไม่กินแรม
        imagecolorallocate($image, 255, 255, 255);
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        unset($image);

        $this->assertGreaterThan(SlipQrReader::MAX_PIXELS, 5000 * 5000);
        ini_set('memory_limit', '256M');

        $payload = 'ยังไม่ได้รัน';
        $extra = $this->peakMemoryOf(function () use ($png, &$payload) {
            $payload = (new SlipQrReader)->payloadFromBytes($png);
        });

        $this->assertNull($payload);
        $this->assertLessThan(20 * 1024 * 1024, $extra); // เปิดรูปจริงใช้เกิน 95 MB
    }
}
