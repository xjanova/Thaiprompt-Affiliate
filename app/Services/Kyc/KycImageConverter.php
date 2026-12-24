<?php

namespace App\Services\Kyc;

use App\Models\WebPConversionStat;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Decoders\BinaryImageDecoder;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;

/**
 * เปิด/ย่อ/แปลงรูป KYC แบบคุมหน่วยความจำ (เว็บ · แอป · OCR ใช้ร่วมกัน)
 *
 * 🐛 (2026-12-24) เดิมหมุนตาม EXIF และปรับภาพทั้งที่ยังเป็นขนาดเต็ม ทุกครั้งที่ Intervention โคลนรูป
 *    ใช้แรมราว 8 ไบต์/พิกเซลเพิ่มจากรูปต้นฉบับ → รูปมือถือ 16 ล้านพิกเซลทะลุ 256 MB
 *    เป็น fatal error ที่ try/catch จับไม่ได้ สมาชิกเห็นแค่หน้า 500
 *
 * ลำดับที่ถูก: ดูขนาดจากหัวไฟล์ → เผื่อหน่วยความจำ → เปิดรูป → ย่อทันที → ค่อยหมุน/ปรับ/เข้ารหัสบนรูปที่เล็กแล้ว
 */
class KycImageConverter
{
    /** ด้านยาวสุดที่เก็บ (px) — ตัวหนังสือบนบัตรยังอ่านออกแม้เป็นรูปถือบัตรคู่หน้า */
    public const MAX_EDGE = 2400;

    /** คุณภาพ WebP ที่เก็บ */
    public const QUALITY = 90;

    /** เพดานพิกเซลต้นฉบับ — ครอบคลุมกล้องมือถือ 50 ล้านพิกเซล (8160×6144) */
    public const MAX_SOURCE_PIXELS = 51_000_000;

    /** ยกเพดานหน่วยความจำของคำขอได้ไม่เกินนี้ (เท่ากับที่ eKYC ใช้) */
    private const MEMORY_CEILING = 512 * 1024 * 1024;

    /** เผื่อส่วนอื่นของคำขอ + เศษของตัวจัดสรรหน่วยความจำ */
    private const MEMORY_RESERVE = 16 * 1024 * 1024;

    /**
     * ขนาดรูปอยู่ในเกณฑ์ไหม (อ่านแค่หัวไฟล์ ไม่เปิดรูป)
     *
     * อ่านหัวไฟล์ไม่ได้ = true — ปล่อยให้ขั้นเปิดรูปแจ้งว่าไฟล์เสียแทน
     */
    public function withinPixelLimit(UploadedFile $file): bool
    {
        $info = @getimagesize($file->getPathname());

        return ! is_array($info) || $info[0] * $info[1] <= self::MAX_SOURCE_PIXELS;
    }

    /**
     * ย่อ + หมุนตาม EXIF + แปลงเป็น WebP แล้วเก็บ (ชื่อไฟล์สุ่มล้วน)
     *
     * @return string path บน disk
     *
     * @throws KycImageTooLargeException รูปใหญ่เกินที่เปิดได้
     * @throws \RuntimeException ไฟล์เสีย/เปิดไม่ได้ หรือเขียนไฟล์ไม่สำเร็จ
     */
    public function store(UploadedFile $file, string $directory, int $maxEdge = self::MAX_EDGE, int $quality = self::QUALITY): string
    {
        $webp = $this->process(
            (string) file_get_contents($file->getPathname()),
            $maxEdge,
            fn (ImageInterface $image): string => (string) $image->toWebp($quality)
        );

        $path = $directory.'/'.Str::random(40).'.webp';
        if (! Storage::disk(KycDocumentStorage::DISK)->put($path, $webp)) {
            throw new \RuntimeException('KYC: cannot write image');
        }

        try {
            WebPConversionStat::incrementUploadConversion(1);
        } catch (\Exception $e) {
            Log::warning('Failed to track WebP conversion stat: '.$e->getMessage());
        }

        return $path;
    }

    /**
     * เปิดรูปแบบย่อแล้วส่งให้ $encode แปลงเป็นไบต์
     *
     * รับ callback แทนการคืนตัวรูป เพื่อให้เพดานหน่วยความจำที่ยกไว้ครอบทุกขั้น แล้วคืนค่าเดิมเมื่อจบ
     * (คิวงานเป็นโปรเซสที่อยู่ยาว ห้ามปล่อยเพดานค้าง)
     *
     * @param  callable(ImageInterface): string  $encode
     *
     * @throws KycImageTooLargeException
     * @throws \RuntimeException
     */
    public function process(string $bytes, int $maxEdge, callable $encode): string
    {
        $info = @getimagesizefromstring($bytes);
        if (! is_array($info) || $info[0] <= 0 || $info[1] <= 0) {
            throw new \RuntimeException('KYC: unreadable image');
        }

        $previousLimit = $this->reserveMemory($info[0], $info[1], $maxEdge);

        try {
            // autoOrientation ปิดไว้ — ไม่งั้น Intervention หมุนรูปขนาดเต็มตั้งแต่ตอนเปิด
            $manager = new ImageManager(new Driver, autoOrientation: false, decodeAnimation: false);
            $image = $manager->read($bytes, BinaryImageDecoder::class);
            $image->scaleDown($maxEdge, $maxEdge);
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
     * ตรวจว่าหน่วยความจำพอก่อนเปิดรูป (หมดกลางทาง = fatal ที่จับไม่ได้) ไม่พอก็ยกเพดานเฉพาะคำขอนี้
     *
     * @return string|null เพดานเดิมที่ต้องคืน · null = ไม่ได้เปลี่ยน
     *
     * @throws KycImageTooLargeException
     */
    private function reserveMemory(int $width, int $height, int $maxEdge): ?string
    {
        $source = $width * $height;
        if ($source > self::MAX_SOURCE_PIXELS) {
            throw new KycImageTooLargeException;
        }

        $scale = min(1, $maxEdge / max($width, $height));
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
            throw new KycImageTooLargeException;
        }

        return $currentLimit;
    }
}
