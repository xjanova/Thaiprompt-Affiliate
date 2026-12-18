<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * หนังสือแต่งตั้งผู้จัดการเขต (2026-12-18)
 *
 * แถวหนึ่ง = หนังสือหนึ่งฉบับ + ใบประกาศหนึ่งใบ ข้อมูลทั้งหมดเป็นภาพถ่าย ณ วันออก
 *
 * @property int $id
 * @property int $user_id ผู้ได้รับแต่งตั้ง
 * @property string $appointment_no เลขที่หนังสือ เช่น ZM-2569/0001
 * @property string $verify_code รหัสตรวจสอบในลิงก์ใบประกาศออนไลน์
 * @property string $appointee_name ชื่อ-นามสกุลผู้ได้รับแต่งตั้ง
 * @property string $position_title ตำแหน่ง
 * @property array $territory เขตรับผิดชอบ [{pro_code, province, amphoes: [..]}]
 * @property int $amphoe_count จำนวนอำเภอ
 * @property array $responsibilities ขอบเขตความรับผิดชอบ
 * @property \Carbon\Carbon $effective_date วันที่มีผล
 * @property \Carbon\Carbon|null $end_date วันสิ้นสุด (null = จนกว่าจะเพิกถอน)
 * @property int|null $issued_by ผู้กดออกหนังสือ
 * @property string $signer_name ชื่อผู้ลงนาม
 * @property string $signer_title ตำแหน่งผู้ลงนาม
 * @property string|null $signature_path ลายเซ็น ณ วันออก (disk local)
 * @property string $status active | revoked
 * @property \Carbon\Carbon|null $revoked_at
 * @property string|null $revoke_reason
 * @property int|null $revoked_by
 */
class ZoneManagerAppointment extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_REVOKED = 'revoked';

    protected $table = 'zone_manager_appointments';

    protected $fillable = [
        'user_id',
        'appointment_no',
        'verify_code',
        'appointee_name',
        'position_title',
        'territory',
        'amphoe_count',
        'responsibilities',
        'effective_date',
        'end_date',
        'issued_by',
        'signer_name',
        'signer_title',
        'signature_path',
        'status',
        'revoked_at',
        'revoke_reason',
        'revoked_by',
    ];

    protected $casts = [
        'territory' => 'array',
        'responsibilities' => 'array',
        'amphoe_count' => 'integer',
        'effective_date' => 'date',
        'end_date' => 'date',
        'revoked_at' => 'datetime',
    ];

    /**
     * ผู้ได้รับแต่งตั้ง
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * ผู้ออกหนังสือ
     */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /**
     * ยังมีผลอยู่หรือไม่ (ไม่ถูกเพิกถอน และยังไม่เลยวันสิ้นสุด)
     */
    public function isValid(): bool
    {
        if ($this->status !== self::STATUS_ACTIVE) {
            return false;
        }

        return $this->end_date === null || $this->end_date->endOfDay()->isFuture();
    }

    /**
     * สถานะสำหรับแสดงผล: valid | expired | revoked
     */
    public function displayStatus(): string
    {
        if ($this->status === self::STATUS_REVOKED) {
            return 'revoked';
        }

        return $this->isValid() ? 'valid' : 'expired';
    }

    /**
     * ลิงก์ใบประกาศออนไลน์ (สาธารณะ)
     */
    public function publicUrl(): string
    {
        return route('zone-certificate.show', ['code' => $this->verify_code]);
    }

    /**
     * ลายเซ็นเป็น data URI สำหรับฝังในหน้า (ไม่เปิดไฟล์ลายเซ็นเป็น URL ตรง)
     */
    public function signatureDataUri(): ?string
    {
        if (! $this->signature_path || ! Storage::disk(\App\Services\ZoneAppointmentService::DISK)->exists($this->signature_path)) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode((string) Storage::disk(\App\Services\ZoneAppointmentService::DISK)->get($this->signature_path));
    }

    /**
     * วันที่แบบไทยเต็ม เช่น 18 ธันวาคม พ.ศ. 2569
     */
    public static function thaiDate(?\DateTimeInterface $date, bool $withEra = true): string
    {
        if (! $date) {
            return '';
        }

        $months = ['', 'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน',
            'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];
        $d = \Illuminate\Support\Carbon::instance($date);

        return $d->day.' '.$months[$d->month].' '.($withEra ? 'พ.ศ. ' : '').($d->year + 543);
    }

    /**
     * สรุปเขตแบบสั้นสำหรับใบประกาศ เช่น "จังหวัดขอนแก่น และจังหวัดมหาสารคาม (12 อำเภอ)"
     */
    public function territorySummary(int $maxProvinces = 3): string
    {
        $names = array_values(array_filter($this->provinceNames()));
        $count = (int) $this->amphoe_count;

        if ($names === []) {
            return '';
        }

        if (count($names) > $maxProvinces) {
            return count($names).' จังหวัด รวม '.number_format($count).' อำเภอ';
        }

        $withPrefix = array_map(fn ($n) => $n === 'กรุงเทพมหานคร' ? $n : 'จังหวัด'.$n, $names);
        $last = array_pop($withPrefix);
        $text = $withPrefix ? implode(' ', $withPrefix).' และ'.$last : $last;

        return $text.' ('.number_format($count).' อำเภอ)';
    }

    /**
     * รายชื่อจังหวัดในเขต (สำหรับข้อความสั้น)
     *
     * @return array<int, string>
     */
    public function provinceNames(): array
    {
        return array_values(array_map(fn ($p) => (string) ($p['province'] ?? ''), $this->territory ?? []));
    }
}
