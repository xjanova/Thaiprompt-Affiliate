<?php

namespace App\Console\Commands;

use App\Models\MarketingMaterial;
use App\Services\MarketingLibraryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * นำเอกสารการตลาดชุดหนึ่งเข้าคลัง จากโฟลเดอร์ที่มี manifest.json
 *
 * manifest.json = [{slug, title, description, category, audiences[], sort, cover, files: [{label, path, name}]}]
 * คลิปที่ใส่รหัสใน git ไม่ได้ (คลิปภายใน): {kind: "clip", slug, title, category, audiences[], sort, youtube_id, is_short, duration}
 *
 * รันซ้ำได้: slug เดิม = เปลี่ยนเฉพาะไฟล์ที่เคยนำเข้า ชื่อ สิทธิ์ ชื่อปุ่ม ปก และไฟล์ที่แอดมินเพิ่ม/แก้เองคงไว้
 * รายการที่แอดมินลบแล้วจะไม่กลับมา นอกจากใส่ --restore · ตรวจครบทุกรายการก่อนเริ่มเขียน
 * บน production ต้องรันด้วยผู้ใช้เจ้าของเว็บ (admin) ไม่ใช่ root ไม่งั้นเว็บเปิดไฟล์ไม่ได้
 */
class ImportMarketingLibrary extends Command
{
    protected $signature = 'marketing:library-import {folder : โฟลเดอร์ที่มี manifest.json} {--dry-run : ตรวจอย่างเดียว ไม่บันทึก} {--restore : นำรายการที่แอดมินลบไปแล้วกลับมาด้วย}';

    protected $description = 'นำเอกสารการตลาดเข้าคลังให้สมาชิกโหลดตามสิทธิ์';

    public function handle(MarketingLibraryService $library): int
    {
        // โฟลเดอร์ที่ root สร้างเป็น 0700 เว็บเข้าไม่ได้ สมาชิกจะเจอ 404 ทุกไฟล์ทั้งที่คำสั่งบอกว่าสำเร็จ
        if (function_exists('posix_geteuid') && posix_geteuid() === 0 && ! app()->runningUnitTests()) {
            $this->error('ห้ามรันด้วย root ให้รันด้วยผู้ใช้เจ้าของเว็บ');

            return self::FAILURE;
        }

        $folder = realpath((string) $this->argument('folder'));
        if (! $folder || ! is_file($folder.'/manifest.json')) {
            $this->error('ไม่พบ manifest.json ในโฟลเดอร์นี้');

            return self::FAILURE;
        }

        $items = json_decode((string) File::get($folder.'/manifest.json'), true);
        $errors = $this->check($library, is_array($items) ? $items : [], $folder);
        if ($errors !== []) {
            array_map(fn ($e) => $this->error($e), $errors);

            return self::FAILURE;
        }

        $done = 0;
        foreach ($items as $item) {
            $material = $this->existing($item);
            if ($material?->trashed() && ! $this->option('restore')) {
                $this->warn("ข้าม: {$item['slug']} แอดมินลบไปแล้ว (ใส่ --restore ถ้าจะนำกลับ)");

                continue;
            }
            $done++;
            if ($this->option('dry-run')) {
                $this->line("ผ่าน: {$item['slug']} (".$this->describe($item, $material).')');

                continue;
            }
            $material ??= new MarketingMaterial(['slug' => $item['slug']]);
            $this->isClip($item) ? $this->importClip($item, $material) : $this->importFiles($library, $item, $material, $folder);
        }
        $this->info(($this->option('dry-run') ? 'ตรวจครบ ' : 'นำเข้าแล้ว ').$done.' รายการ');

        return self::SUCCESS;
    }

    /** @param  array<string, mixed>  $item */
    private function isClip(array $item): bool
    {
        return ($item['kind'] ?? MarketingMaterial::KIND_FILE) === MarketingMaterial::KIND_CLIP;
    }

