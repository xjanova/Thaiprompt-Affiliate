<?php

namespace App\Services\FreshMarketBot;

use App\Services\Marketplace\ProductQueryParser;

/**
 * 🧭 แยกเจตนาของข้อความที่ลูกค้าพิมพ์หาพี่ตลาด (ไม่ใช้ AI — เร็ว ฟรี และผลเหมือนเดิมทุกครั้ง)
 *
 *   SEARCH   หาของในตลาดไทยพร้อม → พี่ตลาดค้นให้เอง
 *   ONLINE   หาสินค้าในเว็บ → ส่งต่อน้องอีฟ (พี่ตลาดไม่ค้น)
 *   QUESTION ถามเรื่องระบบ/ธุรกิจ/ทั่วไป → ตอบคำถาม
 *   GREETING ทักทาย   EMPTY ไม่มีข้อความให้อ่าน (อีโมจิ/จุด/ว่าง)
 */
class MarketIntent
{
    public const SEARCH = 'search';

    public const ONLINE = 'online';

    public const QUESTION = 'question';

    public const GREETING = 'greeting';

    public const EMPTY = 'empty';

    /** พูดถึงเว็บ/ร้านออนไลน์ตรง ๆ */
    private const ONLINE_PLACE = '/(?:ใน|บน|จาก|หน้า|ทาง)เว็[บป](?:ไซต์)?|สินค้าออนไลน์|ของออนไลน์|ร้านออนไลน์|ช้อปออนไลน์|ลาซา?ด้า|lazada|shopee|ช้?อปปี้|aliexpress/u';

    /** พูดถึงตลาดไทยพร้อมตรง ๆ (ลูกค้ายังพิมพ์ชื่อเดิม "ตลาดสด" ได้) */
    private const MARKET_PLACE = '/(?:ใน)?ตลาด(?:สด|ไทยพร้อม)|ในตลาด|ใกล้บ้าน|ใกล้ฉัน|ใกล้ผม|ใกล้ๆ|แถวนี้|แถวบ้าน/u';

    /** อยากซื้อ/อยากกิน/ถามว่ามีไหม */
    private const WANT = '/หา|อยากได้|อยากซื้อ|อยากกิน|อยากดื่ม|อยากทาน|กินอะไร|ซื้อ|สั่ง|ต้องการ|สนใจ|มองหา|เอา|ขอ|แนะนำ|หิว|ราคา|กี่บาท|เท่าไหร่|เท่าไร|มี.{0,30}(?:ไหม|มั้ย|มัย|ป่าว|เปล่า|บ้าง|ปะ)|ขาย(?:ไหม|มั้ย|บ้าง|ป่าว|อะไร|ที่ไหน)|มีขาย|ร้านไหน|ที่ไหน/u';

    /** เริ่มประโยคด้วยการหาของ → ชนะหัวข้อพ่วง (SOFT) */
    private const WANT_FIRST = '/^(?:ช่วย|พี่|พี่ตลาด|ขอ|มี|หา|อยาก|ซื้อ|สั่ง|ต้องการ|สนใจ|เอา|แนะนำ|หิว)/u';

    /** ถามวิธี/ความรู้ ไม่ได้หาของ */
    private const HOW_TO = '/ยังไง|อย่างไร|ทำไง|ทำไม|วิธี|สูตร|คืออะไร|แปลว่า|ประโยชน์|แคลอรี|กี่แคล|เก็บ(?:ได้|ไว้|รักษา)|กินได้ไหม|กินได้มั้ย|อันตราย|ต่างกัน|ดีกว่า|เมื่อไหร่|เมื่อไร|ทำอะไร|ช่วยคิด|ปรึกษา|ควร|ไอเดีย/u';

    /** พูดปฏิเสธ/เล่าเรื่อง ไม่ได้หาของ */
    private const NOT_BUYING = '/ไม่(?:เอา|อยาก|ต้องการ|สนใจ|ซื้อ|หิว)|ซื้อ(?:มา)?แล้ว|กินแล้ว|สั่งแล้ว|สั่งไปแล้ว/u';

    /** ลูกค้าเป็นฝ่ายขาย ("ขายผักบุ้งอยู่") ไม่ใช่ถามว่ามีขายไหม */
    private const SELLING = '/^(?:ผม|หนู|ฉัน|เรา|พี่|ที่บ้าน|บ้าน(?:ผม|เรา))?\s*(?:อยาก|จะ|ต้องการ|มี.{1,25}(?:อยาก|จะ|มา))?ขาย(?!.*(?:อะไร|ไหน|ไหม|มั้ย|มัย|บ้าง|ป่าว|เปล่า|ปะ)$).*$/u';

