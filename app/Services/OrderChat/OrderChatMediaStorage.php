<?php

namespace App\Services\OrderChat;

use App\Models\OrderConversationMessage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * ที่เก็บรูป/ข้อความเสียงของแชทออเดอร์ — ไฟล์ส่วนตัวเสมอ
 *
 *   - r2    : Cloudflare R2 (กุญแจ ORDER_CHAT_R2_* หรือชุดเดียวกับเสียงดูดวง) · เปิดด้วย presigned URL อายุสั้น
 *   - local : storage ภายในเครื่อง (ดิสก์ local — ไม่อยู่ใต้ public) · เปิดผ่าน route ลงชื่อ order-chat.media
 *
 * driver = auto: มีกุญแจ R2 ครบ → R2 (อัปโหลดล้ม = ตกไปเก็บในเครื่อง ไม่ให้ข้อความหาย) · ไม่ครบ → local
 * แต่ละข้อความจำ media_disk ของตัวเอง — เปลี่ยนค่าทีหลังไฟล์เก่ายังเปิด/ลบได้
 */
class OrderChatMediaStorage
{
    public const DISK_R2 = 'r2';

    public const DISK_LOCAL = 'local';

    /**
     * ดิสก์ที่จะใช้เก็บไฟล์ใหม่
     */
    public function preferredDisk(): string
    {
        $driver = (string) config('order_chat.media.driver', 'auto');

        if ($driver === self::DISK_LOCAL) {
            return self::DISK_LOCAL;
        }

        return $this->r2Configured() ? self::DISK_R2 : self::DISK_LOCAL;
    }

    /**
     * ตั้งค่า R2 ครบหรือไม่ (+ มีแพ็กเกจ S3)
     */
    public function r2Configured(): bool
    {
        $cfg = (array) config('order_chat.media.r2', []);
        foreach (['account_id', 'access_key_id', 'secret_access_key', 'bucket'] as $key) {
            if (empty($cfg[$key])) {
                return false;
            }
        }

        return class_exists(\League\Flysystem\AwsS3V3\AwsS3V3Adapter::class);
    }

    /**
     * เก็บไฟล์ → [disk, path, mime, size]
     *
     * @return array{disk: string, path: string, mime: string, size: int}
     *
     * @throws OrderChatException
     */
    public function store(UploadedFile $file, string $kind, int $conversationId, string $extension, string $mime): array
    {
        $path = trim((string) config('order_chat.media.prefix', 'order-chat'), '/')
            .'/'.now()->format('Y/m').'/'.$conversationId.'/'.$kind.'-'.Str::uuid()->toString().'.'.$extension;
        $size = (int) $file->getSize();

        $disk = $this->preferredDisk();
        if ($disk === self::DISK_R2) {
            try {
                $stream = fopen($file->getRealPath(), 'rb');
                $this->r2()->put($path, $stream, ['ContentType' => $mime, 'CacheControl' => 'private, max-age=3600']);
                if (is_resource($stream)) {
                    fclose($stream);
                }

                return ['disk' => self::DISK_R2, 'path' => $path, 'mime' => $mime, 'size' => $size];
            } catch (\Throwable $e) {
                Log::warning('OrderChatMedia: R2 upload failed, falling back to local disk', ['error' => $e->getMessage()]);
            }
        }

        try {
            $stored = Storage::disk('local')->putFileAs(dirname($path), $file, basename($path));
            if ($stored === false) {
                throw new \RuntimeException('putFileAs returned false');
            }
        } catch (\Throwable $e) {
            Log::error('OrderChatMedia: local store failed', ['error' => $e->getMessage()]);

            throw OrderChatException::make(OrderChatException::MEDIA_FAILED, 'อัปโหลดไฟล์ไม่สำเร็จ ลองใหม่อีกครั้งนะ', 500);
        }

        return ['disk' => self::DISK_LOCAL, 'path' => $path, 'mime' => $mime, 'size' => $size];
    }

    /**
     * ลิงก์เปิดไฟล์อายุสั้น (null = ไม่มีไฟล์/ถูกลบแล้ว)
     */
    public function url(OrderConversationMessage $message): ?string
    {
        if (! $message->hasMedia()) {
            return null;
        }

        $ttl = now()->addMinutes(max(5, (int) config('order_chat.media.url_ttl_minutes', 60)));

        try {
            if ($message->media_disk === self::DISK_R2) {
                return $this->r2()->temporaryUrl((string) $message->media_path, $ttl);
            }

            return URL::temporarySignedRoute('order-chat.media', $ttl, ['message' => $message->id]);
        } catch (\Throwable $e) {
            Log::warning('OrderChatMedia: url failed', ['message_id' => $message->id, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * ลบไฟล์ (ไม่มีไฟล์อยู่แล้ว = ถือว่าสำเร็จ)
     */
    public function delete(?string $disk, ?string $path): bool
    {
        if (! $path) {
            return true;
        }

        try {
            return $disk === self::DISK_R2
                ? (bool) $this->r2()->delete($path)
                : (Storage::disk('local')->exists($path) ? Storage::disk('local')->delete($path) : true);
        } catch (\Throwable $e) {
            Log::info('OrderChatMedia: delete failed', ['disk' => $disk, 'path' => $path, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * ส่งไฟล์ในเครื่องขึ้น R2 (ไม่มีทางสำรองลงเครื่อง — ล้ม = throw ให้ผู้เรียกลองใหม่)
     */
    public function putFileToR2(string $localFile, string $path, string $mime): void
    {
        $stream = fopen($localFile, 'rb');
        if ($stream === false) {
            throw new \RuntimeException('cannot open '.basename($localFile));
        }

        try {
            if (! $this->r2()->put($path, $stream, ['ContentType' => $mime, 'CacheControl' => 'private, no-store'])) {
                throw new \RuntimeException('R2 put returned false');
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /**
     * ลิงก์เปิดไฟล์บน R2 อายุสั้น
     */
    public function r2TemporaryUrl(string $path, int $minutes): string
    {
        return $this->r2()->temporaryUrl($path, now()->addMinutes($minutes));
    }

    /**
     * ดิสก์ R2 (สร้างตอนใช้ ไม่ต้องแก้ config/filesystems)
     */
    protected function r2(): Filesystem
    {
        $cfg = (array) config('order_chat.media.r2', []);
        if (! $this->r2Configured()) {
            throw new \RuntimeException('Order chat R2 is not configured');
        }

        return Storage::build([
            'driver' => 's3',
            'key' => $cfg['access_key_id'],
            'secret' => $cfg['secret_access_key'],
            'region' => 'auto',
            'bucket' => $cfg['bucket'],
            'endpoint' => 'https://'.$cfg['account_id'].'.r2.cloudflarestorage.com',
            'use_path_style_endpoint' => false,
            'throw' => true,
        ]);
    }
}
