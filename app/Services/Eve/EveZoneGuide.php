<?php

namespace App\Services\Eve;

use App\Models\User;
use App\Models\ZoneManagerProfile;
use App\Services\Eve\Concerns\FormatsForPrompt;
use App\Services\ThaiAmphoeLocator;
use App\Services\ThaiPlaceFinder;
use App\Services\ZoneManagerQualification;
use App\Services\ZoneMapService;
use App\Services\ZoneSuggestionService;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * น้อง Eve เลือกเขตผู้จัดการให้จากแชท เหลือแค่ผู้ใช้กดปุ่มจองบนแผนที่ (เจ้าของสั่ง 2026-12-25)
 *
 * 🔒 กฎ:
 *   - Eve ไม่จองและไม่ยกเลิกเอง — พาไปที่เขตบนแผนที่ให้ผู้ใช้กดเอง
 *   - ใครคือเจ้าของบัญชี ดูแลเขตไหน จองได้ไหม อ่านจาก Auth และฐานข้อมูลเท่านั้น
 *   - คำตอบเขียนจากเซิร์ฟเวอร์ทั้งหมด จึงไม่บอกว่าเขตว่างทั้งที่มีคนดูแลแล้ว
 *   - ถามความรู้ (รายได้ หน้าที่ เงื่อนไข) = ปล่อยให้ AI ตอบจาก EveKnowledge
 */
class EveZoneGuide
{
    use FormatsForPrompt;

    public const PAGE = 'user.zone-map.index';

    /** ข้อความที่ปุ่มในแชทส่งแทนผู้ใช้ */
    public const SAY = 'เลือกเขตว่างให้หน่อย';

    /** ประโยคที่ Eve ถามค้างไว้ — ผู้ใช้ตอบแค่ชื่อจังหวัด/อำเภอต่อจากประโยคนี้ก็พอ */
    public const ASK_PLACE = 'อยากดูแลเขตในจังหวัดไหนคะ';

    public const ASK_WHICH = 'หมายถึงจังหวัดไหนคะ';

    /** ตอบช้ากว่านี้ (วินาที) ไม่นับว่าตอบคำถามเดิม */
    private const ANSWER_SECONDS = 1800;

    private const MAX_BUTTONS = 4;

    private const ZONE = '(?:เขต|โซน|อำเภอ|พื้นที่ดูแล)';

    /** เรื่องอื่นที่มีคำว่าเขต/อำเภอ/จองปนอยู่ */
    private const OTHER = '/(จัดส่ง|ส่งของ|ส่งสินค้า|ส่งอาหาร|ค่าส่ง|โรงแรม|ที่พัก|ห้อง|รีสอร์[ทต]|โต๊ะ|คิว|ตั๋ว|จองรถ|เช่ารถ|ไรเดอร์|สินค้า|อาหาร|เที่ยว|ไปรษณีย์|(?:แก้|กรอก|เปลี่ยน|เพิ่ม|ใส่)ที่อยู่)/u';

    private const NEGATIVE = '/(ไม่(?:ได้)?(?:อยาก|เอา|ต้องการ|สนใจ|ขอ)|อย่า)/u';

    /** กดแล้วไม่ผ่าน = แจ้งปัญหา ให้เส้นทางปกติพาไปหาทีมงาน */
    private const PROBLEM = '/(ไม่ได้|ไม่สำเร็จ|ไม่ขึ้น|ผิดพลาด|error|บั๊ก|bug|ค้าง)/iu';

    private const INFO = '/(คืออะไร|ทำอะไร|ต้องทำ|หน้าที่|รายได้|ได้เงิน|ได้เท่าไ|ได้อะไร|เปอร์เซ็น|%|ส่วนแบ่ง|อนุมัติ|ทำไม|เงื่อนไข|กติกา|กี่เขต|กี่อำเภอ|ได้กี่|คุณสมบัติ|ดีไหม|ดีมั้ย|ต่างกัน|แต่งตั้ง|เขตของออเดอร์)/u';

    private const HOW = '/(ยังไง|อย่างไร|วิธี)/u';

