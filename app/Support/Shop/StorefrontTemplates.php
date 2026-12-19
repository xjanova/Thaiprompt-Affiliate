<?php

namespace App\Support\Shop;

/**
 * เทมเพลตหน้าร้าน V5 (3 แบบให้เจ้าของร้านเลือก) + รายการ "ส่วน" ของหน้าร้าน
 *
 * ใช้ร่วมกันทุกที่ — หน้าร้านเว็บ (/store/{slug}), หน้าตัวอย่าง/Store Builder ของผู้ขาย,
 * API หน้าร้านของแอป (/mobile/stores/{id}) และ API ปรับแต่งหน้าร้านของผู้ขายในแอป
 *
 * เก็บเทมเพลตไว้ในคอลัมน์เดิม store_layout_settings.layout_style
 * ร้านที่ยังใช้ค่าเทมเพลตรุ่นเก่า (modern, classic, ...) จะแสดงเป็นเทมเพลตใหม่ที่ใกล้เคียงที่สุดผ่าน resolve()
 *
 * ภาพตัวอย่างเทมเพลต: public/images/store-templates/{key}.webp (ตัดจากแบบที่เจ้าของอนุมัติ docs/design/store-v5)
 */
final class StorefrontTemplates
{
    /** เทมเพลตเริ่มต้นของร้านที่ยังไม่เคยเลือก */
    public const DEFAULT = 'fresh_cream';

    private function __construct() {}

    /**
     * นิยามเทมเพลตทั้ง 3 แบบ
     *
     * colors   = ค่าที่เขียนลงสีร้านตอนกด "ใช้เทมเพลตนี้"
     * palette  = ชุดสีพื้นของเทมเพลต (แอปใช้วาดหน้าร้าน · เว็บใช้ผ่าน CSS ใน vendor-store.partials.template-styles)
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            'royal_night' => [
                'key' => 'royal_night',
                'name' => 'Royal Night',
                'name_th' => 'รอยัลไนท์',
                'tagline' => 'หรูหรา พรีเมียม',
                'description' => 'พื้นกรมท่าเข้มตัดทอง กระจกฝ้า เหมาะกับสินค้าพรีเมียม ของขวัญ และสินค้าที่อยากให้ดูมีระดับ',
                'icon' => 'fa-crown',
                'dark' => true,
                'colors' => ['primary_color' => '#d4a84b', 'secondary_color' => '#f3d58a', 'accent_color' => '#b8862f'],
                'palette' => [
                    'background' => '#0b1020',
                    'surface' => '#111a30',
                    'card' => '#141f3a',
                    'border' => 'rgba(212,168,75,0.28)',
                    'text' => '#f3ebd8',
                    'text_muted' => '#a9b0c4',
                    'accent' => '#d4a84b',
                    'accent_light' => '#f3d58a',
                    'on_accent' => '#1d1405',
                    'success' => '#3ddc84',
                    'sale' => '#ff7a6b',
                ],
                'header_style' => 'image',
                'categories_style' => 'grid',
                'products_per_row' => 5,
            ],
            'fresh_cream' => [
                'key' => 'fresh_cream',
                'name' => 'Fresh Cream',
                'name_th' => 'เฟรชครีม',
                'tagline' => 'อบอุ่น เป็นกันเอง',
                'description' => 'พื้นครีมอุ่น ตัดทองและเขียวใบไม้ มุมโค้งมน เหมาะกับร้านอาหาร ของสด ของฝาก และสินค้าใช้ทุกวัน',
                'icon' => 'fa-leaf',
                'dark' => false,
                'colors' => ['primary_color' => '#2f8a4c', 'secondary_color' => '#e2a93b', 'accent_color' => '#d94c3d'],
                'palette' => [
                    'background' => '#fbf6ec',
                    'surface' => '#f4ecdc',
                    'card' => '#ffffff',
                    'border' => 'rgba(84,76,64,0.10)',
                    'text' => '#3d3528',
                    'text_muted' => '#857a66',
                    'accent' => '#2f8a4c',
                    'accent_light' => '#e2a93b',
                    'on_accent' => '#ffffff',
                    'success' => '#2f8a4c',
                    'sale' => '#d94c3d',
                ],
                'header_style' => 'image',
                'categories_style' => 'grid',
                'products_per_row' => 5,
            ],
            'gallery_minimal' => [
                'key' => 'gallery_minimal',
                'name' => 'Gallery Minimal',
                'name_th' => 'แกลเลอรีมินิมอล',
                'tagline' => 'มินิมอลแบบนิตยสาร',
                'description' => 'พื้นขาวสะอาด ตัวอักษรใหญ่ เว้นที่ว่างเยอะ ภาพสินค้าเด่น เหมาะกับแฟชั่น งานคราฟต์ และของแต่งบ้าน',
                'icon' => 'fa-shapes',
                'dark' => false,
                'colors' => ['primary_color' => '#1f2328', 'secondary_color' => '#c9a14a', 'accent_color' => '#c9a14a'],
                'palette' => [
                    'background' => '#ffffff',
                    'surface' => '#f6f5f2',
                    'card' => '#ffffff',
                    'border' => 'rgba(31,35,40,0.10)',
                    'text' => '#1f2328',
                    'text_muted' => '#6b6f76',
                    'accent' => '#1f2328',
                    'accent_light' => '#c9a14a',
                    'on_accent' => '#ffffff',
                    'success' => '#23996a',
                    'sale' => '#c0392b',
                ],
                'header_style' => 'transparent',
                'categories_style' => 'list',
                'products_per_row' => 4,
            ],
        ];
    }

    /**
     * รายชื่อคีย์เทมเพลตที่เลือกได้
     *
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    /**
     * แปลงค่า layout_style ที่บันทึกไว้ → คีย์เทมเพลตใหม่ (ค่ารุ่นเก่า/ค่าแปลก = เทมเพลตที่ใกล้เคียง)
     *
     * @param  string|null  $style  ค่าใน store_layout_settings.layout_style
     */
    public static function resolve(?string $style): string
    {
        $style = (string) $style;
        if (isset(self::all()[$style])) {
            return $style;
        }

        return match ($style) {
            'bold', 'aliexpress' => 'royal_night',
            'minimal', 'classic' => 'gallery_minimal',
            default => self::DEFAULT,
        };
    }

