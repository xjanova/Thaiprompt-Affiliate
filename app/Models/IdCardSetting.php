<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * แบบบัตรที่แอดมินปรับ แยกตามประเภทบัตรและระดับ
 *
 * ใช้เฉพาะ card_type + rank_level + design (ดู App\Services\IdCardService)
 * คอลัมน์ background_* / *_position / effects เป็นของระบบบัตรเดิม (2025-11) เก็บไว้เฉย ๆ ไม่ได้ใช้วาดบัตรแล้ว
 *
 * @property string $card_type member|rider
 * @property array<string, mixed>|null $design ค่าที่แอดมินปรับ (ว่าง = แบบเริ่มต้นใน config/id_cards.php)
 * @property int $id
 * @property int|null $rank_level ระดับ Rank (1-8, null = ใช้กับทุกระดับ)
 * @property string $name ชื่อการตั้งค่า
 * @property string|null $name_th ชื่อภาษาไทย
 * @property string $background_type ประเภทพื้นหลัง: gradient, image, color
 * @property string|null $background_color สีพื้นหลัง
 * @property array|null $background_gradient ข้อมูล Gradient
 * @property string|null $background_image URL รูปภาพพื้นหลัง
 * @property string|null $overlay_color สี Overlay
 * @property int $overlay_opacity ความโปร่งใส Overlay
 * @property array|null $logo_position ตำแหน่ง Logo
 * @property array|null $profile_position ตำแหน่งรูปโปรไฟล์
 * @property array|null $name_position ตำแหน่งชื่อ
 * @property array|null $rank_badge_position ตำแหน่ง Rank Badge
 * @property array|null $member_number_position ตำแหน่งเลขสมาชิก
 * @property array|null $qr_position ตำแหน่ง QR Code
 * @property array|null $member_since_position ตำแหน่งวันที่สมัคร
 * @property array|null $stars_position ตำแหน่งดาว
 * @property array|null $border_style สไตล์ขอบ
 * @property array|null $shadow_style สไตล์เงา
 * @property array|null $effects เอฟเฟกต์พิเศษ
 * @property string|null $custom_css CSS เพิ่มเติม
 * @property bool $is_active สถานะใช้งาน
 * @property bool $is_default เป็นค่าเริ่มต้น
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class IdCardSetting extends Model
{
    /**
     * ชื่อตาราง
     *
     * @var string
     */
    protected $table = 'id_card_settings';

    /**
     * คอลัมน์ที่สามารถกรอกได้
     *
     * @var array<string>
     */
    protected $fillable = [
        'card_type',
        'design',
        'rank_level',
        'name',
        'name_th',
        'background_type',
        'background_color',
        'background_gradient',
        'background_image',
        'overlay_color',
        'overlay_opacity',
        'logo_position',
        'profile_position',
        'name_position',
        'rank_badge_position',
        'member_number_position',
        'qr_position',
        'member_since_position',
        'stars_position',
        'border_style',
        'shadow_style',
        'effects',
        'custom_css',
        'is_active',
        'is_default',
    ];

    /**
     * การ cast คอลัมน์
     *
     * @var array<string, string>
     */
    protected $casts = [
        'design' => 'array',
        'rank_level' => 'integer',
        'overlay_opacity' => 'integer',
        'background_gradient' => 'array',
        'logo_position' => 'array',
        'profile_position' => 'array',
        'name_position' => 'array',
        'rank_badge_position' => 'array',
        'member_number_position' => 'array',
        'qr_position' => 'array',
        'member_since_position' => 'array',
        'stars_position' => 'array',
        'border_style' => 'array',
        'shadow_style' => 'array',
        'effects' => 'array',
        'is_active' => 'boolean',
        'is_default' => 'boolean',
    ];

    /**
     * ค่าเริ่มต้น
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'card_type' => 'member',
        'background_type' => 'gradient',
        'overlay_opacity' => 0,
        'is_active' => true,
        'is_default' => false,
    ];
}
