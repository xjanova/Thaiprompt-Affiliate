<?php

namespace App\Services\Classroom;

use App\Services\Eve\EveTourCatalog;
use App\Services\Marketplace\MarketTimeouts;
use App\Services\SellerPayoutService;
use App\Services\Shop\ExpressDeliveryService;
use App\Support\DirectPayment;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * 📖 คู่มือใช้งานทีละขั้นจากหน้าจอจริง (ห้องเรียน) — อ่านจาก resources/classroom-guides/
 *
 * - {slug}.json        เนื้อหา: บท → ขั้นตอน → หน้าจอที่ถ่าย + จุดชี้ (marks) พร้อมคำอธิบาย
 * - {slug}.shots.json  ผลจากสคริปต์ถ่ายภาพ (scripts/classroom-guides/capture.cjs): ไฟล์ภาพ + ตำแหน่งจุดชี้เป็น % ของภาพ
 *
 * เขียนเนื้อหาได้ 2 แบบ:
 * - chapters  เล่าเป็นขั้นตอนข้ามหลายหน้า (seller-shop) — เขียนจุดชี้และคำอธิบายเองทุกจุด
 * - topics    1 หน้าจอ = 1 บท (ครบทุกฟังก์ชัน) — เขียนแค่ ใช้เพื่ออะไร/ใช้อย่างไร/ข้อควรระวัง
 *             "คืออะไร" มาจาก config/eve_pages.php และคำอธิบายหมายเลขมาจากบทสอนของน้อง Eve (resources/eve-tours)
 *             ข้อความจึงมีที่แก้ที่เดียว ถ่ายภาพด้วย scripts/classroom-guides/capture-topics.cjs
 *             หน้าจอของแอปมือถือใช้ `screen` (ชื่อจอใน thaiprompt/app) แทน `page` แล้วใช้บทสอนของ Eve ฝั่งแอป
 *
 * web_only: true (ทั้งเล่มหรือเฉพาะบท) = ไม่ส่งไปแอปมือถือ (เรื่องสายงานและเงินดิจิทัลไม่อยู่ในแอปตามกติกาของร้านแอป)
 *
 * ภาพเก็บที่ public/images/classroom/guides/{slug}/{step}.webp — หน้าจอเปลี่ยน = รันสคริปต์ถ่ายใหม่ ไม่ต้องแก้โค้ด
 * ตัวเลขกติกาในข้อความ ({no_rider_buyer_cancel_minutes} ฯลฯ) แทนค่าจากค่าตั้งระบบตอนแสดงผล → ตรงกับกติกาจริงเสมอ
 * ไม่มีตาราง/ไม่นับความคืบหน้าฝั่งเซิร์ฟเวอร์ (คู่มืออ่านทบทวนได้ตลอด ไม่ผูกกับการสอบ)
 */
class ClassroomGuideCatalog
{
    /** slug ที่ใช้ได้ (กันอ่านไฟล์นอกโฟลเดอร์) */
    public const SLUG_PATTERN = '/^[a-z0-9][a-z0-9-]{1,40}$/';

    /** หมวดที่ผู้เรียนเลือกตามงานที่ทำ (ลำดับนี้ = ลำดับปุ่มในหน้าห้องเรียน) */
    public const CATEGORIES = [
        'start' => 'เริ่มต้นและบัญชี',
        'buy' => 'ซื้อของ',
        'seller' => 'ร้าน e-commerce',
        'market' => 'ตลาดไทยพร้อม',
        'rider' => 'ไรเดอร์',
        'wallet' => 'กระเป๋าเงินและยืนยันตัวตน',
        'team' => 'แนะนำเพื่อนและทีม',
        'learn' => 'ห้องเรียนเศรษฐีและรางวัล',
        'service' => 'บอทและบริการอื่น',
        'help' => 'แจ้งปัญหา',
    ];