    private const CANCEL = '/(?:ยกเลิก|คืน|ปล่อย|เลิก\s?(?:จอง|ดูแล)).{0,15}?(?:'.self::ZONE.'|จอง|ดูแล)/u';

    private const MINE = '/(?:เขต(?:ที่)?(?:ของ)?\s?(?:ฉัน|ผม|หนู|เรา|ตัวเอง|พี่)|(?:ฉัน|ผม|หนู|เรา|พี่)\s?(?:ดูแล|จอง|มี)\s?เขต(?:ไหน|อะไร)|จองเขตไหน(?:ไว้|ไปแล้ว|บ้าง))/u';

    private const WHO = '/(ใคร.{0,12}(?:ดูแล|จอง|ผู้จัดการ)|ผู้จัดการเขต.{0,40}(?:ใคร|ชื่ออะไร)|(?:หา|ติดต่อ|ทัก|คุยกับ|แชทหา)\s?ผู้จัดการเขต|(?:ดูแล|จอง)(?:อยู่)?(?:โดย|คือ)ใคร|มี(?:คน|ผู้|ใคร)\s?(?:ดูแล|จอง).{0,6}(?:ยัง|ไหม|มั้ย))/u';

    private const PICK = '/(?:(?:จอง|เลือก|แนะนำ|หา|ขอ|เอา|อยาก(?:จะ)?(?:ได้|ดูแล|จอง|เป็น)|สมัคร(?:เป็น)?|ดูแล|รับ)\s?(?:ดูแล|จอง|ผู้จัดการ|หัวหน้า)?\s?'.self::ZONE.'|'.self::ZONE.'.{0,40}ว่าง)/u';

    private const CARE = '/(?:จะ|อยาก|ขอ|เลือก|จอง|ที่|แถว|ใน|ไป|เอา|ดูแล|เลย|ให้|หน่อย|ว่าง|ไหม|มั้ย|ได้|ครับ|คับ|ค่ะ|คะ|นะ|ค่า|จ้า|น้อง|eve|อีฟ|ช่วย|พา|หา|กับ|และ|หรือ|ๆ|ฉัน|ผม|หนู|เรา)+/iu';

    public function __construct(
        private readonly ZoneMapService $zones,
        private readonly ZoneSuggestionService $suggestions,
        private readonly ThaiPlaceFinder $places,
        private readonly ThaiAmphoeLocator $locator,
    ) {}

