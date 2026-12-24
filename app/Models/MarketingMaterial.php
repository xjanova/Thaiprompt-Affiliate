<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * รายการในคลังสื่อการตลาด (เอกสาร/รูปให้โหลด หรือคลิป YouTube ของช่องไทยพร้อม)
 *
 * ไฟล์จริงอยู่ใน disk local (ไม่เปิดสาธารณะ) โหลดผ่าน MarketingLibraryController ที่ตรวจสิทธิ์ทุกครั้ง
 *
 * @property int $id
 * @property string $slug
 * @property string $kind file|clip
 * @property string $category
 * @property string $title
 * @property string|null $description
 * @property array<int, string> $audiences กลุ่มสิทธิ์ที่เห็นรายการนี้
 * @property array<int, array{key: string, label: string, path: string, name: string, mime: string, size: int, import?: string}>|null $files
 * @property string|null $cover_path
 * @property bool $cover_is_auto
 * @property string|null $youtube_id
 * @property bool $is_short
 * @property int|null $duration_seconds
 * @property int $sort_order
 * @property bool $is_active
 * @property int $download_count
 */
class MarketingMaterial extends Model
{
    use SoftDeletes;

    public const KIND_FILE = 'file';

    public const KIND_CLIP = 'clip';

    protected $fillable = [
        'slug', 'kind', 'category', 'title', 'description', 'audiences', 'files', 'cover_path', 'cover_is_auto',
        'youtube_id', 'is_short', 'duration_seconds', 'sort_order', 'is_active',
    ];

    protected $casts = [
        'audiences' => 'array',
        'files' => 'array',
        'cover_is_auto' => 'boolean',
        'is_short' => 'boolean',
        'is_active' => 'boolean',
        'duration_seconds' => 'integer',
        'sort_order' => 'integer',
        'download_count' => 'integer',
    ];

    /** ที่อยู่ไฟล์บนเครื่องเซิร์ฟเวอร์ไม่ต้องหลุดไปกับ JSON */
    protected $hidden = ['files', 'cover_path'];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public function isClip(): bool
    {
        return $this->kind === self::KIND_CLIP;
    }

    /**
     * ไฟล์ตามรหัส (null = ไม่มีไฟล์นี้)
     *
     * @return array{key: string, label: string, path: string, name: string, mime: string, size: int}|null
     */
    public function file(string $key): ?array
    {
        foreach ($this->files ?? [] as $file) {
            if (($file['key'] ?? null) === $key) {
                return $file;
            }
        }

        return null;
    }

    /** ลิงก์ดูบน YouTube (คลิปแนวตั้งเปิดแบบ Shorts) */
    public function youtubeUrl(): ?string
    {
        if (! $this->youtube_id) {
            return null;
        }

        return $this->is_short
            ? 'https://www.youtube.com/shorts/'.$this->youtube_id
            : 'https://www.youtube.com/watch?v='.$this->youtube_id;
    }

    public function thumbnailUrl(): ?string
    {
        return $this->youtube_id ? 'https://i.ytimg.com/vi/'.$this->youtube_id.'/hqdefault.jpg' : null;
    }

    public function durationLabel(): ?string
    {
        $s = (int) $this->duration_seconds;

        return $s > 0 ? sprintf('%d:%02d', intdiv($s, 60), $s % 60) : null;
    }
}
