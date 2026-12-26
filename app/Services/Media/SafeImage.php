<?php

namespace App\Services\Media;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Decoders\BinaryImageDecoder;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use League\Flysystem\FilesystemException;

/**
 * เปิด/ย่อรูปที่ผู้ใช้อัปโหลดแบบคุมหน่วยความจำ — ทุกจุดที่เปิดรูปจากผู้ใช้ให้ผ่านที่นี่
 *
 * 🐛 (2026-12-24) เดิมหมุนตาม EXIF และปรับภาพทั้งที่ยังเป็นขนาดเต็ม ทุกครั้งที่ Intervention โคลนรูป
 *    ใช้แรมราว 8 ไบต์/พิกเซลเพิ่มจากรูปต้นฉบับ → รูปมือถือ 16 ล้านพิกเซลทะลุ 256 MB
 *    เป็น fatal error ที่ try/catch จับไม่ได้ สมาชิกเห็นแค่หน้า 500
 *    (แก้ที่ KYC ก่อน แล้วย้ายมาเป็นตัวกลาง 2026-12-25 ให้สลิป/สมุดบัญชี/สินค้า/โปรไฟล์/รูปร้านใช้ร่วมกัน)
 *
 * ลำดับที่ถูก: ดูขนาดจากหัวไฟล์ → เผื่อหน่วยความจำ → เปิดรูป → ย่อทันที → ค่อยหมุน/ปรับ/เข้ารหัสบนรูปที่เล็กแล้ว
 */
class SafeImage
{
    /** เพดานพิกเซลต้นฉบับ — ครอบคลุมกล้องมือถือ 50 ล้านพิกเซล (8160×6144) */
    public const MAX_SOURCE_PIXELS = 51_000_000;

    /** ยกเพดานหน่วยความจำของคำขอได้ไม่เกินนี้ (เท่ากับที่ eKYC ใช้) */
    private const MEMORY_CEILING = 512 * 1024 * 1024;

    /** เผื่อส่วนอื่นของคำขอ + เศษของตัวจัดสรรหน่วยความจำ */
    private const MEMORY_RESERVE = 16 * 1024 * 1024;

    /**
     * เปิดรูปแบบย่อแล้วส่งให้ $encode แปลงเป็นไบต์
     *
     * รับ callback แทนการคืนตัวรูป เพื่อให้เพดานหน่วยความจำที่ยกไว้ครอบทุกขั้น แล้วคืนค่าเดิมเมื่อจบ
     * (คิวงานเป็นโปรเซสที่อยู่ยาว ห้ามปล่อยเพดานค้าง)
     *
     * @param  int|null  $maxWidth  กรอบกว้างของรูป "หลังหมุนตาม EXIF แล้ว" · null = ไม่จำกัด
     * @param  int|null  $maxHeight  กรอบสูงของรูป "หลังหมุนตาม EXIF แล้ว" · null = ไม่จำกัด
     * @param  callable(ImageInterface): string  $encode
     * @param  int|null  $maxPixels  เพดานพิกเซลรวมของผลลัพธ์ (ใช้แทนกรอบ เมื่อรูปอาจยาวมาก เช่นสลิปแคปหน้าจอ)
     *
     * @throws ImageTooLargeException รูปใหญ่เกินที่เปิดได้
     * @throws \RuntimeException ไฟล์เสีย/เปิดไม่ได้
     */
    public function process(string $bytes, ?int $maxWidth, ?int $maxHeight, callable $encode, ?int $maxPixels = null): string
    {
        $info = @getimagesizefromstring($bytes);
        if (! is_array($info) || $info[0] <= 0 || $info[1] <= 0) {
            throw new \RuntimeException('Unreadable image');
        }

        [$width, $height] = $info;
        // ยังไม่รู้ว่าต้องหมุนไหม → เผื่อแรมตามแนวที่ได้รูปใหญ่กว่า
        $scale = max(
            $this->scale($width, $height, $maxWidth, $maxHeight, $maxPixels),
            $this->scale($width, $height, $maxHeight, $maxWidth, $maxPixels)
        );
        $previousLimit = $this->reserveMemory($width * $height, $scale);

        try {
            // autoOrientation ปิดไว้ — ไม่งั้น Intervention หมุนรูปขนาดเต็มตั้งแต่ตอนเปิด
            $manager = new ImageManager(new Driver, autoOrientation: false, decodeAnimation: false);
            $image = $manager->read($bytes, BinaryImageDecoder::class);

            // EXIF 5-8 = ภาพนอนที่ต้องหมุน 90° → ย่อก่อนหมุนจึงต้องสลับกรอบกว้าง/สูง
            if (in_array((int) $image->exif('IFD0.Orientation'), [5, 6, 7, 8], true)) {
                [$maxWidth, $maxHeight] = [$maxHeight, $maxWidth];
            }
            if ($maxPixels !== null && $width * $height > $maxPixels) {
                $byPixels = sqrt($maxPixels / ($width * $height));
                $maxWidth = min($maxWidth ?? PHP_INT_MAX, max(1, (int) ($width * $byPixels)));
                $maxHeight = min($maxHeight ?? PHP_INT_MAX, max(1, (int) ($height * $byPixels)));
            }
            if ($maxWidth !== null || $maxHeight !== null) {
                $image->scaleDown($maxWidth, $maxHeight);
            }
            $image->orient();

            return $encode($image);
        } finally {
            unset($image);
            if ($previousLimit !== null) {
                @ini_set('memory_limit', $previousLimit);
            }
        }
    }