    /** อยากดูของทั้งหมด ไม่ได้ระบุชื่อ */
    private const BROWSE = '/มี(?:ของ|สินค้า|เมนู)?อะไร(?:ขาย|กิน|บ้าง|อร่อย|น่ากิน|แนะนำ)|(?:ขาย|กิน|ทาน)อะไร|หิว|ของสด(?:วันนี้|ใกล้)|เมนู(?:แนะนำ|เด็ด|วันนี้)|ร้าน(?:ไหน|อะไร)?.{0,6}เปิด(?:อยู่|บ้าง)|ร้านใกล้|ดูสินค้า|ดูของ/u';

    /** ไม่ใช่ชื่อของ — "มีใครอยู่ไหม" "มีอะไรให้ช่วย" */
    private const NOT_GOODS = '/ใคร|คนอยู่|อะไร|เรื่อง|ปัญหา|คำถาม|ข้อมูล|เวลา|วันนี้|ตอนนี้|สาขา|ร้าน|เว็บ|ลิงก์|ลิงค์|บริการ|งาน|ของ$/u';

    /** ของสดแบบไม่ระบุชื่อ */
    private const GENERIC = ['ของสด', 'อาหารสด', 'อาหาร', 'กับข้าว'];

    private const GREETINGS = '/^(?:สวัสดี|หวัดดี|หวัดดีจ้า|ดี|ดีจ้า|ดีคับ|ดีครับ|ดีค่ะ|ดีคะ|ฮัลโหล|ฮาโหล|hello|hi|hey|ทัก|ทดสอบ|test)(?:\s*(?:พี่ตลาด|พี่|จ้า|จ้ะ|คะ|ค่ะ|ค่า|ครับ|คับ|ครับผม|ตอนเช้า|ยามเช้า))*$/u';

    public function __construct(
        private readonly GoodsLexicon $lexicon,
        private readonly ProductQueryParser $parser,
    ) {}

