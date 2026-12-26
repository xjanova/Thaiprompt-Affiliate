<?php

namespace App\Services\Eve;

use Throwable;

/**
 * 🧩 หา "ขั้นตอนบนหน้าจอ" ที่ตรงกับคำถาม จากบทสอนทุกหน้าของระบบ (EveTourCatalog)
 *
 * เดิม Eve ใช้บทสอนได้เฉพาะหน้าที่ชื่อเมนูตรงกับคำถาม และเห็นแค่ช่วงต้นของบท
 * ถามถึงปุ่มหรือช่องที่อยู่ขั้นท้ายๆ จึงตอบไม่ได้ทั้งที่มีสอนอยู่แล้ว
 *
 * ค้นทั้งคลังฝั่งเซิร์ฟเวอร์ แล้วส่งให้โมเดลแค่หน้าเดียว เฉพาะขั้นที่ตรง ไม่เกินเพดานที่กำหนด
 * เพิ่มไฟล์บทสอนใหม่ = Eve ตอบเรื่องนั้นได้เอง ไม่ต้องแก้โค้ด และ prompt ไม่โตขึ้นตามจำนวนบท
 */
class EveStepGuide
{
    /** คะแนนขั้นต่ำเมื่อไม่มีหน้าไหนจับคู่ไว้ก่อน (ตั้งจากการลองคำถามจริงกับบทสอนทั้งคลัง) */
    private const MIN_SCORE = 20.0;

    private const MIN_RUN = 5;

    private const MIN_COVERAGE = 0.75;

    /** ชื่อบทตอบคำถามได้เกือบทั้งประโยค = ถามวิธีทำทั้งเรื่อง → ให้ขั้นตอนเรียงตั้งแต่ขั้นแรก */
    private const WHOLE_TOUR_COVERAGE = 0.85;

    /** หน้าที่เมนูจับคู่ให้แล้ว หรือหน้าที่ยืนอยู่ ได้คะแนนเพิ่ม (ถามลอยๆ ว่า "ปุ่มนี้" มักหมายถึงหน้านี้) */
    private const MENU_BONUS = 24.0;

    private const HERE_BONUS = 10.0;

    /** ถามถึงสิ่งที่เห็นอยู่ตรงหน้า → ใช้บทสอนของหน้าที่ยืนอยู่ */
    private const POINTS_HERE = '/(หน้า|ปุ่ม|ช่อง|เมนู|ตรง|ฟอร์ม)นี้/u';

    /** ถามว่าน้อง Eve เองดูรูป/ฟังเสียงได้ไหม — คำตอบอยู่ในกฎหลัก (EveCustomerPrompt) ไม่ใช่หน้าจอไหน */
    private const ABOUT_EVE = '/((อี[ฟพ]|eve).{0,12}(รูป|ภาพ|สลิป|เสียง)|(รูป|ภาพ|สลิป|เสียง).{0,8}(อี[ฟพ]|eve))/iu';

    public function __construct(
        private readonly EveTourCatalog $tours,
        private readonly EvePageContext $pages,
    ) {}

    /**
     * บทสอนหน้าเดียวที่ตรงที่สุด พร้อมขั้นที่เกี่ยว — ไม่มีหน้าไหนตรงจริงคืน null (ไม่เดา)
     *
     * @param  array<int, string>  $menuRoutes  หน้าที่จับคู่กับคำถามแล้ว เรียงจากตรงที่สุด
     * @return array{title: string, route: ?string, text: string}|null
     */
    public function find(EveActor $actor, string $message, array $menuRoutes = [], ?string $here = null, int $maxChars = 700): ?array
    {
        try {
            return $this->search($actor, $message, $menuRoutes, $here, $maxChars);
        } catch (Throwable $e) {
            report($e);   // บทสอนมีปัญหา ต้องไม่ทำให้คุยกับ Eve ไม่ได้

            return null;
        }
    }

    /** @param  array{title: string, text: string}|null  $found */
    public function describe(?array $found): string
    {
        return $found === null ? '' : '[ขั้นตอนจริงบนหน้าจอ ใช้ตอบเฉพาะส่วนที่ถาม ห้ามเติมขั้นหรือปุ่มที่ไม่มีในนี้]'
            ."\nบทสอน: ".$found['title']."\n".$found['text'];
    }