    /** ขั้นทักทาย/ปิดท้ายของบทสอน Eve ที่ไม่ใช่จุดบนหน้าจอ */
    private const TOUR_CHATTER = ['intro', 'done', 'finish', 'end', 'outro', 'welcome'];

    /** เรื่องที่ห้ามอยู่ในแอปมือถือ (กติการ้านแอป) — ภาพหรือบทที่พูดถึงคำเหล่านี้แสดงเฉพาะบนเว็บ */
    private const WEB_ONLY_WORDS = '/คอมมิช|ค่าคอม|ค่าแนะนำ|สายงาน|แม่ทีม|นักธุรกิจ|เครือข่าย|ปันผล|ลงทุน|คริปโต|เงินดิจิทัล|บล็อกเชน|\bPV\b|TPIX|TPX|Crypto|Blockchain|Staking|Affiliate/iu';

    /** @var array<string, array<string, mixed>|null> */
    private array $memo = [];

    /** @var array<string, array{title: string, body: string, target: string|null}>|null */
    private array $tourSteps = [];

    public function __construct(
        private readonly MarketTimeouts $timeouts,
        private readonly EveTourCatalog $tours,
    ) {}

    /**
     * คู่มือทั้งหมด (สรุป) — เรียงตามหมวด แล้วตามลำดับในหมวด
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        $files = glob($this->dir().'/*.json') ?: [];
        // ไฟล์เปลี่ยน / โดเมนเปลี่ยน / หน้าที่ซ่อนเปลี่ยน = สรุปชุดใหม่ (อ่านครบทุกเล่มครั้งเดียวต่อรุ่น)
        $stamp = md5(url('/').'|'.implode(',', DirectPayment::hiddenPages()).'|'.implode('|', array_map(fn ($f) => basename($f).':'.@filemtime($f), $files)));

        try {
            return Cache::remember('classroom:guides:'.$stamp, 3600, fn () => $this->summaries($files));
        } catch (Throwable $e) {
            return $this->summaries($files);   // แคชล่ม → อ่านไฟล์ตรง
        }
    }

    /**
     * @param  array<int, string>  $files
     * @return array<int, array<string, mixed>>
     */
    private function summaries(array $files): array
    {
        $out = [];
        foreach ($files as $file) {
            $slug = basename($file, '.json');
            if (str_ends_with($slug, '.shots') || ! preg_match(self::SLUG_PATTERN, $slug)) {
                continue;
            }
            $guide = $this->find($slug);
            if ($guide !== null) {
                $app = $this->findForApp($slug);
                $out[] = $this->summary($guide) + ['app' => $app === null ? null : $this->summary($app)];
            }
        }

        $category = array_flip(array_keys(self::CATEGORIES));
        usort($out, fn ($a, $b) => [($category[$a['category']] ?? 99), $a['order'], $a['slug']] <=> [($category[$b['category']] ?? 99), $b['order'], $b['slug']]);

        return $out;
    }

    /**
     * คู่มือที่แอปมือถือแสดงได้ (ตัดเล่มและบทที่แสดงเฉพาะบนเว็บ จำนวนบทและภาพจึงตรงกับที่แอปเปิดเห็น)
     *
     * @return array<int, array<string, mixed>>
     */
    public function allForApp(): array
    {
        return array_values(array_filter(array_column($this->all(), 'app')));
    }