    /**
     * จัดการเองถ้าเป็นเรื่องเลือก/ดูเขต · null = ไม่ใช่เรื่องนี้ ให้ Eve ตอบตามปกติ
     *
     * @param  string|null  $page  ชื่อ route ของหน้าที่ยืนอยู่ (ผ่าน whitelist แล้ว)
     * @param  callable():array<int,array<string,mixed>>  $history  บทสนทนาล่าสุดฝั่งเซิร์ฟเวอร์
     * @return array{reply:string,mood:string,actions:array<int,array<string,string>>,upgraded:bool,zone:string|null}|null
     */
    public function handle(EveActor $actor, string $message, ?string $page, callable $history): ?array
    {
        try {
            $text = trim((string) preg_replace('/\s+/u', ' ', mb_strtolower($message)));
            $place = null;
            $intent = $this->intent($text, $page === self::PAGE, $place);
            $last = '';
            if (! $actor->isGuest() && ($intent === null || str_contains($text, 'อื่น'))) {
                [$last, $previous] = $this->lastTurns($history);
                if ($intent === null) {
                    $place = $this->answerPlace($text, $last, $previous);
                    $intent = $place !== null ? 'pick' : null;
                }
            }
            if ($intent === null) {
                return null;
            }

            if ($actor->isGuest()) {
                return $this->answer(
                    'แผนที่เขตดูได้เมื่อเข้าสู่ระบบแล้วค่ะ เข้าแล้วบอกชื่ออำเภอหรือจังหวัด Eve จะพาไปที่เขตนั้นบนแผนที่ให้เลย',
                    [['label' => 'เข้าสู่ระบบ', 'url' => route('login')], ['label' => 'สมัครสมาชิก', 'url' => route('register')]]
                );
            }

            $place ??= $this->places->find($text);

            return match ($intent) {
                'cancel' => $this->cancel($actor->user, $place),
                'mine' => $this->mine($actor->user),
                'who' => $this->who($actor->user, $place),
                default => $this->pick($actor->user, $place, str_contains($text, 'อื่น') ? $last : ''),
            };
        } catch (Throwable $e) {
            // ไฟล์แผนที่/ฐานข้อมูลมีปัญหา → ให้ Eve ตอบตามปกติ (มีปุ่มไปหน้าแผนที่อยู่แล้ว)
            Log::warning('Eve: เลือกเขตให้ไม่สำเร็จ', ['user_id' => $actor->user?->id, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * ผู้ใช้ต้องการอะไร: pick = เลือก/ถามว่าเขตว่างไหม · who = ใครดูแล · mine = เขตของฉัน · cancel = ยกเลิก · null = ไม่ใช่เรื่องนี้
     *
     * @param  bool  $onMap  ยืนอยู่หน้าแผนที่เขต (พิมพ์แค่ชื่ออำเภอก็รู้ว่าหมายถึงอะไร)
     * @param  array<string,mixed>|null  $place  ผลค้นหาชื่อสถานที่ ถ้าต้องใช้ตัดสินใจไปแล้ว
     */
    public function intent(string $text, bool $onMap = false, ?array &$place = null): ?string
    {
        if (preg_match(self::OTHER, $text) === 1 || preg_match(self::NEGATIVE, $text) === 1
            || preg_match(self::PROBLEM, $text) === 1 || preg_match(self::INFO, $text) === 1) {
            return null;
        }

        $named = function () use ($text, &$place): bool {
            $place ??= $this->places->find($text);

            return $place['amphoes'] !== [] || $place['provinces'] !== [] || $place['ambiguous'] !== null;
        };

        if (preg_match(self::HOW, $text) === 1 && ! $named()) {
            return null;
        }
        if (preg_match(self::CANCEL, $text) === 1) {
            return preg_match('/'.self::ZONE.'/u', $text) === 1 || $onMap ? 'cancel' : null;
        }
        if (preg_match(self::MINE, $text) === 1) {
            return 'mine';
        }
        if (preg_match(self::WHO, $text) === 1) {
            return (str_contains($text, 'เขต') || $onMap) && $named() ? 'who' : null;
        }
        if (preg_match(self::PICK, $text) === 1) {
            return 'pick';
        }

        // "อยากดูแลแม่ริม" จากหน้าไหนก็ได้ · อยู่หน้าแผนที่พิมพ์แค่ "แม่ริม เชียงใหม่" ก็พอ
        if (! $onMap && ! str_contains($text, 'ดูแล')) {
            return null;
        }

        return mb_strlen($text) <= 80 && $named() && $this->onlyPlace($place['rest']) ? 'pick' : null;
    }

    /**
     * ข้อความมีแต่ชื่อสถานที่กับคำสุภาพ/คำขอ ไม่มีเรื่องอื่นปน
     */
    private function onlyPlace(string $rest): bool
    {
        return trim((string) preg_replace(self::CARE, '', $rest)) === '';
    }

    /**
     * ข้อความล่าสุดของ Eve (ถ้ายังไม่เก่าเกิน) และข้อความก่อนหน้านั้นของผู้ใช้
     *
     * @param  callable():array<int,array<string,mixed>>  $history
     * @return array{0:string,1:string}
     */
    private function lastTurns(callable $history): array
    {
        $turns = array_values($history());
        $last = end($turns) ?: [];
        if (($last['role'] ?? '') !== 'assistant' || now()->getTimestamp() - (int) ($last['ts'] ?? 0) > self::ANSWER_SECONDS) {
            return ['', ''];
        }

        $before = $turns[count($turns) - 2] ?? [];

        return [(string) ($last['content'] ?? ''), ($before['role'] ?? '') === 'user' ? (string) ($before['content'] ?? '') : ''];
    }

    /**
     * ตอบสั้นๆ ("เชียงใหม่") ต่อจากที่ Eve เพิ่งถามว่าจังหวัดไหน
     *
     * @return array<string,mixed>|null
     */
    private function answerPlace(string $text, string $last, string $previous): ?array
    {
        $which = str_contains($last, self::ASK_WHICH);
        if ((! $which && ! str_contains($last, self::ASK_PLACE)) || mb_strlen($text) > 60 || preg_match(self::NEGATIVE, $text) === 1) {
            return null;
        }

        $place = $this->places->find($text);
        if ($which && $place['amphoes'] === [] && $place['provinces'] !== []) {
            // "เฉลิมพระเกียรติ" → "จังหวัดไหน" → "น่าน"
            $place = $this->places->find($previous.' '.$text);
        }

        return $place['amphoes'] !== [] || $place['provinces'] !== [] || $place['ambiguous'] !== null ? $place : null;
    }

    /**
     * เลือกเขตให้
     *
     * @param  array<string,mixed>  $place
     * @param  string  $except  คำตอบก่อนหน้าของ Eve — ขอ "เขตอื่น" จะไม่เสนอเขตเดิมซ้ำ
     */
    private function pick(User $user, array $place, string $except): array
    {
        if (! $this->zones->canClaim($user)) {
            return $this->notAllowed($user, $place);
        }

        if ($place['amphoes'] === [] && $place['ambiguous'] !== null) {
            return $this->askWhich($place['ambiguous']);
        }
        if ($place['amphoes'] !== []) {
            return $this->pickNamed($user, $place['amphoes']);
        }

        $province = $place['provinces'][0] ?? null;
        $near = $province === null && $except !== '' ? ($this->places->find($except)['amphoes'][0] ?? null) : null;
        $found = $this->suggestions->suggest($user, $province, $near, 12);
        $zones = array_values(array_filter($found['zones'], fn ($z) => $except === '' || ! str_contains($except, $z['label'])));

        return match (true) {
            $found['status'] === ZoneSuggestionService::NEED_PROVINCE => $this->answer(
                self::ASK_PLACE.' บอกชื่อจังหวัดหรืออำเภอมาได้เลย เช่น เชียงใหม่ หรือ แม่ริม แล้ว Eve จะเลือกเขตที่ยังว่างให้',
                [$this->map('เลือกเองบนแผนที่')]
            ),
            $found['status'] === ZoneSuggestionService::FULL => $this->answer(
                'ตอนนี้คุณจองครบ '.ZoneMapService::MAX_CLAIMS_PER_USER.' อำเภอ ซึ่งเป็นจำนวนสูงสุดต่อคนแล้วค่ะ ถ้าอยากเปลี่ยนเขต ยกเลิกเขตที่ไม่ได้ดูแลก่อน แล้วค่อยจองเขตใหม่',
                [$this->map('ดูเขตของฉัน')]
            ),
            $found['status'] === ZoneSuggestionService::NONE_FREE || $zones === [] => $this->answer(
                ($province !== null ? $this->provinceName($province).' มีผู้ดูแลครบทุกเขตแล้วค่ะ ' : 'ตอนนี้ยังไม่เจอเขตว่างอื่นค่ะ ').self::ASK_PLACE.' บอกจังหวัดอื่นมาได้เลย',
                [$this->map('ดูแผนที่ทั้งประเทศ')]
            ),
            default => $this->offer($user, $zones),
        };
    }

    /**
     * เสนอเขตว่าง: เขตแรกเลือกไว้ให้แล้ว ที่เหลือเป็นตัวเลือก
     *
     * @param  array<int,array<string,string>>  $zones
     */
    private function offer(User $user, array $zones, string $intro = ''): array
    {
        $zones = array_slice($zones, 0, 3);
        $first = $zones[0];
        $reply = $intro."Eve เลือก {$first['label']} ไว้ให้แล้วค่ะ เขตนี้ยังว่าง ({$first['reason']})";
        if (count($zones) > 1) {
            $reply .= "\n\nถ้ายังไม่ถูกใจ มีเขตว่างอื่นอีก\n".implode("\n", array_map(fn ($z) => "- {$z['label']} ({$z['reason']})", array_slice($zones, 1)));
        }

        return $this->answer(
            $reply."\n\n".$this->pressToBook($user),
            array_map(fn ($z, $i) => $this->zone(($i === 0 ? 'ไปกดจอง ' : 'ดู ').$z['name'], $z['code']), $zones, array_keys($zones)),
            $first['code']
        );
    }

    /**
     * ผู้ใช้บอกชื่ออำเภอมาเอง
     *
     * @param  array<int,string>  $codes
     */
    private function pickNamed(User $user, array $codes): array
    {
        $codes = array_slice($codes, 0, self::MAX_BUTTONS);
        $owners = $this->owners();

        if (count($codes) > 1) {
            $lines = array_map(fn ($c) => '- '.$this->locator->label($c).' '.match (true) {
                ! isset($owners[$c]) => 'ยังว่าง',
                $owners[$c] === (int) $user->id => 'คุณดูแลอยู่แล้ว',
                default => 'มีผู้ดูแลแล้ว',
            }, $codes);
            $free = array_values(array_filter($codes, fn ($c) => ! isset($owners[$c])));

            return $this->answer(
                "ดูให้แล้วค่ะ\n".implode("\n", $lines).($free !== [] ? "\n\n".$this->pressToBook($user) : ''),
                array_map(fn ($c) => $this->zone((isset($owners[$c]) ? 'ดู ' : 'ไปกดจอง ').$this->name($c), $c), $codes),
                $free[0] ?? $codes[0]
            );
        }

        $code = $codes[0];
        $label = $this->locator->label($code);
        $owner = $owners[$code] ?? null;
        if ($owner === null) {
            return $this->answer(
                "{$label} ยังว่างค่ะ Eve เลือกไว้ให้แล้ว\n\n".$this->pressToBook($user),
                [$this->zone('ไปกดจอง '.$this->name($code), $code), ['label' => 'เลือกเขตอื่นให้', 'say' => self::SAY]],
                $code
            );
        }
        if ($owner === (int) $user->id) {
            return $this->answer(
                "คุณดูแล {$label} อยู่แล้วค่ะ ถ้าอยากได้เขตเพิ่ม บอก Eve ให้เลือกเขตว่างให้ได้เลย",
                [$this->zone('ดูเขตนี้บนแผนที่', $code), ['label' => 'เลือกเขตว่างให้', 'say' => self::SAY]],
                $code
            );
        }

        // มีคนดูแลแล้ว → เสนอเขตว่างที่ใกล้ที่สุดแทน
        $taken = "{$label} มีผู้ดูแลแล้วค่ะ คือคุณ".$this->managerName($owner).' ';
        $near = $this->suggestions->suggest($user, null, $code, 3)['zones'];

        return $near !== []
            ? $this->offer($user, $near, $taken)
            : $this->answer($taken, [$this->zone('ดูเขตนี้บนแผนที่', $code)], $code);
    }

    /**
     * ชื่ออำเภอซ้ำกันหลายจังหวัด
     *
     * @param  array{name:string,codes:array<int,string>}  $ambiguous
     */
    private function askWhich(array $ambiguous): array
    {
        return $this->answer(
            "ชื่อ {$ambiguous['name']} มีอยู่หลายจังหวัดค่ะ ".self::ASK_WHICH,
            array_map(fn ($c) => [
                'label' => $this->provinceName(substr($c, 0, 2)),
                'say' => 'จองเขต'.$ambiguous['name'].' จังหวัด'.$this->provinceName(substr($c, 0, 2)),
            ], $ambiguous['codes'])
        );
    }

    /**
     * บริษัทยังไม่ได้เปิดให้คนนี้จองเขต → บอกตรง ๆ และพาไปหาคนที่ช่วยได้
     *
     * @param  array<string,mixed>  $place
     */
    private function notAllowed(User $user, array $place): array
    {
        $ticket = ['label' => EvePageContext::TICKET_LABEL, 'url' => route('user.tickets.create')];
        if (count($place['amphoes']) === 1 && isset($this->owners()[$place['amphoes'][0]])) {
            return $this->who($user, $place);
        }

        if (ZoneManagerQualification::enabled()) {
            return $this->answer(
                $this->zones->claimDeniedText($user).'ค่ะ',
                [['label' => 'เปิดหน้าคุณสมบัติผู้จัดการเขต', 'url' => route('user.zone-map.qualification')], $this->map('เปิดหน้าผู้จัดการเขต')]
            );
        }

        return $this->answer(
            "ตอนนี้จองเขตได้เฉพาะคนที่บริษัทกำหนดเป็นผู้จัดการเขตค่ะ บัญชีนี้ยังไม่อยู่ในรายชื่อ\n\nถ้าสนใจดูแลเขต แจ้งทีมงานพร้อมบอกอำเภอที่อยากดูแลได้เลย ส่วนหน้าผู้จัดการเขตใกล้คุณเปิดดู แชท และร้องเรียนได้ตามปกติ",
            [$ticket, isset($place['amphoes'][0]) ? $this->zone('ดูเขตนี้บนแผนที่', $place['amphoes'][0]) : $this->map('เปิดแผนที่เขต')]
        );
    }

    /**
     * ใครดูแลเขตนี้
     *
     * @param  array<string,mixed>  $place
     */
    private function who(User $user, array $place): array
    {
        if ($place['amphoes'] === []) {
            return $place['ambiguous'] !== null
                ? $this->askWhich($place['ambiguous'])
                : $this->answer(
                    $this->provinceName($place['provinces'][0]).' แต่ละอำเภอมีผู้ดูแลคนละคนค่ะ บอกชื่ออำเภอมา Eve จะดูให้ หรือเปิดแผนที่จังหวัดนี้ได้เลย',
                    [['label' => 'เปิดแผนที่จังหวัดนี้', 'url' => route(self::PAGE, ['province' => $place['provinces'][0]]), 'province' => $place['provinces'][0]]]
                );
        }

        $code = $place['amphoes'][0];
        $owner = $this->owners()[$code] ?? null;
        if ($owner === (int) $user->id) {
            return $this->answer('คุณเป็นผู้ดูแล '.$this->locator->label($code).' ค่ะ', [$this->zone('ดูเขตนี้บนแผนที่', $code)], $code);
        }
        if ($owner !== null) {
            return $this->answer(
                $this->locator->label($code).' ดูแลโดยคุณ'.$this->managerName($owner).' ค่ะ แชทหากันได้จากหน้าแผนที่เขตเลย',
                [['label' => 'แชทหาผู้จัดการเขต', 'url' => route(self::PAGE, ['chat' => $owner])], $this->zone('ดูเขตนี้บนแผนที่', $code)],
                $code
            );
        }

        return $this->answer(
            $this->locator->label($code).' ยังไม่มีผู้จัดการเขตดูแลค่ะ',
            [$this->zone($this->zones->canClaim($user) ? 'ไปกดจอง '.$this->name($code) : 'ดูเขตนี้บนแผนที่', $code)],
            $code
        );
    }

    /** เขตที่เจ้าของบัญชีดูแลอยู่ */
    private function mine(User $user): array
    {
        $codes = $this->codesOf($user);
        if ($codes === []) {
            return $this->zones->canClaim($user)
                ? $this->answer('ตอนนี้ยังไม่ได้จองเขตไหนไว้ค่ะ ให้ Eve เลือกเขตว่างให้ได้เลย', [['label' => 'เลือกเขตว่างให้', 'say' => self::SAY], $this->map('เปิดแผนที่เขต')])
                : $this->answer('บัญชีนี้ยังไม่ได้ดูแลเขตไหนค่ะ', [$this->map('เปิดแผนที่เขต')]);
        }

        return $this->answer(
            'คุณดูแลอยู่ '.count($codes).' เขตค่ะ ได้แก่ '.$this->labels($codes),
            array_map(fn ($c) => $this->zone('ดู '.$this->name($c), $c), array_slice($codes, 0, self::MAX_BUTTONS)),
            count($codes) === 1 ? $codes[0] : null
        );
    }

    /**
     * ยกเลิกเขต — Eve ไม่ยกเลิกให้เอง พาไปที่ปุ่มยกเลิก
     *
     * @param  array<string,mixed>  $place
     */
    private function cancel(User $user, array $place): array
    {
        $mine = $this->codesOf($user);
        if ($mine === []) {
            return $this->answer('บัญชีนี้ไม่ได้จองเขตไหนไว้ค่ะ จึงไม่มีอะไรต้องยกเลิก', [$this->map('เปิดแผนที่เขต')]);
        }

        $named = array_values(array_intersect($place['amphoes'], $mine));
        if ($place['amphoes'] !== [] && $named === []) {
            return $this->answer(
                $this->locator->label($place['amphoes'][0]).' ไม่ใช่เขตที่คุณจองไว้ค่ะ เขตของคุณคือ '.$this->labels($mine),
                array_map(fn ($c) => $this->zone('ดู '.$this->name($c), $c), array_slice($mine, 0, self::MAX_BUTTONS))
            );
        }

        $codes = $named !== [] ? $named : $mine;

        return $this->answer(
            (count($codes) === 1 ? 'เปิด '.$this->locator->label($codes[0]).' ให้แล้วค่ะ ' : 'อยากยกเลิกเขตไหนคะ เลือกได้เลย ')
                .'กดปุ่ม ยกเลิกการจอง ในกล่องพื้นที่บนหน้าแผนที่ เขตที่ยกเลิกแล้วคนอื่นจองต่อได้ทันที ส่วนคุณจองอำเภอเดิมซ้ำไม่ได้ '.ZoneMapService::REBOOK_HOURS.' ชั่วโมงค่ะ',
            array_map(fn ($c) => $this->zone('ไปที่ '.$this->name($c), $c), array_slice($codes, 0, self::MAX_BUTTONS)),
            count($codes) === 1 ? $codes[0] : null
        );
    }

    /** ประโยคปิดท้ายเมื่อเลือกเขตให้แล้ว */
    private function pressToBook(User $user): string
    {
        return 'เหลือแค่กดปุ่ม จองพื้นที่นี้ บนแผนที่ค่ะ'
            .($this->zones->isApproved($user) ? '' : ' การจองเป็นการจับเขตไว้ก่อน ส่วนแบ่งของเขตเริ่มนับเมื่อบริษัทอนุมัติเป็นผู้จัดการเขตแล้ว');
    }

    /** @return array<int|string,int> รหัสอำเภอ → ไอดีผู้ดูแล (เท่าที่แสดงบนแผนที่) */
    private function owners(): array
    {
        return $this->zones->visibleClaims()->pluck('user_id', 'amp_code')->map(fn ($id) => (int) $id)->all();
    }

    /** @return array<int,string> */
    private function codesOf(User $user): array
    {
        return array_map('strval', array_keys($this->owners(), (int) $user->id, true));
    }

    private function managerName(int $userId): string
    {
        $name = ZoneManagerProfile::query()->where('user_id', $userId)->value('display_name')
            ?: User::query()->whereKey($userId)->value('name');

        return $this->safeText((string) $name, 60) ?: 'ผู้จัดการเขต';
    }

    /** @param  array<int,string>  $codes */
    private function labels(array $codes): string
    {
        $shown = implode(', ', array_map($this->locator->label(...), array_slice($codes, 0, 5)));

        return count($codes) > 5 ? $shown.' และอีก '.(count($codes) - 5).' เขต' : $shown;
    }

    private function name(string $code): string
    {
        return $this->zones->amphoeIndexOrFail()[$code][0] ?? $code;
    }

    private function provinceName(string $code): string
    {
        return $this->locator->placeNames()['titles'][$code] ?? 'จังหวัดนี้';
    }

    /**
     * @param  array<int,array<string,string>>  $actions
     * @param  string|null  $zone  เขตที่ให้แผนที่บินไปหา ถ้าผู้ใช้เปิดหน้าแผนที่อยู่แล้ว
     */
    private function answer(string $reply, array $actions, ?string $zone = null): array
    {
        return ['reply' => trim($reply), 'mood' => 'happy', 'actions' => array_values($actions), 'upgraded' => false, 'zone' => $zone];
    }

    /** ปุ่มพาไปที่เขตบนแผนที่ (zone = หน้าแผนที่เปิดอยู่แล้วให้บินไปเลย ไม่ต้องโหลดใหม่) */
    private function zone(string $label, string $code): array
    {
        return ['label' => $label, 'url' => route(self::PAGE, ['zone' => $code, 'from' => 'eve']), 'zone' => $code];
    }

    private function map(string $label): array
    {
        return ['label' => $label, 'url' => route(self::PAGE)];
    }
}
