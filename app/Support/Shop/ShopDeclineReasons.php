<?php

namespace App\Support\Shop;

use Illuminate\Validation\Rule;

/**
 * เหตุผลที่ร้านปฏิเสธ/ยกเลิก/ไม่รับออเดอร์ — รายการเดียวที่ทุกช่องทางใช้ร่วมกัน
 * (เว็บร้านค้า · เว็บตลาดไทยพร้อม · แอป · LINE · หน้าแอดมิน)
 *
 * แอปรุ่นเก่าส่งมาแค่ข้อความ (reason) ไม่มีรหัส → ข้อความที่ตรงกับตัวเลือกเดิมแปลงเป็นรหัสให้
 * ข้อความอื่นนับเป็น "เหตุผลอื่น"
 */
final class ShopDeclineReasons
{
    public const OTHER = 'other';

    /** "เหตุผลอื่น" ต้องพิมพ์อย่างน้อยกี่ตัวอักษร */
    public const MIN_TEXT = 5;

    public const MAX_TEXT = 500;

    /** ข้อความเตือนร้านในทุกฟอร์มปฏิเสธออเดอร์ที่ลูกค้าจ่ายเงินแล้ว */
    public const PAID_WARNING = 'ออเดอร์นี้ลูกค้าจ่ายเงินแล้ว แอดมินจะตรวจเหตุผล ถ้าเหตุผลไม่สมควร ดาวของร้านอาจลดลง';

    /**
     * label = ข้อความที่ร้าน/ลูกค้า/แอดมินเห็น · line = ป้ายปุ่มใน LINE (ไม่เกิน 20 ตัวอักษร)
     * aliases = ข้อความเดิมของเว็บและแอปรุ่นก่อนหน้า
     *
     * @var array<string, array{label: string, line: string, aliases: array<int, string>}>
     */
    private const CATALOGUE = [
        'out_of_stock' => [
            'label' => 'สินค้าหมด',
            'line' => 'สินค้าหมด',
            'aliases' => ['ของหมด', 'สินค้าหมดสต็อก', 'หมด'],
        ],
        'too_busy' => [
            'label' => 'ออเดอร์เยอะ ทำไม่ทัน',
            'line' => 'ออเดอร์เยอะ ทำไม่ทัน',
            'aliases' => ['ทำไม่ทัน', 'ออเดอร์เยอะ'],
        ],
        'closing_soon' => [
            'label' => 'ร้านปิดหรือใกล้ปิดแล้ว',
            'line' => 'ร้านปิด/ใกล้ปิดแล้ว',
            'aliases' => ['ร้านใกล้ปิดแล้ว', 'ร้านปิดแล้ว', 'ร้านปิด', 'ร้านปิดแล้ว / ไม่สะดวกทำ'],
        ],
        'cannot_deliver' => [
            'label' => 'ส่งไม่ได้ในพื้นที่นี้',
            'line' => 'ส่งไม่ถึงพื้นที่นี้',
            'aliases' => ['อยู่นอกพื้นที่ส่ง', 'อยู่ไกลเกินส่ง'],
        ],
        'wrong_price' => [
            'label' => 'ราคาหรือข้อมูลสินค้าผิด',
            'line' => 'ราคา/ข้อมูลผิด',
            'aliases' => ['ราคา/ข้อมูลสินค้าผิด', 'ราคาผิด'],
        ],
        'customer_asked' => [
            'label' => 'ลูกค้าขอยกเลิก',
            'line' => 'ลูกค้าขอยกเลิก',
            'aliases' => [],
        ],
        'customer_unreachable' => [
            'label' => 'ติดต่อลูกค้าไม่ได้',
            'line' => 'ติดต่อลูกค้าไม่ได้',
            'aliases' => [],
        ],
        'technical' => [
            'label' => 'ระบบหรืออุปกรณ์ขัดข้อง',
            'line' => 'ระบบขัดข้อง',
            'aliases' => ['ระบบขัดข้อง'],
        ],
        self::OTHER => [
            'label' => 'เหตุผลอื่น',
            'line' => 'พิมพ์เหตุผลเอง',
            'aliases' => ['อื่นๆ', 'อื่น ๆ'],
        ],
    ];

    /**
     * @return array<int, string>
     */
    public static function codes(): array
    {
        return array_keys(self::CATALOGUE);
    }

    /**
     * ตัวเลือกสำหรับหน้าจอ (needs_text = ต้องพิมพ์เหตุผลเพิ่ม)
     *
     * @return array<int, array{code: string, label: string, needs_text: bool}>
     */
    public static function options(): array
    {
        return array_map(fn (string $code) => [
            'code' => $code,
            'label' => self::CATALOGUE[$code]['label'],
            'needs_text' => $code === self::OTHER,
        ], self::codes());
    }

    public static function exists(?string $code): bool
    {
        return $code !== null && isset(self::CATALOGUE[$code]);
    }

    public static function label(?string $code): ?string
    {
        return self::exists($code) ? self::CATALOGUE[$code]['label'] : null;
    }

    /** ป้ายปุ่มใน LINE */
    public static function lineLabel(string $code): string
    {
        return self::CATALOGUE[$code]['line'] ?? '';
    }

    /**
     * ชื่อเรียกทั้งหมดของข้อ "เหตุผลอื่น" — เป็นแค่ป้าย ไม่ใช่เหตุผล
     *
     * @return array<int, string>
     */
    public static function otherLabels(): array
    {
        $row = self::CATALOGUE[self::OTHER];

        return [$row['label'], $row['line'], ...$row['aliases']];
    }