    /**
     * คู่มือเต็ม 1 เล่มสำหรับแอป — ตัดบท web_only กับภาพที่มีเรื่องห้ามอยู่ในแอป (WEB_ONLY_WORDS) และรวม "คืออะไร/ใช้เพื่ออะไร/ใช้อย่างไร" ไว้ในขั้นแรกของบท
     * (แอปทุกรุ่นรู้จักแค่ body/warn ของขั้น จึงอ่านได้ครบโดยไม่ต้องอัปเดตแอป)
     *
     * @return array<string, mixed>|null
     */
    public function findForApp(string $slug): ?array
    {
        $guide = $this->find($slug);
        if ($guide === null || $guide['web_only']) {
            return null;
        }

        $chapters = [];
        $number = 0;
        foreach ($guide['chapters'] as $chapter) {
            $about = implode(' ', [$chapter['title'], $chapter['what'], $chapter['why'], $chapter['warn'], ...$chapter['how']]);
            if ($chapter['web_only'] || preg_match(self::WEB_ONLY_WORDS, $about)) {
                continue;
            }
            // ภาพที่มีจุดพูดถึงเรื่องห้าม = ในภาพก็เห็นเรื่องนั้นด้วย จึงตัดทั้งภาพ ไม่ใช่แค่ข้อความ
            $steps = array_values(array_filter($chapter['steps'], fn ($step) => ! preg_match(
                self::WEB_ONLY_WORDS,
                implode(' ', [$step['title'], $step['body'], $step['tip'], $step['warn'], ...array_column($step['marks'], 'title'), ...array_column($step['marks'], 'text')]),
            )));
            if ($steps === []) {
                continue;
            }
            foreach ($steps as $i => $step) {
                $step['number'] = ++$number;
                if ($chapter['why'] !== '') {
                    $step['title'] = $chapter['title'].(count($steps) > 1 ? ' (ภาพที่ '.($i + 1).' จาก '.count($steps).')' : '');
                }
                if ($i === 0 && $chapter['why'] !== '') {
                    $how = implode("\n", array_map(fn ($n, $t) => ($n + 1).'. '.$t, array_keys($chapter['how']), $chapter['how']));
                    $step['body'] = trim("ใช้เพื่ออะไร\n{$chapter['why']}\n\nใช้อย่างไร\n{$how}");
                    $step['warn'] = $chapter['warn'] !== '' ? $chapter['warn'] : null;
                }
                $step['marks'] = array_map(fn ($m) => ['n' => $m['n'], 'text' => ($m['title'] !== '' ? $m['title']."\n" : '').$m['text'], 'box' => $m['box']], $step['marks']);
                $steps[$i] = $step;
            }
            $chapter['steps'] = $steps;
            $chapter['more'] = [];
            $chapters[] = $chapter;
        }
        $guide['chapters'] = $chapters;

        return $chapters === [] ? null : $guide;
    }

