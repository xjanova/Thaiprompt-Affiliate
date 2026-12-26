<?php

/*
 * 🪪 AI eKYC (2026-10-04) — ยืนยันตัวตนด้วยบัตรประชาชน + ใบหน้า
 *
 * ถูก require จาก routes/api.php ภายในกลุ่ม prefix v1 + auth:sanctum (ข้างเส้นไรเดอร์รอบ 2)
 * ชื่อ route ขึ้นต้นด้วย api.v1.ekyc.
 *
 * throttle ทุกเส้นมี prefix ของตัวเอง (ไม่ใช้ตัวนับร่วมกับเส้นอื่น)
 * ด่าน `ekyc.verified` (ต้องยืนยันก่อนสมัคร/เปิดรับงานไรเดอร์ สมัครร้านออนไลน์ สมัครผู้ให้บริการ) ติดที่เส้นเหล่านั้นใน routes/api.php
 */

use App\Http\Controllers\Api\V1\EkycApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('ekyc')->name('api.v1.ekyc.')->controller(EkycApiController::class)->group(function () {
    Route::get('/status', 'status')
        ->middleware('throttle:60,1,api-ekyc-status')
        ->name('status');

    // เริ่มรอบ (ยินยอม PDPA + รับคำสั่งสุ่ม) — จำกัดต่อนาที + เพดานรายวันใน EkycService
    Route::post('/sessions', 'start')
        ->middleware('throttle:6,1,api-ekyc-session')
        ->name('sessions.store');

    // อ่านบัตร 1 ใบใช้ AI ~10 วิ (OCR ทีละใบทั้งเครื่อง) — 4 ครั้ง/นาที + เพดานต่อรอบ/ต่อวันใน EkycService
    Route::post('/sessions/{id}/id-card', 'idCard')
        ->middleware('throttle:4,1,api-ekyc-card')
        ->name('sessions.id-card');

    Route::patch('/sessions/{id}/id-card', 'correctIdCard')
        ->middleware('throttle:20,1,api-ekyc-card-fix')
        ->name('sessions.id-card.update');

    Route::post('/sessions/{id}/face', 'face')
        ->middleware('throttle:6,1,api-ekyc-face')
        ->name('sessions.face');

    // AI ให้ถ่ายใหม่ → ผู้ใช้ขอให้เจ้าหน้าที่ตรวจแทน (ใช้รูปบัตร + ใบหน้ารอบล่าสุด ไม่อัปโหลดใหม่)
    Route::post('/request-review', 'requestReview')
        ->middleware('throttle:6,1,api-ekyc-request-review')
        ->name('request-review');
});
