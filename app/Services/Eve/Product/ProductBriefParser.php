<?php

namespace App\Services\Eve\Product;

/**
 * อ่านข้อมูลสินค้าจากข้อความภาษาพูดของร้าน เช่น
 * "กะเพราหมูสับ ต้นทุน 35 กำไร 20 PV 2 ใส่ไข่ +10 เพิ่มท็อปปิ้งชีส +15 พิเศษ +20 มี 30 กล่อง"
 *
 * อ่านด้วยกฎตายตัว ไม่ใช้ AI — ตัวเลขเงินทุกตัวต้องมาจากที่ร้านพิมพ์เองเท่านั้น (ห้ามเดาต้นทุน)
 */
final class ProductBriefParser
{
    public const UNITS = 'จาน|ชาม|กล่อง|ถุง|ชุด|แก้ว|ขวด|ชิ้น|อัน|ตัว|ผืน|คู่|ห่อ|แพ็ค|แพค|แพ็ก|ลูก|กิโลกรัม|กิโล|กก\.?|โล|ขีด|กำ(?!ไร)|มัด|ไม้|ก้อน|แผ่น|เล่ม|ใบ|กระปุก|ซอง|ลัง|โหล|เมตร|ม้วน|ด้าม|เครื่อง|ถ้วย|เซ็ต|เซต|ต้น|หลอด|กระป๋อง|แผง|ฟอง|หัว|พวง|หวี|ถาด|เข่ง|รายการ';

    /** คำที่คั่นระหว่างป้ายกับตัวเลขได้ เช่น "ต้นทุนอยู่ที่จานละประมาณ 35" */
    private const LINK = '(?:\s|:|=|(?:เพิ่ม|เปลี่ยน|แก้|ลด)เป็น|อยู่ที่|อยู่|ที่|คือ|เป็น|ประมาณ|ราวๆ|ราว|สัก|ตก|รวม|ทั้งหมด|ขอ|ได้|เอา|แค่|ต่อ\s*(?:'.self::UNITS.')|(?:'.self::UNITS.')\s*ละ|ละ|นะ)*+';

    /** จำนวนเต็มก้อนเสมอ (atomic) — ห้ามถอยไปอ่าน 35 เป็น 3 */
    private const NUM = '((?>\d+(?:\.\d+)?))(?!\d)';

    private const BAHT = '(?:\s*(?:บาท|บ\.))?';

    private const PV = '(?:(?<![a-z])p\.?v\.?(?![a-z])|พีวี)';

    /** คำที่บอกว่าเป็นขนาด ไม่ใช่ท็อปปิ้ง */
    private const SIZE = '/^(?:ธรรมดา|ปกติ|พิเศษ|จัมโบ้|(?:'.self::UNITS.')?\s*(?:ใหญ่(?:พิเศษ)?|กลาง|เล็ก|มินิ|จัมโบ้|พิเศษ)|(?:ไซซ์|ไซส์|ไซด์|ขนาด|size)\s*\S.*|(?:x{0,3}[sl]|m))$/iu';

    /** คำขึ้นต้นของตัวเลือกเสริม */
    private const ADDON_START = '(?:เพิ่ม\s*ท็?[อ๊]?อ?ปปิ้ง|ท็?[อ๊]?อ?ปปิ้ง|ใส่|เพิ่ม|พิเศษ|จัมโบ้|ธรรมดา|ไซซ์|ไซส์|ขนาด|size)';

    /** "เพิ่มสินค้า 1 รายการ" ไม่ใช่ท็อปปิ้ง */
    private const NOT_ADDON = '/^(?:สินค้า|เมนู|รายการ|รูป|ภาพ|จำนวน|สต|ราคา|กำไร|ต้นทุน|ทุน|p\.?v|พีวี|ให้|หน่อย|ของ|ข้อมูล|ละ|อีก|มา|เป็น)/iu';

