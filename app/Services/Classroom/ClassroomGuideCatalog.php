<?php

namespace App\Services\Classroom;

use App\Services\Marketplace\MarketTimeouts;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

/**
 * 📖 คู่มือใช้งานทีละขั้นจากหน้าจอจริง (ห้องเรียน) — อ่านจาก resources/classroom-guides/
 *
 * - {slug}.json        เนื้อหา: บท → ขั้นตอน → หน้าจอที่ถ่าย + จุดชี้ (marks) พร้อมคำอธิบาย
 * - {slug}.shots.json  ผลจากสคริปต์ถ่ายภาพ (scripts/classroom-guides/capture.cjs): ไฟล์ภาพ + ตำแหน่งจุดชี้เป็น % ของภาพ
 *
 * ภาพเก็บที่ public/images/classroom/guides/{slug}/{step}.webp — หน้าจอเปลี่ยน = รันสคริปต์ถ่ายใหม่ ไม่ต้องแก้โค้ด
 * ตัวเลขกติกาในข้อความ ({no_rider_buyer_cancel_minutes} ฯลฯ) แทนค่าจากค่าตั้งระบบตอนแสดงผล → ตรงกับกติกาจริงเสมอ
 * ไม่มีตาราง/ไม่นับความคืบหน้าฝั่งเซิร์ฟเวอร์ (คู่มืออ่านทบทวนได้ตลอด ไม่ผูกกับการสอบ)
 */
class ClassroomGuideCatalog
{
    /** slug ที่ใช้ได้ (กันอ่านไฟล์นอกโฟลเดอร์) */
    public const SLUG_PATTERN = '/^[a-z0-9][a-z0-9-]{1,40}$/';

    /** @var array<string, array<string, mixed>|null> */
    private array $memo = [];

    public function __construct(private readonly MarketTimeouts $timeouts) {}

    /**
     * คู่มือทั้งหมด (สรุป) — เรียงตาม role ผู้ขาย → ไรเดอร์ → ผู้ซื้อ
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        $out = [];
        foreach (glob($this->dir().'/*.json') ?: [] as $file) {
            $slug = basename($file, '.json');
            if (str_ends_with($slug, '.shots') || ! preg_match(self::SLUG_PATTERN, $slug)) {
                continue;
            }
            $guide = $this->find($slug);
            if ($guide !== null) {
                $out[] = $this->summary($guide);
            }
        }

        $order = ['seller' => 1, 'rider' => 2, 'buyer' => 3];
        usort($out, fn ($a, $b) => [($order[$a['role']] ?? 9), $a['slug']] <=> [($order[$b['role']] ?? 9), $b['slug']]);

        return $out;
    }

    /**
     * คู่มือตาม role (ใช้วางลิงก์ในหน้าคอร์ส)
     *
     * @return array<int, array<string, mixed>>
     */
    public function forRole(string $role): array
    {
        return array_values(array_filter($this->all(), fn ($g) => $g['role'] === $role));
    }

    /**
     * คู่มือเต็ม 1 เล่ม พร้อมภาพ/จุดชี้/ลิงก์ไปหน้าจริง — ไม่พบ = null
     *
     * @return array<string, mixed>|null
     */
    public function find(string $slug): ?array
    {
        if (! preg_match(self::SLUG_PATTERN, $slug)) {
            return null;
        }
        if (array_key_exists($slug, $this->memo)) {
            return $this->memo[$slug];
        }

        return $this->memo[$slug] = $this->load($slug);
    }

