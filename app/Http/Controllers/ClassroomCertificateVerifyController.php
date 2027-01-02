<?php

namespace App\Http\Controllers;

use App\Models\ClassroomCertificate;
use App\Services\Classroom\ClassroomPresenter;
use Illuminate\Http\Response;

/**
 * 📜 ตรวจสอบใบประกาศเรียนจบหลักสูตรห้องเรียน (สาธารณะ ไม่ต้องล็อกอิน) — GET /classroom/verify/{code}
 *
 * - พบ   → ชื่อผู้รับ · ชื่อหลักสูตร · วันที่ออก · รหัส (ชื่อผู้รับ = ชื่อล่าสุดที่เจ้าของใบตั้งไว้ · นอกนั้นเป็นสำเนา ณ วันออกใบ)
 * - ไม่พบ → หน้า "ไม่พบใบประกาศ" สถานะ 404
 * แสดงเฉพาะข้อมูลที่พิมพ์อยู่บนใบประกาศอยู่แล้ว ไม่เปิดเผยอีเมล/เบอร์/บัญชีผู้ใช้
 */
class ClassroomCertificateVerifyController extends Controller
{
    public function show(string $code): Response
    {
        $normalized = ClassroomCertificate::normalizeCode($code);
        $cert = ClassroomCertificate::query()->where('code', $normalized)->first();

        return response()->view('classroom.verify', [
            'certificate' => $cert ? ClassroomPresenter::certificatePayload($cert) : null,
            'code' => $normalized,
        ], $cert ? 200 : 404);
    }
}
