<?php

namespace App\Services;

use App\Services\Media\ImageTooLargeException;
use App\Services\Media\SafeImage;
use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Interfaces\ImageInterface;

class ImageUploadService
{
    /**
     * โฟลเดอร์บน disk public ที่เก็บรูปโปรไฟล์ที่สมาชิกอัปโหลดเอง (ทุกทางอัปโหลดอวาตาร์ส่งชื่อนี้ให้ uploadImage)
     */
    public const AVATAR_DIRECTORY = 'avatars';

    /**
     * Upload and optimize image (saves as WebP for better performance)
     *
     * @param  string  $disk  disk ที่เก็บ — เอกสารส่วนตัว (KYC) ใช้ 'local' ซึ่งเว็บเปิดตรงไม่ได้
     *
     * @throws \Illuminate\Validation\ValidationException รูปมีพิกเซลเกินที่เปิดได้ (ข้อความไทย)
     * @throws Exception ไฟล์เสีย/บันทึกไม่สำเร็จ
     */
    public function uploadImage(
        UploadedFile $file,
        string $directory = 'products',
        int $maxWidth = 1200,
        int $maxHeight = 1200,
        int $quality = 85,
        string $disk = 'public'
    ): string {
        try {
            // Generate unique filename with .webp extension
            $filename = Str::random(40).'.webp';
            $path = "{$directory}/{$filename}";

            // เปิดแบบคุมหน่วยความจำ ย่อให้พอดีกรอบ (ไม่ขยาย) แล้วเก็บเป็น WebP
            SafeImage::write($disk, $path, $this->toWebP($file, $maxWidth, $maxHeight, $quality));

            return $path;
        } catch (ImageTooLargeException $e) {
            throw $e->toValidation();
        } catch (Exception $e) {
            throw new Exception('Failed to upload image: '.$e->getMessage());
        }
    }

    /**
     * @throws ImageTooLargeException
     */
    private function toWebP(UploadedFile $file, int $maxWidth, int $maxHeight, int $quality): string
    {
        return (new SafeImage)->process(
            (string) file_get_contents($file->getPathname()),
            $maxWidth,
            $maxHeight,
            fn (ImageInterface $image): string => (string) $image->toWebp(quality: $quality)
        );
    }

    /**
     * เก็บรูปแบบย่อ — ใช้แทน $file->store() ทุกจุดที่เป็นรูปแสดงผล (รีวิว แบนเนอร์ โรงแรม โปรไฟล์ ฯลฯ)
     *
     * เก็บไฟล์เดิมเมื่อ: ไม่ใช่รูป · GIF (อาจเป็นภาพเคลื่อนไหว) · รูปแบบที่ GD เปิดไม่ได้
     *
     * @param  string  $format  'webp' หรือ 'jpg' (รูปที่ต้องส่งเข้า LINE — LINE ไม่รับ WebP)
     * @return string|false path บน disk
     *
     * @throws \Illuminate\Validation\ValidationException รูปมีพิกเซลเกินที่เปิดได้ (ข้อความไทย)
     */
    public function storeCompressed(UploadedFile $file, string $directory, string $disk = 'public', int $maxEdge = 1600, string $format = 'webp'): string|false
    {
        $mime = (string) $file->getMimeType();
        if (! str_starts_with($mime, 'image/') || $mime === 'image/gif' || str_starts_with($mime, 'image/svg')) {
            return $file->store($directory, $disk);
        }

        try {
            $bytes = (new SafeImage)->process(
                (string) file_get_contents($file->getPathname()),
                $maxEdge,
                $maxEdge,
                fn (ImageInterface $image): string => (string) ($format === 'jpg' ? $image->toJpeg(quality: 85) : $image->toWebp(quality: 85))
            );
        } catch (ImageTooLargeException $e) {
            throw $e->toValidation();
        } catch (Exception $e) {
            return $file->store($directory, $disk);
        }

        $path = $directory.'/'.Str::random(40).'.'.$format;

        return Storage::disk($disk)->put($path, $bytes) ? $path : false;
    }

