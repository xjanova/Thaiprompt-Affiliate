<?php

namespace App\Services;

use App\Models\FreshMarketSeller;
use App\Models\MarketingMaterial;
use App\Models\MlmMember;
use App\Models\Rider;
use App\Models\User;
use App\Models\VendorStore;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * คลังสื่อการตลาด — ใครเห็นอะไร และส่งไฟล์ออกอย่างไร
 *
 * กติกาสิทธิ์ (config marketing_library.audiences):
 *  - แต่ละรายการมีกลุ่มที่เห็นได้หลายกลุ่ม แอดมินติ๊กเอง
 *  - กลุ่มของผู้ใช้คิดสดจากสถานะจริงทุกครั้ง (ร้าน/ไรเดอร์/นักธุรกิจ/รายชื่อคีย์แมน/ไอดี CEO)
 *    ถูกถอดสิทธิ์แล้วโหลดไม่ได้ทันที แม้มีลิงก์เดิม
 *  - ผู้จัดการเขตนับเฉพาะคนที่บริษัทอนุมัติ การจองเขตบนแผนที่เฉยๆ ไม่ได้สิทธิ์
 */
class MarketingLibraryService
{
    /** นามสกุลที่รับ => ชนิดไฟล์ที่ส่งออก (ไม่รับ HTML/SVG/สคริปต์) */
    public const TYPES = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    ];

    /** รูปใหญ่กว่านี้ (ไฟล์โรงพิมพ์) เปิดแล้วหน่วยความจำไม่พอ */
    public const MAX_COVER_PIXELS = 40_000_000;

    public function __construct(private readonly ZoneMapService $zones) {}

    // ── สิทธิ์ ────────────────────────────────────────────────

    public function isAdmin(User $user): bool
    {
        return (bool) $user->is_super_admin || in_array($user->role, ['admin', 'super_admin'], true);
    }

    /**
     * กลุ่มสิทธิ์ของผู้ใช้ (รวมกลุ่มที่กลุ่มนั้นเห็นได้ด้วย)
     *
     * @return array<int, string>
     */
    public function audiencesFor(User $user): array
    {
        $all = array_keys(config('marketing_library.audiences'));
        if ($user->isSuspended()) {
            return [];
        }
        if ($this->isAdmin($user)) {
            return $all;
        }

        $gp = app(GpSplitService::class)->config();
        $own = array_filter([
            'member' => true,
            'seller' => $this->isSeller($user),
            'rider' => Rider::approved()->where('user_id', $user->id)->exists(),
            'business' => MlmMember::where('user_id', $user->id)->where('member_type', MlmMember::TYPE_BUSINESS)->where('status', 'active')->exists(),
            // คีย์แมน GP หรือผู้จัดการเขตที่บริษัทกำหนดไว้ (จองเขตเองบนแผนที่ไม่นับ)
            'keyman' => $this->zones->isKeyman($user) || in_array((int) $user->id, $gp['keymen_user_ids'], true),
            'executive' => $gp['ceo_user_id'] === (int) $user->id,
        ]);

        $granted = array_keys($own);
        foreach (array_keys($own) as $key) {
            array_push($granted, ...config("marketing_library.audiences.$key.includes", []));
        }

        return array_values(array_intersect($all, $granted));
    }

    private function isSeller(User $user): bool
    {
        $store = VendorStore::currentFor($user);
        if ($store && ! $store->isPendingApproval() && ! $store->isBlockedFromSelling()) {
            return true;
        }

        return FreshMarketSeller::where('user_id', $user->id)
            ->where('is_verified', true)
            ->where('is_suspended', false)
            ->exists();
    }

    /**
     * @param  array<int, string>|null  $audiences  กลุ่มของผู้ใช้ที่คิดไว้แล้ว (ไม่ส่ง = คิดให้)
     */
    public function canSee(User $user, MarketingMaterial $material, ?array $audiences = null): bool
    {
        if (! $material->is_active && ! $this->isAdmin($user)) {
            return false;
        }

        $allowed = $this->allowedAudiences($material);
        // ของที่เปิดให้สมาชิกทุกคนไม่ต้องไล่เช็คว่าเป็นร้าน/ไรเดอร์/คีย์แมนไหม (หน้าเดียวโหลดปกหลายสิบรูป)
        if ($audiences === null && $material->is_active && in_array('member', $allowed, true)) {
            return ! $user->isSuspended();
        }

        return array_intersect($allowed, $audiences ?? $this->audiencesFor($user)) !== [];
    }

    /**
     * กลุ่มที่เห็นรายการนี้ได้จริง — หมวดภายใน/คีย์แมนตัดกลุ่มทั่วไปออกเสมอ แม้ใน DB จะติ๊กไว้
     *
     * @return array<int, string>
     */
    public function allowedAudiences(MarketingMaterial $material): array
    {
        return array_values(array_diff($material->audiences ?? [], self::blockedAudiences($material->category)));
    }

    /**
     * กลุ่มที่ห้ามให้สิทธิ์ในหมวดนี้ (ว่าง = ให้ได้ทุกกลุ่ม)
     *
     * @return array<int, string>
     */
    public static function blockedAudiences(?string $category): array
    {
        return in_array($category, config('marketing_library.restricted_categories'), true)
            ? array_values(array_diff(array_keys(config('marketing_library.audiences')), config('marketing_library.restricted_audiences')))
            : [];
    }

    /**
     * รายการที่ผู้ใช้เห็นได้ เรียงตามที่แอดมินจัด
     *
     * @return Collection<int, MarketingMaterial>
     */
    public function visibleTo(User $user, ?array $audiences = null): Collection
    {
        $audiences ??= $this->audiencesFor($user);

        return MarketingMaterial::active()->ordered()->get()
            ->filter(fn (MarketingMaterial $m) => $this->canSee($user, $m, $audiences))
            ->values();
    }

    /**
     * ป้ายกลุ่มที่ใช้โชว์บนการ์ด
     *
     * @param  array<int, string>  $keys
     * @return array<int, string>
     */
    public function audienceLabels(array $keys): array
    {
        return array_values(array_filter(array_map(fn ($k) => config("marketing_library.audiences.$k.label"), $keys)));
    }

    // ── ส่งไฟล์ ───────────────────────────────────────────────

    /**
     * ส่งไฟล์ให้โหลด หรือเปิดดูในเบราว์เซอร์ — ผู้เรียกต้องตรวจ canSee() ก่อนเสมอ
     */
    public function fileResponse(MarketingMaterial $material, string $key, Request $request, bool $inline = false): BinaryFileResponse
    {
        $file = $material->file($key);
        $path = $file ? $this->safePath((string) $file['path']) : null;
        abort_if($path === null, 404, 'ไม่พบไฟล์นี้ อาจถูกเปลี่ยนเป็นฉบับใหม่แล้ว');

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = self::TYPES[$ext] ?? 'application/octet-stream';
        // เปิดดูในหน้าได้เฉพาะ PDF กับรูป ที่เหลือโหลดอย่างเดียว
        $inline = $inline && $ext !== 'pptx';
        $headers = ['Content-Type' => $mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=0, no-store'];
        $name = $this->downloadName((string) $file['name'], $ext);

        // โหลดเป็นช่วง (Range) ของไฟล์เดียวกัน นับครั้งแรกครั้งเดียว
        $range = (string) $request->header('Range');
        if (! $inline && ! $request->isMethod('HEAD') && ($range === '' || str_starts_with($range, 'bytes=0-'))) {
            DB::table('marketing_materials')->where('id', $material->id)->increment('download_count');
        }

        // BinaryFileResponse ตั้ง Cache-Control เป็น public เอง ต้องสั่งกลับเป็น private หลังสร้าง
        return ($inline ? response()->file($path, $headers) : response()->download($path, $name, $headers))->setPrivate();
    }

    public function coverResponse(MarketingMaterial $material): BinaryFileResponse
    {
        $path = $this->safePath((string) $material->cover_path);
        abort_if($path === null, 404);

        return response()->file($path, [
            'Content-Type' => 'image/jpeg', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=86400',
        ])->setPrivate();
    }

    /** ที่อยู่ไฟล์จริง เฉพาะไฟล์ที่อยู่ในโฟลเดอร์คลังเท่านั้น (กันค่าใน DB ชี้ออกนอกโฟลเดอร์) */
    private function safePath(string $relative): ?string
    {
        $disk = Storage::disk('local');
        $root = realpath($disk->path(config('marketing_library.directory')));
        $real = $relative !== '' ? realpath($disk->path($relative)) : false;

        return $root && $real && is_file($real) && str_starts_with($real, $root.DIRECTORY_SEPARATOR) ? $real : null;
    }

    /** ชื่อไฟล์ตอนโหลด: ตัดอักขระที่ระบบไฟล์ห้าม และนามสกุลตรงกับไฟล์จริงเสมอ */
    private function downloadName(string $name, string $ext): string
    {
        $base = trim((string) preg_replace('/[\\\\\/:*?"<>|%\x00-\x1f]+/u', '-', pathinfo($name, PATHINFO_FILENAME)), ' .-');

        return ($base !== '' ? Str::limit($base, 90, '') : 'thaiprompt').'.'.$ext;
    }

    // ── เก็บไฟล์ (แอดมิน / คำสั่งนำเข้า) ────────────────────────

    /** เนื้อไฟล์ตรงกับนามสกุลจริง (กันไฟล์อื่นที่เปลี่ยนนามสกุลมา) */
    public function contentMatches(string $path, string $ext): bool
    {
        $head = (string) @file_get_contents($path, false, null, 0, 8);
        $ext = strtolower($ext);

        return match ($ext) {
            'pdf' => str_starts_with($head, '%PDF-'),
            'pptx' => str_starts_with($head, "PK\x03\x04"),
            'jpg', 'jpeg', 'png', 'webp' => (@getimagesize($path)['mime'] ?? null) === self::TYPES[$ext],
            default => false,
        };
    }

    /**
     * เก็บไฟล์ 1 ชิ้นเข้าคลัง คืนข้อมูลที่ใช้บันทึกในคอลัมน์ files
     *
     * @return array{key: string, label: string, path: string, name: string, mime: string, size: int}
     */
    public function storeFile(string $slug, string $source, string $ext, string $label, string $name): array
    {
        $ext = strtolower($ext);
        if (! $this->contentMatches($source, $ext)) {
            throw new \InvalidArgumentException('ชนิดไฟล์นี้ไม่รองรับ หรือเนื้อไฟล์ไม่ตรงกับนามสกุล');
        }

        $key = Str::lower(Str::random(12));
        $path = config('marketing_library.directory').'/'.$slug.'/'.$key.'.'.$ext;
        $stream = fopen($source, 'rb');
        if ($stream === false || ! Storage::disk('local')->put($path, $stream)) {
            throw new \RuntimeException('เก็บไฟล์ไม่สำเร็จ');
        }
        if (is_resource($stream)) {
            fclose($stream);
        }

        return ['key' => $key, 'label' => $label, 'path' => $path, 'name' => $name, 'mime' => self::TYPES[$ext], 'size' => (int) filesize($source)];
    }

    /**
     * ย่อรูปปกเป็น JPG แล้วเก็บ (null = เปิดรูปไม่ได้)
     */
    public function storeCover(string $slug, string $source): ?string
    {
        $size = @getimagesize($source);
        $image = $size && $size[0] * $size[1] <= self::MAX_COVER_PIXELS ? @imagecreatefromstring((string) @file_get_contents($source)) : false;
        if (! $image) {
            return null;
        }

        [$w, $h] = [imagesx($image), imagesy($image)];
        $scale = min(1, 900 / max($w, $h));
        $canvas = imagecreatetruecolor(max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, imagesx($canvas), imagesy($canvas), $w, $h);

        ob_start();
        imagejpeg($canvas, null, 84);
        $jpeg = (string) ob_get_clean();

        $path = config('marketing_library.directory').'/'.$slug.'/cover-'.Str::lower(Str::random(8)).'.jpg';

        return Storage::disk('local')->put($path, $jpeg) ? $path : null;
    }

    /** @param  array<int, string|null>  $paths */
    public function deletePaths(array $paths): void
    {
        $prefix = config('marketing_library.directory').'/';
        foreach (array_filter($paths) as $path) {
            if (str_starts_with($path, $prefix) && ! str_contains($path, '..')) {
                Storage::disk('local')->delete($path);
            }
        }
    }

    public function uniqueSlug(string $title): string
    {
        do {
            $slug = Str::limit(Str::slug(Str::ascii($title)) ?: 'item', 50, '').'-'.Str::lower(Str::random(6));
        } while (MarketingMaterial::withTrashed()->where('slug', $slug)->exists());

        return $slug;
    }

    public static function sizeLabel(int $bytes): string
    {
        return $bytes >= 1048576 ? number_format($bytes / 1048576, 1).' MB' : number_format(max(1, $bytes / 1024)).' KB';
    }

    // ── คลิป ──────────────────────────────────────────────────

    /**
     * ตรวจว่าคลิปอยู่ในช่อง YouTube ของไทยพร้อมจริง (ถาม oEmbed ของ YouTube)
     *
     * @return array{ok: bool, title?: string, error?: string}
     */
    public function checkClip(string $youtubeId): array
    {
        try {
            $response = Http::timeout(8)->acceptJson()->get('https://www.youtube.com/oembed', [
                'format' => 'json', 'url' => 'https://www.youtube.com/watch?v='.$youtubeId,
            ]);
        } catch (\Throwable $e) {
            report($e);

            return ['ok' => false, 'error' => 'ติดต่อ YouTube ไม่ได้ ลองบันทึกใหม่อีกครั้ง'];
        }

        if ($response->serverError() || $response->status() === 429) {
            return ['ok' => false, 'error' => 'YouTube ยังไม่ตอบ ลองบันทึกใหม่อีกครั้ง'];
        }
        if (! $response->successful()) {
            return ['ok' => false, 'error' => 'ไม่พบคลิปนี้ หรือคลิปเป็นแบบส่วนตัว'];
        }

        $channel = config('marketing_library.channel');
        $path = strtolower(trim((string) parse_url((string) $response->json('author_url'), PHP_URL_PATH), '/'));
        if (! in_array($path, [strtolower($channel['handle']), strtolower('channel/'.$channel['id'])], true)) {
            return ['ok' => false, 'error' => 'คลิปนี้เป็นของช่อง "'.Str::limit((string) $response->json('author_name'), 60).'" ใส่ได้เฉพาะคลิปในช่อง '.$channel['title']];
        }

        return ['ok' => true, 'title' => (string) $response->json('title')];
    }

    /**
     * ใส่คลิปชุดแรกจาก config (มีรหัสคลิปนั้นอยู่แล้ว หรือแอดมินเคยลบ = ข้าม)
     */
    public function seedClips(): int
    {
        $added = 0;
        foreach (config('marketing_library.clips', []) as $i => [$id, $category, $short, $seconds, $title, $audiences]) {
            $material = MarketingMaterial::withTrashed()->firstOrCreate(['youtube_id' => $id], [
                'slug' => 'clip-'.Str::lower(str_replace(['_', '-'], ['u', 'd'], $id)).'-'.($i + 1),
                'kind' => MarketingMaterial::KIND_CLIP,
                'category' => $category,
                'title' => $title,
                'audiences' => $audiences,
                'is_short' => $short,
                'duration_seconds' => $seconds,
                'sort_order' => ($i + 1) * 10,
                'is_active' => true,
            ]);
            $added += (int) $material->wasRecentlyCreated;
        }

        return $added;
    }
}