    private const START_FILLER = '/^(?:[\s\p{P}\p{S}]|น้อง\s*(?:eve(?![a-z])|อีฟ|อีพ)|eve(?![a-z])|อีฟ|ช่วย|รบกวน|ฝาก|อยาก(?:จะ|ให้|ได้)?|ต้องการ|(?:ลง|เพิ่ม|ขึ้น|กรอก|โพสต์|โพส)\s*(?:(?:ขาย|สินค้า|เมนู|ของ|รายการ)\s*)+(?:ใหม่)?\s*(?:ให้|ชื่อ|คือ|หน่อย)?|(?:ลง|เพิ่ม|ขึ้น|กรอก|ขอ|จะ|นี่|คือ|เป็น|ว่า|และ|กับ|มี|นะ|ได้|ให้|เปลี่ยน|แก้)(?=\s|$)|ให้หน่อย|หน่อย|ขาย|สินค้า|เมนู|ตัวนี้|อันนี้|รูปนี้|ชื่อ|แล้วก็|ค่ะ|ครับ)/iu';

    private const END_FILLER = '/(?:[\s\p{P}\p{S}]|(?:'.self::UNITS.')\s*ละ|ค่ะ|คะ|ครับ|คับ|จ้า|จ้ะ|หน่อย|ให้ที|(?<=\s)(?:นะ|น้า|ให้|ด้วย|เลย|ราคา|ขาย|ต้นทุน|ทุน|กำไร|จำนวน|หมวด|และ|แล้วก็|กับ|มี|ๆ))$/u';

    /** ข้อความที่ไม่ใช่ชื่อสินค้าแน่ ๆ */
    private const NOT_NAME = '/(?:ยังไง|อย่างไร|อะไร|(?<!ผ้า)(?<!เส้น)(?<!ร้อย)ไหม|มั้ย|หรือเปล่า|รึเปล่า|ทำไม|เท่าไ|เมื่อไ|ขอบคุณ|สวัสดี|โอเค|^ok|ตกลง|ยืนยัน|ยกเลิก|ไม่รู้|ไม่ทราบ|ไม่แน่ใจ|^ใช่|^ไม่|ทักทาย|^เอา$|^(?:ต้นทุน|ทุน|กำไร|ราคา(?:ขาย)?|จำนวน|หมวด(?:หมู่)?|หน่วย|ตัวเลือก(?:เสริม)?|รายละเอียด|พีวี|pv)$|\?)/iu';

    private const DIGIT_WORDS = ['ศูนย์' => 0, 'หนึ่ง' => 1, 'เอ็ด' => 1, 'สอง' => 2, 'ยี่' => 2, 'สาม' => 3, 'สี่' => 4, 'ห้า' => 5, 'หก' => 6, 'เจ็ด' => 7, 'แปด' => 8, 'เก้า' => 9];

    private const SCALE_WORDS = ['สิบ' => 10, 'ร้อย' => 100, 'พัน' => 1000, 'หมื่น' => 10000];

    /**
     * @param  string|null  $asking  คำถามล่าสุดของน้อง Eve — ตอบมาแค่ "35" จะได้รู้ว่าตอบเรื่องไหน
     * @return array<string, mixed> เฉพาะช่องที่ร้านบอกมาจริง: name, name_guess, description, category_hint,
     *                              cost, profit, profit_unit, price, pv, quantity, made_to_order, unit, addons
     *
     * @example parse('ต้นทุน 35 กำไร 20') → ['cost' => 35.0, 'profit' => 20.0, 'profit_unit' => 'baht']
     */
    public function parse(string $message, ?string $asking = null): array
    {
        $text = $this->normalize($message);
        $out = [];

        // รายละเอียดยาว ๆ แยกออกก่อน ตัวเลขในนั้นไม่ใช่ราคา/จำนวน
        $text = $this->take('/(?:รายละเอียด|คำอธิบาย)(?:สินค้า)?\s*[:=]?\s+(.{3,})$/us', $text, function (array $m) use (&$out) {
            $out['description'] = trim($m[1]);
        });

        if ($asking !== null && ($direct = $this->directAnswer($text, $asking)) !== null) {
            return $direct + $out;
        }

        $text = $this->plusAddons($text, $addons);
        $text = $this->money($text, $out, $asking);
        $text = $this->spokenAddons($text, $addons);
        $text = $this->stock($text, $out, $asking);
        $text = $this->price($text, $out, $asking);
        $this->resolveSizes($addons, $out);
        if ($addons !== []) {
            $out['addons'] = $addons;
        }

        $text = $this->take('/หมวด(?:หมู่)?\s*[:=]?\s*([^|,\n\d]{2,40})/u', $text, function (array $m) use (&$out) {
            $out['category_hint'] = $this->trimName($m[1]);
        });
        $text = $this->take('/(?:เปลี่ยนชื่อ(?:สินค้า|เมนู)?(?:เป็น|ว่า)?|ชื่อ(?:สินค้า|เมนู|ว่า|คือ)*)\s*[:=]?\s*([^|,\n]{2,120})/u', $text, function (array $m) use (&$out) {
            $name = $this->trimName($m[1]);
            if ($this->isName($name)) {
                $out['name'] = $name;
            }
        });

        if (! isset($out['name']) && ($guess = $this->guessName($text)) !== null) {
            $out['name_guess'] = $guess;
        }

        return $out;
    }