    /**
     * เก็บรูปที่ได้มาเป็นไบต์ (เช่นรูปที่ลูกค้าส่งในแชท LINE) — ย่อแล้วเก็บเป็น JPG เสมอ เพราะ LINE ไม่รับ WebP
     *
     * @return string path บน disk public
     *
     * @throws ImageTooLargeException รูปมีพิกเซลเกินที่เปิดได้ (ข้อความไทย)
     * @throws \RuntimeException ไฟล์เสีย/ไม่ใช่รูป/บันทึกไม่สำเร็จ
     */
    public function uploadFromContent(string $content, string $directory, int $maxEdge = 1600): string
    {
        $bytes = (new SafeImage)->process(
            $content,
            $maxEdge,
            $maxEdge,
            fn (ImageInterface $image): string => (string) $image->toJpeg(quality: 85)
        );

        $path = $directory.'/'.Str::random(40).'.jpg';
        SafeImage::write('public', $path, $bytes);

        return $path;
    }

    /**
     * Upload multiple images
     */
    public function uploadMultiple(
        array $files,
        string $directory = 'products',
        int $maxWidth = 1200,
        int $maxHeight = 1200,
        int $quality = 85
    ): array {
        $uploadedPaths = [];

        foreach ($files as $file) {
            if ($file instanceof UploadedFile) {
                $uploadedPaths[] = $this->uploadImage($file, $directory, $maxWidth, $maxHeight, $quality);
            }
        }

        return $uploadedPaths;
    }