    /**
     * ข้อความตรงกับตัวเลือกไหน (ตรงทั้งข้อความเท่านั้น — "ของหมดเพราะ..." คือเหตุผลที่ร้านพิมพ์เอง)
     */
    public static function codeFor(string $text): string
    {
        $needle = self::clean($text);

        foreach (self::CATALOGUE as $code => $row) {
            // ป้าย "เหตุผลอื่น" เฉยๆ ไม่ใช่เหตุผล
            if ($code !== self::OTHER && in_array($needle, [$row['label'], $row['line'], ...$row['aliases']], true)) {
                return $code;
            }
        }

        return self::OTHER;
    }

    /**
     * ตรวจเหตุผลที่ร้านส่งมา
     *
     * code = รหัสที่บันทึก · text = ข้อความที่ร้านพิมพ์ (null = เลือกจากรายการเฉยๆ)
     * display = ข้อความเต็มที่ลูกค้าเห็น · error = ข้อความไทยเมื่อใช้ไม่ได้ (ช่องอื่นเป็นค่าว่าง)
     *
     * @return array{error: ?string, code: ?string, text: ?string, display: string}
     */
    public static function resolve(?string $code, ?string $text): array
    {
        $code = trim((string) $code) !== '' ? trim((string) $code) : null;
        $text = self::clean((string) $text);

        if ($code !== null && ! self::exists($code)) {
            return self::invalid('เหตุผลที่เลือกไม่ถูกต้อง กรุณาเลือกใหม่');
        }

        if ($code === null && $text === '') {
            return self::invalid('กรุณาระบุเหตุผลที่ยกเลิก');
        }

        // รุ่นเก่าส่งแต่ข้อความ → เก็บข้อความเดิมไว้ให้ลูกค้าเห็นตามที่ร้านส่ง
        $fromText = $code === null;
        $code ??= self::codeFor($text);
        $label = (string) self::label($code);

        if ($code === self::OTHER) {
            if (mb_strlen($text) < self::MIN_TEXT || in_array($text, self::otherLabels(), true)) {
                return self::invalid('กรุณาพิมพ์เหตุผลอย่างน้อย '.self::MIN_TEXT.' ตัวอักษร');
            }

            return ['error' => null, 'code' => $code, 'text' => $text, 'display' => $text];
        }

        if ($fromText) {
            return ['error' => null, 'code' => $code, 'text' => null, 'display' => $text];
        }

        $extra = $text !== '' && $text !== $label ? $text : null;

        return [
            'error' => null,
            'code' => $code,
            'text' => $extra,
            'display' => mb_substr($extra === null ? $label : $label.' - '.$extra, 0, self::MAX_TEXT),
        ];
    }

    /**
     * กติกาตรวจฟอร์มของช่องเหตุผล (เว็บ/แอป/API รุ่นเก่า) — ส่ง reason_code หรือ reason อย่างใดอย่างหนึ่งก็ได้
     *
     * @param  bool  $required  คำสั่งนี้ต้องมีเหตุผล (กดยกเลิก/ส่งคำชี้แจง)
     * @return array<string, array<int, string>>
     */
    public static function rules(bool $required = true): array
    {
        return [
            'reason_code' => ['nullable', 'string', 'in:'.implode(',', self::codes())],
            'reason' => [...($required ? ['required_without:reason_code', 'required_if:reason_code,'.self::OTHER] : []), 'nullable', 'string', 'max:'.self::MAX_TEXT,
                // เลือก "เหตุผลอื่น" แล้วพิมพ์สั้นไป → ฟ้องที่ช่องนี้ ฟอร์มบนเว็บจะได้เก็บค่าที่กรอกไว้
                Rule::when(fn ($input) => $input->reason_code === self::OTHER, ['min:'.self::MIN_TEXT])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'reason_code.*' => 'เหตุผลที่เลือกไม่ถูกต้อง กรุณาเลือกใหม่',
            'reason.required_without' => 'กรุณาระบุเหตุผลที่ยกเลิก',
            'reason.required_if' => 'กรุณาพิมพ์เหตุผลอย่างน้อย '.self::MIN_TEXT.' ตัวอักษร',
            'reason.min' => 'กรุณาพิมพ์เหตุผลอย่างน้อย '.self::MIN_TEXT.' ตัวอักษร',
            'reason.string' => 'เหตุผลต้องเป็นข้อความ',
            'reason.max' => 'เหตุผลยาวได้ไม่เกิน '.self::MAX_TEXT.' ตัวอักษร',
        ];
    }

    /**
     * ข้อความเหตุผลของแถวที่บันทึกไว้ (null = ร้านยังไม่ได้ให้เหตุผล)
     */
    public static function describe(?string $code, ?string $text): ?string
    {
        $label = self::label($code);

        if ($code === self::OTHER || $label === null) {
            return $text !== null && $text !== '' ? $text : null;
        }

        return $text !== null && $text !== '' && $text !== $label ? $label.' - '.$text : $label;
    }

    /** ตัดช่องว่างซ้ำ/อักขระมองไม่เห็นออก (กันส่งช่องว่างหรือตัวเว้นวรรคความกว้างศูนย์มาแทนเหตุผล) */
    private static function clean(string $text): string
    {
        $text = preg_replace('/[\x{200B}-\x{200F}\x{2060}\x{FEFF}]+/u', '', $text) ?? '';
        $text = trim(preg_replace('/[\s\p{Cc}]+/u', ' ', $text) ?? '');

        return mb_substr($text, 0, self::MAX_TEXT);
    }

    /**
     * @return array{error: string, code: null, text: null, display: string}
     */
    private static function invalid(string $message): array
    {
        return ['error' => $message, 'code' => null, 'text' => null, 'display' => ''];
    }
}
