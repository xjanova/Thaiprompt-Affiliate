<?php

namespace App\Services\Eve;

use App\Models\ClassroomCourse;
use App\Models\ClassroomLesson;
use App\Services\Classroom\ClassroomLiveText;
use App\Services\Eve\Concerns\FormatsForPrompt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * 🎓 หาบทเรียนในห้องเรียนที่ตรงกับคำถาม ให้น้อง Eve ใช้ตอบและพาไปเรียนต่อ
 *
 * เจ้าของสั่ง: ถ้า Eve ไม่มีข้อมูล ให้พามาที่ห้องเรียน
 * จึงใช้ 2 จังหวะ: ก่อนตอบ เอาเนื้อหาบทที่ตรงเรื่องใส่ prompt (ตอบได้มากขึ้น) · หลังตอบ ถ้ายังไม่รู้ ชวนไปบทนั้นพร้อมปุ่ม
 *
 * จับคู่จากข้อความในบทเรียนเอง (ชื่อบท คำโปรย หัวข้อย่อย ลิงก์หน้าที่บทนั้นสอน) แอดมินเพิ่มบทใหม่จึงหาเจอเองโดยไม่ต้องแก้โค้ด
 * เนื้อหาบทเรียนเปิดให้ทุกคนที่ล็อกอินอยู่แล้ว ไม่มีข้อมูลส่วนตัวของใคร
 */
class EveClassroomGuide
{
    use FormatsForPrompt;

    /** ถามแบบอยากเข้าใจหรืออยากทำเป็น (ไม่ใช่ขอดูตัวเลขของตัวเอง) */
    private const LEARN_INTENT = '/(ยังไง|อย่างไร|ไงดี|วิธี|สอน|เรียน(?!เชิญ)|ใช้งาน|ไม่เป็น|ตรงไหน|ขั้นตอน|เริ่ม(ต้น)?|คืออะไร|คือ|หมายถึง|หมายความ|ทำไม|เพราะอะไร|ต่างกัน|แตกต่าง|ต้องทำ|ต้องใช้|ควร|อธิบาย|เข้าใจ|งง|รู้จัก|เทคนิค|เคล็ดลับ|คู่มือ|เครื่องมือ|การตลาด|เส้นทางเศรษฐี)/u';

    /** คำทั่วไปที่ไม่ช่วยบอกเรื่อง ตัดทิ้งก่อนเทียบ (ยาวก่อนสั้น) */
    private const FILLER = '/(อยากทราบว่า|อยากรู้ว่า|อยากให้|ช่วยบอก|ช่วยสอน|ช่วยอธิบาย|ช่วย|ขอถาม|สอบถาม|อยากเรียน|อยากรู้|อยากทราบ|อยาก|คืออะไร|ทำอะไรได้บ้าง|อะไรบ้าง|ทำยังไง|ทำอย่างไร|ยังไง|อย่างไร|วิธีการ|วิธี|ขั้นตอน|สอนให้|สอน|หน่อย|ได้ไหม|ได้มั้ย|ไหม|มั้ย|หรือเปล่า|หรือยัง|ตรงไหน|ที่ไหน|เมื่อไหร่|เมื่อไร|เท่าไหร่|เท่าไร|ทำไม|เพราะอะไร|ต้อง|ของฉัน|ของเรา|ฉัน|หนู|ผม|เรา|พี่|น้อง|eve|อีฟ|อีพ|นะคะ|นะครับ|ครับ|ค่ะ|คะ|จ้า|จ้ะ|ใช้งาน)/iu';

    /** คำที่คนพูด → คำที่ใช้ในบทเรียน */
    private const SYNONYMS = [
        '/(ของ|สินค้า|พัสดุ)(ยัง)?ไม่(มา|ถึง)(ส่ง)?|ไม่(มา)?ส่งของ/u' => 'ไม่ได้รับของ',
        '/(ปริ้น|ปริ๊น|พริ้น)/u' => 'พิมพ์',
        '/จองช่าง|เรียกช่าง|หาช่าง/u' => 'จองบริการ',
        '/แชร์ลูกโซ่|หลอกลวง/u' => 'ซื่อตรงไม่สัญญารายได้',
        '/คิวอาร์(โค้ด)?/u' => ' qr ',
        '/พิน(?=$|\s)|รหัสพิน/u' => ' pin ',
    ];

