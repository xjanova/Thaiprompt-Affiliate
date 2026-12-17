<?php

namespace App\Services;

use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

class ImageUploadService
{
    /**
     * โฟลเดอร์บน disk public ที่เก็บรูปโปรไฟล์ที่สมาชิกอัปโหลดเอง (ทุกทางอัปโหลดอวาตาร์ส่งชื่อนี้ให้ uploadImage)
     */
    public const AVATAR_DIRECTORY = 'avatars';

    protected ImageManager $manager;

    public function __construct()
    {
        // Initialize ImageManager with GD driver (Intervention Image v3)
        $this->manager = new ImageManager(new Driver);
    }

    /**
     * Upload and optimize image (saves as WebP for better performance)
     *
     * @param  string  $disk  disk ที่เก็บ — เอกสารส่วนตัว (KYC) ใช้ 'local' ซึ่งเว็บเปิดตรงไม่ได้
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

            // Read and process image with Intervention Image v3
            $image = $this->manager->read($file->getPathname());

            // Resize if larger than max dimensions while maintaining aspect ratio
            if ($image->width() > $maxWidth || $image->height() > $maxHeight) {
                // Use scaleDown to resize proportionally
                $image->scaleDown(width: $maxWidth, height: $maxHeight);
            }

            // Encode as WebP and save
            $encoded = $image->toWebp(quality: $quality);
            Storage::disk($disk)->put($path, (string) $encoded);

            return $path;
        } catch (Exception $e) {
            throw new Exception('Failed to upload image: '.$e->getMessage());
        }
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
            $imageData = Storage::disk('public')->get($sourcePath);
            $image = $this->manager->read($imageData);

            // Create thumbnail with crop (cover maintains aspect ratio and crops)
            $image->cover($width, $height);

            // Generate thumbnail path
            $pathInfo = pathinfo($sourcePath);
            $thumbnailPath = $pathInfo['dirname'].'/thumb_'.$pathInfo['basename'];

            // Save thumbnail
            $encoded = $image->toWebp(quality: 85);
            Storage::disk('public')->put($thumbnailPath, (string) $encoded);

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

        // Check image dimensions
        try {
            $image = $this->manager->read($file->getPathname());
            if ($image->width() < 100 || $image->height() < 100) {
                $errors[] = 'ขนาดรูปภาพต้องมีขนาดอย่างน้อย 100x100 พิกเซล';
            }
        } catch (Exception $e) {
            $errors[] = 'ไฟล์รูปภาพไม่ถูกต้อง';
        }

        return $errors;
    }

    /**
     * Convert to WebP format
     */
    public function convertToWebP(string $sourcePath): string
    {
        try {
            $imageData = Storage::disk('public')->get($sourcePath);
            $image = $this->manager->read($imageData);

            // Generate WebP path
            $pathInfo = pathinfo($sourcePath);
            $webpPath = $pathInfo['dirname'].'/'.$pathInfo['filename'].'.webp';

            // Convert and save as WebP
            $encoded = $image->toWebp(quality: 85);
            Storage::disk('public')->put($webpPath, (string) $encoded);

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

            // อ่านและประมวลผลรูป
            $image = $this->manager->read($file->getPathname());

            // 🃏 (2026-06-08) ย่อให้พอดีกรอบ 9:16 โดยคงสัดส่วนต้นฉบับ — "ไม่ครอป ไม่ยืด"
            //   เดิม cover(400×600 = 2:3) บังคับเต็มกรอบ → ครอปหัว/ตีนไพ่ที่ออกแบบมาเป็น 9:16 ทิ้งถาวร
            //   ใหม่ scaleDown(540×960 = 9:16) → เก็บภาพไพ่เต็มใบไม่ขาด (display ใช้ object-contain คู่กัน)
            $image->scaleDown($width, $height);

            // Encode เป็น WebP และบันทึก
            $encoded = $image->toWebp(quality: $quality);
            Storage::disk('public')->put($path, (string) $encoded);

            return $path;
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
