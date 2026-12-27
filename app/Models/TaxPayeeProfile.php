<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ข้อมูลผู้รับเงินสำหรับหนังสือรับรอง 50 ทวิ (กรอกครั้งเดียวต่อประเภท)
 *
 * @property int $user_id
 * @property string $kind individual = บุคคลธรรมดา · company = นิติบุคคล (ร้าน e-commerce ที่เปิดในนามบริษัท)
 * @property string $name
 * @property string $tax_id เข้ารหัสในฐานข้อมูล
 * @property string $address
 */
class TaxPayeeProfile extends Model
{
    public const INDIVIDUAL = 'individual';

    public const COMPANY = 'company';

    public const KIND_LABELS = [self::INDIVIDUAL => 'บุคคลธรรมดา', self::COMPANY => 'นิติบุคคล'];

    protected $fillable = ['user_id', 'kind', 'name', 'tax_id', 'address'];

    protected $hidden = ['tax_id'];

    protected $casts = ['tax_id' => 'encrypted'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
