<?php

namespace App\Http\Controllers;

use App\Models\ZoneManagerAppointment;
use App\Services\ZoneAppointmentService;

/**
 * ใบประกาศแต่งตั้งผู้จัดการเขตแบบออนไลน์ (สาธารณะ ไม่ต้องล็อกอิน) — 2026-12-18
 *
 * ลิงก์ /certificates/zone-manager/{code} ใช้แทนใบประกาศอิเล็กทรอนิกส์: ใครได้ลิงก์หรือสแกน QR บนกระดาษ
 * ก็ตรวจได้ทันทีว่าออกโดย Thaiprompt จริง ยังมีผลอยู่ หมดอายุ หรือถูกเพิกถอนแล้ว
 * รหัสเป็นค่าสุ่ม 12 ตัว เดาไล่เลขไม่ได้ · ไม่แสดงข้อมูลติดต่อส่วนตัวของผู้ได้รับแต่งตั้ง
 */
class ZoneCertificateController extends Controller
{
    public function __construct(private readonly ZoneAppointmentService $service) {}

    /**
     * หน้าใบประกาศออนไลน์
     */
    public function show(string $code)
    {
        $a = $this->find($code);

        return view('zone-certificate.show', [
            'a' => $a,
            'qr' => $this->service->qrSvg($a->publicUrl()),
            'url' => $a->publicUrl(),
            'signature' => $a->signatureDataUri(),
            'status' => $a->displayStatus(),
        ]);
    }

    /**
     * พิมพ์จากลิงก์ออนไลน์ (ใบประกาศ หรือ หนังสือแต่งตั้ง)
     */
    public function print(string $code, string $type)
    {
        $a = $this->find($code);

        return view('zone-appointments.print', [
            'a' => $a,
            'type' => $type,
            'qr' => $this->service->qrSvg($a->publicUrl()),
            'url' => $a->publicUrl(),
            'signature' => $a->signatureDataUri(),
            'backUrl' => $a->publicUrl(),
        ]);
    }

    /**
     * หาใบจากรหัส (ไม่สนตัวพิมพ์เล็ก/ใหญ่) · ไม่พบ = 404
     */
    private function find(string $code): ZoneManagerAppointment
    {
        $code = strtoupper(trim($code));
        abort_unless(preg_match('/^[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $code) === 1, 404);

        return ZoneManagerAppointment::where('verify_code', $code)->firstOrFail();
    }
}
