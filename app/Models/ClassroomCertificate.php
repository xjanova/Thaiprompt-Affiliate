<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * 📜 ใบประกาศเรียนจบหลักสูตร (1 ใบต่อ ผู้ใช้+คอร์ส) — รหัสตรวจสอบเปิดดูได้สาธารณะที่ /classroom/verify/{code}
 *
 * ชื่อผู้รับ/ชื่อคอร์สเก็บสำเนา ณ วันออกใบ (แก้ชื่อคอร์สทีหลังใบเดิมไม่เปลี่ยน)
 * ต่างจาก ClassroomCertification = ป้าย "ผ่านการอบรม" ต่อบทบาท (ระบบเดิม ใช้ต่อเหมือนเดิม)
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $course_id
 * @property string $code
 * @property string $recipient_name
 * @property string $course_title
 * @property int|null $attempt_id
 * @property int|null $score
 * @property int|null $total
 * @property \Illuminate\Support\Carbon|null $issued_at
 */
class ClassroomCertificate extends Model
{
    protected $table = 'classroom_certificates';

    protected $fillable = ['user_id', 'course_id', 'code', 'recipient_name', 'course_title', 'attempt_id', 'score', 'total', 'issued_at'];

    protected $casts = [
        'user_id' => 'integer',
        'course_id' => 'integer',
        'attempt_id' => 'integer',
        'score' => 'integer',
        'total' => 'integer',
        'issued_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(ClassroomCourse::class, 'course_id');
    }

    /**
     * รหัสใหม่แบบ TPC-XXXX-XXXX (ตัวพิมพ์ใหญ่ ตัดตัวที่สับสนง่าย 0/O/1/I ออก)
     */
    public static function newCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $chars = '';
            for ($i = 0; $i < 8; $i++) {
                $chars .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $code = 'TPC-'.substr($chars, 0, 4).'-'.substr($chars, 4, 4);
        } while (static::query()->where('code', $code)->exists());

        return $code;
    }

    public static function normalizeCode(?string $code): string
    {
        return Str::upper(trim((string) $code));
    }
}