    /**
     * @param  array<string, mixed>  $guide
     * @return array<string, mixed>
     */
    public function summary(array $guide): array
    {
        $steps = 0;
        foreach ($guide['chapters'] as $chapter) {
            $steps += count($chapter['steps']);
        }

        $cover = null;
        foreach ($guide['chapters'] as $chapter) {
            foreach ($chapter['steps'] as $step) {
                if ($step['image_url'] !== null) {
                    $cover = $step['image_url'];
                    break 2;
                }
            }
        }

        return [
            'slug' => $guide['slug'],
            'role' => $guide['role'],
            'title' => $guide['title'],
            'summary' => $guide['summary'],
            'chapter_count' => count($guide['chapters']),
            'step_count' => $steps,
            'cover_url' => $cover,
            'chapters' => array_map(fn ($c) => ['slug' => $c['slug'], 'icon' => $c['icon'], 'title' => $c['title'], 'step_count' => count($c['steps'])], $guide['chapters']),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function load(string $slug): ?array
    {
        $raw = $this->readJson($this->dir()."/{$slug}.json");
        if (! is_array($raw) || empty($raw['chapters']) || ! is_array($raw['chapters'])) {
            return null;
        }
        $shots = $this->readJson($this->dir()."/{$slug}.shots.json") ?? [];
        $vars = $this->ruleValues();

        $chapters = [];
        $number = 0;
        foreach ($raw['chapters'] as $chapter) {
            $steps = [];
            foreach ((array) ($chapter['steps'] ?? []) as $step) {
                $number++;
                $id = (string) ($step['id'] ?? '');
                $shot = is_array($shots[$id] ?? null) ? $shots[$id] : null;
                $boxes = is_array($shot['marks'] ?? null) ? $shot['marks'] : [];
                $image = $shot && ! empty($shot['image']) && is_file(public_path($shot['image'])) ? $shot['image'] : null;

                $marks = [];
                foreach ((array) ($step['marks'] ?? []) as $i => $mark) {
                    $box = $image !== null && is_array($boxes[$i] ?? null) ? $boxes[$i] : null;
                    $marks[] = [
                        'n' => $i + 1,
                        'text' => $this->fill((string) ($mark['text'] ?? ''), $vars),
                        'box' => $box ? [
                            'x' => (float) $box['x'], 'y' => (float) $box['y'],
                            'w' => (float) $box['w'], 'h' => (float) $box['h'],
                        ] : null,
                    ];
                }

                $route = (string) ($step['open'] ?? '');
                $steps[] = [
                    'id' => $id,
                    'number' => $number,
                    'title' => $this->fill((string) ($step['title'] ?? ''), $vars),
                    'body' => $this->fill((string) ($step['body'] ?? ''), $vars),
                    'tip' => isset($step['tip']) ? $this->fill((string) $step['tip'], $vars) : null,
                    'warn' => isset($step['warn']) ? $this->fill((string) $step['warn'], $vars) : null,
                    'image_url' => $image !== null ? asset($image).'?v='.filemtime(public_path($image)) : null,
                    'image_width' => (int) ($shot['width'] ?? 0),
                    'image_height' => (int) ($shot['height'] ?? 0),
                    'marks' => $marks,
                    'open_url' => $route !== '' && Route::has($route) ? route($route) : null,
                ];
            }

            $chapters[] = [
                'slug' => (string) ($chapter['slug'] ?? ''),
                'icon' => (string) ($chapter['icon'] ?? '📘'),
                'title' => (string) ($chapter['title'] ?? ''),
                'summary' => (string) ($chapter['summary'] ?? ''),
                'steps' => $steps,
            ];
        }

        return [
            'slug' => $slug,
            'role' => (string) ($raw['role'] ?? ''),
            'title' => (string) ($raw['title'] ?? ''),
            'summary' => (string) ($raw['summary'] ?? ''),
            'captured_note' => (string) ($raw['captured_note'] ?? ''),
            'chapters' => $chapters,
        ];
    }

    /**
     * ตัวเลขกติกาจริงจากค่าตั้งระบบ (แอดมินเปลี่ยนแล้วคู่มือเปลี่ยนตาม)
     *
     * @return array<string, string>
     */
    private function ruleValues(): array
    {
        return [
            '{no_rider_buyer_cancel_minutes}' => (string) $this->timeouts->noRiderBuyerCancelMinutes(),
            '{no_rider_auto_cancel_minutes}' => (string) $this->timeouts->noRiderAutoCancelMinutes(),
        ];
    }

    /**
     * @param  array<string, string>  $vars
     */
    private function fill(string $text, array $vars): string
    {
        return strtr($text, $vars);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readJson(string $path): ?array
    {
        if (! is_file($path)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($path), true);
        if (! is_array($data)) {
            Log::warning('Classroom guide JSON อ่านไม่ได้', ['file' => basename($path)]);

            return null;
        }

        return $data;
    }

    private function dir(): string
    {
        return resource_path('classroom-guides');
    }
}