    /**
     * @param  bool  $searching  กำลังอยู่ในขั้นตอนค้นหา (พิมพ์ชื่อของลอย ๆ ได้)
     * @return array{kind: string, query: ?string, budget: ?float, tokens: array<int, string>, topics: array<int, string>, known: bool, probe: bool}
     *                                                                                                                                               known = มีชื่อของที่รู้จัก · probe = ข้อความสั้น ลองเทียบชื่อสินค้า/ชื่อร้านจริงได้
     */
    public function classify(string $message, bool $searching = false): array
    {
        $text = $this->normalize($message);

        if (! preg_match('/[\p{L}\p{N}]/u', $text) || preg_match('/^(?:5{3,}\+?|\d{1,2})$/u', $text)) {
            return $this->result(self::EMPTY);
        }
        if (preg_match(self::GREETINGS, $text)) {
            return $this->result(self::GREETING);
        }

        // จำนวน+หน่วยไม่ใช่ชื่อของ ("ส้มตำ 2 จาน" ต้องไม่กลายเป็นหา "จาน" ในเว็บ)
        $goodsText = (string) preg_replace('/\d+\s*(?:จาน|ชาม|หม้อ|แก้ว|กล่อง|ถุง|นาฬิกา)|(?:จาน|ชาม|หม้อ|แก้ว|กล่อง|ถุง)ละ|นาฬิกา(?=\s*$)(?<=\d นาฬิกา)/u', ' ', $text);
        $goods = $this->lexicon->scan($goodsText);
        $hasGoods = $goods['fresh'] !== [] || $goods['online'] !== [];
        $topics = MarketTopics::match($hasGoods ? $goods['rest'] : $text);
        $budget = $this->parser->extractBudget($text);

        $howTo = preg_match(self::HOW_TO, $text) === 1;
        $wants = preg_match(self::WANT, $text) === 1;

        if (preg_match(self::SELLING, $text)) {
            return $this->result(self::QUESTION, topics: array_values(array_unique(array_merge($topics, ['sell']))));
        }

        // หัวข้อธุรกิจชนะการหาของ ยกเว้นหัวข้อพ่วงที่ขึ้นต้นด้วยการหาของชัด ๆ
        $hardTopics = array_diff($topics, MarketTopics::SOFT);
        $softOnly = $hardTopics === [] && $hasGoods && ! $howTo && preg_match(self::WANT_FIRST, $text);
        // "ขอน้องอีฟหาเสื้อให้หน่อย" = หาสินค้าในเว็บ ไม่ใช่ถามว่าน้องอีฟคือใคร
        $asksEve = in_array('eve', $topics, true) && array_diff($hardTopics, ['eve']) === [] && ($hasGoods || $wants);
        if ($topics !== [] && ! $softOnly && ! $asksEve) {
            return $this->result(self::QUESTION, topics: $topics);
        }

        if ($howTo || preg_match(self::NOT_BUYING, $text)) {
            return $this->result(self::QUESTION, topics: $topics);
        }

        $onlinePlace = preg_match(self::ONLINE_PLACE, $text) === 1 || in_array('eve', $topics, true);
        $marketPlace = preg_match(self::MARKET_PLACE, $text) === 1;

        if ($onlinePlace && ! $marketPlace && ($hasGoods || $wants)) {
            return $this->result(self::ONLINE, $this->cleanQuery($text), $budget, $goods['online']);
        }

        if ($goods['online'] !== []) {
            return $this->result(self::ONLINE, $this->cleanQuery($text), $budget, $goods['online'], known: true);
        }

        // คำกว้าง ๆ ("ของสด" "หิวข้าว" "อาหาร") = ขอดูทั้งหมด ไม่ใช่ชื่อของ
        $named = array_values(array_diff($goods['fresh'], self::GENERIC));
        if ($goods['fresh'] !== [] && ($named === [] || preg_match('/^หิวข้าว|^(?:อยาก)?กินข้าว/u', $text)) && ($wants || $searching)) {
            return $this->result(self::SEARCH, null, $budget, known: true);
        }

        if ($goods['fresh'] !== []) {
            // พิมพ์ชื่อของมาเฉย ๆ หรือมีคำว่าอยากได้ = หาของ · เล่าเรื่องยาว ๆ ที่มีชื่ออาหารปนอยู่ = คุยเล่น
            $talk = mb_strlen((string) preg_replace('/\s+/u', '', $goods['rest']));
            if ($wants || $searching || $talk <= 8) {
                return $this->result(self::SEARCH, $this->freshQuery($goodsText, $goods['fresh']), $budget, $goods['fresh'], known: true);
            }

            return $this->result(self::QUESTION);
        }

        if (preg_match(self::BROWSE, $text) || ($marketPlace && $wants)) {
            return $this->result(self::SEARCH, null, $budget);
        }

        // ของที่ไม่อยู่ในคลังคำ แต่พูดชัดว่าอยากได้/ถามว่ามีไหม
        if ($wants || $searching) {
            $query = $this->cleanQuery($text);
            if ($query !== null
                && ! preg_match(self::NOT_GOODS, $query)
                && ! ProductQueryParser::isAbstractWish($query)
                && ($searching ? mb_strlen($query) <= 40 : $this->saysWantToBuy($text))) {
                return $this->result(self::SEARCH, $query, $budget, [$query]);
            }
        }

        return $this->result(self::QUESTION, probe: mb_strlen($text) >= 3 && mb_strlen($text) <= 30);
    }

    /**
     * ข้อความพร้อมอ่าน: ตัวเล็ก · ตัดอีโมจิ/คำลงท้ายสุภาพ (นะคะ ครับ จ้า) · ยุบช่องว่าง
     */
    public function normalize(string $message): string
    {
        $text = mb_strtolower(mb_substr(trim($message), 0, 500));
        $text = (string) preg_replace('/[\x{FE0F}\x{200B}-\x{200D}]/u', '', $text);
        $text = (string) preg_replace('/^[^\p{L}\p{N}]+|[^\p{L}\p{M}\p{N}]+$/u', '', $text);
        $text = (string) preg_replace('/\s+/u', ' ', $text);

        $plain = (string) preg_replace('/(?:\s*(?:ค่ะ|คะ|ค่า|ครับผม|ครับ|คร้าบ|คับ|ฮะ|จ้ะ|จ๊ะ|จ้า|นะ|น้า|หน่อย|ที|เลย|ด้วย))+$/u', '', $text);

        return trim($plain) !== '' ? trim($plain) : $text;
    }

    /** ซื้อ/หา แบบชัดเจน — คำกว้าง ๆ อย่าง "ขอ" "แนะนำ" ยังไม่พอสำหรับของที่ไม่รู้จัก */
    private function saysWantToBuy(string $text): bool
    {
        return preg_match('/^(?:พี่ตลาด|พี่)?\s*(?:ช่วย)?\s*(?:หา|อยากได้|อยากซื้อ|อยากกิน|อยากดื่ม|อยากทาน|ซื้อ|สั่ง|มองหา|ตามหา|ต้องการซื้อ)|มีขาย|ขาย(?:ไหม|มั้ย|ที่ไหน)|^มี.{2,30}(?:ไหม|มั้ย|มัย|ป่าว|ปะ)$/u', $text) === 1;
    }