    /** ตอบสั้น ๆ ต่อจากคำถาม เช่น "35" "35 บาท" "30%" "ไม่ให้" — มีป้ายอื่นปนมา = อ่านแบบปกติ */
    private function directAnswer(string $text, string $asking): ?array
    {
        $bare = trim(preg_replace('/(?:ค่ะ|คะ|ครับ|คับ|จ้า|นะ|บาท|ประมาณ|สัก|ให้|เอา|ขอ|ตัว(?=$)|ละ|จานละ|ชิ้นละ|กล่องละ)/u', ' ', $text) ?? '');
        $number = preg_match('/^'.self::NUM.'\s*(%|เปอร์เซ็?นต์?)?$/u', $bare, $m) ? (float) $m[1] : null;
        $percent = ! empty($m[2]);

        return match (true) {
            $asking === 'cost' && $number !== null && ! $percent => ['cost' => $number],
            $asking === 'price' && $number !== null && ! $percent => ['price' => $number],
            $asking === 'profit' && $number !== null => ['profit' => $number, 'profit_unit' => $percent ? 'percent' : 'baht'],
            $asking === 'pv' && $number !== null && ! $percent => ['pv' => $number],
            $asking === 'pv' && preg_match('/^(?:ไม่|0|ศูนย์|งด|ยัง)/u', $text) === 1 => ['pv' => 0.0],
            $asking === 'quantity' && $number !== null && ! $percent && floor($number) === $number => ['quantity' => (int) $number, 'made_to_order' => false],
            $asking === 'quantity' && preg_match('/ตามสั่ง|ไม่นับ|เรื่อย/u', $text) === 1 => ['made_to_order' => true],
            $asking === 'category' && $number === null && mb_strlen($bare) >= 2 && mb_strlen($bare) <= 60
                && preg_match(self::NOT_NAME, $bare) !== 1 => ['category_hint' => $this->trimName($bare)],
            default => null,
        };
    }

    private function normalize(string $message): string
    {
        $text = strtr($message, ['๐' => '0', '๑' => '1', '๒' => '2', '๓' => '3', '๔' => '4', '๕' => '5', '๖' => '6', '๗' => '7', '๘' => '8', '๙' => '9', '＋' => '+', '％' => '%', 'ํา' => 'ำ', '|' => ' ']);
        $text = preg_replace('/(?<=\d),(?=\d{3}(?!\d))/u', '', $text) ?? $text;
        $text = preg_replace('/฿\s*(\d+(?:\.\d+)?)/u', '$1 บาท', $text) ?? $text;
        $text = preg_replace('/(?<=\d)\s*(?:฿|\.-)/u', ' บาท', $text) ?? $text;
        $text = preg_replace('/[^\S\n]+/u', ' ', $text) ?? $text;

        return trim($this->numberWords($text));
    }

    /** "สามสิบห้า" → 35 — แปลงเฉพาะที่มีหลักสิบขึ้นไปหรือมีคำว่าบาทต่อท้าย ("หมูสามชั้น" ต้องไม่ถูกแตะ) */
    private function numberWords(string $text): string
    {
        $words = implode('|', array_keys(self::DIGIT_WORDS + self::SCALE_WORDS));

        return preg_replace_callback('/(?:'.$words.')+(?=(\s*(?:บาท|เปอร์เซ็?นต์?|%))?)/u', function (array $m) use ($words) {
            preg_match_all('/'.$words.'/u', $m[0], $parts);
            $scaled = array_intersect($parts[0], array_keys(self::SCALE_WORDS)) !== [];
            if (empty($m[1]) && (! $scaled || count($parts[0]) < 2)) {
                return $m[0];
            }

            $total = 0;
            $digit = null;
            foreach ($parts[0] as $word) {
                if (isset(self::SCALE_WORDS[$word])) {
                    $total += ($digit ?? 1) * self::SCALE_WORDS[$word];
                    $digit = null;
                } else {
                    $digit = self::DIGIT_WORDS[$word];
                }
            }

            return ' '.($total + ($digit ?? 0));
        }, $text) ?? $text;
    }

