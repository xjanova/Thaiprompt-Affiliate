<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ต้นทุนเที่ยววิ่งที่คำนวณจาก GPS จริง (1 แถวต่องาน)
 *
 * ❗ แสดงผลอย่างเดียว (เจ้าของตัดสิน 2026-12-28 "คำนวณและโชว์ให้เห็นก่อน ยังไม่จ่ายจริง") — ห้ามใช้จ่ายเงินจากตารางนี้
 */
class RiderTripCost extends Model
{
    public const QUALITY_GOOD = 'good';

    public const QUALITY_PARTIAL = 'partial';

    public const QUALITY_NONE = 'none';

    protected $table = 'rider_trip_costs';

    protected $guarded = ['id'];

    protected $casts = [
        'vehicle' => 'array',
        'rates' => 'array',
        'on_route' => 'boolean',
        'points_count' => 'integer',
        'off_route_m' => 'integer',
        'version' => 'integer',
        'approach_km' => 'float',
        'gps_km' => 'float',
        'planned_km' => 'float',
        'duration_minutes' => 'float',
        'traffic_minutes' => 'float',
        'fuel_cost' => 'float',
        'distance_extra' => 'float',
        'fuel_extra' => 'float',
        'traffic_extra' => 'float',
        'extra_total' => 'float',
        'quoted_earnings' => 'float',
        'suggested_earnings' => 'float',
    ];

    public function job(): BelongsTo
    {
        return $this->belongsTo(RiderJob::class, 'job_id');
    }

    public function rider(): BelongsTo
    {
        return $this->belongsTo(Rider::class);
    }

    /** เหตุผลสั้น ๆ ที่อธิบายผลคำนวณ */
    public function verdictText(): string
    {
        return match (true) {
            $this->quality === self::QUALITY_NONE => 'ไม่มีข้อมูล GPS ของเที่ยวนี้ จึงใช้ค่าวิ่งตามที่แจ้งไว้',
            $this->quality === self::QUALITY_PARTIAL => 'สัญญาณ GPS ขาดช่วง จึงไม่คิดส่วนเพิ่ม ใช้ค่าวิ่งตามที่แจ้งไว้',
            $this->on_route === null => 'ตรวจเส้นทางไม่ได้ จึงไม่คิดส่วนเพิ่ม ใช้ค่าวิ่งตามที่แจ้งไว้',
            ! $this->on_route => 'วิ่งออกนอกเส้นทางที่คำนวณไว้ จึงไม่คิดส่วนเพิ่ม ค่าวิ่งเดิมได้ครบ',
            $this->extra_total > 0 => 'วิ่งตามเส้นทาง ส่วนเพิ่มคิดจากระยะจริง เชื้อเพลิง และเวลารถติด',
            default => 'วิ่งตามเส้นทาง ไม่มีส่วนเพิ่ม',
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        return [
            // false เสมอจนกว่าเจ้าของจะเปิดจ่ายจริง
            'paid' => false,
            'notice' => 'ตัวเลขทดลอง ยังไม่รวมในรายได้',
            'quality' => $this->quality,
            'on_route' => $this->on_route,
            'verdict_text' => $this->verdictText(),
            'gps_km' => $this->gps_km,
            'planned_km' => $this->planned_km,
            'approach_km' => $this->approach_km,
            'duration_minutes' => $this->duration_minutes,
            'traffic_minutes' => $this->traffic_minutes,
            'fuel_cost' => $this->fuel_cost,
            'distance_extra' => $this->distance_extra,
            'fuel_extra' => $this->fuel_extra,
            'traffic_extra' => $this->traffic_extra,
            'extra_total' => $this->extra_total,
            'quoted_earnings' => $this->quoted_earnings,
            'suggested_earnings' => $this->suggested_earnings,
            'vehicle_text' => $this->vehicle['text'] ?? null,
        ];
    }
}
