<?php

namespace App\Models;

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
 * @property bool $is_active
 * @property int $sort_order
 */
class ShopBrand extends Model
{
    protected $fillable = ['slug', 'name', 'category', 'icon', 'is_active', 'sort_order'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    /**
     * สาขาทั้งหมดของแบรนด์
     */
    public function branches(): HasMany
    {
        return $this->hasMany(ShopBrandBranch::class);
    }
}