    /** "ใส่ไข่ +10" / "ชีสบวก 15" */
    private function plusAddons(string $text, ?array &$addons): string
    {
        $addons = [];

        return $this->take('/([^\d+|,\n;]{1,60}?)\s*(?:\+|บวก(?:เพิ่ม)?)\s*'.self::NUM.self::BAHT.'/u', $text, function (array $m) use (&$addons) {
            $chunk = trim($m[1]);
            $kept = '';
            // ก้อนแรกอาจมีชื่อสินค้านำหน้า ("กะเพราหมูสับ ใส่ไข่ +10") → เริ่มที่คำขึ้นต้นตัวเลือกตัวสุดท้าย
            if (preg_match('/^(.*(?:^|\s))('.self::ADDON_START.'.*)$/iu', $chunk, $parts)) {
                [$kept, $chunk] = [$parts[1], $parts[2]];
            } elseif ($addons === [] && preg_match('/^(.*\s)(\S+)$/u', $chunk, $parts)) {
                [$kept, $chunk] = [$parts[1], $parts[2]];
            }

            $this->addAddon($addons, $chunk, (float) $m[2]);

            return $kept.' | ';
        });
    }

    /** "ใส่ไข่ 10 บาท" / "ธรรมดา 50 พิเศษ 60" */
    private function spokenAddons(string $text, array &$addons): string
    {
        return $this->take('/(?<=^|[\s|,\n])('.self::ADDON_START.'[^\d|,\n]{0,40}?)\s*(?:ละ|คิด(?:เพิ่ม)?|เพิ่ม|อีก|ราคา)?\s*'.self::NUM.'(?!\s*(?:'.self::UNITS.'|กรัม|มล|ml|cm|ซม|%))'.self::BAHT.'/iu', $text, function (array $m) use (&$addons) {
            $name = trim($m[1]);
            $isSize = preg_match(self::SIZE, $name) === 1;
            $this->addAddon($addons, $name, (float) $m[2], $isSize);

            return ' | ';
        });
    }

    private function addAddon(array &$addons, string $name, float $price, bool $maybeAbsolute = false): void
    {
        $isSize = preg_match(self::SIZE, trim($name)) === 1;
        $clean = $isSize ? trim($name) : trim(preg_replace('/^(?:(?:ตัวเลือก(?:เสริม)?|และ|แล้วก็|กับ|มี|:)\s*)*(?:(?:เพิ่ม\s*)?ท็?[อ๊]?อ?ปปิ้ง|ใส่|เพิ่ม)?\s*[:=]?\s*/u', '', trim($name)) ?? '');
        $clean = mb_substr(trim($clean, " \t.-:,/"), 0, 40);
        if ($clean === '' || preg_match(self::NOT_ADDON, $clean) === 1 || preg_match('/^(?:ไซซ์|ไซส์|ขนาด|size)$/iu', $clean) === 1) {
            return;
        }

        foreach ($addons as $i => $addon) {
            if (mb_strtolower($addon['name']) === mb_strtolower($clean)) {
                $addons[$i]['price'] = $price;

                return;
            }
        }

        $addons[] = ['name' => $clean, 'price' => round($price, 2), 'kind' => $isSize ? 'size' : 'topping'] + ($maybeAbsolute ? ['absolute' => true] : []);
    }

