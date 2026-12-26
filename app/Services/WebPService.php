<?php

namespace App\Services;

use App\Models\WebPConversionStat;
use App\Services\Media\ImageTooLargeException;
use App\Services\Media\SafeImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Interfaces\ImageInterface;

class WebPService
{
    /**
     * เพดานพิกเซลของไฟล์ที่เก็บ — รูปที่เล็กกว่านี้เก็บขนาดเดิม
     *
     * ใช้จำนวนพิกเซลรวมแทนด้านยาวสุด เพราะสลิปแคปหน้าจอยาวแต่แคบ ย่อตามด้านยาวแล้วตัวหนังสืออ่านไม่ออก
     */
    public const MAX_OUTPUT_PIXELS = 6_000_000;

    /**
     * Convert and save an uploaded image to WebP format
     *
     * @param  UploadedFile  $file  The uploaded file
     * @param  string  $directory  The storage directory (e.g., 'branding', 'avatars')
     * @param  int  $quality  Quality of WebP conversion (0-100)
     * @param  bool  $randomName  true = ชื่อไฟล์สุ่มล้วน (เอกสารส่วนตัว เช่น KYC — ไม่เอาชื่อไฟล์เดิมของลูกค้า และเดา URL ไม่ได้)
     * @param  string  $disk  disk ที่เก็บ — เอกสารส่วนตัว (KYC) ใช้ 'local' ซึ่งเว็บเปิดตรงไม่ได้ (url จะเป็น null)
     * @return array ['path' => storage path, 'url' => public URL|null, 'original_extension' => original file extension]
     *
     * @throws \Illuminate\Validation\ValidationException รูปมีพิกเซลเกินที่เปิดได้ (ข้อความไทย)
     * @throws \RuntimeException ไฟล์เสีย/บันทึกไม่สำเร็จ
     */
    public function convertAndStore(UploadedFile $file, string $directory, int $quality = 85, bool $randomName = false, string $disk = 'public'): array
    {
        // Get original extension
        $originalExtension = $file->getClientOriginalExtension();

        // Skip conversion for SVG files
        if (! $randomName && strtolower($originalExtension) === 'svg') {
            $path = $file->store($directory, 'public');

            return [
                'path' => $path,
                'url' => '/storage/'.$path,
                'original_extension' => $originalExtension,
            ];
        }

        // เปิดแบบคุมหน่วยความจำ + แปลงเป็น WebP
        try {
            $encoded = $this->encodeWebP((string) file_get_contents($file->getPathname()), $quality);
        } catch (ImageTooLargeException $e) {
            throw $e->toValidation();
        }

        // Generate unique filename with .webp extension
        // 🔒 (2026-10-29) slug(ชื่อเดิม)+uniqid() เดาได้จากเวลาที่ส่ง และมักมีชื่อจริงของลูกค้าติดมา
        $filename = $randomName
            ? \Illuminate\Support\Str::random(40).'.webp'
            : \Illuminate\Support\Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)).'-'.uniqid().'.webp';

        // Define full path
        $fullPath = $directory.'/'.$filename;

        // Store the WebP image
        SafeImage::write($disk, $fullPath, $encoded);

        // Track automatic conversion
        try {
            WebPConversionStat::incrementUploadConversion(1);
        } catch (\Exception $e) {
            \Log::warning('Failed to track WebP conversion stat: '.$e->getMessage());
        }

        return [
            'path' => $fullPath,
            'url' => $disk === 'public' ? '/storage/'.$fullPath : null,
            'original_extension' => $originalExtension,
        ];
    }

    /**
     * Convert an existing image file to WebP
     *
     * @param  string  $path  The storage path of the existing image (relative to storage/app/public)
     * @param  int  $quality  Quality of WebP conversion (0-100)
     * @param  bool  $deleteOriginal  Whether to delete the original file after conversion
     * @return array|null ['path' => new storage path, 'url' => public URL] or null if conversion failed
     */
    public function convertExistingImage(string $path, int $quality = 85, bool $deleteOriginal = false): ?array
    {
        // Check if file exists
        if (! Storage::disk('public')->exists($path)) {
            return null;
        }

        // Get file extension
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        // Skip if already WebP or SVG
        if (in_array($extension, ['webp', 'svg'])) {
            return [
                'path' => $path,
                'url' => '/storage/'.$path,
            ];
        }

        // Skip non-image files
        if (! in_array($extension, ['jpg', 'jpeg', 'png', 'gif'])) {
            return null;
        }

        try {
            $encoded = $this->encodeWebP((string) Storage::disk('public')->get($path), $quality);

            // Generate new filename with .webp extension
            $newPath = preg_replace('/\.(jpg|jpeg|png|gif)$/i', '.webp', $path);

            // Store the WebP image (เขียนไม่ลง = exception → ไม่ไปถึงขั้นลบต้นฉบับ)
            SafeImage::write('public', $newPath, $encoded);

            // Delete original if requested
            if ($deleteOriginal && $newPath !== $path) {
                Storage::disk('public')->delete($path);
            }

            return [
                'path' => $newPath,
                'url' => '/storage/'.$newPath,
            ];
        } catch (\Exception $e) {
            \Log::error('WebP conversion failed for '.$path.': '.$e->getMessage());

            return null;
        }
    }

    /**
     * @throws ImageTooLargeException
     */
    private function encodeWebP(string $bytes, int $quality): string
    {
        return (new SafeImage)->process(
            $bytes,
            null,
            null,
            fn (ImageInterface $image): string => (string) $image->toWebp($quality),
            self::MAX_OUTPUT_PIXELS
        );
    }

    /**
     * Get WebP version of an image path (if it exists)
     * This is useful for checking if a WebP version already exists
     *
     * @param  string  $path  The original image path
     * @return string|null The WebP path if it exists, null otherwise
     */
    public function getWebPPath(string $path): ?string
    {
        // If already WebP, return as is
        if (pathinfo($path, PATHINFO_EXTENSION) === 'webp') {
            return $path;
        }

        // Generate WebP path
        $webpPath = preg_replace('/\.(jpg|jpeg|png|gif)$/i', '.webp', $path);

        // Check if WebP version exists
        if (Storage::disk('public')->exists($webpPath)) {
            return $webpPath;
        }

        return null;
    }

    /**
     * Get the public URL for an image, preferring WebP if available
     *
     * @param  string  $path  The storage path
     * @return string The public URL
     */
    public function getPublicUrl(string $path): string
    {
        if (empty($path)) {
            return '';
        }

        // If path already starts with /storage/, extract the relative path
        if (str_starts_with($path, '/storage/')) {
            $path = str_replace('/storage/', '', $path);
        }

        // Try to get WebP version
        $webpPath = $this->getWebPPath($path);

        return '/storage/'.($webpPath ?? $path);
    }
}