    /**
     * นิยามเทมเพลตตามค่าที่บันทึกไว้
     *
     * @return array<string, mixed>
     */
    public static function get(?string $style): array
    {
        return self::all()[self::resolve($style)];
    }

    /**
     * URL ภาพตัวอย่างเทมเพลต
     */
    public static function previewUrl(string $key): string
    {
        return asset('images/store-templates/'.self::resolve($key).'.webp');
    }

    /**
     * ส่วนของหน้าร้านทั้งหมด (เรียงตามค่าเริ่มต้น) — label/icon ใช้ในหน้า Store Builder ทั้งเว็บและแอป
     *
     * app = แอปมือถือวาดส่วนนี้ได้ (footer ไม่วาดในแอป — แอปมีแถบล่างของตัวเอง)
     *
     * @return array<string, array{label: string, icon: string, hint: string, app: bool}>
     */
    public static function sections(): array
    {
        return [
            'header' => ['label' => 'ส่วนหัวร้าน', 'icon' => 'fa-store', 'hint' => 'โลโก้ ชื่อร้าน คะแนน ผู้ติดตาม', 'app' => true],
            'slider' => ['label' => 'แบนเนอร์สไลด์', 'icon' => 'fa-images', 'hint' => 'รูปโปรโมชันเลื่อนได้', 'app' => true],
            'coupons' => ['label' => 'คูปองร้าน', 'icon' => 'fa-ticket', 'hint' => 'คูปองสาธารณะที่ยังใช้ได้', 'app' => true],
            'categories' => ['label' => 'หมวดหมู่สินค้า', 'icon' => 'fa-table-cells-large', 'hint' => 'หมวดที่ร้านมีสินค้า', 'app' => true],
            'featured_products' => ['label' => 'สินค้าแนะนำ', 'icon' => 'fa-star', 'hint' => 'สินค้าเด่นของร้าน', 'app' => true],
            'promotion' => ['label' => 'แบนเนอร์โปรโมชัน', 'icon' => 'fa-bullhorn', 'hint' => 'ป้ายโปรใหญ่ 1 ภาพ', 'app' => true],
            'all_products' => ['label' => 'สินค้าทั้งหมด', 'icon' => 'fa-box-open', 'hint' => 'ค้นหา กรอง เรียงลำดับ', 'app' => true],
            'reviews' => ['label' => 'รีวิวร้าน', 'icon' => 'fa-comment-dots', 'hint' => 'คะแนนและรีวิวจากลูกค้า', 'app' => true],
            'footer' => ['label' => 'ติดต่อ & โซเชียล', 'icon' => 'fa-share-nodes', 'hint' => 'ข้อความท้ายร้าน ช่องทางติดต่อ', 'app' => false],
        ];
    }

    /**
     * ลำดับส่วนเริ่มต้น
     *
     * @return array<int, string>
     */
    public static function defaultOrder(): array
    {
        return array_keys(self::sections());
    }

    /**
     * การแสดงผลเริ่มต้นของแต่ละส่วน
     *
     * @return array<string, bool>
     */
    public static function defaultVisibility(): array
    {
        return array_map(fn () => true, self::sections());
    }

    /**
     * ล้างลำดับส่วนที่ส่งมา — เก็บเฉพาะคีย์ที่รู้จัก ไม่ซ้ำ และเติมส่วนที่ขาดต่อท้าย (ส่วนใหม่จะไม่หายจากร้านเก่า)
     *
     * @param  mixed  $order  ค่าจาก request หรือฐานข้อมูล
     * @return array<int, string>
     */
    public static function normalizeOrder(mixed $order): array
    {
        $known = self::defaultOrder();
        $clean = [];
        foreach (is_array($order) ? $order : [] as $key) {
            if (is_string($key) && in_array($key, $known, true) && ! in_array($key, $clean, true)) {
                $clean[] = $key;
            }
        }
        foreach ($known as $key) {
            if (! in_array($key, $clean, true)) {
                // ส่วนที่ไม่เคยอยู่ในลำดับเดิม → แทรกตามตำแหน่งเริ่มต้น (คูปองต่อจากสไลด์ รีวิวก่อนท้ายร้าน)
                $defaultIndex = array_search($key, $known, true);
                $before = array_slice($known, 0, $defaultIndex);
                $insertAt = 0;
                foreach ($clean as $i => $existing) {
                    if (in_array($existing, $before, true)) {
                        $insertAt = $i + 1;
                    }
                }
                array_splice($clean, $insertAt, 0, [$key]);
            }
        }

        return $clean;
    }

    /**
     * ล้างค่าการแสดงผล — เก็บเฉพาะคีย์ที่รู้จัก เป็น boolean · คีย์ที่ไม่มีค่า = แสดง
     *
     * @param  mixed  $visibility  ค่าจาก request หรือฐานข้อมูล
     * @return array<string, bool>
     */
    public static function normalizeVisibility(mixed $visibility): array
    {
        $visibility = is_array($visibility) ? $visibility : [];
        $clean = [];
        foreach (self::defaultOrder() as $key) {
            $value = $visibility[$key] ?? true;
            $clean[$key] = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;
        }

        return $clean;
    }
}