    /** อยากเริ่มทำสิ่งนั้น → ไปหลักสูตรเริ่มต้นทั้งชุด ดีกว่าบทเดียวกลางเรื่อง */
    private const START_INTENT = '/(อยากเป็น|อยากเปิด|สมัคร|เริ่ม(ต้น)?|เพิ่ง|เส้นทางเศรษฐี|(แพลตฟอร์ม|เว็บ|ระบบ|ไทยพร้อม).{0,10}(ทำเงิน|หาเงิน|สร้างรายได้))/u';

    /** เรื่องที่สมองส่วนอื่นจับได้ → หลักสูตรพื้นฐานของเรื่องนั้น (ใช้เมื่อไม่มีบทไหนตรงคำ) */
    private const TOPIC_COURSES = [
        'commission' => 'path-heart',
        'tree' => 'partner-basics',
        'team' => 'partner-team',
        'rank' => 'business-pro',
        'withdraw' => 'member-tools',
        'wallet' => 'member-tools',
        'kyc' => 'member-tools',
        'rider' => 'rider-start',
        'shop' => 'seller-start',
        'store' => 'seller-tools',
        'order' => 'buyer-first-order',
    ];

    /** ชิ้นข้อความที่ใช้เทียบ (ตัวอักษร) — สั้นกว่านี้คำไทยทั่วไปจะตรงกันหมด */
    private const GRAM = 4;

    /** คะแนนขั้นต่ำที่ถือว่า "ตรงเรื่อง" (ตั้งจากการลองคำถามจริงกับ 142 บท) */
    private const MIN_SCORE = 22.0;

    /** คำที่ตรงกันต้องต่อกันยาวอย่างน้อยเท่านี้ กันบังเอิญตรงเป็นเศษคำ */
    private const MIN_RUN = 5;

    /** ส่วนของคำถามที่ต้องไปตรงกับบทเรียน — "อากาศวันนี้" ตรงแค่ "วันนี้" ไม่นับว่าตรงเรื่อง */
    private const MIN_COVERAGE = 0.45;

    private const INDEX_KEY = 'eve:classroom-index';

    public function __construct(private readonly ClassroomLiveText $live) {}

    public function wantsToLearn(string $message): bool
    {
        return preg_match(self::LEARN_INTENT, $message) === 1;
    }

    /**
     * บทเรียนที่ตรงกับคำถามที่สุด — ไม่มีบทไหนตรงจริงคืน null (ไม่เดา)
     *
     * @param  array<int, string>  $topics  หัวข้อที่สมองส่วนอื่นจับได้
     * @param  array<int, string>  $routes  หน้าที่จับคู่กับคำถามแล้ว (บทที่สอนหน้านั้นได้คะแนนเพิ่ม)
     * @return array{title: string, course: string, url: string, excerpt: string}|null
     */
    public function find(EveActor $actor, string $message, array $topics = [], array $routes = []): ?array
    {
        if (! Route::has('user.classroom.lesson')) {
            return null;
        }

        try {
            $course = $this->topicCourse($topics);
            if ($course !== null && preg_match(self::START_INTENT, $message) === 1) {
                return $course;
            }

            return $this->bestLesson($actor, $message, $routes) ?? $course;
        } catch (Throwable $e) {
            report($e);   // ห้องเรียนมีปัญหา ต้องไม่ทำให้คุยกับ Eve ไม่ได้

            return null;
        }
    }

    /**
     * ปุ่มใต้คำตอบ — ไม่เจอบทที่ตรง = พาไปหน้ารวมห้องเรียน
     *
     * @param  array{title: string, url: string}|null  $lesson
     * @return array{label: string, url: string}|null
     */
    public function action(?array $lesson): ?array
    {
        if ($lesson !== null) {
            return ['label' => 'เรียน: '.$this->shorten($lesson['title']), 'url' => $lesson['url']];
        }

        return Route::has('user.classroom.index')
            ? ['label' => 'เข้าห้องเรียน', 'url' => route('user.classroom.index')]
            : null;
    }