    /**
     * บทของคู่มือที่สอนหน้านี้ (ตามชื่อ route) — บทเรียนใช้โชว์ภาพที่มีเลขกำกับและลิงก์ไปคู่มือ
     *
     * @param  string|null  $prefer  เล่มที่ให้หยิบก่อน เมื่อหน้าจอเดียวกันมีบทอยู่หลายเล่ม
     * @return array{guide: string, guide_title: string, chapter: array<string, mixed>, url: string}|null
     */
    public function topicForRoute(?string $route, ?string $prefer = null): ?array
    {
        if (! $route) {
            return null;
        }
        $books = $this->all();
        if ($prefer !== null) {
            // usort ของ PHP รักษาลำดับเดิมของเล่มที่เหลือ
            usort($books, fn (array $a, array $b) => ($b['slug'] === $prefer) <=> ($a['slug'] === $prefer));
        }
        foreach ($books as $summary) {
            if (! in_array($route, $summary['pages'], true)) {
                continue;
            }
            $guide = $this->find($summary['slug']);
            foreach ($guide['chapters'] ?? [] as $chapter) {
                if ($chapter['page'] === $route && $chapter['steps'] !== []) {
                    return [
                        'guide' => $guide['slug'],
                        'guide_title' => $guide['title'],
                        'chapter' => $chapter,
                        'url' => route('user.classroom.guide', $guide['slug']).'#cg-'.$chapter['slug'],
                    ];
                }
            }
        }

        return null;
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
            'category' => $guide['category'],
            'category_label' => self::CATEGORIES[$guide['category']] ?? '',
            'order' => $guide['order'],
            'web_only' => $guide['web_only'],
            'pages' => array_values(array_filter(array_column($guide['chapters'], 'page'))),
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
        if (is_array($raw) && ! empty($raw['topics']) && is_array($raw['topics'])) {
            return $this->loadTopics($slug, $raw);
        }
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
                        'title' => '',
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
            ] + self::PLAIN_CHAPTER;
        }

        return $this->head($slug, $raw) + ['chapters' => $chapters];
    }

    /** ส่วนที่มีเฉพาะบทแบบ "1 หน้าจอ = 1 บท" — บทแบบเล่าเป็นขั้นตอนเป็นค่าว่าง */
    private const PLAIN_CHAPTER = ['group' => '', 'page' => '', 'screen' => '', 'web_only' => false, 'what' => '', 'why' => '', 'how' => [], 'warn' => '', 'more' => [], 'open_url' => null];

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function head(string $slug, array $raw): array
    {
        return [
            'slug' => $slug,
            'role' => (string) ($raw['role'] ?? ''),
            'category' => (string) ($raw['category'] ?? 'seller'),
            'order' => (int) ($raw['order'] ?? 50),
            'web_only' => (bool) ($raw['web_only'] ?? false),
            'title' => (string) ($raw['title'] ?? ''),
            'summary' => (string) ($raw['summary'] ?? ''),
            'captured_note' => (string) ($raw['captured_note'] ?? ''),
        ];
    }

    /**
     * คู่มือแบบ "1 หน้าจอ = 1 บท": ภาพ 1 ใบ = 1 ขั้น · หมายเลขบนภาพ = จุดของบทสอน Eve
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function loadTopics(string $slug, array $raw): array
    {
        $shots = $this->readJson($this->dir()."/{$slug}.shots.json") ?? [];
        $vars = $this->ruleValues();
        $pages = (array) config('eve_pages.pages', []);
        $closed = DirectPayment::hiddenPages();

        $chapters = [];
        $number = 0;
        foreach ($raw['topics'] as $topic) {
            $id = (string) ($topic['slug'] ?? '');
            $page = (string) ($topic['page'] ?? '');
            if (in_array($page, $closed, true)) {
                continue;   // รับชำระเงินตรงยังไม่เปิด ไม่สอนเรื่องที่ร้านยังใช้ไม่ได้
            }
            $screen = (string) ($topic['screen'] ?? '');
            $tourSteps = $this->tourSteps($screen !== '' ? 'app' : 'web');
            $title = (string) ($topic['title'] ?? $pages[$page]['title'] ?? '');
            $own = [];
            foreach ((array) ($topic['marks'] ?? []) as $i => $mark) {
                $own["mark#{$i}"] = ['title' => (string) ($mark['title'] ?? ''), 'body' => (string) ($mark['text'] ?? ''), 'target' => (string) ($mark['sel'] ?? '')];
            }
            $texts = $own + $tourSteps;

            $steps = [];
            $shown = [];
            $panels = array_values(array_filter((array) ($shots[$id]['panels'] ?? []), fn ($p) => ! empty($p['image']) && is_file(public_path($p['image']))));
            foreach ($panels as $i => $panel) {
                $marks = [];
                foreach ((array) ($panel['marks'] ?? []) as $box) {
                    $text = $texts[$box['id'] ?? ''] ?? null;
                    if ($text === null) {
                        continue;
                    }
                    $shown[$text['target'] ?? $box['id']] = true;
                    $marks[] = [
                        'n' => count($marks) + 1,
                        'title' => $this->fill($text['title'], $vars),
                        'text' => $this->fill($text['body'], $vars),
                        'box' => ['x' => (float) $box['x'], 'y' => (float) $box['y'], 'w' => (float) $box['w'], 'h' => (float) $box['h']],
                    ];
                }
                $steps[] = [
                    'id' => $id.'-'.($i + 1),
                    'number' => ++$number,
                    'title' => count($panels) > 1 ? $title.' (ภาพที่ '.($i + 1).' จาก '.count($panels).')' : $title,
                    'body' => '',
                    'tip' => null,
                    'warn' => null,
                    'image_url' => asset($panel['image']).'?v='.filemtime(public_path($panel['image'])),
                    'image_width' => (int) ($panel['width'] ?? 0),
                    'image_height' => (int) ($panel['height'] ?? 0),
                    'marks' => $marks,
                    'open_url' => null,
                ];
            }

            // จุดที่ภาพนี้ไม่มี เพราะจะขึ้นเฉพาะบางสถานะ — บอกเป็นข้อความ ไม่ให้หายเงียบ
            $more = [];
            // skip: ["*"] = บทสอนนี้ครอบหลายหน้า จุดที่เหลืออยู่ในบทของหน้าอื่นแล้ว
            foreach (in_array('*', (array) ($topic['skip'] ?? []), true) ? [] : (array) ($topic['tours'] ?? []) as $tour) {
                foreach ($tourSteps as $key => $step) {
                    if (! str_starts_with($key, $tour.'#') || in_array(substr($key, strlen($tour) + 1), self::TOUR_CHATTER, true)
                        || isset($shown[$step['target'] ?? $key]) || in_array(substr($key, strlen($tour) + 1), (array) ($topic['skip'] ?? []), true)) {
                        continue;
                    }
                    $shown[$step['target'] ?? $key] = true;
                    $more[] = ['title' => $this->fill($step['title'], $vars), 'text' => $this->fill($step['body'], $vars)];
                }
            }

            $chapters[] = [
                'slug' => $id,
                'icon' => (string) ($topic['icon'] ?? ''),   // ว่าง = ใช้เลขบทแทนไอคอน
                'title' => $title,
                'summary' => $this->fill((string) ($topic['what'] ?? $pages[$page]['desc'] ?? ''), $vars),
                'group' => (string) ($topic['group'] ?? ''),
                'page' => $page,
                'screen' => $screen,
                'web_only' => (bool) ($topic['web_only'] ?? false),
                'what' => $this->fill((string) ($topic['what'] ?? $pages[$page]['desc'] ?? ''), $vars),
                'why' => $this->fill((string) ($topic['why'] ?? ''), $vars),
                'how' => array_map(fn ($t) => $this->fill((string) $t, $vars), array_values((array) ($topic['how'] ?? []))),
                'warn' => $this->fill((string) ($topic['warn'] ?? ''), $vars),
                'more' => $more,
                'open_url' => $this->openUrl($page),
                'steps' => $steps,
            ];
        }

        return $this->head($slug, $raw) + ['chapters' => $chapters];
    }

    /** ลิงก์เปิดหน้าจริง — หน้าที่ต้องมีเลขรายการเปิดตรงๆ ไม่ได้ = null */
    private function openUrl(string $route): ?string
    {
        if ($route === '' || ! Route::has($route)) {
            return null;
        }
        $target = Route::getRoutes()->getByName($route);

        return $target !== null && $target->parameterNames() === [] && in_array('GET', $target->methods(), true) ? route($route) : null;
    }

    /**
     * ทุกจุดของบทสอนฝั่งเว็บหรือแอป (คีย์ "tour#step") — ข้อความเดียวกับที่น้อง Eve พูดบนหน้านั้น
     *
     * @return array<string, array{title: string, body: string, target: string|null}>
     */
    private function tourSteps(string $platform): array
    {
        if (isset($this->tourSteps[$platform])) {
            return $this->tourSteps[$platform];
        }
        $out = [];
        foreach ($this->tours->forPlatform($platform) as $tour) {
            foreach ($tour['steps'] as $step) {
                $out[$tour['id'].'#'.$step['id']] = ['title' => (string) $step['title'], 'body' => (string) $step['body'], 'target' => $step['target'] ?? null];
            }
        }

        return $this->tourSteps[$platform] = $out;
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
            '{express_fee}' => (string) (float) app(ExpressDeliveryService::class)->callFee(),
            '{express_confirm_hours}' => (string) app(SellerPayoutService::class)->expressConfirmHours(),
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