    /** ขนาดที่บอกเป็นราคาเต็ม ("ธรรมดา 50 พิเศษ 60") → ราคาขาย 50 และพิเศษ +10 */
    private function resolveSizes(array &$addons, array &$out): void
    {
        $absolute = array_filter($addons, fn ($a) => ! empty($a['absolute']));
        $base = null;
        foreach ($absolute as $a) {
            if (preg_match('/^(?:ธรรมดา|ปกติ)$/u', $a['name'])) {
                $base = $a['price'];
            }
        }
        $base ??= isset($out['price']) && $absolute !== [] && min(array_column($absolute, 'price')) > $out['price'] ? $out['price'] : null;

        foreach ($addons as $i => $a) {
            unset($addons[$i]['absolute']);
            if (! empty($a['absolute']) && $base !== null) {
                $addons[$i]['price'] = round(max(0, $a['price'] - $base), 2);
            }
        }
        if ($base !== null) {
            $out['price'] ??= $base;
        }
        // ขนาดธรรมดาใส่ให้เองเสมอตอนสร้างกลุ่ม ไม่ต้องเก็บเป็นตัวเลือก
        $addons = array_values(array_filter($addons, fn ($a) => ! ($a['kind'] === 'size' && $a['price'] == 0 && preg_match('/^(?:ธรรมดา|ปกติ)$/u', $a['name']))));
    }

    private function money(string $text, array &$out, ?string $asking): string
    {
        $text = $this->take('/(?:'.self::PV.'\s*(?:ไม่(?:ให้|มี|ใส่|เอา|ต้อง|แจก|ตั้ง))|ไม่(?:ให้|มี|ใส่|เอา|แจก|ตั้ง|ต้อง(?:ให้|ใส่|มี|ตั้ง)?)\s*'.self::PV.')/iu', $text, function () use (&$out) {
            $out['pv'] = 0.0;
        });
        $text = $this->take('/(?:'.self::PV.self::LINK.self::NUM.'(?!\s*%)|'.self::NUM.'\s*'.self::PV.'(?!'.self::LINK.'\d))/iu', $text, function (array $m) use (&$out) {
            $out['pv'] = (float) (($m[1] ?? '') !== '' ? $m[1] : $m[2]);
        });
        $text = $this->take('/(?:ต้นทุน|(?<!ลง)ทุน|ซื้อมา|รับมา)'.self::LINK.self::NUM.'(?!\s*(?:%|(?:'.self::UNITS.')(?!\s*ละ)))'.self::BAHT.'/u', $text, function (array $m) use (&$out) {
            $out['cost'] = (float) $m[1];
        });
        $text = $this->take('/กำไร'.self::LINK.'(?:หนึ่ง)?เท่าตัว/u', $text, function () use (&$out) {
            $out['profit'] = 100.0;
            $out['profit_unit'] = 'percent';
        });

        $text = $this->take('/กำไร(?:\s|สัก|ประมาณ|ขอ|เอา)*ร้อยละ\s*'.self::NUM.'/u', $text, function (array $m) use (&$out) {
            $out['profit'] = (float) $m[1];
            $out['profit_unit'] = 'percent';
        });

        return $this->take('/กำไร'.self::LINK.self::NUM.'\s*(%|เปอร์เซ็?นต์?|บาท)?/u', $text, function (array $m) use (&$out) {
            $out['profit'] = (float) $m[1];
            $out['profit_unit'] = ! in_array($m[2] ?? '', ['', 'บาท'], true) ? 'percent' : 'baht';
        });
    }

    private function stock(string $text, array &$out, ?string $asking): string
    {
        $text = $this->take('/(?:ทำตามสั่ง|ไม่จำกัด(?:จำนวน)?|ไม่(?:ต้อง)?นับ(?:สต็?[อ๊]?อก|จำนวน)?|ทำสดตามสั่ง|สั่งแล้ว(?:ค่อย)?ทำ|ทำเรื่อย\s*ๆ)/u', $text, function () use (&$out) {
            $out['made_to_order'] = true;
        });

        $quantity = function (array $m) use (&$out) {
            $out['quantity'] = (int) $m[1];
            $out['made_to_order'] = false;
            if (! empty($m[2])) {
                $out['unit'] ??= $this->unit($m[2]);
            }
        };
        // "ชุดละ 3 ชิ้น" = ขนาดบรรจุ ไม่ใช่จำนวนที่มีขาย
        $text = $this->take('/('.self::UNITS.')\s*ละ\s*\d+\s*(?:'.self::UNITS.')(?!\s*ละ)/u', $text, function (array $m) use (&$out) {
            $out['unit'] = $this->unit($m[1]);
        });
        $notCount = '(?!\.\d|\s*(?:สี|ไซซ์|ไซส์|ขนาด|แบบ|รส|บาท|%|กรัม|มล|ml|วัน|ชั่วโมง|นาที|เดือน|ปี))';
        $text = $this->take('/(?:มี(?:อยู่|ขาย|ของ)?|จำนวน|สต็?[อ๊]?อก|เหลือ|ทำได้|ทำวันละ|วันละ)\s*(?:อยู่|ที่|ประมาณ|สัก|แค่|:|=|\s)*(\d{1,7})(?!\d)'.$notCount.'\s*('.self::UNITS.')?(?!\s*ละ)/u', $text, $quantity);
        if (! isset($out['quantity'])) {
            $text = $this->take('/(?<=^|[\s|,\n])(\d{1,7})(?!\d)\s*('.self::UNITS.')(?!\s*ละ)(?=$|[\s|,\n])/u', $text, $quantity, 1);
        }

        // "จานละ 50" บอกหน่วยขายด้วย (ตัวเลขปล่อยให้ price() อ่านต่อ)
        if (! isset($out['unit']) && preg_match('/('.self::UNITS.')\s*ละ/u', $text, $m)) {
            $out['unit'] = $this->unit($m[1]);
        }

        return $text;
    }