    /**
     * เขียนไฟล์รูปลง disk — ไม่สำเร็จต้องเป็น exception เสมอ
     *
     * disk ตั้ง throw=false: ดิสก์เต็ม/สิทธิ์ผิด put() คืน false เฉยๆ ผู้เรียกจะบันทึกพาธที่ไม่มีไฟล์จริง
     * (เช่นปิดคำขอถอนเงินเป็น "โอนแล้ว" โดยไม่มีสลิป)
     *
     * @throws \RuntimeException ข้อความไทย ไม่มีพาธของเซิร์ฟเวอร์
     */
    public static function write(string $disk, string $path, string $bytes): void
    {
        try {
            $written = Storage::disk($disk)->put($path, $bytes);
            $reason = 'put() returned false';
        } catch (FilesystemException $e) {
            $written = false;
            $reason = $e->getMessage();
        }

        if (! $written) {
            Log::error('Image write failed', ['disk' => $disk, 'path' => $path, 'reason' => $reason]);

            throw new \RuntimeException('บันทึกไฟล์รูปไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }
    }

    private function scale(int $width, int $height, ?int $maxWidth, ?int $maxHeight, ?int $maxPixels): float
    {
        return min(
            1,
            $maxWidth === null ? 1 : $maxWidth / $width,
            $maxHeight === null ? 1 : $maxHeight / $height,
            $maxPixels === null ? 1 : sqrt($maxPixels / ($width * $height))
        );
    }

    /**
     * ตรวจว่าหน่วยความจำพอก่อนเปิดรูป (หมดกลางทาง = fatal ที่จับไม่ได้) ไม่พอก็ยกเพดานเฉพาะคำขอนี้
     *
     * @return string|null เพดานเดิมที่ต้องคืน · null = ไม่ได้เปลี่ยน
     *
     * @throws ImageTooLargeException
     */
    private function reserveMemory(int $source, float $scale): ?string
    {
        if ($source > self::MAX_SOURCE_PIXELS) {
            throw new ImageTooLargeException;
        }

        $target = $source * $scale * $scale;

        // ตอนย่อ: ต้นฉบับ (4 ไบต์/พิกเซล · PNG แบบ palette 5) + ผืนใหม่และ stack ของ imagefill
        // ตอนหมุน/ปรับ/เข้ารหัส: เหลือแต่รูปที่ย่อแล้ว แต่มีสำเนาพร้อมกันหลายผืน
        $needed = (int) max($source * 5.5 + $target * 9, $target * 17) + self::MEMORY_RESERVE;

        $currentLimit = (string) ini_get('memory_limit');
        $limit = ini_parse_quantity($currentLimit);
        $total = memory_get_usage(true) + $needed;
        if ($limit <= 0 || $total <= $limit) {
            return null;
        }

        if ($total > self::MEMORY_CEILING || @ini_set('memory_limit', (string) $total) === false) {
            throw new ImageTooLargeException;
        }

        return $currentLimit;
    }
}
