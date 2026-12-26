<?php

namespace Tests\Concerns;

/**
 * สร้างรูปทดสอบ KYC (ภาพสังเคราะห์ล้วน ไม่ใช่รูปลูกค้า)
 */
trait MakesKycPhotos
{
    /**
     * JPEG พื้นน้ำเงิน มีแถบแดงด้านซ้าย + แท็ก EXIF Orientation แบบรูปจากมือถือ
     */
    private function kycPhoto(int $width, int $height, int $orientation = 1): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, 0x2050A0);
        imagefilledrectangle($image, 0, 0, intdiv($width, 10), $height - 1, 0xF01010);
        ob_start();
        imagejpeg($image, null, 85);
        $jpeg = (string) ob_get_clean();
        unset($image);

        // TIFF header + IFD0 ที่มีแท็ก 0x0112 (Orientation) ตัวเดียว
        $exif = "Exif\0\0MM\0*".pack('N', 8).pack('n', 1).pack('nnNnn', 0x0112, 3, 1, $orientation, 0).pack('N', 0);

        return "\xFF\xD8\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
    }

    /**
     * PNG ที่มีแค่หัวไฟล์ ประกาศขนาด 12000×9000 (108 ล้านพิกเซล)
     */
    private function hugePngHeader(): string
    {
        $ihdr = 'IHDR'.pack('NNCCCCC', 12000, 9000, 8, 2, 0, 0, 0);

        return "\x89PNG\r\n\x1a\n".pack('N', 13).$ihdr.pack('N', crc32($ihdr)).pack('N', 0).'IEND'.pack('N', crc32('IEND'));
    }
}
