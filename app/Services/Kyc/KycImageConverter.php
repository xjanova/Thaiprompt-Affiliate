<?php

namespace App\Services\Kyc;

use App\Models\WebPConversionStat;
use App\Services\Media\ImageTooLargeException;
use App\Services\Media\SafeImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Interfaces\ImageInterface;

/**
 * เปิด/ย่อ/แปลงรูป KYC แบบคุมหน่วยความจำ (เว็บ · แอป · OCR ใช้ร่วมกัน)
 *
 * ตัวคุมหน่วยความจำอยู่ที่ App\Services\Media\SafeImage (ใช้ร่วมกับจุดอัปโหลดอื่น)
 */
class KycImageConverter
{
    /** ด้านยาวสุดที่เก็บ (px) — ตัวหนังสือบนบัตรยังอ่านออกแม้เป็นรูปถือบัตรคู่หน้า */
    public const MAX_EDGE = 2400;

    /** คุณภาพ WebP ที่เก็บ */
    public const QUALITY = 90;

    /** เพดานพิกเซลต้นฉบับ */
    public const MAX_SOURCE_PIXELS = SafeImage::MAX_SOURCE_PIXELS;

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
     * @param  callable(ImageInterface): string  $encode
     *
     * @throws KycImageTooLargeException
     * @throws \RuntimeException
     */
    public function process(string $bytes, int $maxEdge, callable $encode): string
    {
        try {
            return (new SafeImage)->process($bytes, $maxEdge, $maxEdge, $encode);
        } catch (ImageTooLargeException) {
            throw new KycImageTooLargeException;
        }
    }
}
