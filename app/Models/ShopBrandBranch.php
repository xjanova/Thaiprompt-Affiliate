<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * สาขาของแบรนด์ — พิกัดจาก OpenStreetMap (ต้องแสดงเครดิต)
 *
 * @property int $id
 * @property int $shop_brand_id
 * @property string $source ที่มาของข้อมูล (osm)
 * @property string $source_ref รหัสในแหล่งที่มา
 * @property string|null $label ชื่อสาขา
 * @property string|null $landmark ห้าง/ปั๊มที่สาขาอยู่ติดกัน
 * @property string|null $district อำเภอ/เขต
 * @property string|null $province จังหวัด
 * @property float $latitude
 * @property float $longitude
 * @property string|null $hours_text เวลาเปิดที่ระบุในแหล่งข้อมูล
 * @property bool $is_active
 */
class ShopBrandBranch extends Model
{
    protected $fillable = [
        'shop_brand_id', 'source', 'source_ref', 'label', 'landmark', 'district', 'province',
        'latitude', 'longitude', 'hours_text', 'is_active',
    ];

    protected $casts = ['latitude' => 'float', 'longitude' => 'float', 'is_active' => 'boolean'];

    /**
     * แบรนด์เจ้าของสาขา
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(ShopBrand::class, 'shop_brand_id');
    }
}