    private function price(string $text, array &$out, ?string $asking): string
    {
        $notMore = '(?!\d|\.\d|\s*(?:%|(?:'.self::UNITS.')(?!\s*ละ)|กรัม))';
        $set = function (array $m) use (&$out) {
            $out['price'] = (float) $m[1];
        };
        $text = $this->take('/(?:ราคาขาย|ขายราคา|ตั้งราคา|ราคา|ขาย)'.self::LINK.self::NUM.$notMore.self::BAHT.'/u', $text, $set);

        $loose = function (array $m) use (&$out, $asking) {
            // ตอบคำถามต้นทุนด้วย "จานละ 35" = ต้นทุน ไม่ใช่ราคาขาย
            $out[$asking === 'cost' && ! isset($out['cost']) ? 'cost' : 'price'] = (float) $m[1];
        };
        if (! isset($out['price'])) {
            $text = $this->take('/(?:(?:'.self::UNITS.')\s*ละ)'.self::LINK.self::NUM.$notMore.self::BAHT.'/u', $text, $loose, 1);
        }
        if (! isset($out['price']) && ! ($asking === 'cost' && isset($out['cost']))) {
            $text = $this->take('/(?<![\d.])'.self::NUM.'\s*บาท/u', $text, $loose, 1);
        }

        return $text;
    }

    private function unit(string $unit): string
    {
        return match ($unit) {
            'กิโลกรัม', 'กิโล', 'โล', 'กก' => 'กก.',
            'แพค', 'แพ็ก' => 'แพ็ค',
            'เซต', 'เซ็ต' => 'ชุด',
            'รายการ' => 'ชิ้น',
            default => $unit,
        };
    }

    private function guessName(string $text): ?string
    {
        foreach (preg_split('/[|,\n]+/u', $text) ?: [] as $part) {
            $name = $this->trimName($part);
            // ตรวจก่อนตัดคำขึ้นต้นด้วย ("ขอบคุณค่ะ" ไม่ใช่ชื่อสินค้า)
            if ($this->isName($name) && preg_match(self::NOT_NAME, trim($part)) !== 1) {
                return $name;
            }
        }

        return null;
    }

    private function isName(string $name): bool
    {
        return mb_strlen($name) >= 2 && mb_strlen($name) <= 120
            && preg_match('/\p{L}.*\p{L}/u', $name) === 1
            && preg_match(self::NOT_NAME, $name) !== 1;
    }

    private function trimName(string $text): string
    {
        $text = trim($text);
        do {
            $before = $text;
            $text = trim(preg_replace([self::START_FILLER, self::END_FILLER], '', $text) ?? $text);
        } while ($text !== $before && $text !== '');

        return $text;
    }

    /** ตัดส่วนที่อ่านได้ออกจากข้อความ ทิ้งตัวคั่นไว้แทน (คืน string จาก callback = ใช้แทนตัวคั่น) */
    private function take(string $pattern, string $text, callable $use, int $limit = -1): string
    {
        return preg_replace_callback($pattern, function (array $m) use ($use) {
            $keep = $use($m);

            return is_string($keep) ? $keep : ' | ';
        }, $text, $limit) ?? $text;
    }
}