    /**
     * @param  array<int, string>  $menuRoutes
     * @return array{title: string, route: ?string, text: string}|null
     */
    private function search(EveActor $actor, string $message, array $menuRoutes, ?string $here, int $maxChars): ?array
    {
        if (preg_match(self::ABOUT_EVE, $message) === 1) {
            return null;
        }
        if ($menuRoutes === [] && $here !== null && preg_match(self::POINTS_HERE, $message) === 1) {
            $menuRoutes = [$here];
        }
        $plain = EveTextMatcher::plain($message);
        $question = EveTextMatcher::squash($plain);

        // คุยอยู่ในแอป หรือถามถึงแอปโดยตรง → ใช้บทสอนของแอป (หน้าจอคนละแบบกับเว็บ)
        $platform = EveAppMode::on() || preg_match('/(ในแอ[ปพ]|บนแอ[ปพ]|แอ[ปพ]มือถือ)/u', $message) === 1 ? 'app' : 'web';
        $tours = $this->tours->forPlatform($platform);

        $flats = [];
        foreach ($tours as $t => $tour) {
            $flats[$t.':title'] = $this->flat($tour['title']);
            $flats[$t.':head'] = $this->flat($tour['summary']);
            foreach ($tour['steps'] as $s => $step) {
                $flats[$t.':'.$s] = $this->flat($step['title'].'|'.$step['body']);
            }
        }
        $ranked = EveTextMatcher::rank($plain, $flats);

        $best = null;
        foreach ($tours as $t => $tour) {
            $title = $ranked[$t.':title'] ?? ['score' => 0.0, 'hits' => []];
            $head = $ranked[$t.':head'] ?? ['score' => 0.0, 'hits' => []];
            $steps = [];
            foreach (array_keys($tour['steps']) as $s) {
                $steps[$s] = $ranked[$t.':'.$s] ?? ['score' => 0.0, 'hits' => []];
            }
            $topStep = array_keys($steps, max($steps), true)[0];
            $hits = array_values(array_unique([...$title['hits'], ...$head['hits'], ...$steps[$topStep]['hits']]));

            $rank = array_search(true, array_map(fn (string $r) => in_array($r, $tour['pages'], true), $menuRoutes), true);
            $isHere = $here !== null && in_array($here, $tour['pages'], true);
            $score = $title['score'] * 1.5 + $head['score'] * 0.7 + $steps[$topStep]['score'];
            $named = array_filter($hits, fn (string $h) => $h[0] === '#') !== [];
            $relevant = $score >= self::MIN_SCORE
                && (EveTextMatcher::coverage($question, $this->grams($hits)) >= self::MIN_COVERAGE || $named)
                && (EveTextMatcher::longestRun($question, $flats[$t.':title'].'|'.$flats[$t.':head'].'|'.$flats[$t.':'.$topStep]) >= self::MIN_RUN || $named);

            // หน้าที่เมนูจับคู่ให้เป็นอันดับแรก ใช้ได้แม้คำในบทไม่ตรง ("ถอนเงินยังไง" → หน้าถอนเงิน)
            if (! $relevant && $rank !== 0) {
                continue;
            }
            $score += $rank === false ? 0.0 : self::MENU_BONUS / ($rank + 1);
            $score += $isHere ? self::HERE_BONUS : 0.0;
            if ($best !== null && $score <= $best['score']) {
                continue;
            }

            $route = $platform === 'web' ? $this->openRoute($actor, $tour['pages'], $menuRoutes) : null;
            if ($platform === 'web' && $route === null) {
                continue;   // หน้าของบทบาทอื่นหรือหน้าที่ไม่รู้จัก ไม่เอามาตอบคนนี้
            }
            $whole = EveTextMatcher::coverage($question, $this->grams($title['hits'])) >= self::WHOLE_TOUR_COVERAGE;
            $best = [
                'score' => $score,
                'tour' => $tour,
                'steps' => $whole ? array_fill(0, count($steps), 0.0) : array_column($steps, 'score'),
                'route' => $route,
            ];
        }

        if ($best === null) {
            return null;
        }
        $text = $this->pick($best['tour']['steps'], $best['steps'], $maxChars);

        return $text === '' ? null : ['title' => $best['tour']['title'], 'route' => $best['route'], 'text' => $text];
    }

    /**
     * หน้าแรกของบทนี้ที่คนคนนี้เปิดได้ (หน้าที่เมนูจับคู่ไว้มาก่อน)
     *
     * @param  array<int, string>  $routes
     * @param  array<int, string>  $menuRoutes
     */
    private function openRoute(EveActor $actor, array $routes, array $menuRoutes): ?string
    {
        foreach ([...array_intersect($menuRoutes, $routes), ...$routes] as $route) {
            if ($this->pages->actionTo($actor, $route) !== null) {
                return $route;
            }
        }

        return null;
    }

    /**
     * เลือกขั้นที่ตรงคำถามก่อน แล้วเติมขั้นที่เหลือตามลำดับจนเต็มเพดาน — พิมพ์กลับตามลำดับจริงพร้อมเลขขั้นเดิม
     *
     * @param  array<int, array<string, mixed>>  $steps
     * @param  array<int, float>  $scores
     */
    private function pick(array $steps, array $scores, int $maxChars): string
    {
        $top = max($scores);
        $order = array_keys($steps);
        // ขั้นที่ตรงใกล้เคียงขั้นที่ดีที่สุดมาก่อน ที่เหลือเรียงตามลำดับจริง (คำถามกว้างๆ จึงได้ตั้งแต่ขั้นแรก)
        usort($order, function (int $a, int $b) use ($scores, $top): int {
            $strong = fn (int $i): float => $top > 0 && $scores[$i] >= $top * 0.6 ? $scores[$i] : 0.0;

            return $strong($b) <=> $strong($a) ?: $a <=> $b;
        });

        $lines = [];
        $used = 0;
        foreach ($order as $i) {
            $line = ($i + 1).'. '.$steps[$i]['title'].': '.preg_replace('/\s*\n\s*/u', ' / ', trim((string) $steps[$i]['body']));
            $length = mb_strlen($line) + 1;
            if ($used + $length > $maxChars) {
                if ($top <= 0) {
                    break;   // ไล่ตามลำดับอยู่ ห้ามข้ามขั้นกลาง
                }

                continue;   // ตัดที่ท้ายขั้นเสมอ ไม่ขาดกลางประโยค
            }
            $lines[$i] = $line;
            $used += $length;
        }
        ksort($lines);

        return implode("\n", $lines);
    }

    /**
     * ตัดคำอังกฤษ (ขึ้นต้นด้วย #) ออก เหลือชิ้นข้อความไว้คิดสัดส่วนที่ตรง
     *
     * @param  array<int, string>  $hits
     * @return array<int, string>
     */
    private function grams(array $hits): array
    {
        return array_values(array_filter($hits, fn (string $h) => $h[0] !== '#'));
    }

    private function flat(string $text): string
    {
        return EveTextMatcher::squash($text);
    }
}
