<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * ประเภทงานที่ผู้ให้บริการรับ + ความถนัดในงานนั้น (ดู App\Services\ServiceTrades\ProviderSkills)
 *
 * @property array|null $skills {topics: [], match: {คำถาม: []}} · null = รับทุกแบบ
 * @property array|null $scope {does: ทำอะไรได้, not: ไม่รับอะไร} ที่เขียนเอง · ลูกค้าเห็นก่อนเรียก
 * @property int|null $experience_years
 */
class ServiceProviderCategory extends Pivot
{
    protected $table = 'service_provider_categories';

    public $incrementing = true;

    protected $casts = [
        'skills' => 'array',
        'scope' => 'array',
        'experience_years' => 'integer',
    ];
}
