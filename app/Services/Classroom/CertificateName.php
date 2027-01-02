<?php

namespace App\Services\Classroom;

use App\Models\ClassroomCertificate;
use App\Models\ClassroomStart;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 📜 ชื่อบนใบประกาศ — ผู้เรียนตั้งเองได้ที่การ์ดแรกของห้องเรียน (เจ้าของสั่ง 2027-01-01)
 *
 * - ยังไม่เคยตั้ง → ใช้ชื่อบัญชี ณ วันออกใบ
 * - ตั้งแล้ว → ใช้กับใบที่จะได้ต่อไป และเปลี่ยนชื่อบนใบเดิมทุกใบของคนนี้ (รหัส QR วันที่ คะแนนเท่าเดิม)
 * - เปลี่ยนชื่อบัญชีทีหลัง ใบเดิมไม่เปลี่ยนตาม (บางคนตั้งชื่อบัญชีเป็นชื่อเล่นหรือชื่อร้าน)
 *
 * คนหนึ่งมีชื่อบนใบได้ทีละชื่อ หน้าตรวจสอบจาก QR จึงแสดงชื่อล่าสุดเสมอ ใบที่พิมพ์ด้วยชื่ออื่นไว้จะไม่ตรงกับหน้านั้น
 */
final class CertificateName
{
    public const MAX_LENGTH = 80;

    public static function of(User $user): string
    {
        $chosen = trim((string) ClassroomStart::query()->where('user_id', $user->id)->value('certificate_name'));

        return $chosen !== '' ? $chosen : mb_substr(trim((string) ($user->name ?: 'สมาชิก Thai Prompt')), 0, 150);
    }

    /**
     * ตั้งชื่อใหม่ แล้วใช้กับใบเดิมทุกใบของคนนี้
     *
     * @return int จำนวนใบเดิมที่ใช้ชื่อนี้
     *
     * @throws ClassroomException ชื่อใช้ไม่ได้ (422 INVALID_CERTIFICATE_NAME)
     */
    public static function change(User $user, mixed $input): int
    {
        $name = self::clean($input);
        if (($problem = self::problem($name)) !== null) {
            throw new ClassroomException('INVALID_CERTIFICATE_NAME', $problem);
        }

        return DB::transaction(function () use ($user, $name) {
            ClassroomStart::query()->updateOrCreate(['user_id' => $user->id], ['certificate_name' => $name]);

            // ไม่กรองด้วย "ชื่อไม่ตรง" — การเทียบของฐานข้อมูลมองข้ามวรรณยุกต์ไทย ชื่อที่ผิดแค่วรรณยุกต์จะไม่ถูกแก้
            $mine = ClassroomCertificate::query()->where('user_id', $user->id);
            $mine->clone()->update(['recipient_name' => $name]);

            return $mine->count();
        });
    }

    /** ตัดอักขระที่มองไม่เห็นและช่องว่างซ้ำ */
    private static function clean(mixed $input): string
    {
        $name = (string) preg_replace('/\s/u', ' ', is_string($input) ? $input : '');

        return trim((string) preg_replace(['/\p{C}+/u', '/ {2,}/'], ['', ' '], $name));
    }

    private static function problem(string $name): ?string
    {
        return match (true) {
            $name === '' => 'กรุณากรอกชื่อที่จะพิมพ์บนใบประกาศ',
            mb_strlen($name) > self::MAX_LENGTH => 'ชื่อยาวเกินไป ใส่ได้ไม่เกิน '.self::MAX_LENGTH.' ตัวอักษร',
            ! preg_match("/^[\p{L}\p{M} .'’()\-]+$/u", $name) => 'ใช้ได้เฉพาะตัวอักษร เว้นวรรค จุด ขีด และวงเล็บ ไม่ใส่ตัวเลข อีโมจิ หรือสัญลักษณ์อื่น',
            preg_match_all('/\p{L}/u', $name) < 2 => 'ชื่อสั้นเกินไป กรุณากรอกชื่อและนามสกุล',
            default => null,
        };
    }
}