    /**
     * คำค้นของสด: ตัดคำขอหน้า-ท้าย เหลือชื่อของ · ตัดแล้วยังเป็นประโยคยาว → ใช้คำสินค้าที่จับได้แทน
     *
     * @param  array<int, string>  $tokens
     */
    private function freshQuery(string $text, array $tokens): string
    {
        $query = $this->cleanQuery($text);

        if ($query === null || mb_strlen($query) > 25 || str_contains($query, ' ')) {
            // เรียงตามตำแหน่งที่ลูกค้าพิมพ์ ("ข้าวกะเพราหมู" → ข้าว กะเพรา หมู)
            usort($tokens, static fn (string $a, string $b): int => mb_strpos($text, $a) <=> mb_strpos($text, $b));

            return implode(' ', $tokens);
        }

        return $query;
    }

    /**
     * ตัดคำสั่ง/งบ/คำลงท้าย ออกจากข้อความ เหลือแต่ชื่อของ (null = ไม่เหลืออะไร)
     */
    public function cleanQuery(string $text): ?string
    {
        $q = (string) preg_replace('/(?:งบไม่เกิน|งบประมาณ|งบ|ราคาไม่เกิน|ไม่เกิน|ราคา|ไม่ถึง)\s*[0-9][0-9,.]*\s*(?:บาท)?|[0-9][0-9,.]*\s*บาท/u', ' ', $text);
        $q = (string) preg_replace('/\d+\s*(?:กก\.?|กิโล(?:กรัม)?|ขีด|จาน|ชาม|แก้ว|กล่อง|ถุง|กำ|ลูก|ชิ้น|แพ็ค|ขวด|ฟอง|ตัว|ที่|ห่อ|มัด)(?!\p{L})/u', ' ', $q);
        $q = (string) preg_replace(self::ONLINE_PLACE, ' ', $q);
        $q = (string) preg_replace(self::MARKET_PLACE, ' ', $q);
        $q = (string) preg_replace('/น้อง\s*(?:อี[ฟพ]|eve)/u', ' ', $q);
        $q = trim((string) preg_replace('/\s+/u', ' ', $q));

        $head = '/^(?:พี่ตลาด|พี่|ช่วย|รบกวน|ขอถาม|สอบถาม|อยากรู้|อยากถาม|วันนี้|ตอนนี้|หาซื้อ|สั่งซื้อ|หาร้าน|หา|อยากได้|อยากซื้อ|อยากกิน|อยากดื่ม|อยากทาน|อยากดู|อยากหา|อยาก|ให้|ซื้อ|สั่ง|ต้องการ|สนใจ|มองหา|ตามหา|แนะนำ|ขอดู|ขอ(?!ง)|เอา|หิว|ร้าน(?=ขาย)|ที่ขาย|ขาย|ราคา|มี(?!ด(?:$|[\s]))|กิน|บ้าง|ดูว่า)\s*/u';
        $tail = '/\s*(?:ราคาถูก|ราคา|เท่าไหร่|เท่าไร|กี่บาท|ถูกๆ|ถูก|ดีๆ|อร่อยๆ|อร่อย|สดๆ|หน่อย|ด้วย|ให้ที|ให้|ที่ไหน|มีขาย|ขาย|มีไหม|มีมั้ย|ไหม|มั้ย|มัย|ป่าว|หรือเปล่า|รึเปล่า|เปล่า|ปะ|บ้าง|อีก|ไหน|ได้|ร้าน|มี|อะไร|นะ|คะ|ค่ะ|ครับ|ส่ง|ถึงบ้าน|จัดส่ง|บริการ)$/u';
        for ($i = 0; $i < 6; $i++) {
            $next = trim((string) preg_replace([$head, $tail], '', $q));
            if ($next === $q) {
                break;
            }
            $q = $next;
        }

        $q = trim((string) preg_replace('/^[\p{P}\p{S}\s]+|[\p{P}\p{S}\s]+$/u', '', $q));

        return mb_strlen($q) >= 2 && preg_match('/\p{L}/u', $q) ? mb_substr($q, 0, 60) : null;
    }

    /**
     * @param  array<int, string>  $tokens
     * @param  array<int, string>  $topics
     */
    private function result(string $kind, ?string $query = null, ?float $budget = null, array $tokens = [], array $topics = [], bool $known = false, bool $probe = false): array
    {
        return compact('kind', 'query', 'budget', 'tokens', 'topics', 'known', 'probe');
    }
}
