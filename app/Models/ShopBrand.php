<?php

namespace App\Models;

use App\Support\ErrandItemRules;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * แบรนด์ร้านดังที่แสดงตำแหน่งสาขา (ไม่ใช่ร้านในระบบ และไม่ใช่พันธมิตร)
 *
 * @property int $id
 * @property string $slug
 * @property string $name ชื่อแบรนด์
 * @property string|null $category ประเภทร้าน
 * @property string $icon คลาสไอคอน Font Awesome
 * @property array<int, array{name: string, price: float|null}>|null $menu_items เมนูหลักให้กดเลือก (ราคา = ประมาณ, null = ไม่ระบุ)
 * @property string|null $official_url เว็บของแบรนด์ (ดูโปรและราคาวันนี้)
 * @property bool $is_active
 * @property int $sort_order
 */
class ShopBrand extends Model
{
    protected $fillable = ['slug', 'name', 'category', 'icon', 'menu_items', 'official_url', 'is_active', 'sort_order'];

    protected $casts = ['menu_items' => 'array', 'is_active' => 'boolean', 'sort_order' => 'integer'];

    /**
     * สาขาทั้งหมดของแบรนด์
     */
    public function branches(): HasMany
    {
        return $this->hasMany(ShopBrandBranch::class);
    }

    /**
     * เมนูหลักเป็นข้อความให้แอดมินแก้ (บรรทัดละเมนู "ชื่อ | ราคา")
     */
    public function menuText(): string
    {
        return implode("\n", array_map(
            fn (array $item) => $item['name'].($item['price'] ? ' | '.rtrim(rtrim(number_format((float) $item['price'], 2, '.', ''), '0'), '.') : ''),
            $this->menu_items ?? [],
        ));
    }

    /**
     * อ่านข้อความเมนูจากฟอร์มแอดมิน
     *
     * @return array<int, array{name: string, price: float|null}>
     *
     * @throws \InvalidArgumentException บรรทัดที่ผิด พร้อมข้อความให้แอดมินแก้
     */
    public static function parseMenu(string $text): array
    {
        $items = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            [$name, $price] = array_map('trim', array_pad(explode('|', $line, 2), 2, ''));
            $price = str_replace([',', '฿', 'บาท', ' '], '', $price);
            $at = 'บรรทัดที่ '.($i + 1).': ';

            if ($name === '' || mb_strlen($name) > 120) {
                throw new \InvalidArgumentException($at.'ชื่อเมนูต้องไม่ว่างและไม่เกิน 120 ตัวอักษร');
            }
            if ($price !== '' && (! preg_match('/^\d+(\.\d{1,2})?$/', $price) || $price <= 0 || $price > 10000)) {
                throw new \InvalidArgumentException($at.'ราคาต้องเป็นตัวเลข 1 ถึง 10,000');
            }
            if ($kind = ErrandItemRules::prohibitedKind($name)) {
                throw new \InvalidArgumentException($at."ไม่รับฝากซื้อ{$kind}");
            }
            $items[$name] = ['name' => $name, 'price' => $price === '' ? null : (float) $price];
        }
        if (count($items) > 40) {
            throw new \InvalidArgumentException('ใส่ได้ไม่เกิน 40 เมนู');
        }

        return array_values($items);
    }
}