    /**
     * รายการเดิมในคลัง รวมที่แอดมินลบไปแล้ว (คลิปเทียบจากรหัสคลิปด้วย เพราะแอดมินอาจเพิ่มเองไว้ก่อน)
     *
     * @param  array<string, mixed>  $item
     */
    private function existing(array $item): ?MarketingMaterial
    {
        return MarketingMaterial::withTrashed()->where('slug', $item['slug'])
            ->when($this->isClip($item), fn ($q) => $q->orWhere('youtube_id', $item['youtube_id']))
            ->first();
    }

    /** @param  array<string, mixed>  $item */
    private function describe(array $item, ?MarketingMaterial $material): string
    {
        if ($this->isClip($item)) {
            return $material ? 'คลิป มีแล้ว ไม่เปลี่ยน' : 'คลิปใหม่';
        }
        $old = count(array_filter($material->files ?? [], fn ($f) => isset($f['import'])));

        return count($item['files']).' ไฟล์'.($old > 0 ? " แทนที่ไฟล์นำเข้าเดิม {$old} ไฟล์" : '');
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, string>
     */
    private function check(MarketingLibraryService $library, array $items, string $folder): array
    {
        if ($items === []) {
            return ['manifest.json ว่างหรืออ่านไม่ได้'];
        }

        $errors = [];
        $slugs = [];
        foreach ($items as $i => $item) {
            $slug = (string) ($item['slug'] ?? '');
            $at = $slug !== '' ? $slug : 'รายการที่ '.($i + 1);
            if (! preg_match('/^[a-z0-9][a-z0-9-]{1,78}$/', $slug) || isset($slugs[$slug])) {
                $errors[] = "$at: slug ไม่ถูกต้องหรือซ้ำ";
            }
            $slugs[$slug] = true;
            $title = $item['title'] ?? null;
            $categories = config('marketing_library.'.($this->isClip($item) ? 'clip' : 'file').'_categories');
            if (! is_string($title) || blank($title) || mb_strlen($title) > 150 || mb_strlen((string) ($item['description'] ?? '')) > 500 || ! isset($categories[$item['category'] ?? ''])) {
                $errors[] = "$at: ชื่อ คำอธิบาย หรือหมวดไม่ถูกต้อง";
            }
            $audiences = (array) ($item['audiences'] ?? []);
            if ($audiences === [] || array_diff($audiences, array_keys(config('marketing_library.audiences'))) !== []) {
                $errors[] = "$at: กลุ่มสิทธิ์ไม่ถูกต้อง";
            }
            if (array_intersect($audiences, MarketingLibraryService::blockedAudiences($item['category'] ?? null)) !== []) {
                $errors[] = "$at: หมวดนี้เปิดให้คนทั่วไปไม่ได้";
            }
            if ($this->isClip($item)) {
                if (! preg_match('/^[A-Za-z0-9_-]{11}$/', (string) ($item['youtube_id'] ?? ''))) {
                    $errors[] = "$at: รหัสคลิปไม่ถูกต้อง";
                } elseif (! ($clip = $library->checkClip($item['youtube_id']))['ok']) {
                    $errors[] = "$at: ".$clip['error'];
                }

                continue;
            }

            $files = (array) ($item['files'] ?? []);
            $paths = array_filter(array_column($files, 'path'), 'is_string');
            if ($files === [] || count($paths) !== count($files) || count(array_unique($paths)) !== count($paths)) {
                $errors[] = "$at: ไม่มีไฟล์ หรือไฟล์ซ้ำ";
            }
            if (filled($item['cover'] ?? null)) {
                $paths[] = $cover = (string) $item['cover'];
                $size = @getimagesize($folder.'/'.$cover);
                if (! $size || $size[0] * $size[1] > MarketingLibraryService::MAX_COVER_PIXELS) {
                    $errors[] = "$at: รูปปกเปิดไม่ได้ หรือใหญ่เกินไป";
                }
            }
            foreach ($paths as $path) {
                $real = realpath($folder.'/'.$path);
                if (! $real || ! is_file($real) || ! str_starts_with($real, $folder.DIRECTORY_SEPARATOR)
                    || ! $library->contentMatches($real, pathinfo($real, PATHINFO_EXTENSION))) {
                    $errors[] = "$at: ไม่พบไฟล์ หรือชนิดไฟล์ไม่รองรับ ($path)";
                }
            }
        }

        return $errors;
    }

    /** @param  array<string, mixed>  $item */
    private function importFiles(MarketingLibraryService $library, array $item, MarketingMaterial $material, string $folder): void
    {
        $isNew = ! $material->exists || $material->trashed();
        $before = $material->files ?? [];
        $oldCover = $material->cover_path;
        $labels = array_column(array_filter($before, fn ($f) => isset($f['import'])), 'label', 'import');
        $added = [];
        $cover = null;

        try {
            foreach ($item['files'] as $file) {
                $ext = pathinfo($file['path'], PATHINFO_EXTENSION);
                // import = ที่อยู่ในชุดนำเข้า ใช้แยกจากไฟล์ที่แอดมินเพิ่มเอง และจำชื่อปุ่มที่แอดมินแก้ไว้
                $added[] = $library->storeFile(
                    $item['slug'], $folder.'/'.$file['path'], $ext,
                    $labels[$file['path']] ?? $file['label'] ?? strtoupper($ext), $file['name'] ?? $item['title']
                ) + ['import' => $file['path']];
            }
            // ปกที่แอดมินเลือกเองไม่แตะ
            if (filled($item['cover'] ?? null) && (! $oldCover || $material->cover_is_auto)) {
                $cover = $library->storeCover($item['slug'], $folder.'/'.$item['cover']);
                $cover ? $material->fill(['cover_path' => $cover, 'cover_is_auto' => true]) : $this->warn("{$item['slug']}: ทำรูปปกไม่ได้ ใช้ปกเดิม");
            }

            $material->files = [...$added, ...array_values(array_filter($before, fn ($f) => ! isset($f['import'])))];
            // ชื่อ สิทธิ์ หมวด ลำดับ และการเปิด/ปิด ตั้งเฉพาะครั้งแรก — นำเข้าฉบับใหม่ต้องไม่ทับที่แอดมินปรับไว้
            if ($isNew) {
                $material->fill(['kind' => MarketingMaterial::KIND_FILE, 'description' => $item['description'] ?? null] + $this->firstValues($item));
            }
            $material->deleted_at = null;
            $material->save();
        } catch (\Throwable $e) {
            // บันทึกไม่สำเร็จ → ลบไฟล์ที่เพิ่งคัดลอก ของเดิมยังใช้ได้ครบ
            $library->deletePaths([...array_column($added, 'path'), $cover]);

            throw $e;
        }

        $library->deletePaths([...array_column(array_filter($before, fn ($f) => isset($f['import'])), 'path'), $cover ? $oldCover : null]);
        $this->line(($isNew ? 'เพิ่ม: ' : 'เปลี่ยนไฟล์: ').$item['slug']);
    }

    /**
     * คลิปไม่มีไฟล์ให้เปลี่ยน มีอยู่แล้วจึงไม่แตะ
     *
     * @param  array<string, mixed>  $item
     */
    private function importClip(array $item, MarketingMaterial $material): void
    {
        if ($material->exists && ! $material->trashed()) {
            $this->line('มีแล้ว: '.$item['slug']);

            return;
        }
        $material->fill([
            'kind' => MarketingMaterial::KIND_CLIP,
            'youtube_id' => $item['youtube_id'],
            'is_short' => (bool) ($item['is_short'] ?? false),
            'duration_seconds' => isset($item['duration']) ? (int) $item['duration'] : null,
        ] + $this->firstValues($item));
        $material->deleted_at = null;
        $material->save();
        $this->line('เพิ่ม: '.$item['slug']);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function firstValues(array $item): array
    {
        return [
            'title' => $item['title'],
            'category' => $item['category'],
            'audiences' => array_values($item['audiences']),
            'sort_order' => (int) ($item['sort'] ?? 0),
            'is_active' => true,
        ];
    }
}