    /**
     * เนื้อหาบทเรียนใส่ prompt — Eve ตอบจากของจริงได้ แทนการเดาหรือบอกว่าไม่รู้
     *
     * @param  array{title: string, course: string, excerpt: string}|null  $lesson
     */
    public function describe(?array $lesson): string
    {
        if ($lesson === null) {
            return '';
        }

        return '[🎓 บทเรียนในห้องเรียนที่ตรงกับคำถามนี้ — ระบบแสดงปุ่มเข้าเรียนใต้ข้อความของคุณแล้ว]'
            ."\nบท \"{$lesson['title']}\" ในหลักสูตร \"{$lesson['course']}\""
            .($lesson['excerpt'] !== '' ? "\nเนื้อหาในบท: ".$lesson['excerpt'] : '')
            ."\nถ้าเนื้อหานี้ตอบคำถามได้ ให้ตอบสั้นๆ จากเนื้อหานี้แล้วชวนกดปุ่มไปเรียนต่อ ถ้ายังตอบไม่ได้ ห้ามเดา ให้บอกว่าไม่ทราบรายละเอียดส่วนนั้นแล้วพาไปบทเรียนนี้.";
    }

    // =====================================================================
    // ภายใน
    // =====================================================================

    /**
     * @param  array<int, string>  $routes
     * @return array{title: string, course: string, url: string, excerpt: string}|null
     */
    private function bestLesson(EveActor $actor, string $message, array $routes): ?array
    {
        $index = $this->index();
        $plain = (string) preg_replace(self::FILLER, '|', $message);
        $plain = (string) preg_replace(array_keys(self::SYNONYMS), array_values(self::SYNONYMS), $plain);
        $question = $this->squash($plain);
        $words = $this->latinWords($plain);
        $grams = $this->grams($question);
        if ($index['lessons'] === [] || ($grams === [] && $words === [] && $routes === [])) {
            return null;
        }

        $scores = [];
        foreach ($index['lessons'] as $id => $lesson) {
            $score = $this->score($lesson, $question, $grams, $words, $index['df'], count($index['lessons']));
            // บทที่มีลิงก์ไปหน้าที่เขาถามถึง = บทที่สอนใช้หน้านั้น (หน้าที่มีบทเดียวพูดถึง ถือว่าตรงเรื่องเลย)
            foreach (array_intersect($routes, $lesson['pages']) as $route) {
                $score += ($index['pages'][$route] ?? 9) <= 2 ? self::MIN_SCORE : ($score > 0 ? 14 : 8);
                break;
            }
            if ($score >= self::MIN_SCORE) {
                $scores[$id] = $score + $this->audienceBonus($actor, $lesson['audience'], $message);
            }
        }
        arsort($scores);

        // ดัชนีมาจาก cache จึงเช็กสดอีกครั้งว่าบทนี้ยังเปิดอยู่ (ปุ่มต้องไม่พาไปหน้า 404)
        foreach (array_slice(array_keys($scores), 0, 3) as $id) {
            $lesson = ClassroomLesson::query()->where('is_active', true)
                ->whereHas('course', fn ($q) => $q->active()->general())
                ->with('course:id,title')
                ->find($id);
            if ($lesson !== null) {
                return [
                    'title' => $this->safeText($lesson->title, 120),
                    'course' => $this->safeText($lesson->course->title, 120),
                    'url' => route('user.classroom.lesson', $lesson->id),
                    'excerpt' => $this->excerpt($lesson, $grams),
                ];
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $topics
     * @return array{title: string, course: string, url: string, excerpt: string}|null
     */
    private function topicCourse(array $topics): ?array
    {
        $seeds = array_values(array_intersect_key(self::TOPIC_COURSES, array_flip($topics)));
        if ($seeds === []) {
            return null;
        }

        $courses = ClassroomCourse::query()->active()->general()->whereIn('seed_key', $seeds)
            ->whereHas('activeLessons')->get(['id', 'seed_key', 'title', 'description'])->keyBy('seed_key');
        foreach ($seeds as $seed) {
            if ($course = $courses->get($seed)) {
                return [
                    'title' => $this->safeText($course->title, 120),
                    'course' => $this->safeText($course->title, 120),
                    'url' => route('user.classroom.course', $course->id),
                    'excerpt' => $this->safeText($course->description, 300),
                ];
            }
        }

        return null;
    }

    /**
     * ดัชนีย่อของทุกบท (ไม่เก็บเนื้อหาเต็ม) — คำถามหนึ่งครั้งจึงไม่ต้องโหลดบทเรียนทั้งหมด
     *
     * @return array{lessons: array<int, array{title: string, text: string, pages: array<int, string>, audience: string, words: array<string, bool>}>, df: array<string, int>, pages: array<string, int>}
     */
    private function index(): array
    {
        return Cache::remember(self::INDEX_KEY, now()->addMinutes(10), function (): array {
            $lessons = [];
            $df = [];
            $pageCount = [];
            ClassroomLesson::query()
                ->where('is_active', true)
                ->where('type', '!=', ClassroomLesson::TYPE_EXERCISE)
                ->whereHas('course', fn ($q) => $q->active()->general())
                ->with('course:id,audience,role')
                ->select(['id', 'course_id', 'title', 'summary', 'content'])
                ->chunkById(100, function ($chunk) use (&$lessons, &$df, &$pageCount): void {
                    foreach ($chunk as $lesson) {
                        $content = (string) $lesson->content;
                        preg_match_all('/^#{2,3}\s+(.+)$/mu', $content, $heads);
                        preg_match_all('/\]\(page:([a-z0-9._-]+)/i', $content, $pages);
                        $heads = array_filter($heads[1], fn (string $h) => ! str_contains($h, 'ลงมือทำตอนนี้'));
                        $title = $this->squash((string) $lesson->title);
                        $text = $this->squash($lesson->summary.'|'.implode('|', $heads));
                        $words = $this->latinWords($lesson->title.' '.$lesson->summary.' '.implode(' ', $heads));
                        $inTitle = array_flip($this->latinWords((string) $lesson->title));
                        $lessons[$lesson->id] = [
                            'title' => $title,
                            'text' => $text,
                            'pages' => array_values(array_unique($pages[1])),
                            'audience' => $lesson->course->audienceKey(),
                            // คำย่ออย่าง QR / GP / PIN สั้นเกินกว่าจะเทียบแบบชิ้นข้อความ → true = อยู่ในชื่อบท
                            'words' => array_combine($words, array_map(fn (string $w) => isset($inTitle[$w]), $words)),
                        ];
                        foreach ([...$this->grams($title.'|'.$text), ...array_map(fn (string $w) => '#'.$w, $words)] as $gram) {
                            $df[$gram] = ($df[$gram] ?? 0) + 1;
                        }
                        foreach (array_unique($pages[1]) as $page) {
                            $pageCount[$page] = ($pageCount[$page] ?? 0) + 1;
                        }
                    }
                });

            return ['lessons' => $lessons, 'df' => $df, 'pages' => $pageCount];
        });
    }

    /**
     * ชิ้นข้อความที่ตรงกัน ถ่วงด้วยความหายาก (คำที่มีเกือบทุกบทแทบไม่ได้คะแนน) — ตรงในชื่อบทมีค่ากว่าในคำโปรย
     *
     * @param  array{title: string, text: string, words: array<string, bool>}  $lesson
     * @param  array<int, string>  $grams
     * @param  array<int, string>  $words  คำอังกฤษ/คำย่อในคำถาม
     * @param  array<string, int>  $df
     */
    private function score(array $lesson, string $question, array $grams, array $words, array $df, int $total): float
    {
        $score = 0.0;
        $hits = [];
        foreach ($grams as $gram) {
            $weight = isset($df[$gram]) ? log(1 + $total / $df[$gram]) : 0.0;
            if ($weight === 0.0) {
                continue;
            }
            $inTitle = str_contains($lesson['title'], $gram);
            if ($inTitle || str_contains($lesson['text'], $gram)) {
                $score += $weight * ($inTitle ? 2.2 : 1);
                $hits[] = $gram;
            }
        }

        $named = 0;
        foreach ($words as $word) {
            if (isset($lesson['words'][$word])) {
                $score += log(1 + $total / $df['#'.$word]) * ($lesson['words'][$word] ? 9 : 4);
                $named++;
            }
        }

        $relevant = $this->longestRun($question, $lesson['title'].'|'.$lesson['text']) >= self::MIN_RUN
            && $this->coverage($question, $hits) >= self::MIN_COVERAGE;

        return $relevant || $named > 0 ? $score : 0.0;
    }

    /**
     * สัดส่วนตัวอักษรของคำถามที่ไปตรงกับบทเรียน (0-1)
     *
     * @param  array<int, string>  $hits
     */
    private function coverage(string $question, array $hits): float
    {
        $length = mb_strlen(str_replace('|', '', $question));
        if ($length === 0 || $hits === []) {
            return 0.0;
        }

        $covered = [];
        foreach ($hits as $gram) {
            for ($at = 0; ($at = mb_strpos($question, $gram, $at)) !== false; $at++) {
                for ($i = 0; $i < self::GRAM; $i++) {
                    $covered[$at + $i] = true;
                }
            }
        }

        return count($covered) / $length;
    }

    private function longestRun(string $question, string $text): int
    {
        $best = 0;
        foreach (explode('|', $question) as $piece) {
            for ($i = 0, $n = mb_strlen($piece); $i < $n - $best; $i++) {
                while ($i + $best < $n && str_contains($text, mb_substr($piece, $i, $best + 1))) {
                    $best++;
                }
            }
        }

        return $best;
    }

    /**
     * คำอังกฤษและคำย่อ (QR, GP, PIN, 2FA) แยกเป็นคำเต็ม
     *
     * @return array<int, string>
     */
    private function latinWords(string $text): array
    {
        preg_match_all('/[a-z0-9]{2,}/i', $text, $m);

        return array_values(array_unique(array_map(
            fn (string $w) => strtolower($w),
            array_filter($m[0], fn (string $w) => preg_match('/[a-z]/i', $w) === 1)
        )));
    }

    /**
     * บทของบทบาทอื่น (ร้านค้า/ไรเดอร์) ถอยลงมาเมื่อผู้ถามไม่ได้เป็นและไม่ได้พูดถึงบทบาทนั้น
     */
    private function audienceBonus(EveActor $actor, string $audience, string $message): float
    {
        $isSeller = $actor->tier === EveActor::TIER_SELLER;

        return match ($audience) {
            ClassroomCourse::ROLE_SELLER, ClassroomCourse::AUDIENCE_MARKET => $isSeller || preg_match('/(ร้าน|ขาย|สินค้า|ออเดอร์|pos)/iu', $message) === 1 ? ($isSeller ? 6 : 2) : -12,
            ClassroomCourse::ROLE_RIDER => preg_match('/(ไรเดอร์|วิ่งงาน|รับงาน|ส่งของ|rider)/iu', $message) === 1 ? 6 : -12,
            ClassroomCourse::AUDIENCE_ALL => 4,
            default => 0,
        };
    }

    /**
     * หัวข้อย่อยในบทที่ตรงคำถามที่สุด เป็นข้อความล้วน (เติมค่าจริงของระบบแล้ว)
     *
     * @param  array<int, string>  $grams
     */
    private function excerpt(ClassroomLesson $lesson, array $grams): string
    {
        $parts = preg_split('/^#{2,3}\s+/mu', (string) $lesson->content, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $best = '';
        $top = -1;
        foreach ($parts as $part) {
            if (str_starts_with(trim($part), 'ลงมือทำตอนนี้')) {
                continue;
            }
            $flat = $this->squash($part);
            $hits = count(array_filter($grams, fn (string $g) => str_contains($flat, $g)));
            if ($hits > $top) {
                $top = $hits;
                $best = $part;
            }
        }

        $text = $this->live->fill($best);
        $text = (string) preg_replace('/\[([^\]]+)\]\([^)]*\)/u', '$1', $text);   // ลิงก์ → เหลือชื่อ (ห้ามให้ Eve พิมพ์ URL)
        $text = (string) preg_replace('/^\s*\|?[\s:|-]+\|\s*$/mu', '', $text);          // เส้นคั่นตาราง
        $text = str_replace(['**', '|', '`', '> '], ['', ' ', '', ''], $text);

        return trim($this->safeText($lesson->summary, 200).' — '.$this->safeText($text, 900), ' —');
    }

    /**
     * @return array<int, string>
     */
    private function grams(string $text): array
    {
        $grams = [];
        foreach (explode('|', $text) as $piece) {
            for ($i = 0, $n = mb_strlen($piece) - self::GRAM; $i <= $n; $i++) {
                $grams[mb_substr($piece, $i, self::GRAM)] = true;
            }
        }

        return array_map('strval', array_keys($grams));
    }

    private function squash(string $text): string
    {
        return mb_strtolower((string) preg_replace('/[\s"\'“”‘’.,!?:()\/\-*]+/u', '', $text));
    }

    private function shorten(string $title): string
    {
        $title = trim(explode(':', $title)[0]);

        return mb_strlen($title) > 34 ? rtrim(mb_substr($title, 0, 33)).'…' : $title;
    }
}