    /**
     * Delete image
     */
    public function deleteImage(?string $path): bool
    {
        if (! $path) {
            return false;
        }

        try {
            if (Storage::disk('public')->exists($path)) {
                Storage::disk('public')->delete($path);

                return true;
            }

            return false;
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * path นี้เป็นไฟล์อวาตาร์ที่ระบบอัปโหลดไว้เอง (avatars/xxx) หรือไม่
     *
     * URL ภายนอก (รูปจาก LINE / Google / Facebook) และ path ของโฟลเดอร์อื่น = ไม่ใช่
     */
    public static function isAvatarPath(?string $path): bool
    {
        $path = (string) $path;

        return str_starts_with($path, self::AVATAR_DIRECTORY.'/')
            && ! str_contains($path, '..')
            && ! str_contains($path, '\\');
    }

    /**
     * ลบรูปโปรไฟล์เดิมของผู้ใช้ — ลบเฉพาะไฟล์ในโฟลเดอร์ avatars/ เท่านั้น
     *
     * 🔒 แก้ 2026-12-18: เดิมส่งค่า users.profile_picture เข้า deleteImage() ตรงๆ ซึ่งลบได้ทุกไฟล์บน disk public
     *    — ค่าที่ชี้ไปไฟล์อื่น (เช่นรูปสินค้าของร้านอื่น) ทำให้ไฟล์นั้นถูกลบตอนลบ/เปลี่ยนรูปโปรไฟล์
     */
    public function deleteAvatar(?string $path): bool
    {
        if (! self::isAvatarPath($path)) {
            return false;
        }

        return $this->deleteImage($path);
    }

    /**
     * Delete multiple images
     */
    public function deleteMultiple(array $paths): int
    {
        $deleted = 0;

        foreach ($paths as $path) {
            if ($this->deleteImage($path)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * Create thumbnail
     */
    public function createThumbnail(
        string $sourcePath,
        int $width = 300,
        int $height = 300
    ): string {
        try {
            // Create thumbnail with crop (cover maintains aspect ratio and crops)
            $encoded = (new SafeImage)->process(
                (string) Storage::disk('public')->get($sourcePath),
                null,
                null,
                fn (ImageInterface $image): string => (string) $image->cover($width, $height)->toWebp(quality: 85),
                WebPService::MAX_OUTPUT_PIXELS
            );

            // Generate thumbnail path
            $pathInfo = pathinfo($sourcePath);
            $thumbnailPath = $pathInfo['dirname'].'/thumb_'.$pathInfo['basename'];

            // Save thumbnail
            SafeImage::write('public', $thumbnailPath, $encoded);

            return $thumbnailPath;
        } catch (Exception $e) {
            throw new Exception('Failed to create thumbnail: '.$e->getMessage());
        }
    }

    /**
     * Get image URL
     */
    public function getImageUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return Storage::disk('public')->url($path);
    }

    /**
     * Validate image file
     */
    public function validateImage(UploadedFile $file, int $maxSizeKB = 5120): array
    {
        $errors = [];

        // Check file type
        $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (! in_array($file->getMimeType(), $allowedMimes)) {
            $errors[] = 'รองรับเฉพาะไฟล์ JPG, PNG, GIF และ WebP เท่านั้น';
        }

        // Check file size
        if ($file->getSize() > ($maxSizeKB * 1024)) {
            $errors[] = "ขนาดไฟล์ต้องไม่เกิน {$maxSizeKB} KB";
        }

        // ดูขนาดจากหัวไฟล์ ไม่ต้องเปิดรูปทั้งใบ
        $info = @getimagesize($file->getPathname());
        if (! is_array($info)) {
            $errors[] = 'ไฟล์รูปภาพไม่ถูกต้อง';
        } elseif ($info[0] < 100 || $info[1] < 100) {
            $errors[] = 'ขนาดรูปภาพต้องมีขนาดอย่างน้อย 100x100 พิกเซล';
        } elseif ($info[0] * $info[1] > SafeImage::MAX_SOURCE_PIXELS) {
            $errors[] = (new ImageTooLargeException)->getMessage();
        }

        return $errors;
    }

    /**
     * Convert to WebP format
     */
    public function convertToWebP(string $sourcePath): string
    {
        try {
            $encoded = (new SafeImage)->process(
                (string) Storage::disk('public')->get($sourcePath),
                null,
                null,
                fn (ImageInterface $image): string => (string) $image->toWebp(quality: 85),
                WebPService::MAX_OUTPUT_PIXELS
            );

            // Generate WebP path
            $pathInfo = pathinfo($sourcePath);
            $webpPath = $pathInfo['dirname'].'/'.$pathInfo['filename'].'.webp';

            SafeImage::write('public', $webpPath, $encoded);

            return $webpPath;
        } catch (Exception $e) {
            throw new Exception('Failed to convert to WebP: '.$e->getMessage());
        }
    }

    /**
     * อัพโหลดรูปไพ่ทาโร่ต์
     *
     * ปรับขนาดให้พอดีกับการ์ด (สัดส่วน 2:3) และแปลงเป็น WebP
     *
     * @param  UploadedFile  $file  ไฟล์รูปภาพ
     * @param  string  $directory  โฟลเดอร์ที่จะเก็บ (default: tarot/cards)
     * @param  int  $width  ความกว้าง (default: 400)
     * @param  int  $height  ความสูง (default: 600)
     * @param  int  $quality  คุณภาพ WebP (default: 90)
     * @return string path ของไฟล์ที่อัพโหลด
     */
    public function uploadTarotCard(
        UploadedFile $file,
        string $directory = 'tarot/cards',
        int $width = 540,
        int $height = 960,
        int $quality = 90
    ): string {
        try {
            // สร้างชื่อไฟล์ unique
            $filename = Str::random(40).'.webp';
            $path = "{$directory}/{$filename}";

            // 🃏 (2026-06-08) ย่อให้พอดีกรอบ 9:16 โดยคงสัดส่วนต้นฉบับ — "ไม่ครอป ไม่ยืด"
            //   เดิม cover(400×600 = 2:3) บังคับเต็มกรอบ → ครอปหัว/ตีนไพ่ที่ออกแบบมาเป็น 9:16 ทิ้งถาวร
            //   ใหม่ scaleDown(540×960 = 9:16) → เก็บภาพไพ่เต็มใบไม่ขาด (display ใช้ object-contain คู่กัน)
            SafeImage::write('public', $path, $this->toWebP($file, $width, $height, $quality));

            return $path;
        } catch (ImageTooLargeException $e) {
            throw $e->toValidation();
        } catch (Exception $e) {
            throw new Exception('อัพโหลดรูปไพ่ไม่สำเร็จ: '.$e->getMessage());
        }
    }

    /**
     * อัพโหลดรูปหลังไพ่ทาโร่ต์
     *
     * @param  UploadedFile  $file  ไฟล์รูปภาพ
     * @param  int  $width  ความกว้าง (default: 400)
     * @param  int  $height  ความสูง (default: 600)
     * @return string path ของไฟล์ที่อัพโหลด
     */
    public function uploadTarotCardBack(
        UploadedFile $file,
        int $width = 540,
        int $height = 960
    ): string {
        return $this->uploadTarotCard($file, 'tarot/card-backs', $width, $height, 90);
    }

    /**
     * ลบรูปไพ่ทาโร่ต์
     *
     * @param  string|null  $imageUrl  URL ของรูป (เช่น /storage/tarot/cards/xxx.webp)
     */
    public function deleteTarotImage(?string $imageUrl): bool
    {
        if (! $imageUrl) {
            return false;
        }

        // แปลง URL เป็น path
        $path = str_replace('/storage/', '', $imageUrl);

        return $this->deleteImage($path);
    }
}
